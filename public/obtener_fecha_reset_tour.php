<?php
require_once '../config/database.php';

header('Content-Type: application/json');

try {
    $db = getDatabaseConnection();
    
    // Obtener la fecha de reset más reciente
    $stmt = $db->prepare("SELECT reset_date FROM configuracion_tour ORDER BY id DESC LIMIT 1");
    $stmt->execute();
    $result = $stmt->fetch(PDO::FETCH_ASSOC);
    
    echo json_encode([
        'reset_date' => $result ? $result['reset_date'] : null
    ]);
    
} catch (Exception $e) {
    echo json_encode(['reset_date' => null]);
}
?>