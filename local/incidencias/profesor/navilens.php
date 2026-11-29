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
            get_string('navilens_assignment_saved', 'local_incidencias'),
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
            get_string('status_transition_invalid', 'local_incidencias')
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
            get_string('record_changed_retry', 'local_incidencias'),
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
        get_string('status_updated', 'local_incidencias'),
        null,
        \core\output\notification::NOTIFY_SUCCESS
    );
}

$PAGE->set_context(context_system::instance());
$PAGE->set_url(new moodle_url('/local/incidencias/profesor/navilens.php', ['id' => $id]));
$PAGE->set_title(get_string('navilens_manage_title', 'local_incidencias'));
$PAGE->set_heading('');
$csspath = __DIR__ . '/style.css';
$PAGE->requires->css(new moodle_url('/local/incidencias/profesor/style.css', [
    'v' => file_exists($csspath) ? filemtime($csspath) : 1,
]));

$cursos = $esadmin ? local_incidencias_get_courses($USER, true) : [];
$transitions = local_incidencias_allowed_transitions()[$record->estado] ?? [];
$scope = !empty($record->cursoid)
    ? ($record->cursosname ?: $record->cursofullname)
    : get_string('unassigned', 'local_incidencias');

echo $OUTPUT->header();
echo html_writer::start_tag('main', [
    'class' => 'teacher-dashboard incident-detail',
    'aria-labelledby' => 'navilens-detail-title',
]);
echo html_writer::tag('p', get_string('navilens_anonymous_report', 'local_incidencias'), ['class' => 'teacher-dashboard__eyebrow']);
echo html_writer::tag('h1', get_string('navilens_manage_title', 'local_incidencias'), ['id' => 'navilens-detail-title']);
echo html_writer::tag('p', get_string('navilens_scope_note', 'local_incidencias'), ['class' => 'teacher-dashboard__subtitle']);

$details = [
    get_string('location', 'local_incidencias') => $record->ubicacion,
    get_string('reason', 'local_incidencias') => $record->motivo,
    get_string('cause', 'local_incidencias') => $record->causa,
    get_string('course', 'local_incidencias') => $scope,
    get_string('created', 'local_incidencias') => userdate($record->timecreated, '%d/%m/%Y %H:%M'),
    get_string('current_status', 'local_incidencias') => local_incidencias_status_label($record->estado),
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
if (trim((string)$record->texto) !== '') {
    echo html_writer::tag('h2', get_string('navilens_report_text', 'local_incidencias'));
    echo html_writer::tag('div', format_text((string)$record->texto, FORMAT_PLAIN), ['class' => 'incident-detail__text']);
}

if ($esadmin) {
    echo html_writer::tag('h2', get_string('navilens_scope_assignment', 'local_incidencias'));
    $options = ['' => get_string('select_course', 'local_incidencias')];
    foreach ($cursos as $curso) {
        $options[$curso->id] = format_string($curso->shortname ?: $curso->fullname);
    }
    echo html_writer::start_tag('form', ['method' => 'post', 'class' => 'incident-detail__assignment']);
    echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
    echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'action', 'value' => 'assign']);
    echo html_writer::label(get_string('course_destination', 'local_incidencias'), 'navilens-course');
    echo html_writer::select($options, 'cursoid', $record->cursoid ?: '', [], ['id' => 'navilens-course']);
    echo html_writer::tag('p', get_string('navilens_teacher_scope_note', 'local_incidencias'), ['class' => 'dashboard-panel__note']);
    echo html_writer::tag('button', get_string('save_assignment', 'local_incidencias'), ['type' => 'submit', 'class' => 'teacher-dashboard__filter-button']);
    echo html_writer::end_tag('form');
}

echo html_writer::tag('h2', get_string('status_actions', 'local_incidencias'));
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
if ($esadmin) {
    $deleteurl = new moodle_url('/local/incidencias/profesor/eliminar_navilens.php', [
        'id' => $id,
        'returncurso' => $returncurso,
        'returncolor' => $returncolor,
    ]);
    $deleteform = html_writer::start_tag('form', [
        'method' => 'post',
        'action' => $deleteurl->out(false),
        'class' => 'incident-detail__actions',
    ]);
    $deleteform .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'id', 'value' => $id]);
    $deleteform .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'action', 'value' => 'confirm']);
    $deleteform .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
    $deleteform .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'returncurso', 'value' => $returncurso]);
    $deleteform .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'returncolor', 'value' => $returncolor]);
    $deleteform .= html_writer::tag('button', get_string('navilens_delete', 'local_incidencias'), [
        'type' => 'submit',
        'class' => 'dashboard-delete-button',
    ]);
    $deleteform .= html_writer::end_tag('form');
    echo $deleteform;
}
echo html_writer::link(new moodle_url('/local/incidencias/profesor/index.php', [
    'cursoid' => $returncurso,
    'color' => $returncolor,
]), get_string('back_to_panel', 'local_incidencias'), ['class' => 'alert-row__action']);
echo html_writer::end_tag('main');
echo $OUTPUT->footer();
