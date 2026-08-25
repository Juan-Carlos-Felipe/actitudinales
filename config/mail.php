<?php
require_once __DIR__ . '/database.php';

function act_mail_env(string $key, string $default = ''): string
{
    $v = getenv($key);
    if ($v === false || trim((string)$v) === '') {
        if (isset($_ENV[$key]) && trim((string)$_ENV[$key]) !== '') $v = (string)$_ENV[$key];
        elseif (isset($_SERVER[$key]) && trim((string)$_SERVER[$key]) !== '') $v = (string)$_SERVER[$key];
        else return $default;
    }
    $s = trim((string)$v);
    return $s === '' ? $default : $s;
}

function act_mail_driver(): string
{
    $d = strtolower(act_mail_env('MAIL_DRIVER', 'smtp'));
    if ($d === '') $d = 'smtp';
    return $d;
}

function act_mail_settings(PDO $db): array
{
    ensureSystemMailSettingsSchema($db);
    $row = $db->query("
        SELECT is_active, from_name, from_email, smtp_host, smtp_port, smtp_user, smtp_pass, smtp_secure, smtp_timeout, allow_password_recovery, allow_notifications
        FROM system_mail_settings
        WHERE id = 1
        LIMIT 1
    ")->fetch(PDO::FETCH_ASSOC) ?: [];

    $timeout = (int)($row['smtp_timeout'] ?? 15);
    if ($timeout < 5) $timeout = 5;
    if ($timeout > 60) $timeout = 60;

    $secure = strtolower(trim((string)($row['smtp_secure'] ?? 'tls')));
    if (!in_array($secure, ['tls', 'ssl', 'none'], true)) $secure = 'tls';

    return [
        'is_active' => (int)($row['is_active'] ?? 0) === 1,
        'allow_password_recovery' => (int)($row['allow_password_recovery'] ?? 1) === 1,
        'allow_notifications' => (int)($row['allow_notifications'] ?? 0) === 1,
        'from_name' => trim((string)($row['from_name'] ?? '')),
        'from_email' => trim((string)($row['from_email'] ?? '')),
        'smtp_host' => trim((string)($row['smtp_host'] ?? '')),
        'smtp_port' => (int)($row['smtp_port'] ?? 587) ?: 587,
        'smtp_user' => trim((string)($row['smtp_user'] ?? '')),
        'smtp_pass' => (string)($row['smtp_pass'] ?? ''),
        'smtp_secure' => $secure,
        'smtp_timeout' => $timeout,
    ];
}

function act_mail_is_allowed(array $settings, string $context): bool
{
    if (!(bool)($settings['is_active'] ?? false)) return false;

    $ctx = strtolower(trim($context));
    if ($ctx === 'password_recovery') {
        return (bool)($settings['allow_password_recovery'] ?? false);
    }
    if ($ctx === 'notifications') {
        return (bool)($settings['allow_notifications'] ?? false);
    }
    return true;
}

function act_mail_from(array $settings): array
{
    $envEmail = act_mail_env('MAIL_FROM_ADDRESS', '');
    $envName = act_mail_env('MAIL_FROM_NAME', '');

    $email = $envEmail !== '' ? $envEmail : (string)($settings['from_email'] ?? '');
    $name = $envName !== '' ? $envName : (string)($settings['from_name'] ?? '');

    $email = trim($email);
    $name = trim($name);

    $header = $name !== '' ? ($name . ' <' . $email . '>') : $email;

    return [
        'email' => $email,
        'name' => $name,
        'header' => $header,
    ];
}

function act_mail_log(string $event, array $ctx = []): void
{
    error_log('ACT_MAIL_SVC ' . json_encode(array_merge(['event' => $event, 'ts' => date('c')], $ctx), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
}

function act_email_brand(?PDO $db = null): array
{
    $default = [
        'system_name' => 'Actitudinales',
        'primary' => '#1d4ed8',
        'secondary' => '#0f172a',
        'footer_lines' => [
            '© ' . date('Y') . ' Sistema Actitudinal',
            'Desarrollado por Sistema y Plataformas Digitales SpA.',
        ],
        'logo_url' => '',
        'app_url' => 'https://liceotecnicopuentenuble.cl/actitudinales',
    ];

    if (!($db instanceof PDO)) return $default;

    try {
        ensureInstitucionSchema($db);
        $row = $db->query("SELECT nombre, logo_url FROM institucion WHERE id = 1 LIMIT 1")->fetch(PDO::FETCH_ASSOC) ?: null;
        $name = trim((string)($row['nombre'] ?? ''));
        $logo = trim((string)($row['logo_url'] ?? ''));

        $default['system_name'] = $name !== '' ? $name : $default['system_name'];
        $default['logo_url'] = $logo;
        return $default;
    } catch (Throwable $e) {
        return $default;
    }
}

function act_email_absolute_url(string $appUrl, string $value): string
{
    $v = trim($value);
    if ($v === '') return '';
    if (preg_match('~^https?://~i', $v) === 1) return $v;
    if (substr($v, 0, 2) === '//') return 'https:' . $v;
    $base = rtrim($appUrl, '/');
    if ($base === '') return $v;
    $path = ltrim($v, '/');
    return $base . '/' . $path;
}

function act_email_escape(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

function act_email_preheader(string $value): string
{
    $v = trim($value);
    if ($v === '') return '';
    $e = act_email_escape($v);
    return '<div style="display:none!important;visibility:hidden;opacity:0;color:transparent;height:0;width:0;overflow:hidden;mso-hide:all;">' . $e . '</div>';
}

function act_email_base_html(array $brand, string $title, string $preheader, string $contentHtml): string
{
    $systemName = act_email_escape((string)($brand['system_name'] ?? 'Actitudinales'));
    $primary = (string)($brand['primary'] ?? '#1d4ed8');
    $secondary = (string)($brand['secondary'] ?? '#0f172a');
    $appUrl = trim((string)($brand['app_url'] ?? 'https://liceotecnicopuentenuble.cl/actitudinales'));
    $logoUrlRaw = trim((string)($brand['logo_url'] ?? ''));
    $logoUrl = $logoUrlRaw !== '' ? act_email_absolute_url($appUrl, $logoUrlRaw) : act_email_absolute_url($appUrl, 'assets/images/insignia.png');
    $footerLines = $brand['footer_lines'] ?? [];
    if (!is_array($footerLines)) $footerLines = [];
    if (count($footerLines) === 0) {
        $footerLines = [
            '© ' . date('Y') . ' Sistema Actitudinal',
            'Desarrollado por Sistema y Plataformas Digitales SpA.',
        ];
    }
    $footerHtml = implode('<br>', array_map(static function ($v) { return act_email_escape((string)$v); }, $footerLines));

    $logoHtml = '';
    $logoHtml = '<img src="' . act_email_escape($logoUrl) . '" alt="' . $systemName . '" width="44" height="44" style="display:block;border:0;outline:none;text-decoration:none;border-radius:10px;object-fit:contain;background:#ffffff;">';

    $titleHtml = act_email_escape(trim($title));
    $pre = act_email_preheader($preheader);
    $ctaUrl = act_email_escape(rtrim($appUrl, '/'));
    $ctaBtn = '';
    if ($ctaUrl !== '') {
        $ctaBtn = '<div style="margin-top:18px;">'
            . '<a href="' . $ctaUrl . '" style="display:inline-block;background:' . act_email_escape($primary) . ';color:#ffffff;text-decoration:none;padding:12px 16px;border-radius:12px;font-weight:900;">Ingresar a la plataforma</a>'
            . '</div>';
    }

    return '<!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="x-apple-disable-message-reformatting"><meta http-equiv="x-ua-compatible" content="ie=edge"><title>' . $titleHtml . '</title></head>'
        . '<body style="margin:0;padding:0;background:#f6f7fb;">'
        . $pre
        . '<table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="background:#f6f7fb;width:100%;">'
        . '<tr><td align="center" style="padding:24px 12px;">'
        . '<table role="presentation" cellpadding="0" cellspacing="0" border="0" width="680" style="width:680px;max-width:100%;border-collapse:separate;">'
        . '<tr><td style="padding:0 0 14px 0;">'
        . '<table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="border-collapse:separate;border-radius:16px;overflow:hidden;">'
        . '<tr><td style="background:' . act_email_escape($primary) . ';padding:18px 18px;">'
        . '<table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="border-collapse:collapse;">'
        . '<tr>'
        . '<td style="vertical-align:middle;width:54px;">' . $logoHtml . '</td>'
        . '<td style="vertical-align:middle;padding-left:12px;">'
        . '<div style="font-family:Inter,system-ui,-apple-system,Segoe UI,Roboto,Arial,sans-serif;font-size:16px;font-weight:800;letter-spacing:.2px;color:#ffffff;">' . $systemName . '</div>'
        . '<div style="font-family:Inter,system-ui,-apple-system,Segoe UI,Roboto,Arial,sans-serif;font-size:13px;color:rgba(255,255,255,.88);margin-top:2px;">Notificaciones del sistema</div>'
        . '</td>'
        . '</tr></table>'
        . '</td></tr>'
        . '<tr><td style="background:#ffffff;padding:22px 18px;border:1px solid rgba(15,23,42,.10);border-top:0;border-bottom-left-radius:16px;border-bottom-right-radius:16px;">'
        . '<div style="font-family:Inter,system-ui,-apple-system,Segoe UI,Roboto,Arial,sans-serif;font-size:14px;line-height:1.55;color:' . act_email_escape($secondary) . ';">'
        . $contentHtml
        . '</div>'
        . $ctaBtn
        . '<div style="margin-top:18px;padding-top:14px;border-top:1px solid rgba(15,23,42,.10);font-family:Inter,system-ui,-apple-system,Segoe UI,Roboto,Arial,sans-serif;font-size:12px;line-height:1.55;color:rgba(15,23,42,.70);">'
        . $footerHtml
        . '</div>'
        . '</td></tr></table>'
        . '</td></tr>'
        . '</table>'
        . '</td></tr></table>'
        . '</body></html>';
}

function act_email_password_recovery_html(PDO $db, string $resetLink, int $expiresMinutes = 60, bool $hasAccount = true): string
{
    $brand = act_email_brand($db);
    $title = 'Recuperación de contraseña';
    $preheader = $hasAccount ? 'Enlace para restablecer tu contraseña.' : 'Solicitud de recuperación de contraseña.';

    $buttonHtml = '';
    if ($hasAccount) {
        $resetUrl = act_email_escape($resetLink);
        $primary = act_email_escape((string)($brand['primary'] ?? '#1d4ed8'));
        $buttonHtml = '<div style="margin-top:16px;">'
            . '<a href="' . $resetUrl . '" style="display:inline-block;background:' . $primary . ';color:#ffffff;text-decoration:none;padding:12px 16px;border-radius:12px;font-weight:800;">Restablecer contraseña</a>'
            . '</div>'
            . '<div style="margin-top:10px;font-size:12px;color:rgba(15,23,42,.70);word-break:break-all;">'
            . 'Si el botón no funciona, copia y pega este enlace: <span style="color:rgba(15,23,42,.85);">' . $resetUrl . '</span>'
            . '</div>';
    }

    $content = '<div style="font-size:18px;font-weight:900;margin:0 0 10px 0;">' . act_email_escape($title) . '</div>';
    if ($hasAccount) {
        $content .= '<div>Hemos recibido una solicitud para restablecer tu contraseña.</div>';
        $content .= '<div style="margin-top:10px;">Este enlace expirará en <strong>' . (int)$expiresMinutes . ' minutos</strong>.</div>';
        $content .= $buttonHtml;
        $content .= '<div style="margin-top:14px;color:rgba(15,23,42,.70);font-size:13px;">Si no solicitaste este cambio, puedes ignorar este correo.</div>';
    } else {
        $content .= '<div>Se solicitó restablecer la contraseña para este correo.</div>';
        $content .= '<div style="margin-top:10px;color:rgba(15,23,42,.70);font-size:13px;">Si tienes una cuenta asociada, recibirás un enlace de recuperación en los próximos minutos.</div>';
        $content .= '<div style="margin-top:14px;color:rgba(15,23,42,.70);font-size:13px;">Si no solicitaste este correo, puedes ignorarlo.</div>';
    }

    return act_email_base_html($brand, $title, $preheader, $content);
}

function act_email_masivo_html(PDO $db, string $subject, string $message): string
{
    $brand = act_email_brand($db);
    $title = $subject !== '' ? $subject : 'Notificación';
    $preheader = $title;

    $msg = trim($message);
    $safe = nl2br(act_email_escape($msg));

    $content = '<div style="font-size:18px;font-weight:900;margin:0 0 10px 0;">' . act_email_escape($title) . '</div>'
        . '<div style="color:rgba(15,23,42,.85)">' . $safe . '</div>';

    return act_email_base_html($brand, $title, $preheader, $content);
}

function act_email_evaluacion_html(PDO $db, array $ctx): string
{
    $brand = act_email_brand($db);
    $student = (string)($ctx['estudiante'] ?? '');
    $asignatura = (string)($ctx['asignatura'] ?? '');
    $fecha = (string)($ctx['fecha'] ?? '');
    $observacion = (string)($ctx['observacion'] ?? '');
    $indicadores = $ctx['indicadores'] ?? [];

    $title = 'Evaluación registrada';
    $preheader = $student !== '' ? ('Nueva evaluación de ' . $student) : 'Nueva evaluación registrada';

    $rows = '';
    $addRow = static function (string $label, string $value) use (&$rows): void {
        if (trim($value) === '') return;
        $rows .= '<tr>'
            . '<td style="padding:10px 12px;border:1px solid rgba(15,23,42,.10);background:#f8fafc;width:160px;font-weight:800;">' . act_email_escape($label) . '</td>'
            . '<td style="padding:10px 12px;border:1px solid rgba(15,23,42,.10);">' . act_email_escape($value) . '</td>'
            . '</tr>';
    };

    $addRow('Estudiante', $student);
    $addRow('Asignatura', $asignatura);
    $addRow('Fecha', $fecha);

    $indicadoresHtml = '';
    if (is_array($indicadores) && count($indicadores) > 0) {
        $indicadoresHtml .= '<div style="margin-top:14px;font-weight:900;">Resumen de indicadores</div>';
        $indicadoresHtml .= '<table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="margin-top:8px;border-collapse:separate;border-spacing:0;">';
        foreach ($indicadores as $it) {
            $n = act_email_escape((string)($it['nombre'] ?? ''));
            $v = act_email_escape((string)($it['valor'] ?? ''));
            if ($n === '' && $v === '') continue;
            $indicadoresHtml .= '<tr>'
                . '<td style="padding:10px 12px;border:1px solid rgba(15,23,42,.10);background:#ffffff;">' . $n . '</td>'
                . '<td align="right" style="padding:10px 12px;border:1px solid rgba(15,23,42,.10);background:#ffffff;font-weight:800;white-space:nowrap;">' . $v . '</td>'
                . '</tr>';
        }
        $indicadoresHtml .= '</table>';
    }

    $obsHtml = '';
    if (trim($observacion) !== '') {
        $obsHtml = '<div style="margin-top:14px;font-weight:900;">Observación</div>'
            . '<div style="margin-top:8px;padding:12px 12px;border:1px solid rgba(15,23,42,.10);border-radius:12px;background:#ffffff;">'
            . nl2br(act_email_escape($observacion))
            . '</div>';
    }

    $content = '<div style="font-size:18px;font-weight:900;margin:0 0 10px 0;">' . act_email_escape($title) . '</div>'
        . '<table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="border-collapse:separate;border-spacing:0;border-radius:12px;overflow:hidden;">'
        . $rows
        . '</table>'
        . $indicadoresHtml
        . $obsHtml;

    return act_email_base_html($brand, $title, $preheader, $content);
}

function act_email_logs_try_ensure(PDO $db): void
{
    try {
        ensureEmailLogsSchema($db);
    } catch (Throwable $e) {
    }
}

function act_email_logs_is_duplicate(PDO $db, string $to, string $subject, string $tipo, int $minutesWindow): bool
{
    $minutesWindow = (int)$minutesWindow;
    if ($minutesWindow < 1) $minutesWindow = 1;
    if ($minutesWindow > 1440) $minutesWindow = 1440;

    act_email_logs_try_ensure($db);
    try {
        $stmt = $db->prepare("
            SELECT 1
            FROM email_logs
            WHERE destinatario = :to
              AND asunto = :subject
              AND tipo = :tipo
              AND estado = 'enviado'
              AND fecha >= (NOW() - INTERVAL :mins MINUTE)
            LIMIT 1
        ");
        $stmt->bindValue(':to', $to);
        $stmt->bindValue(':subject', $subject);
        $stmt->bindValue(':tipo', $tipo);
        $stmt->bindValue(':mins', $minutesWindow, PDO::PARAM_INT);
        $stmt->execute();
        return (bool)$stmt->fetchColumn();
    } catch (Throwable $e) {
        return false;
    }
}

function act_email_logs_insert(PDO $db, string $to, string $subject, string $tipo, string $estado): void
{
    act_email_logs_try_ensure($db);
    try {
        $stmt = $db->prepare("
            INSERT INTO email_logs (destinatario, asunto, tipo, estado, fecha)
            VALUES (:to, :subject, :tipo, :estado, NOW())
        ");
        $stmt->execute([
            ':to' => $to,
            ':subject' => $subject,
            ':tipo' => $tipo,
            ':estado' => $estado,
        ]);
    } catch (Throwable $e) {
    }
}

function act_resend_http_post(string $url, array $headers, string $body): array
{
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);
        curl_setopt($ch, CURLOPT_TIMEOUT, 25);
        $respBody = (string)curl_exec($ch);
        $err = curl_error($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $ch = null;
        return [$code, $respBody, $err];
    }

    $ctx = stream_context_create([
        'http' => [
            'method' => 'POST',
            'header' => implode("\r\n", $headers),
            'content' => $body,
            'timeout' => 25,
            'ignore_errors' => true,
        ],
    ]);

    $respBody = @file_get_contents($url, false, $ctx);
    $respBody = $respBody === false ? '' : (string)$respBody;

    $code = 0;
    if (isset($http_response_header) && is_array($http_response_header)) {
        foreach ($http_response_header as $h) {
            if (preg_match('/^HTTP\\/[0-9.]+\\s+(\\d{3})\\b/', $h, $m)) {
                $code = (int)$m[1];
                break;
            }
        }
    }

    return [$code, $respBody, ''];
}

function act_mail_send_resend(string $apiKey, string $from, string $to, string $subject, string $html): array
{
    $payload = [
        'from' => $from,
        'to' => [$to],
        'subject' => $subject,
        'html' => $html,
        'text' => trim((string)preg_replace('/\\s+/', ' ', strip_tags($html))),
    ];
    $body = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if (!is_string($body) || $body === '') return [false, 'No se pudo preparar el payload.'];

    [$code, $respBody, $err] = act_resend_http_post('https://api.resend.com/emails', [
        'Authorization: Bearer ' . $apiKey,
        'Content-Type: application/json',
        'Accept: application/json',
    ], $body);

    if ($code >= 200 && $code < 300) return [true, ''];

    act_mail_log('resend_error', [
        'http_code' => $code,
        'curl_error' => $err !== '' ? $err : null,
        'response' => $respBody !== '' ? substr($respBody, 0, 1500) : null,
    ]);

    return [false, 'No se pudo enviar el correo.'];
}

function act_mail_smtp_send_html(array $smtp, string $to, string $subject, string $html): array
{
    $host = trim((string)($smtp['host'] ?? ''));
    $port = (int)($smtp['port'] ?? 0);
    $secure = (string)($smtp['secure'] ?? '');
    $username = (string)($smtp['username'] ?? '');
    $password = (string)($smtp['password'] ?? '');
    $fromHeader = trim((string)($smtp['from'] ?? ''));
    $timeout = (int)($smtp['timeout'] ?? 15);
    if ($timeout < 5) $timeout = 5;
    if ($timeout > 60) $timeout = 60;

    if ($host === '' || $port <= 0 || $fromHeader === '' || $to === '' || $subject === '') {
        return [false, 'Configuración SMTP incompleta.'];
    }

    $transport = $secure === 'ssl' ? ('ssl://' . $host) : $host;
    $fp = @stream_socket_client($transport . ':' . $port, $errno, $errstr, $timeout, STREAM_CLIENT_CONNECT);
    if (!$fp) {
        act_mail_log('smtp_connect_error', ['errno' => $errno, 'errstr' => $errstr]);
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

    $fromEmail = $fromHeader;
    if (preg_match('/<([^>]+)>/', $fromHeader, $m)) {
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
    $headers[] = 'From: ' . $fromHeader;
    $headers[] = 'To: ' . $to;
    $headers[] = 'Subject: ' . $subject;
    $headers[] = 'MIME-Version: 1.0';
    $headers[] = 'Content-Type: text/html; charset=UTF-8';
    $headers[] = 'Content-Transfer-Encoding: 8bit';

    $data = implode("\r\n", $headers) . "\r\n\r\n" . $html;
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

function sendEmail(string $to, string $subject, string $html, string $context = 'generic', ?PDO $db = null, ?string $logType = null, int $dedupWindowMinutes = 10): array
{
    $to = trim($to);
    $subject = trim($subject);
    if ($to === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) return [false, 'Destinatario inválido.'];
    if ($subject === '') return [false, 'Asunto inválido.'];

    $driver = act_mail_driver();
    $apiKey = $driver === 'resend' ? act_mail_env('RESEND_API_KEY', '') : '';

    if ($db === null) {
        try {
            $db = getDatabaseConnection();
        } catch (Throwable $e) {
            $db = null;
        }
    }

    $settings = [
        'is_active' => false,
        'allow_password_recovery' => false,
        'allow_notifications' => false,
        'from_name' => '',
        'from_email' => '',
    ];
    if ($db instanceof PDO) {
        try {
            $settings = array_merge($settings, act_mail_settings($db));
        } catch (Throwable $e) {
        }
    }

    if (!act_mail_is_allowed($settings, $context)) {
        return [false, 'El servicio de correo está desactivado para este uso.'];
    }

    $from = act_mail_from($settings);
    if ($from['email'] === '' || !filter_var($from['email'], FILTER_VALIDATE_EMAIL)) {
        return [false, 'Remitente no configurado.'];
    }

    $tipo = $logType !== null ? strtolower(trim($logType)) : null;
    if ($tipo !== null) {
        if (!in_array($tipo, ['evaluacion', 'masivo', 'recuperacion'], true)) {
            $tipo = 'masivo';
        }
        if ($db instanceof PDO) {
            if (act_email_logs_is_duplicate($db, $to, $subject, $tipo, $dedupWindowMinutes)) {
                return [true, ''];
            }
        }
    }

    try {
        $ok = false;
        $errMsg = '';
        if ($driver === 'resend') {
            if ($apiKey === '') return [false, 'RESEND_API_KEY no configurada.'];
            [$ok, $errMsg] = act_mail_send_resend($apiKey, (string)$from['header'], $to, $subject, $html);
            if ($tipo !== null && $db instanceof PDO) {
                act_email_logs_insert($db, $to, $subject, $tipo, $ok ? 'enviado' : 'error');
            }
            return [$ok, $errMsg];
        }

        if (!($db instanceof PDO)) return [false, 'No hay conexión a base de datos para SMTP.'];

        $smtpHost = (string)($settings['smtp_host'] ?? '');
        $smtpPort = (int)($settings['smtp_port'] ?? 0);
        $smtpUser = (string)($settings['smtp_user'] ?? '');
        $smtpPass = (string)($settings['smtp_pass'] ?? '');
        $smtpSecure = (string)($settings['smtp_secure'] ?? 'tls');
        $smtpTimeout = (int)($settings['smtp_timeout'] ?? 15);

        if ($smtpHost === '' || $smtpPort <= 0 || $smtpPort > 65535) return [false, 'Servidor SMTP no configurado.'];
        if ($smtpUser === '' || trim($smtpPass) === '') return [false, 'Credenciales SMTP no configuradas.'];

        [$ok, $errMsg] = act_mail_smtp_send_html([
            'host' => $smtpHost,
            'port' => $smtpPort,
            'secure' => $smtpSecure === 'none' ? '' : $smtpSecure,
            'username' => $smtpUser,
            'password' => $smtpPass,
            'from' => (string)$from['header'],
            'timeout' => $smtpTimeout,
        ], $to, $subject, $html);
        if ($tipo !== null && $db instanceof PDO) {
            act_email_logs_insert($db, $to, $subject, $tipo, $ok ? 'enviado' : 'error');
        }
        return [$ok, $errMsg];
    } finally {
    }
}

function sendBulkEmail(array $list, string $subject, string $html, string $context = 'notifications', ?PDO $db = null, string $logType = 'masivo'): array
{
    $subject = trim($subject);
    if ($subject === '') return ['success' => false, 'message' => 'Asunto inválido.', 'sent' => 0, 'errors' => 0];

    $uniq = [];
    foreach ($list as $raw) {
        $email = trim((string)$raw);
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) continue;
        $emailNorm = strtolower($email);
        $uniq[$emailNorm] = $email;
    }

    $sent = 0;
    $errors = 0;
    foreach ($uniq as $to) {
        try {
            [$ok] = sendEmail($to, $subject, $html, $context, $db, $logType, 10);
            if ($ok) $sent++;
            else $errors++;
        } catch (Throwable $e) {
            $errors++;
        }
    }

    return [
        'success' => $errors === 0,
        'message' => $errors === 0 ? 'Envío completado.' : 'Envío completado con errores.',
        'sent' => $sent,
        'errors' => $errors,
        'total' => count($uniq),
    ];
}

function act_scheduled_emails_fetch_recipients(PDO $db, string $group, int $courseId, string $manual): array
{
    $emails = [];

    $add = static function (&$emails, $value): void {
        $email = trim((string)$value);
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) return;
        $emails[strtolower($email)] = $email;
    };

    if ($group === 'manual') {
        $parts = preg_split('/[\s,;]+/', $manual) ?: [];
        foreach ($parts as $p) $add($emails, $p);
        return array_values($emails);
    }

    if ($group === 'apoderados') {
        if (!dbTableExists($db, 'apoderados')) return [];
        $stmt = $db->query("SELECT DISTINCT email FROM apoderados WHERE email IS NOT NULL AND email != ''");
        foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $e) $add($emails, $e);
        return array_values($emails);
    }

    if ($group === 'docentes') {
        if (!dbTableExists($db, 'usuarios')) return [];
        $stmt = $db->query("SELECT DISTINCT email FROM usuarios WHERE id_rol = 3 AND email IS NOT NULL AND email != ''");
        foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $e) $add($emails, $e);
        return array_values($emails);
    }

    if ($group === 'estudiantes') {
        if (!dbTableExists($db, 'usuarios')) return [];
        $stmt = $db->query("SELECT DISTINCT email FROM usuarios WHERE id_rol = 4 AND email IS NOT NULL AND email != ''");
        foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $e) $add($emails, $e);
        return array_values($emails);
    }

    if ($group === 'admins') {
        if (!dbTableExists($db, 'usuarios')) return [];
        $stmt = $db->query("SELECT DISTINCT email FROM usuarios WHERE id_rol IN (1,2) AND email IS NOT NULL AND email != ''");
        foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $e) $add($emails, $e);
        return array_values($emails);
    }

    if ($group === 'curso') {
        if ($courseId <= 0) return [];

        $anioLectivo = getActiveAcademicYearId($db);
        $hasMatriculas = dbTableExists($db, 'matriculas');
        $hasMatriculaAnio = $hasMatriculas ? dbColumnExists($db, 'matriculas', 'id_anio_lectivo') : false;

        if ($hasMatriculas) {
            $whereAnio = ($hasMatriculaAnio && $anioLectivo) ? " AND m.id_anio_lectivo = :id_anio " : "";
            $sql = "
                SELECT DISTINCT u.email
                FROM matriculas m
                INNER JOIN alumnos a ON a.id_alumno = m.id_alumno
                INNER JOIN usuarios u ON u.id_usuario = a.id_usuario
                WHERE m.id_curso = :id_curso
                  AND u.email IS NOT NULL AND u.email != ''
                  $whereAnio
            ";
            $stmt = $db->prepare($sql);
            $params = [':id_curso' => $courseId];
            if ($hasMatriculaAnio && $anioLectivo) $params[':id_anio'] = $anioLectivo;
            $stmt->execute($params);
            foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $e) $add($emails, $e);

            if (dbTableExists($db, 'alumno_apoderado') && dbTableExists($db, 'apoderados')) {
                $sqlAp = "
                    SELECT DISTINCT ap.email
                    FROM matriculas m
                    INNER JOIN alumno_apoderado aa ON aa.id_alumno = m.id_alumno
                    INNER JOIN apoderados ap ON ap.id_apoderado = aa.id_apoderado
                    WHERE m.id_curso = :id_curso
                      AND ap.email IS NOT NULL AND ap.email != ''
                      $whereAnio
                ";
                $stmtAp = $db->prepare($sqlAp);
                $stmtAp->execute($params);
                foreach ($stmtAp->fetchAll(PDO::FETCH_COLUMN) as $e) $add($emails, $e);
            }
        } elseif (dbTableExists($db, 'alumnos') && dbColumnExists($db, 'alumnos', 'id_curso')) {
            $stmt = $db->prepare("
                SELECT DISTINCT u.email
                FROM alumnos a
                INNER JOIN usuarios u ON u.id_usuario = a.id_usuario
                WHERE a.id_curso = :id_curso
                  AND u.email IS NOT NULL AND u.email != ''
            ");
            $stmt->execute([':id_curso' => $courseId]);
            foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $e) $add($emails, $e);

            if (dbTableExists($db, 'alumno_apoderado') && dbTableExists($db, 'apoderados')) {
                $stmtAp = $db->prepare("
                    SELECT DISTINCT ap.email
                    FROM alumnos a
                    INNER JOIN alumno_apoderado aa ON aa.id_alumno = a.id_alumno
                    INNER JOIN apoderados ap ON ap.id_apoderado = aa.id_apoderado
                    WHERE a.id_curso = :id_curso
                      AND ap.email IS NOT NULL AND ap.email != ''
                ");
                $stmtAp->execute([':id_curso' => $courseId]);
                foreach ($stmtAp->fetchAll(PDO::FETCH_COLUMN) as $e) $add($emails, $e);
            }
        }

        return array_values($emails);
    }

    if ($group === 'todo') {
        if (dbTableExists($db, 'usuarios')) {
            $stmt = $db->query("SELECT DISTINCT email FROM usuarios WHERE email IS NOT NULL AND email != ''");
            foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $e) $add($emails, $e);
        }
        if (dbTableExists($db, 'apoderados')) {
            $stmt = $db->query("SELECT DISTINCT email FROM apoderados WHERE email IS NOT NULL AND email != ''");
            foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $e) $add($emails, $e);
        }
        return array_values($emails);
    }

    return [];
}

