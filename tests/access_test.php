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

use tool_promptcoach\local\access;
use tool_promptcoach\local\role;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/classes/fixtures.php');

/**
 * Tests for teacher access: the role, default models, session ownership and the entry points.
 *
 * @package    tool_promptcoach
 * @copyright  2026 Marcus Green
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(access::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(role::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(entry_point::class)]
final class access_test extends \advanced_testcase {
    use fixtures;

    /**
     * Create the fixtures, set the default models and enrol a teacher with the Prompt coach role.
     *
     * @param bool $setdefaults whether to set the default models
     * @return array [question, coachid, targetid, teacher, course]
     */
    private function setup_teacher(bool $setdefaults = true): array {
        global $DB;
        [$question, $coachid, $targetid] = $this->setup_fixtures();
        $question = question_finder::get_question($question->id);
        if ($setdefaults) {
            set_config('defaultcoachid', $coachid, 'tool_promptcoach');
            set_config('defaulttargetid', $targetid, 'tool_promptcoach');
        }
        $context = \context::instance_by_id($question->contextid);
        $course = get_course($context->get_course_context()->instanceid);
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $roleid = $DB->get_field('role', 'id', ['shortname' => role::SHORTNAME], MUST_EXIST);
        role_assign($roleid, $teacher->id, \context_course::instance($course->id));
        return [$question, $coachid, $targetid, $teacher, $course];
    }

    /**
     * The role is created on install, can be assigned in courses and only has the use capability.
     */
    public function test_role_created(): void {
        global $DB;
        $this->resetAfterTest();
        $role = $DB->get_record('role', ['shortname' => role::SHORTNAME], '*', MUST_EXIST);
        $this->assertEqualsCanonicalizing(
            [CONTEXT_SYSTEM, CONTEXT_COURSECAT, CONTEXT_COURSE],
            array_map('intval', get_role_contextlevels($role->id))
        );
        $caps = $DB->get_records_menu('role_capabilities', ['roleid' => $role->id], '', 'capability, permission');
        $this->assertSame(['tool/promptcoach:use' => (string) CAP_ALLOW], array_map('strval', $caps));
        $this->assertSame((int) $role->id, role::create());
    }

    /**
     * A teacher with the role can coach AIText questions they can edit, once default models are set.
     */
    public function test_can_coach(): void {
        $this->resetAfterTest();
        [$question, , , $teacher, $course] = $this->setup_teacher();
        $row = (object) ['id' => $question->id, 'qtype' => 'aitext', 'contextid' => $question->contextid];

        $this->setUser($teacher);
        $this->assertTrue(entry_point::can_coach($row));
        $this->assertInstanceOf(\action_menu_link::class, entry_point::question_bank_action($row));
        $this->assertStringContainsString('setup.php?questionid=' . $question->id, entry_point::edit_form_link($row));
        $this->assertFalse(entry_point::can_coach((object) ['id' => $question->id, 'qtype' => 'essay']));
        $this->assertFalse(access::can_choose_models());

        // A teacher without the role sees nothing.
        $other = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $this->setUser($other);
        $this->assertFalse(entry_point::can_coach($row));
        $this->assertNull(entry_point::question_bank_action($row));
        $this->assertSame('', entry_point::edit_form_link($row));
    }

    /**
     * Without default models the entry points are hidden from users who cannot choose models.
     */
    public function test_can_coach_needs_defaults(): void {
        $this->resetAfterTest();
        [$question, , , $teacher] = $this->setup_teacher(false);
        $this->setUser($teacher);
        $this->assertFalse(entry_point::can_coach((object) ['id' => $question->id, 'qtype' => 'aitext']));
    }

    /**
     * A teacher can only create sessions with the default models.
     */
    public function test_create_default_models_only(): void {
        $this->resetAfterTest();
        [$question, $coachid, $targetid, $teacher] = $this->setup_teacher();
        $this->setUser($teacher);

        $id = session_manager::create('Mine', $question->id, $coachid, $targetid, null, []);
        $this->assertNotEmpty($id);

        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage(get_string('err_defaultmodels', 'tool_promptcoach'));
        session_manager::create('Swapped', $question->id, $targetid, $coachid, null, []);
    }

    /**
     * A teacher cannot change the models of their session.
     */
    public function test_change_models_needs_capability(): void {
        global $DB;
        $this->resetAfterTest();
        [$question, $coachid, $targetid, $teacher] = $this->setup_teacher();
        $this->setUser($teacher);
        $id = session_manager::create('Mine', $question->id, $coachid, $targetid, null, []);
        $session = $DB->get_record('tool_promptcoach_session', ['id' => $id], '*', MUST_EXIST);

        $this->expectException(\moodle_exception::class);
        session_manager::change_models($session, $targetid, $coachid, null);
    }

    /**
     * Sessions belong to their creator; managers see all of them.
     */
    public function test_session_ownership(): void {
        global $DB;
        $this->resetAfterTest();
        [$question, $coachid, $targetid, $teacher, $course] = $this->setup_teacher();
        $this->setUser($teacher);
        $id = session_manager::create('Mine', $question->id, $coachid, $targetid, null, []);
        $session = $DB->get_record('tool_promptcoach_session', ['id' => $id], '*', MUST_EXIST);
        $this->assertTrue(access::can_access_session($session));

        // Another teacher with the role cannot open it.
        $other = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        role_assign(
            $DB->get_field('role', 'id', ['shortname' => role::SHORTNAME]),
            $other->id,
            \context_course::instance($course->id)
        );
        $this->setUser($other);
        $this->assertFalse(access::can_access_session($session));
        try {
            external\get_progress::execute($id);
            $this->fail('Expected an exception');
        } catch (\moodle_exception $e) {
            $this->assertSame('err_nosessionaccess', $e->errorcode);
        }

        // Once the teacher loses the role, they cannot open their own session either.
        $this->setUser($teacher);
        role_unassign(
            $DB->get_field('role', 'id', ['shortname' => role::SHORTNAME]),
            $teacher->id,
            \context_course::instance($course->id)->id
        );
        $this->assertFalse(access::can_access_session($session));

        $this->setAdminUser();
        $this->assertTrue(access::can_access_session($session));
        $this->assertSame('draft', external\get_progress::execute($id)['status']);
    }

    /**
     * A teacher with the role gets the page in the question's course; without it they are refused.
     */
    public function test_setup_page(): void {
        global $PAGE;
        $this->resetAfterTest();
        [$question, , , $teacher, $course] = $this->setup_teacher();
        $context = \context::instance_by_id($question->contextid);
        $url = entry_point::url($question->id);
        $other = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');

        // Enrolment emails set up the theme, so start with a fresh page.
        $PAGE = new \moodle_page();
        $this->setUser($teacher);
        access::setup_page($url, $context);
        $this->assertSame($context->id, $PAGE->context->id);
        $this->assertSame((int) $course->id, (int) $PAGE->course->id);

        $PAGE = new \moodle_page();
        $this->setUser($other);
        $this->expectException(\required_capability_exception::class);
        access::setup_page($url, $context);
    }

    /**
     * The setup form shows the default models, not selects, to a teacher.
     */
    public function test_setup_form_default_models(): void {
        $this->resetAfterTest();
        [$question, , , $teacher] = $this->setup_teacher();
        $this->setUser($teacher);
        $form = new form\setup_form(entry_point::url($question->id), [
            'courseid' => 0,
            'categoryid' => 0,
            'questions' => [$question->id => $question],
            'fixedquestion' => true,
            'choosemodels' => false,
            'defaultmodels' => session_manager::default_models(),
        ]);
        $html = $form->render();
        $this->assertStringNotContainsString('name="coachid"', $html);
        $this->assertStringContainsString('frontier', $html);
        $this->assertStringContainsString('name="target"', $html);
        $this->assertStringContainsString('name="questionid" type="hidden" value="' . $question->id . '"', $html);
    }
}
