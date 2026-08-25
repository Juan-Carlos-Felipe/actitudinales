<?php
session_start();
$pagina = 'indicadores';

if (!isset($_SESSION['user_id'])) {
    header("Location: index.php");
    exit;
}

if ((int)($_SESSION['id_rol'] ?? 0) !== 1) {
    header("Location: dashboard.php");
    exit;
}

$username = $_SESSION['username'] ?? 'Invitado';

require_once '../config/database.php';

// Obtener todos los indicadores con sus descriptores
try {
    $conexion = getDatabaseConnection();
    ensureIndicadoresDepartamentoSchema($conexion);

    $stmtDept = $conexion->query("SELECT id, nombre, descripcion, estado FROM departamentos ORDER BY nombre ASC");
    $departamentos = $stmtDept->fetchAll(PDO::FETCH_ASSOC);

    // Consulta principal para obtener indicadores
    $query = "
        SELECT
            i.id,
            i.descripcion,
            i.norma,
            i.tipo,
            i.estado,
            COALESCE(GROUP_CONCAT(DISTINCT d.nombre ORDER BY d.nombre SEPARATOR ', '), '') AS departamentos
        FROM indicadores i
        LEFT JOIN departamento_indicador di ON di.indicador_id = i.id AND di.activo = 1
        LEFT JOIN departamentos d ON d.id = di.departamento_id
        GROUP BY i.id
        ORDER BY i.id ASC
    ";
    $stmt = $conexion->query($query);

    $todos_indicadores = [];
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        // Consulta separada para descriptores
        $descriptores_query = "
            SELECT id, descriptor, orden_visual, estado
            FROM descriptores
            WHERE indicator_id = :indicator_id
            ORDER BY orden_visual ASC, id ASC
        ";
        $stmt_descriptores = $conexion->prepare($descriptores_query);
        $stmt_descriptores->execute(['indicator_id' => $row['id']]);
        $descriptores = $stmt_descriptores->fetchAll(PDO::FETCH_ASSOC);

        $row['descriptores'] = $descriptores;
        $todos_indicadores[] = $row;
    }
} catch (PDOException $e) {
    error_log("Error: " . $e->getMessage());
    $todos_indicadores = [];
    $departamentos = [];
}
?>

<?php include 'includes/header.php'; ?>
<!-- Select2 CSS -->
<link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/select2-bootstrap-5-theme@1.3.0/dist/select2-bootstrap-5-theme.min.css" />

<style>
    #tabla-indicadores td:last-child { white-space: nowrap; }
    .act-actions.btn-group .btn {
        width: 34px;
        height: 34px;
        padding: 0;
        display: inline-flex;
        align-items: center;
        justify-content: center;
    }
</style>

<?php include 'includes/navbar.php'; ?>

