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

use tool_promptcoach\local\llm_client;

/**
 * Tests for the pure helpers: scoring, JSON extraction, rewrite validation and settings.
 *
 * @package    tool_promptcoach
 * @copyright  2026 Marcus Green
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(scorer::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(llm_client::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(refiner::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(session_manager::class)]
final class scorer_test extends \basic_testcase {
    /**
     * Perfect mark and feedback score 1; wrong mark and contradicting feedback score 0.
     */
    public function test_case_score_extremes(): void {
        $this->assertEqualsWithDelta(1.0, scorer::case_score(0.5, [['fraction' => 0.5, 'judgescore' => 2]], 0.7, 0.5), 1e-9);
        $this->assertEqualsWithDelta(0.0, scorer::case_score(0.0, [['fraction' => 1.0, 'judgescore' => 0]], 0.7, 0.5), 1e-9);
    }

    /**
     * Mark error and feedback are weighted.
     */
    public function test_case_score_weights(): void {
        // Mark error 0.5 (weight 0.7), feedback partial 1/2 (weight 0.3): 1 - (0.35 + 0.15) = 0.5.
        $this->assertEqualsWithDelta(0.5, scorer::case_score(1.0, [['fraction' => 0.5, 'judgescore' => 1]], 0.7, 0), 1e-9);
    }

    /**
     * Failed attempts score 0 and inconsistent repeats are penalised.
     */
    public function test_case_score_failures_and_spread(): void {
        $attempts = [['fraction' => 1.0, 'judgescore' => 2], ['fraction' => null]];
        $this->assertEqualsWithDelta(0.5, scorer::case_score(1.0, $attempts, 0.7, 0.5), 1e-9);

        // Fractions 0 and 1 around expected 0.5: SD 0.5; each attempt scores 1 - 0.35 = 0.65.
        $attempts = [['fraction' => 0.0, 'judgescore' => 2], ['fraction' => 1.0, 'judgescore' => 2]];
        $this->assertEqualsWithDelta(0.65 - 0.25, scorer::case_score(0.5, $attempts, 0.7, 0.5), 1e-9);

        $this->assertSame(0.0, scorer::case_score(0.5, [], 0.7, 0.5));
    }

    /**
     * Holdout decides, train breaks ties, train alone when there is no holdout.
     */
    public function test_is_better(): void {
        $this->assertTrue(scorer::is_better(0.8, 0.5, 0.7, 0.9));
        $this->assertFalse(scorer::is_better(0.6, 0.99, 0.7, 0.5));
        $this->assertTrue(scorer::is_better(0.7, 0.6, 0.7, 0.5));
        $this->assertTrue(scorer::is_better(null, 0.6, null, 0.5));
        $this->assertTrue(scorer::is_better(0.1, 0.1, null, null));
        $this->assertNull(scorer::set_score([]));
        $this->assertEqualsWithDelta(0.5, scorer::set_score([0.25, 0.75]), 1e-9);
    }

    /**
     * JSON is found inside fences and prose, with braces inside strings.
     */
    public function test_extract_json(): void {
        $this->assertSame(['a' => 1], llm_client::extract_json('{"a": 1}'));
        // phpcs:ignore moodle.Strings.ForbiddenStrings.Found -- Markdown code fences.
        $this->assertSame(['a' => 'x}'], llm_client::extract_json("Here:\n```json\n{\"a\": \"x}\"}\n```\nDone"));
        $this->assertSame(['a' => ['b' => '"{']], llm_client::extract_json('pre {"a": {"b": "\\"{"}} post {"c": 2}'));
        $this->assertNull(llm_client::extract_json('no json here'));
        $this->assertNull(llm_client::extract_json('{"a": '));
    }

    /**
     * Rewrites are checked for emptiness, length, the expert mode placeholder and markscheme permission.
     */
    public function test_refiner_validate(): void {
        $this->assertSame('err_rewriteempty', refiner::validate(['aiprompt' => '  '], 'p', 'm', false, 0));
        $this->assertSame('err_rewritetoolong', refiner::validate(['aiprompt' => 'abcdef'], 'p', 'm', false, 5));
        $this->assertSame(
            'err_rewritelostresponse',
            refiner::validate(['aiprompt' => 'Mark it'], 'Mark {{response}}', 'm', false, 0)
        );

        $rewrite = ['aiprompt' => ' New ', 'markscheme' => 'New scheme', 'rationale' => 'why'];
        $result = refiner::validate($rewrite, 'p', 'm', false, 0);
        $this->assertSame(['aiprompt' => 'New', 'markscheme' => 'm', 'rationale' => 'why'], $result);

        $result = refiner::validate(['aiprompt' => 'New', 'markscheme' => 'New scheme'], 'p', 'm', true, 0);
        $this->assertSame('New scheme', $result['markscheme']);
        $this->assertSame('', $result['rationale']);
    }

    /**
     * Settings are defaulted and clamped; the call estimate covers baseline and every iteration.
     */
    public function test_settings_and_estimate(): void {
        $settings = session_manager::clean_settings(['repeats' => 99, 'target' => 2, 'bogus' => 1]);
        $this->assertSame(session_manager::MAX_REPEATS, $settings['repeats']);
        $this->assertSame(1.0, $settings['target']);
        $this->assertArrayNotHasKey('bogus', $settings);
        $this->assertSame(5, $settings['maxiterations']);

        $settings = session_manager::clean_settings(['repeats' => 2, 'maxiterations' => 3]);
        // 10 cases x 2 repeats x 2 calls = 40 per grading; baseline 40 + 3 x (40 + 1).
        $this->assertSame(163, session_manager::estimate_calls(10, $settings));
    }
}
