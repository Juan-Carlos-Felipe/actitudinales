    <!-- Footer -->
    <footer class="admin-footer mt-auto py-4 bg-white border-top">
        <div class="container-fluid">
            <div class="d-flex flex-column flex-md-row align-items-center justify-content-between gap-1">
                <div class="small text-muted">
                    <span class="fw-semibold text-body-emphasis">© <?php echo date('Y'); ?> Sistema Actitudinal</span>
                </div>
                <div class="small text-muted text-center text-md-end">
                    Desarrollado por <span class="fw-semibold">Sistema y Plataformas Digitales SpA</span>
                </div>
            </div>
        </div>
    </footer>

</div> <!-- Close admin-wrapper -->

<!-- Toast Container -->
<div aria-live="polite" aria-atomic="true" class="position-fixed top-0 end-0 p-3" style="z-index: 1050">
    <div id="toast-container"></div>
</div>

<div class="robot-tutor" id="robotTutor" aria-label="Asistente Actitudinales">
    <div class="robot-tutor-bubble" id="robotTutorBubble">
        <button class="btn btn-outline-secondary robot-bubble-dismiss" type="button" id="robotTutorBubbleDismiss" aria-label="Cerrar sugerencia">
            <i class="bi bi-x-lg"></i>
        </button>
        <div class="robot-bubble-title" id="robotTutorBubbleTitle">Asistente Actitudinales</div>
        <p class="robot-bubble-text" id="robotTutorBubbleText"></p>
        <div class="robot-bubble-actions" id="robotTutorBubbleActions"></div>
    </div>

    <button class="robot-tutor-fab" id="robotTutorFab" type="button" aria-label="Abrir Asistente Actitudinales">
        <svg class="robot-icon" viewBox="0 0 64 64" fill="none" aria-hidden="true">
            <defs>
                <filter id="rtGlow" x="-50%" y="-50%" width="200%" height="200%">
                    <feGaussianBlur stdDeviation="2.5" result="blur"/>
                    <feColorMatrix in="blur" type="matrix" values="
                        0 0 0 0 0.20
                        0 0 0 0 0.60
                        0 0 0 0 1.00
                        0 0 0 0.85 0" result="glow"/>
                    <feMerge>
                        <feMergeNode in="glow"/>
                        <feMergeNode in="SourceGraphic"/>
                    </feMerge>
                </filter>
            </defs>
            <path d="M20 26c0-8 5.5-14 12-14s12 6 12 14v10c0 8-5.5 14-12 14s-12-6-12-14V26z" fill="rgba(255,255,255,0.98)" stroke="rgba(15,23,42,0.10)" stroke-width="1.5"/>
            <path d="M24 28c0-6.6 3.8-11.3 8-11.3S40 21.4 40 28v8.2c0 6.6-3.8 11.3-8 11.3s-8-4.7-8-11.3V28z" fill="rgba(2,6,14,0.98)"/>
            <circle cx="29.2" cy="31.6" r="3.2" fill="rgba(96,165,250,0.98)" filter="url(#rtGlow)"/>
            <circle cx="34.8" cy="31.6" r="3.2" fill="rgba(96,165,250,0.98)" filter="url(#rtGlow)"/>
            <path d="M18.6 30.5c-1.9 0-3.4 1.5-3.4 3.4v1.8c0 1.9 1.5 3.4 3.4 3.4h1.2V30.5h-1.2z" fill="rgba(255,255,255,0.92)" stroke="rgba(15,23,42,0.08)"/>
            <path d="M45.4 30.5c1.9 0 3.4 1.5 3.4 3.4v1.8c0 1.9-1.5 3.4-3.4 3.4h-1.2V30.5h1.2z" fill="rgba(255,255,255,0.92)" stroke="rgba(15,23,42,0.08)"/>
            <path d="M24 49.5c1.6 1.5 4.2 2.8 8 2.8s6.4-1.3 8-2.8" stroke="rgba(59,130,246,0.45)" stroke-width="2" stroke-linecap="round"/>
        </svg>
    </button>

    <div class="robot-tutor-panel" id="robotTutorPanel" role="dialog" aria-modal="false" aria-label="Asistente Actitudinales">
        <div class="robot-tutor-panel-header">
            <div class="robot-tutor-panel-title">
                <div class="robot-tutor-avatar" aria-hidden="true">
                    <svg class="robot-avatar-icon" viewBox="0 0 64 64" fill="none">
                        <path d="M20 26c0-8 5.5-14 12-14s12 6 12 14v10c0 8-5.5 14-12 14s-12-6-12-14V26z" fill="rgba(255,255,255,0.98)" stroke="rgba(15,23,42,0.10)" stroke-width="1.5"/>
                        <path d="M24 28c0-6.6 3.8-11.3 8-11.3S40 21.4 40 28v8.2c0 6.6-3.8 11.3-8 11.3s-8-4.7-8-11.3V28z" fill="rgba(2,6,14,0.98)"/>
                        <circle cx="29.2" cy="31.6" r="3.2" fill="rgba(96,165,250,0.98)"/>
                        <circle cx="34.8" cy="31.6" r="3.2" fill="rgba(96,165,250,0.98)"/>
                        <path d="M18.6 30.5c-1.9 0-3.4 1.5-3.4 3.4v1.8c0 1.9 1.5 3.4 3.4 3.4h1.2V30.5h-1.2z" fill="rgba(255,255,255,0.92)" stroke="rgba(15,23,42,0.08)"/>
                        <path d="M45.4 30.5c1.9 0 3.4 1.5 3.4 3.4v1.8c0 1.9-1.5 3.4-3.4 3.4h-1.2V30.5h1.2z" fill="rgba(255,255,255,0.92)" stroke="rgba(15,23,42,0.08)"/>
                        <path d="M24 49.5c1.6 1.5 4.2 2.8 8 2.8s6.4-1.3 8-2.8" stroke="rgba(59,130,246,0.45)" stroke-width="2" stroke-linecap="round"/>
                    </svg>
                </div>
                <div class="robot-tutor-panel-heading">
                    <strong>Asistente Actitudinales</strong>
                    <div class="robot-tutor-panel-meta">
                        <span id="robotTutorContextLabel"></span>
                        <span class="robot-status online" id="robotTutorStatus">● En línea</span>
                    </div>
                </div>
            </div>
            <div class="robot-tutor-panel-controls">
                <button class="btn btn-outline-secondary" type="button" id="robotTutorSoundBtn" aria-label="Sonido">
                    <i class="bi bi-volume-up"></i>
                </button>
                <button class="btn btn-outline-secondary" type="button" id="robotTutorCloseBtn" aria-label="Cerrar">
                    <i class="bi bi-x-lg"></i>
                </button>
            </div>
        </div>

        <div class="robot-tutor-messages" id="robotTutorMessages"></div>

        <div class="robot-tutor-quick" id="robotTutorQuick">
            <button class="btn btn-outline-primary" type="button" data-rt-quick="howto">¿Cómo usar esta sección?</button>
            <button class="btn btn-outline-primary" type="button" data-rt-quick="guide">Guíame paso a paso</button>
            <button class="btn btn-outline-secondary" type="button" data-rt-quick="faq">Preguntas frecuentes</button>
        </div>

        <form class="robot-tutor-input" id="robotTutorForm">
            <div class="input-group">
                <input class="form-control" id="robotTutorInput" type="text" autocomplete="off" placeholder="Escribe tu pregunta…">
                <button class="btn btn-outline-secondary" type="button" id="robotTutorVoiceBtn" aria-label="Hablar por voz">
                    <i class="bi bi-mic"></i>
                </button>
                <button class="btn btn-primary" type="submit" aria-label="Enviar">
                    <i class="bi bi-send"></i>
                </button>
            </div>
        </form>
    </div>
</div>

