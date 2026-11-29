<?php
/**
 * Comunica+ local Moodle plugin component.
 *
 * @package    local_incidencias
 * @copyright  2026 Comunica+
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Return courses visible to a teacher or site administrator.
 *
 * @param stdClass $user User record.
 * @param bool $esadmin Whether the user is a site administrator.
 * @return array<int, stdClass>
 */
function local_incidencias_get_courses($user, bool $esadmin): array {
    global $DB;

    if ($esadmin) {
        return $DB->get_records_sql(
            "SELECT id, shortname, fullname
               FROM {course}
              WHERE id > 1
           ORDER BY shortname ASC, fullname ASC"
        );
    }

    $courseids = local_incidencias_get_teacher_course_ids((int)$user->id);
    if (empty($courseids)) {
        return [];
    }

    [$insql, $params] = $DB->get_in_or_equal($courseids, SQL_PARAMS_NAMED, 'teachercourse');
    return $DB->get_records_sql(
        "SELECT id, shortname, fullname
           FROM {course}
          WHERE id {$insql}
       ORDER BY shortname ASC, fullname ASC",
        $params
    );
}

/**
 * Return a bounded, server-filtered student list for the dashboard quick check-in.
 *
 * The course is validated against the same teacher/admin course scope used by
 * the rest of the teacher area. Results are intentionally limited so the
 * dashboard never renders a large static student list.
 *
 * @param stdClass $user User record.
 * @param bool $esadmin Whether the user is a site administrator.
 * @param int $cursoid Authorized course id.
 * @param string $busqueda Optional student name search.
 * @param int $limit Maximum number of rows.
 * @return array<int, stdClass>
 */
function local_incidencias_get_quick_students(
    $user,
    bool $esadmin,
    int $cursoid,
    string $busqueda,
    int $limit = 20
): array {
    global $DB;

    if ($cursoid <= 0 || $limit <= 0) {
        return [];
    }

    $cursos = local_incidencias_get_courses($user, $esadmin);
    if (!isset($cursos[$cursoid])) {
        return [];
    }

    $wherebusqueda = '';
    $params = [
        'cursoid' => $cursoid,
        'contextcourse' => CONTEXT_COURSE,
        'nowstart' => time(),
        'nowend' => time(),
    ];
    if ($busqueda !== '') {
        $wherebusqueda = ' AND ('
            . $DB->sql_like('u.firstname', ':quickq1', false)
            . ' OR ' . $DB->sql_like('u.lastname', ':quickq2', false)
            . ' OR ' . $DB->sql_like($DB->sql_concat('u.firstname', "' '", 'u.lastname'), ':quickq3', false)
            . ')';
        $escaped = '%' . $DB->sql_like_escape($busqueda) . '%';
        $params['quickq1'] = $escaped;
        $params['quickq2'] = $escaped;
        $params['quickq3'] = $escaped;
    }

    $sql = "SELECT DISTINCT u.id AS userid,
                           u.firstname,
                           u.lastname,
                           c.id AS courseid,
                           c.shortname AS cursosname,
                           c.fullname AS cursofullname
                      FROM {user} u
                      JOIN {context} ctx ON ctx.instanceid = :cursoid
                                           AND ctx.contextlevel = :contextcourse
                      JOIN {course} c ON c.id = ctx.instanceid
                      JOIN {role_assignments} ra ON ra.contextid = ctx.id AND ra.userid = u.id
                      JOIN {role} r ON r.id = ra.roleid
                      JOIN {enrol} e ON e.courseid = c.id AND e.status = 0
                      JOIN {user_enrolments} ue ON ue.enrolid = e.id
                                               AND ue.userid = u.id
                                               AND ue.status = 0
                     WHERE u.deleted = 0
                       AND u.suspended = 0
                       AND (ue.timestart = 0 OR ue.timestart <= :nowstart)
                       AND (ue.timeend = 0 OR ue.timeend > :nowend)
                       AND (r.archetype = 'student' OR r.shortname = 'student')
                       {$wherebusqueda}
                  ORDER BY u.lastname ASC, u.firstname ASC";

    return array_values($DB->get_records_sql($sql, $params, 0, $limit));
}

