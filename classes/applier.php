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

namespace tool_promptcoach;

/**
 * Saves the best prompt of a session as a new version of the question.
 *
 * @package    tool_promptcoach
 * @copyright  2026 Marcus Green
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class applier {
    /**
     * Create a new question version with the iteration's aiprompt and markscheme.
     *
     * The caller must check the question bank edit capability on the question's context.
     *
     * @param \stdClass $session
     * @param \stdClass $iteration
     * @return int id of the new question version
     */
    public static function apply(\stdClass $session, \stdClass $iteration): int {
        // TODO milestone 5: load question data, set aiprompt/markscheme, save through the qtype
        // so a new version is created; refuse if the question changed since the session started.
        throw new \coding_exception('applier::apply() not implemented yet');
    }
}
