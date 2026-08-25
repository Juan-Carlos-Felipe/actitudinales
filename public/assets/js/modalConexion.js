// ... existing code ...
(function() {
    // Crear el modal y estilos
    const modal = document.createElement('div');
    modal.id = 'conexion-modal';
    modal.style.position = 'fixed';
    modal.style.top = '0';
    modal.style.left = '0';
    modal.style.width = '100vw';
    modal.style.height = '100vh';
    modal.style.display = 'none';
    modal.style.justifyContent = 'center';
    modal.style.alignItems = 'center';
    modal.style.background = 'rgba(0,0,0,0.4)';
    modal.style.zIndex = '9999';
    modal.innerHTML = `
      <div id="conexion-modal-content" style="background: #fff; border-radius: 16px; padding: 32px 24px; box-shadow: 0 8px 32px rgba(0,0,0,0.2); text-align: center; max-width: 320px;">
        <div id="conexion-modal-icon" style="font-size: 48px; margin-bottom: 16px;">🔌</div>
        <div id="conexion-modal-text" style="font-size: 20px; font-weight: 600;">Se perdió la conexión a internet</div>
      </div>
    `;
    document.body.appendChild(modal);

    function showModal(conectado) {
      modal.style.display = 'flex';
      const icon = document.getElementById('conexion-modal-icon');
      const text = document.getElementById('conexion-modal-text');
      if (conectado) {
        icon.textContent = '😊';
        text.textContent = '¡Vuelves a tener conexión a internet!';
        modal.style.background = 'rgba(0,255,0,0.15)';
        setTimeout(() => { modal.style.display = 'none'; }, 2500);
      } else {
        icon.textContent = '🔌';
        text.textContent = 'Se perdió la conexión a internet';
        modal.style.background = 'rgba(0,0,0,0.4)';
      }
    }

    window.addEventListener('offline', function() {
      showModal(false);
    });
    window.addEventListener('online', function() {
      showModal(true);
    });

    // Mostrar el modal si la página carga sin conexión
    if (!navigator.onLine) {
      showModal(false);
    }
})();
// ... existing code ...