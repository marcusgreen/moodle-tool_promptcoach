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

use context;
use moodle_exception;
use moodle_url;

/**
 * Who may use prompt coaching, and page setup for site and course users.
 *
 * Users with tool/promptcoach:use in the system context get the pages in Site administration.
 * Others, such as teachers given the "Prompt coach user" role in a course, get them in the
 * context of the question being coached. Without tool/promptcoach:manageall a user only sees
 * their own sessions.
 *
 * @package    tool_promptcoach
 * @copyright  2026 Marcus Green
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class access {
    /**
     * Whether the current user may use prompt coaching for the whole site.
     *
     * @return bool
     */
    public static function is_site_user(): bool {
        return has_capability('tool/promptcoach:use', \context_system::instance());
    }

    /**
     * Whether the current user may choose models other than the admin defaults.
     *
     * Nobody chooses models when local_ai_manager is the backend: the admin sets the purposes and
     * the AI manager picks the tools.
     *
     * @return bool
     */
    public static function can_choose_models(): bool {
        return !\tool_promptcoach\backend::uses_ai_manager()
            && has_capability('tool/promptcoach:choosemodels', \context_system::instance());
    }

    /**
     * Whether the current user may see and manage every user's sessions.
     *
     * @return bool
     */
    public static function can_manage_all(): bool {
        return has_capability('tool/promptcoach:manageall', \context_system::instance());
    }

    /**
     * Whether the current user may open a session: their own in a context where they can use
     * prompt coaching, or any session with tool/promptcoach:manageall.
     *
     * @param \stdClass $session
     * @return bool
     */
    public static function can_access_session(\stdClass $session): bool {
        global $USER;
        if (self::can_manage_all()) {
            return true;
        }
        if ((int) $session->usermodified !== (int) $USER->id) {
            return false;
        }
        $context = context::instance_by_id($session->contextid, IGNORE_MISSING);
        return $context && has_capability('tool/promptcoach:use', $context);
    }

    /**
     * Throw unless the current user may open the session.
     *
     * @param \stdClass $session
     * @throws moodle_exception
     */
    public static function require_session(\stdClass $session): void {
        if (!self::can_access_session($session)) {
            throw new moodle_exception('err_nosessionaccess', 'tool_promptcoach');
        }
    }

    /**
     * The context a session's pages are shown in: the question's, or system if it was deleted.
     *
     * @param \stdClass $session
     * @return context
     */
    public static function session_context(\stdClass $session): context {
        return context::instance_by_id($session->contextid, IGNORE_MISSING) ?: \context_system::instance();
    }

    /**
     * Set up a prompt coach page and check access.
     *
     * Site users get the admin page. Others must log in to the course of $context and have
     * tool/promptcoach:use there.
     *
     * @param moodle_url $url
     * @param context|null $context the question's context; null for pages without one
     */
    public static function setup_page(moodle_url $url, ?context $context): void {
        global $CFG, $PAGE;
        require_once($CFG->libdir . '/adminlib.php');

        if (self::is_site_user()) {
            admin_externalpage_setup('tool_promptcoach');
            $PAGE->set_url($url);
            return;
        }
        if (!$context) {
            require_login();
            throw new \required_capability_exception(\context_system::instance(), 'tool/promptcoach:use', 'nopermissions', '');
        }
        if ($context->contextlevel == CONTEXT_MODULE) {
            [$course, $cm] = get_course_and_cm_from_cmid($context->instanceid);
            require_login($course, false, $cm);
        } else if ($coursecontext = $context->get_course_context(false)) {
            require_login($coursecontext->instanceid);
        } else {
            require_login();
            $PAGE->set_context($context);
        }
        require_capability('tool/promptcoach:use', $context);
        $PAGE->set_url($url);
        $PAGE->set_pagelayout('admin');
        $title = get_string('pluginname', 'tool_promptcoach');
        $PAGE->set_title($title);
        $PAGE->set_heading($PAGE->course->id == SITEID ? $title : format_string($PAGE->course->fullname));
        $PAGE->navbar->add($title, new moodle_url('/admin/tool/promptcoach/index.php'));
    }

    /**
     * Set up a page of one session and check the user may open it.
     *
     * @param \stdClass $session
     * @param moodle_url $url
     */
    public static function setup_session_page(\stdClass $session, moodle_url $url): void {
        self::setup_page($url, context::instance_by_id($session->contextid, IGNORE_MISSING));
        self::require_session($session);
    }
}
