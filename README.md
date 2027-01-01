# PC matrix (assignfeedback_pcmatrix)

Assignment feedback plugin. In the grader, the assessor records **Met / Not yet / Not assessed** for each competency linked to the activity (normally the unit's performance criteria). For each one they pick the submitted file(s) that show it and add a comment.

## When evidence is written
- **No marking workflow** (the usual setup for RPL): evidence is written when the assessor saves.
- **Marking workflow on**: judgements are saved in the matrix, but no competency evidence is written until the learner's workflow state is set to **Released**. That covers the grader, quick grading and bulk "Set marking workflow state". Changes made in moderation before release only produce the final result. The grader shows a notice and the number of changes waiting.
- If a result goes back to an earlier workflow state after release, further changes wait for the next release. Evidence already written stays.

## What gets written
- Competency evidence (log only, never a rating) is written **only when a PC becomes Met**, and the assessor who made the judgement is recorded as its author. It names the activity and carries the chosen files and the comment, as the assessor.
- If a Met PC's files or comment change, an "updated" evidence entry is added.
- If a Met PC is changed to Not yet, a "withdrawn" entry is added. Evidence is never deleted, so the trail stays append-only.
- Not yet is stored in the plugin's own table (`assignfeedback_pcmatrix`) and doesn't add competency evidence. Evidence Reporter can read that table to show gaps.
- On a new attempt, the previous judgements are carried forward. Evidence is only written for PCs that change.
- The unit-level competent judgement is still made by the assessor on the course competencies page.

## Group assignments
- With **Apply grades and feedback to entire group** set to Yes, every member gets their own judgements, files, comment and competency evidence. Set it to No to judge one learner.
- The files are read from the attempt being marked, so allowing another attempt at the same time keeps them for everyone in the group (fixed in 0.7.1: only the first learner's files were kept).

## Grader layout
- **Left: the evidence viewer.** It uses the grader's review panel, with one tab per submitted file (arrow keys, Home and End work). PDFs and PNG, JPEG, GIF and WebP images display inline through `preview.php`, which only graders can use and only for files in this assignment. Audio and video play inline too (see Recordings below). Other file types get a download link. The viewer fills the panel down to the grader's Save bar. Images open fitted to the panel and have zoom out, zoom in, Fit, 100% and rotate buttons. Ctrl and the mouse wheel (or pinch) also zoom, and you can drag to pan when zoomed in. With the image focused, keys work too: + and - zoom, 0 fits, 1 is actual size, R rotates. PDFs use the browser's own viewer and its zoom.
- **Right: the matrix.** If the learner has mapped evidence, a blue **Claimed for [file]** section at the top shows the PCs they claimed for the selected file. A "Show criteria claimed for" list (All claimed criteria, or one file) does the same without the viewer. Everything else sits in **All other criteria**, a collapsible section with a search box, grouped by element.
- Tiles only move when the assessor picks a file. Each change is announced to screen readers, and values typed into a tile are kept.
- Annotate PDF uses the same left panel. If it's switched on for the assignment, it keeps the panel and the matrix works without the viewer. Switch Annotate PDF off on RPL assignments to use the viewer.

## Where the wording comes from
The matrix, the results shown with the feedback and the rebuild list show each competency's **description**, not its title (Moodle's *Short name*), because long titles are often cut off with "…". When you build a framework, put the full wording in the description, and keep the title the same apart from being cut off if it's too long.
- If the description leaves out the number at the start of the title ("1.2", "PE1"), it's added.
- With no description, the title is shown. Units (the top level) keep their title unless it's cut off.
- Sub-points: a sub-point's description can give its parent's wording in brackets at the end, such as "KE3.1: mental health (issues affecting client groups, including)". It's left out under the parent's heading, and shown on its own line where there's no heading.
- In the matrix, a description with lists or several paragraphs keeps its layout, under the title.

## Recordings (interviews, demonstrations)
- **Playback in the viewer.** Audio and video files play in the left panel with the browser's player, plus Back 10s, Forward 10s and a speed setting (0.75× to 2×, kept between files). They stream in parts, so long recordings start straight away and can jump anywhere. If the browser can't play a format, the viewer says so and offers the download. MP4 (H.264), WebM, MP3, M4A and WAV play in current browsers; some phone formats (HEVC .mov) may not.
- **Times jump to the point.** A time such as `12:30` or `1:02:45` in a learner's note becomes a ▶ button that plays the recording from there. A note about one file uses that file. `interview.mp3 12:30` or `[interview.mp3 12:30]` names the recording. Otherwise it's the only recording in the submission, or the one that's open. Times next to PDFs or images stay as text, and clock times like 3:30pm aren't picked up.
- **Insert time.** Each PC's comment box has an **Insert time** button while a recording is open. It adds the current time, for example `[12:30]`, or `[interview.mp3 12:30]` when there's more than one recording. Times in a comment are listed under it as ▶ buttons, so the assessor (and a validator later) can jump back to the evidence.
- **Links.** `api::grader_url()` takes a time in seconds (`pcmtime`), which cues the recording at that point when the grader opens. Browsers don't allow playing with sound until someone clicks, so it's ready to play rather than playing.
- **Interviews the assessor records** can go into the learner's submission: with "Edit submission" on the learner's behalf (`mod/assign:editothersubmission`), upload the recording to their RPL evidence, so it sits with the rest of the evidence and gets mapped and fingerprinted the same way. Check the site's maximum upload size; audio-only or compressed video is usually enough for an interview.

## Grade suggestion (scales)
If the assignment is graded on a scale and "Suggest the grade from PC results" is on (the default), the matrix shows a suggested grade with a **Use this grade** button. It warns if the chosen grade doesn't match the PC results. Scale items are read by position: lowest = no linked PC Met, highest = every linked PC Met, anything between = some Met. For example: No evidence accepted, Partially sufficient, Evidence sufficient. With a two-item scale (Not yet satisfactory, Satisfactory), the higher item needs every PC Met. It's a check, not a rule: the assessor always chooses the grade.

## File fingerprints
When a judgement is saved, the content hash of each chosen file is stored with it. This records exactly which version of the file was judged. The evidence note shows a short form, for example `resume.pdf (#3fa9c01b2e)`. Judgements saved before 0.5.0 keep working without one.

## Rebuilding evidence after a restore
Moodle deletes an activity's competency evidence when the activity is deleted, and evidence isn't part of activity backups. If an assignment comes back from the recycle bin, its PC judgements return but the evidence doesn't.

**Rebuild competency evidence** (in the grading action menu on View all submissions) lists every Met judgement that's missing its evidence, then rewrites it on confirmation.
- Each entry is labelled as rebuilt. It keeps the original assessor as author, includes the files (with fingerprints) and comment, and notes the original judgement date and who rebuilt it.
- Judgements with unreleased changes are left for the normal release to record.
- Earlier "updated" and "withdrawn" entries can't be recovered.
- Each rebuild is logged as an event.

Capability: `assignfeedback/pcmatrix:rebuildevidence` (managers by default). People with that capability also see a notice in the grader when the current learner has judgements missing their evidence.

## Links for Evidence Reporter
`\assignfeedback_pcmatrix\api::get_judgements($cmid, $userid)` returns the latest judgement per PC: status, comment, assessor, date, attempt, and whether it has been recorded as evidence yet. It also returns each file with its state (`current`, `changed` since judged, or `missing`), a grader link and a download link. `api::grader_url()` builds a link that opens the grader on the learner, selects the file (`pcmfile`, with `pcmhash` to check the version), highlights the PC (`pcmpc`) and, for a recording, cues it at a time (`pcmtime`, seconds). If the file has changed or gone, the grader shows a notice. The link applies only on first load, and only for the learner it names.

## Learner claims
If the RPL evidence submission plugin has learner mapping switched on, each tile shows what the learner claimed. The files come first, then the learner's notes on a new line. A note is labelled with its file name only when the learner claimed more than one file. or "Not claimed by the learner". For any criterion not judged yet, the evidence picker starts with the claimed files. The assessor still sets every result.

## Set up the activity
1. Link the unit's PCs to the assignment.
2. Set each link's rule to **Do nothing**. Otherwise completion attaches evidence to every PC. The matrix shows a warning if any linked PC still has an automatic rule.
3. Enable "PC matrix" under Feedback types.

Works with any file-based submission plugin, including RPL evidence (assignsubmission_rplevidence).

## Install
Unzip to `mod/assign/feedback/pcmatrix` (in Moodle 5.1: `public/mod/assign/feedback/pcmatrix`) and visit Site administration > Notifications.

Requires Moodle 5.1. Alpha: not yet tested on a live site.