<!-- [ Main Content ] start -->
<main class="admin-main">
    <div class="container-fluid">
        <!-- [ breadcrumb ] start -->
        <div class="page-header">
            <div class="page-block">
                <div class="row align-items-center">
                    <div class="col-md-12">
                        <div class="page-header-title">
                            <h5 class="mb-3">Gestión de Indicadores</h5>
                        </div>
                        <ul class="breadcrumb">
                            <li class="breadcrumb-item"><a href="dashboard.php"><i class="bi bi-house"></i></a></li>
                            <li class="breadcrumb-item"><a href="#!">Configuración</a></li>
                            <li class="breadcrumb-item active">Indicadores</li>
                        </ul>
                    </div>
                </div>
            </div>
        </div>
        <!-- [ breadcrumb ] end -->

        <!-- [ Main Content ] start -->
        <div class="row">
            <div class="col-md-12">
                <div class="card">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <h5>Indicadores Registrados</h5>
                        <button type="button" class="btn btn-primary" onclick="abrirModalIndicador()">
                            <i class="bi bi-plus-lg"></i> Nuevo Indicador
                        </button>
                    </div>
                    <div class="card-body">
                        <ul class="nav nav-tabs mb-3" role="tablist">
                            <li class="nav-item" role="presentation">
                                <button class="nav-link active" id="tab-indicadores" data-bs-toggle="tab" data-bs-target="#pane-indicadores" type="button" role="tab">Indicadores</button>
                            </li>
                            <li class="nav-item" role="presentation">
                                <button class="nav-link" id="tab-departamentos" data-bs-toggle="tab" data-bs-target="#pane-departamentos" type="button" role="tab">Departamentos</button>
                            </li>
                            <li class="nav-item" role="presentation">
                                <button class="nav-link" id="tab-asignacion" data-bs-toggle="tab" data-bs-target="#pane-asignacion" type="button" role="tab">Indicadores por Departamento</button>
                            </li>
                            <li class="nav-item" role="presentation">
                                <button class="nav-link" id="tab-asignaturas" data-bs-toggle="tab" data-bs-target="#pane-asignaturas" type="button" role="tab">Asignaturas</button>
                            </li>
                            <li class="nav-item" role="presentation">
                                <button class="nav-link" id="tab-descriptores" data-bs-toggle="tab" data-bs-target="#pane-descriptores" type="button" role="tab">Descriptores</button>
                            </li>
                        </ul>

                        <div class="tab-content">
                            <div class="tab-pane fade show active" id="pane-indicadores" role="tabpanel" aria-labelledby="tab-indicadores">
                                <div class="row g-3 mb-3">
                                    <div class="col-md-6">
                                        <input type="text" class="form-control" id="buscarIndicadores" placeholder="Buscar indicador...">
                                    </div>
                                    <div class="col-md-6">
                                        <select class="form-select" id="filtroDepartamentoIndicadores">
                                            <option value="">Todos los departamentos</option>
                                            <?php foreach ($departamentos as $d): ?>
                                                <option value="<?php echo (int)$d['id']; ?>"><?php echo htmlspecialchars($d['nombre']); ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                </div>

                                <?php if (!empty($todos_indicadores)): ?>
                                    <div class="table-responsive">
                                        <table class="table table-hover table-bordered align-middle" id="tabla-indicadores">
                                            <thead class="table-light">
                                                <tr>
                                                    <th style="width: 60px">N°</th>
                                                    <th>Indicador</th>
                                                    <th>Norma</th>
                                                    <th style="width: 120px">Tipo</th>
                                                    <th style="width: 220px">Departamentos</th>
                                                    <th style="width: 110px">Estado</th>
                                                    <th style="width: 100px" class="text-center">Detalles</th>
                                                    <th style="width: 140px" class="text-center">Acciones</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php foreach ($todos_indicadores as $index => $indicador): ?>
                                                    <?php
                                                        $tipoVal = (string)($indicador['tipo'] ?? 'general');
                                                        $tipoVal = $tipoVal === 'especifico' ? 'especifico' : 'general';
                                                        $tipoLabel = $tipoVal === 'general' ? 'General' : 'Específico';
                                                        $tipoBadge = $tipoVal === 'general' ? 'text-bg-primary' : 'text-bg-warning';

                                                        $deptStr = (string)($indicador['departamentos'] ?? '');
                                                        $deptList = array_values(array_filter(array_map('trim', preg_split('/\s*,\s*/', $deptStr))));
                                                        $hasGeneral = in_array('General', $deptList, true);
                                                        $isShared = $hasGeneral && count($deptList) > 1;
                                                    ?>
                                                    <tr data-departamentos="<?php echo htmlspecialchars((string)$indicador['departamentos']); ?>">
                                                        <td><?php echo $index + 1; ?></td>
                                                        <td><?php echo htmlspecialchars($indicador['descripcion']); ?></td>
                                                        <td><?php echo htmlspecialchars($indicador['norma']); ?></td>
                                                        <td>
                                                            <span class="badge <?php echo $tipoBadge; ?>"><?php echo $tipoLabel; ?></span>
                                                            <?php if ($isShared): ?>
                                                                <span class="badge text-bg-danger ms-1" data-bs-toggle="tooltip" title="Este indicador está asignado a General y a otros departamentos. Los descriptores se comparten en todos los departamentos asignados. Si necesitas descriptores distintos por departamento, clona el indicador.">Compartido</span>
                                                            <?php endif; ?>
                                                        </td>
                                                        <td>
                                                            <?php if (empty($deptList)): ?>
                                                                <span class="badge text-bg-secondary">Sin asignación</span>
                                                            <?php else: ?>
                                                                <?php foreach ($deptList as $dn): ?>
                                                                    <?php $cls = ($dn === 'General') ? 'text-bg-primary' : 'text-bg-light border text-dark'; ?>
                                                                    <span class="badge <?php echo $cls; ?> me-1 mb-1"><?php echo htmlspecialchars($dn); ?></span>
                                                                <?php endforeach; ?>
                                                            <?php endif; ?>
                                                        </td>
                                                        <td>
                                                            <?php if ((int)($indicador['estado'] ?? 1) === 1): ?>
                                                                <span class="badge bg-success">Activo</span>
                                                            <?php else: ?>
                                                                <span class="badge bg-secondary">Inactivo</span>
                                                            <?php endif; ?>
                                                        </td>
                                                        <td class="text-center">
                                                            <button class="btn btn-sm btn-info text-white"
                                                                    type="button"
                                                                    data-bs-toggle="collapse"
                                                                    data-bs-target="#collapse<?php echo $indicador['id']; ?>"
                                                                    aria-expanded="false"
                                                                    aria-controls="collapse<?php echo $indicador['id']; ?>">
                                                                <i class="bi bi-eye"></i> Ver
                                                            </button>
                                                        </td>
                                                        <td class="text-center">
                                                            <div class="btn-group btn-group-sm act-actions" role="group">
                                                                <button class="btn btn-primary"
                                                                        type="button"
                                                                        onclick='editarIndicador(<?php echo $indicador['id']; ?>)'
                                                                        title="Editar"
                                                                        aria-label="Editar">
                                                                    <i class="bi bi-pencil"></i>
                                                                </button>
                                                                <button class="btn btn-outline-secondary"
                                                                        type="button"
                                                                        onclick='abrirGestionDescriptores(<?php echo $indicador["id"]; ?>)'
                                                                        title="Descriptores"
                                                                        aria-label="Descriptores">
                                                                    <i class="bi bi-list-check"></i>
                                                                </button>
                                                                <button class="btn btn-outline-danger"
                                                                        type="button"
                                                                        onclick="eliminarIndicador(<?php echo $indicador['id']; ?>)"
                                                                        title="Desactivar"
                                                                        aria-label="Desactivar">
                                                                    <i class="bi bi-slash-circle"></i>
                                                                </button>
                                                                <button class="btn btn-outline-primary"
                                                                        type="button"
                                                                        onclick="abrirModalClonarIndicador(<?php echo $indicador['id']; ?>)"
                                                                        title="Clonar"
                                                                        aria-label="Clonar">
                                                                    <i class="bi bi-files"></i>
                                                                </button>
                                                            </div>
                                                        </td>
                                                    </tr>
                                                    <tr>
                                                        <td colspan="8" class="p-0 border-0">
                                                            <div class="collapse" id="collapse<?php echo $indicador['id']; ?>">
                                                                <div class="card card-body bg-light m-3 border">
                                                                    <div class="d-flex justify-content-between align-items-center mb-2">
                                                                        <h6 class="fw-bold text-primary mb-0">Descriptores Asociados</h6>
                                                                        <button class="btn btn-sm btn-outline-primary" type="button" onclick="abrirGestionDescriptores(<?php echo $indicador['id']; ?>)">
                                                                            <i class="bi bi-gear"></i> Gestionar
                                                                        </button>
                                                                    </div>
                                                                    <?php if (!empty($indicador['descriptores'])): ?>
                                                                        <ul class="list-group list-group-flush">
                                                                            <?php foreach ($indicador['descriptores'] as $descriptor): ?>
                                                                                <?php if ((int)($descriptor['estado'] ?? 1) !== 1) continue; ?>
                                                                                <li class="list-group-item bg-transparent py-1">
                                                                                    <i class="bi bi-check2-circle text-success me-2"></i>
                                                                                    <?php echo htmlspecialchars($descriptor['descriptor']); ?>
                                                                                </li>
                                                                            <?php endforeach; ?>
                                                                        </ul>
                                                                    <?php else: ?>
                                                                        <p class="text-muted mb-0 f-st-italic">No hay descriptores registrados.</p>
                                                                    <?php endif; ?>
                                                                </div>
                                                            </div>
                                                        </td>
                                                    </tr>
                                                <?php endforeach; ?>
                                            </tbody>
                                        </table>
                                    </div>
                                <?php else: ?>
                                    <div class="alert alert-info text-center">
                                        <i class="bi bi-info-circle me-2"></i> No hay indicadores registrados en el sistema.
                                    </div>
                                <?php endif; ?>
                            </div>

                            <div class="tab-pane fade" id="pane-departamentos" role="tabpanel" aria-labelledby="tab-departamentos">
                                <div class="d-flex justify-content-between align-items-center mb-3">
                                    <div class="text-muted">Administre departamentos y su estado.</div>
                                    <button type="button" class="btn btn-primary" onclick="abrirModalDepartamento()">
                                        <i class="bi bi-plus-lg"></i> Nuevo Departamento
                                    </button>
                                </div>
                                <div class="table-responsive">
                                    <table class="table table-hover table-bordered align-middle" id="tabla-departamentos">
                                        <thead class="table-light">
                                            <tr>
                                                <th style="width: 80px">ID</th>
                                                <th>Nombre</th>
                                                <th>Descripción</th>
                                                <th style="width: 110px">Estado</th>
                                                <th style="width: 120px" class="text-center">Acciones</th>
                                            </tr>
                                        </thead>
                                        <tbody id="tbody-departamentos"></tbody>
                                    </table>
                                </div>
                            </div>

                            <div class="tab-pane fade" id="pane-asignacion" role="tabpanel" aria-labelledby="tab-asignacion">
                                <div class="row g-3 align-items-end mb-3">
                                    <div class="col-md-6">
                                        <label class="form-label">Departamento</label>
                                        <select class="form-select" id="selectDeptAsignacion">
                                            <option value="">Seleccione un departamento</option>
                                            <?php foreach ($departamentos as $d): ?>
                                                <option value="<?php echo (int)$d['id']; ?>"><?php echo htmlspecialchars($d['nombre']); ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="col-md-6 text-md-end">
                                        <button type="button" class="btn btn-outline-primary" onclick="abrirModalAgregarIndicadores()">
                                            <i class="bi bi-link-45deg"></i> Agregar indicadores existentes
                                        </button>
                                    </div>
                                </div>

                                <div class="table-responsive">
                                    <table class="table table-hover table-bordered align-middle" id="tabla-depto-indicadores">
                                        <thead class="table-light">
                                            <tr>
                                                <th style="width: 90px">Orden</th>
                                                <th>Indicador</th>
                                                <th style="width: 110px">Activo</th>
                                                <th style="width: 130px" class="text-center">Acciones</th>
                                            </tr>
                                        </thead>
                                        <tbody id="tbody-depto-indicadores"></tbody>
                                    </table>
                                </div>
                            </div>

                            <div class="tab-pane fade" id="pane-asignaturas" role="tabpanel" aria-labelledby="tab-asignaturas">
                                <div class="text-muted mb-3">Asocie cada asignatura a un departamento para filtrar indicadores automáticamente.</div>
                                <div class="table-responsive">
                                    <table class="table table-hover table-bordered align-middle" id="tabla-asignaturas">
                                        <thead class="table-light">
                                            <tr>
                                                <th style="width: 110px">ID</th>
                                                <th>Asignatura</th>
                                                <th style="width: 260px">Departamento</th>
                                            </tr>
                                        </thead>
                                        <tbody id="tbody-asignaturas"></tbody>
                                    </table>
                                </div>
                            </div>

                            <div class="tab-pane fade" id="pane-descriptores" role="tabpanel" aria-labelledby="tab-descriptores">
                                <div class="row g-3 align-items-end mb-3">
                                    <div class="col-md-8">
                                        <label class="form-label">Indicador</label>
                                        <select class="form-select" id="selectIndicadorDescriptores"></select>
                                    </div>
                                    <div class="col-md-4 text-md-end">
                                        <button type="button" class="btn btn-outline-primary" onclick="cargarDescriptoresSeleccionados()">
                                            <i class="bi bi-arrow-repeat"></i> Cargar
                                        </button>
                                        <button type="button" class="btn btn-primary" onclick="guardarDescriptoresAvanzados()">
                                            <i class="bi bi-save"></i> Guardar
                                        </button>
                                    </div>
                                </div>

                                <div class="table-responsive">
                                    <table class="table table-hover table-bordered align-middle" id="tabla-descriptores">
                                        <thead class="table-light">
                                            <tr>
                                                <th style="width: 90px">Orden</th>
                                                <th style="width: 220px">Nivel</th>
                                                <th style="width: 220px">Título</th>
                                                <th>Descripción</th>
                                                <th style="width: 120px">Valor</th>
                                                <th style="width: 110px">Estado</th>
                                                <th style="width: 90px" class="text-center">Quitar</th>
                                            </tr>
                                        </thead>
                                        <tbody id="tbody-descriptores"></tbody>
                                    </table>
                                </div>
                                <button type="button" class="btn btn-outline-success" onclick="agregarFilaDescriptorAvanzado()">
                                    <i class="bi bi-plus-lg"></i> Agregar descriptor
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>   
        </div>
    </div>