/**
 * Build the shared incident scope used by dashboard and full history queries.
 *
 * @param stdClass $user User record.
 * @param bool $esadmin Whether the user is a site administrator.
 * @param int $cursoid Optional course filter.
 * @param string $color Optional severity colour filter.
 * @param array $colores Severity colour configuration.
 * @param string $estado Optional lifecycle status filter.
 * @return array{0: string, 1: array}
 */
function local_incidencias_incidence_scope_sql(
    $user,
    bool $esadmin,
    int $cursoid,
    string $color,
    array $colores,
    string $estado = ''
): array {
    global $DB;

    $where = ['1 = 1'];
    $params = [];

    if (!$esadmin) {
        $courseids = local_incidencias_get_teacher_course_ids((int)$user->id);
        if (empty($courseids)) {
            return ['0 = 1', []];
        }
        [$courseinsql, $courseparams] = $DB->get_in_or_equal(
            $courseids,
            SQL_PARAMS_NAMED,
            'incidentcourse'
        );
        $where[] = "i.cursoid {$courseinsql}";
        $params += $courseparams;
    }

    if ($cursoid > 0) {
        $where[] = 'i.cursoid = :cursoid';
        $params['cursoid'] = $cursoid;
    }

    if ($color !== '' && isset($colores[$color])) {
        $where[] = 'i.gravedad = :gravedad';
        $params['gravedad'] = $colores[$color]['bd'];
    }

    if ($estado !== '') {
        $where[] = 'i.estado = :estado';
        $params['estado'] = $estado;
    }

    return [implode(' AND ', $where), $params];
}

/**
 * Return the selected incident count without loading the incident rows.
 */
function local_incidencias_count_incidences(
    $user,
    bool $esadmin,
    int $cursoid,
    string $color,
    array $colores,
    string $estado = ''
): int {
    global $DB;

    [$where, $params] = local_incidencias_incidence_scope_sql(
        $user,
        $esadmin,
        $cursoid,
        $color,
        $colores,
        $estado
    );
    $record = $DB->get_record_sql(
        "SELECT COUNT(i.id) AS total
           FROM {local_incidencias} i
          WHERE {$where}",
        $params
    );

    return (int)($record->total ?? 0);
}

/**
 * Return dashboard aggregates without loading every incident row.
 *
 * @return array{resumen: array, concentracionRaw: array}
 */
function local_incidencias_get_dashboard_metrics(
    $user,
    bool $esadmin,
    int $cursoid,
    string $color,
    array $colores,
    array $config,
    string $estado = ''
): array {
    global $DB;

    [$where, $params] = local_incidencias_incidence_scope_sql(
        $user,
        $esadmin,
        $cursoid,
        $color,
        $colores,
        $estado
    );

    $severityrows = $DB->get_records_sql(
        "SELECT i.gravedad, COUNT(i.id) AS total
           FROM {local_incidencias} i
          WHERE {$where}
       GROUP BY i.gravedad",
        $params
    );
    $contadores = ['rojo' => 0, 'amarillo' => 0, 'verde' => 0];
    $total = 0;
    foreach ($severityrows as $row) {
        $count = (int)$row->total;
        $total += $count;
        $clase = $config['clases'][$row->gravedad] ?? null;
        if ($clase !== null) {
            $contadores[$clase] += $count;
        }
    }

    $concentrationrows = $DB->get_records_sql(
        "SELECT i.cursoid,
                c.shortname AS cursosname,
                c.fullname AS cursofullname,
                COUNT(i.id) AS total,
                MAX(CASE i.gravedad
                    WHEN 'grave' THEN 3
                    WHEN 'moderada' THEN 2
                    WHEN 'leve' THEN 1
                    ELSE 0
                END) AS maxpriority
           FROM {local_incidencias} i
      LEFT JOIN {course} c ON c.id = i.cursoid
          WHERE {$where}
       GROUP BY i.cursoid, c.shortname, c.fullname
       ORDER BY total DESC, c.shortname ASC, c.fullname ASC",
        $params
    );
    $concentracionRaw = [];
    foreach ($concentrationrows as $row) {
        $maxpriority = (int)$row->maxpriority;
        $maxima = array_search($maxpriority, $config['prioridad'], true);
        $concentracionRaw[(int)$row->cursoid] = [
            'nombre' => $row->cursosname ?: ($row->cursofullname
                ?: get_string('course_number', 'local_incidencias', $row->cursoid)),
            'total' => (int)$row->total,
            'maxima' => $maxima !== false ? $maxima : 'leve',
        ];
    }

    return [
        'resumen' => [
            'diasrojo' => $contadores['rojo'],
            'diasamarillo' => $contadores['amarillo'],
            'diasverde' => $contadores['verde'],
            'total' => $total,
        ],
        'concentracionRaw' => $concentracionRaw,
    ];
}

