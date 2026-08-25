<?php
header('Content-Type: text/html; charset=UTF-8');
session_start();
$pagina = 'crear_estudiante';

if (!isset($_SESSION['user_id'])) {
    header("Location: index.php");
    exit;
}
$username = $_SESSION['username'] ?? 'Invitado';

require_once '../config/database.php';

try {
    $conexion = getDatabaseConnection();

    $rol = (int)($_SESSION['id_rol'] ?? 0);
    $isAdmin = in_array($rol, [1, 2], true);
    $isDocente = $rol === 3;

    if (!$isAdmin && !$isDocente) {
        header("Location: dashboard.php");
        exit;
    }
    
    // Obtener cursos
    if ($isDocente) {
        $anio_lectivo_id = getActiveAcademicYearId($conexion);
        $hasPcaAnio = dbColumnExists($conexion, 'profesor_curso_asignatura', 'id_anio_lectivo');

        $query_cursos = "
            SELECT DISTINCT c.id_curso, c.nombre
            FROM cursos c
            INNER JOIN profesor_curso_asignatura pca ON c.id_curso = pca.id_curso
            INNER JOIN profesores p ON pca.id_profesor = p.id_profesor
            INNER JOIN usuarios u ON p.id_usuario = u.id_usuario
            WHERE u.id_usuario = :user_id" . (($hasPcaAnio && $anio_lectivo_id) ? " AND pca.id_anio_lectivo = :id_anio_lectivo" : "") . "
            ORDER BY c.nombre
        ";
        $stmt = $conexion->prepare($query_cursos);
        $params = ['user_id' => (int)$_SESSION['user_id']];
        if ($hasPcaAnio && $anio_lectivo_id) $params['id_anio_lectivo'] = (int)$anio_lectivo_id;
        $stmt->execute($params);
        $result_cursos = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } else {
        $query_cursos = "SELECT id_curso, nombre FROM cursos ORDER BY nombre";
        $stmt = $conexion->prepare($query_cursos);
        $stmt->execute();
        $result_cursos = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

} catch (PDOException $e) {
    die("Error de conexión: " . $e->getMessage());
}

include 'includes/header.php';
?>

<!-- Add Select2 CSS -->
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
                            <h5 class="mb-0">Gestión de Estudiantes</h5>
                        </div>
                        <ul class="breadcrumb">
                            <li class="breadcrumb-item"><a href="dashboard.php"><i class="bi bi-house"></i></a></li>
                            <li class="breadcrumb-item"><a href="#!">Estudiantes</a></li>
                            <li class="breadcrumb-item"><a href="#!">Crear y Asignar</a></li>
                        </ul>
                    </div>
                </div>
            </div>
        </div>

        <div class="row">
            <!-- Formulario Crear Estudiante -->
            <?php if ($isAdmin): ?>
                <div class="col-md-12 mb-4">
                    <div class="card shadow-sm border-0">
                        <div class="card-header bg-white border-bottom-0">
                            <h5 class="mb-0 text-primary">Crear Nuevo Estudiante</h5>
                        </div>
                        <div class="card-body">
                            <form id="form-estudiante" method="POST">
                                <div class="row">
                                    <div class="col-md-6">
                                        <div class="mb-3">
                                            <label class="form-label">RUT <span class="text-danger">*</span></label>
                                            <input type="text" class="form-control" name="rut" id="rut" required placeholder="Ej: 12.345.678-9">
                                            <small class="form-text text-muted">Formato: XX.XXX.XXX-X</small>
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="mb-3">
                                            <label class="form-label">Curso <span class="text-danger">*</span></label>
                                            <select class="form-select" id="curso" name="curso" required>
                                                <option value="">Seleccionar Curso</option>
                                                <?php foreach($result_cursos as $row): ?>
                                                    <option value="<?= $row['id_curso'] ?>"><?= htmlspecialchars($row['nombre']) ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="mb-3">
                                            <label class="form-label">Nombres <span class="text-danger">*</span></label>
                                            <input type="text" class="form-control" name="nombres" required placeholder="Ingrese los nombres">
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="mb-3">
                                            <label class="form-label">Apellidos <span class="text-danger">*</span></label>
                                            <input type="text" class="form-control" name="apellidos" required placeholder="Ingrese los apellidos">
                                        </div>
                                    </div>
                                </div>
                                <div class="mt-3">
                                    <button type="submit" class="btn btn-primary">
                                        <i class="bi bi-save"></i> Guardar Estudiante
                                    </button>
                                    <button type="button" class="btn btn-secondary" onclick="cancelarCreacion()">
                                        <i class="bi bi-x-lg"></i> Cancelar
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
            <?php endif; ?>

            <!-- Listado -->
            <div class="col-md-12">
                <div class="card shadow-sm border-0">
                    <div class="card-header bg-white border-bottom-0 d-flex justify-content-between align-items-center">
                        <h5 class="mb-0 text-primary">Listado de Estudiantes por Curso</h5>
                    </div>
                    <div class="card-body">
                        <!-- Filtros y controles -->
                        <div class="row mb-3">
                            <div class="col-md-4">
                                <label for="curso_filtro_asignaciones" class="form-label">Filtrar por Curso:</label>
                                <select class="form-select" id="curso_filtro_asignaciones">
                                    <option value="">Seleccionar Curso</option>
                                    <?php foreach($result_cursos as $row): ?>
                                        <option value="<?= $row['id_curso'] ?>"><?= htmlspecialchars($row['nombre']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>

                        <div class="table-responsive">
                            <table class="table table-striped table-hover align-middle">
                                <thead class="table-light">
                                    <tr>
                                        <th>RUT</th>
                                        <th>Nombre Completo</th>
                                        <th>Estado / Tipo</th>
                                        <th>Asignaturas Asignadas</th>
                                        <?php if ($isAdmin): ?>
                                            <th width="220">Acciones</th>
                                        <?php endif; ?>
                                    </tr>
                                </thead>
                                <tbody id="estudiantes-tbody">
                                    <tr>
                                        <td colspan="<?php echo $isAdmin ? 4 : 3; ?>" class="text-center py-4">
                                            <i class="bi bi-people text-muted fs-1"></i>
                                            <p class="text-muted mt-2">Seleccione un curso para ver los estudiantes</p>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        
        <?php if ($isAdmin): ?>
            <div class="modal fade" id="modalEditarEstudiante" tabindex="-1">
                <div class="modal-dialog">
                    <div class="modal-content">
                        <div class="modal-header bg-info text-white">
                            <h5 class="modal-title">
                                <i class="bi bi-eye"></i> Ver Estudiante
                            </h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body">
                            <form id="formEditarEstudiante">
                                <input type="hidden" id="edit_id_alumno" name="id_alumno">
                                <div class="mb-3">
                                    <label class="form-label">RUT <span class="text-danger">*</span></label>
                                    <input type="text" class="form-control" id="edit_rut" name="rut" required>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Nombres <span class="text-danger">*</span></label>
                                    <input type="text" class="form-control" id="edit_nombres" name="nombres" required>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Apellidos <span class="text-danger">*</span></label>
                                    <input type="text" class="form-control" id="edit_apellidos" name="apellidos" required>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Curso <span class="text-danger">*</span></label>
                                    <select class="form-select" id="edit_curso" name="curso" required>
                                        <option value="">Seleccionar Curso</option>
                                        <?php foreach($result_cursos as $row): ?>
                                            <option value="<?= $row['id_curso'] ?>"><?= htmlspecialchars($row['nombre']) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Asignaturas del curso</label>
                                    <div class="border rounded p-2 bg-light" id="edit_asignaturas_list">
                                        <div class="text-muted">Seleccione un curso para ver sus asignaturas.</div>
                                    </div>
                                </div>
                            </form>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                            <button type="button" class="btn btn-primary" id="btnGuardarEdicion">Guardar Cambios</button>
                        </div>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </div>
</main>

<!-- Scripts -->
<script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>

<script>
$(document).ready(function() {
    const ACT_CAN_EDIT = <?php echo $isAdmin ? 'true' : 'false'; ?>;
    const ACT_COLS = ACT_CAN_EDIT ? 4 : 3;
    const escapeAttr = (value) => String(value ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');

    // Inicializar Select2
    $('#curso').select2({
        theme: 'bootstrap-5',
        width: '100%',
        placeholder: 'Seleccionar Curso'
    });
    
    $('#curso_filtro_asignaciones').select2({
        theme: 'bootstrap-5',
        width: '100%',
        placeholder: 'Seleccionar Curso'
    });

    $('#edit_curso').select2({
        theme: 'bootstrap-5',
        width: '100%',
        placeholder: 'Seleccionar Curso',
        dropdownParent: $('#modalEditarEstudiante')
    });

    const renderAsignaturasCurso = (asignaturas) => {
        const el = document.getElementById('edit_asignaturas_list');
        if (!el) return;
        if (!asignaturas || asignaturas.length === 0) {
            el.innerHTML = '<div class="text-muted">Sin asignaturas asociadas.</div>';
            return;
        }
        const items = asignaturas.map(a => `<span class="badge text-bg-secondary me-1 mb-1">${escapeAttr(a.nombre || '')}</span>`).join('');
        el.innerHTML = `<div class="d-flex flex-wrap">${items}</div>`;
    };

    const loadAsignaturasByCurso = (cursoId) => {
        const el = document.getElementById('edit_asignaturas_list');
        if (!el) return;
        if (!cursoId) {
            el.innerHTML = '<div class="text-muted">Seleccione un curso para ver sus asignaturas.</div>';
            return;
        }
        el.innerHTML = '<div class="text-muted">Cargando asignaturas...</div>';
        $.ajax({
            url: 'obtener_asignaturas_curso.php',
            method: 'POST',
            data: { curso_id: cursoId, profesor_id: 0 },
            dataType: 'json',
            success: function(resp) {
                const asignaturas = (resp && resp.success && Array.isArray(resp.data)) ? resp.data : [];
                renderAsignaturasCurso(asignaturas);
            },
            error: function() {
                el.innerHTML = '<div class="text-danger">No se pudieron cargar las asignaturas del curso.</div>';
            }
        });
    };

    // Formateo de RUT en creación
    $('#rut').on('input', function(e) {
        let rut = e.target.value.replace(/[^0-9kK-]/g, '')
                          .replace(/^(\d{2})(\d)/, '$1.$2')
                          .replace(/^(\d{2}\.\d{3})(\d)/, '$1.$2')
                          .replace(/\.(\d{3})(\d)/, '.$1-$2')
                          .toUpperCase();
        e.target.value = rut;
    });

    // Guardar Estudiante (Creación)
    $('#form-estudiante').on('submit', function(e) {
        e.preventDefault();
        
        const rut = $('input[name="rut"]').val();
        const curso = $('#curso').val();
        const nombres = $('input[name="nombres"]').val();
        const apellidos = $('input[name="apellidos"]').val();

        if (!rut || !curso || !nombres || !apellidos) {
            Swal.fire('Atención', 'Todos los campos son obligatorios', 'warning');
            return;
        }

        const formData = new FormData(this);

        Swal.fire({
            title: 'Guardando...',
            text: 'Por favor espere',
            allowOutsideClick: false,
            didOpen: () => {
                Swal.showLoading();
            }
        });

        $.ajax({
            url: 'guardar_estudiante.php',
            method: 'POST',
            data: formData,
            processData: false,
            contentType: false,
            dataType: 'json',
            success: function(response) {
                if (response.success) {
                    Swal.fire('Éxito', 'Estudiante guardado correctamente', 'success');
                    $('#form-estudiante')[0].reset();
                    $('#curso').val('').trigger('change');
                    // Si el filtro de la tabla coincide con el curso, recargar la tabla
                    if ($('#curso_filtro_asignaciones').val() == curso) {
                        $('#curso_filtro_asignaciones').trigger('change');
                    }
                } else {
                    Swal.fire('Error', response.error || 'Error al guardar el estudiante', 'error');
                }
            },
            error: function() {
                Swal.fire('Error', 'Error de comunicación con el servidor', 'error');
            }
        });
    });

    // Cancelar creación
    window.cancelarCreacion = function() {
        Swal.fire({
            title: 'Cancelar creación',
            text: "¿Está seguro? Los datos no guardados se perderán.",
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'Sí, cancelar',
            cancelButtonText: 'No, continuar'
        }).then((result) => {
            if (result.isConfirmed) {
                document.getElementById('form-estudiante').reset();
                $('#curso').val('').trigger('change');
            }
        });
    };

    // Cargar estudiantes al cambiar el filtro de curso
    $('#curso_filtro_asignaciones').on('change', function() {
        const cursoId = $(this).val();
        const tbody = $('#estudiantes-tbody');
        
        if (!cursoId) {
            tbody.html(`
                <tr>
                    <td colspan="${ACT_COLS}" class="text-center py-4">
                        <i class="bi bi-people text-muted fs-1"></i>
                        <p class="text-muted mt-2">Seleccione un curso para ver los estudiantes</p>
                    </td>
                </tr>
            `);
            return;
        }

        tbody.html(`
            <tr>
                <td colspan="${ACT_COLS}" class="text-center py-4">
                    <div class="spinner-border text-primary" role="status">
                        <span class="visually-hidden">Cargando...</span>
                    </div>
                    <p class="text-muted mt-2">Cargando estudiantes...</p>
                </td>
            </tr>
        `);

        $.ajax({
            url: 'obtener_estudiantes_curso.php', // Asegurarse que este archivo existe y devuelve JSON
            method: 'POST', // Cambiado a POST para consistencia
            data: { curso_id: cursoId }, // Enviar curso_id como espera el backend
            dataType: 'json',
            success: function(response) {
                if (response.success && response.data) {
                    if (response.data.length === 0) {
                        tbody.html(`
                            <tr>
                                <td colspan="${ACT_COLS}" class="text-center py-4">
                                    <i class="bi bi-info-circle text-muted fs-1"></i>
                                    <p class="text-muted mt-2">No hay estudiantes en este curso</p>
                                </td>
                            </tr>
                        `);
                    } else {
                        let html = '';
                        response.data.forEach(estudiante => {
                            const asignaturasCount = estudiante.asignaturas_count ?? 0;
                            const asignaturasTitle = escapeAttr(estudiante.asignaturas || '');
                            const isActivo = parseInt(estudiante.estado, 10) === 1;
                            const isAsincronico = parseInt(estudiante.asincronico, 10) === 1;

                            let badgeEstado = '';
                            if (!isActivo) {
                                badgeEstado = '<span class="badge bg-danger"><i class="bi bi-person-x"></i> Deshabilitado</span>';
                            } else if (isAsincronico) {
                                badgeEstado = '<span class="badge bg-warning text-dark"><i class="bi bi-laptop"></i> Asincrónico</span>';
                            } else {
                                badgeEstado = '<span class="badge bg-success"><i class="bi bi-person-check"></i> Activo</span>';
                            }

                            let rowClass = '';
                            if (!isActivo) {
                                rowClass = 'table-secondary text-muted text-decoration-line-through';
                            }

                            let actionBtns = '';
                            if (ACT_CAN_EDIT) {
                                actionBtns += `
                                    <button class="btn btn-sm btn-info me-1 editar-estudiante"
                                            data-id="${estudiante.id_alumno}" 
                                            data-rut="${estudiante.rut}" 
                                            data-nombres="${estudiante.nombres}" 
                                            data-apellidos="${estudiante.apellidos}" 
                                            data-curso="${estudiante.id_curso}" 
                                            title="Editar">
                                        <i class="bi bi-pencil"></i>
                                    </button>
                                `;

                                if (isActivo) {
                                    actionBtns += `
                                        <button class="btn btn-sm btn-outline-danger me-1 deshabilitar-estudiante"
                                                data-id="${estudiante.id_alumno}"
                                                data-nombre="${escapeAttr(estudiante.nombres + ' ' + estudiante.apellidos)}"
                                                title="Deshabilitar estudiante">
                                            <i class="bi bi-person-x"></i> Deshabilitar
                                        </button>
                                    `;
                                    if (!isAsincronico) {
                                        actionBtns += `
                                            <button class="btn btn-sm btn-outline-warning marcar-asincronico"
                                                    data-id="${estudiante.id_alumno}"
                                                    data-nombre="${escapeAttr(estudiante.nombres + ' ' + estudiante.apellidos)}"
                                                    data-asincronico="1"
                                                    title="Marcar como Asincrónico">
                                                <i class="bi bi-laptop"></i> Asincrónico
                                            </button>
                                        `;
                                    } else {
                                        actionBtns += `
                                            <button class="btn btn-sm btn-outline-secondary marcar-asincronico"
                                                    data-id="${estudiante.id_alumno}"
                                                    data-nombre="${escapeAttr(estudiante.nombres + ' ' + estudiante.apellidos)}"
                                                    data-asincronico="0"
                                                    title="Marcar como Presencial">
                                                <i class="bi bi-person-workspace"></i> Presencial
                                            </button>
                                        `;
                                    }
                                } else {
                                    actionBtns += `
                                        <button class="btn btn-sm btn-outline-success habilitar-estudiante"
                                                data-id="${estudiante.id_alumno}"
                                                data-nombre="${escapeAttr(estudiante.nombres + ' ' + estudiante.apellidos)}"
                                                title="Habilitar estudiante">
                                            <i class="bi bi-person-check"></i> Habilitar
                                        </button>
                                    `;
                                }
                            }

                            const actionCell = ACT_CAN_EDIT ? `<td>${actionBtns}</td>` : '';
                            html += `
                                <tr class="${rowClass}">
                                    <td>${estudiante.rut}</td>
                                    <td>${estudiante.apellidos}, ${estudiante.nombres}</td>
                                    <td>${badgeEstado}</td>
                                    <td title="${asignaturasTitle}">${asignaturasCount} asignaturas</td>
                                    ${actionCell}
                                </tr>
                            `;
                        });
                        tbody.html(html);
                    }
                } else {
                    tbody.html(`
                        <tr>
                            <td colspan="${ACT_COLS}" class="text-center text-danger py-4">
                                <i class="bi bi-exclamation-triangle fs-1"></i>
                                <p class="mt-2">Error al cargar estudiantes: ${response.error || 'Error desconocido'}</p>
                            </td>
                        </tr>
                    `);
                }
            },
            error: function() {
                tbody.html(`
                    <tr>
                        <td colspan="${ACT_COLS}" class="text-center text-danger py-4">
                            <i class="bi bi-wifi-off fs-1"></i>
                            <p class="mt-2">Error de conexión</p>
                        </td>
                    </tr>
                `);
            }
        });
    });

    const cambiarEstadoEstudianteAjax = (idAlumno, estado, asincronico, motivo = '') => {
        Swal.fire({
            title: 'Procesando...',
            text: 'Por favor espere',
            allowOutsideClick: false,
            didOpen: () => { Swal.showLoading(); }
        });

        $.ajax({
            url: 'cambiar_estado_estudiante.php',
            method: 'POST',
            data: {
                id_alumno: idAlumno,
                estado: estado,
                asincronico: asincronico,
                motivo: motivo
            },
            dataType: 'json',
            success: function(resp) {
                if (resp && resp.success) {
                    Swal.fire('Éxito', resp.message || 'Estado actualizado correctamente', 'success');
                    $('#curso_filtro_asignaciones').trigger('change');
                } else {
                    Swal.fire('Error', (resp && resp.error) ? resp.error : 'No se pudo actualizar el estado', 'error');
                }
            },
            error: function() {
                Swal.fire('Error', 'Error de conexión con el servidor', 'error');
            }
        });
    };

    // Deshabilitar estudiante
    $(document).on('click', '.deshabilitar-estudiante', function() {
        const id = $(this).data('id');
        const nombre = $(this).data('nombre');

        Swal.fire({
            title: '¿Deshabilitar a ' + nombre + '?',
            text: 'El estudiante conservará sus registros anteriores pero no podrá ser evaluado.',
            icon: 'warning',
            input: 'text',
            inputPlaceholder: 'Motivo opcional de deshabilitación',
            showCancelButton: true,
            confirmButtonColor: '#d33',
            confirmButtonText: 'Sí, deshabilitar',
            cancelButtonText: 'Cancelar'
        }).then((result) => {
            if (result.isConfirmed) {
                cambiarEstadoEstudianteAjax(id, 0, 0, result.value || '');
            }
        });
    });

    // Habilitar estudiante
    $(document).on('click', '.habilitar-estudiante', function() {
        const id = $(this).data('id');
        const nombre = $(this).data('nombre');

        Swal.fire({
            title: '¿Habilitar a ' + nombre + '?',
            text: 'El estudiante volverá a estar activo en el curso.',
            icon: 'question',
            input: 'text',
            inputPlaceholder: 'Motivo opcional de habilitación',
            showCancelButton: true,
            confirmButtonText: 'Sí, habilitar',
            cancelButtonText: 'Cancelar'
        }).then((result) => {
            if (result.isConfirmed) {
                cambiarEstadoEstudianteAjax(id, 1, 0, result.value || '');
            }
        });
    });

    // Marcar/Desmarcar como Asincrónico
    $(document).on('click', '.marcar-asincronico', function() {
        const id = $(this).data('id');
        const nombre = $(this).data('nombre');
        const nuevoAsincronico = parseInt($(this).data('asincronico'), 10);

        const accionText = nuevoAsincronico === 1 ? 'marcar como Asincrónico' : 'marcar como Presencial';
        const msgText = nuevoAsincronico === 1
            ? 'Los estudiantes asincrónicos solo rinden pruebas y no son evaluados en actitudinales.'
            : 'El estudiante volverá a ser evaluado en actitudinales.';

        Swal.fire({
            title: '¿Desea ' + accionText + ' a ' + nombre + '?',
            text: msgText,
            icon: 'info',
            showCancelButton: true,
            confirmButtonText: 'Sí, confirmar',
            cancelButtonText: 'Cancelar'
        }).then((result) => {
            if (result.isConfirmed) {
                cambiarEstadoEstudianteAjax(id, 1, nuevoAsincronico, '');
            }
        });
    });

    // Editar Estudiante - Cargar Modal
    $(document).on('click', '.editar-estudiante', function() {
        const id = $(this).data('id');
        const rut = $(this).data('rut');
        const nombres = $(this).data('nombres');
        const apellidos = $(this).data('apellidos');
        const curso = $(this).data('curso');

        $('#edit_id_alumno').val(id);
        $('#edit_rut').val(rut);
        $('#edit_nombres').val(nombres);
        $('#edit_apellidos').val(apellidos);
        $('#edit_curso').val(String(curso || '')).trigger('change.select2');
        loadAsignaturasByCurso(String(curso || ''));

        var myModal = new bootstrap.Modal(document.getElementById('modalEditarEstudiante'));
        myModal.show();
    });

    $('#edit_curso').on('change', function() {
        const cursoId = $(this).val();
        loadAsignaturasByCurso(cursoId);
    });

    // Guardar Edición
    $('#btnGuardarEdicion').click(function() {
        const id = $('#edit_id_alumno').val();
        const rut = $('#edit_rut').val().trim();
        const nombres = $('#edit_nombres').val().trim();
        const apellidos = $('#edit_apellidos').val().trim();
        const curso = $('#edit_curso').val();

        if (!rut || !nombres || !apellidos || !curso) {
            Swal.fire('Atención', 'Todos los campos son obligatorios', 'warning');
            return;
        }

        $.ajax({
            url: 'actualizar_estudiante.php',
            method: 'POST',
            data: {
                id_alumno: id,
                rut: rut,
                nombres: nombres,
                apellidos: apellidos,
                curso: curso
            },
            dataType: 'json',
            success: function(response) {
                if (response.success) {
                    Swal.fire('Éxito', 'Estudiante actualizado correctamente', 'success');
                    const modalEl = document.getElementById('modalEditarEstudiante');
                    const inst = bootstrap.Modal.getInstance(modalEl);
                    if (inst) inst.hide();
                    // Recargar tabla
                    $('#curso_filtro_asignaciones').trigger('change');
                } else {
                    Swal.fire('Error', response.error || 'Error al actualizar', 'error');
                }
            },
            error: function() {
                Swal.fire('Error', 'Error de comunicación con el servidor', 'error');
            }
        });
    });

    // Validación de RUT en Modal de Edición
    $('#edit_rut').on('input', function(e) {
        let rut = e.target.value.replace(/[^0-9kK-]/g, '')
                          .replace(/^(\d{2})(\d)/, '$1.$2')
                          .replace(/^(\d{2}\.\d{3})(\d)/, '$1.$2')
                          .replace(/\.(\d{3})(\d)/, '.$1-$2')
                          .toUpperCase();
        e.target.value = rut;
    });

});
</script>

<?php include 'includes/footer.php'; ?>
