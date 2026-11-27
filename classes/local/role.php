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

namespace tool_promptcoach\local;

/**
 * The "Prompt coach user" role, which gives teachers access to prompt coaching.
 *
 * The role only has tool/promptcoach:use. It is meant to be assigned on top of a teacher role,
 * which already gives the question bank capabilities, in a course, a course category or the
 * whole site. Users with it always use the default models set by the admin.
 *
 * @package    tool_promptcoach
 * @copyright  2026 Marcus Green
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class role {
    /** @var string Short name of the role. */
    const SHORTNAME = 'promptcoachuser';

    /**
     * Create the role if it does not exist yet.
     *
     * Called from install and upgrade, before core installs the plugin's capabilities, so they
     * are installed here first.
     *
     * @return int role id
     */
    public static function create(): int {
        global $DB;

        if ($roleid = $DB->get_field('role', 'id', ['shortname' => self::SHORTNAME])) {
            return (int) $roleid;
        }
        update_capabilities('tool_promptcoach');

        $roleid = create_role(
            get_string('rolename', 'tool_promptcoach'),
            self::SHORTNAME,
            get_string('roledescription', 'tool_promptcoach')
        );
        set_role_contextlevels($roleid, [CONTEXT_SYSTEM, CONTEXT_COURSECAT, CONTEXT_COURSE]);
        assign_capability('tool/promptcoach:use', CAP_ALLOW, $roleid, \context_system::instance()->id);
        foreach (get_archetype_roles('manager') as $manager) {
            core_role_set_assign_allowed($manager->id, $roleid);
        }
        return (int) $roleid;
    }
}
