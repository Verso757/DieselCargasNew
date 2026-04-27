<?php
// dashboard/api/importar_reporte_gasolinera.php
require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/../../segmentos_helper.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');

verificarAutenticacion();

$rolRaw = strtolower(trim((string)($_SESSION['rol'] ?? 'usuario')));
if ($rolRaw === 'administrador' || $rolRaw === 'administrator') {
    $rolRaw = 'admin';
}
if (!in_array($rolRaw, ['admin', 'supervisor', 'jefe'], true)) {
    jsonResponse(['success' => false, 'message' => 'Sin permisos'], 403);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['success' => false, 'message' => 'Método no permitido'], 405);
}

if (!isset($_FILES['archivo']) || !is_uploaded_file($_FILES['archivo']['tmp_name'])) {
    jsonResponse(['success' => false, 'message' => 'Archivo requerido'], 400);
}

$soloUtilitarias = isset($_POST['solo_utilitarias']) ? (int)$_POST['solo_utilitarias'] === 1 : false; // compat
$dryRun = isset($_POST['dry_run']) ? (int)$_POST['dry_run'] === 1 : false;

// Nuevo: importación manual desde Excel (CSV estructurado)
$overwriteDuplicates = isset($_POST['overwrite_duplicates']) ? ((int)$_POST['overwrite_duplicates'] === 1) : false;
$autoCreateUnits = isset($_POST['auto_create_units']) ? ((int)$_POST['auto_create_units'] === 1) : false;

$excluirMochis = isset($_POST['excluir_mochis']) ? ((int)$_POST['excluir_mochis'] === 1) : false;
$cedisFiltro = isset($_POST['cedis']) ? (int)$_POST['cedis'] : 0;
if (!in_array($cedisFiltro, [0, 1, 2, 3], true)) {
    $cedisFiltro = 0;
}

// Parámetros para "comparativa" (evitar duplicados cuando la hora difiere)
$matchWindowMinutes = isset($_POST['match_window_minutes']) ? max(10, (int)$_POST['match_window_minutes']) : 12 * 60; // default 12h
$kmTol = isset($_POST['km_tol']) ? max(0, (int)$_POST['km_tol']) : 5;
$forzarAmbiguas = isset($_POST['forzar_ambiguas']) ? ((int)$_POST['forzar_ambiguas'] === 1) : false;

$filename = (string)($_FILES['archivo']['name'] ?? '');
$ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
$tmp = (string)$_FILES['archivo']['tmp_name'];

if (!in_array($ext, ['csv'], true)) {
    jsonResponse([
        'success' => false,
        'message' => 'Formato no soportado todavía. Por ahora exporta el Excel como CSV y súbelo aquí.',
        'hint' => 'En Excel: Archivo → Guardar como → CSV (delimitado por comas)'
    ], 400);
}

function columnExists(PDO $conn, string $table, string $column): bool {
    $stmt = $conn->prepare("SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t AND COLUMN_NAME = :c");
    $stmt->execute(['t' => $table, 'c' => $column]);
    return (int)$stmt->fetchColumn() > 0;
}

function normText($s): string {
    if ($s === null) return '';
    $s = (string)$s;
    $s = str_replace(["\u00A0", "\xC2\xA0"], ' ', $s);
    return trim($s);
}

function toFloat($s): ?float {
    $s = normText($s);
    if ($s === '') return null;
    // Quitar símbolos y separadores comunes
    $s = str_replace(['$', ',', 'MXN'], '', $s);
    $s = trim($s);
    if ($s === '') return null;
    if (!is_numeric($s)) {
        // Intentar extraer número
        if (preg_match('/-?[0-9]+(?:\.[0-9]+)?/', $s, $m)) {
            $s = $m[0];
        }
    }
    if (!is_numeric($s)) return null;
    return (float)$s;
}

function toInt($s): ?int {
    $s = normText($s);
    if ($s === '') return null;
    $s = str_replace([',', ' '], '', $s);
    if (!preg_match('/^-?[0-9]+$/', $s)) {
        if (preg_match('/-?[0-9]+/', $s, $m)) {
            $s = $m[0];
        }
    }
    if (!preg_match('/^-?[0-9]+$/', $s)) return null;
    return (int)$s;
}

function parseFechaHora($s): ?string {
    $s = normText($s);
    if ($s === '') return null;

    // Normalizar espacios y limpiar dos puntos al final (p.ej. "02/03/2026  17:31:")
    $s = preg_replace('/\s+/', ' ', trim($s));
    $s = rtrim($s, ':');
    $s = preg_replace('/\s+/', ' ', trim($s));
    $hasSlash = (strpos($s, '/') !== false);

    // Casos típicos del reporte: "04/02/2026 14:01" o "04/02/2026 14:01:" o con segundos
    $s = rtrim($s, ':');

    $fmt = null;
    if (preg_match('/^\d{2}\/\d{2}\/\d{4} \d{2}:\d{2}:\d{2}$/', $s)) {
        $fmt = 'd/m/Y H:i:s';
    } elseif (preg_match('/^\d{2}\/\d{2}\/\d{4} \d{2}:\d{2}$/', $s)) {
        $fmt = 'd/m/Y H:i';
    } elseif (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $s)) {
        $fmt = 'Y-m-d H:i:s';
    } elseif (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/', $s)) {
        $fmt = 'Y-m-d H:i';
    }

    if ($fmt !== null) {
        $dt = DateTime::createFromFormat($fmt, $s);
        if ($dt) return $dt->format('Y-m-d H:i:s');
    }

    // Formatos flexibles (d/m/Y con uno o dos dígitos en día/mes/hora)
    $flexFormats = [
        'j/n/Y H:i:s',
        'j/n/Y H:i',
        'j/n/Y',
        'Y-n-j H:i:s',
        'Y-n-j H:i',
        'Y-n-j',
    ];
    foreach ($flexFormats as $flexFmt) {
        $dt = DateTime::createFromFormat($flexFmt, $s);
        if ($dt) {
            // Si no trae hora, usar mediodía para estabilidad
            if (strpos($flexFmt, 'H:i') === false) {
                $dt->setTime(12, 0, 0);
            }
            return $dt->format('Y-m-d H:i:s');
        }
    }

    // Soportar reportes que solo traen fecha (sin hora)
    if (preg_match('/^\d{2}\/\d{2}\/\d{4}$/', $s)) {
        $dt = DateTime::createFromFormat('d/m/Y', $s);
        if ($dt) {
            $dt->setTime(12, 0, 0);
            return $dt->format('Y-m-d H:i:s');
        }
    } elseif (preg_match('/^\d{4}-\d{2}-\d{2}$/', $s)) {
        $dt = DateTime::createFromFormat('Y-m-d', $s);
        if ($dt) {
            $dt->setTime(12, 0, 0);
            return $dt->format('Y-m-d H:i:s');
        }
    }

    // Último intento (evitar interpretar dd/mm como mm/dd)
    if ($hasSlash) {
        return null;
    }
    try {
        $dt = new DateTime($s);
        return $dt->format('Y-m-d H:i:s');
    } catch (Exception $e) {
        return null;
    }
}

function foldAccents(string $value): string {
    return strtr($value, [
        'á' => 'a', 'à' => 'a', 'ä' => 'a', 'â' => 'a',
        'é' => 'e', 'è' => 'e', 'ë' => 'e', 'ê' => 'e',
        'í' => 'i', 'ì' => 'i', 'ï' => 'i', 'î' => 'i',
        'ó' => 'o', 'ò' => 'o', 'ö' => 'o', 'ô' => 'o',
        'ú' => 'u', 'ù' => 'u', 'ü' => 'u', 'û' => 'u',
        'ñ' => 'n',
        'Á' => 'A', 'À' => 'A', 'Ä' => 'A', 'Â' => 'A',
        'É' => 'E', 'È' => 'E', 'Ë' => 'E', 'Ê' => 'E',
        'Í' => 'I', 'Ì' => 'I', 'Ï' => 'I', 'Î' => 'I',
        'Ó' => 'O', 'Ò' => 'O', 'Ö' => 'O', 'Ô' => 'O',
        'Ú' => 'U', 'Ù' => 'U', 'Ü' => 'U', 'Û' => 'U',
        'Ñ' => 'N',
    ]);
}

function detectDelimiter(string $line): string {
    $c = substr_count($line, ',');
    $s = substr_count($line, ';');
    return ($s > $c) ? ';' : ',';
}

function normalizeIdentKey(?string $value): string {
    $raw = normText($value);
    if ($raw === '') return '';
    $upper = mb_strtoupper($raw, 'UTF-8');
    return preg_replace('/[^A-Z0-9]/u', '', $upper) ?? '';
}

function identCandidateKeys(?string $value): array {
    $norm = normalizeIdentKey($value);
    if ($norm === '') return [];
    $out = [$norm];
    if (preg_match('/^\d+$/', $norm)) {
        $trim = ltrim($norm, '0');
        $out[] = ($trim === '') ? '0' : $trim;
    }
    return array_values(array_unique(array_filter($out)));
}

