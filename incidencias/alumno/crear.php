<?php
// Carga la configuración global de Moodle y la librería del plugin.
require_once(__DIR__ . '/../../../config.php');
require_once(__DIR__ . '/../lib.php');

// Exige inicio de sesión en Moodle.
require_login();

// =========================================================================
// 1. OBTENER CURSOS Y GRUPOS DEL ALUMNO LOGUEADO
// =========================================================================
$sqlGrupos = "SELECT g.id AS groupid, g.name AS groupname,
                     c.id AS courseid, c.shortname AS cursosname
                FROM {groups_members} gm
                JOIN {groups} g ON g.id = gm.groupid
                JOIN {course} c ON c.id = g.courseid
               WHERE gm.userid = :userid
            ORDER BY c.shortname ASC, g.name ASC";
$gruposAlumno =$DB->get_records_sql($sqlGrupos, ['userid' =>$USER->id]);

// Si no tiene grupo asignado, intenta obtener al menos un curso donde esté matriculado.
$cursosAlumno = [];
if (empty($gruposAlumno)) {
    $cursosAlumno = enrol_get_users_courses($USER->id, true, 'id, shortname');
}

$grupoActivo = !empty($gruposAlumno) ? reset($gruposAlumno) : null;
$cursoDefaultId =$grupoActivo ? (int)$grupoActivo->courseid : (!empty($cursosAlumno) ? (int)reset($cursosAlumno)->id : 0);$grupoDefaultId = $grupoActivo ? (int)$grupoActivo->groupid : 0;

// =========================================================================
// 2. PROCESAR GUARDADO EN BASE DE DATOS (POST)
// =========================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_sesskey();

    $gravedad   = required_param('gravedad', PARAM_ALPHA);
    $historia   = trim(required_param('historia', PARAM_TEXT));$comentario = trim(optional_param('comentario', '', PARAM_TEXT));
    $cursoid    = optional_param('cursoid',$cursoDefaultId, PARAM_INT);
    $grupoid    = optional_param('grupoid',$grupoDefaultId, PARAM_INT);

    // Valida que el grupo/curso enviado pertenece realmente al alumno.
    if ($grupoid > 0 && isset($gruposAlumno[$grupoid])) {$cursoid = (int)$gruposAlumno[$grupoid]->courseid;
    } else {
        $grupoid =$grupoDefaultId;
        if ($cursoid > 0 && !empty($cursosAlumno) && !isset($cursosAlumno[$cursoid])) {
            $cursoid =$cursoDefaultId;
        }
    }

    // Normaliza gravedad estrictamente a leve, moderada o grave.
    if ($gravedad === 'media') {$gravedad = 'moderada';
    }
    if (!in_array($gravedad, ['leve', 'moderada', 'grave'], true)) {$gravedad = 'leve';
    }

    if ($comentario !== '') {
        $historia .= ' Nota del alumno: ' .$comentario;
    }

    if ($historia !== '') {$registro = new stdClass();
        $registro->cursoid                =$cursoid;
        $registro->grupoid                =$grupoid;
        $registro->profesorcreaincidencia = null;
        $registro->alumnocreaincidencia   = (int)$USER->id;
        $registro->alumnoasociado         = (int)$USER->id;
        $registro->incidencias            =$historia;
        $registro->gravedad               =$gravedad;
        $registro->estado                 = 'abierta';
        $registro->timecreated            = time();$registro->timemodified           = time();

        $DB->insert_record('local_incidencias',$registro);

        redirect(
            new moodle_url('/local/incidencias/alumno/index.php'),
            '¡Gracias por contárnoslo! Tu registro se ha guardado correctamente.',
            null,
            \core\output\notification::NOTIFY_SUCCESS
        );
    }
}

// =========================================================================
// 3. CONFIGURACIÓN DE PÁGINA Y RENDERIZADO MUSTACHE
// =========================================================================
$context = context_system::instance();
$PAGE->set_context($context);
$PAGE->set_url(new moodle_url('/local/incidencias/alumno/crear.php'));$PAGE->set_title('¿Cómo estoy hoy?');
// Sin título de página: solo se ve la barra de Moodle y el contenido del plugin.
$PAGE->set_heading('');
$PAGE->add_body_class('faro-alumno-full');

// Carga de CSS compartido con cache-busting automático.
$csspath = __DIR__ . '/../profesor/style.css';$version = file_exists($csspath) ? filemtime($csspath) : 1;
$PAGE->requires->css(new moodle_url('/local/incidencias/profesor/style.css', ['v' =>$version]));

// CSS propio de la vista del alumno (pantalla completa), con cache-busting automático.
$alumnocsspath = __DIR__ . '/style.css';
$PAGE->requires->css(new moodle_url('/local/incidencias/alumno/style.css', [
    'v' => file_exists($alumnocsspath) ? filemtime($alumnocsspath) : 1,
]));

$gruposLista = [];
foreach ($gruposAlumno as $g) {$gruposLista[] = [
        'groupid'  => (int)$g->groupid,
        'courseid' => (int)$g->courseid,
        'label'    => format_string($g->cursosname) . ' · ' . format_string($g->groupname),
    ];
}

$templatecontext = [
    'nombrealumno'  => fullname($USER),
    'cursogrupo'    => $grupoActivo
        ? format_string($grupoActivo->cursosname) . ' · ' . format_string($grupoActivo->groupname)
        : 'Mi espacio personal',
    'tienegrupos'   => count($gruposLista) > 1, 'grupos'        =>$gruposLista,
    'volverurl'     => (new moodle_url('/local/incidencias/alumno/index.php'))->out(false),
    'actionurl'     => (new moodle_url('/local/incidencias/alumno/crear.php'))->out(false),
    'sesskey'       => sesskey(),
    'cursoid'       => $cursoDefaultId,
    'grupoid'       => $grupoDefaultId,
];

echo $OUTPUT->header();
// Altura real del navbar de Moodle para colocar el contenedor justo debajo.
echo html_writer::script("(function(){var n=document.querySelector('nav.navbar');"
    . "var h=n?n.getBoundingClientRect().bottom:0;"
    . "document.documentElement.style.setProperty('--faro-nav',h+'px');})();");
echo $OUTPUT->render_from_template('local_incidencias/alumno/alumno_seguimiento',$templatecontext);
echo $OUTPUT->footer();