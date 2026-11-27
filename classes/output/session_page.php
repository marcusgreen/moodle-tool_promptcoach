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
        ), 'mb-2');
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
            get_string('estimatedcalls', 'tool_promptcoach') => session_manager::estimate_calls(
                count($cases),
                session_manager::get_settings($session)
            ),
        ];
        $dl = '';
        foreach ($items as $term => $value) {
            $dl .= html_writer::tag('dt', $term, ['class' => 'col-sm-3']) . html_writer::tag('dd', $value, ['class' => 'col-sm-9']);
        }
        return html_writer::tag('dl', $dl, ['class' => 'row']);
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
        return $OUTPUT->render_from_template('tool_promptcoach/progress', [
            'sessionid' => $session->id,
            'stage' => $session->stage,
            'completed' => (int) $session->completed,
            'total' => $total,
            'percent' => min(100, round(100 * $session->completed / $total)),
        ]);
    }

    /**
     * Original and changed text side by side, with removed and added lines highlighted.
     *
     * The columns stack on narrow screens.
     *
     * @param string|null $old original text
     * @param string|null $new changed text
     * @param string $newlabel heading of the changed column
     * @return string HTML
     */
    public static function compare(?string $old, ?string $new, string $newlabel): string {
        [$oldlines, $newlines] = self::diff_lines((string) $old, (string) $new);
        $column = fn(string $label, array $lines, string $changedclass) => html_writer::div(
            html_writer::tag('h6', $label) . html_writer::tag(
                'pre',
                implode('', array_map(fn($line) => html_writer::span(
                    s($line[0]) === '' ? '&nbsp;' : s($line[0]),
                    'd-block' . ($line[1] ? ' ' . $changedclass : '')
                ), $lines)),
                ['class' => 'border p-2 text-wrap', 'style' => 'white-space: pre-wrap;']
            ),
            'col-md-6'
        );
        return html_writer::div(
            $column(get_string('original', 'tool_promptcoach'), $oldlines, 'bg-danger-subtle')
                . $column($newlabel, $newlines, 'bg-success-subtle'),
            'row'
        );
    }

    /**
     * Mark which lines of two texts are not in their longest common subsequence.
     *
     * @param string $old
     * @param string $new
     * @return array [old lines, new lines], each a list of [text, changed]
     */
    public static function diff_lines(string $old, string $new): array {
        $a = preg_split('/\R/', $old);
        $b = preg_split('/\R/', $new);
        $n = count($a);
        $m = count($b);
        // Lengths of the longest common subsequence of the suffixes a[i..] and b[j..].
        $lcs = array_fill(0, $n + 1, array_fill(0, $m + 1, 0));
        for ($i = $n - 1; $i >= 0; $i--) {
            for ($j = $m - 1; $j >= 0; $j--) {
                $lcs[$i][$j] = trim($a[$i]) === trim($b[$j])
                    ? $lcs[$i + 1][$j + 1] + 1
                    : max($lcs[$i + 1][$j], $lcs[$i][$j + 1]);
            }
        }
        $oldlines = array_map(fn($line) => [$line, true], $a);
        $newlines = array_map(fn($line) => [$line, true], $b);
        for ($i = 0, $j = 0; $i < $n && $j < $m;) {
            if (trim($a[$i]) === trim($b[$j])) {
                $oldlines[$i++][1] = false;
                $newlines[$j++][1] = false;
            } else if ($lcs[$i + 1][$j] >= $lcs[$i][$j + 1]) {
                $i++;
            } else {
                $j++;
            }
        }
        return [$oldlines, $newlines];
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
