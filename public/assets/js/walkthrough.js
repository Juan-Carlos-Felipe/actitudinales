// Sistema de Walkthrough Moderno y Dinámico
class DashboardWalkthrough {
    constructor() {
        this.currentStep = 0;
        this.isActive = false;
        this.overlay = null;
        this.spotlight = null;
        this.tooltip = null;
        this.tourButton = null;
        
        // Configuración de los 11 pasos del walkthrough
        this.steps = [
            {
                target: '.col-lg-7 .row',
                title: ' Estadísticas Generales',
                content: 'Aquí puedes ver un <span class="walkthrough-highlight">resumen completo</span> de tu sistema educativo: total de estudiantes registrados, cuántos han sido evaluados y cuántos están pendientes, así como el número de profesores, cursos y asignaturas disponibles.',
                position: 'bottom',
                icon: '📊'
            },
            {
                target: '.col-sm-6:first-child .card.support-bar',
                title: ' Gestión de Estudiantes',
                content: 'Esta tarjeta muestra el <span class="walkthrough-highlight">total de estudiantes</span> registrados en el sistema, divididos entre evaluados y pendientes de evaluación para el período actual.',
                position: 'bottom',
                icon: '👥'
            },
            {
                target: '.col-sm-6:last-child .card.support-bar',
                title: ' Gestión Académica',
                content: 'Aquí se presenta el <span class="walkthrough-highlight">total de profesores</span> registrados, junto con la cantidad de cursos y asignaturas disponibles en el sistema.',
                position: 'bottom',
                icon: '👨‍🏫'
            },
            {
                target: '.col-lg-5 .row .col-sm-6:nth-child(1)',
                title: ' Rendimiento Bajo',
                content: 'Estudiantes con <span class="walkthrough-highlight">calificaciones entre 0.0 - 3.9</span>. Estos alumnos requieren atención especial y apoyo adicional para mejorar su rendimiento académico.',
                position: 'left',
                icon: '🔴'
            },
            {
                target: '.col-lg-5 .row .col-sm-6:nth-child(2)',
                title: ' Rendimiento Regular',
                content: 'Estudiantes con <span class="walkthrough-highlight">calificaciones entre 4.0 - 4.9</span>. Están en un nivel aceptable pero pueden mejorar con el apoyo adecuado.',
                position: 'left',
                icon: '🟡'
            },
            {
                target: '.col-lg-5 .row .col-sm-6:nth-child(3)',
                title: ' Rendimiento Medio',
                content: 'Estudiantes con <span class="walkthrough-highlight">calificaciones entre 5.0 - 5.9</span>. Demuestran un buen nivel de comprensión y desarrollo de competencias.',
                position: 'left',
                icon: '🔵'
            },
            {
                target: '.col-lg-5 .row .col-sm-6:nth-child(4)',
                title: ' Rendimiento Destacado',
                content: 'Estudiantes con <span class="walkthrough-highlight">calificaciones entre 6.0 - 7.0</span>. Excelente desempeño académico y desarrollo sobresaliente de competencias.',
                position: 'left',
                icon: '🟢'
            },
            {
                target: '.col-xl-6:first-child .card.table-card',
                title: ' Listado de Profesores',
                content: 'Visualiza todos los <span class="walkthrough-highlight">profesores registrados</span> con su estado de evaluaciones: <strong>Pendiente</strong> (sin evaluaciones), <strong>En proceso</strong> (evaluaciones parciales), o <strong>Completado</strong> (todas las evaluaciones finalizadas). Incluye buscador para encontrar profesores específicos.',
                position: 'top',
                icon: '📋'
            },
            {
                target: '.col-xl-6:last-child .card.latest-update-card',
                title: ' Listado de Estudiantes',
                content: 'Muestra todos los <span class="walkthrough-highlight">estudiantes del sistema</span> con su curso, promedio actual y nivel de rendimiento. Utiliza el buscador para encontrar estudiantes específicos por nombre o apellido.',
                position: 'top',
                icon: '🎓'
            },
            {
                target: 'a[href="tbl_notas.php"]',
                title: ' Ingresar Notas',
                content: 'Accede al módulo de <span class="walkthrough-highlight">evaluación de estudiantes</span>. Aquí puedes evaluar cursos y asignaturas asignadas. Mejoras incluyen: nombre del estudiante siempre visible y navegación entre estudiantes sin cerrar el modal.',
                position: 'right',
                icon: '✏️'
            },
            {
                target: 'a[href="informes.php"]',
                title: ' Informes Detallados',
                content: 'Genera <span class="walkthrough-highlight">informes completos</span> de cada estudiante. Visualiza el detalle de evaluaciones por mes y genera reportes imprimibles con el historial académico completo.',
                position: 'right',
                icon: '📊'
            },
            {
                target: '#nav-user-link, .dropdown-toggle[data-target="#nav-user-link"]',
                title: ' Perfil de Usuario',
                content: 'Accede a tu <span class="walkthrough-highlight">perfil personal</span> donde puedes cambiar tu imagen de usuario con herramientas de ajuste y recorte antes de guardar. También puedes modificar tu información personal.',
                position: 'bottom',
                icon: '👤'
            }
        ];
        
        // Llamar a init() automáticamente
        this.init();
    }
    
