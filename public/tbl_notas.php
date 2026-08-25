<?php
session_start();
$pagina = 'tbl_notas';
$ruta_assets = ''; // La ruta base para los assets

// Botón para generar informe histórico

if (!isset($_SESSION['user_id'])) {
    header("Location: index.php");
    exit;
}

$username = $_SESSION['username'] ?? 'Invitado';

require_once '../config/database.php';

try {
    $conexion = getDatabaseConnection();
    ensureSystemSettingsSchema($conexion);
    $cfgFoto = [];
    try {
        $cfgFoto = $conexion->query("SELECT habilitar_foto_estudiante, permitir_foto_docente FROM configuracion_sistema WHERE id = 1 LIMIT 1")->fetch(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) {
        $cfgFoto = [];
    }
    $habilitar_foto_estudiante = (int)($cfgFoto['habilitar_foto_estudiante'] ?? 0) === 1;
    $permitir_foto_docente = (int)($cfgFoto['permitir_foto_docente'] ?? 0) === 1;

    $anio_lectivo_id = getActiveAcademicYearId($conexion);
    $anio_eval = getActiveAcademicYear($conexion);
    $hasMallaAnual = dbTableExists($conexion, 'curso_asignatura_anio');
    $hasPcaAnio = dbColumnExists($conexion, 'profesor_curso_asignatura', 'id_anio_lectivo');

    $stmt = $conexion->prepare("
        SELECT u.id_rol, p.id_profesor 
        FROM usuarios u 
        LEFT JOIN profesores p ON p.id_usuario = u.id_usuario 
        WHERE u.id_usuario = :user_id
    ");
    $stmt->execute(['user_id' => $_SESSION['user_id']]);
    $usuario = $stmt->fetch(PDO::FETCH_ASSOC);
    
    $rol_usuario = $usuario['id_rol'];
    $id_profesor = $usuario['id_profesor'];
    $canGestionFoto = $habilitar_foto_estudiante && (in_array((int)$rol_usuario, [1, 2], true) || ((int)$rol_usuario === 3 && $permitir_foto_docente));

    if (($rol_usuario == 1 || $rol_usuario == 2) && empty($id_profesor)) {
        if ($anio_lectivo_id && dbTableExists($conexion, 'matriculas')) {
            $query_cursos = "
                SELECT DISTINCT c.id_curso, c.nombre
                FROM cursos c
                INNER JOIN matriculas m ON m.id_curso = c.id_curso AND m.id_anio_lectivo = :id_anio_lectivo
                ORDER BY c.nombre
            ";
            $stmt = $conexion->prepare($query_cursos);
            $stmt->execute(['id_anio_lectivo' => $anio_lectivo_id]);
        } else {
            $query_cursos = "SELECT DISTINCT c.id_curso, c.nombre FROM cursos c ORDER BY c.nombre";
            $stmt = $conexion->query($query_cursos);
        }
    } else {
        $query_cursos = "
            SELECT DISTINCT c.id_curso, c.nombre 
            FROM cursos c 
            INNER JOIN profesor_curso_asignatura pca ON c.id_curso = pca.id_curso 
            INNER JOIN profesores p ON pca.id_profesor = p.id_profesor 
            INNER JOIN usuarios u ON p.id_usuario = u.id_usuario 
            WHERE u.id_usuario = :user_id" . (($hasPcaAnio && $anio_lectivo_id) ? " AND pca.id_anio_lectivo = :id_anio_lectivo" : "") . "
            ORDER BY c.nombre
        ";
        if ($anio_lectivo_id && dbTableExists($conexion, 'matriculas')) {
            $query_cursos = "
                SELECT DISTINCT c.id_curso, c.nombre
                FROM cursos c
                INNER JOIN profesor_curso_asignatura pca ON c.id_curso = pca.id_curso
                INNER JOIN profesores p ON pca.id_profesor = p.id_profesor
                INNER JOIN usuarios u ON p.id_usuario = u.id_usuario
                INNER JOIN matriculas m ON m.id_curso = c.id_curso AND m.id_anio_lectivo = :id_anio_lectivo
                WHERE u.id_usuario = :user_id" . ($hasPcaAnio ? " AND pca.id_anio_lectivo = :id_anio_lectivo" : "") . "
                ORDER BY c.nombre
            ";
            $stmt = $conexion->prepare($query_cursos);
            $stmt->execute(['user_id' => $_SESSION['user_id'], 'id_anio_lectivo' => $anio_lectivo_id]);
        } else {
            $stmt = $conexion->prepare($query_cursos);
            $params = ['user_id' => $_SESSION['user_id']];
            if (($hasPcaAnio && $anio_lectivo_id) && strpos($query_cursos, ':id_anio_lectivo') !== false) {
                $params['id_anio_lectivo'] = $anio_lectivo_id;
            }
            $stmt->execute($params);
        }
    }
    $cursos = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    die("Error de conexión: " . $e->getMessage());
}

if (isset($_POST['curso_id'])) {
    try {
        $curso_id = $_POST['curso_id'];
        $profesor_id = $_POST['profesor_id'];
        
        if (($rol_usuario == 1 || $rol_usuario == 2) && empty($id_profesor)) {
            if ($anio_lectivo_id && $hasMallaAnual) {
                $query_asignaturas = "
                    SELECT DISTINCT a.id_asignatura, a.nombre
                    FROM curso_asignatura_anio caa
                    INNER JOIN asignaturas a ON a.id_asignatura = caa.id_asignatura
                    WHERE caa.id_curso = :curso_id
                      AND caa.id_anio_lectivo = :id_anio_lectivo
                      AND caa.activa = 1
                    ORDER BY a.nombre
                ";
                $stmt = $conexion->prepare($query_asignaturas);
                $stmt->execute(['curso_id' => $curso_id, 'id_anio_lectivo' => $anio_lectivo_id]);
            } else {
                $query_asignaturas = "
                    SELECT DISTINCT a.id_asignatura, a.nombre
                    FROM curso_asignatura ca
                    INNER JOIN asignaturas a ON a.id_asignatura = ca.id_asignatura
                    WHERE ca.id_curso = :curso_id
                    ORDER BY a.nombre
                ";
                $stmt = $conexion->prepare($query_asignaturas);
                $stmt->execute(['curso_id' => $curso_id]);
            }
        } else {
            $query_asignaturas = "
                SELECT DISTINCT a.id_asignatura, a.nombre
                FROM profesor_curso_asignatura pca
                INNER JOIN asignaturas a ON a.id_asignatura = pca.id_asignatura
                WHERE pca.id_curso = :curso_id
                AND pca.id_profesor = :profesor_id" . (($hasPcaAnio && $anio_lectivo_id) ? " AND pca.id_anio_lectivo = :id_anio_lectivo" : "") . "
                ORDER BY a.nombre
            ";
            if ($anio_lectivo_id && $hasMallaAnual) {
                $query_asignaturas = "
                    SELECT DISTINCT a.id_asignatura, a.nombre
                    FROM profesor_curso_asignatura pca
                    INNER JOIN curso_asignatura_anio caa
                        ON caa.id_curso = pca.id_curso
                       AND caa.id_asignatura = pca.id_asignatura
                       AND caa.activa = 1
                       AND caa.id_anio_lectivo = :id_anio_lectivo
                    INNER JOIN asignaturas a ON a.id_asignatura = pca.id_asignatura
                    WHERE pca.id_curso = :curso_id
                      AND pca.id_profesor = :profesor_id" . ($hasPcaAnio ? " AND pca.id_anio_lectivo = :id_anio_lectivo" : "") . "
                    ORDER BY a.nombre
                ";
            }
            $stmt = $conexion->prepare($query_asignaturas);
            $params = [
                'curso_id' => $curso_id,
                'profesor_id' => $profesor_id
            ];
            if (strpos($query_asignaturas, ':id_anio_lectivo') !== false) {
                $params['id_anio_lectivo'] = $anio_lectivo_id;
            }
            $stmt->execute($params);
        }
        
        $asignaturas = $stmt->fetchAll(PDO::FETCH_ASSOC);
        header('Content-Type: application/json');
        echo json_encode($asignaturas);
        exit;
    } catch (PDOException $e) {
        header('Content-Type: application/json');
        echo json_encode(['error' => $e->getMessage()]);
        exit;
    }
}

if (isset($_POST['buscar_estudiantes'])) {
    try {
        $curso_id = $_POST['curso_id'];
        $asignatura_id = $_POST['asignatura_id'];
        $mes = $_POST['mes'];
        
        if ($rol_usuario == 3) {
            $stmt = $conexion->prepare("
                SELECT COUNT(*) 
                FROM profesor_curso_asignatura 
                WHERE id_profesor = :id_profesor 
                AND id_curso = :curso_id 
                AND id_asignatura = :asignatura_id" . (($hasPcaAnio && $anio_lectivo_id) ? " AND id_anio_lectivo = :id_anio_lectivo" : "") . "
            ");
            $paramsAcceso = [
                'id_profesor' => $id_profesor,
                'curso_id' => $curso_id,
                'asignatura_id' => $asignatura_id
            ];
            if (strpos($stmt->queryString, ':id_anio_lectivo') !== false) {
                $paramsAcceso['id_anio_lectivo'] = $anio_lectivo_id;
            }
            $stmt->execute($paramsAcceso);
            if ($stmt->fetchColumn() == 0) {
                throw new Exception('No tiene acceso a este curso o asignatura');
            }
        }
        
        if ($anio_lectivo_id && dbTableExists($conexion, 'matriculas')) {
            if ($hasMallaAnual) {
                $query_estudiantes = "
                    SELECT DISTINCT
                        a.id_alumno,
                        a.nombres,
                        a.apellidos,
                        a.estado,
                        asig.nombre as nombre_asignatura,
                        :mes as mes,
                        (SELECT promedio_final
                        FROM evaluaciones_alumnos ev
                        WHERE ev.id_alumno = a.id_alumno
                        AND ev.id_asignatura = :asignatura_id
                        AND ev.mes = :mes
                        AND ev.anio = :anio
                        AND ev.id_curso = :curso_id
                        LIMIT 1) as nota
                    FROM matriculas m
                    INNER JOIN alumnos a ON a.id_alumno = m.id_alumno
                    INNER JOIN curso_asignatura_anio caa
                        ON caa.id_curso = m.id_curso
                       AND caa.id_anio_lectivo = m.id_anio_lectivo
                       AND caa.id_asignatura = :asignatura_id
                       AND caa.activa = 1
                    INNER JOIN asignaturas asig ON asig.id_asignatura = caa.id_asignatura
                    WHERE m.id_curso = :curso_id
                      AND m.id_anio_lectivo = :id_anio_lectivo
                      AND a.estado = 1
                    ORDER BY a.apellidos, a.nombres
                ";
            } else {
                $query_estudiantes = "
                    SELECT DISTINCT
                        a.id_alumno,
                        a.nombres,
                        a.apellidos,
                        a.estado,
                        asig.nombre as nombre_asignatura,
                        :mes as mes,
                        (SELECT promedio_final
                        FROM evaluaciones_alumnos ev
                        WHERE ev.id_alumno = a.id_alumno
                        AND ev.id_asignatura = :asignatura_id
                        AND ev.mes = :mes
                        AND ev.anio = :anio
                        AND ev.id_curso = :curso_id
                        LIMIT 1) as nota
                    FROM matriculas m
                    INNER JOIN alumnos a ON a.id_alumno = m.id_alumno
                    INNER JOIN curso_asignatura ca
                        ON ca.id_curso = m.id_curso
                       AND ca.id_asignatura = :asignatura_id
                    INNER JOIN asignaturas asig ON asig.id_asignatura = ca.id_asignatura
                    WHERE m.id_curso = :curso_id
                      AND m.id_anio_lectivo = :id_anio_lectivo
                      AND a.estado = 1
                    ORDER BY a.apellidos, a.nombres
                ";
            }
        } else {
            $query_estudiantes = "
                SELECT DISTINCT
                    a.id_alumno, 
                    a.nombres, 
                    a.apellidos,
                    a.estado,
                    asig.nombre as nombre_asignatura,
                    :mes as mes,
                    (SELECT promedio_final 
                    FROM evaluaciones_alumnos ev 
                    WHERE ev.id_alumno = a.id_alumno 
                    AND ev.id_asignatura = :asignatura_id 
                    AND ev.mes = :mes 
                    AND ev.anio = :anio
                    AND ev.id_curso = :curso_id
                    LIMIT 1) as nota
                FROM alumnos a
                INNER JOIN curso_asignatura ca
                    ON ca.id_curso = a.id_curso
                   AND ca.id_asignatura = :asignatura_id
                INNER JOIN asignaturas asig ON asig.id_asignatura = ca.id_asignatura
                WHERE a.id_curso = :curso_id
                AND a.estado = 1
                ORDER BY a.apellidos, a.nombres
            ";
        }
        
        $stmt = $conexion->prepare($query_estudiantes);
        $params = [
            'curso_id' => $curso_id,
            'asignatura_id' => $asignatura_id,
            'mes' => $mes,
            'anio' => $anio_eval,
        ];
        if (strpos($query_estudiantes, ':id_anio_lectivo') !== false) {
            $params['id_anio_lectivo'] = $anio_lectivo_id;
        }
        $stmt->execute($params);
        
        $estudiantes = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        $meses = [
            1 => 'Enero', 2 => 'Febrero', 3 => 'Marzo', 4 => 'Abril',
            5 => 'Mayo', 6 => 'Junio', 7 => 'Julio', 8 => 'Agosto',
            9 => 'Septiembre', 10 => 'Octubre', 11 => 'Noviembre', 12 => 'Diciembre'
        ];
        
        foreach ($estudiantes as &$estudiante) {
            $estudiante['nombre_mes'] = $meses[$mes];
        }
        
        if (empty($estudiantes)) {
            echo json_encode(['message' => 'No se encontraron estudiantes para el curso y asignatura seleccionados']);
            exit;
        }
        
        echo json_encode($estudiantes);
        exit;
        
    } catch (PDOException $e) {
        error_log("Error en la consulta: " . $e->getMessage());
        echo json_encode(['error' => 'Error en la base de datos: ' . $e->getMessage()]);
        exit;
    }
}
?>

<?php include 'includes/header.php'; ?>

<?php 
if (isset($_SESSION['id_rol']) && $_SESSION['id_rol'] == 3) {
    include 'includes/navbar_profesor.php';
} else {
    include 'includes/navbar.php';
}
?>

<!-- Main Content -->
<main class="admin-main">
    <div class="container-fluid">
        <div class="page-header">
            <div class="page-block">
                <div class="row align-items-center">
                    <div class="col-md-12">
                        <div class="page-header-title">
                            <h5 class="mb-3">Evaluar Estudiantes</h5>
                        </div>
                        <ul class="breadcrumb">
                            <li class="breadcrumb-item"><a href="dashboard.php"><i class="bi bi-house"></i></a></li>
                            <li class="breadcrumb-item"><a href="#!">Ingresar Notas</a></li>
                            <li class="breadcrumb-item"><a href="#!">Evaluar Estudiantes</a></li>
                        </ul>
                    </div>
                </div>
            </div>
        </div>

        <div class="row">
            <div class="col-md-12">
                <div class="card shadow-sm border-0">
                    <div class="card-header bg-white border-bottom-0">
                        <h4 class="card-title text-primary">Evaluación Indicadores Actitudinales</h4>
                    </div>
                    <div class="card-body">
                        
                        <form id="formFiltros">
                                <div class="row mb-4">
                                    <div class="col-md-4">
                                        <div class="mb-3">
                                            <label class="form-label" for="curso">Curso:</label>
                                            <select class="form-select" id="curso" name="curso" data-guide="selector-curso">
                                                <option value="">Seleccione un curso</option>
                                                <?php foreach ($cursos as $curso): ?>
                                                    <option value="<?php echo htmlspecialchars($curso['id_curso']); ?>">
                                                        <?php echo htmlspecialchars($curso['nombre']); ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                    </div>
                                    <div class="col-md-4">
                                        <div class="mb-3">
                                            <label class="form-label" for="asignatura">Asignatura:</label>
                                            <select class="form-select" id="asignatura" name="asignatura" data-guide="selector-asignatura">
                                                <option value="">Seleccione una asignatura</option>
                                            </select>
                                        </div>
                                    </div>
                                    <div class="col-md-4">
                                        <div class="mb-3">
                                            <label class="form-label" for="mes">Mes:</label>
                                            <select class="form-select" id="mes" name="mes" data-guide="selector-mes">
                                                <option value="">Seleccione un mes</option>
                                                <?php
                                                try {
                                                    $stmt_meses = $conexion->prepare("SELECT mes FROM configuracion_meses WHERE estado = 1 ORDER BY mes");
                                                    $stmt_meses->execute();
                                                    
                                                    $nombres_meses = array(
                                                        1 => "Enero", 2 => "Febrero", 3 => "Marzo",
                                                        4 => "Abril", 5 => "Mayo", 6 => "Junio",
                                                        7 => "Julio", 8 => "Agosto", 9 => "Septiembre",
                                                        10 => "Octubre", 11 => "Noviembre", 12 => "Diciembre"
                                                    );
                                                    
                                                    while ($row_mes = $stmt_meses->fetch(PDO::FETCH_ASSOC)) {
                                                        $mes_num = $row_mes['mes'];
                                                        $mes_nombre = $nombres_meses[$mes_num];
                                                        $selected = (isset($_POST['mes']) && $_POST['mes'] == $mes_num) ? 'selected' : '';
                                                        echo "<option value='{$mes_num}' {$selected}>{$mes_nombre}</option>";
                                                    }
                                                } catch (PDOException $e) {
                                                    echo "<option value=''>Error al cargar los meses</option>";
                                                }
                                                ?>
                                            </select>
                                        </div>
                                    </div>
                                </div>
                            </form>

                            <div class="table-responsive">
                                <table class="table table-bordered table-hover table-striped align-middle">
                                    <thead class="table-light">
                                        <tr>
                                            <th style="width: 50px;">N°</th>
                                            <th style="width: 80px;" class="text-center">Fotografía</th>
                                            <th>Nombre del Alumno</th>
                                            <th>Asignatura</th>
                                            <th>Mes</th>
                                            <th>Nota</th>
                                            <th>Acciones</th>
                                        </tr>
                                    </thead>
                                    <tbody id="lista-alumnos-asignatura" data-guide="lista-estudiantes">
                                        <tr>
                                            <td colspan="7" class="text-center">Seleccione un curso, una asignatura y un mes para ver los estudiantes</td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </main>

    <!-- Modal Visor Ampliado de Fotografía -->
    <div class="modal fade" id="modalVisorFoto" tabindex="-1" aria-hidden="true" style="z-index: 1090;">
      <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content border-0 shadow-lg bg-dark text-white">
          <div class="modal-header border-secondary">
            <h5 class="modal-title" id="visorFotoNombre">Fotografía del Estudiante</h5>
            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
          </div>
          <div class="modal-body text-center p-4">
            <img id="visorFotoImg" src="" alt="Fotografía ampliada" class="img-fluid rounded shadow" style="max-height: 70vh; object-fit: contain;">
          </div>
          <div class="modal-footer border-secondary justify-content-between">
            <span class="text-white-50 small"><i class="bi bi-info-circle me-1"></i>Presione Escape o haga clic fuera para cerrar</span>
            <button type="button" class="btn btn-outline-light btn-sm" data-bs-dismiss="modal">Cerrar</button>
          </div>
        </div>
      </div>
    </div>

    <!-- Modal Evaluación de Indicadores -->
    <div class="modal fade" id="modalNotas" tabindex="-1" aria-labelledby="modalNotasLabel" aria-hidden="true">
      <div class="modal-dialog modal-xl">
        <div class="modal-content">
          <div class="modal-header bg-light">
            <div class="eval-header">
              <img id="foto-estudiante-modal" src="assets/images/user/user_1.png" alt="Foto Estudiante" class="foto-estudiante">
              <div>
                <h5 class="modal-title mb-0" id="modalNotasLabel">Evaluación de Indicadores</h5>
                <span id="nombre-estudiante-modal" class="text-primary fw-bold"></span>
              </div>
            </div>
            <div class="d-flex align-items-center gap-2">
                <?php if (!empty($canGestionFoto)): ?>
                    <button type="button" class="btn btn-outline-secondary btn-sm" id="btnFotoCamara" title="Tomar foto">
                        <i class="bi bi-camera"></i>
                    </button>
                    <button type="button" class="btn btn-outline-secondary btn-sm" id="btnFotoSubir" title="Subir foto">
                        <i class="bi bi-upload"></i>
                    </button>
                    <input type="file" id="inputFotoEstudiante" accept="image/jpeg,image/png,image/webp" hidden>
                <?php endif; ?>
                <button type="button" class="btn btn-outline-secondary btn-sm" id="btnAnteriorEstudiante" style="display: none;" data-bs-toggle="tooltip" data-bs-trigger="hover">
                    <i class="bi bi-chevron-left"></i> Anterior
                </button>
                <button type="button" class="btn btn-outline-primary btn-sm" id="btnSiguienteEstudiante" data-bs-toggle="tooltip" data-bs-trigger="hover">
                    Siguiente <i class="bi bi-chevron-right"></i>
                </button>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
          </div>
          <div class="modal-body">
            <input type="hidden" id="alumno_id_actual">
            <input type="hidden" id="asignatura_id_actual">
            <input type="hidden" id="mes_actual">
            <div class="card mb-3 shadow-sm">
              <div class="card-body">
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                  <h6 class="mb-0">Observación Inteligente</h6>
                  <div class="d-flex align-items-center gap-2">
                    <button type="button" class="btn btn-outline-secondary btn-sm" id="btnDictarObservacion">
                      <i class="bi bi-mic"></i> Dictar observación
                    </button>
                    <button type="button" class="btn btn-primary btn-sm" id="btnAnalizarIA" data-guide="boton-analizar-ia">
                      <i class="bi bi-stars"></i> Analizar con IA
                    </button>
                  </div>
                </div>
                <div class="mt-2">
                  <textarea class="form-control" id="iaObservacionOriginal" rows="2" placeholder="Escribe o dicta la conducta observada…" data-guide="observacion-inteligente"></textarea>
                </div>
                <div class="row g-2 mt-2 align-items-center">
                  <div class="col-12 col-md-9">
                    <select class="form-select" id="iaQuickSelect">
                      <option value="">Observaciones rápidas…</option>
                    </select>
                  </div>
                  <div class="col-12 col-md-3 d-grid">
                    <button type="button" class="btn btn-outline-primary" id="btnIAQuickUse">Usar</button>
                  </div>
                </div>
                <div class="mt-3" id="iaResultados" style="display:none;">
                  <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                    <h6 class="mb-0">Sugerencia IA</h6>
                    <div class="text-muted small">
                      Nota sugerida: <strong id="iaNotaSugerida">—</strong>
                    </div>
                  </div>
                  <div class="mt-2">
                    <label class="form-label mb-1" for="iaObservacionFinal">Observación (editable)</label>
                    <textarea class="form-control" id="iaObservacionFinal" rows="2" placeholder="Observación final…"></textarea>
                  </div>
                  <div class="mt-3">
                    <div class="fw-semibold mb-2">Descriptores sugeridos (puedes ajustar)</div>
                    <div class="row g-2" id="iaIndicadoresSugeridos" data-guide="descriptores-sugeridos"></div>
                  </div>
                  <div class="mt-3 d-grid d-md-flex gap-2">
                    <button type="button" class="btn btn-outline-secondary" id="btnIAAplicarSugerencia">
                      Aplicar selección sugerida
                    </button>
                  </div>
                </div>
              </div>
            </div>
            <div id="indicadores-container"></div>
          </div>
          <div class="modal-footer justify-content-between">
            <div class="d-flex flex-wrap align-items-center gap-3">
              <div class="d-flex align-items-center">
                <h6 class="mb-0 me-2">Nota calculada:</h6>
                <h4 class="mb-0 text-primary" id="promedio-general">0.0</h4>
              </div>
              <div class="d-flex align-items-center">
                <label class="mb-0 me-2" for="nota-final">Nota final:</label>
                <input type="number" class="form-control form-control-sm" id="nota-final" min="1" max="7" step="0.1" style="width: 90px;">
              </div>
            </div>
            <div>
              <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                <i class="bi bi-x-lg"></i> Cerrar
              </button>
              <button type="button" class="btn btn-primary" id="btnGuardarNotas" data-guide="boton-guardar-evaluacion">
                <i class="bi bi-save"></i> Guardar
              </button>
            </div>
          </div>
        </div>
      </div>
    </div>

    <?php if (!empty($canGestionFoto)): ?>
    <div class="modal fade" id="cameraModal" tabindex="-1" aria-hidden="true">
      <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
          <div class="modal-header">
            <h5 class="modal-title">Capturar foto</h5>
            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
          </div>
          <div class="modal-body">
            <video id="camVideo" autoplay playsinline style="width:100%; border-radius: 12px;"></video>
            <canvas id="camCanvas" width="300" height="300" hidden></canvas>
          </div>
          <div class="modal-footer">
            <button type="button" class="btn btn-outline-secondary" id="btnCamRepeat">Repetir</button>
            <button type="button" class="btn btn-outline-secondary" id="btnCamCapture">Capturar</button>
            <button type="button" class="btn btn-primary" id="btnCamSave">Guardar</button>
          </div>
        </div>
      </div>
    </div>
    <?php endif; ?>

    <script>
    document.addEventListener('DOMContentLoaded', function() {
        const curso = document.getElementById('curso');
        const asignatura = document.getElementById('asignatura');
        const mes = document.getElementById('mes');
        const profesorId = <?php echo $id_profesor ?? 'null'; ?>;
        const btnGuardarNotas = document.getElementById('btnGuardarNotas');
        // const btnCerrarModal = document.getElementById('btnCerrarModal'); // Removed
        const btnAnteriorEstudiante = document.getElementById('btnAnteriorEstudiante');
        const btnSiguienteEstudiante = document.getElementById('btnSiguienteEstudiante');
        const iaOriginal = document.getElementById('iaObservacionOriginal');
        const iaFinal = document.getElementById('iaObservacionFinal');
        const iaResultados = document.getElementById('iaResultados');
        const iaIndicadoresSugeridos = document.getElementById('iaIndicadoresSugeridos');
        const iaNotaSugeridaEl = document.getElementById('iaNotaSugerida');
        const notaFinalInput = document.getElementById('nota-final');
        const btnDictarObservacion = document.getElementById('btnDictarObservacion');
        const btnAnalizarIA = document.getElementById('btnAnalizarIA');
        const iaQuickSelect = document.getElementById('iaQuickSelect');
        const btnIAQuickUse = document.getElementById('btnIAQuickUse');
        const btnIAAplicarSugerencia = document.getElementById('btnIAAplicarSugerencia');
        const canGestionFoto = <?php echo !empty($canGestionFoto) ? 'true' : 'false'; ?>;
        const fotoImgModal = document.getElementById('foto-estudiante-modal');
        const btnFotoCamara = canGestionFoto ? document.getElementById('btnFotoCamara') : null;
        const btnFotoSubir = canGestionFoto ? document.getElementById('btnFotoSubir') : null;
        const inputFotoEstudiante = canGestionFoto ? document.getElementById('inputFotoEstudiante') : null;
        const basePath = <?php
            $reqPath = (string)($_SERVER['REQUEST_URI'] ?? '');
            $reqPath = (string)(parse_url($reqPath, PHP_URL_PATH) ?? '');
            $base = rtrim(str_replace('\\', '/', dirname($reqPath !== '' ? $reqPath : '/')), '/');
            if ($base !== '' && substr($base, -7) === '/public') $base = substr($base, 0, -7);
            echo json_encode($base === '' ? '' : $base, JSON_UNESCAPED_SLASHES);
        ?>;
        const apiFotoUrl = (alumnoId) => `${basePath}/api/estudiantes/${encodeURIComponent(String(alumnoId))}/foto`;
        const defaultFotoUrl = 'assets/images/user/user_1.png';
        let alumnoIdFotoActual = null;
        let cameraStream = null;
        let cameraModalInstance = null;
        const camVideo = canGestionFoto ? document.getElementById('camVideo') : null;
        const camCanvas = canGestionFoto ? document.getElementById('camCanvas') : null;
        const btnCamCapture = canGestionFoto ? document.getElementById('btnCamCapture') : null;
        const btnCamRepeat = canGestionFoto ? document.getElementById('btnCamRepeat') : null;
        const btnCamSave = canGestionFoto ? document.getElementById('btnCamSave') : null;
        
        let estudiantesLista = [];
        let indiceActual = 0;
        let evaluacionesPendientes = false;
        let modalNotasInstance = null; // Store modal instance
        let indicadoresCache = [];
        let iaUsada = false;
        let iaSugerenciasJson = '';
        let iaNotaSugerida = null;
        let iaUltimoResultado = null;
        let notaFinalTocada = false;
        let iaPanelBound = false;
        let estudiantesFetchController = null;
        let estudiantesReqId = 0;

        if (notaFinalInput) {
            notaFinalInput.addEventListener('input', () => { notaFinalTocada = true; });
        }

        if (asignatura) asignatura.disabled = true;
        if (mes) mes.disabled = true;

        const setFotoEnModal = (fotoUrl) => {
            if (!fotoImgModal) return;
            const u = (typeof fotoUrl === 'string') ? fotoUrl.trim() : '';
            if (u) {
                const src = `${u}${u.includes('?') ? '&' : '?'}v=${Date.now()}`;
                fotoImgModal.src = src;
                fotoImgModal.setAttribute('data-foto', src);
            } else {
                fotoImgModal.src = defaultFotoUrl;
                fotoImgModal.setAttribute('data-foto', defaultFotoUrl);
            }
            fotoImgModal.classList.add('cursor-pointer');
            fotoImgModal.title = 'Haga clic para ampliar fotografía';
        };

        const syncFotoDesdeLista = (alumnoId) => {
            alumnoIdFotoActual = alumnoId ? String(alumnoId) : null;
            const item = estudiantesLista.find(e => String(e.id) === String(alumnoId));
            setFotoEnModal(item && typeof item.foto_url === 'string' ? item.foto_url : '');
        };

        const uploadFoto = async (file) => {
            if (!canGestionFoto) return;
            if (!alumnoIdFotoActual) throw new Error('No hay estudiante seleccionado');
            if (!file) throw new Error('No se recibió imagen');
            if (file.size > 2 * 1024 * 1024) throw new Error('La imagen supera 2MB');
            if (!['image/jpeg', 'image/png', 'image/webp'].includes(String(file.type || ''))) throw new Error('Formato no permitido');

            const fd = new FormData();
            fd.append('foto', file, file.name || 'foto.jpg');
            const resp = await fetch(apiFotoUrl(alumnoIdFotoActual), { method: 'POST', body: fd });
            const payload = await resp.json().catch(() => ({}));
            if (!payload || payload.ok !== true) {
                throw new Error(payload && payload.error ? String(payload.error) : 'No se pudo guardar la foto');
            }
            const url = typeof payload.foto_url === 'string' ? payload.foto_url : '';
            const idx = estudiantesLista.findIndex(e => String(e.id) === String(alumnoIdFotoActual));
            if (idx >= 0) estudiantesLista[idx].foto_url = url;
            setFotoEnModal(url);
            return url;
        };

        const stopCamera = async () => {
            if (cameraStream) {
                try {
                    cameraStream.getTracks().forEach(t => { try { t.stop(); } catch (e) {} });
                } catch (e) {
                }
            }
            cameraStream = null;
            if (camVideo) camVideo.srcObject = null;
            if (camCanvas) camCanvas.hidden = true;
            if (camVideo) camVideo.hidden = false;
        };

        const startCamera = async () => {
            await stopCamera();
            const stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'user' }, audio: false });
            cameraStream = stream;
            if (camVideo) {
                camVideo.srcObject = stream;
                await camVideo.play();
            }
        };

        const captureCamera = () => {
            if (!camVideo || !camCanvas) return false;
            const ctx = camCanvas.getContext('2d');
            if (!ctx) return false;
            const w = camVideo.videoWidth || 0;
            const h = camVideo.videoHeight || 0;
            if (w <= 0 || h <= 0) return false;
            const side = Math.min(w, h);
            const sx = Math.floor((w - side) / 2);
            const sy = Math.floor((h - side) / 2);
            ctx.fillStyle = '#ffffff';
            ctx.fillRect(0, 0, 300, 300);
            ctx.drawImage(camVideo, sx, sy, side, side, 0, 0, 300, 300);
            camCanvas.hidden = false;
            camVideo.hidden = true;
            return true;
        };

        const repeatCamera = () => {
            if (!camCanvas || !camVideo) return;
            camCanvas.hidden = true;
            camVideo.hidden = false;
        };

        const saveCamera = async () => {
            if (!camCanvas) return;
            const blob = await new Promise((resolve) => camCanvas.toBlob(resolve, 'image/jpeg', 0.9));
            if (!(blob instanceof Blob)) throw new Error('No se pudo capturar la imagen');
            const file = new File([blob], 'captura.jpg', { type: 'image/jpeg' });
            await uploadFoto(file);
        };

        if (canGestionFoto && inputFotoEstudiante) {
            inputFotoEstudiante.addEventListener('change', async function () {
                const file = this.files && this.files[0] ? this.files[0] : null;
                this.value = '';
                if (!file) return;
                try {
                    await uploadFoto(file);
                    Swal.fire({ icon: 'success', title: 'Guardado', text: 'Foto actualizada', timer: 1400, showConfirmButton: false });
                } catch (e) {
                    Swal.fire('Error', e && e.message ? e.message : 'No se pudo guardar la foto', 'error');
                }
            });
        }

        if (canGestionFoto && btnFotoSubir && inputFotoEstudiante) {
            btnFotoSubir.addEventListener('click', () => inputFotoEstudiante.click());
        }

        if (canGestionFoto && btnFotoCamara) {
            btnFotoCamara.addEventListener('click', async () => {
                try {
                    const el = document.getElementById('cameraModal');
                    if (!cameraModalInstance) cameraModalInstance = new bootstrap.Modal(el);
                    cameraModalInstance.show();
                    await startCamera();
                } catch (e) {
                    try { await stopCamera(); } catch (x) {}
                    if (inputFotoEstudiante) inputFotoEstudiante.click();
                }
            });
        }

        if (canGestionFoto && btnCamCapture) btnCamCapture.addEventListener('click', () => captureCamera());
        if (canGestionFoto && btnCamRepeat) btnCamRepeat.addEventListener('click', () => repeatCamera());
        if (canGestionFoto && btnCamSave) {
            btnCamSave.addEventListener('click', async () => {
                try {
                    await saveCamera();
                    if (cameraModalInstance) cameraModalInstance.hide();
                    Swal.fire({ icon: 'success', title: 'Guardado', text: 'Foto actualizada', timer: 1400, showConfirmButton: false });
                } catch (e) {
                    Swal.fire('Error', e && e.message ? e.message : 'No se pudo guardar la foto', 'error');
                }
            });
        }

        if (canGestionFoto) {
            const cameraModalEl = document.getElementById('cameraModal');
            if (cameraModalEl) {
                cameraModalEl.addEventListener('hidden.bs.modal', () => { stopCamera(); });
            }
        }

        if (iaIndicadoresSugeridos && !iaPanelBound) {
            iaPanelBound = true;
            iaIndicadoresSugeridos.addEventListener('change', (ev) => {
                const t = ev.target;
                if (!t || !t.classList) return;
                const isDescriptor = t.classList.contains('ia-descriptor-check');
                const isIndicador = t.classList.contains('ia-indicador-check');
                if (!isDescriptor && !isIndicador) return;
                const card = t.closest('.ia-descriptor-item') || t.closest('.ia-indicador-item');
                if (!card) return;
                const badge = card.querySelector('.ia-indicador-badge');
                if (!badge) return;
                if (t.checked) {
                    badge.className = 'badge text-bg-success ia-indicador-badge';
                    badge.textContent = isDescriptor ? 'Activado' : 'Seleccionado';
                    if (isIndicador) t.setAttribute('data-ia-accion', 'seleccionar');
                } else {
                    badge.className = 'badge text-bg-danger ia-indicador-badge';
                    badge.textContent = 'Desactivado';
                    if (isIndicador) t.setAttribute('data-ia-accion', 'desmarcar');
                }
            });
        }

        const observacionesRapidas = [
            'Participa activamente en la clase.',
            'Interrumpe el desarrollo de la clase y no respeta turnos de participación.',
            'No trae materiales de trabajo.',
            'Colabora con sus compañeros y apoya el trabajo en equipo.',
            'Mantiene una actitud respetuosa con sus compañeros y docentes.',
            'Llega tarde a clases y necesita mejorar su puntualidad.',
            'Usa el celular sin autorización durante la clase.',
            'Mantiene su espacio de trabajo limpio y ordenado.',
            'Se expresa con lenguaje inadecuado y requiere reforzar normas de convivencia.'
        ];

        const normalizeText = (t) => {
            return String(t || '')
                .toLowerCase()
                .normalize('NFD')
                .replace(/[\u0300-\u036f]/g, '')
                .replace(/[^a-z0-9\s]+/g, ' ')
                .replace(/\s+/g, ' ')
                .trim();
        };

        const capitalizeSentence = (t) => {
            const s = String(t || '').trim();
            if (!s) return '';
            const first = s.charAt(0).toUpperCase() + s.slice(1);
            return /[.!?]$/.test(first) ? first : `${first}.`;
        };

        const buildFallbackKeywords = (indicador) => {
            const stop = new Set([
                'el','la','los','las','un','una','unos','unas','de','del','al','a','y','o','u','en','por','para','con',
                'que','se','su','sus','es','son','ha','han','muy','mas','más','como','cuando','donde','dónde','sin','sobre',
                'hacia','entre','cada','todos','todas','si','sí','no','lo','le','les'
            ]);
            const raw = normalizeText(`${indicador?.descripcion || ''} ${indicador?.norma || ''}`);
            const parts = raw.split(' ').filter(w => w.length >= 4 && !stop.has(w));
            return Array.from(new Set(parts)).slice(0, 24);
        };

        const parseKeywords = (k) => {
            const raw = String(k || '').trim();
            if (!raw) return [];
            return raw
                .split(/[,;\n]+/g)
                .map(s => normalizeText(s))
                .map(s => s.trim())
                .filter(Boolean)
                .slice(0, 60);
        };

        const redactObservation = (original, selectedMeta) => {
            const txt = normalizeText(original);
            const positive = /(colabora|ayud|participa|respeta|puntual|ordenad|limpi|dialog)/.test(txt);
            const negative = /(interrump|grit|no\s+respeta|irrespet|burl|groser|tarde|atras|distraid|no\s+trae|sin\s+material|celular)/.test(txt);
            let base = capitalizeSentence(original);

            if (positive && !negative) {
                if (!/demostr(a|ó)|evidenc(a|ió)|reflej(a|ó)/i.test(base)) {
                    base = base.replace(/\.$/, ' demostrando una disposición positiva hacia el trabajo y la convivencia.');
                }
                return base;
            }
            if (negative && !positive) {
                if (!/requiere|necesita|debe/i.test(base)) {
                    base = base.replace(/\.$/, ' Requiere reforzar hábitos y normas de convivencia para mejorar su desempeño.');
                }
                return base;
            }
            return base;
        };

        const analyzeObservation = (texto, indicadores) => {
            const n = normalizeText(texto);
            const negTokens = [
                'no', 'nunca', 'jamas', 'interrumpe', 'interrumpio', 'grita', 'distraido', 'distraida', 'irrespetuoso',
                'burlas', 'groserias', 'tarde', 'atraso', 'ausenta', 'sin materiales', 'no trae', 'celular', 'desordenado', 'ensucia', 'dana'
            ];
            const hasNeg = negTokens.some(t => n.includes(t));

            const scored = (indicadores || []).map(ind => {
                const kws = parseKeywords(ind?.palabras_clave);
                const fallback = kws.length ? kws : buildFallbackKeywords(ind);
                let hits = 0;
                fallback.forEach(kw => {
                    if (!kw) return;
                    if (kw.length <= 2) return;
                    if (n.includes(kw)) hits += 1;
                });
                if (/respeta turnos|turnos|participacion/.test(n) && /respeta turnos|turnos|participacion/.test(normalizeText(ind?.descripcion || ''))) hits += 2;
                if (/interrump/.test(n) && /turnos|particip/.test(normalizeText(ind?.descripcion || ''))) hits += 2;
                if (/puntual|tarde|atras/.test(n) && /puntual|ingresa/.test(normalizeText(ind?.descripcion || ''))) hits += 2;
                if (/celular/.test(n) && /celular/.test(normalizeText(ind?.descripcion || ''))) hits += 3;
                if (/orden|limpi|basura|raya|dana/.test(n) && /orden|limpi|lugar|trabajo/.test(normalizeText(ind?.descripcion || ''))) hits += 2;
                if (/groser|lenguaje|insult|burl/.test(n) && /lenguaje|expresa/.test(normalizeText(ind?.descripcion || ''))) hits += 2;

                const polarity = hits > 0 ? (hasNeg ? 'desmarcar' : 'seleccionar') : 'ninguno';
                return {
                    id: ind?.id,
                    descripcion: ind?.descripcion || '',
                    norma: ind?.norma || '',
                    hits,
                    accion: polarity
                };
            });

            const sugeridos = scored
                .filter(s => s.hits > 0)
                .sort((a, b) => b.hits - a.hits)
                .slice(0, 6);

            const noSugeridos = scored
                .filter(s => s.hits === 0)
                .map(s => s.id)
                .filter(Boolean);

            const selectedMeta = sugeridos.map(s => ({ id: s.id, descripcion: s.descripcion, accion: s.accion, hits: s.hits }));
            const obs = redactObservation(texto, selectedMeta);
            const negativos = sugeridos.filter(s => s.accion === 'desmarcar').length;
            const positivos = sugeridos.filter(s => s.accion === 'seleccionar').length;
            const nota = negativos >= 3 ? 3.5 : negativos === 2 ? 4.5 : negativos === 1 ? 5.5 : positivos > 0 ? 6.8 : null;

            return {
                observacion_sugerida: obs,
                indicadores_sugeridos: sugeridos,
                indicadores_no_sugeridos: noSugeridos,
                nota_sugerida: nota
            };
        };

        const analizarConIABackend = async (texto) => {
            const asignaturaId = document.getElementById('asignatura_id_actual')?.value;
            const payload = {
                texto: String(texto || '').trim(),
                asignatura_id: asignaturaId ? parseInt(asignaturaId) : null
            };
            const resp = await fetch('ajax/evaluacion_ia_analizar.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify(payload)
            });
            const data = await resp.json().catch(() => null);
            if (!resp.ok || !data || data.error) {
                throw new Error((data && data.error) ? String(data.error) : 'Error al analizar con IA');
            }
            return data;
        };

        const renderIA = (resultado) => {
            iaUltimoResultado = resultado;
            iaSugerenciasJson = JSON.stringify(resultado || {});
            iaNotaSugerida = resultado && typeof resultado.nota_sugerida === 'number' ? resultado.nota_sugerida : null;
            if (iaNotaSugeridaEl) iaNotaSugeridaEl.textContent = iaNotaSugerida ? iaNotaSugerida.toFixed(1) : '—';
            if (iaFinal) iaFinal.value = resultado?.observacion_sugerida ? String(resultado.observacion_sugerida) : '';
            if (iaIndicadoresSugeridos) {
                if (Array.isArray(resultado?.descriptores_sugeridos)) {
                    const items = resultado.descriptores_sugeridos
                        .slice(0, 5)
                        .map(d => ({
                            id: parseInt(d?.id, 10),
                            indicador_id: parseInt(d?.indicador_id, 10),
                            descriptor: d?.descriptor || '',
                            indicador_descripcion: d?.indicador_descripcion || '',
                            indicador_norma: d?.indicador_norma || '',
                            score: (typeof d?.score === 'number' && Number.isFinite(d.score)) ? d.score : null
                        }))
                        .filter(d => Number.isFinite(d.id) && d.id > 0 && Number.isFinite(d.indicador_id) && d.indicador_id > 0);

                    iaIndicadoresSugeridos.innerHTML = items.length ? items.map(d => `
                        <div class="col-12 col-md-6">
                          <div class="border rounded p-2 d-flex align-items-start gap-2 ia-descriptor-item">
                            <div class="form-check form-switch mt-1">
                              <input class="form-check-input ia-descriptor-check" type="checkbox"
                                data-ia-descriptor-id="${d.id}"
                                data-ia-indicador-id="${d.indicador_id}">
                            </div>
                            <div class="flex-grow-1">
                              <div class="d-flex align-items-center justify-content-between gap-2">
                                <div class="fw-semibold">${d.descriptor || 'Descriptor'}</div>
                                <div class="d-flex align-items-center gap-2">
                                  ${typeof d.score === 'number' ? `<span class="badge text-bg-secondary">Confianza ${Math.round(d.score * 100)}%</span>` : ''}
                                  <span class="badge text-bg-danger ia-indicador-badge">Desactivado</span>
                                </div>
                              </div>
                              <div class="text-muted small">${d.indicador_descripcion || ''}</div>
                            </div>
                          </div>
                        </div>
                    `).join('') : '<div class="col-12 text-muted">No hay descriptores sugeridos para esta observación (sin coincidencia clara).</div>';

                    if (iaResultados) iaResultados.style.display = 'block';
                    iaUsada = true;
                    return;
                }

                const toIntIds = (arr) => Array.isArray(arr)
                    ? arr.map(v => parseInt(v, 10)).filter(v => Number.isFinite(v) && v > 0)
                    : [];
                const selIds = toIntIds(resultado?.indicadores_seleccionados);
                const deselIds = toIntIds(resultado?.indicadores_deseleccionados);

                const metaById = new Map();
                if (Array.isArray(indicadoresCache)) {
                    indicadoresCache.forEach(i => {
                        const id = parseInt(i?.id, 10);
                        if (!Number.isFinite(id) || id <= 0) return;
                        metaById.set(id, { descripcion: i?.descripcion || '', norma: i?.norma || '' });
                    });
                }

                let sugeridos = [];
                selIds.forEach(id => {
                    const m = metaById.get(id) || {};
                    sugeridos.push({ id, descripcion: m.descripcion || '', norma: m.norma || '', accion: 'seleccionar' });
                });
                deselIds.forEach(id => {
                    const m = metaById.get(id) || {};
                    sugeridos.push({ id, descripcion: m.descripcion || '', norma: m.norma || '', accion: 'desmarcar' });
                });

                if (!sugeridos.length && Array.isArray(resultado?.indicadores_resumen)) {
                    sugeridos = resultado.indicadores_resumen
                        .filter(s => s && s.accion && s.accion !== 'ninguno')
                        .map(s => ({
                            id: s.id,
                            descripcion: s.descripcion || '',
                            norma: s.norma || '',
                            accion: s.accion
                        }));
                } else if (!sugeridos.length && Array.isArray(resultado?.indicadores_sugeridos)) {
                    sugeridos = resultado.indicadores_sugeridos
                        .filter(s => s && s.id && s.accion)
                        .map(s => ({
                            id: parseInt(s.id, 10),
                            descripcion: s.descripcion || '',
                            norma: s.norma || '',
                            accion: s.accion
                        }))
                        .filter(s => Number.isFinite(s.id) && s.id > 0);
                } else {
                    sugeridos = sugeridos.sort((a, b) => (a.accion === b.accion ? a.id - b.id : (a.accion === 'desmarcar' ? -1 : 1)));
                }
                iaIndicadoresSugeridos.innerHTML = sugeridos.length ? sugeridos.map(s => {
                    const checked = s.accion !== 'desmarcar';
                    const badge = checked
                        ? '<span class="badge text-bg-success ia-indicador-badge">Seleccionado</span>'
                        : '<span class="badge text-bg-danger ia-indicador-badge">Desactivado</span>';
                    return `
                        <div class="col-12 col-md-6">
                          <div class="border rounded p-2 d-flex align-items-start gap-2 ia-indicador-item">
                            <div class="form-check form-switch mt-1">
                              <input class="form-check-input ia-indicador-check" type="checkbox" ${checked ? 'checked' : ''} data-ia-indicador-id="${s.id}" data-ia-accion="${checked ? 'seleccionar' : 'desmarcar'}">
                            </div>
                            <div class="flex-grow-1">
                              <div class="d-flex align-items-center justify-content-between gap-2">
                                <div class="fw-semibold">${s.descripcion || 'Indicador'}</div>
                                ${badge}
                              </div>
                              <div class="text-muted small">${s.norma || ''}</div>
                            </div>
                          </div>
                        </div>
                    `;
                }).join('') : '<div class="col-12 text-muted">No pude asociar indicadores con el texto. Ajusta la observación y vuelve a analizar.</div>';
            }
            if (iaResultados) iaResultados.style.display = 'block';
            iaUsada = true;
        };

        const aplicarSugerenciaIA = () => {
            const panelDescChecks = iaIndicadoresSugeridos ? iaIndicadoresSugeridos.querySelectorAll('.ia-descriptor-check') : [];
            if (panelDescChecks && panelDescChecks.length) {
                const indicadorIds = new Set();
                panelDescChecks.forEach(chk => {
                    const indicadorId = parseInt(chk.getAttribute('data-ia-indicador-id') || '', 10);
                    if (Number.isFinite(indicadorId) && indicadorId > 0) indicadorIds.add(indicadorId);
                });

                indicadorIds.forEach(indicadorId => {
                    const grupo = document.querySelector(`.descriptores-grupo[data-indicador-id="${indicadorId}"]`);
                    let boxes = grupo ? grupo.querySelectorAll('input.descriptor-check') : null;
                    if (!boxes || !boxes.length) {
                        boxes = document.querySelectorAll(`input.descriptor-check[data-indicador="${indicadorId}"]`);
                    }
                    if (!boxes || !boxes.length) return;
                    boxes.forEach(b => { b.checked = false; });
                });

                const firstByIndicador = new Map();
                panelDescChecks.forEach(chk => {
                    if (!chk.checked) return;
                    const descId = parseInt(chk.getAttribute('data-ia-descriptor-id') || '', 10);
                    if (!Number.isFinite(descId) || descId <= 0) return;
                    const original = document.getElementById(`descriptor_${descId}`);
                    if (!original) return;
                    original.checked = true;
                    const iid = parseInt(original.getAttribute('data-indicador') || '', 10);
                    if (Number.isFinite(iid) && iid > 0 && !firstByIndicador.has(iid)) firstByIndicador.set(iid, original);
                });

                indicadorIds.forEach(indicadorId => {
                    if (firstByIndicador.has(indicadorId)) return;
                    const grupo = document.querySelector(`.descriptores-grupo[data-indicador-id="${indicadorId}"]`);
                    const first = grupo ? grupo.querySelector('input.descriptor-check') : null;
                    if (first) firstByIndicador.set(indicadorId, first);
                });

                firstByIndicador.forEach(first => {
                    if (first) first.dispatchEvent(new Event('change', { bubbles: true }));
                });
                evaluacionesPendientes = true;
                if (notaFinalInput && !notaFinalTocada) {
                    const calc = parseFloat(document.getElementById('promedio-general')?.textContent || '');
                    if (Number.isFinite(calc)) notaFinalInput.value = (Math.round(calc * 10) / 10).toFixed(1);
                }
                return;
            }

            const panelChecks = iaIndicadoresSugeridos ? iaIndicadoresSugeridos.querySelectorAll('.ia-indicador-check') : [];
            if (panelChecks && panelChecks.length) {
                const aplicarAccion = (indicadorId, marcar) => {
                    const grupo = document.querySelector(`.descriptores-grupo[data-indicador-id="${indicadorId}"]`);
                    let boxes = grupo ? grupo.querySelectorAll('input.descriptor-check') : null;
                    if (!boxes || !boxes.length) {
                        boxes = document.querySelectorAll(`input.descriptor-check[data-indicador="${indicadorId}"]`);
                    }
                    if (!boxes || !boxes.length) return;
                    boxes.forEach(b => { b.checked = marcar; });
                    if (boxes[0]) {
                        boxes[0].dispatchEvent(new Event('change', { bubbles: true }));
                    }
                };
                panelChecks.forEach(chk => {
                    const indicadorId = parseInt(chk.getAttribute('data-ia-indicador-id') || '', 10);
                    if (!Number.isFinite(indicadorId) || indicadorId <= 0) return;
                    aplicarAccion(indicadorId, !!chk.checked);
                });
                evaluacionesPendientes = true;
                if (notaFinalInput && !notaFinalTocada) {
                    const calc = parseFloat(document.getElementById('promedio-general')?.textContent || '');
                    if (Number.isFinite(calc)) notaFinalInput.value = (Math.round(calc * 10) / 10).toFixed(1);
                }
                return;
            }

            const res = iaUltimoResultado || null;
            const seleccionados = Array.isArray(res?.indicadores_seleccionados) ? res.indicadores_seleccionados.map(v => parseInt(v, 10)).filter(v => Number.isFinite(v) && v > 0) : [];
            const deseleccionados = Array.isArray(res?.indicadores_deseleccionados) ? res.indicadores_deseleccionados.map(v => parseInt(v, 10)).filter(v => Number.isFinite(v) && v > 0) : [];

            if (!seleccionados.length && !deseleccionados.length && Array.isArray(res?.indicadores_resumen)) {
                res.indicadores_resumen.forEach(s => {
                    const id = parseInt(s?.id, 10);
                    const accion = s?.accion;
                    if (!Number.isFinite(id) || id <= 0 || !accion) return;
                    if (accion === 'seleccionar') seleccionados.push(id);
                    if (accion === 'desmarcar') deseleccionados.push(id);
                });
            }
            if (!seleccionados.length && !deseleccionados.length && Array.isArray(res?.indicadores_sugeridos)) {
                res.indicadores_sugeridos.forEach(s => {
                    const id = parseInt(s?.id, 10);
                    const accion = s?.accion;
                    if (!Number.isFinite(id) || id <= 0 || !accion) return;
                    if (accion === 'seleccionar') seleccionados.push(id);
                    if (accion === 'desmarcar') deseleccionados.push(id);
                });
            }

            if (seleccionados.length || deseleccionados.length) {
                const aplicarAccion = (indicadorId, marcar) => {
                    const grupo = document.querySelector(`.descriptores-grupo[data-indicador-id="${indicadorId}"]`);
                    let boxes = grupo ? grupo.querySelectorAll('input.descriptor-check') : null;
                    if (!boxes || !boxes.length) {
                        boxes = document.querySelectorAll(`input.descriptor-check[data-indicador="${indicadorId}"]`);
                    }
                    if (!boxes || !boxes.length) return;
                    boxes.forEach(b => { b.checked = marcar; });
                    if (boxes[0]) {
                        boxes[0].dispatchEvent(new Event('change', { bubbles: true }));
                    }
                };
                seleccionados.forEach(id => aplicarAccion(id, true));
                deseleccionados.forEach(id => aplicarAccion(id, false));
                evaluacionesPendientes = true;
                if (notaFinalInput && !notaFinalTocada) {
                    const calc = parseFloat(document.getElementById('promedio-general')?.textContent || '');
                    if (Number.isFinite(calc)) notaFinalInput.value = (Math.round(calc * 10) / 10).toFixed(1);
                }
                return;
            }

            const checks = document.querySelectorAll('.ia-indicador-check');
            if (!checks.length) return;

            checks.forEach(chk => {
                if (!chk.checked) return;
                const indicadorId = chk.getAttribute('data-ia-indicador-id');
                const accion = chk.getAttribute('data-ia-accion');
                if (!indicadorId || !accion) return;

                const grupo = document.querySelector(`.descriptores-grupo[data-indicador-id="${indicadorId}"]`);
                if (!grupo) return;
                const boxes = grupo.querySelectorAll('input.descriptor-check');
                if (!boxes.length) return;

                const marcar = accion === 'seleccionar';
                boxes.forEach(b => { b.checked = marcar; });
                calcularNota(boxes[0]);
            });
            evaluacionesPendientes = true;
            if (notaFinalInput && !notaFinalTocada) {
                const calc = parseFloat(document.getElementById('promedio-general')?.textContent || '');
                if (Number.isFinite(calc)) notaFinalInput.value = (Math.round(calc * 10) / 10).toFixed(1);
            }
        };

        if (iaQuickSelect) {
            observacionesRapidas.forEach(o => {
                const opt = document.createElement('option');
                opt.value = o;
                opt.textContent = o;
                iaQuickSelect.appendChild(opt);
            });
        }

        if (btnIAQuickUse && iaQuickSelect && iaOriginal) {
            btnIAQuickUse.addEventListener('click', () => {
                const v = String(iaQuickSelect.value || '').trim();
                if (!v) return;
                iaOriginal.value = v;
                if (btnAnalizarIA) btnAnalizarIA.click();
            });
        }
        if (iaQuickSelect && iaOriginal) {
            iaQuickSelect.addEventListener('change', () => {
                const v = String(iaQuickSelect.value || '').trim();
                if (!v) return;
                iaOriginal.value = v;
                if (btnAnalizarIA) btnAnalizarIA.click();
            });
        }

        const setupDictado = () => {
            if (!btnDictarObservacion || !iaOriginal) return;
            const Rec = window.SpeechRecognition || window.webkitSpeechRecognition;
            if (!Rec) {
                btnDictarObservacion.disabled = true;
                return;
            }
            let recognition = null;
            let listening = false;

            const stop = () => {
                listening = false;
                try { recognition && recognition.stop(); } catch (e) {}
                btnDictarObservacion.classList.remove('btn-danger');
                btnDictarObservacion.classList.add('btn-outline-secondary');
                btnDictarObservacion.innerHTML = '<i class="bi bi-mic"></i> Dictar observación';
            };

            const start = () => {
                recognition = new Rec();
                recognition.lang = 'es-CL';
                recognition.interimResults = false;
                recognition.maxAlternatives = 1;
                recognition.onstart = () => {
                    listening = true;
                    btnDictarObservacion.classList.remove('btn-outline-secondary');
                    btnDictarObservacion.classList.add('btn-danger');
                    btnDictarObservacion.innerHTML = '<i class="bi bi-mic-fill"></i> Escuchando…';
                };
                recognition.onerror = () => stop();
                recognition.onend = () => stop();
                recognition.onresult = (event) => {
                    const t = event?.results?.[0]?.[0]?.transcript ? String(event.results[0][0].transcript).trim() : '';
                    if (!t) return;
                    iaOriginal.value = t;
                };
                try { recognition.start(); } catch (e) { stop(); }
            };

            btnDictarObservacion.addEventListener('click', () => {
                if (listening) stop();
                else start();
            });
        };

        setupDictado();

        if (btnAnalizarIA) {
            btnAnalizarIA.addEventListener('click', async () => {
                const t = iaOriginal ? String(iaOriginal.value || '').trim() : '';
                if (!t) {
                    Swal.fire('Falta observación', 'Escribe o dicta una observación para analizar.', 'info');
                    return;
                }
                btnAnalizarIA.disabled = true;
                const originalHtml = btnAnalizarIA.innerHTML;
                btnAnalizarIA.innerHTML = '<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span> Analizando...';
                try {
                    const r = await analizarConIABackend(t);
                    renderIA(r);
                } catch (e) {
                    const r = analyzeObservation(t, indicadoresCache);
                    renderIA(r);
                } finally {
                    btnAnalizarIA.innerHTML = originalHtml;
                    btnAnalizarIA.disabled = false;
                }
            });
        }

        if (btnIAAplicarSugerencia) {
            btnIAAplicarSugerencia.addEventListener('click', aplicarSugerenciaIA);
        }

        // Función para cargar asignaturas según el curso seleccionado
        curso.addEventListener('change', function() {
            const cursoId = this.value;
            const asignaturaSelect = document.getElementById('asignatura');
            const tbody = document.getElementById('lista-alumnos-asignatura');
            
            if (!cursoId) {
                asignaturaSelect.innerHTML = '<option value="">Primero seleccione un curso</option>';
                asignaturaSelect.disabled = true;
                mes.disabled = true;
                if (tbody) tbody.innerHTML = '<tr><td colspan="5" class="text-center">Seleccione un curso, una asignatura y un mes para ver los estudiantes</td></tr>';
                return;
            }

            asignaturaSelect.innerHTML = '<option value="">Cargando asignaturas...</option>';
            asignaturaSelect.disabled = true;
            mes.disabled = true;
            if (tbody) tbody.innerHTML = '<tr><td colspan="5" class="text-center">Seleccione una asignatura y un mes para ver los estudiantes</td></tr>';

            fetch('tbl_notas.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: `curso_id=${cursoId}&profesor_id=${profesorId}`
            })
            .then(response => response.json())
            .then(data => {
                asignaturaSelect.innerHTML = '<option value="">Seleccione una asignatura</option>';
                
                if (Array.isArray(data)) {
                    data.forEach(asignatura => {
                        const option = document.createElement('option');
                        option.value = asignatura.id_asignatura;
                        option.textContent = asignatura.nombre;
                        asignaturaSelect.appendChild(option);
                    });
                }
                
                asignaturaSelect.disabled = false;
            })
            .catch(error => {
                console.log('Error:', error);
                asignaturaSelect.innerHTML = '<option value="">Error al cargar asignaturas</option>';
                asignaturaSelect.disabled = false;
            });
        });

        // Función para manejar cambio de asignatura
        asignatura.addEventListener('change', function() {
            mes.disabled = !this.value;
            const tbody = document.getElementById('lista-alumnos-asignatura');
            if (!this.value) {
                if (tbody) tbody.innerHTML = '<tr><td colspan="5" class="text-center">Seleccione una asignatura</td></tr>';
                return;
            }
            if (!mes.value) {
                if (tbody) tbody.innerHTML = '<tr><td colspan="5" class="text-center">Seleccione un mes</td></tr>';
                return;
            }
            cargarEstudiantesPorAsignatura();
        });

        // Función para manejar cambio de mes
        mes.addEventListener('change', function() {
            const tbody = document.getElementById('lista-alumnos-asignatura');
            if (!curso.value) {
                if (tbody) tbody.innerHTML = '<tr><td colspan="5" class="text-center">Seleccione un curso</td></tr>';
                return;
            }
            if (!asignatura.value) {
                if (tbody) tbody.innerHTML = '<tr><td colspan="5" class="text-center">Seleccione una asignatura</td></tr>';
                return;
            }
            if (!this.value) {
                if (tbody) tbody.innerHTML = '<tr><td colspan="5" class="text-center">Seleccione un mes</td></tr>';
                return;
            }
            cargarEstudiantesPorAsignatura();
        });

        // Función para cargar estudiantes según los filtros seleccionados
        function cargarEstudiantesPorAsignatura() {
            const cursoId = curso.value;
            const asignaturaId = asignatura.value;
            const mesActual = mes.value;
            const tbody = document.getElementById('lista-alumnos-asignatura');

            if (!cursoId || !asignaturaId || !mesActual) {
                if (tbody) tbody.innerHTML = '<tr><td colspan="5" class="text-center">Seleccione un curso, una asignatura y un mes para ver los estudiantes</td></tr>';
                return;
            }

            if (estudiantesFetchController) {
                try { estudiantesFetchController.abort(); } catch (e) {}
            }
            estudiantesFetchController = (typeof AbortController !== 'undefined') ? new AbortController() : null;
            const reqId = ++estudiantesReqId;
            if (tbody) tbody.innerHTML = '<tr><td colspan="5" class="text-center">Cargando estudiantes...</td></tr>';

            fetch('obtener_estudiantes_por_asignatura.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: `curso_id=${cursoId}&asignatura_id=${asignaturaId}&mes=${mesActual}`,
                signal: estudiantesFetchController ? estudiantesFetchController.signal : undefined
            })
            .then(response => response.json())
            .then(data => {
                if (reqId !== estudiantesReqId) return;
                
                if (data.message) {
                    tbody.innerHTML = `<tr><td colspan="7" class="text-center">${data.message}</td></tr>`;
                    estudiantesLista = [];
                    return;
                }
                
                if (data.error) {
                    tbody.innerHTML = `<tr><td colspan="7" class="text-center">Error: ${data.error}</td></tr>`;
                    estudiantesLista = [];
                    return;
                }
                
                estudiantesLista = data.map(est => ({
                    id: est.id_alumno,
                    nombre: `${est.apellidos}, ${est.nombres}`,
                    nota: est.nota,
                    estado: parseInt(est.estado, 10),
                    asincronico: parseInt(est.asincronico, 10),
                    foto_url: (est && typeof est.foto_url === 'string') ? est.foto_url : ''
                }));
                
                tbody.innerHTML = data.map((estudiante, index) => {
                    const isActivo = parseInt(estudiante.estado, 10) === 1;
                    const isAsincronico = parseInt(estudiante.asincronico, 10) === 1;

                    let rowClass = '';
                    let nameHtml = `${estudiante.apellidos}, ${estudiante.nombres}`;
                    let btnText = 'Evaluar';
                    let btnClass = 'btn-primary';
                    let btnDisabled = false;
                    let tooltipTitle = 'Sin evaluar';

                    if (!isActivo) {
                        rowClass = 'table-secondary text-muted';
                        nameHtml = `<span class="text-danger text-decoration-line-through">${estudiante.apellidos}, ${estudiante.nombres}</span> <span class="badge bg-danger ms-1">Deshabilitado</span>`;
                        btnText = 'Deshabilitado';
                        btnClass = 'btn-secondary';
                        btnDisabled = true;
                        tooltipTitle = 'Estudiante deshabilitado';
                    } else if (isAsincronico) {
                        nameHtml = `${estudiante.apellidos}, ${estudiante.nombres} <span class="badge bg-warning text-dark ms-1"><i class="bi bi-laptop"></i> Asincrónico</span>`;
                        btnText = 'Asincrónico';
                        btnClass = 'btn-outline-warning text-dark';
                        btnDisabled = true;
                        tooltipTitle = 'Estudiante asincrónico (no rinde evaluaciones actitudinales)';
                    } else if (estudiante.nota) {
                        btnText = 'Evaluado';
                        btnClass = 'btn-success';
                        tooltipTitle = 'Evaluado - Promedio: ' + estudiante.nota;
                    }

                    const fotoSrc = (estudiante.foto_url && estudiante.foto_url.trim() !== '')
                        ? (estudiante.foto_url.startsWith('http') || estudiante.foto_url.startsWith('/') ? estudiante.foto_url : 'uploads/' + estudiante.foto_url)
                        : 'assets/images/user/user_1.png';

                    return `
                        <tr class="${rowClass}">
                            <td class="fw-bold text-muted">${index + 1}</td>
                            <td class="text-center">
                                <img src="${fotoSrc}"
                                     alt="Foto"
                                     class="rounded-circle cursor-pointer img-thumbnail visor-foto-trigger"
                                     style="width: 40px; height: 40px; object-fit: cover;"
                                     data-nombre="${estudiante.apellidos}, ${estudiante.nombres}"
                                     data-foto="${fotoSrc}"
                                     title="Haga clic para ampliar"
                                     onerror="this.src='assets/images/user/user_1.png'">
                            </td>
                            <td>${nameHtml}</td>
                            <td>${estudiante.nombre_asignatura}</td>
                            <td>${estudiante.nombre_mes}</td>
                            <td>${estudiante.nota ? estudiante.nota : '-'}</td>
                            <td>
                                <button type="button"
                                    class="btn ${btnClass} btn-sm btn-evaluar"
                                    data-guide="boton-evaluar-estudiante"
                                    data-id-alumno="${estudiante.id_alumno}"
                                    data-nombre-alumno="${estudiante.apellidos}, ${estudiante.nombres}"
                                    data-asignatura-id="${asignaturaId}"
                                    data-mes="${mesActual}"
                                    data-bs-toggle="tooltip"
                                    title="${tooltipTitle}"
                                    ${btnDisabled ? 'disabled' : ''}>
                                    <i class="bi bi-pencil-square"></i>
                                    ${btnText}
                                </button>
                            </td>
                        </tr>
                    `;
                }).join('');
                
                // Agregar event listeners a los botones de evaluar
                document.querySelectorAll('.btn-evaluar').forEach(btn => {
                    if (!btn.disabled) {
                        btn.addEventListener('click', function() {
                            const alumnoId = this.getAttribute('data-id-alumno');
                            const nombreAlumno = this.getAttribute('data-nombre-alumno');
                            const asignaturaId = this.getAttribute('data-asignatura-id');
                            const mes = this.getAttribute('data-mes');
                            const evaluacionPrevia = this.classList.contains('btn-success');
                            
                            abrirModalEvaluacion(alumnoId, nombreAlumno, asignaturaId, mes, evaluacionPrevia);
                        });
                    }
                });
                
                reinicializarTooltips();
            })
            .catch(error => {
                if (error && (error.name === 'AbortError' || error.code === 20)) return;
                console.error('Error:', error);
                document.getElementById('lista-alumnos-asignatura').innerHTML = 
                    '<tr><td colspan="5" class="text-center">Error al cargar los estudiantes</td></tr>';
            });
        }

        function reinicializarTooltips() {
            document.querySelectorAll('[data-bs-toggle="tooltip"]').forEach((el) => {
                const instance = bootstrap.Tooltip.getInstance(el);
                if (instance) instance.dispose();

                const trigger = el.getAttribute('data-bs-trigger');
                const options = { container: 'body' };
                if (trigger) options.trigger = trigger;
                new bootstrap.Tooltip(el, options);
            });
        }

        // Función para actualizar los botones de navegación
        function actualizarBotonesNavegacion() {
            // Botón Anterior
            if (indiceActual > 0) {
                btnAnteriorEstudiante.style.display = 'inline-block';
                btnAnteriorEstudiante.setAttribute('title', `Anterior: ${estudiantesLista[indiceActual - 1].nombre}`);
            } else {
                btnAnteriorEstudiante.style.display = 'none';
            }
            
            // Botón Siguiente
            if (indiceActual < estudiantesLista.length - 1) {
                btnSiguienteEstudiante.style.display = 'inline-block';
                btnSiguienteEstudiante.setAttribute('title', `Siguiente: ${estudiantesLista[indiceActual + 1].nombre}`);
            } else {
                btnSiguienteEstudiante.style.display = 'none';
            }
        }

        // Función para resetear el botón Guardar
        function resetearBotonGuardar() {
            const btnGuardar = document.getElementById('btnGuardarNotas');
            btnGuardar.className = 'btn btn-primary';
            btnGuardar.innerHTML = '<i class="bi bi-save"></i> Guardar';
            btnGuardar.disabled = false;
        }

        // Evento para abrir el visor ampliado de fotos (tanto en la tabla como en el modal de evaluación)
        $(document).on('click', '.visor-foto-trigger, #foto-estudiante-modal', function() {
            const nombre = $(this).data('nombre') || document.getElementById('nombre-estudiante-modal').textContent || 'Estudiante';
            const fotoSrc = $(this).data('foto') || $(this).attr('src') || 'assets/images/user/user_1.png';

            document.getElementById('visorFotoNombre').textContent = 'Fotografía: ' + nombre;
            const visorImg = document.getElementById('visorFotoImg');
            visorImg.src = fotoSrc;
            visorImg.onerror = function() { this.src = 'assets/images/user/user_1.png'; };

            const modalVisor = new bootstrap.Modal(document.getElementById('modalVisorFoto'));
            modalVisor.show();
        });

        // Función para abrir el modal de evaluación
        function abrirModalEvaluacion(alumnoId, nombreAlumno, asignaturaId, mes, evaluacionPrevia) {
            resetearBotonGuardar(); // Agregar esta línea
            if (!alumnoId || !asignaturaId || !mes) {
                Swal.fire('Error', 'Faltan parámetros requeridos para abrir la evaluación', 'error');
                return;
            }
            
            // Encontrar el índice actual del estudiante en la lista
            indiceActual = estudiantesLista.findIndex(est => est.id == alumnoId);
            if (indiceActual === -1) {
                Swal.fire('Error', 'No se pudo encontrar el estudiante en la lista', 'error');
                return;
            }
            
            // Actualizar visibilidad y tooltips de los botones de navegación
            actualizarBotonesNavegacion();
            
            document.getElementById('nombre-estudiante-modal').textContent = nombreAlumno;
            document.getElementById('alumno_id_actual').value = alumnoId;
            document.getElementById('asignatura_id_actual').value = asignaturaId;
            document.getElementById('mes_actual').value = mes;
            syncFotoDesdeLista(alumnoId);

            indicadoresCache = [];
            iaUsada = false;
            iaSugerenciasJson = '';
            iaNotaSugerida = null;
            iaUltimoResultado = null;
            if (iaOriginal) iaOriginal.value = '';
            if (iaFinal) iaFinal.value = '';
            if (iaNotaSugeridaEl) iaNotaSugeridaEl.textContent = '—';
            if (iaIndicadoresSugeridos) iaIndicadoresSugeridos.innerHTML = '';
            if (iaResultados) iaResultados.style.display = 'none';
            
            // Alerta mejorada con nombre del estudiante
            if (evaluacionPrevia) {
                Swal.fire({
                    title: 'Evaluación Existente',
                    text: `El/la estudiante ${nombreAlumno} ya fue evaluado/a. ¿Desea editar la evaluación?`,
                    icon: 'question',
                    showCancelButton: true,
                    confirmButtonText: 'Sí, editar',
                    cancelButtonText: 'Cancelar'
                }).then((result) => {
                    if (result.isConfirmed) {
                        continuarAbrirModal(alumnoId, asignaturaId, mes, evaluacionPrevia);
                    }
                });
            } else {
                continuarAbrirModal(alumnoId, asignaturaId, mes, evaluacionPrevia);
            }
        }

        function continuarAbrirModal(alumnoId, asignaturaId, mes, evaluacionPrevia) {
            cargarIndicadores(alumnoId, asignaturaId, mes, evaluacionPrevia);
            
            reinicializarTooltips();
        }

        // Función para cargar los indicadores en el modal
        function cargarIndicadores(alumnoId, asignaturaId, mes, evaluacionPrevia) {
            if (!asignaturaId) {
                Swal.fire('Error', 'No se ha seleccionado una asignatura', 'error');
                return;
            }

            fetch('obtener_indicadores.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: `asignatura_id=${asignaturaId}&alumno_id=${alumnoId}&mes=${mes}`
            })
            .then(response => {
                if (!response.ok) {
                    throw new Error('Error en la respuesta del servidor');
                }
                return response.json();
            })
            .then(indicadores => {
                if (indicadores.error) {
                    throw new Error(indicadores.error);
                }
                
                // Obtener evaluación existente si hay
                if (evaluacionPrevia) {
                    return fetch('obtener_evaluacion.php', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/x-www-form-urlencoded',
                        },
                        body: `alumno_id=${alumnoId}&asignatura_id=${asignaturaId}&mes=${mes}`
                    })
                    .then(r => r.json())
                    .then(evaluacionExistente => {
                        return { indicadores, evaluacionExistente };
                    });
                }
                return { indicadores, evaluacionExistente: null };
            })
            .then(({ indicadores, evaluacionExistente }) => {
                indicadoresCache = Array.isArray(indicadores) ? indicadores : [];
                let html = '<div class="row">';
                const columnas = [[], [], []];
                let colActual = 0;
                
                // Verificar si indicadores es un array
                if (!Array.isArray(indicadores)) {
                    throw new Error('Los indicadores no están en el formato esperado');
                }
                
                indicadores.forEach(function(indicador) {
                    columnas[colActual].push(indicador);
                    colActual = (colActual + 1) % 3;
                });
                
                columnas.forEach(function(columna) {
                    html += `
                        <div class="col-md-4">
                            ${columna.map(indicador => {
                                const notaIndicadorId = `nota-indicador-${indicador.id}`;
                                return `
                                <div class="card mb-3">
                                    <div class="card-header bg-primary text-white">
                                        <h6 class="mb-0" data-bs-toggle="tooltip" 
                                            title="${indicador.norma || ''}">
                                            ${indicador.descripcion || 'Indicador sin descripción'}
                                        </h6>
                                    </div>
                                    <div class="card-body">
                                        <small class="text-muted d-block mb-2">
                                            ${indicador.norma || ''}
                                        </small>
                                        <input type="hidden" name="indicador_id" 
                                               value="${indicador.id}">
                                        <div class="descriptores-grupo" 
                                             data-total-descriptores="${indicador.descriptores ? indicador.descriptores.length : 0}"
                                             data-indicador-id="${indicador.id}">
                                            ${indicador.descriptores ? indicador.descriptores.map(descriptor => {
                                                const estaChecked = evaluacionExistente 
                                                    ? (evaluacionExistente.descriptores && evaluacionExistente.descriptores[descriptor.id] === 1)
                                                    : true;
                                                return `
                                                    <div class="form-group mb-2">
                                                        <div class="d-flex align-items-center justify-content-between gap-2">
                                                            <div class="form-check mb-0">
                                                                <input type="checkbox" 
                                                                    class="form-check-input descriptor-check" 
                                                                    id="descriptor_${descriptor.id}" 
                                                                    value="${descriptor.id}"
                                                                    data-indicador="${indicador.id}"
                                                                    data-porcentaje="${(descriptor.porcentaje !== undefined && descriptor.porcentaje !== null) ? descriptor.porcentaje : ''}"
                                                                    data-original-state="${estaChecked ? '1' : '0'}"
                                                                    ${estaChecked ? 'checked' : ''}>
                                                                <label class="form-check-label" 
                                                                    for="descriptor_${descriptor.id}">
                                                                    ${descriptor.descriptor || 'Descriptor sin descripción'}
                                                                </label>
                                                            </div>
                                                            <span class="text-muted small descriptor-porcentaje" data-descriptor-id="${descriptor.id}">0%</span>
                                                        </div>
                                                    </div>
                                                `;
                                            }).join('') : 'No hay descriptores disponibles'}
                                        </div>
                                        <div class="text-muted small mt-2">
                                            Total indicador: <span class="indicador-total">0%</span>
                                        </div>
                                        <div class="mt-3">
                                            <strong>Nota: </strong>
                                            <span class="nota-indicador" id="${notaIndicadorId}">0.0</span>
                                        </div>
                                    </div>
                                </div>
                                `;
                            }).join('')}
                        </div>
                    `;
                });
                
                html += '</div>';
                
                document.getElementById('indicadores-container').innerHTML = html;

                if (evaluacionExistente) {
                    const o1 = evaluacionExistente.observacion_original ? String(evaluacionExistente.observacion_original) : '';
                    const o2 = evaluacionExistente.observacion_final ? String(evaluacionExistente.observacion_final) : '';
                    const used = !!(evaluacionExistente.observacion_ia && parseInt(evaluacionExistente.observacion_ia, 10) === 1);
                    if (iaOriginal) iaOriginal.value = o1;
                    if (iaFinal) iaFinal.value = o2;
                    iaUsada = used;
                    iaSugerenciasJson = evaluacionExistente.ia_sugerencias_json ? String(evaluacionExistente.ia_sugerencias_json) : '';
                    iaNotaSugerida = evaluacionExistente.ia_nota_sugerida ? parseFloat(String(evaluacionExistente.ia_nota_sugerida).replace(',', '.')) : null;
                    if ((o1 || o2) && iaResultados) iaResultados.style.display = 'block';
                    if (iaNotaSugeridaEl) iaNotaSugeridaEl.textContent = evaluacionExistente.ia_nota_sugerida ? String(evaluacionExistente.ia_nota_sugerida) : '—';
                }
                
                reinicializarTooltips();
                
                // Configurar event listeners para los checkboxes
                document.querySelectorAll('.descriptor-check').forEach(checkbox => {
                    checkbox.addEventListener('change', function() {
                        calcularNota(this);
                        evaluacionesPendientes = true;
                    });
                });

                document.querySelectorAll('.descriptores-grupo').forEach(grupo => {
                    const first = grupo.querySelector('input.descriptor-check');
                    if (first) calcularNota(first);
                });

                const promedioGeneralElement = document.getElementById('promedio-general');
                if (promedioGeneralElement && evaluacionExistente && evaluacionExistente.promedio_calculado) {
                    promedioGeneralElement.textContent = String(evaluacionExistente.promedio_calculado);
                }
                if (notaFinalInput) {
                    if (evaluacionExistente && evaluacionExistente.promedio_final) {
                        notaFinalInput.value = String(evaluacionExistente.promedio_final);
                        notaFinalTocada = true;
                    } else {
                        const calc = parseFloat(document.getElementById('promedio-general')?.textContent || '7.0');
                        notaFinalInput.value = (Math.round(calc * 10) / 10).toFixed(1);
                        notaFinalTocada = false;
                    }
                }

                if (!modalNotasInstance) {
                    modalNotasInstance = new bootstrap.Modal(document.getElementById('modalNotas'));
                }
                modalNotasInstance.show();
            })
            .catch(error => {
                console.error('Error al cargar indicadores:', error);
                Swal.fire('Error', 'Error al cargar los indicadores: ' + error.message, 'error');
            });
        }

        // Función para calcular la nota de un indicador
        function calcularNota(checkbox) {
            const grupoDescriptores = checkbox.closest('.descriptores-grupo');
            if (!grupoDescriptores) {
                console.error('No se encontró el grupo de descriptores');
                return;
            }

            const boxes = Array.from(grupoDescriptores.querySelectorAll('input.descriptor-check'));
            const n = boxes.length;
            const baseCents = n > 0 ? Math.floor(10000 / n) : 0;
            let resto = n > 0 ? (10000 - (baseCents * n)) : 0;
            const pcts = boxes.map(() => {
                const add = resto > 0 ? 1 : 0;
                if (resto > 0) resto -= 1;
                return (baseCents + add) / 100;
            });

            const fmtPct = (v) => {
                const s = (Math.round(v * 100) / 100).toFixed(2);
                return s.replace(/\.00$/, '').replace(/(\.\d)0$/, '$1') + '%';
            };

            let totalPct = 0;
            let selectedPct = 0;
            boxes.forEach((b, i) => {
                const pct = pcts[i] ?? 0;
                totalPct += pct;
                b.dataset.porcentaje = String(pct);
                const did = b.value ? String(b.value) : '';
                const pctEl = did ? grupoDescriptores.querySelector(`.descriptor-porcentaje[data-descriptor-id="${did}"]`) : null;
                if (pctEl) pctEl.textContent = fmtPct(pct);
                if (b.checked) selectedPct += pct;
            });

            const cardBody = grupoDescriptores.closest('.card-body') || grupoDescriptores.parentElement;
            const totalEl = cardBody ? cardBody.querySelector('.indicador-total') : null;
            if (totalEl) totalEl.textContent = fmtPct(totalPct);

            const nota = n > 0 ? (1.0 + ((selectedPct / 100) * 6.0)) : 7.0;
            const notaRedondeada = Math.round(nota * 10) / 10;

            const notaIndicadorElement = cardBody ? cardBody.querySelector('.nota-indicador') : null;
            if (notaIndicadorElement) notaIndicadorElement.textContent = notaRedondeada.toFixed(1);

            actualizarPromedio();
        }

        // Función para actualizar el promedio general
        function actualizarPromedio() {
            const notas = [...document.querySelectorAll('.nota-indicador')]
                .map(span => {
                    if (span && span.textContent) {
                        return parseFloat(span.textContent) || 0;
                    }
                    return 0;
                });
            
            const promedioGeneralElement = document.getElementById('promedio-general');
            if (!promedioGeneralElement) {
                console.error('No se encontró el elemento para mostrar el promedio general');
                return;
            }
            
            if (notas.length === 0) {
                promedioGeneralElement.textContent = '7.0';
                return;
            }
            
            const promedio = notas.reduce((a, b) => a + b, 0) / notas.length;
            const promedioRedondeado = Math.round(promedio * 10) / 10;
            
            promedioGeneralElement.textContent = promedioRedondeado.toFixed(1);
            if (notaFinalInput && !notaFinalTocada) {
                notaFinalInput.value = promedioRedondeado.toFixed(1);
            }
        }

        // Función para guardar las notas - VERSIÓN CORREGIDA
        function guardarNotas() {
            const alumnoId = document.getElementById('alumno_id_actual').value;
            const asignaturaId = document.getElementById('asignatura_id_actual').value;
            const mes = document.getElementById('mes_actual').value;
            const promedioCalculado = document.getElementById('promedio-general').textContent;
            
            if (!alumnoId || !asignaturaId || !mes) {
                Swal.fire('Error', 'Faltan datos necesarios para guardar la evaluación', 'error');
                return;
            }
            
            // Recopilar todos los descriptores sin verificar cambios
            const descriptores = [];
            
            document.querySelectorAll('.descriptor-check').forEach(checkbox => {
                if (checkbox && checkbox.value) {
                    const estadoActual = checkbox.checked ? 1 : 0;
                    
                    descriptores.push({
                        id_descriptor: checkbox.value,
                        estado: estadoActual
                    });
                }
            });
            
            // Proceder con el guardado siempre
            const obsOriginal = iaOriginal ? String(iaOriginal.value || '').trim() : '';
            const obsFinal = iaFinal ? String(iaFinal.value || '').trim() : '';
            const obsFinalToSave = obsFinal || obsOriginal;
            const calcNum = parseFloat(String(promedioCalculado || '').replace(',', '.'));
            let notaFinal = notaFinalInput ? parseFloat(String(notaFinalInput.value || '').replace(',', '.')) : NaN;
            if (!Number.isFinite(notaFinal)) notaFinal = calcNum;
            if (!Number.isFinite(notaFinal)) notaFinal = 7.0;
            notaFinal = Math.round(Math.min(7, Math.max(1, notaFinal)) * 10) / 10;

            const indicadoresFinal = { seleccionados: [], deseleccionados: [] };
            document.querySelectorAll('.descriptores-grupo').forEach(grupo => {
                const indicadorId = grupo.getAttribute('data-indicador-id');
                if (!indicadorId) return;
                const checked = grupo.querySelectorAll('input.descriptor-check:checked').length;
                const idNum = parseInt(indicadorId, 10);
                if (!Number.isFinite(idNum)) return;
                if (checked > 0) indicadoresFinal.seleccionados.push(idNum);
                else indicadoresFinal.deseleccionados.push(idNum);
            });
            indicadoresFinal.seleccionados = Array.from(new Set(indicadoresFinal.seleccionados)).sort((a, b) => a - b);
            indicadoresFinal.deseleccionados = Array.from(new Set(indicadoresFinal.deseleccionados)).sort((a, b) => a - b);

            const datos = {
                alumno_id: parseInt(alumnoId),
                curso_id: parseInt(document.getElementById('curso').value),
                asignatura_id: parseInt(asignaturaId),
                mes: mes,
                promedio_calculado: calcNum,
                promedio_final: notaFinal,
                descriptores: descriptores,
                observacion_original: obsOriginal,
                observacion_final: obsFinalToSave,
                observacion_ia: iaUsada ? 1 : 0,
                ia_sugerencias_json: iaSugerenciasJson,
                ia_nota_sugerida: iaNotaSugerida,
                ia_indicadores_final_json: JSON.stringify(indicadoresFinal)
            };

            fetch('guardar_evaluacion.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json'
                },
                body: JSON.stringify(datos)
            })
            .then(response => {
                if (!response.ok) {
                    throw new Error('Error en la respuesta del servidor');
                }
                return response.json();
            })
            .then(data => {
                if (data.success) {
                    // Actualizar los estados originales de los checkboxes
                    document.querySelectorAll('.descriptor-check').forEach(checkbox => {
                        if (checkbox) {
                            checkbox.setAttribute('data-original-state', checkbox.checked ? '1' : '0');
                        }
                    });
                    
                    evaluacionesPendientes = false;
                    
                    // Cambiar el botón Guardar a estado Evaluado
                    const btnGuardar = document.getElementById('btnGuardarNotas');
                    btnGuardar.className = 'btn btn-success';
                    btnGuardar.innerHTML = '<i class="bi bi-check"></i> Evaluado';
                    btnGuardar.disabled = true;
                    
                    Swal.fire({
                        icon: 'success',
                        title: 'Éxito',
                        text: 'Evaluación guardada exitosamente',
                        timer: 1500,
                        showConfirmButton: false
                    });
                    // modalNotasInstance.hide(); // Optional: close modal on save
                    
                    // Actualizar la tabla - usar un selector más específico
                    const botonEvaluar = document.querySelector(`button[data-id-alumno="${alumnoId}"]`);
                    if (botonEvaluar) {
                        const filaTabla = botonEvaluar.closest('tr');
                        
                        if (filaTabla) {
                            const celdaNota = filaTabla.querySelector('td:nth-child(4)');
                            
                            if (celdaNota) {
                                celdaNota.innerHTML = `<strong>${notaFinal.toFixed(1)}</strong>`;
                            }
                            
                            // Actualizar el botón
                            botonEvaluar.className = 'btn btn-success btn-sm btn-evaluar';
                            botonEvaluar.innerHTML = '<i class="bi bi-pencil-square"></i> Evaluado';
                            botonEvaluar.setAttribute('title', `Evaluado - Promedio: ${notaFinal.toFixed(1)}`);
                            
                            // Actualizar el objeto en estudiantesLista
                            const estudiante = estudiantesLista.find(e => e.id == alumnoId);
                            if (estudiante) {
                                estudiante.nota = notaFinal.toFixed(1);
                            }
                            
                            reinicializarTooltips();
                            
                            // Efecto visual de confirmación
                            filaTabla.style.transition = 'background-color 0.5s';
                            filaTabla.style.backgroundColor = '#e8f5e9';
                            setTimeout(() => {
                                filaTabla.style.backgroundColor = '';
                            }, 1000);
                        }
                    }
                } else {
                    alert('Error al guardar la evaluación: ' + (data.error || 'Error desconocido'));
                }
            })
            .catch(error => {
                console.error('Error:', error);
                alert('Error al guardar la evaluación: ' + error.message);
            });
        }

        // Función para mostrar alerta de estudiante deshabilitado
        function alertaEstudianteDeshabilitado() {
            alert('Este estudiante está deshabilitado y no puede ser evaluado.');
        }

        // Función para retroceder al estudiante anterior
        function retrocederAnterior() {
    if (evaluacionesPendientes) {
        if (confirm('Hay cambios sin guardar. ¿Desea guardar antes de retroceder?')) {
            guardarNotas();
            setTimeout(() => {
                if (!evaluacionesPendientes) {
                    if (indiceActual > 0) {
                        indiceActual--;
                        const anterior = estudiantesLista[indiceActual];
                        const asignaturaId = document.getElementById('asignatura').value;
                        const mes = document.getElementById('mes').value;
                        
                        // Buscar el botón correspondiente al estudiante para verificar si ya fue evaluado
                        const botonEstudiante = document.querySelector(`button[data-id-alumno="${anterior.id}"]`);
                        const evaluacionPrevia = botonEstudiante && botonEstudiante.classList.contains('btn-success');
                        
                        abrirModalEvaluacion(
                            anterior.id, 
                            anterior.nombre, 
                            asignaturaId, 
                            mes, 
                            evaluacionPrevia
                        );
                    }
                }
            }, 1000);
            return;
        }
    }
    
    if (indiceActual > 0) {
        indiceActual--;
        const anterior = estudiantesLista[indiceActual];
        const asignaturaId = document.getElementById('asignatura').value;
        const mes = document.getElementById('mes').value;
        
        // Buscar el botón correspondiente al estudiante para verificar si ya fue evaluado
        const botonEstudiante = document.querySelector(`button[data-id-alumno="${anterior.id}"]`);
        const evaluacionPrevia = botonEstudiante && botonEstudiante.classList.contains('btn-success');
        
        abrirModalEvaluacion(
            anterior.id, 
            anterior.nombre, 
            asignaturaId, 
            mes, 
            evaluacionPrevia
        );
    } else {
        alert('No hay estudiantes anteriores en la lista.');
    }
}

        // Obtener siguiente estudiante evaluable (activo y no asincrónico)
        function obtenerSiguienteEstudianteEvaluable(desdeIndice) {
            for (let i = desdeIndice + 1; i < estudiantesLista.length; i++) {
                const est = estudiantesLista[i];
                if (parseInt(est.estado, 10) === 1 && parseInt(est.asincronico, 10) !== 1) {
                    return { estudiante: est, indice: i };
                }
            }
            return null;
        }

        // Obtener anterior estudiante evaluable (activo y no asincrónico)
        function obtenerAnteriorEstudianteEvaluable(desdeIndice) {
            for (let i = desdeIndice - 1; i >= 0; i--) {
                const est = estudiantesLista[i];
                if (parseInt(est.estado, 10) === 1 && parseInt(est.asincronico, 10) !== 1) {
                    return { estudiante: est, indice: i };
                }
            }
            return null;
        }

        // Función para retroceder al anterior estudiante activo/no asincrónico
        function retrocederAnterior() {
            const anteriorRes = obtenerAnteriorEstudianteEvaluable(indiceActual);
            if (anteriorRes) {
                indiceActual = anteriorRes.indice;
                const anterior = anteriorRes.estudiante;
                const asignaturaId = document.getElementById('asignatura').value;
                const mes = document.getElementById('mes').value;
                
                const botonEstudiante = document.querySelector(`button[data-id-alumno="${anterior.id}"]`);
                const evaluacionPrevia = botonEstudiante && botonEstudiante.classList.contains('btn-success');
                
                abrirModalEvaluacion(
                    anterior.id,
                    anterior.nombre,
                    asignaturaId, 
                    mes, 
                    evaluacionPrevia
                );
            } else {
                Swal.fire({
                    icon: 'info',
                    title: 'Inicio alcanzado',
                    text: 'No hay más estudiantes activos anteriores en la lista.',
                    timer: 2000,
                    showConfirmButton: false
                });
            }
        }

        // Función para avanzar al siguiente estudiante activo/no asincrónico
        function avanzarSiguiente() {
            const ejecAvanzar = () => {
                const siguienteRes = obtenerSiguienteEstudianteEvaluable(indiceActual);
                if (siguienteRes) {
                    indiceActual = siguienteRes.indice;
                    const siguiente = siguienteRes.estudiante;
                    const asignaturaId = document.getElementById('asignatura').value;
                    const mes = document.getElementById('mes').value;

                    const botonEstudiante = document.querySelector(`button[data-id-alumno="${siguiente.id}"]`);
                    const evaluacionPrevia = botonEstudiante ? botonEstudiante.classList.contains('btn-success') : false;

                    abrirModalEvaluacion(
                        siguiente.id,
                        siguiente.nombre,
                        asignaturaId,
                        mes,
                        evaluacionPrevia
                    );
                } else {
                    if (modalNotasInstance) {
                        modalNotasInstance.hide();
                    }
                    Swal.fire({
                        icon: 'success',
                        title: 'Evaluaciones del curso finalizadas',
                        text: 'Se han recorrido todos los estudiantes activos disponibles en este curso y periodo.',
                        confirmButtonText: 'Aceptar'
                    });
                }
            };

            if (evaluacionesPendientes) {
                if (confirm('Hay cambios sin guardar. ¿Desea guardar antes de avanzar?')) {
                    guardarNotas();
                    setTimeout(() => {
                        if (!evaluacionesPendientes) {
                            ejecAvanzar();
                        }
                    }, 1000);
                    return;
                }
            }

            ejecAvanzar();
        }

        // Event listeners para los botones de navegación
        btnAnteriorEstudiante.addEventListener('click', (ev) => {
            const instance = bootstrap.Tooltip.getInstance(btnAnteriorEstudiante);
            if (instance) instance.hide();
            btnAnteriorEstudiante.blur();
            retrocederAnterior(ev);
        });
        btnSiguienteEstudiante.addEventListener('click', (ev) => {
            const instance = bootstrap.Tooltip.getInstance(btnSiguienteEstudiante);
            if (instance) instance.hide();
            btnSiguienteEstudiante.blur();
            avanzarSiguiente(ev);
        });

        // Event listener para el botón Guardar
        btnGuardarNotas.addEventListener('click', guardarNotas);
    });
    </script>

    <style>
        .modal-header {
            position: sticky;
            top: 0;
            z-index: 1051;
            background: #fff;
            border-bottom: 1px solid #dee2e6;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        select.form-control {
            border: none;
            border-bottom: 1px solid #ced4da;
            border-radius: 0;
        }

        select.form-control:focus {
            border-bottom: 2px solid #4680ff;
            box-shadow: none;
        }

        .bg-light {
            background-color: #f8f9fa !important;
        }

        .text-muted {
            color: #6c757d !important;
        }

        .btn-secondary.disabled {
            opacity: 0.65;
            cursor: not-allowed;
            background-color: #6c757d;
            border-color: #6c757d;
        }
        
        .card-header {
            cursor: pointer;
        }
        
        .nota-indicador {
            font-weight: bold;
            color: #4680ff;
        }
        
        .btn-evaluar {
            transition: all 0.3s ease;
        }
        
        .btn-evaluar:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(0,0,0,0.1);
        }

        .eval-header {
            display: flex;
            align-items: center;
            gap: 10px;
            min-width: 0;
        }

        .foto-estudiante {
            width: 50px;
            height: 50px;
            border-radius: 50%;
            object-fit: cover;
            box-shadow: 0 2px 6px rgba(0,0,0,.2);
            flex: 0 0 auto;
        }
        
        #btnAnteriorEstudiante, #btnSiguienteEstudiante {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 5px;
        }
        
        #btnCerrarModal {
            padding: 5px 10px;
            font-size: 1.2rem;
        }
    </style>
<?php include 'includes/footer.php'; ?>
