<?php
session_start();
require_once '../config/database.php';

try {
    $conexion = getDatabaseConnection();
    $anio = getActiveAcademicYear($conexion);
    $anio_lectivo_id = getActiveAcademicYearId($conexion);
    $hasPcaAnio = dbColumnExists($conexion, 'profesor_curso_asignatura', 'id_anio_lectivo');
    
    // Obtener ID del profesor
    $stmt = $conexion->prepare("SELECT id_profesor FROM profesores WHERE id_usuario = ?");
    $stmt->execute([$_SESSION['user_id']]);
    $profesor = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$profesor) {
        throw new Exception('Profesor no encontrado');
    }
    
    $id_profesor = $profesor['id_profesor'];
    
    // Contar estudiantes asignados
    if ($anio_lectivo_id && dbTableExists($conexion, 'matriculas')) {
        $stmt = $conexion->prepare("
            SELECT COUNT(DISTINCT a.id_alumno) as total
            FROM profesor_curso_asignatura pca
            INNER JOIN matriculas m ON m.id_curso = pca.id_curso AND m.id_anio_lectivo = :id_anio_lectivo
            INNER JOIN alumnos a ON a.id_alumno = m.id_alumno
            WHERE pca.id_profesor = :id_profesor
              " . ($hasPcaAnio ? "AND pca.id_anio_lectivo = :id_anio_lectivo" : "") . "
              AND a.estado = 1
        ");
        $stmt->execute([':id_profesor' => $id_profesor, ':id_anio_lectivo' => $anio_lectivo_id]);
        $estudiantes = (int)$stmt->fetchColumn();
    } else {
        $stmt = $conexion->prepare("
            SELECT COUNT(DISTINCT a.id_alumno) as total
            FROM alumnos a
            INNER JOIN profesor_curso_asignatura pca ON a.id_curso = pca.id_curso
            WHERE pca.id_profesor = ?" . (($hasPcaAnio && $anio_lectivo_id) ? " AND pca.id_anio_lectivo = ?" : "") . "
              AND a.estado = 1
        ");
        $params = [$id_profesor];
        if ($hasPcaAnio && $anio_lectivo_id) $params[] = $anio_lectivo_id;
        $stmt->execute($params);
        $estudiantes = (int)$stmt->fetch(PDO::FETCH_ASSOC)['total'];
    }
    
    // Contar cursos asignados
    if ($anio_lectivo_id && dbTableExists($conexion, 'matriculas')) {
        $stmt = $conexion->prepare("
            SELECT COUNT(DISTINCT pca.id_curso) as total
            FROM profesor_curso_asignatura pca
            INNER JOIN matriculas m ON m.id_curso = pca.id_curso AND m.id_anio_lectivo = :id_anio_lectivo
            WHERE pca.id_profesor = :id_profesor
              " . ($hasPcaAnio ? "AND pca.id_anio_lectivo = :id_anio_lectivo" : "") . "
        ");
        $stmt->execute([':id_profesor' => $id_profesor, ':id_anio_lectivo' => $anio_lectivo_id]);
        $cursos = (int)$stmt->fetchColumn();
    } else {
        $stmt = $conexion->prepare("
            SELECT COUNT(DISTINCT id_curso) as total
            FROM profesor_curso_asignatura
            WHERE id_profesor = ?" . (($hasPcaAnio && $anio_lectivo_id) ? " AND id_anio_lectivo = ?" : "") . "
        ");
        $params = [$id_profesor];
        if ($hasPcaAnio && $anio_lectivo_id) $params[] = $anio_lectivo_id;
        $stmt->execute($params);
        $cursos = (int)$stmt->fetch(PDO::FETCH_ASSOC)['total'];
    }
    
    // Contar evaluaciones realizadas
    $stmt = $conexion->prepare("
        SELECT COUNT(*) as total
        FROM evaluaciones e
        INNER JOIN profesor_curso_asignatura pca ON e.id_curso = pca.id_curso AND e.id_asignatura = pca.id_asignatura
        WHERE pca.id_profesor = :id_profesor
          " . (($hasPcaAnio && $anio_lectivo_id) ? "AND pca.id_anio_lectivo = :id_anio_lectivo" : "") . "
          AND e.anio = :anio
    ");
    $params = [':id_profesor' => $id_profesor, ':anio' => $anio];
    if (($hasPcaAnio && $anio_lectivo_id) && strpos($stmt->queryString, ':id_anio_lectivo') !== false) {
        $params[':id_anio_lectivo'] = $anio_lectivo_id;
    }
    $stmt->execute($params);
    $evaluaciones = (int)$stmt->fetch(PDO::FETCH_ASSOC)['total'];
    
    $estadisticas = [
        'estudiantes' => $estudiantes,
        'cursos' => $cursos,
        'evaluaciones' => $evaluaciones
    ];
    
    echo json_encode(['success' => true, 'estadisticas' => $estadisticas]);
} catch (Exception $e) {
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
?>
