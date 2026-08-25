<?php
session_start();
require_once '../config/database.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'No autorizado']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Método no permitido']);
    exit;
}

$id_curso = $_POST['id_curso'] ?? null;

if (!$id_curso) {
    echo json_encode(['success' => false, 'error' => 'ID de curso no proporcionado']);
    exit;
}

try {
    $pdo = getDatabaseConnection();
    
    // Verificar si tiene estudiantes
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM alumnos WHERE id_curso = :id");
    $stmt->execute([':id' => $id_curso]);
    if ($stmt->fetchColumn() > 0) {
        echo json_encode(['success' => false, 'error' => 'No se puede eliminar el curso porque tiene estudiantes asociados. Elimine o mueva los estudiantes primero.']);
        exit;
    }

    $pdo->beginTransaction();

    // Eliminar asignaciones de asignaturas
    $stmt = $pdo->prepare("DELETE FROM curso_asignatura WHERE id_curso = :id");
    $stmt->execute([':id' => $id_curso]);

    // Eliminar el curso
    $stmt = $pdo->prepare("DELETE FROM cursos WHERE id_curso = :id");
    $stmt->execute([':id' => $id_curso]);

    $pdo->commit();

    echo json_encode(['success' => true, 'message' => 'Curso eliminado exitosamente']);

} catch (PDOException $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log("Error en eliminar_curso.php: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Error al eliminar el curso: ' . $e->getMessage()]);
}
