<?php
session_start();
$pagina = 'reportes_actitudinales';

if (!isset($_SESSION['user_id'])) {
    header("Location: index.php");
    exit;
}

require_once '../config/database.php';

$conexion = getDatabaseConnection();

function act_ensure_anio_lectivo_id_reportes(PDO $db, int $anio): ?int {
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

function act_mes_num_sql(string $alias = 'ea'): string {
    $m = "{$alias}.mes";
    return "CASE
        WHEN CAST({$m} AS UNSIGNED) BETWEEN 1 AND 12 THEN CAST({$m} AS UNSIGNED)
        WHEN LOWER({$m}) = 'enero' THEN 1
        WHEN LOWER({$m}) = 'febrero' THEN 2
        WHEN LOWER({$m}) = 'marzo' THEN 3
        WHEN LOWER({$m}) = 'abril' THEN 4
        WHEN LOWER({$m}) = 'mayo' THEN 5
        WHEN LOWER({$m}) = 'junio' THEN 6
        WHEN LOWER({$m}) = 'julio' THEN 7
        WHEN LOWER({$m}) = 'agosto' THEN 8
        WHEN LOWER({$m}) = 'septiembre' THEN 9
        WHEN LOWER({$m}) = 'octubre' THEN 10
        WHEN LOWER({$m}) = 'noviembre' THEN 11
        WHEN LOWER({$m}) = 'diciembre' THEN 12
        ELSE NULL
    END";
}

function act_can_use_matriculas(PDO $db, ?int $anioLectivoId, ?int $cursoId = null): bool {
    if (!$anioLectivoId) return false;
    if (!dbTableExists($db, 'matriculas')) return false;
    $sql = "SELECT COUNT(*) FROM matriculas WHERE id_anio_lectivo = :id";
    $params = ['id' => (int)$anioLectivoId];
    if ($cursoId) {
        $sql .= " AND id_curso = :curso_id";
        $params['curso_id'] = (int)$cursoId;
    }
    try {
        $st = $db->prepare($sql);
        $st->execute($params);
        return ((int)$st->fetchColumn()) > 0;
    } catch (Throwable $e) {
        return false;
    }
}

function act_get_general_departamento_id(PDO $db): int {
    if (!dbTableExists($db, 'departamentos')) return 0;
    try {
        $st = $db->prepare("SELECT id FROM departamentos WHERE nombre = :n LIMIT 1");
        $st->execute(['n' => 'General']);
        return (int)($st->fetchColumn() ?: 0);
    } catch (Throwable $e) {
        return 0;
    }
}

function act_get_departamento_id_asignatura(PDO $db, int $asignaturaId): int {
    if ($asignaturaId <= 0) return 0;
    if (!dbTableExists($db, 'asignaturas') || !dbColumnExists($db, 'asignaturas', 'departamento_id')) return 0;
    try {
        $st = $db->prepare("SELECT departamento_id FROM asignaturas WHERE id_asignatura = :id LIMIT 1");
        $st->execute(['id' => (int)$asignaturaId]);
        return (int)($st->fetchColumn() ?: 0);
    } catch (Throwable $e) {
        return 0;
    }
}

function obtenerCursosPorAnio(PDO $db, int $anio, ?int $anioLectivoId, ?array $cursosPermitidos = null): array {
    $cursos = [];
    $usarMatriculas = act_can_use_matriculas($db, $anioLectivoId);
    if ($usarMatriculas) {
        $stmt = $db->prepare("
            SELECT DISTINCT c.id_curso, c.nombre
            FROM cursos c
            INNER JOIN matriculas m ON m.id_curso = c.id_curso
            WHERE m.id_anio_lectivo = :id_anio_lectivo
            ORDER BY c.nombre
        ");
        $stmt->execute(['id_anio_lectivo' => (int)$anioLectivoId]);
        $cursos = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } else {
        $stmt = $db->prepare("
            SELECT DISTINCT c.id_curso, c.nombre
            FROM cursos c
            INNER JOIN evaluaciones_alumnos ea ON ea.id_curso = c.id_curso
            WHERE ea.anio = :anio
            ORDER BY c.nombre
        ");
        $stmt->execute(['anio' => (int)$anio]);
        $cursos = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    if (is_array($cursosPermitidos)) {
        $allowed = array_fill_keys(array_map('intval', $cursosPermitidos), true);
        $cursos = array_values(array_filter($cursos, static function ($c) use ($allowed) { return isset($allowed[(int)($c['id_curso'] ?? 0)]); }));
    }
    return $cursos;
}

function obtenerEstudiantesPorCursoYAnio(PDO $db, int $anio, ?int $anioLectivoId, ?int $cursoId, ?array $cursosPermitidos = null): array {
    $params = [];
    $whereCurso = '';
    $cursoIn = '';

    if ($cursoId) {
        $params['curso_id'] = (int)$cursoId;
        $whereCurso = " AND ea.id_curso = :curso_id ";
    } elseif (is_array($cursosPermitidos) && !empty($cursosPermitidos)) {
        $placeholders = [];
        foreach (array_values($cursosPermitidos) as $i => $id) {
            $k = "c{$i}";
            $placeholders[] = ":{$k}";
            $params[$k] = (int)$id;
        }
        $cursoIn = implode(',', $placeholders);
        $whereCurso = " AND ea.id_curso IN ({$cursoIn}) ";
    }

    $usarMatriculas = act_can_use_matriculas($db, $anioLectivoId, $cursoId);
    if ($usarMatriculas) {
        $params['id_anio_lectivo'] = (int)$anioLectivoId;
        $sql = "
            SELECT DISTINCT a.id_alumno, a.nombres, a.apellidos, c.nombre AS curso
            FROM matriculas m
            INNER JOIN alumnos a ON a.id_alumno = m.id_alumno
            INNER JOIN cursos c ON c.id_curso = m.id_curso
            WHERE m.id_anio_lectivo = :id_anio_lectivo
              AND a.estado = 1
        ";
        if ($cursoId) {
            $sql .= " AND m.id_curso = :curso_id ";
        } elseif ($cursoIn !== '') {
            $sql .= " AND m.id_curso IN ({$cursoIn}) ";
        }
        $sql .= " ORDER BY c.nombre, a.apellidos, a.nombres LIMIT 2000";
        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    $params['anio'] = (int)$anio;
    $stmt = $db->prepare("
        SELECT a.id_alumno, a.nombres, a.apellidos, c.nombre AS curso
        FROM evaluaciones_alumnos ea
        INNER JOIN alumnos a ON a.id_alumno = ea.id_alumno
        INNER JOIN cursos c ON c.id_curso = ea.id_curso
        WHERE ea.anio = :anio
          AND a.estado = 1
          {$whereCurso}
        GROUP BY a.id_alumno, a.nombres, a.apellidos, c.nombre
        ORDER BY c.nombre, a.apellidos, a.nombres
        LIMIT 2000
    ");
    $stmt->execute($params);
    return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
}

function act_get_indicator_set(PDO $db, array $departamentoIds): array {
    ensureIndicadoresDepartamentoSchema($db);
    $hasDeptoIndicador = dbTableExists($db, 'departamento_indicador');
    $hasDescriptores = dbTableExists($db, 'descriptores');

    $indRows = [];
    if ($hasDeptoIndicador && !empty($departamentoIds)) {
        $params = [];
        $placeholders = [];
        foreach (array_values(array_unique(array_map('intval', $departamentoIds))) as $i => $id) {
            $k = "d{$i}";
            $placeholders[] = ":{$k}";
            $params[$k] = (int)$id;
        }
        $in = implode(',', $placeholders);
        $stmt = $db->prepare("
            SELECT
                i.id AS id_indicador,
                i.descripcion AS descripcion,
                i.norma AS norma,
                MIN(di.orden_visual) AS orden_visual
            FROM departamento_indicador di
            INNER JOIN indicadores i ON i.id = di.indicador_id
            WHERE di.departamento_id IN ({$in})
              AND di.activo = 1
              AND (i.estado = 1 OR i.estado IS NULL)
            GROUP BY i.id, i.descripcion, i.norma
            ORDER BY orden_visual ASC, i.id ASC
        ");
        $stmt->execute($params);
        $indRows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } else {
        $stmt = $db->query("
            SELECT i.id AS id_indicador, i.descripcion AS descripcion, i.norma AS norma, i.id AS orden_visual
            FROM indicadores i
            WHERE (i.estado = 1 OR i.estado IS NULL)
            ORDER BY i.id ASC
        ");
        $indRows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    $ids = array_values(array_unique(array_map('intval', array_column($indRows, 'id_indicador'))));
    $descriptores = [];
    if ($hasDescriptores && $ids) {
        $params = [];
        $placeholders = [];
        foreach ($ids as $i => $id) {
            $k = "i{$i}";
            $placeholders[] = ":{$k}";
            $params[$k] = (int)$id;
        }
        $in = implode(',', $placeholders);
        $stmt = $db->prepare("
            SELECT d.id, d.indicator_id AS indicador_id, d.descriptor AS descriptor
            FROM descriptores d
            WHERE d.indicator_id IN ({$in})
              AND (d.estado = 1 OR d.estado IS NULL)
            ORDER BY d.indicator_id ASC, d.orden_visual ASC, d.id ASC
        ");
        $stmt->execute($params);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $indId = (int)($r['indicador_id'] ?? 0);
            if (!isset($descriptores[$indId])) $descriptores[$indId] = [];
            $descriptores[$indId][] = [
                'id' => (int)($r['id'] ?? 0),
                'descriptor' => (string)($r['descriptor'] ?? ''),
            ];
        }
    }

    return ['indicadores' => $indRows, 'descriptores' => $descriptores];
}

function obtenerPromediosIndicadoresPorPeriodo(PDO $db, int $anio, ?int $anioLectivoId, int $cursoId, ?int $alumnoId, ?int $asignaturaId, array $periodoMeses, array $departamentoIds): array {
    ensureEvaluacionActitudinalIASchema($db);
    $indicatorSet = act_get_indicator_set($db, $departamentoIds);
    $indicadores = $indicatorSet['indicadores'];
    if (!$indicadores) return ['evaluaciones' => 0, 'indicadores' => [], 'descriptores' => $indicatorSet['descriptores']];

    $mesNumSql = act_mes_num_sql('ea');
    $paramsBase = ['anio' => (int)$anio, 'curso_id' => (int)$cursoId];
    $where = " ea.anio = :anio AND ea.id_curso = :curso_id ";
    if ($alumnoId) {
        $paramsBase['alumno_id'] = (int)$alumnoId;
        $where .= " AND ea.id_alumno = :alumno_id ";
    }
    if ($asignaturaId) {
        $paramsBase['asignatura_id'] = (int)$asignaturaId;
        $where .= " AND ea.id_asignatura = :asignatura_id ";
    }

    $mesWhere = '';
    if (!empty($periodoMeses)) {
        $placeholders = [];
        foreach (array_values(array_unique(array_map('intval', $periodoMeses))) as $i => $m) {
            $k = "m{$i}";
            $placeholders[] = ":{$k}";
            $paramsBase[$k] = (int)$m;
        }
        $mesWhere = " AND ({$mesNumSql}) IN (" . implode(',', $placeholders) . ") ";
    }

    $useMatriculas = act_can_use_matriculas($db, $anioLectivoId, $cursoId);
    $alumnosEstadoExists = dbColumnExists($db, 'alumnos', 'estado');
    $joinMat = '';
    $whereMat = '';
    if ($useMatriculas) {
        $paramsBase['id_anio_lectivo'] = (int)$anioLectivoId;
        $joinMat = " INNER JOIN matriculas m ON m.id_alumno = ea.id_alumno AND m.id_curso = ea.id_curso AND m.id_anio_lectivo = :id_anio_lectivo ";
        $whereMat = '';
    }
    $joinAlumno = $alumnosEstadoExists ? " INNER JOIN alumnos a ON a.id_alumno = ea.id_alumno " : "";
    $whereAlumno = $alumnosEstadoExists ? " AND a.estado = 1 " : "";

    $stmtCnt = $db->prepare("
        SELECT COUNT(*) 
        FROM evaluaciones_alumnos ea
        {$joinMat}
        {$joinAlumno}
        WHERE {$where}
          {$whereAlumno}
          {$mesWhere}
        LIMIT 1
    ");
    $stmtCnt->execute($paramsBase);
    $cnt = (int)($stmtCnt->fetchColumn() ?: 0);
    if ($cnt <= 0) return ['evaluaciones' => 0, 'indicadores' => [], 'descriptores' => $indicatorSet['descriptores']];

    $deptoIds = array_values(array_unique(array_map('intval', $departamentoIds)));
    $useDepto = dbTableExists($db, 'departamento_indicador') && $deptoIds;
    $deptoParams = [];
    $deptoIn = '';
    if ($useDepto) {
        $ph = [];
        foreach ($deptoIds as $i => $id) {
            $k = "dept{$i}";
            $ph[] = ":{$k}";
            $deptoParams[$k] = (int)$id;
        }
        $deptoIn = implode(',', $ph);
    }

    $sql = "
        SELECT
            i.id AS indicador_id,
            i.descripcion AS indicador,
            AVG(
                CASE
                    WHEN td.total_desc > 0 THEN 1 + (COALESCE(sel.seleccionados, 0) / td.total_desc) * 6
                    ELSE 7
                END
            ) AS promedio
        FROM indicadores i
    ";
    if ($useDepto) {
        $sql .= " INNER JOIN departamento_indicador di ON di.indicador_id = i.id AND di.activo = 1 AND di.departamento_id IN ({$deptoIn}) ";
    }
    $sql .= "
        INNER JOIN (
            SELECT ea.id AS eval_id
            FROM evaluaciones_alumnos ea
            {$joinMat}
            {$joinAlumno}
            WHERE {$where}
              {$whereAlumno}
              {$mesWhere}
        ) evals
        LEFT JOIN (
            SELECT d.indicator_id AS indicador_id, COUNT(*) AS total_desc
            FROM descriptores d
            WHERE (d.estado = 1 OR d.estado IS NULL)
            GROUP BY d.indicator_id
        ) td ON td.indicador_id = i.id
        LEFT JOIN (
            SELECT ea.id AS eval_id, d.indicator_id AS indicador_id,
                   SUM(CASE WHEN ed.estado = 1 OR ed.estado IS NULL THEN 1 ELSE 0 END) AS seleccionados
            FROM evaluaciones_alumnos ea
            INNER JOIN evaluaciones_descriptores ed ON ed.id_evaluacion = ea.id
            INNER JOIN descriptores d ON d.id = ed.id_descriptor
            {$joinMat}
            {$joinAlumno}
            WHERE {$where}
              {$whereAlumno}
              {$mesWhere}
            GROUP BY ea.id, d.indicator_id
        ) sel ON sel.eval_id = evals.eval_id AND sel.indicador_id = i.id
        WHERE (i.estado = 1 OR i.estado IS NULL)
        GROUP BY i.id, i.descripcion
        ORDER BY i.id ASC
    ";

    $stmt = $db->prepare($sql);
    $stmt->execute(array_merge($paramsBase, $deptoParams));
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

    $map = [];
    foreach ($rows as $r) {
        $id = (int)($r['indicador_id'] ?? 0);
        if ($id <= 0) continue;
        $map[$id] = [
            'indicador_id' => $id,
            'indicador' => (string)($r['indicador'] ?? ''),
            'promedio' => $r['promedio'] !== null ? (float)$r['promedio'] : null,
        ];
    }

    $out = [];
    foreach ($indicadores as $i) {
        $id = (int)($i['id_indicador'] ?? 0);
        if ($id <= 0) continue;
        $m = $map[$id] ?? null;
        $out[] = [
            'indicador_id' => $id,
            'indicador' => $m ? (string)$m['indicador'] : (string)($i['descripcion'] ?? ''),
            'norma' => (string)($i['norma'] ?? ''),
            'promedio' => $m ? $m['promedio'] : null,
        ];
    }

    return ['evaluaciones' => $cnt, 'indicadores' => $out, 'descriptores' => $indicatorSet['descriptores']];
}

function compararIndicadoresEntrePeriodos(PDO $db, int $anioA, ?int $anioLectivoIdA, int $anioB, ?int $anioLectivoIdB, int $cursoId, ?int $alumnoId, ?int $asignaturaId, array $periodoMesesA, array $periodoMesesB, array $departamentoIds): array {
    $a = obtenerPromediosIndicadoresPorPeriodo($db, $anioA, $anioLectivoIdA, $cursoId, $alumnoId, $asignaturaId, $periodoMesesA, $departamentoIds);
    $b = obtenerPromediosIndicadoresPorPeriodo($db, $anioB, $anioLectivoIdB, $cursoId, $alumnoId, $asignaturaId, $periodoMesesB, $departamentoIds);
    $mapA = [];
    foreach ($a['indicadores'] as $r) $mapA[(int)$r['indicador_id']] = $r;
    $mapB = [];
    foreach ($b['indicadores'] as $r) $mapB[(int)$r['indicador_id']] = $r;

    $rows = [];
    $ids = array_values(array_unique(array_merge(array_keys($mapA), array_keys($mapB))));
    sort($ids);
    foreach ($ids as $id) {
        $ra = $mapA[$id] ?? null;
        $rb = $mapB[$id] ?? null;
        $prev = $ra ? ($ra['promedio'] !== null ? (float)$ra['promedio'] : null) : null;
        $curr = $rb ? ($rb['promedio'] !== null ? (float)$rb['promedio'] : null) : null;
        $delta = ($prev !== null && $curr !== null) ? ($curr - $prev) : null;
        $estado = $delta === null ? 'sin_datos' : (($delta > 0.2) ? 'mejora' : (($delta < -0.2) ? 'descenso' : 'estable'));
        $rows[] = [
            'indicador_id' => (int)$id,
            'indicador' => (string)(($rb['indicador'] ?? $ra['indicador'] ?? '') ?: ''),
            'norma' => (string)(($rb['norma'] ?? $ra['norma'] ?? '') ?: ''),
            'promedio_anterior' => $prev,
            'promedio_actual' => $curr,
            'delta' => $delta,
            'estado' => $estado,
        ];
    }

    return [
        'a' => $a,
        'b' => $b,
        'filas' => $rows,
        'descriptores' => $b['descriptores'] ?: $a['descriptores'],
    ];
}

function obtenerPromedioCurso(PDO $db, int $anio, ?int $anioLectivoId, int $cursoId, ?int $asignaturaId, array $periodoMeses, array $departamentoIds): array {
    return obtenerPromediosIndicadoresPorPeriodo($db, $anio, $anioLectivoId, $cursoId, null, $asignaturaId, $periodoMeses, $departamentoIds);
}

function obtenerIndicadoresEnDescenso(array $comparacionFilas): array {
    $out = array_values(array_filter($comparacionFilas, static function ($r) {
        $d = $r['delta'] ?? null;
        return $d !== null && (float)$d < -0.2;
    }));
    usort($out, static function ($a, $b) {
        return ((float)($a['delta'] ?? 0)) <=> ((float)($b['delta'] ?? 0));
    });
    return $out;
}

function obtenerIndicadoresEnAscenso(array $comparacionFilas): array {
    $out = array_values(array_filter($comparacionFilas, static function ($r) {
        $d = $r['delta'] ?? null;
        return $d !== null && (float)$d > 0.2;
    }));
    usort($out, static function ($a, $b) {
        return ((float)($b['delta'] ?? 0)) <=> ((float)($a['delta'] ?? 0));
    });
    return $out;
}

function act_periodo_meses(string $tipo, ?int $periodo): array {
    $tipo = strtolower(trim($tipo));
    $p = $periodo ?: null;
    if ($tipo === 'anual') {
        return ['anterior' => [1, 2, 3, 4, 5, 6], 'actual' => [7, 8, 9, 10, 11, 12]];
    }
    if ($tipo === 'semestre') {
        if (!$p || $p < 1 || $p > 2) $p = 2;
        $actual = $p === 1 ? [1, 2, 3, 4, 5, 6] : [7, 8, 9, 10, 11, 12];
        $anterior = $p === 1 ? [] : [1, 2, 3, 4, 5, 6];
        return ['anterior' => $anterior, 'actual' => $actual];
    }
    if ($tipo === 'trimestral') {
        if (!$p || $p < 1 || $p > 4) $p = 2;
        $start = (($p - 1) * 3) + 1;
        $actual = [$start, $start + 1, $start + 2];
        $anterior = $p > 1 ? [$start - 3, $start - 2, $start - 1] : [];
        return ['anterior' => $anterior, 'actual' => $actual];
    }
    if ($tipo === 'bimestral') {
        if (!$p || $p < 1 || $p > 6) $p = 2;
        $start = (($p - 1) * 2) + 1;
        $actual = [$start, $start + 1];
        $anterior = $p > 1 ? [$start - 2, $start - 1] : [];
        return ['anterior' => $anterior, 'actual' => $actual];
    }

    if (!$p || $p < 1 || $p > 12) $p = 2;
    return ['anterior' => $p > 1 ? [$p - 1] : [], 'actual' => [$p]];
}

function act_infer_periodo(PDO $db, int $anio, ?int $anioLectivoId, int $cursoId, int $alumnoId, ?int $asignaturaId, array $departamentoIds, string $tipo): ?int {
    $tipo = strtolower(trim($tipo));
    if ($anio < 2000 || $anio > 2100) return null;
    if ($cursoId <= 0 || $alumnoId <= 0) return null;
    $mesNumSql = act_mes_num_sql('ea');

    $params = ['anio' => (int)$anio, 'curso_id' => (int)$cursoId, 'alumno_id' => (int)$alumnoId];
    $where = " ea.anio = :anio AND ea.id_curso = :curso_id AND ea.id_alumno = :alumno_id ";
    if ($asignaturaId) {
        $params['asignatura_id'] = (int)$asignaturaId;
        $where .= " AND ea.id_asignatura = :asignatura_id ";
    }
    $useMatriculas = act_can_use_matriculas($db, $anioLectivoId, $cursoId);
    $joinMat = '';
    if ($useMatriculas) {
        $params['id_anio_lectivo'] = (int)$anioLectivoId;
        $joinMat = " INNER JOIN matriculas m ON m.id_alumno = ea.id_alumno AND m.id_curso = ea.id_curso AND m.id_anio_lectivo = :id_anio_lectivo ";
    }

    try {
        $stmt = $db->prepare("
            SELECT MAX({$mesNumSql}) AS max_mes
            FROM evaluaciones_alumnos ea
            {$joinMat}
            INNER JOIN alumnos a ON a.id_alumno = ea.id_alumno
            WHERE {$where}
              AND a.estado = 1
        ");
        $stmt->execute($params);
        $maxMes = (int)($stmt->fetchColumn() ?: 0);
    } catch (Throwable $e) {
        $maxMes = 0;
    }
    if ($maxMes < 1 || $maxMes > 12) return null;

    if ($tipo === 'bimestral') return (int)ceil($maxMes / 2);
    if ($tipo === 'trimestral') return (int)ceil($maxMes / 3);
    if ($tipo === 'semestre') return $maxMes <= 6 ? 1 : 2;
    if ($tipo === 'anual') return null;
    return $maxMes;
}

function act_infer_meses_mensual(PDO $db, int $anio, ?int $anioLectivoId, int $cursoId, int $alumnoId, ?int $asignaturaId): array {
    if ($anio < 2000 || $anio > 2100) return ['anterior' => [], 'actual' => []];
    if ($cursoId <= 0 || $alumnoId <= 0) return ['anterior' => [], 'actual' => []];
    $mesNumSql = act_mes_num_sql('ea');

    $params = ['anio' => (int)$anio, 'curso_id' => (int)$cursoId, 'alumno_id' => (int)$alumnoId];
    $where = " ea.anio = :anio AND ea.id_curso = :curso_id AND ea.id_alumno = :alumno_id ";
    if ($asignaturaId) {
        $params['asignatura_id'] = (int)$asignaturaId;
        $where .= " AND ea.id_asignatura = :asignatura_id ";
    }

    $useMatriculas = act_can_use_matriculas($db, $anioLectivoId, $cursoId);
    $joinMat = '';
    if ($useMatriculas) {
        $params['id_anio_lectivo'] = (int)$anioLectivoId;
        $joinMat = " INNER JOIN matriculas m ON m.id_alumno = ea.id_alumno AND m.id_curso = ea.id_curso AND m.id_anio_lectivo = :id_anio_lectivo ";
    }

    try {
        $stmt = $db->prepare("
            SELECT t.mes_num
            FROM (
                SELECT DISTINCT ({$mesNumSql}) AS mes_num
                FROM evaluaciones_alumnos ea
                {$joinMat}
                INNER JOIN alumnos a ON a.id_alumno = ea.id_alumno
                WHERE {$where}
                  AND a.estado = 1
                  AND ({$mesNumSql}) IS NOT NULL
            ) t
            ORDER BY t.mes_num DESC
            LIMIT 2
        ");
        $stmt->execute($params);
        $meses = array_values(array_filter(array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN) ?: []), static function ($m) { return $m >= 1 && $m <= 12; }));
    } catch (Throwable $e) {
        $meses = [];
    }

    $curr = $meses[0] ?? null;
    $prev = $meses[1] ?? null;
    return [
        'anterior' => $prev ? [(int)$prev] : [],
        'actual' => $curr ? [(int)$curr] : [],
    ];
}

function act_meses_label(array $mesesNum): string {
    $nombres = ['Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio', 'Julio', 'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre'];
    $ms = array_values(array_unique(array_filter(array_map('intval', $mesesNum), static function ($m) { return $m >= 1 && $m <= 12; })));
    sort($ms);
    $labels = array_map(static function ($m) use ($nombres) { return $nombres[$m - 1]; }, $ms);
    return implode(', ', $labels);
}

function act_get_month_labels(): array {
    return ['Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio', 'Julio', 'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre'];
}

function act_evolucion_mensual_promedio_final(PDO $db, int $anio, ?int $anioLectivoId, int $cursoId, ?int $alumnoId, ?int $asignaturaId): array {
    ensureEvaluacionActitudinalIASchema($db);
    $mesNumSql = act_mes_num_sql('ea');
    $params = ['anio' => (int)$anio, 'curso_id' => (int)$cursoId];
    $where = " ea.anio = :anio AND ea.id_curso = :curso_id ";
    if ($alumnoId) {
        $params['alumno_id'] = (int)$alumnoId;
        $where .= " AND ea.id_alumno = :alumno_id ";
    }
    if ($asignaturaId) {
        $params['asignatura_id'] = (int)$asignaturaId;
        $where .= " AND ea.id_asignatura = :asignatura_id ";
    }

    $useMatriculas = act_can_use_matriculas($db, $anioLectivoId, $cursoId);
    $joinMat = '';
    if ($useMatriculas) {
        $params['id_anio_lectivo'] = (int)$anioLectivoId;
        $joinMat = " INNER JOIN matriculas m ON m.id_alumno = ea.id_alumno AND m.id_curso = ea.id_curso AND m.id_anio_lectivo = :id_anio_lectivo ";
    }

    try {
        $stmt = $db->prepare("
            SELECT ({$mesNumSql}) AS mes_num, AVG(ea.promedio_final) AS promedio
            FROM evaluaciones_alumnos ea
            {$joinMat}
            INNER JOIN alumnos a ON a.id_alumno = ea.id_alumno
            WHERE {$where}
              AND a.estado = 1
              AND ea.promedio_final IS NOT NULL
              AND ({$mesNumSql}) IS NOT NULL
            GROUP BY ({$mesNumSql})
            ORDER BY ({$mesNumSql})
        ");
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) {
        $rows = [];
    }
    $map = [];
    foreach ($rows as $r) {
        $m = (int)($r['mes_num'] ?? 0);
        if ($m < 1 || $m > 12) continue;
        $map[$m] = $r['promedio'] !== null ? (float)$r['promedio'] : null;
    }
    $data = [];
    for ($m = 1; $m <= 12; $m++) {
        $data[] = $map[$m] ?? null;
    }
    return ['meses' => act_get_month_labels(), 'data' => $data];
}

function act_evolucion_mensual_promedio(PDO $db, int $anio, ?int $anioLectivoId, int $cursoId, ?int $alumnoId, ?int $asignaturaId, array $departamentoIds): array {
    ensureEvaluacionActitudinalIASchema($db);
    $mesNumSql = act_mes_num_sql('ea');
    $deptoIds = array_values(array_unique(array_map('intval', $departamentoIds)));
    $useDepto = dbTableExists($db, 'departamento_indicador') && $deptoIds;

    $params = ['anio' => (int)$anio, 'curso_id' => (int)$cursoId];
    $where = " ea.anio = :anio AND ea.id_curso = :curso_id ";
    if ($alumnoId) {
        $params['alumno_id'] = (int)$alumnoId;
        $where .= " AND ea.id_alumno = :alumno_id ";
    }
    if ($asignaturaId) {
        $params['asignatura_id'] = (int)$asignaturaId;
        $where .= " AND ea.id_asignatura = :asignatura_id ";
    }

    $useMatriculas = act_can_use_matriculas($db, $anioLectivoId, $cursoId);
    $joinMat = '';
    if ($useMatriculas) {
        $params['id_anio_lectivo'] = (int)$anioLectivoId;
        $joinMat = " INNER JOIN matriculas m ON m.id_alumno = ea.id_alumno AND m.id_curso = ea.id_curso AND m.id_anio_lectivo = :id_anio_lectivo ";
    }

    $deptoParams = [];
    $deptoIn = '';
    if ($useDepto) {
        $ph = [];
        foreach ($deptoIds as $i => $id) {
            $k = "dept{$i}";
            $ph[] = ":{$k}";
            $deptoParams[$k] = (int)$id;
        }
        $deptoIn = implode(',', $ph);
    }

    $sqlIndicadores = "
        SELECT i.id AS indicador_id
        FROM indicadores i
    ";
    if ($useDepto) {
        $sqlIndicadores .= " INNER JOIN departamento_indicador di ON di.indicador_id = i.id AND di.activo = 1 AND di.departamento_id IN ({$deptoIn}) ";
    }
    $sqlIndicadores .= " WHERE (i.estado = 1 OR i.estado IS NULL) ";

    $sql = "
        SELECT t.mes_num, AVG(t.promedio_eval) AS promedio
        FROM (
            SELECT e.eval_id, e.mes_num,
                   AVG(
                       CASE
                           WHEN td.total_desc > 0 THEN 1 + (COALESCE(sel.seleccionados, 0) / td.total_desc) * 6
                           ELSE 7
                       END
                   ) AS promedio_eval
            FROM (
                SELECT ea.id AS eval_id, ({$mesNumSql}) AS mes_num
                FROM evaluaciones_alumnos ea
                {$joinMat}
                WHERE {$where}
                  AND ({$mesNumSql}) IS NOT NULL
            ) e
            CROSS JOIN (
                {$sqlIndicadores}
            ) i
            LEFT JOIN (
                SELECT d.indicator_id AS indicador_id, COUNT(*) AS total_desc
                FROM descriptores d
                WHERE (d.estado = 1 OR d.estado IS NULL)
                GROUP BY d.indicator_id
            ) td ON td.indicador_id = i.indicador_id
            LEFT JOIN (
                SELECT ea.id AS eval_id, d.indicator_id AS indicador_id,
                       SUM(CASE WHEN ed.estado = 1 OR ed.estado IS NULL THEN 1 ELSE 0 END) AS seleccionados
                FROM evaluaciones_alumnos ea
                INNER JOIN evaluaciones_descriptores ed ON ed.id_evaluacion = ea.id
                INNER JOIN descriptores d ON d.id = ed.id_descriptor
                {$joinMat}
                WHERE {$where}
                  AND ({$mesNumSql}) IS NOT NULL
                  AND (d.estado = 1 OR d.estado IS NULL)
                GROUP BY ea.id, d.indicator_id
            ) sel ON sel.eval_id = e.eval_id AND sel.indicador_id = i.indicador_id
            GROUP BY e.eval_id, e.mes_num
        ) t
        GROUP BY t.mes_num
        ORDER BY t.mes_num
    ";

    $stmt = $db->prepare($sql);
    $stmt->execute(array_merge($params, $deptoParams));
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    $map = [];
    foreach ($rows as $r) {
        $m = (int)($r['mes_num'] ?? 0);
        if ($m < 1 || $m > 12) continue;
        $map[$m] = $r['promedio'] !== null ? (float)$r['promedio'] : null;
    }
    $data = [];
    for ($m = 1; $m <= 12; $m++) {
        $data[] = $map[$m] ?? null;
    }
    return ['meses' => act_get_month_labels(), 'data' => $data];
}

function act_build_analisis_mejora(PDO $db, int $anio, ?int $anioLectivoId, int $cursoId, int $alumnoId, ?int $asignaturaId, string $tipo, ?int $periodo): array {
    $deptos = [];
    if ($asignaturaId) {
        $dep = act_get_departamento_id_asignatura($db, (int)$asignaturaId);
        if ($dep > 0) $deptos[] = $dep;
    }
    if (!$deptos) {
        $general = act_get_general_departamento_id($db);
        if ($general > 0) $deptos[] = $general;
    }

    $tipo = strtolower(trim($tipo ?: 'mensual'));
    $mesesPrev = [];
    $mesesCurr = [];
    if ($tipo === 'mensual' && $periodo === null) {
        $m = act_infer_meses_mensual($db, $anio, $anioLectivoId, $cursoId, $alumnoId, $asignaturaId);
        $mesesPrev = $m['anterior'] ?? [];
        $mesesCurr = $m['actual'] ?? [];
        if (!$mesesCurr) {
            $infer = act_infer_periodo($db, $anio, $anioLectivoId, $cursoId, $alumnoId, $asignaturaId, $deptos, $tipo);
            if ($infer !== null) {
                $periodo = $infer;
                $meses = act_periodo_meses($tipo, $periodo);
                $mesesPrev = $meses['anterior'];
                $mesesCurr = $meses['actual'];
            }
        }
    } else {
        if ($tipo !== 'anual' && $periodo === null) {
            $infer = act_infer_periodo($db, $anio, $anioLectivoId, $cursoId, $alumnoId, $asignaturaId, $deptos, $tipo);
            if ($infer !== null) $periodo = $infer;
        }
        $meses = act_periodo_meses($tipo, $periodo);
        $mesesPrev = $meses['anterior'];
        $mesesCurr = $meses['actual'];
    }

    $comp = compararIndicadoresEntrePeriodos($db, $anio, $anioLectivoId, $anio, $anioLectivoId, $cursoId, $alumnoId, $asignaturaId, $mesesPrev, $mesesCurr, $deptos);
    $cursoCurr = obtenerPromedioCurso($db, $anio, $anioLectivoId, $cursoId, $asignaturaId, $mesesCurr, $deptos);

    $mapCursoCurr = [];
    foreach ($cursoCurr['indicadores'] as $r) $mapCursoCurr[(int)$r['indicador_id']] = $r;

    $filas = [];
    foreach ($comp['filas'] as $r) {
        $id = (int)($r['indicador_id'] ?? 0);
        $cCurr = $mapCursoCurr[$id]['promedio'] ?? null;
        $brecha = ($r['promedio_actual'] !== null && $cCurr !== null) ? ((float)$r['promedio_actual'] - (float)$cCurr) : null;
        $filas[] = array_merge($r, [
            'promedio_curso_anterior' => null,
            'promedio_curso_actual' => $cCurr !== null ? (float)$cCurr : null,
            'brecha_curso' => $brecha,
            'tendencia_negativa' => false,
        ]);
    }

    $descenso = obtenerIndicadoresEnDescenso($filas);
    $ascenso = obtenerIndicadoresEnAscenso($filas);

    $avg = static function (array $rows, string $k): ?float {
        $vals = [];
        foreach ($rows as $r) {
            if (!array_key_exists($k, $r) || $r[$k] === null) continue;
            $vals[] = (float)$r[$k];
        }
        if (!$vals) return null;
        return array_sum($vals) / count($vals);
    };

    $promPrev = $avg($filas, 'promedio_anterior');
    $promCurr = $avg($filas, 'promedio_actual');
    $deltaGeneral = ($promPrev !== null && $promCurr !== null) ? ($promCurr - $promPrev) : null;

    $promCursoPrev = null;
    $promCursoCurr = $avg($mapCursoCurr ? array_values($mapCursoCurr) : [], 'promedio');
    $brechaGeneral = ($promCurr !== null && $promCursoCurr !== null) ? ($promCurr - $promCursoCurr) : null;

    $evoAlumno = act_evolucion_mensual_promedio_final($db, $anio, $anioLectivoId, $cursoId, $alumnoId, $asignaturaId);
    $evoCurso = act_evolucion_mensual_promedio_final($db, $anio, $anioLectivoId, $cursoId, null, $asignaturaId);

    $alertas = [];
    foreach ($descenso as $r) {
        $d = (float)($r['delta'] ?? 0);
        $sev = $d <= -0.5 ? 'alta' : 'media';
        $alertas[] = [
            'indicador_id' => (int)$r['indicador_id'],
            'indicador' => (string)$r['indicador'],
            'delta' => $r['delta'] !== null ? (float)$r['delta'] : null,
            'severidad' => $sev,
        ];
    }

    $insight = '';
    if ($descenso) {
        $top = array_slice($descenso, 0, 3);
        $nombres = array_map(static function ($r) { return (string)$r['indicador']; }, $top);
        $insight = 'Mayor descenso en: ' . implode(' · ', $nombres) . '.';
    } else {
        $insight = 'No se observan descensos relevantes en el período seleccionado.';
    }

    return [
        'ok' => true,
        'filtros' => [
            'anio' => $anio,
            'curso_id' => $cursoId,
            'alumno_id' => $alumnoId,
            'asignatura_id' => $asignaturaId,
            'tipo' => $tipo,
            'periodo' => $periodo,
            'meses_anterior' => $mesesPrev,
            'meses_actual' => $mesesCurr,
            'label_anterior' => $mesesPrev ? act_meses_label($mesesPrev) : '',
            'label_actual' => $mesesCurr ? act_meses_label($mesesCurr) : '',
        ],
        'kpis' => [
            'promedio_anterior' => $promPrev,
            'promedio_actual' => $promCurr,
            'delta_general' => $deltaGeneral,
            'promedio_curso_anterior' => $promCursoPrev,
            'promedio_curso_actual' => $promCursoCurr,
            'brecha_general' => $brechaGeneral,
            'indicadores_en_ascenso' => count($ascenso),
            'indicadores_en_descenso' => count($descenso),
            'evaluaciones_anterior' => (int)($comp['a']['evaluaciones'] ?? 0),
            'evaluaciones_actual' => (int)($comp['b']['evaluaciones'] ?? 0),
        ],
        'evolucion' => [
            'meses' => $evoAlumno['meses'],
            'alumno' => $evoAlumno['data'],
            'curso' => $evoCurso['data'],
        ],
        'indicadores' => $filas,
        'descensos' => $descenso,
        'descriptores' => $comp['descriptores'],
        'alertas' => $alertas,
        'insight' => $insight,
    ];
}

$anio_activo = getActiveAcademicYear($conexion);
$anio_lectivo_id_activo = getActiveAcademicYearId($conexion);
$hasPcaAnio = dbColumnExists($conexion, 'profesor_curso_asignatura', 'id_anio_lectivo');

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

$intersectCursos = static function (array $a, array $b): array {
    $set = array_fill_keys(array_map('intval', $b), true);
    $out = [];
    foreach ($a as $id) {
        $k = (int)$id;
        if (isset($set[$k])) $out[] = $k;
    }
    return array_values(array_unique($out));
};

$stmt = $conexion->prepare("
    SELECT u.id_rol, p.id_profesor
    FROM usuarios u
    LEFT JOIN profesores p ON p.id_usuario = u.id_usuario
    WHERE u.id_usuario = :user_id
    LIMIT 1
");
$stmt->execute(['user_id' => (int)$_SESSION['user_id']]);
$usuario = $stmt->fetch(PDO::FETCH_ASSOC) ?: ['id_rol' => null, 'id_profesor' => null];

$rol_usuario = (int)($usuario['id_rol'] ?? 0);
$id_profesor = $usuario['id_profesor'] !== null ? (int)$usuario['id_profesor'] : null;
$isFuncionario = !in_array((int)$rol_usuario, [4, 5], true);
if (!$isFuncionario) {
    header("Location: dashboard.php");
    exit;
}

$api = (string)($_GET['api'] ?? '');
if ($api !== '') {
    $anio_api = filter_input(INPUT_GET, 'anio', FILTER_VALIDATE_INT, ['options' => ['min_range' => 2000, 'max_range' => 2100]]);
    if (!$anio_api) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => false, 'error' => 'Año inválido'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $anio_lectivo_id_api = act_ensure_anio_lectivo_id_reportes($conexion, (int)$anio_api);
    if (!$anio_lectivo_id_api && (int)$anio_api === (int)$anio_activo) {
        $anio_lectivo_id_api = $anio_lectivo_id_activo;
    }

    $cursos_profesor_api = null;
    if ($rol_usuario === 3) {
        $cursos_profesor_api = [];
        if ($id_profesor) {
            $usarMatriculasPcaApi = false;
            if ($anio_lectivo_id_api && dbTableExists($conexion, 'matriculas')) {
                try {
                    $st = $conexion->prepare("SELECT COUNT(*) FROM matriculas WHERE id_anio_lectivo = :id");
                    $st->execute(['id' => (int)$anio_lectivo_id_api]);
                    $usarMatriculasPcaApi = ((int)$st->fetchColumn()) > 0;
                } catch (Throwable $e) {
                    $usarMatriculasPcaApi = false;
                }
            }

            $cursos_profesor_api = $obtenerCursosProfesorPca($conexion, (int)$id_profesor, $hasPcaAnio, $anio_lectivo_id_api);
            if ($anio_lectivo_id_api && $usarMatriculasPcaApi && !empty($cursos_profesor_api)) {
                $st = $conexion->prepare("SELECT DISTINCT id_curso FROM matriculas WHERE id_anio_lectivo = :id");
                $st->execute([':id' => (int)$anio_lectivo_id_api]);
                $cursosEnAnio = array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN) ?: []);
                $cursos_profesor_api = $intersectCursos($cursos_profesor_api, $cursosEnAnio);
            }
        }
    }

    if ($api === 'mejora_pdf') {
        @ini_set('display_errors', '0');
        $curso_pdf = null;
        $alumno_pdf = null;
        $asignatura_pdf = null;
        $tipo_pdf = 'mensual';
        $periodo_pdf = null;
        $payload = json_decode((string)file_get_contents('php://input'), true);
        if (!is_array($payload)) $payload = [];
        $curso_pdf = isset($payload['curso_id']) ? (int)$payload['curso_id'] : 0;
        $alumno_pdf = isset($payload['alumno_id']) ? (int)$payload['alumno_id'] : 0;
        $asignatura_pdf = isset($payload['asignatura_id']) && $payload['asignatura_id'] ? (int)$payload['asignatura_id'] : null;
        $tipo_pdf = isset($payload['tipo']) ? (string)$payload['tipo'] : 'mensual';
        $periodo_pdf = isset($payload['periodo']) && $payload['periodo'] !== null ? (int)$payload['periodo'] : null;
        if ($curso_pdf <= 0 || $alumno_pdf <= 0) {
            http_response_code(400);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => false, 'error' => 'Parámetros inválidos'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        if (is_array($cursos_profesor_api) && !in_array((int)$curso_pdf, $cursos_profesor_api, true)) {
            http_response_code(403);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => false, 'error' => 'Acceso restringido'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $analisis = act_build_analisis_mejora($conexion, (int)$anio_api, $anio_lectivo_id_api, (int)$curso_pdf, (int)$alumno_pdf, $asignatura_pdf, $tipo_pdf, $periodo_pdf);
        if (!($analisis['ok'] ?? false)) {
            http_response_code(500);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => false, 'error' => 'No fue posible generar el análisis'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        require_once '../lib/tcpdf/tcpdf.php';
        $pdf = new TCPDF(PDF_PAGE_ORIENTATION, PDF_UNIT, PDF_PAGE_FORMAT, true, 'UTF-8', false);
        $pdf->SetCreator(PDF_CREATOR);
        $pdf->SetAuthor('Sistema de Evaluación Actitudinal');
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->SetMargins(15, 15, 15);
        $pdf->SetAutoPageBreak(true, 15);
        $pdf->AddPage();

        $logo_file_jpg = __DIR__ . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR . 'images' . DIRECTORY_SEPARATOR . 'logo_liceo.jpg';
        if (is_file($logo_file_jpg)) {
            $pdf->Image($logo_file_jpg, 15, 10, 22, 22, 'JPG', '', 'T', false, 300, '', false, false, 0, false, false, false);
        }
        $pdf->SetFont('helvetica', 'B', 15);
        $pdf->SetXY(40, 12);
        $pdf->Cell(0, 8, 'Análisis de Mejora por Indicador', 0, 1, 'L', false);
        $pdf->SetFont('helvetica', '', 10);
        $pdf->SetXY(40, 20);
        $pdf->Cell(0, 6, 'Año ' . (int)$anio_api, 0, 1, 'L', false);
        $pdf->Ln(10);

        $infoAlumno = null;
        try {
            $st = $conexion->prepare("
                SELECT a.nombres, a.apellidos, c.nombre AS curso
                FROM alumnos a
                INNER JOIN cursos c ON c.id_curso = :curso_id
                WHERE a.id_alumno = :alumno_id
                LIMIT 1
            ");
            $st->execute(['curso_id' => (int)$curso_pdf, 'alumno_id' => (int)$alumno_pdf]);
            $infoAlumno = $st->fetch(PDO::FETCH_ASSOC) ?: null;
        } catch (Throwable $e) {
            $infoAlumno = null;
        }

        $nombreAlumno = $infoAlumno ? trim((string)$infoAlumno['apellidos'] . ', ' . (string)$infoAlumno['nombres']) : ('ID ' . (int)$alumno_pdf);
        $nombreCurso = $infoAlumno ? (string)$infoAlumno['curso'] : ('Curso ' . (int)$curso_pdf);

        $asignaturaNombre = 'Todas';
        if ($asignatura_pdf && dbTableExists($conexion, 'asignaturas')) {
            $st = $conexion->prepare("SELECT nombre FROM asignaturas WHERE id_asignatura = :id LIMIT 1");
            $st->execute(['id' => (int)$asignatura_pdf]);
            $asignaturaNombre = (string)($st->fetchColumn() ?: $asignaturaNombre);
        }

        $k = $analisis['kpis'] ?? [];
        $f = $analisis['filtros'] ?? [];

        $html = '
            <style>
                .h { font-weight: bold; color: #0d6efd; }
                table { border-collapse: collapse; width: 100%; }
                th, td { border: 1px solid #ddd; padding: 6px; font-size: 9.5pt; }
                th { background-color: #f5f6f8; font-weight: bold; }
                .muted { color: #6c757d; }
            </style>
            <div class="h">Filtros</div>
            <table>
                <tr>
                    <th>Estudiante</th><td>' . htmlspecialchars($nombreAlumno, ENT_QUOTES, 'UTF-8') . '</td>
                    <th>Curso</th><td>' . htmlspecialchars($nombreCurso, ENT_QUOTES, 'UTF-8') . '</td>
                </tr>
                <tr>
                    <th>Asignatura</th><td>' . htmlspecialchars($asignaturaNombre, ENT_QUOTES, 'UTF-8') . '</td>
                    <th>Período</th><td>' . htmlspecialchars((string)($f['label_anterior'] ? ($f['label_anterior'] . ' vs ' . $f['label_actual']) : $f['label_actual']), ENT_QUOTES, 'UTF-8') . '</td>
                </tr>
            </table>
            <br>
            <div class="h">Resumen</div>
            <table>
                <tr>
                    <th>Promedio anterior</th><td>' . ($k['promedio_anterior'] !== null ? number_format((float)$k['promedio_anterior'], 1) : '—') . '</td>
                    <th>Promedio actual</th><td>' . ($k['promedio_actual'] !== null ? number_format((float)$k['promedio_actual'], 1) : '—') . '</td>
                    <th>Δ</th><td>' . ($k['delta_general'] !== null ? number_format((float)$k['delta_general'], 1) : '—') . '</td>
                </tr>
                <tr>
                    <th>Promedio curso actual</th><td>' . ($k['promedio_curso_actual'] !== null ? number_format((float)$k['promedio_curso_actual'], 1) : '—') . '</td>
                    <th>Brecha (alumno - curso)</th><td colspan="3">' . ($k['brecha_general'] !== null ? number_format((float)$k['brecha_general'], 1) : '—') . '</td>
                </tr>
            </table>
            <br>
            <div class="h">Insight</div>
            <div class="muted">' . htmlspecialchars((string)($analisis['insight'] ?? ''), ENT_QUOTES, 'UTF-8') . '</div>
            <br>
            <div class="h">Indicadores</div>
            <table>
                <tr>
                    <th>Indicador</th>
                    <th>Prom. anterior</th>
                    <th>Prom. actual</th>
                    <th>Δ</th>
                    <th>Curso actual</th>
                    <th>Brecha</th>
                    <th>Tendencia</th>
                </tr>
        ';
        foreach (($analisis['indicadores'] ?? []) as $r) {
            $html .= '<tr>';
            $html .= '<td>' . htmlspecialchars((string)($r['indicador'] ?? ''), ENT_QUOTES, 'UTF-8') . '</td>';
            $html .= '<td>' . ($r['promedio_anterior'] !== null ? number_format((float)$r['promedio_anterior'], 1) : '—') . '</td>';
            $html .= '<td>' . ($r['promedio_actual'] !== null ? number_format((float)$r['promedio_actual'], 1) : '—') . '</td>';
            $html .= '<td>' . ($r['delta'] !== null ? number_format((float)$r['delta'], 1) : '—') . '</td>';
            $html .= '<td>' . ($r['promedio_curso_actual'] !== null ? number_format((float)$r['promedio_curso_actual'], 1) : '—') . '</td>';
            $html .= '<td>' . ($r['brecha_curso'] !== null ? number_format((float)$r['brecha_curso'], 1) : '—') . '</td>';
            $html .= '<td>' . (!empty($r['tendencia_negativa']) ? 'Negativa' : '—') . '</td>';
            $html .= '</tr>';
        }
        $html .= '</table>';
        $pdf->writeHTML($html, true, false, true, false, '');

        $charts = (is_array($payload['charts'] ?? null) ? $payload['charts'] : []);
        $chartOrder = [
            ['key' => 'evolucion', 'titulo' => 'Evolución mensual (alumno vs curso)'],
            ['key' => 'variacion', 'titulo' => 'Variación por indicador (Δ)'],
        ];
        foreach ($chartOrder as $c) {
            $img = $charts[$c['key']] ?? null;
            if (!is_string($img) || $img === '') continue;
            if (!preg_match('#^data:image/[^;]+;base64,(.+)$#', $img, $m)) continue;
            $bin = base64_decode((string)$m[1], true);
            if ($bin === false || $bin === '') continue;
            $pdf->AddPage();
            $pdf->SetFont('helvetica', 'B', 12);
            $pdf->Cell(0, 8, (string)$c['titulo'], 0, 1, 'L', false);
            $pdf->Ln(2);
            $pdf->Image('@' . $bin, 15, 30, 180, 90, '', '', 'T', false, 300, '', false, false, 0, false, false, false);
        }

        $file = 'analisis_mejora_' . (int)$anio_api . '_curso_' . (int)$curso_pdf . '_alumno_' . (int)$alumno_pdf . '.pdf';
        $pdfData = $pdf->Output($file, 'S');
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        header('Content-Type: application/pdf');
        header('Content-Disposition: inline; filename="' . $file . '"');
        header('Content-Length: ' . strlen($pdfData));
        header('Cache-Control: private, max-age=0, must-revalidate');
        header('Pragma: public');
        echo $pdfData;
        exit;
    }

    header('Content-Type: application/json; charset=utf-8');

    if ($api === 'cursos') {
        $cursos_anio = [];
        $usarMatriculasApi = false;
        if ($anio_lectivo_id_api && dbTableExists($conexion, 'matriculas')) {
            try {
                $st = $conexion->prepare("SELECT COUNT(*) FROM matriculas WHERE id_anio_lectivo = :id");
                $st->execute(['id' => (int)$anio_lectivo_id_api]);
                $usarMatriculasApi = ((int)$st->fetchColumn()) > 0;
            } catch (Throwable $e) {
                $usarMatriculasApi = false;
            }
        }

        if ($rol_usuario === 3 && is_array($cursos_profesor_api)) {
            if (empty($cursos_profesor_api) || !dbTableExists($conexion, 'cursos')) {
                echo json_encode(['ok' => true, 'cursos' => []], JSON_UNESCAPED_UNICODE);
                exit;
            }
            $placeholders = [];
            $params = [];
            foreach (array_values($cursos_profesor_api) as $i => $id) {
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
            $cursos_anio = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
            echo json_encode(['ok' => true, 'cursos' => $cursos_anio], JSON_UNESCAPED_UNICODE);
            exit;
        }

        if ($anio_lectivo_id_api && $usarMatriculasApi) {
            $stmt = $conexion->prepare("
                SELECT DISTINCT c.id_curso, c.nombre
                FROM cursos c
                INNER JOIN matriculas m ON m.id_curso = c.id_curso
                WHERE m.id_anio_lectivo = :id_anio_lectivo
                ORDER BY c.nombre
            ");
            $stmt->execute(['id_anio_lectivo' => (int)$anio_lectivo_id_api]);
            $cursos_anio = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } else {
            $stmt = $conexion->prepare("
                SELECT DISTINCT c.id_curso, c.nombre
                FROM cursos c
                INNER JOIN evaluaciones_alumnos ea ON ea.id_curso = c.id_curso
                WHERE ea.anio = :anio
                ORDER BY c.nombre
            ");
            $stmt->execute(['anio' => (int)$anio_api]);
            $cursos_anio = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        }

        if (is_array($cursos_profesor_api)) {
            $allowed = array_fill_keys($cursos_profesor_api, true);
            $cursos_anio = array_values(array_filter($cursos_anio, static function ($c) use ($allowed) { return isset($allowed[(int)$c['id_curso']]); }));
        }

        echo json_encode(['ok' => true, 'cursos' => $cursos_anio], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($api === 'alumnos') {
        $curso_api = filter_input(INPUT_GET, 'curso_id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: null;
        if (is_array($cursos_profesor_api) && $curso_api && !in_array((int)$curso_api, $cursos_profesor_api, true)) {
            echo json_encode(['ok' => true, 'alumnos' => []], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $params = [];
        $whereCurso = '';
        $tablaCurso = '';
        $usarMatriculasApi = false;
        if ($anio_lectivo_id_api && dbTableExists($conexion, 'matriculas')) {
            try {
                $st = $conexion->prepare("SELECT COUNT(*) FROM matriculas WHERE id_anio_lectivo = :id");
                $st->execute(['id' => (int)$anio_lectivo_id_api]);
                $usarMatriculasApi = ((int)$st->fetchColumn()) > 0;
            } catch (Throwable $e) {
                $usarMatriculasApi = false;
            }
        }

        if ($anio_lectivo_id_api && $usarMatriculasApi) {
            $params['id_anio_lectivo'] = (int)$anio_lectivo_id_api;
            $tablaCurso = 'm.id_curso';
            if ($curso_api) {
                $params['curso_id'] = (int)$curso_api;
                $whereCurso = " AND m.id_curso = :curso_id ";
            }
            if (is_array($cursos_profesor_api) && !$curso_api) {
                $placeholders = [];
                foreach ($cursos_profesor_api as $i => $id) {
                    $k = "c{$i}";
                    $placeholders[] = ":{$k}";
                    $params[$k] = (int)$id;
                }
                $whereCurso = " AND m.id_curso IN (" . implode(',', $placeholders) . ") ";
            }
            $stmt = $conexion->prepare("
                SELECT DISTINCT a.id_alumno, a.nombres, a.apellidos, c.nombre AS curso
                FROM matriculas m
                INNER JOIN alumnos a ON a.id_alumno = m.id_alumno
                INNER JOIN cursos c ON c.id_curso = m.id_curso
                WHERE m.id_anio_lectivo = :id_anio_lectivo
                  AND a.estado = 1
                  {$whereCurso}
                ORDER BY c.nombre, a.apellidos, a.nombres
                LIMIT 2000
            ");
        } else {
            $params['anio'] = (int)$anio_api;
            $tablaCurso = 'ea.id_curso';
            if ($curso_api) {
                $params['curso_id'] = (int)$curso_api;
                $whereCurso = " AND ea.id_curso = :curso_id ";
            }
            if (is_array($cursos_profesor_api) && !$curso_api) {
                $placeholders = [];
                foreach ($cursos_profesor_api as $i => $id) {
                    $k = "c{$i}";
                    $placeholders[] = ":{$k}";
                    $params[$k] = (int)$id;
                }
                $whereCurso = " AND ea.id_curso IN (" . implode(',', $placeholders) . ") ";
            }
            $stmt = $conexion->prepare("
                SELECT a.id_alumno, a.nombres, a.apellidos, c.nombre AS curso
                FROM evaluaciones_alumnos ea
                INNER JOIN alumnos a ON a.id_alumno = ea.id_alumno
                INNER JOIN cursos c ON c.id_curso = ea.id_curso
                WHERE ea.anio = :anio
                  AND a.estado = 1
                  {$whereCurso}
                GROUP BY a.id_alumno, a.nombres, a.apellidos, c.nombre
                ORDER BY c.nombre, a.apellidos, a.nombres
                LIMIT 2000
            ");
        }
        $stmt->execute($params);
        $alumnos = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        echo json_encode(['ok' => true, 'alumnos' => $alumnos], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($api === 'asignaturas') {
        if (!dbTableExists($conexion, 'asignaturas')) {
            echo json_encode(['ok' => true, 'asignaturas' => []], JSON_UNESCAPED_UNICODE);
            exit;
        }
        $curso_api = filter_input(INPUT_GET, 'curso_id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: null;
        $alumno_api = filter_input(INPUT_GET, 'alumno_id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: null;
        if (is_array($cursos_profesor_api) && $curso_api && !in_array((int)$curso_api, $cursos_profesor_api, true)) {
            echo json_encode(['ok' => true, 'asignaturas' => []], JSON_UNESCAPED_UNICODE);
            exit;
        }
        $params = ['anio' => (int)$anio_api];
        $where = "ea.anio = :anio";
        if ($curso_api) {
            $params['curso_id'] = (int)$curso_api;
            $where .= " AND ea.id_curso = :curso_id";
        }
        if ($alumno_api) {
            $params['alumno_id'] = (int)$alumno_api;
            $where .= " AND ea.id_alumno = :alumno_id";
        }
        $stmt = $conexion->prepare("
            SELECT DISTINCT s.id_asignatura, s.nombre
            FROM evaluaciones_alumnos ea
            INNER JOIN asignaturas s ON s.id_asignatura = ea.id_asignatura
            WHERE {$where}
            ORDER BY s.nombre
        ");
        $stmt->execute($params);
        $asig = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        echo json_encode(['ok' => true, 'asignaturas' => $asig], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($api === 'analisis_mejora') {
        $curso_api = filter_input(INPUT_GET, 'curso_id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0;
        $alumno_api = filter_input(INPUT_GET, 'alumno_id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0;
        $asignatura_api = filter_input(INPUT_GET, 'asignatura_id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: null;
        $tipo_api = (string)($_GET['tipo'] ?? 'mensual');
        $periodo_api = filter_input(INPUT_GET, 'periodo', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 12]]) ?: null;
        if ($curso_api <= 0 || $alumno_api <= 0) {
            echo json_encode(['ok' => false, 'error' => 'Debe seleccionar curso y estudiante'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        if (is_array($cursos_profesor_api) && !in_array((int)$curso_api, $cursos_profesor_api, true)) {
            echo json_encode(['ok' => false, 'error' => 'Acceso restringido'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        $data = act_build_analisis_mejora($conexion, (int)$anio_api, $anio_lectivo_id_api, (int)$curso_api, (int)$alumno_api, $asignatura_api, $tipo_api, $periodo_api);
        echo json_encode($data, JSON_UNESCAPED_UNICODE);
        exit;
    }

    echo json_encode(['ok' => false, 'error' => 'API inválida'], JSON_UNESCAPED_UNICODE);
    exit;
}

$vista = (string)($_GET['vista'] ?? 'dashboard');
$vistas_validas = ['dashboard', 'anual_2025', 'estadisticas', 'estudiante', 'comparativas'];
if (!in_array($vista, $vistas_validas, true)) {
    $vista = 'dashboard';
}

$anio_dashboard = filter_input(INPUT_GET, 'anio', FILTER_VALIDATE_INT, [
    'options' => ['min_range' => 2000, 'max_range' => 2100]
]);
$anio_dashboard = $anio_dashboard ?: $anio_activo;
$anio_lectivo_id_dashboard = act_ensure_anio_lectivo_id_reportes($conexion, (int)$anio_dashboard);
if (!$anio_lectivo_id_dashboard && (int)$anio_dashboard === (int)$anio_activo) {
    $anio_lectivo_id_dashboard = $anio_lectivo_id_activo;
}

$curso_dashboard = filter_input(INPUT_GET, 'curso_id', FILTER_VALIDATE_INT, [
    'options' => ['min_range' => 1]
]);
$curso_dashboard = $curso_dashboard ?: null;

$anio_reporte_anual = $anio_dashboard;

$stmt_anios = $conexion->query("SELECT DISTINCT anio FROM evaluaciones_alumnos ORDER BY anio DESC");
$anios_disponibles = array_map('intval', $stmt_anios->fetchAll(PDO::FETCH_COLUMN) ?: []);
if (!in_array((int)$anio_activo, $anios_disponibles, true)) {
    $anios_disponibles[] = (int)$anio_activo;
}
if (!in_array((int)$anio_activo - 1, $anios_disponibles, true)) {
    $anios_disponibles[] = (int)$anio_activo - 1;
}
sort($anios_disponibles);

$matriculasTableExists = dbTableExists($conexion, 'matriculas');
$usarMatriculasCursosDashboard = false;
if ($anio_lectivo_id_dashboard && $matriculasTableExists) {
    try {
        $st = $conexion->prepare("SELECT COUNT(*) FROM matriculas WHERE id_anio_lectivo = :id");
        $st->execute(['id' => (int)$anio_lectivo_id_dashboard]);
        $usarMatriculasCursosDashboard = ((int)$st->fetchColumn()) > 0;
    } catch (Throwable $e) {
        $usarMatriculasCursosDashboard = false;
    }
}
$cursos_anio = [];
if ($usarMatriculasCursosDashboard) {
    $stmt = $conexion->prepare("
        SELECT DISTINCT c.id_curso, c.nombre
        FROM cursos c
        INNER JOIN matriculas m ON m.id_curso = c.id_curso
        WHERE m.id_anio_lectivo = :id_anio_lectivo
        ORDER BY c.nombre
    ");
    $stmt->execute(['id_anio_lectivo' => (int)$anio_lectivo_id_dashboard]);
    $cursos_anio = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
} else {
    $stmt = $conexion->prepare("
        SELECT DISTINCT c.id_curso, c.nombre
        FROM cursos c
        INNER JOIN evaluaciones_alumnos ea ON ea.id_curso = c.id_curso
        WHERE ea.anio = :anio
        ORDER BY c.nombre
    ");
    $stmt->execute(['anio' => (int)$anio_dashboard]);
    $cursos_anio = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
}

$cursos_profesor = null;
if ($rol_usuario === 3) {
    $cursos_profesor = [];
    if ($id_profesor) {
        $cursos_profesor = $obtenerCursosProfesorPca($conexion, (int)$id_profesor, $hasPcaAnio, $anio_lectivo_id_dashboard);
        if ($usarMatriculasCursosDashboard && $anio_lectivo_id_dashboard && !empty($cursos_profesor)) {
            $st = $conexion->prepare("SELECT DISTINCT id_curso FROM matriculas WHERE id_anio_lectivo = :id");
            $st->execute([':id' => (int)$anio_lectivo_id_dashboard]);
            $cursosEnAnio = array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN) ?: []);
            $cursos_profesor = $intersectCursos($cursos_profesor, $cursosEnAnio);
        }
    }
}

$cursos = $cursos_anio;
if (is_array($cursos_profesor)) {
    if (empty($cursos_profesor) || !dbTableExists($conexion, 'cursos')) {
        $cursos = [];
    } else {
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
}

$cursos_permitidos = array_values(array_unique(array_map('intval', array_column($cursos, 'id_curso'))));
if (empty($cursos_permitidos)) {
    $cursos_permitidos = [0];
}

if ($curso_dashboard && !in_array((int)$curso_dashboard, $cursos_permitidos, true)) {
    $curso_dashboard = null;
}

$buildCursoFilter = static function (?int $cursoId, array $cursosPermitidos, string $aliasCampo, array &$params): string {
    if ($cursoId) {
        $params['curso_id'] = (int)$cursoId;
        return " AND {$aliasCampo} = :curso_id ";
    }
    if (!empty($cursosPermitidos)) {
        $placeholders = [];
        foreach ($cursosPermitidos as $i => $id) {
            $key = "curso_perm_{$i}";
            $placeholders[] = ":{$key}";
            $params[$key] = (int)$id;
        }
        $in = implode(',', $placeholders);
        return " AND {$aliasCampo} IN ({$in}) ";
    }
    return "";
};

$kpis = [
    'promedio_general' => null,
    'estudiantes_evaluados' => 0,
    'curso_mejor_nombre' => null,
    'curso_mejor_promedio' => null,
    'curso_peor_nombre' => null,
    'curso_peor_promedio' => null,
    'promedio_curso_seleccionado' => null,
];

$series_mensual = array_fill(1, 12, null);
$promedios_por_curso = [];
$distribucion_notas = [
    'labels' => ['1.0–3.9', '4.0–4.9', '5.0–5.9', '6.0–7.0'],
    'series' => [0, 0, 0, 0],
    'total' => 0,
];

if ($vista === 'dashboard' || $vista === 'estadisticas') {
    $usarMatriculasAnalitica = false;
    if ($anio_lectivo_id_dashboard && $matriculasTableExists) {
        try {
            $st = $conexion->prepare("
                SELECT COUNT(*)
                FROM evaluaciones_alumnos ea
                INNER JOIN matriculas m
                    ON m.id_alumno = ea.id_alumno
                   AND m.id_curso = ea.id_curso
                   AND m.id_anio_lectivo = :id_anio_lectivo
                WHERE ea.anio = :anio
                LIMIT 1
            ");
            $st->execute([
                'id_anio_lectivo' => (int)$anio_lectivo_id_dashboard,
                'anio' => (int)$anio_dashboard,
            ]);
            $usarMatriculasAnalitica = ((int)$st->fetchColumn()) > 0;
        } catch (Throwable $e) {
            $usarMatriculasAnalitica = false;
        }
    }

    $params = ['anio' => $anio_dashboard];
    if ($anio_lectivo_id_dashboard && $usarMatriculasAnalitica) {
        $params['id_anio_lectivo'] = (int)$anio_lectivo_id_dashboard;
    }
    $whereCursos = $buildCursoFilter($curso_dashboard, $cursos_permitidos, 'ea.id_curso', $params);

    if ($anio_lectivo_id_dashboard && $usarMatriculasAnalitica) {
        $stmt = $conexion->prepare("
            SELECT AVG(ea.promedio_final) AS promedio
            FROM evaluaciones_alumnos ea
            INNER JOIN matriculas m
                ON m.id_alumno = ea.id_alumno
               AND m.id_curso = ea.id_curso
               AND m.id_anio_lectivo = :id_anio_lectivo
            INNER JOIN alumnos a ON a.id_alumno = ea.id_alumno
            WHERE ea.anio = :anio
              AND a.estado = 1
              AND ea.promedio_final IS NOT NULL
              {$whereCursos}
        ");
    } else {
        $stmt = $conexion->prepare("
            SELECT AVG(ea.promedio_final) AS promedio
            FROM evaluaciones_alumnos ea
            INNER JOIN alumnos a ON a.id_alumno = ea.id_alumno
            WHERE ea.anio = :anio
              AND a.estado = 1
              AND ea.promedio_final IS NOT NULL
              {$whereCursos}
        ");
    }
    $stmt->execute($params);
    $kpis['promedio_general'] = $stmt->fetchColumn();
    $kpis['promedio_general'] = $kpis['promedio_general'] !== null ? (float)$kpis['promedio_general'] : null;

    if ($anio_lectivo_id_dashboard && $usarMatriculasAnalitica) {
        $stmt = $conexion->prepare("
            SELECT COUNT(DISTINCT ea.id_alumno) AS total
            FROM evaluaciones_alumnos ea
            INNER JOIN matriculas m
                ON m.id_alumno = ea.id_alumno
               AND m.id_curso = ea.id_curso
               AND m.id_anio_lectivo = :id_anio_lectivo
            INNER JOIN alumnos a ON a.id_alumno = ea.id_alumno
            WHERE ea.anio = :anio
              AND a.estado = 1
              {$whereCursos}
        ");
    } else {
        $stmt = $conexion->prepare("
            SELECT COUNT(DISTINCT ea.id_alumno) AS total
            FROM evaluaciones_alumnos ea
            INNER JOIN alumnos a ON a.id_alumno = ea.id_alumno
            WHERE ea.anio = :anio
              AND a.estado = 1
              {$whereCursos}
        ");
    }
    $stmt->execute($params);
    $kpis['estudiantes_evaluados'] = (int)$stmt->fetchColumn();

    $paramsCursos = ['anio' => $anio_dashboard];
    if ($anio_lectivo_id_dashboard && $usarMatriculasAnalitica) {
        $paramsCursos['id_anio_lectivo'] = (int)$anio_lectivo_id_dashboard;
    }
    $whereCursosListado = $buildCursoFilter(null, $cursos_permitidos, 'ea.id_curso', $paramsCursos);
    if ($anio_lectivo_id_dashboard && $usarMatriculasAnalitica) {
        $stmt = $conexion->prepare("
            SELECT
                c.id_curso,
                c.nombre,
                AVG(ea.promedio_final) AS promedio,
                COUNT(DISTINCT ea.id_alumno) AS estudiantes
            FROM evaluaciones_alumnos ea
            INNER JOIN matriculas m
                ON m.id_alumno = ea.id_alumno
               AND m.id_curso = ea.id_curso
               AND m.id_anio_lectivo = :id_anio_lectivo
            INNER JOIN alumnos a
                ON a.id_alumno = ea.id_alumno
               AND a.estado = 1
            INNER JOIN cursos c ON c.id_curso = ea.id_curso
            WHERE ea.anio = :anio
              AND ea.promedio_final IS NOT NULL
              {$whereCursosListado}
            GROUP BY c.id_curso, c.nombre
            ORDER BY promedio DESC
        ");
    } else {
        $stmt = $conexion->prepare("
            SELECT
                c.id_curso,
                c.nombre,
                AVG(ea.promedio_final) AS promedio,
                COUNT(DISTINCT ea.id_alumno) AS estudiantes
            FROM cursos c
            LEFT JOIN evaluaciones_alumnos ea
                ON ea.id_curso = c.id_curso
               AND ea.anio = :anio
            LEFT JOIN alumnos a
                ON a.id_alumno = ea.id_alumno
               AND a.estado = 1
            WHERE 1=1
              {$whereCursosListado}
            GROUP BY c.id_curso, c.nombre
            HAVING promedio IS NOT NULL
            ORDER BY promedio DESC
        ");
    }
    $stmt->execute($paramsCursos);
    $promedios_por_curso = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if (!empty($promedios_por_curso)) {
        $mejor = $promedios_por_curso[0];
        $peor = $promedios_por_curso[count($promedios_por_curso) - 1];
        $kpis['curso_mejor_nombre'] = (string)$mejor['nombre'];
        $kpis['curso_mejor_promedio'] = (float)$mejor['promedio'];
        $kpis['curso_peor_nombre'] = (string)$peor['nombre'];
        $kpis['curso_peor_promedio'] = (float)$peor['promedio'];
    }

    if ($curso_dashboard) {
        foreach ($promedios_por_curso as $row) {
            if ((int)$row['id_curso'] === (int)$curso_dashboard) {
                $kpis['promedio_curso_seleccionado'] = (float)$row['promedio'];
                break;
            }
        }
    }

    $paramsMensual = ['anio' => $anio_dashboard];
    if ($anio_lectivo_id_dashboard && $usarMatriculasAnalitica) {
        $paramsMensual['id_anio_lectivo'] = (int)$anio_lectivo_id_dashboard;
    }
    $whereMensual = $buildCursoFilter($curso_dashboard, $cursos_permitidos, 'ea.id_curso', $paramsMensual);
    if ($anio_lectivo_id_dashboard && $usarMatriculasAnalitica) {
        $stmt = $conexion->prepare("
            SELECT CAST(ea.mes AS UNSIGNED) AS mes_num, AVG(ea.promedio_final) AS promedio
            FROM evaluaciones_alumnos ea
            INNER JOIN matriculas m
                ON m.id_alumno = ea.id_alumno
               AND m.id_curso = ea.id_curso
               AND m.id_anio_lectivo = :id_anio_lectivo
            INNER JOIN alumnos a ON a.id_alumno = ea.id_alumno
            WHERE ea.anio = :anio
              AND a.estado = 1
              AND ea.promedio_final IS NOT NULL
              {$whereMensual}
            GROUP BY mes_num
            ORDER BY mes_num
        ");
    } else {
        $stmt = $conexion->prepare("
            SELECT CAST(ea.mes AS UNSIGNED) AS mes_num, AVG(ea.promedio_final) AS promedio
            FROM evaluaciones_alumnos ea
            INNER JOIN alumnos a ON a.id_alumno = ea.id_alumno
            WHERE ea.anio = :anio
              AND a.estado = 1
              AND ea.promedio_final IS NOT NULL
              {$whereMensual}
            GROUP BY mes_num
            ORDER BY mes_num
        ");
    }
    $stmt->execute($paramsMensual);
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $m = (int)($row['mes_num'] ?? 0);
        if ($m >= 1 && $m <= 12) {
            $series_mensual[$m] = (float)$row['promedio'];
        }
    }

    if ($vista === 'estadisticas') {
        $paramsDist = ['anio' => $anio_dashboard];
        if ($anio_lectivo_id_dashboard && $usarMatriculasAnalitica) {
            $paramsDist['id_anio_lectivo'] = (int)$anio_lectivo_id_dashboard;
        }
        $whereCursosDist = $buildCursoFilter(null, $cursos_permitidos, 'ea.id_curso', $paramsDist);

        if ($anio_lectivo_id_dashboard && $usarMatriculasAnalitica) {
            $stmt = $conexion->prepare("
                SELECT
                    SUM(CASE WHEN t.promedio_anual < 4 THEN 1 ELSE 0 END) AS r1,
                    SUM(CASE WHEN t.promedio_anual >= 4 AND t.promedio_anual < 5 THEN 1 ELSE 0 END) AS r2,
                    SUM(CASE WHEN t.promedio_anual >= 5 AND t.promedio_anual < 6 THEN 1 ELSE 0 END) AS r3,
                    SUM(CASE WHEN t.promedio_anual >= 6 THEN 1 ELSE 0 END) AS r4,
                    COUNT(*) AS total
                FROM (
                    SELECT ea.id_alumno, AVG(ea.promedio_final) AS promedio_anual
                    FROM evaluaciones_alumnos ea
                    INNER JOIN matriculas m
                        ON m.id_alumno = ea.id_alumno
                       AND m.id_curso = ea.id_curso
                       AND m.id_anio_lectivo = :id_anio_lectivo
                    INNER JOIN alumnos a ON a.id_alumno = ea.id_alumno
                    WHERE ea.anio = :anio
                      AND a.estado = 1
                      AND ea.promedio_final IS NOT NULL
                      {$whereCursosDist}
                    GROUP BY ea.id_alumno
                ) t
            ");
        } else {
            $stmt = $conexion->prepare("
                SELECT
                    SUM(CASE WHEN t.promedio_anual < 4 THEN 1 ELSE 0 END) AS r1,
                    SUM(CASE WHEN t.promedio_anual >= 4 AND t.promedio_anual < 5 THEN 1 ELSE 0 END) AS r2,
                    SUM(CASE WHEN t.promedio_anual >= 5 AND t.promedio_anual < 6 THEN 1 ELSE 0 END) AS r3,
                    SUM(CASE WHEN t.promedio_anual >= 6 THEN 1 ELSE 0 END) AS r4,
                    COUNT(*) AS total
                FROM (
                    SELECT ea.id_alumno, AVG(ea.promedio_final) AS promedio_anual
                    FROM evaluaciones_alumnos ea
                    INNER JOIN alumnos a ON a.id_alumno = ea.id_alumno
                    WHERE ea.anio = :anio
                      AND a.estado = 1
                      AND ea.promedio_final IS NOT NULL
                      {$whereCursosDist}
                    GROUP BY ea.id_alumno
                ) t
            ");
        }
        $stmt->execute($paramsDist);
        $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
        $distribucion_notas['series'] = [
            (int)($row['r1'] ?? 0),
            (int)($row['r2'] ?? 0),
            (int)($row['r3'] ?? 0),
            (int)($row['r4'] ?? 0),
        ];
        $distribucion_notas['total'] = (int)($row['total'] ?? 0);
    }
}

$reporte_anual = [
    'curso_id' => null,
    'q' => null,
    'orden' => 'desc',
    'filas' => [],
    'resumen' => [
        'promedio_general' => null,
        'estudiantes_evaluados' => 0,
        'evaluaciones_total' => 0,
    ],
];
$reporte_anual_detalle_curso = null;

if ($vista === 'anual_2025') {
    $reporte_anual['curso_id'] = filter_input(INPUT_GET, 'curso_anual', FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 1]
    ]) ?: null;
    $reporte_anual['q'] = trim((string)($_GET['q'] ?? ''));
    $reporte_anual['orden'] = (($_GET['orden'] ?? 'desc') === 'asc') ? 'asc' : 'desc';

    if ($rol_usuario === 3 && $reporte_anual['curso_id'] && !in_array((int)$reporte_anual['curso_id'], $cursos_permitidos, true)) {
        $reporte_anual['curso_id'] = null;
    }

    $anio_lectivo_id_reporte_anual = act_ensure_anio_lectivo_id_reportes($conexion, (int)$anio_reporte_anual);
    if (!$anio_lectivo_id_reporte_anual && (int)$anio_reporte_anual === (int)$anio_activo) {
        $anio_lectivo_id_reporte_anual = $anio_lectivo_id_activo;
    }

    $usarMatriculasReporteAnual = false;
    if ($anio_lectivo_id_reporte_anual && dbTableExists($conexion, 'matriculas')) {
        try {
            $st = $conexion->prepare("SELECT COUNT(*) FROM matriculas WHERE id_anio_lectivo = :id");
            $st->execute(['id' => (int)$anio_lectivo_id_reporte_anual]);
            $usarMatriculasReporteAnual = ((int)$st->fetchColumn()) > 0;
        } catch (Throwable $e) {
            $usarMatriculasReporteAnual = false;
        }
    }

    $params = ['anio' => $anio_reporte_anual];
    if ($anio_lectivo_id_reporte_anual && $usarMatriculasReporteAnual) {
        $params['id_anio_lectivo'] = (int)$anio_lectivo_id_reporte_anual;
        $whereCursos = $buildCursoFilter($reporte_anual['curso_id'], $cursos_permitidos, 'm.id_curso', $params);
    } else {
        $whereCursos = $buildCursoFilter($reporte_anual['curso_id'], $cursos_permitidos, 'ea.id_curso', $params);
    }

    $whereBusqueda = '';
    if ($reporte_anual['q'] !== '') {
        $params['q'] = '%' . $reporte_anual['q'] . '%';
        $whereBusqueda = " AND (a.nombres LIKE :q OR a.apellidos LIKE :q OR CONCAT(a.apellidos, ', ', a.nombres) LIKE :q) ";
    }

    $order = $reporte_anual['orden'] === 'asc' ? 'ASC' : 'DESC';
    if ($anio_lectivo_id_reporte_anual && $usarMatriculasReporteAnual) {
        $stmt = $conexion->prepare("
            SELECT t.*
            FROM (
                SELECT
                    a.id_alumno,
                    a.nombres,
                    a.apellidos,
                    c.id_curso AS id_curso,
                    c.nombre AS curso,
                    AVG(ea.promedio_final) AS promedio_anual,
                    COUNT(ea.id) AS evaluaciones
                FROM matriculas m
                INNER JOIN alumnos a ON a.id_alumno = m.id_alumno
                INNER JOIN cursos c ON c.id_curso = m.id_curso
                LEFT JOIN evaluaciones_alumnos ea
                    ON ea.id_alumno = a.id_alumno
                   AND ea.id_curso = m.id_curso
                   AND ea.anio = :anio
                WHERE m.id_anio_lectivo = :id_anio_lectivo
                  AND a.estado = 1
                  {$whereCursos}
                  {$whereBusqueda}
                GROUP BY a.id_alumno, a.nombres, a.apellidos, c.id_curso, c.nombre
            ) t
            ORDER BY (t.promedio_anual IS NULL) ASC, t.promedio_anual {$order}, t.apellidos ASC, t.nombres ASC
            LIMIT 2000
        ");
    } else {
        $stmt = $conexion->prepare("
            SELECT t.*
            FROM (
                SELECT
                    a.id_alumno,
                    a.nombres,
                    a.apellidos,
                    c.id_curso AS id_curso,
                    c.nombre AS curso,
                    AVG(ea.promedio_final) AS promedio_anual,
                    COUNT(ea.id) AS evaluaciones
                FROM evaluaciones_alumnos ea
                INNER JOIN alumnos a ON a.id_alumno = ea.id_alumno
                INNER JOIN cursos c ON c.id_curso = ea.id_curso
                WHERE ea.anio = :anio
                  AND a.estado = 1
                  {$whereCursos}
                  {$whereBusqueda}
                GROUP BY a.id_alumno, a.nombres, a.apellidos, c.id_curso, c.nombre
            ) t
            ORDER BY (t.promedio_anual IS NULL) ASC, t.promedio_anual {$order}, t.apellidos ASC, t.nombres ASC
            LIMIT 2000
        ");
    }
    $stmt->execute($params);
    $reporte_anual['filas'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
    if (empty($reporte_anual['filas']) && $anio_lectivo_id_reporte_anual && $usarMatriculasReporteAnual) {
        $paramsFallback = ['anio' => $anio_reporte_anual];
        $whereCursosFallback = $buildCursoFilter($reporte_anual['curso_id'], $cursos_permitidos, 'ea.id_curso', $paramsFallback);
        $whereBusquedaFallback = '';
        if ($reporte_anual['q'] !== '') {
            $paramsFallback['q'] = '%' . $reporte_anual['q'] . '%';
            $whereBusquedaFallback = " AND (a.nombres LIKE :q OR a.apellidos LIKE :q OR CONCAT(a.apellidos, ', ', a.nombres) LIKE :q) ";
        }

        $stmt = $conexion->prepare("
            SELECT t.*
            FROM (
                SELECT
                    a.id_alumno,
                    a.nombres,
                    a.apellidos,
                    c.id_curso AS id_curso,
                    c.nombre AS curso,
                    AVG(ea.promedio_final) AS promedio_anual,
                    COUNT(ea.id) AS evaluaciones
                FROM evaluaciones_alumnos ea
                INNER JOIN alumnos a ON a.id_alumno = ea.id_alumno
                INNER JOIN cursos c ON c.id_curso = ea.id_curso
                WHERE ea.anio = :anio
                  AND a.estado = 1
                  {$whereCursosFallback}
                  {$whereBusquedaFallback}
                GROUP BY a.id_alumno, a.nombres, a.apellidos, c.id_curso, c.nombre
            ) t
            ORDER BY (t.promedio_anual IS NULL) ASC, t.promedio_anual {$order}, t.apellidos ASC, t.nombres ASC
            LIMIT 2000
        ");
        $stmt->execute($paramsFallback);
        $reporte_anual['filas'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    $paramsResumen = ['anio' => $anio_reporte_anual];
    if ($anio_lectivo_id_reporte_anual && $usarMatriculasReporteAnual) {
        $paramsResumen['id_anio_lectivo'] = (int)$anio_lectivo_id_reporte_anual;
    }
    $whereCursosResumen = $buildCursoFilter($reporte_anual['curso_id'], $cursos_permitidos, 'ea.id_curso', $paramsResumen);
    if ($anio_lectivo_id_reporte_anual && $usarMatriculasReporteAnual) {
        $stmt = $conexion->prepare("
            SELECT
                AVG(ea.promedio_final) AS promedio_general,
                COUNT(DISTINCT ea.id_alumno) AS estudiantes_evaluados,
                COUNT(*) AS evaluaciones_total
            FROM evaluaciones_alumnos ea
            INNER JOIN matriculas m
                ON m.id_alumno = ea.id_alumno
               AND m.id_curso = ea.id_curso
               AND m.id_anio_lectivo = :id_anio_lectivo
            INNER JOIN alumnos a ON a.id_alumno = ea.id_alumno
            WHERE ea.anio = :anio
              AND a.estado = 1
              {$whereCursosResumen}
        ");
    } else {
        $stmt = $conexion->prepare("
            SELECT
                AVG(ea.promedio_final) AS promedio_general,
                COUNT(DISTINCT ea.id_alumno) AS estudiantes_evaluados,
                COUNT(*) AS evaluaciones_total
            FROM evaluaciones_alumnos ea
            INNER JOIN alumnos a ON a.id_alumno = ea.id_alumno
            WHERE ea.anio = :anio
              AND a.estado = 1
              {$whereCursosResumen}
        ");
    }
    $stmt->execute($paramsResumen);
    $resumen = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
    $reporte_anual['resumen'] = [
        'promedio_general' => $resumen['promedio_general'] !== null ? (float)$resumen['promedio_general'] : null,
        'estudiantes_evaluados' => (int)($resumen['estudiantes_evaluados'] ?? 0),
        'evaluaciones_total' => (int)($resumen['evaluaciones_total'] ?? 0),
    ];

    if ($reporte_anual['curso_id']) {
        $cursoNombre = '';
        foreach ($cursos as $c) {
            if ((int)($c['id_curso'] ?? 0) === (int)$reporte_anual['curso_id']) {
                $cursoNombre = (string)($c['nombre'] ?? '');
                break;
            }
        }

        $paramsDetalle = [
            'anio' => (int)$anio_reporte_anual,
            'curso_id' => (int)$reporte_anual['curso_id'],
        ];
        $whereDetalleCursoEval = $buildCursoFilter((int)$reporte_anual['curso_id'], $cursos_permitidos, 'ea.id_curso', $paramsDetalle);

        $asignaturas = [];
        try {
            $stmt = $conexion->prepare("
                SELECT DISTINCT asig.id_asignatura, asig.nombre
                FROM evaluaciones_alumnos ea
                INNER JOIN asignaturas asig ON asig.id_asignatura = ea.id_asignatura
                INNER JOIN alumnos a ON a.id_alumno = ea.id_alumno
                WHERE ea.anio = :anio
                  AND a.estado = 1
                  AND ea.id_asignatura IS NOT NULL
                  {$whereDetalleCursoEval}
                ORDER BY asig.nombre ASC
            ");
            $stmt->execute($paramsDetalle);
            $asignaturas = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
            $asignaturas = [];
        }

        $estudiantes = [];
        if ($anio_lectivo_id_reporte_anual && $usarMatriculasReporteAnual && dbTableExists($conexion, 'matriculas')) {
            try {
                $stmt = $conexion->prepare("
                    SELECT DISTINCT a.id_alumno, a.nombres, a.apellidos
                    FROM matriculas m
                    INNER JOIN alumnos a ON a.id_alumno = m.id_alumno
                    WHERE m.id_anio_lectivo = :id_anio_lectivo
                      AND m.id_curso = :curso_id
                      AND a.estado = 1
                    ORDER BY a.apellidos ASC, a.nombres ASC
                    LIMIT 2000
                ");
                $stmt->execute([
                    'id_anio_lectivo' => (int)$anio_lectivo_id_reporte_anual,
                    'curso_id' => (int)$reporte_anual['curso_id'],
                ]);
                $estudiantes = $stmt->fetchAll(PDO::FETCH_ASSOC);
            } catch (Throwable $e) {
                $estudiantes = [];
            }
        } else {
            try {
                $stmt = $conexion->prepare("
                    SELECT DISTINCT a.id_alumno, a.nombres, a.apellidos
                    FROM evaluaciones_alumnos ea
                    INNER JOIN alumnos a ON a.id_alumno = ea.id_alumno
                    WHERE ea.anio = :anio
                      AND a.estado = 1
                      {$whereDetalleCursoEval}
                    ORDER BY a.apellidos ASC, a.nombres ASC
                    LIMIT 2000
                ");
                $stmt->execute($paramsDetalle);
                $estudiantes = $stmt->fetchAll(PDO::FETCH_ASSOC);
            } catch (Throwable $e) {
                $estudiantes = [];
            }
        }

        $promedios = [];
        $promedioAlumno = [];
        $resumenCurso = ['promedio' => null, 'evaluaciones' => 0, 'estudiantes' => 0];

        try {
            $stmt = $conexion->prepare("
                SELECT
                    AVG(ea.promedio_final) AS promedio,
                    COUNT(*) AS evaluaciones,
                    COUNT(DISTINCT ea.id_alumno) AS estudiantes
                FROM evaluaciones_alumnos ea
                INNER JOIN alumnos a ON a.id_alumno = ea.id_alumno
                WHERE ea.anio = :anio
                  AND a.estado = 1
                  AND ea.promedio_final IS NOT NULL
                  {$whereDetalleCursoEval}
            ");
            $stmt->execute($paramsDetalle);
            $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
            $resumenCurso = [
                'promedio' => $row['promedio'] !== null ? (float)$row['promedio'] : null,
                'evaluaciones' => (int)($row['evaluaciones'] ?? 0),
                'estudiantes' => (int)($row['estudiantes'] ?? 0),
            ];
        } catch (Throwable $e) {
            $resumenCurso = ['promedio' => null, 'evaluaciones' => 0, 'estudiantes' => 0];
        }

        try {
            $stmt = $conexion->prepare("
                SELECT
                    ea.id_alumno,
                    ea.id_asignatura,
                    AVG(ea.promedio_final) AS promedio
                FROM evaluaciones_alumnos ea
                INNER JOIN alumnos a ON a.id_alumno = ea.id_alumno
                WHERE ea.anio = :anio
                  AND a.estado = 1
                  AND ea.promedio_final IS NOT NULL
                  AND ea.id_asignatura IS NOT NULL
                  {$whereDetalleCursoEval}
                GROUP BY ea.id_alumno, ea.id_asignatura
            ");
            $stmt->execute($paramsDetalle);
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $aid = (int)($r['id_alumno'] ?? 0);
                $sid = (int)($r['id_asignatura'] ?? 0);
                if ($aid <= 0 || $sid <= 0) continue;
                $promedios[$aid][$sid] = $r['promedio'] !== null ? (float)$r['promedio'] : null;
            }
        } catch (Throwable $e) {
            $promedios = [];
        }

        try {
            $stmt = $conexion->prepare("
                SELECT ea.id_alumno, AVG(ea.promedio_final) AS promedio
                FROM evaluaciones_alumnos ea
                INNER JOIN alumnos a ON a.id_alumno = ea.id_alumno
                WHERE ea.anio = :anio
                  AND a.estado = 1
                  AND ea.promedio_final IS NOT NULL
                  {$whereDetalleCursoEval}
                GROUP BY ea.id_alumno
            ");
            $stmt->execute($paramsDetalle);
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $aid = (int)($r['id_alumno'] ?? 0);
                if ($aid <= 0) continue;
                $promedioAlumno[$aid] = $r['promedio'] !== null ? (float)$r['promedio'] : null;
            }
        } catch (Throwable $e) {
            $promedioAlumno = [];
        }

        $reporte_anual_detalle_curso = [
            'curso_id' => (int)$reporte_anual['curso_id'],
            'curso_nombre' => $cursoNombre,
            'resumen' => $resumenCurso,
            'asignaturas' => $asignaturas,
            'estudiantes' => $estudiantes,
            'promedios' => $promedios,
            'promedio_alumno' => $promedioAlumno,
        ];
    }
}

$estudiante = [
    'id_alumno' => null,
    'anio' => null,
    'info' => null,
    'evaluaciones' => [],
    'serie_mensual' => array_fill(1, 12, null),
    'curso_serie_mensual' => array_fill(1, 12, null),
    'promedio_anual' => null,
    'curso_promedio_anual' => null,
    'evaluaciones_total' => 0,
];

if ($vista === 'estudiante') {
    $estudiante['id_alumno'] = filter_input(INPUT_GET, 'alumno_id', FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 1]
    ]) ?: null;
    $estudiante['anio'] = filter_input(INPUT_GET, 'anio', FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 2000, 'max_range' => 2100]
    ]) ?: $anio_activo;

    if ($estudiante['id_alumno']) {
        $paramsInfo = ['id_alumno' => $estudiante['id_alumno']];
        $anio_lectivo_id_estudiante = act_ensure_anio_lectivo_id_reportes($conexion, (int)$estudiante['anio']);
        if (!$anio_lectivo_id_estudiante && (int)$estudiante['anio'] === (int)$anio_activo) {
            $anio_lectivo_id_estudiante = $anio_lectivo_id_activo;
        }
        $hasMatriculas = dbTableExists($conexion, 'matriculas');
        if ($anio_lectivo_id_estudiante && $hasMatriculas) {
            $paramsInfo['id_anio_lectivo'] = (int)$anio_lectivo_id_estudiante;
        }

        $wherePermiso = '';
        $campoPermiso = ($anio_lectivo_id_estudiante && $hasMatriculas) ? 'm.id_curso' : 'a.id_curso';
        if ($rol_usuario === 3 && !empty($cursos_permitidos)) {
            $placeholders = [];
            foreach ($cursos_permitidos as $i => $id) {
                $k = "c{$i}";
                $placeholders[] = ":{$k}";
                $paramsInfo[$k] = (int)$id;
            }
            $wherePermiso = " AND {$campoPermiso} IN (" . implode(',', $placeholders) . ") ";
        }

        if ($anio_lectivo_id_estudiante && $hasMatriculas) {
            $stmt = $conexion->prepare("
                SELECT a.id_alumno, a.nombres, a.apellidos, a.rut, c.id_curso, c.nombre AS curso
                FROM matriculas m
                INNER JOIN alumnos a ON a.id_alumno = m.id_alumno
                INNER JOIN cursos c ON c.id_curso = m.id_curso
                WHERE m.id_alumno = :id_alumno
                  AND m.id_anio_lectivo = :id_anio_lectivo
                  AND a.estado = 1
                  {$wherePermiso}
                LIMIT 1
            ");
        } else {
            $paramsEvalInfo = $paramsInfo;
            $paramsEvalInfo['anio'] = (int)$estudiante['anio'];
            $wherePermisoEval = '';
            if ($rol_usuario === 3 && !empty($cursos_permitidos)) {
                $placeholders = [];
                foreach ($cursos_permitidos as $i => $id) {
                    $k = "ec{$i}";
                    $placeholders[] = ":{$k}";
                    $paramsEvalInfo[$k] = (int)$id;
                }
                $wherePermisoEval = " AND ea.id_curso IN (" . implode(',', $placeholders) . ") ";
            }

            $stmt = $conexion->prepare("
                SELECT a.id_alumno, a.nombres, a.apellidos, a.rut, c.id_curso, c.nombre AS curso
                FROM alumnos a
                INNER JOIN evaluaciones_alumnos ea
                    ON ea.id_alumno = a.id_alumno
                   AND ea.anio = :anio
                INNER JOIN cursos c
                    ON c.id_curso = ea.id_curso
                WHERE a.id_alumno = :id_alumno
                  AND a.estado = 1
                  {$wherePermisoEval}
                GROUP BY a.id_alumno, a.nombres, a.apellidos, a.rut, c.id_curso, c.nombre
                ORDER BY COUNT(*) DESC
                LIMIT 1
            ");

            $stmt->execute($paramsEvalInfo);
            $estudiante['info'] = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
            if (!$estudiante['info']) {
                $stmt = $conexion->prepare("
                    SELECT a.id_alumno, a.nombres, a.apellidos, a.rut, c.id_curso, c.nombre AS curso
                    FROM alumnos a
                    INNER JOIN cursos c ON c.id_curso = a.id_curso
                    WHERE a.id_alumno = :id_alumno
                      AND a.estado = 1
                      {$wherePermiso}
                    LIMIT 1
                ");
            } else {
                $stmt = null;
            }
        }
        if ($stmt) {
            $stmt->execute($paramsInfo);
            $estudiante['info'] = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
        }

        if (!$estudiante['info'] && $anio_lectivo_id_estudiante && $hasMatriculas) {
            $paramsEvalInfo = [
                'id_alumno' => (int)$estudiante['id_alumno'],
                'anio' => (int)$estudiante['anio'],
            ];
            $wherePermisoEval = '';
            if ($rol_usuario === 3 && !empty($cursos_permitidos)) {
                $placeholders = [];
                foreach ($cursos_permitidos as $i => $id) {
                    $k = "ec{$i}";
                    $placeholders[] = ":{$k}";
                    $paramsEvalInfo[$k] = (int)$id;
                }
                $wherePermisoEval = " AND ea.id_curso IN (" . implode(',', $placeholders) . ") ";
            }

            $stmtEval = $conexion->prepare("
                SELECT a.id_alumno, a.nombres, a.apellidos, a.rut, c.id_curso, c.nombre AS curso
                FROM alumnos a
                INNER JOIN evaluaciones_alumnos ea
                    ON ea.id_alumno = a.id_alumno
                   AND ea.anio = :anio
                INNER JOIN cursos c
                    ON c.id_curso = ea.id_curso
                WHERE a.id_alumno = :id_alumno
                  AND a.estado = 1
                  {$wherePermisoEval}
                GROUP BY a.id_alumno, a.nombres, a.apellidos, a.rut, c.id_curso, c.nombre
                ORDER BY COUNT(*) DESC
                LIMIT 1
            ");
            $stmtEval->execute($paramsEvalInfo);
            $estudiante['info'] = $stmtEval->fetch(PDO::FETCH_ASSOC) ?: null;
        }

        if ($estudiante['info']) {
            $paramsEval = [
                'id_alumno' => $estudiante['id_alumno'],
                'anio' => $estudiante['anio'],
            ];

            $stmt = $conexion->prepare("
                SELECT
                    ea.id,
                    CAST(ea.mes AS UNSIGNED) AS mes_num,
                    ea.mes,
                    ea.promedio_final,
                    ea.fecha_evaluacion,
                    asig.nombre AS asignatura,
                    c.nombre AS curso
                FROM evaluaciones_alumnos ea
                INNER JOIN asignaturas asig ON asig.id_asignatura = ea.id_asignatura
                INNER JOIN cursos c ON c.id_curso = ea.id_curso
                INNER JOIN alumnos a ON a.id_alumno = ea.id_alumno
                WHERE ea.id_alumno = :id_alumno
                  AND ea.anio = :anio
                  AND a.estado = 1
                ORDER BY mes_num ASC, asig.nombre ASC, ea.fecha_evaluacion ASC
            ");
            $stmt->execute($paramsEval);
            $estudiante['evaluaciones'] = $stmt->fetchAll(PDO::FETCH_ASSOC);

            $stmt = $conexion->prepare("
                SELECT
                    AVG(ea.promedio_final) AS promedio_anual,
                    COUNT(*) AS evaluaciones_total
                FROM evaluaciones_alumnos ea
                INNER JOIN alumnos a ON a.id_alumno = ea.id_alumno
                WHERE ea.id_alumno = :id_alumno
                  AND ea.anio = :anio
                  AND a.estado = 1
            ");
            $stmt->execute($paramsEval);
            $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
            $estudiante['promedio_anual'] = $row['promedio_anual'] !== null ? (float)$row['promedio_anual'] : null;
            $estudiante['evaluaciones_total'] = (int)($row['evaluaciones_total'] ?? 0);

            $stmt = $conexion->prepare("
                SELECT CAST(ea.mes AS UNSIGNED) AS mes_num, AVG(ea.promedio_final) AS promedio
                FROM evaluaciones_alumnos ea
                INNER JOIN alumnos a ON a.id_alumno = ea.id_alumno
                WHERE ea.id_alumno = :id_alumno
                  AND ea.anio = :anio
                  AND a.estado = 1
                  AND ea.promedio_final IS NOT NULL
                GROUP BY mes_num
                ORDER BY mes_num
            ");
            $stmt->execute($paramsEval);
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $m = (int)($row['mes_num'] ?? 0);
                if ($m >= 1 && $m <= 12) {
                    $estudiante['serie_mensual'][$m] = (float)$row['promedio'];
                }
            }

            $cursoIdEstudiante = $estudiante['info']['id_curso'] !== null ? (int)$estudiante['info']['id_curso'] : null;
            if ($cursoIdEstudiante && ($rol_usuario !== 3 || in_array((int)$cursoIdEstudiante, $cursos_permitidos, true))) {
                $paramsCurso = [
                    'anio' => (int)$estudiante['anio'],
                    'curso_id' => (int)$cursoIdEstudiante,
                ];
                if ($anio_lectivo_id_estudiante && $hasMatriculas) {
                    $paramsCurso['id_anio_lectivo'] = (int)$anio_lectivo_id_estudiante;
                }

                if ($anio_lectivo_id_estudiante && $hasMatriculas) {
                    $stmt = $conexion->prepare("
                        SELECT AVG(ea.promedio_final) AS promedio
                        FROM evaluaciones_alumnos ea
                        INNER JOIN matriculas m
                            ON m.id_alumno = ea.id_alumno
                           AND m.id_curso = ea.id_curso
                           AND m.id_anio_lectivo = :id_anio_lectivo
                        INNER JOIN alumnos a ON a.id_alumno = ea.id_alumno
                        WHERE ea.anio = :anio
                          AND ea.id_curso = :curso_id
                          AND a.estado = 1
                          AND ea.promedio_final IS NOT NULL
                    ");
                } else {
                    $stmt = $conexion->prepare("
                        SELECT AVG(ea.promedio_final) AS promedio
                        FROM evaluaciones_alumnos ea
                        INNER JOIN alumnos a ON a.id_alumno = ea.id_alumno
                        WHERE ea.anio = :anio
                          AND ea.id_curso = :curso_id
                          AND a.estado = 1
                          AND ea.promedio_final IS NOT NULL
                    ");
                }
                $stmt->execute($paramsCurso);
                $promCurso = $stmt->fetchColumn();
                $estudiante['curso_promedio_anual'] = $promCurso !== null ? (float)$promCurso : null;

                if ($anio_lectivo_id_estudiante && $hasMatriculas) {
                    $stmt = $conexion->prepare("
                        SELECT CAST(ea.mes AS UNSIGNED) AS mes_num, AVG(ea.promedio_final) AS promedio
                        FROM evaluaciones_alumnos ea
                        INNER JOIN matriculas m
                            ON m.id_alumno = ea.id_alumno
                           AND m.id_curso = ea.id_curso
                           AND m.id_anio_lectivo = :id_anio_lectivo
                        INNER JOIN alumnos a ON a.id_alumno = ea.id_alumno
                        WHERE ea.anio = :anio
                          AND ea.id_curso = :curso_id
                          AND a.estado = 1
                          AND ea.promedio_final IS NOT NULL
                        GROUP BY mes_num
                        ORDER BY mes_num
                    ");
                } else {
                    $stmt = $conexion->prepare("
                        SELECT CAST(ea.mes AS UNSIGNED) AS mes_num, AVG(ea.promedio_final) AS promedio
                        FROM evaluaciones_alumnos ea
                        INNER JOIN alumnos a ON a.id_alumno = ea.id_alumno
                        WHERE ea.anio = :anio
                          AND ea.id_curso = :curso_id
                          AND a.estado = 1
                          AND ea.promedio_final IS NOT NULL
                        GROUP BY mes_num
                        ORDER BY mes_num
                    ");
                }
                $stmt->execute($paramsCurso);
                foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                    $m = (int)($row['mes_num'] ?? 0);
                    if ($m >= 1 && $m <= 12) {
                        $estudiante['curso_serie_mensual'][$m] = $row['promedio'] !== null ? (float)$row['promedio'] : null;
                    }
                }
            }
        }
    }
}

$comparativas = [
    'anio_a' => null,
    'anio_b' => null,
    'kpi_a' => ['promedio' => null, 'estudiantes' => 0, 'evaluaciones' => 0],
    'kpi_b' => ['promedio' => null, 'estudiantes' => 0, 'evaluaciones' => 0],
    'serie_a' => array_fill(1, 12, null),
    'serie_b' => array_fill(1, 12, null),
    'curso_a' => null,
    'curso_b' => null,
    'kpi_general_anio' => ['promedio' => null, 'estudiantes' => 0, 'evaluaciones' => 0],
    'kpi_curso_a' => ['promedio' => null, 'estudiantes' => 0, 'evaluaciones' => 0],
    'kpi_curso_b' => ['promedio' => null, 'estudiantes' => 0, 'evaluaciones' => 0],
];
$cursos_comparativa_a = [];
$cursos_comparativa_b = [];
$comparativas_nombre_curso_a = null;
$comparativas_nombre_curso_b = null;

if ($vista === 'comparativas') {
    $anio_a = filter_input(INPUT_GET, 'anio_a', FILTER_VALIDATE_INT, ['options' => ['min_range' => 2000, 'max_range' => 2100]]) ?: (int)$anio_dashboard - 1;
    $anio_b = filter_input(INPUT_GET, 'anio_b', FILTER_VALIDATE_INT, ['options' => ['min_range' => 2000, 'max_range' => 2100]]) ?: (int)$anio_dashboard;
    $comparativas['anio_a'] = (int)$anio_a;
    $comparativas['anio_b'] = (int)$anio_b;

    $hasMatriculasTable = dbTableExists($conexion, 'matriculas');

    $matriculasCountCache = [];
    $shouldUseMatriculas = static function (?int $anioLectivoId, ?int $cursoId) use ($conexion, $hasMatriculasTable, &$matriculasCountCache): bool {
        if (!$anioLectivoId || !$hasMatriculasTable) return false;
        $key = (string)$anioLectivoId . ':' . (string)($cursoId ?: 0);
        if (array_key_exists($key, $matriculasCountCache)) {
            return (bool)$matriculasCountCache[$key];
        }
        $sql = "SELECT COUNT(*) FROM matriculas WHERE id_anio_lectivo = :id";
        $params = ['id' => (int)$anioLectivoId];
        if ($cursoId) {
            $sql .= " AND id_curso = :curso_id";
            $params['curso_id'] = (int)$cursoId;
        }
        try {
            $st = $conexion->prepare($sql);
            $st->execute($params);
            $count = (int)$st->fetchColumn();
        } catch (Throwable $e) {
            $count = 0;
        }
        $matriculasCountCache[$key] = $count > 0;
        return $count > 0;
    };

    $buildWhereCursosComparativa = static function (?int $cursoId, ?array $cursosPermitidos, string $aliasCampo, array &$params): string {
        if ($cursoId) {
            $params['curso_id'] = (int)$cursoId;
            return " AND {$aliasCampo} = :curso_id ";
        }
        if (is_array($cursosPermitidos)) {
            if (empty($cursosPermitidos)) {
                return " AND 1=0 ";
            }
            $placeholders = [];
            foreach (array_values($cursosPermitidos) as $i => $id) {
                $key = "curso_perm_{$i}";
                $placeholders[] = ":{$key}";
                $params[$key] = (int)$id;
            }
            return " AND {$aliasCampo} IN (" . implode(',', $placeholders) . ") ";
        }
        return "";
    };

    $getCursosProfesorPermitidos = static function (?int $anioLectivoId) use ($conexion, $rol_usuario, $id_profesor, $hasPcaAnio, $obtenerCursosProfesorPca): ?array {
        if ((int)$rol_usuario !== 3) return null;
        if (!$id_profesor) return [];
        return $obtenerCursosProfesorPca($conexion, (int)$id_profesor, $hasPcaAnio, $anioLectivoId);
    };

    $getCursosAnio = static function (int $anio, ?int $anioLectivoId, ?array $cursosPermitidos) use ($conexion, $hasMatriculasTable, $shouldUseMatriculas): array {
        if ($shouldUseMatriculas($anioLectivoId, null)) {
            $stmt = $conexion->prepare("
                SELECT DISTINCT c.id_curso, c.nombre
                FROM cursos c
                INNER JOIN matriculas m ON m.id_curso = c.id_curso
                WHERE m.id_anio_lectivo = :id_anio_lectivo
                ORDER BY c.nombre
            ");
            $stmt->execute(['id_anio_lectivo' => (int)$anioLectivoId]);
            $cursos = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } else {
            $stmt = $conexion->prepare("
                SELECT DISTINCT c.id_curso, c.nombre
                FROM cursos c
                INNER JOIN evaluaciones_alumnos ea ON ea.id_curso = c.id_curso
                WHERE ea.anio = :anio
                ORDER BY c.nombre
            ");
            $stmt->execute(['anio' => (int)$anio]);
            $cursos = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        }
        if (is_array($cursosPermitidos)) {
            $allowed = array_fill_keys(array_map('intval', $cursosPermitidos), true);
            $cursos = array_values(array_filter($cursos, static function ($c) use ($allowed) { return isset($allowed[(int)$c['id_curso']]); }));
        }
        return $cursos;
    };

    $getKpis = static function (int $anio, ?int $anioLectivoId, ?int $cursoId, ?array $cursosPermitidos) use ($conexion, $hasMatriculasTable, $shouldUseMatriculas, $buildWhereCursosComparativa): array {
        $params = ['anio' => (int)$anio];
        $whereCursos = $buildWhereCursosComparativa($cursoId, $cursosPermitidos, 'ea.id_curso', $params);
        $usarMatriculas = $shouldUseMatriculas($anioLectivoId, $cursoId);

        if ($usarMatriculas) {
            $params['id_anio_lectivo'] = (int)$anioLectivoId;
            $stmt = $conexion->prepare("
                SELECT AVG(ea.promedio_final) AS promedio
                FROM evaluaciones_alumnos ea
                INNER JOIN matriculas m
                    ON m.id_alumno = ea.id_alumno
                   AND m.id_curso = ea.id_curso
                   AND m.id_anio_lectivo = :id_anio_lectivo
                INNER JOIN alumnos a ON a.id_alumno = ea.id_alumno
                WHERE ea.anio = :anio
                  AND a.estado = 1
                  AND ea.promedio_final IS NOT NULL
                  {$whereCursos}
            ");
        } else {
            $stmt = $conexion->prepare("
                SELECT AVG(ea.promedio_final) AS promedio
                FROM evaluaciones_alumnos ea
                INNER JOIN alumnos a ON a.id_alumno = ea.id_alumno
                WHERE ea.anio = :anio
                  AND a.estado = 1
                  AND ea.promedio_final IS NOT NULL
                  {$whereCursos}
            ");
        }
        $stmt->execute($params);
        $prom = $stmt->fetchColumn();
        $prom = $prom !== null ? (float)$prom : null;

        if ($usarMatriculas) {
            $stmt = $conexion->prepare("
                SELECT COUNT(DISTINCT ea.id_alumno) AS total
                FROM evaluaciones_alumnos ea
                INNER JOIN matriculas m
                    ON m.id_alumno = ea.id_alumno
                   AND m.id_curso = ea.id_curso
                   AND m.id_anio_lectivo = :id_anio_lectivo
                INNER JOIN alumnos a ON a.id_alumno = ea.id_alumno
                WHERE ea.anio = :anio
                  AND a.estado = 1
                  {$whereCursos}
            ");
        } else {
            $stmt = $conexion->prepare("
                SELECT COUNT(DISTINCT ea.id_alumno) AS total
                FROM evaluaciones_alumnos ea
                INNER JOIN alumnos a ON a.id_alumno = ea.id_alumno
                WHERE ea.anio = :anio
                  AND a.estado = 1
                  {$whereCursos}
            ");
        }
        $stmt->execute($params);
        $est = (int)$stmt->fetchColumn();

        if ($usarMatriculas) {
            $stmt = $conexion->prepare("
                SELECT COUNT(*) AS total
                FROM evaluaciones_alumnos ea
                INNER JOIN matriculas m
                    ON m.id_alumno = ea.id_alumno
                   AND m.id_curso = ea.id_curso
                   AND m.id_anio_lectivo = :id_anio_lectivo
                INNER JOIN alumnos a ON a.id_alumno = ea.id_alumno
                WHERE ea.anio = :anio
                  AND a.estado = 1
                  AND ea.promedio_final IS NOT NULL
                  {$whereCursos}
            ");
        } else {
            $stmt = $conexion->prepare("
                SELECT COUNT(*) AS total
                FROM evaluaciones_alumnos ea
                INNER JOIN alumnos a ON a.id_alumno = ea.id_alumno
                WHERE ea.anio = :anio
                  AND a.estado = 1
                  AND ea.promedio_final IS NOT NULL
                  {$whereCursos}
            ");
        }
        $stmt->execute($params);
        $eval = (int)$stmt->fetchColumn();

        return ['promedio' => $prom, 'estudiantes' => $est, 'evaluaciones' => $eval];
    };

    $mesNumSql = "CASE
        WHEN CAST(ea.mes AS UNSIGNED) BETWEEN 1 AND 12 THEN CAST(ea.mes AS UNSIGNED)
        WHEN LOWER(ea.mes) = 'enero' THEN 1
        WHEN LOWER(ea.mes) = 'febrero' THEN 2
        WHEN LOWER(ea.mes) = 'marzo' THEN 3
        WHEN LOWER(ea.mes) = 'abril' THEN 4
        WHEN LOWER(ea.mes) = 'mayo' THEN 5
        WHEN LOWER(ea.mes) = 'junio' THEN 6
        WHEN LOWER(ea.mes) = 'julio' THEN 7
        WHEN LOWER(ea.mes) = 'agosto' THEN 8
        WHEN LOWER(ea.mes) = 'septiembre' THEN 9
        WHEN LOWER(ea.mes) = 'octubre' THEN 10
        WHEN LOWER(ea.mes) = 'noviembre' THEN 11
        WHEN LOWER(ea.mes) = 'diciembre' THEN 12
        ELSE NULL
    END";

    $getSerieMensual = static function (int $anio, ?int $anioLectivoId, ?int $cursoId, ?array $cursosPermitidos) use ($conexion, $hasMatriculasTable, $shouldUseMatriculas, $buildWhereCursosComparativa, $mesNumSql): array {
        $serie = array_fill(1, 12, null);
        $params = ['anio' => (int)$anio];
        $whereCursos = $buildWhereCursosComparativa($cursoId, $cursosPermitidos, 'ea.id_curso', $params);
        $usarMatriculas = $shouldUseMatriculas($anioLectivoId, $cursoId);
        if ($usarMatriculas) {
            $params['id_anio_lectivo'] = (int)$anioLectivoId;
            $stmt = $conexion->prepare("
                SELECT {$mesNumSql} AS mes_num, AVG(ea.promedio_final) AS promedio
                FROM evaluaciones_alumnos ea
                INNER JOIN matriculas m
                    ON m.id_alumno = ea.id_alumno
                   AND m.id_curso = ea.id_curso
                   AND m.id_anio_lectivo = :id_anio_lectivo
                INNER JOIN alumnos a ON a.id_alumno = ea.id_alumno
                WHERE ea.anio = :anio
                  AND a.estado = 1
                  AND ea.promedio_final IS NOT NULL
                  {$whereCursos}
                GROUP BY mes_num
                ORDER BY mes_num
            ");
        } else {
            $stmt = $conexion->prepare("
                SELECT {$mesNumSql} AS mes_num, AVG(ea.promedio_final) AS promedio
                FROM evaluaciones_alumnos ea
                INNER JOIN alumnos a ON a.id_alumno = ea.id_alumno
                WHERE ea.anio = :anio
                  AND a.estado = 1
                  AND ea.promedio_final IS NOT NULL
                  {$whereCursos}
                GROUP BY mes_num
                ORDER BY mes_num
            ");
        }
        $stmt->execute($params);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $m = (int)($row['mes_num'] ?? 0);
            if ($m >= 1 && $m <= 12) {
                $serie[$m] = $row['promedio'] !== null ? (float)$row['promedio'] : null;
            }
        }
        return $serie;
    };

    $anio_lectivo_id_a = act_ensure_anio_lectivo_id_reportes($conexion, (int)$anio_a);
    if (!$anio_lectivo_id_a && (int)$anio_a === (int)$anio_activo) $anio_lectivo_id_a = $anio_lectivo_id_activo;
    $anio_lectivo_id_b = act_ensure_anio_lectivo_id_reportes($conexion, (int)$anio_b);
    if (!$anio_lectivo_id_b && (int)$anio_b === (int)$anio_activo) $anio_lectivo_id_b = $anio_lectivo_id_activo;

    $cursos_permitidos_a = $getCursosProfesorPermitidos($anio_lectivo_id_a ? (int)$anio_lectivo_id_a : null);
    $cursos_permitidos_b = $getCursosProfesorPermitidos($anio_lectivo_id_b ? (int)$anio_lectivo_id_b : null);

    $cursos_comparativa_a = $getCursosAnio((int)$anio_a, $anio_lectivo_id_a ? (int)$anio_lectivo_id_a : null, $cursos_permitidos_a);
    $cursos_comparativa_b = $getCursosAnio((int)$anio_b, $anio_lectivo_id_b ? (int)$anio_lectivo_id_b : null, $cursos_permitidos_b);

    $curso_a = filter_input(INPUT_GET, 'curso_a', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: null;
    $curso_b = filter_input(INPUT_GET, 'curso_b', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: null;
    if ($curso_a) {
        $validA = array_fill_keys(array_map('intval', array_column($cursos_comparativa_a, 'id_curso')), true);
        if (!isset($validA[(int)$curso_a])) $curso_a = null;
    }
    if ($curso_b) {
        $validB = array_fill_keys(array_map('intval', array_column($cursos_comparativa_b, 'id_curso')), true);
        if (!isset($validB[(int)$curso_b])) $curso_b = null;
    }
    $comparativas['curso_a'] = $curso_a ? (int)$curso_a : null;
    $comparativas['curso_b'] = $curso_b ? (int)$curso_b : null;

    if ($curso_a) {
        foreach ($cursos_comparativa_a as $c) {
            if ((int)$c['id_curso'] === (int)$curso_a) {
                $comparativas_nombre_curso_a = (string)$c['nombre'];
                break;
            }
        }
    }
    if ($curso_b) {
        foreach ($cursos_comparativa_b as $c) {
            if ((int)$c['id_curso'] === (int)$curso_b) {
                $comparativas_nombre_curso_b = (string)$c['nombre'];
                break;
            }
        }
    }

    $comparativas['kpi_a'] = $getKpis((int)$anio_a, $anio_lectivo_id_a ? (int)$anio_lectivo_id_a : null, null, $cursos_permitidos_a);
    $comparativas['kpi_b'] = $getKpis((int)$anio_b, $anio_lectivo_id_b ? (int)$anio_lectivo_id_b : null, null, $cursos_permitidos_b);
    $comparativas['serie_a'] = $getSerieMensual((int)$anio_a, $anio_lectivo_id_a ? (int)$anio_lectivo_id_a : null, null, $cursos_permitidos_a);
    $comparativas['serie_b'] = $getSerieMensual((int)$anio_b, $anio_lectivo_id_b ? (int)$anio_lectivo_id_b : null, null, $cursos_permitidos_b);

    if ($curso_a) $comparativas['kpi_curso_a'] = $getKpis((int)$anio_a, $anio_lectivo_id_a ? (int)$anio_lectivo_id_a : null, (int)$curso_a, $cursos_permitidos_a);
    if ($curso_b) $comparativas['kpi_curso_b'] = $getKpis((int)$anio_b, $anio_lectivo_id_b ? (int)$anio_lectivo_id_b : null, (int)$curso_b, $cursos_permitidos_b);
}

$meses = [
    1 => 'Enero', 2 => 'Febrero', 3 => 'Marzo', 4 => 'Abril',
    5 => 'Mayo', 6 => 'Junio', 7 => 'Julio', 8 => 'Agosto',
    9 => 'Septiembre', 10 => 'Octubre', 11 => 'Noviembre', 12 => 'Diciembre'
];

if (($_GET['export'] ?? '') === 'mejora_csv') {
    $anio_csv = filter_input(INPUT_GET, 'anio', FILTER_VALIDATE_INT, ['options' => ['min_range' => 2000, 'max_range' => 2100]]) ?: (int)$anio_activo;
    $anio_lectivo_id_csv = act_ensure_anio_lectivo_id_reportes($conexion, (int)$anio_csv);
    if (!$anio_lectivo_id_csv && (int)$anio_csv === (int)$anio_activo) {
        $anio_lectivo_id_csv = $anio_lectivo_id_activo;
    }
    $curso_csv = filter_input(INPUT_GET, 'curso_id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0;
    $alumno_csv = filter_input(INPUT_GET, 'alumno_id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0;
    $asignatura_csv = filter_input(INPUT_GET, 'asignatura_id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: null;
    $tipo_csv = (string)($_GET['tipo'] ?? 'mensual');
    $periodo_csv = filter_input(INPUT_GET, 'periodo', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 12]]) ?: null;
    if ($curso_csv <= 0 || $alumno_csv <= 0) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => false, 'error' => 'Debe seleccionar curso y estudiante'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    if ($rol_usuario === 3 && isset($cursos_permitidos) && is_array($cursos_permitidos) && !in_array((int)$curso_csv, $cursos_permitidos, true)) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => false, 'error' => 'Acceso restringido'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $analisis = act_build_analisis_mejora($conexion, (int)$anio_csv, $anio_lectivo_id_csv, (int)$curso_csv, (int)$alumno_csv, $asignatura_csv, $tipo_csv, $periodo_csv);
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="analisis_mejora_' . (int)$anio_csv . '_curso_' . (int)$curso_csv . '_alumno_' . (int)$alumno_csv . '.csv"');
    $out = fopen('php://output', 'w');
        fputcsv($out, ['Indicador', 'Promedio anterior', 'Promedio actual', 'Delta', 'Promedio curso actual', 'Brecha (alumno - curso)', 'Estado', 'Tendencia negativa']);
    foreach (($analisis['indicadores'] ?? []) as $r) {
        fputcsv($out, [
            (string)($r['indicador'] ?? ''),
                $r['promedio_anterior'] !== null ? number_format((float)$r['promedio_anterior'], 1, '.', '') : '',
                $r['promedio_actual'] !== null ? number_format((float)$r['promedio_actual'], 1, '.', '') : '',
                $r['delta'] !== null ? number_format((float)$r['delta'], 1, '.', '') : '',
                $r['promedio_curso_actual'] !== null ? number_format((float)$r['promedio_curso_actual'], 1, '.', '') : '',
                $r['brecha_curso'] !== null ? number_format((float)$r['brecha_curso'], 1, '.', '') : '',
            (string)($r['estado'] ?? ''),
            !empty($r['tendencia_negativa']) ? '1' : '0',
        ]);
    }
    fclose($out);
    exit;
}

if (($_GET['export'] ?? '') === 'csv') {
    if ($vista === 'anual_2025') {
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="resumen_anual_' . (int)$anio_reporte_anual . '.csv"');
        $out = fopen('php://output', 'w');
        fputcsv($out, ['ID Alumno', 'Apellidos', 'Nombres', 'Curso', 'Promedio anual', 'Evaluaciones']);
        foreach ($reporte_anual['filas'] as $row) {
            fputcsv($out, [
                (int)($row['id_alumno'] ?? 0),
                (string)($row['apellidos'] ?? ''),
                (string)($row['nombres'] ?? ''),
                (string)($row['curso'] ?? ''),
                $row['promedio_anual'] !== null ? number_format((float)$row['promedio_anual'], 1, '.', '') : '',
                (int)($row['evaluaciones'] ?? 0),
            ]);
        }
        fclose($out);
        exit;
    }
    if ($vista === 'estudiante' && $estudiante['id_alumno'] && $estudiante['info']) {
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="estudiante_' . (int)$estudiante['id_alumno'] . '_' . (int)$estudiante['anio'] . '.csv"');
        $out = fopen('php://output', 'w');
        fputcsv($out, ['Mes', 'Asignatura', 'Nota', 'Fecha', 'Curso']);
        foreach ($estudiante['evaluaciones'] as $ev) {
            $mNum = (int)($ev['mes_num'] ?? 0);
            $mTxt = $meses[$mNum] ?? (string)($ev['mes'] ?? '');
            $nota = $ev['promedio_final'] !== null ? number_format((float)$ev['promedio_final'], 1, '.', '') : '';
            fputcsv($out, [
                (string)$mTxt,
                (string)($ev['asignatura'] ?? ''),
                $nota,
                (string)($ev['fecha_evaluacion'] ?? ''),
                (string)($ev['curso'] ?? ''),
            ]);
        }
        fclose($out);
        exit;
    }
}

include 'includes/header.php';

if (isset($_SESSION['id_rol']) && (int)$_SESSION['id_rol'] === 3) {
    include 'includes/navbar_profesor.php';
} else {
    include 'includes/navbar.php';
}
?>

<style>
    @media print {
        .no-print { display: none !important; }
        .admin-sidebar { display: none !important; }
        .hamburger-menu { display: none !important; }
        .admin-header { display: none !important; }
        .admin-main { margin-left: 0 !important; }
    }
</style>

<main class="admin-main">
    <div class="container-fluid">
        <div class="page-header no-print">
            <div class="page-block">
                <div class="row align-items-center">
                    <div class="col-md-12">
                        <div class="page-header-title">
                            <h5 class="mb-0">Reportes Actitudinales</h5>
                        </div>
                        <ul class="breadcrumb">
                            <li class="breadcrumb-item"><a href="dashboard.php"><i class="bi bi-house"></i></a></li>
                            <li class="breadcrumb-item active">Panel Analítico</li>
                        </ul>
                    </div>
                </div>
            </div>
        </div>

        <div class="card border-0 shadow-sm mb-4 no-print">
            <div class="card-body">
                <ul class="nav nav-pills flex-wrap gap-2">
                    <li class="nav-item">
                        <a class="nav-link <?php echo $vista === 'dashboard' ? 'active' : ''; ?>" href="reportes_actitudinales.php?vista=dashboard&anio=<?php echo (int)$anio_dashboard; ?>">
                            <i class="bi bi-speedometer2 me-1"></i> Dashboard
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?php echo $vista === 'anual_2025' ? 'active' : ''; ?>" href="reportes_actitudinales.php?vista=anual_2025&anio=<?php echo (int)$anio_dashboard; ?>">
                            <i class="bi bi-calendar3 me-1"></i> Resumen Anual <?php echo (int)$anio_dashboard; ?>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?php echo $vista === 'estadisticas' ? 'active' : ''; ?>" href="reportes_actitudinales.php?vista=estadisticas&anio=<?php echo (int)$anio_dashboard; ?>">
                            <i class="bi bi-bar-chart-line me-1"></i> Estadísticas
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?php echo $vista === 'comparativas' ? 'active' : ''; ?>" href="reportes_actitudinales.php?vista=comparativas&anio=<?php echo (int)$anio_dashboard; ?>">
                            <i class="bi bi-arrow-left-right me-1"></i> Comparativas
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?php echo $vista === 'estudiante' ? 'active' : ''; ?>" href="reportes_actitudinales.php?vista=estudiante&anio=<?php echo (int)$anio_dashboard; ?>">
                            <i class="bi bi-person-lines-fill me-1"></i> Informe Estudiante
                        </a>
                    </li>
                </ul>
            </div>
        </div>

        <?php if ($vista === 'dashboard'): ?>
            <div class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-4 no-print">
                <div>
                    <h4 class="mb-0 text-primary">Dashboard General Actitudinal</h4>
                    <div class="text-muted">Indicadores clave y evolución del promedio actitudinal</div>
                </div>
                <form method="GET" class="d-flex gap-2 align-items-end">
                    <input type="hidden" name="vista" value="dashboard">
                    <div>
                        <label class="form-label mb-1 small text-muted" for="anioDash">Año</label>
                        <select class="form-select form-select-sm" id="anioDash" name="anio">
                            <?php foreach ($anios_disponibles as $anio_item): ?>
                                <option value="<?php echo (int)$anio_item; ?>" <?php echo (int)$anio_item === (int)$anio_dashboard ? 'selected' : ''; ?>>
                                    <?php echo (int)$anio_item; ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="form-label mb-1 small text-muted" for="cursoDash">Curso</label>
                        <select class="form-select form-select-sm" id="cursoDash" name="curso_id">
                            <option value="">Todos</option>
                            <?php foreach ($cursos as $curso): ?>
                                <option value="<?php echo (int)$curso['id_curso']; ?>" <?php echo ((int)$curso_dashboard === (int)$curso['id_curso']) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars((string)$curso['nombre'], ENT_QUOTES, 'UTF-8'); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="d-flex gap-2">
                        <button type="submit" class="btn btn-primary btn-sm d-inline-flex align-items-center">
                            <i class="bi bi-funnel me-1"></i> Aplicar
                        </button>
                        <button type="button" class="btn btn-outline-primary btn-sm d-inline-flex align-items-center" onclick="window.location.href='reportes_actitudinales.php?vista=dashboard'">
                            <i class="bi bi-arrow-clockwise me-1"></i> Reiniciar
                        </button>
                    </div>
                </form>
            </div>

            <div class="row g-4 mb-4">
                <div class="col-xl-3 col-lg-6">
                    <div class="card border-0 shadow-sm h-100">
                        <div class="card-body">
                            <div class="d-flex align-items-center">
                                <div class="flex-shrink-0">
                                    <div class="stats-icon bg-primary bg-opacity-10 text-primary">
                                        <i class="bi bi-star-fill"></i>
                                    </div>
                                </div>
                                <div class="flex-grow-1 ms-3">
                                    <div class="text-muted small">Promedio actitudinal general</div>
                                    <div class="h3 mb-0"><?php echo $kpis['promedio_general'] !== null ? number_format($kpis['promedio_general'], 1) : '—'; ?></div>
                                    <div class="text-muted small">Año <?php echo (int)$anio_dashboard; ?></div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-xl-3 col-lg-6">
                    <div class="card border-0 shadow-sm h-100">
                        <div class="card-body">
                            <div class="d-flex align-items-center">
                                <div class="flex-shrink-0">
                                    <div class="stats-icon bg-success bg-opacity-10 text-success">
                                        <i class="bi bi-people"></i>
                                    </div>
                                </div>
                                <div class="flex-grow-1 ms-3">
                                    <div class="text-muted small">Estudiantes evaluados</div>
                                    <div class="h3 mb-0"><?php echo (int)$kpis['estudiantes_evaluados']; ?></div>
                                    <div class="text-muted small"><?php echo $curso_dashboard ? 'Curso seleccionado' : 'Total'; ?></div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-xl-3 col-lg-6">
                    <div class="card border-0 shadow-sm h-100">
                        <div class="card-body">
                            <div class="d-flex align-items-center">
                                <div class="flex-shrink-0">
                                    <div class="stats-icon bg-info bg-opacity-10 text-info">
                                        <i class="bi bi-trophy"></i>
                                    </div>
                                </div>
                                <div class="flex-grow-1 ms-3">
                                    <div class="text-muted small">Curso con mejor promedio</div>
                                    <div class="h5 mb-0"><?php echo $kpis['curso_mejor_nombre'] ? htmlspecialchars($kpis['curso_mejor_nombre'], ENT_QUOTES, 'UTF-8') : '—'; ?></div>
                                    <div class="text-muted small"><?php echo $kpis['curso_mejor_promedio'] !== null ? number_format($kpis['curso_mejor_promedio'], 1) : ''; ?></div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-xl-3 col-lg-6">
                    <div class="card border-0 shadow-sm h-100">
                        <div class="card-body">
                            <div class="d-flex align-items-center">
                                <div class="flex-shrink-0">
                                    <div class="stats-icon bg-danger bg-opacity-10 text-danger">
                                        <i class="bi bi-graph-down-arrow"></i>
                                    </div>
                                </div>
                                <div class="flex-grow-1 ms-3">
                                    <div class="text-muted small">Curso con promedio más bajo</div>
                                    <div class="h5 mb-0"><?php echo $kpis['curso_peor_nombre'] ? htmlspecialchars($kpis['curso_peor_nombre'], ENT_QUOTES, 'UTF-8') : '—'; ?></div>
                                    <div class="text-muted small"><?php echo $kpis['curso_peor_promedio'] !== null ? number_format($kpis['curso_peor_promedio'], 1) : ''; ?></div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="row g-4 mb-4">
                <div class="col-lg-7">
                    <div class="card border-0 shadow-sm h-100">
                        <div class="card-header bg-white border-0 d-flex justify-content-between align-items-center">
                            <div class="fw-semibold">Evolución mensual del promedio</div>
                            <div class="text-muted small">Promedio actitudinal (<?php echo (int)$anio_dashboard; ?>)</div>
                        </div>
                        <div class="card-body">
                            <div id="chartEvolucionMensual" style="min-height: 320px;"></div>
                        </div>
                    </div>
                </div>
                <div class="col-lg-5">
                    <div class="card border-0 shadow-sm h-100">
                        <div class="card-header bg-white border-0 d-flex justify-content-between align-items-center">
                            <div class="fw-semibold">Promedio por curso</div>
                            <a class="btn btn-sm btn-outline-primary no-print" href="reportes_actitudinales.php?vista=estadisticas&anio=<?php echo (int)$anio_dashboard; ?>">
                                Ver detalle
                            </a>
                        </div>
                        <div class="card-body">
                            <div id="chartPromediosCursos" style="min-height: 320px;"></div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="card border-0 shadow-sm no-print">
                <div class="card-body">
                    <div class="row g-3 align-items-center">
                        <div class="col-lg-8">
                            <div class="fw-semibold text-primary">Informes institucionales</div>
                            <div class="text-muted small">Generación de documentos listos para impresión o descarga</div>
                        </div>
                        <div class="col-lg-4 d-flex flex-wrap justify-content-lg-end gap-2">
                            <a class="btn btn-outline-primary btn-sm" href="reportes_actitudinales.php?vista=anual_2025&anio=<?php echo (int)$anio_dashboard; ?>">
                                <i class="bi bi-calendar3 me-1"></i> Resumen Anual <?php echo (int)$anio_dashboard; ?>
                            </a>
                            <a class="btn btn-primary btn-sm" href="reportes_actitudinales.php?vista=estudiante&anio=<?php echo (int)$anio_dashboard; ?>">
                                <i class="bi bi-person-lines-fill me-1"></i> Informe Estudiante
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <?php if ($vista === 'estadisticas'): ?>
            <div class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-4 no-print">
                <div>
                    <h4 class="mb-0 text-primary">Reporte Estadístico de Promedios</h4>
                    <div class="text-muted">Comparación entre cursos y evolución mensual del promedio actitudinal</div>
                </div>
                <form method="GET" class="d-flex gap-2 align-items-end">
                    <input type="hidden" name="vista" value="estadisticas">
                    <div>
                        <label class="form-label mb-1 small text-muted" for="anioStats">Año</label>
                        <select class="form-select form-select-sm" id="anioStats" name="anio">
                            <?php foreach ($anios_disponibles as $anio_item): ?>
                                <option value="<?php echo (int)$anio_item; ?>" <?php echo (int)$anio_item === (int)$anio_dashboard ? 'selected' : ''; ?>>
                                    <?php echo (int)$anio_item; ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="d-flex gap-2">
                        <button type="submit" class="btn btn-primary btn-sm d-inline-flex align-items-center">
                            <i class="bi bi-funnel me-1"></i> Aplicar
                        </button>
                        <button type="button" class="btn btn-outline-primary btn-sm d-inline-flex align-items-center" onclick="window.location.href='reportes_actitudinales.php?vista=estadisticas'">
                            <i class="bi bi-arrow-clockwise me-1"></i> Reiniciar
                        </button>
                    </div>
                </form>
            </div>

            <div class="row g-4 mb-4">
                <div class="col-lg-7">
                    <div class="card border-0 shadow-sm h-100">
                        <div class="card-header bg-white border-0 d-flex justify-content-between align-items-center">
                            <div class="fw-semibold">Promedio por curso</div>
                            <div class="text-muted small">Año <?php echo (int)$anio_dashboard; ?></div>
                        </div>
                        <div class="card-body">
                            <div id="chartPromediosCursosFull" style="min-height: 360px;"></div>
                        </div>
                    </div>
                </div>
                <div class="col-lg-5">
                    <div class="card border-0 shadow-sm h-100">
                        <div class="card-header bg-white border-0">
                            <div class="fw-semibold">Resumen del establecimiento</div>
                        </div>
                        <div class="card-body">
                            <div class="d-flex justify-content-between align-items-center">
                                <div class="text-muted">Promedio general</div>
                                <div class="fw-semibold"><?php echo $kpis['promedio_general'] !== null ? number_format($kpis['promedio_general'], 1) : '—'; ?></div>
                            </div>
                            <hr>
                            <div class="d-flex justify-content-between align-items-center">
                                <div class="text-muted">Estudiantes evaluados</div>
                                <div class="fw-semibold"><?php echo (int)$kpis['estudiantes_evaluados']; ?></div>
                            </div>
                            <hr>
                            <div class="d-flex justify-content-between align-items-center">
                                <div class="text-muted">Mejor curso</div>
                                <div class="fw-semibold"><?php echo $kpis['curso_mejor_nombre'] ? htmlspecialchars($kpis['curso_mejor_nombre'], ENT_QUOTES, 'UTF-8') : '—'; ?></div>
                            </div>
                            <div class="text-muted small"><?php echo $kpis['curso_mejor_promedio'] !== null ? number_format($kpis['curso_mejor_promedio'], 1) : ''; ?></div>
                            <hr>
                            <div class="d-flex justify-content-between align-items-center">
                                <div class="text-muted">Curso más bajo</div>
                                <div class="fw-semibold"><?php echo $kpis['curso_peor_nombre'] ? htmlspecialchars($kpis['curso_peor_nombre'], ENT_QUOTES, 'UTF-8') : '—'; ?></div>
                            </div>
                            <div class="text-muted small"><?php echo $kpis['curso_peor_promedio'] !== null ? number_format($kpis['curso_peor_promedio'], 1) : ''; ?></div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="card border-0 shadow-sm mb-4">
                <div class="card-header bg-white border-0 d-flex justify-content-between align-items-center">
                    <div class="fw-semibold">Distribución de promedios anuales</div>
                    <div class="text-muted small"><?php echo (int)($distribucion_notas['total'] ?? 0); ?> estudiantes</div>
                </div>
                <div class="card-body">
                    <?php if ((int)($distribucion_notas['total'] ?? 0) <= 0): ?>
                        <div class="alert alert-info border-0 shadow-sm mb-0">Sin datos para el año seleccionado.</div>
                    <?php else: ?>
                        <div id="chartDistribucionNotas" style="min-height: 320px;"></div>
                    <?php endif; ?>
                </div>
            </div>

            <div class="card border-0 shadow-sm">
                <div class="card-header bg-white border-0 d-flex justify-content-between align-items-center">
                    <div class="fw-semibold">Evolución mensual del promedio</div>
                    <div class="text-muted small">Año <?php echo (int)$anio_dashboard; ?></div>
                </div>
                <div class="card-body">
                    <div id="chartEvolucionMensualFull" style="min-height: 360px;"></div>
                </div>
            </div>
        <?php endif; ?>

        <?php if ($vista === 'comparativas'): ?>
            <div class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-4 no-print">
                <div>
                    <h4 class="mb-0 text-primary">Comparativas Actitudinales</h4>
                    <div class="text-muted">Comparación entre años y entre cursos del año seleccionado</div>
                </div>
                <div class="d-flex flex-wrap gap-2">
                    <button type="button" class="btn btn-outline-secondary btn-sm" onclick="window.print()">
                        <i class="bi bi-printer me-1"></i> Imprimir
                    </button>
                </div>
            </div>

            <div class="card border-0 shadow-sm mb-4 no-print">
                <div class="card-body">
                    <form method="GET" class="row g-3 align-items-end">
                        <input type="hidden" name="vista" value="comparativas">
                        <div class="col-md-3">
                            <label class="form-label">Año A</label>
                            <select class="form-select" name="anio_a" id="comparativaAnioA">
                                <?php foreach ($anios_disponibles as $anio_item): ?>
                                    <option value="<?php echo (int)$anio_item; ?>" <?php echo (int)$anio_item === (int)$comparativas['anio_a'] ? 'selected' : ''; ?>>
                                        <?php echo (int)$anio_item; ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Año B</label>
                            <select class="form-select" name="anio_b" id="comparativaAnioB">
                                <?php foreach ($anios_disponibles as $anio_item): ?>
                                    <option value="<?php echo (int)$anio_item; ?>" <?php echo (int)$anio_item === (int)$comparativas['anio_b'] ? 'selected' : ''; ?>>
                                        <?php echo (int)$anio_item; ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Curso Año A</label>
                            <select class="form-select" name="curso_a" id="comparativaCursoA">
                                <option value="">Sin comparar</option>
                                <?php foreach ($cursos_comparativa_a as $curso): ?>
                                    <option value="<?php echo (int)$curso['id_curso']; ?>" <?php echo ($comparativas['curso_a'] && (int)$comparativas['curso_a'] === (int)$curso['id_curso']) ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars((string)$curso['nombre'], ENT_QUOTES, 'UTF-8'); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Curso Año B</label>
                            <select class="form-select" name="curso_b" id="comparativaCursoB">
                                <option value="">Sin comparar</option>
                                <?php foreach ($cursos_comparativa_b as $curso): ?>
                                    <option value="<?php echo (int)$curso['id_curso']; ?>" <?php echo ($comparativas['curso_b'] && (int)$comparativas['curso_b'] === (int)$curso['id_curso']) ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars((string)$curso['nombre'], ENT_QUOTES, 'UTF-8'); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-12 d-flex gap-2">
                            <button type="submit" class="btn btn-primary">
                                <i class="bi bi-search me-1"></i> Comparar
                            </button>
                            <a class="btn btn-outline-primary" href="reportes_actitudinales.php?vista=comparativas&anio=<?php echo (int)$anio_dashboard; ?>">
                                <i class="bi bi-arrow-clockwise me-1"></i> Limpiar
                            </a>
                        </div>
                    </form>
                </div>
            </div>

            <div class="row g-4 mb-4">
                <div class="col-lg-6">
                    <div class="card border-0 shadow-sm h-100">
                        <div class="card-header bg-white border-0 d-flex justify-content-between align-items-center">
                            <div class="fw-semibold">KPI Año vs Año</div>
                            <div class="text-muted small"><?php echo (int)$comparativas['anio_a']; ?> vs <?php echo (int)$comparativas['anio_b']; ?></div>
                        </div>
                        <div class="card-body">
                            <div class="table-responsive">
                                <table class="table table-sm align-middle mb-0">
                                    <thead class="table-light">
                                        <tr>
                                            <th>Métrica</th>
                                            <th class="text-end"><?php echo (int)$comparativas['anio_a']; ?></th>
                                            <th class="text-end"><?php echo (int)$comparativas['anio_b']; ?></th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <tr>
                                            <td>Promedio general</td>
                                            <td class="text-end fw-semibold"><?php echo $comparativas['kpi_a']['promedio'] !== null ? number_format((float)$comparativas['kpi_a']['promedio'], 1) : '—'; ?></td>
                                            <td class="text-end fw-semibold"><?php echo $comparativas['kpi_b']['promedio'] !== null ? number_format((float)$comparativas['kpi_b']['promedio'], 1) : '—'; ?></td>
                                        </tr>
                                        <tr>
                                            <td>Estudiantes evaluados</td>
                                            <td class="text-end"><?php echo (int)$comparativas['kpi_a']['estudiantes']; ?></td>
                                            <td class="text-end"><?php echo (int)$comparativas['kpi_b']['estudiantes']; ?></td>
                                        </tr>
                                        <tr>
                                            <td>Evaluaciones registradas</td>
                                            <td class="text-end"><?php echo (int)$comparativas['kpi_a']['evaluaciones']; ?></td>
                                            <td class="text-end"><?php echo (int)$comparativas['kpi_b']['evaluaciones']; ?></td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                            <hr class="my-3">
                            <div id="chartComparativaPromedio" style="min-height: 260px;"></div>
                        </div>
                    </div>
                </div>
                <div class="col-lg-6">
                    <div class="card border-0 shadow-sm h-100">
                        <div class="card-header bg-white border-0 d-flex justify-content-between align-items-center">
                            <div class="fw-semibold">Evolución mensual</div>
                            <div class="text-muted small"><?php echo (int)$comparativas['anio_a']; ?> vs <?php echo (int)$comparativas['anio_b']; ?></div>
                        </div>
                        <div class="card-body">
                            <div id="chartComparativaEvolucion" style="min-height: 320px;"></div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="card border-0 shadow-sm">
                <div class="card-header bg-white border-0 d-flex justify-content-between align-items-center">
                    <div class="fw-semibold">Curso Año A vs Curso Año B</div>
                    <div class="text-muted small">Comparación del promedio anual</div>
                </div>
                <div class="card-body">
                    <?php if (!$comparativas['curso_a'] && !$comparativas['curso_b']): ?>
                        <div class="alert alert-info border-0 shadow-sm mb-0">
                            Seleccione al menos un curso para comparar con el promedio general o con otro curso.
                        </div>
                    <?php else: ?>
                        <div id="chartComparativaCursos" style="min-height: 320px;"></div>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>

        <?php if ($vista === 'anual_2025'): ?>
            <div class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-4 no-print">
                <div>
                    <h4 class="mb-0 text-primary">Reporte: Resumen Anual <?php echo (int)$anio_reporte_anual; ?></h4>
                    <div class="text-muted">Búsqueda, ordenamiento y generación de informe imprimible</div>
                </div>
                <div class="d-flex flex-wrap gap-2">
                    <a class="btn btn-outline-success btn-sm" href="reportes_actitudinales.php?vista=anual_2025&export=csv&anio=<?php echo (int)$anio_reporte_anual; ?><?php echo $reporte_anual['curso_id'] ? '&curso_anual='.(int)$reporte_anual['curso_id'] : ''; ?><?php echo $reporte_anual['q'] !== null && $reporte_anual['q'] !== '' ? '&q=' . urlencode((string)$reporte_anual['q']) : ''; ?>&orden=<?php echo urlencode((string)$reporte_anual['orden']); ?>">
                        <i class="bi bi-filetype-csv me-1"></i> Descargar CSV
                    </a>
                    <button type="button" class="btn btn-primary btn-sm" id="anualExportPdf" data-anio="<?php echo (int)$anio_reporte_anual; ?>">
                        <i class="bi bi-file-earmark-pdf me-1"></i> Descargar PDF
                    </button>
                </div>
            </div>

            <div class="row g-4 mb-4">
                <div class="col-lg-4">
                    <div class="card border-0 shadow-sm h-100">
                        <div class="card-body">
                            <div class="text-muted small">Promedio general anual</div>
                            <div class="h3 mb-0"><?php echo $reporte_anual['resumen']['promedio_general'] !== null ? number_format($reporte_anual['resumen']['promedio_general'], 1) : '—'; ?></div>
                            <div class="text-muted small">Año <?php echo (int)$anio_reporte_anual; ?></div>
                        </div>
                    </div>
                </div>
                <div class="col-lg-4">
                    <div class="card border-0 shadow-sm h-100">
                        <div class="card-body">
                            <div class="text-muted small">Estudiantes evaluados</div>
                            <div class="h3 mb-0"><?php echo (int)$reporte_anual['resumen']['estudiantes_evaluados']; ?></div>
                            <div class="text-muted small">Con registros en <?php echo (int)$anio_reporte_anual; ?></div>
                        </div>
                    </div>
                </div>
                <div class="col-lg-4">
                    <div class="card border-0 shadow-sm h-100">
                        <div class="card-body">
                            <div class="text-muted small">Evaluaciones registradas</div>
                            <div class="h3 mb-0"><?php echo (int)$reporte_anual['resumen']['evaluaciones_total']; ?></div>
                            <div class="text-muted small">Total de registros</div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="card border-0 shadow-sm mb-4 no-print">
                <div class="card-body">
                    <form method="GET" class="row g-3 align-items-end">
                        <input type="hidden" name="vista" value="anual_2025">
                        <div class="col-md-3">
                            <label class="form-label">Año</label>
                            <select class="form-select" name="anio" id="anioAnual">
                                <?php foreach ($anios_disponibles as $anio_item): ?>
                                    <option value="<?php echo (int)$anio_item; ?>" <?php echo (int)$anio_item === (int)$anio_reporte_anual ? 'selected' : ''; ?>>
                                        <?php echo (int)$anio_item; ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Curso</label>
                            <select class="form-select" name="curso_anual" id="cursoAnual">
                                <option value="">Todos</option>
                                <?php foreach ($cursos as $curso): ?>
                                    <option value="<?php echo (int)$curso['id_curso']; ?>" <?php echo ($reporte_anual['curso_id'] && (int)$reporte_anual['curso_id'] === (int)$curso['id_curso']) ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars((string)$curso['nombre'], ENT_QUOTES, 'UTF-8'); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Buscar estudiante</label>
                            <input
                                type="text"
                                class="form-control"
                                id="qAnual"
                                name="q"
                                value="<?php echo htmlspecialchars((string)$reporte_anual['q'], ENT_QUOTES, 'UTF-8'); ?>"
                                placeholder="Nombre o apellido"
                                autocomplete="off"
                            >
                        </div>
                        <div class="col-md-2">
                            <label class="form-label">Orden</label>
                            <select class="form-select" name="orden" id="ordenAnual">
                                <option value="desc" <?php echo $reporte_anual['orden'] === 'desc' ? 'selected' : ''; ?>>Promedio (mayor a menor)</option>
                                <option value="asc" <?php echo $reporte_anual['orden'] === 'asc' ? 'selected' : ''; ?>>Promedio (menor a mayor)</option>
                            </select>
                        </div>
                        <div class="col-12 d-flex gap-2">
                            <button type="submit" class="btn btn-primary">
                                <i class="bi bi-search me-1"></i> Aplicar
                            </button>
                            <a class="btn btn-outline-primary" href="reportes_actitudinales.php?vista=anual_2025">
                                <i class="bi bi-arrow-clockwise me-1"></i> Limpiar
                            </a>
                        </div>
                    </form>
                </div>
            </div>

            <div class="card border-0 shadow-sm">
                <div class="card-header bg-white border-0 d-flex justify-content-between align-items-center">
                    <div class="fw-semibold">Listado anual</div>
                    <div class="text-muted small"><span id="anualCount"><?php echo count($reporte_anual['filas']); ?></span> registros</div>
                </div>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0" id="tablaListadoAnual">
                        <thead class="table-light">
                            <tr>
                                <th>Estudiante</th>
                                <th>Curso</th>
                                <th class="text-end">Promedio anual</th>
                                <th class="text-end">Evaluaciones</th>
                                <th class="no-print"></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($reporte_anual['filas'])): ?>
                                <tr>
                                    <td colspan="5" class="text-center text-muted py-4">Sin resultados</td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($reporte_anual['filas'] as $row): ?>
                                    <?php
                                    $nombre = trim((string)$row['apellidos'] . ', ' . (string)$row['nombres']);
                                    $prom = $row['promedio_anual'] !== null ? (float)$row['promedio_anual'] : null;
                                    $cnt = (int)($row['evaluaciones'] ?? 0);
                                    ?>
                                    <tr
                                        data-nombre="<?php echo htmlspecialchars($nombre, ENT_QUOTES, 'UTF-8'); ?>"
                                        data-curso="<?php echo htmlspecialchars((string)$row['curso'], ENT_QUOTES, 'UTF-8'); ?>"
                                        data-curso-id="<?php echo htmlspecialchars((string)($row['id_curso'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>"
                                        data-prom="<?php echo $prom !== null ? htmlspecialchars((string)$prom, ENT_QUOTES, 'UTF-8') : ''; ?>"
                                    >
                                        <td class="fw-semibold"><?php echo htmlspecialchars($nombre, ENT_QUOTES, 'UTF-8'); ?></td>
                                        <td><?php echo htmlspecialchars((string)$row['curso'], ENT_QUOTES, 'UTF-8'); ?></td>
                                        <td class="text-end"><?php echo $prom !== null ? number_format($prom, 1) : '—'; ?></td>
                                        <td class="text-end"><?php echo $cnt; ?></td>
                                        <td class="text-end no-print">
                                            <a class="btn btn-sm btn-outline-primary" href="reportes_actitudinales.php?vista=estudiante&alumno_id=<?php echo (int)$row['id_alumno']; ?>&anio=<?php echo (int)$anio_reporte_anual; ?>">
                                                Ver informe
                                            </a>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <?php if ($reporte_anual_detalle_curso): ?>
                <div class="card border-0 shadow-sm mt-4">
                    <div class="card-header bg-white border-0 d-flex justify-content-between align-items-center">
                        <div class="fw-semibold">
                            Detalle por asignaturas<?php echo $reporte_anual_detalle_curso['curso_nombre'] ? ' — ' . htmlspecialchars((string)$reporte_anual_detalle_curso['curso_nombre'], ENT_QUOTES, 'UTF-8') : ''; ?>
                        </div>
                        <div class="d-flex flex-wrap align-items-center justify-content-end gap-2">
                            <div class="text-muted small">
                                Promedio curso: <?php echo $reporte_anual_detalle_curso['resumen']['promedio'] !== null ? number_format((float)$reporte_anual_detalle_curso['resumen']['promedio'], 1) : '—'; ?>
                                · Estudiantes: <?php echo (int)$reporte_anual_detalle_curso['resumen']['estudiantes']; ?>
                                · Evaluaciones: <?php echo (int)$reporte_anual_detalle_curso['resumen']['evaluaciones']; ?>
                            </div>
                            <button
                                type="button"
                                class="btn btn-primary btn-sm"
                                id="detalleCursoExportPdf"
                                data-anio="<?php echo (int)$anio_reporte_anual; ?>"
                                data-curso-id="<?php echo (int)$reporte_anual_detalle_curso['curso_id']; ?>"
                            >
                                <i class="bi bi-file-earmark-pdf me-1"></i> Generar PDF
                            </button>
                        </div>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-sm table-bordered align-middle mb-0" id="tablaDetalleCurso">
                            <thead class="table-light">
                                <tr>
                                    <th style="min-width: 240px;">Estudiante</th>
                                    <th class="text-end" style="min-width: 140px;">Promedio general</th>
                                    <?php foreach (($reporte_anual_detalle_curso['asignaturas'] ?? []) as $asig): ?>
                                        <th class="text-end" style="min-width: 140px;">
                                            <?php echo htmlspecialchars((string)($asig['nombre'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>
                                        </th>
                                    <?php endforeach; ?>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($reporte_anual_detalle_curso['estudiantes'])): ?>
                                    <tr>
                                        <td colspan="<?php echo 2 + (int)count($reporte_anual_detalle_curso['asignaturas'] ?? []); ?>" class="text-center text-muted py-4">
                                            Sin estudiantes para el curso seleccionado
                                        </td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach (($reporte_anual_detalle_curso['estudiantes'] ?? []) as $al): ?>
                                        <?php
                                        $aid = (int)($al['id_alumno'] ?? 0);
                                        $nombre = trim((string)($al['apellidos'] ?? '') . ', ' . (string)($al['nombres'] ?? ''));
                                        $promGen = $reporte_anual_detalle_curso['promedio_alumno'][$aid] ?? null;
                                        ?>
                                        <tr data-nombre="<?php echo htmlspecialchars($nombre, ENT_QUOTES, 'UTF-8'); ?>">
                                            <td class="fw-semibold"><?php echo htmlspecialchars($nombre, ENT_QUOTES, 'UTF-8'); ?></td>
                                            <td class="text-end"><?php echo $promGen !== null ? number_format((float)$promGen, 1) : '—'; ?></td>
                                            <?php foreach (($reporte_anual_detalle_curso['asignaturas'] ?? []) as $asig): ?>
                                                <?php
                                                $sid = (int)($asig['id_asignatura'] ?? 0);
                                                $v = ($aid > 0 && $sid > 0) ? ($reporte_anual_detalle_curso['promedios'][$aid][$sid] ?? null) : null;
                                                ?>
                                                <td class="text-end"><?php echo $v !== null ? number_format((float)$v, 1) : '—'; ?></td>
                                            <?php endforeach; ?>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            <?php endif; ?>
        <?php endif; ?>

        <?php if ($vista === 'estudiante'): ?>
            <div class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-4 no-print">
                <div>
                    <h4 class="mb-0 text-primary">Informe Individual de Estudiante</h4>
                    <div class="text-muted">Historial actitudinal por período y generación de informe imprimible</div>
                </div>
                <div class="d-flex flex-nowrap align-items-center gap-2">
                    <?php if ($estudiante['info']): ?>
                        <a class="btn btn-outline-secondary btn-sm d-inline-flex align-items-center" href="reportes_actitudinales.php?vista=estudiante&anio=<?php echo (int)$estudiante['anio']; ?><?php echo $curso_dashboard ? '&curso_id=' . (int)$curso_dashboard : ''; ?>">
                            <i class="bi bi-person-lines-fill me-1"></i> Cambiar
                        </a>
                        <a class="btn btn-outline-success btn-sm" href="reportes_actitudinales.php?vista=estudiante&export=csv&alumno_id=<?php echo (int)$estudiante['id_alumno']; ?>&anio=<?php echo (int)$estudiante['anio']; ?>">
                            <i class="bi bi-filetype-csv me-1"></i> CSV
                        </a>
                        <button
                            type="button"
                            class="btn btn-primary btn-sm"
                            id="estudianteExportPdf"
                            data-alumno-id="<?php echo (int)$estudiante['id_alumno']; ?>"
                            data-anio="<?php echo (int)$estudiante['anio']; ?>"
                            data-curso-id="<?php echo (int)$estudiante['info']['id_curso']; ?>"
                        >
                            <i class="bi bi-file-earmark-pdf me-1"></i> PDF
                        </button>
                    <?php endif; ?>
                </div>
            </div>

            <?php if (!($estudiante['id_alumno'] && $estudiante['info'])): ?>
            <div class="card border-0 shadow-sm mb-4 no-print">
                <div class="card-body">
                    <form method="GET" class="row g-3 align-items-end">
                        <input type="hidden" name="vista" value="estudiante">
                        <div class="col-md-3">
                            <label class="form-label">Año</label>
                            <select class="form-select" name="anio" id="anioAlumno">
                                <?php foreach ($anios_disponibles as $anio_item): ?>
                                    <option value="<?php echo (int)$anio_item; ?>" <?php echo (int)$anio_item === (int)$estudiante['anio'] ? 'selected' : ''; ?>>
                                        <?php echo (int)$anio_item; ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Curso</label>
                            <select class="form-select" id="cursoAlumno" name="curso_id">
                                <option value="">Todos</option>
                                <?php foreach ($cursos as $curso): ?>
                                    <option value="<?php echo (int)$curso['id_curso']; ?>" <?php echo ((int)$curso_dashboard === (int)$curso['id_curso']) ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars((string)$curso['nombre'], ENT_QUOTES, 'UTF-8'); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-5">
                            <label class="form-label">Estudiante</label>
                            <select class="form-select" name="alumno_id" id="alumnoSelect">
                                <option value="">Seleccione un estudiante</option>
                                <?php
                                $paramsAlumnos = [];
                                $whereCursosMat = '';
                                $whereCursosEval = '';
                                $anio_lectivo_id_selector = act_ensure_anio_lectivo_id_reportes($conexion, (int)$estudiante['anio']);
                                if (!$anio_lectivo_id_selector && (int)$estudiante['anio'] === (int)$anio_activo) {
                                    $anio_lectivo_id_selector = $anio_lectivo_id_activo;
                                }
                                $hasMatriculasSelector = $anio_lectivo_id_selector && dbTableExists($conexion, 'matriculas');
                                $usarMatriculasSelector = false;
                                if ($hasMatriculasSelector) {
                                    $sqlCnt = "SELECT COUNT(*) FROM matriculas WHERE id_anio_lectivo = :id";
                                    $paramsCnt = ['id' => (int)$anio_lectivo_id_selector];
                                    if ($curso_dashboard) {
                                        $sqlCnt .= " AND id_curso = :curso_id";
                                        $paramsCnt['curso_id'] = (int)$curso_dashboard;
                                    }
                                    $stCnt = $conexion->prepare($sqlCnt);
                                    $stCnt->execute($paramsCnt);
                                    $usarMatriculasSelector = ((int)$stCnt->fetchColumn()) > 0;
                                }

                                if ($rol_usuario === 3 && !empty($cursos_permitidos)) {
                                    $placeholders = [];
                                    foreach ($cursos_permitidos as $i => $id) {
                                        $k = "c{$i}";
                                        $placeholders[] = ":{$k}";
                                        $paramsAlumnos[$k] = (int)$id;
                                    }
                                    $in = implode(',', $placeholders);
                                    $whereCursosMat = " AND m.id_curso IN ({$in}) ";
                                    $whereCursosEval = " AND ea.id_curso IN ({$in}) ";
                                }
                                if ($curso_dashboard) {
                                    $paramsAlumnos['curso_id'] = (int)$curso_dashboard;
                                    $whereCursosMat .= " AND m.id_curso = :curso_id ";
                                    $whereCursosEval .= " AND ea.id_curso = :curso_id ";
                                }
                                if ($usarMatriculasSelector) {
                                    $paramsAlumnos['id_anio_lectivo'] = (int)$anio_lectivo_id_selector;
                                    $stmt = $conexion->prepare("
                                        SELECT DISTINCT a.id_alumno, a.nombres, a.apellidos, c.nombre AS curso
                                        FROM matriculas m
                                        INNER JOIN alumnos a ON a.id_alumno = m.id_alumno
                                        INNER JOIN cursos c ON c.id_curso = m.id_curso
                                        WHERE m.id_anio_lectivo = :id_anio_lectivo
                                          AND a.estado = 1
                                          {$whereCursosMat}
                                        ORDER BY c.nombre, a.apellidos, a.nombres
                                        LIMIT 2000
                                    ");
                                } else {
                                    $paramsAlumnos['anio'] = (int)$estudiante['anio'];
                                    $stmt = $conexion->prepare("
                                        SELECT DISTINCT a.id_alumno, a.nombres, a.apellidos, c.nombre AS curso
                                        FROM evaluaciones_alumnos ea
                                        INNER JOIN alumnos a ON a.id_alumno = ea.id_alumno
                                        INNER JOIN cursos c ON c.id_curso = ea.id_curso
                                        WHERE a.estado = 1
                                          AND ea.anio = :anio
                                          {$whereCursosEval}
                                        ORDER BY c.nombre, a.apellidos, a.nombres
                                        LIMIT 2000
                                    ");
                                }
                                $stmt->execute($paramsAlumnos);
                                $alumnos = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
                                if (empty($alumnos) && $hasMatriculasSelector && $usarMatriculasSelector) {
                                    $paramsEval = $paramsAlumnos;
                                    unset($paramsEval['id_anio_lectivo']);
                                    $paramsEval['anio'] = (int)$estudiante['anio'];
                                    $stmtEval = $conexion->prepare("
                                        SELECT DISTINCT a.id_alumno, a.nombres, a.apellidos, c.nombre AS curso
                                        FROM evaluaciones_alumnos ea
                                        INNER JOIN alumnos a ON a.id_alumno = ea.id_alumno
                                        INNER JOIN cursos c ON c.id_curso = ea.id_curso
                                        WHERE a.estado = 1
                                          AND ea.anio = :anio
                                          {$whereCursosEval}
                                        ORDER BY c.nombre, a.apellidos, a.nombres
                                        LIMIT 2000
                                    ");
                                    $stmtEval->execute($paramsEval);
                                    $alumnos = $stmtEval->fetchAll(PDO::FETCH_ASSOC) ?: [];
                                }
                                foreach ($alumnos as $a) {
                                    $id = (int)$a['id_alumno'];
                                    $label = (string)$a['apellidos'] . ', ' . (string)$a['nombres'] . ' — ' . (string)$a['curso'];
                                    $selected = ($estudiante['id_alumno'] && (int)$estudiante['id_alumno'] === $id) ? 'selected' : '';
                                    echo '<option value="' . $id . '" ' . $selected . '>' . htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . '</option>';
                                }
                                ?>
                            </select>
                        </div>
                        <div class="col-12 d-flex gap-2">
                            <button type="submit" class="btn btn-primary">
                                <i class="bi bi-eye me-1"></i> Generar informe
                            </button>
                            <a class="btn btn-outline-primary" href="reportes_actitudinales.php?vista=estudiante">
                                <i class="bi bi-arrow-clockwise me-1"></i> Limpiar
                            </a>
                        </div>
                    </form>
                </div>
            </div>
            <?php endif; ?>

            <div id="estudianteReporte" data-has-report="<?php echo ($estudiante['id_alumno'] && $estudiante['info']) ? '1' : '0'; ?>">
                <?php if (!$estudiante['id_alumno']): ?>
                    <div class="alert alert-info border-0 shadow-sm">
                        Seleccione un estudiante para visualizar su historial.
                    </div>
                <?php elseif (!$estudiante['info']): ?>
                    <div class="alert alert-warning border-0 shadow-sm">
                        No se encontró el estudiante o no tiene permiso para acceder a su información.
                    </div>
                <?php else: ?>
                    <div class="card border-0 shadow-sm mb-4">
                        <div class="card-body">
                            <div class="d-flex flex-wrap justify-content-between align-items-start gap-3">
                                <div>
                                    <div class="text-muted small">Estudiante</div>
                                    <div class="h5 mb-0"><?php echo htmlspecialchars((string)$estudiante['info']['apellidos'] . ', ' . (string)$estudiante['info']['nombres'], ENT_QUOTES, 'UTF-8'); ?></div>
                                    <div class="text-muted"><?php echo htmlspecialchars((string)$estudiante['info']['curso'], ENT_QUOTES, 'UTF-8'); ?> · Año <?php echo (int)$estudiante['anio']; ?></div>
                                </div>
                                <div class="d-flex flex-wrap gap-4">
                                    <div>
                                        <div class="text-muted small">Promedio final</div>
                                        <div class="h4 mb-0"><?php echo $estudiante['promedio_anual'] !== null ? number_format($estudiante['promedio_anual'], 1) : '—'; ?></div>
                                    </div>
                                    <?php if ($estudiante['curso_promedio_anual'] !== null): ?>
                                        <div>
                                            <div class="text-muted small">Promedio curso</div>
                                            <div class="h4 mb-0"><?php echo number_format($estudiante['curso_promedio_anual'], 1); ?></div>
                                        </div>
                                    <?php endif; ?>
                                    <div>
                                        <div class="text-muted small">Evaluaciones</div>
                                        <div class="h4 mb-0"><?php echo (int)$estudiante['evaluaciones_total']; ?></div>
                                    </div>
                                    <div>
                                        <div class="text-muted small">Observaciones</div>
                                        <div class="h6 mb-0">Sin registro</div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="row g-4 mb-4">
                        <div class="col-lg-6">
                            <div class="card border-0 shadow-sm h-100">
                                <div class="card-header bg-white border-0 d-flex justify-content-between align-items-center">
                                    <div class="fw-semibold">Evolución mensual</div>
                                    <div class="text-muted small"><?php echo $estudiante['curso_promedio_anual'] !== null ? 'Estudiante vs curso' : 'Promedio por mes'; ?></div>
                                </div>
                                <div class="card-body">
                                    <div id="chartEstudianteMensual" style="min-height: 320px;"></div>
                                </div>
                            </div>
                        </div>
                        <div class="col-lg-6">
                            <div class="card border-0 shadow-sm h-100">
                                <div class="card-header bg-white border-0">
                                    <div class="fw-semibold">Registro de notas actitudinales</div>
                                </div>
                                <div class="card-body p-0">
                                    <div class="table-responsive" style="max-height: 340px; overflow: auto;">
                                        <table class="table table-hover mb-0 align-middle">
                                            <thead class="table-light" style="position: sticky; top: 0; z-index: 1;">
                                                <tr>
                                                    <th>Mes</th>
                                                    <th>Asignatura</th>
                                                    <th class="text-end">Nota</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php if (empty($estudiante['evaluaciones'])): ?>
                                                    <tr>
                                                        <td colspan="3" class="text-center text-muted py-4">Sin evaluaciones</td>
                                                    </tr>
                                                <?php else: ?>
                                                    <?php foreach ($estudiante['evaluaciones'] as $ev): ?>
                                                        <?php
                                                        $mNum = (int)($ev['mes_num'] ?? 0);
                                                        $mTxt = $meses[$mNum] ?? (string)$ev['mes'];
                                                        $nota = $ev['promedio_final'] !== null ? (float)$ev['promedio_final'] : null;
                                                        ?>
                                                        <tr>
                                                            <td><?php echo htmlspecialchars((string)$mTxt, ENT_QUOTES, 'UTF-8'); ?></td>
                                                            <td><?php echo htmlspecialchars((string)$ev['asignatura'], ENT_QUOTES, 'UTF-8'); ?></td>
                                                            <td class="text-end fw-semibold"><?php echo $nota !== null ? number_format($nota, 1) : '—'; ?></td>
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

                    <div
                        class="card border-0 shadow-sm mb-4"
                        id="mejoraContainer"
                        data-anio="<?php echo (int)$estudiante['anio']; ?>"
                        data-curso-id="<?php echo (int)$estudiante['info']['id_curso']; ?>"
                        data-alumno-id="<?php echo (int)$estudiante['id_alumno']; ?>"
                    >
                        <div class="card-header bg-white border-0 d-flex flex-wrap justify-content-between align-items-center gap-2">
                            <div>
                                <div class="fw-semibold">Análisis de mejora por indicador</div>
                                <div class="text-muted small">Comparación mensual con los últimos registros</div>
                            </div>
                            <div class="d-flex flex-wrap gap-2 no-print">
                                <a class="btn btn-outline-secondary btn-sm" href="reportes_actitudinales.php?vista=estudiante&anio=<?php echo (int)$estudiante['anio']; ?><?php echo $curso_dashboard ? '&curso_id=' . (int)$curso_dashboard : ''; ?>">
                                    <i class="bi bi-person-lines-fill me-1"></i> Cambiar
                                </a>
                                <a class="btn btn-outline-success btn-sm" href="#" id="mejoraExportCsv">
                                    <i class="bi bi-filetype-csv me-1"></i> CSV
                                </a>
                                <button type="button" class="btn btn-primary btn-sm" id="mejoraExportPdf">
                                    <i class="bi bi-file-earmark-pdf me-1"></i> PDF
                                </button>
                            </div>
                        </div>
                        <div class="card-body">
                            <div class="row g-3 align-items-end mb-3 no-print">
                                <div class="col-md-4">
                                    <label class="form-label">Asignatura</label>
                                    <select class="form-select" id="mejoraAsignatura">
                                        <option value="">Todas</option>
                                    </select>
                                </div>
                                <div class="col-md-2">
                                    <label class="form-label">Tipo</label>
                                    <input type="hidden" id="mejoraTipo" value="mensual">
                                    <div class="form-control" aria-readonly="true">Mensual</div>
                                </div>
                                <div class="col-md-6">
                                    <button type="button" class="btn btn-outline-primary w-100" id="mejoraRun">
                                        <i class="bi bi-bar-chart-steps me-1"></i> Analizar
                                    </button>
                                </div>
                            </div>

                            <div class="row g-3 mb-3 row-cols-2 row-cols-md-5">
                                <div class="col">
                                    <div class="border rounded-3 p-3 h-100">
                                        <div class="text-muted small">Promedio anterior <span class="text-muted" id="mejoraLabelPrev"></span></div>
                                        <div class="h5 mb-0" id="mejoraKpiPrev">—</div>
                                    </div>
                                </div>
                                <div class="col">
                                    <div class="border rounded-3 p-3 h-100">
                                        <div class="text-muted small">Promedio actual <span class="text-muted" id="mejoraLabelCurr"></span></div>
                                        <div class="h5 mb-0" id="mejoraKpiCurr">—</div>
                                    </div>
                                </div>
                                <div class="col">
                                    <div class="border rounded-3 p-3 h-100">
                                        <div class="text-muted small">Δ general</div>
                                        <div class="h5 mb-0" id="mejoraKpiDelta">—</div>
                                    </div>
                                </div>
                                <div class="col">
                                    <div class="border rounded-3 p-3 h-100">
                                        <div class="text-muted small">Indicadores en ascenso</div>
                                        <div class="h5 mb-0" id="mejoraKpiAsc">—</div>
                                    </div>
                                </div>
                                <div class="col">
                                    <div class="border rounded-3 p-3 h-100">
                                        <div class="text-muted small">Indicadores en descenso</div>
                                        <div class="h5 mb-0" id="mejoraKpiDesc">—</div>
                                    </div>
                                </div>
                            </div>

                            <div class="alert alert-info border-0 shadow-sm mb-3" id="mejoraInsight" style="display:none;"></div>

                            <div class="row g-4">
                                <div class="col-lg-6">
                                    <div class="card border-0 shadow-sm h-100">
                                        <div class="card-header bg-white border-0 d-flex justify-content-between align-items-center">
                                            <div class="fw-semibold">Evolución mensual</div>
                                            <div class="text-muted small">Alumno vs curso</div>
                                        </div>
                                        <div class="card-body">
                                            <div id="chartMejoraEvolucion" style="min-height: 320px;"></div>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-lg-6">
                                    <div class="card border-0 shadow-sm h-100">
                                        <div class="card-header bg-white border-0 d-flex justify-content-between align-items-center">
                                            <div class="fw-semibold">Variación por indicador</div>
                                            <div class="text-muted small">Δ (actual - anterior)</div>
                                        </div>
                                        <div class="card-body">
                                            <div id="chartMejoraDelta" style="min-height: 320px;"></div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="table-responsive mt-4">
                                <table class="table table-hover align-middle mb-0" id="tablaMejoraIndicadores">
                                    <thead class="table-light">
                                        <tr>
                                            <th>Indicador</th>
                                            <th class="text-end">Anterior</th>
                                            <th class="text-end">Actual</th>
                                            <th class="text-end">Δ</th>
                                            <th class="text-end">Curso</th>
                                            <th class="text-end">Brecha</th>
                                            <th class="text-end">Tendencia</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <tr>
                                            <td colspan="7" class="text-center text-muted py-4">Seleccione filtros y presione Analizar.</td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>
</main>

<script src="assets/js/plugins/apexcharts.min.js"></script>
<script>
    (function () {
        const hasApexCharts = typeof ApexCharts !== 'undefined';
        const meses = <?php echo json_encode(array_values($meses), JSON_UNESCAPED_UNICODE); ?>;

        const seriesMensual = <?php echo json_encode(array_values($series_mensual), JSON_UNESCAPED_UNICODE); ?>;
        const cursosNombres = <?php echo json_encode(array_map(static function ($r) { return (string)$r['nombre']; }, $promedios_por_curso), JSON_UNESCAPED_UNICODE); ?>;
        const cursosProm = <?php echo json_encode(array_map(static function ($r) { return $r['promedio'] !== null ? (float)$r['promedio'] : null; }, $promedios_por_curso), JSON_UNESCAPED_UNICODE); ?>;
        const distNotasLabels = <?php echo json_encode($distribucion_notas['labels'], JSON_UNESCAPED_UNICODE); ?>;
        const distNotasSeries = <?php echo json_encode($distribucion_notas['series'], JSON_UNESCAPED_UNICODE); ?>;

        const elEvo = document.querySelector('#chartEvolucionMensual');
        if (hasApexCharts && elEvo) {
            new ApexCharts(elEvo, {
                chart: { type: 'line', height: 320, toolbar: { show: false } },
                stroke: { curve: 'smooth', width: 3 },
                series: [{ name: 'Promedio', data: seriesMensual }],
                xaxis: { categories: meses, labels: { rotate: -45 } },
                yaxis: { min: 1, max: 7, tickAmount: 6 },
                colors: ['#0d6efd'],
                dataLabels: { enabled: false },
                grid: { borderColor: 'rgba(0,0,0,0.06)' }
            }).render();
        }

        const elDistNotas = document.querySelector('#chartDistribucionNotas');
        if (hasApexCharts && elDistNotas) {
            new ApexCharts(elDistNotas, {
                chart: { type: 'donut', height: 320, toolbar: { show: false } },
                series: Array.isArray(distNotasSeries) ? distNotasSeries : [],
                labels: Array.isArray(distNotasLabels) ? distNotasLabels : [],
                legend: { position: 'bottom' },
                dataLabels: { enabled: true },
                colors: ['#dc3545', '#ffc107', '#0dcaf0', '#198754'],
                tooltip: { y: { formatter: (v) => `${v} estudiantes` } }
            }).render();
        }

        const elCursos = document.querySelector('#chartPromediosCursos');
        if (hasApexCharts && elCursos) {
            new ApexCharts(elCursos, {
                chart: { type: 'bar', height: 320, toolbar: { show: false } },
                plotOptions: { bar: { borderRadius: 6, columnWidth: '55%' } },
                series: [{ name: 'Promedio', data: cursosProm }],
                xaxis: { categories: cursosNombres, labels: { rotate: -45 } },
                yaxis: { min: 1, max: 7, tickAmount: 6 },
                colors: ['#20c997'],
                dataLabels: { enabled: false },
                grid: { borderColor: 'rgba(0,0,0,0.06)' }
            }).render();
        }

        const elCursosFull = document.querySelector('#chartPromediosCursosFull');
        if (hasApexCharts && elCursosFull) {
            new ApexCharts(elCursosFull, {
                chart: { type: 'bar', height: 360, toolbar: { show: false } },
                plotOptions: { bar: { borderRadius: 6, horizontal: true } },
                series: [{ name: 'Promedio', data: cursosProm }],
                xaxis: { categories: cursosNombres, min: 1, max: 7, tickAmount: 6 },
                colors: ['#0dcaf0'],
                dataLabels: { enabled: true, formatter: (v) => (v === null || typeof v === 'undefined') ? '' : v.toFixed(1) },
                grid: { borderColor: 'rgba(0,0,0,0.06)' }
            }).render();
        }

        const elEvoFull = document.querySelector('#chartEvolucionMensualFull');
        if (hasApexCharts && elEvoFull) {
            new ApexCharts(elEvoFull, {
                chart: { type: 'line', height: 360, toolbar: { show: false } },
                stroke: { curve: 'smooth', width: 3 },
                series: [{ name: 'Promedio', data: seriesMensual }],
                xaxis: { categories: meses, labels: { rotate: -45 } },
                yaxis: { min: 1, max: 7, tickAmount: 6 },
                colors: ['#0d6efd'],
                dataLabels: { enabled: false },
                grid: { borderColor: 'rgba(0,0,0,0.06)' }
            }).render();
        }

        const compAnioA = <?php echo json_encode($comparativas['anio_a'] !== null ? (int)$comparativas['anio_a'] : null, JSON_UNESCAPED_UNICODE); ?>;
        const compAnioB = <?php echo json_encode($comparativas['anio_b'] !== null ? (int)$comparativas['anio_b'] : null, JSON_UNESCAPED_UNICODE); ?>;
        const compPromA = <?php echo json_encode($comparativas['kpi_a']['promedio'] !== null ? (float)$comparativas['kpi_a']['promedio'] : null, JSON_UNESCAPED_UNICODE); ?>;
        const compPromB = <?php echo json_encode($comparativas['kpi_b']['promedio'] !== null ? (float)$comparativas['kpi_b']['promedio'] : null, JSON_UNESCAPED_UNICODE); ?>;
        const compSerieA = <?php echo json_encode(array_values($comparativas['serie_a']), JSON_UNESCAPED_UNICODE); ?>;
        const compSerieB = <?php echo json_encode(array_values($comparativas['serie_b']), JSON_UNESCAPED_UNICODE); ?>;
        const compCursoAId = <?php echo json_encode($comparativas['curso_a'] ? (int)$comparativas['curso_a'] : null, JSON_UNESCAPED_UNICODE); ?>;
        const compCursoBId = <?php echo json_encode($comparativas['curso_b'] ? (int)$comparativas['curso_b'] : null, JSON_UNESCAPED_UNICODE); ?>;
        const compCursoANombre = <?php echo json_encode($comparativas_nombre_curso_a, JSON_UNESCAPED_UNICODE); ?>;
        const compCursoBNombre = <?php echo json_encode($comparativas_nombre_curso_b, JSON_UNESCAPED_UNICODE); ?>;
        const compCursoAProm = <?php echo json_encode($comparativas['kpi_curso_a']['promedio'] !== null ? (float)$comparativas['kpi_curso_a']['promedio'] : null, JSON_UNESCAPED_UNICODE); ?>;
        const compCursoBProm = <?php echo json_encode($comparativas['kpi_curso_b']['promedio'] !== null ? (float)$comparativas['kpi_curso_b']['promedio'] : null, JSON_UNESCAPED_UNICODE); ?>;

        const elCompProm = document.querySelector('#chartComparativaPromedio');
        if (hasApexCharts && elCompProm && compAnioA && compAnioB) {
            new ApexCharts(elCompProm, {
                chart: { type: 'bar', height: 260, toolbar: { show: false } },
                plotOptions: { bar: { borderRadius: 6, columnWidth: '55%' } },
                series: [{ name: 'Promedio', data: [compPromA, compPromB] }],
                xaxis: { categories: [String(compAnioA), String(compAnioB)] },
                yaxis: { min: 1, max: 7, tickAmount: 6 },
                colors: ['#0d6efd'],
                dataLabels: { enabled: false },
                grid: { borderColor: 'rgba(0,0,0,0.06)' }
            }).render();
        }

        const elCompEvo = document.querySelector('#chartComparativaEvolucion');
        if (hasApexCharts && elCompEvo && compAnioA && compAnioB) {
            const sanitizeSeries = (arr) => {
                if (!Array.isArray(arr)) return [];
                return arr.map((v) => {
                    if (v === null || typeof v === 'undefined' || v === '') return null;
                    const n = Number(v);
                    return Number.isFinite(n) ? n : null;
                });
            };

            const createCompEvoChart = () => new ApexCharts(elCompEvo, {
                chart: {
                    type: 'line',
                    height: 360,
                    toolbar: { show: false },
                    zoom: { enabled: false },
                    animations: { enabled: false },
                    redrawOnWindowResize: true,
                    redrawOnParentResize: true
                },
                stroke: { curve: 'smooth', width: 3 },
                series: [
                    { name: String(compAnioA), data: sanitizeSeries(compSerieA) },
                    { name: String(compAnioB), data: sanitizeSeries(compSerieB) }
                ],
                xaxis: { categories: Array.isArray(meses) ? meses : [], labels: { rotate: -45 } },
                yaxis: { min: 1, max: 7, tickAmount: 6 },
                colors: ['#6610f2', '#0d6efd'],
                dataLabels: { enabled: false },
                markers: { size: 4, strokeWidth: 0 },
                legend: { show: true, position: 'bottom' },
                grid: { borderColor: 'rgba(0,0,0,0.06)' },
                noData: { text: 'Sin datos' }
            });

            let compEvoChart = null;
            const renderCompEvo = () => {
                try { if (compEvoChart) compEvoChart.destroy(); } catch (e) {}
                compEvoChart = createCompEvoChart();
                compEvoChart.render().then(() => {
                    setTimeout(() => { try { compEvoChart.resize(); } catch (e) {} }, 200);
                }).catch(() => {});
            };

            const scheduleCompEvo = () => {
                renderCompEvo();
                setTimeout(renderCompEvo, 900);
                setTimeout(renderCompEvo, 2000);
            };

            if (document.readyState === 'complete') {
                scheduleCompEvo();
            } else {
                window.addEventListener('load', scheduleCompEvo, { once: true });
            }
        }

        const elCompCursos = document.querySelector('#chartComparativaCursos');
        if (hasApexCharts && elCompCursos && compAnioA && compAnioB) {
            const categories = [`Promedio ${compAnioA}`, `Promedio ${compAnioB}`];
            const data = [compPromA, compPromB];
            if (compCursoAId) {
                categories.push(`Curso Año A: ${compCursoANombre || compCursoAId}`);
                data.push(compCursoAProm);
            }
            if (compCursoBId) {
                categories.push(`Curso Año B: ${compCursoBNombre || compCursoBId}`);
                data.push(compCursoBProm);
            }
            new ApexCharts(elCompCursos, {
                chart: { type: 'bar', height: 320, toolbar: { show: false } },
                plotOptions: { bar: { borderRadius: 6, columnWidth: '55%' } },
                series: [{ name: 'Promedio', data }],
                xaxis: { categories, labels: { rotate: -45 } },
                yaxis: { min: 1, max: 7, tickAmount: 6 },
                colors: ['#20c997'],
                dataLabels: { enabled: false },
                grid: { borderColor: 'rgba(0,0,0,0.06)' }
            }).render();
        }

        const elEst = document.querySelector('#chartEstudianteMensual');
        if (hasApexCharts && elEst) {
            const serieEst = <?php echo json_encode(array_values($estudiante['serie_mensual']), JSON_UNESCAPED_UNICODE); ?>;
            const serieCurso = <?php echo json_encode(array_values($estudiante['curso_serie_mensual']), JSON_UNESCAPED_UNICODE); ?>;
            const series = [{ name: 'Estudiante', data: serieEst }];
            if (Array.isArray(serieCurso) && serieCurso.some(v => v !== null && typeof v !== 'undefined')) {
                series.push({ name: 'Curso', data: serieCurso });
            }
            chartEstudianteMensual = new ApexCharts(elEst, {
                chart: { type: 'line', height: 320, toolbar: { show: false } },
                stroke: { curve: 'smooth', width: 3 },
                series,
                xaxis: { categories: meses, labels: { rotate: -45 } },
                yaxis: { min: 1, max: 7, tickAmount: 6 },
                colors: ['#6610f2', '#0d6efd'],
                dataLabels: { enabled: false },
                grid: { borderColor: 'rgba(0,0,0,0.06)' }
            });
            chartEstudianteMensual.render();
        }

        const mejoraAsignatura = document.getElementById('mejoraAsignatura');
        const mejoraAlumno = document.getElementById('mejoraAlumno');
        const mejoraTipo = document.getElementById('mejoraTipo');
        const mejoraRun = document.getElementById('mejoraRun');
        const mejoraExportCsv = document.getElementById('mejoraExportCsv');
        const mejoraExportPdf = document.getElementById('mejoraExportPdf');
        const mejoraInsight = document.getElementById('mejoraInsight');
        const mejoraKpiPrev = document.getElementById('mejoraKpiPrev');
        const mejoraKpiCurr = document.getElementById('mejoraKpiCurr');
        const mejoraKpiDelta = document.getElementById('mejoraKpiDelta');
        const mejoraKpiAsc = document.getElementById('mejoraKpiAsc');
        const mejoraKpiDesc = document.getElementById('mejoraKpiDesc');
        const mejoraLabelPrev = document.getElementById('mejoraLabelPrev');
        const mejoraLabelCurr = document.getElementById('mejoraLabelCurr');
        const tablaMejora = document.querySelector('#tablaMejoraIndicadores tbody');
        const elMejoraEvo = document.getElementById('chartMejoraEvolucion');
        const elMejoraDelta = document.getElementById('chartMejoraDelta');

        const mejoraContainer = document.getElementById('mejoraContainer');
        const mejoraCtx = {
            anio: <?php echo json_encode((int)$estudiante['anio'], JSON_UNESCAPED_UNICODE); ?>,
            cursoId: <?php echo json_encode($estudiante['info'] ? (int)$estudiante['info']['id_curso'] : null, JSON_UNESCAPED_UNICODE); ?>,
            alumnoId: <?php echo json_encode($estudiante['id_alumno'] ? (int)$estudiante['id_alumno'] : null, JSON_UNESCAPED_UNICODE); ?>
        };
        const getMejoraCtx = () => {
            const anio = Number(mejoraContainer?.dataset?.anio || mejoraCtx.anio || '');
            const cursoId = Number(mejoraContainer?.dataset?.cursoId || mejoraContainer?.dataset?.cursoid || mejoraCtx.cursoId || '');
            const alumnoId = Number(mejoraContainer?.dataset?.alumnoId || mejoraContainer?.dataset?.alumnoid || (mejoraAlumno ? mejoraAlumno.value : '') || mejoraCtx.alumnoId || '');
            return {
                anio: Number.isFinite(anio) && anio > 0 ? anio : null,
                cursoId: Number.isFinite(cursoId) && cursoId > 0 ? cursoId : null,
                alumnoId: Number.isFinite(alumnoId) && alumnoId > 0 ? alumnoId : null
            };
        };

        const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
        const fmt = (n, d = 1) => (n === null || typeof n === 'undefined' || Number.isNaN(Number(n))) ? '—' : Number(n).toFixed(d);
        const sanitizeSeriesGlobal = (arr) => {
            if (!Array.isArray(arr)) return [];
            return arr.map((v) => {
                if (v === null || typeof v === 'undefined' || v === '') return null;
                const n = Number(v);
                return Number.isFinite(n) ? n : null;
            });
        };

        const pngDataUriToJpeg = (imgUri, quality = 0.92) => new Promise((resolve) => {
            if (typeof imgUri !== 'string' || !imgUri.startsWith('data:image/png;base64,')) {
                resolve(imgUri);
                return;
            }
            const img = new Image();
            img.onload = () => {
                try {
                    const canvas = document.createElement('canvas');
                    canvas.width = img.naturalWidth || img.width || 0;
                    canvas.height = img.naturalHeight || img.height || 0;
                    if (!canvas.width || !canvas.height) {
                        resolve(imgUri);
                        return;
                    }
                    const ctx = canvas.getContext('2d');
                    if (!ctx) {
                        resolve(imgUri);
                        return;
                    }
                    ctx.fillStyle = '#ffffff';
                    ctx.fillRect(0, 0, canvas.width, canvas.height);
                    ctx.drawImage(img, 0, 0);
                    const out = canvas.toDataURL('image/jpeg', quality);
                    resolve(out || imgUri);
                } catch (e) {
                    resolve(imgUri);
                }
            };
            img.onerror = () => resolve(imgUri);
            img.src = imgUri;
        });

        const fetchJsonLocal = async (url, opts = {}) => {
            const timeoutMs = Number.isFinite(Number(opts.timeoutMs)) ? Number(opts.timeoutMs) : 60000;
            const controller = new AbortController();
            const t = setTimeout(() => controller.abort(), Math.max(1000, timeoutMs));
            try {
                const res = await fetch(url, { headers: { 'Accept': 'application/json' }, signal: controller.signal });
                const data = await res.json().catch(() => null);
                return { ok: res.ok, data };
            } catch (e) {
                const msg = e && typeof e === 'object' && 'name' in e && e.name === 'AbortError' ? 'Tiempo de espera agotado' : 'No se pudo conectar';
                return { ok: false, data: { ok: false, error: msg } };
            } finally {
                clearTimeout(t);
            }
        };

        var chartEstudianteMensual = null;
        let chartMejoraEvo = null;
        let chartMejoraDelta = null;
        let lastMejoraFilters = null;
        let lastMejoraPayload = null;

        const loadAsignaturasMejora = async () => {
            const ctx = getMejoraCtx();
            if (!mejoraAsignatura || !ctx.anio || !ctx.cursoId || !ctx.alumnoId) return;
            mejoraAsignatura.innerHTML = '<option value="">Cargando...</option>';
            const params = new URLSearchParams({
                api: 'asignaturas',
                anio: String(ctx.anio),
                curso_id: String(ctx.cursoId),
                alumno_id: String(ctx.alumnoId)
            });
            const { ok, data } = await fetchJsonLocal(`reportes_actitudinales.php?${params.toString()}`);
            const asig = ok && data && data.ok ? (data.asignaturas || []) : [];
            mejoraAsignatura.innerHTML = '';
            const optAll = document.createElement('option');
            optAll.value = '';
            optAll.textContent = 'Todas';
            mejoraAsignatura.appendChild(optAll);
            for (const a of asig) {
                const opt = document.createElement('option');
                opt.value = String(a.id_asignatura);
                opt.textContent = String(a.nombre);
                mejoraAsignatura.appendChild(opt);
            }
        };

        const renderTablaMejora = (rows) => {
            if (!tablaMejora) return;
            if (!Array.isArray(rows) || !rows.length) {
                tablaMejora.innerHTML = '<tr><td colspan="7" class="text-center text-muted py-4">Sin datos para los filtros seleccionados.</td></tr>';
                return;
            }
            tablaMejora.innerHTML = rows.map((r) => {
                const d = r.delta;
                const deltaClass = (d !== null && typeof d !== 'undefined') ? (d < -0.2 ? 'text-danger' : (d > 0.2 ? 'text-success' : 'text-muted')) : 'text-muted';
                const estado = String(r.estado || '');
                const trend = estado === 'mejora' ? 'Mejora' : (estado === 'descenso' ? 'Descenso' : (estado === 'estable' ? 'Estable' : '—'));
                const trendClass = estado === 'descenso' ? 'text-danger fw-semibold' : (estado === 'mejora' ? 'text-success fw-semibold' : 'text-muted');
                return `
                    <tr>
                        <td class="fw-semibold">${esc(r.indicador)}</td>
                        <td class="text-end">${fmt(r.promedio_anterior)}</td>
                        <td class="text-end">${fmt(r.promedio_actual)}</td>
                        <td class="text-end fw-semibold ${deltaClass}">${fmt(r.delta)}</td>
                        <td class="text-end">${fmt(r.promedio_curso_actual)}</td>
                        <td class="text-end">${fmt(r.brecha_curso)}</td>
                        <td class="text-end ${trendClass}">${esc(trend)}</td>
                    </tr>
                `;
            }).join('');
        };

        const setMejoraError = (msg) => {
            const t = msg ? String(msg) : 'Sin datos para los filtros seleccionados.';
            if (mejoraInsight) {
                mejoraInsight.textContent = t;
                mejoraInsight.style.display = '';
            }
            if (mejoraKpiPrev) mejoraKpiPrev.textContent = '—';
            if (mejoraKpiCurr) mejoraKpiCurr.textContent = '—';
            if (mejoraKpiDelta) mejoraKpiDelta.textContent = '—';
            if (mejoraKpiAsc) mejoraKpiAsc.textContent = '—';
            if (mejoraKpiDesc) mejoraKpiDesc.textContent = '—';
            if (mejoraLabelPrev) mejoraLabelPrev.textContent = '';
            if (mejoraLabelCurr) mejoraLabelCurr.textContent = '';
            if (tablaMejora) tablaMejora.innerHTML = `<tr><td colspan="7" class="text-center text-muted py-4">${esc(t)}</td></tr>`;
            try { if (chartMejoraEvo) chartMejoraEvo.destroy(); } catch (e) {}
            try { if (chartMejoraDelta) chartMejoraDelta.destroy(); } catch (e) {}
            chartMejoraEvo = null;
            chartMejoraDelta = null;
        };

        const renderChartsMejora = (payload) => {
            if (!hasApexCharts) return;
            const evo = payload?.evolucion;
            if (elMejoraEvo && evo && Array.isArray(evo.meses)) {
                const series = [
                    { name: 'Estudiante', data: sanitizeSeriesGlobal(evo.alumno) },
                    { name: 'Curso', data: sanitizeSeriesGlobal(evo.curso) }
                ];
                if (!chartMejoraEvo) {
                    chartMejoraEvo = new ApexCharts(elMejoraEvo, {
                        chart: { type: 'line', height: 320, toolbar: { show: false } },
                        stroke: { curve: 'smooth', width: 3 },
                        series,
                        xaxis: { categories: evo.meses, labels: { rotate: -45 } },
                        yaxis: { min: 1, max: 7, tickAmount: 6 },
                        colors: ['#6610f2', '#0d6efd'],
                        dataLabels: { enabled: false },
                        grid: { borderColor: 'rgba(0,0,0,0.06)' },
                        legend: { position: 'bottom' },
                        noData: { text: 'Sin datos' }
                    });
                    chartMejoraEvo.render();
                } else {
                    chartMejoraEvo.updateOptions({ xaxis: { categories: evo.meses } }, false, true);
                    chartMejoraEvo.updateSeries(series, true);
                }
            }

            if (elMejoraDelta && Array.isArray(payload?.indicadores)) {
                const categorias = payload.indicadores.map((r) => String(r.indicador || ''));
                const valores = payload.indicadores.map((r) => (r.delta === null || typeof r.delta === 'undefined') ? null : Number(r.delta));
                if (!chartMejoraDelta) {
                    chartMejoraDelta = new ApexCharts(elMejoraDelta, {
                        chart: { type: 'bar', height: 320, toolbar: { show: false } },
                        plotOptions: { bar: { borderRadius: 6, horizontal: true } },
                        series: [{ name: 'Δ', data: sanitizeSeriesGlobal(valores) }],
                        xaxis: { categories: categorias },
                        dataLabels: { enabled: false },
                        colors: ['#20c997'],
                        grid: { borderColor: 'rgba(0,0,0,0.06)' },
                        tooltip: { y: { formatter: (v) => (v === null || typeof v === 'undefined') ? '—' : Number(v).toFixed(1) } }
                    });
                    chartMejoraDelta.render();
                } else {
                    chartMejoraDelta.updateOptions({ xaxis: { categories: categorias } }, false, true);
                    chartMejoraDelta.updateSeries([{ name: 'Δ', data: sanitizeSeriesGlobal(valores) }], true);
                }
            }
        };

        const setKpis = (payload) => {
            const k = payload?.kpis || {};
            const f = payload?.filtros || {};
            if (mejoraKpiPrev) mejoraKpiPrev.textContent = fmt(k.promedio_anterior);
            if (mejoraKpiCurr) mejoraKpiCurr.textContent = fmt(k.promedio_actual);
            if (mejoraKpiDelta) mejoraKpiDelta.textContent = fmt(k.delta_general);
            if (mejoraKpiAsc) mejoraKpiAsc.textContent = (typeof k.indicadores_en_ascenso === 'number') ? String(k.indicadores_en_ascenso) : '—';
            if (mejoraKpiDesc) mejoraKpiDesc.textContent = (typeof k.indicadores_en_descenso === 'number') ? String(k.indicadores_en_descenso) : '—';
            if (mejoraLabelPrev) mejoraLabelPrev.textContent = f.label_anterior ? `(${String(f.label_anterior)})` : '';
            if (mejoraLabelCurr) mejoraLabelCurr.textContent = f.label_actual ? `(${String(f.label_actual)})` : '';
            if (mejoraInsight) {
                const msg = payload?.insight ? String(payload.insight) : '';
                if (msg) {
                    mejoraInsight.textContent = msg;
                    mejoraInsight.style.display = '';
                } else {
                    mejoraInsight.style.display = 'none';
                }
            }
        };

        const updateCsvLink = (f) => {
            if (!mejoraExportCsv || !f) return;
            const params = new URLSearchParams({
                vista: 'estudiante',
                export: 'mejora_csv',
                anio: String(f.anio),
                curso_id: String(f.curso_id),
                alumno_id: String(f.alumno_id),
                tipo: String(f.tipo || 'mensual')
            });
            if (f.asignatura_id) params.set('asignatura_id', String(f.asignatura_id));
            mejoraExportCsv.href = `reportes_actitudinales.php?${params.toString()}`;
        };
        const syncCsvLinkFromUi = () => {
            const ctx = getMejoraCtx();
            if (!ctx.anio || !ctx.cursoId || !ctx.alumnoId) return;
            const tipo = mejoraTipo ? (mejoraTipo.value || 'mensual') : 'mensual';
            const asignaturaId = mejoraAsignatura ? (mejoraAsignatura.value || '') : '';
            updateCsvLink({
                anio: ctx.anio,
                curso_id: ctx.cursoId,
                alumno_id: ctx.alumnoId,
                asignatura_id: asignaturaId ? Number(asignaturaId) : null,
                tipo
            });
        };

        const runAnalisisMejora = async () => {
            const ctx = getMejoraCtx();
            if (!ctx.anio || !ctx.cursoId || !ctx.alumnoId) return;
            const tipo = mejoraTipo ? (mejoraTipo.value || 'mensual') : 'mensual';
            const asignaturaId = mejoraAsignatura ? (mejoraAsignatura.value || '') : '';

            const params = new URLSearchParams({
                api: 'analisis_mejora',
                anio: String(ctx.anio),
                curso_id: String(ctx.cursoId),
                alumno_id: String(ctx.alumnoId),
                tipo: String(tipo)
            });
            if (asignaturaId) params.set('asignatura_id', String(asignaturaId));
            if (mejoraRun) {
                mejoraRun.disabled = true;
                mejoraRun.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Analizando...';
            }
            const { ok, data } = await fetchJsonLocal(`reportes_actitudinales.php?${params.toString()}`, { timeoutMs: 60000 });
            if (mejoraRun) {
                mejoraRun.disabled = false;
                mejoraRun.innerHTML = '<i class="bi bi-bar-chart-steps me-1"></i> Analizar';
            }
            if (!(ok && data && data.ok)) {
                setMejoraError((data && data.error) ? data.error : 'No se pudo cargar el análisis');
                return;
            }
            lastMejoraPayload = data;

            lastMejoraFilters = {
                anio: ctx.anio,
                curso_id: ctx.cursoId,
                alumno_id: ctx.alumnoId,
                asignatura_id: asignaturaId ? Number(asignaturaId) : null,
                tipo
            };
            updateCsvLink(lastMejoraFilters);

            if (mejoraInsight) mejoraInsight.textContent = String(data.insight || '');
            setKpis(data);
            renderChartsMejora(data);
            renderTablaMejora(data.indicadores || []);
        };

        const mostrarIndicadorCarga = (mensaje = 'Cargando...') => {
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
            const msg = document.getElementById('loading-message');
            if (msg) msg.textContent = mensaje;
            overlay.style.display = 'flex';
        };

        const ocultarIndicadorCarga = () => {
            const overlay = document.getElementById('loading-overlay');
            if (overlay) overlay.style.display = 'none';
        };

        let __pdfPreviewUrl = null;
        const mostrarPdfEnModal = (href, titulo, filename) => {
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

            bootstrap.Modal.getOrCreateInstance(modal).show();
        };

        const exportPdfMejora = async () => {
            const ctx = getMejoraCtx();
            if (!ctx.anio || !ctx.cursoId || !ctx.alumnoId) return;
            const tipo = mejoraTipo ? (mejoraTipo.value || 'mensual') : 'mensual';
            const asignaturaId = mejoraAsignatura ? (mejoraAsignatura.value || '') : '';
            const charts = {};
            if (chartMejoraEvo?.dataURI) {
                try {
                    const { imgURI } = await chartMejoraEvo.dataURI();
                    if (imgURI) charts.evolucion = await pngDataUriToJpeg(imgURI);
                } catch (e) {}
            }
            if (chartMejoraDelta?.dataURI) {
                try {
                    const { imgURI } = await chartMejoraDelta.dataURI();
                    if (imgURI) charts.variacion = await pngDataUriToJpeg(imgURI);
                } catch (e) {}
            }

            if (mejoraExportPdf) {
                mejoraExportPdf.disabled = true;
                mejoraExportPdf.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Generando...';
            }
            mostrarIndicadorCarga('Generando PDF...');
            try {
                const url = `reportes_actitudinales.php?api=mejora_pdf&anio=${encodeURIComponent(ctx.anio)}`;
                const res = await fetch(url, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/pdf' },
                    body: JSON.stringify({
                        curso_id: Number(ctx.cursoId),
                        alumno_id: Number(ctx.alumnoId),
                        asignatura_id: asignaturaId ? Number(asignaturaId) : null,
                        tipo: String(tipo),
                        charts
                    })
                });
                if (!res.ok) {
                    const txt = await res.text().catch(() => '');
                    throw new Error(txt || 'No se pudo generar el PDF');
                }
                const buf = await res.arrayBuffer();
                const u8 = new Uint8Array(buf);
                const isPdf = u8.length >= 4 && u8[0] === 0x25 && u8[1] === 0x50 && u8[2] === 0x44 && u8[3] === 0x46;
                if (!isPdf) {
                    const txt = new TextDecoder('utf-8').decode(u8.slice(0, Math.min(8000, u8.length)));
                    throw new Error(txt || 'El servidor no devolvió un PDF válido');
                }
                const blob = new Blob([buf], { type: 'application/pdf' });
                const href = URL.createObjectURL(blob);
                mostrarPdfEnModal(
                    href,
                    `Análisis de mejora (${ctx.anio})`,
                    `analisis_mejora_${ctx.anio}_curso_${ctx.cursoId}_alumno_${ctx.alumnoId}.pdf`
                );
            } catch (e) {
                alert((e && e.message) ? e.message : 'No se pudo generar el PDF');
            } finally {
                ocultarIndicadorCarga();
                if (mejoraExportPdf) {
                    mejoraExportPdf.disabled = false;
                    mejoraExportPdf.innerHTML = '<i class="bi bi-file-earmark-pdf me-1"></i> PDF';
                }
            }
        };

        if (mejoraTipo) mejoraTipo.addEventListener('change', syncCsvLinkFromUi);
        if (mejoraRun) mejoraRun.addEventListener('click', runAnalisisMejora);
        if (mejoraExportPdf) mejoraExportPdf.addEventListener('click', exportPdfMejora);
        if (mejoraAsignatura) mejoraAsignatura.addEventListener('change', syncCsvLinkFromUi);

        const estudianteExportPdf = document.getElementById('estudianteExportPdf');
        const exportPdfEstudiante = async (ev) => {
            if (ev) ev.preventDefault();
            if (!estudianteExportPdf) return;
            const anio = Number(estudianteExportPdf.dataset.anio || '');
            const alumnoId = Number(estudianteExportPdf.dataset.alumnoId || estudianteExportPdf.dataset.alumnoid || '');
            const cursoId = Number(estudianteExportPdf.dataset.cursoId || estudianteExportPdf.dataset.cursoid || '');
            if (!(Number.isFinite(anio) && anio > 0 && Number.isFinite(alumnoId) && alumnoId > 0)) return;

            if (!lastMejoraPayload && document.getElementById('mejoraContainer')) {
                try {
                    await runAnalisisMejora();
                } catch (e) {}
            }

            const charts = {};
            if (chartEstudianteMensual?.dataURI) {
                try {
                    const { imgURI } = await chartEstudianteMensual.dataURI();
                    if (imgURI) charts.estudiante_mensual = await pngDataUriToJpeg(imgURI);
                } catch (e) {}
            }
            if (chartMejoraEvo?.dataURI) {
                try {
                    const { imgURI } = await chartMejoraEvo.dataURI();
                    if (imgURI) charts.mejora_evolucion = await pngDataUriToJpeg(imgURI);
                } catch (e) {}
            }
            if (chartMejoraDelta?.dataURI) {
                try {
                    const { imgURI } = await chartMejoraDelta.dataURI();
                    if (imgURI) charts.mejora_variacion = await pngDataUriToJpeg(imgURI);
                } catch (e) {}
            }

            const payload = {
                curso_id: Number.isFinite(cursoId) && cursoId > 0 ? cursoId : null,
                charts,
                mejora: lastMejoraPayload
            };
            mostrarIndicadorCarga('Generando PDF...');
            try {
                const url = `reportes_actitudinales_pdf.php?tipo=estudiante&id_alumno=${encodeURIComponent(alumnoId)}&anio=${encodeURIComponent(anio)}`;
                const res = await fetch(url, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/pdf' },
                    body: JSON.stringify(payload)
                });
                if (!res.ok) {
                    const txt = await res.text().catch(() => '');
                    throw new Error(txt || 'No se pudo generar el PDF');
                }
                const buf = await res.arrayBuffer();
                const u8 = new Uint8Array(buf);
                const isPdf = u8.length >= 4 && u8[0] === 0x25 && u8[1] === 0x50 && u8[2] === 0x44 && u8[3] === 0x46;
                if (!isPdf) {
                    const txt = new TextDecoder('utf-8').decode(u8.slice(0, Math.min(8000, u8.length)));
                    throw new Error(txt || 'El servidor no devolvió un PDF válido');
                }
                const blob = new Blob([buf], { type: 'application/pdf' });
                const href = URL.createObjectURL(blob);
                mostrarPdfEnModal(
                    href,
                    `Informe estudiante (${anio})`,
                    `informe_estudiante_${alumnoId}_${anio}.pdf`
                );
            } catch (e) {
                alert((e && e.message) ? e.message : 'No se pudo generar el PDF');
            } finally {
                ocultarIndicadorCarga();
            }
        };
        if (estudianteExportPdf) estudianteExportPdf.addEventListener('click', exportPdfEstudiante);

        const initMejora = () => {
            const ctx = getMejoraCtx();
            if (!(mejoraAsignatura && ctx.anio && ctx.cursoId && ctx.alumnoId)) return;
            loadAsignaturasMejora().then(() => {
                updateCsvLink({
                    anio: ctx.anio,
                    curso_id: ctx.cursoId,
                    alumno_id: ctx.alumnoId,
                    asignatura_id: null,
                    tipo: mejoraTipo ? (mejoraTipo.value || 'mensual') : 'mensual'
                });
                runAnalisisMejora();
            });
        };
        initMejora();

        const cursoAlumno = document.getElementById('cursoAlumno');
        const anioAlumno = document.getElementById('anioAlumno');
        const alumnoSelect = document.getElementById('alumnoSelect');
        const estudianteReporte = document.getElementById('estudianteReporte');
        const anioDash = document.getElementById('anioDash');
        const anioAnual = document.getElementById('anioAnual');
        const cursoAnual = document.getElementById('cursoAnual');
        const ordenAnual = document.getElementById('ordenAnual');
        const qAnual = document.getElementById('qAnual');
        const tablaListadoAnual = document.getElementById('tablaListadoAnual');
        const anualCount = document.getElementById('anualCount');
        const setSelectOptions = (selectEl, items, placeholderText, getValue, getLabel) => {
            if (!selectEl) return;
            const current = selectEl.value;
            selectEl.innerHTML = '';
            const opt0 = document.createElement('option');
            opt0.value = '';
            opt0.textContent = placeholderText;
            selectEl.appendChild(opt0);
            for (const item of items) {
                const opt = document.createElement('option');
                opt.value = String(getValue(item));
                opt.textContent = String(getLabel(item));
                selectEl.appendChild(opt);
            }
            if (Array.from(selectEl.options).some(o => o.value === current)) {
                selectEl.value = current;
            }
        };

        const setSelectSingle = (selectEl, value, label, disabled = false) => {
            if (!selectEl) return;
            selectEl.innerHTML = '';
            const opt = document.createElement('option');
            opt.value = value;
            opt.textContent = label;
            selectEl.appendChild(opt);
            selectEl.disabled = disabled;
        };

        const clearReporte = () => {
            if (!estudianteReporte) return;
            if (estudianteReporte.getAttribute('data-has-report') !== '1') return;
            estudianteReporte.setAttribute('data-has-report', '0');
            estudianteReporte.innerHTML = '<div class="alert alert-info border-0 shadow-sm">Cambie filtros y presione "Generar informe".</div>';
        };

        const fetchJson = async (url) => {
            try {
                const res = await fetch(url, { headers: { 'Accept': 'application/json' } });
                const data = await res.json().catch(() => null);
                return { ok: res.ok, data };
            } catch (e) {
                return { ok: false, data: null };
            }
        };

        const loadCursos = async (anio) => {
            if (!cursoAlumno) return;
            setSelectSingle(cursoAlumno, '', 'Cargando cursos...', true);
            const url = `reportes_actitudinales.php?api=cursos&anio=${encodeURIComponent(anio)}`;
            const { ok, data } = await fetchJson(url);
            const cursos = ok && data && data.ok ? (data.cursos || []) : [];
            if (!cursos.length) {
                setSelectSingle(cursoAlumno, '', 'Sin cursos para el año', true);
                return;
            }
            cursoAlumno.disabled = false;
            setSelectOptions(
                cursoAlumno,
                cursos,
                'Todos',
                (c) => c.id_curso,
                (c) => c.nombre
            );
        };

        const loadAlumnos = async (anio, cursoId) => {
            if (!alumnoSelect) return;
            setSelectSingle(alumnoSelect, '', 'Cargando estudiantes...', true);
            const params = new URLSearchParams({ api: 'alumnos', anio: String(anio) });
            if (cursoId) params.set('curso_id', String(cursoId));
            const url = `reportes_actitudinales.php?${params.toString()}`;
            const { ok, data } = await fetchJson(url);
            const alumnos = ok && data && data.ok ? (data.alumnos || []) : [];
            if (!alumnos.length) {
                setSelectSingle(alumnoSelect, '', 'Sin estudiantes para el filtro', true);
                return;
            }
            alumnoSelect.disabled = false;
            setSelectOptions(
                alumnoSelect,
                alumnos,
                'Seleccione un estudiante',
                (a) => a.id_alumno,
                (a) => `${a.apellidos}, ${a.nombres} — ${a.curso}`
            );
        };

        const normalize = (s) => String(s || '').trim().toLowerCase().normalize('NFD').replace(/\p{Diacritic}/gu, '');
        const sortListadoAnual = () => {
            if (!tablaListadoAnual) return;
            if (!ordenAnual) return;
            const dir = String(ordenAnual.value || 'desc') === 'asc' ? 1 : -1;
            const tbody = tablaListadoAnual.querySelector('tbody');
            if (!tbody) return;
            const rows = Array.from(tbody.querySelectorAll('tr'));
            const dataRows = rows.filter((tr) => !tr.querySelector('td[colspan]'));
            const emptyRow = rows.find((tr) => tr.querySelector('td[colspan]')) || null;
            dataRows.sort((a, b) => {
                const ap = a.dataset.prom !== '' && typeof a.dataset.prom !== 'undefined' ? Number(a.dataset.prom) : null;
                const bp = b.dataset.prom !== '' && typeof b.dataset.prom !== 'undefined' ? Number(b.dataset.prom) : null;
                const aNull = !(Number.isFinite(ap));
                const bNull = !(Number.isFinite(bp));
                if (aNull && bNull) return 0;
                if (aNull) return 1;
                if (bNull) return -1;
                if (ap !== bp) return (ap < bp ? -1 : 1) * dir;
                const an = normalize(a.dataset.nombre || '');
                const bn = normalize(b.dataset.nombre || '');
                return an.localeCompare(bn, 'es', { sensitivity: 'base' });
            });
            tbody.innerHTML = '';
            for (const tr of dataRows) tbody.appendChild(tr);
            if (emptyRow) tbody.appendChild(emptyRow);
        };
        const applyFiltroAnual = () => {
            if (!tablaListadoAnual) return;
            const q = normalize(qAnual ? qAnual.value : '');
            const selectedCursoId = cursoAnual && cursoAnual.value ? Number(cursoAnual.value) : null;
            const rows = Array.from(tablaListadoAnual.querySelectorAll('tbody tr'));
            let shown = 0;
            for (const tr of rows) {
                const colspan = tr.querySelector('td[colspan]');
                if (colspan) {
                    tr.style.display = 'none';
                    continue;
                }
                const nombre = normalize(tr.dataset.nombre || tr.children?.[0]?.textContent || '');
                const okQ = !q || nombre.includes(q);
                const rowCursoId = tr.dataset.cursoId ? Number(tr.dataset.cursoId) : null;
                const okC = !(Number.isFinite(selectedCursoId) && selectedCursoId > 0) || (Number.isFinite(rowCursoId) && rowCursoId === selectedCursoId);
                const visible = okQ && okC;
                tr.style.display = visible ? '' : 'none';
                if (visible) shown += 1;
            }
            if (anualCount) anualCount.textContent = String(shown);
            const emptyRow = tablaListadoAnual.querySelector('tbody tr td[colspan]');
            if (emptyRow) {
                emptyRow.parentElement.style.display = shown === 0 ? '' : 'none';
            }

            const tablaDetalleCurso = document.getElementById('tablaDetalleCurso');
            if (tablaDetalleCurso) {
                const rowsDetalle = Array.from(tablaDetalleCurso.querySelectorAll('tbody tr'));
                for (const tr of rowsDetalle) {
                    const colspan = tr.querySelector('td[colspan]');
                    if (colspan) continue;
                    const nombre = normalize(tr.dataset.nombre || tr.children?.[0]?.textContent || '');
                    const okQ = !q || nombre.includes(q);
                    tr.style.display = okQ ? '' : 'none';
                }
            }
        };
        let filtroAnualT = null;
        const scheduleFiltroAnual = () => {
            if (filtroAnualT) clearTimeout(filtroAnualT);
            filtroAnualT = setTimeout(applyFiltroAnual, 120);
        };

        if (anioAlumno) {
            anioAlumno.addEventListener('change', function () {
                clearReporte();
                const url = new URL(window.location.href);
                url.searchParams.set('vista', 'estudiante');
                if (this.value) {
                    url.searchParams.set('anio', this.value);
                } else {
                    url.searchParams.delete('anio');
                }
                url.searchParams.delete('alumno_id');
                url.searchParams.delete('curso_id');
                window.location.href = url.toString();
            });
        }
        if (cursoAlumno && anioAlumno) {
            cursoAlumno.addEventListener('change', function () {
                clearReporte();
                const url = new URL(window.location.href);
                url.searchParams.set('vista', 'estudiante');
                if (anioAlumno.value) {
                    url.searchParams.set('anio', anioAlumno.value);
                }
                if (this.value) {
                    url.searchParams.set('curso_id', this.value);
                } else {
                    url.searchParams.delete('curso_id');
                }
                url.searchParams.delete('alumno_id');
                window.location.href = url.toString();
            });
        }
        if (anioDash) {
            anioDash.addEventListener('change', function () {
                const url = new URL(window.location.href);
                url.searchParams.set('vista', 'dashboard');
                if (this.value) {
                    url.searchParams.set('anio', this.value);
                } else {
                    url.searchParams.delete('anio');
                }
                url.searchParams.delete('curso_id');
                window.location.href = url.toString();
            });
        }
        if (anioAnual) {
            anioAnual.addEventListener('change', function () {
                const url = new URL(window.location.href);
                url.searchParams.set('vista', 'anual_2025');
                if (this.value) {
                    url.searchParams.set('anio', this.value);
                } else {
                    url.searchParams.delete('anio');
                }
                if (cursoAnual && cursoAnual.value) {
                    url.searchParams.set('curso_anual', cursoAnual.value);
                } else {
                    url.searchParams.delete('curso_anual');
                }
                if (qAnual && qAnual.value) {
                    url.searchParams.set('q', qAnual.value);
                } else {
                    url.searchParams.delete('q');
                }
                if (ordenAnual && ordenAnual.value) {
                    url.searchParams.set('orden', ordenAnual.value);
                } else {
                    url.searchParams.delete('orden');
                }
                window.location.href = url.toString();
            });
        }
        if (cursoAnual) {
            cursoAnual.addEventListener('change', function () {
                sortListadoAnual();
                applyFiltroAnual();
            });
        }
        if (ordenAnual) {
            ordenAnual.addEventListener('change', function () {
                sortListadoAnual();
                applyFiltroAnual();
            });
        }
        if (qAnual) {
            qAnual.addEventListener('input', () => {
                scheduleFiltroAnual();
            });
        }
        if (tablaListadoAnual) {
            sortListadoAnual();
            applyFiltroAnual();
        }

        const anualExportPdf = document.getElementById('anualExportPdf');
        const exportPdfAnual = async (ev) => {
            if (ev) ev.preventDefault();
            if (!anualExportPdf) return;
            const anio = Number((anioAnual && anioAnual.value) ? anioAnual.value : (anualExportPdf.dataset.anio || ''));
            if (!(Number.isFinite(anio) && anio > 0)) return;
            const cursoId = cursoAnual && cursoAnual.value ? Number(cursoAnual.value) : null;
            const q = qAnual ? String(qAnual.value || '').trim() : '';
            const orden = ordenAnual ? String(ordenAnual.value || 'desc') : 'desc';

            anualExportPdf.disabled = true;
            mostrarIndicadorCarga('Generando PDF...');
            try {
                const params = new URLSearchParams({ tipo: 'resumen_anual', anio: String(anio), orden: orden === 'asc' ? 'asc' : 'desc' });
                if (Number.isFinite(cursoId) && cursoId > 0) params.set('curso_id', String(cursoId));
                if (q) params.set('q', q);
                const url = `reportes_actitudinales_pdf.php?${params.toString()}`;
                const res = await fetch(url, { headers: { 'Accept': 'application/pdf' } });
                const contentType = (res.headers.get('content-type') || '').toLowerCase();
                if (!res.ok) {
                    const txt = await res.text().catch(() => '');
                    throw new Error(txt || 'No se pudo generar el PDF');
                }
                if (!contentType.includes('application/pdf')) {
                    const txt = await res.text().catch(() => '');
                    throw new Error(txt || 'Respuesta inesperada al generar el PDF');
                }
                const blob = await res.blob();
                const href = URL.createObjectURL(blob);
                mostrarPdfEnModal(
                    href,
                    `Resumen anual (${anio})`,
                    `resumen_anual_actitudinal_${anio}${Number.isFinite(cursoId) && cursoId > 0 ? `_curso_${cursoId}` : ''}.pdf`
                );
            } catch (e) {
                alert((e && e.message) ? e.message : 'No se pudo generar el PDF');
            } finally {
                ocultarIndicadorCarga();
                anualExportPdf.disabled = false;
            }
        };
        if (anualExportPdf) anualExportPdf.addEventListener('click', exportPdfAnual);

        const detalleCursoExportPdf = document.getElementById('detalleCursoExportPdf');
        const exportPdfDetalleCurso = async (ev) => {
            if (ev) ev.preventDefault();
            if (!detalleCursoExportPdf) return;
            const anio = Number(detalleCursoExportPdf.dataset.anio || (anioAnual && anioAnual.value) || '');
            const cursoId = Number(detalleCursoExportPdf.dataset.cursoId || detalleCursoExportPdf.dataset.cursoid || '');
            if (!(Number.isFinite(anio) && anio > 0 && Number.isFinite(cursoId) && cursoId > 0)) return;
            const q = qAnual ? String(qAnual.value || '').trim() : '';

            detalleCursoExportPdf.disabled = true;
            mostrarIndicadorCarga('Generando PDF...');
            try {
                const params = new URLSearchParams({ tipo: 'detalle_curso_asignaturas', anio: String(anio), curso_id: String(cursoId) });
                if (q) params.set('q', q);
                const url = `reportes_actitudinales_pdf.php?${params.toString()}`;
                const res = await fetch(url, { headers: { 'Accept': 'application/pdf' } });
                const contentType = (res.headers.get('content-type') || '').toLowerCase();
                if (!res.ok) {
                    const txt = await res.text().catch(() => '');
                    throw new Error(txt || 'No se pudo generar el PDF');
                }
                if (!contentType.includes('application/pdf')) {
                    const txt = await res.text().catch(() => '');
                    throw new Error(txt || 'Respuesta inesperada al generar el PDF');
                }
                const blob = await res.blob();
                const href = URL.createObjectURL(blob);
                mostrarPdfEnModal(
                    href,
                    `Detalle por asignaturas (${anio})`,
                    `detalle_asignaturas_${anio}_curso_${cursoId}.pdf`
                );
            } catch (e) {
                alert((e && e.message) ? e.message : 'No se pudo generar el PDF');
            } finally {
                ocultarIndicadorCarga();
                detalleCursoExportPdf.disabled = false;
            }
        };
        if (detalleCursoExportPdf) detalleCursoExportPdf.addEventListener('click', exportPdfDetalleCurso);

        const comparativaAnioA = document.getElementById('comparativaAnioA');
        const comparativaAnioB = document.getElementById('comparativaAnioB');
        const comparativaCursoA = document.getElementById('comparativaCursoA');
        const comparativaCursoB = document.getElementById('comparativaCursoB');

        const loadCursosComparativa = async (anio, selectEl) => {
            if (!selectEl) return;
            const n = Number(anio || '');
            if (!(Number.isFinite(n) && n > 0)) {
                setSelectSingle(selectEl, '', 'Sin comparar', false);
                return;
            }
            setSelectSingle(selectEl, '', 'Cargando cursos...', true);
            const url = `reportes_actitudinales.php?api=cursos&anio=${encodeURIComponent(n)}`;
            const { ok, data } = await fetchJson(url);
            const cursos = ok && data && data.ok ? (data.cursos || []) : [];
            if (!cursos.length) {
                setSelectSingle(selectEl, '', 'Sin cursos para el año', true);
                return;
            }
            selectEl.disabled = false;
            setSelectOptions(
                selectEl,
                cursos,
                'Sin comparar',
                (c) => c.id_curso,
                (c) => c.nombre
            );
        };

        if (comparativaAnioA && comparativaCursoA) {
            comparativaAnioA.addEventListener('change', function () {
                comparativaCursoA.value = '';
                loadCursosComparativa(this.value, comparativaCursoA);
            });
            loadCursosComparativa(comparativaAnioA.value, comparativaCursoA);
        }
        if (comparativaAnioB && comparativaCursoB) {
            comparativaAnioB.addEventListener('change', function () {
                comparativaCursoB.value = '';
                loadCursosComparativa(this.value, comparativaCursoB);
            });
            loadCursosComparativa(comparativaAnioB.value, comparativaCursoB);
        }
    })();
</script>

<?php include 'includes/footer.php'; ?>
