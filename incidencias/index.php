<?php
require_once(__DIR__ . '/../../config.php');

require_login();

$context = context_system::instance();
$PAGE->set_context($context);
$PAGE->set_url(new moodle_url('/local/incidencias/index.php'));
$PAGE->set_title('Gestión de Incidencias');
$PAGE->set_heading('Portal de Incidencias');

echo $OUTPUT->header();

echo html_writer::tag('p', 'Selecciona tu perfil para acceder al panel correspondiente:');

echo html_writer::start_div('d-flex gap-3 mt-3');
echo html_writer::link(
    new moodle_url('/local/incidencias/alumno/index.php'),
    'Entrar como Alumno',
    ['class' => 'btn btn-primary mr-2']
);
echo html_writer::link(
    new moodle_url('/local/incidencias/profesor/index.php'),
    'Entrar como Profesor',
    ['class' => 'btn btn-secondary']
);
echo html_writer::end_div();

echo $OUTPUT->footer();