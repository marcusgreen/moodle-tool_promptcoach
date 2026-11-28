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
}
