<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

namespace tool_promptcoach\local;

use core_ai\aiactions\generate_text;
use core_ai\aiactions\responses\response_base;
use core_ai\provider;

/**
 * Sends a generate_text action to one specific provider instance, with retries and logging.
 *
 * Core AI's manager::process_action() always routes to the first enabled provider, so the
 * provider's processor is called directly (mirrors \core_ai\manager::call_action_provider()).
 * Rate limits (429), server errors (5xx) and exceptions are retried. Every failure is turned into
 * a provider_exception that keeps the HTTP status, because core replaces some messages (for
 * example 401) with a generic "Unable to connect" text.
 *
 * @package    tool_promptcoach
 * @copyright  2026 Marcus Green
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider_call {
    /** @var int[] Seconds to wait before each retry. */
    const RETRY_DELAYS = [2, 5];

    /** @var \Closure|null Test hook replacing sleep(): fn(int $seconds). */
    public static ?\Closure $sleeper = null;

    /** @var \Closure|null Test hook replacing the provider's processor: fn(provider, generate_text): response_base. */
    public static ?\Closure $processor = null;

    /**
     * Send the action and return the response data.
     *
     * @param provider $provider
     * @param generate_text $action
     * @return array ['data' => response data with generatedcontent, 'model' => ?string, 'latencyms' => int]
     * @throws provider_exception
     */
    public static function send(provider $provider, generate_text $action): array {
        $attempt = 0;
        while (true) {
            $start = microtime(true);
            $error = null;
            try {
                $response = self::process($provider, $action);
            } catch (\Throwable $e) {
                // Typically a provider that cannot read the error reply (for example an HTML page
                // from a wrong endpoint), or a connection failure.
                $error = new provider_exception($provider->name, 0, $e->getMessage(), true);
            }
            $latency = (int) round((microtime(true) - $start) * 1000);

            if (!$error) {
                self::log_action($provider, $action, $response);
                $data = $response->get_success() ? $response->get_response_data() : [];
                if ($response->get_success() && is_string($data['generatedcontent'] ?? null) && $data['generatedcontent'] !== '') {
                    return ['data' => $data, 'model' => $response->get_model_used(), 'latencyms' => $latency];
                }
                if ($response->get_success()) {
                    // An empty reply is about this request, not the provider set-up.
                    return ['data' => ['generatedcontent' => ''] + $data, 'model' => $response->get_model_used(),
                        'latencyms' => $latency];
                }
                $detail = trim(self::error_name($response) . ': ' . $response->get_errormessage(), ': ');
                $error = provider_exception::from_status($provider->name, $response->get_errorcode(), $detail);
            }

            $retryable = $error->httpcode === 0 || $error->httpcode === 429 || $error->httpcode >= 500;
            if (!$retryable || $attempt >= count(self::RETRY_DELAYS)) {
                throw $error;
            }
            $delay = self::RETRY_DELAYS[$attempt++];
            self::$sleeper ? (self::$sleeper)($delay) : sleep($delay);
        }
    }

    /**
     * Run the provider's generate_text processor.
     *
     * @param provider $provider
     * @param generate_text $action
     * @return response_base
     */
    private static function process(provider $provider, generate_text $action): response_base {
        if (self::$processor) {
            return (self::$processor)($provider, $action);
        }
        $classpath = substr($provider::class, 0, strpos($provider::class, '\\') + 1);
        $processclass = $classpath . 'process_' . $action->get_basename();
        if (!class_exists($processclass)) {
            throw new \moodle_exception('err_noprocessor', 'tool_promptcoach', '', $provider->name);
        }
        return (new $processclass($provider, $action))->process();
    }

    /**
     * Short error name of a failed response, or '' before Moodle 5.1, which has only the code and message.
     *
     * @param response_base $response
     * @return string
     */
    private static function error_name(response_base $response): string {
        return method_exists($response, 'get_error') ? $response->get_error() : '';
    }

    /**
     * Record the call in the core AI action register, as manager::process_action() would.
     *
     * Best effort: a logging failure must not lose the result. The error field is dropped by
     * insert_record() before Moodle 5.1, where the register has no such column.
     *
     * @param provider $provider
     * @param generate_text $action
     * @param response_base $response
     */
    private static function log_action(provider $provider, generate_text $action, response_base $response): void {
        global $DB;
        try {
            $transaction = $DB->start_delegated_transaction();
            $record = (object) [
                'actionname' => $action->get_basename(),
                'success' => $response->get_success(),
                'userid' => $action->get_configuration('userid'),
                'contextid' => $action->get_configuration('contextid'),
                'provider' => $provider->get_name(),
                'errorcode' => $response->get_errorcode(),
                'error' => self::error_name($response),
                'errormessage' => $response->get_errormessage(),
                'timecreated' => $action->get_configuration('timecreated'),
                'timecompleted' => $response->get_timecreated(),
                'model' => $response->get_model_used(),
            ];
            $record->actionid = $action->store($response);
            $DB->insert_record('ai_action_register', $record);
            $transaction->allow_commit();
        } catch (\Throwable $e) {
            if (isset($transaction) && !$transaction->is_disposed()) {
                try {
                    $transaction->rollback($e);
                } catch (\Throwable $ignored) {
                    // Rollback rethrows; nothing more to do.
                    unset($ignored);
                }
            }
            debugging('tool_promptcoach: could not log AI action: ' . $e->getMessage(), DEBUG_DEVELOPER);
        }
    }
}
