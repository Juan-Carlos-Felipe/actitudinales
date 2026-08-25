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
$nombres = $_POST['nombres'] ?? '';
$apellidos = $_POST['apellidos'] ?? '';
$email = $_POST['email'] ?? '';
$password = $_POST['password'] ?? null;

if (empty($id) || empty($nombres) || empty($apellidos) || empty($email)) {
    echo json_encode(['success' => false, 'error' => 'Todos los campos obligatorios deben ser completados']);
    exit;
}

$controller = new ProfesorController();
$result = $controller->actualizarProfesor($id, $nombres, $apellidos, $email, $password);

echo json_encode($result);
?>
