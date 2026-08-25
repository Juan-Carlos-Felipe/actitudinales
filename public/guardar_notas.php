<?php
require_once '../config/database.php';

header('Content-Type: application/json');

try {
    if (
        !isset($_POST['id_alumno']) ||
        !isset($_POST['id_curso']) ||
        !isset($_POST['mes']) ||
        !isset($_POST['descriptores'])
    ) {
        throw new Exception('Faltan datos requeridos');
    }

    $pdo = getDatabaseConnection();
    $pdo->beginTransaction();

    $id_alumno = (int)$_POST['id_alumno'];
    $id_curso = (int)$_POST['id_curso'];
    $id_profesor = 1;
    $mes = (string)$_POST['mes'];
    $anio = getActiveAcademicYear($pdo);
    $descriptores = is_array($_POST['descriptores']) ? $_POST['descriptores'] : [];

    $stmt_eval = $pdo->prepare("
        INSERT INTO evaluaciones (id_profesor, id_curso, mes, anio)
        VALUES (:id_profesor, :id_curso, :mes, :anio)
    ");
    $stmt_eval->execute([
        ':id_profesor' => $id_profesor,
        ':id_curso' => $id_curso,
        ':mes' => $mes,
        ':anio' => $anio
    ]);

    $id_evaluacion = (int)$pdo->lastInsertId();

    $stmt_nota = $pdo->prepare("
        INSERT INTO notas (id_evaluacion, id_alumno, id_criterio, evaluacion, id_indicador)
        SELECT :id_evaluacion, :id_alumno, d.id_criterio, 1, d.id_indicador
        FROM descriptores d
        WHERE d.id_descriptor = :id_descriptor
    ");

    foreach ($descriptores as $descriptor) {
        $stmt_nota->execute([
            ':id_evaluacion' => $id_evaluacion,
            ':id_alumno' => $id_alumno,
            ':id_descriptor' => (int)$descriptor
        ]);
    }

    $pdo->commit();
    echo json_encode(['success' => true]);

} catch (Exception $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
?> 
