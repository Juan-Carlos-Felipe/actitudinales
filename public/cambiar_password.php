<?php
session_start();
require_once '../config/database.php';

// Verificar si el usuario está logueado y necesita cambiar la contraseña
if (!isset($_SESSION['user_id']) || !isset($_SESSION['cambio_password_requerido'])) {
    session_destroy(); // Destruir la sesión si intenta acceder sin el flag de cambio requerido
    header('Location: index.php');
    exit;
}

$error = '';
$success = '';

try {
    $conexion = getDatabaseConnection();
    
    // Verificar si aún necesita cambiar la contraseña
    $stmt = $conexion->prepare("SELECT cambio_password FROM usuarios WHERE id_usuario = :id_usuario");
    $stmt->execute([':id_usuario' => $_SESSION['user_id']]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$user || $user['cambio_password'] != 1) {
        session_destroy(); // Destruir la sesión si ya cambió la contraseña o usuario no existe
        header('Location: index.php');
        exit;
    }

    if ($_SERVER['REQUEST_METHOD'] == 'POST') {
        $nueva_password = $_POST['nueva_password'];
        $confirmar_password = $_POST['confirmar_password'];

        if ($nueva_password !== $confirmar_password) {
            throw new Exception('Las contraseñas no coinciden');
        }

        if (strlen($nueva_password) < 6) {
            throw new Exception('La contraseña debe tener al menos 6 caracteres');
        }

        $password_hash = password_hash($nueva_password, PASSWORD_DEFAULT);
        
        $updateStmt = $conexion->prepare("UPDATE usuarios SET password = :password, cambio_password = 0 WHERE id_usuario = :id_usuario");
        
        if ($updateStmt->execute([':password' => $password_hash, ':id_usuario' => $_SESSION['user_id']])) {
            // Eliminar la variable de sesión de cambio de contraseña
            unset($_SESSION['cambio_password_requerido']);
            
            // Redirigir siempre a dashboard.php
            header("Location: dashboard.php");
            exit;
        } else {
            throw new Exception("Error al actualizar la contraseña");
        }
    }

} catch (Exception $e) {
    $error = $e->getMessage();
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
    <title>Cambiar Contraseña - Sistema Actitudinal</title>
    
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
        <section class="act-card" aria-label="Cambio de contraseña">
            <div class="act-brand">
                <img src="assets/images/insignia.png" alt="Logo institucional" class="act-logo">
                <h1 class="act-title">Cambiar contraseña</h1>
                <p class="act-subtitle">Por seguridad, debes crear una nueva contraseña para continuar</p>
            </div>

            <?php if ($error): ?>
                <div class="act-alert error" role="alert"><?php echo htmlspecialchars($error); ?></div>
            <?php endif; ?>

            <form class="act-form" method="POST" action="" id="changeForm">
                <div class="act-field">
                    <label for="nueva_password">Nueva contraseña</label>
                    <input type="password" class="act-input" id="nueva_password" name="nueva_password" placeholder="Mínimo 6 caracteres" required>
                </div>

                <div class="act-field">
                    <label for="confirmar_password">Confirmar contraseña</label>
                    <input type="password" class="act-input" id="confirmar_password" name="confirmar_password" placeholder="Repite la contraseña" required>
                </div>

                <button type="submit" class="act-btn" id="submitBtn">
                    <span class="act-btn-inner">
                        <span class="act-spinner" aria-hidden="true"></span>
                        <span class="act-btn-text">Actualizar contraseña</span>
                    </span>
                </button>
            </form>

            <div class="act-footer">
                <div><span class="fw-semibold">© <?php echo date('Y'); ?> Liceo T3</span></div>
                <div>Todos los derechos reservados</div>
            </div>
        </section>
    </main>

    <script>
        (function () {
            var form = document.getElementById('changeForm');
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