/**
 * Return a paginated, course-scoped incident list.
 */
function local_incidencias_get_paginated_incidences(
    $user,
    bool $esadmin,
    int $cursoid,
    string $color,
    array $colores,
    int $limit,
    int $offset = 0,
    string $estado = ''
): array {
    global $DB;

    [$where, $params] = local_incidencias_incidence_scope_sql(
        $user,
        $esadmin,
        $cursoid,
        $color,
        $colores,
        $estado
    );
    $sql = "SELECT i.*,
                   c.shortname AS cursosname,
                   c.fullname AS cursofullname,
                   ua.firstname AS alumno_firstname,
                   ua.lastname AS alumno_lastname,
                   up.firstname AS prof_firstname,
                   up.lastname AS prof_lastname,
                   uas.firstname AS asoc_firstname,
                   uas.lastname AS asoc_lastname
              FROM {local_incidencias} i
         LEFT JOIN {course} c ON c.id = i.cursoid
         LEFT JOIN {user} ua ON ua.id = i.alumnocreaincidencia
         LEFT JOIN {user} up ON up.id = i.profesorcreaincidencia
         LEFT JOIN {user} uas ON uas.id = i.alumnoasociado
             WHERE {$where}
          ORDER BY i.timecreated DESC, i.id DESC";

    if ($limit > 0) {
        return array_values($DB->get_records_sql($sql, $params, $offset, $limit));
    }

    return array_values($DB->get_records_sql($sql, $params));
}

/**
 * Return course-scoped incidents visible to a teacher.
 *
 * @param stdClass $user User record.
 * @param bool $esadmin Whether the user is a site administrator.
 * @param int $cursoid Optional course filter.
 * @param string $color Optional severity colour filter.
 * @param array $colores Severity colour configuration.
 * @return array<int, stdClass>
 */
function local_incidencias_get_incidences(
    $user,
    bool $esadmin,
    int $cursoid,
    string $color,
    array $colores
): array {
    return local_incidencias_get_paginated_incidences(
        $user,
        $esadmin,
        $cursoid,
        $color,
        $colores,
        0
    );
}

/**
 * Return the number of students represented by the current weekly scope.
 */
function local_incidencias_count_weekly_students(
    $user,
    bool $esadmin,
    int $cursoid,
    string $color,
    array $colores
): int {
    global $DB;

    [$where, $params] = local_incidencias_incidence_scope_sql(
        $user,
        $esadmin,
        $cursoid,
        $color,
        $colores
    );
    $studentexpr = '(CASE WHEN i.alumnoasociado IS NOT NULL AND i.alumnoasociado > 0
        THEN i.alumnoasociado ELSE i.alumnocreaincidencia END)';
    $record = $DB->get_record_sql(
        "SELECT COUNT(DISTINCT {$studentexpr}) AS total
           FROM {local_incidencias} i
          WHERE {$where} AND {$studentexpr} > 0",
        $params
    );

    return (int)($record->total ?? 0);
}

/**
 * Return weekly matrix source rows ordered by most recent relevant activity.
 *
 * The bucket semantics match the original implementation: current week is
 * index 5, previous weeks move backwards, and older records remain in index 0.
 */
