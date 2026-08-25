<?php
session_start();
require_once '../config/database.php';
require_once '../app/controllers/AlumnoController.php';

header('Content-Type: application/json');

http_response_code(410);
echo json_encode([
    'success' => false,
    'error' => 'Endpoint obsoleto. La asignación estudiante↔asignatura ya no se usa; se obtiene desde matrícula + malla anual.'
]);
exit;

if (!isset($_SESSION['user_id']) || ($_SESSION['id_rol'] ?? null) != 1) {
    echo json_encode(['success' => false, 'error' => 'No autorizado']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'error' => 'Método no permitido']);
    exit;
}

$estudiantes = $_POST['estudiantes'] ?? [];
$asignaturas = $_POST['asignaturas'] ?? [];

if (!is_array($estudiantes)) $estudiantes = [$estudiantes];
if (!is_array($asignaturas)) $asignaturas = [];

if (empty($estudiantes)) {
    echo json_encode(['success' => false, 'error' => 'Debe seleccionar al menos un estudiante']);
    exit;
}

$controller = new AlumnoController();
echo json_encode($controller->guardarAsignaciones($estudiantes, $asignaturas));
