<?php
session_start();
require_once __DIR__ . '/../config/database.php';

header('Content-Type: application/json');

try {
    if (!isset($_SESSION['user_id'])) {
        throw new Exception('Usuario no autenticado');
    }

    $pdo = getDatabaseConnection();
    $idUsuario = (int)$_SESSION['user_id'];

    $stmt = $pdo->prepare("
        SELECT u.id_usuario, u.username, u.email, u.imagen_perfil, u.id_rol,
               p.nombres AS profesor_nombres, p.apellidos AS profesor_apellidos,
               a.nombres AS alumno_nombres, a.apellidos AS alumno_apellidos
        FROM usuarios u
        LEFT JOIN profesores p ON p.id_usuario = u.id_usuario
        LEFT JOIN alumnos a ON a.id_usuario = u.id_usuario
        WHERE u.id_usuario = :id
        LIMIT 1
    ");
    $stmt->execute([':id' => $idUsuario]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$row) {
        throw new Exception('Usuario no encontrado');
    }

    $nombres = $row['profesor_nombres'] ?? $row['alumno_nombres'] ?? '';
    $apellidos = $row['profesor_apellidos'] ?? $row['alumno_apellidos'] ?? '';
    $nombreCompleto = trim(($nombres ? $nombres : '') . ' ' . ($apellidos ? $apellidos : ''));
    if ($nombreCompleto === '') $nombreCompleto = $row['username'];

    $imagen = $row['imagen_perfil'] ?: 'user_1.png';
    $imagenUrl = 'assets/images/user/' . $imagen;

    echo json_encode([
        'success' => true,
        'username' => $row['username'],
        'email' => $row['email'],
        'nombres' => $nombres,
        'apellidos' => $apellidos,
        'nombre_completo' => $nombreCompleto,
        'imagen_url' => $imagenUrl
    ]);
} catch (Throwable $e) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
}

