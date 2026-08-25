<?php
session_start();
require_once __DIR__ . '/../../config/database.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id']) || !in_array((int)($_SESSION['id_rol'] ?? 0), [1, 2], true)) {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'No autorizado']);
    exit;
}

try {
    $db = getDatabaseConnection();
    ensureIndicadoresDepartamentoSchema($db);

    $action = (string)($_POST['action'] ?? '');

    if ($action === 'list_departamentos') {
        $stmt = $db->query("SELECT id, nombre, descripcion, estado FROM departamentos ORDER BY nombre ASC");
        echo json_encode(['success' => true, 'data' => $stmt->fetchAll(PDO::FETCH_ASSOC)]);
        exit;
    }

    if ($action === 'create_departamento') {
        $nombre = trim((string)($_POST['nombre'] ?? ''));
        $descripcion = trim((string)($_POST['descripcion'] ?? ''));

        if ($nombre === '') {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'El nombre es obligatorio']);
            exit;
        }

        $stmt = $db->prepare("INSERT INTO departamentos (nombre, descripcion, estado) VALUES (:n, :d, 1)");
        $stmt->execute([':n' => $nombre, ':d' => ($descripcion !== '' ? $descripcion : null)]);

        echo json_encode(['success' => true, 'id' => (int)$db->lastInsertId()]);
        exit;
    }

    if ($action === 'update_departamento') {
        $id = (int)($_POST['id'] ?? 0);
        $nombre = trim((string)($_POST['nombre'] ?? ''));
        $descripcion = trim((string)($_POST['descripcion'] ?? ''));
        $estado = isset($_POST['estado']) ? (int)$_POST['estado'] : 1;

        if ($id <= 0 || $nombre === '') {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Datos inválidos']);
            exit;
        }

        $stmt = $db->prepare("
            UPDATE departamentos
            SET nombre = :n, descripcion = :d, estado = :e
            WHERE id = :id
        ");
        $stmt->execute([
            ':n' => $nombre,
            ':d' => ($descripcion !== '' ? $descripcion : null),
            ':e' => $estado === 1 ? 1 : 0,
            ':id' => $id
        ]);

        echo json_encode(['success' => true]);
        exit;
    }

    if ($action === 'list_asignaturas') {
        if (!dbTableExists($db, 'asignaturas')) {
            echo json_encode(['success' => true, 'data' => []]);
            exit;
        }
        $stmt = $db->query("
            SELECT a.id_asignatura, a.nombre AS asignatura, a.departamento_id,
                   d.nombre AS departamento
            FROM asignaturas a
            LEFT JOIN departamentos d ON d.id = a.departamento_id
            ORDER BY a.nombre ASC
        ");
        echo json_encode(['success' => true, 'data' => $stmt->fetchAll(PDO::FETCH_ASSOC)]);
        exit;
    }

    if ($action === 'set_asignatura_departamento') {
        $asignaturaId = (int)($_POST['asignatura_id'] ?? 0);
        $departamentoId = isset($_POST['departamento_id']) && $_POST['departamento_id'] !== '' ? (int)$_POST['departamento_id'] : null;

        if ($asignaturaId <= 0 || !dbTableExists($db, 'asignaturas')) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Datos inválidos']);
            exit;
        }

        if ($departamentoId !== null) {
            $stmt = $db->prepare("SELECT 1 FROM departamentos WHERE id = :id AND estado = 1 LIMIT 1");
            $stmt->execute([':id' => $departamentoId]);
            if (!$stmt->fetchColumn()) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'Departamento inválido']);
                exit;
            }
        }

        $stmt = $db->prepare("UPDATE asignaturas SET departamento_id = :d WHERE id_asignatura = :a");
        $stmt->execute([':d' => $departamentoId, ':a' => $asignaturaId]);

        echo json_encode(['success' => true]);
        exit;
    }

    if ($action === 'list_indicadores') {
        $sql = "
            SELECT
                i.id,
                i.descripcion,
                i.norma,
                i.tipo,
                i.estado,
                COALESCE(GROUP_CONCAT(DISTINCT d.nombre ORDER BY d.nombre SEPARATOR ', '), '') AS departamentos
            FROM indicadores i
            LEFT JOIN departamento_indicador di ON di.indicador_id = i.id AND di.activo = 1
            LEFT JOIN departamentos d ON d.id = di.departamento_id
            GROUP BY i.id
            ORDER BY i.id ASC
        ";
        $stmt = $db->query($sql);
        echo json_encode(['success' => true, 'data' => $stmt->fetchAll(PDO::FETCH_ASSOC)]);
        exit;
    }

    if ($action === 'list_indicadores_simple') {
        $stmt = $db->query("
            SELECT id, descripcion, norma, tipo, estado
            FROM indicadores
            WHERE (estado = 1 OR estado IS NULL)
            ORDER BY descripcion ASC
        ");
        echo json_encode(['success' => true, 'data' => $stmt->fetchAll(PDO::FETCH_ASSOC)]);
        exit;
    }

    if ($action === 'list_descriptores') {
        $indicadorId = (int)($_POST['indicador_id'] ?? 0);
        if ($indicadorId <= 0) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Indicador inválido']);
            exit;
        }
        $stmt = $db->prepare("
            SELECT id, indicator_id, descriptor, nivel, titulo, descripcion, valor, orden_visual, estado
            FROM descriptores
            WHERE indicator_id = :i
            ORDER BY orden_visual ASC, id ASC
        ");
        $stmt->execute([':i' => $indicadorId]);
        echo json_encode(['success' => true, 'data' => $stmt->fetchAll(PDO::FETCH_ASSOC)]);
        exit;
    }

    if ($action === 'save_descriptores') {
        $indicadorId = (int)($_POST['indicador_id'] ?? 0);
        $itemsRaw = $_POST['items'] ?? '[]';
        if ($indicadorId <= 0) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Indicador inválido']);
            exit;
        }

        $items = is_array($itemsRaw) ? $itemsRaw : json_decode((string)$itemsRaw, true);
        if (!is_array($items)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Formato inválido']);
            exit;
        }

        $db->beginTransaction();

        $stmtExisting = $db->prepare("SELECT id FROM descriptores WHERE indicator_id = :i");
        $stmtExisting->execute([':i' => $indicadorId]);
        $existingIds = array_values(array_map('intval', $stmtExisting->fetchAll(PDO::FETCH_COLUMN)));

        $receivedIds = [];
        foreach ($items as $it) {
            if (is_array($it) && isset($it['id']) && is_numeric($it['id'])) {
                $receivedIds[] = (int)$it['id'];
            }
        }
        $receivedIds = array_values(array_unique(array_filter($receivedIds)));

        $idsToRemove = array_values(array_diff($existingIds, $receivedIds));
        if (!empty($idsToRemove)) {
            $canDelete = [];
            if (dbTableExists($db, 'evaluaciones_descriptores')) {
                $placeholders = implode(',', array_fill(0, count($idsToRemove), '?'));
                $stmtUsed = $db->prepare("SELECT DISTINCT id_descriptor FROM evaluaciones_descriptores WHERE id_descriptor IN ($placeholders)");
                $stmtUsed->execute($idsToRemove);
                $usedIds = array_values(array_map('intval', $stmtUsed->fetchAll(PDO::FETCH_COLUMN)));
                $usedMap = array_fill_keys($usedIds, true);
                foreach ($idsToRemove as $id) {
                    if (isset($usedMap[$id])) {
                        $stmtSoft = $db->prepare("UPDATE descriptores SET estado = 0 WHERE id = :id AND indicator_id = :i");
                        $stmtSoft->execute([':id' => $id, ':i' => $indicadorId]);
                    } else {
                        $canDelete[] = $id;
                    }
                }
            } else {
                $canDelete = $idsToRemove;
            }
            if (!empty($canDelete)) {
                $placeholders = implode(',', array_fill(0, count($canDelete), '?'));
                $stmtDel = $db->prepare("DELETE FROM descriptores WHERE id IN ($placeholders) AND indicator_id = ?");
                $stmtDel->execute(array_merge($canDelete, [$indicadorId]));
            }
        }

        $stmtUpd = $db->prepare("
            UPDATE descriptores
            SET descriptor = :descriptor,
                nivel = :nivel,
                titulo = :titulo,
                descripcion = :descripcion,
                valor = :valor,
                orden_visual = :orden,
                estado = :estado
            WHERE id = :id AND indicator_id = :indicator_id
        ");
        $stmtIns = $db->prepare("
            INSERT INTO descriptores (indicator_id, descriptor, nivel, titulo, descripcion, valor, orden_visual, estado)
            VALUES (:indicator_id, :descriptor, :nivel, :titulo, :descripcion, :valor, :orden, :estado)
        ");

        $ordenFallback = 0;
        foreach ($items as $it) {
            if (!is_array($it)) continue;
            $descriptor = trim((string)($it['descriptor'] ?? ''));
            if ($descriptor === '') continue;

            $nivel = isset($it['nivel']) ? trim((string)$it['nivel']) : null;
            $titulo = isset($it['titulo']) ? trim((string)$it['titulo']) : null;
            $descripcion = isset($it['descripcion']) ? trim((string)$it['descripcion']) : null;
            $valor = isset($it['valor']) && $it['valor'] !== '' ? (float)$it['valor'] : null;
            $orden = isset($it['orden_visual']) ? (int)$it['orden_visual'] : 0;
            if ($orden === 0) {
                $ordenFallback++;
                $orden = $ordenFallback;
            }
            $estado = isset($it['estado']) ? (int)$it['estado'] : 1;
            $estado = $estado === 1 ? 1 : 0;

            $id = isset($it['id']) && is_numeric($it['id']) ? (int)$it['id'] : 0;
            if ($id > 0 && in_array($id, $existingIds, true)) {
                $stmtUpd->execute([
                    ':descriptor' => $descriptor,
                    ':nivel' => ($nivel !== '' ? $nivel : null),
                    ':titulo' => ($titulo !== '' ? $titulo : null),
                    ':descripcion' => ($descripcion !== '' ? $descripcion : null),
                    ':valor' => $valor,
                    ':orden' => $orden,
                    ':estado' => $estado,
                    ':id' => $id,
                    ':indicator_id' => $indicadorId
                ]);
            } else {
                $stmtIns->execute([
                    ':indicator_id' => $indicadorId,
                    ':descriptor' => $descriptor,
                    ':nivel' => ($nivel !== '' ? $nivel : null),
                    ':titulo' => ($titulo !== '' ? $titulo : null),
                    ':descripcion' => ($descripcion !== '' ? $descripcion : null),
                    ':valor' => $valor,
                    ':orden' => $orden,
                    ':estado' => $estado
                ]);
            }
        }

        $recalculo = act_recalcularIndicador($db, $indicadorId);
        $db->commit();
        echo json_encode(['success' => true, 'recalculo' => $recalculo]);
        exit;
    }

    if ($action === 'list_departamento_indicadores') {
        $deptId = (int)($_POST['departamento_id'] ?? 0);
        if ($deptId <= 0) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Departamento inválido']);
            exit;
        }
        $stmt = $db->prepare("
            SELECT di.id, di.indicador_id, di.orden_visual, di.activo,
                   i.descripcion, i.norma, i.tipo, i.estado
            FROM departamento_indicador di
            INNER JOIN indicadores i ON i.id = di.indicador_id
            WHERE di.departamento_id = :d
            ORDER BY di.orden_visual ASC, di.indicador_id ASC
        ");
        $stmt->execute([':d' => $deptId]);
        echo json_encode(['success' => true, 'data' => $stmt->fetchAll(PDO::FETCH_ASSOC)]);
        exit;
    }

    if ($action === 'add_indicadores_to_departamento') {
        $deptId = (int)($_POST['departamento_id'] ?? 0);
        $idsRaw = $_POST['indicador_ids'] ?? [];
        $indicadorIds = [];
        if (is_string($idsRaw)) {
            $decoded = json_decode($idsRaw, true);
            if (is_array($decoded)) {
                $idsRaw = $decoded;
            }
        }
        if (is_array($idsRaw)) {
            foreach ($idsRaw as $v) {
                $id = (int)$v;
                if ($id > 0) {
                    $indicadorIds[] = $id;
                }
            }
        }
        $indicadorIds = array_values(array_unique($indicadorIds));

        if ($deptId <= 0 || empty($indicadorIds)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Datos inválidos']);
            exit;
        }

        $db->beginTransaction();
        $stmtOrden = $db->prepare("SELECT COALESCE(MAX(orden_visual), 0) FROM departamento_indicador WHERE departamento_id = :d");
        $stmtOrden->execute([':d' => $deptId]);
        $orden = (int)$stmtOrden->fetchColumn();

        $stmtIns = $db->prepare("
            INSERT INTO departamento_indicador (departamento_id, indicador_id, orden_visual, activo)
            VALUES (:d, :i, :o, 1)
            ON DUPLICATE KEY UPDATE activo = 1
        ");
        foreach ($indicadorIds as $indicadorId) {
            $orden++;
            $stmtIns->execute([':d' => $deptId, ':i' => $indicadorId, ':o' => $orden]);
        }
        $db->commit();

        echo json_encode(['success' => true]);
        exit;
    }

    if ($action === 'update_departamento_indicador') {
        $id = (int)($_POST['id'] ?? 0);
        $orden = isset($_POST['orden_visual']) ? (int)$_POST['orden_visual'] : 0;
        $activo = isset($_POST['activo']) ? (int)$_POST['activo'] : 1;

        if ($id <= 0) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Datos inválidos']);
            exit;
        }

        $stmt = $db->prepare("
            UPDATE departamento_indicador
            SET orden_visual = :o, activo = :a
            WHERE id = :id
        ");
        $stmt->execute([
            ':o' => $orden,
            ':a' => $activo === 1 ? 1 : 0,
            ':id' => $id
        ]);

        echo json_encode(['success' => true]);
        exit;
    }

    if ($action === 'remove_departamento_indicador') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id <= 0) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Datos inválidos']);
            exit;
        }
        $stmt = $db->prepare("UPDATE departamento_indicador SET activo = 0 WHERE id = :id");
        $stmt->execute([':id' => $id]);
        echo json_encode(['success' => true]);
        exit;
    }

    if ($action === 'clone_indicador') {
        $indicadorId = (int)($_POST['indicador_id'] ?? 0);
        $deptRaw = $_POST['departamento_ids'] ?? [];
        $deptIds = [];
        if (is_string($deptRaw)) {
            $decoded = json_decode($deptRaw, true);
            if (is_array($decoded)) {
                $deptRaw = $decoded;
            }
        }
        if (is_array($deptRaw)) {
            foreach ($deptRaw as $v) {
                $id = (int)$v;
                if ($id > 0) $deptIds[] = $id;
            }
        }
        $deptIds = array_values(array_unique($deptIds));

        $mover = isset($_POST['mover']) ? (int)$_POST['mover'] : 1;
        $tipo = isset($_POST['tipo']) ? trim((string)$_POST['tipo']) : '';
        $tipo = $tipo === 'general' ? 'general' : ($tipo === 'especifico' ? 'especifico' : '');

        if ($indicadorId <= 0 || empty($deptIds)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Datos inválidos']);
            exit;
        }

        $placeholders = implode(',', array_fill(0, count($deptIds), '?'));
        $stmtDept = $db->prepare("SELECT id FROM departamentos WHERE estado = 1 AND id IN ($placeholders)");
        $stmtDept->execute($deptIds);
        $validDeptIds = array_values(array_map('intval', $stmtDept->fetchAll(PDO::FETCH_COLUMN)));
        $validMap = array_fill_keys($validDeptIds, true);
        foreach ($deptIds as $d) {
            if (!isset($validMap[$d])) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'Departamento inválido']);
                exit;
            }
        }

        $stmtInd = $db->prepare("SELECT descripcion, norma, palabras_clave, tipo, estado FROM indicadores WHERE id = :id LIMIT 1");
        $stmtInd->execute([':id' => $indicadorId]);
        $src = $stmtInd->fetch(PDO::FETCH_ASSOC);
        if (!$src) {
            http_response_code(404);
            echo json_encode(['success' => false, 'error' => 'Indicador no encontrado']);
            exit;
        }

        $newTipo = $tipo !== '' ? $tipo : ((string)($src['tipo'] ?? 'general') === 'especifico' ? 'especifico' : 'general');
        $newEstado = ((int)($src['estado'] ?? 1)) === 1 ? 1 : 0;

        $db->beginTransaction();

        $stmtNew = $db->prepare("
            INSERT INTO indicadores (descripcion, norma, palabras_clave, tipo, estado)
            VALUES (:d, :n, :p, :t, :e)
        ");
        $stmtNew->execute([
            ':d' => (string)($src['descripcion'] ?? ''),
            ':n' => (string)($src['norma'] ?? ''),
            ':p' => ($src['palabras_clave'] ?? null),
            ':t' => $newTipo,
            ':e' => $newEstado
        ]);
        $newIndicadorId = (int)$db->lastInsertId();

        if ($newIndicadorId <= 0) {
            $db->rollBack();
            http_response_code(500);
            echo json_encode(['success' => false, 'error' => 'No se pudo clonar el indicador']);
            exit;
        }

        if (dbTableExists($db, 'indicadores_contexto')) {
            $stmtCtxSel = $db->prepare("
                SELECT tipo, palabras_clave, frases_asociadas, estado
                FROM indicadores_contexto
                WHERE indicador_id = :id
                ORDER BY tipo ASC, id ASC
            ");
            $stmtCtxSel->execute([':id' => $indicadorId]);
            $ctxRows = $stmtCtxSel->fetchAll(PDO::FETCH_ASSOC);
            if ($ctxRows) {
                $stmtCtxIns = $db->prepare("
                    INSERT INTO indicadores_contexto (indicador_id, palabras_clave, frases_asociadas, tipo, estado)
                    VALUES (:i, :k, :f, :t, :e)
                    ON DUPLICATE KEY UPDATE
                        palabras_clave = VALUES(palabras_clave),
                        frases_asociadas = VALUES(frases_asociadas),
                        estado = VALUES(estado)
                ");
                foreach ($ctxRows as $r) {
                    $t = (string)($r['tipo'] ?? '');
                    if ($t !== 'positivo' && $t !== 'negativo') continue;
                    $stmtCtxIns->execute([
                        ':i' => $newIndicadorId,
                        ':k' => ($r['palabras_clave'] ?? null),
                        ':f' => ($r['frases_asociadas'] ?? null),
                        ':t' => $t,
                        ':e' => ((int)($r['estado'] ?? 1)) === 1 ? 1 : 0
                    ]);
                }
            }
        }

        $stmtDescSel = $db->prepare("
            SELECT descriptor, nivel, titulo, descripcion, valor, orden_visual, estado
            FROM descriptores
            WHERE indicator_id = :i
              AND (estado = 1 OR estado IS NULL)
            ORDER BY orden_visual ASC, id ASC
        ");
        $stmtDescSel->execute([':i' => $indicadorId]);
        $descRows = $stmtDescSel->fetchAll(PDO::FETCH_ASSOC);
        if ($descRows) {
            $stmtDescIns = $db->prepare("
                INSERT INTO descriptores (indicator_id, descriptor, nivel, titulo, descripcion, valor, orden_visual, estado)
                VALUES (:i, :d, :nivel, :titulo, :desc, :valor, :orden, :estado)
            ");
            foreach ($descRows as $r) {
                $txt = trim((string)($r['descriptor'] ?? ''));
                if ($txt === '') continue;
                $stmtDescIns->execute([
                    ':i' => $newIndicadorId,
                    ':d' => $txt,
                    ':nivel' => ($r['nivel'] ?? null),
                    ':titulo' => ($r['titulo'] ?? null),
                    ':desc' => ($r['descripcion'] ?? null),
                    ':valor' => isset($r['valor']) && $r['valor'] !== '' ? (float)$r['valor'] : null,
                    ':orden' => (int)($r['orden_visual'] ?? 0),
                    ':estado' => ((int)($r['estado'] ?? 1)) === 1 ? 1 : 0
                ]);
            }
        }

        $stmtOrden = $db->prepare("SELECT COALESCE(MAX(orden_visual), 0) FROM departamento_indicador WHERE departamento_id = :d");
        $stmtLink = $db->prepare("
            INSERT INTO departamento_indicador (departamento_id, indicador_id, orden_visual, activo)
            VALUES (:d, :i, :o, 1)
            ON DUPLICATE KEY UPDATE activo = 1, orden_visual = VALUES(orden_visual)
        ");
        foreach ($deptIds as $deptId) {
            $stmtOrden->execute([':d' => $deptId]);
            $orden = (int)$stmtOrden->fetchColumn();
            $orden++;
            $stmtLink->execute([':d' => $deptId, ':i' => $newIndicadorId, ':o' => $orden]);
        }

        if ($mover === 1) {
            $placeholders = implode(',', array_fill(0, count($deptIds), '?'));
            $stmtMove = $db->prepare("UPDATE departamento_indicador SET activo = 0 WHERE indicador_id = ? AND departamento_id IN ($placeholders)");
            $stmtMove->execute(array_merge([$indicadorId], $deptIds));
        }

        act_recalcularIndicador($db, $newIndicadorId);
        $db->commit();
        echo json_encode(['success' => true, 'new_id' => $newIndicadorId]);
        exit;
    }

    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Acción no soportada']);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Error del servidor']);
}
