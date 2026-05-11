<?php
$base = __DIR__ . DIRECTORY_SEPARATOR;
$rawA = file_get_contents($base . 'estado_consolidado_2026-04-25.json');
$rawB = file_get_contents($base . 'estado_comparar_2026-04-25.json');
// Remove UTF-8 BOM if present and normalize
$rawA = preg_replace('/^\xEF\xBB\xBF/', '', $rawA);
$rawB = preg_replace('/^\xEF\xBB\xBF/', '', $rawB);
$a = json_decode($rawA, true);
$b = json_decode($rawB, true);
if (json_last_error() !== JSON_ERROR_NONE) {
    echo "JSON decode error consolidated: " . json_last_error_msg() . "\n";
}
if (json_last_error() !== JSON_ERROR_NONE) {
    echo "JSON decode error comparar: " . json_last_error_msg() . "\n";
}
if (!$a || !$b) {
    echo "Error cargando JSON\n"; exit(1);
}
$dayA = $a['days'][0] ?? null;
$dayB = $b['days'][0] ?? null;
$rutasA = array_map('strval', $dayA['rutas'] ?? []);
$rutasB = array_map('strval', $dayB['rutas'] ?? []);
$onlyA = array_values(array_diff($rutasA, $rutasB));
$onlyB = array_values(array_diff($rutasB, $rutasA));
echo "Rutas en Consolidado: " . implode(',', $rutasA) . "\n\n";
echo "Rutas en Comparar:    " . implode(',', $rutasB) . "\n\n";
if ($onlyA) echo "Solo en Consolidado: " . implode(',', $onlyA) . "\n";
if ($onlyB) echo "Solo en Comparar:    " . implode(',', $onlyB) . "\n";
// Mostrar presupuesto por ruta si existe
$rdA = [];
foreach ($dayA['rutas_detalle'] ?? [] as $d) $rdA[(string)$d['ruta']] = $d['presupuesto_litros'];
$rdB = [];
foreach ($dayB['rutas_detalle'] ?? [] as $d) $rdB[(string)$d['ruta']] = $d['presupuesto_litros'];
$union = array_values(array_unique(array_merge(array_keys($rdA), array_keys($rdB))));
foreach ($union as $r) {
    $pa = isset($rdA[$r]) ? $rdA[$r] : '(no)';
    $pb = isset($rdB[$r]) ? $rdB[$r] : '(no)';
    if ($pa !== $pb) echo "Ruta {$r} -> Consolidado: {$pa}  Comparar: {$pb}\n";
}
