<?php
if (!isset($_SESSION['id_usuario'])) {
    exit('No autorizado');
}
$rolPerfil = (int)($_SESSION['id_rol'] ?? 0);
$perfilEsEstudiante = $rolPerfil === 4;
?>
<div class="modal fade" id="modalPerfil" tabindex="-1" aria-labelledby="modalPerfilLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="modalPerfilLabel"><?php echo $perfilEsEstudiante ? 'Foto de Perfil' : 'Actualizar Foto de Perfil'; ?></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="text-center mb-3">
                    <img class="img-radius"
                         src="<?php echo isset($_SESSION['imagen_perfil']) ? 'assets/images/user/' . $_SESSION['imagen_perfil'] : 'assets/images/user/user_1.png'; ?>"
                         alt="Imagen de Perfil"
                         style="width: 150px; height: 150px; object-fit: cover;">
                </div>
                <?php if (!$perfilEsEstudiante): ?>
                    <form id="formPerfil" enctype="multipart/form-data">
                        <div class="text-center mb-4">
                            <div class="position-relative d-inline-block">
                                <img id="previewImage" class="img-radius"
                                     src="<?php echo isset($_SESSION['imagen_perfil']) ? 'assets/images/user/' . $_SESSION['imagen_perfil'] : 'assets/images/user/user_1.png'; ?>"
                                     alt="Imagen de Perfil"
                                     style="width: 150px; height: 150px; object-fit: cover; cursor: pointer;"
                                     onclick="document.getElementById('profileImage').click()">
                                <div class="position-absolute bottom-0 end-0">
                                    <label for="profileImage" class="btn btn-sm btn-primary rounded-circle" style="cursor: pointer;">
                                        <i class="feather icon-camera"></i>
                                    </label>
                                </div>
                            </div>
                            <input type="file" id="profileImage" name="profile_image" accept="image/*" style="display: none">
                            <div class="mt-3">
                                <small class="text-muted">Haz clic en la imagen o en el ícono de cámara para seleccionar una nueva foto</small>
                            </div>
                        </div>
                    </form>
                <?php else: ?>
                    <div class="alert alert-light border mb-0">
                        <div class="fw-semibold">Protegido</div>
                        <div class="text-muted small">La foto de perfil no se puede modificar en cuentas de estudiante.</div>
                    </div>
                <?php endif; ?>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cerrar</button>
                <?php if (!$perfilEsEstudiante): ?>
                    <button type="button" class="btn btn-primary" id="btnGuardarPerfil">
                        <span class="spinner-border spinner-border-sm d-none" role="status" aria-hidden="true"></span>
                        Guardar Cambios
                    </button>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<script>
    (function () {
        var fileInput = document.getElementById('profileImage');
        var saveBtn = document.getElementById('btnGuardarPerfil');
        var preview = document.getElementById('previewImage');
        var form = document.getElementById('formPerfil');
        if (!fileInput || !saveBtn || !preview || !form) return;

        fileInput.addEventListener('change', function() {
            var file = this.files && this.files[0] ? this.files[0] : null;
            if (!file) return;
            var reader = new FileReader();
            reader.onload = function(e) {
                preview.src = e.target && e.target.result ? e.target.result : preview.src;
            };
            reader.readAsDataURL(file);
        });

        saveBtn.addEventListener('click', function() {
            if (!fileInput.files || !fileInput.files.length) {
                alert('Por favor seleccione una imagen');
                return;
            }

            var formData = new FormData(form);
            var spinner = this.querySelector('.spinner-border');
            this.disabled = true;
            if (spinner) spinner.classList.remove('d-none');

            fetch('includes/actualizar_imagen.php', {
                method: 'POST',
                body: formData
            })
            .then(function (response) { return response.json(); })
            .then(function (data) {
                if (data.success) {
                    document.querySelectorAll('.img-radius').forEach(function (img) {
                        img.src = data.imagen_url;
                    });
                    sessionStorage.setItem('imagen_perfil', data.imagen_nombre);
                    bootstrap.Modal.getInstance(document.getElementById('modalPerfil')).hide();
                    alert('Imagen actualizada correctamente');
                } else {
                    throw new Error(data.message || 'Error al actualizar la imagen');
                }
            })
            .catch(function (error) {
                console.error('Error:', error);
                alert(error.message);
            })
            .finally(function () {
                saveBtn.disabled = false;
                if (spinner) spinner.classList.add('d-none');
            });
        });
    })();
</script>
