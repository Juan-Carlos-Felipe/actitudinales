<?php
require_once '../config/database.php';
require_once '../lib/tcpdf/tcpdf.php';

session_start();
if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    header('Content-Type: text/plain; charset=UTF-8');
    exit("Acceso no autorizado");
}

$alumno_id = isset($_GET['alumno_id']) ? (int)$_GET['alumno_id'] : 0;
$asignatura_id = isset($_GET['asignatura_id']) ? (int)$_GET['asignatura_id'] : 0;
$mes = isset($_GET['mes']) ? (int)$_GET['mes'] : 0;
$anio = isset($_GET['anio']) ? (int)$_GET['anio'] : null;

function act_fail(string $message, int $code = 400): void {
    http_response_code($code);
    header('Content-Type: text/plain; charset=UTF-8');
    exit($message);
}

function act_ensure_anio_lectivo_id_pdf(PDO $db, int $anio): ?int {
    if ($anio < 2000 || $anio > 2100) return null;
    ensureAnioLectivoSchema($db);
    $id = getAcademicYearId($db, $anio);
    if ($id) return $id;
    try {
        $stmt = $db->prepare("INSERT INTO anios_lectivos (anio, nombre, activo) VALUES (:anio, :nombre, 0)");
        $stmt->execute([':anio' => $anio, ':nombre' => (string)$anio]);
    } catch (Throwable $e) {
    }
    return getAcademicYearId($db, $anio);
}

if ($alumno_id <= 0 || $asignatura_id <= 0 || $mes < 1 || $mes > 12) {
    act_fail("Faltan parámetros requeridos");
}

