<?php
session_start();
$pagina = 'perfil';

if (!isset($_SESSION['user_id'])) {
    header("Location: index.php");
    exit;
}

require_once '../config/database.php';
$conexion = getDatabaseConnection();

include 'includes/header.php';
?>

<!-- CropperJS CSS -->
<link href="https://cdnjs.cloudflare.com/ajax/libs/cropperjs/1.5.12/cropper.min.css" rel="stylesheet">
<style>
    .image-container {
        max-height: 400px;
        margin-bottom: 20px;
    }
    #cropperImage {
        max-width: 100%;
        max-height: 400px;
    }
    .cropper-view-box,
    .cropper-face {
        border-radius: 50%;
    }
    .profile-image-container {
        position: relative;
        width: 150px;
        height: 150px;
        margin: 0 auto;
    }
    .profile-image-overlay {
        position: absolute;
        bottom: 0;
        right: 0;
        background-color: var(--bs-primary);
        color: white;
        width: 32px;
        height: 32px;
        border-radius: 50%;
        display: flex;
        align-items: center;
        justify-content: center;
        cursor: pointer;
        transition: all 0.2s;
    }
    .profile-image-overlay:hover {
        transform: scale(1.1);
    }
</style>

<?php 
if (isset($_SESSION['id_rol']) && $_SESSION['id_rol'] == 3) {
    include 'includes/navbar_profesor.php';
} else {
    include 'includes/navbar.php';
}
?>

<main class="admin-main">
    <div class="container-fluid">
        <!-- Breadcrumb -->
        <div class="page-header">
            <div class="page-block">
                <div class="row align-items-center">
                    <div class="col-md-12">
                        <div class="page-header-title">
                            <h5 class="mb-0">Mi Perfil</h5>
                        </div>
                        <ul class="breadcrumb">
                            <li class="breadcrumb-item"><a href="dashboard.php"><i class="bi bi-house"></i></a></li>
                            <li class="breadcrumb-item active" aria-current="page">Perfil</li>
                        </ul>
                    </div>
                </div>
            </div>
        </div>

        <div class="row justify-content-center">
            <div class="col-md-8 col-lg-6">
                <div class="card shadow-sm border-0">
                    <div class="card-header bg-white border-bottom-0">
                        <h5 class="mb-0 text-primary">Información de Perfil</h5>
                    </div>
                    <div class="card-body text-center">
                        <form id="formPerfil" enctype="multipart/form-data">
                            <div class="mb-4">
                                <div class="profile-image-container">
                                    <img id="previewImage" class="rounded-circle img-thumbnail" 
                                         src="<?php echo isset($_SESSION['imagen_perfil']) ? 'assets/images/user/' . $_SESSION['imagen_perfil'] : 'assets/images/user/user_1.png'; ?>" 
                                         alt="Imagen de Perfil" 
                                         style="width: 150px; height: 150px; object-fit: cover;">
                                    <label for="profileImage" class="profile-image-overlay shadow-sm">
                                        <i class="bi bi-camera-fill"></i>
                                    </label>
                                </div>
                                <input type="file" id="profileImage" name="profile_image" accept="image/*" class="d-none">
                                <div class="mt-2 text-muted small">Haga clic en el icono de cámara para cambiar la imagen</div>
                            </div>
                            
                            <div class="mb-3">
                                <label class="form-label fw-bold">Nombre de Usuario</label>
                                <p class="lead"><?php $u = (string)($_SESSION['username'] ?? 'Usuario'); if (function_exists('act_fix_mojibake')) { $u = act_fix_mojibake($u); } echo htmlspecialchars($u, ENT_QUOTES, 'UTF-8'); ?></p>
                            </div>
                            
                            <div class="mb-3">
                                <label class="form-label fw-bold">Rol</label>
                                <p class="badge bg-primary fs-6">
                                    <?php 
                                    if (isset($_SESSION['id_rol'])) {
                                        echo $_SESSION['id_rol'] == 1 ? 'Administrador' : ($_SESSION['id_rol'] == 3 ? 'Profesor' : 'Usuario');
                                    } else {
                                        echo 'Desconocido';
                                    }
                                    ?>
                                </p>
                            </div>

                            <hr>
                            
                            <div class="d-grid gap-2">
                                <a href="cambiar_password.php" class="btn btn-outline-primary">
                                    <i class="bi bi-key me-2"></i> Cambiar Contraseña
                                </a>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>
