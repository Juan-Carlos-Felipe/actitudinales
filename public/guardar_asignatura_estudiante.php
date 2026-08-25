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

$estudiante_id = isset($_POST['estudiante_id']) ? (int)$_POST['estudiante_id'] : 0;
$asignaturas = $_POST['asignaturas'] ?? [];

if ($estudiante_id <= 0) {
    echo json_encode(['success' => false, 'error' => 'Datos incompletos']);
    exit;
}

if (!is_array($asignaturas)) $asignaturas = [$asignaturas];

$controller = new AlumnoController();
$result = $controller->guardarAsignaciones([$estudiante_id], $asignaturas);

if (!empty($result['success'])) {
    $result['message'] = 'Asignaturas asignadas correctamente';
}

echo json_encode($result);
