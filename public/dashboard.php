<?php
session_start();
$pagina = 'dashboard';

if (!isset($_SESSION['user_id'])) {
    header("Location: index.php");
    exit;
}

$rolesDisponibles = $_SESSION['roles_disponibles'] ?? null;
if (is_array($rolesDisponibles) && count($rolesDisponibles) > 1 && !isset($_SESSION['rol_activo'])) {
    require_once '../config/database.php';
    $rolesDisponibles = array_values(array_unique(array_map('intval', $rolesDisponibles)));
    $rolesDisponibles = array_values(array_filter($rolesDisponibles, static function ($v) { return $v > 0; }));
    sort($rolesDisponibles);
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">';
    echo '<title>Selecciona tu perfil</title>';
    echo '<link href="assets/css/bootstrap.min.css" rel="stylesheet">';
    echo '<link href="assets/css/style.css" rel="stylesheet">';
    echo '<style>body{background:#0b1220;color:#0f172a;font-family:Inter,system-ui,-apple-system,Segoe UI,Roboto,Arial,sans-serif}';
    echo '.wrap{min-height:100vh;display:flex;align-items:center;justify-content:center;padding:24px}';
    echo '.cardx{max-width:760px;width:100%;background:#fff;border-radius:22px;box-shadow:0 22px 60px rgba(0,0,0,.35);padding:20px}';
    echo '.grid{display:grid;gap:12px;grid-template-columns:repeat(auto-fit,minmax(220px,1fr))}';
    echo '.role{border:1px solid rgba(15,23,42,.10);border-radius:18px;padding:16px;text-align:left;background:linear-gradient(180deg,#fff,rgba(248,250,252,.95));}';
    echo '.role h3{font-size:16px;margin:0 0 6px;font-weight:800}';
    echo '.role p{margin:0;color:rgba(15,23,42,.7);font-size:13px;line-height:1.35}';
    echo '.btnrole{margin-top:12px;border-radius:14px;font-weight:800}';
    echo '</style></head><body><div class="wrap"><div class="cardx">';
    echo '<div class="d-flex align-items-center gap-3 mb-3">';
    echo '<img src="assets/images/insignia.png" alt="Logo" style="width:38px;height:38px">';
    echo '<div><div class="fw-bold" style="font-size:18px">Selecciona tu perfil</div><div class="text-muted" style="font-size:13px">Puedes cambiarlo después sin cerrar sesión.</div></div>';
    echo '</div><div class="grid">';
    foreach ($rolesDisponibles as $rid) {
        $label = htmlspecialchars(actGetRoleLabel((int)$rid), ENT_QUOTES, 'UTF-8');
        $desc = 'Accede a tu panel y funcionalidades.';
        if ((int)$rid === 3) $desc = 'Registro actitudinal, informes y reportes por curso.';
        if (in_array((int)$rid, [1, 2], true)) $desc = 'Gestión del sistema, configuración y reportes.';
        if ((int)$rid === 4) $desc = 'Revisa tus evaluaciones, evolución y observaciones.';
        if ((int)$rid === 5) $desc = 'Revisa el seguimiento de tus estudiantes asociados.';
        $return = (in_array((int)$rid, [4, 5], true)) ? 'portal.php' : 'dashboard.php';
        echo '<div class="role">';
        echo '<h3>' . $label . '</h3>';
        echo '<p>' . htmlspecialchars($desc, ENT_QUOTES, 'UTF-8') . '</p>';
        echo '<form method="POST" action="cambiar_rol.php" class="mt-2">';
        echo '<input type="hidden" name="rol_id" value="' . (int)$rid . '">';
        echo '<input type="hidden" name="return" value="' . htmlspecialchars($return, ENT_QUOTES, 'UTF-8') . '">';
        echo '<button type="submit" class="btn btn-primary w-100 btnrole">Ingresar</button>';
        echo '</form></div>';
    }
    echo '</div><div class="mt-3 d-flex justify-content-between flex-wrap gap-2">';
    echo '<a class="btn btn-outline-secondary" style="border-radius:14px" href="logout.php">Cerrar sesión</a>';
    echo '</div></div></div></body></html>';
    exit;
}

$rolActivo = isset($_SESSION['rol_activo']) ? (int)$_SESSION['rol_activo'] : 0;
if ($rolActivo > 0) {
    $_SESSION['id_rol'] = $rolActivo;
    $_SESSION['rol'] = $rolActivo;
}
if (in_array((int)($_SESSION['id_rol'] ?? 0), [4, 5], true)) {
    header("Location: portal.php");
    exit;
}

$username = $_SESSION['username'] ?? 'Invitado';

require_once '../config/database.php';

