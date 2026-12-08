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
 * English strings for the PC matrix feedback plugin.
 *
 * @package    assignfeedback_pcmatrix
 * @copyright  2026 Daniel Maloney
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['autooutcomewarning'] = '{$a} linked competencies on this activity also attach evidence (or complete the competency) automatically when the activity is completed. That records evidence against every linked PC, including the ones marked Not yet here. For RPL and other partly-met tasks, set the activity\'s competency rule to "Do nothing".';
$string['carriedforward'] = 'Judgements from the previous attempt are shown. Saving records them against this attempt; evidence is only written for PCs that change.';
$string['claimheading'] = 'Learner claims:';
$string['claimnofiles'] = 'no files (note only)';
$string['claimnone'] = 'Not claimed by the learner';
$string['comment'] = 'Assessor comment';
$string['competenciesdisabled'] = 'Competencies are disabled on this site, so the PC matrix is not available.';
$string['criterion'] = 'Criterion';
$string['default'] = 'Enabled by default';
$string['default_help'] = 'If set, the PC matrix is enabled by default for new assignments.';
$string['enabled'] = 'PC matrix';
$string['enabled_help'] = 'If enabled, the assessor records Met or Not yet for each competency linked to this activity, picks the submitted files that show it and adds a comment. Competency evidence is written only for PCs marked Met. Link the activity\'s competencies first, and set their rule to "Do nothing" so completion does not attach evidence to every PC.';
$string['eventevidencerebuilt'] = 'Competency evidence rebuilt';
$string['evidence_met'] = 'Met in the assessment \'{$a}\' (PC matrix)';
$string['evidence_rebuilt'] = 'Met in the assessment \'{$a}\' (PC matrix, rebuilt from the saved judgement)';
$string['evidence_updated'] = 'Met judgement updated in the assessment \'{$a}\' (PC matrix)';
$string['evidence_withdrawn'] = 'Met judgement withdrawn in the assessment \'{$a}\' (PC matrix)';
$string['evidencefiles'] = 'Evidence';
$string['evidencenotecomment'] = 'Assessor comment: {$a}';
$string['evidencenotefiles'] = 'Evidence files: {$a}';
$string['linkchanged'] = '{name} has changed since it was judged. You are seeing the version in the submission now.';
$string['linkfocus'] = 'Showing {name}';
$string['linkmissing'] = 'The file that was judged ({name}) is no longer in this submission.';
$string['mismatch'] = 'The grade doesn\'t match the PC results: {reason}';
$string['nocompetencies'] = 'No competencies are linked to this activity. Link the unit\'s performance criteria to the activity to use the PC matrix.';
$string['nofilesselected'] = 'No files selected';
$string['pcmatrix:rebuildevidence'] = 'Rebuild competency evidence from PC matrix judgements';
$string['pendingcount'] = '{$a} PC changes are waiting to be recorded.';
$string['pluginname'] = 'PC matrix';
$string['previewnotallowed'] = 'You can\'t preview this file.';
$string['privacy:metadata:assessorid'] = 'The assessor who made the judgement.';
$string['privacy:metadata:assignment'] = 'The assignment ID.';
$string['privacy:metadata:comment'] = 'The assessor\'s comment for the criterion.';
$string['privacy:metadata:competencyid'] = 'The competency (performance criterion) judged.';
$string['privacy:metadata:competencysummary'] = 'Competency evidence is written to the competency subsystem when a criterion is marked Met, updated or withdrawn.';
$string['privacy:metadata:files'] = 'The submitted files chosen as evidence.';
$string['privacy:metadata:grade'] = 'The grade (attempt) the judgement belongs to.';
$string['privacy:metadata:status'] = 'Met, Not yet, or not assessed.';
$string['privacy:metadata:tablesummary'] = 'Stores the assessor\'s judgement for each linked competency, per learner and attempt.';
$string['privacy:metadata:timemodified'] = 'When the judgement was last changed.';
$string['privacy:metadata:userid'] = 'The learner being assessed.';
$string['privacy:path'] = 'PC matrix';
$string['reasonallmet'] = 'every linked PC is Met.';
$string['reasonnonemet'] = 'no linked PC is Met.';
$string['reasonnotallmet'] = '{count} linked PCs are not Met yet.';
$string['rebuildaction'] = 'Rebuild competency evidence';
$string['rebuildback'] = 'Back to submissions';
$string['rebuildconfirm'] = 'Rebuild {$a} evidence entries';
$string['rebuildcountmissing'] = '{$a} Met judgements have no evidence and can be rebuilt.';
$string['rebuildcountpending'] = '{$a} Met judgements have no evidence but have unreleased changes. They will be recorded when the result is released.';
$string['rebuildcountpresent'] = '{$a} Met judgements still have their evidence.';
$string['rebuilddone'] = '{$a} competency evidence entries rebuilt.';
$string['rebuildintro'] = 'Moodle deletes competency evidence when an activity is deleted, and evidence is not part of activity backups. If this assignment was restored (for example from the recycle bin), the PC judgements came back but their evidence did not. This page rewrites evidence for every Met judgement that is missing it.';
$string['rebuildjudgedby'] = 'Judged by';
$string['rebuildlearner'] = 'Learner';
$string['rebuildnote'] = 'Rebuilt from the saved judgement made on {$a->date} by {$a->assessor}. Rebuilt on {$a->rebuilton} by {$a->rebuiltby}.';
$string['rebuildnothing'] = 'Nothing to rebuild: every Met judgement in this assignment has its competency evidence.';
$string['rebuildnotice'] = '{$a} Met judgements for this learner have no competency evidence (was the activity restored?).';
$string['rebuildwarning'] = 'Each rebuilt entry is labelled as rebuilt. It keeps the original assessor as its author and notes the original judgement date and who rebuilt it. Earlier "updated" and "withdrawn" entries cannot be recovered. This action is logged.';
$string['result'] = 'Result';
$string['statusmet'] = 'Met';
$string['statusnone'] = 'Not assessed';
$string['statusnotyet'] = 'Not yet';
$string['suggestapply'] = 'Use this grade';
$string['suggestcounts'] = '{met} Met, {notyet} Not yet, {none} not assessed';
$string['suggested'] = 'Suggested grade: {label}';
$string['suggestedmiddle'] = 'Suggested grade: between {low} and {high}';
$string['suggestgrade'] = 'Suggest the grade from PC results';
$string['suggestgrade_help'] = 'For assignments graded on a scale. The grader suggests a grade from the PC matrix and warns when the chosen grade doesn\'t match. Scale items are read by position: the lowest means no linked PC is Met, the highest means every linked PC is Met, and anything between means some are. For example: No evidence accepted, Partially sufficient, Evidence sufficient. With a two-item scale such as Not yet satisfactory, Satisfactory, the higher item needs every PC Met. The assessor always chooses the grade.';
$string['suggestnone'] = 'Mark PCs as Met or Not yet to get a suggested grade.';
$string['summary'] = 'Met {$a->met} · Not yet {$a->notyet} · Not assessed {$a->none}';
$string['ungrouped'] = 'Other criteria';
$string['viewactualsize'] = 'Actual size (100%)';
$string['viewallcriteria'] = 'All criteria ({count})';
$string['viewback'] = 'Back 10 seconds';
$string['viewclaimcount'] = '{count} claimed';
$string['viewclaimedall'] = 'All claimed criteria';
$string['viewclaimedallheading'] = 'All claimed criteria ({count})';
$string['viewclaimedempty'] = 'The learner didn\'t claim any criteria for this file. Use the search below to find criteria it shows.';
$string['viewclaimedfor'] = 'Claimed for {name} ({count})';
$string['viewcommentjumps'] = 'Times in this comment:';
$string['viewdownload'] = 'Download';
$string['viewevidence'] = 'Evidence';
$string['viewfit'] = 'Fit';
$string['viewforward'] = 'Forward 10 seconds';
$string['viewimagetools'] = 'Image controls';
$string['viewinserttime'] = 'Insert time';
$string['viewinserttimelabel'] = 'Insert the recording\'s current time ({time}) into this comment';
$string['viewjumpmissing'] = '{name} isn\'t in this submission.';
$string['viewjumpnomedia'] = 'Open a recording first: {time} jumps in the recording that\'s open.';
$string['viewjumpto'] = 'Play from {time}';
$string['viewjumptofile'] = 'Play {name} from {time}';
$string['viewmediaerror'] = 'This recording can\'t be played in your browser (it may use a format the browser doesn\'t support). Download it to play it.';
$string['viewmediatools'] = 'Playback controls';
$string['viewnofiles'] = 'No files have been submitted.';
$string['viewnopreview'] = 'This file type can\'t be previewed here. Download it to view it.';
$string['viewothers'] = 'All other criteria ({count})';
$string['viewrotateleft'] = 'Rotate left';
$string['viewrotateright'] = 'Rotate right';
$string['viewsearch'] = 'Search criteria';
$string['viewsearchresult'] = '{count} criteria match';
$string['viewshowclaimsfor'] = 'Show criteria claimed for';
$string['viewspeed'] = 'Playback speed';
$string['viewzoomin'] = 'Zoom in';
$string['viewzoomout'] = 'Zoom out';
$string['waitingforrelease'] = 'This assignment uses marking workflow. Competency evidence for PCs marked Met is recorded when this learner\'s result is set to Released.';
