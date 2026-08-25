<?php
session_start();
require_once '../app/controllers/AlumnoController.php';
require_once '../config/database.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'error' => 'No autorizado']);
    exit;
}

if (!in_array((int)($_SESSION['id_rol'] ?? 0), [1, 2, 3], true)) {
    echo json_encode(['success' => false, 'error' => 'No autorizado']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'error' => 'Método no permitido']);
    exit;
}

$id_curso = $_POST['curso_id'] ?? '';

if (empty($id_curso)) {
    echo json_encode(['success' => false, 'error' => 'ID de curso requerido']);
    exit;
}

$rol = (int)($_SESSION['id_rol'] ?? 0);
$isAdmin = in_array($rol, [1, 2], true);
$idCursoInt = (int)$id_curso;

if (!$isAdmin) {
    try {
        $conexion = getDatabaseConnection();
        $anio_lectivo_id = getActiveAcademicYearId($conexion);
        $hasPcaAnio = dbColumnExists($conexion, 'profesor_curso_asignatura', 'id_anio_lectivo');

        $stmtP = $conexion->prepare("SELECT id_profesor FROM profesores WHERE id_usuario = :id LIMIT 1");
        $stmtP->execute([':id' => (int)$_SESSION['user_id']]);
        $idProfesor = (int)($stmtP->fetchColumn() ?: 0);

        if ($idProfesor <= 0) {
            echo json_encode(['success' => false, 'error' => 'Profesor no encontrado']);
            exit;
        }

        $sql = "SELECT 1 FROM profesor_curso_asignatura WHERE id_profesor = :id_profesor AND id_curso = :id_curso";
        if ($hasPcaAnio && $anio_lectivo_id) {
            $sql .= " AND id_anio_lectivo = :id_anio_lectivo";
        }
        $sql .= " LIMIT 1";

        $stmtOk = $conexion->prepare($sql);
        $params = [
            ':id_profesor' => $idProfesor,
            ':id_curso' => $idCursoInt,
        ];
        if ($hasPcaAnio && $anio_lectivo_id) $params[':id_anio_lectivo'] = (int)$anio_lectivo_id;
        $stmtOk->execute($params);
        $ok = (bool)$stmtOk->fetchColumn();

        if (!$ok) {
            echo json_encode(['success' => false, 'error' => 'No autorizado para este curso']);
            exit;
        }
    } catch (Throwable $e) {
        echo json_encode(['success' => false, 'error' => 'No autorizado']);
        exit;
    }
}

$controller = new AlumnoController();
$result = $controller->obtenerAlumnosPorCurso($idCursoInt);

echo json_encode($result);
?>
