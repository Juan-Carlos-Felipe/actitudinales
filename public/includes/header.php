<?php
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

$profileDisplayName = $_SESSION['username'] ?? 'Invitado';
if (function_exists('act_fix_mojibake')) {
    $profileDisplayName = act_fix_mojibake((string)$profileDisplayName);
}

if (isset($_SESSION['user_id'])) {
    if (!isset($_SESSION['nombre_nav']) || !isset($_SESSION['apellido_nav'])) {
        if (!function_exists('getDatabaseConnection')) {
            $dbPath = __DIR__ . '/../../config/database.php';
            if (is_file($dbPath)) {
                require_once $dbPath;
            }
        }

        if (function_exists('getDatabaseConnection')) {
            try {
                $pdo = getDatabaseConnection();
                $stmt = $pdo->prepare("
                    SELECT u.username,
                           p.nombres AS profesor_nombres, p.apellidos AS profesor_apellidos,
                           a.nombres AS alumno_nombres, a.apellidos AS alumno_apellidos
                    FROM usuarios u
                    LEFT JOIN profesores p ON p.id_usuario = u.id_usuario
                    LEFT JOIN alumnos a ON a.id_usuario = u.id_usuario
                    WHERE u.id_usuario = :id
                    LIMIT 1
                ");
                $stmt->execute([':id' => (int)$_SESSION['user_id']]);
                $row = $stmt->fetch(PDO::FETCH_ASSOC);

                if ($row) {
                    $nombres = $row['profesor_nombres'] ?? $row['alumno_nombres'] ?? '';
                    $apellidos = $row['profesor_apellidos'] ?? $row['alumno_apellidos'] ?? '';

                    if (function_exists('act_fix_mojibake')) {
                        $nombres = act_fix_mojibake((string)$nombres);
                        $apellidos = act_fix_mojibake((string)$apellidos);
                    }

                    $firstToken = static function (string $value): string {
                        $parts = preg_split('/\s+/', trim($value)) ?: [];
                        return $parts[0] ?? '';
                    };

                    $_SESSION['nombre_nav'] = $firstToken((string)$nombres);
                    $_SESSION['apellido_nav'] = $firstToken((string)$apellidos);
                }
            } catch (Throwable $e) {
            }
        }
    }

    $nombre = trim((string)($_SESSION['nombre_nav'] ?? ''));
    $apellido = trim((string)($_SESSION['apellido_nav'] ?? ''));
    if (function_exists('act_fix_mojibake')) {
        $nombreFixed = act_fix_mojibake($nombre);
        $apellidoFixed = act_fix_mojibake($apellido);
        if ($nombreFixed !== $nombre) $_SESSION['nombre_nav'] = $nombreFixed;
        if ($apellidoFixed !== $apellido) $_SESSION['apellido_nav'] = $apellidoFixed;
        $nombre = $nombreFixed;
        $apellido = $apellidoFixed;
    }
    $nombreApellido = trim($nombre . ' ' . $apellido);
    if ($nombreApellido !== '') {
        $profileDisplayName = $nombreApellido;
    }
}

$notifCount = 0;
$showNotifBell = isset($_SESSION['user_id']);
$isAdminForNotif = in_array((int)($_SESSION['id_rol'] ?? 0), [1, 2], true);

if (isset($_SESSION['user_id'])) {
    if (!function_exists('getDatabaseConnection')) {
        $dbPath = __DIR__ . '/../../config/database.php';
        if (is_file($dbPath)) {
            require_once $dbPath;
        }
    }

    if (function_exists('getDatabaseConnection')) {
        try {
            $pdoNotif = getDatabaseConnection();
            ensureUserEmailColumnsSchema($pdoNotif);
            ensureEmailLogsSchema($pdoNotif);
            ensureUserNotificationStateSchema($pdoNotif);

            if ($isAdminForNotif) {
                ensureScheduledEmailsSchema($pdoNotif);
                try {
                    $mailPath = __DIR__ . '/../../config/mail.php';
                    if (is_file($mailPath)) {
                        require_once $mailPath;
                    }
                    if (function_exists('act_scheduled_emails_tick')) {
                        act_scheduled_emails_tick($pdoNotif, 1);
                    }
                } catch (Throwable $e) {
                }
            }

            $userId = (int)($_SESSION['user_id'] ?? 0);
            $userEmail = trim((string)($_SESSION['user_email'] ?? ''));
            if ($userEmail === '' && $userId > 0) {
                try {
                    $stmtEmail = $pdoNotif->prepare("SELECT email FROM usuarios WHERE id_usuario = :id LIMIT 1");
                    $stmtEmail->execute([':id' => $userId]);
                    $userEmail = trim((string)($stmtEmail->fetchColumn() ?: ''));
                    if ($userEmail !== '') $_SESSION['user_email'] = $userEmail;
                } catch (Throwable $e) {
                }
            }

            if ($userId > 0 && $userEmail !== '' && filter_var($userEmail, FILTER_VALIDATE_EMAIL)) {
                $stmtSeen = $pdoNotif->prepare("SELECT last_seen_at FROM user_notification_state WHERE user_id = :id LIMIT 1");
                $stmtSeen->execute([':id' => $userId]);
                $lastSeen = (string)($stmtSeen->fetchColumn() ?: '');
                if ($lastSeen === '') $lastSeen = '1970-01-01 00:00:00';

                $stmtCount = $pdoNotif->prepare("
                    SELECT COUNT(*)
                    FROM email_logs
                    WHERE estado = 'enviado'
                      AND LOWER(destinatario) = LOWER(:email)
                      AND fecha > :seen
                ");
                $stmtCount->execute([
                    ':email' => $userEmail,
                    ':seen' => $lastSeen,
                ]);
                $notifCount = (int)($stmtCount->fetchColumn() ?: 0);
            }
        } catch (Throwable $e) {
            $notifCount = 0;
            $showNotifBell = isset($_SESSION['user_id']);
        }
    }
}
?>

<?php
$assetBase = (string)dirname((string)($_SERVER['SCRIPT_NAME'] ?? ''));
$assetBase = str_replace('\\', '/', $assetBase);
$assetBase = rtrim($assetBase, '/');
if ($assetBase === '.' || $assetBase === '/') $assetBase = '';
?>

<!DOCTYPE html>
<html lang="es" data-bs-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sistema de Evaluación Actitudinal - <?php echo ucfirst(str_replace('_', ' ', $pagina ?? 'Inicio')); ?></title>
    
    <!-- Favicon -->
    <link rel="icon" type="image/png" href="<?php echo $assetBase; ?>/assets/images/favicon.png?v=<?php echo time(); ?>">
    
    <!-- Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    
    <!-- Template CSS -->
    <link rel="stylesheet" crossorigin href="<?php echo $assetBase; ?>/assets/template/main-DLfE7m78.css?v=<?php echo time(); ?>">
    
    <!-- Custom CSS (Legacy Support) -->
    <link rel="stylesheet" href="<?php echo $assetBase; ?>/assets/css/walkthrough.css">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/cropperjs/1.5.12/cropper.min.css" rel="stylesheet">
    
    <!-- Template JS -->
    <script>
        window.addEventListener('error', function (e) { try { console.error('[ACT] Error JS', e && (e.error || e.message) ? (e.error || e.message) : e); } catch (err) {} });
        window.addEventListener('unhandledrejection', function (e) { try { console.error('[ACT] Promesa rechazada', e && e.reason ? e.reason : e); } catch (err) {} });
        window.setTimeout(function () {
            var loader = document.getElementById('loading-screen');
            if (!loader) return;
            loader.style.opacity = '0';
            loader.style.visibility = 'hidden';
            loader.style.pointerEvents = 'none';
        }, 6500);
    </script>
    <script type="module" crossorigin src="<?php echo $assetBase; ?>/assets/template/main-f0Mg-34g.js?v=<?php echo time(); ?>"></script>
    
    <!-- Legacy Scripts -->
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/cropperjs/1.5.12/cropper.min.js"></script>

    <style>
        .image-container { max-height: 400px; margin-bottom: 20px; }
        #cropperImage { max-width: 100%; max-height: 400px; }
        .bi { vertical-align: -.125em; fill: currentColor; }
        .loading-screen { animation: act-loader-fallback 0s linear 6s forwards; }
        @keyframes act-loader-fallback { to { opacity: 0; visibility: hidden; pointer-events: none; } }

        .hamburger-menu {
            position: fixed;
            bottom: 20px;
            right: 20px;
            z-index: 1060;
            width: 34px;
            height: 34px;
            border-radius: 6px;
            background-color: rgba(13, 110, 253, 0.03);
            color: rgba(13, 110, 253, 0.25);
            border: 1px solid rgba(13, 110, 253, 0.08);
            box-shadow: none;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.1rem;
            cursor: pointer;
            transition: all 0.3s ease;
        }
        .hamburger-menu:hover {
            transform: scale(1.05);
            background-color: rgba(13, 110, 253, 0.10);
            border-color: rgba(13, 110, 253, 0.20);
            color: rgba(13, 110, 253, 0.70);
        }

        @media (max-width: 991.98px) {
            .search-container { display: none !important; }
            .hamburger-menu { display: none !important; }

            .admin-header .navbar { padding-top: .5rem; padding-bottom: .5rem; }
            .admin-header .navbar-brand h1 { font-size: 1.125rem; }
            .admin-header .navbar-brand img { height: 28px; }

            .admin-sidebar {
                position: fixed;
                top: 0;
                bottom: 0;
                left: 0;
                width: min(320px, 86vw);
                transform: translateX(-100%);
                transition: transform 220ms ease;
                z-index: 1070;
                background: var(--bs-body-bg, #fff);
                border-right: 1px solid rgba(15, 23, 42, 0.10);
                overflow: hidden;
                padding-top: calc(env(safe-area-inset-top, 0px));
                padding-bottom: calc(env(safe-area-inset-bottom, 0px));
            }
            .admin-wrapper.sidebar-open .admin-sidebar { transform: translateX(0); }

            .admin-main { margin-left: 0 !important; }

            body.sidebar-lock { overflow: hidden; }

            .sidebar-header {
                display: flex;
                align-items: center;
                justify-content: space-between;
                gap: .75rem;
                padding: .75rem .75rem;
                border-bottom: 1px solid rgba(15, 23, 42, 0.08);
            }
            .sidebar-header .sidebar-brand {
                display: inline-flex;
                align-items: center;
                gap: .5rem;
                text-decoration: none;
                color: inherit;
                min-height: 44px;
            }
            .sidebar-header .sidebar-brand span {
                font-weight: 700;
                letter-spacing: .2px;
            }
            .sidebar-close {
                width: 44px;
                height: 44px;
                border-radius: 10px;
                display: inline-flex;
                align-items: center;
                justify-content: center;
            }
            .sidebar-content { height: 100%; overflow: auto; -webkit-overflow-scrolling: touch; }
            .sidebar-nav .nav-link { padding: .75rem .75rem; border-radius: 10px; margin: .125rem .5rem; }
            .sidebar-nav .nav-link i { font-size: 1.05rem; width: 1.5rem; }
            .sidebar-nav small { display: block; padding-inline: .75rem !important; }
        }

        .sidebar-backdrop {
            position: fixed;
            inset: 0;
            background: rgba(2, 6, 23, 0.52);
            opacity: 0;
            pointer-events: none;
            transition: opacity 180ms ease;
            z-index: 1065;
        }
        .sidebar-backdrop.is-visible {
            opacity: 1;
            pointer-events: auto;
        }

        @media (max-width: 767.98px) {
            :root { font-size: 16px; }
            .container-fluid { padding-left: 1rem; padding-right: 1rem; }
            .page-header { margin-bottom: 1rem; }
            .breadcrumb { margin-bottom: 0; }
            .card { border-radius: 14px; }
            .card-header { padding: .875rem 1rem; }
            .card-body { padding: 1rem; }
            .card-footer { padding: .875rem 1rem; }
            .btn { min-height: 44px; padding: .6rem .9rem; }
            .btn.btn-sm { min-height: 40px; padding: .45rem .75rem; }
            .form-control, .form-select { min-height: 44px; font-size: 16px; }
            .form-label { margin-bottom: .375rem; }
            .row { --bs-gutter-x: 1rem; --bs-gutter-y: 1rem; }

            h1, .h1 { font-size: 1.5rem; line-height: 1.2; }
            h2, .h2 { font-size: 1.25rem; line-height: 1.25; }
            h3, .h3 { font-size: 1.125rem; line-height: 1.25; }
            h4, .h4 { font-size: 1.0625rem; line-height: 1.25; }
            h5, .h5 { font-size: 1rem; line-height: 1.25; }

            .page-header-title h5 { font-weight: 700; }
            .text-muted { line-height: 1.35; }

            .d-grid > .btn { width: 100%; }

            .form-check { min-height: 44px; display: flex; align-items: center; }
            .form-check-input { margin-top: 0; }
            .form-switch { padding-left: 3.25rem; }
            .form-switch .form-check-input {
                width: 3rem;
                height: 1.6rem;
                margin-left: -3.25rem;
                border-radius: 999px;
            }
            .form-switch .form-check-label { line-height: 1.2; }

            .dropdown-menu { font-size: 1rem; }
        }

        @media (max-width: 767.98px) {
            .shadow, .shadow-sm, .shadow-lg { box-shadow: 0 8px 18px rgba(2, 6, 23, 0.08) !important; }
        }

        @media (prefers-reduced-motion: reduce) {
            *, *::before, *::after { animation-duration: .001ms !important; animation-iteration-count: 1 !important; transition-duration: .001ms !important; scroll-behavior: auto !important; }
        }

        @media (max-width: 767.98px) {
            .form-control-sm, .form-select-sm { min-height: 40px; font-size: 16px; }

            .input-group.input-group-stack-mobile {
                display: flex;
                flex-direction: column;
                align-items: stretch;
                gap: .5rem;
            }
            .input-group.input-group-stack-mobile > .form-control,
            .input-group.input-group-stack-mobile > .form-select,
            .input-group.input-group-stack-mobile > .btn {
                width: 100%;
                border-radius: 12px !important;
            }

            .table-responsive {
                overflow-x: auto;
                -webkit-overflow-scrolling: touch;
                border-radius: 14px;
            }
            .table { font-size: .95rem; }
            .table > :not(caption) > * > * { padding: .75rem .75rem; }

            .modal-dialog {
                margin: 0;
                max-width: none;
                width: 100%;
                height: 100%;
            }
            .modal-content {
                height: 100%;
                border-radius: 0;
            }
            .modal-body { overflow: auto; -webkit-overflow-scrolling: touch; }
            .modal-header, .modal-footer { padding: .875rem 1rem; }
            .modal-header .btn-close { width: 44px; height: 44px; padding: 0; margin: -6px -6px -6px auto; }
        }

        .robot-tutor {
            position: fixed;
            right: 18px;
            bottom: 18px;
            --rt-inset: 18px;
            --rt-gap: 10px;
            --rt-fab-size: 58px;
            z-index: 1086;
            display: flex;
            flex-direction: column;
            align-items: flex-end;
            gap: 10px;
            pointer-events: none;
        }
        .robot-tutor.is-hidden { display: none; }

        .robot-tutor-bubble {
            pointer-events: auto;
            max-width: min(320px, calc(100vw - 36px));
            background: rgba(255, 255, 255, 0.96);
            border: 1px solid rgba(15, 23, 42, 0.12);
            border-radius: 16px;
            padding: 12px 12px;
            box-shadow: 0 12px 28px rgba(2, 6, 23, 0.14);
            backdrop-filter: blur(10px);
            transform-origin: bottom right;
            transform: translateY(8px) scale(0.98);
            opacity: 0;
            transition: opacity 160ms ease, transform 160ms ease;
        }
        .robot-tutor-bubble.is-visible {
            opacity: 1;
            transform: translateY(0) scale(1);
        }
        .robot-tutor-bubble .robot-bubble-title {
            font-weight: 700;
            font-size: 0.95rem;
            line-height: 1.2;
            margin: 0 0 4px 0;
            color: rgba(15, 23, 42, 0.92);
        }
        .robot-tutor-bubble .robot-bubble-text {
            margin: 0;
            font-size: 0.92rem;
            line-height: 1.35;
            color: rgba(15, 23, 42, 0.82);
        }
        .robot-tutor-bubble .robot-bubble-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
            margin-top: 10px;
        }
        .robot-tutor-bubble .btn { min-height: 38px; }
        .robot-tutor-bubble .robot-bubble-dismiss {
            position: absolute;
            top: 8px;
            right: 8px;
            width: 36px;
            height: 36px;
            border-radius: 12px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
        }

        .robot-tutor-fab {
            pointer-events: auto;
            width: 58px;
            height: 58px;
            border-radius: 18px;
            border: 1px solid rgba(59, 130, 246, 0.30);
            background: radial-gradient(110% 110% at 30% 20%, rgba(255, 255, 255, 0.98), rgba(255, 255, 255, 0.92));
            box-shadow: 0 14px 32px rgba(2, 6, 23, 0.20);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            position: relative;
            overflow: hidden;
            transform: translateZ(0);
        }
        .robot-tutor-fab::after {
            content: "";
            position: absolute;
            inset: -30%;
            background: conic-gradient(from 210deg, rgba(59, 130, 246, 0.0), rgba(59, 130, 246, 0.22), rgba(124, 58, 237, 0.18), rgba(59, 130, 246, 0.0));
            opacity: 0.8;
            filter: blur(10px);
            animation: robotTutorGlow 3.6s linear infinite;
        }
        .robot-tutor-fab > * { position: relative; z-index: 1; }
        .robot-tutor-fab.is-minimized { width: 52px; height: 52px; border-radius: 999px; }

        .robot-tutor-fab .robot-icon {
            width: 34px;
            height: 34px;
            animation: robotTutorFloat 2.6s ease-in-out infinite;
        }

        .robot-tutor-panel {
            pointer-events: auto;
            position: fixed;
            right: 18px;
            top: auto;
            bottom: calc(var(--rt-inset) + var(--rt-fab-size) + var(--rt-gap) + env(safe-area-inset-bottom));
            width: min(520px, calc(100vw - 36px));
            height: min(560px, calc(var(--rt-vh, 100dvh) - (var(--rt-inset) + env(safe-area-inset-top) + var(--rt-inset) + env(safe-area-inset-bottom) + var(--rt-fab-size) + var(--rt-gap))));
            max-height: calc(var(--rt-vh, 100dvh) - (var(--rt-inset) + env(safe-area-inset-top) + var(--rt-inset) + env(safe-area-inset-bottom) + var(--rt-fab-size) + var(--rt-gap)));
            background: rgba(255, 255, 255, 0.98);
            border: 1px solid rgba(15, 23, 42, 0.12);
            border-radius: 18px;
            box-shadow: 0 18px 44px rgba(2, 6, 23, 0.20);
            overflow: hidden;
            display: grid;
            grid-template-rows: auto 1fr auto auto;
            transform: translateY(12px) scale(0.98);
            opacity: 0;
            pointer-events: none;
            transition: opacity 160ms ease, transform 160ms ease;
            box-sizing: border-box;
        }
        .robot-tutor-panel *,
        .robot-tutor-panel *::before,
        .robot-tutor-panel *::after {
            box-sizing: border-box;
            max-width: 100%;
        }
        .robot-tutor-panel.is-open {
            opacity: 1;
            transform: translateY(0) scale(1);
            pointer-events: auto;
        }
        .robot-tutor-panel-header {
            padding: 12px 12px;
            border-bottom: 1px solid rgba(15, 23, 42, 0.08);
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            flex-wrap: wrap;
            background: linear-gradient(180deg, rgba(59, 130, 246, 0.10), rgba(124, 58, 237, 0.06));
        }
        .robot-tutor-panel-title {
            display: flex;
            align-items: center;
            gap: 10px;
            min-width: 0;
        }
        .robot-tutor-avatar {
            width: 38px;
            height: 38px;
            border-radius: 999px;
            border: 1px solid rgba(15, 23, 42, 0.10);
            background: radial-gradient(110% 110% at 30% 20%, rgba(255,255,255,0.98), rgba(255,255,255,0.92));
            display: inline-flex;
            align-items: center;
            justify-content: center;
            box-shadow: 0 8px 18px rgba(2, 6, 23, 0.08);
            position: relative;
            flex: 0 0 auto;
        }
        .robot-avatar-icon { width: 28px; height: 28px; }
        .robot-msg .robot-tutor-avatar { width: 36px; height: 36px; }
        .robot-msg .robot-avatar-icon { width: 26px; height: 26px; }
        .robot-tutor-panel-heading { min-width: 0; display: flex; flex-direction: column; gap: 2px; }
        .robot-tutor-panel-meta { display: flex; align-items: center; gap: 8px; min-width: 0; flex-wrap: wrap; }
        .robot-tutor-panel-title strong {
            font-size: 0.98rem;
            letter-spacing: -0.01em;
            color: rgba(15, 23, 42, 0.92);
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        .robot-tutor-panel-title span {
            font-size: 0.82rem;
            color: rgba(15, 23, 42, 0.70);
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .robot-status {
            font-size: 0.78rem;
            font-weight: 600;
            white-space: nowrap;
            flex: 0 0 auto;
        }
        .robot-status.online { color: rgba(34, 197, 94, 0.92); }
        .robot-status.thinking { color: rgba(59, 130, 246, 0.92); }
        .robot-status.writing { color: rgba(59, 130, 246, 0.92); }
        .robot-status.listening { color: rgba(239, 68, 68, 0.92); }
        .robot-status.guiding { color: rgba(124, 58, 237, 0.92); }
        .robot-tutor-panel-controls {
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }
        .robot-tutor-panel-controls .btn { min-height: 40px; }

        .robot-tutor-messages {
            padding: 12px 12px;
            overflow: auto;
            -webkit-overflow-scrolling: touch;
            display: flex;
            flex-direction: column;
            gap: 10px;
            min-height: 0;
        }

        .robot-msg {
            display: flex;
            gap: 10px;
            align-items: flex-start;
            animation: robotMessageIn .25s ease;
        }
        .robot-msg .robot-msg-bubble {
            padding: 10px 12px;
            border-radius: 16px;
            border: 1px solid rgba(15, 23, 42, 0.10);
            line-height: 1.35;
            max-width: 92%;
            word-break: break-word;
            white-space: pre-line;
        }
        .robot-msg.robot .robot-msg-bubble {
            background: rgba(15, 23, 42, 0.04);
            color: rgba(15, 23, 42, 0.88);
        }
        .robot-msg.user { justify-content: flex-end; }
        .robot-msg.user .robot-msg-bubble {
            background: rgba(59, 130, 246, 0.10);
            border-color: rgba(59, 130, 246, 0.20);
            color: rgba(15, 23, 42, 0.92);
        }

        .robot-msg-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
            margin-top: 10px;
        }

        .robot-tutor-quick {
            padding: 10px 12px;
            border-top: 1px solid rgba(15, 23, 42, 0.06);
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 8px;
        }
        .robot-tutor-quick .btn {
            min-height: 40px;
            width: 100%;
            padding-left: 10px;
            padding-right: 10px;
            white-space: normal;
        }

        .robot-tutor-input {
            padding: 10px 12px;
            border-top: 1px solid rgba(15, 23, 42, 0.08);
            background: rgba(255, 255, 255, 0.98);
        }
        .robot-tutor-input .input-group { flex-wrap: nowrap; }
        .robot-tutor-input .input-group > .form-control { border-radius: 14px 0 0 14px; min-width: 0; }
        .robot-tutor-input .input-group > .btn { width: 44px; padding-left: 0; padding-right: 0; display: inline-flex; align-items: center; justify-content: center; }
        .robot-tutor-input .input-group > .btn:last-child { border-radius: 0 14px 14px 0; }
        .robot-tutor-input .btn.is-listening {
            position: relative;
            box-shadow: 0 0 0 0 rgba(239, 68, 68, 0.38);
            animation: robotMicPulse 1.2s ease-in-out infinite;
        }
        @keyframes robotMicPulse {
            0%, 100% { box-shadow: 0 0 0 0 rgba(239, 68, 68, 0.0); }
            50% { box-shadow: 0 0 0 8px rgba(239, 68, 68, 0.18); }
        }

        @media (max-width: 767.98px) {
            .robot-tutor { right: 14px; bottom: 14px; }
            .robot-tutor-panel {
                top: 0;
                left: 0;
                right: 0;
                bottom: 0;
                width: 100%;
                height: var(--rt-vh, 100dvh);
                max-height: var(--rt-vh, 100dvh);
                border-radius: 0;
            }
            .robot-tutor-panel-header {
                padding-top: calc(12px + env(safe-area-inset-top));
            }
            .robot-tutor-input {
                padding-bottom: calc(10px + env(safe-area-inset-bottom));
            }
        }

        @media (max-width: 420px) {
            .robot-tutor-panel-title { flex-direction: column; align-items: flex-start; gap: 2px; }
            .robot-tutor-panel-title strong,
            .robot-tutor-panel-title span {
                white-space: normal;
                overflow: visible;
                text-overflow: clip;
            }
            .robot-tutor-quick { grid-template-columns: 1fr; }
        }

        body.robot-tutor-open { overflow: hidden; }

        .robot-typing { display: inline-flex; align-items: center; gap: 6px; }
        .robot-typing span {
            width: 6px;
            height: 6px;
            margin: 2px 0;
            background: rgba(148, 163, 184, 0.95);
            border-radius: 50%;
            display: inline-block;
            animation: robotTyping 1.2s infinite;
        }
        .robot-typing span:nth-child(2) { animation-delay: 0.15s; }
        .robot-typing span:nth-child(3) { animation-delay: 0.30s; }
        @keyframes robotTyping {
            0%, 80%, 100% { transform: scale(0.6); opacity: 0.65; }
            40% { transform: scale(1); opacity: 1; }
        }
        @keyframes robotMessageIn {
            from { opacity: 0; transform: translateY(8px); }
            to { opacity: 1; transform: translateY(0); }
        }

        .robot-tutor[data-rt-state="thinking"] .robot-tutor-panel-header .robot-tutor-avatar,
        .robot-tutor[data-rt-state="writing"] .robot-tutor-panel-header .robot-tutor-avatar,
        .robot-tutor[data-rt-state="guiding"] .robot-tutor-panel-header .robot-tutor-avatar {
            box-shadow: 0 0 0 0 rgba(59, 130, 246, 0.0), 0 8px 18px rgba(2, 6, 23, 0.08);
            animation: robotAvatarGlow 1.6s ease-in-out infinite;
        }
        @keyframes robotAvatarGlow {
            0%, 100% { box-shadow: 0 0 0 0 rgba(59, 130, 246, 0.0), 0 8px 18px rgba(2, 6, 23, 0.08); }
            50% { box-shadow: 0 0 0 8px rgba(59, 130, 246, 0.16), 0 10px 22px rgba(2, 6, 23, 0.10); }
        }

        @keyframes robotTutorFloat {
            0%, 100% { transform: translateY(0); }
            50% { transform: translateY(-4px); }
        }
        @keyframes robotTutorGlow {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }

        @media (prefers-reduced-motion: reduce) {
            .robot-tutor-fab::after { animation: none !important; }
            .robot-tutor-fab .robot-icon { animation: none !important; }
        }

        .navbar-search-results {
            position: absolute;
            top: calc(100% + 6px);
            left: 0;
            right: 0;
            z-index: 1200;
            display: none;
            max-height: min(320px, calc(100dvh - 140px));
            overflow: auto;
            border-radius: 14px;
            box-shadow: 0 18px 40px rgba(2, 6, 23, 0.14);
        }
        .navbar-search-results.is-open { display: block; }
        .navbar-search-results .list-group-item {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            padding: 10px 12px;
        }
        .navbar-search-results .navbar-search-hint {
            font-size: 0.78rem;
            color: rgba(15, 23, 42, 0.60);
            white-space: nowrap;
        }
        .navbar-search-results .list-group-item.active .navbar-search-hint { color: rgba(255, 255, 255, 0.80); }

        .rt-guide-overlay {
            position: fixed;
            inset: 0;
            background: rgba(2, 6, 23, 0.35);
            backdrop-filter: blur(3px);
            z-index: 1085;
            display: none;
            --rt-hole-left: 0px;
            --rt-hole-top: 0px;
            --rt-hole-width: 0px;
            --rt-hole-height: 0px;
            mask-image: linear-gradient(#000 0 0), linear-gradient(#000 0 0);
            mask-position: 0 0, var(--rt-hole-left) var(--rt-hole-top);
            mask-size: 100% 100%, var(--rt-hole-width) var(--rt-hole-height);
            mask-repeat: no-repeat;
            -webkit-mask-image: linear-gradient(#000 0 0), linear-gradient(#000 0 0);
            -webkit-mask-position: 0 0, var(--rt-hole-left) var(--rt-hole-top);
            -webkit-mask-size: 100% 100%, var(--rt-hole-width) var(--rt-hole-height);
            -webkit-mask-repeat: no-repeat;
            -webkit-mask-composite: xor;
            mask-composite: exclude;
        }
        .rt-guide-spotlight {
            position: fixed;
            border-radius: 14px;
            border: 2px solid rgba(59, 130, 246, 0.70);
            box-shadow: 0 10px 24px rgba(2, 6, 23, 0.18);
            z-index: 1090;
            display: none;
            pointer-events: none;
            transition: left 160ms ease, top 160ms ease, width 160ms ease, height 160ms ease;
        }
        .rt-guide-tooltip {
            position: fixed;
            z-index: 1095;
            width: min(280px, calc(100vw - 24px));
            background: rgba(255, 255, 255, 0.98);
            border: 1px solid rgba(15, 23, 42, 0.12);
            border-radius: 16px;
            box-shadow: 0 18px 40px rgba(2, 6, 23, 0.18);
            padding: 12px 12px;
            display: none;
        }
        .rt-guide-tooltip-title {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            font-weight: 700;
            font-size: 0.95rem;
            color: rgba(15, 23, 42, 0.92);
        }
        .rt-guide-tooltip-step {
            font-weight: 600;
            font-size: 0.8rem;
            color: rgba(15, 23, 42, 0.70);
        }
        .rt-guide-tooltip-body {
            margin-top: 8px;
            color: rgba(15, 23, 42, 0.88);
            font-size: 0.92rem;
            line-height: 1.35;
        }
        .rt-guide-tooltip-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
            margin-top: 12px;
        }
        .rt-guide-tooltip-actions .btn { min-height: 40px; flex: 1 1 auto; max-width: 100%; }
    </style>
</head>

<body data-page="<?php echo $pagina ?? 'dashboard'; ?>" data-role="<?php echo (int)($_SESSION['id_rol'] ?? 0); ?>" data-username="<?php $u = (string)($_SESSION['username'] ?? ''); if (function_exists('act_fix_mojibake')) { $u = act_fix_mojibake($u); } echo htmlspecialchars($u, ENT_QUOTES, 'UTF-8'); ?>" class="admin-layout">
    <!-- Loading Screen -->
    <div id="loading-screen" class="loading-screen">
        <div class="loading-spinner">
            <div class="spinner-border text-primary" role="status">
                <span class="visually-hidden">Cargando...</span>
            </div>
        </div>
    </div>

    <!-- Main Wrapper -->
    <div class="admin-wrapper" id="admin-wrapper">
        
        <!-- Header -->
        <header class="admin-header">
            <nav class="navbar navbar-expand-lg navbar-light bg-white border-bottom">
                <div class="container-fluid">
                    <button class="btn btn-outline-secondary me-2 d-lg-none" type="button" data-sidebar-toggle aria-label="Abrir menú">
                        <i class="bi bi-list"></i>
                    </button>
                    <!-- Logo -->
                    <?php $homeHref = in_array((int)($_SESSION['id_rol'] ?? 0), [4, 5], true) ? 'portal.php' : 'dashboard.php'; ?>
                    <a class="navbar-brand d-flex align-items-center" href="<?php echo $homeHref; ?>">
                        <img src="assets/images/insignia.png" alt="Logo" height="32" class="d-inline-block align-text-top me-2">
                        <h1 class="h4 mb-0 fw-bold text-primary">Actitudinales</h1>
                    </a>

                    <!-- Search Bar -->
                    <?php if (!in_array((int)($_SESSION['id_rol'] ?? 0), [4, 5], true)): ?>
                        <div class="search-container flex-grow-1 mx-4" x-data="searchComponent">
                            <div class="position-relative">
                                <input type="search" class="form-control" id="navbarSearch" placeholder="Buscar..." aria-label="Search">
                                <i class="bi bi-search position-absolute top-50 end-0 translate-middle-y me-3"></i>
                                <div class="list-group navbar-search-results" id="navbarSearchResults" role="listbox" aria-label="Resultados de búsqueda"></div>
                            </div>
                        </div>
                    <?php else: ?>
                        <div class="flex-grow-1"></div>
                    <?php endif; ?>

                    <!-- Right Side Icons -->
                    <div class="navbar-nav flex-row">
                        <!-- Theme Toggle -->
                        <div x-data="themeSwitch">
                            <button class="btn btn-outline-secondary me-2" type="button" @click="toggle()" title="Cambiar tema">
                                <i class="bi bi-sun-fill" x-show="currentTheme === 'light'"></i>
                                <i class="bi bi-moon-fill" x-show="currentTheme === 'dark'"></i>
                            </button>
                        </div>

                        <?php if ($showNotifBell): ?>
                            <a class="btn btn-outline-secondary me-2 position-relative" href="notificaciones.php" title="Notificaciones">
                                <i class="bi bi-bell"></i>
                                <?php if ($notifCount > 0): ?>
                                    <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger">
                                        <?php echo (int)$notifCount; ?>
                                    </span>
                                <?php endif; ?>
                            </a>
                        <?php endif; ?>

                        <!-- User Menu -->
                        <div class="dropdown">
                            <button class="btn btn-outline-secondary d-flex align-items-center" id="profileDropdownToggle" type="button" aria-expanded="false">
                                <img src="<?php echo isset($_SESSION['imagen_perfil']) ? 'assets/images/user/' . $_SESSION['imagen_perfil'] : 'assets/images/user/user_1.png'; ?>" 
                                     alt="User Avatar" width="24" height="24" class="rounded-circle me-2 profile-avatar">
                                <span class="d-none d-md-inline profile-name"><?php echo htmlspecialchars($profileDisplayName, ENT_QUOTES, 'UTF-8'); ?></span>
                                <i class="bi bi-chevron-down ms-1"></i>
                            </button>
                            <ul class="dropdown-menu dropdown-menu-end" id="profileDropdownMenu">
                                <?php if (!in_array((int)($_SESSION['id_rol'] ?? 0), [4, 5], true)): ?>
                                    <li><a class="dropdown-item" href="javascript:void(0)" onclick="abrirModalPerfil()"><i class="bi bi-person me-2"></i>Ver Perfil</a></li>
                                <?php endif; ?>
                                <?php if (in_array((int)($_SESSION['id_rol'] ?? 0), [1, 2], true)): ?>
                                    <li><a class="dropdown-item" href="configuracion.php"><i class="bi bi-gear me-2"></i>Configuración</a></li>
                                <?php endif; ?>
                                <?php
                                    $rolesDisponibles = $_SESSION['roles_disponibles'] ?? null;
                                    $rolesDisponibles = is_array($rolesDisponibles) ? array_values(array_unique(array_map('intval', $rolesDisponibles))) : [];
                                    $rolesDisponibles = array_values(array_filter($rolesDisponibles, static function ($v) { return $v > 0; }));
                                    sort($rolesDisponibles);
                                    $currentRole = (int)($_SESSION['id_rol'] ?? 0);
                                    $return = basename((string)($_SERVER['PHP_SELF'] ?? 'dashboard.php'));
                                    $qs = (string)($_SERVER['QUERY_STRING'] ?? '');
                                    if ($qs !== '') $return .= '?' . $qs;
                                ?>
                                <?php if (count($rolesDisponibles) > 1): ?>
                                    <li><hr class="dropdown-divider"></li>
                                    <li class="dropdown-header">Cambiar perfil</li>
                                    <?php foreach ($rolesDisponibles as $rid): ?>
                                        <?php if ((int)$rid === $currentRole) continue; ?>
                                        <li>
                                            <form method="POST" action="cambiar_rol.php" class="px-2 py-1">
                                                <input type="hidden" name="rol_id" value="<?php echo (int)$rid; ?>">
                                                <input type="hidden" name="return" value="<?php echo htmlspecialchars($return, ENT_QUOTES, 'UTF-8'); ?>">
                                                <button type="submit" class="dropdown-item">
                                                    <i class="bi bi-arrow-repeat me-2"></i><?php echo htmlspecialchars(actGetRoleLabel((int)$rid), ENT_QUOTES, 'UTF-8'); ?>
                                                </button>
                                            </form>
                                        </li>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                                <li><hr class="dropdown-divider"></li>
                                <li><a class="dropdown-item" href="logout.php"><i class="bi bi-box-arrow-right me-2"></i>Cerrar sesión</a></li>
                            </ul>
                        </div>
                    </div>
                </div>
            </nav>
        </header>
