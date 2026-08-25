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

$rut = $_POST['rut'] ?? '';
$nombres = $_POST['nombres'] ?? '';
$apellidos = $_POST['apellidos'] ?? '';
$genero = $_POST['genero'] ?? '';
$email = $_POST['email'] ?? '';
$password = $_POST['password'] ?? '';

if (empty($rut) || empty($nombres) || empty($apellidos) || empty($genero) || empty($email)) {
    echo json_encode(['success' => false, 'error' => 'Todos los campos son obligatorios']);
    exit;
}

$controller = new ProfesorController();
$result = $controller->crearProfesor($rut, $nombres, $apellidos, $genero, $email, $password);

echo json_encode($result);
?>
