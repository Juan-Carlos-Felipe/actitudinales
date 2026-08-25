<?php
session_start();
require_once '../config/database.php';

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['error' => 'No autorizado']);
    exit;
}

if (!isset($_POST['curso_id'])) {
    echo json_encode(['error' => 'Curso no especificado']);
    exit;
}

try {
    $conexion = getDatabaseConnection();
    $anio_lectivo_id = getActiveAcademicYearId($conexion);
    
    if ($anio_lectivo_id && dbTableExists($conexion, 'matriculas')) {
        $query = "
            SELECT a.*, c.nombre as curso_nombre
            FROM matriculas m
            INNER JOIN alumnos a ON a.id_alumno = m.id_alumno
            INNER JOIN cursos c ON m.id_curso = c.id_curso
            WHERE m.id_curso = :curso_id
              AND m.id_anio_lectivo = :id_anio_lectivo
              AND a.estado = 1
            ORDER BY a.apellidos, a.nombres
        ";
        $stmt = $conexion->prepare($query);
        $stmt->execute(['curso_id' => (int)$_POST['curso_id'], 'id_anio_lectivo' => $anio_lectivo_id]);
    } else {
        $query = "SELECT a.*, c.nombre as curso_nombre 
                 FROM alumnos a 
                 LEFT JOIN cursos c ON a.id_curso = c.id_curso 
                 WHERE a.id_curso = :curso_id AND a.estado = 1 
                 ORDER BY a.apellidos, a.nombres";
        $stmt = $conexion->prepare($query);
        $stmt->execute(['curso_id' => (int)$_POST['curso_id']]);
    }
    
    $estudiantes = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    echo json_encode($estudiantes);

} catch (PDOException $e) {
    echo json_encode(['error' => 'Error en la base de datos']);
}
