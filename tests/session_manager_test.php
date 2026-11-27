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

use core_privacy\local\request\approved_contextlist;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/classes/fixtures.php');

/**
 * Tests for creating and deleting sessions, and the privacy provider.
 *
 * @package    tool_promptcoach
 * @copyright  2026 Marcus Green
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(session_manager::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(privacy\provider::class)]
final class session_manager_test extends \advanced_testcase {
    use fixtures;

    /**
     * A session snapshots the question and both models, and delete removes it.
     */
    public function test_create_and_delete(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        [$question, $coachid, $targetid] = $this->setup_fixtures();

        $id = session_manager::create('Test', $question->id, $coachid, $targetid, null, ['repeats' => 2]);
        $session = $DB->get_record('tool_promptcoach_session', ['id' => $id], '*', MUST_EXIST);
        $this->assertSame(session_manager::STATUS_DRAFT, $session->status);
        $this->assertSame('frontier', $session->coachmodel);
        $this->assertSame('small', $session->targetmodel);
        $this->assertSame(2, session_manager::get_settings($session)['repeats']);

        $DB->insert_record('tool_promptcoach_case', ['sessionid' => $id, 'response' => 'asdf', 'timecreated' => time()]);
        session_manager::delete($id);
        $this->assertFalse($DB->record_exists('tool_promptcoach_session', ['id' => $id]));
        $this->assertFalse($DB->record_exists('tool_promptcoach_case', ['sessionid' => $id]));
    }

    /**
     * An unknown provider is rejected.
     */
    public function test_create_bad_provider(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        [$question, $coachid] = $this->setup_fixtures();
        $this->expectException(\moodle_exception::class);
        session_manager::create('Test', $question->id, $coachid, -1, null, []);
    }

    /**
     * Privacy: the creator's contexts are found, and deleting anonymises the session.
     */
    public function test_privacy(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        [$question, $coachid, $targetid] = $this->setup_fixtures();
        // Users who cannot choose models must use the defaults.
        set_config('defaultcoachid', $coachid, 'tool_promptcoach');
        set_config('defaulttargetid', $targetid, 'tool_promptcoach');
        $user = $this->getDataGenerator()->create_user();
        $this->setUser($user);
        $id = session_manager::create('Mine', $question->id, $coachid, $targetid, null, []);

        $contextlist = privacy\provider::get_contexts_for_userid($user->id);
        $this->assertSame([\context_system::instance()->id], array_map('intval', $contextlist->get_contextids()));

        privacy\provider::delete_data_for_user(new approved_contextlist($user, 'tool_promptcoach', $contextlist->get_contextids()));
        $this->assertEquals(0, $DB->get_field('tool_promptcoach_session', 'usermodified', ['id' => $id]));
    }

    /**
     * Create one more provider instance.
     *
     * @param string $model
     * @return int provider instance id
     */
    private function create_provider(string $model): int {
        return \core\di::get(\core_ai\manager::class)->create_provider_instance(
            classname: '\aiprovider_openai\provider',
            name: $model,
            enabled: true,
            config: ['apikey' => 'x', 'endpoint' => 'https://example.invalid/v1/chat/completions'],
            actionconfig: [
                \core_ai\aiactions\generate_text::class => [
                    'enabled' => true,
                    'settings' => ['model' => $model, 'endpoint' => 'https://example.invalid/v1/chat/completions'],
                ],
            ],
        )->id;
    }

    /**
     * Add an evaluated iteration with one result to a session and mark it done.
     *
     * @param \stdClass $session
     * @return int iteration id
     */
    private function add_iteration(\stdClass $session): int {
        global $DB;
        $caseid = $DB->insert_record('tool_promptcoach_case', [
            'sessionid' => $session->id,
            'response' => 'asdf',
            'timecreated' => time(),
        ]);
        $iterationid = $DB->insert_record('tool_promptcoach_iteration', [
            'sessionid' => $session->id,
            'iteration' => 0,
            'trainscore' => 0.5,
            'timecreated' => time(),
        ]);
        $DB->insert_record('tool_promptcoach_result', [
            'iterationid' => $iterationid,
            'caseid' => $caseid,
            'fraction' => 1,
            'timecreated' => time(),
        ]);
        $DB->update_record('tool_promptcoach_session', (object) [
            'id' => $session->id,
            'status' => session_manager::STATUS_DONE,
            'bestiterationid' => $iterationid,
        ]);
        return $iterationid;
    }

    /**
     * Changing only the coach keeps the iterations and status, and updates the snapshot.
     */
    public function test_change_coach_keeps_iterations(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $session = $this->create_session();
        $judgeid = $this->create_provider('judge');
        $session->judgeproviderid = $judgeid;
        $DB->set_field('tool_promptcoach_session', 'judgeproviderid', $judgeid, ['id' => $session->id]);
        $iterationid = $this->add_iteration($session);
        $session = $DB->get_record('tool_promptcoach_session', ['id' => $session->id]);
        $newcoach = $this->create_provider('bigger');

        $reset = session_manager::change_models($session, $newcoach, (int) $session->targetproviderid, $judgeid);
        $this->assertFalse($reset);
        $after = $DB->get_record('tool_promptcoach_session', ['id' => $session->id]);
        $this->assertEquals($newcoach, $after->coachproviderid);
        $this->assertSame('bigger', $after->coachmodel);
        $this->assertSame(session_manager::STATUS_DONE, $after->status);
        $this->assertEquals($iterationid, $after->bestiterationid);
        $this->assertTrue($DB->record_exists('tool_promptcoach_iteration', ['id' => $iterationid]));
    }

    /**
     * Changing the target model deletes iterations and results, keeps cases and sends the session back to ready.
     */
    public function test_change_target_resets(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $session = $this->create_session();
        $iterationid = $this->add_iteration($session);
        $session = $DB->get_record('tool_promptcoach_session', ['id' => $session->id]);
        $newtarget = $this->create_provider('tiny');

        $this->assertTrue(session_manager::models_change_resets($session, (int) $session->coachproviderid, $newtarget, null));
        $reset = session_manager::change_models($session, (int) $session->coachproviderid, $newtarget, null);
        $this->assertTrue($reset);
        $after = $DB->get_record('tool_promptcoach_session', ['id' => $session->id]);
        $this->assertSame('tiny', $after->targetmodel);
        $this->assertSame(session_manager::STATUS_READY, $after->status);
        $this->assertNull($after->bestiterationid);
        $this->assertFalse($DB->record_exists('tool_promptcoach_iteration', ['sessionid' => $session->id]));
        $this->assertFalse($DB->record_exists('tool_promptcoach_result', ['iterationid' => $iterationid]));
        $this->assertTrue($DB->record_exists('tool_promptcoach_case', ['sessionid' => $session->id]));
    }

    /**
     * Changing the coach while it is also the judge changes the judge, so it resets too.
     */
    public function test_change_coach_as_judge_resets(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $session = $this->create_session();
        $this->add_iteration($session);
        $session = $DB->get_record('tool_promptcoach_session', ['id' => $session->id]);
        $oldcoach = (int) $session->coachproviderid;
        $newcoach = $this->create_provider('bigger');

        $this->assertTrue(session_manager::models_change_resets($session, $newcoach, (int) $session->targetproviderid, null));
        // Keeping the old coach as an explicit judge keeps the scores comparable.
        $this->assertFalse(
            session_manager::models_change_resets($session, $newcoach, (int) $session->targetproviderid, $oldcoach)
        );
    }

    /**
     * A draft session without iterations stays draft; busy sessions and same models are refused.
     */
    public function test_change_models_rules(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $session = $this->create_session();
        $newtarget = $this->create_provider('tiny');

        $this->assertFalse(session_manager::change_models($session, (int) $session->coachproviderid, $newtarget, null));
        $status = $DB->get_field('tool_promptcoach_session', 'status', ['id' => $session->id]);
        $this->assertSame(session_manager::STATUS_DRAFT, $status);

        try {
            session_manager::change_models($session, $newtarget, $newtarget, null);
            $this->fail('Same coach and target model accepted');
        } catch (\moodle_exception $e) {
            $this->assertSame('err_samemodel', $e->errorcode);
        }

        $session->status = session_manager::STATUS_RUNNING;
        $this->assertFalse(session_manager::models_changeable($session));
        $this->expectException(\moodle_exception::class);
        session_manager::change_models($session, (int) $session->coachproviderid, (int) $session->targetproviderid, null);
    }

    /**
     * Reset deletes iterations and results, keeps cases and models, and sends a done session back to ready.
     */
    public function test_reset(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $session = $this->create_session();
        $iterationid = $this->add_iteration($session);
        $DB->set_field('tool_promptcoach_session', 'stage', 'Target score reached', ['id' => $session->id]);

        session_manager::reset($session->id);
        $after = $DB->get_record('tool_promptcoach_session', ['id' => $session->id]);
        $this->assertSame(session_manager::STATUS_READY, $after->status);
        $this->assertNull($after->bestiterationid);
        $this->assertNull($after->stage);
        $this->assertEquals($session->targetproviderid, $after->targetproviderid);
        $this->assertFalse($DB->record_exists('tool_promptcoach_iteration', ['sessionid' => $session->id]));
        $this->assertFalse($DB->record_exists('tool_promptcoach_result', ['iterationid' => $iterationid]));
        $this->assertTrue($DB->record_exists('tool_promptcoach_case', ['sessionid' => $session->id]));
    }

    /**
     * Only a done session can be reset.
     */
    public function test_reset_not_done(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $session = $this->create_session();
        $iterationid = $this->add_iteration($session);
        $DB->set_field('tool_promptcoach_session', 'status', session_manager::STATUS_RUNNING, ['id' => $session->id]);

        try {
            session_manager::reset($session->id);
            $this->fail('Expected moodle_exception');
        } catch (\moodle_exception $e) {
            $this->assertSame('err_notrerunnable', $e->errorcode);
        }
        $this->assertTrue($DB->record_exists('tool_promptcoach_iteration', ['id' => $iterationid]));
    }

    /**
     * Raising the target on a finished session keeps the iterations and makes it resumable.
     */
    public function test_change_settings_resume(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $session = $this->create_session(['target' => 0.4]);
        $iterationid = $this->add_iteration($session);
        $session = $DB->get_record('tool_promptcoach_session', ['id' => $session->id]);

        $outcome = session_manager::change_settings($session, 'Renamed', ['target' => 0.9, 'holdout' => 50]);
        $this->assertSame('settingssaved_resume', $outcome);
        $after = $DB->get_record('tool_promptcoach_session', ['id' => $session->id]);
        $this->assertSame('Renamed', $after->name);
        $this->assertSame(session_manager::STATUS_READY, $after->status);
        $this->assertEquals($iterationid, $after->bestiterationid);
        $settings = session_manager::get_settings($after);
        $this->assertEquals(0.9, $settings['target']);
        $this->assertSame(50, $settings['holdout']);
        $this->assertTrue($DB->record_exists('tool_promptcoach_iteration', ['id' => $iterationid]));
    }

    /**
     * A change that would still stop the loop leaves a finished session done.
     */
    public function test_change_settings_stays_done(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $session = $this->create_session(['target' => 0.4]);
        $this->add_iteration($session);
        $session = $DB->get_record('tool_promptcoach_session', ['id' => $session->id]);

        $this->assertSame('settingssaved', session_manager::change_settings($session, $session->name, ['target' => 0.45]));
        $status = $DB->get_field('tool_promptcoach_session', 'status', ['id' => $session->id]);
        $this->assertSame(session_manager::STATUS_DONE, $status);
    }

    /**
     * Changing the repeats deletes the iterations and keeps the cases.
     */
    public function test_change_settings_repeats_resets(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $session = $this->create_session();
        $iterationid = $this->add_iteration($session);
        $session = $DB->get_record('tool_promptcoach_session', ['id' => $session->id]);

        $this->assertSame('settingssaved_reset', session_manager::change_settings($session, $session->name, ['repeats' => 3]));
        $after = $DB->get_record('tool_promptcoach_session', ['id' => $session->id]);
        $this->assertSame(session_manager::STATUS_READY, $after->status);
        $this->assertNull($after->bestiterationid);
        $this->assertSame(3, session_manager::get_settings($after)['repeats']);
        $this->assertFalse($DB->record_exists('tool_promptcoach_iteration', ['id' => $iterationid]));
        $this->assertTrue($DB->record_exists('tool_promptcoach_case', ['sessionid' => $session->id]));
    }

    /**
     * Settings cannot be changed while coaching is running.
     */
    public function test_change_settings_busy(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $session = $this->create_session();
        $DB->set_field('tool_promptcoach_session', 'status', session_manager::STATUS_RUNNING, ['id' => $session->id]);
        $session = $DB->get_record('tool_promptcoach_session', ['id' => $session->id]);

        $this->expectException(\moodle_exception::class);
        session_manager::change_settings($session, $session->name, ['target' => 0.5]);
    }
}