</main>

<!-- Modal Ajustar Imagen -->
<div class="modal fade" id="cropperModal" data-bs-backdrop="static" data-bs-keyboard="false" tabindex="-1" aria-labelledby="cropperModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="cropperModalLabel">Ajustar Imagen</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="image-container">
                    <img id="cropperImage" src="" alt="Imagen para recortar">
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                <button type="button" class="btn btn-primary" id="btnRecortar">Recortar y Guardar</button>
            </div>
        </div>
    </div>
</div>

<?php include 'includes/footer.php'; ?>

<!-- Scripts -->
<script src="https://cdnjs.cloudflare.com/ajax/libs/cropperjs/1.5.12/cropper.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function() {
    let cropper;
    const profileImageInput = document.getElementById('profileImage');
    const cropperModal = new bootstrap.Modal(document.getElementById('cropperModal'));
    const cropperImage = document.getElementById('cropperImage');
    const previewImage = document.getElementById('previewImage');
    const btnRecortar = document.getElementById('btnRecortar');

    function iniciarCropper(image) {
        if (cropper) {
            cropper.destroy();
        }
        cropper = new Cropper(image, {
            aspectRatio: 1,
            viewMode: 1,
            dragMode: 'move',
            cropBoxResizable: false,
            cropBoxMovable: false,
            minContainerWidth: 300,
            minContainerHeight: 300,
            responsive: true
        });
    }

    // Evento para cuando se selecciona una imagen
    document.getElementById('profileImage').addEventListener('change', function(e) {
        const file = this.files[0];
        if (file) {
            const reader = new FileReader();
            reader.onload = function(e) {
                const cropperImage = document.getElementById('cropperImage');
                cropperImage.src = e.target.result;
                const cropperModal = new bootstrap.Modal(document.getElementById('cropperModal'));
                cropperModal.show();
                setTimeout(() => {
                    iniciarCropper(cropperImage);
                }, 100);
            };
            reader.readAsDataURL(file);
        }
    });

    // Evento para el botón de recortar
    document.getElementById('btnRecortar').addEventListener('click', function() {
        if (cropper) {
            const canvas = cropper.getCroppedCanvas({
                width: 300,
                height: 300
            });
            
            canvas.toBlob(function(blob) {
                const formData = new FormData();
                formData.append('profile_image', blob, 'profile.jpg');
                
                fetch('actualizar_imagen.php', {
                    method: 'POST',
                    body: formData
                })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        const timestamp = new Date().getTime();
                        // Actualizar imágenes en header y navbar
                        document.querySelectorAll('.img-radius.profile-image').forEach(img => {
                            img.src = data.imagen_url + '?v=' + timestamp;
                        });

                        // Activar el reload del card de Listado de Profesores
                        const reloadButton = document.querySelector('.table-card .reload-card');
                        if (reloadButton) {
                            reloadButton.click();
                        }

                        // Forzar recarga de las imágenes en el listado
                        document.querySelectorAll('.table-responsive img').forEach(img => {
                            const currentSrc = img.src;
                            img.src = currentSrc + (currentSrc.includes('?') ? '&' : '?') + 'v=' + timestamp;
                        });
                    } else {
                        throw new Error(data.message || 'Error al actualizar la imagen');
                    }
                })
                .catch(error => {
                    console.error('Error:', error);
                    alert(error.message);
                });
            }, 'image/jpeg', 0.95);
        }
    });
});
</script>

<?php include 'includes/footer.php'; ?>
