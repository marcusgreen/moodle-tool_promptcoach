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

use tool_promptcoach\local\access;
use tool_promptcoach\local\ai_manager_call;
use tool_promptcoach\local\forced_question;
use tool_promptcoach\local\llm_client;
use tool_promptcoach\local\provider_call;
use tool_promptcoach\local\provider_exception;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/classes/fixtures.php');

/**
 * Tests for the local_ai_manager backend.
 *
 * The AI manager itself is replaced by the ai_manager_call::$sender and backend::$availability
 * test hooks, so no tenant or AI tool needs to be set up.
 *
 * @package    tool_promptcoach
 * @copyright  2026 Marcus Green
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(backend::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(ai_manager_call::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(forced_question::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(llm_client::class)]
final class ai_manager_test extends \advanced_testcase {
    use fixtures;

    /** @var array[] Requests sent to the fake AI manager: [purpose, prompt, contextid]. */
    private array $requests = [];

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        if (!backend::ai_manager_installed()) {
            $this->markTestSkipped('local_ai_manager is not installed.');
        }
        $this->resetAfterTest();
        $this->setAdminUser();
        set_config('backend', backend::AI_MANAGER, 'tool_promptcoach');
        backend::$availability = fn(int $contextid) => null;
        provider_call::$sleeper = fn(int $seconds) => null;
    }

    #[\Override]
    protected function tearDown(): void {
        ai_manager_call::$sender = null;
        backend::$availability = null;
        provider_call::$sleeper = null;
        parent::tearDown();
    }

    /**
     * Make the fake AI manager answer with whatever the responder returns.
     *
     * @param \Closure $responder fn(string $purpose, string $prompt): array|string, a string is a 200 reply
     */
    private function fake_ai_manager(\Closure $responder): void {
        ai_manager_call::$sender = function (string $purpose, string $prompt, int $contextid) use ($responder) {
            $this->requests[] = [$purpose, $prompt, $contextid];
            $reply = $responder($purpose, $prompt);
            return is_string($reply)
                ? ['code' => 200, 'content' => $reply, 'model' => $purpose . '-model', 'prompttokens' => 7, 'completiontokens' => 3]
                : $reply;
        };
    }

    /**
     * A session snapshots the admin's purposes, and its clients and target use them.
     */
    public function test_session_uses_purposes(): void {
        global $DB;
        [$question] = $this->setup_fixtures();
        set_config('judgepurpose', 'chat', 'tool_promptcoach');

        $this->assertFalse(access::can_choose_models());
        $id = session_manager::create('AI manager', $question->id, 0, 0, null, []);
        $session = $DB->get_record('tool_promptcoach_session', ['id' => $id], '*', MUST_EXIST);
        $this->assertSame(backend::AI_MANAGER, $session->backend);
        $this->assertSame(['singleprompt', 'feedback', 'chat'], [$session->coachpurpose, $session->targetpurpose,
            $session->judgepurpose]);
        $this->assertSame('feedback', session_manager::target($session));

        $this->fake_ai_manager(fn($purpose, $prompt) => 'reply from ' . $purpose);
        $coach = session_manager::coach_client($session);
        $this->assertSame('reply from singleprompt', $coach->generate('Rewrite'));
        $this->assertSame('singleprompt-model', $coach->lastmodelused);
        $this->assertSame(7, $coach->lastprompttokens);
        $this->assertSame('reply from chat', session_manager::judge_client($session)->generate('Judge'));
        $this->assertSame((int) $session->contextid, $this->requests[0][2]);

        $this->expectException(\moodle_exception::class);
        session_manager::change_models($session, 1, 2, null);
    }

    /**
     * A session is refused when the AI manager is not available.
     */
    public function test_create_refused_when_unavailable(): void {
        [$question] = $this->setup_fixtures();
        backend::$availability = fn(int $contextid) => 'Quota used up';
        $this->expectExceptionMessage('Quota used up');
        session_manager::create('AI manager', $question->id, 0, 0, null, []);
    }

    /**
     * Target grading sends the feedback request to the target purpose and other requests to their own.
     */
    public function test_forced_question_routes_by_purpose(): void {
        global $CFG;
        require_once($CFG->libdir . '/questionlib.php');
        [$question] = $this->setup_fixtures();
        $this->fake_ai_manager(fn($purpose, $prompt) => 'ok');
        $forced = forced_question::from(\question_bank::load_question($question->id), 'feedback');

        $this->assertSame('ok', $forced->perform_request('Mark this'));
        $this->assertSame(7, $forced->lastprompttokens);
        $this->assertSame('feedback-model', $forced->modelused);
        $forced->perform_request('Translate this', 'translate');
        $this->assertSame(['feedback', 'translate'], array_column($this->requests, 0));
    }

    /**
     * Server errors are retried; quota and set-up errors stop the session; request errors do not.
     */
    public function test_errors(): void {
        $calls = 0;
        $this->fake_ai_manager(function () use (&$calls) {
            return ++$calls < 3 ? ['code' => 500, 'errormessage' => 'Busy'] : 'done';
        });
        $this->assertSame('done', ai_manager_call::send('feedback', 'x', 1)['content']);
        $this->assertSame(3, $calls);

        foreach ([429 => true, 403 => true, 400 => false] as $code => $fatal) {
            $calls = 0;
            $this->fake_ai_manager(function () use (&$calls, $code) {
                $calls++;
                return ['code' => $code, 'errormessage' => 'Error ' . $code];
            });
            try {
                ai_manager_call::send('feedback', 'x', 1);
                $this->fail('Expected an exception');
            } catch (provider_exception $e) {
                $this->assertSame($fatal, $e->fatal);
                $this->assertSame($code, $e->httpcode);
                $this->assertStringContainsString('Error ' . $code, $e->getMessage());
                $this->assertSame(1, $calls);
            }
        }
    }

    /**
     * A full coaching run goes through the AI manager for every call.
     */
    public function test_coaching_loop(): void {
        global $DB;
        [$question] = $this->setup_fixtures();
        $id = session_manager::create('AI manager', $question->id, 0, 0, null, ['repeats' => 1, 'maxiterations' => 1]);
        $session = $DB->get_record('tool_promptcoach_session', ['id' => $id], '*', MUST_EXIST);
        case_manager::save($session, (object) [
            'response' => 'asdf qwerty',
            'expectedfraction' => 0,
            'expectedfeedback' => 'That is a nonsense response, zero marks.',
        ]);
        case_manager::confirm($session);

        $this->fake_ai_manager(function (string $purpose, string $prompt) {
            if ($purpose === 'feedback') {
                return json_encode(['feedback' => 'Nonsense.', 'marks' => str_contains($prompt, 'STRICT') ? 0 : 1]);
            }
            if (str_contains($prompt, '=== AUTOMATED MARKER ===')) {
                return '{"score": 2, "reason": "Same point."}';
            }
            return json_encode(['aiprompt' => 'Mark it. Be STRICT.', 'markscheme' => '', 'rationale' => 'Stricter.']);
        });
        coach_loop::queue($DB->get_record('tool_promptcoach_session', ['id' => $id]), get_admin()->id);
        $this->runAdhocTasks(task\run_coaching::class);

        $session = $DB->get_record('tool_promptcoach_session', ['id' => $id], '*', MUST_EXIST);
        $this->assertSame(session_manager::STATUS_DONE, $session->status, (string) $session->lasterror);
        $purposes = array_unique(array_column($this->requests, 0));
        sort($purposes);
        $this->assertSame(['feedback', 'singleprompt'], $purposes);
        $best = $DB->get_record('tool_promptcoach_iteration', ['id' => $session->bestiterationid], '*', MUST_EXIST);
        $this->assertSame('Mark it. Be STRICT.', $best->aiprompt);
        $result = $DB->get_records('tool_promptcoach_result', ['iterationid' => $best->id]);
        $this->assertSame('feedback-model', reset($result)->modelused);
    }

    /**
     * Teachers see the entry points when the AI manager is available for the question's context.
     */
    public function test_entry_point(): void {
        global $DB;
        [$question] = $this->setup_fixtures();
        $question = question_finder::get_question($question->id);
        $context = \context::instance_by_id($question->contextid);
        $course = get_course($context->get_course_context()->instanceid);
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        role_assign(
            $DB->get_field('role', 'id', ['shortname' => local\role::SHORTNAME]),
            $teacher->id,
            \context_course::instance($course->id)
        );
        $other = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        role_assign(
            $DB->get_field('role', 'id', ['shortname' => local\role::SHORTNAME]),
            $other->id,
            \context_course::instance($course->id)
        );
        $row = (object) ['id' => $question->id, 'qtype' => 'aitext', 'contextid' => $question->contextid];

        $this->setUser($teacher);
        $this->assertTrue(entry_point::can_coach($row));

        // The result is cached per user and context, so check the unavailable case as another teacher.
        $this->setUser($other);
        backend::$availability = fn(int $contextid) => 'Not configured';
        $this->assertFalse(entry_point::can_coach($row));
        $this->assertSame('Not configured', entry_point::models_problem($context->id));
    }
}