    init() {
        // Solo crear elementos si no existen
        if (!this.overlay) {
            this.createElements();
            this.bindEvents();
        }
        
        // Asegurar que el overlay esté oculto al inicializar
        this.hideAllElements();
        
        // Mostrar botón flotante solo si el usuario no lo ha presionado antes
        if (!localStorage.getItem('dashboard_walkthrough_floatingbutton_used')) {
            this.showTourButton();
        }
    }
    
    hideAllElements() {
        // Función para asegurar que todos los elementos estén ocultos
        if (this.overlay) {
            this.overlay.style.display = 'none';
            this.overlay.style.opacity = '0';
        }
        if (this.spotlight) {
            this.spotlight.style.display = 'none';
            this.spotlight.style.opacity = '0';
        }
        if (this.tooltip) {
            this.tooltip.classList.remove('show');
            this.tooltip.style.display = 'none';
            this.tooltip.style.opacity = '0';
        }
    }
    
    showTourButton() {
        // Crear botón atractivo flotante
        this.tourButton = document.createElement('div');
        this.tourButton.className = 'tour-start-button';
        this.tourButton.innerHTML = `
            <div class="tour-button-content">
                <div class="tour-icon">🚀</div>
                <div class="tour-text">
                    <strong>¡Nuevo!</strong><br>
                    <span>Descubre las actualizaciones</span>
                </div>
                <div class="tour-arrow">▶</div>
            </div>
            <div class="tour-pulse"></div>
        `;
        
        this.tourButton.addEventListener('click', () => {
            // Marcar que el botón flotante fue usado
            localStorage.setItem('dashboard_walkthrough_floatingbutton_used', 'true');
            this.hideTourButton();
            // Asegurar que los elementos estén creados antes de iniciar
            if (!this.overlay || !this.spotlight || !this.tooltip) {
                this.createElements();
                this.bindEvents();
            }
            this.start();
        });
        
        document.body.appendChild(this.tourButton);
        
        // Mostrar overlay con el botón flotante
        if (this.overlay) {
            this.overlay.style.display = 'block';
            this.overlay.style.opacity = '0.8';
        }
        
        // Auto-ocultar después de 10 segundos si no se hace clic
        setTimeout(() => {
            if (this.tourButton && this.tourButton.parentNode) {
                this.hideTourButton();
            }
        }, 10000);
    }
    
    hideTourButton() {
        if (this.tourButton && this.tourButton.parentNode) {
            this.tourButton.style.animation = 'slideOutRight 0.5s ease-in';
            setTimeout(() => {
                if (this.tourButton && this.tourButton.parentNode) {
                    document.body.removeChild(this.tourButton);
                }
                // IMPORTANTE: Ocultar overlay cuando el botón desaparece
                this.hideAllElements();
            }, 500);
        } else {
            // Si no hay botón, asegurar que el overlay esté oculto
            this.hideAllElements();
        }
    }
    
    createElements() {
        // Solo crear si no existen
        if (!this.overlay) {
            // Crear overlay
            this.overlay = document.createElement('div');
            this.overlay.className = 'walkthrough-overlay';
            this.overlay.style.display = 'none'; // Inicialmente oculto
            document.body.appendChild(this.overlay);
        }
        
        if (!this.spotlight) {
            // Crear spotlight
            this.spotlight = document.createElement('div');
            this.spotlight.className = 'walkthrough-spotlight';
            this.spotlight.style.display = 'none'; // Inicialmente oculto
            document.body.appendChild(this.spotlight);
        }
        
        if (!this.tooltip) {
            // Crear tooltip
            this.tooltip = document.createElement('div');
            this.tooltip.className = 'walkthrough-tooltip';
            this.tooltip.style.display = 'none'; // Inicialmente oculto
            document.body.appendChild(this.tooltip);
        }
    }
    
