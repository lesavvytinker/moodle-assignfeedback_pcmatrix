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
 * Event observers for the PC matrix feedback plugin.
 *
 * @package    assignfeedback_pcmatrix
 * @copyright  2026 Daniel Maloney
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class observer {
    /**
     * When a learner's marking workflow state becomes Released, publish any waiting PC judgements
     * as competency evidence. Covers the grader, quick grading and bulk "set workflow state".
     *
     * @param \mod_assign\event\workflow_state_updated $event
     * @return void
     */
    public static function workflow_state_updated(\mod_assign\event\workflow_state_updated $event): void {
        global $CFG;

        if (($event->other['newstate'] ?? '') !== 'released' || empty($event->relateduserid)) {
            return;
        }
        require_once($CFG->dirroot . '/mod/assign/locallib.php');

        $context = $event->get_context();
        [$course, $cm] = get_course_and_cm_from_cmid($context->instanceid, 'assign');
        $assign = new \assign($context, $cm, $course);

        $plugin = $assign->get_feedback_plugin_by_type('pcmatrix');
        if (!$plugin || !$plugin->is_enabled()) {
            return;
        }
        (new matrix($assign))->publish((int) $event->relateduserid);
    }
}
