<?php
require_once(__DIR__ . '/../../../config.php');

require_login();

$context = context_system::instance();
$PAGE->set_context($context);
$PAGE->set_url(new moodle_url('/local/incidencias/alumno/crear.php'));
$PAGE->set_title('Nueva Incidencia - Alumno');
$PAGE->set_heading('Crear Incidencia (Alumno)');

$urlvolver = new moodle_url('/local/incidencias/alumno/index.php');
$mform = new \local_incidencias\form\incidencia_form(null, ['perfil' => 'alumno']);

if ($mform->is_cancelled()) {
    redirect($urlvolver);
} else if ($data = $mform->get_data()) {
    $record = new stdClass();
    $record->groupid     = (int)$data->groupid;
    $record->gravedad    = $data->gravedad;
    $record->estado      = $data->estado;
    $record->descripcion = !empty($data->descripcion) ? trim($data->descripcion) : null;
    $record->userid      = (!empty($data->userid) && $DB->record_exists('user', ['id' => (int)$data->userid]))
                           ? (int)$data->userid
                           : null;
    $record->teacherid   = null;
    $record->timecreated = time();

    $DB->insert_record('local_incidencias', $record);

    redirect($urlvolver, 'Incidencia creada correctamente.', null, \core\output\notification::NOTIFY_SUCCESS);
}

echo $OUTPUT->header();
$mform->display();
echo $OUTPUT->footer();