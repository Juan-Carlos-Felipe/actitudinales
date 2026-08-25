document.addEventListener('DOMContentLoaded', function() {
    // Función para inicializar los modales
    function initializeModals() {
        const modals = document.querySelectorAll('.modal');
        modals.forEach(modal => {
            // Inicializar modal con Bootstrap 5
            const modalInstance = new bootstrap.Modal(modal);
            
            // Manejar botones de cierre
            const closeButtons = modal.querySelectorAll('[data-bs-dismiss="modal"]');
            closeButtons.forEach(button => {
                button.addEventListener('click', () => {
                    modalInstance.hide();
                });
            });

            // Manejar clic en el botón X (close)
            const closeX = modal.querySelector('.btn-close');
            if (closeX) {
                closeX.addEventListener('click', () => {
                    modalInstance.hide();
                });
            }
        });
    }

    // Inicializar modales existentes
    initializeModals();

    // Para modales creados dinámicamente
    const observer = new MutationObserver(function(mutations) {
        mutations.forEach(function(mutation) {
            if (mutation.addedNodes.length) {
                initializeModals();
            }
        });
    });

    // Observar cambios en el DOM
    observer.observe(document.body, {
        childList: true,
        subtree: true
    });
});