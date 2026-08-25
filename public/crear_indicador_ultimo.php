<?php
session_start();
$pagina = 'indicadores';

if (!isset($_SESSION['user_id'])) {
    // Si no hay sesión, redirigir al login
    header("Location: index.php");
    exit;
}
// Obtener el nombre de usuario desde la sesión
$username = $_SESSION['username'] ?? 'Invitado';

// Reemplazar solo la sección de consulta al inicio del archivo
require_once '../config/database.php';

try {
    if (!isset($conexion) || !$conexion) {
        throw new Exception("Error de conexión");
    }

    // Consulta principal para obtener indicadores
    // Primero, modificar la consulta SQL para ordenar por ID ascendente
    $query = "SELECT i.id, i.descripcion, i.norma
             FROM indicadores i
             ORDER BY i.id ASC";  // Cambiado de DESC a ASC
             
    $resultado = mysqli_query($conexion, $query);
    
    if (!$resultado) {
        throw new Exception("Error en la consulta: " . mysqli_error($conexion));
    }

    $todos_indicadores = [];
    while ($row = mysqli_fetch_assoc($resultado)) {
        // Consulta separada para descriptores
        $descriptores_query = "SELECT id, descriptor 
                             FROM descriptores 
                             WHERE indicator_id = {$row['id']}
                             ORDER BY id";
        $descriptores_result = mysqli_query($conexion, $descriptores_query);
        
        if ($descriptores_result) {
            $descriptores = [];
            while ($descriptor = mysqli_fetch_assoc($descriptores_result)) {
                $descriptores[] = $descriptor;
            }
            $row['descriptores'] = $descriptores;
            $todos_indicadores[] = $row;
        }
    }

} catch (Exception $e) {
    error_log("Error: " . $e->getMessage());
    $todos_indicadores = [];
}

?>

<?php include 'includes/header.php'; ?>
<?php include 'includes/navbar.php'; ?>

<!-- [ Main Content ] start -->
<div class="pcoded-main-container">
    <div class="pcoded-content">
        <!-- [ breadcrumb ] start -->
        <div class="page-header">
            <div class="page-block">
                <div class="row align-items-center">
                    <div class="col-md-12">
                        <div class="page-header-title">
                            <h5 class="m-b-10">Crear Indicador</h5>
                        </div>
                        <ul class="breadcrumb">
                            <li class="breadcrumb-item"><a href="dashboard.php"><i class="feather icon-home"></i></a></li>
                            <li class="breadcrumb-item"><a href="#!">Indicadores</a></li>
                            <li class="breadcrumb-item"><a href="#!">Crear Indicador</a></li>
                        </ul>
                    </div>
                </div>
            </div>
        </div>
        <!-- [ breadcrumb ] end -->

       <!-- [ Main Content ] start -->
       <div class="row">
                <!-- [ Hover-table ] start -->
                <div class="col-md-12">
                    <div class="card">
                        <div class="card-header">
                            <h5>Nuevo Indicador</h5>
                            <span class="d-block m-t-5">Crea un indicador con su norma y descriptores asociados</span>
                        </div>
                        <div class="card-body table-border-style">
                            <div class="row">
                                <div class="col-md-12">
                                    <form method="POST" action="../app/controllers/IndicatorController.php" id="form_indicador">
                                        <div class="form-group">
                                            <label for="descripcion">Descripción del Indicador</label>
                                            <input type="text" class="form-control" id="descripcion" name="descripcion" placeholder="Escribe la descripción del indicador" required>
                                        </div>

                                        <div class="form-group">
                                            <label for="norma">Norma Asociada</label>
                                            <input type="text" class="form-control" id="norma" name="norma" placeholder="Escribe la norma asociada" required>
                                        </div>

                                        <div class="form-group">
                                            <label>Descriptores</label>
                                            <div id="descriptorsContainer">
                                                <div class="input-group mb-2">
                                                    <input type="text" class="form-control descriptor-input" name="descriptors[]" placeholder="Escribe un descriptor" required>
                                                    <button type="button" class="btn btn-danger remove-descriptor">Eliminar</button>
                                                </div>
                                            </div>
                                            <button type="button" id="addDescriptorBtn" class="btn btn-secondary mt-2">Agregar Descriptor</button>
                                        </div>

                                        <div class="form-group">
                                            <button type="submit" id="guardarIndicador" class="btn btn-primary">Guardar Indicador</button>
                                            <button type="button" id="cancelarIndicador" class="btn btn-secondary ms-2">Cancelar</button>
                                        </div>
                                    </form>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <!-- [ Hover-table ] end -->
            </div>
        </div>
    </section>

    <!-- Tabla de Indicadores Existentes -->
