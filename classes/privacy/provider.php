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

namespace tool_promptcoach\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;

/**
 * Privacy provider for tool_promptcoach. All data is held in the system context.
 *
 * Sessions record who created them. Cases, iterations and results are test data, not about users.
 *
 * @package    tool_promptcoach
 * @copyright  2026 Marcus Green
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider {
    /**
     * Describe stored data.
     *
     * @param collection $collection
     * @return collection
     */
    public static function get_metadata(collection $collection): collection {
        $collection->add_database_table('tool_promptcoach_session', [
            'name' => 'privacy:metadata:session:name',
            'usermodified' => 'privacy:metadata:session:usermodified',
            'timecreated' => 'privacy:metadata:session:timecreated',
        ], 'privacy:metadata:session');
        $collection->add_subsystem_link('core_ai', [], 'privacy:metadata:core_ai');
        // With local_ai_manager, each request is logged in its request log with
        // component='tool_promptcoach'. local_ai_manager's privacy provider exports and deletes it.
        $collection->add_database_table('local_ai_manager_request_log', [
            'userid' => 'privacy:metadata:local_ai_manager_request_log:userid',
            'contextid' => 'privacy:metadata:local_ai_manager_request_log:contextid',
            'component' => 'privacy:metadata:local_ai_manager_request_log:component',
            'prompttext' => 'privacy:metadata:local_ai_manager_request_log:prompttext',
            'promptcompletion' => 'privacy:metadata:local_ai_manager_request_log:promptcompletion',
            'timecreated' => 'privacy:metadata:local_ai_manager_request_log:timecreated',
        ], 'privacy:metadata:local_ai_manager_request_log');
        return $collection;
    }

    /**
     * Contexts holding user data.
     *
     * @param int $userid
     * @return contextlist
     */
    public static function get_contexts_for_userid(int $userid): contextlist {
        global $DB;
        $contextlist = new contextlist();
        if ($DB->record_exists('tool_promptcoach_session', ['usermodified' => $userid])) {
            $contextlist->add_system_context();
        }
        return $contextlist;
    }

    /**
     * Users with data in a context.
     *
     * @param userlist $userlist
     */
    public static function get_users_in_context(userlist $userlist): void {
        if (!$userlist->get_context() instanceof \context_system) {
            return;
        }
        $userlist->add_from_sql('usermodified', 'SELECT usermodified FROM {tool_promptcoach_session}', []);
    }

    /**
     * Export user data.
     *
     * @param approved_contextlist $contextlist
     */
    public static function export_user_data(approved_contextlist $contextlist): void {
        global $DB;
        $context = \context_system::instance();
        if (!in_array($context->id, $contextlist->get_contextids())) {
            return;
        }
        $sessions = $DB->get_records(
            'tool_promptcoach_session',
            ['usermodified' => $contextlist->get_user()->id],
            'id',
            'id, name, questionname, timecreated'
        );
        if (!$sessions) {
            return;
        }
        $data = array_map(fn($s) => [
            'name' => $s->name,
            'questionname' => $s->questionname,
            'timecreated' => transform::datetime($s->timecreated),
        ], array_values($sessions));
        writer::with_context($context)->export_data(
            [get_string('pluginname', 'tool_promptcoach'), get_string('sessions', 'tool_promptcoach')],
            (object) ['sessions' => $data]
        );
    }

    /**
     * Anonymise all sessions. Sessions are shared work, so they are kept.
     *
     * @param \context $context
     */
    public static function delete_data_for_all_users_in_context(\context $context): void {
        global $DB;
        if ($context instanceof \context_system) {
            $DB->set_field('tool_promptcoach_session', 'usermodified', 0);
        }
    }

    /**
     * Anonymise one user's sessions.
     *
     * @param approved_contextlist $contextlist
     */
    public static function delete_data_for_user(approved_contextlist $contextlist): void {
        if (in_array(\context_system::instance()->id, $contextlist->get_contextids())) {
            self::anonymise([$contextlist->get_user()->id]);
        }
    }

    /**
     * Anonymise several users' sessions.
     *
     * @param approved_userlist $userlist
     */
    public static function delete_data_for_users(approved_userlist $userlist): void {
        if ($userlist->get_context() instanceof \context_system) {
            self::anonymise($userlist->get_userids());
        }
    }

    /**
     * Set usermodified to 0 on sessions of the given users.
     *
     * @param int[] $userids
     */
    private static function anonymise(array $userids): void {
        global $DB;
        if (!$userids) {
            return;
        }
        [$insql, $params] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED);
        $DB->set_field_select('tool_promptcoach_session', 'usermodified', 0, "usermodified $insql", $params);
    }
}
