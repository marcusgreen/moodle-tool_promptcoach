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

namespace tool_promptcoach\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;
use tool_promptcoach\local\access;

/**
 * Report the progress of a coaching session, for polling from the session page.
 *
 * @package    tool_promptcoach
 * @copyright  2026 Marcus Green
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class get_progress extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'sessionid' => new external_value(PARAM_INT, 'Session id'),
        ]);
    }

    /**
     * Get progress.
     *
     * @param int $sessionid
     * @return array
     */
    public static function execute(int $sessionid): array {
        global $DB;
        ['sessionid' => $sessionid] = self::validate_parameters(self::execute_parameters(), ['sessionid' => $sessionid]);
        $session = $DB->get_record(
            'tool_promptcoach_session',
            ['id' => $sessionid],
            'id, contextid, usermodified, status, stage, total, completed',
            MUST_EXIST
        );
        $context = access::session_context($session);
        self::validate_context($context);
        require_capability('tool/promptcoach:use', $context);
        access::require_session($session);

        return [
            'status' => $session->status,
            'stage' => (string) $session->stage,
            'completed' => (int) $session->completed,
            'total' => (int) $session->total,
        ];
    }

    /**
     * Return structure.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'status' => new external_value(PARAM_ALPHA, 'Session status'),
            'stage' => new external_value(PARAM_TEXT, 'Current step'),
            'completed' => new external_value(PARAM_INT, 'Calls completed'),
            'total' => new external_value(PARAM_INT, 'Estimated total calls'),
        ]);
    }
}
