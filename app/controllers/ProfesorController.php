<?php
require_once __DIR__ . '/../../config/database.php';

class ProfesorController {
    private $conn;

    public function __construct() {
        $this->conn = getDatabaseConnection();
        if ($this->conn instanceof PDO) {
            ensureEstructuraAcademicaAnualSchema($this->conn);
        }
    }

    private function normalizeRut(string $rut): string {
        return strtoupper(preg_replace('/[^0-9kK]/', '', $rut));
    }

    private function formatRut(string $rut): string {
        $norm = $this->normalizeRut($rut);
        if (strlen($norm) < 2) return $rut;

        $dv = substr($norm, -1);
        $body = substr($norm, 0, -1);

        $out = '';
        $count = 0;
        for ($i = strlen($body) - 1; $i >= 0; $i--) {
            $out = $body[$i] . $out;
            $count++;
            if ($count % 3 === 0 && $i !== 0) $out = '.' . $out;
        }
        return $out . '-' . $dv;
    }

    private function beginTransactionSafe(): bool {
        if (!($this->conn instanceof PDO)) return false;
        if ($this->conn->inTransaction()) return false;
        try {
            return (bool)$this->conn->beginTransaction();
        } catch (Throwable $e) {
            return false;
        }
    }

    private function rollbackIfStarted(bool $startedTx): void {
        if (!$startedTx) return;
        if ($this->conn instanceof PDO && $this->conn->inTransaction()) {
            $this->conn->rollBack();
        }
    }

    private function commitIfStarted(bool $startedTx): void {
        if (!$startedTx) return;
        if ($this->conn instanceof PDO && $this->conn->inTransaction()) {
            $this->conn->commit();
        }
    }

