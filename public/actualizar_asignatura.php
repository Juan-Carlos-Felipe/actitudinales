<?php
require_once '../config/database.php';

header('Content-Type: application/json');
session_start();

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'error' => 'Usuario no autenticado']);
    exit;
}

try {
    if (!isset($_POST['id_asignatura']) || !isset($_POST['nombre'])) {
        throw new Exception('Datos incompletos');
    }

    $id_asignatura = intval($_POST['id_asignatura']);
    $nombre = trim($_POST['nombre']);

    if ($id_asignatura <= 0 || empty($nombre)) {
        throw new Exception('Datos no válidos');
    }

    $pdo = getDatabaseConnection();

    // Verificar duplicados (excluyendo la propia asignatura)
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM asignaturas WHERE nombre = :nombre AND id_asignatura != :id");
    $stmt->execute([':nombre' => $nombre, ':id' => $id_asignatura]);
    
    if ($stmt->fetchColumn() > 0) {
        throw new Exception('Ya existe otra asignatura con ese nombre');
    }

    // Actualizar
    $stmt = $pdo->prepare("UPDATE asignaturas SET nombre = :nombre WHERE id_asignatura = :id");
    $stmt->execute([':nombre' => $nombre, ':id' => $id_asignatura]);

    if ($stmt->rowCount() === 0) {
        // Puede ser que no se actualizó porque el nombre era igual
        // Verificamos si existe la asignatura
        $stmtCheck = $pdo->prepare("SELECT COUNT(*) FROM asignaturas WHERE id_asignatura = :id");
        $stmtCheck->execute([':id' => $id_asignatura]);
        if ($stmtCheck->fetchColumn() == 0) {
            throw new Exception('La asignatura no existe');
        }
        // Si existe pero no hubo cambios, no es un error crítico, pero informamos
    }

    echo json_encode([
        'success' => true,
        'message' => 'Asignatura actualizada correctamente'
    ]);

} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage()
    ]);
}
?>