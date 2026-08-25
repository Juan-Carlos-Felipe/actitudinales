<?php
session_start();
require_once '../config/database.php';

if (!isset($_SESSION['user_id'])) {
    die(json_encode(['success' => false, 'message' => 'No autorizado']));
}

if (!in_array((int)($_SESSION['id_rol'] ?? 0), [1, 2], true)) {
    die(json_encode(['success' => false, 'message' => 'No autorizado']));
}

try {
    $pdo = getDatabaseConnection();

    $pdo->exec("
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
    $pdo->exec("INSERT IGNORE INTO configuracion_academica (id) VALUES (1)");

    $hasPeriodo = (bool)$pdo->query("SHOW COLUMNS FROM configuracion_meses LIKE 'periodo'")->fetch(PDO::FETCH_ASSOC);
    if (!$hasPeriodo) {
        $pdo->exec("ALTER TABLE configuracion_meses ADD COLUMN periodo tinyint(1) NOT NULL DEFAULT 1");
    }

    $anio_academico = isset($_POST['anio_academico']) ? (int)$_POST['anio_academico'] : null;
    $tipo_periodo = isset($_POST['tipo_periodo']) ? trim((string)$_POST['tipo_periodo']) : null;
    $fecha_inicio = isset($_POST['fecha_inicio']) ? trim((string)$_POST['fecha_inicio']) : null;
    $fecha_fin = isset($_POST['fecha_fin']) ? trim((string)$_POST['fecha_fin']) : null;
    $wizard_completado = isset($_POST['wizard_completado']) ? (int)$_POST['wizard_completado'] : null;

    if ($anio_academico || $tipo_periodo !== null || $fecha_inicio || $fecha_fin || $wizard_completado !== null) {
        $stmt = $pdo->prepare("
            UPDATE configuracion_academica
            SET
                anio = COALESCE(:anio, anio),
                tipo_periodo = COALESCE(NULLIF(:tipo_periodo, ''), tipo_periodo),
                fecha_inicio = COALESCE(NULLIF(:fecha_inicio, ''), fecha_inicio),
                fecha_fin = COALESCE(NULLIF(:fecha_fin, ''), fecha_fin),
                wizard_completado = COALESCE(:wizard_completado, wizard_completado)
            WHERE id = 1
        ");
        $stmt->execute([
            ':anio' => $anio_academico ?: null,
            ':tipo_periodo' => $tipo_periodo,
            ':fecha_inicio' => $fecha_inicio,
            ':fecha_fin' => $fecha_fin,
            ':wizard_completado' => $wizard_completado !== null ? (int)$wizard_completado : null,
        ]);
    }
    
    if (isset($_POST['meses']) && is_array($_POST['meses'])) {
        // Desactivar todos los meses primero
        $pdo->exec("UPDATE configuracion_meses SET estado = 0");

        // Activar los meses seleccionados
        $meses = array_map('intval', $_POST['meses']);
        $mesPeriodo = isset($_POST['mes_periodo']) && is_array($_POST['mes_periodo']) ? $_POST['mes_periodo'] : [];
        
        // Preparar la consulta una sola vez
        $stmt = $pdo->prepare("INSERT INTO configuracion_meses (mes, estado, periodo) 
                              VALUES (?, 1, ?) 
                              ON DUPLICATE KEY UPDATE estado = 1, periodo = VALUES(periodo)");
        
        foreach ($meses as $mes) {
            $periodo = isset($mesPeriodo[$mes]) ? (int)$mesPeriodo[$mes] : 1;
            if (!in_array($periodo, [1, 2], true)) {
                $periodo = 1;
            }
            $stmt->execute([$mes, $periodo]);
        }
    }

    if (array_key_exists('mantenimiento_activo', $_POST)
        || array_key_exists('mantenimiento_titulo', $_POST)
        || array_key_exists('mantenimiento_mensaje', $_POST)
        || array_key_exists('mantenimiento_contador', $_POST)
        || array_key_exists('mantenimiento_reapertura', $_POST)) {

        ensureSystemSettingsSchema($pdo);

        $activo = isset($_POST['mantenimiento_activo']) ? 1 : 0;
        $contador = isset($_POST['mantenimiento_contador']) ? 1 : 0;
        $titulo = trim((string)($_POST['mantenimiento_titulo'] ?? ''));
        $mensaje = trim((string)($_POST['mantenimiento_mensaje'] ?? ''));
        $reaperturaRaw = trim((string)($_POST['mantenimiento_reapertura'] ?? ''));

        $reapertura = null;
        if ($reaperturaRaw !== '') {
            $dt = DateTime::createFromFormat('Y-m-d\TH:i', $reaperturaRaw);
            if ($dt instanceof DateTime) {
                $reapertura = $dt->format('Y-m-d H:i:s');
            }
        }

        $stmt = $pdo->prepare("
            UPDATE configuracion_sistema
            SET
                mantenimiento_activo = :activo,
                mantenimiento_titulo = NULLIF(:titulo, ''),
                mantenimiento_mensaje = NULLIF(:mensaje, ''),
                mantenimiento_contador = :contador,
                mantenimiento_reapertura = :reapertura
            WHERE id = 1
        ");
        $stmt->execute([
            ':activo' => $activo,
            ':titulo' => $titulo,
            ':mensaje' => $mensaje,
            ':contador' => $contador,
            ':reapertura' => $reapertura,
        ]);
    }

    if (array_key_exists('robot_activo', $_POST)
        || array_key_exists('robot_bienvenida', $_POST)
        || array_key_exists('robot_tips_docente', $_POST)
        || array_key_exists('robot_sugerencias', $_POST)) {

        ensureSystemSettingsSchema($pdo);

        $robot_activo = isset($_POST['robot_activo']) ? 1 : 0;
        $robot_tips = isset($_POST['robot_tips_docente']) ? 1 : 0;
        $robot_sugerencias = isset($_POST['robot_sugerencias']) ? 1 : 0;
        $robot_bienvenida = trim((string)($_POST['robot_bienvenida'] ?? ''));

        $stmt = $pdo->prepare("
            UPDATE configuracion_sistema
            SET
                robot_activo = :activo,
                robot_bienvenida = NULLIF(:bienvenida, ''),
                robot_tips_docente = :tips,
                robot_sugerencias = :sugerencias
            WHERE id = 1
        ");
        $stmt->execute([
            ':activo' => $robot_activo,
            ':bienvenida' => $robot_bienvenida,
            ':tips' => $robot_tips,
            ':sugerencias' => $robot_sugerencias,
        ]);
    }

    if (array_key_exists('habilitar_foto_estudiante', $_POST)
        || array_key_exists('permitir_foto_docente', $_POST)) {
        ensureSystemSettingsSchema($pdo);

        $habilitarFoto = isset($_POST['habilitar_foto_estudiante']) ? 1 : 0;
        $permitirFotoDocente = isset($_POST['permitir_foto_docente']) ? 1 : 0;

        $stmt = $pdo->prepare("
            UPDATE configuracion_sistema
            SET
                habilitar_foto_estudiante = :habilitar,
                permitir_foto_docente = :permitir_docente
            WHERE id = 1
        ");
        $stmt->execute([
            ':habilitar' => $habilitarFoto,
            ':permitir_docente' => $permitirFotoDocente,
        ]);
    }

    if (array_key_exists('smtp_enabled', $_POST)
        || array_key_exists('smtp_host', $_POST)
        || array_key_exists('smtp_port', $_POST)
        || array_key_exists('smtp_secure', $_POST)
        || array_key_exists('smtp_user', $_POST)
        || array_key_exists('smtp_pass', $_POST)
        || array_key_exists('smtp_from', $_POST)
        || array_key_exists('smtp_from_name', $_POST)) {

        ensureSystemSettingsSchema($pdo);

        $smtpEnabled = isset($_POST['smtp_enabled']) ? 1 : 0;
        $smtpHost = trim((string)($_POST['smtp_host'] ?? ''));
        $smtpPort = (int)($_POST['smtp_port'] ?? 0);
        if ($smtpPort <= 0 || $smtpPort > 65535) $smtpPort = 587;
        $smtpSecure = trim((string)($_POST['smtp_secure'] ?? 'tls'));
        if (!in_array($smtpSecure, ['tls', 'ssl', 'none'], true)) $smtpSecure = 'tls';
        $smtpUser = trim((string)($_POST['smtp_user'] ?? ''));
        $smtpPass = trim((string)($_POST['smtp_pass'] ?? ''));
        $smtpFrom = trim((string)($_POST['smtp_from'] ?? ''));
        $smtpFromName = trim((string)($_POST['smtp_from_name'] ?? ''));

        $stmt = $pdo->prepare("
            UPDATE configuracion_sistema
            SET
                smtp_enabled = :enabled,
                smtp_host = NULLIF(:host, ''),
                smtp_port = :port,
                smtp_secure = NULLIF(:secure, ''),
                smtp_user = NULLIF(:user, ''),
                smtp_pass = CASE WHEN :pass = '' THEN smtp_pass ELSE :pass END,
                smtp_from = NULLIF(:from_email, ''),
                smtp_from_name = NULLIF(:from_name, '')
            WHERE id = 1
        ");
        $stmt->execute([
            ':enabled' => $smtpEnabled,
            ':host' => $smtpHost,
            ':port' => $smtpPort,
            ':secure' => $smtpSecure,
            ':user' => $smtpUser,
            ':pass' => $smtpPass,
            ':from_email' => $smtpFrom,
            ':from_name' => $smtpFromName,
        ]);
    }
    
    echo json_encode(['success' => true]);
} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
