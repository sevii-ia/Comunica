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
local_incidencias_require_student();

$studentcourseids = local_incidencias_get_student_course_ids((int)$USER->id);
$cursosAlumno = [];
if (!empty($studentcourseids)) {
    [$courseinsql, $courseparams] = $DB->get_in_or_equal(
        $studentcourseids,
        SQL_PARAMS_NAMED,
        'studentcourse'
    );
    $cursosAlumno = $DB->get_records_sql(
        "SELECT id, shortname, fullname
           FROM {course}
          WHERE id {$courseinsql}
       ORDER BY shortname ASC, fullname ASC",
        $courseparams
    );
}

$primerCurso = !empty($cursosAlumno) ? reset($cursosAlumno) : null;
$cursoDefaultId = $primerCurso ? (int)$primerCurso->id : 0;
$cursoid = optional_param('cursoid', $cursoDefaultId, PARAM_INT);
if (!isset($cursosAlumno[$cursoid])) {
    $cursoid = $cursoDefaultId;
}

$initialMood = optional_param('initialmood', '', PARAM_ALPHA);
if (!in_array($initialMood, ['green', 'yellow', 'red'], true)) {
    $initialMood = '';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_sesskey();

    $cursoid = required_param('cursoid', PARAM_INT);
    if (!in_array($cursoid, $studentcourseids, true)) {
        throw new moodle_exception(
            'nopermissions',
            'error',
            new moodle_url('/'),
            get_string('permission_selected_course', 'local_incidencias')
        );
    }

    $gravedad = required_param('gravedad', PARAM_ALPHA);
    $historia = trim(required_param('historia', PARAM_TEXT));
    $comentario = trim(optional_param('comentario', '', PARAM_TEXT));
    if ($gravedad === 'media') {
        $gravedad = 'moderada';
    }
    if (!in_array($gravedad, ['leve', 'moderada', 'grave'], true)) {
        $gravedad = 'leve';
    }
    if ($comentario !== '') {
        $historia .= ' Nota del alumno: ' . $comentario;
    }

    if ($historia !== '') {
        $registro = (object)[
            'cursoid' => $cursoid,
            'profesorcreaincidencia' => null,
            'alumnocreaincidencia' => (int)$USER->id,
            'alumnoasociado' => (int)$USER->id,
            'incidencias' => $historia,
            'gravedad' => $gravedad,
            'estado' => 'abierta',
            'timecreated' => time(),
        ];
        $DB->insert_record('local_incidencias', $registro);
        redirect(
            new moodle_url('/local/incidencias/alumno/index.php'),
            get_string('student_create_saved', 'local_incidencias'),
            null,
            \core\output\notification::NOTIFY_SUCCESS
        );
    }
}

$PAGE->set_context(context_system::instance());
$PAGE->set_url(new moodle_url('/local/incidencias/alumno/crear.php'));
$PAGE->set_title(get_string('student_today_title', 'local_incidencias'));
$PAGE->set_heading('');
$PAGE->add_body_class('faro-alumno-full');

$csspath = __DIR__ . '/../profesor/style.css';
$PAGE->requires->css(new moodle_url('/local/incidencias/profesor/style.css', [
    'v' => file_exists($csspath) ? filemtime($csspath) : 1,
]));
$alumnocsspath = __DIR__ . '/style.css';
$PAGE->requires->css(new moodle_url('/local/incidencias/alumno/style.css', [
    'v' => file_exists($alumnocsspath) ? filemtime($alumnocsspath) : 1,
]));
local_incidencias_require_js_strings();

if (empty($cursosAlumno)) {
    echo $OUTPUT->header();
    echo $OUTPUT->notification(
        get_string('student_no_courses', 'local_incidencias'),
        \core\output\notification::NOTIFY_WARNING
    );
    echo $OUTPUT->footer();
    exit;
}

$cursosLista = [];
foreach ($cursosAlumno as $curso) {
    $cursosLista[] = [
        'courseid' => (int)$curso->id,
        'label' => format_string($curso->shortname ?: $curso->fullname),
    ];
}
$cursoActivo = $cursosAlumno[$cursoid] ?? $primerCurso;

$templatecontext = [
    'contentlang' => current_language(),
    'nombrealumno' => fullname($USER),
    'curso' => format_string($cursoActivo->shortname ?: $cursoActivo->fullname),
    'tienecursos' => count($cursosLista) > 1,
    'cursos' => $cursosLista,
    'volverurl' => (new moodle_url('/local/incidencias/alumno/index.php'))->out(false),
    'actionurl' => (new moodle_url('/local/incidencias/alumno/crear.php'))->out(false),
    'sesskey' => sesskey(),
    'cursoid' => $cursoid,
    'initialmood' => $initialMood,
];

echo $OUTPUT->header();
echo html_writer::script("(function(){var n=document.querySelector('nav.navbar');"
    . "var h=n?n.getBoundingClientRect().bottom:0;"
    . "document.documentElement.style.setProperty('--faro-nav',h+'px');})();");
echo $OUTPUT->render_from_template('local_incidencias/alumno/alumno_seguimiento', $templatecontext);
echo $OUTPUT->footer();
