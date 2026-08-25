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
    $descripcion = trim($_POST['descripcion'] ?? '');
    $norma = trim($_POST['norma'] ?? '');
    $contexto_positivo = trim((string)($_POST['contexto_positivo'] ?? ''));
    $contexto_negativo = trim((string)($_POST['contexto_negativo'] ?? ''));
    $tipo = trim((string)($_POST['tipo'] ?? 'general'));
    $estado = isset($_POST['estado']) ? (int)$_POST['estado'] : 1;
    $departamento_ids_raw = $_POST['departamento_ids'] ?? [];
    // Los descriptores pueden venir como array simple o JSON string dependiendo del frontend
    $descriptores = isset($_POST['descriptores']) ? $_POST['descriptores'] : [];
    
    if (is_string($descriptores)) {
        $descriptores = json_decode($descriptores, true);
    }

    if (empty($descripcion) || empty($norma)) {
        echo json_encode(['success' => false, 'error' => 'La descripción y la norma son obligatorias']);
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

        $tipo = $tipo === 'especifico' ? 'especifico' : 'general';
        $estado = $estado === 1 ? 1 : 0;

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

        // Insertar indicador
        $stmt = $pdo->prepare("
            INSERT INTO indicadores (descripcion, norma, palabras_clave, tipo, estado)
            VALUES (:descripcion, :norma, NULLIF(:palabras_clave, ''), :tipo, :estado)
        ");
        $stmt->execute([
            ':descripcion' => $descripcion,
            ':norma' => $norma,
            ':palabras_clave' => $contexto_positivo,
            ':tipo' => $tipo,
            ':estado' => $estado
        ]);
        
        $id_indicador = $pdo->lastInsertId();
        $upsertContext((int)$id_indicador, 'positivo', $contexto_positivo);
        $upsertContext((int)$id_indicador, 'negativo', $contexto_negativo);

        if (!empty($departamentoIds)) {
            $stmtOrden = $pdo->prepare("SELECT COALESCE(MAX(orden_visual), 0) FROM departamento_indicador WHERE departamento_id = :d");
            $stmtIns = $pdo->prepare("
                INSERT INTO departamento_indicador (departamento_id, indicador_id, orden_visual, activo)
                VALUES (:d, :i, :o, 1)
                ON DUPLICATE KEY UPDATE activo = 1
            ");
            foreach ($departamentoIds as $deptId) {
                $stmtOrden->execute([':d' => (int)$deptId]);
                $orden = (int)$stmtOrden->fetchColumn();
                $orden++;
                $stmtIns->execute([':d' => (int)$deptId, ':i' => (int)$id_indicador, ':o' => $orden]);
            }
        }

        // Insertar descriptores
        $stmt_desc = $pdo->prepare("
            INSERT INTO descriptores (indicator_id, descriptor, orden_visual, estado)
            VALUES (:id_indicador, :descriptor, :orden, 1)
        ");

        $orden = 0;
        foreach ($descriptores as $desc) {
            $desc_texto = trim($desc);
            if (!empty($desc_texto)) {
                $orden++;
                $stmt_desc->execute([
                    ':id_indicador' => $id_indicador,
                    ':descriptor' => $desc_texto,
                    ':orden' => $orden
                ]);
            }
        }

        act_recalcularIndicador($pdo, (int)$id_indicador);
        $pdo->commit();
        echo json_encode(['success' => true, 'message' => 'Indicador creado exitosamente']);

    } catch (PDOException $e) {
        if (isset($pdo) && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log("Error en guardar_indicador.php: " . $e->getMessage());
        echo json_encode(['success' => false, 'error' => 'Error al guardar el indicador: ' . $e->getMessage()]);
    }
} else {
    echo json_encode(['success' => false, 'error' => 'Método no permitido']);
}
