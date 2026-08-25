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

$id_profesor = $_POST['id_profesor'] ?? '';
$id_curso = $_POST['id_curso'] ?? '';

if (empty($id_profesor) || empty($id_curso)) {
    echo json_encode(['success' => false, 'error' => 'ID de profesor y curso requeridos']);
    exit;
}

$controller = new ProfesorController();
$result = $controller->obtenerAsignacionesProfesor($id_profesor, $id_curso);

echo json_encode($result);
?>