function findHeaderMap(array $row): ?array {
    // Busca una fila que contenga columnas clave del reporte
    $targets = [
        'ticket' => 'ticket',
        'fecha/hora' => 'fecha_hora',
        'producto' => 'producto',
        'lts' => 'lts',
        'lts.' => 'lts',
        'litros' => 'lts',
        'precio' => 'precio',
        'importe' => 'importe',
        'kms' => 'kms',
        'km/lt' => 'km_lt',
        'kms/lt' => 'km_lt',
        'km x lt' => 'km_lt',
        'estación' => 'estacion',
        'estacion' => 'estacion',
        'bomba' => 'bomba',
        'codigo' => 'codigo',
        'placas' => 'placas',
        'no. econ.' => 'no_econ',
        'no econ' => 'no_econ',
        'no econ.' => 'no_econ',
        'no. econ' => 'no_econ',
    ];

    $map = [];
    foreach ($row as $i => $cell) {
        $k = mb_strtolower(normText($cell), 'UTF-8');
        $k = str_replace(['  ', '\t'], [' ', ''], $k);
        if (isset($targets[$k])) {
            $map[$targets[$k]] = $i;
        }
    }

    // Requerimos al menos fecha/producto/lts/precio
    if (isset($map['fecha_hora'], $map['producto'], $map['lts'], $map['precio'])) {
        return $map;
    }

    return null;
}

function findHeaderMapManualExcel(array $row): ?array {
    $targets = [
        'unidad' => 'unidad',
        'ruta' => 'ruta',
        'km' => 'km',
        'kms' => 'km',
        'fecha' => 'fecha',
        'combustible' => 'combustible',
        'carga' => 'carga',
        'litros' => 'carga',
        'precio' => 'precio',
        'importe' => 'importe',
        'cedis' => 'cedis',
    ];

    $map = [];
    foreach ($row as $i => $cell) {
        $k = mb_strtolower(normText($cell), 'UTF-8');
        $k = str_replace(["\t", '  '], ['', ' '], $k);
        if (isset($targets[$k])) {
            $map[$targets[$k]] = (int)$i;
        }
    }

    $required = ['unidad', 'ruta', 'km', 'fecha', 'combustible', 'carga', 'precio', 'importe', 'cedis'];
    foreach ($required as $req) {
        if (!isset($map[$req])) {
            return null;
        }
    }
    return $map;
}

function normalizeCombustibleManualExcel(string $raw): string {
    $raw = normText($raw);
    if ($raw === '') return 'Diesel';
    $lower = mb_strtolower(foldAccents($raw), 'UTF-8');
    if (strpos($lower, 'diesel') !== false || strpos($lower, 'di e9sel') !== false || strpos($lower, 'diesel') !== false) {
        return 'Diesel';
    }
    if (strpos($lower, 'gas') !== false || strpos($lower, 'regular') !== false || strpos($lower, 'premium') !== false || strpos($lower, 'magna') !== false) {
        return 'Gasolina';
    }
    // Fallback: capitalizar primera letra
    return ucfirst($raw);
}

function initTotalsByCedis(): array {
    $base = ['cargas' => 0, 'litros' => 0.0, 'importe' => 0.0];
    return [
        1 => $base,
        2 => $base,
        3 => $base,
    ];
}

function addTotalsByCedis(array &$totals, int $cedis, float $litros, float $importe): void {
    if (!isset($totals[$cedis])) {
        $totals[$cedis] = ['cargas' => 0, 'litros' => 0.0, 'importe' => 0.0];
    }
    $totals[$cedis]['cargas'] += 1;
    $totals[$cedis]['litros'] += $litros;
    $totals[$cedis]['importe'] += $importe;
}

function inferOdometroFromRow(array $row, array $headerMap): ?int {
    // Intento de rescate cuando la columna de Kms sale corrida o viene como decimal.
    // Excluimos columnas que claramente no son odómetro.
    $excludeKeys = ['fecha_hora', 'producto', 'lts', 'precio', 'importe', 'placas', 'no_econ', 'bomba', 'codigo', 'estacion', 'km_lt', 'ticket'];
    $excludeIdx = [];
    foreach ($excludeKeys as $k) {
        if (isset($headerMap[$k])) {
            $excludeIdx[(int)$headerMap[$k]] = true;
        }
    }

    $best = null;
    foreach ($row as $i => $cell) {
        if (isset($excludeIdx[(int)$i])) continue;
        $v = toFloat($cell);
        if ($v === null) continue;
        $n = (int)round($v);
        if ($n < 100) continue;
        // Evitar ids exagerados si alguna columna trae algo enorme
        if ($n > 3000000) continue;
        if ($best === null || $n > $best) {
            $best = $n;
        }
    }
    return $best;
}

$conn = getConnection();
$hasFechaCaptura = columnExists($conn, 'cargas_combustible', 'fecha_captura_dispositivo');
$hasCedis = columnExists($conn, 'unidades', 'cedis');

$contents = file($tmp, FILE_IGNORE_NEW_LINES);
if ($contents === false || count($contents) === 0) {
    jsonResponse(['success' => false, 'message' => 'No se pudo leer el CSV'], 400);
}

$delimiter = detectDelimiter((string)$contents[0]);

$fh = fopen($tmp, 'r');
if (!$fh) {
    jsonResponse(['success' => false, 'message' => 'No se pudo abrir el archivo'], 400);
}