function act_scheduled_emails_tick(PDO $db, int $maxSchedules = 1): void
{
    ensureScheduledEmailsSchema($db);
    ensureEmailLogsSchema($db);

    $maxSchedules = (int)$maxSchedules;
    if ($maxSchedules < 1) $maxSchedules = 1;
    if ($maxSchedules > 3) $maxSchedules = 3;

    for ($i = 0; $i < $maxSchedules; $i++) {
        $pickedId = null;
        try {
            $db->beginTransaction();
            $stmtPick = $db->query("
                SELECT id
                FROM scheduled_emails
                WHERE estado = 'programado'
                  AND scheduled_at <= NOW()
                ORDER BY scheduled_at ASC, id ASC
                LIMIT 1
                FOR UPDATE
            ");
            $pickedId = (int)($stmtPick->fetchColumn() ?: 0);
            if ($pickedId > 0) {
                $stmtUpd = $db->prepare("UPDATE scheduled_emails SET estado = 'procesando' WHERE id = :id AND estado = 'programado'");
                $stmtUpd->execute([':id' => $pickedId]);
                if ($stmtUpd->rowCount() === 0) $pickedId = null;
            } else {
                $pickedId = null;
            }
            $db->commit();
        } catch (Throwable $e) {
            try {
                if ($db->inTransaction()) $db->rollBack();
            } catch (Throwable $e2) {
            }
            $pickedId = null;
        }

        if (!$pickedId) return;

        try {
            $stmt = $db->prepare("SELECT * FROM scheduled_emails WHERE id = :id LIMIT 1");
            $stmt->execute([':id' => $pickedId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
            if (!$row) {
                $db->prepare("UPDATE scheduled_emails SET estado = 'error' WHERE id = :id")->execute([':id' => $pickedId]);
                continue;
            }

            $group = (string)($row['grupo'] ?? 'apoderados');
            $courseId = (int)($row['curso_id'] ?? 0);
            $manual = (string)($row['lista_manual'] ?? '');
            $subject = trim((string)($row['asunto'] ?? ''));
            $message = trim((string)($row['mensaje'] ?? ''));

            if ($subject === '' || $message === '') {
                $db->prepare("UPDATE scheduled_emails SET estado = 'cancelado' WHERE id = :id")->execute([':id' => $pickedId]);
                continue;
            }

            $recipients = act_scheduled_emails_fetch_recipients($db, $group, $courseId, $manual);
            if (count($recipients) === 0) {
                $db->prepare("UPDATE scheduled_emails SET estado = 'enviado', enviado_en = NOW(), enviados_total = 0, errores_total = 0 WHERE id = :id")->execute([':id' => $pickedId]);
                continue;
            }

            $html = act_email_masivo_html($db, $subject, $message);
            $result = sendBulkEmail($recipients, $subject, $html, 'notifications', $db, 'masivo');
            $sent = (int)($result['sent'] ?? 0);
            $errors = (int)($result['errors'] ?? 0);

            $db->prepare("
                UPDATE scheduled_emails
                SET estado = 'enviado',
                    enviado_en = NOW(),
                    enviados_total = :sent,
                    errores_total = :errors
                WHERE id = :id
            ")->execute([
                ':sent' => $sent,
                ':errors' => $errors,
                ':id' => $pickedId,
            ]);
        } catch (Throwable $e) {
            try {
                $db->prepare("UPDATE scheduled_emails SET estado = 'error' WHERE id = :id")->execute([':id' => $pickedId]);
            } catch (Throwable $e2) {
            }
        }
    }
}
