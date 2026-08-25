<?php
require_once '../config/database.php';

header('Content-Type: application/json');

if (!isset($_POST['curso_id']) || !isset($_POST['asignatura_id']) || !isset($_POST['mes'])) {
    http_response_code(400);
    echo json_encode(['error' => 'Faltan parámetros']);
    exit;
}

try {
    $conexion = getDatabaseConnection();
    $anio_eval = getActiveAcademicYear($conexion);
    $anio_lectivo_id = getActiveAcademicYearId($conexion);
    ensureAlumnosFotoSchema($conexion);
    $hasFotoUrl = dbColumnExists($conexion, 'alumnos', 'foto_url');
    $hasAsincronico = dbColumnExists($conexion, 'alumnos', 'asincronico');
    
    $curso_id = $_POST['curso_id'];
    $asignatura_id = $_POST['asignatura_id'];
    $mes = $_POST['mes'];
    
    $hasMatriculas = $anio_lectivo_id && dbTableExists($conexion, 'matriculas');
    $hasMallaAnual = dbTableExists($conexion, 'curso_asignatura_anio');
    $fotoField = $hasFotoUrl ? "a.foto_url,\n" : '';
    $asincronicoField = $hasAsincronico ? "a.asincronico,\n" : '0 AS asincronico,\n';

    if ($hasMatriculas) {
        if ($hasMallaAnual) {
            $query = "
                SELECT DISTINCT
                    a.id_alumno,
                    a.nombres,
                    a.apellidos,
                    {$fotoField}
                    {$asincronicoField}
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
                ORDER BY a.apellidos, a.nombres
            ";
        } else {
            $query = "
                SELECT DISTINCT
                    a.id_alumno,
                    a.nombres,
                    a.apellidos,
                    {$fotoField}
                    {$asincronicoField}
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
                ORDER BY a.apellidos, a.nombres
            ";
        }
    } else {
        $query = "
            SELECT DISTINCT
                a.id_alumno, 
                a.nombres, 
                a.apellidos,
                {$fotoField}
                {$asincronicoField}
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
            ORDER BY a.apellidos, a.nombres
        ";
    }
    
    $stmt = $conexion->prepare($query);
    $params = [
        'curso_id' => $curso_id,
        'asignatura_id' => $asignatura_id,
        'mes' => $mes,
        'anio' => $anio_eval,
    ];
    if (strpos($query, ':id_anio_lectivo') !== false) {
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

} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['error' => 'Error en la base de datos: ' . $e->getMessage()]);
}
