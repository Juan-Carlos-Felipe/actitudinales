<?php
session_start();
require_once '../config/database.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'No autorizado']);
    exit;
}

$id_curso = $_GET['id'] ?? null;

if (!$id_curso) {
    echo json_encode(['success' => false, 'error' => 'ID de curso no proporcionado']);
    exit;
}

try {
    $pdo = getDatabaseConnection();

    $hasJefe = (bool)$pdo->query("SHOW COLUMNS FROM cursos LIKE 'id_profesor_jefe'")->fetch(PDO::FETCH_ASSOC);
    $hasObligatoria = (bool)$pdo->query("SHOW COLUMNS FROM curso_asignatura LIKE 'obligatoria'")->fetch(PDO::FETCH_ASSOC);

    // Obtener datos del curso
    $selectCurso = $hasJefe ? "SELECT id_curso, nombre, id_profesor_jefe FROM cursos WHERE id_curso = :id" : "SELECT id_curso, nombre FROM cursos WHERE id_curso = :id";
    $stmt = $pdo->prepare($selectCurso);
    $stmt->execute([':id' => $id_curso]);
    $curso = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$curso) {
        echo json_encode(['success' => false, 'error' => 'Curso no encontrado']);
        exit;
    }

    // Obtener asignaturas con estado de asignación
    $obligatoriaSelect = $hasObligatoria ? "COALESCE(ca.obligatoria, 1) as obligatoria" : "1 as obligatoria";
    $query = "SELECT 
                a.id_asignatura, 
                a.nombre, 
                CASE WHEN ca.id_curso IS NOT NULL THEN 1 ELSE 0 END as asignada,
                {$obligatoriaSelect}
              FROM asignaturas a 
              LEFT JOIN curso_asignatura ca ON a.id_asignatura = ca.id_asignatura AND ca.id_curso = :id_curso 
              ORDER BY a.nombre";
    
    $stmt = $pdo->prepare($query);
    $stmt->execute([':id_curso' => $id_curso]);
    $asignaturas = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Convertir 'asignada' a booleano para JS
    foreach ($asignaturas as &$asig) {
        $asig['asignada'] = (bool)$asig['asignada'];
        $asig['obligatoria'] = (bool)($asig['obligatoria'] ?? 1);
    }

    echo json_encode([
        'success' => true,
        'curso' => $curso,
        'asignaturas' => $asignaturas
    ]);

} catch (PDOException $e) {
    error_log("Error en obtener_curso.php: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Error al obtener datos: ' . $e->getMessage()]);
}