// Detectar si es CSV estructurado manual (UNIDAD,RUTA,KM,FECHA,COMBUSTIBLE,CARGA,PRECIO,IMPORTE,CEDIS)
$firstRow = fgetcsv($fh, 0, $delimiter);
if (!is_array($firstRow)) {
    fclose($fh);
    jsonResponse(['success' => false, 'message' => 'CSV inválido o vacío'], 400);
}
rewind($fh);
$manualHeaderMap = findHeaderMapManualExcel($firstRow);
if ($manualHeaderMap !== null) {
    $unitCache = [];
    $unresolvedKeys = [];
    $unresolvedDetails = [];

    $parsed = [];
    $warnings = [];
    $lineNo = 0;

    // Para el formato manual, a veces el KM viene como 0 en algunas filas.
    // Para no descartar litros/importe (y poder cuadrar totales por CEDIS), intentamos
    // inferirlo del último KM válido de la misma unidad dentro del archivo.
    $lastKmByUnidad = [];

    $parseStats = [
        'filas_combustible_detectadas' => 0,
        'filas_validas' => 0,
        'totales_brutos_combustible' => ['litros' => 0.0, 'importe' => 0.0],
        'descartes' => [
            'sin_fecha' => ['filas' => 0, 'litros' => 0.0, 'importe' => 0.0],
            'sin_litros' => ['filas' => 0, 'litros' => 0.0, 'importe' => 0.0],
            'sin_precio' => ['filas' => 0, 'litros' => 0.0, 'importe' => 0.0],
            'sin_kms' => ['filas' => 0, 'litros' => 0.0, 'importe' => 0.0],
            'sin_cedis' => ['filas' => 0, 'litros' => 0.0, 'importe' => 0.0],
            'sin_unidad' => ['filas' => 0, 'litros' => 0.0, 'importe' => 0.0],
        ],
    ];

    $registerDiscard = static function (array &$stats, string $reason, ?float $litros, ?float $importe): void {
        if (!isset($stats['descartes'][$reason])) return;
        $stats['descartes'][$reason]['filas']++;
        if ($litros !== null) $stats['descartes'][$reason]['litros'] += $litros;
        if ($importe !== null) $stats['descartes'][$reason]['importe'] += $importe;
    };

    $stmtFindUnit = $conn->prepare('SELECT id FROM unidades WHERE numero_unidad = :num AND activo = 1 LIMIT 1');

    $hasCedisCol = columnExists($conn, 'unidades', 'cedis');
    $hasTipoUnidadCol = columnExists($conn, 'unidades', 'tipo_unidad');
    $hasTipoCombCol = columnExists($conn, 'unidades', 'tipo_combustible');
    $hasVendedorCol = columnExists($conn, 'unidades', 'vendedor');
    $hasRutaCol = columnExists($conn, 'unidades', 'ruta');
    $hasQrCol = columnExists($conn, 'unidades', 'qr_code');

    $createUnit = static function (PDO $conn, string $numeroUnidad, string $ruta, string $tipoCombustible, int $cedis, string $fechaInicio) use (
        $hasCedisCol, $hasTipoUnidadCol, $hasTipoCombCol, $hasVendedorCol, $hasRutaCol, $hasQrCol
    ): int {
        // Inserción mínima y defensiva; el resto queda en defaults.
        $cols = ['numero_unidad', 'activo'];
        $vals = [':numero_unidad', '1'];
        $params = ['numero_unidad' => $numeroUnidad];

        if ($hasQrCol) {
            $cols[] = 'qr_code';
            $vals[] = ':qr';
            $params['qr'] = 'AUTO-' . $numeroUnidad . '-' . substr(bin2hex(random_bytes(4)), 0, 8);
        }
        if ($hasRutaCol) {
            $cols[] = 'ruta';
            $vals[] = ':ruta';
            $params['ruta'] = $ruta;
        }
        if ($hasVendedorCol) {
            $cols[] = 'vendedor';
            $vals[] = ':vendedor';
            $params['vendedor'] = '';
        }
        if ($hasTipoUnidadCol) {
            $cols[] = 'tipo_unidad';
            $vals[] = ':tipo_unidad';
            $params['tipo_unidad'] = 'venta';
        }
        if ($hasTipoCombCol) {
            $cols[] = 'tipo_combustible';
            $vals[] = ':tipo_combustible';
            $params['tipo_combustible'] = $tipoCombustible;
        }
        if ($hasCedisCol) {
            $cols[] = 'cedis';
            $vals[] = ':cedis';
            $params['cedis'] = $cedis;
        }

        $sql = 'INSERT INTO unidades (' . implode(', ', $cols) . ') VALUES (' . implode(', ', $vals) . ')';
        $stmt = $conn->prepare($sql);
        $stmt->execute($params);
        $newId = (int)$conn->lastInsertId();

        // Crear asignación operativa default para consistencia (si existe helper)
        if (function_exists('ensureUnidadOperativaSchema') && function_exists('syncUnidadOperativaDefault')) {
            ensureUnidadOperativaSchema($conn);
            syncUnidadOperativaDefault($conn, $newId, [
                'ruta' => $ruta,
                'vendedor' => '',
                'cedis' => $cedis,
                'fecha_inicio' => $fechaInicio,
            ], 'import_excel');
        }

        return $newId;
    };

    // Leer encabezado
    fgetcsv($fh, 0, $delimiter);

    while (($row = fgetcsv($fh, 0, $delimiter)) !== false) {
        $lineNo++;
        if (!is_array($row)) continue;

        $get = function (string $key) use ($row, $manualHeaderMap) {
            $idx = $manualHeaderMap[$key] ?? null;
            if ($idx === null) return null;
            return $row[$idx] ?? null;
        };

        $unidadNum = normText($get('unidad'));
        $ruta = normText($get('ruta'));
        $kms = toInt($get('km'));
        $fecha = parseFechaHora($get('fecha'));
        $comb = normalizeCombustibleManualExcel((string)($get('combustible') ?? ''));
        $litros = toFloat($get('carga'));
        $precio = toFloat($get('precio'));
        $importe = toFloat($get('importe'));
        $cedis = toInt($get('cedis'));

        $parseStats['filas_combustible_detectadas']++;
        if ($litros !== null) $parseStats['totales_brutos_combustible']['litros'] += (float)$litros;
        if ($importe !== null) $parseStats['totales_brutos_combustible']['importe'] += (float)$importe;

        if ($unidadNum === '') {
            $registerDiscard($parseStats, 'sin_unidad', $litros, $importe);
            continue;
        }
        if ($fecha === null) {
            $registerDiscard($parseStats, 'sin_fecha', $litros, $importe);
            continue;
        }
        if ($litros === null || $litros <= 0) {
            $registerDiscard($parseStats, 'sin_litros', $litros, $importe);
            continue;
        }
        if ($precio === null || $precio <= 0) {
            $registerDiscard($parseStats, 'sin_precio', $litros, $importe);
            continue;
        }
        if ($kms === null || $kms <= 0) {
            $keyU = $unidadNum;
            if (isset($lastKmByUnidad[$keyU]) && (int)$lastKmByUnidad[$keyU] > 0) {
                $kms = (int)$lastKmByUnidad[$keyU];
            } else {
                // Aceptar KM=0 si no hay forma de inferirlo.
                $kms = 0;
            }
        } else {
            $lastKmByUnidad[$unidadNum] = (int)$kms;
        }
        if ($importe === null || $importe <= 0) {
            // Para este importador manual, IMPORTE es requerido para cuadrar.
            $registerDiscard($parseStats, 'sin_precio', $litros, $importe);
            continue;
        }
        if (!in_array((int)$cedis, [1, 2, 3], true)) {
            $registerDiscard($parseStats, 'sin_cedis', $litros, $importe);
            continue;
        }

        $parseStats['filas_validas']++;

        // Resolver unidad_id con cache
        $unidadId = $unitCache[$unidadNum] ?? null;
        if (!$unidadId) {
            $stmtFindUnit->execute(['num' => $unidadNum]);
            $unidadId = (int)$stmtFindUnit->fetchColumn();
            if ($unidadId > 0) {
                $unitCache[$unidadNum] = $unidadId;
            }
        }

        if (!$unidadId) {
            if ($autoCreateUnits) {
                try {
                    $unidadId = $createUnit($conn, $unidadNum, ($ruta !== '' ? $ruta : ''), $comb, (int)$cedis, $fecha);
                    $unitCache[$unidadNum] = $unidadId;
                } catch (Exception $e) {
                    $unresolvedKeys[] = $unidadNum;
                    $unresolvedDetails[] = [
                        'key' => $unidadNum,
                        'usuario_reporte' => $unidadNum,
                        'no_econ' => $unidadNum,
                        'ruta_actual' => $ruta,
                        'vendedor_actual' => '',
                        'cedis' => (int)$cedis,
                        'linea' => $lineNo,
                        'error' => 'No se pudo crear unidad: ' . $e->getMessage(),
                        'coincidencias' => [],
                    ];
                    continue;
                }
            } else {
                $unresolvedKeys[] = $unidadNum;
                $unresolvedDetails[] = [
                    'key' => $unidadNum,
                    'usuario_reporte' => $unidadNum,
                    'no_econ' => $unidadNum,
                    'ruta_actual' => $ruta,
                    'vendedor_actual' => '',
                    'cedis' => (int)$cedis,
                    'linea' => $lineNo,
                    'coincidencias' => [],
                ];
                continue;
            }
        }

        $parsed[] = [
            'linea' => (int)$lineNo,
            'unidad_id' => (int)$unidadId,
            'numero_unidad_real' => $unidadNum,
            'ruta_actual' => $ruta,
            'fecha' => $fecha,
            'tipo_combustible' => $comb,
            'litros' => (float)$litros,
            'precio' => (float)$precio,
            'importe' => (float)$importe,
            'kms' => (int)$kms,
            'cedis' => (int)$cedis,
            'gasolinera' => 'IMPORTACION EXCEL',
            'observaciones' => '[IMPORTADO EXCEL]',
            'src' => [
                'fecha' => $fecha,
                'litros' => (float)$litros,
                'precio' => (float)$precio,
                'importe' => (float)$importe,
                'kms' => (int)$kms,
                'producto' => $comb,
                'estacion' => 'IMPORTACION EXCEL',
            ],
        ];
    }

    // Dedupe/overwrite
        $fechaExpr = $hasFechaCaptura ? 'COALESCE(fecha_captura_dispositivo, fecha_carga)' : 'fecha_carga';
        $unidadExpr = columnExists($conn, 'cargas_combustible', 'unidad_id_calculo')
                ? 'COALESCE(unidad_id_calculo, unidad_id)'
                : 'unidad_id';
        $stmtDupExact = $conn->prepare(
                "SELECT id, {$fechaExpr} AS fecha_ref
                 FROM cargas_combustible
                 WHERE {$unidadExpr} = :uid
                     AND ABS(TIMESTAMPDIFF(SECOND, {$fechaExpr}, :fecha)) <= 120
                     AND ABS(litros_cargados - :litros) <= 0.05
                     AND ABS(total_pagado - :total) <= 0.50
                 ORDER BY id DESC
                 LIMIT 1"
        );

    $totArchivoPorCedis = initTotalsByCedis();
    $totGuardarPorCedis = initTotalsByCedis();
    $totInsertPorCedis = initTotalsByCedis();
    $totUpdatePorCedis = initTotalsByCedis();

    $preview = [];
    $previewPorDia = [];

    $inserted = 0;
    $updated = 0;
    $duplicates = 0;
    $duplicatesLitros = 0.0;
    $duplicatesImporte = 0.0;
    $totDuplicadasPorCedis = initTotalsByCedis();
    $duplicadasDetalle = [];

    $totalLitrosArchivo = 0.0;
    $totalImporteArchivo = 0.0;
    $totalLitrosAImportar = 0.0;
    $totalImporteAImportar = 0.0;

    foreach ($parsed as $pRow) {
        $totalLitrosArchivo += (float)$pRow['litros'];
        $totalImporteArchivo += (float)$pRow['importe'];
        addTotalsByCedis($totArchivoPorCedis, (int)$pRow['cedis'], (float)$pRow['litros'], (float)$pRow['importe']);
    }

    if (!$dryRun) {
        // Import manual requiere cedis_override (y la consistencia de segmentos)
        ensureSegmentosSchema($conn);
        $conn->beginTransaction();
    }

    $hasNumeroReal = columnExists($conn, 'cargas_combustible', 'numero_unidad_real');
    $hasRutaCapturada = columnExists($conn, 'cargas_combustible', 'ruta_capturada');
    $hasCedisOverride = columnExists($conn, 'cargas_combustible', 'cedis_override');
    $hasEstado = columnExists($conn, 'cargas_combustible', 'estado');
    $hasCargaOffline = columnExists($conn, 'cargas_combustible', 'carga_offline');
    $hasFechaSync = columnExists($conn, 'cargas_combustible', 'fecha_sincronizacion');

    $insertCols = [
        'unidad_id',
        'litros_cargados',
        'precio_litro',
        'total_pagado',
        'tipo_combustible',
        'kilometraje_actual',
        'gasolinera',
        'observaciones',
        'fecha_carga',
    ];
    $insertVals = [
        ':unidad_id',
        ':litros',
        ':precio',
        ':total',
        ':tipo',
        ':km',
        ':gasolinera',
        ':obs',
        ':fecha_carga',
    ];

    if ($hasNumeroReal) {
        array_splice($insertCols, 1, 0, ['numero_unidad_real']);
        array_splice($insertVals, 1, 0, [':numero_unidad_real']);
    }
    if ($hasRutaCapturada) {
        array_splice($insertCols, 2, 0, ['ruta_capturada']);
        array_splice($insertVals, 2, 0, [':ruta_capturada']);
    }
    if ($hasCedisOverride) {
        array_splice($insertCols, 3, 0, ['cedis_override']);
        array_splice($insertVals, 3, 0, [':cedis_override']);
    }
    if ($hasFechaCaptura) {
        $insertCols[] = 'fecha_captura_dispositivo';
        $insertVals[] = ':fecha_captura';
    }
    if ($hasCargaOffline) {
        $insertCols[] = 'carga_offline';
        $insertVals[] = '0';
    }
    if ($hasFechaSync) {
        $insertCols[] = 'fecha_sincronizacion';
        $insertVals[] = 'NOW()';
    }
    if ($hasEstado) {
        $insertCols[] = 'estado';
        $insertVals[] = "'aprobado'";
    }

    $stmtIns = $conn->prepare('INSERT INTO cargas_combustible (' . implode(',', $insertCols) . ') VALUES (' . implode(',', $insertVals) . ')');

    $updateSets = [
        'litros_cargados = :litros',
        'precio_litro = :precio',
        'total_pagado = :total',
        'tipo_combustible = :tipo',
        'kilometraje_actual = :km',
        'gasolinera = :gasolinera',
        'observaciones = :obs',
        'fecha_carga = :fecha_carga',
    ];
    if ($hasFechaCaptura) {
        $updateSets[] = 'fecha_captura_dispositivo = :fecha_captura';
    }
    if ($hasNumeroReal) {
        $updateSets[] = 'numero_unidad_real = :numero_unidad_real';
    }
    if ($hasRutaCapturada) {
        $updateSets[] = 'ruta_capturada = :ruta_capturada';
    }
    if ($hasCedisOverride) {
        $updateSets[] = 'cedis_override = :cedis_override';
    }
    if ($hasCargaOffline) {
        $updateSets[] = 'carga_offline = 0';
    }
    if ($hasFechaSync) {
        $updateSets[] = 'fecha_sincronizacion = NOW()';
    }
    if ($hasEstado) {
        $updateSets[] = "estado = 'aprobado'";
    }
    $stmtUpd = $conn->prepare('UPDATE cargas_combustible SET ' . implode(', ', $updateSets) . ' WHERE id = :id');

    try {
        foreach ($parsed as $row) {
            $stmtDupExact->execute([
                'uid' => $row['unidad_id'],
                'fecha' => $row['fecha'],
                'litros' => $row['litros'],
                'total' => $row['importe'],
            ]);
            $dupRow = $stmtDupExact->fetch(PDO::FETCH_ASSOC);
            $dupId = (int)($dupRow['id'] ?? 0);

            $willSave = true;
            $isUpdate = false;
            if ($dupId > 0 && !$overwriteDuplicates) {
                $duplicates++;
                $duplicatesLitros += (float)$row['litros'];
                $duplicatesImporte += (float)$row['importe'];
                addTotalsByCedis($totDuplicadasPorCedis, (int)$row['cedis'], (float)$row['litros'], (float)$row['importe']);
                if (count($duplicadasDetalle) < 25) {
                    $duplicadasDetalle[] = [
                        'linea' => (int)($row['linea'] ?? 0),
                        'unidad' => (string)($row['numero_unidad_real'] ?? ''),
                        'fecha' => (string)($row['fecha'] ?? ''),
                        'litros' => round((float)($row['litros'] ?? 0), 2),
                        'importe' => round((float)($row['importe'] ?? 0), 2),
                        'match_id' => $dupId,
                        'match_fecha' => (string)($dupRow['fecha_ref'] ?? ''),
                    ];
                }
                $willSave = false;
            }
            if ($dupId > 0 && $overwriteDuplicates) {
                $isUpdate = true;
            }

            if ($willSave) {
                $totalLitrosAImportar += (float)$row['litros'];
                $totalImporteAImportar += (float)$row['importe'];
                addTotalsByCedis($totGuardarPorCedis, (int)$row['cedis'], (float)$row['litros'], (float)$row['importe']);
                if ($isUpdate) {
                    addTotalsByCedis($totUpdatePorCedis, (int)$row['cedis'], (float)$row['litros'], (float)$row['importe']);
                } else {
                    addTotalsByCedis($totInsertPorCedis, (int)$row['cedis'], (float)$row['litros'], (float)$row['importe']);
                }
            }

            if ($dryRun) {
                if ($willSave) {
                    if (count($preview) < 25) {
                        $preview[] = $row;
                    }
                    $dia = substr((string)$row['fecha'], 0, 10);
                    if ($dia === '' || strlen($dia) !== 10) $dia = 'sin_fecha';
                    if (!isset($previewPorDia[$dia])) {
                        $previewPorDia[$dia] = ['fecha' => $dia, 'cargas' => 0, 'litros' => 0.0, 'importe' => 0.0, 'unidades' => []];
                    }
                    $previewPorDia[$dia]['cargas']++;
                    $previewPorDia[$dia]['litros'] += (float)$row['litros'];
                    $previewPorDia[$dia]['importe'] += (float)$row['importe'];
                    $previewPorDia[$dia]['unidades'][(string)$row['numero_unidad_real']] = true;
                }
                continue;
            }

            if (!$willSave) {
                continue;
            }

            $paramsCommon = [
                'litros' => $row['litros'],
                'precio' => $row['precio'],
                'total' => $row['importe'],
                'tipo' => $row['tipo_combustible'],
                'km' => $row['kms'],
                'gasolinera' => $row['gasolinera'],
                'obs' => $row['observaciones'],
                'fecha_carga' => $row['fecha'],
            ];
            if ($hasFechaCaptura) {
                $paramsCommon['fecha_captura'] = $row['fecha'];
            }
            if ($hasNumeroReal) {
                $paramsCommon['numero_unidad_real'] = $row['numero_unidad_real'];
            }
            if ($hasRutaCapturada) {
                $paramsCommon['ruta_capturada'] = $row['ruta_actual'];
            }
            if ($hasCedisOverride) {
                $paramsCommon['cedis_override'] = $row['cedis'];
            }

            if ($dupId > 0 && $overwriteDuplicates) {
                $paramsUpdate = $paramsCommon;
                $paramsUpdate['id'] = $dupId;
                $stmtUpd->execute($paramsUpdate);
                $updated++;
            } else {
                $paramsInsert = $paramsCommon;
                $paramsInsert['unidad_id'] = $row['unidad_id'];
                $stmtIns->execute($paramsInsert);
                $inserted++;
            }
        }

        if (!$dryRun) {
            rebuildSegmentContextsAndCalculations($conn);
            $conn->commit();
        }

        if (!empty($previewPorDia)) {
            ksort($previewPorDia);
        }
        $previewPorDiaOut = array_values(array_map(static function (array $item): array {
            $item['litros'] = round((float)($item['litros'] ?? 0), 2);
            $item['importe'] = round((float)($item['importe'] ?? 0), 2);
            $item['unidades'] = count(array_keys($item['unidades'] ?? []));
            return $item;
        }, $previewPorDia));

        foreach ($parseStats['descartes'] as $key => $item) {
            $parseStats['descartes'][$key]['litros'] = round((float)($item['litros'] ?? 0), 2);
            $parseStats['descartes'][$key]['importe'] = round((float)($item['importe'] ?? 0), 2);
        }
        $parseStats['totales_brutos_combustible']['litros'] = round((float)($parseStats['totales_brutos_combustible']['litros'] ?? 0), 2);
        $parseStats['totales_brutos_combustible']['importe'] = round((float)($parseStats['totales_brutos_combustible']['importe'] ?? 0), 2);

        $roundTotals = static function (array $t): array {
            $out = [];
            foreach ([1, 2, 3] as $c) {
                $out[(string)$c] = [
                    'cargas' => (int)($t[$c]['cargas'] ?? 0),
                    'litros' => round((float)($t[$c]['litros'] ?? 0), 2),
                    'importe' => round((float)($t[$c]['importe'] ?? 0), 2),
                ];
            }
            return $out;
        };

        jsonResponse([
            'success' => true,
            'modo' => 'excel_manual',
            'dry_run' => $dryRun,
            'overwrite_duplicates' => $overwriteDuplicates,
            'auto_create_units' => $autoCreateUnits,
            'total_encontradas' => $parseStats['filas_validas'],
            'total_asociadas' => count($parsed),
            'insertadas' => $inserted,
            'actualizadas' => $updated,
            'duplicadas' => $duplicates,
            'duplicadas_litros' => round($duplicatesLitros, 2),
            'duplicadas_importe' => round($duplicatesImporte, 2),
            'duplicadas_detalle' => $dryRun ? $duplicadasDetalle : null,
            'comparadas' => 0,
            'ambiguas' => 0,
            'match_window_minutes' => null,
            'km_tol' => null,
            'no_identificadas' => array_values(array_unique($unresolvedKeys)),
            'no_identificadas_detalle' => $unresolvedDetails,
            'preview' => $dryRun ? $preview : null,
            'preview_por_dia' => $dryRun ? $previewPorDiaOut : null,
            'resumen_totales' => [
                'archivo_bruto_combustible' => [
                    'litros' => (float)$parseStats['totales_brutos_combustible']['litros'],
                    'importe' => (float)$parseStats['totales_brutos_combustible']['importe'],
                ],
                'archivo' => [
                    'litros' => round($totalLitrosArchivo, 2),
                    'importe' => round($totalImporteArchivo, 2),
                ],
                'asociadas' => [
                    'litros' => round($totalLitrosArchivo, 2),
                    'importe' => round($totalImporteArchivo, 2),
                ],
                'a_importar' => [
                    'litros' => round($totalLitrosAImportar, 2),
                    'importe' => round($totalImporteAImportar, 2),
                ],
                'por_cedis' => [
                    'archivo' => $roundTotals($totArchivoPorCedis),
                    'a_guardar' => $roundTotals($totGuardarPorCedis),
                    'insertadas' => $roundTotals($totInsertPorCedis),
                    'actualizadas' => $roundTotals($totUpdatePorCedis),
                    'duplicadas' => $roundTotals($totDuplicadasPorCedis),
                ],
            ],
            'parseo_diagnostico' => $parseStats,
            'comparativa' => [],
            'ambiguas_detalle' => [],
            'nota' => $dryRun ? 'Vista previa (no se guardó nada)' : 'Importación completada (Excel manual)',
        ]);
    } catch (Exception $e) {
        if (!$dryRun && $conn->inTransaction()) {
            $conn->rollBack();
        }
        error_log('Error importar excel manual: ' . $e->getMessage());
        jsonResponse(['success' => false, 'message' => 'Error al importar (Excel manual): ' . $e->getMessage()], 500);
    }
}

