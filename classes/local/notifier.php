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

use moodle_url;
use tool_promptcoach\session_manager;

/**
 * Tells the user who started background work on a session that it has ended.
 *
 * @package    tool_promptcoach
 * @copyright  2026 Marcus Green
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class notifier {
    /**
     * After a coaching run: a message if it finished or failed. A cancelled run sends nothing,
     * as the user stopped it.
     *
     * @param int $sessionid
     * @param int $userid the user who started the run
     */
    public static function coaching_ended(int $sessionid, int $userid): void {
        global $DB;
        $session = $DB->get_record('tool_promptcoach_session', ['id' => $sessionid]);
        if (!$session || !in_array($session->status, [session_manager::STATUS_DONE, session_manager::STATUS_FAILED])) {
            return;
        }
        $url = new moodle_url('/admin/tool/promptcoach/view.php', ['id' => $session->id]);
        $failed = $session->status === session_manager::STATUS_FAILED;
        $kind = $failed ? 'coachingfailed' : 'coachingdone';
        self::send('coaching', $session, $userid, $url, $kind, [
            'reason' => (string) $session->stage,
            'error' => (string) $session->lasterror,
        ]);
    }

    /**
     * After case generation that was not cancelled: how many cases were written, or why it stopped.
     *
     * @param \stdClass $session
     * @param int $userid the user who started the generation
     * @param int $stored cases written
     * @param string|null $error why generation stopped, or null
     */
    public static function cases_generated(\stdClass $session, int $userid, int $stored, ?string $error): void {
        $url = new moodle_url('/admin/tool/promptcoach/cases.php', ['id' => $session->id]);
        self::send('cases', $session, $userid, $url, $error === null ? 'casesdone' : 'casesfailed', [
            'count' => $stored,
            'error' => (string) $error,
        ]);
    }

    /**
     * Send one notification.
     *
     * @param string $provider message provider name
     * @param \stdClass $session
     * @param int $userid recipient
     * @param moodle_url $url
     * @param string $kind lang string prefix: message{$kind}_subject and message{$kind}_body
     * @param array $a extra placeholders for the body
     */
    private static function send(string $provider, \stdClass $session, int $userid, moodle_url $url, string $kind, array $a): void {
        $user = \core_user::get_user($userid);
        if (!$user || $user->deleted || $user->suspended) {
            return;
        }
        $name = format_string($session->name, true, ['context' => \context_system::instance()]);
        $a = (object) ($a + ['name' => $name, 'url' => $url->out(false)]);
        $body = get_string("message{$kind}_body", 'tool_promptcoach', $a);

        $message = new \core\message\message();
        $message->component = 'tool_promptcoach';
        $message->name = $provider;
        $message->userfrom = \core_user::get_noreply_user();
        $message->userto = $user;
        $message->subject = get_string("message{$kind}_subject", 'tool_promptcoach', $name);
        $message->fullmessage = $body;
        $message->fullmessageformat = FORMAT_PLAIN;
        $message->fullmessagehtml = text_to_html(s($body), false, false, true);
        $message->smallmessage = $message->subject;
        $message->notification = 1;
        $message->contexturl = $url->out(false);
        $message->contexturlname = $name;
        message_send($message);
    }
}
