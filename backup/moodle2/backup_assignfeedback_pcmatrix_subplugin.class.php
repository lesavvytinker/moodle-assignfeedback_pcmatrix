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
 * Backup for the PC matrix feedback plugin.
 *
 * @package    assignfeedback_pcmatrix
 * @copyright  2026 Daniel Maloney
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

/**
 * Backs up matrix rows with each grade.
 *
 * @package    assignfeedback_pcmatrix
 * @copyright  2026 Daniel Maloney
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class backup_assignfeedback_pcmatrix_subplugin extends backup_subplugin {
    /**
     * Structure attached to the grade element.
     *
     * @return backup_subplugin_element
     */
    protected function define_grade_subplugin_structure() {
        $subplugin = $this->get_subplugin_element();
        $wrapper = new backup_nested_element($this->get_recommended_name());
        $element = new backup_nested_element('pcmatrix_row', ['id'], [
            'grade', 'userid', 'competencyid', 'competencyidnumber', 'status', 'files', 'filehashes', 'comment',
            'assessorid', 'timemodified',
        ]);
        $subplugin->add_child($wrapper);
        $wrapper->add_child($element);

        $element->set_source_sql('
            SELECT p.*, c.idnumber AS competencyidnumber
              FROM {assignfeedback_pcmatrix} p
         LEFT JOIN {competency} c ON c.id = p.competencyid
             WHERE p.grade = ?', [backup::VAR_PARENTID]);
        $element->annotate_ids('user', 'userid');
        $element->annotate_ids('user', 'assessorid');
        return $subplugin;
    }
}
