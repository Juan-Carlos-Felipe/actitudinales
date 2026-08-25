<?php
require_once '../config/database.php';

header('Content-Type: application/json');
session_start();

// Verificar autenticación
if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'error' => 'Usuario no autenticado']);
    exit;
}

try {
    // Validar datos
    if (!isset($_POST['nombre'])) {
        throw new Exception('Datos incompletos');
    }

    $nombre = trim($_POST['nombre']);

    if (empty($nombre)) {
        throw new Exception('El nombre de la asignatura no puede estar vacío');
    }

    $pdo = getDatabaseConnection();

    // Verificar duplicados
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM asignaturas WHERE nombre = :nombre");
    $stmt->execute([':nombre' => $nombre]);
    
    if ($stmt->fetchColumn() > 0) {
        throw new Exception('Ya existe una asignatura con ese nombre');
    }

    // Insertar
    $stmt = $pdo->prepare("INSERT INTO asignaturas (nombre) VALUES (:nombre)");
    $stmt->execute([':nombre' => $nombre]);
    
    $id_asignatura = $pdo->lastInsertId();

    echo json_encode([
        'success' => true,
        'message' => 'Asignatura creada correctamente',
        'id_asignatura' => $id_asignatura
    ]);

} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage()
    ]);
}
?>