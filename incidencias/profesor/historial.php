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

$esadmin = is_siteadmin($USER->id);
$config = local_incidencias_get_config();
$cursos = local_incidencias_get_courses($USER, $esadmin);
$curso = optional_param('cursoid', 0, PARAM_INT);
$color = optional_param('color', '', PARAM_ALPHA);
$estado = optional_param('estado', '', PARAM_ALPHANUMEXT);
$page = max(0, optional_param('page', 0, PARAM_INT));
$perpage = 20;

if ($curso > 0 && !isset($cursos[$curso])) {
    $curso = 0;
}
if (!isset($config['colores'][$color])) {
    $color = '';
}
if (!isset($config['estados'][$estado])) {
    $estado = '';
}

$total = local_incidencias_count_incidences(
    $USER,
    $esadmin,
    $curso,
    $color,
    $config['colores'],
    $estado
);
$records = local_incidencias_get_paginated_incidences(
    $USER,
    $esadmin,
    $curso,
    $color,
    $config['colores'],
    $perpage,
    $page * $perpage,
    $estado
);
$returnparams = [
    'returncurso' => $curso,
    'returncolor' => $color,
    'returnestado' => $estado,
    'returnpage' => 'historial',
    'returnpagina' => $page,
];
$avisos = local_incidencias_build_notices($records, $config, $returnparams, $esadmin);
$selectores = local_incidencias_build_selectors(
    $cursos,
    $curso,
    $config['colores'],
    $color,
    $config['estados'],
    $estado
);
$nombrecurso = $curso > 0
    ? format_string($cursos[$curso]->shortname ?: $cursos[$curso]->fullname)
    : get_string('all_courses', 'local_incidencias');
$formurl = new moodle_url('/local/incidencias/profesor/historial.php');
$pageurl = new moodle_url('/local/incidencias/profesor/historial.php', [
    'cursoid' => $curso,
    'color' => $color,
    'estado' => $estado,
]);

$PAGE->set_context(context_system::instance());
$PAGE->set_url(new moodle_url('/local/incidencias/profesor/historial.php', [
    'cursoid' => $curso,
    'color' => $color,
    'estado' => $estado,
    'page' => $page,
]));
$PAGE->set_title(get_string('history_page_title', 'local_incidencias'));
$PAGE->set_heading('');
$csspath = __DIR__ . '/style.css';
$PAGE->requires->css(new moodle_url('/local/incidencias/profesor/style.css', [
    'v' => file_exists($csspath) ? filemtime($csspath) : 1,
]));

$templatecontext = [
    'docentenombre' => fullname($USER),
    'nombrecurso' => $nombrecurso,
    'formurl' => $formurl->out(false),
    'cursos' => $selectores['cursos'],
    'colores' => $selectores['colores'],
    'estados' => $selectores['estados'],
    'totalincidencias' => $total,
    'tieneavisos' => !empty($avisos),
    'avisos' => $avisos,
    'pagination' => $OUTPUT->paging_bar($total, $page, $perpage, $pageurl),
    'volverurl' => (new moodle_url('/local/incidencias/profesor/index.php', [
        'cursoid' => $curso,
        'color' => $color,
    ]))->out(false),
];

echo $OUTPUT->header();
echo $OUTPUT->render_from_template('local_incidencias/profesor/profesor_historial', $templatecontext);
echo $OUTPUT->footer();