<!-- Reemplazar la sección de Indicadores Existentes -->
<div class="col-md-12 mt-4">
    <div class="card">
        <div class="card-header">
            <h4 class="card-title">Indicadores Existentes</h4>
        </div>
        <div class="card-body">
            <?php if (!empty($todos_indicadores)): ?>
                <div class="table-responsive">
                    <table class="table table-hover">
                        <thead>
                            <tr>
                                <th style="width: 80px">N°</th>
                                <th>Indicador</th>
                                <th style="width: 150px" class="text-center">Acciones</th>
                                <th style="width: 50px"></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($todos_indicadores as $index => $indicador): ?>
                                <tr class="accordion-row" data-bs-toggle="collapse" data-bs-target="#collapse<?php echo $indicador['id']; ?>" style="cursor: pointer;">
                                    <td><?php echo $index + 1; ?></td>
                                    <td><?php echo htmlspecialchars($indicador['descripcion']); ?></td>
                                    <td class="text-center" onclick="event.stopPropagation();">
                                        <button class="btn btn-primary btn-sm" 
                                                data-bs-toggle="tooltip" 
                                                data-bs-placement="top" 
                                                title="Editar este indicador"
                                                onclick="editarIndicador(<?php echo htmlspecialchars(json_encode($indicador)); ?>)">
                                            <i class="feather icon-edit"></i>
                                        </button>
                                        <button class="btn btn-danger btn-sm ms-2" 
                                                data-bs-toggle="tooltip" 
                                                data-bs-placement="top" 
                                                title="Eliminar este indicador"
                                                onclick="eliminarIndicador(<?php echo $indicador['id']; ?>)">
                                            <i class="feather icon-trash-2"></i>
                                        </button>
                                    </td>
                                    <td>
                                        <i class="feather icon-chevron-down"></i>
                                    </td>
                                </tr>
                                <tr>
                                    <td colspan="4" class="p-0">
                                        <div id="collapse<?php echo $indicador['id']; ?>" 
                                             class="collapse" 
                                             data-bs-parent="#accordionIndicadores">
                                            <div class="p-3 bg-light">
                                                <h6 class="fw-bold mb-2">Norma:</h6>
                                                <p class="mb-3"><?php echo htmlspecialchars($indicador['norma']); ?></p>
                                                
                                                <?php if (!empty($indicador['descriptores'])): ?>
                                                    <h6 class="fw-bold mb-2">Descriptores:</h6>
                                                    <ul class="list-unstyled mb-0">
                                                        <?php foreach ($indicador['descriptores'] as $descriptor): ?>
                                                            <li class="mb-1">• <?php echo htmlspecialchars($descriptor['descriptor']); ?></li>
                                                        <?php endforeach; ?>
                                                    </ul>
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
                <div class="alert alert-info">
                    No hay indicadores registrados
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Agregar este script para inicializar los tooltips -->
<script>
document.addEventListener('DOMContentLoaded', function() {
    var tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'));
    var tooltipList = tooltipTriggerList.map(function(tooltipTriggerEl) {
        return new bootstrap.Tooltip(tooltipTriggerEl);
    });
});
</script>

<style>
.table td, .table th {
    vertical-align: middle;
}
.table tr:hover {
    background-color: #f8f9fa;
}
.btn-link {
    color: #333;
    text-decoration: none;
}
.btn-link:hover {
    color: #000;
}
.collapse {
    border-top: 1px solid #dee2e6;
}
.bg-light {
    background-color: #f8f9fa !important;
}
</style>

<script>
function editarIndicador(indicador) {
    // Cambiar el título de la sección
    document.querySelector('.card-header h5').textContent = 'Editar Indicador';
    document.querySelector('.card-header .d-block').textContent = 'Modifica los datos del indicador seleccionado';
    
    // Rellenar el formulario con los datos del indicador
    document.getElementById('descripcion').value = indicador.descripcion;
    document.getElementById('norma').value = indicador.norma;
    
    // Limpiar y agregar los descriptores existentes
    const container = document.getElementById('descriptorsContainer');
    container.innerHTML = '';
    
    indicador.descriptores.forEach(desc => {
        const descriptorGroup = document.createElement('div');
        descriptorGroup.className = 'input-group mb-2';
        descriptorGroup.innerHTML = `
            <input type="text" class="form-control descriptor-input" 
                   name="descriptors[]" value="${desc.descriptor}" required>
            <button type="button" class="btn btn-danger remove-descriptor">Eliminar</button>
        `;
        container.appendChild(descriptorGroup);
    });

    // Agregar campo oculto para el ID
    let idInput = document.getElementById('indicador_id');
    if (!idInput) {
        idInput = document.createElement('input');
        idInput.type = 'hidden';
        idInput.id = 'indicador_id';
        idInput.name = 'indicador_id';
        document.getElementById('form_indicador').appendChild(idInput);
    }
    idInput.value = indicador.id;

    // Hacer scroll al formulario
    document.querySelector('.card-header').scrollIntoView({ behavior: 'smooth' });
}

