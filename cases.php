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
 * Build and review the test cases of a coaching session.
 *
 * @package    tool_promptcoach
 * @copyright  2026 Marcus Green
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// phpcs:ignore moodle.Files.RequireLogin.Missing -- access::setup_page() calls require_login().
require_once(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/adminlib.php');

use tool_promptcoach\case_generator;
use tool_promptcoach\case_manager;
use tool_promptcoach\coach_loop;
use tool_promptcoach\form\case_form;
use tool_promptcoach\form\generate_form;
use tool_promptcoach\local\access;
use tool_promptcoach\output\case_editable;
use tool_promptcoach\output\guide;
use tool_promptcoach\output\session_page;
use tool_promptcoach\session_manager;

$id = required_param('id', PARAM_INT);
$action = optional_param('action', '', PARAM_ALPHA);
$caseid = optional_param('caseid', 0, PARAM_INT);
$confirm = optional_param('confirm', 0, PARAM_BOOL);

$session = $DB->get_record('tool_promptcoach_session', ['id' => $id], '*', MUST_EXIST);
$settings = session_manager::get_settings($session);
$url = new moodle_url('/admin/tool/promptcoach/cases.php', ['id' => $session->id]);
access::setup_session_page($session, $url);
$PAGE->navbar->add(format_string($session->name), $url);
$isdraft = $session->status === session_manager::STATUS_DRAFT;

// Simple state changes.
if (in_array($action, ['splits', 'confirm', 'reopen', 'cancel'])) {
    require_sesskey();
    $message = null;
    if ($action === 'splits') {
        case_manager::assign_splits($session, $settings['holdout']);
        $message = get_string('splitsassigned', 'tool_promptcoach');
    } else if ($action === 'confirm') {
        // Confirming and starting are one step: a confirmed session has nothing else to do first.
        $assigned = case_manager::confirm($session);
        coach_loop::queue($DB->get_record('tool_promptcoach_session', ['id' => $session->id], '*', MUST_EXIST), $USER->id);
        $message = get_string('coachingqueued', 'tool_promptcoach');
        if ($assigned) {
            $message = get_string('casesconfirmed_splits', 'tool_promptcoach', $settings['holdout']) . ' ' . $message;
        }
        redirect(new moodle_url('/admin/tool/promptcoach/view.php', ['id' => $session->id]), $message);
    } else if ($action === 'reopen') {
        case_manager::reopen($session);
    } else {
        session_manager::cancel($session->id);
        $message = get_string('sessioncancelled', 'tool_promptcoach');
    }
    redirect($url, $message);
}

// Actions on the cases ticked in the table.
if ($action === 'bulk') {
    require_sesskey();
    $caseids = optional_param_array('caseids', [], PARAM_INT);
    if (!$caseids) {
        redirect($url, get_string('nocasesselected', 'tool_promptcoach'), null, \core\output\notification::NOTIFY_WARNING);
    }
    if (optional_param('bulkaccept', '', PARAM_RAW) !== '') {
        $accepted = case_manager::accept($session, $caseids);
        redirect($url, get_string('casesaccepted', 'tool_promptcoach', $accepted));
    }
    echo $OUTPUT->header();
    echo $OUTPUT->confirm(
        get_string('confirmdeletecases', 'tool_promptcoach', count($caseids)),
        new moodle_url($url, ['action' => 'bulkdelete', 'caseids' => implode(',', $caseids), 'sesskey' => sesskey()]),
        $url
    );
    echo $OUTPUT->footer();
    die();
}
if ($action === 'bulkdelete') {
    require_sesskey();
    $caseids = array_filter(array_map('intval', explode(',', required_param('caseids', PARAM_SEQUENCE))));
    foreach ($caseids as $deleteid) {
        case_manager::delete($session, $deleteid);
    }
    redirect($url, get_string('casesdeleted', 'tool_promptcoach', count($caseids)));
}

if ($action === 'delete' && $caseid) {
    $case = $DB->get_record('tool_promptcoach_case', ['id' => $caseid, 'sessionid' => $session->id], '*', MUST_EXIST);
    if ($confirm) {
        require_sesskey();
        case_manager::delete($session, $case->id);
        redirect($url);
    }
    echo $OUTPUT->header();
    echo $OUTPUT->confirm(
        get_string('confirmdeletecase', 'tool_promptcoach', s(shorten_text($case->response, 100))),
        new moodle_url($url, ['action' => 'delete', 'caseid' => $case->id, 'confirm' => 1, 'sesskey' => sesskey()]),
        $url
    );
    echo $OUTPUT->footer();
    die();
}

// Add or edit a case.
if ($action === 'edit' && $isdraft) {
    $case = $caseid
        ? $DB->get_record('tool_promptcoach_case', ['id' => $caseid, 'sessionid' => $session->id], '*', MUST_EXIST)
        : null;
    $form = new case_form($url, [
        'sessionid' => $session->id,
        'defaultmark' => $session->defaultmark,
        'isanchor' => !$case || $case->source === case_manager::SOURCE_ANCHOR,
    ]);
    if ($form->is_cancelled()) {
        redirect($url);
    }
    if ($data = $form->get_data()) {
        case_manager::save($session, (object) [
            'id' => $case->id ?? 0,
            'response' => $data->response,
            'expectedfraction' => $session->defaultmark > 0 ? $data->expectedmark / $session->defaultmark : 0,
            'expectedfeedback' => $data->expectedfeedback,
            'category' => $data->category,
            'split' => $data->split ?? case_manager::SPLIT_TRAIN,
            'locked' => $data->locked ?? 1,
        ]);
        redirect($url, get_string('casesaved', 'tool_promptcoach'));
    }
    if ($case) {
        $form->set_data([
            'caseid' => $case->id,
            'response' => $case->response,
            'expectedmark' => format_float($case->expectedfraction * $session->defaultmark, 2, true, true),
            'expectedfeedback' => $case->expectedfeedback,
            'category' => (string) $case->category,
            'split' => $case->split,
            'locked' => $case->locked,
        ]);
    }
    echo $OUTPUT->header();
    echo $OUTPUT->heading(get_string($case ? 'editcase' : 'addanchor', 'tool_promptcoach'));
    if (!$case) {
        echo html_writer::tag('p', get_string('addanchor_desc', 'tool_promptcoach') . ' '
            . guide::link('your-own-examples', 'readmore'));
    }
    $form->display();
    echo $OUTPUT->footer();
    die();
}

// Generation form.
$generateform = null;
if ($isdraft) {
    $generateform = new generate_form($url, [
        'sessionid' => $session->id,
        'casecount' => $settings['casecount'],
        'toimport' => count(case_generator::samples_to_import($session)),
    ]);
    if ($action === 'generate' && ($data = $generateform->get_data())) {
        $categories = array_keys(array_filter((array) ($data->categories ?? [])));
        session_manager::queue_generation($session, (int) $data->count, !empty($data->import), $USER->id, $categories);
        redirect($url, get_string('generationqueued', 'tool_promptcoach'));
    }
}

$cases = case_manager::get_cases($session->id);

echo $OUTPUT->header();
echo session_page::back_link();
echo $OUTPUT->heading(format_string($session->name));
echo session_page::steps($session);
echo session_page::summary($session);

echo session_page::original_prompt($session);

if ($session->lasterror) {
    $failure = $isdraft ? 'generationfailed' : 'taskfailed';
    echo $OUTPUT->notification(get_string($failure, 'tool_promptcoach', s($session->lasterror)), 'error');
}

if ($session->status === session_manager::STATUS_GENERATING) {
    echo session_page::progress($session);
    echo $OUTPUT->single_button(new moodle_url($url, ['action' => 'cancel', 'sesskey' => sesskey()]), get_string('cancel'));
}

if ($isdraft) {
    echo html_writer::start_div('d-flex flex-wrap gap-2 mb-3');
    echo $OUTPUT->single_button(
        new moodle_url($url, ['action' => 'edit']),
        get_string('addanchor', 'tool_promptcoach'),
        'get'
    );
    $problem = case_manager::confirm_problem($session);
    $button = new single_button(
        new moodle_url($url, ['action' => 'confirm', 'sesskey' => sesskey()]),
        get_string('confirmandstart', 'tool_promptcoach'),
        'post',
        single_button::BUTTON_PRIMARY
    );
    $button->disabled = (bool) $problem;
    echo $OUTPUT->render($button);
    if (access::can_choose_models()) {
        echo $OUTPUT->single_button(
            new moodle_url('/admin/tool/promptcoach/models.php', ['id' => $session->id]),
            get_string('changemodels', 'tool_promptcoach'),
            'get'
        );
    }
    echo html_writer::end_div();
    if ($problem && $cases) {
        echo session_page::problem_notice($session, $problem);
    }
    // Groups are assigned when the cases are confirmed, so assigning them by hand is optional.
    if ($cases) {
        echo html_writer::start_tag('details', ['class' => 'mb-3']);
        echo html_writer::tag('summary', get_string('groups', 'tool_promptcoach'));
        echo html_writer::tag('p', get_string('groups_desc', 'tool_promptcoach', $settings['holdout']), ['class' => 'mt-2']);
        echo $OUTPUT->single_button(
            new moodle_url($url, ['action' => 'splits', 'sesskey' => sesskey()]),
            get_string('assignsplits', 'tool_promptcoach', $settings['holdout'])
        );
        echo html_writer::end_tag('details');
    }
    if ($cases && !case_manager::has_nonsense($cases)) {
        echo $OUTPUT->notification(get_string('nononsense', 'tool_promptcoach'), 'warning', false);
    }

    echo html_writer::start_tag('details', ['class' => 'mb-3 border p-2', 'open' => $cases ? null : 'open']);
    echo html_writer::tag('summary', get_string('generatecases', 'tool_promptcoach'));
    echo html_writer::tag('p', get_string('generatecases_desc', 'tool_promptcoach') . ' '
        . guide::link('generated-cases-written-by-the-coach', 'readmore'));
    $generateform->display();
    echo html_writer::end_tag('details');
} else if ($session->status === session_manager::STATUS_READY) {
    echo $OUTPUT->notification(get_string('casesready', 'tool_promptcoach'), 'success');
    echo html_writer::start_div('d-flex flex-wrap gap-2 mb-3');
    echo $OUTPUT->single_button(
        new moodle_url('/admin/tool/promptcoach/view.php', ['id' => $session->id, 'action' => 'start', 'sesskey' => sesskey()]),
        get_string('startcoaching', 'tool_promptcoach'),
        'post',
        ['type' => single_button::BUTTON_PRIMARY]
    );
    echo $OUTPUT->single_button(
        new moodle_url($url, ['action' => 'reopen', 'sesskey' => sesskey()]),
        get_string('reopencases', 'tool_promptcoach')
    );
    if (access::can_choose_models()) {
        echo $OUTPUT->single_button(
            new moodle_url('/admin/tool/promptcoach/models.php', ['id' => $session->id]),
            get_string('changemodels', 'tool_promptcoach'),
            'get'
        );
    }
    echo html_writer::end_div();
} else if (in_array($session->status, session_page::RESULT_STATUSES)) {
    echo html_writer::div(html_writer::link(
        new moodle_url('/admin/tool/promptcoach/view.php', ['id' => $session->id]),
        get_string('viewresults', 'tool_promptcoach')
    ), 'mb-3');
}

if (!$cases) {
    echo $OUTPUT->notification(get_string('nocases', 'tool_promptcoach'), 'info');
    echo $OUTPUT->footer();
    die();
}

$table = new html_table();
$table->attributes['class'] = 'generaltable table-sm';
$table->head = [
    get_string('casenumber', 'tool_promptcoach'),
    get_string('source', 'tool_promptcoach'),
    get_string('category', 'tool_promptcoach'),
    get_string('response', 'tool_promptcoach'),
    get_string('expectedmarkshort', 'tool_promptcoach'),
    get_string('expectedfeedback', 'tool_promptcoach'),
    get_string('split', 'tool_promptcoach') . $OUTPUT->help_icon('split', 'tool_promptcoach'),
    get_string('actions'),
];
if ($isdraft) {
    array_unshift($table->head, $OUTPUT->render(new \core\output\checkbox_toggleall('cases', true, [
        'id' => 'tool_promptcoach_selectall',
        'name' => 'selectall',
        'label' => get_string('selectall'),
        'labelclasses' => 'visually-hidden',
    ])));
}
$number = 0;
foreach ($cases as $case) {
    $number++;
    $response = trim($case->response);
    $responsecell = core_text::strlen($response) > 200
        ? html_writer::tag('details', html_writer::tag('summary', s(shorten_text($response, 200))) . s($response))
        : s($response);
    $actions = [];
    if ($isdraft) {
        $actions[] = html_writer::link(new moodle_url($url, ['action' => 'edit', 'caseid' => $case->id]), get_string('edit'));
        $actions[] = html_writer::link(new moodle_url($url, ['action' => 'delete', 'caseid' => $case->id]), get_string('delete'));
    }
    $row = [
        $number,
        get_string('source_' . $case->source, 'tool_promptcoach'),
        $case->category ? get_string('category_' . $case->category, 'tool_promptcoach') : '',
        html_writer::div($responsecell, 'text-break', ['style' => 'white-space: pre-wrap; max-width: 30em;']),
        $OUTPUT->render(case_editable::mark($session, $case, $number, $isdraft)),
        s((string) $case->expectedfeedback),
        $OUTPUT->render(case_editable::split($case, $number, $isdraft)),
        implode(' | ', $actions),
    ];
    if ($isdraft) {
        array_unshift($row, $OUTPUT->render(new \core\output\checkbox_toggleall('cases', false, [
            'id' => 'tool_promptcoach_case' . $case->id,
            'name' => 'caseids[]',
            'value' => $case->id,
            'label' => get_string('selectcase', 'tool_promptcoach', $number),
            'labelclasses' => 'visually-hidden',
        ])));
    }
    $table->data[] = $row;
}
if (!$isdraft) {
    echo html_writer::table($table);
    echo $OUTPUT->footer();
    die();
}
// The ticked cases are sent with the button pressed.
echo html_writer::start_tag('form', ['method' => 'post', 'action' => $url->out_omit_querystring()]);
echo html_writer::input_hidden_params(new moodle_url($url, ['action' => 'bulk', 'sesskey' => sesskey()]));
echo html_writer::div(get_string('editinplace', 'tool_promptcoach'), 'text-muted small mb-2');
echo html_writer::table($table);
echo html_writer::start_div('d-flex flex-wrap gap-2 mb-3');
echo html_writer::tag('span', get_string('withselected', 'tool_promptcoach'), ['class' => 'align-self-center']);
echo html_writer::tag('button', get_string('acceptcoach', 'tool_promptcoach'), [
    'type' => 'submit',
    'name' => 'bulkaccept',
    'value' => 1,
    'class' => 'btn btn-secondary',
]);
echo html_writer::tag('button', get_string('delete'), [
    'type' => 'submit',
    'name' => 'bulkdelete',
    'value' => 1,
    'class' => 'btn btn-secondary',
]);
echo html_writer::end_div();
echo html_writer::end_tag('form');
echo $OUTPUT->footer();
