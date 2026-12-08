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

/**
 * Restore for the PC matrix feedback plugin.
 *
 * @package    assignfeedback_pcmatrix
 * @copyright  2026 Daniel Maloney
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

/**
 * Restores matrix rows with each grade.
 *
 * @package    assignfeedback_pcmatrix
 * @copyright  2026 Daniel Maloney
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class restore_assignfeedback_pcmatrix_subplugin extends restore_subplugin {
    /**
     * Paths handled at grade level.
     *
     * @return array
     */
    protected function define_grade_subplugin_structure() {
        return [new restore_path_element($this->get_namefor('grade'), $this->get_pathfor('/pcmatrix_row'))];
    }

    /**
     * Process one row. Competencies are site-level: keep the id if it exists here,
     * otherwise match by idnumber, otherwise skip the row.
     *
     * Competency evidence is not part of the activity backup, so evidenceid is cleared.
     *
     * @param array $data
     */
    public function process_assignfeedback_pcmatrix_grade($data) {
        global $DB;
        $data = (object) $data;

        $competencyid = null;
        if (!empty($data->competencyidnumber)) {
            $matches = $DB->get_records('competency', ['idnumber' => $data->competencyidnumber], 'id', 'id');
            if (count($matches) === 1) {
                $competencyid = (int) reset($matches)->id;
            }
        }
        if (!$competencyid && $DB->record_exists('competency', ['id' => $data->competencyid])) {
            $competencyid = (int) $data->competencyid;
        }
        if (!$competencyid) {
            return;
        }

        $record = (object) [
            'assignment' => $this->get_new_parentid('assign'),
            'grade' => $this->get_mappingid('grade', $data->grade),
            'userid' => $this->get_mappingid('user', $data->userid),
            'competencyid' => $competencyid,
            'status' => (int) $data->status,
            'files' => $data->files,
            'filehashes' => $data->filehashes ?? null,
            'comment' => $data->comment,
            'evidenceid' => null,
            // Evidence lives with the learner's competency record, not the course, so treat
            // restored judgements as already published rather than writing it again.
            'publishedstatus' => (int) $data->status,
            'publishedhash' => ((int) $data->status === 1)
                ? \assignfeedback_pcmatrix\local\matrix::fingerprint((object) ['files' => $data->files,
                    'comment' => $data->comment, 'filehashes' => $data->filehashes ?? null])
                : null,
            'assessorid' => (int) $this->get_mappingid('user', $data->assessorid, 0),
            'timemodified' => (int) $data->timemodified,
        ];
        if (!$record->grade || !$record->userid) {
            return;
        }
        if (!$DB->record_exists('assignfeedback_pcmatrix', ['grade' => $record->grade, 'competencyid' => $competencyid])) {
            $DB->insert_record('assignfeedback_pcmatrix', $record);
        }
    }
}