</main>

<!-- Modal Crear/Editar Indicador -->
<div class="modal fade" id="modalIndicador" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title" id="modalIndicadorTitle">Nuevo Indicador</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <form id="formIndicador">
                    <input type="hidden" id="indicador_id" name="id_indicador">
                    
                    <div class="mb-3">
                        <label class="form-label fw-bold">Título del Indicador <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" id="descripcion" name="descripcion" placeholder="Ej: Responsabilidad y Compromiso" required>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-bold">Norma Asociada <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" id="norma" name="norma" placeholder="Ej: Cumple con los plazos establecidos" required>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-bold">Contexto IA (positivo)</label>
                        <textarea class="form-control" id="contexto_positivo" name="contexto_positivo" rows="2" placeholder="Ej: participa, colabora, respeta turnos"></textarea>
                        <small class="text-muted mt-1 d-block">Sepáralo por coma. Puedes incluir frases completas.</small>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-bold">Contexto IA (negativo)</label>
                        <textarea class="form-control" id="contexto_negativo" name="contexto_negativo" rows="2" placeholder="Ej: interrumpe, habla encima, no respeta turnos"></textarea>
                        <small class="text-muted mt-1 d-block">Sepáralo por coma. Puedes incluir frases completas.</small>
                    </div>

                    <div class="row g-3 mb-3">
                        <div class="col-md-6">
                            <label class="form-label fw-bold">Tipo</label>
                            <select class="form-select" id="tipo" name="tipo">
                                <option value="general">General</option>
                                <option value="especifico">Específico</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-bold">Estado</label>
                            <select class="form-select" id="estado" name="estado">
                                <option value="1">Activo</option>
                                <option value="0">Inactivo</option>
                            </select>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-bold">Departamentos</label>
                        <select class="form-select" id="departamento_ids" name="departamento_ids[]" multiple size="6">
                            <?php foreach ($departamentos as $d): ?>
                                <option value="<?php echo (int)$d['id']; ?>"><?php echo htmlspecialchars($d['nombre']); ?></option>
                            <?php endforeach; ?>
                        </select>
                        <small class="text-muted mt-1 d-block">Si no selecciona ninguno, se asigna a “General”.</small>
                        <div class="alert alert-warning py-2 mt-2 mb-0 d-none" id="departamentoWarning"></div>
                    </div>

                    <div class="mb-3">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <label class="form-label fw-bold mb-0">Descriptores <span class="text-danger">*</span></label>
                            <button type="button" class="btn btn-sm btn-success" onclick="agregarDescriptor()">
                                <i class="bi bi-plus-lg"></i> Agregar
                            </button>
                        </div>
                        <div id="descriptorsContainer" class="bg-light p-3 rounded border" style="max-height: 300px; overflow-y: auto;">
                            <!-- Los inputs de descriptores se generarán aquí -->
                        </div>
                        <small class="text-muted mt-1 d-block">Agregue al menos un descriptor para evaluar este indicador.</small>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                <button type="button" class="btn btn-primary" onclick="guardarIndicador()">
                    <i class="bi bi-save me-2"></i>Guardar Indicador
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Modal Clonar Indicador -->
<div class="modal fade" id="modalClonarIndicador" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title">Clonar Indicador</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" id="clonar_indicador_id">
                <div class="mb-3">
                    <label class="form-label fw-bold">Departamentos destino <span class="text-danger">*</span></label>
                    <select class="form-select" id="clonar_departamento_ids" multiple size="8">
                        <?php foreach ($departamentos as $d): ?>
                            <option value="<?php echo (int)$d['id']; ?>"><?php echo htmlspecialchars($d['nombre']); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <small class="text-muted mt-1 d-block">Copia el indicador y sus descriptores a los departamentos seleccionados.</small>
                </div>

                <div class="row g-3">
                    <div class="col-12 col-md-6">
                        <label class="form-label fw-bold">Tipo del clon</label>
                        <select class="form-select" id="clonar_tipo">
                            <option value="especifico" selected>Específico</option>
                            <option value="general">General</option>
                        </select>
                    </div>
                    <div class="col-12 col-md-6 d-flex align-items-end">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" id="clonar_mover" checked>
                            <label class="form-check-label" for="clonar_mover">
                                Mover asignación (evita duplicados)
                            </label>
                        </div>
                    </div>
                </div>

                <div class="alert alert-info py-2 mt-3 mb-0">
                    Úsalo cuando un indicador “General + Departamento” se vuelve confuso porque necesitas descriptores diferentes.
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                <button type="button" class="btn btn-primary" onclick="clonarIndicador()">
                    <i class="bi bi-files me-2"></i>Clonar
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Modal Crear/Editar Departamento -->
<div class="modal fade" id="modalDepartamento" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title" id="modalDepartamentoTitle">Nuevo Departamento</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <form id="formDepartamento">
                    <input type="hidden" id="departamento_id" name="id">
                    <div class="mb-3">
                        <label class="form-label fw-bold">Nombre <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" id="departamento_nombre" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-bold">Descripción</label>
                        <input type="text" class="form-control" id="departamento_descripcion">
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-bold">Estado</label>
                        <select class="form-select" id="departamento_estado">
                            <option value="1">Activo</option>
                            <option value="0">Inactivo</option>
                        </select>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                <button type="button" class="btn btn-primary" onclick="guardarDepartamento()">
                    <i class="bi bi-save me-2"></i>Guardar
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Modal Agregar Indicadores a Departamento -->
<div class="modal fade" id="modalAgregarIndicadores" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title">Agregar Indicadores</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-md-6">
                        <input type="text" class="form-control" id="buscarIndicadoresModal" placeholder="Buscar...">
                    </div>
                    <div class="col-md-6 text-md-end">
                        <button type="button" class="btn btn-outline-secondary" onclick="seleccionarTodosIndicadoresModal(true)">Seleccionar todo</button>
                        <button type="button" class="btn btn-outline-secondary" onclick="seleccionarTodosIndicadoresModal(false)">Limpiar</button>
                    </div>
                </div>
                <div class="mt-3 border rounded" style="max-height: 360px; overflow-y: auto;">
                    <div class="list-group list-group-flush" id="listaIndicadoresModal"></div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cerrar</button>
                <button type="button" class="btn btn-primary" onclick="confirmarAgregarIndicadores()">
                    <i class="bi bi-link-45deg me-2"></i>Agregar seleccionados
                </button>
            </div>
        </div>
    </div>
