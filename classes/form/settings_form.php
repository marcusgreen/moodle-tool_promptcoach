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

use tool_promptcoach\session_manager;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/formslib.php');

/**
 * Change the name and coaching settings of an existing session.
 *
 * Custom data: session (the session record), hasiterations (bool).
 * The holdout and case count settings are only shown while the cases are still a draft.
 *
 * @package    tool_promptcoach
 * @copyright  2026 Marcus Green
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class settings_form extends \moodleform {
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
                \html_writer::div(get_string('editsettings_warning', 'tool_promptcoach'), 'alert alert-warning')
            );
        }

        $mform->addElement('text', 'name', get_string('sessionname', 'tool_promptcoach'), ['size' => 50]);
        $mform->setType('name', PARAM_TEXT);
        $mform->addRule('name', null, 'required', null, 'client');
        $mform->addRule('name', get_string('maximumchars', '', 255), 'maxlength', 255, 'client');
        $mform->setDefault('name', $session->name);

        setup_form::add_loop_settings(
            $mform,
            session_manager::get_settings($session),
            $session->status === session_manager::STATUS_DRAFT
        );

        $this->add_action_buttons(true, get_string('savechanges'));
    }

    /**
     * Validation: a sensible target.
     *
     * @param array $data
     * @param array $files
     * @return array
     */
    public function validation($data, $files): array {
        return parent::validation($data, $files) + setup_form::validate_target($data);
    }

    /**
     * Submitted data, with the target score from 0 to 1.
     *
     * @return \stdClass|null
     */
    public function get_data() {
        return setup_form::target_from_form(parent::get_data());
    }
}
