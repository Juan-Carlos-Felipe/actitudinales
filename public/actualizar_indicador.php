<?php
session_start();
require_once '../config/database.php';

// Verificar si es administrador
if (!isset($_SESSION['user_id']) || $_SESSION['id_rol'] != 1) {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'No autorizado']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id_indicador = $_POST['id_indicador'] ?? '';
    $descripcion = trim($_POST['descripcion'] ?? '');
    $norma = trim($_POST['norma'] ?? '');
    $contexto_positivo = trim((string)($_POST['contexto_positivo'] ?? ''));
    $contexto_negativo = trim((string)($_POST['contexto_negativo'] ?? ''));
    $tipo = trim((string)($_POST['tipo'] ?? 'general'));
    $estado = isset($_POST['estado']) ? (int)$_POST['estado'] : 1;
    $departamento_ids_raw = $_POST['departamento_ids'] ?? [];
    
    $descriptores = isset($_POST['descriptores']) ? $_POST['descriptores'] : [];
    $descriptor_ids = isset($_POST['descriptor_ids']) ? $_POST['descriptor_ids'] : [];

    if (is_string($descriptores)) {
        $descriptores = json_decode($descriptores, true);
    }
    if (is_string($descriptor_ids)) {
        $descriptor_ids = json_decode($descriptor_ids, true);
    }

    if (empty($id_indicador) || empty($descripcion) || empty($norma)) {
        echo json_encode(['success' => false, 'error' => 'Datos incompletos']);
        exit;
    }

    if (empty($descriptores) || !is_array($descriptores)) {
        echo json_encode(['success' => false, 'error' => 'Debe agregar al menos un descriptor']);
        exit;
    }

    try {
        $pdo = getDatabaseConnection();
        ensureIndicadoresDepartamentoSchema($pdo);
        $pdo->beginTransaction();

        $splitContext = function (string $raw): array {
            $raw = trim($raw);
            if ($raw === '') return [[], []];
            $parts = preg_split('/[\r\n;]+/', $raw);
            $keywords = [];
            $phrases = [];
            foreach ($parts as $p) {
                $p = trim((string)$p);
                if ($p === '') continue;
                $chunks = array_map('trim', explode(',', $p));
                foreach ($chunks as $c) {
                    $c = trim((string)$c);
                    if ($c === '') continue;
                    if (preg_match('/\s/', $c)) $phrases[] = $c;
                    else $keywords[] = $c;
                }
            }
            $keywords = array_values(array_unique(array_filter($keywords)));
            $phrases = array_values(array_unique(array_filter($phrases)));
            return [$keywords, $phrases];
        };

        $upsertContext = function (int $indicadorId, string $tipoCtx, string $raw) use ($pdo, $splitContext): void {
            [$kws, $phr] = $splitContext($raw);
            $kwsStr = implode(', ', $kws);
            $phrStr = implode("\n", $phr);
            $estado = ($kwsStr !== '' || $phrStr !== '') ? 1 : 0;
            $stmt = $pdo->prepare("
                INSERT INTO indicadores_contexto (indicador_id, palabras_clave, frases_asociadas, tipo, estado)
                VALUES (:iid, NULLIF(:kws, ''), NULLIF(:phr, ''), :t, :e)
                ON DUPLICATE KEY UPDATE
                    palabras_clave = VALUES(palabras_clave),
                    frases_asociadas = VALUES(frases_asociadas),
                    estado = VALUES(estado)
            ");
            $stmt->execute([
                ':iid' => $indicadorId,
                ':kws' => $kwsStr,
                ':phr' => $phrStr,
                ':t' => $tipoCtx,
                ':e' => $estado
            ]);
        };

        // Actualizar indicador
        $tipo = $tipo === 'especifico' ? 'especifico' : 'general';
        $estado = $estado === 1 ? 1 : 0;

        $stmt = $pdo->prepare("
            UPDATE indicadores
            SET
                descripcion = :descripcion,
                norma = :norma,
                palabras_clave = NULLIF(:palabras_clave, ''),
                tipo = :tipo,
                estado = :estado
            WHERE id = :id
        ");
        $stmt->execute([
            ':descripcion' => $descripcion,
            ':norma' => $norma,
            ':palabras_clave' => $contexto_positivo,
            ':tipo' => $tipo,
            ':estado' => $estado,
            ':id' => $id_indicador
        ]);
        $upsertContext((int)$id_indicador, 'positivo', $contexto_positivo);
        $upsertContext((int)$id_indicador, 'negativo', $contexto_negativo);

        $departamentoIds = [];
        if (is_string($departamento_ids_raw)) {
            $decoded = json_decode($departamento_ids_raw, true);
            if (is_array($decoded)) {
                $departamento_ids_raw = $decoded;
            }
        }
        if (is_array($departamento_ids_raw)) {
            foreach ($departamento_ids_raw as $v) {
                $id = (int)$v;
                if ($id > 0) {
                    $departamentoIds[] = $id;
                }
            }
        }
        $departamentoIds = array_values(array_unique($departamentoIds));
        if (empty($departamentoIds)) {
            $stmtGeneral = $pdo->prepare("SELECT id FROM departamentos WHERE nombre = :n LIMIT 1");
            $stmtGeneral->execute([':n' => 'General']);
            $generalId = (int)($stmtGeneral->fetchColumn() ?: 0);
            if ($generalId > 0) {
                $departamentoIds = [$generalId];
            }
        }

        $stmtExistingDept = $pdo->prepare("SELECT departamento_id FROM departamento_indicador WHERE indicador_id = :i");
        $stmtExistingDept->execute([':i' => (int)$id_indicador]);
        $existingDeptIds = array_values(array_map('intval', $stmtExistingDept->fetchAll(PDO::FETCH_COLUMN)));

        $stmtOrden = $pdo->prepare("SELECT COALESCE(MAX(orden_visual), 0) FROM departamento_indicador WHERE departamento_id = :d");
        $stmtUpsert = $pdo->prepare("
            INSERT INTO departamento_indicador (departamento_id, indicador_id, orden_visual, activo)
            VALUES (:d, :i, :o, 1)
            ON DUPLICATE KEY UPDATE activo = 1
        ");
        foreach ($departamentoIds as $deptId) {
            if (in_array($deptId, $existingDeptIds, true)) {
                $stmtReact = $pdo->prepare("UPDATE departamento_indicador SET activo = 1 WHERE departamento_id = :d AND indicador_id = :i");
                $stmtReact->execute([':d' => (int)$deptId, ':i' => (int)$id_indicador]);
            } else {
                $stmtOrden->execute([':d' => (int)$deptId]);
                $orden = (int)$stmtOrden->fetchColumn();
                $orden++;
                $stmtUpsert->execute([':d' => (int)$deptId, ':i' => (int)$id_indicador, ':o' => $orden]);
            }
        }
        $toDeactivate = array_values(array_diff($existingDeptIds, $departamentoIds));
        if (!empty($toDeactivate)) {
            $placeholders = implode(',', array_fill(0, count($toDeactivate), '?'));
            $stmtDeact = $pdo->prepare("UPDATE departamento_indicador SET activo = 0 WHERE indicador_id = ? AND departamento_id IN ($placeholders)");
            $stmtDeact->execute(array_merge([(int)$id_indicador], $toDeactivate));
        }

        // Manejo inteligente de descriptores
        
        // 1. Obtener IDs existentes
        $stmt_existing = $pdo->prepare("SELECT id FROM descriptores WHERE indicator_id = :id");
        $stmt_existing->execute([':id' => $id_indicador]);
        $existing_ids = $stmt_existing->fetchAll(PDO::FETCH_COLUMN);

        // 2. Identificar IDs recibidos que son válidos (numéricos y existen en DB)
        $received_ids = array_filter($descriptor_ids, function($id) {
            return !empty($id) && is_numeric($id);
        });

        // 3. Eliminar los que ya no están
        $ids_to_delete = array_diff($existing_ids, $received_ids);
        if (!empty($ids_to_delete)) {
            $ids_to_delete = array_values(array_map('intval', $ids_to_delete));
            $canDelete = [];
            if (dbTableExists($pdo, 'evaluaciones_descriptores')) {
                $placeholders = implode(',', array_fill(0, count($ids_to_delete), '?'));
                $stmt_used = $pdo->prepare("SELECT DISTINCT id_descriptor FROM evaluaciones_descriptores WHERE id_descriptor IN ($placeholders)");
                $stmt_used->execute($ids_to_delete);
                $used_ids = array_values(array_map('intval', $stmt_used->fetchAll(PDO::FETCH_COLUMN)));
                $used_map = array_fill_keys($used_ids, true);
                foreach ($ids_to_delete as $idDel) {
                    if (isset($used_map[$idDel])) {
                        $stmt_soft = $pdo->prepare("UPDATE descriptores SET estado = 0 WHERE id = :id AND indicator_id = :indicator_id");
                        $stmt_soft->execute([':id' => $idDel, ':indicator_id' => (int)$id_indicador]);
                    } else {
                        $canDelete[] = $idDel;
                    }
                }
            } else {
                $canDelete = $ids_to_delete;
            }
            if (!empty($canDelete)) {
                $placeholders = implode(',', array_fill(0, count($canDelete), '?'));
                $stmt_delete = $pdo->prepare("DELETE FROM descriptores WHERE id IN ($placeholders) AND indicator_id = ?");
                $stmt_delete->execute(array_merge($canDelete, [(int)$id_indicador]));
            }
        }

        // 4. Actualizar o Insertar
        $stmt_update = $pdo->prepare("UPDATE descriptores SET descriptor = :descriptor, orden_visual = :orden, estado = 1 WHERE id = :id AND indicator_id = :indicator_id");
        $stmt_insert = $pdo->prepare("INSERT INTO descriptores (indicator_id, descriptor, orden_visual, estado) VALUES (:indicator_id, :descriptor, :orden, 1)");

        $orden = 0;
        foreach ($descriptores as $index => $desc_texto) {
            $desc_texto = trim($desc_texto);
            if (empty($desc_texto)) continue;
            $orden++;

            $desc_id = isset($descriptor_ids[$index]) ? $descriptor_ids[$index] : '';

            if (!empty($desc_id) && in_array($desc_id, $existing_ids)) {
                // Actualizar
                $stmt_update->execute([
                    ':descriptor' => $desc_texto,
                    ':id' => $desc_id,
                    ':orden' => $orden,
                    ':indicator_id' => $id_indicador
                ]);
            } else {
                // Insertar nuevo
                $stmt_insert->execute([
                    ':indicator_id' => $id_indicador,
                    ':descriptor' => $desc_texto,
                    ':orden' => $orden
                ]);
            }
        }

        act_recalcularIndicador($pdo, (int)$id_indicador);
        $pdo->commit();
        echo json_encode(['success' => true, 'message' => 'Indicador actualizado exitosamente']);

    } catch (PDOException $e) {
        if (isset($pdo) && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log("Error en actualizar_indicador.php: " . $e->getMessage());
        
        // Mensaje amigable para errores de integridad
        if ($e->getCode() == '23000') {
            echo json_encode(['success' => false, 'error' => 'No se pueden eliminar algunos descriptores porque ya tienen evaluaciones asociadas.']);
        } else {
            echo json_encode(['success' => false, 'error' => 'Error al actualizar el indicador: ' . $e->getMessage()]);
        }
    }
} else {
    echo json_encode(['success' => false, 'error' => 'Método no permitido']);
}
