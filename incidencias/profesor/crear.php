<?php
require_once(__DIR__ . '/../../../config.php');
require_once(__DIR__ . '/../lib.php');
require_once(__DIR__ . '/queries.php');

local_incidencias_require_profesor();

$PAGE->set_context(context_system::instance());
$PAGE->set_url(new moodle_url('/local/incidencias/profesor/crear.php'));
$PAGE->set_title('Seleccionar alumno');
$PAGE->set_heading('Seleccionar alumno');

$cursoSeleccionado = optional_param('cursoid', 0, PARAM_INT);
$busqueda = trim(optional_param('q', '', PARAM_TEXT));
$esAdmin = is_siteadmin($USER->id);
$cursos = local_incidencias_get_courses($USER, $esAdmin);
if ($cursoSeleccionado > 0 && !isset($cursos[$cursoSeleccionado])) {
    $cursoSeleccionado = 0;
}

$registros = [];
if (!empty($cursos)) {
    $courseids = $cursoSeleccionado > 0 ? [$cursoSeleccionado] : array_keys($cursos);
    [$courseinsql, $params] = $DB->get_in_or_equal($courseids, SQL_PARAMS_NAMED, 'studentcourse');
    $whereBusqueda = '';
    if ($busqueda !== '') {
        $whereBusqueda = ' AND ('
            . $DB->sql_like('u.firstname', ':q1', false)
            . ' OR ' . $DB->sql_like('u.lastname', ':q2', false)
            . ' OR ' . $DB->sql_like($DB->sql_concat('u.firstname', "' '", 'u.lastname'), ':q3', false)
            . ')';
        $escaped = '%' . $DB->sql_like_escape($busqueda) . '%';
        $params['q1'] = $escaped;
        $params['q2'] = $escaped;
        $params['q3'] = $escaped;
    }
    $now = time();
    $params['nowstart'] = $now;
    $params['nowend'] = $now;
    $uniquekeysql = $DB->sql_concat('u.id', "'_'", 'c.id');
    $sqlAlumnos = "SELECT DISTINCT {$uniquekeysql} AS unique_key,
                          u.id AS userid, u.firstname, u.lastname, u.email,
                          c.id AS courseid, c.shortname AS cursosname, c.fullname AS cursofullname
                     FROM {user} u
                     JOIN {context} ctx ON ctx.contextlevel = :contextcourse
                     JOIN {course} c ON c.id = ctx.instanceid AND c.id {$courseinsql}
                     JOIN {role_assignments} ra ON ra.contextid = ctx.id AND ra.userid = u.id
                     JOIN {role} r ON r.id = ra.roleid
                     JOIN {enrol} e ON e.courseid = c.id AND e.status = 0
                     JOIN {user_enrolments} ue ON ue.enrolid = e.id AND ue.userid = u.id AND ue.status = 0
                    WHERE u.deleted = 0
                      AND u.suspended = 0
                      AND (ue.timestart = 0 OR ue.timestart <= :nowstart)
                      AND (ue.timeend = 0 OR ue.timeend > :nowend)
                      AND (r.archetype = 'student' OR r.shortname = 'student')
                      {$whereBusqueda}
                 ORDER BY u.lastname ASC, u.firstname ASC, c.shortname ASC";
    $params['contextcourse'] = CONTEXT_COURSE;
    $registros = $DB->get_records_sql($sqlAlumnos, $params);
}

echo $OUTPUT->header();
$volverUrl = new moodle_url('/local/incidencias/profesor/index.php');
$formUrl = new moodle_url('/local/incidencias/profesor/crear.php');
echo html_writer::start_div('container-fluid py-3');
echo html_writer::start_div('d-flex justify-content-between align-items-center mb-3');
echo html_writer::tag('p', 'Paso 1 de 2: selecciona el curso y el alumno al que deseas registrar un seguimiento.', ['class' => 'text-muted mb-0']);
echo html_writer::link($volverUrl, '← Volver al panel', ['class' => 'btn btn-secondary']);
echo html_writer::end_div();

echo html_writer::start_tag('form', [
    'method' => 'get', 'action' => $formUrl->out(false), 'class' => 'card card-body bg-light mb-4',
]);
echo html_writer::start_div('row align-items-end');
echo html_writer::start_div('col-md-5 mb-2 mb-md-0');
echo html_writer::tag('label', 'Curso', ['for' => 'filtro-curso', 'class' => 'font-weight-bold']);
$cursoOptions = [0 => 'Todos mis cursos'];
foreach ($cursos as $curso) {
    $cursoOptions[(int)$curso->id] = format_string($curso->shortname ?: $curso->fullname);
}
echo html_writer::select($cursoOptions, 'cursoid', $cursoSeleccionado, false, [
    'id' => 'filtro-curso', 'class' => 'form-control custom-select',
]);
echo html_writer::end_div();
echo html_writer::start_div('col-md-5 mb-2 mb-md-0');
echo html_writer::tag('label', 'Buscar alumno', ['for' => 'filtro-q', 'class' => 'font-weight-bold']);
echo html_writer::empty_tag('input', [
    'type' => 'text', 'id' => 'filtro-q', 'name' => 'q', 'value' => $busqueda,
    'placeholder' => 'Nombre o apellidos...', 'class' => 'form-control',
]);
echo html_writer::end_div();
echo html_writer::start_div('col-md-2');
echo html_writer::tag('button', 'Filtrar', ['type' => 'submit', 'class' => 'btn btn-primary btn-block']);
echo html_writer::end_div();
echo html_writer::end_div();
echo html_writer::end_tag('form');

if (empty($registros)) {
    echo $OUTPUT->notification(
        empty($cursos)
            ? 'No tienes cursos accesibles para registrar seguimientos.'
            : 'No se han encontrado alumnos activos con relación de estudiante en estos cursos.',
        \core\output\notification::NOTIFY_INFO
    );
} else {
    $table = new html_table();
    $table->head = ['Alumno', 'Curso', 'Acción'];
    $table->attributes['class'] = 'table table-striped table-hover generaltable';
    foreach ($registros as $registro) {
        $siguienteUrl = new moodle_url('/local/incidencias/profesor/seguimiento.php', [
            'alumnoid' => (int)$registro->userid,
            'cursoid' => (int)$registro->courseid,
        ]);
        $table->data[] = [
            fullname($registro),
            format_string($registro->cursosname ?: $registro->cursofullname),
            html_writer::link($siguienteUrl, 'Seleccionar →', ['class' => 'btn btn-sm btn-primary']),
        ];
    }
    echo html_writer::table($table);
}

echo html_writer::end_div();
echo $OUTPUT->footer();
