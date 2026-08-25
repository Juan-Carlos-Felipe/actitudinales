<?php
session_start();
$pagina = 'carga_masiva';

$isTemplateDownload = isset($_GET['descargar']) && isset($_GET['formato']) && in_array(strtolower((string)$_GET['formato']), ['xlsx', 'csv', 'xls', 'excel'], true);

if (!isset($_SESSION['user_id']) && !$isTemplateDownload) {
    header("Location: index.php");
    exit;
}

$idRol = (int)($_SESSION['id_rol'] ?? 0);
if (!in_array($idRol, [1, 2], true) && !$isTemplateDownload) {
    header("Location: dashboard.php");
    exit;
}

require_once '../config/database.php';

$jsonResponse = static function (array $data, int $status = 200): void {
    http_response_code($status);
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode($data);
    exit;
};

$normalizeRut = static function (string $rut): string {
    $rut = strtoupper(trim($rut));
    $rut = preg_replace('/[^0-9K]/', '', $rut);
    if ($rut === null) $rut = '';
    $rut = trim((string)$rut);
    if (strlen($rut) < 2) return '';
    $dv = substr($rut, -1);
    $num = substr($rut, 0, -1);
    $num = ltrim($num, '0');
    if ($num === '') $num = '0';
    return $num . '-' . $dv;
};

$isValidRut = static function (string $rutCanon) use ($normalizeRut): bool {
    $rutCanon = $normalizeRut($rutCanon);
    if ($rutCanon === '') return false;
    [$num, $dv] = explode('-', $rutCanon, 2);
    $num = preg_replace('/[^0-9]/', '', (string)$num) ?? '';
    if ($num === '') return false;
    $dv = strtoupper(trim((string)$dv));
    if (!preg_match('/^[0-9K]$/', $dv)) return false;

    $sum = 0;
    $mul = 2;
    for ($i = strlen($num) - 1; $i >= 0; $i--) {
        $sum += ((int)$num[$i]) * $mul;
        $mul++;
        if ($mul > 7) $mul = 2;
    }
    $res = 11 - ($sum % 11);
    $dvCalc = '0';
    if ($res === 11) $dvCalc = '0';
    elseif ($res === 10) $dvCalc = 'K';
    else $dvCalc = (string)$res;
    return $dvCalc === $dv;
};

$splitNombreCompleto = static function (string $nombreCompleto): array {
    $nombreCompleto = preg_replace('/\s+/', ' ', trim($nombreCompleto)) ?? '';
    if ($nombreCompleto === '') return ['', ''];
    $parts = preg_split('/\s+/', $nombreCompleto) ?: [];
    if (count($parts) === 1) return [$parts[0], ''];
    $apellido = array_pop($parts);
    $nombres = implode(' ', $parts);
    return [$nombres, $apellido];
};

$formatRut = static function (string $rutCanon) use ($normalizeRut): string {
    $rutCanon = strtoupper(trim($rutCanon));
    $rutCanon = preg_replace('/[^0-9K-]/', '', $rutCanon);
    if ($rutCanon === null) $rutCanon = '';
    $rutCanon = trim((string)$rutCanon);
    if ($rutCanon === '') return '';
    if (strpos($rutCanon, '-') === false) {
        $rutCanon = $normalizeRut($rutCanon);
    }
    if ($rutCanon === '') return '';
    [$num, $dv] = explode('-', $rutCanon, 2);
    $num = preg_replace('/[^0-9]/', '', (string)$num) ?? '';
    $num = ltrim($num, '0');
    if ($num === '') $num = '0';
    $rev = strrev($num);
    $parts = str_split($rev, 3);
    $withDots = strrev(implode('.', $parts));
    return $withDots . '-' . $dv;
};

$parseCsv = static function (string $path): array {
    $rows = [];
    $handle = fopen($path, 'rb');
    if ($handle === false) return $rows;
    $firstLine = fgets($handle);
    if ($firstLine === false) {
        fclose($handle);
        return $rows;
    }
    $bom = pack('CCC', 0xEF, 0xBB, 0xBF);
    if (strncmp($firstLine, $bom, 3) === 0) {
        $firstLine = substr($firstLine, 3);
    }
    $delimiter = ',';
    if (substr_count($firstLine, ';') > substr_count($firstLine, ',')) $delimiter = ';';
    $firstRow = str_getcsv($firstLine, $delimiter);
    $rows[] = $firstRow;
    while (($row = fgetcsv($handle, 0, $delimiter)) !== false) {
        $rows[] = $row;
    }
    fclose($handle);
    return $rows;
};

$parseUploadRows = static function (string $tmp, string $name) use ($parseCsv): array {
    $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
    if (in_array($ext, ['xlsx', 'xls'], true)) {
        require_once __DIR__ . '/lib/SimpleXLSX.php';
        if (!class_exists(\Shuchkin\SimpleXLSX::class)) {
            throw new Exception('Lector de Excel no disponible');
        }
        $xlsx = \Shuchkin\SimpleXLSX::parse($tmp);
        if (!$xlsx) {
            throw new Exception('No se pudo leer el archivo Excel');
        }
        $rows = $xlsx->rows();
        if (!is_array($rows) && $rows instanceof Traversable) {
            $rows = iterator_to_array($rows, false);
        }
        return is_array($rows) ? $rows : [];
    }
    if ($ext === 'csv') {
        return $parseCsv($tmp);
    }
    throw new Exception('Formato no soportado. Use CSV o Excel');
};

$filterRows = static function (array $rows): array {
    $out = [];
    foreach ($rows as $r) {
        if (!is_array($r)) continue;
        $has = false;
        foreach ($r as $v) {
            if (trim((string)$v) !== '') {
                $has = true;
                break;
            }
        }
        if ($has) $out[] = $r;
    }
    return array_values($out);
};

$detectHeaderMap = static function (array $header, array $aliases): array {
    $map = [];
    $header = array_map(static function ($v) {
        $v = mb_strtolower(trim((string)$v));
        $v = preg_replace('/\s+/', ' ', $v);
        return $v ?? '';
    }, $header);
    foreach ($header as $i => $col) {
        foreach ($aliases as $key => $names) {
            if (in_array($col, $names, true)) {
                $map[$key] = $i;
            }
        }
    }
    return $map;
};

$downloadTemplate = static function (string $tipo, string $formato): void {
    $tipo = strtolower(trim($tipo));
    $formato = strtolower(trim($formato));

    $templates = [
        'estudiantes' => [
            'headers' => ['anio_lectivo', 'nombre', 'apellidos', 'sexo', 'rut_estudiante', 'rut_estudiante_normalizado', 'usuario_estudiante', 'clave_temporal_estudiante', 'fecha_nacimiento', 'id_curso', 'fecha_retiro', 'estado_matricula', 'rut_apoderado', 'rut_apoderado_normalizado', 'nombre_apoderado', 'apellidos_apoderado', 'email_apoderado', 'usuario_apoderado', 'clave_temporal_apoderado', 'llave_carga_anual', 'forzar_cambio_clave'],
        ],
        'apoderados' => [
            'headers' => ['rut', 'nombres', 'apellidos', 'email', 'telefono', 'estudiante_rut', 'parentesco', 'principal'],
        ],
        'docentes' => [
            'headers' => ['rut', 'nombres', 'apellidos', 'email', 'genero', 'tipo'],
        ],
        'asignaciones' => [
            'headers' => ['curso', 'asignatura', 'profesor_rut', 'estudiante_rut'],
        ],
    ];

    if (!isset($templates[$tipo])) {
        http_response_code(404);
        echo 'Plantilla no encontrada';
        exit;
    }

    $headers = $templates[$tipo]['headers'];

    if ($tipo === 'estudiantes' && $formato === 'xlsx') {
        $downloadFilename = 'plantilla_carga_estudiantes_apoderados.xlsx';
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="' . $downloadFilename . '"');
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('Pragma: no-cache');

        if (class_exists('ZipArchive')) {
            require_once __DIR__ . '/lib/xlsxwriter.class.php';

            $sheetName = 'Libro de Matrícula';
            $writer = new XLSXWriter();
            if (is_dir('C:\\xampp\\tmp') && is_writable('C:\\xampp\\tmp')) {
                $writer->setTempDir('C:\\xampp\\tmp');
            }

            $headerTypes = [
                'anio_lectivo' => 'string',
                'nombre' => 'string',
                'apellidos' => 'string',
                'sexo' => 'string',
                'rut_estudiante' => 'string',
                'rut_estudiante_normalizado' => 'string',
                'usuario_estudiante' => 'string',
                'clave_temporal_estudiante' => 'string',
                'fecha_nacimiento' => 'date',
                'id_curso' => 'string',
                'fecha_retiro' => 'date',
                'estado_matricula' => 'string',
                'rut_apoderado' => 'string',
                'rut_apoderado_normalizado' => 'string',
                'nombre_apoderado' => 'string',
                'apellidos_apoderado' => 'string',
                'email_apoderado' => 'string',
                'usuario_apoderado' => 'string',
                'clave_temporal_apoderado' => 'string',
                'llave_carga_anual' => 'string',
                'forzar_cambio_clave' => 'string',
            ];

            $writer->writeSheetHeader($sheetName, $headerTypes, [
                'widths' => [12, 35, 38, 12, 18, 26, 20, 26, 19, 20, 15, 18, 18, 26, 31, 28, 57, 20, 26, 22, 20],
                'auto_filter' => 0,
                'freeze_rows' => 0,
                'freeze_columns' => 0,
                'font-style' => 'bold',
                'fill' => '#1F4E79',
                'color' => '#FFFFFF',
                'halign' => 'center',
                'valign' => 'center',
            ]);

            $writer->writeToStdOut();
            exit;
        }

        defined('ENT_XML1') or define('ENT_XML1', 16);
        $escapeXml = static function (string $v): string { return htmlspecialchars($v, ENT_QUOTES | ENT_XML1 | ENT_SUBSTITUTE); };

        $headersXlsx = ['anio_lectivo', 'nombre', 'apellidos', 'sexo', 'rut_estudiante', 'rut_estudiante_normalizado', 'usuario_estudiante', 'clave_temporal_estudiante', 'fecha_nacimiento', 'id_curso', 'fecha_retiro', 'estado_matricula', 'rut_apoderado', 'rut_apoderado_normalizado', 'nombre_apoderado', 'apellidos_apoderado', 'email_apoderado', 'usuario_apoderado', 'clave_temporal_apoderado', 'llave_carga_anual', 'forzar_cambio_clave'];
        $widths = [12, 35, 38, 12, 18, 26, 20, 26, 19, 20, 15, 18, 18, 26, 31, 28, 57, 20, 26, 22, 20];
        $colLetter = static function (int $index): string {
            $index += 1;
            $out = '';
            while ($index > 0) {
                $mod = ($index - 1) % 26;
                $out = chr(65 + $mod) . $out;
                $index = (int)(($index - 1) / 26);
            }
            return $out;
        };
        $cells = '';
        foreach ($headersXlsx as $i => $h) {
            $cells .= '<c r="' . $colLetter($i) . '1" t="inlineStr" s="1"><is><t>' . $escapeXml($h) . '</t></is></c>';
        }

        $colsXml = '';
        foreach ($widths as $i => $w) {
            $col = $i + 1;
            $colsXml .= '<col min="' . $col . '" max="' . $col . '" width="' . $w . '" customWidth="1"/>';
        }

        $sheetXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<dimension ref="A1:U1"/>'
            . '<sheetViews><sheetView workbookViewId="0"/></sheetViews>'
            . '<cols>' . $colsXml . '</cols>'
            . '<sheetData><row r="1">' . $cells . '</row></sheetData>'
            . '</worksheet>';

        $stylesXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<fonts count="2">'
            . '<font><sz val="11"/><color theme="1"/><name val="Calibri"/><family val="2"/></font>'
            . '<font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/><family val="2"/></font>'
            . '</fonts>'
            . '<fills count="3">'
            . '<fill><patternFill patternType="none"/></fill>'
            . '<fill><patternFill patternType="gray125"/></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FF1F4E79"/><bgColor indexed="64"/></patternFill></fill>'
            . '</fills>'
            . '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="2">'
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            . '<xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
            . '</cellXfs>'
            . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
            . '</styleSheet>';

        $workbookXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheets><sheet name="Libro de Matrícula" sheetId="1" r:id="rId1"/></sheets>'
            . '</workbook>';

        $relsRootXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/package/2006/relationships/metadata/core-properties" Target="docProps/core.xml"/>'
            . '<Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/extended-properties" Target="docProps/app.xml"/>'
            . '</Relationships>';

        $relsWbXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            . '</Relationships>';

        $contentTypesXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            . '<Override PartName="/docProps/core.xml" ContentType="application/vnd.openxmlformats-package.core-properties+xml"/>'
            . '<Override PartName="/docProps/app.xml" ContentType="application/vnd.openxmlformats-officedocument.extended-properties+xml"/>'
            . '</Types>';

        $now = time();
        $created = gmdate('Y-m-d\\TH:i:s\\Z', $now);
        $coreXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<cp:coreProperties xmlns:cp="http://schemas.openxmlformats.org/package/2006/metadata/core-properties" xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:dcterms="http://purl.org/dc/terms/" xmlns:dcmitype="http://purl.org/dc/dcmitype/" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">'
            . '<dc:creator>Actitudinales</dc:creator>'
            . '<cp:lastModifiedBy>Actitudinales</cp:lastModifiedBy>'
            . '<dcterms:created xsi:type="dcterms:W3CDTF">' . $created . '</dcterms:created>'
            . '<dcterms:modified xsi:type="dcterms:W3CDTF">' . $created . '</dcterms:modified>'
            . '</cp:coreProperties>';

        $appXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Properties xmlns="http://schemas.openxmlformats.org/officeDocument/2006/extended-properties" xmlns:vt="http://schemas.openxmlformats.org/officeDocument/2006/docPropsVTypes">'
            . '<Application>Actitudinales</Application>'
            . '</Properties>';

        $dosTimeDate = static function (int $ts): array {
            $d = getdate($ts);
            $year = $d['year'] < 1980 ? 1980 : $d['year'];
            $dosDate = (($year - 1980) << 9) | ($d['mon'] << 5) | $d['mday'];
            $dosTime = ($d['hours'] << 11) | ($d['minutes'] << 5) | ((int)floor($d['seconds'] / 2));
            return [$dosTime, $dosDate];
        };

        $zipPack = static function (array $files) use ($dosTimeDate, $now): string {
            $data = '';
            $central = '';
            $offset = 0;
            $n = 0;
            foreach ($files as $name => $content) {
                $name = str_replace('\\', '/', (string)$name);
                $content = (string)$content;
                $crc = crc32($content);
                if ($crc < 0) $crc += 4294967296;
                $method = 0;
                $compressed = $content;
                if (function_exists('gzdeflate')) {
                    $deflated = gzdeflate($content);
                    if ($deflated !== false) {
                        $compressed = $deflated;
                        $method = 8;
                    }
                }
                $compSize = strlen($compressed);
                $uncompSize = strlen($content);
                [$dosTime, $dosDate] = $dosTimeDate($now);

                $localHeader = pack('VvvvvvVVVvv', 0x04034b50, 20, 0, $method, $dosTime, $dosDate, $crc, $compSize, $uncompSize, strlen($name), 0);
                $data .= $localHeader . $name . $compressed;

                $centralHeader = pack(
                    'VvvvvvvVVVvvvvvVV',
                    0x02014b50,
                    20,
                    20,
                    0,
                    $method,
                    $dosTime,
                    $dosDate,
                    $crc,
                    $compSize,
                    $uncompSize,
                    strlen($name),
                    0,
                    0,
                    0,
                    0,
                    0,
                    $offset
                );
                $central .= $centralHeader . $name;

                $offset = strlen($data);
                $n++;
            }

            $cdSize = strlen($central);
            $cdOffset = strlen($data);
            $eocd = pack('VvvvvVVv', 0x06054b50, 0, 0, $n, $n, $cdSize, $cdOffset, 0);
            return $data . $central . $eocd;
        };

        echo $zipPack([
            '[Content_Types].xml' => $contentTypesXml,
            '_rels/.rels' => $relsRootXml,
            'docProps/app.xml' => $appXml,
            'docProps/core.xml' => $coreXml,
            'xl/workbook.xml' => $workbookXml,
            'xl/_rels/workbook.xml.rels' => $relsWbXml,
            'xl/styles.xml' => $stylesXml,
            'xl/worksheets/sheet1.xml' => $sheetXml,
        ]);
        exit;
    }

    if ($formato === 'csv') {
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="plantilla_' . $tipo . '.csv"');
        echo "\xEF\xBB\xBF";
        echo implode(',', array_map(static function ($v) { return '"' . str_replace('"', '""', (string)$v) . '"'; }, $headers)) . "\n";
        exit;
    }

    if (in_array($formato, ['xls', 'excel'], true)) {
        header('Content-Type: application/vnd.ms-excel; charset=UTF-8');
        header('Content-Disposition: attachment; filename="plantilla_' . $tipo . '.xls"');
        echo "<table border='1'>";
        echo "<tr>";
        foreach ($headers as $h) {
            echo "<th>" . htmlspecialchars((string)$h, ENT_QUOTES, 'UTF-8') . "</th>";
        }
        echo "</tr>";
        echo "</table>";
        exit;
    }

    http_response_code(400);
    echo 'Formato no soportado';
    exit;
};

