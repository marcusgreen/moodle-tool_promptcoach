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
 * Adds, edits and removes the test cases of a session, assigns splits and confirms the set.
 *
 * @package    tool_promptcoach
 * @copyright  2026 Marcus Green
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class case_manager {
    /** @var string Typed in by a user. */
    const SOURCE_ANCHOR = 'anchor';
    /** @var string Copied from the question's sample responses. */
    const SOURCE_IMPORTED = 'imported';
    /** @var string Written by the coach. */
    const SOURCE_GENERATED = 'generated';

    /** @var string Expected mark and feedback set or checked by a person. */
    const BY_HUMAN = 'human';
    /** @var string Expected mark and feedback proposed by the coach. */
    const BY_COACH = 'coach';
    /** @var string No expectation yet; must be reviewed before the session can be confirmed. */
    const BY_PENDING = 'pending';

    /** @var string Shown to the coach when rewriting the prompt. */
    const SPLIT_TRAIN = 'train';
    /** @var string Hidden from the coach; used to choose the best iteration. */
    const SPLIT_HOLDOUT = 'holdout';

    /** @var int Longest response stored, in characters. */
    const MAX_RESPONSE_LENGTH = 10000;

    /**
     * Cases of a session in display order.
     *
     * @param int $sessionid
     * @return \stdClass[]
     */
    public static function get_cases(int $sessionid): array {
        global $DB;
        return $DB->get_records('tool_promptcoach_case', ['sessionid' => $sessionid], 'sortorder, id');
    }

    /**
     * Add a case, or update one when $data->id is set. Saving through here marks the expectation as human.
     *
     * @param \stdClass $session
     * @param \stdClass $data response, expectedfraction, expectedfeedback, category, split, locked, and optionally id
     *                         and source (new cases only; default anchor)
     * @param string $by expectationby value to store
     * @return int case id
     */
    public static function save(\stdClass $session, \stdClass $data, string $by = self::BY_HUMAN): int {
        global $DB;
        self::require_draft($session);

        $record = (object) [
            'response' => \core_text::substr(trim((string) $data->response), 0, self::MAX_RESPONSE_LENGTH),
            'expectedfraction' => max(0.0, min(1.0, (float) $data->expectedfraction)),
            'expectedfeedback' => trim((string) ($data->expectedfeedback ?? '')),
            'category' => in_array($data->category ?? '', case_generator::CATEGORIES) ? $data->category : null,
            'split' => ($data->split ?? '') === self::SPLIT_HOLDOUT ? self::SPLIT_HOLDOUT : self::SPLIT_TRAIN,
            'locked' => empty($data->locked) ? 0 : 1,
            'expectationby' => $by,
        ];
        if ($record->response === '') {
            throw new moodle_exception('err_emptycase', 'tool_promptcoach');
        }

        if (!empty($data->id)) {
            $existing = $DB->get_record('tool_promptcoach_case', ['id' => $data->id, 'sessionid' => $session->id], '*', MUST_EXIST);
            $record->id = $existing->id;
            if ($existing->source === self::SOURCE_ANCHOR) {
                $record->split = self::SPLIT_TRAIN;
            }
            $DB->update_record('tool_promptcoach_case', $record);
            return $record->id;
        }

        $record->sessionid = $session->id;
        $record->source = $data->source ?? self::SOURCE_ANCHOR;
        if ($record->source === self::SOURCE_ANCHOR) {
            $record->split = self::SPLIT_TRAIN;
            $record->locked = 1;
        }
        $record->sortorder = self::next_sortorder($session->id);
        $record->timecreated = time();
        return $DB->insert_record('tool_promptcoach_case', $record);
    }

    /**
     * Sort order for a case added at the end of a session.
     *
     * @param int $sessionid
     * @return int
     */
    public static function next_sortorder(int $sessionid): int {
        global $DB;
        return 1 + (int) $DB->get_field_sql(
            'SELECT MAX(sortorder) FROM {tool_promptcoach_case} WHERE sessionid = ?',
            [$sessionid]
        );
    }

    /**
     * Delete a case of a draft session.
     *
     * @param \stdClass $session
     * @param int $caseid
     */
    public static function delete(\stdClass $session, int $caseid): void {
        global $DB;
        self::require_draft($session);
        $DB->delete_records('tool_promptcoach_case', ['id' => $caseid, 'sessionid' => $session->id]);
    }

    /**
     * Mark the coach's expected marks and feedback of some cases as checked by a person.
     *
     * Cases that still need a mark are left alone: there is nothing to accept.
     *
     * @param \stdClass $session
     * @param int[] $caseids
     * @return int cases accepted
     */
    public static function accept(\stdClass $session, array $caseids): int {
        global $DB;
        self::require_draft($session);
        if (!$caseids) {
            return 0;
        }
        [$insql, $params] = $DB->get_in_or_equal(array_map('intval', $caseids), SQL_PARAMS_NAMED);
        $where = "sessionid = :sessionid AND expectationby = :coach AND id $insql";
        $params += ['sessionid' => $session->id, 'coach' => self::BY_COACH];
        $count = $DB->count_records_select('tool_promptcoach_case', $where, $params);
        $DB->set_field_select('tool_promptcoach_case', 'expectationby', self::BY_HUMAN, $where, $params);
        return $count;
    }

    /**
     * Set the expected mark of a case, which marks its expectation as checked by a person.
     *
     * @param \stdClass $session
     * @param int $caseid
     * @param float $mark in marks, 0 to the question's default mark
     * @throws moodle_exception if the mark is out of range
     */
    public static function set_mark(\stdClass $session, int $caseid, float $mark): void {
        global $DB;
        self::require_draft($session);
        $max = (float) $session->defaultmark;
        if ($mark < 0 || $mark > $max) {
            throw new moodle_exception('err_markrange', 'tool_promptcoach', '', format_float($max, -1));
        }
        $case = $DB->get_record('tool_promptcoach_case', ['id' => $caseid, 'sessionid' => $session->id], '*', MUST_EXIST);
        $DB->update_record('tool_promptcoach_case', (object) [
            'id' => $case->id,
            'expectedfraction' => $max > 0 ? $mark / $max : 0,
            'expectationby' => self::BY_HUMAN,
        ]);
    }

    /**
     * Put a case in the train or holdout split, and lock it so reassigning the splits keeps it there.
     *
     * Anchors are always train.
     *
     * @param \stdClass $session
     * @param int $caseid
     * @param string $split SPLIT_TRAIN or SPLIT_HOLDOUT
     */
    public static function set_split(\stdClass $session, int $caseid, string $split): void {
        global $DB;
        self::require_draft($session);
        $case = $DB->get_record('tool_promptcoach_case', ['id' => $caseid, 'sessionid' => $session->id], '*', MUST_EXIST);
        if (!in_array($split, [self::SPLIT_TRAIN, self::SPLIT_HOLDOUT], true)) {
            throw new \coding_exception('Unknown split ' . $split);
        }
        if ($case->source === self::SOURCE_ANCHOR) {
            throw new moodle_exception('err_anchorsplit', 'tool_promptcoach');
        }
        $DB->update_record('tool_promptcoach_case', (object) ['id' => $case->id, 'split' => $split, 'locked' => 1]);
    }

    /**
     * Assign train/holdout splits to unlocked, non-anchor cases.
     *
     * Cases are ordered by category so the holdout picks are spread over categories (and so over
     * the mark range): case i goes to holdout when floor((i + 1) * p) > floor(i * p).
     *
     * @param \stdClass $session
     * @param int $holdoutpercent 0..50
     */
    public static function assign_splits(\stdClass $session, int $holdoutpercent): void {
        global $DB;
        self::require_draft($session);
        $p = max(0, min(50, $holdoutpercent)) / 100;
        $eligible = array_values(array_filter(
            self::get_cases($session->id),
            fn($c) => !$c->locked && $c->source !== self::SOURCE_ANCHOR
        ));
        usort($eligible, fn($a, $b) => [(string) $a->category, $a->id] <=> [(string) $b->category, $b->id]);
        foreach ($eligible as $i => $case) {
            $split = floor(($i + 1) * $p) > floor($i * $p) ? self::SPLIT_HOLDOUT : self::SPLIT_TRAIN;
            if ($split !== $case->split) {
                $DB->set_field('tool_promptcoach_case', 'split', $split, ['id' => $case->id]);
            }
        }
    }

    /**
     * Why a draft session cannot be confirmed yet, or null if it can.
     *
     * @param \stdClass $session
     * @return string|null tool_promptcoach error string id
     */
    public static function confirm_problem(\stdClass $session): ?string {
        $cases = self::get_cases($session->id);
        if (!$cases) {
            return 'err_nocases';
        }
        foreach ($cases as $case) {
            if ($case->expectationby === self::BY_PENDING) {
                return 'err_pendingcases';
            }
        }
        if (!array_filter($cases, fn($c) => $c->split === self::SPLIT_TRAIN)) {
            return 'err_notraincases';
        }
        $max = (int) get_config('tool_promptcoach', 'maxcalls');
        if ($max > 0 && session_manager::estimate_calls(count($cases), session_manager::get_settings($session)) > $max) {
            return 'err_toomanycalls';
        }
        return null;
    }

    /**
     * Whether any of the cases is in the nonsense category.
     *
     * @param \stdClass[] $cases
     * @return bool
     */
    public static function has_nonsense(array $cases): bool {
        return (bool) array_filter($cases, fn($c) => $c->category === 'nonsense');
    }

    /**
     * Confirm the cases: draft becomes ready.
     *
     * If the session has a holdout percentage but no holdout case yet, splits are assigned first,
     * so a holdout set is not skipped by accident. Splits already set by hand are kept.
     *
     * @param \stdClass $session
     * @return bool true if cases were moved to the holdout set
     */
    public static function confirm(\stdClass $session): bool {
        global $DB;
        self::require_draft($session);
        if ($problem = self::confirm_problem($session)) {
            throw new moodle_exception($problem, 'tool_promptcoach');
        }
        $holdout = session_manager::get_settings($session)['holdout'];
        $hasholdout = fn() => $DB->record_exists(
            'tool_promptcoach_case',
            ['sessionid' => $session->id, 'split' => self::SPLIT_HOLDOUT]
        );
        $assigned = false;
        if ($holdout > 0 && !$hasholdout()) {
            self::assign_splits($session, $holdout);
            $assigned = $hasholdout();
        }
        session_manager::set_progress($session->id, ['status' => session_manager::STATUS_READY]);
        return $assigned;
    }

    /**
     * Reopen a ready session for editing.
     *
     * @param \stdClass $session
     */
    public static function reopen(\stdClass $session): void {
        if ($session->status === session_manager::STATUS_READY) {
            session_manager::set_progress($session->id, ['status' => session_manager::STATUS_DRAFT]);
        }
    }

    /**
     * Throw unless the session's cases can be changed.
     *
     * @param \stdClass $session
     */
    private static function require_draft(\stdClass $session): void {
        if ($session->status !== session_manager::STATUS_DRAFT) {
            throw new moodle_exception('err_notdraft', 'tool_promptcoach');
        }
    }
}
