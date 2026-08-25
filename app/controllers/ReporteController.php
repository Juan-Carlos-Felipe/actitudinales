<?php

session_start();

class ReporteController {
    public function generarInformeHistorico() {
        // Obtener parámetros de filtro
        $curso = $_POST['curso'] ?? null;
        $asignatura = $_POST['asignatura'] ?? null;
        $mes = $_POST['mes'] ?? null;
        $alumno = $_POST['alumno'] ?? null;

        // Validar al menos un filtro
        if (empty($curso) && empty($asignatura) && empty($mes) && empty($alumno)) {
            $_SESSION['error'] = 'Debe seleccionar al menos un filtro para generar el informe';
            header('Location: generar_informe.php');
            exit;
        }

        // Obtener datos
        $datos = $this->obtenerDatosNotas($curso, $asignatura, $mes, $alumno);

        // Validar que hay datos
        if (empty($datos)) {
            $_SESSION['error'] = 'No se encontraron datos con los filtros seleccionados';
            header('Location: generar_informe.php');
            exit;
        }

        // Generar PDF
        $this->generarPDF($datos);
    }

    private function obtenerDatosNotas($curso, $asignatura, $mes, $alumno) {
        require_once '../config/database.php';
        
        try {
            $conexion = getDatabaseConnection();
            
            $query = "
                SELECT 
                    e.nombre AS nombre_estudiante,
                    c.nombre AS nombre_curso,
                    a.nombre AS nombre_asignatura,
                    n.mes,
                    n.nota
                FROM notas n
                INNER JOIN estudiantes e ON n.id_estudiante = e.id_estudiante
                INNER JOIN cursos c ON n.id_curso = c.id_curso
                INNER JOIN asignaturas a ON n.id_asignatura = a.id_asignatura
                WHERE 1=1
            ";
            
            $params = [];
            
            if ($curso) {
                $query .= " AND n.id_curso = :curso";
                $params['curso'] = $curso;
            }
            
            if ($asignatura) {
                $query .= " AND n.id_asignatura = :asignatura";
                $params['asignatura'] = $asignatura;
            }
            
            if ($mes) {
                $query .= " AND n.mes = :mes";
                $params['mes'] = $mes;
            }
            
            if ($alumno) {
                $query .= " AND e.id_estudiante = :alumno";
                $params['alumno'] = $alumno;
            }
            
            $query .= " ORDER BY c.nombre, a.nombre, e.nombre, n.mes";
            
            $stmt = $conexion->prepare($query);
            $stmt->execute($params);
            
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
            
        } catch (PDOException $e) {
            header('Location: generar_informe.php?error='.urlencode($e->getMessage()));
            exit;
        }
    }

    private function generarPDF($datos) {
        // Incluir TCPDF manualmente con la ruta exacta
        // Reemplazar esta línea:
        // Eliminar esta línea duplicada:
        // require_once __DIR__.'/../../lib/tc-lib-pdf-main/src/Tcpdf.php';
        
        // Mantener solo esta línea con la ruta absoluta:
        require_once 'c:\xampp\htdocs\actitudinales\lib\tc-lib-pdf-main\src\Tcpdf.php';
        
        // Verificar que la clase existe
        if (!class_exists('TCPDF')) {
            throw new Exception('No se pudo cargar la clase TCPDF');
        }

        // Definir constantes necesarias
        if (!defined('PDF_PAGE_ORIENTATION')) define('PDF_PAGE_ORIENTATION', 'P');
        if (!defined('PDF_UNIT')) define('PDF_UNIT', 'mm');
        if (!defined('PDF_PAGE_FORMAT')) define('PDF_PAGE_FORMAT', 'A4');
        if (!defined('PDF_CREATOR')) define('PDF_CREATOR', 'Sistema Actitudinales');
        
        try {
            /** @var \TCPDF $pdf */
            $pdf = new \TCPDF(
                PDF_PAGE_ORIENTATION,
                PDF_UNIT,
                PDF_PAGE_FORMAT,
                true,
                'UTF-8',
                false
            );
            
            // Verificar métodos esenciales de TCPDF
            $requiredMethods = ['SetCreator', 'SetAuthor', 'SetTitle', 'SetSubject', 'AddPage'];
            foreach ($requiredMethods as $method) {
                if (!method_exists($pdf, $method)) {
                    throw new Exception("Método TCPDF::$method no disponible");
                }
            }
        
            // Configuración básica del documento
            $pdf->SetCreator(PDF_CREATOR);
            $pdf->SetAuthor('Sistema Actitudinales');
            $pdf->SetTitle('Informe Histórico de Notas - ' . date('Y-m-d'));
            $pdf->SetSubject('Informe de Evaluaciones Actitudinales');
            $pdf->SetKeywords('notas, evaluaciones, actitudinales');
        
        } catch (Exception $e) {
            $_SESSION['error'] = 'Error al configurar el PDF: ' . $e->getMessage();
            header('Location: generar_informe.php');
            exit;
        }
            
            // Agregar página
            $pdf->AddPage();
            
            // Contenido del informe
            $html = '<h1>Informe Histórico de Notas</h1>';
            $html .= '<p>Fecha de generación: '.date('d/m/Y').'</p>';
            $html .= '<table border="1" cellpadding="5">';
            $html .= '<tr><th>Estudiante</th><th>Curso</th><th>Asignatura</th><th>Mes</th><th>Nota</th></tr>';
            
            foreach($datos as $dato) {
                $html .= '<tr>';
                $html .= '<td>'.$dato['nombre_estudiante'].'</td>';
                $html .= '<td>'.$dato['nombre_curso'].'</td>';
                $html .= '<td>'.$dato['nombre_asignatura'].'</td>';
                $html .= '<td>'.$dato['mes'].'</td>';
                $html .= '<td>'.$dato['nota'].'</td>';
                $html .= '</tr>';
            }
            
            $html .= '</table>';
            
            // Escribir HTML
            $pdf->writeHTML($html, true, false, true, false, '');
            
            // Salida del PDF
            $pdf->Output('informe_notas_'.date('Ymd').'.pdf', 'D');
    }
}