function eliminarIndicador(id) {
    if (confirm('¿Estás seguro de que deseas eliminar este indicador? Esta acción no se puede deshacer.')) {
        fetch(`../app/controllers/IndicatorController.php?action=delete&id=${id}`, {
            method: 'DELETE'
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                alert('Indicador eliminado con éxito');
                location.reload();
            } else {
                alert('Error al eliminar el indicador');
            }
        })
        .catch(error => {
            console.error('Error:', error);
            alert('Error al eliminar el indicador');
        });
    }
}
</script>

    <script>
    document.addEventListener("DOMContentLoaded", function() {
        const addDescriptorBtn = document.getElementById('addDescriptorBtn');
        if (addDescriptorBtn) {
            addDescriptorBtn.addEventListener('click', () => {
                const container = document.getElementById('descriptorsContainer');
                const descriptorGroup = document.createElement('div');
                descriptorGroup.className = 'input-group mb-2';
                descriptorGroup.innerHTML = ` 
                    <input type="text" class="form-control descriptor-input" name="descriptors[]" placeholder="Escribe un descriptor" required> 
                    <button type="button" class="btn btn-danger remove-descriptor">Eliminar</button>
                `;
                container.appendChild(descriptorGroup);
            });
        }

        // Eliminar descriptores
        const descriptorsContainer = document.getElementById('descriptorsContainer');
        if (descriptorsContainer) {
            descriptorsContainer.addEventListener('click', (event) => {
                if (event.target.classList.contains('remove-descriptor')) {
                    event.target.parentElement.remove();
                }
            });
        }

        // Manejo del envío del formulario
        const formIndicador = document.getElementById('form_indicador');
        const cancelarIndicador = document.getElementById('cancelarIndicador');

        // Función para limpiar el formulario
        function limpiarFormulario() {
            // Restaurar el título original
            document.querySelector('.card-header h5').textContent = 'Nuevo Indicador';
            document.querySelector('.card-header .d-block').textContent = 'Crea un indicador con su norma y descriptores asociados';
            
            formIndicador.reset();
            const container = document.getElementById('descriptorsContainer');
            container.innerHTML = `
                <div class="input-group mb-2">
                    <input type="text" class="form-control descriptor-input" name="descriptors[]" placeholder="Escribe un descriptor" required>
                    <button type="button" class="btn btn-danger remove-descriptor">Eliminar</button>
                </div>
            `;
            const idInput = document.getElementById('indicador_id');
            if (idInput) {
                idInput.remove();
            }
        }

        // Evento para el botón Cancelar
        if (cancelarIndicador) {
            cancelarIndicador.addEventListener('click', limpiarFormulario);
        }

        // Manejo del envío del formulario
        if (formIndicador) {
            formIndicador.addEventListener('submit', async (event) => {
                event.preventDefault();
    
                const descripcion = document.getElementById('descripcion').value;
                const norma = document.getElementById('norma').value;
                const descriptorInputs = document.querySelectorAll('.descriptor-input');
                const descriptors = Array.from(descriptorInputs).map(input => input.value.trim()).filter(value => value !== "");
    
                if (!descripcion || !norma || descriptors.length === 0) {
                    alert('Todos los campos son obligatorios.');
                    return;
                }
    
                const formData = new FormData(formIndicador);
    
                try {
                    const response = await fetch('../app/controllers/IndicatorController.php', {
                        method: 'POST',
                        body: formData
                    });
    
                    const responseText = await response.text();
                    let result;
                    
                    try {
                        result = JSON.parse(responseText);
                    } catch (e) {
                        console.error('Respuesta del servidor:', responseText);
                        throw new Error('Respuesta del servidor no válida');
                    }
    
                    if (result.success) {
                        alert('Indicador guardado con éxito.');
                        limpiarFormulario();
                        location.reload();
                    } else {
                        throw new Error(result.error || 'Error desconocido al guardar');
                    }
                } catch (error) {
                    console.error('Error completo:', error);
                    alert('Error al guardar el indicador: ' + error.message);
                }
            });
        }
    });
    </script>

    <!--Eliminar el boton de Tema Pro-->
    <script>document.addEventListener("DOMContentLoaded", function() {
    const fixedButton = document.querySelector(".fixed-button");
    if (fixedButton) {
        fixedButton.remove();
    }
});
</script>

<?php include 'includes/footer.php'; ?>
