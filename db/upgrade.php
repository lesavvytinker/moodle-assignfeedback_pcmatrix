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
 * Upgrade steps for the PC matrix feedback plugin.
 *
 * @package    assignfeedback_pcmatrix
 * @copyright  2026 Daniel Maloney
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Upgrade the plugin.
 *
 * @param int $oldversion
 * @return bool
 */
function xmldb_assignfeedback_pcmatrix_upgrade($oldversion) {
    global $DB;
    $dbman = $DB->get_manager();

    if ($oldversion < 2026120700) {
        // Track what has been published as evidence, so evidence can wait for release.
        $table = new xmldb_table('assignfeedback_pcmatrix');
        $field = new xmldb_field('publishedstatus', XMLDB_TYPE_INTEGER, '2', null, XMLDB_NOTNULL, null, '0', 'evidenceid');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        $field = new xmldb_field('publishedhash', XMLDB_TYPE_CHAR, '40', null, null, null, null, 'publishedstatus');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        // Version 0.1.0 wrote evidence on save, so existing rows are already published.
        $rs = $DB->get_recordset('assignfeedback_pcmatrix');
        foreach ($rs as $row) {
            $files = json_decode((string) $row->files, true);
            $files = is_array($files) ? array_values($files) : [];
            $row->publishedstatus = (int) $row->status;
            $row->publishedhash = ((int) $row->status === 1) ? sha1(json_encode([$files, trim((string) $row->comment)])) : null;
            $DB->update_record('assignfeedback_pcmatrix', $row);
        }
        $rs->close();

        upgrade_plugin_savepoint(true, 2026120700, 'assignfeedback', 'pcmatrix');
    }

    if ($oldversion < 2026120900) {
        // Content hash of each chosen file, so links and audits point at the exact version judged.
        $table = new xmldb_table('assignfeedback_pcmatrix');
        $field = new xmldb_field('filehashes', XMLDB_TYPE_TEXT, null, null, null, null, null, 'files');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        upgrade_plugin_savepoint(true, 2026120900, 'assignfeedback', 'pcmatrix');
    }

    return true;
}
