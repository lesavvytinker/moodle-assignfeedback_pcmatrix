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

namespace assignfeedback_pcmatrix;

use assignfeedback_pcmatrix\local\matrix;

/**
 * Public API for other plugins (Evidence Reporter): PC judgements with links to the evidence.
 *
 * Example:
 *     $judgements = \assignfeedback_pcmatrix\api::get_judgements($cmid, $userid);
 *     foreach ($judgements[$competencyid]['files'] as $file) {
 *         echo html_writer::link($file['graderurl'], s($file['name']));
 *     }
 *
 * Permission checks are the caller's job: this returns data, and the links themselves
 * enforce access (the grader and preview need mod/assign:grade).
 *
 * @package    assignfeedback_pcmatrix
 * @copyright  2026 Daniel Maloney
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class api {
    /**
     * Latest PC judgement per competency for a learner in one assignment.
     *
     * @param int $cmid Assignment course module id.
     * @param int $userid The learner.
     * @param int|null $competencyid Only this competency, if given.
     * @return array [competencyid => [
     *     'competencyid' => int, 'status' => int (0 not assessed, 1 met, 2 not yet), 'statuslabel' => string,
     *     'comment' => string, 'assessorid' => int, 'timemodified' => int, 'gradeid' => int, 'attemptnumber' => int,
     *     'recorded' => bool (true when competency evidence reflects this judgement; false while waiting for release),
     *     'graderurl' => \moodle_url (grader on this learner with the PC highlighted),
     *     'files' => [[
     *         'name' => string, 'hash' => string|null (content hash when judged),
     *         'state' => 'current'|'changed'|'missing' (compared with the submission now),
     *         'graderurl' => \moodle_url (grader with this file open and the PC highlighted),
     *         'downloadurl' => \moodle_url|null (the file as submitted now, if it is still there),
     *     ]],
     * ]]
     */
    public static function get_judgements(int $cmid, int $userid, ?int $competencyid = null): array {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/mod/assign/locallib.php');

        [$course, $cm] = get_course_and_cm_from_cmid($cmid, 'assign');
        $context = \context_module::instance($cm->id);
        $assign = new \assign($context, $cm, $course);
        $matrix = new matrix($assign);

        $rows = $matrix->get_latest_rows($userid);
        if ($competencyid !== null) {
            $rows = array_intersect_key($rows, [$competencyid => true]);
        }
        if (!$rows) {
            return [];
        }

        $current = self::current_files($assign, $userid);
        $attempts = $DB->get_records_list('assign_grades', 'id', array_unique(array_column($rows, 'grade')), '',
            'id, attemptnumber');
        $labels = [
            matrix::STATUS_NONE => get_string('statusnone', 'assignfeedback_pcmatrix'),
            matrix::STATUS_MET => get_string('statusmet', 'assignfeedback_pcmatrix'),
            matrix::STATUS_NOTYET => get_string('statusnotyet', 'assignfeedback_pcmatrix'),
        ];

        $result = [];
        foreach ($rows as $id => $row) {
            $status = (int) $row->status;
            $hashes = matrix::decode_hashes($row);
            $files = [];
            foreach (matrix::decode_files($row) as $name) {
                $hash = $hashes[$name] ?? null;
                $now = $current[$name] ?? null;
                if (!$now) {
                    $state = 'missing';
                } else if ($hash !== null && $now->get_contenthash() !== $hash) {
                    $state = 'changed';
                } else {
                    $state = 'current';
                }
                $files[] = [
                    'name' => $name,
                    'hash' => $hash,
                    'state' => $state,
                    'graderurl' => self::grader_url($cmid, $userid, (int) $id, $name, $hash),
                    'downloadurl' => $now ? \moodle_url::make_pluginfile_url($now->get_contextid(), $now->get_component(),
                        $now->get_filearea(), $now->get_itemid(), $now->get_filepath(), $now->get_filename(), true) : null,
                ];
            }
            $result[$id] = [
                'competencyid' => (int) $id,
                'status' => $status,
                'statuslabel' => $labels[$status] ?? '',
                'comment' => (string) $row->comment,
                'assessorid' => (int) $row->assessorid,
                'timemodified' => (int) $row->timemodified,
                'gradeid' => (int) $row->grade,
                'attemptnumber' => isset($attempts[$row->grade]) ? (int) $attempts[$row->grade]->attemptnumber : 0,
                'recorded' => (int) $row->publishedstatus === $status
                    && ($status !== matrix::STATUS_MET || matrix::fingerprint($row) === (string) $row->publishedhash),
                'graderurl' => self::grader_url($cmid, $userid, (int) $id),
                'files' => $files,
            ];
        }
        return $result;
    }

    /**
     * Link to the grader on a learner, optionally opening a file and highlighting a PC.
     *
     * @param int $cmid
     * @param int $userid
     * @param int|null $competencyid PC to highlight.
     * @param string|null $filename File to open in the evidence viewer.
     * @param string|null $hash Content hash of the version that was judged, so changes can be flagged.
     * @param int|null $seconds For a recording: start playing from this point.
     * @return \moodle_url
     */
    public static function grader_url(int $cmid, int $userid, ?int $competencyid = null, ?string $filename = null,
            ?string $hash = null, ?int $seconds = null): \moodle_url {
        $params = ['id' => $cmid, 'action' => 'grader', 'userid' => $userid];
        if ($competencyid) {
            $params['pcmpc'] = $competencyid;
        }
        if ($filename !== null && $filename !== '') {
            $params['pcmfile'] = $filename;
        }
        if ($hash) {
            $params['pcmhash'] = $hash;
        }
        if ($seconds !== null && $seconds >= 0) {
            $params['pcmtime'] = $seconds;
        }
        return new \moodle_url('/mod/assign/view.php', $params);
    }

    /**
     * Files in the learner's current submission, keyed by label (path without the leading slash).
     *
     * @param \assign $assign
     * @param int $userid
     * @return \stored_file[]
     */
    protected static function current_files(\assign $assign, int $userid): array {
        global $DB;
        $submission = $assign->get_instance()->teamsubmission
            ? $assign->get_group_submission($userid, 0, false)
            : $assign->get_user_submission($userid, false);
        if (!$submission) {
            return [];
        }
        $user = $DB->get_record('user', ['id' => $userid]);
        $files = [];
        foreach ($assign->get_submission_plugins() as $plugin) {
            if (!$plugin->is_enabled() || !$plugin->is_visible()) {
                continue;
            }
            foreach ($plugin->get_files($submission, $user) as $file) {
                if ($file instanceof \stored_file) {
                    $files[ltrim($file->get_filepath() . $file->get_filename(), '/')] = $file;
                }
            }
        }
        return $files;
    }
}
