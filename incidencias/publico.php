<?php
require_once(__DIR__ . '/../../config.php');

$context = context_system::instance();
$PAGE->set_context($context);
$PAGE->set_url(new moodle_url('/local/incidencias/publico.php'));
$PAGE->set_pagelayout('standard');
$PAGE->set_title('Reportar Incidencia');
$PAGE->set_heading('Buzón de Incidencias');
$PAGE->requires->css(new moodle_url('/local/incidencias/styles.css'));

$curso    = optional_param('curso', '', PARAM_TEXT);
$grupo    = optional_param('grupo', '', PARAM_TEXT);
$gravedad = optional_param('gravedad', '', PARAM_ALPHA);
$enviado  = false;
$error    = '';

// 1. Buscar el grupo en base a los parámetros de la URL (?curso=curso1&grupo=A)
$grouprecord = null;
if ($grupo !== '') {
    if ($curso !== '') {
        $sql = "SELECT g.id, g.name, c.shortname AS cursosname
                  FROM {groups} g
                  JOIN {course} c ON c.id = g.courseid
                 WHERE c.shortname = :curso
                   AND (g.name = :grupo OR g.idnumber = :idnumber)";
        $grouprecord = $DB->get_record_sql($sql, [
            'curso'    => $curso,
            'grupo'    => $grupo,
            'idnumber' => $grupo,
        ]);
    } else {
        $sql = "SELECT g.id, g.name, c.shortname AS cursosname
                  FROM {groups} g
                  JOIN {course} c ON c.id = g.courseid
                 WHERE g.name = :grupo OR g.idnumber = :idnumber";
        $records = $DB->get_records_sql($sql, [
            'grupo'    => $grupo,
            'idnumber' => $grupo,
        ]);
        if (!empty($records)) {
            $grouprecord = reset($records);
        }
    }
}

if (!$grouprecord) {
    $error = 'No se ha especificado una clase válida en el enlace (ej. ?curso=curso1&grupo=A).';
}

// URL base conservando siempre el curso y grupo actuales
$baseparams = [];
if ($curso !== '') {
    $baseparams['curso'] = $curso;
}
if ($grupo !== '') {
    $baseparams['grupo'] = $grupo;
}
$urlbase = new moodle_url('/local/incidencias/publico.php', $baseparams);

// 2. Procesar envío del formulario (POST)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $grouprecord) {
    $gravedad    = required_param('gravedad', PARAM_ALPHA);
    $descripcion = trim(required_param('descripcion', PARAM_TEXT));
    $anonimo     = optional_param('anonimo', 0, PARAM_INT);
    $nombre      = trim(optional_param('nombre', '', PARAM_TEXT));

    $gravedadesvalidas = ['leve', 'moderada', 'grave'];
    if (!in_array($gravedad, $gravedadesvalidas, true)) {
        $gravedad = 'leve';
    }

    if (!$anonimo && $nombre !== '') {
        $descripcion = "[Reportado por: {$nombre}] " . $descripcion;
    }

    if ($descripcion !== '') {
        $record = new stdClass();
        $record->groupid     = (int)$grouprecord->id;
        $record->gravedad    = $gravedad;
        $record->estado      = 'abierta';
        $record->descripcion = $descripcion;
        $record->userid      = isloggedin() && !isguestuser() ? $USER->id : null;
        $record->teacherid   = null;
        $record->timecreated = time();

        $DB->insert_record('local_incidencias', $record);
        $enviado = true;
    }
}

// 3. Preparar contexto para la plantilla Mustache
$claseetiqueta = $grouprecord
    ? ($grouprecord->cursosname . ' - ' . format_string($grouprecord->name))
    : '';

$templatecontext = [
    'urlbase'       => $urlbase->out(false),
    'error'         => $error,
    'claseetiqueta' => $claseetiqueta,
    'enviado'       => $enviado,
    'paso1'         => false,
    'paso2'         => false,
];

if (!$error && !$enviado) {
    if (in_array($gravedad, ['leve', 'moderada', 'grave'], true)) {
        $colores = [
            'grave'    => 'danger',
            'moderada' => 'warning',
            'leve'     => 'success',
        ];

        $templatecontext['paso2']         = true;
        $templatecontext['gravedad']      = $gravedad;
        $templatecontext['gravedadlabel'] = strtoupper($gravedad);
        $templatecontext['colorbadge']    = $colores[$gravedad];
    } else {
        $templatecontext['paso1']       = true;
        $templatecontext['urlgrave']    = (new moodle_url('/local/incidencias/publico.php', array_merge($baseparams, ['gravedad' => 'grave'])))->out(false);
        $templatecontext['urlmoderada'] = (new moodle_url('/local/incidencias/publico.php', array_merge($baseparams, ['gravedad' => 'moderada'])))->out(false);
        $templatecontext['urlleve']     = (new moodle_url('/local/incidencias/publico.php', array_merge($baseparams, ['gravedad' => 'leve'])))->out(false);
    }
}

echo $OUTPUT->header();
echo $OUTPUT->render_from_template('local_incidencias/publico_semaforo', $templatecontext);
echo $OUTPUT->footer();