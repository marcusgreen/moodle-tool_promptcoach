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

// phpcs:ignore moodle.Files.RequireLogin.Missing -- access::setup_page() calls require_login().
require_once(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/adminlib.php');
require_once($CFG->libdir . '/questionlib.php');

use tool_promptcoach\applier;
use tool_promptcoach\case_manager;
use tool_promptcoach\coach_loop;
use tool_promptcoach\evaluator;
use tool_promptcoach\local\access;
use tool_promptcoach\output\session_page;
use tool_promptcoach\scorer;
use tool_promptcoach\session_manager;

$id = required_param('id', PARAM_INT);
$action = optional_param('action', '', PARAM_ALPHA);
$iterationid = optional_param('iteration', 0, PARAM_INT);
$onlymismatch = optional_param('mismatch', 0, PARAM_BOOL);

$session = $DB->get_record('tool_promptcoach_session', ['id' => $id], '*', MUST_EXIST);
$url = new moodle_url('/admin/tool/promptcoach/view.php', ['id' => $session->id]);
access::setup_session_page($session, $url);
$PAGE->navbar->add(format_string($session->name), $url);

// A session that cannot be started goes back to its page, which shows how to fix the problem.
$refusestart = function () use ($session, $url): void {
    if ($problem = case_manager::confirm_problem($session)) {
        $message = get_string($problem, 'tool_promptcoach', ['max' => get_config('tool_promptcoach', 'maxcalls')]);
        redirect($url, $message, null, \core\output\notification::NOTIFY_ERROR);
    }
};

if (in_array($action, ['start', 'cancel'])) {
    require_sesskey();
    if ($action === 'start') {
        $refusestart();
        coach_loop::queue($session, $USER->id);
        redirect($url, get_string('coachingqueued', 'tool_promptcoach'));
    }
    session_manager::cancel($session->id);
    redirect($url, get_string('sessioncancelled', 'tool_promptcoach'));
}

if ($action === 'rerun' && $session->status === session_manager::STATUS_DONE) {
    // Check before the reset, so a session that cannot start keeps its results.
    $refusestart();
    if (optional_param('confirm', 0, PARAM_BOOL) && confirm_sesskey()) {
        session_manager::reset($session->id);
        coach_loop::queue($DB->get_record('tool_promptcoach_session', ['id' => $session->id], '*', MUST_EXIST), $USER->id);
        redirect($url, get_string('coachingqueued', 'tool_promptcoach'));
    }
    echo $OUTPUT->header();
    echo $OUTPUT->confirm(
        get_string('confirmrerun', 'tool_promptcoach'),
        new moodle_url($url, ['action' => 'rerun', 'confirm' => 1, 'sesskey' => sesskey()]),
        $url
    );
    echo $OUTPUT->footer();
    die();
}

$iterations = $DB->get_records('tool_promptcoach_iteration', ['sessionid' => $session->id], 'iteration');

if ($action === 'apply' && isset($iterations[$iterationid])) {
    $iteration = $iterations[$iterationid];
    applier::require_can_apply($session);
    if ($problem = applier::apply_problem($session, $iteration)) {
        redirect($url, get_string($problem, 'tool_promptcoach'), null, \core\output\notification::NOTIFY_ERROR);
    }
    $applyurl = new moodle_url($url, ['iteration' => $iteration->id]);
    if (optional_param('confirm', 0, PARAM_BOOL) && confirm_sesskey()) {
        applier::apply($session, $iteration);
        redirect($applyurl, get_string('applied', 'tool_promptcoach'), null, \core\output\notification::NOTIFY_SUCCESS);
    }
    echo $OUTPUT->header();
    echo $OUTPUT->confirm(
        get_string('confirmapply', 'tool_promptcoach', [
            'iteration' => $iteration->iteration,
            'question' => format_string($session->questionname),
        ]),
        new moodle_url($applyurl, ['action' => 'apply', 'confirm' => 1, 'sesskey' => sesskey()]),
        $applyurl
    );
    echo $OUTPUT->footer();
    die();
}

$selected = $iterations[$iterationid] ?? $iterations[$session->bestiterationid] ?? (end($iterations) ?: null);

echo $OUTPUT->header();
echo session_page::back_link();
echo $OUTPUT->heading(format_string($session->name));
echo session_page::steps($session);
echo session_page::summary($session);

if ($session->lasterror) {
    echo $OUTPUT->notification(get_string('taskfailed', 'tool_promptcoach', s($session->lasterror)), 'error');
}

$startable = in_array($session->status, coach_loop::STARTABLE);
$problem = $startable || $session->status === session_manager::STATUS_DONE ? case_manager::confirm_problem($session) : null;
if ($problem) {
    echo session_page::problem_notice($session, $problem);
}
echo html_writer::start_div('d-flex flex-wrap gap-2 mb-3');
if (in_array($session->status, [session_manager::STATUS_QUEUED, session_manager::STATUS_RUNNING])) {
    echo $OUTPUT->single_button(new moodle_url($url, ['action' => 'cancel', 'sesskey' => sesskey()]), get_string('cancel'));
} else if ($startable) {
    echo $OUTPUT->single_button(
        new moodle_url($url, ['action' => 'start', 'sesskey' => sesskey()]),
        get_string($iterations ? 'resumecoaching' : 'startcoaching', 'tool_promptcoach'),
        'post',
        ['type' => single_button::BUTTON_PRIMARY, 'disabled' => (bool) $problem]
    );
} else if ($session->status === session_manager::STATUS_DONE) {
    echo $OUTPUT->single_button(
        new moodle_url($url, ['action' => 'rerun']),
        get_string('rerun', 'tool_promptcoach'),
        'get',
        ['disabled' => (bool) $problem]
    );
}
echo $OUTPUT->single_button(
    new moodle_url('/admin/tool/promptcoach/cases.php', ['id' => $session->id]),
    get_string('cases', 'tool_promptcoach'),
    'get'
);
if (session_manager::models_changeable($session)) {
    echo $OUTPUT->single_button(
        new moodle_url('/admin/tool/promptcoach/edit.php', ['id' => $session->id]),
        get_string('editsettings', 'tool_promptcoach'),
        'get'
    );
}
if (access::can_choose_models() && session_manager::models_changeable($session)) {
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
    echo session_page::original_prompt($session);
    echo $OUTPUT->notification(get_string('noiterations', 'tool_promptcoach'), 'info');
    echo $OUTPUT->footer();
    die();
}

echo session_page::outcome($session, $iterations);

$score = fn(?string $value) => $value === null ? '-' : format_float((float) $value, 2);
// Change of a score from the original prompt's, for the later iterations.
$baseline = current(array_filter($iterations, fn($iteration) => $iteration->iteration == 0)) ?: null;
$change = function (\stdClass $iteration, string $field) use ($baseline): string {
    if (!$baseline || $iteration->iteration == 0 || $iteration->$field === null || $baseline->$field === null) {
        return '';
    }
    $diff = round((float) $iteration->$field - (float) $baseline->$field, 2);
    return ' ' . html_writer::span('(' . ($diff > 0 ? '+' : '') . format_float($diff, 2) . ')', 'text-muted small');
};

// Iterations.
echo $OUTPUT->heading(get_string('iterations', 'tool_promptcoach'), 3);
$table = new html_table();
$table->attributes['class'] = 'generaltable table-sm';
$table->head = [
    get_string('iteration', 'tool_promptcoach'),
    get_string('trainscore', 'tool_promptcoach') . $OUTPUT->help_icon('trainscore', 'tool_promptcoach'),
    get_string('holdoutscore', 'tool_promptcoach') . $OUTPUT->help_icon('holdoutscore', 'tool_promptcoach'),
    get_string('rationale', 'tool_promptcoach'),
];
// Token counts matter to whoever chooses the models and pays for them.
$showtokens = access::can_choose_models();
if ($showtokens) {
    $table->head[] = get_string('coachtokens', 'tool_promptcoach');
}
foreach ($iterations as $iteration) {
    $label = html_writer::link(
        new moodle_url($url, ['iteration' => $iteration->id] + ($onlymismatch ? ['mismatch' => 1] : [])),
        $iteration->iteration
    );
    if ($iteration->id == $session->bestiterationid) {
        $label .= ' ' . html_writer::span(get_string('best', 'tool_promptcoach'), 'badge bg-success text-bg-success');
    }
    $rationale = $iteration->iteration == 0 ? get_string('originalprompt', 'tool_promptcoach') : s((string) $iteration->rationale);
    if ($iteration->error !== null) {
        $rationale = html_writer::span(get_string('rewritefailed', 'tool_promptcoach', s($iteration->error)), 'text-danger');
    }
    $cells = [
        $label,
        $score($iteration->trainscore) . $change($iteration, 'trainscore'),
        $score($iteration->holdoutscore) . $change($iteration, 'holdoutscore'),
        $rationale,
    ];
    if ($showtokens) {
        $cells[] = $iteration->coachprompttokens === null
            ? ''
            : $iteration->coachprompttokens . ' / ' . $iteration->coachcompletiontokens;
    }
    $row = new html_table_row($cells);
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
if ($session->appliedquestionid) {
    echo $OUTPUT->notification(get_string('appliedinfo', 'tool_promptcoach', $session->appliedquestionid), 'info');
}
if (applier::enabled() && !in_array($session->status, [session_manager::STATUS_QUEUED, session_manager::STATUS_RUNNING])) {
    if ($problem = applier::apply_problem($session, $selected)) {
        echo html_writer::div(get_string($problem, 'tool_promptcoach'), 'text-muted mb-2');
    } else if (question_has_capability_on($session->questionid, 'edit')) {
        echo $OUTPUT->single_button(
            new moodle_url($url, ['action' => 'apply', 'iteration' => $selected->id]),
            get_string('apply', 'tool_promptcoach'),
            'get'
        );
    }
}
echo html_writer::tag('h5', get_string('aiprompt', 'tool_promptcoach'));
echo session_page::copy_button((string) $selected->aiprompt, 'tool_promptcoach_copyprompt', 'copyprompt');
if ($selected->iteration == 0) {
    echo session_page::pre($selected->aiprompt);
} else {
    echo html_writer::div(get_string('changeshighlighted', 'tool_promptcoach'), 'text-muted small mb-2');
    $newlabel = get_string('iterationdetail', 'tool_promptcoach', $selected->iteration);
    echo session_page::compare($session->origaiprompt, $selected->aiprompt, $newlabel);
    if ((string) $selected->markscheme !== (string) $session->origmarkscheme) {
        echo html_writer::tag('h5', get_string('markscheme', 'tool_promptcoach'));
        echo session_page::copy_button((string) $selected->markscheme, 'tool_promptcoach_copymarkscheme', 'copymarkscheme');
        echo session_page::compare($session->origmarkscheme, $selected->markscheme, $newlabel);
    }
}

$resultsbycase = function (int $iterationid) use ($DB): array {
    $results = [];
    foreach ($DB->get_records('tool_promptcoach_result', ['iterationid' => $iterationid], 'attempt') as $result) {
        $results[$result->caseid][] = $result;
    }
    return $results;
};
$results = $resultsbycase($selected->id);
// The original prompt's marks are shown next to a rewrite's, to see which cases it fixed or broke.
$baselineresults = $baseline && $baseline->id != $selected->id ? $resultsbycase($baseline->id) : null;
$scores = evaluator::score($session, $selected->id);
$casescores = $scores['cases'];
$weights = evaluator::weights();
// A mark, and for the target model's marks whether it is the expected one, with an icon so the
// colour is not the only sign.
$mark = function (float $fraction, ?bool $matches = null) use ($session, $OUTPUT): string {
    $text = get_string('markoutof', 'tool_promptcoach', [
        'mark' => format_float($fraction * $session->defaultmark, 2, true, true),
        'max' => format_float($session->defaultmark, -1),
    ]);
    if ($matches === null) {
        return html_writer::div($text, 'fw-bold');
    }
    $icon = $matches
        ? $OUTPUT->pix_icon('i/valid', get_string('markmatches', 'tool_promptcoach'))
        : $OUTPUT->pix_icon('i/invalid', get_string('markdiffers', 'tool_promptcoach'));
    return html_writer::div($icon . $text, 'fw-bold ' . ($matches ? 'text-success' : 'text-danger'));
};
$matches = fn(\stdClass $result, \stdClass $case) =>
    abs(((float) $result->fraction - (float) $case->expectedfraction) * $session->defaultmark) < 0.005;
// The marks of one case's attempts, without the feedback.
$marksonly = function (array $attempts, \stdClass $case) use ($mark, $matches): string {
    $marks = [];
    foreach ($attempts as $result) {
        if ($result->skipped) {
            $marks[] = html_writer::span(get_string('notmarked', 'tool_promptcoach'), 'text-muted');
        } else if ($result->error !== null) {
            $marks[] = html_writer::span(get_string('error'), 'text-danger');
        } else {
            $marks[] = $mark((float) $result->fraction, $matches($result, $case));
        }
    }
    return implode('', $marks);
};
$feedback = fn(?string $text) => format_text((string) $text, FORMAT_HTML, ['context' => $PAGE->context]);

$table = new html_table();
$table->attributes['class'] = 'generaltable table-sm';
$table->head = [
    get_string('casenumber', 'tool_promptcoach'),
    get_string('response', 'tool_promptcoach'),
    get_string('split', 'tool_promptcoach') . $OUTPUT->help_icon('split', 'tool_promptcoach'),
    get_string('expected', 'tool_promptcoach'),
    get_string('targetresult', 'tool_promptcoach'),
    ...($baselineresults === null ? [] : [get_string('originalprompt', 'tool_promptcoach')]),
    get_string('judgement', 'tool_promptcoach'),
    get_string('casescore', 'tool_promptcoach') . $OUTPUT->help_icon('casescore', 'tool_promptcoach', '', [
        'markweight' => format_float($weights[0] * 100, 0),
        'feedbackweight' => format_float((1 - $weights[0]) * 100, 0),
        'sdweight' => format_float($weights[1], 2),
    ]),
];
// Totals per split for the summary rows: mark differences, exact matches and judge scores.
$totals = [];
foreach ([case_manager::SPLIT_TRAIN, case_manager::SPLIT_HOLDOUT] as $split) {
    $totals[$split] = ['cases' => 0, 'diffs' => [], 'exact' => 0, 'judge' => []];
}
$number = 0;
$mismatches = 0;
foreach (case_manager::get_cases($session->id) as $case) {
    $number++;
    $cell = [];
    $judge = [];
    $mismatch = false;
    $total = &$totals[$case->split];
    $total['cases']++;
    foreach ($results[$case->id] ?? [] as $result) {
        if ($result->skipped) {
            $cell[] = html_writer::span(get_string('skipped', 'tool_promptcoach', s($result->feedback)), 'text-muted');
            continue;
        }
        if ($result->error !== null) {
            $cell[] = html_writer::span(s($result->error), 'text-danger');
            $mismatch = true;
            continue;
        }
        $exact = $matches($result, $case);
        $cell[] = $mark((float) $result->fraction, $exact) . $feedback($result->feedback);
        $total['diffs'][] = ((float) $result->fraction - (float) $case->expectedfraction) * $session->defaultmark;
        if ($exact) {
            $total['exact']++;
        } else {
            $mismatch = true;
        }
        if ($result->judgescore !== null) {
            $total['judge'][] = (int) $result->judgescore;
            $judge[] = $result->judgescore . '/' . scorer::JUDGE_MAX . ' ' . s((string) $result->judgereason);
        }
    }
    $mismatches += (int) $mismatch;
    // The summary rows still count every case, so only the row is left out.
    if ($onlymismatch && !$mismatch) {
        continue;
    }
    $table->data[] = [
        $number,
        html_writer::div(
            s(shorten_text($case->response, 300)),
            'text-break',
            ['style' => 'white-space: pre-wrap; max-width: 25em;']
        ),
        get_string('split_' . $case->split, 'tool_promptcoach'),
        $mark((float) $case->expectedfraction) . s((string) $case->expectedfeedback),
        implode('<hr class="my-1">', $cell),
        ...($baselineresults === null ? [] : [$marksonly($baselineresults[$case->id] ?? [], $case)]),
        implode('<br>', $judge),
        isset($casescores[$case->id]) ? format_float($casescores[$case->id], 2) : '-',
    ];
}
unset($total);
foreach ($totals as $split => $total) {
    if (!$total['cases']) {
        continue;
    }
    $marked = count($total['diffs']);
    $target = [];
    if ($marked) {
        $avgdiff = round(array_sum($total['diffs']) / $marked, 2);
        $signed = ($avgdiff > 0 ? '+' : '') . format_float($avgdiff, 2, true, true);
        $target[] = get_string('summary_markdiff', 'tool_promptcoach', $signed);
        $target[] = get_string('summary_exact', 'tool_promptcoach', ['exact' => $total['exact'], 'marked' => $marked]);
    }
    $judgeavg = $total['judge']
        ? get_string('summary_judge', 'tool_promptcoach', [
            'score' => format_float(array_sum($total['judge']) / count($total['judge']), 1, true, true),
            'max' => scorer::JUDGE_MAX,
        ])
        : '';
    $row = new html_table_row([
        '',
        get_string('summary_cases', 'tool_promptcoach', $total['cases']),
        get_string('split_' . $split, 'tool_promptcoach'),
        '',
        implode('<br>', $target),
        ...($baselineresults === null ? [] : ['']),
        $judgeavg,
        $scores[$split] === null ? '-' : format_float($scores[$split], 2),
    ]);
    $row->attributes['class'] = 'table-secondary fw-bold';
    $table->data[] = $row;
}
$detailurl = new moodle_url($url, ['iteration' => $selected->id]);
if ($onlymismatch) {
    echo html_writer::div(html_writer::link($detailurl, get_string('showallcases', 'tool_promptcoach')), 'mb-2');
} else if ($mismatches) {
    echo html_writer::div(html_writer::link(
        new moodle_url($detailurl, ['mismatch' => 1]),
        get_string('showmismatches', 'tool_promptcoach', $mismatches)
    ), 'mb-2');
}
echo html_writer::table($table);
echo $OUTPUT->footer();
