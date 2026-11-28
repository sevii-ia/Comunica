<?php
// Carga la configuración global de Moodle y la librería del plugin.
require_once(__DIR__ . '/../../../config.php');
require_once(__DIR__ . '/../lib.php');

// Exige inicio de sesión y verifica que el usuario sea docente o administrador.
local_incidencias_require_profesor();

// Parámetros obligatorios recibidos desde crear.php (o POST).
$alumnoid = required_param('alumnoid', PARAM_INT);
$cursoid  = required_param('cursoid', PARAM_INT);
$grupoid  = required_param('grupoid', PARAM_INT);

$esAdmin = is_siteadmin($USER->id);

// =========================================================================
// 1. VERIFICAR QUE EL PROFESOR TIENE ACCESO AL CURSO, GRUPO Y ALUMNO
// =========================================================================
if ($esAdmin) {
    $sqlValidar = "SELECT u.id AS userid, u.firstname, u.lastname,
                          c.id AS courseid, c.shortname AS cursosname,
                          g.id AS groupid, g.name AS groupname
                     FROM {user} u
                     JOIN {groups_members} gm ON gm.userid = u.id AND gm.groupid = :grupoid
                     JOIN {groups} g ON g.id = gm.groupid AND g.courseid = :cursoid
                     JOIN {course} c ON c.id = g.courseid
                    WHERE u.id = :alumnoid AND u.deleted = 0";
    $datos = $DB->get_record_sql($sqlValidar, [
        'grupoid'  => $grupoid,
        'cursoid'  => $cursoid,
        'alumnoid' => $alumnoid,
    ]);
} else {
    $sqlValidar = "SELECT u.id AS userid, u.firstname, u.lastname,
                          c.id AS courseid, c.shortname AS cursosname,
                          g.id AS groupid, g.name AS groupname
                     FROM {user} u
                     JOIN {groups_members} gm_alu ON gm_alu.userid = u.id AND gm_alu.groupid = :grupoid1
                     JOIN {groups} g ON g.id = gm_alu.groupid AND g.courseid = :cursoid
                     JOIN {course} c ON c.id = g.courseid
                     JOIN {groups_members} gm_prof ON gm_prof.groupid = g.id AND gm_prof.userid = :profid1
                     JOIN {context} ctx ON ctx.instanceid = c.id AND ctx.contextlevel = 50
                     JOIN {role_assignments} ra ON ra.contextid = ctx.id AND ra.userid = :profid2
                    WHERE u.id = :alumnoid AND u.deleted = 0";
    $datos = $DB->get_record_sql($sqlValidar, [
        'grupoid1' => $grupoid,
        'cursoid'  => $cursoid,
        'profid1'  => $USER->id,
        'profid2'  => $USER->id,
        'alumnoid' => $alumnoid,
    ]);
}

if (!$datos) {
    throw new moodle_exception('No tienes permisos para registrar seguimiento a este alumno o los datos no son válidos.');
}

// =========================================================================
// 2. PROCESAR GUARDADO EN BASE DE DATOS (POST)
// =========================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_sesskey();

    $gravedad = required_param('gravedad', PARAM_ALPHA);
    $historia = trim(required_param('historia', PARAM_TEXT));

    // Normaliza gravedad estrictamente a leve, moderada o grave.
    if ($gravedad === 'media') {
        $gravedad = 'moderada';
    }
    if (!in_array($gravedad, ['leve', 'moderada', 'grave'], true)) {
        $gravedad = 'leve';
    }

    if ($historia !== '') {
        $registro = new stdClass();
        $registro->cursoid                = (int)$datos->courseid;
        $registro->grupoid                = (int)$datos->groupid;
        $registro->profesorcreaincidencia = (int)$USER->id;
        $registro->alumnocreaincidencia   = null;
        $registro->alumnoasociado         = (int)$datos->userid;
        $registro->incidencias            = $historia;
        $registro->gravedad               = $gravedad;
        $registro->estado                 = 'abierta';
        $registro->timecreated            = time();
        $registro->timemodified           = time();

        $DB->insert_record('local_incidencias', $registro);

        redirect(
            new moodle_url('/local/incidencias/profesor/index.php'),
            'Seguimiento registrado correctamente para ' . fullname($datos) . '.',
            null,
            \core\output\notification::NOTIFY_SUCCESS
        );
    }
}

// =========================================================================
// 3. CONFIGURACIÓN DE PÁGINA Y RENDERIZADO DE PLANTILLA MUSTACHE
// =========================================================================
$context = context_system::instance();
$PAGE->set_context($context);
$PAGE->set_url(new moodle_url('/local/incidencias/profesor/seguimiento.php', [
    'alumnoid' => $alumnoid,
    'cursoid'  => $cursoid,
    'grupoid'  => $grupoid,
]));
$PAGE->set_title('Registrar seguimiento · ' . fullname($datos));
// Sin título de página: solo se ve el navbar de Moodle y el contenido del plugin.
$PAGE->set_heading('');
$PAGE->add_body_class('faro-seguimiento-full');

// Carga de CSS con cache-busting automático (incluye las reglas de pantalla completa
// bajo body.faro-seguimiento-full).
$csspath = __DIR__ . '/style.css';
$version = file_exists($csspath) ? filemtime($csspath) : 1;
$PAGE->requires->css(new moodle_url('/local/incidencias/profesor/style.css', ['v' => $version]));

$templatecontext = [
    'nombrealumno'   => fullname($datos),
    'cursogrupo'     => format_string($datos->cursosname) . ' · ' . format_string($datos->groupname),
    'volvercrearurl' => (new moodle_url('/local/incidencias/profesor/crear.php'))->out(false),
    'actionurl'      => (new moodle_url('/local/incidencias/profesor/seguimiento.php'))->out(false),
    'sesskey'        => sesskey(),
    'alumnoid'       => (int)$datos->userid,
    'cursoid'        => (int)$datos->courseid,
    'grupoid'        => (int)$datos->groupid,
];

echo $OUTPUT->header();
// Altura real del navbar de Moodle para colocar el contenido justo debajo.
echo html_writer::script("(function(){var n=document.querySelector('nav.navbar');"
    . "var h=n?n.getBoundingClientRect().bottom:0;"
    . "document.documentElement.style.setProperty('--faro-nav',h+'px');})();");
echo $OUTPUT->render_from_template('local_incidencias/profesor/profesor_seguimiento', $templatecontext);
echo $OUTPUT->footer();