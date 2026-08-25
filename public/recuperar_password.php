<?php
session_start();
require_once '../config/database.php';
require_once '../config/mail.php';

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Cache-Control: post-check=0, pre-check=0', false);
header('Pragma: no-cache');
header('Expires: 0');

/**
 * Logs técnicos para diagnosticar envío de correo de "Recuperar contraseña".
 * Se escriben en el error_log de PHP/Apache con el prefijo "ACT_RECOVER".
 * No registra contraseñas ni el token completo (solo un prefijo).
 */
function act_mask_email(string $email): string
{
    $email = trim($email);
    if ($email === '') return '';
    $at = strpos($email, '@');
    if ($at === false) return substr($email, 0, 2) . '***';
    $local = substr($email, 0, $at);
    $domain = substr($email, $at + 1);
    $localMask = strlen($local) <= 2 ? ($local . '***') : (substr($local, 0, 2) . '***' . substr($local, -1));
    $domainParts = explode('.', $domain);
    $domainMask = $domain;
    if (count($domainParts) >= 2) {
        $root = $domainParts[0];
        $tld = $domainParts[count($domainParts) - 1];
        $rootMask = strlen($root) <= 2 ? ($root . '***') : (substr($root, 0, 2) . '***');
        $domainMask = $rootMask . '...' . $tld;
    }
    return $localMask . '@' . $domainMask;
}

