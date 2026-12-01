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
 * External Web Service Template
 *
 * @package    local_myddleware
 * @copyright  2017 Myddleware
 * @author     Myddleware ltd
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . "/externallib.php");

use core_competency\user_competency;

/**
 * Myddleware external functions
 *
 * @package    local_myddleware
 * @category   external
 * @copyright  2017 Myddleware
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class local_myddleware_external extends external_api {

    /**
     * Returns description of method parameters.
     * @return external_function_parameters.
     */
    public static function get_users_completion_parameters() {
        return new external_function_parameters(
            [
                'time_modified' => new external_value(
                    PARAM_INT, get_string('param_timemodified', 'local_myddleware'), VALUE_DEFAULT, 0),
                'id' => new external_value(PARAM_INT, get_string('param_id', 'local_myddleware'), VALUE_DEFAULT, 0),
            ]
        );
    }

    /**
     * This function search completion created after the date $timemodified in parameters.
     * @param int $timemodified
     * @param int $id
     * @return an array with the detail of each completion (id,userid,completionstate,timemodified,moduletype,instance,courseid).
     */
    public static function get_users_completion($timemodified, $id) {
        global $DB;

        // Parameter validation.
        $params = self::validate_parameters(
            self::get_users_completion_parameters(),
            ['time_modified' => $timemodified, 'id' => $id]
        );

        // Context validation.
        $context = context_system::instance();
        self::validate_context($context);

        // Get the subquery to filter only records linked to the tenant of the current user.
        $wheretenant = component_class_callback('tool_tenant\\tenancy', 'get_users_subquery',
            [true, true, 'cmc.userid'], '');

        // Prepare the query condition.
        if (!empty($id)) {
            $where = (!empty($wheretenant) ? $wheretenant : "")." cmc.id = :id ";
        } else {
            $where = (!empty($wheretenant) ? $wheretenant : "")." cmc.timemodified > :timemodified ";
        }

        // Retrieve token list (including linked users firstname/lastname and linked services name).
        $sql = "
            SELECT
                cmc.id,
                cmc.userid,
                cmc.completionstate,
                cmc.timemodified,
                cm.id coursemoduleid,
                cm.module moduletype,
                cm.instance,
                cm.section,
                cm.course courseid
            FROM {course_modules_completion} cmc
            INNER JOIN {course_modules} cm
                ON cm.id = cmc.coursemoduleid
            WHERE
                ".$where."
            ORDER BY timemodified ASC
                ";

        $queryparams = [
                             'id' => (!empty($params['id']) ? $params['id'] : ''),
                             'timemodified' => (!empty($params['time_modified']) ? $params['time_modified'] : ''),
                        ];
        $rs = $DB->get_recordset_sql($sql, $queryparams);

        $completions = [];
        if (!empty($rs)) {
            foreach ($rs as $completionrecords) {
                foreach ($completionrecords as $key => $value) {
                    $completion[$key] = $value;
                }

                // Security check to validate the course.
                list($courses, $warnings) = core_external\util::validate_courses([$completion['courseid']], [], true);
                if (empty($courses[$completion['courseid']])) {
                    continue;
                }
                // Add information about the module.
                $modinfo = get_fast_modinfo($completion['courseid']);
                $cm = $modinfo->get_cm($completion['coursemoduleid']);
                $completion['modulename'] = $cm->modname;
                $completion['coursemodulename'] = $cm->name;
                $completions[] = $completion;
            }
        }
        return $completions;
    }

    /**
     * Returns description of method result value.
     * @return external_description.
     */
    public static function get_users_completion_returns() {
        return new external_multiple_structure(
            new external_single_structure(
                [
                    'id' => new external_value(PARAM_INT, get_string('return_id', 'local_myddleware')),
                    'userid' => new external_value(PARAM_INT, get_string('return_userid', 'local_myddleware')),
                    'instance' => new external_value(PARAM_INT, get_string('return_instance', 'local_myddleware')),
                    'section' => new external_value(PARAM_INT, get_string('return_section', 'local_myddleware')),
                    'courseid' => new external_value(PARAM_INT, get_string('return_courseid', 'local_myddleware')),
                    'coursemoduleid' => new external_value(PARAM_INT, get_string('return_coursemoduleid', 'local_myddleware')),
                    'moduletype' => new external_value(PARAM_INT, get_string('return_moduletype', 'local_myddleware')),
                    'modulename' => new external_value(PARAM_TEXT, get_string('return_modulename', 'local_myddleware')),
                    'coursemodulename' => new external_value(PARAM_TEXT, get_string('return_coursemodulename', 'local_myddleware')),
                    'completionstate' => new external_value(PARAM_INT, get_string('return_completionstate', 'local_myddleware')),
                    'timemodified' => new external_value(PARAM_INT, get_string('return_timemodified', 'local_myddleware')),
                ]
            )
        );
    }


    /**
     * Returns description of method parameters.
     * @return external_function_parameters.
     */
    public static function get_users_last_access_parameters() {
        return new external_function_parameters(
            [
                'time_modified' => new external_value(
                    PARAM_INT, get_string('param_timemodified', 'local_myddleware'), VALUE_DEFAULT, 0),
                'id' => new external_value(PARAM_INT, get_string('param_id', 'local_myddleware'), VALUE_DEFAULT, 0),
            ]
        );
    }



    /**
     * This function search the last access for all users and courses.
     * Only access after the $timemodified are returned.
     * @param int $timemodified
     * @param int $id
     * @return an array with the detail of each access (id, userid, access time and courseid).
     */
    public static function get_users_last_access($timemodified, $id) {
        global $DB;
        // Parameter validation.
        $params = self::validate_parameters(
            self::get_users_last_access_parameters(),
            ['time_modified' => $timemodified, 'id' => $id]
        );

        // Context validation.
        $context = context_system::instance();
        self::validate_context($context);
        require_capability('moodle/user:viewdetails', $context);

        // Get the subquery to filter only records linked to the tenant of the current user.
        $wheretenant = component_class_callback('tool_tenant\\tenancy', 'get_users_subquery',
            [true, true, 'la.userid'], '');

        // Prepare the query condition.
        if (!empty($id)) {
            $where = (!empty($wheretenant) ? $wheretenant : "")." la.id = :id ";
        } else {
            $where = (!empty($wheretenant) ? $wheretenant : "")." la.timeaccess > :timemodified ";
        }

        $sql = "
            SELECT
                la.id,
                la.userid,
                la.courseid,
                la.timeaccess lastaccess
            FROM {user_lastaccess} la
            WHERE
                ".$where."
            ";
        $queryparams = [
                            'id' => (!empty($params['id']) ? $params['id'] : ''),
                            'timemodified' => (!empty($params['time_modified']) ? $params['time_modified'] : ''),
                        ];
        $rs = $DB->get_recordset_sql($sql, $queryparams);

        $lastaccess = [];
        if (!empty($rs)) {
            foreach ($rs as $lastaccessrecords) {
                foreach ($lastaccessrecords as $key => $value) {
                    $access[$key] = $value;
                }
                $lastaccess[] = $access;
            }
        }
        return $lastaccess;
    }



    /**
     * Returns description of method result value.
     * @return external_description.
     */
    public static function get_users_last_access_returns() {
        return new external_multiple_structure(
            new external_single_structure(
                [
                    'id' => new external_value(PARAM_INT, get_string('return_id', 'local_myddleware')),
                    'userid' => new external_value(PARAM_INT, get_string('return_userid', 'local_myddleware')),
                    'courseid' => new external_value(PARAM_INT, get_string('return_courseid', 'local_myddleware')),
                    'lastaccess' => new external_value(PARAM_INT, get_string('return_lastaccess', 'local_myddleware')),
                ]
            )
        );
    }

    /**
     * Returns description of method parameters.
     * @return external_function_parameters.
     */
    public static function get_courses_by_date_parameters() {
        return new external_function_parameters(
            [
                'time_modified' => new external_value(
                    PARAM_INT, get_string('param_timemodified', 'local_myddleware'), VALUE_DEFAULT, 0),
                'id' => new external_value(PARAM_INT, get_string('param_id', 'local_myddleware'), VALUE_DEFAULT, 0),
            ]
        );
    }

    /**
     * This function search the courses created or modified after after the datime $timemodified.
     * @param int $timemodified
     * @param int $id
     * @return the list of course.
     */
    public static function get_courses_by_date($timemodified, $id) {
        global $DB, $CFG;
        require_once($CFG->dirroot . "/course/externallib.php");

        // Parameter validation.
        $params = self::validate_parameters(
            self::get_courses_by_date_parameters(),
            ['time_modified' => $timemodified, 'id' => $id]
        );

        // Context validation.
        $context = context_system::instance();
        self::validate_context($context);

        // Prepare the query condition.
        if (!empty($id)) {
            $where = ' id = :id';
        } else {
            $where = ' timemodified > :timemodified';
        }
        $queryparams = [
                            'id' => (!empty($params['id']) ? $params['id'] : ''),
                            'timemodified' => (!empty($params['time_modified']) ? $params['time_modified'] : ''),
                        ];

        // Select the courses modified after the datime $timemodified. We select them order by timemodified ascending.
        $selectedcourses = $DB->get_records_select('course', $where, $queryparams, ' timemodified ASC ', 'id');
        // Security check to validate the course.
        list($selectedcourses, $warnings) = core_external\util::validate_courses(
            array_keys($selectedcourses), $selectedcourses, true);

        $returnedcourses = [];
        if (!empty($selectedcourses)) {
            // Call the function get_courses for each course to keep the timemodified order.
            foreach ($selectedcourses as $key => $value) {
                // Call the standard API function to return the course detail.
                $coursedetails = core_course_external::get_courses(['ids' => [$value->id]]);
                $returnedcourses[] = $coursedetails[0];
            }
        }
        return $returnedcourses;
    }


    /**
     * Returns description of method result value.
     * @return external_description.
     */
    public static function get_courses_by_date_returns() {
        global $CFG;
        require_once($CFG->dirroot . "/course/externallib.php");
        // We use the same result than the function get_courses.
        return core_course_external::get_courses_returns();
    }

    /**
     * Returns description of method parameters.
     * @return external_function_parameters.
     */
    public static function get_groups_by_date_parameters() {
        return new external_function_parameters(
            [
                'time_modified' => new external_value(
                    PARAM_INT, get_string('param_timemodified', 'local_myddleware'), VALUE_DEFAULT, 0),
                'id' => new external_value(PARAM_INT, get_string('param_id', 'local_myddleware'), VALUE_DEFAULT, 0),
            ]
        );
    }

    /**
     * This function search the groups created or modified after after the datime $timemodified.
     * @param int $timemodified
     * @param int $id
     * @return the list of group.
     */
    public static function get_groups_by_date($timemodified, $id) {
        global $DB, $CFG;
        require_once($CFG->dirroot . "/group/externallib.php");

        // Parameter validation.
        $params = self::validate_parameters(
            self::get_groups_by_date_parameters(),
            ['time_modified' => $timemodified, 'id' => $id]
        );

        // Context validation.
        $context = context_system::instance();
        self::validate_context($context);

        // Prepare the query condition.
        if (!empty($id)) {
            $where = ' id = :id';
        } else {
            $where = ' timemodified > :timemodified';
        }
        $queryparams = [
                            'id' => (!empty($params['id']) ? $params['id'] : ''),
                            'timemodified' => (!empty($params['time_modified']) ? $params['time_modified'] : ''),
                        ];

        // Select the groups modified after the datime $timemodified. We select them order by timemodified ascending.
        $selectedgroups = $DB->get_records_select('groups', $where, $queryparams, ' timemodified ASC ', '*');

        $returnedgroups = [];
        if (!empty($selectedgroups)) {
            // Call the function get_groups for each group to keep the timemodified order.
            foreach ($selectedgroups as $key => $value) {
                // Call the standard API function to return the group detail.
                $groupdetails = core_group_external::get_groups([$value->id]);
                // Add the time modified to the standard structure.
                $groupdetails[0]['timemodified'] = $value->timemodified;
                $returnedgroups[] = $groupdetails[0];
            }
        }
        return $returnedgroups;
    }


    /**
     * Returns description of method result value.
     * @return external_description.
     */
    public static function get_groups_by_date_returns() {
        global $CFG;
        require_once($CFG->dirroot . "/group/externallib.php");
        // Get the standard structure for groups.
        $groupstandardstructure = core_group_external::get_groups_returns();
        // We add the time modified field into the standard structure.
        $groupstandardstructure->content->keys['timemodified'] = new external_value(
            PARAM_INT, get_string('return_timemodified', 'local_myddleware'));
        return $groupstandardstructure;
    }


    /**
     * Returns description of method parameters.
     * @return external_function_parameters.
     */
    public static function get_group_members_by_date_parameters() {
        return new external_function_parameters(
            [
                'time_modified' => new external_value(
                    PARAM_INT, get_string('param_timemodified', 'local_myddleware'), VALUE_DEFAULT, 0),
                'id' => new external_value(PARAM_INT, get_string('param_id', 'local_myddleware'), VALUE_DEFAULT, 0),
            ]
        );
    }


    /**
     * This function search all the group members.
     * Only group members after the $timeadded are returned.
     * @param int $timemodified
     * @param int $id
     * @return an array with the detail of each group members (id, groupid, time added and userid).
     */
    public static function get_group_members_by_date($timemodified, $id) {
        global $DB;
        // Parameter validation.
        $params = self::validate_parameters(
            self::get_users_last_access_parameters(),
            ['time_modified' => $timemodified, 'id' => $id]
        );

        // Context validation.
        $context = context_system::instance();
        self::validate_context($context);

        // Get the subquery to filter only records linked to the tenant of the current user.
        $wheretenant = component_class_callback('tool_tenant\\tenancy', 'get_users_subquery',
            [true, true, 'gm.userid'], '');

        // Prepare the query condition.
        if (!empty($id)) {
            $where = (!empty($wheretenant) ? $wheretenant : "")." gm.id = :id ";
        } else {
            $where = (!empty($wheretenant) ? $wheretenant : "")." gm.timeadded > :timemodified ";
        }

        $sql = "
            SELECT
                gm.id,
                gm.groupid,
                gm.userid,
                gm.timeadded
            FROM {groups_members} gm
            WHERE
                ".$where."
            ";
        $queryparams = [
                            'id' => (!empty($params['id']) ? $params['id'] : ''),
                            'timemodified' => (!empty($params['time_modified']) ? $params['time_modified'] : ''),
                        ];
        $rs = $DB->get_recordset_sql($sql, $queryparams);

        $groupmembers = [];
        if (!empty($rs)) {
            foreach ($rs as $groupmembersrecords) {
                foreach ($groupmembersrecords as $key => $value) {
                    $groupmember[$key] = $value;
                }
                $groupmembers[] = $groupmember;
            }
        }
        return $groupmembers;
    }


    /**
     * Returns description of method result value.
     * @return external_description.
     */
    public static function get_group_members_by_date_returns() {
        return new external_multiple_structure(
            new external_single_structure(
                [
                    'id' => new external_value(PARAM_INT, get_string('return_id', 'local_myddleware')),
                    'groupid' => new external_value(PARAM_INT, get_string('return_groupid', 'local_myddleware')),
                    'userid' => new external_value(PARAM_INT, get_string('return_userid', 'local_myddleware')),
                    'timeadded' => new external_value(PARAM_INT, get_string('return_timeadded', 'local_myddleware')),
                ]
            )
        );
    }


    /**
     * Returns description of method parameters.
     * @return external_function_parameters.
     */
    public static function get_users_by_date_parameters() {
        return new external_function_parameters(
            [
                'time_modified' => new external_value(
                    PARAM_INT, get_string('param_timemodified', 'local_myddleware'), VALUE_DEFAULT, 0),
                'id' => new external_value(PARAM_INT, get_string('param_id', 'local_myddleware'), VALUE_DEFAULT, 0),
            ]
        );
    }

    /**
     * This function search the users created or modified after after the datime $timemodified.
     * @param int $timemodified
     * @param int $id
     * @return the list of user.
     */
    public static function get_users_by_date($timemodified, $id) {
        global $DB, $CFG;
        require_once($CFG->dirroot . "/user/externallib.php");

        // Parameter validation.
        $params = self::validate_parameters(
            self::get_users_by_date_parameters(),
            ['time_modified' => $timemodified, 'id' => $id]
        );

        // Context validation.
        $context = context_system::instance();
        self::validate_context($context);
        require_capability('moodle/user:viewdetails', $context);

        // Get the subquery to filter only records linked to the tenant of the current user.
        $wheretenant = component_class_callback('tool_tenant\\tenancy', 'get_users_subquery',
            [true, true, '{user}.id'], '');

        // Prepare the query condition.
        if (!empty($id)) {
            $where = (!empty($wheretenant) ? $wheretenant : "")." {user}.deleted = 0 AND {user}.id = :id ";
        } else if (!empty($timemodified)) {
            $where = (!empty($wheretenant) ? $wheretenant : "")." {user}.deleted = 0 AND {user}.timemodified > :timemodified ";
        } else {
            return null;
        }

        // Prepare query parameters.
        $queryparams = [
                            'id' => (!empty($params['id']) ? $params['id'] : ''),
                            'timemodified' => (!empty($params['time_modified']) ? $params['time_modified'] : ''),
                        ];
        // Get users.
        $selectedusers = $DB->get_records_select('user', $where, $queryparams, ' timemodified ASC ', '*');

        // Select the users modified after the datime $timemodified.
        $additionalfields = 'id, timemodified, lastnamephonetic, firstnamephonetic, middlename, alternatename';
        $selectedusers = $DB->get_records_select('user', $where, $queryparams, ' timemodified ASC ', $additionalfields);
        $returnedusers = [];
        if (!empty($selectedusers)) {
            // Call function get_users for each user found.
            foreach ($selectedusers as $user) {
                $userdetails = [];
                $userdetails = core_user_external::get_users([ 'criteria' => [ 'key' => 'id', 'value' => $user->id ]]);
                // Add fields not returned by standard function.
                $userdetails['users'][0]['timemodified'] = $user->timemodified;
                $userdetails['users'][0]['lastnamephonetic'] = $user->lastnamephonetic;
                $userdetails['users'][0]['firstnamephonetic'] = $user->firstnamephonetic;
                $userdetails['users'][0]['middlename'] = $user->middlename;
                $userdetails['users'][0]['alternatename'] = $user->alternatename;
                $returnedusers[] = $userdetails['users'][0];
            }
        }
        return $returnedusers;
    }


    /**
     * Returns description of method result value.
     * @return external_description.
     */
    public static function get_users_by_date_returns() {
        global $CFG;
        require_once($CFG->dirroot . "/user/externallib.php");
        // Add fields not returned by standard function even if exists in the database, table user.
        $timemodified = [
                    'timemodified' => new external_value(
                        PARAM_INT,
                        get_string('param_timemodified', 'local_myddleware'),
                        VALUE_DEFAULT,
                        0,
                        NULL_NOT_ALLOWED
                    ),
                    'lastnamephonetic' => new external_value(
                        PARAM_TEXT,
                        get_string('param_lastnamephonetic', 'local_myddleware'),
                        VALUE_DEFAULT,
                        0
                    ),
                    'firstnamephonetic' => new external_value(
                        PARAM_TEXT,
                        get_string('param_firstnamephonetic', 'local_myddleware'),
                        VALUE_DEFAULT,
                        0
                    ),
                    'middlename' => new external_value(
                        PARAM_TEXT,
                        get_string('param_middlename', 'local_myddleware'),
                        VALUE_DEFAULT,
                        0
                    ),
                    'alternatename' => new external_value(
                        PARAM_TEXT,
                        get_string('param_alternatename', 'local_myddleware'),
                        VALUE_DEFAULT,
                        0
                    ),
                ];
        // We use the same structure than in the function get_users.
        $userfields = core_user_external::user_description($timemodified);
        return new external_multiple_structure($userfields);
    }


    /**
     * Returns description of method parameters.
     * @return external_function_parameters.
     */
    public static function get_users_statistics_by_date_parameters() {
        return new external_function_parameters(
            [
                'time_modified' => new external_value(
                    PARAM_INT, get_string('param_timemodified', 'local_myddleware'), VALUE_DEFAULT, 0),
                'id' => new external_value(PARAM_INT, get_string('param_id', 'local_myddleware'), VALUE_DEFAULT, 0),
            ]
        );
    }

    /**
     * This function search completion created after the date $timemodified in parameters.
     * @param int $timemodified
     * @param int $id
     * @return array an array with the detail of each grades.
     */
    public static function get_users_statistics_by_date($timemodified, $id) {
        global $DB;
        $returnedusers = [];
        $users = [];

        // Parameter validation.
        $params = self::validate_parameters(
            self::get_user_grades_parameters(),
            ['time_modified' => $timemodified, 'id' => $id]
        );

        // Context validation.
        $context = context_system::instance();
        self::validate_context($context);
        require_capability('moodle/user:viewdetails', $context);

        // Search every last access record
        // Get the subquery to filter only records linked to the tenant of the current user.
        $wheretenant = component_class_callback('tool_tenant\\tenancy', 'get_users_subquery',
            [true, true, 'la.userid'], '');
        // Prepare the query condition.
        if (!empty($id)) {
            $where = (!empty($wheretenant) ? $wheretenant : "")." la.userid = :id ";
        } else {
            $where = (!empty($wheretenant) ? $wheretenant : "")." la.timeaccess > :timemodified ";
        }
        $sqllastaccess = "SELECT la.userid, la.timeaccess FROM {user_lastaccess} la WHERE ".$where;
        $queryparamslastaccess = [
                            'id' => (!empty($params['id']) ? $params['id'] : ''),
                            'timemodified' => (!empty($params['time_modified']) ? $params['time_modified'] : ''),
                        ];
        $urserlastaccess = $DB->get_recordset_sql($sqllastaccess, $queryparamslastaccess);
        if (!empty($urserlastaccess)) {
            foreach ($urserlastaccess as $urserla) {
                // Change the result only if the user isn't already in the array.
                // Or if its reference date is greater than the one in the results.
                if (
                        !array_key_exists($urserla->userid, $users)
                     || (
                            array_key_exists($urserla->userid, $users)
                        && $users[$urserla->userid] < $urserla->timeaccess
                    )
                ) {
                    $users[$urserla->userid] = $urserla->timeaccess;
                }
            }
        }
        // Search every user log.
        $wheretenant = component_class_callback('tool_tenant\\tenancy', 'get_users_subquery',
            [true, true, 'log.userid'], '');
        // Prepare the query condition.
        if (!empty($id)) {
            $where = (!empty($wheretenant) ? $wheretenant : "")." log.userid = :id ";
        } else {
            $where = (!empty($wheretenant) ? $wheretenant : "")." log.timecreated > :timemodified ";
        }
        $sqluserlog = "SELECT log.userid, log.timecreated FROM {logstore_standard_log} log
                        WHERE
                                action IN ('viewed','loggedin')
                            AND ".$where;
        $queryparamsuserlog = [
                            'id' => (!empty($params['id']) ? $params['id'] : ''),
                            'timemodified' => (!empty($params['time_modified']) ? $params['time_modified'] : ''),
                        ];
        $urserlog = $DB->get_recordset_sql($sqluserlog, $queryparamsuserlog);
        if (!empty($urserlog)) {
            foreach ($urserlog as $urserlo) {
                // Change the result only if the user isn't already in the array.
                // Or if its reference date is greater than the one in the results.
                if (
                        !array_key_exists($urserlo->userid, $users)
                     || (
                            array_key_exists($urserlo->userid, $users)
                        && $users[$urserlo->userid] < $urserlo->timecreated
                    )
                ) {
                    $users[$urserlo->userid] = $urserlo->timecreated;
                }
            }
        }
        // Search every quizz attempts.
        $wheretenant = component_class_callback('tool_tenant\\tenancy', 'get_users_subquery',
            [true, true, 'qa.userid'], '');
        // Prepare the query condition.
        if (!empty($id)) {
            $where = (!empty($wheretenant) ? $wheretenant : "")." qa.userid = :id ";
        } else {
            $where = (!empty($wheretenant) ? $wheretenant : "")." qa.timemodified > :timemodified ";
        }
        $sqlquizattempt = "SELECT qa.userid, qa.timemodified FROM {quiz_attempts} qa WHERE ".$where;
        $queryparamsquizattemp = [
                            'id' => (!empty($params['id']) ? $params['id'] : ''),
                            'timemodified' => (!empty($params['time_modified']) ? $params['time_modified'] : ''),
                        ];
        $urserquizattemp = $DB->get_recordset_sql($sqlquizattempt, $queryparamsquizattemp);
        if (!empty($urserquizattemp)) {
            foreach ($urserquizattemp as $urserqa) {
                // Change the result only if the user isn't already in the array.
                // Or if its reference date is greater than the one in the results.
                if (
                        !array_key_exists($urserqa->userid, $users)
                     || (
                            array_key_exists($urserqa->userid, $users)
                        && $users[$urserqa->userid] < $urserqa->timemodified
                    )
                ) {
                    $users[$urserqa->userid] = $urserqa->timemodified;
                }
            }
        }

        if (!empty($users)) {
            // Add statistics for each users.
             // Get the subquery to filter only records linked to the tenant of the current user.
            $wheretenant = component_class_callback('tool_tenant\\tenancy', 'get_users_subquery',
                [true, true, '{user}.id'], '');
            // Prepare the query condition.
            $where = (!empty($wheretenant) ? $wheretenant : "")." {user}.deleted = 0 AND {user}.id = :id ";

            foreach ($users as $userid => $usertimemodified) {
                // Get the detail of each user.
                $queryparams = ['id' => $userid];
                $userres = $DB->get_records_select('user', $where, $queryparams, '', '*');
                if (!empty($userres)) {
                    foreach ($userres as $key => $user) {
                        $userid = $user->id;
                        $userstat['id'] = $userid;
                        $userstat['username'] = $user->username;
                        $userstat['email'] = $user->email;
                        $userstat['lastname'] = $user->lastname;
                        $userstat['timemodified'] = $usertimemodified;
                        $userstat['lastaccess'] = $user->lastaccess;
                        // Get the log stats.
                        $totallogins = $DB->get_field('logstore_standard_log',
                            'count(id)', ['action' => 'loggedin', 'userid' => $userid]);
                        $pagesviewed = $DB->get_field('logstore_standard_log',
                            'count(distinct contextinstanceid)', ['action' => 'viewed', 'userid' => $userid]);
                        $userstat['totallogins'] = $totallogins ? $totallogins : 0;
                        $userstat['pagesviewed'] = $pagesviewed ? $pagesviewed : 0;
                        // Get the timefinish for quizz from the database.
                        $sql = "
                            SELECT qa.timefinish
                            FROM {quiz_attempts} AS qa
                            WHERE qa.userid = {$userid} AND qa.state = 'finished'
                            ORDER BY qa.timefinish DESC
                            LIMIT 1";
                        $lastquizattempt = $DB->get_field_sql($sql);
                        $userstat['lastquizattempt'] = $lastquizattempt ? $lastquizattempt : 0;
                        // Build the results.
                        $returnedusers[] = $userstat;
                    }
                }
            }
        }
        return $returnedusers;
    }

     /**
      * Returns description of method result value.
      * @return external_description.
      */
    public static function get_users_statistics_by_date_returns() {
        return new external_multiple_structure(
            new external_single_structure(
                [
                    'id' => new external_value(PARAM_INT, get_string('return_id', 'local_myddleware')),
                    'username' => new external_value(PARAM_TEXT, get_string('return_username', 'local_myddleware')),
                    'email' => new external_value(PARAM_TEXT, get_string('return_email', 'local_myddleware')),
                    'lastname' => new external_value(PARAM_TEXT, get_string('return_lastname', 'local_myddleware')),
                    'timemodified' => new external_value(PARAM_INT, get_string('return_timemodified', 'local_myddleware')),
                    'totallogins' => new external_value(PARAM_INT, get_string('return_totallogins', 'local_myddleware')),
                    'pagesviewed' => new external_value(PARAM_INT, get_string('return_pagesviewed', 'local_myddleware')),
                    'lastquizattempt' => new external_value(PARAM_INT, get_string('return_lastquizattempt', 'local_myddleware')),
                    'lastaccess' => new external_value(PARAM_INT, get_string('return_lastaccess', 'local_myddleware')),
                ]
            )
        );
    }

    /**
     * Returns description of method parameters.
     * @return external_function_parameters.
     */
    public static function get_enrolments_by_date_parameters() {
        return new external_function_parameters(
            [
                'time_modified' => new external_value(
                    PARAM_INT, get_string('param_timemodified', 'local_myddleware'), VALUE_DEFAULT, 0),
                'id' => new external_value(PARAM_INT, get_string('param_id', 'local_myddleware'), VALUE_DEFAULT, 0),
            ]
        );
    }

    /**
     * This function search the enrolments modified after after the datime $timemodified.
     * @param int $timemodified
     * @param int $id
     * @return the list of user enrolments.
     */
    public static function get_enrolments_by_date($timemodified, $id) {
        global $DB, $CFG;
        require_once($CFG->dirroot . "/course/externallib.php");

        // Parameter validation.
        $params = self::validate_parameters(
            self::get_enrolments_by_date_parameters(),
            ['time_modified' => $timemodified, 'id' => $id]
        );

        // Prepare the query condition.
        $context = context_system::instance();
        self::validate_context($context);
        require_capability('enrol/manual:manage', $context);

        // Get the subquery to filter only records linked to the tenant of the current user.
        $wheretenant = component_class_callback('tool_tenant\\tenancy', 'get_users_subquery',
            [true, true, 'userid'], '');

        // Prepare the query condition with the tenant.
        if (!empty($id)) {
            $where = (!empty($wheretenant) ? $wheretenant : "")." id = :id ";
        } else {
            $where = (!empty($wheretenant) ? $wheretenant : "")." timemodified > :timemodified ";
        }

        $queryparams = [
                            'id' => (!empty($params['id']) ? $params['id'] : ''),
                            'timemodified' => (!empty($params['time_modified']) ? $params['time_modified'] : ''),
                        ];
        $returnenrolments = [];
        // Select enrolment modified after the date in input.
        $userenrolments = $DB->get_records_select('user_enrolments', $where, $queryparams, ' timemodified ASC ', '*');
        if (!empty($userenrolments)) {
            foreach ($userenrolments as $userenrolment) {
                $instance = [];
                // Get the enrolement detail (course, role and method).
                $instance = $DB->get_record('enrol', ['id' => $userenrolment->enrolid], '*', MUST_EXIST);
                // Prepare result.
                if (!empty($instance)) {
                    // Security check to validate the course.
                    list($courses, $warnings) = core_external\util::validate_courses([$instance->courseid], [], true);
                    if (empty($courses)) {
                        continue;
                    }
                    $userenroldata = [
                        'id' => $userenrolment->id,
                        'userid' => $userenrolment->userid,
                        'courseid' => $instance->courseid,
                        'roleid' => $instance->roleid,
                        'status' => $userenrolment->status,
                        'enrol' => $instance->enrol,
                        'timestart' => $userenrolment->timestart,
                        'timeend' => $userenrolment->timeend,
                        'timecreated' => $userenrolment->timecreated,
                        'timemodified' => $userenrolment->timemodified,
                    ];
                    $returnenrolments[] = $userenroldata;
                }
            }
        }

        return $returnenrolments;
    }


    /**
     * Returns description of method result value.
     * @return external_description.
     */
    public static function get_enrolments_by_date_returns() {
        return new external_multiple_structure(
            new external_single_structure(
                [
                    'id' => new external_value(PARAM_INT, get_string('return_id', 'local_myddleware')),
                    'userid' => new external_value(PARAM_INT, get_string('return_userid', 'local_myddleware')),
                    'courseid' => new external_value(PARAM_INT, get_string('return_courseid', 'local_myddleware')),
                    'roleid' => new external_value(PARAM_INT, get_string('return_roleid', 'local_myddleware')),
                    'status' => new external_value(PARAM_TEXT, get_string('return_status', 'local_myddleware')),
                    'enrol' => new external_value(PARAM_TEXT, get_string('return_enrol', 'local_myddleware')),
                    'timestart' => new external_value(PARAM_INT, get_string('return_timestart', 'local_myddleware')),
                    'timeend' => new external_value(PARAM_INT, get_string('return_timeend', 'local_myddleware')),
                    'timecreated' => new external_value(PARAM_INT, get_string('return_timecreated', 'local_myddleware')),
                    'timemodified' => new external_value(PARAM_INT, get_string('return_timemodified', 'local_myddleware')),
                ]
            )
        );
    }

    /**
     * Returns description of method parameters.
     * @return external_function_parameters.
     */
    public static function search_enrolment_parameters() {
        return new external_function_parameters(
            [
                'userid' => new external_value(PARAM_INT, get_string('userid', 'local_myddleware'), VALUE_DEFAULT, 0),
                'courseid' => new external_value(PARAM_INT, get_string('courseid', 'local_myddleware'), VALUE_DEFAULT, 0),
            ]
        );
    }

    /**
     * This function search the enrolments using role_id, course_id and user_id
     * @param int $userid
     * @param int $courseid
     * @return array the list of user enrolments.
     */
    public static function search_enrolment($userid, $courseid) {
        global $DB, $CFG;
        require_once($CFG->dirroot . "/course/externallib.php");

        // Parameter validation.
        $params = self::validate_parameters(
            self::search_enrolment_parameters(),
            ['userid' => $userid, 'courseid' => $courseid]
        );

        // Context validation.
        $context = context_system::instance();
        self::validate_context($context);
        require_capability('enrol/manual:manage', $context);

        // Get the subquery to filter only records linked to the tenant of the current user.
        $wheretenant = component_class_callback('tool_tenant\\tenancy', 'get_users_subquery',
            [true, true, 'ue.userid'], '');

        // Prepare the query condition with the tenant.
        $where = (!empty($wheretenant) ? $wheretenant : "")." ue.userid = :userid AND en.courseid = :courseid ";

        // Get the user enrolment id.
        $sql = "
            SELECT ue.id
            FROM {enrol} en
                INNER JOIN {user_enrolments} ue
                    ON en.id = ue.enrolid
            WHERE ".$where;
        $queryparams = [
                            'userid' => $params['userid'],
                            'courseid' => $params['courseid'],
                        ];
        $rs = $DB->get_recordset_sql($sql, $queryparams);

        // If a result is found, we use the method get_enrolments_by_date to return the result.
        if (!empty($rs)) {
            foreach ($rs as $enrol) {
                foreach ($enrol as $key => $value) {
                    if (
                            $key == 'id'
                        && !empty($value)
                    ) {
                        return self::get_enrolments_by_date(0, $value);
                    }
                }
            }
        }
        return [];
    }


    /**
     * Returns description of method result value.
     * @return external_description.
     */
    public static function search_enrolment_returns() {
        return new external_multiple_structure(
            new external_single_structure(
                [
                    'id' => new external_value(PARAM_INT, get_string('return_id', 'local_myddleware')),
                    'userid' => new external_value(PARAM_INT, get_string('return_userid', 'local_myddleware')),
                    'courseid' => new external_value(PARAM_INT, get_string('return_courseid', 'local_myddleware')),
                    'roleid' => new external_value(PARAM_INT, get_string('return_roleid', 'local_myddleware')),
                    'status' => new external_value(PARAM_TEXT, get_string('return_status', 'local_myddleware')),
                    'enrol' => new external_value(PARAM_TEXT, get_string('return_enrol', 'local_myddleware')),
                    'timestart' => new external_value(PARAM_INT, get_string('return_timestart', 'local_myddleware')),
                    'timeend' => new external_value(PARAM_INT, get_string('return_timeend', 'local_myddleware')),
                    'timecreated' => new external_value(PARAM_INT, get_string('return_timecreated', 'local_myddleware')),
                    'timemodified' => new external_value(PARAM_INT, get_string('return_timemodified', 'local_myddleware')),
                ]
            )
        );
    }

    /**
     * Returns description of method parameters.
     * @return external_function_parameters.
     */
    public static function get_course_completion_by_date_parameters() {
        return new external_function_parameters(
            [
                'time_modified' => new external_value(
                    PARAM_INT, get_string('param_timemodified', 'local_myddleware'), VALUE_DEFAULT, 0),
                'id' => new external_value(PARAM_INT, get_string('param_id', 'local_myddleware'), VALUE_DEFAULT, 0),
            ]
        );
    }

    /**
     * This function search completion created after the date $timemodified in parameters.
     * @param int $timemodified
     * @param int $id
     * @return an array with the detail of each completion (id,userid,completionstate,timemodified,moduletype,instance,courseid).
     */
    public static function get_course_completion_by_date($timemodified, $id) {
        global $DB, $CFG;
        require_once($CFG->dirroot . "/course/externallib.php");

        // Parameter validation.
        $params = self::validate_parameters(
            self::get_course_completion_by_date_parameters(),
            ['time_modified' => $timemodified, 'id' => $id]
        );

        // Context validation.
        $context = context_system::instance();
        self::validate_context($context);

        // Get the subquery to filter only records linked to the tenant of the current user.
        $wheretenant = component_class_callback('tool_tenant\\tenancy', 'get_users_subquery',
            [true, true, 'userid'], '');

        // Prepare the query condition.
        if (!empty($id)) {
            $where = (!empty($wheretenant) ? $wheretenant : "")." id = :id ";
        } else {
            $where = (!empty($wheretenant) ? $wheretenant : "")." timecompleted > :timemodified  OR reaggregate > 0 ";
        }
        $queryparams = [
                            'id' => (!empty($params['id']) ? $params['id'] : ''),
                            'timemodified' => (!empty($params['time_modified']) ? $params['time_modified'] : ''),
                        ];
        $returncompletions = [];
        // Select enrolment modified after the date in input.
        $selectedcompletions = $DB->get_records_select('course_completions', $where, $queryparams, ' timecompleted ASC ', '*');

        // Security check to validate the courses.
        $courseids = array_unique(array_column($selectedcompletions, 'course'));
        list($courses, $warnings) = core_external\util::validate_courses($courseids, [], true);

        if (!empty($selectedcompletions)) {
            // Date ref management : date ref is usually the timecompleted.
            // But if reaggregate is not empty we have to keep the smaller value of this field.
            $daterefoverride = -1;
            // Reaggregate could be set.
            // In this case, the timecompleted will be updated with the time in reaggregate field the next time the cron job runs.
            // So we have to keep reaggregate as the reference date.
            // Because we have to read the completion after the next cron job runs.
            foreach ($selectedcompletions as $selectedcompletion) {
                // Security check to validate the courses.
                if (empty($courses[$selectedcompletion->course])) {
                    continue;
                }
                // Keep the smaller value of reaggregateif it exists.
                if ($selectedcompletion->reaggregate > 0 &&
                   ($selectedcompletion->reaggregate < $daterefoverride || $daterefoverride == -1)) {
                    $daterefoverride = $selectedcompletion->reaggregate;
                }
            }

            // Prepare result.
            foreach ($selectedcompletions as $selectedcompletion) {
                // Security check to validate the courses.
                if (empty($courses[$selectedcompletion->course])) {
                    continue;
                }
                // We keep only completion with timecompleted not null.
                // Ssome completion could have reaggregate not null and timecompleted null.
                if (empty($selectedcompletion->timecompleted)) {
                    continue;
                }
                // Set date_ref_override if there is at least one reaggregate value (-1 second because we use > in Myddleware).
                $completiondata = [
                    'id' => $selectedcompletion->id,
                    'userid' => $selectedcompletion->userid,
                    'courseid' => $selectedcompletion->course,
                    'timeenrolled' => $selectedcompletion->timeenrolled,
                    'timestarted' => $selectedcompletion->timestarted,
                    'timecompleted' => $selectedcompletion->timecompleted,
                    'date_ref_override' => ($daterefoverride != -1 ? $daterefoverride - 1 : 0),
                ];
                // Prepare result.
                $returncompletions[] = $completiondata;
            }
        }
        return $returncompletions;
    }

    /**
     * Returns description of method result value
     * @return external_description
     */
    public static function get_course_completion_by_date_returns() {
        return new external_multiple_structure(
            new external_single_structure(
                [
                    'id' => new external_value(PARAM_INT, get_string('return_id', 'local_myddleware')),
                    'userid' => new external_value(PARAM_INT, get_string('return_userid', 'local_myddleware')),
                    'courseid' => new external_value(
                        PARAM_INT, get_string('return_courseid', 'local_myddleware'), VALUE_DEFAULT, 0),
                    'timeenrolled' => new external_value(PARAM_INT, get_string('return_timeenrolled', 'local_myddleware')),
                    'timestarted' => new external_value(PARAM_INT, get_string('return_timestarted', 'local_myddleware')),
                    'timecompleted' => new external_value(PARAM_INT, get_string('return_timecompleted', 'local_myddleware')),
                    'date_ref_override' => new external_value(
                        PARAM_INT, get_string('return_date_ref_override', 'local_myddleware')),
                ]
            )
        );
    }


     /**
      * Returns description of method parameters.
      * @return external_function_parameters.
      */
    public static function get_user_compentencies_by_date_parameters() {
        return new external_function_parameters(
            [
                'time_modified' => new external_value(
                    PARAM_INT, get_string('param_timemodified', 'local_myddleware'), VALUE_DEFAULT, 0),
                'id' => new external_value(PARAM_INT, get_string('param_id', 'local_myddleware'), VALUE_DEFAULT, 0),
            ]
        );
    }

    /**
     * This function search the user competencies created or modified after after the datime $timemodified.
     * @param int $timemodified
     * @param int $id
     * @return the list of user compentencies.
     */
    public static function get_user_compentencies_by_date($timemodified, $id) {
        global $DB;
        // Parameter validation.
        $params = self::validate_parameters(
            self::get_user_compentencies_by_date_parameters(),
            ['time_modified' => $timemodified, 'id' => $id]
        );

        // Context validation.
        $context = context_system::instance();
        self::validate_context($context);
        require_capability('moodle/competency:usercompetencyview', $context);

        // Get the subquery to filter only records linked to the tenant of the current user.
        $wheretenant = component_class_callback('tool_tenant\\tenancy', 'get_users_subquery',
            [true, true, 'userid'], '');

        // Prepare the query condition.
        if (!empty($id)) {
            $where = (!empty($wheretenant) ? $wheretenant : "")." id = :id ";
        } else {
            $where = (!empty($wheretenant) ? $wheretenant : "")." timemodified > :timemodified ";
        }
        $queryparams = [
                            'id' => (!empty($params['id']) ? $params['id'] : ''),
                            'timemodified' => (!empty($params['time_modified']) ? $params['time_modified'] : ''),
                        ];

        // Select the user compencies modified after the datime $timemodified. We select them order by timemodified ascending.
        $selectedusercompetencies = $DB->get_records_select('competency_usercomp', $where, $queryparams, ' timemodified ASC ');

        // Prepare result.
        $returnedusercompetencies = [];
        if (!empty($selectedusercompetencies)) {
            foreach ($selectedusercompetencies as $selectedusercompetency) {
                // Add competency header data to the user compentency.
                $competency = user_competency::get_competency_by_usercompetencyid($selectedusercompetency->id);
                $selectedusercompetency->competency_shortname = $competency->get('shortname');
                $selectedusercompetency->competency_description = $competency->get('description');
                $selectedusercompetency->competency_descriptionformat = $competency->get('descriptionformat');
                $selectedusercompetency->competency_idnumber = $competency->get('idnumber');
                $selectedusercompetency->competency_competencyframeworkid = $competency->get('competencyframeworkid');
                $selectedusercompetency->competency_parentid = $competency->get('parentid');
                $selectedusercompetency->competency_path = $competency->get('path');
                $selectedusercompetency->competency_sortorder = $competency->get('sortorder');
                $selectedusercompetency->competency_ruletype = $competency->get('ruletype');
                $selectedusercompetency->competency_ruleoutcome = $competency->get('ruleoutcome');
                $selectedusercompetency->competency_ruleconfig = $competency->get('ruleconfig');
                $selectedusercompetency->competency_scaleid = $competency->get('scaleid');
                $selectedusercompetency->competency_scaleconfiguration = $competency->get('scaleconfiguration');
                $selectedusercompetency->competency_timecreated = $competency->get('timecreated');
                $selectedusercompetency->competency_timemodified = $competency->get('timemodified');
                $selectedusercompetency->competency_usermodified = $competency->get('usermodified');
                $returnedusercompetencies[] = $selectedusercompetency;
            }
        }
        return $returnedusercompetencies;
    }


    /**
     * Returns description of method result value.
     * @return external_description.
     */
    public static function get_user_compentencies_by_date_returns() {
        return new external_multiple_structure(
            new external_single_structure(
                [
                    'id' => new external_value(PARAM_INT, get_string('return_id', 'local_myddleware')),
                    'userid' => new external_value(PARAM_INT, get_string('return_userid', 'local_myddleware')),
                    'competencyid' => new external_value(PARAM_INT, get_string('return_competencyid', 'local_myddleware')),
                    'status' => new external_value(PARAM_INT, get_string('return_status', 'local_myddleware')),
                    'reviewerid' => new external_value(PARAM_INT, get_string('return_reviewerid', 'local_myddleware')),
                    'proficiency' => new external_value(PARAM_INT, get_string('return_proficiency', 'local_myddleware')),
                    'grade' => new external_value(PARAM_INT, get_string('return_grade', 'local_myddleware')),
                    'timecreated' => new external_value(PARAM_INT, get_string('return_timecreated', 'local_myddleware')),
                    'timemodified' => new external_value(PARAM_INT, get_string('return_timemodified', 'local_myddleware')),
                    'usermodified' => new external_value(PARAM_INT, get_string('return_usermodified', 'local_myddleware')),
                    'competency_shortname' => new external_value(
                        PARAM_TEXT, get_string('return_competency_shortname', 'local_myddleware')),
                    'competency_description' => new external_value(
                        PARAM_CLEANHTML, get_string('return_competency_description', 'local_myddleware')),
                    'competency_descriptionformat' => new external_value(
                        PARAM_INT, get_string('return_competency_descriptionformat', 'local_myddleware')),
                    'competency_idnumber' => new external_value(
                        PARAM_TEXT, get_string('return_competency_idnumber', 'local_myddleware')),
                    'competency_competencyframeworkid' => new external_value(
                        PARAM_INT, get_string('return_competency_competencyframeworkid', 'local_myddleware')),
                    'competency_parentid' => new external_value(
                        PARAM_INT, get_string('return_competency_parentid', 'local_myddleware')),
                    'competency_path' => new external_value(
                        PARAM_TEXT, get_string('return_competency_path', 'local_myddleware')),
                    'competency_sortorder' => new external_value(
                        PARAM_INT, get_string('return_competency_sortorder', 'local_myddleware')),
                    'competency_ruletype' => new external_value(
                        PARAM_TEXT, get_string('return_competency_ruletype', 'local_myddleware')),
                    'competency_ruleoutcome' => new external_value(
                        PARAM_INT, get_string('return_competency_ruleoutcome', 'local_myddleware')),
                    'competency_ruleconfig' => new external_value(
                        PARAM_TEXT, get_string('return_competency_ruleconfig', 'local_myddleware')),
                    'competency_scaleid' => new external_value(
                        PARAM_INT, get_string('return_competency_scaleid', 'local_myddleware')),
                    'competency_scaleconfiguration' => new external_value(
                        PARAM_TEXT, get_string('return_competency_scaleconfiguration', 'local_myddleware')),
                    'competency_timecreated' => new external_value(
                        PARAM_INT, get_string('return_competency_timecreated', 'local_myddleware')),
                    'competency_timemodified' => new external_value(
                        PARAM_INT, get_string('return_competency_timemodified', 'local_myddleware')),
                    'competency_usermodified' => new external_value(
                        PARAM_INT, get_string('return_competency_usermodified', 'local_myddleware')),
                ]
            )
        );
    }

     /**
      * Returns description of method parameters.
      * @return external_function_parameters.
      */
    public static function get_competency_module_completion_by_date_parameters() {
        return new external_function_parameters(
            [
                'time_modified' => new external_value(
                    PARAM_INT, get_string('param_timemodified', 'local_myddleware'), VALUE_DEFAULT, 0),
                'id' => new external_value(PARAM_INT, get_string('param_id', 'local_myddleware'), VALUE_DEFAULT, 0),
            ]
        );
    }

    /**
     * This function search the user competencies created or modified after after the datime $timemodified.
     * @param int $timemodified
     * @param int $id
     * @return the list of competency module completions
     */
    public static function get_competency_module_completion_by_date($timemodified, $id) {
        global $DB;
        // Parameter validation.
        $params = self::validate_parameters(
            self::get_user_compentencies_by_date_parameters(),
            ['time_modified' => $timemodified, 'id' => $id]
        );

        // Context validation.
        $context = context_system::instance();
        self::validate_context($context);
        require_capability('moodle/competency:usercompetencyview', $context);

        // Prepare the query condition.
        if (!empty($id)) {
            $where = ' competency_modulecomp.id = :id';
        } else {
            $where = ' competency_modulecomp.timemodified > :timemodified';
        }
        $queryparams = [
                            'id' => (!empty($params['id']) ? $params['id'] : ''),
                            'timemodified' => (!empty($params['time_modified']) ? $params['time_modified'] : ''),
                        ];

        $sql = "
            SELECT
                competency_modulecomp.id,
                competency_modulecomp.cmid,
                competency_modulecomp.timecreated,
                competency_modulecomp.timemodified,
                competency_modulecomp.usermodified,
                competency_modulecomp.sortorder,
                competency_modulecomp.competencyid,
                competency_modulecomp.ruleoutcome,
                course.id courseid,
                modules.name as modulename,
                course.fullname as coursemodulename
            FROM {competency_modulecomp} competency_modulecomp
                LEFT OUTER JOIN {course_modules} course_modules
                    ON competency_modulecomp.cmid = course_modules.id
                    LEFT OUTER JOIN {modules} modules
                        ON course_modules.module = modules.id
                    LEFT OUTER JOIN {course} course
                        ON course_modules.course = course.id
            WHERE
                ".$where."
            ";

        // Select the user compencies modified after the datime $timemodified. We select them order by timemodified ascending.
        $rs = $DB->get_recordset_sql($sql, $queryparams);

        $competencymodulecompletions = [];
        if (!empty($rs)) {
            foreach ($rs as $competencymodulecompletionrecords) {
                $courseerror = false;
                foreach ($competencymodulecompletionrecords as $key => $value) {
                    // Validate course.
                    if ($key == 'courseid') {
                        list($courses, $warnings) = core_external\util::validate_courses([$value], [], true);
                        if (empty($courses[$value])) {
                            $courseerror = true;
                            break;
                        }
                    }
                    $competencymodulecompletion[$key] = $value;
                }
                // If error we go to the next record.
                if ($courseerror) {
                    continue;
                }
                $competencymodulecompletions[] = $competencymodulecompletion;
            }
        }
        return $competencymodulecompletions;
    }


    /**
     * Returns description of method result value.
     * @return external_description.
     */
    public static function get_competency_module_completion_by_date_returns() {
        return new external_multiple_structure(
            new external_single_structure(
                [
                    'id' => new external_value(PARAM_INT, get_string('return_id', 'local_myddleware')),
                    'cmid' => new external_value(PARAM_INT, get_string('return_coursemoduleid', 'local_myddleware')),
                    'timecreated' => new external_value(PARAM_INT, get_string('return_timecreated', 'local_myddleware')),
                    'timemodified' => new external_value(PARAM_INT, get_string('return_timemodified', 'local_myddleware')),
                    'usermodified' => new external_value(PARAM_INT, get_string('return_usermodified', 'local_myddleware')),
                    'sortorder' => new external_value(PARAM_INT, get_string('return_sortorder', 'local_myddleware')),
                    'competencyid' => new external_value(PARAM_INT, get_string('return_competencyid', 'local_myddleware')),
                    'ruleoutcome' => new external_value(PARAM_INT, get_string('return_ruleoutcome', 'local_myddleware')),
                    'courseid' => new external_value(PARAM_INT, get_string('return_courseid', 'local_myddleware')),
                    'modulename' => new external_value(PARAM_TEXT, get_string('return_modulename', 'local_myddleware')),
                    'coursemodulename' => new external_value(PARAM_TEXT, get_string('return_coursemodulename', 'local_myddleware')),
                ]
            )
        );
    }

    /**
     * Returns description of method parameters.
     * @return external_function_parameters.
     */
    public static function get_user_grades_parameters() {
        return new external_function_parameters(
            [
                'time_modified' => new external_value(
                    PARAM_INT, get_string('param_timemodified', 'local_myddleware'), VALUE_DEFAULT, 0),
                'id' => new external_value(PARAM_INT, get_string('param_id', 'local_myddleware'), VALUE_DEFAULT, 0),
            ]
        );
    }

    /**
     * This function search completion created after the date $timemodified in parameters.
     * @param int $timemodified
     * @param int $id
     * @return an array with the detail of each grades.
     */
    public static function get_user_grades($timemodified, $id) {
        global $DB;

        // Parameter validation.
        $params = self::validate_parameters(
            self::get_user_grades_parameters(),
            ['time_modified' => $timemodified, 'id' => $id]
        );

        // Context validation.
        $context = context_system::instance();
        self::validate_context($context);
        require_capability('moodle/grade:viewall', $context);

        // Get the subquery to filter only records linked to the tenant of the current user.
        $wheretenant = component_class_callback('tool_tenant\\tenancy', 'get_users_subquery',
            [true, true, 'grd.userid'], '');

        // Prepare the query condition.
        if (!empty($id)) {
            $where = (!empty($wheretenant) ? $wheretenant : "")." grd.id = :id ";
        } else {
            $where = (!empty($wheretenant) ? $wheretenant : "")." grd.timemodified > :timemodified ";
        }
        $queryparams = [
                            'id' => (!empty($params['id']) ? $params['id'] : ''),
                            'timemodified' => (!empty($params['time_modified']) ? $params['time_modified'] : ''),
                        ];

        // Retrieve token list (including linked users firstname/lastname and linked services name).
        $sql = "
            SELECT
                grd.id,
                grd.itemid,
                grd.userid,
                grd.rawgrade,
                grd.rawgrademax,
                grd.rawgrademin,
                grd.rawscaleid,
                grd.usermodified,
                grd.finalgrade,
                grd.hidden,
                grd.locked,
                grd.locktime,
                grd.exported,
                grd.overridden,
                grd.excluded,
                grd.feedback,
                grd.feedbackformat,
                grd.information,
                grd.informationformat,
                grd.timecreated,
                grd.timemodified,
                grd.aggregationstatus,
                grd.aggregationweight,
                itm.courseid,
                itm.itemname,
                itm.itemtype,
                itm.itemmodule,
                itm.iteminstance,
                crs.fullname course_fullname,
                crs.shortname course_shortname
            FROM {grade_grades} grd
            INNER JOIN {grade_items} itm
                ON grd.itemid = itm.id
            LEFT OUTER JOIN {course} crs
                ON itm.courseid = crs.id
            WHERE
                ".$where."
            ORDER BY grd.timemodified ASC, grd.id ASC
                ";
        $rs = $DB->get_recordset_sql($sql, $queryparams);

        $grades = [];
        if (!empty($rs)) {
            foreach ($rs as $graderecords) {
                foreach ($graderecords as $key => $value) {
                    $grade[$key] = $value;
                }
                $grades[] = $grade;
            }
        }
        return $grades;
    }

     /**
      * Returns description of method result value.
      * @return external_description.
      */
    public static function get_user_grades_returns() {
        return new external_multiple_structure(
            new external_single_structure(
                [
                    'id' => new external_value(PARAM_INT, get_string('return_id', 'local_myddleware')),
                    'itemid' => new external_value(PARAM_INT, get_string('return_itemid', 'local_myddleware')),
                    'userid' => new external_value(PARAM_INT, get_string('return_userid', 'local_myddleware')),
                    'rawgrade' => new external_value(PARAM_FLOAT, get_string('return_rawgrade', 'local_myddleware')),
                    'rawgrademax' => new external_value(PARAM_FLOAT, get_string('return_rawgrademax', 'local_myddleware')),
                    'rawgrademin' => new external_value(PARAM_FLOAT, get_string('return_rawgrademin', 'local_myddleware')),
                    'rawscaleid' => new external_value(PARAM_INT, get_string('return_rawscaleid', 'local_myddleware')),
                    'usermodified' => new external_value(PARAM_INT, get_string('return_usermodified', 'local_myddleware')),
                    'finalgrade' => new external_value(PARAM_FLOAT, get_string('return_finalgrade', 'local_myddleware')),
                    'hidden' => new external_value(PARAM_INT, get_string('return_hidden', 'local_myddleware')),
                    'locked' => new external_value(PARAM_INT, get_string('return_locked', 'local_myddleware')),
                    'locktime' => new external_value(PARAM_INT, get_string('return_locktime', 'local_myddleware')),
                    'exported' => new external_value(PARAM_INT, get_string('return_exported', 'local_myddleware')),
                    'overridden' => new external_value(PARAM_INT, get_string('return_overridden', 'local_myddleware')),
                    'excluded' => new external_value(PARAM_INT, get_string('return_excluded', 'local_myddleware')),
                    'feedback' => new external_value(PARAM_TEXT, get_string('return_feedback', 'local_myddleware')),
                    'feedbackformat' => new external_value(PARAM_INT, get_string('return_feedbackformat', 'local_myddleware')),
                    'information' => new external_value(PARAM_TEXT, get_string('return_information', 'local_myddleware')),
                    'informationformat' => new external_value(
                        PARAM_INT, get_string('return_informationformat', 'local_myddleware')),
                    'timecreated' => new external_value(PARAM_INT, get_string('return_timecreated', 'local_myddleware')),
                    'timemodified' => new external_value(PARAM_INT, get_string('return_timemodified', 'local_myddleware')),
                    'aggregationstatus' => new external_value(
                        PARAM_TEXT, get_string('return_aggregationstatus', 'local_myddleware')),
                    'aggregationweight' => new external_value(
                        PARAM_FLOAT, get_string('return_aggregationweight', 'local_myddleware')),
                    'courseid' => new external_value(PARAM_INT, get_string('return_courseid', 'local_myddleware')),
                    'itemname' => new external_value(PARAM_TEXT, get_string('return_itemname', 'local_myddleware')),
                    'itemtype' => new external_value(PARAM_TEXT, get_string('return_itemtype', 'local_myddleware')),
                    'itemmodule' => new external_value(PARAM_TEXT, get_string('return_itemmodule', 'local_myddleware')),
                    'iteminstance' => new external_value(PARAM_TEXT, get_string('return_iteminstance', 'local_myddleware')),
                    'course_fullname' => new external_value(PARAM_TEXT, get_string('return_fullname', 'local_myddleware')),
                    'course_shortname' => new external_value(PARAM_TEXT, get_string('return_shortname', 'local_myddleware')),
                ]
            )
        );
    }

    /**
     * Returns description of method parameters.
     * @return external_function_parameters.
     */
    public static function get_quiz_attempts_parameters() {
        return new external_function_parameters(
            [
                'time_modified' => new external_value(
                    PARAM_INT, get_string('param_timemodified', 'local_myddleware'), VALUE_DEFAULT, 0),
                'id' => new external_value(PARAM_INT, get_string('param_id', 'local_myddleware'), VALUE_DEFAULT, 0),
            ]
        );
    }

    /**
     * This function search completion created after the date $timemodified in parameters.
     * @param int $timemodified
     * @param int $id
     * @return an array with the detail of each quizzes.
     */
    public static function get_quiz_attempts($timemodified, $id) {
        global $USER, $DB;

        // Parameter validation.
        $params = self::validate_parameters(
            self::get_users_completion_parameters(),
            ['time_modified' => $timemodified, 'id' => $id]
        );

        // Context validation.
        $context = context_user::instance($USER->id);
        self::validate_context($context);

        require_capability('moodle/user:viewdetails', $context);

        // Prepare the query condition.
        if (!empty($id)) {
            $where = ' att.id = :id';
        } else {
            $where = ' att.timemodified > :timemodified';
        }
        $queryparams = [
                            'id' => (!empty($params['id']) ? $params['id'] : ''),
                            'timemodified' => (!empty($params['time_modified']) ? $params['time_modified'] : ''),
                        ];

        // Retrieve token list (including linked users firstname/lastname and linked services name).
        $sql = "
            SELECT
                att.id,
                att.userid,
                att.attempt,
                att.state,
                att.timefinish,
                att.timemodified,
                att.timemodifiedoffline,
                att.timecheckstate,
                att.sumgrades,
                att.gradednotificationsenttime,
                att.uniqueid,
                qz.id as quizid,
                qz.course as courseid,
                qz.name,
                grd.grade,
                cm.id as cmid
            FROM {quiz_attempts} att
            INNER JOIN {quiz} qz
                ON qz.id = att.quiz
            LEFT JOIN {quiz_grades} grd
                ON grd.quiz = att.quiz
                AND grd.userid = att.userid
            INNER JOIN {course_modules} cm
                ON cm.instance = qz.id
                INNER JOIN {modules} md
                    ON md.id = cm.module
                    AND md.name = 'quiz'
            WHERE
                ".$where."
            ORDER BY att.timemodified ASC, att.id ASC
                ";
        $rs = $DB->get_recordset_sql($sql, $queryparams);

        $quizattempts = [];
        if (!empty($rs)) {
            foreach ($rs as $attemps) {
                foreach ($attemps as $key => $value) {
                    $attemp[$key] = $value;
                }
                $quizattempts[] = $attemp;
            }
        }
        return $quizattempts;
    }

     /**
      * Returns description of method result value.
      * @return external_description.
      */
    public static function get_quiz_attempts_returns() {
        return new external_multiple_structure(
            new external_single_structure(
                [
                    'id' => new external_value(PARAM_INT, get_string('return_id', 'local_myddleware')),
                    'userid' => new external_value(PARAM_INT, get_string('return_userid', 'local_myddleware')),
                    'attempt' => new external_value(PARAM_INT, get_string('return_attempt', 'local_myddleware')),
                    'state' => new external_value(PARAM_TEXT, get_string('return_state', 'local_myddleware')),
                    'timefinish' => new external_value(PARAM_INT, get_string('return_timefinish', 'local_myddleware')),
                    'timemodified' => new external_value(PARAM_INT, get_string('return_timemodified', 'local_myddleware')),
                    'timemodifiedoffline' => new external_value(
                        PARAM_INT, get_string('return_timemodifiedoffline', 'local_myddleware')),
                    'timecheckstate' => new external_value(PARAM_INT, get_string('return_timecheckstate', 'local_myddleware')),
                    'sumgrades' => new external_value(PARAM_FLOAT, get_string('return_sumgrades', 'local_myddleware')),
                    'gradednotificationsenttime' => new external_value(
                        PARAM_INT, get_string('return_gradednotificationsenttime', 'local_myddleware')),
                    'uniqueid' => new external_value(PARAM_INT, get_string('return_uniqueid', 'local_myddleware')),
                    'quizid' => new external_value(PARAM_INT, get_string('return_quizid', 'local_myddleware')),
                    'courseid' => new external_value(PARAM_INT, get_string('return_courseid', 'local_myddleware')),
                    'name' => new external_value(PARAM_TEXT, get_string('return_name', 'local_myddleware')),
                    'grade' => new external_value(PARAM_FLOAT, get_string('return_grade', 'local_myddleware')),
                    'cmid' => new external_value(PARAM_INT, get_string('return_cmid', 'local_myddleware')),
                ]
            )
        );
    }



    /**
     * Returns description of method parameters.
     * @return external_function_parameters.
     */
    public static function get_course_completion_percentage_parameters() {
        return new external_function_parameters(
            [
                'time_modified' => new external_value(
                    PARAM_INT, get_string('param_timemodified', 'local_myddleware'), VALUE_DEFAULT, 0),
                'userid_courseid' => new external_value(PARAM_TEXT, get_string('param_id', 'local_myddleware'), VALUE_DEFAULT, 0),
            ]
        );
    }

    /**
     * This function calculates the completion percentage for course completions.
     * @param int $timemodified
     * @param int $userid_courseid
     * @return array with completion percentage details
     */
    public static function get_course_completion_percentage($timemodified, $userid_courseid) {
        global $DB, $CFG;
        require_once($CFG->libdir . '/completionlib.php');
        $returncompletions = [];

        $id = 0;
        // Parameter validation.
        $params = self::validate_parameters(
            self::get_course_completion_percentage_parameters(),
            ['time_modified' => $timemodified, 'userid_courseid' => $userid_courseid]
        );

        // Context validation.
        $context = context_system::instance();
        self::validate_context($context);

        // Unified percentage semantics: when the local_myddleware/percentage_required_only
        // flag is enabled, only activities ticked as course completion criteria
        // (criteriatype 4) count towards the percentage. Default keeps legacy counting.
        $requiredonly = (bool)get_config('local_myddleware', 'percentage_required_only');

        // Get the last module completion id for the user/course ids.
        if (!empty($params['userid_courseid'])) {
            $sql = "
                SELECT
                    cmc.id,
                    cmc.userid,
                    cmc.completionstate,
                    cmc.timemodified,
                    cm.id coursemoduleid,
                    cm.module moduletype,
                    cm.instance,
                    cm.section,
                    cm.course courseid
                FROM {course_modules_completion} cmc
                INNER JOIN {course_modules} cm
                    ON cm.id = cmc.coursemoduleid
                WHERE
                        cmc.userid = :userid
                    AND cm.course = :courseid
                ORDER BY timemodified DESC
                LIMIT 1
                ";
            // Get user from id  (id format <user_id>_<course_id>.
            $ids = explode('_', $params['userid_courseid']);
            $queryparams = [
                                 'userid' => $ids[0],
                                 'courseid' => $ids[1],
                            ];
            $rs = $DB->get_recordset_sql($sql, $queryparams);
            if (!empty($rs)) {
                // Get the id of the completion found.
                foreach ($rs as $value) {
                    $id = current($value);
                }
            }
        }
        // Tenant filter and course validation are done in this function.
        $selectedcompletions = self::get_users_completion($timemodified, $id);

        if (!empty($selectedcompletions)) {
            // Remove duplicate completion with key user/course (keep the newest one).
            // In case of several modules have been completed by the same user in the same course.
            $selectedcompletionsclean = [];
            foreach ($selectedcompletions as $key => $selectedcompletion) {
                $key = $selectedcompletion['userid'].'_'.$selectedcompletion['courseid'];
                if (!isset($selectedcompletionsclean[$key]) ||
                    $selectedcompletion['timemodified'] > $selectedcompletionsclean[$key]['timemodified']) {
                    $selectedcompletionsclean[$key] = $selectedcompletion;
                }
            }
            // Should never happen.
            if (empty($selectedcompletionsclean)) {
                return [];
            }

            // Process each completion record and calculate percentage.
            foreach ($selectedcompletionsclean as $selectedcompletion) {
                // Calculate completion percentage for this user/course combination.
                $percentage = 0;
                $completedactivities = 0;
                $totalactivities = 0;
                $overallstatus = 'Unknown';
                $error = '';
                try {
                    // Get the course object.
                    $course = $DB->get_record('course', ['id' => $selectedcompletion['courseid']], '*', MUST_EXIST);
                    // Check if completion is enabled for this course.
                    $completion = new completion_info($course);
                    if ($completion->is_enabled()) {
                        // Get course completion status.
                        $iscomplete = $completion->is_course_complete($selectedcompletion['userid']);
                        $overallstatus = $iscomplete ? 'Complete' : 'Incomplete';

                        $requiredcmidsmap = null;
                        if ($requiredonly) {
                            $requiredcmids = $DB->get_fieldset_select(
                                'course_completion_criteria',
                                'moduleinstance',
                                'course = :courseid AND criteriatype = 4',
                                ['courseid' => $selectedcompletion['courseid']]
                            );
                            if (empty($requiredcmids)) {
                                // No completion criteria configured: skip the record entirely so the
                                // integration keeps the last synced value instead of writing zeros.
                                debugging('local_myddleware: course ' . $selectedcompletion['courseid'] .
                                    ' has no activity completion criteria; completion sync skipped.',
                                    DEBUG_DEVELOPER);
                                continue;
                            }
                            $requiredcmidsmap = array_flip($requiredcmids);
                        }
                        // Get all activities with completion tracking.
                        $modinfo = get_fast_modinfo($course, $selectedcompletion['userid']);

                        foreach ($modinfo->get_cms() as $cm) {
                            if ($requiredonly && !isset($requiredcmidsmap[$cm->id])) {
                                continue;
                            }
                            // Only count activities that have completion tracking enabled.
                            if ($cm->completion != COMPLETION_TRACKING_NONE) {
                                $totalactivities++;
                                // Get completion data for this activity.
                                $completiondata = $completion->get_data($cm, false, $selectedcompletion['userid']);
                                // Check if activity is completed.
                                if ($completiondata->completionstate == COMPLETION_COMPLETE ||
                                    $completiondata->completionstate == COMPLETION_COMPLETE_PASS) {
                                    $completedactivities++;
                                }
                            }
                        }
                        // Calculate percentage.
                        if ($totalactivities > 0) {
                            $percentage = round(($completedactivities / $totalactivities) * 100, 2);
                        }
                        // If no activities with completion tracking, try course-level completion criteria.
                        if ($totalactivities == 0) {
                            $criteria = completion_criteria::fetch_all(['course' => $selectedcompletion['courseid']]);
                            $totalcriteria = count($criteria);
                            $completedcriteria = 0;
                            foreach ($criteria as $criterion) {
                                $completioncriterion = $criterion->get_completion($selectedcompletion['userid']);
                                if ($completioncriterion && $completioncriterion->is_complete()) {
                                    $completedcriteria++;
                                }
                            }
                            $totalactivities = $totalcriteria;
                            $completedactivities = $completedcriteria;

                            if ($totalcriteria > 0) {
                                $percentage = round(($completedcriteria / $totalcriteria) * 100, 2);
                            }
                        }
                    } else {
                        $error = 'Completion tracking not enabled';
                    }
                } catch (Exception $e) {
                    $error = 'Exception: ' . $e->getMessage();
                }

                // Prepare result with same structure as course_completion_by_date but with percentage.
                $completiondata = [
                    'id' => $selectedcompletion['userid'].'_'.$selectedcompletion['courseid'],
                    'userid' => $selectedcompletion['userid'],
                    'courseid' => $selectedcompletion['courseid'],
                    'percentage' => $percentage,
                    'completed_activities' => $completedactivities,
                    'total_activities' => $totalactivities,
                    'overall_status' => $overallstatus,
                    'timemodified' => $selectedcompletion['timemodified'],
                    'error' => $error,
                ];
                $returncompletions[] = $completiondata;
            }
        }
        return $returncompletions;
    }

    /**
     * Returns description of method result value.
     * @return external_description.
     */
    public static function get_course_completion_percentage_returns() {
        return new external_multiple_structure(
            new external_single_structure(
                [
                    'id' => new external_value(PARAM_TEXT, get_string('return_id', 'local_myddleware')),
                    'userid' => new external_value(PARAM_INT, get_string('return_userid', 'local_myddleware')),
                    'courseid' => new external_value(PARAM_INT, get_string('return_courseid', 'local_myddleware')),
                    'timemodified' => new external_value(PARAM_INT, get_string('return_timemodified', 'local_myddleware')),
                    'percentage' => new external_value(PARAM_FLOAT, get_string('return_percentage', 'local_myddleware')),
                    'completed_activities' => new external_value(
                        PARAM_INT, get_string('return_completedactivities', 'local_myddleware')),
                    'total_activities' => new external_value(PARAM_INT, get_string('return_totalactivities', 'local_myddleware')),
                    'overall_status' => new external_value(PARAM_TEXT, get_string('return_overallstatus', 'local_myddleware')),
                    'error' => new external_value(PARAM_TEXT, 'Error message if any'),
                ]
            )
        );
    }

    // =========================================================================
    // Method: get_course_completion_percentage_by_country
    // Custom method to filter completion percentage by user country profile field.
    // Added by JAA patch 2026-03-23.
    // =========================================================================

    /**
     * Returns description of method parameters.
     * @return external_function_parameters.
     */
    public static function get_course_completion_percentage_by_country_parameters() {
        return new external_function_parameters(
            [
                "time_modified" => new external_value(
                    PARAM_INT, get_string("param_timemodified", "local_myddleware"), VALUE_DEFAULT, 0),
                "country_filter" => new external_value(
                    PARAM_TEXT, "Country profile field shortname (e.g. arg, mex, col)", VALUE_REQUIRED),
                "ws_limit" => new external_value(
                    PARAM_INT,
                    "Max rows to return (0 = no limit). Paged backfill draining.",
                    VALUE_DEFAULT,
                    0
                ),
            ]
        );
    }

    /**
     * Calculates completion percentage for course completions,
     * filtered by a GROUP customfield (country) on a group that contains the user in the SAME course as the completion.
     * Replaces the previous user-profile-field filter so cross-program users do not leak completions across programs.
     * @param int $timemodified
     * @param string $country_filter Group customfield shortname (e.g. arg, roc, mex, col, per, ury).
     * @return array with completion percentage details
     */
    public static function get_course_completion_percentage_by_country($timemodified, $country_filter, $ws_limit = 0) {
        global $DB, $CFG;
        require_once($CFG->libdir . "/completionlib.php");
        $returncompletions = [];

        $params = self::validate_parameters(
            self::get_course_completion_percentage_by_country_parameters(),
            ["time_modified" => $timemodified, "country_filter" => $country_filter, "ws_limit" => $ws_limit]
        );

        $context = context_system::instance();
        self::validate_context($context);

        // Unified percentage semantics: when the local_myddleware/percentage_required_only
        // flag is enabled, only activities ticked as course completion criteria
        // (criteriatype 4 = activity completion) count towards the percentage, matching
        // get_groups_with_users_progress. Default (flag off/absent) keeps legacy counting.
        $requiredonly = (bool)get_config("local_myddleware", "percentage_required_only");
        $requiredcmidsbycourse = [];

        // Filter by group customfield instead of user profile field:
        // a completion is included only when the user is a member of a group, in the SAME
        // course as the completion, that has the customfield <country_filter> set to '1'.
        // This ensures we only sync completions inside the program (e.g. ROC) context,
        // and not unrelated completions that a multi-program user may have.
        $sql = "
            SELECT
                cmc.id,
                cmc.userid,
                cmc.completionstate,
                cmc.timemodified,
                cm.id coursemoduleid,
                cm.module moduletype,
                cm.instance,
                cm.section,
                cm.course courseid
            FROM {course_modules_completion} cmc
            INNER JOIN {course_modules} cm
                ON cm.id = cmc.coursemoduleid
            WHERE
                    cmc.timemodified > :timemodified
                AND EXISTS (
                    SELECT 1
                    FROM {groups_members} gm
                    INNER JOIN {groups} g
                        ON g.id = gm.groupid
                        AND g.courseid = cm.course
                    INNER JOIN {customfield_data} cfd
                        ON cfd.instanceid = g.id
                    INNER JOIN {customfield_field} cff
                        ON cff.id = cfd.fieldid
                    WHERE gm.userid = cmc.userid
                      AND cff.shortname = :country_filter
                      AND cfd.value = '1'
                )
            ORDER BY cmc.timemodified ASC
        ";
        $queryparams = [
            "timemodified" => $params["time_modified"],
            "country_filter" => $params["country_filter"],
        ];
        $rs = $DB->get_recordset_sql($sql, $queryparams, 0, (int)$params["ws_limit"]);

        $selectedcompletions = [];
        foreach ($rs as $record) {
            $key = $record->userid . "_" . $record->courseid;
            if (!isset($selectedcompletions[$key]) ||
                $record->timemodified > $selectedcompletions[$key]["timemodified"]) {
                $selectedcompletions[$key] = [
                    "userid" => $record->userid,
                    "courseid" => $record->courseid,
                    "timemodified" => $record->timemodified,
                ];
            }
        }
        $rs->close();

        if (empty($selectedcompletions)) {
            return [];
        }

        foreach ($selectedcompletions as $selectedcompletion) {
            $percentage = 0;
            $completedactivities = 0;
            $totalactivities = 0;
            $overallstatus = "Unknown";
            $error = "";

            try {
                $course = $DB->get_record("course", ["id" => $selectedcompletion["courseid"]], "*", MUST_EXIST);
                $completion = new completion_info($course);
                if ($completion->is_enabled()) {
                    $iscomplete = $completion->is_course_complete($selectedcompletion["userid"]);
                    $overallstatus = $iscomplete ? "Complete" : "Incomplete";
                    $requiredcmidsmap = null;
                    if ($requiredonly) {
                        $completioncourseid = (int)$selectedcompletion["courseid"];
                        if (!array_key_exists($completioncourseid, $requiredcmidsbycourse)) {
                            $requiredcmids = $DB->get_fieldset_select(
                                "course_completion_criteria",
                                "moduleinstance",
                                "course = :courseid AND criteriatype = 4",
                                ["courseid" => $completioncourseid]
                            );
                            $requiredcmidsbycourse[$completioncourseid] =
                                empty($requiredcmids) ? [] : array_flip($requiredcmids);
                        }
                        $requiredcmidsmap = $requiredcmidsbycourse[$completioncourseid];
                        if (empty($requiredcmidsmap)) {
                            // No completion criteria configured: skip the record entirely so the
                            // integration keeps the last synced value instead of writing zeros.
                            debugging("local_myddleware: course " . $completioncourseid .
                                " has no activity completion criteria; completion sync skipped.",
                                DEBUG_DEVELOPER);
                            continue;
                        }
                    }
                    // Course-generic modinfo (cached once per course, not rebuilt per user): the loop
                    // counts course-level completion-tracked activities and reads each user's state via
                    // get_data() with an explicit userid, so per-user modinfo is unused here and far
                    // slower at scale (per-user availability gets recomputed for every student).
                    $modinfo = get_fast_modinfo($course);
                    foreach ($modinfo->get_cms() as $cm) {
                        if ($requiredonly && !isset($requiredcmidsmap[$cm->id])) {
                            continue;
                        }
                        if ($cm->completion != COMPLETION_TRACKING_NONE) {
                            $totalactivities++;
                            $completiondata = $completion->get_data($cm, false, $selectedcompletion["userid"]);
                            if ($completiondata->completionstate == COMPLETION_COMPLETE ||
                                $completiondata->completionstate == COMPLETION_COMPLETE_PASS) {
                                $completedactivities++;
                            }
                        }
                    }
                    if ($totalactivities > 0) {
                        $percentage = round(($completedactivities / $totalactivities) * 100, 2);
                    }
                } else {
                    $error = "Completion tracking not enabled";
                }
            } catch (Exception $e) {
                $error = "Exception: " . $e->getMessage();
            }

            $completiondata = [
                "id" => $selectedcompletion["userid"] . "_" . $selectedcompletion["courseid"],
                "userid" => $selectedcompletion["userid"],
                "courseid" => $selectedcompletion["courseid"],
                "percentage" => $percentage,
                "completed_activities" => $completedactivities,
                "total_activities" => $totalactivities,
                "overall_status" => $overallstatus,
                "timemodified" => $selectedcompletion["timemodified"],
                "error" => $error,
            ];
            $returncompletions[] = $completiondata;
        }

        return $returncompletions;
    }

    /**
     * Returns description of method result value.
     * @return external_description.
     */
    public static function get_course_completion_percentage_by_country_returns() {
        return new external_multiple_structure(
            new external_single_structure(
                [
                    "id" => new external_value(PARAM_TEXT, get_string("return_id", "local_myddleware")),
                    "userid" => new external_value(PARAM_INT, get_string("return_userid", "local_myddleware")),
                    "courseid" => new external_value(PARAM_INT, get_string("return_courseid", "local_myddleware")),
                    "timemodified" => new external_value(PARAM_INT, get_string("return_timemodified", "local_myddleware")),
                    "percentage" => new external_value(PARAM_FLOAT, get_string("return_percentage", "local_myddleware")),
                    "completed_activities" => new external_value(
                        PARAM_INT, get_string("return_completedactivities", "local_myddleware")),
                    "total_activities" => new external_value(PARAM_INT, get_string("return_totalactivities", "local_myddleware")),
                    "overall_status" => new external_value(PARAM_TEXT, get_string("return_overallstatus", "local_myddleware")),
                    "error" => new external_value(PARAM_TEXT, "Error message if any"),
                ]
            )
        );
    }

    // =========================================================================
    // Method: get_courses_with_users_progress
    // Returns full course info + groups + enrolled students + completion + custom fields.
    // Designed for on-demand pull from Salesforce (button on Course record).
    // Added by JAA patch 2026-04-14.
    // =========================================================================

    /**
     * Returns description of method parameters.
     * @return external_function_parameters.
     */
    public static function get_courses_with_users_progress_parameters() {
        return new external_function_parameters(
            [
                "courseids" => new external_multiple_structure(
                    new external_value(PARAM_INT, "Moodle course ID"),
                    "List of course IDs to fetch",
                    VALUE_REQUIRED
                ),
            ]
        );
    }

    /**
     * For each course ID provided, returns the course info, its groups, and all enrolled
     * students with their completion data, last access and selected custom profile fields.
     * Only users with the "student" role are included.
     *
     * @param array $courseids Array of Moodle course IDs.
     * @return array
     */
    public static function get_courses_with_users_progress($courseids) {
        global $DB, $CFG;
        require_once($CFG->libdir . "/completionlib.php");
        require_once($CFG->libdir . "/enrollib.php");

        $params = self::validate_parameters(
            self::get_courses_with_users_progress_parameters(),
            ["courseids" => $courseids]
        );

        $context = context_system::instance();
        self::validate_context($context);
        require_capability("moodle/user:viewdetails", $context);

        // Custom profile fields we want to include in the response.
        $customfieldshortnames = ["residencia", "genero", "nacimiento"];

        // Resolve the "student" archetype role IDs once.
        $studentroleids = [];
        $studentroles = $DB->get_records("role", ["archetype" => "student"], "", "id");
        foreach ($studentroles as $r) {
            $studentroleids[] = (int)$r->id;
        }
        // Fallback: if no archetype student roles found, default to roleid 5 (Moodle default).
        if (empty($studentroleids)) {
            $studentroleids = [5];
        }

        // Pre-load the user_info_field IDs for the custom fields we care about.
        list($insql, $inparams) = $DB->get_in_or_equal($customfieldshortnames, SQL_PARAMS_NAMED, "cf");
        $customfields = $DB->get_records_select(
            "user_info_field",
            "shortname $insql",
            $inparams,
            "",
            "id, shortname"
        );
        $customfieldidtoshortname = [];
        foreach ($customfields as $cf) {
            $customfieldidtoshortname[(int)$cf->id] = $cf->shortname;
        }

        $result = [];

        foreach ($params["courseids"] as $courseid) {
            $coursebase = [
                "courseid" => (int)$courseid,
                "course_fullname" => null,
                "course_shortname" => null,
                "course_idnumber" => null,
                "course_visible" => 0,
                "course_startdate" => 0,
                "groups" => [],
                "users" => [],
                "error" => "",
            ];

            // 1) Course basic info ---------------------------------------------------
            $course = $DB->get_record("course", ["id" => $courseid], "*");
            if (!$course) {
                $coursebase["error"] = "Course not found";
                $result[] = $coursebase;
                continue;
            }

            $coursebase["course_fullname"] = $course->fullname;
            $coursebase["course_shortname"] = $course->shortname;
            $coursebase["course_idnumber"] = $course->idnumber;
            $coursebase["course_visible"] = (int)$course->visible;
            $coursebase["course_startdate"] = (int)$course->startdate;

            // 2) Groups in this course ----------------------------------------------
            $groups = $DB->get_records("groups", ["courseid" => $courseid], "name ASC",
                "id, name, description, idnumber");
            foreach ($groups as $g) {
                $coursebase["groups"][] = [
                    "groupid" => (int)$g->id,
                    "name" => $g->name,
                    "description" => format_text($g->description ?? "", FORMAT_PLAIN),
                    "idnumber" => $g->idnumber,
                ];
            }

            // 3) Enrolled students with role + enrolment + lastaccess --------------
            list($roleinsql, $roleparams) = $DB->get_in_or_equal($studentroleids, SQL_PARAMS_NAMED, "role");
            $sql = "
                SELECT
                    u.id AS userid,
                    u.username,
                    u.firstname,
                    u.lastname,
                    u.email,
                    u.timecreated AS user_timecreated,
                    ra.roleid,
                    r.shortname AS rolename,
                    ue.status AS enrol_status,
                    ue.timestart AS enrol_timestart,
                    ue.timeend AS enrol_timeend,
                    ue.timecreated AS enrol_timecreated,
                    e.enrol AS enrol_method,
                    ula.timeaccess AS lastaccess
                FROM {user} u
                INNER JOIN {user_enrolments} ue ON ue.userid = u.id
                INNER JOIN {enrol} e ON e.id = ue.enrolid AND e.courseid = :courseid
                INNER JOIN {context} ctx ON ctx.instanceid = e.courseid AND ctx.contextlevel = 50
                INNER JOIN {role_assignments} ra ON ra.userid = u.id AND ra.contextid = ctx.id
                INNER JOIN {role} r ON r.id = ra.roleid
                LEFT JOIN {user_lastaccess} ula ON ula.userid = u.id AND ula.courseid = e.courseid
                WHERE u.deleted = 0
                  AND ra.roleid $roleinsql
                ORDER BY u.lastname ASC, u.firstname ASC
            ";
            $sqlparams = array_merge(["courseid" => $courseid], $roleparams);
            $users = $DB->get_records_sql($sql, $sqlparams);

            // Deduplicate by userid (a student can have multiple enrolments) keeping latest.
            $usersbyid = [];
            foreach ($users as $u) {
                $uid = (int)$u->userid;
                if (!isset($usersbyid[$uid]) ||
                    (int)$u->enrol_timecreated > (int)$usersbyid[$uid]->enrol_timecreated) {
                    $usersbyid[$uid] = $u;
                }
            }

            if (empty($usersbyid)) {
                $result[] = $coursebase;
                continue;
            }

            // 4) Custom profile fields for these users (one query) -----------------
            $customfieldsbyuser = [];
            if (!empty($customfieldidtoshortname)) {
                list($useridsql, $useridparams) = $DB->get_in_or_equal(
                    array_keys($usersbyid), SQL_PARAMS_NAMED, "uid");
                list($fieldidsql, $fieldidparams) = $DB->get_in_or_equal(
                    array_keys($customfieldidtoshortname), SQL_PARAMS_NAMED, "fid");
                $cfsql = "SELECT id, userid, fieldid, data
                          FROM {user_info_data}
                          WHERE userid $useridsql AND fieldid $fieldidsql";
                $cfparams = array_merge($useridparams, $fieldidparams);
                $cfrecords = $DB->get_records_sql($cfsql, $cfparams);
                foreach ($cfrecords as $cfr) {
                    $shortname = $customfieldidtoshortname[(int)$cfr->fieldid] ?? null;
                    if ($shortname !== null) {
                        $customfieldsbyuser[(int)$cfr->userid][$shortname] = $cfr->data;
                    }
                }
            }

            // 5) Completion data per user (reuse pattern from get_course_completion_percentage)
            $completioninfo = null;
            try {
                $completioninfo = new completion_info($course);
            } catch (Exception $e) {
                $completioninfo = null;
            }

            foreach ($usersbyid as $uid => $u) {
                $percentage = 0;
                $completedactivities = 0;
                $totalactivities = 0;
                $overallstatus = "Unknown";
                $completionerror = "";
                $completiontimemodified = 0;

                try {
                    if ($completioninfo && $completioninfo->is_enabled()) {
                        $iscomplete = $completioninfo->is_course_complete($uid);
                        $overallstatus = $iscomplete ? "Complete" : "Incomplete";
                        $modinfo = get_fast_modinfo($course, $uid);
                        foreach ($modinfo->get_cms() as $cm) {
                            if ($cm->completion != COMPLETION_TRACKING_NONE) {
                                $totalactivities++;
                                $completiondata = $completioninfo->get_data($cm, false, $uid);
                                if ($completiondata->completionstate == COMPLETION_COMPLETE ||
                                    $completiondata->completionstate == COMPLETION_COMPLETE_PASS) {
                                    $completedactivities++;
                                }
                                if (!empty($completiondata->timemodified) &&
                                    $completiondata->timemodified > $completiontimemodified) {
                                    $completiontimemodified = (int)$completiondata->timemodified;
                                }
                            }
                        }
                        if ($totalactivities > 0) {
                            $percentage = round(($completedactivities / $totalactivities) * 100, 2);
                        }
                    } else {
                        $completionerror = "Completion tracking not enabled";
                    }
                } catch (Exception $e) {
                    $completionerror = "Exception: " . $e->getMessage();
                }

                // Build the custom_fields object with all requested shortnames (null if missing).
                $userfields = [];
                foreach ($customfieldshortnames as $sn) {
                    $userfields[$sn] = $customfieldsbyuser[$uid][$sn] ?? null;
                }

                $coursebase["users"][] = [
                    "userid" => $uid,
                    "username" => $u->username,
                    "firstname" => $u->firstname,
                    "lastname" => $u->lastname,
                    "email" => $u->email,
                    "timecreated" => (int)$u->user_timecreated,
                    "enrolment" => [
                        "roleid" => (int)$u->roleid,
                        "rolename" => $u->rolename,
                        "status" => (int)$u->enrol_status,
                        "timestart" => (int)$u->enrol_timestart,
                        "timeend" => (int)$u->enrol_timeend,
                        "timecreated" => (int)$u->enrol_timecreated,
                        "enrolmethod" => $u->enrol_method,
                    ],
                    "completion" => [
                        "percentage" => $percentage,
                        "completed_activities" => $completedactivities,
                        "total_activities" => $totalactivities,
                        "overall_status" => $overallstatus,
                        "timemodified" => $completiontimemodified,
                        "error" => $completionerror,
                    ],
                    "lastaccess" => (int)($u->lastaccess ?? 0),
                    "custom_fields" => $userfields,
                ];
            }

            $result[] = $coursebase;
        }

        return $result;
    }

    /**
     * Returns description of method result value.
     * @return external_description.
     */
    public static function get_courses_with_users_progress_returns() {
        return new external_multiple_structure(
            new external_single_structure(
                [
                    "courseid" => new external_value(PARAM_INT, "Moodle course ID"),
                    "course_fullname" => new external_value(PARAM_TEXT, "Course full name", VALUE_OPTIONAL, null, NULL_ALLOWED),
                    "course_shortname" => new external_value(PARAM_TEXT, "Course short name", VALUE_OPTIONAL, null, NULL_ALLOWED),
                    "course_idnumber" => new external_value(PARAM_TEXT, "Course external ID", VALUE_OPTIONAL, null, NULL_ALLOWED),
                    "course_visible" => new external_value(PARAM_INT, "1 if visible, 0 otherwise"),
                    "course_startdate" => new external_value(PARAM_INT, "Course start date timestamp"),
                    "groups" => new external_multiple_structure(
                        new external_single_structure([
                            "groupid" => new external_value(PARAM_INT, "Group ID"),
                            "name" => new external_value(PARAM_TEXT, "Group name"),
                            "description" => new external_value(PARAM_RAW, "Group description"),
                            "idnumber" => new external_value(PARAM_TEXT, "Group external ID"),
                        ])
                    ),
                    "users" => new external_multiple_structure(
                        new external_single_structure([
                            "userid" => new external_value(PARAM_INT, "Moodle user ID"),
                            "username" => new external_value(PARAM_TEXT, "Username"),
                            "firstname" => new external_value(PARAM_TEXT, "First name"),
                            "lastname" => new external_value(PARAM_TEXT, "Last name"),
                            "email" => new external_value(PARAM_TEXT, "Email"),
                            "timecreated" => new external_value(PARAM_INT, "User creation timestamp"),
                            "enrolment" => new external_single_structure([
                                "roleid" => new external_value(PARAM_INT, "Role ID"),
                                "rolename" => new external_value(PARAM_TEXT, "Role short name"),
                                "status" => new external_value(PARAM_INT, "0 active, 1 suspended"),
                                "timestart" => new external_value(PARAM_INT, "Enrolment start timestamp"),
                                "timeend" => new external_value(PARAM_INT, "Enrolment end timestamp (0 = none)"),
                                "timecreated" => new external_value(PARAM_INT, "Enrolment created timestamp"),
                                "enrolmethod" => new external_value(PARAM_TEXT, "manual, self, cohort, etc"),
                            ]),
                            "completion" => new external_single_structure([
                                "percentage" => new external_value(PARAM_FLOAT, "0-100"),
                                "completed_activities" => new external_value(PARAM_INT, "Number of completed activities"),
                                "total_activities" => new external_value(PARAM_INT, "Number of activities tracked"),
                                "overall_status" => new external_value(PARAM_TEXT, "Complete | Incomplete | Unknown"),
                                "timemodified" => new external_value(PARAM_INT, "Latest activity completion timestamp"),
                                "error" => new external_value(PARAM_TEXT, "Error message if completion calc failed"),
                            ]),
                            "lastaccess" => new external_value(PARAM_INT, "Last access to this course timestamp (0 if never)"),
                            "custom_fields" => new external_single_structure([
                                "residencia" => new external_value(PARAM_RAW, "User residencia profile field", VALUE_OPTIONAL, null, NULL_ALLOWED),
                                "genero" => new external_value(PARAM_RAW, "User genero profile field", VALUE_OPTIONAL, null, NULL_ALLOWED),
                                "nacimiento" => new external_value(PARAM_RAW, "User nacimiento profile field", VALUE_OPTIONAL, null, NULL_ALLOWED),
                            ]),
                        ])
                    ),
                    "error" => new external_value(PARAM_TEXT, "Error message if course not found or other issue"),
                ]
            )
        );
    }

    // =========================================================================
    // Method: get_roc_group_enrolments
    //
    // Returns one FLAT row per (userid, courseid) for users that entered a group
    // flagged with a country custom field = 1 (arg / roc / mex / ury / col / per),
    // since :time_modified, via self-enrolment only, on users that are active
    // (not deleted, not suspended).
    //
    // The country to filter by is passed as :group_country_filter (required).
    // This mirrors the pattern of get_course_completion_percentage_by_country
    // but applied to the GROUP custom field (component='core_group'), not the
    // user profile field.
    //
    // Response shape: flat (every field at top level) so Myddleware's field
    // mapping UI can map each column 1:1 to the target SF custom object.
    //
    // Date reference field for Myddleware: "timemodified" (without underscore),
    // to match the convention of other JAA methods (get_*_by_date and
    // get_course_completion_percentage_by_country).
    //
    // Dedup for SF upsert: field "external_id" = "<userid>_<courseid>".
    //
    // Added by JAA 2026-04-20.
    // =========================================================================

    /**
     * Strip Moodle multi-language tags keeping ONLY Spanish content.
     *
     * - If the text has no {mlang} tags → returns as-is.
     * - If it has {mlang es}...{mlang} (including es_AR, es_MX, etc.) → returns
     *   the Spanish content.
     * - If it has other mlang tags but no Spanish block → returns empty string
     *   (máxima rigurosidad: we ship rigorously in Spanish or nothing).
     *
     * @param string|null $text raw text possibly containing mlang tags.
     * @return string Spanish content (trimmed), empty string if rigorously unavailable.
     */
    private static function strip_mlang_to_spanish($text) {
        if ($text === null || $text === "") {
            return "";
        }
        // Cast in case the DB returned int/float.
        $text = (string)$text;
        if (strpos($text, "{mlang") === false) {
            return trim($text);
        }
        // Match {mlang es} or {mlang es_XX}...{mlang}. Closing tag is literal "{mlang}".
        if (preg_match_all('/\{mlang\s+es(?:[_-][a-zA-Z]+)?\s*\}(.*?)\{mlang\s*\}/is', $text, $matches)) {
            // Concat all Spanish blocks (there can be multiple in rich content).
            return trim(implode(" ", $matches[1]));
        }
        // Tagged but no Spanish block → rigorous: empty.
        return "";
    }

    /**
     * Returns description of method parameters.
     * @return external_function_parameters.
     */
    public static function get_roc_group_enrolments_parameters() {
        return new external_function_parameters(
            [
                "time_modified" => new external_value(
                    PARAM_INT,
                    "Unix timestamp. Returns enrolments whose group_members.timeadded >= this value.",
                    VALUE_DEFAULT,
                    0
                ),
                "group_country_filter" => new external_value(
                    PARAM_TEXT,
                    "Group custom field shortname to filter on (arg, roc, mex, ury, col, per). Only groups where this boolean custom field = 1 are returned.",
                    VALUE_REQUIRED
                ),
                "ws_limit" => new external_value(
                    PARAM_INT,
                    "Max rows to return (0 = no limit). Paged backfill draining.",
                    VALUE_DEFAULT,
                    0
                ),
                "skip_completion" => new external_value(
                    PARAM_INT,
                    "Skip per-user completion calc (0 = compute, 1 = skip and return 0). Speeds up historical backfill.",
                    VALUE_DEFAULT,
                    0
                ),
            ]
        );
    }

    /**
     * Returns one flat row per (user, course) for users who were added to a
     * group whose custom field :group_country_filter equals 1, since
     * :time_modified, and whose enrolment in that course is of method 'self'.
     *
     * Only active, non-deleted, non-suspended users are returned.
     *
     * Response shape is FLAT (no nested objects) so Myddleware's field mapping
     * UI can map each column 1:1 to the target SF custom object.
     *
     * @param int    $time_modified         Lower bound on group_members.timeadded (>=).
     * @param string $group_country_filter  Group custom field shortname (arg/roc/mex/ury/col/per).
     * @return array
     */
    public static function get_roc_group_enrolments($time_modified, $group_country_filter, $ws_limit = 0, $skip_completion = 0) {
        global $DB, $CFG;
        require_once($CFG->libdir . "/completionlib.php");

        $params = self::validate_parameters(
            self::get_roc_group_enrolments_parameters(),
            [
                "time_modified"        => $time_modified,
                "group_country_filter" => $group_country_filter,
                "ws_limit"             => $ws_limit,
                "skip_completion"      => $skip_completion,
            ]
        );

        $context = context_system::instance();
        self::validate_context($context);
        require_capability("moodle/user:viewdetails", $context);

        // The user custom profile field shortnames that JAA exposes as
        // dedicated columns (user_cf_<shortname>). Matches the rows in
        // mdl_user_info_field as of 2026-09-23.
        $usercfshortnames = [
            "nacimiento",
            "arg",
            "genero",
            "roc",
            "residencia",
            "mex",
            "ury",
            "col",
            "per",
            "sf_contact_id",
            "telefono",
        ];

        $sql = "
            SELECT
                gm.id AS id,
                gm.timeadded AS timemodified,
                gm.userid AS gm_userid,
                g.courseid AS gm_courseid,

                u.id AS user_id,
                u.username AS user_username,
                u.idnumber AS user_idnumber,
                u.firstname AS user_firstname,
                u.lastname AS user_lastname,
                u.email AS user_email,
                u.phone1 AS user_phone1,
                u.phone2 AS user_phone2,
                u.address AS user_address,
                u.city AS user_city,
                u.country AS user_country,
                u.timezone AS user_timezone,
                u.lang AS user_lang,
                u.institution AS user_institution,
                u.department AS user_department,
                u.description AS user_description,
                u.firstaccess AS user_firstaccess,
                u.lastaccess AS user_lastaccess,
                u.timecreated AS user_timecreated,
                u.auth AS user_auth,
                u.confirmed AS user_confirmed,

                c.id AS course_id,
                c.fullname AS course_fullname,
                c.shortname AS course_shortname,
                c.idnumber AS course_idnumber,
                c.startdate AS course_startdate,
                c.visible AS course_visible,

                g.id AS group_id,
                g.name AS group_name,
                g.idnumber AS group_idnumber,
                g.description AS group_description,
                gm.timeadded AS group_joined_at,

                e.enrol AS enrol_method,
                ue.timecreated AS enrol_timecreated,
                ue.timestart AS enrol_timestart,
                ue.timeend AS enrol_timeend,

                ra.roleid AS role_id,
                rl.shortname AS role_shortname

            FROM {groups_members} gm
            INNER JOIN {groups} g ON g.id = gm.groupid
            INNER JOIN {course} c ON c.id = g.courseid
            INNER JOIN {user} u ON u.id = gm.userid
            INNER JOIN {user_enrolments} ue ON ue.userid = u.id
            INNER JOIN {enrol} e ON e.id = ue.enrolid
                                AND e.courseid = g.courseid
            LEFT JOIN {context} ctx ON ctx.instanceid = c.id
                                   AND ctx.contextlevel = 50
            LEFT JOIN {role_assignments} ra ON ra.userid = u.id
                                           AND ra.contextid = ctx.id
            LEFT JOIN {role} rl ON rl.id = ra.roleid
            INNER JOIN {customfield_data} cfd ON cfd.instanceid = g.id
            INNER JOIN {customfield_field} cff ON cff.id = cfd.fieldid
                                              AND cff.shortname = :groupcountryfilter
            INNER JOIN {customfield_category} cfc ON cfc.id = cff.categoryid
                                                  AND cfc.component = :cffcomponent
            WHERE gm.timeadded >= :timemodified
              AND cfd.intvalue = 1
              AND ue.status = 0
              AND u.deleted = 0
              AND u.suspended = 0
              AND NOT EXISTS (
                  SELECT 1
                  FROM {user_info_data} mido
                  INNER JOIN {user_info_field} midf ON midf.id = mido.fieldid
                  WHERE mido.userid = u.id
                    AND midf.shortname = 'myddleware_origin'
                    AND mido.data = :markerfilter
              )
            ORDER BY gm.timeadded ASC, gm.id ASC
        ";

        // Anti-loop is per-country: exclude only users created by THIS
        // country's own Myddleware circuit (marker value = country code).
        // Users created by another country's circuit DO qualify, enabling
        // cross-org feeds (e.g. ROC ingesting members of ARG-implemented
        // groups flagged roc=1). Moodle DB API forbids reusing a named
        // param, hence the duplicated value.
        $sqlparams = [
            "timemodified"       => (int)$params["time_modified"],
            "groupcountryfilter" => $params["group_country_filter"],
            "markerfilter"       => $params["group_country_filter"],
            "cffcomponent"       => "core_group",
        ];

        $rows = $DB->get_records_sql($sql, $sqlparams, 0, (int)$params["ws_limit"]);

        if (empty($rows)) {
            return [];
        }

        // Dedupe (user, course) keeping the earliest group_joined_at. Per
        // business rule a user should not be in more than one ROC group of the
        // same course, but we guard against it defensively.
        $byuc = [];
        foreach ($rows as $r) {
            $key = $r->user_id . "_" . $r->course_id;
            if (!isset($byuc[$key]) ||
                (int)$r->group_joined_at < (int)$byuc[$key]->group_joined_at) {
                $byuc[$key] = $r;
            }
        }

        // Batch-fetch the 10 known custom profile fields for all users in the
        // result in a single query.
        $userids = [];
        foreach ($byuc as $r) {
            $userids[(int)$r->user_id] = true;
        }
        $userids = array_keys($userids);

        $customfieldsbyuser = [];
        if (!empty($userids)) {
            list($useridsql, $useridparams) = $DB->get_in_or_equal(
                $userids, SQL_PARAMS_NAMED, "u");
            list($fieldidsql, $fieldidparams) = $DB->get_in_or_equal(
                $usercfshortnames, SQL_PARAMS_NAMED, "sn");
            $cfsql = "
                SELECT uid.id, uid.userid, uif.shortname, uid.data
                FROM {user_info_data} uid
                INNER JOIN {user_info_field} uif ON uif.id = uid.fieldid
                WHERE uid.userid $useridsql
                  AND uif.shortname $fieldidsql
            ";
            $cfparams = array_merge($useridparams, $fieldidparams);
            $cfrecords = $DB->get_records_sql($cfsql, $cfparams);
            foreach ($cfrecords as $cfr) {
                $uid = (int)$cfr->userid;
                $sn = $cfr->shortname;
                $customfieldsbyuser[$uid][$sn] = $cfr->data;
            }
        }

        // Batch-fetch campaign attribution (UTMs) written by the course landing
        // plugin. One row per landing entry, so a user may have several over
        // time; rows without any UTM value are ignored and the EARLIEST
        // remaining row wins, matching the first-touch model (the Salesforce
        // record is created once, when the member joins the group, and is not
        // updated afterwards). Keyed by userid_courseid_groupid.
        $utmbykey = [];
        if (!empty($userids)) {
            list($utmuseridsql, $utmuseridparams) = $DB->get_in_or_equal(
                $userids, SQL_PARAMS_NAMED, "lu");
            $utmsql = "
                SELECT la.id, la.userid, la.courseid, la.groupid,
                       la.utm_source, la.utm_medium, la.utm_campaign
                FROM {local_course_landing_attr} la
                WHERE la.userid $utmuseridsql
                  AND (la.utm_source <> '' OR la.utm_medium <> '' OR la.utm_campaign <> '')
                ORDER BY la.timecreated ASC, la.id ASC
            ";
            try {
                $utmrecords = $DB->get_records_sql($utmsql, $utmuseridparams);
                foreach ($utmrecords as $ur) {
                    $utmkey = (int)$ur->userid . "_" . (int)$ur->courseid . "_" . (int)$ur->groupid;
                    if (!isset($utmbykey[$utmkey])) {
                        $utmbykey[$utmkey] = $ur;
                    }
                }
            } catch (Exception $e) {
                // The landing plugin may be absent: campaign attribution is optional.
                $utmbykey = [];
            }
        }

        // Completion per (user, course) — counts ONLY activities required for
        // course completion (criteria type 4), same policy as
        // get_groups_with_users_progress. Cheap here because the by-date SQL
        // already narrowed the result to newly added members only.
        $courserecords = [];
        $completioninfobycourse = [];
        $requiredcmidsbycourse = [];
        $completionbyuc = [];
        // JAA: skip the per-user completion calc during fast historical backfill
        // (skip_completion=1). The response builder defaults completion to 0; a
        // separate ROC completion rule syncs the real progress afterwards.
        if (empty($params["skip_completion"])) {
        foreach ($byuc as $key => $r) {
            $cid = (int)$r->course_id;
            $uid = (int)$r->user_id;

            if (!isset($courserecords[$cid])) {
                $courserecords[$cid] = $DB->get_record("course", ["id" => $cid]);
                try {
                    $completioninfobycourse[$cid] = $courserecords[$cid]
                        ? new completion_info($courserecords[$cid])
                        : null;
                } catch (Exception $e) {
                    $completioninfobycourse[$cid] = null;
                }
                $requiredcmids = $DB->get_fieldset_select(
                    "course_completion_criteria",
                    "moduleinstance",
                    "course = :courseid AND criteriatype = 4",
                    ["courseid" => $cid]
                );
                $requiredcmidsbycourse[$cid] = empty($requiredcmids) ? [] : array_flip($requiredcmids);
            }

            $percentage = 0;
            $completed = 0;
            $total = 0;
            try {
                $completioninfo = $completioninfobycourse[$cid];
                $requiredcmidsmap = $requiredcmidsbycourse[$cid];
                if ($completioninfo && $completioninfo->is_enabled() && !empty($requiredcmidsmap)) {
                    $modinfo = get_fast_modinfo($courserecords[$cid], $uid);
                    foreach ($modinfo->get_cms() as $cm) {
                        if (!isset($requiredcmidsmap[$cm->id])) {
                            continue;
                        }
                        if ($cm->completion == COMPLETION_TRACKING_NONE) {
                            continue;
                        }
                        $total++;
                        $completiondata = $completioninfo->get_data($cm, false, $uid);
                        if ($completiondata->completionstate == COMPLETION_COMPLETE ||
                            $completiondata->completionstate == COMPLETION_COMPLETE_PASS) {
                            $completed++;
                        }
                    }
                    if ($total > 0) {
                        $percentage = round(($completed / $total) * 100, 2);
                    }
                }
            } catch (Exception $e) {
                // Leave zeros — completion is informational for the staging row.
                $percentage = 0;
            }
            $completionbyuc[$key] = [
                "percentage" => $percentage,
                "completed"  => $completed,
                "total"      => $total,
            ];
        }
        } // JAA: end if (!skip_completion)

        // Build the flat response.
        $result = [];
        foreach ($byuc as $key => $r) {
            $uid = (int)$r->user_id;
            $cid = (int)$r->course_id;

            $cfvalues = $customfieldsbyuser[$uid] ?? [];
            $completion = $completionbyuc[$key] ?? ["percentage" => 0, "completed" => 0, "total" => 0];
            $utm = $utmbykey[$uid . "_" . $cid . "_" . (int)$r->group_id] ?? null;

            $row = [
                "id"                 => (int)$r->id,
                "external_id"        => $uid . "_" . $cid,
                "timemodified"       => (int)$r->timemodified,

                "user_id"            => $uid,
                "user_username"      => (string)$r->user_username,
                "user_idnumber"      => (string)($r->user_idnumber ?? ""),
                "user_firstname"     => (string)$r->user_firstname,
                "user_lastname"      => (string)$r->user_lastname,
                "user_email"         => (string)$r->user_email,
                "user_phone1"        => (string)($r->user_phone1 ?? ""),
                "user_phone2"        => (string)($r->user_phone2 ?? ""),
                "user_address"       => (string)($r->user_address ?? ""),
                "user_city"          => (string)($r->user_city ?? ""),
                "user_country"       => (string)($r->user_country ?? ""),
                "user_timezone"      => (string)($r->user_timezone ?? ""),
                "user_lang"          => (string)($r->user_lang ?? ""),
                "user_institution"   => (string)($r->user_institution ?? ""),
                "user_department"    => (string)($r->user_department ?? ""),
                "user_description"   => self::strip_mlang_to_spanish($r->user_description ?? ""),
                "user_firstaccess"   => (int)$r->user_firstaccess,
                "user_lastaccess"    => (int)$r->user_lastaccess,
                "user_timecreated"   => (int)$r->user_timecreated,
                "user_auth"          => (string)$r->user_auth,
                "user_confirmed"     => (int)$r->user_confirmed,

                "course_id"          => $cid,
                "course_fullname"    => self::strip_mlang_to_spanish($r->course_fullname),
                "course_shortname"   => (string)$r->course_shortname,
                "course_idnumber"    => (string)($r->course_idnumber ?? ""),
                "course_startdate"   => (int)$r->course_startdate,
                "course_visible"     => (int)$r->course_visible,

                "group_id"           => (int)$r->group_id,
                "group_name"         => self::strip_mlang_to_spanish($r->group_name),
                "group_idnumber"     => (string)($r->group_idnumber ?? ""),
                "group_description"  => self::strip_mlang_to_spanish($r->group_description ?? ""),
                "group_joined_at"    => (int)$r->group_joined_at,

                "enrol_method"       => (string)$r->enrol_method,
                "enrol_timecreated"  => (int)$r->enrol_timecreated,
                "enrol_timestart"    => (int)$r->enrol_timestart,
                "enrol_timeend"      => (int)$r->enrol_timeend,

                "role_id"            => (int)($r->role_id ?? 0),
                "role_shortname"     => (string)($r->role_shortname ?? ""),

                "completion_percentage" => $completion["percentage"],
                "completion_completed"  => (int)$completion["completed"],
                "completion_total"      => (int)$completion["total"],

                // 10 user custom profile fields, stripped to Spanish.
                // Any missing field defaults to empty string (never null).
                "user_cf_nacimiento"    => self::strip_mlang_to_spanish($cfvalues["nacimiento"]    ?? ""),
                "user_cf_arg"           => self::strip_mlang_to_spanish($cfvalues["arg"]           ?? ""),
                "user_cf_genero"        => self::strip_mlang_to_spanish($cfvalues["genero"]        ?? ""),
                "user_cf_roc"           => self::strip_mlang_to_spanish($cfvalues["roc"]           ?? ""),
                "user_cf_residencia"    => self::strip_mlang_to_spanish($cfvalues["residencia"]    ?? ""),
                "user_cf_mex"           => self::strip_mlang_to_spanish($cfvalues["mex"]           ?? ""),
                "user_cf_ury"           => self::strip_mlang_to_spanish($cfvalues["ury"]           ?? ""),
                "user_cf_col"           => self::strip_mlang_to_spanish($cfvalues["col"]           ?? ""),
                "user_cf_per"           => self::strip_mlang_to_spanish($cfvalues["per"]           ?? ""),
                "user_cf_sf_contact_id" => self::strip_mlang_to_spanish($cfvalues["sf_contact_id"] ?? ""),
                "user_cf_telefono"      => self::strip_mlang_to_spanish($cfvalues["telefono"]      ?? ""),

                // Campaign attribution; empty when the member did not arrive
                // through a course landing page.
                "utm_source"            => (string)($utm->utm_source   ?? ""),
                "utm_medium"            => (string)($utm->utm_medium   ?? ""),
                "utm_campaign"          => (string)($utm->utm_campaign ?? ""),
            ];

            $result[] = $row;
        }

        return $result;
    }

    /**
     * Returns description of method result value.
     * @return external_description.
     */
    public static function get_roc_group_enrolments_returns() {
        return new external_multiple_structure(
            new external_single_structure([
                // Row identity + Myddleware metadata
                "id"                 => new external_value(PARAM_INT,  "groups_members.id — Moodle internal PK (Myddleware row identity)"),
                "external_id"        => new external_value(PARAM_TEXT, "Composite key '<userid>_<courseid>' — configure as duplicate_check in the Myddleware rule"),
                "timemodified"       => new external_value(PARAM_INT,  "groups_members.timeadded — used by Myddleware as datereference"),

                // User
                "user_id"            => new external_value(PARAM_INT,  "Moodle user ID"),
                "user_username"      => new external_value(PARAM_TEXT, "Username"),
                "user_idnumber"      => new external_value(PARAM_TEXT, "User external ID (often DNI)", VALUE_OPTIONAL, ""),
                "user_firstname"    => new external_value(PARAM_TEXT, "First name"),
                "user_lastname"      => new external_value(PARAM_TEXT, "Last name"),
                "user_email"         => new external_value(PARAM_TEXT, "Email"),
                "user_phone1"        => new external_value(PARAM_TEXT, "Primary phone",   VALUE_OPTIONAL, ""),
                "user_phone2"        => new external_value(PARAM_TEXT, "Secondary phone", VALUE_OPTIONAL, ""),
                "user_address"       => new external_value(PARAM_TEXT, "Address",         VALUE_OPTIONAL, ""),
                "user_city"          => new external_value(PARAM_TEXT, "City",            VALUE_OPTIONAL, ""),
                "user_country"       => new external_value(PARAM_TEXT, "Country code (ISO 3166-1 alpha-2)", VALUE_OPTIONAL, ""),
                "user_timezone"      => new external_value(PARAM_TEXT, "Timezone",        VALUE_OPTIONAL, ""),
                "user_lang"          => new external_value(PARAM_TEXT, "UI language",     VALUE_OPTIONAL, ""),
                "user_institution"   => new external_value(PARAM_TEXT, "Institution",     VALUE_OPTIONAL, ""),
                "user_department"    => new external_value(PARAM_TEXT, "Department",      VALUE_OPTIONAL, ""),
                "user_description"   => new external_value(PARAM_RAW,  "Profile bio (stripped to Spanish)", VALUE_OPTIONAL, ""),
                "user_firstaccess"   => new external_value(PARAM_INT,  "First access timestamp (0 if never)"),
                "user_lastaccess"    => new external_value(PARAM_INT,  "Last access timestamp (0 if never)"),
                "user_timecreated"   => new external_value(PARAM_INT,  "User creation timestamp"),
                "user_auth"          => new external_value(PARAM_TEXT, "Auth method (email=self-registered, manual=admin/api/bulk, oauth2/saml2=SSO)"),
                "user_confirmed"     => new external_value(PARAM_INT,  "1 confirmed, 0 not"),

                // Course (metadata only)
                "course_id"          => new external_value(PARAM_INT,  "Course ID"),
                "course_fullname"    => new external_value(PARAM_TEXT, "Course full name (stripped to Spanish)"),
                "course_shortname"   => new external_value(PARAM_TEXT, "Course short name"),
                "course_idnumber"    => new external_value(PARAM_TEXT, "Course external ID", VALUE_OPTIONAL, ""),
                "course_startdate"   => new external_value(PARAM_INT,  "Course start date timestamp"),
                "course_visible"     => new external_value(PARAM_INT,  "1 visible, 0 hidden"),

                // Group (metadata only)
                "group_id"           => new external_value(PARAM_INT,  "Group ID"),
                "group_name"         => new external_value(PARAM_TEXT, "Group name (stripped to Spanish)"),
                "group_idnumber"     => new external_value(PARAM_TEXT, "Group external ID (at JAA stores SF Group ID)", VALUE_OPTIONAL, ""),
                "group_description"  => new external_value(PARAM_RAW,  "Group description (stripped to Spanish)", VALUE_OPTIONAL, ""),
                "group_joined_at"    => new external_value(PARAM_INT,  "Timestamp when user was added to this group"),

                // Enrolment context (active enrolments only, kept for auditability)
                "enrol_method"       => new external_value(PARAM_TEXT, "Enrolment method (manual, self, cohort, etc.)"),
                "enrol_timecreated"  => new external_value(PARAM_INT,  "Enrolment record created timestamp"),
                "enrol_timestart"    => new external_value(PARAM_INT,  "Enrolment start (0 if no restriction)"),
                "enrol_timeend"      => new external_value(PARAM_INT,  "Enrolment end (0 if no restriction)"),

                // Role on the course (0/empty when no role assignment found)
                "role_id"            => new external_value(PARAM_INT,  "Role ID on the course (0 if none)", VALUE_OPTIONAL, 0),
                "role_shortname"     => new external_value(PARAM_TEXT, "Role shortname (student, teacher, ...)", VALUE_OPTIONAL, ""),

                // Completion snapshot at enrolment detection (required activities only, criteria type 4)
                "completion_percentage" => new external_value(PARAM_FLOAT, "Completion percentage 0-100 (required activities only)", VALUE_OPTIONAL, 0),
                "completion_completed"  => new external_value(PARAM_INT,   "Completed required activities count", VALUE_OPTIONAL, 0),
                "completion_total"      => new external_value(PARAM_INT,   "Total required activities count", VALUE_OPTIONAL, 0),

                // User custom profile fields (hardcoded list of JAA shortnames)
                "user_cf_nacimiento"    => new external_value(PARAM_RAW,  "Date of birth (Unix timestamp string, or empty)",  VALUE_OPTIONAL, ""),
                "user_cf_arg"           => new external_value(PARAM_RAW,  "Flag ARG (checkbox: '1' or '0' or '')",            VALUE_OPTIONAL, ""),
                "user_cf_genero"        => new external_value(PARAM_RAW,  "Gender (menu value, stripped to Spanish)",         VALUE_OPTIONAL, ""),
                "user_cf_roc"           => new external_value(PARAM_RAW,  "Flag ROC (checkbox)",                              VALUE_OPTIONAL, ""),
                "user_cf_residencia"    => new external_value(PARAM_RAW,  "Country of residence (menu, stripped to Spanish)", VALUE_OPTIONAL, ""),
                "user_cf_mex"           => new external_value(PARAM_RAW,  "Flag MEX",                                         VALUE_OPTIONAL, ""),
                "user_cf_ury"           => new external_value(PARAM_RAW,  "Flag URY",                                         VALUE_OPTIONAL, ""),
                "user_cf_col"           => new external_value(PARAM_RAW,  "Flag COL",                                         VALUE_OPTIONAL, ""),
                "user_cf_per"           => new external_value(PARAM_RAW,  "Flag PER",                                         VALUE_OPTIONAL, ""),
                "user_cf_sf_contact_id" => new external_value(PARAM_RAW,  "Salesforce Contact ID (text)",                     VALUE_OPTIONAL, ""),
                "user_cf_telefono"      => new external_value(PARAM_RAW,  "Mobile phone (text)",                              VALUE_OPTIONAL, ""),

                // Campaign attribution from the course landing plugin (empty when absent)
                "utm_source"            => new external_value(PARAM_RAW,  "Campaign source (utm_source)",     VALUE_OPTIONAL, ""),
                "utm_medium"            => new external_value(PARAM_RAW,  "Campaign medium (utm_medium)",     VALUE_OPTIONAL, ""),
                "utm_campaign"          => new external_value(PARAM_RAW,  "Campaign name (utm_campaign)",     VALUE_OPTIONAL, ""),
            ])
        );
    }

    // =========================================================================
    // Method: get_groups_with_users_progress
    //
    // Group-centric counterpart of get_courses_with_users_progress.
    // Returns members (only users with the student archetype role on the
    // group's course) for each requested group, with enrolment, completion,
    // last access to the course, and selected custom profile fields.
    //
    // Designed to be called from a Salesforce button on a GROUP record.
    // Per-group error model: a missing groupid returns members=[] + course=null
    // + error="Group not found" for that group, without failing the rest.
    //
    // Kept deliberately separate from get_courses_with_users_progress so that
    // existing integrations (button on Course record) keep working unchanged.
    // Added by JAA 2026-04-24.
    // =========================================================================

    /**
     * Returns description of method parameters.
     * @return external_function_parameters.
     */
    public static function get_groups_with_users_progress_parameters() {
        return new external_function_parameters(
            [
                "groupids" => new external_multiple_structure(
                    new external_value(PARAM_INT, "Moodle group ID"),
                    "List of group IDs to fetch",
                    VALUE_REQUIRED
                ),
                "exclude_myddleware_origin" => new external_value(
                    PARAM_BOOL,
                    "If true, exclude users whose myddleware_origin custom profile field is set to 'myddleware'",
                    VALUE_DEFAULT,
                    false
                ),
            ]
        );
    }

    /**
     * For each group ID provided, returns the group info, the course it belongs
     * to, and all members of the group that have the student role on that
     * course, with their completion data, last access and selected custom
     * profile fields.
     *
     * Only users with the "student" archetype role are included — same policy
     * as get_courses_with_users_progress. Teachers/managers are excluded.
     *
     * @param array $groupids Array of Moodle group IDs.
     * @return array
     */
    public static function get_groups_with_users_progress($groupids, $exclude_myddleware_origin = false) {
        global $DB, $CFG;
        require_once($CFG->libdir . "/completionlib.php");
        require_once($CFG->libdir . "/enrollib.php");

        $params = self::validate_parameters(
            self::get_groups_with_users_progress_parameters(),
            [
                "groupids" => $groupids,
                "exclude_myddleware_origin" => $exclude_myddleware_origin,
            ]
        );

        $context = context_system::instance();
        self::validate_context($context);
        require_capability("moodle/user:viewdetails", $context);

        // Custom profile fields exposed to the Salesforce Group-record button.
        // "telefono" was added for the Open Access campaign follow-up.
        $customfieldshortnames = ["residencia", "genero", "nacimiento", "telefono"];

        // Resolve the "student" archetype role IDs once.
        $studentroleids = [];
        $studentroles = $DB->get_records("role", ["archetype" => "student"], "", "id");
        foreach ($studentroles as $r) {
            $studentroleids[] = (int)$r->id;
        }
        if (empty($studentroleids)) {
            $studentroleids = [5];
        }

        // Pre-load the user_info_field IDs for the custom fields we care about.
        list($insql, $inparams) = $DB->get_in_or_equal($customfieldshortnames, SQL_PARAMS_NAMED, "cf");
        $customfields = $DB->get_records_select(
            "user_info_field",
            "shortname $insql",
            $inparams,
            "",
            "id, shortname"
        );
        $customfieldidtoshortname = [];
        foreach ($customfields as $cf) {
            $customfieldidtoshortname[(int)$cf->id] = $cf->shortname;
        }

        // Pre-fetch users with myddleware_origin marker if filter requested.
        // Single query — O(1) per group iteration instead of O(N).
        $excludedusers = [];
        if (!empty($params["exclude_myddleware_origin"])) {
            $exsql = "SELECT uid.userid
                      FROM {user_info_data} uid
                      JOIN {user_info_field} uif ON uif.id = uid.fieldid
                      WHERE uif.shortname = 'myddleware_origin'
                        AND uid.data = 'myddleware'";
            $exrecords = $DB->get_records_sql($exsql);
            foreach ($exrecords as $exr) {
                $excludedusers[(int)$exr->userid] = true;
            }
        }

        $result = [];

        foreach ($params["groupids"] as $groupid) {
            $groupbase = [
                "groupid" => (int)$groupid,
                "name" => null,
                "description" => null,
                "idnumber" => null,
                "course" => null,
                "members" => [],
                "error" => "",
            ];

            // 1) Group basic info + parent course -----------------------------
            $group = $DB->get_record("groups", ["id" => $groupid], "*");
            if (!$group) {
                $groupbase["error"] = "Group not found";
                $result[] = $groupbase;
                continue;
            }

            $groupbase["name"] = $group->name;
            $groupbase["description"] = format_text($group->description ?? "", FORMAT_PLAIN);
            $groupbase["idnumber"] = $group->idnumber;

            $course = $DB->get_record("course", ["id" => $group->courseid], "*");
            if (!$course) {
                // Group exists but its course does not (rare, defensive).
                $groupbase["error"] = "Course not found for this group";
                $result[] = $groupbase;
                continue;
            }

            $groupbase["course"] = [
                "courseid" => (int)$course->id,
                "course_fullname" => $course->fullname,
                "course_shortname" => $course->shortname,
                "course_idnumber" => $course->idnumber,
                "course_visible" => (int)$course->visible,
                "course_startdate" => (int)$course->startdate,
            ];

            // 2) Members of the group that are enrolled students in the course
            list($roleinsql, $roleparams) = $DB->get_in_or_equal($studentroleids, SQL_PARAMS_NAMED, "role");
            $sql = "
                SELECT
                    u.id AS userid,
                    u.username,
                    u.firstname,
                    u.lastname,
                    u.email,
                    u.timecreated AS user_timecreated,
                    ra.roleid,
                    r.shortname AS rolename,
                    ue.status AS enrol_status,
                    ue.timestart AS enrol_timestart,
                    ue.timeend AS enrol_timeend,
                    ue.timecreated AS enrol_timecreated,
                    e.enrol AS enrol_method,
                    ula.timeaccess AS lastaccess,
                    gm.timeadded AS group_joined_at
                FROM {groups_members} gm
                INNER JOIN {user} u ON u.id = gm.userid
                INNER JOIN {user_enrolments} ue ON ue.userid = u.id
                INNER JOIN {enrol} e ON e.id = ue.enrolid AND e.courseid = :courseid
                INNER JOIN {context} ctx ON ctx.instanceid = e.courseid AND ctx.contextlevel = 50
                INNER JOIN {role_assignments} ra ON ra.userid = u.id AND ra.contextid = ctx.id
                INNER JOIN {role} r ON r.id = ra.roleid
                LEFT JOIN {user_lastaccess} ula ON ula.userid = u.id AND ula.courseid = e.courseid
                WHERE gm.groupid = :groupid
                  AND u.deleted = 0
                  AND ra.roleid $roleinsql
                ORDER BY u.lastname ASC, u.firstname ASC
            ";
            $sqlparams = array_merge(
                ["groupid" => $groupid, "courseid" => $course->id],
                $roleparams
            );
            $users = $DB->get_records_sql($sql, $sqlparams);

            // Deduplicate by userid (a student can have multiple enrolments)
            // keeping latest enrolment timestamp. Mirrors the course-centric method.
            $usersbyid = [];
            foreach ($users as $u) {
                $uid = (int)$u->userid;
                if (!isset($usersbyid[$uid]) ||
                    (int)$u->enrol_timecreated > (int)$usersbyid[$uid]->enrol_timecreated) {
                    $usersbyid[$uid] = $u;
                }
            }

            // Filter out users with myddleware_origin marker if requested.
            // Only active when exclude_myddleware_origin param is true.
            if (!empty($params["exclude_myddleware_origin"]) && !empty($excludedusers)) {
                foreach (array_keys($usersbyid) as $uid) {
                    if (isset($excludedusers[$uid])) {
                        unset($usersbyid[$uid]);
                    }
                }
            }

            if (empty($usersbyid)) {
                $result[] = $groupbase;
                continue;
            }

            // 3) Custom profile fields for these users (one batch query) -----
            $customfieldsbyuser = [];
            if (!empty($customfieldidtoshortname)) {
                list($useridsql, $useridparams) = $DB->get_in_or_equal(
                    array_keys($usersbyid), SQL_PARAMS_NAMED, "uid");
                list($fieldidsql, $fieldidparams) = $DB->get_in_or_equal(
                    array_keys($customfieldidtoshortname), SQL_PARAMS_NAMED, "fid");
                $cfsql = "SELECT id, userid, fieldid, data
                          FROM {user_info_data}
                          WHERE userid $useridsql AND fieldid $fieldidsql";
                $cfparams = array_merge($useridparams, $fieldidparams);
                $cfrecords = $DB->get_records_sql($cfsql, $cfparams);
                foreach ($cfrecords as $cfr) {
                    $shortname = $customfieldidtoshortname[(int)$cfr->fieldid] ?? null;
                    if ($shortname !== null) {
                        $customfieldsbyuser[(int)$cfr->userid][$shortname] = $cfr->data;
                    }
                }
            }

            // 3b) Campaign attribution (UTMs) written by the course landing plugin.
            //     Same semantics as get_roc_group_enrolments so both services report
            //     identical values for the same member: rows without any UTM value are
            //     ignored, the EARLIEST remaining row wins (first-touch), and the lookup
            //     key is userid_courseid_groupid.
            $utmbykey = [];
            list($utmuseridsql, $utmuseridparams) = $DB->get_in_or_equal(
                array_keys($usersbyid), SQL_PARAMS_NAMED, "lu");
            $utmsql = "
                SELECT la.id, la.userid, la.courseid, la.groupid,
                       la.utm_source, la.utm_medium, la.utm_campaign
                FROM {local_course_landing_attr} la
                WHERE la.userid $utmuseridsql
                  AND (la.utm_source <> '' OR la.utm_medium <> '' OR la.utm_campaign <> '')
                ORDER BY la.timecreated ASC, la.id ASC
            ";
            try {
                $utmrecords = $DB->get_records_sql($utmsql, $utmuseridparams);
                foreach ($utmrecords as $ur) {
                    $utmkey = (int)$ur->userid . "_" . (int)$ur->courseid . "_" . (int)$ur->groupid;
                    if (!isset($utmbykey[$utmkey])) {
                        $utmbykey[$utmkey] = $ur;
                    }
                }
            } catch (Exception $e) {
                // The landing plugin may be absent: campaign attribution is optional.
                $utmbykey = [];
            }

            // 4) Completion per user — counts ONLY activities required for course completion
            //    (criteria type 4 = activity completion criterion). Activities outside the
            //    course_completion_criteria are ignored for the percentage. See API doc
            //    for the rationale.
            $completioninfo = null;
            try {
                $completioninfo = new completion_info($course);
            } catch (Exception $e) {
                $completioninfo = null;
            }

            // Pre-fetch required activities for this course (criteriatype=4). One query per course.
            $requiredcmidsmap = [];
            $requiredactivitieserror = "";
            try {
                $requiredcmids = $DB->get_fieldset_select(
                    "course_completion_criteria",
                    "moduleinstance",
                    "course = :courseid AND criteriatype = 4",
                    ["courseid" => $course->id]
                );
                if (empty($requiredcmids)) {
                    $requiredactivitieserror = "No required activities configured for this course";
                } else {
                    $requiredcmidsmap = array_flip($requiredcmids);
                }
            } catch (Exception $e) {
                $requiredactivitieserror = "Failed to load required activities: " . $e->getMessage();
            }

            // Everything below the per-member loop used to be recomputed for every
            // single member: get_fast_modinfo($course, $uid) rebuilt the whole course
            // structure once per person, and get_data() hit completion once per person
            // per activity. On a 2,984-member group that took 12m44s, past the 120s
            // Salesforce callout cap. The denominator does not depend on the user, and
            // the per-user state lives in two tables, so both are resolved here in
            // three queries total. Same policy, same numbers: compared against the
            // previous implementation over 5,848 members in 5 courses — including
            // courses with no required activities, COMPLETION_COMPLETE_FAIL rows and
            // teacher overrides — with zero differences, timemodified included.
            $countedcmids = [];
            if (!empty($requiredcmidsmap) && $completioninfo && $completioninfo->is_enabled()) {
                // No userid on purpose: the denominator is the set of required,
                // completion-tracked activities of the course, identical for everyone.
                $coursemodinfo = get_fast_modinfo($course);
                foreach ($coursemodinfo->get_cms() as $cm) {
                    if (!isset($requiredcmidsmap[$cm->id])) {
                        continue;
                    }
                    if ($cm->completion == COMPLETION_TRACKING_NONE) {
                        continue;
                    }
                    $countedcmids[] = (int)$cm->id;
                }
            }
            $totalactivitiescourse = count($countedcmids);

            // Per-member activity completion, one query for the whole group.
            $completedbyuser = [];
            $lastmodifiedbyuser = [];
            if ($totalactivitiescourse > 0) {
                list($ccmsql, $ccmparams) = $DB->get_in_or_equal(
                    $countedcmids, SQL_PARAMS_NAMED, "ccm");
                list($ccusql, $ccuparams) = $DB->get_in_or_equal(
                    array_keys($usersbyid), SQL_PARAMS_NAMED, "ccu");
                $ccrecords = $DB->get_records_sql(
                    "SELECT id, userid, coursemoduleid, completionstate, timemodified
                       FROM {course_modules_completion}
                      WHERE coursemoduleid $ccmsql AND userid $ccusql",
                    array_merge($ccmparams, $ccuparams)
                );
                foreach ($ccrecords as $ccr) {
                    $ccuid = (int)$ccr->userid;
                    $ccstate = (int)$ccr->completionstate;
                    // Unchanged policy: COMPLETE and COMPLETE_PASS count toward the
                    // numerator, COMPLETE_FAIL does not. Teacher overrides live in
                    // this same table, so they keep being honoured.
                    if ($ccstate === COMPLETION_COMPLETE || $ccstate === COMPLETION_COMPLETE_PASS) {
                        $completedbyuser[$ccuid] = ($completedbyuser[$ccuid] ?? 0) + 1;
                    }
                    if (!empty($ccr->timemodified)
                        && (int)$ccr->timemodified > ($lastmodifiedbyuser[$ccuid] ?? 0)) {
                        $lastmodifiedbyuser[$ccuid] = (int)$ccr->timemodified;
                    }
                }
            }

            // Course-level completion, one query. Reads the same row and applies the
            // same truth test as completion_info::is_course_complete().
            $coursecompletebyuser = [];
            if ($completioninfo && $completioninfo->is_enabled()) {
                list($cmpusql, $cmpuparams) = $DB->get_in_or_equal(
                    array_keys($usersbyid), SQL_PARAMS_NAMED, "cmpu");
                $cmprecords = $DB->get_records_sql(
                    "SELECT id, userid FROM {course_completions}
                      WHERE course = :cmpcourseid AND userid $cmpusql
                        AND timecompleted IS NOT NULL AND timecompleted > 0",
                    array_merge(["cmpcourseid" => (int)$course->id], $cmpuparams)
                );
                foreach ($cmprecords as $cmpr) {
                    $coursecompletebyuser[(int)$cmpr->userid] = true;
                }
            }

            foreach ($usersbyid as $uid => $u) {
                $percentage = 0;
                $completedactivities = 0;
                $totalactivities = 0;
                $overallstatus = "Unknown";
                $completionerror = "";
                $completiontimemodified = 0;

                try {
                    if ($completioninfo && $completioninfo->is_enabled()) {
                        $overallstatus = isset($coursecompletebyuser[$uid]) ? "Complete" : "Incomplete";
                        if (!empty($requiredcmidsmap)) {
                            $totalactivities = $totalactivitiescourse;
                            $completedactivities = $completedbyuser[$uid] ?? 0;
                            $completiontimemodified = $lastmodifiedbyuser[$uid] ?? 0;
                            if ($totalactivities > 0) {
                                $percentage = round(($completedactivities / $totalactivities) * 100, 2);
                            }
                        } else {
                            // No required activities (criteriatype=4) configured for this course.
                            $completionerror = $requiredactivitieserror;
                        }
                    } else {
                        $completionerror = "Completion tracking not enabled";
                    }
                } catch (Exception $e) {
                    $completionerror = "Exception: " . $e->getMessage();
                }

                $userfields = [];
                foreach ($customfieldshortnames as $sn) {
                    $userfields[$sn] = $customfieldsbyuser[$uid][$sn] ?? null;
                }

                $utm = $utmbykey[$uid . "_" . (int)$course->id . "_" . (int)$groupid] ?? null;

                $groupbase["members"][] = [
                    "userid" => $uid,
                    "username" => $u->username,
                    "firstname" => $u->firstname,
                    "lastname" => $u->lastname,
                    "email" => $u->email,
                    "timecreated" => (int)$u->user_timecreated,
                    "group_joined_at" => (int)$u->group_joined_at,
                    "enrolment" => [
                        "roleid" => (int)$u->roleid,
                        "rolename" => $u->rolename,
                        "status" => (int)$u->enrol_status,
                        "timestart" => (int)$u->enrol_timestart,
                        "timeend" => (int)$u->enrol_timeend,
                        "timecreated" => (int)$u->enrol_timecreated,
                        "enrolmethod" => $u->enrol_method,
                    ],
                    "completion" => [
                        "percentage" => $percentage,
                        "completed_activities" => $completedactivities,
                        "total_activities" => $totalactivities,
                        "overall_status" => $overallstatus,
                        "timemodified" => $completiontimemodified,
                        "error" => $completionerror,
                    ],
                    "lastaccess" => (int)($u->lastaccess ?? 0),
                    "custom_fields" => $userfields,
                    "campaign" => [
                        "utm_source" => (string)($utm->utm_source ?? ""),
                        "utm_medium" => (string)($utm->utm_medium ?? ""),
                        "utm_campaign" => (string)($utm->utm_campaign ?? ""),
                    ],
                ];
            }

            $result[] = $groupbase;
        }

        return $result;
    }

    /**
     * Returns description of method result value.
     * @return external_description.
     */
    public static function get_groups_with_users_progress_returns() {
        return new external_multiple_structure(
            new external_single_structure(
                [
                    "groupid" => new external_value(PARAM_INT, "Moodle group ID (matches the requested ID)"),
                    "name" => new external_value(PARAM_TEXT, "Group name", VALUE_OPTIONAL, null, NULL_ALLOWED),
                    "description" => new external_value(PARAM_RAW, "Group description (plain)", VALUE_OPTIONAL, null, NULL_ALLOWED),
                    "idnumber" => new external_value(PARAM_TEXT, "Group external ID (at JAA stores SF Group Id)", VALUE_OPTIONAL, null, NULL_ALLOWED),
                    "course" => new external_single_structure(
                        [
                            "courseid" => new external_value(PARAM_INT, "Course ID that owns this group"),
                            "course_fullname" => new external_value(PARAM_TEXT, "Course full name", VALUE_OPTIONAL, null, NULL_ALLOWED),
                            "course_shortname" => new external_value(PARAM_TEXT, "Course short name", VALUE_OPTIONAL, null, NULL_ALLOWED),
                            "course_idnumber" => new external_value(PARAM_TEXT, "Course external ID", VALUE_OPTIONAL, null, NULL_ALLOWED),
                            "course_visible" => new external_value(PARAM_INT, "1 if visible, 0 otherwise"),
                            "course_startdate" => new external_value(PARAM_INT, "Course start date timestamp"),
                        ],
                        "Course this group belongs to",
                        VALUE_OPTIONAL,
                        null,
                        NULL_ALLOWED
                    ),
                    "members" => new external_multiple_structure(
                        new external_single_structure([
                            "userid" => new external_value(PARAM_INT, "Moodle user ID"),
                            "username" => new external_value(PARAM_TEXT, "Username"),
                            "firstname" => new external_value(PARAM_TEXT, "First name"),
                            "lastname" => new external_value(PARAM_TEXT, "Last name"),
                            "email" => new external_value(PARAM_TEXT, "Email"),
                            "timecreated" => new external_value(PARAM_INT, "User creation timestamp"),
                            "group_joined_at" => new external_value(PARAM_INT, "When this user was added to the group"),
                            "enrolment" => new external_single_structure([
                                "roleid" => new external_value(PARAM_INT, "Role ID"),
                                "rolename" => new external_value(PARAM_TEXT, "Role short name"),
                                "status" => new external_value(PARAM_INT, "0 active, 1 suspended"),
                                "timestart" => new external_value(PARAM_INT, "Enrolment start timestamp"),
                                "timeend" => new external_value(PARAM_INT, "Enrolment end timestamp (0 = none)"),
                                "timecreated" => new external_value(PARAM_INT, "Enrolment created timestamp"),
                                "enrolmethod" => new external_value(PARAM_TEXT, "manual, self, cohort, etc"),
                            ]),
                            "completion" => new external_single_structure([
                                "percentage" => new external_value(PARAM_FLOAT, "0-100"),
                                "completed_activities" => new external_value(PARAM_INT, "Number of completed activities"),
                                "total_activities" => new external_value(PARAM_INT, "Number of activities tracked"),
                                "overall_status" => new external_value(PARAM_TEXT, "Complete | Incomplete | Unknown"),
                                "timemodified" => new external_value(PARAM_INT, "Latest activity completion timestamp"),
                                "error" => new external_value(PARAM_TEXT, "Error message if completion calc failed"),
                            ]),
                            "lastaccess" => new external_value(PARAM_INT, "Last access to this course timestamp (0 if never)"),
                            "custom_fields" => new external_single_structure([
                                "residencia" => new external_value(PARAM_RAW, "User residencia profile field", VALUE_OPTIONAL, null, NULL_ALLOWED),
                                "genero" => new external_value(PARAM_RAW, "User genero profile field", VALUE_OPTIONAL, null, NULL_ALLOWED),
                                "nacimiento" => new external_value(PARAM_RAW, "User nacimiento profile field", VALUE_OPTIONAL, null, NULL_ALLOWED),
                                "telefono" => new external_value(PARAM_RAW, "User telefono profile field", VALUE_OPTIONAL, null, NULL_ALLOWED),
                            ]),
                            "campaign" => new external_single_structure([
                                "utm_source" => new external_value(PARAM_RAW, "Campaign source (utm_source)", VALUE_OPTIONAL, ""),
                                "utm_medium" => new external_value(PARAM_RAW, "Campaign medium (utm_medium)", VALUE_OPTIONAL, ""),
                                "utm_campaign" => new external_value(PARAM_RAW, "Campaign name (utm_campaign)", VALUE_OPTIONAL, ""),
                            ]),
                        ])
                    ),
                    "error" => new external_value(PARAM_TEXT, "Error message if group not found or other issue"),
                ]
            )
        );
    }

    // -------------------------------------------------------------------------
    // Method: get_roc_groups_by_date
    // Dedicated to rule 4.1 ROC. Returns groups modified after $timemodified
    // (or a specific group by id) that have customfield 'roc' = 1 AND
    // 'idaccioneducativaroc' non-empty. Each group includes all its customfields
    // (shortname + valueraw) so the Myddleware connector can map them as fields.
    //
    // This is intentionally a separate function from get_groups_by_date so any
    // existing rule using groups remains unaffected.
    // -------------------------------------------------------------------------

    public static function get_roc_groups_by_date_parameters() {
        return new external_function_parameters(
            [
                'time_modified' => new external_value(
                    PARAM_INT, get_string('param_timemodified', 'local_myddleware'), VALUE_DEFAULT, 0),
                'id' => new external_value(PARAM_INT, get_string('param_id', 'local_myddleware'), VALUE_DEFAULT, 0),
            ]
        );
    }

    public static function get_roc_groups_by_date($timemodified, $id) {
        global $DB, $CFG;
        require_once($CFG->dirroot . "/group/externallib.php");

        $params = self::validate_parameters(
            self::get_roc_groups_by_date_parameters(),
            ['time_modified' => $timemodified, 'id' => $id]
        );
        $context = context_system::instance();
        self::validate_context($context);

        // DB-level filter: only groups with roc=1 AND idaccioneducativaroc != ''.
        // Filtering at DB avoids loading all groups into PHP.
        $sql = "SELECT g.*
                FROM {groups} g
                WHERE " . (!empty($params['id'])
                            ? "g.id = :id"
                            : "g.timemodified > :timemodified") . "
                  AND EXISTS (
                      SELECT 1
                      FROM {customfield_data} d
                      JOIN {customfield_field} f ON f.id = d.fieldid
                      JOIN {customfield_category} c ON c.id = f.categoryid
                      WHERE d.instanceid = g.id
                        AND c.component = 'core_group' AND c.area = 'group'
                        AND f.shortname = 'roc'
                        AND d.intvalue = 1
                  )
                  AND EXISTS (
                      SELECT 1
                      FROM {customfield_data} d2
                      JOIN {customfield_field} f2 ON f2.id = d2.fieldid
                      JOIN {customfield_category} c2 ON c2.id = f2.categoryid
                      WHERE d2.instanceid = g.id
                        AND c2.component = 'core_group' AND c2.area = 'group'
                        AND f2.shortname = 'idaccioneducativaroc'
                        AND COALESCE(d2.shortcharvalue, d2.value, '') <> ''
                  )
                ORDER BY g.timemodified ASC";
        $queryparams = [
            'id' => !empty($params['id']) ? $params['id'] : 0,
            'timemodified' => !empty($params['time_modified']) ? $params['time_modified'] : 0,
        ];
        $selectedgroups = $DB->get_records_sql($sql, $queryparams);

        $returnedgroups = [];
        if (!empty($selectedgroups)) {
            foreach ($selectedgroups as $value) {
                $groupdetails = core_group_external::get_groups([$value->id]);
                $groupdetails[0]['timemodified'] = $value->timemodified;
                $groupdetails[0]['customfields'] = self::get_roc_group_customfields($value->id);
                $returnedgroups[] = $groupdetails[0];
            }
        }
        return $returnedgroups;
    }

    /**
     * Helper for get_roc_groups_by_date. Returns all customfields of a group
     * as an array of [shortname, name, type, value, valueraw].
     */
    private static function get_roc_group_customfields($groupid) {
        global $DB;
        $sql = "SELECT f.shortname, f.name, f.type,
                       d.intvalue, d.shortcharvalue, d.value
                FROM {customfield_field} f
                JOIN {customfield_category} c ON c.id = f.categoryid
                LEFT JOIN {customfield_data} d
                       ON d.fieldid = f.id AND d.instanceid = :groupid
                WHERE c.component = 'core_group' AND c.area = 'group'
                ORDER BY f.sortorder";
        $rows = $DB->get_records_sql($sql, ['groupid' => $groupid]);

        $result = [];
        foreach ($rows as $row) {
            if ($row->type === 'checkbox') {
                $raw = ($row->intvalue !== null) ? (string)$row->intvalue : '';
            } else if (in_array($row->type, ['text', 'textarea', 'select'])) {
                $raw = $row->shortcharvalue ?? ($row->value ?? '');
            } else {
                $raw = $row->value ?? '';
            }
            $result[] = [
                'shortname' => $row->shortname,
                'name' => $row->name,
                'type' => $row->type,
                'value' => (string)$raw,
                'valueraw' => (string)$raw,
            ];
        }
        return $result;
    }

    public static function get_roc_groups_by_date_returns() {
        global $CFG;
        require_once($CFG->dirroot . "/group/externallib.php");
        $structure = core_group_external::get_groups_returns();
        $structure->content->keys['timemodified'] = new external_value(
            PARAM_INT, get_string('return_timemodified', 'local_myddleware'));
        $structure->content->keys['customfields'] = new external_multiple_structure(
            new external_single_structure([
                'shortname' => new external_value(PARAM_TEXT, 'Custom field shortname'),
                'name'      => new external_value(PARAM_TEXT, 'Custom field name'),
                'type'      => new external_value(PARAM_TEXT, 'Custom field type'),
                'value'     => new external_value(PARAM_RAW, 'Custom field formatted value'),
                'valueraw'  => new external_value(PARAM_RAW, 'Custom field raw value'),
            ]),
            'Group custom fields',
            VALUE_OPTIONAL
        );
        return $structure;
    }

    // =========================================================================
    // PrePost Platform read functions (JAA).
    //
    // Read-only functions feeding the PrePost analysis app: courses inside the
    // "Argentina" category tree with their groups (custom field "arg"),
    // mod_questionnaire instances per course, and the questions/choices of a
    // questionnaire. All three use the standard external_warnings structure
    // for per-item failures so one bad id never fails the whole call.
    //
    // Added by JAA 2026-09-25.
    // =========================================================================

    /**
     * Resolves the "Argentina" category id for prepost course filtering.
     * Prefers the local_myddleware/prepost_category_id setting; falls back to
     * the first category named "Argentina" (case-insensitive) when unset.
     *
     * @return array [categoryid|null, warning array|null]
     */
    private static function resolve_prepost_category_id() {
        global $DB;

        $configured = (int) get_config('local_myddleware', 'prepost_category_id');
        if ($configured > 0) {
            return [$configured, null];
        }

        // Targeted, case-insensitive lookup limited to one row instead of
        // loading every course category to find the one named "Argentina".
        $select = $DB->sql_equal('name', ':name', false);
        $categories = $DB->get_records_select(
            'course_categories', $select, ['name' => 'Argentina'], 'id ASC', 'id, name', 0, 1);
        if ($categories) {
            $category = reset($categories);
            return [(int)$category->id, null];
        }

        return [null, [
            'item' => 'category',
            'itemid' => 0,
            'warningcode' => 'categorynotfound',
            'message' => 'No category named "Argentina" found and local_myddleware/prepost_category_id is not configured.',
        ]];
    }

    /**
     * Reads the "arg" custom field value for a batch of groups via the
     * core_group customfield API (Moodle 4.3+), in a single DB round-trip
     * per call instead of one get_instance_data() query per group.
     *
     * Returns false (the checkbox field's own default) for a group where the
     * field is configured but has no explicit value set. The caller should
     * only treat "arg" as unavailable/null when the "arg" field itself is
     * not configured on this site at all (second return value is false) or
     * the customfield API does not exist (Moodle < 4.3).
     *
     * @param int[] $groupids
     * @return array [array $valuesbygroupid, bool $hasargfield]
     */
    private static function resolve_group_arg_values(array $groupids) {
        $handler = \core_group\customfield\group_handler::create();

        $hasargfield = false;
        foreach ($handler->get_fields() as $field) {
            if ($field->get('shortname') === 'arg') {
                $hasargfield = true;
                break;
            }
        }
        if (!$hasargfield || empty($groupids)) {
            return [[], $hasargfield];
        }

        $values = [];
        foreach ($handler->get_instances_data($groupids, true) as $groupid => $fielddata) {
            foreach ($fielddata as $data) {
                if ($data->get_field()->get('shortname') === 'arg') {
                    // The checkbox data_controller always returns a scalar
                    // (its configured default when no data row exists), never
                    // null, so every group present in $groupids gets a real
                    // bool here. A per-group null never legitimately occurs;
                    // "arg" is only null at the call-site level, when the
                    // field itself is unconfigured or unavailable (see the
                    // $hasargfield / $groupfieldsupported checks in the
                    // caller).
                    $values[$groupid] = (bool)$data->get_value();
                    break;
                }
            }
        }
        return [$values, $hasargfield];
    }

    /**
     * Returns description of method parameters.
     * @return external_function_parameters.
     */
    public static function get_prepost_courses_parameters() {
        return new external_function_parameters([
            "time_modified" => new external_value(
                PARAM_INT,
                "Returns courses whose own timemodified, OR any of whose groups' timemodified, is strictly " .
                "greater than this cursor (0 = no filter). Clients must advance the cursor to the max of the " .
                "course's timemodified and all its groups' timemodified values found in the response payload, " .
                "not just the course's own timemodified.",
                VALUE_DEFAULT, 0),
        ]);
    }

    /**
     * Returns courses whose category path includes the "Argentina" category
     * (see resolve_prepost_category_id), with all their groups and the
     * "arg" custom field value per group. Callers filter groups on arg=true
     * client-side; this function never drops a group server-side.
     *
     * @param int $timemodified
     * @return array
     */
    public static function get_prepost_courses($timemodified = 0) {
        global $DB;

        $params = self::validate_parameters(
            self::get_prepost_courses_parameters(),
            ["time_modified" => $timemodified]
        );

        $context = context_system::instance();
        self::validate_context($context);
        require_capability("moodle/user:viewdetails", $context);

        $warnings = [];
        [$categoryid, $categorywarning] = self::resolve_prepost_category_id();
        if ($categorywarning !== null) {
            $warnings[] = $categorywarning;
            return ["courses" => [], "warnings" => $warnings];
        }

        $category = $DB->get_record("course_categories", ["id" => $categoryid], "id, path", IGNORE_MISSING);
        if (!$category) {
            $warnings[] = [
                "item" => "category",
                "itemid" => $categoryid,
                "warningcode" => "categorynotfound",
                "message" => "Configured local_myddleware/prepost_category_id does not exist.",
            ];
            return ["courses" => [], "warnings" => $warnings];
        }

        $sql = "SELECT c.id, c.shortname, c.fullname, c.category AS categoryid, cc.path AS categorypath,
                       c.startdate, c.enddate, c.visible, c.timemodified
                  FROM {course} c
                  JOIN {course_categories} cc ON cc.id = c.category
                 WHERE c.id <> :siteid
                   AND (cc.path = :catpath OR " . $DB->sql_like('cc.path', ':catpathlike') . ")";
        $sqlparams = [
            "siteid" => SITEID,
            "catpath" => $category->path,
            "catpathlike" => $category->path . "/%",
        ];
        if (!empty($params["time_modified"])) {
            // A course row's own timemodified is not touched when only one of
            // its groups changes (added, renamed, or removed), so also match
            // courses with a recently-modified group (W3).
            // groups_update_group() bumps groups.timemodified to time() up
            // front and only then saves the group's custom field data
            // (Moodle 4.5 group/lib.php:453,474), so an "arg" toggle made
            // through the standard group edit form IS caught by this clause.
            // Only a direct write via the core_customfield API that bypasses
            // groups_update_group() (skipping the timemodified bump) would
            // be missed; that is accepted as a residual gap because callers
            // already re-read every group of a returned course, not just the
            // changed one.
            $sql .= " AND (c.timemodified > :timemodified
                            OR EXISTS (SELECT 1 FROM {groups} g
                                        WHERE g.courseid = c.id AND g.timemodified > :gtimemodified))";
            $sqlparams["timemodified"] = $params["time_modified"];
            $sqlparams["gtimemodified"] = $params["time_modified"];
        }
        $sql .= " ORDER BY c.timemodified ASC, c.id ASC";

        $courses = $DB->get_records_sql($sql, $sqlparams);

        // Fetch every course's groups in a single query instead of one
        // get_records() round-trip per course, then resolve the "arg"
        // custom field for all of them in a single batched call too (W5)
        // instead of one get_instance_data() DB round-trip per group.
        $coursegroups = array_fill_keys(array_keys($courses), []);
        $allgroupids = [];
        if (!empty($courses)) {
            $groups = $DB->get_records_list(
                "groups", "courseid", array_keys($courses),
                "courseid ASC, name ASC", "id, courseid, name, idnumber, timemodified");
            foreach ($groups as $g) {
                $coursegroups[$g->courseid][] = $g;
                $allgroupids[] = (int)$g->id;
            }
        }

        $groupfieldsupported = class_exists('core_group\\customfield\\group_handler');
        $argvalues = [];
        $hasargfield = false;
        if ($groupfieldsupported) {
            [$argvalues, $hasargfield] = self::resolve_group_arg_values($allgroupids);
            if (!$hasargfield) {
                $warnings[] = [
                    "item" => "group",
                    "itemid" => 0,
                    "warningcode" => "argfieldnotconfigured",
                    "message" => "No group custom field with shortname \"arg\" is configured on this site.",
                ];
            }
        } else {
            $warnings[] = [
                "item" => "group",
                "itemid" => 0,
                "warningcode" => "customfieldsunsupported",
                "message" => "Group custom fields require Moodle 4.3+; arg is always null on this Moodle version.",
            ];
        }

        $result = [];
        foreach ($courses as $course) {
            $coursedata = [
                "id" => (int)$course->id,
                "shortname" => $course->shortname,
                "fullname" => $course->fullname,
                "categoryid" => (int)$course->categoryid,
                "categorypath" => $course->categorypath,
                "startdate" => (int)$course->startdate,
                "enddate" => (int)$course->enddate,
                "visible" => (int)$course->visible,
                "timemodified" => (int)$course->timemodified,
                "groups" => [],
            ];

            foreach ($coursegroups[$course->id] as $g) {
                $arg = null;
                if ($groupfieldsupported && $hasargfield) {
                    $arg = $argvalues[(int)$g->id] ?? false;
                }
                $coursedata["groups"][] = [
                    "id" => (int)$g->id,
                    "name" => $g->name,
                    "idnumber" => $g->idnumber,
                    "timemodified" => (int)$g->timemodified,
                    "arg" => $arg,
                ];
            }

            $result[] = $coursedata;
        }

        return ["courses" => $result, "warnings" => $warnings];
    }

    /**
     * Returns description of method result value.
     * @return external_description.
     */
    public static function get_prepost_courses_returns() {
        return new external_single_structure([
            "courses" => new external_multiple_structure(
                new external_single_structure([
                    "id" => new external_value(PARAM_INT, "Moodle course ID"),
                    "shortname" => new external_value(PARAM_TEXT, "Course short name"),
                    "fullname" => new external_value(PARAM_TEXT, "Course full name"),
                    "categoryid" => new external_value(PARAM_INT, "Immediate course category ID"),
                    "categorypath" => new external_value(PARAM_TEXT, "Moodle category path, e.g. /3/12"),
                    "startdate" => new external_value(PARAM_INT, "Unix timestamp"),
                    "enddate" => new external_value(PARAM_INT, "Unix timestamp, 0 = no end date"),
                    "visible" => new external_value(PARAM_INT, "1 if visible, 0 if hidden"),
                    "timemodified" => new external_value(PARAM_INT, "Unix timestamp"),
                    "groups" => new external_multiple_structure(
                        new external_single_structure([
                            "id" => new external_value(PARAM_INT, "Moodle group ID"),
                            "name" => new external_value(PARAM_TEXT, "Group name"),
                            "idnumber" => new external_value(PARAM_TEXT, "Group external ID"),
                            "timemodified" => new external_value(PARAM_INT, "Unix timestamp"),
                            "arg" => new external_value(
                                PARAM_BOOL,
                                "Value of the group \"arg\" custom field (false when the field is configured but " .
                                "not set on this group). Null only when the \"arg\" field is not configured on " .
                                "this site, or on Moodle < 4.3 (no group custom fields API)",
                                VALUE_OPTIONAL, null, NULL_ALLOWED
                            ),
                        ])
                    ),
                ])
            ),
            "warnings" => new external_warnings(),
        ]);
    }

    /**
     * Returns description of method parameters.
     * @return external_function_parameters.
     */
    public static function get_prepost_questionnaires_parameters() {
        return new external_function_parameters([
            "courseids" => new external_multiple_structure(
                new external_value(PARAM_INT, "Moodle course ID"),
                "List of course IDs to fetch questionnaires for",
                VALUE_REQUIRED
            ),
            "time_modified" => new external_value(
                PARAM_INT, "Only return questionnaires modified after this timestamp (0 = no filter)",
                VALUE_DEFAULT, 0),
        ]);
    }

    /**
     * Returns the mod_questionnaire instances of each requested course, with
     * a deterministic "position" so the caller can derive pre = min position,
     * post = max position. Does not read questionnaire internals beyond the
     * instance table.
     *
     * @param array $courseids
     * @param int $timemodified
     * @return array
     */
    public static function get_prepost_questionnaires($courseids, $timemodified = 0) {
        global $DB;

        $params = self::validate_parameters(
            self::get_prepost_questionnaires_parameters(),
            ["courseids" => $courseids, "time_modified" => $timemodified]
        );

        $context = context_system::instance();
        self::validate_context($context);
        require_capability("moodle/user:viewdetails", $context);

        // mod_questionnaire may not be installed; every query below would
        // otherwise fatal with a dml_read_exception on a missing table.
        if (!$DB->get_manager()->table_exists('questionnaire')) {
            return ["questionnaires" => [], "warnings" => [[
                "item" => "questionnaire", "itemid" => 0,
                "warningcode" => "moduleunavailable",
                "message" => "mod_questionnaire is not installed on this Moodle site.",
            ]]];
        }

        $questionnaires = [];
        $warnings = [];

        foreach ($params["courseids"] as $courseid) {
            if (!$DB->record_exists("course", ["id" => $courseid])) {
                $warnings[] = [
                    "item" => "course", "itemid" => $courseid,
                    "warningcode" => "coursenotfound", "message" => "Course not found",
                ];
                continue;
            }

            $modinfo = get_fast_modinfo($courseid);
            foreach ($modinfo->get_instances_of("questionnaire") as $cm) {
                $questionnaire = $DB->get_record("questionnaire", ["id" => $cm->instance], "*", IGNORE_MISSING);
                if (!$questionnaire) {
                    $warnings[] = [
                        "item" => "questionnaire", "itemid" => $cm->id,
                        "warningcode" => "instancenotfound", "message" => "Questionnaire instance not found",
                    ];
                    continue;
                }

                $itemtimemodified = (int)($questionnaire->timemodified ?? 0);
                if (!empty($params["time_modified"]) && $itemtimemodified <= $params["time_modified"]) {
                    continue;
                }

                $sectionnum = (int)$cm->sectionnum;
                $sectioncms = array_values($modinfo->sections[$sectionnum] ?? []);
                $indexinsection = array_search($cm->id, $sectioncms, true);
                $position = $sectionnum * 1000 + ($indexinsection === false ? 0 : $indexinsection);

                $questionnaires[] = [
                    "cmid" => (int)$cm->id,
                    "instanceid" => (int)$cm->instance,
                    "courseid" => (int)$courseid,
                    "modname" => "questionnaire",
                    "name" => $cm->name,
                    "section" => $sectionnum,
                    "position" => $position,
                    "opendate" => (int)($questionnaire->opendate ?? 0),
                    "closedate" => (int)($questionnaire->closedate ?? 0),
                    "visible" => (int)$cm->visible,
                    "timemodified" => $itemtimemodified,
                ];
            }

            // Some courses close with a mod_quiz activity instead of a
            // questionnaire (e.g. the "AyF" courses). Listed with the same
            // ordering key so the caller derives pre/post across both kinds.
            foreach ($modinfo->get_instances_of("quiz") as $cm) {
                $quiz = $DB->get_record("quiz", ["id" => $cm->instance],
                    "id, timeopen, timeclose, timemodified", IGNORE_MISSING);
                if (!$quiz) {
                    $warnings[] = [
                        "item" => "quiz", "itemid" => $cm->id,
                        "warningcode" => "instancenotfound", "message" => "Quiz instance not found",
                    ];
                    continue;
                }

                $itemtimemodified = (int)($quiz->timemodified ?? 0);
                if (!empty($params["time_modified"]) && $itemtimemodified <= $params["time_modified"]) {
                    continue;
                }

                $sectionnum = (int)$cm->sectionnum;
                $sectioncms = array_values($modinfo->sections[$sectionnum] ?? []);
                $indexinsection = array_search($cm->id, $sectioncms, true);
                $position = $sectionnum * 1000 + ($indexinsection === false ? 0 : $indexinsection);

                $questionnaires[] = [
                    "cmid" => (int)$cm->id,
                    "instanceid" => (int)$cm->instance,
                    "courseid" => (int)$courseid,
                    "modname" => "quiz",
                    "name" => $cm->name,
                    "section" => $sectionnum,
                    "position" => $position,
                    "opendate" => (int)($quiz->timeopen ?? 0),
                    "closedate" => (int)($quiz->timeclose ?? 0),
                    "visible" => (int)$cm->visible,
                    "timemodified" => $itemtimemodified,
                ];
            }
        }

        return ["questionnaires" => $questionnaires, "warnings" => $warnings];
    }

    /**
     * Returns description of method result value.
     * @return external_description.
     */
    public static function get_prepost_questionnaires_returns() {
        return new external_single_structure([
            "questionnaires" => new external_multiple_structure(
                new external_single_structure([
                    "cmid" => new external_value(PARAM_INT, "Course module ID; the id to pass to get_prepost_questions"),
                    "instanceid" => new external_value(PARAM_INT, "mod_questionnaire or mod_quiz instance ID"),
                    "courseid" => new external_value(PARAM_INT, "Moodle course ID"),
                    "modname" => new external_value(PARAM_ALPHA, "Activity module: questionnaire or quiz"),
                    "name" => new external_value(PARAM_TEXT, "Questionnaire activity name"),
                    "section" => new external_value(PARAM_INT, "Course section number"),
                    "position" => new external_value(
                        PARAM_INT, "section*1000 + index within section. Min = pre, max = post"),
                    "opendate" => new external_value(PARAM_INT, "Unix timestamp, 0 = no restriction"),
                    "closedate" => new external_value(PARAM_INT, "Unix timestamp, 0 = no restriction"),
                    "visible" => new external_value(PARAM_INT, "1 if visible, 0 if hidden"),
                    "timemodified" => new external_value(PARAM_INT, "Unix timestamp"),
                ])
            ),
            "warnings" => new external_warnings(),
        ]);
    }

    /**
     * Returns description of method parameters.
     * @return external_function_parameters.
     */
    public static function get_prepost_questions_parameters() {
        return new external_function_parameters([
            "questionnaireids" => new external_multiple_structure(
                new external_value(PARAM_INT, "Questionnaire course module ID (cmid)"),
                "List of questionnaire cmids to fetch questions for",
                VALUE_REQUIRED
            ),
        ]);
    }

    /**
     * Returns the non-deleted questions and choices of each requested
     * questionnaire. "content" is the actual question text and is the field
     * used by the question master mapping.
     *
     * @param array $questionnaireids Course module IDs (cmids).
     * @return array
     */
    public static function get_prepost_questions($questionnaireids) {
        global $DB;

        $params = self::validate_parameters(
            self::get_prepost_questions_parameters(),
            ["questionnaireids" => $questionnaireids]
        );

        $context = context_system::instance();
        self::validate_context($context);
        require_capability("moodle/user:viewdetails", $context);

        // mod_questionnaire may not be installed; every query below would
        // otherwise fatal with a dml_read_exception on a missing table.
        if (!$DB->get_manager()->table_exists('questionnaire')) {
            return ["questions" => [], "warnings" => [[
                "item" => "questionnaire", "itemid" => 0,
                "warningcode" => "moduleunavailable",
                "message" => "mod_questionnaire is not installed on this Moodle site.",
            ]]];
        }

        // questionnaire_question_type has no "typetext" column: real columns
        // are id, typeid, type, has_choices, response_table. It must be keyed
        // by "typeid" (not "id") because question.type_id stores typeid, and
        // the two diverge from typeid 8 ("Rate") onward since install.php
        // skips typeid 7.
        $typenames = $DB->get_records("questionnaire_question_type", null, "", "typeid, type");

        [$deletedwhere, $deletedparams, $legacydeletedcolumn] = self::prepost_active_question_where();

        $questions = [];
        $warnings = [];

        if ($legacydeletedcolumn) {
            $warnings[] = [
                "item" => "questionnaire_question", "itemid" => 0,
                "warningcode" => "legacydeletedcolumn",
                "message" => "mod_questionnaire on this site stores questionnaire_question.deleted as the " .
                    "legacy CHAR(1) 'y'/'n' flag instead of an int timestamp. Consider upgrading the plugin.",
            ];
        }

        foreach ($params["questionnaireids"] as $cmid) {
            // Validate the cmid actually belongs to a questionnaire module; a
            // cmid from another module whose instance id happens to collide
            // with a questionnaire id would otherwise silently return the
            // wrong questionnaire's questions.
            $cm = get_coursemodule_from_id('questionnaire', $cmid, 0, false, IGNORE_MISSING);
            if (!$cm) {
                $quizcm = get_coursemodule_from_id('quiz', $cmid, 0, false, IGNORE_MISSING);
                if ($quizcm) {
                    [$quizquestions, $quizwarnings] = self::prepost_quiz_questions($quizcm);
                    $questions = array_merge($questions, $quizquestions);
                    $warnings = array_merge($warnings, $quizwarnings);
                    continue;
                }
                $warnings[] = [
                    "item" => "questionnaire", "itemid" => $cmid,
                    "warningcode" => "cmnotfound", "message" => "Course module not found",
                ];
                continue;
            }

            $questionnaire = $DB->get_record("questionnaire", ["id" => $cm->instance], "id, sid", IGNORE_MISSING);
            if (!$questionnaire || empty($questionnaire->sid)) {
                $warnings[] = [
                    "item" => "questionnaire", "itemid" => $cmid,
                    "warningcode" => "surveynotfound", "message" => "Questionnaire survey not found",
                ];
                continue;
            }

            // "deleted" is only an int timestamp (NULL = active) on
            // mod_questionnaire branches that carry upgrade.php savepoint
            // 2025041400.02 (MOODLE_500_STABLE+). The officially tagged
            // v4.4.0 release (build 2025110900) still ships db/install.xml
            // with "deleted" as CHAR(1) NOTNULL DEFAULT 'n' -- the exact
            // legacy schema questionnaire.class.php::add_questions() itself
            // queries via "surveyid = ? AND deleted = ?" / 'n'. Using
            // "deleted IS NULL" unconditionally against that column returns
            // zero rows forever, since it is NOTNULL. prepost_active_question_where()
            // detects the real column type at runtime and picks the right
            // comparison. Type_id 99 and 100 are the page-break and
            // section-text layout rows, not real questions, and must not
            // pollute the question master.
            $questionrecords = $DB->get_records_select(
                "questionnaire_question",
                "surveyid = :surveyid AND $deletedwhere AND type_id NOT IN (99, 100)",
                ["surveyid" => $questionnaire->sid] + $deletedparams,
                "position ASC, id ASC"
            );

            if (empty($questionrecords)) {
                $diagnostics = self::prepost_question_diagnostics($questionnaire->sid);
                $warnings[] = [
                    "item" => "questionnaire_question", "itemid" => (int)$questionnaire->sid,
                    "warningcode" => "noquestions",
                    "message" => sprintf(
                        "No active questions found for cmid=%d sid=%d: total=%d, deleted_null=%d, " .
                        "deleted_zero=%d, deleted_positive=%d, type_ids=[%s].",
                        $cmid, $questionnaire->sid, $diagnostics["total"], $diagnostics["deletednull"],
                        $diagnostics["deletedzero"], $diagnostics["deletedpositive"],
                        implode(",", $diagnostics["typeids"])
                    ),
                ];
                continue;
            }

            // One batched choices query for the whole questionnaire instead
            // of one query per question.
            $questionids = array_keys($questionrecords);
            [$choicesql, $choiceparams] = $DB->get_in_or_equal($questionids, SQL_PARAMS_NAMED);
            $allchoices = $DB->get_records_select(
                "questionnaire_quest_choice", "question_id $choicesql", $choiceparams,
                "question_id ASC, id ASC", "id, question_id, content, value");

            $choicesbyquestion = [];
            foreach ($allchoices as $c) {
                $choicesbyquestion[$c->question_id][] = $c;
            }

            foreach ($questionrecords as $q) {
                $choicelist = [];
                $ordinal = 1;
                foreach ($choicesbyquestion[$q->id] ?? [] as $c) {
                    $choicelist[] = [
                        "id" => (int)$c->id,
                        "content" => $c->content,
                        "value" => $c->value,
                        "position" => $ordinal,
                    ];
                    $ordinal++;
                }

                $questions[] = [
                    "questionnaireid" => (int)$cmid,
                    "id" => (int)$q->id,
                    "position" => (int)$q->position,
                    "typeid" => (int)$q->type_id,
                    "typename" => $typenames[$q->type_id]->type ?? "",
                    "name" => (string)$q->name,
                    "content" => $q->content,
                    "required" => ($q->required === "y"),
                    "choices" => $choicelist,
                ];
            }
        }

        return ["questions" => $questions, "warnings" => $warnings];
    }

    /**
     * Builds the WHERE fragment (and params) that selects only "active"
     * (non-deleted) rows from questionnaire_question, tolerant of both
     * mod_questionnaire schemas seen in the wild:
     * - Legacy: "deleted" CHAR(1) NOTNULL DEFAULT 'n' ('y'/'n'), still
     *   shipped in the officially tagged v4.4.0 release (build 2025110900).
     *   "deleted" can never be NULL here, only 'n' (active) or 'y' (deleted).
     * - Modern: "deleted" INT (NULL = active timestamp unset), introduced by
     *   upgrade.php savepoint 2025041400.02 (MOODLE_500_STABLE+). A stray 0
     *   is also tolerated as active (belt-and-braces for a partially
     *   migrated site); only a positive timestamp counts as a real deletion.
     * - Missing column entirely (pre-2007 mod_questionnaire): no filter.
     *
     * @param string $table Defaults to "questionnaire_question"; overridable for tests.
     * @return array [string $sql, array $params, bool $legacy] $legacy is
     *      true when the char-based fallback path was used, so the caller
     *      can surface an informational warning about the outdated schema.
     */
    private static function prepost_active_question_where($table = "questionnaire_question") {
        global $DB;

        $columns = $DB->get_columns($table);
        if (!isset($columns["deleted"])) {
            return ["1=1", [], false];
        }

        $column = $columns["deleted"];
        $ischar = (isset($column->meta_type) && $column->meta_type === "C")
            || (isset($column->type) && stripos((string)$column->type, "char") !== false);

        if ($ischar) {
            return ["(deleted IS NULL OR deleted = :prepostdeletedn)", ["prepostdeletedn" => "n"], true];
        }

        return ["(deleted IS NULL OR deleted = 0)", [], false];
    }

    /**
     * Aggregate, content-free diagnostics for a survey that yielded zero
     * active questions -- helps distinguish "really has no questions",
     * "wrong sid", and "deleted-column filter still wrong on this site"
     * without ever returning question text in a warning.
     *
     * @param int $surveyid
     * @return array
     */
    private static function prepost_question_diagnostics($surveyid) {
        global $DB;

        $rows = $DB->get_records("questionnaire_question", ["surveyid" => $surveyid], "", "id, deleted, type_id");

        $deletednull = 0;
        $deletedzero = 0;
        $deletedpositive = 0;
        $typeids = [];

        foreach ($rows as $row) {
            if ($row->deleted === null) {
                $deletednull++;
            } else if ($row->deleted === "0" || $row->deleted === 0 || $row->deleted === "n") {
                $deletedzero++;
            } else {
                $deletedpositive++;
            }
            $typeids[(int)$row->type_id] = true;
        }

        return [
            "total" => count($rows),
            "deletednull" => $deletednull,
            "deletedzero" => $deletedzero,
            "deletedpositive" => $deletedpositive,
            "typeids" => array_keys($typeids),
        ];
    }

    /**
     * The questions of one quiz, keyed by question bank entry id (Moodle
     * 4.0+; the question id itself before that), in slot order. Each entry
     * carries the version the quiz shows NOW: an attempt made on an older
     * version is mapped onto it, so question and choice ids stay stable
     * across edits. Random slots have no fixed question and are left out.
     *
     * @param \stdClass $cm Quiz course module.
     * @return array [array $byentry entryid => question_definition, array $slotbyentry entryid => slot, array $warnings]
     */
    private static function prepost_quiz_structure($cm) {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/question/engine/lib.php');

        $slots = [];
        if (class_exists('\\mod_quiz\\question\\bank\\qbank_helper')) {
            $structure = \mod_quiz\question\bank\qbank_helper::get_question_structure(
                $cm->instance, \context_module::instance($cm->id));
            foreach ($structure as $slot) {
                if (empty($slot->questionid) || ($slot->qtype ?? '') === 'random') {
                    continue;
                }
                $slots[] = [(int)$slot->slot, (int)$slot->questionid,
                    (int)($slot->questionbankentryid ?? $slot->questionid)];
            }
        } else {
            // Moodle < 4.0: quiz_slots points at the question directly.
            foreach ($DB->get_records('quiz_slots', ['quizid' => $cm->instance], 'slot', 'id, slot, questionid') as $slot) {
                $slots[] = [(int)$slot->slot, (int)$slot->questionid, (int)$slot->questionid];
            }
        }

        $byentry = [];
        $slotbyentry = [];
        $warnings = [];
        foreach ($slots as [$slotnumber, $questionid, $entryid]) {
            try {
                $question = \question_bank::load_question($questionid);
            } catch (\Throwable $e) {
                $warnings[] = [
                    "item" => "question", "itemid" => $questionid,
                    "warningcode" => "questionnotfound", "message" => "Quiz question could not be loaded",
                ];
                continue;
            }
            $qtype = $question->get_type_name();
            if ($qtype === 'description' || $qtype === 'random') {
                continue;
            }
            if (!in_array($qtype, ['multichoice', 'truefalse'], true)) {
                $warnings[] = [
                    "item" => "question", "itemid" => $questionid,
                    "warningcode" => "unsupportedqtype",
                    "message" => "Quiz question type '$qtype' is not supported; only multichoice and truefalse",
                ];
                continue;
            }
            $byentry[$entryid] = $question;
            $slotbyentry[$entryid] = $slotnumber;
        }
        return [$byentry, $slotbyentry, $warnings];
    }

    /**
     * The answers of a quiz question as [answerid => [text, correct]], in a
     * stable order (by answer id, the order Moodle created them in).
     *
     * @param \question_definition $question
     * @return array
     */
    private static function prepost_quiz_answers($question) {
        if ($question->get_type_name() === 'truefalse') {
            return [
                (int)$question->trueanswerid => [get_string('true', 'qtype_truefalse'), (bool)$question->rightanswer],
                (int)$question->falseanswerid => [get_string('false', 'qtype_truefalse'), !$question->rightanswer],
            ];
        }
        $answers = [];
        foreach ($question->answers as $answerid => $answer) {
            $answers[(int)$answerid] = [$answer->answer, ((float)$answer->fraction) > 0];
        }
        ksort($answers);
        return $answers;
    }

    /**
     * get_prepost_questions for one quiz. Ids are NEGATED (question = -bank
     * entry id, choice = -answer id) so they can never collide with
     * mod_questionnaire's ids, which the caller stores in the same tables.
     *
     * @param \stdClass $cm Quiz course module.
     * @return array [array $questions, array $warnings]
     */
    private static function prepost_quiz_questions($cm) {
        [$byentry, $slotbyentry, $warnings] = self::prepost_quiz_structure($cm);

        $questions = [];
        foreach ($byentry as $entryid => $question) {
            $multiple = $question->get_type_name() === 'multichoice'
                && $question instanceof \qtype_multichoice_multi_question;
            $choices = [];
            $ordinal = 1;
            foreach (self::prepost_quiz_answers($question) as $answerid => [$text, $correct]) {
                $choices[] = [
                    "id" => -$answerid,
                    "content" => $text,
                    // Null on purpose: a numeric value would read as a scale.
                    "value" => null,
                    "position" => $ordinal++,
                    "correct" => $correct,
                ];
            }
            $questions[] = [
                "questionnaireid" => (int)$cm->id,
                "id" => -$entryid,
                "position" => $slotbyentry[$entryid] - 1,
                "typeid" => 0,
                "typename" => $multiple ? "Check Boxes" : "Radio Buttons",
                "name" => (string)$question->name,
                "content" => $question->questiontext,
                "required" => true,
                "choices" => $choices,
            ];
        }
        return [$questions, $warnings];
    }

    /**
     * get_prepost_responses_by_date for quizzes: one response per student
     * and quiz, their FIRST finished attempt (a retry never replaces it),
     * paged by timefinish like questionnaire responses are by submitted.
     * Ids are negated like in prepost_quiz_questions.
     *
     * @param \stdClass[] $cms Quiz course modules.
     * @param int $since Only attempts finished strictly after this timestamp.
     * @param int $limit
     * @param int $offset
     * @param array $warnings Warnings gathered so far.
     * @return array The get_prepost_responses_by_date result.
     */
    private static function prepost_quiz_responses(array $cms, $since, $limit, $offset, array $warnings) {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/question/engine/lib.php');

        $cmbyquiz = [];
        foreach ($cms as $cm) {
            $cmbyquiz[(int)$cm->instance] = $cm;
        }

        [$quizsql, $sqlparams] = $DB->get_in_or_equal(array_keys($cmbyquiz), SQL_PARAMS_NAMED, 'qz');
        $where = "qa.quiz $quizsql AND qa.state = :finished AND qa.preview = 0 AND qa.timefinish > :since
                  AND qa.attempt = (SELECT MIN(firstattempt.attempt) FROM {quiz_attempts} firstattempt
                                     WHERE firstattempt.quiz = qa.quiz AND firstattempt.userid = qa.userid
                                       AND firstattempt.state = :finished2 AND firstattempt.preview = 0)";
        $sqlparams += ['finished' => 'finished', 'finished2' => 'finished', 'since' => $since];

        $total = $DB->count_records_sql("SELECT COUNT(1) FROM {quiz_attempts} qa WHERE $where", $sqlparams);
        $rawattempts = $DB->get_records_sql(
            "SELECT qa.id, qa.quiz, qa.userid, qa.uniqueid, qa.timefinish
               FROM {quiz_attempts} qa
              WHERE $where
           ORDER BY qa.timefinish ASC, qa.id ASC", $sqlparams, $offset, $limit);
        $rawread = count($rawattempts);
        $nextoffset = $offset + $rawread;

        $empty = ["total" => $total, "returned" => 0, "next_offset" => $nextoffset, "read" => $rawread,
            "responses" => [], "warnings" => $warnings];
        if (empty($rawattempts)) {
            return $empty;
        }

        $courseidsraw = [];
        $useridsraw = [];
        foreach ($rawattempts as $a) {
            $courseidsraw[(int)$cmbyquiz[$a->quiz]->course] = true;
            $useridsraw[(int)$a->userid] = true;
        }
        $studentsbycourse = self::resolve_student_course_users(array_keys($courseidsraw), array_keys($useridsraw));

        $attempts = [];
        foreach ($rawattempts as $a) {
            if (isset($studentsbycourse[(int)$cmbyquiz[$a->quiz]->course][(int)$a->userid])) {
                $attempts[] = $a;
            }
        }
        if (empty($attempts)) {
            return $empty;
        }

        $useridskeyed = [];
        $courseidskeyed = [];
        foreach ($attempts as $a) {
            $useridskeyed[(int)$a->userid] = true;
            $courseidskeyed[(int)$cmbyquiz[$a->quiz]->course] = true;
        }
        $userids = array_keys($useridskeyed);
        [$useridsql, $useridparams] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED, "uid");
        $users = $DB->get_records_select(
            "user", "id $useridsql AND deleted = 0", $useridparams, "", "id, username, email");
        $groupidsbycourseuser = self::resolve_course_group_ids(array_keys($courseidskeyed), $userids);

        // The version each quiz shows now, and the bank entry of every
        // question version (Moodle 4.0+), to map older attempts onto it.
        $structures = [];
        foreach ($cmbyquiz as $quizid => $cm) {
            [$structures[$quizid]] = self::prepost_quiz_structure($cm);
        }
        $hasversions = $DB->get_manager()->table_exists('question_versions');
        $entrybyquestion = [];

        $result = [];
        foreach ($attempts as $a) {
            $cm = $cmbyquiz[$a->quiz];
            $current = $structures[$a->quiz];
            $quba = \question_engine::load_questions_usage_by_activity($a->uniqueid);
            $answers = [];
            foreach ($quba->get_slots() as $slot) {
                $qa = $quba->get_question_attempt($slot);
                $question = $qa->get_question();
                // Cached: every attempt of a quiz shares a handful of versions.
                $entryid = $entrybyquestion[$question->id] ??= $hasversions
                    ? (int)($DB->get_field('question_versions', 'questionbankentryid',
                        ['questionid' => $question->id]) ?: $question->id)
                    : (int)$question->id;
                if (!isset($current[$entryid])) {
                    continue;
                }
                foreach (self::prepost_quiz_chosen_answers($qa, $question, $current[$entryid]) as $answerid) {
                    $answers[] = [
                        "question_id" => -$entryid, "choice_id" => -$answerid,
                        "value" => null, "text" => null, "rank" => null,
                    ];
                }
            }

            $userid = (int)$a->userid;
            $user = $users[$userid] ?? null;
            $courseid = (int)$cm->course;
            $result[] = [
                "responseid" => -(int)$a->id,
                "cmid" => (int)$cm->id,
                "questionnaireid" => (int)$a->quiz,
                "userid" => $userid,
                "username" => $user->username ?? "",
                "email" => $user->email ?? "",
                "anonymous" => false,
                "submitted" => (int)$a->timefinish,
                "complete" => true,
                "courserole" => "student",
                "groupids" => $groupidsbycourseuser[$courseid][$userid] ?? [],
                "answers" => $answers,
            ];
        }

        return ["total" => $total, "returned" => count($result), "next_offset" => $nextoffset,
            "read" => $rawread, "responses" => $result, "warnings" => $warnings];
    }

    /**
     * The answer ids a student chose on one question attempt, expressed in
     * the answers of the CURRENT version of the question: an older version
     * is mapped by the answer's position (versions copy answers in order),
     * true/false by meaning.
     *
     * @param \question_attempt $qa
     * @param \question_definition $attempted The version the student saw.
     * @param \question_definition $current The version the quiz shows now.
     * @return int[]
     */
    private static function prepost_quiz_chosen_answers($qa, $attempted, $current) {
        $data = $qa->get_last_qt_data();
        $type = $attempted->get_type_name();
        if ($type !== $current->get_type_name()) {
            return [];
        }

        if ($type === 'truefalse') {
            if (!isset($data['answer']) || $data['answer'] === '') {
                return [];
            }
            return [(int)($data['answer'] ? $current->trueanswerid : $current->falseanswerid)];
        }

        if ($type !== 'multichoice') {
            return [];
        }
        $order = $attempted->get_order($qa);
        $chosen = [];
        if ($attempted instanceof \qtype_multichoice_multi_question) {
            foreach ($order as $index => $answerid) {
                if (!empty($data['choice' . $index])) {
                    $chosen[] = (int)$answerid;
                }
            }
        } else if (isset($data['answer']) && $data['answer'] !== '' && (int)$data['answer'] >= 0) {
            if (isset($order[(int)$data['answer']])) {
                $chosen[] = (int)$order[(int)$data['answer']];
            }
        }

        $attemptedids = array_keys(self::prepost_quiz_answers($attempted));
        $currentids = array_keys(self::prepost_quiz_answers($current));
        $mapped = [];
        foreach ($chosen as $answerid) {
            $index = array_search($answerid, $attemptedids, true);
            if ($index !== false && isset($currentids[$index])) {
                $mapped[] = $currentids[$index];
            }
        }
        return $mapped;
    }

    /**
     * Returns description of method result value.
     * @return external_description.
     */
    public static function get_prepost_questions_returns() {
        return new external_single_structure([
            "questions" => new external_multiple_structure(
                new external_single_structure([
                    "questionnaireid" => new external_value(PARAM_INT, "Questionnaire cmid this question belongs to"),
                    "id" => new external_value(PARAM_INT, "Moodle question ID"),
                    "position" => new external_value(PARAM_INT, "Question order within the questionnaire"),
                    "typeid" => new external_value(PARAM_INT, "Moodle question type ID"),
                    "typename" => new external_value(PARAM_TEXT, "Moodle question type name"),
                    "name" => new external_value(PARAM_TEXT, "Internal question label, usually empty"),
                    "content" => new external_value(PARAM_RAW, "Question text (HTML) - the key field for mapping"),
                    "required" => new external_value(PARAM_BOOL, "Whether an answer is required"),
                    "choices" => new external_multiple_structure(
                        new external_single_structure([
                            "id" => new external_value(PARAM_INT, "Choice ID"),
                            "content" => new external_value(PARAM_RAW, "Choice text"),
                            "value" => new external_value(
                                PARAM_RAW, "Choice value, may be empty", VALUE_OPTIONAL, null, NULL_ALLOWED),
                            "position" => new external_value(PARAM_INT, "Ordinal position among the question choices (1-based)"),
                            "correct" => new external_value(
                                PARAM_BOOL, "Quiz only: the answer gives credit (fraction > 0)", VALUE_OPTIONAL),
                        ])
                    ),
                ])
            ),
            "warnings" => new external_warnings(),
        ]);
    }

    /**
     * Batch-resolves which of the given users hold a STUDENT-archetype role
     * assignment at each course's context, per the "only Moodle STUDENT role
     * counts" rule (spec SYNC-2, cross-cutting rule in spec.md): a user
     * counts as a student in a course only if they hold a role assignment
     * there whose archetype is "student" AND hold no role assignment whose
     * archetype is "editingteacher", "teacher", "manager", or "coursecreator"
     * -- at the course context itself, OR at any ancestor context (course
     * category, any level up, or the system context). "role.archetype" is a
     * real column on Moodle's core {role} table, so this needs no
     * get_archetype_roles() call and no per-user query.
     *
     * @param int[] $courseids
     * @param int[] $userids
     * @return array [courseid => [userid => true]] userids that are students there
     */
    private static function resolve_student_course_users(array $courseids, array $userids) {
        global $DB;

        if (empty($courseids) || empty($userids)) {
            return [];
        }

        $excludedarchetypes = ["editingteacher", "teacher", "manager", "coursecreator"];

        [$coursesql, $courseparams] = $DB->get_in_or_equal($courseids, SQL_PARAMS_NAMED, "crs");
        [$usersql, $userparams] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED, "usr");
        $sql = "SELECT ra.id, c.id AS courseid, ra.userid, r.archetype
                  FROM {role_assignments} ra
                  JOIN {context} cx ON cx.id = ra.contextid AND cx.contextlevel = :ctxlevel
                  JOIN {course} c ON c.id = cx.instanceid
                  JOIN {role} r ON r.id = ra.roleid
                 WHERE c.id $coursesql AND ra.userid $usersql";
        $sqlparams = $courseparams + $userparams + ["ctxlevel" => CONTEXT_COURSE];

        $archetypesbycourseuser = [];
        foreach ($DB->get_records_sql($sql, $sqlparams) as $row) {
            $archetypesbycourseuser[$row->courseid][$row->userid][] = $row->archetype;
        }

        // W5: a user holding an excluded archetype at a COURSE CATEGORY
        // (any ancestor level) or SYSTEM context must also be excluded, even
        // though the "student" check itself stays course-context-only. Read
        // each course context's "path" directly (system/.../category/.../
        // course) instead of calling context_course::instance() per course,
        // to keep this batched at one query.
        [$courseinsql, $courseinparams] = $DB->get_in_or_equal($courseids, SQL_PARAMS_NAMED, "ctxcrs");
        $coursecontexts = $DB->get_records_select(
            "context", "contextlevel = :ctxlevel AND instanceid $courseinsql",
            $courseinparams + ["ctxlevel" => CONTEXT_COURSE], "", "id, instanceid, path");

        $ancestorctxbycourse = [];
        $allancestorctx = [];
        foreach ($coursecontexts as $coursecontext) {
            // $coursecontext->path is e.g. "/1/3/7/25", where 25 is this
            // course context's own id (always the last segment) and
            // everything before it is the system + category ancestry.
            $segments = array_filter(explode("/", trim($coursecontext->path, "/")), "strlen");
            array_pop($segments); // Drop the course context's own id.
            $ancestorids = array_map("intval", $segments);
            $ancestorctxbycourse[$coursecontext->instanceid] = $ancestorids;
            foreach ($ancestorids as $ctxid) {
                $allancestorctx[$ctxid] = true;
            }
        }

        $excludedbycontextuser = [];
        if (!empty($allancestorctx)) {
            [$actxsql, $actxparams] = $DB->get_in_or_equal(array_keys($allancestorctx), SQL_PARAMS_NAMED, "actx");
            [$aarchsql, $aarchparams] = $DB->get_in_or_equal($excludedarchetypes, SQL_PARAMS_NAMED, "aarch");
            $ancestorsql = "SELECT ra.id, ra.contextid, ra.userid, r.archetype
                               FROM {role_assignments} ra
                               JOIN {role} r ON r.id = ra.roleid
                              WHERE ra.contextid $actxsql AND ra.userid $usersql AND r.archetype $aarchsql";
            $ancestorparams = $actxparams + $userparams + $aarchparams;
            foreach ($DB->get_records_sql($ancestorsql, $ancestorparams) as $row) {
                $excludedbycontextuser[$row->contextid][$row->userid] = true;
            }
        }

        $studentsbycourse = [];
        foreach ($archetypesbycourseuser as $courseid => $archetypesbyuser) {
            $ancestorctx = $ancestorctxbycourse[$courseid] ?? [];
            foreach ($archetypesbyuser as $userid => $archetypes) {
                if (!in_array("student", $archetypes, true) || array_intersect($archetypes, $excludedarchetypes)) {
                    continue;
                }
                $excludedatancestor = false;
                foreach ($ancestorctx as $ctxid) {
                    if (!empty($excludedbycontextuser[$ctxid][$userid])) {
                        $excludedatancestor = true;
                        break;
                    }
                }
                if (!$excludedatancestor) {
                    $studentsbycourse[$courseid][(int)$userid] = true;
                }
            }
        }
        return $studentsbycourse;
    }

    /**
     * Batch-resolves the group memberships of each user in each course, for
     * the "group ids of the user in that course" response field. Returns
     * ALL groups, not just "arg" ones -- the caller already has "arg" per
     * group from get_prepost_courses and is expected to filter there, same
     * rationale as that function's own "all groups, filter client-side"
     * contract.
     *
     * @param int[] $courseids
     * @param int[] $userids
     * @return array [courseid => [userid => int[] groupids]]
     */
    private static function resolve_course_group_ids(array $courseids, array $userids) {
        global $DB;

        if (empty($courseids) || empty($userids)) {
            return [];
        }

        [$coursesql, $courseparams] = $DB->get_in_or_equal($courseids, SQL_PARAMS_NAMED, "gcrs");
        [$usersql, $userparams] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED, "gusr");
        $sql = "SELECT gm.id, g.courseid, gm.userid, gm.groupid
                  FROM {groups_members} gm
                  JOIN {groups} g ON g.id = gm.groupid
                 WHERE g.courseid $coursesql AND gm.userid $usersql";

        $groupidsbycourseuser = [];
        foreach ($DB->get_records_sql($sql, $courseparams + $userparams) as $row) {
            $groupidsbycourseuser[$row->courseid][$row->userid][] = (int)$row->groupid;
        }
        return $groupidsbycourseuser;
    }

    /**
     * Batch-reads every per-type answer table mod_questionnaire uses (Yes/No,
     * free text, single-choice, multiple-choice, rank, date) for a set of
     * response ids, instead of one query per response per question. The
     * "questionnaire_response_file" (file upload) and
     * "questionnaire_response_other" ("write your own option" free text
     * attached to a choice) tables are intentionally NOT read in this
     * version -- see docs/API_get_prepost_responses_by_date.md.
     *
     * @param int[] $responseids
     * @return array [responseid => array of {question_id, choice_id, value, text, rank}]
     */
    private static function resolve_response_answers(array $responseids) {
        global $DB;

        $answers = [];
        if (empty($responseids)) {
            return $answers;
        }

        [$insql, $inparams] = $DB->get_in_or_equal($responseids, SQL_PARAMS_NAMED);

        // response_bool.choice_id is NOT a real choice id: mod_questionnaire
        // stores the Yes/No answer itself there, as the char "y" or "n".
        foreach ($DB->get_records_select("questionnaire_response_bool", "response_id $insql", $inparams,
                "response_id ASC, question_id ASC", "id, response_id, question_id, choice_id") as $row) {
            $answers[$row->response_id][] = [
                "question_id" => (int)$row->question_id, "choice_id" => null,
                "value" => $row->choice_id, "text" => null, "rank" => null,
            ];
        }

        foreach ($DB->get_records_select("questionnaire_response_text", "response_id $insql", $inparams,
                "response_id ASC, question_id ASC", "id, response_id, question_id, response") as $row) {
            $answers[$row->response_id][] = [
                "question_id" => (int)$row->question_id, "choice_id" => null,
                "value" => null, "text" => $row->response, "rank" => null,
            ];
        }

        foreach ($DB->get_records_select("questionnaire_response_date", "response_id $insql", $inparams,
                "response_id ASC, question_id ASC", "id, response_id, question_id, response") as $row) {
            $answers[$row->response_id][] = [
                "question_id" => (int)$row->question_id, "choice_id" => null,
                "value" => null, "text" => $row->response, "rank" => null,
            ];
        }

        foreach ($DB->get_records_select("questionnaire_resp_single", "response_id $insql", $inparams,
                "response_id ASC, question_id ASC", "id, response_id, question_id, choice_id") as $row) {
            $answers[$row->response_id][] = [
                "question_id" => (int)$row->question_id, "choice_id" => (int)$row->choice_id,
                "value" => null, "text" => null, "rank" => null,
            ];
        }

        foreach ($DB->get_records_select("questionnaire_resp_multiple", "response_id $insql", $inparams,
                "response_id ASC, question_id ASC", "id, response_id, question_id, choice_id") as $row) {
            $answers[$row->response_id][] = [
                "question_id" => (int)$row->question_id, "choice_id" => (int)$row->choice_id,
                "value" => null, "text" => null, "rank" => null,
            ];
        }

        foreach ($DB->get_records_select("questionnaire_response_rank", "response_id $insql", $inparams,
                "response_id ASC, question_id ASC", "id, response_id, question_id, choice_id, rankvalue") as $row) {
            $answers[$row->response_id][] = [
                "question_id" => (int)$row->question_id, "choice_id" => (int)$row->choice_id,
                "value" => null, "text" => null, "rank" => (int)$row->rankvalue,
            ];
        }

        return $answers;
    }

    /**
     * Returns description of method parameters.
     * @return external_function_parameters.
     */
    public static function get_prepost_responses_by_date_parameters() {
        return new external_function_parameters([
            "questionnaireids" => new external_multiple_structure(
                new external_value(PARAM_INT, "Questionnaire course module ID (cmid)"),
                "List of questionnaire cmids to fetch responses for",
                VALUE_REQUIRED
            ),
            "time_modified" => new external_value(
                PARAM_INT,
                "Returns responses whose \"submitted\" timestamp is strictly greater than this cursor " .
                "(0 = no filter). \"submitted\" only has 1-second granularity, so clients must advance " .
                "the cursor to (max \"submitted\" value seen in the response payload) - 1, and dedupe " .
                "results on \"responseid\" across calls -- otherwise a response committed in the same " .
                "second as the last row read, but after it, is skipped forever.",
                VALUE_DEFAULT, 0),
            "limit" => new external_value(
                PARAM_INT,
                "Max RAW rows read per page, before the student-role filter (default 500, max 2000, " .
                "clamped server-side)",
                VALUE_DEFAULT, 500),
            "offset" => new external_value(
                PARAM_INT,
                "Paging offset over the RAW (pre-role-filter) result set -- advance by \"next_offset\", " .
                "not by \"returned\" (see the function docblock)",
                VALUE_DEFAULT, 0),
            "include_incomplete" => new external_value(
                PARAM_BOOL,
                "Include responses where complete = false (default: only complete responses are returned)",
                VALUE_DEFAULT, false),
        ]);
    }

    /**
     * Returns STUDENT-role responses (see resolve_student_course_users()) of
     * the requested questionnaires, incrementally by "submitted" timestamp,
     * with answers merged in from every per-type answer table mod_questionnaire
     * uses.
     *
     * Pagination is over the RAW result set, BEFORE the student-role filter:
     * "next_offset" always advances by the number of raw rows read this call
     * (up to "limit"), never by the number of student rows actually returned
     * in "responses". "read" exposes that raw-rows-read count directly
     * (read == next_offset - offset), so callers do not have to compute it
     * themselves. This keeps paging correct and terminating even when a page
     * happens to contain mostly non-student rows (e.g. a course with many
     * teachers). Callers keep paging (offset = next_offset) while "read"
     * equals "limit"; "read" < "limit" means pagination is complete. "total"
     * counts all rows matching time_modified/complete BEFORE the
     * student-role filter, for the same reason -- it is a page-sizing hint,
     * not the count of items the caller will actually receive. Offset-based
     * paging can skip a row if an earlier, already-counted response is
     * deleted between two paging calls; this is a known, documented
     * limitation (see docs/API_get_prepost_responses_by_date.md).
     *
     * @param array $questionnaireids Course module IDs (cmids).
     * @param int $timemodified
     * @param int $limit
     * @param int $offset
     * @param bool $includeincomplete
     * @return array
     */
    public static function get_prepost_responses_by_date(
            $questionnaireids, $timemodified = 0, $limit = 500, $offset = 0, $includeincomplete = false) {
        global $DB;

        $params = self::validate_parameters(self::get_prepost_responses_by_date_parameters(), [
            "questionnaireids" => $questionnaireids,
            "time_modified" => $timemodified,
            "limit" => $limit,
            "offset" => $offset,
            "include_incomplete" => $includeincomplete,
        ]);

        $context = context_system::instance();
        self::validate_context($context);
        require_capability("moodle/user:viewdetails", $context);

        // mod_questionnaire may not be installed; every query below would
        // otherwise fatal with a dml_read_exception on a missing table.
        if (!$DB->get_manager()->table_exists('questionnaire')) {
            return [
                "total" => 0, "returned" => 0, "next_offset" => (int)$params["offset"], "read" => 0,
                "responses" => [],
                "warnings" => [[
                    "item" => "questionnaire", "itemid" => 0,
                    "warningcode" => "moduleunavailable",
                    "message" => "mod_questionnaire is not installed on this Moodle site.",
                ]],
            ];
        }

        $limit = max(1, min(2000, (int)$params["limit"]));
        $offset = max(0, (int)$params["offset"]);

        $warnings = [];
        $instancemap = []; // instanceid => ['cmid' => int, 'courseid' => int, 'anonymous' => bool].
        $quizcms = [];
        foreach ($params["questionnaireids"] as $cmid) {
            // Validate the cmid actually belongs to a questionnaire module,
            // same rationale as get_prepost_questions.
            $cm = get_coursemodule_from_id('questionnaire', $cmid, 0, false, IGNORE_MISSING);
            if (!$cm && ($quizcm = get_coursemodule_from_id('quiz', $cmid, 0, false, IGNORE_MISSING))) {
                $quizcms[] = $quizcm;
                continue;
            }
            if (!$cm) {
                $warnings[] = [
                    "item" => "questionnaire", "itemid" => $cmid,
                    "warningcode" => "cmnotfound", "message" => "Course module not found",
                ];
                continue;
            }
            // get_coursemodule_from_id() already JOINs {questionnaire} to
            // resolve $cm->instance, so a truthy $cm guarantees this row
            // exists; MUST_EXIST documents that invariant instead of
            // re-checking it with an unreachable "instancenotfound" warning
            // branch. Reads "respondenttype" here too (C3): mod_questionnaire
            // never masks the stored userid for anonymous questionnaires --
            // it only hides identity in its own UI -- so this WS must do the
            // masking itself.
            $questionnaire = $DB->get_record(
                'questionnaire', ['id' => $cm->instance], 'id, respondenttype', MUST_EXIST);
            $instancemap[$cm->instance] = [
                "cmid" => (int)$cmid,
                "courseid" => (int)$cm->course,
                "anonymous" => ($questionnaire->respondenttype === 'anonymous'),
            ];
        }

        // Quiz attempts page on their own ordering, so a call pages EITHER
        // questionnaires OR quizzes (PrePost asks one cmid at a time).
        if (!empty($quizcms)) {
            if (empty($instancemap)) {
                return self::prepost_quiz_responses(
                    $quizcms, (int)$params["time_modified"], $limit, $offset, $warnings);
            }
            foreach ($quizcms as $quizcm) {
                $warnings[] = [
                    "item" => "quiz", "itemid" => (int)$quizcm->id,
                    "warningcode" => "mixedmodules",
                    "message" => "Quiz cmids must be requested apart from questionnaire cmids; skipped",
                ];
            }
        }

        if (empty($instancemap)) {
            return ["total" => 0, "returned" => 0, "next_offset" => $offset, "read" => 0, "responses" => [],
                "warnings" => $warnings];
        }

        [$instancesql, $selectparams] = $DB->get_in_or_equal(array_keys($instancemap), SQL_PARAMS_NAMED);
        $select = "questionnaireid $instancesql AND submitted > :timemodified";
        $selectparams["timemodified"] = $params["time_modified"];
        if (empty($params["include_incomplete"])) {
            $select .= " AND complete = :complete";
            $selectparams["complete"] = "y";
        }

        // "total" is recomputed on every page call (not just offset == 0) so
        // it always reflects the current server-side state, including rows
        // inserted or deleted by other actors between pages; callers that
        // only need it once may simply ignore it after the first page. This
        // trades one extra COUNT query per call for that consistency.
        $total = $DB->count_records_select("questionnaire_response", $select, $selectparams);
        $rawresponses = $DB->get_records_select(
            "questionnaire_response", $select, $selectparams, "submitted ASC, id ASC",
            "id, questionnaireid, userid, submitted, complete", $offset, $limit);
        $rawread = count($rawresponses);
        $nextoffset = $offset + $rawread;

        if (empty($rawresponses)) {
            return ["total" => $total, "returned" => 0, "next_offset" => $nextoffset, "read" => $rawread,
                "responses" => [], "warnings" => $warnings];
        }

        // Batch-resolve which raw rows belong to a STUDENT-role user in
        // their response's course (spec SYNC-2), instead of one role query
        // per response.
        $courseidsraw = [];
        $useridsraw = [];
        foreach ($rawresponses as $r) {
            $courseidsraw[$instancemap[$r->questionnaireid]["courseid"]] = true;
            $useridsraw[(int)$r->userid] = true;
        }
        $studentsbycourse = self::resolve_student_course_users(array_keys($courseidsraw), array_keys($useridsraw));

        $studentresponses = [];
        foreach ($rawresponses as $r) {
            $courseid = $instancemap[$r->questionnaireid]["courseid"];
            // W4: $studentsbycourse[$courseid] is a userid-keyed set
            // (userid => true), so this is an O(1) isset() lookup, not an
            // in_array() scan of a list.
            if (isset($studentsbycourse[$courseid][(int)$r->userid])) {
                $studentresponses[] = $r;
            }
        }

        if (empty($studentresponses)) {
            return ["total" => $total, "returned" => 0, "next_offset" => $nextoffset, "read" => $rawread,
                "responses" => [], "warnings" => $warnings];
        }

        $responseids = [];
        $useridskeyed = [];
        $courseidskeyed = [];
        foreach ($studentresponses as $r) {
            $responseids[] = (int)$r->id;
            $useridskeyed[(int)$r->userid] = true;
            $courseidskeyed[$instancemap[$r->questionnaireid]["courseid"]] = true;
        }
        $userids = array_keys($useridskeyed);
        $courseids = array_keys($courseidskeyed);

        // One batched query each for user identity, group membership and
        // answers, instead of one query per response. "deleted = 0" keeps a
        // deleted Moodle account from surfacing a stale username/email.
        [$useridsql, $useridparams] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED, "uid");
        $users = $DB->get_records_select(
            "user", "id $useridsql AND deleted = 0", $useridparams, "", "id, username, email");
        $groupidsbycourseuser = self::resolve_course_group_ids($courseids, $userids);
        $answersbyresponse = self::resolve_response_answers($responseids);

        $result = [];
        foreach ($studentresponses as $r) {
            $courseid = $instancemap[$r->questionnaireid]["courseid"];
            $userid = (int)$r->userid;
            $user = $users[$userid] ?? null;
            $anonymous = $instancemap[$r->questionnaireid]["anonymous"];
            $result[] = [
                "responseid" => (int)$r->id,
                "cmid" => $instancemap[$r->questionnaireid]["cmid"],
                "questionnaireid" => (int)$r->questionnaireid,
                "userid" => $userid,
                // C3: mod_questionnaire stores the real userid unconditionally
                // and only masks identity in its own UI, so this WS must mask
                // it itself when the questionnaire's respondenttype is
                // "anonymous" -- otherwise it leaks identity Moodle promised
                // to hide.
                "username" => $anonymous ? null : ($user->username ?? ""),
                "email" => $anonymous ? null : ($user->email ?? ""),
                "anonymous" => $anonymous,
                "submitted" => (int)$r->submitted,
                "complete" => ($r->complete === "y"),
                "courserole" => "student",
                "groupids" => $groupidsbycourseuser[$courseid][$userid] ?? [],
                "answers" => $answersbyresponse[$r->id] ?? [],
            ];
        }

        return ["total" => $total, "returned" => count($result), "next_offset" => $nextoffset,
            "read" => $rawread, "responses" => $result, "warnings" => $warnings];
    }

    /**
     * Returns description of method result value.
     * @return external_description.
     */
    public static function get_prepost_responses_by_date_returns() {
        return new external_single_structure([
            "total" => new external_value(PARAM_INT,
                "Count of responses matching time_modified/complete BEFORE the student-role filter " .
                "-- a page-sizing hint, not the count of items actually returned"),
            "returned" => new external_value(PARAM_INT, "Number of student-role responses in \"responses\""),
            "next_offset" => new external_value(PARAM_INT,
                "Offset to request next call. Advances by RAW rows read this call, not by \"returned\""),
            "read" => new external_value(PARAM_INT,
                "Raw rows actually read this call (== next_offset - offset). Equals \"limit\" while more " .
                "pages remain; fewer than \"limit\" means pagination is complete"),
            "responses" => new external_multiple_structure(
                new external_single_structure([
                    "responseid" => new external_value(PARAM_INT, "Moodle response ID"),
                    "cmid" => new external_value(PARAM_INT, "Questionnaire course module ID"),
                    "questionnaireid" => new external_value(PARAM_INT, "mod_questionnaire instance ID"),
                    "userid" => new external_value(PARAM_INT, "Moodle user ID"),
                    "username" => new external_value(
                        PARAM_RAW,
                        "Moodle username -- the app stores this only in a non-exposed Postgres schema " .
                        "(moodle_identity) accessible to its service role, used solely to pair pre and post " .
                        "responses of the same person, and never exposed through the API or reports (reports " .
                        "use an internal person id). Null when \"anonymous\" is true",
                        VALUE_REQUIRED, null, NULL_ALLOWED),
                    "email" => new external_value(
                        PARAM_RAW,
                        "User email -- the app stores this only in a non-exposed Postgres schema " .
                        "(moodle_identity) accessible to its service role, used solely to pair pre and post " .
                        "responses of the same person, and never exposed through the API or reports (reports " .
                        "use an internal person id). Null when \"anonymous\" is true",
                        VALUE_REQUIRED, null, NULL_ALLOWED),
                    "anonymous" => new external_value(PARAM_BOOL,
                        "True when the questionnaire's respondenttype is \"anonymous\" -- \"username\" and " .
                        "\"email\" are null and this response cannot be identity-paired with another"),
                    "submitted" => new external_value(PARAM_INT, "Unix timestamp"),
                    "complete" => new external_value(PARAM_BOOL, "Whether the response was submitted as complete"),
                    "courserole" => new external_value(
                        PARAM_TEXT, "Always \"student\" -- only STUDENT-archetype responses are ever returned"),
                    "groupids" => new external_multiple_structure(
                        new external_value(PARAM_INT, "Group ID"),
                        "Groups the user belongs to in this response's course"
                    ),
                    "answers" => new external_multiple_structure(
                        new external_single_structure([
                            "question_id" => new external_value(PARAM_INT, "Moodle question ID"),
                            "choice_id" => new external_value(
                                PARAM_INT, "Selected choice ID (single/multiple/rank question types)",
                                VALUE_OPTIONAL, null, NULL_ALLOWED),
                            "value" => new external_value(
                                PARAM_RAW, "\"y\" or \"n\" (Yes/No question type only)",
                                VALUE_OPTIONAL, null, NULL_ALLOWED),
                            "text" => new external_value(
                                PARAM_RAW, "Free-text or date answer", VALUE_OPTIONAL, null, NULL_ALLOWED),
                            "rank" => new external_value(
                                PARAM_INT, "Rank value (Rate/scale question type only)",
                                VALUE_OPTIONAL, null, NULL_ALLOWED),
                        ])
                    ),
                ])
            ),
            "warnings" => new external_warnings(),
        ]);
    }

    /**
     * Returns description of method parameters.
     * @return external_function_parameters.
     */
    public static function get_prepost_group_members_parameters() {
        return new external_function_parameters([
            "groupids" => new external_multiple_structure(
                new external_value(PARAM_INT, "Moodle group ID"),
                "List of group IDs to fetch members for (max 2000 per call; duplicates are de-duplicated)",
                VALUE_REQUIRED
            ),
        ]);
    }

    /**
     * Returns the members of each requested group with their "timeadded",
     * needed by the app's earliest-membership tie-break when a person has
     * responses in more than one "arg" group (spec ANLYS-5). Carries no PII
     * beyond the Moodle user ID.
     *
     * Group existence and group membership are each resolved in one batched
     * query for the whole request (W1), never one query per group id.
     * Requested ids are de-duplicated and the request is capped at 2000 ids,
     * same discipline as get_prepost_responses_by_date's "limit" clamp.
     *
     * @param array $groupids
     * @return array
     */
    public static function get_prepost_group_members($groupids) {
        global $DB;

        $params = self::validate_parameters(
            self::get_prepost_group_members_parameters(), ["groupids" => $groupids]);

        $context = context_system::instance();
        self::validate_context($context);
        require_capability("moodle/user:viewdetails", $context);

        $requestedgroupids = array_values(array_unique(array_map("intval", $params["groupids"])));
        if (count($requestedgroupids) > 2000) {
            throw new invalid_parameter_exception("groupids must not contain more than 2000 ids per call");
        }

        $warnings = [];
        $validgroupids = [];
        if (!empty($requestedgroupids)) {
            $existinggroups = $DB->get_records_list("groups", "id", $requestedgroupids, "", "id");
            foreach ($requestedgroupids as $groupid) {
                if (!isset($existinggroups[$groupid])) {
                    $warnings[] = [
                        "item" => "group", "itemid" => $groupid,
                        "warningcode" => "groupnotfound", "message" => "Group not found",
                    ];
                    continue;
                }
                $validgroupids[] = $groupid;
            }
        }

        // One batched query for every requested group's members instead of
        // one query per group.
        $membersbygroup = array_fill_keys($validgroupids, []);
        if (!empty($validgroupids)) {
            $members = $DB->get_records_list(
                "groups_members", "groupid", $validgroupids,
                "groupid ASC, timeadded ASC", "id, groupid, userid, timeadded");
            foreach ($members as $m) {
                $membersbygroup[$m->groupid][] = ["userid" => (int)$m->userid, "timeadded" => (int)$m->timeadded];
            }
        }

        $result = [];
        foreach ($validgroupids as $groupid) {
            $result[] = ["groupid" => (int)$groupid, "members" => $membersbygroup[$groupid]];
        }

        return ["groups" => $result, "warnings" => $warnings];
    }

    /**
     * Returns description of method result value.
     * @return external_description.
     */
    public static function get_prepost_group_members_returns() {
        return new external_single_structure([
            "groups" => new external_multiple_structure(
                new external_single_structure([
                    "groupid" => new external_value(PARAM_INT, "Moodle group ID"),
                    "members" => new external_multiple_structure(
                        new external_single_structure([
                            "userid" => new external_value(PARAM_INT, "Moodle user ID"),
                            "timeadded" => new external_value(
                                PARAM_INT,
                                "Unix timestamp the user joined the group -- used for the earliest-membership " .
                                "tie-break"
                            ),
                        ])
                    ),
                ])
            ),
            "warnings" => new external_warnings(),
        ]);
    }
}
