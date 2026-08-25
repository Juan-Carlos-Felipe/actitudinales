<?php
session_start();
require_once '../config/database.php';

try {
    $conexion = getDatabaseConnection();
    
    // Obtener información del usuario y profesor si aplica
    $stmt = $conexion->prepare("
        SELECT u.*, r.nombre as rol_nombre,
               p.nombres, p.apellidos, p.rut,
               CONCAT(p.nombres, ' ', p.apellidos) as nombre_completo
        FROM usuarios u
        LEFT JOIN roles r ON u.id_rol = r.id_rol
        LEFT JOIN profesores p ON u.id_usuario = p.id_usuario
        WHERE u.id_usuario = ?
    ");
    
    $stmt->execute([$_SESSION['user_id']]);
    $usuario = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($usuario && function_exists('act_fix_mojibake')) {
        foreach (['nombres', 'apellidos', 'nombre_completo'] as $k) {
            if (isset($usuario[$k]) && is_string($usuario[$k])) {
                $usuario[$k] = act_fix_mojibake($usuario[$k]);
            }
        }
    }
    
    echo json_encode(['success' => true, 'usuario' => $usuario]);
} catch (Exception $e) {
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
?>
