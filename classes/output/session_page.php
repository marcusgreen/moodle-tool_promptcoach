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

namespace tool_promptcoach\output;

use html_writer;
use moodle_url;
use tool_promptcoach\case_manager;
use tool_promptcoach\evaluator;
use tool_promptcoach\session_manager;

/**
 * Pieces shared by the session pages: summary, progress bar and links.
 *
 * @package    tool_promptcoach
 * @copyright  2026 Marcus Green
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class session_page {
    /** @var string[] Statuses whose main page is the results page rather than the cases page. */
    const RESULT_STATUSES = [
        session_manager::STATUS_QUEUED,
        session_manager::STATUS_RUNNING,
        session_manager::STATUS_DONE,
        session_manager::STATUS_FAILED,
        session_manager::STATUS_CANCELLED,
    ];

    /** @var int Largest table, in words of one text times words of the other, compared word by word. */
    const MAX_DIFF_CELLS = 250000;

    /** @var int Seconds queued work may wait for cron before the page warns about it. */
    const WAIT_WARNING = 300;

    /** @var string[] User guide section on each problem that stops a session being started. */
    const PROBLEM_SECTIONS = [
        'err_nocases' => 'step-2-build-the-test-cases',
        'err_pendingcases' => 'review-the-cases',
        'err_notraincases' => 'review-the-cases',
        'err_toomanycalls' => 'cost-and-the-call-limit',
    ];

    /**
     * The main page of a session for its status.
     *
     * @param \stdClass $session
     * @return moodle_url
     */
    public static function url(\stdClass $session): moodle_url {
        $page = in_array($session->status, self::RESULT_STATUSES) ? 'view.php' : 'cases.php';
        return new moodle_url('/admin/tool/promptcoach/' . $page, ['id' => $session->id]);
    }

    /**
     * Link back to the list of coaching sessions, shown at the top of each session page.
     *
     * @return string HTML
     */
    public static function back_link(): string {
        global $OUTPUT;
        return html_writer::div(html_writer::link(
            new moodle_url('/admin/tool/promptcoach/index.php'),
            $OUTPUT->larrow() . ' ' . get_string('sessions', 'tool_promptcoach')
        ) . guide::link(), 'd-flex flex-wrap justify-content-between gap-2 mb-2');
    }

    /**
     * Notice for a reason the session cannot be started, with links to fix it.
     *
     * For too many estimated calls it links to the settings (repeats, maximum iterations), the
     * cases and, for site admins, the call limit.
     *
     * @param \stdClass $session
     * @param string $problem tool_promptcoach error string id, from case_manager::confirm_problem()
     * @return string HTML
     */
    public static function problem_notice(\stdClass $session, string $problem): string {
        global $OUTPUT;
        $max = (int) get_config('tool_promptcoach', 'maxcalls');
        $message = get_string($problem, 'tool_promptcoach', ['max' => $max]);
        if ($problem === 'err_toomanycalls') {
            $settings = session_manager::get_settings($session);
            $links = [
                html_writer::link(
                    new moodle_url('/admin/tool/promptcoach/edit.php', ['id' => $session->id]),
                    get_string('editsettings', 'tool_promptcoach')
                ),
                html_writer::link(
                    new moodle_url('/admin/tool/promptcoach/cases.php', ['id' => $session->id]),
                    get_string('cases', 'tool_promptcoach')
                ),
            ];
            if (has_capability('moodle/site:config', \context_system::instance())) {
                $links[] = html_writer::link(
                    new moodle_url('/admin/settings.php', ['section' => 'tool_promptcoach_settings']),
                    get_string('raisecalllimit', 'tool_promptcoach')
                );
            }
            $message .= html_writer::div(get_string('toomanycalls_detail', 'tool_promptcoach', [
                'calls' => session_manager::estimate_calls(count(case_manager::get_cases($session->id)), $settings),
                'cases' => count(case_manager::get_cases($session->id)),
                'repeats' => $settings['repeats'],
                'maxiterations' => $settings['maxiterations'],
            ]), 'mt-1') . html_writer::div(implode(' | ', $links), 'mt-1');
        }
        if (isset(self::PROBLEM_SECTIONS[$problem])) {
            $message .= html_writer::div(guide::link(self::PROBLEM_SECTIONS[$problem], 'readmore'), 'mt-1');
        }
        return $OUTPUT->notification($message, 'warning', false);
    }

    /**
     * Summary list: question, models, status, case counts, estimated calls.
     *
     * @param \stdClass $session
     * @return string HTML
     */
    public static function summary(\stdClass $session): string {
        $cases = case_manager::get_cases($session->id);
        $counts = [case_manager::SPLIT_TRAIN => 0, case_manager::SPLIT_HOLDOUT => 0];
        foreach ($cases as $case) {
            $counts[$case->split]++;
        }
        $model = fn(string $name, ?string $model) => s($name . ($model ? ' (' . $model . ')' : ''));
        $status = get_string('status_' . $session->status, 'tool_promptcoach');
        if ($session->status === session_manager::STATUS_DONE && $session->stage) {
            $status .= ': ' . s($session->stage);
        }
        $items = [
            get_string('question') => format_string($session->questionname),
            get_string('coach', 'tool_promptcoach') => $model($session->coachname, $session->coachmodel),
            get_string('targetmodel', 'tool_promptcoach') => $model($session->targetname, $session->targetmodel),
            get_string('status') => $status,
            get_string('cases', 'tool_promptcoach') => get_string('casecounts', 'tool_promptcoach', [
                'total' => count($cases),
                'train' => $counts[case_manager::SPLIT_TRAIN],
                'holdout' => $counts[case_manager::SPLIT_HOLDOUT],
            ]),
            get_string('estimatedcalls', 'tool_promptcoach') => get_string(
                'upto',
                'tool_promptcoach',
                session_manager::estimate_calls(count($cases), session_manager::get_settings($session))
            ),
        ];
        $tokens = self::tokens_used($session->id);
        if ($tokens['in'] + $tokens['out'] > 0) {
            $items[get_string('tokensused', 'tool_promptcoach')] = get_string('tokensused_value', 'tool_promptcoach', [
                'in' => number_format($tokens['in']),
                'out' => number_format($tokens['out']),
            ]);
        }
        $dl = '';
        foreach ($items as $term => $value) {
            $dl .= html_writer::tag('dt', $term, ['class' => 'col-sm-3']) . html_writer::tag('dd', $value, ['class' => 'col-sm-9']);
        }
        return html_writer::tag('dl', $dl, ['class' => 'row']);
    }

    /**
     * Tokens used so far by the target model's marking and the coach's rewrites. Judge calls do not
     * report tokens.
     *
     * @param int $sessionid
     * @return array ['in' => int, 'out' => int]
     */
    public static function tokens_used(int $sessionid): array {
        global $DB;
        $target = $DB->get_record_sql(
            'SELECT SUM(r.prompttokens) AS tin, SUM(r.completiontokens) AS tout
               FROM {tool_promptcoach_result} r
               JOIN {tool_promptcoach_iteration} i ON i.id = r.iterationid
              WHERE i.sessionid = ?',
            [$sessionid]
        );
        $coach = $DB->get_record_sql(
            'SELECT SUM(coachprompttokens) AS tin, SUM(coachcompletiontokens) AS tout
               FROM {tool_promptcoach_iteration}
              WHERE sessionid = ?',
            [$sessionid]
        );
        return [
            'in' => (int) $target->tin + (int) $coach->tin,
            'out' => (int) $target->tout + (int) $coach->tout,
        ];
    }

    /**
     * Collapsible original AI prompt and mark scheme of the question, as snapshotted for the session.
     *
     * @param \stdClass $session
     * @return string HTML
     */
    public static function original_prompt(\stdClass $session): string {
        $prompt = html_writer::tag('h5', get_string('aiprompt', 'tool_promptcoach'))
            . self::pre($session->origaiprompt)
            . html_writer::tag('h5', get_string('markscheme', 'tool_promptcoach'))
            . self::pre($session->origmarkscheme);
        $summary = html_writer::tag('summary', get_string('originalprompt', 'tool_promptcoach'));
        return html_writer::tag('details', $summary . $prompt, ['class' => 'mb-3']);
    }

    /**
     * Progress bar with polling, for a session with background work.
     *
     * @param \stdClass $session
     * @return string HTML
     */
    public static function progress(\stdClass $session): string {
        global $OUTPUT, $PAGE;
        $total = max(1, (int) $session->total);
        $PAGE->requires->js_call_amd('tool_promptcoach/progress', 'init', [$session->id]);
        return self::waiting_notice($session) . $OUTPUT->render_from_template('tool_promptcoach/progress', [
            'sessionid' => $session->id,
            'stage' => $session->stage,
            'completed' => (int) $session->completed,
            'total' => $total,
            'percent' => min(100, round(100 * $session->completed / $total)),
        ]);
    }

    /**
     * A warning when background work queued a while ago has not started, which usually means cron
     * is not running.
     *
     * @param \stdClass $session
     * @return string HTML, empty when nothing is wrong
     */
    public static function waiting_notice(\stdClass $session): string {
        global $OUTPUT;
        $waiting = in_array($session->status, [session_manager::STATUS_QUEUED, session_manager::STATUS_GENERATING])
            && (int) $session->completed === 0
            && time() - (int) $session->timemodified > self::WAIT_WARNING;
        if (!$waiting) {
            return '';
        }
        $minutes = (int) floor((time() - (int) $session->timemodified) / 60);
        return $OUTPUT->notification(get_string('waitingforcron', 'tool_promptcoach', $minutes), 'warning', false);
    }

    /**
     * Original and changed text side by side, with removed and added words highlighted.
     *
     * The columns stack on narrow screens. Very long texts are compared by line instead.
     *
     * @param string|null $old original text
     * @param string|null $new changed text
     * @param string $newlabel heading of the changed column
     * @return string HTML
     */
    public static function compare(?string $old, ?string $new, string $newlabel): string {
        [$oldparts, $newparts] = self::diff_words((string) $old, (string) $new)
            ?? array_map(
                fn($lines) => self::lines_as_parts($lines),
                self::diff_lines((string) $old, (string) $new)
            );
        $column = fn(string $label, array $parts, string $tag, string $changedclass) => html_writer::div(
            html_writer::tag('h6', $label) . html_writer::tag(
                'pre',
                implode('', array_map(
                    fn($part) => $part[1] ? html_writer::tag($tag, s($part[0]), ['class' => $changedclass]) : s($part[0]),
                    $parts
                )),
                ['class' => 'border p-2 text-wrap', 'style' => 'white-space: pre-wrap;']
            ),
            'col-md-6'
        );
        return html_writer::div(
            $column(get_string('original', 'tool_promptcoach'), $oldparts, 'del', 'bg-danger-subtle')
                . $column($newlabel, $newparts, 'ins', 'bg-success-subtle text-decoration-none'),
            'row'
        );
    }

    /**
     * Mark which words of two texts are not in their longest common subsequence.
     *
     * The spaces between words are kept as unchanged parts, so the parts join up to the texts.
     *
     * @param string $old
     * @param string $new
     * @return array|null [old parts, new parts], each a list of [text, changed]; null when the texts are
     *     too long to compare word by word
     */
    public static function diff_words(string $old, string $new): ?array {
        $split = fn(string $text) => preg_split('/(\s+)/u', $text, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) ?: [];
        $a = $split($old);
        $b = $split($new);
        $isword = fn(string $part) => !preg_match('/^\s+$/u', $part);
        $wordsa = array_keys(array_filter($a, $isword));
        $wordsb = array_keys(array_filter($b, $isword));
        if (count($wordsa) * count($wordsb) > self::MAX_DIFF_CELLS) {
            return null;
        }
        [$keepa, $keepb] = self::common(
            array_map(fn($i) => $a[$i], $wordsa),
            array_map(fn($i) => $b[$i], $wordsb)
        );
        $parts = function (array $tokens, array $words, array $keep): array {
            $parts = array_map(fn($token) => [$token, false], $tokens);
            foreach ($words as $n => $i) {
                $parts[$i][1] = !$keep[$n];
            }
            return $parts;
        };
        return [$parts($a, $wordsa, $keepa), $parts($b, $wordsb, $keepb)];
    }

    /**
     * Mark which lines of two texts are not in their longest common subsequence, ignoring the
     * spaces around them.
     *
     * @param string $old
     * @param string $new
     * @return array [old lines, new lines], each a list of [text, changed]
     */
    public static function diff_lines(string $old, string $new): array {
        $a = preg_split('/\R/', $old);
        $b = preg_split('/\R/', $new);
        [$keepa, $keepb] = self::common(array_map('trim', $a), array_map('trim', $b));
        return [
            array_map(fn($line, $keep) => [$line, !$keep], $a, $keepa),
            array_map(fn($line, $keep) => [$line, !$keep], $b, $keepb),
        ];
    }

    /**
     * Lines from diff_lines() as parts of one text, with the line breaks between them.
     *
     * @param array $lines list of [text, changed]
     * @return array list of [text, changed]
     */
    private static function lines_as_parts(array $lines): array {
        $parts = [];
        foreach ($lines as $i => $line) {
            if ($i) {
                $parts[] = ["\n", false];
            }
            $parts[] = $line;
        }
        return $parts;
    }

    /**
     * Which items of two lists are in their longest common subsequence.
     *
     * @param string[] $a
     * @param string[] $b
     * @return array [bool[] for $a, bool[] for $b], true where the item is kept
     */
    private static function common(array $a, array $b): array {
        $n = count($a);
        $m = count($b);
        // Lengths of the longest common subsequence of the suffixes a[i..] and b[j..].
        $lcs = array_fill(0, $n + 1, array_fill(0, $m + 1, 0));
        for ($i = $n - 1; $i >= 0; $i--) {
            for ($j = $m - 1; $j >= 0; $j--) {
                $lcs[$i][$j] = $a[$i] === $b[$j]
                    ? $lcs[$i + 1][$j + 1] + 1
                    : max($lcs[$i + 1][$j], $lcs[$i][$j + 1]);
            }
        }
        $keepa = array_fill(0, $n, false);
        $keepb = array_fill(0, $m, false);
        for ($i = 0, $j = 0; $i < $n && $j < $m;) {
            if ($a[$i] === $b[$j]) {
                $keepa[$i++] = true;
                $keepb[$j++] = true;
            } else if ($lcs[$i + 1][$j] >= $lcs[$i][$j + 1]) {
                $i++;
            } else {
                $j++;
            }
        }
        return [$keepa, $keepb];
    }

    /**
     * The step a session is at: 1 cases, 2 coaching, 3 review the results, 4 save the prompt.
     *
     * A session whose prompt was saved has finished all four steps, so it returns 5.
     *
     * @param \stdClass $session
     * @return int
     */
    public static function current_step(\stdClass $session): int {
        return match ($session->status) {
            session_manager::STATUS_DRAFT, session_manager::STATUS_GENERATING => 1,
            session_manager::STATUS_DONE => $session->appliedquestionid ? 5 : 3,
            default => 2,
        };
    }

    /**
     * The steps of the session, with the current one marked and links to the steps reached.
     *
     * @param \stdClass $session
     * @return string HTML
     */
    public static function steps(\stdClass $session): string {
        global $OUTPUT;
        $current = self::current_step($session);
        $cases = new moodle_url('/admin/tool/promptcoach/cases.php', ['id' => $session->id]);
        $view = new moodle_url('/admin/tool/promptcoach/view.php', ['id' => $session->id]);
        $steps = [];
        foreach (['cases' => $cases, 'coach' => $view, 'review' => $view, 'save' => $view] as $name => $url) {
            $number = count($steps) + 1;
            $steps[] = [
                'number' => $number,
                'name' => get_string('step_' . $name, 'tool_promptcoach'),
                'url' => $number <= $current ? $url->out(false) : '',
                'iscurrent' => $number === $current,
                'iscomplete' => $number < $current,
            ];
        }
        return $OUTPUT->render_from_template('tool_promptcoach/steps', ['steps' => $steps]);
    }

    /**
     * The result of the coaching in plain words: why it stopped, the best prompt against the
     * original, and how the target model's marks compare with the expected marks.
     *
     * Empty while the session is queued or running, or before any iteration was scored.
     *
     * @param \stdClass $session
     * @param \stdClass[] $iterations the session's iterations
     * @return string HTML
     */
    public static function outcome(\stdClass $session, array $iterations): string {
        global $OUTPUT;
        $busy = in_array($session->status, [session_manager::STATUS_QUEUED, session_manager::STATUS_RUNNING]);
        $best = $iterations[$session->bestiterationid] ?? null;
        $baseline = current(array_filter($iterations, fn($iteration) => $iteration->iteration == 0)) ?: null;
        if ($busy || !$best || !$baseline) {
            return '';
        }
        $score = fn(?string $value) => self::percent($value);
        $paragraphs = [];
        if ($session->status === session_manager::STATUS_DONE && $session->stage) {
            $paragraphs[] = html_writer::tag('strong', s($session->stage));
        }

        if ($best->id == $baseline->id) {
            $target = session_manager::get_settings($session)['target'];
            $good = $best->trainscore !== null && (float) $best->trainscore >= $target
                && ($best->holdoutscore === null || (float) $best->holdoutscore >= $target);
            $paragraphs[] = get_string($good ? 'outcome_originalgood' : 'outcome_nobetter', 'tool_promptcoach');
        } else {
            $split = $best->holdoutscore !== null ? 'holdout' : 'train';
            $paragraphs[] = get_string('outcome_best_' . $split, 'tool_promptcoach', [
                'iteration' => $best->iteration,
                'from' => $score($baseline->{$split . 'score'}),
                'to' => $score($best->{$split . 'score'}),
                // The score on coached cases breaks ties, so it is shown with the score on unseen cases.
                'trainfrom' => $score($baseline->trainscore),
                'trainto' => $score($best->trainscore),
            ]);
        }

        $stats = evaluator::mark_stats($session, $best->id);
        if ($stats['marked']) {
            $original = evaluator::mark_stats($session, $baseline->id);
            $paragraphs[] = $best->id == $baseline->id || !$original['marked']
                ? get_string('outcome_exact', 'tool_promptcoach', $stats)
                : get_string('outcome_exact_compare', 'tool_promptcoach', $stats + [
                    'origexact' => $original['exact'],
                    'origmarked' => $original['marked'],
                ]);
            $avgdiff = round($stats['avgdiff'], 2);
            $bias = $avgdiff > 0 ? 'outcome_generous' : ($avgdiff < 0 ? 'outcome_harsh' : 'outcome_nobias');
            $paragraphs[] = get_string($bias, 'tool_promptcoach', format_float(abs($avgdiff), 2, true, true));
        }

        $message = implode('', array_map(fn($text) => html_writer::tag('p', $text, ['class' => 'mb-1']), $paragraphs));
        return $OUTPUT->heading(get_string('outcome', 'tool_promptcoach'), 3)
            . $OUTPUT->notification($message, $best->id == $baseline->id ? 'info' : 'success', false);
    }

    /**
     * A score from 0 to 1 as a whole percentage, or a dash for no score.
     *
     * @param float|string|null $score
     * @return string
     */
    public static function percent(float|string|null $score): string {
        return $score === null ? '-' : format_float((float) $score * 100, 0) . '%';
    }

    /**
     * The change between two scores from 0 to 1, in percentage points, such as "(+22)".
     *
     * @param float|string $to
     * @param float|string $from
     * @return string HTML
     */
    public static function change(float|string $to, float|string $from): string {
        $points = (int) round(((float) $to - (float) $from) * 100);
        return html_writer::span('(' . ($points > 0 ? '+' : '') . $points . ')', 'text-muted small');
    }

    /**
     * The best round's score, with its change from the original prompt's.
     *
     * The score on unseen cases is used, or the score on coached cases for a session without unseen cases.
     *
     * @param \stdClass|null $best best round
     * @param \stdClass|null $baseline round 0
     * @return string HTML, '-' without a scored best round
     */
    public static function best_score(?\stdClass $best, ?\stdClass $baseline): string {
        if (!$best || $best->trainscore === null) {
            return '-';
        }
        $field = $best->holdoutscore !== null ? 'holdoutscore' : 'trainscore';
        $html = self::percent($best->$field);
        if ($baseline && $baseline->id != $best->id && $baseline->$field !== null) {
            $html .= ' ' . self::change($best->$field, $baseline->$field);
        }
        return $html;
    }

    /**
     * A button that copies a text, such as a coached prompt to paste into a question by hand.
     *
     * @param string $text
     * @param string $id unique id for the hidden copy of the text
     * @param string $label lang string id of the button text
     * @return string HTML
     */
    public static function copy_button(string $text, string $id, string $label): string {
        global $PAGE;
        $PAGE->requires->js_amd_inline("require(['core/copy_to_clipboard']);");
        return html_writer::tag('textarea', s($text), [
            'id' => $id,
            'class' => 'visually-hidden',
            'readonly' => 'readonly',
            'tabindex' => '-1',
            'aria-hidden' => 'true',
        ]) . html_writer::tag('button', get_string($label, 'tool_promptcoach'), [
            'type' => 'button',
            'class' => 'btn btn-secondary btn-sm mb-2',
            'data-action' => 'copytoclipboard',
            'data-clipboard-target' => '#' . $id,
        ]);
    }

    /**
     * A prompt or mark scheme shown as preformatted text.
     *
     * @param string|null $text
     * @return string HTML
     */
    public static function pre(?string $text): string {
        return html_writer::tag('pre', s((string) $text), ['class' => 'border p-2 text-wrap', 'style' => 'white-space: pre-wrap;']);
    }
}
