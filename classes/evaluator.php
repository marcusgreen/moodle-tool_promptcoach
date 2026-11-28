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

namespace tool_promptcoach;

use question_bank;
use tool_promptcoach\local\forced_question;
use tool_promptcoach\local\llm_client;
use tool_promptcoach\local\provider_exception;

/**
 * Grades every case with one iteration's prompt on the target model, then judges the feedback.
 *
 * Target model grading goes through qtype_aitext_question::grade_response() on a forced_question, so
 * the AIText template, role prompt, JSON prompt, system instruction and mark parsing are exactly
 * those of real grading. Work is resumable: attempts and judgements already stored are skipped.
 *
 * @package    tool_promptcoach
 * @copyright  2026 Marcus Green
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class evaluator {
    /** @var \Closure|null Test hook: fn(\qtype_aitext_question $question, \core_ai\provider|string $provider): forced_question. */
    public static ?\Closure $questionfactory = null;

    /** @var int Longest feedback text sent to the judge, in characters. */
    const MAX_JUDGE_TEXT = 4000;

    /**
     * Grade, judge and score one iteration.
     *
     * @param \stdClass $session
     * @param \stdClass $iteration
     * @param \core_ai\provider|string $target provider instance or local_ai_manager purpose
     * @param llm_client $judge
     * @param \Closure|null $oncall called after each LLM call, with a stage label, for progress
     * @return bool false if the session stopped running part way (cancelled)
     * @throws provider_exception if the target model or judge provider fails in a way every call would
     */
    public static function evaluate(
        \stdClass $session,
        \stdClass $iteration,
        \core_ai\provider|string $target,
        llm_client $judge,
        ?\Closure $oncall = null
    ): bool {
        global $DB;
        $settings = session_manager::get_settings($session);
        $cases = case_manager::get_cases($session->id);
        $question = self::make_question($session, $iteration, $target);

        $done = [];
        foreach ($DB->get_records('tool_promptcoach_result', ['iterationid' => $iteration->id], '', 'id, caseid, attempt') as $r) {
            $done[$r->caseid . '-' . $r->attempt] = true;
        }

        $grading = get_string('stage_grading', 'tool_promptcoach', $iteration->iteration);
        foreach ($cases as $case) {
            for ($attempt = 1; $attempt <= $settings['repeats']; $attempt++) {
                if (isset($done[$case->id . '-' . $attempt])) {
                    continue;
                }
                if (!session_manager::still($session->id, session_manager::STATUS_RUNNING)) {
                    return false;
                }
                $called = self::grade($question, $iteration, $case, $attempt);
                if ($called && $oncall) {
                    $oncall($grading);
                }
            }
        }

        $judging = get_string('stage_judging', 'tool_promptcoach', $iteration->iteration);
        $pending = $DB->get_records_select(
            'tool_promptcoach_result',
            'iterationid = ? AND judgescore IS NULL AND error IS NULL AND skipped = 0',
            [$iteration->id],
            'caseid, attempt'
        );
        foreach ($pending as $result) {
            if (!session_manager::still($session->id, session_manager::STATUS_RUNNING)) {
                return false;
            }
            self::judge($judge, $session, $cases[$result->caseid], $result);
            if ($oncall) {
                $oncall($judging);
            }
        }

        $scores = self::score($session, $iteration->id);
        $DB->update_record('tool_promptcoach_iteration', (object) [
            'id' => $iteration->id,
            'trainscore' => $scores['train'],
            'holdoutscore' => $scores['holdout'],
        ]);
        return true;
    }

    /**
     * How often the target model gave the expected mark in an iteration, and its average bias.
     *
     * Skipped and failed attempts are left out.
     *
     * @param \stdClass $session
     * @param int $iterationid
     * @return array ['marked' => int, 'exact' => int, 'avgdiff' => ?float] avgdiff is target mark minus
     *     expected mark in marks, positive when the target model is too generous
     */
    public static function mark_stats(\stdClass $session, int $iterationid): array {
        global $DB;
        $expected = [];
        foreach (case_manager::get_cases($session->id) as $case) {
            $expected[$case->id] = (float) $case->expectedfraction;
        }
        $diffs = [];
        foreach ($DB->get_records('tool_promptcoach_result', ['iterationid' => $iterationid]) as $r) {
            if (!$r->skipped && $r->error === null && $r->fraction !== null && isset($expected[$r->caseid])) {
                $diffs[] = ((float) $r->fraction - $expected[$r->caseid]) * $session->defaultmark;
            }
        }
        return [
            'marked' => count($diffs),
            'exact' => count(array_filter($diffs, fn($diff) => abs($diff) < 0.005)),
            'avgdiff' => $diffs ? array_sum($diffs) / count($diffs) : null,
        ];
    }

    /**
     * Scores of an iteration from its stored results.
     *
     * Skipped attempts (outside the word limits) are ignored; a case with only skipped attempts
     * is left out. A case with no results at all scores 0.
     *
     * @param \stdClass $session
     * @param int $iterationid
     * @return array ['train' => ?float, 'holdout' => ?float, 'cases' => [caseid => ?float]]
     */
    public static function score(\stdClass $session, int $iterationid): array {
        global $DB;
        [$wmark, $wsd] = self::weights();

        $attempts = [];
        foreach ($DB->get_records('tool_promptcoach_result', ['iterationid' => $iterationid]) as $r) {
            $attempts[$r->caseid] ??= [];
            if (!$r->skipped) {
                $attempts[$r->caseid][] = [
                    'fraction' => $r->error === null && $r->fraction !== null ? (float) $r->fraction : null,
                    'judgescore' => $r->judgescore === null ? null : (int) $r->judgescore,
                ];
            }
        }

        $bysplit = [case_manager::SPLIT_TRAIN => [], case_manager::SPLIT_HOLDOUT => []];
        $casescores = [];
        foreach (case_manager::get_cases($session->id) as $case) {
            if (isset($attempts[$case->id]) && !$attempts[$case->id]) {
                $casescores[$case->id] = null;
                continue;
            }
            $score = scorer::case_score((float) $case->expectedfraction, $attempts[$case->id] ?? [], $wmark, $wsd);
            $casescores[$case->id] = $score;
            $bysplit[$case->split][] = $score;
        }
        return [
            'train' => scorer::set_score($bysplit[case_manager::SPLIT_TRAIN]),
            'holdout' => scorer::set_score($bysplit[case_manager::SPLIT_HOLDOUT]),
            'cases' => $casescores,
        ];
    }

    /**
     * Scoring weights from the plugin settings.
     *
     * @return float[] [mark weight 0..1, consistency penalty per unit of standard deviation]
     */
    public static function weights(): array {
        $wmark = get_config('tool_promptcoach', 'markweight');
        $wsd = get_config('tool_promptcoach', 'sdweight');
        return [
            is_numeric($wmark) ? max(0.0, min(1.0, (float) $wmark)) : 0.7,
            is_numeric($wsd) ? (float) $wsd : 0.5,
        ];
    }

    /**
     * The session's question, forced to the target model provider, with the iteration's prompt.
     *
     * @param \stdClass $session
     * @param \stdClass $iteration
     * @param \core_ai\provider|string $target provider instance or local_ai_manager purpose
     * @return forced_question
     */
    private static function make_question(
        \stdClass $session,
        \stdClass $iteration,
        \core_ai\provider|string $target
    ): forced_question {
        global $CFG;
        require_once($CFG->libdir . '/questionlib.php');
        $loaded = question_bank::load_question($session->questionid);
        $question = self::$questionfactory ? (self::$questionfactory)($loaded, $target) : forced_question::from($loaded, $target);
        $question->aiprompt = (string) $iteration->aiprompt;
        $question->markscheme = (string) $iteration->markscheme;
        $question->defaultmark = (float) $session->defaultmark;
        // Spellchecking is a separate request that does not affect the mark.
        $question->spellcheck = false;
        return $question;
    }

    /**
     * Grade one attempt of one case and store the result.
     *
     * @param forced_question $question
     * @param \stdClass $iteration
     * @param \stdClass $case
     * @param int $attempt
     * @return bool whether an LLM call was made
     */
    private static function grade(forced_question $question, \stdClass $iteration, \stdClass $case, int $attempt): bool {
        global $DB;
        $result = (object) [
            'iterationid' => $iteration->id,
            'caseid' => $case->id,
            'attempt' => $attempt,
            'skipped' => 0,
            'timecreated' => time(),
        ];
        $response = ['answer' => $case->response];
        if (!$question->is_complete_response($response)) {
            $result->skipped = 1;
            $result->feedback = (string) $question->get_validation_error($response);
            $DB->insert_record('tool_promptcoach_result', $result);
            return false;
        }

        [$fraction, $state] = $question->grade_response($response);
        if ($question->lastexception && $question->lastexception->fatal) {
            // Every other case would fail the same way: stop so the session can be resumed once fixed.
            throw $question->lastexception;
        }
        $result->promptsent = $question->lastaiprompt;
        $result->feedback = $question->lastaicomment;
        $result->modelused = $question->modelused;
        $result->latencyms = $question->lastlatencyms;
        $result->prompttokens = $question->lastprompttokens;
        $result->completiontokens = $question->lastcompletiontokens;
        if ($question->lasterror !== null) {
            $result->error = $question->lasterror;
        } else if ($state === \question_state::$needsgrading) {
            // AIText found no mark in the reply.
            $result->error = get_string('err_nomarks', 'tool_promptcoach');
        } else {
            $result->fraction = $fraction;
        }
        $DB->insert_record('tool_promptcoach_result', $result);
        return true;
    }

    /**
     * Ask the judge whether the target model's feedback matches the expected feedback, and store the verdict.
     *
     * A failed judgement is stored as score 0 with the error as the reason, so the loop can continue.
     *
     * @param llm_client $judge
     * @param \stdClass $session
     * @param \stdClass $case
     * @param \stdClass $result
     */
    private static function judge(llm_client $judge, \stdClass $session, \stdClass $case, \stdClass $result): void {
        global $DB;
        $text = fn(?string $s) => \core_text::substr(trim(html_to_text((string) $s, 0, false)), 0, self::MAX_JUDGE_TEXT);
        $prompt = get_string('judgeprompt', 'tool_promptcoach', (object) [
            'aiprompt' => $text($session->origaiprompt) ?: get_string('none'),
            'response' => $text($case->response),
            'expectedmarks' => format_float($case->expectedfraction * $session->defaultmark, 2, true, true),
            'expectedfeedback' => $text($case->expectedfeedback) ?: get_string('none'),
            'actualmarks' => format_float((float) $result->fraction * $session->defaultmark, 2, true, true),
            'actualfeedback' => $text($result->feedback) ?: get_string('none'),
            'maxmark' => format_float($session->defaultmark, -1),
        ]);
        try {
            $verdict = $judge->generate_json($prompt);
            $score = is_numeric($verdict['score'] ?? null) ? max(0, min(scorer::JUDGE_MAX, (int) round($verdict['score']))) : 0;
            $reason = is_string($verdict['reason'] ?? null) ? trim($verdict['reason']) : '';
        } catch (\moodle_exception $e) {
            if ($e instanceof provider_exception && $e->fatal) {
                throw $e;
            }
            $score = 0;
            $reason = get_string('judgefailed', 'tool_promptcoach', $e->getMessage());
        }
        $DB->update_record('tool_promptcoach_result', (object) [
            'id' => $result->id,
            'judgescore' => $score,
            'judgereason' => $reason,
        ]);
    }
}
