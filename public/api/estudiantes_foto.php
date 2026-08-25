<?php
session_start();
require_once __DIR__ . '/../../config/database.php';

header('Content-Type: application/json; charset=utf-8');

$json = static function (array $data, int $status = 200): void {
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
};

if (!isset($_SESSION['user_id'])) {
    $json(['ok' => false, 'error' => 'No autorizado'], 401);
}

if (strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'POST') {
    $json(['ok' => false, 'error' => 'Método no permitido'], 405);
}

$alumnoId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: null;
if (!$alumnoId) {
    $alumnoId = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: null;
}
if (!$alumnoId) {
    $json(['ok' => false, 'error' => 'ID de estudiante inválido'], 400);
}

$userId = (int)$_SESSION['user_id'];
$rol = (int)($_SESSION['id_rol'] ?? 0);

try {
    $db = getDatabaseConnection();
} catch (Throwable $e) {
    $json(['ok' => false, 'error' => 'No se pudo conectar a la base de datos'], 500);
}

ensureSystemSettingsSchema($db);
ensureAlumnosFotoSchema($db);

$cfg = [];
try {
    $cfg = $db->query("SELECT habilitar_foto_estudiante, permitir_foto_docente FROM configuracion_sistema WHERE id = 1 LIMIT 1")->fetch(PDO::FETCH_ASSOC) ?: [];
} catch (Throwable $e) {
    $cfg = [];
}
$habilitarFoto = (int)($cfg['habilitar_foto_estudiante'] ?? 0) === 1;
$permitirDocente = (int)($cfg['permitir_foto_docente'] ?? 0) === 1;

if (!$habilitarFoto) {
    $json(['ok' => false, 'error' => 'Funcionalidad deshabilitada'], 403);
}

$isAdmin = in_array($rol, [1, 2], true);
$isDocente = $rol === 3;
if (!$isAdmin && !$isDocente) {
    $json(['ok' => false, 'error' => 'Acceso denegado'], 403);
}
if ($isDocente && !$permitirDocente) {
    $json(['ok' => false, 'error' => 'Acceso denegado'], 403);
}

if ($isDocente) {
    $anioLectivoId = getActiveAcademicYearId($db);
    $hasPcaAnio = dbColumnExists($db, 'profesor_curso_asignatura', 'id_anio_lectivo');

    $stProf = $db->prepare("SELECT id_profesor FROM profesores WHERE id_usuario = :id LIMIT 1");
    $stProf->execute([':id' => $userId]);
    $idProfesor = (int)($stProf->fetchColumn() ?: 0);
    if ($idProfesor <= 0) {
        $json(['ok' => false, 'error' => 'Acceso denegado'], 403);
    }

    $cursoId = 0;
    if ($anioLectivoId && dbTableExists($db, 'matriculas')) {
        $stCurso = $db->prepare("SELECT id_curso FROM matriculas WHERE id_alumno = :id AND id_anio_lectivo = :anio LIMIT 1");
        $stCurso->execute([':id' => (int)$alumnoId, ':anio' => (int)$anioLectivoId]);
        $cursoId = (int)($stCurso->fetchColumn() ?: 0);
    }
    if ($cursoId <= 0) {
        $stCurso2 = $db->prepare("SELECT id_curso FROM alumnos WHERE id_alumno = :id LIMIT 1");
        $stCurso2->execute([':id' => (int)$alumnoId]);
        $cursoId = (int)($stCurso2->fetchColumn() ?: 0);
    }
    if ($cursoId <= 0) {
        $json(['ok' => false, 'error' => 'Estudiante no encontrado'], 404);
    }

    $whereAnio = '';
    $params = [':id_profesor' => $idProfesor, ':id_curso' => $cursoId];
    if ($hasPcaAnio && $anioLectivoId) {
        $whereAnio = " AND id_anio_lectivo = :id_anio_lectivo ";
        $params[':id_anio_lectivo'] = (int)$anioLectivoId;
    }
    $stAllowed = $db->prepare("SELECT 1 FROM profesor_curso_asignatura WHERE id_profesor = :id_profesor AND id_curso = :id_curso {$whereAnio} LIMIT 1");
    $stAllowed->execute($params);
    $allowed = (int)($stAllowed->fetchColumn() ?: 0) === 1;
    if (!$allowed) {
        $json(['ok' => false, 'error' => 'Acceso denegado'], 403);
    }
}

