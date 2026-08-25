<?php
// app/controllers/AuthController.php
namespace App\Controllers;

use App\Models\Usuario;

class AuthController
{
    public function login()
    {
        if ($_SERVER["REQUEST_METHOD"] == "POST") {
            $username = $_POST['username'];
            $password = $_POST['password'];

            // Usar el modelo de usuario para comprobar las credenciales
            $user = Usuario::findByUsernameAndPassword($username, $password);

            if ($user) {
                session_start();
                $_SESSION['id_usuario'] = $user['id_usuario'];
                $_SESSION['username'] = $user['username'];
                $_SESSION['id_rol'] = $user['id_rol'];

                header("Location: /public/dashboard.php");
                exit();
            } else {
                echo "Credenciales incorrectas";
            }
        }
    }
}
?>
