<?php
require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/publiclib.php');

$publicpost = $_SERVER['REQUEST_METHOD'] === 'POST';
$publicerrorstatus = 200;
$publicratelimited = false;
$publicrequesttoolarge = false;
$publicratewindow = local_incidencias_public_env_int('COMUNICA_NAVI_RATE_WINDOW', 60, 10, 3600);
if ($publicpost) {
    $publicratelimited = !local_incidencias_public_rate_limit(
        'navilens',
        local_incidencias_public_env_int('COMUNICA_NAVI_RATE_SOURCE', 5, 1, 100),
        local_incidencias_public_env_int('COMUNICA_NAVI_RATE_GLOBAL', 120, 1, 10000),
        $publicratewindow
    );
    $contentlength = $_SERVER['CONTENT_LENGTH'] ?? '';
    $maxrequestbytes = local_incidencias_public_env_int(
        'COMUNICA_NAVI_MAX_REQUEST_BYTES',
        64 * 1024,
        8 * 1024,
        256 * 1024
    );
    $publicrequesttoolarge = ctype_digit((string)$contentlength)
        && (int)$contentlength > $maxrequestbytes;
    if ($publicratelimited || $publicrequesttoolarge) {
        $publicerrorstatus = $publicratelimited ? 429 : 413;
    }
}

$context = context_system::instance();
$PAGE->set_context($context);
$PAGE->set_url(new moodle_url('/local/incidencias/publico.php'));
$PAGE->set_pagelayout('standard');
$PAGE->set_title('Reportar Incidencia');
$PAGE->set_heading('Buzón de Incidencias');
$PAGE->requires->css(new moodle_url('/local/incidencias/styles.css', ['v' => 2026112728]));

$codigo      = trim(optional_param('codigo', '', PARAM_RAW_TRIMMED));
$perspectiva = optional_param('perspectiva', '', PARAM_RAW_TRIMMED);
$ocurrido    = optional_param('ocurrido', '', PARAM_RAW_TRIMMED);
$confirmar   = optional_param('confirmar', 0, PARAM_BOOL);
$enviado  = false;
$error    = '';

if ($publicratelimited) {
    $error = 'Demasiadas solicitudes. Inténtalo de nuevo más tarde.';
} else if ($publicrequesttoolarge) {
    $error = 'La solicitud es demasiado grande.';
}

// This is syntactic validation only; no NaviLens registry/authenticity check exists here.
if ($codigo !== '' && !preg_match('/\A[A-Za-z0-9][A-Za-z0-9._-]{0,99}\z/D', $codigo)) {
    $error = 'El codigo Navilens no tiene un formato valido.';
    if ($publicerrorstatus === 200) {
        $publicerrorstatus = 400;
    }
}

if (core_text::strlen($codigo) > 100) {
    if ($publicerrorstatus === 200) {
        $publicerrorstatus = 400;
    }
    $error = 'El código Navilens no puede superar los 100 caracteres.';
}

if ($publicpost && $error !== '' && $publicerrorstatus === 200) {
    $publicerrorstatus = 400;
}

$ubicacionesdemo = [
    'demo-aula-1' => 'Aula 1 (demostración)',
    'demo-patio' => 'Patio (demostración)',
    'demo-comedor' => 'Comedor (demostración)',
];

if ($codigo === '') {
    if ($publicerrorstatus === 200) {
        $publicerrorstatus = 400;
    }
    $error = 'No se ha especificado un código Navilens válido (ej. ?codigo=demo-aula-1).';
}

$ubicacionlabel = $ubicacionesdemo[$codigo] ?? ('Código Navilens: ' . $codigo);

if ($publicpost && $error !== '' && $publicerrorstatus === 200) {
    $publicerrorstatus = 400;
}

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
$speechenabled = local_incidencias_speech_service_url() !== '';

$urlconparams = static function(array $params) use ($baseparams): string {
    return (new moodle_url(
        '/local/incidencias/publico.php',
        array_merge($baseparams, $params)
    ))->out(false);
};

// 2. Procesar envío del formulario (POST)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $codigo !== '' && $error === '') {
    $perspectiva = optional_param('perspectiva', '', PARAM_RAW_TRIMMED);
    $ocurrido    = optional_param('ocurrido', '', PARAM_RAW_TRIMMED);
    $texto = trim(optional_param('descripcion', '', PARAM_TEXT));

    $maxtextlength = local_incidencias_public_env_int(
        'COMUNICA_NAVI_MAX_TEXT_LENGTH',
        2000,
        1,
        10000
    );
    if (core_text::strlen($texto) > $maxtextlength) {
        $error = 'La descripcion es demasiado larga.';
        $publicerrorstatus = 413;
    }

    if (!in_array($perspectiva, $perspectivasvalidas, true)) {
        $error = 'La perspectiva seleccionada no es valida.';
        $publicerrorstatus = 400;
    }

    $eventospost = $eventos[$perspectiva] ?? [];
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

    if (!$eventopost) {
        $publicerrorstatus = 400;
    }

    if ($eventopost && ($ocurrido !== 'otra' || $confirmar) && $error === '') {
        if (local_incidencias_public_is_replay('navilens', [
            'codigo' => $codigo,
            'perspectiva' => $perspectiva,
            'ocurrido' => $ocurrido,
            'texto' => $texto,
        ])) {
            $error = 'Esta solicitud ya fue recibida recientemente.';
            $publicerrorstatus = 409;
        }
    }

    if ($eventopost && ($ocurrido !== 'otra' || $confirmar) && $error === '') {
        $record = new stdClass();
        $record->ubicacion   = $codigo;
        $record->motivo      = $perspectiva === 'afectado' ? 'Afectado' : 'Testigo';
        $record->causa       = $eventopost['label'];
        $record->texto       = $texto !== '' ? $texto : null;
        $record->timecreated = time();
        $record->estado      = 'abierta';

        $DB->insert_record('local_incidencias_navilens', $record);
        $enviado = true;
    }
}

if ($publicerrorstatus !== 200) {
    if ($publicerrorstatus === 429) {
        header('Retry-After: ' . $publicratewindow);
    }
    http_response_code($publicerrorstatus);
}

// 3. Preparar contexto para la plantilla Mustache
$templatecontext = [
    'urlbase'       => $urlbase->out(false),
    'speechenabled' => $speechenabled,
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
