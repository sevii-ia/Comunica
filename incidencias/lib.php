<?php
defined('MOODLE_INTERNAL') || die();

function local_incidencias_extend_navigation(global_navigation $navigation) {
    if (isloggedin() && !isguestuser()) {
        $node = $navigation->add(
            get_string('pluginname', 'local_incidencias'),
            new moodle_url('/local/incidencias/index.php'),
            navigation_node::TYPE_CUSTOM,
            null,
            'local_incidencias',
            new pix_icon('i/report', '')
        );
        $node->showinflatnavigation = true;
    }
}

/**
 * Return course ids where the user has a student role relationship and is enrolled.
 *
 * @param int|null $userid User id, or current user when omitted.
 * @return int[]
 */
function local_incidencias_get_student_course_ids(?int $userid = null): array {
    global $DB, $USER;

    $userid = $userid ?? (int)$USER->id;
    $records = $DB->get_records_sql(
        "SELECT DISTINCT ctx.instanceid AS courseid
           FROM {context} ctx
           JOIN {role_assignments} ra ON ra.contextid = ctx.id AND ra.userid = :userid
           JOIN {role} r ON r.id = ra.roleid
          WHERE ctx.contextlevel = :contextcourse
            AND (r.archetype = 'student' OR r.shortname = 'student')",
        [
            'userid' => $userid,
            'contextcourse' => CONTEXT_COURSE,
        ]
    );

    $courseids = [];
    foreach ($records as $record) {
        $courseid = (int)$record->courseid;
        $context = context_course::instance($courseid);
        if (is_enrolled($context, $userid, '', true)) {
            $courseids[] = $courseid;
        }
    }

    return array_values(array_unique($courseids));
}

/**
 * Return whether the current user is a student in at least one course.
 *
 * @return bool
 */
function local_incidencias_user_is_student(): bool {
    global $USER;

    require_login();

    return !isguestuser() && !empty(local_incidencias_get_student_course_ids((int)$USER->id));
}

/**
 * Require the current user to be an enrolled student actor.
 *
 * @return void
 * @throws moodle_exception
 */
function local_incidencias_require_student(): void {
    if (!local_incidencias_user_is_student()) {
        throw new moodle_exception(
            'nopermissions',
            'error',
            new moodle_url('/'),
            'acceder al espacio del alumnado'
        );
    }
}

/**
 * Return course ids where a non-admin teacher has the required capability.
 *
 * @param int $userid User id.
 * @return int[]
 */
function local_incidencias_get_teacher_course_ids(int $userid): array {
    $courses = get_user_capability_course('mod/assign:grade', $userid, false);
    $courseids = [];

    if (empty($courses)) {
        return [];
    }

    foreach ($courses as $course) {
        $courseids[] = (int)(is_object($course) ? $course->id : $course);
    }

    return array_values(array_unique(array_filter($courseids)));
}

/**
 * Check teacher capability in a specific course context.
 *
 * @param int $userid User id.
 * @param int $courseid Course id.
 * @return bool
 */
function local_incidencias_user_can_teacher_course(int $userid, int $courseid): bool {
    global $DB;

    if ($courseid <= 0 || !$DB->record_exists('course', ['id' => $courseid])) {
        return false;
    }

    if (is_siteadmin($userid)) {
        return true;
    }

    return has_capability(
        'mod/assign:grade',
        context_course::instance($courseid),
        $userid,
        false
    );
}

/**
 * Require teacher capability in one course.
 *
 * @param int $courseid Course id.
 * @return void
 * @throws moodle_exception
 */
function local_incidencias_require_teacher_course_access(int $courseid): void {
    global $USER;

    require_login();

    if (!local_incidencias_user_can_teacher_course((int)$USER->id, $courseid)) {
        throw new moodle_exception(
            'nopermissions',
            'error',
            new moodle_url('/'),
            'acceder al curso solicitado'
        );
    }
}

/**
 * Check whether the current user has teacher access anywhere.
 *
 * @return bool
 */
function local_incidencias_user_is_profesor(): bool {
    global $USER;

    require_login();

    if (isguestuser()) {
        return false;
    }

    if (is_siteadmin($USER->id)) {
        return true;
    }

    return !empty(local_incidencias_get_teacher_course_ids((int)$USER->id));
}

/**
 * Require access to the teacher area.
 *
 * @throws moodle_exception
 */
function local_incidencias_require_profesor(): void {
    if (!local_incidencias_user_is_profesor()) {
        throw new moodle_exception(
            'nopermissions',
            'error',
            new moodle_url('/'),
            'acceder al panel del equipo docente'
        );
    }
}

/**
 * Return the server-side incident lifecycle allowlist.
 *
 * Reopening a resolved incident means returning it to follow-up. There is no
 * direct resolved-to-open transition; a record must be actively followed up
 * before it can be considered open again.
 *
 * @return array<string, string[]>
 */
function local_incidencias_allowed_transitions(): array {
    return [
        'abierta' => ['en_proceso', 'resuelta'],
        'en_proceso' => ['abierta', 'resuelta'],
        'resuelta' => ['en_proceso'],
    ];
}

/**
 * Validate one lifecycle transition without trusting client-provided labels.
 *
 * @param string $current Current database status.
 * @param string $requested Requested next status.
 * @return bool
 */
