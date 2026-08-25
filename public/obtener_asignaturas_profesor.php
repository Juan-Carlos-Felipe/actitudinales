<?php
session_start();
require_once '../config/database.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'error' => 'No autorizado']);
    exit;
}

if (!isset($_POST['curso_id']) || !isset($_POST['profesor_id'])) {
    echo json_encode(['success' => false, 'error' => 'Datos incompletos']);
    exit;
}

$curso_id = intval($_POST['curso_id']);
$profesor_id = intval($_POST['profesor_id']);

try {
    $pdo = getDatabaseConnection();
    $anio_lectivo_id = getActiveAcademicYearId($pdo);
    $hasMallaAnual = dbTableExists($pdo, 'curso_asignatura_anio');
    $hasPcaAnio = dbColumnExists($pdo, 'profesor_curso_asignatura', 'id_anio_lectivo');

    // Obtener todas las asignaturas disponibles (asumiendo que todas las asignaturas pueden estar en cualquier curso,
    // o filtrar si existe una tabla curso_asignatura)
    // Revisando guardar_asignatura_estudiante.php, existe tabla 'curso_asignatura'.
    
    if ($anio_lectivo_id && $hasMallaAnual) {
        $hasMallaActiva = dbColumnExists($pdo, 'curso_asignatura_anio', 'activa');
        $query = "SELECT a.id_asignatura, a.nombre,
                    CASE WHEN pca.id_profesor IS NOT NULL THEN 1 ELSE 0 END as asignada
                  FROM curso_asignatura_anio caa
                  INNER JOIN asignaturas a ON a.id_asignatura = caa.id_asignatura
                  LEFT JOIN profesor_curso_asignatura pca ON
                    pca.id_asignatura = caa.id_asignatura AND
                    pca.id_curso = caa.id_curso AND
                    pca.id_profesor = :profesor_id" . ($hasPcaAnio ? " AND pca.id_anio_lectivo = :id_anio_lectivo" : "") . "
                  WHERE caa.id_curso = :curso_id
                    AND caa.id_anio_lectivo = :id_anio_lectivo
                    " . ($hasMallaActiva ? "AND caa.activa = 1" : "") . "
                  ORDER BY a.nombre";
    } else {
        $hasCursoAsignatura = dbTableExists($pdo, 'curso_asignatura');
        if ($hasCursoAsignatura) {
            $query = "SELECT a.id_asignatura, a.nombre,
                    CASE WHEN pca.id_profesor IS NOT NULL THEN 1 ELSE 0 END as asignada
                  FROM asignaturas a
                  INNER JOIN curso_asignatura ca ON a.id_asignatura = ca.id_asignatura
                  LEFT JOIN profesor_curso_asignatura pca ON 
                    pca.id_asignatura = a.id_asignatura AND 
                    pca.id_curso = ca.id_curso AND 
                    pca.id_profesor = :profesor_id" . ($hasPcaAnio && $anio_lectivo_id ? " AND pca.id_anio_lectivo = :id_anio_lectivo" : "") . "
                  WHERE ca.id_curso = :curso_id
                  ORDER BY a.nombre";
        } else {
            $query = "SELECT a.id_asignatura, a.nombre,
                    CASE WHEN pca.id_profesor IS NOT NULL THEN 1 ELSE 0 END as asignada
                  FROM asignaturas a
                  LEFT JOIN profesor_curso_asignatura pca ON
                    pca.id_asignatura = a.id_asignatura AND
                    pca.id_curso = :curso_id AND
                    pca.id_profesor = :profesor_id" . ($hasPcaAnio && $anio_lectivo_id ? " AND pca.id_anio_lectivo = :id_anio_lectivo" : "") . "
                  ORDER BY a.nombre";
        }
    }

    $stmt = $pdo->prepare($query);
    $params = [
        'profesor_id' => $profesor_id,
        'curso_id' => $curso_id,
    ];
    if (strpos($query, ':id_anio_lectivo') !== false) {
        $params['id_anio_lectivo'] = $anio_lectivo_id;
    }
    $stmt->execute($params);
    
    $asignaturas = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Convertir 1/0 a booleanos para JS si se desea, o dejar como int
    foreach ($asignaturas as &$asig) {
        $asig['asignada'] = (bool)$asig['asignada'];
    }

    echo json_encode(['success' => true, 'data' => $asignaturas]);

} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
?>
