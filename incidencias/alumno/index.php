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

$PAGE->set_context(context_system::instance());
$PAGE->set_url(new moodle_url('/local/incidencias/alumno/index.php'));
$PAGE->set_title(get_string('my_followup', 'local_incidencias'));
$PAGE->set_heading('');
$PAGE->add_body_class('local-incidencias-student-history');
$csspath = __DIR__ . '/style.css';
$PAGE->requires->css(new moodle_url('/local/incidencias/alumno/style.css', [
    'v' => file_exists($csspath) ? filemtime($csspath) : 1,
]));

$filtroGravedad = optional_param('gravedad', '', PARAM_ALPHA);
$filtroEstado = optional_param('estado', '', PARAM_ALPHANUMEXT);
$filtroCursoid = optional_param('cursoid', 0, PARAM_INT);

$gravedadesValidas = [
    '' => get_string('all_severities', 'local_incidencias'),
    'leve' => get_string('severity_green_normal', 'local_incidencias'),
    'moderada' => get_string('severity_yellow_observation', 'local_incidencias'),
    'grave' => get_string('severity_red_priority', 'local_incidencias'),
];
$estadosValidos = [
    '' => get_string('all_statuses', 'local_incidencias'),
    'abierta' => get_string('status_pending', 'local_incidencias'),
    'en_proceso' => get_string('status_inprogress', 'local_incidencias'),
    'resuelta' => get_string('status_resolved', 'local_incidencias'),
];
if (!array_key_exists($filtroGravedad, $gravedadesValidas)) {
    $filtroGravedad = '';
}
if (!array_key_exists($filtroEstado, $estadosValidos)) {
    $filtroEstado = '';
}

$studentcourseids = local_incidencias_get_student_course_ids((int)$USER->id);
if ($filtroCursoid > 0 && !in_array($filtroCursoid, $studentcourseids, true)) {
    $filtroCursoid = 0;
}
[$courseinsql, $courseparams] = $DB->get_in_or_equal($studentcourseids, SQL_PARAMS_NAMED, 'studentcourse');
$where = [
    '(i.alumnocreaincidencia = :uid1 OR i.alumnoasociado = :uid2)',
    "i.cursoid {$courseinsql}",
];
$params = $courseparams + ['uid1' => $USER->id, 'uid2' => $USER->id];
if ($filtroCursoid > 0) {
    $where[] = 'i.cursoid = :cursoid';
    $params['cursoid'] = $filtroCursoid;
}
if ($filtroGravedad !== '') {
    $where[] = 'i.gravedad = :gravedad';
    $params['gravedad'] = $filtroGravedad;
}
if ($filtroEstado !== '') {
    $where[] = 'i.estado = :estado';
    $params['estado'] = $filtroEstado;
}

$registros = $DB->get_records_sql(
    "SELECT i.*, c.shortname AS cursosname, c.fullname AS cursofullname,
            up.firstname AS prof_firstname, up.lastname AS prof_lastname
       FROM {local_incidencias} i
  LEFT JOIN {course} c ON c.id = i.cursoid
  LEFT JOIN {user} up ON up.id = i.profesorcreaincidencia
      WHERE " . implode(' AND ', $where) . "
   ORDER BY i.timecreated DESC",
    $params
);

echo $OUTPUT->header();
$crearUrl = new moodle_url('/local/incidencias/alumno/crear.php');
echo html_writer::start_div('container-fluid py-3 student-history-page');
echo html_writer::start_div('student-history-header');
echo html_writer::start_div('student-history-header__copy');
echo html_writer::tag('p', get_string('my_followup', 'local_incidencias'), ['class' => 'student-history-eyebrow']);
echo html_writer::tag('h1', get_string('my_followup', 'local_incidencias'), ['class' => 'student-history-title']);
echo html_writer::tag(
    'p',
    get_string('student_greeting', 'local_incidencias', fullname($USER)),
    ['class' => 'student-history-subtitle']
);
echo html_writer::end_div();
echo html_writer::link($crearUrl, '+ ' . get_string('new_followup', 'local_incidencias'), [
    'class' => 'btn btn-primary student-history-new',
]);
echo html_writer::end_div();

echo html_writer::tag('h2', get_string('my_records', 'local_incidencias'), ['class' => 'student-history-section-title']);

