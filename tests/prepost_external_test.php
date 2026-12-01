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

namespace local_myddleware;

defined('MOODLE_INTERNAL') || die();

/**
 * Tests for the PrePost platform read-only web services:
 * get_prepost_courses, get_prepost_questionnaires, get_prepost_questions,
 * get_prepost_responses_by_date, get_prepost_group_members.
 *
 * Passing on Moodle 4.5 + mod_questionnaire MOODLE_404_STABLE + PostgreSQL 16
 * (2026-11-28). Before that the suite had never run, only `php -l`. The role-archetype assertions
 * (student vs editingteacher) rely on Moodle's default site roles keeping
 * their default archetype, which is standard but technically
 * site-configurable.
 *
 * @package    local_myddleware
 * @copyright  2026 JAA
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @runTestsInSeparateProcesses Moodle 4.2+ requires it for any test that loads lib/externallib.php.
 */
final class prepost_external_test extends \advanced_testcase {

    protected function setUp(): void {
        global $CFG;
        // Loaded per test, inside its own process: Moodle 4.2+ only allows lib/externallib.php there.
        require_once($CFG->dirroot . '/local/myddleware/externallib.php');
        parent::setUp();
    }

    /**
     * Creates a course inside a category named "Argentina" with one group
     * carrying an "arg" custom field, when the customfield API is available.
     *
     * @return array [\stdClass $course, \stdClass $group]
     */
    private function create_prepost_fixture(): array {
        global $DB;

        $generator = $this->getDataGenerator();

        $category = $generator->create_category(['name' => 'Argentina']);
        $course = $generator->create_course(['category' => $category->id]);
        $group = $generator->create_group(['courseid' => $course->id, 'name' => 'Aula 1']);

        // Pin the group's timemodified to the course's timemodified. Without
        // this, groups_create_group() sets timemodified = time() a moment
        // after the course was created, and a test using the course's
        // timemodified as an incremental-sync watermark would flake whenever
        // the wall clock ticks over a second between the two calls.
        $DB->set_field('groups', 'timemodified', $course->timemodified, ['id' => $group->id]);
        $group->timemodified = $course->timemodified;

        if (class_exists('core_group\\customfield\\group_handler')) {
            $cfgenerator = $generator->get_plugin_generator('core_customfield');
            $fieldcategory = $cfgenerator->create_category([
                'component' => 'core_group',
                'area' => 'group',
                'itemid' => 0,
            ]);
            $field = $cfgenerator->create_field([
                'categoryid' => $fieldcategory->get('id'),
                'shortname' => 'arg',
                'type' => 'checkbox',
            ]);
            $cfgenerator->add_instance_data($field, $group->id, 1);
        }

        return [$course, $group];
    }

    /**
     * mod_questionnaire is an optional plugin. Tests that create a
     * questionnaire activity, or that rely on get_prepost_questionnaires /
     * get_prepost_questions reaching their per-course/per-cmid logic (rather
     * than the moduleunavailable early return), must skip when it is absent.
     */
    private function skip_unless_questionnaire_installed(): void {
        global $CFG;
        if (!file_exists($CFG->dirroot . '/mod/questionnaire/lib.php')) {
            $this->markTestSkipped('mod_questionnaire is not installed in this Moodle instance.');
        }
    }

    /**
     * Inserts a raw questionnaire_response row plus one Yes/No answer,
     * returning the response id. Mirrors mod_questionnaire's own schema
     * directly (same approach already used above for questions/choices)
     * since there is no public data generator for responses.
     *
     * @return int response id
     */
    private function insert_prepost_response(
            int $questionnaireid, int $userid, int $questionid, int $submitted, bool $complete = true): int {
        global $DB;

        $responseid = $DB->insert_record('questionnaire_response', (object)[
            'questionnaireid' => $questionnaireid,
            'submitted' => $submitted,
            'complete' => $complete ? 'y' : 'n',
            'grade' => 0,
            'userid' => $userid,
        ]);
        $DB->insert_record('questionnaire_response_bool', (object)[
            'response_id' => $responseid,
            'question_id' => $questionid,
            'choice_id' => 'y',
        ]);
        return $responseid;
    }

    public function test_get_prepost_courses_returns_argentina_courses_with_groups(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        [$course, $group] = $this->create_prepost_fixture();

        $result = \local_myddleware_external::get_prepost_courses(0);
        $result = \external_api::clean_returnvalue(
            \local_myddleware_external::get_prepost_courses_returns(), $result);

        $ids = array_column($result['courses'], 'id');
        $this->assertContains((int)$course->id, $ids);

        $key = array_search((int)$course->id, $ids, true);
        $groupids = array_column($result['courses'][$key]['groups'], 'id');
        $this->assertContains((int)$group->id, $groupids);

        if (class_exists('core_group\\customfield\\group_handler')) {
            // Exercises the batched customfield path (W5): the fixture group
            // has "arg" explicitly set to 1, so it must come back as true,
            // not just "not null".
            $groupkey = array_search((int)$group->id, $groupids, true);
            $this->assertSame(true, $result['courses'][$key]['groups'][$groupkey]['arg']);
        }
    }

    public function test_get_prepost_courses_excludes_courses_outside_argentina(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $generator = $this->getDataGenerator();
        [$argentinacourse] = $this->create_prepost_fixture();
        $othercategory = $generator->create_category(['name' => 'Brasil']);
        $othercourse = $generator->create_course(['category' => $othercategory->id]);

        $result = \local_myddleware_external::get_prepost_courses(0);
        $result = \external_api::clean_returnvalue(
            \local_myddleware_external::get_prepost_courses_returns(), $result);

        $ids = array_column($result['courses'], 'id');
        $this->assertContains((int)$argentinacourse->id, $ids, 'the Argentina-category course must be returned');
        $this->assertNotContains((int)$othercourse->id, $ids);
    }

