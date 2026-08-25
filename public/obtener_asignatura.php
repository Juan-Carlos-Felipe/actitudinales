<?php
require_once '../config/database.php';

header('Content-Type: application/json');
session_start();

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'error' => 'Usuario no autenticado']);
    exit;
}

try {
    if (!isset($_GET['id'])) {
        throw new Exception('ID de la asignatura no proporcionado');
    }

    $id_asignatura = intval($_GET['id']);
    if ($id_asignatura <= 0) {
        throw new Exception('ID de la asignatura no válido');
    }

    $pdo = getDatabaseConnection();

    $stmt = $pdo->prepare("SELECT id_asignatura, nombre FROM asignaturas WHERE id_asignatura = :id");
    $stmt->execute([':id' => $id_asignatura]);
    $asignatura = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$asignatura) {
        throw new Exception('Asignatura no encontrada');
    }

    echo json_encode([
        'success' => true,
        'asignatura' => $asignatura
    ]);

} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage()
    ]);
}
?>