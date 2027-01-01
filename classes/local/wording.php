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

namespace assignfeedback_pcmatrix\local;

/**
 * A competency's full wording.
 *
 * Moodle's short names (titles) are often cut off to fit, so the wording comes from the description. The title is used
 * when there's no description, and for units (top-level competencies), whose descriptions can be long introductions.
 *
 * @package    assignfeedback_pcmatrix
 * @copyright  2026 Daniel Maloney
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class wording {
    /** Text filters that only decorate. */
    private const SKIPFILTERS = ['activitynames', 'data', 'displayh5p', 'emoticon', 'glossary', 'mathjaxloader', 'mediaplugin',
        'urltolink'];

    /**
     * The full wording as plain text, not escaped for HTML.
     *
     * @param \stdClass $competency Record with shortname, description, descriptionformat and parentid
     * @param \context $context
     * @return string
     */
    public static function full(\stdClass $competency, \context $context): string {
        $title = trim(format_string($competency->shortname, true, ['context' => $context, 'escape' => false]));
        if (empty($competency->parentid) && !preg_match('/(…|\.\.\.)$/u', $title)) {
            return $title;
        }
        $description = self::plain((string) $competency->description, (int) $competency->descriptionformat, $context);
        if ($description === '') {
            return $title;
        }
        // Keep the title's number ("1.2", "PE1") when the description doesn't start with it in some form ("PC 1.2:").
        if (preg_match('/^(\p{L}{0,4}\s?)(\d+(?:\.\d+)*\p{L}?)[.:)]?(?=\s)/u', $title, $m)) {
            $number = preg_quote($m[2], '/');
            $code = preg_quote($m[1] . $m[2], '/');
            $has = '/^(?:' . $code . '(?![\d\p{L}]|\.\d)|' . $number . '(?=[\s:.)])(?!\.\d)|(?:\p{L}+\s*){1,2}' . $number
                . '\s*(?:[:)–-]|\.(?!\d)))/iu';
            if (!preg_match($has, $description)) {
                $description = $m[1] . $m[2] . ' ' . $description;
            }
        }
        return $description;
    }

    /**
     * Whether a description has lists, tables or several paragraphs, which need their layout to read well.
     *
     * @param \stdClass $competency
     * @return bool
     */
    public static function has_layout(\stdClass $competency): bool {
        $description = (string) $competency->description;
        return (bool) preg_match('/<(?:ul|ol|table)\b/i', $description) || preg_match_all('/<p\b/i', $description) > 1;
    }
    /**
     * One competency's wording in parts, for places that show it on its own.
     *
     * @param \stdClass $competency Record with id, parentid, shortname, description and descriptionformat
     * @param \context $context
     * @return \stdClass main (its own wording), parent (its parent's, when given in brackets, or ''), lead (main up to
     *     the list of its sub-points, or all of main), points (string[]: its sub-points, when it lists them)
     */
    public static function parts(\stdClass $competency, \context $context): \stdClass {
        global $DB;
        $main = self::full($competency, $context);
        $parent = '';
        if (!empty($competency->parentid) && preg_match('/\)\.?$/', $main)) {
            $record = $DB->get_record('competency', ['id' => $competency->parentid]);
            if ($record) {
                [$main, $parent] = self::without_parent($main, self::full($record, $context));
            }
        }
        $result = (object) ['main' => $main, 'parent' => $parent, 'lead' => $main, 'points' => []];
        if (!empty($competency->id) && str_contains($main, ':')) {
            $points = [];
            foreach ($DB->get_records('competency', ['parentid' => $competency->id], 'sortorder, id') as $child) {
                $points[] = self::without_parent(self::full($child, $context), $main)[0];
            }
            $lead = $points ? self::before_list($main, $points) : null;
            if ($lead !== null) {
                $result->lead = $lead;
                $result->points = $points;
            }
        }
        return $result;
    }

    /**
     * Take the parent's wording, given in brackets at the end, out of a sub-point's.
     *
     * @param string $text "KE3.1: mental health (issues affecting client groups, including:)"
     * @param string $parent "KE3: issues affecting client groups, including: mental health; poverty"
     * @return string[] The sub-point's own wording, and the parent's ('' when it isn't there)
     */
    private static function without_parent(string $text, string $parent): array {
        if (!preg_match('/^(.*\S)\s*(\((?:[^()]++|(?2))*\))\.?$/su', $text, $m)) {
            return [$text, ''];
        }
        $inner = self::letters(substr($m[2], 1, -1));
        if ($inner === '' || !str_starts_with(self::letters(self::without_code($parent)), $inner)) {
            return [$text, ''];
        }
        return [$m[1], preg_replace('/(?:[\s:;,]+|[\s,]+(?:including|such as))+$/iu', '', trim(substr($m[2], 1, -1)))];
    }

    /**
     * A parent's wording up to the list of its sub-points, or null unless the list is exactly those sub-points.
     *
     * @param string $text "KE3: issues, including: mental health; poverty"
     * @param string[] $points "KE3.1: mental health", "KE3.2: poverty"
     * @return string|null "KE3: issues, including:"
     */
    private static function before_list(string $text, array $points): ?string {
        $offset = 0;
        while (($colon = strpos($text, ':', $offset)) !== false) {
            $offset = $colon + 1;
            $rest = self::letters(substr($text, $offset));
            foreach ($points as $point) {
                $wording = self::letters(self::without_code($point));
                // The last one may follow "and" or "or".
                $rest = str_starts_with($rest, $wording) ? $rest : preg_replace('/^(?:and|or)/', '', $rest);
                if ($wording === '' || !str_starts_with($rest, $wording)) {
                    continue 2;
                }
                $rest = substr($rest, strlen($wording));
            }
            if ($rest === '') {
                return substr($text, 0, $offset);
            }
        }
        return null;
    }

    /**
     * A wording without the number it starts with ("PE1.2:", "Element 1:").
     *
     * @param string $text
     * @return string
     */
    private static function without_code(string $text): string {
        return preg_replace('/^(?:\p{L}{0,4}\s?\d+(?:\.\d+)*\p{L}?[:.)]?\s+|(?:\p{L}+\s+){1,2}\d+(?:\.\d+)*[:)]\s*)/u', '', $text);
    }

    /**
     * Only the letters and digits, in lower case, to compare wordings whatever their punctuation.
     *
     * @param string $text
     * @return string
     */
    private static function letters(string $text): string {
        return preg_replace('/[^\p{L}\p{N}]+/u', '', \core_text::strtolower($text));
    }

    /**
     * A description as one line of plain text, with list items marked.
     *
     * @param string $description
     * @param int $format
     * @param \context $context
     * @return string
     */
    private static function plain(string $description, int $format, \context $context): string {
        if (trim($description) === '') {
            return '';
        }
        // Filters are for languages: leave out the ones that decorate ("including:)" would turn into a smiley).
        $html = format_text($description, $format, ['context' => $context, 'para' => false, 'filter' => false]);
        $html = \filter_manager::instance()->filter_text($html, $context, [], self::SKIPFILTERS);
        $html = preg_replace('/<li\b[^>]*>/i', ' • ', $html);
        $html = preg_replace('/<(?:br|\/?(?:p|div|ul|ol|h[1-6]|table|tr|td|th))\b[^>]*>/i', ' ', $html);
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        return trim(preg_replace('/[\s\x{00A0}]+/u', ' ', $text));
    }
}