<?php
$robotServerConfig = [
    'robot_activo' => 1,
    'robot_bienvenida' => null,
    'robot_tips_docente' => 1,
    'robot_sugerencias' => 1,
];
try {
    require_once __DIR__ . '/../../config/database.php';
    $pdo = getDatabaseConnection();
    ensureSystemSettingsSchema($pdo);
    $row = $pdo->query("SELECT robot_activo, robot_bienvenida, robot_tips_docente, robot_sugerencias FROM configuracion_sistema WHERE id = 1 LIMIT 1")->fetch(PDO::FETCH_ASSOC);
    if (is_array($row)) {
        $robotServerConfig['robot_activo'] = (int)($row['robot_activo'] ?? 1);
        $robotServerConfig['robot_bienvenida'] = $row['robot_bienvenida'] ?? null;
        $robotServerConfig['robot_tips_docente'] = (int)($row['robot_tips_docente'] ?? 1);
        $robotServerConfig['robot_sugerencias'] = (int)($row['robot_sugerencias'] ?? 1);
    }
} catch (Throwable $e) {
}
?>
<script>
    window.__ROBOT_TUTOR_SERVER_CONFIG__ = <?php echo json_encode($robotServerConfig, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
</script>

<style>
    .admin-footer {
        padding-right: 72px;
        padding-bottom: calc(1.5rem + 56px);
    }
    @media (max-width: 767.98px) {
        .admin-footer { padding-right: 1.5rem; }
    }
    .swal2-icon.swal2-error.offline-ticket-error {
        border: none !important;
        background: transparent !important;
        width: 84px !important;
        height: 84px !important;
    }
    .swal2-icon.swal2-error.offline-ticket-error .swal2-x-mark,
    .swal2-icon.swal2-error.offline-ticket-error .swal2-x-mark-line-left,
    .swal2-icon.swal2-error.offline-ticket-error .swal2-x-mark-line-right {
        opacity: 0 !important;
    }

    .swal2-icon .ticket-animated {
        width: 84px;
        height: 84px;
        display: flex;
        align-items: center;
        justify-content: center;
        animation: onlineTicketIconFloat 1400ms ease-in-out 1;
    }
    .swal2-icon .ticket-animated__body {
        width: 78px;
        height: 54px;
        border-radius: 14px;
        position: relative;
        display: flex;
        align-items: center;
        justify-content: center;
        transform: translateY(2px) rotate(-6deg) scale(0.94);
        opacity: 0;
        animation: onlineTicketIconPop 520ms cubic-bezier(.2,.9,.2,1) 1 forwards;
    }
    .ticket-animated--success .ticket-animated__body {
        background: rgba(25, 135, 84, 0.12);
        border: 1px solid rgba(25, 135, 84, 0.26);
        color: rgba(25, 135, 84, 0.95);
    }
    .ticket-animated--error .ticket-animated__body {
        background: rgba(220, 53, 69, 0.10);
        border: 1px solid rgba(220, 53, 69, 0.26);
        color: rgba(220, 53, 69, 0.95);
    }

    .swal2-icon .ticket-animated__body::before,
    .swal2-icon .ticket-animated__body::after {
        content: "";
        position: absolute;
        top: 50%;
        width: 14px;
        height: 14px;
        background: #fff;
        border-radius: 50%;
        transform: translateY(-50%);
    }
    .ticket-animated--success .ticket-animated__body::before,
    .ticket-animated--success .ticket-animated__body::after {
        border: 1px solid rgba(25, 135, 84, 0.18);
    }
    .ticket-animated--error .ticket-animated__body::before,
    .ticket-animated--error .ticket-animated__body::after {
        border: 1px solid rgba(220, 53, 69, 0.18);
    }
    .swal2-icon .ticket-animated__body::before { left: -7px; }
    .swal2-icon .ticket-animated__body::after { right: -7px; }

    .swal2-icon .ticket-animated__perforation {
        position: absolute;
        top: 9px;
        bottom: 9px;
        left: 50%;
        width: 1px;
        transform: translateX(-50%);
        opacity: 0.7;
    }
    .ticket-animated--success .ticket-animated__perforation {
        background: repeating-linear-gradient(
            to bottom,
            rgba(25, 135, 84, 0.38),
            rgba(25, 135, 84, 0.38) 3px,
            transparent 3px,
            transparent 7px
        );
    }
    .ticket-animated--error .ticket-animated__perforation {
        background: repeating-linear-gradient(
            to bottom,
            rgba(220, 53, 69, 0.38),
            rgba(220, 53, 69, 0.38) 3px,
            transparent 3px,
            transparent 7px
        );
    }

    .swal2-icon .ticket-animated__mark {
        width: 26px;
        height: 26px;
        border-radius: 8px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-weight: 900;
        font-size: 18px;
        line-height: 1;
    }
    .ticket-animated--success .ticket-animated__mark {
        background: rgba(25, 135, 84, 0.16);
        border: 1px solid rgba(25, 135, 84, 0.22);
    }
    .ticket-animated--error .ticket-animated__mark {
        background: rgba(220, 53, 69, 0.14);
        border: 1px solid rgba(220, 53, 69, 0.22);
    }

    .swal2-icon .ticket-animated__shine {
        position: absolute;
        inset: 0;
        pointer-events: none;
        background: linear-gradient(120deg, transparent 0%, rgba(13, 110, 253, 0.08) 35%, transparent 70%);
        transform: translateX(-120%);
        animation: onlineTicketIconShine 1100ms ease-in-out 1;
        border-radius: 14px;
    }
    @keyframes onlineTicketIconPop {
        0% { transform: translateY(10px) rotate(-10deg) scale(0.88); opacity: 0; }
        65% { transform: translateY(0) rotate(3deg) scale(1.02); opacity: 1; }
        100% { transform: translateY(0) rotate(0) scale(1); opacity: 1; }
    }
    @keyframes onlineTicketIconFloat {
        0% { transform: translateY(0); }
        20% { transform: translateY(-4px); }
        40% { transform: translateY(0); }
        65% { transform: translateY(-2px); }
        100% { transform: translateY(0); }
    }
    @keyframes onlineTicketIconShine {
        0% { transform: translateX(-120%); opacity: 0; }
        12% { opacity: 1; }
        100% { transform: translateX(120%); opacity: 0; }
    }
</style>

<div class="modal fade" id="modalEditarPerfil" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Mi Perfil</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <form id="formEditarPerfil" enctype="multipart/form-data">
                    <div class="d-flex align-items-center gap-3 mb-3">
                        <img id="previewImage" class="rounded-circle profile-avatar" src="<?php echo isset($_SESSION['imagen_perfil']) ? 'assets/images/user/' . $_SESSION['imagen_perfil'] : 'assets/images/user/user_1.png'; ?>" alt="Imagen de perfil" width="72" height="72" style="object-fit: cover;">
                        <div class="flex-grow-1">
                            <div class="mb-2">
                                <input type="file" id="profileImage" name="profile_image" accept="image/*" class="form-control form-control-sm">
                            </div>
                            <div class="small text-muted">Puede cambiar su imagen de perfil</div>
                        </div>
                    </div>

                    <div class="row g-3">
                        <div class="col-12">
                            <label class="form-label">Usuario</label>
                            <input type="text" id="perfilUsername" class="form-control" value="<?php $u = (string)($_SESSION['username'] ?? ''); if (function_exists('act_fix_mojibake')) { $u = act_fix_mojibake($u); } echo htmlspecialchars($u, ENT_QUOTES, 'UTF-8'); ?>" readonly>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Nombres</label>
                            <input type="text" id="perfilNombres" name="nombres" class="form-control" autocomplete="name">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Apellidos</label>
                            <input type="text" id="perfilApellidos" name="apellidos" class="form-control" autocomplete="family-name">
                        </div>
                        <div class="col-12">
                            <label class="form-label">Correo de recuperación</label>
                            <input type="email" id="perfilEmail" name="email" class="form-control" autocomplete="email">
                        </div>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cerrar</button>
                <button type="button" class="btn btn-primary" id="btnGuardarPerfil">
                    <span class="spinner-border spinner-border-sm d-none" role="status" aria-hidden="true"></span>
                    Guardar Cambios
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Legacy & Project Scripts -->
<script src="assets/js/perfil.js?v=<?php echo time(); ?>"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script>
    if (typeof window.abrirModalPerfil !== 'function') {
        window.abrirModalPerfil = function () {
            const modalEl = document.getElementById('modalEditarPerfil');
            if (!modalEl) return;

            if (typeof window.bootstrap !== 'undefined' && window.bootstrap.Modal) {
                window.bootstrap.Modal.getOrCreateInstance(modalEl).show();
                return;
            }

            modalEl.classList.add('show');
            modalEl.style.display = 'block';
            modalEl.removeAttribute('aria-hidden');
            document.body.classList.add('modal-open');

            if (!document.querySelector('.modal-backdrop[data-perfil-backdrop="1"]')) {
                const backdrop = document.createElement('div');
                backdrop.className = 'modal-backdrop fade show';
                backdrop.setAttribute('data-perfil-backdrop', '1');
                document.body.appendChild(backdrop);
            }
        };
    }
</script>

<!-- Template Logic -->
<script>
    document.addEventListener('DOMContentLoaded', () => {
        // Sidebar Toggle Logic
        const toggleButtons = Array.from(document.querySelectorAll('[data-sidebar-toggle]'));
        const closeButtons = Array.from(document.querySelectorAll('[data-sidebar-close]'));
        const wrapper = document.getElementById('admin-wrapper');
        const sidebar = document.getElementById('admin-sidebar');

        const mobileMq = window.matchMedia ? window.matchMedia('(max-width: 991.98px)') : null;

        const backdrop = document.createElement('div');
        backdrop.className = 'sidebar-backdrop';
        document.body.appendChild(backdrop);

        const isMobile = () => !!(mobileMq && mobileMq.matches);

        const openSidebar = () => {
            if (!wrapper || !sidebar) return;
            wrapper.classList.add('sidebar-open');
            document.body.classList.add('sidebar-lock');
            backdrop.classList.add('is-visible');
        };

        const closeSidebar = () => {
            if (!wrapper) return;
            wrapper.classList.remove('sidebar-open');
            document.body.classList.remove('sidebar-lock');
            backdrop.classList.remove('is-visible');
        };

        const toggleSidebar = () => {
            if (!wrapper) return;
            if (isMobile()) {
                if (wrapper.classList.contains('sidebar-open')) closeSidebar();
                else openSidebar();
                return;
            }

            const isCollapsed = wrapper.classList.contains('sidebar-collapsed');
            if (isCollapsed) {
                wrapper.classList.remove('sidebar-collapsed');
                toggleButtons.forEach(btn => btn.classList.remove('is-active'));
                localStorage.setItem('sidebar-collapsed', 'false');
            } else {
                wrapper.classList.add('sidebar-collapsed');
                toggleButtons.forEach(btn => btn.classList.add('is-active'));
                localStorage.setItem('sidebar-collapsed', 'true');
            }
        };

        if (wrapper) {
            const isCollapsedStored = localStorage.getItem('sidebar-collapsed') === 'true';
            if (!isMobile() && isCollapsedStored) {
                wrapper.classList.add('sidebar-collapsed');
                toggleButtons.forEach(btn => btn.classList.add('is-active'));
            }
        }

        toggleButtons.forEach(btn => {
            btn.addEventListener('click', (e) => {
                e.preventDefault();
                toggleSidebar();
            });
        });

        closeButtons.forEach(btn => {
            btn.addEventListener('click', (e) => {
                e.preventDefault();
                closeSidebar();
            });
        });

        backdrop.addEventListener('click', () => closeSidebar());

        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape') closeSidebar();
        });

        if (sidebar) {
            sidebar.addEventListener('click', (e) => {
                const link = e.target && e.target.closest ? e.target.closest('a') : null;
                if (!link) return;
                if (isMobile()) closeSidebar();
            });
        }

        if (mobileMq) {
            const onChange = () => {
                closeSidebar();
                if (isMobile()) {
                    ensureTablesResponsive();
                }
                if (wrapper && !isMobile()) {
                    const isCollapsedStored = localStorage.getItem('sidebar-collapsed') === 'true';
                    if (isCollapsedStored) {
                        wrapper.classList.add('sidebar-collapsed');
                        toggleButtons.forEach(btn => btn.classList.add('is-active'));
                    } else {
                        wrapper.classList.remove('sidebar-collapsed');
                        toggleButtons.forEach(btn => btn.classList.remove('is-active'));
                    }
                }
            };
            if (typeof mobileMq.addEventListener === 'function') mobileMq.addEventListener('change', onChange);
            else if (typeof mobileMq.addListener === 'function') mobileMq.addListener(onChange);
        }

        // Loader Logic
        const loader = document.getElementById('loading-screen');
        if (loader) {
            setTimeout(() => {
                loader.style.opacity = '0';
                setTimeout(() => {
                    loader.style.display = 'none';
                }, 500);
            }, 800);
        }

        // Initialize Tooltips & Popovers
        var tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'))
        var tooltipList = tooltipTriggerList.map(function (tooltipTriggerEl) {
            return new bootstrap.Tooltip(tooltipTriggerEl)
        })
        
        // Legacy Profile Initialization
        if (typeof inicializarPerfil === 'function') {
            inicializarPerfil();
        }

        function ensureTablesResponsive() {
            if (!isMobile()) return;
            document.querySelectorAll('table.table').forEach(table => {
                if (table.closest('.table-responsive')) return;
                if (table.closest('.dataTables_wrapper') || table.closest('.dt-container')) return;
                const parent = table.parentNode;
                if (!parent) return;
                const wrapperEl = document.createElement('div');
                wrapperEl.className = 'table-responsive';
                parent.insertBefore(wrapperEl, table);
                wrapperEl.appendChild(table);
            });
        }

        ensureTablesResponsive();

        document.querySelectorAll('.input-group').forEach(group => {
            if (group.querySelector('input[type="file"]')) {
                group.classList.add('input-group-stack-mobile');
            }
        });

        document.addEventListener('focusin', (e) => {
            if (!isMobile()) return;
            const el = e.target;
            if (!(el instanceof HTMLElement)) return;
            if (!['INPUT', 'SELECT', 'TEXTAREA'].includes(el.tagName)) return;
            if (el.closest('.admin-sidebar')) return;
            setTimeout(() => {
                try { el.scrollIntoView({ block: 'center' }); } catch (err) {}
            }, 50);
        });
    });

    (() => {
        const key = 'actitudinales:was_offline';
        const openOfflineModal = () => {
            if (typeof Swal === 'undefined' || typeof Swal.fire !== 'function') return;
            if (Swal.isVisible && Swal.isVisible()) return;

            Swal.fire({
                icon: 'error',
                title: 'Sin conexión a internet',
                text: 'Revise su conexión a internet para seguir usando la plataforma',
                showConfirmButton: false,
                allowOutsideClick: false,
                allowEscapeKey: false,
                didOpen: (popup) => {
                    const icon = popup && popup.querySelector ? popup.querySelector('.swal2-icon.swal2-error') : null;
                    if (!icon) return;
                    if (icon.querySelector('.ticket-animated')) return;
                    icon.classList.add('offline-ticket-error');
                    icon.insertAdjacentHTML('beforeend', `
                        <div class="ticket-animated ticket-animated--error">
                            <div class="ticket-animated__body">
                                <div class="ticket-animated__shine"></div>
                                <div class="ticket-animated__perforation"></div>
                                <div class="ticket-animated__mark">!</div>
                            </div>
                        </div>
                    `);
                }
            });
        };
        const markOffline = () => {
            try { sessionStorage.setItem(key, '1'); } catch (e) {}
            openOfflineModal();
        };
        const showBackOnline = () => {
            let wasOffline = false;
            try { wasOffline = sessionStorage.getItem(key) === '1'; } catch (e) {}
            if (!wasOffline) return;
            try { sessionStorage.removeItem(key); } catch (e) {}
            if (typeof Swal === 'undefined' || typeof Swal.fire !== 'function') return;

            if (Swal.isVisible && Swal.isVisible()) Swal.close();

            Swal.fire({
                title: '¡De nuevo en línea!',
                text: 'Ha recuperado su conexión a internet, puede seguir usando la plataforma',
                confirmButtonText: 'OK',
                icon: 'success'
            });
        };

        window.addEventListener('offline', markOffline);
        window.addEventListener('online', showBackOnline);
        if (typeof navigator !== 'undefined' && navigator.onLine === false) markOffline();
    })();

    (() => {
        const toggle = document.getElementById('profileDropdownToggle');
        const menu = document.getElementById('profileDropdownMenu');
        if (!toggle || !menu) return;

        const close = () => {
            toggle.setAttribute('aria-expanded', 'false');
            menu.classList.remove('show');
            menu.style.display = '';
        };

        const open = () => {
            toggle.setAttribute('aria-expanded', 'true');
            menu.classList.add('show');
            menu.style.display = 'block';
        };

        toggle.addEventListener('click', (e) => {
            e.preventDefault();
            e.stopPropagation();
            const isOpen = menu.classList.contains('show');
            if (isOpen) close();
            else open();
        });

        document.addEventListener('click', (e) => {
            if (menu.classList.contains('show') && !menu.contains(e.target) && !toggle.contains(e.target)) {
                close();
            }
        });

        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape') close();
        });
    })();

    (() => {
        const root = document.getElementById('robotTutor');
        const fab = document.getElementById('robotTutorFab');
        const panel = document.getElementById('robotTutorPanel');
        const closeBtn = document.getElementById('robotTutorCloseBtn');
        const soundBtn = document.getElementById('robotTutorSoundBtn');
        const bubble = document.getElementById('robotTutorBubble');
        const bubbleTitle = document.getElementById('robotTutorBubbleTitle');
        const bubbleText = document.getElementById('robotTutorBubbleText');
        const bubbleActions = document.getElementById('robotTutorBubbleActions');
        const bubbleDismiss = document.getElementById('robotTutorBubbleDismiss');
        const messages = document.getElementById('robotTutorMessages');
        const quick = document.getElementById('robotTutorQuick');
        const form = document.getElementById('robotTutorForm');
        const input = document.getElementById('robotTutorInput');
        const voiceBtn = document.getElementById('robotTutorVoiceBtn');
        const contextLabel = document.getElementById('robotTutorContextLabel');
        const statusEl = document.getElementById('robotTutorStatus');
        if (!root || !fab || !panel || !messages || !quick || !form || !input) return;

        const body = document.body;
        const roleId = Number(body?.dataset?.role || 0);
        const username = String(body?.dataset?.username || '').trim();
        const pageKey = String(body?.dataset?.page || '').trim() || (location.pathname.split('/').pop() || 'sistema');
        const isAdmin = roleId === 1 || roleId === 2;
        const isTeacher = roleId === 3;
        const isStudent = roleId === 4;

        const serverCfg = (typeof window !== 'undefined' && window.__ROBOT_TUTOR_SERVER_CONFIG__) ? window.__ROBOT_TUTOR_SERVER_CONFIG__ : {};
        const serverEnabled = Number(serverCfg?.robot_activo ?? 1) === 1;
        const serverTips = Number(serverCfg?.robot_tips_docente ?? 1) === 1;
        const serverSuggestions = Number(serverCfg?.robot_sugerencias ?? 1) === 1;
        const serverWelcome = String(serverCfg?.robot_bienvenida ?? '').trim() || 'Hola, soy el Asistente Actitudinales. Estoy aquí para ayudarte a usar la plataforma.';

        const storage = {
            getBool: (k, d) => {
                try {
                    const v = localStorage.getItem(k);
                    if (v === null) return d;
                    return v === '1' || v === 'true';
                } catch (e) { return d; }
            },
            setBool: (k, v) => {
                try { localStorage.setItem(k, v ? '1' : '0'); } catch (e) {}
            },
            getText: (k, d) => {
                try {
                    const v = localStorage.getItem(k);
                    return v === null ? d : String(v);
                } catch (e) { return d; }
            },
            setText: (k, v) => {
                try { localStorage.setItem(k, String(v)); } catch (e) {}
            }
        };

        const keys = {
            tipsMuted: 'act:robotTutor:tipsMuted',
            greeted: 'act:robotTutor:greeted',
        };

        try {
            if (localStorage.getItem('act:robotTutor:sound') === null) {
                localStorage.setItem('act:robotTutor:sound', '1');
            }
        } catch (e) {}

        const roleName = (() => {
            if (roleId === 1 || roleId === 2) return 'Administrador';
            if (roleId === 3) return 'Docente';
            if (roleId === 4) return 'Estudiante';
            if (roleId === 5) return 'Apoderado';
            return 'Usuario';
        })();

        const pageName = (() => {
            const map = {
                'dashboard': 'Dashboard',
                'dashboard.php': 'Dashboard',
                'tbl_notas.php': 'Evaluación de Indicadores',
                'reportes_actitudinales.php': 'Reportes Actitudinales',
                'carga_masiva.php': 'Carga Masiva',
                'configuracion.php': 'Configuración del Sistema',
                'asistente_configuracion_academica.php': 'Configuración Académica',
            };
            if (map[pageKey]) return map[pageKey];
            const title = (document.title || '').trim();
            if (title) return title.length > 34 ? title.slice(0, 34) + '…' : title;
            return pageKey;
        })();

        if (contextLabel) contextLabel.textContent = `${roleName} · ${pageName}`;

        const sound = (() => {
            const key = 'act:robotTutor:sound';
            const enabled = () => storage.getBool(key, true);
            const setEnabled = (v) => storage.setBool(key, !!v);
            const Ctx = window.AudioContext || window.webkitAudioContext;
            let ctx = null;
            let unlockArmed = false;

            const ensureCtx = () => {
                if (!Ctx) return null;
                if (ctx) return ctx;
                try { ctx = new Ctx(); } catch (e) { ctx = null; }
                return ctx;
            };

            const armUnlock = () => {
                if (unlockArmed) return;
                unlockArmed = true;

                const unlock = () => {
                    const c = ensureCtx();
                    if (!c) return;
                    try {
                        if (c.state === 'suspended' && typeof c.resume === 'function') c.resume();
                    } catch (e) {}
                };

                document.addEventListener('pointerdown', unlock, { capture: true, once: true });
                document.addEventListener('keydown', unlock, { capture: true, once: true });
                document.addEventListener('touchstart', unlock, { capture: true, once: true });
            };

            armUnlock();

            const play = (kind) => {
                if (!enabled()) return;
                const c = ensureCtx();
                if (!c) return;

                const preset = (() => {
                    if (kind === 'guide') return { base: 620, gain: 0.050, dur: 0.12, type: 'sine', two: false };
                    if (kind === 'bubble') return { base: 780, gain: 0.045, dur: 0.090, type: 'triangle', two: true };
                    return { base: 720, gain: 0.040, dur: 0.085, type: 'triangle', two: true };
                })();

                const pop = (t0, base, dur, gain, type) => {
                    const o = c.createOscillator();
                    const g = c.createGain();
                    o.type = type;
                    o.frequency.setValueAtTime(base, t0);
                    o.frequency.exponentialRampToValueAtTime(Math.max(120, base * 0.78), t0 + dur * 0.85);
                    g.gain.setValueAtTime(0.0001, t0);
                    g.gain.exponentialRampToValueAtTime(gain, t0 + Math.min(0.018, dur * 0.25));
                    g.gain.exponentialRampToValueAtTime(0.0001, t0 + dur);
                    o.connect(g);
                    g.connect(c.destination);
                    o.start(t0);
                    o.stop(t0 + dur + 0.02);
                };

                const run = () => {
                    const now = c.currentTime;
                    pop(now, preset.base, preset.dur, preset.gain, preset.type);
                    if (preset.two) pop(now + preset.dur * 0.72, preset.base * 0.86, preset.dur * 0.92, preset.gain * 0.92, preset.type);
                };

                try {
                    if (c.state === 'suspended' && typeof c.resume === 'function') {
                        c.resume().then(run).catch(() => {});
                    } else {
                        run();
                    }
                } catch (e) {}
            };
            return { enabled, setEnabled, play };
        })();

        const syncSoundBtn = () => {
            if (!soundBtn) return;
            const on = sound.enabled();
            soundBtn.classList.toggle('btn-outline-secondary', !on);
            soundBtn.classList.toggle('btn-primary', on);
            soundBtn.innerHTML = on ? '<i class="bi bi-volume-up"></i>' : '<i class="bi bi-volume-mute"></i>';
            soundBtn.setAttribute('aria-label', on ? 'Sonido activado' : 'Sonido desactivado');
        };

        const setStatus = (state) => {
            const s = String(state || 'online');
            root.dataset.rtState = s;
            if (!statusEl) return;
            statusEl.className = `robot-status ${s}`;
            if (s === 'thinking') statusEl.textContent = '● Pensando…';
            else if (s === 'writing') statusEl.textContent = '● Escribiendo…';
            else if (s === 'listening') statusEl.textContent = '● Escuchando';
            else if (s === 'guiding') statusEl.textContent = '● Procesando guía';
            else statusEl.textContent = '● En línea';
        };

        setStatus('online');

        const setViewportVars = () => {
            const vv = window.visualViewport;
            const h = vv && typeof vv.height === 'number' ? vv.height : window.innerHeight;
            const px = Math.max(200, Math.round(h));
            document.documentElement.style.setProperty('--rt-vh', `${px}px`);
        };

        setViewportVars();
        if (window.visualViewport && typeof window.visualViewport.addEventListener === 'function') {
            window.visualViewport.addEventListener('resize', setViewportVars);
            window.visualViewport.addEventListener('scroll', setViewportVars);
        }
        window.addEventListener('resize', setViewportVars);

        let bubbleTimer = 0;
        const hideBubble = () => {
            if (!bubble) return;
            bubble.classList.remove('is-visible');
            if (bubbleTimer) window.clearTimeout(bubbleTimer);
            bubbleTimer = 0;
            window.setTimeout(() => { bubble.style.display = 'none'; }, 180);
        };

        const showBubble = (payload) => {
            const settings = readSettings();
            if (!settings.enabled) return;
            if (!bubble || !bubbleTitle || !bubbleText || !bubbleActions) return;
            bubble.style.display = '';
            bubbleTitle.textContent = payload?.title ? String(payload.title) : 'Asistente Actitudinales';
            bubbleText.textContent = payload?.text ? String(payload.text) : '';
            bubbleActions.innerHTML = '';
            const actions = Array.isArray(payload?.actions) ? payload.actions : [];
            actions.forEach((a) => {
                const btn = document.createElement('button');
                btn.type = 'button';
                btn.className = `btn ${a?.variant || 'btn-primary'} btn-sm`;
                btn.textContent = String(a?.label || 'Acción');
                btn.addEventListener('click', () => {
                    if (typeof a?.onClick === 'function') a.onClick();
                    hideBubble();
                });
                bubbleActions.appendChild(btn);
            });
            requestAnimationFrame(() => bubble.classList.add('is-visible'));
            sound.play('bubble');
            if (bubbleTimer) window.clearTimeout(bubbleTimer);
            const ttl = Number(payload?.ttlMs || 12000);
            bubbleTimer = window.setTimeout(() => hideBubble(), Math.max(1800, ttl));
        };

        if (bubbleDismiss) bubbleDismiss.addEventListener('click', hideBubble);

        const readSettings = () => ({
            enabled: serverEnabled,
            tipsEnabled: serverTips,
            tipsMuted: storage.getBool(keys.tipsMuted, false),
            suggestionsEnabled: serverSuggestions,
            welcome: serverWelcome,
        });

        const applySettingsToUI = () => {
            const s = readSettings();
            if (!s.enabled) {
                root.classList.add('is-hidden');
                return;
            }
            root.classList.remove('is-hidden');
            fab.classList.remove('is-minimized');
            syncSoundBtn();
        };

        const scrollMessagesToBottom = () => {
            try { messages.scrollTop = messages.scrollHeight; } catch (e) {}
        };

        const createRobotAvatarEl = () => {
            const avatar = document.createElement('div');
            avatar.className = 'robot-tutor-avatar';
            avatar.setAttribute('aria-hidden', 'true');
            avatar.innerHTML = `
                <svg class="robot-avatar-icon" viewBox="0 0 64 64" fill="none">
                    <path d="M20 26c0-8 5.5-14 12-14s12 6 12 14v10c0 8-5.5 14-12 14s-12-6-12-14V26z" fill="rgba(255,255,255,0.98)" stroke="rgba(15,23,42,0.10)" stroke-width="1.5"/>
                    <path d="M24 28c0-6.6 3.8-11.3 8-11.3S40 21.4 40 28v8.2c0 6.6-3.8 11.3-8 11.3s-8-4.7-8-11.3V28z" fill="rgba(2,6,14,0.98)"/>
                    <circle cx="29.2" cy="31.6" r="3.2" fill="rgba(96,165,250,0.98)"/>
                    <circle cx="34.8" cy="31.6" r="3.2" fill="rgba(96,165,250,0.98)"/>
                    <path d="M18.6 30.5c-1.9 0-3.4 1.5-3.4 3.4v1.8c0 1.9 1.5 3.4 3.4 3.4h1.2V30.5h-1.2z" fill="rgba(255,255,255,0.92)" stroke="rgba(15,23,42,0.08)"/>
                    <path d="M45.4 30.5c1.9 0 3.4 1.5 3.4 3.4v1.8c0 1.9-1.5 3.4-3.4 3.4h-1.2V30.5h1.2z" fill="rgba(255,255,255,0.92)" stroke="rgba(15,23,42,0.08)"/>
                    <path d="M24 49.5c1.6 1.5 4.2 2.8 8 2.8s6.4-1.3 8-2.8" stroke="rgba(59,130,246,0.45)" stroke-width="2" stroke-linecap="round"/>
                </svg>
            `;
            return avatar;
        };

        const addMessage = (from, text, actions = []) => {
            const row = document.createElement('div');
            row.className = `robot-msg ${from === 'user' ? 'user' : 'robot'}`;
            const bubbleEl = document.createElement('div');
            bubbleEl.className = 'robot-msg-bubble';
            bubbleEl.textContent = String(text || '');
            if (from !== 'user') row.appendChild(createRobotAvatarEl());
            row.appendChild(bubbleEl);

            if (actions && actions.length) {
                const actionsEl = document.createElement('div');
                actionsEl.className = 'robot-msg-actions';
                actions.forEach((a) => {
                    const btn = document.createElement('button');
                    btn.type = 'button';
                    btn.className = `btn ${a?.variant || 'btn-outline-primary'} btn-sm`;
                    btn.textContent = String(a?.label || 'Acción');
                    btn.addEventListener('click', () => {
                        if (a?.href) {
                            location.href = String(a.href);
                            return;
                        }
                        if (typeof a?.onClick === 'function') a.onClick();
                    });
                    actionsEl.appendChild(btn);
                });
                bubbleEl.appendChild(actionsEl);
            }

            messages.appendChild(row);
            scrollMessagesToBottom();
            if (from !== 'user') sound.play('message');
            return { row, bubbleEl };
        };

        const addThinking = () => {
            const row = document.createElement('div');
            row.className = 'robot-msg robot thinking';
            row.appendChild(createRobotAvatarEl());
            const bubbleEl = document.createElement('div');
            bubbleEl.className = 'robot-msg-bubble';
            bubbleEl.innerHTML = `
                <span class="robot-typing" aria-label="Pensando">
                    <span></span><span></span><span></span>
                </span>
            `;
            row.appendChild(bubbleEl);
            messages.appendChild(row);
            scrollMessagesToBottom();
            return row;
        };

        const typeInto = (el, fullText, done) => {
            const reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
            const txt = String(fullText || '');
            if (!el) return;
            if (reduce || txt.length <= 1) {
                el.textContent = txt;
                if (typeof done === 'function') done();
                return;
            }
            el.textContent = '';
            let i = 0;
            const step = () => {
                i += 1;
                el.textContent = txt.slice(0, i);
                scrollMessagesToBottom();
                if (i >= txt.length) {
                    if (typeof done === 'function') done();
                    return;
                }
                window.setTimeout(step, i < 18 ? 12 : (i < 80 ? 10 : 8));
            };
            step();
        };

        const openPanel = () => {
            applySettingsToUI();
            if (root.classList.contains('is-hidden')) return;
            hideBubble();
            setViewportVars();
            document.body.classList.add('robot-tutor-open');
            panel.classList.add('is-open');
            panel.setAttribute('aria-hidden', 'false');
            try { input.focus(); } catch (e) {}

            const greeted = storage.getBool(keys.greeted, false);
            if (!greeted) {
                storage.setBool(keys.greeted, true);
                const s = readSettings();
                const helloName = username ? ` ${username}` : '';
                addMessage('robot', `${s.welcome}${helloName ? ` ${helloName}.` : ''}`);
                addMessage('robot', roleWelcome(roleId));
                if (isAdmin) addMessage('robot', 'Puedo ayudarte a configurar el sistema, guiar a usuarios y activar el Tour.', [{ label: 'Ajustes del Robot', onClick: openAdminSettings }]);
            }
            scrollMessagesToBottom();
        };

        const closePanel = () => {
            document.body.classList.remove('robot-tutor-open');
            panel.classList.remove('is-open');
            panel.setAttribute('aria-hidden', 'true');
        };

        const togglePanel = () => {
            if (panel.classList.contains('is-open')) closePanel();
            else openPanel();
        };

        fab.addEventListener('click', togglePanel);
        if (closeBtn) closeBtn.addEventListener('click', closePanel);
        if (soundBtn) soundBtn.addEventListener('click', () => {
            const next = !sound.enabled();
            sound.setEnabled(next);
            syncSoundBtn();
            if (next) sound.play('bubble');
        });

        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape') closePanel();
        });

        const roleWelcome = (rid) => {
            if (rid === 3) return 'Puedes evaluar indicadores actitudinales, revisar reportes y registrar avances por curso.';
            if (rid === 1 || rid === 2) return 'Desde aquí puedes gestionar cursos, usuarios, configuración y reportes del sistema.';
            if (rid === 4) return 'Aquí puedes revisar tus resultados, indicadores y progreso.';
            if (rid === 5) return 'Aquí puedes ver el seguimiento y progreso actitudinal del estudiante.';
            return 'Puedo ayudarte a encontrar funciones y guiarte paso a paso.';
        };

        const guide = (() => {
            let active = false;
            let steps = [];
            let idx = 0;
            let overlay = null;
            let spotlight = null;
            let tooltip = null;

            const ensure = () => {
                if (!overlay) {
                    overlay = document.createElement('div');
                    overlay.className = 'rt-guide-overlay';
                    overlay.setAttribute('aria-hidden', 'true');
                    document.body.appendChild(overlay);
                }
                if (!spotlight) {
                    spotlight = document.createElement('div');
                    spotlight.className = 'rt-guide-spotlight';
                    spotlight.setAttribute('aria-hidden', 'true');
                    document.body.appendChild(spotlight);
                }
                if (!tooltip) {
                    tooltip = document.createElement('div');
                    tooltip.className = 'rt-guide-tooltip';
                    tooltip.setAttribute('role', 'dialog');
                    tooltip.setAttribute('aria-modal', 'false');
                    document.body.appendChild(tooltip);
                }
            };

            const byGuideKey = (key) => {
                if (!key) return null;
                const raw = String(key);
                const safe = window.CSS && typeof window.CSS.escape === 'function' ? window.CSS.escape(raw) : raw;
                return document.querySelector(`[data-guide="${safe}"]`);
            };

            const clamp = (v, min, max) => Math.max(min, Math.min(max, v));

            const positionTooltip = (rect) => {
                const pad = 10;
                const vw = window.innerWidth;
                const vh = window.innerHeight;

                const maxW = Math.min(280, vw - pad * 2);
                tooltip.style.width = `${maxW}px`;

                const tr = tooltip.getBoundingClientRect();
                const tw = Math.max(160, Math.min(maxW, tr.width || maxW));
                const th = Math.max(120, tr.height || 180);

                const fits = (l, t) => l >= pad && t >= pad && (l + tw) <= (vw - pad) && (t + th) <= (vh - pad);

                const prefer = [
                    { left: rect.right + pad, top: rect.top },
                    { left: rect.left - pad - tw, top: rect.top },
                    { left: clamp(rect.left, pad, vw - pad - tw), top: rect.bottom + pad },
                    { left: clamp(rect.left, pad, vw - pad - tw), top: rect.top - pad - th },
                ];

                let left = clamp(prefer[0].left, pad, vw - pad - tw);
                let top = clamp(prefer[0].top, pad, vh - pad - th);
                for (const p of prefer) {
                    const l = clamp(p.left, pad, vw - pad - tw);
                    const t = clamp(p.top, pad, vh - pad - th);
                    if (fits(l, t)) {
                        left = l;
                        top = t;
                        break;
                    }
                }

                tooltip.style.left = `${Math.round(left)}px`;
                tooltip.style.top = `${Math.round(top)}px`;
            };

            const render = () => {
                if (!active) return;
                ensure();

                const step = steps[idx] || null;
                if (!step) return end();

                overlay.style.display = 'block';
                spotlight.style.display = 'block';
                tooltip.style.display = 'block';

                const target = byGuideKey(step.element);
                if (!target) {
                    spotlight.style.display = 'none';
                    overlay.style.setProperty('--rt-hole-left', '0px');
                    overlay.style.setProperty('--rt-hole-top', '0px');
                    overlay.style.setProperty('--rt-hole-width', '0px');
                    overlay.style.setProperty('--rt-hole-height', '0px');
                    tooltip.innerHTML = `
                        <div class="rt-guide-tooltip-title">
                            <div>${String(step.title || 'Guía paso a paso')}</div>
                            <div class="rt-guide-tooltip-step">${idx + 1}/${steps.length}</div>
                        </div>
                        <div class="rt-guide-tooltip-body">No encuentro el elemento “${String(step.element)}” en esta pantalla. Realiza la acción anterior o vuelve a intentar.</div>
                        <div class="rt-guide-tooltip-actions">
                            <button type="button" class="btn btn-outline-secondary btn-sm" data-rt-guide="prev" ${idx === 0 ? 'disabled' : ''}>Anterior</button>
                            <button type="button" class="btn btn-primary btn-sm" data-rt-guide="next">${idx + 1 >= steps.length ? 'Finalizar' : 'Siguiente'}</button>
                            <button type="button" class="btn btn-outline-secondary btn-sm" data-rt-guide="close">Cerrar</button>
                        </div>
                    `;
                    tooltip.style.left = '12px';
                    tooltip.style.top = '12px';
                    return;
                }

                try { target.scrollIntoView({ block: 'center', behavior: 'smooth' }); } catch (e) {}
                const rect = target.getBoundingClientRect();
                const pad = 8;
                const left = clamp(rect.left - pad, 8, window.innerWidth - 8);
                const top = clamp(rect.top - pad, 8, window.innerHeight - 8);
                const width = clamp(rect.width + pad * 2, 36, window.innerWidth - 16);
                const height = clamp(rect.height + pad * 2, 36, window.innerHeight - 16);

                spotlight.style.left = `${Math.round(left)}px`;
                spotlight.style.top = `${Math.round(top)}px`;
                spotlight.style.width = `${Math.round(width)}px`;
                spotlight.style.height = `${Math.round(height)}px`;
                overlay.style.setProperty('--rt-hole-left', `${Math.round(left)}px`);
                overlay.style.setProperty('--rt-hole-top', `${Math.round(top)}px`);
                overlay.style.setProperty('--rt-hole-width', `${Math.round(width)}px`);
                overlay.style.setProperty('--rt-hole-height', `${Math.round(height)}px`);

                tooltip.innerHTML = `
                    <div class="rt-guide-tooltip-title">
                        <div>${String(step.title || 'Guía paso a paso')}</div>
                        <div class="rt-guide-tooltip-step">${idx + 1}/${steps.length}</div>
                    </div>
                    <div class="rt-guide-tooltip-body">${String(step.message || '')}</div>
                    <div class="rt-guide-tooltip-actions">
                        <button type="button" class="btn btn-outline-secondary btn-sm" data-rt-guide="prev" ${idx === 0 ? 'disabled' : ''}>Anterior</button>
                        <button type="button" class="btn btn-primary btn-sm" data-rt-guide="next">${idx + 1 >= steps.length ? 'Finalizar' : 'Siguiente'}</button>
                        <button type="button" class="btn btn-outline-secondary btn-sm" data-rt-guide="close">Cerrar</button>
                    </div>
                `;
                positionTooltip(rect);
            };

            const start = (guideSteps) => {
                steps = Array.isArray(guideSteps) ? guideSteps.filter(s => s && s.element) : [];
                if (!steps.length) return false;
                idx = 0;
                active = true;
                ensure();
                render();
                return true;
            };

            const end = () => {
                active = false;
                steps = [];
                idx = 0;
                if (overlay) overlay.style.display = 'none';
                if (spotlight) spotlight.style.display = 'none';
                if (tooltip) tooltip.style.display = 'none';
                if (overlay) {
                    overlay.style.setProperty('--rt-hole-left', '0px');
                    overlay.style.setProperty('--rt-hole-top', '0px');
                    overlay.style.setProperty('--rt-hole-width', '0px');
                    overlay.style.setProperty('--rt-hole-height', '0px');
                }
            };

            const next = () => {
                if (!active) return;
                if (idx + 1 >= steps.length) return end();
                idx += 1;
                render();
            };

            const prev = () => {
                if (!active) return;
                idx = Math.max(0, idx - 1);
                render();
            };

            const isActive = () => active;

            document.addEventListener('click', (e) => {
                if (!active) return;
                const btn = e.target && e.target.closest ? e.target.closest('button[data-rt-guide]') : null;
                if (!btn) return;
                const a = String(btn.getAttribute('data-rt-guide') || '');
                if (a === 'next') next();
                if (a === 'prev') prev();
                if (a === 'close') end();
            });

            window.addEventListener('resize', () => { if (active) render(); });
            document.addEventListener('keydown', (e) => {
                if (!active) return;
                if (e.key === 'Escape') end();
                if (e.key === 'ArrowRight' || e.key === 'Enter') next();
                if (e.key === 'ArrowLeft') prev();
            });

            return { start, end, next, prev, isActive };
        })();

        const guideEndOrig = guide.end;
        guide.end = () => {
            guideEndOrig();
            setStatus('online');
        };

        const buildGuideSteps = () => {
            const key = pageKey.toLowerCase();
            const commonTitle = 'Guía paso a paso';
            if (key.includes('tbl_notas')) {
                const steps = [
                    { element: 'selector-curso', title: commonTitle, message: 'Primero selecciona el curso que deseas evaluar.' },
                    { element: 'selector-asignatura', title: commonTitle, message: 'Ahora selecciona la asignatura.' },
                    { element: 'selector-mes', title: commonTitle, message: 'Selecciona el mes de evaluación.' },
                    { element: 'lista-estudiantes', title: commonTitle, message: 'Aquí verás la lista de estudiantes. Elige un estudiante presionando “Evaluar”.' },
                    { element: 'boton-evaluar-estudiante', title: commonTitle, message: 'Presiona “Evaluar” para abrir la evaluación del estudiante.' },
                    { element: 'observacion-inteligente', title: commonTitle, message: 'Escribe o dicta la observación. Luego puedes presionar “Analizar con IA”.' },
                    { element: 'boton-analizar-ia', title: commonTitle, message: 'Presiona “Analizar con IA” para obtener sugerencias de descriptores y observación.' },
                    { element: 'descriptores-sugeridos', title: commonTitle, message: 'Activa manualmente solo los descriptores correctos y aplica la selección sugerida.' },
                    { element: 'boton-guardar-evaluacion', title: commonTitle, message: 'Finalmente presiona “Guardar” para registrar la evaluación.' },
                ];
                if (!isTeacher && !isAdmin) return [];
                return steps;
            }
            if (key.includes('dashboard')) {
                const steps = [
                    { element: 'nav-dashboard', title: commonTitle, message: 'Este es el Panel principal, con accesos y resumen.' },
                    { element: 'nav-registro-actitudinal', title: commonTitle, message: 'Ingresa al Registro actitudinal para evaluar indicadores.' },
                    { element: 'nav-reportes-actitudinales', title: commonTitle, message: 'Revisa los Reportes actitudinales para ver avances y resultados.' },
                    { element: 'nav-informes', title: commonTitle, message: 'Genera Informes desde esta sección.' },
                ];
                if (isAdmin) {
                    steps.push(
                        { element: 'nav-asistente-config', title: commonTitle, message: 'Admin: usa el Asistente de Configuración para parametrizar el sistema.' },
                        { element: 'nav-configuracion', title: commonTitle, message: 'Admin: ajusta parámetros generales del sistema aquí.' },
                        { element: 'nav-diagnostico', title: commonTitle, message: 'Admin: ejecuta el Diagnóstico automático para detectar problemas.' },
                    );
                }
                return steps;
            }
            return [];
        };

        const startInteractiveGuide = () => {
            closePanel();
            hideBubble();
            const s = buildGuideSteps();
            if (!s.length) {
                openPanel();
                addMessage('robot', 'No tengo una guía paso a paso preparada para esta sección. Dime qué quieres lograr y la armamos.');
                return;
            }
            setStatus('guiding');
            sound.play('guide');
            const ok = guide.start(s);
            if (!ok) {
                setStatus('online');
                openPanel();
                addMessage('robot', 'No pude iniciar el modo guía en esta pantalla.');
            }
        };

        const highlight = (selector) => {
            const el = document.querySelector(selector);
            if (!el) return false;
            try { el.scrollIntoView({ block: 'center', behavior: 'smooth' }); } catch (e) {}
            const rect = el.getBoundingClientRect();
            const spot = document.createElement('div');
            spot.style.position = 'fixed';
            spot.style.left = `${Math.max(8, rect.left - 8)}px`;
            spot.style.top = `${Math.max(8, rect.top - 8)}px`;
            spot.style.width = `${Math.min(window.innerWidth - 16, rect.width + 16)}px`;
            spot.style.height = `${Math.min(window.innerHeight - 16, rect.height + 16)}px`;
            spot.style.borderRadius = '14px';
            spot.style.border = '2px solid rgba(59, 130, 246, 0.55)';
            spot.style.boxShadow = '0 0 0 9999px rgba(2, 6, 23, 0.22)';
            spot.style.zIndex = '1090';
            spot.style.pointerEvents = 'none';
            spot.style.transition = 'opacity 160ms ease';
            document.body.appendChild(spot);
            window.setTimeout(() => { spot.style.opacity = '0'; }, 1400);
            window.setTimeout(() => { try { spot.remove(); } catch (e) {} }, 1700);
            return true;
        };

        const startTour = () => {
            closePanel();
            hideBubble();
            if (typeof window.startWalkthrough === 'function') {
                try { window.startWalkthrough(); } catch (e) {}
                return;
            }
            location.href = 'dashboard.php?tour=start';
        };

        const openFAQ = () => {
            addMessage('robot', 'Preguntas frecuentes:', [
                { label: '¿Cómo registro una observación?', onClick: () => handleUserQuestion('¿Cómo registro una observación?') },
                { label: '¿Cómo funcionan los indicadores?', onClick: () => handleUserQuestion('¿Cómo funcionan los indicadores?') },
                { label: '¿Dónde veo los reportes?', onClick: () => handleUserQuestion('¿Dónde veo los reportes?') },
                { label: '¿Cómo reviso el progreso del curso?', onClick: () => handleUserQuestion('¿Cómo reviso el progreso del curso?') },
            ]);
        };

        const sectionHowTo = () => {
            const key = pageKey.toLowerCase();
            if (key.includes('tbl_notas')) {
                addMessage('robot', 'En esta sección puedes evaluar indicadores actitudinales. Primero selecciona Curso, Asignatura y Mes. Luego abre la evaluación del estudiante desde Acciones y guarda al finalizar.', [
                    { label: 'Resaltar filtros', onClick: () => highlight('#formFiltros') },
                    { label: 'Ir a Reportes', href: 'reportes_actitudinales.php' },
                ]);
                return;
            }
            if (key.includes('reportes')) {
                addMessage('robot', 'En Reportes puedes generar informes y filtrar por curso/estudiante. Usa los filtros y luego genera el informe.', [
                    { label: 'Resaltar filtros', onClick: () => highlight('form') },
                    { label: 'Ir al Dashboard', href: 'dashboard.php' },
                ]);
                return;
            }
            if (key.includes('dashboard')) {
                addMessage('robot', 'El Dashboard resume actividad y acceso rápido a funciones clave. Si es tu primera vez, usa “Guíame paso a paso” para conocer los módulos.', [
                    { label: 'Guíame paso a paso', onClick: startInteractiveGuide, variant: 'btn-primary' },
                ]);
                return;
            }
            addMessage('robot', 'Puedo explicarte esta sección. Dime qué quieres lograr y te guío paso a paso.');
        };

        const openAdminSettings = () => {
            const s = readSettings();
            addMessage('robot', 'Ajustes del Asistente (Admin):', [
                {
                    label: 'Abrir configuración',
                    href: 'configuracion.php#robot-tutor-config',
                    variant: 'btn-primary'
                },
                {
                    label: s.tipsMuted ? 'Activar tips aquí' : 'Silenciar tips aquí',
                    onClick: () => {
                        const next = !storage.getBool(keys.tipsMuted, false);
                        storage.setBool(keys.tipsMuted, next);
                        addMessage('robot', next ? 'Tips silenciados en este navegador.' : 'Tips activados en este navegador.');
                    },
                    variant: 'btn-outline-secondary'
                },
                {
                    label: 'Reiniciar Tour (todos)',
                    onClick: () => {
                        fetch('resetear_tour_usuarios.php', {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json' },
                            body: JSON.stringify({ action: 'reset_tour' })
                        })
                        .then(r => r.json())
                        .then(data => {
                            if (data && data.success) addMessage('robot', 'Tour reseteado para todos los usuarios.');
                            else addMessage('robot', data?.message || 'No se pudo resetear el tour.');
                        })
                        .catch(() => addMessage('robot', 'No se pudo resetear el tour.'));
                    },
                    variant: 'btn-outline-warning'
                },
                {
                    label: `Robot: ${s.enabled ? 'Activo' : 'Inactivo'}`,
                    onClick: () => {
                        addMessage('robot', `Estado actual: ${s.enabled ? 'activo' : 'inactivo'}. Esto se configura desde Configuración.`);
                    },
                    variant: 'btn-outline-secondary'
                },
                {
                    label: `Sonidos: ${sound.enabled() ? 'Activados' : 'Desactivados'}`,
                    onClick: () => {
                        const next = !sound.enabled();
                        sound.setEnabled(next);
                        syncSoundBtn();
                        if (next) sound.play('bubble');
                        addMessage('robot', next ? 'Sonidos activados en este navegador.' : 'Sonidos desactivados en este navegador.');
                    },
                    variant: 'btn-outline-secondary'
                }
            ]);
        };

        const answerFor = (q) => {
            const text = String(q || '').toLowerCase();

            if (text.includes('tour')) {
                return {
                    text: 'Perfecto. El Tour Guiado te muestra las partes principales del sistema paso a paso.\n\nSi quieres, puedo iniciarlo por ti.',
                    actions: [{ label: 'Iniciar Tour', onClick: startTour, variant: 'btn-primary' }]
                };
            }

            if (text.includes('observ') || (text.includes('registr') && text.includes('actitud'))) {
                if (isTeacher) {
                    return {
                        text: 'Perfecto. Para registrar una evaluación actitudinal sigue estos pasos:\n\n1) Selecciona el curso\n2) Elige la asignatura\n3) Selecciona el mes\n4) Presiona “Evaluar” en el estudiante\n5) Marca indicadores y guarda',
                        actions: [
                            { label: 'Ir a Evaluar Estudiantes', href: 'tbl_notas.php', variant: 'btn-primary' },
                            { label: '¿Cómo usar esta sección?', onClick: sectionHowTo }
                        ]
                    };
                }
                return {
                    text: 'La evaluación actitudinal se realiza desde “Evaluar Estudiantes” (según permisos).\n\nSi no ves la opción, probablemente tu rol no tiene acceso. En ese caso, avísame tu rol o consulta al administrador.',
                    actions: [{ label: 'Ir al Dashboard', href: 'dashboard.php', variant: 'btn-primary' }]
                };
            }

            if (text.includes('indicador')) {
                return {
                    text: 'Los indicadores actitudinales sirven para registrar conductas/actitudes con criterios claros.\n\nEn la evaluación:\n1) seleccionas niveles por indicador\n2) el sistema calcula un promedio\n3) guardas el registro',
                    actions: [{ label: 'Ir a Evaluación', href: 'tbl_notas.php', variant: 'btn-primary' }]
                };
            }

            if (text.includes('reporte') || text.includes('informe')) {
                return {
                    text: 'Claro. Para generar un informe:\n\n1) Abre Reportes Actitudinales\n2) Filtra por curso/estudiante\n3) Genera el informe (pantalla o PDF)',
                    actions: [{ label: 'Abrir Reportes', href: 'reportes_actitudinales.php', variant: 'btn-primary' }]
                };
            }

            if (text.includes('progreso') || text.includes('avance')) {
                return {
                    text: 'Para revisar progreso:\n\n- Dashboard: resumen rápido\n- Reportes: detalle por curso/estudiante',
                    actions: [
                        { label: 'Abrir Dashboard', href: 'dashboard.php', variant: 'btn-primary' },
                        { label: 'Abrir Reportes', href: 'reportes_actitudinales.php' }
                    ]
                };
            }

            if (text.includes('config') || text.includes('usuarios') || text.includes('cursos')) {
                if (!isAdmin) {
                    return { text: 'La gestión de cursos/usuarios/configuración está disponible para administradores.' };
                }
                return {
                    text: 'Como administrador puedes:\n\n1) Configurar el sistema\n2) Gestionar cursos/usuarios\n3) Reiniciar el Tour para todos',
                    actions: [
                        { label: 'Ir a Configuración', href: 'configuracion.php', variant: 'btn-primary' },
                        { label: 'Ajustes del Robot', onClick: openAdminSettings }
                    ]
                };
            }

            return { text: 'Entiendo. Cuéntame qué quieres lograr (por ejemplo: “generar un reporte”, “evaluar un estudiante”, “configurar cursos”) y te guío.' };
        };

        const rtHistory = [];

        const pushHistory = (role, content) => {
            const r = role === 'assistant' ? 'assistant' : 'user';
            const c = String(content || '').trim();
            if (!c) return;
            rtHistory.push({ role: r, content: c.length > 1200 ? c.slice(0, 1200) : c });
            if (rtHistory.length > 12) rtHistory.splice(0, rtHistory.length - 12);
        };

        const askRobotAI = async (question) => {
            const payload = {
                q: String(question || ''),
                page: String(pageKey || ''),
                url: String(location.pathname || ''),
                history: rtHistory.slice(-10)
            };
            const resp = await fetch('ajax/robot_tutor_chat.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify(payload)
            });
            const j = await resp.json().catch(() => ({}));
            if (!j || j.ok !== true) {
                const err = j && j.error ? String(j.error) : 'No se pudo consultar la IA';
                throw new Error(err);
            }
            const ans = j && typeof j.answer === 'string' ? j.answer.trim() : '';
            if (!ans) throw new Error('Respuesta vacía');
            return ans;
        };

        const handleUserQuestion = async (q) => {
            const trimmed = String(q || '').trim();
            if (!trimmed) return;
            if (/gu[ií]ame|paso a paso|mu[eé]strame c[oó]mo|no s[eé] usar|ens[eé]ñame d[oó]nde|c[oó]mo hago/i.test(trimmed)) {
                addMessage('user', trimmed);
                pushHistory('user', trimmed);
                addMessage('robot', 'Activé el modo guía interactivo. Sigue los pasos en pantalla.');
                pushHistory('assistant', 'Activé el modo guía interactivo. Sigue los pasos en pantalla.');
                startInteractiveGuide();
                return;
            }
            addMessage('user', trimmed);
            pushHistory('user', trimmed);
            setStatus('thinking');
            const thinkingEl = addThinking();
            const local = answerFor(trimmed);
            let aiText = '';
            try {
                aiText = await askRobotAI(trimmed);
            } catch (e) {
                aiText = '';
            }

            const finalText = aiText || local.text;

            try { thinkingEl.remove(); } catch (e) {}
            const msg = addMessage('robot', '', []);
            if (msg && msg.bubbleEl) {
                setStatus('writing');
                typeInto(msg.bubbleEl, finalText, () => {
                    pushHistory('assistant', finalText);
                    if (local.actions && local.actions.length) {
                        const actionsEl = document.createElement('div');
                        actionsEl.className = 'robot-msg-actions';
                        local.actions.forEach((act) => {
                            const btn = document.createElement('button');
                            btn.type = 'button';
                            btn.className = `btn ${act?.variant || 'btn-outline-primary'} btn-sm`;
                            btn.textContent = String(act?.label || 'Acción');
                            btn.addEventListener('click', () => {
                                if (act?.href) {
                                    location.href = String(act.href);
                                    return;
                                }
                                if (typeof act?.onClick === 'function') act.onClick();
                            });
                            actionsEl.appendChild(btn);
                        });
                        msg.bubbleEl.appendChild(actionsEl);
                    }
                    setStatus(guide && typeof guide.isActive === 'function' && guide.isActive() ? 'guiding' : 'online');
                });
            } else {
                addMessage('robot', finalText, local.actions || []);
                pushHistory('assistant', finalText);
                setStatus(guide && typeof guide.isActive === 'function' && guide.isActive() ? 'guiding' : 'online');
            }
        };

        form.addEventListener('submit', (e) => {
            e.preventDefault();
            handleUserQuestion(input.value);
            input.value = '';
        });

        const setupVoice = () => {
            if (!voiceBtn) return;
            const Rec = window.SpeechRecognition || window.webkitSpeechRecognition;
            if (!Rec) {
                voiceBtn.disabled = true;
                voiceBtn.classList.add('disabled');
                return;
            }

            let recognition = null;
            let listening = false;

            const stop = () => {
                listening = false;
                voiceBtn.classList.remove('btn-danger');
                voiceBtn.classList.add('btn-outline-secondary');
                voiceBtn.innerHTML = '<i class="bi bi-mic"></i>';
                voiceBtn.classList.remove('is-listening');
                setStatus(guide && typeof guide.isActive === 'function' && guide.isActive() ? 'guiding' : 'online');
                try { recognition && recognition.stop(); } catch (e) {}
            };

            const start = () => {
                if (listening) return;
                recognition = new Rec();
                recognition.lang = 'es-CL';
                recognition.interimResults = false;
                recognition.maxAlternatives = 1;

                recognition.onstart = () => {
                    listening = true;
                    voiceBtn.classList.remove('btn-outline-secondary');
                    voiceBtn.classList.add('btn-danger');
                    voiceBtn.innerHTML = '<i class="bi bi-mic-fill"></i>';
                    voiceBtn.classList.add('is-listening');
                    setStatus('listening');
                };
                recognition.onerror = () => stop();
                recognition.onend = () => stop();
                recognition.onresult = (event) => {
                    const t = event?.results?.[0]?.[0]?.transcript ? String(event.results[0][0].transcript).trim() : '';
                    if (!t) return;
                    input.value = t;
                    handleUserQuestion(t);
                    input.value = '';
                };

                try { recognition.start(); } catch (e) { stop(); }
            };

            voiceBtn.addEventListener('click', () => {
                if (listening) stop();
                else start();
            });

            panel.addEventListener('transitionend', () => {
                if (!panel.classList.contains('is-open')) stop();
            });
        };

        setupVoice();

        quick.addEventListener('click', (e) => {
            const btn = e.target && e.target.closest ? e.target.closest('button[data-rt-quick]') : null;
            if (!btn) return;
            const key = String(btn.getAttribute('data-rt-quick') || '');
            if (key === 'guide') startInteractiveGuide();
            if (key === 'howto') sectionHowTo();
            if (key === 'faq') openFAQ();
        });

        const setupNavbarSearch = () => {
            const inputEl = document.getElementById('navbarSearch');
            const resultsEl = document.getElementById('navbarSearchResults');
            if (!inputEl || !resultsEl) return;

            const roleId = parseInt(document.body?.dataset?.role || '0', 10) || 0;
            const isAdmin = roleId === 1 || roleId === 2;
            const isTeacher = roleId === 3;

            const items = (() => {
                const base = [
                    { label: 'Panel principal', href: 'dashboard.php', hint: 'dashboard', keywords: ['dashboard', 'panel', 'inicio', 'home'] },
                    { label: 'Registro actitudinal', href: 'tbl_notas.php', hint: 'evaluación', keywords: ['registro', 'actitudinal', 'notas', 'evaluar', 'indicadores'] },
                    { label: 'Reportes actitudinales', href: 'reportes_actitudinales.php', hint: 'reportes', keywords: ['reportes', 'avance', 'resultados', 'actitudinales'] },
                    { label: 'Informes', href: 'informes.php', hint: 'informes', keywords: ['informe', 'informes', 'pdf', 'reporte'] },
                ];
                if (isAdmin) {
                    base.push(
                        { label: 'Asistente configuración', href: 'asistente_configuracion_academica.php', hint: 'config académica', keywords: ['asistente', 'configuracion', 'académica', 'academica', 'wizard'] },
                        { label: 'Panel de control', href: 'panel_control_admin.php', hint: 'admin', keywords: ['panel', 'control', 'admin'] },
                        { label: 'Diagnóstico automático', href: 'diagnostico_sistema.php', hint: 'diagnóstico', keywords: ['diagnostico', 'diagnóstico', 'errores', 'estado'] },
                        { label: 'Parámetros del sistema', href: 'configuracion.php', hint: 'ajustes', keywords: ['parametros', 'parámetros', 'configuracion', 'ajustes'] },
                        { label: 'Estudiantes', href: 'crear_estudiante.php', hint: 'módulo', keywords: ['estudiantes', 'alumnos', 'matricula', 'matrícula'] },
                        { label: 'Usuarios', href: 'crear_profesor.php', hint: 'módulo', keywords: ['usuarios', 'docentes', 'profesores', 'cuentas'] },
                        { label: 'Cursos base', href: 'asistente_configuracion_academica.php?step=4', hint: 'config académica', keywords: ['cursos', 'curso', 'base'] },
                        { label: 'Indicadores', href: 'crear_indicador.php', hint: 'módulo', keywords: ['indicadores', 'descriptores'] },
                        { label: 'Carga masiva', href: 'carga_masiva.php', hint: 'importación', keywords: ['carga', 'masiva', 'importar', 'excel'] },
                    );
                }
                if (isTeacher) {
                    base.push({ label: 'Estudiantes', href: 'crear_estudiante.php', hint: 'módulo', keywords: ['estudiantes', 'alumnos'] });
                }
                return base;
            })();

            let open = false;
            let activeIndex = -1;
            let lastRendered = [];

            const close = () => {
                open = false;
                activeIndex = -1;
                resultsEl.classList.remove('is-open');
                resultsEl.innerHTML = '';
            };

            const setActive = (idx) => {
                activeIndex = idx;
                const rows = Array.from(resultsEl.querySelectorAll('[data-idx]'));
                rows.forEach((el) => el.classList.remove('active'));
                const activeEl = rows.find(el => parseInt(el.getAttribute('data-idx') || '-1', 10) === activeIndex);
                if (activeEl) activeEl.classList.add('active');
            };

            const render = (q) => {
                const query = String(q || '').trim().toLowerCase();
                if (!query) return close();

                const matches = items
                    .map((it) => {
                        const hay = [it.label, ...(it.keywords || [])].join(' ').toLowerCase();
                        const score = hay.includes(query) ? (it.label.toLowerCase().includes(query) ? 3 : 2) : 0;
                        return { it, score };
                    })
                    .filter(x => x.score > 0)
                    .sort((a, b) => b.score - a.score || a.it.label.localeCompare(b.it.label))
                    .slice(0, 10)
                    .map(x => x.it);

                if (!matches.length) {
                    resultsEl.innerHTML = `<div class="list-group-item text-muted">Sin resultados</div>`;
                    resultsEl.classList.add('is-open');
                    open = true;
                    activeIndex = -1;
                    lastRendered = [];
                    return;
                }

                lastRendered = matches;
                resultsEl.innerHTML = matches.map((m, idx) => `
                    <a class="list-group-item list-group-item-action" href="${m.href}" role="option" data-idx="${idx}">
                        <span>${m.label}</span>
                        <span class="navbar-search-hint">${m.hint || ''}</span>
                    </a>
                `).join('');
                resultsEl.classList.add('is-open');
                open = true;
                setActive(0);
            };

            inputEl.addEventListener('input', () => render(inputEl.value));
            inputEl.addEventListener('focus', () => render(inputEl.value));
            inputEl.addEventListener('keydown', (e) => {
                if (!open) return;
                if (e.key === 'Escape') { e.preventDefault(); close(); inputEl.blur(); return; }
                if (e.key === 'ArrowDown') { e.preventDefault(); setActive(Math.min((activeIndex < 0 ? 0 : activeIndex) + 1, lastRendered.length - 1)); return; }
                if (e.key === 'ArrowUp') { e.preventDefault(); setActive(Math.max((activeIndex < 0 ? 0 : activeIndex) - 1, 0)); return; }
                if (e.key === 'Enter') {
                    const target = resultsEl.querySelector(`[data-idx="${activeIndex}"]`);
                    if (target && target.getAttribute('href')) {
                        e.preventDefault();
                        window.location.href = target.getAttribute('href');
                    }
                }
            });

            document.addEventListener('click', (e) => {
                if (!open) return;
                const t = e.target;
                if (t === inputEl || resultsEl.contains(t)) return;
                close();
            });

            resultsEl.addEventListener('mousemove', (e) => {
                const row = e.target && e.target.closest ? e.target.closest('[data-idx]') : null;
                if (!row) return;
                const idx = parseInt(row.getAttribute('data-idx') || '-1', 10);
                if (idx >= 0) setActive(idx);
            });
        };

        setupNavbarSearch();

        if (isAdmin) {
            const settingsBtn = document.createElement('button');
            settingsBtn.type = 'button';
            settingsBtn.className = 'btn btn-outline-secondary';
            settingsBtn.textContent = 'Ajustes (Admin)';
            settingsBtn.addEventListener('click', openAdminSettings);
            quick.appendChild(settingsBtn);
        }

        const maybeHello = () => {
            const s = readSettings();
            if (!s.enabled) return;
            const sessKey = 'act:robotTutor:helloShown';
            try { if (sessionStorage.getItem(sessKey) === '1') return; } catch (e) {}
            try { sessionStorage.setItem(sessKey, '1'); } catch (e) {}

            const greetText = username
                ? `Hola, ${username}. ${roleWelcome(roleId)}`
                : `Hola. ${roleWelcome(roleId)}`;

            window.setTimeout(() => {
                showBubble({
                    title: 'Asistente Actitudinales',
                    text: greetText,
                    actions: [{ label: 'Abrir', onClick: openPanel, variant: 'btn-primary' }],
                    ttlMs: 9000
                });
            }, 650);
        };

        const maybeAutoSuggestion = () => {
            const s = readSettings();
            if (!s.enabled || !s.suggestionsEnabled) return;
            const sessKey = `act:robotTutor:autoShown:${pageKey}`;
            try { if (sessionStorage.getItem(sessKey) === '1') return; } catch (e) {}

            const suggest = (() => {
                if (pageKey.toLowerCase().includes('dashboard')) {
                    return {
                        title: '¿Primera vez aquí?',
                        text: 'Puedo guiarte paso a paso por las secciones principales.',
                        actions: [{ label: 'Guíame paso a paso', onClick: startInteractiveGuide, variant: 'btn-primary' }]
                    };
                }
                if (isTeacher && pageKey.toLowerCase().includes('tbl_notas')) {
                    return {
                        title: 'Sugerencia',
                        text: '¿Deseas evaluar indicadores actitudinales? Usa los filtros y abre la evaluación del estudiante.',
                        actions: [
                            { label: 'Mostrar guía', onClick: () => { openPanel(); sectionHowTo(); }, variant: 'btn-primary' }
                        ]
                    };
                }
                if (pageKey.toLowerCase().includes('reportes')) {
                    return {
                        title: 'Tip rápido',
                        text: 'Filtra por curso/estudiante y genera el informe desde esta sección.',
                        actions: [{ label: '¿Cómo usar?', onClick: () => { openPanel(); sectionHowTo(); } }]
                    };
                }
                if (isAdmin && pageKey.toLowerCase().includes('configuracion')) {
                    return {
                        title: 'Administración',
                        text: 'Desde aquí puedes configurar el sistema y resetear el Tour para todos.',
                        actions: [{ label: 'Ajustes del Robot', onClick: () => { openPanel(); openAdminSettings(); }, variant: 'btn-primary' }]
                    };
                }
                return null;
            })();

            if (!suggest) return;
            try { sessionStorage.setItem(sessKey, '1'); } catch (e) {}
            window.setTimeout(() => showBubble({ ...suggest, ttlMs: 11000 }), 900);
        };

        const maybePedagogicTip = () => {
            const s = readSettings();
            if (!s.enabled || !s.tipsEnabled || s.tipsMuted || !isTeacher) return;
            const modal = document.getElementById('modalNotas');
            if (!modal || typeof bootstrap === 'undefined' || !bootstrap.Modal) return;
            modal.addEventListener('shown.bs.modal', () => {
                const tips = [
                    'Las observaciones específicas mejoran el seguimiento del estudiante.',
                    'Describe la conducta observada y el contexto, no solo el resultado.',
                    'Usa indicadores para que el registro sea más claro y comparable.',
                    'Registra evidencias breves y concretas para facilitar retroalimentación.',
                ];
                const tip = tips[Math.floor(Math.random() * tips.length)];
                showBubble({
                    title: 'Tip pedagógico',
                    text: tip,
                    actions: [
                        { label: 'No mostrar más tips', onClick: () => storage.setBool(keys.tipsMuted, true), variant: 'btn-outline-secondary' },
                        { label: 'Abrir chat', onClick: openPanel, variant: 'btn-primary' }
                    ],
                    ttlMs: 10000
                });
            });
        };

        applySettingsToUI();
        hideBubble();
        maybeHello();
        maybeAutoSuggestion();
        maybePedagogicTip();
    })();
</script>

</body>
</html>
