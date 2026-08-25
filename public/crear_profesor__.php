<?php
session_start();
$pagina = 'crear_profesor';

if (!isset($_SESSION['user_id'])) {
    // Si no hay sesión, redirigir al login
    header("Location: index.php");
    exit;
}
// Obtener el nombre de usuario desde la sesión
$username = $_SESSION['username'] ?? 'Invitado';

require_once '../config/database.php';

// Obtener cursos y asignaturas para los selectores
$query_cursos = "SELECT id_curso, nombre FROM cursos ORDER BY nombre";
$result_cursos = mysqli_query($conexion, $query_cursos);

// Liberar el resultado después de usarlo
if ($result_cursos) {
    mysqli_free_result($result_cursos);
}
?>

<?php include 'includes/header.php'; ?>

<!-- [ navigation menu ] start -->
<?php include 'includes/navbar.php'; ?>
<!-- [ navigation menu ] end -->

<!-- [ Main Content ] start -->
<div class="pcoded-main-container">
    <div class="pcoded-content">
        <!-- [ breadcrumb ] start -->
        <div class="page-header">
            <div class="page-block">
                <div class="row align-items-center">
                    <div class="col-md-12">
                        <div class="page-header-title">
                            <h5 class="m-b-10">Gestión de Profesores</h5>
                        </div>
                        <ul class="breadcrumb">
                            <li class="breadcrumb-item"><a href="index.html"><i class="feather icon-home"></i></a></li>
                            <li class="breadcrumb-item"><a href="#!">Profesores</a></li>
                            <li class="breadcrumb-item"><a href="#!">Crear Profesor</a></li>
                        </ul>
                    </div>
                </div>
            </div>
        </div>
        <!-- [ breadcrumb ] end -->

        <!-- [ Main Content ] start -->
        <div class="row">
            <!-- [ Form ] start -->
            <div class="col-sm-12">
                <div class="card">
                    <div class="card-header">
                        <h5>Crear Nuevo Profesor</h5>
                    </div>
                    <div class="card-body">
                        <form id="form-profesor">
                            <!-- En la sección del formulario de crear profesor -->
                            <div class="row">
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label>Nombres <span class="text-danger">*</span></label>
                                        <input type="text" class="form-control" name="nombres" required>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label>Apellidos <span class="text-danger">*</span></label>
                                        <input type="text" class="form-control" name="apellidos" required>
                                    </div>
                                </div>
                                <!-- Agregar el campo de género -->
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label>Género <span class="text-danger">*</span></label>
                                        <div class="mt-2">
                                            <div class="custom-control custom-radio custom-control-inline">
                                                <input type="radio" id="generoMasculino" name="genero" class="custom-control-input" value="Masculino" required>
                                                <label class="custom-control-label" for="generoMasculino">Masculino</label>
                                            </div>
                                            <div class="custom-control custom-radio custom-control-inline">
                                                <input type="radio" id="generoFemenino" name="genero" class="custom-control-input" value="Femenino">
                                                <label class="custom-control-label" for="generoFemenino">Femenino</label>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label>Email <span class="text-danger">*</span></label>
                                        <input type="email" class="form-control" name="email" required>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label>Contraseña <span class="text-danger">*</span></label>
                                        <input type="password" class="form-control" name="password" required>
                                    </div>
                                </div>
                            </div>
                            <button type="submit" class="btn btn-primary">
                                <i class="feather icon-save"></i> Guardar Profesor
                            </button>
                        </form>
                    </div>
                </div>
            </div>
            <!-- [ Form ] end -->

            <!-- [ Table ] start -->
            <div class="col-sm-12">
                <div class="card">
                    <div class="card-header">
                        <h5>Listado de Profesores</h5>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-hover table-bordered">
                                <thead>
                                    <tr>
                                        <th>ID</th>
                                        <th>Nombres</th>
                                        <th>Apellidos</th>
                                        <th>Email</th>
                                        <th>Asignaciones</th>
                                        <th>Acciones</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php
                                    $query = "SELECT p.id_profesor, p.nombres, p.apellidos, u.email 
                                             FROM profesores p 
                                             INNER JOIN usuarios u ON p.id_usuario = u.id_usuario 
                                             ORDER BY p.apellidos, p.nombres";
                                    
                                    $result = mysqli_query($conexion, $query);
                                    
                                    if ($result && mysqli_num_rows($result) > 0) {
                                        while($row = mysqli_fetch_assoc($result)) {
                                            echo '<tr data-profesor-id="'.$row['id_profesor'].'">';
                                            echo '<td>'.$row['id_profesor'].'</td>';
                                            echo '<td>'.$row['nombres'].'</td>';
                                            echo '<td>'.$row['apellidos'].'</td>';
                                            echo '<td>'.$row['email'].'</td>';
                                            echo '<td class="asignaciones-cell">';
                                            
                                            // Consultar asignaciones del profesor
                                            $query_asig = "SELECT c.nombre as curso, a.nombre as asignatura 
                                                         FROM profesor_curso_asignatura pca
                                                         INNER JOIN cursos c ON pca.id_curso = c.id_curso
                                                         INNER JOIN asignaturas a ON pca.id_asignatura = a.id_asignatura
                                                         WHERE pca.id_profesor = ?";
                                            $stmt = mysqli_prepare($conexion, $query_asig);
                                            mysqli_stmt_bind_param($stmt, "i", $row['id_profesor']);
                                            mysqli_stmt_execute($stmt);
                                            $result_asig = mysqli_stmt_get_result($stmt);
                                            
                                            if (mysqli_num_rows($result_asig) > 0) {
                                                while($asig = mysqli_fetch_assoc($result_asig)) {
                                                    echo $asig['curso'].' - '.$asig['asignatura'].'<br>';
                                                }
                                            } else {
                                                echo 'Sin asignaciones';
                                            }
                                            
                                            echo '</td>';
                                            echo '<td>
                                                    <button type="button" 
                                                            class="btn btn-primary btn-sm" 
                                                            onclick="mostrarModalAsignaciones('.$row['id_profesor'].')"
                                                            data-toggle="tooltip" 
                                                            title="Asignar cursos y asignaturas">
                                                        <i class="feather icon-grid"></i>
                                                    </button>
                                                    <button type="button" 
                                                            class="btn btn-info btn-sm" 
                                                            onclick="editarProfesor('.$row['id_profesor'].')"
                                                            data-toggle="tooltip" 
                                                            title="Editar profesor">
                                                        <i class="feather icon-edit"></i>
                                                    </button>
                                                    <button type="button" 
                                                            class="btn btn-danger btn-sm" 
                                                            onclick="eliminarProfesor('.$row['id_profesor'].')"
                                                            data-toggle="tooltip" 
                                                            title="Eliminar profesor">
                                                        <i class="feather icon-trash-2"></i>
                                                    </button>
                                            </td>';
                                            echo '</tr>';
                                        }
                                    }
                                    ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
            <!-- [ Table ] end -->
        </div>
        <!-- [ Main Content ] end -->
    </div>
