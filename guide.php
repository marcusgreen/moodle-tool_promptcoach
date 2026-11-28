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
 * The prompt coach user guide.
 *
 * Teachers open prompt coach from their courses, so the guide is shown to any logged-in user
 * rather than only to users with a capability in the system context. It holds nothing private.
 *
 * @package    tool_promptcoach
 * @copyright  2026 Marcus Green
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../../config.php');

use tool_promptcoach\output\guide;

require_login(null, false);
$url = guide::url();
$PAGE->set_context(context_system::instance());
$PAGE->set_url($url);
$PAGE->set_pagelayout('standard');
$title = get_string('userguide', 'tool_promptcoach');
$PAGE->set_title($title . ' | ' . get_string('pluginname', 'tool_promptcoach'));
$PAGE->set_heading(get_string('pluginname', 'tool_promptcoach'));
$PAGE->navbar->add(get_string('pluginname', 'tool_promptcoach'), new moodle_url('/admin/tool/promptcoach/index.php'));
$PAGE->navbar->add($title, $url);

echo $OUTPUT->header();
echo html_writer::div(guide::render(file_get_contents(__DIR__ . '/docs/userdocs.md')), 'tool_promptcoach-guide');
echo $OUTPUT->footer();
