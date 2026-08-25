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

$id_asignatura = $_POST['id_asignatura'] ?? null;

if (!$id_asignatura) {
    echo json_encode(['success' => false, 'error' => 'ID de asignatura no proporcionado']);
    exit;
}

try {
    $pdo = getDatabaseConnection();
    
    // Verificar si está asignada a algún curso
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM curso_asignatura WHERE id_asignatura = :id");
    $stmt->execute([':id' => $id_asignatura]);
    if ($stmt->fetchColumn() > 0) {
        echo json_encode(['success' => false, 'error' => 'No se puede eliminar la asignatura porque está asignada a cursos.']);
        exit;
    }
    if (dbTableExists($pdo, 'curso_asignatura_anio')) {
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM curso_asignatura_anio WHERE id_asignatura = :id");
        $stmt->execute([':id' => $id_asignatura]);
        if ($stmt->fetchColumn() > 0) {
            echo json_encode(['success' => false, 'error' => 'No se puede eliminar la asignatura porque está activa en mallas anuales.']);
            exit;
        }
    }

    $pdo->beginTransaction();

    // Eliminar asignaciones de profesores (si existen)
    $stmt = $pdo->prepare("DELETE FROM profesor_curso_asignatura WHERE id_asignatura = :id");
    $stmt->execute([':id' => $id_asignatura]);

    // Eliminar asignaciones de estudiantes (si existen)
    if (dbTableExists($pdo, 'estudiante_asignatura')) {
        $stmt = $pdo->prepare("DELETE FROM estudiante_asignatura WHERE id_asignatura = :id");
        $stmt->execute([':id' => $id_asignatura]);
    }

    // Eliminar la asignatura
    $stmt = $pdo->prepare("DELETE FROM asignaturas WHERE id_asignatura = :id");
    $stmt->execute([':id' => $id_asignatura]);

    $pdo->commit();

    echo json_encode(['success' => true, 'message' => 'Asignatura eliminada exitosamente']);

} catch (PDOException $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log("Error en eliminar_asignatura.php: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Error al eliminar la asignatura: ' . $e->getMessage()]);
}
