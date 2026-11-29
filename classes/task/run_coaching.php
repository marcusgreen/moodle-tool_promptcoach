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

use tool_promptcoach\coach_loop;
use tool_promptcoach\session_manager;

/**
 * Ad-hoc task that runs the coaching loop for one session.
 *
 * @package    tool_promptcoach
 * @copyright  2026 Marcus Green
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class run_coaching extends \core\task\adhoc_task {
    /**
     * Task name.
     *
     * @return string
     */
    public function get_name(): string {
        return get_string('taskruncoaching', 'tool_promptcoach');
    }

    /**
     * Run the loop. On an unexpected error the session is marked failed with the error, and can be resumed.
     *
     * The error is not rethrown: a retry of the task would not run anyway, as the session is no longer queued.
     */
    public function execute(): void {
        $sessionid = (int) ($this->get_custom_data()->sessionid ?? 0);
        if (!$sessionid) {
            return;
        }
        try {
            coach_loop::execute($sessionid);
        } catch (\Throwable $e) {
            session_manager::set_progress($sessionid, [
                'status' => session_manager::STATUS_FAILED,
                'stage' => '',
                'lasterror' => $e->getMessage(),
            ]);
            mtrace('tool_promptcoach session ' . $sessionid . ' failed: ' . $e->getMessage());
        }
        \tool_promptcoach\local\notifier::coaching_ended($sessionid, (int) $this->get_userid());
    }
}
