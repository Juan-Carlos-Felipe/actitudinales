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

$curso_id = $_POST['curso_id'] ?? null;
$nombre = $_POST['nombre'] ?? '';
$asignaturas_json = $_POST['asignaturas'] ?? null;
$id_profesor_jefe_provided = array_key_exists('id_profesor_jefe', $_POST);
$id_profesor_jefe = $id_profesor_jefe_provided && $_POST['id_profesor_jefe'] !== '' ? (int)$_POST['id_profesor_jefe'] : null;

if (!$curso_id || empty($nombre)) {
    echo json_encode(['success' => false, 'error' => 'ID y nombre del curso son obligatorios']);
    exit;
}

$asignaturas = null;
if ($asignaturas_json !== null) {
    $asignaturas = json_decode($asignaturas_json, true);
    if (!is_array($asignaturas)) {
        echo json_encode(['success' => false, 'error' => 'Formato de asignaturas inválido']);
        exit;
    }
}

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

    if ($id_profesor_jefe_provided) {
        $stmt = $pdo->prepare("UPDATE cursos SET nombre = :nombre, id_profesor_jefe = :id_profesor_jefe WHERE id_curso = :id");
        $stmt->execute([':nombre' => $nombre, ':id_profesor_jefe' => $id_profesor_jefe, ':id' => $curso_id]);
    } else {
        $stmt = $pdo->prepare("UPDATE cursos SET nombre = :nombre WHERE id_curso = :id");
        $stmt->execute([':nombre' => $nombre, ':id' => $curso_id]);
    }

    if (is_array($asignaturas)) {
        $stmt = $pdo->prepare("DELETE FROM curso_asignatura WHERE id_curso = :id");
        $stmt->execute([':id' => $curso_id]);

        if (!empty($asignaturas)) {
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
                    ':curso_id' => $curso_id,
                    ':asignatura_id' => $asig_id,
                    ':obligatoria' => $obligatoria
                ]);
            }
        }
    }

    $pdo->commit();

    echo json_encode([
        'success' => true,
        'message' => 'Curso actualizado exitosamente'
    ]);

} catch (PDOException $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log("Error en actualizar_curso.php: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Error al actualizar el curso: ' . $e->getMessage()]);
}
