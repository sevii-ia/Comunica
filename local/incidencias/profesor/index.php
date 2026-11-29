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

require_once(__DIR__ . '/config.php');
require_once(__DIR__ . '/queries.php');
require_once(__DIR__ . '/dashboard.php');

local_incidencias_require_profesor();

$context = context_system::instance();
$PAGE->set_context($context);
$PAGE->set_url(new moodle_url('/local/incidencias/profesor/index.php'));
$PAGE->set_title(get_string('teacher_dashboard_title', 'local_incidencias'));
$PAGE->set_heading('');
$csspath = __DIR__ . '/style.css';
$version = file_exists($csspath) ? filemtime($csspath) : 1;
$PAGE->requires->css(new moodle_url('/local/incidencias/profesor/style.css', ['v' => $version]));

$curso = optional_param('cursoid', 0, PARAM_INT);
$color = optional_param('color', '', PARAM_ALPHA);
$quickcurso = optional_param('quickcursoid', -1, PARAM_INT);
$quickbusqueda = trim(optional_param('quickq', '', PARAM_TEXT));
if ($quickcurso < 0) {
    $quickcurso = $curso;
}

$data = local_incidencias_dashboard_data(
    $USER,
    is_siteadmin($USER->id),
    $curso,
    $color,
    $quickcurso,
    $quickbusqueda
);

echo $OUTPUT->header();
echo $OUTPUT->render_from_template('local_incidencias/profesor/profesor_dashboard', $data);
echo $OUTPUT->footer();

