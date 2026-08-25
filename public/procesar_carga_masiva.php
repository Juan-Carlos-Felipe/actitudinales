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
        
        // Verificar extensión del archivo
        if (!in_array($extension, ['xlsx', 'xls'])) {
            throw new Exception("El archivo debe ser Excel (.xlsx o .xls)");
        }
        
        if ($xlsx = SimpleXLSX::parse($archivo)) {
            $filas = $xlsx->rows();
            if (!is_array($filas) && $filas instanceof Traversable) {
                $filas = iterator_to_array($filas, false);
            }
            
            // Remover encabezados
            if (!empty($filas)) {
                array_shift($filas);
            }
            
            // Obtener cursos existentes
            $stmt_cursos = $pdo->query("SELECT id_curso, nombre FROM cursos");
            $cursos = [];
            while ($row = $stmt_cursos->fetch(PDO::FETCH_ASSOC)) {
                $cursos[trim($row['nombre'])] = $row['id_curso'];
            }
            
            // Procesar cada estudiante
            $errores = [];
            $insertados = 0;
            
            // Preparar la consulta
            $stmt = $pdo->prepare("INSERT INTO alumnos (rut, nombres, apellidos, id_curso) VALUES (?, ?, ?, ?)");
            
            foreach ($filas as $fila) {
                if (!is_array($fila) && $fila instanceof Traversable) {
                    $fila = iterator_to_array($fila, false);
                }
                if (count($fila) < 4 || empty($fila[0])) continue;
                
                $rut = trim($fila[0]);
                $nombres = trim($fila[1]);
                $apellidos = trim($fila[2]);
                $curso_nombre = trim($fila[3]);
                
                if (!isset($cursos[$curso_nombre])) {
                    $errores[] = "Curso no encontrado: $curso_nombre para estudiante $rut";
                    continue;
                }
                
                $curso_id = $cursos[$curso_nombre];
                
                try {
                    if ($stmt->execute([$rut, $nombres, $apellidos, $curso_id])) {
                        $insertados++;
                    } else {
                        $errores[] = "Error al insertar estudiante $rut";
                    }
                } catch (PDOException $e) {
                    $errores[] = "Error al procesar estudiante $rut: " . $e->getMessage();
                }
            }
            
            // Devolver resultado
            header('Content-Type: application/json');
            if (empty($errores)) {
                echo json_encode([
                    'success' => true, 
                    'message' => "Carga masiva completada exitosamente. Registros procesados: $insertados",
                    'total_filas' => count($filas)
                ]);
            } else {
                echo json_encode([
                    'success' => false, 
                    'message' => 'Errores durante la carga', 
                    'errores' => $errores,
                    'registros_procesados' => $insertados
                ]);
            }
        } else {
            throw new Exception("Error al leer el archivo Excel: " . SimpleXLSX::parseError());
        }
        
    } catch (Exception $e) {
        error_log("Error en carga masiva: " . $e->getMessage());
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => 'Error: ' . $e->getMessage()]);
    }
} else {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'No se recibió ningún archivo']);
}
?>
