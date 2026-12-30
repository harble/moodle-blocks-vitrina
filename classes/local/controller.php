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
 * Class containing the general controls.
 *
 * @package   block_vitrina
 * @copyright 2023 David Herney @ BambuCo
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
namespace block_vitrina\local;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/cohort/lib.php');

/**
 * Component controller.
 *
 * @copyright 2023 David Herney @ BambuCo
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class controller {
    /**
     * @var int Cached payment field id.
     */
    protected static $cachedpayfield = null;

    /**
     * @var int Cached premium field id.
     */
    protected static $cachedpremiumfield = null;

    /**
     * @var int Cached code field id.
     */
    protected static $cachedcodefield = null;

    /**
     * @var int Cached course url field id.
     */
    protected static $cachedcourseurlfield = null;

    /**
     * @var int Cached contents field id.
     */
    protected static $cachedcontentsfield = null;

    /**
     * @var bool True if load full information about the course.
     */
    protected static $large = false;

    /**
     * @var int Instances includes in page request.
     */
    private static $instancescounter = 0;

    /**
     * @var array List of icons for the views.
     */
    private static $viewsicons = null;

    /**
     * @var bool True if show icons in tabs views.
     */
    private static $showicons = null;

    /**
     * @var bool True if show text in tabs views.
     */
    private static $showtext = null;

    /**
     * @var bool True if the user is premium.
     */
    private static $isuserpremium = null;

    /**
     * @var string Membership type.
     */
    private static $usermembership = null;

    /**
     * @var array List of available courses views.
     */
    public const COURSES_VIEWS = ['default', 'recents', 'greats', 'premium'];

    /**
     * @var array List of available sorts.
     */
    public const COURSES_SORTS = ['default', 'timecreated', 'timemodified', 'alphabetically', 'startdate', 'finishdate', 'code', 'meetingstart'];

    /**
     * @var array List of available types in custom fields to filter.
     */
    public const CUSTOMFIELDS_SUPPORTED = ['select', 'checkbox', 'multiselect'];

    /**
     * @var array List of available static filters (not include filters by custom fields).
     */
    public const STATICFILTERS = ['langs', 'categories', 'fulltext'];

    /**
     * @var string The user is premium by user field.
     */
    public const PREMIUMBYFIELD = 'field';

    /**
     * @var string The user is premium by enrolled course.
     */
    public const PREMIUMBYCOURSE = 'course';

    /**
     * @var string The user is premium by cohort.
     */
    public const PREMIUMBYCOHORT = 'cohort';

    /**
     * Cached first dropdown-type custom field configured for filtering (used as course type).
     *
     * @var \stdClass|false|null
     */
    protected static $coursetypefield = null;

    /**
     * Remove auto-loading internal media references from a summary HTML fragment.
     *
     * Any media elements which point at pluginfile.php or use the @@PLUGINFILE@@
     * placeholder are stripped so that the browser does not perform background
     * requests to protected files, which can interfere with login redirect
     * behaviour when sessions expire.
     *
     * @param string $summary
     * @return string
     */
    private static function sanitize_summary(string $summary): string {
        global $CFG;

        if ($summary === '') {
            return $summary;
        }

        $pluginfilebase = preg_quote($CFG->wwwroot . '/pluginfile.php', '/');
        $pluginfileplaceholder = preg_quote('@@PLUGINFILE@@', '/');

        // Remove tags whose media-related attributes point directly to pluginfile.php
        // or use the @@PLUGINFILE@@ placeholder.
        // Tags: img, video, audio, iframe, embed, object, source.
        // Attributes: src, srcset, data, poster.
        $summary = preg_replace(
            '/<(img|video|audio|iframe|embed|object|source)[^>]+'
            . '(src|srcset|data|poster)\s*=\s*"(' . $pluginfilebase . '|' . $pluginfileplaceholder . ')[^" ]*"[^>]*>/i',
            '',
            $summary
        );
        $summary = preg_replace(
            "/<(img|video|audio|iframe|embed|object|source)[^>]+"
            . "(src|srcset|data|poster)\s*=\s*'(" . $pluginfilebase . '|' . $pluginfileplaceholder . ")[^' ]*'[^>]*>/i",
            '',
            $summary
        );

        // Remove entire <audio>...</audio> or <video>...</video> blocks which contain
        // any pluginfile.php URL or @@PLUGINFILE@@ placeholder inside their content.
        $summary = preg_replace(
            '/<audio\b[^>]*>.*?(' . $pluginfilebase . '|' . $pluginfileplaceholder . ').*?<\/audio>/is',
            '',
            $summary
        );
        $summary = preg_replace(
            '/<video\b[^>]*>.*?(' . $pluginfilebase . '|' . $pluginfileplaceholder . ').*?<\/video>/is',
            '',
            $summary
        );

        // Finally, remove any bare pluginfile.php URLs or @@PLUGINFILE@@ placeholders
        // that might remain in text nodes.
        $summary = preg_replace(
            '/(' . $pluginfilebase . '|' . $pluginfileplaceholder . ')[^\s"<\']*/i',
            '',
            $summary
        );

        return $summary;
    }

    /**
     * Process a specific course to be displayed.
     *
     * @param object      $course Course to be processed.
     * @param bool        $large  True if load full information about the course.
     * @param string|null $sort   Active sort key, used to append a matching date to the hover title.
     */
    public static function course_preprocess($course, $large = false, ?string $sort = null) {
        global $CFG, $DB, $PAGE, $USER;

        $isuserpremium = self::is_user_premium();

        self::$large = $large;
        $course->haspaymentgw = false;
        $course->paymenturl = null;
        $course->baseurl = $CFG->wwwroot;
        $course->fullname = format_string($course->fullname, true, ['context' => \context_course::instance($course->id)]);
        $course->summary = format_text($course->summary, $course->summaryformat);
        $course->summary = self::sanitize_summary($course->summary);
        $course->hassummary = !empty($course->summary);

        $payfield = self::get_payfield();
        if (!$isuserpremium) {
            if ($payfield) {
                $course->paymenturl = $DB->get_field(
                    'customfield_data',
                    'value',
                    ['fieldid' => $payfield->id, 'instanceid' => $course->id]
                );
            }
        }

        $premiumfield = self::get_premiumfield();

        if ($premiumfield) {
            $course->premium = $DB->get_field(
                'customfield_data',
                'value',
                ['fieldid' => $premiumfield->id, 'instanceid' => $course->id]
            );
        } else {
            $course->premium = null;
        }

        // Load the course enrol info.
        self::load_enrolinfo($course);

        if ((!$premiumfield || $course->premium) && $isuserpremium) {
            $course->fee = null;
        } else {
            // If course has a single cost, load it for fast printing.
            if (count($course->fee) == 1) {
                $course->cost = $course->fee[0]->cost;
            }
        }

        $course->imagepath = self::get_courseimage($course);

        // Load course type (first dropdown-type configured custom field), if any.
        // Also resolves the course url and the course-detail menu flag from the
        // same customfield data (single query).
        self::load_coursetype_for_course($course, $sort);

        $ratemanager = self::get_ratemanager();
        $ratingavailable = $ratemanager::rating_available();

        if (!property_exists($course, 'rating')) {
            if ($ratingavailable) {
                $course->rating = $ratemanager::get_ratings($course, $large);
            }
        }

        if (property_exists($course, 'rating') && $course->rating) {
            if (!is_object($course->rating)) {
                $rating = $course->rating;
                $course->rating = new \stdClass();
                $course->rating->total = $rating;
                $course->rating->count = property_exists($course, 'ratings') ? $course->ratings : 0;
                $course->rating->detail = null;
                $course->hasrating = $course->rating->count > 0;
            }

            // Not rating course.
            if ($course->rating->total == 0) {
                $course->rating = null;
            } else {
                $course->rating->total = round($course->rating->total, 1);
                $course->rating->percent = round($course->rating->total * 20);
                $course->rating->formated = str_pad($course->rating->total, 3, '.0');
                $course->rating->stars = $course->rating->total > 0 ? range(1, $course->rating->total) : null;
                $course->rating->title = get_string('rating_detail_title', 'block_vitrina', (object) [
                    'avg' => $course->rating->formated,
                    'count' => $course->rating->count,
                ]);
                $course->hasrating = $course->rating->count > 0;
            }
        }

        // If course is active or waiting.
        $course->active = $course->startdate <= time();

        // Course progress.
        if (isloggedin() && !isguestuser() && !empty($course->enablecompletion)) {
            $completioninfo = new \completion_info($course);
            $course->completed = $completioninfo->is_course_complete($USER->id);
            $course->progress = \core_completion\progress::get_course_progress_percentage($course);
            $course->progress = is_numeric($course->progress) ? round($course->progress) : null;
            $course->hasprogress = $course->progress ?? false;
        } else {
            $course->completed = null;
            $course->progress = null;
            $course->hasprogress = false;
        }

        // Load data for course detail.
        if ($large) {
            $fullcourse = new \core_course_list_element($course);

            $commentsmanager = self::get_commentsmanager();
            $comments = $commentsmanager::get_comments($course);
            $course->commentscount = count($comments);
            $course->latestcomments = null;

            if ($course->commentscount > 0) {
                $course->hascomments = true;
                $course->comments = array_values($comments);

                $strftimeformat = get_string('strftimerecentfull', 'langconfig');

                foreach ($course->comments as $comment) {
                    $user = $DB->get_record('user', ['id' => $comment->userid]);
                    $userpicture = new \user_picture($user, ['alttext' => false, 'link' => false]);
                    $userpicture->size = 200;
                    $comment->userpicture = $userpicture->get_url($PAGE);
                    $comment->timeformated = userdate($comment->timecreated, $strftimeformat);
                    $comment->userfirstname = $user->firstname;
                    $comment->userlastname = $user->lastname;
                }

                $course->latestcomments = array_slice($course->comments, 0, 3);
            } else {
                $course->hascomments = false;
                $course->comments = null;
            }

            // Search related courses.
            $course->hasrelated = false;
            $course->related = [];
            $related = [];
            $relatedlimit = get_config('block_vitrina', 'relatedlimit');

            // Random sort expression, using the correct function for each database vendor.
            $randomsql = 'RAND()';
            $dbvendor = $DB->get_dbvendor();
            if ($dbvendor === 'pgsql') {
                $randomsql = 'RANDOM()';
            } else if ($dbvendor === 'mssql') {
                $randomsql = 'NEWID()';
            } else if ($dbvendor === 'oci') {
                $randomsql = 'DBMS_RANDOM.VALUE';
            }

            $categories = get_config('block_vitrina', 'categories');

            $categoriesids = [];
            $catslist = explode(',', $categories);
            foreach ($catslist as $catid) {
                if (is_numeric($catid)) {
                    $categoriesids[] = (int)trim($catid);
                }
            }

            // Global category restriction, only applied to the generic fallback steps.
            $categoriescondition = '';
            if (count($categoriesids) > 0) {
                $categoriescondition = " AND c.category IN (" . implode(',', $categoriesids) . ")";
            }

            if (!empty($relatedlimit)) {
                $courseid = (int)$course->id;
                $currentcategory = isset($course->category) ? (int)$course->category : 0;
                $limit = (int)$relatedlimit;
                $time = time();

                // Previous related courses, current course and the site must be excluded every time.
                $excludeandfill = function() use ($courseid, &$related) {
                    return implode(',', array_map('intval', array_merge([$courseid, SITEID], $related)));
                };

                // Append the matching ids to recommendations until the limit is reached.
                $collect = function($sql, $params) use ($DB, $courseid, &$related, $limit) {
                    if (count($related) >= $limit) {
                        return;
                    }
                    $rows = $DB->get_records_sql($sql, $params, 0, $limit - count($related));
                    foreach ($rows as $row) {
                        if ((int)$row->id !== $courseid && (int)$row->id !== SITEID && !in_array((int)$row->id, $related)) {
                            $related[] = (int)$row->id;
                        }
                    }
                };

                // Reusable visibility + not-expired condition (enddate = 0 means "no end date").
                $basewhere = function() use ($excludeandfill) {
                    return "c.visible = 1 AND (c.enddate = 0 OR c.enddate > :enddate)" .
                           " AND c.id NOT IN (" . $excludeandfill() . ")";
                };

                $params = ['enddate' => $time];

                // Current course tags (only if the tag system is enabled).
                $coursetagslisted = '';
                if (\core_tag_tag::is_enabled('core', 'course')) {
                    $tags = \core_tag_tag::get_item_tags_array('core', 'course', $course->id);
                    if (count($tags) > 0) {
                        $coursetagslisted = implode(',', array_map('intval', array_keys($tags)));
                    }
                }

                // Priority 1: same category and same tag.
                if (!empty($coursetagslisted) && $currentcategory > 0) {
                    $sql = "SELECT c.id FROM {course} c " .
                           " JOIN {tag_instance} t ON t.itemtype = 'course' AND t.itemid = c.id AND t.tagid IN ($coursetagslisted)" .
                           " WHERE " . $basewhere() . " AND c.category = :curcat" .
                           " GROUP BY c.id" .
                           " ORDER BY " . $randomsql;
                    $collect($sql, array_merge($params, ['curcat' => $currentcategory]));
                }

                // Priority 2: same category (ignore tags).
                if ($currentcategory > 0) {
                    $sql = "SELECT c.id FROM {course} c " .
                           " WHERE " . $basewhere() . " AND c.category = :curcat" .
                           " ORDER BY " . $randomsql;
                    $collect($sql, array_merge($params, ['curcat' => $currentcategory]));
                }

                // Priority 3: any category sharing a tag.
                if (!empty($coursetagslisted)) {
                    $sql = "SELECT c.id FROM {course} c " .
                           " JOIN {tag_instance} t ON t.itemtype = 'course' AND t.itemid = c.id AND t.tagid IN ($coursetagslisted)" .
                           " WHERE " . $basewhere() . $categoriescondition .
                           " GROUP BY c.id" .
                           " ORDER BY " . $randomsql;
                    $collect($sql, $params);
                }

                // Priority 4: fallback to any suitable course.
                $sql = "SELECT c.id FROM {course} c " .
                       " WHERE " . $basewhere() . $categoriescondition .
                       " ORDER BY " . $randomsql;
                $collect($sql, $params);
            }

            if (count($related) > 0) {
                $course->hasrelated = true;

                $coursesinfo = $DB->get_records_list('course', 'id', $related);

                // Load other info about the courses.
                foreach ($coursesinfo as $one) {
                    $one->imagepath = self::get_courseimage($one);
                    $one->active = $one->startdate <= time();
                    $one->fullname = format_string($one->fullname, true, ['context' => \context_course::instance($one->id)]);
                    $one->summary = format_text($one->summary, $course->summaryformat);
                    $one->summary = self::sanitize_summary($one->summary);
                    $one->hassummary = !empty($one->summary);

                    // Plain-text summary for use in attributes like title,
                    // mirroring the logic in the course renderer.
                    if (!empty($one->summary)) {
                        $summarytext = trim(strip_tags($one->summary));
                        if ($summarytext !== '') {
                            $one->summarytitle = \core_text::substr($summarytext, 0, 200);
                        }
                    }

                    if (!$isuserpremium && $payfield) {
                        $one->paymenturl = $DB->get_field(
                            'customfield_data',
                            'value',
                            ['fieldid' => $payfield->id, 'instanceid' => $one->id]
                        );
                    }

                    if ($premiumfield) {
                        $one->premium = $DB->get_field(
                            'customfield_data',
                            'value',
                            ['fieldid' => $premiumfield->id, 'instanceid' => $one->id]
                        );
                    }

                    // Show the course detail menu only when the contents custom field has content.
                    $contentsfield = self::get_contentsfield();
                    if ($contentsfield) {
                        $contentsvalue = $DB->get_field(
                            'customfield_data',
                            'value',
                            ['fieldid' => $contentsfield->id, 'instanceid' => $one->id]
                        );
                        $one->hascoursedetail = !empty(trim((string) $contentsvalue));
                    } else {
                        $one->hascoursedetail = false;
                    }

                    if ($ratingavailable) {
                        $one->rating = new \stdClass();
                        $one->rating->total = 0;
                        $one->rating->count = 0;
                        $one->rating->detail = null;
                        $one->hasrating = false;

                        $ratemanager = self::get_ratemanager();
                        $onerating = $ratemanager::get_ratings($one->id, $large);

                        if ($onerating && $onerating->count > 0) {
                            $one->rating->total = round($onerating->rating, 1);
                            $one->rating->count = $onerating->count;
                            $one->rating->percent = round($onerating->total * 20);
                            $one->rating->formated = str_pad($onerating->total, 3, '.0');
                            $one->hasrating = true;
                            $one->rating->stars = $onerating->total > 0 ? range($onerating->total, $onerating->total) : null;
                            // Provide the same hover title used in the
                            // catalog cards so that the related-courses
                            // stars have a meaningful title attribute.
                            $one->rating->title = get_string('rating_detail_title', 'block_vitrina', (object) [
                                'avg' => $one->rating->formated,
                                'count' => $one->rating->count,
                            ]);
                        }
                    }

                    // Load the related course enrol info.
                    self::load_enrolinfo($one);
                    $course->related[] = $one;
                }
            }

            // Load the teachers information.
            $course->hasinstructors = false;

            if ($fullcourse->has_course_contacts()) {
                $course->hasinstructors = true;
                $course->instructors = [];
                $instructors = $fullcourse->get_course_contacts();

                foreach ($instructors as $key => $instructor) {
                    $user = $DB->get_record('user', ['id' => $key]);
                    $userpicture = new \user_picture($user, ['alttext' => false, 'link' => false]);
                    $userpicture->size = 200;
                    $user->userpicture = $userpicture->get_url($PAGE);
                    $user->profileurl = $CFG->wwwroot . '/user/profile.php?id=' . $key;
                    $user->description = format_text($user->description, FORMAT_HTML);

                    $course->instructors[] = $user;
                }
            }
        }

        // Determine meeting status from Zoom instances in this course.
        self::load_meeting_status($course);
    }

    /**
     * Load meeting status based on Zoom instances in the course.
     *
     * Possible statuses: notstarted, abouttostart, inprogress, finished.
     *
     * @param object $course Course object.
     * @return void
     */
    protected static function load_meeting_status(object $course): void {
        global $DB, $CFG;

        $course->hasmeetingstatus = false;
        $course->meetingstatus = '';
        $course->meetingstatustext = '';

        // Check if mod_zoom is installed.
        if (!file_exists($CFG->dirroot . '/mod/zoom/version.php')) {
            return;
        }

        require_once($CFG->dirroot . '/mod/zoom/locallib.php');

        $now = time();

        // Get all zoom instances in this course.
        $sql = "SELECT z.*
                  FROM {zoom} z
                  JOIN {course_modules} cm ON cm.instance = z.id AND cm.module = (SELECT id FROM {modules} WHERE name = 'zoom')
                  JOIN {modules} m ON m.id = cm.module AND m.visible = 1
                 WHERE cm.course = :courseid AND cm.visible = 1";

        $instances = $DB->get_records_sql($sql, ['courseid' => $course->id]);

        if (empty($instances)) {
            return;
        }

        $config = get_config('zoom');
        $globalfirstabletojoin = $config->firstabletojoin ?? 0;

        // Status priority: inprogress(5) > abouttostart(4) > notstarted(3) > ready(2) > finished(1).
        $prioritymap = [
            5 => 'inprogress',
            4 => 'abouttostart',
            3 => 'notstarted',
            2 => 'ready',
            1 => 'finished',
        ];
        $toppriority = 0;
        $tooltiplines = [];

        foreach ($instances as $instance) {
            // Recurring meeting without fixed time → "已就绪".
            if (!empty($instance->recurring) && (int)$instance->recurrence_type === ZOOM_RECURRINGTYPE_NOTIME) {
                if (2 > $toppriority) {
                    $toppriority = 2;
                }

                $tooltiplines[] = $instance->name . "：" .
                    get_string('meetingtooltip_recurringnotime', 'block_vitrina');
                continue;
            }

            // For recurring meetings with schedule, get the next occurrence start time.
            if (!empty($instance->recurring)) {
                $starttime = zoom_get_next_occurrence($instance);
                if ($starttime == 0) {
                    // No more occurrences left.
                    continue;
                }
            } else {
                $starttime = (int)$instance->start_time;
            }

            $duration = (int)$instance->duration;
            $firstabletojoin = $instance->firstabletojoin;
            if ($firstabletojoin === null || $firstabletojoin < 0) {
                $firstabletojoin = $globalfirstabletojoin;
            }
            $joinable = $starttime - ($firstabletojoin * 60);
            $endtime = $starttime + $duration;

            // Determine individual status priority for this instance.
            // Priority values must match the priority map keys:
            //   5 - inprogress, 4 - abouttostart, 3 - notstarted, 2 - ready, 1 - finished.
            $priority = 0;
            if ($now >= $starttime && $now <= $endtime) {
                $priority = 5; // In progress.
            } else if ($now >= $joinable && $now < $starttime) {
                $priority = 4; // Starting soon.
            } else if ($now < $joinable) {
                $priority = 3; // Not started.
            } else {
                $priority = 1; // Finished.
            }

            // Keep the highest priority status and its time info.
            if ($priority > $toppriority) {
                $toppriority = $priority;
                $topstarttime = $starttime;
                $topendtime = $endtime;
            }

            // Collect instance info for tooltip.
            $durationmins = (int)ceil($duration / 60);
            $tooltiplines[] = $instance->name . "：\n" .
                get_string('meetingtooltip_start', 'block_vitrina') . userdate($starttime, get_string('meetingtooltip_dateformat', 'block_vitrina')) .
                get_string('meetingtooltip_duration', 'block_vitrina', $durationmins);
        }

        if ($toppriority === 0) {
            return; // No valid instances found.
        }

        $status = $prioritymap[$toppriority];
        $course->hasmeetingstatus = true;
        $course->meetingstatus = $status;
        $course->meetingstatustext = get_string('meetingstatus_' . $status, 'block_vitrina');
        $course->meetingstatustitle = implode("\n---\n", $tooltiplines);

        // Build time info block based on status.
        if ($status === 'inprogress') {
            $timeinfo = userdate($topstarttime, get_string('meetingtooltip_timeformat', 'block_vitrina')) . '~' .
                        userdate($topendtime, get_string('meetingtooltip_timeformat', 'block_vitrina'));
        } else if ($status === 'abouttostart' || $status === 'notstarted') {
            $timeinfo = userdate($topstarttime, get_string('meetingtooltip_datetimeformat', 'block_vitrina'));
        } else if ($status === 'finished') {
            $timeinfo = userdate($topendtime, get_string('meetingtooltip_datetimeformat', 'block_vitrina'));
        } else if ($status === 'ready') {
            $timeinfo = get_string('meetingtimeinfo_recurringnotime', 'block_vitrina');
        } else {
            $timeinfo = '';
        }

        $course->hasmeetingtimeinfo = !empty($timeinfo);
        $course->meetingtimeinfo = $timeinfo;
    }

    /**
     * Load the course type information (based on the first configured dropdown custom field).
     *
     * @param object      $course Course object.
     * @param string|null $sort   Active sort key, used to append a matching date to the hover title.
     * @return void
     */
    protected static function load_coursetype_for_course(object $course, ?string $sort = null): void {
        // Resolve and cache the field used as course type.
        if (self::$coursetypefield === null) {
            $customfields = self::get_configuredcustomfields();

            self::$coursetypefield = false;

            foreach ($customfields as $field) {
                if ($field->type === 'select' || $field->type === 'multiselect') {
                    self::$coursetypefield = $field;
                    break;
                }
            }
        }

        $field = self::$coursetypefield;
        $courseurlfield = self::get_courseurlfield();
        $contentsfield = self::get_contentsfield();

        if ($field === false && !$courseurlfield && !$contentsfield) {
            // No suitable custom field configured.
            $course->hascoursetype = false;
            $course->hascourseurl = false;
            $course->courseurl = null;
            $course->hascoursedetail = false;
            return;
        }

        // Use core customfield API to load every custom field value for the
        // course with a single query (no per-field queries are needed).
        $handler = \core_customfield\handler::get_handler('core_course', 'course');
        if (!$handler) {
            $course->hascoursetype = false;
            $course->hascourseurl = false;
            $course->courseurl = null;
            $course->hascoursedetail = false;
            return;
        }

        $datas = $handler->get_instance_data($course->id);

        // Reuse the already loaded data to resolve the custom redirect url.
        $course->hascourseurl = false;
        $course->courseurl = null;
        if ($courseurlfield) {
            foreach ($datas as $data) {
                if ((int)$data->get_field()->get('id') === (int)$courseurlfield->id) {
                    $courseurl = trim((string)$data->get_value());
                    if ($courseurl !== '') {
                        $course->courseurl = self::build_courseurl($courseurl, $course->id);
                        $course->hascourseurl = true;
                    }
                    break;
                }
            }
        }

        // Reuse the already loaded data to decide whether the course detail
        // menu must be shown (only when the contents custom field has content).
        $course->hascoursedetail = false;
        if ($contentsfield) {
            foreach ($datas as $data) {
                if ((int)$data->get_field()->get('id') === (int)$contentsfield->id) {
                    $course->hascoursedetail = (trim((string)$data->get_value()) !== '');
                    break;
                }
            }
        }

        if ($field === false) {
            // No suitable field configured for the course type display.
            $course->hascoursetype = false;
            return;
        }

        $label = '';
        $codevalue = '';
        $codefield = self::get_codefield();
        foreach ($datas as $data) {
            $fieldid = (int)$data->get_field()->get('id');

            if ($fieldid === (int)$field->id) {
                $value = $data->export_value();
                if (is_string($value)) {
                    $value = trim($value);
                }

                if (!empty($value)) {
                    $label = (string)$value;
                }
            }

            if ($codefield && $fieldid === (int)$codefield->id) {
                $value = $data->export_value();
                if (is_string($value)) {
                    $value = trim($value);
                }

                if (!empty($value)) {
                    $codevalue = (string)$value;
                }
            }
        }

        // Build a localised title based on the course category, if available.
        $categorytitle = '';
        try {
            $category = \core_course_category::get($course->category, IGNORE_MISSING, true);
            if ($category) {
                $catname = $category->get_nested_name(false, ' \ ');
                $categorytitle = get_string('coursetype_category_title', 'block_vitrina', $catname);
            }
        } catch (\moodle_exception $e) {
            // Ignore and leave $categorytitle empty.
        }

        // Append course tags information (if any) below the category line in
        // the hover title. Multiple tags are separated by " | ".
        // A tag containing "直播" or "live" can also drive the course type
        // label and the video-camera icon (see below).
        $tagstitle = '';
        $livetag = '';
        if (\core_tag_tag::is_enabled('core', 'course')) {
            $tags = \core_tag_tag::get_item_tags_array('core', 'course', $course->id);
            if (!empty($tags)) {
                $tagnames = array_values($tags);
                $tagstitle = get_string('coursetype_tags_title', 'block_vitrina', implode(' | ', $tagnames));
                if ($livetag === '') {
                    foreach ($tagnames as $tagname) {
                        $normtag = \core_text::strtolower(trim($tagname));
                        if (strpos($normtag, '直播') !== false || strpos($normtag, 'live') !== false) {
                            $livetag = (string)$tagname;
                            break;
                        }
                    }
                }
            }
        }

        $codetitle = '';
        if ($codevalue !== '') {
            $codetitle = get_string('coursetype_code_title', 'block_vitrina', $codevalue);
        }

        // When the active sort is date based, append the matching course date
        // so the hover title reflects the same field used for ordering. For
        // every other sort, still append the course start date as a fallback.
        $datetitle = '';
        if ($sort !== null) {
            switch ($sort) {
                case 'startdate':
                    $datetitle = get_string('coursetype_startdate_title', 'block_vitrina',
                        userdate($course->startdate, get_string('strftimedate', 'langconfig')));
                    break;
                case 'finishdate':
                    $datevalue = empty($course->enddate)
                        ? get_string('never')
                        : userdate($course->enddate, get_string('strftimedate', 'langconfig'));
                    $datetitle = get_string('coursetype_finishdate_title', 'block_vitrina', $datevalue);
                    break;
                case 'timecreated':
                    $datetitle = get_string('coursetype_timecreated_title', 'block_vitrina',
                        userdate($course->timecreated, get_string('strftimedatetime', 'langconfig')));
                    break;
                case 'timemodified':
                    $datetitle = get_string('coursetype_timemodified_title', 'block_vitrina',
                        userdate($course->timemodified, get_string('strftimedatetime', 'langconfig')));
                    break;
                default:
                    // Non date-based sorts (default, alphabetically, code,
                    // meetingstart) still show the course start date on hover.
                    $datetitle = get_string('coursetype_startdate_title', 'block_vitrina',
                        userdate($course->startdate, get_string('strftimedate', 'langconfig')));
                    break;
            }
        }

        $fulltitle = $categorytitle;
        if ($tagstitle !== '') {
            $fulltitle = $fulltitle !== '' ? ($fulltitle . "\n" . $tagstitle) : $tagstitle;
        }
        if ($codetitle !== '') {
            $fulltitle = $fulltitle !== '' ? ($fulltitle . "\n" . $codetitle) : $codetitle;
        }
        if ($datetitle !== '') {
            $fulltitle = $fulltitle !== '' ? ($fulltitle . "\n" . $datetitle) : $datetitle;
        }

        if ($livetag !== '') {
            // A course tag containing "直播"/"live" drives both the label text
            // and the video-camera icon, taking precedence over the field value.
            $course->hascoursetype = true;
            $course->coursetype = $livetag;
            $course->coursetypeiconhtml = self::get_coursetype_icon_html('', $fulltitle, 'video-camera');
            return;
        }

        if ($label === '') {
            // Field is configured but this course has no explicit value.
            // Still expose a generic course-type icon with an empty label
            // so that templates can always render the icon, but with the
            // course category shown in the title on hover.
            $course->hascoursetype = true;
            $course->coursetype = '';
            $course->coursetypeiconhtml = self::get_coursetype_icon_html('', $fulltitle);
            return;
        }

        $course->hascoursetype = true;
        $course->coursetype = $label;
        $course->coursetypeiconhtml = self::get_coursetype_icon_html($label, $fulltitle);
    }

    /**
     * Append the course id to the base url stored in the course_url custom field.
     *
     * @param string $baseurl Base url from the custom field value.
     * @param int $courseid Course id.
     * @return string Final url with the course id appended.
     */
    protected static function build_courseurl(string $baseurl, int $courseid): string {
        if (substr($baseurl, -3) === 'id=') {
            // Field already ends with "id=", append the course id directly.
            $baseurl = $baseurl . $courseid;
        } else if (strpos($baseurl, '?') !== false) {
            // Field already contains query parameters, append with "&id=".
            $baseurl = $baseurl . '&id=' . $courseid;
        } else {
            // No query parameters, append with "?id=".
            $baseurl = $baseurl . '?id=' . $courseid;
        }

        return $baseurl;
    }

    /**
     * Get icon HTML for a given course type label.
     *
    * @param string $label Course type label.
    * @param string|null $title Optional hover title (e.g. course category label).
     * @return string Safe HTML snippet with a Boost/FontAwesome icon.
     */
    protected static function get_coursetype_icon_html(string $label, ?string $title = null, string $forceicon = ''): string {
        // Normalise label for matching.
        $norm = \core_text::strtolower(trim($label));

        // Default icon.
        $icon = 'book';

        // If an explicit icon was requested (e.g. a "live" tag matched), use it
        // directly instead of running the keyword heuristics below.
        if ($forceicon !== '') {
            $icon = $forceicon;
        } else if (strpos($norm, '电子') !== false || strpos($norm, '线上') !== false ||
                strpos($norm, '网课') !== false || strpos($norm, 'online') !== false ||
                strpos($norm, 'e-learning') !== false || strpos($norm, 'elearning') !== false) {
            $icon = 'desktop';
        } else if (strpos($norm, '直播') !== false || strpos($norm, 'live') !== false) {
            $icon = 'video-camera';
        } else if (strpos($norm, '线下') !== false || strpos($norm, '面授') !== false ||
                strpos($norm, 'offline') !== false || strpos($norm, 'classroom') !== false) {
            $icon = 'users';
        }

        $icon = preg_replace('/[^a-z0-9\-]/', '', $icon);

        // Optional title for hover, for example: "Course category: XX".
        $title = $title ?? '';
        $titleattr = '';
        if ($title !== '') {
            $titleattr = ' title="' . s($title) . '"';
        }

        // Use Boost/FontAwesome icon classes.
        return '<span class="vitrina-course-type-icon"' . $titleattr . '><i class="icon fa fa-' . $icon . ' fa-fw" aria-hidden="true"></i></span>';
    }

    /**
     * Define if premium features are available.
     *
     * @return boolean
     */
    public static function premium_available(): bool {

        $premiumfield = self::get_premiumfield();
        return $premiumfield ? true : false;
    }

    /**
     * Get the payment field.
     *
     * @return object The payment field.
     */
    public static function get_payfield(): ?object {
        global $DB;

        if (!self::$cachedpayfield) {
            $paymenturlfield = get_config('block_vitrina', 'paymenturl');
            if (!empty($paymenturlfield)) {
                self::$cachedpayfield = $DB->get_record('customfield_field', ['id' => $paymenturlfield]);
            }
        }

        return self::$cachedpayfield ?? null;
    }

    /**
     * Get the premium field.
     *
     * @return object The premium field.
     */
    public static function get_premiumfield(): ?object {
        global $DB;

        if (!self::$cachedpremiumfield) {
            $premiumfield = get_config('block_vitrina', 'premiumcoursefield');
            if (!empty($premiumfield)) {
                self::$cachedpremiumfield = $DB->get_record('customfield_field', ['id' => $premiumfield]);
            }
        }

        return self::$cachedpremiumfield ?? null;
    }

    /**
     * Get the code field for sorting.
     *
     * @return object The code field.
     */
    public static function get_codefield(): ?object {
        global $DB;

        if (!self::$cachedcodefield) {
            $codefield = get_config('block_vitrina', 'codefield');
            if (!empty($codefield)) {
                self::$cachedcodefield = $DB->get_record('customfield_field', ['id' => $codefield]);
            }
        }

        return self::$cachedcodefield ?? null;
    }

    /**
     * Get the custom field with shortname 'course_url'.
     *
     * @return object|null The course url field.
     */
    public static function get_courseurlfield(): ?object {
        global $DB;

        if (self::$cachedcourseurlfield === null) {
            self::$cachedcourseurlfield = false;

            $sql = "SELECT cf.* FROM {customfield_field} cf " .
            " INNER JOIN {customfield_category} cc ON cc.id = cf.categoryid AND cc.component = 'core_course'" .
            " WHERE cf.shortname = :shortname";
            $field = $DB->get_record_sql($sql, ['shortname' => 'course_url'], IGNORE_MULTIPLE);
            if ($field) {
                self::$cachedcourseurlfield = $field;
            }
        }

        return self::$cachedcourseurlfield ?: null;
    }

    /**
     * Get the custom field with shortname 'contents' (the Showcase content field).
     *
     * @return object|null The contents field.
     */
    public static function get_contentsfield(): ?object {
        global $DB;

        if (self::$cachedcontentsfield === null) {
            self::$cachedcontentsfield = false;

            $sql = "SELECT cf.* FROM {customfield_field} cf " .
            " INNER JOIN {customfield_category} cc ON cc.id = cf.categoryid AND cc.component = 'core_course'" .
            " WHERE cf.shortname = :shortname";
            $field = $DB->get_record_sql($sql, ['shortname' => 'contents'], IGNORE_MULTIPLE);
            if ($field) {
                self::$cachedcontentsfield = $field;
            }
        }

        return self::$cachedcontentsfield ?: null;
    }

    /**
     * Define if the current or received user is premium.
     *
     * @param stdClass $user User object.
     * @return boolean True if the user is premium.
     */
    public static function is_user_premium($user = null): bool {

        if (self::$isuserpremium !== null) {
            return self::$isuserpremium;
        }

        $membership = self::type_membership($user);

        return $membership ? true : false;
    }

    /**
     * Return the user membership type.
     *
     * @param stdClass $user User object.
     * @return string|null If the user is premium return the type of membership or null if not.
     */
    public static function type_membership($user = null): ?string {
        global $USER, $DB;

        if (self::$isuserpremium !== null) {
            return self::$usermembership;
        }

        if (!$user) {
            $user = $USER;
        }

        $premiumfieldid = get_config('block_vitrina', 'premiumfield');
        $premiumvalue = get_config('block_vitrina', 'premiumvalue');

        // If the premium field and value are set, check if the user is premium.
        // It overrides the "Course to read premium users" setting.
        if (!empty($premiumfieldid) && !empty($premiumvalue)) {
            $premiumfield = $DB->get_field('user_info_field', 'shortname', ['id' => $premiumfieldid]);

            if (!empty($premiumfield)) {
                if (isset($user->profile[$premiumfield]) && $user->profile[$premiumfield] == $premiumvalue) {
                    self::$isuserpremium = true;
                    self::$usermembership = self::PREMIUMBYFIELD;
                    return self::$usermembership;
                }
            }
        }

        // If the user is enrolled in the "Course to read premium users" is a premium user.
        $premiumcourseid = get_config('block_vitrina', 'premiumenrolledcourse');
        if (!empty($premiumcourseid)) {
            // Check if the user is enrolled in the premium course.
            if (is_enrolled(\context_course::instance($premiumcourseid), $user->id, '', true)) {
                self::$isuserpremium = true;
                self::$usermembership = self::PREMIUMBYCOURSE;
                return self::$usermembership;
            }
        }

        // If the user is in the cohort to premium users.
        $premiumcohort = get_config('block_vitrina', 'premiumcohort');
        if (!empty($premiumcohort)) {
            if (cohort_is_member($premiumcohort, $USER->id)) {
                self::$isuserpremium = true;
                self::$usermembership = self::PREMIUMBYCOHORT;
                return self::$usermembership;
            }
        }

        self::$isuserpremium = false;
        return null;
    }

    /**
     * Get the course preview image.
     *
     * @param \stdClass $course Course object.
     * @return string Image url.
     */
    public static function get_courseimage($course): string {
        global $CFG, $OUTPUT;

        // Load the central storage URL resolver when the plugin is available.
        $centralstoragelib = $CFG->dirroot . '/repository/centralstorage/locallib.php';
        if (is_readable($centralstoragelib)) {
            require_once($centralstoragelib);
        }

        $coursefull = new \core_course_list_element($course);

        $localimagefile = null;
        $fallbackimagefile = null;

        foreach ($coursefull->get_course_overviewfiles() as $file) {
            $isimage = $file->is_valid_image();
            $mimetype = (string)$file->get_mimetype();

            // CDN-backed course covers store the original URL in source metadata.
            $sourcemetadata = json_decode((string)$file->get_source(), true);

            if (
                is_array($sourcemetadata)
                && ($sourcemetadata['storage'] ?? '') === 'centralstorage_cdn'
                && !empty($sourcemetadata['source'])
                && function_exists('repository_centralstorage_public_url')
            ) {
                $contenttype = (string)($sourcemetadata['contenttype'] ?? $mimetype);

                if (
                    $isimage
                    || strpos($mimetype, 'image/') === 0
                    || strpos($contenttype, 'image/') === 0
                ) {
                    // Supports both absolute CDN URLs and relative R2 object paths.
                    $cdnurl = \repository_centralstorage_public_url(
                        (string)$sourcemetadata['source'],
                        'cloudflare',
                        'image'
                    );

                    $scheme = strtolower((string)parse_url($cdnurl, PHP_URL_SCHEME));
                    if (in_array($scheme, ['http', 'https'], true)) {
                        return $cdnurl;
                    }
                }
            }

            // Remember the first valid Moodle image as a fallback.
            if ($localimagefile === null && $isimage) {
                $localimagefile = $file;
            }

            // Some valid images may fail Moodle's is_valid_image() check.
            if (
                $fallbackimagefile === null
                && strpos($mimetype, 'image/') === 0
            ) {
                $fallbackimagefile = $file;
            }
        }

        // No usable CDN original: fall back to the Moodle local image.
        $selectedfile = $localimagefile ?? $fallbackimagefile;

        if ($selectedfile !== null) {
            $urlpath = '/' . $selectedfile->get_contextid()
                . '/' . $selectedfile->get_component()
                . '/' . $selectedfile->get_filearea()
                . $selectedfile->get_filepath()
                . $selectedfile->get_filename();

            return (string)\moodle_url::make_file_url(
                $CFG->wwwroot . '/pluginfile.php',
                $urlpath,
                false
            );
        }

        // No course overview image: retain the existing configured fallback.
        $type = get_config('block_vitrina', 'coverimagetype');

        switch ($type) {
            case 'generated':
                return (string)$OUTPUT->get_generated_image_for_id($course->id);

            case 'none':
                return '';

            default:
                return (string)new \moodle_url(
                    $CFG->wwwroot . '/blocks/vitrina/pix/'
                    . (self::$large ? 'course' : 'course_small')
                    . '.png'
                );
        }
    }

    /**
     * Get the course banner image for the detail page.
     *
     * Dedicated course header image first (theme_boost_union/courseheaderimage),
     * then fall back to the course cover image. Both try the CDN original first.
     *
     * @param \stdClass $course Course object.
     * @return string Image url.
     */
    public static function get_coursebanner($course): string {
        global $CFG;

        // Load the central storage URL resolver when the plugin is available.
        $centralstoragelib = $CFG->dirroot . '/repository/centralstorage/locallib.php';
        if (is_readable($centralstoragelib)) {
            require_once($centralstoragelib);
        }

        // First try the dedicated course header image.
        try {
            $coursecontext = \context_course::instance($course->id);
            $fs = get_file_storage();
            $files = $fs->get_area_files(
                $coursecontext->id,
                'theme_boost_union',
                'courseheaderimage',
                0,
                'itemid',
                false
            );
        } catch (\Exception $e) {
            $files = [];
        }

        $headerfile = reset($files);

        if ($headerfile) {
            $isimage = $headerfile->is_valid_image();
            $mimetype = (string)$headerfile->get_mimetype();

            $sourcemetadata = json_decode((string)$headerfile->get_source(), true);

            if (
                is_array($sourcemetadata)
                && ($sourcemetadata['storage'] ?? '') === 'centralstorage_cdn'
                && !empty($sourcemetadata['source'])
                && function_exists('repository_centralstorage_public_url')
            ) {
                $contenttype = (string)($sourcemetadata['contenttype'] ?? $mimetype);

                if ($isimage || strpos($mimetype, 'image/') === 0 || strpos($contenttype, 'image/') === 0) {
                    $cdnurl = \repository_centralstorage_public_url(
                        (string)$sourcemetadata['source'],
                        'cloudflare',
                        'image'
                    );

                    $scheme = strtolower((string)parse_url($cdnurl, PHP_URL_SCHEME));
                    if (in_array($scheme, ['http', 'https'], true)) {
                        return $cdnurl;
                    }
                }
            }

            // Local pluginfile fallback for the dedicated header image.
            $urlpath = '/' . $headerfile->get_contextid()
                . '/' . $headerfile->get_component()
                . '/' . $headerfile->get_filearea()
                . $headerfile->get_filepath()
                . $headerfile->get_filename();

            return (string)\moodle_url::make_file_url(
                $CFG->wwwroot . '/pluginfile.php',
                $urlpath,
                false
            );
        }

        // No dedicated header image: fall back to the course cover image logic.
        return self::get_courseimage($course);
    }

    /**
     * Include a CSS file according the current used template.
     *
     * @return void
     */
    public static function include_templatecss(int $instanceid = 0) {

        global $CFG, $PAGE;

        // $template = get_config('block_vitrina', 'templatetype');
        $template = \block_vitrina\output\main::get_config_ex( $instanceid?:0,'block_vitrina', 'templatetype');

        $csspath = $CFG->dirroot . '/blocks/vitrina/templates/' . $template . '/styles.css';

        // If the template is not the default and a templace CSS file exist, include the CSS file.
        if ($template != 'default' && file_exists($csspath)) {
            $PAGE->requires->css('/blocks/vitrina/templates/' . $template . '/styles.css');
        }
    }

    /**
     * Generate a unique id for block instance.
     *
     * @return string Unique identifier.
     */
    public static function get_uniqueid() {
        $uniqueid = 'block_vitrina_' . self::$instancescounter;
        self::$instancescounter++;

        return $uniqueid;
    }

    /**
     * Get the available courses views.
     */
    public static function get_courses_views(): array {

        $availablesorting = self::COURSES_VIEWS;

        $ratemanager = self::get_ratemanager();
        $ratingavailable = $ratemanager::rating_available();

        if (!$ratingavailable) {
            // Remove the greats value if the rate feature is not available.
            if (($key = array_search('greats', $availablesorting)) !== false) {
                unset($availablesorting[$key]);
            }
        }

        if (!self::premium_available()) {
            if (($key = array_search('premium', $availablesorting)) !== false) {
                unset($availablesorting[$key]);
            }
        }

        return $availablesorting;
    }

    /**
     * Get courses by view.
     *
     * @param string $view The view key.
     * @param array $categoriesids The categories ids.
     * @param array $filters A filters objects list with type and value.
     * @param string $sort The sort.
     * @param string $sortdirection The sort direction (asc or desc).
     * @param int $amount The amount of courses to get.
     * @param int $initial From where to start counting the next courses to get.
     * @return array The courses list.
     */
    public static function get_courses_by_view(
        string $view = 'default',
        array $categoriesids = [],
        array $filters = [],
        string $sort = '',
        string $sortdirection = 'asc',
        int $amount = 0,
        int $initial = 0
    ): array {
        global $DB, $CFG;

        // The categories configured to be excluded (and their descendants)
        // are excluded from the courses query.
        $excludedids = self::get_exclude_categories_ids();

        $availableviews = self::get_courses_views();
        if (!in_array($view, $availableviews)) {
            $view = 'default';
        }

        if (empty($sort) || !in_array($sort, self::COURSES_SORTS)) {
            $sort = get_config('block_vitrina', 'sortbydefault');
        }

        // Validate and set sort direction.
        $sortdirection = strtoupper($sortdirection);
        if (!in_array($sortdirection, ['ASC', 'DESC'])) {
            $sortdirectionconfig = get_config('block_vitrina', 'sortdirection');
            $sortdirection = ($sortdirectionconfig === 'desc') ? 'DESC' : 'ASC';
        }

        if (empty($amount)) {
            $amount = get_config('block_vitrina', 'singleamount');
        }

        if (count($categoriesids) == 0) {
            $categories = get_config('block_vitrina', 'categories');
            $catslist = explode(',', $categories);
            foreach ($catslist as $catid) {
                if (is_numeric($catid)) {
                    $categoriesids[] = (int) trim($catid);
                }
            }
        }

        $courses = [];
        $select = 'c.visible = 1 AND c.id <> :siteid AND (c.enddate > :now OR c.enddate = 0)';
        $params = ['siteid' => SITEID, 'now' => time()];

        // Add categories filter.
        if (count($categoriesids) > 0) {
            [$selectincats, $paramsincats] = $DB->get_in_or_equal($categoriesids, SQL_PARAMS_NAMED, 'categories');
            $params += $paramsincats;
            $select .= ' AND category ' . $selectincats;
        }
        // End of categories filter.

        // Exclude the categories configured to be hidden from the catalog
        // (including their descendants).
        if (count($excludedids) > 0) {
            [$selectnotexcl, $paramsnotexcl] = $DB->get_in_or_equal($excludedids, SQL_PARAMS_NAMED, 'excludecat', false);
            $params = array_merge($params, $paramsnotexcl);
            $select .= ' AND category ' . $selectnotexcl;
        }

        $joincustomfields = '';
        $customfields = self::get_configuredcustomfields();

        // Add filters.
        foreach ($filters as $filter) {
            switch ($filter['type']) {
                case 'fulltext':
                    $text = trim(implode('%', $filter['values']));

                    if (!empty($text)) {
                        $text = $DB->sql_like_escape($text);
                        $text = str_replace(' ', '%', $text);

                        // To search in basic course fields.
                        $fieldstosearch = $DB->sql_concat_join("' '", ['c.fullname', 'c.shortname', 'c.summary']);
                        $like = $DB->sql_like($fieldstosearch, ':text', false);
                        $select .= ' AND ' . $like;
                        $params['text'] = '%' . $text . '%';

                        // To search in custom fields.
                        $like = $DB->sql_like('cfd.value', ':cftext', false);
                        $params['cftext'] = '%' . $text . '%';

                        $joincustomfields .= " LEFT JOIN {customfield_data} cfd ON c.id = cfd.instanceid AND " . $like;
                    }

                    break;
                case 'tags':
                    // Filter courses by matching course tags.
                    $tagids = array_map('intval', $filter['values']);
                    $tagids = array_filter($tagids);

                    if (count($tagids) > 0 && \core_tag_tag::is_enabled('core', 'course')) {
                        [$selectintags, $paramsintags] = $DB->get_in_or_equal($tagids, SQL_PARAMS_NAMED, 'tagid');
                        $params = array_merge($params, $paramsintags);

                        $joincustomfields .= " INNER JOIN {tag_instance} ti ON ti.component = 'core' " .
                            "AND ti.itemtype = 'course' AND ti.itemid = c.id AND ti.tagid " . $selectintags;
                    }

                    break;
                case 'langs':
                    $langs = $filter['values'];
                    $defaultlang = $CFG->lang;

                    if (in_array($defaultlang, $langs)) {
                        $langs[] = '';
                    } else {
                        // Remove empty values.
                        $langs = array_filter($langs);
                    }

                    if (count($langs) > 0) {
                        [$selectinlangs, $paramsinlangs] = $DB->get_in_or_equal($langs, SQL_PARAMS_NAMED, 'langs');
                        $params = array_merge($params, $paramsinlangs);
                        $select .= ' AND c.lang ' . $selectinlangs;
                    }

                    break;
                default:
                    // Custom fields filters values.

                    // Cast to int.
                    $customfieldid = (int) $filter['type'];

                    if (empty($customfieldid)) {
                        break;
                    }

                    // By security. Only allow to filter by selected custom fields.
                    if (!isset($customfields[$customfieldid])) {
                        break;
                    }

                    $currentfield = $customfields[$customfieldid];

                    $values = array_map('intval', $filter['values']);

                    // If all values are selected, not include in filter.
                    if ($currentfield->type == 'checkbox' && in_array(0, $values) && in_array(1, $values)) {
                        break;
                    }

                    $orifnull = '';

                    $alias = 'cfdf' . $customfieldid;
                    $prefix = 'byfield' . $customfieldid;

                    if ($currentfield->type == 'multiselect') {
                        $select .= " AND (";
                        $elements = [];
                        foreach ($values as $key => $value) {
                            $elementkey = $prefix . '_' . $key;
                            // Multiselect values are stored between 0 and 1, so we need to decrease the value by 1 to search.
                            // The select value are the position in the list, starting by 1. Select is the default value.
                            $value = (int)$value - 1;
                            $elements[] = $DB->sql_like($DB->sql_concat("','", $alias . '.value', "','"), ':' . $elementkey);
                            $params[$elementkey] = '%' . $value . '%';
                        }
                        $select .= implode(' OR ', $elements) . ')';
                    } else {
                        [$selectin, $paramsin] = $DB->get_in_or_equal($values, SQL_PARAMS_NAMED, $prefix);

                        // Include "is null" if it is a checkbox and include the 0/not value.
                        if ($currentfield->type == 'checkbox' && in_array(0, $values)) {
                            $prefix = 'bynf' . $customfieldid;
                            [$selectnull, $paramsnull] = $DB->get_in_or_equal([], SQL_PARAMS_NAMED, $prefix, true, null);
                            $orifnull = " OR $alias.id " . $selectnull;
                            $params = array_merge($params, $paramsnull);
                        }

                        $select .= " AND ($alias.intvalue " . $selectin . $orifnull . ')';

                        $params = array_merge($params, $paramsin);
                    }

                    $joincustomfields .= " LEFT JOIN {customfield_data} $alias ON " .
                                        " c.id = $alias.instanceid AND $alias.fieldid = :fieldid$customfieldid";
                    $params['fieldid' . $customfieldid] = $customfieldid;

                    break;
            }
        }
        // End of filters.

        $sql = '';
        $specialfields = '';

        // Create the order by according the sort.
        switch ($sort) {
            case 'startdate':
                $sortby = "c.startdate $sortdirection";
                break;
            case 'finishdate':
                // For finish date, we need special handling
                if ($sortdirection === 'ASC') {
                    $sortby = 'endtype ASC, c.enddate ASC, c.startdate DESC';
                } else {
                    $sortby = 'endtype DESC, c.enddate DESC, c.startdate ASC';
                }
                $specialfields = ", CASE WHEN c.enddate = 0 THEN 2 ELSE 1 END AS endtype";
                break;
            case 'alphabetically':
                $sortby = "c.fullname $sortdirection";
                break;
            case 'code':
                $codefield = self::get_codefield();
                if ($codefield) {
                    // Join to code custom field and sort by it
                    $joincustomfields .= " LEFT JOIN {customfield_data} cfd_code ON " .
                                        " c.id = cfd_code.instanceid AND cfd_code.fieldid = :codefielidid";
                    $params['codefielidid'] = $codefield->id;
                    $sortby = "cfd_code.value $sortdirection";
                } else {
                    // If code field not configured, use default sort
                    $sortby = "c.sortorder $sortdirection";
                }
                break;
            case 'meetingstart':
                // Promote courses with an upcoming or in-progress Zoom meeting to the top.
                // Both groups are then ordered by the default course order.
                $zoommoduleid = null;
                if (file_exists($CFG->dirroot . '/mod/zoom/version.php')) {
                    $zoommoduleid = (int)$DB->get_field('modules', 'id', ['name' => 'zoom']);
                }

                if ($zoommoduleid) {
                    $params['meetingnow'] = time();
                    $params['zoommoduleid'] = $zoommoduleid;

                    $joincustomfields .= " LEFT JOIN (
                        SELECT cmz.course AS courseid, MIN(e.timestart) AS meetingstart
                          FROM {course_modules} cmz
                          JOIN {zoom} z ON z.id = cmz.instance
                          JOIN {event} e ON e.modulename = 'zoom' AND e.instance = z.id
                                       AND (e.timestart + e.timeduration) >= :meetingnow
                         WHERE cmz.module = :zoommoduleid AND cmz.visible = 1
                         GROUP BY cmz.course
                    ) ms ON ms.courseid = c.id";

                    $specialfields = ", CASE WHEN ms.meetingstart IS NULL THEN 1 ELSE 0 END AS meetingnull";
                    $sortby = "meetingnull ASC, c.sortorder $sortdirection";
                } else {
                    $sortby = "c.sortorder $sortdirection";
                }
                break;
            case 'timecreated':
                $sortby = "c.timecreated $sortdirection";
                break;
            case 'timemodified':
                $sortby = "c.timemodified $sortdirection";
                break;
            default:
                $sortby = "c.sortorder $sortdirection";
        }

        switch ($view) {
            case 'greats':
                $ratemanager = self::get_ratemanager();
                [$ratingfield, $totalfield, $joinrate] = array_values($ratemanager::sql_map());

                $sql = "SELECT DISTINCT c.*, $ratingfield AS rating, $totalfield AS ratings " .
                            " FROM {course} c " .
                            $joinrate . ' ' .
                            $joincustomfields .
                            " WHERE " . $select .
                            " GROUP BY c.id HAVING rating > 3 " .
                            " ORDER BY rating DESC";
                break;
            case 'premium':
                $premiumfield = self::get_premiumfield();

                if ($premiumfield) {
                    $params['fieldid'] = $premiumfield->id;

                    $sql = "SELECT DISTINCT c.* $specialfields " .
                        " FROM {course} c" .
                        " INNER JOIN {customfield_data} cd ON cd.fieldid = :fieldid AND cd.value = '1' AND cd.instanceid = c.id" .
                        $joincustomfields .
                        " WHERE " . $select .
                        " ORDER BY " . $sortby;
                }
                break;
            case 'recents':
                $select .= ' AND c.startdate > :nowtostart';
                $params['nowtostart'] = time();
                // Not break, continue to default.
            default:
                $sql = "SELECT DISTINCT c.* $specialfields " .
                        " FROM {course} c" .
                        $joincustomfields .
                        " WHERE " . $select .
                        " ORDER BY " . $sortby;
        }

        if (!empty($sql)) {
            $courses = $DB->get_records_sql($sql, $params, $initial, $amount);
        }

        return $courses;
    }

    /**
     * Get the icont list for views tabs.
     *
     * @return array The icons list.
     */
    public static function get_views_icons(): array {

        if (!empty(self::$viewsicons)) {
            return self::$viewsicons;
        }

        $customicons = get_config('block_vitrina', 'viewsicons');

        $icons = [
            'default' => 'a/view_icon_active',
            'greats' => 't/emptystar',
            'premium' => 'i/badge',
            'recents' => 'i/calendareventtime',
        ];

        if (!empty($customicons)) {
            $lines = explode("\n", $customicons);

            foreach ($lines as $line) {
                $line = trim($line);
                $options = explode('=', $line);
                if (count($options) == 2) {
                    $icons[trim($options[0])] = trim($options[1]);
                }
            }
        }

        self::$viewsicons = $icons;

        return $icons;
    }

    /**
     * Define if show icons in tabs views.
     *
     * @return bool If show icons.
     */
    public static function show_tabicon(): bool {

        if (self::$showicons !== null) {
            return self::$showicons;
        }

        // Tabs config view.
        $tabview = get_config('block_vitrina', 'tabview');

        self::$showicons = !empty($tabview) ? $tabview !== 'showtext' : false;

        return self::$showicons;
    }

    /**
     * Define if show the text in tabs views.
     *
     * @return bool If show the text.
     */
    public static function show_tabtext(): bool {

        if (self::$showtext !== null) {
            return self::$showtext;
        }

        // Tabs config view.
        $tabview = get_config('block_vitrina', 'tabview');

        self::$showtext = !empty($tabview) ? $tabview !== 'showicon' : false;

        return self::$showtext;
    }

    /**
     * Get the available languages list.
     *
     * @param array $selectedlist The selected languages.
     * @return array The languages list.
     */
    public static function get_languages(array $selectedlist = []): array {
        $langs = get_string_manager()->get_list_of_translations();

        $response = [];

        foreach ($langs as $lang => $name) {
            $selected = in_array($lang, $selectedlist);
            $response[] = [
                'value' => $lang,
                'label' => $name,
                'selected' => $selected,
            ];
        }

        return $response;
    }

    /**
     * Get the categories ids configured to be excluded from the catalog,
     * expanding each selected category to include all of its descendants.
     *
     * @return array The category ids (including descendants) to exclude.
     */
    public static function get_exclude_categories_ids(): array {
        global $DB;

        $excluded = get_config('block_vitrina', 'excludecategories');

        if (empty($excluded)) {
            return [];
        }

        $ids = array_filter(array_map('intval', explode(',', $excluded)));

        if (empty($ids)) {
            return [];
        }

        // Expand each configured category to include itself and all of its
        // descendant categories. The "path" field stores the full hierarchy
        // path (e.g. /1/5/8), so a category matches if it is one of the
        // configured ids or its path contains one of them.
        $params = [];
        [$insql, $inparams] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED, 'exclude');
        $params = array_merge($params, $inparams);

        $where = ' id ' . $insql;
        $paramsincr = 0;
        foreach ($ids as $excludeid) {
            $param = 'excludepath' . (++$paramsincr);
            $where .= ' OR path LIKE :' . $param;
            $params[$param] = '%/' . $excludeid . '/%';
        }

        $sql = "SELECT id FROM {course_categories} WHERE (" . $where . ")";
        $rows = $DB->get_fieldset_sql($sql, $params);

        return array_map('intval', $rows);
    }

    /**
     * Get the available categories list.
     *
     * @param array $selectedlist The selected categories.
     * @param bool $nested If return the categories in a nested way.
     * @return array The categories list.
     */
    public static function get_categories(array $selectedlist = [], bool $nested = false): array {
        global $DB;

        // The categories configured to be excluded (and their descendants)
        // are removed from the tree so they are not shown in the catalog.
        $excludedids = self::get_exclude_categories_ids();

        $select = 'visible = 1';
        $params = [];

        if (count($excludedids) > 0) {
            [$selectnotin, $paramsnotin] = $DB->get_in_or_equal($excludedids, SQL_PARAMS_NAMED, 'notexclude', false);
            $select .= ' AND id ' . $selectnotin;
            $params = array_merge($params, $paramsnotin);
        }

        $categories = $DB->get_records_select('course_categories', $select, $params, 'sortorder ASC');

        $response = [];

        foreach ($categories as $category) {
            $selected = in_array($category->id, $selectedlist);
            $node = (object)[
                'value' => $category->id,
                'label' => format_string($category->name, true),
                'selected' => $selected,
                'haschilds' => false,
                'childs' => [],
                'indent' => 0,
            ];

            if ($nested && $category->parent) {
                $parents = explode('/', $category->path);

                // Search the most parent category.
                $tosearch = $response;
                $root = null;
                $indent = 0;
                foreach ($parents as $parentid) {
                    if ($parentid == $category->id) {
                        continue;
                    }

                    foreach ($tosearch as $element) {
                        if ($element->value == $parentid) {
                            $indent++;
                            $root = $element;
                            $root->haschilds = true;
                            $tosearch = $root->childs;
                            break;
                        }
                    }
                }

                $node->indent = $indent;
                // Add the category to the more close parent.
                if ($root) {
                    $root->childs[] = $node;
                } else {
                    $response[] = $node;
                }
            } else {
                $response[] = $node;
            }
        }

        return $response;
    }

    /**
     * Get the available custom fields to filter.
     *
     * @param array $selectedvalues The selected values.
     * @return array The custom fields to filter.
     */
    public static function get_customfieldsfilters(array $selectedvalues = []): array {
        global $DB;

        $filtercontrols = [];

        $customfields = self::get_configuredcustomfields();

        foreach ($customfields as $key => $customfield) {
            $options = [];
            $selectedinfield = [];

            if (!empty($selectedvalues[$customfield->id])) {
                $selectedinfield = $selectedvalues[$customfield->id];
            }

            switch ($customfield->type) {
                case 'checkbox':
                    $options[] = [
                        'value' => 1,
                        'label' => get_string('yes'),
                        'selected' => in_array(1, $selectedinfield),
                    ];
                    $options[] = [
                        'value' => 0,
                        'label' => get_string('no'),
                        'selected' => in_array(0, $selectedinfield),
                    ];
                    break;
                case 'multiselect':
                case 'select':
                    $data = @json_decode($customfield->configdata);

                    $parsedoptions = explode("\n", $data->options);
                    foreach ($parsedoptions as $pos => $value) {
                        $index = $pos + 1;
                        $selected = in_array($index, $selectedinfield);
                        $options[] = [
                            'value' => $index,
                            'label' => format_string($value, true),
                            'selected' => $selected,
                        ];
                    }
                    break;
            }

            if (count($options) > 1) {
                $control = new \stdClass();
                $control->title = format_string($customfield->name, true);
                $control->key = $customfield->id;
                $control->options = $options;
                $filtercontrols[] = $control;
            }
        }

        return $filtercontrols;
    }

    /**
     * Return confugured custom field to filter.
     *
     * @return array The custom fields objects selected to filter.
     */
    public static function get_configuredcustomfields(): array {
        global $DB;

        $filtercustomfields = get_config('block_vitrina', 'filtercustomfields');

        if (!empty($filtercustomfields)) {
            $filtercustomfields = explode(',', $filtercustomfields);
        }

        if (!$filtercustomfields || count($filtercustomfields) == 0) {
            return [];
        }

        // Cast to int.
        $filtercustomfields = array_map('intval', $filtercustomfields);

        [$selectin, $params] = $DB->get_in_or_equal($filtercustomfields, SQL_PARAMS_NAMED, 'ids');
        $select = ' cf.id ' . $selectin;

        $sql = "SELECT cf.* FROM {customfield_field} cf " .
        " INNER JOIN {customfield_category} cc ON cc.id = cf.categoryid AND cc.component = 'core_course'" .
        " WHERE " . $select .
        " ORDER BY cf.sortorder ASC";
        $customfields = $DB->get_records_sql($sql, $params);

        return $customfields;
    }

    /**
     * Get the available static filters.
     *
     * @return array The static filters.
     */
    public static function get_staticfilters(): array {
        return self::STATICFILTERS;
    }

    /**
     * Set the available enrol info in a course.
     *
     * @param object $course The course object.
     */
    public static function load_enrolinfo(object $course) {
        global $USER, $CFG, $DB;

        // Load course context to general purpose.
        $coursecontext = \context_course::instance($course->id, $USER, '', true);

        // Load the course enrol info.
        $enrolinstances = enrol_get_instances($course->id, true);

        $course->enrollable = false;
        $course->enrollsavailables = [];
        $course->fee = [];
        $course->haspaymentgw = false;
        $course->enrolled = !(isguestuser() || !isloggedin() || !is_enrolled($coursecontext));
        $course->canview = has_capability('moodle/course:view', $coursecontext);
        $ispremium = self::is_user_premium();

        $premiumcohort = get_config('block_vitrina', 'premiumcohort');

        foreach ($enrolinstances as $instance) {
            if ($instance->enrolstartdate > time() || ($instance->enrolenddate > 0 && $instance->enrolenddate < time())) {
                // Self enrolment not yet started.
                continue;
            }

            if ($instance->enrol == 'self') {
                if ($instance->customint3 > 0) {
                    // Max enrol limit specified.
                    $count = $DB->count_records('user_enrolments', ['enrolid' => $instance->id]);
                    if ($count >= $instance->customint3) {
                        // Bad luck, no more self enrolments here.
                        continue;
                    }
                }

                // Course premium require a self enrolment.
                if (property_exists($course, 'premium') && ($course->premium || !self::premium_available()) && $ispremium) {
                    // The validation only applies to premium courses if the premiumcohort setting is configured.
                    // If premiumcohort is configured the course requires the specific cohort.
                    if (
                        !$premiumcohort
                        || empty($instance->customint5)
                        || $instance->customint5 == $premiumcohort
                    ) {
                        $course->enrollable = true;
                        $course->enrollsavailables['premium'][] = $instance;
                        continue;
                    }
                }

                if ($instance->customint5) {
                    require_once($CFG->dirroot . '/cohort/lib.php');
                    if (!cohort_is_member($instance->customint5, $USER->id)) {
                        // The user cannot enroll because they are not in the cohort.
                        continue;
                    }
                }

                $course->enrollsavailables['self'][] = $instance;
                $course->enrollable = true;
            } else if ($instance->enrol == 'fee' && enrol_is_enabled('fee')) {
                $cost = (float) $instance->cost;
                if ($cost <= 0) {
                    $cost = (float) get_config('enrol_fee', 'cost');
                }

                if ($cost > 0) {
                    $datafee = new \stdClass();
                    $datafee->cost = $cost;
                    $datafee->currency = $instance->currency;
                    $datafee->formatedcost = self::format_cost($cost, $instance->currency);
                    $datafee->itemid = $instance->id;
                    $datafee->label = !empty($instance->name) ? $instance->name : get_string('sendpaymentbutton', 'enrol_fee');
                    $datafee->description = get_string(
                        'purchasedescription',
                        'enrol_fee',
                        format_string($course->fullname, true, ['context' => $coursecontext])
                    );
                    $datafee->originalcoursename = $course->fullname;

                    $course->fee[] = $datafee;
                    $course->enrollable = true;
                    $course->enrollsavailables['fee'][] = $instance;
                    $course->haspaymentgw = true;
                }
            } else if ($instance->enrol == 'guest' && enrol_is_enabled('guest')) {
                $course->enrollable = true;
                $course->enrollsavailables['guest'][] = $instance;
            } else if ($instance->enrol == 'customgr' && enrol_is_enabled('customgr')) {
                $enrolplugin = enrol_get_plugin('customgr');

                if ($enrolplugin->is_self_enrol_available($instance)) {
                    $course->enrollable = true;
                    $course->enrollsavailables['customgr'][] = $instance;
                }
            } else if ($instance->enrol == 'token' && enrol_is_enabled('token')) {
                $enrolplugin = enrol_get_plugin('token');

                if ($enrolplugin->is_self_enrol_available($instance)) {
                    $course->enrollable = true;
                    $course->enrollsavailables['token'][] = $instance;
                }
            }
        }

        // Build the enrol/unenrol links for the course actions menu.
        $course->canenrol = false;
        $course->enrolurl = null;
        $course->canunenrol = false;
        $course->unenrolurl = null;

        if (isloggedin() && !isguestuser()) {
            if ($course->enrolled) {
                // The user is enrolled: try to build a unenrol link from any
                // enabled and active enrolment instance, the same way as the
                // "More" menu of the course page does.
                foreach ($enrolinstances as $instance) {
                    $enrolplugin = enrol_get_plugin($instance->enrol);
                    if (!$enrolplugin) {
                        continue;
                    }
                    $unenrolself = $enrolplugin->get_unenrolself_link($instance);
                    if ($unenrolself) {
                        $course->unenrolurl = $unenrolself->out(false);
                        break;
                    }
                }
                $course->canunenrol = !empty($course->unenrolurl);
            } else if ($course->enrollable) {
                $course->canenrol = true;
                $course->enrolurl = (string)(new \moodle_url('/blocks/vitrina/detail.php', ['id' => $course->id, 'direct' => 1]));
            }
        }

        // Favorite status, based on the user_favorites block plugin.
        $course->canfavorite = false;
        $course->isfavorite = false;
        $course->favoriteurl = '';

        if (isloggedin() && !isguestuser() && class_exists('\\block_user_favorites\\favorites')) {
            $course->canfavorite = true;
            $course->favoriteurl = (string)(new \moodle_url('/course/view.php', ['id' => $course->id]));
            $favoritehashes = self::get_cached_favorite_hashes();
            $course->isfavorite = isset($favoritehashes[md5($course->favoriteurl)]);
        }

        $course->hascourseactions = $course->enrolled || $course->canenrol || $course->canunenrol || $course->canfavorite;
    }

    /**
     * Return the favorite hashes of the current user, cached per request.
     *
     * @return array A list of hash => true pairs.
     */
    private static function get_cached_favorite_hashes(): array {
        global $USER;

        static $cache = null;
        static $cacheuserid = null;

        if ($cache === null || $cacheuserid !== $USER->id) {
            $cache = [];
            $cacheuserid = $USER->id;

            if (!isloggedin() || isguestuser() || !class_exists('\\block_user_favorites\\favorites')) {
                return $cache;
            }

            try {
                $favorites = new \block_user_favorites\favorites((int)$USER->id);
                foreach ($favorites->get_all() as $favorite) {
                    $cache[$favorite->hash] = true;
                }
            } catch (\Exception $e) {
                // The favorites table is not available: ignore the favorites status.
            }
        }

        return $cache;
    }

    /**
     * Returns human-readable amount with correct number of fractional digits and currency indicator, can also apply surcharge
     *
     * @param float $amount amount in the currency units
     * @param string $currency The currency
     * @param float $surcharge surcharge in percents
     * @return string
     */
    public static function format_cost(float $amount, string $currency, float $surcharge = 0): string {
        $amount = $amount * (100 + $surcharge) / 100;

        $decimalpoints = (int)get_config('block_vitrina', 'decimalpoints');

        $locale = get_string('localecldr', 'langconfig');
        $fmt = \NumberFormatter::create($locale, \NumberFormatter::CURRENCY);
        $fmt->setAttribute(\NumberFormatter::FRACTION_DIGITS, $decimalpoints);
        $localisedcost = numfmt_format_currency($fmt, $amount, $currency);

        if (strpos($localisedcost, '$') === false) {
            $localisedcost = '$' . $localisedcost;
        }

        return $localisedcost;
    }

    /**
     * Get the usable course rate manager.
     */
    public static function get_ratemanager(): string {

        $rateplugin = get_config('block_vitrina', 'ratingmanager');

        switch ($rateplugin) {
            case 'tool_courserating':
                return '\block_vitrina\local\rating\tool_courserating';
            break;
            default:
                return '\block_vitrina\local\rating\base';
        }
    }

    /**
     * Get the usable course comments manager.
     */
    public static function get_commentsmanager(): string {

        $commentsplugin = get_config('block_vitrina', 'commentsmanager');

        switch ($commentsplugin) {
            case 'tool_courserating':
                return '\block_vitrina\local\comments\tool_courserating';
            break;
            default:
                return '\block_vitrina\local\comments\base';
        }
    }
}