if (empty($registros)) {
    echo html_writer::start_div('student-history-empty', [
        'role' => 'status',
        'aria-live' => 'polite',
    ]);
    echo html_writer::tag('span', '✓', ['class' => 'student-history-empty__icon', 'aria-hidden' => 'true']);
    echo html_writer::tag('p', get_string('student_empty', 'local_incidencias'));
    echo html_writer::link($crearUrl, '+ ' . get_string('new_followup', 'local_incidencias'), [
        'class' => 'student-history-empty__action',
    ]);
    echo html_writer::end_div();
} else {
    $cards = html_writer::start_div('student-history-cards');
    foreach ($registros as $reg) {
        $gravedad = $reg->gravedad === 'media' ? 'moderada' : $reg->gravedad;
        if ($gravedad === 'grave') {
            $badgeGravedad = html_writer::tag('span', get_string('severity_red_priority', 'local_incidencias'), ['class' => 'badge badge-danger p-2']);
        } else if ($gravedad === 'moderada') {
            $badgeGravedad = html_writer::tag('span', get_string('severity_yellow_observation', 'local_incidencias'), ['class' => 'badge badge-warning p-2']);
        } else {
            $badgeGravedad = html_writer::tag('span', get_string('severity_green_normal', 'local_incidencias'), ['class' => 'badge badge-success p-2']);
        }
        $estadoTexto = $estadosValidos[$reg->estado] ?? ucfirst(str_replace('_', ' ', $reg->estado));
        if (!empty($reg->alumnocreaincidencia) && (int)$reg->alumnocreaincidencia === (int)$USER->id) {
            $origen = get_string('student_registered_by_you', 'local_incidencias');
        } else if (!empty($reg->profesorcreaincidencia)) {
            $nombreProf = trim($reg->prof_firstname . ' ' . $reg->prof_lastname);
            $origen = get_string('student_registered_by_teacher', 'local_incidencias')
                . ($nombreProf !== '' ? ': ' . s($nombreProf) : '');
        } else {
            $origen = get_string('student_registered_by_centre', 'local_incidencias');
        }
        $curso = format_string($reg->cursosname ?: $reg->cursofullname);
        $detalle = preg_replace('/^\[Reportado por:.*?\]\s*/u', '', (string)$reg->incidencias);
        $estadoClase = [
            'abierta' => 'pending',
            'en_proceso' => 'inprogress',
            'resuelta' => 'resolved',
        ][$reg->estado] ?? 'unknown';
        $estadoBadge = html_writer::tag('span', s($estadoTexto), [
            'class' => 'student-history-status student-history-status--' . $estadoClase,
        ]);
        $cards .= html_writer::start_tag('article', ['class' => 'student-history-card']);
        $cards .= html_writer::start_tag('dl', ['class' => 'student-history-card__meta']);
        $cards .= html_writer::tag('div',
            html_writer::tag('dt', get_string('date', 'local_incidencias'))
            . html_writer::tag('dd', userdate($reg->timecreated, '%d/%m/%Y %H:%M'))
        );
        $cards .= html_writer::tag('div',
            html_writer::tag('dt', get_string('course', 'local_incidencias'))
            . html_writer::tag('dd', $curso)
        );
        $cards .= html_writer::end_tag('dl');
        $cards .= html_writer::start_div('student-history-card__badges');
        $cards .= $badgeGravedad;
        $cards .= $estadoBadge;
        $cards .= html_writer::end_div();
        $cards .= html_writer::start_tag('dl', ['class' => 'student-history-card__facts']);
        $cards .= html_writer::tag('div',
            html_writer::tag('dt', get_string('registered_by', 'local_incidencias'))
            . html_writer::tag('dd', $origen)
        );
        $cards .= html_writer::tag('div',
            html_writer::tag('dt', get_string('detail', 'local_incidencias'))
            . html_writer::tag('dd', s(trim(strip_tags($detalle))), ['class' => 'student-history-card__detail'])
        );
        $cards .= html_writer::end_tag('dl');
        $cards .= html_writer::end_tag('article');
    }
    $cards .= html_writer::end_div();
    echo $cards;
}

echo html_writer::end_div();
echo $OUTPUT->footer();
