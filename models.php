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
 * Change the coach, target and judge models of an existing coaching session.
 *
 * @package    tool_promptcoach
 * @copyright  2026 Marcus Green
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// phpcs:ignore moodle.Files.RequireLogin.Missing -- access::setup_page() calls require_login().
require_once(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/adminlib.php');

use tool_promptcoach\form\models_form;
use tool_promptcoach\local\access;
use tool_promptcoach\output\session_page;
use tool_promptcoach\session_manager;

$id = required_param('id', PARAM_INT);

$session = $DB->get_record('tool_promptcoach_session', ['id' => $id], '*', MUST_EXIST);
$returnurl = session_page::url($session);
$url = new moodle_url('/admin/tool/promptcoach/models.php', ['id' => $session->id]);
access::setup_session_page($session, $url);
require_capability('tool/promptcoach:choosemodels', context_system::instance());
if (\tool_promptcoach\backend::session_uses_ai_manager($session)) {
    redirect($returnurl, get_string('err_aimanagermodels', 'tool_promptcoach'), null, \core\output\notification::NOTIFY_ERROR);
}
$PAGE->navbar->add(format_string($session->name), $returnurl);
$PAGE->navbar->add(get_string('changemodels', 'tool_promptcoach'));

if (!session_manager::models_changeable($session)) {
    redirect($returnurl, get_string('err_modelsbusy', 'tool_promptcoach'), null, \core\output\notification::NOTIFY_ERROR);
}

$form = new models_form($url, [
    'session' => $session,
    'hasiterations' => $DB->record_exists('tool_promptcoach_iteration', ['sessionid' => $session->id]),
]);
if ($form->is_cancelled()) {
    redirect($returnurl);
}
if ($data = $form->get_data()) {
    $reset = session_manager::change_models($session, (int) $data->coachid, (int) $data->targetid, (int) $data->judgeid ?: null);
    $session = $DB->get_record('tool_promptcoach_session', ['id' => $session->id], '*', MUST_EXIST);
    redirect(
        session_page::url($session),
        get_string($reset ? 'modelschanged_reset' : 'modelschanged', 'tool_promptcoach'),
        null,
        \core\output\notification::NOTIFY_SUCCESS
    );
}

echo $OUTPUT->header();
echo session_page::back_link();
echo $OUTPUT->heading(get_string('changemodels', 'tool_promptcoach'));
echo session_page::summary($session);
$form->display();
echo $OUTPUT->footer();
