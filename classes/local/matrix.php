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

use core_competency\api as competency_api;
use core_competency\course_module_competency;
use core_competency\evidence;

/**
 * Data and evidence logic for the PC matrix.
 *
 * One row per grade (attempt) per competency. Each row also remembers what was
 * last published as competency evidence. Evidence is written only for changes
 * since then, and only once the learner's result is released (when the
 * assignment uses marking workflow; otherwise straight away). Saving the same
 * judgement twice, or carrying it into a new attempt, does not duplicate evidence. Evidence is never
 * deleted: a withdrawn judgement is logged as new evidence, which keeps an
 * append-only audit trail.
 *
 * @package    assignfeedback_pcmatrix
 * @copyright  2026 Daniel Maloney
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class matrix {
    /** @var int Not assessed yet. */
    const STATUS_NONE = 0;
    /** @var int Performance criterion met. */
    const STATUS_MET = 1;
    /** @var int Not yet demonstrated. */
    const STATUS_NOTYET = 2;

    /** @var string Table name. */
    const TABLE = 'assignfeedback_pcmatrix';

    /** @var \assign The assignment. */
    protected $assign;

    /**
     * Constructor.
     *
     * @param \assign $assign
     */
    public function __construct(\assign $assign) {
        $this->assign = $assign;
    }

    /**
     * Competencies linked to this activity, in their linked order.
     *
     * @return \core_competency\competency[] keyed by competency id
     */
    public function get_competencies(): array {
        if (!competency_api::is_enabled()) {
            return [];
        }
        return course_module_competency::list_competencies($this->assign->get_course_module()->id);
    }

    /**
     * Number of linked competencies whose completion rule attaches evidence or completes the
     * competency automatically, which would undercut the matrix.
     *
     * @return int
     */
    public function count_auto_outcomes(): int {
        if (!competency_api::is_enabled()) {
            return 0;
        }
        $count = 0;
        foreach (course_module_competency::list_course_module_competencies($this->assign->get_course_module()->id) as $cmc) {
            if ($cmc->get('ruleoutcome') != course_module_competency::OUTCOME_NONE) {
                $count++;
            }
        }
        return $count;
    }

    /**
     * Rows saved against a grade, keyed by competency id.
     *
     * @param int $gradeid
     * @return \stdClass[]
     */
    public function get_rows_for_grade(int $gradeid): array {
        global $DB;
        $rows = $DB->get_records(self::TABLE, ['grade' => $gradeid]);
        $result = [];
        foreach ($rows as $row) {
            $result[$row->competencyid] = $row;
        }
        return $result;
    }

    /**
     * Latest row for each competency for a learner in this assignment, across all attempts.
     *
     * @param int $userid
     * @return \stdClass[] keyed by competency id
     */
    public function get_latest_rows(int $userid): array {
        global $DB;
        $rows = $DB->get_records(self::TABLE,
            ['assignment' => $this->assign->get_instance()->id, 'userid' => $userid], 'timemodified ASC, id ASC');
        $result = [];
        foreach ($rows as $row) {
            $result[$row->competencyid] = $row;
        }
        return $result;
    }

    /**
     * Rows to show in the form: this attempt's rows, or the latest judgements carried forward.
     *
     * @param int $gradeid
     * @param int $userid
     * @return \stdClass[]
     */
    public function get_rows_for_form(int $gradeid, int $userid): array {
        $rows = $this->get_rows_for_grade($gradeid);
        return $rows ?: $this->get_latest_rows($userid);
    }

    /**
     * Decode the stored file list.
     *
     * @param \stdClass|null $row
     * @return string[]
     */
    public static function decode_files(?\stdClass $row): array {
        if (!$row || empty($row->files)) {
            return [];
        }
        $files = json_decode($row->files, true);
        return is_array($files) ? array_values($files) : [];
    }

    /**
     * Save the matrix for a grade. Competency evidence is written now if the
     * learner's result is released (or the assignment has no marking workflow),
     * otherwise it waits until release.
     *
     * @param \stdClass $grade assign_grades record
     * @param array $entries [competencyid => ['status' => int, 'files' => string[], 'comment' => string,
     *     'hashes' => [file label => content hash] (optional)]]
     * @return void
     */
    public function save(\stdClass $grade, array $entries): void {
        global $DB, $USER;

        $competencies = $this->get_competencies();
        $current = $this->get_rows_for_grade((int) $grade->id);
        $latest = $this->get_latest_rows((int) $grade->userid);
        $now = time();

        foreach ($competencies as $competencyid => $competency) {
            if (!isset($entries[$competencyid])) {
                continue;
            }
            $entry = $entries[$competencyid];
            $status = (int) $entry['status'];
            $files = array_values(array_unique($entry['files']));
            $comment = trim((string) $entry['comment']);

            $row = $current[$competencyid] ?? null;
            if ($row && (int) $row->status === $status && self::decode_files($row) === $files
                    && trim((string) $row->comment) === $comment) {
                continue;
            }
            if (!$row) {
                if ($status === self::STATUS_NONE && !$files && $comment === '') {
                    continue;
                }
                // A new attempt inherits what has already been published as evidence.
                $previous = $latest[$competencyid] ?? null;
                $row = (object) [
                    'assignment' => $this->assign->get_instance()->id,
                    'grade' => $grade->id,
                    'userid' => $grade->userid,
                    'competencyid' => $competencyid,
                    'evidenceid' => $previous->evidenceid ?? null,
                    'publishedstatus' => $previous ? (int) $previous->publishedstatus : self::STATUS_NONE,
                    'publishedhash' => $previous->publishedhash ?? null,
                ];
            }

            $row->status = $status;
            $row->files = json_encode($files);
            // Record exactly which version of each file was judged (Moodle's content hash).
            $hashes = [];
            foreach ($files as $label) {
                if (!empty($entry['hashes'][$label])) {
                    $hashes[$label] = (string) $entry['hashes'][$label];
                }
            }
            $row->filehashes = $hashes ? json_encode($hashes) : null;
            $row->comment = $comment;
            $row->assessorid = $USER->id;
            $row->timemodified = $now;

            if (!empty($row->id)) {
                $DB->update_record(self::TABLE, $row);
            } else {
                $row->id = $DB->insert_record(self::TABLE, $row);
            }
            $latest[$competencyid] = $row;
        }

        if ($this->is_released((int) $grade->userid)) {
            $this->publish((int) $grade->userid);
        }
    }

    /**
     * Is this learner's result released? Always true without marking workflow.
     *
     * @param int $userid
     * @return bool
     */
    public function is_released(int $userid): bool {
        if (empty($this->assign->get_instance()->markingworkflow)) {
            return true;
        }
        $flags = $this->assign->get_user_flags($userid, false);
        return $flags && $flags->workflowstate === ASSIGN_MARKING_WORKFLOW_STATE_RELEASED;
    }

    /**
     * Fingerprint of what evidence would say for a row.
     *
     * @param \stdClass $row
     * @return string
     */
    public static function fingerprint(\stdClass $row): string {
        $parts = [self::decode_files($row), trim((string) $row->comment)];
        // Rows saved before file fingerprints existed keep their original fingerprint.
        $hashes = self::decode_hashes($row);
        if ($hashes) {
            $parts[] = $hashes;
        }
        return sha1(json_encode($parts));
    }

    /**
     * Decode the stored file content hashes.
     *
     * @param \stdClass|null $row
     * @return array [file label => content hash]
     */
    public static function decode_hashes(?\stdClass $row): array {
        if (!$row || empty($row->filehashes)) {
            return [];
        }
        $hashes = json_decode($row->filehashes, true);
        if (!is_array($hashes)) {
            return [];
        }
        ksort($hashes, SORT_NATURAL | SORT_FLAG_CASE);
        return $hashes;
    }

    /**
     * Latest rows (for linked competencies) whose judgement differs from what has been published.
     *
     * @param int $userid
     * @return \stdClass[] keyed by competency id
     */
    public function get_pending(int $userid): array {
        $rows = array_intersect_key($this->get_latest_rows($userid), $this->get_competencies());
        $pending = [];
        foreach ($rows as $competencyid => $row) {
            $status = (int) $row->status;
            $published = (int) $row->publishedstatus;
            if ($status === self::STATUS_MET && $published !== self::STATUS_MET) {
                $pending[$competencyid] = $row;
            } else if ($status === self::STATUS_MET && self::fingerprint($row) !== (string) $row->publishedhash) {
                $pending[$competencyid] = $row;
            } else if ($published === self::STATUS_MET && $status !== self::STATUS_MET) {
                $pending[$competencyid] = $row;
            }
        }
        return $pending;
    }

    /**
     * Write competency evidence for every unpublished change for a learner.
     *
     * Met (new) → "met"; Met with different files or comment → "updated";
     * previously published Met now not Met → "withdrawn". Not yet on its own writes nothing.
     *
     * @param int $userid
     * @return int Number of evidence entries written.
     */
    public function publish(int $userid): int {
        global $DB;
        if (!competency_api::is_enabled()) {
            return 0;
        }
        $written = 0;
        foreach ($this->get_pending($userid) as $competencyid => $row) {
            $status = (int) $row->status;
            $files = self::decode_files($row);
            $comment = trim((string) $row->comment);
            if ($status === self::STATUS_MET && (int) $row->publishedstatus !== self::STATUS_MET) {
                $identifier = 'evidence_met';
            } else if ($status === self::STATUS_MET) {
                $identifier = 'evidence_updated';
            } else {
                $identifier = 'evidence_withdrawn';
                $files = [];
            }
            $evidenceid = $this->add_evidence($userid, (int) $competencyid, $identifier, $files, $comment, self::decode_hashes($row),
                (int) $row->assessorid);

            $row->evidenceid = $evidenceid ?: $row->evidenceid;
            $row->publishedstatus = $status;
            $row->publishedhash = $status === self::STATUS_MET ? self::fingerprint($row) : null;
            $DB->update_record(self::TABLE, $row);
            $written++;
        }
        return $written;
    }

    /**
     * Find published Met judgements whose competency evidence is missing, for example after the
     * activity was deleted and restored from the recycle bin (competency evidence is not part of
     * activity backups, and Moodle deletes it with the activity).
     *
     * @param int|null $userid Only this learner.
     * @return array ['rebuild' => stdClass[] rows, 'present' => int, 'pending' => stdClass[] rows]
     *     rebuild: Met and recorded, but no PC matrix evidence exists in this activity.
     *     pending: Met with evidence missing, but the row has unreleased changes, so release will record it.
     *     present: rows whose evidence is still there.
     */
    public function get_rebuild_plan(?int $userid = null): array {
        global $DB;
        $plan = ['rebuild' => [], 'present' => 0, 'pending' => []];
        if (!competency_api::is_enabled()) {
            return $plan;
        }

        $params = ['assignment' => $this->assign->get_instance()->id];
        $usersql = '';
        if ($userid) {
            $usersql = 'AND userid = :userid';
            $params['userid'] = $userid;
        }
        $rows = $DB->get_records_select(self::TABLE, "assignment = :assignment $usersql", $params,
            'timemodified ASC, id ASC');
        // Latest row per learner and competency.
        $latest = [];
        foreach ($rows as $row) {
            $latest[$row->userid . '-' . $row->competencyid] = $row;
        }

        // Which learner/competency pairs still have PC matrix evidence in this activity.
        $eparams = ['contextid' => $this->assign->get_context()->id, 'component' => 'assignfeedback_pcmatrix'];
        $euser = '';
        if ($userid) {
            $euser = 'AND uc.userid = :userid';
            $eparams['userid'] = $userid;
        }
        $existing = $DB->get_records_sql_menu("
                SELECT " . $DB->sql_concat('uc.userid', "'-'", 'uc.competencyid') . " AS pairkey, COUNT(e.id)
                  FROM {competency_evidence} e
                  JOIN {competency_usercomp} uc ON uc.id = e.usercompetencyid
                 WHERE e.contextid = :contextid AND e.desccomponent = :component $euser
              GROUP BY uc.userid, uc.competencyid", $eparams);

        foreach ($latest as $key => $row) {
            if ((int) $row->publishedstatus !== self::STATUS_MET) {
                continue;
            }
            if (!empty($existing[$key])) {
                $plan['present']++;
                continue;
            }
            if (!$DB->record_exists('competency', ['id' => $row->competencyid])) {
                continue;
            }
            $recorded = (int) $row->status === self::STATUS_MET && self::fingerprint($row) === (string) $row->publishedhash;
            if ($recorded) {
                $plan['rebuild'][] = $row;
            } else {
                $plan['pending'][] = $row;
            }
        }
        return $plan;
    }

    /**
     * Rewrite missing competency evidence from saved judgements.
     *
     * Each entry says it was rebuilt, keeps the original assessor as its author and notes the
     * original judgement date and who rebuilt it, so the audit trail stays honest.
     *
     * @param \stdClass[] $rows From get_rebuild_plan()['rebuild'].
     * @return int Number of evidence entries written.
     */
    public function rebuild(array $rows): int {
        global $DB, $USER;
        $written = 0;
        foreach ($rows as $row) {
            $assessor = $DB->get_record('user', ['id' => $row->assessorid]);
            $note = get_string('rebuildnote', 'assignfeedback_pcmatrix', (object) [
                'date' => userdate($row->timemodified, get_string('strftimedatetimeshort', 'langconfig')),
                'assessor' => $assessor ? fullname($assessor) : get_string('unknownuser'),
                'rebuiltby' => fullname($USER),
                'rebuilton' => userdate(time(), get_string('strftimedatetimeshort', 'langconfig')),
            ]);
            $comment = trim((string) $row->comment);
            $evidenceid = $this->add_evidence((int) $row->userid, (int) $row->competencyid, 'evidence_rebuilt',
                self::decode_files($row), $comment, self::decode_hashes($row), (int) $row->assessorid, $note);
            if ($evidenceid) {
                $row->evidenceid = $evidenceid;
                $DB->update_record(self::TABLE, $row);
                $written++;
            }
        }
        return $written;
    }

    /**
     * Write one competency evidence entry (log only: never rates the competency).
     *
     * @param int $userid The learner.
     * @param int $competencyid
     * @param string $identifier Lang string identifier in assignfeedback_pcmatrix.
     * @param string[] $files
     * @param string $comment
     * @param array $hashes [file label => content hash], shown shortened so the judged version can be identified
     * @param int $assessorid The assessor who made the judgement (recorded as the evidence author).
     * @param string|null $extranote Added to the end of the note (used when rebuilding).
     * @return int|null The evidence id.
     */
    protected function add_evidence(int $userid, int $competencyid, string $identifier, array $files,
            string $comment, array $hashes, int $assessorid, ?string $extranote = null): ?int {
        global $USER;

        $cm = $this->assign->get_course_module();
        $notes = [];
        if ($files) {
            $labels = array_map(function($label) use ($hashes) {
                return isset($hashes[$label]) ? $label . ' (#' . substr($hashes[$label], 0, 10) . ')' : $label;
            }, $files);
            $notes[] = get_string('evidencenotefiles', 'assignfeedback_pcmatrix', implode(', ', $labels));
        }
        if ($comment !== '') {
            $notes[] = get_string('evidencenotecomment', 'assignfeedback_pcmatrix', $comment);
        }
        if ($extranote !== null && $extranote !== '') {
            $notes[] = $extranote;
        }
        $url = new \moodle_url('/mod/assign/view.php', ['id' => $cm->id, 'action' => 'grader', 'userid' => $userid]);

        $evidence = competency_api::add_evidence(
            $userid,
            $competencyid,
            $this->assign->get_context(),
            evidence::ACTION_LOG,
            $identifier,
            'assignfeedback_pcmatrix',
            format_string($this->assign->get_instance()->name, true, ['context' => $this->assign->get_context()]),
            false,
            $url->out(false),
            null,
            $assessorid ?: $USER->id,
            $notes ? implode("\n", $notes) : null
        );
        return $evidence ? (int) $evidence->get('id') : null;
    }

    /**
     * Count rows by status for a grade.
     *
     * @param int $gradeid
     * @return int[] [met, notyet, none]
     */
    public function count_statuses(int $gradeid): array {
        $competencies = $this->get_competencies();
        $rows = array_intersect_key($this->get_rows_for_grade($gradeid), $competencies);
        $met = $notyet = 0;
        foreach ($rows as $row) {
            if ((int) $row->status === self::STATUS_MET) {
                $met++;
            } else if ((int) $row->status === self::STATUS_NOTYET) {
                $notyet++;
            }
        }
        return [$met, $notyet, max(0, count($competencies) - $met - $notyet)];
    }

    /**
     * Whether a file plays in the evidence viewer's media player.
     *
     * @param string $mimetype
     * @return string|null 'audio', 'video' or null
     */
    public static function media_type(string $mimetype): ?string {
        $mimetype = strtolower($mimetype);
        if (str_starts_with($mimetype, 'video/')) {
            return 'video';
        }
        if (str_starts_with($mimetype, 'audio/')) {
            return 'audio';
        }
        return null;
    }
}
