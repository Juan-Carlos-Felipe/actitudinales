<?php
require '../../config/database.php';

header('Content-Type: application/json');

$data = json_decode(file_get_contents('php://input'), true);

$id_profesor = $data['id_profesor'];
$id_curso = $data['id_curso'];
$mes = $data['mes'];
$anio = isset($data['anio']) ? (int)$data['anio'] : null;
$descriptores = $data['descriptores'];

try {
    $pdo = getDatabaseConnection();
    if (!$anio) {
        $anio = getActiveAcademicYear($pdo);
    }
    $anio_lectivo_id = getActiveAcademicYearId($pdo);

    if ($anio_lectivo_id && dbTableExists($pdo, 'matriculas')) {
        $stmt = $pdo->prepare("
            SELECT 1
            FROM matriculas
            WHERE id_curso = :id_curso
              AND id_anio_lectivo = :id_anio_lectivo
            LIMIT 1
        ");
        $stmt->execute([':id_curso' => (int)$id_curso, ':id_anio_lectivo' => $anio_lectivo_id]);
        if (!$stmt->fetchColumn()) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Curso no pertenece al año lectivo activo']);
            exit;
        }
    }

    $pdo->beginTransaction();

    $stmt = $pdo->prepare("
        SELECT id_evaluacion
        FROM evaluaciones
        WHERE id_profesor = :id_profesor AND id_curso = :id_curso AND mes = :mes AND anio = :anio
        LIMIT 1
    ");
    $stmt->execute([
        ':id_profesor' => $id_profesor,
        ':id_curso' => $id_curso,
        ':mes' => $mes,
        ':anio' => $anio
    ]);
    $id_evaluacion = $stmt->fetchColumn();

    if (!$id_evaluacion) {
        $stmt = $pdo->prepare("INSERT INTO evaluaciones (id_profesor, id_curso, mes, anio) VALUES (:id_profesor, :id_curso, :mes, :anio)");
        $stmt->execute([
            ':id_profesor' => $id_profesor,
            ':id_curso' => $id_curso,
            ':mes' => $mes,
            ':anio' => $anio
        ]);
        $id_evaluacion = $pdo->lastInsertId();
    }

    $stmt = $pdo->prepare("DELETE FROM evaluaciones_descriptores WHERE id_evaluacion = :id_evaluacion");
    $stmt->execute([':id_evaluacion' => $id_evaluacion]);

    if (is_array($descriptores) && !empty($descriptores)) {
        $stmt = $pdo->prepare("INSERT INTO evaluaciones_descriptores (id_evaluacion, id_descriptor) VALUES (:id_evaluacion, :id_descriptor)");
        foreach ($descriptores as $id_descriptor) {
            $stmt->execute([
                ':id_evaluacion' => $id_evaluacion,
                ':id_descriptor' => $id_descriptor
            ]);
        }
    }

    $pdo->commit();
    echo json_encode(['success' => true, 'message' => 'Evaluación guardada correctamente']);
} catch (Exception $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Error interno']);
}
?>
