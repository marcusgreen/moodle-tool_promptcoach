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

namespace tool_promptcoach\task;

use tool_promptcoach\case_generator;
use tool_promptcoach\session_manager;

/**
 * Ad-hoc task in which the coach writes test cases for one session.
 *
 * @package    tool_promptcoach
 * @copyright  2026 Marcus Green
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class generate_cases extends \core\task\adhoc_task {
    /**
     * Task name.
     *
     * @return string
     */
    public function get_name(): string {
        return get_string('taskgeneratecases', 'tool_promptcoach');
    }

    /**
     * Generate the cases, then return the session to draft for review.
     *
     * Errors are stored on the session rather than rethrown: retrying would repeat paid calls
     * and the user can simply generate again.
     */
    public function execute(): void {
        global $DB;
        $data = $this->get_custom_data();
        $sessionid = (int) ($data->sessionid ?? 0);
        $session = $sessionid ? $DB->get_record('tool_promptcoach_session', ['id' => $sessionid]) : null;
        if (!$session || $session->status !== session_manager::STATUS_GENERATING) {
            return;
        }
        $error = null;
        $stored = 0;
        try {
            $stored = case_generator::run(
                $session,
                (int) ($data->count ?? 0),
                !empty($data->import),
                (array) ($data->categories ?? [])
            );
            mtrace("tool_promptcoach session {$sessionid}: {$stored} cases stored");
        } catch (\Throwable $e) {
            $error = $e->getMessage();
            mtrace("tool_promptcoach case generation for session {$sessionid} failed: {$error}");
        }
        // A cancelled generation is no longer generating, and its user needs no message.
        $cancelled = !session_manager::still($sessionid, session_manager::STATUS_GENERATING);
        $DB->set_field(
            'tool_promptcoach_session',
            'status',
            session_manager::STATUS_DRAFT,
            ['id' => $sessionid, 'status' => session_manager::STATUS_GENERATING]
        );
        session_manager::set_progress($sessionid, ['stage' => '', 'lasterror' => $error]);
        if (!$cancelled) {
            \tool_promptcoach\local\notifier::cases_generated($session, (int) $this->get_userid(), $stored, $error);
        }
    }
}
