<?php

require '../../config/database.php';

class StudentController {
    public static function getStudents($courseId) {
        try {
            // Obtener la conexión a la base de datos
            $db = getDatabaseConnection();
            
            $anio_lectivo_id = getActiveAcademicYearId($db);
            if ($anio_lectivo_id && dbTableExists($db, 'matriculas')) {
                $stmt = $db->prepare("
                    SELECT a.id_alumno, a.nombres, a.apellidos
                    FROM matriculas m
                    INNER JOIN alumnos a ON a.id_alumno = m.id_alumno
                    WHERE m.id_curso = :id_curso
                      AND m.id_anio_lectivo = :id_anio_lectivo
                      AND a.estado = 1
                    ORDER BY a.apellidos, a.nombres
                ");
                $stmt->execute([':id_curso' => (int)$courseId, ':id_anio_lectivo' => $anio_lectivo_id]);
            } else {
                $stmt = $db->prepare("
                    SELECT id_alumno, nombres, apellidos
                    FROM alumnos
                    WHERE id_curso = :id_curso
                      AND estado = 1
                    ORDER BY apellidos, nombres
                ");
                $stmt->execute([':id_curso' => (int)$courseId]);
            }
            
            // Obtener todos los resultados
            $students = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            // Devolver los estudiantes en formato JSON
            echo json_encode($students);
        } catch (PDOException $e) {
            // En caso de error, devolver un mensaje de error
            echo json_encode(["error" => "Error al obtener los estudiantes: " . $e->getMessage()]);
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['id_curso'])) {
    // Obtener el id del curso desde la URL
    $courseId = $_GET['id_curso'];
    
    // Llamar al método para obtener los estudiantes
    StudentController::getStudents($courseId);
}
?>