$headerMap = null;
$currentVehiculo = null;
$currentUsuario = null;

$parsed = [];
$warnings = [];
$lineNo = 0;
$lastKmsByContext = [];
$parseStats = [
    'filas_combustible_detectadas' => 0,
    'filas_validas' => 0,
    'totales_brutos_combustible' => [
        'litros' => 0.0,
        'importe' => 0.0,
    ],
    'descartes' => [
        'sin_fecha' => ['filas' => 0, 'litros' => 0.0, 'importe' => 0.0],
        'sin_litros' => ['filas' => 0, 'litros' => 0.0, 'importe' => 0.0],
        'sin_precio' => ['filas' => 0, 'litros' => 0.0, 'importe' => 0.0],
        'sin_kms' => ['filas' => 0, 'litros' => 0.0, 'importe' => 0.0],
    ],
];

$registerDiscard = static function (array &$stats, string $reason, ?float $litros, ?float $importe): void {
    if (!isset($stats['descartes'][$reason])) return;
    $stats['descartes'][$reason]['filas']++;
    if ($litros !== null) {
        $stats['descartes'][$reason]['litros'] += $litros;
    }
    if ($importe !== null) {
        $stats['descartes'][$reason]['importe'] += $importe;
    }
};

while (($row = fgetcsv($fh, 0, $delimiter)) !== false) {
    $lineNo++;
    if (!is_array($row)) continue;

    // Detectar encabezado
    if ($headerMap === null) {
        $hm = findHeaderMap($row);
        if ($hm !== null) {
            $headerMap = $hm;
        }
    }

    // Detectar "Vehiculo:" y "Usuario:" en cualquier celda
    $joined = implode(' ', array_map('normText', $row));
    if ($joined !== '') {
        if (preg_match('/\bvehiculo\s*:\s*([0-9A-Za-z_-]+)/i', $joined, $m)) {
            $currentVehiculo = normText($m[1]);
        }
        if (preg_match('/\busuario\s*:\s*([0-9A-Za-z_-]+)/i', $joined, $m2)) {
            $currentUsuario = normText($m2[1]);
        }
    }

    if ($headerMap === null) {
        continue;
    }

    $get = function (string $key) use ($row, $headerMap) {
        if (!isset($headerMap[$key])) return null;
        $idx = $headerMap[$key];
        return $row[$idx] ?? null;
    };

    $producto = normText($get('producto'));
    if ($producto === '' || stripos($producto, 'sub total') !== false) {
        continue;
    }

    // Solo registrar líneas de combustible
    // En reportes de gasolinera, gasolina a veces viene como "Regular"/"Premium" (no como "Gasolina")
    $prodLower = mb_strtolower($producto, 'UTF-8');
    $prodNorm = mb_strtolower(foldAccents($producto), 'UTF-8');
    $isDiesel = (stripos($prodLower, 'diesel') !== false)
        || (stripos($prodLower, 'diésel') !== false)
        || (stripos($prodNorm, 'diesel') !== false);
    $isGasolina = (stripos($prodLower, 'gasolina') !== false)
        || (stripos($prodNorm, 'gasolina') !== false)
        || (stripos($prodLower, 'regular') !== false)
        || (stripos($prodLower, 'premium') !== false)
        || (stripos($prodLower, 'magna') !== false)
        || (stripos($prodNorm, 'magna') !== false);

    if (!$isDiesel && !$isGasolina) {
        continue;
    }

    $parseStats['filas_combustible_detectadas']++;

    $fechaHora = parseFechaHora($get('fecha_hora'));
    $lts = toFloat($get('lts'));
    $precio = toFloat($get('precio'));
    $importe = toFloat($get('importe'));
    $kms = toInt($get('kms'));

    $contextKeyRaw = (string)($currentUsuario ?: $currentVehiculo ?: 'global');
    $contextKey = normalizeIdentKey($contextKeyRaw);
    if ($contextKey === '') {
        $contextKey = 'global';
    }

    // Fallback: si kms viene vacío/0 (por columna corrida o decimal), intentar inferir desde otras columnas numéricas
    if ($kms === null || $kms <= 0 || $kms < 100) {
        $rescued = inferOdometroFromRow($row, $headerMap);
        if ($rescued !== null && ($kms === null || $kms <= 0 || $rescued > $kms)) {
            $kms = $rescued;
        }
    }

    // Fallback adicional: si no viene kms en la fila, reutilizar el último kms conocido
    // del mismo bloque de usuario/vehículo para no perder litros válidos del reporte.
    if (($kms === null || $kms <= 0 || $kms < 100) && isset($lastKmsByContext[$contextKey])) {
        $kms = (int)$lastKmsByContext[$contextKey];
    }

    if ($lts !== null) {
        $parseStats['totales_brutos_combustible']['litros'] += (float)$lts;
    }
    if ($importe !== null) {
        $parseStats['totales_brutos_combustible']['importe'] += (float)$importe;
    }

    if ($fechaHora === null) {
        $registerDiscard($parseStats, 'sin_fecha', $lts, $importe);
        continue;
    }
    if ($lts === null) {
        $registerDiscard($parseStats, 'sin_litros', $lts, $importe);
        continue;
    }
    if ($precio === null) {
        $registerDiscard($parseStats, 'sin_precio', $lts, $importe);
        continue;
    }
    if ($kms === null) {
        $registerDiscard($parseStats, 'sin_kms', $lts, $importe);
        continue;
    }

    if ($importe === null) {
        $importe = round($lts * $precio, 2);
    }

    if ($kms !== null && $kms > 0) {
        $lastKmsByContext[$contextKey] = (int)$kms;
    }

    $parseStats['filas_validas']++;

    $estacion = normText($get('estacion'));
    $bomba = normText($get('bomba'));
    $codigo = normText($get('codigo'));
    $placas = normText($get('placas'));
    $noEcon = normText($get('no_econ'));

    $parsed[] = [
        'linea' => $lineNo,
        'vehiculo' => $currentVehiculo,
        'usuario_reporte' => $currentUsuario,
        'no_econ' => $noEcon,
        'placas' => $placas,
        'kms' => $kms,
        'fecha' => $fechaHora,
        'estacion' => $estacion,
        'bomba' => $bomba,
        'codigo' => $codigo,
        'producto' => $producto,
        'precio' => round($precio, 2),
        'litros' => round($lts, 2),
        'importe' => round($importe, 2),
    ];
}

