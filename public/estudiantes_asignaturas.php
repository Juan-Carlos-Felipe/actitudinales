<?php
session_start();
$pagina = 'estudiantes_asignaturas';

if (!isset($_SESSION['user_id'])) {
    header("Location: index.php");
    exit;
}

$username = $_SESSION['username'] ?? 'Invitado';

http_response_code(410);
die('Pantalla obsoleta. La plataforma ya no usa asignación estudiante↔asignatura; se obtiene desde matrícula + malla anual.');

require_once '../config/database.php';

try {
    $conexion = getDatabaseConnection();
    $anio_lectivo_id = getActiveAcademicYearId($conexion);
    
    // Configuración de paginación
    $registros_por_pagina = 20;
    $pagina_actual = isset($_GET['pagina']) ? (int)$_GET['pagina'] : 1;
    if ($pagina_actual < 1) $pagina_actual = 1;
    $offset = ($pagina_actual - 1) * $registros_por_pagina;

    // Filtro de búsqueda
    $busqueda = isset($_GET['busqueda']) ? trim($_GET['busqueda']) : '';
    $curso_filtro = isset($_GET['curso_id']) ? (int)$_GET['curso_id'] : 0;
    
    $condicion_busqueda = "";
    $params_busqueda = [];

    if (!empty($busqueda)) {
        $condicion_busqueda .= " AND (a.nombres LIKE :busqueda OR a.apellidos LIKE :busqueda OR a.rut LIKE :busqueda)";
        $params_busqueda[':busqueda'] = "%$busqueda%";
    }
    
    if ($curso_filtro > 0) {
        $condicion_busqueda .= " AND a.id_curso = :curso_id";
        $params_busqueda[':curso_id'] = $curso_filtro;
    }

    // Contar total de registros para paginación
    if ($anio_lectivo_id && dbTableExists($conexion, 'matriculas')) {
        $condicion_busqueda_m = $condicion_busqueda;
        if ($curso_filtro > 0) {
            $condicion_busqueda_m = preg_replace('/AND\s+a\.id_curso\s*=\s*:curso_id/', 'AND m.id_curso = :curso_id', $condicion_busqueda_m) ?: $condicion_busqueda_m;
        }
        $query_count = "
            SELECT COUNT(DISTINCT a.id_alumno) as total
            FROM matriculas m
            INNER JOIN alumnos a ON a.id_alumno = m.id_alumno
            INNER JOIN cursos c ON m.id_curso = c.id_curso
            WHERE m.id_anio_lectivo = :id_anio_lectivo
              AND a.estado = 1
              {$condicion_busqueda_m}
        ";
        $stmt_count = $conexion->prepare($query_count);
        $stmt_count->bindValue(':id_anio_lectivo', $anio_lectivo_id, PDO::PARAM_INT);
    } else {
        $query_count = "SELECT COUNT(DISTINCT a.id_alumno) as total 
                        FROM alumnos a
                        LEFT JOIN cursos c ON a.id_curso = c.id_curso
                        WHERE a.estado = 1 $condicion_busqueda";
        $stmt_count = $conexion->prepare($query_count);
    }
    
    foreach ($params_busqueda as $key => $value) {
        $stmt_count->bindValue($key, $value);
    }
    $stmt_count->execute();
    $total_registros = $stmt_count->fetch(PDO::FETCH_ASSOC)['total'];
    $total_paginas = ceil($total_registros / $registros_por_pagina);

    // Obtener lista de estudiantes con sus asignaturas (paginado)
    if ($anio_lectivo_id && dbTableExists($conexion, 'matriculas')) {
        $condicion_busqueda_m = $condicion_busqueda;
        if ($curso_filtro > 0) {
            $condicion_busqueda_m = preg_replace('/AND\s+a\.id_curso\s*=\s*:curso_id/', 'AND m.id_curso = :curso_id', $condicion_busqueda_m) ?: $condicion_busqueda_m;
        }
        $query = "
            SELECT a.id_alumno as id_estudiante, a.rut, a.nombres, a.apellidos, c.nombre as curso,
              GROUP_CONCAT(asig.nombre SEPARATOR ', ') as asignaturas
            FROM matriculas m
            INNER JOIN alumnos a ON a.id_alumno = m.id_alumno
            INNER JOIN cursos c ON m.id_curso = c.id_curso
            LEFT JOIN estudiante_asignatura ea ON a.id_alumno = ea.id_alumno
            LEFT JOIN asignaturas asig ON ea.id_asignatura = asig.id_asignatura
            WHERE m.id_anio_lectivo = :id_anio_lectivo
              AND a.estado = 1
              {$condicion_busqueda_m}
            GROUP BY a.id_alumno, a.rut, a.nombres, a.apellidos, c.nombre
            ORDER BY c.nombre, a.apellidos, a.nombres
            LIMIT :limit OFFSET :offset
        ";
        $stmt = $conexion->prepare($query);
        $stmt->bindValue(':id_anio_lectivo', $anio_lectivo_id, PDO::PARAM_INT);
    } else {
        $query = "SELECT a.id_alumno as id_estudiante, a.rut, a.nombres, a.apellidos, c.nombre as curso,
                  GROUP_CONCAT(asig.nombre SEPARATOR ', ') as asignaturas
                  FROM alumnos a
                  LEFT JOIN cursos c ON a.id_curso = c.id_curso
                  LEFT JOIN estudiante_asignatura ea ON a.id_alumno = ea.id_alumno
                  LEFT JOIN asignaturas asig ON ea.id_asignatura = asig.id_asignatura
                  WHERE a.estado = 1 $condicion_busqueda
                  GROUP BY a.id_alumno, a.rut, a.nombres, a.apellidos, c.nombre
                  ORDER BY c.nombre, a.apellidos, a.nombres
                  LIMIT :limit OFFSET :offset";
        $stmt = $conexion->prepare($query);
    }
              
    foreach ($params_busqueda as $key => $value) {
        $stmt->bindValue($key, $value);
    }
    $stmt->bindValue(':limit', $registros_por_pagina, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();
    $estudiantes = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Obtener todas las asignaturas para el modal
    $query_asignaturas = "SELECT * FROM asignaturas ORDER BY nombre";
    $stmt_asignaturas = $conexion->query($query_asignaturas);
    $asignaturas = $stmt_asignaturas->fetchAll(PDO::FETCH_ASSOC);

    // Obtener cursos para el filtro
    if ($anio_lectivo_id && dbTableExists($conexion, 'matriculas')) {
        $query_cursos_filtro = "
            SELECT DISTINCT c.id_curso, c.nombre
            FROM cursos c
            INNER JOIN matriculas m ON m.id_curso = c.id_curso
            WHERE m.id_anio_lectivo = :id_anio_lectivo
            ORDER BY c.nombre
        ";
        $stmt_cursos_filtro = $conexion->prepare($query_cursos_filtro);
        $stmt_cursos_filtro->execute(['id_anio_lectivo' => $anio_lectivo_id]);
        $cursos_filtro = $stmt_cursos_filtro->fetchAll(PDO::FETCH_ASSOC);
    } else {
        $query_cursos_filtro = "SELECT id_curso, nombre FROM cursos ORDER BY nombre";
        $stmt_cursos_filtro = $conexion->prepare($query_cursos_filtro);
        $stmt_cursos_filtro->execute();
        $cursos_filtro = $stmt_cursos_filtro->fetchAll(PDO::FETCH_ASSOC);
    }

} catch (PDOException $e) {
    die("Error de base de datos: " . $e->getMessage());
}

include 'includes/header.php';
?>

<!-- Add Select2 CSS -->
<link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/select2-bootstrap-5-theme@1.3.0/dist/select2-bootstrap-5-theme.min.css" />

<?php
include 'includes/navbar.php';
?>

<main class="admin-main">
    <div class="container-fluid">
        <div class="page-header">
            <div class="page-block">
                <div class="row align-items-center">
                    <div class="col-md-12">
                        <div class="page-header-title">
                            <h5 class="mb-0">Estudiantes y Asignaturas</h5>
                        </div>
                        <ul class="breadcrumb">
                            <li class="breadcrumb-item"><a href="dashboard.php"><i class="bi bi-house"></i></a></li>
                            <li class="breadcrumb-item"><a href="#!">Estudiantes</a></li>
                            <li class="breadcrumb-item active">Asignación de Asignaturas</li>
                        </ul>
                    </div>
                </div>
            </div>
        </div>

        <div class="row">
            <div class="col-md-12">
                <div class="card shadow-sm border-0">
                    <div class="card-header bg-white border-bottom-0">
                        <div class="row align-items-center">
                            <div class="col-md-4">
                                <h5 class="mb-0 text-primary">Lista de Estudiantes y Asignaturas</h5>
                            </div>
                            <div class="col-md-8">
                                <form class="d-flex justify-content-end gap-2" method="GET">
                                    <select class="form-select form-select-sm select2-filter" name="curso_id" style="width: 200px;">
                                        <option value="">Todos los cursos</option>
                                        <?php foreach ($cursos_filtro as $c): ?>
                                            <option value="<?= $c['id_curso'] ?>" <?= ($curso_filtro == $c['id_curso']) ? 'selected' : '' ?>>
                                                <?= htmlspecialchars($c['nombre']) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                    <div class="input-group input-group-sm" style="width: 250px;">
                                        <input class="form-control" type="search" name="busqueda" placeholder="Buscar por nombre o RUT..." value="<?= htmlspecialchars($busqueda) ?>">
                                        <button class="btn btn-primary" type="submit"><i class="bi bi-search"></i></button>
                                    </div>
                                    <?php if (!empty($busqueda) || $curso_filtro > 0): ?>
                                        <a href="estudiantes_asignaturas.php" class="btn btn-secondary btn-sm" title="Limpiar filtros"><i class="bi bi-x-lg"></i></a>
                                    <?php endif; ?>
                                </form>
                            </div>
                        </div>
                    </div>
                    <div class="card-body">
                        <div class="d-flex justify-content-end mb-3">
                            <button id="asignarAsignaturas" class="btn btn-primary">
                                <i class="bi bi-journal-plus"></i> Asignar Asignaturas
                            </button>
                        </div>

                        <div class="table-responsive">
                            <table class="table table-hover table-bordered align-middle text-nowrap mb-0">
                                <thead class="table-light">
                                    <tr>
                                        <th>
                                            <div class="form-check">
                                                <input type="checkbox" class="form-check-input" id="checkAll">
                                                <label class="form-check-label" for="checkAll"></label>
                                            </div>
                                        </th>
                                        <th>RUT</th>
                                        <th>Nombre</th>
                                        <th>Curso</th>
                                        <th>Asignaturas</th>
                                        <th>Acciones</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($estudiantes as $estudiante): ?>
                                    <tr>
                                        <td>
                                            <div class="form-check">
                                                <input type="checkbox" class="form-check-input estudiante-check" value="<?= $estudiante['id_estudiante'] ?>">
                                                <label class="form-check-label"></label>
                                            </div>
                                        </td>
                                        <td><?= htmlspecialchars($estudiante['rut']) ?></td>
                                        <td><?= htmlspecialchars($estudiante['nombres'] . ' ' . $estudiante['apellidos']) ?></td>
                                        <td><?= htmlspecialchars($estudiante['curso'] ?? 'Sin Curso') ?></td>
                                        <td><?= htmlspecialchars($estudiante['asignaturas'] ?? 'Ninguna') ?></td>
                                        <td>
                                            <button class="btn btn-sm btn-light-primary editar-individual" 
                                                    data-id="<?= $estudiante['id_estudiante'] ?>">
                                                <i class="bi bi-pencil"></i> Editar
                                            </button>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>

                        <!-- Paginación -->
                        <?php if ($total_paginas > 1): ?>
                        <nav aria-label="Navegación de páginas" class="mt-3">
                            <ul class="pagination justify-content-center">
                                <?php if ($pagina_actual > 1): ?>
                                <li class="page-item">
                                    <a class="page-link" href="?pagina=<?= $pagina_actual - 1 ?>&busqueda=<?= urlencode($busqueda) ?>" aria-label="Anterior">
                                        <span aria-hidden="true">&laquo;</span>
                                    </a>
                                </li>
                                <?php endif; ?>
                                
                                <?php 
                                $rango = 2;
                                $inicio = max(1, $pagina_actual - $rango);
                                $fin = min($total_paginas, $pagina_actual + $rango);
                                
                                if ($inicio > 1) {
                                    echo '<li class="page-item"><a class="page-link" href="?pagina=1&busqueda='.urlencode($busqueda).'">1</a></li>';
                                    if ($inicio > 2) echo '<li class="page-item disabled"><span class="page-link">...</span></li>';
                                }
                                
                                for ($i = $inicio; $i <= $fin; $i++): ?>
                                <li class="page-item <?= ($i == $pagina_actual) ? 'active' : '' ?>">
                                    <a class="page-link" href="?pagina=<?= $i ?>&busqueda=<?= urlencode($busqueda) ?>"><?= $i ?></a>
                                </li>
                                <?php endfor; 
                                
                                if ($fin < $total_paginas) {
                                    if ($fin < $total_paginas - 1) echo '<li class="page-item disabled"><span class="page-link">...</span></li>';
                                    echo '<li class="page-item"><a class="page-link" href="?pagina='.$total_paginas.'&busqueda='.urlencode($busqueda).'">'.$total_paginas.'</a></li>';
                                }
                                ?>
                                
                                <?php if ($pagina_actual < $total_paginas): ?>
                                <li class="page-item">
                                    <a class="page-link" href="?pagina=<?= $pagina_actual + 1 ?>&busqueda=<?= urlencode($busqueda) ?>" aria-label="Siguiente">
                                        <span aria-hidden="true">&raquo;</span>
                                    </a>
                                </li>
                                <?php endif; ?>
                            </ul>
                        </nav>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
</main>

<!-- Modal para asignación masiva e individual -->
<div class="modal fade" id="asignacionMasivaModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header" style="background-color: #f8f9fa;">
                <h5 class="modal-title" id="modalTitle">Asignar Asignaturas</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="mb-2">
                    <div class="form-check">
                        <input type="checkbox" class="form-check-input" id="checkAllModal">
                        <label class="form-check-label" for="checkAllModal"><strong>Seleccionar Todas</strong></label>
                    </div>
                </div>
                <hr class="my-2">
                <form id="formAsignacionMasiva">
                    <input type="hidden" id="id_estudiante_individual" name="id_estudiante_individual">
                    <?php foreach ($asignaturas as $asignatura): ?>
                    <div class="form-check">
                        <input type="checkbox" class="form-check-input" 
                               name="asignaturas[]" 
                               value="<?= $asignatura['id_asignatura'] ?>"
                               id="asig_<?= $asignatura['id_asignatura'] ?>">
                        <label class="form-check-label" for="asig_<?= $asignatura['id_asignatura'] ?>">
                            <?= htmlspecialchars($asignatura['nombre']) ?>
                        </label>
                    </div>
                    <?php endforeach; ?>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cerrar</button>
                <button type="button" class="btn btn-primary" id="guardarAsignacionMasiva">Guardar</button>
            </div>
        </div>
    </div>
</div>

<!-- Required Js -->
<script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

<script>
$(document).ready(function() {
    // Inicializar Select2
    $('.select2-filter').select2({
        theme: 'bootstrap-5',
        width: 'resolve'
    });

    // Checkbox "Seleccionar todos"
    $('#checkAll').change(function() {
        $('.estudiante-check').prop('checked', $(this).prop('checked'));
    });
    
    // Botón auxiliar para seleccionar todos
    $('#seleccionarTodos').click(function() {
        var isChecked = $('#checkAll').prop('checked');
        $('#checkAll').prop('checked', !isChecked).trigger('change');
    });

    // Checkbox "Seleccionar todas" en el modal
    $('#checkAllModal').change(function() {
        $('#formAsignacionMasiva input[type="checkbox"]').prop('checked', $(this).prop('checked'));
    });

    // Botón de asignación masiva
    $('#asignarAsignaturas').click(function() {
        var seleccionados = $('.estudiante-check:checked').length;
        if (seleccionados === 0) {
            Swal.fire({
                icon: 'warning',
                title: 'Atención',
                text: 'Por favor, seleccione al menos un estudiante'
            });
            return;
        }
        
        // Resetear modal para modo masivo
        $('#id_estudiante_individual').val('');
        $('#modalTitle').text('Asignación Masiva de Asignaturas');
        $('#formAsignacionMasiva')[0].reset();
        $('input[name="asignaturas[]"]').prop('checked', false);
        
        $('#asignacionMasivaModal').modal('show');
    });

    // Editar individual
    $('.editar-individual').click(function() {
        var id = $(this).data('id');
        var btn = $(this);
        
        // Configurar modal para modo individual
        $('#id_estudiante_individual').val(id);
        $('#modalTitle').text('Editar Asignaturas del Estudiante');
        
        // Mostrar indicador de carga
        Swal.fire({
            title: 'Cargando...',
            text: 'Obteniendo asignaturas del estudiante',
            allowOutsideClick: false,
            didOpen: () => {
                Swal.showLoading();
            }
        });
        
        // Cargar asignaturas actuales
        $.ajax({
            url: 'obtener_asignaturas_estudiante.php',
            method: 'POST',
            data: { id_alumno: id },
            dataType: 'json',
            success: function(response) {
                Swal.close();
                if (response.success) {
                    // Resetear checkboxes
                    $('input[name="asignaturas[]"]').prop('checked', false);
                    
                    // Marcar las asignadas
                    if (response.data && Array.isArray(response.data)) {
                        response.data.forEach(function(asignatura) {
                             // Asumimos que el backend devuelve un array de objetos con id_asignatura
                             // y posiblemente un flag 'asignada' o simplemente la lista de asignadas.
                             // Ajustar según la respuesta real de obtener_asignaturas_estudiante.php
                             // Si devuelve todas las asignaturas con flag:
                             if (asignatura.asignada == 1) {
                                 $('#asig_' + asignatura.id_asignatura).prop('checked', true);
                             }
                        });
                    }
                    
                    $('#asignacionMasivaModal').modal('show');
                } else {
                    Swal.fire({
                        icon: 'error',
                        title: 'Error',
                        text: 'Error al cargar asignaturas: ' + (response.error || 'Desconocido')
                    });
                }
            },
            error: function() {
                Swal.close();
                Swal.fire({
                    icon: 'error',
                    title: 'Error',
                    text: 'Error al cargar datos del estudiante. Por favor, inténtelo de nuevo.'
                });
            }
        });
    });

    // Guardar asignación (Masiva o Individual)
    $('#guardarAsignacionMasiva').click(function() {
        var idIndividual = $('#id_estudiante_individual').val();
        var estudiantes = [];
        
        if (idIndividual) {
            estudiantes.push(idIndividual);
        } else {
            $('.estudiante-check:checked').each(function() {
                estudiantes.push($(this).val());
            });
        }

        var asignaturas = [];
        $('#formAsignacionMasiva input:checked').each(function() {
            asignaturas.push($(this).val());
        });
        
        if (estudiantes.length === 0) {
             Swal.fire('Error', 'No hay estudiantes seleccionados', 'error');
             return;
        }
        
        // En modo individual, permitimos guardar sin asignaturas (eliminar todas)
        // En modo masivo, requerimos al menos una asignatura si se desea
        // Pero podría ser válido quitar asignaturas masivamente? 
        // Por seguridad, en masivo pedimos confirmación si no hay asignaturas
        
        if (!idIndividual && asignaturas.length === 0) {
            Swal.fire({
                icon: 'warning',
                title: 'Atención',
                text: 'No ha seleccionado ninguna asignatura. ¿Desea continuar? (Se eliminarán todas las asignaturas asignadas a los estudiantes seleccionados)',
                showCancelButton: true,
                confirmButtonText: 'Sí, continuar'
            }).then((result) => {
                if (result.isConfirmed) {
                    enviarDatos(estudiantes, asignaturas);
                }
            });
            return;
        }

        enviarDatos(estudiantes, asignaturas);
    });

    function enviarDatos(estudiantes, asignaturas) {
        var btnGuardar = $('#guardarAsignacionMasiva');
        var originalText = btnGuardar.text();
        
        btnGuardar.prop('disabled', true).html('<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span> Guardando...');

        $.ajax({
            url: 'guardar_asignacion_masiva.php',
            method: 'POST',
            data: {
                estudiantes: estudiantes,
                asignaturas: asignaturas
            },
            dataType: 'json',
            success: function(response) {
                if (response.success) {
                    $('#asignacionMasivaModal').modal('hide');
                    Swal.fire({
                        icon: 'success',
                        title: 'Éxito',
                        text: 'Asignaturas guardadas correctamente',
                        timer: 1500,
                        showConfirmButton: false
                    }).then(() => {
                        location.reload();
                    });
                } else {
                    Swal.fire({
                        icon: 'error',
                        title: 'Error',
                        text: 'Error: ' + (response.error || 'Error desconocido')
                    });
                }
            },
            error: function() {
                Swal.fire({
                    icon: 'error',
                    title: 'Error',
                    text: 'Error en la comunicación con el servidor'
                });
            },
            complete: function() {
                btnGuardar.prop('disabled', false).text(originalText);
            }
        });
    }
});
</script>

<?php include 'includes/footer.php'; ?>