</div>

<?php include 'includes/footer.php'; ?>

<!-- Select2 JS -->
<script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>

<script>
const ajaxUrl = 'ajax/departamentos_indicadores.php';
const DEPARTAMENTOS = <?php echo json_encode(array_values($departamentos), JSON_UNESCAPED_UNICODE); ?>;

function initTooltips() {
    var tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'));
    tooltipTriggerList.map(function(tooltipTriggerEl) {
        return new bootstrap.Tooltip(tooltipTriggerEl);
    });
}

async function postAjax(action, data = {}) {
    const formData = new FormData();
    formData.append('action', action);
    Object.entries(data).forEach(([k, v]) => {
        if (Array.isArray(v)) {
            formData.append(k, JSON.stringify(v));
        } else if (v !== undefined) {
            formData.append(k, v);
        }
    });
    const response = await fetch(ajaxUrl, { method: 'POST', body: formData });
    const json = await response.json().catch(() => ({ success: false, error: 'Respuesta inválida' }));
    if (!response.ok || json.success === false) {
        throw new Error(json.error || 'Error del servidor');
    }
    return json;
}

function setMultiSelectValues(selectEl, values) {
    const set = new Set((values || []).map(v => String(v)));
    Array.from(selectEl.options).forEach(opt => {
        opt.selected = set.has(String(opt.value));
    });
}

function getMultiSelectValues(selectEl) {
    return Array.from(selectEl.selectedOptions).map(o => String(o.value));
}

function updateDepartamentoWarning() {
    const selectEl = document.getElementById('departamento_ids');
    const warn = document.getElementById('departamentoWarning');
    if (!selectEl || !warn) return;

    const ids = getMultiSelectValues(selectEl);
    if (ids.length <= 1) {
        warn.classList.add('d-none');
        warn.textContent = '';
        return;
    }

    const nameById = new Map((DEPARTAMENTOS || []).map(d => [String(d.id), String(d.nombre || '')]));
    const nombres = ids.map(id => nameById.get(String(id)) || id).filter(Boolean);
    const general = (DEPARTAMENTOS || []).find(d => String(d.nombre || '') === 'General');
    const generalId = general ? String(general.id) : '';
    const hasGeneral = generalId ? ids.includes(generalId) : nombres.some(n => n.toLowerCase() === 'general');

    const base = `Los descriptores que agregues aquí se usarán igual en: ${nombres.join(', ')}.`;
    const extra = hasGeneral
        ? ' Estás mezclando General con otros departamentos.'
        : '';
    warn.textContent = `${base}${extra} Si necesitas descriptores distintos por departamento, usa “Clonar”.`;
    warn.classList.remove('d-none');
}

document.addEventListener('DOMContentLoaded', function() {
    initTooltips();
    wireTabs();
    wireIndicadoresFilter();
    cargarDepartamentos();
    cargarAsignaturas();
    cargarIndicadoresParaSelect();

    const multi = document.getElementById('departamento_ids');
    if (multi) {
        multi.addEventListener('change', updateDepartamentoWarning);
        updateDepartamentoWarning();
    }
});

