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

namespace tool_promptcoach\form;

use tool_promptcoach\provider_finder;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/formslib.php');

/**
 * Change the coach, target and judge models of an existing session.
 *
 * Custom data: session (the session record), hasiterations (bool).
 *
 * @package    tool_promptcoach
 * @copyright  2026 Marcus Green
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class models_form extends \moodleform {
    /**
     * Add the coach, target and judge selects to a form.
     *
     * @param \MoodleQuickForm $mform
     */
    public static function add_model_fields(\MoodleQuickForm $mform): void {
        $providers = array_map(fn($p) => provider_finder::get_label($p), provider_finder::get_providers());
        $mform->addElement('select', 'coachid', get_string('coach', 'tool_promptcoach'), $providers);
        $mform->addHelpButton('coachid', 'coach', 'tool_promptcoach');
        $mform->addElement('select', 'targetid', get_string('targetmodel', 'tool_promptcoach'), $providers);
        $mform->addHelpButton('targetid', 'targetmodel', 'tool_promptcoach');
        if (count($providers) > 1) {
            $mform->setDefault('targetid', array_keys($providers)[1]);
        }
        $mform->addElement(
            'select',
            'judgeid',
            get_string('judge', 'tool_promptcoach'),
            [0 => get_string('judgesameascoach', 'tool_promptcoach')] + $providers
        );
        $mform->addHelpButton('judgeid', 'judge', 'tool_promptcoach');
    }

    /**
     * Validate the model selects: the target model must differ from the coach.
     *
     * @param array $data
     * @return array errors
     */
    public static function validate_models(array $data): array {
        if ((int) $data['coachid'] === (int) $data['targetid']) {
            return ['targetid' => get_string('err_samemodel', 'tool_promptcoach')];
        }
        return [];
    }

    /**
     * Form definition.
     */
    protected function definition(): void {
        $mform = $this->_form;
        $session = $this->_customdata['session'];

        $mform->addElement('hidden', 'id', $session->id);
        $mform->setType('id', PARAM_INT);

        if ($this->_customdata['hasiterations']) {
            $mform->addElement(
                'static',
                'resetwarning',
                '',
                \html_writer::div(get_string('changemodels_warning', 'tool_promptcoach'), 'alert alert-warning')
            );
        }
        self::add_model_fields($mform);
        $this->set_data([
            'coachid' => $session->coachproviderid,
            'targetid' => $session->targetproviderid,
            'judgeid' => (int) $session->judgeproviderid,
        ]);

        $this->add_action_buttons(true, get_string('savechanges'));
    }

    /**
     * Validation: different coach and target.
     *
     * @param array $data
     * @param array $files
     * @return array
     */
    public function validation($data, $files): array {
        return parent::validation($data, $files) + self::validate_models($data);
    }
}