try {
    $conexion = getDatabaseConnection();
    ensureIndicadoresDepartamentoSchema($conexion);
    $anioLectivoId = $anio ? act_ensure_anio_lectivo_id_pdf($conexion, $anio) : getActiveAcademicYearId($conexion);
    $hasMatriculasTable = dbTableExists($conexion, 'matriculas');
    $hasPcaAnio = dbColumnExists($conexion, 'profesor_curso_asignatura', 'id_anio_lectivo');

    // 1. Obtener la evaluación (base para curso y año real del informe)
    $query_eval = "
        SELECT id AS id_evaluacion, id_curso, promedio_final, NULL AS observaciones, fecha_evaluacion, anio
        FROM evaluaciones_alumnos
        WHERE id_alumno = :alumno_id
          AND id_asignatura = :asignatura_id
          AND mes = :mes
    ";
    if ($anio) {
        $query_eval .= " AND anio = :anio ";
    }
    $query_eval .= " ORDER BY anio DESC, fecha_evaluacion DESC LIMIT 1 ";
    $stmt_eval = $conexion->prepare($query_eval);
    $params_eval = [
        'alumno_id' => $alumno_id,
        'asignatura_id' => $asignatura_id,
        'mes' => $mes
    ];
    if ($anio) {
        $params_eval['anio'] = $anio;
    }
    $stmt_eval->execute($params_eval);
    $evaluacion = $stmt_eval->fetch(PDO::FETCH_ASSOC);

    if (!$evaluacion) {
        act_fail("No se ha registrado una evaluación para este estudiante en el mes seleccionado.");
    }

    $anio_usado = (int)($evaluacion['anio'] ?? ($anio ?: (int)date('Y')));
    $cursoIdEval = (int)($evaluacion['id_curso'] ?? 0);
    if ($cursoIdEval <= 0) {
        act_fail("No se encontró el curso asociado a la evaluación.");
    }

    if (!$anio || $anio === $anio_usado) {
        $anioLectivoId = act_ensure_anio_lectivo_id_pdf($conexion, $anio_usado) ?: $anioLectivoId;
    }

    $usarMatriculas = false;
    if ($anioLectivoId && $hasMatriculasTable) {
        $stmtMat = $conexion->prepare("SELECT 1 FROM matriculas WHERE id_alumno = :id_alumno AND id_anio_lectivo = :id_anio LIMIT 1");
        $stmtMat->execute([':id_alumno' => $alumno_id, ':id_anio' => $anioLectivoId]);
        $usarMatriculas = (bool)$stmtMat->fetchColumn();
    }

    // 2. Obtener información del estudiante, curso y docente del año (según evaluación)
    $query_info = "
        SELECT
            a.nombres, a.apellidos, a.rut,
            c.nombre as nombre_curso,
            asig.nombre as nombre_asignatura,
            p.nombres as nombre_profesor, p.apellidos as apellido_profesor,
            u_prof.email as email_profesor
        FROM alumnos a
        INNER JOIN cursos c ON c.id_curso = :curso_id
        INNER JOIN asignaturas asig ON asig.id_asignatura = :asignatura_id
        LEFT JOIN profesor_curso_asignatura pca
            ON pca.id_curso = c.id_curso
           AND pca.id_asignatura = asig.id_asignatura
           " . (($hasPcaAnio && $anioLectivoId) ? "AND pca.id_anio_lectivo = :id_anio_lectivo" : "") . "
        LEFT JOIN profesores p ON pca.id_profesor = p.id_profesor
        LEFT JOIN usuarios u_prof ON p.id_usuario = u_prof.id_usuario
        WHERE a.id_alumno = :alumno_id
        LIMIT 1
    ";
    
    $stmt = $conexion->prepare($query_info);
    $paramsInfo = [
        'alumno_id' => $alumno_id,
        'asignatura_id' => $asignatura_id,
        'curso_id' => $cursoIdEval
    ];
    if (strpos($query_info, ':id_anio_lectivo') !== false) $paramsInfo['id_anio_lectivo'] = (int)$anioLectivoId;
    $stmt->execute($paramsInfo);
    $info = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$info) {
        act_fail("No se encontró información del estudiante o asignatura.");
    }

    $stmt_estados = $conexion->prepare("
        SELECT id_descriptor, estado
        FROM evaluaciones_descriptores
        WHERE id_evaluacion = :id_evaluacion
    ");
    $stmt_estados->execute(['id_evaluacion' => $evaluacion['id_evaluacion']]);
    $estados = $stmt_estados->fetchAll(PDO::FETCH_ASSOC);
    $mapa_estados = [];
    foreach ($estados as $r) {
        $mapa_estados[(int)$r['id_descriptor']] = (int)$r['estado'];
    }

    $stmtGeneral = $conexion->prepare("SELECT id FROM departamentos WHERE nombre = :n LIMIT 1");
    $stmtGeneral->execute([':n' => 'General']);
    $generalId = (int)($stmtGeneral->fetchColumn() ?: 0);

    $stmtDept = $conexion->prepare("SELECT departamento_id FROM asignaturas WHERE id_asignatura = :id LIMIT 1");
    $stmtDept->execute([':id' => (int)$asignatura_id]);
    $departamentoId = (int)($stmtDept->fetchColumn() ?: 0);
    if ($departamentoId <= 0) $departamentoId = $generalId;

    $query_indicadores = "
        SELECT
            i.id AS id_indicador,
            i.descripcion AS descripcion_indicador,
            i.norma AS norma,
            d.id AS id_descriptor,
            d.descriptor AS descriptor
        FROM departamento_indicador di
        INNER JOIN indicadores i ON i.id = di.indicador_id
        LEFT JOIN descriptores d ON d.indicator_id = i.id AND (d.estado = 1 OR d.estado IS NULL)
        WHERE di.departamento_id = :dept
          AND di.activo = 1
          AND (i.estado = 1 OR i.estado IS NULL)
        ORDER BY di.orden_visual ASC, i.id ASC, d.orden_visual ASC, d.id ASC
    ";
    $stmt_ind = $conexion->prepare($query_indicadores);
    $stmt_ind->execute([':dept' => $departamentoId]);
    $resultados = $stmt_ind->fetchAll(PDO::FETCH_ASSOC);
    if (empty($resultados) && $generalId > 0 && $departamentoId !== $generalId) {
        $stmt_ind->execute([':dept' => $generalId]);
        $resultados = $stmt_ind->fetchAll(PDO::FETCH_ASSOC);
    }

    // Organizar datos
    $indicadores = [];
    foreach ($resultados as $row) {
        $id_ind = $row['id_indicador'];
        if (!isset($indicadores[$id_ind])) {
            $indicadores[$id_ind] = [
                'nombre' => $row['descripcion_indicador'],
                'norma' => $row['norma'],
                'descriptores' => []
            ];
        }
        if (!empty($row['id_descriptor'])) {
            $id_desc = (int)$row['id_descriptor'];
            $indicadores[$id_ind]['descriptores'][] = [
                'nombre' => $row['descriptor'],
                'logrado' => (($mapa_estados[$id_desc] ?? 0) === 1)
            ];
        }
    }

    // Convertir número de mes a texto
    $meses = [
        1 => 'Enero', 2 => 'Febrero', 3 => 'Marzo', 4 => 'Abril',
        5 => 'Mayo', 6 => 'Junio', 7 => 'Julio', 8 => 'Agosto',
        9 => 'Septiembre', 10 => 'Octubre', 11 => 'Noviembre', 12 => 'Diciembre'
    ];
    $nombre_mes = $meses[$mes] ?? 'Desconocido';

    // --- GENERACIÓN DEL PDF ---

    // Crear nueva instancia de PDF
    $pdf = new TCPDF(PDF_PAGE_ORIENTATION, PDF_UNIT, PDF_PAGE_FORMAT, true, 'UTF-8', false);

    // Configurar documento
    $pdf->SetCreator(PDF_CREATOR);
    $pdf->SetAuthor('Sistema de Evaluación Actitudinal');
    $pdf->SetTitle('Informe de Evaluación - ' . $info['apellidos']);
    
    // Eliminar cabecera y pie de página predeterminados
    $pdf->setPrintHeader(false);
    $pdf->setPrintFooter(false);

    // Configurar márgenes
    $pdf->SetMargins(15, 15, 15);
    $pdf->SetAutoPageBreak(TRUE, 15);

    // Agregar página
    $pdf->AddPage();

    // -- LOGO --
    $logo_path_jpg = 'assets/images/logo_liceo.jpg';
    if (file_exists($logo_path_jpg)) {
        $pdf->Image($logo_path_jpg, 15, 10, 25, '', 'JPG', '', 'T', false, 300, '', false, false, 0, false, false, false);
    }
    
    // -- TÍTULO --
    $pdf->SetFont('helvetica', 'B', 16);
    $pdf->Cell(0, 10, 'INFORME DE EVALUACIÓN ACTITUDINAL', 0, 1, 'C');
    $pdf->SetFont('helvetica', '', 12);
    $pdf->Cell(0, 10, 'Liceo Técnico', 0, 1, 'C');
    $pdf->Ln(10);

    // -- INFORMACIÓN DEL ESTUDIANTE --
    $pdf->SetFont('helvetica', 'B', 11);
    $pdf->SetFillColor(230, 230, 230);
    $pdf->Cell(0, 8, ' INFORMACIÓN DEL ESTUDIANTE', 1, 1, 'L', 1);
    
    $pdf->SetFont('helvetica', '', 10);
    
    // Tabla de info
    $html_info = '
    <table border="0" cellpadding="4">
        <tr>
            <td width="15%"><b>Estudiante:</b></td>
            <td width="35%">' . $info['apellidos'] . ', ' . $info['nombres'] . '</td>
            <td width="15%"><b>RUT:</b></td>
            <td width="35%">' . $info['rut'] . '</td>
        </tr>
        <tr>
            <td><b>Curso:</b></td>
            <td>' . $info['nombre_curso'] . '</td>
            <td><b>Asignatura:</b></td>
            <td>' . $info['nombre_asignatura'] . '</td>
        </tr>
        <tr>
            <td><b>Profesor:</b></td>
            <td>' . ($info['nombre_profesor'] ? $info['nombre_profesor'] . ' ' . $info['apellido_profesor'] : 'No asignado') . '</td>
            <td><b>Mes:</b></td>
            <td>' . $nombre_mes . '</td>
        </tr>
        <tr>
            <td><b>Año:</b></td>
            <td>' . $anio_usado . '</td>
            <td></td>
            <td></td>
        </tr>
    </table>';
    
    $pdf->writeHTML($html_info, true, false, true, false, '');
    $pdf->Ln(5);

    // -- RESULTADOS --
    $pdf->SetFont('helvetica', 'B', 11);
    $pdf->Cell(0, 8, ' DETALLE DE LA EVALUACIÓN', 1, 1, 'L', 1);
    $pdf->Ln(2);

    $html_indicadores = '<table border="1" cellpadding="5" cellspacing="0">';
    $html_indicadores .= '<tr style="background-color:#f0f0f0; font-weight:bold;">
                            <td width="60%">Indicadores y Descriptores</td>
                            <td width="20%" align="center">Estado</td>
                            <td width="20%" align="center">Nota Indicador</td>
                          </tr>';

    $suma_notas = 0;
    $total_inds = 0;

    foreach ($indicadores as $ind) {
        $total_inds++;
        $html_indicadores .= '<tr style="background-color:#e6f3ff;">
                                <td colspan="3"><b>' . $ind['nombre'] . '</b><br><small>' . $ind['norma'] . '</small></td>
                              </tr>';
        
        $desc_logrados = 0;
        $total_desc = count($ind['descriptores']);
        
        foreach ($ind['descriptores'] as $desc) {
            $estado = $desc['logrado'] ? '<span style="color:green;">Logrado</span>' : '<span style="color:red;">No Logrado</span>';
            if ($desc['logrado']) $desc_logrados++;
            
            $html_indicadores .= '<tr>
                                    <td width="60%" style="padding-left:15px;">- ' . $desc['nombre'] . '</td>
                                    <td width="20%" align="center">' . $estado . '</td>
                                    <td width="20%"></td>
                                  </tr>';
        }

        // Calcular nota del indicador (Misma lógica que guardar_evaluacion.php)
        // Nota = 1.0 + (Porcentaje * 6.0)
        if ($total_desc > 0) {
            $porcentaje = $desc_logrados / $total_desc;
            $nota_ind = 1.0 + ($porcentaje * 6.0);
        } else {
            $nota_ind = 7.0;
        }
        $nota_ind_rounded = round($nota_ind, 1);
        $suma_notas += $nota_ind_rounded;

        // Mostrar nota en la fila del indicador (hack para ponerla en la misma fila header o una fila resumen)
        // Vamos a agregar una fila de resumen del indicador
        $html_indicadores .= '<tr>
                                <td colspan="2" align="right"><b>Nota Indicador:</b></td>
                                <td align="center"><b>' . number_format($nota_ind_rounded, 1) . '</b></td>
                              </tr>';
    }
    
    $html_indicadores .= '</table>';
    
    $pdf->SetFont('helvetica', '', 9);
    $pdf->writeHTML($html_indicadores, true, false, true, false, '');

    $pdf->Ln(5);

    // -- PROMEDIO FINAL --
    $pdf->SetFont('helvetica', 'B', 12);
    // Usamos el promedio almacenado en la BD para consistencia, aunque podríamos recalcularlo
    $promedio_bd = $evaluacion['promedio_final'];
    
    // Caja de nota final
    $pdf->SetFillColor(240, 248, 255);
    $pdf->Cell(130, 12, 'PROMEDIO FINAL', 1, 0, 'R', 1);
    $pdf->SetFont('helvetica', 'B', 14);
    $pdf->SetTextColor(0, 0, 128);
    $pdf->Cell(0, 12, number_format($promedio_bd, 1), 1, 1, 'C', 1);
    $pdf->SetTextColor(0, 0, 0);

    // -- OBSERVACIONES --
    if (!empty($evaluacion['observaciones'])) {
        $pdf->Ln(10);
        $pdf->SetFont('helvetica', 'B', 11);
        $pdf->Cell(0, 8, ' OBSERVACIONES', 1, 1, 'L', 1);
        $pdf->SetFont('helvetica', '', 10);
        $pdf->MultiCell(0, 10, $evaluacion['observaciones'], 1, 'L');
    }

    // Salida
    $pdf->Output('Informe_Evaluacion_' . $info['rut'] . '.pdf', 'I');

} catch (Exception $e) {
    die("Error al generar el PDF: " . $e->getMessage());
}
?>