</div>
    <!-- [ Main Content ] end -->

   <!-- Required Js -->
   <script src="assets/js/vendor-all.min.js"></script>
    <script src="assets/js/plugins/bootstrap.min.js"></script>
    <script src="assets/js/ripple.js"></script>
    <script src="assets/js/pcoded.min.js"></script>
    
    <!-- Scripts principales -->
    <script>
    $(document).ready(function() {
        // Inicializar los dropdowns de Bootstrap
        var dropdownElementList = [].slice.call(document.querySelectorAll('.dropdown-toggle'))
        var dropdownList = dropdownElementList.map(function (dropdownToggleEl) {
            return new bootstrap.Dropdown(dropdownToggleEl)
        });

        // Prevenir que el menú se cierre al hacer clic dentro
        $('.dropdown-menu.profile-notification').on('click', function (e) {
            e.stopPropagation();
        });

        // Inicializar Select2 si existe
        if (typeof $.fn.select2 !== 'undefined') {
            $('.select2').select2();
        }

        // Inicializar tooltips de Bootstrap
        var tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'))
        var tooltipList = tooltipTriggerList.map(function (tooltipTriggerEl) {
            return new bootstrap.Tooltip(tooltipTriggerEl)
        });
    });

    // Función para abrir el modal de perfil
    function abrirModalPerfil() {
        var modalPerfil = new bootstrap.Modal(document.getElementById('modalPerfil'));
        modalPerfil.show();
    }
    </script>
    
    <!-- Mantener el resto de los scripts específicos sin cambios -->
    <script>
    // Inicializar Select2
    $(document).ready(function() {
        $('.select2').select2();
    });

    // Manejar el formulario de profesor
    document.getElementById('form-profesor').addEventListener('submit', function(e) {
        e.preventDefault();
        
        const formData = new FormData(this);
        
        fetch('guardar_profesor.php', {
            method: 'POST',
            body: formData
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                alert('Profesor guardado exitosamente');
                location.reload();
            } else {
                alert('Error: ' + data.error);
            }
        })
        .catch(error => {
            console.error('Error:', error);
            alert('Error al guardar el profesor');
        });
    });

    function mostrarModalAsignaciones(profesorId) {
        document.getElementById('profesor_id').value = profesorId;
        document.getElementById('curso_select').value = '';
        document.getElementById('asignaturas_container').innerHTML = '';
        cargarAsignacionesActuales(profesorId);
        $('#asignacionesModal').modal('show');
    }

    function cargarAsignacionesActuales(profesorId) {
        const container = document.getElementById('asignaciones-actuales');
        
        fetch('obtener_asignaciones_profesor.php?id=' + profesorId)
            .then(response => response.json())
            .then(data => {
                if (data.success && data.asignaciones.length > 0) {
                    let html = '<div class="table-responsive"><table class="table table-bordered">';
                    html += '<thead><tr><th>Curso</th><th>Asignatura</th><th>Acción</th></tr></thead><tbody>';
                    
                    data.asignaciones.forEach(asig => {
                        html += `<tr>
                            <td>${asig.curso}</td>
                            <td>${asig.asignatura}</td>
                            <td>
                                <button type="button" class="btn btn-danger btn-sm" 
                                        onclick="eliminarAsignacion(${asig.id})">
                                    <i class="feather icon-trash-2"></i>
                                </button>
                            </td>
                        </tr>`;
                    });
                    
                    html += '</tbody></table></div>';
                    container.innerHTML = html;
                } else {
                    container.innerHTML = '<div class="alert alert-warning">No hay asignaciones registradas</div>';
                }
            })
            .catch(error => {
                console.error('Error:', error);
                container.innerHTML = '<div class="alert alert-danger">Error al cargar las asignaciones</div>';
            });
    }

    // Función para cargar asignaturas de un curso
    function cargarAsignaturas() {
        const cursoId = document.getElementById('curso_select').value;
        const profesorId = document.getElementById('profesor_id').value;
        const container = document.getElementById('asignaturas_container');
        
        if (!cursoId) {
            container.innerHTML = '';
            return;
        }

        container.innerHTML = '<div class="alert alert-info">Cargando asignaturas...</div>';

        // Obtener asignaturas del curso y las asignaciones actuales del profesor
        fetch('obtener_asignaturas_profesor.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded',
            },
            body: `curso_id=${cursoId}&profesor_id=${profesorId}`
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                const asignaturas = data.data;
                if (asignaturas.length > 0) {
                    let html = '<div class="asignaturas-grid">';
                    asignaturas.forEach(asignatura => {
                        html += `
                            <div class="custom-control custom-checkbox">
                                <input type="checkbox" 
                                       class="custom-control-input" 
                                       id="asig_${asignatura.id_asignatura}" 
                                       name="asignaturas[]" 
                                       value="${asignatura.id_asignatura}"
                                       ${asignatura.asignada ? 'checked' : ''}>
                                <label class="custom-control-label" 
                                       for="asig_${asignatura.id_asignatura}">
                                    ${asignatura.nombre}
                                </label>
                            </div>`;
                    });
                    html += '</div>';
                    container.innerHTML = html;
                } else {
                    container.innerHTML = '<div class="alert alert-warning">No hay asignaturas disponibles para este curso</div>';
                }
            }
        })
        .catch(error => {
            console.error('Error:', error);
            container.innerHTML = '<div class="alert alert-danger">Error al cargar las asignaturas</div>';
        });
    }


    function guardarAsignaciones() {
    const profesorId = document.getElementById('profesor_id').value;
    const cursoId = document.getElementById('curso_select').value;
    const asignaturas = Array.from(document.querySelectorAll('input[name="asignaturas[]"]:checked'))
                            .map(cb => cb.value);

    if (!cursoId || asignaturas.length === 0) {
        alert('Debe seleccionar un curso y al menos una asignatura');
        return;
    }

    // Crear objeto con los datos
    const data = {
        profesor_id: profesorId,
        curso_id: cursoId,
        asignaturas: asignaturas
    };

    fetch('guardar_asignaciones_profesor.php', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json'
        },
        body: JSON.stringify(data)
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            cargarAsignacionesActuales(profesorId);
            actualizarTablaAsignaciones(profesorId);
            alert('Asignaciones guardadas correctamente');
            document.getElementById('curso_select').value = '';
            document.getElementById('asignaturas_container').innerHTML = '';
        } else {
            throw new Error(data.error || 'Error al guardar las asignaciones');
        }
    })
    .catch(error => {
        console.error('Error:', error);
        alert(error.message);
    });
}

