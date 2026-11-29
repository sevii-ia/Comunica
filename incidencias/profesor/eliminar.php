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

require_login();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    throw new moodle_exception('invaliddata', 'error');
}

require_sesskey();

// The admin check is repeated for both the confirmation and delete POSTs.
local_incidencias_require_delete_access();

$id = required_param('id', PARAM_INT);
$action = required_param('action', PARAM_ALPHA);
$returnpage = optional_param('returnpage', 'index', PARAM_ALPHA);
$returncurso = optional_param('returncurso', 0, PARAM_INT);
$returncolor = optional_param('returncolor', '', PARAM_ALPHA);
$returnestado = optional_param('returnestado', '', PARAM_ALPHANUMEXT);
$returnpagina = max(0, optional_param('returnpagina', 0, PARAM_INT));

$record = $DB->get_record('local_incidencias', ['id' => $id], 'id, cursoid');
if (!$record) {
    local_incidencias_throw_generic_detail_access();
}

$returnpage = $returnpage === 'historial' ? 'historial' : 'index';
if ($returnpage === 'historial') {
    $returnurl = new moodle_url('/local/incidencias/profesor/historial.php', [
        'cursoid' => $returncurso,
        'color' => $returncolor,
        'estado' => $returnestado,
        'page' => $returnpagina,
    ]);
} else {
    $returnurl = new moodle_url('/local/incidencias/profesor/index.php', [
        'cursoid' => $returncurso,
        'color' => $returncolor,
    ]);
}

if ($action === 'delete') {
    // Re-check the actor and the row immediately before the destructive write.
    local_incidencias_require_delete_access();
    $current = $DB->get_record('local_incidencias', ['id' => $id], 'id');
    if (!$current) {
        local_incidencias_throw_generic_detail_access();
    }
    $DB->delete_records('local_incidencias', ['id' => $id]);
    redirect(
        $returnurl,
        get_string('incident_deleted', 'local_incidencias'),
        null,
        \core\output\notification::NOTIFY_SUCCESS
    );
}

if ($action !== 'confirm') {
    throw new moodle_exception('invaliddata', 'error');
}

$PAGE->set_context(context_system::instance());
$PAGE->set_url(new moodle_url('/local/incidencias/profesor/eliminar.php', [
    'id' => $id,
    'returnpage' => $returnpage,
    'returncurso' => $returncurso,
    'returncolor' => $returncolor,
    'returnestado' => $returnestado,
    'returnpagina' => $returnpagina,
]));
$PAGE->set_title(get_string('delete_incident_title', 'local_incidencias'));
$PAGE->set_heading('');
$csspath = __DIR__ . '/style.css';
$PAGE->requires->css(new moodle_url('/local/incidencias/profesor/style.css', [
    'v' => file_exists($csspath) ? filemtime($csspath) : 1,
]));

$actionurl = new moodle_url('/local/incidencias/profesor/eliminar.php', [
    'id' => $id,
    'returnpage' => $returnpage,
    'returncurso' => $returncurso,
    'returncolor' => $returncolor,
    'returnestado' => $returnestado,
    'returnpagina' => $returnpagina,
]);

echo $OUTPUT->header();
echo html_writer::start_tag('main', [
    'class' => 'teacher-dashboard incident-detail',
    'aria-labelledby' => 'delete-incident-title',
]);
echo html_writer::tag('p', get_string('incident_history_status', 'local_incidencias'), [
    'class' => 'teacher-dashboard__eyebrow',
]);
echo html_writer::tag('h1', get_string('delete_incident_title', 'local_incidencias'), [
    'id' => 'delete-incident-title',
]);
echo html_writer::tag('p', get_string('delete_incident_question', 'local_incidencias'));
echo html_writer::tag('p', get_string('delete_incident_warning', 'local_incidencias'), [
    'class' => 'dashboard-panel__note',
]);

$form = html_writer::start_tag('form', [
    'method' => 'post',
    'action' => $actionurl->out(false),
    'class' => 'incident-detail__actions',
]);
$form .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'id', 'value' => $id]);
$form .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'action', 'value' => 'delete']);
$form .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
$form .= html_writer::tag('button', get_string('delete_short', 'local_incidencias'), [
    'type' => 'submit',
    'class' => 'teacher-dashboard__filter-button dashboard-delete-button',
]);
$form .= html_writer::link(
    $returnurl,
    get_string('cancel', 'local_incidencias'),
    ['class' => 'alert-row__action']
);
$form .= html_writer::end_tag('form');
echo $form;
echo html_writer::end_tag('main');
echo $OUTPUT->footer();
