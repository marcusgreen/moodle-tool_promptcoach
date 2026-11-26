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

/**
 * Scores how closely the target model's grading matches the expected mark and feedback.
 *
 * casescore = 1 - (wmark * markerror + (1 - wmark) * (1 - judge / 2)) - wsd * SD(fractions),
 * clamped to 0..1. A failed grading attempt counts as a score of 0 for that attempt.
 *
 * @package    tool_promptcoach
 * @copyright  2026 Marcus Green
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class scorer {
    /** @var int Highest judge score: same judgement and key points. */
    const JUDGE_MAX = 2;

    /**
     * Score one case over its repeated attempts.
     *
     * @param float $expected expected fraction 0..1
     * @param array $attempts list of ['fraction' => ?float, 'judgescore' => ?int]; null fraction = failed attempt
     * @param float $wmark weight of the mark error, 0..1; the rest goes to feedback
     * @param float $wsd penalty per unit of standard deviation of the fractions
     * @return float 0..1
     */
    public static function case_score(float $expected, array $attempts, float $wmark, float $wsd): float {
        if (!$attempts) {
            return 0.0;
        }
        $wmark = max(0.0, min(1.0, $wmark));
        $scores = [];
        $fractions = [];
        foreach ($attempts as $attempt) {
            $fraction = $attempt['fraction'] ?? null;
            if ($fraction === null) {
                $scores[] = 0.0;
                continue;
            }
            $fractions[] = (float) $fraction;
            $markerror = abs((float) $fraction - $expected);
            $judge = $attempt['judgescore'] ?? null;
            $fbscore = $judge === null ? 0.0 : max(0, min(self::JUDGE_MAX, (int) $judge)) / self::JUDGE_MAX;
            $scores[] = 1 - ($wmark * $markerror + (1 - $wmark) * (1 - $fbscore));
        }
        $score = array_sum($scores) / count($scores) - $wsd * self::sd($fractions);
        return max(0.0, min(1.0, $score));
    }

    /**
     * Mean of case scores, or null if there are none.
     *
     * @param float[] $casescores
     * @return float|null
     */
    public static function set_score(array $casescores): ?float {
        return $casescores ? array_sum($casescores) / count($casescores) : null;
    }

    /**
     * Whether a candidate iteration beats the current best: higher holdout score, train score as tiebreak.
     *
     * With no holdout cases the train score decides.
     *
     * @param float|null $holdout candidate holdout score
     * @param float|null $train candidate train score
     * @param float|null $bestholdout best holdout score so far
     * @param float|null $besttrain best train score so far
     * @return bool
     */
    public static function is_better(?float $holdout, ?float $train, ?float $bestholdout, ?float $besttrain): bool {
        $key = fn(?float $h, ?float $t) => [$h ?? $t ?? -1.0, $t ?? -1.0];
        return $key($holdout, $train) > $key($bestholdout, $besttrain);
    }

    /**
     * Population standard deviation.
     *
     * @param float[] $values
     * @return float 0 for fewer than two values
     */
    public static function sd(array $values): float {
        $n = count($values);
        if ($n < 2) {
            return 0.0;
        }
        $mean = array_sum($values) / $n;
        return sqrt(array_sum(array_map(fn($v) => ($v - $mean) ** 2, $values)) / $n);
    }
}
