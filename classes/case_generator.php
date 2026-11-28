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

use question_bank;
use tool_promptcoach\local\llm_client;

/**
 * Has the coach write test responses, or propose expectations for imported sample responses.
 *
 * Prompts are language strings (generateprompt, importprompt) so they can be adjusted with the
 * language customisation tool.
 *
 * @package    tool_promptcoach
 * @copyright  2026 Marcus Green
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class case_generator {
    /** @var string[] Categories the coach is asked to cover. */
    const CATEGORIES = ['full', 'partial', 'misconception', 'offtopic', 'nonsense', 'short', 'long', 'injection'];

    /** @var int Cases asked for, or imported, per coach call. */
    const BATCH = 10;

    /** @var int Human-set cases shown to the coach as style examples. */
    const MAX_EXAMPLES = 5;

    /** @var int Existing responses listed so the coach does not repeat them. */
    const MAX_EXISTING = 40;

    /**
     * Coach calls needed to generate and import, ignoring JSON retries.
     *
     * @param int $count responses to generate
     * @param int $toimport sample responses to import
     * @return int
     */
    public static function count_calls(int $count, int $toimport): int {
        return (int) (ceil(max(0, $count) / self::BATCH) + ceil(max(0, $toimport) / self::BATCH));
    }

    /**
     * Sample responses of the session's question that are not yet cases of the session.
     *
     * @param \stdClass $session
     * @return \stdClass[]
     */
    public static function samples_to_import(\stdClass $session): array {
        $existing = [];
        foreach (case_manager::get_cases($session->id) as $case) {
            $existing[trim($case->response)] = true;
        }
        return array_values(array_filter(
            question_finder::get_sample_responses($session->questionid),
            fn($s) => !isset($existing[trim($s->response)])
        ));
    }

    /**
     * Run generation and import for a session in the generating state.
     *
     * Stops early if the session is cancelled. Cases stored before an error are kept.
     *
     * @param \stdClass $session
     * @param int $count responses to generate
     * @param bool $import import sample responses too
     * @param string[] $categories categories of the responses to generate; empty for all
     * @return int cases stored
     */
    public static function run(\stdClass $session, int $count, bool $import, array $categories = []): int {
        $coach = session_manager::coach_client($session);
        $context = self::question_context($session);
        $stored = 0;
        $completed = 0;

        $batches = [];
        if ($import) {
            foreach (array_chunk(self::samples_to_import($session), self::BATCH) as $chunk) {
                $batches[] = ['import', $chunk];
            }
        }
        for ($left = max(0, $count); $left > 0; $left -= self::BATCH) {
            $batches[] = ['generate', min(self::BATCH, $left)];
        }

        foreach ($batches as [$kind, $arg]) {
            if (!session_manager::still($session->id, session_manager::STATUS_GENERATING)) {
                break;
            }
            session_manager::set_progress($session->id, ['stage' => get_string('stage_' . $kind, 'tool_promptcoach')]);
            $stored += $kind === 'import'
                ? self::import_batch($coach, $session, $context, $arg)
                : self::generate_batch($coach, $session, $context, $arg, $categories);
            session_manager::set_progress($session->id, ['completed' => ++$completed]);
        }
        return $stored;
    }

    /**
     * Ask the coach for new responses and store them.
     *
     * @param llm_client $coach
     * @param \stdClass $session
     * @param array $context see question_context()
     * @param int $count
     * @param string[] $categories categories to spread the responses over; empty or unknown for all
     * @return int cases stored
     */
    public static function generate_batch(
        llm_client $coach,
        \stdClass $session,
        array $context,
        int $count,
        array $categories = []
    ): int {
        $categories = array_values(array_intersect(self::CATEGORIES, $categories)) ?: self::CATEGORIES;
        $prompt = get_string('generateprompt', 'tool_promptcoach', (object) ($context + [
            'count' => $count,
            'categories' => implode(', ', $categories),
            'examples' => self::examples($session),
            'existing' => self::existing($session),
        ]));
        $reply = $coach->generate_json($prompt);

        $stored = 0;
        foreach (self::reply_cases($reply) as $item) {
            $response = is_string($item['response'] ?? null) ? trim($item['response']) : '';
            if ($response === '' || !is_numeric($item['marks'] ?? null)) {
                continue;
            }
            self::store($session, case_manager::SOURCE_GENERATED, $response, $item);
            $stored++;
        }
        return $stored;
    }

    /**
     * Ask the coach to mark sample responses, then store them. Responses the coach skipped are
     * stored as pending, for a person to fill in.
     *
     * @param llm_client $coach
     * @param \stdClass $session
     * @param array $context see question_context()
     * @param \stdClass[] $samples qtype_aitext_sampleresponses records
     * @return int cases stored
     */
    public static function import_batch(llm_client $coach, \stdClass $session, array $context, array $samples): int {
        $list = [];
        foreach (array_values($samples) as $i => $sample) {
            $list[] = '[' . ($i + 1) . "]\n" . trim($sample->response);
        }
        $prompt = get_string('importprompt', 'tool_promptcoach', (object) ($context + [
            'categories' => implode(', ', self::CATEGORIES),
            'examples' => self::examples($session),
            'responses' => implode("\n\n", $list),
        ]));
        $byindex = [];
        foreach (self::reply_cases($coach->generate_json($prompt)) as $item) {
            if (is_numeric($item['index'] ?? null) && is_numeric($item['marks'] ?? null)) {
                $byindex[(int) $item['index']] = $item;
            }
        }
        foreach (array_values($samples) as $i => $sample) {
            self::store($session, case_manager::SOURCE_IMPORTED, trim($sample->response), $byindex[$i + 1] ?? null);
        }
        return count($samples);
    }

    /**
     * Question details used in the coach prompts.
     *
     * @param \stdClass $session
     * @return array questiontext, aiprompt, markscheme, exemplar, maxmark
     */
    public static function question_context(\stdClass $session): array {
        global $CFG;
        require_once($CFG->libdir . '/questionlib.php');
        $question = question_bank::load_question($session->questionid);
        $none = get_string('none');
        $ornone = fn(?string $text) => trim((string) $text) === '' ? $none : trim(strip_tags((string) $text));
        return [
            'questiontext' => $ornone($question->questiontext),
            'aiprompt' => $ornone($session->origaiprompt),
            'markscheme' => $ornone($session->origmarkscheme),
            'exemplar' => $ornone($question->exemplar ?? ''),
            'maxmark' => format_float($session->defaultmark, -1),
        ];
    }

    /**
     * Human-set cases as marking style examples for the coach.
     *
     * @param \stdClass $session
     * @return string
     */
    private static function examples(\stdClass $session): string {
        $lines = [];
        foreach (case_manager::get_cases($session->id) as $case) {
            if ($case->expectationby !== case_manager::BY_HUMAN || count($lines) >= self::MAX_EXAMPLES) {
                continue;
            }
            $lines[] = get_string('exampleline', 'tool_promptcoach', [
                'response' => $case->response,
                'marks' => format_float($case->expectedfraction * $session->defaultmark, 2, true, true),
                'feedback' => (string) $case->expectedfeedback,
            ]);
        }
        return $lines ? implode("\n\n", $lines) : get_string('none');
    }

    /**
     * Existing responses, shortened, so the coach writes new ones.
     *
     * @param \stdClass $session
     * @return string
     */
    private static function existing(\stdClass $session): string {
        $lines = [];
        foreach (array_slice(case_manager::get_cases($session->id), 0, self::MAX_EXISTING) as $case) {
            $lines[] = '- ' . shorten_text(str_replace("\n", ' ', $case->response), 150, true);
        }
        return $lines ? implode("\n", $lines) : get_string('none');
    }

    /**
     * The list of case objects in a coach reply.
     *
     * @param array $reply decoded JSON
     * @return array[]
     */
    private static function reply_cases(array $reply): array {
        $cases = $reply['cases'] ?? null;
        return is_array($cases) ? array_filter($cases, 'is_array') : [];
    }

    /**
     * Store one case from coach output. With no item the case is stored as pending.
     *
     * @param \stdClass $session
     * @param string $source
     * @param string $response
     * @param array|null $item coach output with marks, feedback, category
     */
    private static function store(\stdClass $session, string $source, string $response, ?array $item): void {
        global $DB;
        $fraction = 0.0;
        if ($item !== null && $session->defaultmark > 0) {
            $fraction = max(0.0, min(1.0, (float) $item['marks'] / $session->defaultmark));
        }
        $category = $item['category'] ?? null;
        $feedback = $item['feedback'] ?? '';
        $DB->insert_record('tool_promptcoach_case', (object) [
            'sessionid' => $session->id,
            'source' => $source,
            'category' => in_array($category, self::CATEGORIES, true) ? $category : null,
            'response' => \core_text::substr($response, 0, case_manager::MAX_RESPONSE_LENGTH),
            'expectedfraction' => $fraction,
            'expectedfeedback' => is_string($feedback) ? trim($feedback) : '',
            'expectationby' => $item === null ? case_manager::BY_PENDING : case_manager::BY_COACH,
            'split' => case_manager::SPLIT_TRAIN,
            'locked' => 0,
            'sortorder' => case_manager::next_sortorder($session->id),
            'timecreated' => time(),
        ]);
    }
}
