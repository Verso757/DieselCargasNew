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
if (!in_array($rolRaw, ['admin', 'supervisor'], true)) {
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

$excluirMochis = isset($_POST['excluir_mochis']) ? ((int)$_POST['excluir_mochis'] === 1) : false;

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

    // Último intento
    try {
        $dt = new DateTime($s);
        return $dt->format('Y-m-d H:i:s');
    } catch (Exception $e) {
        return null;
    }
}

function detectDelimiter(string $line): string {
    $c = substr_count($line, ',');
    $s = substr_count($line, ';');
    return ($s > $c) ? ';' : ',';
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

$headerMap = null;
$currentVehiculo = null;
$currentUsuario = null;

$parsed = [];
$warnings = [];
$lineNo = 0;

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
    $isDiesel = (stripos($prodLower, 'diesel') !== false);
    $isGasolina = (stripos($prodLower, 'gasolina') !== false)
        || (stripos($prodLower, 'regular') !== false)
        || (stripos($prodLower, 'premium') !== false);

    if (!$isDiesel && !$isGasolina) {
        continue;
    }

    $fechaHora = parseFechaHora($get('fecha_hora'));
    $lts = toFloat($get('lts'));
    $precio = toFloat($get('precio'));
    $importe = toFloat($get('importe'));
    $kms = toInt($get('kms'));

    // Fallback: si kms viene vacío/0 (por columna corrida o decimal), intentar inferir desde otras columnas numéricas
    if ($kms === null || $kms <= 0 || $kms < 100) {
        $rescued = inferOdometroFromRow($row, $headerMap);
        if ($rescued !== null && ($kms === null || $kms <= 0 || $rescued > $kms)) {
            $kms = $rescued;
        }
    }

    if ($fechaHora === null || $lts === null || $precio === null || $kms === null) {
        // fila incompleta
        continue;
    }

    if ($importe === null) {
        $importe = round($lts * $precio, 2);
    }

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

$stmtByNumero = $conn->prepare("SELECT id, numero_unidad FROM unidades WHERE activo = 1 AND numero_unidad = :num {$whereExtras} LIMIT 1");
$stmtByPlacas = $conn->prepare("SELECT id, numero_unidad FROM unidades WHERE activo = 1 AND placas = :placas {$whereExtras} LIMIT 1");

foreach ($parsed as $p) {
    // En el reporte real, normalmente "Usuario: 511" es el número de unidad manejado en BD.
    $ident = $p['usuario_reporte'] ?: ($p['no_econ'] ?: ($p['placas'] ?: ($p['vehiculo'] ?: '')));
    $unidad = null;

    if ($p['usuario_reporte']) {
        $stmtByNumero->execute(['num' => $p['usuario_reporte']]);
        $unidad = $stmtByNumero->fetch(PDO::FETCH_ASSOC) ?: null;
    }
    if (!$unidad && $p['no_econ']) {
        $stmtByNumero->execute(['num' => $p['no_econ']]);
        $unidad = $stmtByNumero->fetch(PDO::FETCH_ASSOC) ?: null;
    }
    if (!$unidad && $p['placas']) {
        $stmtByPlacas->execute(['placas' => $p['placas']]);
        $unidad = $stmtByPlacas->fetch(PDO::FETCH_ASSOC) ?: null;
    }
    if (!$unidad && $p['vehiculo']) {
        // Último fallback: intentar que "vehiculo" coincida con numero_unidad
        $stmtByNumero->execute(['num' => $p['vehiculo']]);
        $unidad = $stmtByNumero->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    if (!$unidad) {
        $key = $ident ?: ('linea_' . $p['linea']);
        if (!isset($unresolved[$key])) {
            $unresolved[$key] = [
                'key' => $key,
                'ident' => $ident,
                'linea' => (int)$p['linea'],
                'usuario_reporte' => $p['usuario_reporte'] ?: null,
                'no_econ' => $p['no_econ'] ?: null,
                'placas' => $p['placas'] ?: null,
                'vehiculo' => $p['vehiculo'] ?: null,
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
$comparativa = [];
$ambiguas = [];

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
        if ($hasFechaCaptura) {
            $params[':fecha_captura'] = $row['fecha'];
        }

        $stmtIns->execute($params);
        $inserted++;
        $affectedUnits[$row['unidad_id']] = true;
    }

    if (!$dryRun) {
        rebuildSegmentContextsAndCalculations($conn);

        $conn->commit();
    }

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
