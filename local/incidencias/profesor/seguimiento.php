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

local_incidencias_require_profesor();

$alumnoid = required_param('alumnoid', PARAM_INT);
$cursoid = required_param('cursoid', PARAM_INT);
local_incidencias_require_teacher_course_access($cursoid);

$now = time();
$datos = $DB->get_record_sql(
    "SELECT DISTINCT u.id AS userid, u.firstname, u.lastname,
            c.id AS courseid, c.shortname AS cursosname, c.fullname AS cursofullname
       FROM {user} u
       JOIN {context} ctx ON ctx.instanceid = :cursoid AND ctx.contextlevel = :contextcourse
       JOIN {course} c ON c.id = ctx.instanceid
       JOIN {role_assignments} ra ON ra.contextid = ctx.id AND ra.userid = u.id
       JOIN {role} r ON r.id = ra.roleid
       JOIN {enrol} e ON e.courseid = c.id AND e.status = 0
       JOIN {user_enrolments} ue ON ue.enrolid = e.id AND ue.userid = u.id AND ue.status = 0
      WHERE u.id = :alumnoid
        AND u.deleted = 0
        AND u.suspended = 0
        AND (ue.timestart = 0 OR ue.timestart <= :nowstart)
        AND (ue.timeend = 0 OR ue.timeend > :nowend)
        AND (r.archetype = 'student' OR r.shortname = 'student')",
    [
        'cursoid' => $cursoid,
        'contextcourse' => CONTEXT_COURSE,
        'alumnoid' => $alumnoid,
        'nowstart' => $now,
        'nowend' => $now,
    ]
);
if (!$datos) {
    throw new moodle_exception(
        'nopermissions',
        'error',
        new moodle_url('/'),
            get_string('permission_register_student', 'local_incidencias')
    );
}

$initialMood = optional_param('initialmood', '', PARAM_ALPHA);
$initialStates = [
    'green' => ['color' => 'verde', 'gravedad' => 'leve'],
    'yellow' => ['color' => 'amarillo', 'gravedad' => 'moderada'],
    'red' => ['color' => 'rojo', 'gravedad' => 'grave'],
];
if (!isset($initialStates[$initialMood])) {
    $initialMood = '';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_sesskey();
    $gravedad = required_param('gravedad', PARAM_ALPHA);
    $historia = trim(required_param('historia', PARAM_TEXT));
    if ($gravedad === 'media') {
        $gravedad = 'moderada';
    }
    if (!in_array($gravedad, ['leve', 'moderada', 'grave'], true)) {
        $gravedad = 'leve';
    }
    if ($historia !== '') {
        $DB->insert_record('local_incidencias', (object)[
            'cursoid' => (int)$datos->courseid,
            'profesorcreaincidencia' => (int)$USER->id,
            'alumnocreaincidencia' => null,
            'alumnoasociado' => (int)$datos->userid,
            'incidencias' => $historia,
            'gravedad' => $gravedad,
            'estado' => 'abierta',
            'timecreated' => time(),
        ]);
        redirect(
            new moodle_url('/local/incidencias/profesor/index.php'),
            get_string('teacher_followup_registered', 'local_incidencias', fullname($datos)),
            null,
            \core\output\notification::NOTIFY_SUCCESS
        );
    }
}

$PAGE->set_context(context_system::instance());
$pageurlparams = [
    'alumnoid' => $alumnoid,
    'cursoid' => $cursoid,
];
if ($initialMood !== '') {
    $pageurlparams['initialmood'] = $initialMood;
}
$PAGE->set_url(new moodle_url('/local/incidencias/profesor/seguimiento.php', $pageurlparams));
$PAGE->set_title(get_string('teacher_followup_title', 'local_incidencias', fullname($datos)));
$PAGE->set_heading('');
$PAGE->add_body_class('faro-seguimiento-full');
$csspath = __DIR__ . '/style.css';
$PAGE->requires->css(new moodle_url('/local/incidencias/profesor/style.css', [
    'v' => file_exists($csspath) ? filemtime($csspath) : 1,
]));
local_incidencias_require_js_strings();

$templatecontext = [
    'contentlang' => current_language(),
    'nombrealumno' => fullname($datos),
    'curso' => format_string($datos->cursosname ?: $datos->cursofullname),
    'volvercrearurl' => (new moodle_url('/local/incidencias/profesor/crear.php'))->out(false),
    'actionurl' => (new moodle_url('/local/incidencias/profesor/seguimiento.php'))->out(false),
    'sesskey' => sesskey(),
    'alumnoid' => (int)$datos->userid,
    'cursoid' => (int)$datos->courseid,
    'initialmood' => $initialMood,
];

echo $OUTPUT->header();
echo html_writer::script("(function(){var n=document.querySelector('nav.navbar');"
    . "var h=n?n.getBoundingClientRect().bottom:0;"
    . "document.documentElement.style.setProperty('--faro-nav',h+'px');})();");
echo $OUTPUT->render_from_template('local_incidencias/profesor/profesor_seguimiento', $templatecontext);
echo $OUTPUT->footer();
