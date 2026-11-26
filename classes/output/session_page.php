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
     * A prompt or mark scheme shown as preformatted text.
     *
     * @param string|null $text
     * @return string HTML
     */
    public static function pre(?string $text): string {
        return html_writer::tag('pre', s((string) $text), ['class' => 'border p-2 text-wrap', 'style' => 'white-space: pre-wrap;']);
    }
}
