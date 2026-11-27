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
 * Hook callbacks for tool_promptcoach.
 *
 * @package    tool_promptcoach
 * @copyright  2026 Marcus Green
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class hook_callbacks {
    /**
     * Tell local_ai_manager which purposes prompt coaching uses, for its purpose overview.
     *
     * @param \local_ai_manager\hook\purpose_usage $hook
     */
    public static function handle_purpose_usage(\local_ai_manager\hook\purpose_usage $hook): void {
        $hook->set_component_displayname('tool_promptcoach', get_string('pluginname', 'tool_promptcoach'));
        [$coach, $target, $judge] = \tool_promptcoach\backend::purposes();
        $uses = [$coach => 'purposeusage_coach', $target => 'purposeusage_target'];
        if ($judge && !isset($uses[$judge])) {
            $uses[$judge] = 'purposeusage_judge';
        }
        foreach ($uses as $purpose => $string) {
            $hook->add_purpose_usage_description($purpose, 'tool_promptcoach', get_string($string, 'tool_promptcoach'));
        }
    }
}