function eliminarAsignacion(asignacionId) {
    if (confirm('¿Está seguro de eliminar esta asignación?')) {
        const profesorId = document.getElementById('profesor_id').value;
        
        fetch('eliminar_asignacion_profesor.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded',
            },
            body: 'asignacion_id=' + asignacionId
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                cargarAsignacionesActuales(profesorId);
                actualizarTablaAsignaciones(profesorId); // Añadimos esta línea
            } else {
                alert('Error: ' + data.error);
            }
        })
        .catch(error => {
            console.error('Error:', error);
            alert('Error al eliminar la asignación');
        });
    }
}

    // Función para editar profesor
    function editarProfesor(profesorId) {
        fetch('obtener_profesor.php?id=' + profesorId)
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    document.getElementById('edit_profesor_id').value = data.profesor.id_profesor;
                    document.getElementById('edit_nombres').value = data.profesor.nombres;
                    document.getElementById('edit_apellidos').value = data.profesor.apellidos;
                    document.getElementById('edit_email').value = data.profesor.email;
                    $('#editarProfesorModal').modal('show');
                } else {
                    alert('Error al cargar los datos del profesor');
                }
            })
            .catch(error => {
                console.error('Error:', error);
                alert('Error al cargar los datos del profesor');
            });
    }

    // Función para guardar edición de profesor
    function guardarEdicionProfesor() {
        const formData = new FormData(document.getElementById('form-editar-profesor'));
        
        fetch('actualizar_profesor.php', {
            method: 'POST',
            body: formData
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                alert('Profesor actualizado exitosamente');
                location.reload();
            } else {
                alert('Error: ' + data.error);
            }
        })
        .catch(error => {
            console.error('Error:', error);
            alert('Error al actualizar el profesor');
        });
    }

    // Función para eliminar profesor
    function eliminarProfesor(profesorId) {
        if (confirm('¿Está seguro de eliminar este profesor? Esta acción no se puede deshacer.')) {
            fetch('eliminar_profesor.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: 'profesor_id=' + profesorId
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    alert('Profesor eliminado exitosamente');
                    location.reload();
                } else {
                    alert('Error: ' + data.error);
                }
            })
            .catch(error => {
                console.error('Error:', error);
                alert('Error al eliminar el profesor');
            });
        }
    }

    // Función para actualizar la tabla de asignaciones
    function actualizarTablaAsignaciones(profesorId) {
        const row = document.querySelector(`tr[data-profesor-id="${profesorId}"]`);
        if (row) {
            fetch(`obtener_asignaciones_profesor.php?id=${profesorId}`)
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        const asignacionesCell = row.querySelector('.asignaciones-cell');
                        if (asignacionesCell) {
                            const asignaciones = data.asignaciones.map(a => `${a.curso} - ${a.asignatura}`).join('<br>');
                            asignacionesCell.innerHTML = asignaciones || 'Sin asignaciones';
                        }
                    }
                });
        }
    }
    </script>

    <style>
    .asignaturas-grid {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(200px, 1fr));
        gap: 1rem;
        padding: 1rem;
        background: #f8f9fa;
        border-radius: 4px;
    }
    </style>

    <!-- Modales -->
    <!-- Modal de Asignaciones -->
    <div class="modal fade" id="asignacionesModal">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Asignar Cursos y Asignaturas</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" id="profesor_id">
                    <div class="row">
                        <div class="col-md-12">
                            <h6>Asignaciones Actuales</h6>
                            <div id="asignaciones-actuales" class="mb-4">
                                <div class="alert alert-info">Cargando asignaciones...</div>
                            </div>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-6">
                            <div class="form-group">
                                <label>Seleccionar Curso</label>                                <select class="form-control" id="curso_select" onchange="cargarAsignaturas()">
                                    <option value="">Seleccione un curso</option>
                                    <?php
                                    $query_cursos = "SELECT id_curso, nombre FROM cursos ORDER BY nombre";
                                    $result_cursos = mysqli_query($conexion, $query_cursos);
                                    while ($curso = mysqli_fetch_assoc($result_cursos)) {
                                        echo "<option value='{$curso['id_curso']}'>{$curso['nombre']}</option>";
                                    }
                                    ?>
                                </select>
                            </div>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-12">
                            <div id="asignaturas_container" class="mt-3">
                                <!-- Las asignaturas se cargarán aquí -->
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cerrar</button>
                    <button type="button" class="btn btn-primary" onclick="guardarAsignaciones()">Guardar Asignaciones</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal de Edición de Profesor -->
    <div class="modal fade" id="editarProfesorModal">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Editar Profesor</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <form id="form-editar-profesor">
                        <input type="hidden" id="edit_profesor_id" name="profesor_id">
                        <div class="form-group">
                            <label>Nombres <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" id="edit_nombres" name="nombres" required>
                        </div>
                        <div class="form-group">
                            <label>Apellidos <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" id="edit_apellidos" name="apellidos" required>
                        </div>
                        <div class="form-group">
                            <label>Email <span class="text-danger">*</span></label>
                            <input type="email" class="form-control" id="edit_email" name="email" required>
                        </div>
                        <div class="form-group">
                            <label>Nueva Contraseña (dejar en blanco para mantener la actual)</label>
                            <input type="password" class="form-control" id="edit_password" name="password">
                            <small class="form-text text-muted">Complete este campo solo si desea cambiar la contraseña.</small>
                        </div>
                    </form>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="button" class="btn btn-primary" onclick="guardarEdicionProfesor()">Guardar Cambios</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal de Perfil -->
        <div class="modal fade" id="modalPerfil" tabindex="-1" aria-labelledby="modalPerfilLabel" aria-hidden="true">
            <div class="modal-dialog">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title" id="modalPerfilLabel">Perfil de Usuario</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <div class="text-center mb-4">
                            <img src="assets/images/user/avatar-2.jpg" class="img-radius mb-2" alt="User-Profile-Image">
                            <h4><?php echo $_SESSION['username']; ?></h4>
                        </div>
                        <!-- Aquí puedes agregar más información del perfil si lo deseas -->
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cerrar</button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
    <!-- [ Main Content ] end -->

   <!-- Required Js -->
   <script src="assets/js/vendor-all.min.js"></script>
    <script src="assets/js/plugins/bootstrap.min.js"></script>
    <script src="assets/js/ripple.js"></script>
    <script src="assets/js/pcoded.min.js"></script>
    
    <!-- Scripts principales -->
    <script>
    $(document).ready(function() {
        // Inicializar los dropdowns de Bootstrap
        var dropdownElementList = [].slice.call(document.querySelectorAll('.dropdown-toggle'))
        var dropdownList = dropdownElementList.map(function (dropdownToggleEl) {
            return new bootstrap.Dropdown(dropdownToggleEl)
        });

        // Prevenir que el menú se cierre al hacer clic dentro
        $('.dropdown-menu.profile-notification').on('click', function (e) {
            e.stopPropagation();
        });

        // Inicializar Select2 si existe
        if (typeof $.fn.select2 !== 'undefined') {
            $('.select2').select2();
        }

        // Inicializar tooltips de Bootstrap
        var tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'))
        var tooltipList = tooltipTriggerList.map(function (tooltipTriggerEl) {
            return new bootstrap.Tooltip(tooltipTriggerEl)
        });
    });

    // Función para abrir el modal de perfil
    function abrirModalPerfil() {
        var modalPerfil = new bootstrap.Modal(document.getElementById('modalPerfil'));
        modalPerfil.show();
    }
    </script>
    
    <!-- Mantener el resto de los scripts específicos sin cambios -->
    <script>
    // Inicializar Select2
    $(document).ready(function() {
        $('.select2').select2();
    });

    // Manejar el formulario de profesor
    document.getElementById('form-profesor').addEventListener('submit', function(e) {
        e.preventDefault();
        
        const formData = new FormData(this);
        
        fetch('guardar_profesor.php', {
            method: 'POST',
            body: formData
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                alert('Profesor guardado exitosamente');
                location.reload();
            } else {
                alert('Error: ' + data.error);
            }
        })
        .catch(error => {
            console.error('Error:', error);
            alert('Error al guardar el profesor');
        });
    });

    function mostrarModalAsignaciones(profesorId) {
        document.getElementById('profesor_id').value = profesorId;
        document.getElementById('curso_select').value = '';
        document.getElementById('asignaturas_container').innerHTML = '';
        cargarAsignacionesActuales(profesorId);
        $('#asignacionesModal').modal('show');
    }

    function cargarAsignacionesActuales(profesorId) {
        const container = document.getElementById('asignaciones-actuales');
        
        fetch('obtener_asignaciones_profesor.php?id=' + profesorId)
            .then(response => response.json())
            .then(data => {
                if (data.success && data.asignaciones.length > 0) {
                    let html = '<div class="table-responsive"><table class="table table-bordered">';
                    html += '<thead><tr><th>Curso</th><th>Asignatura</th><th>Acción</th></tr></thead><tbody>';
                    
                    data.asignaciones.forEach(asig => {
                        html += `<tr>
                            <td>${asig.curso}</td>
                            <td>${asig.asignatura}</td>
                            <td>
                                <button type="button" class="btn btn-danger btn-sm" 
                                        onclick="eliminarAsignacion(${asig.id})">
                                    <i class="feather icon-trash-2"></i>
                                </button>
                            </td>
                        </tr>`;
                    });
                    
                    html += '</tbody></table></div>';
                    container.innerHTML = html;
                } else {
                    container.innerHTML = '<div class="alert alert-warning">No hay asignaciones registradas</div>';
                }
            })
            .catch(error => {
                console.error('Error:', error);
                container.innerHTML = '<div class="alert alert-danger">Error al cargar las asignaciones</div>';
            });
    }

    // Función para cargar asignaturas de un curso
    function cargarAsignaturas() {
        const cursoId = document.getElementById('curso_select').value;
        const profesorId = document.getElementById('profesor_id').value;
        const container = document.getElementById('asignaturas_container');
        
        if (!cursoId) {
            container.innerHTML = '';
            return;
        }

        container.innerHTML = '<div class="alert alert-info">Cargando asignaturas...</div>';

        // Obtener asignaturas del curso y las asignaciones actuales del profesor
        fetch('obtener_asignaturas_profesor.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded',
            },
            body: `curso_id=${cursoId}&profesor_id=${profesorId}`
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                const asignaturas = data.data;
                if (asignaturas.length > 0) {
                    let html = '<div class="asignaturas-grid">';
                    asignaturas.forEach(asignatura => {
                        html += `
                            <div class="custom-control custom-checkbox">
                                <input type="checkbox" 
                                       class="custom-control-input" 
                                       id="asig_${asignatura.id_asignatura}" 
                                       name="asignaturas[]" 
                                       value="${asignatura.id_asignatura}"
                                       ${asignatura.asignada ? 'checked' : ''}>
                                <label class="custom-control-label" 
                                       for="asig_${asignatura.id_asignatura}">
                                    ${asignatura.nombre}
                                </label>
                            </div>`;
                    });
                    html += '</div>';
                    container.innerHTML = html;
                } else {
                    container.innerHTML = '<div class="alert alert-warning">No hay asignaturas disponibles para este curso</div>';
                }
            }
        })
        .catch(error => {
            console.error('Error:', error);
            container.innerHTML = '<div class="alert alert-danger">Error al cargar las asignaturas</div>';
        });
    }


    function guardarAsignaciones() {
    const profesorId = document.getElementById('profesor_id').value;
    const cursoId = document.getElementById('curso_select').value;
    const asignaturas = Array.from(document.querySelectorAll('input[name="asignaturas[]"]:checked'))
                            .map(cb => cb.value);

    if (!cursoId || asignaturas.length === 0) {
        alert('Debe seleccionar un curso y al menos una asignatura');
        return;
    }

    // Crear objeto con los datos
    const data = {
        profesor_id: profesorId,
        curso_id: cursoId,
        asignaturas: asignaturas
    };

    fetch('guardar_asignaciones_profesor.php', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json'
        },
        body: JSON.stringify(data)
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            cargarAsignacionesActuales(profesorId);
            actualizarTablaAsignaciones(profesorId);
            alert('Asignaciones guardadas correctamente');
            document.getElementById('curso_select').value = '';
            document.getElementById('asignaturas_container').innerHTML = '';
        } else {
            throw new Error(data.error || 'Error al guardar las asignaciones');
        }
    })
    .catch(error => {
        console.error('Error:', error);
        alert(error.message);
    });
}

