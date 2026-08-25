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
$rut = $_POST['rut'] ?? '';
$nombres = $_POST['nombres'] ?? '';
$apellidos = $_POST['apellidos'] ?? '';
$id_curso = $_POST['curso'] ?? '';

if (!$id_alumno || empty($rut) || empty($nombres) || empty($apellidos) || empty($id_curso)) {
    echo json_encode(['success' => false, 'error' => 'Todos los campos son obligatorios']);
    exit;
}

$controller = new AlumnoController();
$result = $controller->actualizarAlumnoConAsignaturas($id_alumno, $rut, $nombres, $apellidos, $id_curso, null);

echo json_encode($result);
?>
