<?php
session_start();
require_once '../app/controllers/AlumnoController.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id']) || !in_array((int)($_SESSION['id_rol'] ?? 0), [1, 2], true)) {
    echo json_encode(['success' => false, 'error' => 'No autorizado']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'error' => 'Método no permitido']);
    exit;
}

$id_alumno = $_POST['id_alumno'] ?? null;
$estado = $_POST['estado'] ?? null;

if (!$id_alumno || !isset($estado)) {
    echo json_encode(['success' => false, 'error' => 'Datos incompletos']);
    exit;
}

$controller = new AlumnoController();
$result = $controller->cambiarEstado($id_alumno, $estado);

echo json_encode($result);
?>
