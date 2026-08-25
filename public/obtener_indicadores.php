<?php
session_start();
require_once __DIR__ . '/../config/database.php';

header('Content-Type: application/json');

try {
    $conexion = getDatabaseConnection();
    ensureIndicadoresDepartamentoSchema($conexion);

    $alumno_id = $_POST['alumno_id'] ?? null;
    $asignatura_id = $_POST['asignatura_id'] ?? null;
    $mes = $_POST['mes'] ?? null;

    if (!$alumno_id || !$asignatura_id || !$mes) {
        http_response_code(400);
        echo json_encode(['error' => 'Faltan parámetros requeridos']);
        exit;
    }

    $stmtGeneral = $conexion->prepare("SELECT id FROM departamentos WHERE nombre = :n LIMIT 1");
    $stmtGeneral->execute([':n' => 'General']);
    $generalId = (int)($stmtGeneral->fetchColumn() ?: 0);

    $stmtDept = $conexion->prepare("SELECT departamento_id FROM asignaturas WHERE id_asignatura = :id LIMIT 1");
    $stmtDept->execute([':id' => (int)$asignatura_id]);
    $departamentoId = (int)($stmtDept->fetchColumn() ?: 0);
    if ($departamentoId <= 0) {
        $departamentoId = $generalId;
    }

    $fetchIndicadores = function (int $deptId) use ($conexion): array {
        $query = "
            SELECT
                i.id,
                i.descripcion,
                i.norma,
                i.palabras_clave,
                d.id AS descriptor_id,
                d.descriptor AS descriptor,
                d.nivel AS nivel,
                d.titulo AS titulo,
                d.descripcion AS descripcion_descriptor,
                d.valor AS valor,
                d.porcentaje AS porcentaje,
                d.orden_visual AS orden_visual,
                d.estado AS estado_descriptor
            FROM departamento_indicador di
            INNER JOIN indicadores i ON i.id = di.indicador_id
            LEFT JOIN descriptores d ON i.id = d.indicator_id AND (d.estado = 1 OR d.estado IS NULL)
            WHERE di.departamento_id = :dept
              AND di.activo = 1
              AND (i.estado = 1 OR i.estado IS NULL)
            ORDER BY di.orden_visual ASC, i.id ASC, d.orden_visual ASC, d.id ASC
        ";
        $stmt = $conexion->prepare($query);
        $stmt->execute([':dept' => $deptId]);

        $indicadores = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $id_indicador = (int)$row['id'];

            if (!isset($indicadores[$id_indicador])) {
                $indicadores[$id_indicador] = [
                    'id' => $id_indicador,
                    'descripcion' => $row['descripcion'],
                    'norma' => $row['norma'],
                    'palabras_clave' => $row['palabras_clave'],
                    'descriptores' => []
                ];
            }

            if (!empty($row['descriptor_id'])) {
                $indicadores[$id_indicador]['descriptores'][] = [
                    'id' => (int)$row['descriptor_id'],
                    'descriptor' => $row['descriptor'],
                    'nivel' => $row['nivel'],
                    'titulo' => $row['titulo'],
                    'descripcion' => $row['descripcion_descriptor'],
                    'valor' => $row['valor'],
                    'porcentaje' => $row['porcentaje'] !== null ? (float)$row['porcentaje'] : null,
                    'orden_visual' => (int)($row['orden_visual'] ?? 0),
                ];
            }
        }
        $out = array_values($indicadores);
        foreach ($out as &$ind) {
            $iid = (int)($ind['id'] ?? 0);
            if ($iid <= 0) continue;
            $recalc = act_recalcularIndicador($conexion, $iid);
            if (!isset($recalc['porcentaje_por_descriptor']) || !is_array($recalc['porcentaje_por_descriptor'])) continue;
            $pmap = $recalc['porcentaje_por_descriptor'];
            if (!isset($ind['descriptores']) || !is_array($ind['descriptores'])) continue;
            foreach ($ind['descriptores'] as &$d) {
                $did = (int)($d['id'] ?? 0);
                if ($did > 0 && array_key_exists($did, $pmap)) {
                    $d['porcentaje'] = (float)$pmap[$did];
                }
            }
            unset($d);
        }
        unset($ind);
        return $out;
    };

    $indicadores = $departamentoId > 0 ? $fetchIndicadores($departamentoId) : [];
    if (empty($indicadores) && $generalId > 0 && $departamentoId !== $generalId) {
        $indicadores = $fetchIndicadores($generalId);
    }

    if (empty($indicadores)) {
        echo json_encode(['error' => 'No se encontraron indicadores']);
        exit;
    }

    echo json_encode($indicadores);

} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['error' => 'Error al cargar indicadores: ' . $e->getMessage()]);
}
