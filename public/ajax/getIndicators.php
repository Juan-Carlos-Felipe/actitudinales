<?php
require '../../config/database.php';

header('Content-Type: application/json');

try {
    $pdo = getDatabaseConnection();

    $stmt = $pdo->query("
        SELECT 
            i.id AS id_indicador,
            i.descripcion AS indicador_nombre,
            d.id AS id_descriptor,
            d.descriptor AS descriptor_nombre
        FROM indicadores i
        LEFT JOIN descriptores d ON i.id = d.indicator_id
        ORDER BY i.id, d.id
    ");

    $indicadores = [];
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $id_indicador = (int)$row['id_indicador'];
        if (!isset($indicadores[$id_indicador])) {
            $indicadores[$id_indicador] = [
                'nombre' => $row['indicador_nombre'],
                'descriptores' => []
            ];
        }

        if (!is_null($row['id_descriptor'])) {
            $indicadores[$id_indicador]['descriptores'][] = [
                'id_descriptor' => (int)$row['id_descriptor'],
                'nombre' => $row['descriptor_nombre']
            ];
        }
    }

    echo json_encode($indicadores);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Error interno']);
}
?>
