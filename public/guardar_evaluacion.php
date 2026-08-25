<?php
session_start();
require_once __DIR__ . '/../config/database.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['error' => 'No autorizado']);
    exit;
}

$input = json_decode(file_get_contents('php://input'), true);
$data = is_array($input) ? $input : $_POST;

if (!isset($data['alumno_id']) || !isset($data['asignatura_id']) || !isset($data['mes'])) {
    http_response_code(400);
    echo json_encode(['error' => 'Faltan parámetros']);
    exit;
}

try {
    $conexion = getDatabaseConnection();
    $conexion->beginTransaction();
    ensureIndicadoresDepartamentoSchema($conexion);
    ensureEvaluacionActitudinalIASchema($conexion);

    $alumno_id = (int)$data['alumno_id'];
    $asignatura_id = (int)$data['asignatura_id'];
    $mes = (string)$data['mes'];
    $anio = getActiveAcademicYear($conexion);
    $anio_lectivo_id = getActiveAcademicYearId($conexion);

    $stmtGeneral = $conexion->prepare("SELECT id FROM departamentos WHERE nombre = :n LIMIT 1");
    $stmtGeneral->execute([':n' => 'General']);
    $generalDeptId = (int)($stmtGeneral->fetchColumn() ?: 0);

    $stmtDept = $conexion->prepare("SELECT departamento_id FROM asignaturas WHERE id_asignatura = :id LIMIT 1");
    $stmtDept->execute([':id' => $asignatura_id]);
    $departamentoId = (int)($stmtDept->fetchColumn() ?: 0);
    if ($departamentoId <= 0) {
        $departamentoId = $generalDeptId;
    }

    $getIndicadorIds = function (int $deptId) use ($conexion): array {
        $stmt = $conexion->prepare("
            SELECT di.indicador_id
            FROM departamento_indicador di
            INNER JOIN indicadores i ON i.id = di.indicador_id
            WHERE di.departamento_id = :dept
              AND di.activo = 1
              AND (i.estado = 1 OR i.estado IS NULL)
            ORDER BY di.orden_visual ASC, di.indicador_id ASC
        ");
        $stmt->execute([':dept' => $deptId]);
        return array_values(array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN)));
    };

    $indicadorIds = $departamentoId > 0 ? $getIndicadorIds($departamentoId) : [];
    if (empty($indicadorIds) && $generalDeptId > 0 && $departamentoId !== $generalDeptId) {
        $indicadorIds = $getIndicadorIds($generalDeptId);
        $departamentoId = $generalDeptId;
    }

    $id_curso = isset($data['curso_id']) ? (int)$data['curso_id'] : null;
    if (!$id_curso) {
        $id_curso = (int)(getAlumnoCursoEnAnio($conexion, $alumno_id, $anio_lectivo_id) ?? 0);
    }
    if ($id_curso <= 0) {
        throw new Exception('Curso no encontrado para el estudiante');
    }

    $hasAsincronico = dbColumnExists($conexion, 'alumnos', 'asincronico');
    $stmt_estado = $conexion->prepare("SELECT estado" . ($hasAsincronico ? ", asincronico" : "") . " FROM alumnos WHERE id_alumno = :id_alumno LIMIT 1");
    $stmt_estado->execute([':id_alumno' => $alumno_id]);
    $rowAlumno = $stmt_estado->fetch(PDO::FETCH_ASSOC);

    $estado_alumno = (int)($rowAlumno['estado'] ?? 0);
    $asincronico_alumno = (int)($rowAlumno['asincronico'] ?? 0);

    if ($estado_alumno !== 1) {
        throw new Exception('Estudiante deshabilitado. No se permite evaluar.');
    }
    if ($asincronico_alumno === 1) {
        throw new Exception('Estudiante asincrónico. No puede ser evaluado en actitudinales.');
    }

    if ($anio_lectivo_id && dbTableExists($conexion, 'matriculas')) {
        $stmt_mat = $conexion->prepare("
            SELECT 1
            FROM matriculas
            WHERE id_alumno = :id_alumno
              AND id_curso = :id_curso
              AND id_anio_lectivo = :id_anio_lectivo
            LIMIT 1
        ");
        $stmt_mat->execute([
            ':id_alumno' => $alumno_id,
            ':id_curso' => $id_curso,
            ':id_anio_lectivo' => $anio_lectivo_id
        ]);
        if (!$stmt_mat->fetchColumn()) {
            throw new Exception('Estudiante no matriculado en el año lectivo activo');
        }
    }

    $ids_descriptores_seleccionados = [];
    if (isset($data['descriptores']) && is_array($data['descriptores'])) {
        foreach ($data['descriptores'] as $d) {
            if (is_array($d)) {
                $id = isset($d['id_descriptor']) ? (int)$d['id_descriptor'] : 0;
                $estado = isset($d['estado']) ? (int)$d['estado'] : 0;
                if ($id > 0 && $estado === 1) {
                    $ids_descriptores_seleccionados[] = $id;
                }
            } elseif (is_numeric($d)) {
                $ids_descriptores_seleccionados[] = (int)$d;
            }
        }
    }
    $ids_descriptores_seleccionados = array_values(array_unique(array_filter($ids_descriptores_seleccionados)));

    if (!empty($ids_descriptores_seleccionados) && !empty($indicadorIds)) {
        $inDesc = implode(',', array_fill(0, count($ids_descriptores_seleccionados), '?'));
        $inInd = implode(',', array_fill(0, count($indicadorIds), '?'));
        $stmtAllowed = $conexion->prepare("
            SELECT id
            FROM descriptores
            WHERE id IN ($inDesc)
              AND indicator_id IN ($inInd)
              AND (estado = 1 OR estado IS NULL)
        ");
        $stmtAllowed->execute(array_merge($ids_descriptores_seleccionados, $indicadorIds));
        $ids_descriptores_seleccionados = array_values(array_map('intval', $stmtAllowed->fetchAll(PDO::FETCH_COLUMN)));
    }

    $totalActivosPorIndicador = [];
    foreach ($indicadorIds as $iid) {
        $iid = (int)$iid;
        $recalc = act_recalcularIndicador($conexion, $iid);
        $totalActivosPorIndicador[$iid] = (int)($recalc['total_activos'] ?? 0);
    }

    $porcentajeSeleccionadoPorIndicador = [];
    if (!empty($ids_descriptores_seleccionados) && !empty($indicadorIds)) {
        $inDesc = implode(',', array_fill(0, count($ids_descriptores_seleccionados), '?'));
        $inInd = implode(',', array_fill(0, count($indicadorIds), '?'));
        $stmt_sel = $conexion->prepare("
            SELECT indicator_id AS indicador_id, SUM(COALESCE(porcentaje, 0)) AS pct
            FROM descriptores
            WHERE id IN ($inDesc)
              AND indicator_id IN ($inInd)
              AND (estado = 1 OR estado IS NULL)
            GROUP BY indicator_id
        ");
        $stmt_sel->execute(array_merge($ids_descriptores_seleccionados, $indicadorIds));
        foreach ($stmt_sel->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $porcentajeSeleccionadoPorIndicador[(int)$row['indicador_id']] = (float)$row['pct'];
        }
    }

    $total_indicadores = count($indicadorIds);
    if ($total_indicadores > 0) {
        $suma_notas_indicadores = 0.0;
        foreach ($indicadorIds as $id_ind) {
            $id_ind = (int)$id_ind;
            $total_activos = (int)($totalActivosPorIndicador[$id_ind] ?? 0);
            $pctSel = (float)($porcentajeSeleccionadoPorIndicador[$id_ind] ?? 0.0);
            if ($pctSel < 0) $pctSel = 0.0;
            if ($pctSel > 100) $pctSel = 100.0;

            if ($total_activos > 0) {
                $nota_ind = 1.0 + (($pctSel / 100.0) * 6.0);
            } else {
                $nota_ind = 7.0;
            }
            $suma_notas_indicadores += $nota_ind;
        }
        $promedio_final = round($suma_notas_indicadores / $total_indicadores, 1);
    } else {
        $promedio_final = 7.0;
    }

    // Si viene un valor en formato entero (ej: 67 representa 6.7), convertirlo correctamente
    $parseNotaVal = function($val) {
        if ($val === null || $val === '') return null;
        $str = str_replace(',', '.', (string)$val);
        if (!is_numeric($str)) return null;
        $num = (float)$str;
        if ($num > 10.0) $num = $num / 10.0; // Convierte 67 -> 6.7
        return round($num, 1);
    };

    $promedio_calculado = (float)$promedio_final;
    $promedio_final_input = isset($data['promedio_final']) ? $parseNotaVal($data['promedio_final']) : null;

    // La fuente de verdad para la nota oficial guardada es el cálculo automático
    $promedio_final = $promedio_calculado;
    if ($promedio_final_input !== null && abs($promedio_final_input - $promedio_calculado) < 0.05) {
        $promedio_final = $promedio_final_input;
    }
    $nota_manual = 0;

    // 1. Insertar o Actualizar Evaluación Principal
    // Verificar si ya existe
    $stmt_check = $conexion->prepare("
        SELECT id
        FROM evaluaciones_alumnos 
        WHERE id_alumno = :alumno_id 
        AND id_asignatura = :asignatura_id 
        AND mes = :mes
        AND anio = :anio
        AND id_curso = :id_curso
        LIMIT 1
    ");
    $stmt_check->execute([
        'alumno_id' => $alumno_id,
        'asignatura_id' => $asignatura_id,
        'mes' => $mes,
        'anio' => $anio,
        'id_curso' => $id_curso
    ]);
    $existing_eval = $stmt_check->fetch(PDO::FETCH_ASSOC);

    if ($existing_eval) {
        $id_evaluacion = (int)$existing_eval['id'];
        $observacion_original = isset($data['observacion_original']) ? trim((string)$data['observacion_original']) : '';
        $observacion_final = isset($data['observacion_final']) ? trim((string)$data['observacion_final']) : '';
        $observacion_ia = !empty($data['observacion_ia']) ? 1 : 0;
        $ia_sugerencias_json = isset($data['ia_sugerencias_json']) ? trim((string)$data['ia_sugerencias_json']) : '';
        $ia_nota_sugerida = isset($data['ia_nota_sugerida']) && is_numeric($data['ia_nota_sugerida']) ? (float)$data['ia_nota_sugerida'] : null;
        $ia_indicadores_final_json = isset($data['ia_indicadores_final_json']) ? trim((string)$data['ia_indicadores_final_json']) : '';
        $clip = function (string $s, int $max): string {
            return function_exists('mb_substr') ? (string)mb_substr($s, 0, $max) : (string)substr($s, 0, $max);
        };

        // Actualizar
        $stmt_update = $conexion->prepare("
            UPDATE evaluaciones_alumnos 
            SET
                promedio_final = :promedio,
                promedio_calculado = :promedio_calc,
                nota_manual = :nota_manual,
                fecha_evaluacion = NOW(),
                observacion_original = NULLIF(:obs_original, ''),
                observacion_final = NULLIF(:obs_final, ''),
                observacion_ia = :obs_ia,
                ia_sugerencias_json = NULLIF(:ia_json, ''),
                ia_nota_sugerida = :ia_nota,
                ia_indicadores_final_json = NULLIF(:ia_final_json, '')
            WHERE id = :id_evaluacion
        ");
        $stmt_update->execute([
            'promedio' => $promedio_final,
            'promedio_calc' => $promedio_calculado,
            'nota_manual' => $nota_manual,
            'obs_original' => $clip($observacion_original, 4000),
            'obs_final' => $clip($observacion_final, 4000),
            'obs_ia' => $observacion_ia,
            'ia_json' => $clip($ia_sugerencias_json, 8000),
            'ia_nota' => $ia_nota_sugerida,
            'ia_final_json' => $clip($ia_indicadores_final_json, 8000),
            'id_evaluacion' => $id_evaluacion
        ]);
    } else {
        $observacion_original = isset($data['observacion_original']) ? trim((string)$data['observacion_original']) : '';
        $observacion_final = isset($data['observacion_final']) ? trim((string)$data['observacion_final']) : '';
        $observacion_ia = !empty($data['observacion_ia']) ? 1 : 0;
        $ia_sugerencias_json = isset($data['ia_sugerencias_json']) ? trim((string)$data['ia_sugerencias_json']) : '';
        $ia_nota_sugerida = isset($data['ia_nota_sugerida']) && is_numeric($data['ia_nota_sugerida']) ? (float)$data['ia_nota_sugerida'] : null;
        $ia_indicadores_final_json = isset($data['ia_indicadores_final_json']) ? trim((string)$data['ia_indicadores_final_json']) : '';
        $clip = function (string $s, int $max): string {
            return function_exists('mb_substr') ? (string)mb_substr($s, 0, $max) : (string)substr($s, 0, $max);
        };

        // Insertar
        $stmt_insert = $conexion->prepare("
            INSERT INTO evaluaciones_alumnos (
                id_alumno, id_curso, id_asignatura, mes, anio,
                promedio_final, promedio_calculado, nota_manual, fecha_evaluacion,
                observacion_original, observacion_final, observacion_ia,
                ia_sugerencias_json, ia_nota_sugerida, ia_indicadores_final_json
            )
            VALUES (
                :alumno_id, :id_curso, :asignatura_id, :mes, :anio,
                :promedio, :promedio_calc, :nota_manual, NOW(),
                NULLIF(:obs_original, ''), NULLIF(:obs_final, ''), :obs_ia,
                NULLIF(:ia_json, ''), :ia_nota, NULLIF(:ia_final_json, '')
            )
        ");
        $stmt_insert->execute([
            'alumno_id' => $alumno_id,
            'id_curso' => $id_curso,
            'asignatura_id' => $asignatura_id,
            'mes' => $mes,
            'anio' => $anio,
            'promedio' => $promedio_final,
            'promedio_calc' => $promedio_calculado,
            'nota_manual' => $nota_manual,
            'obs_original' => $clip($observacion_original, 4000),
            'obs_final' => $clip($observacion_final, 4000),
            'obs_ia' => $observacion_ia,
            'ia_json' => $clip($ia_sugerencias_json, 8000),
            'ia_nota' => $ia_nota_sugerida,
            'ia_final_json' => $clip($ia_indicadores_final_json, 8000)
        ]);
        $id_evaluacion = $conexion->lastInsertId();
    }

    $stmt_del = $conexion->prepare("DELETE FROM evaluaciones_descriptores WHERE id_evaluacion = ?");
    $stmt_del->execute([(int)$id_evaluacion]);

    if (!empty($ids_descriptores_seleccionados)) {
        $stmt_ins = $conexion->prepare("
            INSERT INTO evaluaciones_descriptores (id_evaluacion, id_descriptor, estado)
            VALUES (:id_evaluacion, :id_descriptor, 1)
        ");
        foreach ($ids_descriptores_seleccionados as $id_descriptor) {
            $stmt_ins->execute([
                'id_evaluacion' => (int)$id_evaluacion,
                'id_descriptor' => (int)$id_descriptor
            ]);
        }
    }

    $conexion->commit();
    $response = [
        'success' => true,
        'id_evaluacion' => (int)$id_evaluacion,
        'promedio' => (float)$promedio_final,
        'promedio_calculado' => (float)$promedio_calculado,
        'promedio_final' => (float)$promedio_final,
        'nota_manual' => (int)$nota_manual
    ];
    echo json_encode($response);

} catch (Throwable $e) {
    if (isset($conexion)) {
        $conexion->rollBack();
    }
    http_response_code(500);
    echo json_encode(['error' => 'Error al guardar la evaluación']);
}
