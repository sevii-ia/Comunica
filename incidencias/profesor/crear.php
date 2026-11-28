<?php
// Carga la configuración global de Moodle y la librería del plugin.
require_once(__DIR__ . '/../../../config.php');
require_once(__DIR__ . '/../lib.php');

// Exige inicio de sesión y verifica que el usuario sea docente o administrador.
local_incidencias_require_profesor();

// Configuración de la página en Moodle.
$context = context_system::instance();
$PAGE->set_context($context);
$PAGE->set_url(new moodle_url('/local/incidencias/profesor/crear.php'));
$PAGE->set_title('Seleccionar alumno');
$PAGE->set_heading('Seleccionar alumno');

// Parámetros opcionales de filtro.
$grupoSeleccionado = optional_param('grupo', 0, PARAM_INT);
$busqueda          = trim(optional_param('q', '', PARAM_TEXT));
$esAdmin           = is_siteadmin($USER->id);

// =========================================================================
// 1. OBTENER GRUPOS ACCESIBLES PARA EL DOCENTE
// =========================================================================
if ($esAdmin) {
    $sqlGrupos = "SELECT g.id, g.name, g.courseid, c.shortname AS cursosname
                    FROM {groups} g
                    JOIN {course} c ON c.id = g.courseid
                ORDER BY c.shortname ASC, g.name ASC";
    $grupos = $DB->get_records_sql($sqlGrupos);
} else {
    $sqlGrupos = "SELECT DISTINCT g.id, g.name, g.courseid, c.shortname AS cursosname
                    FROM {groups} g
                    JOIN {course} c ON c.id = g.courseid
                    JOIN {groups_members} gm ON gm.groupid = g.id AND gm.userid = :profid1
                    JOIN {context} ctx ON ctx.instanceid = g.courseid AND ctx.contextlevel = 50
                    JOIN {role_assignments} ra ON ra.contextid = ctx.id AND ra.userid = :profid2
                ORDER BY c.shortname ASC, g.name ASC";
    $grupos = $DB->get_records_sql($sqlGrupos, [
        'profid1' => $USER->id,
        'profid2' => $USER->id,
    ]);
}

if ($grupoSeleccionado > 0 && !isset($grupos[$grupoSeleccionado])) {
    $grupoSeleccionado = 0;
}

// =========================================================================
// 2. OBTENER ALUMNOS DE ESOS CURSOS Y GRUPOS
// =========================================================================
$registros = [];

if (!empty($grupos)) {
    $gruposIds = $grupoSeleccionado > 0 ? [$grupoSeleccionado] : array_keys($grupos);
    list($inSql, $params) = $DB->get_in_or_equal($gruposIds, SQL_PARAMS_NAMED, 'grp');

    $whereBusqueda = '';
    if ($busqueda !== '') {
        $whereBusqueda = " AND (" . $DB->sql_like('u.firstname', ':q1', false)
                       . " OR " . $DB->sql_like('u.lastname', ':q2', false)
                       . " OR " . $DB->sql_like($DB->sql_concat('u.firstname', "' '", 'u.lastname'), ':q3', false) . ")";
        $params['q1'] = '%' . $DB->sql_like_escape($busqueda) . '%';
        $params['q2'] = '%' . $DB->sql_like_escape($busqueda) . '%';
        $params['q3'] = '%' . $DB->sql_like_escape($busqueda) . '%';
    }

    $sqlAlumnos = "SELECT DISTINCT CONCAT(u.id, '_', g.id) AS unique_key,
                          u.id AS userid,
                          u.firstname,
                          u.lastname,
                          u.email,
                          g.id AS groupid,
                          g.name AS groupname,
                          c.id AS courseid,
                          c.shortname AS cursosname
                     FROM {user} u
                     JOIN {role_assignments} ra ON ra.userid = u.id
                     JOIN {role} r ON r.id = ra.roleid AND r.shortname = 'student'
                     JOIN {context} ctx ON ctx.id = ra.contextid AND ctx.contextlevel = 50
                     JOIN {course} c ON c.id = ctx.instanceid
                     JOIN {groups} g ON g.courseid = c.id
                     JOIN {groups_members} gm ON gm.groupid = g.id AND gm.userid = u.id
                    WHERE g.id {$inSql}
                      AND u.deleted = 0
                      AND u.suspended = 0
                      {$whereBusqueda}
                 ORDER BY u.lastname ASC, u.firstname ASC, g.name ASC";

    $registros = $DB->get_records_sql($sqlAlumnos, $params);
}

