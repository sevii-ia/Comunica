<?php
require_once(__DIR__ . '/../../../config.php');
require_once(__DIR__ . '/../lib.php');

local_incidencias_require_profesor();

$id = required_param('id', PARAM_INT);
$returncurso = optional_param('returncurso', 0, PARAM_INT);
$returncolor = optional_param('returncolor', '', PARAM_ALPHA);

$record = $DB->get_record_sql(
    "SELECT i.*, c.shortname AS cursosname, c.fullname AS cursofullname,
            ua.firstname AS alumno_firstname, ua.lastname AS alumno_lastname,
            up.firstname AS prof_firstname, up.lastname AS prof_lastname,
            uas.firstname AS asoc_firstname, uas.lastname AS asoc_lastname
       FROM {local_incidencias} i
  LEFT JOIN {course} c ON c.id = i.cursoid
  LEFT JOIN {user} ua ON ua.id = i.alumnocreaincidencia
  LEFT JOIN {user} up ON up.id = i.profesorcreaincidencia
  LEFT JOIN {user} uas ON uas.id = i.alumnoasociado
      WHERE i.id = :id",
    ['id' => $id]
);

if (!$record) {
    local_incidencias_throw_generic_detail_access();
}

local_incidencias_require_detail_access((int)$record->cursoid);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_sesskey();

    $action = required_param('action', PARAM_ALPHA);
    if ($action !== 'status') {
        throw new moodle_exception('invaliddata', 'error');
    }

    // Re-read before changing state, then enforce the transition against the
    // current row rather than trusting a stale dashboard form.
    $current = $DB->get_record('local_incidencias', ['id' => $id]);
    if (!$current) {
        local_incidencias_throw_generic_detail_access();
    }
    local_incidencias_require_detail_access((int)$current->cursoid);
    $postedcurrent = required_param('estadoactual', PARAM_ALPHANUMEXT);
    $requested = required_param('estado', PARAM_ALPHANUMEXT);

    if ($postedcurrent !== $current->estado
            || !local_incidencias_validate_transition($current->estado, $requested)) {
        throw new moodle_exception(
            'invaliddata',
            'error',
            new moodle_url('/local/incidencias/profesor/incidencia.php', ['id' => $id]),
            'El estado cambió o la transición solicitada no está permitida.'
        );
    }

    $updated = local_incidencias_update_lifecycle_record(
        'local_incidencias',
        $id,
        $current->estado,
        $requested,
        (int)$USER->id
    );
    if (!$updated) {
        redirect(
            new moodle_url('/local/incidencias/profesor/incidencia.php', [
                'id' => $id,
                'returncurso' => $returncurso,
                'returncolor' => $returncolor,
            ]),
            'El registro cambió. Recarga la página y vuelve a intentarlo.',
            null,
            \core\output\notification::NOTIFY_WARNING
        );
    }

    redirect(
        new moodle_url('/local/incidencias/profesor/incidencia.php', [
            'id' => $id,
            'returncurso' => $returncurso,
            'returncolor' => $returncolor,
        ]),
        'Estado actualizado correctamente.',
        null,
        \core\output\notification::NOTIFY_SUCCESS
    );
}

$PAGE->set_context(context_system::instance());
$PAGE->set_url(new moodle_url('/local/incidencias/profesor/incidencia.php', ['id' => $id]));
$PAGE->set_title('Gestionar incidencia');
$PAGE->set_heading('Gestionar incidencia');
$csspath = __DIR__ . '/style.css';
$PAGE->requires->css(new moodle_url('/local/incidencias/profesor/style.css', [
    'v' => file_exists($csspath) ? filemtime($csspath) : 1,
]));

$student = '';
if (!empty($record->alumnoasociado)) {
    $student = trim($record->asoc_firstname . ' ' . $record->asoc_lastname);
} elseif (!empty($record->alumnocreaincidencia)) {
    $student = trim($record->alumno_firstname . ' ' . $record->alumno_lastname);
}
$creator = !empty($record->profesorcreaincidencia)
    ? 'Docente: ' . trim($record->prof_firstname . ' ' . $record->prof_lastname)
    : (!empty($record->alumnocreaincidencia)
        ? 'Alumno: ' . trim($record->alumno_firstname . ' ' . $record->alumno_lastname)
        : 'No identificado');
$student = $student ?: 'No identificado';
$transitions = local_incidencias_allowed_transitions()[$record->estado] ?? [];

echo $OUTPUT->header();
echo html_writer::start_tag('main', ['class' => 'teacher-dashboard incident-detail', 'aria-labelledby' => 'incident-detail-title']);
echo html_writer::tag('p', 'Historial y estado', ['class' => 'teacher-dashboard__eyebrow']);
echo html_writer::tag('h2', 'Gestionar incidencia', ['id' => 'incident-detail-title']);
echo html_writer::tag('p', 'Los cambios de estado quedan registrados y requieren acceso docente al curso.', ['class' => 'teacher-dashboard__subtitle']);

$details = [
    'Alumno' => $student,
    'Curso' => (string)($record->cursosname ?: $record->cursofullname),
    'Creada' => userdate($record->timecreated, '%d/%m/%Y %H:%M'),
    'Estado actual' => local_incidencias_status_label($record->estado),
    'Gravedad' => ucfirst((string)$record->gravedad),
    'Creador' => $creator,
];
if (!empty($record->timemodified)) {
    $details['Último cambio'] = userdate($record->timemodified, '%d/%m/%Y %H:%M');
}
if (!empty($record->timeresolved)) {
    $details['Resuelta'] = userdate($record->timeresolved, '%d/%m/%Y %H:%M');
}
echo html_writer::start_tag('dl', ['class' => 'incident-detail__facts']);
foreach ($details as $label => $value) {
    echo html_writer::tag('dt', $label);
    echo html_writer::tag('dd', local_incidencias_escape_plain($value));
}
echo html_writer::end_tag('dl');
echo html_writer::tag('h3', 'Texto e historial');
echo html_writer::tag('div', format_text((string)$record->incidencias, FORMAT_PLAIN), ['class' => 'incident-detail__text']);

echo html_writer::tag('h3', 'Acciones');
echo html_writer::start_div('incident-detail__actions');
foreach ($transitions as $transition) {
    $form = html_writer::start_tag('form', [
        'method' => 'post',
        'action' => (new moodle_url('/local/incidencias/profesor/incidencia.php', [
            'id' => $id,
            'returncurso' => $returncurso,
            'returncolor' => $returncolor,
        ]))->out(false),
    ]);
    $form .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
    $form .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'action', 'value' => 'status']);
    $form .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'estadoactual', 'value' => $record->estado]);
    $form .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'estado', 'value' => $transition]);
    $form .= html_writer::tag('button', local_incidencias_transition_label($record->estado, $transition), ['type' => 'submit', 'class' => 'teacher-dashboard__filter-button']);
    $form .= html_writer::end_tag('form');
    echo $form;
}
if (empty($transitions)) {
    echo html_writer::tag('p', 'No hay transiciones disponibles para este estado.', ['class' => 'dashboard-panel__note']);
}
echo html_writer::end_div();
echo html_writer::link(
    new moodle_url('/local/incidencias/profesor/index.php', [
        'cursoid' => $returncurso,
        'color' => $returncolor,
    ]),
    'Volver al panel',
    ['class' => 'alert-row__action']
);
echo html_writer::end_tag('main');
echo $OUTPUT->footer();
