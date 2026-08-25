<?php
// app/models/Usuario.php
namespace App\Models;

class Usuario
{
    public static function findByUsernameAndPassword($username, $password)
    {
        require_once __DIR__ . '/../../config/database.php';

        $pdo = getDatabaseConnection();

        $stmt = $pdo->prepare("SELECT id_usuario, username, id_rol FROM usuarios WHERE username = :username AND password = SHA2(:password, 256)");
        $stmt->execute([
            ':username' => $username,
            ':password' => $password,
        ]);

        $row = $stmt->fetch(\PDO::FETCH_ASSOC);
        return $row ?: false;
    }
}
?>
