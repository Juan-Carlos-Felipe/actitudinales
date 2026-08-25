<?php
class IndicatorModel {
    private $db;

    public function __construct() {
        require_once __DIR__ . '/../../config/database.php';
        $this->db = getDatabaseConnection();
    }

    // Método para insertar un indicador
    public function insertIndicator($descripcion, $norma) {
        $stmt = $this->db->prepare("INSERT INTO indicadores (descripcion, norma) VALUES (:descripcion, :norma)");
        $ok = $stmt->execute([
            ':descripcion' => $descripcion,
            ':norma' => $norma,
        ]);

        if (!$ok) {
            return false;
        }

        return (int)$this->db->lastInsertId();
    }

    // Método para insertar los descriptores asociados a un indicador
    public function insertDescriptor($indicatorId, $descriptor) {
        $stmt = $this->db->prepare("INSERT INTO descriptores (indicator_id, descriptor) VALUES (:indicator_id, :descriptor)");
        return $stmt->execute([
            ':indicator_id' => $indicatorId,
            ':descriptor' => $descriptor,
        ]);
    }

    public function updateIndicator($id, $descripcion, $norma) {
        $stmt = $this->db->prepare("UPDATE indicadores SET descripcion = :descripcion, norma = :norma WHERE id = :id");
        return $stmt->execute([
            ':descripcion' => $descripcion,
            ':norma' => $norma,
            ':id' => $id,
        ]);
    }

    public function deleteIndicator($id) {
        $stmt = $this->db->prepare("DELETE FROM indicadores WHERE id = :id");
        return $stmt->execute([':id' => $id]);
    }

    // Método para cerrar la conexión a la base de datos
    public function close() {
        $this->db = null;
    }
}
?>
