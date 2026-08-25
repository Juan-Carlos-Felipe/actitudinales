<div class="sidebar" id="sidebar">
    <div class="sidebar-inner slimscroll">
        <div id="sidebar-menu" class="sidebar-menu">
            <ul>
                <li class="menu-title">
                    <span>Main</span>
                </li>
                <li class="<?php echo $pagina == 'dashboard' ? 'active' : ''; ?>">
                    <a href="dashboard.php"><i class="feather-grid"></i> <span>Dashboard</span></a>
                </li>
                <li class="submenu <?php echo in_array($pagina, ['crear_estudiante', 'lista_estudiantes']) ? 'active' : ''; ?>">
                    <a href="#"><i class="fas fa-graduation-cap"></i> <span> Estudiantes</span> <span class="menu-arrow"></span></a>
                    <ul>
                        <li><a class="<?php echo $pagina == 'lista_estudiantes' ? 'active' : ''; ?>" href="lista_estudiantes.php">Lista de Estudiantes</a></li>
                        <li><a class="<?php echo $pagina == 'crear_estudiante' ? 'active' : ''; ?>" href="crear_estudiante.php">Agregar Estudiante</a></li>
                    </ul>
                </li>
                <li class="<?php echo $pagina == 'tbl_notas' ? 'active' : ''; ?>">
                    <a href="tbl_notas.php"><i class="fas fa-book"></i> <span>Evaluación de Notas</span></a>
                </li>
                <!-- Agrega aquí más elementos del menú según necesites -->
            </ul>
        </div>
    </div>
</div> 