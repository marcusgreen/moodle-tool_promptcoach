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

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/questionlib.php');
require_once($CFG->dirroot . '/question/type/aitext/question.php');

/**
 * An AIText question that sends its LLM requests to the target model chosen for a session.
 *
 * The target is either a core AI provider instance or a local_ai_manager purpose. Core AI's
 * manager::process_action() always routes to the first enabled provider, so the processor is
 * called directly through provider_call instead. With local_ai_manager the feedback request goes
 * to the target purpose and other requests to their own purpose, as in qtype_aitext. Prompt building and mark parsing stay in
 * qtype_aitext_question::grade_response(), so results match real AIText grading.
 *
 * @package    tool_promptcoach
 * @copyright  2026 Marcus Green
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class forced_question extends \qtype_aitext_question {
    /** @var provider|string The provider instance or local_ai_manager purpose requests are sent to. */
    public provider|string $provider;

    /** @var int|null Prompt tokens reported for the last feedback request. */
    public ?int $lastprompttokens = null;

    /** @var int|null Completion tokens reported for the last feedback request. */
    public ?int $lastcompletiontokens = null;

    /** @var int|null Wall-clock time of the last feedback request in milliseconds. */
    public ?int $lastlatencyms = null;

    /** @var string|null Error from the last feedback request, null on success. */
    public ?string $lasterror = null;

    /** @var provider_exception|null Exception from the last feedback request, null on success. */
    public ?provider_exception $lastexception = null;

    /**
     * Build a forced question from a loaded AIText question.
     *
     * @param \qtype_aitext_question $question the question as loaded by the question bank
     * @param provider|string $provider the provider instance or local_ai_manager purpose to use
     * @return self
     */
    public static function from(\qtype_aitext_question $question, provider|string $provider): self {
        $forced = new static();
        foreach (get_object_vars($question) as $name => $value) {
            $forced->$name = $value;
        }
        $forced->provider = $provider;
        return $forced;
    }

    /**
     * Send the prompt to the forced provider instance.
     *
     * Every purpose (feedback, translate, spellcheck) goes to the same provider. Token counts,
     * latency and errors are only recorded for the feedback request, which is the one being coached.
     *
     * @param string $prompt
     * @param string $purpose
     * @return string the generated text
     * @throws provider_exception
     */
    public function perform_request(string $prompt, string $purpose = 'feedback'): string {
        global $USER;

        $this->modelused = null;
        if ($purpose === 'feedback') {
            $this->lasterror = null;
            $this->lastexception = null;
            $this->lastprompttokens = null;
            $this->lastcompletiontokens = null;
            $this->lastlatencyms = null;
        }

        if (is_string($this->provider)) {
            return $this->perform_ai_manager_request($prompt, $purpose);
        }

        $action = new generate_text(
            contextid: $this->get_contextid_for_ai_request(),
            userid: $USER->id,
            prompttext: $prompt,
        );
        // Apply the AIText system instruction, as real AIText grading does.
        if (class_exists(\qtype_aitext\ai_system_instruction::class)) {
            \qtype_aitext\ai_system_instruction::apply($action);
        }

        try {
            $result = provider_call::send($this->provider, $action);
        } catch (provider_exception $e) {
            // The grade_response() method swallows exceptions, so keep the error for the evaluator.
            if ($purpose === 'feedback') {
                $this->lasterror = $e->getMessage();
                $this->lastexception = $e;
            }
            throw $e;
        }

        $data = $result['data'];
        $this->modelused = $result['model'];
        if ($purpose === 'feedback') {
            $this->lastlatencyms = $result['latencyms'];
            $this->lastprompttokens = is_numeric($data['prompttokens'] ?? null) ? (int) $data['prompttokens'] : null;
            $this->lastcompletiontokens = is_numeric($data['completiontokens'] ?? null) ? (int) $data['completiontokens'] : null;
        }
        return $data['generatedcontent'];
    }

    /**
     * Send the prompt through local_ai_manager.
     *
     * The feedback request goes to the target purpose. Like qtype_aitext with local_ai_manager,
     * no AIText system instruction is added.
     *
     * @param string $prompt
     * @param string $purpose
     * @return string the generated text
     * @throws provider_exception
     */
    private function perform_ai_manager_request(string $prompt, string $purpose): string {
        $sendto = $purpose === 'feedback' ? $this->provider : $purpose;
        try {
            $result = ai_manager_call::send($sendto, $prompt, $this->get_contextid_for_ai_request());
        } catch (provider_exception $e) {
            if ($purpose === 'feedback') {
                $this->lasterror = $e->getMessage();
                $this->lastexception = $e;
            }
            throw $e;
        }
        $this->modelused = $result['model'];
        if ($purpose === 'feedback') {
            $this->lastlatencyms = $result['latencyms'];
            $this->lastprompttokens = $result['prompttokens'];
            $this->lastcompletiontokens = $result['completiontokens'];
        }
        return $result['content'];
    }
}
