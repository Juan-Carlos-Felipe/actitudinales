<?php
require_once '../config/database.php';

header('Content-Type: application/json');

try {
    $conexion = getDatabaseConnection();
    $anio_lectivo_id = getActiveAcademicYearId($conexion);
    $hasMallaAnual = dbTableExists($conexion, 'curso_asignatura_anio');
    $hasPcaAnio = dbColumnExists($conexion, 'profesor_curso_asignatura', 'id_anio_lectivo');
    
    $curso_id = isset($_POST['curso_id']) ? $_POST['curso_id'] : null;
    $profesor_id = isset($_POST['profesor_id']) ? $_POST['profesor_id'] : null;

    if ($anio_lectivo_id && dbTableExists($conexion, 'matriculas')) {
        $stmt = $conexion->prepare("
            SELECT 1
            FROM matriculas
            WHERE id_curso = :curso_id
              AND id_anio_lectivo = :id_anio_lectivo
            LIMIT 1
        ");
        $stmt->execute([':curso_id' => (int)$curso_id, ':id_anio_lectivo' => $anio_lectivo_id]);
        if (!$stmt->fetchColumn()) {
            echo json_encode([
                'success' => true,
                'data' => [],
                'debug' => [
                    'curso_id' => $curso_id,
                    'profesor_id' => $profesor_id
                ]
            ]);
            exit;
        }
    }
    
    if ($anio_lectivo_id && $hasMallaAnual) {
        $query = "SELECT
                    a.id_asignatura,
                    a.nombre,
                    IF(pca.id_profesor IS NOT NULL, 1, 0) as asignada
                  FROM curso_asignatura_anio caa
                  INNER JOIN asignaturas a ON a.id_asignatura = caa.id_asignatura
                  LEFT JOIN profesor_curso_asignatura pca ON
                      pca.id_asignatura = caa.id_asignatura AND
                      pca.id_curso = caa.id_curso AND
                      pca.id_profesor = ?" . ($hasPcaAnio ? " AND pca.id_anio_lectivo = ?" : "") . "
                  WHERE caa.id_curso = ?
                    AND caa.id_anio_lectivo = ?
                    AND caa.activa = 1
                  ORDER BY a.nombre";
        $params = [];
        $params[] = (int)$profesor_id;
        if ($hasPcaAnio) $params[] = (int)$anio_lectivo_id;
        $params[] = (int)$curso_id;
        $params[] = (int)$anio_lectivo_id;
        $stmt = $conexion->prepare($query);
        $stmt->execute($params);
    } else {
        $query = "SELECT 
                    a.id_asignatura, 
                    a.nombre,
                    IF(pca.id_profesor IS NOT NULL, 1, 0) as asignada
                  FROM asignaturas a
                  INNER JOIN curso_asignatura ca ON ca.id_asignatura = a.id_asignatura AND ca.id_curso = ?
                  LEFT JOIN profesor_curso_asignatura pca ON 
                      pca.id_asignatura = a.id_asignatura AND 
                      pca.id_curso = ? AND 
                      pca.id_profesor = ?" . (($hasPcaAnio && $anio_lectivo_id) ? " AND pca.id_anio_lectivo = ?" : "") . "
                  ORDER BY a.nombre";
        $params = [(int)$curso_id, (int)$curso_id, (int)$profesor_id];
        if ($hasPcaAnio && $anio_lectivo_id) $params[] = (int)$anio_lectivo_id;
        $stmt = $conexion->prepare($query);
        $stmt->execute($params);
    }
    
    $asignaturas = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    echo json_encode([
        'success' => true,
        'data' => $asignaturas,
        'debug' => [
            'curso_id' => $curso_id,
            'profesor_id' => $profesor_id
        ]
    ]);

} catch (Exception $e) {
    error_log("Error en obtener_asignaturas_curso.php: " . $e->getMessage());
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage()
    ]);
}

$conexion = null;
?>
