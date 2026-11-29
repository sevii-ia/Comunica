<?php

namespace local_incidencias;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../lib.php');
require_once(__DIR__ . '/../profesor/queries.php');

/**
 * Tests for course-only authorization and incident lifecycle boundaries.
 */
final class lifecycle_test extends \advanced_testcase {

    public function test_allowed_transitions_are_explicit(): void {
        $this->assertTrue(local_incidencias_validate_transition('abierta', 'en_proceso'));
        $this->assertTrue(local_incidencias_validate_transition('abierta', 'resuelta'));
        $this->assertTrue(local_incidencias_validate_transition('en_proceso', 'abierta'));
        $this->assertTrue(local_incidencias_validate_transition('en_proceso', 'resuelta'));
        $this->assertTrue(local_incidencias_validate_transition('resuelta', 'en_proceso'));
        $this->assertFalse(local_incidencias_validate_transition('resuelta', 'abierta'));
        $this->assertFalse(local_incidencias_validate_transition('abierta', 'deleted'));
        $this->assertFalse(local_incidencias_validate_transition('unknown', 'resuelta'));
        $this->assertFalse(local_incidencias_update_lifecycle_record('local_incidencias', 1, 'abierta', 'invalid', 1));
    }

    public function test_conditional_lifecycle_update_rejects_stale_state(): void {
        global $DB;

        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $actor = $generator->create_user();
        $incidentid = $DB->insert_record('local_incidencias', (object)[
            'cursoid' => $course->id,
            'incidencias' => 'Concurrent incident',
            'gravedad' => 'leve',
            'estado' => 'abierta',
            'timecreated' => time(),
        ]);

        $this->assertTrue(local_incidencias_update_lifecycle_record(
            'local_incidencias', $incidentid, 'abierta', 'en_proceso', $actor->id
        ));
        $this->assertFalse(local_incidencias_update_lifecycle_record(
            'local_incidencias', $incidentid, 'abierta', 'resuelta', $actor->id
        ));
        $incident = $DB->get_record('local_incidencias', ['id' => $incidentid], '*', MUST_EXIST);
        $this->assertSame('en_proceso', $incident->estado);
        $this->assertSame((int)$actor->id, (int)$incident->modifiedby);
        $this->assertNull($incident->timeresolved);

        $navilensid = $DB->insert_record('local_incidencias_navilens', (object)[
            'ubicacion' => 'NAV-STALE-01',
            'motivo' => 'Afectado',
            'causa' => 'Prueba',
            'timecreated' => time(),
            'estado' => 'abierta',
        ]);
        $this->assertTrue(local_incidencias_update_lifecycle_record(
            'local_incidencias_navilens', $navilensid, 'abierta', 'resuelta', $actor->id
        ));
        $this->assertFalse(local_incidencias_update_lifecycle_record(
            'local_incidencias_navilens', $navilensid, 'abierta', 'en_proceso', $actor->id
        ));
    }

    public function test_student_course_scope_requires_active_student_relationship(): void {
        global $DB;

        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $student = $generator->create_user();
        $studentrole = $DB->get_record('role', ['shortname' => 'student'], '*', MUST_EXIST);
        $generator->enrol_user($student->id, $course->id, $studentrole->id);

        $this->assertContains($course->id, local_incidencias_get_student_course_ids($student->id));
        $this->setUser($student);
        local_incidencias_require_student();
        $this->assertTrue(true);
    }

    public function test_student_without_active_course_is_rejected(): void {
        $this->resetAfterTest();
        $student = $this->getDataGenerator()->create_user();
        $this->setUser($student);

        $this->expectException(\moodle_exception::class);
        local_incidencias_require_student();
    }

