<?php
session_start();
require_once __DIR__ . '/../../config/database.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['error' => 'No autorizado']);
    exit;
}

$body = json_decode(file_get_contents('php://input'), true);
$data = is_array($body) ? $body : $_POST;

$texto = isset($data['texto']) ? trim((string)$data['texto']) : '';
if ($texto === '') {
    http_response_code(400);
    echo json_encode(['error' => 'Texto requerido']);
    exit;
}

$asignaturaId = isset($data['asignatura_id']) ? (int)$data['asignatura_id'] : 0;

try {
    $db = getDatabaseConnection();
    ensureIndicadoresDepartamentoSchema($db);
    ensureIndicadoresContextoSchema($db);

    $stmtGeneral = $db->prepare("SELECT id FROM departamentos WHERE nombre = :n LIMIT 1");
    $stmtGeneral->execute([':n' => 'General']);
    $generalDeptId = (int)($stmtGeneral->fetchColumn() ?: 0);

    $departamentoId = 0;
    if ($asignaturaId > 0 && dbTableExists($db, 'asignaturas') && dbColumnExists($db, 'asignaturas', 'departamento_id')) {
        $stmtDept = $db->prepare("SELECT departamento_id FROM asignaturas WHERE id_asignatura = :id LIMIT 1");
        $stmtDept->execute([':id' => $asignaturaId]);
        $departamentoId = (int)($stmtDept->fetchColumn() ?: 0);
    }
    if ($departamentoId <= 0) {
        $departamentoId = $generalDeptId;
    }

    $getIndicadores = function (int $deptId) use ($db): array {
        $stmt = $db->prepare("
            SELECT
                i.id,
                i.descripcion,
                i.norma,
                i.palabras_clave
            FROM departamento_indicador di
            INNER JOIN indicadores i ON i.id = di.indicador_id
            WHERE di.departamento_id = :dept
              AND di.activo = 1
              AND (i.estado = 1 OR i.estado IS NULL)
            ORDER BY di.orden_visual ASC, i.id ASC
        ");
        $stmt->execute([':dept' => $deptId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    };

    $indicadores = $departamentoId > 0 ? $getIndicadores($departamentoId) : [];
    if (empty($indicadores) && $generalDeptId > 0 && $departamentoId !== $generalDeptId) {
        $indicadores = $getIndicadores($generalDeptId);
        $departamentoId = $generalDeptId;
    }

    $indicadorIds = array_values(array_unique(array_map(function ($r) { return (int)($r['id'] ?? 0); }, $indicadores)));
    $contexto = [];
    if (!empty($indicadorIds) && dbTableExists($db, 'indicadores_contexto')) {
        $placeholders = implode(',', array_fill(0, count($indicadorIds), '?'));
        $stmtCtx = $db->prepare("
            SELECT indicador_id, tipo, palabras_clave, frases_asociadas, estado
            FROM indicadores_contexto
            WHERE indicador_id IN ($placeholders)
              AND (estado = 1 OR estado IS NULL)
        ");
        $stmtCtx->execute($indicadorIds);
        foreach ($stmtCtx->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $iid = (int)($row['indicador_id'] ?? 0);
            $tipo = (string)($row['tipo'] ?? 'positivo');
            if ($iid <= 0) continue;
            if (!isset($contexto[$iid])) $contexto[$iid] = ['positivo' => ['kws' => [], 'phr' => []], 'negativo' => ['kws' => [], 'phr' => []]];
            $kws = trim((string)($row['palabras_clave'] ?? ''));
            $phr = trim((string)($row['frases_asociadas'] ?? ''));
            if ($kws !== '') {
                foreach (explode(',', $kws) as $k) {
                    $k = trim((string)$k);
                    if ($k !== '') $contexto[$iid][$tipo]['kws'][] = $k;
                }
            }
            if ($phr !== '') {
                foreach (preg_split('/[\r\n;]+/', $phr) as $p) {
                    $p = trim((string)$p);
                    if ($p !== '') $contexto[$iid][$tipo]['phr'][] = $p;
                }
            }
        }
    }

    $normalize = function (string $t): string {
        $t = mb_strtolower($t, 'UTF-8');
        if (class_exists('Normalizer')) {
            $t = Normalizer::normalize($t, Normalizer::FORM_D);
        }
        $t = preg_replace('/[\x{0300}-\x{036f}]/u', '', $t);
        $t = preg_replace('/[^a-z0-9\s]+/u', ' ', $t);
        $t = preg_replace('/\s+/u', ' ', $t);
        return trim($t);
    };

    $cap = function (string $s): string {
        $s = trim($s);
        if ($s === '') return '';
        $s = rtrim($s);
        if (!preg_match('/[.!?]$/', $s)) $s .= '.';
        $first = mb_substr($s, 0, 1, 'UTF-8');
        return mb_strtoupper($first, 'UTF-8') . mb_substr($s, 1, null, 'UTF-8');
    };

    $iaApiBase = trim((string)(getenv('IA_API_BASE') ?: ''));
    $iaApiKey = trim((string)(getenv('IA_API_KEY') ?: ''));
    $iaModel = trim((string)(getenv('IA_MODEL') ?: ''));
    if ($iaApiBase === '') $iaApiBase = 'https://api.openai.com';
    if ($iaModel === '') $iaModel = 'gpt-4o-mini';
    $iaApiBase = rtrim($iaApiBase, '/');
    $iaUseExternal = $iaApiBase !== '' && ($iaApiKey !== '' || preg_match('/localhost|127\.0\.0\.1/i', $iaApiBase) === 1);

    $iaChatJson = function (array $messages) use ($iaApiBase, $iaApiKey, $iaModel): ?array {
        $url = $iaApiBase . '/v1/chat/completions';
        $payload = [
            'model' => $iaModel,
            'messages' => $messages,
            'temperature' => 0.1
        ];

        $ch = curl_init($url);
        $headers = ['Content-Type: application/json'];
        if ($iaApiKey !== '') $headers[] = 'Authorization: Bearer ' . $iaApiKey;
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload, JSON_UNESCAPED_UNICODE));
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 8);
        curl_setopt($ch, CURLOPT_TIMEOUT, 20);
        $raw = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $ch = null;

        if ($raw === false || $raw === null || $code < 200 || $code >= 300) return null;
        $json = json_decode($raw, true);
        if (!is_array($json)) return null;
        $content = $json['choices'][0]['message']['content'] ?? null;
        if (!is_string($content) || trim($content) === '') return null;
        $content = trim($content);

        $parsed = json_decode($content, true);
        if (is_array($parsed)) return $parsed;

        if (preg_match('/\{[\s\S]*\}/', $content, $m) === 1) {
            $parsed2 = json_decode($m[0], true);
            if (is_array($parsed2)) return $parsed2;
        }
        return null;
    };

    $txt = $normalize($texto);

    $globalPos = ['colabora', 'ayuda', 'participa', 'respeta', 'puntual', 'ordenad', 'limpi', 'dialog', 'coopera', 'trabaja'];
    $globalNeg = ['interrump', 'grit', 'no respeta', 'irrespet', 'burl', 'groser', 'tarde', 'atras', 'distraid', 'no trae', 'sin material', 'celular', 'pelea', 'agred'];
    $tieneNeg = false;
    foreach ($globalNeg as $g) {
        if ($g !== '' && str_contains($txt, $g)) { $tieneNeg = true; break; }
    }

    $fallbackTokens = function (array $ind) use ($normalize): array {
        $tokens = [];
        foreach ([$ind['descripcion'] ?? '', $ind['norma'] ?? '', $ind['palabras_clave'] ?? ''] as $raw) {
            $n = $normalize((string)$raw);
            if ($n === '') continue;
            foreach (explode(' ', $n) as $w) {
                $w = trim((string)$w);
                if ($w === '' || strlen($w) <= 2) continue;
                $tokens[] = $w;
            }
        }
        $tokens = array_values(array_unique($tokens));
        return array_slice($tokens, 0, 24);
    };

    $scoreMatch = function (string $haystack, array $kws, array $phr): int {
        $score = 0;
        foreach ($kws as $k) {
            $k = trim((string)$k);
            if ($k === '' || strlen($k) <= 2) continue;
            if (str_contains($haystack, $k)) $score += 1;
        }
        foreach ($phr as $p) {
            $p = trim((string)$p);
            if ($p === '' || strlen($p) <= 3) continue;
            if (str_contains($haystack, $p)) $score += 3;
        }
        return $score;
    };

    $indicadoresResumen = [];
    $seleccionados = [];
    $deseleccionados = [];
    foreach ($indicadores as $ind) {
        $iid = (int)($ind['id'] ?? 0);
        if ($iid <= 0) continue;
        $ctx = $contexto[$iid] ?? null;
        $posKws = $ctx ? array_values(array_unique($ctx['positivo']['kws'])) : [];
        $posPhr = $ctx ? array_values(array_unique($ctx['positivo']['phr'])) : [];
        $negKws = $ctx ? array_values(array_unique($ctx['negativo']['kws'])) : [];
        $negPhr = $ctx ? array_values(array_unique($ctx['negativo']['phr'])) : [];

        if (empty($posKws) && empty($posPhr) && empty($negKws) && empty($negPhr)) {
            $posKws = $fallbackTokens($ind);
        }

        $posScore = $scoreMatch($txt, $posKws, $posPhr);
        $negScore = $scoreMatch($txt, $negKws, $negPhr);

        foreach (array_merge($posKws, $posPhr) as $term) {
            $term = trim((string)$term);
            if ($term === '' || !str_contains($txt, $term)) continue;
            foreach ($globalNeg as $g) {
                if ($g !== '' && str_contains($term, $g)) { $negScore += 2; break; }
            }
        }
        foreach (array_merge($negKws, $negPhr) as $term) {
            $term = trim((string)$term);
            if ($term === '' || !str_contains($txt, $term)) continue;
            foreach ($globalPos as $g) {
                if ($g !== '' && str_contains($term, $g)) { $posScore += 1; break; }
            }
        }

        $accion = 'ninguno';
        if ($posScore > $negScore && $posScore > 0) $accion = 'seleccionar';
        elseif ($negScore > $posScore && $negScore > 0) $accion = 'desmarcar';
        elseif ($posScore === $negScore && $posScore > 0) $accion = $tieneNeg ? 'desmarcar' : 'seleccionar';

        if ($accion === 'seleccionar') $seleccionados[] = $iid;
        if ($accion === 'desmarcar') $deseleccionados[] = $iid;

        $indicadoresResumen[] = [
            'id' => $iid,
            'descripcion' => (string)($ind['descripcion'] ?? ''),
            'norma' => (string)($ind['norma'] ?? ''),
            'accion' => $accion,
            'score' => max($posScore, $negScore)
        ];
    }

    usort($indicadoresResumen, function ($a, $b) {
        return (int)($b['score'] ?? 0) <=> (int)($a['score'] ?? 0);
    });
    $indicadoresResumen = array_slice($indicadoresResumen, 0, 10);

    $descriptoresSugeridos = [];
    $iaConductasCount = 0;
    if (!empty($indicadorIds) && dbTableExists($db, 'descriptores')) {
        $metaIndicador = [];
        foreach ($indicadores as $ind) {
            $iid = (int)($ind['id'] ?? 0);
            if ($iid <= 0) continue;
            $metaIndicador[$iid] = [
                'descripcion' => (string)($ind['descripcion'] ?? ''),
                'norma' => (string)($ind['norma'] ?? '')
            ];
        }

        $hasEstado = dbColumnExists($db, 'descriptores', 'estado');
        $placeholders = implode(',', array_fill(0, count($indicadorIds), '?'));
        $sql = "
            SELECT id, indicator_id, descriptor
            FROM descriptores
            WHERE indicator_id IN ($placeholders)
        ";
        if ($hasEstado) $sql .= " AND (estado = 1 OR estado IS NULL) ";
        $sql .= " ORDER BY indicator_id ASC, orden_visual ASC, id ASC LIMIT 600";
        $stmtDesc = $db->prepare($sql);
        $stmtDesc->execute($indicadorIds);
        $allDesc = $stmtDesc->fetchAll(PDO::FETCH_ASSOC) ?: [];

        $descById = [];
        foreach ($allDesc as $row) {
            $idDesc = (int)($row['id'] ?? 0);
            $iid = (int)($row['indicator_id'] ?? 0);
            $d = trim((string)($row['descriptor'] ?? ''));
            if ($idDesc <= 0 || $iid <= 0 || $d === '') continue;
            $m = $metaIndicador[$iid] ?? ['descripcion' => '', 'norma' => ''];
            $descById[$idDesc] = [
                'id' => $idDesc,
                'indicador_id' => $iid,
                'descriptor' => $d,
                'indicador_descripcion' => (string)($m['descripcion'] ?? ''),
                'indicador_norma' => (string)($m['norma'] ?? '')
            ];
        }

        if ($iaUseExternal && !empty($descById)) {
            $cats = [
                'puntualidad',
                'responsabilidad',
                'convivencia',
                'participacion',
                'uso_dispositivos',
                'otras'
            ];

            $detect = $iaChatJson([
                ['role' => 'system', 'content' => 'Eres un motor de análisis semántico estricto. Respondes SOLO JSON válido.'],
                ['role' => 'user', 'content' =>
                    "Observación del docente:\n" . $texto . "\n\n" .
                    "Tarea: detecta una o más conductas explícitas en el texto. Devuelve máximo 5.\n" .
                    "Clasifica cada conducta en una categoría EXACTA de esta lista:\n" . implode(', ', $cats) . "\n\n" .
                    "Formato:\n" .
                    "{\"conductas\":[{\"texto\":\"...\",\"categoria\":\"...\"}]}\n\n" .
                    "Reglas: no inventes conductas; si no hay conducta clara, devuelve conductas:[]"
                ]
            ]);

            $conductas = [];
            if (is_array($detect) && isset($detect['conductas']) && is_array($detect['conductas'])) {
                foreach ($detect['conductas'] as $c) {
                    $t = isset($c['texto']) ? trim((string)$c['texto']) : '';
                    $cat = isset($c['categoria']) ? trim((string)$c['categoria']) : '';
                    if ($t === '' || $cat === '' || !in_array($cat, $cats, true)) continue;
                    $conductas[] = ['texto' => $t, 'categoria' => $cat];
                }
            }
            $iaConductasCount = count($conductas);

            if (!empty($conductas)) {
                $candidates = array_values($descById);
                if (count($candidates) > 250) $candidates = array_slice($candidates, 0, 250);

                $rank = $iaChatJson([
                    ['role' => 'system', 'content' => 'Eres un motor de ranking semántico conservador. Respondes SOLO JSON válido.'],
                    ['role' => 'user', 'content' =>
                        "Observación del docente:\n" . $texto . "\n\n" .
                        "Conductas detectadas (ya segmentadas):\n" . json_encode(['conductas' => $conductas], JSON_UNESCAPED_UNICODE) . "\n\n" .
                        "Lista de descriptores disponibles (elige SOLO de aquí):\n" . json_encode(['descriptores' => $candidates], JSON_UNESCAPED_UNICODE) . "\n\n" .
                        "Tarea:\n" .
                        "- Selecciona hasta 5 descriptores que estén directa y explícitamente relacionados con AL MENOS una conducta.\n" .
                        "- No mezcles categorías no relacionadas.\n" .
                        "- No inventes.\n" .
                        "- Asigna score de confianza entre 0 y 1.\n" .
                        "- Si no hay coincidencias razonables, devuelve lista vacía.\n\n" .
                        "Formato:\n" .
                        "{\"sugeridos\":[{\"id\":123,\"score\":0.0}]}"
                    ]
                ]);

                if (is_array($rank) && isset($rank['sugeridos']) && is_array($rank['sugeridos'])) {
                    $out = [];
                    foreach ($rank['sugeridos'] as $s) {
                        $id = isset($s['id']) ? (int)$s['id'] : 0;
                        $score = isset($s['score']) ? (float)$s['score'] : 0.0;
                        if ($id <= 0 || !isset($descById[$id])) continue;
                        if ($score < 0.45) continue;
                        $item = $descById[$id];
                        $item['score'] = round(max(0.0, min(1.0, $score)), 2);
                        $out[$id] = $item;
                        if (count($out) >= 5) break;
                    }
                    if (!empty($out)) $descriptoresSugeridos = array_values($out);
                }
            }
        }

        if (empty($descriptoresSugeridos)) {
            $tokens = preg_split('/\s+/u', $txt) ?: [];
            $stop = ['el','la','los','las','un','una','unos','unas','de','del','al','a','y','e','o','u','en','por','para','con','que','se','su','sus','es','son','ha','han','muy','mas','más','como','cuando','donde','dónde','sin','sobre','hacia','entre','cada','todos','todas','si','sí','no','lo','le','les','una','uno','constantemente'];
            $stopSet = array_fill_keys($stop, true);
            $keys = [];
            foreach ($tokens as $w) {
                $w = trim((string)$w);
                if ($w === '' || isset($stopSet[$w]) || strlen($w) < 4) continue;
                $keys[] = $w;
            }
            $keys = array_values(array_unique($keys));
            $keys = array_slice($keys, 0, 6);
            if (!empty($keys)) {
                $conds = [];
                $params = [];
                foreach ($keys as $k) {
                    $conds[] = "descriptor LIKE ?";
                    $params[] = '%' . $k . '%';
                }
                $sql2 = "SELECT id, indicator_id, descriptor FROM descriptores WHERE (" . implode(' OR ', $conds) . ") ";
                if ($hasEstado) $sql2 .= " AND (estado = 1 OR estado IS NULL) ";
                $sql2 .= " ORDER BY orden_visual ASC, id ASC LIMIT 5";
                $stmt2 = $db->prepare($sql2);
                $stmt2->execute($params);
                foreach ($stmt2->fetchAll(PDO::FETCH_ASSOC) as $row) {
                    $idDesc = (int)($row['id'] ?? 0);
                    $iid = (int)($row['indicator_id'] ?? 0);
                    if ($idDesc <= 0 || $iid <= 0 || !isset($descById[$idDesc])) continue;
                    $item = $descById[$idDesc];
                    $item['score'] = 0.5;
                    $descriptoresSugeridos[] = $item;
                    if (count($descriptoresSugeridos) >= 5) break;
                }
            }
        }
    }

    $negCount = count($deseleccionados);
    $posCount = count($seleccionados);
    if ($negCount > 0) {
        $notaSugerida = 7.0 - ($negCount * 1.5);
    } elseif ($iaConductasCount > 0) {
        $notaSugerida = 7.0 - (min(5, $iaConductasCount) * 0.5);
    } else {
        $notaSugerida = $posCount > 0 ? 6.8 : 6.0;
    }
    if ($notaSugerida < 1.0) $notaSugerida = 1.0;
    if ($notaSugerida > 7.0) $notaSugerida = 7.0;
    $notaSugerida = round($notaSugerida, 1);

    $positivo = preg_match('/(colabora|ayud|participa|respeta|puntual|ordenad|limpi|dialog)/', $txt) === 1;
    $negativo = preg_match('/(interrump|grit|no\s+respeta|irrespet|burl|groser|tarde|atras|distraid|no\s+trae|sin\s+material|celular)/', $txt) === 1;
    $obs = $cap($texto);
    if ($positivo && !$negativo && !preg_match('/demostr(a|o)|evidenc(a|io)|reflej(a|o)/i', $obs)) {
        $obs = preg_replace('/\.$/', ' demostrando una disposición positiva hacia el trabajo y la convivencia.', $obs);
    }
    if ($negativo && !$positivo && !preg_match('/requiere|necesita|debe/i', $obs)) {
        $obs = preg_replace('/\.$/', ' Requiere reforzar hábitos y normas de convivencia para mejorar su desempeño.', $obs);
    }

    echo json_encode([
        'indicadores_seleccionados' => array_values(array_unique(array_map('intval', $seleccionados))),
        'indicadores_deseleccionados' => array_values(array_unique(array_map('intval', $deseleccionados))),
        'descriptores_sugeridos' => $descriptoresSugeridos,
        'nota_sugerida' => $notaSugerida,
        'observacion_sugerida' => $obs,
        'indicadores_resumen' => $indicadoresResumen
    ]);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['error' => 'Error al analizar']);
}
