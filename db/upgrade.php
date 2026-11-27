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
 * Upgrade steps for tool_promptcoach.
 *
 * @package    tool_promptcoach
 * @copyright  2026 Marcus Green
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Upgrade tool_promptcoach.
 *
 * The 2026112503 step adds both columns if missing, because versions 2026112501 and 2026112502
 * were released without upgrade steps and sites that upgraded through them lack the columns.
 *
 * @param int $oldversion
 * @return bool
 */
function xmldb_tool_promptcoach_upgrade($oldversion): bool {
    global $DB;
    $dbman = $DB->get_manager();

    if ($oldversion < 2026112503) {
        $table = new xmldb_table('tool_promptcoach_session');
        $field = new xmldb_field('lasterror', XMLDB_TYPE_TEXT, null, null, null, null, null, 'completed');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        $table = new xmldb_table('tool_promptcoach_result');
        $field = new xmldb_field('skipped', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0', 'error');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        upgrade_plugin_savepoint(true, 2026112503, 'tool', 'promptcoach');
    }

    if ($oldversion < 2026112600) {
        // The "student" model is now the "target" model, so it is not confused with a learner.
        $table = new xmldb_table('tool_promptcoach_session');
        $renames = [
            'studentproviderid' => new xmldb_field('studentproviderid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null),
            'studentname' => new xmldb_field('studentname', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, null),
            'studentmodel' => new xmldb_field('studentmodel', XMLDB_TYPE_CHAR, '255', null, null, null, null),
        ];
        foreach ($renames as $oldname => $field) {
            if ($dbman->field_exists($table, $field)) {
                $dbman->rename_field($table, $field, str_replace('student', 'target', $oldname));
            }
        }

        upgrade_plugin_savepoint(true, 2026112600, 'tool', 'promptcoach');
    }

    if ($oldversion < 2026112700) {
        // Teachers get access through a role, and the capability can now be given per course.
        \tool_promptcoach\local\role::create();

        upgrade_plugin_savepoint(true, 2026112700, 'tool', 'promptcoach');
    }

    if ($oldversion < 2026112701) {
        // Sessions can use local_ai_manager purposes instead of core AI provider instances.
        $table = new xmldb_table('tool_promptcoach_session');
        $fields = [
            new xmldb_field('backend', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, 'core_ai_subsystem', 'judgeproviderid'),
            new xmldb_field('coachpurpose', XMLDB_TYPE_CHAR, '50', null, null, null, null, 'backend'),
            new xmldb_field('targetpurpose', XMLDB_TYPE_CHAR, '50', null, null, null, null, 'coachpurpose'),
            new xmldb_field('judgepurpose', XMLDB_TYPE_CHAR, '50', null, null, null, null, 'targetpurpose'),
        ];
        foreach ($fields as $field) {
            if (!$dbman->field_exists($table, $field)) {
                $dbman->add_field($table, $field);
            }
        }

        upgrade_plugin_savepoint(true, 2026112701, 'tool', 'promptcoach');
    }

    return true;
}
