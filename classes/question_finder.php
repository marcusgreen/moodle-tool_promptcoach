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
 * Finds AIText questions by course and question bank category.
 *
 * Since Moodle 5.0 questions live in module-level question banks, so a course's categories are
 * those in the contexts of its course modules. Only the latest non-hidden version of each
 * question is considered.
 *
 * @package    tool_promptcoach
 * @copyright  2026 Marcus Green
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class question_finder {
    /**
     * SQL joining categories to the latest visible AIText question versions.
     *
     * @return string
     */
    private static function base_sql(): string {
        return "FROM {question_categories} qc
                JOIN {context} ctx ON ctx.id = qc.contextid AND ctx.contextlevel = :modlevel
                JOIN {course_modules} cm ON cm.id = ctx.instanceid
                JOIN {question_bank_entries} qbe ON qbe.questioncategoryid = qc.id
                JOIN {question_versions} qv ON qv.questionbankentryid = qbe.id
                JOIN {question} q ON q.id = qv.questionid AND q.qtype = :qtype
               WHERE qv.status <> :hidden
                 AND qv.version = (SELECT MAX(v2.version)
                                     FROM {question_versions} v2
                                    WHERE v2.questionbankentryid = qbe.id)";
    }

    /**
     * Shared SQL parameters.
     *
     * @return array
     */
    private static function base_params(): array {
        return [
            'modlevel' => CONTEXT_MODULE,
            'qtype' => 'aitext',
            'hidden' => \core_question\local\bank\question_version_status::QUESTION_STATUS_HIDDEN,
        ];
    }

    /**
     * Courses that contain at least one AIText question.
     *
     * @return array courseid => course full name
     */
    public static function get_courses(): array {
        global $DB;
        $sql = "SELECT c.id, c.fullname
                  FROM {course} c
                 WHERE c.id IN (SELECT cm.course " . self::base_sql() . ")
              ORDER BY c.fullname";
        $courses = [];
        foreach ($DB->get_records_sql($sql, self::base_params()) as $course) {
            $courses[$course->id] = format_string(
                $course->fullname,
                true,
                ['context' => \context_course::instance($course->id)]
            );
        }
        return $courses;
    }

    /**
     * Question categories in a course that contain AIText questions.
     *
     * @param int $courseid
     * @return array categoryid => "Bank name: category name (count)"
     */
    public static function get_categories(int $courseid): array {
        global $DB;
        $sql = "SELECT qc.id, qc.name, qc.contextid, COUNT(DISTINCT q.id) AS questioncount
                " . self::base_sql() . "
                 AND cm.course = :courseid
              GROUP BY qc.id, qc.name, qc.contextid
              ORDER BY qc.contextid, qc.name";
        $params = self::base_params() + ['courseid' => $courseid];
        $categories = [];
        foreach ($DB->get_records_sql($sql, $params) as $cat) {
            $context = \context::instance_by_id($cat->contextid);
            $categories[$cat->id] = get_string('categorylabel', 'tool_promptcoach', [
                'bank' => $context->get_context_name(false, true),
                'name' => format_string($cat->name, true, ['context' => $context]),
                'count' => $cat->questioncount,
            ]);
        }
        return $categories;
    }

    /**
     * AIText questions in one category.
     *
     * @param int $categoryid
     * @return \stdClass[] keyed by question id, with id, name and samplecount
     */
    public static function get_questions(int $categoryid): array {
        global $DB;
        $sql = "SELECT q.id, q.name,
                       (SELECT COUNT(1) FROM {qtype_aitext_sampleresponses} sr
                         WHERE sr.question = q.id AND sr.response IS NOT NULL) AS samplecount
                " . self::base_sql() . "
                 AND qc.id = :categoryid
              ORDER BY q.name";
        return $DB->get_records_sql($sql, self::base_params() + ['categoryid' => $categoryid]);
    }

    /**
     * AIText questions whose name contains some text, in any course.
     *
     * @param string $text
     * @param int $limit most questions returned
     * @return \stdClass[] keyed by question id, with id, name, samplecount, course (id) and categoryname
     */
    public static function search(string $text, int $limit = 50): array {
        global $DB;
        $text = trim($text);
        if ($text === '') {
            return [];
        }
        $sql = "SELECT q.id, q.name, qc.name AS categoryname, cm.course,
                       (SELECT COUNT(1) FROM {qtype_aitext_sampleresponses} sr
                         WHERE sr.question = q.id AND sr.response IS NOT NULL) AS samplecount
                " . self::base_sql() . "
                 AND " . $DB->sql_like('q.name', ':search', false) . "
              ORDER BY q.name, q.id";
        $params = self::base_params() + ['search' => '%' . $DB->sql_like_escape($text) . '%'];
        return $DB->get_records_sql($sql, $params, 0, $limit);
    }

    /**
     * One AIText question, for starting a session from the question bank.
     *
     * @param int $questionid
     * @return \stdClass|null with id, name, contextid and samplecount; null if missing or not AIText
     */
    public static function get_question(int $questionid): ?\stdClass {
        global $DB;
        $sql = "SELECT q.id, q.name, qc.contextid,
                       (SELECT COUNT(1) FROM {qtype_aitext_sampleresponses} sr
                         WHERE sr.question = q.id AND sr.response IS NOT NULL) AS samplecount
                  FROM {question} q
                  JOIN {question_versions} qv ON qv.questionid = q.id
                  JOIN {question_bank_entries} qbe ON qbe.id = qv.questionbankentryid
                  JOIN {question_categories} qc ON qc.id = qbe.questioncategoryid
                 WHERE q.id = :id AND q.qtype = :qtype";
        return $DB->get_record_sql($sql, ['id' => $questionid, 'qtype' => 'aitext']) ?: null;
    }

    /**
     * Non-empty sample responses for a question.
     *
     * @param int $questionid
     * @return \stdClass[] keyed by sample response id
     */
    public static function get_sample_responses(int $questionid): array {
        global $DB;
        $records = $DB->get_records('qtype_aitext_sampleresponses', ['question' => $questionid], 'id');
        return array_filter($records, fn($r) => trim((string) $r->response) !== '');
    }
}
