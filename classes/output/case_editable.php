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

namespace tool_promptcoach\output;

use core\output\inplace_editable;
use html_writer;
use moodle_exception;
use tool_promptcoach\case_manager;
use tool_promptcoach\local\access;

/**
 * The expected mark and the split of a case, editable in place in the cases table of a draft session.
 *
 * @package    tool_promptcoach
 * @copyright  2026 Marcus Green
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class case_editable {
    /** @var string Item type of the expected mark. */
    const MARK = 'casemark';

    /** @var string Item type of the split. */
    const SPLIT = 'casesplit';

    /**
     * The expected mark, with who set it.
     *
     * @param \stdClass $session
     * @param \stdClass $case
     * @param int $number the case number shown in the table
     * @param bool $editable
     * @return inplace_editable
     */
    public static function mark(\stdClass $session, \stdClass $case, int $number, bool $editable): inplace_editable {
        $value = format_float($case->expectedfraction * $session->defaultmark, 2, true, true);
        [$text, $type] = match ($case->expectationby) {
            case_manager::BY_HUMAN => [get_string('by_human', 'tool_promptcoach'), 'success'],
            case_manager::BY_PENDING => [get_string('by_pending', 'tool_promptcoach'), 'warning'],
            default => [get_string('by_coach', 'tool_promptcoach'), 'secondary'],
        };
        // A case that still needs a mark shows no mark, so there is something to click.
        $display = $case->expectationby === case_manager::BY_PENDING ? '?' : $value;
        $display .= ' / ' . format_float($session->defaultmark, -1) . ' '
            . html_writer::span($text, "badge bg-{$type} text-bg-{$type}");
        return new inplace_editable(
            'tool_promptcoach',
            self::MARK,
            $case->id,
            $editable,
            $display,
            $value,
            get_string('editmark', 'tool_promptcoach', $number),
            get_string('newmark', 'tool_promptcoach', $number)
        );
    }

    /**
     * The split. Anchors are always train, so theirs cannot be changed.
     *
     * @param \stdClass $case
     * @param int $number the case number shown in the table
     * @param bool $editable
     * @return inplace_editable
     */
    public static function split(\stdClass $case, int $number, bool $editable): inplace_editable {
        global $OUTPUT;
        $options = [];
        foreach ([case_manager::SPLIT_TRAIN, case_manager::SPLIT_HOLDOUT] as $split) {
            $options[$split] = get_string('split_' . $split, 'tool_promptcoach');
        }
        $display = $options[$case->split] ?? s($case->split);
        if ($case->locked) {
            $display .= ' ' . $OUTPUT->pix_icon('i/lock', get_string('locked', 'tool_promptcoach'));
        }
        $editable = new inplace_editable(
            'tool_promptcoach',
            self::SPLIT,
            $case->id,
            $editable && $case->source !== case_manager::SOURCE_ANCHOR,
            $display,
            $case->split,
            get_string('editsplit', 'tool_promptcoach', $number),
            get_string('newsplit', 'tool_promptcoach', $number)
        );
        $editable->set_type_select($options);
        return $editable;
    }

    /**
     * Save a value edited in place, after checking the user may change the case's session.
     *
     * @param string $itemtype MARK or SPLIT
     * @param int $itemid case id
     * @param string $newvalue
     * @return inplace_editable the updated value
     */
    public static function update(string $itemtype, int $itemid, string $newvalue): inplace_editable {
        global $DB;
        $case = $DB->get_record('tool_promptcoach_case', ['id' => $itemid], '*', MUST_EXIST);
        $session = $DB->get_record('tool_promptcoach_session', ['id' => $case->sessionid], '*', MUST_EXIST);
        \core_external\external_api::validate_context(access::session_context($session));
        access::require_session($session);

        if ($itemtype === self::MARK) {
            $mark = unformat_float($newvalue, true);
            if ($mark === false || $mark === null) {
                throw new moodle_exception('err_markrange', 'tool_promptcoach', '', format_float($session->defaultmark, -1));
            }
            case_manager::set_mark($session, $case->id, (float) $mark);
        } else if ($itemtype === self::SPLIT) {
            case_manager::set_split($session, $case->id, clean_param($newvalue, PARAM_ALPHA));
        } else {
            throw new \coding_exception('Unknown item type ' . $itemtype);
        }

        $case = $DB->get_record('tool_promptcoach_case', ['id' => $case->id], '*', MUST_EXIST);
        $number = array_search($case->id, array_keys(case_manager::get_cases($session->id))) + 1;
        return $itemtype === self::MARK
            ? self::mark($session, $case, $number, true)
            : self::split($case, $number, true);
    }
}
