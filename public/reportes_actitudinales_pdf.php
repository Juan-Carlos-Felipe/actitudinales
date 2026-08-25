<?php
require_once '../config/database.php';
require_once '../lib/tcpdf/tcpdf.php';

session_start();
if (!isset($_SESSION['user_id'])) {
    die("Acceso no autorizado");
}

$tipo = (string)($_GET['tipo'] ?? '');
$tipos_validos = ['resumen_anual', 'estudiante', 'detalle_curso_asignaturas'];
if (!in_array($tipo, $tipos_validos, true)) {
    die("Tipo de informe no válido");
}

$conexion = getDatabaseConnection();
$anio_activo = getActiveAcademicYear($conexion);
$anio_lectivo_id_activo = getActiveAcademicYearId($conexion);
$hasPcaAnio = dbColumnExists($conexion, 'profesor_curso_asignatura', 'id_anio_lectivo');

function act_ensure_anio_lectivo_id_reportes(PDO $db, int $anio): ?int {
    if ($anio < 2000 || $anio > 2100) return null;
    $id = getAcademicYearId($db, $anio);
    if ($id) return (int)$id;
    $stmt = $db->prepare("INSERT INTO anios_lectivos (anio, nombre, activo) VALUES (:anio, :nombre, 0)");
    $stmt->execute([':anio' => $anio, ':nombre' => (string)$anio]);
    $id2 = getAcademicYearId($db, $anio);
    return $id2 ? (int)$id2 : null;
}

$stmt = $conexion->prepare("
    SELECT u.id_rol, p.id_profesor
    FROM usuarios u
    LEFT JOIN profesores p ON p.id_usuario = u.id_usuario
    WHERE u.id_usuario = :user_id
    LIMIT 1
");
$stmt->execute(['user_id' => (int)$_SESSION['user_id']]);
$usuario = $stmt->fetch(PDO::FETCH_ASSOC) ?: ['id_rol' => null, 'id_profesor' => null];
$rol_usuario = (int)($usuario['id_rol'] ?? 0);
$id_profesor = $usuario['id_profesor'] !== null ? (int)$usuario['id_profesor'] : null;

$anio_param = filter_input(INPUT_GET, 'anio', FILTER_VALIDATE_INT, ['options' => ['min_range' => 2000, 'max_range' => 2100]]) ?: (int)$anio_activo;
$anio_lectivo_id_param = act_ensure_anio_lectivo_id_reportes($conexion, (int)$anio_param);
if (!$anio_lectivo_id_param && (int)$anio_param === (int)$anio_activo) {
    $anio_lectivo_id_param = $anio_lectivo_id_activo;
}

$payload = [];
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $payload = json_decode((string)file_get_contents('php://input'), true);
    if (!is_array($payload)) $payload = [];
}
$payloadCharts = is_array($payload['charts'] ?? null) ? $payload['charts'] : [];
$payloadMejora = is_array($payload['mejora'] ?? null) ? $payload['mejora'] : null;

$cursos_permitidos = [];
if ($rol_usuario === 3 && $id_profesor) {
    if ($anio_lectivo_id_param && dbTableExists($conexion, 'matriculas')) {
        $stmt = $conexion->prepare("
            SELECT DISTINCT pca.id_curso
            FROM profesor_curso_asignatura pca
            INNER JOIN matriculas m ON m.id_curso = pca.id_curso AND m.id_anio_lectivo = :id_anio_lectivo_m
            WHERE pca.id_profesor = :id_profesor
              " . ($hasPcaAnio ? "AND pca.id_anio_lectivo = :id_anio_lectivo_pca" : "") . "
        ");
        $paramsPca = [
            'id_profesor' => $id_profesor,
            'id_anio_lectivo_m' => (int)$anio_lectivo_id_param,
        ];
        if ($hasPcaAnio) {
            $paramsPca['id_anio_lectivo_pca'] = (int)$anio_lectivo_id_param;
        }
        $stmt->execute($paramsPca);
        $cursos_permitidos = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN) ?: []);
    } else {
        $stmt = $conexion->prepare("
            SELECT DISTINCT pca.id_curso
            FROM profesor_curso_asignatura pca
            WHERE pca.id_profesor = :id_profesor
              " . (($hasPcaAnio && $anio_lectivo_id_param) ? "AND pca.id_anio_lectivo = :id_anio_lectivo" : "") . "
        ");
        $params = ['id_profesor' => $id_profesor];
        if (($hasPcaAnio && $anio_lectivo_id_param) && strpos($stmt->queryString, ':id_anio_lectivo') !== false) {
            $params['id_anio_lectivo'] = (int)$anio_lectivo_id_param;
        }
        $stmt->execute($params);
        $cursos_permitidos = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN) ?: []);
    }
}
if ($rol_usuario === 3 && empty($cursos_permitidos)) {
    $cursos_permitidos = [0];
}

$buildCursoFilter = static function (?int $cursoId, array $cursosPermitidos, string $campo, array &$params): string {
    if ($cursoId) {
        $params['curso_id'] = (int)$cursoId;
        return " AND {$campo} = :curso_id ";
    }
    if (!empty($cursosPermitidos)) {
        $placeholders = [];
        foreach ($cursosPermitidos as $i => $id) {
            $k = "c{$i}";
            $placeholders[] = ":{$k}";
            $params[$k] = (int)$id;
        }
        return " AND {$campo} IN (" . implode(',', $placeholders) . ") ";
    }
    return "";
};

