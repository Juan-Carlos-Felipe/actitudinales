<?php
session_start();

header('Content-Type: application/json; charset=utf-8');

// Verificar la sesión
if (!isset($_SESSION['user_id']) || empty($_SESSION['user_id'])) {
    echo json_encode([
        'success' => false,
        'message' => 'No autorizado: Sesión no válida'
    ]);
    exit;
}

$rol = (int)($_SESSION['id_rol'] ?? ($_SESSION['rol_activo'] ?? 0));
if ($rol === 4) {
    echo json_encode([
        'success' => false,
        'message' => 'No permitido para cuentas de estudiante'
    ]);
    exit;
}

try {
    require_once '../config/database.php';
    $pdo = getDatabaseConnection();

    if (!isset($_FILES['profile_image']) || $_FILES['profile_image']['error'] !== UPLOAD_ERR_OK) {
        throw new Exception('No se recibió ninguna imagen válida');
    }

    $file = $_FILES['profile_image'];
    $fileName = uniqid() . '_' . basename($file['name']);
    $uploadDir = 'assets/images/user/';
    $targetPath = $uploadDir . $fileName;
    
    $allowedTypes = ['image/jpeg', 'image/png', 'image/gif'];
    if (!in_array($file['type'], $allowedTypes)) {
        throw new Exception('Tipo de archivo no permitido. Solo se permiten imágenes JPG, PNG y GIF.');
    }
    
    if (!file_exists($uploadDir)) {
        mkdir($uploadDir, 0777, true);
    }
    
    if (!move_uploaded_file($file['tmp_name'], $targetPath)) {
        throw new Exception('Error al guardar la imagen en el servidor');
    }
    
    $id_usuario = $_SESSION['user_id'];

    // Eliminar la imagen anterior si existe y no es la default
    $stmt = $pdo->prepare("SELECT imagen_perfil FROM usuarios WHERE id_usuario = :id");
    $stmt->execute([':id' => $id_usuario]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($row && $row['imagen_perfil'] != 'user_1.png' && !empty($row['imagen_perfil'])) {
        $oldImagePath = 'assets/images/user/' . $row['imagen_perfil'];
        if (file_exists($oldImagePath)) {
            unlink($oldImagePath);
        }
    }
    
    // Actualizar en la base de datos
    $stmt = $pdo->prepare("UPDATE usuarios SET imagen_perfil = :imagen WHERE id_usuario = :id");
    $stmt->execute([':imagen' => $fileName, ':id' => $id_usuario]);
    
    // Actualizar variables de sesión
    $_SESSION['imagen_perfil'] = $fileName;
    $_SESSION['user_image'] = $fileName;
    
    echo json_encode([
        'success' => true,
        'imagen_url' => $targetPath,
        'imagen_nombre' => $fileName,
        'message' => 'Imagen actualizada correctamente'
    ]);

} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
}
?>
