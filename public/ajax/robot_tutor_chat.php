<?php
session_start();
require_once __DIR__ . '/../../config/database.php';

header('Content-Type: application/json; charset=utf-8');

$json = static function (array $data, int $status = 200): void {
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
};

if (!isset($_SESSION['user_id'])) {
    $json(['ok' => false, 'error' => 'No autorizado'], 401);
}

if (strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'POST') {
    $json(['ok' => false, 'error' => 'Método no permitido'], 405);
}

$body = json_decode((string)file_get_contents('php://input'), true);
$data = is_array($body) ? $body : $_POST;

$question = trim((string)($data['q'] ?? $data['question'] ?? ''));
if ($question === '') {
    $json(['ok' => false, 'error' => 'Pregunta requerida'], 400);
}
if (mb_strlen($question, 'UTF-8') > 1200) {
    $question = mb_substr($question, 0, 1200, 'UTF-8');
}

$roleId = (int)($_SESSION['id_rol'] ?? 0);
$username = trim((string)($_SESSION['username'] ?? ''));
$page = trim((string)($data['page'] ?? ''));
$url = trim((string)($data['url'] ?? ''));

$historyRaw = $data['history'] ?? [];
$history = [];
if (is_array($historyRaw)) {
    foreach ($historyRaw as $m) {
        if (!is_array($m)) continue;
        $r = (string)($m['role'] ?? '');
        $c = trim((string)($m['content'] ?? ''));
        if ($c === '') continue;
        if (!in_array($r, ['user', 'assistant'], true)) continue;
        if (mb_strlen($c, 'UTF-8') > 1200) $c = mb_substr($c, 0, 1200, 'UTF-8');
        $history[] = ['role' => $r, 'content' => $c];
    }
}
if (count($history) > 12) {
    $history = array_slice($history, -12);
}

$roleName = (static function (int $rid): string {
    if ($rid === 1 || $rid === 2) return 'Administrador';
    if ($rid === 3) return 'Docente';
    if ($rid === 4) return 'Estudiante';
    if ($rid === 5) return 'Apoderado';
    return 'Usuario';
})($roleId);

$iaApiBase = trim((string)(getenv('IA_API_BASE') ?: ''));
$iaApiKey = trim((string)(getenv('IA_API_KEY') ?: ''));
$iaModel = trim((string)(getenv('IA_MODEL') ?: ''));
if ($iaApiBase === '') $iaApiBase = 'https://api.openai.com';
if ($iaModel === '') $iaModel = 'gpt-4o-mini';
$iaApiBase = rtrim($iaApiBase, '/');
$useExternal = $iaApiBase !== '' && ($iaApiKey !== '' || preg_match('/localhost|127\.0\.0\.1/i', $iaApiBase) === 1);

$messages = [];
$messages[] = [
    'role' => 'system',
    'content' => "Eres el Asistente Actitudinales. Ayudas a usar la plataforma Actitudinales según el rol del usuario. Responde en español, con pasos claros y concretos. Si falta contexto, haz 1-2 preguntas muy puntuales. No inventes datos del sistema. Nunca pidas claves, tokens o contraseñas. Contexto: rol={$roleName}; usuario={$username}; pagina={$page}; url={$url}."
];
foreach ($history as $m) {
    $messages[] = ['role' => $m['role'], 'content' => (string)$m['content']];
}
$messages[] = ['role' => 'user', 'content' => $question];

if (!$useExternal) {
    $json([
        'ok' => true,
        'answer' => "Puedo ayudarte, pero la IA externa no está configurada en este servidor. Dime exactamente qué quieres lograr en “{$page}” y te guío paso a paso."
    ], 200);
}

$urlChat = $iaApiBase . '/v1/chat/completions';
$payload = [
    'model' => $iaModel,
    'messages' => $messages,
    'temperature' => 0.2
];

$ch = curl_init($urlChat);
$headers = ['Content-Type: application/json'];
if ($iaApiKey !== '') $headers[] = 'Authorization: Bearer ' . $iaApiKey;
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload, JSON_UNESCAPED_UNICODE));
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 8);
curl_setopt($ch, CURLOPT_TIMEOUT, 22);
$raw = curl_exec($ch);
$code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
$ch = null;

if (!is_string($raw) || $raw === '' || $code < 200 || $code >= 300) {
    $json(['ok' => false, 'error' => 'No se pudo consultar la IA'], 502);
}

$j = json_decode($raw, true);
if (!is_array($j)) {
    $json(['ok' => false, 'error' => 'Respuesta inválida de IA'], 502);
}

$content = $j['choices'][0]['message']['content'] ?? null;
if (!is_string($content) || trim($content) === '') {
    $json(['ok' => false, 'error' => 'Respuesta vacía de IA'], 502);
}

$answer = trim($content);
if (mb_strlen($answer, 'UTF-8') > 4000) {
    $answer = mb_substr($answer, 0, 4000, 'UTF-8');
}

$json(['ok' => true, 'answer' => $answer], 200);
