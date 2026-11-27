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
 * Saves an iteration's prompt as a new version of the session's question.
 *
 * Writing to the question bank is off unless the allowapply setting is on. The new version is
 * saved through the question type, like the question editing form does, so files, the version
 * status and everything except the AI prompt and mark scheme are carried over unchanged.
 *
 * @package    tool_promptcoach
 * @copyright  2026 Marcus Green
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class applier {
    /** @var array File options used by the question type when saving editor fields. */
    const FILE_OPTIONS = ['subdirs' => true, 'maxfiles' => -1, 'maxbytes' => 0];

    /**
     * Whether saving prompts to the question bank is enabled on this site.
     *
     * @return bool
     */
    public static function enabled(): bool {
        return (bool) get_config('tool_promptcoach', 'allowapply');
    }

    /**
     * Why an iteration cannot be applied, or null if it can.
     *
     * Does not check capabilities; see require_can_apply().
     *
     * @param \stdClass $session
     * @param \stdClass $iteration
     * @return string|null lang string identifier
     */
    public static function apply_problem(\stdClass $session, \stdClass $iteration): ?string {
        global $DB;
        if (!self::enabled()) {
            return 'err_applydisabled';
        }
        if ($iteration->trainscore === null || $iteration->error !== null) {
            return 'err_applynotscored';
        }
        if (
            (string) $iteration->aiprompt === (string) $session->origaiprompt
            && (string) $iteration->markscheme === (string) $session->origmarkscheme
        ) {
            return 'err_applyunchanged';
        }
        if (!$DB->record_exists('question', ['id' => $session->questionid])) {
            return 'err_applyquestiongone';
        }
        $latest = self::latest_version_id((int) $session->questionid);
        if ($latest !== (int) $session->questionid) {
            return $latest === (int) $session->appliedquestionid ? 'err_applyalready' : 'err_applyquestionchanged';
        }
        return null;
    }

    /**
     * Throw unless the current user may edit the session's question.
     *
     * @param \stdClass $session
     */
    public static function require_can_apply(\stdClass $session): void {
        global $CFG;
        require_once($CFG->libdir . '/questionlib.php');
        question_require_capability_on($session->questionid, 'edit');
    }

    /**
     * Create a new question version with the iteration's aiprompt and markscheme.
     *
     * @param \stdClass $session
     * @param \stdClass $iteration
     * @return int id of the new question version
     * @throws moodle_exception if applying is disabled, not allowed or the question has changed
     */
    public static function apply(\stdClass $session, \stdClass $iteration): int {
        global $CFG, $DB;
        require_once($CFG->libdir . '/questionlib.php');

        if ($problem = self::apply_problem($session, $iteration)) {
            throw new moodle_exception($problem, 'tool_promptcoach');
        }
        self::require_can_apply($session);

        $old = question_bank::load_question_data($session->questionid);
        if ($old->qtype !== 'aitext') {
            throw new moodle_exception('err_notaitext', 'tool_promptcoach', '', $session->questionid);
        }
        $form = self::form_data($old);
        $form->aiprompt = (string) $iteration->aiprompt;
        $form->markscheme = (string) $iteration->markscheme;

        $transaction = $DB->start_delegated_transaction();
        $question = (object) ['id' => $old->id, 'qtype' => $old->qtype, 'status' => $old->status];
        $new = question_bank::get_qtype('aitext')->save_question($question, $form);
        self::copy_tags((int) $old->id, (int) $new->id);
        self::copy_customfields((int) $old->id, (int) $new->id);
        $DB->update_record('tool_promptcoach_session', (object) [
            'id' => $session->id,
            'appliedquestionid' => $new->id,
            'timemodified' => time(),
        ]);
        $transaction->allow_commit();

        \question_bank::notify_question_edited($new->id);
        return (int) $new->id;
    }

    /**
     * Id of the newest version of the question's bank entry.
     *
     * @param int $questionid
     * @return int
     */
    public static function latest_version_id(int $questionid): int {
        global $DB;
        $sql = "SELECT qv2.questionid
                  FROM {question_versions} qv
                  JOIN {question_versions} qv2 ON qv2.questionbankentryid = qv.questionbankentryid
                 WHERE qv.questionid = ?
              ORDER BY qv2.version DESC";
        return (int) $DB->get_field_sql($sql, [$questionid], IGNORE_MULTIPLE);
    }

    /**
     * Data in the shape the AIText editing form submits, from a saved question.
     *
     * Editor fields with files get a draft area copied from the old version, so save_question()
     * copies the files to the new version.
     *
     * @param \stdClass $old question data from question_bank::load_question_data()
     * @return \stdClass
     */
    private static function form_data(\stdClass $old): \stdClass {
        $options = $old->options;
        $editor = function (string $component, string $area, ?string $text, $format) use ($old): array {
            $draftid = 0;
            $text = file_prepare_draft_area($draftid, $old->contextid, $component, $area, $old->id, self::FILE_OPTIONS, $text);
            return ['text' => (string) $text, 'format' => $format, 'itemid' => $draftid];
        };

        $form = (object) [
            'category' => $old->category . ',' . $old->contextid,
            'name' => $old->name,
            'parent' => 0,
            'penalty' => $old->penalty,
            'defaultmark' => $old->defaultmark,
            'idnumber' => $old->idnumber ?? '',
            'status' => $old->status,
            'questiontext' => $editor('question', 'questiontext', $old->questiontext, $old->questiontextformat),
            'generalfeedback' => $editor('question', 'generalfeedback', $old->generalfeedback, $old->generalfeedbackformat),
            'graderinfo' => $editor('qtype_aitext', 'graderinfo', $options->graderinfo, $options->graderinfoformat),
            'responsetemplate' => [
                'text' => (string) $options->responsetemplate,
                'format' => $options->responsetemplateformat,
            ],
            'responseformat' => $options->responseformat,
            'responsefieldlines' => $options->responsefieldlines,
            'maxbytes' => $options->maxbytes ?? 0,
            'model' => (string) $options->model,
            'spellcheck' => $options->spellcheck,
            'exemplar' => (string) ($options->exemplar ?? ''),
            'sampleresponses' => array_values(array_map(fn($r) => $r->response, $options->sampleresponses ?? [])),
        ];
        if ($options->minwordlimit !== null) {
            $form->minwordenabled = 1;
            $form->minwordlimit = $options->minwordlimit;
        }
        if ($options->maxwordlimit !== null) {
            $form->maxwordenabled = 1;
            $form->maxwordlimit = $options->maxwordlimit;
        }
        return $form;
    }

    /**
     * Give the new version the tags of the old one, in the same contexts.
     *
     * @param int $oldid
     * @param int $newid
     */
    private static function copy_tags(int $oldid, int $newid): void {
        $bycontext = [];
        foreach (\core_tag_tag::get_item_tags('core_question', 'question', $oldid) as $tag) {
            $bycontext[$tag->taginstancecontextid][] = $tag->rawname;
        }
        foreach ($bycontext as $contextid => $names) {
            \core_tag_tag::set_item_tags('core_question', 'question', $newid, \context::instance_by_id($contextid), $names);
        }
    }

    /**
     * Give the new version the question custom field values of the old one.
     *
     * @param int $oldid
     * @param int $newid
     */
    private static function copy_customfields(int $oldid, int $newid): void {
        global $DB;
        $sql = "SELECT d.*
                  FROM {customfield_data} d
                  JOIN {customfield_field} f ON f.id = d.fieldid
                  JOIN {customfield_category} c ON c.id = f.categoryid
                 WHERE c.component = 'qbank_customfields' AND c.area = 'question' AND d.instanceid = ?";
        $now = time();
        foreach ($DB->get_records_sql($sql, [$oldid]) as $data) {
            unset($data->id);
            $data->instanceid = $newid;
            $data->timecreated = $now;
            $data->timemodified = $now;
            $DB->insert_record('customfield_data', $data);
        }
    }
}
