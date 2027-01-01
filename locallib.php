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
 * PC matrix feedback plugin.
 *
 * In the grader, the assessor marks each competency linked to the activity
 * (typically performance criteria) as Met or Not yet, picks the submitted
 * file(s) that show it and adds a comment. Competency evidence is written only
 * for PCs marked Met.
 *
 * @package    assignfeedback_pcmatrix
 * @copyright  2026 Daniel Maloney
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use assignfeedback_pcmatrix\local\matrix;
use assignfeedback_pcmatrix\local\wording;

defined('MOODLE_INTERNAL') || die();

/**
 * Library class for the PC matrix feedback plugin.
 *
 * @package    assignfeedback_pcmatrix
 * @copyright  2026 Daniel Maloney
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class assign_feedback_pcmatrix extends assign_feedback_plugin {
    /** @var string Component name. */
    const COMPONENT = 'assignfeedback_pcmatrix';

    /** @var matrix|null Cached matrix helper. */
    protected $matrix = null;

    /** @var array Latest saved rows per learner, for validating file choices. */
    protected $latestcache = [];

    /**
     * Plugin name.
     *
     * @return string
     */
    public function get_name() {
        return get_string('pluginname', self::COMPONENT);
    }

    /**
     * Matrix helper.
     *
     * @return matrix
     */
    protected function matrix(): matrix {
        if ($this->matrix === null) {
            $this->matrix = new matrix($this->assignment);
        }
        return $this->matrix;
    }

    /**
     * Status options for the select.
     *
     * @return array
     */
    protected function status_options(): array {
        return [
            matrix::STATUS_NONE => get_string('statusnone', self::COMPONENT),
            matrix::STATUS_MET => get_string('statusmet', self::COMPONENT),
            matrix::STATUS_NOTYET => get_string('statusnotyet', self::COMPONENT),
        ];
    }

    /**
     * Assignment settings.
     *
     * @param MoodleQuickForm $mform
     * @return void
     */
    public function get_settings(MoodleQuickForm $mform) {
        $value = $this->assignment->has_instance() ? $this->get_config('suggestgrade') : false;
        $mform->addElement('selectyesno', 'assignfeedback_pcmatrix_suggestgrade', get_string('suggestgrade', self::COMPONENT));
        $mform->addHelpButton('assignfeedback_pcmatrix_suggestgrade', 'suggestgrade', self::COMPONENT);
        $mform->setDefault('assignfeedback_pcmatrix_suggestgrade', $value === false ? 1 : (int) $value);
        $mform->hideIf('assignfeedback_pcmatrix_suggestgrade', 'assignfeedback_pcmatrix_enabled', 'notchecked');
    }

    /**
     * Save assignment settings.
     *
     * @param stdClass $data
     * @return bool
     */
    public function save_settings(stdClass $data) {
        $this->set_config('suggestgrade', empty($data->assignfeedback_pcmatrix_suggestgrade) ? 0 : 1);
        return true;
    }

    /**
     * Grade suggestion settings for the grader: only for scales, and only when switched on.
     *
     * Scale items are read by position, lowest first: the lowest item means no linked PC
     * was met, the highest means all were met, anything between means some were.
     *
     * @return array|null ['n' => int, 'labels' => [value => label]]
     */
    protected function get_suggestion_config(): ?array {
        global $DB;
        if ($this->get_config('suggestgrade') === '0' || $this->get_config('suggestgrade') === 0) {
            return null;
        }
        $grade = (int) $this->assignment->get_instance()->grade;
        if ($grade >= 0) {
            return null;
        }
        $scale = $DB->get_field('scale', 'scale', ['id' => -$grade]);
        if (!$scale) {
            return null;
        }
        $items = array_values(array_filter(array_map('trim', explode(',', $scale)), 'strlen'));
        if (count($items) < 2) {
            return null;
        }
        $labels = [];
        foreach ($items as $index => $item) {
            $labels[$index + 1] = format_string($item, true, ['context' => $this->assignment->get_context()]);
        }
        return ['n' => count($items), 'labels' => $labels];
    }

    /**
     * The learner's (or their group's) submission for the attempt being marked.
     *
     * Not simply the latest one: when marking a group and allowing another attempt, Moodle opens the new, empty
     * attempt after the first member is saved, while the other members are still being saved.
     *
     * @param int $userid
     * @param int $attemptnumber -1 for the latest
     * @return stdClass|false
     */
    protected function get_attempt_submission(int $userid, int $attemptnumber) {
        return $this->assignment->get_instance()->teamsubmission
            ? $this->assignment->get_group_submission($userid, 0, false, $attemptnumber)
            : $this->assignment->get_user_submission($userid, false, $attemptnumber);
    }

    /**
     * Files in the learner's submission for an attempt, from every enabled submission plugin.
     *
     * @param int $userid
     * @param int $attemptnumber -1 for the latest
     * @return stored_file[] keyed by label (the file path without the leading slash), sorted
     */
    protected function get_submission_files(int $userid, int $attemptnumber): array {
        global $DB;
        $submission = $this->get_attempt_submission($userid, $attemptnumber);
        if (!$submission) {
            return [];
        }
        $user = $DB->get_record('user', ['id' => $userid]);
        $files = [];
        foreach ($this->assignment->get_submission_plugins() as $plugin) {
            if (!$plugin->is_enabled() || !$plugin->is_visible() || $plugin->is_empty($submission)) {
                continue;
            }
            foreach ($plugin->get_files($submission, $user) as $file) {
                if ($file instanceof stored_file) {
                    $files[ltrim($file->get_filepath() . $file->get_filename(), '/')] = $file;
                }
            }
        }
        ksort($files, SORT_NATURAL | SORT_FLAG_CASE);
        return $files;
    }

    /**
     * Files in the learner's submission for an attempt, as autocomplete options.
     *
     * @param int $userid
     * @param int $attemptnumber -1 for the latest
     * @return string[] value => label (both the file path)
     */
    protected function get_submission_file_options(int $userid, int $attemptnumber): array {
        $labels = array_keys($this->get_submission_files($userid, $attemptnumber));
        return $labels ? array_combine($labels, $labels) : [];
    }

    /**
     * Should the evidence viewer use the grader's left-hand review panel?
     * Annotate PDF uses the same panel, so it takes priority when it is switched on.
     *
     * @return bool
     */
    protected function use_review_panel(): bool {
        $editpdf = $this->assignment->get_feedback_plugin_by_type('editpdf');
        return !($editpdf && $editpdf->is_enabled() && $editpdf->is_visible());
    }

    /**
     * Grader supports the review panel (the evidence viewer), unless Annotate PDF has it.
     *
     * @return bool
     */
    public function supports_review_panel() {
        return $this->use_review_panel();
    }

    /**
     * Data for the evidence viewer and the claimed-for-this-file view.
     *
     * @param stored_file[] $files keyed by label
     * @param array|null $claims per competency, from get_learner_claims()
     * @param int $userid The learner being graded (deep links only apply to them).
     * @return array
     */
    protected function get_viewer_config(array $files, ?array $claims, int $userid): array {
        $cmid = $this->assignment->get_course_module()->id;
        $byfile = [];
        $allclaimed = [];
        foreach ((array) $claims as $competencyid => $entry) {
            foreach ($entry['files'] as $label) {
                $byfile[$label][] = (int) $competencyid;
            }
            if (!empty($entry['files'])) {
                $allclaimed[] = (int) $competencyid;
            }
        }
        $fileconfig = [];
        foreach ($files as $label => $file) {
            $mimetype = (string) $file->get_mimetype();
            $type = 'none';
            if ($mimetype === 'application/pdf') {
                $type = 'pdf';
            } else if (in_array($mimetype, ['image/png', 'image/jpeg', 'image/gif', 'image/webp'], true)) {
                $type = 'image';
            } else if ($media = matrix::media_type($mimetype)) {
                $type = $media;
            }
            $fileconfig[] = [
                'key' => $label,
                'name' => $label,
                'type' => $type,
                'preview' => (new moodle_url('/mod/assign/feedback/pcmatrix/preview.php',
                    ['id' => $cmid, 'fileid' => $file->get_id()]))->out(false),
                'download' => moodle_url::make_pluginfile_url($file->get_contextid(), $file->get_component(),
                    $file->get_filearea(), $file->get_itemid(), $file->get_filepath(), $file->get_filename(), true)->out(false),
                'count' => count($byfile[$label] ?? []),
                'hash' => $file->get_contenthash(),
            ];
        }
        return [
            'userid' => $userid,
            'suggest' => $this->get_suggestion_config(),
            'files' => $fileconfig,
            'claims' => (object) $byfile,
            'allclaimed' => $allclaimed,
            'hasclaims' => $claims !== null && !empty($allclaimed),
            'strings' => [
                'claimedall' => get_string('viewclaimedall', self::COMPONENT),
                'claimedallheading' => get_string('viewclaimedallheading', self::COMPONENT),
                'claimedfor' => get_string('viewclaimedfor', self::COMPONENT),
                'others' => get_string('viewothers', self::COMPONENT),
                'allcriteria' => get_string('viewallcriteria', self::COMPONENT),
                'searchresult' => get_string('viewsearchresult', self::COMPONENT),
                'download' => get_string('viewdownload', self::COMPONENT),
                'nopreview' => get_string('viewnopreview', self::COMPONENT),
                'nofiles' => get_string('viewnofiles', self::COMPONENT),
                'evidence' => get_string('viewevidence', self::COMPONENT),
                'claimcount' => get_string('viewclaimcount', self::COMPONENT),
                'linkchanged' => get_string('linkchanged', self::COMPONENT),
                'linkmissing' => get_string('linkmissing', self::COMPONENT),
                'linkfocus' => get_string('linkfocus', self::COMPONENT),
                'suggested' => get_string('suggested', self::COMPONENT),
                'suggestedmiddle' => get_string('suggestedmiddle', self::COMPONENT),
                'suggestcounts' => get_string('suggestcounts', self::COMPONENT),
                'suggestapply' => get_string('suggestapply', self::COMPONENT),
                'suggestnone' => get_string('suggestnone', self::COMPONENT),
                'mismatch' => get_string('mismatch', self::COMPONENT),
                'reasonallmet' => get_string('reasonallmet', self::COMPONENT),
                'reasonnonemet' => get_string('reasonnonemet', self::COMPONENT),
                'reasonnotallmet' => get_string('reasonnotallmet', self::COMPONENT),
                'imagetools' => get_string('viewimagetools', self::COMPONENT),
                'zoomin' => get_string('viewzoomin', self::COMPONENT),
                'zoomout' => get_string('viewzoomout', self::COMPONENT),
                'fit' => get_string('viewfit', self::COMPONENT),
                'actualsize' => get_string('viewactualsize', self::COMPONENT),
                'rotateleft' => get_string('viewrotateleft', self::COMPONENT),
                'rotateright' => get_string('viewrotateright', self::COMPONENT),
                'mediatools' => get_string('viewmediatools', self::COMPONENT),
                'back' => get_string('viewback', self::COMPONENT),
                'forward' => get_string('viewforward', self::COMPONENT),
                'speed' => get_string('viewspeed', self::COMPONENT),
                'mediaerror' => get_string('viewmediaerror', self::COMPONENT),
                'jumpto' => get_string('viewjumpto', self::COMPONENT),
                'jumptofile' => get_string('viewjumptofile', self::COMPONENT),
                'jumpmissing' => get_string('viewjumpmissing', self::COMPONENT),
                'jumpnomedia' => get_string('viewjumpnomedia', self::COMPONENT),
                'inserttime' => get_string('viewinserttime', self::COMPONENT),
                'inserttimelabel' => get_string('viewinserttimelabel', self::COMPONENT),
                'commentjumps' => get_string('viewcommentjumps', self::COMPONENT),
            ],
        ];
    }

    /**
     * A competency's ID number and full wording (from its description), shown on its own: for a sub-point, its parent's
     * wording goes on a line below.
     *
     * @param \core_competency\competency $competency
     * @return string HTML
     */
    protected function competency_label($competency): string {
        $parts = wording::parts($competency->to_record(), $this->assignment->get_context());
        return $this->with_idnumber($competency, $parts->main) .
            ($parts->parent === '' ? '' : html_writer::div(s($parts->parent), 'small text-muted'));
    }

    /**
     * Put a competency's ID number in front of its wording, unless it's already there.
     *
     * @param \core_competency\competency $competency
     * @param string $text Plain text
     * @return string HTML
     */
    protected function with_idnumber($competency, string $text): string {
        $idnumber = (string) $competency->get('idnumber');
        return s($idnumber === '' || str_starts_with($text, $idnumber) ? $text : $idnumber . ' ' . $text);
    }

    /**
     * Group linked competencies by their parent (the unit element), keeping the linked order.
     * Each group starts a new row of tiles.
     *
     * @param \core_competency\competency[] $competencies
     * @return array[] each ['label' => string, 'competencies' => competency[]]
     */
    protected function group_by_element(array $competencies): array {
        $groups = [];
        $parents = [];
        foreach ($competencies as $competencyid => $competency) {
            $parentid = (int) $competency->get('parentid');
            if (!isset($groups[$parentid])) {
                $label = get_string('ungrouped', self::COMPONENT);
                if ($parentid) {
                    if (!isset($parents[$parentid])) {
                        $parents[$parentid] = \core_competency\competency::get_record(['id' => $parentid]);
                    }
                    if ($parents[$parentid]) {
                        // Without the list of its sub-points, which follow.
                        $label = $this->with_idnumber($parents[$parentid],
                            wording::parts($parents[$parentid]->to_record(), $this->assignment->get_context())->lead);
                    }
                }
                $groups[$parentid] = ['label' => $label, 'competencies' => []];
            }
            $groups[$parentid]['competencies'][$competencyid] = $competency;
        }
        return array_values($groups);
    }

    /**
     * The criterion at the top of a tile: its full wording once, or its title above the description when the description
     * has lists or several paragraphs.
     *
     * @param \core_competency\competency $competency
     * @return string HTML
     */
    protected function competency_heading($competency): string {
        $context = $this->assignment->get_context();
        if (!wording::has_layout($competency->to_record())) {
            $parts = wording::parts($competency->to_record(), $context);
            // The parent's wording is hidden under its own heading, and shows when the tile moves to the claimed criteria.
            return html_writer::div($this->with_idnumber($competency, $parts->lead), 'pcm-tile-title') .
                ($parts->parent === '' ? '' : html_writer::div(s($parts->parent), 'pcm-tile-desc pcm-tile-parent')) .
                ($parts->points ? html_writer::div(html_writer::alist(array_map('s', $parts->points)), 'pcm-tile-desc') : '');
        }
        $title = format_string($competency->get('shortname'), true, ['context' => $context, 'escape' => false]);
        return html_writer::div($this->with_idnumber($competency, $title), 'pcm-tile-title') .
            html_writer::div(format_text($competency->get('description'), $competency->get('descriptionformat'),
                ['context' => $context]), 'pcm-tile-desc');
    }

    /**
     * The learner's evidence claims from the RPL evidence submission plugin, per criterion.
     *
     * @param int $userid
     * @param int $attemptnumber -1 for the latest
     * @return array|null [competencyid => ['files' => string[], 'notes' => string[]]], or null when mapping isn't in use
     */
    protected function get_learner_claims(int $userid, int $attemptnumber): ?array {
        if (!class_exists('\\assignsubmission_rplevidence\\local\\claims')) {
            return null;
        }
        $plugin = $this->assignment->get_submission_plugin_by_type('rplevidence');
        if (!$plugin || !$plugin->is_enabled() || !method_exists($plugin, 'get_mapping_status')
                || $plugin->get_mapping() === \assignsubmission_rplevidence\local\claims::MAPPING_OFF) {
            return null;
        }
        $submission = $this->get_attempt_submission($userid, $attemptnumber);
        if (!$submission) {
            return [];
        }
        $status = $plugin->get_mapping_status($submission);
        return \assignsubmission_rplevidence\local\claims::by_competency($status['claims'], $status['filenames']);
    }

    /**
     * Claim box for a tile.
     *
     * @param array|null $claims
     * @param int $competencyid
     * @return string
     */
    protected function render_claim(?array $claims, int $competencyid): string {
        if ($claims === null) {
            return '';
        }
        $entry = $claims[$competencyid] ?? null;
        if (!$entry || (empty($entry['files']) && empty($entry['notes']))) {
            return html_writer::div(get_string('claimnone', self::COMPONENT), 'pcm-claim pcm-claim-none');
        }
        $out = html_writer::div(html_writer::tag('strong', get_string('claimheading', self::COMPONENT)) . ' ' .
            ($entry['files'] ? implode(', ', array_map('s', $entry['files'])) : get_string('claimnofiles', self::COMPONENT)),
            'pcm-claim-files');

        // Notes start on their own line. A file's name is only repeated when the learner claimed
        // more than one file, so each note still says which file it is about.
        // Each note says which file it's about (data-pcm-notefile), so a time in it (12:30) can jump in that
        // recording. A note about the PC as a whole, or with only one file claimed, uses the claimed file.
        $notes = [];
        $onlyfile = count($entry['files']) === 1 ? (string) reset($entry['files']) : '';
        if (!empty($entry['pcnote'])) {
            $notes[] = [s($entry['pcnote']), $onlyfile];
        }
        $filenotes = $entry['filenotes'] ?? [];
        foreach ($filenotes as $filename => $note) {
            $notes[] = [count($entry['files']) > 1
                ? html_writer::span(s($filename), 'pcm-claim-notefile') . ' ' . s($note)
                : s($note), (string) $filename];
        }
        if (!isset($entry['filenotes']) && !empty($entry['notes'])) {
            // Older RPL evidence versions only provide labelled notes.
            $notes = array_map(fn($note) => [s($note), $onlyfile], $entry['notes']);
        }
        if (count($notes) === 1) {
            $out .= html_writer::div($notes[0][0], 'pcm-claim-note', ['data-pcm-notefile' => $notes[0][1]]);
        } else if ($notes) {
            $items = '';
            foreach ($notes as [$html, $filename]) {
                $items .= html_writer::tag('li', $html, ['data-pcm-notefile' => $filename]);
            }
            $out .= html_writer::tag('ul', $items, ['class' => 'pcm-claim-notes']);
        }
        return html_writer::div($out, 'pcm-claim');
    }

    /**
     * Grading form elements.
     *
     * @param stdClass|null $grade
     * @param MoodleQuickForm $mform
     * @param stdClass $data
     * @param int $userid
     * @return bool
     */
    public function get_form_elements_for_user($grade, MoodleQuickForm $mform, stdClass $data, $userid) {
        global $PAGE;
        $competencies = $this->matrix()->get_competencies();

        $mform->addElement('static', 'pcm_heading', '', html_writer::tag('h4', $this->get_name(), ['class' => 'mt-3']));

        if (!\core_competency\api::is_enabled()) {
            $mform->addElement('static', 'pcm_disabled', '', get_string('competenciesdisabled', self::COMPONENT));
            return true;
        }
        if (empty($competencies)) {
            $mform->addElement('static', 'pcm_none', '', get_string('nocompetencies', self::COMPONENT));
            return true;
        }

        if ($auto = $this->matrix()->count_auto_outcomes()) {
            $mform->addElement('static', 'pcm_autowarning', '',
                html_writer::div(get_string('autooutcomewarning', self::COMPONENT, $auto), 'alert alert-warning'));
        }

        if (!$this->matrix()->is_released((int) $userid)) {
            $pending = count($this->matrix()->get_pending((int) $userid));
            $message = get_string('waitingforrelease', self::COMPONENT);
            if ($pending) {
                $message .= ' ' . get_string('pendingcount', self::COMPONENT, $pending);
            }
            $mform->addElement('static', 'pcm_waiting', '', html_writer::div($message, 'alert alert-info'));
        }

        if ($this->can_rebuild()) {
            $plan = $this->matrix()->get_rebuild_plan((int) $userid);
            if ($plan['rebuild']) {
                $mform->addElement('static', 'pcm_rebuildnotice', '', html_writer::div(
                    get_string('rebuildnotice', self::COMPONENT, count($plan['rebuild'])) . ' ' .
                    html_writer::link($this->rebuild_url(), get_string('rebuildaction', self::COMPONENT)),
                    'alert alert-warning'));
            }
        }

        $attemptnumber = $grade ? (int) $grade->attemptnumber : -1;
        $fileoptions = $this->get_submission_file_options((int) $userid, $attemptnumber);
        $rows = $grade ? $this->matrix()->get_rows_for_form((int) $grade->id, (int) $userid)
            : $this->matrix()->get_latest_rows((int) $userid);
        if ($grade && !$this->matrix()->get_rows_for_grade((int) $grade->id) && $rows) {
            $mform->addElement('static', 'pcm_carried', '',
                html_writer::div(get_string('carriedforward', self::COMPONENT), 'small text-muted'));
        }

        $claims = $this->get_learner_claims((int) $userid, $attemptnumber);

        $statusdefaults = $filedefaults = $commentdefaults = [];
        foreach ($competencies as $competencyid => $competency) {
            $row = $rows[$competencyid] ?? null;
            $statusdefaults[$competencyid] = $row ? (int) $row->status : matrix::STATUS_NONE;
            // Keep saved file choices even if the file has since been renamed or removed.
            $saved = matrix::decode_files($row);
            foreach ($saved as $label) {
                if (!isset($fileoptions[$label])) {
                    $fileoptions[$label] = $label;
                }
            }
            // No judgement yet: start from the files the learner claimed for this criterion.
            if (!$row && !empty($claims[$competencyid]['files'])) {
                $saved = array_values(array_intersect($claims[$competencyid]['files'], array_keys($fileoptions)));
            }
            $filedefaults[$competencyid] = $saved;
            $commentdefaults[$competencyid] = $row ? (string) $row->comment : '';
        }

        $files = $this->get_submission_files((int) $userid, $attemptnumber);
        $config = $this->get_viewer_config($files, $claims, (int) $userid);
        $rootid = html_writer::random_id('pcmatrix');
        $hasclaims = $config['hasclaims'];
        $total = count($competencies);
        $claimedcount = count(array_intersect($config['allclaimed'], array_keys($competencies)));
        $fill = function(string $template, array $values): string {
            return str_replace(array_map(function($k) {
                return '{' . $k . '}';
            }, array_keys($values)), array_values($values), $template);
        };

        $mform->addElement('html', html_writer::start_div('assignfeedback_pcmatrix-tiles', [
            'id' => $rootid,
            'data-region' => 'pcm-root',
            'data-config' => json_encode($config),
        ]) . html_writer::div('', 'visually-hidden sr-only', ['data-region' => 'pcm-live', 'aria-live' => 'polite']) .
            html_writer::div('', 'pcm-notice', ['data-region' => 'pcm-notice', 'role' => 'status', 'hidden' => 'hidden']) .
            html_writer::div('', 'pcm-suggest', ['data-region' => 'pcm-suggest', 'hidden' => 'hidden']));

        // File filter: which claims to show at the top. Kept in step with the evidence viewer.
        if ($hasclaims) {
            $options = html_writer::tag('option', s($config['strings']['claimedall']), ['value' => '']);
            foreach ($config['files'] as $file) {
                $options .= html_writer::tag('option', s($file['name']) . ' (' . $file['count'] . ')', ['value' => $file['key']]);
            }
            $selectid = $rootid . '-file';
            $mform->addElement('html', html_writer::div(
                html_writer::label(get_string('viewshowclaimsfor', self::COMPONENT), $selectid, false,
                    ['class' => 'pcm-filter-label']) .
                html_writer::tag('select', $options, ['id' => $selectid, 'class' => 'form-select custom-select pcm-filter',
                    'data-region' => 'pcm-file-select']),
                'pcm-filter-row'));

            $mform->addElement('html', html_writer::start_tag('section', ['class' => 'pcm-claimed', 'data-region' => 'pcm-claimed',
                    'aria-labelledby' => $rootid . '-claimedheading']) .
                html_writer::tag('h5', s($fill($config['strings']['claimedallheading'], ['count' => $claimedcount])),
                    ['class' => 'pcm-claimed-title',
                    'id' => $rootid . '-claimedheading', 'data-region' => 'pcm-claimed-heading']) .
                html_writer::div(get_string('viewclaimedempty', self::COMPONENT), 'pcm-claimed-empty',
                    ['data-region' => 'pcm-claimed-empty', 'hidden' => 'hidden']) .
                html_writer::div('', 'pcm-grid', ['data-region' => 'pcm-claimed-grid']) .
                html_writer::end_tag('section'));
        }

        // Everything else, grouped by element. Folded away when the learner has made claims.
        $othersattrs = ['class' => 'pcm-others', 'data-region' => 'pcm-others'];
        if (!$hasclaims) {
            $othersattrs['open'] = 'open';
        }
        $searchid = $rootid . '-search';
        $mform->addElement('html', html_writer::start_tag('details', $othersattrs) .
            html_writer::tag('summary', s($hasclaims
                    ? $fill($config['strings']['others'], ['count' => $total - $claimedcount])
                    : $fill($config['strings']['allcriteria'], ['count' => $total])),
                ['data-region' => 'pcm-others-summary']) .
            html_writer::div(
                html_writer::label(get_string('viewsearch', self::COMPONENT), $searchid, false, ['class' => 'pcm-filter-label']) .
                html_writer::empty_tag('input', ['type' => 'search', 'id' => $searchid, 'class' => 'form-control pcm-search',
                    'data-region' => 'pcm-search', 'autocomplete' => 'off']),
                'pcm-search-row'));

        $accent = 0;
        foreach ($this->group_by_element($competencies) as $group) {
            $accent = ($accent % 4) + 1;
            $mform->addElement('html', html_writer::start_tag('section', ['class' => 'pcm-group pcm-accent-' . $accent,
                    'data-region' => 'pcm-group']) .
                html_writer::tag('h5', $group['label'], ['class' => 'pcm-group-title']) .
                html_writer::start_div('pcm-grid'));

            foreach ($group['competencies'] as $competencyid => $competency) {
                $statusname = 'pcm_status[' . $competencyid . ']';
                $filesname = 'pcm_files[' . $competencyid . ']';
                $commentname = 'pcm_comment[' . $competencyid . ']';
                $searchtext = core_text::strtolower(trim(strip_tags($this->competency_label($competency) . ' ' .
                    $competency->get('description'))));

                // The anchor marks the tile's home, so it can return here after being shown under "claimed".
                $mform->addElement('html', html_writer::span('', '', ['data-pcm-anchor' => $competencyid, 'hidden' => 'hidden']) .
                    html_writer::start_div('pcm-tile', ['data-pcm-tile' => $competencyid, 'data-search' => $searchtext]) .
                    $this->competency_heading($competency) .
                    $this->render_claim($claims, (int) $competencyid));

                $mform->addElement('select', $statusname, get_string('result', self::COMPONENT), $this->status_options(),
                    ['class' => 'pcm-status']);
                $mform->setType($statusname, PARAM_INT);

                if ($fileoptions) {
                    $mform->addElement('autocomplete', $filesname, get_string('evidencefiles', self::COMPONENT),
                        $fileoptions, [
                            'multiple' => true,
                            'noselectionstring' => get_string('nofilesselected', self::COMPONENT),
                        ]);
                    $mform->hideIf($filesname, $statusname, 'eq', matrix::STATUS_NONE);
                }

                $mform->addElement('textarea', $commentname, get_string('comment', self::COMPONENT),
                    ['rows' => 2, 'cols' => 30]);
                $mform->setType($commentname, PARAM_TEXT);
                $mform->hideIf($commentname, $statusname, 'eq', matrix::STATUS_NONE);

                $mform->addElement('html', html_writer::end_div());
            }
            $mform->addElement('html', html_writer::end_div() . html_writer::end_tag('section'));
        }
        $mform->addElement('html', html_writer::end_tag('details') . html_writer::end_div());

        $PAGE->requires->js_call_amd('assignfeedback_pcmatrix/grader', 'init', [$rootid, $this->use_review_panel()]);

        // Defaults, unless the form is being redisplayed after a failed save.
        if (!isset($data->pcm_status)) {
            $data->pcm_status = $statusdefaults;
            $data->pcm_files = $filedefaults;
            $data->pcm_comment = $commentdefaults;
        }
        return true;
    }

    /**
     * Read the submitted matrix from form data.
     *
     * @param stdClass $data
     * @param stdClass $grade The grade being saved: whose, and for which attempt
     * @return array [competencyid => ['status' => int, 'files' => string[], 'comment' => string]]
     */
    protected function read_form(stdClass $data, stdClass $grade): array {
        $userid = (int) $grade->userid;
        $submitted = $this->get_submission_files($userid, (int) $grade->attemptnumber);
        $allowed = $submitted ? array_combine(array_keys($submitted), array_keys($submitted)) : [];
        $entries = [];
        $statuses = isset($data->pcm_status) && is_array($data->pcm_status) ? $data->pcm_status : [];
        foreach ($statuses as $competencyid => $status) {
            $status = (int) $status;
            if (!in_array($status, [matrix::STATUS_NONE, matrix::STATUS_MET, matrix::STATUS_NOTYET], true)) {
                $status = matrix::STATUS_NONE;
            }
            $files = [];
            if (!empty($data->pcm_files[$competencyid]) && is_array($data->pcm_files[$competencyid])) {
                foreach ($data->pcm_files[$competencyid] as $label) {
                    $label = clean_param($label, PARAM_TEXT);
                    if ($label !== '') {
                        $files[] = $label;
                    }
                }
            }
            // Only keep files that are in the submission, or that were already saved against this PC.
            $saved = $this->saved_files_for((int) $competencyid, $userid);
            $files = array_values(array_unique(array_filter($files, function($label) use ($allowed, $saved) {
                return isset($allowed[$label]) || in_array($label, $saved, true);
            })));
            sort($files, SORT_NATURAL | SORT_FLAG_CASE);
            if ($status === matrix::STATUS_NONE) {
                $files = [];
            }
            $comment = clean_param($data->pcm_comment[$competencyid] ?? '', PARAM_TEXT);
            // Content hash of each chosen file as it is now; files no longer submitted keep the hash saved earlier.
            $hashes = [];
            $savedhashes = $this->saved_hashes_for((int) $competencyid, $userid);
            foreach ($files as $label) {
                if (isset($submitted[$label])) {
                    $hashes[$label] = $submitted[$label]->get_contenthash();
                } else if (isset($savedhashes[$label])) {
                    $hashes[$label] = $savedhashes[$label];
                }
            }
            $entries[(int) $competencyid] = ['status' => $status, 'files' => $files, 'comment' => $comment,
                'hashes' => $hashes];
        }
        return $entries;
    }

    /**
     * File content hashes saved against a PC for this learner (latest judgement).
     *
     * @param int $competencyid
     * @param int $userid
     * @return array [file label => content hash]
     */
    protected function saved_hashes_for(int $competencyid, int $userid): array {
        if (!isset($this->latestcache[$userid])) {
            $this->latestcache[$userid] = $this->matrix()->get_latest_rows($userid);
        }
        return matrix::decode_hashes($this->latestcache[$userid][$competencyid] ?? null);
    }

    /**
     * Files already saved against a PC for this learner (latest judgement).
     *
     * @param int $competencyid
     * @param int $userid
     * @return string[]
     */
    protected function saved_files_for(int $competencyid, int $userid): array {
        if (!isset($this->latestcache[$userid])) {
            $this->latestcache[$userid] = $this->matrix()->get_latest_rows($userid);
        }
        return matrix::decode_files($this->latestcache[$userid][$competencyid] ?? null);
    }

    /**
     * Has the matrix changed compared with what is saved for this attempt?
     *
     * @param stdClass $grade
     * @param stdClass $data
     * @return bool
     */
    public function is_feedback_modified(stdClass $grade, stdClass $data) {
        if (!isset($data->pcm_status)) {
            return false;
        }
        $saved = $this->matrix()->get_rows_for_grade((int) $grade->id);
        foreach ($this->read_form($data, $grade) as $competencyid => $entry) {
            $row = $saved[$competencyid] ?? null;
            if (!$row) {
                if ($entry['status'] !== matrix::STATUS_NONE || $entry['comment'] !== '') {
                    return true;
                }
                continue;
            }
            if ((int) $row->status !== $entry['status'] || matrix::decode_files($row) !== $entry['files']
                    || trim((string) $row->comment) !== trim($entry['comment'])) {
                return true;
            }
        }
        return false;
    }

    /**
     * Save the matrix.
     *
     * @param stdClass $grade
     * @param stdClass $data
     * @return bool
     */
    public function save(stdClass $grade, stdClass $data) {
        if (!isset($data->pcm_status) || !\core_competency\api::is_enabled()) {
            return true;
        }
        try {
            $this->matrix()->save($grade, $this->read_form($data, $grade));
        } catch (\moodle_exception $e) {
            $this->set_error($e->getMessage());
            return false;
        }
        return true;
    }

    /**
     * Short summary for the grading table and feedback status.
     *
     * @param stdClass $grade
     * @param bool $showviewlink
     * @return string
     */
    public function view_summary(stdClass $grade, &$showviewlink) {
        if (!$this->matrix()->get_rows_for_grade((int) $grade->id)) {
            return '';
        }
        [$met, $notyet, $none] = $this->matrix()->count_statuses((int) $grade->id);
        $showviewlink = true;
        return get_string('summary', self::COMPONENT, (object) ['met' => $met, 'notyet' => $notyet, 'none' => $none]);
    }

    /**
     * Full matrix as a table.
     *
     * @param stdClass $grade
     * @return string
     */
    public function view(stdClass $grade) {
        $rows = $this->matrix()->get_rows_for_grade((int) $grade->id);
        if (!$rows) {
            return '';
        }
        $statuses = $this->status_options();
        $table = new html_table();
        $table->attributes['class'] = 'generaltable assignfeedback_pcmatrix';
        $table->head = [
            get_string('criterion', self::COMPONENT),
            get_string('result', self::COMPONENT),
            get_string('evidencefiles', self::COMPONENT),
            get_string('comment', self::COMPONENT),
        ];
        foreach ($this->group_by_element($this->matrix()->get_competencies()) as $group) {
            $header = new html_table_row([new html_table_cell($group['label'])]);
            $header->cells[0]->header = true;
            $header->cells[0]->colspan = 4;
            $header->attributes['class'] = 'pcm-view-group';
            $table->data[] = $header;

            foreach ($group['competencies'] as $competencyid => $competency) {
                $row = $rows[$competencyid] ?? null;
                $status = $row ? (int) $row->status : matrix::STATUS_NONE;
                $statuscell = $statuses[$status];
                if ($status === matrix::STATUS_MET) {
                    $statuscell = html_writer::span($statuscell, 'badge pcm-badge-met');
                } else if ($status === matrix::STATUS_NOTYET) {
                    $statuscell = html_writer::span($statuscell, 'badge pcm-badge-notyet');
                }
                $files = array_map('s', matrix::decode_files($row));
                $table->data[] = [
                    $this->with_idnumber($competency,
                        wording::parts($competency->to_record(), $this->assignment->get_context())->main),
                    $statuscell,
                    $files ? implode('<br>', $files) : '',
                    $row ? nl2br(s($row->comment)) : '',
                ];
            }
        }
        return html_writer::table($table);
    }

    /**
     * Nothing to show if no PC has been judged for this attempt.
     *
     * @param stdClass $grade
     * @return bool
     */
    public function is_empty(stdClass $grade) {
        [$met, $notyet] = $this->matrix()->count_statuses((int) $grade->id);
        return ($met + $notyet) === 0;
    }

    /**
     * Clean up when the assignment is deleted. Competency evidence is kept.
     *
     * @return bool
     */
    public function delete_instance() {
        global $DB;
        $DB->delete_records(matrix::TABLE, ['assignment' => $this->assignment->get_instance()->id]);
        return true;
    }

    /**
     * Can the current user rebuild competency evidence here?
     *
     * @return bool
     */
    protected function can_rebuild(): bool {
        return \core_competency\api::is_enabled()
            && has_capability('assignfeedback/pcmatrix:rebuildevidence', $this->assignment->get_context());
    }

    /**
     * URL of the rebuild page.
     *
     * @return moodle_url
     */
    protected function rebuild_url(): moodle_url {
        return new moodle_url('/mod/assign/view.php', [
            'id' => $this->assignment->get_course_module()->id,
            'action' => 'viewpluginpage',
            'pluginsubtype' => 'assignfeedback',
            'plugin' => 'pcmatrix',
            'pluginaction' => 'rebuildevidence',
        ]);
    }

    /**
     * Entries in the grading action menu.
     *
     * @return array
     */
    public function get_grading_actions() {
        return $this->can_rebuild() ? ['rebuildevidence' => get_string('rebuildaction', self::COMPONENT)] : [];
    }

    /**
     * Plugin pages.
     *
     * @param string $action
     * @return string
     */
    public function view_page($action) {
        if ($action === 'rebuildevidence') {
            return $this->view_rebuild_page();
        }
        return '';
    }

    /**
     * Rebuild competency evidence: preview what is missing, then rewrite it on confirmation.
     *
     * @return string
     */
    protected function view_rebuild_page(): string {
        global $DB, $OUTPUT;

        $context = $this->assignment->get_context();
        require_capability('assignfeedback/pcmatrix:rebuildevidence', $context);
        if (!\core_competency\api::is_enabled()) {
            throw new moodle_exception('competenciesdisabled', self::COMPONENT);
        }

        $url = $this->rebuild_url();
        $plan = $this->matrix()->get_rebuild_plan();

        if (optional_param('confirm', 0, PARAM_BOOL) && confirm_sesskey()) {
            $count = $this->matrix()->rebuild($plan['rebuild']);
            \assignfeedback_pcmatrix\event\evidence_rebuilt::create([
                'context' => $context,
                'other' => ['count' => $count],
            ])->trigger();
            redirect($url, get_string('rebuilddone', self::COMPONENT, $count), null,
                \core\output\notification::NOTIFY_SUCCESS);
        }

        $renderer = $this->assignment->get_renderer();
        $o = $renderer->render(new \mod_assign\output\assign_header($this->assignment->get_instance(), $context, false,
            $this->assignment->get_course_module()->id, get_string('rebuildaction', self::COMPONENT)));

        $o .= html_writer::div(get_string('rebuildintro', self::COMPONENT), 'mb-3');
        $o .= html_writer::alist([
            get_string('rebuildcountpresent', self::COMPONENT, $plan['present']),
            get_string('rebuildcountmissing', self::COMPONENT, count($plan['rebuild'])),
            get_string('rebuildcountpending', self::COMPONENT, count($plan['pending'])),
        ]);

        if ($plan['rebuild']) {
            $table = new html_table();
            $table->attributes['class'] = 'generaltable';
            $table->head = [
                get_string('rebuildlearner', self::COMPONENT),
                get_string('criterion', self::COMPONENT),
                get_string('result', self::COMPONENT),
                get_string('rebuildjudgedby', self::COMPONENT),
                get_string('evidencefiles', self::COMPONENT),
            ];
            $users = $DB->get_records_list('user', 'id',
                array_unique(array_merge(array_column($plan['rebuild'], 'userid'), array_column($plan['rebuild'], 'assessorid'))));
            foreach ($plan['rebuild'] as $row) {
                $competency = \core_competency\competency::get_record(['id' => $row->competencyid]);
                $table->data[] = [
                    isset($users[$row->userid]) ? fullname($users[$row->userid]) : $row->userid,
                    $competency ? $this->competency_label($competency) : $row->competencyid,
                    get_string('statusmet', self::COMPONENT),
                    (isset($users[$row->assessorid]) ? fullname($users[$row->assessorid]) : '') . '<br>' .
                        userdate($row->timemodified, get_string('strftimedatetimeshort', 'langconfig')),
                    implode('<br>', array_map('s', matrix::decode_files($row))),
                ];
            }
            $o .= html_writer::table($table);
            $o .= $OUTPUT->notification(get_string('rebuildwarning', self::COMPONENT), 'info', false);
            $o .= $OUTPUT->single_button(new moodle_url($url, ['confirm' => 1, 'sesskey' => sesskey()]),
                get_string('rebuildconfirm', self::COMPONENT, count($plan['rebuild'])), 'post',
                ['type' => \core\output\single_button::BUTTON_PRIMARY]);
        } else {
            $o .= $OUTPUT->notification(get_string('rebuildnothing', self::COMPONENT), 'success', false);
        }

        $o .= html_writer::div(html_writer::link(new moodle_url('/mod/assign/view.php',
            ['id' => $this->assignment->get_course_module()->id, 'action' => 'grading']),
            get_string('rebuildback', self::COMPONENT)), 'mt-3');
        $o .= $renderer->render_footer();
        return $o;
    }

    /**
     * Plugin config for external functions.
     *
     * @return array
     */
    public function get_config_for_external() {
        return (array) $this->get_config();
    }
}
