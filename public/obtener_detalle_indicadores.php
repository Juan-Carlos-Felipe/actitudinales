<?php
session_start();
require_once '../config/database.php';

if (!isset($_SESSION['user_id'])) {
    header('Content-Type: application/json');
    echo json_encode(['error' => 'No autorizado']);
    exit;
}

if (!isset($_POST['alumno_id']) || !isset($_POST['asignatura_id']) || !isset($_POST['mes']) || !isset($_POST['anio'])) {
    header('Content-Type: application/json');
    echo json_encode(['error' => 'Faltan parámetros requeridos']);
    exit;
}

try {
    $conexion = getDatabaseConnection();
    
    // Obtener la evaluación del alumno
    $stmt = $conexion->prepare("    
        SELECT ea.*, i.descripcion as indicador_descripcion, i.norma,
               d.id as id_descriptor, d.descriptor, ed.estado as descriptor_estado
        FROM evaluaciones_alumnos ea
        INNER JOIN indicadores i ON i.id = ea.indicador_id
        LEFT JOIN descriptores d ON d.id_indicador = i.id
        LEFT JOIN evaluaciones_descriptores ed ON ed.id_descriptor = d.id
            AND ed.id_evaluacion = ea.id_evaluacion
        WHERE ea.id_alumno = :alumno_id
        AND ea.id_asignatura = :asignatura_id
        AND ea.mes = :mes
        AND YEAR(ea.fecha_evaluacion) = :anio
        ORDER BY i.id, d.id
    ");
    
    $stmt->execute([
        'alumno_id' => $_POST['alumno_id'],
        'asignatura_id' => $_POST['asignatura_id'],
        'mes' => $_POST['mes'],
        'anio' => $_POST['anio']
    ]);
    
    $resultados = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Organizar los resultados por indicador
    $indicadores = [];
    foreach ($resultados as $row) {
        $id_indicador = $row['id_indicador'];
        if (!isset($indicadores[$id_indicador])) {
            $indicadores[$id_indicador] = [
                'descripcion' => $row['indicador_descripcion'],
                'norma' => $row['norma'],
                'descriptores' => [],
                'nota' => 0
            ];
        }
        if ($row['id_descriptor']) {
            $indicadores[$id_indicador]['descriptores'][] = [
                'id' => $row['id_descriptor'],
                'descriptor' => $row['descriptor'],
                'estado' => $row['descriptor_estado']
            ];
        }
    }
    
    // Calcular nota para cada indicador
    foreach ($indicadores as &$indicador) {
        $total_descriptores = count($indicador['descriptores']);
        $descriptores_marcados = count(array_filter($indicador['descriptores'], 
            function($d) { return $d['estado'] == 1; }
        ));
        
        $porcentaje = ($descriptores_marcados / $total_descriptores) * 100;
        $nota = $porcentaje === 0 ? 1.0 : 1.0 + ($porcentaje * 6.0 / 100);
        $indicador['nota'] = round($nota * 10) / 10;
    }
    
    header('Content-Type: application/json');
    echo json_encode(['success' => true, 'indicadores' => array_values($indicadores)]);
    
} catch (PDOException $e) {
    header('Content-Type: application/json');
    echo json_encode(['error' => 'Error en la base de datos: ' . $e->getMessage()]);
}
