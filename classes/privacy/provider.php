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

namespace assignfeedback_pcmatrix\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\transform;
use core_privacy\local\request\writer;
use mod_assign\privacy\assign_plugin_request_data;
use mod_assign\privacy\useridlist;

/**
 * Privacy provider for the PC matrix feedback plugin.
 *
 * Deleting matrix rows does not delete competency evidence; core_competency
 * handles its own data.
 *
 * @package    assignfeedback_pcmatrix
 * @copyright  2026 Daniel Maloney
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
        \core_privacy\local\metadata\provider,
        \mod_assign\privacy\assignfeedback_provider,
        \mod_assign\privacy\assignfeedback_user_provider {

    /**
     * Metadata.
     *
     * @param collection $collection
     * @return collection
     */
    public static function get_metadata(collection $collection): collection {
        $collection->add_database_table('assignfeedback_pcmatrix', [
            'assignment' => 'privacy:metadata:assignment',
            'grade' => 'privacy:metadata:grade',
            'userid' => 'privacy:metadata:userid',
            'competencyid' => 'privacy:metadata:competencyid',
            'status' => 'privacy:metadata:status',
            'files' => 'privacy:metadata:files',
            'comment' => 'privacy:metadata:comment',
            'assessorid' => 'privacy:metadata:assessorid',
            'timemodified' => 'privacy:metadata:timemodified',
        ], 'privacy:metadata:tablesummary');
        $collection->link_subsystem('core_competency', 'privacy:metadata:competencysummary');
        return $collection;
    }

    /**
     * Covered by mod_assign (assign_grades).
     *
     * @param int $userid
     * @param contextlist $contextlist
     */
    public static function get_context_for_userid_within_feedback(int $userid, contextlist $contextlist) {
    }

    /**
     * Covered by mod_assign.
     *
     * @param useridlist $useridlist
     */
    public static function get_student_user_ids(useridlist $useridlist) {
    }

    /**
     * Covered by mod_assign.
     *
     * @param \core_privacy\local\request\userlist $userlist
     */
    public static function get_userids_from_context(\core_privacy\local\request\userlist $userlist) {
    }

    /**
     * Export the matrix for a grade.
     *
     * @param assign_plugin_request_data $exportdata
     */
    public static function export_feedback_user_data(assign_plugin_request_data $exportdata) {
        global $DB;
        $gradeid = $exportdata->get_pluginobject()->id;
        $rows = $DB->get_records('assignfeedback_pcmatrix', ['grade' => $gradeid], 'id');
        if (!$rows) {
            return;
        }
        $data = [];
        foreach ($rows as $row) {
            $competency = $DB->get_record('competency', ['id' => $row->competencyid], 'shortname, idnumber');
            $data[] = (object) [
                'competency' => $competency ? trim($competency->idnumber . ' ' . $competency->shortname) : $row->competencyid,
                'status' => (int) $row->status,
                'files' => json_decode((string) $row->files, true) ?: [],
                'comment' => (string) $row->comment,
                'timemodified' => transform::datetime($row->timemodified),
            ];
        }
        $path = array_merge($exportdata->get_subcontext(), [get_string('privacy:path', 'assignfeedback_pcmatrix')]);
        writer::with_context($exportdata->get_context())->export_data($path, (object) ['criteria' => $data]);
    }

    /**
     * Delete all matrix data for an assignment context.
     *
     * @param assign_plugin_request_data $requestdata
     */
    public static function delete_feedback_for_context(assign_plugin_request_data $requestdata) {
        global $DB;
        $DB->delete_records('assignfeedback_pcmatrix', ['assignment' => $requestdata->get_assign()->get_instance()->id]);
    }

    /**
     * Delete matrix data for one grade.
     *
     * @param assign_plugin_request_data $requestdata
     */
    public static function delete_feedback_for_grade(assign_plugin_request_data $requestdata) {
        global $DB;
        $DB->delete_records('assignfeedback_pcmatrix', ['assignment' => $requestdata->get_assignid(),
            'grade' => $requestdata->get_pluginobject()->id]);
    }

    /**
     * Delete matrix data for several grades.
     *
     * @param assign_plugin_request_data $deletedata
     */
    public static function delete_feedback_for_grades(assign_plugin_request_data $deletedata) {
        global $DB;
        if (empty($deletedata->get_gradeids())) {
            return;
        }
        [$sql, $params] = $DB->get_in_or_equal($deletedata->get_gradeids(), SQL_PARAMS_NAMED);
        $params['assignment'] = $deletedata->get_assignid();
        $DB->delete_records_select('assignfeedback_pcmatrix', "assignment = :assignment AND grade $sql", $params);
    }
}
