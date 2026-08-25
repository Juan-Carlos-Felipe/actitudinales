<?php
class DescriptorModel {
    private $db;

    public function __construct() {
        require_once __DIR__ . '/../../config/database.php';
        $this->db = getDatabaseConnection();
    }

    // Método para insertar un descriptor
    public function insertDescriptor($indicatorId, $descriptor) {
        $stmt = $this->db->prepare("INSERT INTO descriptores (indicator_id, descriptor) VALUES (:indicator_id, :descriptor)");
        return $stmt->execute([
            ':indicator_id' => $indicatorId,
            ':descriptor' => $descriptor,
        ]);
    }

    public function deleteDescriptorsByIndicatorId($indicatorId) {
        $stmt = $this->db->prepare("DELETE FROM descriptores WHERE indicator_id = :indicator_id");
        return $stmt->execute([':indicator_id' => $indicatorId]);
    }
}
?>