$pageOrientation = $tipo === 'detalle_curso_asignaturas' ? 'L' : PDF_PAGE_ORIENTATION;
$pdf = new TCPDF($pageOrientation, PDF_UNIT, PDF_PAGE_FORMAT, true, 'UTF-8', false);
$pdf->SetCreator(PDF_CREATOR);
$pdf->SetAuthor('Sistema de Evaluación Actitudinal');
$pdf->setPrintHeader(false);
$pdf->setPrintFooter(false);
$pdf->SetMargins(15, 15, 15);
$pdf->SetAutoPageBreak(true, 15);
$pdf->AddPage();

$logo_file_jpg = __DIR__ . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR . 'images' . DIRECTORY_SEPARATOR . 'logo_liceo.jpg';
$logo_y = 10;
$logo_h = 22;
if (is_file($logo_file_jpg)) {
    $pdf->Image($logo_file_jpg, 15, $logo_y, 22, $logo_h, 'JPG', '', 'T', false, 300, '', false, false, 0, false, false, false);
}

$pdf->SetFont('helvetica', 'B', 15);
$pdf->Cell(0, 8, 'INFORME INSTITUCIONAL ACTITUDINAL', 0, 1, 'C');
$pdf->SetFont('helvetica', '', 11);
$pdf->Cell(0, 6, 'Sistema Actitudinales', 0, 1, 'C');
$pdf->Ln(6);
$minHeaderY = $logo_y + $logo_h + 8;
if ($pdf->GetY() < $minHeaderY) {
    $pdf->SetY($minHeaderY);
}

$meses = [
    1 => 'Enero', 2 => 'Febrero', 3 => 'Marzo', 4 => 'Abril',
    5 => 'Mayo', 6 => 'Junio', 7 => 'Julio', 8 => 'Agosto',
    9 => 'Septiembre', 10 => 'Octubre', 11 => 'Noviembre', 12 => 'Diciembre'
];

