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

/**
 * Coaching session results: progress, iterations and per-case results of one iteration.
 *
 * @package    tool_promptcoach
 * @copyright  2026 Marcus Green
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/adminlib.php');

use tool_promptcoach\case_manager;
use tool_promptcoach\coach_loop;
use tool_promptcoach\evaluator;
use tool_promptcoach\output\session_page;
use tool_promptcoach\scorer;
use tool_promptcoach\session_manager;

$id = required_param('id', PARAM_INT);
$action = optional_param('action', '', PARAM_ALPHA);
$iterationid = optional_param('iteration', 0, PARAM_INT);

admin_externalpage_setup('tool_promptcoach');
require_capability('tool/promptcoach:use', context_system::instance());

$session = $DB->get_record('tool_promptcoach_session', ['id' => $id], '*', MUST_EXIST);
$url = new moodle_url('/admin/tool/promptcoach/view.php', ['id' => $session->id]);
$PAGE->set_url($url);
$PAGE->navbar->add(format_string($session->name), $url);

if (in_array($action, ['start', 'cancel'])) {
    require_sesskey();
    if ($action === 'start') {
        coach_loop::queue($session, $USER->id);
        redirect($url, get_string('coachingqueued', 'tool_promptcoach'));
    }
    session_manager::cancel($session->id);
    redirect($url, get_string('sessioncancelled', 'tool_promptcoach'));
}

$iterations = $DB->get_records('tool_promptcoach_iteration', ['sessionid' => $session->id], 'iteration');
$selected = $iterations[$iterationid] ?? $iterations[$session->bestiterationid] ?? (end($iterations) ?: null);

echo $OUTPUT->header();
echo $OUTPUT->heading(format_string($session->name));
echo session_page::summary($session);
echo session_page::original_prompt($session);

if ($session->lasterror) {
    echo $OUTPUT->notification(get_string('taskfailed', 'tool_promptcoach', s($session->lasterror)), 'error');
}

echo html_writer::start_div('d-flex flex-wrap gap-2 mb-3');
if (in_array($session->status, [session_manager::STATUS_QUEUED, session_manager::STATUS_RUNNING])) {
    echo $OUTPUT->single_button(new moodle_url($url, ['action' => 'cancel', 'sesskey' => sesskey()]), get_string('cancel'));
} else if (in_array($session->status, coach_loop::STARTABLE)) {
    echo $OUTPUT->single_button(
        new moodle_url($url, ['action' => 'start', 'sesskey' => sesskey()]),
        get_string($iterations ? 'resumecoaching' : 'startcoaching', 'tool_promptcoach'),
        'post',
        ['type' => single_button::BUTTON_PRIMARY]
    );
}
echo $OUTPUT->single_button(
    new moodle_url('/admin/tool/promptcoach/cases.php', ['id' => $session->id]),
    get_string('cases', 'tool_promptcoach'),
    'get'
);
if (session_manager::models_changeable($session)) {
    echo $OUTPUT->single_button(
        new moodle_url('/admin/tool/promptcoach/models.php', ['id' => $session->id]),
        get_string('changemodels', 'tool_promptcoach'),
        'get'
    );
}
echo html_writer::end_div();

if (in_array($session->status, [session_manager::STATUS_QUEUED, session_manager::STATUS_RUNNING])) {
    echo session_page::progress($session);
}

if (!$iterations) {
    echo $OUTPUT->notification(get_string('noiterations', 'tool_promptcoach'), 'info');
    echo $OUTPUT->footer();
    die();
}

$score = fn(?string $value) => $value === null ? '-' : format_float((float) $value, 2);

// Iterations.
echo $OUTPUT->heading(get_string('iterations', 'tool_promptcoach'), 3);
$table = new html_table();
$table->attributes['class'] = 'generaltable table-sm';
$table->head = [
    get_string('iteration', 'tool_promptcoach'),
    get_string('trainscore', 'tool_promptcoach'),
    get_string('holdoutscore', 'tool_promptcoach'),
    get_string('rationale', 'tool_promptcoach'),
    get_string('coachtokens', 'tool_promptcoach'),
];
foreach ($iterations as $iteration) {
    $label = html_writer::link(new moodle_url($url, ['iteration' => $iteration->id]), $iteration->iteration);
    if ($iteration->id == $session->bestiterationid) {
        $label .= ' ' . html_writer::span(get_string('best', 'tool_promptcoach'), 'badge bg-success text-bg-success');
    }
    $rationale = $iteration->iteration == 0 ? get_string('refine_original', 'tool_promptcoach') : s((string) $iteration->rationale);
    if ($iteration->error !== null) {
        $rationale = html_writer::span(get_string('rewritefailed', 'tool_promptcoach', s($iteration->error)), 'text-danger');
    }
    $row = new html_table_row([
        $label,
        $score($iteration->trainscore),
        $score($iteration->holdoutscore),
        $rationale,
        $iteration->coachprompttokens === null ? '' : $iteration->coachprompttokens . ' / ' . $iteration->coachcompletiontokens,
    ]);
    if ($selected && $iteration->id == $selected->id) {
        $row->attributes['class'] = 'table-active';
    }
    $table->data[] = $row;
}
echo html_writer::table($table);

if (!$selected) {
    echo $OUTPUT->footer();
    die();
}

// Selected iteration.
echo $OUTPUT->heading(get_string('iterationdetail', 'tool_promptcoach', $selected->iteration), 3);
echo html_writer::tag('h5', get_string('aiprompt', 'tool_promptcoach')) . session_page::pre($selected->aiprompt);
if ((string) $selected->markscheme !== (string) $session->origmarkscheme) {
    echo html_writer::tag('h5', get_string('markscheme', 'tool_promptcoach')) . session_page::pre($selected->markscheme);
}

$results = [];
foreach ($DB->get_records('tool_promptcoach_result', ['iterationid' => $selected->id], 'attempt') as $result) {
    $results[$result->caseid][] = $result;
}
$casescores = evaluator::score($session, $selected->id)['cases'];
$weights = evaluator::weights();
$mark = fn(float $fraction) => html_writer::div(get_string('markoutof', 'tool_promptcoach', [
    'mark' => format_float($fraction * $session->defaultmark, -1),
    'max' => format_float($session->defaultmark, -1),
]), 'fw-bold');
$feedback = fn(?string $text) => format_text((string) $text, FORMAT_HTML, ['context' => context_system::instance()]);

$table = new html_table();
$table->attributes['class'] = 'generaltable table-sm';
$table->head = [
    get_string('response', 'tool_promptcoach'),
    get_string('split', 'tool_promptcoach'),
    get_string('expected', 'tool_promptcoach'),
    get_string('studentresult', 'tool_promptcoach'),
    get_string('judgement', 'tool_promptcoach'),
    get_string('casescore', 'tool_promptcoach') . $OUTPUT->help_icon('casescore', 'tool_promptcoach', '', [
        'markweight' => format_float($weights[0] * 100, 0),
        'feedbackweight' => format_float((1 - $weights[0]) * 100, 0),
        'sdweight' => format_float($weights[1], 2),
    ]),
];
foreach (case_manager::get_cases($session->id) as $case) {
    $cell = [];
    $judge = [];
    foreach ($results[$case->id] ?? [] as $result) {
        if ($result->skipped) {
            $cell[] = html_writer::span(get_string('skipped', 'tool_promptcoach', s($result->feedback)), 'text-muted');
            continue;
        }
        if ($result->error !== null) {
            $cell[] = html_writer::span(s($result->error), 'text-danger');
            continue;
        }
        $cell[] = $mark((float) $result->fraction) . $feedback($result->feedback);
        if ($result->judgescore !== null) {
            $judge[] = $result->judgescore . '/' . scorer::JUDGE_MAX . ' ' . s((string) $result->judgereason);
        }
    }
    $table->data[] = [
        html_writer::div(
            s(shorten_text($case->response, 300)),
            'text-break',
            ['style' => 'white-space: pre-wrap; max-width: 25em;']
        ),
        get_string('split_' . $case->split, 'tool_promptcoach'),
        $mark((float) $case->expectedfraction) . s((string) $case->expectedfeedback),
        implode('<hr class="my-1">', $cell),
        implode('<br>', $judge),
        isset($casescores[$case->id]) ? format_float($casescores[$case->id], 2) : '-',
    ];
}
echo html_writer::table($table);
echo $OUTPUT->footer();
