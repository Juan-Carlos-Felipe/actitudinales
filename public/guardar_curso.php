<?php
session_start();
require_once '../config/database.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'No autorizado']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Método no permitido']);
    exit;
}

$nombre = $_POST['nombre'] ?? '';
$asignaturas_json = $_POST['asignaturas'] ?? '[]';
$id_profesor_jefe = isset($_POST['id_profesor_jefe']) && $_POST['id_profesor_jefe'] !== '' ? (int)$_POST['id_profesor_jefe'] : null;

if (empty($nombre)) {
    echo json_encode(['success' => false, 'error' => 'El nombre del curso es obligatorio']);
    exit;
}

$asignaturas = json_decode($asignaturas_json, true);

try {
    $pdo = getDatabaseConnection();
    $pdo->beginTransaction();

    $col = $pdo->query("SHOW COLUMNS FROM cursos LIKE 'id_profesor_jefe'")->fetch(PDO::FETCH_ASSOC);
    if (!$col) {
        $pdo->exec("ALTER TABLE cursos ADD COLUMN id_profesor_jefe int(11) DEFAULT NULL");
    }
    $col = $pdo->query("SHOW COLUMNS FROM curso_asignatura LIKE 'obligatoria'")->fetch(PDO::FETCH_ASSOC);
    if (!$col) {
        $pdo->exec("ALTER TABLE curso_asignatura ADD COLUMN obligatoria tinyint(1) NOT NULL DEFAULT 1");
    }
    
    // Verificar si ya existe un curso con ese nombre
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM cursos WHERE nombre = :nombre");
    $stmt->execute([':nombre' => $nombre]);
    if ($stmt->fetchColumn() > 0) {
        echo json_encode(['success' => false, 'error' => 'Ya existe un curso con este nombre']);
        exit;
    }

    $stmt = $pdo->prepare("INSERT INTO cursos (nombre, id_profesor_jefe) VALUES (:nombre, :id_profesor_jefe)");
    $stmt->execute([':nombre' => $nombre, ':id_profesor_jefe' => $id_profesor_jefe]);
    
    $id_curso = $pdo->lastInsertId();

    // Insertar asignaciones
    if (!empty($asignaturas) && is_array($asignaturas)) {
        $stmt = $pdo->prepare("INSERT INTO curso_asignatura (id_curso, id_asignatura, obligatoria) VALUES (:curso_id, :asignatura_id, :obligatoria)");
        foreach ($asignaturas as $asig) {
            if (is_array($asig)) {
                $asig_id = isset($asig['id']) ? (int)$asig['id'] : (isset($asig['id_asignatura']) ? (int)$asig['id_asignatura'] : null);
                $obligatoria = isset($asig['obligatoria']) ? (int)(!!$asig['obligatoria']) : 1;
            } else {
                $asig_id = (int)$asig;
                $obligatoria = 1;
            }
            if (!$asig_id) {
                continue;
            }
            $stmt->execute([
                ':curso_id' => $id_curso,
                ':asignatura_id' => $asig_id,
                ':obligatoria' => $obligatoria
            ]);
        }
    }

    $pdo->commit();

    echo json_encode([
        'success' => true, 
        'message' => 'Curso creado exitosamente',
        'id_curso' => $id_curso
    ]);

} catch (PDOException $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log("Error en guardar_curso.php: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Error al guardar el curso: ' . $e->getMessage()]);
}
