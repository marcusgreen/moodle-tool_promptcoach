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
 * Tests for saving a coached prompt as a new question version.
 *
 * @package    tool_promptcoach
 * @copyright  2026 Marcus Green
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(applier::class)]
final class applier_test extends \advanced_testcase {
    use fixtures;

    /**
     * A session on a tagged question with one scored, rewritten iteration.
     *
     * @return array [session, iteration]
     */
    private function scored_iteration(): array {
        global $DB;
        $session = $this->create_session();
        \core_tag_tag::set_item_tags(
            'core_question',
            'question',
            $session->questionid,
            \context::instance_by_id($session->contextid),
            ['grammar']
        );
        $id = $DB->insert_record('tool_promptcoach_iteration', [
            'sessionid' => $session->id,
            'iteration' => 1,
            'aiprompt' => 'Coached prompt',
            'markscheme' => 'Coached scheme',
            'trainscore' => 0.9,
            'timecreated' => time(),
        ]);
        return [$session, $DB->get_record('tool_promptcoach_iteration', ['id' => $id])];
    }

    /**
     * Applying is refused while the setting is off.
     */
    public function test_disabled(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        [$session, $iteration] = $this->scored_iteration();

        $this->assertSame('err_applydisabled', applier::apply_problem($session, $iteration));
        $this->expectException(\moodle_exception::class);
        applier::apply($session, $iteration);
    }

    /**
     * Applying creates a new version with the new prompt and keeps everything else.
     */
    public function test_apply(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        set_config('allowapply', 1, 'tool_promptcoach');
        [$session, $iteration] = $this->scored_iteration();
        $oldoptions = $DB->get_record('qtype_aitext', ['questionid' => $session->questionid]);
        $old = $DB->get_record('question', ['id' => $session->questionid]);

        $this->assertNull(applier::apply_problem($session, $iteration));
        $newid = applier::apply($session, $iteration);

        $this->assertNotEquals($session->questionid, $newid);
        $this->assertSame($newid, applier::latest_version_id((int) $session->questionid));
        $new = $DB->get_record('question', ['id' => $newid]);
        $this->assertSame($old->name, $new->name);
        $this->assertSame($old->questiontext, $new->questiontext);
        $this->assertEquals($old->defaultmark, $new->defaultmark);

        $options = $DB->get_record('qtype_aitext', ['questionid' => $newid]);
        $this->assertSame('Coached prompt', $options->aiprompt);
        $this->assertSame('Coached scheme', $options->markscheme);
        $this->assertSame($oldoptions->responseformat, $options->responseformat);
        $this->assertSame($oldoptions->graderinfo, $options->graderinfo);
        $this->assertEquals($oldoptions->minwordlimit, $options->minwordlimit);
        $this->assertEquals($oldoptions->maxwordlimit, $options->maxwordlimit);

        // The old version is unchanged.
        $oldprompt = $DB->get_field('qtype_aitext', 'aiprompt', ['questionid' => $session->questionid]);
        $this->assertSame($oldoptions->aiprompt, $oldprompt);
        $this->assertSame(['grammar'], array_values(\core_tag_tag::get_item_tags_array('core_question', 'question', $newid)));

        $session = $DB->get_record('tool_promptcoach_session', ['id' => $session->id]);
        $this->assertEquals($newid, $session->appliedquestionid);
        $this->assertSame('err_applyalready', applier::apply_problem($session, $iteration));
    }

    /**
     * Unscored, unchanged and outdated iterations cannot be applied.
     */
    public function test_problems(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        set_config('allowapply', 1, 'tool_promptcoach');
        [$session, $iteration] = $this->scored_iteration();

        $unscored = clone $iteration;
        $unscored->trainscore = null;
        $this->assertSame('err_applynotscored', applier::apply_problem($session, $unscored));

        $original = clone $iteration;
        $original->aiprompt = $session->origaiprompt;
        $original->markscheme = $session->origmarkscheme;
        $this->assertSame('err_applyunchanged', applier::apply_problem($session, $original));

        // Someone else saves a new version of the question.
        $qgen = $this->getDataGenerator()->get_plugin_generator('core_question');
        $qgen->update_question(\question_bank::load_question_data($session->questionid), null, ['name' => 'Edited']);
        $this->assertSame('err_applyquestionchanged', applier::apply_problem($session, $iteration));
    }
}
