<?php
/**
 * Script de Automatización Cron para Recordatorio Mensual a Docentes
 * Liceo Técnico Puente Ñuble
 * Zona horaria: America/Santiago
 *
 * Línea de Cron sugerida (ejecutar diariamente cada hora):
 * 0 * * * * php /ruta/al/proyecto/cron_recordatorio_docentes.php >> /ruta/al/proyecto/cron_recordatorio.log 2>&1
 */

date_default_timezone_set('America/Santiago');

if (PHP_SAPI !== 'cli' && !defined('CRON_SIMULATION')) {
    http_response_code(403);
    die("Acceso denegado. Este script solo debe ser ejecutado vía CLI o Cron.");
}

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/mail.php';

echo "[" . date('Y-m-d H:i:s') . "] Iniciando verificación de recordatorio mensual...\n";

try {
    $db = getDatabaseConnection();

    // 1. Verificar si existe la tabla de configuración
    if (!dbTableExists($db, 'configuracion_recordatorio_mensual')) {
        echo "[" . date('Y-m-d H:i:s') . "] La tabla 'configuracion_recordatorio_mensual' no existe. Saliendo.\n";
        exit(0);
    }

    // 2. Obtener la configuración activa
    $stmt = $db->query("SELECT * FROM configuracion_recordatorio_mensual WHERE id = 1 AND activo = 1 LIMIT 1");
    $config = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$config) {
        echo "[" . date('Y-m-d H:i:s') . "] El recordatorio mensual automático no está activo o configurado.\n";
        exit(0);
    }

    $diaProgramado = (int)($config['dia_mes'] ?? 25);
    $horaProgramada = (string)($config['hora'] ?? '09:00:00');
    $asunto = (string)($config['asunto'] ?? 'Recordatorio Actitudinales');
    $mensaje = (string)($config['mensaje'] ?? '');
    $destinatario = 'profesores@liceotecnicopuentenuble.cl';

    $diaActual = (int)date('j');
    $horaActual = date('H:i:s');
    $periodoActual = date('Y-m');

    // 3. Verificar si hoy corresponde según día programado
    if ($diaActual < $diaProgramado) {
        echo "[" . date('Y-m-d H:i:s') . "] Hoy (día {$diaActual}) es anterior al día programado ({$diaProgramado}). Omitiendo.\n";
        exit(0);
    }

    // 4. Verificar si ya fue enviado en el periodo mensual actual
    if (dbTableExists($db, 'log_recordatorio_docentes')) {
        $stmtLogCheck = $db->prepare("
            SELECT COUNT(*)
            FROM log_recordatorio_docentes
            WHERE periodo_mes = :periodo
              AND destinatario = :dest
              AND resultado = 'exito'
        ");
        $stmtLogCheck->execute([
            ':periodo' => $periodoActual,
            ':dest' => $destinatario
        ]);
        $yaEnviado = ((int)$stmtLogCheck->fetchColumn()) > 0;

        if ($yaEnviado) {
            echo "[" . date('Y-m-d H:i:s') . "] El recordatorio para el periodo {$periodoActual} ya fue enviado previamente. Evitando duplicado.\n";
            exit(0);
        }
    }

    // 5. Preparar correo e intentar el envío
    echo "[" . date('Y-m-d H:i:s') . "] Enviando recordatorio a {$destinatario} para el periodo {$periodoActual}...\n";

    $htmlBody = act_email_masivo_html($db, $asunto, $mensaje);
    $res = sendBulkEmail([$destinatario], $asunto, $htmlBody, 'notifications', $db, 'recordatorio');

    $enviados = (int)($res['sent'] ?? 0);
    $errores = (int)($res['errors'] ?? 0);
    $resultado = $enviados > 0 ? 'exito' : 'error';
    $msgError = $errores > 0 ? 'Ocurrieron errores al enviar mediante PHPMailer' : null;

    // 6. Registrar en el log de recordatorios
    if (dbTableExists($db, 'log_recordatorio_docentes')) {
        $stmtLog = $db->prepare("
            INSERT INTO log_recordatorio_docentes (periodo_mes, destinatario, asunto, resultado, mensaje_error, modo)
            VALUES (:periodo, :dest, :asunto, :res, :err, 'cron')
        ");
        $stmtLog->execute([
            ':periodo' => $periodoActual,
            ':dest' => $destinatario,
            ':asunto' => $asunto,
            ':res' => $resultado,
            ':err' => $msgError
        ]);
    }

    echo "[" . date('Y-m-d H:i:s') . "] Proceso completado. Enviados: {$enviados}, Errores: {$errores}.\n";

} catch (Throwable $e) {
    echo "[" . date('Y-m-d H:i:s') . "] ERROR CRÍTICO: " . $e->getMessage() . "\n";
    exit(1);
}
