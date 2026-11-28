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

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/formslib.php');

/**
 * Ask the coach to write responses and/or mark the question's sample responses.
 *
 * Custom data: sessionid, casecount (default), toimport (number of sample responses not imported yet).
 *
 * @package    tool_promptcoach
 * @copyright  2026 Marcus Green
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class generate_form extends \moodleform {
    /**
     * Form definition.
     */
    protected function definition(): void {
        $mform = $this->_form;
        $mform->addElement('hidden', 'id', $this->_customdata['sessionid']);
        $mform->setType('id', PARAM_INT);
        $mform->addElement('hidden', 'action', 'generate');
        $mform->setType('action', PARAM_ALPHA);

        $counts = array_combine(range(0, 30, 5), range(0, 30, 5));
        $mform->addElement('select', 'count', get_string('casecount', 'tool_promptcoach'), $counts);
        $mform->setDefault('count', $this->_customdata['casecount']);
        $mform->addHelpButton('count', 'casecount', 'tool_promptcoach');

        $boxes = [];
        foreach (case_generator::CATEGORIES as $category) {
            $boxes[] = $mform->createElement('advcheckbox', $category, '', get_string('category_' . $category, 'tool_promptcoach'));
            $mform->setDefault("categories[$category]", 1);
        }
        $mform->addGroup($boxes, 'categories', get_string('categories', 'tool_promptcoach'), ' ', true);
        $mform->addHelpButton('categories', 'categories', 'tool_promptcoach');
        $mform->hideIf('categories', 'count', 'eq', 0);

        $toimport = (int) $this->_customdata['toimport'];
        if ($toimport) {
            $mform->addElement('advcheckbox', 'import', get_string('importsamples', 'tool_promptcoach', $toimport));
            $mform->setDefault('import', 1);
        }
        $mform->addElement('submit', 'submitbutton', get_string('generate', 'tool_promptcoach'));
    }

    /**
     * Validation: something to do.
     *
     * @param array $data
     * @param array $files
     * @return array
     */
    public function validation($data, $files): array {
        $errors = parent::validation($data, $files);
        if (empty($data['count']) && empty($data['import'])) {
            $errors['count'] = get_string('err_nothingtogenerate', 'tool_promptcoach');
        }
        if (!empty($data['count']) && !array_filter($data['categories'] ?? [])) {
            $errors['categories'] = get_string('err_nocategories', 'tool_promptcoach');
        }
        return $errors;
    }
}
