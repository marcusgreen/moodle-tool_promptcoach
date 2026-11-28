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
 * Coaching sessions list for tool_promptcoach.
 *
 * @package    tool_promptcoach
 * @copyright  2026 Marcus Green
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/adminlib.php');

use tool_promptcoach\local\access;
use tool_promptcoach\session_manager;

$action = optional_param('action', '', PARAM_ALPHA);
$sessionid = optional_param('id', 0, PARAM_INT);
$confirm = optional_param('confirm', 0, PARAM_BOOL);

$baseurl = new moodle_url('/admin/tool/promptcoach/index.php');
if (access::is_site_user()) {
    access::setup_page($baseurl, null);
} else {
    // Users who coach in courses only see their own sessions here.
    require_login();
    $PAGE->set_context(context_user::instance($USER->id));
    $PAGE->set_url($baseurl);
    $PAGE->set_pagelayout('standard');
    $PAGE->set_title(get_string('pluginname', 'tool_promptcoach'));
    $PAGE->set_heading(get_string('pluginname', 'tool_promptcoach'));
}

if ($action && $sessionid) {
    $session = $DB->get_record('tool_promptcoach_session', ['id' => $sessionid], '*', MUST_EXIST);
    access::require_session($session);
    if ($action === 'cancel') {
        require_sesskey();
        session_manager::cancel($session->id);
        redirect($baseurl, get_string('sessioncancelled', 'tool_promptcoach'));
    }
    if ($action === 'delete') {
        if ($confirm) {
            require_sesskey();
            session_manager::delete($session->id);
            redirect($baseurl, get_string('sessiondeleted', 'tool_promptcoach'));
        }
        echo $OUTPUT->header();
        echo $OUTPUT->confirm(
            get_string('confirmdelete', 'tool_promptcoach', format_string($session->name)),
            new moodle_url($baseurl, ['action' => 'delete', 'id' => $session->id, 'confirm' => 1, 'sesskey' => sesskey()]),
            $baseurl
        );
        echo $OUTPUT->footer();
        die();
    }
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('pluginname', 'tool_promptcoach'));
echo html_writer::tag('p', get_string('intro', 'tool_promptcoach') . ' ' . \tool_promptcoach\output\guide::link());
if (access::is_site_user()) {
    echo html_writer::div($OUTPUT->single_button(
        new moodle_url('/admin/tool/promptcoach/setup.php'),
        get_string('newsession', 'tool_promptcoach'),
        'get',
        ['type' => single_button::BUTTON_PRIMARY]
    ), 'mb-3');
} else {
    echo html_writer::tag('p', get_string('startfromquestionbank', 'tool_promptcoach'));
}

if (access::can_choose_models() && count(\tool_promptcoach\provider_finder::get_providers()) < 2) {
    echo $OUTPUT->notification(get_string(
        'noproviders',
        'tool_promptcoach',
        (new moodle_url('/admin/settings.php', ['section' => 'aiprovider']))->out()
    ), 'warning');
}

$sessions = $DB->get_records(
    'tool_promptcoach_session',
    access::can_manage_all() ? null : ['usermodified' => $USER->id],
    'timecreated DESC'
);
$sessions = array_filter($sessions, [access::class, 'can_access_session']);
if (!$sessions) {
    echo $OUTPUT->notification(get_string('nosessions', 'tool_promptcoach'), 'info');
    echo $OUTPUT->footer();
    die();
}

// The original and the best round of each session, for the score column.
$rounds = [];
$fields = 'id, sessionid, iteration, trainscore, holdoutscore';
foreach ($DB->get_records_list('tool_promptcoach_iteration', 'sessionid', array_keys($sessions), '', $fields) as $round) {
    $rounds[$round->sessionid][$round->id] = $round;
}

$table = new html_table();
$table->head = [
    get_string('sessionname', 'tool_promptcoach'),
    get_string('question'),
    get_string('coach', 'tool_promptcoach'),
    get_string('targetmodel', 'tool_promptcoach'),
    get_string('date'),
    get_string('status'),
    get_string('bestscore', 'tool_promptcoach') . $OUTPUT->help_icon('bestscore', 'tool_promptcoach'),
    get_string('actions'),
];
$label = fn(string $name, ?string $model) => s($name . ($model ? ' (' . $model . ')' : ''));
$cancellable = [session_manager::STATUS_QUEUED, session_manager::STATUS_RUNNING, session_manager::STATUS_GENERATING];
foreach ($sessions as $session) {
    $actions = [];
    if (in_array($session->status, $cancellable)) {
        $actions[] = html_writer::link(
            new moodle_url($baseurl, ['action' => 'cancel', 'id' => $session->id, 'sesskey' => sesskey()]),
            get_string('cancel')
        );
    }
    if (session_manager::models_changeable($session)) {
        $actions[] = html_writer::link(
            new moodle_url('/admin/tool/promptcoach/edit.php', ['id' => $session->id]),
            get_string('edit')
        );
    }
    $actions[] = html_writer::link(
        new moodle_url($baseurl, ['action' => 'delete', 'id' => $session->id]),
        get_string('delete')
    );
    $table->data[] = [
        html_writer::link(
            \tool_promptcoach\output\session_page::url($session),
            format_string($session->name)
        ),
        format_string($session->questionname),
        $label($session->coachname, $session->coachmodel),
        $label($session->targetname, $session->targetmodel),
        userdate($session->timecreated, get_string('strftimedatetimeshort', 'langconfig')),
        get_string('status_' . $session->status, 'tool_promptcoach'),
        \tool_promptcoach\output\session_page::best_score(
            $rounds[$session->id][$session->bestiterationid] ?? null,
            current(array_filter($rounds[$session->id] ?? [], fn($round) => $round->iteration == 0)) ?: null
        ),
        implode(' | ', $actions),
    ];
}
echo html_writer::table($table);
echo $OUTPUT->footer();
