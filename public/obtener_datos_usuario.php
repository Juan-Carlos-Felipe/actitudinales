<?php
session_start();
require_once '../config/database.php';

header('Content-Type: application/json');

try {
    // Verificar que el usuario esté autenticado
    if (!isset($_SESSION['user_id'])) {
        throw new Exception('Usuario no autenticado');
    }

    $pdo = getDatabaseConnection();

    // Obtener información del usuario y profesor si aplica
    $stmt = $pdo->prepare("
        SELECT u.email, u.username, r.nombre as rol_nombre,
               p.nombres, p.apellidos, p.rut,
               CONCAT(p.nombres, ' ', p.apellidos) as nombre_completo
        FROM usuarios u
        LEFT JOIN roles r ON u.id_rol = r.id_rol
        LEFT JOIN profesores p ON u.id_usuario = p.id_usuario
        WHERE u.id_usuario = :id_usuario
    ");
    
    $stmt->execute([':id_usuario' => $_SESSION['user_id']]);
    $usuario = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($usuario) {
        $nombreCompleto = $usuario['nombre_completo'] ?: $usuario['username'];
        if (function_exists('act_fix_mojibake')) {
            $nombreCompleto = act_fix_mojibake((string)$nombreCompleto);
        }
        echo json_encode([
            'success' => true,
            'nombre_completo' => $nombreCompleto,
            'correo' => $usuario['email'] ?: 'No disponible',
            'rol' => $usuario['rol_nombre'] ?: 'Usuario'
        ]);
    } else {
        throw new Exception('Usuario no encontrado');
    }
    
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage()
    ]);
}
?>