function eliminarAsignacion(asignacionId) {
    if (confirm('¿Está seguro de eliminar esta asignación?')) {
        const profesorId = document.getElementById('profesor_id').value;
        
        fetch('eliminar_asignacion_profesor.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded',
            },
            body: 'asignacion_id=' + asignacionId
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                cargarAsignacionesActuales(profesorId);
                actualizarTablaAsignaciones(profesorId); // Añadimos esta línea
            } else {
                alert('Error: ' + data.error);
            }
        })
        .catch(error => {
            console.error('Error:', error);
            alert('Error al eliminar la asignación');
        });
    }
}

    // Función para editar profesor
    function editarProfesor(profesorId) {
        fetch('obtener_profesor.php?id=' + profesorId)
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    document.getElementById('edit_profesor_id').value = data.profesor.id_profesor;
                    document.getElementById('edit_nombres').value = data.profesor.nombres;
                    document.getElementById('edit_apellidos').value = data.profesor.apellidos;
                    document.getElementById('edit_email').value = data.profesor.email;
                    $('#editarProfesorModal').modal('show');
                } else {
                    alert('Error al cargar los datos del profesor');
                }
            })
            .catch(error => {
                console.error('Error:', error);
                alert('Error al cargar los datos del profesor');
            });
    }

    // Función para guardar edición de profesor
    function guardarEdicionProfesor() {
        const formData = new FormData(document.getElementById('form-editar-profesor'));
        
        fetch('actualizar_profesor.php', {
            method: 'POST',
            body: formData
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                alert('Profesor actualizado exitosamente');
                location.reload();
            } else {
                alert('Error: ' + data.error);
            }
        })
        .catch(error => {
            console.error('Error:', error);
            alert('Error al actualizar el profesor');
        });
    }

    // Función para eliminar profesor
    function eliminarProfesor(profesorId) {
        if (confirm('¿Está seguro de eliminar este profesor? Esta acción no se puede deshacer.')) {
            fetch('eliminar_profesor.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: 'profesor_id=' + profesorId
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    alert('Profesor eliminado exitosamente');
                    location.reload();
                } else {
                    alert('Error: ' + data.error);
                }
            })
            .catch(error => {
                console.error('Error:', error);
                alert('Error al eliminar el profesor');
            });
        }
    }

    // Función para actualizar la tabla de asignaciones
    function actualizarTablaAsignaciones(profesorId) {
        const row = document.querySelector(`tr[data-profesor-id="${profesorId}"]`);
        if (row) {
            fetch(`obtener_asignaciones_profesor.php?id=${profesorId}`)
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        const asignacionesCell = row.querySelector('.asignaciones-cell');
                        if (asignacionesCell) {
                            const asignaciones = data.asignaciones.map(a => `${a.curso} - ${a.asignatura}`).join('<br>');
                            asignacionesCell.innerHTML = asignaciones || 'Sin asignaciones';
                        }
                    }
                });
        }
    }
    </script>

    <style>
    .asignaturas-grid {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(200px, 1fr));
        gap: 1rem;
        padding: 1rem;
        background: #f8f9fa;
        border-radius: 4px;
    }
    </style>

    <!-- Modales -->
    <!-- Modal de Asignaciones -->
    <div class="modal fade" id="asignacionesModal">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Asignar Cursos y Asignaturas</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" id="profesor_id">
                    <div class="row">
                        <div class="col-md-12">
                            <h6>Asignaciones Actuales</h6>
                            <div id="asignaciones-actuales" class="mb-4">
                                <div class="alert alert-info">Cargando asignaciones...</div>
                            </div>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-6">
                            <div class="form-group">
                                <label>Seleccionar Curso</label>                                <select class="form-control" id="curso_select" onchange="cargarAsignaturas()">
                                    <option value="">Seleccione un curso</option>
                                    <?php
                                    $query_cursos = "SELECT id_curso, nombre FROM cursos ORDER BY nombre";
                                    $result_cursos = mysqli_query($conexion, $query_cursos);
                                    while ($curso = mysqli_fetch_assoc($result_cursos)) {
                                        echo "<option value='{$curso['id_curso']}'>{$curso['nombre']}</option>";
                                    }
                                    ?>
                                </select>
                            </div>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-12">
                            <div id="asignaturas_container" class="mt-3">
                                <!-- Las asignaturas se cargarán aquí -->
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cerrar</button>
                    <button type="button" class="btn btn-primary" onclick="guardarAsignaciones()">Guardar Asignaciones</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal de Edición de Profesor -->
    <div class="modal fade" id="editarProfesorModal">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Editar Profesor</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <form id="form-editar-profesor">
                        <input type="hidden" id="edit_profesor_id" name="profesor_id">
                        <div class="form-group">
                            <label>Nombres <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" id="edit_nombres" name="nombres" required>
                        </div>
                        <div class="form-group">
                            <label>Apellidos <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" id="edit_apellidos" name="apellidos" required>
                        </div>
                        <div class="form-group">
                            <label>Email <span class="text-danger">*</span></label>
                            <input type="email" class="form-control" id="edit_email" name="email" required>
                        </div>
                        <div class="form-group">
                            <label>Nueva Contraseña (dejar en blanco para mantener la actual)</label>
                            <input type="password" class="form-control" id="edit_password" name="password">
                            <small class="form-text text-muted">Complete este campo solo si desea cambiar la contraseña.</small>
                        </div>
                    </form>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="button" class="btn btn-primary" onclick="guardarEdicionProfesor()">Guardar Cambios</button>
                </div>
            </div>
        </div>
    </div>


</body>
</html>


<!--Eliminar el boton de Tema Pro-->
<script>
    document.addEventListener("DOMContentLoaded", function() {
        const fixedButton = document.querySelector(".fixed-button");
        if (fixedButton) {
            fixedButton.remove();
        }
    });
    </script>

<?php
include 'includes/footer.php';
mysqli_close($conexion);
?>
