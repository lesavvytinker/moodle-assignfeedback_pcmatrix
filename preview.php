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
 * Inline preview of a submitted file for the PC matrix evidence viewer.
 *
 * Submission plugins force files to download, which can't be shown in the grader.
 * This serves PDFs and common raster images inline, only to graders, only for files
 * that belong to a submission in this assignment. Anything else is downloaded.
 *
 * @package    assignfeedback_pcmatrix
 * @copyright  2026 Daniel Maloney
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../../../config.php');

$cmid = required_param('id', PARAM_INT);
$fileid = required_param('fileid', PARAM_INT);

[$course, $cm] = get_course_and_cm_from_cmid($cmid, 'assign');
require_login($course, false, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/assign:grade', $context);

$fs = get_file_storage();
$file = $fs->get_file_by_id($fileid);
if (!$file || $file->is_directory() || (int) $file->get_contextid() !== (int) $context->id
        || strpos($file->get_component(), 'assignsubmission_') !== 0) {
    throw new moodle_exception('previewnotallowed', 'assignfeedback_pcmatrix');
}

// Only these types are shown inline; SVG and HTML are deliberately excluded. Audio and video are streamed with
// byte ranges (Moodle's file serving supports them), so the player can jump to a time.
$mimetype = (string) $file->get_mimetype();
$inline = in_array($mimetype, ['application/pdf', 'image/png', 'image/jpeg', 'image/gif', 'image/webp'], true)
    || \assignfeedback_pcmatrix\local\matrix::media_type($mimetype) !== null;

\core\session\manager::write_close();
send_stored_file($file, 0, 0, !$inline, ['cacheability' => 'private']);