fclose($fh);

if (!$parsed) {
    jsonResponse([
        'success' => false,
        'message' => 'No se encontraron cargas válidas en el CSV. Asegúrate de que el archivo sea el reporte exportado con columnas como Fecha/Hora, Producto, Precio, Lts, Kms.',
    ], 400);
}

// Resolver unidades y preparar inserts
$unresolved = []; // key => detail
$toInsert = [];

$whereExtras = '';
if ($soloUtilitarias) {
    $whereExtras .= " AND tipo_unidad = 'utilitaria'";
}
if ($excluirMochis && $hasCedis) {
    $whereExtras .= " AND (cedis IS NULL OR cedis != 1)";
}
if ($cedisFiltro > 0 && $hasCedis) {
    $whereExtras .= " AND COALESCE(cedis, 1) = " . $cedisFiltro;
}

$unidadesFiltradas = [];
$unidadesTodas = [];

try {
    ensureUnidadOperativaSchema($conn);
    $joinOperativa = getUnidadOperativaDefaultJoin('u', 'uo');
    $rutaExpr = getUnidadRutaActualExpr('u', 'uo');
    $vendedorExpr = getUnidadVendedorActualExpr('u', 'uo');
    $cedisExpr = $hasCedis ? 'COALESCE(u.cedis, 1)' : '1';

    $sqlUnidadesFiltro = "SELECT u.id,
                               u.numero_unidad,
                               u.placas,
                       u.activo,
                               {$cedisExpr} AS cedis,
                               {$rutaExpr} AS ruta_actual,
                               {$vendedorExpr} AS vendedor_actual
                        FROM unidades u
                        {$joinOperativa}
                   WHERE 1=1 {$whereExtras}";
    $stmtUnidadesFiltro = $conn->query($sqlUnidadesFiltro);
    $unidadesFiltradas = $stmtUnidadesFiltro ? $stmtUnidadesFiltro->fetchAll(PDO::FETCH_ASSOC) : [];

    $sqlUnidadesTodas = "SELECT u.id,
                               u.numero_unidad,
                               u.placas,
                       u.activo,
                               {$cedisExpr} AS cedis,
                               {$rutaExpr} AS ruta_actual,
                               {$vendedorExpr} AS vendedor_actual
                        FROM unidades u
                        {$joinOperativa}
                   WHERE 1=1";
    $stmtUnidadesTodas = $conn->query($sqlUnidadesTodas);
    $unidadesTodas = $stmtUnidadesTodas ? $stmtUnidadesTodas->fetchAll(PDO::FETCH_ASSOC) : [];
} catch (Throwable $e) {
    error_log('Error preparando catálogo avanzado de unidades en importador: ' . $e->getMessage());

    try {
        $cedisExpr = $hasCedis ? 'COALESCE(u.cedis, 1)' : '1';

        $sqlUnidadesFiltro = "SELECT u.id,
                                   u.numero_unidad,
                                   u.placas,
                        u.activo,
                                   {$cedisExpr} AS cedis,
                                   COALESCE(u.ruta, '') AS ruta_actual,
                                   COALESCE(u.vendedor, '') AS vendedor_actual
                            FROM unidades u
                    WHERE 1=1 {$whereExtras}";
        $stmtUnidadesFiltro = $conn->query($sqlUnidadesFiltro);
        $unidadesFiltradas = $stmtUnidadesFiltro ? $stmtUnidadesFiltro->fetchAll(PDO::FETCH_ASSOC) : [];

        $sqlUnidadesTodas = "SELECT u.id,
                                   u.numero_unidad,
                                   u.placas,
                        u.activo,
                                   {$cedisExpr} AS cedis,
                                   COALESCE(u.ruta, '') AS ruta_actual,
                                   COALESCE(u.vendedor, '') AS vendedor_actual
                            FROM unidades u
                    WHERE 1=1";
        $stmtUnidadesTodas = $conn->query($sqlUnidadesTodas);
        $unidadesTodas = $stmtUnidadesTodas ? $stmtUnidadesTodas->fetchAll(PDO::FETCH_ASSOC) : [];
    } catch (Throwable $e2) {
        error_log('Error preparando catálogo básico de unidades en importador: ' . $e2->getMessage());
        jsonResponse([
            'success' => false,
            'message' => 'Error al preparar catálogo de unidades para importar',
            'debug' => $e2->getMessage(),
        ], 500);
    }
}

