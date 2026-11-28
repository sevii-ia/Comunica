<?php
require_once(__DIR__ . '/../../../config.php');
require_once(__DIR__ . '/../lib.php');
require_once(__DIR__ . '/queries.php');

local_incidencias_require_profesor();

$id = required_param('id', PARAM_INT);
$returncurso = optional_param('returncurso', 0, PARAM_INT);
$returncolor = optional_param('returncolor', '', PARAM_ALPHA);
$esadmin = is_siteadmin($USER->id);

$loadrecord = static function() use ($DB, $id) {
    return $DB->get_record_sql(
        "SELECT n.*, c.shortname AS cursosname, c.fullname AS cursofullname,
                um.firstname AS managed_firstname, um.lastname AS managed_lastname
           FROM {local_incidencias_navilens} n
      LEFT JOIN {course} c ON c.id = n.cursoid
      LEFT JOIN {user} um ON um.id = n.managedby
          WHERE n.id = :id",
        ['id' => $id]
    );
};

$record = $loadrecord();
if (!$record) {
    local_incidencias_throw_generic_detail_access();
}
local_incidencias_require_navilens_access($record, $esadmin);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_sesskey();
    $action = required_param('action', PARAM_ALPHA);
    $current = $loadrecord();
    if (!$current) {
        local_incidencias_throw_generic_detail_access();
    }

    if ($action === 'assign') {
        if (!$esadmin) {
            local_incidencias_throw_generic_detail_access();
        }
        $cursoid = required_param('cursoid', PARAM_INT);
        if ($cursoid <= 0 || !$DB->record_exists('course', ['id' => $cursoid])) {
            throw new moodle_exception('invaliddata', 'error');
        }
        $DB->update_record('local_incidencias_navilens', (object)[
            'id' => $id,
            'cursoid' => $cursoid,
            'timemodified' => time(),
            'managedby' => (int)$USER->id,
        ]);
        redirect(
            new moodle_url('/local/incidencias/profesor/navilens.php', [
                'id' => $id,
                'returncurso' => $returncurso,
                'returncolor' => $returncolor,
            ]),
            'Aviso asignado correctamente.',
            null,
            \core\output\notification::NOTIFY_SUCCESS
        );
    }

    if ($action !== 'status') {
        throw new moodle_exception('invaliddata', 'error');
    }
    local_incidencias_require_navilens_access($current, $esadmin);
    $postedcurrent = required_param('estadoactual', PARAM_ALPHANUMEXT);
    $requested = required_param('estado', PARAM_ALPHANUMEXT);
    if ($postedcurrent !== $current->estado
            || !local_incidencias_validate_transition($current->estado, $requested)) {
        throw new moodle_exception(
            'invaliddata',
            'error',
            new moodle_url('/local/incidencias/profesor/navilens.php', ['id' => $id]),
            'El estado cambió o la transición solicitada no está permitida.'
        );
    }

    $updated = local_incidencias_update_lifecycle_record(
        'local_incidencias_navilens',
        $id,
        $current->estado,
        $requested,
        (int)$USER->id
    );
    if (!$updated) {
        redirect(
            new moodle_url('/local/incidencias/profesor/navilens.php', [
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
        new moodle_url('/local/incidencias/profesor/navilens.php', [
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
$PAGE->set_url(new moodle_url('/local/incidencias/profesor/navilens.php', ['id' => $id]));
$PAGE->set_title('Gestionar aviso NaviLens');
$PAGE->set_heading('Gestionar aviso NaviLens');
$csspath = __DIR__ . '/style.css';
$PAGE->requires->css(new moodle_url('/local/incidencias/profesor/style.css', [
    'v' => file_exists($csspath) ? filemtime($csspath) : 1,
]));

$cursos = $esadmin ? local_incidencias_get_courses($USER, true) : [];
$transitions = local_incidencias_allowed_transitions()[$record->estado] ?? [];
$scope = !empty($record->cursoid)
    ? ($record->cursosname ?: $record->cursofullname)
    : 'Sin asignar';

echo $OUTPUT->header();
echo html_writer::start_tag('main', [
    'class' => 'teacher-dashboard incident-detail',
    'aria-labelledby' => 'navilens-detail-title',
]);
echo html_writer::tag('p', 'Reporte anónimo', ['class' => 'teacher-dashboard__eyebrow']);
echo html_writer::tag('h2', 'Gestionar aviso NaviLens', ['id' => 'navilens-detail-title']);
echo html_writer::tag('p', 'Este registro no identifica a un alumno. Su alcance se asigna explícitamente por curso.', ['class' => 'teacher-dashboard__subtitle']);

$details = [
    'Ubicación' => $record->ubicacion,
    'Motivo' => $record->motivo,
    'Causa' => $record->causa,
    'Curso' => $scope,
    'Creado' => userdate($record->timecreated, '%d/%m/%Y %H:%M'),
    'Estado actual' => local_incidencias_status_label($record->estado),
];
if (!empty($record->timemodified)) {
    $details['Último cambio'] = userdate($record->timemodified, '%d/%m/%Y %H:%M');
}
if (!empty($record->timeresolved)) {
    $details['Resuelto'] = userdate($record->timeresolved, '%d/%m/%Y %H:%M');
}
echo html_writer::start_tag('dl', ['class' => 'incident-detail__facts']);
foreach ($details as $label => $value) {
    echo html_writer::tag('dt', $label);
    echo html_writer::tag('dd', local_incidencias_escape_plain($value));
}
echo html_writer::end_tag('dl');
if (trim((string)$record->texto) !== '') {
    echo html_writer::tag('h3', 'Texto del reporte');
    echo html_writer::tag('div', format_text((string)$record->texto, FORMAT_PLAIN), ['class' => 'incident-detail__text']);
}

if ($esadmin) {
    echo html_writer::tag('h3', 'Asignación de alcance');
    $options = ['' => 'Selecciona un curso'];
    foreach ($cursos as $curso) {
        $options[$curso->id] = format_string($curso->shortname ?: $curso->fullname);
    }
    echo html_writer::start_tag('form', ['method' => 'post', 'class' => 'incident-detail__assignment']);
    echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
    echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'action', 'value' => 'assign']);
    echo html_writer::label('Curso destino', 'navilens-course');
    echo html_writer::select($options, 'cursoid', $record->cursoid ?: '', [], ['id' => 'navilens-course']);
    echo html_writer::tag('p', 'Los docentes autorizados en el curso asignado podrán gestionar el aviso.', ['class' => 'dashboard-panel__note']);
    echo html_writer::tag('button', 'Guardar asignación', ['type' => 'submit', 'class' => 'teacher-dashboard__filter-button']);
    echo html_writer::end_tag('form');
}

echo html_writer::tag('h3', 'Acciones de estado');
echo html_writer::start_div('incident-detail__actions');
foreach ($transitions as $transition) {
    $form = html_writer::start_tag('form', ['method' => 'post']);
    $form .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
    $form .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'action', 'value' => 'status']);
    $form .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'estadoactual', 'value' => $record->estado]);
    $form .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'estado', 'value' => $transition]);
    $form .= html_writer::tag('button', local_incidencias_transition_label($record->estado, $transition), ['type' => 'submit', 'class' => 'teacher-dashboard__filter-button']);
    $form .= html_writer::end_tag('form');
    echo $form;
}
echo html_writer::end_div();
echo html_writer::link(new moodle_url('/local/incidencias/profesor/index.php', [
    'cursoid' => $returncurso,
    'color' => $returncolor,
]), 'Volver al panel', ['class' => 'alert-row__action']);
echo html_writer::end_tag('main');
echo $OUTPUT->footer();
