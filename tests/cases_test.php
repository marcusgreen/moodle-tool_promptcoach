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
 * Tests for case management and coach case generation. Coach calls return canned JSON.
 *
 * @package    tool_promptcoach
 * @copyright  2026 Marcus Green
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(case_manager::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(case_generator::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(task\generate_cases::class)]
final class cases_test extends \advanced_testcase {
    use fixtures;

    /** @var string[] Prompts sent to the fake coach. */
    private array $prompts = [];

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
    }

    #[\Override]
    protected function tearDown(): void {
        local\llm_client::$factory = null;
        parent::tearDown();
    }

    /**
     * Make coach calls return the given replies in turn, and record the prompts.
     *
     * @param string[] $replies
     */
    private function fake_coach(array $replies): void {
        $this->fake_llm(function (string $prompt) use (&$replies) {
            $this->prompts[] = $prompt;
            return (string) array_shift($replies);
        });
    }

    /**
     * Anchors are locked train cases marked as human; edits keep anchors in train.
     */
    public function test_save_anchor(): void {
        global $DB;
        $session = $this->create_session();
        $id = case_manager::save($session, (object) [
            'response' => ' asdf qwerty ',
            'expectedfraction' => 0,
            'expectedfeedback' => 'That is a nonsense response, zero marks.',
            'category' => 'nonsense',
            'split' => case_manager::SPLIT_HOLDOUT,
        ]);
        $case = $DB->get_record('tool_promptcoach_case', ['id' => $id]);
        $this->assertSame('asdf qwerty', $case->response);
        $this->assertSame(case_manager::SOURCE_ANCHOR, $case->source);
        $this->assertSame(case_manager::SPLIT_TRAIN, $case->split);
        $this->assertEquals(1, $case->locked);
        $this->assertSame(case_manager::BY_HUMAN, $case->expectationby);

        case_manager::save($session, (object) [
            'id' => $id,
            'response' => 'asdf',
            'expectedfraction' => 5,
            'category' => 'bogus',
            'split' => case_manager::SPLIT_HOLDOUT,
        ]);
        $case = $DB->get_record('tool_promptcoach_case', ['id' => $id]);
        $this->assertEquals(1, $case->expectedfraction);
        $this->assertNull($case->category);
        $this->assertSame(case_manager::SPLIT_TRAIN, $case->split);
    }

    /**
     * Holdout picks are spread over categories and skip anchors and locked cases.
     */
    public function test_assign_splits(): void {
        global $DB;
        $session = $this->create_session();
        case_manager::save($session, (object) ['response' => 'anchor', 'expectedfraction' => 0]);
        foreach (['full', 'full', 'partial', 'partial', 'nonsense', 'nonsense', 'short', 'short'] as $i => $category) {
            case_manager::save($session, (object) [
                'response' => "r$i",
                'expectedfraction' => 0.5,
                'category' => $category,
                'source' => case_manager::SOURCE_GENERATED,
            ], case_manager::BY_COACH);
        }
        case_manager::assign_splits($session, 50);

        $holdout = $DB->get_fieldset('tool_promptcoach_case', 'category', [
            'sessionid' => $session->id,
            'split' => case_manager::SPLIT_HOLDOUT,
        ]);
        sort($holdout);
        $this->assertSame(['full', 'nonsense', 'partial', 'short'], $holdout);
        $this->assertSame(case_manager::SPLIT_TRAIN, $DB->get_field('tool_promptcoach_case', 'split', [
            'sessionid' => $session->id,
            'source' => case_manager::SOURCE_ANCHOR,
        ]));
    }

    /**
     * Confirm needs cases, no pending ones and calls under the limit; reopen goes back to draft.
     */
    public function test_confirm(): void {
        global $DB;
        $session = $this->create_session();
        $this->assertSame('err_nocases', case_manager::confirm_problem($session));

        $id = case_manager::save($session, (object) ['response' => 'x', 'expectedfraction' => 0], case_manager::BY_PENDING);
        $this->assertSame('err_pendingcases', case_manager::confirm_problem($session));
        $DB->set_field('tool_promptcoach_case', 'expectationby', case_manager::BY_HUMAN, ['id' => $id]);

        set_config('maxcalls', 5, 'tool_promptcoach');
        $this->assertSame('err_toomanycalls', case_manager::confirm_problem($session));
        set_config('maxcalls', 0, 'tool_promptcoach');

        // The only case is an anchor, which keeps its split.
        $this->assertFalse(case_manager::confirm($session));
        $session = $DB->get_record('tool_promptcoach_session', ['id' => $session->id]);
        $this->assertSame(session_manager::STATUS_READY, $session->status);
        $this->assertSame(case_manager::SPLIT_TRAIN, $DB->get_field('tool_promptcoach_case', 'split', ['id' => $id]));

        try {
            case_manager::delete($session, $id);
            $this->fail('Cases of a ready session must not be deleted');
        } catch (\moodle_exception $e) {
            $this->assertSame('err_notdraft', $e->errorcode);
        }
        case_manager::reopen($session);
        $status = $DB->get_field('tool_promptcoach_session', 'status', ['id' => $session->id]);
        $this->assertSame(session_manager::STATUS_DRAFT, $status);
    }

    /**
     * Only a case in the nonsense category counts as a nonsense case.
     */
    public function test_has_nonsense(): void {
        $session = $this->create_session();
        case_manager::save($session, (object) ['response' => 'asdf qwerty', 'expectedfraction' => 0]);
        $this->assertFalse(case_manager::has_nonsense(case_manager::get_cases($session->id)));
        case_manager::save($session, (object) ['response' => 'zxcv', 'expectedfraction' => 0, 'category' => 'nonsense']);
        $this->assertTrue(case_manager::has_nonsense(case_manager::get_cases($session->id)));
    }

    /**
     * Confirming assigns holdout cases only if there are none yet.
     */
    public function test_confirm_assigns_splits(): void {
        global $DB;
        $addcases = function (\stdClass $session, ?int $holdoutindex): void {
            global $DB;
            for ($i = 0; $i < 8; $i++) {
                $DB->insert_record('tool_promptcoach_case', [
                    'sessionid' => $session->id,
                    'source' => case_manager::SOURCE_GENERATED,
                    'response' => "r$i",
                    'expectationby' => case_manager::BY_COACH,
                    'split' => $i === $holdoutindex ? case_manager::SPLIT_HOLDOUT : case_manager::SPLIT_TRAIN,
                    'timecreated' => time(),
                ]);
            }
        };
        $holdouts = fn(\stdClass $session) => $DB->count_records('tool_promptcoach_case', [
            'sessionid' => $session->id,
            'split' => case_manager::SPLIT_HOLDOUT,
        ]);

        $session = $this->create_session(['holdout' => 25]);
        $addcases($session, null);
        $this->assertTrue(case_manager::confirm($session));
        $this->assertEquals(2, $holdouts($session));

        // A split set by hand is kept.
        $session = $this->create_session(['holdout' => 25]);
        $addcases($session, 0);
        $this->assertFalse(case_manager::confirm($session));
        $this->assertEquals(1, $holdouts($session));
    }

    /**
     * The task imports samples (pending when the coach skips one), generates in batches, and returns to draft.
     */
    public function test_generate_task(): void {
        global $DB, $USER;
        $session = $this->create_session();
        case_manager::save($session, (object) [
            'response' => 'asdf qwerty',
            'expectedfraction' => 0,
            'expectedfeedback' => 'That is a nonsense response, zero marks.',
        ]);
        $samples = case_generator::samples_to_import($session);
        $this->assertNotEmpty($samples);

        $generated = array_map(fn($i) => [
            'category' => $i % 2 ? 'made-up' : 'partial',
            'response' => "Generated $i",
            'marks' => 99,
            'feedback' => "Feedback $i",
        ], range(1, 10));
        $generated[] = ['response' => '', 'marks' => 1];
        $this->fake_coach([
            // Import: the coach marks nothing, so every sample is pending.
            '{"cases": []}',
            // Generation batch 1 wrapped in prose and fences, then batch 2 after one bad reply.
            // phpcs:ignore moodle.Strings.ForbiddenStrings.Found -- Markdown code fences.
            "Sure!\n```json\n" . json_encode(['cases' => $generated]) . "\n```",
            'not json',
            json_encode(['cases' => [['category' => 'full', 'response' => 'Batch two', 'marks' => 0, 'feedback' => 'ok']]]),
        ]);

        session_manager::queue_generation($session, 12, true, $USER->id);
        $this->assertSame(
            case_generator::count_calls(12, count($samples)),
            (int) $DB->get_field('tool_promptcoach_session', 'total', ['id' => $session->id])
        );
        $this->expectOutputRegex('/cases stored/');
        $this->runAdhocTasks(task\generate_cases::class);

        $session = $DB->get_record('tool_promptcoach_session', ['id' => $session->id]);
        $this->assertSame(session_manager::STATUS_DRAFT, $session->status);
        $this->assertNull($session->lasterror);

        $cases = case_manager::get_cases($session->id);
        $bysource = [];
        foreach ($cases as $case) {
            $bysource[$case->source][] = $case;
        }
        $this->assertCount(count($samples), $bysource[case_manager::SOURCE_IMPORTED]);
        $this->assertSame(case_manager::BY_PENDING, reset($bysource[case_manager::SOURCE_IMPORTED])->expectationby);
        $this->assertCount(11, $bysource[case_manager::SOURCE_GENERATED]);
        $first = reset($bysource[case_manager::SOURCE_GENERATED]);
        $this->assertEquals(1, $first->expectedfraction);
        $this->assertNull($first->category);
        $this->assertSame(case_manager::BY_COACH, $first->expectationby);

        // The anchor is the style example and existing responses are listed.
        $this->assertStringContainsString('That is a nonsense response, zero marks.', $this->prompts[1]);
        $this->assertStringContainsString('- asdf qwerty', $this->prompts[1]);
        $this->assertStringContainsString('- Generated 1', $this->prompts[2]);
        $this->assertSame([], case_generator::samples_to_import($session));
    }

    /**
     * A coach failure is stored on the session, which goes back to draft.
     */
    public function test_generate_task_failure(): void {
        global $DB, $USER;
        $session = $this->create_session();
        $this->fake_coach(['nope', 'still nope']);
        session_manager::queue_generation($session, 5, false, $USER->id);
        $this->expectOutputRegex('/failed/');
        $this->runAdhocTasks(task\generate_cases::class);

        $session = $DB->get_record('tool_promptcoach_session', ['id' => $session->id]);
        $this->assertSame(session_manager::STATUS_DRAFT, $session->status);
        $this->assertSame(get_string('err_badjson', 'tool_promptcoach'), $session->lasterror);
    }
}
