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

use moodle_url;
use tool_promptcoach\local\access;

/**
 * Links to prompt coaching from question editing, called by qtype_aitext.
 *
 * qtype_aitext checks that this class exists, so it works without this plugin. Everything else,
 * including whether the user may coach the question, is decided here.
 *
 * @package    tool_promptcoach
 * @copyright  2026 Marcus Green
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class entry_point {
    /**
     * Whether the current user may coach the prompt of a question.
     *
     * They need tool/promptcoach:use in the question's context, edit access to the question, and
     * either tool/promptcoach:choosemodels or usable default models.
     *
     * @param \stdClass $question question row with id and qtype, and ideally contextid
     * @return bool
     */
    public static function can_coach(\stdClass $question): bool {
        global $CFG, $USER;
        require_once($CFG->libdir . '/questionlib.php');

        if (empty($question->id) || ($question->qtype ?? '') !== 'aitext' || !get_config('tool_promptcoach', 'version')) {
            return false;
        }
        $contextid = $question->contextid ?? question_finder::get_question((int) $question->id)?->contextid;
        $context = $contextid ? \context::instance_by_id($contextid, IGNORE_MISSING) : null;
        if (!$context || !has_capability('tool/promptcoach:use', $context)) {
            return false;
        }
        // The question bank calls this for every row, so check the models once per request.
        $cache = \cache::make_from_params(\cache_store::MODE_REQUEST, 'tool_promptcoach', 'entrypoint');
        $key = $USER->id . '_' . $context->id;
        $usable = $cache->get($key);
        if ($usable === false) {
            $usable = (int) (self::models_problem($context->id) === null);
            $cache->set($key, $usable);
        }
        return $usable && question_has_capability_on($question, 'edit');
    }

    /**
     * Why the current user has no models to coach with in a context, or null if they have.
     *
     * @param int $contextid the question's context
     * @return string|null message
     */
    public static function models_problem(int $contextid): ?string {
        if (backend::uses_ai_manager()) {
            return backend::ai_manager_problem($contextid);
        }
        if (access::can_choose_models()) {
            return count(provider_finder::get_providers()) >= 2 ? null : get_string(
                'noproviders',
                'tool_promptcoach',
                (new moodle_url('/admin/settings.php', ['section' => 'aiprovider']))->out()
            );
        }
        return session_manager::default_models() ? null : get_string('nodefaultmodels', 'tool_promptcoach');
    }

    /**
     * URL of the page that starts a session on a question.
     *
     * @param int $questionid
     * @param moodle_url|null $returnurl where to go back to, a page of this site
     * @return moodle_url
     */
    public static function url(int $questionid, ?moodle_url $returnurl = null): moodle_url {
        $params = ['questionid' => $questionid];
        if ($returnurl) {
            $params['returnurl'] = $returnurl->out_as_local_url(false);
        }
        return new moodle_url('/admin/tool/promptcoach/setup.php', $params);
    }

    /**
     * Item for the question bank Edit menu of an AIText question.
     *
     * @param \stdClass $question question bank row
     * @return \action_menu_link|null null if the user may not coach the question
     */
    public static function question_bank_action(\stdClass $question): ?\action_menu_link {
        global $PAGE;
        if (!self::can_coach($question)) {
            return null;
        }
        return new \action_menu_link_secondary(
            self::url((int) $question->id, $PAGE->has_set_url() ? $PAGE->url : null),
            new \pix_icon('icon', '', 'tool_promptcoach'),
            get_string('tuneprompt', 'tool_promptcoach')
        );
    }

    /**
     * Link for the AIText editing form, opening prompt coaching in a new tab.
     *
     * @param \stdClass $question the question being edited
     * @return string HTML, empty if the user may not coach the question
     */
    public static function edit_form_link(\stdClass $question): string {
        if (!self::can_coach($question)) {
            return '';
        }
        $link = \html_writer::link(
            self::url((int) $question->id),
            get_string('tuneprompt', 'tool_promptcoach'),
            ['target' => '_blank', 'rel' => 'noopener']
        );
        return $link . \html_writer::div(get_string('tuneprompt_desc', 'tool_promptcoach'), 'form-text text-muted');
    }
}
