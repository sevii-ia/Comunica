<?php
require_once(__DIR__ . '/../../../config.php');

require_login();

$context = context_system::instance();
$PAGE->set_context($context);
$PAGE->set_url(new moodle_url('/local/incidencias/profesor/crear.php'));
$PAGE->set_title('Nueva Incidencia - Profesor');
$PAGE->set_heading('Crear Incidencia (Profesor)');

$urlvolver = new moodle_url('/local/incidencias/profesor/index.php');
$mform = new \local_incidencias\form\incidencia_form(null, ['perfil' => 'profesor']);

if ($mform->is_cancelled()) {
    redirect($urlvolver);
} else if ($data = $mform->get_data()) {
    $record = new stdClass();
    $record->groupid     = (int)$data->groupid;
    $record->gravedad    = $data->gravedad;
    $record->estado      = $data->estado;
    $record->descripcion = !empty($data->descripcion) ? trim($data->descripcion) : null;
    $record->userid      = null;
    $record->teacherid   = (!empty($data->teacherid) && $DB->record_exists('user', ['id' => (int)$data->teacherid]))
                           ? (int)$data->teacherid
                           : null;
    $record->timecreated = time();

    $DB->insert_record('local_incidencias', $record);

    redirect($urlvolver, 'Incidencia creada correctamente.', null, \core\output\notification::NOTIFY_SUCCESS);
}

echo $OUTPUT->header();
$mform->display();
echo $OUTPUT->footer();