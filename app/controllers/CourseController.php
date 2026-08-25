<?php

require '../../config/database.php';

class CourseController {
    public static function getCourses() {
        try {
            $db = getDatabaseConnection();
            $anio_lectivo_id = getActiveAcademicYearId($db);
            if ($anio_lectivo_id && dbTableExists($db, 'matriculas')) {
                $stmt = $db->prepare("
                    SELECT DISTINCT c.id_curso AS id, c.nombre
                    FROM cursos c
                    INNER JOIN matriculas m ON m.id_curso = c.id_curso
                    WHERE m.id_anio_lectivo = :id_anio_lectivo
                    ORDER BY c.nombre
                ");
                $stmt->execute(['id_anio_lectivo' => $anio_lectivo_id]);
                $courses = $stmt->fetchAll(PDO::FETCH_ASSOC);
            } else {
                $stmt = $db->query("SELECT id_curso AS id, nombre FROM cursos ORDER BY nombre");
                $courses = $stmt->fetchAll(PDO::FETCH_ASSOC);
            }
            echo json_encode($courses);
        } catch (PDOException $e) {
            echo json_encode(["error" => "Error al obtener los cursos: " . $e->getMessage()]);
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    CourseController::getCourses();
}
