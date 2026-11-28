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
use question_bank;

/**
 * Creates, configures and removes coaching sessions.
 *
 * @package    tool_promptcoach
 * @copyright  2026 Marcus Green
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class session_manager {
    /** @var string Cases being added and reviewed. */
    const STATUS_DRAFT = 'draft';
    /** @var string Coach generating cases. */
    const STATUS_GENERATING = 'generating';
    /** @var string Cases confirmed, loop can start. */
    const STATUS_READY = 'ready';
    /** @var string Waiting for the ad-hoc task. */
    const STATUS_QUEUED = 'queued';
    /** @var string Coaching loop running. */
    const STATUS_RUNNING = 'running';
    /** @var string Loop finished. */
    const STATUS_DONE = 'done';
    /** @var string Stopped by an unexpected error. */
    const STATUS_FAILED = 'failed';
    /** @var string Cancelled by a user. */
    const STATUS_CANCELLED = 'cancelled';

    /** @var int Maximum repeats per case. */
    const MAX_REPEATS = 3;

    /** @var int Maximum coaching iterations. */
    const MAX_ITERATIONS = 10;

    /**
     * Default session settings.
     *
     * @return array
     */
    public static function default_settings(): array {
        return [
            'maxiterations' => 5,
            'target' => 0.9,
            'patience' => 2,
            'repeats' => 1,
            'holdout' => 25,
            'casecount' => 10,
            'editmarkscheme' => false,
        ];
    }

    /**
     * Decoded settings of a session, with defaults filled in and values clamped.
     *
     * @param \stdClass $session
     * @return array
     */
    public static function get_settings(\stdClass $session): array {
        $settings = json_decode((string) $session->settings, true);
        return self::clean_settings(is_array($settings) ? $settings : []);
    }

    /**
     * Fill in defaults and clamp values to their allowed ranges.
     *
     * @param array $settings
     * @return array
     */
    public static function clean_settings(array $settings): array {
        $s = array_intersect_key($settings, self::default_settings()) + self::default_settings();
        return [
            'maxiterations' => max(1, min(self::MAX_ITERATIONS, (int) $s['maxiterations'])),
            'target' => max(0.0, min(1.0, (float) $s['target'])),
            'patience' => max(1, (int) $s['patience']),
            'repeats' => max(1, min(self::MAX_REPEATS, (int) $s['repeats'])),
            'holdout' => max(0, min(50, (int) $s['holdout'])),
            'casecount' => max(0, min(30, (int) $s['casecount'])),
            'editmarkscheme' => (bool) $s['editmarkscheme'],
        ];
    }

    /**
     * The coach, target and judge models set by the admin, if they can be used.
     *
     * @return array|null [coachid, targetid, judgeid or null], or null if not set or not usable
     */
    public static function default_models(): ?array {
        $coachid = (int) get_config('tool_promptcoach', 'defaultcoachid');
        $targetid = (int) get_config('tool_promptcoach', 'defaulttargetid');
        $judgeid = (int) get_config('tool_promptcoach', 'defaultjudgeid') ?: null;
        $providers = provider_finder::get_providers();
        if (
            !isset($providers[$coachid], $providers[$targetid])
            || $coachid === $targetid
            || ($judgeid && !isset($providers[$judgeid]))
        ) {
            return null;
        }
        return [$coachid, $targetid, $judgeid];
    }

    /**
     * Throw unless the current user may use these models: any models with
     * tool/promptcoach:choosemodels, otherwise only the defaults.
     *
     * @param int $coachid
     * @param int $targetid
     * @param int|null $judgeid
     * @throws moodle_exception
     */
    private static function require_models_allowed(int $coachid, int $targetid, ?int $judgeid): void {
        if (local\access::can_choose_models()) {
            return;
        }
        if ([$coachid, $targetid, $judgeid ?: null] !== self::default_models()) {
            throw new moodle_exception('err_defaultmodels', 'tool_promptcoach');
        }
    }

    /**
     * Snapshot a question and its providers into a new draft session.
     *
     * @param string $name
     * @param int $questionid AIText question id
     * @param int $coachid coach provider instance id
     * @param int $targetid target model provider instance id
     * @param int|null $judgeid optional judge provider instance id; null = the coach judges
     * @param array $settings see default_settings()
     * @return int session id
     */
    public static function create(
        string $name,
        int $questionid,
        int $coachid,
        int $targetid,
        ?int $judgeid,
        array $settings
    ): int {
        global $DB, $USER, $CFG;
        require_once($CFG->libdir . '/questionlib.php');

        $question = question_bank::load_question($questionid);
        if (!($question instanceof \qtype_aitext_question)) {
            throw new moodle_exception('err_notaitext', 'tool_promptcoach', '', $questionid);
        }
        $models = backend::uses_ai_manager()
            ? self::ai_manager_models((int) $question->contextid)
            : self::core_models($coachid, $targetid, $judgeid);

        $now = time();
        return $DB->insert_record('tool_promptcoach_session', (object) ($models + [
            'name' => \core_text::substr($name, 0, 255),
            'questionid' => $question->id,
            'questionname' => \core_text::substr($question->name, 0, 255),
            'contextid' => $question->contextid,
            'origaiprompt' => $question->aiprompt,
            'origmarkscheme' => $question->markscheme,
            'defaultmark' => $question->defaultmark,
            'settings' => json_encode(self::clean_settings($settings)),
            'status' => self::STATUS_DRAFT,
            'usermodified' => $USER->id,
            'timecreated' => $now,
            'timemodified' => $now,
        ]));
    }

    /**
     * Session fields for core AI provider instances.
     *
     * @param int $coachid
     * @param int $targetid
     * @param int|null $judgeid
     * @return array
     * @throws moodle_exception if a provider is unusable or not allowed for the user
     */
    private static function core_models(int $coachid, int $targetid, ?int $judgeid): array {
        $coach = provider_finder::get_provider($coachid);
        $target = provider_finder::get_provider($targetid);
        if (!$coach || !$target || ($judgeid && !provider_finder::get_provider($judgeid))) {
            throw new moodle_exception('err_providerunavailable', 'tool_promptcoach');
        }
        self::require_models_allowed($coachid, $targetid, $judgeid);
        return [
            'backend' => backend::CORE_AI,
            'coachproviderid' => $coach->id,
            'coachname' => \core_text::substr($coach->name, 0, 255),
            'coachmodel' => provider_finder::get_model($coach),
            'targetproviderid' => $target->id,
            'targetname' => \core_text::substr($target->name, 0, 255),
            'targetmodel' => provider_finder::get_model($target),
            'judgeproviderid' => $judgeid ?: null,
        ];
    }

    /**
     * Session fields for the local_ai_manager purposes set by the admin.
     *
     * The names and models are the AI tools the AI manager uses for the user now, for display;
     * every request is still routed by purpose.
     *
     * @param int $contextid the question's context
     * @return array
     * @throws moodle_exception if the AI manager cannot be used for these purposes
     */
    private static function ai_manager_models(int $contextid): array {
        if ($problem = backend::ai_manager_problem($contextid)) {
            throw new moodle_exception('err_aimanager', 'tool_promptcoach', '', $problem);
        }
        [$coach, $target, $judge] = backend::purposes();
        $label = function (string $purpose): array {
            $tool = backend::purpose_tool($purpose);
            $name = local\ai_manager_call::purpose_name($purpose) . ($tool ? ': ' . $tool['name'] : '');
            return [\core_text::substr($name, 0, 255), $tool['model'] ?? null];
        };
        [$coachname, $coachmodel] = $label($coach);
        [$targetname, $targetmodel] = $label($target);
        return [
            'backend' => backend::AI_MANAGER,
            'coachproviderid' => 0,
            'coachpurpose' => $coach,
            'coachname' => $coachname,
            'coachmodel' => $coachmodel,
            'targetproviderid' => 0,
            'targetpurpose' => $target,
            'targetname' => $targetname,
            'targetmodel' => $targetmodel,
            'judgeproviderid' => null,
            'judgepurpose' => $judge,
        ];
    }

    /**
     * Whether the models of a session can be changed now: not while a background task uses them.
     *
     * @param \stdClass $session
     * @return bool
     */
    public static function models_changeable(\stdClass $session): bool {
        return !in_array($session->status, [self::STATUS_GENERATING, self::STATUS_QUEUED, self::STATUS_RUNNING]);
    }

    /**
     * Whether changing to these models would discard the session's iterations.
     *
     * Scores depend on the target model and the judge, so iterations scored with other ones cannot be
     * compared with new ones. A coach-only change keeps them: the coach only writes the next rewrite.
     *
     * @param \stdClass $session
     * @param int $coachid new coach provider instance id
     * @param int $targetid new target model provider instance id
     * @param int|null $judgeid new judge provider instance id; null = the coach judges
     * @return bool
     */
    public static function models_change_resets(\stdClass $session, int $coachid, int $targetid, ?int $judgeid): bool {
        global $DB;
        $oldjudge = (int) ($session->judgeproviderid ?: $session->coachproviderid);
        $newjudge = $judgeid ?: $coachid;
        return ($targetid !== (int) $session->targetproviderid || $newjudge !== $oldjudge)
            && $DB->record_exists('tool_promptcoach_iteration', ['sessionid' => $session->id]);
    }

    /**
     * Change the coach, target and judge of a session.
     *
     * If the target model or the judge changes, the iterations and their results are deleted and a
     * session with confirmed cases goes back to ready, so it is coached again from the original prompt.
     * Cases are kept.
     *
     * @param \stdClass $session
     * @param int $coachid coach provider instance id
     * @param int $targetid target model provider instance id
     * @param int|null $judgeid optional judge provider instance id; null = the coach judges
     * @return bool true if the iterations were discarded
     */
    public static function change_models(\stdClass $session, int $coachid, int $targetid, ?int $judgeid): bool {
        global $DB, $USER;
        if (!self::models_changeable($session)) {
            throw new moodle_exception('err_modelsbusy', 'tool_promptcoach');
        }
        if (backend::session_uses_ai_manager($session)) {
            throw new moodle_exception('err_aimanagermodels', 'tool_promptcoach');
        }
        if ($coachid === $targetid) {
            throw new moodle_exception('err_samemodel', 'tool_promptcoach');
        }
        self::require_models_allowed($coachid, $targetid, $judgeid);
        $coach = provider_finder::get_provider($coachid);
        $target = provider_finder::get_provider($targetid);
        if (!$coach || !$target || ($judgeid && !provider_finder::get_provider($judgeid))) {
            throw new moodle_exception('err_providerunavailable', 'tool_promptcoach');
        }

        $reset = self::models_change_resets($session, $coachid, $targetid, $judgeid);
        $record = (object) [
            'id' => $session->id,
            'coachproviderid' => $coach->id,
            'coachname' => \core_text::substr($coach->name, 0, 255),
            'coachmodel' => provider_finder::get_model($coach),
            'targetproviderid' => $target->id,
            'targetname' => \core_text::substr($target->name, 0, 255),
            'targetmodel' => provider_finder::get_model($target),
            'judgeproviderid' => $judgeid ?: null,
            'usermodified' => $USER->id,
            'timemodified' => time(),
        ];
        if ($reset) {
            $record->bestiterationid = null;
            $record->stage = null;
            $record->lasterror = null;
            $record->completed = 0;
            if ($session->status !== self::STATUS_DRAFT) {
                $record->status = self::STATUS_READY;
            }
        }

        $transaction = $DB->start_delegated_transaction();
        if ($reset) {
            self::delete_iterations($session->id);
        }
        $DB->update_record('tool_promptcoach_session', $record);
        $transaction->allow_commit();
        return $reset;
    }

    /**
     * Change the name and coaching settings of a session.
     *
     * Changing the repeats deletes the iterations, because scores from a different number of
     * repeats cannot be compared. A finished session whose new settings would let the loop go on
     * (a higher target, more iterations or more patience) goes back to ready so it can be resumed.
     *
     * @param \stdClass $session
     * @param string $name
     * @param array $changes settings to change; others keep their current values
     * @return string lang string identifier of the outcome
     * @throws moodle_exception if the session is busy
     */
    public static function change_settings(\stdClass $session, string $name, array $changes): string {
        global $DB, $USER;
        if (!self::models_changeable($session)) {
            throw new moodle_exception('err_settingsbusy', 'tool_promptcoach');
        }
        $old = self::get_settings($session);
        $settings = self::clean_settings(array_intersect_key($changes, $old) + $old);
        $iterations = $DB->get_records('tool_promptcoach_iteration', ['sessionid' => $session->id], 'iteration');
        $record = (object) [
            'id' => $session->id,
            'name' => \core_text::substr($name, 0, 255),
            'settings' => json_encode($settings),
            'usermodified' => $USER->id,
            'timemodified' => time(),
        ];

        $outcome = 'settingssaved';
        $reset = $iterations && $settings['repeats'] !== $old['repeats'];
        if ($reset) {
            $record->bestiterationid = null;
            $record->stage = null;
            $record->lasterror = null;
            $record->completed = 0;
            if ($session->status !== self::STATUS_DRAFT) {
                $record->status = self::STATUS_READY;
            }
            $outcome = 'settingssaved_reset';
        } else if (
            $session->status === self::STATUS_DONE && $iterations
            && coach_loop::stop_reason($iterations, coach_loop::best($iterations), $settings) === null
        ) {
            $record->status = self::STATUS_READY;
            $record->stage = null;
            $outcome = 'settingssaved_resume';
        }

        $transaction = $DB->start_delegated_transaction();
        if ($reset) {
            self::delete_iterations($session->id);
        }
        $DB->update_record('tool_promptcoach_session', $record);
        $transaction->allow_commit();
        return $outcome;
    }

    /**
     * Estimated LLM calls for the whole loop: baseline plus every iteration.
     *
     * Each case attempt costs one target model call and one judge call; each iteration after the
     * baseline adds one coach call for the rewrite.
     *
     * @param int $cases number of cases
     * @param array $settings cleaned settings
     * @return int
     */
    public static function estimate_calls(int $cases, array $settings): int {
        $pergrading = $cases * $settings['repeats'] * 2;
        return $pergrading + $settings['maxiterations'] * ($pergrading + 1);
    }

    /**
     * Cancel a session's background work. Case generation goes back to draft; the loop is cancelled.
     *
     * Tasks check the status between LLM calls and stop.
     *
     * @param int $sessionid
     */
    public static function cancel(int $sessionid): void {
        global $DB;
        $DB->set_field(
            'tool_promptcoach_session',
            'status',
            self::STATUS_DRAFT,
            ['id' => $sessionid, 'status' => self::STATUS_GENERATING]
        );
        $DB->set_field_select(
            'tool_promptcoach_session',
            'status',
            self::STATUS_CANCELLED,
            'id = :id AND status IN (:queued, :running)',
            ['id' => $sessionid, 'queued' => self::STATUS_QUEUED, 'running' => self::STATUS_RUNNING]
        );
    }

    /**
     * Delete a finished session's iterations and results so it can be coached again from the original prompt.
     *
     * The cases, settings and models are kept and the session goes back to ready.
     *
     * @param int $sessionid
     * @throws moodle_exception if the session is not done
     */
    public static function reset(int $sessionid): void {
        global $DB;
        $transaction = $DB->start_delegated_transaction();
        $status = $DB->get_field('tool_promptcoach_session', 'status', ['id' => $sessionid], MUST_EXIST);
        if ($status !== self::STATUS_DONE) {
            throw new moodle_exception('err_notrerunnable', 'tool_promptcoach');
        }
        self::delete_iterations($sessionid);
        $DB->update_record('tool_promptcoach_session', (object) [
            'id' => $sessionid,
            'status' => self::STATUS_READY,
            'bestiterationid' => null,
            'stage' => null,
            'lasterror' => null,
            'completed' => 0,
            'timemodified' => time(),
        ]);
        $transaction->allow_commit();
    }

    /**
     * Whether a session is still in the given status, re-read from the database.
     *
     * Background tasks call this between LLM calls so a cancel takes effect.
     *
     * @param int $sessionid
     * @param string $status
     * @return bool
     */
    public static function still(int $sessionid, string $status): bool {
        global $DB;
        return $DB->get_field('tool_promptcoach_session', 'status', ['id' => $sessionid]) === $status;
    }

    /**
     * Set status, stage and progress counters of a session.
     *
     * @param int $sessionid
     * @param array $fields any of status, stage, total, completed, lasterror
     */
    public static function set_progress(int $sessionid, array $fields): void {
        global $DB;
        $fields = array_intersect_key($fields, array_flip(['status', 'stage', 'total', 'completed', 'lasterror']));
        $DB->update_record('tool_promptcoach_session', (object) (['id' => $sessionid, 'timemodified' => time()] + $fields));
    }

    /**
     * Queue coach case generation for a draft session.
     *
     * @param \stdClass $session
     * @param int $count responses to generate, 0 for none
     * @param bool $import also import the question's sample responses not imported yet
     * @param int $userid user the task runs as
     * @param string[] $categories kinds of response to generate; empty for all
     */
    public static function queue_generation(
        \stdClass $session,
        int $count,
        bool $import,
        int $userid,
        array $categories = []
    ): void {
        if ($session->status !== self::STATUS_DRAFT) {
            throw new moodle_exception('err_notdraft', 'tool_promptcoach');
        }
        $toimport = $import ? count(case_generator::samples_to_import($session)) : 0;
        self::set_progress($session->id, [
            'status' => self::STATUS_GENERATING,
            'stage' => '',
            'total' => case_generator::count_calls($count, $toimport),
            'completed' => 0,
            'lasterror' => null,
        ]);
        $task = new task\generate_cases();
        $task->set_custom_data([
            'sessionid' => $session->id,
            'count' => $count,
            'import' => $import,
            'categories' => array_values($categories),
        ]);
        $task->set_userid($userid);
        \core\task\manager::queue_adhoc_task($task);
    }

    /**
     * LLM client for the session's coach.
     *
     * @param \stdClass $session
     * @return local\llm_client
     */
    public static function coach_client(\stdClass $session): local\llm_client {
        if (backend::session_uses_ai_manager($session)) {
            return local\llm_client::create((string) $session->coachpurpose, (int) $session->contextid);
        }
        return self::client((int) $session->coachproviderid, (int) $session->contextid);
    }

    /**
     * LLM client for the session's feedback judge: the judge provider if set, else the coach.
     *
     * @param \stdClass $session
     * @return local\llm_client
     */
    public static function judge_client(\stdClass $session): local\llm_client {
        if (backend::session_uses_ai_manager($session)) {
            $purpose = $session->judgepurpose ?: $session->coachpurpose;
            return local\llm_client::create((string) $purpose, (int) $session->contextid);
        }
        return self::client((int) ($session->judgeproviderid ?: $session->coachproviderid), (int) $session->contextid);
    }

    /**
     * Where the session's target model grading goes.
     *
     * @param \stdClass $session
     * @return \core_ai\provider|string provider instance, or local_ai_manager purpose
     * @throws moodle_exception if the provider instance is no longer usable
     */
    public static function target(\stdClass $session): \core_ai\provider|string {
        if (backend::session_uses_ai_manager($session)) {
            return (string) $session->targetpurpose;
        }
        $target = provider_finder::get_provider((int) $session->targetproviderid);
        if (!$target) {
            throw new moodle_exception('err_providerunavailable', 'tool_promptcoach');
        }
        return $target;
    }

    /**
     * LLM client for a provider instance.
     *
     * @param int $providerid
     * @param int $contextid
     * @return local\llm_client
     */
    private static function client(int $providerid, int $contextid): local\llm_client {
        $provider = provider_finder::get_provider($providerid);
        if (!$provider) {
            throw new moodle_exception('err_providerunavailable', 'tool_promptcoach');
        }
        return local\llm_client::create($provider, $contextid);
    }

    /**
     * Delete a session and everything belonging to it.
     *
     * @param int $sessionid
     */
    public static function delete(int $sessionid): void {
        global $DB;
        $transaction = $DB->start_delegated_transaction();
        self::delete_iterations($sessionid);
        $DB->delete_records('tool_promptcoach_case', ['sessionid' => $sessionid]);
        $DB->delete_records('tool_promptcoach_session', ['id' => $sessionid]);
        $transaction->allow_commit();
    }

    /**
     * Delete the iterations of a session and their results.
     *
     * @param int $sessionid
     */
    private static function delete_iterations(int $sessionid): void {
        global $DB;
        $iterationids = $DB->get_fieldset('tool_promptcoach_iteration', 'id', ['sessionid' => $sessionid]);
        if ($iterationids) {
            [$insql, $params] = $DB->get_in_or_equal($iterationids);
            $DB->delete_records_select('tool_promptcoach_result', "iterationid $insql", $params);
        }
        $DB->delete_records('tool_promptcoach_iteration', ['sessionid' => $sessionid]);
    }
}
