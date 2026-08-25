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

require_once '../config/database.php';
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <title>Crear Indicador</title>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, user-scalable=0, minimal-ui">
    <meta http-equiv="X-UA-Compatible" content="IE=edge" />
    
    <!-- Favicon icon -->
    <link rel="icon" href="assets/images/favicon.ico" type="image/x-icon">
    <!-- fontawesome icon -->
    <link rel="stylesheet" href="assets/fonts/fontawesome/css/fontawesome-all.min.css">
    <!-- animation css -->
    <link rel="stylesheet" href="assets/plugins/animation/css/animate.min.css">
    <!-- vendor css -->
    <link rel="stylesheet" href="assets/css/style.css">
</head>

<body>
    <!-- [ Pre-loader ] start -->
    <div class="loader-bg">
        <div class="loader-track">
            <div class="loader-fill"></div>
        </div>
    </div>
    <!-- [ Pre-loader ] End -->

    <?php include 'includes/header.php'; ?>

    <!-- [ navigation menu ] start -->
    <?php include 'includes/navbar.php'; ?>
    <!-- [ navigation menu ] end -->

    <!-- [ Main Content ] start -->
    <section class="pcoded-main-container">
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

                                        <button type="submit" id="guardarIndicador" class="btn btn-primary">Guardar Indicador</button>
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

                const formData = new FormData();
                formData.append('descripcion', descripcion);
                formData.append('norma', norma);
                descriptors.forEach((descriptor) => {
                    formData.append('descriptors[]', descriptor);
                });

                try {
                    const response = await fetch('../app/controllers/IndicatorController.php', {
                        method: 'POST',
                        body: formData,
                    });

                    const contentType = response.headers.get('Content-Type');
                    let result;

                    if (contentType && contentType.includes('application/json')) {
                        result = await response.json();
                    } else {
                        const errorText = await response.text();
                        console.error('Error no esperado: ', errorText);
                        throw new Error('El servidor no devolvió JSON.');
                    }

                    if (response.ok) {
                        if (result.success) {
                            alert('Indicador guardado con éxito.');
                            formIndicador.reset();
                            document.getElementById('descriptorsContainer').innerHTML = `
                                <div class="input-group mb-2">
                                    <input type="text" class="form-control descriptor-input" name="descriptors[]" placeholder="Escribe un descriptor" required>
                                    <button type="button" class="btn btn-danger remove-descriptor">Eliminar</button>
                                </div>
                            `;
                        } else {
                            alert(`Error: ${result.error || "Ha ocurrido un error en el servidor."}`);
                        }
                    } else {
                        alert(`Error: ${result.error || "Hubo un problema con la solicitud."}`);
                    }
                } catch (error) {
                    console.error('Error al enviar el formulario:', error);
                    alert('Error al guardar el indicador. Por favor, inténtalo de nuevo.');
                }
            });
        }
    });
    </script>

    <div class="user-details">
        <div id="more-details" class="dropdown-toggle" data-toggle="collapse" data-target="#nav-user-link" aria-expanded="false">
            <?php echo $_SESSION['nombre']; ?> 
            <i class="fa fa-caret-down"></i>
        </div>
        <div class="collapse" id="nav-user-link">
            <a href="perfil.php" class="dropdown-item"><i class="fa fa-user"></i> Ver Perfil</a>
            <a href="configuracion.php" class="dropdown-item"><i class="fa fa-cog"></i> Configuración</a>
            <a href="logout.php" class="dropdown-item"><i class="fa fa-sign-out"></i> Cerrar sesión</a>
        </div>
    </div>

    <style>
    .user-details {
        position: relative;
    }

    #more-details {
        cursor: pointer;
        user-select: none;
    }

    #nav-user-link {
        position: absolute;
        top: 100%;
        right: 0;
        background: #fff;
        width: 180px;
        box-shadow: 0 2px 5px rgba(0,0,0,0.2);
        z-index: 1031; /* Mayor que el z-index por defecto de Bootstrap */
    }

    #nav-user-link.collapsing {
        transition: none; /* Evita la animación que podría causar problemas */
    }

    #nav-user-link.show {
        display: block !important;
    }

    .dropdown-item {
        display: block;
        padding: 8px 16px;
        text-decoration: none;
        color: #333;
        transition: background-color 0.2s;
    }

    .dropdown-item:hover {
        background-color: #f5f5f5;
        text-decoration: none;
    }
    </style>

    <script>
    $(document).ready(function() {
        $('#more-details').on('click', function(e) {
            e.preventDefault();
            e.stopPropagation();
            $('#nav-user-link').collapse('toggle');
        });

        $(document).on('click', function(e) {
            if (!$(e.target).closest('.user-details').length) {
                $('#nav-user-link').collapse('hide');
            }
        });
    });
    </script>

    <!-- Asegúrate de que estos scripts estén justo antes del cierre del body -->
    <script>
    document.addEventListener("DOMContentLoaded", function() {
        const fixedButton = document.querySelector(".fixed-button");
        if (fixedButton) {
            fixedButton.parentElement.removeChild(fixedButton);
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

    <script src="assets/js/jquery.min.js"></script>
<script src="assets/js/popper.min.js"></script>
<script src="assets/js/bootstrap.min.js"></script>   

</body>
</html>
