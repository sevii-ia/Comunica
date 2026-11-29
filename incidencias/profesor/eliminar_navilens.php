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
local_incidencias_require_delete_access();

$id = required_param('id', PARAM_INT);
$action = required_param('action', PARAM_ALPHA);
$returncurso = optional_param('returncurso', 0, PARAM_INT);
$returncolor = optional_param('returncolor', '', PARAM_ALPHA);

$returnurl = new moodle_url('/local/incidencias/profesor/index.php', [
    'cursoid' => $returncurso,
    'color' => $returncolor,
]);

$record = $DB->get_record('local_incidencias_navilens', ['id' => $id], 'id');
if (!$record) {
    local_incidencias_throw_generic_detail_access();
}

if ($action === 'delete') {
    local_incidencias_require_delete_access();
    $current = $DB->get_record('local_incidencias_navilens', ['id' => $id], 'id');
    if (!$current) {
        local_incidencias_throw_generic_detail_access();
    }
    $DB->delete_records('local_incidencias_navilens', ['id' => $id]);
    redirect(
        $returnurl,
        get_string('navilens_deleted', 'local_incidencias'),
        null,
        \core\output\notification::NOTIFY_SUCCESS
    );
}

if ($action !== 'confirm') {
    throw new moodle_exception('invaliddata', 'error');
}

$PAGE->set_context(context_system::instance());
$PAGE->set_url(new moodle_url('/local/incidencias/profesor/eliminar_navilens.php', [
    'id' => $id,
    'returncurso' => $returncurso,
    'returncolor' => $returncolor,
]));
$PAGE->set_title(get_string('navilens_delete_title', 'local_incidencias'));
$PAGE->set_heading('');
$csspath = __DIR__ . '/style.css';
$PAGE->requires->css(new moodle_url('/local/incidencias/profesor/style.css', [
    'v' => file_exists($csspath) ? filemtime($csspath) : 1,
]));

$actionurl = new moodle_url('/local/incidencias/profesor/eliminar_navilens.php', [
    'id' => $id,
    'returncurso' => $returncurso,
    'returncolor' => $returncolor,
]);

echo $OUTPUT->header();
echo html_writer::start_tag('main', [
    'class' => 'teacher-dashboard incident-detail',
    'aria-labelledby' => 'delete-navilens-title',
]);
echo html_writer::tag('p', get_string('navilens_anonymous_report', 'local_incidencias'), [
    'class' => 'teacher-dashboard__eyebrow',
]);
echo html_writer::tag('h1', get_string('navilens_delete_title', 'local_incidencias'), [
    'id' => 'delete-navilens-title',
]);
echo html_writer::tag('p', get_string('navilens_delete_question', 'local_incidencias'));
echo html_writer::tag('p', get_string('navilens_delete_warning', 'local_incidencias'), [
    'class' => 'dashboard-panel__note',
]);

$form = html_writer::start_tag('form', [
    'method' => 'post',
    'action' => $actionurl->out(false),
    'class' => 'incident-detail__actions',
]);
$form .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'id', 'value' => $id]);
$form .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'action', 'value' => 'delete']);
$form .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'returncurso', 'value' => $returncurso]);
$form .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'returncolor', 'value' => $returncolor]);
$form .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
$form .= html_writer::tag('button', get_string('navilens_delete', 'local_incidencias'), [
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
