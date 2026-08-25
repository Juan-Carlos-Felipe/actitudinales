<?php
require '../config/database.php';

if(isset($_POST['curso_id'])) {
    $curso_id = filter_var($_POST['curso_id'], FILTER_VALIDATE_INT);

    if ($curso_id === false) {
        http_response_code(400);
        exit;
    }

    echo '<option value="">Selecciona un Mes</option>';

    $meses = [
        1 => 'Enero',
        2 => 'Febrero',
        3 => 'Marzo',
        4 => 'Abril',
        5 => 'Mayo',
        6 => 'Junio',
        7 => 'Julio',
        8 => 'Agosto',
        9 => 'Septiembre',
        10 => 'Octubre',
        11 => 'Noviembre',
        12 => 'Diciembre'
    ];

    try {
        $pdo = getDatabaseConnection();

        $stmt = $pdo->prepare("
            SELECT DISTINCT ea.mes
            FROM evaluaciones_alumnos ea
            WHERE ea.id_curso = :curso_id
            ORDER BY ea.mes
        ");
        $stmt->execute([':curso_id' => $curso_id]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $ordenados = [];
        foreach ($rows as $row) {
            $valor = trim((string)$row['mes']);
            if ($valor === '') continue;

            if (preg_match('/^\d{1,2}$/', $valor)) {
                $num = (int)$valor;
                if ($num >= 1 && $num <= 12) {
                    $ordenados[] = ['sort' => $num, 'value' => (string)$num, 'label' => $meses[$num]];
                }
            } else {
                $label = htmlspecialchars($valor, ENT_QUOTES, 'UTF-8');
                $ordenados[] = ['sort' => 1000, 'value' => $label, 'label' => $label];
            }
        }

        usort($ordenados, function($a, $b) {
            return $a['sort'] <=> $b['sort'];
        });

        foreach ($ordenados as $m) {
            $val = htmlspecialchars((string)$m['value'], ENT_QUOTES, 'UTF-8');
            $lab = htmlspecialchars((string)$m['label'], ENT_QUOTES, 'UTF-8');
            echo '<option value="'.$val.'">'.$lab.'</option>';
        }
    } catch (Exception $e) {
        http_response_code(500);
        exit;
    }
}
?> 
