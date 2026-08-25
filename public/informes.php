<?php
session_start();
$pagina = 'informes';
$ruta_assets = ''; // La ruta base para los assets

// Botón para generar informe histórico

if (!isset($_SESSION['user_id'])) {
    header("Location: index.php");
    exit;
}

$username = $_SESSION['username'] ?? 'Invitado';

require_once '../config/database.php';

function act_ensure_anio_lectivo_id(PDO $db, int $anio): ?int {
    if ($anio < 2000 || $anio > 2100) return null;
    ensureAnioLectivoSchema($db);
    $id = getAcademicYearId($db, $anio);
    if ($id) return $id;
    try {
        $stmt = $db->prepare("INSERT INTO anios_lectivos (anio, nombre, activo) VALUES (:anio, :nombre, 0)");
        $stmt->execute([':anio' => $anio, ':nombre' => (string)$anio]);
    } catch (Throwable $e) {
    }
    return getAcademicYearId($db, $anio);
}

try {
    $conexion = getDatabaseConnection();
    $anio_activo = getActiveAcademicYear($conexion);
    $anio_lectivo_id_activo = getActiveAcademicYearId($conexion);
    $hasMallaAnual = dbTableExists($conexion, 'curso_asignatura_anio');
    $hasPcaAnio = dbColumnExists($conexion, 'profesor_curso_asignatura', 'id_anio_lectivo');

    $anio_actual = (int)date('Y');
    $anio_seleccionado = filter_input(INPUT_GET, 'anio', FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 2000, 'max_range' => 2100]
    ]);
    if (!$anio_seleccionado && isset($_POST['anio'])) {
        $anio_seleccionado = filter_var($_POST['anio'], FILTER_VALIDATE_INT);
    }
    $anio_seleccionado = $anio_seleccionado ?: (int)$anio_activo;

    $anio_lectivo_id_seleccionado = act_ensure_anio_lectivo_id($conexion, (int)$anio_seleccionado);
    if (!$anio_lectivo_id_seleccionado && (int)$anio_seleccionado === (int)$anio_activo) {
        $anio_lectivo_id_seleccionado = $anio_lectivo_id_activo;
    }

    $stmt = $conexion->query("SELECT DISTINCT anio FROM evaluaciones_alumnos ORDER BY anio DESC");
    $anios_disponibles = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN) ?: []);
    $anios_disponibles[] = (int)$anio_activo;
    $anios_disponibles[] = (int)$anio_activo - 1;
    $anios_disponibles = array_values(array_unique($anios_disponibles));
    rsort($anios_disponibles);

    $stmt = $conexion->prepare("
        SELECT u.id_rol, p.id_profesor 
        FROM usuarios u 
        LEFT JOIN profesores p ON p.id_usuario = u.id_usuario 
        WHERE u.id_usuario = :user_id
    ");
    $stmt->execute(['user_id' => $_SESSION['user_id']]);
    $usuario = $stmt->fetch(PDO::FETCH_ASSOC);
    
    $rol_usuario = $usuario['id_rol'];
    $id_profesor = $usuario['id_profesor'];

    $obtenerCursosProfesorPca = static function (PDO $db, int $idProfesor, bool $hasPcaAnio, ?int $anioLectivoId): array {
        if ($idProfesor <= 0) return [];
        $baseSql = "SELECT DISTINCT pca.id_curso FROM profesor_curso_asignatura pca WHERE pca.id_profesor = :id_profesor";
        $params = ['id_profesor' => (int)$idProfesor];
        if (!$hasPcaAnio || !$anioLectivoId) {
            $stmt = $db->prepare($baseSql);
            $stmt->execute($params);
            return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN) ?: []);
        }

        $stmt = $db->prepare($baseSql . " AND pca.id_anio_lectivo = :id_anio_lectivo");
        $stmt->execute($params + ['id_anio_lectivo' => (int)$anioLectivoId]);
        $rows = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN) ?: []);
        if (!empty($rows)) return $rows;

        $stmt = $db->prepare($baseSql . " AND pca.id_anio_lectivo IS NULL");
        $stmt->execute($params);
        $rows = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN) ?: []);
        if (!empty($rows)) return $rows;

        $stmt = $db->prepare($baseSql);
        $stmt->execute($params);
        return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN) ?: []);
    };

    $cursos_profesor = null;
    if ((int)$rol_usuario === 3) {
        $cursos_profesor = $id_profesor ? $obtenerCursosProfesorPca($conexion, (int)$id_profesor, $hasPcaAnio, $anio_lectivo_id_seleccionado) : [];
        $cursos_profesor = array_values(array_unique(array_map('intval', $cursos_profesor)));
    }

    $isFuncionario = !in_array((int)$rol_usuario, [4, 5], true);
    $isAjax = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST'
        && (isset($_POST['buscar_asignaturas']) || isset($_POST['buscar_estudiantes']) || isset($_POST['buscar_meses']) || isset($_POST['curso_id']) || isset($_POST['accion_informe']));
    if (!$isFuncionario) {
        if ($isAjax) {
            header('Content-Type: application/json');
            echo json_encode(['error' => 'No autorizado']);
            exit;
        }
        header("Location: dashboard.php");
        exit;
    }

    $cursos = [];
    if ((int)$rol_usuario === 3 && is_array($cursos_profesor)) {
        if (!empty($cursos_profesor) && dbTableExists($conexion, 'cursos')) {
            $placeholders = [];
            $params = [];
            foreach (array_values($cursos_profesor) as $i => $id) {
                $k = "c{$i}";
                $placeholders[] = ":{$k}";
                $params[$k] = (int)$id;
            }
            $stmt = $conexion->prepare("
                SELECT c.id_curso, c.nombre
                FROM cursos c
                WHERE c.id_curso IN (" . implode(',', $placeholders) . ")
                ORDER BY c.nombre
            ");
            $stmt->execute($params);
            $cursos = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        }
    } else {
        if ($anio_lectivo_id_seleccionado && dbTableExists($conexion, 'matriculas')) {
            $query_cursos = "
                SELECT DISTINCT c.id_curso, c.nombre
                FROM cursos c
                INNER JOIN matriculas m ON m.id_curso = c.id_curso
                WHERE m.id_anio_lectivo = :id_anio_lectivo
                ORDER BY c.nombre
            ";
            $stmt = $conexion->prepare($query_cursos);
            $stmt->execute(['id_anio_lectivo' => $anio_lectivo_id_seleccionado]);
        } else {
            $query_cursos = "SELECT DISTINCT c.id_curso, c.nombre FROM cursos c ORDER BY c.nombre";
            $stmt = $conexion->query($query_cursos);
        }
        $cursos = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

} catch (PDOException $e) {
    die("Error de conexión: " . $e->getMessage());
}

// Manejo AJAX para Informe General y Rendimiento en Asignatura
if (isset($_POST['accion_informe'])) {
    header('Content-Type: application/json; charset=utf-8');
    $accion = (string)$_POST['accion_informe'];

    if ($accion === 'obtener_informe_general') {
        $curso_id = (int)($_POST['curso_id'] ?? 0);
        $asignatura_id = (int)($_POST['asignatura_id'] ?? 0);
        $anio = (int)($_POST['anio'] ?? $anio_activo);
        $mes = (int)($_POST['mes'] ?? 0);

        if ($curso_id <= 0) {
            echo json_encode(['success' => false, 'error' => 'Debe seleccionar un curso']);
            exit;
        }

        try {
            $hasAsincronico = dbColumnExists($conexion, 'alumnos', 'asincronico');
            $asincronicoCol = $hasAsincronico ? "a.asincronico" : "0 AS asincronico";

            $stmtAlum = $conexion->prepare("
                SELECT a.id_alumno, a.nombres, a.apellidos, a.rut, a.estado, {$asincronicoCol}
                FROM alumnos a
                WHERE a.id_curso = :curso
                ORDER BY a.apellidos, a.nombres
            ");
            $stmtAlum->execute([':curso' => $curso_id]);
            $alumnos = $stmtAlum->fetchAll(PDO::FETCH_ASSOC) ?: [];

            $sqlEval = "
                SELECT ea.id_alumno, ea.id_asignatura, ea.mes, ea.promedio_final, asig.nombre AS nombre_asignatura
                FROM evaluaciones_alumnos ea
                INNER JOIN asignaturas asig ON asig.id_asignatura = ea.id_asignatura
                WHERE ea.id_curso = :curso AND ea.anio = :anio
            ";
            $paramsEval = [':curso' => $curso_id, ':anio' => $anio];
            if ($asignatura_id > 0) {
                $sqlEval .= " AND ea.id_asignatura = :asig";
                $paramsEval[':asig'] = $asignatura_id;
            }
            if ($mes > 0) {
                $sqlEval .= " AND ea.mes = :mes";
                $paramsEval[':mes'] = $mes;
            }

            $stmtEval = $conexion->prepare($sqlEval);
            $stmtEval->execute($paramsEval);
            $evaluaciones = $stmtEval->fetchAll(PDO::FETCH_ASSOC) ?: [];

            $evalMap = [];
            foreach ($evaluaciones as $ev) {
                $evalMap[(int)$ev['id_alumno']][] = (float)$ev['promedio_final'];
            }

            $filas = [];
            $totalEvaluados = 0;
            $totalSinData = 0;
            $sumaPromedios = 0.0;

            foreach ($alumnos as $idx => $al) {
                $aid = (int)$al['id_alumno'];
                $isActivo = (int)$al['estado'] === 1;
                $isAsincronico = (int)($al['asincronico'] ?? 0) === 1;

                $notasArr = $evalMap[$aid] ?? [];
                $promStr = 'Sin datos';
                if (!empty($notasArr)) {
                    $prom = array_sum($notasArr) / count($notasArr);
                    $promStr = number_format(round($prom, 1), 1, ',', '.');
                    $totalEvaluados++;
                    $sumaPromedios += round($prom, 1);
                } else {
                    $totalSinData++;
                }

                $estadoTag = 'Activo';
                if (!$isActivo) $estadoTag = 'Deshabilitado';
                else if ($isAsincronico) $estadoTag = 'Asincrónico';

                $filas[] = [
                    'num' => $idx + 1,
                    'nombre' => $al['apellidos'] . ', ' . $al['nombres'],
                    'rut' => $al['rut'],
                    'estado' => $estadoTag,
                    'nota' => $promStr
                ];
            }

            $promediosCursoStr = $totalEvaluados > 0
                ? number_format(round($sumaPromedios / $totalEvaluados, 1), 1, ',', '.')
                : 'Sin datos';

            echo json_encode([
                'success' => true,
                'filas' => $filas,
                'resumen' => [
                    'total_estudiantes' => count($alumnos),
                    'evaluados' => $totalEvaluados,
                    'sin_datos' => $totalSinData,
                    'promedio_curso' => $promediosCursoStr
                ]
            ]);
            exit;
        } catch (Throwable $e) {
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
            exit;
        }
    }

    if ($accion === 'obtener_rendimiento_asignatura') {
        $curso_id = (int)($_POST['curso_id'] ?? 0);
        $asignatura_id = (int)($_POST['asignatura_id'] ?? 0);
        $anio = (int)($_POST['anio'] ?? $anio_activo);

        if ($curso_id <= 0) {
            echo json_encode(['success' => false, 'error' => 'Debe seleccionar un curso']);
            exit;
        }

        try {
            $hasAsincronico = dbColumnExists($conexion, 'alumnos', 'asincronico');
            $asincronicoCol = $hasAsincronico ? "a.asincronico" : "0 AS asincronico";

            $stmtAlum = $conexion->prepare("
                SELECT a.id_alumno, a.nombres, a.apellidos, a.estado, {$asincronicoCol}
                FROM alumnos a
                WHERE a.id_curso = :curso
                ORDER BY a.apellidos, a.nombres
            ");
            $stmtAlum->execute([':curso' => $curso_id]);
            $alumnos = $stmtAlum->fetchAll(PDO::FETCH_ASSOC) ?: [];

            $sqlEval = "
                SELECT ea.id_alumno, ea.mes, ea.promedio_final
                FROM evaluaciones_alumnos ea
                WHERE ea.id_curso = :curso AND ea.anio = :anio
            ";
            $paramsEval = [':curso' => $curso_id, ':anio' => $anio];
            if ($asignatura_id > 0) {
                $sqlEval .= " AND ea.id_asignatura = :asig";
                $paramsEval[':asig'] = $asignatura_id;
            }

            $stmtEval = $conexion->prepare($sqlEval);
            $stmtEval->execute($paramsEval);
            $evaluaciones = $stmtEval->fetchAll(PDO::FETCH_ASSOC) ?: [];

            $evalSem1 = [];
            $evalSem2 = [];
            foreach ($evaluaciones as $ev) {
                $aid = (int)$ev['id_alumno'];
                $m = (int)$ev['mes'];
                $val = (float)$ev['promedio_final'];
                if ($m >= 3 && $m <= 7) {
                    $evalSem1[$aid][] = $val;
                } else if ($m >= 8 && $m <= 12) {
                    $evalSem2[$aid][] = $val;
                }
            }

            $filas = [];
            foreach ($alumnos as $al) {
                $aid = (int)$al['id_alumno'];
                $s1Arr = $evalSem1[$aid] ?? [];
                $s2Arr = $evalSem2[$aid] ?? [];

                $promS1 = !empty($s1Arr) ? round(array_sum($s1Arr) / count($s1Arr), 1) : null;
                $promS2 = !empty($s2Arr) ? round(array_sum($s2Arr) / count($s2Arr), 1) : null;

                $promAnualStr = 'Sin datos';
                if ($promS1 !== null && $promS2 !== null) {
                    $promAnualStr = number_format(round(($promS1 + $promS2) / 2, 1), 1, ',', '.');
                } else if ($promS1 !== null) {
                    $promAnualStr = number_format($promS1, 1, ',', '.');
                } else if ($promS2 !== null) {
                    $promAnualStr = number_format($promS2, 1, ',', '.');
                }

                $filas[] = [
                    'nombre' => $al['apellidos'] . ', ' . $al['nombres'],
                    'semestre1' => $promS1 !== null ? number_format($promS1, 1, ',', '.') : 'Sin datos',
                    'semestre2' => $promS2 !== null ? number_format($promS2, 1, ',', '.') : 'Sin datos',
                    'anual' => $promAnualStr
                ];
            }

            echo json_encode([
                'success' => true,
                'filas' => $filas
            ]);
            exit;
        } catch (Throwable $e) {
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
            exit;
        }
    }
}

if (isset($_POST['buscar_asignaturas']) || (isset($_POST['curso_id']) && !isset($_POST['buscar_estudiantes']) && !isset($_POST['buscar_meses']))) {
    try {
        $curso_id = (int)($_POST['curso_id'] ?? 0);
        if ((int)$rol_usuario === 3 && is_array($cursos_profesor) && !in_array($curso_id, $cursos_profesor, true)) {
            header('Content-Type: application/json');
            echo json_encode([]);
            exit;
        }
        
        if ($anio_lectivo_id_seleccionado && $hasMallaAnual) {
            $query_asignaturas = "
                SELECT DISTINCT a.id_asignatura, a.nombre
                FROM curso_asignatura_anio caa
                INNER JOIN asignaturas a ON a.id_asignatura = caa.id_asignatura
                WHERE caa.id_curso = :curso_id
                  AND caa.id_anio_lectivo = :id_anio_lectivo
                  AND caa.activa = 1
                ORDER BY a.nombre
            ";
            $stmt = $conexion->prepare($query_asignaturas);
            $stmt->execute(['curso_id' => $curso_id, 'id_anio_lectivo' => $anio_lectivo_id_seleccionado]);
        } else {
            $query_asignaturas = "
                SELECT DISTINCT a.id_asignatura, a.nombre
                FROM curso_asignatura ca
                INNER JOIN asignaturas a ON a.id_asignatura = ca.id_asignatura
                WHERE ca.id_curso = :curso_id
                ORDER BY a.nombre
            ";
            $stmt = $conexion->prepare($query_asignaturas);
            $stmt->execute(['curso_id' => $curso_id]);
        }
        
        $asignaturas = $stmt->fetchAll(PDO::FETCH_ASSOC);
        header('Content-Type: application/json');
        echo json_encode($asignaturas);
        exit;
    } catch (PDOException $e) {
        header('Content-Type: application/json');
        echo json_encode(['error' => $e->getMessage()]);
        exit;
    }
}

if (isset($_POST['buscar_estudiantes'])) {
    try {
        $curso_id = (int)($_POST['curso_id'] ?? 0);
        $asignatura_id = (int)($_POST['asignatura_id'] ?? 0);
        $mes = (int)($_POST['mes'] ?? 0);
        $anio = isset($_POST['anio']) ? (int)$_POST['anio'] : (int)$anio_activo;
        if ($anio < 2000 || $anio > 2100) $anio = (int)$anio_activo;
        $anio_lectivo_id = act_ensure_anio_lectivo_id($conexion, (int)$anio);
        if (!$anio_lectivo_id && (int)$anio === (int)$anio_activo) {
            $anio_lectivo_id = $anio_lectivo_id_activo;
        }
        
        if (!$isFuncionario) {
            throw new Exception('No autorizado');
        }
        if ((int)$rol_usuario === 3 && is_array($cursos_profesor) && !in_array($curso_id, $cursos_profesor, true)) {
            header('Content-Type: application/json');
            echo json_encode([]);
            exit;
        }
        
        $hasMatriculas = dbTableExists($conexion, 'matriculas');
        $usarMatriculas = false;
        if ($anio_lectivo_id && $hasMatriculas) {
            $stmtCnt = $conexion->prepare("SELECT COUNT(*) FROM matriculas WHERE id_curso = :id_curso AND id_anio_lectivo = :id_anio LIMIT 1");
            $stmtCnt->execute([':id_curso' => (int)$curso_id, ':id_anio' => (int)$anio_lectivo_id]);
            $usarMatriculas = ((int)($stmtCnt->fetchColumn() ?: 0)) > 0;
        }

        if ($usarMatriculas) {
            if ($hasMallaAnual) {
                $query_estudiantes = "
                    SELECT DISTINCT
                        a.id_alumno,
                        a.nombres,
                        a.apellidos,
                        a.estado,
                        asig.nombre as nombre_asignatura,
                        :mes as mes,
                        :anio as anio,
                        (SELECT promedio_final
                        FROM evaluaciones_alumnos ev
                        WHERE ev.id_alumno = a.id_alumno
                        AND ev.id_asignatura = :asignatura_id
                        AND ev.mes = :mes
                        AND ev.anio = :anio
                        AND ev.id_curso = :curso_id
                        LIMIT 1) as nota,
                        (SELECT COUNT(*)
                        FROM evaluaciones_alumnos ev
                        WHERE ev.id_alumno = a.id_alumno
                        AND ev.id_asignatura = :asignatura_id
                        AND ev.mes = :mes
                        AND ev.anio = :anio
                        AND ev.id_curso = :curso_id
                        LIMIT 1) as tiene_evaluacion
                    FROM matriculas m
                    INNER JOIN alumnos a ON a.id_alumno = m.id_alumno
                    INNER JOIN curso_asignatura_anio caa
                        ON caa.id_curso = m.id_curso
                       AND caa.id_anio_lectivo = m.id_anio_lectivo
                       AND caa.id_asignatura = :asignatura_id
                       AND caa.activa = 1
                    INNER JOIN asignaturas asig ON asig.id_asignatura = caa.id_asignatura
                    WHERE m.id_curso = :curso_id
                      AND m.id_anio_lectivo = :id_anio_lectivo
                      AND a.estado = 1
                    ORDER BY a.apellidos, a.nombres
                ";
            } else {
                $query_estudiantes = "
                    SELECT DISTINCT
                        a.id_alumno,
                        a.nombres,
                        a.apellidos,
                        a.estado,
                        asig.nombre as nombre_asignatura,
                        :mes as mes,
                        :anio as anio,
                        (SELECT promedio_final
                        FROM evaluaciones_alumnos ev
                        WHERE ev.id_alumno = a.id_alumno
                        AND ev.id_asignatura = :asignatura_id
                        AND ev.mes = :mes
                        AND ev.anio = :anio
                        AND ev.id_curso = :curso_id
                        LIMIT 1) as nota,
                        (SELECT COUNT(*)
                        FROM evaluaciones_alumnos ev
                        WHERE ev.id_alumno = a.id_alumno
                        AND ev.id_asignatura = :asignatura_id
                        AND ev.mes = :mes
                        AND ev.anio = :anio
                        AND ev.id_curso = :curso_id
                        LIMIT 1) as tiene_evaluacion
                    FROM matriculas m
                    INNER JOIN alumnos a ON a.id_alumno = m.id_alumno
                    INNER JOIN curso_asignatura ca
                        ON ca.id_curso = m.id_curso
                       AND ca.id_asignatura = :asignatura_id
                    INNER JOIN asignaturas asig ON asig.id_asignatura = ca.id_asignatura
                    WHERE m.id_curso = :curso_id
                      AND m.id_anio_lectivo = :id_anio_lectivo
                      AND a.estado = 1
                    ORDER BY a.apellidos, a.nombres
                ";
            }
        } else {
            $query_estudiantes = "
                SELECT DISTINCT
                    a.id_alumno,
                    a.nombres,
                    a.apellidos,
                    a.estado,
                    asig.nombre as nombre_asignatura,
                    :mes as mes,
                    :anio as anio,
                    (SELECT promedio_final
                    FROM evaluaciones_alumnos ev
                    WHERE ev.id_alumno = a.id_alumno
                    AND ev.id_asignatura = :asignatura_id
                    AND ev.mes = :mes
                    AND ev.anio = :anio
                    AND ev.id_curso = :curso_id
                    LIMIT 1) as nota,
                    (SELECT COUNT(*)
                    FROM evaluaciones_alumnos ev
                    WHERE ev.id_alumno = a.id_alumno
                    AND ev.id_asignatura = :asignatura_id
                    AND ev.mes = :mes
                    AND ev.anio = :anio
                    AND ev.id_curso = :curso_id
                    LIMIT 1) as tiene_evaluacion
                FROM evaluaciones_alumnos ev_seed
                INNER JOIN alumnos a ON a.id_alumno = ev_seed.id_alumno
                INNER JOIN asignaturas asig ON asig.id_asignatura = :asignatura_id
                WHERE ev_seed.id_curso = :curso_id
                  AND ev_seed.id_asignatura = :asignatura_id
                  AND ev_seed.anio = :anio
                  AND a.estado = 1
                ORDER BY a.apellidos, a.nombres
            ";
        }
        
        $stmt = $conexion->prepare($query_estudiantes);
        $params = [
            'curso_id' => $curso_id,
            'asignatura_id' => $asignatura_id,
            'mes' => $mes,
            'anio' => $anio
        ];
        if (strpos($query_estudiantes, ':id_anio_lectivo') !== false) {
            $params['id_anio_lectivo'] = $anio_lectivo_id;
        }
        $stmt->execute($params);
        
        $estudiantes = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        $meses = [
            1 => 'Enero', 2 => 'Febrero', 3 => 'Marzo', 4 => 'Abril',
            5 => 'Mayo', 6 => 'Junio', 7 => 'Julio', 8 => 'Agosto',
            9 => 'Septiembre', 10 => 'Octubre', 11 => 'Noviembre', 12 => 'Diciembre'
        ];
        
        foreach ($estudiantes as &$estudiante) {
            $estudiante['nombre_mes'] = $meses[$mes];
        }
        
        if (empty($estudiantes)) {
            header('Content-Type: application/json');
            echo json_encode(['message' => 'No se encontraron estudiantes para el curso y asignatura seleccionados']);
            exit;
        }
        
        header('Content-Type: application/json');
        echo json_encode($estudiantes);
        exit;
        
    } catch (Exception $e) {
        error_log("Error en la consulta: " . $e->getMessage());
        header('Content-Type: application/json');
        echo json_encode(['error' => 'Error en la base de datos: ' . $e->getMessage()]);
        exit;
    }
}

if (isset($_POST['buscar_meses'])) {
    try {
        $anio = isset($_POST['anio']) ? (int)$_POST['anio'] : (int)date('Y');
        $stmt = $conexion->prepare("
            SELECT DISTINCT mes
            FROM evaluaciones_alumnos
            WHERE mes IS NOT NULL AND anio = :anio
            ORDER BY mes
        ");
        $stmt->execute(['anio' => $anio]);
        $meses = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN) ?: []);
        header('Content-Type: application/json');
        echo json_encode($meses);
        exit;
    } catch (Exception $e) {
        header('Content-Type: application/json');
        echo json_encode(['error' => $e->getMessage()]);
        exit;
    }
}
?>

<?php include 'includes/header.php'; ?>

<!-- Add Select2 CSS -->
<link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/select2-bootstrap-5-theme@1.3.0/dist/select2-bootstrap-5-theme.min.css" />

<?php 
if (isset($_SESSION['id_rol']) && $_SESSION['id_rol'] == 3) {
    include 'includes/navbar_profesor.php';
} else {
    include 'includes/navbar.php';
}
?>

    <main class="admin-main">
        <div class="container-fluid">
            <!-- Page Header -->
        <div class="page-header">
            <div class="page-block">
                <div class="row align-items-center">
                    <div class="col-md-12">
                        <div class="page-header-title">
                            <h5 class="mb-0">Generar Informes</h5>
                        </div>
                        <ul class="breadcrumb">
                            <li class="breadcrumb-item"><a href="dashboard.php"><i class="bi bi-house"></i></a></li>
                            <li class="breadcrumb-item"><a href="#!">Informes</a></li>
                            <li class="breadcrumb-item active">Evaluación de Estudiantes</li>
                        </ul>
                    </div>
                </div>
            </div>
        </div>
            <!-- Pestañas de navegación de Informes -->
            <ul class="nav nav-tabs mb-4 border-bottom-0" id="informesTabs" role="tablist">
                <li class="nav-item" role="presentation">
                    <button class="nav-link active fw-bold" id="tab-individual" data-bs-toggle="tab" data-bs-target="#content-individual" type="button" role="tab">
                        <i class="bi bi-person me-2"></i>Informe Individual por Estudiante
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link fw-bold" id="tab-general" data-bs-toggle="tab" data-bs-target="#content-general" type="button" role="tab">
                        <i class="bi bi-people me-2"></i>Informe General del Curso
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link fw-bold" id="tab-rendimiento" data-bs-toggle="tab" data-bs-target="#content-rendimiento" type="button" role="tab">
                        <i class="bi bi-graph-up me-2"></i>Rendimiento en Asignatura
                    </button>
                </li>
            </ul>

            <!-- [ Main Content ] start -->
            <div class="tab-content" id="informesTabsContent">
                <!-- Pestaña 1: Informe Individual -->
                <div class="tab-pane fade show active" id="content-individual" role="tabpanel">
                    <div class="card shadow-sm border-0 mb-4">
                        <div class="card-header bg-white border-bottom-0">
                            <h5 class="mb-0 text-primary">Filtros de Búsqueda</h5>
                        </div>
                        <div class="card-body">
                            <form id="formFiltros">
                                <div class="row">
                                    <div class="col-md-3">
                                        <div class="mb-3">
                                            <label class="form-label" for="curso">Curso</label>
                                            <select class="form-select" id="curso" name="curso">
                                                <option value="">Seleccione un curso</option>
                                                <?php foreach ($cursos as $curso): ?>
                                                    <option value="<?php echo htmlspecialchars($curso['id_curso']); ?>">
                                                        <?php echo htmlspecialchars($curso['nombre']); ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                    </div>
                                    <div class="col-md-3">
                                        <div class="mb-3">
                                            <label class="form-label" for="asignatura">Asignatura</label>
                                            <select class="form-select" id="asignatura" name="asignatura" disabled>
                                                <option value="">Seleccione una asignatura</option>
                                            </select>
                                        </div>
                                    </div>
                                    <div class="col-md-3">
                                        <div class="mb-3">
                                            <label class="form-label" for="anio">Año</label>
                                            <select class="form-select" id="anio" name="anio">
                                                <?php foreach ($anios_disponibles as $anio_item): ?>
                                                    <option value="<?php echo (int)$anio_item; ?>" <?php echo ((int)$anio_item === (int)$anio_seleccionado) ? 'selected' : ''; ?>>
                                                        <?php echo (int)$anio_item; ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                    </div>
                                    <div class="col-md-3">
                                        <div class="mb-3">
                                            <label class="form-label" for="mes">Mes</label>
                                            <select class="form-select" id="mes" name="mes" disabled>
                                                <option value="">Seleccione un mes</option><?php
                                                try {
                                                    // Obtener solo los meses que tienen evaluaciones registradas
                                                    $stmt_meses_con_datos = $conexion->prepare("
                                                        SELECT DISTINCT mes 
                                                        FROM evaluaciones_alumnos 
                                                        WHERE mes IS NOT NULL AND anio = :anio
                                                        ORDER BY mes
                                                    ");
                                                    $stmt_meses_con_datos->execute(['anio' => $anio_seleccionado]);
                                                    
                                                    $nombres_meses = array(
                                                        1 => "Enero", 2 => "Febrero", 3 => "Marzo",
                                                        4 => "Abril", 5 => "Mayo", 6 => "Junio",
                                                        7 => "Julio", 8 => "Agosto", 9 => "Septiembre",
                                                        10 => "Octubre", 11 => "Noviembre", 12 => "Diciembre"
                                                    );
                                                    
                                                    // Mostrar solo los meses que tienen datos
                                                    while ($row = $stmt_meses_con_datos->fetch(PDO::FETCH_ASSOC)) {
                                                        $mes_num = $row['mes'];
                                                        if (isset($nombres_meses[$mes_num])) {
                                                            $mes_nombre = $nombres_meses[$mes_num];
                                                            
                                                            $selected = (isset($_POST['mes']) && $_POST['mes'] == $mes_num) ? 'selected' : '';
                                                            echo "<option value='{$mes_num}' {$selected}>{$mes_nombre}</option>";
                                                        }
                                                    }
                                                } catch (PDOException $e) {
                                                    // No mostrar nada en caso de error para evitar opciones vacías
                                                    error_log("Error al cargar meses: " . $e->getMessage());
                                                }
                                                ?>
                                            </select>
                                        </div>
                                    </div>
                                </div>
                            </form>
                        </div>
                    </div>
                    
                    <div class="card shadow-sm border-0">
                        <div class="card-header bg-white border-bottom-0 d-flex justify-content-between align-items-center">
                            <h5 class="mb-0 text-primary">Listado de Estudiantes</h5>
                            <div class="d-none" id="filtro-busqueda-container">
                                <div class="input-group">
                                    <span class="input-group-text"><i class="bi bi-search"></i></span>
                                    <input type="text" class="form-control" id="searchEstudiante" placeholder="Buscar alumno...">
                                </div>
                            </div>
                        </div>
                        <div class="card-body p-0">
                            <div class="table-responsive">
                                <table class="table table-hover mb-0">
                                    <thead>
                                        <tr>
                                            <th width="60">#</th>
                                            <th>Nombre del Alumno</th>
                                            <th>Asignatura</th>
                                            <th>Mes</th>
                                            <th>Nota</th>
                                            <th class="text-end">Acciones</th>
                                        </tr>
                                    </thead>
                                    <tbody id="lista-alumnos-asignatura">
                                        <tr>
                                            <td colspan="6" class="text-center p-4">
                                                <div class="text-muted">
                                                    <i class="bi bi-info-circle me-2"></i>
                                                    Seleccione un curso, una asignatura y un mes para ver los estudiantes
                                                </div>
                                            </td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Pestaña 2: Informe General del Curso -->
                <div class="tab-pane fade" id="content-general" role="tabpanel">
                    <div class="card shadow-sm border-0 mb-4">
                        <div class="card-header bg-white border-bottom-0">
                            <h5 class="mb-0 text-primary">Informe General del Curso</h5>
                        </div>
                        <div class="card-body">
                            <div class="row g-3">
                                <div class="col-md-3">
                                    <label class="form-label fw-bold">Curso</label>
                                    <select class="form-select" id="gen_curso">
                                        <option value="">Seleccione un curso</option>
                                        <?php foreach ($cursos as $c): ?>
                                            <option value="<?= $c['id_curso'] ?>"><?= htmlspecialchars($c['nombre']) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label fw-bold">Asignatura</label>
                                    <select class="form-select" id="gen_asignatura" disabled>
                                        <option value="">Todas las asignaturas</option>
                                    </select>
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label fw-bold">Año</label>
                                    <select class="form-select" id="gen_anio">
                                        <?php foreach ($anios_disponibles as $a): ?>
                                            <option value="<?= $a ?>" <?= $a == $anio_seleccionado ? 'selected' : '' ?>><?= $a ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label fw-bold">Mes</label>
                                    <select class="form-select" id="gen_mes">
                                        <option value="">Todos los meses</option>
                                        <option value="3">Marzo</option>
                                        <option value="4">Abril</option>
                                        <option value="5">Mayo</option>
                                        <option value="6">Junio</option>
                                        <option value="7">Julio</option>
                                        <option value="8">Agosto</option>
                                        <option value="9">Septiembre</option>
                                        <option value="10">Octubre</option>
                                        <option value="11">Noviembre</option>
                                        <option value="12">Diciembre</option>
                                    </select>
                                </div>
                            </div>
                            <div class="mt-3 d-flex gap-2">
                                <button type="button" class="btn btn-primary" id="btnConsultarGeneral"><i class="bi bi-search me-1"></i> Generar Informe</button>
                                <button type="button" class="btn btn-outline-secondary" onclick="window.print()"><i class="bi bi-printer me-1"></i> Imprimir</button>
                            </div>
                        </div>
                    </div>

                    <div class="card shadow-sm border-0">
                        <div class="card-body" id="contenedorGeneralResultados">
                            <div class="text-center text-muted py-5">
                                <i class="bi bi-people fs-1 d-block mb-2"></i>
                                Seleccione los filtros para generar el informe general del curso.
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Pestaña 3: Rendimiento por Asignatura -->
                <div class="tab-pane fade" id="content-rendimiento" role="tabpanel">
                    <div class="card shadow-sm border-0 mb-4">
                        <div class="card-header bg-white border-bottom-0">
                            <h5 class="mb-0 text-primary">Rendimiento en Asignatura</h5>
                        </div>
                        <div class="card-body">
                            <div class="row g-3">
                                <div class="col-md-4">
                                    <label class="form-label fw-bold">Curso</label>
                                    <select class="form-select" id="rend_curso">
                                        <option value="">Seleccione un curso</option>
                                        <?php foreach ($cursos as $c): ?>
                                            <option value="<?= $c['id_curso'] ?>"><?= htmlspecialchars($c['nombre']) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label fw-bold">Asignatura</label>
                                    <select class="form-select" id="rend_asignatura" disabled>
                                        <option value="">Todas las asignaturas</option>
                                    </select>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label fw-bold">Año</label>
                                    <select class="form-select" id="rend_anio">
                                        <?php foreach ($anios_disponibles as $a): ?>
                                            <option value="<?= $a ?>" <?= $a == $anio_seleccionado ? 'selected' : '' ?>><?= $a ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                            <div class="mt-3 d-flex gap-2">
                                <button type="button" class="btn btn-primary" id="btnConsultarRendimiento"><i class="bi bi-bar-chart me-1"></i> Consultar Rendimiento</button>
                                <button type="button" class="btn btn-outline-secondary" onclick="window.print()"><i class="bi bi-printer me-1"></i> Imprimir</button>
                            </div>
                        </div>
                    </div>

                    <div class="card shadow-sm border-0">
                        <div class="card-body" id="contenedorRendimientoResultados">
                            <div class="text-center text-muted py-5">
                                <i class="bi bi-graph-up fs-1 d-block mb-2"></i>
                                Seleccione curso y año para consultar el rendimiento semestral y anual.
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <!-- [ Main Content ] end -->
        </div>
    </main>

    <!-- Modal Evaluación de Indicadores -->
    <div class="modal fade" id="modalNotas" tabindex="-1" aria-labelledby="modalNotasLabel" aria-hidden="true">
      <div class="modal-dialog modal-xl">
        <div class="modal-content">
          <div class="modal-header" style="background-color: #f8f9fa;">
            <h5 class="modal-title" id="modalNotasLabel">
              Evaluación de Indicadores:
              <span id="nombre-estudiante-modal" style="color: #4680ff; font-weight: bold; margin-left: 10px;"></span>
            </h5>
            <div class="d-flex align-items-center">
                <button type="button" class="btn btn-outline-secondary me-2" id="btnAnteriorEstudiante" style="display: none;" data-bs-toggle="tooltip" data-bs-trigger="hover">
                    <i class="bi bi-chevron-left"></i> Anterior
                </button>
                <button type="button" class="btn btn-outline-primary me-2" id="btnSiguienteEstudiante" data-bs-toggle="tooltip" data-bs-trigger="hover">
                    Siguiente <i class="bi bi-chevron-right"></i>
                </button>
                <button type="button" class="btn btn-outline-danger ms-2" id="btnCerrarModal" data-bs-dismiss="modal">
                    <i class="bi bi-x-lg"></i>
                </button>
            </div>
          </div>
          <div class="modal-body">
            <input type="hidden" id="alumno_id_actual">
            <input type="hidden" id="asignatura_id_actual">
            <input type="hidden" id="mes_actual">
            <div id="indicadores-container"></div>
          </div>
          <div class="modal-footer justify-content-between">
            <div class="d-flex align-items-center">
                <h5 class="mb-0 me-2">Promedio General:</h5>
                <h4 class="mb-0 text-primary" id="promedio-general">0.0</h4>
            </div>
            <div>
                <button type="button" 
                    class="btn btn-primary btn-imprimir" 
                    id="btnImprimirModal"
                    data-id-alumno=""
                    data-nombre-alumno=""
                    data-asignatura-id=""
                    data-mes=""
                    data-bs-toggle="tooltip"
                    title="Generar informe PDF">
                    <i class="bi bi-printer"></i>
                    Imprimir
                </button>
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                    <i class="bi bi-x-lg"></i> Cerrar
                </button>
            </div>
          </div>
        </div>
      </div>
    </div>

    <!-- Required Js -->
    <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

    <script>
    // Variable global para la instancia del modal
    let modalNotasInstance = null;

    document.addEventListener('DOMContentLoaded', function() {
        function reinicializarTooltips() {
            document.querySelectorAll('[data-bs-toggle="tooltip"]').forEach((el) => {
                const instance = bootstrap.Tooltip.getInstance(el);
                if (instance) instance.dispose();

                const trigger = el.getAttribute('data-bs-trigger');
                const options = { container: 'body' };
                if (trigger) options.trigger = trigger;
                new bootstrap.Tooltip(el, options);
            });
        }

        function setDisabled(selectEl, disabled) {
            selectEl.disabled = disabled;
        }

        // Inicializar el modal
        const modalElement = document.getElementById('modalNotas');
        if (modalElement) {
            modalNotasInstance = new bootstrap.Modal(modalElement);
        }

        // Filtro de búsqueda de estudiantes
        const searchEstudiante = document.getElementById('searchEstudiante');
        if (searchEstudiante) {
            searchEstudiante.addEventListener('keyup', function() {
                const searchTerm = this.value.toLowerCase();
                const filas = document.querySelectorAll('#lista-alumnos-asignatura .fila-estudiante');
                
                filas.forEach(function(fila) {
                    const nombreEstudiante = fila.querySelector('td:nth-child(2)').textContent.toLowerCase();
                    if (nombreEstudiante.includes(searchTerm)) {
                        fila.style.display = '';
                    } else {
                        fila.style.display = 'none';
                    }
                });
            });
        }
        const curso = document.getElementById('curso');
        const asignatura = document.getElementById('asignatura');
        const anio = document.getElementById('anio');
        const mes = document.getElementById('mes');
        const profesorId = <?php echo isset($id_profesor) ? (int)$id_profesor : 'null'; ?>;
        const btnCerrarModal = document.getElementById('btnCerrarModal');
        const btnAnteriorEstudiante = document.getElementById('btnAnteriorEstudiante');
        const btnSiguienteEstudiante = document.getElementById('btnSiguienteEstudiante');
        const btnImprimirModal = document.getElementById('btnImprimirModal');
        
        let estudiantesLista = [];
        let indiceActual = 0;
        let evaluacionesPendientes = false;

        // Función para cargar asignaturas según el curso seleccionado
        curso.addEventListener('change', function() {
            const cursoId = this.value;
            const asignaturaSelect = document.getElementById('asignatura');
            const filtroContainer = document.getElementById('filtro-busqueda-container');
            filtroContainer.style.display = 'none'; // Ocultar filtro al cambiar curso
            
            if (!cursoId) {
                asignaturaSelect.innerHTML = '';
                asignaturaSelect.appendChild(new Option('Primero seleccione un curso', '', true, true));
                setDisabled(asignaturaSelect, true);
                setDisabled(mes, true);
                return;
            }

            asignaturaSelect.innerHTML = '';
            asignaturaSelect.appendChild(new Option('Cargando asignaturas...', '', true, true));
            setDisabled(asignaturaSelect, true);
            setDisabled(mes, true);

            fetch('informes.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: `buscar_asignaturas=1&curso_id=${cursoId}&profesor_id=${profesorId}`
            })
            .then(async response => {
                const text = await response.text();
                try {
                    return JSON.parse(text);
                } catch (e) {
                    throw new Error(text);
                }
            })
            .then(data => {
                asignaturaSelect.innerHTML = '';
                asignaturaSelect.appendChild(new Option('Seleccione una asignatura', '', true, true));
                
                if (Array.isArray(data)) {
                    data.forEach(asignaturaItem => {
                        asignaturaSelect.appendChild(new Option(asignaturaItem.nombre, asignaturaItem.id_asignatura, false, false));
                    });
                }
                
                setDisabled(asignaturaSelect, false);
            })
            .catch(error => {
                console.log('Error:', error);
                asignaturaSelect.innerHTML = '';
                asignaturaSelect.appendChild(new Option('Error al cargar asignaturas', '', true, true));
                setDisabled(asignaturaSelect, false);
            });
        });

        // Función para manejar cambio de asignatura
        asignatura.addEventListener('change', function() {
            setDisabled(mes, !this.value);
            const filtroContainer = document.getElementById('filtro-busqueda-container');
            filtroContainer.style.display = 'none'; // Ocultar filtro al cambiar asignatura
            if (!this.value) {
                document.getElementById('lista-alumnos-asignatura').innerHTML = 
                    '<tr><td colspan="6" class="text-center">Seleccione una asignatura</td></tr>';
            }
        });

        if (anio) {
            anio.addEventListener('change', function() {
                const anioValue = this.value;
                fetch('informes.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: `buscar_meses=1&anio=${encodeURIComponent(anioValue)}`
                })
                .then(async response => {
                    const text = await response.text();
                    try {
                        return JSON.parse(text);
                    } catch (e) {
                        throw new Error(text);
                    }
                })
                .then(data => {
                    const nombresMeses = {
                        1: 'Enero', 2: 'Febrero', 3: 'Marzo', 4: 'Abril',
                        5: 'Mayo', 6: 'Junio', 7: 'Julio', 8: 'Agosto',
                        9: 'Septiembre', 10: 'Octubre', 11: 'Noviembre', 12: 'Diciembre'
                    };
                    mes.innerHTML = '';
                    mes.appendChild(new Option('Seleccione un mes', '', true, true));
                    if (Array.isArray(data)) {
                        data.forEach(m => {
                            const mesNum = parseInt(m, 10);
                            if (nombresMeses[mesNum]) {
                                mes.appendChild(new Option(nombresMeses[mesNum], mesNum, false, false));
                            }
                        });
                    }
                    setDisabled(mes, !asignatura.value);
                })
                .catch(() => {});
            });
        }

        // Función para manejar cambio de mes
        mes.addEventListener('change', function() {
            if (this.value && curso.value && asignatura.value) {
                cargarEstudiantesPorAsignatura();
            }
        });

        // Función para cargar estudiantes según los filtros seleccionados
        function cargarEstudiantesPorAsignatura() {
            const cursoId = curso.value;
            const asignaturaId = asignatura.value;
            const mesActual = mes.value;
            const anioActual = anio ? anio.value : '';

            fetch('informes.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: `buscar_estudiantes=1&curso_id=${cursoId}&asignatura_id=${asignaturaId}&mes=${mesActual}&anio=${encodeURIComponent(anioActual)}`
            })
            .then(async response => {
                const text = await response.text();
                try {
                    return JSON.parse(text);
                } catch (e) {
                    throw new Error(text);
                }
            })
            .then(data => {
                const tbody = document.getElementById('lista-alumnos-asignatura');
                
                if (data.message) {
                    tbody.innerHTML = `<tr><td colspan="6" class="text-center">${data.message}</td></tr>`;
                    estudiantesLista = [];
                    const filtroContainer = document.getElementById('filtro-busqueda-container');
                    filtroContainer.style.display = 'none'; // Ocultar filtro si no hay estudiantes
                    return;
                }
                
                if (data.error) {
                    tbody.innerHTML = `<tr><td colspan="6" class="text-center">Error: ${data.error}</td></tr>`;
                    estudiantesLista = [];
                    const filtroContainer = document.getElementById('filtro-busqueda-container');
                    filtroContainer.style.display = 'none'; // Ocultar filtro si hay error
                    return;
                }

                if (!Array.isArray(data) || data.length === 0 || typeof data[0] !== 'object' || data[0] === null) {
                    tbody.innerHTML = `<tr><td colspan="6" class="text-center">No hay datos para mostrar</td></tr>`;
                    estudiantesLista = [];
                    const filtroContainer = document.getElementById('filtro-busqueda-container');
                    filtroContainer.style.display = 'none';
                    return;
                }
                
                const estudiantesNormalizados = data.map(est => ({
                    ...est,
                    id_alumno: est.id_alumno ?? est.id ?? est.alumno_id
                }));

                estudiantesLista = estudiantesNormalizados.map(est => ({ 
                    id: est.id_alumno, 
                    nombre: `${est.apellidos}, ${est.nombres}`,
                    nota: est.nota,
                    estado: est.estado
                }));
                
                tbody.innerHTML = estudiantesNormalizados.map((estudiante, idx) => `
                    <tr class="fila-estudiante">
                        <td class="text-muted">${idx + 1}</td>
                        <td>${estudiante.apellidos}, ${estudiante.nombres}</td>
                        <td>${estudiante.nombre_asignatura}</td>
                        <td>${estudiante.nombre_mes}</td>
                        <td>${estudiante.nota ? estudiante.nota : '-'}</td>
                        <td>
                            <div class="btn-group">
                                <button type="button"
                                    class="btn btn-info btn-sm btn-detalle me-2"
                                    data-id-alumno="${estudiante.id_alumno}"
                                    data-nombre-alumno="${estudiante.apellidos}, ${estudiante.nombres}"
                                    data-asignatura-id="${asignaturaId}"
                                    data-mes="${mesActual}"
                                    data-bs-toggle="tooltip"
                                    title="Ver detalle de evaluación"
                                    ${estudiante.estado == 0 ? 'disabled' : ''}>
                                    <i class="bi bi-eye"></i>
                                    Ver Detalle
                                </button>
                                <button type="button"
                                    class="btn btn-primary btn-sm btn-imprimir"
                                    data-id-alumno="${estudiante.id_alumno}"
                                    data-nombre-alumno="${estudiante.apellidos}, ${estudiante.nombres}"
                                    data-asignatura-id="${asignaturaId}"
                                    data-mes="${mesActual}"
                                    data-bs-toggle="tooltip"
                                    title="Generar informe PDF"
                                    ${estudiante.estado == 0 ? 'disabled' : ''}>
                                    <i class="bi bi-printer"></i>
                                    Imprimir
                                </button>
                            </div>
                        </td>
                    </tr>
                `).join('');
                
                // Mostrar el filtro de búsqueda cuando hay estudiantes
                const filtroContainer = document.getElementById('filtro-busqueda-container');
                if (data.length > 0) {
                    filtroContainer.style.display = 'block';
                    // Limpiar el campo de búsqueda
                    document.getElementById('searchEstudiante').value = '';
                } else {
                    filtroContainer.style.display = 'none';
                }
                
                // Agregar event listeners a los botones de detalle
                document.querySelectorAll('.btn-detalle').forEach(btn => {
                    if (!btn.disabled) {
                        btn.addEventListener('click', function() {
                            const alumnoId = this.getAttribute('data-id-alumno');
                            const nombreAlumno = this.getAttribute('data-nombre-alumno');
                            const asignaturaId = this.getAttribute('data-asignatura-id');
                            const mes = this.getAttribute('data-mes');
                            // Siempre cargar la evaluación existente
                            abrirModalEvaluacion(alumnoId, nombreAlumno, asignaturaId, mes, true);
                        });
                    }
                });

                // Agregar event listeners a los botones de imprimir de la tabla
                document.querySelectorAll('.btn-imprimir').forEach(btn => {
                    if (!btn.disabled) {
                        btn.addEventListener('click', function(event) {
                            event.stopPropagation(); // Evita que se disparen otros eventos
                            const alumnoId = this.getAttribute('data-id-alumno');
                            const nombreAlumno = this.getAttribute('data-nombre-alumno');
                            const asignaturaId = this.getAttribute('data-asignatura-id');
                            const mes = this.getAttribute('data-mes');
                            const anioSeleccionado = anio ? anio.value : '';
                            generarInformePDF(alumnoId, nombreAlumno, asignaturaId, mes, anioSeleccionado);
                        });
                    }
                });
                
                reinicializarTooltips();
            })
            .catch(error => {
                console.error('Error:', error);
                document.getElementById('lista-alumnos-asignatura').innerHTML = 
                    '<tr><td colspan="6" class="text-center">Error al cargar los estudiantes</td></tr>';
            });
        }

        // Función para actualizar los botones de navegación
        function actualizarBotonesNavegacion() {
            // Botón Anterior
            if (indiceActual > 0) {
                btnAnteriorEstudiante.style.display = 'inline-block';
                btnAnteriorEstudiante.setAttribute('title', `Anterior: ${estudiantesLista[indiceActual - 1].nombre}`);
            } else {
                btnAnteriorEstudiante.style.display = 'none';
            }
            
            // Botón Siguiente
            if (indiceActual < estudiantesLista.length - 1) {
                btnSiguienteEstudiante.style.display = 'inline-block';
                btnSiguienteEstudiante.setAttribute('title', `Siguiente: ${estudiantesLista[indiceActual + 1].nombre}`);
            } else {
                btnSiguienteEstudiante.style.display = 'none';
            }
        }

        // Función para abrir el modal de evaluación
        function abrirModalEvaluacion(alumnoId, nombreAlumno, asignaturaId, mes, evaluacionPrevia) {
            if (alumnoId === 'undefined' || alumnoId === 'null') alumnoId = null;
            console.log('Estableciendo valores:', {
                alumnoId,
                asignaturaId,
                mes
            });
            
            if (!alumnoId || !asignaturaId || !mes) {
                alert('Error: Faltan parámetros requeridos para abrir la evaluación');
                return;
            }
            
            // Encontrar el índice actual del estudiante en la lista
            indiceActual = estudiantesLista.findIndex(est => est.id == alumnoId);
            if (indiceActual === -1) {
                alert('Error: No se pudo encontrar el estudiante en la lista');
                return;
            }
            
            // Actualizar visibilidad y tooltips de los botones de navegación
            actualizarBotonesNavegacion();
            
            document.getElementById('nombre-estudiante-modal').textContent = nombreAlumno;
            document.getElementById('alumno_id_actual').value = alumnoId;
            document.getElementById('asignatura_id_actual').value = asignaturaId;
            document.getElementById('mes_actual').value = mes;
            
            // Verificar que los valores se establecieron correctamente
            console.log('Valores establecidos:', {
                alumno_id: document.getElementById('alumno_id_actual').value,
                asignatura_id: document.getElementById('asignatura_id_actual').value,
                mes: document.getElementById('mes_actual').value,
                nombre: document.getElementById('nombre-estudiante-modal').textContent
            });
            
            cargarIndicadores(alumnoId, asignaturaId, mes, evaluacionPrevia, nombreAlumno);
            
            reinicializarTooltips();
        }

        // Función para cargar los indicadores en el modal
        function cargarIndicadores(alumnoId, asignaturaId, mes, evaluacionPrevia, nombreAlumno) {
    if (!asignaturaId) {
        alert('Error: No se ha seleccionado una asignatura');
        return;
    }

    fetch('obtener_indicadores.php', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/x-www-form-urlencoded',
        },
        body: `asignatura_id=${asignaturaId}&alumno_id=${alumnoId}&mes=${mes}`
    })
    .then(response => {
        if (!response.ok) {
            throw new Error('Error en la respuesta del servidor');
        }
        return response.json();
    })
    .then(indicadores => {
        if (indicadores.error) {
            throw new Error(indicadores.error);
        }
        
        if (evaluacionPrevia) {
            return fetch('obtener_evaluacion.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: `alumno_id=${alumnoId}&asignatura_id=${asignaturaId}&mes=${mes}`
            })
            .then(r => r.json())
            .then(evaluacionExistente => {
                return { indicadores, evaluacionExistente };
            });
        }
        return { indicadores, evaluacionExistente: null };
    })
    .then(({ indicadores, evaluacionExistente }) => {
        let html = '<div class="container-fluid">';
        let sumaNotas = 0;
        
        indicadores.forEach(indicador => {
            const notaIndicadorId = `nota-indicador-${indicador.id}`;
            const descriptoresMarcados = indicador.descriptores ? indicador.descriptores.reduce((total, descriptor) => {
                return total + (evaluacionExistente && 
                    evaluacionExistente.descriptores && 
                    evaluacionExistente.descriptores[descriptor.id] === 1 ? 1 : 0);
            }, 0) : 0;
            
            const totalDescriptores = indicador.descriptores ? indicador.descriptores.length : 1;
            const porcentaje = (descriptoresMarcados / totalDescriptores) * 100;
            const nota = porcentaje === 0 ? 1.0 : 1.0 + (porcentaje * 6.0 / 100);
            const notaRedondeada = Math.round(nota * 10) / 10;
            
            sumaNotas += notaRedondeada;
            
            html += `
                <div class="row mb-3">
                    <div class="col-12">
                        <div class="card">
                            <div class="card-body">
                                <h6 class="mb-2" data-bs-toggle="tooltip" title="${indicador.norma || ''}">
                                    ${indicador.descripcion || 'Indicador sin descripción'}
                                </h6>
                                <div class="d-flex flex-column gap-2">
                                    ${indicador.descriptores ? indicador.descriptores.map(descriptor => {
                                        const estaChecked = evaluacionExistente && 
                                            evaluacionExistente.descriptores && 
                                            evaluacionExistente.descriptores[descriptor.id] === 1;
                                        return `
                                            <div class="d-flex align-items-center">
                                                <i class="bi ${estaChecked ? 'bi-check-circle-fill text-success' : 'bi-x-circle-fill text-danger'}"></i>
                                                <span class="ms-2">
                                                    ${descriptor.descriptor || 'Descriptor sin descripción'}
                                                </span>
                                            </div>`;
                                    }).join('') : 'No hay descriptores disponibles'}
                                </div>
                                <div class="mt-2">
                                    <strong>Nota: </strong>
                                    <span class="nota-indicador" id="${notaIndicadorId}">
                                        ${notaRedondeada.toFixed(1)}
                                    </span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>`;
        });
        
        // Calcular el promedio general
        const promedioGeneral = indicadores.length > 0 ? sumaNotas / indicadores.length : 0;
        
        html += '</div>';
        
        document.getElementById('indicadores-container').innerHTML = html;
        
        // Actualizar el promedio general en el footer del modal
        document.getElementById('promedio-general').textContent = promedioGeneral.toFixed(1);

        reinicializarTooltips();
        
        // Actualizar el botón de imprimir del modal con los datos correctos
        actualizarBotonImprimirModal(alumnoId, nombreAlumno, asignaturaId, mes);
        
        // Mostrar el modal
        if (modalNotasInstance) {
            modalNotasInstance.show();
        }
    })
    .catch(error => {
        console.error('Error al cargar indicadores:', error);
        alert('Error al cargar los indicadores: ' + error.message);
    });
}

        // Función para mostrar alerta de estudiante deshabilitado
        function alertaEstudianteDeshabilitado() {
            alert('Este estudiante está deshabilitado y no puede ser evaluado.');
        }

        // Función para retroceder al estudiante anterior
        function retrocederAnterior() {
            if (indiceActual > 0) {
                indiceActual--;
                const anterior = estudiantesLista[indiceActual];
                const asignaturaId = document.getElementById('asignatura').value;
                const mes = document.getElementById('mes').value;
                
                abrirModalEvaluacion(
                    anterior.id, 
                    anterior.nombre, 
                    asignaturaId, 
                    mes, 
                    anterior.nota !== undefined
                );
            } else {
                alert('No hay estudiantes anteriores en la lista.');
            }
        }

        // Función para avanzar al siguiente estudiante
        function avanzarSiguiente() {
            if (indiceActual < estudiantesLista.length - 1) {
                indiceActual++;
                const siguiente = estudiantesLista[indiceActual];
                const asignaturaId = document.getElementById('asignatura').value;
                const mes = document.getElementById('mes').value;
                
                if (siguiente.estado == 0) {
                    alertaEstudianteDeshabilitado();
                    if (indiceActual < estudiantesLista.length - 1) {
                        avanzarSiguiente();
                    }
                    return;
                }
                
                abrirModalEvaluacion(
                    siguiente.id, 
                    siguiente.nombre, 
                    asignaturaId, 
                    mes, 
                    siguiente.nota !== undefined
                );
            } else {
                alert('No hay más estudiantes en la lista.');
            }
        }

        // Event listeners para los botones de navegación
        if (btnAnteriorEstudiante) {
            btnAnteriorEstudiante.addEventListener('click', (ev) => {
                const instance = bootstrap.Tooltip.getInstance(btnAnteriorEstudiante);
                if (instance) instance.hide();
                btnAnteriorEstudiante.blur();
                retrocederAnterior(ev);
            });
        }
        if (btnSiguienteEstudiante) {
            btnSiguienteEstudiante.addEventListener('click', (ev) => {
                const instance = bootstrap.Tooltip.getInstance(btnSiguienteEstudiante);
                if (instance) instance.hide();
                btnSiguienteEstudiante.blur();
                avanzarSiguiente(ev);
            });
        }

        // Event listener para el botón Cerrar en el header
        if (btnCerrarModal) {
            btnCerrarModal.addEventListener('click', function() {
                if (modalNotasInstance) modalNotasInstance.hide();
            });
        }

        // Función mejorada para generar PDF con indicador de carga
        function generarInformePDF(alumnoId, nombreAlumno, asignaturaId, mes, anioSeleccionado) {
            if (alumnoId === 'undefined' || alumnoId === 'null') alumnoId = null;
            if (!alumnoId || !asignaturaId || !mes) {
                alert('Error: Faltan datos necesarios para generar el informe');
                return;
            }
            
            // Mostrar indicador de carga
            mostrarIndicadorCarga('Generando informe PDF...');
            
            const anioParam = anioSeleccionado ? `&anio=${encodeURIComponent(anioSeleccionado)}` : '';
            const url = `generar_informe_pdf.php?alumno_id=${alumnoId}&asignatura_id=${asignaturaId}&mes=${mes}${anioParam}`;
            
            fetch(url, { headers: { 'Accept': 'application/pdf' } })
                .then(async response => {
                    const contentType = (response.headers.get('content-type') || '').toLowerCase();
                    if (!response.ok) {
                        const txt = await response.text().catch(() => '');
                        throw new Error(txt || 'Error al generar el PDF');
                    }
                    if (!contentType.includes('application/pdf')) {
                        const txt = await response.text().catch(() => '');
                        throw new Error(txt || 'Respuesta inesperada al generar el PDF');
                    }
                    const blob = await response.blob();
                    const fileURL = URL.createObjectURL(blob);
                    mostrarPdfEnModal(fileURL, `Informe: ${nombreAlumno || ''}`, `informe_estudiante_${alumnoId}.pdf`);
                    ocultarIndicadorCarga();
                })
                .catch(error => {
                    console.error('Error:', error);
                    ocultarIndicadorCarga();
                    alert('Error al generar el PDF: ' + error.message);
                });
        }

        let __pdfPreviewUrl = null;
        let __pdfPreviewModalInstance = null;

        function mostrarPdfEnModal(href, titulo, filename) {
            let modal = document.getElementById('pdfPreviewModal');
            if (!modal) {
                modal = document.createElement('div');
                modal.className = 'modal fade';
                modal.id = 'pdfPreviewModal';
                modal.tabIndex = -1;
                modal.setAttribute('aria-hidden', 'true');
                modal.innerHTML = `
                    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
                        <div class="modal-content">
                            <div class="modal-header">
                                <h5 class="modal-title" id="pdfPreviewModalTitle"></h5>
                                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                            </div>
                            <div class="modal-body p-0">
                                <iframe id="pdfPreviewFrame" style="width:100%;height:80vh;border:0;" loading="lazy"></iframe>
                            </div>
                            <div class="modal-footer">
                                <a class="btn btn-outline-secondary" id="pdfPreviewDownload" download>Descargar</a>
                                <button type="button" class="btn btn-primary" data-bs-dismiss="modal">Cerrar</button>
                            </div>
                        </div>
                    </div>
                `;
                document.body.appendChild(modal);
                modal.addEventListener('hidden.bs.modal', () => {
                    const frame = document.getElementById('pdfPreviewFrame');
                    if (frame) frame.src = 'about:blank';
                    if (__pdfPreviewUrl) {
                        try { URL.revokeObjectURL(__pdfPreviewUrl); } catch (e) {}
                        __pdfPreviewUrl = null;
                    }
                });
            }

            if (__pdfPreviewUrl) {
                try { URL.revokeObjectURL(__pdfPreviewUrl); } catch (e) {}
            }
            __pdfPreviewUrl = href;

            const titleEl = document.getElementById('pdfPreviewModalTitle');
            if (titleEl) titleEl.textContent = titulo || 'PDF';
            const frame = document.getElementById('pdfPreviewFrame');
            if (frame) frame.src = href;
            const dl = document.getElementById('pdfPreviewDownload');
            if (dl) {
                dl.href = href;
                dl.download = filename || 'informe.pdf';
            }

            __pdfPreviewModalInstance = bootstrap.Modal.getOrCreateInstance(modal);
            __pdfPreviewModalInstance.show();
        }

        // Función para mostrar indicador de carga
        function mostrarIndicadorCarga(mensaje = 'Cargando...') {
            // Crear overlay si no existe
            let overlay = document.getElementById('loading-overlay');
            if (!overlay) {
                overlay = document.createElement('div');
                overlay.id = 'loading-overlay';
                overlay.innerHTML = `
                    <div class="loading-content">
                        <div class="spinner"></div>
                        <p id="loading-message">${mensaje}</p>
                    </div>
                `;
                document.body.appendChild(overlay);
                
                // Agregar estilos CSS si no existen
                if (!document.getElementById('loading-styles')) {
                    const styles = document.createElement('style');
                    styles.id = 'loading-styles';
                    styles.textContent = `
                        #loading-overlay {
                            position: fixed;
                            top: 0;
                            left: 0;
                            width: 100%;
                            height: 100%;
                            background-color: rgba(0, 0, 0, 0.7);
                            display: flex;
                            justify-content: center;
                            align-items: center;
                            z-index: 9999;
                        }
                        .loading-content {
                            background: white;
                            padding: 30px;
                            border-radius: 10px;
                            text-align: center;
                            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.3);
                        }
                        .spinner {
                            border: 4px solid #f3f3f3;
                            border-top: 4px solid #3498db;
                            border-radius: 50%;
                            width: 40px;
                            height: 40px;
                            animation: spin 1s linear infinite;
                            margin: 0 auto 15px;
                        }
                        @keyframes spin {
                            0% { transform: rotate(0deg); }
                            100% { transform: rotate(360deg); }
                        }
                        #loading-message {
                            margin: 0;
                            color: #333;
                            font-weight: bold;
                        }
                    `;
                    document.head.appendChild(styles);
                }
            }
            
            document.getElementById('loading-message').textContent = mensaje;
            overlay.style.display = 'flex';
        }

        // Función para ocultar indicador de carga
        function ocultarIndicadorCarga() {
            const overlay = document.getElementById('loading-overlay');
            if (overlay) {
                overlay.style.display = 'none';
            }
        }

        // Event listener para el botón Imprimir del modal
        if (btnImprimirModal) {
            btnImprimirModal.addEventListener('click', function() {
                const alumnoId = this.getAttribute('data-id-alumno');
                const nombreAlumno = this.getAttribute('data-nombre-alumno');
                const asignaturaId = this.getAttribute('data-asignatura-id');
                const mes = this.getAttribute('data-mes');
                
                if (alumnoId && asignaturaId && mes) {
                    const anioSeleccionado = anio ? anio.value : '';
                    generarInformePDF(alumnoId, nombreAlumno, asignaturaId, mes, anioSeleccionado);
                } else {
                    alert('Faltan datos para generar el informe');
                }
            });
        }

        // Función para actualizar los atributos del botón de imprimir del modal
        function actualizarBotonImprimirModal(alumnoId, nombreAlumno, asignaturaId, mes) {
            if (btnImprimirModal) {
                btnImprimirModal.setAttribute('data-id-alumno', alumnoId);
                btnImprimirModal.setAttribute('data-nombre-alumno', nombreAlumno);
                btnImprimirModal.setAttribute('data-asignatura-id', asignaturaId);
                btnImprimirModal.setAttribute('data-mes', mes);
            }
        }
        
        // --- JS para Informe General del Curso y Rendimiento por Asignatura ---
        const genCurso = document.getElementById('gen_curso');
        const genAsignatura = document.getElementById('gen_asignatura');
        const genAnio = document.getElementById('gen_anio');
        const genMes = document.getElementById('gen_mes');
        const btnConsultarGeneral = document.getElementById('btnConsultarGeneral');
        const contenedorGeneralResultados = document.getElementById('contenedorGeneralResultados');

        const rendCurso = document.getElementById('rend_curso');
        const rendAsignatura = document.getElementById('rend_asignatura');
        const rendAnio = document.getElementById('rend_anio');
        const btnConsultarRendimiento = document.getElementById('btnConsultarRendimiento');
        const contenedorRendimientoResultados = document.getElementById('contenedorRendimientoResultados');

        const cargarAsignaturasGeneric = (cursoId, selectTarget) => {
            if (!cursoId) {
                selectTarget.innerHTML = '<option value="">Todas las asignaturas</option>';
                selectTarget.disabled = true;
                return;
            }
            selectTarget.innerHTML = '<option value="">Cargando asignaturas...</option>';
            selectTarget.disabled = true;

            const formData = new FormData();
            formData.append('curso_id', cursoId);

            fetch('informes.php', {
                method: 'POST',
                body: formData
            })
            .then(res => res.json())
            .then(data => {
                selectTarget.innerHTML = '<option value="">Todas las asignaturas</option>';
                if (Array.isArray(data)) {
                    data.forEach(asig => {
                        const opt = document.createElement('option');
                        opt.value = asig.id_asignatura;
                        opt.textContent = asig.nombre;
                        selectTarget.appendChild(opt);
                    });
                }
                selectTarget.disabled = false;
            })
            .catch(() => {
                selectTarget.innerHTML = '<option value="">Todas las asignaturas</option>';
                selectTarget.disabled = false;
            });
        };

        if (genCurso) {
            genCurso.addEventListener('change', function() {
                cargarAsignaturasGeneric(this.value, genAsignatura);
            });
        }

        if (rendCurso) {
            rendCurso.addEventListener('change', function() {
                cargarAsignaturasGeneric(this.value, rendAsignatura);
            });
        }

        if (btnConsultarGeneral) {
            btnConsultarGeneral.addEventListener('click', function() {
                const cursoId = genCurso ? genCurso.value : '';
                if (!cursoId) {
                    Swal.fire('Atención', 'Seleccione un curso para continuar', 'warning');
                    return;
                }

                contenedorGeneralResultados.innerHTML = `
                    <div class="text-center py-5">
                        <div class="spinner-border text-primary" role="status"></div>
                        <p class="mt-2 text-muted">Generando informe general del curso...</p>
                    </div>
                `;

                const formData = new FormData();
                formData.append('accion_informe', 'obtener_informe_general');
                formData.append('curso_id', cursoId);
                formData.append('asignatura_id', genAsignatura ? genAsignatura.value : '');
                formData.append('anio', genAnio ? genAnio.value : '');
                formData.append('mes', genMes ? genMes.value : '');

                fetch('informes.php', {
                    method: 'POST',
                    body: formData
                })
                .then(res => res.json())
                .then(data => {
                    if (!data.success) {
                        contenedorGeneralResultados.innerHTML = `<div class="alert alert-danger">${data.error || 'Error al generar informe'}</div>`;
                        return;
                    }

                    const resm = data.resumen || {};
                    const htmlCards = `
                        <div class="row g-3 mb-4">
                            <div class="col-md-3">
                                <div class="card bg-light border-0">
                                    <div class="card-body text-center p-3">
                                        <div class="fs-4 fw-bold text-primary">${resm.total_estudiantes || 0}</div>
                                        <div class="small text-muted">Total Estudiantes</div>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="card bg-light border-0">
                                    <div class="card-body text-center p-3">
                                        <div class="fs-4 fw-bold text-success">${resm.evaluados || 0}</div>
                                        <div class="small text-muted">Con Evaluación</div>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="card bg-light border-0">
                                    <div class="card-body text-center p-3">
                                        <div class="fs-4 fw-bold text-warning">${resm.sin_datos || 0}</div>
                                        <div class="small text-muted">Sin Datos</div>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="card bg-light border-0">
                                    <div class="card-body text-center p-3">
                                        <div class="fs-4 fw-bold text-dark">${resm.promedio_curso || 'Sin datos'}</div>
                                        <div class="small text-muted">Promedio del Curso</div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    `;

                    let htmlTabla = `
                        <div class="table-responsive">
                            <table class="table table-striped table-hover align-middle mb-0">
                                <thead class="table-light">
                                    <tr>
                                        <th style="width: 50px;">N°</th>
                                        <th>RUT</th>
                                        <th>Nombre Completo</th>
                                        <th>Estado</th>
                                        <th class="text-center">Promedio / Nota</th>
                                    </tr>
                                </thead>
                                <tbody>
                    `;

                    if (!data.filas || data.filas.length === 0) {
                        htmlTabla += `<tr><td colspan="5" class="text-center py-4 text-muted">No se encontraron estudiantes para este filtro.</td></tr>`;
                    } else {
                        data.filas.forEach(f => {
                            let badgeState = '<span class="badge bg-success">Activo</span>';
                            if (f.estado === 'Deshabilitado') badgeState = '<span class="badge bg-danger">Deshabilitado</span>';
                            if (f.estado === 'Asincrónico') badgeState = '<span class="badge bg-warning text-dark">Asincrónico</span>';

                            htmlTabla += `
                                <tr>
                                    <td>${f.num}</td>
                                    <td>${f.rut || '-'}</td>
                                    <td class="fw-bold">${f.nombre}</td>
                                    <td>${badgeState}</td>
                                    <td class="text-center fw-bold fs-6">${f.nota}</td>
                                </tr>
                            `;
                        });
                    }

                    htmlTabla += `</tbody></table></div>`;
                    contenedorGeneralResultados.innerHTML = htmlCards + htmlTabla;
                })
                .catch(err => {
                    contenedorGeneralResultados.innerHTML = `<div class="alert alert-danger">Error de comunicación: ${err.message}</div>`;
                });
            });
        }

        if (btnConsultarRendimiento) {
            btnConsultarRendimiento.addEventListener('click', function() {
                const cursoId = rendCurso ? rendCurso.value : '';
                if (!cursoId) {
                    Swal.fire('Atención', 'Seleccione un curso para continuar', 'warning');
                    return;
                }

                contenedorRendimientoResultados.innerHTML = `
                    <div class="text-center py-5">
                        <div class="spinner-border text-primary" role="status"></div>
                        <p class="mt-2 text-muted">Consultando rendimiento por asignatura...</p>
                    </div>
                `;

                const formData = new FormData();
                formData.append('accion_informe', 'obtener_rendimiento_asignatura');
                formData.append('curso_id', cursoId);
                formData.append('asignatura_id', rendAsignatura ? rendAsignatura.value : '');
                formData.append('anio', rendAnio ? rendAnio.value : '');

                fetch('informes.php', {
                    method: 'POST',
                    body: formData
                })
                .then(res => res.json())
                .then(data => {
                    if (!data.success) {
                        contenedorRendimientoResultados.innerHTML = `<div class="alert alert-danger">${data.error || 'Error al obtener rendimiento'}</div>`;
                        return;
                    }

                    let htmlTabla = `
                        <div class="table-responsive">
                            <table class="table table-bordered table-hover align-middle mb-0">
                                <thead class="table-light">
                                    <tr>
                                        <th>Nombre del Estudiante</th>
                                        <th class="text-center" style="width: 150px;">Semestre 1</th>
                                        <th class="text-center" style="width: 150px;">Semestre 2</th>
                                        <th class="text-center bg-primary text-white" style="width: 150px;">Anual</th>
                                    </tr>
                                </thead>
                                <tbody>
                    `;

                    if (!data.filas || data.filas.length === 0) {
                        htmlTabla += `<tr><td colspan="4" class="text-center py-4 text-muted">No hay datos de rendimiento registrados.</td></tr>`;
                    } else {
                        data.filas.forEach(f => {
                            htmlTabla += `
                                <tr>
                                    <td class="fw-bold">${f.nombre}</td>
                                    <td class="text-center">${f.semestre1}</td>
                                    <td class="text-center">${f.semestre2}</td>
                                    <td class="text-center fw-bold text-primary">${f.anual}</td>
                                </tr>
                            `;
                        });
                    }

                    htmlTabla += `</tbody></table></div>`;
                    contenedorRendimientoResultados.innerHTML = htmlTabla;
                })
                .catch(err => {
                    contenedorRendimientoResultados.innerHTML = `<div class="alert alert-danger">Error de comunicación: ${err.message}</div>`;
                });
            });
        }

        // Event listener para el botón de imprimir del modal (usa el mismo código que la tabla)
        document.addEventListener('DOMContentLoaded', function() {
            // Delegación de eventos para el botón del modal
            document.addEventListener('click', function(event) {
                if (event.target.closest('#btnImprimirModal')) {
                    const btn = event.target.closest('#btnImprimirModal');
                    if (!btn.disabled && btn.classList.contains('btn-imprimir')) {
                        event.stopPropagation();
                        event.preventDefault();
                        
                        const alumnoId = btn.getAttribute('data-id-alumno');
                        const nombreAlumno = btn.getAttribute('data-nombre-alumno');
                        const asignaturaId = btn.getAttribute('data-asignatura-id');
                        const mes = btn.getAttribute('data-mes');
                        
                        console.log('Datos del botón modal:', {
                            alumnoId,
                            nombreAlumno,
                            asignaturaId,
                            mes
                        });
                        
                        if (alumnoId && asignaturaId && mes) {
                            // Usar la misma función que funciona en la tabla
                            const anioSeleccionado = anio ? anio.value : '';
                            generarInformePDF(alumnoId, nombreAlumno, asignaturaId, mes, anioSeleccionado);
                        } else {
                            alert('Error: Datos del estudiante no disponibles en el modal.');
                        }
                    }
                }
            });
        });
    });
    </script>

        <!--Eliminar el boton de Tema Pro-->
    <script>document.addEventListener("DOMContentLoaded", function() {
    const fixedButton = document.querySelector(".fixed-button");
    if (fixedButton) {
        fixedButton.remove();
    }
});
</script>

    <style>
        .modal-header {
            position: sticky;
            top: 0;
            z-index: 1051;
            background: #fff;
            border-bottom: 1px solid #dee2e6;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        select.form-control {
            border: none;
            border-bottom: 1px solid #ced4da;
            border-radius: 0;
        }

        select.form-control:focus {
            border-bottom: 2px solid #4680ff;
            box-shadow: none;
        }

        .bg-light {
            background-color: #f8f9fa !important;
        }

        .text-muted {
            color: #6c757d !important;
        }

        .btn-secondary.disabled {
            opacity: 0.65;
            cursor: not-allowed;
            background-color: #6c757d;
            border-color: #6c757d;
        }
        
        .card-header {
            cursor: pointer;
        }
        
        .nota-indicador {
            font-weight: bold;
            color: #4680ff;
        }
        
        .btn-evaluar {
            transition: all 0.3s ease;
        }
        
        .btn-evaluar:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(0,0,0,0.1);
        }
        
        #btnAnteriorEstudiante, #btnSiguienteEstudiante {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 5px;
        }
        
        #btnCerrarModal {
            padding: 5px 10px;
            font-size: 1.2rem;
        }

    </style>

    <?php include 'includes/footer.php'; ?>
