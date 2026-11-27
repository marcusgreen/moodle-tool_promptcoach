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

use tool_promptcoach\local\llm_client;

/**
 * Asks the coach to rewrite the prompt, and checks that the rewrite is usable.
 *
 * @package    tool_promptcoach
 * @copyright  2026 Marcus Green
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class refiner {
    /** @var int Longest response or feedback quoted to the coach, in characters. */
    const MAX_QUOTE = 600;

    /**
     * Ask the coach for a better prompt, given the train cases of an iteration and the history.
     *
     * Holdout cases are never shown to the coach. One retry is made if the rewrite is invalid.
     *
     * @param llm_client $coach
     * @param \stdClass $session
     * @param \stdClass $current iteration being improved on (already evaluated)
     * @param \stdClass[] $history all evaluated iterations, oldest first
     * @return array ['aiprompt', 'markscheme', 'rationale', 'prompttokens', 'completiontokens']
     * @throws \moodle_exception if the coach fails or returns an invalid rewrite twice
     */
    public static function refine(llm_client $coach, \stdClass $session, \stdClass $current, array $history): array {
        $settings = session_manager::get_settings($session);
        $context = case_generator::question_context($session);
        $prompt = get_string('refineprompt', 'tool_promptcoach', (object) [
            'questiontext' => $context['questiontext'],
            'exemplar' => $context['exemplar'],
            'maxmark' => $context['maxmark'],
            'aiprompt' => (string) $current->aiprompt,
            'markscheme' => trim((string) $current->markscheme) === '' ? get_string('none') : $current->markscheme,
            'markschemerule' => get_string(
                $settings['editmarkscheme'] ? 'refine_markscheme_yes' : 'refine_markscheme_no',
                'tool_promptcoach'
            ),
            'expertrule' => str_contains((string) $session->origaiprompt, '{{response}}')
                ? get_string('refine_expertmode', 'tool_promptcoach') : '',
            'fullprompt' => self::sample_prompt($current->id),
            'cases' => self::train_cases($session, $current->id),
            'history' => self::history($history),
        ]);

        $maxlength = (int) get_config('tool_promptcoach', 'maxpromptlength');
        $prompttokens = 0;
        $completiontokens = 0;
        $problem = null;
        for ($try = 0; $try < 2; $try++) {
            $ask = $problem === null ? $prompt
                : $prompt . "\n\n" . get_string('refine_retry', 'tool_promptcoach', get_string($problem, 'tool_promptcoach'));
            $reply = $coach->generate_json($ask);
            $prompttokens += (int) $coach->lastprompttokens;
            $completiontokens += (int) $coach->lastcompletiontokens;
            $result = self::validate(
                $reply,
                (string) $session->origaiprompt,
                (string) $current->markscheme,
                $settings['editmarkscheme'],
                $maxlength
            );
            if (is_array($result)) {
                return $result + ['prompttokens' => $prompttokens, 'completiontokens' => $completiontokens];
            }
            $problem = $result;
        }
        throw new \moodle_exception($problem, 'tool_promptcoach');
    }

    /**
     * The complete prompt the target model received for one case, so the coach sees the AIText wrapper.
     *
     * @param int $iterationid
     * @return string
     */
    private static function sample_prompt(int $iterationid): string {
        global $DB;
        $records = $DB->get_records_select(
            'tool_promptcoach_result',
            'iterationid = ? AND promptsent IS NOT NULL',
            [$iterationid],
            'id',
            'id, promptsent',
            0,
            1
        );
        $record = reset($records);
        return $record ? (string) $record->promptsent : get_string('none');
    }

    /**
     * Train cases with what was expected and what the target model did, worst first.
     *
     * @param \stdClass $session
     * @param int $iterationid
     * @return string
     */
    private static function train_cases(\stdClass $session, int $iterationid): string {
        global $DB;
        $scores = evaluator::score($session, $iterationid)['cases'];
        $results = [];
        foreach ($DB->get_records('tool_promptcoach_result', ['iterationid' => $iterationid], 'attempt') as $r) {
            $results[$r->caseid][] = $r;
        }
        $cases = array_filter(
            case_manager::get_cases($session->id),
            fn($c) => $c->split === case_manager::SPLIT_TRAIN && ($scores[$c->id] ?? null) !== null
        );
        uasort($cases, fn($a, $b) => $scores[$a->id] <=> $scores[$b->id]);

        $quote = fn(?string $text) => shorten_text(trim(html_to_text((string) $text, 0, false)), self::MAX_QUOTE, true);
        $mark = fn(float $fraction) => format_float($fraction * $session->defaultmark, 2, true, true);
        $blocks = [];
        $n = 0;
        foreach ($cases as $case) {
            $attempts = array_filter($results[$case->id] ?? [], fn($r) => !$r->skipped);
            $marks = array_map(fn($r) => $r->error !== null ? get_string('error') : $mark((float) $r->fraction), $attempts);
            $first = reset($attempts);
            $blocks[] = get_string('refine_case', 'tool_promptcoach', [
                'n' => ++$n,
                'score' => format_float($scores[$case->id], 2),
                'response' => $quote($case->response),
                'expectedmarks' => $mark((float) $case->expectedfraction),
                'expectedfeedback' => $quote($case->expectedfeedback) ?: get_string('none'),
                'actualmarks' => implode(', ', $marks),
                'actualfeedback' => $first ? ($first->error !== null ? $first->error : $quote($first->feedback)) : '',
                'judge' => $first && $first->judgereason !== null ? $quote($first->judgereason) : '',
            ]);
        }
        return implode("\n\n", $blocks);
    }

    /**
     * Earlier prompts and their scores, so the coach does not repeat failed ideas.
     *
     * @param \stdClass[] $history
     * @return string
     */
    private static function history(array $history): string {
        $lines = [];
        foreach ($history as $iteration) {
            $lines[] = get_string('refine_history', 'tool_promptcoach', [
                'iteration' => $iteration->iteration,
                'train' => $iteration->trainscore === null ? '-' : format_float($iteration->trainscore, 2),
                'rationale' => trim((string) $iteration->rationale) ?: get_string('refine_original', 'tool_promptcoach'),
                'aiprompt' => shorten_text((string) $iteration->aiprompt, 800, true),
            ]);
        }
        return implode("\n\n", $lines);
    }

    /**
     * Check a rewrite from the coach. Returns the cleaned rewrite or an error string identifier.
     *
     * @param array $rewrite decoded coach JSON
     * @param string $origaiprompt the session's original aiprompt
     * @param string $currentmarkscheme the markscheme in use
     * @param bool $editmarkscheme whether the coach may change the markscheme
     * @param int $maxlength maximum prompt length in characters, 0 for no limit
     * @return array|string cleaned ['aiprompt', 'markscheme', 'rationale'] or a tool_promptcoach error string id
     */
    public static function validate(
        array $rewrite,
        string $origaiprompt,
        string $currentmarkscheme,
        bool $editmarkscheme,
        int $maxlength
    ): array|string {
        $aiprompt = is_string($rewrite['aiprompt'] ?? null) ? trim($rewrite['aiprompt']) : '';
        if ($aiprompt === '') {
            return 'err_rewriteempty';
        }
        if ($maxlength > 0 && \core_text::strlen($aiprompt) > $maxlength) {
            return 'err_rewritetoolong';
        }
        // Expert mode prompts are the whole template, so they must keep the response placeholder.
        if (str_contains($origaiprompt, '{{response}}') && !str_contains($aiprompt, '{{response}}')) {
            return 'err_rewritelostresponse';
        }
        $markscheme = $currentmarkscheme;
        if ($editmarkscheme && is_string($rewrite['markscheme'] ?? null) && trim($rewrite['markscheme']) !== '') {
            $markscheme = trim($rewrite['markscheme']);
        }
        return [
            'aiprompt' => $aiprompt,
            'markscheme' => $markscheme,
            'rationale' => is_string($rewrite['rationale'] ?? null) ? trim($rewrite['rationale']) : '',
        ];
    }
}
