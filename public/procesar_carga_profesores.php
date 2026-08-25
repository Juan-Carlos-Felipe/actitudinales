<?php
require_once '../config/database.php';
require_once 'lib/SimpleXLSX.php';

use Shuchkin\SimpleXLSX;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['archivo_excel'])) {
    try {
        $pdo = getDatabaseConnection();
        
        $archivo = $_FILES['archivo_excel']['tmp_name'];
        $nombre_archivo = $_FILES['archivo_excel']['name'];
        $extension = strtolower(pathinfo($nombre_archivo, PATHINFO_EXTENSION));
        
        if (!in_array($extension, ['xlsx', 'xls'])) {
            throw new Exception("El archivo debe ser Excel (.xlsx o .xls)");
        }
        
        if ($xlsx = SimpleXLSX::parse($archivo)) {
            $filas = $xlsx->rows();
            if (!is_array($filas) && $filas instanceof Traversable) {
                $filas = iterator_to_array($filas, false);
            }
            if (!empty($filas)) {
                array_shift($filas);
            }
            
            $errores = [];
            $insertados = 0;
            $existentes = 0;
            
            $pdo->beginTransaction();
            
            // Prepare statements outside loop
            $stmt_check = $pdo->prepare("SELECT id_usuario FROM usuarios WHERE email = ?");
            $stmt_user = $pdo->prepare("INSERT INTO usuarios (email, password, id_rol, imagen_perfil, username, cambio_password) VALUES (?, ?, ?, ?, ?, ?)");
            $stmt_prof = $pdo->prepare("INSERT INTO profesores (id_usuario, nombres, apellidos, rut, genero) VALUES (?, ?, ?, ?, ?)");
            
            foreach ($filas as $fila) {
                if (!is_array($fila) && $fila instanceof Traversable) {
                    $fila = iterator_to_array($fila, false);
                }
                if (count($fila) < 6 || empty($fila[0])) continue;
                
                $rut = trim($fila[0]);
                // Limpiar RUT para la contraseña
                $rut_limpio = preg_replace('/[^0-9kK]/', '', $rut);
                
                // Crear usuario con RUT limpio como contraseña
                $password = password_hash($rut_limpio, PASSWORD_DEFAULT);
                $nombres = trim($fila[1]);
                $apellidos = trim($fila[2]);
                $email = trim($fila[3]);
                $genero = trim($fila[4]);
                $tipo = strtolower(trim($fila[5]));
                
                // Determinar imagen según género
                $imagen_perfil = ($genero === 'Masculino') ? 'user_1.png' : 'user_2.png';
                
                // Verificar si el email ya existe
                $stmt_check->execute([$email]);
                
                if ($stmt_check->rowCount() > 0) {
                    $existentes++;
                    continue;
                }
                
                // Crear username basado en nombre y apellido
                $nombre_limpio = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $nombres));
                $apellido_limpio = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $apellidos));
                $username = $nombre_limpio . "." . $apellido_limpio;
                
                // Crear usuario
                $id_rol = ($tipo == 'admin') ? 2 : 3;
                $cambio_password = 1; // Forzar cambio de contraseña
                
                if (!$stmt_user->execute([$email, $password, $id_rol, $imagen_perfil, $username, $cambio_password])) {
                    throw new Exception("Error al crear usuario $email");
                }
                
                $id_usuario = $pdo->lastInsertId();
                
                // Crear profesor
                if (!$stmt_prof->execute([$id_usuario, $nombres, $apellidos, $rut, $genero])) {
                    throw new Exception("Error al crear profesor $rut");
                }
                
                $insertados++;
            }
            
            $pdo->commit();
            
            header('Content-Type: application/json');
            echo json_encode([
                'success' => true,
                'message' => "Carga masiva completada. Nuevos registros: $insertados, Existentes: $existentes",
                'total_filas' => count($filas)
            ]);
            
        } else {
            throw new Exception("Error al leer el archivo Excel: " . SimpleXLSX::parseError());
        }
        
    } catch (Exception $e) {
        if (isset($pdo) && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log("Error en carga masiva: " . $e->getMessage());
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => 'Error: ' . $e->getMessage()]);
    }
} else {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'No se recibió ningún archivo']);
}
?>
