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
 * Admin settings for tool_promptcoach.
 *
 * @package    tool_promptcoach
 * @copyright  2026 Marcus Green
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($hassiteconfig) {
    $ADMIN->add('tools', new admin_category(
        'tool_promptcoach_category',
        get_string('pluginname', 'tool_promptcoach')
    ));

    $ADMIN->add('tool_promptcoach_category', new admin_externalpage(
        'tool_promptcoach',
        get_string('sessions', 'tool_promptcoach'),
        new moodle_url('/admin/tool/promptcoach/index.php'),
        'tool/promptcoach:use'
    ));

    $settings = new admin_settingpage('tool_promptcoach_settings', get_string('settings', 'tool_promptcoach'));
    if ($ADMIN->fulltree) {
        $settings->add(new admin_setting_configtext(
            'tool_promptcoach/markweight',
            get_string('markweight', 'tool_promptcoach'),
            get_string('markweight_desc', 'tool_promptcoach'),
            '0.7',
            PARAM_FLOAT
        ));
        $settings->add(new admin_setting_configtext(
            'tool_promptcoach/sdweight',
            get_string('sdweight', 'tool_promptcoach'),
            get_string('sdweight_desc', 'tool_promptcoach'),
            '0.5',
            PARAM_FLOAT
        ));
        $settings->add(new admin_setting_configtext(
            'tool_promptcoach/maxcalls',
            get_string('maxcalls', 'tool_promptcoach'),
            get_string('maxcalls_desc', 'tool_promptcoach'),
            500,
            PARAM_INT
        ));
        $settings->add(new admin_setting_configtext(
            'tool_promptcoach/maxpromptlength',
            get_string('maxpromptlength', 'tool_promptcoach'),
            get_string('maxpromptlength_desc', 'tool_promptcoach'),
            8000,
            PARAM_INT
        ));
    }
    $ADMIN->add('tool_promptcoach_category', $settings);
    $settings = null;
}
