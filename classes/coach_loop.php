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

use moodle_exception;

/**
 * Runs the baseline and the coaching iterations for a session, with the stopping rules.
 *
 * Iteration 0 is the original prompt. Each later iteration is the coach's rewrite of the best
 * iteration so far, evaluated on all cases. The loop stops when the best iteration's train and holdout
 * scores both reach the target, after patience iterations without a new best, or at the maximum number
 * of iterations.
 * The best iteration is chosen by holdout score (train score as tiebreak), not the last one.
 *
 * Everything is stored as it happens, so an interrupted or cancelled session can be resumed.
 *
 * @package    tool_promptcoach
 * @copyright  2026 Marcus Green
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class coach_loop {
    /** @var string[] Statuses from which a session can be started or resumed. */
    const STARTABLE = [session_manager::STATUS_READY, session_manager::STATUS_FAILED, session_manager::STATUS_CANCELLED];

    /**
     * Queue the ad-hoc task for a session.
     *
     * @param \stdClass $session
     * @param int $userid user the task runs as
     */
    public static function queue(\stdClass $session, int $userid): void {
        global $DB;
        if (!in_array($session->status, self::STARTABLE)) {
            throw new moodle_exception('err_notstartable', 'tool_promptcoach');
        }
        if ($problem = case_manager::confirm_problem($session)) {
            throw new moodle_exception($problem, 'tool_promptcoach', '', ['max' => get_config('tool_promptcoach', 'maxcalls')]);
        }
        $cases = $DB->count_records('tool_promptcoach_case', ['sessionid' => $session->id]);
        $fields = [
            'status' => session_manager::STATUS_QUEUED,
            'lasterror' => null,
            'total' => session_manager::estimate_calls($cases, session_manager::get_settings($session)),
        ];
        if (!$DB->record_exists('tool_promptcoach_iteration', ['sessionid' => $session->id])) {
            $fields['completed'] = 0;
        }
        session_manager::set_progress($session->id, $fields);
        $task = new task\run_coaching();
        $task->set_custom_data(['sessionid' => $session->id]);
        $task->set_userid($userid);
        \core\task\manager::queue_adhoc_task($task);
    }

    /**
     * Run or resume the loop.
     *
     * @param int $sessionid
     */
    public static function execute(int $sessionid): void {
        global $DB;
        $session = $DB->get_record('tool_promptcoach_session', ['id' => $sessionid]);
        if (!$session || !in_array($session->status, [session_manager::STATUS_QUEUED, session_manager::STATUS_RUNNING])) {
            return;
        }
        session_manager::set_progress($sessionid, ['status' => session_manager::STATUS_RUNNING]);
        $session->status = session_manager::STATUS_RUNNING;
        $settings = session_manager::get_settings($session);

        $target = session_manager::target($session);
        $judge = session_manager::judge_client($session);
        $coach = session_manager::coach_client($session);
        $oncall = function (string $stage) use ($sessionid) {
            global $DB;
            $DB->execute(
                'UPDATE {tool_promptcoach_session} SET completed = completed + 1, stage = ?, timemodified = ? WHERE id = ?',
                [\core_text::substr($stage, 0, 40), time(), $sessionid]
            );
        };

        $iterations = $DB->get_records('tool_promptcoach_iteration', ['sessionid' => $sessionid], 'iteration');
        if (!$iterations) {
            $id = $DB->insert_record('tool_promptcoach_iteration', (object) [
                'sessionid' => $sessionid,
                'iteration' => 0,
                'aiprompt' => $session->origaiprompt,
                'markscheme' => $session->origmarkscheme,
                'timecreated' => time(),
            ]);
            $iterations = [$id => $DB->get_record('tool_promptcoach_iteration', ['id' => $id])];
        }

        while (true) {
            $latest = end($iterations);
            if ($latest->trainscore === null && $latest->error === null) {
                if (!evaluator::evaluate($session, $latest, $target, $judge, $oncall)) {
                    return;
                }
                $iterations[$latest->id] = $latest = $DB->get_record('tool_promptcoach_iteration', ['id' => $latest->id]);
            }

            $best = self::best($iterations);
            if ($best) {
                $DB->set_field('tool_promptcoach_session', 'bestiterationid', $best->id, ['id' => $sessionid]);
            }
            if ($reason = self::stop_reason($iterations, $best, $settings)) {
                session_manager::set_progress($sessionid, [
                    'status' => session_manager::STATUS_DONE,
                    'stage' => get_string('stop_' . $reason, 'tool_promptcoach'),
                ]);
                return;
            }
            if (!session_manager::still($sessionid, session_manager::STATUS_RUNNING)) {
                return;
            }

            $next = (int) $latest->iteration + 1;
            $record = (object) ['sessionid' => $sessionid, 'iteration' => $next, 'timecreated' => time()];
            try {
                $rewrite = refiner::refine($coach, $session, $best, array_values(array_filter(
                    $iterations,
                    fn($i) => $i->trainscore !== null
                )));
                $record->aiprompt = $rewrite['aiprompt'];
                $record->markscheme = $rewrite['markscheme'];
                $record->rationale = $rewrite['rationale'];
                $record->coachprompttokens = $rewrite['prompttokens'];
                $record->coachcompletiontokens = $rewrite['completiontokens'];
            } catch (moodle_exception $e) {
                if ($e instanceof local\provider_exception && $e->fatal) {
                    throw $e;
                }
                // A failed rewrite uses up the iteration; the next one starts again from the best prompt.
                $record->aiprompt = $best->aiprompt;
                $record->markscheme = $best->markscheme;
                $record->error = $e->getMessage();
            }
            $oncall(get_string('stage_rewriting', 'tool_promptcoach', $next));
            $id = $DB->insert_record('tool_promptcoach_iteration', $record);
            $iterations[$id] = $DB->get_record('tool_promptcoach_iteration', ['id' => $id]);
        }
    }

    /**
     * The best evaluated iteration.
     *
     * @param \stdClass[] $iterations
     * @return \stdClass|null
     */
    public static function best(array $iterations): ?\stdClass {
        $best = null;
        foreach ($iterations as $iteration) {
            if ($iteration->trainscore === null) {
                continue;
            }
            $holdout = $iteration->holdoutscore === null ? null : (float) $iteration->holdoutscore;
            if (
                !$best || scorer::is_better(
                    $holdout,
                    (float) $iteration->trainscore,
                    $best->holdoutscore === null ? null : (float) $best->holdoutscore,
                    (float) $best->trainscore
                )
            ) {
                $best = $iteration;
            }
        }
        return $best;
    }

    /**
     * Why the loop should stop now, or null to continue.
     *
     * @param \stdClass[] $iterations all iterations, in order
     * @param \stdClass|null $best
     * @param array $settings
     * @return string|null target, patience, maxiterations or failed
     */
    public static function stop_reason(array $iterations, ?\stdClass $best, array $settings): ?string {
        if (!$best) {
            return 'failed';
        }
        // Both splits must reach the target, so a perfect score on a few holdout cases does not end coaching early.
        $scores = array_filter([$best->trainscore, $best->holdoutscore], fn($score) => $score !== null);
        if ($scores && min(array_map('floatval', $scores)) >= $settings['target']) {
            return 'target';
        }
        $latest = end($iterations);
        if ((int) $latest->iteration >= $settings['maxiterations']) {
            return 'maxiterations';
        }
        if ((int) $latest->iteration - (int) $best->iteration >= $settings['patience']) {
            return 'patience';
        }
        return null;
    }
}
