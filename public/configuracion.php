<?php
session_start();
$pagina = 'configuracion';

$action = (string)($_GET['action'] ?? '');
$isMailAction = in_array($action, ['mail-save', 'mail-test', 'mail-get'], true);

if (!isset($_SESSION['user_id'])) {
    if ($isMailAction) {
        header('Content-Type: application/json; charset=utf-8');
        http_response_code(401);
        echo json_encode(['success' => false, 'message' => 'No autorizado.'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
    header("Location: index.php");
    exit;
}

if (!in_array((int)($_SESSION['id_rol'] ?? 0), [1, 2], true)) {
    if ($isMailAction) {
        header('Content-Type: application/json; charset=utf-8');
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Acceso denegado.'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
    header("Location: dashboard.php");
    exit;
}

require_once '../config/database.php';
require_once '../config/mail.php';
$conexion = getDatabaseConnection();

ensureSystemSettingsSchema($conexion);
$maint = getSystemMaintenanceSettings($conexion);
$maintActivo = (int)($maint['mantenimiento_activo'] ?? 0) === 1;
$maintTitulo = (string)($maint['mantenimiento_titulo'] ?? 'Sistema en mantenimiento');
$maintMensaje = (string)($maint['mantenimiento_mensaje'] ?? '');
$maintContador = (int)($maint['mantenimiento_contador'] ?? 0) === 1;
$maintReaperturaDtLocal = '';
if (!empty($maint['mantenimiento_reapertura'])) {
    try {
        $dt = new DateTime((string)$maint['mantenimiento_reapertura']);
        $maintReaperturaDtLocal = $dt->format('Y-m-d\TH:i');
    } catch (Throwable $e) {
    }
}

$robotActivo = true;
$robotBienvenida = '';
$robotTipsDocente = true;
$robotSugerencias = true;
$habilitarFotoEstudiante = false;
$permitirFotoDocente = false;
$mailActive = false;
$mailFromName = '';
$mailFromEmail = '';
$mailSmtpHost = '';
$mailSmtpPort = 587;
$mailSmtpUser = '';
$mailSmtpSecure = 'tls';
$mailSmtpTimeout = 15;
$mailAllowPasswordRecovery = true;
$mailAllowNotifications = false;
$mailHasPass = false;
try {
    $rowCfg = $conexion->query("SELECT robot_activo, robot_bienvenida, robot_tips_docente, robot_sugerencias, habilitar_foto_estudiante, permitir_foto_docente FROM configuracion_sistema WHERE id = 1 LIMIT 1")->fetch(PDO::FETCH_ASSOC);
    if (is_array($rowCfg)) {
        $robotActivo = (int)($rowCfg['robot_activo'] ?? 1) === 1;
        $robotBienvenida = (string)($rowCfg['robot_bienvenida'] ?? '');
        $robotTipsDocente = (int)($rowCfg['robot_tips_docente'] ?? 1) === 1;
        $robotSugerencias = (int)($rowCfg['robot_sugerencias'] ?? 1) === 1;
        $habilitarFotoEstudiante = (int)($rowCfg['habilitar_foto_estudiante'] ?? 0) === 1;
        $permitirFotoDocente = (int)($rowCfg['permitir_foto_docente'] ?? 0) === 1;
    }
} catch (Throwable $e) {
}

ensureSystemMailSettingsSchema($conexion);
try {
    $rowMail = $conexion->query("
        SELECT is_active, from_name, from_email, smtp_host, smtp_port, smtp_user, smtp_pass, smtp_secure, smtp_timeout, allow_password_recovery, allow_notifications
        FROM system_mail_settings
        WHERE id = 1
        LIMIT 1
    ")->fetch(PDO::FETCH_ASSOC);
    if (is_array($rowMail)) {
        $mailActive = (int)($rowMail['is_active'] ?? 0) === 1;
        $mailFromName = (string)($rowMail['from_name'] ?? '');
        $mailFromEmail = (string)($rowMail['from_email'] ?? '');
        $mailSmtpHost = (string)($rowMail['smtp_host'] ?? '');
        $mailSmtpPort = (int)($rowMail['smtp_port'] ?? 587) ?: 587;
        $mailSmtpUser = (string)($rowMail['smtp_user'] ?? '');
        $mailSmtpSecure = (string)($rowMail['smtp_secure'] ?? 'tls') ?: 'tls';
        $mailSmtpTimeout = (int)($rowMail['smtp_timeout'] ?? 15) ?: 15;
        $mailAllowPasswordRecovery = (int)($rowMail['allow_password_recovery'] ?? 1) === 1;
        $mailAllowNotifications = (int)($rowMail['allow_notifications'] ?? 0) === 1;
        $mailHasPass = trim((string)($rowMail['smtp_pass'] ?? '')) !== '';
    }
} catch (Throwable $e) {
}

$mailDriver = act_mail_driver();
$mailIsResend = $mailDriver === 'resend';
$mailEnvFromAddress = act_mail_env('MAIL_FROM_ADDRESS', '');
$mailEnvFromName = act_mail_env('MAIL_FROM_NAME', '');
$mailEnvResendKeySet = act_mail_env('RESEND_API_KEY', '') !== '';
if ($action === 'mail-save' || $action === 'mail-test' || $action === 'mail-get') {
    header('Content-Type: application/json; charset=utf-8');

    $rid = '';
    try {
        $rid = bin2hex(random_bytes(6));
    } catch (Throwable $e) {
        $rid = (string)time();
    }

    $json = function (array $data, int $status = 200): void {
        http_response_code($status);
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    };

    $log = function (string $event, array $ctx = []) use ($rid): void {
        error_log('ACT_MAIL ' . json_encode(array_merge(['rid' => $rid, 'event' => $event, 'ts' => date('c')], $ctx), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    };

    if ($action === 'mail-get') {
        try {
            ensureSystemMailSettingsSchema($conexion);
            $row = $conexion->query("
                SELECT is_active, from_name, from_email, smtp_host, smtp_port, smtp_user, smtp_secure, smtp_timeout, allow_password_recovery, allow_notifications,
                       (CASE WHEN smtp_pass IS NULL OR smtp_pass = '' THEN 0 ELSE 1 END) AS has_pass,
                       updated_at
                FROM system_mail_settings
                WHERE id = 1
                LIMIT 1
            ")->fetch(PDO::FETCH_ASSOC) ?: [];

            $json(['success' => true, 'data' => $row], 200);
        } catch (Throwable $e) {
            $log('mail_get_error', ['error' => $e->getMessage()]);
            $json(['success' => false, 'message' => 'No se pudo obtener la configuración.'], 200);
        }
    }

    $smtpSend = function (array $opts): array {
        $host = (string)($opts['host'] ?? '');
        $port = (int)($opts['port'] ?? 0);
        $secure = (string)($opts['secure'] ?? '');
        $username = (string)($opts['username'] ?? '');
        $password = (string)($opts['password'] ?? '');
        $from = (string)($opts['from'] ?? '');
        $to = (string)($opts['to'] ?? '');
        $subject = (string)($opts['subject'] ?? '');
        $body = (string)($opts['body'] ?? '');
        $timeout = (int)($opts['timeout'] ?? 15);
        if ($timeout < 5) $timeout = 5;
        if ($timeout > 60) $timeout = 60;

        if ($host === '' || $port <= 0 || $from === '' || $to === '' || $subject === '') {
            return [false, 'Configuración SMTP incompleta.'];
        }

        $transport = $secure === 'ssl' ? ('ssl://' . $host) : $host;
        $fp = @stream_socket_client($transport . ':' . $port, $errno, $errstr, $timeout, STREAM_CLIENT_CONNECT);
        if (!$fp) {
            return [false, 'No se pudo conectar al servidor SMTP.'];
        }

        stream_set_timeout($fp, $timeout);

        $readResp = function () use ($fp): string {
            $data = '';
            while (!feof($fp)) {
                $line = fgets($fp, 515);
                if ($line === false) break;
                $data .= $line;
                if (isset($line[3]) && $line[3] === ' ') break;
            }
            return $data;
        };

        $readCode = function () use ($readResp): int {
            $resp = $readResp();
            if ($resp === '' || strlen($resp) < 3) return 0;
            return (int)substr($resp, 0, 3);
        };

        $expect = function (array $codes) use ($readCode): bool {
            $code = $readCode();
            return in_array($code, $codes, true);
        };

        $send = function (string $cmd) use ($fp): void {
            fwrite($fp, $cmd . "\r\n");
        };

        $clientName = 'actitudinales';
        if (!$expect([220])) {
            fclose($fp);
            return [false, 'Respuesta inválida del servidor SMTP.'];
        }

        $send('EHLO ' . $clientName);
        if (!$expect([250])) {
            $send('HELO ' . $clientName);
            if (!$expect([250])) {
                fclose($fp);
                return [false, 'No se pudo inicializar sesión SMTP.'];
            }
        }

        if ($secure === 'tls') {
            $send('STARTTLS');
            if (!$expect([220])) {
                fclose($fp);
                return [false, 'El servidor SMTP no aceptó STARTTLS.'];
            }
            $cryptoOk = @stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT);
            if ($cryptoOk !== true) {
                fclose($fp);
                return [false, 'No se pudo establecer canal TLS con el servidor SMTP.'];
            }
            $send('EHLO ' . $clientName);
            if (!$expect([250])) {
                fclose($fp);
                return [false, 'No se pudo renegociar EHLO tras STARTTLS.'];
            }
        }

        if ($username !== '' || $password !== '') {
            $send('AUTH LOGIN');
            if (!$expect([334])) {
                fclose($fp);
                return [false, 'El servidor SMTP no aceptó AUTH LOGIN.'];
            }
            $send(base64_encode($username));
            if (!$expect([334])) {
                fclose($fp);
                return [false, 'Usuario SMTP rechazado.'];
            }
            $send(base64_encode($password));
            if (!$expect([235])) {
                fclose($fp);
                return [false, 'Credenciales SMTP inválidas.'];
            }
        }

        $fromEmail = $from;
        if (preg_match('/<([^>]+)>/', $from, $m)) {
            $fromEmail = trim($m[1]);
        }

        $send('MAIL FROM:<' . $fromEmail . '>');
        if (!$expect([250])) {
            fclose($fp);
            return [false, 'El servidor SMTP rechazó el remitente.'];
        }

        $send('RCPT TO:<' . $to . '>');
        if (!$expect([250, 251])) {
            fclose($fp);
            return [false, 'El servidor SMTP rechazó el destinatario.'];
        }

        $send('DATA');
        if (!$expect([354])) {
            fclose($fp);
            return [false, 'El servidor SMTP rechazó DATA.'];
        }

        $headers = [];
        $headers[] = 'From: ' . $from;
        $headers[] = 'To: ' . $to;
        $headers[] = 'Subject: ' . $subject;
        $headers[] = 'MIME-Version: 1.0';
        $headers[] = 'Content-Type: text/plain; charset=UTF-8';
        $headers[] = 'Content-Transfer-Encoding: 8bit';

        $data = implode("\r\n", $headers) . "\r\n\r\n" . $body;
        $data = str_replace("\r\n.", "\r\n..", $data);
        $data = str_replace("\n", "\r\n", str_replace("\r\n", "\n", $data));

        fwrite($fp, $data . "\r\n.\r\n");
        if (!$expect([250])) {
            fclose($fp);
            return [false, 'El servidor SMTP no aceptó el mensaje.'];
        }

        $send('QUIT');
        fclose($fp);
        return [true, ''];
    };

    if ($action === 'mail-save') {
        try {
            ensureSystemMailSettingsSchema($conexion);

            $driver = act_mail_driver();
            $isActive = isset($_POST['is_active']) ? 1 : 0;
            $fromName = trim((string)(array_key_exists('from_name', $_POST) ? $_POST['from_name'] : ''));
            $fromEmail = trim((string)(array_key_exists('from_email', $_POST) ? $_POST['from_email'] : ''));
            $smtpHost = trim((string)(array_key_exists('smtp_host', $_POST) ? $_POST['smtp_host'] : ''));
            $smtpPort = array_key_exists('smtp_port', $_POST) ? (int)$_POST['smtp_port'] : 0;
            $smtpUser = trim((string)(array_key_exists('smtp_user', $_POST) ? $_POST['smtp_user'] : ''));
            $smtpPass = trim((string)(array_key_exists('smtp_pass', $_POST) ? $_POST['smtp_pass'] : ''));
            $smtpSecure = strtolower(trim((string)(array_key_exists('smtp_secure', $_POST) ? $_POST['smtp_secure'] : '')));
            $smtpTimeout = array_key_exists('smtp_timeout', $_POST) ? (int)$_POST['smtp_timeout'] : 0;
            $allowRecovery = isset($_POST['allow_password_recovery']) ? 1 : 0;
            $allowNotif = isset($_POST['allow_notifications']) ? 1 : 0;

            if ($smtpPort < 0 || $smtpPort > 65535) $smtpPort = 0;
            if ($smtpTimeout < 0) $smtpTimeout = 0;

            $existingPass = '';
            $existingRow = [];
            try {
                $existingPass = (string)($conexion->query("SELECT smtp_pass FROM system_mail_settings WHERE id = 1")->fetchColumn() ?: '');
                $existingRow = $conexion->query("
                    SELECT from_name, from_email, smtp_host, smtp_port, smtp_user, smtp_secure, smtp_timeout
                    FROM system_mail_settings
                    WHERE id = 1
                    LIMIT 1
                ")->fetch(PDO::FETCH_ASSOC) ?: [];
            } catch (Throwable $e) {
            }

            if ($isActive === 1) {
                if ($driver === 'resend') {
                    $apiKey = act_mail_env('RESEND_API_KEY', '');
                    if ($apiKey === '') $json(['success' => false, 'message' => 'RESEND_API_KEY no está configurada en el servidor.'], 200);

                    $envFrom = act_mail_env('MAIL_FROM_ADDRESS', '');
                    $effectiveFrom = $envFrom !== '' ? $envFrom : $fromEmail;
                    if ($effectiveFrom === '' || !filter_var($effectiveFrom, FILTER_VALIDATE_EMAIL)) {
                        $json(['success' => false, 'message' => 'Debes configurar MAIL_FROM_ADDRESS o un correo remitente válido.'], 200);
                    }
                } else {
                    $effectiveFromName = $fromName !== '' ? $fromName : (string)($existingRow['from_name'] ?? '');
                    $effectiveFromEmail = $fromEmail !== '' ? $fromEmail : (string)($existingRow['from_email'] ?? '');
                    $effectiveSmtpHost = $smtpHost !== '' ? $smtpHost : (string)($existingRow['smtp_host'] ?? '');
                    $effectiveSmtpUser = $smtpUser !== '' ? $smtpUser : (string)($existingRow['smtp_user'] ?? '');
                    $effectiveSmtpPort = $smtpPort > 0 ? $smtpPort : (int)($existingRow['smtp_port'] ?? 0);
                    if ($effectiveSmtpPort <= 0 || $effectiveSmtpPort > 65535) $effectiveSmtpPort = 587;
                    $effectiveSecure = $smtpSecure !== '' ? $smtpSecure : (string)($existingRow['smtp_secure'] ?? 'tls');
                    $effectiveSecure = strtolower(trim($effectiveSecure));
                    if (!in_array($effectiveSecure, ['tls', 'ssl', 'none'], true)) $effectiveSecure = 'tls';
                    $effectiveTimeout = $smtpTimeout > 0 ? $smtpTimeout : (int)($existingRow['smtp_timeout'] ?? 15);
                    if ($effectiveTimeout < 5) $effectiveTimeout = 5;
                    if ($effectiveTimeout > 60) $effectiveTimeout = 60;

                    if ($effectiveFromName === '') $json(['success' => false, 'message' => 'El nombre del remitente es obligatorio.'], 200);
                    if ($effectiveFromEmail === '' || !filter_var($effectiveFromEmail, FILTER_VALIDATE_EMAIL)) $json(['success' => false, 'message' => 'El correo remitente no es válido.'], 200);
                    if ($effectiveSmtpHost === '') $json(['success' => false, 'message' => 'El servidor SMTP es obligatorio.'], 200);
                    if ($effectiveSmtpUser === '') $json(['success' => false, 'message' => 'El usuario SMTP es obligatorio.'], 200);
                    if ($smtpPass === '' && trim($existingPass) === '') $json(['success' => false, 'message' => 'La contraseña SMTP es obligatoria.'], 200);

                    $fromName = $effectiveFromName;
                    $fromEmail = $effectiveFromEmail;
                    $smtpHost = $effectiveSmtpHost;
                    $smtpUser = $effectiveSmtpUser;
                    $smtpPort = $effectiveSmtpPort;
                    $smtpSecure = $effectiveSecure;
                    $smtpTimeout = $effectiveTimeout;
                }
            }

            if ($driver === 'resend') {
                $stmt = $conexion->prepare("
                    UPDATE system_mail_settings
                    SET
                        is_active = :active,
                        allow_password_recovery = :allow_recovery,
                        allow_notifications = :allow_notifications
                    WHERE id = 1
                ");
                $stmt->execute([
                    ':active' => $isActive,
                    ':allow_recovery' => $allowRecovery,
                    ':allow_notifications' => $allowNotif,
                ]);
            } else {
                $stmt = $conexion->prepare("
                    UPDATE system_mail_settings
                    SET
                        is_active = :active,
                        from_name = CASE WHEN :from_name = '' THEN from_name ELSE :from_name END,
                        from_email = CASE WHEN :from_email = '' THEN from_email ELSE :from_email END,
                        smtp_host = CASE WHEN :smtp_host = '' THEN smtp_host ELSE :smtp_host END,
                        smtp_port = CASE WHEN :smtp_port = 0 THEN smtp_port ELSE :smtp_port END,
                        smtp_user = CASE WHEN :smtp_user = '' THEN smtp_user ELSE :smtp_user END,
                        smtp_pass = CASE WHEN :smtp_pass = '' THEN smtp_pass ELSE :smtp_pass END,
                        smtp_secure = CASE WHEN :smtp_secure = '' THEN smtp_secure ELSE :smtp_secure END,
                        smtp_timeout = CASE WHEN :smtp_timeout = 0 THEN smtp_timeout ELSE :smtp_timeout END,
                        allow_password_recovery = :allow_recovery,
                        allow_notifications = :allow_notifications
                    WHERE id = 1
                ");
                $stmt->execute([
                    ':active' => $isActive,
                    ':from_name' => $fromName,
                    ':from_email' => $fromEmail,
                    ':smtp_host' => $smtpHost,
                    ':smtp_port' => $smtpPort,
                    ':smtp_user' => $smtpUser,
                    ':smtp_pass' => $smtpPass,
                    ':smtp_secure' => $smtpSecure,
                    ':smtp_timeout' => $smtpTimeout,
                    ':allow_recovery' => $allowRecovery,
                    ':allow_notifications' => $allowNotif,
                ]);
            }

            $hasPass = $smtpPass !== '' || trim($existingPass) !== '';
            $log('mail_save_ok', [
                'active' => $isActive === 1,
                'has_pass' => $hasPass,
                'allow_password_recovery' => $allowRecovery === 1,
                'allow_notifications' => $allowNotif === 1,
            ]);
            $json(['success' => true, 'message' => 'Configuración guardada.', 'has_pass' => $hasPass], 200);
        } catch (Throwable $e) {
            $log('mail_save_error', ['error' => $e->getMessage()]);
            $json(['success' => false, 'message' => 'No se pudo guardar la configuración.'], 200);
        }
    }

    if ($action === 'mail-test') {
        try {
            ensureSystemMailSettingsSchema($conexion);

            $to = trim((string)($_POST['correo_destino_prueba'] ?? ''));
            if ($to === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
                $json(['success' => false, 'message' => 'El correo destino de prueba no es válido.'], 200);
            }

            $row = $conexion->query("
                SELECT is_active, from_name, from_email, smtp_host, smtp_port, smtp_user, smtp_pass, smtp_secure, smtp_timeout
                FROM system_mail_settings
                WHERE id = 1
                LIMIT 1
            ")->fetch(PDO::FETCH_ASSOC) ?: [];

            $isActive = (int)($row['is_active'] ?? 0) === 1;
            $fromName = trim((string)($row['from_name'] ?? ''));
            $fromEmail = trim((string)($row['from_email'] ?? ''));
            $smtpHost = trim((string)($row['smtp_host'] ?? ''));
            $smtpPort = (int)($row['smtp_port'] ?? 0);
            $smtpUser = trim((string)($row['smtp_user'] ?? ''));
            $smtpPass = (string)($row['smtp_pass'] ?? '');
            $smtpSecure = strtolower(trim((string)($row['smtp_secure'] ?? 'tls')));
            $smtpTimeout = (int)($row['smtp_timeout'] ?? 15);
            if ($smtpTimeout < 5) $smtpTimeout = 5;
            if ($smtpTimeout > 60) $smtpTimeout = 60;
            if (!in_array($smtpSecure, ['tls', 'ssl', 'none'], true)) $smtpSecure = 'tls';

            if (!$isActive) $json(['success' => false, 'message' => 'El servicio de correo está desactivado.'], 200);
            $driver = act_mail_driver();
            if ($driver === 'resend') {
                if (act_mail_env('RESEND_API_KEY', '') === '') $json(['success' => false, 'message' => 'RESEND_API_KEY no está configurada en el servidor.'], 200);
                $envFrom = act_mail_env('MAIL_FROM_ADDRESS', '');
                $effectiveFrom = $envFrom !== '' ? $envFrom : $fromEmail;
                if ($effectiveFrom === '' || !filter_var($effectiveFrom, FILTER_VALIDATE_EMAIL)) $json(['success' => false, 'message' => 'Remitente no configurado correctamente.'], 200);
            } else {
                if ($fromName === '' || $fromEmail === '' || !filter_var($fromEmail, FILTER_VALIDATE_EMAIL)) $json(['success' => false, 'message' => 'Remitente no configurado correctamente.'], 200);
                if ($smtpHost === '' || $smtpPort <= 0 || $smtpPort > 65535) $json(['success' => false, 'message' => 'Servidor SMTP no configurado correctamente.'], 200);
                if ($smtpUser === '' || trim($smtpPass) === '') $json(['success' => false, 'message' => 'Credenciales SMTP no configuradas.'], 200);
            }

            $subject = $driver === 'resend' ? 'Prueba Resend - Actitudinales' : 'Prueba SMTP - Actitudinales';
            $html = '<p>Correo de prueba enviado desde Actitudinales.</p><p>Fecha: ' . htmlspecialchars(date('Y-m-d H:i:s'), ENT_QUOTES, 'UTF-8') . '</p>';

            $log('mail_test_attempt', [
                'driver' => $driver,
                'smtp_host' => $smtpHost !== '' ? $smtpHost : null,
                'smtp_port' => $smtpPort > 0 ? $smtpPort : null,
                'smtp_secure' => $smtpSecure !== '' ? $smtpSecure : null,
            ]);

            [$ok, $err] = sendEmail($to, $subject, $html, 'test', $conexion);

            $log('mail_test_result', ['ok' => (bool)$ok, 'error' => $err]);

            if (!$ok) $json(['success' => false, 'message' => 'No se pudo enviar el correo.', 'error' => $err], 200);
            $json(['success' => true, 'message' => 'Correo enviado correctamente.'], 200);
        } catch (Throwable $e) {
            $log('mail_test_error', ['error' => $e->getMessage()]);
            $json(['success' => false, 'message' => 'No se pudo enviar el correo.'], 200);
        }
    }
}
?>

<?php include 'includes/header.php'; ?>
<?php 
if (isset($_SESSION['id_rol']) && $_SESSION['id_rol'] == 3) {
    include 'includes/navbar_profesor.php';
} else {
    include 'includes/navbar.php';
}
?>

<!-- [ Main Content ] start -->
<main class="admin-main">
    <div class="container-fluid">
        <!-- [ breadcrumb ] start -->
        <div class="page-header">
            <div class="page-block">
                <div class="row align-items-center">
                    <div class="col-md-12">
                        <div class="page-header-title">
                            <h5 class="mb-0">Configuración del Sistema</h5>
                        </div>
                        <ul class="breadcrumb">
                            <li class="breadcrumb-item"><a href="dashboard.php"><i class="bi bi-house"></i></a></li>
                            <li class="breadcrumb-item active">Configuración</li>
                        </ul>
                    </div>
                </div>
            </div>
        </div>
        <!-- [ breadcrumb ] end -->

        <!-- [ Main Content ] start -->
        <div class="row">
            <!-- Configuración de Períodos -->
            <div class="col-xl-12 mb-4">
                <div class="card shadow-sm border-0">
                    <div class="card-header bg-white border-bottom-0">
                        <h5 class="mb-0 text-primary">Configuración de Períodos de Calificación</h5>
                    </div>
                    <div class="card-body">
                        <form id="formConfiguracion">
                            <div class="row">
                                <?php
                                $meses = array(
                                    1 => "Enero", 2 => "Febrero", 3 => "Marzo",
                                    4 => "Abril", 5 => "Mayo", 6 => "Junio",
                                    7 => "Julio", 8 => "Agosto", 9 => "Septiembre",
                                    10 => "Octubre", 11 => "Noviembre", 12 => "Diciembre"
                                );

                                // Consultar meses habilitados con PDO
                                try {
                                    $query = "SELECT mes, estado FROM configuracion_meses";
                                    $stmt = $conexion->query($query);
                                    $meses_habilitados = array();
                                    
                                    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                                        $meses_habilitados[$row['mes']] = $row['estado'];
                                    }
                                } catch (Exception $e) {
                                    echo '<div class="alert alert-danger">Error al cargar meses: ' . $e->getMessage() . '</div>';
                                }

                                foreach ($meses as $num => $nombre) {
                                    $checked = isset($meses_habilitados[$num]) && $meses_habilitados[$num] == 1 ? 'checked' : '';
                                    ?>
                                    <div class="col-md-3 mb-3">
                                        <div class="form-check form-switch">
                                            <input type="checkbox" class="form-check-input" 
                                                   id="mes<?php echo $num; ?>" 
                                                   name="meses[]" 
                                                   value="<?php echo $num; ?>"
                                                   <?php echo $checked; ?>>
                                            <label class="form-check-label" for="mes<?php echo $num; ?>">
                                                <?php echo $nombre; ?>
                                            </label>
                                        </div>
                                    </div>
                                    <?php
                                }
                                ?>
                            </div>
                            <div class="mt-3">
                                <button type="submit" class="btn btn-primary">
                                    <i class="bi bi-save me-1"></i> Guardar Configuración
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            <div class="col-xl-12 mb-4" id="robot-tutor-config">
                <div class="card shadow-sm border-0">
                    <div class="card-header bg-white border-bottom-0">
                        <h5 class="mb-0 text-primary">Robot Tutor PRO</h5>
                    </div>
                    <div class="card-body">
                        <form id="formRobotTutor">
                            <div class="row g-3">
                                <div class="col-12">
                                    <div class="form-check form-switch">
                                        <input class="form-check-input" type="checkbox" id="robot_activo" name="robot_activo" <?php echo $robotActivo ? 'checked' : ''; ?>>
                                        <label class="form-check-label fw-semibold" for="robot_activo">Activar Robot Tutor</label>
                                    </div>
                                    <div class="small text-muted mt-1">Muestra u oculta el asistente flotante para todos los usuarios.</div>
                                </div>

                                <div class="col-md-6">
                                    <div class="form-check form-switch">
                                        <input class="form-check-input" type="checkbox" id="robot_sugerencias" name="robot_sugerencias" <?php echo $robotSugerencias ? 'checked' : ''; ?>>
                                        <label class="form-check-label fw-semibold" for="robot_sugerencias">Sugerencias automáticas por página</label>
                                    </div>
                                    <div class="small text-muted mt-1">Muestra recomendaciones contextuales según la sección actual.</div>
                                </div>

                                <div class="col-md-6">
                                    <div class="form-check form-switch">
                                        <input class="form-check-input" type="checkbox" id="robot_tips_docente" name="robot_tips_docente" <?php echo $robotTipsDocente ? 'checked' : ''; ?>>
                                        <label class="form-check-label fw-semibold" for="robot_tips_docente">Tips pedagógicos para docentes</label>
                                    </div>
                                    <div class="small text-muted mt-1">Muestra tips breves al abrir la evaluación de indicadores.</div>
                                </div>

                                <div class="col-12">
                                    <label class="form-label fw-semibold" for="robot_bienvenida">Mensaje de bienvenida</label>
                                    <input type="text" class="form-control" id="robot_bienvenida" name="robot_bienvenida" maxlength="220" value="<?php echo htmlspecialchars($robotBienvenida, ENT_QUOTES, 'UTF-8'); ?>" placeholder="Ej: Hola, estoy aquí para ayudarte a usar Actitudinales.">
                                    <div class="small text-muted mt-1">Se muestra en el chat la primera vez que el usuario abre el asistente.</div>
                                </div>

                                <div class="col-12 d-flex flex-column flex-md-row gap-2 justify-content-end">
                                    <button type="submit" class="btn btn-primary" id="btnGuardarRobotTutor">
                                        <i class="bi bi-save me-1"></i> Guardar Robot Tutor
                                    </button>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            <div class="col-xl-12 mb-4" id="foto-estudiante-config">
                <div class="card shadow-sm border-0">
                    <div class="card-header bg-white border-bottom-0">
                        <h5 class="mb-0 text-primary">Foto de estudiante</h5>
                    </div>
                    <div class="card-body">
                        <form id="formFotoEstudiante">
                            <div class="row g-3">
                                <div class="col-12">
                                    <div class="form-check form-switch">
                                        <input class="form-check-input" type="checkbox" id="habilitar_foto_estudiante" name="habilitar_foto_estudiante" <?php echo $habilitarFotoEstudiante ? 'checked' : ''; ?>>
                                        <label class="form-check-label fw-semibold" for="habilitar_foto_estudiante">Habilitar foto de estudiante</label>
                                    </div>
                                    <div class="small text-muted mt-1">Activa la captura/subida de fotos para identificar estudiantes.</div>
                                </div>

                                <div class="col-12">
                                    <div class="form-check form-switch">
                                        <input class="form-check-input" type="checkbox" id="permitir_foto_docente" name="permitir_foto_docente" <?php echo $permitirFotoDocente ? 'checked' : ''; ?>>
                                        <label class="form-check-label fw-semibold" for="permitir_foto_docente">Permitir a docentes subir/tomar foto</label>
                                    </div>
                                    <div class="small text-muted mt-1">Solo aplica si “Habilitar foto de estudiante” está activo.</div>
                                </div>

                                <div class="col-12 d-flex flex-column flex-md-row gap-2 justify-content-end">
                                    <button type="submit" class="btn btn-primary" id="btnGuardarFotoEstudiante">
                                        <i class="bi bi-save me-1"></i> Guardar foto de estudiante
                                    </button>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            <div class="col-xl-12 mb-4" id="correo-recuperacion-config">
                <div class="card shadow-sm border-0">
                    <div class="card-header bg-white border-bottom-0">
                        <h5 class="mb-0 text-primary">Configuración de correo</h5>
                    </div>
                    <div class="card-body">
                        <form id="formMailSettings">
                            <div class="row g-3">
                                <div class="col-12">
                                    <div class="form-check form-switch">
                                        <input class="form-check-input" type="checkbox" id="is_active" name="is_active" <?php echo $mailActive ? 'checked' : ''; ?>>
                                        <label class="form-check-label fw-semibold" for="is_active">Servicio activo</label>
                                    </div>
                                    <?php if ($mailIsResend): ?>
                                        <div class="small text-muted mt-1 d-flex flex-wrap gap-2 align-items-center">
                                            <span>Proveedor: <span class="badge bg-primary">Resend</span></span>
                                            <span>API Key: <?php if ($mailEnvResendKeySet): ?><span class="badge bg-success">Configurada</span><?php else: ?><span class="badge bg-secondary">No configurada</span><?php endif; ?></span>
                                        </div>
                                    <?php else: ?>
                                        <div class="small text-muted mt-1">
                                            Contraseña SMTP:
                                            <?php if ($mailHasPass): ?>
                                                <span class="badge bg-success">Configurada</span>
                                            <?php else: ?>
                                                <span class="badge bg-secondary">No configurada</span>
                                            <?php endif; ?>
                                        </div>
                                    <?php endif; ?>
                                </div>

                                <?php if ($mailIsResend): ?>
                                    <div class="col-12 d-flex flex-column flex-md-row gap-2 justify-content-start">
                                        <a class="btn btn-outline-primary" href="https://resend.com/dashboard" target="_blank" rel="noopener noreferrer">
                                            <i class="bi bi-box-arrow-up-right me-1"></i> Abrir Resend
                                        </a>
                                    </div>
                                    <div class="col-12">
                                        <div class="alert alert-light border-primary mb-0">
                                            <div class="small">
                                                El remitente se configura en el servidor mediante <span class="fw-semibold">MAIL_FROM_ADDRESS</span> y <span class="fw-semibold">MAIL_FROM_NAME</span>.
                                                <?php if ($mailEnvFromAddress !== ''): ?>
                                                    <div class="mt-1">MAIL_FROM_ADDRESS: <span class="fw-semibold"><?php echo htmlspecialchars($mailEnvFromAddress, ENT_QUOTES, 'UTF-8'); ?></span></div>
                                                <?php endif; ?>
                                                <?php if ($mailEnvFromName !== ''): ?>
                                                    <div>MAIL_FROM_NAME: <span class="fw-semibold"><?php echo htmlspecialchars($mailEnvFromName, ENT_QUOTES, 'UTF-8'); ?></span></div>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="col-12">
                                        <label class="form-label fw-semibold d-block">Uso del servicio</label>
                                        <div class="d-flex flex-column flex-md-row gap-3">
                                            <div class="form-check">
                                                <input class="form-check-input" type="checkbox" id="allow_password_recovery" name="allow_password_recovery" <?php echo $mailAllowPasswordRecovery ? 'checked' : ''; ?>>
                                                <label class="form-check-label" for="allow_password_recovery">Permitir recuperación de contraseña</label>
                                            </div>
                                            <div class="form-check">
                                                <input class="form-check-input" type="checkbox" id="allow_notifications" name="allow_notifications" <?php echo $mailAllowNotifications ? 'checked' : ''; ?>>
                                                <label class="form-check-label" for="allow_notifications">Permitir notificaciones</label>
                                            </div>
                                        </div>
                                    </div>
                                <?php else: ?>
                                    <div class="col-12 d-flex flex-column flex-md-row gap-2 justify-content-start">
                                        <a class="btn btn-outline-primary" href="https://resend.com/dashboard" target="_blank" rel="noopener noreferrer">
                                            <i class="bi bi-box-arrow-up-right me-1"></i> Abrir Resend
                                        </a>
                                    </div>
                                    <div class="col-12">
                                        <div class="alert alert-warning mb-0">
                                            <div class="small">
                                                Proveedor detectado: <span class="fw-semibold"><?php echo htmlspecialchars($mailDriver, ENT_QUOTES, 'UTF-8'); ?></span>.
                                                Para ocultar SMTP y usar Resend, configura <span class="fw-semibold">MAIL_DRIVER=resend</span> en el servidor.
                                            </div>
                                        </div>
                                    </div>
                                    <div class="col-12">
                                        <label class="form-label fw-semibold d-block">Uso del servicio</label>
                                        <div class="d-flex flex-column flex-md-row gap-3">
                                            <div class="form-check">
                                                <input class="form-check-input" type="checkbox" id="allow_password_recovery" name="allow_password_recovery" <?php echo $mailAllowPasswordRecovery ? 'checked' : ''; ?>>
                                                <label class="form-check-label" for="allow_password_recovery">Permitir recuperación de contraseña</label>
                                            </div>
                                            <div class="form-check">
                                                <input class="form-check-input" type="checkbox" id="allow_notifications" name="allow_notifications" <?php echo $mailAllowNotifications ? 'checked' : ''; ?>>
                                                <label class="form-check-label" for="allow_notifications">Permitir notificaciones</label>
                                            </div>
                                        </div>
                                    </div>
                                <?php endif; ?>

                                <div class="col-12 d-flex flex-column flex-md-row gap-2 justify-content-end">
                                    <button type="submit" class="btn btn-primary" id="btnGuardarMailSettings">
                                        <i class="bi bi-save me-1"></i> Guardar configuración
                                    </button>
                                </div>

                                <div class="col-12">
                                    <hr class="my-2">
                                </div>

                                <div class="col-md-8">
                                    <label class="form-label fw-semibold" for="correo_destino_prueba">Correo destino de prueba</label>
                                    <input type="email" class="form-control" id="correo_destino_prueba" name="correo_destino_prueba" placeholder="destino@correo.com">
                                </div>
                                <div class="col-md-4 d-flex align-items-end">
                                    <button type="button" class="btn btn-outline-primary w-100" id="btnProbarEnvio">
                                        <i class="bi bi-send me-1"></i> Enviar correo de prueba
                                    </button>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            <!-- Carga Masiva Profesores -->
            <div class="col-xl-12 mb-4">
                <div class="card shadow-sm border-0">
                    <div class="card-header bg-white border-bottom-0">
                        <h5 class="mb-0 text-info">Carga Masiva de Profesores y Administradores</h5>
                    </div>
                    <div class="card-body">
                        <div class="row">
                            <div class="col-md-6 border-end">
                                <div class="alert alert-light border-info">
                                    <h6 class="text-info fw-bold"><i class="bi bi-info-circle me-1"></i> Instrucciones:</h6>
                                    <ol class="mb-0 ps-3 small text-muted">
                                        <li>Descargue la plantilla Excel.</li>
                                        <li>Complete los datos: RUT, NOMBRES, APELLIDOS, EMAIL, GÉNERO, TIPO.</li>
                                        <li>Guarde el archivo y cárguelo.</li>
                                    </ol>
                                    <div class="mt-3 d-grid">
                                        <a href="descargar_plantilla_profesores.php" class="btn btn-outline-info">
                                            <i class="bi bi-file-earmark-excel me-1"></i> Descargar Plantilla
                                        </a>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-6 ps-md-4">
                                <form id="formCargaProfesores" enctype="multipart/form-data">
                                    <div class="mb-3">
                                        <label class="form-label fw-bold">Archivo Excel (.xlsx, .xls) <span class="text-danger">*</span></label>
                                        <input type="file" class="form-control" name="archivo_excel" accept=".xlsx,.xls" required>
                                    </div>
                                    <div class="d-grid">
                                        <button type="submit" class="btn btn-info text-white">
                                            <i class="bi bi-upload me-1"></i> Cargar Archivo
                                        </button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-xl-12 mb-4">
                <div class="card shadow-sm border-0">
                    <div class="card-header bg-white border-bottom-0">
                        <h5 class="mb-0 text-danger">Modo Mantenimiento</h5>
                    </div>
                    <div class="card-body">
                        <form id="formMantenimiento">
                            <div class="row g-3">
                                <div class="col-12">
                                    <div class="form-check form-switch">
                                        <input class="form-check-input" type="checkbox" id="mantenimiento_activo" name="mantenimiento_activo" <?php echo $maintActivo ? 'checked' : ''; ?>>
                                        <label class="form-check-label fw-semibold" for="mantenimiento_activo">Activar modo mantenimiento</label>
                                    </div>
                                    <div class="small text-muted mt-1">Durante el mantenimiento, solo administradores y superadministradores pueden acceder.</div>
                                </div>

                                <div class="col-md-6">
                                    <label class="form-label fw-semibold" for="mantenimiento_titulo">Título</label>
                                    <input type="text" class="form-control" id="mantenimiento_titulo" name="mantenimiento_titulo" value="<?php echo htmlspecialchars($maintTitulo, ENT_QUOTES, 'UTF-8'); ?>" maxlength="120">
                                </div>

                                <div class="col-md-6">
                                    <label class="form-label fw-semibold" for="mantenimiento_reapertura">Fecha/hora estimada de reapertura</label>
                                    <input type="datetime-local" class="form-control" id="mantenimiento_reapertura" name="mantenimiento_reapertura" value="<?php echo htmlspecialchars($maintReaperturaDtLocal, ENT_QUOTES, 'UTF-8'); ?>">
                                    <div class="form-check mt-2">
                                        <input class="form-check-input" type="checkbox" id="mantenimiento_contador" name="mantenimiento_contador" <?php echo $maintContador ? 'checked' : ''; ?>>
                                        <label class="form-check-label" for="mantenimiento_contador">Mostrar contador de regreso</label>
                                    </div>
                                </div>

                                <div class="col-12">
                                    <label class="form-label fw-semibold" for="mantenimiento_mensaje">Mensaje</label>
                                    <textarea class="form-control" id="mantenimiento_mensaje" name="mantenimiento_mensaje" rows="4"><?php echo htmlspecialchars($maintMensaje, ENT_QUOTES, 'UTF-8'); ?></textarea>
                                </div>

                                <div class="col-12 d-flex flex-column flex-md-row gap-2 justify-content-end">
                                    <a href="mantenimiento.php?preview=1" target="_blank" rel="noopener" class="btn btn-outline-secondary">
                                        <i class="bi bi-eye me-1"></i> Vista previa
                                    </a>
                                    <button type="submit" class="btn btn-danger" id="btnGuardarMantenimiento">
                                        <i class="bi bi-save me-1"></i> Guardar mantenimiento
                                    </button>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

        </div>
        <!-- [ Main Content ] end -->
    </div>
</main>

<!-- SweetAlert2 -->
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

<script>
// Configuración de Meses
document.getElementById('formConfiguracion').addEventListener('submit', function(e) {
    e.preventDefault();
    
    const formData = new FormData(this);
    const submitBtn = this.querySelector('button[type="submit"]');
    const originalText = submitBtn.innerHTML;
    
    submitBtn.innerHTML = '<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span> Guardando...';
    submitBtn.disabled = true;
    
    fetch('actualizar_configuracion.php', {
        method: 'POST',
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            Swal.fire({
                icon: 'success',
                title: '¡Guardado!',
                text: 'Configuración guardada exitosamente',
                timer: 1500,
                showConfirmButton: false
            });
        } else {
            throw new Error(data.message);
        }
    })
    .catch(error => {
        Swal.fire('Error', error.message || 'Error al guardar la configuración', 'error');
    })
    .finally(() => {
        submitBtn.innerHTML = originalText;
        submitBtn.disabled = false;
    });
});

// Carga Masiva Profesores
document.getElementById('formCargaProfesores').addEventListener('submit', function(e) {
    e.preventDefault();
    
    const formData = new FormData(this);
    const submitBtn = this.querySelector('button[type="submit"]');
    const originalText = submitBtn.innerHTML;
    
    submitBtn.innerHTML = '<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span> Procesando...';
    submitBtn.disabled = true;
    
    fetch('procesar_carga_profesores.php', {
        method: 'POST',
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            Swal.fire({
                icon: 'success',
                title: '¡Éxito!',
                text: data.message,
                timer: 2000
            });
            this.reset();
        } else {
            Swal.fire('Error', data.message, 'error');
        }
    })
    .catch(error => {
        Swal.fire('Error', 'Error al procesar la carga masiva', 'error');
    })
    .finally(() => {
        submitBtn.innerHTML = originalText;
        submitBtn.disabled = false;
    });
});

// Modo Mantenimiento
document.getElementById('formMantenimiento').addEventListener('submit', function(e) {
    e.preventDefault();

    const formData = new FormData(this);
    const submitBtn = document.getElementById('btnGuardarMantenimiento');
    const originalText = submitBtn.innerHTML;

    submitBtn.innerHTML = '<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span> Guardando...';
    submitBtn.disabled = true;

    fetch('actualizar_configuracion.php', {
        method: 'POST',
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            Swal.fire({
                icon: 'success',
                title: '¡Listo!',
                text: 'La configuración de mantenimiento se guardó correctamente.',
                timer: 1500,
                showConfirmButton: false
            });
        } else {
            throw new Error(data.message);
        }
    })
    .catch(error => {
        Swal.fire('Error', error.message || 'Error al guardar la configuración', 'error');
    })
    .finally(() => {
        submitBtn.innerHTML = originalText;
        submitBtn.disabled = false;
    });
});

document.getElementById('formRobotTutor').addEventListener('submit', function(e) {
    e.preventDefault();

    const formData = new FormData(this);
    const submitBtn = document.getElementById('btnGuardarRobotTutor');
    const originalText = submitBtn.innerHTML;

    submitBtn.innerHTML = '<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span> Guardando...';
    submitBtn.disabled = true;

    fetch('actualizar_configuracion.php', {
        method: 'POST',
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            Swal.fire({
                icon: 'success',
                title: '¡Listo!',
                text: 'La configuración del Robot Tutor se guardó correctamente.',
                timer: 1500,
                showConfirmButton: false
            }).then(() => {
                window.location.reload();
            });
        } else {
            throw new Error(data.message);
        }
    })
    .catch(error => {
        Swal.fire('Error', error.message || 'Error al guardar la configuración', 'error');
    })
    .finally(() => {
        submitBtn.innerHTML = originalText;
        submitBtn.disabled = false;
    });
});

document.getElementById('formFotoEstudiante').addEventListener('submit', function(e) {
    e.preventDefault();

    const formData = new FormData(this);
    const submitBtn = document.getElementById('btnGuardarFotoEstudiante');
    const originalText = submitBtn.innerHTML;

    submitBtn.innerHTML = '<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span> Guardando...';
    submitBtn.disabled = true;

    fetch('actualizar_configuracion.php', {
        method: 'POST',
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            Swal.fire({
                icon: 'success',
                title: '¡Listo!',
                text: 'La configuración de foto de estudiante se guardó correctamente.',
                timer: 1500,
                showConfirmButton: false
            }).then(() => {
                window.location.reload();
            });
        } else {
            throw new Error(data.message);
        }
    })
    .catch(error => {
        Swal.fire('Error', error.message || 'Error al guardar la configuración', 'error');
    })
    .finally(() => {
        submitBtn.innerHTML = originalText;
        submitBtn.disabled = false;
    });
});

document.getElementById('formMailSettings').addEventListener('submit', function(e) {
    e.preventDefault();

    const formData = new FormData(this);
    const submitBtn = document.getElementById('btnGuardarMailSettings');
    const originalText = submitBtn.innerHTML;

    submitBtn.innerHTML = '<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span> Guardando...';
    submitBtn.disabled = true;

    fetch('configuracion.php?action=mail-save', {
        method: 'POST',
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            Swal.fire({
                icon: 'success',
                title: '¡Listo!',
                text: 'La configuración de correo se guardó correctamente.',
                timer: 1500,
                showConfirmButton: false
            }).then(() => {
                window.location.reload();
            });
        } else {
            throw new Error(data.message);
        }
    })
    .catch(error => {
        Swal.fire('Error', error.message || 'Error al guardar la configuración', 'error');
    })
    .finally(() => {
        submitBtn.innerHTML = originalText;
        submitBtn.disabled = false;
    });
});

document.getElementById('btnProbarEnvio').addEventListener('click', function() {
    const correo = (document.getElementById('correo_destino_prueba').value || '').trim();
    const btn = this;
    const originalText = btn.innerHTML;
    const formData = new FormData();
    formData.append('correo_destino_prueba', correo);

    btn.innerHTML = '<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span> Enviando...';
    btn.disabled = true;

    fetch('configuracion.php?action=mail-test', {
        method: 'POST',
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            Swal.fire('Éxito', data.message || 'Correo enviado correctamente', 'success');
        } else {
            Swal.fire('Error', data.message || 'No se pudo enviar el correo', 'error');
        }
    })
    .catch(() => {
        Swal.fire('Error', 'No se pudo enviar el correo', 'error');
    })
    .finally(() => {
        btn.innerHTML = originalText;
        btn.disabled = false;
    });
});

</script>

<?php include 'includes/footer.php'; ?>
