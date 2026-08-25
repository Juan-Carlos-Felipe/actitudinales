<?php
session_start();
require_once '../app/controllers/AlumnoController.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'error' => 'No autorizado']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'error' => 'Método no permitido']);
    exit;
}

$id_alumno = $_POST['id_alumno'] ?? '';

if (empty($id_alumno)) {
    echo json_encode(['success' => false, 'error' => 'ID de alumno requerido']);
    exit;
}

$controller = new AlumnoController();
$ids = $controller->obtenerAsignaturaIdsAlumno((int)$id_alumno);
echo json_encode(['success' => true, 'asignatura_ids' => $ids]);
?>
