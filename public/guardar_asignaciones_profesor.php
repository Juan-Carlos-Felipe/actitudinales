<?php
session_start();
require_once '../app/controllers/ProfesorController.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id']) || !in_array((int)($_SESSION['id_rol'] ?? 0), [1, 2], true)) {
    echo json_encode(['success' => false, 'error' => 'No autorizado']);
    exit;
}

$input = json_decode(file_get_contents('php://input'), true);

if (!isset($input['profesor_id']) || !isset($input['curso_id']) || !isset($input['asignaturas'])) {
    echo json_encode(['success' => false, 'error' => 'Datos incompletos']);
    exit;
}

$profesor_id = intval($input['profesor_id']);
$curso_id = intval($input['curso_id']);
$asignaturas = $input['asignaturas']; // Array de IDs

try {
    $controller = new ProfesorController();
    $result = $controller->guardarAsignaciones($profesor_id, $curso_id, $asignaturas);
    echo json_encode($result);
} catch (Exception $e) {
    echo json_encode(['success' => false, 'error' => 'Error al guardar: ' . $e->getMessage()]);
}
?>
