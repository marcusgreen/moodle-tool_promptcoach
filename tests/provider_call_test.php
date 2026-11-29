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

use core_ai\aiactions\responses\response_generate_text;
use tool_promptcoach\local\provider_call;
use tool_promptcoach\local\provider_exception;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/classes/fixtures.php');

/**
 * Tests for provider error handling: retries, classification and stopping the loop.
 *
 * @package    tool_promptcoach
 * @copyright  2026 Marcus Green
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(provider_call::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(provider_exception::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(local\forced_question::class)]
final class provider_call_test extends \advanced_testcase {
    use fixtures;

    /** @var int[] Retry delays requested. */
    private array $sleeps = [];

    /** @var int Processor calls made. */
    private int $calls = 0;

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        provider_call::$sleeper = function (int $seconds) {
            $this->sleeps[] = $seconds;
        };
    }

    #[\Override]
    protected function tearDown(): void {
        provider_call::$sleeper = null;
        provider_call::$processor = null;
        local\llm_client::$factory = null;
        evaluator::$questionfactory = null;
        parent::tearDown();
    }

    /**
     * A failed response, built for the core version: Moodle 5.1 added the error name before the message.
     *
     * @param int $code
     * @param string $error short error name, such as "Bad request"
     * @param string $message
     * @return response_generate_text
     */
    private function failure(int $code, string $error, string $message): response_generate_text {
        if (method_exists(response_generate_text::class, 'get_error')) {
            return new response_generate_text(false, $code, $error, $message);
        }
        return new response_generate_text(false, $code, $message);
    }

    /**
     * Make processor calls return (or throw) the given outcomes in turn; the last one repeats.
     *
     * @param array $outcomes response_generate_text objects or Throwables
     */
    private function processor(array $outcomes): void {
        provider_call::$processor = function () use ($outcomes) {
            $outcome = $outcomes[min($this->calls++, count($outcomes) - 1)];
            if ($outcome instanceof \Throwable) {
                throw $outcome;
            }
            return $outcome;
        };
    }

    /**
     * A successful reply with the given text.
     *
     * @param string $text
     * @return response_generate_text
     */
    private static function ok(string $text): response_generate_text {
        $response = new response_generate_text(true);
        $response->set_response_data(['generatedcontent' => $text, 'prompttokens' => 3, 'completiontokens' => 4]);
        return $response;
    }

    /**
     * Send one action to a fixture provider.
     *
     * @return array
     */
    private function send(): array {
        global $USER;
        [, $coachid] = $this->setup_fixtures();
        return provider_call::send(provider_finder::get_provider($coachid), new \core_ai\aiactions\generate_text(
            contextid: \context_system::instance()->id,
            userid: $USER->id,
            prompttext: 'Hello',
        ));
    }

    /**
     * A bad API key is fatal at once, keeps its status and says what to check.
     */
    public function test_auth_error_is_fatal(): void {
        $this->processor([$this->failure(401, 'Unauthorized', 'Unable to connect to the AI service.')]);
        try {
            $this->send();
            $this->fail('Expected provider_exception');
        } catch (provider_exception $e) {
            $this->assertTrue($e->fatal);
            $this->assertSame(401, $e->httpcode);
            $this->assertStringContainsString(get_string('hint_auth', 'tool_promptcoach'), $e->getMessage());
        }
        $this->assertSame(1, $this->calls);
        $this->assertSame([], $this->sleeps);
    }

    /**
     * Rate limits are retried with back-off, then succeed.
     */
    public function test_rate_limit_retried(): void {
        $this->processor([
            new response_generate_text(false, 429, 'Too many requests'),
            new response_generate_text(false, 429, 'Too many requests'),
            self::ok('Hi'),
        ]);
        $result = $this->send();
        $this->assertSame('Hi', $result['data']['generatedcontent']);
        $this->assertSame(provider_call::RETRY_DELAYS, $this->sleeps);
    }

    /**
     * A provider that crashes on the reply (as aiprovider_openai does on an HTML 404) is fatal after retries.
     */
    public function test_unreadable_reply(): void {
        $this->processor([new \TypeError('Argument #2 ($errormessage) must be of type string, null given')]);
        try {
            $this->send();
            $this->fail('Expected provider_exception');
        } catch (provider_exception $e) {
            $this->assertTrue($e->fatal);
            $this->assertSame(0, $e->httpcode);
            $this->assertStringContainsString('/chat/completions', $e->getMessage());
        }
        $this->assertSame(1 + count(provider_call::RETRY_DELAYS), $this->calls);
    }

    /**
     * A rejected request is not fatal and not retried.
     */
    public function test_request_error_not_fatal(): void {
        $this->processor([$this->failure(400, 'Bad request', 'Prompt too long')]);
        try {
            $this->send();
            $this->fail('Expected provider_exception');
        } catch (provider_exception $e) {
            $this->assertFalse($e->fatal);
            $this->assertStringContainsString('Prompt too long', $e->getMessage());
        }
        $this->assertSame(1, $this->calls);
    }

    /**
     * A fatal target model error stops the loop with the reason, storing nothing for the failed call;
     * a non-fatal one is stored against the case. After the provider is fixed the session resumes.
     */
    public function test_loop_stops_and_resumes(): void {
        global $DB, $USER;
        $session = $this->create_session(['maxiterations' => 1, 'target' => 0.5]);
        foreach (['one', 'two'] as $response) {
            case_manager::save($session, (object) ['response' => $response, 'expectedfraction' => 1]);
        }
        case_manager::confirm($session);
        $session = $DB->get_record('tool_promptcoach_session', ['id' => $session->id]);
        $this->fake_llm(fn() => '{"score": 2, "reason": "ok"}');

        // First case: request rejected (stored). Second case: bad key (stops the session).
        $this->processor([
            $this->failure(400, 'Bad request', 'Too long'),
            $this->failure(401, 'Unauthorized', 'Unable to connect'),
        ]);
        coach_loop::queue($session, $USER->id);
        $this->expectOutputRegex('/HTTP 401/');
        $sink = $this->redirectMessages();
        $this->runAdhocTasks(task\run_coaching::class);
        $this->assertDebuggingCalledCount(2);
        $messages = $sink->get_messages();
        $sink->close();
        $this->assertCount(1, $messages);
        $this->assertSame(get_string('messagecoachingfailed_subject', 'tool_promptcoach', 'Test'), $messages[0]->subject);
        $this->assertStringContainsString('HTTP 401', $messages[0]->fullmessage);

        $session = $DB->get_record('tool_promptcoach_session', ['id' => $session->id]);
        $this->assertSame(session_manager::STATUS_FAILED, $session->status);
        $this->assertStringContainsString('HTTP 401', $session->lasterror);
        $results = $DB->get_records('tool_promptcoach_result');
        $this->assertCount(1, $results);
        $this->assertStringContainsString('Too long', reset($results)->error);

        // Provider fixed: resume grades the second case only and finishes.
        $this->calls = 0;
        $this->processor([self::ok('{"feedback": "Good", "marks": 1}')]);
        coach_loop::queue($session, $USER->id);
        $this->runAdhocTasks(task\run_coaching::class);

        $session = $DB->get_record('tool_promptcoach_session', ['id' => $session->id]);
        $this->assertSame(session_manager::STATUS_DONE, $session->status);
        $this->assertNull($session->lasterror);
        $this->assertSame(1, $this->calls);
        $this->assertEquals(2, $DB->count_records('tool_promptcoach_result'));
    }
}
