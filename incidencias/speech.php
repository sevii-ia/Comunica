<?php
require_once(__DIR__ . '/../../config.php');

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Método no permitido.']);
    exit;
}

if (empty($_FILES['audio']) || $_FILES['audio']['error'] !== UPLOAD_ERR_OK) {
    http_response_code(400);
    echo json_encode(['error' => 'No se recibió un audio válido.']);
    exit;
}

$audio = $_FILES['audio'];
if ($audio['size'] > 15 * 1024 * 1024) {
    http_response_code(413);
    echo json_encode(['error' => 'El audio es demasiado grande.']);
    exit;
}

$curl = curl_init('http://speech:8000/transcribe');
curl_setopt_array($curl, [
    CURLOPT_POST => true,
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_CONNECTTIMEOUT => 10,
    CURLOPT_TIMEOUT => 120,
    CURLOPT_POSTFIELDS => [
        'audio' => new CURLFile(
            $audio['tmp_name'],
            $audio['type'] ?: 'audio/webm',
            $audio['name'] ?: 'grabacion.webm'
        ),
    ],
]);

$response = curl_exec($curl);
$curlerror = curl_error($curl);
$status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
curl_close($curl);

if ($response === false) {
    http_response_code(502);
    echo json_encode(['error' => 'No se pudo conectar con el servicio de transcripción.', 'detail' => $curlerror]);
    exit;
}

if ($status < 200 || $status >= 300) {
    http_response_code(502);
    echo json_encode(['error' => 'No se pudo transcribir el audio.']);
    exit;
}

echo $response;