    bindEvents() {
        // Cerrar con ESC
        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape' && this.isActive) {
                this.end();
            }
        });
        
        // MODIFICADO: No cerrar al hacer clic en overlay cuando el tour está activo
        this.overlay.addEventListener('click', (e) => {
            if (e.target === this.overlay) {
                // Solo ocultar el botón flotante si está visible y el tour no está activo
                if (this.tourButton && this.tourButton.parentNode && !this.isActive) {
                    // No hacer nada - el botón flotante ya no se oculta al hacer clic en la pantalla
                }
                // No hacer nada si el tour está activo
            }
        });
    }
    
    start() {
        // Verificar que los elementos existan antes de iniciar
        if (!this.overlay || !this.spotlight || !this.tooltip) {
            this.createElements();
            this.bindEvents();
        }
        
        this.isActive = true;
        this.currentStep = 0;
        this.overlay.style.display = 'block';
        this.overlay.style.opacity = '0'; // Opacidad clara para el tour guiado
        this.showStep(0);
    }
    
    showStep(stepIndex) {
        if (stepIndex >= this.steps.length) {
            this.end();
            return;
        }
        
        const step = this.steps[stepIndex];
        const target = document.querySelector(step.target);
        
        if (!target) {
            console.warn(`Target not found for step ${stepIndex}: ${step.target}`);
            this.nextStep();
            return;
        }
        
        // Scroll al elemento si es necesario
        target.scrollIntoView({ 
            behavior: 'smooth', 
            block: 'center',
            inline: 'center'
        });
        
        setTimeout(() => {
            this.positionSpotlight(target);
            this.showTooltip(step, target);
        }, 500);
    }
    
    positionSpotlight(target) {
        const rect = target.getBoundingClientRect();
        const padding = 10;
        
        // IMPORTANTE: Mostrar el spotlight
        this.spotlight.style.display = 'block';
        this.spotlight.style.opacity = '1';
        
        this.spotlight.style.left = (rect.left - padding) + 'px';
        this.spotlight.style.top = (rect.top - padding) + 'px';
        this.spotlight.style.width = (rect.width + padding * 2) + 'px';
        this.spotlight.style.height = (rect.height + padding * 2) + 'px';
    }

    showTooltip(step, target) {
        const rect = target.getBoundingClientRect();
        
        // IMPORTANTE: Mostrar el tooltip
        this.tooltip.style.display = 'block';
        this.tooltip.style.opacity = '1';
        
        // Calcular el progreso
        const progressPercentage = ((this.currentStep + 1) / this.steps.length) * 100;
        
        this.tooltip.innerHTML = `
            <div class="walkthrough-header">
                <div class="walkthrough-icon">${step.icon}</div>
                <h3 class="walkthrough-title">${step.title}</h3>
                <div class="walkthrough-step-counter">${this.currentStep + 1}/${this.steps.length}</div>
            </div>
            <div class="walkthrough-content">${step.content}</div>
            <div class="walkthrough-controls">
                <div class="walkthrough-progress">
                    <div class="walkthrough-progress-bar">
                        <div class="walkthrough-progress-fill" style="width: ${progressPercentage}%"></div>
                    </div>
                </div>
                <div style="display: flex; justify-content: space-between; align-items: center; width: 100%;">
                    <button class="walkthrough-btn walkthrough-btn-skip" onclick="window.walkthroughInstance.skipTour()">Saltar tour</button>
                    <div style="display: flex; gap: 10px;">
                        ${this.currentStep > 0 ? 
                            '<button class="walkthrough-btn walkthrough-btn-secondary" onclick="window.walkthroughInstance.prevStep()"><i class="feather icon-arrow-left"></i> Anterior</button>' : 
                            ''
                        }
                        <button class="walkthrough-btn walkthrough-btn-primary" onclick="window.walkthroughInstance.nextStep()">
                            ${this.currentStep === this.steps.length - 1 ? 'Finalizar' : 'Siguiente'} 
                            <i class="feather icon-arrow-right"></i>
                        </button>
                    </div>
                </div>
            </div>
        `;
        
        // Posicionar tooltip
        this.positionTooltip(step.position, rect);
        
        // Mostrar tooltip con animación
        setTimeout(() => {
            this.tooltip.classList.add('show');
        }, 100);
    }

    // Agregar método skipTour() a la clase DashboardWalkthrough
    skipTour() {
        // Marcar que el tour fue saltado y que el botón flotante no debe aparecer más
        localStorage.setItem('dashboard_walkthrough_completed', 'true');
        localStorage.setItem('dashboard_walkthrough_floatingbutton_used', 'true');
        localStorage.setItem('dashboard_walkthrough_skipped', 'true');
        localStorage.setItem('dashboard_walkthrough_date', new Date().toISOString());
        
        // Finalizar el tour
        this.end();
    }

    // También necesitamos corregir la función hideAllElements para asegurar que oculte correctamente
    hideAllElements() {
        // Función para asegurar que todos los elementos estén ocultos
        if (this.overlay) {
            this.overlay.style.display = 'none';
            this.overlay.style.opacity = '0';
        }
        if (this.spotlight) {
            this.spotlight.style.display = 'none';
            this.spotlight.style.opacity = '0';
        }
        if (this.tooltip) {
            this.tooltip.classList.remove('show');
            this.tooltip.style.display = 'none';
        }
    }
    
    positionTooltip(position, targetRect) {
        const tooltipRect = this.tooltip.getBoundingClientRect();
        const margin = 20;
        
        // Remover clases de posición anteriores
        this.tooltip.classList.remove('top', 'bottom', 'left', 'right');
        this.tooltip.classList.add(position);
        
        let left, top;
        
        switch (position) {
            case 'top':
                left = targetRect.left + (targetRect.width / 2) - (tooltipRect.width / 2);
                top = targetRect.top - tooltipRect.height - margin;
                break;
            case 'bottom':
                left = targetRect.left + (targetRect.width / 2) - (tooltipRect.width / 2);
                top = targetRect.bottom + margin;
                break;
            case 'left':
                left = targetRect.left - tooltipRect.width - margin;
                top = targetRect.top + (targetRect.height / 2) - (tooltipRect.height / 2);
                break;
            case 'right':
                left = targetRect.right + margin;
                top = targetRect.top + (targetRect.height / 2) - (tooltipRect.height / 2);
                break;
        }
        
        // Ajustar si se sale de la pantalla
        const windowWidth = window.innerWidth;
        const windowHeight = window.innerHeight;
        
        if (left < 10) left = 10;
        if (left + tooltipRect.width > windowWidth - 10) left = windowWidth - tooltipRect.width - 10;
        if (top < 10) top = 10;
        if (top + tooltipRect.height > windowHeight - 10) top = windowHeight - tooltipRect.height - 10;
        
        this.tooltip.style.left = left + 'px';
        this.tooltip.style.top = top + 'px';
    }
    
    nextStep() {
        this.tooltip.classList.remove('show');
        
        setTimeout(() => {
            this.currentStep++;
            if (this.currentStep >= this.steps.length) {
                this.end();
            } else {
                this.showStep(this.currentStep);
            }
        }, 200);
    }
    
    prevStep() {
        if (this.currentStep > 0) {
            this.tooltip.classList.remove('show');
            
            setTimeout(() => {
                this.currentStep--;
                this.showStep(this.currentStep);
            }, 200);
        }
    }
    
    // En el método end(), agregar la marca del botón flotante
    end() {
        this.isActive = false;
        
        // Asegurar que todos los elementos se oculten correctamente
        if (this.overlay) {
            this.overlay.style.display = 'none';
            this.overlay.style.opacity = '0';
        }
        
        if (this.spotlight) {
            this.spotlight.style.display = 'none';
            this.spotlight.style.opacity = '0';
        }
        
        if (this.tooltip) {
            this.tooltip.classList.remove('show');
            this.tooltip.style.display = 'none';
        }
        
        // Limpiar cualquier estilo residual del body
        document.body.style.overflow = '';
        
        // Marcar como completado Y que el botón flotante no debe aparecer más
        localStorage.setItem('dashboard_walkthrough_completed', 'true');
        localStorage.setItem('dashboard_walkthrough_floatingbutton_used', 'true');
        localStorage.setItem('dashboard_walkthrough_date', new Date().toISOString());
        
        // Mostrar mensaje de finalización
        this.showCompletionMessage();
    }
    
    showCompletionMessage() {
        // Crear notificación de finalización
        const notification = document.createElement('div');
        notification.style.cssText = `
            position: fixed;
            top: 20px;
            right: 20px;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 20px;
            border-radius: 12px;
            box-shadow: 0 10px 30px rgba(0,0,0,0.3);
            z-index: 10003;
            max-width: 350px;
            animation: slideInRight 0.5s ease-out;
        `;
        
        notification.innerHTML = `
            <div style="display: flex; align-items: center; margin-bottom: 10px;">
                <div style="width: 30px; height: 30px; background: rgba(255,255,255,0.2); border-radius: 50%; display: flex; align-items: center; justify-content: center; margin-right: 10px;">
                    ✅
                </div>
                <strong>¡Tour Completado!</strong>
            </div>
            <p style="margin: 0; font-size: 14px; line-height: 1.4;">
                Has completado el recorrido por el dashboard. Puedes volver a verlo en cualquier momento usando el botón de ayuda en la navegación.
            </p>
        `;
        
        document.body.appendChild(notification);
        
        // Remover notificación después de 5 segundos
        setTimeout(() => {
            notification.style.animation = 'slideOutRight 0.5s ease-in';
            setTimeout(() => {
                document.body.removeChild(notification);
            }, 500);
        }, 5000);
    }
    
    // Método para reiniciar el walkthrough
    restart() {
        localStorage.removeItem('dashboard_walkthrough_completed');
        this.start();
    }
}

