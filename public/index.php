<?php
$_remember_cookie_name = 'actitudinales_remember';
$_remember_days = 30;
$_remember_lifetime = 60 * 60 * 24 * $_remember_days;

$_remember_requested = ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['remember']) && $_POST['remember'] === '1');
$_remember_active = $_remember_requested || (isset($_COOKIE[$_remember_cookie_name]) && $_COOKIE[$_remember_cookie_name] === '1');

session_set_cookie_params([
    'lifetime' => $_remember_active ? $_remember_lifetime : 0,
    'path' => '/',
    'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    'httponly' => true,
    'samesite' => 'Lax',
]);

session_start();

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Cache-Control: post-check=0, pre-check=0', false);
header('Pragma: no-cache');
header('Expires: 0');

// Verifica si el usuario ya está logueado
if (isset($_SESSION['user_id'])) {
    header("Location: dashboard.php");
    exit;
}

require_once '../config/database.php';

$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $login = trim((string)($_POST['email'] ?? ''));
    $emailNorm = strtolower($login);
    $password = $_POST['password'] ?? '';

    try {
        $conexion = getDatabaseConnection();
        ensureUsuarioRolesSchema($conexion);
        
        // Preparar la consulta SQL
        $rut_norm = strtoupper((string)preg_replace('/[^0-9kK]/', '', $login));
        $hasProfesores = dbTableExists($conexion, 'profesores');
        $hasAlumnos = dbTableExists($conexion, 'alumnos');
        $hasApoderados = dbTableExists($conexion, 'apoderados');
        $hasUsuariosIdAlumno = dbColumnExists($conexion, 'usuarios', 'id_alumno');
        $hasUsuariosRutLimpio = dbColumnExists($conexion, 'usuarios', 'rut_limpio');
        $hasUsuariosEstado = dbColumnExists($conexion, 'usuarios', 'estado');

        $joins = [];
        $where = [];
        $where[] = "LOWER(u.email) = :email";
        if ($hasUsuariosRutLimpio) {
            $where[] = "(u.rut_limpio IS NOT NULL AND u.rut_limpio <> '' AND UPPER(u.rut_limpio) = :rut_norm)";
        }

        if ($hasProfesores) {
            $joins[] = "LEFT JOIN profesores p ON p.id_usuario = u.id_usuario";
            $where[] = "(
                p.rut IS NOT NULL
                AND p.rut <> ''
                AND REPLACE(REPLACE(UPPER(p.rut), '.', ''), '-', '') = :rut_norm
            )";
        }

        if ($hasAlumnos) {
            $alJoin = "a.id_usuario = u.id_usuario";
            if ($hasUsuariosIdAlumno) {
                $alJoin .= " OR (u.id_alumno IS NOT NULL AND a.id_alumno = u.id_alumno)";
            }
            $joins[] = "LEFT JOIN alumnos a ON (" . $alJoin . ")";
            $where[] = "(
                a.rut IS NOT NULL
                AND a.rut <> ''
                AND REPLACE(REPLACE(UPPER(a.rut), '.', ''), '-', '') = :rut_norm
            )";
        }

        if ($hasApoderados) {
            $joins[] = "LEFT JOIN apoderados ap ON ap.id_usuario = u.id_usuario";
            $where[] = "(
                ap.rut IS NOT NULL
                AND ap.rut <> ''
                AND REPLACE(REPLACE(UPPER(ap.rut), '.', ''), '-', '') = :rut_norm
            )";
        }

        $query = "
            SELECT u.*
            FROM usuarios u
            " . implode("\n", $joins) . "
            WHERE " . implode("\n               OR ", $where) . "
            LIMIT 1
        ";
        $stmt = $conexion->prepare($query);
        $stmt->execute([
            ':email' => $emailNorm,
            ':rut_norm' => $rut_norm,
        ]);
        
        if ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            if ($hasUsuariosEstado && (int)($row['estado'] ?? 1) !== 1) {
                $error = "Cuenta inactiva";
            } else {
            $password_limpio = preg_replace('/[^0-9kK]/', '', $password);
            $password_limpio = strtoupper((string)$password_limpio);
            $isEstudianteOApoderado = in_array((int)($row['id_rol'] ?? 0), [4, 5], true);

            $okPassword = password_verify($password, (string)($row['password'] ?? ''));
            if (!$okPassword && (int)($row['cambio_password'] ?? 0) === 1) {
                $okPassword = password_verify($password_limpio, (string)($row['password'] ?? ''));
            }
            if (!$okPassword && $isEstudianteOApoderado) {
                $okPassword = password_verify($password_limpio, (string)($row['password'] ?? ''));
            }
            if (
                !$okPassword
                && $isEstudianteOApoderado
                && $rut_norm !== ''
                && $password_limpio !== ''
                && $password_limpio === $rut_norm
            ) {
                $rutUsuario = '';
                $idUsuario = (int)($row['id_usuario'] ?? 0);

                if ((int)($row['id_rol'] ?? 0) === 4 && $hasAlumnos && $idUsuario > 0) {
                    $where = ["id_usuario = :id_usuario"];
                    $params = [':id_usuario' => $idUsuario];
                    if ($hasUsuariosIdAlumno) {
                        $idAlumno = (int)($row['id_alumno'] ?? 0);
                        if ($idAlumno > 0) {
                            $where[] = "id_alumno = :id_alumno";
                            $params[':id_alumno'] = $idAlumno;
                        }
                    }
                    $stmtRut = $conexion->prepare("SELECT rut FROM alumnos WHERE (" . implode(' OR ', $where) . ") LIMIT 1");
                    $stmtRut->execute($params);
                    $rutUsuario = (string)($stmtRut->fetchColumn() ?: '');
                } elseif ((int)($row['id_rol'] ?? 0) === 5 && $hasApoderados && $idUsuario > 0) {
                    $stmtRut = $conexion->prepare("SELECT rut FROM apoderados WHERE id_usuario = :id_usuario LIMIT 1");
                    $stmtRut->execute([':id_usuario' => $idUsuario]);
                    $rutUsuario = (string)($stmtRut->fetchColumn() ?: '');
                }

                $rutUsuarioClean = strtoupper((string)preg_replace('/[^0-9kK]/', '', $rutUsuario));
                if ($rutUsuarioClean !== '') {
                    $num = substr($rutUsuarioClean, 0, -1);
                    $num = preg_replace('/[^0-9]/', '', (string)$num) ?? '';
                    $ult4 = $num !== '' ? (substr($num, -4) ?: $num) : '';
                    $expectedDefault = ((int)($row['id_rol'] ?? 0) === 4 ? 'Est@' : 'Apo@') . $ult4;

                    if ($ult4 !== '' && password_verify($expectedDefault, (string)($row['password'] ?? ''))) {
                        $newHash = password_hash($rutUsuarioClean, PASSWORD_DEFAULT);
                        $upd = $conexion->prepare("UPDATE usuarios SET password = :p WHERE id_usuario = :id LIMIT 1");
                        $upd->execute([':p' => $newHash, ':id' => $idUsuario]);
                        $row['password'] = $newHash;
                        $okPassword = true;
                    }
                }
            }

            if ($okPassword) {
                
                if ($_remember_requested) {
                    setcookie($_remember_cookie_name, '1', [
                        'expires' => time() + $_remember_lifetime,
                        'path' => '/',
                        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
                        'httponly' => true,
                        'samesite' => 'Lax',
                    ]);
                } else {
                    setcookie($_remember_cookie_name, '0', [
                        'expires' => time() - 3600,
                        'path' => '/',
                        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
                        'httponly' => true,
                        'samesite' => 'Lax',
                    ]);
                }

                $userId = (int)($row['id_usuario'] ?? 0);
                $_SESSION['user_id'] = $userId;
                $_SESSION['username'] = $row['username'];
                $_SESSION['imagen_perfil'] = $row['imagen_perfil'] ?? 'user_1.png';
                $roles = actGetUserRoleIds($conexion, $userId);
                if (empty($roles)) {
                    $rid = (int)($row['id_rol'] ?? 0);
                    if ($rid > 0) $roles = [$rid];
                }
                $_SESSION['roles_disponibles'] = $roles;
                if (count($roles) === 1) {
                    $_SESSION['rol_activo'] = (int)$roles[0];
                    $_SESSION['id_rol'] = (int)$roles[0];
                    $_SESSION['rol'] = (int)$roles[0];
                } else {
                    unset($_SESSION['rol_activo']);
                    $_SESSION['id_rol'] = (int)($row['id_rol'] ?? (int)($roles[0] ?? 0));
                    $_SESSION['rol'] = $_SESSION['id_rol'];
                }
                
                // Verificar si necesita cambiar la contraseña
                if ($row['cambio_password'] == 1) {
                    $_SESSION['cambio_password_requerido'] = true;
                    header("Location: cambiar_password.php");
                    exit;
                }
                
                // Redirigir siempre a dashboard.php
                header("Location: dashboard.php");
                exit;
            } else {
                $error = "Credenciales incorrectas";
            }
            }
        } else {
            $error = "Usuario no existe";
        }
    } catch (PDOException $e) {
        $reqId = (string)($GLOBALS['ACT_REQ_ID'] ?? '');
        error_log("Error en login" . ($reqId !== '' ? " [req:$reqId]" : "") . ": " . $e->getMessage());
        $error = "Ocurrió un error en el sistema. Por favor intente más tarde." . ($reqId !== '' ? " (ID: {$reqId})" : "");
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
    <title>Iniciar Sesión - Sistema Actitudinal</title>
    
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

        .act-kicker {
            margin: 2px 0 0;
            font-size: 12px;
            color: rgba(100, 116, 139, 0.88);
            animation: act-fade-up 420ms cubic-bezier(0.2, 0.9, 0.2, 1) 230ms both;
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

        .act-password {
            position: relative;
        }

        .act-password .act-input {
            padding-right: 44px;
        }

        .act-toggle {
            position: absolute;
            top: 50%;
            right: 10px;
            transform: translateY(-50%);
            width: 34px;
            height: 34px;
            border-radius: 12px;
            border: 1px solid rgba(15, 23, 42, 0.10);
            background: rgba(255, 255, 255, 0.92);
            display: grid;
            place-items: center;
            cursor: pointer;
            transition: background 160ms ease, transform 160ms ease;
        }

        .act-toggle svg {
            width: 18px;
            height: 18px;
            opacity: 0.78;
        }

        .act-toggle:hover {
            background: rgba(248, 250, 252, 0.98);
            transform: translateY(-50%) scale(1.02);
        }

        .act-toggle:focus-visible {
            outline: none;
            box-shadow: 0 0 0 4px var(--act-focus);
        }

        .act-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            margin-top: 4px;
        }

        .act-remember {
            display: flex;
            align-items: center;
            gap: 8px;
            font-size: 13px;
            color: rgba(15, 23, 42, 0.72);
        }

        .act-remember input {
            width: 16px;
            height: 16px;
            accent-color: var(--act-primary);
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

        .act-error {
            border-radius: 14px;
            border: 1px solid rgba(239, 68, 68, 0.22);
            background: rgba(254, 242, 242, 0.70);
            color: rgba(127, 29, 29, 0.95);
            padding: 10px 12px;
            font-size: 13px;
            text-align: left;
        }

        .act-info {
            border-radius: 14px;
            border: 1px solid rgba(59, 130, 246, 0.22);
            background: rgba(239, 246, 255, 0.75);
            color: rgba(30, 64, 175, 0.95);
            padding: 10px 12px;
            font-size: 13px;
            text-align: left;
        }
        .act-info strong { color: rgba(30, 64, 175, 0.95); }
        .act-info code {
            background: rgba(30, 64, 175, 0.08);
            border: 1px solid rgba(30, 64, 175, 0.14);
            padding: 2px 8px;
            border-radius: 999px;
            color: rgba(30, 64, 175, 0.95);
            font-weight: 700;
        }

        .act-help-row {
            position: relative;
            display: flex;
            justify-content: flex-end;
            margin-top: 8px;
        }

        .act-help-btn {
            border: 0;
            background: transparent;
            padding: 0;
            font-size: 12px;
            font-weight: 650;
            color: rgba(15, 23, 42, 0.62);
            text-decoration: underline;
            text-underline-offset: 3px;
            cursor: pointer;
        }

        .act-help-btn:hover { color: rgba(15, 23, 42, 0.86); }
        .act-help-btn:focus-visible { outline: none; box-shadow: 0 0 0 4px var(--act-focus); border-radius: 10px; }

        .act-popover {
            position: absolute;
            top: -6px;
            left: calc(100% + 12px);
            width: 320px;
            max-width: min(320px, 92vw);
            border-radius: 14px;
            border: 1px solid rgba(15, 23, 42, 0.10);
            background: rgba(255, 255, 255, 0.98);
            box-shadow: 0 18px 44px rgba(2, 6, 23, 0.16);
            padding: 12px 12px;
            display: none;
            z-index: 3;
        }

        .act-popover.is-open { display: block; }

        .act-popover::before {
            content: "";
            position: absolute;
            top: 14px;
            left: -7px;
            width: 14px;
            height: 14px;
            transform: rotate(45deg);
            background: rgba(255, 255, 255, 0.98);
            border-left: 1px solid rgba(15, 23, 42, 0.10);
            border-bottom: 1px solid rgba(15, 23, 42, 0.10);
        }

        .act-popover-title {
            font-size: 12px;
            font-weight: 800;
            color: rgba(15, 23, 42, 0.92);
            letter-spacing: -0.01em;
            margin-bottom: 6px;
        }

        .act-popover-body {
            font-size: 12px;
            color: rgba(15, 23, 42, 0.70);
            display: grid;
            gap: 4px;
            line-height: 1.35;
        }

        .act-popover-body strong { color: rgba(15, 23, 42, 0.90); }
        .act-popover-example { margin-top: 4px; }

        @media (max-width: 720px) {
            .act-popover {
                left: 0;
                top: calc(100% + 10px);
            }
            .act-popover::before {
                top: -7px;
                left: 16px;
                border-left: 1px solid rgba(15, 23, 42, 0.10);
                border-bottom: 1px solid rgba(15, 23, 42, 0.10);
                border-right: 0;
                border-top: 0;
            }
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
                border-radius: 20px;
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
        <section class="act-card" aria-label="Acceso a la plataforma">
            <div class="act-brand">
                <img src="assets/images/insignia.png" alt="Logo institucional" class="act-logo">
                <h1 class="act-title">Plataforma Actitudinales</h1>
                <p class="act-subtitle">Acceso al sistema</p>
                <p class="act-kicker">Seguimiento actitudinal del año lectivo actual</p>
            </div>

            <?php if ($error): ?>
                <div class="act-error" role="alert"><?php echo htmlspecialchars($error); ?></div>
            <?php endif; ?>

            <form class="act-form" method="POST" action="" id="loginForm">
                <div class="act-field">
                    <label for="Email">Usuario o RUT</label>
                    <input type="text" class="act-input" id="Email" name="email" placeholder="usuario@correo.com o 12.345.678-9" autocomplete="username" required>
                    <div class="act-help-row">
                        <button type="button" class="act-help-btn" id="rutHelpBtn" aria-expanded="false" aria-controls="rutHelpPop">¿Acceso con RUT?</button>
                        <div class="act-popover" id="rutHelpPop" role="dialog" aria-label="Ayuda de acceso con RUT">
                            <div class="act-popover-title">Acceso con RUT</div>
                            <div class="act-popover-body">
                                <div><strong>Usuario:</strong> tu RUT</div>
                                <div><strong>Clave:</strong> RUT sin puntos/guion</div>
                                <div class="act-popover-example">Ej: <code>12.345.678-9</code> → <code>123456789</code></div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="act-field act-password">
                    <label for="Password">Contraseña</label>
                    <input type="password" class="act-input" id="Password" name="password" placeholder="••••••••" autocomplete="current-password" required>
                    <button type="button" class="act-toggle" id="togglePassword" aria-label="Mostrar u ocultar contraseña">
                        <svg viewBox="0 0 24 24" fill="none" aria-hidden="true">
                            <path d="M2.5 12s3.5-7 9.5-7 9.5 7 9.5 7-3.5 7-9.5 7-9.5-7-9.5-7Z" stroke="currentColor" stroke-width="1.8"/>
                            <path d="M12 15.2a3.2 3.2 0 1 0 0-6.4 3.2 3.2 0 0 0 0 6.4Z" stroke="currentColor" stroke-width="1.8"/>
                        </svg>
                    </button>
                </div>

                <div class="act-row">
                    <label class="act-remember" for="remember">
                        <input type="checkbox" id="remember" name="remember" value="1" <?php echo $_remember_active ? 'checked' : ''; ?>>
                        Recordar sesión
                    </label>
                    <a href="recuperar_password.php" class="act-link">¿Olvidaste tu contraseña?</a>
                </div>

                <button type="submit" class="act-btn" id="submitBtn">
                    <span class="act-btn-inner">
                        <span class="act-spinner" aria-hidden="true"></span>
                        <span class="act-btn-text">Iniciar sesión</span>
                    </span>
                </button>
            </form>

            <div class="act-footer">
                <div><span class="fw-semibold">© <?php echo date('Y'); ?> Sistema Actitudinal</span></div>
                <div>Desarrollado por <span class="fw-semibold">Sistema y Plataformas Digitales SpA</span></div>
            </div>
        </section>
    </main>

    <script>
        (function () {
            var form = document.getElementById('loginForm');
            var btn = document.getElementById('submitBtn');
            var loginInput = document.getElementById('Email');
            var toggle = document.getElementById('togglePassword');
            var password = document.getElementById('Password');
            var shell = document.querySelector('.act-shell');
            var rutHelpBtn = document.getElementById('rutHelpBtn');
            var rutHelpPop = document.getElementById('rutHelpPop');
            var eyeSvg = '<svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M2.5 12s3.5-7 9.5-7 9.5 7 9.5 7-3.5 7-9.5 7-9.5-7-9.5-7Z" stroke="currentColor" stroke-width="1.8"/><path d="M12 15.2a3.2 3.2 0 1 0 0-6.4 3.2 3.2 0 0 0 0 6.4Z" stroke="currentColor" stroke-width="1.8"/></svg>';
            var eyeOffSvg = '<svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M3 12s3.5-7 9-7c2.1 0 4 .7 5.6 1.7" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/><path d="M21 12s-3.5 7-9 7c-2.2 0-4.2-.7-5.9-1.8" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/><path d="M14.2 14.3A3.2 3.2 0 0 1 9.7 9.8" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/><path d="M4 4l16 16" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>';

            var formatRut = function (value) {
                var raw = String(value || '').replace(/[^0-9kK]/g, '').toUpperCase();
                if (raw.length <= 1) return raw;

                var body = raw.slice(0, -1);
                var dv = raw.slice(-1);

                var rev = body.split('').reverse();
                var withDotsRev = [];
                for (var i = 0; i < rev.length; i++) {
                    if (i > 0 && i % 3 === 0) withDotsRev.push('.');
                    withDotsRev.push(rev[i]);
                }
                var withDots = withDotsRev.reverse().join('');
                return withDots + '-' + dv;
            };

            var closeRutHelp = function () {
                if (!rutHelpBtn || !rutHelpPop) return;
                rutHelpPop.classList.remove('is-open');
                rutHelpBtn.setAttribute('aria-expanded', 'false');
            };

            if (rutHelpBtn && rutHelpPop) {
                rutHelpBtn.addEventListener('click', function (e) {
                    e.preventDefault();
                    var isOpen = rutHelpPop.classList.contains('is-open');
                    if (isOpen) {
                        closeRutHelp();
                        return;
                    }
                    rutHelpPop.classList.add('is-open');
                    rutHelpBtn.setAttribute('aria-expanded', 'true');
                });

                document.addEventListener('click', function (e) {
                    if (!rutHelpPop.classList.contains('is-open')) return;
                    var t = e && e.target ? e.target : null;
                    if (!t) return;
                    if (rutHelpBtn.contains(t) || rutHelpPop.contains(t)) return;
                    closeRutHelp();
                });

                document.addEventListener('keydown', function (e) {
                    if (!rutHelpPop.classList.contains('is-open')) return;
                    if (e.key === 'Escape') closeRutHelp();
                });
            }

            if (loginInput) {
                loginInput.addEventListener('input', function () {
                    var current = String(loginInput.value || '');
                    if (current.indexOf('@') !== -1) return;
                    if (!/^[0-9kK.\-\s]*$/.test(current)) return;
                    loginInput.value = formatRut(current);
                });
            }

            if (toggle && password) {
                toggle.addEventListener('click', function () {
                    var nextType = password.type === 'password' ? 'text' : 'password';
                    password.type = nextType;
                    toggle.setAttribute('aria-label', nextType === 'password' ? 'Mostrar contraseña' : 'Ocultar contraseña');
                    toggle.innerHTML = nextType === 'password' ? eyeSvg : eyeOffSvg;
                });
            }

            if (form && btn) {
                form.addEventListener('submit', function () {
                    btn.disabled = true;
                    btn.classList.add('is-loading');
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