if ($tipo === 'resumen_anual') {
    $anio = $anio_param ?: (int)$anio_activo;
    $curso_id = filter_input(INPUT_GET, 'curso_id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
        ?: (filter_input(INPUT_GET, 'curso_anual', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: null);
    $q = trim((string)($_GET['q'] ?? ''));
    $orden = (($_GET['orden'] ?? 'desc') === 'asc') ? 'asc' : 'desc';
    if ($rol_usuario === 3 && $curso_id && !in_array((int)$curso_id, $cursos_permitidos, true)) {
        $curso_id = null;
    }

    $anio_lectivo_id = $anio_lectivo_id_param;

    $params = ['anio' => $anio];
    $usarMatriculas = false;
    if ($anio_lectivo_id && dbTableExists($conexion, 'matriculas')) {
        try {
            $st = $conexion->prepare("SELECT COUNT(*) FROM matriculas WHERE id_anio_lectivo = :id");
            $st->execute(['id' => (int)$anio_lectivo_id]);
            $usarMatriculas = ((int)$st->fetchColumn()) > 0;
        } catch (Throwable $e) {
            $usarMatriculas = false;
        }
    }
    if ($usarMatriculas) {
        $whereCursos = $buildCursoFilter($curso_id, $rol_usuario === 3 ? $cursos_permitidos : [], 'm.id_curso', $params);
        $params['id_anio_lectivo'] = (int)$anio_lectivo_id;
    } else {
        $whereCursos = $buildCursoFilter($curso_id, $rol_usuario === 3 ? $cursos_permitidos : [], 'ea.id_curso', $params);
    }

    $whereBusqueda = '';
    if ($q !== '') {
        $params['q'] = '%' . $q . '%';
        $whereBusqueda = " AND (a.nombres LIKE :q OR a.apellidos LIKE :q OR CONCAT(a.apellidos, ', ', a.nombres) LIKE :q) ";
    }

    $order = $orden === 'asc' ? 'ASC' : 'DESC';
    if ($usarMatriculas) {
        $stmt = $conexion->prepare("
            SELECT t.*
            FROM (
                SELECT
                    a.id_alumno,
                    a.nombres,
                    a.apellidos,
                    c.nombre AS curso,
                    AVG(ea.promedio_final) AS promedio_anual,
                    COUNT(ea.id) AS evaluaciones
                FROM matriculas m
                INNER JOIN alumnos a ON a.id_alumno = m.id_alumno
                INNER JOIN cursos c ON c.id_curso = m.id_curso
                LEFT JOIN evaluaciones_alumnos ea
                    ON ea.id_alumno = a.id_alumno
                   AND ea.id_curso = m.id_curso
                   AND ea.anio = :anio
                WHERE m.id_anio_lectivo = :id_anio_lectivo
                  AND a.estado = 1
                  {$whereCursos}
                  {$whereBusqueda}
                GROUP BY a.id_alumno, a.nombres, a.apellidos, c.nombre
            ) t
            ORDER BY (t.promedio_anual IS NULL) ASC, t.promedio_anual {$order}, t.apellidos ASC, t.nombres ASC
            LIMIT 5000
        ");
    } else {
        $stmt = $conexion->prepare("
            SELECT t.*
            FROM (
                SELECT
                    a.id_alumno,
                    a.nombres,
                    a.apellidos,
                    c.nombre AS curso,
                    AVG(ea.promedio_final) AS promedio_anual,
                    COUNT(ea.id) AS evaluaciones
                FROM evaluaciones_alumnos ea
                INNER JOIN alumnos a ON a.id_alumno = ea.id_alumno
                INNER JOIN cursos c ON c.id_curso = ea.id_curso
                WHERE ea.anio = :anio
                  AND a.estado = 1
                  {$whereCursos}
                  {$whereBusqueda}
                GROUP BY a.id_alumno, a.nombres, a.apellidos, c.nombre
            ) t
            ORDER BY (t.promedio_anual IS NULL) ASC, t.promedio_anual {$order}, t.apellidos ASC, t.nombres ASC
            LIMIT 5000
        ");
    }
    $stmt->execute($params);
    $filas = $stmt->fetchAll(PDO::FETCH_ASSOC);
    if (empty($filas) && $usarMatriculas) {
        $params2 = ['anio' => $anio];
        $whereCursos2 = $buildCursoFilter($curso_id, $rol_usuario === 3 ? $cursos_permitidos : [], 'ea.id_curso', $params2);
        $whereBusqueda2 = '';
        if ($q !== '') {
            $params2['q'] = '%' . $q . '%';
            $whereBusqueda2 = " AND (a.nombres LIKE :q OR a.apellidos LIKE :q OR CONCAT(a.apellidos, ', ', a.nombres) LIKE :q) ";
        }
        $stmt = $conexion->prepare("
            SELECT t.*
            FROM (
                SELECT
                    a.id_alumno,
                    a.nombres,
                    a.apellidos,
                    c.nombre AS curso,
                    AVG(ea.promedio_final) AS promedio_anual,
                    COUNT(ea.id) AS evaluaciones
                FROM evaluaciones_alumnos ea
                INNER JOIN alumnos a ON a.id_alumno = ea.id_alumno
                INNER JOIN cursos c ON c.id_curso = ea.id_curso
                WHERE ea.anio = :anio
                  AND a.estado = 1
                  {$whereCursos2}
                  {$whereBusqueda2}
                GROUP BY a.id_alumno, a.nombres, a.apellidos, c.nombre
            ) t
            ORDER BY (t.promedio_anual IS NULL) ASC, t.promedio_anual {$order}, t.apellidos ASC, t.nombres ASC
            LIMIT 5000
        ");
        $stmt->execute($params2);
        $filas = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    $paramsResumen = ['anio' => $anio];
    if ($usarMatriculas) {
        $paramsResumen['id_anio_lectivo'] = (int)$anio_lectivo_id;
    }
    $whereCursosResumen = $buildCursoFilter($curso_id, $rol_usuario === 3 ? $cursos_permitidos : [], 'ea.id_curso', $paramsResumen);
    if ($usarMatriculas) {
        $stmt = $conexion->prepare("
            SELECT
                AVG(ea.promedio_final) AS promedio_general,
                COUNT(DISTINCT ea.id_alumno) AS estudiantes_evaluados,
                COUNT(*) AS evaluaciones_total
            FROM evaluaciones_alumnos ea
            INNER JOIN matriculas m
                ON m.id_alumno = ea.id_alumno
               AND m.id_curso = ea.id_curso
               AND m.id_anio_lectivo = :id_anio_lectivo
            INNER JOIN alumnos a ON a.id_alumno = ea.id_alumno
            WHERE ea.anio = :anio
              AND a.estado = 1
              {$whereCursosResumen}
              {$whereBusqueda}
        ");
    } else {
        $stmt = $conexion->prepare("
            SELECT
                AVG(ea.promedio_final) AS promedio_general,
                COUNT(DISTINCT ea.id_alumno) AS estudiantes_evaluados,
                COUNT(*) AS evaluaciones_total
            FROM evaluaciones_alumnos ea
            INNER JOIN alumnos a ON a.id_alumno = ea.id_alumno
            WHERE ea.anio = :anio
              AND a.estado = 1
              {$whereCursosResumen}
              {$whereBusqueda}
        ");
    }
    $stmt->execute($paramsResumen);
    $resumen = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

    $prom_general = $resumen['promedio_general'] !== null ? number_format((float)$resumen['promedio_general'], 1) : '—';
    $est_eval = (int)($resumen['estudiantes_evaluados'] ?? 0);
    $eval_total = (int)($resumen['evaluaciones_total'] ?? 0);

    $titulo = "RESUMEN ANUAL {$anio}";
    $minTituloY = $logo_y + $logo_h + 10;
    if ($pdf->GetY() < $minTituloY) {
        $pdf->SetY($minTituloY);
    }
    $pdf->SetFont('helvetica', 'B', 12);
    $pdf->SetFillColor(230, 230, 230);
    $pdf->Cell(0, 8, " {$titulo}", 1, 1, 'L', 1);
    $pdf->Ln(2);

    $pdf->SetFont('helvetica', '', 10);
    $html_resumen = '
        <table border="0" cellpadding="4">
            <tr>
                <td width="35%"><b>Promedio general anual:</b></td>
                <td width="15%">' . $prom_general . '</td>
                <td width="35%"><b>Estudiantes evaluados:</b></td>
                <td width="15%">' . $est_eval . '</td>
            </tr>
            <tr>
                <td><b>Evaluaciones registradas:</b></td>
                <td>' . $eval_total . '</td>
                <td><b>Fecha de emisión:</b></td>
                <td>' . date('d/m/Y') . '</td>
            </tr>
        </table>
    ';
    $pdf->writeHTML($html_resumen, true, false, true, false, '');
    $pdf->Ln(3);

    $pdf->SetFont('helvetica', '', 9);
    $html = '<table border="1" cellpadding="4" cellspacing="0">';
    $html .= '<tr style="background-color:#f0f0f0; font-weight:bold;">';
    $html .= '<td width="45%">Estudiante</td>';
    $html .= '<td width="25%">Curso</td>';
    $html .= '<td width="15%" align="right">Promedio</td>';
    $html .= '<td width="15%" align="right">Evaluaciones</td>';
    $html .= '</tr>';

    foreach ($filas as $row) {
        $nombre = trim((string)$row['apellidos'] . ', ' . (string)$row['nombres']);
        $curso = (string)$row['curso'];
        $prom = $row['promedio_anual'] !== null ? number_format((float)$row['promedio_anual'], 1) : '—';
        $cnt = (int)($row['evaluaciones'] ?? 0);

        $html .= '<tr>';
        $html .= '<td width="45%">' . htmlspecialchars($nombre, ENT_QUOTES, 'UTF-8') . '</td>';
        $html .= '<td width="25%">' . htmlspecialchars($curso, ENT_QUOTES, 'UTF-8') . '</td>';
        $html .= '<td width="15%" align="right">' . $prom . '</td>';
        $html .= '<td width="15%" align="right">' . $cnt . '</td>';
        $html .= '</tr>';
    }
    $html .= '</table>';
    $pdf->writeHTML($html, true, false, true, false, '');

    $pdf->Output("resumen_anual_actitudinal_{$anio}.pdf", 'D');
    exit;
}

if ($tipo === 'detalle_curso_asignaturas') {
    $anio = $anio_param ?: (int)$anio_activo;
    $curso_id = filter_input(INPUT_GET, 'curso_id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: null;
    $q = trim((string)($_GET['q'] ?? ''));

    if (!$curso_id) {
        die("Faltan parámetros requeridos");
    }
    if ($rol_usuario === 3 && !in_array((int)$curso_id, $cursos_permitidos, true)) {
        die("No tiene permiso para acceder");
    }

    $curso_nombre = '—';
    $stmt = $conexion->prepare("SELECT nombre FROM cursos WHERE id_curso = :id LIMIT 1");
    $stmt->execute(['id' => (int)$curso_id]);
    $curso_nombre = (string)($stmt->fetchColumn() ?: '—');

    $params = ['anio' => (int)$anio];
    $whereCurso = $buildCursoFilter((int)$curso_id, [], 'ea.id_curso', $params);
    $whereBusqueda = '';
    if ($q !== '') {
        $params['q'] = '%' . $q . '%';
        $whereBusqueda = " AND (a.nombres LIKE :q OR a.apellidos LIKE :q OR CONCAT(a.apellidos, ', ', a.nombres) LIKE :q) ";
    }

    $asignaturas = [];
    $stmt = $conexion->prepare("
        SELECT DISTINCT asig.id_asignatura, asig.nombre
        FROM evaluaciones_alumnos ea
        INNER JOIN asignaturas asig ON asig.id_asignatura = ea.id_asignatura
        INNER JOIN alumnos a ON a.id_alumno = ea.id_alumno
        WHERE ea.anio = :anio
          AND a.estado = 1
          AND ea.id_asignatura IS NOT NULL
          {$whereCurso}
        ORDER BY asig.nombre ASC
    ");
    $stmt->execute($params);
    $asignaturas = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

    $anio_lectivo_id = $anio_lectivo_id_param;
    $usarMatriculas = false;
    if ($anio_lectivo_id && dbTableExists($conexion, 'matriculas')) {
        try {
            $st = $conexion->prepare("SELECT COUNT(*) FROM matriculas WHERE id_anio_lectivo = :id AND id_curso = :curso_id");
            $st->execute(['id' => (int)$anio_lectivo_id, 'curso_id' => (int)$curso_id]);
            $usarMatriculas = ((int)$st->fetchColumn()) > 0;
        } catch (Throwable $e) {
            $usarMatriculas = false;
        }
    }

    $paramsEst = [];
    $whereBusquedaEst = '';
    if ($q !== '') {
        $paramsEst['q'] = '%' . $q . '%';
        $whereBusquedaEst = " AND (a.nombres LIKE :q OR a.apellidos LIKE :q OR CONCAT(a.apellidos, ', ', a.nombres) LIKE :q) ";
    }

    if ($usarMatriculas) {
        $stmt = $conexion->prepare("
            SELECT DISTINCT a.id_alumno, a.nombres, a.apellidos
            FROM matriculas m
            INNER JOIN alumnos a ON a.id_alumno = m.id_alumno
            WHERE m.id_anio_lectivo = :id_anio_lectivo
              AND m.id_curso = :curso_id
              AND a.estado = 1
              {$whereBusquedaEst}
            ORDER BY a.apellidos ASC, a.nombres ASC
            LIMIT 5000
        ");
        $stmt->execute($paramsEst + ['id_anio_lectivo' => (int)$anio_lectivo_id, 'curso_id' => (int)$curso_id]);
        $estudiantes = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } else {
        $stmt = $conexion->prepare("
            SELECT DISTINCT a.id_alumno, a.nombres, a.apellidos
            FROM evaluaciones_alumnos ea
            INNER JOIN alumnos a ON a.id_alumno = ea.id_alumno
            WHERE ea.anio = :anio
              AND a.estado = 1
              {$whereCurso}
              {$whereBusquedaEst}
            ORDER BY a.apellidos ASC, a.nombres ASC
            LIMIT 5000
        ");
        $stmt->execute($params + $paramsEst);
        $estudiantes = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    $resumen = ['promedio' => null, 'estudiantes' => 0, 'evaluaciones' => 0];
    $stmt = $conexion->prepare("
        SELECT
            AVG(ea.promedio_final) AS promedio,
            COUNT(DISTINCT ea.id_alumno) AS estudiantes,
            COUNT(*) AS evaluaciones
        FROM evaluaciones_alumnos ea
        INNER JOIN alumnos a ON a.id_alumno = ea.id_alumno
        WHERE ea.anio = :anio
          AND a.estado = 1
          AND ea.promedio_final IS NOT NULL
          {$whereCurso}
          {$whereBusqueda}
    ");
    $stmt->execute($params);
    $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
    $resumen = [
        'promedio' => $row['promedio'] !== null ? (float)$row['promedio'] : null,
        'estudiantes' => (int)($row['estudiantes'] ?? 0),
        'evaluaciones' => (int)($row['evaluaciones'] ?? 0),
    ];

    $promedios = [];
    $stmt = $conexion->prepare("
        SELECT ea.id_alumno, ea.id_asignatura, AVG(ea.promedio_final) AS promedio
        FROM evaluaciones_alumnos ea
        INNER JOIN alumnos a ON a.id_alumno = ea.id_alumno
        WHERE ea.anio = :anio
          AND a.estado = 1
          AND ea.promedio_final IS NOT NULL
          AND ea.id_asignatura IS NOT NULL
          {$whereCurso}
          {$whereBusqueda}
        GROUP BY ea.id_alumno, ea.id_asignatura
    ");
    $stmt->execute($params);
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $aid = (int)($r['id_alumno'] ?? 0);
        $sid = (int)($r['id_asignatura'] ?? 0);
        if ($aid <= 0 || $sid <= 0) continue;
        $promedios[$aid][$sid] = $r['promedio'] !== null ? (float)$r['promedio'] : null;
    }

    $promedioAlumno = [];
    $stmt = $conexion->prepare("
        SELECT ea.id_alumno, AVG(ea.promedio_final) AS promedio
        FROM evaluaciones_alumnos ea
        INNER JOIN alumnos a ON a.id_alumno = ea.id_alumno
        WHERE ea.anio = :anio
          AND a.estado = 1
          AND ea.promedio_final IS NOT NULL
          {$whereCurso}
          {$whereBusqueda}
        GROUP BY ea.id_alumno
    ");
    $stmt->execute($params);
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $aid = (int)($r['id_alumno'] ?? 0);
        if ($aid <= 0) continue;
        $promedioAlumno[$aid] = $r['promedio'] !== null ? (float)$r['promedio'] : null;
    }

    $titulo = "DETALLE POR ASIGNATURAS {$anio}";
    $pdf->SetFont('helvetica', 'B', 14);
    $pdf->Cell(0, 7, $titulo, 0, 1, 'C');
    $pdf->SetFont('helvetica', '', 10);
    $pdf->Cell(0, 6, $curso_nombre, 0, 1, 'C');
    $pdf->Ln(3);

    $pdf->SetFont('helvetica', '', 10);
    $html_resumen = '
        <table border="0" cellpadding="4" cellspacing="0" width="100%">
            <tr>
                <td><b>Curso:</b></td>
                <td>' . htmlspecialchars($curso_nombre, ENT_QUOTES, 'UTF-8') . '</td>
                <td><b>Año:</b></td>
                <td>' . (int)$anio . '</td>
            </tr>
            <tr>
                <td><b>Promedio curso:</b></td>
                <td>' . ($resumen['promedio'] !== null ? number_format((float)$resumen['promedio'], 1) : '—') . '</td>
                <td><b>Fecha de emisión:</b></td>
                <td>' . date('d/m/Y') . '</td>
            </tr>
            <tr>
                <td><b>Estudiantes:</b></td>
                <td>' . (int)$resumen['estudiantes'] . '</td>
                <td><b>Evaluaciones:</b></td>
                <td>' . (int)$resumen['evaluaciones'] . '</td>
            </tr>
        </table>
    ';
    $pdf->writeHTML($html_resumen, true, false, true, false, '');
    $pdf->Ln(2);

    $cntAsig = count($asignaturas);
    $wEst = 28.0;
    $wProm = 12.0;
    $wRest = max(5.0, 100.0 - $wEst - $wProm);
    $wAsig = $cntAsig > 0 ? ($wRest / $cntAsig) : $wRest;

    $pdf->SetFont('helvetica', '', 8);
    $html = '<table border="1" cellpadding="3" cellspacing="0" width="100%">';
    $html .= '<tr style="background-color:#f0f0f0; font-weight:bold;">';
    $html .= '<td width="' . $wEst . '%">Estudiante</td>';
    $html .= '<td width="' . $wProm . '%" align="right">Promedio general</td>';
    foreach ($asignaturas as $asig) {
        $html .= '<td width="' . $wAsig . '%" align="right">' . htmlspecialchars((string)($asig['nombre'] ?? ''), ENT_QUOTES, 'UTF-8') . '</td>';
    }
    $html .= '</tr>';

    if (empty($estudiantes)) {
        $html .= '<tr><td colspan="' . (2 + $cntAsig) . '" align="center">Sin estudiantes para el curso seleccionado</td></tr>';
    } else {
        foreach ($estudiantes as $al) {
            $aid = (int)($al['id_alumno'] ?? 0);
            $nombre = trim((string)($al['apellidos'] ?? '') . ', ' . (string)($al['nombres'] ?? ''));
            $promGen = array_key_exists($aid, $promedioAlumno) ? $promedioAlumno[$aid] : null;

            $html .= '<tr>';
            $html .= '<td width="' . $wEst . '%">' . htmlspecialchars($nombre, ENT_QUOTES, 'UTF-8') . '</td>';
            $html .= '<td width="' . $wProm . '%" align="right">' . ($promGen !== null ? number_format((float)$promGen, 1) : '—') . '</td>';
            foreach ($asignaturas as $asig) {
                $sid = (int)($asig['id_asignatura'] ?? 0);
                $v = ($aid > 0 && $sid > 0 && isset($promedios[$aid]) && array_key_exists($sid, $promedios[$aid])) ? $promedios[$aid][$sid] : null;
                $html .= '<td width="' . $wAsig . '%" align="right">' . ($v !== null ? number_format((float)$v, 1) : '—') . '</td>';
            }
            $html .= '</tr>';
        }
    }

    $html .= '</table>';
    $pdf->writeHTML($html, true, false, true, false, '');

    $pdf->Output("detalle_asignaturas_{$anio}_curso_{$curso_id}.pdf", 'D');
    exit;
}

if ($tipo === 'estudiante') {
    $id_alumno = filter_input(INPUT_GET, 'id_alumno', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: null;
    $anio = $anio_param ?: (int)$anio_activo;
    if (!$id_alumno) {
        die("Faltan parámetros requeridos");
    }

    $anio_lectivo_id = $anio_lectivo_id_param;
    $curso_id_del_anio = null;
    if ($anio_lectivo_id && dbTableExists($conexion, 'matriculas')) {
        $stmt = $conexion->prepare("
            SELECT m.id_curso
            FROM matriculas m
            WHERE m.id_alumno = :id_alumno
              AND m.id_anio_lectivo = :id_anio_lectivo
            LIMIT 1
        ");
        $stmt->execute(['id_alumno' => (int)$id_alumno, 'id_anio_lectivo' => (int)$anio_lectivo_id]);
        $curso_id_del_anio = $stmt->fetchColumn();
        $curso_id_del_anio = $curso_id_del_anio !== false ? (int)$curso_id_del_anio : null;
    }
    if (!$curso_id_del_anio) {
        $stmt = $conexion->prepare("
            SELECT ea.id_curso
            FROM evaluaciones_alumnos ea
            WHERE ea.id_alumno = :id_alumno
              AND ea.anio = :anio
            GROUP BY ea.id_curso
            ORDER BY COUNT(*) DESC
            LIMIT 1
        ");
        $stmt->execute(['id_alumno' => (int)$id_alumno, 'anio' => (int)$anio]);
        $curso_id_del_anio = $stmt->fetchColumn();
        $curso_id_del_anio = $curso_id_del_anio !== false ? (int)$curso_id_del_anio : null;
    }
    if ($rol_usuario === 3 && $curso_id_del_anio && !in_array((int)$curso_id_del_anio, $cursos_permitidos, true)) {
        die("No se encontró el estudiante o no tiene permiso para acceder");
    }

    $stmt = $conexion->prepare("
        SELECT a.id_alumno, a.nombres, a.apellidos, a.rut
        FROM alumnos a
        WHERE a.id_alumno = :id_alumno
          AND a.estado = 1
        LIMIT 1
    ");
    $stmt->execute(['id_alumno' => (int)$id_alumno]);
    $info = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$info) {
        die("No se encontró el estudiante o no tiene permiso para acceder");
    }

    $curso_nombre = '—';
    if ($curso_id_del_anio) {
        $stmt = $conexion->prepare("SELECT nombre FROM cursos WHERE id_curso = :id LIMIT 1");
        $stmt->execute(['id' => (int)$curso_id_del_anio]);
        $curso_nombre = (string)($stmt->fetchColumn() ?: '—');
    }

    $stmt = $conexion->prepare("
        SELECT
            CAST(ea.mes AS UNSIGNED) AS mes_num,
            ea.mes,
            ea.promedio_final,
            ea.fecha_evaluacion,
            asig.nombre AS asignatura
        FROM evaluaciones_alumnos ea
        INNER JOIN asignaturas asig ON asig.id_asignatura = ea.id_asignatura
        INNER JOIN alumnos a ON a.id_alumno = ea.id_alumno
        WHERE ea.id_alumno = :id_alumno
          AND ea.anio = :anio
          AND a.estado = 1
        ORDER BY mes_num ASC, asig.nombre ASC, ea.fecha_evaluacion ASC
    ");
    $stmt->execute(['id_alumno' => $id_alumno, 'anio' => $anio]);
    $evaluaciones = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $stmt = $conexion->prepare("
        SELECT AVG(ea.promedio_final) AS promedio_anual, COUNT(*) AS evaluaciones_total
        FROM evaluaciones_alumnos ea
        INNER JOIN alumnos a ON a.id_alumno = ea.id_alumno
        WHERE ea.id_alumno = :id_alumno
          AND ea.anio = :anio
          AND a.estado = 1
    ");
    $stmt->execute(['id_alumno' => $id_alumno, 'anio' => $anio]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
    $prom_anual = $row['promedio_anual'] !== null ? (float)$row['promedio_anual'] : null;
    $eval_total = (int)($row['evaluaciones_total'] ?? 0);

    $pdf->SetFont('helvetica', 'B', 12);
    $pdf->SetFillColor(230, 230, 230);
    $pdf->Cell(0, 8, ' INFORME INDIVIDUAL DE ESTUDIANTE', 1, 1, 'L', 1);
    $pdf->Ln(2);

    $pdf->SetFont('helvetica', '', 10);
    $html_info = '
        <table border="0" cellpadding="4">
            <tr>
                <td width="20%"><b>Estudiante:</b></td>
                <td width="45%">' . htmlspecialchars((string)$info['apellidos'] . ', ' . (string)$info['nombres'], ENT_QUOTES, 'UTF-8') . '</td>
                <td width="15%"><b>RUT:</b></td>
                <td width="20%">' . htmlspecialchars((string)$info['rut'], ENT_QUOTES, 'UTF-8') . '</td>
            </tr>
            <tr>
                <td><b>Curso:</b></td>
                <td>' . htmlspecialchars($curso_nombre, ENT_QUOTES, 'UTF-8') . '</td>
                <td><b>Año:</b></td>
                <td>' . (int)$anio . '</td>
            </tr>
            <tr>
                <td><b>Promedio final:</b></td>
                <td>' . ($prom_anual !== null ? number_format($prom_anual, 1) : '—') . '</td>
                <td><b>Evaluaciones:</b></td>
                <td>' . $eval_total . '</td>
            </tr>
        </table>
    ';
    $pdf->writeHTML($html_info, true, false, true, false, '');
    $pdf->Ln(3);

    $pdf->SetFont('helvetica', '', 9);
    $html = '<table border="1" cellpadding="4" cellspacing="0">';
    $html .= '<tr style="background-color:#f0f0f0; font-weight:bold;">';
    $html .= '<td width="25%">Mes</td>';
    $html .= '<td width="55%">Asignatura</td>';
    $html .= '<td width="20%" align="right">Nota</td>';
    $html .= '</tr>';

    if (empty($evaluaciones)) {
        $html .= '<tr><td colspan="3" align="center">Sin evaluaciones</td></tr>';
    } else {
        foreach ($evaluaciones as $ev) {
            $m = (int)($ev['mes_num'] ?? 0);
            $mes_txt = $meses[$m] ?? (string)$ev['mes'];
            $nota = $ev['promedio_final'] !== null ? number_format((float)$ev['promedio_final'], 1) : '—';
            $html .= '<tr>';
            $html .= '<td width="25%">' . htmlspecialchars((string)$mes_txt, ENT_QUOTES, 'UTF-8') . '</td>';
            $html .= '<td width="55%">' . htmlspecialchars((string)$ev['asignatura'], ENT_QUOTES, 'UTF-8') . '</td>';
            $html .= '<td width="20%" align="right">' . $nota . '</td>';
            $html .= '</tr>';
        }
    }
    $html .= '</table>';
    $pdf->writeHTML($html, true, false, true, false, '');

    $addChartPage = static function (TCPDF $pdf, string $titulo, $img): void {
        if (!is_string($img) || $img === '') return;
        if (!preg_match('#^data:image/[^;]+;base64,(.+)$#', $img, $m)) return;
        $bin = base64_decode((string)$m[1], true);
        if ($bin === false || $bin === '') return;
        $pdf->AddPage();
        $pdf->SetFont('helvetica', 'B', 12);
        $pdf->Cell(0, 8, $titulo, 0, 1, 'L', false);
        $pdf->Ln(2);
        $pdf->Image('@' . $bin, 15, 30, 180, 90, '', '', 'T', false, 300, '', false, false, 0, false, false, false);
    };

    $addChartPage($pdf, 'Evolución mensual', $payloadCharts['estudiante_mensual'] ?? null);

    $mejoraOk = false;
    if (is_array($payloadMejora)) {
        $mejoraOk = (bool)($payloadMejora['ok'] ?? false)
            && (int)($payloadMejora['filtros']['anio'] ?? 0) === (int)$anio
            && (int)($payloadMejora['filtros']['alumno_id'] ?? 0) === (int)$id_alumno;
        if ($mejoraOk && $curso_id_del_anio) {
            $mejoraOk = (int)($payloadMejora['filtros']['curso_id'] ?? 0) === (int)$curso_id_del_anio;
        }
    }

    if ($mejoraOk) {
        $k = is_array($payloadMejora['kpis'] ?? null) ? $payloadMejora['kpis'] : [];
        $f = is_array($payloadMejora['filtros'] ?? null) ? $payloadMejora['filtros'] : [];
        $indicadores = is_array($payloadMejora['indicadores'] ?? null) ? $payloadMejora['indicadores'] : [];

        $pdf->AddPage();
        $pdf->SetFont('helvetica', 'B', 12);
        $pdf->SetFillColor(230, 230, 230);
        $pdf->Cell(0, 8, ' ANÁLISIS DE MEJORA POR INDICADOR', 1, 1, 'L', 1);
        $pdf->Ln(2);

        $pdf->SetFont('helvetica', '', 10);
        $periodoTxt = (string)($f['label_anterior'] ? ($f['label_anterior'] . ' vs ' . (string)($f['label_actual'] ?? '')) : (string)($f['label_actual'] ?? ''));
        $html_mejora = '
            <style>
                .h { font-weight: bold; color: #0d6efd; }
                table { border-collapse: collapse; width: 100%; }
                th, td { border: 1px solid #ddd; padding: 6px; font-size: 9.5pt; }
                th { background-color: #f5f6f8; font-weight: bold; }
                .muted { color: #6c757d; }
            </style>
            <div class="h">Filtros</div>
            <table>
                <tr>
                    <th>Asignatura</th><td>' . htmlspecialchars((string)($f['asignatura_id'] ? 'ID ' . (int)$f['asignatura_id'] : 'Todas'), ENT_QUOTES, 'UTF-8') . '</td>
                    <th>Tipo</th><td>' . htmlspecialchars((string)($f['tipo'] ?? 'mensual'), ENT_QUOTES, 'UTF-8') . '</td>
                </tr>
                <tr>
                    <th>Período</th><td colspan="3">' . htmlspecialchars($periodoTxt, ENT_QUOTES, 'UTF-8') . '</td>
                </tr>
            </table>
            <br>
            <div class="h">Resumen</div>
            <table>
                <tr>
                    <th>Promedio anterior</th><td>' . (array_key_exists('promedio_anterior', $k) && $k['promedio_anterior'] !== null ? number_format((float)$k['promedio_anterior'], 1) : '—') . '</td>
                    <th>Promedio actual</th><td>' . (array_key_exists('promedio_actual', $k) && $k['promedio_actual'] !== null ? number_format((float)$k['promedio_actual'], 1) : '—') . '</td>
                    <th>Δ</th><td>' . (array_key_exists('delta_general', $k) && $k['delta_general'] !== null ? number_format((float)$k['delta_general'], 1) : '—') . '</td>
                </tr>
                <tr>
                    <th>Indicadores en ascenso</th><td>' . (isset($k['indicadores_en_ascenso']) ? (int)$k['indicadores_en_ascenso'] : 0) . '</td>
                    <th>Indicadores en descenso</th><td colspan="3">' . (isset($k['indicadores_en_descenso']) ? (int)$k['indicadores_en_descenso'] : 0) . '</td>
                </tr>
            </table>
            <br>
            <div class="h">Insight</div>
            <div class="muted">' . htmlspecialchars((string)($payloadMejora['insight'] ?? ''), ENT_QUOTES, 'UTF-8') . '</div>
            <br>
            <div class="h">Indicadores</div>
            <table>
                <tr>
                    <th>Indicador</th>
                    <th>Prom. anterior</th>
                    <th>Prom. actual</th>
                    <th>Δ</th>
                    <th>Curso actual</th>
                    <th>Brecha</th>
                    <th>Tendencia</th>
                </tr>
        ';
        foreach ($indicadores as $r) {
            if (!is_array($r)) continue;
            $estado = (string)($r['estado'] ?? '');
            $trend = $estado === 'mejora' ? 'Mejora' : ($estado === 'descenso' ? 'Descenso' : ($estado === 'estable' ? 'Estable' : '—'));
            $html_mejora .= '<tr>';
            $html_mejora .= '<td>' . htmlspecialchars((string)($r['indicador'] ?? ''), ENT_QUOTES, 'UTF-8') . '</td>';
            $html_mejora .= '<td align="right">' . (array_key_exists('promedio_anterior', $r) && $r['promedio_anterior'] !== null ? number_format((float)$r['promedio_anterior'], 1) : '—') . '</td>';
            $html_mejora .= '<td align="right">' . (array_key_exists('promedio_actual', $r) && $r['promedio_actual'] !== null ? number_format((float)$r['promedio_actual'], 1) : '—') . '</td>';
            $html_mejora .= '<td align="right">' . (array_key_exists('delta', $r) && $r['delta'] !== null ? number_format((float)$r['delta'], 1) : '—') . '</td>';
            $html_mejora .= '<td align="right">' . (array_key_exists('promedio_curso_actual', $r) && $r['promedio_curso_actual'] !== null ? number_format((float)$r['promedio_curso_actual'], 1) : '—') . '</td>';
            $html_mejora .= '<td align="right">' . (array_key_exists('brecha_curso', $r) && $r['brecha_curso'] !== null ? number_format((float)$r['brecha_curso'], 1) : '—') . '</td>';
            $html_mejora .= '<td>' . htmlspecialchars($trend, ENT_QUOTES, 'UTF-8') . '</td>';
            $html_mejora .= '</tr>';
        }
        $html_mejora .= '</table>';
        $pdf->writeHTML($html_mejora, true, false, true, false, '');

        $addChartPage($pdf, 'Análisis de mejora: evolución mensual', $payloadCharts['mejora_evolucion'] ?? null);
        $addChartPage($pdf, 'Análisis de mejora: variación por indicador (Δ)', $payloadCharts['mejora_variacion'] ?? null);
    }

    $archivo = 'informe_estudiante_' . $id_alumno . '_' . $anio . '.pdf';
    $pdfData = $pdf->Output($archivo, 'S');
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    header('Content-Type: application/pdf');
    header('Content-Disposition: inline; filename="' . $archivo . '"');
    header('Content-Length: ' . strlen($pdfData));
    header('Cache-Control: private, max-age=0, must-revalidate');
    header('Pragma: public');
    echo $pdfData;
    exit;
}

die("Solicitud inválida");
