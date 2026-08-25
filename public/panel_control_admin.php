<?php
session_start();
$pagina = 'panel_control_admin';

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
$anioId = $diag['anio']['id_para_validacion'] ?? null;

$apoderadosTotal = dbTableExists($pdo, 'apoderados') ? (int)$pdo->query("SELECT COUNT(*) FROM apoderados")->fetchColumn() : 0;

$asignaturasSinDepartamento = null;
if (dbTableExists($pdo, 'asignaturas') && dbColumnExists($pdo, 'asignaturas', 'departamento_id')) {
    $asignaturasSinDepartamento = (int)$pdo->query("SELECT COUNT(*) FROM asignaturas WHERE departamento_id IS NULL")->fetchColumn();
}

$estudiantesSinMatricula = null;
if ($anioId && dbTableExists($pdo, 'alumnos') && dbTableExists($pdo, 'matriculas')) {
    $whereActivos = dbColumnExists($pdo, 'alumnos', 'estado') ? "WHERE a.estado = 1" : "";
    $stmt = $pdo->prepare("
        SELECT COUNT(*) AS total
        FROM alumnos a
        $whereActivos
          AND NOT EXISTS (
            SELECT 1
            FROM matriculas m
            WHERE m.id_alumno = a.id_alumno
              AND m.id_anio_lectivo = :id_anio
          )
    ");
    $stmt->execute([':id_anio' => $anioId]);
    $estudiantesSinMatricula = (int)$stmt->fetchColumn();
}

$departamentosSinIndicadores = null;
if (dbTableExists($pdo, 'departamentos') && dbTableExists($pdo, 'departamento_indicador')) {
    $departamentosSinIndicadores = (int)$pdo->query("
        SELECT COUNT(*) AS total
        FROM departamentos d
        WHERE d.estado = 1
          AND NOT EXISTS (
            SELECT 1
            FROM departamento_indicador di
            WHERE di.departamento_id = d.id
              AND di.activo = 1
          )
    ")->fetchColumn();
}

$metricCard = static function (string $label, $value, string $icon, string $class = 'text-primary'): string {
    $v = is_numeric($value) ? (string)(int)$value : (string)$value;
    return '
        <div class="col-12 col-sm-6 col-xl-3">
            <div class="card shadow-sm border-0 h-100">
                <div class="card-body">
                    <div class="d-flex align-items-center justify-content-between">
                        <div>
                            <div class="text-muted small">' . htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . '</div>
                            <div class="fs-4 fw-semibold">' . htmlspecialchars($v, ENT_QUOTES, 'UTF-8') . '</div>
                        </div>
                        <div class="' . htmlspecialchars($class, ENT_QUOTES, 'UTF-8') . ' fs-3">
                            <i class="bi ' . htmlspecialchars($icon, ENT_QUOTES, 'UTF-8') . '"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    ';
};

$configItem = static function (string $label, ?int $value, string $url): string {
    $v = $value === null ? '-' : (string)$value;
    $badgeClass = ($value !== null && $value > 0) ? 'bg-warning text-dark' : 'bg-success';
    $badgeLabel = ($value !== null && $value > 0) ? $v : 'OK';
    return '
        <li class="list-group-item d-flex align-items-center justify-content-between flex-wrap gap-2">
            <div>' . htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . '</div>
            <div class="d-flex align-items-center gap-2">
                <span class="badge ' . $badgeClass . '">' . htmlspecialchars($badgeLabel, ENT_QUOTES, 'UTF-8') . '</span>
                <a class="btn btn-sm btn-outline-primary" href="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '">Corregir</a>
            </div>
        </li>
    ';
};

$seccionesSinMalla = null;
$asignaturasSinDocente = null;
$seccionesSinJefe = null;
foreach (($diag['checks'] ?? []) as $c) {
    if (($c['key'] ?? '') === 'malla_activa') {
        if (preg_match('/(\d+)/', (string)($c['detalle'] ?? ''), $m)) $seccionesSinMalla = (int)$m[1];
        if (($c['estado'] ?? '') === 'correcto') $seccionesSinMalla = 0;
    }
    if (($c['key'] ?? '') === 'docentes_asignados') {
        if (preg_match('/(\d+)/', (string)($c['detalle'] ?? ''), $m)) $asignaturasSinDocente = (int)$m[1];
        if (($c['estado'] ?? '') === 'correcto') $asignaturasSinDocente = 0;
    }
    if (($c['key'] ?? '') === 'docente_jefe') {
        if (preg_match('/(\d+)/', (string)($c['detalle'] ?? ''), $m)) $seccionesSinJefe = (int)$m[1];
        if (($c['estado'] ?? '') === 'correcto') $seccionesSinJefe = 0;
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
                            <h5 class="mb-0">Panel de Control del Administrador</h5>
                        </div>
                        <ul class="breadcrumb">
                            <li class="breadcrumb-item"><a href="dashboard.php"><i class="bi bi-house"></i></a></li>
                            <li class="breadcrumb-item active">Panel Admin</li>
                        </ul>
                    </div>
                </div>
            </div>
        </div>

        <div class="row g-3 mb-3">
            <?php
                echo $metricCard('Año activo', ($diag['anio']['id_activo'] ?? null) ? 'Sí' : 'No', 'bi-calendar-check', ($diag['anio']['id_activo'] ?? null) ? 'text-success' : 'text-danger');
                echo $metricCard('Cursos base', $diag['summary']['cursos_base'] ?? 0, 'bi-collection');
                echo $metricCard('Secciones del año', $diag['summary']['secciones_anio'] ?? 0, 'bi-diagram-3');
                echo $metricCard('Estudiantes matriculados', $diag['summary']['matriculas'] ?? 0, 'bi-people');
                echo $metricCard('Docentes', $diag['summary']['docentes'] ?? 0, 'bi-person-badge');
                echo $metricCard('Apoderados', $apoderadosTotal, 'bi-person-heart');
                echo $metricCard('Asignaturas', $diag['summary']['asignaturas'] ?? 0, 'bi-journal-text');
                echo $metricCard('Indicadores', $diag['summary']['indicadores'] ?? 0, 'bi-clipboard-data');
            ?>
        </div>

        <div class="row g-3">
            <div class="col-12 col-xl-7">
                <div class="card shadow-sm border-0 h-100">
                    <div class="card-header bg-white border-bottom-0 d-flex align-items-center justify-content-between flex-wrap gap-2">
                        <div class="fw-semibold">Estado de configuración</div>
                        <a class="btn btn-sm btn-outline-secondary" href="diagnostico_sistema.php"><i class="bi bi-bug"></i> Ver diagnóstico</a>
                    </div>
                    <div class="card-body p-0">
                        <ul class="list-group list-group-flush">
                            <?php
                                echo $configItem('Secciones sin malla', $seccionesSinMalla, 'asistente_configuracion_academica.php?step=8');
                                echo $configItem('Asignaturas sin docente', $asignaturasSinDocente, 'asistente_configuracion_academica.php?step=10');
                                echo $configItem('Secciones sin docente jefe', $seccionesSinJefe, 'asistente_configuracion_academica.php?step=11');
                                echo $configItem('Estudiantes sin matrícula', $estudiantesSinMatricula, 'asistente_configuracion_academica.php?step=9');
                                echo $configItem('Asignaturas sin departamento', $asignaturasSinDepartamento, 'asistente_configuracion_academica.php?step=7');
                                echo $configItem('Departamentos sin indicadores', $departamentosSinIndicadores, 'asistente_configuracion_academica.php?step=12');
                            ?>
                        </ul>
                    </div>
                </div>
            </div>

            <div class="col-12 col-xl-5">
                <div class="card shadow-sm border-0 mb-3">
                    <div class="card-header bg-white border-bottom-0">
                        <div class="fw-semibold">Acciones rápidas</div>
                    </div>
                    <div class="card-body">
                        <div class="d-grid gap-2">
                            <a class="btn btn-outline-primary" href="asistente_configuracion_academica.php?step=2"><i class="bi bi-calendar-plus"></i> Crear año académico</a>
                            <a class="btn btn-outline-primary" href="asistente_configuracion_academica.php?step=5"><i class="bi bi-diagram-3"></i> Generar secciones</a>
                            <a class="btn btn-outline-primary" href="asistente_configuracion_academica.php?step=8"><i class="bi bi-diagram-2"></i> Configurar malla</a>
                            <a class="btn btn-outline-primary" href="asistente_configuracion_academica.php?step=9"><i class="bi bi-upload"></i> Importar usuarios</a>
                            <a class="btn btn-outline-primary" href="asistente_configuracion_academica.php?step=10"><i class="bi bi-person-lines-fill"></i> Asignar docentes</a>
                            <a class="btn btn-outline-primary" href="asistente_configuracion_academica.php?step=12"><i class="bi bi-clipboard-check"></i> Configurar indicadores</a>
                            <a class="btn btn-primary" href="diagnostico_sistema.php"><i class="bi bi-bug-fill"></i> Ejecutar diagnóstico</a>
                        </div>
                    </div>
                </div>

                <div class="card shadow-sm border-0">
                    <div class="card-header bg-white border-bottom-0">
                        <div class="fw-semibold">Acceso configuración</div>
                    </div>
                    <div class="card-body">
                        <div class="d-grid gap-2">
                            <a class="btn btn-outline-secondary" href="asistente_configuracion_academica.php"><i class="bi bi-magic"></i> Asistente de configuración</a>
                            <a class="btn btn-outline-secondary" href="crear_indicador.php"><i class="bi bi-plus-square"></i> Crear indicador</a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</main>

<?php include 'includes/footer.php'; ?>

