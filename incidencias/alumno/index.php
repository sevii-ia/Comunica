<?php
require_once(__DIR__ . '/../../../config.php');
require_once(__DIR__ . '/../lib.php');

require_login();
local_incidencias_require_student();

$PAGE->set_context(context_system::instance());
$PAGE->set_url(new moodle_url('/local/incidencias/alumno/index.php'));
$PAGE->set_title(get_string('my_followup', 'local_incidencias'));
$PAGE->set_heading(get_string('my_followup', 'local_incidencias'));

$filtroGravedad = optional_param('gravedad', '', PARAM_ALPHA);
$filtroEstado = optional_param('estado', '', PARAM_ALPHANUMEXT);
$filtroCursoid = optional_param('cursoid', 0, PARAM_INT);

$gravedadesValidas = [
    '' => get_string('all_severities', 'local_incidencias'),
    'leve' => get_string('severity_green_normal', 'local_incidencias'),
    'moderada' => get_string('severity_yellow_observation', 'local_incidencias'),
    'grave' => get_string('severity_red_priority', 'local_incidencias'),
];
$estadosValidos = [
    '' => get_string('all_statuses', 'local_incidencias'),
    'abierta' => get_string('status_pending', 'local_incidencias'),
    'en_proceso' => get_string('status_inprogress', 'local_incidencias'),
    'resuelta' => get_string('status_resolved', 'local_incidencias'),
];
if (!array_key_exists($filtroGravedad, $gravedadesValidas)) {
    $filtroGravedad = '';
}
if (!array_key_exists($filtroEstado, $estadosValidos)) {
    $filtroEstado = '';
}

$studentcourseids = local_incidencias_get_student_course_ids((int)$USER->id);
if ($filtroCursoid > 0 && !in_array($filtroCursoid, $studentcourseids, true)) {
    $filtroCursoid = 0;
}
[$courseinsql, $courseparams] = $DB->get_in_or_equal($studentcourseids, SQL_PARAMS_NAMED, 'studentcourse');
$where = [
    '(i.alumnocreaincidencia = :uid1 OR i.alumnoasociado = :uid2)',
    "i.cursoid {$courseinsql}",
];
$params = $courseparams + ['uid1' => $USER->id, 'uid2' => $USER->id];
if ($filtroCursoid > 0) {
    $where[] = 'i.cursoid = :cursoid';
    $params['cursoid'] = $filtroCursoid;
}
if ($filtroGravedad !== '') {
    $where[] = 'i.gravedad = :gravedad';
    $params['gravedad'] = $filtroGravedad;
}
if ($filtroEstado !== '') {
    $where[] = 'i.estado = :estado';
    $params['estado'] = $filtroEstado;
}

$registros = $DB->get_records_sql(
    "SELECT i.*, c.shortname AS cursosname, c.fullname AS cursofullname,
            up.firstname AS prof_firstname, up.lastname AS prof_lastname
       FROM {local_incidencias} i
  LEFT JOIN {course} c ON c.id = i.cursoid
  LEFT JOIN {user} up ON up.id = i.profesorcreaincidencia
      WHERE " . implode(' AND ', $where) . "
   ORDER BY i.timecreated DESC",
    $params
);

$cursos = $DB->get_records_sql(
    "SELECT id, shortname, fullname
       FROM {course}
      WHERE id {$courseinsql}
   ORDER BY shortname ASC, fullname ASC",
    $courseparams
);

echo $OUTPUT->header();
$crearUrl = new moodle_url('/local/incidencias/alumno/crear.php');
$formUrl = new moodle_url('/local/incidencias/alumno/index.php');
echo html_writer::start_div('container-fluid py-3');
echo html_writer::start_div('d-flex justify-content-between align-items-center flex-wrap mb-3');
echo html_writer::tag(
    'p',
    get_string('student_greeting', 'local_incidencias', fullname($USER)),
    ['class' => 'text-muted mb-2 mb-md-0']
);
echo html_writer::link($crearUrl, '+ ' . get_string('new_followup', 'local_incidencias'), ['class' => 'btn btn-primary']);
echo html_writer::end_div();