// =========================================================================
// 3. SALIDA HTML DIRECTA CON COMPONENTES NATIVOS DE MOODLE
// =========================================================================
echo $OUTPUT->header();

$volverUrl = new moodle_url('/local/incidencias/profesor/index.php');
$formUrl   = new moodle_url('/local/incidencias/profesor/crear.php');

echo html_writer::start_div('container-fluid py-3');

// Cabecera y botón volver.
echo html_writer::start_div('d-flex justify-content-between align-items-center mb-3');
echo html_writer::tag('p', 'Paso 1 de 2: selecciona el alumno al que deseas registrar un seguimiento.', ['class' => 'text-muted mb-0']);
echo html_writer::link($volverUrl, '← Volver al panel', ['class' => 'btn btn-secondary']);
echo html_writer::end_div();

// Formulario de filtro por grupo y nombre.
echo html_writer::start_tag('form', ['method' => 'get', 'action' => $formUrl->out(false), 'class' => 'card card-body bg-light mb-4']);
echo html_writer::start_div('row align-items-end');

// Selector de grupo.
echo html_writer::start_div('col-md-5 mb-2 mb-md-0');
echo html_writer::tag('label', 'Grupo', ['for' => 'filtro-grupo', 'class' => 'font-weight-bold']);
$opcionesGrupo = [0 => 'Todos mis grupos'];
foreach ($grupos as $g) {
    $opcionesGrupo[(int)$g->id] = format_string($g->cursosname) . ' · ' . format_string($g->name);
}
echo html_writer::select($opcionesGrupo, 'grupo', $grupoSeleccionado, false, ['id' => 'filtro-grupo', 'class' => 'form-control custom-select']);
echo html_writer::end_div();

// Buscador por texto.
echo html_writer::start_div('col-md-5 mb-2 mb-md-0');
echo html_writer::tag('label', 'Buscar alumno', ['for' => 'filtro-q', 'class' => 'font-weight-bold']);
echo html_writer::empty_tag('input', [
    'type'        => 'text',
    'id'          => 'filtro-q',
    'name'        => 'q',
    'value'       => $busqueda,
    'placeholder' => 'Nombre o apellidos...',
    'class'       => 'form-control',
]);
echo html_writer::end_div();

// Botón filtrar.
echo html_writer::start_div('col-md-2');
echo html_writer::tag('button', 'Filtrar', ['type' => 'submit', 'class' => 'btn btn-primary btn-block']);
echo html_writer::end_div();

echo html_writer::end_div();
echo html_writer::end_tag('form');

// Tabla de resultados.
if (empty($registros)) {
    echo $OUTPUT->notification('No se han encontrado alumnos en tus grupos asignados con los filtros actuales.', \core\output\notification::NOTIFY_INFO);
} else {
    $table = new html_table();
    $table->head = ['Alumno', 'Curso', 'Grupo', 'Acción'];
    $table->attributes['class'] = 'table table-striped table-hover generaltable';

    foreach ($registros as $reg) {
        $siguienteUrl = new moodle_url('/local/incidencias/profesor/seguimiento.php', [
            'alumnoid' => (int)$reg->userid,
            'cursoid'  => (int)$reg->courseid,
            'grupoid'  => (int)$reg->groupid,
        ]);

        $boton = html_writer::link($siguienteUrl, 'Seleccionar →', ['class' => 'btn btn-sm btn-primary']);

        $table->data[] = [
            fullname($reg),
            format_string($reg->cursosname),
            format_string($reg->groupname),
            $boton,
        ];
    }

    echo html_writer::table($table);
}

echo html_writer::end_div();
echo $OUTPUT->footer();