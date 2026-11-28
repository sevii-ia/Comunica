<?php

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
             WHERE " . implode(' AND ', $where) . "
          ORDER BY i.timecreated DESC";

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
