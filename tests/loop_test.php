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

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/classes/fixtures.php');

/**
 * Tests for the coaching loop, evaluator and refiner, with fake target, judge and coach models.
 *
 * The fake target model marks every response correctly only when the AI prompt contains "STRICT";
 * otherwise it gives full marks to everything.
 *
 * @package    tool_promptcoach
 * @copyright  2026 Marcus Green
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(coach_loop::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(evaluator::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(refiner::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(task\run_coaching::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(output\session_page::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(local\notifier::class)]
final class loop_test extends \advanced_testcase {
    use fixtures;

    /** @var string[] Refine prompts sent to the coach. */
    private array $refineprompts = [];

    /** @var string[] Prompts sent to the judge. */
    private array $judgeprompts = [];

    /** @var int Target model calls made. */
    private int $targetcalls = 0;

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
    }

    #[\Override]
    protected function tearDown(): void {
        local\llm_client::$factory = null;
        evaluator::$questionfactory = null;
        parent::tearDown();
    }

    /**
     * A ready session with an anchor, three train cases and one holdout case.
     *
     * @param array $settings
     * @return \stdClass
     */
    private function ready_session(array $settings): \stdClass {
        global $DB;
        $session = $this->create_session($settings + ['repeats' => 1]);
        case_manager::save($session, (object) [
            'response' => 'asdf qwerty',
            'expectedfraction' => 0,
            'expectedfeedback' => 'That is a nonsense response, zero marks.',
        ]);
        foreach (['good' => 1, 'half' => 0.5, 'bad' => 0, 'secret holdout' => 0] as $response => $fraction) {
            case_manager::save($session, (object) [
                'response' => $response,
                'expectedfraction' => $fraction,
                'source' => case_manager::SOURCE_GENERATED,
                'split' => $response === 'secret holdout' ? case_manager::SPLIT_HOLDOUT : case_manager::SPLIT_TRAIN,
            ]);
        }
        case_manager::confirm($session);
        return $DB->get_record('tool_promptcoach_session', ['id' => $session->id]);
    }

    /**
     * Install the fakes.
     *
     * @param \Closure $rewrite fn(): array, the coach's rewrite JSON
     * @param \Closure|null $ontarget called on each target model call
     */
    private function fakes(\Closure $rewrite, ?\Closure $ontarget = null): void {
        $expected = ['asdf qwerty' => 0, 'good' => 1, 'half' => 0.5, 'bad' => 0, 'secret holdout' => 0];
        $this->fake_target(function (string $prompt) use ($expected, $ontarget) {
            $this->targetcalls++;
            if ($ontarget) {
                $ontarget($this->targetcalls);
            }
            $marks = 1;
            if (str_contains($prompt, 'STRICT')) {
                foreach ($expected as $response => $fraction) {
                    if (str_contains($prompt, $response)) {
                        $marks = $fraction;
                    }
                }
            }
            return json_encode(['feedback' => 'Some feedback', 'marks' => $marks]);
        });
        $this->fake_llm(function (string $prompt) use ($rewrite) {
            if (str_contains($prompt, '=== AUTOMATED MARKER ===')) {
                $this->judgeprompts[] = $prompt;
                return '{"score": 2, "reason": "Same point."}';
            }
            $this->refineprompts[] = $prompt;
            return json_encode($rewrite());
        });
    }

    /**
     * Run the queued coaching task.
     *
     * @param \stdClass $session
     * @return \stdClass the session afterwards
     */
    private function run_task(\stdClass $session): \stdClass {
        global $DB;
        $this->runAdhocTasks(task\run_coaching::class);
        return $DB->get_record('tool_promptcoach_session', ['id' => $session->id]);
    }

    /**
     * A good rewrite reaches the target; the coach never sees holdout cases.
     */
    public function test_reaches_target(): void {
        global $DB, $USER;
        $session = $this->ready_session(['target' => 0.95, 'maxiterations' => 3]);
        $this->fakes(fn() => ['aiprompt' => 'Mark it. Be STRICT.', 'markscheme' => 'ignored', 'rationale' => 'Tighter.']);

        coach_loop::queue($session, $USER->id);
        $sink = $this->redirectMessages();
        $session = $this->run_task($session);

        $this->assertSame(session_manager::STATUS_DONE, $session->status);
        $this->assertSame(get_string('stop_target', 'tool_promptcoach'), $session->stage);

        // The user who started the run is told it finished.
        $messages = $sink->get_messages();
        $sink->close();
        $this->assertCount(1, $messages);
        $this->assertSame('coaching', $messages[0]->eventtype);
        $this->assertEquals($USER->id, $messages[0]->useridto);
        $this->assertSame(get_string('messagecoachingdone_subject', 'tool_promptcoach', 'Test'), $messages[0]->subject);

        // Target model calls report 100 in and 20 out, the one rewrite 10 and 5; the judge is not counted.
        $this->assertSame(['in' => 1010, 'out' => 205], output\session_page::tokens_used($session->id));
        $iterations = array_values($DB->get_records('tool_promptcoach_iteration', ['sessionid' => $session->id], 'iteration'));
        $this->assertCount(2, $iterations);
        $this->assertLessThan(0.95, (float) $iterations[0]->trainscore);
        $this->assertEqualsWithDelta(1.0, (float) $iterations[1]->trainscore, 1e-6);
        $this->assertEqualsWithDelta(1.0, (float) $iterations[1]->holdoutscore, 1e-6);
        $this->assertEquals($iterations[1]->id, $session->bestiterationid);
        $this->assertSame('Tighter.', $iterations[1]->rationale);
        // The markscheme may not be edited by default.
        $this->assertSame($session->origmarkscheme, $iterations[1]->markscheme);
        $this->assertEquals(10, $iterations[1]->coachprompttokens);

        // Each iteration: 5 target model and 5 judge calls; plus one rewrite.
        $this->assertEquals(21, $session->completed);
        $this->assertEquals(10, $this->targetcalls);

        $this->assertCount(1, $this->refineprompts);
        $this->assertStringContainsString('That is a nonsense response, zero marks.', $this->refineprompts[0]);
        $this->assertStringNotContainsString('secret holdout', $this->refineprompts[0]);

        // The judge checks feedback rules against the teacher's original instructions, not the rewrite.
        $this->assertCount(10, $this->judgeprompts);
        $this->assertStringContainsString('=== MARKING INSTRUCTIONS SET BY THE TEACHER ===', end($this->judgeprompts));
        $this->assertStringNotContainsString('Be STRICT.', end($this->judgeprompts));

        $sent = $DB->get_field_select(
            'tool_promptcoach_result',
            'promptsent',
            'iterationid = ? AND attempt = 1',
            [$iterations[1]->id],
            IGNORE_MULTIPLE
        );
        $this->assertStringContainsString('Be STRICT.', $sent);

        // The original prompt gives full marks to everything: only "good" is marked as expected.
        $original = evaluator::mark_stats($session, $iterations[0]->id);
        $this->assertSame(5, $original['marked']);
        $this->assertSame(1, $original['exact']);
        $this->assertEqualsWithDelta(0.7 * $session->defaultmark, $original['avgdiff'], 1e-6);
        $best = evaluator::mark_stats($session, $iterations[1]->id);
        $this->assertSame(['marked' => 5, 'exact' => 5], array_slice($best, 0, 2));
        $this->assertEqualsWithDelta(0.0, $best['avgdiff'], 1e-6);

        $records = $DB->get_records('tool_promptcoach_iteration', ['sessionid' => $session->id]);
        $outcome = output\session_page::outcome($session, $records);
        $this->assertStringContainsString(get_string('stop_target', 'tool_promptcoach'), $outcome);
        $this->assertStringContainsString(get_string('outcome_best_holdout', 'tool_promptcoach', [
            'iteration' => 1,
            'from' => format_float((float) $iterations[0]->holdoutscore, 2),
            'to' => format_float(1, 2),
            'trainfrom' => format_float((float) $iterations[0]->trainscore, 2),
            'trainto' => format_float(1, 2),
        ]), $outcome);
        $this->assertStringContainsString(get_string('outcome_exact_compare', 'tool_promptcoach', [
            'exact' => 5, 'marked' => 5, 'origexact' => 1, 'origmarked' => 5,
        ]), $outcome);
        $this->assertStringContainsString(get_string('outcome_nobias', 'tool_promptcoach'), $outcome);
    }

    /**
     * Rewrites that do not help stop the loop after the patience limit; the original stays best.
     */
    public function test_patience(): void {
        global $DB, $USER;
        $session = $this->ready_session(['target' => 0.95, 'maxiterations' => 5, 'patience' => 2]);
        $this->fakes(fn() => ['aiprompt' => 'Mark it kindly.', 'rationale' => 'Kinder.']);

        coach_loop::queue($session, $USER->id);
        $session = $this->run_task($session);

        $this->assertSame(get_string('stop_patience', 'tool_promptcoach'), $session->stage);
        $this->assertEquals(3, $DB->count_records('tool_promptcoach_iteration', ['sessionid' => $session->id]));
        $this->assertEquals(0, $DB->get_field('tool_promptcoach_iteration', 'iteration', ['id' => $session->bestiterationid]));
        // The second rewrite is shown the first one in the history.
        $this->assertStringContainsString('Kinder.', $this->refineprompts[1]);

        // The original stays best, and the outcome says so, with the target model's bias.
        $records = $DB->get_records('tool_promptcoach_iteration', ['sessionid' => $session->id]);
        $outcome = output\session_page::outcome($session, $records);
        $this->assertStringContainsString(get_string('outcome_nobetter', 'tool_promptcoach'), $outcome);
        $this->assertStringContainsString(
            get_string('outcome_generous', 'tool_promptcoach', format_float(0.7 * $session->defaultmark, 2, true, true)),
            $outcome
        );
    }

    /**
     * An invalid rewrite is retried once, then recorded as a failed iteration.
     */
    public function test_invalid_rewrite(): void {
        global $DB, $USER;
        $session = $this->ready_session(['target' => 0.95, 'maxiterations' => 1]);
        $this->fakes(fn() => ['aiprompt' => '   ']);

        coach_loop::queue($session, $USER->id);
        $session = $this->run_task($session);

        $this->assertSame(session_manager::STATUS_DONE, $session->status);
        $this->assertSame(get_string('stop_maxiterations', 'tool_promptcoach'), $session->stage);
        $this->assertCount(2, $this->refineprompts);
        $this->assertStringContainsString(get_string('err_rewriteempty', 'tool_promptcoach'), $this->refineprompts[1]);
        $failed = $DB->get_record('tool_promptcoach_iteration', ['sessionid' => $session->id, 'iteration' => 1]);
        $this->assertSame(get_string('err_rewriteempty', 'tool_promptcoach'), $failed->error);
        $this->assertNull($failed->trainscore);
    }

    /**
     * A cancelled session stops part way and resumes without repeating work.
     */
    public function test_cancel_and_resume(): void {
        global $DB, $USER;
        $session = $this->ready_session(['target' => 0.95, 'maxiterations' => 3]);
        $sessionid = $session->id;
        $this->fakes(
            fn() => ['aiprompt' => 'Be STRICT.', 'rationale' => 'Tighter.'],
            function (int $call) use ($sessionid) {
                if ($call === 2) {
                    session_manager::cancel($sessionid);
                }
            }
        );

        coach_loop::queue($session, $USER->id);
        $session = $this->run_task($session);
        $this->assertSame(session_manager::STATUS_CANCELLED, $session->status);
        $this->assertEquals(2, $DB->count_records('tool_promptcoach_result'));

        coach_loop::queue($session, $USER->id);
        $session = $this->run_task($session);
        $this->assertSame(session_manager::STATUS_DONE, $session->status);
        $this->assertEquals(10, $this->targetcalls);
        $this->assertEquals(10, $DB->count_records('tool_promptcoach_result'));
    }

    /**
     * Responses outside the word limits are recorded as skipped and not scored; replies without a mark are errors.
     */
    public function test_skipped_and_no_marks(): void {
        global $DB, $USER;
        $session = $this->ready_session(['target' => 0.95, 'maxiterations' => 1]);
        $DB->set_field('qtype_aitext', 'minwordlimit', 2, ['questionid' => $session->questionid]);
        \question_bank::notify_question_edited($session->questionid);
        $this->fake_target(fn() => 'I cannot decide.');
        $this->fake_llm(fn() => json_encode(['aiprompt' => 'x']));

        coach_loop::queue($session, $USER->id);
        $session = $this->run_task($session);

        // Only "asdf qwerty" and "secret holdout" have two words.
        $this->assertEquals(3, $DB->count_records('tool_promptcoach_result', ['skipped' => 1]) / 2);
        $errors = $DB->get_records_select('tool_promptcoach_result', 'error IS NOT NULL');
        $this->assertCount(4, $errors);
        $this->assertSame(get_string('err_nomarks', 'tool_promptcoach'), reset($errors)->error);
        $iteration = $DB->get_record('tool_promptcoach_iteration', ['sessionid' => $session->id, 'iteration' => 0]);
        $this->assertEqualsWithDelta(0.0, (float) $iteration->trainscore, 1e-6);
    }

    /**
     * The target stops the loop only when both the train and the holdout score reach it.
     */
    public function test_stop_reason_uses_lower_score(): void {
        $settings = ['target' => 0.95, 'maxiterations' => 5, 'patience' => 2];
        $iteration = fn(?float $train, ?float $holdout) => (object) [
            'iteration' => 0,
            'trainscore' => $train,
            'holdoutscore' => $holdout,
        ];

        $best = $iteration(0.91, 1.0);
        $this->assertNull(coach_loop::stop_reason([$best], $best, $settings));
        $best = $iteration(1.0, 0.9);
        $this->assertNull(coach_loop::stop_reason([$best], $best, $settings));
        $best = $iteration(0.96, 0.95);
        $this->assertSame('target', coach_loop::stop_reason([$best], $best, $settings));
        $best = $iteration(0.96, null);
        $this->assertSame('target', coach_loop::stop_reason([$best], $best, $settings));
    }
}
