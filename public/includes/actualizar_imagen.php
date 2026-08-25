<?php
session_start();
require_once '../../config/database.php';

header('Content-Type: application/json');

if (!isset($_SESSION['id_usuario'])) {
    echo json_encode(['success' => false, 'message' => 'No autorizado']);
    exit;
}

$rol = (int)($_SESSION['id_rol'] ?? ($_SESSION['rol_activo'] ?? 0));
if ($rol === 4) {
    echo json_encode(['success' => false, 'message' => 'No permitido para cuentas de estudiante']);
    exit;
}

if (!isset($_FILES['profile_image'])) {
    echo json_encode(['success' => false, 'message' => 'No se recibió ninguna imagen']);
    exit;
}

try {
    $file = $_FILES['profile_image'];
    $fileName = uniqid() . '_' . basename($file['name']);
    $targetPath = '../assets/images/user/' . $fileName;
    
    // Verificar tipo de archivo
    $allowedTypes = ['image/jpeg', 'image/png', 'image/gif'];
    if (!in_array($file['type'], $allowedTypes)) {
        throw new Exception('Tipo de archivo no permitido. Solo se permiten imágenes JPG, PNG y GIF.');
    }
    
    // Mover archivo
    if (!move_uploaded_file($file['tmp_name'], $targetPath)) {
        throw new Exception('Error al guardar la imagen');
    }
    
    // Actualizar en la base de datos
    $pdo = getDatabaseConnection();
    $stmt = $pdo->prepare("UPDATE usuarios SET imagen_perfil = :imagen_perfil WHERE id_usuario = :id_usuario");
    $ok = $stmt->execute([
        ':imagen_perfil' => $fileName,
        ':id_usuario' => $_SESSION['id_usuario']
    ]);

    if (!$ok) {
        unlink($targetPath); // Eliminar archivo si falla la actualización en BD
        throw new Exception('Error al actualizar la base de datos');
    }
    
    // Actualizar sesión
    $_SESSION['imagen_perfil'] = $fileName;
    
    echo json_encode([
        'success' => true,
        'imagen_url' => 'assets/images/user/' . $fileName,
        'imagen_nombre' => $fileName
    ]);
    
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
}