function local_incidencias_get_weekly_students(
    $user,
    bool $esadmin,
    int $cursoid,
    string $color,
    array $colores,
    int $limit,
    int $offset = 0
): array {
    global $DB;

    [$where, $params] = local_incidencias_incidence_scope_sql(
        $user,
        $esadmin,
        $cursoid,
        $color,
        $colores
    );
    $now = time();
    for ($week = 1; $week <= 5; $week++) {
        $params['week' . $week . 'start'] = $now - ($week * 7 * DAYSECS);
    }

    $studentexpr = '(CASE WHEN i.alumnoasociado IS NOT NULL AND i.alumnoasociado > 0
        THEN i.alumnoasociado ELSE i.alumnocreaincidencia END)';
    $firstnameexpr = '(CASE WHEN i.alumnoasociado IS NOT NULL AND i.alumnoasociado > 0
        THEN uas.firstname ELSE ua.firstname END)';
    $lastnameexpr = '(CASE WHEN i.alumnoasociado IS NOT NULL AND i.alumnoasociado > 0
        THEN uas.lastname ELSE ua.lastname END)';
    $bucketexpr = "(CASE
        WHEN i.timecreated >= :week1start THEN 5
        WHEN i.timecreated >= :week2start THEN 4
        WHEN i.timecreated >= :week3start THEN 3
        WHEN i.timecreated >= :week4start THEN 2
        WHEN i.timecreated >= :week5start THEN 1
        ELSE 0
    END)";
    $severityexpr = "(CASE i.gravedad
        WHEN 'grave' THEN 3
        WHEN 'moderada' THEN 2
        WHEN 'leve' THEN 1
        ELSE 0
    END)";

    $sql = "SELECT weekly.studentid,
                   MAX(weekly.firstname) AS firstname,
                   MAX(weekly.lastname) AS lastname,
                   MAX(CASE WHEN weekly.weekbucket = 0 THEN weekly.severityrank ELSE 0 END) AS week0,
                   MAX(CASE WHEN weekly.weekbucket = 1 THEN weekly.severityrank ELSE 0 END) AS week1,
                   MAX(CASE WHEN weekly.weekbucket = 2 THEN weekly.severityrank ELSE 0 END) AS week2,
                   MAX(CASE WHEN weekly.weekbucket = 3 THEN weekly.severityrank ELSE 0 END) AS week3,
                   MAX(CASE WHEN weekly.weekbucket = 4 THEN weekly.severityrank ELSE 0 END) AS week4,
                   MAX(CASE WHEN weekly.weekbucket = 5 THEN weekly.severityrank ELSE 0 END) AS week5,
                   MAX(weekly.timecreated) AS latestactivity
              FROM (
                    SELECT {$studentexpr} AS studentid,
                           {$firstnameexpr} AS firstname,
                           {$lastnameexpr} AS lastname,
                           {$bucketexpr} AS weekbucket,
                           {$severityexpr} AS severityrank,
                           i.timecreated
                      FROM {local_incidencias} i
                 LEFT JOIN {user} ua ON ua.id = i.alumnocreaincidencia
                 LEFT JOIN {user} uas ON uas.id = i.alumnoasociado
                     WHERE {$where} AND {$studentexpr} > 0
                   ) weekly
          GROUP BY weekly.studentid
          ORDER BY latestactivity DESC, weekly.studentid ASC";

    if ($limit > 0) {
        return array_values($DB->get_records_sql($sql, $params, $offset, $limit));
    }

    return array_values($DB->get_records_sql($sql, $params));
}

/**
 * Return NaviLens reports visible in a course scope.
 *
 * Unassigned reports are visible only to site administrators. Assigned
 * reports are visible to teachers with mod/assign:grade in that course.
 *
 * @param stdClass $user User record.
 * @param bool $esadmin Whether the user is a site administrator.
 * @param int $cursoid Optional course filter.
 * @return array<int, stdClass>
 */
function local_incidencias_get_navilens($user, bool $esadmin, int $cursoid = 0): array {
    global $DB;

    $where = ['1 = 1'];
    $params = [];

    if (!$esadmin) {
        $courseids = local_incidencias_get_teacher_course_ids((int)$user->id);
        if (empty($courseids)) {
            return [];
        }
        [$courseinsql, $courseparams] = $DB->get_in_or_equal(
            $courseids,
            SQL_PARAMS_NAMED,
            'navicourse'
        );
        $where[] = "n.cursoid {$courseinsql}";
        $params += $courseparams;
    }

    if ($cursoid > 0) {
        $where[] = 'n.cursoid = :navicursoid';
        $params['navicursoid'] = $cursoid;
    }

    $sql = "SELECT n.*,
                   c.shortname AS cursosname,
                   c.fullname AS cursofullname,
                   um.firstname AS managed_firstname,
                   um.lastname AS managed_lastname
              FROM {local_incidencias_navilens} n
         LEFT JOIN {course} c ON c.id = n.cursoid
         LEFT JOIN {user} um ON um.id = n.managedby
             WHERE " . implode(' AND ', $where) . "
          ORDER BY n.timecreated DESC";

    return array_values($DB->get_records_sql($sql, $params));
}
