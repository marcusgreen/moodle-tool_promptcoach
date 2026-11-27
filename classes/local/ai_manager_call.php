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

/**
 * Sends a prompt to local_ai_manager for one purpose, with retries.
 *
 * local_ai_manager picks the AI tool from the purpose, the user's tenant and role, and applies
 * its own quotas, logging and user confirmation, as it does for qtype_aitext and
 * assignfeedback_aif. Server errors (5xx) and exceptions are retried. Quota errors (429) are
 * not, because the quota period is normally much longer than a retry delay. Every failure becomes
 * a provider_exception, so the loop handles it like a core AI provider failure.
 *
 * @package    tool_promptcoach
 * @copyright  2026 Marcus Green
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class ai_manager_call {
    /** @var \Closure|null Test hook replacing the AI manager: fn(string $purpose, string $prompt, int $contextid): array
     *      with code, content, errormessage, model, prompttokens and completiontokens. */
    public static ?\Closure $sender = null;

    /**
     * Send a prompt for a purpose and return the reply.
     *
     * @param string $purpose local_ai_manager purpose, for example feedback
     * @param string $prompt
     * @param int $contextid context the request is made and logged in
     * @return array ['content' => string, 'model' => ?string, 'latencyms' => int,
     *      'prompttokens' => ?int, 'completiontokens' => ?int]
     * @throws provider_exception
     */
    public static function send(string $purpose, string $prompt, int $contextid): array {
        $name = self::purpose_name($purpose);
        $attempt = 0;
        while (true) {
            $start = microtime(true);
            try {
                $result = self::request($purpose, $prompt, $contextid);
            } catch (\Throwable $e) {
                $result = ['code' => 0, 'errormessage' => $e->getMessage()];
            }
            $latency = (int) round((microtime(true) - $start) * 1000);

            if ((int) $result['code'] === 200) {
                return [
                    'content' => (string) ($result['content'] ?? ''),
                    'model' => ($result['model'] ?? '') === '' ? null : (string) $result['model'],
                    'latencyms' => $latency,
                    'prompttokens' => is_numeric($result['prompttokens'] ?? null) ? (int) $result['prompttokens'] : null,
                    'completiontokens' => is_numeric($result['completiontokens'] ?? null)
                        ? (int) $result['completiontokens'] : null,
                ];
            }
            $code = (int) $result['code'];
            $retryable = $code === 0 || $code >= 500;
            if (!$retryable || $attempt >= count(provider_call::RETRY_DELAYS)) {
                $fatal = !in_array($code, provider_exception::REQUEST_ERRORS);
                throw new provider_exception(
                    $name,
                    $code,
                    (string) ($result['errormessage'] ?? ''),
                    $fatal,
                    $fatal ? 'hint_aimanager' : 'hint_request'
                );
            }
            $delay = provider_call::RETRY_DELAYS[$attempt++];
            provider_call::$sleeper ? (provider_call::$sleeper)($delay) : sleep($delay);
        }
    }

    /**
     * Make one request through local_ai_manager.
     *
     * @param string $purpose
     * @param string $prompt
     * @param int $contextid
     * @return array see the $sender test hook
     */
    private static function request(string $purpose, string $prompt, int $contextid): array {
        if (self::$sender) {
            return (self::$sender)($purpose, $prompt, $contextid);
        }
        if (!class_exists(\local_ai_manager\manager::class)) {
            return ['code' => 0, 'errormessage' => get_string('err_noaimanager', 'tool_promptcoach')];
        }
        try {
            $manager = new \local_ai_manager\manager($purpose);
        } catch (\moodle_exception $e) {
            // No AI tool is assigned to the purpose: a set-up problem, so not worth retrying.
            return ['code' => 403, 'errormessage' => $e->getMessage()];
        }
        $response = $manager->perform_request($prompt, 'tool_promptcoach', $contextid);
        $usage = $response->get_code() === 200 ? $response->get_usage() : null;
        return [
            'code' => $response->get_code(),
            'content' => $response->get_code() === 200 ? $response->get_content() : '',
            'errormessage' => $response->get_errormessage(),
            'model' => $response->get_code() === 200 ? $response->get_modelinfo() : null,
            'prompttokens' => $usage ? $usage->customvalue1 : null,
            'completiontokens' => $usage ? $usage->customvalue2 : null,
        ];
    }

    /**
     * Display name of a purpose, for error messages.
     *
     * @param string $purpose
     * @return string
     */
    public static function purpose_name(string $purpose): string {
        $sm = get_string_manager();
        return $sm->string_exists('pluginname', 'aipurpose_' . $purpose)
            ? get_string('pluginname', 'aipurpose_' . $purpose)
            : $purpose;
    }
}