function local_incidencias_validate_transition(string $current, string $requested): bool {
    $transitions = local_incidencias_allowed_transitions();
    return isset($transitions[$current]) && in_array($requested, $transitions[$current], true);
}

/**
 * Return a status label used by the management screens.
 *
 * @param string $status Status key.
 * @return string
 */
function local_incidencias_status_label(string $status): string {
    $labels = [
        'abierta' => 'Pendiente',
        'en_proceso' => 'En seguimiento',
        'resuelta' => 'Completado',
    ];
    return $labels[$status] ?? ucfirst(str_replace('_', ' ', $status));
}

/**
 * Return an action label for a specific allowed transition.
 */
function local_incidencias_transition_label(string $current, string $requested): string {
    $labels = [
        'abierta:en_proceso' => 'Empezar seguimiento',
        'abierta:resuelta' => 'Resolver',
        'en_proceso:abierta' => 'Marcar como abierta',
        'en_proceso:resuelta' => 'Resolver',
        'resuelta:en_proceso' => 'Reabrir',
    ];
    return $labels[$current . ':' . $requested] ?? local_incidencias_status_label($requested);
}

/**
 * Update one lifecycle row with an optimistic conditional write.
 *
 * Moodle's portable DML API exposes execute() as a boolean and does not expose
 * affected-row counts consistently. The WHERE clause is therefore conditional
 * on the expected status, and the updated audit fields are checked immediately
 * afterwards. A different current status can never be overwritten.
 *
 * @param string $table Controlled plugin table name.
 * @param int $id Record id.
 * @param string $expected Current status captured by the form.
 * @param string $requested Requested next status.
 * @param int $actorid Current Moodle user id.
 * @return bool True when the postcondition confirms this update.
 */
function local_incidencias_update_lifecycle_record(
    string $table,
    int $id,
    string $expected,
    string $requested,
    int $actorid
): bool {
    global $DB;

    $definitions = [
        'local_incidencias' => [
            'actorfield' => 'modifiedby',
            'selectfields' => 'id, estado, timemodified, modifiedby, timeresolved, resolvedby',
        ],
        'local_incidencias_navilens' => [
            'actorfield' => 'managedby',
            'selectfields' => 'id, estado, timemodified, managedby, timeresolved',
        ],
    ];
    if (!isset($definitions[$table])) {
        throw new coding_exception('Unsupported lifecycle table.');
    }
    if (!local_incidencias_validate_transition($expected, $requested)) {
        return false;
    }

    $now = time();
    $timeresolved = $requested === 'resuelta' ? $now : null;
    $resolvedby = $requested === 'resuelta' ? $actorid : null;
    $actorfield = $definitions[$table]['actorfield'];
    $set = [
        'estado = :requestedstatus',
        'timemodified = :timemodified',
        $actorfield . ' = :actorid',
        'timeresolved = :timeresolved',
    ];
    $params = [
        'requestedstatus' => $requested,
        'timemodified' => $now,
        'actorid' => $actorid,
        'timeresolved' => $timeresolved,
        'recordid' => $id,
        'expectedstatus' => $expected,
    ];

    if ($table === 'local_incidencias') {
        $set[] = 'resolvedby = :resolvedby';
        $params['resolvedby'] = $resolvedby;
    }

    $DB->execute(
        'UPDATE {' . $table . '} SET ' . implode(', ', $set)
            . ' WHERE id = :recordid AND estado = :expectedstatus',
        $params
    );

    $record = $DB->get_record($table, ['id' => $id], $definitions[$table]['selectfields']);
    if (!$record
            || $record->estado !== $requested
            || (int)$record->timemodified !== $now
            || (int)$record->{$actorfield} !== $actorid
            || (int)($record->timeresolved ?? 0) !== (int)($timeresolved ?? 0)) {
        return false;
    }

    if ($table === 'local_incidencias'
            && (int)($record->resolvedby ?? 0) !== (int)($resolvedby ?? 0)) {
        return false;
    }

    return true;
}

/**
 * Throw one generic detail-access error for both missing and unauthorized ids.
 *
 * @return never
 */
function local_incidencias_throw_generic_detail_access(): never {
    throw new moodle_exception(
        'nopermissions',
        'error',
        new moodle_url('/'),
        'acceder a este registro'
    );
}

/**
 * Enforce normal incident detail access without exposing authorization reasons.
 */
function local_incidencias_require_detail_access(int $courseid): void {
    try {
        local_incidencias_require_teacher_course_access($courseid);
    } catch (moodle_exception $exception) {
        local_incidencias_throw_generic_detail_access();
    }
}

/**
 * Enforce the separate NaviLens detail policy.
 */
function local_incidencias_require_navilens_access(stdClass $record, bool $esadmin): void {
    if ($esadmin) {
        return;
    }
    if (empty($record->cursoid)) {
        local_incidencias_throw_generic_detail_access();
    }
    local_incidencias_require_detail_access((int)$record->cursoid);
}

/**
 * Escape a plain scalar before inserting it into a detail-page HTML fragment.
 */
function local_incidencias_escape_plain($value): string {
    return s((string)$value);
}
