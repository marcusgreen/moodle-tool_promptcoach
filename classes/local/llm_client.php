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
use core_ai\provider;
use moodle_exception;

/**
 * Sends one-shot prompts for the coach and the judge.
 *
 * Calls go either to a specific core AI provider instance, through provider_call like
 * forced_question, which bypasses the "first enabled provider" routing of core_ai\manager, or to
 * a local_ai_manager purpose through ai_manager_call.
 *
 * @package    tool_promptcoach
 * @copyright  2026 Marcus Green
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class llm_client {
    /** @var \Closure|null Test hook: fn(provider|string $provider, int $contextid): llm_client. */
    public static ?\Closure $factory = null;

    /** @var int|null Prompt tokens of the last call. */
    public ?int $lastprompttokens = null;

    /** @var int|null Completion tokens of the last call. */
    public ?int $lastcompletiontokens = null;

    /** @var int|null Latency of the last call in milliseconds. */
    public ?int $lastlatencyms = null;

    /** @var string|null Model reported by the provider for the last call. */
    public ?string $lastmodelused = null;

    /**
     * Constructor.
     *
     * @param provider|string $provider the provider instance or local_ai_manager purpose every call goes to
     * @param int $contextid context the AI action is logged against
     */
    public function __construct(
        /** @var provider|string */
        protected provider|string $provider,
        /** @var int */
        protected int $contextid,
    ) {
    }

    /**
     * Make a client for a provider or purpose, honouring the test hook.
     *
     * @param provider|string $provider provider instance or local_ai_manager purpose
     * @param int $contextid
     * @return self
     */
    public static function create(provider|string $provider, int $contextid): self {
        return self::$factory ? (self::$factory)($provider, $contextid) : new self($provider, $contextid);
    }

    /**
     * Send a prompt and return the generated text.
     *
     * @param string $prompt
     * @return string may be empty if the provider returned no text
     * @throws provider_exception
     */
    public function generate(string $prompt): string {
        global $USER;

        $this->lastprompttokens = null;
        $this->lastcompletiontokens = null;
        $this->lastlatencyms = null;
        $this->lastmodelused = null;

        if (is_string($this->provider)) {
            $result = ai_manager_call::send($this->provider, $prompt, $this->contextid);
            $this->lastlatencyms = $result['latencyms'];
            $this->lastmodelused = $result['model'];
            $this->lastprompttokens = $result['prompttokens'];
            $this->lastcompletiontokens = $result['completiontokens'];
            return $result['content'];
        }

        $result = provider_call::send($this->provider, new generate_text(
            contextid: $this->contextid,
            userid: $USER->id,
            prompttext: $prompt,
        ));
        $data = $result['data'];
        $this->lastlatencyms = $result['latencyms'];
        $this->lastmodelused = $result['model'];
        $this->lastprompttokens = is_numeric($data['prompttokens'] ?? null) ? (int) $data['prompttokens'] : null;
        $this->lastcompletiontokens = is_numeric($data['completiontokens'] ?? null) ? (int) $data['completiontokens'] : null;
        return (string) $data['generatedcontent'];
    }

    /**
     * Send a prompt that asks for JSON and decode the first JSON object in the reply.
     *
     * Retries once with a reminder if the reply cannot be parsed.
     *
     * @param string $prompt
     * @return array decoded object
     * @throws moodle_exception if no valid JSON object is returned
     */
    public function generate_json(string $prompt): array {
        $decoded = self::extract_json($this->generate($prompt));
        if ($decoded === null) {
            $decoded = self::extract_json($this->generate($prompt . "\n\n" . get_string('jsonreminder', 'tool_promptcoach')));
        }
        if ($decoded === null) {
            throw new moodle_exception('err_badjson', 'tool_promptcoach');
        }
        return $decoded;
    }

    /**
     * Decode the first JSON object in a reply, ignoring markdown fences and surrounding prose.
     *
     * @param string $text
     * @return array|null null if there is no decodable object
     */
    public static function extract_json(string $text): ?array {
        // phpcs:ignore moodle.Strings.ForbiddenStrings.Found -- Markdown code fences.
        $text = trim(preg_replace('/^```(?:json)?\s*|\s*```$/m', '', $text));
        $start = strpos($text, '{');
        if ($start === false) {
            return null;
        }
        // Scan for the matching closing brace, skipping braces inside strings.
        $depth = 0;
        $instring = false;
        $escaped = false;
        $length = strlen($text);
        for ($i = $start; $i < $length; $i++) {
            $char = $text[$i];
            if ($instring) {
                if ($escaped) {
                    $escaped = false;
                } else if ($char === '\\') {
                    $escaped = true;
                } else if ($char === '"') {
                    $instring = false;
                }
                continue;
            }
            if ($char === '"') {
                $instring = true;
            } else if ($char === '{') {
                $depth++;
            } else if ($char === '}') {
                $depth--;
                if ($depth === 0) {
                    $decoded = json_decode(substr($text, $start, $i - $start + 1), true);
                    return is_array($decoded) ? $decoded : null;
                }
            }
        }
        return null;
    }
}
