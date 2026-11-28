<?php
require_once(__DIR__ . '/../../../config.php');
require_once(__DIR__ . '/../lib.php');

require_once(__DIR__ . '/config.php');
require_once(__DIR__ . '/queries.php');
require_once(__DIR__ . '/dashboard.php');

local_incidencias_require_profesor();

$context = context_system::instance();
$PAGE->set_context($context);
$PAGE->set_url(new moodle_url('/local/incidencias/profesor/index.php'));
$PAGE->set_title(get_string('teacher_dashboard_title', 'local_incidencias'));
$PAGE->set_heading(get_string('teacher_dashboard_title', 'local_incidencias'));
$csspath = __DIR__ . '/style.css';
$version = file_exists($csspath) ? filemtime($csspath) : 1;
$PAGE->requires->css(new moodle_url('/local/incidencias/profesor/style.css', ['v' => $version]));

$curso = optional_param('cursoid', 0, PARAM_INT);
$color = optional_param('color', '', PARAM_ALPHA);

$data = local_incidencias_dashboard_data(
    $USER,
    is_siteadmin($USER->id),
    $curso,
    $color
);

echo $OUTPUT->header();
echo $OUTPUT->render_from_template('local_incidencias/profesor/profesor_dashboard', $data);
echo $OUTPUT->footer();

