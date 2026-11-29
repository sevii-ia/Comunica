<?php
/**
 * Comunica+ local Moodle plugin component.
 *
 * @package    local_incidencias
 * @copyright  2026 Comunica+
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_incidencias\privacy;

defined('MOODLE_INTERNAL') || die();

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;

/**
 * Privacy API provider for local_incidencias.
 *
 * Incidences are course-scoped and can contain several Moodle users at once:
 * the student who created the record, the teacher who created it, and the
 * associated student. User deletion therefore anonymises only the matching
 * nullable relationship fields and preserves the shared course record.
 */
class provider implements
        \core_privacy\local\metadata\provider,
        \core_privacy\local\request\core_userlist_provider,
        \core_privacy\local\request\plugin\provider {

    /**
     * Return the personal data stored by the plugin.
     *
     * @param collection $collection metadata collection
     * @return collection updated metadata collection
     */
    public static function get_metadata(collection $collection): collection {
        $collection->add_database_table(
            'local_incidencias',
            [
                'cursoid' => 'privacy:metadata:local_incidencias:cursoid',
                'incidencias' => 'privacy:metadata:local_incidencias:incidencias',
                'gravedad' => 'privacy:metadata:local_incidencias:gravedad',
                'estado' => 'privacy:metadata:local_incidencias:estado',
                'alumnocreaincidencia' => 'privacy:metadata:local_incidencias:alumnocreaincidencia',
                'profesorcreaincidencia' => 'privacy:metadata:local_incidencias:profesorcreaincidencia',
                'alumnoasociado' => 'privacy:metadata:local_incidencias:alumnoasociado',
                'timecreated' => 'privacy:metadata:local_incidencias:timecreated',
                'timemodified' => 'privacy:metadata:local_incidencias:timemodified',
                'timeresolved' => 'privacy:metadata:local_incidencias:timeresolved',
                'modifiedby' => 'privacy:metadata:local_incidencias:modifiedby',
                'resolvedby' => 'privacy:metadata:local_incidencias:resolvedby',
            ],
            'privacy:metadata:local_incidencias'
        );

        // The public submission remains anonymous. Once an administrator assigns
        // a report to a course, the operational scope and managing user are
        // personal/course data and are handled below.
        $collection->add_database_table(
            'local_incidencias_navilens',
            [
                'ubicacion' => 'privacy:metadata:local_incidencias_navilens:ubicacion',
                'motivo' => 'privacy:metadata:local_incidencias_navilens:motivo',
                'causa' => 'privacy:metadata:local_incidencias_navilens:causa',
                'texto' => 'privacy:metadata:local_incidencias_navilens:texto',
                'timecreated' => 'privacy:metadata:local_incidencias_navilens:timecreated',
                'estado' => 'privacy:metadata:local_incidencias_navilens:estado',
                'cursoid' => 'privacy:metadata:local_incidencias_navilens:cursoid',
                'timemodified' => 'privacy:metadata:local_incidencias_navilens:timemodified',
                'timeresolved' => 'privacy:metadata:local_incidencias_navilens:timeresolved',
                'managedby' => 'privacy:metadata:local_incidencias_navilens:managedby',
            ],
            'privacy:metadata:local_incidencias_navilens'
        );

        // Speech receives anonymous temporary audio and returns a transcription.
        // The service is not linked to a Moodle userid by this plugin.
        $collection->add_external_location_link(
            'speech_service',
            [
                'audio' => 'privacy:metadata:speech_service:audio',
                'transcription' => 'privacy:metadata:speech_service:transcription',
            ],
            'privacy:metadata:speech_service'
        );

        return $collection;
    }

    /**
     * Return course contexts containing incidences related to the user.
     *
     * @param int $userid Moodle user id
     * @return contextlist course contexts plus system context for unassigned managed reports
     */
    public static function get_contexts_for_userid(int $userid): contextlist {
        global $DB;

        $contextlist = new contextlist();
        if ($userid <= 0) {
            return $contextlist;
        }

        $sql = "SELECT DISTINCT c.id
                  FROM {context} c
                  JOIN {local_incidencias} i ON i.cursoid = c.instanceid
                 WHERE c.contextlevel = :contextlevel
                   AND (i.alumnocreaincidencia = :userid1
                    OR i.profesorcreaincidencia = :userid2
                    OR i.alumnoasociado = :userid3
                    OR i.modifiedby = :userid4
                    OR i.resolvedby = :userid5)";
        $params = [
            'contextlevel' => CONTEXT_COURSE,
            'userid1' => $userid,
            'userid2' => $userid,
            'userid3' => $userid,
            'userid4' => $userid,
            'userid5' => $userid,
        ];

        $contextlist->add_from_sql($sql, $params);

        $navisql = "SELECT DISTINCT c.id
                      FROM {context} c
                      JOIN {local_incidencias_navilens} n
                        ON n.cursoid = c.instanceid
                     WHERE c.contextlevel = :navicontextlevel
                       AND n.managedby = :navimanagedby";
        $contextlist->add_from_sql($navisql, [
            'navicontextlevel' => CONTEXT_COURSE,
            'navimanagedby' => $userid,
        ]);

        $systemsql = "SELECT DISTINCT c.id
                        FROM {context} c
                       WHERE c.contextlevel = :systemlevel
                         AND EXISTS (
                             SELECT 1
                               FROM {local_incidencias_navilens} n
                              WHERE n.managedby = :systemmanagedby
                                AND n.cursoid IS NULL
                         )";
        $contextlist->add_from_sql($systemsql, [
            'systemlevel' => CONTEXT_SYSTEM,
            'systemmanagedby' => $userid,
        ]);
        return $contextlist;
    }

    /**
     * Return users directly referenced by incidences in a course or system context.
     *
     * @param userlist $userlist userlist for one context
     */
    public static function get_users_in_context(userlist $userlist) {
        global $DB;

        $context = $userlist->get_context();
        if (!in_array($context->contextlevel, [CONTEXT_SYSTEM, CONTEXT_COURSE], true)) {
            return;
        }

        if ($context->contextlevel === CONTEXT_SYSTEM) {
            $userlist->add_from_sql('userid',
                "SELECT managedby AS userid
                   FROM {local_incidencias_navilens}
                  WHERE cursoid IS NULL AND managedby IS NOT NULL",
                []
            );
            return;
        }

        $courseid = (int)$context->instanceid;
        $sql = "SELECT alumnocreaincidencia AS userid
                  FROM {local_incidencias}
                 WHERE cursoid = :courseid1
                   AND alumnocreaincidencia IS NOT NULL
                UNION
                SELECT profesorcreaincidencia AS userid
                  FROM {local_incidencias}
                 WHERE cursoid = :courseid2
                   AND profesorcreaincidencia IS NOT NULL
                UNION
                SELECT alumnoasociado AS userid
                  FROM {local_incidencias}
                 WHERE cursoid = :courseid3
                   AND alumnoasociado IS NOT NULL";
        $params = [
            'courseid1' => $courseid,
            'courseid2' => $courseid,
            'courseid3' => $courseid,
        ];

        $sql .= "
                UNION
                SELECT modifiedby AS userid
                  FROM {local_incidencias}
                 WHERE cursoid = :courseid4
                   AND modifiedby IS NOT NULL
                UNION
                SELECT resolvedby AS userid
                  FROM {local_incidencias}
                 WHERE cursoid = :courseid5
                   AND resolvedby IS NOT NULL
                UNION
                SELECT managedby AS userid
                  FROM {local_incidencias_navilens}
                 WHERE cursoid = :courseid6
                   AND managedby IS NOT NULL";
        $params['courseid4'] = $courseid;
        $params['courseid5'] = $courseid;
        $params['courseid6'] = $courseid;

        $userlist->add_from_sql('userid', $sql, $params);
    }

    /**
     * Export incidents and managed NaviLens reports related to the approved user.
     *
     * @param approved_contextlist $contextlist approved contexts
     */
    public static function export_user_data(approved_contextlist $contextlist) {
        global $DB;

        if (!$contextlist->count()) {
            return;
        }

        $userid = (int)$contextlist->get_user()->id;
        if ($userid <= 0) {
            return;
        }

        $contexts = [];
        foreach ($contextlist->get_contexts() as $context) {
            if ($context->contextlevel === CONTEXT_COURSE) {
                $contexts[(int)$context->instanceid] = $context;
            }
        }
        if ($contexts) {
            list($courseidsql, $courseidparams) = $DB->get_in_or_equal(
                array_keys($contexts), SQL_PARAMS_NAMED, 'courseid'
            );
            $sql = "SELECT i.id, i.cursoid, i.incidencias, i.gravedad,
                           i.estado, i.alumnocreaincidencia,
                           i.profesorcreaincidencia, i.alumnoasociado,
                           i.timecreated, i.timemodified, i.timeresolved,
                           i.modifiedby, i.resolvedby
                      FROM {local_incidencias} i
                     WHERE i.cursoid {$courseidsql}
                       AND (i.alumnocreaincidencia = :userid1
                        OR i.profesorcreaincidencia = :userid2
                        OR i.alumnoasociado = :userid3
                        OR i.modifiedby = :userid4
                        OR i.resolvedby = :userid5)
                  ORDER BY i.cursoid, i.id";
            $params = $courseidparams + [
                'userid1' => $userid, 'userid2' => $userid, 'userid3' => $userid,
                'userid4' => $userid, 'userid5' => $userid,
            ];

            $records = $DB->get_recordset_sql($sql, $params);
            foreach ($records as $record) {
                $context = $contexts[(int)$record->cursoid];
                $data = (object)[
                    'id' => (int)$record->id,
                    'courseid' => (int)$record->cursoid,
                    'description' => $record->incidencias,
                    'severity' => $record->gravedad,
                    'status' => $record->estado,
                    'student_creator' => $record->alumnocreaincidencia === null ? null : transform::user((int)$record->alumnocreaincidencia),
                    'teacher_creator' => $record->profesorcreaincidencia === null ? null : transform::user((int)$record->profesorcreaincidencia),
                    'associated_student' => $record->alumnoasociado === null ? null : transform::user((int)$record->alumnoasociado),
                    'modified_by' => $record->modifiedby === null ? null : transform::user((int)$record->modifiedby),
                    'resolved_by' => $record->resolvedby === null ? null : transform::user((int)$record->resolvedby),
                    'timecreated' => transform::datetime($record->timecreated),
                    'timemodified' => $record->timemodified === null ? null : transform::datetime($record->timemodified),
                    'timeresolved' => $record->timeresolved === null ? null : transform::datetime($record->timeresolved),
                ];
                writer::with_context($context)->export_data(
                    [get_string('privacy:path_incidents', 'local_incidencias'), (string)$record->id], $data
                );
            }
            $records->close();
        }

        foreach ($contextlist->get_contexts() as $context) {
            if ($context->contextlevel === CONTEXT_COURSE) {
                $sql = "SELECT n.* FROM {local_incidencias_navilens} n
                         WHERE n.cursoid = :courseid AND n.managedby = :userid";
                $records = $DB->get_recordset_sql($sql, [
                    'courseid' => (int)$context->instanceid,
                    'userid' => $userid,
                ]);
                foreach ($records as $record) {
                    writer::with_context($context)->export_data(
                        ['NaviLens incidents', (string)$record->id],
                        (object)[
                            'id' => (int)$record->id,
                            'location' => $record->ubicacion,
                            'reason' => $record->motivo,
                            'cause' => $record->causa,
                            'text' => $record->texto,
                            'status' => $record->estado,
                            'courseid' => $record->cursoid,
                            'managed_by' => transform::user($userid),
                            'timecreated' => transform::datetime($record->timecreated),
                            'timemodified' => $record->timemodified === null ? null : transform::datetime($record->timemodified),
                            'timeresolved' => $record->timeresolved === null ? null : transform::datetime($record->timeresolved),
                        ]
                    );
                }
                $records->close();
            } elseif ($context->contextlevel === CONTEXT_SYSTEM) {
                $records = $DB->get_recordset('local_incidencias_navilens', [
                    'cursoid' => null,
                    'managedby' => $userid,
                ]);
                foreach ($records as $record) {
                    writer::with_context($context)->export_data(
                        ['NaviLens incidents', (string)$record->id],
                        (object)[
                            'id' => (int)$record->id,
                            'location' => $record->ubicacion,
                            'reason' => $record->motivo,
                            'cause' => $record->causa,
                            'text' => $record->texto,
                            'status' => $record->estado,
                            'managed_by' => transform::user($userid),
                            'timecreated' => transform::datetime($record->timecreated),
                        ]
                    );
                }
                $records->close();
            }
        }
    }

    /**
     * Delete all plugin records in one course context.
     *
     * This is intentionally course-scoped. It is used when the complete course
     * context is being erased, so multi-actor incidences are removed together.
     *
     * @param \context $context course context
     */
    public static function delete_data_for_all_users_in_context(\context $context) {
        global $DB;

        if ($context->contextlevel !== CONTEXT_COURSE) {
            return;
        }

        $DB->delete_records('local_incidencias', ['cursoid' => (int)$context->instanceid]);
        $DB->delete_records('local_incidencias_navilens', ['cursoid' => (int)$context->instanceid]);
    }

    /**
     * Anonymise one user's direct references in one course.
     *
     * The three relationship fields are nullable in install.xml, so NULL is
     * used instead of a fabricated user id. The incident text is retained as
     * shared/multi-actor operational history; see the Phase 4 design note.
     *
     * @param int $userid Moodle user id
     * @param int $courseid course id
     */
    private static function anonymise_user_in_course(int $userid, int $courseid): void {
        global $DB;

        foreach (['alumnocreaincidencia', 'profesorcreaincidencia', 'alumnoasociado'] as $field) {
            $DB->set_field_select(
                'local_incidencias',
                $field,
                null,
                "cursoid = :courseid AND {$field} = :userid",
                ['courseid' => $courseid, 'userid' => $userid]
            );
        }
        $DB->set_field_select(
            'local_incidencias', 'modifiedby', null,
            'cursoid = :courseid AND modifiedby = :userid',
            ['courseid' => $courseid, 'userid' => $userid]
        );
        $DB->set_field_select(
            'local_incidencias', 'resolvedby', null,
            'cursoid = :courseid AND resolvedby = :userid',
            ['courseid' => $courseid, 'userid' => $userid]
        );
        $DB->set_field_select(
            'local_incidencias_navilens', 'managedby', null,
            'cursoid = :courseid AND managedby = :userid',
            ['courseid' => $courseid, 'userid' => $userid]
        );
    }

    /**
     * Remove the manager relation from unassigned anonymous reports.
     */
    private static function anonymise_user_in_system(int $userid): void {
        global $DB;

        $DB->set_field_select(
            'local_incidencias_navilens', 'managedby', null,
            'cursoid IS NULL AND managedby = :userid',
            ['userid' => $userid]
        );
    }

    /**
     * Anonymise approved user data in one approved course context.
     *
     * @param approved_userlist $userlist approved users for one context
     */
    public static function delete_data_for_users(approved_userlist $userlist) {
        $context = $userlist->get_context();
        if (!in_array($context->contextlevel, [CONTEXT_SYSTEM, CONTEXT_COURSE], true)) {
            return;
        }

        foreach ($userlist->get_userids() as $userid) {
            if ((int)$userid > 0) {
                if ($context->contextlevel === CONTEXT_COURSE) {
                    self::anonymise_user_in_course((int)$userid, (int)$context->instanceid);
                } else {
                    self::anonymise_user_in_system((int)$userid);
                }
            }
        }
    }

    /**
     * Anonymise the approved user's data in approved course contexts.
     *
     * @param approved_contextlist $contextlist approved contexts
     */
    public static function delete_data_for_user(approved_contextlist $contextlist) {
        $userid = (int)$contextlist->get_user()->id;
        if ($userid <= 0) {
            return;
        }

        foreach ($contextlist->get_contexts() as $context) {
            if ($context->contextlevel === CONTEXT_COURSE) {
                self::anonymise_user_in_course($userid, (int)$context->instanceid);
            } elseif ($context->contextlevel === CONTEXT_SYSTEM) {
                self::anonymise_user_in_system($userid);
            }
        }
    }
}
