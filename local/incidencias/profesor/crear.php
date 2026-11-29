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
require_once(__DIR__ . '/queries.php');

local_incidencias_require_profesor();

$PAGE->set_context(context_system::instance());
$PAGE->set_url(new moodle_url('/local/incidencias/profesor/crear.php'));
$PAGE->set_title(get_string('teacher_create_title', 'local_incidencias'));
$PAGE->set_heading(get_string('teacher_create_title', 'local_incidencias'));

$cursoSeleccionado = optional_param('cursoid', 0, PARAM_INT);
$busqueda = trim(optional_param('q', '', PARAM_TEXT));
$esAdmin = is_siteadmin($USER->id);
$cursos = local_incidencias_get_courses($USER, $esAdmin);
if ($cursoSeleccionado > 0 && !isset($cursos[$cursoSeleccionado])) {
    $cursoSeleccionado = 0;
}

$registros = [];
if (!empty($cursos)) {
    $courseids = $cursoSeleccionado > 0 ? [$cursoSeleccionado] : array_keys($cursos);
    [$courseinsql, $params] = $DB->get_in_or_equal($courseids, SQL_PARAMS_NAMED, 'studentcourse');
    $whereBusqueda = '';
    if ($busqueda !== '') {
        $whereBusqueda = ' AND ('
            . $DB->sql_like('u.firstname', ':q1', false)
            . ' OR ' . $DB->sql_like('u.lastname', ':q2', false)
            . ' OR ' . $DB->sql_like($DB->sql_concat('u.firstname', "' '", 'u.lastname'), ':q3', false)
            . ')';
        $escaped = '%' . $DB->sql_like_escape($busqueda) . '%';
        $params['q1'] = $escaped;
        $params['q2'] = $escaped;
        $params['q3'] = $escaped;
    }
    $now = time();
    $params['nowstart'] = $now;
    $params['nowend'] = $now;
    $uniquekeysql = $DB->sql_concat('u.id', "'_'", 'c.id');
    $sqlAlumnos = "SELECT DISTINCT {$uniquekeysql} AS unique_key,
                          u.id AS userid, u.firstname, u.lastname, u.email,
                          c.id AS courseid, c.shortname AS cursosname, c.fullname AS cursofullname
                     FROM {user} u
                     JOIN {context} ctx ON ctx.contextlevel = :contextcourse
                     JOIN {course} c ON c.id = ctx.instanceid AND c.id {$courseinsql}
                     JOIN {role_assignments} ra ON ra.contextid = ctx.id AND ra.userid = u.id
                     JOIN {role} r ON r.id = ra.roleid
                     JOIN {enrol} e ON e.courseid = c.id AND e.status = 0
                     JOIN {user_enrolments} ue ON ue.enrolid = e.id AND ue.userid = u.id AND ue.status = 0
                    WHERE u.deleted = 0
                      AND u.suspended = 0
                      AND (ue.timestart = 0 OR ue.timestart <= :nowstart)
                      AND (ue.timeend = 0 OR ue.timeend > :nowend)
                      AND (r.archetype = 'student' OR r.shortname = 'student')
                      {$whereBusqueda}
                 ORDER BY u.lastname ASC, u.firstname ASC, c.shortname ASC";
    $params['contextcourse'] = CONTEXT_COURSE;
    $registros = $DB->get_records_sql($sqlAlumnos, $params);
}

echo $OUTPUT->header();
$volverUrl = new moodle_url('/local/incidencias/profesor/index.php');
$formUrl = new moodle_url('/local/incidencias/profesor/crear.php');
echo html_writer::start_div('container-fluid py-3');
echo html_writer::start_div('d-flex justify-content-between align-items-center mb-3');
echo html_writer::tag('p', get_string('teacher_create_step', 'local_incidencias'), ['class' => 'text-muted mb-0']);
echo html_writer::link($volverUrl, '← ' . get_string('back_to_panel', 'local_incidencias'), ['class' => 'btn btn-secondary']);
echo html_writer::end_div();

echo html_writer::start_tag('form', [
    'method' => 'get', 'action' => $formUrl->out(false), 'class' => 'card card-body bg-light mb-4',
]);
echo html_writer::start_div('row align-items-end');
echo html_writer::start_div('col-md-5 mb-2 mb-md-0');
echo html_writer::tag('label', get_string('course', 'local_incidencias'), ['for' => 'filtro-curso', 'class' => 'font-weight-bold']);
$cursoOptions = [0 => get_string('all_my_courses', 'local_incidencias')];
foreach ($cursos as $curso) {
    $cursoOptions[(int)$curso->id] = format_string($curso->shortname ?: $curso->fullname);
}
echo html_writer::select($cursoOptions, 'cursoid', $cursoSeleccionado, false, [
    'id' => 'filtro-curso', 'class' => 'form-control custom-select',
]);
echo html_writer::end_div();
echo html_writer::start_div('col-md-5 mb-2 mb-md-0');
echo html_writer::tag('label', get_string('search_student', 'local_incidencias'), ['for' => 'filtro-q', 'class' => 'font-weight-bold']);
echo html_writer::empty_tag('input', [
    'type' => 'text', 'id' => 'filtro-q', 'name' => 'q', 'value' => $busqueda,
    'placeholder' => get_string('search_student_placeholder', 'local_incidencias'), 'class' => 'form-control',
]);
echo html_writer::end_div();
echo html_writer::start_div('col-md-2');
echo html_writer::tag('button', get_string('filter', 'local_incidencias'), ['type' => 'submit', 'class' => 'btn btn-primary btn-block']);
echo html_writer::end_div();
echo html_writer::end_div();
echo html_writer::end_tag('form');

if (empty($registros)) {
    echo $OUTPUT->notification(
        empty($cursos)
            ? get_string('teacher_no_courses', 'local_incidencias')
            : get_string('teacher_no_students', 'local_incidencias'),
        \core\output\notification::NOTIFY_INFO
    );
} else {
    $table = new html_table();
    $table->head = [
        get_string('student', 'local_incidencias'),
        get_string('course', 'local_incidencias'),
        get_string('action', 'local_incidencias'),
    ];
    $table->attributes['class'] = 'table table-striped table-hover generaltable';
    foreach ($registros as $registro) {
        $siguienteUrl = new moodle_url('/local/incidencias/profesor/seguimiento.php', [
            'alumnoid' => (int)$registro->userid,
            'cursoid' => (int)$registro->courseid,
        ]);
        $table->data[] = [
            fullname($registro),
            format_string($registro->cursosname ?: $registro->cursofullname),
            html_writer::link($siguienteUrl, get_string('select', 'local_incidencias') . ' →', ['class' => 'btn btn-sm btn-primary']),
        ];
    }
    echo html_writer::table($table);
}

echo html_writer::end_div();
echo $OUTPUT->footer();
