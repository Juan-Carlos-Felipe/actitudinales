<?php
session_start();
$pagina = 'crear_profesor';

if (!isset($_SESSION['user_id'])) {
    header("Location: index.php");
    exit;
}
$username = $_SESSION['username'] ?? 'Invitado';

require_once '../config/database.php';

try {
    $conexion = getDatabaseConnection();

    // Obtener cursos para el selector
    $query_cursos = "SELECT id_curso, nombre FROM cursos ORDER BY nombre";
    $stmt_cursos = $conexion->prepare($query_cursos);
    $stmt_cursos->execute();
    $cursos = $stmt_cursos->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    die("Error de conexión: " . $e->getMessage());
}

include 'includes/header.php';
?>

<!-- Add Select2 CSS -->
<link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/select2-bootstrap-5-theme@1.3.0/dist/select2-bootstrap-5-theme.min.css" />

<?php include 'includes/navbar.php'; ?>

<style>
    #tablaProfesores { width: 100%; table-layout: fixed; }
    #tablaProfesores th:nth-child(1), #tablaProfesores td:nth-child(1) { width: 110px; }
    #tablaProfesores th:nth-child(2), #tablaProfesores td:nth-child(2) { width: 160px; }
    #tablaProfesores th:nth-child(3), #tablaProfesores td:nth-child(3) { width: 160px; }
    #tablaProfesores th:nth-child(4), #tablaProfesores td:nth-child(4) { width: 200px; }
    #tablaProfesores th:nth-child(5), #tablaProfesores td:nth-child(5) { width: 110px; }
    #tablaProfesores .acciones-cell { min-width: 140px; }
    #tablaProfesores .acciones-wrap { display: inline-flex; flex-wrap: wrap; gap: 0.35rem; justify-content: center; }
    #tablaProfesores .acciones-wrap .btn { flex: 0 0 auto; }
    #tablaProfesores .asignaciones-cell { white-space: nowrap; overflow-x: auto; }
    #tablaProfesores .asignaciones-cell .badge { white-space: nowrap; }
    #tablaProfesores td:not(.asignaciones-cell) { word-break: break-word; }
</style>