echo html_writer::start_tag('form', [
    'method' => 'get',
    'action' => $formUrl->out(false),
    'class' => 'card card-body bg-light mb-4',
]);
echo html_writer::start_div('row align-items-end');
echo html_writer::start_div('col-md-4 mb-2 mb-md-0');
echo html_writer::tag('label', get_string('course', 'local_incidencias'), ['for' => 'filtro-curso', 'class' => 'font-weight-bold']);
$cursoOptions = [0 => get_string('all_courses', 'local_incidencias')];
foreach ($cursos as $curso) {
    $cursoOptions[(int)$curso->id] = format_string($curso->shortname ?: $curso->fullname);
}
echo html_writer::select($cursoOptions, 'cursoid', $filtroCursoid, false, [
    'id' => 'filtro-curso', 'class' => 'form-control custom-select',
]);
echo html_writer::end_div();
echo html_writer::start_div('col-md-3 mb-2 mb-md-0');
echo html_writer::tag('label', get_string('severity_level_color', 'local_incidencias'), ['for' => 'filtro-gravedad', 'class' => 'font-weight-bold']);
echo html_writer::select($gravedadesValidas, 'gravedad', $filtroGravedad, false, [
    'id' => 'filtro-gravedad', 'class' => 'form-control custom-select',
]);
echo html_writer::end_div();
echo html_writer::start_div('col-md-3 mb-2 mb-md-0');
echo html_writer::tag('label', get_string('status', 'local_incidencias'), ['for' => 'filtro-estado', 'class' => 'font-weight-bold']);
echo html_writer::select($estadosValidos, 'estado', $filtroEstado, false, [
    'id' => 'filtro-estado', 'class' => 'form-control custom-select',
]);
echo html_writer::end_div();
echo html_writer::start_div('col-md-2');
echo html_writer::tag('button', get_string('filter', 'local_incidencias'), ['type' => 'submit', 'class' => 'btn btn-secondary btn-block']);
echo html_writer::end_div();
echo html_writer::end_div();
echo html_writer::end_tag('form');

if (empty($registros)) {
    echo $OUTPUT->notification(
        get_string('student_empty', 'local_incidencias'),
        \core\output\notification::NOTIFY_INFO
    );
} else {
    $table = new html_table();
    $table->head = [
        get_string('date', 'local_incidencias'),
        get_string('course', 'local_incidencias'),
        get_string('severity', 'local_incidencias'),
        get_string('status', 'local_incidencias'),
        get_string('registered_by', 'local_incidencias'),
        get_string('detail', 'local_incidencias'),
    ];
    $table->attributes['class'] = 'table table-striped table-hover generaltable';
    foreach ($registros as $reg) {
        $gravedad = $reg->gravedad === 'media' ? 'moderada' : $reg->gravedad;
        if ($gravedad === 'grave') {
            $badgeGravedad = html_writer::tag('span', get_string('severity_red_priority', 'local_incidencias'), ['class' => 'badge badge-danger p-2']);
        } else if ($gravedad === 'moderada') {
            $badgeGravedad = html_writer::tag('span', get_string('severity_yellow_observation', 'local_incidencias'), ['class' => 'badge badge-warning p-2']);
        } else {
            $badgeGravedad = html_writer::tag('span', get_string('severity_green_normal', 'local_incidencias'), ['class' => 'badge badge-success p-2']);
        }
        $estadoTexto = $estadosValidos[$reg->estado] ?? ucfirst(str_replace('_', ' ', $reg->estado));
        if (!empty($reg->alumnocreaincidencia) && (int)$reg->alumnocreaincidencia === (int)$USER->id) {
            $origen = get_string('student_registered_by_you', 'local_incidencias');
        } else if (!empty($reg->profesorcreaincidencia)) {
            $nombreProf = trim($reg->prof_firstname . ' ' . $reg->prof_lastname);
            $origen = get_string('student_registered_by_teacher', 'local_incidencias')
                . ($nombreProf !== '' ? ': ' . s($nombreProf) : '');
        } else {
            $origen = get_string('student_registered_by_centre', 'local_incidencias');
        }
        $curso = format_string($reg->cursosname ?: $reg->cursofullname);
        $detalle = preg_replace('/^\[Reportado por:.*?\]\s*/u', '', (string)$reg->incidencias);
        $table->data[] = [
            userdate($reg->timecreated, '%d/%m/%Y %H:%M'),
            $curso,
            $badgeGravedad,
            s($estadoTexto),
            $origen,
            s(trim(strip_tags($detalle))),
        ];
    }
    echo html_writer::table($table);
}

echo html_writer::end_div();
echo $OUTPUT->footer();
