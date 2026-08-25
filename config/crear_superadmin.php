<?php
require_once '../config/database.php'; // Asegúrate de que la ruta sea correcta

// Datos del nuevo superadministrador
$username = 'juancarlosfelipe';
$email = 'jcfigueroa.coloma@gmail.com'; // Asegúrate de usar un correo válido
$password = '%Soyunhacker1987%'; // La contraseña que deseas asignar
$id_rol = 1; // ID del rol de superadministrador

$hash = password_hash($password, PASSWORD_DEFAULT); // Cifra la contraseña

// Inserta el nuevo usuario en la base de datos
$query = $db->prepare("INSERT INTO usuarios (username, email, password, id_rol) VALUES (:username, :email, :password, :id_rol)");
$query->bindValue(':username', $username, PDO::PARAM_STR);
$query->bindValue(':email', $email, PDO::PARAM_STR);
$query->bindValue(':password', $hash, PDO::PARAM_STR);
$query->bindValue(':id_rol', $id_rol, PDO::PARAM_INT);

try {
    $query->execute();
    echo "Superadministrador 'juancarlos' creado correctamente.";
} catch (PDOException $e) {
    echo "Error al crear el superadministrador: " . $e->getMessage();
}
?>