try {
    // Establecer conexión PDO
    $conexion = getDatabaseConnection();

    if (in_array((int)($_SESSION['id_rol'] ?? 0), [1, 2], true) && !isset($_GET['skip_wizard'])) {
        try {
            $conexion->exec("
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
            $conexion->exec("INSERT IGNORE INTO configuracion_academica (id) VALUES (1)");

            $wizardCompletado = (int)$conexion->query("SELECT wizard_completado FROM configuracion_academica WHERE id = 1")->fetchColumn();
            if ($wizardCompletado === 0) {
                $cursos = (int)$conexion->query("SELECT COUNT(*) FROM cursos")->fetchColumn();
                $profesores = (int)$conexion->query("SELECT COUNT(*) FROM profesores")->fetchColumn();
                $alumnos = (int)$conexion->query("SELECT COUNT(*) FROM alumnos")->fetchColumn();
                if ($cursos === 0 && $profesores === 0 && $alumnos === 0) {
                    header("Location: asistente_configuracion_academica.php");
                    exit;
                }
            }
        } catch (Throwable $e) {
            error_log('[ACT][dashboard] Wizard/configuracion_academica falló: ' . $e->getMessage());
            $_SESSION['act_flash_error'] = 'No se pudo inicializar el asistente de configuración académica. La plataforma seguirá funcionando normalmente.';
        }
    }

    // Obtener estadísticas principales
    $stats = [];
    
    $mes_actual = (int)date('n');
    $anio_actual = (int)date('Y');
    $anio_activo = getActiveAcademicYear($conexion);
    $mes_mostrar = $mes_actual;
    $anio_mostrar = $anio_activo;

    $mes_param = filter_input(INPUT_GET, 'mes', FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 1, 'max_range' => 12]
    ]);
    $anio_param = filter_input(INPUT_GET, 'anio', FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 2000, 'max_range' => 2100]
    ]);
    $anio_comparar_param = filter_input(INPUT_GET, 'anio_comparar', FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 2000, 'max_range' => 2100]
    ]);

    if ($mes_param) {
        $mes_mostrar = $mes_param;
    }
    if ($anio_param) {
        $anio_mostrar = $anio_param;
    }

    $mes_mostrar = (string)(int)$mes_mostrar;
    $anio_mostrar = (int)$anio_mostrar;
    $anio_comparar = null;
    if ($anio_comparar_param && (int)$anio_comparar_param !== (int)$anio_mostrar) {
        $anio_comparar = (int)$anio_comparar_param;
    }

    $anio_lectivo_id_mostrar = getAcademicYearId($conexion, $anio_mostrar);
    if (!$anio_lectivo_id_mostrar && $anio_mostrar === $anio_activo) {
        $anio_lectivo_id_mostrar = getActiveAcademicYearId($conexion);
    }
    $anio_lectivo_id_comparar = $anio_comparar ? getAcademicYearId($conexion, $anio_comparar) : null;

    $matriculasTableExists = dbTableExists($conexion, 'matriculas');
    $usarMatriculasMostrar = false;
    if ($anio_lectivo_id_mostrar && $matriculasTableExists) {
        $stMat = $conexion->prepare("SELECT COUNT(*) FROM matriculas WHERE id_anio_lectivo = :id");
        $stMat->execute([':id' => (int)$anio_lectivo_id_mostrar]);
        $usarMatriculasMostrar = ((int)($stMat->fetchColumn() ?: 0)) > 0;
    }
    $usarMatriculasComparar = false;
    if ($anio_lectivo_id_comparar && $matriculasTableExists) {
        $stMat = $conexion->prepare("SELECT COUNT(*) FROM matriculas WHERE id_anio_lectivo = :id");
        $stMat->execute([':id' => (int)$anio_lectivo_id_comparar]);
        $usarMatriculasComparar = ((int)($stMat->fetchColumn() ?: 0)) > 0;
    }

    $stmt_anios = $conexion->query("SELECT DISTINCT anio FROM evaluaciones_alumnos ORDER BY anio DESC");
    $anios_disponibles = array_map('intval', $stmt_anios->fetchAll(PDO::FETCH_COLUMN) ?: []);
    $anios_disponibles[] = (int)$anio_actual;
    $anios_disponibles[] = (int)$anio_actual - 1;
    $anios_disponibles = array_values(array_unique($anios_disponibles));
    rsort($anios_disponibles);

    // Total de estudiantes (solo activos del año lectivo mostrado)
    if ($usarMatriculasMostrar) {
        $stmt = $conexion->prepare("
            SELECT COUNT(DISTINCT a.id_alumno) AS total
            FROM matriculas m
            INNER JOIN alumnos a ON a.id_alumno = m.id_alumno
            WHERE m.id_anio_lectivo = :id_anio
              AND a.estado = 1
        ");
        $stmt->execute(['id_anio' => $anio_lectivo_id_mostrar]);
        $stats['estudiantes'] = (int)$stmt->fetchColumn();
    } else {
        $query = "SELECT COUNT(*) as total FROM alumnos WHERE estado = 1";
        $stmt = $conexion->query($query);
        $stats['estudiantes'] = (int)($stmt->fetch(PDO::FETCH_ASSOC)['total'] ?? 0);
    }

    // Total de estudiantes evaluados
    if ($usarMatriculasMostrar) {
        $query = "
            SELECT COUNT(DISTINCT ea.id_alumno) AS total
            FROM evaluaciones_alumnos ea
            INNER JOIN alumnos a ON ea.id_alumno = a.id_alumno
            INNER JOIN matriculas m ON m.id_alumno = a.id_alumno
                AND m.id_curso = ea.id_curso
                AND m.id_anio_lectivo = :id_anio_lectivo
            WHERE ea.mes = :mes
              AND ea.anio = :anio
              AND a.estado = 1
        ";
        $stmt = $conexion->prepare($query);
        $stmt->execute(['mes' => $mes_mostrar, 'anio' => $anio_mostrar, 'id_anio_lectivo' => $anio_lectivo_id_mostrar]);
        $stats['evaluaciones'] = (int)$stmt->fetchColumn();
    } else {
        $query = "SELECT COUNT(DISTINCT ea.id_alumno) as total 
                  FROM evaluaciones_alumnos ea
                  INNER JOIN alumnos a ON ea.id_alumno = a.id_alumno
                  WHERE ea.mes = :mes 
                  AND ea.anio = :anio
                  AND a.estado = 1";
        $stmt = $conexion->prepare($query);
        $stmt->execute(['mes' => $mes_mostrar, 'anio' => $anio_mostrar]);
        $stats['evaluaciones'] = (int)($stmt->fetch(PDO::FETCH_ASSOC)['total'] ?? 0);
    }

    // Evaluaciones pendientes (solo estudiantes habilitados menos evaluados)
    if ($usarMatriculasMostrar) {
        $query = "
            SELECT COUNT(m.id_alumno) AS total
            FROM matriculas m
            INNER JOIN alumnos a ON a.id_alumno = m.id_alumno
            LEFT JOIN (
                SELECT DISTINCT id_alumno
                FROM evaluaciones_alumnos
                WHERE mes = :mes AND anio = :anio
            ) e ON m.id_alumno = e.id_alumno
            WHERE m.id_anio_lectivo = :id_anio
              AND a.estado = 1
              AND e.id_alumno IS NULL
        ";
        $stmt = $conexion->prepare($query);
        $stmt->execute(['mes' => $mes_mostrar, 'anio' => $anio_mostrar, 'id_anio' => $anio_lectivo_id_mostrar]);
        $stats['pendientes'] = (int)$stmt->fetchColumn();
    } else {
        $query = "SELECT COUNT(a.id_alumno) AS total 
                  FROM alumnos a
                  LEFT JOIN (
                      SELECT DISTINCT id_alumno 
                      FROM evaluaciones_alumnos 
                      WHERE mes = :mes AND anio = :anio
                  ) e ON a.id_alumno = e.id_alumno
                  WHERE a.estado = 1 AND e.id_alumno IS NULL";
        $stmt = $conexion->prepare($query);
        $stmt->execute(['mes' => $mes_mostrar, 'anio' => $anio_mostrar]);
        $stats['pendientes'] = (int)($stmt->fetch(PDO::FETCH_ASSOC)['total'] ?? 0);
    }

    $stats['bajo'] = 0;
    $stats['regular'] = 0;
    $stats['medio'] = 0;
    $stats['alto'] = 0;

    if ($usarMatriculasMostrar) {
        $query = "
            SELECT
                SUM(CASE WHEN ea.promedio_final >= 1.0 AND ea.promedio_final <= 3.9 THEN 1 ELSE 0 END) AS bajo,
                SUM(CASE WHEN ea.promedio_final >= 4.0 AND ea.promedio_final <= 4.9 THEN 1 ELSE 0 END) AS regular,
                SUM(CASE WHEN ea.promedio_final >= 5.0 AND ea.promedio_final <= 5.9 THEN 1 ELSE 0 END) AS medio,
                SUM(CASE WHEN ea.promedio_final >= 6.0 AND ea.promedio_final <= 7.0 THEN 1 ELSE 0 END) AS alto
            FROM evaluaciones_alumnos ea
            INNER JOIN alumnos a ON ea.id_alumno = a.id_alumno
            INNER JOIN matriculas m ON m.id_alumno = a.id_alumno
                AND m.id_curso = ea.id_curso
                AND m.id_anio_lectivo = :id_anio_lectivo
            WHERE ea.mes = :mes
              AND ea.anio = :anio
              AND a.estado = 1
              AND ea.promedio_final IS NOT NULL
        ";
        $stmt = $conexion->prepare($query);
        $stmt->execute(['mes' => $mes_mostrar, 'anio' => $anio_mostrar, 'id_anio_lectivo' => $anio_lectivo_id_mostrar]);
        $dist = $stmt->fetch(PDO::FETCH_ASSOC);
    } else {
        $query = "
            SELECT
                SUM(CASE WHEN ea.promedio_final >= 1.0 AND ea.promedio_final <= 3.9 THEN 1 ELSE 0 END) AS bajo,
                SUM(CASE WHEN ea.promedio_final >= 4.0 AND ea.promedio_final <= 4.9 THEN 1 ELSE 0 END) AS regular,
                SUM(CASE WHEN ea.promedio_final >= 5.0 AND ea.promedio_final <= 5.9 THEN 1 ELSE 0 END) AS medio,
                SUM(CASE WHEN ea.promedio_final >= 6.0 AND ea.promedio_final <= 7.0 THEN 1 ELSE 0 END) AS alto
            FROM evaluaciones_alumnos ea
            INNER JOIN alumnos a ON ea.id_alumno = a.id_alumno
            WHERE ea.mes = :mes
              AND ea.anio = :anio
              AND a.estado = 1
              AND ea.promedio_final IS NOT NULL
        ";
        $stmt = $conexion->prepare($query);
        $stmt->execute(['mes' => $mes_mostrar, 'anio' => $anio_mostrar]);
        $dist = $stmt->fetch(PDO::FETCH_ASSOC);
    }

    if ($dist) {
        $stats['bajo'] = (int)($dist['bajo'] ?? 0);
        $stats['regular'] = (int)($dist['regular'] ?? 0);
        $stats['medio'] = (int)($dist['medio'] ?? 0);
        $stats['alto'] = (int)($dist['alto'] ?? 0);
    }

    $stats_comparar = null;
    if ($anio_comparar) {
        $queryComparar = null;
        if ($usarMatriculasComparar) {
            $queryComparar = "
                SELECT
                    SUM(CASE WHEN ea.promedio_final >= 1.0 AND ea.promedio_final <= 3.9 THEN 1 ELSE 0 END) AS bajo,
                    SUM(CASE WHEN ea.promedio_final >= 4.0 AND ea.promedio_final <= 4.9 THEN 1 ELSE 0 END) AS regular,
                    SUM(CASE WHEN ea.promedio_final >= 5.0 AND ea.promedio_final <= 5.9 THEN 1 ELSE 0 END) AS medio,
                    SUM(CASE WHEN ea.promedio_final >= 6.0 AND ea.promedio_final <= 7.0 THEN 1 ELSE 0 END) AS alto
                FROM evaluaciones_alumnos ea
                INNER JOIN alumnos a ON ea.id_alumno = a.id_alumno
                INNER JOIN matriculas m ON m.id_alumno = a.id_alumno
                    AND m.id_curso = ea.id_curso
                    AND m.id_anio_lectivo = :id_anio_lectivo
                WHERE ea.mes = :mes
                  AND ea.anio = :anio
                  AND a.estado = 1
                  AND ea.promedio_final IS NOT NULL
            ";
        } else {
            $queryComparar = "
                SELECT
                    SUM(CASE WHEN ea.promedio_final >= 1.0 AND ea.promedio_final <= 3.9 THEN 1 ELSE 0 END) AS bajo,
                    SUM(CASE WHEN ea.promedio_final >= 4.0 AND ea.promedio_final <= 4.9 THEN 1 ELSE 0 END) AS regular,
                    SUM(CASE WHEN ea.promedio_final >= 5.0 AND ea.promedio_final <= 5.9 THEN 1 ELSE 0 END) AS medio,
                    SUM(CASE WHEN ea.promedio_final >= 6.0 AND ea.promedio_final <= 7.0 THEN 1 ELSE 0 END) AS alto
                FROM evaluaciones_alumnos ea
                INNER JOIN alumnos a ON ea.id_alumno = a.id_alumno
                WHERE ea.mes = :mes
                  AND ea.anio = :anio
                  AND a.estado = 1
                  AND ea.promedio_final IS NOT NULL
            ";
        }

        $params = ['mes' => $mes_mostrar, 'anio' => $anio_comparar];
        if ($usarMatriculasComparar && $anio_lectivo_id_comparar) {
            $params['id_anio_lectivo'] = $anio_lectivo_id_comparar;
        }
        $stmt = $conexion->prepare($queryComparar);
        $stmt->execute($params);
        $dist2 = $stmt->fetch(PDO::FETCH_ASSOC);

        $stats_comparar = [
            'bajo' => (int)($dist2['bajo'] ?? 0),
            'regular' => (int)($dist2['regular'] ?? 0),
            'medio' => (int)($dist2['medio'] ?? 0),
            'alto' => (int)($dist2['alto'] ?? 0),
        ];
    }

    // Guardar el mes y año para mostrar en el título
    $meses = [
        1 => 'Enero', 2 => 'Febrero', 3 => 'Marzo', 4 => 'Abril',
        5 => 'Mayo', 6 => 'Junio', 7 => 'Julio', 8 => 'Agosto',
        9 => 'Septiembre', 10 => 'Octubre', 11 => 'Noviembre', 12 => 'Diciembre'
    ];
    $stats['mes_nombre'] = $meses[$mes_mostrar];
    $stats['anio'] = $anio_mostrar;

    // Total de profesores
    $query = "SELECT COUNT(*) AS total FROM profesores p 
              INNER JOIN usuarios u ON p.id_usuario = u.id_usuario 
              WHERE u.id_rol = 3";
    $stmt = $conexion->query($query);
    $stats['profesores'] = $stmt->fetch(PDO::FETCH_ASSOC)['total'];

    // Total de cursos
    $query = "SELECT COUNT(*) AS total FROM cursos";
    $stmt = $conexion->query($query);
    $stats['cursos'] = $stmt->fetch(PDO::FETCH_ASSOC)['total'];

    // Total de asignaturas
    $query = "SELECT COUNT(*) AS total FROM asignaturas";
    $stmt = $conexion->query($query);
    $stats['asignaturas'] = $stmt->fetch(PDO::FETCH_ASSOC)['total'];

    $profesores = [];
    if ($usarMatriculasMostrar) {
        $query = "
            SELECT
                p.id_profesor,
                p.nombres,
                p.apellidos,
                u.imagen_perfil,
                COUNT(DISTINCT a.id_alumno) AS total_alumnos,
                COUNT(DISTINCT ea.id_alumno) AS total_evaluaciones
            FROM profesores p
            INNER JOIN usuarios u ON p.id_usuario = u.id_usuario
            LEFT JOIN profesor_curso_asignatura pca ON p.id_profesor = pca.id_profesor
            LEFT JOIN matriculas m ON m.id_curso = pca.id_curso AND m.id_anio_lectivo = :id_anio_lectivo
            LEFT JOIN alumnos a ON a.id_alumno = m.id_alumno AND a.estado = 1
            LEFT JOIN evaluaciones_alumnos ea ON ea.id_alumno = a.id_alumno
                AND ea.id_curso = pca.id_curso
                AND ea.id_asignatura = pca.id_asignatura
                AND ea.mes = :mes
                AND ea.anio = :anio
            WHERE u.id_rol = 3
            GROUP BY p.id_profesor, p.nombres, p.apellidos, u.imagen_perfil
            ORDER BY p.apellidos, p.nombres
        ";
        $stmt = $conexion->prepare($query);
        $stmt->execute(['mes' => $mes_mostrar, 'anio' => $anio_mostrar, 'id_anio_lectivo' => $anio_lectivo_id_mostrar]);
    } else {
        $query = "
            SELECT
                p.id_profesor,
                p.nombres,
                p.apellidos,
                u.imagen_perfil,
                COUNT(DISTINCT a.id_alumno) AS total_alumnos,
                COUNT(DISTINCT ea.id_alumno) AS total_evaluaciones
            FROM profesores p
            INNER JOIN usuarios u ON p.id_usuario = u.id_usuario
            LEFT JOIN profesor_curso_asignatura pca ON p.id_profesor = pca.id_profesor
            LEFT JOIN alumnos a ON a.id_curso = pca.id_curso AND a.estado = 1
            LEFT JOIN evaluaciones_alumnos ea ON ea.id_alumno = a.id_alumno
                AND ea.id_curso = pca.id_curso
                AND ea.id_asignatura = pca.id_asignatura
                AND ea.mes = :mes
                AND ea.anio = :anio
            WHERE u.id_rol = 3
            GROUP BY p.id_profesor, p.nombres, p.apellidos, u.imagen_perfil
            ORDER BY p.apellidos, p.nombres
        ";
        $stmt = $conexion->prepare($query);
        $stmt->execute(['mes' => $mes_mostrar, 'anio' => $anio_mostrar]);
    }
    $profesores = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $estudiantes = [];
    if ($usarMatriculasMostrar) {
        $query = "
            SELECT
                a.id_alumno,
                a.nombres,
                a.apellidos,
                c.nombre AS nombre_curso,
                AVG(ea.promedio_final) AS promedio
            FROM matriculas m
            INNER JOIN alumnos a ON a.id_alumno = m.id_alumno
            INNER JOIN cursos c ON m.id_curso = c.id_curso
            LEFT JOIN evaluaciones_alumnos ea
                ON ea.id_alumno = a.id_alumno
               AND ea.id_curso = m.id_curso
               AND ea.mes = :mes
               AND ea.anio = :anio
            WHERE m.id_anio_lectivo = :id_anio
              AND a.estado = 1
            GROUP BY a.id_alumno, a.nombres, a.apellidos, c.nombre
            ORDER BY c.nombre, a.apellidos, a.nombres
        ";
        $stmt = $conexion->prepare($query);
        $stmt->execute(['mes' => $mes_mostrar, 'anio' => $anio_mostrar, 'id_anio' => $anio_lectivo_id_mostrar]);
    } else {
        $query = "
            SELECT
                a.id_alumno,
                a.nombres,
                a.apellidos,
                c.nombre AS nombre_curso,
                AVG(ea.promedio_final) AS promedio
            FROM alumnos a
            INNER JOIN cursos c ON a.id_curso = c.id_curso
            LEFT JOIN evaluaciones_alumnos ea
                ON ea.id_alumno = a.id_alumno
               AND ea.mes = :mes
               AND ea.anio = :anio
            WHERE a.estado = 1
            GROUP BY a.id_alumno, a.nombres, a.apellidos, c.nombre
            ORDER BY c.nombre, a.apellidos, a.nombres
        ";
        $stmt = $conexion->prepare($query);
        $stmt->execute(['mes' => $mes_mostrar, 'anio' => $anio_mostrar]);
    }
    $estudiantes = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $obtenerTotalesPorMes = function (PDO $conexion, int $anio, ?int $anioLectivoId): array {
        if ($anioLectivoId && dbTableExists($conexion, 'matriculas')) {
            $stmt_chart = $conexion->prepare("
                SELECT ea.mes, COUNT(DISTINCT ea.id_alumno) AS total
                FROM evaluaciones_alumnos ea
                INNER JOIN matriculas m ON m.id_alumno = ea.id_alumno
                    AND m.id_curso = ea.id_curso
                    AND m.id_anio_lectivo = :id_anio_lectivo
                WHERE ea.anio = :anio
                GROUP BY ea.mes
                ORDER BY ea.mes
            ");
            $stmt_chart->execute(['anio' => $anio, 'id_anio_lectivo' => $anioLectivoId]);
        } else {
            $stmt_chart = $conexion->prepare("
                SELECT mes, COUNT(DISTINCT id_alumno) AS total
                FROM evaluaciones_alumnos
                WHERE anio = :anio
                GROUP BY mes
                ORDER BY mes
            ");
            $stmt_chart->execute(['anio' => $anio]);
        }
        $chart_data = $stmt_chart->fetchAll(PDO::FETCH_ASSOC);

        $totales = array_fill(0, 12, 0);
        foreach ($chart_data as $data) {
            $m = (int)($data['mes'] ?? 0);
            if ($m >= 1 && $m <= 12) {
                $totales[$m - 1] = (int)($data['total'] ?? 0);
            }
        }
        return $totales;
    };

    $meses_chart = [];
    $meses_nombres = [
        1 => 'Ene', 2 => 'Feb', 3 => 'Mar', 4 => 'Abr',
        5 => 'May', 6 => 'Jun', 7 => 'Jul', 8 => 'Ago',
        9 => 'Sep', 10 => 'Oct', 11 => 'Nov', 12 => 'Dic'
    ];
    
    for ($i = 1; $i <= 12; $i++) {
        $meses_chart[] = $meses_nombres[$i];
    }

    $totales_chart = $obtenerTotalesPorMes($conexion, $anio_mostrar, $usarMatriculasMostrar ? $anio_lectivo_id_mostrar : null);
    $totales_chart_comparar = $anio_comparar ? $obtenerTotalesPorMes($conexion, $anio_comparar, $usarMatriculasComparar ? $anio_lectivo_id_comparar : null) : null;

    $series_evaluaciones = [
        ['name' => 'Estudiantes Evaluados ' . $anio_mostrar, 'data' => $totales_chart]
    ];
    if ($anio_comparar && is_array($totales_chart_comparar)) {
        $series_evaluaciones[] = ['name' => 'Estudiantes Evaluados ' . $anio_comparar, 'data' => $totales_chart_comparar];
    }

    $series_rendimiento = null;
    if ($anio_comparar && is_array($stats_comparar)) {
        $series_rendimiento = [
            ['name' => (string)$anio_mostrar, 'data' => [$stats['bajo'], $stats['regular'], $stats['medio'], $stats['alto']]],
            ['name' => (string)$anio_comparar, 'data' => [$stats_comparar['bajo'], $stats_comparar['regular'], $stats_comparar['medio'], $stats_comparar['alto']]],
        ];
    }

} catch (Throwable $e) {
    $reqId = (string)($GLOBALS['ACT_REQ_ID'] ?? uniqid('act_', true));
    error_log('[ACT][dashboard][' . $reqId . '] ' . get_class($e) . ': ' . $e->getMessage());
    http_response_code(500);
    $fatalUiMessage = 'Se produjo un error al cargar el dashboard. Si el problema persiste, comparta este ID con soporte: ' . $reqId;
    $username = $_SESSION['username'] ?? 'Invitado';
    $pagina = $pagina ?? 'dashboard';
    include 'includes/header.php';
    if (isset($_SESSION['id_rol']) && (int)$_SESSION['id_rol'] === 3) {
        include 'includes/navbar_profesor.php';
    } else {
        include 'includes/navbar.php';
    }
    echo '<main class="admin-main"><div class="container-fluid"><div class="alert alert-danger d-flex align-items-start gap-2" role="alert"><i class="bi bi-x-octagon-fill mt-1"></i><div><div class="fw-semibold">Error crítico</div><div>' . htmlspecialchars($fatalUiMessage, ENT_QUOTES, 'UTF-8') . '</div></div></div></div></main>';
    include 'includes/footer.php';
    exit;
}
?>

<?php include 'includes/header.php'; ?>
<!-- ApexCharts -->
<script src="assets/js/plugins/apexcharts.min.js?v=<?php echo (int)(@filemtime(__DIR__ . '/assets/js/plugins/apexcharts.min.js') ?: time()); ?>"></script>

<?php 
if (isset($_SESSION['id_rol']) && $_SESSION['id_rol'] == 3) {
    include 'includes/navbar_profesor.php';
} else {
    include 'includes/navbar.php';
}
?>

<style>
    .stats-card {
        transition: transform 0.2s;
        border: none;
        box-shadow: 0 0.125rem 0.25rem rgba(0, 0, 0, 0.075);
    }
    .stats-card:hover {
        transform: translateY(-5px);
        box-shadow: 0 0.5rem 1rem rgba(0, 0, 0, 0.15);
    }
    .stats-icon {
        width: 48px;
        height: 48px;
        display: flex;
        align-items: center;
        justify-content: center;
        border-radius: 12px;
        font-size: 24px;
    }
    .badge-light-danger { background-color: #f8d7da; color: #721c24; }
    .badge-light-warning { background-color: #fff3cd; color: #856404; }
    .badge-light-primary { background-color: #cfe2ff; color: #084298; }
    .badge-light-success { background-color: #d1e7dd; color: #0f5132; }
</style>

<!-- [ Main Content ] start -->
<main class="admin-main">
    <div class="container-fluid">
        <?php if (!empty($_SESSION['act_flash_error'])): ?>
            <div class="alert alert-warning d-flex align-items-start gap-2" role="alert">
                <i class="bi bi-exclamation-triangle-fill mt-1"></i>
                <div>
                    <div class="fw-semibold">Atención</div>
                    <div><?php echo htmlspecialchars((string)$_SESSION['act_flash_error'], ENT_QUOTES, 'UTF-8'); ?></div>
                </div>
            </div>
            <?php unset($_SESSION['act_flash_error']); ?>
        <?php endif; ?>
        <!-- Page Header -->
        <div class="page-header">
            <div class="page-block">
                <div class="row align-items-center">
                    <div class="col-md-12">
                        <div class="page-header-title">
                            <h5 class="mb-0">Dashboard</h5>
                        </div>
                        <ul class="breadcrumb">
                            <li class="breadcrumb-item"><a href="dashboard.php"><i class="bi bi-house"></i></a></li>
                            <li class="breadcrumb-item">Resumen General</li>
                        </ul>
                    </div>
                </div>
            </div>
        </div>

        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h4 class="mb-0 text-primary">Bienvenido, <?php echo htmlspecialchars($username); ?></h4>
                <p class="text-muted mb-0">Resumen del mes de <?php echo $stats['mes_nombre'] . ' ' . $stats['anio']; ?></p>
            </div>
            <div class="d-flex gap-2">
                <form method="GET" class="d-flex gap-2 align-items-end">
                    <div>
                        <label class="form-label mb-1 small text-muted" for="filtroMes">Mes</label>
                        <select class="form-select form-select-sm" id="filtroMes" name="mes">
                            <?php
                            $meses_select = [
                                1 => 'Enero', 2 => 'Febrero', 3 => 'Marzo', 4 => 'Abril',
                                5 => 'Mayo', 6 => 'Junio', 7 => 'Julio', 8 => 'Agosto',
                                9 => 'Septiembre', 10 => 'Octubre', 11 => 'Noviembre', 12 => 'Diciembre'
                            ];
                            foreach ($meses_select as $num => $nombre) {
                                $selected = ((int)$mes_mostrar === (int)$num) ? 'selected' : '';
                                echo "<option value=\"{$num}\" {$selected}>{$nombre}</option>";
                            }
                            ?>
                        </select>
                    </div>
                    <div>
                        <label class="form-label mb-1 small text-muted" for="filtroAnio">Año</label>
                        <select class="form-select form-select-sm" id="filtroAnio" name="anio">
                            <?php foreach ($anios_disponibles as $anio_item): ?>
                                <option value="<?php echo (int)$anio_item; ?>" <?php echo ((int)$anio_mostrar === (int)$anio_item) ? 'selected' : ''; ?>>
                                    <?php echo (int)$anio_item; ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="form-label mb-1 small text-muted" for="filtroAnioComparar">Comparar</label>
                        <select class="form-select form-select-sm" id="filtroAnioComparar" name="anio_comparar">
                            <option value="">Sin comparar</option>
                            <?php foreach ($anios_disponibles as $anio_item): ?>
                                <?php if ((int)$anio_item === (int)$anio_mostrar) continue; ?>
                                <option value="<?php echo (int)$anio_item; ?>" <?php echo ($anio_comparar && (int)$anio_comparar === (int)$anio_item) ? 'selected' : ''; ?>>
                                    <?php echo (int)$anio_item; ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="d-flex gap-2 align-items-end">
                        <button type="submit" class="btn btn-primary btn-sm d-inline-flex align-items-center justify-content-center" style="width: 150px; white-space: nowrap;">
                            <i class="bi bi-funnel me-1"></i> Aplicar
                        </button>
                        <button type="button" class="btn btn-outline-primary btn-sm d-inline-flex align-items-center justify-content-center" style="width: 150px; white-space: nowrap;" onclick="window.location.href='dashboard.php'" data-bs-toggle="tooltip" title="Actualizar datos">
                            <i class="bi bi-arrow-clockwise me-1"></i> Actualizar
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Stats Cards Row 1: General Info -->
        <div class="row g-4 mb-4">
            <div class="col-xl-3 col-lg-6">
                <div class="card stats-card h-100">
                    <div class="card-body">
                        <div class="d-flex align-items-center">
                            <div class="flex-shrink-0">
                                <div class="stats-icon bg-primary bg-opacity-10 text-primary">
                                    <i class="bi bi-people"></i>
                                </div>
                            </div>
                            <div class="flex-grow-1 ms-3">
                                <h6 class="mb-0 text-muted">Estudiantes</h6>
                                <h3 class="mb-0"><?php echo $stats['estudiantes']; ?></h3>
                                <small class="text-muted">
                                    <span class="text-warning"><i class="bi bi-clock"></i> <?php echo $stats['pendientes']; ?> Pendientes</span>
                                </small>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-xl-3 col-lg-6">
                <div class="card stats-card h-100">
                    <div class="card-body">
                        <div class="d-flex align-items-center">
                            <div class="flex-shrink-0">
                                <div class="stats-icon bg-success bg-opacity-10 text-success">
                                    <i class="bi bi-person-badge"></i>
                                </div>
                            </div>
                            <div class="flex-grow-1 ms-3">
                                <h6 class="mb-0 text-muted">Profesores</h6>
                                <h3 class="mb-0"><?php echo $stats['profesores']; ?></h3>
                                <small class="text-success">
                                    <i class="bi bi-check-circle"></i> Activos
                                </small>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-xl-3 col-lg-6">
                <div class="card stats-card h-100">
                    <div class="card-body">
                        <div class="d-flex align-items-center">
                            <div class="flex-shrink-0">
                                <div class="stats-icon bg-info bg-opacity-10 text-info">
                                    <i class="bi bi-journal-text"></i>
                                </div>
                            </div>
                            <div class="flex-grow-1 ms-3">
                                <h6 class="mb-0 text-muted">Cursos</h6>
                                <h3 class="mb-0"><?php echo $stats['cursos']; ?></h3>
                                <small class="text-muted">Registrados</small>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-xl-3 col-lg-6">
                <div class="card stats-card h-100">
                    <div class="card-body">
                        <div class="d-flex align-items-center">
                            <div class="flex-shrink-0">
                                <div class="stats-icon bg-warning bg-opacity-10 text-warning">
                                    <i class="bi bi-book"></i>
                                </div>
                            </div>
                            <div class="flex-grow-1 ms-3">
                                <h6 class="mb-0 text-muted">Asignaturas</h6>
                                <h3 class="mb-0"><?php echo $stats['asignaturas']; ?></h3>
                                <small class="text-muted">Total</small>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Stats Cards Row 2: Performance (Rendimiento) -->
        <h5 class="mb-3 text-muted">Rendimiento Académico</h5>
        <div class="row g-4 mb-4">
            <div class="col-xl-3 col-lg-6">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-body border-start border-4 border-danger rounded-start">
                        <div class="d-flex align-items-center">
                            <div class="flex-grow-1">
                                <h6 class="mb-1 text-muted">Bajo (1.0 - 3.9)</h6>
                                <h3 class="mb-0 text-danger"><?php echo $stats['bajo']; ?></h3>
                            </div>
                            <div class="flex-shrink-0">
                                <i class="bi bi-exclamation-circle text-danger fs-1"></i>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-xl-3 col-lg-6">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-body border-start border-4 border-warning rounded-start">
                        <div class="d-flex align-items-center">
                            <div class="flex-grow-1">
                                <h6 class="mb-1 text-muted">Regular (4.0 - 4.9)</h6>
                                <h3 class="mb-0 text-warning"><?php echo $stats['regular']; ?></h3>
                            </div>
                            <div class="flex-shrink-0">
                                <i class="bi bi-exclamation-triangle text-warning fs-1"></i>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-xl-3 col-lg-6">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-body border-start border-4 border-primary rounded-start">
                        <div class="d-flex align-items-center">
                            <div class="flex-grow-1">
                                <h6 class="mb-1 text-muted">Medio (5.0 - 5.9)</h6>
                                <h3 class="mb-0 text-primary"><?php echo $stats['medio']; ?></h3>
                            </div>
                            <div class="flex-shrink-0">
                                <i class="bi bi-check-circle text-primary fs-1"></i>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-xl-3 col-lg-6">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-body border-start border-4 border-success rounded-start">
                        <div class="d-flex align-items-center">
                            <div class="flex-grow-1">
                                <h6 class="mb-1 text-muted">Destacado (6.0 - 7.0)</h6>
                                <h3 class="mb-0 text-success"><?php echo $stats['alto']; ?></h3>
                            </div>
                            <div class="flex-shrink-0">
                                <i class="bi bi-trophy text-success fs-1"></i>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Charts Row -->
        <div class="row g-4 mb-4">
            <div class="col-xl-8 col-lg-7">
                <div class="card h-100 shadow-sm border-0">
                    <div class="card-header bg-white border-bottom-0 py-3">
                        <h5 class="card-title mb-0">Evaluaciones por Mes (<?php echo $anio_mostrar; ?><?php echo $anio_comparar ? ' vs ' . $anio_comparar : ''; ?>)</h5>
                    </div>
                    <div class="card-body">
                        <div id="evaluationsChart" style="height: 350px;"></div>
                    </div>
                </div>
            </div>
            <div class="col-xl-4 col-lg-5">
                <div class="card h-100 shadow-sm border-0">
                    <div class="card-header bg-white border-bottom-0 py-3">
                        <h5 class="card-title mb-0">Distribución de Rendimiento</h5>
                    </div>
                    <div class="card-body">
                        <div id="performanceChart" style="height: 350px; display: flex; justify-content: center;"></div>
                        <div class="text-center mt-3">
                            <small class="text-muted">
                                <?php echo $stats['mes_nombre'] . ' ' . $anio_mostrar; ?><?php echo $anio_comparar ? ' vs ' . $anio_comparar : ''; ?>
                            </small>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Tables Row -->
        <div class="row g-4">
            <!-- Listado de Profesores -->
            <div class="col-xl-6 col-md-12">
                <div class="card h-100">
                    <div class="card-header bg-white py-3">
                        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                            <h5 class="card-title mb-0">Listado de Profesores</h5>
                            <div class="input-group input-group-sm" style="max-width: 250px;">
                                <span class="input-group-text bg-white border-end-0"><i class="bi bi-search text-muted"></i></span>
                                <input type="text" class="form-control border-start-0 ps-2" id="searchProfesor" placeholder="Buscar profesor...">
                            </div>
                        </div>
                    </div>
                    <div class="card-body p-0">
                        <div class="table-responsive" style="max-height: 400px; overflow-y: auto;">
                            <table class="table table-hover mb-0 align-middle" id="profesoresTable">
                                <thead class="table-light">
                                    <tr>
                                        <th>Nombre</th>
                                        <th class="text-end">Estado</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($profesores)): ?>
                                        <tr>
                                            <td colspan="2" class="text-center text-muted py-4">Sin profesores</td>
                                        </tr>
                                    <?php else: ?>
                                    <?php foreach ($profesores as $profesor): 
                                        // Determinar el estado de las evaluaciones
                                        if ($profesor['total_evaluaciones'] == 0) {
                                            $estado = "Pendiente";
                                            $color = "bg-danger bg-opacity-10 text-danger";
                                        } elseif ($profesor['total_evaluaciones'] < $profesor['total_alumnos']) {
                                            $estado = "En proceso";
                                            $color = "bg-primary bg-opacity-10 text-primary";
                                        } else {
                                            $estado = "Completado";
                                            $color = "bg-success bg-opacity-10 text-success";
                                        }

                                        // Obtener la imagen de perfil
                                        $imagen_perfil = !empty($profesor['imagen_perfil']) 
                                            ? 'assets/images/user/' . $profesor['imagen_perfil']
                                            : 'assets/images/user/user_1.png';
                                    ?>
                                    <tr>
                                        <td>
                                            <div class="d-flex align-items-center">
                                                <img src="<?php echo htmlspecialchars($imagen_perfil); ?>" 
                                                     alt="user image" 
                                                     class="rounded-circle me-3" width="40" height="40">
                                                <div>
                                                    <h6 class="mb-0"><?php echo htmlspecialchars(function_exists('act_fix_mojibake') ? act_fix_mojibake($profesor['nombres'] . ' ' . $profesor['apellidos']) : ($profesor['nombres'] . ' ' . $profesor['apellidos'])); ?></h6>
                                                    <small class="text-muted">Profesor</small>
                                                </div>
                                            </div>
                                        </td>
                                        <td class="text-end">
                                            <span class="badge rounded-pill <?php echo $color; ?>"><?php echo $estado; ?></span>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Listado de Estudiantes -->
            <div class="col-xl-6 col-md-12">
                <div class="card h-100">
                    <div class="card-header bg-white py-3">
                        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                            <h5 class="card-title mb-0">Listado de Estudiantes</h5>
                            <div class="input-group input-group-sm" style="max-width: 250px;">
                                <span class="input-group-text bg-white border-end-0"><i class="bi bi-search text-muted"></i></span>
                                <input type="text" class="form-control border-start-0 ps-2" id="searchEstudiante" placeholder="Buscar estudiante...">
                            </div>
                        </div>
                    </div>
                    <div class="card-body p-0">
                        <div class="p-3 bg-light border-bottom">
                            <div class="d-flex justify-content-end align-items-center">
                                <label class="me-2 small text-muted">Filtrar por:</label>
                                <select class="form-select form-select-sm" id="filtroRendimiento" style="width: auto;">
                                    <option value="todos">Todos</option>
                                    <option value="bajo">Rendimiento Bajo (1.0 - 3.9)</option>
                                    <option value="regular">Rendimiento Regular (4.0 - 4.9)</option>
                                    <option value="medio">Rendimiento Medio (5.0 - 5.9)</option>
                                    <option value="destacado">Rendimiento Destacado (6.0 - 7.0)</option>
                                </select>
                            </div>
                        </div>
                        <div class="table-responsive" style="max-height: 400px; overflow-y: auto;">
                            <table id="listadoEstudiantes" class="table table-hover mb-0 align-middle">
                                <thead class="table-light">
                                    <tr>
                                        <th>Curso</th>
                                        <th>Estudiante / Promedio</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($estudiantes)): ?>
                                        <tr>
                                            <td colspan="2" class="text-center text-muted py-4">Sin estudiantes</td>
                                        </tr>
                                    <?php else: ?>
                                    <?php foreach ($estudiantes as $estudiante): 
                                        // Determinar la categoría de rendimiento
                                        $promedio = $estudiante['promedio'];
                                        $categoria = 'sin-datos';
                                        $color = 'bg-secondary bg-opacity-10 text-secondary';
                                        $icon_color = 'text-secondary';
                                        
                                        if ($promedio !== null) {
                                            if ($promedio >= 1.0 && $promedio <= 3.9) {
                                                $categoria = "bajo";
                                                $color = "bg-danger bg-opacity-10 text-danger";
                                                $icon_color = "text-danger";
                                            } elseif ($promedio >= 4.0 && $promedio <= 4.9) {
                                                $categoria = "regular";
                                                $color = "bg-warning bg-opacity-10 text-warning";
                                                $icon_color = "text-warning";
                                            } elseif ($promedio >= 5.0 && $promedio <= 5.9) {
                                                $categoria = "medio";
                                                $color = "bg-primary bg-opacity-10 text-primary";
                                                $icon_color = "text-primary";
                                            } elseif ($promedio >= 6.0 && $promedio <= 7.0) {
                                                $categoria = "destacado";
                                                $color = "bg-success bg-opacity-10 text-success";
                                                $icon_color = "text-success";
                                            }
                                        }
                                    ?>
                                    <tr class="estudiante <?php echo $categoria; ?>">
                                        <td>
                                            <span class="badge bg-light text-dark border"><?php echo htmlspecialchars($estudiante['nombre_curso']); ?></span>
                                        </td>
                                        <td>
                                            <div class="d-flex align-items-center">
                                                <div class="flex-shrink-0">
                                                    <div class="avatar-sm bg-light rounded-circle d-flex align-items-center justify-content-center" style="width: 40px; height: 40px;">
                                                        <i class="bi bi-person <?php echo $icon_color; ?> fs-5"></i>
                                                    </div>
                                                </div>
                                                <div class="flex-grow-1 ms-3">
                                                    <h6 class="mb-0"><?php echo htmlspecialchars($estudiante['nombres'] . ' ' . $estudiante['apellidos']); ?></h6>
                                                    <div class="d-flex align-items-center gap-2 mt-1">
                                                        <small class="text-muted">Promedio: <strong><?php echo ($promedio !== null) ? number_format($promedio, 1) : '-'; ?></strong></small>
                                                        <?php if ($promedio !== null): ?>
                                                            <span class="badge rounded-pill <?php echo $color; ?>" style="font-size: 0.7rem;"><?php echo ucfirst($categoria); ?></span>
                                                        <?php endif; ?>
                                                    </div>
                                                </div>
                                            </div>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</main>
<!-- [ Main Content ] end -->

<script>
document.addEventListener('DOMContentLoaded', function() {
    // Buscador de profesores
    const searchInputProf = document.getElementById('searchProfesor');
    const profesoresTable = document.getElementById('profesoresTable');
    if (searchInputProf && profesoresTable) {
        searchInputProf.addEventListener('keyup', function() {
            const searchTerm = this.value.toLowerCase();
            const rows = profesoresTable.querySelectorAll('tbody tr');
            
            rows.forEach(row => {
                const profesorName = row.querySelector('h6').textContent.toLowerCase();
                row.style.display = profesorName.includes(searchTerm) ? '' : 'none';
            });
        });
    }

    // Buscador de estudiantes
    const searchInputEst = document.getElementById('searchEstudiante');
    const listadoEstudiantes = document.getElementById('listadoEstudiantes');
    if (searchInputEst && listadoEstudiantes) {
        searchInputEst.addEventListener('keyup', function() {
            const searchTerm = this.value.toLowerCase();
            const rows = listadoEstudiantes.querySelectorAll('tbody tr.estudiante');
            const filtroRendimiento = document.getElementById('filtroRendimiento');
            const categoriaSeleccionada = filtroRendimiento ? filtroRendimiento.value : 'todos';
            
            rows.forEach(row => {
                const estudianteName = row.querySelector('h6').textContent.toLowerCase();
                const matchesSearch = estudianteName.includes(searchTerm);
                const matchesFilter = categoriaSeleccionada === 'todos' || row.classList.contains(categoriaSeleccionada);
                
                row.style.display = (matchesSearch && matchesFilter) ? '' : 'none';
            });
        });
    }

    // Filtro de rendimiento
    const filtroRendimiento = document.getElementById('filtroRendimiento');
    if (filtroRendimiento && listadoEstudiantes) {
        filtroRendimiento.addEventListener('change', function() {
            const categoriaSeleccionada = this.value;
            const searchTerm = searchInputEst ? searchInputEst.value.toLowerCase() : '';
            const rows = listadoEstudiantes.querySelectorAll('tbody tr.estudiante');

            rows.forEach(row => {
                const estudianteName = row.querySelector('h6').textContent.toLowerCase();
                const matchesSearch = estudianteName.includes(searchTerm);
                const matchesFilter = categoriaSeleccionada === 'todos' || row.classList.contains(categoriaSeleccionada);
                
                row.style.display = (matchesSearch && matchesFilter) ? '' : 'none';
            });
        });
    }
});
</script>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // Gráfico de Evaluaciones por Mes (Línea)
    var optionsEvaluations = {
        series: <?php echo json_encode($series_evaluaciones); ?>,
        chart: {
            height: 350,
            type: 'area',
            toolbar: {
                show: false
            }
        },
        dataLabels: {
            enabled: false
        },
        stroke: {
            curve: 'smooth',
            width: 3
        },
        xaxis: {
            categories: <?php echo json_encode($meses_chart); ?>,
        },
        yaxis: {
            min: 0,
            forceNiceScale: true
        },
        tooltip: {
            y: {
                formatter: function (val) {
                    return val + " estudiantes"
                }
            }
        },
        colors: ['#0d6efd', '#198754', '#6f42c1'],
        fill: {
            type: 'gradient',
            gradient: {
                shadeIntensity: 1,
                opacityFrom: 0.7,
                opacityTo: 0.9,
                stops: [0, 90, 100]
            }
        }
    };

    var chartEvaluations = new ApexCharts(document.querySelector("#evaluationsChart"), optionsEvaluations);
    chartEvaluations.render();

    var optionsPerformance;
    <?php if ($anio_comparar && is_array($series_rendimiento)): ?>
    optionsPerformance = {
        series: <?php echo json_encode($series_rendimiento); ?>,
        chart: {
            type: 'bar',
            height: 350,
            toolbar: { show: false }
        },
        plotOptions: {
            bar: {
                columnWidth: '55%',
                borderRadius: 6
            }
        },
        dataLabels: { enabled: false },
        xaxis: {
            categories: ['Bajo (1.0-3.9)', 'Regular (4.0-4.9)', 'Medio (5.0-5.9)', 'Destacado (6.0-7.0)']
        },
        colors: ['#0d6efd', '#198754'],
        legend: { position: 'bottom' }
    };
    <?php else: ?>
    optionsPerformance = {
        series: [<?php echo $stats['bajo']; ?>, <?php echo $stats['regular']; ?>, <?php echo $stats['medio']; ?>, <?php echo $stats['alto']; ?>],
        chart: { type: 'donut', height: 350 },
        labels: ['Bajo (1.0-3.9)', 'Regular (4.0-4.9)', 'Medio (5.0-5.9)', 'Destacado (6.0-7.0)'],
        colors: ['#dc3545', '#ffc107', '#0d6efd', '#198754'],
        legend: { position: 'bottom' },
        responsive: [{
            breakpoint: 480,
            options: { chart: { width: 300 }, legend: { position: 'bottom' } }
        }],
        plotOptions: {
            pie: {
                donut: {
                    size: '65%',
                    labels: {
                        show: true,
                        total: {
                            show: true,
                            label: 'Total',
                            formatter: function (w) {
                                return w.globals.seriesTotals.reduce((a, b) => a + b, 0);
                            }
                        }
                    }
                }
            }
        }
    };
    <?php endif; ?>

    var chartPerformance = new ApexCharts(document.querySelector("#performanceChart"), optionsPerformance);
    chartPerformance.render();
});
</script>

<?php include 'includes/footer.php'; ?>
