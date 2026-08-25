<?php
session_start();
$pagina = 'portal';

if (!isset($_SESSION['user_id'])) {
    header('Location: index.php');
    exit;
}

$rolActivo = isset($_SESSION['rol_activo']) ? (int)$_SESSION['rol_activo'] : 0;
if ($rolActivo > 0) {
    $_SESSION['id_rol'] = $rolActivo;
    $_SESSION['rol'] = $rolActivo;
}

$rol = (int)($_SESSION['id_rol'] ?? 0);
if (!in_array($rol, [4, 5], true)) {
    header('Location: dashboard.php');
    exit;
}

require_once '../config/database.php';

function act_mes_num_sql_portal(string $alias = 'ea'): string {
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

function act_rut_norm_sql(string $col): string {
    return "REPLACE(REPLACE(REPLACE(UPPER(TRIM({$col})), '.', ''), '-', ''), ' ', '')";
}

function act_rut_limpio(string $value): string {
    $value = strtoupper(trim((string)$value));
    $value = preg_replace('/[^0-9K]/', '', $value);
    if ($value === null) $value = '';
    return trim((string)$value);
}

function act_month_label_short(int $m): string {
    switch ($m) {
        case 1: return 'Ene';
        case 2: return 'Feb';
        case 3: return 'Mar';
        case 4: return 'Abr';
        case 5: return 'May';
        case 6: return 'Jun';
        case 7: return 'Jul';
        case 8: return 'Ago';
        case 9: return 'Sep';
        case 10: return 'Oct';
        case 11: return 'Nov';
        case 12: return 'Dic';
        default: return (string)$m;
    }
}

function act_fullname(array $row, string $nKey = 'nombres', string $aKey = 'apellidos'): string {
    $n = trim((string)($row[$nKey] ?? ''));
    $a = trim((string)($row[$aKey] ?? ''));
    $name = trim($n . ' ' . $a);
    return $name !== '' ? $name : '—';
}

$vista = isset($_GET['vista']) ? (string)$_GET['vista'] : '';
$vistasPermitidas = ['evaluaciones', 'evolucion', 'observaciones', 'perfil', 'estudiantes'];
if ($vista !== '' && !in_array($vista, $vistasPermitidas, true)) {
    $vista = '';
}

$flashOk = '';
$flashError = '';

try {
    $db = getDatabaseConnection();
    $anioActivo = (int)getActiveAcademicYear($db);
    $anio = filter_input(INPUT_GET, 'anio', FILTER_VALIDATE_INT, ['options' => ['min_range' => 2000, 'max_range' => 2100]]);
    $anio = $anio ? (int)$anio : $anioActivo;

    $userId = (int)$_SESSION['user_id'];
    $tableExists = static function (PDO $db, string $table): bool {
        static $cache = [];
        $k = strtolower($table);
        if (!array_key_exists($k, $cache)) {
            $cache[$k] = dbTableExists($db, $table);
        }
        return (bool)$cache[$k];
    };
    $colExists = static function (PDO $db, string $table, string $col): bool {
        static $cache = [];
        $k = strtolower($table . '.' . $col);
        if (!array_key_exists($k, $cache)) {
            $cache[$k] = dbColumnExists($db, $table, $col);
        }
        return (bool)$cache[$k];
    };
    $anioLectivoId = null;
    if ($anio >= 2000 && $anio <= 2100) {
        ensureAnioLectivoSchema($db);
        $anioLectivoId = getAcademicYearId($db, $anio);
        if (!$anioLectivoId && $tableExists($db, 'anios_lectivos')) {
            try {
                $stInsAnio = $db->prepare("INSERT INTO anios_lectivos (anio, nombre, activo) VALUES (:anio, :nombre, 0)");
                $stInsAnio->execute([':anio' => $anio, ':nombre' => (string)$anio]);
            } catch (Throwable $e) {
            }
            $anioLectivoId = getAcademicYearId($db, $anio);
        }
        $anioLectivoId = $anioLectivoId ? (int)$anioLectivoId : null;
    }
    $usarMatriculas = $anioLectivoId ? $tableExists($db, 'matriculas') : false;
    $hasEvalAlumnos = $tableExists($db, 'evaluaciones_alumnos');

    $userRow = [];
    try {
        $cols = "id_usuario, username, email, rut, rut_limpio";
        if ($colExists($db, 'usuarios', 'imagen_perfil')) {
            $cols .= ", imagen_perfil";
        }
        if ($colExists($db, 'usuarios', 'id_alumno')) {
            $cols .= ", id_alumno";
        }
        $stUser = $db->prepare("SELECT {$cols} FROM usuarios WHERE id_usuario = :id LIMIT 1");
        $stUser->execute([':id' => $userId]);
        $userRow = $stUser->fetch(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) {
        $userRow = [];
    }
    if (isset($userRow['imagen_perfil'])) {
        $img = trim((string)$userRow['imagen_perfil']);
        $_SESSION['imagen_perfil'] = $img !== '' ? $img : 'user_1.png';
    } elseif (!isset($_SESSION['imagen_perfil']) || trim((string)$_SESSION['imagen_perfil']) === '') {
        $_SESSION['imagen_perfil'] = 'user_1.png';
    }

    if ($vista === 'perfil' && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && (string)($_POST['action'] ?? '') === 'change_password') {
        $newPass = (string)($_POST['new_password'] ?? '');
        $confirm = (string)($_POST['confirm_password'] ?? '');
        if ($newPass !== $confirm) {
            throw new Exception('Las contraseñas no coinciden');
        }
        if (strlen($newPass) < 6) {
            throw new Exception('La contraseña debe tener al menos 6 caracteres');
        }
        $hash = password_hash($newPass, PASSWORD_DEFAULT);

        $hasCambio = $colExists($db, 'usuarios', 'cambio_password');
        $sql = $hasCambio
            ? "UPDATE usuarios SET password = :p, cambio_password = 0 WHERE id_usuario = :id"
            : "UPDATE usuarios SET password = :p WHERE id_usuario = :id";
        $stUp = $db->prepare($sql);
        $stUp->execute([':p' => $hash, ':id' => $userId]);
        $flashOk = 'Contraseña actualizada';
    }

    $alumnoId = 0;
    $alumno = null;
    $apoderado = null;
    $apoderadoId = 0;
    $alumnosApoderado = [];

    if ($rol === 4) {
        $idAlumnoUsuario = isset($userRow['id_alumno']) ? (int)$userRow['id_alumno'] : 0;
        if ($idAlumnoUsuario > 0) {
            if ($usarMatriculas) {
                $stAlById = $db->prepare("
                    SELECT
                        a.id_alumno, a.nombres, a.apellidos, a.rut,
                        COALESCE(m.id_curso, a.id_curso) AS id_curso,
                        c.nombre AS curso_nombre
                    FROM alumnos a
                    LEFT JOIN matriculas m ON m.id_alumno = a.id_alumno AND m.id_anio_lectivo = :anio_lectivo
                    LEFT JOIN cursos c ON c.id_curso = COALESCE(m.id_curso, a.id_curso)
                    WHERE a.id_alumno = :id
                    LIMIT 1
                ");
                $stAlById->execute([':id' => $idAlumnoUsuario, ':anio_lectivo' => (int)$anioLectivoId]);
            } else {
                $stAlById = $db->prepare("
                    SELECT a.id_alumno, a.nombres, a.apellidos, a.rut, a.id_curso, c.nombre AS curso_nombre
                    FROM alumnos a
                    LEFT JOIN cursos c ON c.id_curso = a.id_curso
                    WHERE a.id_alumno = :id
                    LIMIT 1
                ");
                $stAlById->execute([':id' => $idAlumnoUsuario]);
            }
            $alumno = $stAlById->fetch(PDO::FETCH_ASSOC) ?: null;
        }
        if (!$alumno) {
            if ($usarMatriculas) {
                $stAl = $db->prepare("
                    SELECT
                        a.id_alumno, a.nombres, a.apellidos, a.rut,
                        COALESCE(m.id_curso, a.id_curso) AS id_curso,
                        c.nombre AS curso_nombre
                    FROM alumnos a
                    LEFT JOIN matriculas m ON m.id_alumno = a.id_alumno AND m.id_anio_lectivo = :anio_lectivo
                    LEFT JOIN cursos c ON c.id_curso = COALESCE(m.id_curso, a.id_curso)
                    WHERE a.id_usuario = :uid
                    LIMIT 1
                ");
                $stAl->execute([':uid' => $userId, ':anio_lectivo' => (int)$anioLectivoId]);
            } else {
                $stAl = $db->prepare("
                    SELECT a.id_alumno, a.nombres, a.apellidos, a.rut, a.id_curso, c.nombre AS curso_nombre
                    FROM alumnos a
                    LEFT JOIN cursos c ON c.id_curso = a.id_curso
                    WHERE a.id_usuario = :uid
                    LIMIT 1
                ");
                $stAl->execute([':uid' => $userId]);
            }
            $alumno = $stAl->fetch(PDO::FETCH_ASSOC) ?: null;
        }
        if (!$alumno) {
            $cands = [];
            $rutLimpio = act_rut_limpio((string)($userRow['rut_limpio'] ?? ''));
            if ($rutLimpio !== '') $cands[] = $rutLimpio;
            $rut = act_rut_limpio((string)($userRow['rut'] ?? ''));
            if ($rut !== '') $cands[] = $rut;
            $uname = act_rut_limpio((string)($userRow['username'] ?? ''));
            if ($uname !== '') $cands[] = $uname;
            $email = (string)($userRow['email'] ?? '');
            if ($email !== '' && strpos($email, '@') !== false) {
                $email = explode('@', $email, 2)[0] ?? '';
            }
            $emailRut = act_rut_limpio($email);
            if ($emailRut !== '') $cands[] = $emailRut;

            $cands = array_values(array_unique(array_filter($cands, static function ($v) { return strlen((string)$v) >= 7; })));
            foreach ($cands as $rutKey) {
                $rutKey = strtoupper((string)$rutKey);
                if ($usarMatriculas) {
                    $stAlt = $db->prepare("
                        SELECT
                            a.id_alumno, a.nombres, a.apellidos, a.rut,
                            COALESCE(m.id_curso, a.id_curso) AS id_curso,
                            c.nombre AS curso_nombre
                        FROM alumnos a
                        LEFT JOIN matriculas m ON m.id_alumno = a.id_alumno AND m.id_anio_lectivo = :anio_lectivo
                        LEFT JOIN cursos c ON c.id_curso = COALESCE(m.id_curso, a.id_curso)
                        WHERE a.rut IS NOT NULL AND :rut = " . act_rut_norm_sql('a.rut') . "
                        LIMIT 1
                    ");
                    $stAlt->execute([':rut' => $rutKey, ':anio_lectivo' => (int)$anioLectivoId]);
                } else {
                    $stAlt = $db->prepare("
                        SELECT a.id_alumno, a.nombres, a.apellidos, a.rut, a.id_curso, c.nombre AS curso_nombre
                        FROM alumnos a
                        LEFT JOIN cursos c ON c.id_curso = a.id_curso
                        WHERE a.rut IS NOT NULL AND :rut = " . act_rut_norm_sql('a.rut') . "
                        LIMIT 1
                    ");
                    $stAlt->execute([':rut' => $rutKey]);
                }
                $alumno = $stAlt->fetch(PDO::FETCH_ASSOC) ?: null;
                if ($alumno) break;
            }
        }
        $alumnoId = (int)($alumno['id_alumno'] ?? 0);
    } else {
        if ($tableExists($db, 'apoderados')) {
            $hasApUser = $colExists($db, 'apoderados', 'id_usuario');
            if ($hasApUser) {
                $stAp = $db->prepare("SELECT * FROM apoderados WHERE id_usuario = :uid LIMIT 1");
                $stAp->execute([':uid' => $userId]);
                $apoderado = $stAp->fetch(PDO::FETCH_ASSOC) ?: null;
            }
            if (!$apoderado) {
                $cands = [];
                $rutLimpio = act_rut_limpio((string)($userRow['rut_limpio'] ?? ''));
                if ($rutLimpio !== '') $cands[] = $rutLimpio;
                $rut = act_rut_limpio((string)($userRow['rut'] ?? ''));
                if ($rut !== '') $cands[] = $rut;
                $uname = act_rut_limpio((string)($userRow['username'] ?? ''));
                if ($uname !== '') $cands[] = $uname;
                $email = (string)($userRow['email'] ?? '');
                if ($email !== '' && strpos($email, '@') !== false) {
                    $email = explode('@', $email, 2)[0] ?? '';
                }
                $emailRut = act_rut_limpio($email);
                if ($emailRut !== '') $cands[] = $emailRut;

                $cands = array_values(array_unique(array_filter($cands, static function ($v) { return strlen((string)$v) >= 7; })));
                if (!empty($cands) && $colExists($db, 'apoderados', 'rut')) {
                    foreach ($cands as $rutKey) {
                        $rutKey = strtoupper((string)$rutKey);
                        $stAp = $db->prepare("SELECT * FROM apoderados WHERE rut IS NOT NULL AND :rut = " . act_rut_norm_sql('rut') . " LIMIT 1");
                        $stAp->execute([':rut' => $rutKey]);
                        $apoderado = $stAp->fetch(PDO::FETCH_ASSOC) ?: null;
                        if ($apoderado) break;
                    }
                }
            }
        }

        $apoderadoId = (int)($apoderado['id_apoderado'] ?? 0);

        if ($apoderadoId > 0 && $tableExists($db, 'alumno_apoderado')) {
            $hasEstado = $colExists($db, 'alumnos', 'estado');
            $condEstado = $hasEstado ? " AND a.estado = 1" : "";
            if ($usarMatriculas) {
                $stKids = $db->prepare("
                    SELECT
                        a.id_alumno, a.nombres, a.apellidos, a.rut,
                        c.nombre AS curso_nombre
                    FROM alumno_apoderado aa
                    INNER JOIN alumnos a ON a.id_alumno = aa.id_alumno
                    LEFT JOIN matriculas m ON m.id_alumno = a.id_alumno AND m.id_anio_lectivo = :anio_lectivo
                    LEFT JOIN cursos c ON c.id_curso = COALESCE(m.id_curso, a.id_curso)
                    WHERE aa.id_apoderado = :id
                    {$condEstado}
                    ORDER BY a.apellidos, a.nombres
                ");
                $stKids->execute([':id' => $apoderadoId, ':anio_lectivo' => (int)$anioLectivoId]);
            } else {
                $stKids = $db->prepare("
                    SELECT a.id_alumno, a.nombres, a.apellidos, a.rut, c.nombre AS curso_nombre
                    FROM alumno_apoderado aa
                    INNER JOIN alumnos a ON a.id_alumno = aa.id_alumno
                    LEFT JOIN cursos c ON c.id_curso = a.id_curso
                    WHERE aa.id_apoderado = :id
                    {$condEstado}
                    ORDER BY a.apellidos, a.nombres
                ");
                $stKids->execute([':id' => $apoderadoId]);
            }
            $alumnosApoderado = $stKids->fetchAll(PDO::FETCH_ASSOC) ?: [];
        }

        $requestedAlumnoId = filter_input(INPUT_GET, 'estudiante_id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0;
        $sessionAlumnoId = isset($_SESSION['apoderado_alumno_activo']) ? (int)$_SESSION['apoderado_alumno_activo'] : 0;

        $allowedIds = array_fill_keys(array_map(static function ($r) { return (int)($r['id_alumno'] ?? 0); }, $alumnosApoderado), true);
        $pick = 0;
        if ($requestedAlumnoId > 0 && isset($allowedIds[$requestedAlumnoId])) {
            $pick = $requestedAlumnoId;
        } elseif ($sessionAlumnoId > 0 && isset($allowedIds[$sessionAlumnoId])) {
            $pick = $sessionAlumnoId;
        } elseif (!empty($alumnosApoderado)) {
            $pick = (int)($alumnosApoderado[0]['id_alumno'] ?? 0);
        }
        if ($pick > 0) {
            $_SESSION['apoderado_alumno_activo'] = $pick;
        }
        $alumnoId = $pick;
        foreach ($alumnosApoderado as $k) {
            if ((int)($k['id_alumno'] ?? 0) === $alumnoId) {
                $alumno = $k;
                break;
            }
        }
    }

    if ($rol === 4 && $alumnoId <= 0) {
        throw new Exception('No se encontró un estudiante asociado a este usuario.');
    }
    if ($rol === 5 && $alumnoId <= 0) {
        throw new Exception('No hay estudiantes asociados a este apoderado.');
    }
    if ($alumnoId > 0 && is_array($alumno)) {
        $cursoIdDelAnio = null;
        if ($anioLectivoId && $usarMatriculas) {
            $stMC = $db->prepare("SELECT id_curso FROM matriculas WHERE id_alumno = :id AND id_anio_lectivo = :anio LIMIT 1");
            $stMC->execute([':id' => (int)$alumnoId, ':anio' => (int)$anioLectivoId]);
            $cursoIdDelAnio = (int)($stMC->fetchColumn() ?: 0);
            if ($cursoIdDelAnio <= 0) $cursoIdDelAnio = null;
        }
        if (!$cursoIdDelAnio && $hasEvalAlumnos) {
            $stCE = $db->prepare("
                SELECT ea.id_curso
                FROM evaluaciones_alumnos ea
                WHERE ea.id_alumno = :id
                  AND ea.anio = :anio
                GROUP BY ea.id_curso
                ORDER BY COUNT(*) DESC
                LIMIT 1
            ");
            $stCE->execute([':id' => (int)$alumnoId, ':anio' => (int)$anio]);
            $cursoIdDelAnio = (int)($stCE->fetchColumn() ?: 0);
            if ($cursoIdDelAnio <= 0) $cursoIdDelAnio = null;
        }
        if ($cursoIdDelAnio) {
            $stCN = $db->prepare("SELECT nombre FROM cursos WHERE id_curso = :id LIMIT 1");
            $stCN->execute([':id' => (int)$cursoIdDelAnio]);
            $cursoNombreDelAnio = (string)($stCN->fetchColumn() ?: '');
            if ($cursoNombreDelAnio !== '') {
                $alumno['id_curso'] = (int)$cursoIdDelAnio;
                $alumno['curso_nombre'] = $cursoNombreDelAnio;
            }
        }
    }

    $stats = [
        'promedio' => null,
        'evaluaciones' => 0,
        'ultima_fecha' => null,
        'ultima_asignatura' => null,
        'ultima_nota' => null,
        'indicador_fuerte' => null,
        'indicador_debil' => null,
    ];

    $stStats = $db->prepare("
        SELECT AVG(ea.promedio_final) AS prom, COUNT(*) AS cnt
        FROM evaluaciones_alumnos ea
        WHERE ea.id_alumno = :alumno
          AND ea.anio = :anio
    ");
    $stStats->execute([':alumno' => $alumnoId, ':anio' => $anio]);
    $rowStats = $stStats->fetch(PDO::FETCH_ASSOC) ?: [];
    $stats['promedio'] = $rowStats['prom'] !== null ? (float)$rowStats['prom'] : null;
    $stats['evaluaciones'] = (int)($rowStats['cnt'] ?? 0);

    $stLast = $db->prepare("
        SELECT ea.fecha_evaluacion, ea.promedio_final, asig.nombre AS asignatura
        FROM evaluaciones_alumnos ea
        LEFT JOIN asignaturas asig ON asig.id_asignatura = ea.id_asignatura
        WHERE ea.id_alumno = :alumno
          AND ea.anio = :anio
        ORDER BY ea.fecha_evaluacion DESC, ea.id DESC
        LIMIT 1
    ");
    $stLast->execute([':alumno' => $alumnoId, ':anio' => $anio]);
    $last = $stLast->fetch(PDO::FETCH_ASSOC) ?: null;
    if ($last) {
        $stats['ultima_fecha'] = (string)($last['fecha_evaluacion'] ?? '');
        $stats['ultima_asignatura'] = (string)($last['asignatura'] ?? '');
        $stats['ultima_nota'] = $last['promedio_final'] !== null ? (float)$last['promedio_final'] : null;
    }

    $nEval = (int)($stats['evaluaciones'] ?? 0);

    $indicadoresNotas = [];
    if ($nEval > 0 && $tableExists($db, 'indicadores') && $tableExists($db, 'descriptores') && $tableExists($db, 'evaluaciones_descriptores')) {
        $stTot = $db->query("
            SELECT i.id AS indicador_id, i.descripcion AS indicador, COUNT(d.id) AS total_desc
            FROM indicadores i
            LEFT JOIN descriptores d ON d.indicator_id = i.id
            GROUP BY i.id, i.descripcion
            ORDER BY i.id
        ");
        $tot = $stTot->fetchAll(PDO::FETCH_ASSOC) ?: [];

        $stSel = $db->prepare("
            SELECT d.indicator_id AS indicador_id, COUNT(*) AS seleccionados
            FROM evaluaciones_descriptores ed
            INNER JOIN evaluaciones_alumnos ea ON ea.id = ed.id_evaluacion
            INNER JOIN descriptores d ON d.id = ed.id_descriptor
            WHERE ea.id_alumno = :alumno
              AND ea.anio = :anio
              AND ed.estado = 1
            GROUP BY d.indicator_id
        ");
        $stSel->execute([':alumno' => $alumnoId, ':anio' => $anio]);
        $selRows = $stSel->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $selMap = [];
        foreach ($selRows as $r) {
            $selMap[(int)$r['indicador_id']] = (int)$r['seleccionados'];
        }

        foreach ($tot as $r) {
            $iid = (int)($r['indicador_id'] ?? 0);
            if ($iid <= 0) continue;
            $totalDesc = (int)($r['total_desc'] ?? 0);
            $seleccionados = (int)($selMap[$iid] ?? 0);
            $pct = 0.0;
            if ($totalDesc > 0) {
                $pct = $seleccionados / max(1, ($totalDesc * $nEval));
            }
            $nota = 1.0 + ($pct * 6.0);
            $indicadoresNotas[] = [
                'indicador_id' => $iid,
                'indicador' => (string)($r['indicador'] ?? ''),
                'nota' => round($nota, 1),
            ];
        }

        usort($indicadoresNotas, static function ($a, $b) {
            $cmp = ((float)$b['nota'] <=> (float)$a['nota']);
            if ($cmp !== 0) return $cmp;
            return strcmp((string)$a['indicador'], (string)$b['indicador']);
        });
        if (!empty($indicadoresNotas)) {
            $stats['indicador_fuerte'] = (string)$indicadoresNotas[0]['indicador'];
            $stats['indicador_debil'] = (string)$indicadoresNotas[count($indicadoresNotas) - 1]['indicador'];
        }
    }

    $filtMes = filter_input(INPUT_GET, 'mes', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 12]]);
    $filtAsig = filter_input(INPUT_GET, 'asignatura_id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $mes = $filtMes ? (int)$filtMes : 0;
    $asigId = $filtAsig ? (int)$filtAsig : 0;

    $asignaturasDisponibles = [];
    if ($vista === 'evaluaciones') {
        try {
            $stAsig = $db->prepare("
                SELECT DISTINCT asig.id_asignatura, asig.nombre
                FROM evaluaciones_alumnos ea
                INNER JOIN asignaturas asig ON asig.id_asignatura = ea.id_asignatura
                WHERE ea.id_alumno = :alumno
                  AND ea.anio = :anio
                ORDER BY asig.nombre
            ");
            $stAsig->execute([':alumno' => $alumnoId, ':anio' => $anio]);
            $asignaturasDisponibles = $stAsig->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable $e) {
            $asignaturasDisponibles = [];
        }
    }

    $evaluaciones = [];
    if (in_array($vista, ['evaluaciones', 'observaciones'], true)) {
        $params = [':alumno' => $alumnoId, ':anio' => $anio];
        $where = "WHERE ea.id_alumno = :alumno AND ea.anio = :anio";
        if ($mes > 0) {
            $where .= " AND " . act_mes_num_sql_portal('ea') . " = :mes";
            $params[':mes'] = $mes;
        }
        if ($asigId > 0) {
            $where .= " AND ea.id_asignatura = :asig";
            $params[':asig'] = $asigId;
        }

        $hasIdProfesor = $colExists($db, 'evaluaciones_alumnos', 'id_profesor');
        $sqlDoc = $hasIdProfesor ? "LEFT JOIN profesores p ON p.id_profesor = ea.id_profesor" : "";
        $sqlDocSel = $hasIdProfesor ? "CONCAT_WS(' ', p.nombres, p.apellidos) AS docente," : "NULL AS docente,";

        $stEval = $db->prepare("
            SELECT
                ea.id,
                ea.fecha_evaluacion,
                ea.mes,
                ea.anio,
                ea.promedio_final,
                ea.observacion_original,
                ea.observacion_final,
                {$sqlDocSel}
                asig.nombre AS asignatura,
                COALESCE(ind.indicadores_cnt, 0) AS indicadores_cnt
            FROM evaluaciones_alumnos ea
            LEFT JOIN asignaturas asig ON asig.id_asignatura = ea.id_asignatura
            {$sqlDoc}
            LEFT JOIN (
                SELECT ed2.id_evaluacion, COUNT(DISTINCT d2.indicator_id) AS indicadores_cnt
                FROM evaluaciones_descriptores ed2
                INNER JOIN descriptores d2 ON d2.id = ed2.id_descriptor
                WHERE ed2.estado = 1
                GROUP BY ed2.id_evaluacion
            ) ind ON ind.id_evaluacion = ea.id
            {$where}
            ORDER BY ea.fecha_evaluacion DESC, ea.id DESC
            LIMIT 200
        ");
        $stEval->execute($params);
        $evaluaciones = $stEval->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    $mensualLabels = [];
    $mensualSeries = [];
    if ($vista === 'evolucion') {
        $stMensual = $db->prepare("
            SELECT " . act_mes_num_sql_portal('ea') . " AS mes_num, AVG(ea.promedio_final) AS prom
            FROM evaluaciones_alumnos ea
            WHERE ea.id_alumno = :alumno
              AND ea.anio = :anio
            GROUP BY mes_num
            HAVING mes_num IS NOT NULL
            ORDER BY mes_num
        ");
        $stMensual->execute([':alumno' => $alumnoId, ':anio' => $anio]);
        foreach (($stMensual->fetchAll(PDO::FETCH_ASSOC) ?: []) as $r) {
            $mn = (int)($r['mes_num'] ?? 0);
            if ($mn < 1 || $mn > 12) continue;
            $mensualLabels[] = act_month_label_short($mn);
            $mensualSeries[] = $r['prom'] !== null ? round((float)$r['prom'], 1) : null;
        }
    }

} catch (Throwable $e) {
    $flashError = $e->getMessage() !== '' ? $e->getMessage() : 'Ocurrió un error al cargar el portal.';
}
?>

<?php include 'includes/header.php'; ?>
<?php include 'includes/navbar.php'; ?>

<main class="admin-main">
    <div class="container-fluid">
        <div class="page-header">
            <div class="page-block">
                <div class="row align-items-center">
                    <div class="col-12">
                        <div class="page-header-title d-flex flex-wrap align-items-center justify-content-between gap-2">
                            <h5 class="mb-0"><?php echo $rol === 4 ? 'Portal Estudiante' : 'Portal Apoderado'; ?></h5>
                            <div class="d-flex flex-wrap align-items-center gap-2">
                                <?php if ($rol === 5 && !empty($alumnosApoderado)): ?>
                                    <form method="GET" class="d-flex align-items-center gap-2">
                                        <input type="hidden" name="vista" value="<?php echo htmlspecialchars($vista, ENT_QUOTES, 'UTF-8'); ?>">
                                        <input type="hidden" name="anio" value="<?php echo (int)($anio ?? (int)date('Y')); ?>">
                                        <label for="estudianteSelect" class="small text-muted mb-0">Estudiante</label>
                                        <select class="form-select form-select-sm" id="estudianteSelect" name="estudiante_id" onchange="this.form.submit()">
                                            <?php foreach ($alumnosApoderado as $k): ?>
                                                <?php
                                                    $kidId = (int)($k['id_alumno'] ?? 0);
                                                    $kidLabel = trim((string)($k['apellidos'] ?? '') . ', ' . (string)($k['nombres'] ?? ''));
                                                    if (($k['curso_nombre'] ?? '') !== '') $kidLabel .= ' — ' . (string)$k['curso_nombre'];
                                                ?>
                                                <option value="<?php echo $kidId; ?>" <?php echo $kidId === (int)($alumnoId ?? 0) ? 'selected' : ''; ?>>
                                                    <?php echo htmlspecialchars($kidLabel, ENT_QUOTES, 'UTF-8'); ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </div>
                        <ul class="breadcrumb">
                            <li class="breadcrumb-item"><a href="<?php echo $rol === 4 || $rol === 5 ? 'portal.php' : 'dashboard.php'; ?>"><i class="bi bi-house"></i></a></li>
                            <li class="breadcrumb-item active"><?php echo $vista !== '' ? htmlspecialchars(ucfirst($vista), ENT_QUOTES, 'UTF-8') : 'Inicio'; ?></li>
                        </ul>
                    </div>
                </div>
            </div>
        </div>

        <?php if ($flashError !== ''): ?>
            <div class="alert alert-danger"><?php echo htmlspecialchars($flashError, ENT_QUOTES, 'UTF-8'); ?></div>
        <?php endif; ?>
        <?php if ($flashOk !== ''): ?>
            <div class="alert alert-success"><?php echo htmlspecialchars($flashOk, ENT_QUOTES, 'UTF-8'); ?></div>
        <?php endif; ?>

        <?php if ($flashError === ''): ?>
            <?php if ($vista === ''): ?>
                <div class="row g-3">
                    <div class="col-12">
                        <div class="card border-0 shadow-sm">
                            <div class="card-body">
                                <div class="d-flex flex-wrap align-items-start justify-content-between gap-2">
                                    <div>
                                        <div class="text-muted small"><?php echo $rol === 4 ? 'Bienvenido/a' : 'Seguimiento'; ?></div>
                                        <div class="h5 mb-1"><?php echo htmlspecialchars(act_fullname($alumno ?? []), ENT_QUOTES, 'UTF-8'); ?></div>
                                        <div class="text-muted small"><?php echo htmlspecialchars((string)($alumno['curso_nombre'] ?? '—'), ENT_QUOTES, 'UTF-8'); ?> · Año <?php echo (int)$anio; ?></div>
                                    </div>
                                    <form method="GET" class="d-flex align-items-center gap-2">
                                        <input type="hidden" name="vista" value="">
                                        <?php if ($rol === 5 && (int)($alumnoId ?? 0) > 0): ?>
                                            <input type="hidden" name="estudiante_id" value="<?php echo (int)$alumnoId; ?>">
                                        <?php endif; ?>
                                        <label class="small text-muted mb-0" for="anioSelectHome">Año</label>
                                        <select class="form-select form-select-sm" id="anioSelectHome" name="anio" onchange="this.form.submit()">
                                            <?php
                                                $anios = [(int)($anio ?? (int)date('Y')), (int)($anio ?? (int)date('Y')) - 1, (int)($anio ?? (int)date('Y')) - 2];
                                                $anios = array_values(array_unique(array_filter($anios, static function ($v) { return $v > 2000; })));
                                                rsort($anios);
                                                foreach ($anios as $yr):
                                            ?>
                                                <option value="<?php echo (int)$yr; ?>" <?php echo (int)$yr === (int)($anio ?? 0) ? 'selected' : ''; ?>>
                                                    <?php echo (int)$yr; ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </form>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="col-12 col-md-6 col-xl-3">
                        <div class="card border-0 shadow-sm h-100">
                            <div class="card-body">
                                <div class="text-muted small mb-1">Promedio actitudinal</div>
                                <div class="h3 mb-0"><?php echo $stats['promedio'] !== null ? number_format((float)$stats['promedio'], 1) : '—'; ?></div>
                            </div>
                        </div>
                    </div>
                    <div class="col-12 col-md-6 col-xl-3">
                        <div class="card border-0 shadow-sm h-100">
                            <div class="card-body">
                                <div class="text-muted small mb-1">Evaluaciones</div>
                                <div class="h3 mb-0"><?php echo (int)($stats['evaluaciones'] ?? 0); ?></div>
                            </div>
                        </div>
                    </div>
                    <div class="col-12 col-md-6 col-xl-3">
                        <div class="card border-0 shadow-sm h-100">
                            <div class="card-body">
                                <div class="text-muted small mb-1">Indicador fuerte</div>
                                <div class="fw-semibold"><?php echo htmlspecialchars((string)($stats['indicador_fuerte'] ?? '—'), ENT_QUOTES, 'UTF-8'); ?></div>
                            </div>
                        </div>
                    </div>
                    <div class="col-12 col-md-6 col-xl-3">
                        <div class="card border-0 shadow-sm h-100">
                            <div class="card-body">
                                <div class="text-muted small mb-1">A reforzar</div>
                                <div class="fw-semibold"><?php echo htmlspecialchars((string)($stats['indicador_debil'] ?? '—'), ENT_QUOTES, 'UTF-8'); ?></div>
                            </div>
                        </div>
                    </div>

                    <div class="col-12">
                        <div class="card border-0 shadow-sm">
                            <div class="card-header bg-white border-0">
                                <div class="fw-semibold">Última evaluación</div>
                            </div>
                            <div class="card-body">
                                <?php if (!empty($stats['ultima_fecha'])): ?>
                                    <div class="d-flex flex-wrap gap-3 align-items-center justify-content-between">
                                        <div>
                                            <div class="text-muted small mb-1"><?php echo htmlspecialchars((string)($stats['ultima_asignatura'] ?? '—'), ENT_QUOTES, 'UTF-8'); ?></div>
                                            <div class="fw-semibold"><?php echo htmlspecialchars((string)date('d-m-Y', strtotime((string)$stats['ultima_fecha'])), ENT_QUOTES, 'UTF-8'); ?></div>
                                        </div>
                                        <div class="text-end">
                                            <div class="text-muted small mb-1">Nota</div>
                                            <div class="h4 mb-0"><?php echo $stats['ultima_nota'] !== null ? number_format((float)$stats['ultima_nota'], 1) : '—'; ?></div>
                                        </div>
                                        <div class="d-flex gap-2">
                                            <a class="btn btn-outline-primary" href="portal.php?vista=evaluaciones<?php echo $rol === 5 ? '&estudiante_id=' . (int)$alumnoId : ''; ?>&anio=<?php echo (int)$anio; ?>">
                                                Ver evaluaciones
                                            </a>
                                            <a class="btn btn-primary" href="portal.php?vista=evolucion<?php echo $rol === 5 ? '&estudiante_id=' . (int)$alumnoId : ''; ?>&anio=<?php echo (int)$anio; ?>">
                                                Ver evolución
                                            </a>
                                        </div>
                                    </div>
                                <?php else: ?>
                                    <div class="text-muted">Aún no hay evaluaciones registradas para este año.</div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            <?php elseif ($vista === 'estudiantes' && $rol === 5): ?>
                <div class="card border-0 shadow-sm">
                    <div class="card-header bg-white border-0">
                        <div class="fw-semibold">Mis estudiantes</div>
                    </div>
                    <div class="card-body p-0">
                        <div class="table-responsive">
                            <table class="table table-hover mb-0 align-middle">
                                <thead class="table-light">
                                    <tr>
                                        <th>Estudiante</th>
                                        <th>Curso</th>
                                        <th class="text-end">Acción</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($alumnosApoderado)): ?>
                                        <tr>
                                            <td colspan="3" class="text-center text-muted py-4">No hay estudiantes asociados.</td>
                                        </tr>
                                    <?php else: ?>
                                        <?php foreach ($alumnosApoderado as $k): ?>
                                            <?php
                                                $kidId = (int)($k['id_alumno'] ?? 0);
                                                $kidName = trim((string)($k['apellidos'] ?? '') . ', ' . (string)($k['nombres'] ?? ''));
                                            ?>
                                            <tr>
                                                <td><?php echo htmlspecialchars($kidName, ENT_QUOTES, 'UTF-8'); ?></td>
                                                <td><?php echo htmlspecialchars((string)($k['curso_nombre'] ?? '—'), ENT_QUOTES, 'UTF-8'); ?></td>
                                                <td class="text-end">
                                                    <a class="btn btn-sm btn-primary" href="portal.php?estudiante_id=<?php echo $kidId; ?>&anio=<?php echo (int)$anio; ?>">
                                                        Ver detalle
                                                    </a>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            <?php elseif ($vista === 'evaluaciones'): ?>
                <div class="card border-0 shadow-sm">
                    <div class="card-header bg-white border-0">
                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                            <div class="fw-semibold"><?php echo $rol === 4 ? 'Mis evaluaciones' : 'Evaluaciones'; ?></div>
                            <form method="GET" class="d-flex flex-wrap gap-2 align-items-center">
                                <input type="hidden" name="vista" value="evaluaciones">
                                <?php if ($rol === 5 && (int)($alumnoId ?? 0) > 0): ?>
                                    <input type="hidden" name="estudiante_id" value="<?php echo (int)$alumnoId; ?>">
                                <?php endif; ?>
                                <select class="form-select form-select-sm" name="mes" onchange="this.form.submit()">
                                    <option value="">Mes</option>
                                    <?php for ($m = 1; $m <= 12; $m++): ?>
                                        <option value="<?php echo $m; ?>" <?php echo (int)($mes ?? 0) === $m ? 'selected' : ''; ?>><?php echo htmlspecialchars(act_month_label_short($m), ENT_QUOTES, 'UTF-8'); ?></option>
                                    <?php endfor; ?>
                                </select>
                                <select class="form-select form-select-sm" name="asignatura_id" onchange="this.form.submit()">
                                    <option value="">Asignatura</option>
                                    <?php foreach ($asignaturasDisponibles as $a): ?>
                                        <option value="<?php echo (int)($a['id_asignatura'] ?? 0); ?>" <?php echo (int)($asigId ?? 0) === (int)($a['id_asignatura'] ?? 0) ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars((string)($a['nombre'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <select class="form-select form-select-sm" name="anio" onchange="this.form.submit()">
                                    <?php
                                        $anios = [(int)$anio, (int)$anio - 1, (int)$anio - 2];
                                        $anios = array_values(array_unique(array_filter($anios, static function ($v) { return $v > 2000; })));
                                        rsort($anios);
                                        foreach ($anios as $yr):
                                    ?>
                                        <option value="<?php echo (int)$yr; ?>" <?php echo (int)$yr === (int)$anio ? 'selected' : ''; ?>>
                                            Año <?php echo (int)$yr; ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </form>
                        </div>
                    </div>
                    <div class="card-body p-0">
                        <div class="table-responsive">
                            <table class="table table-hover mb-0 align-middle">
                                <thead class="table-light">
                                    <tr>
                                        <th>Fecha</th>
                                        <th>Asignatura</th>
                                        <th>Mes</th>
                                        <th>Indicadores</th>
                                        <th class="text-end">Resultado</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($evaluaciones)): ?>
                                        <tr>
                                            <td colspan="5" class="text-center text-muted py-4">No hay evaluaciones para los filtros seleccionados.</td>
                                        </tr>
                                    <?php else: ?>
                                        <?php foreach ($evaluaciones as $ev): ?>
                                            <?php
                                                $fecha = (string)($ev['fecha_evaluacion'] ?? '');
                                                $fechaFmt = $fecha !== '' ? date('d-m-Y', strtotime($fecha)) : '—';
                                                $mesNum = (int)($ev['mes'] ?? 0);
                                                $mesLabel = $mesNum >= 1 && $mesNum <= 12 ? act_month_label_short($mesNum) : (string)($ev['mes'] ?? '—');
                                                $nota = $ev['promedio_final'] !== null ? (float)$ev['promedio_final'] : null;
                                                $indCnt = (int)($ev['indicadores_cnt'] ?? 0);
                                            ?>
                                            <tr>
                                                <td><?php echo htmlspecialchars((string)$fechaFmt, ENT_QUOTES, 'UTF-8'); ?></td>
                                                <td><?php echo htmlspecialchars((string)($ev['asignatura'] ?? '—'), ENT_QUOTES, 'UTF-8'); ?></td>
                                                <td><?php echo htmlspecialchars($mesLabel, ENT_QUOTES, 'UTF-8'); ?></td>
                                                <td><?php echo $indCnt > 0 ? (int)$indCnt : '—'; ?></td>
                                                <td class="text-end fw-semibold"><?php echo $nota !== null ? number_format($nota, 1) : '—'; ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            <?php elseif ($vista === 'evolucion'): ?>
                <div class="row g-3">
                    <div class="col-12 col-lg-7">
                        <div class="card border-0 shadow-sm h-100">
                            <div class="card-header bg-white border-0">
                                <div class="fw-semibold">Evolución mensual (promedio)</div>
                            </div>
                            <div class="card-body">
                                <div id="chartEvolucionMensualPortal" style="min-height: 320px;"></div>
                                <?php if (empty($mensualSeries)): ?>
                                    <div class="text-muted mt-2">Aún no hay datos suficientes para mostrar el gráfico.</div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                    <div class="col-12 col-lg-5">
                        <div class="card border-0 shadow-sm h-100">
                            <div class="card-header bg-white border-0">
                                <div class="fw-semibold">Indicadores (estimado)</div>
                            </div>
                            <div class="card-body">
                                <div id="chartIndicadoresPortal" style="min-height: 320px;"></div>
                                <?php if (empty($indicadoresNotas)): ?>
                                    <div class="text-muted mt-2">Aún no hay indicadores para mostrar.</div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
                <script src="assets/js/plugins/apexcharts.min.js"></script>
                <script>
                    (function () {
                        const hasApexCharts = typeof ApexCharts !== 'undefined';
                        const meses = <?php echo json_encode(array_values($mensualLabels ?? []), JSON_UNESCAPED_UNICODE); ?>;
                        const seriesMensual = <?php echo json_encode(array_values($mensualSeries ?? []), JSON_UNESCAPED_UNICODE); ?>;
                        const indLabels = <?php echo json_encode(array_map(static function ($r) { return (string)($r['indicador'] ?? ''); }, $indicadoresNotas ?? []), JSON_UNESCAPED_UNICODE); ?>;
                        const indSeries = <?php echo json_encode(array_map(static function ($r) { return isset($r['nota']) ? (float)$r['nota'] : null; }, $indicadoresNotas ?? []), JSON_UNESCAPED_UNICODE); ?>;

                        const elEvo = document.querySelector('#chartEvolucionMensualPortal');
                        if (hasApexCharts && elEvo && Array.isArray(seriesMensual) && seriesMensual.length) {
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

                        const elInd = document.querySelector('#chartIndicadoresPortal');
                        if (hasApexCharts && elInd && Array.isArray(indSeries) && indSeries.length) {
                            new ApexCharts(elInd, {
                                chart: { type: 'bar', height: 320, toolbar: { show: false } },
                                plotOptions: { bar: { borderRadius: 6, columnWidth: '55%' } },
                                series: [{ name: 'Nota', data: indSeries }],
                                xaxis: { categories: indLabels, labels: { rotate: -45 } },
                                yaxis: { min: 1, max: 7, tickAmount: 6 },
                                colors: ['#20c997'],
                                dataLabels: { enabled: false },
                                grid: { borderColor: 'rgba(0,0,0,0.06)' }
                            }).render();
                        }
                    })();
                </script>
            <?php elseif ($vista === 'observaciones'): ?>
                <div class="card border-0 shadow-sm">
                    <div class="card-header bg-white border-0">
                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                            <div class="fw-semibold">Observaciones</div>
                            <form method="GET" class="d-flex flex-wrap gap-2 align-items-center">
                                <input type="hidden" name="vista" value="observaciones">
                                <?php if ($rol === 5 && (int)($alumnoId ?? 0) > 0): ?>
                                    <input type="hidden" name="estudiante_id" value="<?php echo (int)$alumnoId; ?>">
                                <?php endif; ?>
                                <select class="form-select form-select-sm" name="anio" onchange="this.form.submit()">
                                    <?php
                                        $anios = [(int)$anio, (int)$anio - 1, (int)$anio - 2];
                                        $anios = array_values(array_unique(array_filter($anios, static function ($v) { return $v > 2000; })));
                                        rsort($anios);
                                        foreach ($anios as $yr):
                                    ?>
                                        <option value="<?php echo (int)$yr; ?>" <?php echo (int)$yr === (int)$anio ? 'selected' : ''; ?>>
                                            Año <?php echo (int)$yr; ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </form>
                        </div>
                    </div>
                    <div class="card-body">
                        <?php
                            $obs = array_values(array_filter($evaluaciones ?? [], static function ($ev) {
                                $o1 = trim((string)($ev['observacion_final'] ?? ''));
                                $o2 = trim((string)($ev['observacion_original'] ?? ''));
                                return $o1 !== '' || $o2 !== '';
                            }));
                        ?>
                        <?php if (empty($obs)): ?>
                            <div class="text-muted">No hay observaciones para este año.</div>
                        <?php else: ?>
                            <div class="vstack gap-3">
                                <?php foreach ($obs as $ev): ?>
                                    <?php
                                        $fecha = (string)($ev['fecha_evaluacion'] ?? '');
                                        $fechaFmt = $fecha !== '' ? date('d-m-Y', strtotime($fecha)) : '—';
                                        $asig = (string)($ev['asignatura'] ?? '—');
                                        $txt = trim((string)($ev['observacion_final'] ?? ''));
                                        if ($txt === '') $txt = trim((string)($ev['observacion_original'] ?? ''));
                                    ?>
                                    <div class="border rounded-3 p-3 bg-body">
                                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
                                            <div class="fw-semibold"><?php echo htmlspecialchars($asig, ENT_QUOTES, 'UTF-8'); ?></div>
                                            <div class="text-muted small"><?php echo htmlspecialchars($fechaFmt, ENT_QUOTES, 'UTF-8'); ?></div>
                                        </div>
                                        <div style="white-space: pre-wrap;"><?php echo htmlspecialchars($txt, ENT_QUOTES, 'UTF-8'); ?></div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            <?php elseif ($vista === 'perfil'): ?>
                <div class="row g-3">
                    <div class="col-12 col-lg-6">
                        <div class="card border-0 shadow-sm">
                            <div class="card-header bg-white border-0">
                                <div class="fw-semibold">Mis datos</div>
                            </div>
                            <div class="card-body">
                                <div class="row g-3">
                                    <div class="col-12">
                                        <div class="text-muted small">Nombre</div>
                                        <div class="fw-semibold"><?php echo htmlspecialchars((string)($_SESSION['username'] ?? ($userRow['username'] ?? '—')), ENT_QUOTES, 'UTF-8'); ?></div>
                                    </div>
                                    <div class="col-12 col-md-6">
                                        <div class="text-muted small">RUT</div>
                                        <div class="fw-semibold"><?php echo htmlspecialchars((string)($userRow['rut'] ?? '—'), ENT_QUOTES, 'UTF-8'); ?></div>
                                    </div>
                                    <div class="col-12 col-md-6">
                                        <div class="text-muted small">Email</div>
                                        <div class="fw-semibold"><?php echo htmlspecialchars((string)($userRow['email'] ?? '—'), ENT_QUOTES, 'UTF-8'); ?></div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-12 col-lg-6">
                        <div class="card border-0 shadow-sm">
                            <div class="card-header bg-white border-0">
                                <div class="fw-semibold">Cambiar contraseña</div>
                            </div>
                            <div class="card-body">
                                <form method="POST" class="row g-3">
                                    <input type="hidden" name="action" value="change_password">
                                    <div class="col-12">
                                        <label class="form-label">Nueva contraseña</label>
                                        <input type="password" name="new_password" class="form-control" minlength="6" required>
                                    </div>
                                    <div class="col-12">
                                        <label class="form-label">Confirmar contraseña</label>
                                        <input type="password" name="confirm_password" class="form-control" minlength="6" required>
                                    </div>
                                    <div class="col-12">
                                        <button class="btn btn-primary" type="submit">Actualizar</button>
                                    </div>
                                </form>
                                <div class="text-muted small mt-3">Mínimo 6 caracteres.</div>
                            </div>
                        </div>
                    </div>
                </div>
            <?php else: ?>
                <div class="alert alert-info">Sección no disponible.</div>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</main>

<?php include 'includes/footer.php'; ?>
