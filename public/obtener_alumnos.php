<?php
require '../config/database.php';

if(isset($_POST['curso_id']) && isset($_POST['asignatura_id']) && isset($_POST['mes'])) {
    $curso_id = filter_var($_POST['curso_id'], FILTER_VALIDATE_INT);
    $asignatura_id = filter_var($_POST['asignatura_id'], FILTER_VALIDATE_INT);
    $mes_input = trim((string)$_POST['mes']);

    $mes_map = [
        'enero' => '1',
        'febrero' => '2',
        'marzo' => '3',
        'abril' => '4',
        'mayo' => '5',
        'junio' => '6',
        'julio' => '7',
        'agosto' => '8',
        'septiembre' => '9',
        'octubre' => '10',
        'noviembre' => '11',
        'diciembre' => '12',
    ];

    if ($curso_id === false || $asignatura_id === false) {
        http_response_code(400);
        exit;
    }

    if (preg_match('/^\d{1,2}$/', $mes_input)) {
        $mes = ltrim($mes_input, '0');
        if ($mes === '') $mes = '0';
    } else {
        $key = strtolower($mes_input);
        $mes = $mes_map[$key] ?? $mes_input;
    }

    try {
        $pdo = getDatabaseConnection();
        $anio_eval = getActiveAcademicYear($pdo);
        $anio_lectivo_id = getActiveAcademicYearId($pdo);

        if ($anio_lectivo_id && dbTableExists($pdo, 'matriculas')) {
            $query = "
                SELECT a.id_alumno,
                       CONCAT(a.apellidos, ' ', a.nombres) as nombre_completo,
                       e.promedio_final,
                       e.id as id_evaluacion
                FROM matriculas m
                INNER JOIN alumnos a ON a.id_alumno = m.id_alumno
                LEFT JOIN evaluaciones_alumnos e ON a.id_alumno = e.id_alumno
                     AND e.id_curso = :curso_id_join
                     AND e.id_asignatura = :asignatura_id_join
                     AND e.mes = :mes_join
                     AND e.anio = :anio_join
                WHERE m.id_curso = :curso_id
                  AND m.id_anio_lectivo = :id_anio_lectivo
                  AND a.estado = 1
                ORDER BY a.apellidos, a.nombres
            ";
        } else {
            $query = "SELECT a.id_alumno, 
                             CONCAT(a.apellidos, ' ', a.nombres) as nombre_completo,
                             e.promedio_final,
                             e.id as id_evaluacion
                      FROM alumnos a
                      LEFT JOIN evaluaciones_alumnos e ON a.id_alumno = e.id_alumno
                           AND e.id_curso = :curso_id_join
                           AND e.id_asignatura = :asignatura_id_join
                           AND e.mes = :mes_join
                           AND e.anio = :anio_join
                      WHERE a.id_curso = :curso_id
                        AND a.estado = 1
                      ORDER BY a.apellidos, a.nombres";
        }

        $stmt = $pdo->prepare($query);
        $params = [
            ':curso_id_join' => $curso_id,
            ':asignatura_id_join' => $asignatura_id,
            ':mes_join' => $mes,
            ':anio_join' => $anio_eval,
            ':curso_id' => $curso_id,
        ];
        if (strpos($query, ':id_anio_lectivo') !== false) {
            $params[':id_anio_lectivo'] = $anio_lectivo_id;
        }
        $stmt->execute($params);

        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($rows as $row) {
            $evaluado = !is_null($row['id_evaluacion']);
            $btnClass = $evaluado ? 'btn-success' : 'btn-primary';
            $tooltip = $evaluado ? "Evaluado - Promedio: {$row['promedio_final']}" : "Sin evaluar";
            $nota = $evaluado ? number_format((float)$row['promedio_final'], 1) : '-';

            $nombreCompleto = htmlspecialchars((string)$row['nombre_completo'], ENT_QUOTES, 'UTF-8');
            $notaEsc = htmlspecialchars((string)$nota, ENT_QUOTES, 'UTF-8');
            $tooltipEsc = htmlspecialchars((string)$tooltip, ENT_QUOTES, 'UTF-8');

            $alumnoId = (int)$row['id_alumno'];
            $asignaturaId = (int)$asignatura_id;
            $mesJs = addslashes((string)$mes);
            $evaluadoJs = $evaluado ? 'true' : 'false';

            echo "<tr>";
            echo "<td>{$nombreCompleto}</td>";
            echo "<td class='text-center'><strong>{$notaEsc}</strong></td>";
            echo "<td>
                    <button class='btn {$btnClass} btn-sm' 
                            onclick='abrirModal({$alumnoId}, {$asignaturaId}, \"{$mesJs}\", {$evaluadoJs})'
                            data-alumno='{$alumnoId}'
                            data-toggle='tooltip'
                            title='{$tooltipEsc}'>
                        Evaluar
                    </button>
                  </td>";
            echo "</tr>";
        }
    } catch (Exception $e) {
        http_response_code(500);
        exit;
    }
}
?>