function wireTabs() {
    const tabEl = document.getElementById('tab-departamentos');
    if (tabEl) tabEl.addEventListener('shown.bs.tab', cargarDepartamentos);

    const tabAsig = document.getElementById('tab-asignaturas');
    if (tabAsig) tabAsig.addEventListener('shown.bs.tab', cargarAsignaturas);

    const tabDesc = document.getElementById('tab-descriptores');
    if (tabDesc) tabDesc.addEventListener('shown.bs.tab', cargarIndicadoresParaSelect);

    const deptSelect = document.getElementById('selectDeptAsignacion');
    if (deptSelect) {
        deptSelect.addEventListener('change', () => {
            const deptId = deptSelect.value;
            if (deptId) cargarIndicadoresDeDepartamento(deptId);
            else document.getElementById('tbody-depto-indicadores').innerHTML = '';
        });
    }
}

function wireIndicadoresFilter() {
    const input = document.getElementById('buscarIndicadores');
    const filtroDept = document.getElementById('filtroDepartamentoIndicadores');
    const apply = () => {
        const q = (input?.value || '').toLowerCase();
        const deptName = filtroDept?.value
            ? (filtroDept.options[filtroDept.selectedIndex]?.textContent || '').trim().toLowerCase()
            : '';

        const tbody = document.querySelector('#tabla-indicadores tbody');
        if (!tbody) return;

        const rows = Array.from(tbody.querySelectorAll('tr')).filter(r => r.querySelector('td'));
        for (let i = 0; i < rows.length; i++) {
            const row = rows[i];
            const isDetailRow = row.querySelector('.collapse') || row.querySelector('td[colspan]');
            if (isDetailRow) continue;

            const text = row.textContent.toLowerCase();
            const deptText = (row.getAttribute('data-departamentos') || '').toLowerCase();
            const matchQ = q === '' || text.includes(q);
            const matchDept = deptName === '' || deptText.includes(deptName);
            const visible = matchQ && matchDept;

            row.style.display = visible ? '' : 'none';
            const detailRow = row.nextElementSibling;
            if (detailRow) detailRow.style.display = visible ? '' : 'none';
        }
    };
    input?.addEventListener('input', apply);
    filtroDept?.addEventListener('change', apply);
}

function abrirModalIndicador() {
    document.getElementById('formIndicador').reset();
    document.getElementById('indicador_id').value = '';
    document.getElementById('modalIndicadorTitle').textContent = 'Nuevo Indicador';
    setMultiSelectValues(document.getElementById('departamento_ids'), []);
    updateDepartamentoWarning();

    const container = document.getElementById('descriptorsContainer');
    container.innerHTML = '';
    agregarDescriptor();

    bootstrap.Modal.getOrCreateInstance(document.getElementById('modalIndicador')).show();
}

function agregarDescriptor(valor = '', id = '') {
    const container = document.getElementById('descriptorsContainer');
    const div = document.createElement('div');
    div.className = 'input-group mb-2 descriptor-item';
    div.innerHTML = `
        <span class="input-group-text"><i class="bi bi-dot"></i></span>
        <input type="hidden" name="descriptor_ids[]" value="${id}">
        <input type="text" class="form-control descriptor-input" name="descriptors[]" value="${valor}" placeholder="Escribe un descriptor" required>
        <button type="button" class="btn btn-outline-danger" onclick="eliminarInputDescriptor(this)">
            <i class="bi bi-trash"></i>
        </button>
    `;
    container.appendChild(div);
}

function eliminarInputDescriptor(btn) {
    const container = document.getElementById('descriptorsContainer');
    if (container.querySelectorAll('.descriptor-item').length > 1) {
        btn.closest('.descriptor-item').remove();
    } else {
        Swal.fire('Atención', 'Debe haber al menos un descriptor.', 'warning');
    }
}

function editarIndicador(id) {
    Swal.fire({ title: 'Cargando...', allowOutsideClick: false, didOpen: () => { Swal.showLoading(); } });

    fetch('obtener_indicador.php?id=' + id)
        .then(r => r.json())
        .then(data => {
            Swal.close();
            if (!data.success) throw new Error(data.error || 'Error al cargar el indicador');

            document.getElementById('indicador_id').value = data.indicador.id;
            document.getElementById('descripcion').value = data.indicador.descripcion || '';
            document.getElementById('norma').value = data.indicador.norma || '';
            document.getElementById('contexto_positivo').value = data.contexto?.positivo || data.indicador.palabras_clave || '';
            document.getElementById('contexto_negativo').value = data.contexto?.negativo || '';
            document.getElementById('tipo').value = data.indicador.tipo || 'general';
            document.getElementById('estado').value = String(data.indicador.estado ?? 1);
            setMultiSelectValues(document.getElementById('departamento_ids'), data.departamento_ids || []);
            updateDepartamentoWarning();
            document.getElementById('modalIndicadorTitle').textContent = 'Editar Indicador';

            const container = document.getElementById('descriptorsContainer');
            container.innerHTML = '';
            const activos = (data.descriptores || []).filter(d => String(d.estado ?? 1) === '1');
            if (activos.length > 0) {
                activos.forEach(desc => agregarDescriptor(desc.descriptor, desc.id));
            } else {
                agregarDescriptor();
            }

            bootstrap.Modal.getOrCreateInstance(document.getElementById('modalIndicador')).show();
        })
        .catch(err => {
            Swal.close();
            Swal.fire('Error', err.message || 'Error de conexión', 'error');
        });
}

function guardarIndicador() {
    const id = document.getElementById('indicador_id').value;
    const descripcion = document.getElementById('descripcion').value.trim();
    const norma = document.getElementById('norma').value.trim();
    const contextoPositivo = document.getElementById('contexto_positivo').value.trim();
    const contextoNegativo = document.getElementById('contexto_negativo').value.trim();
    const tipo = document.getElementById('tipo').value;
    const estado = document.getElementById('estado').value;
    const departamentoIds = getMultiSelectValues(document.getElementById('departamento_ids'));

    const descriptorItems = document.querySelectorAll('.descriptor-item');
    const descriptores = [];
    const descriptorIds = [];
    descriptorItems.forEach(item => {
        const input = item.querySelector('.descriptor-input');
        const idInput = item.querySelector('input[name="descriptor_ids[]"]');
        const val = input.value.trim();
        if (val !== '') {
            descriptores.push(val);
            descriptorIds.push(idInput ? idInput.value : '');
        }
    });

    if (!descripcion || !norma) {
        Swal.fire('Atención', 'La descripción y la norma son obligatorias', 'warning');
        return;
    }
    if (descriptores.length === 0) {
        Swal.fire('Atención', 'Debe agregar al menos un descriptor válido', 'warning');
        return;
    }

    const url = id ? 'actualizar_indicador.php' : 'guardar_indicador.php';
    const formData = new FormData();
    if (id) formData.append('id_indicador', id);
    formData.append('descripcion', descripcion);
    formData.append('norma', norma);
    formData.append('contexto_positivo', contextoPositivo);
    formData.append('contexto_negativo', contextoNegativo);
    formData.append('tipo', tipo);
    formData.append('estado', estado);
    departamentoIds.forEach(did => formData.append('departamento_ids[]', did));

    descriptores.forEach((desc, index) => {
        formData.append('descriptores[]', desc);
        formData.append('descriptor_ids[]', descriptorIds[index]);
    });

    const btnGuardar = document.querySelector('#modalIndicador .btn-primary');
    const originalText = btnGuardar.innerHTML;
    btnGuardar.innerHTML = '<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span> Guardando...';
    btnGuardar.disabled = true;

    fetch(url, { method: 'POST', body: formData })
        .then(r => r.json())
        .then(data => {
            if (!data.success) throw new Error(data.error || 'Error al guardar');
            Swal.fire({ title: '¡Éxito!', text: data.message, icon: 'success', timer: 1400, showConfirmButton: false })
                .then(() => location.reload());
        })
        .catch(err => Swal.fire('Error', err.message || 'Error de conexión', 'error'))
        .finally(() => {
            btnGuardar.innerHTML = originalText;
            btnGuardar.disabled = false;
        });
}