// Función global para iniciar el walkthrough
function startWalkthrough() {
    window.walkthroughInstance.hideTourButton();
    window.walkthroughInstance.hideAllElements();
    window.walkthroughInstance.start();
}

// Inicializar cuando el DOM esté listo
document.addEventListener('DOMContentLoaded', function() {
    // Solo inicializar en dashboard.php
    if (window.location.pathname.includes('dashboard.php') || window.location.pathname.endsWith('/dashboard.php')) {
        window.walkthroughInstance = new DashboardWalkthrough();
        
        // Verificar parámetros URL para inicio automático
        const urlParams = new URLSearchParams(window.location.search);
        if (urlParams.get('tour') === 'start') {
            setTimeout(() => {
                if (window.walkthroughInstance) {
                    window.walkthroughInstance.restart();
                }
            }, 1000);
        }
    }
});

// Agregar estilos de animación adicionales
const additionalStyles = document.createElement('style');
additionalStyles.textContent = `
    @keyframes slideInRight {
        from {
            transform: translateX(100%);
            opacity: 0;
        }
        to {
            transform: translateX(0);
            opacity: 1;
        }
    }
    
    @keyframes slideOutRight {
        from {
            transform: translateX(0);
            opacity: 1;
        }
        to {
            transform: translateX(100%);
            opacity: 0;
        }
    }
`;
document.head.appendChild(additionalStyles);


// Función para verificar si el tour debe ser reseteado
function verificarResetTour() {
    return fetch('obtener_fecha_reset_tour.php')
        .then(response => response.json())
        .then(data => {
            const fechaReset = data.reset_date;
            const fechaUsuario = localStorage.getItem('dashboard_walkthrough_date');
            
            // Si hay una fecha de reset más reciente que la del usuario, limpiar datos
            if (fechaReset && (!fechaUsuario || new Date(fechaReset) > new Date(fechaUsuario))) {
                localStorage.removeItem('dashboard_walkthrough_floatingbutton_used');
                localStorage.removeItem('dashboard_walkthrough_completed');
                localStorage.removeItem('dashboard_walkthrough_skipped');
                localStorage.removeItem('dashboard_walkthrough_date');
                return true; // Tour fue reseteado
            }
            return false; // No se reseteó
        })
        .catch(error => {
            console.log('Error verificando reset del tour:', error);
            return false;
        });
}

// Modificar la función que verifica si mostrar el botón flotante
// Busca donde se verifica 'dashboard_walkthrough_floatingbutton_used' y añade antes:
verificarResetTour().then(reseteado => {
    // Aquí va el código existente para mostrar/ocultar el botón flotante
});