<?php

require '../../config/database.php';

class CourseController {
    public static function getCourses() {
        try {
            $db = getDatabaseConnection();
            // Actualiza la consulta con los nombres correctos de las columnas
            $stmt = $db->query("SELECT id_curso, nombre FROM cursos");
            $courses = $stmt->fetchAll(PDO::FETCH_ASSOC);
            echo json_encode($courses);
        } catch (PDOException $e) {
            echo json_encode(["error" => "Error al obtener los cursos: " . $e->getMessage()]);
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    CourseController::getCourses();
}
