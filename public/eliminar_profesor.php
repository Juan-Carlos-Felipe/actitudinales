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

$id = $_POST['id_profesor'] ?? '';

if (empty($id)) {
    echo json_encode(['success' => false, 'error' => 'ID de profesor requerido']);
    exit;
}

$controller = new ProfesorController();
$result = $controller->eliminarProfesor($id);

echo json_encode($result);
?>
