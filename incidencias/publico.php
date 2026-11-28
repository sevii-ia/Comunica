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
$PAGE->set_title(get_string('public_page_title', 'local_incidencias'));
$PAGE->set_heading(get_string('public_page_heading', 'local_incidencias'));
$PAGE->requires->css(new moodle_url('/local/incidencias/styles.css', ['v' => 2026112728]));
local_incidencias_require_js_strings();

$codigo      = trim(optional_param('codigo', '', PARAM_RAW_TRIMMED));
$perspectiva = optional_param('perspectiva', '', PARAM_RAW_TRIMMED);
$ocurrido    = optional_param('ocurrido', '', PARAM_RAW_TRIMMED);
$confirmar   = optional_param('confirmar', 0, PARAM_BOOL);
$enviado  = false;
$error    = '';

if ($publicratelimited) {
    $error = get_string('public_rate_limited', 'local_incidencias');
} else if ($publicrequesttoolarge) {
    $error = get_string('public_request_too_large', 'local_incidencias');
}

// This is syntactic validation only; no NaviLens registry/authenticity check exists here.
if ($codigo !== '' && !preg_match('/\A[A-Za-z0-9][A-Za-z0-9._-]{0,99}\z/D', $codigo)) {
    $error = get_string('public_invalid_code', 'local_incidencias');
    if ($publicerrorstatus === 200) {
        $publicerrorstatus = 400;
    }
}

if (core_text::strlen($codigo) > 100) {
    if ($publicerrorstatus === 200) {
        $publicerrorstatus = 400;
    }
    $error = get_string('public_code_too_long', 'local_incidencias');
}

if ($publicpost && $error !== '' && $publicerrorstatus === 200) {
    $publicerrorstatus = 400;
}

$ubicacionesdemo = [
    'demo-aula-1' => get_string('demo_classroom', 'local_incidencias'),
    'demo-patio' => get_string('demo_playground', 'local_incidencias'),
    'demo-comedor' => get_string('demo_dining', 'local_incidencias'),
];

if ($codigo === '') {
    if ($publicerrorstatus === 200) {
        $publicerrorstatus = 400;
    }
    $error = get_string('public_code_missing', 'local_incidencias');
}

$ubicacionlabel = $ubicacionesdemo[$codigo]
    ?? get_string('public_code_label', 'local_incidencias', $codigo);

if ($publicpost && $error !== '' && $publicerrorstatus === 200) {
    $publicerrorstatus = 400;
}

$perspectivasvalidas = ['afectado', 'testigo'];
$eventos = [
    'afectado' => [
        ['id' => 'reido', 'icono' => '😟', 'label' => get_string('public_event_laughed_at_me', 'local_incidencias')],
        ['id' => 'agresion', 'icono' => '🫸', 'label' => get_string('public_event_pushed_me', 'local_incidencias')],
        ['id' => 'solo', 'icono' => '🧍', 'label' => get_string('public_event_left_me_alone', 'local_incidencias')],
        ['id' => 'insultos', 'icono' => '⚔', 'label' => get_string('public_event_insults', 'local_incidencias')],
        ['id' => 'miedo', 'icono' => '〰', 'label' => get_string('public_event_afraid', 'local_incidencias')],
        ['id' => 'otra', 'icono' => '?', 'label' => get_string('public_event_other', 'local_incidencias')],
    ],
    'testigo' => [
        ['id' => 'reido', 'icono' => '😟', 'label' => get_string('public_event_laughed_at_someone', 'local_incidencias')],
        ['id' => 'agresion', 'icono' => '🫸', 'label' => get_string('public_event_pushed_someone', 'local_incidencias')],
        ['id' => 'solo', 'icono' => '🧍', 'label' => get_string('public_event_left_someone_alone', 'local_incidencias')],
        ['id' => 'insultos', 'icono' => '⚔', 'label' => get_string('public_event_insults_someone', 'local_incidencias')],
        ['id' => 'miedo', 'icono' => '〰', 'label' => get_string('public_event_someone_afraid', 'local_incidencias')],
        ['id' => 'otra', 'icono' => '?', 'label' => get_string('public_event_other', 'local_incidencias')],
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
        $error = get_string('public_description_too_long', 'local_incidencias');
        $publicerrorstatus = 413;
    }

    if (!in_array($perspectiva, $perspectivasvalidas, true)) {
        $error = get_string('public_invalid_perspective', 'local_incidencias');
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
        $error = get_string('public_invalid_option', 'local_incidencias');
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
            $error = get_string('public_duplicate_request', 'local_incidencias');
            $publicerrorstatus = 409;
        }
    }

    if ($eventopost && ($ocurrido !== 'otra' || $confirmar) && $error === '') {
        $record = new stdClass();
        $record->ubicacion   = $codigo;
        $record->motivo      = $perspectiva === 'afectado'
            ? get_string('public_affected', 'local_incidencias')
            : get_string('public_witness', 'local_incidencias');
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
    'contentlang'   => current_language(),
    'urlbase'       => $urlbase->out(false),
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