$buildMap = static function (array $unidades): array {
    $map = [];
    foreach ($unidades as $u) {
        $keys = array_merge(
            identCandidateKeys((string)($u['numero_unidad'] ?? '')),
            identCandidateKeys((string)($u['placas'] ?? ''))
        );

        foreach ($keys as $key) {
            if (!isset($map[$key])) {
                $map[$key] = [];
            }
            $map[$key][(int)$u['id']] = $u;
        }
    }

    return $map;
};

$mapFiltradas = $buildMap($unidadesFiltradas);
$mapTodas = $buildMap($unidadesTodas);

foreach ($parsed as $p) {
    // En el reporte real, normalmente "Usuario: 511" es el número de unidad manejado en BD.
    $ident = $p['usuario_reporte'] ?: ($p['no_econ'] ?: ($p['placas'] ?: ($p['vehiculo'] ?: '')));
    $unidad = null;

    $candidateKeys = [];
    foreach ([$p['usuario_reporte'], $p['no_econ'], $p['placas'], $p['vehiculo']] as $rawIdent) {
        $candidateKeys = array_merge($candidateKeys, identCandidateKeys((string)$rawIdent));
    }
    $candidateKeys = array_values(array_unique($candidateKeys));

    $matches = [];
    foreach ($candidateKeys as $key) {
        if (!isset($mapFiltradas[$key])) continue;
        foreach ($mapFiltradas[$key] as $id => $u) {
            $matches[$id] = $u;
        }
    }

    $matchesGlobal = [];
    foreach ($candidateKeys as $key) {
        if (!isset($mapTodas[$key])) continue;
        foreach ($mapTodas[$key] as $id => $u) {
            $matchesGlobal[$id] = $u;
        }
    }

    if (count($matches) === 1) {
        $unidad = array_values($matches)[0];
    } elseif (count($matches) > 1) {
        $identPrimariaNorm = normalizeIdentKey($ident);
        $scoreMatch = static function (array $u) use ($identPrimariaNorm, $cedisFiltro): int {
            $score = 0;
            $numNorm = normalizeIdentKey((string)($u['numero_unidad'] ?? ''));
            $placaNorm = normalizeIdentKey((string)($u['placas'] ?? ''));

            if ($identPrimariaNorm !== '' && ($numNorm === $identPrimariaNorm || $placaNorm === $identPrimariaNorm)) {
                $score += 100;
            }
            if ((int)($u['activo'] ?? 0) === 1) {
                $score += 40;
            }
            if ($cedisFiltro > 0 && (int)($u['cedis'] ?? 0) === $cedisFiltro) {
                $score += 15;
            }
            if ($numNorm !== '' && $placaNorm !== '') {
                $score += 5;
            }
            $score += min((int)($u['id'] ?? 0), 9999) / 10000;

            return (int)round($score * 1000);
        };

        $orderedMatches = array_values($matches);
        usort($orderedMatches, static function (array $a, array $b) use ($scoreMatch): int {
            $sa = $scoreMatch($a);
            $sb = $scoreMatch($b);
            if ($sa !== $sb) return $sb <=> $sa;
            return ((int)($b['id'] ?? 0)) <=> ((int)($a['id'] ?? 0));
        });

        $best = $orderedMatches[0] ?? null;
        $second = $orderedMatches[1] ?? null;
        if ($best && (!$second || $scoreMatch($best) > $scoreMatch($second))) {
            $unidad = $best;
        }
    } elseif (count($matchesGlobal) === 1) {
        // Si el filtro actual excluye la unidad (p.ej. CEDIS/excluir Mochis),
        // reutilizar la coincidencia global única para evitar altas duplicadas.
        $unidad = array_values($matchesGlobal)[0];
    }

    if (!$unidad) {
        $key = $ident ?: ('linea_' . $p['linea']);
        if (!isset($unresolved[$key])) {
            $coincidencias = [];
            if (!empty($candidateKeys)) {
                foreach ($candidateKeys as $candKey) {
                    if (!isset($mapTodas[$candKey])) continue;
                    foreach ($mapTodas[$candKey] as $uAny) {
                        $coincidencias[(int)$uAny['id']] = [
                            'id' => (int)$uAny['id'],
                            'numero_unidad' => (string)($uAny['numero_unidad'] ?? ''),
                            'ruta_actual' => (string)($uAny['ruta_actual'] ?? ''),
                            'vendedor_actual' => (string)($uAny['vendedor_actual'] ?? ''),
                            'cedis' => (int)($uAny['cedis'] ?? 0),
                        ];
                    }
                }
            }

            $unresolved[$key] = [
                'key' => $key,
                'ident' => $ident,
                'linea' => (int)$p['linea'],
                'usuario_reporte' => $p['usuario_reporte'] ?: null,
                'no_econ' => $p['no_econ'] ?: null,
                'placas' => $p['placas'] ?: null,
                'vehiculo' => $p['vehiculo'] ?: null,
                'coincidencias' => array_values($coincidencias),
                'motivo' => count($matches) > 1 ? 'coincidencia_ambigua' : null,
            ];
        }
        continue;
    }

    $gasolinera = '';
    if ($p['estacion'] !== '') {
        $gasolinera = 'Estación ' . $p['estacion'];
    }

    $obsParts = [];
    $obsParts[] = '[IMPORTADO GASOLINERA]';
    if ($p['vehiculo']) $obsParts[] = 'vehiculo=' . $p['vehiculo'];
    if ($p['usuario_reporte']) $obsParts[] = 'unidad_usuario=' . $p['usuario_reporte'];
    if ($p['bomba']) $obsParts[] = 'bomba=' . $p['bomba'];
    if ($p['codigo']) $obsParts[] = 'codigo=' . $p['codigo'];

    $observaciones = implode(' · ', $obsParts);

    $prodL = mb_strtolower((string)$p['producto'], 'UTF-8');
    $tipoComb = (stripos($prodL, 'diesel') !== false) ? 'Diesel' : 'Gasolina';

    $toInsert[] = [
        'unidad_id' => (int)$unidad['id'],
        'numero_unidad_real' => (string)$unidad['numero_unidad'],
        'ruta_actual' => (string)($unidad['ruta_actual'] ?? ''),
        'vendedor_actual' => (string)($unidad['vendedor_actual'] ?? ''),
        'cedis' => (int)($unidad['cedis'] ?? 0),
        'fecha' => $p['fecha'],
        'kms' => (int)$p['kms'],
        'litros' => (float)$p['litros'],
        'precio' => (float)$p['precio'],
        'importe' => (float)$p['importe'],
        'tipo_combustible' => $tipoComb,
        'gasolinera' => ($gasolinera !== '' ? $gasolinera : null),
        'observaciones' => $observaciones,
        'src' => $p,
    ];
}

