<?php
// This file is part of Moodle - http://moodle.org/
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
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Form for editing block instances.
 *
 * @package   block_vitrina
 * @copyright 2023 David Herney @ BambuCo
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Form for editing block instances.
 *
 * @copyright 2023 David Herney @ BambuCo
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class block_vitrina_edit_form extends block_edit_form {
    /**
     * Defines forms elements.
     *
     * @param \moodleform $mform The form to add elements to.
     *
     * @return void
     */
    protected function specific_definition($mform) {
        global $CFG, $DB;

        // Fields for editing HTML block title and contents.
        $mform->addElement('header', 'configheader', get_string('blocksettings', 'block'));

        $mform->addElement('text', 'config_title', get_string('customtitle', 'block_vitrina'));
        $mform->setType('config_title', PARAM_TEXT);

        // Amount of courses shown at instance.
        $mform->addElement('text', 'config_singleamount', get_string('singleamountcourses', 'block_vitrina'), ['size' => 2]);
        $mform->setType('config_singleamount', PARAM_INT);
        $mform->setDefault('config_singleamount', 0);
        $mform->addHelpButton('config_singleamount', 'singleamountcourses', 'block_vitrina');

        // Tabs.
        $options = [
            '0' => get_string('no'),
            '1' => get_string('yes'),
        ];
        $mform->addElement('select', 'config_default', get_string('defaultsort', 'block_vitrina'), $options);
        $mform->setDefault('config_default', 1);

        $mform->addElement('select', 'config_recents', get_string('recents', 'block_vitrina'), $options);

        // Show greats tab config only if rating feature exists.
        $ratemanager = \block_vitrina\local\controller::get_ratemanager();
        $ratingavailable = $ratemanager::rating_available();

        if ($ratingavailable) {
            $mform->addElement('select', 'config_greats', get_string('greats', 'block_vitrina'), $options);
        }

        // Show premium tab config only if premium is available.
        if (\block_vitrina\local\controller::premium_available()) {
            $mform->addElement('select', 'config_premium', get_string('premium', 'block_vitrina'), $options);
        }

        // Select courses categories.
        $displaylist = \core_course_category::make_categories_list('moodle/course:create');

        $options = [
            'multiple' => true,
            'noselectionstring' => get_string('selectcategories', 'block_vitrina'),
        ];

        $mform->addElement(
            'autocomplete',
            'config_categories',
            get_string('coursecategory', 'block_vitrina'),
            $displaylist,
            $options
        );

        // Split block content by selected course categories in the block
        // view, rendering one independent section per category. The
        // catalog page remains as a single unified list.
        $splitoptions = [
            '0' => get_string('no'),
            '1' => get_string('yes'),
        ];
        $mform->addElement(
            'select',
            'config_splitbycategories',
            get_string('splitbycategories', 'block_vitrina'),
            $splitoptions
        );
        $mform->addHelpButton('config_splitbycategories', 'splitbycategories', 'block_vitrina');

        // Select course tags and standard tags to filter by, in a single
        // query: any tag that is standard OR already used on a course.
        $tagoptions = [];

        $tagrecords = $DB->get_records_sql(
            "SELECT DISTINCT t.id, t.name
               FROM {tag} t
          LEFT JOIN {tag_instance} ti ON ti.tagid = t.id
                 AND ti.component = 'core'
                 AND ti.itemtype = 'course'
              WHERE t.isstandard = 1 OR ti.id IS NOT NULL
           ORDER BY t.name ASC"
        );

        foreach ($tagrecords as $tagrecord) {
            $tagoptions[$tagrecord->id] = $tagrecord->name;
        }

        if (!empty($tagoptions)) {
            $tagselectoptions = [
                'multiple' => true,
                'noselectionstring' => get_string('selecttags', 'block_vitrina'),
            ];

            $mform->addElement(
                'autocomplete',
                'config_tags',
                get_string('coursetagsfilter', 'block_vitrina'),
                $tagoptions,
                $tagselectoptions
            );
            $mform->addHelpButton('config_tags', 'coursetagsfilter', 'block_vitrina');
        }

        // Fixed course type filter for this block instance.
        $coursetypefield = null;
        $configuredcustomfields = \block_vitrina\local\controller::get_configuredcustomfields();
        foreach ($configuredcustomfields as $field) {
            if ($field->type === 'select' || $field->type === 'multiselect') {
                $coursetypefield = $field;
                break;
            }
        }

        if ($coursetypefield) {
            $coursetypeoptions = [];
            $configdata = @json_decode($coursetypefield->configdata);

            if (!empty($configdata->options)) {
                $parsedoptions = explode("\n", $configdata->options);

                foreach ($parsedoptions as $pos => $value) {
                    $value = trim($value);
                    if ($value === '') {
                        continue;
                    }

                    $index = $pos + 1;
                    $coursetypeoptions[$index] = format_string($value, true);
                }
            }

            if (!empty($coursetypeoptions)) {
                $mform->addElement(
                    'autocomplete',
                    'config_coursetypevalues',
                    get_string('coursetypefilter', 'block_vitrina'),
                    $coursetypeoptions,
                    [
                        'multiple' => true,
                        'noselectionstring' => get_string('all'),
                    ]
                );
                $mform->addHelpButton('config_coursetypevalues', 'coursetypefilter', 'block_vitrina');
            }
        }

        // ------- NEW ADDED
        // Sort by default.
        $sortOptions = [
            'default' => get_string('sortdefault', 'block_vitrina'),
            'timecreated' => get_string('sortbytimecreated', 'block_vitrina'),
            'timemodified' => get_string('sortbytimemodified', 'block_vitrina'),
            'startdate' => get_string('sortbystartdate', 'block_vitrina'),
            'finishdate' => get_string('sortbyfinishdate', 'block_vitrina'),
            'alphabetically' => get_string('sortalphabetically', 'block_vitrina'),
            'code' => get_string('sortbycode', 'block_vitrina'),
            'meetingstart' => get_string('sortbymeetingstart', 'block_vitrina'),
        ];
        $mform->addElement('select', 'config_sort', get_string('sortbydefault', 'block_vitrina'), $sortOptions);
        // $mform->setDefault('config_sort', 1);
        $mform->addHelpButton('config_sort', 'sortbydefault', 'block_vitrina');

        // Sort direction.
        $directionOptions = [
            'asc' => get_string('sortdirection_asc', 'block_vitrina'),
            'desc' => get_string('sortdirection_desc', 'block_vitrina'),
        ];
        $mform->addElement('select', 'config_sortdirection', get_string('sortdirection', 'block_vitrina'), $directionOptions);
        $mform->addHelpButton('config_sortdirection', 'sortdirection', 'block_vitrina');

        // Open target type
        $openOptions = [
            '_blank' => get_string('opendetailstarget_blank', 'block_vitrina'),
            '_self' => get_string('opendetailstarget_self', 'block_vitrina'),
        ];
        $mform->addElement('select', 'config_opendetailstarget', get_string('opendetailstarget', 'block_vitrina'), $openOptions);
        // $mform->setDefault('config_opendetailstarget', 1);
        $mform->addHelpButton('config_opendetailstarget', 'opendetailstarget', 'block_vitrina');

        // Template type.
        $templOptions = ['default' => get_string('default')];

        $path = $CFG->dirroot . '/blocks/vitrina/templates/';
        $files = array_diff(scandir($path), ['..', '.']);

        foreach ($files as $file) {
            if (is_dir($path . $file)) {
                $templOptions[$file] = $file;
            }
        }

        $mform->addElement('select', 'config_templatetype', get_string('templatetype', 'block_vitrina'), $templOptions);
        // $mform->setDefault('config_templatetype', 1);
        $mform->addHelpButton('config_templatetype', 'templatetype', 'block_vitrina');

        // Layout mode.
        $layoutOptions = [
            'tile' => get_string('layoutmode_tile', 'block_vitrina'),
            'line' => get_string('layoutmode_line', 'block_vitrina'),
        ];
        $mform->addElement('select', 'config_layoutmode', get_string('layoutmode', 'block_vitrina'), $layoutOptions);
        $mform->setDefault('config_layoutmode', 'tile');
        $mform->addHelpButton('config_layoutmode', 'layoutmode', 'block_vitrina');

        // ------

        $editoroptions = ['maxfiles' => EDITOR_UNLIMITED_FILES, 'noclean' => true, 'context' => $this->block->context];

        // Header HTML editor.
        $mform->addElement('editor', 'config_htmlheader', get_string('htmlheader', 'block_vitrina'), null, $editoroptions);
        $mform->setType('config_htmlheader', PARAM_RAW); // XSS is prevented when printing the block contents and serving files.

        // Footer HTML editor.
        $mform->addElement('editor', 'config_htmlfooter', get_string('htmlfooter', 'block_vitrina'), null, $editoroptions);
        $mform->setType('config_htmlfooter', PARAM_RAW); // XSS is prevented when printing the block contents and serving files.
    }

    /**
     * Set the data for header and footer html draft.
     *
     * @param array $defaults
     * @return void
     */
    public function set_data($defaults) {

        if (!empty($defaults->config_coursetypevalues) && !is_array($defaults->config_coursetypevalues)) {
            $defaults->config_coursetypevalues = array_values(array_filter(array_map('intval', explode(',', (string)$defaults->config_coursetypevalues))));
        }

        // Set data for header.
        if (!empty($this->block->config) && !empty($this->block->config->htmlheader)) {
            $htmlheader = $this->block->config->htmlheader;
            $draftidheader = file_get_submitted_draft_itemid('config_htmlheader');
            if (empty($htmlheader)) {
                $currenthtmlheader = '';
            } else {
                $currenthtmlheader = $htmlheader;
            }
            $defaults->config_htmlheader['text'] = file_prepare_draft_area(
                $draftidheader,
                $this->block->context->id,
                'block_vitrina',
                'content_header',
                0,
                ['subdirs' => true],
                $currenthtmlheader
            );
            $defaults->config_htmlheader['itemid'] = $draftidheader;
            $defaults->config_htmlheader['format'] = $this->block->config->htmlheaderformat ?? FORMAT_MOODLE;
        } else {
            $htmlheader = '';
        }

        // Set data for footer.
        if (!empty($this->block->config) && !empty($this->block->config->htmlfooter)) {
            $htmlfooter = $this->block->config->htmlfooter;
            $draftidfooter = file_get_submitted_draft_itemid('config_htmlfooter');
            if (empty($htmlfooter)) {
                $currenthtmlfooter = '';
            } else {
                $currenthtmlfooter = $htmlfooter;
            }
            $defaults->config_htmlfooter['text'] = file_prepare_draft_area(
                $draftidfooter,
                $this->block->context->id,
                'block_vitrina',
                'content_footer',
                0,
                ['subdirs' => true],
                $currenthtmlfooter
            );
            $defaults->config_htmlfooter['itemid'] = $draftidfooter;
            $defaults->config_htmlfooter['format'] = $this->block->config->htmlfooterformat ?? FORMAT_MOODLE;
        } else {
            $htmlfooter = '';
        }

        unset($this->block->config->htmlheader);
        unset($this->block->config->htmlfooter);
        parent::set_data($defaults);

        // Restore html header and html footer.
        if (!isset($this->block->config)) {
            $this->block->config = new stdClass();
        }
        $this->block->config->htmlheader = $htmlheader;
        $this->block->config->htmlfooter = $htmlfooter;
    }
}