function act_recover_log(string $rid, string $event, array $ctx = []): void
{
    $payload = array_merge([
        'rid' => $rid,
        'event' => $event,
        'ts' => date('c'),
    ], $ctx);
    error_log('ACT_RECOVER ' . json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
}

function act_json(array $data, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

function act_env_first(array $keys, string $default = ''): string
{
    foreach ($keys as $k) {
        $v = getenv((string)$k);
        if ($v !== false) {
            $s = trim((string)$v);
            if ($s !== '') return $s;
        }
    }
    return $default;
}

function act_env_int(array $keys, int $default): int
{
    $s = act_env_first($keys, '');
    if ($s === '') return $default;
    $i = (int)$s;
    return $i > 0 ? $i : $default;
}

function act_load_smtp_config(PDO $db): array
{
    $host = '';
    $port = 587;
    $secure = 'tls';
    $user = '';
    $pass = '';
    $from = '';
    $fromName = '';
    $timeout = 15;
    $newConfigured = false;

    try {
        ensureSystemMailSettingsSchema($db);
        $row = $db->query("
            SELECT is_active, from_name, from_email, smtp_host, smtp_port, smtp_user, smtp_pass, smtp_secure, smtp_timeout, allow_password_recovery
            FROM system_mail_settings
            WHERE id = 1
            LIMIT 1
        ")->fetch(PDO::FETCH_ASSOC);

        if (is_array($row)) {
            $fromNameDb = trim((string)($row['from_name'] ?? ''));
            $fromDb = trim((string)($row['from_email'] ?? ''));
            $hostDb = trim((string)($row['smtp_host'] ?? ''));
            $userDb = trim((string)($row['smtp_user'] ?? ''));
            $passDb = (string)($row['smtp_pass'] ?? '');

            $newConfigured = ($fromNameDb !== '' || $fromDb !== '' || $hostDb !== '' || $userDb !== '' || trim($passDb) !== '');

            $isActive = (int)($row['is_active'] ?? 0) === 1;
            $allowRecovery = (int)($row['allow_password_recovery'] ?? 1) === 1;

            if ($isActive && $allowRecovery) {
                $fromName = $fromNameDb;
                $from = $fromDb;
                $host = $hostDb;
                $portDb = (int)($row['smtp_port'] ?? 0);
                if ($portDb > 0) $port = $portDb;
                $secureDb = strtolower(trim((string)($row['smtp_secure'] ?? 'tls')));
                if (in_array($secureDb, ['tls', 'ssl', 'none'], true)) $secure = $secureDb;
                $user = $userDb;
                $pass = $passDb;
                $timeoutDb = (int)($row['smtp_timeout'] ?? 15);
                if ($timeoutDb >= 5 && $timeoutDb <= 60) $timeout = $timeoutDb;
            } elseif ($newConfigured) {
                $host = '';
            }
        }
    } catch (Throwable $e) {
    }

    if ($host === '' && !$newConfigured) {
        try {
            ensureSystemSettingsSchema($db);
            $row = $db->query("SELECT smtp_enabled, smtp_host, smtp_port, smtp_secure, smtp_user, smtp_pass, smtp_from, smtp_from_name FROM configuracion_sistema WHERE id = 1 LIMIT 1")->fetch(PDO::FETCH_ASSOC);
            if (is_array($row) && (int)($row['smtp_enabled'] ?? 0) === 1) {
                $host = trim((string)($row['smtp_host'] ?? ''));
                $portDb = (int)($row['smtp_port'] ?? 0);
                if ($portDb > 0) $port = $portDb;
                $secureDb = strtolower(trim((string)($row['smtp_secure'] ?? 'tls')));
                if (in_array($secureDb, ['tls', 'ssl', 'none'], true)) $secure = $secureDb;
                $user = trim((string)($row['smtp_user'] ?? ''));
                $pass = (string)($row['smtp_pass'] ?? '');
                $fromDb = trim((string)($row['smtp_from'] ?? ''));
                if ($fromDb !== '') $from = $fromDb;
                $fromNameDb = trim((string)($row['smtp_from_name'] ?? ''));
                if ($fromNameDb !== '') $fromName = $fromNameDb;
            }
        } catch (Throwable $e) {
        }
    }

    $fromHeader = $fromName !== '' ? ($fromName . ' <' . $from . '>') : $from;

    return [
        'host' => $host,
        'port' => $port,
        'secure' => $secure,
        'user' => $user,
        'pass' => $pass,
        'from' => $from,
        'from_header' => $fromHeader,
        'timeout' => $timeout,
    ];
}

function act_send_email(array $cfg, string $to, string $subject, string $body): array
{
    $smtpHost = (string)($cfg['host'] ?? '');
    $smtpPort = (int)($cfg['port'] ?? 0);
    $smtpSecure = (string)($cfg['secure'] ?? '');
    $smtpUser = (string)($cfg['user'] ?? '');
    $smtpPass = (string)($cfg['pass'] ?? '');
    $smtpFrom = (string)($cfg['from'] ?? '');
    $fromHeader = (string)($cfg['from_header'] ?? $smtpFrom);
    $smtpTimeout = (int)($cfg['timeout'] ?? 15);

    if ($smtpHost !== '') {
        return act_smtp_send([
            'host' => $smtpHost,
            'port' => $smtpPort,
            'secure' => $smtpSecure === 'none' ? '' : $smtpSecure,
            'username' => $smtpUser,
            'password' => $smtpPass,
            'from' => $fromHeader,
            'to' => $to,
            'subject' => $subject,
            'body' => $body,
            'timeout' => $smtpTimeout,
        ]);
    }

    if ($smtpFrom === '') return [false, 'Configuración de remitente incompleta.'];

    $headers = "From: " . $smtpFrom . "\r\n";
    $headers .= "Reply-To: " . $smtpFrom . "\r\n";
    $headers .= "X-Mailer: PHP/" . phpversion();
    $mailOk = @mail($to, $subject, $body, $headers);
    return [$mailOk, $mailOk ? '' : 'mail() devolvió false.'];
}

function act_smtp_send(array $opts): array
{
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
}

function act_find_recovery_target(PDO $db, string $input): array
{
    $input = trim((string)$input);
    if ($input === '') {
        return ['user_id' => 0, 'email' => ''];
    }

    $emailNorm = strtolower($input);
    $isEmail = filter_var($emailNorm, FILTER_VALIDATE_EMAIL) !== false;
    $rutNorm = strtoupper((string)preg_replace('/[^0-9kK]/', '', $input));

    $hasProfesores = dbTableExists($db, 'profesores');
    $hasAlumnos = dbTableExists($db, 'alumnos');
    $hasApoderados = dbTableExists($db, 'apoderados');

    $hasProfesorEmail = $hasProfesores && dbColumnExists($db, 'profesores', 'email');
    $hasAlumnoEmail = $hasAlumnos && dbColumnExists($db, 'alumnos', 'email');
    $hasApoderadoEmail = $hasApoderados && dbColumnExists($db, 'apoderados', 'email');

    if ($isEmail) {
        $parts = [];
        $parts[] = "LOWER(u.email) = :email";
        if ($hasProfesorEmail) $parts[] = "LOWER(p.email) = :email";
        if ($hasAlumnoEmail) $parts[] = "LOWER(a.email) = :email";
        if ($hasApoderadoEmail) $parts[] = "LOWER(ap.email) = :email";

        $joins = [];
        if ($hasProfesores) $joins[] = "LEFT JOIN profesores p ON p.id_usuario = u.id_usuario";
        if ($hasAlumnos) $joins[] = "LEFT JOIN alumnos a ON (a.id_usuario = u.id_usuario OR (u.id_alumno IS NOT NULL AND a.id_alumno = u.id_alumno))";
        if ($hasApoderados) $joins[] = "LEFT JOIN apoderados ap ON ap.id_usuario = u.id_usuario";

        $stmt = $db->prepare("
            SELECT u.id_usuario
            FROM usuarios u
            " . implode("\n", $joins) . "
            WHERE " . implode(' OR ', $parts) . "
            LIMIT 1
        ");
        $stmt->execute([':email' => $emailNorm]);
        $idUsuario = (int)($stmt->fetchColumn() ?: 0);
        return ['user_id' => $idUsuario, 'email' => $idUsuario > 0 ? $emailNorm : ''];
    }

    if ($rutNorm === '') {
        return ['user_id' => 0, 'email' => ''];
    }

    $selectEmails = [];
    $selectEmails[] = "NULLIF(LOWER(u.email), '') AS u_email";
    $selectEmails[] = $hasApoderadoEmail ? "NULLIF(LOWER(ap.email), '') AS ap_email" : "'' AS ap_email";
    $selectEmails[] = $hasAlumnoEmail ? "NULLIF(LOWER(a.email), '') AS a_email" : "'' AS a_email";
    $selectEmails[] = $hasProfesorEmail ? "NULLIF(LOWER(p.email), '') AS p_email" : "'' AS p_email";

    $joins = [];
    if ($hasProfesores) $joins[] = "LEFT JOIN profesores p ON p.id_usuario = u.id_usuario";
    if ($hasAlumnos) $joins[] = "LEFT JOIN alumnos a ON (a.id_usuario = u.id_usuario OR (u.id_alumno IS NOT NULL AND a.id_alumno = u.id_alumno))";
    if ($hasApoderados) $joins[] = "LEFT JOIN apoderados ap ON ap.id_usuario = u.id_usuario";

    $whereRut = [];
    if ($hasProfesores) {
        $whereRut[] = "(p.rut IS NOT NULL AND p.rut <> '' AND REPLACE(REPLACE(UPPER(p.rut), '.', ''), '-', '') = :rut_norm)";
    }
    if ($hasAlumnos) {
        $whereRut[] = "(a.rut IS NOT NULL AND a.rut <> '' AND REPLACE(REPLACE(UPPER(a.rut), '.', ''), '-', '') = :rut_norm)";
    }
    if ($hasApoderados) {
        $whereRut[] = "(ap.rut IS NOT NULL AND ap.rut <> '' AND REPLACE(REPLACE(UPPER(ap.rut), '.', ''), '-', '') = :rut_norm)";
    }
    if (count($whereRut) === 0) {
        return ['user_id' => 0, 'email' => ''];
    }

    $stmt = $db->prepare("
        SELECT u.id_usuario, " . implode(', ', $selectEmails) . "
        FROM usuarios u
        " . implode("\n", $joins) . "
        WHERE " . implode(' OR ', $whereRut) . "
        LIMIT 1
    ");
    $stmt->execute([':rut_norm' => $rutNorm]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    if (!$row) return ['user_id' => 0, 'email' => ''];

    $idUsuario = (int)($row['id_usuario'] ?? 0);
    $to = '';
    foreach (['u_email', 'ap_email', 'a_email', 'p_email'] as $k) {
        $v = trim((string)($row[$k] ?? ''));
        if ($v !== '') {
            $to = $v;
            break;
        }
    }
    return ['user_id' => $idUsuario, 'email' => $to];
}

if (($_GET['action'] ?? '') === 'api') {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        act_json(['ok' => false, 'message' => 'Método no permitido'], 405);
    }

    $rid = '';
    try {
        $rid = bin2hex(random_bytes(6));
    } catch (Throwable $e) {
        $rid = (string)time();
    }

    $neutralSuccessMsg = "Si el correo ingresado pertenece a una cuenta registrada, recibirás un enlace de recuperación en los próximos minutos.";
    $genericErrorMsg = "No fue posible procesar la solicitud en este momento. Inténtalo nuevamente más tarde.";

    $identifier = trim((string)($_POST['email'] ?? ''));
    $identifierNorm = strtolower($identifier);

    act_recover_log($rid, 'api_request_start', [
        'email' => act_mask_email($identifierNorm),
        'remote_addr' => (string)($_SERVER['REMOTE_ADDR'] ?? ''),
        'http_host' => (string)($_SERVER['HTTP_HOST'] ?? ''),
        'server_addr' => (string)($_SERVER['SERVER_ADDR'] ?? ''),
        'https' => (string)($_SERVER['HTTPS'] ?? ''),
        'php' => PHP_VERSION,
    ]);

    try {
        $conexion = getDatabaseConnection();

        $target = act_find_recovery_target($conexion, $identifier);
        $idUsuario = (int)($target['user_id'] ?? 0);
        $to = (string)($target['email'] ?? '');
        $sendSubject = "Recuperación de contraseña - Sistema Actitudinal";
        $sendBody = '';

        if ($idUsuario > 0 && $to !== '') {
            act_recover_log($rid, 'api_user_found', ['found' => true]);

            $token = bin2hex(random_bytes(32));
            $tokenStored = 'sha256:' . hash('sha256', $token);
            $expiry = date('Y-m-d H:i:s', strtotime('+1 hour'));

            $updateStmt = $conexion->prepare("UPDATE usuarios SET reset_token = :token, reset_token_expiry = :expiry WHERE id_usuario = :id");
            if (!$updateStmt->execute([':token' => $tokenStored, ':expiry' => $expiry, ':id' => $idUsuario])) {
                act_recover_log($rid, 'api_token_save_failed', ['ok' => false]);
                act_json(['ok' => false, 'message' => $genericErrorMsg, 'rid' => $rid], 200);
            }

            try {
                ensurePasswordResetTokensSchema($conexion);
                $conexion->prepare("UPDATE password_reset_tokens SET used_at = NOW() WHERE user_id = :id AND used_at IS NULL")
                    ->execute([':id' => $idUsuario]);
                $ins = $conexion->prepare("INSERT INTO password_reset_tokens (user_id, token, expires_at) VALUES (:id, :token, :exp)");
                $okIns = (bool)$ins->execute([':id' => $idUsuario, ':token' => $tokenStored, ':exp' => $expiry]);
                act_recover_log($rid, 'api_token_row_saved', [
                    'ok' => $okIns,
                    'rows' => (int)$ins->rowCount(),
                ]);
            } catch (Throwable $e) {
                act_recover_log($rid, 'api_token_row_save_error', ['error' => $e->getMessage()]);
            }

            act_recover_log($rid, 'api_token_saved', [
                'ok' => true,
                'rows' => (int)$updateStmt->rowCount(),
                'token_prefix' => substr($token, 0, 10),
                'expiry' => $expiry,
            ]);

            $protocol = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? "https" : "http";
            $host = (string)($_SERVER['HTTP_HOST'] ?? 'localhost');
            $reqPath = (string)($_SERVER['REQUEST_URI'] ?? '');
            $reqPath = (string)strtok($reqPath, '?');
            $basePath = rtrim(str_replace('\\', '/', dirname($reqPath)), '/');
            $resetPath = $basePath . '/reset_password.php';
            $reset_link = $protocol . "://" . $host . $resetPath . "?token=" . $token;

            $sendBody = "Hola,\n\n";
            $sendBody .= "Hemos recibido una solicitud para restablecer tu contraseña.\n";
            $sendBody .= "Para continuar, usa el siguiente enlace:\n\n";
            $sendBody .= $reset_link . "\n\n";
            $sendBody .= "Este enlace expirará en 1 hora.\n";
            $sendBody .= "Si no solicitaste este cambio, puedes ignorar este correo.\n\n";
            $sendBody .= "Saludos,\nLiceo T3";
        } else {
            act_recover_log($rid, 'api_user_found', ['found' => false]);
            $sendBody = "Hola,\n\n";
            $sendBody .= "Se solicitó restablecer la contraseña para este correo.\n";
            $sendBody .= "Si tienes una cuenta asociada a este correo, recibirás un enlace de recuperación en los próximos minutos.\n";
            $sendBody .= "Si no solicitaste este correo, puedes ignorarlo.\n\n";
            $sendBody .= "Saludos,\nLiceo T3";
        }

        $host = (string)($_SERVER['HTTP_HOST'] ?? 'localhost');
        $isLocalHost = ($host === 'localhost' || strpos($host, 'localhost:') === 0 || $host === '127.0.0.1' || strpos($host, '127.0.0.1:') === 0);
        $isLocal = $isLocalHost;

        $smtpCfg = act_load_smtp_config($conexion);
        $driver = act_mail_driver();
        $resendKeySet = act_mail_env('RESEND_API_KEY', '') !== '';
        act_recover_log($rid, 'api_delivery_config', [
            'driver' => $driver,
            'resend_key_set' => $resendKeySet,
            'smtp_host_set' => ((string)($smtpCfg['host'] ?? '')) !== '',
            'smtp_port' => (int)($smtpCfg['port'] ?? 0),
            'smtp_secure' => (string)($smtpCfg['secure'] ?? ''),
            'from_set' => ((string)($smtpCfg['from'] ?? '')) !== '',
            'is_local' => $isLocal,
        ]);

        $skipLocal = false;
        if ($isLocal) {
            if ($driver === 'resend' && !$resendKeySet) $skipLocal = true;
            if ($driver !== 'resend' && ((string)($smtpCfg['host'] ?? '')) === '') $skipLocal = true;
        }
        if ($skipLocal) {
            act_recover_log($rid, 'api_delivery_skipped_local', ['ok' => false]);
            act_json(['ok' => false, 'message' => $genericErrorMsg, 'rid' => $rid], 200);
        }

        if ($idUsuario <= 0 || $to === '') {
            act_recover_log($rid, 'api_delivery_no_target', [
                'user_id' => $idUsuario,
                'to_set' => $to !== '',
            ]);
            act_json(['ok' => true, 'message' => $neutralSuccessMsg, 'rid' => $rid], 200);
        }

        $sendHasLink = isset($reset_link) && trim((string)$reset_link) !== '';
        $sendHtml = act_email_password_recovery_html($conexion, (string)($reset_link ?? ''), 60, $sendHasLink);
        [$sentOk, $sendErr] = sendEmail($to, $sendSubject, $sendHtml, 'password_recovery', $conexion);
        act_recover_log($rid, 'api_delivery_result', [
            'sent' => (bool)$sentOk,
            'error' => $sendErr,
        ]);

        if (!$sentOk) {
            act_json(['ok' => false, 'message' => $genericErrorMsg, 'rid' => $rid], 200);
        }

        act_json(['ok' => true, 'message' => $neutralSuccessMsg, 'rid' => $rid], 200);
    } catch (Throwable $e) {
        act_recover_log($rid, 'api_exception', ['error' => $e->getMessage()]);
        act_json(['ok' => false, 'message' => $genericErrorMsg, 'rid' => $rid], 200);
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $rid = '';
    try {
        $rid = bin2hex(random_bytes(6));
    } catch (Throwable $e) {
        $rid = (string)time();
    }

    $neutralSuccessMsg = "Si el correo ingresado pertenece a una cuenta registrada, recibirás un enlace de recuperación en los próximos minutos.";
    $genericErrorMsg = "No fue posible procesar la solicitud en este momento. Inténtalo nuevamente más tarde.";

    $identifier = trim((string)($_POST['email'] ?? ''));
    $identifierNorm = strtolower($identifier);
    $error = null;
    $success = null;
    $localResetLink = null;
    $localComposeGmail = null;
    $localComposeMailto = null;

    act_recover_log($rid, 'request_start', [
        'email' => act_mask_email($identifierNorm),
        'remote_addr' => (string)($_SERVER['REMOTE_ADDR'] ?? ''),
        'http_host' => (string)($_SERVER['HTTP_HOST'] ?? ''),
        'server_addr' => (string)($_SERVER['SERVER_ADDR'] ?? ''),
        'https' => (string)($_SERVER['HTTPS'] ?? ''),
        'php' => PHP_VERSION,
    ]);

    try {
        $conexion = getDatabaseConnection();

        $target = act_find_recovery_target($conexion, $identifier);
        $idUsuario = (int)($target['user_id'] ?? 0);
        $to = (string)($target['email'] ?? '');

        if ($idUsuario > 0 && $to !== '') {
            act_recover_log($rid, 'user_found', ['found' => true]);
            // Generar token único
            $token = bin2hex(random_bytes(32));
            $tokenStored = 'sha256:' . hash('sha256', $token);
            $expiry = date('Y-m-d H:i:s', strtotime('+1 hour'));
            
            // Guardar token en la base de datos
            $updateStmt = $conexion->prepare("UPDATE usuarios SET reset_token = :token, reset_token_expiry = :expiry WHERE id_usuario = :id");
            
            if ($updateStmt->execute([':token' => $tokenStored, ':expiry' => $expiry, ':id' => $idUsuario])) {
                try {
                    ensurePasswordResetTokensSchema($conexion);
                    $conexion->prepare("UPDATE password_reset_tokens SET used_at = NOW() WHERE user_id = :id AND used_at IS NULL")
                        ->execute([':id' => $idUsuario]);
                    $ins = $conexion->prepare("INSERT INTO password_reset_tokens (user_id, token, expires_at) VALUES (:id, :token, :exp)");
                    $okIns = (bool)$ins->execute([':id' => $idUsuario, ':token' => $tokenStored, ':exp' => $expiry]);
                    act_recover_log($rid, 'token_row_saved', [
                        'ok' => $okIns,
                        'rows' => (int)$ins->rowCount(),
                    ]);
                } catch (Throwable $e) {
                    act_recover_log($rid, 'token_row_save_error', ['error' => $e->getMessage()]);
                }

                act_recover_log($rid, 'token_saved', [
                    'ok' => true,
                    'rows' => (int)$updateStmt->rowCount(),
                    'token_prefix' => substr($token, 0, 10),
                    'expiry' => $expiry,
                ]);
                // Configurar el correo
                // Nota: Asegúrate de que la configuración del servidor permita el envío de correos
                $protocol = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? "https" : "http";
                $host = (string)($_SERVER['HTTP_HOST'] ?? 'localhost');
                $reqPath = (string)($_SERVER['REQUEST_URI'] ?? '');
                $reqPath = (string)strtok($reqPath, '?');
                $basePath = rtrim(str_replace('\\', '/', dirname($reqPath)), '/');
                $resetPath = $basePath . '/reset_password.php';
                $reset_link = $protocol . "://" . $host . $resetPath . "?token=" . $token;

                act_recover_log($rid, 'reset_link_built', [
                    'protocol' => $protocol,
                    'host' => $host,
                    'path' => $resetPath,
                ]);
                
                $subject = "Recuperación de contraseña - Sistema Actitudinal";
                $message = "Hola,\n\n";
                $message .= "Hemos recibido una solicitud para restablecer tu contraseña.\n";
                $message .= "Para continuar, haz clic en el siguiente enlace:\n\n";
                $message .= $reset_link . "\n\n";
                $message .= "Este enlace expirará en 1 hora.\n";
                $message .= "Si no solicitaste este cambio, puedes ignorar este correo.\n\n";
                $message .= "Saludos,\nLiceo T3";
                $isLocalHost = ($host === 'localhost' || strpos($host, 'localhost:') === 0 || $host === '127.0.0.1' || strpos($host, '127.0.0.1:') === 0);
                $isLocal = $isLocalHost;

                $smtpCfg = act_load_smtp_config($conexion);
                $driver = act_mail_driver();
                $resendKeySet = act_mail_env('RESEND_API_KEY', '') !== '';
                act_recover_log($rid, 'delivery_config', [
                    'driver' => $driver,
                    'resend_key_set' => $resendKeySet,
                    'smtp_host_set' => ((string)($smtpCfg['host'] ?? '')) !== '',
                    'smtp_port' => (int)($smtpCfg['port'] ?? 0),
                    'smtp_secure' => (string)($smtpCfg['secure'] ?? ''),
                    'from_set' => ((string)($smtpCfg['from'] ?? '')) !== '',
                    'is_local' => $isLocal,
                    'host' => $host,
                ]);

                $skipLocal = false;
                if ($isLocal) {
                    if ($driver === 'resend' && !$resendKeySet) $skipLocal = true;
                    if ($driver !== 'resend' && ((string)($smtpCfg['host'] ?? '')) === '') $skipLocal = true;
                }
                if ($skipLocal) {
                    act_recover_log($rid, 'delivery_skipped_local', ['ok' => false]);
                    $error = $genericErrorMsg;
                    $localResetLink = $reset_link;
                    $localComposeGmail = 'https://mail.google.com/mail/?view=cm&fs=1&to=' . rawurlencode($to) . '&su=' . rawurlencode($subject) . '&body=' . rawurlencode($message);
                    $localComposeMailto = 'mailto:' . rawurlencode($to) . '?subject=' . rawurlencode($subject) . '&body=' . rawurlencode($message);
                } else {
                    $html = act_email_password_recovery_html($conexion, (string)$reset_link, 60, true);
                    [$sentOk, $sendErr] = sendEmail($to, $subject, $html, 'password_recovery', $conexion);
                    act_recover_log($rid, 'delivery_result', [
                        'sent' => (bool)$sentOk,
                        'error' => $sendErr,
                    ]);
                    if ($sentOk) {
                        $success = $neutralSuccessMsg;
                    } else {
                        $error = $genericErrorMsg;
                    }
                }
            } else {
                act_recover_log($rid, 'token_save_failed', ['ok' => false]);
                $error = $genericErrorMsg;
            }
        } else {
            act_recover_log($rid, 'user_found', [
                'found' => false,
                'user_id' => $idUsuario,
                'to_set' => $to !== '',
            ]);
            $success = $neutralSuccessMsg;
        }
    } catch (PDOException $e) {
        act_recover_log($rid, 'pdo_exception', ['error' => $e->getMessage()]);
        error_log("Error en recuperación: " . $e->getMessage());
        $error = $genericErrorMsg;
    } catch (Throwable $e) {
        act_recover_log($rid, 'unexpected_exception', ['error' => $e->getMessage()]);
        $error = $genericErrorMsg;
    }
}
?>
<!DOCTYPE html>
<html lang="es" data-bs-theme="light">
<head>
    <!-- Meta Tags -->
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="Sistema de Evaluación Actitudinal - Liceo T3">
    <meta name="keywords" content="sistema, evaluacion, actitudinal, liceo, t3">
    <meta name="author" content="Liceo T3">
    
    <!-- Title -->
    <title>Recuperar Contraseña - Sistema Actitudinal</title>
    
    <!-- Favicon -->
    <link rel="icon" type="image/png" href="assets/images/favicon.png?v=<?php echo time(); ?>">
    
    <!-- Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    
    <!-- Theme Color -->
    <meta name="theme-color" content="#6366f1">
    
    <!-- Scripts & Styles -->
    <?php
        $asset_js_v = @filemtime(__DIR__ . '/assets/template/main-f0Mg-34g.js') ?: time();
        $asset_css_v = @filemtime(__DIR__ . '/assets/template/main-DLfE7m78.css') ?: time();
    ?>
    <script type="module" crossorigin src="assets/template/main-f0Mg-34g.js?v=<?php echo (int)$asset_js_v; ?>"></script>
    <link rel="stylesheet" crossorigin href="assets/template/main-DLfE7m78.css?v=<?php echo (int)$asset_css_v; ?>">
    <style>
        :root {
            --act-ink: #0f172a;
            --act-muted: #64748b;
            --act-primary: #2f5cff;
            --act-primary-2: #7c3aed;
            --act-focus: rgba(47, 92, 255, 0.25);
            --act-radius: 16px;
        }

        html, body {
            height: 100%;
        }

        body {
            margin: 0;
            min-height: 100vh;
            font-family: Inter, system-ui, -apple-system, Segoe UI, Roboto, Arial, sans-serif;
            color: var(--act-ink);
            background:
                radial-gradient(900px 600px at 14% 14%, rgba(255, 255, 255, 0.18), rgba(255, 255, 255, 0.0) 60%),
                radial-gradient(840px 560px at 88% 18%, rgba(255, 255, 255, 0.14), rgba(255, 255, 255, 0.0) 58%),
                radial-gradient(1100px 760px at 60% 92%, rgba(0, 0, 0, 0.12), rgba(0, 0, 0, 0.0) 62%),
                linear-gradient(180deg, var(--act-primary), var(--act-primary-2));
            overflow-x: hidden;
        }

        .act-shell {
            position: relative;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 44px 18px;
            isolation: isolate;
            --mx: 50%;
            --my: 45%;
        }

        .act-shell::before {
            content: "";
            position: absolute;
            inset: 0;
            pointer-events: none;
            background: radial-gradient(560px 560px at var(--mx) var(--my), rgba(255, 255, 255, 0.22), rgba(255, 255, 255, 0.0) 62%);
            opacity: 0.95;
            mix-blend-mode: soft-light;
            transition: background-position 140ms ease;
        }

        .act-card {
            width: 100%;
            max-width: 440px;
            background: #fff;
            border: 1px solid rgba(255, 255, 255, 0.18);
            border-radius: var(--act-radius);
            box-shadow: 0 20px 50px rgba(0, 0, 0, 0.15);
            padding: 32px;
            animation: act-card-in 420ms cubic-bezier(0.2, 0.9, 0.2, 1) both;
        }

        .act-brand {
            display: grid;
            gap: 8px;
            justify-items: center;
            margin-bottom: 20px;
            text-align: center;
        }

        .act-logo {
            width: min(120px, 44vw);
            max-height: 84px;
            height: auto;
            object-fit: contain;
            filter: drop-shadow(0 10px 20px rgba(2, 6, 23, 0.12));
            animation: act-fade-up 420ms cubic-bezier(0.2, 0.9, 0.2, 1) 90ms both;
        }

        .act-title {
            margin: 0;
            font-size: 24px;
            line-height: 1.2;
            font-weight: 700;
            letter-spacing: -0.02em;
            animation: act-fade-up 420ms cubic-bezier(0.2, 0.9, 0.2, 1) 140ms both;
        }

        .act-subtitle {
            margin: 0;
            font-size: 14px;
            color: var(--act-muted);
            animation: act-fade-up 420ms cubic-bezier(0.2, 0.9, 0.2, 1) 190ms both;
        }

        .act-form {
            display: grid;
            gap: 14px;
            margin-top: 14px;
        }

        .act-field label {
            display: block;
            font-size: 12px;
            font-weight: 600;
            color: rgba(15, 23, 42, 0.72);
            margin-bottom: 6px;
        }

        .act-input {
            width: 100%;
            height: 46px;
            border-radius: 14px;
            border: 1px solid rgba(15, 23, 42, 0.10);
            background: #fff;
            padding: 0 14px;
            font-size: 14px;
            color: var(--act-ink);
            outline: none;
            transition: box-shadow 160ms ease, border-color 160ms ease, transform 160ms ease;
        }

        .act-input:hover {
            border-color: rgba(15, 23, 42, 0.16);
        }

        .act-input::placeholder {
            color: rgba(100, 116, 139, 0.75);
        }

        .act-input:focus {
            border-color: rgba(47, 92, 255, 0.45);
            box-shadow: 0 0 0 4px var(--act-focus);
            transform: translateY(-1px);
        }

        .act-btn {
            height: 46px;
            border-radius: 14px;
            border: 0;
            width: 100%;
            position: relative;
            overflow: hidden;
            color: #fff;
            font-weight: 650;
            font-size: 14px;
            letter-spacing: 0.01em;
            background: linear-gradient(135deg, var(--act-primary), var(--act-primary-2));
            background-size: 160% 160%;
            background-position: 0% 0%;
            box-shadow: 0 16px 26px rgba(47, 92, 255, 0.18);
            cursor: pointer;
            transition: transform 160ms ease, box-shadow 160ms ease, filter 160ms ease, background-position 400ms ease;
        }

        .act-btn::before {
            content: "";
            position: absolute;
            inset: 0;
            background: linear-gradient(110deg, rgba(255, 255, 255, 0) 15%, rgba(255, 255, 255, 0.22) 50%, rgba(255, 255, 255, 0) 85%);
            transform: translateX(-120%);
            transition: transform 520ms ease;
            pointer-events: none;
        }

        .act-btn:hover {
            transform: translateY(-1px);
            box-shadow: 0 18px 32px rgba(47, 92, 255, 0.22);
            background-position: 100% 0%;
        }

        .act-btn:hover::before {
            transform: translateX(120%);
        }

        .act-btn:active {
            transform: translateY(0);
        }

        .act-btn:focus-visible {
            outline: none;
            box-shadow: 0 0 0 4px var(--act-focus), 0 18px 32px rgba(47, 92, 255, 0.22);
        }

        .act-btn[disabled] {
            opacity: 0.8;
            cursor: not-allowed;
            filter: saturate(0.9);
            transform: none;
        }

        .act-btn-inner {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
        }

        .act-spinner {
            width: 16px;
            height: 16px;
            border-radius: 999px;
            border: 2px solid rgba(255, 255, 255, 0.45);
            border-top-color: #fff;
            animation: act-spin 850ms linear infinite;
            display: none;
        }

        .act-btn.is-loading .act-spinner {
            display: inline-block;
        }

        .act-btn.is-loading .act-btn-text {
            opacity: 0.92;
        }

        .act-alert {
            border-radius: 14px;
            padding: 10px 12px;
            font-size: 13px;
            text-align: left;
        }

        .act-alert.error {
            border: 1px solid rgba(239, 68, 68, 0.22);
            background: rgba(254, 242, 242, 0.85);
            color: rgba(127, 29, 29, 0.95);
        }

        .act-alert.success {
            border: 1px solid rgba(34, 197, 94, 0.22);
            background: rgba(240, 253, 244, 0.90);
            color: rgba(20, 83, 45, 0.95);
        }

        .act-link {
            font-size: 13px;
            color: rgba(47, 92, 255, 0.92);
            text-decoration: none;
            font-weight: 600;
            transition: opacity 160ms ease, text-decoration-color 160ms ease;
            text-decoration-thickness: 1px;
            text-underline-offset: 3px;
        }

        .act-link:hover {
            opacity: 0.85;
            text-decoration: underline;
        }

        .act-footer {
            margin-top: 18px;
            padding-top: 14px;
            border-top: 1px solid rgba(15, 23, 42, 0.08);
            color: rgba(100, 116, 139, 0.85);
            font-size: 12px;
            text-align: center;
            display: grid;
            gap: 2px;
        }

        .fw-bold { font-weight: 700; }
        .fw-semibold { font-weight: 600; }

        @keyframes act-card-in {
            from { opacity: 0; transform: translateY(14px); }
            to { opacity: 1; transform: translateY(0); }
        }

        @keyframes act-fade-up {
            from { opacity: 0; transform: translateY(10px); }
            to { opacity: 1; transform: translateY(0); }
        }

        @keyframes act-spin {
            to { transform: rotate(360deg); }
        }

        @media (max-width: 480px) {
            .act-card {
                padding: 24px 18px;
                border-radius: 16px;
            }
        }

        @media (prefers-reduced-motion: reduce) {
            .act-card,
            .act-logo,
            .act-title,
            .act-subtitle {
                animation: none !important;
            }
        }
    </style>
</head>

<body>
    <main class="act-shell">
        <section class="act-card" aria-label="Recuperación de contraseña">
            <div class="act-brand">
                <img src="assets/images/insignia.png" alt="Logo institucional" class="act-logo">
                <h1 class="act-title">Recuperar contraseña</h1>
                <p class="act-subtitle">Ingresa tu correo para recibir el enlace de recuperación</p>
            </div>

            <div id="recoverMsg">
                <?php if (isset($error) && $error): ?>
                    <div class="act-alert error" role="alert"><?php echo htmlspecialchars($error); ?></div>
                <?php endif; ?>

                <?php if (isset($success) && $success): ?>
                    <div class="act-alert success" role="alert"><?php echo htmlspecialchars($success); ?></div>
                <?php endif; ?>
            </div>

            <?php if (!empty($localResetLink)): ?>
                <div class="act-alert success" role="note" style="margin-top:10px;">
                    <div><span class="fw-semibold">Enlace:</span> <a class="act-link" href="<?php echo htmlspecialchars((string)$localResetLink, ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener"><?php echo htmlspecialchars((string)$localResetLink, ENT_QUOTES, 'UTF-8'); ?></a></div>
                    <div style="margin-top:6px; display:flex; gap:12px; flex-wrap:wrap;">
                        <a class="act-link" href="<?php echo htmlspecialchars((string)$localComposeGmail, ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener">Redactar en Gmail</a>
                        <a class="act-link" href="<?php echo htmlspecialchars((string)$localComposeMailto, ENT_QUOTES, 'UTF-8'); ?>">Abrir en cliente de correo</a>
                    </div>
                </div>
            <?php endif; ?>

            <form class="act-form" method="POST" action="" id="recoverForm">
                <div class="act-field">
                    <label for="Email">Correo electrónico</label>
                    <input type="text" class="act-input" id="Email" name="email" placeholder="correo@dominio.com o 12.345.678-9" autocomplete="username" required>
                </div>

                <button type="submit" class="act-btn" id="submitBtn">
                    <span class="act-btn-inner">
                        <span class="act-spinner" aria-hidden="true"></span>
                        <span class="act-btn-text">Enviar enlace</span>
                    </span>
                </button>

                <div style="text-align:center; margin-top: 2px;">
                    <a href="index.php" class="act-link">Volver al inicio de sesión</a>
                </div>
            </form>

            <div class="act-footer">
                <div><span class="fw-semibold">© <?php echo date('Y'); ?> Sistema Actitudinal</span></div>
                <div>Desarrollado por <span class="fw-semibold">Sistema y Plataformas Digitales SpA</span></div>
            </div>
        </section>
    </main>

    <script>
        (function () {
            var form = document.getElementById('recoverForm');
            var btn = document.getElementById('submitBtn');
            var msg = document.getElementById('recoverMsg');
            var shell = document.querySelector('.act-shell');
            if (form && btn) {
                form.addEventListener('submit', function (e) {
                    var txt = btn.querySelector('.act-btn-text');
                    if (txt) txt.textContent = 'Enviando enlace...';
                    btn.disabled = true;
                    btn.classList.add('is-loading');

                    if (!window.fetch) return;
                    e.preventDefault();

                    if (msg) msg.innerHTML = '';

                    fetch('recuperar_password.php?action=api', {
                        method: 'POST',
                        body: new FormData(form),
                        headers: { 'Accept': 'application/json' }
                    }).then(function (r) {
                        return r.json();
                    }).then(function (data) {
                        var ok = !!(data && data.ok);
                        var text = (data && data.message) ? String(data.message) : (ok ? '' : 'No fue posible procesar la solicitud en este momento. Inténtalo nuevamente más tarde.');
                        if (msg) {
                            var el = document.createElement('div');
                            el.className = 'act-alert ' + (ok ? 'success' : 'error');
                            el.setAttribute('role', 'alert');
                            el.textContent = text;
                            msg.appendChild(el);
                        }
                    }).catch(function () {
                        if (msg) {
                            var el = document.createElement('div');
                            el.className = 'act-alert error';
                            el.setAttribute('role', 'alert');
                            el.textContent = 'No fue posible procesar la solicitud en este momento. Inténtalo nuevamente más tarde.';
                            msg.appendChild(el);
                        }
                    }).then(function () {
                        if (txt) txt.textContent = 'Enviar enlace';
                        btn.disabled = false;
                        btn.classList.remove('is-loading');
                    });
                });
            }

            if (shell && window.matchMedia && window.matchMedia('(hover: hover)').matches) {
                var raf = 0;
                var lastX = 0;
                var lastY = 0;

                var update = function () {
                    raf = 0;
                    shell.style.setProperty('--mx', lastX + '%');
                    shell.style.setProperty('--my', lastY + '%');
                };

                shell.addEventListener('pointermove', function (e) {
                    var rect = shell.getBoundingClientRect();
                    var x = (e.clientX - rect.left) / rect.width;
                    var y = (e.clientY - rect.top) / rect.height;
                    lastX = Math.max(0, Math.min(1, x)) * 100;
                    lastY = Math.max(0, Math.min(1, y)) * 100;
                    if (!raf) raf = window.requestAnimationFrame(update);
                }, { passive: true });
            }
        })();
    </script>
</body>
</html>
