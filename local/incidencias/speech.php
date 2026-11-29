<?php
/**
 * Comunica+ local Moodle plugin component.
 *
 * @package    local_incidencias
 * @copyright  2026 Comunica+
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/publiclib.php');

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$speechratewindow = local_incidencias_public_env_int('COMUNICA_SPEECH_RATE_WINDOW', 60, 10, 3600);
$speecherror = static function(int $status, string $message) use ($speechratewindow): void {
    if ($status === 429) {
        header('Retry-After: ' . $speechratewindow);
    }
    http_response_code($status);
    echo json_encode(['error' => $message], JSON_UNESCAPED_UNICODE);
    exit;
};

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    $speecherror(405, 'Metodo no permitido.');
}

$speechserviceurl = local_incidencias_speech_service_url();
if ($speechserviceurl === '') {
    $speecherror(503, 'El dictado por voz no esta disponible.');
}

if (!local_incidencias_public_rate_limit(
    'speech',
    local_incidencias_public_env_int('COMUNICA_SPEECH_RATE_SOURCE', 3, 1, 100),
    local_incidencias_public_env_int('COMUNICA_SPEECH_RATE_GLOBAL', 20, 1, 1000),
    $speechratewindow
)) {
    $speecherror(429, 'Demasiadas solicitudes. Intentalo de nuevo mas tarde.');
}

$contentlength = $_SERVER['CONTENT_LENGTH'] ?? '';
$maxrequestbytes = local_incidencias_public_env_int(
    'COMUNICA_SPEECH_MAX_REQUEST_BYTES',
    16 * 1024 * 1024,
    1024 * 1024,
    20 * 1024 * 1024
);
if (ctype_digit((string)$contentlength) && (int)$contentlength > $maxrequestbytes) {
    $speecherror(413, get_string('speech_error_request_too_large', 'local_incidencias'));
}

if (
    !empty($_FILES['audio']) &&
    is_array($_FILES['audio']) &&
    isset($_FILES['audio']['error']) &&
    in_array($_FILES['audio']['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)
) {
    $speecherror(413, get_string('speech_error_audio_too_large', 'local_incidencias'));
}

if (
    empty($_FILES['audio']) ||
    !is_array($_FILES['audio']) ||
    !isset($_FILES['audio']['error'], $_FILES['audio']['tmp_name'], $_FILES['audio']['size']) ||
    $_FILES['audio']['error'] !== UPLOAD_ERR_OK ||
    !is_uploaded_file($_FILES['audio']['tmp_name'])
) {
    $speecherror(400, get_string('speech_error_invalid_audio', 'local_incidencias'));
}

$audio = $_FILES['audio'];
$minimumbytes = local_incidencias_public_env_int('COMUNICA_SPEECH_MIN_AUDIO_BYTES', 128, 1, 4096);
if ($audio['size'] < $minimumbytes) {
    $speecherror(400, get_string('speech_error_audio_short', 'local_incidencias'));
}
if ($audio['size'] > 15 * 1024 * 1024) {
    $speecherror(413, 'El audio es demasiado grande.');
}

$allowedtypes = [
    'audio/webm' => ['type' => 'audio/webm', 'extension' => 'webm'],
    'video/webm' => ['type' => 'audio/webm', 'extension' => 'webm'],
    'audio/ogg' => ['type' => 'audio/ogg', 'extension' => 'ogg'],
    'application/ogg' => ['type' => 'audio/ogg', 'extension' => 'ogg'],
    'audio/wav' => ['type' => 'audio/wav', 'extension' => 'wav'],
    'audio/x-wav' => ['type' => 'audio/wav', 'extension' => 'wav'],
    'audio/mpeg' => ['type' => 'audio/mpeg', 'extension' => 'mp3'],
    'audio/mp4' => ['type' => 'audio/mp4', 'extension' => 'm4a'],
    'video/mp4' => ['type' => 'audio/mp4', 'extension' => 'm4a'],
    'audio/aac' => ['type' => 'audio/aac', 'extension' => 'aac'],
    'audio/flac' => ['type' => 'audio/flac', 'extension' => 'flac'],
];
$detectedtype = (new finfo(FILEINFO_MIME_TYPE))->file($audio['tmp_name']);
$audioinfo = $allowedtypes[$detectedtype] ?? null;
if (!$audioinfo) {
    $speecherror(415, get_string('speech_error_unsupported_format', 'local_incidencias'));
}

$curl = curl_init($speechserviceurl . '/transcribe');
if ($curl === false) {
    $speecherror(503, get_string('speech_error_connection', 'local_incidencias'));
}

curl_setopt_array($curl, [
    CURLOPT_POST => true,
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_CONNECTTIMEOUT => local_incidencias_public_env_int(
        'COMUNICA_SPEECH_CONNECT_TIMEOUT',
        5,
        1,
        30
    ),
    CURLOPT_TIMEOUT => local_incidencias_public_env_int(
        'COMUNICA_SPEECH_TIMEOUT',
        60,
        5,
        120
    ),
    CURLOPT_POSTFIELDS => [
        'audio' => new CURLFile(
            $audio['tmp_name'],
            $audioinfo['type'],
            'grabacion.' . $audioinfo['extension']
        ),
    ],
]);

$response = curl_exec($curl);
$status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
curl_close($curl);

if ($response === false) {
    $speecherror(503, get_string('speech_error_connection', 'local_incidencias'));
}

if ($status < 200 || $status >= 300) {
    $speecherror(502, get_string('speech_error_transcription', 'local_incidencias'));
}

$upstream = json_decode($response, true);
$maxtextlength = local_incidencias_public_env_int(
    'COMUNICA_SPEECH_MAX_TEXT_LENGTH',
    5000,
    1,
    20000
);
if (
    !is_array($upstream) ||
    !isset($upstream['text']) ||
    !is_string($upstream['text']) ||
    core_text::strlen($upstream['text']) > $maxtextlength
) {
    $speecherror(502, get_string('speech_error_response', 'local_incidencias'));
}

$language = isset($upstream['language']) && is_string($upstream['language'])
    ? trim($upstream['language'])
    : 'es';
if ($language === '' || core_text::strlen($language) > 20) {
    $language = 'es';
}

echo json_encode([
    'text' => trim($upstream['text']),
    'language' => $language,
], JSON_UNESCAPED_UNICODE);
