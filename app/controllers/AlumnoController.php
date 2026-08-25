<?php
require_once __DIR__ . '/../../config/database.php';

class AlumnoController {
    private $conn;

    public function __construct() {
        $this->conn = getDatabaseConnection();
    }

    private function getCursoIdAlumno(int $idAlumno): ?int {
        $anioLectivoId = getActiveAcademicYearId($this->conn);
        if ($anioLectivoId && dbTableExists($this->conn, 'matriculas')) {
            $stmt = $this->conn->prepare("
                SELECT id_curso
                FROM matriculas
                WHERE id_alumno = :id_alumno
                  AND id_anio_lectivo = :id_anio_lectivo
                LIMIT 1
            ");
            $stmt->execute(['id_alumno' => $idAlumno, 'id_anio_lectivo' => $anioLectivoId]);
            $cursoId = $stmt->fetchColumn();
            return $cursoId ? (int)$cursoId : null;
        }
        $stmt = $this->conn->prepare("SELECT id_curso FROM alumnos WHERE id_alumno = :id_alumno LIMIT 1");
        $stmt->execute(['id_alumno' => $idAlumno]);
        $cursoId = $stmt->fetchColumn();
        return $cursoId ? (int)$cursoId : null;
    }

    private function getAsignaturaIdsByCurso(int $cursoId): array {
        $anioLectivoId = getActiveAcademicYearId($this->conn);
        if ($anioLectivoId && dbTableExists($this->conn, 'curso_asignatura_anio')) {
            $stmt = $this->conn->prepare("
                SELECT caa.id_asignatura
                FROM curso_asignatura_anio caa
                WHERE caa.id_curso = :id_curso
                  AND caa.id_anio_lectivo = :id_anio_lectivo
                  AND caa.activa = 1
            ");
            $stmt->execute(['id_curso' => $cursoId, 'id_anio_lectivo' => $anioLectivoId]);
            return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN) ?: []);
        }
        $stmt = $this->conn->prepare("SELECT id_asignatura FROM curso_asignatura WHERE id_curso = :id_curso");
        $stmt->execute(['id_curso' => $cursoId]);
        return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN) ?: []);
    }

    private function replaceAlumnoAsignaturas(int $idAlumno, array $asignaturaIds): void {
        if (!dbTableExists($this->conn, 'estudiante_asignatura')) return;
        $ids = array_values(array_unique(array_map('intval', $asignaturaIds)));

        $this->conn->beginTransaction();
        $stmtDel = $this->conn->prepare("DELETE FROM estudiante_asignatura WHERE id_alumno = :id_alumno");
        $stmtDel->execute(['id_alumno' => $idAlumno]);

        if ($ids) {
            $stmtIns = $this->conn->prepare("
                INSERT INTO estudiante_asignatura (id_alumno, id_asignatura)
                VALUES (:id_alumno, :id_asignatura)
            ");
            foreach ($ids as $idAsig) {
                $stmtIns->execute(['id_alumno' => $idAlumno, 'id_asignatura' => $idAsig]);
            }
        }

        $this->conn->commit();
    }

    public function crearAlumno($rut, $nombres, $apellidos, $id_curso) {
        try {
            // Verificar si el RUT ya existe
            $stmt = $this->conn->prepare("SELECT id_alumno FROM alumnos WHERE rut = :rut");
            $stmt->execute(['rut' => $rut]);
            if ($stmt->fetch()) {
                return ['success' => false, 'error' => 'El RUT ya está registrado'];
            }

            $query = "INSERT INTO alumnos (rut, nombres, apellidos, id_curso, estado) VALUES (:rut, :nombres, :apellidos, :id_curso, 1)";
            $stmt = $this->conn->prepare($query);
            $stmt->execute([
                'rut' => $rut,
                'nombres' => $nombres,
                'apellidos' => $apellidos,
                'id_curso' => $id_curso
            ]);

            $idAlumno = (int)$this->conn->lastInsertId();
            $anioLectivoId = getActiveAcademicYearId($this->conn);
            if ($anioLectivoId && dbTableExists($this->conn, 'matriculas')) {
                $stmtMat = $this->conn->prepare("
                    INSERT INTO matriculas (id_alumno, id_curso, id_anio_lectivo)
                    VALUES (:id_alumno, :id_curso, :id_anio_lectivo)
                    ON DUPLICATE KEY UPDATE id_curso = VALUES(id_curso), actualizado_en = CURRENT_TIMESTAMP()
                ");
                $stmtMat->execute(['id_alumno' => $idAlumno, 'id_curso' => $id_curso, 'id_anio_lectivo' => $anioLectivoId]);
            }

            if (dbTableExists($this->conn, 'estudiante_asignatura')) {
                $this->replaceAlumnoAsignaturas($idAlumno, $this->getAsignaturaIdsByCurso((int)$id_curso));
            }

            return ['success' => true, 'id' => $idAlumno];
        } catch (PDOException $e) {
            if ($this->conn->inTransaction()) $this->conn->rollBack();
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    public function obtenerAlumnosPorCurso($id_curso) {
        try {
            $anio_lectivo_id = getActiveAcademicYearId($this->conn);
            if ($anio_lectivo_id && dbTableExists($this->conn, 'matriculas')) {
                $query = "
                    SELECT a.*, c.nombre as curso_nombre
                    FROM matriculas m
                    INNER JOIN alumnos a ON a.id_alumno = m.id_alumno
                    INNER JOIN cursos c ON m.id_curso = c.id_curso
                    WHERE m.id_curso = :id_curso
                      AND m.id_anio_lectivo = :id_anio_lectivo
                      AND a.estado = 1
                    ORDER BY a.apellidos, a.nombres
                ";
                $stmt = $this->conn->prepare($query);
                $stmt->execute(['id_curso' => $id_curso, 'id_anio_lectivo' => $anio_lectivo_id]);
            } else {
                $query = "SELECT a.*, c.nombre as curso_nombre 
                          FROM alumnos a 
                          LEFT JOIN cursos c ON a.id_curso = c.id_curso 
                          WHERE a.id_curso = :id_curso 
                          AND a.estado = 1
                          ORDER BY a.apellidos, a.nombres";
                $stmt = $this->conn->prepare($query);
                $stmt->execute(['id_curso' => $id_curso]);
            }
            $alumnos = $stmt->fetchAll(PDO::FETCH_ASSOC);

            $hasMallaAnual = $anio_lectivo_id && dbTableExists($this->conn, 'curso_asignatura_anio');
            if (dbTableExists($this->conn, 'estudiante_asignatura')) {
                $ids = array_map(function ($a) { return (int)$a['id_alumno']; }, $alumnos);
                $map = [];
                if ($ids) {
                    $placeholders = implode(',', array_fill(0, count($ids), '?'));
                    $stmtAsig = $this->conn->prepare("
                        SELECT ea.id_alumno,
                               COUNT(DISTINCT ea.id_asignatura) as asignaturas_count,
                               GROUP_CONCAT(DISTINCT a.nombre ORDER BY a.nombre SEPARATOR ', ') as asignaturas
                        FROM estudiante_asignatura ea
                        INNER JOIN asignaturas a ON a.id_asignatura = ea.id_asignatura
                        WHERE ea.id_alumno IN ($placeholders)
                        GROUP BY ea.id_alumno
                    ");
                    $stmtAsig->execute($ids);
                    foreach ($stmtAsig->fetchAll(PDO::FETCH_ASSOC) as $row) {
                        $map[(int)$row['id_alumno']] = [
                            'asignaturas_count' => (int)$row['asignaturas_count'],
                            'asignaturas' => (string)($row['asignaturas'] ?? '')
                        ];
                    }
                }
                foreach ($alumnos as &$alumno) {
                    $m = $map[(int)$alumno['id_alumno']] ?? ['asignaturas_count' => 0, 'asignaturas' => ''];
                    $alumno['asignaturas_count'] = $m['asignaturas_count'];
                    $alumno['asignaturas'] = $m['asignaturas'];
                }
                return ['success' => true, 'data' => $alumnos];
            }
            if ($hasMallaAnual) {
                $stmtAsig = $this->conn->prepare("
                    SELECT a.nombre
                    FROM curso_asignatura_anio caa
                    INNER JOIN asignaturas a ON a.id_asignatura = caa.id_asignatura
                    WHERE caa.id_curso = :id_curso
                      AND caa.id_anio_lectivo = :id_anio_lectivo
                      AND caa.activa = 1
                    ORDER BY a.nombre
                ");
                $stmtAsig->execute(['id_curso' => $id_curso, 'id_anio_lectivo' => $anio_lectivo_id]);
                $asignaturasCurso = $stmtAsig->fetchAll(PDO::FETCH_COLUMN) ?: [];
            } else {
                $stmtAsig = $this->conn->prepare("
                    SELECT a.nombre
                    FROM curso_asignatura ca
                    INNER JOIN asignaturas a ON a.id_asignatura = ca.id_asignatura
                    WHERE ca.id_curso = :id_curso
                    ORDER BY a.nombre
                ");
                $stmtAsig->execute(['id_curso' => $id_curso]);
                $asignaturasCurso = $stmtAsig->fetchAll(PDO::FETCH_COLUMN) ?: [];
            }
            $asignaturasTexto = implode(', ', $asignaturasCurso);
            $asignaturasCount = count($asignaturasCurso);
            foreach ($alumnos as &$alumno) {
                $alumno['asignaturas'] = $asignaturasTexto;
                $alumno['asignaturas_count'] = $asignaturasCount;
            }

            return ['success' => true, 'data' => $alumnos];
        } catch (PDOException $e) {
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    public function obtenerAsignaturasAlumno($id_alumno) {
        return ['success' => false, 'error' => 'Obsoleto'];
    }

    public function guardarAsignaciones($estudiantes, $asignaturas) {
        return ['success' => false, 'error' => 'Obsoleto'];
    }

    public function cambiarEstado($id_alumno, $estado) {
        try {
            $stmt = $this->conn->prepare("UPDATE alumnos SET estado = :estado WHERE id_alumno = :id_alumno");
            $stmt->execute(['estado' => $estado, 'id_alumno' => $id_alumno]);
            return ['success' => true, 'message' => 'Estado actualizado correctamente'];
        } catch (PDOException $e) {
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    public function actualizarAlumno($id, $rut, $nombres, $apellidos, $id_curso) {
        try {
            // Verificar si el RUT ya existe en otro alumno
            $stmt = $this->conn->prepare("SELECT id_alumno FROM alumnos WHERE rut = :rut AND id_alumno != :id");
            $stmt->execute(['rut' => $rut, 'id' => $id]);
            if ($stmt->fetch()) {
                return ['success' => false, 'error' => 'El RUT ya está registrado en otro estudiante'];
            }

            $query = "UPDATE alumnos SET rut = :rut, nombres = :nombres, apellidos = :apellidos, id_curso = :id_curso WHERE id_alumno = :id";
            $stmt = $this->conn->prepare($query);
            $stmt->execute([
                'rut' => $rut,
                'nombres' => $nombres,
                'apellidos' => $apellidos,
                'id_curso' => $id_curso,
                'id' => $id
            ]);

            $anioLectivoId = getActiveAcademicYearId($this->conn);
            if ($anioLectivoId && dbTableExists($this->conn, 'matriculas')) {
                $stmtMat = $this->conn->prepare("
                    INSERT INTO matriculas (id_alumno, id_curso, id_anio_lectivo)
                    VALUES (:id_alumno, :id_curso, :id_anio_lectivo)
                    ON DUPLICATE KEY UPDATE id_curso = VALUES(id_curso), actualizado_en = CURRENT_TIMESTAMP()
                ");
                $stmtMat->execute(['id_alumno' => $id, 'id_curso' => $id_curso, 'id_anio_lectivo' => $anioLectivoId]);
            }

            return ['success' => true, 'message' => 'Estudiante actualizado correctamente'];
        } catch (PDOException $e) {
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    public function actualizarAlumnoConAsignaturas($id, $rut, $nombres, $apellidos, $id_curso, $asignaturas = null) {
        try {
            $res = $this->actualizarAlumno($id, $rut, $nombres, $apellidos, $id_curso);
            if (!($res['success'] ?? false)) return $res;

            if (dbTableExists($this->conn, 'estudiante_asignatura')) {
                if (is_array($asignaturas)) {
                    $ids = array_values(array_filter(array_map('intval', $asignaturas), function ($v) { return $v > 0; }));
                    if ($ids) {
                        $this->replaceAlumnoAsignaturas((int)$id, $ids);
                    } else {
                        $this->replaceAlumnoAsignaturas((int)$id, $this->getAsignaturaIdsByCurso((int)$id_curso));
                    }
                } else {
                    $this->replaceAlumnoAsignaturas((int)$id, $this->getAsignaturaIdsByCurso((int)$id_curso));
                }
            }

            return $res;
        } catch (PDOException $e) {
            if ($this->conn->inTransaction()) $this->conn->rollBack();
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    public function obtenerAsignaturaIdsAlumno(int $idAlumno): array {
        if (!dbTableExists($this->conn, 'estudiante_asignatura')) {
            $cursoId = $this->getCursoIdAlumno($idAlumno);
            return $cursoId ? $this->getAsignaturaIdsByCurso($cursoId) : [];
        }
        $stmt = $this->conn->prepare("SELECT id_asignatura FROM estudiante_asignatura WHERE id_alumno = :id_alumno");
        $stmt->execute(['id_alumno' => $idAlumno]);
        return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN) ?: []);
    }

    public function eliminarAlumno($id) {
        try {
            $this->conn->beginTransaction();
            if (dbTableExists($this->conn, 'matriculas')) {
                $stmt = $this->conn->prepare("DELETE FROM matriculas WHERE id_alumno = :id");
                $stmt->execute(['id' => $id]);
            }

            // Eliminar alumno
            $stmt = $this->conn->prepare("DELETE FROM alumnos WHERE id_alumno = :id");
            $stmt->execute(['id' => $id]);

            $this->conn->commit();
            return ['success' => true, 'message' => 'Estudiante eliminado correctamente'];
        } catch (PDOException $e) {
            $this->conn->rollBack();
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }
}
?>
