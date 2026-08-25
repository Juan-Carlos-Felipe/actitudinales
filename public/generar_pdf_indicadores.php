<?php
session_start();
require_once '../config/database.php';
require_once '../lib/tcpdf/tcpdf.php';

if (!isset($_SESSION['user_id'])) {
    die('No autorizado');
}

if (!isset($_GET['alumno_id']) || !isset($_GET['asignatura_id']) || !isset($_GET['mes']) || !isset($_GET['anio'])) {
    die('Faltan parámetros requeridos');
}

try {
    $conexion = getDatabaseConnection();
    ensureIndicadoresDepartamentoSchema($conexion);
    
    // Obtener información del alumno y asignatura
    $anio = (int)($_GET['anio'] ?? 0);
    $anioLectivoId = $anio > 0 ? getAcademicYearId($conexion, $anio) : null;
    $hasMatriculas = $anioLectivoId && dbTableExists($conexion, 'matriculas');

    if ($hasMatriculas) {
        $stmt = $conexion->prepare("SELECT a.nombres, a.apellidos, asig.nombre as asignatura, c.nombre as curso
            FROM alumnos a
            INNER JOIN matriculas m ON m.id_alumno = a.id_alumno AND m.id_anio_lectivo = :id_anio_lectivo
            INNER JOIN cursos c ON m.id_curso = c.id_curso
            INNER JOIN asignaturas asig ON asig.id_asignatura = :asignatura_id
            WHERE a.id_alumno = :alumno_id");
    } else {
        $stmt = $conexion->prepare("SELECT a.nombres, a.apellidos, asig.nombre as asignatura, c.nombre as curso
            FROM alumnos a
            INNER JOIN cursos c ON a.id_curso = c.id_curso
            INNER JOIN asignaturas asig ON asig.id_asignatura = :asignatura_id
            WHERE a.id_alumno = :alumno_id");
    }
    
    $params = [
        'alumno_id' => $_GET['alumno_id'],
        'asignatura_id' => $_GET['asignatura_id']
    ];
    if ($hasMatriculas) $params['id_anio_lectivo'] = $anioLectivoId;
    $stmt->execute($params);
    
    $info = $stmt->fetch(PDO::FETCH_ASSOC);
    
    // Crear PDF
    $pdf = new TCPDF(PDF_PAGE_ORIENTATION, PDF_UNIT, PDF_PAGE_FORMAT, true, 'UTF-8', false);
    
    // Configurar el documento
    $pdf->SetCreator('Sistema de Notas');
    $pdf->SetAuthor('Colegio');
    $pdf->SetTitle('Detalle de Indicadores');
    
    // Eliminar cabecera y pie de página predeterminados
    $pdf->setPrintHeader(false);
    $pdf->setPrintFooter(false);
    
    // Agregar página
    $pdf->AddPage();
    
    // Encabezado
    $pdf->SetFont('helvetica', 'B', 16);
    $pdf->Cell(0, 10, 'Detalle de Evaluación de Indicadores', 0, 1, 'C');
    $pdf->Ln(5);
    
    // Información del estudiante
    $pdf->SetFont('helvetica', 'B', 12);
    $pdf->Cell(0, 8, 'Información del Estudiante:', 0, 1);
    $pdf->SetFont('helvetica', '', 12);
    $pdf->Cell(0, 8, 'Nombre: ' . $info['apellidos'] . ', ' . $info['nombres'], 0, 1);
    $pdf->Cell(0, 8, 'Curso: ' . $info['curso'], 0, 1);
    $pdf->Cell(0, 8, 'Asignatura: ' . $info['asignatura'], 0, 1);
    $pdf->Cell(0, 8, 'Mes: ' . $_GET['mes'] . ' - Año: ' . $_GET['anio'], 0, 1);
    $pdf->Ln(5);
    
    // Obtener y mostrar indicadores
    $alumnoId = (int)($_GET['alumno_id'] ?? 0);
    $asignaturaId = (int)($_GET['asignatura_id'] ?? 0);
    $mes = (string)($_GET['mes'] ?? '');
    $anio = (int)($_GET['anio'] ?? 0);

    $stmtGeneral = $conexion->prepare("SELECT id FROM departamentos WHERE nombre = :n LIMIT 1");
    $stmtGeneral->execute([':n' => 'General']);
    $generalId = (int)($stmtGeneral->fetchColumn() ?: 0);

    $stmtDept = $conexion->prepare("SELECT departamento_id FROM asignaturas WHERE id_asignatura = :id LIMIT 1");
    $stmtDept->execute([':id' => $asignaturaId]);
    $departamentoId = (int)($stmtDept->fetchColumn() ?: 0);
    if ($departamentoId <= 0) $departamentoId = $generalId;

    $evalIdField = dbColumnExists($conexion, 'evaluaciones_alumnos', 'id_evaluacion') ? 'id_evaluacion' : 'id';
    $hasAnioCol = dbColumnExists($conexion, 'evaluaciones_alumnos', 'anio');
    $evalQuery = "
        SELECT {$evalIdField} AS eval_id
        FROM evaluaciones_alumnos
        WHERE id_alumno = :alumno
          AND id_asignatura = :asig
          AND mes = :mes
          " . ($hasAnioCol ? "AND anio = :anio" : "AND YEAR(fecha_evaluacion) = :anio") . "
        ORDER BY " . ($hasAnioCol ? "anio DESC" : "fecha_evaluacion DESC") . "
        LIMIT 1
    ";
    $stmtEval = $conexion->prepare($evalQuery);
    $stmtEval->execute([':alumno' => $alumnoId, ':asig' => $asignaturaId, ':mes' => $mes, ':anio' => $anio]);
    $evaluacionId = (int)($stmtEval->fetchColumn() ?: 0);

    $estadoJoin = "";
    if ($evaluacionId > 0 && dbTableExists($conexion, 'evaluaciones_descriptores')) {
        $estadoJoin = "LEFT JOIN evaluaciones_descriptores ed ON ed.id_descriptor = d.id AND ed.id_evaluacion = :eval_id";
    } else if ($evaluacionId > 0 && dbTableExists($conexion, 'evaluacion_descriptor')) {
        $estadoJoin = "LEFT JOIN evaluacion_descriptor ed ON ed.id_descriptor = d.id AND ed.id_evaluacion = :eval_id";
    } else {
        $estadoJoin = "LEFT JOIN (SELECT NULL AS id_descriptor, 0 AS estado) ed ON 1=0";
    }

    $indicadoresQuery = "
        SELECT
            i.descripcion,
            i.norma,
            d.descriptor,
            COALESCE(ed.estado, 0) as estado
        FROM departamento_indicador di
        INNER JOIN indicadores i ON i.id = di.indicador_id
        LEFT JOIN descriptores d ON d.indicator_id = i.id AND (d.estado = 1 OR d.estado IS NULL)
        {$estadoJoin}
        WHERE di.departamento_id = :dept
          AND di.activo = 1
          AND (i.estado = 1 OR i.estado IS NULL)
        ORDER BY di.orden_visual ASC, i.id ASC, d.orden_visual ASC, d.id ASC
    ";

    $stmt = $conexion->prepare($indicadoresQuery);
    $paramsIndicadores = [':dept' => $departamentoId];
    if (strpos($stmt->queryString, ':eval_id') !== false) $paramsIndicadores[':eval_id'] = $evaluacionId;
    $stmt->execute($paramsIndicadores);
    
    $resultados = $stmt->fetchAll(PDO::FETCH_ASSOC);
    if (empty($resultados) && $generalId > 0 && $departamentoId !== $generalId) {
        $paramsIndicadores = [':dept' => $generalId];
        if (strpos($stmt->queryString, ':eval_id') !== false) $paramsIndicadores[':eval_id'] = $evaluacionId;
        $stmt->execute($paramsIndicadores);
        $resultados = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
    
    // Mostrar indicadores y descriptores
    $pdf->SetFont('helvetica', 'B', 12);
    $pdf->Cell(0, 10, 'Indicadores y Descriptores:', 0, 1);
    
    $indicador_actual = '';
    foreach ($resultados as $row) {
        if ($indicador_actual != $row['descripcion']) {
            $pdf->Ln(3);
            $pdf->SetFont('helvetica', 'B', 11);
            $pdf->MultiCell(0, 8, $row['descripcion'], 0, 'L');
            $pdf->SetFont('helvetica', 'I', 10);
            $pdf->MultiCell(0, 6, 'Norma: ' . $row['norma'], 0, 'L');
            $indicador_actual = $row['descripcion'];
        }
        
        $pdf->SetFont('helvetica', '', 10);
        $check = $row['estado'] ? '☑' : '☐';
        $pdf->MultiCell(0, 6, $check . ' ' . $row['descriptor'], 0, 'L');
    }
    
    // Generar el PDF
    $pdf->Output('detalle_indicadores.pdf', 'I');
    
} catch (PDOException $e) {
    die('Error en la base de datos: ' . $e->getMessage());
}
