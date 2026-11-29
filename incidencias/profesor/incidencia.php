<?php
/**
 * Comunica+ local Moodle plugin component.
 *
 * @package    local_incidencias
 * @copyright  2026 Comunica+
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
require_once(__DIR__ . '/../../../config.php');
require_once(__DIR__ . '/../lib.php');

local_incidencias_require_profesor();

$id = required_param('id', PARAM_INT);
$returncurso = optional_param('returncurso', 0, PARAM_INT);
$returncolor = optional_param('returncolor', '', PARAM_ALPHA);
$returnestado = optional_param('returnestado', '', PARAM_ALPHANUMEXT);
$returnpage = optional_param('returnpage', 'index', PARAM_ALPHA);
$returnpagina = max(0, optional_param('returnpagina', 0, PARAM_INT));
$returnpage = $returnpage === 'historial' ? 'historial' : 'index';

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
            get_string('status_transition_invalid', 'local_incidencias')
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
                'returnestado' => $returnestado,
                'returnpage' => $returnpage,
                'returnpagina' => $returnpagina,
            ]),
            get_string('record_changed_retry', 'local_incidencias'),
            null,
            \core\output\notification::NOTIFY_WARNING
        );
    }

    redirect(
        new moodle_url('/local/incidencias/profesor/incidencia.php', [
            'id' => $id,
            'returncurso' => $returncurso,
            'returncolor' => $returncolor,
            'returnestado' => $returnestado,
            'returnpage' => $returnpage,
            'returnpagina' => $returnpagina,
        ]),
        get_string('status_updated', 'local_incidencias'),
        null,
        \core\output\notification::NOTIFY_SUCCESS
    );
}

$PAGE->set_context(context_system::instance());
$PAGE->set_url(new moodle_url('/local/incidencias/profesor/incidencia.php', ['id' => $id]));
$PAGE->set_title(get_string('incident_manage_title', 'local_incidencias'));
$PAGE->set_heading('');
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
    ? get_string('teacher_to_student', 'local_incidencias', trim($record->prof_firstname . ' ' . $record->prof_lastname))
    : (!empty($record->alumnocreaincidencia)
        ? get_string('student_to_student', 'local_incidencias', trim($record->alumno_firstname . ' ' . $record->alumno_lastname))
        : get_string('unidentified', 'local_incidencias'));
$student = $student ?: get_string('unidentified', 'local_incidencias');
$transitions = local_incidencias_allowed_transitions()[$record->estado] ?? [];

echo $OUTPUT->header();
echo html_writer::start_tag('main', ['class' => 'teacher-dashboard incident-detail', 'aria-labelledby' => 'incident-detail-title']);
echo html_writer::tag('p', get_string('incident_history_status', 'local_incidencias'), ['class' => 'teacher-dashboard__eyebrow']);
echo html_writer::tag('h1', get_string('incident_manage_title', 'local_incidencias'), ['id' => 'incident-detail-title']);
echo html_writer::tag('p', get_string('incident_manage_subtitle', 'local_incidencias'), ['class' => 'teacher-dashboard__subtitle']);

$details = [
    get_string('student', 'local_incidencias') => $student,
    get_string('course', 'local_incidencias') => (string)($record->cursosname ?: $record->cursofullname),
    get_string('created', 'local_incidencias') => userdate($record->timecreated, '%d/%m/%Y %H:%M'),
    get_string('current_status', 'local_incidencias') => local_incidencias_status_label($record->estado),
    get_string('severity', 'local_incidencias') => local_incidencias_severity_label((string)$record->gravedad),
    get_string('creator', 'local_incidencias') => $creator,
];
if (!empty($record->timemodified)) {
    $details[get_string('last_change', 'local_incidencias')] = userdate($record->timemodified, '%d/%m/%Y %H:%M');
}
if (!empty($record->timeresolved)) {
    $details[get_string('resolved_at', 'local_incidencias')] = userdate($record->timeresolved, '%d/%m/%Y %H:%M');
}
echo html_writer::start_tag('dl', ['class' => 'incident-detail__facts']);
foreach ($details as $label => $value) {
    echo html_writer::tag('dt', $label);
    echo html_writer::tag('dd', local_incidencias_escape_plain($value));
}
echo html_writer::end_tag('dl');
echo html_writer::tag('h2', get_string('incident_text_history', 'local_incidencias'));
echo html_writer::tag('div', format_text((string)$record->incidencias, FORMAT_PLAIN), ['class' => 'incident-detail__text']);

echo html_writer::tag('h2', get_string('incident_actions', 'local_incidencias'));
echo html_writer::start_div('incident-detail__actions');
foreach ($transitions as $transition) {
    $form = html_writer::start_tag('form', [
        'method' => 'post',
        'action' => (new moodle_url('/local/incidencias/profesor/incidencia.php', [
            'id' => $id,
            'returncurso' => $returncurso,
            'returncolor' => $returncolor,
            'returnestado' => $returnestado,
            'returnpage' => $returnpage,
            'returnpagina' => $returnpagina,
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
    echo html_writer::tag('p', get_string('incident_no_transitions', 'local_incidencias'), ['class' => 'dashboard-panel__note']);
}
if (is_siteadmin($USER->id)) {
    $deleteurl = new moodle_url('/local/incidencias/profesor/eliminar.php', [
        'id' => $id,
        'returnpage' => $returnpage,
        'returncurso' => $returncurso,
        'returncolor' => $returncolor,
        'returnestado' => $returnestado,
        'returnpagina' => $returnpagina,
    ]);
    $deleteform = html_writer::start_tag('form', [
        'method' => 'post',
        'action' => $deleteurl->out(false),
        'class' => 'dashboard-delete-form',
    ]);
    $deleteform .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'id', 'value' => $id]);
    $deleteform .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'action', 'value' => 'confirm']);
    $deleteform .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
    $deleteform .= html_writer::tag('button', get_string('delete_short', 'local_incidencias'), [
        'type' => 'submit',
        'class' => 'dashboard-delete-button',
        'aria-label' => get_string('delete_incident', 'local_incidencias'),
    ]);
    $deleteform .= html_writer::end_tag('form');
    echo $deleteform;
}
echo html_writer::end_div();
if ($returnpage === 'historial') {
    $backurl = new moodle_url('/local/incidencias/profesor/historial.php', [
        'cursoid' => $returncurso,
        'color' => $returncolor,
        'estado' => $returnestado,
        'page' => $returnpagina,
    ]);
} else {
    $backurl = new moodle_url('/local/incidencias/profesor/index.php', [
        'cursoid' => $returncurso,
        'color' => $returncolor,
    ]);
}
echo html_writer::link(
    $backurl,
    get_string('back_to_panel', 'local_incidencias'),
    ['class' => 'alert-row__action']
);
echo html_writer::end_tag('main');
echo $OUTPUT->footer();
