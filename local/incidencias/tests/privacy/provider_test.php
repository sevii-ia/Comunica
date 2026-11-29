<?php

namespace local_incidencias\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;

defined('MOODLE_INTERNAL') || die();

/**
 * Privacy provider tests for local_incidencias.
 */
final class provider_test extends \core_privacy\tests\provider_testcase {

    /**
     * Test metadata describes both database tables and the speech service.
     */
    public function test_get_metadata(): void {
        $collection = provider::get_metadata(new collection('local_incidencias'));
        $types = $collection->get_collection();

        $this->assertCount(3, $types);
        $this->assertEquals('local_incidencias', $types[0]->get_name());
        $this->assertArrayHasKey('alumnocreaincidencia', $types[0]->get_privacy_fields());
        $this->assertArrayHasKey('modifiedby', $types[0]->get_privacy_fields());
        $this->assertEquals('local_incidencias_navilens', $types[1]->get_name());
        $this->assertArrayHasKey('managedby', $types[1]->get_privacy_fields());
        $this->assertEquals('speech_service', $types[2]->get_name());
    }

    /**
     * Test course scoping, direct user discovery and minimally destructive deletion.
     */
    public function test_course_scope_and_user_deletion(): void {
        global $DB;

        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course1 = $generator->create_course();
        $course2 = $generator->create_course();
        $student = $generator->create_user();
        $teacher = $generator->create_user();
        $other = $generator->create_user();

        $id1 = $DB->insert_record('local_incidencias', (object)[
            'cursoid' => $course1->id,
            'incidencias' => 'Shared incident',
            'gravedad' => 'leve',
            'estado' => 'abierta',
            'alumnocreaincidencia' => $student->id,
            'profesorcreaincidencia' => $teacher->id,
            'alumnoasociado' => $other->id,
            'timecreated' => time(),
        ]);
        $id2 = $DB->insert_record('local_incidencias', (object)[
            'cursoid' => $course2->id,
            'incidencias' => 'Other course incident',
            'gravedad' => 'leve',
            'estado' => 'abierta',
            'alumnocreaincidencia' => $student->id,
            'profesorcreaincidencia' => null,
            'alumnoasociado' => $student->id,
            'timecreated' => time(),
        ]);

        $contexts = provider::get_contexts_for_userid($student->id);
        $this->assertEqualsCanonicalizing(
            [
                \context_course::instance($course1->id)->id,
                \context_course::instance($course2->id)->id,
            ],
            $contexts->get_contextids()
        );

        $userlist = new userlist(\context_course::instance($course1->id), 'local_incidencias');
        provider::get_users_in_context($userlist);
        $this->assertEqualsCanonicalizing([$student->id, $teacher->id, $other->id], $userlist->get_userids());

        $approved = new approved_contextlist(
            $student,
            'local_incidencias',
            [\context_course::instance($course1->id)->id]
        );
        provider::delete_data_for_user($approved);

        $remaining1 = $DB->get_record('local_incidencias', ['id' => $id1], '*', MUST_EXIST);
        $remaining2 = $DB->get_record('local_incidencias', ['id' => $id2], '*', MUST_EXIST);
        $this->assertNull($remaining1->alumnocreaincidencia);
        $this->assertSame((int)$teacher->id, (int)$remaining1->profesorcreaincidencia);
        $this->assertSame((int)$other->id, (int)$remaining1->alumnoasociado);
        $this->assertSame((int)$student->id, (int)$remaining2->alumnocreaincidencia);
        $this->assertSame((int)$student->id, (int)$remaining2->alumnoasociado);
    }

    /**
     * Test export only includes incidents related to the approved user.
     */
    public function test_export_user_data(): void {
        global $DB;

        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $student = $generator->create_user();

        $incidentid = $DB->insert_record('local_incidencias', (object)[
            'cursoid' => $course->id,
            'incidencias' => 'Included incident',
            'gravedad' => 'leve',
            'estado' => 'abierta',
            'alumnocreaincidencia' => null,
            'profesorcreaincidencia' => $student->id,
            'alumnoasociado' => null,
            'timecreated' => time(),
        ]);

        $context = \context_course::instance($course->id);
        $approved = new approved_contextlist($student, 'local_incidencias', [$context->id]);

        writer::reset();
        provider::export_user_data($approved);
        $data = writer::with_context($context)->get_data([
            get_string('privacy:path_incidents', 'local_incidencias'),
            (string)$incidentid,
        ]);

        $this->assertObjectHasProperty('description', $data);
        $this->assertSame('Included incident', $data->description);
    }

