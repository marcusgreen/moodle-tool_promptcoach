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

use html_writer;
use moodle_url;

/**
 * The user guide shipped with the plugin (docs/userdocs.md), shown inside Moodle so it always
 * matches the installed version, and links to its sections.
 *
 * @package    tool_promptcoach
 * @copyright  2026 Marcus Green
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class guide {
    /**
     * Link to the guide, or to one of its sections.
     *
     * @param string|null $section heading id, as made by slug()
     * @return moodle_url
     */
    public static function url(?string $section = null): moodle_url {
        $url = new moodle_url('/admin/tool/promptcoach/guide.php');
        if ($section !== null) {
            $url->set_anchor($section);
        }
        return $url;
    }

    /**
     * A "User guide" link with a help icon, opening in a new tab so the page being worked on stays open.
     *
     * @param string|null $section heading id
     * @param string $label lang string id of the link text
     * @return string HTML
     */
    public static function link(?string $section = null, string $label = 'userguide'): string {
        global $OUTPUT;
        return html_writer::link(
            self::url($section),
            $OUTPUT->pix_icon('help', '') . get_string($label, 'tool_promptcoach'),
            ['target' => '_blank']
        );
    }

    /**
     * The id of a heading, as GitHub makes it, so the guide's contents links work in both places.
     *
     * @param string $heading heading text
     * @return string
     */
    public static function slug(string $heading): string {
        $slug = \core_text::strtolower(trim(html_entity_decode(strip_tags($heading), ENT_QUOTES)));
        $slug = preg_replace('/[^\p{L}\p{N}\s_-]/u', '', $slug);
        return preg_replace('/\s/u', '-', $slug);
    }

    /**
     * The guide as HTML, with ids on the headings and the tables styled like Moodle's.
     *
     * @param string $markdown
     * @return string HTML
     */
    public static function render(string $markdown): string {
        $html = markdown_to_html($markdown);
        $html = preg_replace_callback(
            '~<h([1-6])>(.*?)</h\1>~s',
            fn($m) => '<h' . $m[1] . ' id="' . s(self::slug($m[2])) . '">' . $m[2] . '</h' . $m[1] . '>',
            $html
        );
        return str_replace('<table>', '<table class="generaltable table-sm">', $html);
    }
}
