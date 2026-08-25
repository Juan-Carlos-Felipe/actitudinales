(function () {
    const onReady = (fn) => {
        if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', fn);
        else fn();
    };

    const showAlert = (type, title, text) => {
        if (typeof Swal !== 'undefined' && typeof Swal.fire === 'function') {
            Swal.fire({ icon: type, title, text, confirmButtonText: 'OK' });
            return;
        }
        if (text) alert(text);
        else alert(title);
    };

    const fetchJson = async (url, options) => {
        const res = await fetch(url, { credentials: 'same-origin', ...options });
        const data = await res.json().catch(() => null);
        if (!res.ok) {
            const msg = data && data.message ? data.message : 'Error de servidor';
            throw new Error(msg);
        }
        return data;
    };

    onReady(() => {
        const modalEl = document.getElementById('modalEditarPerfil');
        const formEl = document.getElementById('formEditarPerfil');
        const btnGuardar = document.getElementById('btnGuardarPerfil');
        const inputImagen = document.getElementById('profileImage');
        const previewImage = document.getElementById('previewImage');

        let modalInstance = null;

        const ensureBackdrop = () => {
            let backdrop = document.querySelector('.modal-backdrop[data-perfil-backdrop="1"]');
            if (backdrop) return backdrop;
            backdrop = document.createElement('div');
            backdrop.className = 'modal-backdrop fade show';
            backdrop.setAttribute('data-perfil-backdrop', '1');
            document.body.appendChild(backdrop);
            return backdrop;
        };

        const removeBackdrop = () => {
            const backdrop = document.querySelector('.modal-backdrop[data-perfil-backdrop="1"]');
            if (backdrop) backdrop.remove();
        };

        const showModal = () => {
            if (!modalEl) {
                showAlert('error', 'Error', 'No se encontró el modal de perfil en esta página');
                return;
            }

            if (typeof window.bootstrap !== 'undefined' && window.bootstrap.Modal) {
                modalInstance = window.bootstrap.Modal.getOrCreateInstance(modalEl);
                modalInstance.show();
                return;
            }

            modalEl.classList.add('show');
            modalEl.style.display = 'block';
            modalEl.removeAttribute('aria-hidden');
            document.body.classList.add('modal-open');
            ensureBackdrop();
        };

        const hideModal = () => {
            if (!modalEl) return;

            if (modalInstance) {
                modalInstance.hide();
                return;
            }

            modalEl.classList.remove('show');
            modalEl.style.display = 'none';
            modalEl.setAttribute('aria-hidden', 'true');
            document.body.classList.remove('modal-open');
            removeBackdrop();
        };

        if (modalEl) {
            modalEl.addEventListener('click', (e) => {
                if (e.target === modalEl && !modalInstance) hideModal();
            });
        }

        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape' && modalEl && modalEl.classList.contains('show') && !modalInstance) hideModal();
        });

        window.abrirModalPerfil = async function () {
            const menu = document.getElementById('profileDropdownMenu');
            const toggle = document.getElementById('profileDropdownToggle');
            if (menu) {
                menu.classList.remove('show');
                menu.style.display = '';
            }
            if (toggle) toggle.setAttribute('aria-expanded', 'false');

            try {
                const data = await fetchJson('obtener_perfil.php');
                if (data && data.success) {
                    const nombres = document.getElementById('perfilNombres');
                    const apellidos = document.getElementById('perfilApellidos');
                    const email = document.getElementById('perfilEmail');
                    if (nombres) nombres.value = data.nombres || '';
                    if (apellidos) apellidos.value = data.apellidos || '';
                    if (email) email.value = data.email || '';
                    if (previewImage && data.imagen_url) previewImage.src = `${data.imagen_url}?v=${Date.now()}`;
                }
            } catch (e) {}

            showModal();
        };

        if (inputImagen && previewImage) {
            inputImagen.addEventListener('change', () => {
                const file = inputImagen.files && inputImagen.files[0];
                if (!file) return;
                const reader = new FileReader();
                reader.onload = (e) => {
                    previewImage.src = String(e.target && e.target.result ? e.target.result : previewImage.src);
                };
                reader.readAsDataURL(file);
            });
        }

        if (btnGuardar && formEl) {
            btnGuardar.addEventListener('click', async () => {
                const spinner = btnGuardar.querySelector('.spinner-border');
                btnGuardar.disabled = true;
                if (spinner) spinner.classList.remove('d-none');

                try {
                    const formData = new FormData(formEl);
                    const response = await fetchJson('actualizar_mi_perfil.php', { method: 'POST', body: formData });
                    if (!response || !response.success) {
                        const msg = response && response.message ? response.message : 'Error al guardar el perfil';
                        showAlert('error', 'Error', msg);
                        return;
                    }

                    const ts = Date.now();
                    if (response.imagen_url) {
                        document.querySelectorAll('.profile-avatar').forEach((img) => {
                            img.src = `${response.imagen_url}?v=${ts}`;
                        });
                    }
                    if (response.nombre_completo) {
                        document.querySelectorAll('.profile-name').forEach((el) => {
                            el.textContent = response.nombre_completo;
                        });
                    }

                    hideModal();
                    showAlert('success', 'Perfil actualizado', '');
                    if (inputImagen) inputImagen.value = '';
                } catch (e) {
                    showAlert('error', 'Error', e && e.message ? e.message : 'Error al guardar el perfil');
                } finally {
                    btnGuardar.disabled = false;
                    if (spinner) spinner.classList.add('d-none');
                }
            });
        }
    });
})();
