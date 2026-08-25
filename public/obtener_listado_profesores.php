<?php
require_once 'includes/config.php';
require_once 'includes/funciones.php';

// Obtener listado de profesores
$query = "SELECT p.*, u.imagen_perfil 
          FROM profesores p 
          LEFT JOIN usuarios u ON p.id_usuario = u.id_usuario 
          ORDER BY p.apellidos, p.nombres";
$result = $conexion->query($query);

// Generar el HTML del listado
while ($profesor = $result->fetch_assoc()) {
    // Aquí va el mismo código HTML que usas en dashboard.php para mostrar cada profesor
    echo '<tr>';
    // ... resto del código HTML
    echo '</tr>';
}
?>