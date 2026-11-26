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

use tool_promptcoach\case_generator;
use tool_promptcoach\case_manager;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/formslib.php');

/**
 * Add an anchor case, or edit any case: response, expected mark and feedback, split, lock.
 *
 * Custom data: sessionid, defaultmark, isanchor (hides the split, anchors always train).
 *
 * @package    tool_promptcoach
 * @copyright  2026 Marcus Green
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class case_form extends \moodleform {
    /**
     * Form definition.
     */
    protected function definition(): void {
        $mform = $this->_form;

        $mform->addElement('hidden', 'id', $this->_customdata['sessionid']);
        $mform->setType('id', PARAM_INT);
        $mform->addElement('hidden', 'caseid', 0);
        $mform->setType('caseid', PARAM_INT);
        $mform->addElement('hidden', 'action', 'edit');
        $mform->setType('action', PARAM_ALPHA);

        $mform->addElement('textarea', 'response', get_string('response', 'tool_promptcoach'), ['rows' => 6, 'cols' => 80]);
        $mform->setType('response', PARAM_RAW);
        $mform->addRule('response', null, 'required', null, 'client');
        $mform->addHelpButton('response', 'response', 'tool_promptcoach');

        $mform->addElement('text', 'expectedmark', get_string('expectedmark', 'tool_promptcoach', format_float(
            $this->_customdata['defaultmark'],
            -1
        )), ['size' => 5]);
        $mform->setType('expectedmark', PARAM_FLOAT);
        $mform->addRule('expectedmark', null, 'required', null, 'client');
        $mform->setDefault('expectedmark', 0);

        $mform->addElement('textarea', 'expectedfeedback', get_string('expectedfeedback', 'tool_promptcoach'), [
            'rows' => 3,
            'cols' => 80,
        ]);
        $mform->setType('expectedfeedback', PARAM_RAW);
        $mform->addHelpButton('expectedfeedback', 'expectedfeedback', 'tool_promptcoach');

        $categories = ['' => get_string('none')];
        foreach (case_generator::CATEGORIES as $category) {
            $categories[$category] = get_string('category_' . $category, 'tool_promptcoach');
        }
        $mform->addElement('select', 'category', get_string('category', 'tool_promptcoach'), $categories);

        if (empty($this->_customdata['isanchor'])) {
            $mform->addElement('select', 'split', get_string('split', 'tool_promptcoach'), [
                case_manager::SPLIT_TRAIN => get_string('split_train', 'tool_promptcoach'),
                case_manager::SPLIT_HOLDOUT => get_string('split_holdout', 'tool_promptcoach'),
            ]);
            $mform->addHelpButton('split', 'split', 'tool_promptcoach');
            $mform->addElement('advcheckbox', 'locked', get_string('locked', 'tool_promptcoach'));
            $mform->addHelpButton('locked', 'locked', 'tool_promptcoach');
        }

        $this->add_action_buttons(true);
    }

    /**
     * Validation: mark within range.
     *
     * @param array $data
     * @param array $files
     * @return array
     */
    public function validation($data, $files): array {
        $errors = parent::validation($data, $files);
        if (trim($data['response']) === '') {
            $errors['response'] = get_string('required');
        }
        $max = (float) $this->_customdata['defaultmark'];
        if ((float) $data['expectedmark'] < 0 || (float) $data['expectedmark'] > $max) {
            $errors['expectedmark'] = get_string('err_markrange', 'tool_promptcoach', format_float($max, -1));
        }
        return $errors;
    }
}
