<?php
session_start();
$pagina = 'crear_curso';

if (!isset($_SESSION['user_id'])) {
    header("Location: index.php");
    exit;
}
$username = $_SESSION['username'] ?? 'Invitado';

header("Location: asistente_configuracion_academica.php?step=4");
exit;

require_once '../config/database.php';

try {
    $conexion = getDatabaseConnection();
    
    // Obtener todas las asignaturas para los selectores
    $query_asignaturas = "SELECT id_asignatura, nombre FROM asignaturas ORDER BY nombre";
    $stmt_asignaturas = $conexion->query($query_asignaturas);
    $todas_asignaturas = $stmt_asignaturas->fetchAll(PDO::FETCH_ASSOC);

} catch (Exception $e) {
    $error = $e->getMessage();
}
?>

<?php include 'includes/header.php'; ?>
<!-- Select2 CSS -->
<link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/select2-bootstrap-5-theme@1.3.0/dist/select2-bootstrap-5-theme.min.css" />

<?php include 'includes/navbar.php'; ?>

<main class="admin-main">
    <div class="container-fluid">
        <div class="page-header">
            <div class="page-block">
                <div class="row align-items-center">
                    <div class="col-md-12">
                        <div class="page-header-title">
                            <h5 class="m-b-10">Cursos base (solo lectura)</h5>
                        </div>
                        <ul class="breadcrumb">
                            <li class="breadcrumb-item"><a href="dashboard.php"><i class="bi bi-house"></i></a></li>
                            <li class="breadcrumb-item"><a href="#!">Configuración</a></li>
                            <li class="breadcrumb-item active">Cursos y Asignaturas</li>
                        </ul>
                    </div>
                </div>
            </div>
        </div>

        <div class="row">
            <!-- Sección de Cursos -->
            <div class="col-md-12 mb-4">
                <div class="card">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <h5>Cursos Registrados</h5>
                        <a class="btn btn-outline-primary" href="asistente_configuracion_academica.php?step=4">
                            <i class="bi bi-pencil"></i> Editar en Asistente
                        </a>
                    </div>
                    <div class="card-body">
                        <div class="alert alert-info d-flex align-items-start gap-2" role="alert">
                            <i class="bi bi-info-circle mt-1"></i>
                            <div>Esta sección es informativa. Para crear/editar/eliminar cursos y asignaturas, usa el Asistente de Configuración Académica.</div>
                        </div>
                        <div class="table-responsive">
                            <table class="table table-hover table-bordered table-striped" id="tabla-cursos">
                                <thead>
                                    <tr>
                                        <th style="width: 50px;">N°</th>
                                        <th>Nombre del Curso</th>
                                        <th>Asignaturas Asignadas</th>
                                        <th style="width: 150px;">Acciones</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php
                                    $query = "SELECT c.id_curso, c.nombre as nombre_curso, 
                                            GROUP_CONCAT(a.nombre ORDER BY a.nombre ASC SEPARATOR ', ') as asignaturas
                                            FROM cursos c
                                            LEFT JOIN curso_asignatura ca ON c.id_curso = ca.id_curso
                                            LEFT JOIN asignaturas a ON ca.id_asignatura = a.id_asignatura
                                            GROUP BY c.id_curso
                                            ORDER BY c.nombre";
                                    
                                    $stmt = $conexion->query($query);
                                    $contador = 1;
                                    $cursos = $stmt->fetchAll(PDO::FETCH_ASSOC);
                                    
                                    if (count($cursos) > 0) {
                                        foreach($cursos as $row) {
                                            echo '<tr>';
                                            echo '<td>'.$contador++.'</td>';
                                            echo '<td>'.htmlspecialchars($row['nombre_curso']).'</td>';
                                            echo '<td>'.($row['asignaturas'] ? htmlspecialchars($row['asignaturas']) : '<span class="text-muted f-st-italic">Sin asignaturas</span>').'</td>';
                                            echo '<td>
                                                    <a class="btn btn-outline-primary btn-sm" href="asistente_configuracion_academica.php?step=4" title="Editar en Asistente">
                                                        <i class="bi bi-pencil"></i>
                                                    </a>
                                                  </td>';
                                            echo '</tr>';
                                        }
                                    } else {
                                        echo '<tr><td colspan="4" class="text-center">No hay cursos registrados</td></tr>';
                                    }
                                    ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Sección de Asignaturas -->
            <div class="col-md-12">
                <div class="card">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <h5>Asignaturas Disponibles</h5>
                        <a class="btn btn-outline-primary" href="asistente_configuracion_academica.php?step=6">
                            <i class="bi bi-pencil"></i> Editar en Asistente
                        </a>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-hover table-bordered table-striped" id="tabla-asignaturas">
                                <thead>
                                    <tr>
                                        <th style="width: 50px;">N°</th>
                                        <th>Nombre de la Asignatura</th>
                                        <th>Cursos que la imparten</th>
                                        <th style="width: 150px;">Acciones</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php
                                    $query = "SELECT a.id_asignatura, a.nombre as nombre_asignatura,
                                            GROUP_CONCAT(c.nombre ORDER BY c.nombre ASC SEPARATOR ', ') as cursos
                                            FROM asignaturas a
                                            LEFT JOIN curso_asignatura ca ON a.id_asignatura = ca.id_asignatura
                                            LEFT JOIN cursos c ON ca.id_curso = c.id_curso
                                            GROUP BY a.id_asignatura
                                            ORDER BY a.nombre";
                                    
                                    $stmt = $conexion->query($query);
                                    $contador = 1;
                                    $asignaturas = $stmt->fetchAll(PDO::FETCH_ASSOC);
                                    
                                    if (count($asignaturas) > 0) {
                                        foreach($asignaturas as $row) {
                                            echo '<tr>';
                                            echo '<td>'.$contador++.'</td>';
                                            echo '<td>'.htmlspecialchars($row['nombre_asignatura']).'</td>';
                                            echo '<td>'.($row['cursos'] ? htmlspecialchars($row['cursos']) : '<span class="text-muted f-st-italic">Sin asignar</span>').'</td>';
                                            echo '<td>
                                                    <a class="btn btn-outline-primary btn-sm" href="asistente_configuracion_academica.php?step=6" title="Editar en Asistente">
                                                        <i class="bi bi-pencil"></i>
                                                    </a>
                                                  </td>';
                                            echo '</tr>';
                                        }
                                    } else {
                                        echo '<tr><td colspan="4" class="text-center">No hay asignaturas registradas</td></tr>';
                                    }
                                    ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</main>