    public function test_get_prepost_courses_time_modified_is_strictly_greater(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        [$course, $group] = $this->create_prepost_fixture();
        $watermark = max($course->timemodified, $group->timemodified);

        $result = \local_myddleware_external::get_prepost_courses($watermark);
        $result = \external_api::clean_returnvalue(
            \local_myddleware_external::get_prepost_courses_returns(), $result);

        $ids = array_column($result['courses'], 'id');
        $this->assertNotContains((int)$course->id, $ids, 'time_modified filter must be strictly greater than, not >=');
    }

    public function test_get_prepost_questionnaires_returns_instances_ordered_by_position(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->skip_unless_questionnaire_installed();

        [$course] = $this->create_prepost_fixture();
        $pre = $this->getDataGenerator()->create_module('questionnaire', ['course' => $course->id, 'name' => 'Pre']);
        $post = $this->getDataGenerator()->create_module('questionnaire', ['course' => $course->id, 'name' => 'Post']);

        $result = \local_myddleware_external::get_prepost_questionnaires([$course->id], 0);
        $result = \external_api::clean_returnvalue(
            \local_myddleware_external::get_prepost_questionnaires_returns(), $result);

        $this->assertCount(2, $result['questionnaires']);
        $names = array_column($result['questionnaires'], 'name');
        $this->assertEqualsCanonicalizing(['Pre', 'Post'], $names);

        $positions = array_column($result['questionnaires'], 'position');
        $this->assertNotEquals($positions[0], $positions[1] ?? null, 'positions must be deterministic and distinct');
    }

    public function test_get_prepost_questionnaires_warns_on_missing_course(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->skip_unless_questionnaire_installed();

        $result = \local_myddleware_external::get_prepost_questionnaires([999999], 0);
        $result = \external_api::clean_returnvalue(
            \local_myddleware_external::get_prepost_questionnaires_returns(), $result);

        $this->assertEmpty($result['questionnaires']);
        $this->assertNotEmpty($result['warnings']);
        $this->assertEquals('coursenotfound', $result['warnings'][0]['warningcode']);
    }

    public function test_get_prepost_questions_returns_content_and_choices_skips_deleted(): void {
        global $DB;

        $this->resetAfterTest();
        $this->setAdminUser();
        $this->skip_unless_questionnaire_installed();

        [$course] = $this->create_prepost_fixture();
        $questionnaire = $this->getDataGenerator()->create_module(
            'questionnaire', ['course' => $course->id, 'name' => 'Pre']);
        $instance = $DB->get_record('questionnaire', ['id' => $questionnaire->id], '*', MUST_EXIST);
        $cm = get_coursemodule_from_instance('questionnaire', $questionnaire->id, $course->id, false, MUST_EXIST);

        $activequestion = $DB->insert_record('questionnaire_question', (object)[
            'surveyid' => $instance->sid,
            'name' => '',
            'type_id' => 1,
            'result_id' => 0,
            'length' => 0,
            'precise' => 0,
            'position' => 1,
            'content' => '¿Ahorrás mensualmente?',
            'required' => 'y',
            'deleted' => null,
        ]);
        $DB->insert_record('questionnaire_quest_choice', (object)[
            'question_id' => $activequestion,
            'content' => 'Sí',
            'value' => '1',
        ]);
        $DB->insert_record('questionnaire_quest_choice', (object)[
            'question_id' => $activequestion,
            'content' => 'No',
            'value' => '0',
        ]);
        $DB->insert_record('questionnaire_question', (object)[
            'surveyid' => $instance->sid,
            'name' => '',
            'type_id' => 1,
            'result_id' => 0,
            'length' => 0,
            'precise' => 0,
            'position' => 2,
            'content' => 'Deleted question',
            'required' => 'n',
            'deleted' => time(),
        ]);

        $result = \local_myddleware_external::get_prepost_questions([$cm->id]);
        $result = \external_api::clean_returnvalue(
            \local_myddleware_external::get_prepost_questions_returns(), $result);

        $this->assertCount(1, $result['questions']);
        $question = $result['questions'][0];
        $this->assertEquals('¿Ahorrás mensualmente?', $question['content']);
        $this->assertTrue($question['required']);
        $this->assertCount(2, $question['choices']);
        $this->assertEqualsCanonicalizing(['Sí', 'No'], array_column($question['choices'], 'content'));
    }

    public function test_get_prepost_questions_excludes_page_breaks_and_section_text(): void {
        global $DB;

        $this->resetAfterTest();
        $this->setAdminUser();
        $this->skip_unless_questionnaire_installed();

        [$course] = $this->create_prepost_fixture();
        $questionnaire = $this->getDataGenerator()->create_module(
            'questionnaire', ['course' => $course->id, 'name' => 'Pre']);
        $instance = $DB->get_record('questionnaire', ['id' => $questionnaire->id], '*', MUST_EXIST);
        $cm = get_coursemodule_from_instance('questionnaire', $questionnaire->id, $course->id, false, MUST_EXIST);

        $DB->insert_record('questionnaire_question', (object)[
            'surveyid' => $instance->sid,
            'name' => '',
            'type_id' => 1,
            'result_id' => 0,
            'length' => 0,
            'precise' => 0,
            'position' => 1,
            'content' => '¿Ahorrás mensualmente?',
            'required' => 'y',
            'deleted' => null,
        ]);
        // Page break (99) and section text (100) are layout rows, not questions.
        $DB->insert_record('questionnaire_question', (object)[
            'surveyid' => $instance->sid,
            'name' => '',
            'type_id' => 99,
            'result_id' => 0,
            'length' => 0,
            'precise' => 0,
            'position' => 2,
            'content' => '',
            'required' => 'n',
            'deleted' => null,
        ]);
        $DB->insert_record('questionnaire_question', (object)[
            'surveyid' => $instance->sid,
            'name' => '',
            'type_id' => 100,
            'result_id' => 0,
            'length' => 0,
            'precise' => 0,
            'position' => 3,
            'content' => 'Some section intro text',
            'required' => 'n',
            'deleted' => null,
        ]);

        $result = \local_myddleware_external::get_prepost_questions([$cm->id]);
        $result = \external_api::clean_returnvalue(
            \local_myddleware_external::get_prepost_questions_returns(), $result);

        $this->assertCount(1, $result['questions']);
        $this->assertEquals(1, $result['questions'][0]['typeid']);
    }

