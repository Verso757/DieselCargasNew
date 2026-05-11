<?php
// dashboard/api/import_taller_gastos_csv.php
require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/../../taller_gastos_helper.php';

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

$replaceAll = isset($_POST['replace_all']) ? ((int)$_POST['replace_all'] === 1) : false;

$filename = (string)($_FILES['archivo']['name'] ?? '');
$ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
$tmp = (string)$_FILES['archivo']['tmp_name'];

if (!in_array($ext, ['csv'], true)) {
    jsonResponse([
        'success' => false,
        'message' => 'Formato no soportado. Sube un CSV.',
        'hint' => 'En Excel: Archivo → Guardar como → CSV (delimitado por comas)'
    ], 400);
}

function detectCsvDelimiter(string $line): string {
    $c = substr_count($line, ',');
    $s = substr_count($line, ';');
    return ($s > $c) ? ';' : ',';
}

function normHeaderKey(string $s): string {
    $s = trim($s);
    // quitar BOM
    $s = preg_replace('/^\xEF\xBB\xBF/', '', $s) ?? $s;
    $s = mb_strtolower($s, 'UTF-8');
    $s = str_replace(["\u00A0", "\xC2\xA0"], ' ', $s);
    $s = trim($s);
    return $s;
}

function tgToInt($v): ?int {
    $s = tallerGastosNormalizeText($v);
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

$conn = getConnection();
ensureTallerGastosSchema($conn);

$inserted = 0;
$skipped = 0;
$errors = 0;

try {
    $fh = fopen($tmp, 'rb');
    if (!$fh) {
        jsonResponse(['success' => false, 'message' => 'No se pudo leer el archivo'], 400);
    }

    $firstLine = fgets($fh);
    if ($firstLine === false) {
        fclose($fh);
        jsonResponse(['success' => false, 'message' => 'CSV vacío'], 400);
    }

    $delimiter = detectCsvDelimiter($firstLine);
    rewind($fh);

    $header = fgetcsv($fh, 0, $delimiter);
    if (!$header || !is_array($header)) {
        fclose($fh);
        jsonResponse(['success' => false, 'message' => 'No se pudo leer encabezado'], 400);
    }

    $map = [];
    foreach ($header as $idx => $name) {
        $key = normHeaderKey((string)$name);
        if ($key === '') continue;

        // Normalizar variantes
        $key = str_replace(['á', 'é', 'í', 'ó', 'ú'], ['a', 'e', 'i', 'o', 'u'], $key);
        $key = str_replace(['\\t', '\\r', '\\n'], ' ', $key);
        $key = trim($key);

        if (in_array($key, ['cedis'], true)) $map['cedis'] = $idx;
        else if (in_array($key, ['tipo'], true)) $map['tipo'] = $idx;
        else if (in_array($key, ['rubro'], true)) $map['rubro'] = $idx;
        else if (in_array($key, ['descripcion', 'descrip', 'descripcion '], true)) $map['descripcion'] = $idx;
        else if (in_array($key, ['fecha', 'fecha '], true)) $map['fecha'] = $idx;
        else if (in_array($key, ['semana'], true)) $map['semana'] = $idx;
        else if (in_array($key, ['unidad'], true)) $map['unidad'] = $idx;
        else if (in_array($key, ['mes'], true)) $map['mes'] = $idx;
        else if (in_array($key, ['categoria'], true)) $map['categoria'] = $idx;
        else if (in_array($key, ['total'], true)) $map['total'] = $idx;
        else if (in_array($key, ['ano', 'año', 'anio'], true)) $map['anio'] = $idx;
    }

    $required = ['cedis', 'rubro', 'descripcion', 'mes', 'categoria', 'total', 'anio'];
    foreach ($required as $req) {
        if (!array_key_exists($req, $map)) {
            fclose($fh);
            jsonResponse(['success' => false, 'message' => 'CSV inválido: falta columna ' . $req], 400);
        }
    }

    // Si se solicita reemplazar todo, truncar antes de iniciar la transacción
    if ($replaceAll) {
        $conn->exec('TRUNCATE TABLE taller_gastos');
    }

    $conn->beginTransaction();

    $stmtIns = $conn->prepare('INSERT IGNORE INTO taller_gastos (
        cedis, cedis_nombre, tipo, rubro, descripcion, fecha, semana, unidad, mes, mes_nombre, categoria, total, anio, source_hash
    ) VALUES (
        :cedis, :cedis_nombre, :tipo, :rubro, :descripcion, :fecha, :semana, :unidad, :mes, :mes_nombre, :categoria, :total, :anio, :hash
    )');

    while (($row = fgetcsv($fh, 0, $delimiter)) !== false) {
        if (!is_array($row) || count($row) < 3) {
            $skipped++;
            continue;
        }

        $cedisNombre = tallerGastosNormalizeText($row[$map['cedis']] ?? '');
        $cedisId = tallerGastosCedisToId($conn, $cedisNombre);

        $tipo = array_key_exists('tipo', $map) ? tallerGastosNormalizeText($row[$map['tipo']] ?? '') : '';
        $rubro = tallerGastosNormalizeText($row[$map['rubro']] ?? '');
        $descripcion = tallerGastosNormalizeText($row[$map['descripcion']] ?? '');
        $fechaRaw = array_key_exists('fecha', $map) ? tallerGastosNormalizeText($row[$map['fecha']] ?? '') : '';
        $semana = array_key_exists('semana', $map) ? tgToInt($row[$map['semana']] ?? '') : null;
        $unidad = array_key_exists('unidad', $map) ? tallerGastosNormalizeText($row[$map['unidad']] ?? '') : '';
        $mesNombre = tallerGastosNormalizeText($row[$map['mes']] ?? '');
        $mesNum = tallerGastosMesToNumber($mesNombre);
        $categoria = tallerGastosNormalizeText($row[$map['categoria']] ?? '');
        $total = tallerGastosToDecimal($row[$map['total']] ?? null);
        $anioVal = tgToInt($row[$map['anio']] ?? '') ?? 0;

        if ($anioVal <= 0 || $total === null) {
            $skipped++;
            continue;
        }

        $fechaIso = ($fechaRaw !== '') ? tallerGastosParseFecha($fechaRaw, $anioVal, $mesNum) : null;

        $hashParts = [
            (string)$cedisId,
            $cedisNombre,
            $tipo,
            $rubro,
            $descripcion,
            (string)($fechaIso ?? ''),
            (string)($semana ?? ''),
            $unidad,
            (string)$mesNum,
            $mesNombre,
            $categoria,
            number_format((float)$total, 2, '.', ''),
            (string)$anioVal,
        ];
        $hash = sha1(implode('|', $hashParts));

        $ok = $stmtIns->execute([
            'cedis' => $cedisId,
            'cedis_nombre' => $cedisNombre,
            'tipo' => $tipo,
            'rubro' => $rubro,
            'descripcion' => $descripcion,
            'fecha' => $fechaIso,
            'semana' => $semana,
            'unidad' => $unidad,
            'mes' => ($mesNum > 0 ? $mesNum : null),
            'mes_nombre' => $mesNombre,
            'categoria' => $categoria,
            'total' => (float)$total,
            'anio' => $anioVal,
            'hash' => $hash,
        ]);

        if ($ok) {
            $rowCount = (int)$stmtIns->rowCount();
            if ($rowCount > 0) $inserted++;
            else $skipped++;
        } else {
            $errors++;
        }
    }

    fclose($fh);
    $conn->commit();

    jsonResponse([
        'success' => true,
        'message' => 'Importación completada',
        'replace_all' => $replaceAll,
        'inserted' => $inserted,
        'skipped' => $skipped,
        'errors' => $errors,
    ]);
} catch (Throwable $e) {
    try {
        if ($conn->inTransaction()) $conn->rollBack();
    } catch (Throwable $_) {}
    error_log('import_taller_gastos_csv error: ' . $e->getMessage() . ' | ' . $e->getTraceAsString());
    jsonResponse(['success' => false, 'message' => 'Error al importar el CSV: ' . $e->getMessage()], 500);
}
