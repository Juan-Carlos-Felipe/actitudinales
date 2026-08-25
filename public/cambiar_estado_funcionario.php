<?php
session_start();
require_once '../app/controllers/ProfesorController.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id']) || !in_array((int)($_SESSION['id_rol'] ?? 0), [1, 2], true)) {
    echo json_encode(['success' => false, 'error' => 'No autorizado']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'error' => 'Método no permitido']);
    exit;
}

$id_profesor = isset($_POST['id_profesor']) ? (int)$_POST['id_profesor'] : 0;
$estado = isset($_POST['estado']) ? (int)$_POST['estado'] : 1;
$motivo = isset($_POST['motivo']) ? trim((string)$_POST['motivo']) : null;
$adminUserId = (int)($_SESSION['user_id'] ?? 0);

if ($id_profesor <= 0) {
    echo json_encode(['success' => false, 'error' => 'ID de funcionario no válido']);
    exit;
}

$controller = new ProfesorController();
$result = $controller->cambiarEstadoProfesor($id_profesor, $estado, $motivo, $adminUserId);

echo json_encode($result);
?>
