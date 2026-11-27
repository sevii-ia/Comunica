<?php
require_once(__DIR__ . '/../../../config.php');

require_login();

$context = context_system::instance();
$PAGE->set_context($context);
$PAGE->set_url(new moodle_url('/local/incidencias/profesor/index.php'));
$PAGE->set_title('Panel Profesor - Incidencias');
$PAGE->set_heading('Gestión de Incidencias (Vista Profesor)');

echo $OUTPUT->header();

echo html_writer::tag('h4', 'Panel de control - ' . fullname($USER));

echo html_writer::div(
    html_writer::link(
        new moodle_url('/local/incidencias/profesor/crear.php'),
        '+ Crear incidencia',
        ['class' => 'btn btn-primary mb-4']
    ),
    'text-right'
);

$sql = "SELECT i.*, g.name AS groupname
          FROM {local_incidencias} i
     LEFT JOIN {groups} g ON g.id = i.groupid
      ORDER BY i.timecreated DESC";
$incidencias = $DB->get_records_sql($sql);

if (empty($incidencias)) {
    echo $OUTPUT->notification('No hay incidencias registradas todavía.', 'info');
} else {
    $table = new html_table();
    $table->head = ['ID', 'Grupo', 'AlumnoId', 'ProfesorId', 'Gravedad', 'Estado', 'Descripción', 'Fecha'];
    foreach ($incidencias as $inc) {
        $table->data[] = [
            $inc->id,
            $inc->groupname ?? ('Grupo #' . $inc->groupid),
            $inc->userid ?? '-',
            $inc->teacherid ?? '-',
            ucfirst($inc->gravedad),
            ucfirst(str_replace('_', ' ', $inc->estado)),
            $inc->descripcion ? format_text($inc->descripcion, FORMAT_PLAIN) : '-',
            userdate($inc->timecreated, '%d/%m/%Y %H:%M'),
        ];
    }
    echo html_writer::table($table);
}

echo $OUTPUT->footer();
