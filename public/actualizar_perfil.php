<?php
session_start();
require_once '../config/database.php';

header('Content-Type: application/json');

try {
    if (!isset($_SESSION['id_usuario'])) {
        throw new Exception('Usuario no autenticado');
    }

    $rol = (int)($_SESSION['id_rol'] ?? ($_SESSION['rol_activo'] ?? 0));
    if ($rol === 4) {
        throw new Exception('No permitido para cuentas de estudiante');
    }

    if (!isset($_FILES['profile_image']) || $_FILES['profile_image']['error'] !== UPLOAD_ERR_OK) {
        throw new Exception('Error al recibir la imagen');
    }

    $file = $_FILES['profile_image'];
    $fileName = time() . '_' . basename($file['name']);
    $uploadDir = 'assets/images/user/';
    
    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0755, true);
    }

    $uploadPath = $uploadDir . $fileName;

    if (!move_uploaded_file($file['tmp_name'], $uploadPath)) {
        throw new Exception('Error al guardar la imagen');
    }

    $pdo = getDatabaseConnection();
    $stmt = $pdo->prepare("UPDATE usuarios SET imagen_perfil = :imagen_perfil WHERE id_usuario = :id_usuario");
    $ok = $stmt->execute([
        ':imagen_perfil' => $fileName,
        ':id_usuario' => $_SESSION['id_usuario']
    ]);

    if (!$ok) {
        throw new Exception('Error al actualizar la base de datos');
    }

    $_SESSION['imagen_perfil'] = $fileName;

    echo json_encode([
        'success' => true,
        'imagen_perfil' => $uploadPath,
        'message' => 'Imagen actualizada correctamente'
    ]);

} catch (Exception $e) {
    error_log('Error en actualizar_perfil.php: ' . $e->getMessage());
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
}