<main class="admin-main">
    <div class="container-fluid">
        <div class="page-header">
            <div class="page-block">
                <div class="row align-items-center">
                    <div class="col-md-12">
                        <div class="page-header-title">
                            <h5 class="mb-0">Gestión de Profesores</h5>
                        </div>
                        <ul class="breadcrumb">
                            <li class="breadcrumb-item"><a href="dashboard.php"><i class="bi bi-house"></i></a></li>
                            <li class="breadcrumb-item"><a href="#!">Profesores</a></li>
                            <li class="breadcrumb-item active">Crear y Asignar</li>
                        </ul>
                    </div>
                </div>
            </div>
        </div>

        <div class="row">
            <!-- Formulario Crear Profesor -->
            <div class="col-md-12 mb-4">
                <div class="card shadow-sm border-0">
                    <div class="card-header bg-white border-bottom-0">
                        <h5 class="mb-0 text-primary">Crear Nuevo Profesor</h5>
                    </div>
                    <div class="card-body">
                        <form id="form-profesor">
                            <div class="row">
                                <div class="col-md-3">
                                    <div class="mb-3">
                                        <label class="form-label" for="rut">RUT <span class="text-danger">*</span></label>
                                        <input type="text" class="form-control" id="rut" name="rut" required maxlength="12" placeholder="12.345.678-9">
                                        <small class="text-muted">Formato: 12.345.678-9</small>
                                    </div>
                                </div>
                                <div class="col-md-9"></div> <!-- Spacer -->
                                
                                <div class="col-md-6">
                                    <div class="mb-3">
                                        <label class="form-label" for="nombres">Nombres <span class="text-danger">*</span></label>
                                        <input type="text" class="form-control" id="nombres" name="nombres" required placeholder="Nombres del profesor">
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="mb-3">
                                        <label class="form-label" for="apellidos">Apellidos <span class="text-danger">*</span></label>
                                        <input type="text" class="form-control" id="apellidos" name="apellidos" required placeholder="Apellidos del profesor">
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="mb-3">
                                        <label class="form-label">Género <span class="text-danger">*</span></label>
                                        <div class="mt-2">
                                            <div class="form-check form-check-inline">
                                                <input class="form-check-input" type="radio" name="genero" id="generoMasculino" value="Masculino" required>
                                                <label class="form-check-label" for="generoMasculino">Masculino</label>
                                            </div>
                                            <div class="form-check form-check-inline">
                                                <input class="form-check-input" type="radio" name="genero" id="generoFemenino" value="Femenino">
                                                <label class="form-check-label" for="generoFemenino">Femenino</label>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="mb-3">
                                        <label class="form-label" for="email">Email <span class="text-danger">*</span></label>
                                        <input type="email" class="form-control" id="email" name="email" required placeholder="correo@institucion.cl">
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="mb-3">
                                        <label class="form-label" for="password">Contraseña inicial</label>
                                        <input type="password" class="form-control" id="password" name="password" readonly placeholder="Se genera con el RUT">
                                        <small class="text-muted">Primera clave: RUT sin puntos ni guión. Luego se solicitará cambiarla.</small>
                                    </div>
                                </div>
                            </div>
                            <div class="mt-3">
                                <button type="submit" class="btn btn-primary">
                                    <i class="bi bi-save me-2"></i>Guardar Profesor
                                </button>
                                <button type="button" class="btn btn-secondary" onclick="cancelarCreacion()">
                                    <i class="bi bi-x-lg me-2"></i>Cancelar
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            <!-- Listado de Profesores -->
            <div class="col-md-12">
                <div class="card shadow-sm border-0">
                    <div class="card-header bg-white border-bottom-0 d-flex justify-content-between align-items-center flex-wrap gap-2">
                        <h5 class="mb-0 text-primary">Listado de Profesores</h5>
                        <div class="input-group" style="max-width: 300px;">
                            <span class="input-group-text bg-light border-0"><i class="bi bi-search"></i></span>
                            <input type="text" class="form-control border-0 bg-light" id="buscarProfesor" placeholder="Buscar profesor...">
                        </div>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-hover table-bordered mb-0 align-middle w-100" id="tablaProfesores">
                                <thead class="table-light">
                                    <tr>
                                        <th>RUT</th>
                                        <th>Nombres</th>
                                        <th>Apellidos</th>
                                        <th>Email</th>
                                        <th>Estado</th>
                                        <th>Asignaciones</th>
                                        <th class="text-center">Acciones</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php
                                    try {
                                        $hasEstado = dbColumnExists($conexion, 'usuarios', 'estado');
                                        $selectEstado = $hasEstado ? ', u.estado' : ', 1 AS estado';
                                        $query = "SELECT p.id_profesor, p.rut, p.nombres, p.apellidos, u.email{$selectEstado}
                                                 FROM profesores p 
                                                 INNER JOIN usuarios u ON p.id_usuario = u.id_usuario 
                                                 ORDER BY p.apellidos, p.nombres";
                                        
                                        $stmt = $conexion->prepare($query);
                                        $stmt->execute();
                                        $profesores = $stmt->fetchAll(PDO::FETCH_ASSOC);
                                        
                                        if (count($profesores) > 0) {
                                            foreach ($profesores as $row) {
                                                $nombresProfesor = (string)($row['nombres'] ?? '');
                                                $apellidosProfesor = (string)($row['apellidos'] ?? '');
                                                $isActivo = (int)($row['estado'] ?? 1) === 1;

                                                if (function_exists('act_fix_mojibake')) {
                                                    $nombresProfesor = act_fix_mojibake($nombresProfesor);
                                                    $apellidosProfesor = act_fix_mojibake($apellidosProfesor);
                                                }
                                                $rowClass = $isActivo ? '' : 'table-secondary text-muted text-decoration-line-through';
                                                $badgeEstado = $isActivo
                                                    ? '<span class="badge bg-success"><i class="bi bi-check-circle me-1"></i>Activo</span>'
                                                    : '<span class="badge bg-danger"><i class="bi bi-x-circle me-1"></i>Deshabilitado</span>';

                                                echo '<tr class="'.$rowClass.'" data-profesor-id="'.$row['id_profesor'].'">';
                                                echo '<td>'.htmlspecialchars($row['rut']).'</td>';
                                                echo '<td>'.htmlspecialchars($nombresProfesor).'</td>';
                                                echo '<td>'.htmlspecialchars($apellidosProfesor).'</td>';
                                                echo '<td>'.htmlspecialchars($row['email']).'</td>';
                                                echo '<td>'.$badgeEstado.'</td>';
                                                echo '<td class="small text-wrap asignaciones-cell">';
                                                
                                                // Consultar asignaciones del profesor
                                                $query_asig = "SELECT c.nombre as curso, a.nombre as asignatura 
                                                             FROM profesor_curso_asignatura pca
                                                             INNER JOIN cursos c ON pca.id_curso = c.id_curso
                                                             INNER JOIN asignaturas a ON pca.id_asignatura = a.id_asignatura
                                                             WHERE pca.id_profesor = :id_profesor
                                                             ORDER BY c.nombre, a.nombre";
                                                $stmt_asig = $conexion->prepare($query_asig);
                                                $stmt_asig->execute(['id_profesor' => $row['id_profesor']]);
                                                $asignaciones = $stmt_asig->fetchAll(PDO::FETCH_ASSOC);
                                                
                                                if (count($asignaciones) > 0) {
                                                    foreach($asignaciones as $asig) {
                                                        echo '<span class="badge bg-light text-dark mb-1 me-1 border">' . htmlspecialchars($asig['curso']).' - '.htmlspecialchars($asig['asignatura']) . '</span>';
                                                    }
                                                } else {
                                                    echo '<span class="text-muted small f-st-italic">Sin asignaciones</span>';
                                                }
                                                
                                                echo '</td>';
                                                echo '<td class="text-center acciones-cell">
                                                        <div class="acciones-wrap">
                                                            <button type="button" 
                                                                    class="btn btn-outline-primary" 
                                                                    onclick="mostrarModalAsignaciones('.$row['id_profesor'].')"
                                                                    data-bs-toggle="tooltip" 
                                                                    title="Asignar cursos">
                                                                <i class="bi bi-grid"></i>
                                                            </button>
                                                            <button type="button" 
                                                                    class="btn btn-outline-info" 
                                                                    onclick="editarProfesor('.$row['id_profesor'].')"
                                                                    data-bs-toggle="tooltip" 
                                                                    title="Editar">
                                                                <i class="bi bi-pencil"></i>
                                                            </button>';
                                                if ($isActivo) {
                                                    echo '<button type="button"
                                                                  class="btn btn-outline-warning"
                                                                  onclick="cambiarEstadoProfesorModal('.$row['id_profesor'].', 0, \''.htmlspecialchars($nombresProfesor.' '.$apellidosProfesor, ENT_QUOTES).'\')"
                                                                  data-bs-toggle="tooltip"
                                                                  title="Deshabilitar funcionario">
                                                              <i class="bi bi-person-x"></i>
                                                          </button>';
                                                } else {
                                                    echo '<button type="button"
                                                                  class="btn btn-outline-success"
                                                                  onclick="cambiarEstadoProfesorModal('.$row['id_profesor'].', 1, \''.htmlspecialchars($nombresProfesor.' '.$apellidosProfesor, ENT_QUOTES).'\')"
                                                                  data-bs-toggle="tooltip"
                                                                  title="Habilitar funcionario">
                                                              <i class="bi bi-person-check"></i>
                                                          </button>';
                                                }
                                                echo '  <button type="button"
                                                                    class="btn btn-outline-danger" 
                                                                    onclick="eliminarProfesor('.$row['id_profesor'].')"
                                                                    data-bs-toggle="tooltip" 
                                                                    title="Eliminar">
                                                                <i class="bi bi-trash"></i>
                                                            </button>
                                                        </div>
                                                    </td>';
                                                echo '</tr>';
                                            }
                                        } else {
                                            echo '<tr><td colspan="7" class="text-center text-muted py-3">No hay profesores registrados</td></tr>';
                                        }
                                    } catch (PDOException $e) {
                                        echo '<tr><td colspan="7" class="text-center text-danger">Error al cargar datos: '.$e->getMessage().'</td></tr>';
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

<!-- Modal de Asignaciones -->
<div class="modal fade" id="asignacionesModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title"><i class="bi bi-grid me-2"></i>Asignar Cursos y Asignaturas</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" id="modal_profesor_id">
                
                <div class="alert alert-info d-flex align-items-center" role="alert">
                    <i class="bi bi-info-circle-fill me-2"></i>
                    <div>
                        Seleccione un curso para ver y asignar las asignaturas correspondientes.
                    </div>
                </div>

                <div class="mb-4">
                    <label class="form-label fw-bold">Seleccionar Curso</label>
                    <select class="form-select select2" id="curso_select" name="curso" style="width: 100%;">
                        <option value="">-- Seleccione un curso --</option>
                        <?php foreach ($cursos as $curso): ?>
                            <option value="<?= $curso['id_curso'] ?>"><?= htmlspecialchars($curso['nombre']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div id="asignaturas_container" class="border rounded p-3 bg-light d-none">
                    <h6 class="border-bottom pb-2 mb-3">Asignaturas Disponibles</h6>
                    <div id="loading_asignaturas" class="text-center py-3 d-none">
                        <div class="spinner-border text-primary" role="status">
                            <span class="visually-hidden">Cargando...</span>
                        </div>
                        <p class="mt-2 text-muted">Cargando asignaturas...</p>
                    </div>
                    <div id="lista_asignaturas" class="row g-2">
                        <!-- Checkboxes se generarán aquí -->
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cerrar</button>
                <button type="button" class="btn btn-primary" onclick="guardarAsignaciones()">
                    <i class="bi bi-save me-2"></i>Guardar Asignaciones
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Modal de Edición de Profesor -->
<div class="modal fade" id="editarProfesorModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header bg-info text-white">
                <h5 class="modal-title"><i class="bi bi-pencil me-2"></i>Editar Profesor</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <form id="form-editar-profesor">
                    <input type="hidden" id="edit_profesor_id" name="id_profesor">
                    <div class="mb-3">
                        <label class="form-label">Nombres <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" id="edit_nombres" name="nombres" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Apellidos <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" id="edit_apellidos" name="apellidos" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Email <span class="text-danger">*</span></label>
                        <input type="email" class="form-control" id="edit_email" name="email" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Nueva Contraseña</label>
                        <input type="password" class="form-control" id="edit_password" name="password" placeholder="Dejar en blanco para mantener actual">
                        <small class="text-muted">Solo llene este campo si desea cambiar la contraseña.</small>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                <button type="button" class="btn btn-primary" onclick="guardarEdicionProfesor()">
                    <i class="bi bi-save me-2"></i>Guardar Cambios
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Required Js -->
<script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

<script>
function normalizeRut(input) {
    return (input || '').replace(/[^0-9kK]/g, '').toUpperCase();
}

function formatRut(input) {
    const rut = normalizeRut(input);
    if (rut.length < 2) return rut;
    const body = rut.slice(0, -1);
    const dv = rut.slice(-1);
    let formatted = '';
    let count = 0;
    for (let i = body.length - 1; i >= 0; i--) {
        formatted = body[i] + formatted;
        count++;
        if (count % 3 === 0 && i !== 0) formatted = '.' + formatted;
    }
    return formatted + '-' + dv;
}

$(document).ready(function() {
    // Inicializar Select2
    $('.select2').select2({
        theme: 'bootstrap-5',
        dropdownParent: $('#asignacionesModal')
    });
    
    // Evento cambio de curso
    $('#curso_select').on('change', function() {
        const cursoId = $(this).val();
        const profesorId = $('#modal_profesor_id').val();
        
        if (cursoId && profesorId) {
            cargarAsignacionesCurso(profesorId, cursoId);
        } else {
            $('#asignaturas_container').addClass('d-none');
        }
    });

    const rutInput = document.getElementById('rut');
    const passInput = document.getElementById('password');
    if (rutInput) {
        const syncRut = () => {
            const formatted = formatRut(rutInput.value);
            rutInput.value = formatted;
            if (passInput) passInput.value = normalizeRut(formatted);
        };

        rutInput.addEventListener('input', syncRut);
        rutInput.addEventListener('blur', syncRut);
        syncRut();
    }

    // Formulario Crear Profesor
    $('#form-profesor').on('submit', function(e) {
        e.preventDefault();
        
        const formData = new FormData(this);
        const btn = $(this).find('button[type="submit"]');
        const originalText = btn.html();
        
        btn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-2"></span>Guardando...');
        
        $.ajax({
            url: 'guardar_profesor.php',
            type: 'POST',
            data: formData,
            processData: false,
            contentType: false,
            dataType: 'json',
            success: function(response) {
                if (response.success) {
                    Swal.fire({
                        icon: 'success',
                        title: 'Éxito',
                        text: 'Profesor creado correctamente',
                        timer: 1500,
                        showConfirmButton: false
                    }).then(() => {
                        location.reload();
                    });
                } else {
                    Swal.fire({
                        icon: 'error',
                        title: 'Error',
                        text: response.error || 'Ocurrió un error al guardar'
                    });
                    btn.prop('disabled', false).html(originalText);
                }
            },
            error: function() {
                Swal.fire({
                    icon: 'error',
                    title: 'Error',
                    text: 'Error de comunicación con el servidor'
                });
                btn.prop('disabled', false).html(originalText);
            }
        });
    });
    
    // Búsqueda en tiempo real
    $('#buscarProfesor').on('keyup', function() {
        var value = $(this).val().toLowerCase();
        $("#tablaProfesores tbody tr").filter(function() {
            $(this).toggle($(this).text().toLowerCase().indexOf(value) > -1)
        });
    });
});

function cancelarCreacion() {
    Swal.fire({
        title: '¿Cancelar creación?',
        text: "Se perderán los datos ingresados",
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#3085d6',
        cancelButtonColor: '#d33',
        confirmButtonText: 'Sí, cancelar',
        cancelButtonText: 'No, continuar'
    }).then((result) => {
        if (result.isConfirmed) {
            document.getElementById('form-profesor').reset();
            $('html, body').animate({ scrollTop: 0 }, 'fast');
        }
    });
}

// --- Funciones de Asignación ---

function mostrarModalAsignaciones(idProfesor) {
    $('#modal_profesor_id').val(idProfesor);
    $('#curso_select').val('').trigger('change'); // Resetea select y dispara evento
    $('#asignaturas_container').addClass('d-none');
    $('#asignacionesModal').modal('show');
}

function cargarAsignacionesCurso(profesorId, cursoId) {
    const container = $('#asignaturas_container');
    const lista = $('#lista_asignaturas');
    const loading = $('#loading_asignaturas');
    
    container.removeClass('d-none');
    lista.empty();
    loading.removeClass('d-none');
    
    $.ajax({
        url: 'obtener_asignaciones_profesor.php',
        type: 'POST',
        data: { 
            id_profesor: profesorId,
            id_curso: cursoId
        },
        dataType: 'json',
        success: function(response) {
            loading.addClass('d-none');
            
            if (response.success) {
                if (response.data.length === 0) {
                    lista.html('<div class="col-12 text-center text-muted">No hay asignaturas disponibles</div>');
                    return;
                }
                
                response.data.forEach(asig => {
                    const isChecked = asig.asignada == 1;
                    const html = `
                        <div class="col-md-6">
                            <div class="form-check">
                                <input class="form-check-input asignatura-check" type="checkbox" 
                                       value="${asig.id_asignatura}" 
                                       id="asig_${asig.id_asignatura}"
                                       ${isChecked ? 'checked' : ''}>
                                <label class="form-check-label" for="asig_${asig.id_asignatura}">
                                    ${asig.nombre}
                                </label>
                            </div>
                        </div>
                    `;
                    lista.append(html);
                });
            } else {
                lista.html('<div class="col-12 text-center text-danger">Error: ' + (response.error || 'No se pudieron cargar asignaturas') + '</div>');
            }
        },
        error: function() {
            loading.addClass('d-none');
            lista.html('<div class="col-12 text-center text-danger">Error de comunicación</div>');
        }
    });
}

function guardarAsignaciones() {
    const profesorId = $('#modal_profesor_id').val();
    const cursoId = $('#curso_select').val();
    
    if (!cursoId) {
        Swal.fire('Atención', 'Debe seleccionar un curso', 'warning');
        return;
    }
    
    const asignaturasSeleccionadas = [];
    $('.asignatura-check:checked').each(function() {
        asignaturasSeleccionadas.push($(this).val());
    });
    
    const btn = $('#asignacionesModal .modal-footer .btn-primary');
    const originalText = btn.html();
    btn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-2"></span>Guardando...');
    
    $.ajax({
        url: 'guardar_asignacion_profesor.php',
        type: 'POST',
        data: {
            id_profesor: profesorId,
            id_curso: cursoId,
            asignaturas: asignaturasSeleccionadas
        },
        dataType: 'json',
        success: function(response) {
            if (response.success) {
                Swal.fire({
                    icon: 'success',
                    title: 'Guardado',
                    text: 'Asignaciones actualizadas correctamente',
                    timer: 1500,
                    showConfirmButton: false
                }).then(() => {
                    location.reload();
                });
            } else {
                Swal.fire('Error', response.error || 'Error al guardar', 'error');
                btn.prop('disabled', false).html(originalText);
            }
        },
        error: function() {
            Swal.fire('Error', 'Error de comunicación', 'error');
            btn.prop('disabled', false).html(originalText);
        }
    });
}

// --- Funciones de Edición/Eliminación ---

function editarProfesor(id) {
    $.ajax({
        url: 'obtener_profesor.php',
        type: 'GET',
        data: { id: id },
        dataType: 'json',
        success: function(response) {
            if (response.success) {
                const p = response.data; // Corregido de response.profesor a response.data
                $('#edit_profesor_id').val(p.id_profesor);
                $('#edit_nombres').val(p.nombres);
                $('#edit_apellidos').val(p.apellidos);
                $('#edit_email').val(p.email);
                $('#edit_password').val(''); // Limpiar password
                
                $('#editarProfesorModal').modal('show');
            } else {
                Swal.fire('Error', response.error || 'Error al obtener datos', 'error');
            }
        },
        error: function() {
            Swal.fire('Error', 'No se pudieron cargar los datos', 'error');
        }
    });
}

function guardarEdicionProfesor() {
    const formData = new FormData(document.getElementById('form-editar-profesor'));
    
    $.ajax({
        url: 'actualizar_profesor.php',
        type: 'POST',
        data: formData,
        processData: false,
        contentType: false,
        dataType: 'json',
        success: function(response) {
            if (response.success) {
                $('#editarProfesorModal').modal('hide');
                Swal.fire({
                    icon: 'success',
                    title: 'Actualizado',
                    text: 'Datos del profesor actualizados',
                    timer: 1500,
                    showConfirmButton: false
                }).then(() => {
                    location.reload();
                });
            } else {
                Swal.fire('Error', response.error || 'Error al actualizar', 'error');
            }
        },
        error: function() {
             Swal.fire('Error', 'Error de comunicación', 'error');
        }
    });
}

function cambiarEstadoProfesorModal(idProfesor, nuevoEstado, nombreProfesor) {
    const accionText = nuevoEstado === 1 ? 'habilitar' : 'deshabilitar';
    const msgText = nuevoEstado === 1
        ? 'El funcionario podrá volver a ingresar al sistema y realizar sus operaciones.'
        : 'Un funcionario deshabilitado no podrá iniciar sesión ni realizar operaciones protegidas.';

    Swal.fire({
        title: '¿Desea ' + accionText + ' a ' + nombreProfesor + '?',
        text: msgText,
        icon: nuevoEstado === 1 ? 'question' : 'warning',
        input: 'text',
        inputPlaceholder: 'Motivo opcional',
        showCancelButton: true,
        confirmButtonColor: nuevoEstado === 1 ? '#198754' : '#ffc107',
        confirmButtonText: 'Sí, ' + accionText,
        cancelButtonText: 'Cancelar'
    }).then((result) => {
        if (result.isConfirmed) {
            Swal.fire({
                title: 'Procesando...',
                text: 'Por favor espere',
                allowOutsideClick: false,
                didOpen: () => { Swal.showLoading(); }
            });

            $.ajax({
                url: 'cambiar_estado_funcionario.php',
                type: 'POST',
                data: {
                    id_profesor: idProfesor,
                    estado: nuevoEstado,
                    motivo: result.value || ''
                },
                dataType: 'json',
                success: function(resp) {
                    if (resp && resp.success) {
                        Swal.fire({
                            icon: 'success',
                            title: 'Éxito',
                            text: resp.message || 'Estado actualizado correctamente',
                            timer: 1500,
                            showConfirmButton: false
                        }).then(() => {
                            location.reload();
                        });
                    } else {
                        Swal.fire('Error', (resp && resp.error) ? resp.error : 'No se pudo actualizar el estado', 'error');
                    }
                },
                error: function() {
                    Swal.fire('Error', 'Error de comunicación con el servidor', 'error');
                }
            });
        }
    });
}

function eliminarProfesor(id) {
    Swal.fire({
        title: '¿Está seguro?',
        text: "Esta acción eliminará al profesor y todas sus asignaciones. No se puede deshacer.",
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#d33',
        cancelButtonColor: '#3085d6',
        confirmButtonText: 'Sí, eliminar',
        cancelButtonText: 'Cancelar'
    }).then((result) => {
        if (result.isConfirmed) {
            $.ajax({
                url: 'eliminar_profesor.php',
                type: 'POST',
                data: { id_profesor: id }, // Corregido de profesor_id a id_profesor
                dataType: 'json',
                success: function(response) {
                    if (response.success) {
                        Swal.fire(
                            'Eliminado',
                            'El profesor ha sido eliminado.',
                            'success'
                        ).then(() => {
                            location.reload();
                        });
                    } else {
                        Swal.fire('Error', response.error || 'Error al eliminar', 'error');
                    }
                },
                error: function() {
                     Swal.fire('Error', 'Error de comunicación', 'error');
                }
            });
        }
    });
}
</script>

<?php include 'includes/footer.php'; ?>
