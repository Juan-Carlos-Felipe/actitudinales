<?php
// Incluir la conexión a la base de datos
require_once '../config/database.php';

// Consulta para obtener todas las contraseñas
$query = $db->prepare("SELECT id_usuario, password FROM usuarios");
$query->execute();

$usuarios = $query->fetchAll(PDO::FETCH_ASSOC);

foreach ($usuarios as $usuario) {
    // Cifra cada contraseña usando password_hash
    $new_password = password_hash($usuario['password'], PASSWORD_DEFAULT);
    
    // Actualiza la contraseña en la base de datos
    $update_query = $db->prepare("UPDATE usuarios SET password = :password WHERE id_usuario = :id_usuario");
    $update_query->bindValue(':password', $new_password, PDO::PARAM_STR);
    $update_query->bindValue(':id_usuario', $usuario['id_usuario'], PDO::PARAM_INT);
    $update_query->execute();
}

echo "Contraseñas actualizadas correctamente.";
?>
