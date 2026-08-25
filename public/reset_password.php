<?php
session_start();
require_once '../config/database.php';

$token = $_GET['token'] ?? '';
$tokenHash = $token !== '' ? ('sha256:' . hash('sha256', $token)) : '';
$error = null;
$success = null;
$valid_token = false;

if (empty($token)) {
    header("Location: index.php");
    exit;
}

try {
    $conexion = getDatabaseConnection();
    $userId = 0;

    try {
        ensurePasswordResetTokensSchema($conexion);
        $stmt = $conexion->prepare("
            SELECT user_id
            FROM password_reset_tokens
            WHERE token = :token_hash
              AND used_at IS NULL
              AND expires_at > NOW()
            LIMIT 1
        ");
        $stmt->execute([':token_hash' => $tokenHash]);
        $userId = (int)($stmt->fetchColumn() ?: 0);
    } catch (Throwable $e) {
    }

    if ($userId <= 0) {
        $stmt = $conexion->prepare("
            SELECT id_usuario
            FROM usuarios
            WHERE (reset_token = :token OR reset_token = :token_hash)
              AND reset_token_expiry > NOW()
            LIMIT 1
        ");
        $stmt->execute([':token' => $token, ':token_hash' => $tokenHash]);
        $userId = (int)($stmt->fetchColumn() ?: 0);
    }

    if ($userId <= 0) {
        $error = "El enlace ha expirado o no es válido.";
    } else {
        $valid_token = true;
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && $valid_token) {
        $password = $_POST['password'] ?? '';
        $confirm_password = $_POST['confirm_password'] ?? '';
        
        if ($password !== $confirm_password) {
            $error = "Las contraseñas no coinciden.";
        } elseif (strlen($password) < 6) {
            $error = "La contraseña debe tener al menos 6 caracteres.";
        } else {
            $password_hash = password_hash($password, PASSWORD_DEFAULT);
            $updateStmt = $conexion->prepare("
                UPDATE usuarios
                SET password = :password,
                    reset_token = NULL,
                    reset_token_expiry = NULL,
                    cambio_password = 0
                WHERE id_usuario = :id
            ");
            
            if ($updateStmt->execute([':password' => $password_hash, ':id' => $userId])) {
                try {
                    if (dbTableExists($conexion, 'password_reset_tokens')) {
                        $conexion->prepare("UPDATE password_reset_tokens SET used_at = NOW() WHERE token = :token_hash AND used_at IS NULL")
                            ->execute([':token_hash' => $tokenHash]);
                    }
                } catch (Throwable $e) {
                }
                $success = "Tu contraseña ha sido actualizada correctamente.";
            } else {
                $error = "Error al actualizar la contraseña.";
            }
        }
    }
} catch (PDOException $e) {
    $reqId = (string)($GLOBALS['ACT_REQ_ID'] ?? '');
    error_log("Error en reset_password" . ($reqId !== '' ? " [req:$reqId]" : "") . ": " . $e->getMessage());
    $error = "Ocurrió un error en el sistema. Por favor intente más tarde." . ($reqId !== '' ? " (ID: {$reqId})" : "");
}
?>
<!DOCTYPE html>
<html lang="es" data-bs-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="Sistema de Evaluación Actitudinal - Liceo T3">
    <title>Restablecer Contraseña - Sistema Actitudinal</title>
    <link rel="icon" type="image/png" href="assets/images/favicon.png?v=<?php echo time(); ?>">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <meta name="theme-color" content="#6366f1">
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
        <section class="act-card" aria-label="Restablecer contraseña">
            <div class="act-brand">
                <img src="assets/images/insignia.png" alt="Logo institucional" class="act-logo">
                <h1 class="act-title">Restablecer contraseña</h1>
                <p class="act-subtitle">Ingresa tu nueva contraseña para recuperar el acceso</p>
            </div>

            <?php if (isset($error) && $error): ?>
                <div class="act-alert error" role="alert"><?php echo htmlspecialchars($error); ?></div>
            <?php endif; ?>

            <?php if (isset($success) && $success): ?>
                <div class="act-alert success" role="alert"><?php echo htmlspecialchars($success); ?></div>
                <div style="text-align:center; margin-top: 12px;">
                    <a href="index.php" class="act-link">Volver al inicio de sesión</a>
                </div>
            <?php elseif ($valid_token): ?>
                <form method="POST" class="act-form" id="resetForm">
                    <div class="act-field">
                        <label for="password">Nueva contraseña</label>
                        <input type="password" class="act-input" id="password" name="password" placeholder="Mínimo 6 caracteres" required>
                    </div>
                    <div class="act-field">
                        <label for="confirm_password">Confirmar contraseña</label>
                        <input type="password" class="act-input" id="confirm_password" name="confirm_password" placeholder="Repite la contraseña" required>
                    </div>
                    <button type="submit" class="act-btn" id="submitBtn">
                        <span class="act-btn-inner">
                            <span class="act-spinner" aria-hidden="true"></span>
                            <span class="act-btn-text">Actualizar contraseña</span>
                        </span>
                    </button>
                    <div style="text-align:center; margin-top: 2px;">
                        <a href="index.php" class="act-link">Volver al inicio de sesión</a>
                    </div>
                </form>
            <?php else: ?>
                <div style="text-align:center; margin-top: 12px;">
                    <a href="recuperar_password.php" class="act-link">Solicitar un nuevo enlace</a>
                </div>
            <?php endif; ?>

            <div class="act-footer">
                <div><span class="fw-semibold">© <?php echo date('Y'); ?> Sistema Actitudinal</span></div>
                <div>Desarrollado por <span class="fw-semibold">Sistema y Plataformas Digitales SpA</span></div>
            </div>
        </section>
    </main>

    <script>
        (function () {
            var form = document.getElementById('resetForm');
            var btn = document.getElementById('submitBtn');
            var shell = document.querySelector('.act-shell');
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
