<?php

function local_incidencias_get_groups($user, $esAdmin) {
    global $DB;

    if ($esAdmin) {
        return $DB->get_records('groups', null, 'name ASC', 'id, name');
    }

    $sql = "SELECT DISTINCT g.id, g.name
              FROM {groups} g
              JOIN {groups_members} gm
                ON gm.groupid = g.id AND gm.userid = :profid1
              JOIN {context} ctx
                ON ctx.instanceid = g.courseid AND ctx.contextlevel = 50
              JOIN {role_assignments} ra
                ON ra.contextid = ctx.id AND ra.userid = :profid2
          ORDER BY g.name ASC";

    return $DB->get_records_sql($sql, [
        'profid1' => $user->id,
        'profid2' => $user->id,
    ]);
}

function local_incidencias_get_incidences(
    $user,
    $esAdmin,
    $grupo,
    $color,
    $colores
) {
    global $DB;

    $where = ['1 = 1'];
    $params = [];
    $joinDocente = '';

    if (!$esAdmin) {
        $joinDocente = "
            JOIN {context} ctx
              ON ctx.instanceid = i.cursoid AND ctx.contextlevel = 50
            JOIN {role_assignments} ra
              ON ra.contextid = ctx.id AND ra.userid = :prof_role
            JOIN {groups_members} gm_prof
              ON gm_prof.groupid = i.grupoid AND gm_prof.userid = :prof_group
        ";

        $params['prof_role'] = $user->id;
        $params['prof_group'] = $user->id;
    }

    if ($grupo > 0) {
        $where[] = 'i.grupoid = :grupoid';
        $params['grupoid'] = $grupo;
    }

    if ($color !== '') {
        $where[] = 'i.gravedad = :gravedad';
        $params['gravedad'] = $colores[$color]['bd'];
    }

    $sql = "SELECT DISTINCT i.*,
                   c.shortname AS cursosname,
                   g.name AS groupname,
                   ua.firstname AS alumno_firstname,
                   ua.lastname AS alumno_lastname,
                   up.firstname AS prof_firstname,
                   up.lastname AS prof_lastname,
                   uas.firstname AS asoc_firstname,
                   uas.lastname AS asoc_lastname
              FROM {local_incidencias} i
              {$joinDocente}
         LEFT JOIN {course} c ON c.id = i.cursoid
         LEFT JOIN {groups} g ON g.id = i.grupoid
         LEFT JOIN {user} ua ON ua.id = i.alumnocreaincidencia
         LEFT JOIN {user} up ON up.id = i.profesorcreaincidencia
         LEFT JOIN {user} uas ON uas.id = i.alumnoasociado
             WHERE " . implode(' AND ', $where) . "
          ORDER BY i.timecreated DESC";

    return array_values($DB->get_records_sql($sql, $params));
}