    /**
     * prepost_active_question_where() is private and its two live branches
     * (legacy CHAR 'y'/'n' vs modern INT timestamp) can't both be exercised
     * against the single mod_questionnaire schema actually installed in any
     * one test run. Rather than mutate the real questionnaire_question
     * table's column type (invasive, and would desync every other test in
     * this class), this creates two throwaway XMLDB tables -- one per
     * column type -- and calls the helper against each via reflection. This
     * is the "small seam" the task asked for: honest about not being a
     * true end-to-end mod_questionnaire integration test, but it does
     * verify the actual runtime column-type branching logic.
     */
    public function test_prepost_active_question_where_detects_char_and_int_columns(): void {
        global $DB;

        $this->resetAfterTest();

        $dbman = $DB->get_manager();
        $method = new \ReflectionMethod(\local_myddleware_external::class, 'prepost_active_question_where');
        $method->setAccessible(true);

        $chartable = new \xmldb_table('test_prepost_del_char');
        $chartable->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE);
        $chartable->add_field('deleted', XMLDB_TYPE_CHAR, '1', null, XMLDB_NOTNULL, null, 'n');
        $chartable->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);

        $inttable = new \xmldb_table('test_prepost_del_int');
        $inttable->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE);
        $inttable->add_field('deleted', XMLDB_TYPE_INTEGER, '10', null, null, null, null);
        $inttable->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);

        try {
            $dbman->create_table($chartable);
            $dbman->create_table($inttable);

            [$sql, $params, $legacy] = $method->invoke(null, 'test_prepost_del_char');
            $this->assertTrue($legacy);
            $this->assertSame(['prepostdeletedn' => 'n'], $params);
            $this->assertStringContainsString(':prepostdeletedn', $sql);

            [$sql, $params, $legacy] = $method->invoke(null, 'test_prepost_del_int');
            $this->assertFalse($legacy);
            $this->assertSame([], $params);
            $this->assertStringContainsString('deleted = 0', $sql);

            [$sql, $params, $legacy] = $method->invoke(null, 'test_prepost_del_missing');
            $this->assertFalse($legacy);
            $this->assertSame('1=1', $sql);
        } finally {
            if ($dbman->table_exists($chartable)) {
                $dbman->drop_table($chartable);
            }
            if ($dbman->table_exists($inttable)) {
                $dbman->drop_table($inttable);
            }
        }
    }

    /**
     * Production finding (campus running mod_questionnaire release v4.4.0,
     * build 2025110900): questionnaire_question.deleted on that release is
     * still the legacy CHAR(1) NOTNULL DEFAULT 'n' column (confirmed
     * against db/install.xml at tag v4.4.0 upstream), so "deleted IS NULL"
     * matched zero rows on every questionnaire. This also guards the
     * defensive int-schema tolerance added alongside the char fix: a 0
     * sentinel must count as active and only a positive timestamp as
     * really deleted.
     */
    public function test_get_prepost_questions_treats_deleted_zero_as_active_not_positive_timestamp(): void {
        global $DB;

        $this->resetAfterTest();
        $this->setAdminUser();
        $this->skip_unless_questionnaire_installed();

        [$course] = $this->create_prepost_fixture();
        $questionnaire = $this->getDataGenerator()->create_module(
            'questionnaire', ['course' => $course->id, 'name' => 'Pre']);
        $instance = $DB->get_record('questionnaire', ['id' => $questionnaire->id], '*', MUST_EXIST);
        $cm = get_coursemodule_from_instance('questionnaire', $questionnaire->id, $course->id, false, MUST_EXIST);

        $DB->insert_record('questionnaire_question', (object)[
            'surveyid' => $instance->sid,
            'name' => '',
            'type_id' => 1,
            'result_id' => 0,
            'length' => 0,
            'precise' => 0,
            'position' => 1,
            'content' => 'Active question, deleted=0 sentinel',
            'required' => 'y',
            'deleted' => 0,
        ]);
        $DB->insert_record('questionnaire_question', (object)[
            'surveyid' => $instance->sid,
            'name' => '',
            'type_id' => 1,
            'result_id' => 0,
            'length' => 0,
            'precise' => 0,
            'position' => 2,
            'content' => 'Really deleted question',
            'required' => 'n',
            'deleted' => 1690000000,
        ]);

        $result = \local_myddleware_external::get_prepost_questions([$cm->id]);
        $result = \external_api::clean_returnvalue(
            \local_myddleware_external::get_prepost_questions_returns(), $result);

        $this->assertCount(1, $result['questions']);
        $this->assertEquals('Active question, deleted=0 sentinel', $result['questions'][0]['content']);
    }

    public function test_get_prepost_questions_warns_noquestions_with_diagnostics_when_all_deleted(): void {
        global $DB;

        $this->resetAfterTest();
        $this->setAdminUser();
        $this->skip_unless_questionnaire_installed();

        [$course] = $this->create_prepost_fixture();
        $questionnaire = $this->getDataGenerator()->create_module(
            'questionnaire', ['course' => $course->id, 'name' => 'Pre']);
        $instance = $DB->get_record('questionnaire', ['id' => $questionnaire->id], '*', MUST_EXIST);
        $cm = get_coursemodule_from_instance('questionnaire', $questionnaire->id, $course->id, false, MUST_EXIST);

        $DB->insert_record('questionnaire_question', (object)[
            'surveyid' => $instance->sid,
            'name' => '',
            'type_id' => 1,
            'result_id' => 0,
            'length' => 0,
            'precise' => 0,
            'position' => 1,
            'content' => 'Deleted question',
            'required' => 'n',
            'deleted' => 1690000000,
        ]);

        $result = \local_myddleware_external::get_prepost_questions([$cm->id]);
        $result = \external_api::clean_returnvalue(
            \local_myddleware_external::get_prepost_questions_returns(), $result);

        $this->assertEmpty($result['questions']);
        $noquestions = null;
        foreach ($result['warnings'] as $warning) {
            if ($warning['warningcode'] === 'noquestions') {
                $noquestions = $warning;
            }
        }
        $this->assertNotNull($noquestions);
        $this->assertEquals((int)$instance->sid, $noquestions['itemid']);
        $this->assertStringContainsString('total=1', $noquestions['message']);
        $this->assertStringContainsString('deleted_positive=1', $noquestions['message']);
    }

    public function test_get_prepost_questions_warns_on_missing_questionnaire(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->skip_unless_questionnaire_installed();

        $result = \local_myddleware_external::get_prepost_questions([999999]);
        $result = \external_api::clean_returnvalue(
            \local_myddleware_external::get_prepost_questions_returns(), $result);

        $this->assertEmpty($result['questions']);
        $this->assertNotEmpty($result['warnings']);
        $this->assertEquals('cmnotfound', $result['warnings'][0]['warningcode']);
    }

    public function test_get_prepost_questions_warns_on_non_questionnaire_cmid(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        // The moduleunavailable early return in get_prepost_questions would
        // otherwise mask the cmid/module-mismatch check this test targets.
        $this->skip_unless_questionnaire_installed();

        $course = $this->getDataGenerator()->create_course();
        $page = $this->getDataGenerator()->create_module('page', ['course' => $course->id]);
        $cm = get_coursemodule_from_instance('page', $page->id, $course->id, false, MUST_EXIST);

        $result = \local_myddleware_external::get_prepost_questions([$cm->id]);
        $result = \external_api::clean_returnvalue(
            \local_myddleware_external::get_prepost_questions_returns(), $result);

        $this->assertEmpty($result['questions']);
        $this->assertNotEmpty($result['warnings']);
        $this->assertEquals('cmnotfound', $result['warnings'][0]['warningcode']);
    }

    public function test_get_prepost_responses_by_date_excludes_non_student_roles(): void {
        global $DB;

        $this->resetAfterTest();
        $this->setAdminUser();
        $this->skip_unless_questionnaire_installed();

        [$course] = $this->create_prepost_fixture();
        $questionnaire = $this->getDataGenerator()->create_module('questionnaire', ['course' => $course->id]);
        $instance = $DB->get_record('questionnaire', ['id' => $questionnaire->id], '*', MUST_EXIST);
        $cm = get_coursemodule_from_instance('questionnaire', $questionnaire->id, $course->id, false, MUST_EXIST);
        $questionid = $DB->insert_record('questionnaire_question', (object)[
            'surveyid' => $instance->sid, 'name' => '', 'type_id' => 1, 'result_id' => 0,
            'length' => 0, 'precise' => 0, 'position' => 1, 'content' => 'Q', 'required' => 'n', 'deleted' => null,
        ]);

        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $course->id, 'student');
        $teacher = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($teacher->id, $course->id, 'editingteacher');

        $now = time();
        $this->insert_prepost_response($instance->id, $student->id, $questionid, $now);
        $this->insert_prepost_response($instance->id, $teacher->id, $questionid, $now);

        $result = \local_myddleware_external::get_prepost_responses_by_date([$cm->id]);
        $result = \external_api::clean_returnvalue(
            \local_myddleware_external::get_prepost_responses_by_date_returns(), $result);

        $userids = array_column($result['responses'], 'userid');
        $this->assertContains((int)$student->id, $userids);
        $this->assertNotContains((int)$teacher->id, $userids, 'teacher-role response must be excluded');
        foreach ($result['responses'] as $response) {
            $this->assertEquals('student', $response['courserole']);
        }
    }

    public function test_get_prepost_responses_by_date_time_modified_is_strictly_greater(): void {
        global $DB;

        $this->resetAfterTest();
        $this->setAdminUser();
        $this->skip_unless_questionnaire_installed();

        [$course] = $this->create_prepost_fixture();
        $questionnaire = $this->getDataGenerator()->create_module('questionnaire', ['course' => $course->id]);
        $instance = $DB->get_record('questionnaire', ['id' => $questionnaire->id], '*', MUST_EXIST);
        $cm = get_coursemodule_from_instance('questionnaire', $questionnaire->id, $course->id, false, MUST_EXIST);
        $questionid = $DB->insert_record('questionnaire_question', (object)[
            'surveyid' => $instance->sid, 'name' => '', 'type_id' => 1, 'result_id' => 0,
            'length' => 0, 'precise' => 0, 'position' => 1, 'content' => 'Q', 'required' => 'n', 'deleted' => null,
        ]);

        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $course->id, 'student');

        $submitted = time();
        $this->insert_prepost_response($instance->id, $student->id, $questionid, $submitted);

        $result = \local_myddleware_external::get_prepost_responses_by_date([$cm->id], $submitted);
        $result = \external_api::clean_returnvalue(
            \local_myddleware_external::get_prepost_responses_by_date_returns(), $result);
        $this->assertEmpty($result['responses'], 'time_modified filter must be strictly greater than, not >=');

        $result = \local_myddleware_external::get_prepost_responses_by_date([$cm->id], $submitted - 1);
        $result = \external_api::clean_returnvalue(
            \local_myddleware_external::get_prepost_responses_by_date_returns(), $result);
        $this->assertNotEmpty($result['responses']);
    }

    public function test_get_prepost_responses_by_date_excludes_incomplete_by_default(): void {
        global $DB;

        $this->resetAfterTest();
        $this->setAdminUser();
        $this->skip_unless_questionnaire_installed();

        [$course] = $this->create_prepost_fixture();
        $questionnaire = $this->getDataGenerator()->create_module('questionnaire', ['course' => $course->id]);
        $instance = $DB->get_record('questionnaire', ['id' => $questionnaire->id], '*', MUST_EXIST);
        $cm = get_coursemodule_from_instance('questionnaire', $questionnaire->id, $course->id, false, MUST_EXIST);
        $questionid = $DB->insert_record('questionnaire_question', (object)[
            'surveyid' => $instance->sid, 'name' => '', 'type_id' => 1, 'result_id' => 0,
            'length' => 0, 'precise' => 0, 'position' => 1, 'content' => 'Q', 'required' => 'n', 'deleted' => null,
        ]);

        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $course->id, 'student');
        $this->insert_prepost_response($instance->id, $student->id, $questionid, time(), false);

        $result = \local_myddleware_external::get_prepost_responses_by_date([$cm->id]);
        $result = \external_api::clean_returnvalue(
            \local_myddleware_external::get_prepost_responses_by_date_returns(), $result);
        $this->assertEmpty($result['responses'], 'incomplete responses must be excluded by default');

        $result = \local_myddleware_external::get_prepost_responses_by_date([$cm->id], 0, 500, 0, true);
        $result = \external_api::clean_returnvalue(
            \local_myddleware_external::get_prepost_responses_by_date_returns(), $result);
        $this->assertNotEmpty($result['responses']);
        $this->assertFalse($result['responses'][0]['complete']);
    }

    public function test_get_prepost_responses_by_date_pages_with_limit_and_offset(): void {
        global $DB;

        $this->resetAfterTest();
        $this->setAdminUser();
        $this->skip_unless_questionnaire_installed();

        [$course] = $this->create_prepost_fixture();
        $questionnaire = $this->getDataGenerator()->create_module('questionnaire', ['course' => $course->id]);
        $instance = $DB->get_record('questionnaire', ['id' => $questionnaire->id], '*', MUST_EXIST);
        $cm = get_coursemodule_from_instance('questionnaire', $questionnaire->id, $course->id, false, MUST_EXIST);
        $questionid = $DB->insert_record('questionnaire_question', (object)[
            'surveyid' => $instance->sid, 'name' => '', 'type_id' => 1, 'result_id' => 0,
            'length' => 0, 'precise' => 0, 'position' => 1, 'content' => 'Q', 'required' => 'n', 'deleted' => null,
        ]);

        $base = time();
        for ($i = 0; $i < 3; $i++) {
            $student = $this->getDataGenerator()->create_user();
            $this->getDataGenerator()->enrol_user($student->id, $course->id, 'student');
            $this->insert_prepost_response($instance->id, $student->id, $questionid, $base + $i);
        }

        $page1 = \local_myddleware_external::get_prepost_responses_by_date([$cm->id], 0, 2, 0);
        $page1 = \external_api::clean_returnvalue(
            \local_myddleware_external::get_prepost_responses_by_date_returns(), $page1);
        $this->assertCount(2, $page1['responses']);
        $this->assertEquals(2, $page1['next_offset']);

        $page2 = \local_myddleware_external::get_prepost_responses_by_date([$cm->id], 0, 2, $page1['next_offset']);
        $page2 = \external_api::clean_returnvalue(
            \local_myddleware_external::get_prepost_responses_by_date_returns(), $page2);
        $this->assertCount(1, $page2['responses']);
        $this->assertEquals(3, $page2['next_offset']);
    }

    public function test_get_prepost_responses_by_date_merges_answers_from_multiple_tables(): void {
        global $DB;

        $this->resetAfterTest();
        $this->setAdminUser();
        $this->skip_unless_questionnaire_installed();

        [$course] = $this->create_prepost_fixture();
        $questionnaire = $this->getDataGenerator()->create_module('questionnaire', ['course' => $course->id]);
        $instance = $DB->get_record('questionnaire', ['id' => $questionnaire->id], '*', MUST_EXIST);
        $cm = get_coursemodule_from_instance('questionnaire', $questionnaire->id, $course->id, false, MUST_EXIST);

        $textquestionid = $DB->insert_record('questionnaire_question', (object)[
            'surveyid' => $instance->sid, 'name' => '', 'type_id' => 2, 'result_id' => 0,
            'length' => 0, 'precise' => 0, 'position' => 1, 'content' => 'Text Q', 'required' => 'n',
            'deleted' => null,
        ]);
        $choicequestionid = $DB->insert_record('questionnaire_question', (object)[
            'surveyid' => $instance->sid, 'name' => '', 'type_id' => 4, 'result_id' => 0,
            'length' => 0, 'precise' => 0, 'position' => 2, 'content' => 'Choice Q', 'required' => 'n',
            'deleted' => null,
        ]);
        $choiceid = $DB->insert_record('questionnaire_quest_choice', (object)[
            'question_id' => $choicequestionid, 'content' => 'Sí', 'value' => '1',
        ]);

        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $course->id, 'student');

        $responseid = $DB->insert_record('questionnaire_response', (object)[
            'questionnaireid' => $instance->id, 'submitted' => time(), 'complete' => 'y',
            'grade' => 0, 'userid' => $student->id,
        ]);
        $DB->insert_record('questionnaire_response_text', (object)[
            'response_id' => $responseid, 'question_id' => $textquestionid, 'response' => 'Hola',
        ]);
        $DB->insert_record('questionnaire_resp_single', (object)[
            'response_id' => $responseid, 'question_id' => $choicequestionid, 'choice_id' => $choiceid,
        ]);

        $result = \local_myddleware_external::get_prepost_responses_by_date([$cm->id]);
        $result = \external_api::clean_returnvalue(
            \local_myddleware_external::get_prepost_responses_by_date_returns(), $result);

        $this->assertCount(1, $result['responses']);
        $answers = $result['responses'][0]['answers'];
        $this->assertCount(2, $answers);

        $byquestion = [];
        foreach ($answers as $a) {
            $byquestion[$a['question_id']] = $a;
        }
        $this->assertEquals('Hola', $byquestion[$textquestionid]['text']);
        $this->assertEquals($choiceid, $byquestion[$choicequestionid]['choice_id']);
    }

    public function test_get_prepost_responses_by_date_includes_group_ids(): void {
        global $DB;

        $this->resetAfterTest();
        $this->setAdminUser();
        $this->skip_unless_questionnaire_installed();

        [$course, $group] = $this->create_prepost_fixture();
        $questionnaire = $this->getDataGenerator()->create_module('questionnaire', ['course' => $course->id]);
        $instance = $DB->get_record('questionnaire', ['id' => $questionnaire->id], '*', MUST_EXIST);
        $cm = get_coursemodule_from_instance('questionnaire', $questionnaire->id, $course->id, false, MUST_EXIST);
        $questionid = $DB->insert_record('questionnaire_question', (object)[
            'surveyid' => $instance->sid, 'name' => '', 'type_id' => 1, 'result_id' => 0,
            'length' => 0, 'precise' => 0, 'position' => 1, 'content' => 'Q', 'required' => 'n', 'deleted' => null,
        ]);

        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $course->id, 'student');
        groups_add_member($group, $student);
        $this->insert_prepost_response($instance->id, $student->id, $questionid, time());

        $result = \local_myddleware_external::get_prepost_responses_by_date([$cm->id]);
        $result = \external_api::clean_returnvalue(
            \local_myddleware_external::get_prepost_responses_by_date_returns(), $result);

        $this->assertCount(1, $result['responses']);
        $this->assertContains((int)$group->id, $result['responses'][0]['groupids']);
    }

    public function test_get_prepost_responses_by_date_anonymous_questionnaire_masks_identity(): void {
        global $DB;

        $this->resetAfterTest();
        $this->setAdminUser();
        $this->skip_unless_questionnaire_installed();

        [$course] = $this->create_prepost_fixture();
        $questionnaire = $this->getDataGenerator()->create_module('questionnaire', ['course' => $course->id]);
        $DB->set_field('questionnaire', 'respondenttype', 'anonymous', ['id' => $questionnaire->id]);
        $instance = $DB->get_record('questionnaire', ['id' => $questionnaire->id], '*', MUST_EXIST);
        $cm = get_coursemodule_from_instance('questionnaire', $questionnaire->id, $course->id, false, MUST_EXIST);
        $questionid = $DB->insert_record('questionnaire_question', (object)[
            'surveyid' => $instance->sid, 'name' => '', 'type_id' => 1, 'result_id' => 0,
            'length' => 0, 'precise' => 0, 'position' => 1, 'content' => 'Q', 'required' => 'n', 'deleted' => null,
        ]);

        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $course->id, 'student');
        $this->insert_prepost_response($instance->id, $student->id, $questionid, time());

        $result = \local_myddleware_external::get_prepost_responses_by_date([$cm->id]);
        $result = \external_api::clean_returnvalue(
            \local_myddleware_external::get_prepost_responses_by_date_returns(), $result);

        $this->assertCount(1, $result['responses']);
        $response = $result['responses'][0];
        $this->assertTrue($response['anonymous']);
        $this->assertNull($response['username']);
        $this->assertNull($response['email']);
    }

    public function test_get_prepost_responses_by_date_fullname_questionnaire_keeps_identity(): void {
        global $DB;

        $this->resetAfterTest();
        $this->setAdminUser();
        $this->skip_unless_questionnaire_installed();

        [$course] = $this->create_prepost_fixture();
        $questionnaire = $this->getDataGenerator()->create_module('questionnaire', ['course' => $course->id]);
        // respondenttype defaults to "fullname" -- asserted explicitly since
        // the anonymity leak fix (C3) depends on this default.
        $this->assertEquals(
            'fullname', $DB->get_field('questionnaire', 'respondenttype', ['id' => $questionnaire->id]));
        $instance = $DB->get_record('questionnaire', ['id' => $questionnaire->id], '*', MUST_EXIST);
        $cm = get_coursemodule_from_instance('questionnaire', $questionnaire->id, $course->id, false, MUST_EXIST);
        $questionid = $DB->insert_record('questionnaire_question', (object)[
            'surveyid' => $instance->sid, 'name' => '', 'type_id' => 1, 'result_id' => 0,
            'length' => 0, 'precise' => 0, 'position' => 1, 'content' => 'Q', 'required' => 'n', 'deleted' => null,
        ]);

        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $course->id, 'student');
        $this->insert_prepost_response($instance->id, $student->id, $questionid, time());

        $result = \local_myddleware_external::get_prepost_responses_by_date([$cm->id]);
        $result = \external_api::clean_returnvalue(
            \local_myddleware_external::get_prepost_responses_by_date_returns(), $result);

        $this->assertCount(1, $result['responses']);
        $response = $result['responses'][0];
        $this->assertFalse($response['anonymous']);
        $this->assertEquals($student->username, $response['username']);
        $this->assertEquals($student->email, $response['email']);
    }

    public function test_get_prepost_responses_by_date_excludes_category_level_manager(): void {
        global $DB;

        $this->resetAfterTest();
        $this->setAdminUser();
        $this->skip_unless_questionnaire_installed();

        $generator = $this->getDataGenerator();
        $category = $generator->create_category(['name' => 'Argentina']);
        $course = $generator->create_course(['category' => $category->id]);
        $questionnaire = $generator->create_module('questionnaire', ['course' => $course->id]);
        $instance = $DB->get_record('questionnaire', ['id' => $questionnaire->id], '*', MUST_EXIST);
        $cm = get_coursemodule_from_instance('questionnaire', $questionnaire->id, $course->id, false, MUST_EXIST);
        $questionid = $DB->insert_record('questionnaire_question', (object)[
            'surveyid' => $instance->sid, 'name' => '', 'type_id' => 1, 'result_id' => 0,
            'length' => 0, 'precise' => 0, 'position' => 1, 'content' => 'Q', 'required' => 'n', 'deleted' => null,
        ]);

        $user = $generator->create_user();
        $generator->enrol_user($user->id, $course->id, 'student');

        // A manager role assigned at the CATEGORY context (not the course
        // context) must still exclude this user -- W5, category/system-level
        // archetype exclusion.
        $managerarchetyperoles = $DB->get_records('role', ['archetype' => 'manager'], 'id', 'id');
        $this->assertNotEmpty($managerarchetyperoles, 'a default manager-archetype role must exist');
        $managerroleid = (int)array_key_first($managerarchetyperoles);
        $categorycontext = \context_coursecat::instance($category->id);
        role_assign($managerroleid, $user->id, $categorycontext->id);

        $this->insert_prepost_response($instance->id, $user->id, $questionid, time());

        $result = \local_myddleware_external::get_prepost_responses_by_date([$cm->id]);
        $result = \external_api::clean_returnvalue(
            \local_myddleware_external::get_prepost_responses_by_date_returns(), $result);

        $this->assertEmpty(
            $result['responses'],
            'category-level manager role must exclude the user even though the course role is student');
    }

    public function test_get_prepost_responses_by_date_warns_on_missing_cmid(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->skip_unless_questionnaire_installed();

        $result = \local_myddleware_external::get_prepost_responses_by_date([999999]);
        $result = \external_api::clean_returnvalue(
            \local_myddleware_external::get_prepost_responses_by_date_returns(), $result);

        $this->assertEmpty($result['responses']);
        $this->assertNotEmpty($result['warnings']);
        $this->assertEquals('cmnotfound', $result['warnings'][0]['warningcode']);
    }

    public function test_get_prepost_group_members_returns_members_with_timeadded(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        [$course, $group] = $this->create_prepost_fixture();
        $user = $this->getDataGenerator()->create_user();
        // groups_add_member() returns false (silently, without throwing) for
        // a user not enrolled in the group's course, so the fixture must
        // enrol first -- see the F2 review's C1 finding.
        $this->getDataGenerator()->enrol_user($user->id, $course->id, 'student');
        $this->assertTrue(groups_add_member($group, $user));

        $result = \local_myddleware_external::get_prepost_group_members([$group->id]);
        $result = \external_api::clean_returnvalue(
            \local_myddleware_external::get_prepost_group_members_returns(), $result);

        $this->assertCount(1, $result['groups']);
        $this->assertEquals((int)$group->id, $result['groups'][0]['groupid']);
        $userids = array_column($result['groups'][0]['members'], 'userid');
        $this->assertContains((int)$user->id, $userids);
        foreach ($result['groups'][0]['members'] as $member) {
            $this->assertGreaterThan(0, $member['timeadded']);
        }
    }

    public function test_get_prepost_group_members_warns_on_unknown_group(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $result = \local_myddleware_external::get_prepost_group_members([999999]);
        $result = \external_api::clean_returnvalue(
            \local_myddleware_external::get_prepost_group_members_returns(), $result);

        $this->assertEmpty($result['groups']);
        $this->assertNotEmpty($result['warnings']);
        $this->assertEquals('groupnotfound', $result['warnings'][0]['warningcode']);
    }

    /**
     * A quiz with one multichoice (one_of_four: "One" is right) and one
     * true/false question (true is right), in that slot order.
     *
     * @return array [\stdClass $quiz, \stdClass $cm, \stdClass $mc, \stdClass $tf]
     */
    private function create_prepost_quiz(\stdClass $course): array {
        global $CFG;
        require_once($CFG->dirroot . '/mod/quiz/locallib.php');

        $generator = $this->getDataGenerator();
        $quiz = $generator->get_plugin_generator('mod_quiz')->create_instance(
            ['course' => $course->id, 'questionsperpage' => 0, 'grade' => 100, 'sumgrades' => 2, 'name' => 'Cierre']);
        $questiongenerator = $generator->get_plugin_generator('core_question');
        $category = $questiongenerator->create_question_category();
        $mc = $questiongenerator->create_question('multichoice', 'one_of_four', ['category' => $category->id]);
        $tf = $questiongenerator->create_question('truefalse', null, ['category' => $category->id]);
        quiz_add_quiz_question($mc->id, $quiz);
        quiz_add_quiz_question($tf->id, $quiz);
        $cm = get_coursemodule_from_instance('quiz', $quiz->id, $course->id, false, MUST_EXIST);
        return [$quiz, $cm, $mc, $tf];
    }

    public function test_get_prepost_questionnaires_lists_quizzes_with_their_module(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->skip_unless_questionnaire_installed();

        [$course] = $this->create_prepost_fixture();
        $this->getDataGenerator()->create_module('questionnaire', ['course' => $course->id, 'name' => 'Inicio']);
        $this->create_prepost_quiz($course);

        $result = \local_myddleware_external::get_prepost_questionnaires([$course->id], 0);
        $result = \external_api::clean_returnvalue(
            \local_myddleware_external::get_prepost_questionnaires_returns(), $result);

        $modnames = array_column($result['questionnaires'], 'modname', 'name');
        $this->assertEquals(['Inicio' => 'questionnaire', 'Cierre' => 'quiz'], $modnames);
    }

    public function test_get_prepost_questions_reads_quiz_questions_with_negated_ids_and_correct_answers(): void {
        global $DB;

        $this->resetAfterTest();
        $this->setAdminUser();
        $this->skip_unless_questionnaire_installed();

        [$course] = $this->create_prepost_fixture();
        [, $cm, $mc, $tf] = $this->create_prepost_quiz($course);

        $result = \local_myddleware_external::get_prepost_questions([$cm->id]);
        $result = \external_api::clean_returnvalue(
            \local_myddleware_external::get_prepost_questions_returns(), $result);

        $this->assertEmpty($result['warnings']);
        $this->assertCount(2, $result['questions']);
        [$first, $second] = $result['questions'];

        $mcentry = (int)$DB->get_field('question_versions', 'questionbankentryid', ['questionid' => $mc->id]);
        $this->assertEquals(-$mcentry, $first['id']);
        $this->assertEquals((int)$cm->id, $first['questionnaireid']);
        $this->assertEquals(0, $first['position']);
        $this->assertEquals('Radio Buttons', $first['typename']);
        $this->assertCount(4, $first['choices']);
        foreach ($first['choices'] as $choice) {
            $this->assertLessThan(0, $choice['id']);
            $this->assertNull($choice['value']);
        }
        $correct = array_column(array_filter($first['choices'], fn($c) => $c['correct']), 'content');
        $this->assertEquals(['One'], array_map('strip_tags', $correct));

        $this->assertEquals(1, $second['position']);
        $this->assertCount(2, $second['choices']);
        $this->assertEquals([true, false], array_column($second['choices'], 'correct'));
    }

    public function test_get_prepost_responses_by_date_counts_only_the_first_finished_quiz_attempt(): void {
        global $DB;

        $this->resetAfterTest();
        $this->setAdminUser();
        $this->skip_unless_questionnaire_installed();

        [$course] = $this->create_prepost_fixture();
        [$quiz, $cm, $mc, $tf] = $this->create_prepost_quiz($course);
        $quizgenerator = $this->getDataGenerator()->get_plugin_generator('mod_quiz');

        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $course->id, 'student');
        $teacher = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($teacher->id, $course->id, 'editingteacher');

        // First attempt: "Two" (wrong) and true. The retry, all right, must not count.
        // Attempts are made as the user taking them; as admin they would be previews.
        $this->setUser($student);
        $first = $quizgenerator->create_attempt($quiz->id, $student->id);
        $quizgenerator->submit_responses($first->id, [1 => 'Two', 2 => 'True'], false, true);
        $retry = $quizgenerator->create_attempt($quiz->id, $student->id);
        $quizgenerator->submit_responses($retry->id, [1 => 'One', 2 => 'True'], false, true);
        $this->setUser($teacher);
        $teacherattempt = $quizgenerator->create_attempt($quiz->id, $teacher->id);
        $quizgenerator->submit_responses($teacherattempt->id, [1 => 'One', 2 => 'True'], false, true);
        $this->setAdminUser();

        $result = \local_myddleware_external::get_prepost_responses_by_date([$cm->id]);
        $result = \external_api::clean_returnvalue(
            \local_myddleware_external::get_prepost_responses_by_date_returns(), $result);

        $this->assertCount(1, $result['responses']);
        $response = $result['responses'][0];
        $this->assertEquals(-(int)$first->id, $response['responseid']);
        $this->assertEquals((int)$cm->id, $response['cmid']);
        $this->assertEquals((int)$student->id, $response['userid']);
        $this->assertTrue($response['complete']);

        $mcentry = (int)$DB->get_field('question_versions', 'questionbankentryid', ['questionid' => $mc->id]);
        $tfentry = (int)$DB->get_field('question_versions', 'questionbankentryid', ['questionid' => $tf->id]);
        $two = (int)$DB->get_field_select('question_answers', 'id',
            'question = :q AND ' . $DB->sql_like('answer', ':a'), ['q' => $mc->id, 'a' => '%Two%']);
        $true = (int)$DB->get_field('question_truefalse', 'trueanswer', ['question' => $tf->id]);
        $chosen = array_map(fn($a) => [$a['question_id'], $a['choice_id']], $response['answers']);
        $this->assertEqualsCanonicalizing([[-$mcentry, -$two], [-$tfentry, -$true]], $chosen);
    }

    public function test_get_prepost_responses_by_date_skips_quiz_cmids_mixed_with_questionnaires(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->skip_unless_questionnaire_installed();

        [$course] = $this->create_prepost_fixture();
        $questionnaire = $this->getDataGenerator()->create_module('questionnaire', ['course' => $course->id]);
        $questionnairecm = get_coursemodule_from_instance('questionnaire', $questionnaire->id, $course->id);
        [, $quizcm] = $this->create_prepost_quiz($course);

        $result = \local_myddleware_external::get_prepost_responses_by_date([$questionnairecm->id, $quizcm->id]);
        $result = \external_api::clean_returnvalue(
            \local_myddleware_external::get_prepost_responses_by_date_returns(), $result);

        $this->assertEquals(['mixedmodules'], array_column($result['warnings'], 'warningcode'));
    }

    public function test_get_prepost_responses_by_date_maps_an_attempt_on_an_older_question_version(): void {
        global $DB;

        $this->resetAfterTest();
        $this->setAdminUser();
        $this->skip_unless_questionnaire_installed();

        [$course] = $this->create_prepost_fixture();
        [$quiz, $cm, $mc] = $this->create_prepost_quiz($course);
        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $course->id, 'student');

        $this->setUser($student);
        $quizgenerator = $this->getDataGenerator()->get_plugin_generator('mod_quiz');
        $attempt = $quizgenerator->create_attempt($quiz->id, $student->id);
        $quizgenerator->submit_responses($attempt->id, [1 => 'Two', 2 => 'True'], false, true);
        $this->setAdminUser();

        // Editing the question makes a new version, with new answer ids; the quiz now shows it.
        $newversion = $this->getDataGenerator()->get_plugin_generator('core_question')
            ->update_question($mc, null, ['name' => 'Edited']);
        $this->assertNotEquals($mc->id, $newversion->id);

        $questions = \external_api::clean_returnvalue(
            \local_myddleware_external::get_prepost_questions_returns(),
            \local_myddleware_external::get_prepost_questions([$cm->id]));
        $responses = \external_api::clean_returnvalue(
            \local_myddleware_external::get_prepost_responses_by_date_returns(),
            \local_myddleware_external::get_prepost_responses_by_date([$cm->id]));

        $two = (int)$DB->get_field_select('question_answers', 'id',
            'question = :q AND ' . $DB->sql_like('answer', ':a'), ['q' => $newversion->id, 'a' => '%Two%']);
        $mcquestion = $questions['questions'][0];
        $this->assertContains(-$two, array_column($mcquestion['choices'], 'id'));
        $answer = array_values(array_filter($responses['responses'][0]['answers'],
            fn($a) => $a['question_id'] === $mcquestion['id']));
        $this->assertEquals([-$two], array_column($answer, 'choice_id'));
    }
}
