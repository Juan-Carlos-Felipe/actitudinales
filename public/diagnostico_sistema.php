<?php
session_start();
$pagina = 'diagnostico_sistema';

if (!isset($_SESSION['user_id'])) {
    header("Location: index.php");
    exit;
}

if (!in_array((int)($_SESSION['id_rol'] ?? 0), [1, 2], true)) {
    header("Location: dashboard.php");
    exit;
}

require_once '../config/database.php';

$pdo = getDatabaseConnection();
$diag = getSystemDiagnostics($pdo);

$estadoBadge = static function (string $estado): array {
    if ($estado === 'correcto') return ['bg' => 'bg-success', 'label' => 'Correcto'];
    if ($estado === 'error_critico') return ['bg' => 'bg-danger', 'label' => 'Error crítico'];
    return ['bg' => 'bg-warning text-dark', 'label' => 'Advertencia'];
};

$hasCriticos = false;
foreach ($diag['checks'] as $c) {
    if (($c['estado'] ?? '') === 'error_critico') {
        $hasCriticos = true;
        break;
    }
}
?>

<?php include 'includes/header.php'; ?>
<?php include 'includes/navbar.php'; ?>

<main class="admin-main">
    <div class="container-fluid">
        <div class="page-header">
            <div class="page-block">
                <div class="row align-items-center">
                    <div class="col-md-12">
                        <div class="page-header-title">
                            <h5 class="mb-0">Diagnóstico Automático del Sistema</h5>
                        </div>
                        <ul class="breadcrumb">
                            <li class="breadcrumb-item"><a href="dashboard.php"><i class="bi bi-house"></i></a></li>
                            <li class="breadcrumb-item active">Diagnóstico</li>
                        </ul>
                    </div>
                </div>
            </div>
        </div>

        <div class="card shadow-sm border-0 mb-4">
            <div class="card-body d-flex align-items-center justify-content-between flex-wrap gap-2">
                <div>
                    <div class="fw-semibold">Año configurado: <?php echo (int)($diag['anio']['configurado'] ?? 0); ?></div>
                    <div class="text-muted small">
                        Año lectivo activo: <?php echo ($diag['anio']['id_activo'] ?? null) ? 'Sí' : 'No'; ?>
                        <?php if (($diag['anio']['id_activo'] ?? null)) : ?>
                            <span class="text-muted">· ID <?php echo (int)$diag['anio']['id_activo']; ?></span>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="d-flex align-items-center gap-2">
                    <a class="btn btn-outline-secondary" href="diagnostico_sistema.php"><i class="bi bi-arrow-repeat"></i> Ejecutar nuevamente</a>
                    <a class="btn btn-primary" href="panel_control_admin.php"><i class="bi bi-speedometer2"></i> Ir a Panel</a>
                </div>
            </div>
        </div>

        <?php if ($hasCriticos) : ?>
            <div class="alert alert-danger d-flex align-items-start gap-2">
                <i class="bi bi-exclamation-triangle"></i>
                <div>
                    <div class="fw-semibold">Hay errores críticos que impiden operar el sistema</div>
                    <div class="small">Corrige los puntos marcados como Error crítico antes de continuar con la operación diaria.</div>
                </div>
            </div>
        <?php endif; ?>

        <div class="row g-3">
            <?php foreach (($diag['checks'] ?? []) as $check) : ?>
                <?php $badge = $estadoBadge((string)($check['estado'] ?? 'advertencia')); ?>
                <div class="col-12 col-xl-6">
                    <div class="card shadow-sm border-0 h-100">
                        <div class="card-body">
                            <div class="d-flex align-items-start justify-content-between gap-2">
                                <div class="fw-semibold"><?php echo htmlspecialchars((string)($check['titulo'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></div>
                                <span class="badge <?php echo $badge['bg']; ?>"><?php echo $badge['label']; ?></span>
                            </div>
                            <div class="text-muted small mt-2">
                                <?php echo htmlspecialchars((string)($check['detalle'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>
                            </div>
                            <?php if (isset($check['accion']['url'], $check['accion']['label']) && $check['accion']['url'] && $check['accion']['label']) : ?>
                                <div class="mt-3">
                                    <a class="btn btn-sm btn-outline-primary" href="<?php echo htmlspecialchars((string)$check['accion']['url'], ENT_QUOTES, 'UTF-8'); ?>">
                                        <?php echo htmlspecialchars((string)$check['accion']['label'], ENT_QUOTES, 'UTF-8'); ?>
                                    </a>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</main>

<?php include 'includes/footer.php'; ?>

