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

use tool_promptcoach\output\session_page;

/**
 * Tests for the session page helpers.
 *
 * @package    tool_promptcoach
 * @copyright  2026 Marcus Green
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(session_page::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_promptcoach\output\guide::class)]
final class session_page_test extends \basic_testcase {
    /**
     * Lines outside the longest common subsequence are marked as changed, ignoring surrounding spaces.
     */
    public function test_diff_lines(): void {
        [$old, $new] = session_page::diff_lines("A\nB\nC  \nD", "A\nX\nC\nD\nE");
        $this->assertSame([false, true, false, false], array_column($old, 1));
        $this->assertSame([false, true, false, false, true], array_column($new, 1));
        $this->assertSame('C  ', $old[2][0]);

        [$old, $new] = session_page::diff_lines('', "New line");
        $this->assertSame([true], array_column($old, 1));
        $this->assertSame([true], array_column($new, 1));
    }

    /**
     * The step follows the status, and a saved prompt finishes all four steps.
     */
    public function test_current_step(): void {
        $step = fn(string $status, ?int $applied = null) => session_page::current_step(
            (object) ['status' => $status, 'appliedquestionid' => $applied]
        );
        $this->assertSame(1, $step(session_manager::STATUS_DRAFT));
        $this->assertSame(1, $step(session_manager::STATUS_GENERATING));
        $this->assertSame(2, $step(session_manager::STATUS_READY));
        $this->assertSame(2, $step(session_manager::STATUS_QUEUED));
        $this->assertSame(2, $step(session_manager::STATUS_RUNNING));
        $this->assertSame(2, $step(session_manager::STATUS_FAILED));
        $this->assertSame(2, $step(session_manager::STATUS_CANCELLED));
        $this->assertSame(3, $step(session_manager::STATUS_DONE));
        $this->assertSame(5, $step(session_manager::STATUS_DONE, 42));
    }

    /**
     * Headings get GitHub's ids, so every link into the guide, from its contents or from the pages,
     * finds its section.
     */
    public function test_guide_sections(): void {
        global $CFG;
        require_once($CFG->libdir . '/weblib.php');
        $this->assertSame('step-1-create-a-session', \tool_promptcoach\output\guide::slug('Step 1: Create a session'));
        $this->assertSame('generated-cases-written-by-the-coach', \tool_promptcoach\output\guide::slug(
            'Generated cases (written by the coach)'
        ));

        $markdown = file_get_contents(__DIR__ . '/../docs/userdocs.md');
        $html = \tool_promptcoach\output\guide::render($markdown);
        preg_match_all('/<h[1-6] id="([^"]+)"/', $html, $ids);
        preg_match_all('/\]\(#([^)]+)\)/', $markdown, $links);
        $sections = array_merge(
            $links[1],
            array_values(session_page::PROBLEM_SECTIONS),
            ['step-1-create-a-session', 'your-own-examples', 'generated-cases-written-by-the-coach']
        );
        $this->assertSame([], array_values(array_diff($sections, $ids[1])));
        $this->assertStringContainsString('<table class="generaltable table-sm">', $html);
    }

    /**
     * Words outside the longest common subsequence are marked; the parts join up to the texts.
     */
    public function test_diff_words(): void {
        $old = "Give one mark for each point.\nBe kind.";
        $new = "Give two marks for each correct point.\nBe kind.";
        [$a, $b] = session_page::diff_words($old, $new);
        $this->assertSame($old, implode('', array_column($a, 0)));
        $this->assertSame($new, implode('', array_column($b, 0)));
        $changed = fn(array $parts) => array_values(array_map(
            fn($part) => $part[0],
            array_filter($parts, fn($part) => $part[1])
        ));
        $this->assertSame(['one', 'mark'], $changed($a));
        $this->assertSame(['two', 'marks', 'correct'], $changed($b));

        // Texts too long to compare word by word are left to the line diff.
        $long = str_repeat('word ', 600);
        $this->assertNull(session_page::diff_words($long, $long . 'more'));
        $this->assertStringContainsString('<ins', session_page::compare($long, $long . 'more', 'New'));
    }

    /**
     * The best score uses unseen cases when there are any, with the change from the original.
     */
    public function test_best_score(): void {
        $round = fn(int $id, ?string $train, ?string $holdout) => (object) [
            'id' => $id, 'trainscore' => $train, 'holdoutscore' => $holdout,
        ];
        $this->assertSame('-', session_page::best_score(null, null));
        $this->assertSame('-', session_page::best_score($round(1, null, null), null));
        $html = session_page::best_score($round(2, '0.9', '0.8'), $round(1, '0.5', '0.6'));
        $this->assertStringStartsWith('80% ', $html);
        $this->assertStringContainsString('(+20)', $html);
        $this->assertSame('70%', session_page::best_score($round(1, '0.7', null), $round(1, '0.7', null)));
    }

    /**
     * Scores are whole percentages and changes are percentage points.
     */
    public function test_percent_and_change(): void {
        $this->assertSame('-', session_page::percent(null));
        $this->assertSame('86%', session_page::percent('0.857'));
        $this->assertSame('100%', session_page::percent(1.0));
        $this->assertStringContainsString('(-5)', session_page::change('0.80', '0.85'));
        $this->assertStringContainsString('(0)', session_page::change(0.5, 0.5));
    }

    /**
     * Work waiting longer than the limit without starting shows the cron warning.
     */
    public function test_waiting_notice(): void {
        $session = fn(string $status, int $age, int $completed = 0) => (object) [
            'status' => $status,
            'completed' => $completed,
            'timemodified' => time() - $age,
        ];
        $this->assertSame('', session_page::waiting_notice($session(session_manager::STATUS_QUEUED, 60)));
        $this->assertSame('', session_page::waiting_notice($session(session_manager::STATUS_RUNNING, 3600)));
        $this->assertSame('', session_page::waiting_notice($session(session_manager::STATUS_QUEUED, 3600, 3)));
        $this->assertStringContainsString(
            get_string('waitingforcron', 'tool_promptcoach', 10),
            session_page::waiting_notice($session(session_manager::STATUS_GENERATING, 601))
        );
    }

    /**
     * The target score is entered as a percentage and stored from 0 to 1.
     */
    public function test_target_from_form(): void {
        global $CFG;
        require_once($CFG->libdir . '/formslib.php');
        $this->assertEqualsWithDelta(0.9, form\setup_form::target_from_form((object) ['target' => 90])->target, 1e-9);
        $this->assertNull(form\setup_form::target_from_form(null));
        $this->assertSame([], form\setup_form::validate_target(['target' => 100]));
        $this->assertArrayHasKey('target', form\setup_form::validate_target(['target' => 101]));
        $this->assertArrayHasKey('target', form\setup_form::validate_target(['target' => 0]));
    }
}