<!-- Modal Curso -->
<div class="modal fade" id="modalCurso" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="modalCursoTitle">Nuevo Curso</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <form id="formCurso">
                    <input type="hidden" id="curso_id" name="curso_id">
                    <div class="mb-3">
                        <label class="form-label">Nombre del Curso <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" id="curso_nombre" name="nombre" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Asignaturas</label>
                        <select class="form-select" id="curso_asignaturas" name="asignaturas[]" multiple="multiple" style="width: 100%;">
                            <?php foreach ($todas_asignaturas as $asig): ?>
                                <option value="<?= $asig['id_asignatura'] ?>"><?= htmlspecialchars($asig['nombre']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                <button type="button" class="btn btn-primary" onclick="guardarCurso()">Guardar</button>
            </div>
        </div>
    </div>
</div>

<!-- Modal Asignatura -->
<div class="modal fade" id="modalAsignatura" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="modalAsignaturaTitle">Nueva Asignatura</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <form id="formAsignatura">
                    <input type="hidden" id="asignatura_id" name="id_asignatura">
                    <div class="mb-3">
                        <label class="form-label">Nombre de la Asignatura <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" id="asignatura_nombre" name="nombre" required>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                <button type="button" class="btn btn-primary" onclick="guardarAsignatura()">Guardar</button>
            </div>
        </div>
    </div>
</div>

<?php include 'includes/footer.php'; ?>

<!-- Select2 JS -->
<script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>

<script>
$(document).ready(function() {
    // Inicializar Select2 en el modal de cursos
    $('#curso_asignaturas').select2({
        theme: 'bootstrap-5',
        dropdownParent: $('#modalCurso'),
        placeholder: 'Seleccione asignaturas',
        allowClear: true
    });
});

// --- Gestión de Cursos ---

function abrirModalCurso() {
    location.href = 'asistente_configuracion_academica.php?step=4';
}

function editarCurso(id) {
    location.href = 'asistente_configuracion_academica.php?step=4';
}

function guardarCurso() {
    Swal.fire('Solo lectura', 'Para editar cursos base usa el Asistente de Configuración Académica.', 'info')
        .then(() => location.href = 'asistente_configuracion_academica.php?step=4');
    return;
    const id = document.getElementById('curso_id').value;
    const nombre = document.getElementById('curso_nombre').value.trim();
    const asignaturas = $('#curso_asignaturas').val(); // Array de valores

    if (!nombre) {
        Swal.fire('Atención', 'El nombre del curso es obligatorio', 'warning');
        return;
    }

    const url = id ? 'actualizar_curso.php' : 'guardar_curso.php';
    const formData = new FormData();
    if (id) formData.append('curso_id', id);
    formData.append('nombre', nombre);
    formData.append('asignaturas', JSON.stringify(asignaturas));

    // Mostrar loading
    const btnGuardar = document.querySelector('#modalCurso .btn-primary');
    const originalText = btnGuardar.innerHTML;
    btnGuardar.innerHTML = '<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span> Guardando...';
    btnGuardar.disabled = true;

    fetch(url, {
        method: 'POST',
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            Swal.fire({
                title: '¡Éxito!',
                text: data.message,
                icon: 'success',
                timer: 1500,
                showConfirmButton: false
            }).then(() => {
                location.reload();
            });
        } else {
            Swal.fire('Error', data.error || 'Error al guardar el curso', 'error');
        }
    })
    .catch(error => {
        console.error('Error:', error);
        Swal.fire('Error', 'Error de conexión', 'error');
    })
    .finally(() => {
        btnGuardar.innerHTML = originalText;
        btnGuardar.disabled = false;
    });
}

