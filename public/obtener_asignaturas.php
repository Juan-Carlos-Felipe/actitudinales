<?php
session_start();
require_once '../config/database.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id']) || $_SESSION['id_rol'] != 1) {
    echo json_encode(['success' => false, 'error' => 'No autorizado']);
    exit;
}

try {
    $conn = getDatabaseConnection();
    $query = "SELECT id_asignatura, nombre FROM asignaturas ORDER BY nombre";
    $stmt = $conn->prepare($query);
    $stmt->execute();
    $asignaturas = $stmt->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode(['success' => true, 'asignaturas' => $asignaturas]);
} catch (PDOException $e) {
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
?>
