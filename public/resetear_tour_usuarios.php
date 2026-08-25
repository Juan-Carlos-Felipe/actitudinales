<?php
session_start();
require_once '../config/database.php';

// Verificar que el usuario esté autenticado y sea administrador
if (!isset($_SESSION['user_id']) || !isset($_SESSION['id_rol']) || $_SESSION['id_rol'] != 1) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Acceso denegado. Solo administradores pueden realizar esta acción.']);
    exit;
}

header('Content-Type: application/json');

try {
    $db = getDatabaseConnection();
    
    // Crear tabla de configuración del tour si no existe
    $createTable = "CREATE TABLE IF NOT EXISTS configuracion_tour (
        id INT PRIMARY KEY AUTO_INCREMENT,
        reset_date DATETIME NOT NULL,
        reset_by INT NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )";
    $db->exec($createTable);
    
    // Insertar nueva fecha de reset
    $stmt = $db->prepare("INSERT INTO configuracion_tour (reset_date, reset_by) VALUES (NOW(), ?)");
    $stmt->execute([$_SESSION['user_id']]);
    
    echo json_encode([
        'success' => true, 
        'message' => 'Tour reseteado exitosamente. Todos los usuarios verán el botón flotante en su próximo inicio de sesión.'
    ]);
    
} catch (Exception $e) {
    error_log("Error al resetear tour: " . $e->getMessage());
    echo json_encode([
        'success' => false, 
        'message' => 'Error interno del servidor: ' . $e->getMessage()
    ]);
}
?>