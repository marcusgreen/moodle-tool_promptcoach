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

use tool_promptcoach\session_manager;

$action = optional_param('action', '', PARAM_ALPHA);
$sessionid = optional_param('id', 0, PARAM_INT);
$confirm = optional_param('confirm', 0, PARAM_BOOL);

admin_externalpage_setup('tool_promptcoach');
require_capability('tool/promptcoach:use', context_system::instance());
$baseurl = new moodle_url('/admin/tool/promptcoach/index.php');

if ($action && $sessionid) {
    $session = $DB->get_record('tool_promptcoach_session', ['id' => $sessionid], '*', MUST_EXIST);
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
echo html_writer::div($OUTPUT->single_button(
    new moodle_url('/admin/tool/promptcoach/setup.php'),
    get_string('newsession', 'tool_promptcoach'),
    'get',
    ['type' => single_button::BUTTON_PRIMARY]
), 'mb-3');

if (count(\tool_promptcoach\provider_finder::get_providers()) < 2) {
    echo $OUTPUT->notification(get_string(
        'noproviders',
        'tool_promptcoach',
        (new moodle_url('/admin/settings.php', ['section' => 'aiprovider']))->out()
    ), 'warning');
}

$sessions = $DB->get_records('tool_promptcoach_session', null, 'timecreated DESC');
if (!$sessions) {
    echo $OUTPUT->notification(get_string('nosessions', 'tool_promptcoach'), 'info');
    echo $OUTPUT->footer();
    die();
}

$table = new html_table();
$table->head = [
    get_string('sessionname', 'tool_promptcoach'),
    get_string('question'),
    get_string('coach', 'tool_promptcoach'),
    get_string('targetmodel', 'tool_promptcoach'),
    get_string('date'),
    get_string('status'),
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
        implode(' | ', $actions),
    ];
}
echo html_writer::table($table);
echo $OUTPUT->footer();