function eliminarCurso(id) {
    Swal.fire('Solo lectura', 'Para eliminar cursos base usa el Asistente de Configuración Académica.', 'info')
        .then(() => location.href = 'asistente_configuracion_academica.php?step=4');
}

// --- Gestión de Asignaturas ---

function abrirModalAsignatura() {
    location.href = 'asistente_configuracion_academica.php?step=6';
}

function editarAsignatura(id) {
    location.href = 'asistente_configuracion_academica.php?step=6';
}

function guardarAsignatura() {
    Swal.fire('Solo lectura', 'Para editar asignaturas usa el Asistente de Configuración Académica.', 'info')
        .then(() => location.href = 'asistente_configuracion_academica.php?step=6');
    return;
    const id = document.getElementById('asignatura_id').value;
    const nombre = document.getElementById('asignatura_nombre').value.trim();

    if (!nombre) {
        Swal.fire('Atención', 'El nombre de la asignatura es obligatorio', 'warning');
        return;
    }

    const url = id ? 'actualizar_asignatura.php' : 'guardar_asignatura.php';
    const formData = new FormData();
    if (id) formData.append('id_asignatura', id);
    formData.append('nombre', nombre);

    // Mostrar loading
    const btnGuardar = document.querySelector('#modalAsignatura .btn-primary');
    const originalText = btnGuardar.innerHTML;
    btnGuardar.innerHTML = '<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span> Guardando...';
    btnGuardar.disabled = true;

    fetch(url, {
        method: 'POST',
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            Swal.fire({
                title: '¡Éxito!',
                text: data.message,
                icon: 'success',
                timer: 1500,
                showConfirmButton: false
            }).then(() => {
                location.reload();
            });
        } else {
            Swal.fire('Error', data.error || 'Error al guardar la asignatura', 'error');
        }
    })
    .catch(error => {
        console.error('Error:', error);
        Swal.fire('Error', 'Error de conexión', 'error');
    })
    .finally(() => {
        btnGuardar.innerHTML = originalText;
        btnGuardar.disabled = false;
    });
}

function eliminarAsignatura(id) {
    Swal.fire('Solo lectura', 'Para eliminar asignaturas usa el Asistente de Configuración Académica.', 'info')
        .then(() => location.href = 'asistente_configuracion_academica.php?step=6');
}
</script>
