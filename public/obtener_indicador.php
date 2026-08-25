<?php
session_start();
require_once '../config/database.php';

// Verificar si es administrador
if (!isset($_SESSION['user_id']) || $_SESSION['id_rol'] != 1) {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'No autorizado']);
    exit;
}

if (isset($_GET['id'])) {
    $id_indicador = $_GET['id'];

    try {
        $pdo = getDatabaseConnection();
        ensureIndicadoresDepartamentoSchema($pdo);

        // Obtener datos del indicador
        $stmt = $pdo->prepare("SELECT id, descripcion, norma, palabras_clave, tipo, estado FROM indicadores WHERE id = :id");
        $stmt->execute([':id' => $id_indicador]);
        $indicador = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($indicador) {
            $stmt_ctx = $pdo->prepare("
                SELECT tipo, palabras_clave, frases_asociadas, estado
                FROM indicadores_contexto
                WHERE indicador_id = :id
                ORDER BY tipo ASC, id ASC
            ");
            $stmt_ctx->execute([':id' => $id_indicador]);
            $ctxRows = $stmt_ctx->fetchAll(PDO::FETCH_ASSOC);
            $ctx = ['positivo' => '', 'negativo' => ''];
            foreach ($ctxRows as $r) {
                $tipo = (string)($r['tipo'] ?? '');
                $kws = trim((string)($r['palabras_clave'] ?? ''));
                $phr = trim((string)($r['frases_asociadas'] ?? ''));
                $merged = trim($kws . ($kws !== '' && $phr !== '' ? "\n" : '') . $phr);
                if ($tipo === 'positivo') $ctx['positivo'] = $merged;
                if ($tipo === 'negativo') $ctx['negativo'] = $merged;
            }

            // Obtener descriptores
            $stmt_desc = $pdo->prepare("
                SELECT id, descriptor, nivel, titulo, descripcion, valor, orden_visual, estado
                FROM descriptores
                WHERE indicator_id = :id
                ORDER BY orden_visual ASC, id ASC
            ");
            $stmt_desc->execute([':id' => $id_indicador]);
            $descriptores = $stmt_desc->fetchAll(PDO::FETCH_ASSOC);

            $stmt_dept = $pdo->prepare("
                SELECT departamento_id
                FROM departamento_indicador
                WHERE indicador_id = :id AND activo = 1
                ORDER BY departamento_id ASC
            ");
            $stmt_dept->execute([':id' => $id_indicador]);
            $departamento_ids = array_values(array_map('intval', $stmt_dept->fetchAll(PDO::FETCH_COLUMN)));

            echo json_encode([
                'success' => true,
                'indicador' => $indicador,
                'contexto' => $ctx,
                'descriptores' => $descriptores,
                'departamento_ids' => $departamento_ids
            ]);
        } else {
            echo json_encode(['success' => false, 'error' => 'Indicador no encontrado']);
        }

    } catch (PDOException $e) {
        error_log("Error en obtener_indicador.php: " . $e->getMessage());
        echo json_encode(['success' => false, 'error' => 'Error al obtener datos: ' . $e->getMessage()]);
    }
} else {
    echo json_encode(['success' => false, 'error' => 'ID no proporcionado']);
}
