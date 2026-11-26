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
 * Create a coaching session: course, then category, then question, models and settings.
 *
 * @package    tool_promptcoach
 * @copyright  2026 Marcus Green
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/adminlib.php');

use tool_promptcoach\form\setup_form;
use tool_promptcoach\provider_finder;
use tool_promptcoach\question_finder;
use tool_promptcoach\session_manager;

$courseid = optional_param('courseid', 0, PARAM_INT);
$categoryid = optional_param('categoryid', 0, PARAM_INT);

admin_externalpage_setup('tool_promptcoach');
require_capability('tool/promptcoach:use', context_system::instance());

$indexurl = new moodle_url('/admin/tool/promptcoach/index.php');
$url = new moodle_url('/admin/tool/promptcoach/setup.php');
$PAGE->set_url($url, array_filter(['courseid' => $courseid, 'categoryid' => $categoryid]));
$PAGE->navbar->add(get_string('newsession', 'tool_promptcoach'));

$courses = question_finder::get_courses();
if ($courseid && !isset($courses[$courseid])) {
    $courseid = 0;
}
$categories = $courseid ? question_finder::get_categories($courseid) : [];
if ($categoryid && !isset($categories[$categoryid])) {
    $categoryid = 0;
}

$form = null;
if ($categoryid) {
    $form = new setup_form(new moodle_url($url, ['courseid' => $courseid, 'categoryid' => $categoryid]), [
        'courseid' => $courseid,
        'categoryid' => $categoryid,
        'questions' => question_finder::get_questions($categoryid),
    ]);
    if ($form->is_cancelled()) {
        redirect($indexurl);
    }
    if ($data = $form->get_data()) {
        $sessionid = session_manager::create(
            $data->name,
            (int) $data->questionid,
            (int) $data->coachid,
            (int) $data->studentid,
            (int) $data->judgeid ?: null,
            (array) $data
        );
        redirect(new moodle_url('/admin/tool/promptcoach/cases.php', ['id' => $sessionid]));
    }
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('newsession', 'tool_promptcoach'));

if (count(provider_finder::get_providers()) < 2) {
    echo $OUTPUT->notification(get_string(
        'noproviders',
        'tool_promptcoach',
        (new moodle_url('/admin/settings.php', ['section' => 'aiprovider']))->out()
    ), 'error');
    echo $OUTPUT->footer();
    die();
}
if (!$courses) {
    echo $OUTPUT->notification(get_string('noquestionsonsite', 'tool_promptcoach'), 'warning');
    echo $OUTPUT->footer();
    die();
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

if ($form) {
    $form->display();
}

echo $OUTPUT->footer();
