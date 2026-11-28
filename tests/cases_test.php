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
#[\PHPUnit\Framework\Attributes\CoversClass(output\case_editable::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(question_finder::class)]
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
        $sink = $this->redirectMessages();
        $this->runAdhocTasks(task\generate_cases::class);
        $messages = $sink->get_messages();
        $sink->close();
        $this->assertCount(1, $messages);
        $this->assertSame('cases', $messages[0]->eventtype);
        $this->assertSame(get_string('messagecasesdone_subject', 'tool_promptcoach', 'Test'), $messages[0]->subject);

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
        $sink = $this->redirectMessages();
        $this->runAdhocTasks(task\generate_cases::class);
        $messages = $sink->get_messages();
        $sink->close();
        $this->assertCount(1, $messages);
        $this->assertSame(get_string('messagecasesfailed_subject', 'tool_promptcoach', 'Test'), $messages[0]->subject);

        $session = $DB->get_record('tool_promptcoach_session', ['id' => $session->id]);
        $this->assertSame(session_manager::STATUS_DRAFT, $session->status);
        $this->assertSame(get_string('err_badjson', 'tool_promptcoach'), $session->lasterror);
    }

    /**
     * A draft session with an anchor and two coach cases, one of them still needing a mark.
     *
     * @return array [session, anchor id, coach case id, pending case id]
     */
    private function review_session(): array {
        $session = $this->create_session();
        $anchor = case_manager::save($session, (object) ['response' => 'asdf qwerty', 'expectedfraction' => 0]);
        $coach = case_manager::save($session, (object) [
            'response' => 'A partial answer',
            'expectedfraction' => 0.5,
            'source' => case_manager::SOURCE_GENERATED,
        ], case_manager::BY_COACH);
        $pending = case_manager::save($session, (object) [
            'response' => 'A sample response',
            'expectedfraction' => 0,
            'source' => case_manager::SOURCE_IMPORTED,
        ], case_manager::BY_PENDING);
        return [$session, $anchor, $coach, $pending];
    }

    /**
     * Accepting checks the coach's marks only; a pending case still needs one.
     */
    public function test_accept(): void {
        global $DB;
        [$session, $anchor, $coach, $pending] = $this->review_session();
        $this->assertSame(1, case_manager::accept($session, [$anchor, $coach, $pending]));
        $this->assertSame(case_manager::BY_HUMAN, $DB->get_field('tool_promptcoach_case', 'expectationby', ['id' => $coach]));
        $this->assertSame(case_manager::BY_PENDING, $DB->get_field('tool_promptcoach_case', 'expectationby', ['id' => $pending]));
        $this->assertSame(0, case_manager::accept($session, []));
    }

    /**
     * Setting a mark checks it; setting a split locks the case; anchors stay train.
     */
    public function test_set_mark_and_split(): void {
        global $DB;
        [$session, $anchor, $coach, $pending] = $this->review_session();
        $max = (float) $session->defaultmark;

        case_manager::set_mark($session, $pending, $max / 2);
        $case = $DB->get_record('tool_promptcoach_case', ['id' => $pending]);
        $this->assertEqualsWithDelta(0.5, (float) $case->expectedfraction, 1e-6);
        $this->assertSame(case_manager::BY_HUMAN, $case->expectationby);

        case_manager::set_split($session, $coach, case_manager::SPLIT_HOLDOUT);
        $case = $DB->get_record('tool_promptcoach_case', ['id' => $coach]);
        $this->assertSame(case_manager::SPLIT_HOLDOUT, $case->split);
        $this->assertEquals(1, $case->locked);

        try {
            case_manager::set_mark($session, $coach, $max + 1);
            $this->fail('A mark above the maximum was saved.');
        } catch (\moodle_exception $e) {
            $this->assertSame('err_markrange', $e->errorcode);
        }
        $this->expectExceptionMessage(get_string('err_anchorsplit', 'tool_promptcoach'));
        case_manager::set_split($session, $anchor, case_manager::SPLIT_HOLDOUT);
    }

    /**
     * In-place edits save through the callback and return the new value; other users cannot edit.
     */
    public function test_inplace_editable(): void {
        global $CFG;
        require_once($CFG->dirroot . '/admin/tool/promptcoach/lib.php');
        [$session, , $coach] = $this->review_session();

        $editable = tool_promptcoach_inplace_editable(output\case_editable::MARK, $coach, '0');
        $data = $editable->export_for_template(new \renderer_base(new \moodle_page(), ''));
        $this->assertSame('0', $data['value']);
        $this->assertStringContainsString(get_string('by_human', 'tool_promptcoach'), $data['displayvalue']);

        $editable = tool_promptcoach_inplace_editable(output\case_editable::SPLIT, $coach, case_manager::SPLIT_HOLDOUT);
        $data = $editable->export_for_template(new \renderer_base(new \moodle_page(), ''));
        $this->assertSame(case_manager::SPLIT_HOLDOUT, $data['value']);

        $this->setUser($this->getDataGenerator()->create_user());
        $this->expectException(\moodle_exception::class);
        tool_promptcoach_inplace_editable(output\case_editable::MARK, $coach, '1');
    }

    /**
     * The coach is asked only for the chosen kinds of response.
     */
    public function test_generate_categories(): void {
        global $USER;
        $session = $this->create_session();
        $this->fake_coach([json_encode(['cases' => [
            ['category' => 'short', 'response' => 'No', 'marks' => 0, 'feedback' => 'Too short.'],
        ]])]);
        session_manager::queue_generation($session, 1, false, $USER->id, ['short', 'nonsense', 'bogus']);
        $this->expectOutputRegex('/cases stored/');
        $this->runAdhocTasks(task\generate_cases::class);
        $this->assertStringContainsString('these categories: nonsense, short.', $this->prompts[0]);
    }

    /**
     * Questions are found by part of their name, in any case.
     */
    public function test_search_questions(): void {
        global $DB;
        $session = $this->create_session();
        $name = $DB->get_field('question', 'name', ['id' => $session->questionid]);
        $found = question_finder::search(\core_text::strtoupper(\core_text::substr($name, 1, 4)));
        $this->assertArrayHasKey($session->questionid, $found);
        $this->assertSame([], question_finder::search('no question is called this'));
        $this->assertSame([], question_finder::search('  '));
    }
}