    public function crearProfesor($rut, $nombres, $apellidos, $genero, $email, $password) {
        $startedTx = false;
        try {
            $startedTx = $this->beginTransactionSafe();

            $rutNorm = $this->normalizeRut((string)$rut);
            if ($rutNorm === '' || strlen($rutNorm) < 7) {
                $this->rollbackIfStarted($startedTx);
                return ['success' => false, 'error' => 'RUT inválido'];
            }

            $passwordPlano = $rutNorm;

            // 1. Crear Usuario
            // Verificar si el email ya existe
            $stmt = $this->conn->prepare("SELECT id_usuario FROM usuarios WHERE email = :email");
            $stmt->execute(['email' => $email]);
            if ($stmt->fetch()) {
                $this->rollbackIfStarted($startedTx);
                return ['success' => false, 'error' => 'El email ya está registrado'];
            }

            // Insertar usuario
            // Asumimos rol 2 para profesor (verificar en DB si es posible, pero es estándar)
            $hashed_password = password_hash($passwordPlano, PASSWORD_DEFAULT);

            $cols = ['email', 'password', 'id_rol'];
            $vals = [':email', ':password', '3'];
            $paramsUser = [
                'email' => $email,
                'password' => $hashed_password,
            ];

            $hasEstado = dbColumnExists($this->conn, 'usuarios', 'estado');
            if ($hasEstado) {
                $cols[] = 'estado';
                $vals[] = '1';
            }

            $hasCambio = dbColumnExists($this->conn, 'usuarios', 'cambio_password');
            if ($hasCambio) {
                $cols[] = 'cambio_password';
                $vals[] = '1';
            }

            $hasImagen = dbColumnExists($this->conn, 'usuarios', 'imagen_perfil');
            if ($hasImagen) {
                $cols[] = 'imagen_perfil';
                $vals[] = ':imagen_perfil';
                $paramsUser['imagen_perfil'] = ($genero === 'Masculino') ? 'user_1.png' : 'user_2.png';
            }

            $hasUsername = dbColumnExists($this->conn, 'usuarios', 'username');
            if ($hasUsername) {
                $cols[] = 'username';
                $vals[] = ':username';
                $nombre_limpio = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', (string)$nombres));
                $apellido_limpio = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', (string)$apellidos));
                $username = trim($nombre_limpio . '.' . $apellido_limpio, '.');
                $paramsUser['username'] = $username !== '' ? $username : (string)$email;
            }

            $stmt = $this->conn->prepare("INSERT INTO usuarios (" . implode(',', $cols) . ") VALUES (" . implode(',', $vals) . ")");
            $stmt->execute($paramsUser);
            $id_usuario = $this->conn->lastInsertId();

            // 2. Crear Profesor
            // Verificar si el RUT ya existe
            $stmt = $this->conn->prepare("
                SELECT id_profesor
                FROM profesores
                WHERE REPLACE(REPLACE(UPPER(rut), '.', ''), '-', '') = :rut_norm
                LIMIT 1
            ");
            $stmt->execute(['rut_norm' => $rutNorm]);
            if ($stmt->fetch()) {
                $this->rollbackIfStarted($startedTx);
                return ['success' => false, 'error' => 'El RUT ya está registrado'];
            }

            $rutFormateado = $this->formatRut((string)$rut);
            $stmt = $this->conn->prepare("INSERT INTO profesores (rut, nombres, apellidos, genero, id_usuario) VALUES (:rut, :nombres, :apellidos, :genero, :id_usuario)");
            $stmt->execute([
                'rut' => $rutFormateado,
                'nombres' => $nombres,
                'apellidos' => $apellidos,
                'genero' => $genero,
                'id_usuario' => $id_usuario
            ]);
            $id_profesor = $this->conn->lastInsertId();

            $this->commitIfStarted($startedTx);
            return ['success' => true, 'id' => $id_profesor, 'message' => 'Profesor creado correctamente'];

        } catch (PDOException $e) {
            $this->rollbackIfStarted($startedTx);
            return ['success' => false, 'error' => $e->getMessage()];
        } catch (Throwable $e) {
            $this->rollbackIfStarted($startedTx);
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    public function cambiarEstadoProfesor(int $idProfesor, int $nuevoEstado, ?string $motivo = null, int $adminUserId = 0) {
        $startedTx = false;
        try {
            $startedTx = $this->beginTransactionSafe();

            $stmtProf = $this->conn->prepare("SELECT id_profesor, id_usuario FROM profesores WHERE id_profesor = :id LIMIT 1");
            $stmtProf->execute(['id' => $idProfesor]);
            $prof = $stmtProf->fetch(PDO::FETCH_ASSOC);

            if (!$prof) {
                $this->rollbackIfStarted($startedTx);
                return ['success' => false, 'error' => 'Profesor no encontrado'];
            }

            $idUsuario = (int)($prof['id_usuario'] ?? 0);
            $hasEstado = dbColumnExists($this->conn, 'usuarios', 'estado');

            $estadoAnterior = 1;
            if ($idUsuario > 0 && $hasEstado) {
                $stmtUser = $this->conn->prepare("SELECT estado FROM usuarios WHERE id_usuario = :id LIMIT 1");
                $stmtUser->execute(['id' => $idUsuario]);
                $estadoAnterior = (int)($stmtUser->fetchColumn() ?? 1);

                $stmtUpd = $this->conn->prepare("UPDATE usuarios SET estado = :estado WHERE id_usuario = :id");
                $stmtUpd->execute(['estado' => $nuevoEstado, 'id' => $idUsuario]);
            }

            if (dbTableExists($this->conn, 'historial_estado_funcionarios')) {
                $stmtHist = $this->conn->prepare("
                    INSERT INTO historial_estado_funcionarios
                        (id_profesor, id_usuario, estado_anterior, estado_nuevo, motivo, id_usuario_admin)
                    VALUES
                        (:id_profesor, :id_usuario, :estado_anterior, :estado_nuevo, :motivo, :admin_id)
                ");
                $stmtHist->execute([
                    'id_profesor' => $idProfesor,
                    'id_usuario' => $idUsuario,
                    'estado_anterior' => $estadoAnterior,
                    'estado_nuevo' => $nuevoEstado,
                    'motivo' => $motivo,
                    'admin_id' => $adminUserId
                ]);
            }

            $this->commitIfStarted($startedTx);
            return ['success' => true, 'message' => 'Estado del funcionario actualizado correctamente'];
        } catch (PDOException $e) {
            $this->rollbackIfStarted($startedTx);
            return ['success' => false, 'error' => $e->getMessage()];
        } catch (Throwable $e) {
            $this->rollbackIfStarted($startedTx);
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    public function obtenerProfesores() {
        try {
            $selectEstado = dbColumnExists($this->conn, 'usuarios', 'estado') ? ', u.estado' : ', 1 AS estado';
            $query = "SELECT p.id_profesor, p.id_usuario, p.rut, p.nombres, p.apellidos, p.genero, u.email{$selectEstado}
                      FROM profesores p 
                      INNER JOIN usuarios u ON p.id_usuario = u.id_usuario 
                      ORDER BY p.apellidos, p.nombres";
            $stmt = $this->conn->prepare($query);
            $stmt->execute();
            $profesores = $stmt->fetchAll(PDO::FETCH_ASSOC);

            $anioLectivoId = getActiveAcademicYearId($this->conn);
            $hasAnio = dbColumnExists($this->conn, 'profesor_curso_asignatura', 'id_anio_lectivo');

            // Obtener asignaciones para cada profesor
            foreach ($profesores as &$prof) {
                if (function_exists('act_fix_mojibake')) {
                    if (isset($prof['nombres']) && is_string($prof['nombres'])) $prof['nombres'] = act_fix_mojibake($prof['nombres']);
                    if (isset($prof['apellidos']) && is_string($prof['apellidos'])) $prof['apellidos'] = act_fix_mojibake($prof['apellidos']);
                }
                $query_asig = "SELECT c.nombre as curso, a.nombre as asignatura 
                               FROM profesor_curso_asignatura pca
                               INNER JOIN cursos c ON pca.id_curso = c.id_curso
                               INNER JOIN asignaturas a ON pca.id_asignatura = a.id_asignatura
                               WHERE pca.id_profesor = :id_profesor";
                if ($hasAnio && $anioLectivoId) {
                    $query_asig .= " AND pca.id_anio_lectivo = :id_anio_lectivo";
                }
                $query_asig .= "
                               ORDER BY c.nombre, a.nombre";
                $stmt_asig = $this->conn->prepare($query_asig);
                $params = ['id_profesor' => $prof['id_profesor']];
                if ($hasAnio && $anioLectivoId) {
                    $params['id_anio_lectivo'] = $anioLectivoId;
                }
                $stmt_asig->execute($params);
                $prof['asignaciones'] = $stmt_asig->fetchAll(PDO::FETCH_ASSOC);
            }

            return ['success' => true, 'data' => $profesores];
        } catch (PDOException $e) {
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    public function obtenerProfesor($id) {
        try {
            $query = "SELECT p.*, u.email 
                      FROM profesores p 
                      INNER JOIN usuarios u ON p.id_usuario = u.id_usuario 
                      WHERE p.id_profesor = :id";
            $stmt = $this->conn->prepare($query);
            $stmt->execute(['id' => $id]);
            $profesor = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($profesor) {
                if (function_exists('act_fix_mojibake')) {
                    if (isset($profesor['nombres']) && is_string($profesor['nombres'])) $profesor['nombres'] = act_fix_mojibake($profesor['nombres']);
                    if (isset($profesor['apellidos']) && is_string($profesor['apellidos'])) $profesor['apellidos'] = act_fix_mojibake($profesor['apellidos']);
                }
                return ['success' => true, 'data' => $profesor];
            } else {
                return ['success' => false, 'error' => 'Profesor no encontrado'];
            }
        } catch (PDOException $e) {
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    public function actualizarProfesor($id, $nombres, $apellidos, $email, $password = null) {
        $startedTx = false;
        try {
            $startedTx = $this->beginTransactionSafe();

            // Obtener id_usuario
            $stmt = $this->conn->prepare("SELECT id_usuario FROM profesores WHERE id_profesor = :id");
            $stmt->execute(['id' => $id]);
            $profesor = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if (!$profesor) {
                $this->rollbackIfStarted($startedTx);
                return ['success' => false, 'error' => 'Profesor no encontrado'];
            }
            $id_usuario = $profesor['id_usuario'];

            // Actualizar Profesor
            $stmt = $this->conn->prepare("UPDATE profesores SET nombres = :nombres, apellidos = :apellidos WHERE id_profesor = :id");
            $stmt->execute([
                'nombres' => $nombres,
                'apellidos' => $apellidos,
                'id' => $id
            ]);

            // Actualizar Usuario (Email)
            // Verificar si el email es nuevo y ya existe
            $stmt = $this->conn->prepare("SELECT id_usuario FROM usuarios WHERE email = :email AND id_usuario != :id_usuario");
            $stmt->execute(['email' => $email, 'id_usuario' => $id_usuario]);
            if ($stmt->fetch()) {
                $this->rollbackIfStarted($startedTx);
                return ['success' => false, 'error' => 'El email ya está en uso por otro usuario'];
            }

            $query_user = "UPDATE usuarios SET email = :email";
            $params_user = ['email' => $email, 'id_usuario' => $id_usuario];

            if (!empty($password)) {
                $query_user .= ", password = :password";
                $params_user['password'] = password_hash($password, PASSWORD_DEFAULT);
            }
            
            $query_user .= " WHERE id_usuario = :id_usuario";
            
            $stmt = $this->conn->prepare($query_user);
            $stmt->execute($params_user);

            $this->commitIfStarted($startedTx);
            return ['success' => true, 'message' => 'Profesor actualizado correctamente'];

        } catch (PDOException $e) {
            $this->rollbackIfStarted($startedTx);
            return ['success' => false, 'error' => $e->getMessage()];
        } catch (Throwable $e) {
            $this->rollbackIfStarted($startedTx);
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    public function eliminarProfesor($id) {
        $startedTx = false;
        try {
            $startedTx = $this->beginTransactionSafe();

            // Obtener id_usuario antes de borrar
            $stmt = $this->conn->prepare("SELECT id_usuario FROM profesores WHERE id_profesor = :id");
            $stmt->execute(['id' => $id]);
            $profesor = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$profesor) {
                $this->rollbackIfStarted($startedTx);
                return ['success' => false, 'error' => 'Profesor no encontrado'];
            }
            $id_usuario = $profesor['id_usuario'];

            // Eliminar asignaciones
            $stmt = $this->conn->prepare("DELETE FROM profesor_curso_asignatura WHERE id_profesor = :id");
            $stmt->execute(['id' => $id]);

            // Eliminar profesor
            $stmt = $this->conn->prepare("DELETE FROM profesores WHERE id_profesor = :id");
            $stmt->execute(['id' => $id]);

            // Eliminar usuario
            $stmt = $this->conn->prepare("DELETE FROM usuarios WHERE id_usuario = :id");
            $stmt->execute(['id' => $id_usuario]);

            $this->commitIfStarted($startedTx);
            return ['success' => true, 'message' => 'Profesor eliminado correctamente'];

        } catch (PDOException $e) {
            $this->rollbackIfStarted($startedTx);
            return ['success' => false, 'error' => $e->getMessage()];
        } catch (Throwable $e) {
            $this->rollbackIfStarted($startedTx);
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    public function obtenerAsignacionesProfesor($id_profesor, $id_curso) {
        try {
            // Obtener todas las asignaturas
            $query = "SELECT * FROM asignaturas ORDER BY nombre";
            $stmt = $this->conn->prepare($query);
            $stmt->execute();
            $todas = $stmt->fetchAll(PDO::FETCH_ASSOC);

            // Obtener asignadas en este curso
            $anioLectivoId = getActiveAcademicYearId($this->conn);
            $hasAnio = dbColumnExists($this->conn, 'profesor_curso_asignatura', 'id_anio_lectivo');

            $query_asig = "SELECT id_asignatura FROM profesor_curso_asignatura WHERE id_profesor = :id_profesor AND id_curso = :id_curso";
            if ($hasAnio && $anioLectivoId) {
                $query_asig .= " AND id_anio_lectivo = :id_anio_lectivo";
            }
            $stmt_asig = $this->conn->prepare($query_asig);
            $params = ['id_profesor' => $id_profesor, 'id_curso' => $id_curso];
            if ($hasAnio && $anioLectivoId) {
                $params['id_anio_lectivo'] = $anioLectivoId;
            }
            $stmt_asig->execute($params);
            $asignadas = $stmt_asig->fetchAll(PDO::FETCH_COLUMN);

            // Marcar
            foreach ($todas as &$asig) {
                $asig['asignada'] = in_array($asig['id_asignatura'], $asignadas) ? 1 : 0;
            }

            return ['success' => true, 'data' => $todas];
        } catch (PDOException $e) {
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    public function guardarAsignaciones($id_profesor, $id_curso, $asignaturas) {
        $startedTx = false;
        try {
            $startedTx = $this->beginTransactionSafe();

            // Eliminar asignaciones previas para este curso y profesor
            $anioLectivoId = getActiveAcademicYearId($this->conn);
            $hasAnio = dbColumnExists($this->conn, 'profesor_curso_asignatura', 'id_anio_lectivo');

            $delete = "DELETE FROM profesor_curso_asignatura WHERE id_profesor = :id_profesor AND id_curso = :id_curso";
            $paramsDelete = ['id_profesor' => $id_profesor, 'id_curso' => $id_curso];
            if ($hasAnio && $anioLectivoId) {
                $delete .= " AND id_anio_lectivo = :id_anio_lectivo";
                $paramsDelete['id_anio_lectivo'] = $anioLectivoId;
            }
            $stmt = $this->conn->prepare($delete);
            $stmt->execute($paramsDelete);

            // Insertar nuevas
            if (!empty($asignaturas)) {
                if ($hasAnio) {
                    $stmt = $this->conn->prepare("INSERT INTO profesor_curso_asignatura (id_profesor, id_curso, id_asignatura, id_anio_lectivo) VALUES (:id_profesor, :id_curso, :id_asignatura, :id_anio_lectivo)");
                } else {
                    $stmt = $this->conn->prepare("INSERT INTO profesor_curso_asignatura (id_profesor, id_curso, id_asignatura) VALUES (:id_profesor, :id_curso, :id_asignatura)");
                }
                foreach ($asignaturas as $id_asignatura) {
                    $params = [
                        'id_profesor' => $id_profesor,
                        'id_curso' => $id_curso,
                        'id_asignatura' => $id_asignatura
                    ];
                    if ($hasAnio) {
                        $params['id_anio_lectivo'] = $anioLectivoId ?: null;
                    }
                    $stmt->execute($params);
                }
            }

            $this->commitIfStarted($startedTx);
            return ['success' => true, 'message' => 'Asignaciones guardadas correctamente'];
        } catch (PDOException $e) {
            $this->rollbackIfStarted($startedTx);
            return ['success' => false, 'error' => $e->getMessage()];
        } catch (Throwable $e) {
            $this->rollbackIfStarted($startedTx);
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }
}
?>