if (isset($_GET['descargar'])) {
    $downloadTemplate((string)$_GET['descargar'], (string)($_GET['formato'] ?? 'xls'));
}

try {
    $pdo = getDatabaseConnection();
} catch (Throwable $e) {
    $pdo = null;
}

if (isset($_POST['api']) && (string)$_POST['api'] === '1') {
    if ($pdo === null) $jsonResponse(['success' => false, 'error' => 'No se pudo conectar a la base de datos'], 500);

    $tipo = strtolower(trim((string)($_POST['tipo'] ?? '')));
    $modo = strtolower(trim((string)($_POST['modo'] ?? 'preview')));

    $schema = [
        'hasEstadoAlumno' => false,
        'hasObligatoria' => false,
    ];
    try {
        $schema['hasEstadoAlumno'] = (bool)$pdo->query("SHOW COLUMNS FROM alumnos LIKE 'estado'")->fetch(PDO::FETCH_NUM);
    } catch (Throwable $e) {
        $schema['hasEstadoAlumno'] = false;
    }
    try {
        $schema['hasObligatoria'] = (bool)$pdo->query("SHOW COLUMNS FROM curso_asignatura LIKE 'obligatoria'")->fetch(PDO::FETCH_NUM);
    } catch (Throwable $e) {
        $schema['hasObligatoria'] = false;
    }

    $cursosByName = [];
    $cursosById = [];
    foreach ($pdo->query("SELECT id_curso, nombre FROM cursos")->fetchAll(PDO::FETCH_ASSOC) as $c) {
        $name = trim((string)$c['nombre']);
        $id = (int)$c['id_curso'];
        $cursosByName[$name] = $id;
        $cursosById[$id] = $name;
    }
    $normalizeCurso = static function (string $curso): string {
        $curso = trim($curso);
        if ($curso === '') return '';
        $curso = mb_strtoupper($curso);
        if (function_exists('iconv')) {
            $converted = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $curso);
            if (is_string($converted) && $converted !== '') $curso = $converted;
        }
        $curso = str_replace(['º', '°', 'ª'], '', $curso);
        $curso = str_replace(['.', ',', ';', ':', '-', '_', '/', '\\', '(', ')', '[', ']', '{', '}'], ' ', $curso);
        $curso = preg_replace('/\s+/', ' ', $curso) ?? '';
        $curso = trim($curso);
        if ($curso === '') return '';
        $curso = preg_replace('/\bMEDIO\b/', 'MEDIA', $curso) ?? $curso;
        $curso = preg_replace('/\bMEDIA\b/', 'MEDIA', $curso) ?? $curso;
        $curso = preg_replace('/\bPROGRAMACION\b/', 'PROG', $curso) ?? $curso;
        $curso = preg_replace('/\bPROG\.\b/', 'PROG', $curso) ?? $curso;
        $curso = preg_replace('/\bPROG\b/', 'PROG', $curso) ?? $curso;
        $curso = preg_replace('/\s+/', ' ', $curso) ?? '';
        return trim($curso);
    };

    $cursoEquivalencias = [
        $normalizeCurso('3° Media A') => '3° Media PROG.',
        $normalizeCurso('4° Media A') => '4° Media PROG.',
    ];
    try {
        $hasEquivTable = (bool)$pdo->query("SHOW TABLES LIKE 'curso_equivalencias'")->fetchColumn();
        if ($hasEquivTable) {
            foreach ($pdo->query("SELECT origen, destino FROM curso_equivalencias")->fetchAll(PDO::FETCH_ASSOC) as $eq) {
                $origen = trim((string)($eq['origen'] ?? ''));
                $destino = trim((string)($eq['destino'] ?? ''));
                if ($origen === '' || $destino === '') continue;
                $k = $normalizeCurso($origen);
                if ($k !== '') $cursoEquivalencias[$k] = $destino;
            }
        }
    } catch (Throwable $e) {
    }

    if (!function_exists('mapCourseFromExcel')) {
        function mapCourseFromExcel(string $excelValue, array $cursosById, array $cursosByName, array $cursoEquivalencias, callable $normalizeCurso): array
        {
            $excelValue = trim((string)$excelValue);
            if ($excelValue === '') return ['id' => 0, 'nombre' => '', 'warning' => '', 'error' => ''];

            $isForbidden = static function (string $name) use ($normalizeCurso): bool {
                $k = $normalizeCurso($name);
                if ($k === '') return false;
                if (preg_match('/^([1-8])\s+BASICA\b/', $k, $m)) {
                    $nivel = (int)$m[1];
                    return $nivel > 0 && $nivel < 5;
                }
                return false;
            };

            if (preg_match('/^\d+$/', $excelValue)) {
                $idTry = (int)$excelValue;
                if (isset($cursosById[$idTry])) {
                    $nombre = (string)$cursosById[$idTry];
                    if ($isForbidden($nombre)) return ['id' => 0, 'nombre' => $nombre, 'warning' => '', 'error' => 'Curso no permitido (menor a 5° Básica): ' . $nombre];
                    return ['id' => $idTry, 'nombre' => $nombre, 'warning' => '', 'error' => ''];
                }
            }

            if (isset($cursosByName[$excelValue])) {
                if ($isForbidden($excelValue)) return ['id' => 0, 'nombre' => $excelValue, 'warning' => '', 'error' => 'Curso no permitido (menor a 5° Básica): ' . $excelValue];
                return ['id' => (int)$cursosByName[$excelValue], 'nombre' => $excelValue, 'warning' => '', 'error' => ''];
            }

            $k = $normalizeCurso($excelValue);
            if ($k !== '' && isset($cursoEquivalencias[$k])) {
                $destino = trim((string)$cursoEquivalencias[$k]);
                if ($destino !== '' && isset($cursosByName[$destino])) {
                    if ($isForbidden($destino)) return ['id' => 0, 'nombre' => $destino, 'warning' => '', 'error' => 'Curso no permitido (menor a 5° Básica): ' . $destino];
                    return [
                        'id' => (int)$cursosByName[$destino],
                        'nombre' => $destino,
                        'warning' => 'Curso homologado: ' . $excelValue . ' => ' . $destino,
                        'error' => '',
                    ];
                }
            }

            if ($isForbidden($excelValue)) return ['id' => 0, 'nombre' => $excelValue, 'warning' => '', 'error' => 'Curso no permitido (menor a 5° Básica): ' . $excelValue];
            return ['id' => 0, 'nombre' => $excelValue, 'warning' => '', 'error' => ''];
        }
    }

    $anioDefault = (int)date('Y');
    try {
        $hasConfigAcademica = (bool)$pdo->query("SHOW TABLES LIKE 'configuracion_academica'")->fetchColumn();
        if ($hasConfigAcademica) {
            $anioCfg = $pdo->query("SELECT anio FROM configuracion_academica WHERE id = 1")->fetchColumn();
            if ($anioCfg) $anioDefault = (int)$anioCfg;
        }
    } catch (Throwable $e) {
    }
    $asigByName = [];
    foreach ($pdo->query("SELECT id_asignatura, nombre FROM asignaturas")->fetchAll(PDO::FETCH_ASSOC) as $a) {
        $asigByName[trim((string)$a['nombre'])] = (int)$a['id_asignatura'];
    }

    $profesByRut = [];
    foreach ($pdo->query("SELECT id_profesor, rut FROM profesores")->fetchAll(PDO::FETCH_ASSOC) as $p) {
        $key = $normalizeRut((string)$p['rut']);
        if ($key !== '') $profesByRut[$key] = (int)$p['id_profesor'];
    }

    $alumnosByRut = [];
    $alumnosCursoById = [];
    foreach ($pdo->query("SELECT id_alumno, rut, id_curso FROM alumnos")->fetchAll(PDO::FETCH_ASSOC) as $a) {
        $key = $normalizeRut((string)$a['rut']);
        if ($key !== '') {
            $alumnosByRut[$key] = (int)$a['id_alumno'];
            $alumnosCursoById[(int)$a['id_alumno']] = (int)$a['id_curso'];
        }
    }

    $sessionKey = 'carga_masiva_' . $tipo;

    if ($modo === 'preview') {
        if (!isset($_FILES['archivo']) || !is_uploaded_file($_FILES['archivo']['tmp_name'])) {
            $jsonResponse(['success' => false, 'error' => 'Archivo no recibido'], 400);
        }
        try {
            $rows = $parseUploadRows($_FILES['archivo']['tmp_name'], (string)($_FILES['archivo']['name'] ?? ''));
            $rows = $filterRows($rows);
            if (count($rows) === 0) {
                $jsonResponse(['success' => false, 'error' => 'El archivo está vacío'], 400);
            }

            $header = $rows[0] ?? [];
            $idx = [];
            if ($tipo === 'estudiantes') {
                $aliases = [
                    'anio_lectivo' => ['anio_lectivo', 'año lectivo', 'ano lectivo', 'anio', 'año'],
                    'nombre' => ['nombre'],
                    'rut_estudiante' => ['rut_estudiante', 'rut estudiante', 'rut', 'rut alumno', 'rut_alumno'],
                    'rut_estudiante_normalizado' => ['rut_estudiante_normalizado'],
                    'usuario_estudiante' => ['usuario_estudiante'],
                    'clave_temporal_estudiante' => ['clave_temporal_estudiante', 'clave_temporal_alumno'],
                    'nombres' => ['nombres'],
                    'apellidos' => ['apellidos'],
                    'nombre_estudiante' => ['nombre_estudiante', 'nombre estudiante', 'estudiante', 'nombre alumno', 'nombre_alumno', 'alumno'],
                    'curso' => ['curso'],
                    'id_curso' => ['id_curso', 'curso id', 'id curso', 'idcurso'],
                    'fecha_retiro' => ['fecha_retiro', 'fecha retiro'],
                    'fecha_nacimiento' => ['fecha_nacimiento', 'fecha nacimiento'],
                    'sexo' => ['sexo'],
                    'rut_apoderado' => ['rut_apoderado', 'rut apoderado', 'apoderado rut', 'apoderado_rut'],
                    'rut_apoderado_normalizado' => ['rut_apoderado_normalizado'],
                    'apoderado_nombres' => ['apoderado', 'apoderado nombres', 'apoderado_nombres', 'apoderado nombre'],
                    'apoderado_apellidos' => ['apoderado apellidos', 'apoderado_apellidos'],
                    'nombre_apoderado' => ['nombre_apoderado', 'nombre apoderado', 'apoderado'],
                    'apellidos_apoderado' => ['apellidos_apoderado'],
                    'rut_appoderado' => ['rut_appoderado'],
                    'email_apoderado' => ['email_apoderado', 'email apoderado', 'apoderado email', 'apoderado_email', 'correo_apoderado', 'correo apoderado'],
                    'usuario_apoderado' => ['usuario_apoderado'],
                    'clave_temporal_apoderado' => ['clave_temporal_apoderado'],
                    'llave_carga_anual' => ['llave_carga_anual'],
                    'forzar_cambio_clave' => ['forzar_cambio_clave'],
                    'telefono_apoderado' => ['telefono_apoderado', 'teléfono_apoderado', 'telefono apoderado', 'teléfono apoderado', 'apoderado telefono', 'apoderado_telefono', 'apoderado teléfono'],
                    'parentesco' => ['parentesco'],
                    'estado_matricula' => ['estado_matricula'],
                ];
                $idx = [
                    'anio_lectivo' => 0,
                    'nombre' => 1,
                    'apellidos' => 2,
                    'sexo' => 3,
                    'rut_estudiante' => 4,
                    'rut_estudiante_normalizado' => 5,
                    'usuario_estudiante' => 6,
                    'clave_temporal_estudiante' => 7,
                    'fecha_nacimiento' => 8,
                    'id_curso' => 9,
                    'fecha_retiro' => 10,
                    'estado_matricula' => 11,
                    'rut_apoderado' => 12,
                    'rut_apoderado_normalizado' => 13,
                    'nombre_apoderado' => 14,
                    'apellidos_apoderado' => 15,
                    'email_apoderado' => 16,
                    'usuario_apoderado' => 17,
                    'clave_temporal_apoderado' => 18,
                    'llave_carga_anual' => 19,
                    'forzar_cambio_clave' => 20,
                ];
                $headerLower = array_map('mb_strtolower', array_map('trim', array_map('strval', $header)));
                $hasHeader = (in_array('rut', $headerLower, true) && (in_array('id_curso', $headerLower, true) || in_array('curso', $headerLower, true)))
                    || (in_array('anio_lectivo', $headerLower, true) || in_array('año lectivo', $headerLower, true) || in_array('ano lectivo', $headerLower, true));
                if ($hasHeader) {
                    $idx = array_merge($idx, $detectHeaderMap($header, $aliases));
                    array_shift($rows);
                }
            } elseif ($tipo === 'apoderados') {
                $aliases = [
                    'rut' => ['rut'],
                    'nombres' => ['nombres'],
                    'apellidos' => ['apellidos'],
                    'email' => ['email', 'correo'],
                    'telefono' => ['telefono', 'teléfono'],
                    'estudiante_rut' => ['estudiante_rut', 'rut estudiante', 'rut_estudiante'],
                    'parentesco' => ['parentesco'],
                    'principal' => ['principal'],
                ];
                $idx = [
                    'rut' => 0,
                    'nombres' => 1,
                    'apellidos' => 2,
                    'email' => 3,
                    'telefono' => 4,
                    'estudiante_rut' => 5,
                    'parentesco' => 6,
                    'principal' => 7,
                ];
                $headerLower = array_map('mb_strtolower', array_map('trim', array_map('strval', $header)));
                $hasHeader = in_array('nombres', $headerLower, true) && in_array('apellidos', $headerLower, true);
                if ($hasHeader) {
                    $idx = array_merge($idx, $detectHeaderMap($header, $aliases));
                    array_shift($rows);
                }
            } elseif ($tipo === 'docentes') {
                $aliases = [
                    'rut' => ['rut'],
                    'nombres' => ['nombres'],
                    'apellidos' => ['apellidos'],
                    'email' => ['email', 'correo'],
                    'genero' => ['genero', 'género'],
                    'tipo' => ['tipo'],
                ];
                $idx = [
                    'rut' => 0,
                    'nombres' => 1,
                    'apellidos' => 2,
                    'email' => 3,
                    'genero' => 4,
                    'tipo' => 5,
                ];
                $headerLower = array_map('mb_strtolower', array_map('trim', array_map('strval', $header)));
                $hasHeader = in_array('rut', $headerLower, true) && in_array('email', $headerLower, true);
                if ($hasHeader) {
                    $idx = array_merge($idx, $detectHeaderMap($header, $aliases));
                    array_shift($rows);
                }
            } elseif ($tipo === 'asignaciones') {
                $aliases = [
                    'curso' => ['curso'],
                    'asignatura' => ['asignatura', 'asignaturas'],
                    'profesor_rut' => ['profesor_rut', 'rut profesor', 'rut_profesor'],
                    'estudiante_rut' => ['estudiante_rut', 'rut estudiante', 'rut_estudiante'],
                ];
                $idx = [
                    'curso' => 0,
                    'asignatura' => 1,
                    'profesor_rut' => 2,
                    'estudiante_rut' => 3,
                ];
                $headerLower = array_map('mb_strtolower', array_map('trim', array_map('strval', $header)));
                $hasHeader = in_array('curso', $headerLower, true) && (in_array('asignatura', $headerLower, true) || in_array('asignaturas', $headerLower, true));
                if ($hasHeader) {
                    $idx = array_merge($idx, $detectHeaderMap($header, $aliases));
                    array_shift($rows);
                }
            } else {
                $jsonResponse(['success' => false, 'error' => 'Tipo no soportado'], 400);
            }

            $preview = [];
            $payload = [];
            $errores = [];
            $validos = 0;
            $invalidos = 0;
            $conAdvertencias = 0;
            $rechazadas = 0;
            $ignoradas = 0;
            $advertencias = [];
            $cursosFaltantesSet = [];

            $seen = [];
            $apSeen = [];

            foreach ($rows as $i => $r) {
                if (!is_array($r)) continue;
                $rowErrors = [];
                $rowWarnings = [];

                if ($tipo === 'estudiantes') {
                    $get = static function (array $row, array $map, string $key): string {
                        if (!isset($map[$key])) return '';
                        return trim((string)($row[$map[$key]] ?? ''));
                    };
                    $anio = $get($r, $idx, 'anio_lectivo');
                    $rutRaw = $get($r, $idx, 'rut_estudiante');
                    if ($rutRaw === '') $rutRaw = $get($r, $idx, 'rut');
                    $rut = $normalizeRut($rutRaw);
                    $estadoMatricula = mb_strtoupper($get($r, $idx, 'estado_matricula'));
                    $nombres = $get($r, $idx, 'nombre');
                    if ($nombres === '') $nombres = $get($r, $idx, 'nombres');
                    $apellidos = $get($r, $idx, 'apellidos');
                    $nombreCompleto = $get($r, $idx, 'nombre_estudiante');
                    $curso = $get($r, $idx, 'id_curso');
                    if ($curso === '') $curso = $get($r, $idx, 'curso');
                    $sexo = $get($r, $idx, 'sexo');
                    $sexoNorm = mb_strtolower(trim((string)$sexo));
                    if ($sexo !== '' && !in_array($sexoNorm, ['masculino', 'femenino', 'm', 'f', 'hombre', 'mujer'], true)) {
                        $rowWarnings[] = 'Sexo inválido (use Masculino o Femenino)';
                    }

                    $apRutRaw = $get($r, $idx, 'rut_apoderado');
                    if ($apRutRaw === '') $apRutRaw = $get($r, $idx, 'rut_appoderado');
                    $apRut = $normalizeRut($apRutRaw);
                    $apNombres = $get($r, $idx, 'nombre_apoderado');
                    if ($apNombres === '') $apNombres = $get($r, $idx, 'apoderado_nombres');
                    $apApellidos = $get($r, $idx, 'apellidos_apoderado');
                    if ($apApellidos === '') $apApellidos = $get($r, $idx, 'apoderado_apellidos');
                    $apNombreCompleto = $get($r, $idx, 'nombre_apoderado');
                    if ($apNombres === '' && $apNombreCompleto !== '') $apNombres = $apNombreCompleto;
                    $apEmail = $get($r, $idx, 'email_apoderado');
                    $apTelefono = $get($r, $idx, 'telefono_apoderado');
                    $parentesco = $get($r, $idx, 'parentesco');

                    if ($nombres === '' && $nombreCompleto !== '') {
                        [$nombresSplit, $apellidosSplit] = $splitNombreCompleto($nombreCompleto);
                        if ($nombres === '') $nombres = $nombresSplit;
                        if ($apellidos === '') $apellidos = $apellidosSplit;
                    }
                    if ($apNombres === '' && $apNombreCompleto !== '') {
                        [$apNombresSplit, $apApellidosSplit] = $splitNombreCompleto($apNombreCompleto);
                        if ($apNombres === '') $apNombres = $apNombresSplit;
                        if ($apApellidos === '') $apApellidos = $apApellidosSplit;
                    }

                    $anioEf = $anio !== '' ? (int)$anio : $anioDefault;
                    $estadoFila = 'procesar';
                    if ($estadoMatricula === 'RETIRADO') {
                        $estadoFila = 'ignorada';
                        $rowWarnings[] = 'Fila ignorada: estudiante con estado RETIRADO';
                    }
                    $courseMap = ['id' => 0, 'nombre' => $curso, 'warning' => '', 'error' => ''];
                    if ($estadoFila !== 'ignorada') {
                        $courseMap = mapCourseFromExcel($curso, $cursosById, $cursosByName, $cursoEquivalencias, $normalizeCurso);
                    }
                    $idCurso = (int)$courseMap['id'];
                    $cursoNombre = (string)$courseMap['nombre'];
                    if ((string)$courseMap['warning'] !== '') $rowWarnings[] = (string)$courseMap['warning'];

                    if ($estadoFila !== 'ignorada') {
                        if ($rut === '') $rowErrors[] = 'Falta rut_estudiante';
                        if ($curso === '') $rowErrors[] = 'Falta curso o id_curso';
                        if ($apRut === '') $rowErrors[] = 'Falta rut_apoderado';
                        if ($anioEf < 2000 || $anioEf > 2100) {
                            $rowErrors[] = 'Año lectivo inválido';
                        }
                        if ($rut !== '' && !$isValidRut($rut)) {
                            $rowErrors[] = 'RUT estudiante inválido: ' . $formatRut($rut);
                        }
                        if ($apRut !== '' && !$isValidRut($apRut)) {
                            $rowErrors[] = 'RUT apoderado inválido: ' . $formatRut($apRut);
                        }
                        if ($nombres === '' || $apellidos === '') $rowWarnings[] = 'Nombre estudiante incompleto';
                        if ((string)$courseMap['error'] !== '') $rowErrors[] = (string)$courseMap['error'];
                        if ($curso !== '' && $idCurso === 0 && (string)$courseMap['error'] === '') {
                            $rowErrors[] = 'Curso no existe: ' . $curso;
                            $cursosFaltantesSet[$curso] = true;
                        }
                        if ($rut !== '' && isset($seen['est_' . $rut])) {
                            $rowErrors[] = 'RUT duplicado en el archivo: ' . $formatRut($rut);
                        }
                        if ($rut !== '') $seen['est_' . $rut] = true;
                        if ($apNombres === '' || $apApellidos === '') $rowWarnings[] = 'Nombre apoderado incompleto';
                        if ($apEmail === '') $rowWarnings[] = 'Email apoderado vacío';
                        if ($apEmail !== '' && !filter_var($apEmail, FILTER_VALIDATE_EMAIL)) $rowWarnings[] = 'Email apoderado inválido';
                    }

                    if ($apRut !== '') {
                        $currentAp = [
                            'nombres' => mb_strtolower($apNombres),
                            'apellidos' => mb_strtolower($apApellidos),
                            'email' => mb_strtolower($apEmail),
                        ];
                        if (!isset($apSeen[$apRut])) {
                            $apSeen[$apRut] = $currentAp;
                        } else {
                            $prev = $apSeen[$apRut];
                            $diffs = [];
                            if ($currentAp['nombres'] !== '' && $prev['nombres'] !== '' && $currentAp['nombres'] !== $prev['nombres']) $diffs[] = 'nombre';
                            if ($currentAp['apellidos'] !== '' && $prev['apellidos'] !== '' && $currentAp['apellidos'] !== $prev['apellidos']) $diffs[] = 'apellidos';
                            if ($currentAp['email'] !== '' && $prev['email'] !== '' && $currentAp['email'] !== $prev['email']) $diffs[] = 'email';
                            if (count($diffs) > 0) $rowWarnings[] = 'Apoderado repetido con datos distintos: ' . implode(', ', $diffs);
                        }
                    }

                    $data = [
                        'anio_lectivo' => $anioEf,
                        'rut' => $rut,
                        'nombres' => $nombres,
                        'apellidos' => $apellidos,
                        'sexo' => $sexo,
                        'curso' => $cursoNombre !== '' ? $cursoNombre : $curso,
                        'id_curso' => $idCurso,
                        'estado_matricula' => $estadoMatricula,
                        'apoderado' => [
                            'nombres' => $apNombres,
                            'apellidos' => $apApellidos,
                            'rut' => $apRut,
                            'email' => $apEmail,
                            'telefono' => $apTelefono,
                            'parentesco' => $parentesco,
                        ],
                    ];
                    $payload[] = $data;
                    $ok = count($rowErrors) === 0;
                    $preview[] = [
                        'fila' => $i + 1,
                        'ok' => $ok,
                        'estado' => $estadoFila,
                        'errores' => $rowErrors,
                        'advertencias' => $rowWarnings,
                        'data' => $data,
                    ];
                } elseif ($tipo === 'apoderados') {
                    $rut = $normalizeRut((string)($r[$idx['rut']] ?? ''));
                    $nombres = trim((string)($r[$idx['nombres']] ?? ''));
                    $apellidos = trim((string)($r[$idx['apellidos']] ?? ''));
                    $email = trim((string)($r[$idx['email']] ?? ''));
                    $telefono = trim((string)($r[$idx['telefono']] ?? ''));
                    $estRut = $normalizeRut((string)($r[$idx['estudiante_rut']] ?? ''));
                    $parentesco = trim((string)($r[$idx['parentesco']] ?? ''));
                    $principal = trim((string)($r[$idx['principal']] ?? ''));

                    if ($nombres === '' || $apellidos === '') {
                        $rowErrors[] = 'Faltan datos obligatorios (nombres, apellidos)';
                    }
                    if ($rut === '' && $email === '') {
                        $rowErrors[] = 'Debe indicar rut o email';
                    }
                    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                        $rowErrors[] = 'Email no válido';
                    }
                    if ($estRut !== '' && !isset($alumnosByRut[$estRut])) {
                        $rowErrors[] = 'Estudiante no existe para estudiante_rut';
                    }
                    if ($rut !== '' && isset($seen['ap_' . $rut])) {
                        $rowErrors[] = 'RUT duplicado en el archivo: ' . $formatRut($rut);
                    }
                    if ($rut !== '') $seen['ap_' . $rut] = true;

                    $data = [
                        'rut' => $rut,
                        'nombres' => $nombres,
                        'apellidos' => $apellidos,
                        'email' => $email,
                        'telefono' => $telefono,
                        'estudiante_rut' => $estRut,
                        'parentesco' => $parentesco,
                        'principal' => $principal,
                    ];
                    $payload[] = $data;
                    $ok = count($rowErrors) === 0;
                    $preview[] = [
                        'fila' => $i + 1,
                        'ok' => $ok,
                        'errores' => $rowErrors,
                        'advertencias' => [],
                        'data' => $data,
                    ];
                } elseif ($tipo === 'docentes') {
                    $rut = $normalizeRut((string)($r[$idx['rut']] ?? ''));
                    $nombres = trim((string)($r[$idx['nombres']] ?? ''));
                    $apellidos = trim((string)($r[$idx['apellidos']] ?? ''));
                    $email = trim((string)($r[$idx['email']] ?? ''));
                    $genero = trim((string)($r[$idx['genero']] ?? ''));
                    $tipoDoc = trim((string)($r[$idx['tipo']] ?? ''));

                    if ($rut === '' || $nombres === '' || $apellidos === '' || $email === '' || $genero === '' || $tipoDoc === '') {
                        $rowErrors[] = 'Faltan datos obligatorios (rut, nombres, apellidos, email, genero, tipo)';
                    }
                    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                        $rowErrors[] = 'Email no válido';
                    }
                    if ($rut !== '' && isset($seen['doc_' . $rut])) {
                        $rowErrors[] = 'RUT duplicado en el archivo: ' . $formatRut($rut);
                    }
                    if ($rut !== '') $seen['doc_' . $rut] = true;

                    $genNorm = mb_strtolower($genero);
                    if ($genero !== '' && !in_array($genNorm, ['masculino', 'femenino'], true)) {
                        $rowErrors[] = 'Género inválido (use Masculino o Femenino)';
                    }
                    $tipoNorm = mb_strtolower($tipoDoc);
                    if ($tipoDoc !== '' && !in_array($tipoNorm, ['admin', 'administrador', 'profesor', 'docente'], true)) {
                        $rowErrors[] = 'Tipo inválido (use Admin o Profesor)';
                    }

                    $data = [
                        'rut' => $rut,
                        'nombres' => $nombres,
                        'apellidos' => $apellidos,
                        'email' => $email,
                        'genero' => $genero,
                        'tipo' => $tipoDoc,
                    ];
                    $payload[] = $data;
                    $ok = count($rowErrors) === 0;
                    $preview[] = [
                        'fila' => $i + 1,
                        'ok' => $ok,
                        'errores' => $rowErrors,
                        'advertencias' => [],
                        'data' => $data,
                    ];
                } elseif ($tipo === 'asignaciones') {
                    $curso = trim((string)($r[$idx['curso']] ?? ''));
                    $asignatura = trim((string)($r[$idx['asignatura']] ?? ''));
                    $profRut = $normalizeRut((string)($r[$idx['profesor_rut']] ?? ''));
                    $estRut = $normalizeRut((string)($r[$idx['estudiante_rut']] ?? ''));

                    if ($curso === '' || $asignatura === '') {
                        $rowErrors[] = 'Faltan datos obligatorios (curso, asignatura)';
                    }
                    if ($curso !== '' && !isset($cursosByName[$curso])) {
                        $rowErrors[] = 'Curso no existe: ' . $curso;
                    }
                    if ($asignatura !== '' && !isset($asigByName[$asignatura])) {
                        $rowErrors[] = 'Asignatura no existe: ' . $asignatura;
                    }
                    if ($profRut === '' && $estRut === '') {
                        $rowErrors[] = 'Debe indicar profesor_rut o estudiante_rut';
                    }
                    if ($profRut !== '' && !isset($profesByRut[$profRut])) {
                        $rowErrors[] = 'Profesor no existe para profesor_rut';
                    }
                    if ($estRut !== '' && !isset($alumnosByRut[$estRut])) {
                        $rowErrors[] = 'Estudiante no existe para estudiante_rut';
                    }
                    if ($estRut !== '' && isset($alumnosByRut[$estRut]) && $curso !== '' && isset($cursosByName[$curso])) {
                        $idAlumno = $alumnosByRut[$estRut];
                        $idCurso = $cursosByName[$curso];
                        if (($alumnosCursoById[$idAlumno] ?? null) !== $idCurso) {
                            $rowErrors[] = 'El estudiante no pertenece al curso indicado';
                        }
                    }

                    $data = [
                        'curso' => $curso,
                        'asignatura' => $asignatura,
                        'profesor_rut' => $profRut,
                        'estudiante_rut' => $estRut,
                    ];
                    $payload[] = $data;
                    $ok = count($rowErrors) === 0;
                    $preview[] = [
                        'fila' => $i + 1,
                        'ok' => $ok,
                        'errores' => $rowErrors,
                        'advertencias' => [],
                        'data' => $data,
                    ];
                }

                if (($preview[count($preview) - 1]['estado'] ?? 'procesar') === 'ignorada') {
                    $ignoradas++;
                    $advertencias = array_merge($advertencias, array_map(static function ($w) use ($i) { return 'Fila ' . ($i + 1) . ': ' . $w; }, $rowWarnings));
                } elseif (count($rowErrors) > 0) {
                    $invalidos++;
                    $rechazadas++;
                    $errores = array_merge($errores, array_map(static function ($e) use ($i) { return 'Fila ' . ($i + 1) . ': ' . $e; }, $rowErrors));
                } else {
                    $validos++;
                    if (count($rowWarnings) > 0) {
                        $conAdvertencias++;
                        $advertencias = array_merge($advertencias, array_map(static function ($w) use ($i) { return 'Fila ' . ($i + 1) . ': ' . $w; }, $rowWarnings));
                    }
                }
            }

            $_SESSION[$sessionKey] = [
                'rows' => $payload,
                'cursos_faltantes' => array_keys($cursosFaltantesSet),
                'created_at' => time(),
            ];

            $jsonResponse([
                'success' => true,
                'total' => count($payload),
                'validos' => $validos,
                'invalidos' => $invalidos,
                'con_advertencias' => $conAdvertencias,
                'rechazadas' => $rechazadas,
                'ignoradas' => $ignoradas,
                'cursos_faltantes' => array_keys($cursosFaltantesSet),
                'errores' => array_slice($errores, 0, 100),
                'advertencias' => array_slice($advertencias, 0, 100),
                'preview' => array_slice($preview, 0, 30),
            ]);
        } catch (Throwable $e) {
            $jsonResponse(['success' => false, 'error' => $e->getMessage()], 400);
        }
    }

    if ($modo === 'apply') {
        $payload = $_SESSION[$sessionKey]['rows'] ?? null;
        if (!is_array($payload) || count($payload) === 0) {
            $jsonResponse(['success' => false, 'error' => 'No hay datos para guardar. Primero suba un archivo.'], 400);
        }

        try {
            $result = [
                'insertados' => 0,
                'existentes' => 0,
                'omitidos' => 0,
                'errores' => [],
            ];

            if ($tipo === 'estudiantes') {
                $result = array_merge($result, [
                    'estudiantes_creados' => 0,
                    'estudiantes_actualizados' => 0,
                    'usuarios_estudiantes_creados' => 0,
                    'apoderados_creados' => 0,
                    'apoderados_actualizados' => 0,
                    'usuarios_apoderados_creados' => 0,
                    'matriculas_creadas' => 0,
                    'matriculas_actualizadas' => 0,
                    'vinculos_creados' => 0,
                    'filas_ok' => 0,
                    'filas_con_advertencias' => 0,
                    'filas_ignoradas' => 0,
                    'filas_rechazadas' => 0,
                    'advertencias' => [],
                    'cursos_faltantes' => [],
                ]);

                $pdo->exec("
                    CREATE TABLE IF NOT EXISTS anios_lectivos (
                        id_anio_lectivo int(11) NOT NULL AUTO_INCREMENT PRIMARY KEY,
                        anio year(4) NOT NULL,
                        nombre varchar(50) DEFAULT NULL,
                        activo tinyint(1) NOT NULL DEFAULT 0,
                        creado_en timestamp NOT NULL DEFAULT current_timestamp(),
                        UNIQUE KEY anio_unique (anio)
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
                ");
                $pdo->exec("
                    CREATE TABLE IF NOT EXISTS matriculas (
                        id_matricula int(11) NOT NULL AUTO_INCREMENT PRIMARY KEY,
                        id_alumno int(11) NOT NULL,
                        id_curso int(11) NOT NULL,
                        id_anio_lectivo int(11) NOT NULL,
                        creado_en timestamp NOT NULL DEFAULT current_timestamp(),
                        actualizado_en timestamp NULL DEFAULT NULL ON UPDATE current_timestamp(),
                        UNIQUE KEY alumno_anio_unique (id_alumno, id_anio_lectivo),
                        KEY id_curso (id_curso),
                        KEY id_anio_lectivo (id_anio_lectivo),
                        CONSTRAINT matriculas_ibfk_1 FOREIGN KEY (id_alumno) REFERENCES alumnos (id_alumno) ON DELETE CASCADE,
                        CONSTRAINT matriculas_ibfk_2 FOREIGN KEY (id_curso) REFERENCES cursos (id_curso) ON DELETE RESTRICT,
                        CONSTRAINT matriculas_ibfk_3 FOREIGN KEY (id_anio_lectivo) REFERENCES anios_lectivos (id_anio_lectivo) ON DELETE RESTRICT
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
                ");
                $pdo->exec("
                    CREATE TABLE IF NOT EXISTS apoderados (
                        id_apoderado int(11) NOT NULL AUTO_INCREMENT PRIMARY KEY,
                        rut varchar(12) DEFAULT NULL,
                        nombres varchar(100) DEFAULT NULL,
                        apellidos varchar(100) DEFAULT NULL,
                        email varchar(100) DEFAULT NULL,
                        telefono varchar(30) DEFAULT NULL,
                        creado_en timestamp NOT NULL DEFAULT current_timestamp(),
                        UNIQUE KEY rut_unique (rut)
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
                ");
                $pdo->exec("
                    CREATE TABLE IF NOT EXISTS alumno_apoderado (
                        id int(11) NOT NULL AUTO_INCREMENT PRIMARY KEY,
                        id_alumno int(11) NOT NULL,
                        id_apoderado int(11) NOT NULL,
                        parentesco varchar(50) DEFAULT NULL,
                        principal tinyint(1) NOT NULL DEFAULT 1,
                        creado_en timestamp NOT NULL DEFAULT current_timestamp(),
                        UNIQUE KEY alumno_apoderado_unique (id_alumno, id_apoderado),
                        KEY id_alumno (id_alumno),
                        KEY id_apoderado (id_apoderado),
                        CONSTRAINT alumno_apoderado_ibfk_1 FOREIGN KEY (id_alumno) REFERENCES alumnos (id_alumno) ON DELETE CASCADE,
                        CONSTRAINT alumno_apoderado_ibfk_2 FOREIGN KEY (id_apoderado) REFERENCES apoderados (id_apoderado) ON DELETE CASCADE
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
                ");

                $hasApIdUsuario = (bool)$pdo->query("SHOW COLUMNS FROM apoderados LIKE 'id_usuario'")->fetch(PDO::FETCH_NUM);
                if (!$hasApIdUsuario) {
                    $pdo->exec("ALTER TABLE apoderados ADD COLUMN id_usuario int(11) DEFAULT NULL");
                    $pdo->exec("ALTER TABLE apoderados ADD KEY id_usuario (id_usuario)");
                }

                $hasRoleApoderado = (bool)$pdo->query("SELECT 1 FROM roles WHERE id_rol = 5")->fetch(PDO::FETCH_NUM);
                if (!$hasRoleApoderado) {
                    $pdo->exec("INSERT INTO roles (id_rol, nombre, descripcion) VALUES (5, 'Apoderado', 'Acceso para apoderados a información del estudiante.')");
                }

                $anioByValue = [];
                foreach ($pdo->query("SELECT id_anio_lectivo, anio FROM anios_lectivos")->fetchAll(PDO::FETCH_ASSOC) as $y) {
                    $anioByValue[(int)$y['anio']] = (int)$y['id_anio_lectivo'];
                }

                $stmtAnioInsert = $pdo->prepare("INSERT INTO anios_lectivos (anio, nombre, activo) VALUES (:anio, :nombre, 0)");

                $stmtAlumnoFind = $pdo->prepare("
                    SELECT id_alumno, id_usuario, id_curso
                    FROM alumnos
                    WHERE REPLACE(REPLACE(LOWER(rut),'.',''),'-','') = :rut_clean
                    LIMIT 1
                ");
                $stmtAlumnoInsert = $schema['hasEstadoAlumno']
                    ? $pdo->prepare("INSERT INTO alumnos (rut, nombres, apellidos, id_curso, estado) VALUES (:rut, :nombres, :apellidos, :id_curso, 1)")
                    : $pdo->prepare("INSERT INTO alumnos (rut, nombres, apellidos, id_curso) VALUES (:rut, :nombres, :apellidos, :id_curso)");
                $stmtAlumnoUpdate = $schema['hasEstadoAlumno']
                    ? $pdo->prepare("UPDATE alumnos SET rut = :rut, nombres = :nombres, apellidos = :apellidos, id_curso = :id_curso, estado = 1 WHERE id_alumno = :id_alumno")
                    : $pdo->prepare("UPDATE alumnos SET rut = :rut, nombres = :nombres, apellidos = :apellidos, id_curso = :id_curso WHERE id_alumno = :id_alumno");
                $stmtAlumnoSetUsuario = $pdo->prepare("UPDATE alumnos SET id_usuario = :id_usuario WHERE id_alumno = :id_alumno");

                $stmtApFindRut = $pdo->prepare("
                    SELECT id_apoderado, id_usuario, nombres, apellidos, email, telefono
                    FROM apoderados
                    WHERE REPLACE(REPLACE(LOWER(rut),'.',''),'-','') = :rut_clean
                    LIMIT 1
                ");
                $stmtApInsert = $pdo->prepare("INSERT INTO apoderados (rut, nombres, apellidos, email, telefono, id_usuario) VALUES (:rut, :nombres, :apellidos, :email, :telefono, NULL)");
                $stmtApUpdate = $pdo->prepare("UPDATE apoderados SET rut = :rut, nombres = :nombres, apellidos = :apellidos, email = :email, telefono = :telefono WHERE id_apoderado = :id_apoderado");
                $stmtApSetUsuario = $pdo->prepare("UPDATE apoderados SET id_usuario = :id_usuario WHERE id_apoderado = :id_apoderado");

                $stmtLink = $pdo->prepare("INSERT IGNORE INTO alumno_apoderado (id_alumno, id_apoderado, parentesco, principal) VALUES (:id_alumno, :id_apoderado, :parentesco, 1)");

                $stmtMatSelect = $pdo->prepare("SELECT id_matricula FROM matriculas WHERE id_alumno = :id_alumno AND id_anio_lectivo = :id_anio_lectivo LIMIT 1");
                $stmtMatInsert = $pdo->prepare("INSERT INTO matriculas (id_alumno, id_curso, id_anio_lectivo) VALUES (:id_alumno, :id_curso, :id_anio_lectivo)");
                $stmtMatUpdate = $pdo->prepare("UPDATE matriculas SET id_curso = :id_curso WHERE id_matricula = :id_matricula");

                $stmtUserByUsername = $pdo->prepare("SELECT id_usuario FROM usuarios WHERE username = :username LIMIT 1");
                $stmtUserByAlumno = $pdo->prepare("SELECT id_usuario FROM usuarios WHERE id_alumno = :id_alumno LIMIT 1");
                $stmtUserGetImage = $pdo->prepare("SELECT imagen_perfil FROM usuarios WHERE id_usuario = :id_usuario LIMIT 1");
                $stmtUserUpdateImage = $pdo->prepare("UPDATE usuarios SET imagen_perfil = :imagen_perfil WHERE id_usuario = :id_usuario");
                $hasUserRut = dbColumnExists($pdo, 'usuarios', 'rut');
                $hasUserRutLimpio = dbColumnExists($pdo, 'usuarios', 'rut_limpio');
                $stmtUserUpdateRut = null;
                if ($hasUserRut || $hasUserRutLimpio) {
                    $sets = [];
                    if ($hasUserRut) $sets[] = "rut = :rut";
                    if ($hasUserRutLimpio) $sets[] = "rut_limpio = :rut_limpio";
                    $stmtUserUpdateRut = $pdo->prepare("UPDATE usuarios SET " . implode(', ', $sets) . " WHERE id_usuario = :id_usuario");
                }
                $stmtUserInsert = $pdo->prepare("
                    INSERT INTO usuarios (username, password, email, id_rol, imagen_perfil, cambio_password, id_alumno)
                    VALUES (:username, :password, :email, :id_rol, :imagen_perfil, 1, :id_alumno)
                ");
                $stmtUserSetAlumno = $pdo->prepare("UPDATE usuarios SET id_alumno = :id_alumno WHERE id_usuario = :id_usuario");

                $getRutClean = static function (string $rutCanon): string {
                    $rutCanon = preg_replace('/[^0-9kK]/', '', (string)$rutCanon) ?? '';
                    return strtolower((string)$rutCanon);
                };
                $getUltimos4 = static function (string $rutCanon): string {
                    $rutCanon = strtoupper(trim($rutCanon));
                    $rutCanon = preg_replace('/[^0-9K-]/', '', $rutCanon);
                    if ($rutCanon === null) $rutCanon = '';
                    $rutCanon = trim((string)$rutCanon);
                    if (strpos($rutCanon, '-') === false) return substr(preg_replace('/[^0-9]/', '', $rutCanon) ?? '', -4) ?: '';
                    [$num] = explode('-', $rutCanon, 2);
                    $num = preg_replace('/[^0-9]/', '', (string)$num) ?? '';
                    return substr($num, -4) ?: $num;
                };
                $makeUniqueUsername = static function (string $base) use ($stmtUserByUsername): string {
                    $candidate = $base;
                    $i = 2;
                    while (true) {
                        $stmtUserByUsername->execute([':username' => $candidate]);
                        $exists = (int)($stmtUserByUsername->fetchColumn() ?: 0);
                        if ($exists === 0) return $candidate;
                        $candidate = $base . '_' . $i;
                        $i++;
                    }
                };

                $apCache = [];
                $apSeen = [];
                $cursosFaltantesSet = [];

                $pdo->beginTransaction();
                foreach ($payload as $rowIndex => $r) {
                    try {
                        $anio = (int)($r['anio_lectivo'] ?? 0);
                        $rut = (string)($r['rut'] ?? '');
                        $nombres = trim((string)($r['nombres'] ?? ''));
                        $apellidos = trim((string)($r['apellidos'] ?? ''));
                        $sexo = trim((string)($r['sexo'] ?? ''));
                        $idCurso = (int)($r['id_curso'] ?? 0);
                        $curso = trim((string)($r['curso'] ?? ''));
                        $estadoMatricula = mb_strtoupper(trim((string)($r['estado_matricula'] ?? '')));
                        $ap = $r['apoderado'] ?? [];
                        $apRut = (string)($ap['rut'] ?? '');
                        $apNombres = trim((string)($ap['nombres'] ?? ''));
                        $apApellidos = trim((string)($ap['apellidos'] ?? ''));
                        $apEmail = trim((string)($ap['email'] ?? ''));
                        $apTelefono = trim((string)($ap['telefono'] ?? ''));
                        $parentesco = trim((string)($ap['parentesco'] ?? ''));

                        $rowErrors = [];
                        $rowWarnings = [];
                        if ($estadoMatricula === 'RETIRADO') {
                            $result['filas_ignoradas']++;
                            $result['advertencias'][] = 'Fila ' . ($rowIndex + 1) . ': Fila ignorada: estudiante con estado RETIRADO';
                            continue;
                        }
                        if ($anio < 2000 || $anio > 2100) $rowErrors[] = 'Año lectivo inválido';
                        if ($rut === '' || !$isValidRut($rut)) $rowErrors[] = 'RUT estudiante inválido';
                        if ($apRut === '' || !$isValidRut($apRut)) $rowErrors[] = 'RUT apoderado inválido';

                        if ($nombres === '' || $apellidos === '') $rowWarnings[] = 'Nombre estudiante incompleto';
                        if ($apNombres === '' || $apApellidos === '') $rowWarnings[] = 'Nombre apoderado incompleto';
                        $apEmailValid = null;
                        if ($apEmail === '') {
                            $rowWarnings[] = 'Email apoderado vacío';
                        } elseif (!filter_var($apEmail, FILTER_VALIDATE_EMAIL)) {
                            $rowWarnings[] = 'Email apoderado inválido';
                        } else {
                            $apEmailValid = $apEmail;
                        }
                        if ($idCurso <= 0) {
                            $courseMap = mapCourseFromExcel($curso, $cursosById, $cursosByName, $cursoEquivalencias, $normalizeCurso);
                            if ((string)$courseMap['warning'] !== '') $rowWarnings[] = (string)$courseMap['warning'];
                            if ((string)$courseMap['error'] !== '') $rowErrors[] = (string)$courseMap['error'];
                            $idCurso = (int)$courseMap['id'];
                        }
                        if ($idCurso <= 0) {
                            if ((string)($courseMap['error'] ?? '') === '') {
                                $rowErrors[] = 'Curso no existe';
                                if ($curso !== '') $cursosFaltantesSet[$curso] = true;
                            }
                        }

                        if (count($rowErrors) > 0) {
                            $result['omitidos']++;
                            $result['filas_rechazadas']++;
                            foreach ($rowErrors as $e) {
                                $result['errores'][] = 'Fila ' . ($rowIndex + 1) . ': ' . $e;
                            }
                            continue;
                        }

                        if (!isset($anioByValue[$anio])) {
                            $stmtAnioInsert->execute([
                                ':anio' => $anio,
                                ':nombre' => (string)$anio,
                            ]);
                            $anioByValue[$anio] = (int)$pdo->lastInsertId();
                        }
                        $idAnio = (int)$anioByValue[$anio];
                        $idCurso = (int)$idCurso;

                        $rutClean = $getRutClean($rut);
                        $stmtAlumnoFind->execute([':rut_clean' => $rutClean]);
                        $al = $stmtAlumnoFind->fetch(PDO::FETCH_ASSOC) ?: null;
                        $idAlumno = $al ? (int)$al['id_alumno'] : 0;
                        $idUsuarioAlumno = $al && isset($al['id_usuario']) ? (int)$al['id_usuario'] : 0;

                        if ($idAlumno === 0) {
                            $stmtAlumnoInsert->execute([
                                ':rut' => $formatRut($rut),
                                ':nombres' => $nombres,
                                ':apellidos' => $apellidos,
                                ':id_curso' => $idCurso,
                            ]);
                            $idAlumno = (int)$pdo->lastInsertId();
                            $alumnosByRut[$normalizeRut($rut)] = $idAlumno;
                            $result['estudiantes_creados']++;
                        } else {
                            $stmtAlumnoUpdate->execute([
                                ':rut' => $formatRut($rut),
                                ':nombres' => $nombres,
                                ':apellidos' => $apellidos,
                                ':id_curso' => $idCurso,
                                ':id_alumno' => $idAlumno,
                            ]);
                            $result['estudiantes_actualizados']++;
                        }

                        $stmtMatSelect->execute([':id_alumno' => $idAlumno, ':id_anio_lectivo' => $idAnio]);
                        $idMatricula = (int)($stmtMatSelect->fetchColumn() ?: 0);
                        if ($idMatricula === 0) {
                            $stmtMatInsert->execute([':id_alumno' => $idAlumno, ':id_curso' => $idCurso, ':id_anio_lectivo' => $idAnio]);
                            $result['matriculas_creadas']++;
                        } else {
                            $stmtMatUpdate->execute([':id_curso' => $idCurso, ':id_matricula' => $idMatricula]);
                            $result['matriculas_actualizadas']++;
                        }

                        $idUsuarioAlumno = $idUsuarioAlumno > 0 ? $idUsuarioAlumno : 0;
                        if ($idUsuarioAlumno === 0) {
                            $stmtUserByAlumno->execute([':id_alumno' => $idAlumno]);
                            $idUsuarioAlumno = (int)($stmtUserByAlumno->fetchColumn() ?: 0);
                        }
                        if ($idUsuarioAlumno === 0) {
                            $usernameBase = 'est_' . $rutClean;
                            $username = $makeUniqueUsername($usernameBase);
                            $tempPass = 'Est@' . $getUltimos4($formatRut($rut));
                            $sexoNorm = mb_strtolower(trim((string)$sexo));
                            $imagenEst = 'user_1.png';
                            if (in_array($sexoNorm, ['femenino', 'f', 'mujer'], true)) {
                                $imagenEst = 'user_2.png';
                            } elseif (in_array($sexoNorm, ['masculino', 'm', 'hombre'], true)) {
                                $imagenEst = 'user_1.png';
                            }
                            $stmtUserInsert->execute([
                                ':username' => $username,
                                ':password' => password_hash($tempPass, PASSWORD_DEFAULT),
                                ':email' => null,
                                ':id_rol' => 4,
                                ':imagen_perfil' => $imagenEst,
                                ':id_alumno' => $idAlumno,
                            ]);
                            $idUsuarioAlumno = (int)$pdo->lastInsertId();
                            $result['usuarios_estudiantes_creados']++;
                        } else {
                            $stmtUserSetAlumno->execute([':id_alumno' => $idAlumno, ':id_usuario' => $idUsuarioAlumno]);
                            $sexoNorm = mb_strtolower(trim((string)$sexo));
                            $imagenEst = '';
                            if (in_array($sexoNorm, ['femenino', 'f', 'mujer'], true)) {
                                $imagenEst = 'user_2.png';
                            } elseif (in_array($sexoNorm, ['masculino', 'm', 'hombre'], true)) {
                                $imagenEst = 'user_1.png';
                            }
                            if ($imagenEst !== '') {
                                $stmtUserGetImage->execute([':id_usuario' => $idUsuarioAlumno]);
                                $currImg = (string)($stmtUserGetImage->fetchColumn() ?: '');
                                $currImgNorm = trim($currImg);
                                if ($currImgNorm === '' || in_array($currImgNorm, ['user_1.png', 'user_2.png'], true)) {
                                    if ($currImgNorm !== $imagenEst) {
                                        $stmtUserUpdateImage->execute([
                                            ':imagen_perfil' => $imagenEst,
                                            ':id_usuario' => $idUsuarioAlumno,
                                        ]);
                                    }
                                }
                            }
                        }
                        if ($stmtUserUpdateRut && $idUsuarioAlumno > 0) {
                            $paramsRut = [':id_usuario' => $idUsuarioAlumno];
                            if ($hasUserRut) $paramsRut[':rut'] = $formatRut($rut);
                            if ($hasUserRutLimpio) $paramsRut[':rut_limpio'] = strtoupper((string)$rutClean);
                            $stmtUserUpdateRut->execute($paramsRut);
                        }
                        $stmtAlumnoSetUsuario->execute([':id_usuario' => $idUsuarioAlumno, ':id_alumno' => $idAlumno]);

                        $apRutClean = $getRutClean($apRut);
                        $apUpdateAllowed = true;
                        $apKey = $apRutClean;
                        $apCurrent = [
                            'nombres' => mb_strtolower($apNombres),
                            'apellidos' => mb_strtolower($apApellidos),
                            'email' => $apEmailValid !== null ? mb_strtolower($apEmailValid) : '',
                        ];
                        if (!isset($apSeen[$apKey])) {
                            $apSeen[$apKey] = $apCurrent;
                        } else {
                            $prev = $apSeen[$apKey];
                            $diffs = [];
                            if ($apCurrent['nombres'] !== '' && $prev['nombres'] !== '' && $apCurrent['nombres'] !== $prev['nombres']) $diffs[] = 'nombre';
                            if ($apCurrent['apellidos'] !== '' && $prev['apellidos'] !== '' && $apCurrent['apellidos'] !== $prev['apellidos']) $diffs[] = 'apellidos';
                            if ($apCurrent['email'] !== '' && $prev['email'] !== '' && $apCurrent['email'] !== $prev['email']) $diffs[] = 'email';
                            if (count($diffs) > 0) {
                                $rowWarnings[] = 'Apoderado repetido con datos distintos: ' . implode(', ', $diffs);
                                $apUpdateAllowed = false;
                            }
                        }

                        $idApoderado = 0;
                        $idUsuarioApoderado = 0;
                        $apRow = null;
                        if (isset($apCache[$apKey])) {
                            $idApoderado = (int)$apCache[$apKey]['id_apoderado'];
                            $idUsuarioApoderado = (int)$apCache[$apKey]['id_usuario'];
                        } else {
                            $stmtApFindRut->execute([':rut_clean' => $apRutClean]);
                            $apRow = $stmtApFindRut->fetch(PDO::FETCH_ASSOC) ?: null;
                            $idApoderado = $apRow ? (int)$apRow['id_apoderado'] : 0;
                            $idUsuarioApoderado = $apRow && isset($apRow['id_usuario']) ? (int)$apRow['id_usuario'] : 0;
                        }

                        if ($idApoderado === 0) {
                            $stmtApInsert->execute([
                                ':rut' => $formatRut($apRut),
                                ':nombres' => $apNombres,
                                ':apellidos' => $apApellidos,
                                ':email' => $apEmailValid,
                                ':telefono' => $apTelefono !== '' ? $apTelefono : null,
                            ]);
                            $idApoderado = (int)$pdo->lastInsertId();
                            $result['apoderados_creados']++;
                        } else {
                            if ($apUpdateAllowed) {
                                if (!$apRow) {
                                    $stmtApFindRut->execute([':rut_clean' => $apRutClean]);
                                    $apRow = $stmtApFindRut->fetch(PDO::FETCH_ASSOC) ?: null;
                                }
                                $existingN = $apRow ? (string)($apRow['nombres'] ?? '') : '';
                                $existingA = $apRow ? (string)($apRow['apellidos'] ?? '') : '';
                                $existingE = $apRow ? (string)($apRow['email'] ?? '') : '';
                                $existingT = $apRow ? (string)($apRow['telefono'] ?? '') : '';
                                $stmtApUpdate->execute([
                                    ':rut' => $formatRut($apRut),
                                    ':nombres' => $apNombres !== '' ? $apNombres : $existingN,
                                    ':apellidos' => $apApellidos !== '' ? $apApellidos : $existingA,
                                    ':email' => $apEmailValid !== null ? $apEmailValid : ($existingE !== '' ? $existingE : null),
                                    ':telefono' => $apTelefono !== '' ? $apTelefono : ($existingT !== '' ? $existingT : null),
                                    ':id_apoderado' => $idApoderado,
                                ]);
                                $result['apoderados_actualizados']++;
                            }
                        }

                        if ($idUsuarioApoderado === 0) {
                            $usernameBase = 'apo_' . $apRutClean;
                            $username = $makeUniqueUsername($usernameBase);
                            $tempPass = 'Apo@' . $getUltimos4($formatRut($apRut));
                            $stmtUserInsert->execute([
                                ':username' => $username,
                                ':password' => password_hash($tempPass, PASSWORD_DEFAULT),
                                ':email' => $apEmailValid,
                                ':id_rol' => 5,
                                ':imagen_perfil' => 'user_1.png',
                                ':id_alumno' => null,
                            ]);
                            $idUsuarioApoderado = (int)$pdo->lastInsertId();
                            $result['usuarios_apoderados_creados']++;
                            $stmtApSetUsuario->execute([':id_usuario' => $idUsuarioApoderado, ':id_apoderado' => $idApoderado]);
                        } else {
                            $stmtApSetUsuario->execute([':id_usuario' => $idUsuarioApoderado, ':id_apoderado' => $idApoderado]);
                        }

                        $apCache[$apKey] = [
                            'id_apoderado' => $idApoderado,
                            'id_usuario' => $idUsuarioApoderado,
                        ];

                        $stmtLink->execute([
                            ':id_alumno' => $idAlumno,
                            ':id_apoderado' => $idApoderado,
                            ':parentesco' => $parentesco !== '' ? $parentesco : null,
                        ]);
                        if ($stmtLink->rowCount() > 0) $result['vinculos_creados']++;

                        if (count($rowWarnings) > 0) {
                            $result['filas_con_advertencias']++;
                            foreach ($rowWarnings as $w) {
                                $result['advertencias'][] = 'Fila ' . ($rowIndex + 1) . ': ' . $w;
                            }
                        } else {
                            $result['filas_ok']++;
                        }
                    } catch (Throwable $e) {
                        $result['omitidos']++;
                        $result['filas_rechazadas']++;
                        $result['errores'][] = 'Fila ' . ($rowIndex + 1) . ': ' . $e->getMessage();
                    }
                }
            } elseif ($tipo === 'apoderados') {
                $pdo->exec("
                    CREATE TABLE IF NOT EXISTS apoderados (
                        id_apoderado int(11) NOT NULL AUTO_INCREMENT PRIMARY KEY,
                        rut varchar(12) DEFAULT NULL,
                        nombres varchar(100) DEFAULT NULL,
                        apellidos varchar(100) DEFAULT NULL,
                        email varchar(100) DEFAULT NULL,
                        telefono varchar(30) DEFAULT NULL,
                        creado_en timestamp NOT NULL DEFAULT current_timestamp(),
                        UNIQUE KEY rut_unique (rut)
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
                ");
                $pdo->exec("
                    CREATE TABLE IF NOT EXISTS alumno_apoderado (
                        id int(11) NOT NULL AUTO_INCREMENT PRIMARY KEY,
                        id_alumno int(11) NOT NULL,
                        id_apoderado int(11) NOT NULL,
                        parentesco varchar(50) DEFAULT NULL,
                        principal tinyint(1) NOT NULL DEFAULT 1,
                        creado_en timestamp NOT NULL DEFAULT current_timestamp(),
                        UNIQUE KEY alumno_apoderado_unique (id_alumno, id_apoderado),
                        KEY id_alumno (id_alumno),
                        KEY id_apoderado (id_apoderado),
                        CONSTRAINT alumno_apoderado_ibfk_1 FOREIGN KEY (id_alumno) REFERENCES alumnos (id_alumno) ON DELETE CASCADE,
                        CONSTRAINT alumno_apoderado_ibfk_2 FOREIGN KEY (id_apoderado) REFERENCES apoderados (id_apoderado) ON DELETE CASCADE
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
                ");

                $stmtInsert = $pdo->prepare("INSERT INTO apoderados (rut, nombres, apellidos, email, telefono) VALUES (:rut, :nombres, :apellidos, :email, :telefono)");
                $stmtLink = $pdo->prepare("INSERT IGNORE INTO alumno_apoderado (id_alumno, id_apoderado, parentesco, principal) VALUES (:id_alumno, :id_apoderado, :parentesco, :principal)");

                $apoderadosByRut = [];
                $apoderadosByEmail = [];
                try {
                    foreach ($pdo->query("SELECT id_apoderado, rut, email FROM apoderados")->fetchAll(PDO::FETCH_ASSOC) as $apRow) {
                        $kRut = $normalizeRut((string)($apRow['rut'] ?? ''));
                        if ($kRut !== '') $apoderadosByRut[$kRut] = (int)$apRow['id_apoderado'];
                        $kEmail = strtolower(trim((string)($apRow['email'] ?? '')));
                        if ($kEmail !== '') $apoderadosByEmail[$kEmail] = (int)$apRow['id_apoderado'];
                    }
                } catch (Throwable $e) {
                }

                $pdo->beginTransaction();
                foreach ($payload as $r) {
                    $rut = (string)($r['rut'] ?? '');
                    $nombres = trim((string)($r['nombres'] ?? ''));
                    $apellidos = trim((string)($r['apellidos'] ?? ''));
                    $email = trim((string)($r['email'] ?? ''));
                    $telefono = trim((string)($r['telefono'] ?? ''));
                    $estRut = (string)($r['estudiante_rut'] ?? '');
                    $parentesco = trim((string)($r['parentesco'] ?? ''));
                    $principalRaw = trim((string)($r['principal'] ?? ''));

                    if ($nombres === '' || $apellidos === '' || ($rut === '' && $email === '')) {
                        $result['omitidos']++;
                        continue;
                    }

                    $idAp = 0;
                    if ($rut !== '') $idAp = (int)($apoderadosByRut[$rut] ?? 0);
                    if ($idAp === 0 && $email !== '') $idAp = (int)($apoderadosByEmail[strtolower($email)] ?? 0);
                    if ($idAp === 0) {
                        $stmtInsert->execute([
                            ':rut' => $rut !== '' ? $formatRut($rut) : null,
                            ':nombres' => $nombres,
                            ':apellidos' => $apellidos,
                            ':email' => $email !== '' ? $email : null,
                            ':telefono' => $telefono !== '' ? $telefono : null,
                        ]);
                        $idAp = (int)$pdo->lastInsertId();
                        if ($rut !== '') $apoderadosByRut[$rut] = $idAp;
                        if ($email !== '') $apoderadosByEmail[strtolower($email)] = $idAp;
                        $result['insertados']++;
                    } else {
                        $result['existentes']++;
                    }

                    if ($idAp > 0 && $estRut !== '' && isset($alumnosByRut[$estRut])) {
                        $idAlumno = (int)$alumnosByRut[$estRut];
                        $principal = ($principalRaw === '' || $principalRaw === '1' || mb_strtolower($principalRaw) === 'si') ? 1 : 0;
                        $stmtLink->execute([
                            ':id_alumno' => $idAlumno,
                            ':id_apoderado' => $idAp,
                            ':parentesco' => $parentesco !== '' ? $parentesco : null,
                            ':principal' => $principal,
                        ]);
                    }
                }
            } elseif ($tipo === 'docentes') {
                $stmtUserCheck = $pdo->prepare("SELECT id_usuario FROM usuarios WHERE email = :email LIMIT 1");
                $stmtUserInsert = $pdo->prepare("INSERT INTO usuarios (email, password, id_rol, imagen_perfil, username, cambio_password) VALUES (:email, :password, :id_rol, :imagen, :username, 1)");
                $stmtProfInsert = $pdo->prepare("INSERT INTO profesores (id_usuario, nombres, apellidos, rut, genero) VALUES (:id_usuario, :nombres, :apellidos, :rut, :genero)");

                $pdo->beginTransaction();
                foreach ($payload as $r) {
                    $rut = (string)($r['rut'] ?? '');
                    $nombres = trim((string)($r['nombres'] ?? ''));
                    $apellidos = trim((string)($r['apellidos'] ?? ''));
                    $email = trim((string)($r['email'] ?? ''));
                    $genero = trim((string)($r['genero'] ?? ''));
                    $tipoDoc = trim((string)($r['tipo'] ?? ''));

                    if ($rut === '' || $nombres === '' || $apellidos === '' || $email === '' || $genero === '' || $tipoDoc === '') {
                        $result['omitidos']++;
                        continue;
                    }
                    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                        $result['omitidos']++;
                        continue;
                    }

                    $stmtUserCheck->execute([':email' => $email]);
                    if ($stmtUserCheck->fetchColumn()) {
                        $result['existentes']++;
                        continue;
                    }

                    $rutPassword = preg_replace('/[^0-9kK]/', '', $rut) ?? '';
                    $rutPassword = trim((string)$rutPassword);
                    if ($rutPassword === '') {
                        $result['omitidos']++;
                        continue;
                    }

                    $genNorm = mb_strtolower($genero);
                    $imagen = ($genNorm === 'masculino') ? 'user_1.png' : 'user_2.png';

                    $nombreLimpio = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $nombres) ?? '');
                    $apellidoLimpio = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $apellidos) ?? '');
                    $username = trim($nombreLimpio . "." . $apellidoLimpio, '.');
                    if ($username === '') $username = 'usuario' . time();

                    $tipoNorm = mb_strtolower($tipoDoc);
                    $idRolUsuario = in_array($tipoNorm, ['admin', 'administrador'], true) ? 2 : 3;

                    $stmtUserInsert->execute([
                        ':email' => $email,
                        ':password' => password_hash($rutPassword, PASSWORD_DEFAULT),
                        ':id_rol' => $idRolUsuario,
                        ':imagen' => $imagen,
                        ':username' => $username,
                    ]);
                    $idUsuario = (int)$pdo->lastInsertId();
                    $stmtProfInsert->execute([
                        ':id_usuario' => $idUsuario,
                        ':nombres' => $nombres,
                        ':apellidos' => $apellidos,
                        ':rut' => $formatRut($rut),
                        ':genero' => $genero,
                    ]);

                    $result['insertados']++;
                }
            } elseif ($tipo === 'asignaciones') {
                $anioLectivoId = getActiveAcademicYearId($pdo);
                $hasMallaAnual = $anioLectivoId && dbTableExists($pdo, 'curso_asignatura_anio');
                $hasPcaAnio = dbColumnExists($pdo, 'profesor_curso_asignatura', 'id_anio_lectivo');

                $stmtPCA = $hasPcaAnio
                    ? $pdo->prepare("INSERT IGNORE INTO profesor_curso_asignatura (id_profesor, id_curso, id_asignatura, id_anio_lectivo) VALUES (:id_profesor, :id_curso, :id_asignatura, :id_anio_lectivo)")
                    : $pdo->prepare("INSERT IGNORE INTO profesor_curso_asignatura (id_profesor, id_curso, id_asignatura) VALUES (:id_profesor, :id_curso, :id_asignatura)");

                $stmtCAA = $hasMallaAnual
                    ? $pdo->prepare("INSERT IGNORE INTO curso_asignatura_anio (id_curso, id_asignatura, id_anio_lectivo, activa, obligatoria) VALUES (:id_curso, :id_asignatura, :id_anio_lectivo, 1, 1)")
                    : null;
                $stmtCA = $schema['hasObligatoria']
                    ? $pdo->prepare("INSERT IGNORE INTO curso_asignatura (id_curso, id_asignatura, obligatoria) VALUES (:id_curso, :id_asignatura, :obligatoria)")
                    : $pdo->prepare("INSERT IGNORE INTO curso_asignatura (id_curso, id_asignatura) VALUES (:id_curso, :id_asignatura)");

                $pdo->beginTransaction();
                foreach ($payload as $r) {
                    $curso = trim((string)($r['curso'] ?? ''));
                    $asignatura = trim((string)($r['asignatura'] ?? ''));
                    $profRut = trim((string)($r['profesor_rut'] ?? ''));

                    if ($curso === '' || $asignatura === '' || !isset($cursosByName[$curso]) || !isset($asigByName[$asignatura])) {
                        $result['omitidos']++;
                        continue;
                    }
                    $idCurso = (int)$cursosByName[$curso];
                    $idAsig = (int)$asigByName[$asignatura];

                    if ($schema['hasObligatoria']) {
                        $stmtCA->execute([':id_curso' => $idCurso, ':id_asignatura' => $idAsig, ':obligatoria' => 0]);
                    } else {
                        $stmtCA->execute([':id_curso' => $idCurso, ':id_asignatura' => $idAsig]);
                    }

                    if ($stmtCAA) {
                        $stmtCAA->execute([
                            ':id_curso' => $idCurso,
                            ':id_asignatura' => $idAsig,
                            ':id_anio_lectivo' => $anioLectivoId,
                        ]);
                    }

                    if ($profRut !== '' && isset($profesByRut[$profRut])) {
                        $paramsPca = [
                            ':id_profesor' => (int)$profesByRut[$profRut],
                            ':id_curso' => $idCurso,
                            ':id_asignatura' => $idAsig,
                        ];
                        if ($hasPcaAnio) $paramsPca[':id_anio_lectivo'] = $anioLectivoId ?: null;
                        $stmtPCA->execute($paramsPca);
                    }

                    $result['insertados']++;
                }
            } else {
                throw new Exception('Tipo no soportado');
            }

            if ($pdo->inTransaction()) $pdo->commit();
            if ($tipo === 'estudiantes') {
                $result['cursos_faltantes'] = array_keys($cursosFaltantesSet ?? []);
            }
            unset($_SESSION[$sessionKey]);
            $jsonResponse(['success' => true, 'result' => $result]);
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $jsonResponse(['success' => false, 'error' => $e->getMessage()], 500);
        }
    }

    $jsonResponse(['success' => false, 'error' => 'Modo no soportado'], 400);
}
?>

<?php include 'includes/header.php'; ?>
<?php include 'includes/navbar.php'; ?>

<main class="admin-main">
    <div class="container-fluid">
        <div class="page-header">
            <div class="page-block">
                <div class="row align-items-center">
                    <div class="col-md-12">
                        <div class="page-header-title">
                            <h5 class="mb-0">Carga Masiva</h5>
                        </div>
                        <ul class="breadcrumb">
                            <li class="breadcrumb-item"><a href="dashboard.php"><i class="bi bi-house"></i></a></li>
                            <li class="breadcrumb-item active">Carga Masiva</li>
                        </ul>
                    </div>
                </div>
            </div>
        </div>

        <div class="row">
            <div class="col-12 mb-4">
                <div class="card shadow-sm border-0">
                    <div class="card-header bg-white border-bottom-0 d-flex align-items-center justify-content-between">
                        <div>
                            <h5 class="mb-0 text-primary">Importación masiva</h5>
                            <div class="text-muted small">1) Descargue la plantilla 2) Suba el archivo 3) Previsualice 4) Guarde</div>
                        </div>
                    </div>
                    <div class="card-body">
                        <div class="row g-3">
                            <div class="col-md-4">
                                <label class="form-label fw-bold">Tipo de carga</label>
                                <select id="tipoCarga" class="form-select">
                                    <option value="estudiantes">Estudiantes y apoderados (por año lectivo)</option>
                                </select>
                                <div class="form-text">
                                    Columnas mínimas: anio_lectivo, rut_estudiante, nombre_estudiante, curso, rut_apoderado, nombre_apoderado, email_apoderado, telefono_apoderado.
                                </div>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label fw-bold">Descargar plantilla</label>
                                <div class="d-flex gap-2">
                                    <a id="btnPlantillaExcel" class="btn btn-outline-success w-100" href="carga_masiva.php?descargar=estudiantes&formato=xls">
                                        <i class="bi bi-file-earmark-excel me-1"></i> Descargar plantilla
                                    </a>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label fw-bold">Importar archivo</label>
                                <form id="formUpload" enctype="multipart/form-data" class="cm-upload">
                                    <input type="file" class="d-none" name="archivo" id="archivo" accept=".csv,.xls,.xlsx">

                                    <div id="dropzone" class="cm-dropzone" role="button" tabindex="0">
                                        <div class="cm-dropzone-icon">
                                            <i class="bi bi-cloud-arrow-up"></i>
                                        </div>
                                        <div class="cm-dropzone-title">Arrastra y suelta el archivo aquí</div>
                                        <div class="cm-dropzone-subtitle">o haz clic para seleccionarlo (CSV, XLS, XLSX)</div>
                                    </div>

                                    <div id="fileMeta" class="cm-filemeta d-none">
                                        <div class="cm-filemeta-left">
                                            <div class="cm-filemeta-ico"><i class="bi bi-file-earmark-text"></i></div>
                                            <div class="cm-filemeta-text">
                                                <div id="fileName" class="cm-filemeta-name"></div>
                                                <div id="fileSize" class="cm-filemeta-size"></div>
                                            </div>
                                        </div>
                                        <div class="cm-filemeta-right">
                                            <span id="fileStateBadge" class="badge rounded-pill text-bg-light border">Sin archivo</span>
                                        </div>
                                    </div>

                                    <div id="uploadProgressWrap" class="progress cm-progress d-none" role="progressbar" aria-valuemin="0" aria-valuemax="100">
                                        <div id="uploadProgressBar" class="progress-bar progress-bar-striped progress-bar-animated" style="width: 0%"></div>
                                    </div>
                                    <div id="uploadStatus" class="cm-upload-status text-muted small mt-2">Seleccione un archivo para comenzar.</div>

                                    <div class="d-flex gap-2 mt-3">
                                        <button type="button" id="btnSelectFile" class="btn btn-outline-primary cm-btn">
                                            <i class="bi bi-folder2-open me-1"></i> Seleccionar
                                        </button>
                                        <button type="button" id="btnClearFile" class="btn btn-outline-secondary cm-btn" disabled>
                                            <i class="bi bi-x-circle me-1"></i> Limpiar
                                        </button>
                                        <button type="submit" id="btnPreview" class="btn btn-primary cm-btn ms-auto" disabled>
                                            <i class="bi bi-search me-1"></i> Procesar
                                        </button>
                                    </div>
                                </form>
                            </div>
                        </div>

                        <div class="row mt-4">
                            <div class="col-12">
                                <div id="resumen" class="d-none"></div>
                            </div>
                            <div class="col-12">
                                <div id="errores" class="alert alert-danger d-none"></div>
                            </div>
                            <div class="col-12">
                                <div id="advertencias" class="alert alert-warning d-none"></div>
                            </div>
                            <div class="col-12">
                                <div id="cursosFaltantes" class="alert alert-info d-none"></div>
                            </div>
                            <div class="col-12">
                                <div class="card cm-card d-none" id="previewWrap">
                                    <div class="card-header bg-white d-flex align-items-center justify-content-between">
                                        <div class="d-flex align-items-center gap-2">
                                            <i class="bi bi-table text-primary"></i>
                                            <div class="fw-semibold">Previsualización</div>
                                        </div>
                                        <div class="text-muted small">Se muestran las primeras filas</div>
                                    </div>
                                    <div class="table-responsive cm-table-wrap">
                                        <table class="table table-hover align-middle mb-0 cm-table">
                                            <thead>
                                                <tr>
                                                    <th class="cm-th" style="width: 90px">Fila</th>
                                                    <th class="cm-th" style="width: 130px">Estado</th>
                                                    <th class="cm-th">Datos</th>
                                                    <th class="cm-th" style="width: 360px">Errores</th>
                                                </tr>
                                            </thead>
                                            <tbody id="previewBody"></tbody>
                                        </table>
                                    </div>
                                </div>
                            </div>
                        </div>

                    </div>
                </div>
            </div>
        </div>

    </div>
</main>

<div id="actionBar" class="cm-actionbar d-none">
    <div class="container-fluid d-flex align-items-center justify-content-end gap-2">
        <button id="btnGuardar" class="btn btn-success cm-btn cm-btn-primary" type="button">
            <i class="bi bi-save me-1"></i> Guardar
        </button>
    </div>
</div>

<style>
.admin-main{padding-bottom:92px}
.cm-card{border:0;border-radius:16px;box-shadow:0 .5rem 1.5rem rgba(16,24,40,.08)}
.cm-upload{border-radius:16px}
.cm-dropzone{border:1px dashed rgba(15,23,42,.28);background:linear-gradient(180deg,rgba(248,250,252,.9),rgba(255,255,255,.9));border-radius:16px;padding:18px 16px;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:6px;min-height:140px;transition:all .18s ease;cursor:pointer;user-select:none}
.cm-dropzone:focus{outline:none;box-shadow:0 0 0 .25rem rgba(13,110,253,.15)}
.cm-dropzone.cm-dragover{border-color:rgba(13,110,253,.55);background:linear-gradient(180deg,rgba(239,246,255,.9),rgba(255,255,255,.9));transform:translateY(-1px)}
.cm-dropzone-icon{width:54px;height:54px;border-radius:16px;display:grid;place-items:center;background:rgba(13,110,253,.08);color:#0d6efd}
.cm-dropzone-icon i{font-size:28px}
.cm-dropzone-title{font-weight:650;color:#0f172a}
.cm-dropzone-subtitle{font-size:.875rem;color:#64748b;text-align:center}
.cm-filemeta{margin-top:12px;border:1px solid rgba(15,23,42,.08);border-radius:14px;padding:12px 12px;display:flex;align-items:center;justify-content:space-between;gap:12px;background:#fff}
.cm-filemeta-left{display:flex;align-items:center;gap:10px;min-width:0}
.cm-filemeta-ico{width:36px;height:36px;border-radius:12px;display:grid;place-items:center;background:rgba(2,132,199,.08);color:#0284c7;flex:0 0 auto}
.cm-filemeta-name{font-weight:600;color:#0f172a;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;max-width:240px}
.cm-filemeta-size{font-size:.8125rem;color:#64748b}
.cm-progress{height:10px;border-radius:999px;margin-top:10px;background:rgba(15,23,42,.06)}
.cm-progress .progress-bar{border-radius:999px}
.cm-btn{border-radius:12px;padding:.6rem .9rem;font-weight:600}
.cm-btn-primary{box-shadow:0 .35rem .9rem rgba(22,163,74,.18)}
.cm-upload-status{min-height:18px}

.cm-stat-grid{display:grid;grid-template-columns:repeat(6,minmax(0,1fr));gap:12px}
@media (max-width: 992px){.cm-stat-grid{grid-template-columns:repeat(3,minmax(0,1fr))}}
@media (max-width: 576px){.cm-stat-grid{grid-template-columns:repeat(2,minmax(0,1fr))}}
.cm-stat{border:1px solid rgba(15,23,42,.06);background:#fff;border-radius:16px;padding:12px 12px;box-shadow:0 .5rem 1.25rem rgba(16,24,40,.06)}
.cm-stat-top{display:flex;align-items:center;justify-content:space-between;gap:8px}
.cm-stat-ico{width:36px;height:36px;border-radius:14px;display:grid;place-items:center}
.cm-stat-label{font-size:.78rem;color:#64748b;font-weight:700;letter-spacing:.02em;text-transform:uppercase}
.cm-stat-value{font-size:1.25rem;font-weight:750;color:#0f172a;line-height:1.15}
.cm-ico-total{background:rgba(2,132,199,.10);color:#0284c7}
.cm-ico-ok{background:rgba(22,163,74,.10);color:#16a34a}
.cm-ico-warn{background:rgba(245,158,11,.12);color:#b45309}
.cm-ico-ign{background:rgba(100,116,139,.12);color:#475569}
.cm-ico-rej{background:rgba(239,68,68,.10);color:#dc2626}
.cm-ico-map{background:rgba(59,130,246,.12);color:#2563eb}

.cm-table-wrap{border-top:1px solid rgba(15,23,42,.06)}
.cm-table thead th{position:sticky;top:0;background:rgba(248,250,252,.92);backdrop-filter:saturate(180%) blur(10px);z-index:2;border-bottom:1px solid rgba(15,23,42,.08);font-size:.8rem;letter-spacing:.02em;text-transform:uppercase;color:#475569}
.cm-table tbody tr:nth-child(even){background:rgba(248,250,252,.45)}
.cm-table tbody tr:hover{background:rgba(239,246,255,.55)}
.cm-rownum{display:inline-flex;align-items:center;justify-content:center;min-width:44px;padding:.15rem .5rem;border-radius:999px;background:rgba(15,23,42,.06);font-weight:700;color:#0f172a}

.cm-badge{display:inline-flex;align-items:center;gap:6px;border-radius:999px;padding:.35rem .6rem;font-weight:800;font-size:.78rem}
.cm-badge i{font-size:.9rem}
.cm-b-ok{background:rgba(22,163,74,.10);color:#15803d;border:1px solid rgba(22,163,74,.18)}
.cm-b-warn{background:rgba(245,158,11,.14);color:#92400e;border:1px solid rgba(245,158,11,.22)}
.cm-b-rej{background:rgba(239,68,68,.10);color:#b91c1c;border:1px solid rgba(239,68,68,.18)}
.cm-b-ign{background:rgba(100,116,139,.12);color:#475569;border:1px solid rgba(100,116,139,.20)}
.cm-b-map{background:rgba(59,130,246,.12);color:#1d4ed8;border:1px solid rgba(59,130,246,.22)}

.cm-data{display:grid;grid-template-columns:1fr 1fr;gap:10px}
@media (max-width: 992px){.cm-data{grid-template-columns:1fr}}
.cm-box{border:1px solid rgba(15,23,42,.06);border-radius:14px;padding:10px 10px;background:#fff}
.cm-box-title{display:flex;align-items:center;gap:8px;font-weight:800;color:#0f172a;margin-bottom:8px}
.cm-box-title small{font-weight:800;color:#64748b;text-transform:uppercase;font-size:.72rem;letter-spacing:.03em}
.cm-kv{display:grid;grid-template-columns:92px 1fr;gap:6px 10px}
.cm-k{font-size:.72rem;color:#64748b;text-transform:uppercase;letter-spacing:.03em;font-weight:800}
.cm-v{font-weight:650;color:#0f172a;min-width:0;overflow:hidden;text-overflow:ellipsis}

.cm-msgs{display:flex;flex-direction:column;gap:8px}
.cm-msg{border-radius:12px;padding:8px 10px;border:1px solid rgba(15,23,42,.06);background:#fff}
.cm-msg-title{font-weight:850;font-size:.78rem;letter-spacing:.02em;text-transform:uppercase;margin-bottom:6px;color:#475569}
.cm-pill{display:inline-flex;align-items:center;gap:6px;border-radius:999px;padding:.25rem .55rem;font-weight:750;font-size:.78rem}
.cm-pill + .cm-pill{margin-left:6px}
.cm-pill-err{background:rgba(239,68,68,.10);color:#b91c1c;border:1px solid rgba(239,68,68,.18)}
.cm-pill-warn{background:rgba(245,158,11,.14);color:#92400e;border:1px solid rgba(245,158,11,.22)}
.cm-pill-info{background:rgba(59,130,246,.12);color:#1d4ed8;border:1px solid rgba(59,130,246,.22)}
.cm-pill-ok{background:rgba(22,163,74,.10);color:#15803d;border:1px solid rgba(22,163,74,.18)}

.cm-actionbar{position:fixed;left:0;right:0;bottom:0;z-index:1050;background:rgba(255,255,255,.85);backdrop-filter:saturate(180%) blur(12px);border-top:1px solid rgba(15,23,42,.08);padding:10px 12px;box-shadow:0 -0.5rem 1.25rem rgba(16,24,40,.08)}
</style>

<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script>
const tipoSelect = document.getElementById('tipoCarga');
const btnExcel = document.getElementById('btnPlantillaExcel');
const formUpload = document.getElementById('formUpload');
const fileInput = document.getElementById('archivo');
const dropzone = document.getElementById('dropzone');
const btnSelectFile = document.getElementById('btnSelectFile');
const btnClearFile = document.getElementById('btnClearFile');
const btnPreview = document.getElementById('btnPreview');
const fileMeta = document.getElementById('fileMeta');
const fileName = document.getElementById('fileName');
const fileSize = document.getElementById('fileSize');
const fileStateBadge = document.getElementById('fileStateBadge');
const uploadProgressWrap = document.getElementById('uploadProgressWrap');
const uploadProgressBar = document.getElementById('uploadProgressBar');
const uploadStatus = document.getElementById('uploadStatus');
const resumen = document.getElementById('resumen');
const errores = document.getElementById('errores');
const advertencias = document.getElementById('advertencias');
const cursosFaltantes = document.getElementById('cursosFaltantes');
const previewWrap = document.getElementById('previewWrap');
const previewBody = document.getElementById('previewBody');
const actionBar = document.getElementById('actionBar');
const btnGuardar = document.getElementById('btnGuardar');

function setPlantillaLinks() {
    const tipo = tipoSelect.value;
    btnExcel.href = `carga_masiva.php?descargar=${encodeURIComponent(tipo)}&formato=xlsx`;
}

function resetResultsUI() {
    resumen.classList.add('d-none');
    errores.classList.add('d-none');
    advertencias.classList.add('d-none');
    cursosFaltantes.classList.add('d-none');
    previewWrap.classList.add('d-none');
    actionBar.classList.add('d-none');
    btnGuardar.disabled = false;
    resumen.innerHTML = '';
    errores.innerHTML = '';
    advertencias.innerHTML = '';
    cursosFaltantes.innerHTML = '';
    previewBody.innerHTML = '';
}

function formatBytes(bytes) {
    const b = Number(bytes || 0);
    if (!Number.isFinite(b) || b <= 0) return '0 B';
    const units = ['B', 'KB', 'MB', 'GB'];
    const idx = Math.min(units.length - 1, Math.floor(Math.log(b) / Math.log(1024)));
    const val = b / Math.pow(1024, idx);
    return `${val.toFixed(val >= 10 || idx === 0 ? 0 : 1)} ${units[idx]}`;
}

function escapeHtml(input) {
    return String(input ?? '').replace(/[&<>"']/g, (m) => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[m]));
}

let selectedFile = null;
let uploadState = 'empty';

function setUploadState(nextState, opts = {}) {
    uploadState = nextState;
    const percent = Math.max(0, Math.min(100, Number(opts.percent ?? 0)));
    uploadProgressBar.style.width = `${percent}%`;

    const showProgress = uploadState === 'uploading';
    uploadProgressWrap.classList.toggle('d-none', !showProgress);

    btnClearFile.disabled = !selectedFile || uploadState === 'uploading';
    btnPreview.disabled = !selectedFile || uploadState === 'uploading';
    btnSelectFile.disabled = uploadState === 'uploading';

    if (!selectedFile) {
        fileMeta.classList.add('d-none');
        fileStateBadge.className = 'badge rounded-pill text-bg-light border';
        fileStateBadge.textContent = 'Sin archivo';
        uploadStatus.textContent = 'Seleccione un archivo para comenzar.';
        return;
    }

    fileMeta.classList.remove('d-none');
    fileName.textContent = selectedFile.name || 'archivo';
    fileSize.textContent = formatBytes(selectedFile.size || 0);

    if (uploadState === 'ready') {
        fileStateBadge.className = 'badge rounded-pill text-bg-primary';
        fileStateBadge.textContent = 'Listo';
        uploadStatus.textContent = 'Listo para procesar.';
    } else if (uploadState === 'uploading') {
        fileStateBadge.className = 'badge rounded-pill text-bg-warning text-dark';
        fileStateBadge.textContent = 'Procesando';
        uploadStatus.textContent = opts.statusText || 'Subiendo archivo...';
    } else if (uploadState === 'done') {
        fileStateBadge.className = 'badge rounded-pill text-bg-success';
        fileStateBadge.textContent = 'Completado';
        uploadStatus.textContent = 'Previsualización generada.';
    } else if (uploadState === 'error') {
        fileStateBadge.className = 'badge rounded-pill text-bg-danger';
        fileStateBadge.textContent = 'Error';
        uploadStatus.textContent = opts.statusText || 'No se pudo procesar el archivo.';
    }
}

function setSelectedFile(file) {
    selectedFile = file || null;
    if (selectedFile) {
        const dt = new DataTransfer();
        dt.items.add(selectedFile);
        fileInput.files = dt.files;
        setUploadState('ready');
    } else {
        fileInput.value = '';
        setUploadState('empty');
    }
}

tipoSelect.addEventListener('change', () => {
    setPlantillaLinks();
    resetResultsUI();
});

setPlantillaLinks();

btnSelectFile.addEventListener('click', () => fileInput.click());
btnClearFile.addEventListener('click', () => {
    setSelectedFile(null);
    resetResultsUI();
});
dropzone.addEventListener('click', () => fileInput.click());
dropzone.addEventListener('keydown', (e) => {
    if (e.key === 'Enter' || e.key === ' ') fileInput.click();
});
fileInput.addEventListener('change', (e) => {
    const file = e.target?.files?.[0] || null;
    setSelectedFile(file);
});

['dragenter', 'dragover'].forEach((evt) => dropzone.addEventListener(evt, (e) => {
    e.preventDefault();
    dropzone.classList.add('cm-dragover');
}));
['dragleave', 'drop'].forEach((evt) => dropzone.addEventListener(evt, (e) => {
    e.preventDefault();
    dropzone.classList.remove('cm-dragover');
}));
dropzone.addEventListener('drop', (e) => {
    const file = e.dataTransfer?.files?.[0] || null;
    if (file) setSelectedFile(file);
});

setUploadState('empty');

function renderResumen(data) {
    const conAdvertencias = Number(data.con_advertencias || 0);
    const validos = Number(data.validos || 0);
    const ok = Math.max(0, validos - conAdvertencias);
    const rechazadas = Number(data.rechazadas || data.invalidos || 0);
    const ignoradas = Number(data.ignoradas || 0);
    const homologados = Array.isArray(data.advertencias)
        ? data.advertencias.filter((x) => /curso homologado:/i.test(String(x))).length
        : 0;

    resumen.classList.remove('d-none');
    resumen.innerHTML = `
        <div class="cm-stat-grid">
            <div class="cm-stat">
                <div class="cm-stat-top">
                    <div>
                        <div class="cm-stat-label">Total</div>
                        <div class="cm-stat-value">${Number(data.total || 0)}</div>
                    </div>
                    <div class="cm-stat-ico cm-ico-total"><i class="bi bi-collection"></i></div>
                </div>
            </div>
            <div class="cm-stat">
                <div class="cm-stat-top">
                    <div>
                        <div class="cm-stat-label">OK</div>
                        <div class="cm-stat-value">${ok}</div>
                    </div>
                    <div class="cm-stat-ico cm-ico-ok"><i class="bi bi-check2-circle"></i></div>
                </div>
            </div>
            <div class="cm-stat">
                <div class="cm-stat-top">
                    <div>
                        <div class="cm-stat-label">Advertencias</div>
                        <div class="cm-stat-value">${conAdvertencias}</div>
                    </div>
                    <div class="cm-stat-ico cm-ico-warn"><i class="bi bi-exclamation-triangle"></i></div>
                </div>
            </div>
            <div class="cm-stat">
                <div class="cm-stat-top">
                    <div>
                        <div class="cm-stat-label">Ignoradas</div>
                        <div class="cm-stat-value">${ignoradas}</div>
                    </div>
                    <div class="cm-stat-ico cm-ico-ign"><i class="bi bi-slash-circle"></i></div>
                </div>
            </div>
            <div class="cm-stat">
                <div class="cm-stat-top">
                    <div>
                        <div class="cm-stat-label">Rechazadas</div>
                        <div class="cm-stat-value">${rechazadas}</div>
                    </div>
                    <div class="cm-stat-ico cm-ico-rej"><i class="bi bi-x-circle"></i></div>
                </div>
            </div>
            <div class="cm-stat">
                <div class="cm-stat-top">
                    <div>
                        <div class="cm-stat-label">Homologados</div>
                        <div class="cm-stat-value">${homologados}</div>
                    </div>
                    <div class="cm-stat-ico cm-ico-map"><i class="bi bi-diagram-3"></i></div>
                </div>
            </div>
        </div>
    `;
}

function renderPreviewTable(data) {
    if (!Array.isArray(data.preview) || data.preview.length === 0) return;

    previewWrap.classList.remove('d-none');
    previewBody.innerHTML = data.preview.map((r) => {
        const w = Array.isArray(r.advertencias) ? r.advertencias : [];
        const e = Array.isArray(r.errores) ? r.errores : [];
        const isIgnored = r.estado === 'ignorada';
        const hasWarnings = w.length > 0;
        const hasHomologado = w.some((x) => /curso homologado:/i.test(String(x)));

        const badge = (() => {
            if (isIgnored) return `<span class="cm-badge cm-b-ign"><i class="bi bi-slash-circle"></i>Ignorado</span>`;
            if (!r.ok) return `<span class="cm-badge cm-b-rej"><i class="bi bi-x-circle"></i>Rechazado</span>`;
            if (hasHomologado) return `<span class="cm-badge cm-b-map"><i class="bi bi-diagram-3"></i>Homologado</span>`;
            if (hasWarnings) return `<span class="cm-badge cm-b-warn"><i class="bi bi-exclamation-triangle"></i>Advertencia</span>`;
            return `<span class="cm-badge cm-b-ok"><i class="bi bi-check2-circle"></i>OK</span>`;
        })();

        const d = r.data || {};
        const ap = d.apoderado || {};
        const estNombre = [d.nombres, d.apellidos].filter(Boolean).join(' ');
        const apoNombre = [ap.nombres, ap.apellidos].filter(Boolean).join(' ');
        const cursoTxt = d.curso || '';
        const anioTxt = d.anio_lectivo || '';

        const datos = `
            <div class="cm-data">
                <div class="cm-box">
                    <div class="cm-box-title"><i class="bi bi-person-badge text-primary"></i><small>Estudiante</small></div>
                    <div class="cm-kv">
                        <div class="cm-k">Nombre</div><div class="cm-v">${escapeHtml(estNombre || '—')}</div>
                        <div class="cm-k">RUT</div><div class="cm-v">${escapeHtml(d.rut || '—')}</div>
                        <div class="cm-k">Curso</div><div class="cm-v">${escapeHtml(cursoTxt || '—')}</div>
                        <div class="cm-k">Año</div><div class="cm-v">${escapeHtml(anioTxt || '—')}</div>
                    </div>
                </div>
                <div class="cm-box">
                    <div class="cm-box-title"><i class="bi bi-people text-info"></i><small>Apoderado</small></div>
                    <div class="cm-kv">
                        <div class="cm-k">Nombre</div><div class="cm-v">${escapeHtml(apoNombre || '—')}</div>
                        <div class="cm-k">RUT</div><div class="cm-v">${escapeHtml(ap.rut || '—')}</div>
                        <div class="cm-k">Email</div><div class="cm-v">${escapeHtml(ap.email || '—')}</div>
                        <div class="cm-k">Teléfono</div><div class="cm-v">${escapeHtml(ap.telefono || '—')}</div>
                    </div>
                </div>
            </div>
        `;

        const msgs = (() => {
            if (e.length === 0 && w.length === 0) {
                return `<div class="cm-msgs"><div class="cm-msg"><div class="cm-pill cm-pill-ok"><i class="bi bi-check2"></i>Sin errores</div></div></div>`;
            }
            const errHtml = e.length
                ? `<div class="cm-msg"><div class="cm-msg-title">Errores</div><ol class="mb-0 ps-3">${e.map((x) => `<li class="mb-1"><span class="cm-pill cm-pill-err"><i class="bi bi-x-circle"></i>${escapeHtml(x)}</span></li>`).join('')}</ol></div>`
                : '';
            const warnHtml = w.length
                ? `<div class="cm-msg"><div class="cm-msg-title">Advertencias</div><ol class="mb-0 ps-3">${w.map((x) => {
                    const isInfo = /curso homologado:/i.test(String(x));
                    const cls = isInfo ? 'cm-pill-info' : 'cm-pill-warn';
                    const ico = isInfo ? 'bi bi-diagram-3' : 'bi bi-exclamation-triangle';
                    return `<li class="mb-1"><span class="cm-pill ${cls}"><i class="${ico}"></i>${escapeHtml(x)}</span></li>`;
                }).join('')}</ol></div>`
                : '';
            return `<div class="cm-msgs">${errHtml}${warnHtml}</div>`;
        })();

        return `
            <tr>
                <td class="text-center"><span class="cm-rownum">${escapeHtml(r.fila)}</span></td>
                <td>${badge}</td>
                <td>${datos}</td>
                <td>${msgs}</td>
            </tr>
        `;
    }).join('');
}

function renderLists(data) {
    if (Array.isArray(data.errores) && data.errores.length > 0) {
        errores.classList.remove('d-none');
        errores.innerHTML = '<div class="fw-bold mb-1"><i class="bi bi-x-circle me-1"></i>Errores</div><ul class="mb-0 small">' + data.errores.map((e) => `<li>${escapeHtml(e)}</li>`).join('') + '</ul>';
    }
    if (Array.isArray(data.advertencias) && data.advertencias.length > 0) {
        advertencias.classList.remove('d-none');
        advertencias.innerHTML = '<div class="fw-bold mb-1"><i class="bi bi-exclamation-triangle me-1"></i>Advertencias</div><ul class="mb-0 small">' + data.advertencias.map((e) => `<li>${escapeHtml(e)}</li>`).join('') + '</ul>';
    }
    if (Array.isArray(data.cursos_faltantes) && data.cursos_faltantes.length > 0) {
        cursosFaltantes.classList.remove('d-none');
        cursosFaltantes.innerHTML = '<div class="fw-bold mb-1"><i class="bi bi-info-circle me-1"></i>Cursos faltantes (crear manualmente)</div><ul class="mb-0 small">' + data.cursos_faltantes.map((c) => `<li>${escapeHtml(c)}</li>`).join('') + '</ul>';
    }
}

function previewUpload(tipo) {
    return new Promise((resolve, reject) => {
        if (!selectedFile) return reject(new Error('Seleccione un archivo'));
        const fd = new FormData();
        fd.append('archivo', selectedFile);
        fd.append('api', '1');
        fd.append('modo', 'preview');
        fd.append('tipo', tipo);

        const xhr = new XMLHttpRequest();
        xhr.open('POST', 'carga_masiva.php', true);
        xhr.responseType = 'json';

        xhr.upload.onprogress = (evt) => {
            if (!evt.lengthComputable) return;
            const pct = Math.round((evt.loaded / evt.total) * 100);
            setUploadState('uploading', { percent: pct, statusText: `Subiendo archivo... ${pct}%` });
        };

        xhr.onload = () => {
            const data = xhr.response;
            if (!data || typeof data !== 'object') return reject(new Error('Respuesta inválida del servidor'));
            if (!data.success) return reject(new Error(data.error || 'Error al previsualizar'));
            resolve(data);
        };
        xhr.onerror = () => reject(new Error('No se pudo conectar al servidor'));
        xhr.onabort = () => reject(new Error('Subida cancelada'));

        setUploadState('uploading', { percent: 0, statusText: 'Iniciando...' });
        xhr.send(fd);
    });
}

formUpload.addEventListener('submit', async (e) => {
    e.preventDefault();
    resetResultsUI();

    const tipo = tipoSelect.value;
    try {
        const data = await previewUpload(tipo);
        setUploadState('done', { percent: 100 });
        renderResumen(data);
        renderLists(data);
        renderPreviewTable(data);
        actionBar.classList.remove('d-none');
        btnGuardar.disabled = Number(data.validos || 0) <= 0;
    } catch (err) {
        setUploadState('error', { statusText: err.message || 'Error' });
        Swal.fire({ icon: 'error', title: 'Error', text: err.message || 'Error' });
    }
});

btnGuardar.addEventListener('click', async () => {
    if (btnGuardar.dataset.running === '1') return;
    btnGuardar.dataset.running = '1';

    let shouldRetry = false;
    do {
        shouldRetry = false;
        const tipo = tipoSelect.value;
        const fd = new FormData();
        fd.append('api', '1');
        fd.append('modo', 'apply');
        fd.append('tipo', tipo);
        let timer = null;

        try {
            btnGuardar.disabled = true;
            btnGuardar.innerHTML = '<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span> Guardando...';

            const etapas = [
                'Validando datos',
                'Leyendo registros',
                'Procesando estudiantes',
                'Procesando apoderados',
                'Asociando cursos',
                'Guardando matrículas',
                'Finalizando importación',
            ];
            let etapaIdx = 0;
            let pct = 8;

            const modalHtml = () => `
                <div class="text-start">
                    <div class="text-muted mb-2">Importando estudiantes y apoderados</div>
                    <div class="progress mb-2" style="height:10px;border-radius:999px;">
                        <div id="cmApplyBar" class="progress-bar progress-bar-striped progress-bar-animated" style="width:${pct}%;border-radius:999px;"></div>
                    </div>
                    <div class="d-flex justify-content-between align-items-center">
                        <div class="small text-muted">Estado: <span id="cmApplyStage" class="fw-semibold text-dark">${escapeHtml(etapas[etapaIdx])}</span></div>
                        <div class="small fw-semibold">${pct}%</div>
                    </div>
                </div>
            `;

            Swal.fire({
                title: 'Procesando carga masiva',
                html: modalHtml(),
                allowOutsideClick: false,
                allowEscapeKey: false,
                showConfirmButton: false,
                didOpen: () => {
                    timer = window.setInterval(() => {
                        etapaIdx = Math.min(etapas.length - 1, etapaIdx + 1);
                        pct = Math.min(92, pct + 12);
                        Swal.update({ html: modalHtml() });
                    }, 650);
                }
            });

            const res = await fetch('carga_masiva.php', { method: 'POST', body: fd });
            const data = await res.json();
            if (!data.success) throw new Error(data.error || 'Error al guardar');

            if (timer) window.clearInterval(timer);
            etapaIdx = etapas.length - 1;
            pct = 100;
            Swal.update({ html: modalHtml() });
            Swal.close();

            const r = data.result || {};
            const line = (label, value) => `<div><strong>${escapeHtml(label)}:</strong> ${escapeHtml(value ?? 0)}</div>`;
            const warnList = Array.isArray(r.advertencias) && r.advertencias.length
                ? `<div class="mt-2"><strong>Advertencias (primeras 20):</strong><ul class="mb-0 mt-1">${r.advertencias.slice(0, 20).map(x => `<li class="small">${escapeHtml(x)}</li>`).join('')}</ul></div>`
                : '';
            const cursosFaltList = Array.isArray(r.cursos_faltantes) && r.cursos_faltantes.length
                ? `<div class="mt-2"><strong>Cursos faltantes detectados:</strong><ul class="mb-0 mt-1">${r.cursos_faltantes.map(x => `<li class="small">${escapeHtml(x)}</li>`).join('')}</ul></div>`
                : '';

            const detalle = (tipo === 'estudiantes')
                ? `
                    <div class="text-start">
                        ${line('Filas OK', r.filas_ok)}
                        ${line('Filas con advertencias', r.filas_con_advertencias)}
                        ${line('Filas ignoradas', r.filas_ignoradas)}
                        ${line('Filas rechazadas', r.filas_rechazadas)}
                        ${line('Estudiantes creados', r.estudiantes_creados)}
                        ${line('Estudiantes actualizados', r.estudiantes_actualizados)}
                        ${line('Usuarios estudiantes creados', r.usuarios_estudiantes_creados)}
                        ${line('Apoderados creados', r.apoderados_creados)}
                        ${line('Apoderados actualizados', r.apoderados_actualizados)}
                        ${line('Usuarios apoderados creados', r.usuarios_apoderados_creados)}
                        ${line('Matrículas creadas', r.matriculas_creadas)}
                        ${line('Matrículas actualizadas', r.matriculas_actualizadas)}
                        ${line('Vínculos creados', r.vinculos_creados)}
                        ${line('Omitidos', r.omitidos)}
                        ${warnList}
                        ${cursosFaltList}
                    </div>
                `
                : `
                    <div class="text-start">
                        ${line('Insertados', r.insertados)}
                        ${line('Existentes', r.existentes)}
                        ${line('Omitidos', r.omitidos)}
                    </div>
                `;

            await Swal.fire({
                icon: 'success',
                title: 'Importación completada',
                html: detalle,
                confirmButtonText: 'Cerrar'
            });
            resetResultsUI();
            setSelectedFile(null);
        } catch (err) {
            if (timer) window.clearInterval(timer);
            Swal.close();
            const r = await Swal.fire({
                icon: 'error',
                title: 'No se pudo completar',
                text: err.message || 'Error',
                showCancelButton: true,
                confirmButtonText: 'Reintentar',
                cancelButtonText: 'Cerrar',
                reverseButtons: true
            });
            if (r.isConfirmed) shouldRetry = true;
        } finally {
            if (timer) window.clearInterval(timer);
            btnGuardar.disabled = false;
            btnGuardar.innerHTML = '<i class="bi bi-save me-1"></i> Guardar';
        }
    } while (shouldRetry);

    delete btnGuardar.dataset.running;
});
</script>

<?php include 'includes/footer.php'; ?>