$tmpPath = '';
$cleanupTmp = false;
if (isset($_FILES['foto']) && is_array($_FILES['foto']) && (int)($_FILES['foto']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
    $tmpPath = (string)($_FILES['foto']['tmp_name'] ?? '');
} else {
    $dataUrl = trim((string)($_POST['data_url'] ?? ''));
    if ($dataUrl !== '' && preg_match('#^data:image/(jpeg|jpg|png|webp);base64,#i', $dataUrl) === 1) {
        $raw = substr($dataUrl, strpos($dataUrl, ',') + 1);
        $bin = base64_decode($raw, true);
        if ($bin === false) {
            $json(['ok' => false, 'error' => 'Imagen inválida'], 400);
        }
        if (strlen($bin) > 2 * 1024 * 1024) {
            $json(['ok' => false, 'error' => 'La imagen supera 2MB'], 400);
        }
        $tmpPath = (string)tempnam(sys_get_temp_dir(), 'actfoto_');
        if ($tmpPath === '') {
            $json(['ok' => false, 'error' => 'No se pudo procesar la imagen'], 500);
        }
        file_put_contents($tmpPath, $bin);
        $cleanupTmp = true;
    }
}

if ($tmpPath === '' || !is_file($tmpPath)) {
    $json(['ok' => false, 'error' => 'No se recibió imagen'], 400);
}

if (filesize($tmpPath) > 2 * 1024 * 1024) {
    if ($cleanupTmp) @unlink($tmpPath);
    $json(['ok' => false, 'error' => 'La imagen supera 2MB'], 400);
}

$finfo = new finfo(FILEINFO_MIME_TYPE);
$mime = $finfo->file($tmpPath);
if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
    if ($cleanupTmp) @unlink($tmpPath);
    $json(['ok' => false, 'error' => 'Formato no permitido'], 400);
}

$src = null;
try {
    if ($mime === 'image/jpeg') $src = @imagecreatefromjpeg($tmpPath);
    if ($mime === 'image/png') $src = @imagecreatefrompng($tmpPath);
    if ($mime === 'image/webp' && function_exists('imagecreatefromwebp')) $src = @imagecreatefromwebp($tmpPath);
} catch (Throwable $e) {
    $src = null;
}

if ($cleanupTmp) @unlink($tmpPath);

if (!$src) {
    $json(['ok' => false, 'error' => 'No se pudo leer la imagen'], 400);
}

$w = imagesx($src);
$h = imagesy($src);
if ($w <= 0 || $h <= 0) {
    unset($src);
    $json(['ok' => false, 'error' => 'Imagen inválida'], 400);
}

$side = min($w, $h);
$sx = (int)(($w - $side) / 2);
$sy = (int)(($h - $side) / 2);
$dst = imagecreatetruecolor(300, 300);
$white = imagecolorallocate($dst, 255, 255, 255);
imagefill($dst, 0, 0, $white);
imagecopyresampled($dst, $src, 0, 0, $sx, $sy, 300, 300, $side, $side);
unset($src);

$publicDir = dirname(__DIR__);
$uploadDir = $publicDir . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'estudiantes';
if (!is_dir($uploadDir)) {
    @mkdir($uploadDir, 0775, true);
}
if (!is_dir($uploadDir) || !is_writable($uploadDir)) {
    unset($dst);
    $json(['ok' => false, 'error' => 'No se puede guardar la imagen'], 500);
}

$fname = 'est_' . (int)$alumnoId . '_' . time() . '.jpg';
$absPath = $uploadDir . DIRECTORY_SEPARATOR . $fname;
$okSave = @imagejpeg($dst, $absPath, 85);
unset($dst);

if (!$okSave) {
    $json(['ok' => false, 'error' => 'No se pudo guardar la imagen'], 500);
}

$relPath = 'uploads/estudiantes/' . $fname;
try {
    $stUp = $db->prepare("
        UPDATE alumnos
        SET foto_url = :url,
            foto_updated_at = NOW(),
            foto_subida_por = :uid
        WHERE id_alumno = :id
        LIMIT 1
    ");
    $stUp->execute([':url' => $relPath, ':uid' => $userId, ':id' => (int)$alumnoId]);
} catch (Throwable $e) {
    @unlink($absPath);
    $json(['ok' => false, 'error' => 'No se pudo actualizar el estudiante'], 500);
}

$json(['ok' => true, 'foto_url' => $relPath], 200);
