<?php
require_once '../config/database.php';

header('Content-Type: application/json');

try {
    $conexion = getDatabaseConnection();
    $anio_lectivo_id = getActiveAcademicYearId($conexion);
    $hasPcaAnio = dbColumnExists($conexion, 'profesor_curso_asignatura', 'id_anio_lectivo');
    
    // Cambiar para aceptar tanto JSON como POST regular
    $data = $_POST;
    if (empty($_POST)) {
        $data = json_decode(file_get_contents('php://input'), true);
    }
    
    // Verificar si viene el ID de asignación
    if (isset($data['asignacion_id'])) {
        $stmt = $conexion->prepare("
            DELETE FROM profesor_curso_asignatura 
            WHERE id = :asignacion_id
        ");
        $stmt->execute(['asignacion_id' => $data['asignacion_id']]);
    } 
    // Si no, usar los IDs individuales
    else if (isset($data['profesor_id']) && isset($data['curso_id']) && isset($data['asignatura_id'])) {
        $stmt = $conexion->prepare("
            DELETE FROM profesor_curso_asignatura 
            WHERE id_profesor = :profesor_id 
            AND id_curso = :curso_id 
            AND id_asignatura = :asignatura_id
            " . (($hasPcaAnio && $anio_lectivo_id) ? "AND id_anio_lectivo = :id_anio_lectivo" : "") . "
        ");
        
        $params = [
            'profesor_id' => $data['profesor_id'],
            'curso_id' => $data['curso_id'],
            'asignatura_id' => $data['asignatura_id']
        ];
        if (strpos($stmt->queryString, ':id_anio_lectivo') !== false) {
            $params['id_anio_lectivo'] = $anio_lectivo_id;
        }
        $stmt->execute($params);
    } else {
        throw new Exception('Datos incompletos para la eliminación');
    }

    echo json_encode(['success' => true]);

} catch (Exception $e) {
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
?>
