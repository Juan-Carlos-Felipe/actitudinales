<?php
session_start();
require_once __DIR__ . '/../app/controllers/ProfesorController.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id']) || !in_array((int)($_SESSION['id_rol'] ?? 0), [1, 2], true)) {
    echo json_encode(['success' => false, 'error' => 'No autorizado']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'error' => 'Método no permitido']);
    exit;
}

$id_profesor = $_POST['id_profesor'] ?? '';
$id_curso = $_POST['id_curso'] ?? '';
$asignaturas = $_POST['asignaturas'] ?? [];

if (empty($id_profesor) || empty($id_curso)) {
    echo json_encode(['success' => false, 'error' => 'ID de profesor y curso requeridos']);
    exit;
}

if (!is_array($asignaturas)) {
    $asignaturas = [];
}

try {
    $controller = new ProfesorController();
    $result = $controller->guardarAsignaciones($id_profesor, $id_curso, $asignaturas);
} catch (Throwable $e) {
    $reqId = (string)($GLOBALS['ACT_REQ_ID'] ?? uniqid('act_', true));
    error_log('[ACT][guardar_asignacion_profesor][' . $reqId . '] ' . get_class($e) . ': ' . $e->getMessage());
    http_response_code(500);
    $result = ['success' => false, 'error' => 'No se pudo guardar la asignación. ID: ' . $reqId];
}

echo json_encode($result);
?>
