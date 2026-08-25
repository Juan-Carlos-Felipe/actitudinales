<?php
require '../../config/database.php'; // Ajusta la ruta si es necesario

try {
    // Obtén la conexión a la base de datos usando la función
    $db = getDatabaseConnection();

    // Prepara y ejecuta la consulta SQL
    $query = "SELECT i.id_indicador, i.nombre AS indicador_nombre, 
                     d.id_descriptor, d.nombre AS descriptor_nombre
              FROM indicadores i
              LEFT JOIN descriptores d ON i.id_indicador = d.id_indicador
              ORDER BY i.id_indicador, d.id_descriptor";

    $stmt = $db->prepare($query);
    $stmt->execute();

    // Organiza los resultados
    $indicadores = [];
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $id_indicador = $row['id_indicador'];
        if (!isset($indicadores[$id_indicador])) {
            $indicadores[$id_indicador] = [
                'nombre' => $row['indicador_nombre'],
                'descriptores' => []
            ];
        }
        $indicadores[$id_indicador]['descriptores'][] = [
            'id_descriptor' => $row['id_descriptor'],
            'nombre' => $row['descriptor_nombre']
        ];
    }

    // Devuelve los resultados como JSON
    echo json_encode($indicadores);

} catch (PDOException $e) {
    // Manejo de errores
    echo json_encode(['error' => 'Error al ejecutar la consulta: ' . $e->getMessage()]);
}
?>
