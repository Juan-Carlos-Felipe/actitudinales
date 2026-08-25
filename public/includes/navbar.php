<?php
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

$rolSidebar = (int)($_SESSION['id_rol'] ?? 0);
if ($rolSidebar === 0 && isset($_SESSION['user_id'])) {
    try {
        if (!function_exists('getDatabaseConnection')) {
            $dbPath = __DIR__ . '/../../config/database.php';
            if (is_file($dbPath)) require_once $dbPath;
        }
        if (function_exists('getDatabaseConnection')) {
            $pdoSidebar = getDatabaseConnection();
            $stmtRol = $pdoSidebar->prepare("SELECT id_rol FROM usuarios WHERE id_usuario = :id LIMIT 1");
            $stmtRol->execute([':id' => (int)$_SESSION['user_id']]);
            $rolSidebar = (int)($stmtRol->fetchColumn() ?: 0);
            if ($rolSidebar > 0) $_SESSION['id_rol'] = $rolSidebar;
        }
    } catch (Throwable $e) {
    }
}

$isAdminSidebar = in_array($rolSidebar, [1, 2], true);
$isDocenteSidebar = $rolSidebar === 3;
$isEstudianteSidebar = $rolSidebar === 4;
$isApoderadoSidebar = $rolSidebar === 5;
$currentPage = basename($_SERVER['PHP_SELF']);
$currentVista = isset($_GET['vista']) ? (string)$_GET['vista'] : '';
$isPortal = $currentPage === 'portal.php';
$homeHrefSidebar = ($isEstudianteSidebar || $isApoderadoSidebar) ? 'portal.php' : 'dashboard.php';
?>
<aside class="admin-sidebar" id="admin-sidebar">
    <style>
        .submenu-toggle {
            background: transparent;
            border: 0;
            padding: 0.25rem;
            margin-right: 0.5rem;
            color: rgba(15, 23, 42, 0.55);
            line-height: 1;
        }
        .submenu-toggle:hover { color: rgba(15, 23, 42, 0.85); }
        .submenu-toggle i {
            display: inline-block;
            transition: transform 160ms ease;
        }
        .submenu-toggle[aria-expanded="true"] i { transform: rotate(180deg); }
        .submenu-collapse {
            overflow: hidden;
            max-height: 0;
            opacity: 0;
            transition: max-height 240ms ease, opacity 200ms ease;
            will-change: max-height, opacity;
        }
        .submenu-collapse.show { opacity: 1; }
    </style>
    <div class="sidebar-header d-lg-none">
        <a class="sidebar-brand" href="<?php echo $homeHrefSidebar; ?>">
            <img src="assets/images/insignia.png" alt="Logo" width="28" height="28" style="object-fit: contain;">
            <span>Actitudinales</span>
        </a>
        <button class="btn btn-outline-secondary sidebar-close" type="button" data-sidebar-close aria-label="Cerrar menú">
            <i class="bi bi-x-lg"></i>
        </button>
    </div>
    <div class="sidebar-content">
        <nav class="sidebar-nav">
            <ul class="nav flex-column">
                <?php if ($isEstudianteSidebar): ?>
                    <li class="nav-item mt-3">
                        <small class="text-muted px-3 text-uppercase fw-bold">Mi plataforma</small>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?php echo $isPortal && $currentVista === '' ? 'active' : ''; ?>" href="portal.php">
                            <i class="bi bi-house"></i>
                            <span>Inicio</span>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?php echo $isPortal && $currentVista === 'evaluaciones' ? 'active' : ''; ?>" href="portal.php?vista=evaluaciones">
                            <i class="bi bi-card-checklist"></i>
                            <span>Mis evaluaciones</span>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?php echo $isPortal && $currentVista === 'evolucion' ? 'active' : ''; ?>" href="portal.php?vista=evolucion">
                            <i class="bi bi-graph-up"></i>
                            <span>Mi evolución</span>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?php echo $isPortal && $currentVista === 'observaciones' ? 'active' : ''; ?>" href="portal.php?vista=observaciones">
                            <i class="bi bi-chat-left-text"></i>
                            <span>Observaciones</span>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?php echo $isPortal && $currentVista === 'perfil' ? 'active' : ''; ?>" href="portal.php?vista=perfil">
                            <i class="bi bi-person"></i>
                            <span>Mi perfil</span>
                        </a>
                    </li>
                <?php elseif ($isApoderadoSidebar): ?>
                    <li class="nav-item mt-3">
                        <small class="text-muted px-3 text-uppercase fw-bold">Mi plataforma</small>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?php echo $isPortal && $currentVista === '' ? 'active' : ''; ?>" href="portal.php">
                            <i class="bi bi-house"></i>
                            <span>Inicio</span>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?php echo $isPortal && $currentVista === 'estudiantes' ? 'active' : ''; ?>" href="portal.php?vista=estudiantes">
                            <i class="bi bi-people"></i>
                            <span>Mis estudiantes</span>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?php echo $isPortal && $currentVista === 'evaluaciones' ? 'active' : ''; ?>" href="portal.php?vista=evaluaciones">
                            <i class="bi bi-card-checklist"></i>
                            <span>Evaluaciones</span>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?php echo $isPortal && $currentVista === 'evolucion' ? 'active' : ''; ?>" href="portal.php?vista=evolucion">
                            <i class="bi bi-graph-up"></i>
                            <span>Evolución</span>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?php echo $isPortal && $currentVista === 'observaciones' ? 'active' : ''; ?>" href="portal.php?vista=observaciones">
                            <i class="bi bi-chat-left-text"></i>
                            <span>Observaciones</span>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?php echo $isPortal && $currentVista === 'perfil' ? 'active' : ''; ?>" href="portal.php?vista=perfil">
                            <i class="bi bi-person"></i>
                            <span>Perfil</span>
                        </a>
                    </li>
                <?php else: ?>
                    <li class="nav-item mt-3">
                        <small class="text-muted px-3 text-uppercase fw-bold">Sistema Actitudinal</small>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?php echo ($currentPage == 'dashboard.php') ? 'active' : ''; ?>" href="dashboard.php" data-guide="nav-dashboard">
                            <i class="bi bi-speedometer2"></i>
                            <span>Panel principal</span>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?php echo ($currentPage == 'tbl_notas.php') ? 'active' : ''; ?>" href="tbl_notas.php" data-guide="nav-registro-actitudinal">
                            <i class="bi bi-pencil-square"></i>
                            <span>Registro actitudinal</span>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?php echo ($currentPage == 'informes.php') ? 'active' : ''; ?>" href="informes.php" data-guide="nav-informes">
                            <i class="bi bi-file-earmark-text"></i>
                            <span>Informes</span>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?php echo ($currentPage == 'reportes_actitudinales.php') ? 'active' : ''; ?>" href="reportes_actitudinales.php" data-guide="nav-reportes-actitudinales">
                            <i class="bi bi-graph-up-arrow"></i>
                            <span>Reportes Actitudinales</span>
                        </a>
                    </li>
                    <li class="nav-item">
                        <?php if ($isAdminSidebar || $isDocenteSidebar): ?>
                        <a class="nav-link <?php echo ($currentPage == 'crear_estudiante.php') ? 'active' : ''; ?>" href="crear_estudiante.php">
                            <i class="bi bi-people"></i>
                            <span>Estudiantes</span>
                        </a>
                        <?php endif; ?>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?php echo ($currentPage == 'notificaciones.php') ? 'active' : ''; ?>" href="notificaciones.php">
                            <i class="bi bi-envelope"></i>
                            <span>Notificaciones</span>
                        </a>
                    </li>
                <?php endif; ?>
                <?php if ($isAdminSidebar): ?>
                <li class="nav-item mt-3">
                    <small class="text-muted px-3 text-uppercase fw-bold">Acceso Configuración</small>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?php echo (basename($_SERVER['PHP_SELF']) == 'asistente_configuracion_academica.php') ? 'active' : ''; ?>" href="asistente_configuracion_academica.php" data-guide="nav-asistente-config">
                        <i class="bi bi-magic"></i>
                        <span>Asistente Configuración</span>
                    </a>
                </li>
                <?php
                    $panelGroupPages = ['panel_control_admin.php', 'diagnostico_sistema.php', 'configuracion.php', 'crear_profesor.php'];
                    $panelGroupActive = in_array($currentPage, $panelGroupPages, true);
                ?>
                <li class="nav-item">
                    <div class="d-flex align-items-center">
                        <a class="nav-link flex-grow-1 <?php echo $panelGroupActive ? 'active' : ''; ?>" href="panel_control_admin.php">
                            <i class="bi bi-speedometer2"></i>
                            <span>Panel de Control</span>
                        </a>
                        <button class="submenu-toggle" type="button" data-submenu-target="submenuPanelControl" aria-controls="submenuPanelControl" aria-expanded="<?php echo $panelGroupActive ? 'true' : 'false'; ?>" aria-label="Alternar submenú">
                            <i class="bi bi-chevron-down"></i>
                        </button>
                    </div>
                    <div class="submenu-collapse <?php echo $panelGroupActive ? 'show' : ''; ?>" id="submenuPanelControl">
                        <ul class="nav flex-column ms-4 mt-1">
                            <li class="nav-item">
                                <a class="nav-link py-1 <?php echo ($currentPage == 'diagnostico_sistema.php') ? 'active' : ''; ?>" href="diagnostico_sistema.php" data-guide="nav-diagnostico">
                                    <i class="bi bi-bug"></i>
                                    <span>Diagnóstico Automático</span>
                                </a>
                            </li>
                            <li class="nav-item">
                                <a class="nav-link py-1 <?php echo ($currentPage == 'configuracion.php') ? 'active' : ''; ?>" href="configuracion.php" data-guide="nav-configuracion">
                                    <i class="bi bi-sliders"></i>
                                    <span>Parámetros del sistema</span>
                                </a>
                            </li>
                            <li class="nav-item">
                                <a class="nav-link py-1 <?php echo ($currentPage == 'crear_profesor.php') ? 'active' : ''; ?>" href="crear_profesor.php">
                                    <i class="bi bi-person-badge"></i>
                                    <span>Usuarios</span>
                                </a>
                            </li>
                        </ul>
                    </div>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?php echo (basename($_SERVER['PHP_SELF']) == 'crear_indicador.php') ? 'active' : ''; ?>" href="crear_indicador.php">
                        <i class="bi bi-clipboard-data"></i>
                        <span>Indicadores</span>
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?php echo (basename($_SERVER['PHP_SELF']) == 'carga_masiva.php') ? 'active' : ''; ?>" href="carga_masiva.php">
                        <i class="bi bi-upload"></i>
                        <span>Carga Masiva</span>
                    </a>
                </li>
                <?php endif; ?>
            </ul>
        </nav>
    </div>
    <script>
        (function () {
            const toggleBtn = document.querySelector('button.submenu-toggle[data-submenu-target="submenuPanelControl"]');
            const panel = document.getElementById('submenuPanelControl');
            if (!toggleBtn || !panel) return;
            const setExpandedStyles = (expanded) => {
                if (expanded) {
                    panel.style.maxHeight = panel.scrollHeight + 'px';
                    panel.style.opacity = '1';
                    return;
                }
                panel.style.maxHeight = '0px';
                panel.style.opacity = '0';
            };
            const syncExpanded = () => {
                const expanded = panel.classList.contains('show');
                toggleBtn.setAttribute('aria-expanded', expanded ? 'true' : 'false');
                setExpandedStyles(expanded);
            };
            syncExpanded();
            toggleBtn.addEventListener('click', function (e) {
                e.preventDefault();
                panel.classList.toggle('show');
                syncExpanded();
            });
            window.addEventListener('resize', function () {
                const expanded = panel.classList.contains('show');
                if (expanded) panel.style.maxHeight = panel.scrollHeight + 'px';
            });
        })();
    </script>
</aside>

<!-- Floating Hamburger Menu -->
<button class="hamburger-menu" type="button" data-sidebar-toggle aria-label="Toggle sidebar">
    <i class="bi bi-list"></i>
</button>