function eliminarIndicador(id) {
    Swal.fire({
        title: '¿Desactivar indicador?',
        text: "El indicador quedará inactivo y dejará de mostrarse a docentes.",
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#d33',
        cancelButtonColor: '#3085d6',
        confirmButtonText: 'Sí, desactivar',
        cancelButtonText: 'Cancelar'
    }).then((result) => {
        if (!result.isConfirmed) return;
        const formData = new FormData();
        formData.append('id_indicador', id);
        fetch('eliminar_indicador.php', { method: 'POST', body: formData })
            .then(r => r.json())
            .then(data => {
                if (!data.success) throw new Error(data.error || 'No se pudo desactivar');
                Swal.fire('Listo', data.message || 'Indicador desactivado', 'success').then(() => location.reload());
            })
            .catch(err => Swal.fire('Error', err.message || 'Error de conexión', 'error'));
    });
}

function abrirModalClonarIndicador(indicadorId) {
    const idEl = document.getElementById('clonar_indicador_id');
    const deptEl = document.getElementById('clonar_departamento_ids');
    const moverEl = document.getElementById('clonar_mover');
    const tipoEl = document.getElementById('clonar_tipo');
    if (idEl) idEl.value = String(indicadorId || '');
    if (deptEl) setMultiSelectValues(deptEl, []);
    if (moverEl) moverEl.checked = true;
    if (tipoEl) tipoEl.value = 'especifico';
    bootstrap.Modal.getOrCreateInstance(document.getElementById('modalClonarIndicador')).show();
}

async function clonarIndicador() {
    try {
        const indicadorId = parseInt(document.getElementById('clonar_indicador_id')?.value || '0', 10);
        const deptIds = getMultiSelectValues(document.getElementById('clonar_departamento_ids'));
        const mover = document.getElementById('clonar_mover')?.checked ? 1 : 0;
        const tipo = String(document.getElementById('clonar_tipo')?.value || 'especifico');

        if (!Number.isFinite(indicadorId) || indicadorId <= 0) {
            Swal.fire('Error', 'Indicador inválido', 'error');
            return;
        }
        if (!deptIds.length) {
            Swal.fire('Atención', 'Seleccione al menos un departamento destino', 'warning');
            return;
        }

        Swal.fire({ title: 'Clonando...', allowOutsideClick: false, didOpen: () => { Swal.showLoading(); } });
        await postAjax('clone_indicador', { indicador_id: indicadorId, departamento_ids: deptIds, mover, tipo });
        Swal.close();
        bootstrap.Modal.getOrCreateInstance(document.getElementById('modalClonarIndicador')).hide();
        Swal.fire({ icon: 'success', title: 'Listo', text: 'Indicador clonado', timer: 1200, showConfirmButton: false })
            .then(() => location.reload());
    } catch (e) {
        Swal.close();
        Swal.fire('Error', e.message || 'No se pudo clonar', 'error');
    }
}

function abrirModalDepartamento(depto = null) {
    document.getElementById('formDepartamento').reset();
    document.getElementById('departamento_id').value = '';
    document.getElementById('departamento_estado').value = '1';

    if (depto) {
        document.getElementById('departamento_id').value = depto.id;
        document.getElementById('departamento_nombre').value = depto.nombre || '';
        document.getElementById('departamento_descripcion').value = depto.descripcion || '';
        document.getElementById('departamento_estado').value = String(depto.estado ?? 1);
        document.getElementById('modalDepartamentoTitle').textContent = 'Editar Departamento';
    } else {
        document.getElementById('modalDepartamentoTitle').textContent = 'Nuevo Departamento';
    }

    bootstrap.Modal.getOrCreateInstance(document.getElementById('modalDepartamento')).show();
}

async function guardarDepartamento() {
    try {
        const id = document.getElementById('departamento_id').value;
        const nombre = document.getElementById('departamento_nombre').value.trim();
        const descripcion = document.getElementById('departamento_descripcion').value.trim();
        const estado = document.getElementById('departamento_estado').value;

        if (!nombre) {
            Swal.fire('Atención', 'El nombre es obligatorio', 'warning');
            return;
        }

        if (id) {
            await postAjax('update_departamento', { id, nombre, descripcion, estado });
        } else {
            await postAjax('create_departamento', { nombre, descripcion });
        }

        bootstrap.Modal.getOrCreateInstance(document.getElementById('modalDepartamento')).hide();
        await cargarDepartamentos();
        await refreshDepartamentosSelects();
        Swal.fire('Listo', 'Departamento guardado', 'success');
    } catch (e) {
        Swal.fire('Error', e.message || 'Error al guardar', 'error');
    }
}

async function cargarDepartamentos() {
    try {
        const res = await postAjax('list_departamentos');
        const tbody = document.getElementById('tbody-departamentos');
        tbody.innerHTML = '';
        res.data.forEach(d => {
            const tr = document.createElement('tr');
            tr.innerHTML = `
                <td>${d.id}</td>
                <td>${escapeHtml(d.nombre || '')}</td>
                <td>${escapeHtml(d.descripcion || '')}</td>
                <td>${String(d.estado) === '1' ? '<span class="badge bg-success">Activo</span>' : '<span class="badge bg-secondary">Inactivo</span>'}</td>
                <td class="text-center">
                    <button class="btn btn-sm btn-primary" type="button" title="Editar">
                        <i class="bi bi-pencil"></i>
                    </button>
                </td>
            `;
            tr.querySelector('button').addEventListener('click', () => abrirModalDepartamento(d));
            tbody.appendChild(tr);
        });
    } catch (e) {
    }
}

