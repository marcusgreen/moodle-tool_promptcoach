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
 * Pick the question, the coach, target and judge models, and the loop settings for a new session.
 *
 * Custom data: courseid, categoryid, questions (from question_finder::get_questions()),
 * fixedquestion (bool, one question opened from the question bank), choosemodels (bool) and
 * defaultmodels (session_manager::default_models(), shown when models cannot be chosen) and
 * aimanager (bool, local_ai_manager purposes are used instead of models).
 *
 * @package    tool_promptcoach
 * @copyright  2026 Marcus Green
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class setup_form extends \moodleform {
    /**
     * Form definition.
     */
    protected function definition(): void {
        $mform = $this->_form;
        $mform->addElement('hidden', 'courseid', $this->_customdata['courseid']);
        $mform->setType('courseid', PARAM_INT);
        $mform->addElement('hidden', 'categoryid', $this->_customdata['categoryid']);
        $mform->setType('categoryid', PARAM_INT);

        $mform->addElement('text', 'name', get_string('sessionname', 'tool_promptcoach'), ['size' => 50]);
        $mform->setType('name', PARAM_TEXT);
        $mform->addRule('name', null, 'required', null, 'client');
        $mform->addRule('name', get_string('maximumchars', '', 255), 'maxlength', 255, 'client');
        $mform->setDefault('name', get_string('defaultsessionname', 'tool_promptcoach', userdate(time())));

        if (!empty($this->_customdata['fixedquestion'])) {
            $question = reset($this->_customdata['questions']);
            $mform->addElement('hidden', 'questionid', $question->id);
            $mform->setType('questionid', PARAM_INT);
            $label = get_string('questionlabel', 'tool_promptcoach', [
                'name' => format_string($question->name),
                'count' => $question->samplecount,
            ]);
            $mform->addElement('static', 'questionname', get_string('question'), $label);
            $mform->setDefault('name', get_string('defaultsessionname', 'tool_promptcoach', $question->name));
        } else {
            $this->add_question_select($mform);
        }

        $mform->addElement('header', 'modelshdr', get_string('models', 'tool_promptcoach'));
        $mform->setExpanded('modelshdr');
        if (!empty($this->_customdata['aimanager'])) {
            models_form::add_ai_manager_purposes($mform);
        } else if (!empty($this->_customdata['choosemodels'])) {
            models_form::add_model_fields($mform);
        } else {
            models_form::add_default_models($mform, $this->_customdata['defaultmodels']);
        }

        $mform->addElement('header', 'settingshdr', get_string('loopsettings', 'tool_promptcoach'));
        $mform->setExpanded('settingshdr', false);
        self::add_loop_settings($mform, session_manager::default_settings(), true);

        $this->add_action_buttons(true, get_string('createsession', 'tool_promptcoach'));
    }

    /**
     * Add the coaching loop settings fields.
     *
     * @param \MoodleQuickForm $mform
     * @param array $settings values to show, from session_manager::clean_settings()
     * @param bool $cases whether to include the settings used for case generation (holdout and case count)
     */
    public static function add_loop_settings(\MoodleQuickForm $mform, array $settings, bool $cases): void {
        $range = fn(int $from, int $to, int $step = 1) => array_combine(range($from, $to, $step), range($from, $to, $step));

        $mform->addElement(
            'select',
            'maxiterations',
            get_string('maxiterations', 'tool_promptcoach'),
            $range(1, session_manager::MAX_ITERATIONS)
        );
        $mform->setDefault('maxiterations', $settings['maxiterations']);
        // Entered as a percentage, stored from 0 to 1: see target_from_form().
        $mform->addElement('text', 'target', get_string('target', 'tool_promptcoach'), ['size' => 5]);
        $mform->setType('target', PARAM_FLOAT);
        $mform->setDefault('target', format_float($settings['target'] * 100, -1));
        $mform->addHelpButton('target', 'target', 'tool_promptcoach');
        $mform->addElement('select', 'patience', get_string('patience', 'tool_promptcoach'), $range(1, 5));
        $mform->setDefault('patience', $settings['patience']);
        $mform->addHelpButton('patience', 'patience', 'tool_promptcoach');
        $mform->addElement('select', 'repeats', get_string('repeats', 'tool_promptcoach'), $range(1, session_manager::MAX_REPEATS));
        $mform->setDefault('repeats', $settings['repeats']);
        $mform->addHelpButton('repeats', 'repeats', 'tool_promptcoach');
        if ($cases) {
            $mform->addElement('select', 'holdout', get_string('holdout', 'tool_promptcoach'), $range(0, 50, 5));
            $mform->setDefault('holdout', $settings['holdout']);
            $mform->addHelpButton('holdout', 'holdout', 'tool_promptcoach');
            $mform->addElement('select', 'casecount', get_string('casecount', 'tool_promptcoach'), $range(0, 30, 5));
            $mform->setDefault('casecount', $settings['casecount']);
            $mform->addHelpButton('casecount', 'casecount', 'tool_promptcoach');
        }
        $mform->addElement('advcheckbox', 'editmarkscheme', get_string('editmarkscheme', 'tool_promptcoach'));
        $mform->setDefault('editmarkscheme', $settings['editmarkscheme']);
        $mform->addHelpButton('editmarkscheme', 'editmarkscheme', 'tool_promptcoach');
    }

    /**
     * Validate the target score.
     *
     * @param array $data
     * @return array errors
     */
    public static function validate_target(array $data): array {
        if ((float) $data['target'] <= 0 || (float) $data['target'] > 100) {
            return ['target' => get_string('err_target', 'tool_promptcoach')];
        }
        return [];
    }

    /**
     * Turn the target score entered as a percentage into the stored value from 0 to 1.
     *
     * @param \stdClass|null $data submitted form data
     * @return \stdClass|null
     */
    public static function target_from_form(?\stdClass $data): ?\stdClass {
        if ($data && isset($data->target)) {
            $data->target = (float) $data->target / 100;
        }
        return $data;
    }

    /**
     * Submitted data, with the target score from 0 to 1.
     *
     * @return \stdClass|null
     */
    public function get_data() {
        return self::target_from_form(parent::get_data());
    }

    /**
     * Select of the questions in the chosen category.
     *
     * @param \MoodleQuickForm $mform
     */
    private function add_question_select(\MoodleQuickForm $mform): void {
        $questions = [];
        foreach ($this->_customdata['questions'] as $question) {
            $questions[$question->id] = get_string('questionlabel', 'tool_promptcoach', [
                'name' => format_string($question->name),
                'count' => $question->samplecount,
            ]);
        }
        $mform->addElement('select', 'questionid', get_string('question'), $questions);
        $mform->addRule('questionid', null, 'required', null, 'client');
    }

    /**
     * Validation: a listed question, different coach and target, sensible target.
     *
     * @param array $data
     * @param array $files
     * @return array
     */
    public function validation($data, $files): array {
        $errors = parent::validation($data, $files);
        if (!isset($this->_customdata['questions'][(int) $data['questionid']])) {
            $errors['questionid'] = get_string('required');
        }
        if (!empty($this->_customdata['choosemodels'])) {
            $errors += models_form::validate_models($data);
        }
        $errors += self::validate_target($data);
        return $errors;
    }
}
