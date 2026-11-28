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
 * Create a coaching session.
 *
 * Site users pick a course, then a category, then a question. Opened from the question bank with
 * questionid, the question is fixed and the page is shown in the question's course. Users who
 * cannot choose models get the default models set by the admin.
 *
 * @package    tool_promptcoach
 * @copyright  2026 Marcus Green
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// phpcs:ignore moodle.Files.RequireLogin.Missing -- access::setup_page() calls require_login().
require_once(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/questionlib.php');

use tool_promptcoach\backend;
use tool_promptcoach\entry_point;
use tool_promptcoach\form\setup_form;
use tool_promptcoach\local\access;
use tool_promptcoach\question_finder;
use tool_promptcoach\session_manager;

$courseid = optional_param('courseid', 0, PARAM_INT);
$categoryid = optional_param('categoryid', 0, PARAM_INT);
$questionid = optional_param('questionid', 0, PARAM_INT);
$returnurl = optional_param('returnurl', '', PARAM_LOCALURL);
$search = optional_param('search', '', PARAM_TEXT);

$question = null;
if ($questionid && !($question = question_finder::get_question($questionid))) {
    throw new moodle_exception('err_notaitext', 'tool_promptcoach', '', $questionid);
}
$indexurl = new moodle_url('/admin/tool/promptcoach/index.php');
$params = $question
    ? array_filter(['questionid' => $question->id, 'returnurl' => $returnurl])
    : array_filter(['courseid' => $courseid, 'categoryid' => $categoryid]);
$url = new moodle_url('/admin/tool/promptcoach/setup.php', $params);
access::setup_page($url, $question ? context::instance_by_id($question->contextid) : null);
$PAGE->navbar->add(get_string('newsession', 'tool_promptcoach'));
$cancelurl = $returnurl ? new moodle_url($returnurl) : $indexurl;

$choosemodels = access::can_choose_models();
$defaultmodels = session_manager::default_models();
// Without a question yet, check the AI manager in the system context; create() checks the question's.
$problem = entry_point::models_problem($question ? (int) $question->contextid : context_system::instance()->id);

$courses = [];
$categories = [];
$questions = [];
if ($question) {
    question_require_capability_on($question->id, 'edit');
    $questions = [$question->id => $question];
} else {
    $courses = question_finder::get_courses();
    if ($courseid && !isset($courses[$courseid])) {
        $courseid = 0;
    }
    $categories = $courseid ? question_finder::get_categories($courseid) : [];
    if ($categoryid && !isset($categories[$categoryid])) {
        $categoryid = 0;
    }
    $questions = $categoryid ? question_finder::get_questions($categoryid) : [];
}

$form = null;
if (!$problem && $questions) {
    $form = new setup_form($url, [
        'courseid' => $courseid,
        'categoryid' => $categoryid,
        'questions' => $questions,
        'fixedquestion' => (bool) $question,
        'choosemodels' => $choosemodels,
        'defaultmodels' => $defaultmodels,
        'aimanager' => backend::uses_ai_manager(),
    ]);
    if ($form->is_cancelled()) {
        redirect($cancelurl);
    }
    if ($data = $form->get_data()) {
        // With local_ai_manager the admin's purposes are used and the ids are ignored.
        [$coachid, $targetid, $judgeid] = $choosemodels
            ? [(int) $data->coachid, (int) $data->targetid, (int) $data->judgeid ?: null]
            : ($defaultmodels ?? [0, 0, null]);
        $sessionid = session_manager::create($data->name, (int) $data->questionid, $coachid, $targetid, $judgeid, (array) $data);
        redirect(new moodle_url('/admin/tool/promptcoach/cases.php', ['id' => $sessionid]));
    }
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('newsession', 'tool_promptcoach'));
echo html_writer::div(\tool_promptcoach\output\guide::link('step-1-create-a-session', 'readmore'), 'mb-3');

if ($problem) {
    echo $OUTPUT->notification($problem, 'error');
    echo $OUTPUT->continue_button($cancelurl);
    echo $OUTPUT->footer();
    die();
}

if (!$question) {
    if (!$courses) {
        echo $OUTPUT->notification(get_string('noquestionsonsite', 'tool_promptcoach'), 'warning');
        echo $OUTPUT->footer();
        die();
    }

    // Search by name, or pick a course, a category and a question.
    echo html_writer::start_tag('form', ['method' => 'get', 'action' => $url->out_omit_querystring(), 'class' => 'mb-3']);
    echo html_writer::label(
        get_string('searchquestions', 'tool_promptcoach'),
        'tool_promptcoach_search',
        true,
        ['class' => 'me-2']
    );
    echo html_writer::empty_tag('input', [
        'type' => 'search',
        'name' => 'search',
        'id' => 'tool_promptcoach_search',
        'value' => $search,
        'class' => 'form-control d-inline-block w-auto me-2',
    ]);
    echo html_writer::empty_tag('input', ['type' => 'submit', 'value' => get_string('search'), 'class' => 'btn btn-secondary']);
    echo html_writer::end_tag('form');
    if ($search !== '') {
        $found = question_finder::search($search);
        if (!$found) {
            echo $OUTPUT->notification(get_string('noquestionsfound', 'tool_promptcoach', s($search)), 'info');
        } else {
            $items = [];
            foreach ($found as $match) {
                $items[] = html_writer::link(
                    new moodle_url('/admin/tool/promptcoach/setup.php', ['questionid' => $match->id]),
                    get_string('questionlabel', 'tool_promptcoach', [
                        'name' => format_string($match->name),
                        'count' => $match->samplecount,
                    ])
                ) . ' ' . html_writer::span(get_string('questionwhere', 'tool_promptcoach', [
                    'course' => $courses[$match->course] ?? '',
                    'category' => format_string($match->categoryname),
                ]), 'text-muted small');
            }
            echo html_writer::alist($items, ['class' => 'mb-3']);
        }
    }

    $select = new single_select($url, 'courseid', $courses, $courseid, ['' => 'choosedots']);
    $select->set_label(get_string('step1course', 'tool_promptcoach'));
    echo html_writer::div($OUTPUT->render($select), 'mb-3');

    if ($courseid) {
        $select = new single_select(
            new moodle_url($url, ['courseid' => $courseid]),
            'categoryid',
            $categories,
            $categoryid,
            ['' => 'choosedots']
        );
        $select->set_label(get_string('step2category', 'tool_promptcoach'));
        echo html_writer::div($OUTPUT->render($select), 'mb-3');
    }
}

if ($form) {
    $form->display();
}

echo $OUTPUT->footer();