async function refreshDepartamentosSelects() {
    const res = await postAjax('list_departamentos');
    const activos = res.data.filter(d => String(d.estado) === '1');
    const buildOptions = (select, includeEmpty) => {
        if (!select) return;
        const current = select.value;
        select.innerHTML = '';
        if (includeEmpty) {
            const opt = document.createElement('option');
            opt.value = '';
            opt.textContent = includeEmpty === true ? 'Seleccione un departamento' : includeEmpty;
            select.appendChild(opt);
        }
        activos.forEach(d => {
            const opt = document.createElement('option');
            opt.value = String(d.id);
            opt.textContent = d.nombre;
            select.appendChild(opt);
        });
        select.value = current;
    };

    buildOptions(document.getElementById('selectDeptAsignacion'), true);

    const filtroDept = document.getElementById('filtroDepartamentoIndicadores');
    if (filtroDept) {
        const current = filtroDept.value;
        filtroDept.innerHTML = '<option value="">Todos los departamentos</option>';
        activos.forEach(d => {
            const opt = document.createElement('option');
            opt.value = String(d.id);
            opt.textContent = d.nombre;
            filtroDept.appendChild(opt);
        });
        filtroDept.value = current;
    }

    const multi = document.getElementById('departamento_ids');
    if (multi) {
        const selected = getMultiSelectValues(multi);
        multi.innerHTML = '';
        activos.forEach(d => {
            const opt = document.createElement('option');
            opt.value = String(d.id);
            opt.textContent = d.nombre;
            multi.appendChild(opt);
        });
        setMultiSelectValues(multi, selected);
    }
}

async function cargarIndicadoresDeDepartamento(deptId) {
    try {
        const res = await postAjax('list_departamento_indicadores', { departamento_id: deptId });
        const tbody = document.getElementById('tbody-depto-indicadores');
        tbody.innerHTML = '';
        res.data.forEach(row => {
            const tr = document.createElement('tr');
            tr.innerHTML = `
                <td><input type="number" class="form-control form-control-sm" value="${row.orden_visual}" min="0" style="max-width: 90px"></td>
                <td>${escapeHtml(row.descripcion || '')}</td>
                <td>
                    <select class="form-select form-select-sm" style="max-width: 140px">
                        <option value="1" ${String(row.activo) === '1' ? 'selected' : ''}>Sí</option>
                        <option value="0" ${String(row.activo) === '0' ? 'selected' : ''}>No</option>
                    </select>
                </td>
                <td class="text-center">
                    <button class="btn btn-sm btn-primary me-1" type="button" title="Guardar">
                        <i class="bi bi-save"></i>
                    </button>
                    <button class="btn btn-sm btn-outline-danger" type="button" title="Quitar">
                        <i class="bi bi-x-lg"></i>
                    </button>
                </td>
            `;
            const ordenInput = tr.querySelector('input');
            const activoSelect = tr.querySelector('select');
            const btnSave = tr.querySelectorAll('button')[0];
            const btnDel = tr.querySelectorAll('button')[1];
            btnSave.addEventListener('click', async () => {
                try {
                    await postAjax('update_departamento_indicador', {
                        id: row.id,
                        orden_visual: ordenInput.value,
                        activo: activoSelect.value
                    });
                    Swal.fire('Listo', 'Asociación actualizada', 'success');
                } catch (e) {
                    Swal.fire('Error', e.message || 'No se pudo guardar', 'error');
                }
            });
            btnDel.addEventListener('click', async () => {
                try {
                    await postAjax('remove_departamento_indicador', { id: row.id });
                    await cargarIndicadoresDeDepartamento(deptId);
                } catch (e) {
                    Swal.fire('Error', e.message || 'No se pudo quitar', 'error');
                }
            });
            tbody.appendChild(tr);
        });
    } catch (e) {
        Swal.fire('Error', e.message || 'No se pudo cargar', 'error');
    }
}

let indicadoresModalCache = [];

async function abrirModalAgregarIndicadores() {
    const deptId = document.getElementById('selectDeptAsignacion').value;
    if (!deptId) {
        Swal.fire('Atención', 'Seleccione un departamento primero', 'warning');
        return;
    }
    try {
        const res = await postAjax('list_indicadores_simple');
        indicadoresModalCache = res.data || [];
        renderIndicadoresModalList('');
        const buscar = document.getElementById('buscarIndicadoresModal');
        buscar.value = '';
        buscar.oninput = () => renderIndicadoresModalList(buscar.value);
        bootstrap.Modal.getOrCreateInstance(document.getElementById('modalAgregarIndicadores')).show();
    } catch (e) {
        Swal.fire('Error', e.message || 'No se pudo cargar indicadores', 'error');
    }
}

function renderIndicadoresModalList(query) {
    const q = (query || '').toLowerCase();
    const list = document.getElementById('listaIndicadoresModal');
    list.innerHTML = '';
    indicadoresModalCache
        .filter(i => String(i.estado ?? 1) === '1')
        .filter(i => q === '' || (String(i.descripcion || '') + ' ' + String(i.norma || '')).toLowerCase().includes(q))
        .forEach(i => {
            const item = document.createElement('label');
            item.className = 'list-group-item d-flex align-items-start gap-2';
            item.innerHTML = `
                <input class="form-check-input mt-1" type="checkbox" value="${i.id}">
                <div>
                    <div class="fw-semibold">${escapeHtml(i.descripcion || '')}</div>
                    <div class="text-muted small">${escapeHtml(i.norma || '')}</div>
                </div>
            `;
            list.appendChild(item);
        });
}

function seleccionarTodosIndicadoresModal(state) {
    const checks = document.querySelectorAll('#listaIndicadoresModal input[type="checkbox"]');
    checks.forEach(c => { c.checked = !!state; });
}

async function confirmarAgregarIndicadores() {
    const deptId = document.getElementById('selectDeptAsignacion').value;
    const selected = Array.from(document.querySelectorAll('#listaIndicadoresModal input[type="checkbox"]:checked')).map(c => parseInt(c.value, 10));
    if (selected.length === 0) {
        Swal.fire('Atención', 'Seleccione al menos un indicador', 'warning');
        return;
    }
    try {
        await postAjax('add_indicadores_to_departamento', { departamento_id: deptId, indicador_ids: selected });
        bootstrap.Modal.getOrCreateInstance(document.getElementById('modalAgregarIndicadores')).hide();
        await cargarIndicadoresDeDepartamento(deptId);
        Swal.fire('Listo', 'Indicadores agregados', 'success');
    } catch (e) {
        Swal.fire('Error', e.message || 'No se pudo agregar', 'error');
    }
}

