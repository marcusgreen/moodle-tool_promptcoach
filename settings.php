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
        // The same backend choice as qtype_aitext and assignfeedback_aif.
        $settings->add(new admin_setting_configselect(
            'tool_promptcoach/backend',
            get_string('backend', 'tool_promptcoach'),
            get_string('backend_desc', 'tool_promptcoach'),
            \tool_promptcoach\backend::CORE_AI,
            [
                \tool_promptcoach\backend::CORE_AI => get_string('backend_coreai', 'tool_promptcoach'),
                \tool_promptcoach\backend::AI_MANAGER => get_string('backend_aimanager', 'tool_promptcoach'),
            ]
        ));
        if (\tool_promptcoach\backend::ai_manager_installed()) {
            $purposes = \tool_promptcoach\backend::purpose_choices();
            $settings->add(new admin_setting_heading(
                'tool_promptcoach/aimanagerpurposes',
                get_string('aimanagerpurposes', 'tool_promptcoach'),
                get_string('aimanagerpurposes_desc', 'tool_promptcoach')
            ));
            $settings->add(new admin_setting_configselect(
                'tool_promptcoach/coachpurpose',
                get_string('coach', 'tool_promptcoach'),
                get_string('coachpurpose_desc', 'tool_promptcoach'),
                \tool_promptcoach\backend::DEFAULT_COACH_PURPOSE,
                $purposes
            ));
            $settings->add(new admin_setting_configselect(
                'tool_promptcoach/targetpurpose',
                get_string('targetmodel', 'tool_promptcoach'),
                get_string('targetpurpose_desc', 'tool_promptcoach'),
                \tool_promptcoach\backend::DEFAULT_TARGET_PURPOSE,
                $purposes
            ));
            $settings->add(new admin_setting_configselect(
                'tool_promptcoach/judgepurpose',
                get_string('judge', 'tool_promptcoach'),
                get_string('judgepurpose_desc', 'tool_promptcoach'),
                '',
                ['' => get_string('judgesameascoach', 'tool_promptcoach')] + $purposes
            ));
        }

        // Users without tool/promptcoach:choosemodels, such as teachers, always use these models.
        $providers = array_map(
            fn($provider) => \tool_promptcoach\provider_finder::get_label($provider),
            \tool_promptcoach\provider_finder::get_providers()
        );
        $notset = [0 => get_string('notset', 'tool_promptcoach')];
        $settings->add(new admin_setting_heading(
            'tool_promptcoach/defaultmodels',
            get_string('defaultmodels', 'tool_promptcoach'),
            get_string('defaultmodels_desc', 'tool_promptcoach')
        ));
        $settings->add(new admin_setting_configselect(
            'tool_promptcoach/defaultcoachid',
            get_string('coach', 'tool_promptcoach'),
            get_string('defaultcoach_desc', 'tool_promptcoach'),
            0,
            $notset + $providers
        ));
        $settings->add(new admin_setting_configselect(
            'tool_promptcoach/defaulttargetid',
            get_string('targetmodel', 'tool_promptcoach'),
            get_string('defaulttarget_desc', 'tool_promptcoach'),
            0,
            $notset + $providers
        ));
        $settings->add(new admin_setting_configselect(
            'tool_promptcoach/defaultjudgeid',
            get_string('judge', 'tool_promptcoach'),
            get_string('defaultjudge_desc', 'tool_promptcoach'),
            0,
            [0 => get_string('judgesameascoach', 'tool_promptcoach')] + $providers
        ));
        $settings->add(new admin_setting_heading(
            'tool_promptcoach/general',
            get_string('generalsettings', 'admin'),
            ''
        ));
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
        $settings->add(new admin_setting_configcheckbox(
            'tool_promptcoach/allowapply',
            get_string('allowapply', 'tool_promptcoach'),
            get_string('allowapply_desc', 'tool_promptcoach'),
            0
        ));
    }
    $ADMIN->add('tool_promptcoach_category', $settings);
    $settings = null;
}