    public function test_audit_fields_are_anonymised(): void {
        global $DB;

        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $manager = $generator->create_user();

        $incidentid = $DB->insert_record('local_incidencias', (object)[
            'cursoid' => $course->id,
            'incidencias' => 'Audit fields',
            'gravedad' => 'leve',
            'estado' => 'resuelta',
            'timecreated' => time(),
            'timemodified' => time(),
            'timeresolved' => time(),
            'modifiedby' => $manager->id,
            'resolvedby' => $manager->id,
        ]);

        $approved = new approved_contextlist(
            $manager,
            'local_incidencias',
            [\context_course::instance($course->id)->id]
        );
        provider::delete_data_for_user($approved);

        $record = $DB->get_record('local_incidencias', ['id' => $incidentid], '*', MUST_EXIST);
        $this->assertNull($record->modifiedby);
        $this->assertNull($record->resolvedby);
    }

    public function test_navilens_manager_course_and_system_privacy(): void {
        global $DB;

        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $manager = $generator->create_user();

        $assignedid = $DB->insert_record('local_incidencias_navilens', (object)[
            'ubicacion' => 'NAV-PRIVACY-COURSE',
            'motivo' => 'Afectado',
            'causa' => 'Prueba',
            'timecreated' => time(),
            'estado' => 'en_proceso',
            'cursoid' => $course->id,
            'managedby' => $manager->id,
        ]);
        $unassignedid = $DB->insert_record('local_incidencias_navilens', (object)[
            'ubicacion' => 'NAV-PRIVACY-SYSTEM',
            'motivo' => 'Testigo',
            'causa' => 'Prueba',
            'timecreated' => time(),
            'estado' => 'abierta',
            'managedby' => $manager->id,
        ]);

        $contexts = provider::get_contexts_for_userid($manager->id);
        $this->assertEqualsCanonicalizing([
            \context_course::instance($course->id)->id,
            \context_system::instance()->id,
        ], $contexts->get_contextids());

        $courseusers = new userlist(\context_course::instance($course->id), 'local_incidencias');
        provider::get_users_in_context($courseusers);
        $this->assertSame([$manager->id], $courseusers->get_userids());

        $systemusers = new userlist(\context_system::instance(), 'local_incidencias');
        provider::get_users_in_context($systemusers);
        $this->assertSame([$manager->id], $systemusers->get_userids());

        $approved = new approved_contextlist(
            $manager,
            'local_incidencias',
            [\context_course::instance($course->id)->id, \context_system::instance()->id]
        );
        writer::reset();
        provider::export_user_data($approved);
        $courseexport = writer::with_context(\context_course::instance($course->id))->get_data([
            'NaviLens incidents', (string)$assignedid,
        ]);
        $systemexport = writer::with_context(\context_system::instance())->get_data([
            'NaviLens incidents', (string)$unassignedid,
        ]);
        $this->assertSame('en_proceso', $courseexport->status);
        $this->assertSame('abierta', $systemexport->status);

        provider::delete_data_for_user($approved);
        $this->assertNull($DB->get_field('local_incidencias_navilens', 'managedby', ['id' => $assignedid]));
        $this->assertNull($DB->get_field('local_incidencias_navilens', 'managedby', ['id' => $unassignedid]));
    }

    public function test_course_context_deletion_removes_assigned_navilens(): void {
        global $DB;

        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $id = $DB->insert_record('local_incidencias_navilens', (object)[
            'ubicacion' => 'NAV-DELETE-COURSE',
            'motivo' => 'Afectado',
            'causa' => 'Prueba',
            'timecreated' => time(),
            'estado' => 'abierta',
            'cursoid' => $course->id,
        ]);

        provider::delete_data_for_all_users_in_context(\context_course::instance($course->id));
        $this->assertFalse($DB->record_exists('local_incidencias_navilens', ['id' => $id]));
    }
}