async function cargarAsignaturas() {
    try {
        const deptRes = await postAjax('list_departamentos');
        const deptActivos = (deptRes.data || []).filter(d => String(d.estado) === '1');

        const res = await postAjax('list_asignaturas');
        const tbody = document.getElementById('tbody-asignaturas');
        tbody.innerHTML = '';
        res.data.forEach(a => {
            const tr = document.createElement('tr');
            const select = document.createElement('select');
            select.className = 'form-select form-select-sm';

            const optEmpty = document.createElement('option');
            optEmpty.value = '';
            optEmpty.textContent = 'General / Sin asignar';
            select.appendChild(optEmpty);

            deptActivos.forEach(d => {
                const opt = document.createElement('option');
                opt.value = String(d.id);
                opt.textContent = d.nombre;
                select.appendChild(opt);
            });

            select.value = a.departamento_id ? String(a.departamento_id) : '';
            select.addEventListener('change', async () => {
                try {
                    await postAjax('set_asignatura_departamento', { asignatura_id: a.id_asignatura, departamento_id: select.value });
                } catch (e) {
                    Swal.fire('Error', e.message || 'No se pudo guardar', 'error');
                }
            });

            const tdSelect = document.createElement('td');
            tdSelect.appendChild(select);
            tr.innerHTML = `<td>${a.id_asignatura}</td><td>${escapeHtml(a.asignatura || '')}</td>`;
            tr.appendChild(tdSelect);
            tbody.appendChild(tr);
        });
    } catch (e) {
    }
}

async function cargarIndicadoresParaSelect() {
    try {
        const res = await postAjax('list_indicadores_simple');
        const select = document.getElementById('selectIndicadorDescriptores');
        if (!select) return;
        const current = select.value;
        select.innerHTML = '<option value="">Seleccione un indicador</option>';
        res.data.forEach(i => {
            const opt = document.createElement('option');
            opt.value = String(i.id);
            opt.textContent = i.descripcion;
            select.appendChild(opt);
        });
        select.value = current;
    } catch (e) {
    }
}

function abrirGestionDescriptores(indicadorId) {
    const tabBtn = document.getElementById('tab-descriptores');
    if (tabBtn) tabBtn.click();
    setTimeout(() => {
        const select = document.getElementById('selectIndicadorDescriptores');
        if (select) {
            select.value = String(indicadorId);
            cargarDescriptoresSeleccionados();
        }
    }, 150);
}

async function cargarDescriptoresSeleccionados() {
    const indicadorId = document.getElementById('selectIndicadorDescriptores').value;
    if (!indicadorId) {
        Swal.fire('Atención', 'Seleccione un indicador', 'warning');
        return;
    }
    try {
        const res = await postAjax('list_descriptores', { indicador_id: indicadorId });
        const tbody = document.getElementById('tbody-descriptores');
        tbody.innerHTML = '';
        res.data.forEach(d => {
            agregarFilaDescriptorAvanzado({
                id: d.id,
                orden_visual: d.orden_visual ?? 0,
                nivel: d.nivel ?? '',
                titulo: d.titulo ?? (d.descriptor ?? ''),
                descripcion: d.descripcion ?? '',
                valor: d.valor ?? '',
                estado: d.estado ?? 1
            });
        });
        if (res.data.length === 0) agregarFilaDescriptorAvanzado();
    } catch (e) {
        Swal.fire('Error', e.message || 'No se pudo cargar', 'error');
    }
}

function agregarFilaDescriptorAvanzado(data = {}) {
    const tbody = document.getElementById('tbody-descriptores');
    if (!tbody) return;
    const tr = document.createElement('tr');
    tr.dataset.id = data.id ? String(data.id) : '';
    tr.innerHTML = `
        <td><input type="number" class="form-control form-control-sm" value="${escapeAttr(data.orden_visual ?? '')}" min="0" style="max-width: 90px"></td>
        <td><input type="text" class="form-control form-control-sm" value="${escapeAttr(data.nivel ?? '')}"></td>
        <td><input type="text" class="form-control form-control-sm" value="${escapeAttr(data.titulo ?? '')}" placeholder="Ej: Destacado" required></td>
        <td><input type="text" class="form-control form-control-sm" value="${escapeAttr(data.descripcion ?? '')}"></td>
        <td><input type="number" step="0.01" class="form-control form-control-sm" value="${escapeAttr(data.valor ?? '')}" style="max-width: 120px"></td>
        <td>
            <select class="form-select form-select-sm" style="max-width: 130px">
                <option value="1" ${String(data.estado ?? 1) === '1' ? 'selected' : ''}>Activo</option>
                <option value="0" ${String(data.estado ?? 1) === '0' ? 'selected' : ''}>Inactivo</option>
            </select>
        </td>
        <td class="text-center">
            <button type="button" class="btn btn-sm btn-outline-danger" title="Quitar"><i class="bi bi-trash"></i></button>
        </td>
    `;
    tr.querySelector('button').addEventListener('click', () => {
        tr.dataset.removed = '1';
        tr.remove();
    });
    tbody.appendChild(tr);
}

async function guardarDescriptoresAvanzados() {
    const indicadorId = document.getElementById('selectIndicadorDescriptores').value;
    if (!indicadorId) {
        Swal.fire('Atención', 'Seleccione un indicador', 'warning');
        return;
    }

    const rows = Array.from(document.querySelectorAll('#tbody-descriptores tr'));
    const items = rows.map(tr => {
        const inputs = tr.querySelectorAll('input');
        const selects = tr.querySelectorAll('select');
        const orden = inputs[0].value;
        const nivel = inputs[1].value;
        const titulo = inputs[2].value;
        const descripcion = inputs[3].value;
        const valor = inputs[4].value;
        const estado = selects[0].value;
        return {
            id: tr.dataset.id ? parseInt(tr.dataset.id, 10) : undefined,
            descriptor: String(titulo || '').trim(),
            nivel: String(nivel || '').trim(),
            titulo: String(titulo || '').trim(),
            descripcion: String(descripcion || '').trim(),
            valor: valor !== '' ? parseFloat(valor) : null,
            orden_visual: orden !== '' ? parseInt(orden, 10) : 0,
            estado: parseInt(estado, 10)
        };
    }).filter(it => it.descriptor !== '');

    if (items.length === 0) {
        Swal.fire('Atención', 'Agregue al menos un descriptor con título', 'warning');
        return;
    }

    try {
        await postAjax('save_descriptores', { indicador_id: indicadorId, items });
        Swal.fire('Listo', 'Descriptores guardados', 'success');
        await cargarDescriptoresSeleccionados();
    } catch (e) {
        Swal.fire('Error', e.message || 'No se pudo guardar', 'error');
    }
}

function escapeHtml(str) {
    return String(str).replace(/[&<>"']/g, s => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[s]));
}
function escapeAttr(str) {
    return escapeHtml(str).replace(/`/g, '&#96;');
}
</script>
