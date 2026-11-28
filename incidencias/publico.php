<?php
require_once(__DIR__ . '/../../config.php');

$context = context_system::instance();
$PAGE->set_context($context);
$PAGE->set_url(new moodle_url('/local/incidencias/publico.php'));
$PAGE->set_pagelayout('standard');
$PAGE->set_title('Reportar Incidencia');
$PAGE->set_heading('Buzón de Incidencias');
$PAGE->requires->css(new moodle_url('/local/incidencias/styles.css', ['v' => 2026112728]));

$codigo      = trim(optional_param('codigo', '', PARAM_ALPHANUMEXT));
$perspectiva = optional_param('perspectiva', '', PARAM_ALPHA);
$ocurrido    = optional_param('ocurrido', '', PARAM_ALPHANUMEXT);
$confirmar   = optional_param('confirmar', 0, PARAM_BOOL);
$enviado  = false;
$error    = '';

$ubicacionesdemo = [
    'demo-aula-1' => 'Aula 1 (demostración)',
    'demo-patio' => 'Patio (demostración)',
    'demo-comedor' => 'Comedor (demostración)',
];

if ($codigo === '') {
    $error = 'No se ha especificado un código Navilens válido (ej. ?codigo=demo-aula-1).';
}

$ubicacionlabel = $ubicacionesdemo[$codigo] ?? ('Código Navilens: ' . $codigo);

$perspectivasvalidas = ['afectado', 'testigo'];
$eventos = [
    'afectado' => [
        ['id' => 'reido', 'icono' => '😟', 'label' => 'Se ríen de mí'],
        ['id' => 'agresion', 'icono' => '🫸', 'label' => 'Me pegan o empujan'],
        ['id' => 'solo', 'icono' => '🧍', 'label' => 'Me dejan solo/a'],
        ['id' => 'insultos', 'icono' => '⚔', 'label' => 'Me dicen cosas feas'],
        ['id' => 'miedo', 'icono' => '〰', 'label' => 'Tengo miedo'],
        ['id' => 'otra', 'icono' => '?', 'label' => 'Otra cosa'],
    ],
    'testigo' => [
        ['id' => 'reido', 'icono' => '😟', 'label' => 'Se ríen de alguien'],
        ['id' => 'agresion', 'icono' => '🫸', 'label' => 'Le pegan o empujan'],
        ['id' => 'solo', 'icono' => '🧍', 'label' => 'Le dejan solo/a'],
        ['id' => 'insultos', 'icono' => '⚔', 'label' => 'Le dicen cosas feas'],
        ['id' => 'miedo', 'icono' => '〰', 'label' => 'Tiene miedo'],
        ['id' => 'otra', 'icono' => '?', 'label' => 'Otra cosa'],
    ],
];

if (!in_array($perspectiva, $perspectivasvalidas, true)) {
    $perspectiva = '';
}

$eventosdisponibles = $perspectiva !== '' ? $eventos[$perspectiva] : [];
$eventoids = array_column($eventosdisponibles, 'id');
if (!in_array($ocurrido, $eventoids, true)) {
    $ocurrido = '';
}

// Solo "Otra cosa" puede abrir la pantalla para añadir información.
if ($_SERVER['REQUEST_METHOD'] !== 'POST' && $ocurrido !== '' && $ocurrido !== 'otra') {
    $ocurrido = '';
}

// URL base conservando siempre el código Navilens actual.
$baseparams = [];
if ($codigo !== '') {
    $baseparams['codigo'] = $codigo;
}
$urlbase = new moodle_url('/local/incidencias/publico.php', $baseparams);

$urlconparams = static function(array $params) use ($baseparams): string {
    return (new moodle_url(
        '/local/incidencias/publico.php',
        array_merge($baseparams, $params)
    ))->out(false);
};

// 2. Procesar envío del formulario (POST)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $codigo !== '') {
    $perspectiva = required_param('perspectiva', PARAM_ALPHA);
    $ocurrido    = required_param('ocurrido', PARAM_ALPHANUMEXT);
    $texto = trim(optional_param('descripcion', '', PARAM_TEXT));

    if (!in_array($perspectiva, $perspectivasvalidas, true)) {
        $perspectiva = 'afectado';
    }

    $eventospost = $eventos[$perspectiva];
    $eventopost = null;
    foreach ($eventospost as $evento) {
        if ($evento['id'] === $ocurrido) {
            $eventopost = $evento;
            break;
        }
    }

    if (!$eventopost) {
        $error = 'La opción seleccionada no es válida.';
    }

    if ($eventopost && ($ocurrido !== 'otra' || $confirmar)) {
        $record = new stdClass();
        $record->ubicacion   = $codigo;
        $record->motivo      = $perspectiva === 'afectado' ? 'Afectado' : 'Testigo';
        $record->causa       = $eventopost['label'];
        $record->texto       = $texto !== '' ? $texto : null;
        $record->timecreated = time();

        $DB->insert_record('local_incidencias_navilens', $record);
        $enviado = true;
    }
}

// 3. Preparar contexto para la plantilla Mustache
$templatecontext = [
    'urlbase'       => $urlbase->out(false),
    'speechurl'     => (new moodle_url('/local/incidencias/speech.php'))->out(false),
    'error'         => $error,
    'ubicacionlabel' => $ubicacionlabel,
    'enviado'       => $enviado,
    'paso1'         => false,
    'paso2'         => false,
    'paso3'         => false,
];

if (!$error && !$enviado) {
    if ($perspectiva === '') {
        $templatecontext['paso1'] = true;
        $templatecontext['urlafectado'] = $urlconparams(['perspectiva' => 'afectado']);
        $templatecontext['urltestigo'] = $urlconparams(['perspectiva' => 'testigo']);
    } else if ($ocurrido === '') {
        $templatecontext['paso2'] = true;
        $templatecontext['perspectiva'] = $perspectiva;
        $templatecontext['afectado'] = $perspectiva === 'afectado';
        $templatecontext['testigo'] = $perspectiva === 'testigo';
        $templatecontext['urlcambiarperspectiva'] = $urlbase->out(false);
        $templatecontext['eventos'] = [];

        foreach ($eventosdisponibles as $evento) {
            $evento[$evento['id']] = true;
            $evento['url'] = $urlconparams([
                'perspectiva' => $perspectiva,
                'ocurrido' => $evento['id'],
            ]);
            $templatecontext['eventos'][] = $evento;
        }
    } else {
        $templatecontext['paso3'] = true;
        $templatecontext['perspectiva'] = $perspectiva;
        $templatecontext['ocurrido'] = $ocurrido;
        $templatecontext['afectado'] = $perspectiva === 'afectado';
        $templatecontext['testigo'] = $perspectiva === 'testigo';
        $templatecontext['urlcambiarperspectiva'] = $urlbase->out(false);
        $templatecontext['urlcambiarocurrido'] = $urlconparams(['perspectiva' => $perspectiva]);

        foreach ($eventosdisponibles as $evento) {
            if ($evento['id'] === $ocurrido) {
                $templatecontext['ocurridolabel'] = $evento['label'];
                break;
            }
        }
    }
}

echo $OUTPUT->header();
echo $OUTPUT->render_from_template('local_incidencias/publico_navilens_incidencias', $templatecontext);
echo $OUTPUT->footer();
