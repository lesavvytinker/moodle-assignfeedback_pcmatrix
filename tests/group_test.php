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

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/assign/locallib.php');

/**
 * The PC matrix on group assignments: every member the marking applies to gets their own judgements and evidence.
 *
 * @package    assignfeedback_pcmatrix
 * @copyright  2026 Daniel Maloney
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(matrix::class)]
final class group_test extends \advanced_testcase {
    /** @var \stdClass Course. */
    protected $course;
    /** @var \assign The group assignment. */
    protected $assign;
    /** @var \stdClass Assessor. */
    protected $teacher;
    /** @var \stdClass Group. */
    protected $group;
    /** @var \stdClass[] Group members. */
    protected $members = [];
    /** @var int[] Competency IDs. */
    protected $pcs = [];

    /**
     * A group assignment with two criteria, and three members whose group handed in one file.
     *
     * @param array $settings More assignment settings
     */
    protected function build(array $settings = []): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $g = $this->getDataGenerator();
        $lp = $g->get_plugin_generator('core_competency');
        $this->course = $g->create_course();
        $this->teacher = $g->create_and_enrol($this->course, 'editingteacher');
        $this->group = $g->create_group(['courseid' => $this->course->id]);
        foreach (['Ellie', 'Finn', 'Grace'] as $name) {
            $user = $g->create_and_enrol($this->course, 'student', ['firstname' => $name]);
            groups_add_member($this->group->id, $user->id);
            $this->members[] = $user;
        }
        $module = $g->create_module('assign', $settings + ['course' => $this->course->id, 'teamsubmission' => 1,
            'submissiondrafts' => 0, 'assignsubmission_file_enabled' => 1, 'assignsubmission_file_maxfiles' => 5,
            'assignsubmission_file_maxsizebytes' => 1000000, 'assignfeedback_pcmatrix_enabled' => 1, 'grade' => 100]);
        $framework = $lp->create_framework();
        foreach (['PC1.1', 'PC1.2'] as $code) {
            $pc = $lp->create_competency(['competencyframeworkid' => $framework->get('id'), 'idnumber' => $code]);
            $lp->create_course_competency(['courseid' => $this->course->id, 'competencyid' => $pc->get('id')]);
            $lp->create_course_module_competency(['cmid' => $module->cmid, 'competencyid' => $pc->get('id'), 'ruleoutcome' => 0]);
            $this->pcs[] = (int) $pc->get('id');
        }
        $this->assign = new \assign(\context_module::instance($module->cmid), null, null);
        $this->submit($this->members[0], 'report.txt');
        $this->setUser($this->teacher);
    }

    /**
     * Hand in a file as a learner.
     *
     * @param \stdClass $user
     * @param string $filename
     */
    protected function submit(\stdClass $user, string $filename): void {
        $this->setUser($user);
        $draft = file_get_unused_draft_itemid();
        get_file_storage()->create_file_from_string(['contextid' => \context_user::instance($user->id)->id,
            'component' => 'user', 'filearea' => 'draft', 'itemid' => $draft, 'filepath' => '/',
            'filename' => $filename], 'Our work');
        $notices = [];
        $this->assertTrue($this->assign->save_submission((object) ['userid' => $user->id, 'files_filemanager' => $draft], $notices));
    }

    /**
     * Save marking from the grader.
     *
     * @param \stdClass $user Learner open in the grader
     * @param array $statuses Status per criterion, in order
     * @param bool $all Apply grades and feedback to the entire group
     * @param array $more More form values
     */
    protected function mark(\stdClass $user, array $statuses, bool $all, array $more = []): void {
        $this->assign->save_grade($user->id, (object) ($more + [
            'attemptnumber' => -1,
            'grade' => '80',
            'applytoall' => (int) $all,
            'pcm_status' => array_combine($this->pcs, $statuses),
            'pcm_files' => array_fill_keys($this->pcs, ['report.txt']),
            'pcm_comment' => array_fill_keys($this->pcs, 'Seen'),
        ]));
    }

    /**
     * What a learner has: status and number of evidence entries for each criterion.
     *
     * @param \stdClass $user
     * @return array
     */
    protected function outcome(\stdClass $user): array {
        $rows = (new matrix($this->assign))->get_latest_rows($user->id);
        $out = [];
        foreach ($this->pcs as $pc) {
            $uc = \core_competency\user_competency::get_record(['userid' => $user->id, 'competencyid' => $pc]);
            $evidence = $uc ? \core_competency\evidence::count_records(['usercompetencyid' => $uc->get('id'),
                'desccomponent' => 'assignfeedback_pcmatrix']) : 0;
            $out[] = [isset($rows[$pc]) ? (int) $rows[$pc]->status : 0, $evidence];
        }
        return $out;
    }

    /**
     * Applied to the whole group: everyone gets the judgements, the file and their own evidence.
     */
    public function test_apply_to_group(): void {
        $this->build();
        $this->mark($this->members[0], [1, 2], true);
        foreach ($this->members as $member) {
            $this->assertSame([[1, 1], [2, 0]], $this->outcome($member), $member->firstname);
            $judgements = api::get_judgements($this->assign->get_course_module()->id, $member->id);
            $this->assertSame('report.txt', $judgements[$this->pcs[0]]['files'][0]['name']);
            $this->assertSame('current', $judgements[$this->pcs[0]]['files'][0]['state']);
            $this->assertNotNull($judgements[$this->pcs[0]]['files'][0]['hash']);
            $this->assertEquals($this->teacher->id, $judgements[$this->pcs[0]]['assessorid']);
            $this->assertTrue($judgements[$this->pcs[0]]['recorded']);
        }
        // Saved again with no change: no more evidence.
        $this->mark($this->members[1], [1, 2], true);
        $this->assertSame([[1, 1], [2, 0]], $this->outcome($this->members[2]));
    }

    /**
     * Marked one at a time: only that learner changes.
     */
    public function test_one_member(): void {
        $this->build();
        $this->mark($this->members[0], [1, 1], false);
        $this->assertSame([[1, 1], [1, 1]], $this->outcome($this->members[0]));
        $this->assertSame([[0, 0], [0, 0]], $this->outcome($this->members[1]));

        // Then the group, then a different judgement for one of them: withdrawn for them alone.
        $this->mark($this->members[0], [1, 1], true);
        $this->mark($this->members[2], [1, 2], false);
        $this->assertSame([[1, 1], [1, 1]], $this->outcome($this->members[1]));
        $this->assertSame([[1, 1], [2, 2]], $this->outcome($this->members[2]));
    }

    /**
     * With marking workflow, nobody has evidence until their result is released.
     */
    public function test_workflow(): void {
        $this->build(['markingworkflow' => 1]);
        $this->mark($this->members[0], [1, 1], true, ['workflowstate' => ASSIGN_MARKING_WORKFLOW_STATE_READYFORRELEASE]);
        foreach ($this->members as $member) {
            $this->assertSame([[1, 0], [1, 0]], $this->outcome($member));
        }
        $this->mark($this->members[1], [1, 1], true, ['workflowstate' => ASSIGN_MARKING_WORKFLOW_STATE_RELEASED]);
        foreach ($this->members as $member) {
            $this->assertSame([[1, 1], [1, 1]], $this->outcome($member));
        }
    }

    /**
     * A second attempt keeps each learner's judgements and adds only what changed.
     */
    public function test_second_attempt(): void {
        $this->build(['attemptreopenmethod' => 'manual', 'maxattempts' => -1]);
        $this->mark($this->members[0], [1, 2], true, ['addattempt' => 1]);
        foreach ($this->members as $member) {
            foreach ((new matrix($this->assign))->get_latest_rows($member->id) as $row) {
                $this->assertSame(['report.txt'], matrix::decode_files($row), $member->firstname);
                $this->assertArrayHasKey('report.txt', matrix::decode_hashes($row), $member->firstname);
            }
        }
        $this->submit($this->members[1], 'report.txt');
        $this->setUser($this->teacher);
        $this->mark($this->members[1], [1, 1], true);
        foreach ($this->members as $member) {
            $this->assertSame([[1, 1], [1, 1]], $this->outcome($member), $member->firstname);
            $judgements = api::get_judgements($this->assign->get_course_module()->id, $member->id);
            $this->assertSame(1, $judgements[$this->pcs[1]]['attemptnumber']);
        }
    }

    /**
     * A member who has left the group keeps what they were given.
     */
    public function test_member_leaves(): void {
        $this->build();
        $this->mark($this->members[0], [1, 2], true);
        groups_remove_member($this->group->id, $this->members[2]->id);
        $this->assign = new \assign($this->assign->get_context(), null, null);
        $this->mark($this->members[0], [1, 1], true);
        $this->assertSame([[1, 1], [1, 1]], $this->outcome($this->members[1]));
        $this->assertSame([[1, 1], [2, 0]], $this->outcome($this->members[2]));
        $judgements = api::get_judgements($this->assign->get_course_module()->id, $this->members[2]->id);
        $this->assertSame('missing', $judgements[$this->pcs[0]]['files'][0]['state']);
    }
}