    public function test_detail_access_is_course_scoped(): void {
        global $DB;

        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $teacher = $generator->create_user();
        $role = $DB->get_record('role', ['shortname' => 'teacher'], '*', MUST_EXIST);
        role_assign($role->id, $teacher->id, \context_course::instance($course->id)->id);
        $this->setUser($teacher);

        local_incidencias_require_detail_access($course->id);
        $this->assertTrue(true);
    }

    public function test_teacher_queries_are_limited_to_capable_courses(): void {
        global $DB, $USER;

        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $coursea = $generator->create_course();
        $courseb = $generator->create_course();
        $teacher = $generator->create_user();
        $role = $DB->get_record('role', ['shortname' => 'teacher'], '*', MUST_EXIST);
        role_assign($role->id, $teacher->id, \context_course::instance($coursea->id)->id);

        $incidenta = $DB->insert_record('local_incidencias', (object)[
            'cursoid' => $coursea->id,
            'incidencias' => 'Course A',
            'gravedad' => 'leve',
            'estado' => 'abierta',
            'timecreated' => time(),
        ]);
        $incidentb = $DB->insert_record('local_incidencias', (object)[
            'cursoid' => $courseb->id,
            'incidencias' => 'Course B',
            'gravedad' => 'leve',
            'estado' => 'abierta',
            'timecreated' => time(),
        ]);

        $this->setUser($teacher);
        $visible = local_incidencias_get_incidences(
            $USER,
            false,
            0,
            '',
            ['rojo' => ['bd' => 'grave'], 'amarillo' => ['bd' => 'moderada'], 'verde' => ['bd' => 'leve']]
        );
        $visibleids = array_map(static function($record) { return (int)$record->id; }, $visible);
        $this->assertContains((int)$incidenta, $visibleids);
        $this->assertNotContains((int)$incidentb, $visibleids);
    }

    public function test_non_teacher_cannot_use_teacher_course_gate(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_user();
        $this->setUser($student);

        $this->expectException(\moodle_exception::class);
        local_incidencias_require_detail_access($course->id);
    }

    public function test_plain_detail_values_are_escaped(): void {
        $payload = '<script>alert(1)</script><img src=x onerror=alert(1)>';
        $escaped = local_incidencias_escape_plain($payload);
        $this->assertStringNotContainsString('<script>', $escaped);
        $this->assertStringNotContainsString('<img', $escaped);
        $this->assertStringContainsString('&lt;script&gt;', $escaped);
    }

    public function test_unassigned_navilens_is_admin_only(): void {
        global $DB, $USER;

        $this->resetAfterTest();
        $this->setAdminUser();
        $id = $DB->insert_record('local_incidencias_navilens', (object)[
            'ubicacion' => 'NAV-TEST-01',
            'motivo' => 'Afectado',
            'causa' => 'Prueba',
            'texto' => 'Reporte anónimo de prueba',
            'timecreated' => time(),
            'estado' => 'abierta',
        ]);

        $visible = array_values(array_filter(
            local_incidencias_get_navilens($USER, true),
            static function($record) use ($id) { return (int)$record->id === (int)$id; }
        ));
        $this->assertCount(1, $visible);
        $this->assertNull($visible[0]->cursoid);
        local_incidencias_require_navilens_access($visible[0], true);
    }

    public function test_assigned_navilens_requires_course_capability_only(): void {
        global $DB, $USER;

        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $teacher = $generator->create_user();
        $role = $DB->get_record('role', ['shortname' => 'teacher'], '*', MUST_EXIST);
        role_assign($role->id, $teacher->id, \context_course::instance($course->id)->id);
        $id = $DB->insert_record('local_incidencias_navilens', (object)[
            'ubicacion' => 'NAV-COURSE-01',
            'motivo' => 'Testigo',
            'causa' => 'Prueba',
            'timecreated' => time(),
            'estado' => 'abierta',
            'cursoid' => $course->id,
        ]);

        $this->setUser($teacher);
        $visible = local_incidencias_get_navilens($USER, false);
        $this->assertCount(1, array_filter($visible, static function($record) use ($id) {
            return (int)$record->id === (int)$id;
        }));
        local_incidencias_require_navilens_access(
            $DB->get_record('local_incidencias_navilens', ['id' => $id], '*', MUST_EXIST),
            false
        );
    }

