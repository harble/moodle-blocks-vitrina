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
 * This class contains the changepasswordlink webservice functions.
 *
 * @package    block_vitrina
 * @copyright  2024 David Herney @ BambuCo
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

declare(strict_types=1);

namespace block_vitrina\external;

use external_api;
use external_function_parameters;
use external_value;
use external_multiple_structure;
use external_single_structure;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/externallib.php');
require_once($CFG->dirroot . '/login/lib.php');

/**
 * Service implementation.
 *
 * @copyright   2024 David Herney - cirano
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class get_courses extends external_api {
    /**
     * Returns description of method parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters(
            [
                'view' => new external_value(PARAM_TEXT, 'Courses view', VALUE_DEFAULT, 'default'),
                'filters' => new external_multiple_structure(
                    new \external_single_structure(
                        [
                            'type' => new external_value(PARAM_TEXT, 'Filter type key'),
                            'values' => new external_multiple_structure(
                                new external_value(PARAM_TEXT, 'Filter value'),
                            ),
                        ],
                        'A filter to apply'
                    ),
                    'List of filters to search the courses',
                    VALUE_DEFAULT,
                    []
                ),
                'instanceid' => new external_value(PARAM_INT, 'Block instance id', VALUE_DEFAULT, 0),
                'amount' => new external_value(PARAM_INT, 'Amount of courses', VALUE_DEFAULT, 0),
                'initial' => new external_value(PARAM_INT, 'From where to start', VALUE_DEFAULT, 0),
                'sort' => new external_value(PARAM_TEXT, 'Sort key', VALUE_DEFAULT, ''),
                'sortdirection' => new external_value(PARAM_TEXT, 'Sort direction (asc or desc)', VALUE_DEFAULT, ''),
            ]
        );
    }

    /**
     * Return a courses list.
     *
     * @param string $view Courses view type
     * @param array $filters List of filters to search the courses
     * @param int $instanceid Block instance id
     * @param int $amount Amount of courses
     * @param int $initial From where to start
     * @param string $sort Sort key
     * @param string $sortdirection Sort direction (asc or desc)
     * @return array Courses list
     */
    public static function execute(
        string $view = 'default',
        array $filters = [],
        int $instanceid = 0,
        int $amount = 0,
        int $initial = 0,
        string $sort = '',
        string $sortdirection = ''
    ): array {

        global $PAGE, $CFG;

        if (!isloggedin() && empty($CFG->guestloginbutton) && empty($CFG->autologinguests)) {
            require_login(null, true);
        }

        $syscontext = \context_system::instance();
        // The self::validate_context($syscontext) is not used because we require show the courses
        // to unauthenticated user in some pages. The security is managed locally.
        $PAGE->set_context($syscontext);

        // Parameter validation.
        $params = self::validate_parameters(
            self::execute_parameters(),
            [
                'view' => $view,
                'filters' => $filters,
                'instanceid' => $instanceid,
                'amount' => $amount,
                'initial' => $initial,
                'sort' => $sort,
                'sortdirection' => $sortdirection,
            ]
        );

        // Read the categories if is a block instance call or the filter by categories is defined.
        $categoriesids = [];
        $categoriesfilterexplicit = false;

        foreach ($params['filters'] as $filter) {
            if ($filter['type'] == 'categories') {
                $categoriesfilterexplicit = true;
                $categoriesids = $filter['values'];

                // Remove filter.
                $params['filters'] = array_filter($params['filters'], function ($filter) {
                    return $filter['type'] != 'categories';
                });

                // Cast to int.
                $categoriesids = array_map('intval', $categoriesids);

                // Remove duplicates.
                $categoriesids = array_unique($categoriesids);

                // Remove empty values.
                $categoriesids = array_filter($categoriesids);

                break;
            }
        }

        $sort = $params['sort'];
        $sortdirection = $params['sortdirection'];

        // If the user explicitly cleared all categories (we received an empty
        // categories filter), return no courses instead of falling back to the
        // block default categories.
        if ($categoriesfilterexplicit && count($categoriesids) == 0) {
            return [];
        }

        if (count($categoriesids) == 0 || !empty($params['instanceid'])) {
            if (!empty($params['instanceid'])) {
                $block = block_instance_by_id($params['instanceid']);

                if ($block->config && count($categoriesids) == 0 && !empty($block->config->categories)) {
                    $categoriesids = $block->config->categories;
                }

                if ($block->config && $block->config->sort != '' && empty($sort)) {
                    $sort = $block->config->sort;
                }

                if ($block->config && !empty($block->config->sortdirection) && empty($sortdirection)) {
                    $sortdirection = $block->config->sortdirection;
                }

                // If no explicit tags filter was passed, apply instance configured tags as a filter.
                if (!empty($block->config->tags)) {
                    $hastagfilter = false;
                    foreach ($params['filters'] as $filter) {
                        if (!empty($filter['type']) && $filter['type'] === 'tags') {
                            $hastagfilter = true;
                            break;
                        }
                    }

                    if (!$hastagfilter) {
                        $params['filters'][] = [
                            'type' => 'tags',
                            'values' => is_array($block->config->tags) ? $block->config->tags : [$block->config->tags],
                        ];
                    }
                }
            }
        }
        // If this is a block instance call and there are still no
        // categories (no explicit filter and no instance categories),
        // then fall back to the plugin-level categories configuration
        // if available. If there are other filters already active
        // (for example tags, course type or full text), allow the
        // query to continue without categories so it searches across
        // all courses.
        if (!empty($params['instanceid']) && count($categoriesids) == 0) {
            $globalcategoriesids = [];
            $categories = get_config('block_vitrina', 'categories');

            if (!empty($categories)) {
                $catslist = explode(',', $categories);
                foreach ($catslist as $catid) {
                    if (is_numeric($catid)) {
                        $globalcategoriesids[] = (int) trim($catid);
                    }
                }
            }

            if (count($globalcategoriesids) > 0) {
                $categoriesids = $globalcategoriesids;
            } else {
                if (empty($params['filters'])) {
                    // Block instance has no categories and the global plugin
                    // configuration also has no categories selected, and
                    // there are no other filters to narrow the query.
                    // Do not perform the query.
                    return [];
                }
            }
        }
        // End of read categories and instance configuration.

        $courses = \block_vitrina\local\controller::get_courses_by_view(
            $params['view'],
            $categoriesids,
            $params['filters'],
            $sort,
            $sortdirection,
            $params['amount'],
            $params['initial']
        );

        $response = [];
        $renderer = $PAGE->get_renderer('block_vitrina');

        foreach ($courses as $course) {
            \block_vitrina\local\controller::course_preprocess($course, false, $sort);

            $renderedcourse = new \stdClass();
            $renderedcourse->id = $course->id;
            $course->instanceid = $instanceid;
            $renderedcourse->html = $renderer->render_course($course);

            $response[] = $renderedcourse;
        }

        return $response;
    }

    /**
     * Returns description of method result value.
     *
     * @return external_multiple_structure
     */
    public static function execute_returns(): external_multiple_structure {
        return new external_multiple_structure(
            new external_single_structure(
                [
                    'id' => new external_value(PARAM_INT, 'Course id'),
                    'html' => new external_value(PARAM_RAW, 'HTML with course information'),
                ]
            ),
            'List of courses'
        );
    }
}