$unresolvedKeys = array_keys($unresolved);
$unresolvedDetails = array_values($unresolved);

if (!$toInsert) {
    jsonResponse([
        'success' => false,
        'message' => 'No se pudo asociar ninguna carga a unidades del sistema.',
        'no_identificadas' => $unresolvedKeys,
        'no_identificadas_detalle' => $unresolvedDetails,
        'tip' => 'Asegúrate de que el CSV incluya No. Econ. o Placas que coincidan con la tabla unidades.'
    ], 400);
}

// Insertar evitando duplicados
$fechaExpr = $hasFechaCaptura ? 'COALESCE(fecha_captura_dispositivo, fecha_carga)' : 'fecha_carga';

// Duplicados: tolerar diferencias de segundos y redondeos (Excel/DB a veces difieren)
$litrosTol = 0.05; // 50 ml
$totalTol = 0.50;  // 50 centavos
$timeTolSeconds = 90;

$stmtDup = $conn->prepare(
        "SELECT id
         FROM cargas_combustible
         WHERE unidad_id = :uid
             AND ABS(TIMESTAMPDIFF(SECOND, {$fechaExpr}, :fecha)) <= :time_tol
             AND litros_cargados BETWEEN :litros_min AND :litros_max
             AND total_pagado BETWEEN :total_min AND :total_max
             AND kilometraje_actual = :km
         LIMIT 1"
);

// Comparativa (si no es duplicado exacto): buscar candidatos dentro de una ventana de tiempo y tolerancias.
$stmtCandidates = $conn->prepare(
        "SELECT id,
                        {$fechaExpr} AS fecha_operativa,
            tipo_combustible,
                        litros_cargados,
                        precio_litro,
                        total_pagado,
                        kilometraje_actual,
                        gasolinera,
                        observaciones
         FROM cargas_combustible
         WHERE unidad_id = :uid
             AND (estado IS NULL OR estado != 'rechazado')
             AND kilometraje_actual BETWEEN :km_min AND :km_max
             AND litros_cargados BETWEEN :litros_min AND :litros_max
             AND total_pagado BETWEEN :total_min AND :total_max
             AND ABS(TIMESTAMPDIFF(MINUTE, {$fechaExpr}, :fecha_ref)) <= :win_min
         ORDER BY ABS(TIMESTAMPDIFF(SECOND, {$fechaExpr}, :fecha_ord)) ASC, id ASC
         LIMIT 5"
);

$cols = [
    'unidad_id',
    'litros_cargados',
    'precio_litro',
    'total_pagado',
    'tipo_combustible',
    'kilometraje_actual',
    'gasolinera',
    'observaciones',
    'carga_offline',
    'fecha_sincronizacion',
    'fecha_carga',
];

$values = [
    ':unidad_id',
    ':litros',
    ':precio',
    ':total',
    ':tipo',
    ':km',
    ':gasolinera',
    ':obs',
    '1',
    'NOW()',
    ':fecha_carga',
];

$paramsBase = [];

if (columnExists($conn, 'cargas_combustible', 'numero_unidad_real')) {
    array_splice($cols, 1, 0, ['numero_unidad_real']);
    array_splice($values, 1, 0, [':numero_unidad_real']);
}

if (columnExists($conn, 'cargas_combustible', 'ruta_capturada')) {
    array_splice($cols, 2, 0, ['ruta_capturada']);
    array_splice($values, 2, 0, [':ruta_capturada']);
}

if ($hasFechaCaptura) {
    $cols[] = 'fecha_captura_dispositivo';
    $values[] = ':fecha_captura';
}

$insertSql = 'INSERT INTO cargas_combustible (' . implode(',', $cols) . ') VALUES (' . implode(',', $values) . ')';
$stmtIns = $conn->prepare($insertSql);