    public function test_only_site_admin_can_use_delete_access_gate(): void {
        global $USER;

        $this->resetAfterTest();
        $generator = $this->getDataGenerator();

        $this->setAdminUser();
        local_incidencias_require_delete_access();
        $this->assertTrue(is_siteadmin($USER->id));

        $teacher = $generator->create_user();
        $this->setUser($teacher);
        try {
            local_incidencias_require_delete_access();
            $this->fail('A normal teacher must not pass the delete access gate.');
        } catch (\moodle_exception $exception) {
            $this->assertInstanceOf(\moodle_exception::class, $exception);
        }

        $student = $generator->create_user();
        $this->setUser($student);
        try {
            local_incidencias_require_delete_access();
            $this->fail('A student must not pass the delete access gate.');
        } catch (\moodle_exception $exception) {
            $this->assertInstanceOf(\moodle_exception::class, $exception);
        }
    }

    public function test_dashboard_incidence_preview_has_total_and_limit(): void {
        global $DB, $USER;

        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $teacher = $generator->create_user();
        $role = $DB->get_record('role', ['shortname' => 'teacher'], '*', MUST_EXIST);
        role_assign($role->id, $teacher->id, \context_course::instance($course->id)->id);
        $now = time();
        for ($index = 0; $index < 7; $index++) {
            $DB->insert_record('local_incidencias', (object)[
                'cursoid' => $course->id,
                'incidencias' => 'Preview ' . $index,
                'gravedad' => 'leve',
                'estado' => 'abierta',
                'timecreated' => $now - $index,
            ]);
        }

        $this->setUser($teacher);
        $colores = [
            'rojo' => ['bd' => 'grave'],
            'amarillo' => ['bd' => 'moderada'],
            'verde' => ['bd' => 'leve'],
        ];
        $this->assertSame(7, local_incidencias_count_incidences(
            $USER, false, $course->id, '', $colores
        ));
        $preview = local_incidencias_get_paginated_incidences(
            $USER, false, $course->id, '', $colores, 5
        );
        $this->assertCount(5, $preview);
        $this->assertGreaterThanOrEqual($preview[0]->timecreated, $preview[1]->timecreated);
    }

    public function test_weekly_student_preview_is_limited_and_latest_first(): void {
        global $DB, $USER;

        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $teacher = $generator->create_user();
        $role = $DB->get_record('role', ['shortname' => 'teacher'], '*', MUST_EXIST);
        role_assign($role->id, $teacher->id, \context_course::instance($course->id)->id);
        $now = time();
        for ($index = 0; $index < 6; $index++) {
            $student = $generator->create_user([
                'firstname' => 'Student',
                'lastname' => (string)$index,
            ]);
            $DB->insert_record('local_incidencias', (object)[
                'cursoid' => $course->id,
                'incidencias' => 'Weekly ' . $index,
                'gravedad' => $index === 0 ? 'grave' : 'leve',
                'estado' => 'abierta',
                'alumnoasociado' => $student->id,
                'timecreated' => $now - $index,
            ]);
        }

        $this->setUser($teacher);
        $colores = [
            'rojo' => ['bd' => 'grave'],
            'amarillo' => ['bd' => 'moderada'],
            'verde' => ['bd' => 'leve'],
        ];
        $this->assertSame(6, local_incidencias_count_weekly_students(
            $USER, false, $course->id, '', $colores
        ));
        $preview = local_incidencias_get_weekly_students(
            $USER, false, $course->id, '', $colores, 5
        );
        $this->assertCount(5, $preview);
        $this->assertGreaterThanOrEqual($preview[0]->latestactivity, $preview[1]->latestactivity);
    }
}
