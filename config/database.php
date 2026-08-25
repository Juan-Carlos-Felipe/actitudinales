<?php
if (!defined('ACTITUDINALES_FAILSAFE')) {
    define('ACTITUDINALES_FAILSAFE', 1);

    if (!function_exists('str_contains')) {
        function str_contains(string $haystack, string $needle): bool {
            if ($needle === '') return true;
            return strpos($haystack, $needle) !== false;
        }
    }
    if (!function_exists('str_starts_with')) {
        function str_starts_with(string $haystack, string $needle): bool {
            if ($needle === '') return true;
            return strncmp($haystack, $needle, strlen($needle)) === 0;
        }
    }
    if (!function_exists('str_ends_with')) {
        function str_ends_with(string $haystack, string $needle): bool {
            if ($needle === '') return true;
            $len = strlen($needle);
            if ($len === 0) return true;
            return substr($haystack, -$len) === $needle;
        }
    }

    $actReqId = null;
    try {
        $actReqId = bin2hex(random_bytes(6));
    } catch (Throwable $e) {
        $actReqId = uniqid('act_', true);
    }
    $GLOBALS['ACT_REQ_ID'] = $actReqId;

    $actIsAjax = static function (): bool {
        $uri = (string)($_SERVER['REQUEST_URI'] ?? '');
        if ($uri !== '' && preg_match('~/ajax/|/api/~i', $uri) === 1) return true;
        $xrw = (string)($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '');
        if (strcasecmp($xrw, 'XMLHttpRequest') === 0) return true;
        $accept = (string)($_SERVER['HTTP_ACCEPT'] ?? '');
        if ($accept !== '' && stripos($accept, 'application/json') !== false) return true;
        return false;
    };

    $actRenderFatal = static function (string $title, string $message, string $reqId) use ($actIsAjax): void {
        if (headers_sent()) return;
        http_response_code(500);

        if ($actIsAjax()) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode([
                'ok' => false,
                'error' => $message,
                'request_id' => $reqId,
            ], JSON_UNESCAPED_UNICODE);
            return;
        }

        header('Content-Type: text/html; charset=utf-8');
        $t = htmlspecialchars($title, ENT_QUOTES, 'UTF-8');
        $m = htmlspecialchars($message, ENT_QUOTES, 'UTF-8');
        $r = htmlspecialchars($reqId, ENT_QUOTES, 'UTF-8');
        echo '<!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>' . $t . '</title>';
        echo '<style>body{margin:0;font-family:Inter,system-ui,-apple-system,Segoe UI,Roboto,Arial,sans-serif;background:#0b1220;color:#e2e8f0}';
        echo '.wrap{min-height:100vh;display:flex;align-items:center;justify-content:center;padding:24px}';
        echo '.card{max-width:720px;width:100%;background:rgba(255,255,255,.06);border:1px solid rgba(148,163,184,.18);border-radius:16px;padding:18px 18px;box-shadow:0 20px 50px rgba(0,0,0,.35)}';
        echo '.title{font-weight:800;font-size:18px;margin:0 0 8px}';
        echo '.msg{margin:0;color:rgba(226,232,240,.9);line-height:1.45}';
        echo '.meta{margin-top:12px;font-size:12px;color:rgba(148,163,184,.9)}';
        echo '.actions{margin-top:14px;display:flex;gap:10px;flex-wrap:wrap}';
        echo '.btn{display:inline-block;text-decoration:none;color:#0b1220;background:#e2e8f0;padding:10px 12px;border-radius:12px;font-weight:700}';
        echo '.btn2{background:transparent;color:#e2e8f0;border:1px solid rgba(148,163,184,.35)}';
        echo '</style></head><body><div class="wrap"><div class="card">';
        echo '<h1 class="title">' . $t . '</h1>';
        echo '<p class="msg">' . $m . '</p>';
        echo '<div class="actions"><a class="btn" href="dashboard.php">Ir al inicio</a><a class="btn btn2" href="index.php">Ir al login</a></div>';
        echo '<div class="meta">ID de error: ' . $r . '</div>';
        echo '</div></div></body></html>';
    };

    if (PHP_SAPI !== 'cli') {
        set_exception_handler(static function (Throwable $e) use ($actRenderFatal): void {
            $reqId = (string)($GLOBALS['ACT_REQ_ID'] ?? 'act');
            error_log('[ACT][fatal][' . $reqId . '] ' . get_class($e) . ': ' . $e->getMessage());
            $actRenderFatal('Ocurrió un error', 'Se produjo un error inesperado al cargar la página.', $reqId);
        });

        register_shutdown_function(static function () use ($actRenderFatal): void {
            $err = error_get_last();
            if (!$err || !is_array($err)) return;
            $type = (int)($err['type'] ?? 0);
            if (!in_array($type, [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) return;
            $reqId = (string)($GLOBALS['ACT_REQ_ID'] ?? 'act');
            $msg = (string)($err['message'] ?? 'Error fatal');
            $file = (string)($err['file'] ?? '');
            $line = (int)($err['line'] ?? 0);
            error_log('[ACT][shutdown][' . $reqId . '] ' . $msg . ' @ ' . $file . ':' . $line);
            $actRenderFatal('Ocurrió un error', 'Se produjo un error inesperado al cargar la página.', $reqId);
        });
    }
}

$host = 'localhost';
$dbname = 'liceote3_actitudinalesweb';
$usuario = 'liceote3_useractitudinal';
$contrasena = 'EGY1huEP7nWP';
$base_datos = $dbname;

// Crear la conexión mysqli
try {
    $conexion = mysqli_connect($host, $usuario, $contrasena, $base_datos);
    if (!$conexion) {
        throw new Exception("Error de conexión: " . mysqli_connect_error());
    }
    // Despu��s de la l��nea: $conexion = mysqli_connect($host, $usuario, $contrasena, $base_datos);
    mysqli_set_charset($conexion, "utf8mb4");
} catch (Exception $e) {
    die("Error: " . $e->getMessage());
}

if (!function_exists('act_fix_mojibake')) {
    function act_fix_mojibake(string $value): string {
        if ($value === '') return $value;
        $current = $value;
        for ($i = 0; $i < 2; $i++) {
            if (strpos($current, 'Ã') === false && strpos($current, 'Â') === false) break;
            $candidate = $current;
            if (function_exists('iconv')) {
                $tmp = iconv('UTF-8', 'ISO-8859-1//IGNORE', $current);
                if ($tmp !== false) $candidate = $tmp;
            } elseif (function_exists('mb_convert_encoding')) {
                $candidate = mb_convert_encoding($current, 'ISO-8859-1', 'UTF-8');
            }
            if ($candidate === '' || preg_match('//u', $candidate) !== 1) break;
            $origNoise = substr_count($current, 'Ã') + substr_count($current, 'Â');
            $candNoise = substr_count($candidate, 'Ã') + substr_count($candidate, 'Â');
            if ($candNoise >= $origNoise) break;
            $current = $candidate;
        }
        return $current;
    }
}

// Mantener la función PDO por si se necesita en otras partes
function getDatabaseConnection() {
    global $host, $dbname, $usuario, $contrasena;
    
    try {
        $db = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8mb4", $usuario, $contrasena);
        $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        return $db;
    } catch (PDOException $e) {
        die("Error al conectar con la base de datos: " . $e->getMessage());
    }
}

function dbTableExists(PDO $db, string $table): bool {
    try {
        $stmt = $db->prepare("
            SELECT 1
            FROM information_schema.tables
            WHERE table_schema = DATABASE()
              AND table_name = :t
            LIMIT 1
        ");
        $stmt->execute([':t' => $table]);
        return (bool)$stmt->fetchColumn();
    } catch (Throwable $e) {
    }

    try {
        $stmt = $db->prepare("SHOW TABLES LIKE :t");
        $stmt->execute([':t' => $table]);
        return (bool)$stmt->fetchColumn();
    } catch (Throwable $e) {
        return false;
    }
}

function dbColumnExists(PDO $db, string $table, string $column): bool {
    try {
        $stmt = $db->prepare("
            SELECT 1
            FROM information_schema.columns
            WHERE table_schema = DATABASE()
              AND table_name = :t
              AND column_name = :c
            LIMIT 1
        ");
        $stmt->execute([':t' => $table, ':c' => $column]);
        return (bool)$stmt->fetchColumn();
    } catch (Throwable $e) {
    }

    if (!preg_match('/^[a-zA-Z0-9_]+$/', $table)) return false;
    try {
        $stmt = $db->prepare("SHOW COLUMNS FROM `{$table}` LIKE :c");
        $stmt->execute([':c' => $column]);
        return (bool)$stmt->fetchColumn();
    } catch (Throwable $e) {
        return false;
    }
}

function ensureIndicadoresDepartamentoSchema(PDO $db): void {
    $db->exec("
        CREATE TABLE IF NOT EXISTS departamentos (
            id int(11) NOT NULL AUTO_INCREMENT PRIMARY KEY,
            nombre varchar(120) NOT NULL,
            descripcion varchar(255) DEFAULT NULL,
            estado tinyint(1) NOT NULL DEFAULT 1,
            creado_en timestamp NOT NULL DEFAULT current_timestamp(),
            actualizado_en timestamp NULL DEFAULT NULL ON UPDATE current_timestamp(),
            UNIQUE KEY uq_departamentos_nombre (nombre)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
    ");

    try {
        $db->exec("
            CREATE TABLE IF NOT EXISTS departamento_indicador (
                id int(11) NOT NULL AUTO_INCREMENT PRIMARY KEY,
                departamento_id int(11) NOT NULL,
                indicador_id int(11) NOT NULL,
                orden_visual int(11) NOT NULL DEFAULT 0,
                activo tinyint(1) NOT NULL DEFAULT 1,
                creado_en timestamp NOT NULL DEFAULT current_timestamp(),
                actualizado_en timestamp NULL DEFAULT NULL ON UPDATE current_timestamp(),
                UNIQUE KEY uq_depto_indicador (departamento_id, indicador_id),
                KEY idx_depto (departamento_id),
                KEY idx_indicador (indicador_id),
                CONSTRAINT fk_depto_indicador_depto FOREIGN KEY (departamento_id) REFERENCES departamentos (id) ON DELETE CASCADE,
                CONSTRAINT fk_depto_indicador_indicador FOREIGN KEY (indicador_id) REFERENCES indicadores (id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
        ");
    } catch (Throwable $e) {
        $db->exec("
            CREATE TABLE IF NOT EXISTS departamento_indicador (
                id int(11) NOT NULL AUTO_INCREMENT PRIMARY KEY,
                departamento_id int(11) NOT NULL,
                indicador_id int(11) NOT NULL,
                orden_visual int(11) NOT NULL DEFAULT 0,
                activo tinyint(1) NOT NULL DEFAULT 1,
                creado_en timestamp NOT NULL DEFAULT current_timestamp(),
                actualizado_en timestamp NULL DEFAULT NULL ON UPDATE current_timestamp(),
                UNIQUE KEY uq_depto_indicador (departamento_id, indicador_id),
                KEY idx_depto (departamento_id),
                KEY idx_indicador (indicador_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
        ");
    }

    if (dbTableExists($db, 'asignaturas') && !dbColumnExists($db, 'asignaturas', 'departamento_id')) {
        $db->exec("ALTER TABLE asignaturas ADD COLUMN departamento_id int(11) NULL");
        $db->exec("ALTER TABLE asignaturas ADD KEY idx_asignaturas_departamento (departamento_id)");
        try {
            $db->exec("ALTER TABLE asignaturas ADD CONSTRAINT fk_asignaturas_departamento FOREIGN KEY (departamento_id) REFERENCES departamentos (id) ON DELETE SET NULL");
        } catch (Throwable $e) {
        }
    }

    if (dbTableExists($db, 'indicadores') && !dbColumnExists($db, 'indicadores', 'tipo')) {
        $db->exec("ALTER TABLE indicadores ADD COLUMN tipo enum('general','especifico') NOT NULL DEFAULT 'general'");
    }
    if (dbTableExists($db, 'indicadores') && !dbColumnExists($db, 'indicadores', 'estado')) {
        $db->exec("ALTER TABLE indicadores ADD COLUMN estado tinyint(1) NOT NULL DEFAULT 1");
    }
    if (dbTableExists($db, 'indicadores') && !dbColumnExists($db, 'indicadores', 'palabras_clave')) {
        $db->exec("ALTER TABLE indicadores ADD COLUMN palabras_clave text NULL");
    }
    ensureIndicadoresContextoSchema($db);

    if (dbTableExists($db, 'descriptores')) {
        if (!dbColumnExists($db, 'descriptores', 'nivel')) {
            $db->exec("ALTER TABLE descriptores ADD COLUMN nivel varchar(60) NULL");
        }
        if (!dbColumnExists($db, 'descriptores', 'titulo')) {
            $db->exec("ALTER TABLE descriptores ADD COLUMN titulo varchar(120) NULL");
        }
        if (!dbColumnExists($db, 'descriptores', 'descripcion')) {
            $db->exec("ALTER TABLE descriptores ADD COLUMN descripcion varchar(255) NULL");
        }
        if (!dbColumnExists($db, 'descriptores', 'valor')) {
            $db->exec("ALTER TABLE descriptores ADD COLUMN valor decimal(6,2) NULL");
        }
        if (!dbColumnExists($db, 'descriptores', 'porcentaje')) {
            $db->exec("ALTER TABLE descriptores ADD COLUMN porcentaje decimal(6,2) NULL");
        }
        if (!dbColumnExists($db, 'descriptores', 'orden_visual')) {
            $db->exec("ALTER TABLE descriptores ADD COLUMN orden_visual int(11) NOT NULL DEFAULT 0");
        }
        if (!dbColumnExists($db, 'descriptores', 'estado')) {
            $db->exec("ALTER TABLE descriptores ADD COLUMN estado tinyint(1) NOT NULL DEFAULT 1");
        }
    }

    $stmt = $db->prepare("SELECT id FROM departamentos WHERE nombre = :n LIMIT 1");
    $stmt->execute([':n' => 'General']);
    $generalId = (int)($stmt->fetchColumn() ?: 0);
    if ($generalId <= 0) {
        $ins = $db->prepare("INSERT INTO departamentos (nombre, descripcion, estado) VALUES (:n, :d, 1)");
        $ins->execute([':n' => 'General', ':d' => 'Indicadores generales por defecto']);
        $generalId = (int)$db->lastInsertId();
    }

    if ($generalId > 0 && dbTableExists($db, 'indicadores')) {
        $db->exec("
            INSERT INTO departamento_indicador (departamento_id, indicador_id, orden_visual, activo)
            SELECT $generalId AS departamento_id, i.id AS indicador_id, i.id AS orden_visual, 1 AS activo
            FROM indicadores i
            WHERE NOT EXISTS (
                SELECT 1
                FROM departamento_indicador di
                WHERE di.departamento_id = $generalId
                  AND di.indicador_id = i.id
            )
        ");
    }
}

function act_recalcularIndicador(PDO $db, int $indicadorId): array {
    if ($indicadorId <= 0 || !dbTableExists($db, 'descriptores')) {
        return [
            'indicador_id' => $indicadorId,
            'total_activos' => 0,
            'porcentaje_por_descriptor' => []
        ];
    }

    if (!dbColumnExists($db, 'descriptores', 'porcentaje')) {
        return [
            'indicador_id' => $indicadorId,
            'total_activos' => 0,
            'porcentaje_por_descriptor' => []
        ];
    }

    $stmt = $db->prepare("
        SELECT id
        FROM descriptores
        WHERE indicator_id = :i
          AND (estado = 1 OR estado IS NULL)
        ORDER BY orden_visual ASC, id ASC
    ");
    $stmt->execute([':i' => $indicadorId]);
    $ids = array_values(array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN)));

    $n = count($ids);
    if ($n <= 0) {
        $stmtNull = $db->prepare("UPDATE descriptores SET porcentaje = NULL WHERE indicator_id = :i AND estado = 0");
        $stmtNull->execute([':i' => $indicadorId]);
        return [
            'indicador_id' => $indicadorId,
            'total_activos' => 0,
            'porcentaje_por_descriptor' => []
        ];
    }

    $baseCents = intdiv(10000, $n);
    $porcentajesCents = array_fill(0, $n, $baseCents);
    $resto = 10000 - ($baseCents * $n);
    for ($i = 0; $i < $n && $resto > 0; $i++) {
        $porcentajesCents[$i] += 1;
        $resto -= 1;
    }

    $stmtUpd = $db->prepare("UPDATE descriptores SET porcentaje = :p WHERE id = :id AND indicator_id = :i");
    $out = [];
    for ($i = 0; $i < $n; $i++) {
        $pct = $porcentajesCents[$i] / 100;
        $idDesc = $ids[$i];
        $stmtUpd->execute([
            ':p' => $pct,
            ':id' => $idDesc,
            ':i' => $indicadorId
        ]);
        $out[(int)$idDesc] = $pct;
    }

    $stmtNull = $db->prepare("UPDATE descriptores SET porcentaje = NULL WHERE indicator_id = :i AND estado = 0");
    $stmtNull->execute([':i' => $indicadorId]);

    return [
        'indicador_id' => $indicadorId,
        'total_activos' => $n,
        'porcentaje_por_descriptor' => $out
    ];
}

function ensureIndicadoresContextoSchema(PDO $db): void {
    $db->exec("
        CREATE TABLE IF NOT EXISTS indicadores_contexto (
            id int(11) NOT NULL AUTO_INCREMENT PRIMARY KEY,
            indicador_id int(11) NOT NULL,
            palabras_clave text NULL,
            frases_asociadas text NULL,
            tipo enum('positivo','negativo') NOT NULL DEFAULT 'positivo',
            estado tinyint(1) NOT NULL DEFAULT 1,
            creado_en timestamp NOT NULL DEFAULT current_timestamp(),
            actualizado_en timestamp NULL DEFAULT NULL ON UPDATE current_timestamp(),
            UNIQUE KEY uq_indicador_tipo (indicador_id, tipo),
            KEY idx_indicador_contexto_ind (indicador_id),
            CONSTRAINT fk_indicador_contexto_ind FOREIGN KEY (indicador_id) REFERENCES indicadores (id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
    ");
}

function ensureEvaluacionActitudinalIASchema(PDO $db): void {
    if (!dbTableExists($db, 'evaluaciones_alumnos')) return;

    if (!dbColumnExists($db, 'evaluaciones_alumnos', 'observacion_original')) {
        $db->exec("ALTER TABLE evaluaciones_alumnos ADD COLUMN observacion_original text NULL");
    }
    if (!dbColumnExists($db, 'evaluaciones_alumnos', 'observacion_final')) {
        $db->exec("ALTER TABLE evaluaciones_alumnos ADD COLUMN observacion_final text NULL");
    }
    if (!dbColumnExists($db, 'evaluaciones_alumnos', 'observacion_ia')) {
        $db->exec("ALTER TABLE evaluaciones_alumnos ADD COLUMN observacion_ia tinyint(1) NOT NULL DEFAULT 0");
    }
    if (!dbColumnExists($db, 'evaluaciones_alumnos', 'ia_sugerencias_json')) {
        $db->exec("ALTER TABLE evaluaciones_alumnos ADD COLUMN ia_sugerencias_json text NULL");
    }
    if (!dbColumnExists($db, 'evaluaciones_alumnos', 'ia_nota_sugerida')) {
        $db->exec("ALTER TABLE evaluaciones_alumnos ADD COLUMN ia_nota_sugerida decimal(3,1) NULL");
    }
    if (!dbColumnExists($db, 'evaluaciones_alumnos', 'promedio_calculado')) {
        $db->exec("ALTER TABLE evaluaciones_alumnos ADD COLUMN promedio_calculado decimal(3,1) NULL");
    }
    if (!dbColumnExists($db, 'evaluaciones_alumnos', 'nota_manual')) {
        $db->exec("ALTER TABLE evaluaciones_alumnos ADD COLUMN nota_manual tinyint(1) NOT NULL DEFAULT 0");
    }
    if (!dbColumnExists($db, 'evaluaciones_alumnos', 'ia_indicadores_final_json')) {
        $db->exec("ALTER TABLE evaluaciones_alumnos ADD COLUMN ia_indicadores_final_json text NULL");
    }
}

function ensureAnioLectivoSchema(PDO $db): void {
    $db->exec("
        CREATE TABLE IF NOT EXISTS anios_lectivos (
            id_anio_lectivo int(11) NOT NULL AUTO_INCREMENT PRIMARY KEY,
            anio year(4) NOT NULL,
            nombre varchar(50) DEFAULT NULL,
            activo tinyint(1) NOT NULL DEFAULT 0,
            creado_en timestamp NOT NULL DEFAULT current_timestamp(),
            UNIQUE KEY anio_unique (anio)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
    ");
    $db->exec("
        CREATE TABLE IF NOT EXISTS matriculas (
            id_matricula int(11) NOT NULL AUTO_INCREMENT PRIMARY KEY,
            id_alumno int(11) NOT NULL,
            id_curso int(11) NOT NULL,
            id_anio_lectivo int(11) NOT NULL,
            creado_en timestamp NOT NULL DEFAULT current_timestamp(),
            actualizado_en timestamp NULL DEFAULT NULL ON UPDATE current_timestamp(),
            UNIQUE KEY alumno_anio_unique (id_alumno, id_anio_lectivo),
            KEY id_curso (id_curso),
            KEY id_anio_lectivo (id_anio_lectivo),
            CONSTRAINT matriculas_ibfk_1 FOREIGN KEY (id_alumno) REFERENCES alumnos (id_alumno) ON DELETE CASCADE,
            CONSTRAINT matriculas_ibfk_2 FOREIGN KEY (id_curso) REFERENCES cursos (id_curso) ON DELETE RESTRICT,
            CONSTRAINT matriculas_ibfk_3 FOREIGN KEY (id_anio_lectivo) REFERENCES anios_lectivos (id_anio_lectivo) ON DELETE RESTRICT
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
    ");
}

function ensureEstructuraAcademicaAnualSchema(PDO $db): void {
    ensureAnioLectivoSchema($db);

    $db->exec("
        CREATE TABLE IF NOT EXISTS cursos_anio (
            id_curso_anio int(11) NOT NULL AUTO_INCREMENT PRIMARY KEY,
            id_curso int(11) NOT NULL,
            id_anio_lectivo int(11) NOT NULL,
            nombre_visible varchar(120) DEFAULT NULL,
            estado tinyint(1) NOT NULL DEFAULT 1,
            id_profesor_jefe int(11) DEFAULT NULL,
            creado_en timestamp NOT NULL DEFAULT current_timestamp(),
            actualizado_en timestamp NULL DEFAULT NULL ON UPDATE current_timestamp(),
            UNIQUE KEY uq_curso_anio (id_curso, id_anio_lectivo),
            KEY idx_curso_anio_anio (id_anio_lectivo),
            KEY idx_curso_anio_prof_jefe (id_profesor_jefe),
            CONSTRAINT fk_curso_anio_curso FOREIGN KEY (id_curso) REFERENCES cursos (id_curso) ON DELETE RESTRICT,
            CONSTRAINT fk_curso_anio_anio FOREIGN KEY (id_anio_lectivo) REFERENCES anios_lectivos (id_anio_lectivo) ON DELETE RESTRICT
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
    ");
    if (dbTableExists($db, 'profesores')) {
        try {
            $db->exec("ALTER TABLE cursos_anio ADD CONSTRAINT fk_curso_anio_prof_jefe FOREIGN KEY (id_profesor_jefe) REFERENCES profesores (id_profesor) ON DELETE SET NULL");
        } catch (Throwable $e) {
        }
    }

    $db->exec("
        CREATE TABLE IF NOT EXISTS curso_asignatura_anio (
            id int(11) NOT NULL AUTO_INCREMENT PRIMARY KEY,
            id_curso int(11) NOT NULL,
            id_asignatura int(11) NOT NULL,
            id_anio_lectivo int(11) NOT NULL,
            activa tinyint(1) NOT NULL DEFAULT 1,
            obligatoria tinyint(1) NOT NULL DEFAULT 1,
            creado_en timestamp NOT NULL DEFAULT current_timestamp(),
            actualizado_en timestamp NULL DEFAULT NULL ON UPDATE current_timestamp(),
            UNIQUE KEY uq_curso_asig_anio (id_curso, id_asignatura, id_anio_lectivo),
            KEY idx_caa_anio (id_anio_lectivo),
            KEY idx_caa_curso (id_curso),
            KEY idx_caa_asig (id_asignatura),
            CONSTRAINT fk_caa_curso FOREIGN KEY (id_curso) REFERENCES cursos (id_curso) ON DELETE RESTRICT,
            CONSTRAINT fk_caa_asig FOREIGN KEY (id_asignatura) REFERENCES asignaturas (id_asignatura) ON DELETE RESTRICT,
            CONSTRAINT fk_caa_anio FOREIGN KEY (id_anio_lectivo) REFERENCES anios_lectivos (id_anio_lectivo) ON DELETE RESTRICT
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
    ");

    if (dbTableExists($db, 'profesor_curso_asignatura') && !dbColumnExists($db, 'profesor_curso_asignatura', 'id_anio_lectivo')) {
        $db->exec("ALTER TABLE profesor_curso_asignatura ADD COLUMN id_anio_lectivo int(11) NULL");
        $db->exec("ALTER TABLE profesor_curso_asignatura ADD KEY idx_pca_anio (id_anio_lectivo)");
        try {
            $db->exec("ALTER TABLE profesor_curso_asignatura ADD CONSTRAINT fk_pca_anio FOREIGN KEY (id_anio_lectivo) REFERENCES anios_lectivos (id_anio_lectivo) ON DELETE SET NULL");
        } catch (Throwable $e) {
        }
        try {
            $db->exec("ALTER TABLE profesor_curso_asignatura ADD UNIQUE KEY uq_pca_anual (id_profesor, id_curso, id_asignatura, id_anio_lectivo)");
        } catch (Throwable $e) {
        }
    }
}

function getConfiguredAcademicYear(PDO $db): int {
    $y = (int)date('Y');
    if (!dbTableExists($db, 'configuracion_academica')) return $y;
    try {
        $val = $db->query("SELECT anio FROM configuracion_academica WHERE id = 1")->fetchColumn();
        $anio = (int)$val;
        if ($anio >= 2000 && $anio <= 2100) return $anio;
    } catch (Throwable $e) {
    }
    return $y;
}

function ensureSystemSettingsSchema(PDO $db): void {
    $db->exec("
        CREATE TABLE IF NOT EXISTS configuracion_sistema (
            id int(11) NOT NULL PRIMARY KEY,
            mantenimiento_activo tinyint(1) NOT NULL DEFAULT 0,
            mantenimiento_titulo varchar(120) DEFAULT NULL,
            mantenimiento_mensaje text DEFAULT NULL,
            mantenimiento_contador tinyint(1) NOT NULL DEFAULT 0,
            mantenimiento_reapertura datetime DEFAULT NULL,
            robot_activo tinyint(1) NOT NULL DEFAULT 1,
            robot_bienvenida varchar(220) DEFAULT NULL,
            robot_tips_docente tinyint(1) NOT NULL DEFAULT 1,
            robot_sugerencias tinyint(1) NOT NULL DEFAULT 1,
            habilitar_foto_estudiante tinyint(1) NOT NULL DEFAULT 0,
            permitir_foto_docente tinyint(1) NOT NULL DEFAULT 0,
            smtp_enabled tinyint(1) NOT NULL DEFAULT 0,
            smtp_host varchar(180) DEFAULT NULL,
            smtp_port int(11) DEFAULT NULL,
            smtp_secure varchar(10) DEFAULT NULL,
            smtp_user varchar(180) DEFAULT NULL,
            smtp_pass varchar(255) DEFAULT NULL,
            smtp_from varchar(180) DEFAULT NULL,
            smtp_from_name varchar(120) DEFAULT NULL,
            actualizado_en timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
    ");
    $db->exec("INSERT IGNORE INTO configuracion_sistema (id) VALUES (1)");

    $columns = [
        'robot_activo' => "ALTER TABLE configuracion_sistema ADD COLUMN robot_activo tinyint(1) NOT NULL DEFAULT 1",
        'robot_bienvenida' => "ALTER TABLE configuracion_sistema ADD COLUMN robot_bienvenida varchar(220) DEFAULT NULL",
        'robot_tips_docente' => "ALTER TABLE configuracion_sistema ADD COLUMN robot_tips_docente tinyint(1) NOT NULL DEFAULT 1",
        'robot_sugerencias' => "ALTER TABLE configuracion_sistema ADD COLUMN robot_sugerencias tinyint(1) NOT NULL DEFAULT 1",
        'habilitar_foto_estudiante' => "ALTER TABLE configuracion_sistema ADD COLUMN habilitar_foto_estudiante tinyint(1) NOT NULL DEFAULT 0",
        'permitir_foto_docente' => "ALTER TABLE configuracion_sistema ADD COLUMN permitir_foto_docente tinyint(1) NOT NULL DEFAULT 0",
        'smtp_enabled' => "ALTER TABLE configuracion_sistema ADD COLUMN smtp_enabled tinyint(1) NOT NULL DEFAULT 0",
        'smtp_host' => "ALTER TABLE configuracion_sistema ADD COLUMN smtp_host varchar(180) DEFAULT NULL",
        'smtp_port' => "ALTER TABLE configuracion_sistema ADD COLUMN smtp_port int(11) DEFAULT NULL",
        'smtp_secure' => "ALTER TABLE configuracion_sistema ADD COLUMN smtp_secure varchar(10) DEFAULT NULL",
        'smtp_user' => "ALTER TABLE configuracion_sistema ADD COLUMN smtp_user varchar(180) DEFAULT NULL",
        'smtp_pass' => "ALTER TABLE configuracion_sistema ADD COLUMN smtp_pass varchar(255) DEFAULT NULL",
        'smtp_from' => "ALTER TABLE configuracion_sistema ADD COLUMN smtp_from varchar(180) DEFAULT NULL",
        'smtp_from_name' => "ALTER TABLE configuracion_sistema ADD COLUMN smtp_from_name varchar(120) DEFAULT NULL",
    ];
    foreach ($columns as $name => $sql) {
        try {
            $exists = (bool)$db->query("SHOW COLUMNS FROM configuracion_sistema LIKE " . $db->quote($name))->fetch(PDO::FETCH_ASSOC);
            if (!$exists) $db->exec($sql);
        } catch (Throwable $e) {
        }
    }
}

function ensureAlumnosFotoSchema(PDO $db): void {
    if (!dbTableExists($db, 'alumnos')) return;
    $columns = [
        'foto_url' => "ALTER TABLE alumnos ADD COLUMN foto_url varchar(255) DEFAULT NULL",
        'foto_updated_at' => "ALTER TABLE alumnos ADD COLUMN foto_updated_at datetime DEFAULT NULL",
        'foto_subida_por' => "ALTER TABLE alumnos ADD COLUMN foto_subida_por int(11) DEFAULT NULL",
    ];
    foreach ($columns as $name => $sql) {
        try {
            if (!dbColumnExists($db, 'alumnos', $name)) {
                $db->exec($sql);
            }
        } catch (Throwable $e) {
        }
    }
}

function ensurePasswordResetTokensSchema(PDO $db): void {
    if (dbTableExists($db, 'password_reset_tokens')) return;

    try {
        $db->exec("
            CREATE TABLE IF NOT EXISTS password_reset_tokens (
                id bigint(20) NOT NULL AUTO_INCREMENT PRIMARY KEY,
                user_id int(11) NOT NULL,
                token varchar(80) NOT NULL,
                expires_at datetime NOT NULL,
                used_at datetime DEFAULT NULL,
                created_at timestamp NOT NULL DEFAULT current_timestamp(),
                UNIQUE KEY uq_prt_token (token),
                KEY idx_prt_user_expires (user_id, expires_at),
                KEY idx_prt_expires (expires_at),
                KEY idx_prt_used (used_at),
                CONSTRAINT fk_prt_user FOREIGN KEY (user_id) REFERENCES usuarios (id_usuario) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
        ");
    } catch (Throwable $e) {
        $db->exec("
            CREATE TABLE IF NOT EXISTS password_reset_tokens (
                id bigint(20) NOT NULL AUTO_INCREMENT PRIMARY KEY,
                user_id int(11) NOT NULL,
                token varchar(80) NOT NULL,
                expires_at datetime NOT NULL,
                used_at datetime DEFAULT NULL,
                created_at timestamp NOT NULL DEFAULT current_timestamp(),
                UNIQUE KEY uq_prt_token (token),
                KEY idx_prt_user_expires (user_id, expires_at),
                KEY idx_prt_expires (expires_at),
                KEY idx_prt_used (used_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
        ");
    }
}

function ensureSystemMailSettingsSchema(PDO $db): void {
    $db->exec("
        CREATE TABLE IF NOT EXISTS system_mail_settings (
            id int(11) NOT NULL PRIMARY KEY,
            is_active tinyint(1) NOT NULL DEFAULT 0,
            from_name varchar(120) DEFAULT NULL,
            from_email varchar(180) DEFAULT NULL,
            smtp_host varchar(180) DEFAULT NULL,
            smtp_port int(11) DEFAULT NULL,
            smtp_user varchar(180) DEFAULT NULL,
            smtp_pass varchar(255) DEFAULT NULL,
            smtp_secure varchar(10) DEFAULT NULL,
            smtp_timeout int(11) DEFAULT 15,
            allow_password_recovery tinyint(1) NOT NULL DEFAULT 1,
            allow_notifications tinyint(1) NOT NULL DEFAULT 0,
            updated_at timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
    ");
    $db->exec("INSERT IGNORE INTO system_mail_settings (id) VALUES (1)");

    $columns = [
        'is_active' => "ALTER TABLE system_mail_settings ADD COLUMN is_active tinyint(1) NOT NULL DEFAULT 0",
        'from_name' => "ALTER TABLE system_mail_settings ADD COLUMN from_name varchar(120) DEFAULT NULL",
        'from_email' => "ALTER TABLE system_mail_settings ADD COLUMN from_email varchar(180) DEFAULT NULL",
        'smtp_host' => "ALTER TABLE system_mail_settings ADD COLUMN smtp_host varchar(180) DEFAULT NULL",
        'smtp_port' => "ALTER TABLE system_mail_settings ADD COLUMN smtp_port int(11) DEFAULT NULL",
        'smtp_user' => "ALTER TABLE system_mail_settings ADD COLUMN smtp_user varchar(180) DEFAULT NULL",
        'smtp_pass' => "ALTER TABLE system_mail_settings ADD COLUMN smtp_pass varchar(255) DEFAULT NULL",
        'smtp_secure' => "ALTER TABLE system_mail_settings ADD COLUMN smtp_secure varchar(10) DEFAULT NULL",
        'smtp_timeout' => "ALTER TABLE system_mail_settings ADD COLUMN smtp_timeout int(11) DEFAULT 15",
        'allow_password_recovery' => "ALTER TABLE system_mail_settings ADD COLUMN allow_password_recovery tinyint(1) NOT NULL DEFAULT 1",
        'allow_notifications' => "ALTER TABLE system_mail_settings ADD COLUMN allow_notifications tinyint(1) NOT NULL DEFAULT 0",
        'updated_at' => "ALTER TABLE system_mail_settings ADD COLUMN updated_at timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()",
    ];
    foreach ($columns as $name => $sql) {
        try {
            $exists = (bool)$db->query("SHOW COLUMNS FROM system_mail_settings LIKE " . $db->quote($name))->fetch(PDO::FETCH_ASSOC);
            if (!$exists) $db->exec($sql);
        } catch (Throwable $e) {
        }
    }
}

function ensureEmailLogsSchema(PDO $db): void {
    try {
        $db->exec("
            CREATE TABLE IF NOT EXISTS email_logs (
                id bigint(20) NOT NULL AUTO_INCREMENT PRIMARY KEY,
                destinatario varchar(180) NOT NULL,
                asunto varchar(255) NOT NULL,
                tipo varchar(30) NOT NULL,
                estado varchar(12) NOT NULL,
                fecha timestamp NOT NULL DEFAULT current_timestamp(),
                KEY idx_email_logs_destinatario (destinatario),
                KEY idx_email_logs_tipo_fecha (tipo, fecha),
                KEY idx_email_logs_estado_fecha (estado, fecha),
                KEY idx_email_logs_fecha (fecha)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
        ");
    } catch (Throwable $e) {
        try {
            $db->exec("
                CREATE TABLE IF NOT EXISTS email_logs (
                    id bigint(20) NOT NULL AUTO_INCREMENT PRIMARY KEY,
                    destinatario varchar(180) NOT NULL,
                    asunto varchar(255) NOT NULL,
                    tipo varchar(30) NOT NULL,
                    estado varchar(12) NOT NULL,
                    fecha timestamp NOT NULL DEFAULT current_timestamp()
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
            ");
        } catch (Throwable $e2) {
        }
    }
}

function ensureUserEmailColumnsSchema(PDO $db): void {
    if (dbTableExists($db, 'usuarios') && !dbColumnExists($db, 'usuarios', 'email')) {
        try {
            $db->exec("ALTER TABLE usuarios ADD COLUMN email varchar(100) DEFAULT NULL");
        } catch (Throwable $e) {
        }
    }

    if (dbTableExists($db, 'alumnos') && !dbColumnExists($db, 'alumnos', 'email')) {
        try {
            $db->exec("ALTER TABLE alumnos ADD COLUMN email varchar(100) DEFAULT NULL");
        } catch (Throwable $e) {
        }
        try {
            $db->exec("ALTER TABLE alumnos ADD KEY idx_alumnos_email (email)");
        } catch (Throwable $e) {
        }
    }

    if (dbTableExists($db, 'profesores') && !dbColumnExists($db, 'profesores', 'email')) {
        try {
            $db->exec("ALTER TABLE profesores ADD COLUMN email varchar(100) DEFAULT NULL");
        } catch (Throwable $e) {
        }
        try {
            $db->exec("ALTER TABLE profesores ADD KEY idx_profesores_email (email)");
        } catch (Throwable $e) {
        }
    }
}

function ensureUsuariosAuthSchema(PDO $db): void {
    if (!dbTableExists($db, 'usuarios')) return;
    if (!dbColumnExists($db, 'usuarios', 'rut_limpio')) {
        try {
            $db->exec("ALTER TABLE usuarios ADD COLUMN rut_limpio varchar(12) DEFAULT NULL");
        } catch (Throwable $e) {
        }
        try {
            $db->exec("ALTER TABLE usuarios ADD KEY idx_usuarios_rut_limpio (rut_limpio)");
        } catch (Throwable $e) {
        }
    }
    if (!dbColumnExists($db, 'usuarios', 'estado')) {
        try {
            $db->exec("ALTER TABLE usuarios ADD COLUMN estado tinyint(1) NOT NULL DEFAULT 1");
        } catch (Throwable $e) {
        }
        try {
            $db->exec("ALTER TABLE usuarios ADD KEY idx_usuarios_estado (estado)");
        } catch (Throwable $e) {
        }
    }
}

function ensureUsuarioRolesSchema(PDO $db): void {
    ensureUsuariosAuthSchema($db);
    if (!dbTableExists($db, 'usuarios') || !dbTableExists($db, 'roles')) return;
    try {
        $db->exec("
            CREATE TABLE IF NOT EXISTS usuario_roles (
                usuario_id int(11) NOT NULL,
                rol_id int(11) NOT NULL,
                creado_en timestamp NOT NULL DEFAULT current_timestamp(),
                PRIMARY KEY (usuario_id, rol_id),
                KEY idx_usuario_roles_rol (rol_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
        ");
    } catch (Throwable $e) {
        return;
    }
    try {
        $db->exec("INSERT IGNORE INTO usuario_roles (usuario_id, rol_id) SELECT id_usuario, id_rol FROM usuarios WHERE id_rol IS NOT NULL");
    } catch (Throwable $e) {
    }
}

function actGetRoleLabel(int $rolId): string {
    if ($rolId === 1) return 'Administrador';
    if ($rolId === 2) return 'Administrador';
    if ($rolId === 3) return 'Docente';
    if ($rolId === 4) return 'Estudiante';
    if ($rolId === 5) return 'Apoderado';
    return 'Usuario';
}

function actGetUserRoleIds(PDO $db, int $userId): array {
    if ($userId <= 0) return [];
    $roles = [];
    if (dbTableExists($db, 'usuario_roles')) {
        try {
            $st = $db->prepare("SELECT rol_id FROM usuario_roles WHERE usuario_id = :u ORDER BY rol_id ASC");
            $st->execute([':u' => $userId]);
            $roles = array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN) ?: []);
        } catch (Throwable $e) {
            $roles = [];
        }
    }
    if (empty($roles) && dbTableExists($db, 'usuarios')) {
        try {
            $st = $db->prepare("SELECT id_rol FROM usuarios WHERE id_usuario = :u LIMIT 1");
            $st->execute([':u' => $userId]);
            $rid = (int)($st->fetchColumn() ?: 0);
            if ($rid > 0) $roles = [$rid];
        } catch (Throwable $e) {
        }
    }
    $roles = array_values(array_unique(array_filter(array_map('intval', $roles), static function ($v) { return $v > 0; })));
    sort($roles);
    return $roles;
}

function ensureScheduledEmailsSchema(PDO $db): void {
    try {
        $db->exec("
            CREATE TABLE IF NOT EXISTS scheduled_emails (
                id bigint(20) NOT NULL AUTO_INCREMENT PRIMARY KEY,
                creado_por int(11) DEFAULT NULL,
                grupo varchar(30) NOT NULL,
                curso_id int(11) DEFAULT NULL,
                lista_manual text DEFAULT NULL,
                asunto varchar(255) NOT NULL,
                mensaje text NOT NULL,
                scheduled_at datetime NOT NULL,
                estado varchar(20) NOT NULL DEFAULT 'programado',
                creado_en timestamp NOT NULL DEFAULT current_timestamp(),
                enviado_en datetime DEFAULT NULL,
                enviados_total int(11) NOT NULL DEFAULT 0,
                errores_total int(11) NOT NULL DEFAULT 0,
                KEY idx_scheduled_emails_estado_fecha (estado, scheduled_at),
                KEY idx_scheduled_emails_fecha (scheduled_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
        ");
    } catch (Throwable $e) {
        try {
            $db->exec("
                CREATE TABLE IF NOT EXISTS scheduled_emails (
                    id bigint(20) NOT NULL AUTO_INCREMENT PRIMARY KEY,
                    grupo varchar(30) NOT NULL,
                    asunto varchar(255) NOT NULL,
                    mensaje text NOT NULL,
                    scheduled_at datetime NOT NULL,
                    estado varchar(20) NOT NULL DEFAULT 'programado',
                    creado_en timestamp NOT NULL DEFAULT current_timestamp()
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
            ");
        } catch (Throwable $e2) {
        }
    }
}

function ensureUserNotificationStateSchema(PDO $db): void {
    try {
        $db->exec("
            CREATE TABLE IF NOT EXISTS user_notification_state (
                user_id int(11) NOT NULL PRIMARY KEY,
                last_seen_at datetime DEFAULT NULL,
                updated_at timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
        ");
    } catch (Throwable $e) {
        try {
            $db->exec("
                CREATE TABLE IF NOT EXISTS user_notification_state (
                    user_id int(11) NOT NULL PRIMARY KEY,
                    last_seen_at datetime DEFAULT NULL
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
            ");
        } catch (Throwable $e2) {
        }
    }
}

function getSystemMaintenanceSettings(PDO $db): array {
    $defaults = [
        'mantenimiento_activo' => 0,
        'mantenimiento_titulo' => 'Sistema en mantenimiento',
        'mantenimiento_mensaje' => "Estamos realizando mejoras para brindarte una mejor experiencia.\nEl sistema estará disponible nuevamente en breve.",
        'mantenimiento_contador' => 0,
        'mantenimiento_reapertura' => null,
    ];

    if (!dbTableExists($db, 'configuracion_sistema')) {
        return $defaults;
    }

    try {
        $row = $db->query("
            SELECT mantenimiento_activo, mantenimiento_titulo, mantenimiento_mensaje, mantenimiento_contador, mantenimiento_reapertura
            FROM configuracion_sistema
            WHERE id = 1
            LIMIT 1
        ")->fetch(PDO::FETCH_ASSOC);

        if (!$row) return $defaults;

        return [
            'mantenimiento_activo' => (int)($row['mantenimiento_activo'] ?? 0),
            'mantenimiento_titulo' => (string)($row['mantenimiento_titulo'] ?? $defaults['mantenimiento_titulo']),
            'mantenimiento_mensaje' => (string)($row['mantenimiento_mensaje'] ?? $defaults['mantenimiento_mensaje']),
            'mantenimiento_contador' => (int)($row['mantenimiento_contador'] ?? 0),
            'mantenimiento_reapertura' => $row['mantenimiento_reapertura'] ?? null,
        ];
    } catch (Throwable $e) {
        return $defaults;
    }
}

function isMaintenanceActive(PDO $db): bool {
    $s = getSystemMaintenanceSettings($db);
    return (int)($s['mantenimiento_activo'] ?? 0) === 1;
}

function checkUserActiveSessionGate(): void {
    if (PHP_SAPI === 'cli') return;
    if (session_status() !== PHP_SESSION_ACTIVE) return;
    $userId = (int)($_SESSION['user_id'] ?? 0);
    if ($userId <= 0) return;

    try {
        $db = getDatabaseConnection();
        if (!dbTableExists($db, 'usuarios') || !dbColumnExists($db, 'usuarios', 'estado')) return;

        $stmt = $db->prepare("SELECT estado FROM usuarios WHERE id_usuario = :id LIMIT 1");
        $stmt->execute([':id' => $userId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($row && isset($row['estado']) && (int)$row['estado'] === 0) {
            // Usuario deshabilitado
            $_SESSION = [];
            if (ini_get("session.use_cookies")) {
                $params = session_get_cookie_params();
                setcookie(session_name(), '', time() - 42000,
                    $params["path"], $params["domain"],
                    $params["secure"], $params["httponly"]
                );
            }
            session_destroy();

            $isAjax = isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower((string)$_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';
            $accept = strtolower((string)($_SERVER['HTTP_ACCEPT'] ?? ''));
            $wantsJson = str_contains($accept, 'application/json') || str_contains($accept, 'text/json');

            if ($isAjax || $wantsJson) {
                http_response_code(403);
                header('Content-Type: application/json; charset=UTF-8');
                echo json_encode([
                    'success' => false,
                    'error' => 'Su cuenta ha sido deshabilitada. Contacte al administrador.',
                    'disabled' => true
                ]);
                exit;
            }

            $scriptName = (string)($_SERVER['SCRIPT_NAME'] ?? '');
            $publicRoot = '';
            $pos = strpos($scriptName, '/public/');
            if ($pos !== false) {
                $publicRoot = substr($scriptName, 0, $pos + strlen('/public'));
            } else {
                $publicRoot = rtrim(str_replace('\\', '/', dirname($scriptName)), '/');
            }
            if ($publicRoot === '') $publicRoot = '/';
            $loginUrl = rtrim($publicRoot, '/') . '/index.php?error=cuenta_deshabilitada';

            header('Location: ' . $loginUrl);
            exit;
        }
    } catch (Throwable $e) {
    }
}

function enforceMaintenanceGate(): void {
    if (PHP_SAPI === 'cli') return;
    checkUserActiveSessionGate();

    if (defined('ACT_DISABLE_MAINTENANCE_GATE') && (bool)constant('ACT_DISABLE_MAINTENANCE_GATE')) return;
    if (!isset($_SERVER['SCRIPT_NAME'])) return;

    $script = basename((string)$_SERVER['SCRIPT_NAME']);
    if (in_array($script, ['mantenimiento.php', 'index.php', 'recuperar_password.php', 'reset_password.php', 'logout.php'], true)) {
        return;
    }

    try {
        $db = getDatabaseConnection();
        if (!dbTableExists($db, 'configuracion_sistema')) return;
        if (!isMaintenanceActive($db)) return;
    } catch (Throwable $e) {
        return;
    }

    $rol = 0;
    if (session_status() === PHP_SESSION_ACTIVE) {
        $rol = (int)($_SESSION['id_rol'] ?? 0);
    }
    if (in_array($rol, [1, 2], true)) return;

    $isAjax = isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower((string)$_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';
    $accept = strtolower((string)($_SERVER['HTTP_ACCEPT'] ?? ''));
    $wantsJson = str_contains($accept, 'application/json') || str_contains($accept, 'text/json');
    $uri = (string)($_SERVER['REQUEST_URI'] ?? '');
    $looksAjax = str_contains($uri, '/ajax/') || str_contains($uri, '/public/ajax/');

    if ($isAjax || $wantsJson || $looksAjax) {
        http_response_code(503);
        header('Content-Type: application/json; charset=UTF-8');
        echo json_encode([
            'success' => false,
            'maintenance' => true,
            'message' => 'Sistema en mantenimiento.',
        ]);
        exit;
    }

    $scriptName = (string)($_SERVER['SCRIPT_NAME'] ?? '');
    $publicRoot = '';
    $pos = strpos($scriptName, '/public/');
    if ($pos !== false) {
        $publicRoot = substr($scriptName, 0, $pos + strlen('/public'));
    } else {
        $publicRoot = rtrim(str_replace('\\', '/', dirname($scriptName)), '/');
    }
    if ($publicRoot === '') $publicRoot = '/';
    $maintenanceUrl = rtrim($publicRoot, '/') . '/mantenimiento.php';

    http_response_code(503);
    header('Location: ' . $maintenanceUrl);
    exit;
}

enforceMaintenanceGate();

function getActiveAcademicYear(PDO $db): int {
    if (dbTableExists($db, 'anios_lectivos')) {
        try {
            $val = $db->query("SELECT anio FROM anios_lectivos WHERE activo = 1 ORDER BY anio DESC LIMIT 1")->fetchColumn();
            $anio = (int)$val;
            if ($anio >= 2000 && $anio <= 2100) return $anio;
        } catch (Throwable $e) {
        }
    }
    return getConfiguredAcademicYear($db);
}

function getActiveAcademicYearId(PDO $db): ?int {
    ensureAnioLectivoSchema($db);
    ensureEstructuraAcademicaAnualSchema($db);
    $anio = getConfiguredAcademicYear($db);
    $stmt = $db->prepare("SELECT id_anio_lectivo, anio FROM anios_lectivos WHERE anio = :anio LIMIT 1");
    $stmt->execute([':anio' => $anio]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    if (!$row) {
        $ins = $db->prepare("INSERT INTO anios_lectivos (anio, nombre, activo) VALUES (:anio, :nombre, 1)");
        $ins->execute([':anio' => $anio, ':nombre' => (string)$anio]);
        $id = (int)$db->lastInsertId();
        $db->prepare("UPDATE anios_lectivos SET activo = 0 WHERE id_anio_lectivo <> :id")->execute([':id' => $id]);
        return $id > 0 ? $id : null;
    }

    $id = (int)($row['id_anio_lectivo'] ?? 0);
    if ($id <= 0) return null;
    $db->prepare("UPDATE anios_lectivos SET activo = (id_anio_lectivo = :id)")->execute([':id' => $id]);
    return $id;
}

function getAcademicYearId(PDO $db, int $anio): ?int {
    if (!dbTableExists($db, 'anios_lectivos')) return null;
    $stmt = $db->prepare("SELECT id_anio_lectivo FROM anios_lectivos WHERE anio = :anio LIMIT 1");
    $stmt->execute([':anio' => $anio]);
    $id = (int)($stmt->fetchColumn() ?: 0);
    return $id > 0 ? $id : null;
}

function getAlumnoCursoEnAnio(PDO $db, int $alumnoId, ?int $anioLectivoId): ?int {
    if ($anioLectivoId && dbTableExists($db, 'matriculas')) {
        $stmt = $db->prepare("SELECT id_curso FROM matriculas WHERE id_alumno = :id_alumno AND id_anio_lectivo = :id_anio LIMIT 1");
        $stmt->execute([':id_alumno' => $alumnoId, ':id_anio' => $anioLectivoId]);
        $idCurso = (int)($stmt->fetchColumn() ?: 0);
        if ($idCurso > 0) return $idCurso;
    }
    $stmt = $db->prepare("SELECT id_curso FROM alumnos WHERE id_alumno = :id_alumno LIMIT 1");
    $stmt->execute([':id_alumno' => $alumnoId]);
    $idCurso = (int)($stmt->fetchColumn() ?: 0);
    return $idCurso > 0 ? $idCurso : null;
}

function ensureInstitucionSchema(PDO $db): void {
    $db->exec("
        CREATE TABLE IF NOT EXISTS institucion (
            id int(11) NOT NULL PRIMARY KEY,
            nombre varchar(160) DEFAULT NULL,
            rbd varchar(30) DEFAULT NULL,
            direccion varchar(200) DEFAULT NULL,
            comuna varchar(120) DEFAULT NULL,
            ciudad varchar(120) DEFAULT NULL,
            region varchar(120) DEFAULT NULL,
            telefono varchar(40) DEFAULT NULL,
            email varchar(120) DEFAULT NULL,
            logo_url varchar(255) DEFAULT NULL,
            actualizado_en timestamp NULL DEFAULT NULL ON UPDATE current_timestamp()
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
    ");
    $db->exec("INSERT IGNORE INTO institucion (id) VALUES (1)");
}

function tryGetActiveAcademicYearId(PDO $db): ?int {
    if (!dbTableExists($db, 'anios_lectivos')) return null;
    $stmt = $db->query("SELECT id_anio_lectivo FROM anios_lectivos WHERE activo = 1 ORDER BY id_anio_lectivo DESC LIMIT 1");
    $id = (int)($stmt->fetchColumn() ?: 0);
    return $id > 0 ? $id : null;
}

function getSystemDiagnostics(PDO $db, ?int $anioLectivoId = null): array {
    ensureAnioLectivoSchema($db);
    ensureEstructuraAcademicaAnualSchema($db);
    ensureIndicadoresDepartamentoSchema($db);
    ensureInstitucionSchema($db);

    $anioConfigured = getConfiguredAcademicYear($db);
    $anioActivoId = $anioLectivoId ?: tryGetActiveAcademicYearId($db);
    $anioIdFallback = $anioActivoId ?: (getAcademicYearId($db, $anioConfigured) ?: null);

    $cursosBase = dbTableExists($db, 'cursos') ? (int)$db->query("SELECT COUNT(*) FROM cursos")->fetchColumn() : 0;
    $asignaturasTotal = dbTableExists($db, 'asignaturas') ? (int)$db->query("SELECT COUNT(*) FROM asignaturas")->fetchColumn() : 0;
    $departamentosTotal = dbTableExists($db, 'departamentos') ? (int)$db->query("SELECT COUNT(*) FROM departamentos WHERE estado = 1")->fetchColumn() : 0;
    $docentesTotal = dbTableExists($db, 'profesores') ? (int)$db->query("SELECT COUNT(*) FROM profesores")->fetchColumn() : 0;

    $alumnosTotal = 0;
    if (dbTableExists($db, 'alumnos')) {
        $alumnosTotal = dbColumnExists($db, 'alumnos', 'estado')
            ? (int)$db->query("SELECT COUNT(*) FROM alumnos WHERE estado = 1")->fetchColumn()
            : (int)$db->query("SELECT COUNT(*) FROM alumnos")->fetchColumn();
    }

    $seccionesAnio = 0;
    if ($anioIdFallback && dbTableExists($db, 'cursos_anio')) {
        $stmt = $db->prepare("SELECT COUNT(*) FROM cursos_anio WHERE id_anio_lectivo = :id");
        $stmt->execute([':id' => $anioIdFallback]);
        $seccionesAnio = (int)$stmt->fetchColumn();
    }

    $matriculas = 0;
    if ($anioIdFallback && dbTableExists($db, 'matriculas')) {
        $stmt = $db->prepare("SELECT COUNT(*) FROM matriculas WHERE id_anio_lectivo = :id");
        $stmt->execute([':id' => $anioIdFallback]);
        $matriculas = (int)$stmt->fetchColumn();
    }

    $indicadoresTotal = dbTableExists($db, 'indicadores') ? (int)$db->query("SELECT COUNT(*) FROM indicadores WHERE " . (dbColumnExists($db, 'indicadores', 'estado') ? "estado = 1" : "1=1"))->fetchColumn() : 0;

    $checks = [];
    $add = static function (array &$checks, string $key, string $estado, string $titulo, string $detalle, ?array $accion = null): void {
        $checks[] = [
            'key' => $key,
            'estado' => $estado,
            'titulo' => $titulo,
            'detalle' => $detalle,
            'accion' => $accion,
        ];
    };

    if ($anioActivoId) {
        $add($checks, 'anio_activo', 'correcto', 'Año académico activo', "Existe un año lectivo activo (ID: $anioActivoId).", [
            'label' => 'Ver Asistente',
            'url' => 'asistente_configuracion_academica.php?step=2',
        ]);
    } else {
        $add($checks, 'anio_activo', 'error_critico', 'Año académico activo', 'No existe un año lectivo activo. El sistema no puede operar sin año activo.', [
            'label' => 'Configurar año académico',
            'url' => 'asistente_configuracion_academica.php?step=2',
        ]);
    }

    if ($cursosBase > 0) {
        $add($checks, 'cursos_base', 'correcto', 'Cursos base creados', "Cursos base: $cursosBase.", [
            'label' => 'Ir a Cursos base',
            'url' => 'asistente_configuracion_academica.php?step=4',
        ]);
    } else {
        $add($checks, 'cursos_base', 'error_critico', 'Cursos base creados', 'No hay cursos base registrados.', [
            'label' => 'Crear cursos base',
            'url' => 'asistente_configuracion_academica.php?step=4',
        ]);
    }

    if (!$anioIdFallback) {
        $add($checks, 'secciones_anio', 'error_critico', 'Secciones del año', 'No se pudo determinar el año lectivo para validar secciones.', [
            'label' => 'Configurar año',
            'url' => 'asistente_configuracion_academica.php?step=2',
        ]);
    } elseif ($seccionesAnio > 0) {
        $add($checks, 'secciones_anio', 'correcto', 'Secciones del año', "Secciones del año: $seccionesAnio.", [
            'label' => 'Administrar secciones',
            'url' => 'asistente_configuracion_academica.php?step=5',
        ]);
    } else {
        $add($checks, 'secciones_anio', 'error_critico', 'Secciones del año', 'No hay secciones del año creadas para el año lectivo.', [
            'label' => 'Generar secciones',
            'url' => 'asistente_configuracion_academica.php?step=5',
        ]);
    }

    if ($asignaturasTotal <= 0) {
        $add($checks, 'asignaturas', 'error_critico', 'Asignaturas', 'No hay asignaturas registradas.', [
            'label' => 'Crear asignaturas',
            'url' => 'asistente_configuracion_academica.php?step=6',
        ]);
    } else {
        $sinDepto = null;
        if (dbColumnExists($db, 'asignaturas', 'departamento_id')) {
            $sinDepto = (int)$db->query("SELECT COUNT(*) FROM asignaturas WHERE departamento_id IS NULL")->fetchColumn();
        }
        if ($sinDepto === null) {
            $add($checks, 'asignaturas_depto', 'advertencia', 'Asignaturas con departamento', 'No existe el campo departamento_id en asignaturas.', [
                'label' => 'Configurar departamentos',
                'url' => 'asistente_configuracion_academica.php?step=7',
            ]);
        } elseif ($sinDepto > 0) {
            $add($checks, 'asignaturas_depto', 'advertencia', 'Asignaturas con departamento', "Asignaturas sin departamento: $sinDepto de $asignaturasTotal.", [
                'label' => 'Asignar departamentos',
                'url' => 'asistente_configuracion_academica.php?step=7',
            ]);
        } else {
            $add($checks, 'asignaturas_depto', 'correcto', 'Asignaturas con departamento', "Todas las asignaturas tienen departamento asignado ($asignaturasTotal).", [
                'label' => 'Ver departamentos',
                'url' => 'asistente_configuracion_academica.php?step=7',
            ]);
        }
    }

    $seccionesSinMalla = null;
    if ($anioIdFallback && dbTableExists($db, 'cursos_anio') && dbTableExists($db, 'curso_asignatura_anio')) {
        $stmt = $db->prepare("
            SELECT COUNT(*) AS total
            FROM cursos_anio ca
            WHERE ca.id_anio_lectivo = :id_anio
              AND NOT EXISTS (
                SELECT 1
                FROM curso_asignatura_anio caa
                WHERE caa.id_curso = ca.id_curso
                  AND caa.id_anio_lectivo = ca.id_anio_lectivo
                  AND caa.activa = 1
              )
        ");
        $stmt->execute([':id_anio' => $anioIdFallback]);
        $seccionesSinMalla = (int)$stmt->fetchColumn();
    }
    if ($seccionesSinMalla === null) {
        $add($checks, 'malla_activa', 'advertencia', 'Malla académica activa por sección', 'No se pudo validar la malla anual (tablas no disponibles).', [
            'label' => 'Configurar malla',
            'url' => 'asistente_configuracion_academica.php?step=8',
        ]);
    } elseif ($seccionesSinMalla > 0) {
        $add($checks, 'malla_activa', 'error_critico', 'Malla académica activa por sección', "Secciones sin malla activa: $seccionesSinMalla.", [
            'label' => 'Configurar malla',
            'url' => 'asistente_configuracion_academica.php?step=8',
        ]);
    } else {
        $add($checks, 'malla_activa', 'correcto', 'Malla académica activa por sección', 'Todas las secciones tienen malla activa.', [
            'label' => 'Ver malla',
            'url' => 'asistente_configuracion_academica.php?step=8',
        ]);
    }

    $asignaturasSinDocente = null;
    if ($anioIdFallback && dbTableExists($db, 'curso_asignatura_anio') && dbTableExists($db, 'profesor_curso_asignatura')) {
        $stmt = $db->prepare("
            SELECT COUNT(*) AS total
            FROM curso_asignatura_anio caa
            WHERE caa.id_anio_lectivo = :id_anio
              AND caa.activa = 1
              AND NOT EXISTS (
                SELECT 1
                FROM profesor_curso_asignatura pca
                WHERE pca.id_curso = caa.id_curso
                  AND pca.id_asignatura = caa.id_asignatura
                  AND pca.id_anio_lectivo = caa.id_anio_lectivo
              )
        ");
        $stmt->execute([':id_anio' => $anioIdFallback]);
        $asignaturasSinDocente = (int)$stmt->fetchColumn();
    }
    if ($asignaturasSinDocente === null) {
        $add($checks, 'docentes_asignados', 'advertencia', 'Docentes asignados por asignatura', 'No se pudo validar asignaciones docentes.', [
            'label' => 'Asignar docentes',
            'url' => 'asistente_configuracion_academica.php?step=10',
        ]);
    } elseif ($asignaturasSinDocente > 0) {
        $add($checks, 'docentes_asignados', 'advertencia', 'Docentes asignados por asignatura', "Asignaturas activas sin docente: $asignaturasSinDocente.", [
            'label' => 'Asignar docentes',
            'url' => 'asistente_configuracion_academica.php?step=10',
        ]);
    } else {
        $add($checks, 'docentes_asignados', 'correcto', 'Docentes asignados por asignatura', 'Todas las asignaturas activas tienen docente asignado.', [
            'label' => 'Ver asignaciones',
            'url' => 'asistente_configuracion_academica.php?step=10',
        ]);
    }

    $seccionesSinJefe = null;
    if ($anioIdFallback && dbTableExists($db, 'cursos_anio')) {
        $stmt = $db->prepare("SELECT COUNT(*) FROM cursos_anio WHERE id_anio_lectivo = :id AND (id_profesor_jefe IS NULL OR id_profesor_jefe = 0)");
        $stmt->execute([':id' => $anioIdFallback]);
        $seccionesSinJefe = (int)$stmt->fetchColumn();
    }
    if ($seccionesSinJefe === null) {
        $add($checks, 'docente_jefe', 'advertencia', 'Secciones con docente jefe', 'No se pudo validar docente jefe por sección.', [
            'label' => 'Asignar docente jefe',
            'url' => 'asistente_configuracion_academica.php?step=11',
        ]);
    } elseif ($seccionesSinJefe > 0) {
        $add($checks, 'docente_jefe', 'advertencia', 'Secciones con docente jefe', "Secciones sin docente jefe: $seccionesSinJefe.", [
            'label' => 'Asignar docente jefe',
            'url' => 'asistente_configuracion_academica.php?step=11',
        ]);
    } else {
        $add($checks, 'docente_jefe', 'correcto', 'Secciones con docente jefe', 'Todas las secciones tienen docente jefe asignado.', [
            'label' => 'Ver secciones',
            'url' => 'asistente_configuracion_academica.php?step=11',
        ]);
    }

    if (!$anioIdFallback) {
        $add($checks, 'matriculas', 'advertencia', 'Estudiantes matriculados', 'No se pudo validar matrículas por año.', [
            'label' => 'Importar usuarios',
            'url' => 'asistente_configuracion_academica.php?step=9',
        ]);
    } elseif ($matriculas > 0) {
        $add($checks, 'matriculas', 'correcto', 'Estudiantes matriculados', "Matrículas del año: $matriculas.", [
            'label' => 'Ver matrícula',
            'url' => 'asistente_configuracion_academica.php?step=9',
        ]);
    } else {
        $estado = $alumnosTotal > 0 ? 'advertencia' : 'advertencia';
        $add($checks, 'matriculas', $estado, 'Estudiantes matriculados', 'No hay matrículas registradas para el año lectivo.', [
            'label' => 'Importar/matricular',
            'url' => 'asistente_configuracion_academica.php?step=9',
        ]);
    }

    if (dbTableExists($db, 'apoderados') && dbTableExists($db, 'alumno_apoderado') && $anioIdFallback && dbTableExists($db, 'matriculas')) {
        $stmt = $db->prepare("
            SELECT COUNT(DISTINCT m.id_alumno) AS total
            FROM matriculas m
            LEFT JOIN alumno_apoderado aa ON aa.id_alumno = m.id_alumno
            WHERE m.id_anio_lectivo = :id_anio
              AND aa.id IS NULL
        ");
        $stmt->execute([':id_anio' => $anioIdFallback]);
        $sinApoderado = (int)$stmt->fetchColumn();
        if ($sinApoderado > 0) {
            $add($checks, 'apoderados', 'advertencia', 'Apoderados vinculados', "Estudiantes matriculados sin apoderado vinculado: $sinApoderado.", [
                'label' => 'Cargar apoderados',
                'url' => 'asistente_configuracion_academica.php?step=9',
            ]);
        } else {
            $add($checks, 'apoderados', 'correcto', 'Apoderados vinculados', 'Todos los estudiantes matriculados tienen apoderado vinculado.', [
                'label' => 'Ver carga',
                'url' => 'asistente_configuracion_academica.php?step=9',
            ]);
        }
    } else {
        $add($checks, 'apoderados', 'advertencia', 'Apoderados vinculados', 'No se pudo validar apoderados (tablas no disponibles o sin año).', [
            'label' => 'Cargar apoderados',
            'url' => 'asistente_configuracion_academica.php?step=9',
        ]);
    }

    $deptosSinIndicadores = null;
    if (dbTableExists($db, 'departamentos') && dbTableExists($db, 'departamento_indicador')) {
        $deptosSinIndicadores = (int)$db->query("
            SELECT COUNT(*) AS total
            FROM departamentos d
            WHERE d.estado = 1
              AND NOT EXISTS (
                SELECT 1
                FROM departamento_indicador di
                WHERE di.departamento_id = d.id
                  AND di.activo = 1
              )
        ")->fetchColumn();
    }
    if ($deptosSinIndicadores === null) {
        $add($checks, 'indicadores_depto', 'advertencia', 'Indicadores por departamento', 'No se pudo validar indicadores por departamento.', [
            'label' => 'Configurar indicadores',
            'url' => 'asistente_configuracion_academica.php?step=12',
        ]);
    } elseif ($deptosSinIndicadores > 0) {
        $add($checks, 'indicadores_depto', 'advertencia', 'Indicadores por departamento', "Departamentos sin indicadores: $deptosSinIndicadores.", [
            'label' => 'Configurar indicadores',
            'url' => 'asistente_configuracion_academica.php?step=12',
        ]);
    } else {
        $add($checks, 'indicadores_depto', 'correcto', 'Indicadores por departamento', 'Todos los departamentos activos tienen indicadores.', [
            'label' => 'Ver indicadores',
            'url' => 'asistente_configuracion_academica.php?step=12',
        ]);
    }

    $duplicados = [];
    if (dbTableExists($db, 'alumnos')) {
        $stmt = $db->query("SELECT rut, COUNT(*) c FROM alumnos WHERE rut IS NOT NULL AND rut <> '' GROUP BY rut HAVING c > 1 LIMIT 5");
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $duplicados[] = "RUT alumno duplicado: " . (string)$row['rut'] . " (" . (string)$row['c'] . ")";
        }
    }
    if (dbTableExists($db, 'profesores')) {
        $stmt = $db->query("SELECT rut, COUNT(*) c FROM profesores WHERE rut IS NOT NULL AND rut <> '' GROUP BY rut HAVING c > 1 LIMIT 5");
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $duplicados[] = "RUT docente duplicado: " . (string)$row['rut'] . " (" . (string)$row['c'] . ")";
        }
    }
    if ($anioIdFallback && dbTableExists($db, 'profesor_curso_asignatura') && dbColumnExists($db, 'profesor_curso_asignatura', 'id_anio_lectivo')) {
        $stmt = $db->prepare("
            SELECT COUNT(*) AS total
            FROM (
                SELECT id_profesor, id_curso, id_asignatura, id_anio_lectivo, COUNT(*) c
                FROM profesor_curso_asignatura
                WHERE id_anio_lectivo = :id_anio
                GROUP BY id_profesor, id_curso, id_asignatura, id_anio_lectivo
                HAVING c > 1
            ) t
        ");
        $stmt->execute([':id_anio' => $anioIdFallback]);
        $dupPca = (int)$stmt->fetchColumn();
        if ($dupPca > 0) $duplicados[] = "Asignaciones docentes duplicadas en el año: $dupPca";
    }

    if (count($duplicados) > 0) {
        $add($checks, 'inconsistencias', 'advertencia', 'Duplicados o inconsistencias', implode(' · ', $duplicados), [
            'label' => 'Revisar diagnóstico',
            'url' => 'diagnostico_sistema.php',
        ]);
    } else {
        $add($checks, 'inconsistencias', 'correcto', 'Duplicados o inconsistencias', 'No se detectaron duplicados comunes.', [
            'label' => 'Ver diagnóstico',
            'url' => 'diagnostico_sistema.php',
        ]);
    }

    return [
        'anio' => [
            'configurado' => $anioConfigured,
            'id_activo' => $anioActivoId,
            'id_para_validacion' => $anioIdFallback,
        ],
        'summary' => [
            'cursos_base' => $cursosBase,
            'secciones_anio' => $seccionesAnio,
            'asignaturas' => $asignaturasTotal,
            'departamentos' => $departamentosTotal,
            'docentes' => $docentesTotal,
            'alumnos' => $alumnosTotal,
            'matriculas' => $matriculas,
            'indicadores' => $indicadoresTotal,
        ],
        'checks' => $checks,
    ];
}
