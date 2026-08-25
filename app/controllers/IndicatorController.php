<?php
session_start();

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'error' => 'No autorizado']);
    exit;
}

require_once '../../config/database.php';

function sendResponse($success, $message = '', $error = '') {
    echo json_encode(['success' => $success, 'message' => $message, 'error' => $error]);
    exit;
}

try {
    $conexion = getDatabaseConnection();
    $action = $_POST['action'] ?? '';

    if ($action === 'create') {
        $descripcion = $_POST['descripcion'] ?? '';
        $norma = $_POST['norma'] ?? '';
        $descriptores = $_POST['descriptors'] ?? [];

        if (empty($descripcion) || empty($norma) || empty($descriptores)) {
            sendResponse(false, '', 'Todos los campos son obligatorios');
        }

        $query = "INSERT INTO indicadores (descripcion, norma) VALUES (:descripcion, :norma)";
        $stmt = $conexion->prepare($query);
        $stmt->execute(['descripcion' => $descripcion, 'norma' => $norma]);
        $indicator_id = $conexion->lastInsertId();

        foreach ($descriptores as $descriptor) {
            $query = "INSERT INTO descriptores (indicator_id, descriptor) VALUES (:indicator_id, :descriptor)";
            $stmt = $conexion->prepare($query);
            $stmt->execute(['indicator_id' => $indicator_id, 'descriptor' => $descriptor]);
        }

        sendResponse(true, 'Indicador creado con éxito');
    } elseif ($action === 'update') {
        $indicador_id = $_POST['indicador_id'] ?? '';
        $descripcion = $_POST['descripcion'] ?? '';
        $norma = $_POST['norma'] ?? '';
        $descriptores = $_POST['descriptors'] ?? [];

        if (empty($indicador_id) || empty($descripcion) || empty($norma) || empty($descriptores)) {
            sendResponse(false, '', 'Todos los campos son obligatorios');
        }

        $query = "UPDATE indicadores SET descripcion = :descripcion, norma = :norma WHERE id = :id";
        $stmt = $conexion->prepare($query);
        $stmt->execute(['descripcion' => $descripcion, 'norma' => $norma, 'id' => $indicador_id]);

        $query = "DELETE FROM descriptores WHERE indicator_id = :indicator_id";
        $stmt = $conexion->prepare($query);
        $stmt->execute(['indicator_id' => $indicador_id]);

        foreach ($descriptores as $descriptor) {
            $query = "INSERT INTO descriptores (indicator_id, descriptor) VALUES (:indicator_id, :descriptor)";
            $stmt = $conexion->prepare($query);
            $stmt->execute(['indicator_id' => $indicador_id, 'descriptor' => $descriptor]);
        }

        sendResponse(true, 'Indicador actualizado con éxito');
    } elseif ($action === 'delete') {
        $id = $_POST['id'] ?? '';

        if (empty($id)) {
            sendResponse(false, '', 'ID del indicador no proporcionado');
        }

        $query = "DELETE FROM descriptores WHERE indicator_id = :indicator_id";
        $stmt = $conexion->prepare($query);
        $stmt->execute(['indicator_id' => $id]);

        $query = "DELETE FROM indicadores WHERE id = :id";
        $stmt = $conexion->prepare($query);
        $stmt->execute(['id' => $id]);

        sendResponse(true, 'Indicador eliminado con éxito');
    } else {
        sendResponse(false, '', 'Acción no válida');
    }
} catch (PDOException $e) {
    error_log("Error en IndicatorController: " . $e->getMessage());
    sendResponse(false, '', 'Error en el servidor');
}