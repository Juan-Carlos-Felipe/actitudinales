<?php
session_start();
require_once '../config/database.php';

// Verificar si es administrador
if (!isset($_SESSION['user_id']) || $_SESSION['id_rol'] != 1) {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'No autorizado']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id_indicador = $_POST['id_indicador'] ?? '';

    if (empty($id_indicador)) {
        echo json_encode(['success' => false, 'error' => 'ID no proporcionado']);
        exit;
    }

    try {
        $pdo = getDatabaseConnection();
        ensureIndicadoresDepartamentoSchema($pdo);
        
        $pdo->beginTransaction();

        $stmt = $pdo->prepare("UPDATE indicadores SET estado = 0 WHERE id = :id");
        $stmt->execute([':id' => $id_indicador]);

        $stmt = $pdo->prepare("UPDATE departamento_indicador SET activo = 0 WHERE indicador_id = :id");
        $stmt->execute([':id' => $id_indicador]);

        $pdo->commit();
        echo json_encode(['success' => true, 'message' => 'Indicador desactivado exitosamente']);

    } catch (PDOException $e) {
        if (isset($pdo) && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log("Error en eliminar_indicador.php: " . $e->getMessage());
        echo json_encode(['success' => false, 'error' => 'Error al desactivar el indicador: ' . $e->getMessage()]);
    }
} else {
    echo json_encode(['success' => false, 'error' => 'Método no permitido']);
}