// Recalcular por unidad afectada (misma lógica que recalcular_todas.php)
$recalcularUnidad = function (PDO $conn, int $unidadId, bool $hasFechaCaptura) {
    $stmtC = $conn->prepare("SELECT id, fecha_carga, COALESCE(fecha_captura_dispositivo, fecha_carga) AS fecha_operativa, kilometraje_actual, litros_cargados
                     FROM cargas_combustible
                     WHERE unidad_id = :uid AND (estado IS NULL OR estado != 'rechazado')
                     ORDER BY fecha_operativa ASC, id ASC");
    $stmtC->execute([':uid' => $unidadId]);
    $cargas = $stmtC->fetchAll(PDO::FETCH_ASSOC);
    if (!$cargas) return;

    $prevKm = null;
    $prevFecha = null;

    foreach ($cargas as $c) {
        $id = (int)$c['id'];
        $kmAct = isset($c['kilometraje_actual']) ? (float)$c['kilometraje_actual'] : null;
        $litros = isset($c['litros_cargados']) ? (float)$c['litros_cargados'] : 0.0;

        $kmAnt = $prevKm;
        $dif = 0;
        $rend = null;

        if ($kmAnt !== null && $kmAct !== null) {
            $difCalc = $kmAct - $kmAnt;
            if ($difCalc >= 0) {
                $dif = $difCalc;
                $rend = ($litros > 0) ? ($dif / $litros) : null;
            } else {
                $dif = 0;
                $rend = null;
            }
        }

        $dias = null;
        if ($prevFecha) {
            $d1 = new DateTime($prevFecha);
            $d2 = new DateTime($c['fecha_operativa'] ?? $c['fecha_carga']);
            $dias = (int)$d1->diff($d2)->format('%a');
        }

        $upd = $conn->prepare("UPDATE cargas_combustible
                               SET kilometraje_anterior = :km_ant,
                                   diferencia_km = :dif,
                                   rendimiento = :rend,
                                   dias_desde_ultima_carga = :dias
                               WHERE id = :id");
        $upd->execute([
            ':km_ant' => $kmAnt,
            ':dif' => $dif,
            ':rend' => $rend,
            ':dias' => $dias,
            ':id' => $id,
        ]);

        $prevKm = $kmAct;
        $prevFecha = $c['fecha_operativa'] ?? $c['fecha_carga'];
    }
};

$inserted = 0;
$duplicates = 0;
$skipped = 0;
$compared = 0;
$ambiguous = 0;
$updated = 0;
$wouldUpdate = 0;
$affectedUnits = [];
$preview = [];
$previewPorDia = [];
$comparativa = [];
$ambiguas = [];
$totalLitrosArchivo = 0.0;
$totalImporteArchivo = 0.0;
$totalLitrosAsociadas = 0.0;
$totalImporteAsociadas = 0.0;
$totalLitrosAImportar = 0.0;
$totalImporteAImportar = 0.0;

foreach ($parsed as $pRow) {
    $totalLitrosArchivo += (float)($pRow['litros'] ?? 0);
    $totalImporteArchivo += (float)($pRow['importe'] ?? 0);
}
foreach ($toInsert as $tRow) {
    $totalLitrosAsociadas += (float)($tRow['litros'] ?? 0);
    $totalImporteAsociadas += (float)($tRow['importe'] ?? 0);
}

$stmtUpd = $conn->prepare("UPDATE cargas_combustible SET kilometraje_actual = :km, tipo_combustible = :tipo WHERE id = :id");

try {
    if (!$dryRun) {
        ensureSegmentosSchema($conn);
    }

    if (!$dryRun) {
        $conn->beginTransaction();
    }

    foreach ($toInsert as $row) {
        $stmtDup->execute([
            'uid' => $row['unidad_id'],
            'fecha' => $row['fecha'],
            'time_tol' => $timeTolSeconds,
            'litros_min' => $row['litros'] - $litrosTol,
            'litros_max' => $row['litros'] + $litrosTol,
            'total_min' => $row['importe'] - $totalTol,
            'total_max' => $row['importe'] + $totalTol,
            'km' => $row['kms'],
        ]);
        $dupId = $stmtDup->fetchColumn();
        if ($dupId) {
            $duplicates++;
            continue;
        }

        // Comparativa: candidato(s) dentro de ventana de tiempo y tolerancia de km
        $stmtCandidates->execute([
            'uid' => $row['unidad_id'],
            'fecha_ref' => $row['fecha'],
            'fecha_ord' => $row['fecha'],
            'win_min' => $matchWindowMinutes,
            'km_min' => $row['kms'] - $kmTol,
            'km_max' => $row['kms'] + $kmTol,
            'litros_min' => $row['litros'] - $litrosTol,
            'litros_max' => $row['litros'] + $litrosTol,
            'total_min' => $row['importe'] - $totalTol,
            'total_max' => $row['importe'] + $totalTol,
        ]);
        $cands = $stmtCandidates->fetchAll(PDO::FETCH_ASSOC);
        if ($cands && count($cands) > 0) {
            if (count($cands) === 1) {
                $compared++;
                $c = $cands[0];
                $minDiff = null;
                try {
                    $d1 = new DateTime($row['fecha']);
                    $d2 = new DateTime((string)($c['fecha_operativa'] ?? $row['fecha']));
                    $minDiff = (int)round(abs($d1->getTimestamp() - $d2->getTimestamp()) / 60);
                } catch (Exception $e) {}

                if (count($comparativa) < 100) {
                    $comparativa[] = [
                        'unidad' => $row['numero_unidad_real'],
                        'src' => [
                            'fecha' => $row['fecha'],
                            'litros' => $row['litros'],
                            'precio' => $row['precio'],
                            'importe' => $row['importe'],
                            'kms' => $row['kms'],
                        ],
                        'match' => [
                            'id' => (int)$c['id'],
                            'fecha' => (string)$c['fecha_operativa'],
                            'litros' => isset($c['litros_cargados']) ? (float)$c['litros_cargados'] : null,
                            'precio' => isset($c['precio_litro']) ? (float)$c['precio_litro'] : null,
                            'importe' => isset($c['total_pagado']) ? (float)$c['total_pagado'] : null,
                            'kms' => isset($c['kilometraje_actual']) ? (int)$c['kilometraje_actual'] : null,
                        ],
                        'diff' => [
                            'minutos' => $minDiff,
                            'litros' => (isset($c['litros_cargados']) ? (float)$c['litros_cargados'] : 0) - (float)$row['litros'],
                            'importe' => (isset($c['total_pagado']) ? (float)$c['total_pagado'] : 0) - (float)$row['importe'],
                            'kms' => (isset($c['kilometraje_actual']) ? (int)$c['kilometraje_actual'] : 0) - (int)$row['kms'],
                        ]
                    ];
                }

                // Si ya existe un match razonable, no insertamos para evitar duplicado (comparativa).
                // Pero si el registro existente fue importado y quedó con KM=0 o tipo incorrecto, lo actualizamos.
                $obs = (string)($c['observaciones'] ?? '');
                $isImported = (stripos($obs, '[IMPORTADO GASOLINERA]') !== false);
                $kmOld = isset($c['kilometraje_actual']) ? (int)$c['kilometraje_actual'] : 0;
                $kmNew = (int)$row['kms'];
                $tipoOld = (string)($c['tipo_combustible'] ?? '');
                $tipoNew = (string)$row['tipo_combustible'];

                $needsKmFix = ($kmNew > 0) && ($kmOld <= 0);
                $needsTipoFix = ($tipoOld !== '' && $tipoNew !== '' && strcasecmp($tipoOld, $tipoNew) !== 0);

                if ($isImported && ($needsKmFix || $needsTipoFix)) {
                    if ($dryRun) {
                        $wouldUpdate++;
                        continue;
                    }
                    $stmtUpd->execute([
                        ':km' => ($needsKmFix ? $kmNew : $kmOld),
                        ':tipo' => ($needsTipoFix ? $tipoNew : $tipoOld),
                        ':id' => (int)$c['id'],
                    ]);
                    $updated++;
                    $affectedUnits[$row['unidad_id']] = true;
                    continue;
                }

                continue;
            }

            // Ambiguo: hay más de un candidato dentro del rango
            $ambiguous++;
            if (count($ambiguas) < 50) {
                $ambiguas[] = [
                    'unidad' => $row['numero_unidad_real'],
                    'src' => [
                        'fecha' => $row['fecha'],
                        'litros' => $row['litros'],
                        'importe' => $row['importe'],
                        'kms' => $row['kms'],
                    ],
                    'candidatos' => array_map(function ($c) {
                        return [
                            'id' => (int)$c['id'],
                            'fecha' => (string)$c['fecha_operativa'],
                            'litros' => isset($c['litros_cargados']) ? (float)$c['litros_cargados'] : null,
                            'importe' => isset($c['total_pagado']) ? (float)$c['total_pagado'] : null,
                            'kms' => isset($c['kilometraje_actual']) ? (int)$c['kilometraje_actual'] : null,
                        ];
                    }, $cands)
                ];
            }

            if (!$forzarAmbiguas) {
                continue;
            }
        }

        if ($dryRun) {
            $preview[] = $row;
            $totalLitrosAImportar += (float)($row['litros'] ?? 0);
            $totalImporteAImportar += (float)($row['importe'] ?? 0);
            $dia = substr((string)($row['fecha'] ?? ''), 0, 10);
            if ($dia === '' || strlen($dia) !== 10) {
                $dia = 'sin_fecha';
            }
            if (!isset($previewPorDia[$dia])) {
                $previewPorDia[$dia] = [
                    'fecha' => $dia,
                    'cargas' => 0,
                    'litros' => 0.0,
                    'importe' => 0.0,
                    'unidades' => [],
                ];
            }
            $previewPorDia[$dia]['cargas']++;
            $previewPorDia[$dia]['litros'] += (float)($row['litros'] ?? 0);
            $previewPorDia[$dia]['importe'] += (float)($row['importe'] ?? 0);
            $previewPorDia[$dia]['unidades'][(string)($row['numero_unidad_real'] ?? '')] = true;
            continue;
        }

        $params = [
            ':unidad_id' => $row['unidad_id'],
            ':litros' => $row['litros'],
            ':precio' => $row['precio'],
            ':total' => $row['importe'],
            ':tipo' => $row['tipo_combustible'],
            ':km' => $row['kms'],
            ':gasolinera' => $row['gasolinera'],
            ':obs' => $row['observaciones'],
            ':fecha_carga' => $row['fecha'],
        ];

        if (in_array('numero_unidad_real', $cols, true)) {
            $params[':numero_unidad_real'] = $row['numero_unidad_real'];
        }
        if (in_array('ruta_capturada', $cols, true)) {
            $params[':ruta_capturada'] = trim((string)($row['ruta_actual'] ?? ''));
        }
        if ($hasFechaCaptura) {
            $params[':fecha_captura'] = $row['fecha'];
        }

        $stmtIns->execute($params);
        $inserted++;
        $totalLitrosAImportar += (float)($row['litros'] ?? 0);
        $totalImporteAImportar += (float)($row['importe'] ?? 0);
        $affectedUnits[$row['unidad_id']] = true;
    }

    if (!$dryRun) {
        rebuildSegmentContextsAndCalculations($conn);

        $conn->commit();
    }

    if (!empty($previewPorDia)) {
        ksort($previewPorDia);
    }
    $previewPorDiaOut = array_values(array_map(static function (array $item): array {
        $item['litros'] = round((float)($item['litros'] ?? 0), 2);
        $item['importe'] = round((float)($item['importe'] ?? 0), 2);
        $item['unidades'] = count(array_keys($item['unidades'] ?? []));
        return $item;
    }, $previewPorDia));

    foreach ($parseStats['descartes'] as $key => $item) {
        $parseStats['descartes'][$key]['litros'] = round((float)($item['litros'] ?? 0), 2);
        $parseStats['descartes'][$key]['importe'] = round((float)($item['importe'] ?? 0), 2);
    }
    $parseStats['totales_brutos_combustible']['litros'] = round((float)($parseStats['totales_brutos_combustible']['litros'] ?? 0), 2);
    $parseStats['totales_brutos_combustible']['importe'] = round((float)($parseStats['totales_brutos_combustible']['importe'] ?? 0), 2);

    jsonResponse([
        'success' => true,
        'dry_run' => $dryRun,
        'total_encontradas' => count($parsed),
        'total_asociadas' => count($toInsert),
        'insertadas' => $inserted,
        'actualizadas' => $updated,
        'actualizables' => $dryRun ? $wouldUpdate : null,
        'duplicadas' => $duplicates,
        'comparadas' => $compared,
        'ambiguas' => $ambiguous,
        'match_window_minutes' => $matchWindowMinutes,
        'km_tol' => $kmTol,
        'no_identificadas' => $unresolvedKeys,
        'no_identificadas_detalle' => $unresolvedDetails,
        'preview' => $dryRun ? array_slice($preview, 0, 25) : null,
        'preview_por_dia' => $dryRun ? $previewPorDiaOut : null,
        'resumen_totales' => [
            'archivo_bruto_combustible' => [
                'litros' => (float)$parseStats['totales_brutos_combustible']['litros'],
                'importe' => (float)$parseStats['totales_brutos_combustible']['importe'],
            ],
            'archivo' => [
                'litros' => round($totalLitrosArchivo, 2),
                'importe' => round($totalImporteArchivo, 2),
            ],
            'asociadas' => [
                'litros' => round($totalLitrosAsociadas, 2),
                'importe' => round($totalImporteAsociadas, 2),
            ],
            'a_importar' => [
                'litros' => round($totalLitrosAImportar, 2),
                'importe' => round($totalImporteAImportar, 2),
            ],
        ],
        'parseo_diagnostico' => $parseStats,
        'comparativa' => $comparativa,
        'ambiguas_detalle' => $ambiguas,
        'nota' => $dryRun ? 'Vista previa (no se guardó nada)' : 'Importación completada',
    ]);

} catch (Exception $e) {
    if (!$dryRun && $conn->inTransaction()) {
        $conn->rollBack();
    }
    error_log('Error importar_reporte_gasolinera: ' . $e->getMessage());
    jsonResponse(['success' => false, 'message' => 'Error al importar: ' . $e->getMessage()], 500);
}
