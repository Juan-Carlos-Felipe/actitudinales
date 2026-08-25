<?php
session_start();
$pagina = 'asistente_configuracion_academica';

if (!isset($_SESSION['user_id'])) {
    header("Location: index.php");
    exit;
}

if (!in_array((int)($_SESSION['id_rol'] ?? 0), [1, 2], true)) {
    header("Location: dashboard.php");
    exit;
}

require_once '../config/database.php';

$jsonResponse = static function (array $payload, int $status = 200): void {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload);
    exit;
};

$ensureSchema = static function (PDO $pdo): array {
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS configuracion_academica (
            id int(11) NOT NULL PRIMARY KEY,
            anio year(4) DEFAULT NULL,
            tipo_periodo varchar(30) DEFAULT NULL,
            fecha_inicio date DEFAULT NULL,
            fecha_fin date DEFAULT NULL,
            wizard_completado tinyint(1) NOT NULL DEFAULT 0,
            actualizado_en timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
    ");
    $pdo->exec("INSERT IGNORE INTO configuracion_academica (id) VALUES (1)");

    $hasEstadoAlumno = (bool)$pdo->query("SHOW COLUMNS FROM alumnos LIKE 'estado'")->fetch(PDO::FETCH_ASSOC);
    $hasJefeCurso = (bool)$pdo->query("SHOW COLUMNS FROM cursos LIKE 'id_profesor_jefe'")->fetch(PDO::FETCH_ASSOC);
    if (!$hasJefeCurso) {
        $pdo->exec("ALTER TABLE cursos ADD COLUMN id_profesor_jefe int(11) DEFAULT NULL");
        $hasJefeCurso = true;
    }
    $hasObligatoria = (bool)$pdo->query("SHOW COLUMNS FROM curso_asignatura LIKE 'obligatoria'")->fetch(PDO::FETCH_ASSOC);
    if (!$hasObligatoria) {
        $pdo->exec("ALTER TABLE curso_asignatura ADD COLUMN obligatoria tinyint(1) NOT NULL DEFAULT 1");
        $hasObligatoria = true;
    }

    $hasApoderados = (bool)$pdo->query("SHOW TABLES LIKE 'apoderados'")->fetch(PDO::FETCH_NUM);
    $hasAlumnoApoderado = (bool)$pdo->query("SHOW TABLES LIKE 'alumno_apoderado'")->fetch(PDO::FETCH_NUM);

    $hasPeriodoMes = (bool)$pdo->query("SHOW COLUMNS FROM configuracion_meses LIKE 'periodo'")->fetch(PDO::FETCH_ASSOC);
    if (!$hasPeriodoMes) {
        $pdo->exec("ALTER TABLE configuracion_meses ADD COLUMN periodo tinyint(1) NOT NULL DEFAULT 1");
        $hasPeriodoMes = true;
    }

    return [
        'hasEstadoAlumno' => $hasEstadoAlumno,
        'hasJefeCurso' => $hasJefeCurso,
        'hasObligatoria' => $hasObligatoria,
        'hasApoderados' => $hasApoderados,
        'hasAlumnoApoderado' => $hasAlumnoApoderado,
        'hasPeriodoMes' => $hasPeriodoMes,
    ];
};

$normalizarRut = static function (string $rut): string {
    $rut = trim($rut);
    $rut = preg_replace('/\s+/', '', $rut);
    return $rut;
};

$parseCsv = static function (string $filePath): array {
    $handle = fopen($filePath, 'rb');
    if (!$handle) {
        throw new Exception('No se pudo leer el archivo CSV');
    }

    $rows = [];
    while (($data = fgetcsv($handle, 0, ';')) !== false) {
        if (count($data) === 1) {
            $data = str_getcsv($data[0], ',');
        }
        $rows[] = array_map(static function ($v) { return is_string($v) ? trim($v) : $v; }, $data);
    }
    fclose($handle);
    return $rows;
};

if (isset($_GET['action'])) {
    try {
        $pdo = getDatabaseConnection();
        $schema = $ensureSchema($pdo);
        $action = (string)$_GET['action'];

        if ($action === 'state') {
            $config = $pdo->query("SELECT anio, tipo_periodo, fecha_inicio, fecha_fin, wizard_completado FROM configuracion_academica WHERE id = 1")->fetch(PDO::FETCH_ASSOC) ?: [];

            $meses = [];
            $mesesPeriodo = [];
            $stmt = $pdo->query("SELECT mes, estado, periodo FROM configuracion_meses ORDER BY mes");
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $meses[(int)$row['mes']] = (int)$row['estado'];
                $mesesPeriodo[(int)$row['mes']] = (int)($row['periodo'] ?? 1);
            }
            for ($m = 1; $m <= 12; $m++) {
                if (!array_key_exists($m, $meses)) {
                    $meses[$m] = 0;
                }
                if (!array_key_exists($m, $mesesPeriodo)) {
                    $mesesPeriodo[$m] = 1;
                }
            }

            $countCursos = (int)$pdo->query("SELECT COUNT(*) FROM cursos")->fetchColumn();
            $countAsignaturas = (int)$pdo->query("SELECT COUNT(*) FROM asignaturas")->fetchColumn();
            $countProfesores = (int)$pdo->query("SELECT COUNT(*) FROM profesores")->fetchColumn();
            $countAlumnos = (int)$pdo->query("SELECT COUNT(*) FROM alumnos" . ($schema['hasEstadoAlumno'] ? " WHERE estado = 1" : ""))->fetchColumn();

            $jsonResponse([
                'success' => true,
                'config' => [
                    'anio' => $config['anio'] ?? null,
                    'tipo_periodo' => $config['tipo_periodo'] ?? null,
                    'fecha_inicio' => $config['fecha_inicio'] ?? null,
                    'fecha_fin' => $config['fecha_fin'] ?? null,
                    'wizard_completado' => (int)($config['wizard_completado'] ?? 0),
                ],
                'meses' => $meses,
                'meses_periodo' => $mesesPeriodo,
                'counts' => [
                    'cursos' => $countCursos,
                    'asignaturas' => $countAsignaturas,
                    'profesores' => $countProfesores,
                    'alumnos' => $countAlumnos,
                ],
                'schema' => $schema,
            ]);
        }

        if ($action === 'list_courses') {
            $selectJefe = $schema['hasJefeCurso']
                ? "c.id_profesor_jefe, CONCAT(COALESCE(p.apellidos, ''), ' ', COALESCE(p.nombres, '')) AS profesor_jefe"
                : "NULL AS id_profesor_jefe, NULL AS profesor_jefe";

            $obligatoriaExpr = $schema['hasObligatoria'] ? "SUM(CASE WHEN ca.obligatoria = 1 THEN 1 ELSE 0 END)" : "COUNT(ca.id_asignatura)";
            $query = "
                SELECT
                    c.id_curso,
                    c.nombre,
                    {$selectJefe},
                    COUNT(ca.id_asignatura) AS total_asignaturas,
                    {$obligatoriaExpr} AS obligatorias
                FROM cursos c
                LEFT JOIN curso_asignatura ca ON ca.id_curso = c.id_curso
                LEFT JOIN profesores p ON p.id_profesor = c.id_profesor_jefe
                GROUP BY c.id_curso, c.nombre" . ($schema['hasJefeCurso'] ? ", c.id_profesor_jefe, p.apellidos, p.nombres" : "") . "
                ORDER BY c.nombre
            ";
            $rows = $pdo->query($query)->fetchAll(PDO::FETCH_ASSOC);
            $jsonResponse(['success' => true, 'data' => $rows]);
        }

        if ($action === 'list_teachers') {
            $rows = $pdo->query("
                SELECT id_profesor, rut, nombres, apellidos
                FROM profesores
                ORDER BY apellidos, nombres
            ")->fetchAll(PDO::FETCH_ASSOC);
            $jsonResponse(['success' => true, 'data' => $rows]);
        }

        if ($action === 'list_subjects') {
            $rows = $pdo->query("
                SELECT id_asignatura, nombre
                FROM asignaturas
                ORDER BY nombre
            ")->fetchAll(PDO::FETCH_ASSOC);
            $jsonResponse(['success' => true, 'data' => $rows]);
        }

        if ($action === 'guardians_students_search') {
            if (!$schema['hasAlumnoApoderado'] || !$schema['hasApoderados']) {
                $jsonResponse(['success' => false, 'error' => 'No está habilitada la relación apoderado-estudiante'], 400);
            }
            $q = trim((string)($_GET['q'] ?? ''));
            if ($q === '') {
                $jsonResponse(['success' => true, 'data' => []]);
            }
            $qLike = '%' . $q . '%';
            $rutKey = strtoupper(preg_replace('/[^0-9kK]/', '', $q) ?? '');
            $hasEstado = $schema['hasEstadoAlumno'] ? " AND a.estado = 1" : "";

            $sql = "
                SELECT
                    a.id_alumno,
                    a.rut,
                    a.nombres,
                    a.apellidos,
                    a.id_curso,
                    c.nombre AS curso
                FROM alumnos a
                LEFT JOIN cursos c ON c.id_curso = a.id_curso
                WHERE (
                    a.rut LIKE :qLike
                    OR CONCAT(COALESCE(a.nombres, ''), ' ', COALESCE(a.apellidos, '')) LIKE :qLike
                    OR CONCAT(COALESCE(a.apellidos, ''), ' ', COALESCE(a.nombres, '')) LIKE :qLike
                )
                {$hasEstado}
                ORDER BY a.apellidos, a.nombres
                LIMIT 30
            ";
            if ($rutKey !== '') {
                $sql = "
                    SELECT
                        a.id_alumno,
                        a.rut,
                        a.nombres,
                        a.apellidos,
                        a.id_curso,
                        c.nombre AS curso
                    FROM alumnos a
                    LEFT JOIN cursos c ON c.id_curso = a.id_curso
                    WHERE (
                        a.rut LIKE :qLike
                        OR CONCAT(COALESCE(a.nombres, ''), ' ', COALESCE(a.apellidos, '')) LIKE :qLike
                        OR CONCAT(COALESCE(a.apellidos, ''), ' ', COALESCE(a.nombres, '')) LIKE :qLike
                        OR REPLACE(REPLACE(REPLACE(UPPER(TRIM(a.rut)), '.', ''), '-', ''), ' ', '') = :rutKey
                    )
                    {$hasEstado}
                    ORDER BY a.apellidos, a.nombres
                    LIMIT 30
                ";
            }

            $st = $pdo->prepare($sql);
            $params = [':qLike' => $qLike];
            if ($rutKey !== '') {
                $params[':rutKey'] = $rutKey;
            }
            $st->execute($params);
            $jsonResponse(['success' => true, 'data' => $st->fetchAll(PDO::FETCH_ASSOC)]);
        }

        if ($action === 'guardians_apoderados_search') {
            if (!$schema['hasAlumnoApoderado'] || !$schema['hasApoderados']) {
                $jsonResponse(['success' => false, 'error' => 'No está habilitada la relación apoderado-estudiante'], 400);
            }
            $q = trim((string)($_GET['q'] ?? ''));
            if ($q === '') {
                $jsonResponse(['success' => true, 'data' => []]);
            }
            $qLike = '%' . $q . '%';
            $rutKey = strtoupper(preg_replace('/[^0-9kK]/', '', $q) ?? '');

            $sql = "
                SELECT
                    id_apoderado,
                    rut,
                    nombres,
                    apellidos,
                    email,
                    telefono
                FROM apoderados
                WHERE (
                    rut LIKE :qLike
                    OR CONCAT(COALESCE(nombres, ''), ' ', COALESCE(apellidos, '')) LIKE :qLike
                    OR CONCAT(COALESCE(apellidos, ''), ' ', COALESCE(nombres, '')) LIKE :qLike
                    OR COALESCE(email, '') LIKE :qLike
                )
                ORDER BY apellidos, nombres
                LIMIT 30
            ";
            if ($rutKey !== '') {
                $sql = "
                    SELECT
                        id_apoderado,
                        rut,
                        nombres,
                        apellidos,
                        email,
                        telefono
                    FROM apoderados
                    WHERE (
                        rut LIKE :qLike
                        OR CONCAT(COALESCE(nombres, ''), ' ', COALESCE(apellidos, '')) LIKE :qLike
                        OR CONCAT(COALESCE(apellidos, ''), ' ', COALESCE(nombres, '')) LIKE :qLike
                        OR COALESCE(email, '') LIKE :qLike
                        OR REPLACE(REPLACE(REPLACE(UPPER(TRIM(rut)), '.', ''), '-', ''), ' ', '') = :rutKey
                    )
                    ORDER BY apellidos, nombres
                    LIMIT 30
                ";
            }

            $st = $pdo->prepare($sql);
            $params = [':qLike' => $qLike];
            if ($rutKey !== '') {
                $params[':rutKey'] = $rutKey;
            }
            $st->execute($params);
            $jsonResponse(['success' => true, 'data' => $st->fetchAll(PDO::FETCH_ASSOC)]);
        }

        if ($action === 'guardians_links_get') {
            if (!$schema['hasAlumnoApoderado'] || !$schema['hasApoderados']) {
                $jsonResponse(['success' => false, 'error' => 'No está habilitada la relación apoderado-estudiante'], 400);
            }
            $idAlumno = isset($_GET['id_alumno']) ? (int)$_GET['id_alumno'] : 0;
            if ($idAlumno <= 0) {
                $jsonResponse(['success' => false, 'error' => 'Estudiante inválido'], 400);
            }
            $st = $pdo->prepare("
                SELECT
                    aa.id_alumno,
                    aa.id_apoderado,
                    aa.parentesco,
                    aa.principal,
                    ap.rut,
                    ap.nombres,
                    ap.apellidos,
                    ap.email,
                    ap.telefono
                FROM alumno_apoderado aa
                INNER JOIN apoderados ap ON ap.id_apoderado = aa.id_apoderado
                WHERE aa.id_alumno = :id
                ORDER BY aa.principal DESC, ap.apellidos, ap.nombres
            ");
            $st->execute([':id' => $idAlumno]);
            $jsonResponse(['success' => true, 'data' => $st->fetchAll(PDO::FETCH_ASSOC)]);
        }

        if ($action === 'guardians_link_set') {
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                $jsonResponse(['success' => false, 'error' => 'Método no permitido'], 405);
            }
            if (!$schema['hasAlumnoApoderado'] || !$schema['hasApoderados']) {
                $jsonResponse(['success' => false, 'error' => 'No está habilitada la relación apoderado-estudiante'], 400);
            }
            $idAlumno = (int)($_POST['id_alumno'] ?? 0);
            $idApoderado = (int)($_POST['id_apoderado'] ?? 0);
            $parentesco = trim((string)($_POST['parentesco'] ?? ''));
            $principal = (int)($_POST['principal'] ?? 0) === 1 ? 1 : 0;
            if ($idAlumno <= 0 || $idApoderado <= 0) {
                $jsonResponse(['success' => false, 'error' => 'Parámetros inválidos'], 400);
            }

            $pdo->beginTransaction();
            $ins = $pdo->prepare("
                INSERT IGNORE INTO alumno_apoderado (id_alumno, id_apoderado, parentesco, principal)
                VALUES (:id_alumno, :id_apoderado, NULLIF(:parentesco, ''), :principal)
            ");
            $ins->execute([
                ':id_alumno' => $idAlumno,
                ':id_apoderado' => $idApoderado,
                ':parentesco' => $parentesco,
                ':principal' => $principal,
            ]);

            if ($principal === 1) {
                $pdo->prepare("UPDATE alumno_apoderado SET principal = 0 WHERE id_alumno = :id_alumno")->execute([':id_alumno' => $idAlumno]);
            }
            $upd = $pdo->prepare("
                UPDATE alumno_apoderado
                SET parentesco = NULLIF(:parentesco, ''), principal = :principal
                WHERE id_alumno = :id_alumno AND id_apoderado = :id_apoderado
            ");
            $upd->execute([
                ':id_alumno' => $idAlumno,
                ':id_apoderado' => $idApoderado,
                ':parentesco' => $parentesco,
                ':principal' => $principal,
            ]);
            $pdo->commit();

            $jsonResponse(['success' => true]);
        }

        if ($action === 'guardians_link_delete') {
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                $jsonResponse(['success' => false, 'error' => 'Método no permitido'], 405);
            }
            if (!$schema['hasAlumnoApoderado'] || !$schema['hasApoderados']) {
                $jsonResponse(['success' => false, 'error' => 'No está habilitada la relación apoderado-estudiante'], 400);
            }
            $idAlumno = (int)($_POST['id_alumno'] ?? 0);
            $idApoderado = (int)($_POST['id_apoderado'] ?? 0);
            if ($idAlumno <= 0 || $idApoderado <= 0) {
                $jsonResponse(['success' => false, 'error' => 'Parámetros inválidos'], 400);
            }
            $st = $pdo->prepare("DELETE FROM alumno_apoderado WHERE id_alumno = :id_alumno AND id_apoderado = :id_apoderado");
            $st->execute([
                ':id_alumno' => $idAlumno,
                ':id_apoderado' => $idApoderado,
            ]);
            $jsonResponse(['success' => true, 'deleted' => $st->rowCount()]);
        }

        if ($action === 'diagnostics') {
            $diag = getSystemDiagnostics($pdo);
            $jsonResponse(['success' => true, 'data' => $diag]);
        }

        if ($action === 'institucion_get') {
            ensureInstitucionSchema($pdo);
            $row = $pdo->query("SELECT id, nombre, rbd, direccion, comuna, ciudad, region, telefono, email, logo_url FROM institucion WHERE id = 1")->fetch(PDO::FETCH_ASSOC) ?: [];
            if (!isset($row['logo_url']) || trim((string)$row['logo_url']) === '') {
                $row['logo_url'] = 'assets/images/insignia.png';
            }
            $jsonResponse(['success' => true, 'data' => $row]);
        }

        if ($action === 'institucion_save') {
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                $jsonResponse(['success' => false, 'error' => 'Método no permitido'], 405);
            }
            ensureInstitucionSchema($pdo);
            $nombre = trim((string)($_POST['nombre'] ?? ''));
            if ($nombre === '') {
                $jsonResponse(['success' => false, 'error' => 'El nombre institucional es obligatorio'], 400);
            }
            $logoUrl = trim((string)($_POST['logo_url'] ?? ''));
            if (isset($_FILES['logo_file']) && is_array($_FILES['logo_file'])) {
                $err = (int)($_FILES['logo_file']['error'] ?? UPLOAD_ERR_NO_FILE);
                if ($err !== UPLOAD_ERR_NO_FILE) {
                    if ($err !== UPLOAD_ERR_OK || !isset($_FILES['logo_file']['tmp_name']) || !is_uploaded_file($_FILES['logo_file']['tmp_name'])) {
                        $jsonResponse(['success' => false, 'error' => 'No se pudo recibir el archivo del logo'], 400);
                    }
                    $size = (int)($_FILES['logo_file']['size'] ?? 0);
                    if ($size <= 0 || $size > 2 * 1024 * 1024) {
                        $jsonResponse(['success' => false, 'error' => 'El logo debe pesar hasta 2MB'], 400);
                    }

                    $tmp = (string)$_FILES['logo_file']['tmp_name'];
                    $mime = '';
                    if (class_exists('finfo')) {
                        try {
                            $fi = new finfo(FILEINFO_MIME_TYPE);
                            $mime = (string)($fi->file($tmp) ?: '');
                        } catch (Throwable $e) {
                            $mime = '';
                        }
                    }
                    if ($mime === '' && function_exists('getimagesize')) {
                        $info = @getimagesize($tmp);
                        if (is_array($info) && isset($info['mime'])) {
                            $mime = (string)$info['mime'];
                        }
                    }

                    $mimeToExt = [
                        'image/png' => 'png',
                        'image/jpeg' => 'jpg',
                        'image/webp' => 'webp',
                    ];
                    if (!isset($mimeToExt[$mime])) {
                        $jsonResponse(['success' => false, 'error' => 'Formato de logo no soportado. Use PNG/JPG/WEBP'], 400);
                    }
                    $ext = $mimeToExt[$mime];

                    $uploadDirFs = __DIR__ . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR . 'images' . DIRECTORY_SEPARATOR . 'institucion' . DIRECTORY_SEPARATOR;
                    if (!is_dir($uploadDirFs)) {
                        @mkdir($uploadDirFs, 0755, true);
                    }
                    if (!is_dir($uploadDirFs)) {
                        $jsonResponse(['success' => false, 'error' => 'No se pudo preparar el directorio de carga del logo'], 500);
                    }

                    try {
                        $token = bin2hex(random_bytes(6));
                    } catch (Throwable $e) {
                        $jsonResponse(['success' => false, 'error' => 'No se pudo generar el nombre del logo'], 500);
                    }
                    $fileName = 'logo_' . date('Ymd_His') . '_' . $token . '.' . $ext;
                    $targetFs = $uploadDirFs . $fileName;
                    if (!move_uploaded_file($tmp, $targetFs)) {
                        $jsonResponse(['success' => false, 'error' => 'No se pudo guardar el logo'], 500);
                    }
                    $logoUrl = 'assets/images/institucion/' . $fileName;
                }
            }
            $stmt = $pdo->prepare("
                UPDATE institucion
                SET
                    nombre = :nombre,
                    rbd = NULLIF(:rbd, ''),
                    direccion = NULLIF(:direccion, ''),
                    comuna = NULLIF(:comuna, ''),
                    ciudad = NULLIF(:ciudad, ''),
                    region = NULLIF(:region, ''),
                    telefono = NULLIF(:telefono, ''),
                    email = NULLIF(:email, ''),
                    logo_url = NULLIF(:logo_url, '')
                WHERE id = 1
            ");
            $stmt->execute([
                ':nombre' => $nombre,
                ':rbd' => trim((string)($_POST['rbd'] ?? '')),
                ':direccion' => trim((string)($_POST['direccion'] ?? '')),
                ':comuna' => trim((string)($_POST['comuna'] ?? '')),
                ':ciudad' => trim((string)($_POST['ciudad'] ?? '')),
                ':region' => trim((string)($_POST['region'] ?? '')),
                ':telefono' => trim((string)($_POST['telefono'] ?? '')),
                ':email' => trim((string)($_POST['email'] ?? '')),
                ':logo_url' => $logoUrl,
            ]);
            $jsonResponse(['success' => true]);
        }

        if ($action === 'secciones_list') {
            ensureEstructuraAcademicaAnualSchema($pdo);
            $anioId = getActiveAcademicYearId($pdo);
            if (!$anioId) {
                $jsonResponse(['success' => false, 'error' => 'No hay año lectivo activo'], 400);
            }
            $stmt = $pdo->prepare("
                SELECT
                    ca.id_curso_anio,
                    ca.id_curso,
                    ca.id_anio_lectivo,
                    ca.nombre_visible,
                    ca.estado,
                    ca.id_profesor_jefe,
                    c.nombre AS curso_base,
                    CONCAT(COALESCE(p.apellidos, ''), ' ', COALESCE(p.nombres, '')) AS profesor_jefe
                FROM cursos_anio ca
                INNER JOIN cursos c ON c.id_curso = ca.id_curso
                LEFT JOIN profesores p ON p.id_profesor = ca.id_profesor_jefe
                WHERE ca.id_anio_lectivo = :id_anio
                ORDER BY c.nombre
            ");
            $stmt->execute([':id_anio' => $anioId]);
            $jsonResponse(['success' => true, 'data' => $stmt->fetchAll(PDO::FETCH_ASSOC)]);
        }

        if ($action === 'secciones_generate') {
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                $jsonResponse(['success' => false, 'error' => 'Método no permitido'], 405);
            }
            ensureEstructuraAcademicaAnualSchema($pdo);
            $anioId = getActiveAcademicYearId($pdo);
            if (!$anioId) {
                $jsonResponse(['success' => false, 'error' => 'No hay año lectivo activo'], 400);
            }
            $pdo->beginTransaction();
            $stmtCursos = $pdo->query("SELECT id_curso, nombre, " . ($schema['hasJefeCurso'] ? "id_profesor_jefe" : "NULL AS id_profesor_jefe") . " FROM cursos");
            $ins = $pdo->prepare("
                INSERT INTO cursos_anio (id_curso, id_anio_lectivo, nombre_visible, estado, id_profesor_jefe)
                VALUES (:id_curso, :id_anio, NULL, 1, :id_profesor_jefe)
                ON DUPLICATE KEY UPDATE actualizado_en = CURRENT_TIMESTAMP()
            ");
            $created = 0;
            foreach ($stmtCursos->fetchAll(PDO::FETCH_ASSOC) as $c) {
                $ins->execute([
                    ':id_curso' => (int)$c['id_curso'],
                    ':id_anio' => $anioId,
                    ':id_profesor_jefe' => isset($c['id_profesor_jefe']) ? ((int)$c['id_profesor_jefe'] ?: null) : null,
                ]);
                if ($ins->rowCount() > 0) $created++;
            }
            $pdo->commit();
            $jsonResponse(['success' => true, 'created' => $created]);
        }

        if ($action === 'seccion_update') {
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                $jsonResponse(['success' => false, 'error' => 'Método no permitido'], 405);
            }
            ensureEstructuraAcademicaAnualSchema($pdo);
            $id = (int)($_POST['id_curso_anio'] ?? 0);
            if ($id <= 0) {
                $jsonResponse(['success' => false, 'error' => 'Sección inválida'], 400);
            }
            $nombre = trim((string)($_POST['nombre_visible'] ?? ''));
            $estado = isset($_POST['estado']) ? (int)$_POST['estado'] : 1;
            $estado = $estado === 0 ? 0 : 1;
            $stmt = $pdo->prepare("UPDATE cursos_anio SET nombre_visible = NULLIF(:nombre, ''), estado = :estado WHERE id_curso_anio = :id");
            $stmt->execute([':nombre' => $nombre, ':estado' => $estado, ':id' => $id]);
            $jsonResponse(['success' => true]);
        }

        if ($action === 'seccion_jefe_update') {
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                $jsonResponse(['success' => false, 'error' => 'Método no permitido'], 405);
            }
            ensureEstructuraAcademicaAnualSchema($pdo);
            $id = (int)($_POST['id_curso_anio'] ?? 0);
            if ($id <= 0) {
                $jsonResponse(['success' => false, 'error' => 'Sección inválida'], 400);
            }
            $jefe = isset($_POST['id_profesor_jefe']) && trim((string)$_POST['id_profesor_jefe']) !== '' ? (int)$_POST['id_profesor_jefe'] : null;
            $stmt = $pdo->prepare("UPDATE cursos_anio SET id_profesor_jefe = :jefe WHERE id_curso_anio = :id");
            $stmt->execute([':jefe' => $jefe, ':id' => $id]);
            $jsonResponse(['success' => true]);
        }

        if ($action === 'departamentos_list') {
            ensureIndicadoresDepartamentoSchema($pdo);
            $rows = $pdo->query("SELECT id, nombre, descripcion, estado FROM departamentos ORDER BY nombre ASC")->fetchAll(PDO::FETCH_ASSOC);
            $jsonResponse(['success' => true, 'data' => $rows]);
        }

        if ($action === 'departamentos_create') {
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                $jsonResponse(['success' => false, 'error' => 'Método no permitido'], 405);
            }
            ensureIndicadoresDepartamentoSchema($pdo);
            $nombre = trim((string)($_POST['nombre'] ?? ''));
            if ($nombre === '') {
                $jsonResponse(['success' => false, 'error' => 'El nombre del departamento es obligatorio'], 400);
            }
            $descripcion = trim((string)($_POST['descripcion'] ?? ''));
            $stmt = $pdo->prepare("INSERT INTO departamentos (nombre, descripcion, estado) VALUES (:n, NULLIF(:d, ''), 1)");
            $stmt->execute([':n' => $nombre, ':d' => $descripcion]);
            $jsonResponse(['success' => true, 'id' => (int)$pdo->lastInsertId()]);
        }

        if ($action === 'asignaturas_depto_list') {
            ensureIndicadoresDepartamentoSchema($pdo);
            $rows = $pdo->query("
                SELECT a.id_asignatura, a.nombre, a.departamento_id
                FROM asignaturas a
                ORDER BY a.nombre
            ")->fetchAll(PDO::FETCH_ASSOC);
            $jsonResponse(['success' => true, 'data' => $rows]);
        }

        if ($action === 'asignatura_set_depto') {
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                $jsonResponse(['success' => false, 'error' => 'Método no permitido'], 405);
            }
            ensureIndicadoresDepartamentoSchema($pdo);
            $idAsignatura = (int)($_POST['id_asignatura'] ?? 0);
            $idDepto = isset($_POST['departamento_id']) && trim((string)$_POST['departamento_id']) !== '' ? (int)$_POST['departamento_id'] : null;
            if ($idAsignatura <= 0) {
                $jsonResponse(['success' => false, 'error' => 'Asignatura inválida'], 400);
            }
            $stmt = $pdo->prepare("UPDATE asignaturas SET departamento_id = :d WHERE id_asignatura = :id");
            $stmt->execute([':d' => $idDepto, ':id' => $idAsignatura]);
            $jsonResponse(['success' => true]);
        }

        if ($action === 'asignaturas_set_depto_bulk') {
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                $jsonResponse(['success' => false, 'error' => 'Método no permitido'], 405);
            }
            ensureIndicadoresDepartamentoSchema($pdo);
            $idDepto = isset($_POST['departamento_id']) && trim((string)$_POST['departamento_id']) !== '' ? (int)$_POST['departamento_id'] : null;
            if ($idDepto !== null) {
                $stmt = $pdo->prepare("SELECT 1 FROM departamentos WHERE id = :id LIMIT 1");
                $stmt->execute([':id' => $idDepto]);
                if (!$stmt->fetchColumn()) {
                    $jsonResponse(['success' => false, 'error' => 'Departamento inválido'], 400);
                }
            }
            $stmt = $pdo->prepare("UPDATE asignaturas SET departamento_id = :d");
            $stmt->execute([':d' => $idDepto]);
            $jsonResponse(['success' => true, 'actualizadas' => (int)$stmt->rowCount()]);
        }

        if ($action === 'asignatura_update_name') {
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                $jsonResponse(['success' => false, 'error' => 'Método no permitido'], 405);
            }
            $idAsignatura = (int)($_POST['id_asignatura'] ?? 0);
            $nombre = trim((string)($_POST['nombre'] ?? ''));
            if ($idAsignatura <= 0) {
                $jsonResponse(['success' => false, 'error' => 'Asignatura inválida'], 400);
            }
            if ($nombre === '') {
                $jsonResponse(['success' => false, 'error' => 'El nombre de la asignatura es obligatorio'], 400);
            }
            $stmt = $pdo->prepare("SELECT 1 FROM asignaturas WHERE id_asignatura = :id LIMIT 1");
            $stmt->execute([':id' => $idAsignatura]);
            if (!$stmt->fetchColumn()) {
                $jsonResponse(['success' => false, 'error' => 'Asignatura no existe'], 404);
            }
            $stmt = $pdo->prepare("SELECT 1 FROM asignaturas WHERE nombre = :n AND id_asignatura <> :id LIMIT 1");
            $stmt->execute([':n' => $nombre, ':id' => $idAsignatura]);
            if ($stmt->fetchColumn()) {
                $jsonResponse(['success' => false, 'error' => 'Ya existe una asignatura con ese nombre'], 400);
            }
            $stmt = $pdo->prepare("UPDATE asignaturas SET nombre = :n WHERE id_asignatura = :id");
            $stmt->execute([':n' => $nombre, ':id' => $idAsignatura]);
            $jsonResponse(['success' => true]);
        }

        if ($action === 'docente_asignaciones_clear') {
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                $jsonResponse(['success' => false, 'error' => 'Método no permitido'], 405);
            }
            ensureEstructuraAcademicaAnualSchema($pdo);
            $profesorId = (int)($_POST['id_profesor'] ?? 0);
            if ($profesorId <= 0) {
                $jsonResponse(['success' => false, 'error' => 'Docente inválido'], 400);
            }
            $anioLectivoId = getActiveAcademicYearId($pdo);
            $hasAnio = dbColumnExists($pdo, 'profesor_curso_asignatura', 'id_anio_lectivo');
            $sql = "DELETE FROM profesor_curso_asignatura WHERE id_profesor = :id_profesor";
            $params = [':id_profesor' => $profesorId];
            if ($hasAnio && $anioLectivoId) {
                $sql .= " AND id_anio_lectivo = :id_anio_lectivo";
                $params[':id_anio_lectivo'] = $anioLectivoId;
            }
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            $jsonResponse(['success' => true, 'eliminadas' => (int)$stmt->rowCount()]);
        }

        if ($action === 'docente_asignaciones_bulk_save') {
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                $jsonResponse(['success' => false, 'error' => 'Método no permitido'], 405);
            }
            ensureEstructuraAcademicaAnualSchema($pdo);
            $profesorId = (int)($_POST['id_profesor'] ?? 0);
            if ($profesorId <= 0) {
                $jsonResponse(['success' => false, 'error' => 'Docente inválido'], 400);
            }
            $cursoIds = $_POST['cursos'] ?? [];
            $asignaturas = $_POST['asignaturas'] ?? [];
            if (!is_array($cursoIds)) $cursoIds = [];
            if (!is_array($asignaturas)) $asignaturas = [];
            $cursoIds = array_values(array_filter(array_map('intval', $cursoIds), static function ($v) { return $v > 0; }));
            $asignaturas = array_values(array_filter(array_map('intval', $asignaturas), static function ($v) { return $v > 0; }));
            $cursoIds = array_values(array_unique($cursoIds));
            $asignaturas = array_values(array_unique($asignaturas));
            if (!$cursoIds) {
                $jsonResponse(['success' => false, 'error' => 'Seleccione al menos un curso'], 400);
            }
            if (!$asignaturas) {
                $jsonResponse(['success' => false, 'error' => 'Seleccione al menos una asignatura'], 400);
            }

            $anioLectivoId = getActiveAcademicYearId($pdo);
            $hasAnio = dbColumnExists($pdo, 'profesor_curso_asignatura', 'id_anio_lectivo');

            $pdo->beginTransaction();
            try {
                $placeholders = implode(',', array_fill(0, count($cursoIds), '?'));
                $sqlDel = "DELETE FROM profesor_curso_asignatura WHERE id_profesor = ? AND id_curso IN ($placeholders)";
                $paramsDel = array_merge([$profesorId], $cursoIds);
                if ($hasAnio && $anioLectivoId) {
                    $sqlDel .= " AND id_anio_lectivo = ?";
                    $paramsDel[] = $anioLectivoId;
                }
                $stmtDel = $pdo->prepare($sqlDel);
                $stmtDel->execute($paramsDel);

                if ($hasAnio) {
                    $stmtIns = $pdo->prepare("INSERT INTO profesor_curso_asignatura (id_profesor, id_curso, id_asignatura, id_anio_lectivo) VALUES (?, ?, ?, ?)");
                } else {
                    $stmtIns = $pdo->prepare("INSERT INTO profesor_curso_asignatura (id_profesor, id_curso, id_asignatura) VALUES (?, ?, ?)");
                }
                $insertadas = 0;
                foreach ($cursoIds as $cId) {
                    foreach ($asignaturas as $aId) {
                        if ($hasAnio) {
                            $stmtIns->execute([$profesorId, $cId, $aId, $anioLectivoId ?: null]);
                        } else {
                            $stmtIns->execute([$profesorId, $cId, $aId]);
                        }
                        $insertadas++;
                    }
                }

                $pdo->commit();
                $jsonResponse(['success' => true, 'insertadas' => $insertadas]);
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                throw $e;
            }
        }

        if ($action === 'malla_generate') {
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                $jsonResponse(['success' => false, 'error' => 'Método no permitido'], 405);
            }
            ensureEstructuraAcademicaAnualSchema($pdo);
            $anioId = getActiveAcademicYearId($pdo);
            if (!$anioId) {
                $jsonResponse(['success' => false, 'error' => 'No hay año lectivo activo'], 400);
            }
            $hasObligatoriaBase = (bool)$pdo->query("SHOW COLUMNS FROM curso_asignatura LIKE 'obligatoria'")->fetch(PDO::FETCH_ASSOC);
            $obExpr = $hasObligatoriaBase ? "COALESCE(ca.obligatoria, 1)" : "1";
            $stmt = $pdo->prepare("
                INSERT INTO curso_asignatura_anio (id_curso, id_asignatura, id_anio_lectivo, activa, obligatoria)
                SELECT ca.id_curso, ca.id_asignatura, :id_anio, 1, {$obExpr}
                FROM curso_asignatura ca
                ON DUPLICATE KEY UPDATE obligatoria = VALUES(obligatoria), actualizado_en = CURRENT_TIMESTAMP()
            ");
            $stmt->execute([':id_anio' => $anioId]);
            $jsonResponse(['success' => true]);
        }

        if ($action === 'malla_course_detail') {
            ensureEstructuraAcademicaAnualSchema($pdo);
            $anioId = getActiveAcademicYearId($pdo);
            $idCurso = isset($_GET['id_curso']) ? (int)$_GET['id_curso'] : 0;
            if (!$anioId || $idCurso <= 0) {
                $jsonResponse(['success' => false, 'error' => 'Parámetros inválidos'], 400);
            }
            $stmt = $pdo->prepare("
                SELECT
                    a.id_asignatura,
                    a.nombre,
                    CASE WHEN caa.id IS NOT NULL THEN 1 ELSE 0 END AS asignada,
                    COALESCE(caa.activa, 0) AS activa,
                    COALESCE(caa.obligatoria, 1) AS obligatoria
                FROM asignaturas a
                LEFT JOIN curso_asignatura_anio caa
                    ON caa.id_asignatura = a.id_asignatura
                   AND caa.id_curso = :id_curso
                   AND caa.id_anio_lectivo = :id_anio
                ORDER BY a.nombre
            ");
            $stmt->execute([':id_curso' => $idCurso, ':id_anio' => $anioId]);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
            foreach ($rows as &$r) {
                $r['asignada'] = (bool)$r['asignada'];
                $r['activa'] = (bool)$r['activa'];
                $r['obligatoria'] = (bool)$r['obligatoria'];
            }
            $jsonResponse(['success' => true, 'data' => $rows]);
        }

        if ($action === 'malla_save') {
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                $jsonResponse(['success' => false, 'error' => 'Método no permitido'], 405);
            }
            ensureEstructuraAcademicaAnualSchema($pdo);
            $anioId = getActiveAcademicYearId($pdo);
            $idCurso = (int)($_POST['id_curso'] ?? 0);
            if (!$anioId || $idCurso <= 0) {
                $jsonResponse(['success' => false, 'error' => 'Curso inválido'], 400);
            }
            $payload = json_decode((string)($_POST['malla'] ?? ''), true);
            if (!is_array($payload)) {
                $jsonResponse(['success' => false, 'error' => 'Datos inválidos'], 400);
            }
            $ins = $pdo->prepare("
                INSERT INTO curso_asignatura_anio (id_curso, id_asignatura, id_anio_lectivo, activa, obligatoria)
                VALUES (:id_curso, :id_asignatura, :id_anio, :activa, :obligatoria)
                ON DUPLICATE KEY UPDATE activa = VALUES(activa), obligatoria = VALUES(obligatoria), actualizado_en = CURRENT_TIMESTAMP()
            ");
            $pdo->beginTransaction();
            foreach ($payload as $row) {
                $idAsig = (int)($row['id_asignatura'] ?? 0);
                if ($idAsig <= 0) continue;
                $activa = !empty($row['activa']) ? 1 : 0;
                $obligatoria = !empty($row['obligatoria']) ? 1 : 0;
                $ins->execute([
                    ':id_curso' => $idCurso,
                    ':id_asignatura' => $idAsig,
                    ':id_anio' => $anioId,
                    ':activa' => $activa,
                    ':obligatoria' => $obligatoria,
                ]);
            }
            $pdo->commit();
            $jsonResponse(['success' => true]);
        }

        if ($action === 'indicadores_list') {
            ensureIndicadoresDepartamentoSchema($pdo);
            if (!dbTableExists($pdo, 'indicadores')) {
                $jsonResponse(['success' => true, 'data' => []]);
            }
            $hasEstadoInd = dbColumnExists($pdo, 'indicadores', 'estado');
            $rows = $pdo->query("
                SELECT i.id, i.descripcion, i.norma, i.tipo, " . ($hasEstadoInd ? "i.estado" : "1 AS estado") . "
                FROM indicadores i
                " . ($hasEstadoInd ? "WHERE i.estado = 1" : "") . "
                ORDER BY i.id ASC
            ")->fetchAll(PDO::FETCH_ASSOC);
            $jsonResponse(['success' => true, 'data' => $rows]);
        }

        if ($action === 'depto_indicadores_get') {
            ensureIndicadoresDepartamentoSchema($pdo);
            $deptoId = isset($_GET['departamento_id']) ? (int)$_GET['departamento_id'] : 0;
            if ($deptoId <= 0) {
                $jsonResponse(['success' => false, 'error' => 'Departamento inválido'], 400);
            }
            $stmt = $pdo->prepare("
                SELECT di.indicador_id, di.orden_visual, di.activo
                FROM departamento_indicador di
                WHERE di.departamento_id = :id
            ");
            $stmt->execute([':id' => $deptoId]);
            $jsonResponse(['success' => true, 'data' => $stmt->fetchAll(PDO::FETCH_ASSOC)]);
        }

        if ($action === 'depto_indicadores_save') {
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                $jsonResponse(['success' => false, 'error' => 'Método no permitido'], 405);
            }
            ensureIndicadoresDepartamentoSchema($pdo);
            $deptoId = (int)($_POST['departamento_id'] ?? 0);
            if ($deptoId <= 0) {
                $jsonResponse(['success' => false, 'error' => 'Departamento inválido'], 400);
            }
            $payload = json_decode((string)($_POST['items'] ?? ''), true);
            if (!is_array($payload)) {
                $jsonResponse(['success' => false, 'error' => 'Datos inválidos'], 400);
            }

            $stmtExisting = $pdo->prepare("SELECT indicador_id FROM departamento_indicador WHERE departamento_id = :id");
            $stmtExisting->execute([':id' => $deptoId]);
            $existing = array_map('intval', $stmtExisting->fetchAll(PDO::FETCH_COLUMN));
            $incomingIds = [];

            $upsert = $pdo->prepare("
                INSERT INTO departamento_indicador (departamento_id, indicador_id, orden_visual, activo)
                VALUES (:departamento_id, :indicador_id, :orden_visual, :activo)
                ON DUPLICATE KEY UPDATE orden_visual = VALUES(orden_visual), activo = VALUES(activo), actualizado_en = CURRENT_TIMESTAMP()
            ");
            $disable = $pdo->prepare("
                UPDATE departamento_indicador
                SET activo = 0, actualizado_en = CURRENT_TIMESTAMP()
                WHERE departamento_id = :departamento_id AND indicador_id = :indicador_id
            ");

            $pdo->beginTransaction();
            foreach ($payload as $row) {
                if (!is_array($row)) continue;
                $indicadorId = (int)($row['indicador_id'] ?? 0);
                if ($indicadorId <= 0) continue;
                $activo = !empty($row['activo']) ? 1 : 0;
                $orden = isset($row['orden_visual']) ? (int)$row['orden_visual'] : 0;
                if ($orden < 0) $orden = 0;
                $incomingIds[] = $indicadorId;
                $upsert->execute([
                    ':departamento_id' => $deptoId,
                    ':indicador_id' => $indicadorId,
                    ':orden_visual' => $orden,
                    ':activo' => $activo,
                ]);
            }
            $incomingIds = array_values(array_unique($incomingIds));
            foreach ($existing as $idInd) {
                if (!in_array((int)$idInd, $incomingIds, true)) {
                    $disable->execute([':departamento_id' => $deptoId, ':indicador_id' => (int)$idInd]);
                }
            }
            $pdo->commit();
            $jsonResponse(['success' => true]);
        }

        if ($action === 'course_detail') {
            $idCurso = isset($_GET['id_curso']) ? (int)$_GET['id_curso'] : 0;
            if (!$idCurso) {
                $jsonResponse(['success' => false, 'error' => 'Curso inválido'], 400);
            }

            $selectCurso = $schema['hasJefeCurso'] ? "SELECT id_curso, nombre, id_profesor_jefe FROM cursos WHERE id_curso = :id" : "SELECT id_curso, nombre FROM cursos WHERE id_curso = :id";
            $stmt = $pdo->prepare($selectCurso);
            $stmt->execute([':id' => $idCurso]);
            $curso = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$curso) {
                $jsonResponse(['success' => false, 'error' => 'Curso no encontrado'], 404);
            }

            $obligatoriaSelect = $schema['hasObligatoria'] ? "COALESCE(ca.obligatoria, 1) AS obligatoria" : "1 AS obligatoria";
            $stmt = $pdo->prepare("
                SELECT
                    a.id_asignatura,
                    a.nombre,
                    CASE WHEN ca.id_curso IS NOT NULL THEN 1 ELSE 0 END AS asignada,
                    {$obligatoriaSelect}
                FROM asignaturas a
                LEFT JOIN curso_asignatura ca
                    ON ca.id_asignatura = a.id_asignatura
                   AND ca.id_curso = :id_curso
                ORDER BY a.nombre
            ");
            $stmt->execute([':id_curso' => $idCurso]);
            $asignaturas = $stmt->fetchAll(PDO::FETCH_ASSOC);
            foreach ($asignaturas as &$a) {
                $a['asignada'] = (bool)$a['asignada'];
                $a['obligatoria'] = (bool)($a['obligatoria'] ?? 1);
            }

            $jsonResponse([
                'success' => true,
                'curso' => $curso,
                'asignaturas' => $asignaturas,
            ]);
        }

        if ($action === 'upload_preview') {
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                $jsonResponse(['success' => false, 'error' => 'Método no permitido'], 405);
            }
            if (!isset($_FILES['archivo']) || !is_uploaded_file($_FILES['archivo']['tmp_name'])) {
                $jsonResponse(['success' => false, 'error' => 'Archivo no recibido'], 400);
            }

            $tmp = $_FILES['archivo']['tmp_name'];
            $name = (string)($_FILES['archivo']['name'] ?? '');
            $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));

            if (in_array($ext, ['xlsx', 'xls'], true)) {
                require_once __DIR__ . '/lib/SimpleXLSX.php';
                if (!class_exists(\Shuchkin\SimpleXLSX::class)) {
                    $jsonResponse(['success' => false, 'error' => 'Lector de Excel no disponible'], 500);
                }
                $xlsx = \Shuchkin\SimpleXLSX::parse($tmp);
                if (!$xlsx) {
                    $jsonResponse(['success' => false, 'error' => 'No se pudo leer el archivo Excel'], 400);
                }
                $rows = $xlsx->rows();
                if (!is_array($rows) && $rows instanceof Traversable) {
                    $rows = iterator_to_array($rows, false);
                }
            } elseif ($ext === 'csv') {
                $rows = $parseCsv($tmp);
            } else {
                $jsonResponse(['success' => false, 'error' => 'Formato no soportado. Use CSV o Excel'], 400);
            }

            $rows = array_values(array_filter($rows, static function ($r) {
                if (!is_array($r)) return false;
                foreach ($r as $v) {
                    if (trim((string)$v) !== '') return true;
                }
                return false;
            }));

            if (count($rows) === 0) {
                $jsonResponse(['success' => false, 'error' => 'El archivo está vacío'], 400);
            }

            $header = array_map('mb_strtolower', array_map('trim', array_map('strval', $rows[0])));
            $hasHeader = in_array('rut', $header, true) && in_array('curso', $header, true);

            $idx = [
                'rut' => 0,
                'nombres' => 1,
                'apellidos' => 2,
                'curso' => 3,
                'apoderado_nombres' => 4,
                'apoderado_apellidos' => 5,
                'apoderado_rut' => 6,
                'apoderado_email' => 7,
                'apoderado_telefono' => 8,
                'parentesco' => 9,
            ];

            if ($hasHeader) {
                $map = [];
                foreach ($header as $i => $col) {
                    $col = preg_replace('/\s+/', ' ', $col);
                    if ($col === 'rut') $map['rut'] = $i;
                    if ($col === 'nombres') $map['nombres'] = $i;
                    if ($col === 'apellidos') $map['apellidos'] = $i;
                    if ($col === 'curso') $map['curso'] = $i;
                    if (in_array($col, ['apoderado', 'apoderado nombres', 'apoderado_nombres', 'apoderado nombre'], true)) $map['apoderado_nombres'] = $i;
                    if (in_array($col, ['apoderado apellidos', 'apoderado_apellidos'], true)) $map['apoderado_apellidos'] = $i;
                    if (in_array($col, ['apoderado rut', 'apoderado_rut'], true)) $map['apoderado_rut'] = $i;
                    if (in_array($col, ['apoderado email', 'apoderado_email'], true)) $map['apoderado_email'] = $i;
                    if (in_array($col, ['apoderado telefono', 'apoderado_telefono', 'apoderado teléfono'], true)) $map['apoderado_telefono'] = $i;
                    if ($col === 'parentesco') $map['parentesco'] = $i;
                }
                $idx = array_merge($idx, $map);
                array_shift($rows);
            }

            $errores = [];
            $normalizadas = [];
            foreach ($rows as $i => $r) {
                $rut = $normalizarRut((string)($r[$idx['rut']] ?? ''));
                $nombres = trim((string)($r[$idx['nombres']] ?? ''));
                $apellidos = trim((string)($r[$idx['apellidos']] ?? ''));
                $curso = trim((string)($r[$idx['curso']] ?? ''));
                $apNombres = trim((string)($r[$idx['apoderado_nombres']] ?? ''));
                $apApellidos = trim((string)($r[$idx['apoderado_apellidos']] ?? ''));
                $apRut = $normalizarRut((string)($r[$idx['apoderado_rut']] ?? ''));
                $apEmail = trim((string)($r[$idx['apoderado_email']] ?? ''));
                $apTelefono = trim((string)($r[$idx['apoderado_telefono']] ?? ''));
                $parentesco = trim((string)($r[$idx['parentesco']] ?? ''));

                if ($rut === '' || $curso === '' || $nombres === '' || $apellidos === '') {
                    $errores[] = "Fila " . ($i + 1) . ": faltan datos obligatorios (rut, nombres, apellidos, curso)";
                    continue;
                }

                $normalizadas[] = [
                    'rut' => $rut,
                    'nombres' => $nombres,
                    'apellidos' => $apellidos,
                    'curso' => $curso,
                    'apoderado' => [
                        'nombres' => $apNombres,
                        'apellidos' => $apApellidos,
                        'rut' => $apRut,
                        'email' => $apEmail,
                        'telefono' => $apTelefono,
                        'parentesco' => $parentesco,
                    ],
                ];
            }

            $_SESSION['wizard_import'] = [
                'rows' => $normalizadas,
                'created_at' => time(),
            ];

            $jsonResponse([
                'success' => true,
                'total' => count($normalizadas),
                'errores' => array_slice($errores, 0, 50),
                'preview' => array_slice($normalizadas, 0, 20),
            ]);
        }

        if ($action === 'upload_apply') {
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                $jsonResponse(['success' => false, 'error' => 'Método no permitido'], 405);
            }

            $payload = $_SESSION['wizard_import']['rows'] ?? null;
            if (!is_array($payload) || count($payload) === 0) {
                $jsonResponse(['success' => false, 'error' => 'No hay datos para aplicar. Suba un archivo primero.'], 400);
            }

            if (!$schema['hasApoderados']) {
                $pdo->exec("
                    CREATE TABLE IF NOT EXISTS apoderados (
                        id_apoderado int(11) NOT NULL AUTO_INCREMENT PRIMARY KEY,
                        rut varchar(12) DEFAULT NULL,
                        nombres varchar(100) DEFAULT NULL,
                        apellidos varchar(100) DEFAULT NULL,
                        email varchar(100) DEFAULT NULL,
                        telefono varchar(30) DEFAULT NULL,
                        creado_en timestamp NOT NULL DEFAULT current_timestamp(),
                        UNIQUE KEY rut_unique (rut)
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
                ");
                $schema['hasApoderados'] = true;
            }
            if (!$schema['hasAlumnoApoderado']) {
                $pdo->exec("
                    CREATE TABLE IF NOT EXISTS alumno_apoderado (
                        id int(11) NOT NULL AUTO_INCREMENT PRIMARY KEY,
                        id_alumno int(11) NOT NULL,
                        id_apoderado int(11) NOT NULL,
                        parentesco varchar(50) DEFAULT NULL,
                        principal tinyint(1) NOT NULL DEFAULT 1,
                        creado_en timestamp NOT NULL DEFAULT current_timestamp(),
                        UNIQUE KEY alumno_apoderado_unique (id_alumno, id_apoderado),
                        KEY id_alumno (id_alumno),
                        KEY id_apoderado (id_apoderado),
                        CONSTRAINT alumno_apoderado_ibfk_1 FOREIGN KEY (id_alumno) REFERENCES alumnos (id_alumno) ON DELETE CASCADE,
                        CONSTRAINT alumno_apoderado_ibfk_2 FOREIGN KEY (id_apoderado) REFERENCES apoderados (id_apoderado) ON DELETE CASCADE
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
                ");
                $schema['hasAlumnoApoderado'] = true;
            }

            $cursos = [];
            $stmt = $pdo->query("SELECT id_curso, nombre FROM cursos");
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $c) {
                $cursos[trim((string)$c['nombre'])] = (int)$c['id_curso'];
            }

            $hasEstadoAlumno = $schema['hasEstadoAlumno'];
            $stmtAlumno = $hasEstadoAlumno
                ? $pdo->prepare("INSERT INTO alumnos (rut, nombres, apellidos, id_curso, estado) VALUES (:rut, :nombres, :apellidos, :id_curso, 1)")
                : $pdo->prepare("INSERT INTO alumnos (rut, nombres, apellidos, id_curso) VALUES (:rut, :nombres, :apellidos, :id_curso)");
            $stmtAlumnoCheck = $pdo->prepare("SELECT id_alumno FROM alumnos WHERE rut = :rut LIMIT 1");

            $stmtApCheckRut = $pdo->prepare("SELECT id_apoderado FROM apoderados WHERE rut = :rut LIMIT 1");
            $stmtApCheckEmail = $pdo->prepare("SELECT id_apoderado FROM apoderados WHERE email = :email AND email IS NOT NULL AND email != '' LIMIT 1");
            $stmtApInsert = $pdo->prepare("INSERT INTO apoderados (rut, nombres, apellidos, email, telefono) VALUES (:rut, :nombres, :apellidos, :email, :telefono)");
            $stmtLink = $pdo->prepare("INSERT IGNORE INTO alumno_apoderado (id_alumno, id_apoderado, parentesco, principal) VALUES (:id_alumno, :id_apoderado, :parentesco, 1)");

            $anioLectivoId = getActiveAcademicYearId($pdo);
            $stmtMatricula = null;
            if ($anioLectivoId && dbTableExists($pdo, 'matriculas')) {
                $stmtMatricula = $pdo->prepare("
                    INSERT INTO matriculas (id_alumno, id_curso, id_anio_lectivo)
                    VALUES (:id_alumno, :id_curso, :id_anio_lectivo)
                    ON DUPLICATE KEY UPDATE id_curso = VALUES(id_curso), actualizado_en = CURRENT_TIMESTAMP()
                ");
            }

            $errores = [];
            $insertados = 0;
            $apoderadosCreados = 0;
            $linksCreados = 0;

            $pdo->beginTransaction();
            foreach ($payload as $row) {
                $cursoNombre = trim((string)($row['curso'] ?? ''));
                $cursoId = $cursos[$cursoNombre] ?? null;
                if (!$cursoId) {
                    $errores[] = "Curso no encontrado: " . $cursoNombre . " (RUT: " . (string)($row['rut'] ?? '') . ")";
                    continue;
                }

                $rut = $normalizarRut((string)($row['rut'] ?? ''));
                $stmtAlumnoCheck->execute([':rut' => $rut]);
                $alumnoExistente = $stmtAlumnoCheck->fetch(PDO::FETCH_ASSOC);
                if ($alumnoExistente) {
                    $idAlumno = (int)$alumnoExistente['id_alumno'];
                } else {
                    $stmtAlumno->execute([
                        ':rut' => $rut,
                        ':nombres' => (string)($row['nombres'] ?? ''),
                        ':apellidos' => (string)($row['apellidos'] ?? ''),
                        ':id_curso' => $cursoId,
                    ]);
                    $idAlumno = (int)$pdo->lastInsertId();
                    $insertados++;
                }

                if ($stmtMatricula) {
                    $stmtMatricula->execute([
                        ':id_alumno' => $idAlumno,
                        ':id_curso' => $cursoId,
                        ':id_anio_lectivo' => $anioLectivoId,
                    ]);
                }

                $ap = $row['apoderado'] ?? [];
                $apRut = $normalizarRut((string)($ap['rut'] ?? ''));
                $apEmail = trim((string)($ap['email'] ?? ''));
                $apNombres = trim((string)($ap['nombres'] ?? ''));
                $apApellidos = trim((string)($ap['apellidos'] ?? ''));
                $apTelefono = trim((string)($ap['telefono'] ?? ''));
                $parentesco = trim((string)($ap['parentesco'] ?? ''));

                if ($apRut !== '' || $apEmail !== '' || $apNombres !== '' || $apApellidos !== '') {
                    $idApoderado = null;
                    if ($apRut !== '') {
                        $stmtApCheckRut->execute([':rut' => $apRut]);
                        $idApoderado = $stmtApCheckRut->fetchColumn() ?: null;
                    }
                    if (!$idApoderado && $apEmail !== '') {
                        $stmtApCheckEmail->execute([':email' => $apEmail]);
                        $idApoderado = $stmtApCheckEmail->fetchColumn() ?: null;
                    }
                    if (!$idApoderado) {
                        $stmtApInsert->execute([
                            ':rut' => $apRut !== '' ? $apRut : null,
                            ':nombres' => $apNombres !== '' ? $apNombres : null,
                            ':apellidos' => $apApellidos !== '' ? $apApellidos : null,
                            ':email' => $apEmail !== '' ? $apEmail : null,
                            ':telefono' => $apTelefono !== '' ? $apTelefono : null,
                        ]);
                        $idApoderado = (int)$pdo->lastInsertId();
                        $apoderadosCreados++;
                    }
                    if ($idApoderado) {
                        $stmtLink->execute([
                            ':id_alumno' => $idAlumno,
                            ':id_apoderado' => (int)$idApoderado,
                            ':parentesco' => $parentesco !== '' ? $parentesco : null,
                        ]);
                        $linksCreados++;
                    }
                }
            }
            $pdo->commit();

            unset($_SESSION['wizard_import']);

            $jsonResponse([
                'success' => count($errores) === 0,
                'insertados' => $insertados,
                'apoderados_creados' => $apoderadosCreados,
                'relaciones_creadas' => $linksCreados,
                'errores' => array_slice($errores, 0, 200),
            ]);
        }

        if ($action === 'finish') {
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                $jsonResponse(['success' => false, 'error' => 'Método no permitido'], 405);
            }
            $stmt = $pdo->prepare("UPDATE configuracion_academica SET wizard_completado = 1 WHERE id = 1");
            $stmt->execute();
            $jsonResponse(['success' => true]);
        }

        $jsonResponse(['success' => false, 'error' => 'Acción no soportada'], 404);
    } catch (Throwable $e) {
        $jsonResponse(['success' => false, 'error' => $e->getMessage()], 500);
    }
}

?>

<?php include 'includes/header.php'; ?>
<?php include 'includes/navbar.php'; ?>

<main class="admin-main">
    <div class="container-fluid">
        <div class="page-header">
            <div class="page-block">
                <div class="row align-items-center">
                    <div class="col-md-12">
                        <div class="page-header-title">
                            <h5 class="mb-0">Asistente de Configuración Académica</h5>
                        </div>
                        <ul class="breadcrumb">
                            <li class="breadcrumb-item"><a href="dashboard.php"><i class="bi bi-house"></i></a></li>
                            <li class="breadcrumb-item active">Asistente</li>
                        </ul>
                    </div>
                </div>
            </div>
        </div>

        <div class="card shadow-sm border-0 mb-4">
            <div class="card-body">
                <div class="d-flex align-items-center justify-content-between flex-wrap gap-2">
                    <div>
                        <div class="fw-semibold">Progreso</div>
                        <div class="text-muted small">Completa los 12 pasos para dejar el sistema operativo.</div>
                    </div>
                    <div class="flex-grow-1" style="min-width: 280px; max-width: 520px;">
                        <div class="progress" style="height: 10px;">
                            <div id="wizardProgress" class="progress-bar" role="progressbar" style="width: 0%;"></div>
                        </div>
                    </div>
                    <div class="text-muted small">
                        <span id="wizardStepLabel">Paso 1 de 12</span>
                    </div>
                </div>
                <div class="mt-3">
                    <ul class="nav nav-pills flex-wrap gap-2" id="wizardNav"></ul>
                </div>
            </div>
        </div>

        <div id="wizardSteps">
            <div class="card shadow-sm border-0 mb-4" data-step-panel="1">
                <div class="card-header bg-white border-bottom-0">
                    <h5 class="mb-0 text-primary">Paso 1: Datos institucionales</h5>
                </div>
                <div class="card-body">
                    <form id="formStep1Institucion" enctype="multipart/form-data">
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label">Nombre institucional <span class="text-danger">*</span></label>
                                <input type="text" class="form-control" name="nombre" required>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">RBD</label>
                                <input type="text" class="form-control" name="rbd">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">Teléfono</label>
                                <input type="text" class="form-control" name="telefono">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Dirección</label>
                                <input type="text" class="form-control" name="direccion">
                            </div>
                            <div class="col-md-2">
                                <label class="form-label">Comuna</label>
                                <input type="text" class="form-control" name="comuna">
                            </div>
                            <div class="col-md-2">
                                <label class="form-label">Ciudad</label>
                                <input type="text" class="form-control" name="ciudad">
                            </div>
                            <div class="col-md-2">
                                <label class="form-label">Región</label>
                                <input type="text" class="form-control" name="region">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Email</label>
                                <input type="email" class="form-control" name="email">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Logo URL</label>
                                <input type="text" class="form-control" name="logo_url" id="institucionLogoUrl" placeholder="Ej: assets/images/institucion/logo.png o https://...">
                                <div class="small text-muted mt-1">
                                    Ruta actual:
                                    <a href="#" id="institucionLogoUrlActual" target="_blank" rel="noopener" class="text-decoration-none">-</a>
                                </div>
                                <div class="mt-2 d-flex align-items-center gap-2">
                                    <img id="institucionLogoPreview" src="" alt="Logo institucional" style="width: 120px; height: 120px; object-fit: contain; background: #fff;" class="border rounded d-none">
                                </div>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Subir nuevo logo</label>
                                <input type="file" class="form-control" name="logo_file" id="institucionLogoFile" accept="image/png,image/jpeg,image/webp">
                                <div class="small text-muted mt-1">PNG/JPG/WEBP (máx. 2MB). Si subes un archivo, se actualizará el Logo URL.</div>
                            </div>
                        </div>
                        <div class="d-flex justify-content-between mt-4">
                            <div></div>
                            <div class="d-flex gap-2">
                                <button type="button" class="btn btn-outline-secondary" id="btnStep1Guardar">Guardar</button>
                                <button type="button" class="btn btn-primary" id="btnStep1Continuar">Guardar y continuar</button>
                            </div>
                        </div>
                    </form>
                </div>
            </div>

            <div class="card shadow-sm border-0 mb-4 d-none" data-step-panel="2">
                <div class="card-header bg-white border-bottom-0">
                    <h5 class="mb-0 text-primary">Paso 2: Año académico</h5>
                </div>
                <div class="card-body">
                    <form id="formStep2Anio">
                        <div class="row g-3">
                            <div class="col-md-3">
                                <label class="form-label">Año académico <span class="text-danger">*</span></label>
                                <input type="number" class="form-control" name="anio_academico" min="2000" max="2100" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Rango de fechas (opcional)</label>
                                <div class="input-group">
                                    <input type="date" class="form-control" name="fecha_inicio">
                                    <span class="input-group-text">a</span>
                                    <input type="date" class="form-control" name="fecha_fin">
                                </div>
                            </div>
                            <div class="col-md-3 d-grid">
                                <a class="btn btn-outline-secondary" href="panel_control_admin.php"><i class="bi bi-speedometer2 me-1"></i>Panel Admin</a>
                            </div>
                        </div>
                        <div class="d-flex justify-content-between mt-4">
                            <button type="button" class="btn btn-outline-secondary" data-nav="prev">Volver</button>
                            <div class="d-flex gap-2">
                                <button type="button" class="btn btn-outline-secondary" id="btnStep2Guardar">Guardar</button>
                                <button type="button" class="btn btn-primary" id="btnStep2Continuar">Guardar y continuar</button>
                            </div>
                        </div>
                    </form>
                </div>
            </div>

            <div class="card shadow-sm border-0 mb-4 d-none" data-step-panel="3">
                <div class="card-header bg-white border-bottom-0">
                    <h5 class="mb-0 text-primary">Paso 3: Períodos</h5>
                </div>
                <div class="card-body">
                    <form id="formStep3Periodos">
                        <div class="row g-3">
                            <div class="col-md-4">
                                <label class="form-label">Tipo de períodos</label>
                                <select class="form-select" name="tipo_periodo">
                                    <option value="">Sin definir</option>
                                    <option value="mensual">Mensual</option>
                                    <option value="bimestre">Bimestres</option>
                                    <option value="trimestre">Trimestres</option>
                                    <option value="semestre">Semestres</option>
                                    <option value="personalizado">Personalizado</option>
                                </select>
                            </div>
                            <div class="col-md-8">
                                <div class="alert alert-light border mb-0">
                                    <div class="fw-semibold">Año seleccionado</div>
                                    <div class="text-muted small">Año académico: <span id="anioActualLabel">-</span></div>
                                </div>
                            </div>
                        </div>

                        <div class="mt-4">
                            <div class="fw-semibold mb-2">Períodos activos de evaluación (meses)</div>
                            <div class="row g-2" id="mesesContainer"></div>
                        </div>

                        <div class="d-flex justify-content-between mt-4">
                            <button type="button" class="btn btn-outline-secondary" data-nav="prev">Volver</button>
                            <div class="d-flex gap-2">
                                <button type="button" class="btn btn-outline-secondary" id="btnStep3Guardar">Guardar</button>
                                <button type="button" class="btn btn-primary" id="btnStep3Continuar">Guardar y continuar</button>
                            </div>
                        </div>
                    </form>
                </div>
            </div>

            <div class="card shadow-sm border-0 mb-4 d-none" data-step-panel="4">
                <div class="card-header bg-white border-bottom-0">
                    <h5 class="mb-0 text-primary">Paso 4: Cursos base</h5>
                </div>
                <div class="card-body">
                    <div class="row g-3 align-items-end">
                        <div class="col-md-4">
                            <label class="form-label">Nombre del curso <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" id="cursoNombre" placeholder="Ej: 1°A">
                        </div>
                        <div class="col-md-5">
                            <label class="form-label">Profesor jefe</label>
                            <select class="form-select" id="cursoJefe"></select>
                        </div>
                        <div class="col-md-3 d-grid">
                            <button class="btn btn-primary" id="btnCrearCurso" type="button"><i class="bi bi-plus-lg me-1"></i>Agregar</button>
                        </div>
                    </div>

                    <div class="table-responsive mt-4">
                        <table class="table table-hover table-bordered align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>Curso</th>
                                    <th>Profesor jefe</th>
                                    <th>Asignaturas</th>
                                    <th style="width: 160px;">Acciones</th>
                                </tr>
                            </thead>
                            <tbody id="cursosTbody"></tbody>
                        </table>
                    </div>

                    <div class="d-flex justify-content-between mt-4">
                        <button type="button" class="btn btn-outline-secondary" data-nav="prev">Volver</button>
                        <button type="button" class="btn btn-primary" data-nav="next">Continuar</button>
                    </div>
                </div>
            </div>

            <div class="card shadow-sm border-0 mb-4 d-none" data-step-panel="5">
                <div class="card-header bg-white border-bottom-0">
                    <h5 class="mb-0 text-primary">Paso 5: Secciones del año</h5>
                </div>
                <div class="card-body">
                    <div class="d-flex align-items-center justify-content-between flex-wrap gap-2">
                        <div class="text-muted small">Genera y gestiona las secciones del año a partir de los cursos base.</div>
                        <div class="d-flex gap-2">
                            <button class="btn btn-outline-primary" type="button" id="btnGenerarSecciones"><i class="bi bi-diagram-3 me-1"></i>Generar secciones</button>
                            <a class="btn btn-outline-secondary" href="diagnostico_sistema.php"><i class="bi bi-bug me-1"></i>Diagnóstico</a>
                        </div>
                    </div>
                    <div class="table-responsive mt-3">
                        <table class="table table-hover table-bordered align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>Curso base</th>
                                    <th style="width: 260px;">Nombre visible</th>
                                    <th style="width: 140px;">Estado</th>
                                    <th style="width: 120px;" class="text-center">Acciones</th>
                                </tr>
                            </thead>
                            <tbody id="seccionesTbody"></tbody>
                        </table>
                    </div>
                    <div class="d-flex justify-content-between mt-4">
                        <button type="button" class="btn btn-outline-secondary" data-nav="prev">Volver</button>
                        <button type="button" class="btn btn-primary" data-nav="next">Continuar</button>
                    </div>
                </div>
            </div>

            <div class="card shadow-sm border-0 mb-4 d-none" data-step-panel="6">
                <div class="card-header bg-white border-bottom-0">
                    <h5 class="mb-0 text-primary">Paso 6: Asignaturas</h5>
                </div>
                <div class="card-body">
                    <div class="row g-3 align-items-end">
                        <div class="col-md-6">
                            <label class="form-label">Nueva asignatura</label>
                            <input type="text" class="form-control" id="asignaturaNombre" placeholder="Ej: Matemáticas">
                        </div>
                        <div class="col-md-3 d-grid">
                            <button class="btn btn-outline-primary" id="btnCrearAsignatura" type="button"><i class="bi bi-plus-lg me-1"></i>Crear</button>
                        </div>
                    </div>

                    <hr class="my-4">

                    <div class="fw-semibold mb-2">Editar nombres de asignaturas</div>
                    <div class="table-responsive">
                        <table class="table table-sm table-bordered align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>Asignatura</th>
                                    <th style="width: 120px;" class="text-center">Guardar</th>
                                </tr>
                            </thead>
                            <tbody id="asignaturasEditTbody"></tbody>
                        </table>
                    </div>

                    <hr class="my-4">

                    <div class="row g-3 align-items-end">
                        <div class="col-md-6">
                            <label class="form-label">Curso</label>
                            <select class="form-select" id="cursoParaAsignaturas"></select>
                        </div>
                        <div class="col-md-6 d-flex justify-content-end gap-2">
                            <button class="btn btn-outline-secondary" type="button" id="btnMarcarTodasAsig">Marcar todas</button>
                            <button class="btn btn-outline-secondary" type="button" id="btnDesmarcarTodasAsig">Desmarcar</button>
                        </div>
                    </div>

                    <div class="mt-3" id="asignaturasCursoContainer"></div>

                    <div class="d-flex justify-content-between mt-4">
                        <button type="button" class="btn btn-outline-secondary" data-nav="prev">Volver</button>
                        <div class="d-flex gap-2">
                            <button type="button" class="btn btn-outline-primary" id="btnGuardarAsignaturasCurso">Guardar asignaturas</button>
                            <button type="button" class="btn btn-primary" data-nav="next">Continuar</button>
                        </div>
                    </div>
                </div>
            </div>

            <div class="card shadow-sm border-0 mb-4 d-none" data-step-panel="7">
                <div class="card-header bg-white border-bottom-0">
                    <h5 class="mb-0 text-primary">Paso 7: Departamentos</h5>
                </div>
                <div class="card-body">
                    <div class="row g-3 align-items-end">
                        <div class="col-md-4">
                            <label class="form-label">Nuevo departamento <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" id="deptoNombre" placeholder="Ej: Matemática">
                        </div>
                        <div class="col-md-5">
                            <label class="form-label">Descripción</label>
                            <input type="text" class="form-control" id="deptoDescripcion" placeholder="Opcional">
                        </div>
                        <div class="col-md-3 d-grid">
                            <button class="btn btn-outline-primary" id="btnCrearDepto" type="button"><i class="bi bi-plus-lg me-1"></i>Crear</button>
                        </div>
                    </div>

                    <div class="table-responsive mt-3">
                        <table class="table table-hover table-bordered align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>Departamento</th>
                                    <th>Descripción</th>
                                    <th style="width: 120px;">Estado</th>
                                </tr>
                            </thead>
                            <tbody id="deptosTbody"></tbody>
                        </table>
                    </div>

                    <hr class="my-4">

                    <div class="fw-semibold mb-2">Asignar departamento a asignaturas</div>
                    <div class="row g-2 align-items-end mb-2">
                        <div class="col-md-6">
                            <label class="form-label mb-1">Acción masiva</label>
                            <select class="form-select form-select-sm" id="asigDeptoBulkSelect"></select>
                        </div>
                        <div class="col-md-6 d-flex justify-content-end gap-2">
                            <button class="btn btn-outline-primary btn-sm" type="button" id="btnAplicarDeptoTodas">Aplicar a todas</button>
                            <button class="btn btn-outline-secondary btn-sm" type="button" id="btnLimpiarDeptoTodas">Dejar todas sin asignar</button>
                        </div>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-sm table-bordered align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>Asignatura</th>
                                    <th style="width: 280px;">Departamento</th>
                                    <th style="width: 120px;" class="text-center">Guardar</th>
                                </tr>
                            </thead>
                            <tbody id="asigDeptoTbody"></tbody>
                        </table>
                    </div>

                    <div class="d-flex justify-content-between mt-4">
                        <button type="button" class="btn btn-outline-secondary" data-nav="prev">Volver</button>
                        <button type="button" class="btn btn-primary" data-nav="next">Continuar</button>
                    </div>
                </div>
            </div>

            <div class="card shadow-sm border-0 mb-4 d-none" data-step-panel="8">
                <div class="card-header bg-white border-bottom-0">
                    <h5 class="mb-0 text-primary">Paso 8: Malla académica</h5>
                </div>
                <div class="card-body">
                    <div class="d-flex align-items-center justify-content-between flex-wrap gap-2">
                        <div class="text-muted small">Define asignaturas activas por curso para el año lectivo.</div>
                        <div class="d-flex gap-2">
                            <button class="btn btn-outline-primary" type="button" id="btnGenerarMalla"><i class="bi bi-diagram-2 me-1"></i>Generar desde cursos base</button>
                            <a class="btn btn-outline-secondary" href="diagnostico_sistema.php"><i class="bi bi-bug me-1"></i>Diagnóstico</a>
                        </div>
                    </div>

                    <div class="row g-3 align-items-end mt-1">
                        <div class="col-md-6">
                            <label class="form-label">Curso</label>
                            <select class="form-select" id="mallaCursoSelect"></select>
                        </div>
                        <div class="col-md-6 d-flex justify-content-end">
                            <button class="btn btn-outline-primary" type="button" id="btnGuardarMalla"><i class="bi bi-save me-1"></i>Guardar malla</button>
                        </div>
                    </div>

                    <div class="mt-3" id="mallaContainer"></div>

                    <div class="d-flex justify-content-between mt-4">
                        <button type="button" class="btn btn-outline-secondary" data-nav="prev">Volver</button>
                        <button type="button" class="btn btn-primary" data-nav="next">Continuar</button>
                    </div>
                </div>
            </div>

            <div class="card shadow-sm border-0 mb-4 d-none" data-step-panel="9">
                <div class="card-header bg-white border-bottom-0">
                    <h5 class="mb-0 text-primary">Paso 9: Usuarios y matrículas</h5>
                </div>
                <div class="card-body">
                    <div class="row g-3 align-items-end">
                        <div class="col-md-3">
                            <label class="form-label">RUT <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" id="alumnoRut" placeholder="12.345.678-9">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Nombres <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" id="alumnoNombres">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Apellidos <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" id="alumnoApellidos">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Curso <span class="text-danger">*</span></label>
                            <select class="form-select" id="alumnoCurso"></select>
                        </div>
                        <div class="col-md-3 d-grid">
                            <button class="btn btn-outline-primary" id="btnCrearAlumno" type="button"><i class="bi bi-person-plus me-1"></i>Agregar</button>
                        </div>
                    </div>

                    <div class="alert alert-light border mt-4">
                        <div class="fw-semibold mb-1">Carga masiva (CSV o Excel)</div>
                        <div class="text-muted small mb-2">Columnas: rut, nombres, apellidos, curso, apoderado_nombres, apoderado_apellidos, apoderado_rut, apoderado_email, apoderado_telefono, parentesco</div>
                        <div class="row g-2 align-items-end">
                            <div class="col-md-7">
                                <input type="file" class="form-control" id="archivoCarga" accept=".csv,.xlsx,.xls">
                            </div>
                            <div class="col-md-5 d-flex gap-2">
                                <button class="btn btn-outline-primary" id="btnPrevisualizarCarga" type="button">Previsualizar</button>
                                <button class="btn btn-primary" id="btnAplicarCarga" type="button" disabled>Aplicar</button>
                            </div>
                        </div>
                        <div class="mt-3 d-none" id="previewCargaWrap">
                            <div class="fw-semibold mb-2">Previsualización</div>
                            <div class="table-responsive">
                                <table class="table table-sm table-bordered mb-0">
                                    <thead class="table-light">
                                        <tr>
                                            <th>RUT</th>
                                            <th>Nombre</th>
                                            <th>Curso</th>
                                            <th>Apoderado</th>
                                        </tr>
                                    </thead>
                                    <tbody id="previewCargaTbody"></tbody>
                                </table>
                            </div>
                            <div class="mt-2 text-muted small" id="previewCargaInfo"></div>
                            <div class="mt-2 text-danger small d-none" id="previewCargaErrores"></div>
                        </div>
                    </div>

                    <div class="card border-0 shadow-sm mt-4">
                        <div class="card-body">
                            <div class="d-flex align-items-center justify-content-between flex-wrap gap-2">
                                <div>
                                    <div class="fw-semibold">Asociación apoderado - estudiante</div>
                                    <div class="text-muted small">Permite editar relaciones cargadas masivamente.</div>
                                </div>
                                <div class="text-muted small" id="relAlumnoSeleccionLabel">Ningún estudiante seleccionado</div>
                            </div>

                            <div class="row g-3 mt-1">
                                <div class="col-12 col-lg-6">
                                    <div class="border rounded p-3">
                                        <div class="fw-semibold mb-2">Buscar estudiante</div>
                                        <div class="input-group">
                                            <input type="text" class="form-control" id="relAlumnoQuery" placeholder="RUT o nombre">
                                            <button class="btn btn-outline-primary" type="button" id="btnRelBuscarAlumno">Buscar</button>
                                        </div>
                                        <div class="table-responsive mt-3">
                                            <table class="table table-sm table-bordered align-middle mb-0">
                                                <thead class="table-light">
                                                    <tr>
                                                        <th style="width: 90px;" class="text-center">Elegir</th>
                                                        <th style="width: 120px;">RUT</th>
                                                        <th>Nombre</th>
                                                        <th style="width: 140px;">Curso</th>
                                                    </tr>
                                                </thead>
                                                <tbody id="relAlumnosTbody">
                                                    <tr><td colspan="4" class="text-center text-muted py-3">Busca un estudiante para ver asociaciones.</td></tr>
                                                </tbody>
                                            </table>
                                        </div>
                                    </div>
                                </div>

                                <div class="col-12 col-lg-6">
                                    <div class="border rounded p-3">
                                        <div class="fw-semibold mb-2">Asociaciones</div>
                                        <div class="table-responsive">
                                            <table class="table table-sm table-bordered align-middle mb-0">
                                                <thead class="table-light">
                                                    <tr>
                                                        <th>Apoderado</th>
                                                        <th style="width: 140px;">Parentesco</th>
                                                        <th style="width: 90px;" class="text-center">Principal</th>
                                                        <th style="width: 120px;" class="text-center">Acciones</th>
                                                    </tr>
                                                </thead>
                                                <tbody id="relLinksTbody">
                                                    <tr><td colspan="4" class="text-center text-muted py-3">Selecciona un estudiante.</td></tr>
                                                </tbody>
                                            </table>
                                        </div>

                                        <div class="mt-3 border-top pt-3">
                                            <div class="fw-semibold mb-2">Agregar / actualizar apoderado</div>
                                            <div class="input-group">
                                                <input type="text" class="form-control" id="relApQuery" placeholder="Buscar apoderado por RUT, nombre o email">
                                                <button class="btn btn-outline-primary" type="button" id="btnRelBuscarApoderado">Buscar</button>
                                            </div>
                                            <div class="table-responsive mt-2">
                                                <table class="table table-sm table-bordered align-middle mb-0">
                                                    <thead class="table-light">
                                                        <tr>
                                                            <th style="width: 90px;" class="text-center">Elegir</th>
                                                            <th style="width: 120px;">RUT</th>
                                                            <th>Nombre</th>
                                                            <th style="width: 180px;">Email</th>
                                                        </tr>
                                                    </thead>
                                                    <tbody id="relApTbody">
                                                        <tr><td colspan="4" class="text-center text-muted py-3">Busca un apoderado.</td></tr>
                                                    </tbody>
                                                </table>
                                            </div>

                                            <div class="row g-2 mt-2 align-items-end">
                                                <div class="col-md-7">
                                                    <label class="form-label mb-1">Parentesco</label>
                                                    <input type="text" class="form-control" id="relParentesco" placeholder="Ej: Madre, Padre, Tutor">
                                                </div>
                                                <div class="col-md-3">
                                                    <label class="form-label mb-1">Principal</label>
                                                    <div class="form-check form-switch mt-1">
                                                        <input class="form-check-input" type="checkbox" id="relPrincipal">
                                                        <label class="form-check-label" for="relPrincipal">Sí</label>
                                                    </div>
                                                </div>
                                                <div class="col-md-2 d-grid">
                                                    <button class="btn btn-primary" type="button" id="btnRelGuardar">Guardar</button>
                                                </div>
                                            </div>
                                            <div class="text-muted small mt-2" id="relApoderadoSeleccionLabel">Ningún apoderado seleccionado</div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="d-flex justify-content-between mt-4">
                        <button type="button" class="btn btn-outline-secondary" data-nav="prev">Volver</button>
                        <button type="button" class="btn btn-primary" data-nav="next">Continuar</button>
                    </div>
                </div>
            </div>

            <div class="card shadow-sm border-0 mb-4 d-none" data-step-panel="10">
                <div class="card-header bg-white border-bottom-0">
                    <h5 class="mb-0 text-primary">Paso 10: Asignaciones docentes</h5>
                </div>
                <div class="card-body">
                    <div class="row g-3">
                        <div class="col-md-3">
                            <label class="form-label">RUT <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" id="docenteRut" placeholder="12.345.678-9">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Nombres <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" id="docenteNombres">
                        </div>
                        <div class="col-md-5">
                            <label class="form-label">Apellidos <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" id="docenteApellidos">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Género <span class="text-danger">*</span></label>
                            <select class="form-select" id="docenteGenero">
                                <option value="">Seleccionar</option>
                                <option value="Masculino">Masculino</option>
                                <option value="Femenino">Femenino</option>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Email <span class="text-danger">*</span></label>
                            <input type="email" class="form-control" id="docenteEmail" placeholder="correo@institucion.cl">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Contraseña inicial</label>
                            <input type="password" class="form-control" id="docentePassword" readonly placeholder="Se genera con el RUT">
                            <div class="form-text">Primera clave: RUT sin puntos ni guión. Luego se solicitará cambiarla.</div>
                        </div>
                        <div class="col-md-3 d-grid">
                            <button class="btn btn-outline-primary" id="btnCrearDocente" type="button"><i class="bi bi-person-plus me-1"></i>Registrar docente</button>
                        </div>
                    </div>

                    <hr class="my-4">

                    <div class="row g-3 align-items-end">
                        <div class="col-md-4">
                            <label class="form-label">Docente</label>
                            <select class="form-select" id="asigDocente"></select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Curso</label>
                            <select class="form-select" id="asigCurso"></select>
                        </div>
                        <div class="col-md-4 d-grid">
                            <button class="btn btn-outline-primary" id="btnCargarAsignaturasDocente" type="button">Cargar asignaturas</button>
                        </div>
                    </div>
                    <div class="row g-3 mt-1">
                        <div class="col-md-8">
                            <label class="form-label">Cursos (selección múltiple)</label>
                            <select class="form-select" id="asigCursosBulk" multiple size="6"></select>
                        </div>
                        <div class="col-md-4 d-grid align-self-end">
                            <button class="btn btn-outline-primary" id="btnAplicarAsignaturasBulk" type="button">Aplicar asignaturas a cursos seleccionados</button>
                        </div>
                    </div>

                    <div class="mt-3" id="asignaturasDocenteContainer"></div>

                    <div class="d-flex justify-content-between mt-4">
                        <button type="button" class="btn btn-outline-secondary" data-nav="prev">Volver</button>
                        <div class="d-flex gap-2">
                            <button type="button" class="btn btn-outline-danger" id="btnLimpiarAsignacionDocente">Limpiar asignaciones del docente</button>
                            <button type="button" class="btn btn-outline-primary" id="btnGuardarAsignacionDocente">Guardar asignación</button>
                            <button type="button" class="btn btn-primary" data-nav="next">Continuar</button>
                        </div>
                    </div>
                </div>
            </div>

            <div class="card shadow-sm border-0 mb-4 d-none" data-step-panel="11">
                <div class="card-header bg-white border-bottom-0">
                    <h5 class="mb-0 text-primary">Paso 11: Docente jefe</h5>
                </div>
                <div class="card-body">
                    <div class="text-muted small">Asigna el docente jefe por sección del año (no por curso base).</div>
                    <div class="table-responsive mt-3">
                        <table class="table table-hover table-bordered align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>Sección</th>
                                    <th style="width: 360px;">Docente jefe</th>
                                    <th style="width: 120px;" class="text-center">Guardar</th>
                                </tr>
                            </thead>
                            <tbody id="jefesTbody"></tbody>
                        </table>
                    </div>
                    <div class="d-flex justify-content-between mt-4">
                        <button type="button" class="btn btn-outline-secondary" data-nav="prev">Volver</button>
                        <button type="button" class="btn btn-primary" data-nav="next">Continuar</button>
                    </div>
                </div>
            </div>

            <div class="card shadow-sm border-0 mb-4 d-none" data-step-panel="12">
                <div class="card-header bg-white border-bottom-0">
                    <h5 class="mb-0 text-primary">Paso 12: Indicadores por departamento</h5>
                </div>
                <div class="card-body">
                    <div class="row g-3">
                        <div class="col-md-7">
                            <div class="alert alert-light border mb-0">
                                <div class="fw-semibold mb-1">Resumen</div>
                                <div class="small" id="resumenFinal">-</div>
                            </div>
                        </div>
                        <div class="col-md-5">
                            <div class="d-grid gap-2">
                                <a class="btn btn-outline-primary" href="crear_indicador.php"><i class="bi bi-clipboard-data me-1"></i>Configurar indicadores</a>
                                <a class="btn btn-outline-secondary" href="diagnostico_sistema.php"><i class="bi bi-bug me-1"></i>Ejecutar diagnóstico</a>
                                <button type="button" class="btn btn-success" id="btnFinalizarWizard"><i class="bi bi-check2-circle me-1"></i>Finalizar asistente</button>
                            </div>
                        </div>
                    </div>

                    <hr class="my-4">

                    <div class="row g-3 align-items-end">
                        <div class="col-md-5">
                            <label class="form-label">Departamento</label>
                            <select class="form-select" id="indicDeptoSelect"></select>
                        </div>
                        <div class="col-md-7 d-flex gap-2 justify-content-end">
                            <button type="button" class="btn btn-outline-secondary" id="btnIndicCargar"><i class="bi bi-arrow-repeat me-1"></i>Cargar</button>
                            <button type="button" class="btn btn-primary" id="btnIndicGuardar"><i class="bi bi-save me-1"></i>Guardar</button>
                        </div>
                    </div>
                    <div class="table-responsive mt-3">
                        <table class="table table-sm table-bordered align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>Indicador</th>
                                    <th style="width: 120px;" class="text-center">Activo</th>
                                    <th style="width: 140px;" class="text-center">Orden</th>
                                </tr>
                            </thead>
                            <tbody id="indicDeptoTbody"></tbody>
                        </table>
                    </div>

                    <div class="d-flex justify-content-between mt-4">
                        <button type="button" class="btn btn-outline-secondary" data-nav="prev">Volver</button>
                        <div></div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</main>

<div class="modal fade" id="modalEditarCurso" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Editar curso</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" id="editCursoId">
                <div class="mb-3">
                    <label class="form-label">Nombre</label>
                    <input type="text" class="form-control" id="editCursoNombre">
                </div>
                <div class="mb-3">
                    <label class="form-label">Profesor jefe</label>
                    <select class="form-select" id="editCursoJefe"></select>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                <button type="button" class="btn btn-primary" id="btnGuardarEdicionCurso">Guardar</button>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script>
const state = {
  step: 1,
  config: null,
  meses: {},
  mesesPeriodo: {},
  cursos: [],
  asignaturas: [],
  docentes: [],
  currentCourseDetail: null,
  uploadReady: false,
  institucion: null,
  diagnostico: null,
  allowedMaxStep: 1,
  secciones: [],
  departamentos: [],
  asignaturasDepto: [],
  mallaItems: [],
  indicadores: [],
  indicadoresDepto: null,
  relAlumnoId: 0,
  relAlumnoLabel: '',
  relApoderadoId: 0,
  relApoderadoLabel: ''
};

function qs(sel, root=document){ return root.querySelector(sel); }
function qsa(sel, root=document){ return Array.from(root.querySelectorAll(sel)); }

function normalizeRut(input) {
  return String(input || '').replace(/[^0-9kK]/g, '').toUpperCase();
}

function formatRut(input) {
  const rut = normalizeRut(input);
  if (rut.length < 2) return rut;
  const body = rut.slice(0, -1);
  const dv = rut.slice(-1);
  let formatted = '';
  let count = 0;
  for (let i = body.length - 1; i >= 0; i--) {
    formatted = body[i] + formatted;
    count++;
    if (count % 3 === 0 && i !== 0) formatted = '.' + formatted;
  }
  return formatted + '-' + dv;
}

const STORAGE_KEYS = {
  asigDocenteId: 'act_asig_docente_id'
};

function lsGet(key) {
  try { return localStorage.getItem(key); } catch (e) { return null; }
}

function lsSet(key, value) {
  try { localStorage.setItem(key, value); } catch (e) {}
}

function restoreAsigDocenteSelection(preferredId = null) {
  const el = qs('#asigDocente');
  if (!el) return;
  const preferred = (preferredId && String(preferredId).trim() !== '') ? String(preferredId) : (lsGet(STORAGE_KEYS.asigDocenteId) || '');
  if (preferred && el.querySelector(`option[value="${CSS.escape(preferred)}"]`)) {
    el.value = preferred;
    return;
  }
  if (el.value) lsSet(STORAGE_KEYS.asigDocenteId, String(el.value));
}

const TOTAL_STEPS = 12;
const STEP_DEFS = [
  { id: 1, label: 'Datos institucionales' },
  { id: 2, label: 'Año académico' },
  { id: 3, label: 'Periodos' },
  { id: 4, label: 'Cursos base' },
  { id: 5, label: 'Secciones del año' },
  { id: 6, label: 'Asignaturas' },
  { id: 7, label: 'Departamentos' },
  { id: 8, label: 'Malla académica' },
  { id: 9, label: 'Usuarios y matrículas' },
  { id: 10, label: 'Asignaciones docentes' },
  { id: 11, label: 'Docente jefe' },
  { id: 12, label: 'Indicadores por departamento' }
];

function renderWizardNav(stepStatuses) {
  const html = STEP_DEFS.map(s => {
    const st = stepStatuses[s.id] || { status: 'pending', completed: false };
    const isActive = state.step === s.id;
    const icon = st.completed ? 'bi-check2-circle' : (st.status === 'error' ? 'bi-x-circle' : (st.status === 'warn' ? 'bi-exclamation-triangle' : 'bi-circle'));
    const tone = st.completed ? 'text-success' : (st.status === 'error' ? 'text-danger' : (st.status === 'warn' ? 'text-warning' : 'text-muted'));
    const disabled = s.id > state.allowedMaxStep ? 'disabled' : '';
    return `
      <li class="nav-item">
        <button class="nav-link ${isActive ? 'active' : ''}" data-step="${s.id}" type="button" ${disabled}>
          <span class="${tone}"><i class="bi ${icon}"></i></span>
          <span class="ms-2">${s.id}. ${escapeHtml(s.label)}</span>
        </button>
      </li>
    `;
  }).join('');
  qs('#wizardNav').innerHTML = html;
}

function updateWizardNavActive() {
  qsa('#wizardNav .nav-link').forEach(btn => {
    const step = parseInt(btn.dataset.step || '0', 10);
    btn.classList.toggle('active', step === state.step);
  });
}

function setStep(step) {
  if (step < 1 || step > TOTAL_STEPS) return;
  if (step > state.allowedMaxStep) {
    Swal.fire('Acceso bloqueado', 'Completa los pasos críticos anteriores para continuar.', 'warning');
    return;
  }
  state.step = step;
  updateWizardNavActive();
  qsa('[data-step-panel]').forEach(p => {
    p.classList.toggle('d-none', parseInt(p.dataset.stepPanel, 10) !== step);
  });
  const pct = ((step - 1) / (TOTAL_STEPS - 1)) * 100;
  qs('#wizardProgress').style.width = pct + '%';
  qs('#wizardStepLabel').textContent = `Paso ${step} de ${TOTAL_STEPS}`;
  onStepEnter(step);
}

async function fetchJson(url, opts) {
  const res = await fetch(url, opts);
  const data = await res.json().catch(() => null);
  if (!res.ok || !data || data.success === false) {
    const msg = (data && (data.error || data.message)) ? (data.error || data.message) : 'Error de conexión';
    throw new Error(msg);
  }
  return data;
}

function renderMeses() {
  const meses = [
    [1,'Enero'],[2,'Febrero'],[3,'Marzo'],[4,'Abril'],[5,'Mayo'],[6,'Junio'],
    [7,'Julio'],[8,'Agosto'],[9,'Septiembre'],[10,'Octubre'],[11,'Noviembre'],[12,'Diciembre']
  ];
  const isSemestre = (qs('#formStep3Periodos [name="tipo_periodo"]')?.value || '') === 'semestre';
  const defaultPeriodo = (num) => {
    if (num >= 3 && num <= 7) return 1;
    if (num >= 8 && num <= 12) return 2;
    return 1;
  };
  const container = qs('#mesesContainer');
  container.innerHTML = '';
  if (isSemestre) {
    container.insertAdjacentHTML('beforeend', `
      <div class="col-12 text-muted small">
        Asigna cada mes al Semestre 1 o 2 (para identificar períodos).
      </div>
    `);
  }
  for (const [num, name] of meses) {
    const checked = state.meses[num] === 1 ? 'checked' : '';
    const periodoActual = (state.mesesPeriodo && (state.mesesPeriodo[num] === 1 || state.mesesPeriodo[num] === 2))
      ? state.mesesPeriodo[num]
      : defaultPeriodo(num);
    container.insertAdjacentHTML('beforeend', `
      <div class="col-12 col-md-4">
        <div class="d-flex align-items-center justify-content-between border rounded px-2 py-2">
          <div class="form-check form-switch m-0">
            <input class="form-check-input mes-check" type="checkbox" name="meses[]" value="${num}" id="mes_${num}" ${checked}>
            <label class="form-check-label" for="mes_${num}">${name}</label>
          </div>
          ${isSemestre ? `
            <select class="form-select form-select-sm w-auto mes-periodo" name="mes_periodo[${num}]" data-mes="${num}" ${checked ? '' : 'disabled'}>
              <option value="1" ${periodoActual === 1 ? 'selected' : ''}>Sem 1</option>
              <option value="2" ${periodoActual === 2 ? 'selected' : ''}>Sem 2</option>
            </select>
          ` : ``}
        </div>
      </div>
    `);
  }

  if (isSemestre) {
    qsa('.mes-check', container).forEach(chk => {
      chk.addEventListener('change', () => {
        const sel = qs(`.mes-periodo[data-mes="${chk.value}"]`, container);
        if (sel) sel.disabled = !chk.checked;
      });
    });
  }
}

function renderSelectDocentes(selectEl, allowEmpty = true) {
  const opts = [];
  if (allowEmpty) opts.push(`<option value="">Sin asignar</option>`);
  for (const d of state.docentes) {
    const label = `${d.apellidos} ${d.nombres}`.trim();
    opts.push(`<option value="${d.id_profesor}">${label}</option>`);
  }
  selectEl.innerHTML = opts.join('');
}

function renderSelectCursos(selectEl, allowEmpty = true) {
  const opts = [];
  if (allowEmpty) opts.push(`<option value="">Seleccionar</option>`);
  for (const c of state.cursos) {
    opts.push(`<option value="${c.id_curso}">${c.nombre}</option>`);
  }
  selectEl.innerHTML = opts.join('');
}

function renderCursosTabla() {
  const tbody = qs('#cursosTbody');
  if (!state.cursos.length) {
    tbody.innerHTML = `<tr><td colspan="4" class="text-center text-muted py-3">Aún no hay cursos.</td></tr>`;
    return;
  }
  tbody.innerHTML = state.cursos.map(c => {
    const jefe = c.profesor_jefe && c.profesor_jefe.trim() !== '' ? c.profesor_jefe : '<span class="text-muted">Sin asignar</span>';
    const asig = `${c.total_asignaturas || 0} (Obligatorias: ${c.obligatorias || 0})`;
    return `
      <tr>
        <td>${escapeHtml(c.nombre)}</td>
        <td>${jefe}</td>
        <td>${asig}</td>
        <td class="text-center">
          <div class="btn-group btn-group-sm" role="group">
            <button class="btn btn-outline-primary" type="button" data-action="edit-curso" data-id="${c.id_curso}"><i class="bi bi-pencil"></i></button>
            <button class="btn btn-outline-danger" type="button" data-action="del-curso" data-id="${c.id_curso}"><i class="bi bi-trash"></i></button>
          </div>
        </td>
      </tr>
    `;
  }).join('');
}

function escapeHtml(str) {
  return String(str || '').replace(/[&<>"']/g, s => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'}[s]));
}

async function refreshState() {
  const data = await fetchJson('asistente_configuracion_academica.php?action=state');
  state.config = data.config;
  state.meses = data.meses;
  state.mesesPeriodo = data.meses_periodo || {};
  qsa('[name="anio_academico"]').forEach(el => { el.value = data.config.anio || new Date().getFullYear(); });
  qsa('[name="tipo_periodo"]').forEach(el => { el.value = data.config.tipo_periodo || ''; });
  qsa('[name="fecha_inicio"]').forEach(el => { el.value = data.config.fecha_inicio || ''; });
  qsa('[name="fecha_fin"]').forEach(el => { el.value = data.config.fecha_fin || ''; });
  qs('#anioActualLabel').textContent = data.config.anio || '-';
  renderMeses();
  qs('#resumenFinal').textContent = `Cursos base: ${data.counts.cursos} · Asignaturas: ${data.counts.asignaturas} · Docentes: ${data.counts.profesores} · Estudiantes: ${data.counts.alumnos}`;
}

async function refreshCursosYDocentes() {
  const prevDocente = qs('#asigDocente')?.value || lsGet(STORAGE_KEYS.asigDocenteId) || '';
  const [courses, teachers, subjects] = await Promise.all([
    fetchJson('asistente_configuracion_academica.php?action=list_courses'),
    fetchJson('asistente_configuracion_academica.php?action=list_teachers'),
    fetchJson('asistente_configuracion_academica.php?action=list_subjects')
  ]);
  state.cursos = courses.data || [];
  state.docentes = teachers.data || [];
  state.asignaturas = subjects.data || [];

  renderCursosTabla();
  renderAsignaturasEditor();
  renderSelectDocentes(qs('#cursoJefe'), true);
  renderSelectDocentes(qs('#editCursoJefe'), true);
  renderSelectDocentes(qs('#asigDocente'), true);
  renderSelectCursos(qs('#cursoParaAsignaturas'), true);
  renderSelectCursos(qs('#asigCurso'), true);
  renderSelectCursos(qs('#asigCursosBulk'), false);
  renderSelectCursos(qs('#alumnoCurso'), true);
  restoreAsigDocenteSelection(prevDocente);
}

async function refreshInstitucion() {
  const data = await fetchJson('asistente_configuracion_academica.php?action=institucion_get');
  state.institucion = data.data || {};
  const form = qs('#formStep1Institucion');
  for (const [k, v] of Object.entries(state.institucion || {})) {
    const el = qs(`[name="${k}"]`, form);
    if (el) el.value = v ?? '';
  }
  const logoUrl = String(state.institucion?.logo_url || '').trim();
  const safeHref = (() => {
    if (!logoUrl) return '';
    if (/^https?:\/\//i.test(logoUrl)) return logoUrl;
    if (/^[a-zA-Z][a-zA-Z0-9+.-]*:/.test(logoUrl)) return '';
    try { return new URL(logoUrl, window.location.href).toString(); } catch (e) { return ''; }
  })();
  const link = qs('#institucionLogoUrlActual');
  if (link) {
    if (logoUrl && safeHref) {
      link.textContent = logoUrl;
      link.href = safeHref;
      link.classList.remove('text-muted');
    } else {
      link.textContent = '-';
      link.href = '#';
      link.classList.add('text-muted');
    }
  }
  const img = qs('#institucionLogoPreview');
  if (img) {
    if (logoUrl && safeHref) {
      img.src = safeHref;
      img.classList.remove('d-none');
    } else {
      img.src = '';
      img.classList.add('d-none');
    }
  }
}

async function saveInstitucion() {
  const form = qs('#formStep1Institucion');
  const fd = new FormData(form);
  const nombre = String(fd.get('nombre') || '').trim();
  if (!nombre) throw new Error('El nombre institucional es obligatorio');
  await fetchJson('asistente_configuracion_academica.php?action=institucion_save', { method: 'POST', body: fd });
  await refreshInstitucion();
}

async function saveStep2Anio() {
  const form = qs('#formStep2Anio');
  const fd = new FormData(form);
  const anio = parseInt(String(fd.get('anio_academico') || ''), 10);
  if (!anio || anio < 2000 || anio > 2100) {
    throw new Error('Debe ingresar un año académico válido');
  }
  const res = await fetch('actualizar_configuracion.php', { method: 'POST', body: fd });
  const data = await res.json().catch(() => null);
  if (!data || data.success !== true) {
    throw new Error((data && data.message) ? data.message : 'No se pudo guardar el año académico');
  }
  await refreshState();
}

async function saveStep3Periodos() {
  const form = qs('#formStep3Periodos');
  const fd = new FormData(form);
  const meses = fd.getAll('meses[]');
  if (!meses || meses.length === 0) {
    throw new Error('Debe activar al menos un mes/período');
  }
  const res = await fetch('actualizar_configuracion.php', { method: 'POST', body: fd });
  const data = await res.json().catch(() => null);
  if (!data || data.success !== true) {
    throw new Error((data && data.message) ? data.message : 'No se pudo guardar la configuración de períodos');
  }
  await refreshState();
}

async function refreshDiagnostico() {
  const data = await fetchJson('asistente_configuracion_academica.php?action=diagnostics');
  state.diagnostico = data.data || null;
  applyWizardStatus();
}

function getDiagCheck(key) {
  const checks = state.diagnostico?.checks || [];
  return checks.find(c => c.key === key) || null;
}

function computeStepStatuses() {
  const statuses = {};
  const instOk = !!(state.institucion && String(state.institucion.nombre || '').trim() !== '');
  statuses[1] = { completed: instOk, status: instOk ? 'ok' : 'error' };

  const anioOk = !!(state.config && state.config.anio);
  statuses[2] = { completed: anioOk, status: anioOk ? 'ok' : 'error' };

  const mesesActivos = Object.values(state.meses || {}).filter(v => parseInt(v, 10) === 1).length;
  const periodosOk = mesesActivos > 0;
  statuses[3] = { completed: periodosOk, status: periodosOk ? 'ok' : 'error' };

  const cursosOk = (state.cursos || []).length > 0;
  statuses[4] = { completed: cursosOk, status: cursosOk ? 'ok' : 'error' };

  const seccionesCheck = getDiagCheck('secciones_anio');
  const seccionesOk = seccionesCheck && seccionesCheck.estado === 'correcto';
  statuses[5] = { completed: !!seccionesOk, status: seccionesOk ? 'ok' : 'error' };

  const asigOk = (state.asignaturas || []).length > 0;
  statuses[6] = { completed: asigOk, status: asigOk ? 'ok' : 'error' };

  const asigDepto = getDiagCheck('asignaturas_depto');
  const deptosCount = state.diagnostico?.summary?.departamentos ?? 0;
  const deptOk = deptosCount > 0 && asigDepto && asigDepto.estado === 'correcto';
  statuses[7] = { completed: !!deptOk, status: deptosCount <= 0 ? 'error' : (deptOk ? 'ok' : 'warn') };

  const malla = getDiagCheck('malla_activa');
  const mallaOk = malla && malla.estado === 'correcto';
  statuses[8] = { completed: !!mallaOk, status: mallaOk ? 'ok' : 'error' };

  const mat = getDiagCheck('matriculas');
  const matOk = mat && mat.estado === 'correcto';
  statuses[9] = { completed: !!matOk, status: matOk ? 'ok' : 'warn' };

  const docentes = getDiagCheck('docentes_asignados');
  const docOk = docentes && docentes.estado === 'correcto';
  statuses[10] = { completed: !!docOk, status: docOk ? 'ok' : 'warn' };

  const jefe = getDiagCheck('docente_jefe');
  const jefeOk = jefe && jefe.estado === 'correcto';
  statuses[11] = { completed: !!jefeOk, status: jefeOk ? 'ok' : 'warn' };

  const ind = getDiagCheck('indicadores_depto');
  const indOk = ind && ind.estado === 'correcto';
  statuses[12] = { completed: !!indOk, status: indOk ? 'ok' : 'warn' };

  return statuses;
}

function computeAllowedMaxStep(stepStatuses) {
  let max = 1;
  if (stepStatuses[1]?.completed) max = 2;
  if (max === 2 && stepStatuses[2]?.completed) max = 3;
  if (max === 3 && stepStatuses[3]?.completed) max = 4;
  if (max === 4 && stepStatuses[4]?.completed) max = 5;
  if (max === 5 && stepStatuses[5]?.completed) max = 6;
  if (max === 6 && stepStatuses[6]?.completed) max = 7;
  if (max === 7 && stepStatuses[7]?.completed) max = 8;
  if (max === 8 && stepStatuses[8]?.completed) max = 12;
  return Math.min(max, TOTAL_STEPS);
}

function applyWizardStatus() {
  const statuses = computeStepStatuses();
  state.allowedMaxStep = computeAllowedMaxStep(statuses);
  renderWizardNav(statuses);
}

async function refreshSecciones() {
  const data = await fetchJson('asistente_configuracion_academica.php?action=secciones_list');
  state.secciones = data.data || [];
  renderSeccionesTabla();
}

function renderSeccionesTabla() {
  const tbody = qs('#seccionesTbody');
  if (!state.secciones.length) {
    tbody.innerHTML = `<tr><td colspan="4" class="text-center text-muted py-3">Aún no hay secciones del año.</td></tr>`;
    return;
  }
  tbody.innerHTML = state.secciones.map(s => {
    const label = (s.nombre_visible && String(s.nombre_visible).trim() !== '') ? s.nombre_visible : s.curso_base;
    return `
      <tr>
        <td>${escapeHtml(s.curso_base)}</td>
        <td><input class="form-control form-control-sm" type="text" data-seccion-field="nombre" data-id="${s.id_curso_anio}" value="${escapeHtml(label)}"></td>
        <td>
          <select class="form-select form-select-sm" data-seccion-field="estado" data-id="${s.id_curso_anio}">
            <option value="1" ${parseInt(s.estado, 10) === 1 ? 'selected' : ''}>Activa</option>
            <option value="0" ${parseInt(s.estado, 10) === 0 ? 'selected' : ''}>Inactiva</option>
          </select>
        </td>
        <td class="text-center">
          <button class="btn btn-sm btn-outline-primary" type="button" data-action="seccion-save" data-id="${s.id_curso_anio}"><i class="bi bi-save"></i></button>
        </td>
      </tr>
    `;
  }).join('');
}

async function guardarSeccion(id) {
  const nombre = qs(`[data-seccion-field="nombre"][data-id="${id}"]`)?.value || '';
  const estado = qs(`[data-seccion-field="estado"][data-id="${id}"]`)?.value || '1';
  const fd = new FormData();
  fd.append('id_curso_anio', id);
  fd.append('nombre_visible', nombre);
  fd.append('estado', estado);
  await fetchJson('asistente_configuracion_academica.php?action=seccion_update', { method: 'POST', body: fd });
  await refreshSecciones();
}

async function refreshDepartamentos() {
  const [deptos, asigs] = await Promise.all([
    fetchJson('asistente_configuracion_academica.php?action=departamentos_list'),
    fetchJson('asistente_configuracion_academica.php?action=asignaturas_depto_list')
  ]);
  state.departamentos = deptos.data || [];
  state.asignaturasDepto = asigs.data || [];
  renderDepartamentos();
  renderAsignaturasDepto();
}

function renderIndicDeptoSelect() {
  const sel = qs('#indicDeptoSelect');
  if (!sel) return;
  const opts = ['<option value="">Seleccionar</option>'].concat(state.departamentos.map(d => `<option value="${d.id}">${escapeHtml(d.nombre)}</option>`));
  sel.innerHTML = opts.join('');
}

async function refreshIndicadores() {
  const data = await fetchJson('asistente_configuracion_academica.php?action=indicadores_list');
  state.indicadores = data.data || [];
}

async function cargarIndicadoresDepto() {
  const deptoId = qs('#indicDeptoSelect')?.value || '';
  const tbody = qs('#indicDeptoTbody');
  if (!deptoId) {
    if (tbody) tbody.innerHTML = `<tr><td colspan="3" class="text-center text-muted py-3">Seleccione un departamento.</td></tr>`;
    state.indicadoresDepto = null;
    return;
  }
  const data = await fetchJson(`asistente_configuracion_academica.php?action=depto_indicadores_get&departamento_id=${encodeURIComponent(deptoId)}`);
  state.indicadoresDepto = data.data || [];
  renderIndicadoresDepto();
}

function renderIndicadoresDepto() {
  const tbody = qs('#indicDeptoTbody');
  if (!tbody) return;
  const deptoId = qs('#indicDeptoSelect')?.value || '';
  if (!deptoId) {
    tbody.innerHTML = `<tr><td colspan="3" class="text-center text-muted py-3">Seleccione un departamento.</td></tr>`;
    return;
  }
  if (!state.indicadores.length) {
    tbody.innerHTML = `<tr><td colspan="3" class="text-center text-muted py-3">No hay indicadores creados.</td></tr>`;
    return;
  }
  const map = new Map((state.indicadoresDepto || []).map(x => [String(x.indicador_id), x]));
  tbody.innerHTML = state.indicadores.map(i => {
    const conf = map.get(String(i.id)) || null;
    const activo = conf ? (parseInt(conf.activo, 10) === 1) : false;
    const orden = conf ? parseInt(conf.orden_visual, 10) : 0;
    return `
      <tr data-indicador="${i.id}">
        <td>${escapeHtml(i.descripcion || `#${i.id}`)}</td>
        <td class="text-center">
          <input type="checkbox" class="form-check-input indic-activo" ${activo ? 'checked' : ''}>
        </td>
        <td class="text-center">
          <input type="number" class="form-control form-control-sm indic-orden" value="${isNaN(orden) ? 0 : orden}" min="0">
        </td>
      </tr>
    `;
  }).join('');
}

async function guardarIndicadoresDepto() {
  const deptoId = qs('#indicDeptoSelect')?.value || '';
  if (!deptoId) throw new Error('Seleccione un departamento');
  const rows = qsa('#indicDeptoTbody tr[data-indicador]');
  const items = rows.map(tr => {
    const indicadorId = parseInt(tr.dataset.indicador, 10);
    const activo = !!qs('.indic-activo', tr)?.checked;
    const ordenVisual = parseInt(qs('.indic-orden', tr)?.value || '0', 10);
    return { indicador_id: indicadorId, activo: activo ? 1 : 0, orden_visual: isNaN(ordenVisual) ? 0 : ordenVisual };
  }).filter(x => x.indicador_id > 0 && x.activo === 1);
  const fd = new FormData();
  fd.append('departamento_id', deptoId);
  fd.append('items', JSON.stringify(items));
  await fetchJson('asistente_configuracion_academica.php?action=depto_indicadores_save', { method: 'POST', body: fd });
  await refreshDiagnostico();
  await cargarIndicadoresDepto();
}

function renderDepartamentos() {
  const tbody = qs('#deptosTbody');
  if (!state.departamentos.length) {
    tbody.innerHTML = `<tr><td colspan="3" class="text-center text-muted py-3">Aún no hay departamentos.</td></tr>`;
    return;
  }
  tbody.innerHTML = state.departamentos.map(d => `
    <tr>
      <td>${escapeHtml(d.nombre)}</td>
      <td>${escapeHtml(d.descripcion || '')}</td>
      <td>${parseInt(d.estado, 10) === 1 ? '<span class="badge bg-success">Activo</span>' : '<span class="badge bg-secondary">Inactivo</span>'}</td>
    </tr>
  `).join('');
}

function renderAsignaturasDepto() {
  const tbody = qs('#asigDeptoTbody');
  const options = ['<option value="">Sin asignar</option>'].concat(state.departamentos.map(d => `<option value="${d.id}">${escapeHtml(d.nombre)}</option>`)).join('');
  const bulkSel = qs('#asigDeptoBulkSelect');
  if (bulkSel) {
    const bulkOpts = ['<option value="">Seleccionar</option>'].concat(state.departamentos.map(d => `<option value="${d.id}">${escapeHtml(d.nombre)}</option>`));
    bulkSel.innerHTML = bulkOpts.join('');
  }
  if (!state.asignaturasDepto.length) {
    tbody.innerHTML = `<tr><td colspan="3" class="text-center text-muted py-3">No hay asignaturas.</td></tr>`;
    return;
  }
  tbody.innerHTML = state.asignaturasDepto.map(a => `
    <tr>
      <td>${escapeHtml(a.nombre)}</td>
      <td>
        <select class="form-select form-select-sm" data-asig-depto="${a.id_asignatura}">
          ${options.replace(`value="${a.departamento_id}"`, `value="${a.departamento_id}" selected`)}
        </select>
      </td>
      <td class="text-center">
        <button class="btn btn-sm btn-outline-primary" type="button" data-action="asig-depto-save" data-id="${a.id_asignatura}"><i class="bi bi-save"></i></button>
      </td>
    </tr>
  `).join('');
}

function renderAsignaturasEditor() {
  const tbody = qs('#asignaturasEditTbody');
  if (!tbody) return;
  if (!state.asignaturas.length) {
    tbody.innerHTML = `<tr><td colspan="2" class="text-center text-muted py-3">No hay asignaturas.</td></tr>`;
    return;
  }
  tbody.innerHTML = state.asignaturas.map(a => `
    <tr>
      <td>
        <input class="form-control form-control-sm" type="text" data-asig-name="${a.id_asignatura}" value="${escapeHtml(a.nombre)}">
      </td>
      <td class="text-center">
        <button class="btn btn-sm btn-outline-primary" type="button" data-action="asig-name-save" data-id="${a.id_asignatura}"><i class="bi bi-save"></i></button>
      </td>
    </tr>
  `).join('');
}

async function guardarAsignaturaNombre(idAsignatura) {
  const input = qs(`[data-asig-name="${idAsignatura}"]`);
  const nombre = input ? input.value.trim() : '';
  if (!nombre) throw new Error('Debe ingresar el nombre de la asignatura');
  const fd = new FormData();
  fd.append('id_asignatura', idAsignatura);
  fd.append('nombre', nombre);
  await fetchJson('asistente_configuracion_academica.php?action=asignatura_update_name', { method: 'POST', body: fd });
  await refreshCursosYDocentes();
  await refreshDepartamentos();
}

async function crearDepartamento() {
  const nombre = qs('#deptoNombre').value.trim();
  const descripcion = qs('#deptoDescripcion').value.trim();
  if (!nombre) throw new Error('Ingrese un nombre de departamento');
  const fd = new FormData();
  fd.append('nombre', nombre);
  fd.append('descripcion', descripcion);
  await fetchJson('asistente_configuracion_academica.php?action=departamentos_create', { method: 'POST', body: fd });
  qs('#deptoNombre').value = '';
  qs('#deptoDescripcion').value = '';
  await refreshDepartamentos();
  await refreshDiagnostico();
}

async function guardarAsignaturaDepto(idAsignatura) {
  const sel = qs(`[data-asig-depto="${idAsignatura}"]`);
  const fd = new FormData();
  fd.append('id_asignatura', idAsignatura);
  fd.append('departamento_id', sel ? sel.value : '');
  await fetchJson('asistente_configuracion_academica.php?action=asignatura_set_depto', { method: 'POST', body: fd });
  await refreshDepartamentos();
  await refreshDiagnostico();
}

async function guardarAsignaturasDeptoMasivo(deptoIdOrEmpty) {
  const fd = new FormData();
  fd.append('departamento_id', deptoIdOrEmpty);
  const data = await fetchJson('asistente_configuracion_academica.php?action=asignaturas_set_depto_bulk', { method: 'POST', body: fd });
  await refreshDepartamentos();
  await refreshDiagnostico();
  return data.actualizadas || 0;
}

async function generarMalla() {
  await fetchJson('asistente_configuracion_academica.php?action=malla_generate', { method: 'POST' });
  await refreshDiagnostico();
  const cursoId = qs('#mallaCursoSelect').value;
  if (cursoId) await cargarMalla(cursoId);
}

async function cargarMalla(idCurso) {
  const data = await fetchJson(`asistente_configuracion_academica.php?action=malla_course_detail&id_curso=${encodeURIComponent(idCurso)}`);
  state.mallaItems = data.data || [];
  renderMalla();
}

function renderMalla() {
  const wrap = qs('#mallaContainer');
  if (!state.mallaItems.length) {
    wrap.innerHTML = `<div class="text-muted">Seleccione un curso para cargar su malla.</div>`;
    return;
  }
  wrap.innerHTML = `
    <div class="d-flex align-items-center justify-content-between gap-2 flex-wrap mb-2">
      <div class="input-group input-group-sm" style="max-width: 420px;">
        <span class="input-group-text"><i class="bi bi-search"></i></span>
        <input type="search" class="form-control" id="mallaFilter" placeholder="Buscar asignatura…">
      </div>
      <div class="text-muted small" id="mallaFilterCount"></div>
    </div>
    <div class="table-responsive">
      <table class="table table-sm table-bordered align-middle mb-0">
        <thead class="table-light">
          <tr>
            <th style="width: 110px;" class="text-center">Activa</th>
            <th>Asignatura</th>
            <th style="width: 140px;" class="text-center">Obligatoria</th>
          </tr>
        </thead>
        <tbody>
          ${state.mallaItems.map(a => `
            <tr>
              <td class="text-center">
                <input type="checkbox" class="form-check-input malla-activa" data-id="${a.id_asignatura}" ${a.activa ? 'checked' : ''}>
              </td>
              <td>${escapeHtml(a.nombre)}</td>
              <td class="text-center">
                <input type="checkbox" class="form-check-input malla-obligatoria" data-id="${a.id_asignatura}" ${a.obligatoria ? 'checked' : ''} ${a.activa ? '' : 'disabled'}>
              </td>
            </tr>
          `).join('')}
        </tbody>
      </table>
    </div>
  `;

  const filterEl = qs('#mallaFilter', wrap);
  const countEl = qs('#mallaFilterCount', wrap);
  const tbodyEl = qs('tbody', wrap);
  const applyFilter = () => {
    const q = (filterEl?.value || '').trim().toLowerCase();
    const rows = tbodyEl ? Array.from(tbodyEl.querySelectorAll('tr')) : [];
    let visible = 0;
    for (const tr of rows) {
      const nameTd = tr.children && tr.children[1] ? tr.children[1] : null;
      const txt = (nameTd ? nameTd.textContent : tr.textContent || '').toLowerCase();
      const show = q === '' || txt.includes(q);
      tr.style.display = show ? '' : 'none';
      if (show) visible++;
    }
    if (countEl) countEl.textContent = rows.length ? `Mostrando ${visible} de ${rows.length}` : '';
  };
  if (filterEl) {
    filterEl.addEventListener('input', applyFilter);
    filterEl.addEventListener('keydown', (e) => { if (e.key === 'Escape') { filterEl.value = ''; applyFilter(); filterEl.blur(); } });
  }
  applyFilter();

  qsa('.malla-activa', wrap).forEach(chk => {
    chk.addEventListener('change', () => {
      const id = chk.dataset.id;
      const ob = qs(`.malla-obligatoria[data-id="${id}"]`, wrap);
      if (ob) ob.disabled = !chk.checked;
    });
  });
}

async function guardarMalla() {
  const cursoId = qs('#mallaCursoSelect').value;
  if (!cursoId) throw new Error('Seleccione un curso');
  const items = state.mallaItems.map(a => {
    const activa = !!qs(`.malla-activa[data-id="${a.id_asignatura}"]`)?.checked;
    const obligatoria = !!qs(`.malla-obligatoria[data-id="${a.id_asignatura}"]`)?.checked;
    return { id_asignatura: a.id_asignatura, activa, obligatoria };
  });
  const fd = new FormData();
  fd.append('id_curso', cursoId);
  fd.append('malla', JSON.stringify(items));
  await fetchJson('asistente_configuracion_academica.php?action=malla_save', { method: 'POST', body: fd });
  await refreshDiagnostico();
  await cargarMalla(cursoId);
}

async function refreshJefes() {
  const data = await fetchJson('asistente_configuracion_academica.php?action=secciones_list');
  const secciones = data.data || [];
  const tbody = qs('#jefesTbody');
  if (!secciones.length) {
    tbody.innerHTML = `<tr><td colspan="3" class="text-center text-muted py-3">No hay secciones para el año.</td></tr>`;
    return;
  }
  const opts = ['<option value="">Sin asignar</option>'].concat(state.docentes.map(d => `<option value="${d.id_profesor}">${escapeHtml(`${d.apellidos} ${d.nombres}`.trim())}</option>`)).join('');
  tbody.innerHTML = secciones.map(s => {
    const label = (s.nombre_visible && String(s.nombre_visible).trim() !== '') ? s.nombre_visible : s.curso_base;
    const selected = s.id_profesor_jefe ? String(s.id_profesor_jefe) : '';
    const selectHtml = opts.replace(`value="${selected}"`, `value="${selected}" selected`);
    return `
      <tr>
        <td>${escapeHtml(label)}</td>
        <td>
          <select class="form-select form-select-sm" data-jefe="${s.id_curso_anio}">
            ${selectHtml}
          </select>
        </td>
        <td class="text-center">
          <button class="btn btn-sm btn-outline-primary" type="button" data-action="jefe-save" data-id="${s.id_curso_anio}"><i class="bi bi-save"></i></button>
        </td>
      </tr>
    `;
  }).join('');
}

async function guardarJefe(idCursoAnio) {
  const sel = qs(`[data-jefe="${idCursoAnio}"]`);
  const fd = new FormData();
  fd.append('id_curso_anio', idCursoAnio);
  fd.append('id_profesor_jefe', sel ? sel.value : '');
  await fetchJson('asistente_configuracion_academica.php?action=seccion_jefe_update', { method: 'POST', body: fd });
  await refreshJefes();
  await refreshDiagnostico();
}

function onStepEnter(step) {
  if (step === 5) refreshSecciones().catch(() => {});
  if (step === 7) refreshDepartamentos().catch(() => {});
  if (step === 8) {
    renderSelectCursos(qs('#mallaCursoSelect'), true);
    const cursoId = qs('#mallaCursoSelect').value;
    if (cursoId) cargarMalla(cursoId).catch(() => {});
  }
  if (step === 11) refreshJefes().catch(() => {});
  if (step === 12) {
    Promise.resolve()
      .then(() => refreshDepartamentos())
      .then(() => refreshIndicadores())
      .then(() => {
        renderIndicDeptoSelect();
        const tbody = qs('#indicDeptoTbody');
        if (tbody) tbody.innerHTML = `<tr><td colspan="3" class="text-center text-muted py-3">Seleccione un departamento.</td></tr>`;
        state.indicadoresDepto = null;
      })
      .catch(() => {});
  }
}

async function crearCurso() {
  const nombre = qs('#cursoNombre').value.trim();
  if (!nombre) throw new Error('Debe ingresar el nombre del curso');
  const idJefe = qs('#cursoJefe').value;
  const fd = new FormData();
  fd.append('nombre', nombre);
  fd.append('asignaturas', JSON.stringify([]));
  if (idJefe) fd.append('id_profesor_jefe', idJefe);
  const data = await fetchJson('guardar_curso.php', { method: 'POST', body: fd });
  await refreshCursosYDocentes();
  qs('#cursoNombre').value = '';
  qs('#cursoJefe').value = '';
  return data;
}

async function eliminarCurso(id) {
  const res = await Swal.fire({
    title: 'Eliminar curso',
    text: 'Esta acción no se puede deshacer.',
    icon: 'warning',
    showCancelButton: true,
    confirmButtonText: 'Eliminar',
    cancelButtonText: 'Cancelar'
  });
  if (!res.isConfirmed) return;
  const fd = new FormData();
  fd.append('id_curso', id);
  await fetchJson('eliminar_curso.php', { method: 'POST', body: fd });
  await refreshCursosYDocentes();
}

function openEditarCurso(id) {
  const c = state.cursos.find(x => String(x.id_curso) === String(id));
  if (!c) return;
  qs('#editCursoId').value = c.id_curso;
  qs('#editCursoNombre').value = c.nombre;
  qs('#editCursoJefe').value = c.id_profesor_jefe || '';
  new bootstrap.Modal(qs('#modalEditarCurso')).show();
}

async function guardarEdicionCurso() {
  const id = qs('#editCursoId').value;
  const nombre = qs('#editCursoNombre').value.trim();
  if (!id || !nombre) throw new Error('Datos incompletos');
  const fd = new FormData();
  fd.append('curso_id', id);
  fd.append('nombre', nombre);
  fd.append('id_profesor_jefe', qs('#editCursoJefe').value || '');
  await fetchJson('actualizar_curso.php', { method: 'POST', body: fd });
  await refreshCursosYDocentes();
  bootstrap.Modal.getInstance(qs('#modalEditarCurso')).hide();
}

async function crearAsignatura() {
  const nombre = qs('#asignaturaNombre').value.trim();
  if (!nombre) throw new Error('Debe ingresar el nombre de la asignatura');
  const fd = new FormData();
  fd.append('nombre', nombre);
  await fetchJson('guardar_asignatura.php', { method: 'POST', body: fd });
  qs('#asignaturaNombre').value = '';
  await refreshCursosYDocentes();
}

async function cargarAsignaturasCurso() {
  const idCurso = qs('#cursoParaAsignaturas').value;
  if (!idCurso) {
    qs('#asignaturasCursoContainer').innerHTML = '';
    state.currentCourseDetail = null;
    return;
  }
  const data = await fetchJson(`asistente_configuracion_academica.php?action=course_detail&id_curso=${encodeURIComponent(idCurso)}`);
  state.currentCourseDetail = data;
  const items = data.asignaturas || [];
  qs('#asignaturasCursoContainer').innerHTML = `
    <div class="d-flex align-items-center justify-content-between gap-2 flex-wrap mb-2">
      <div class="input-group input-group-sm" style="max-width: 420px;">
        <span class="input-group-text"><i class="bi bi-search"></i></span>
        <input type="search" class="form-control" id="asigCursoFilter" placeholder="Buscar asignatura…">
      </div>
      <div class="text-muted small" id="asigCursoFilterCount"></div>
    </div>
    <div class="table-responsive">
      <table class="table table-bordered align-middle mb-0">
        <thead class="table-light">
          <tr>
            <th style="width: 52px;"></th>
            <th>Asignatura</th>
            <th style="width: 160px;">Tipo</th>
          </tr>
        </thead>
        <tbody>
          ${items.map(a => `
            <tr>
              <td class="text-center">
                <input type="checkbox" class="form-check-input asig-check" data-id="${a.id_asignatura}" ${a.asignada ? 'checked' : ''}>
              </td>
              <td>${escapeHtml(a.nombre)}</td>
              <td>
                <select class="form-select form-select-sm asig-tipo" data-id="${a.id_asignatura}" ${a.asignada ? '' : 'disabled'}>
                  <option value="1" ${a.obligatoria ? 'selected' : ''}>Obligatoria</option>
                  <option value="0" ${!a.obligatoria ? 'selected' : ''}>Optativa</option>
                </select>
              </td>
            </tr>
          `).join('')}
        </tbody>
      </table>
    </div>
  `;

  const filterEl = qs('#asigCursoFilter', qs('#asignaturasCursoContainer'));
  const countEl = qs('#asigCursoFilterCount', qs('#asignaturasCursoContainer'));
  const tbodyEl = qs('tbody', qs('#asignaturasCursoContainer'));
  const applyFilter = () => {
    const q = (filterEl?.value || '').trim().toLowerCase();
    const rows = tbodyEl ? Array.from(tbodyEl.querySelectorAll('tr')) : [];
    let visible = 0;
    for (const tr of rows) {
      const nameTd = tr.children && tr.children[1] ? tr.children[1] : null;
      const txt = (nameTd ? nameTd.textContent : tr.textContent || '').toLowerCase();
      const show = q === '' || txt.includes(q);
      tr.style.display = show ? '' : 'none';
      if (show) visible++;
    }
    if (countEl) countEl.textContent = rows.length ? `Mostrando ${visible} de ${rows.length}` : '';
  };
  if (filterEl) {
    filterEl.addEventListener('input', applyFilter);
    filterEl.addEventListener('keydown', (e) => { if (e.key === 'Escape') { filterEl.value = ''; applyFilter(); filterEl.blur(); } });
  }
  applyFilter();

  qsa('.asig-check', qs('#asignaturasCursoContainer')).forEach(chk => {
    chk.addEventListener('change', () => {
      const sel = qs(`.asig-tipo[data-id="${chk.dataset.id}"]`, qs('#asignaturasCursoContainer'));
      if (sel) sel.disabled = !chk.checked;
    });
  });
}

async function guardarAsignaturasCurso() {
  const detail = state.currentCourseDetail;
  if (!detail || !detail.curso) throw new Error('Seleccione un curso');
  const cursoId = detail.curso.id_curso;
  const cursoNombre = detail.curso.nombre;
  const seleccionadas = qsa('.asig-check', qs('#asignaturasCursoContainer')).filter(x => x.checked).map(chk => {
    const tipo = qs(`.asig-tipo[data-id="${chk.dataset.id}"]`, qs('#asignaturasCursoContainer'));
    const obligatoria = tipo ? (tipo.value === '1') : true;
    return { id: parseInt(chk.dataset.id, 10), obligatoria };
  });
  const fd = new FormData();
  fd.append('curso_id', cursoId);
  fd.append('nombre', cursoNombre);
  fd.append('asignaturas', JSON.stringify(seleccionadas));
  await fetchJson('actualizar_curso.php', { method: 'POST', body: fd });
  await refreshCursosYDocentes();
  await cargarAsignaturasCurso();
}

async function crearDocente() {
  const rutInput = qs('#docenteRut');
  const rutRaw = rutInput ? rutInput.value.trim() : '';
  const rutNorm = normalizeRut(rutRaw);
  const rut = formatRut(rutRaw);
  if (rutInput) rutInput.value = rut;
  const nombres = qs('#docenteNombres').value.trim();
  const apellidos = qs('#docenteApellidos').value.trim();
  const genero = qs('#docenteGenero').value;
  const email = qs('#docenteEmail').value.trim();
  const passwordEl = qs('#docentePassword');
  if (passwordEl) passwordEl.value = rutNorm;
  const password = rutNorm;
  if (!rutNorm || !nombres || !apellidos || !genero || !email) throw new Error('Complete todos los campos del docente');
  const fd = new FormData();
  fd.append('rut', rut);
  fd.append('nombres', nombres);
  fd.append('apellidos', apellidos);
  fd.append('genero', genero);
  fd.append('email', email);
  fd.append('password', password);
  await fetchJson('guardar_profesor.php', { method: 'POST', body: fd });
  qs('#docenteRut').value = '';
  qs('#docenteNombres').value = '';
  qs('#docenteApellidos').value = '';
  qs('#docenteGenero').value = '';
  qs('#docenteEmail').value = '';
  qs('#docentePassword').value = '';
  await refreshCursosYDocentes();
}

async function cargarAsignaturasDocente() {
  const cursoId = qs('#asigCurso').value;
  const profesorId = qs('#asigDocente').value;
  if (!cursoId || !profesorId) throw new Error('Seleccione docente y curso');
  const fd = new URLSearchParams();
  fd.set('curso_id', cursoId);
  fd.set('profesor_id', profesorId);
  const res = await fetch('obtener_asignaturas_profesor.php', {
    method: 'POST',
    headers: {
      'Content-Type': 'application/x-www-form-urlencoded',
      'X-Requested-With': 'XMLHttpRequest',
      'Accept': 'application/json'
    },
    body: fd.toString()
  });
  const data = await res.json().catch(() => null);
  if (!data || data.success === false) throw new Error((data && (data.error || data.message)) ? (data.error || data.message) : 'No se pudo cargar asignaturas');
  const items = data.data || [];
  if (!items.length) {
    qs('#asignaturasDocenteContainer').innerHTML = `
      <div class="alert alert-info mb-0">
        No hay asignaturas asociadas a este curso todavía. Primero configura las asignaturas del curso (Paso 6) y luego vuelve a cargar.
      </div>
    `;
    return;
  }
  qs('#asignaturasDocenteContainer').innerHTML = `
    <div class="d-flex align-items-center justify-content-between gap-2 flex-wrap mb-2">
      <div class="input-group input-group-sm" style="max-width: 420px;">
        <span class="input-group-text"><i class="bi bi-search"></i></span>
        <input type="search" class="form-control" id="asigDocenteFilter" placeholder="Buscar asignatura…">
      </div>
      <div class="text-muted small" id="asigDocenteFilterCount"></div>
    </div>
    <div class="table-responsive">
      <table class="table table-bordered align-middle mb-0">
        <thead class="table-light">
          <tr>
            <th style="width: 52px;"></th>
            <th>Asignatura</th>
          </tr>
        </thead>
        <tbody>
          ${items.map(a => `
            <tr>
              <td class="text-center">
                <input type="checkbox" class="form-check-input docente-asig-check" value="${a.id_asignatura}" ${a.asignada ? 'checked' : ''}>
              </td>
              <td>${escapeHtml(a.nombre)}</td>
            </tr>
          `).join('')}
        </tbody>
      </table>
    </div>
  `;

  const filterEl = qs('#asigDocenteFilter', qs('#asignaturasDocenteContainer'));
  const countEl = qs('#asigDocenteFilterCount', qs('#asignaturasDocenteContainer'));
  const tbodyEl = qs('tbody', qs('#asignaturasDocenteContainer'));
  const applyFilter = () => {
    const q = (filterEl?.value || '').trim().toLowerCase();
    const rows = tbodyEl ? Array.from(tbodyEl.querySelectorAll('tr')) : [];
    let visible = 0;
    for (const tr of rows) {
      const nameTd = tr.children && tr.children[1] ? tr.children[1] : null;
      const txt = (nameTd ? nameTd.textContent : tr.textContent || '').toLowerCase();
      const show = q === '' || txt.includes(q);
      tr.style.display = show ? '' : 'none';
      if (show) visible++;
    }
    if (countEl) countEl.textContent = rows.length ? `Mostrando ${visible} de ${rows.length}` : '';
  };
  if (filterEl) {
    filterEl.addEventListener('input', applyFilter);
    filterEl.addEventListener('keydown', (e) => { if (e.key === 'Escape') { filterEl.value = ''; applyFilter(); filterEl.blur(); } });
  }
  applyFilter();
}

async function guardarAsignacionDocente() {
  const cursoId = qs('#asigCurso').value;
  const profesorId = qs('#asigDocente').value;
  if (!cursoId || !profesorId) throw new Error('Seleccione docente y curso');
  const asignaturas = qsa('.docente-asig-check', qs('#asignaturasDocenteContainer')).filter(x => x.checked).map(x => x.value);
  const fd = new FormData();
  fd.append('id_profesor', profesorId);
  fd.append('id_curso', cursoId);
  for (const a of asignaturas) fd.append('asignaturas[]', a);
  await fetchJson('guardar_asignacion_profesor.php', { method: 'POST', body: fd });
  await refreshCursosYDocentes();
}

async function crearAlumno() {
  const rut = qs('#alumnoRut').value.trim();
  const nombres = qs('#alumnoNombres').value.trim();
  const apellidos = qs('#alumnoApellidos').value.trim();
  const curso = qs('#alumnoCurso').value;
  if (!rut || !nombres || !apellidos || !curso) throw new Error('Complete los campos del estudiante');
  const fd = new FormData();
  fd.append('rut', rut);
  fd.append('nombres', nombres);
  fd.append('apellidos', apellidos);
  fd.append('curso', curso);
  await fetchJson('guardar_estudiante.php', { method: 'POST', body: fd });
  qs('#alumnoRut').value = '';
  qs('#alumnoNombres').value = '';
  qs('#alumnoApellidos').value = '';
  qs('#alumnoCurso').value = '';
  await refreshState();
}

async function previsualizarCarga() {
  const input = qs('#archivoCarga');
  if (!input.files || !input.files[0]) throw new Error('Seleccione un archivo');
  const fd = new FormData();
  fd.append('archivo', input.files[0]);
  const data = await fetchJson('asistente_configuracion_academica.php?action=upload_preview', { method: 'POST', body: fd });
  const tbody = qs('#previewCargaTbody');
  tbody.innerHTML = (data.preview || []).map(r => {
    const ap = r.apoderado || {};
    const apLabel = [ap.nombres, ap.apellidos].filter(Boolean).join(' ').trim() || '-';
    return `<tr><td>${escapeHtml(r.rut)}</td><td>${escapeHtml(r.nombres + ' ' + r.apellidos)}</td><td>${escapeHtml(r.curso)}</td><td>${escapeHtml(apLabel)}</td></tr>`;
  }).join('');
  qs('#previewCargaInfo').textContent = `Registros listos para aplicar: ${data.total}`;
  const errEl = qs('#previewCargaErrores');
  if (data.errores && data.errores.length) {
    errEl.classList.remove('d-none');
    errEl.textContent = data.errores.join(' · ');
  } else {
    errEl.classList.add('d-none');
    errEl.textContent = '';
  }
  qs('#previewCargaWrap').classList.remove('d-none');
  qs('#btnAplicarCarga').disabled = false;
  state.uploadReady = true;
}

async function aplicarCarga() {
  if (!state.uploadReady) throw new Error('Debe previsualizar antes de aplicar');
  const res = await Swal.fire({
    title: 'Aplicar carga masiva',
    text: 'Se insertarán estudiantes y apoderados según la previsualización.',
    icon: 'question',
    showCancelButton: true,
    confirmButtonText: 'Aplicar',
    cancelButtonText: 'Cancelar'
  });
  if (!res.isConfirmed) return;
  const data = await fetchJson('asistente_configuracion_academica.php?action=upload_apply', { method: 'POST' });
  if (data.errores && data.errores.length) {
    await Swal.fire('Carga aplicada con observaciones', data.errores.slice(0, 3).join(' · '), 'warning');
  } else {
    await Swal.fire('Listo', `Estudiantes insertados: ${data.insertados}`, 'success');
  }
  qs('#btnAplicarCarga').disabled = true;
  state.uploadReady = false;
  await refreshState();
}

async function relBuscarAlumnos() {
  const q = (qs('#relAlumnoQuery')?.value || '').trim();
  const tbody = qs('#relAlumnosTbody');
  if (!tbody) return;
  tbody.innerHTML = `<tr><td colspan="4" class="text-center text-muted py-3">Buscando...</td></tr>`;
  const data = await fetchJson(`asistente_configuracion_academica.php?action=guardians_students_search&q=${encodeURIComponent(q)}`);
  const rows = data.data || [];
  if (!rows.length) {
    tbody.innerHTML = `<tr><td colspan="4" class="text-center text-muted py-3">Sin resultados.</td></tr>`;
    return;
  }
  tbody.innerHTML = rows.map(r => {
    const nombre = [r.nombres, r.apellidos].filter(Boolean).join(' ').trim();
    const curso = r.curso || '-';
    return `
      <tr>
        <td class="text-center">
          <button class="btn btn-sm btn-outline-primary" type="button" data-action="rel-alumno-select" data-id="${r.id_alumno}" data-label="${escapeHtml((r.rut || '') + ' · ' + nombre)}">Elegir</button>
        </td>
        <td>${escapeHtml(r.rut || '')}</td>
        <td>${escapeHtml(nombre)}</td>
        <td>${escapeHtml(curso)}</td>
      </tr>
    `;
  }).join('');
}

async function relBuscarApoderados() {
  const q = (qs('#relApQuery')?.value || '').trim();
  const tbody = qs('#relApTbody');
  if (!tbody) return;
  tbody.innerHTML = `<tr><td colspan="4" class="text-center text-muted py-3">Buscando...</td></tr>`;
  const data = await fetchJson(`asistente_configuracion_academica.php?action=guardians_apoderados_search&q=${encodeURIComponent(q)}`);
  const rows = data.data || [];
  if (!rows.length) {
    tbody.innerHTML = `<tr><td colspan="4" class="text-center text-muted py-3">Sin resultados.</td></tr>`;
    return;
  }
  tbody.innerHTML = rows.map(r => {
    const nombre = [r.nombres, r.apellidos].filter(Boolean).join(' ').trim();
    const rut = r.rut || '';
    const email = r.email || '';
    return `
      <tr>
        <td class="text-center">
          <button class="btn btn-sm btn-outline-primary" type="button" data-action="rel-ap-select" data-id="${r.id_apoderado}" data-label="${escapeHtml((rut || '') + ' · ' + nombre)}">Elegir</button>
        </td>
        <td>${escapeHtml(rut)}</td>
        <td>${escapeHtml(nombre)}</td>
        <td>${escapeHtml(email)}</td>
      </tr>
    `;
  }).join('');
}

function relSetAlumno(idAlumno, label) {
  state.relAlumnoId = parseInt(String(idAlumno || '0'), 10) || 0;
  state.relAlumnoLabel = String(label || '').trim();
  const lbl = qs('#relAlumnoSeleccionLabel');
  if (lbl) lbl.textContent = state.relAlumnoId ? `Estudiante: ${state.relAlumnoLabel}` : 'Ningún estudiante seleccionado';
  relLoadLinks().catch(() => {});
}

function relSetApoderado(idApoderado, label) {
  state.relApoderadoId = parseInt(String(idApoderado || '0'), 10) || 0;
  state.relApoderadoLabel = String(label || '').trim();
  const lbl = qs('#relApoderadoSeleccionLabel');
  if (lbl) lbl.textContent = state.relApoderadoId ? `Apoderado: ${state.relApoderadoLabel}` : 'Ningún apoderado seleccionado';
}

async function relLoadLinks() {
  const tbody = qs('#relLinksTbody');
  if (!tbody) return;
  if (!state.relAlumnoId) {
    tbody.innerHTML = `<tr><td colspan="4" class="text-center text-muted py-3">Selecciona un estudiante.</td></tr>`;
    return;
  }
  tbody.innerHTML = `<tr><td colspan="4" class="text-center text-muted py-3">Cargando...</td></tr>`;
  const data = await fetchJson(`asistente_configuracion_academica.php?action=guardians_links_get&id_alumno=${encodeURIComponent(String(state.relAlumnoId))}`);
  const rows = data.data || [];
  if (!rows.length) {
    tbody.innerHTML = `<tr><td colspan="4" class="text-center text-muted py-3">Sin asociaciones.</td></tr>`;
    return;
  }
  tbody.innerHTML = rows.map(r => {
    const nombre = [r.nombres, r.apellidos].filter(Boolean).join(' ').trim();
    const label = [r.rut, nombre].filter(Boolean).join(' · ').trim();
    const parentesco = r.parentesco || '-';
    const principal = String(r.principal || '0') === '1';
    const principalBadge = principal ? `<span class="badge text-bg-primary">Sí</span>` : `<span class="badge text-bg-light">No</span>`;
    return `
      <tr>
        <td>${escapeHtml(label)}</td>
        <td>${escapeHtml(parentesco)}</td>
        <td class="text-center">${principalBadge}</td>
        <td class="text-center">
          <div class="btn-group btn-group-sm" role="group">
            <button class="btn btn-outline-primary" type="button" data-action="rel-link-principal" data-id="${r.id_apoderado}" data-parentesco="${encodeURIComponent(String(r.parentesco || ''))}">Principal</button>
            <button class="btn btn-outline-danger" type="button" data-action="rel-link-del" data-id="${r.id_apoderado}">Quitar</button>
          </div>
        </td>
      </tr>
    `;
  }).join('');
}

async function relGuardar() {
  if (!state.relAlumnoId) throw new Error('Seleccione un estudiante');
  if (!state.relApoderadoId) throw new Error('Seleccione un apoderado');
  const parentesco = (qs('#relParentesco')?.value || '').trim();
  const principal = qs('#relPrincipal')?.checked ? 1 : 0;
  const fd = new FormData();
  fd.append('id_alumno', String(state.relAlumnoId));
  fd.append('id_apoderado', String(state.relApoderadoId));
  fd.append('parentesco', parentesco);
  fd.append('principal', String(principal));
  await fetchJson('asistente_configuracion_academica.php?action=guardians_link_set', { method: 'POST', body: fd });
  await relLoadLinks();
}

async function relEliminar(idApoderado) {
  if (!state.relAlumnoId) throw new Error('Seleccione un estudiante');
  const fd = new FormData();
  fd.append('id_alumno', String(state.relAlumnoId));
  fd.append('id_apoderado', String(idApoderado));
  await fetchJson('asistente_configuracion_academica.php?action=guardians_link_delete', { method: 'POST', body: fd });
  await relLoadLinks();
}

async function relMarcarPrincipal(idApoderado, parentesco) {
  if (!state.relAlumnoId) throw new Error('Seleccione un estudiante');
  const fd = new FormData();
  fd.append('id_alumno', String(state.relAlumnoId));
  fd.append('id_apoderado', String(idApoderado));
  fd.append('parentesco', String(parentesco || '').trim());
  fd.append('principal', '1');
  await fetchJson('asistente_configuracion_academica.php?action=guardians_link_set', { method: 'POST', body: fd });
  await relLoadLinks();
}

async function finalizarWizard() {
  const statuses = computeStepStatuses();
  const requeridos = [1, 2, 3, 4, 5, 6, 7, 8, 12];
  const faltan = requeridos
    .filter(s => !statuses[s]?.completed)
    .map(s => `${s}. ${STEP_DEFS.find(x => x.id === s)?.label || ''}`.trim());
  if (faltan.length) {
    await Swal.fire('Faltan pasos críticos', faltan.join('<br>'), 'warning');
    return;
  }
  const res = await Swal.fire({
    title: 'Finalizar asistente',
    text: 'Quedará marcada la configuración inicial como completada.',
    icon: 'question',
    showCancelButton: true,
    confirmButtonText: 'Finalizar',
    cancelButtonText: 'Cancelar'
  });
  if (!res.isConfirmed) return;
  await fetchJson('asistente_configuracion_academica.php?action=finish', { method: 'POST' });
  await Swal.fire('Configuración aplicada', 'El asistente quedó completado.', 'success');
  window.location.href = 'dashboard.php';
}

document.addEventListener('click', async (e) => {
  const nav = e.target.closest('[data-nav]');
  if (nav) {
    const dir = nav.dataset.nav;
    const next = dir === 'next' ? state.step + 1 : state.step - 1;
    if (next >= 1 && next <= TOTAL_STEPS) setStep(next);
  }
  const stepBtn = e.target.closest('#wizardNav .nav-link');
  if (stepBtn) {
    const step = parseInt(stepBtn.dataset.step, 10);
    setStep(step);
  }
  const actionBtn = e.target.closest('[data-action]');
  if (actionBtn) {
    const action = actionBtn.dataset.action;
    const id = actionBtn.dataset.id;
    try {
      if (action === 'del-curso') await eliminarCurso(id);
      if (action === 'edit-curso') openEditarCurso(id);
      if (action === 'seccion-save') await guardarSeccion(id);
      if (action === 'asig-depto-save') await guardarAsignaturaDepto(id);
      if (action === 'asig-name-save') await guardarAsignaturaNombre(id);
      if (action === 'jefe-save') await guardarJefe(id);
      if (action === 'rel-alumno-select') relSetAlumno(id, actionBtn.dataset.label || '');
      if (action === 'rel-ap-select') relSetApoderado(id, actionBtn.dataset.label || '');
      if (action === 'rel-link-del') await relEliminar(id);
      if (action === 'rel-link-principal') await relMarcarPrincipal(id, decodeURIComponent(actionBtn.dataset.parentesco || ''));
    } catch (err) {
      Swal.fire('Error', err.message || 'Error', 'error');
    }
  }
});

qs('#formStep3Periodos [name="tipo_periodo"]').addEventListener('change', () => {
  renderMeses();
});

qs('#btnStep1Guardar').addEventListener('click', async () => {
  try { await saveInstitucion(); await Swal.fire('Guardado', 'Datos institucionales actualizados', 'success'); await refreshDiagnostico(); }
  catch (e) { Swal.fire('Error', e.message || 'Error', 'error'); }
});
qs('#btnStep1Continuar').addEventListener('click', async () => {
  try { await saveInstitucion(); await refreshDiagnostico(); setStep(2); }
  catch (e) { Swal.fire('Error', e.message || 'Error', 'error'); }
});

qs('#institucionLogoUrl').addEventListener('input', (e) => {
  const raw = String(e.target.value || '').trim();
  let safe = '';
  if (raw) {
    if (/^https?:\/\//i.test(raw)) safe = raw;
    else if (!/^[a-zA-Z][a-zA-Z0-9+.-]*:/.test(raw)) {
      try { safe = new URL(raw, window.location.href).toString(); } catch (err) { safe = ''; }
    }
  }
  const img = qs('#institucionLogoPreview');
  if (img) {
    if (safe) {
      img.src = safe;
      img.classList.remove('d-none');
    } else {
      img.src = '';
      img.classList.add('d-none');
    }
  }
});

qs('#institucionLogoFile').addEventListener('change', (e) => {
  const input = e.target;
  const file = input && input.files && input.files[0] ? input.files[0] : null;
  if (!file) return;
  const img = qs('#institucionLogoPreview');
  if (!img) return;
  const url = URL.createObjectURL(file);
  img.src = url;
  img.classList.remove('d-none');
});

qs('#btnStep2Guardar').addEventListener('click', async () => {
  try { await saveStep2Anio(); await Swal.fire('Guardado', 'Año académico actualizado', 'success'); await refreshDiagnostico(); }
  catch (e) { Swal.fire('Error', e.message || 'Error', 'error'); }
});
qs('#btnStep2Continuar').addEventListener('click', async () => {
  try { await saveStep2Anio(); await refreshDiagnostico(); setStep(3); }
  catch (e) { Swal.fire('Error', e.message || 'Error', 'error'); }
});

qs('#btnStep3Guardar').addEventListener('click', async () => {
  try { await saveStep3Periodos(); await Swal.fire('Guardado', 'Períodos actualizados', 'success'); await refreshDiagnostico(); }
  catch (e) { Swal.fire('Error', e.message || 'Error', 'error'); }
});
qs('#btnStep3Continuar').addEventListener('click', async () => {
  try { await saveStep3Periodos(); await refreshDiagnostico(); setStep(4); }
  catch (e) { Swal.fire('Error', e.message || 'Error', 'error'); }
});

qs('#btnCrearCurso').addEventListener('click', async () => {
  try { await crearCurso(); await Swal.fire('Listo', 'Curso agregado', 'success'); }
  catch (e) { Swal.fire('Error', e.message || 'Error', 'error'); }
});
qs('#btnGuardarEdicionCurso').addEventListener('click', async () => {
  try { await guardarEdicionCurso(); await Swal.fire('Listo', 'Curso actualizado', 'success'); }
  catch (e) { Swal.fire('Error', e.message || 'Error', 'error'); }
});

qs('#btnCrearAsignatura').addEventListener('click', async () => {
  try { await crearAsignatura(); await Swal.fire('Listo', 'Asignatura creada', 'success'); }
  catch (e) { Swal.fire('Error', e.message || 'Error', 'error'); }
});
qs('#cursoParaAsignaturas').addEventListener('change', async () => {
  try { await cargarAsignaturasCurso(); } catch (e) { Swal.fire('Error', e.message || 'Error', 'error'); }
});
qs('#btnGuardarAsignaturasCurso').addEventListener('click', async () => {
  try { await guardarAsignaturasCurso(); await Swal.fire('Guardado', 'Asignaturas del curso actualizadas', 'success'); }
  catch (e) { Swal.fire('Error', e.message || 'Error', 'error'); }
});
qs('#btnMarcarTodasAsig').addEventListener('click', () => {
  qsa('.asig-check', qs('#asignaturasCursoContainer')).forEach(chk => { chk.checked = true; chk.dispatchEvent(new Event('change')); });
});
qs('#btnDesmarcarTodasAsig').addEventListener('click', () => {
  qsa('.asig-check', qs('#asignaturasCursoContainer')).forEach(chk => { chk.checked = false; chk.dispatchEvent(new Event('change')); });
});

const docenteRutEl = qs('#docenteRut');
const docentePasswordEl = qs('#docentePassword');
if (docenteRutEl) {
  const syncDocenteRut = () => {
    const formatted = formatRut(docenteRutEl.value || '');
    docenteRutEl.value = formatted;
    if (docentePasswordEl) docentePasswordEl.value = normalizeRut(formatted);
  };
  docenteRutEl.addEventListener('input', syncDocenteRut);
  docenteRutEl.addEventListener('blur', syncDocenteRut);
  syncDocenteRut();
}

qs('#btnCrearDocente').addEventListener('click', async () => {
  try { await crearDocente(); await Swal.fire('Listo', 'Docente registrado', 'success'); }
  catch (e) { Swal.fire('Error', e.message || 'Error', 'error'); }
});
qs('#btnCargarAsignaturasDocente').addEventListener('click', async () => {
  try { await cargarAsignaturasDocente(); }
  catch (e) { Swal.fire('Error', e.message || 'Error', 'error'); }
});
qs('#btnGuardarAsignacionDocente').addEventListener('click', async () => {
  try { await guardarAsignacionDocente(); await Swal.fire('Listo', 'Asignación guardada', 'success'); }
  catch (e) { Swal.fire('Error', e.message || 'Error', 'error'); }
});
qs('#asigDocente').addEventListener('change', () => {
  const v = qs('#asigDocente')?.value || '';
  if (v) lsSet(STORAGE_KEYS.asigDocenteId, String(v));
});
qs('#btnAplicarAsignaturasBulk').addEventListener('click', async () => {
  try {
    const profesorId = qs('#asigDocente')?.value || '';
    if (!profesorId) throw new Error('Seleccione un docente');
    const bulkSel = qs('#asigCursosBulk');
    const cursos = bulkSel ? Array.from(bulkSel.selectedOptions).map(o => String(o.value || '')).filter(Boolean) : [];
    if (!cursos.length) throw new Error('Seleccione uno o más cursos');
    const asignaturas = qsa('.docente-asig-check', qs('#asignaturasDocenteContainer')).filter(x => x.checked).map(x => String(x.value || '')).filter(Boolean);
    if (!asignaturas.length) throw new Error('Seleccione una o más asignaturas (cárguelas primero)');
    const res = await Swal.fire({
      title: 'Aplicar asignaturas a varios cursos',
      text: `Se asignarán ${asignaturas.length} asignaturas en ${cursos.length} cursos.`,
      icon: 'question',
      showCancelButton: true,
      confirmButtonText: 'Aplicar',
      cancelButtonText: 'Cancelar'
    });
    if (!res.isConfirmed) return;
    const fd = new FormData();
    fd.append('id_profesor', profesorId);
    for (const c of cursos) fd.append('cursos[]', c);
    for (const a of asignaturas) fd.append('asignaturas[]', a);
    const data = await fetchJson('asistente_configuracion_academica.php?action=docente_asignaciones_bulk_save', { method: 'POST', body: fd });
    await refreshCursosYDocentes();
    await refreshDiagnostico();
    await Swal.fire('Listo', `Asignaciones aplicadas: ${data.insertadas || 0}`, 'success');
  } catch (e) { Swal.fire('Error', e.message || 'Error', 'error'); }
});
qs('#btnLimpiarAsignacionDocente').addEventListener('click', async () => {
  try {
    const profesorId = qs('#asigDocente')?.value || '';
    if (!profesorId) throw new Error('Seleccione un docente');
    const res = await Swal.fire({
      title: 'Limpiar asignaciones del docente',
      text: 'Se eliminarán todas las asignaciones del docente para el año académico activo.',
      icon: 'warning',
      showCancelButton: true,
      confirmButtonText: 'Eliminar',
      cancelButtonText: 'Cancelar'
    });
    if (!res.isConfirmed) return;
    const fd = new FormData();
    fd.append('id_profesor', profesorId);
    const data = await fetchJson('asistente_configuracion_academica.php?action=docente_asignaciones_clear', { method: 'POST', body: fd });
    qs('#asignaturasDocenteContainer').innerHTML = '';
    await refreshDiagnostico();
    await Swal.fire('Listo', `Eliminadas: ${data.eliminadas || 0}`, 'success');
  } catch (e) { Swal.fire('Error', e.message || 'Error', 'error'); }
});

qs('#btnCrearAlumno').addEventListener('click', async () => {
  try { await crearAlumno(); await Swal.fire('Listo', 'Estudiante agregado', 'success'); }
  catch (e) { Swal.fire('Error', e.message || 'Error', 'error'); }
});
qs('#btnPrevisualizarCarga').addEventListener('click', async () => {
  try { await previsualizarCarga(); }
  catch (e) { Swal.fire('Error', e.message || 'Error', 'error'); }
});
qs('#btnAplicarCarga').addEventListener('click', async () => {
  try { await aplicarCarga(); }
  catch (e) { Swal.fire('Error', e.message || 'Error', 'error'); }
});
qs('#btnRelBuscarAlumno').addEventListener('click', async () => {
  try { await relBuscarAlumnos(); }
  catch (e) { Swal.fire('Error', e.message || 'Error', 'error'); }
});
qs('#btnRelBuscarApoderado').addEventListener('click', async () => {
  try { await relBuscarApoderados(); }
  catch (e) { Swal.fire('Error', e.message || 'Error', 'error'); }
});
qs('#btnRelGuardar').addEventListener('click', async () => {
  try { await relGuardar(); await Swal.fire('Listo', 'Asociación guardada', 'success'); }
  catch (e) { Swal.fire('Error', e.message || 'Error', 'error'); }
});
qs('#btnFinalizarWizard').addEventListener('click', async () => {
  try { await finalizarWizard(); }
  catch (e) { Swal.fire('Error', e.message || 'Error', 'error'); }
});

qs('#btnGenerarSecciones').addEventListener('click', async () => {
  try {
    await fetchJson('asistente_configuracion_academica.php?action=secciones_generate', { method: 'POST' });
    await refreshSecciones();
    await refreshDiagnostico();
    await Swal.fire('Listo', 'Secciones generadas/actualizadas', 'success');
  } catch (e) { Swal.fire('Error', e.message || 'Error', 'error'); }
});

qs('#btnCrearDepto').addEventListener('click', async () => {
  try { await crearDepartamento(); await Swal.fire('Listo', 'Departamento creado', 'success'); }
  catch (e) { Swal.fire('Error', e.message || 'Error', 'error'); }
});

qs('#btnAplicarDeptoTodas').addEventListener('click', async () => {
  try {
    const sel = qs('#asigDeptoBulkSelect');
    const deptoId = sel ? String(sel.value || '') : '';
    if (!deptoId) throw new Error('Seleccione un departamento');
    const res = await Swal.fire({
      title: 'Aplicar a todas las asignaturas',
      text: 'Esto asignará el mismo departamento a todas las asignaturas.',
      icon: 'question',
      showCancelButton: true,
      confirmButtonText: 'Aplicar',
      cancelButtonText: 'Cancelar'
    });
    if (!res.isConfirmed) return;
    const updated = await guardarAsignaturasDeptoMasivo(deptoId);
    qsa('[data-asig-depto]').forEach(s => { s.value = deptoId; });
    await Swal.fire('Listo', `Actualizadas: ${updated}`, 'success');
  } catch (e) { Swal.fire('Error', e.message || 'Error', 'error'); }
});

qs('#btnLimpiarDeptoTodas').addEventListener('click', async () => {
  try {
    const res = await Swal.fire({
      title: 'Dejar todas sin asignar',
      text: 'Esto quitará el departamento de todas las asignaturas.',
      icon: 'question',
      showCancelButton: true,
      confirmButtonText: 'Quitar',
      cancelButtonText: 'Cancelar'
    });
    if (!res.isConfirmed) return;
    const updated = await guardarAsignaturasDeptoMasivo('');
    qsa('[data-asig-depto]').forEach(s => { s.value = ''; });
    await Swal.fire('Listo', `Actualizadas: ${updated}`, 'success');
  } catch (e) { Swal.fire('Error', e.message || 'Error', 'error'); }
});

qs('#btnGenerarMalla').addEventListener('click', async () => {
  try { await generarMalla(); await Swal.fire('Listo', 'Malla generada/actualizada', 'success'); }
  catch (e) { Swal.fire('Error', e.message || 'Error', 'error'); }
});

qs('#mallaCursoSelect').addEventListener('change', async () => {
  const cursoId = qs('#mallaCursoSelect').value;
  if (!cursoId) { qs('#mallaContainer').innerHTML = ''; return; }
  try { await cargarMalla(cursoId); } catch (e) { Swal.fire('Error', e.message || 'Error', 'error'); }
});

qs('#btnGuardarMalla').addEventListener('click', async () => {
  try { await guardarMalla(); await Swal.fire('Guardado', 'Malla guardada', 'success'); }
  catch (e) { Swal.fire('Error', e.message || 'Error', 'error'); }
});

qs('#btnIndicCargar').addEventListener('click', async () => {
  try { await cargarIndicadoresDepto(); }
  catch (e) { Swal.fire('Error', e.message || 'Error', 'error'); }
});
qs('#btnIndicGuardar').addEventListener('click', async () => {
  try { await guardarIndicadoresDepto(); await Swal.fire('Guardado', 'Indicadores del departamento actualizados', 'success'); }
  catch (e) { Swal.fire('Error', e.message || 'Error', 'error'); }
});
qs('#indicDeptoSelect').addEventListener('change', async () => {
  try { await cargarIndicadoresDepto(); }
  catch (e) { Swal.fire('Error', e.message || 'Error', 'error'); }
});

(async function init() {
  try {
    await refreshCursosYDocentes();
    await refreshState();
    await refreshInstitucion();
    await refreshDiagnostico();
    const sp = new URLSearchParams(window.location.search);
    const initial = parseInt(sp.get('step') || '1', 10);
    setStep(isNaN(initial) ? 1 : initial);
  } catch (e) {
    Swal.fire('Error', e.message || 'Error', 'error');
  }
})();
</script>

<?php include 'includes/footer.php'; ?>
