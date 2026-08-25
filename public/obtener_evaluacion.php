<?php
require_once __DIR__ . '/../config/database.php';

header('Content-Type: application/json');

if (!isset($_POST['alumno_id']) || !isset($_POST['asignatura_id']) || !isset($_POST['mes'])) {
    http_response_code(400);
    echo json_encode(['error' => 'Faltan parámetros']);
    exit;
}

try {
    $conexion = getDatabaseConnection();
    ensureEvaluacionActitudinalIASchema($conexion);
    
    $alumno_id = $_POST['alumno_id'];
    $asignatura_id = $_POST['asignatura_id'];
    $mes = $_POST['mes'];
    
    // Obtener la evaluación principal
    $stmt = $conexion->prepare("
        SELECT
            id AS id_evaluacion,
            promedio_final,
            promedio_calculado,
            nota_manual,
            observacion_original,
            observacion_final,
            observacion_ia,
            ia_sugerencias_json,
            ia_nota_sugerida,
            ia_indicadores_final_json
        FROM evaluaciones_alumnos
        WHERE id_alumno = :alumno_id 
        AND id_asignatura = :asignatura_id 
        AND mes = :mes
        ORDER BY anio DESC, fecha_evaluacion DESC
        LIMIT 1
    ");
    
    $stmt->execute([
        'alumno_id' => $alumno_id,
        'asignatura_id' => $asignatura_id,
        'mes' => $mes
    ]);
    
    $evaluacion = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$evaluacion) {
        echo json_encode(null);
        exit;
    }
    
    // Obtener los detalles (descriptores marcados)
    $stmtDetalles = $conexion->prepare("
        SELECT id_descriptor, estado
        FROM evaluaciones_descriptores
        WHERE id_evaluacion = :id_evaluacion
    ");
    
    $stmtDetalles->execute(['id_evaluacion' => $evaluacion['id_evaluacion']]);
    $detalles = $stmtDetalles->fetchAll(PDO::FETCH_ASSOC);
    
    // Formatear respuesta
    $respuesta = [
        'id_evaluacion' => $evaluacion['id_evaluacion'],
        'promedio_final' => $evaluacion['promedio_final'],
        'promedio_calculado' => $evaluacion['promedio_calculado'] ?? null,
        'nota_manual' => isset($evaluacion['nota_manual']) ? (int)$evaluacion['nota_manual'] : 0,
        'observacion_original' => $evaluacion['observacion_original'],
        'observacion_final' => $evaluacion['observacion_final'],
        'observacion_ia' => isset($evaluacion['observacion_ia']) ? (int)$evaluacion['observacion_ia'] : 0,
        'ia_sugerencias_json' => $evaluacion['ia_sugerencias_json'],
        'ia_nota_sugerida' => $evaluacion['ia_nota_sugerida'],
        'ia_indicadores_final_json' => $evaluacion['ia_indicadores_final_json'] ?? '',
        'descriptores' => []
    ];
    
    foreach ($detalles as $detalle) {
        $respuesta['descriptores'][$detalle['id_descriptor']] = (int)$detalle['estado'];
    }
    
    echo json_encode($respuesta);

} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['error' => 'Error al cargar evaluación: ' . $e->getMessage()]);
    exit;
}
