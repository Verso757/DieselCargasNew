<?php
// dashboard/reporte_excel.php
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../unidad_operativa_helper.php';
require_once __DIR__ . '/../segmentos_helper.php';

session_start();
if (!isset($_SESSION['usuario_id'])) {
    header('Location: ../login.php');
    exit;
}

$conn = getConnection();
$fecha_inicio = isset($_GET['fecha_inicio']) ? $_GET['fecha_inicio'] : '';
$fecha_fin = isset($_GET['fecha_fin']) ? $_GET['fecha_fin'] : '';
$cedis = isset($_GET['cedis']) ? (int)$_GET['cedis'] : 0;

ensureUnidadOperativaSchema($conn);
ensureSegmentosSchema($conn);

$unidadIdExpr = segmentosColumnExists($conn, 'cargas_combustible', 'unidad_id_calculo')
    ? 'COALESCE(c.unidad_id_calculo, c.unidad_id)'
    : 'c.unidad_id';
$joinOperativaHistorica = getUnidadOperativaHistoricaJoin('c', 'ucalc', 'uoh');
$cedisExprHistorico = getUnidadCedisHistoricoExpr('ucalc', 'uoh');
$hasCedisOverride = segmentosColumnExists($conn, 'cargas_combustible', 'cedis_override');
$cedisFinalExpr = $hasCedisOverride ? "COALESCE(c.cedis_override, {$cedisExprHistorico})" : $cedisExprHistorico;

$where = ["1=1"];
$params = [];

if (!empty($fecha_inicio)) {
    $where[] = "DATE(COALESCE(c.fecha_captura_dispositivo, c.fecha_carga)) >= :fecha_inicio";
    $params['fecha_inicio'] = $fecha_inicio;
}
if (!empty($fecha_fin)) {
    $where[] = "DATE(COALESCE(c.fecha_captura_dispositivo, c.fecha_carga)) <= :fecha_fin";
    $params['fecha_fin'] = $fecha_fin;
}
if (in_array($cedis, [1, 2, 3], true)) {
    $where[] = "{$cedisFinalExpr} = :cedis";
    $params['cedis'] = $cedis;
}
// Ocultar eliminadas
$where[] = "(c.observaciones IS NULL OR c.observaciones NOT LIKE '[ELIMINADO]%')";
// Ocultar marcadas como no cargo
$where[] = "c.total_pagado > 0"; 

$whereClause = implode(' AND ', $where);

try {
    $stmt = $conn->prepare("
        SELECT 
            COALESCE(c.ruta_capturada, u.ruta) AS ruta,
            SUM(c.litros_cargados) as litros_totales,
            SUM(c.total_pagado) as importe_total,
            COUNT(DISTINCT u.numero_unidad) as unidades_distintas,
            GROUP_CONCAT(DISTINCT u.numero_unidad ORDER BY u.numero_unidad ASC SEPARATOR ', ') as lista_unidades
        FROM cargas_combustible c
        JOIN unidades u ON c.unidad_id = u.id
        JOIN unidades ucalc ON ucalc.id = {$unidadIdExpr}
        {$joinOperativaHistorica}
        WHERE $whereClause
        GROUP BY COALESCE(c.ruta_capturada, u.ruta)
        ORDER BY ruta ASC
    ");
    $stmt->execute($params);
    $reporte = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    die("Error al generar el reporte: " . $e->getMessage());
}

$filename = "Reporte_Evidencias_" . date('Ymd_His') . ".csv";

// Headers para forzar descarga CSV
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Pragma: no-cache');
header('Expires: 0');

$output = fopen('php://output', 'w');

// BOM para que Excel detecte UTF-8 correctamente (tildes, eñes)
fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));

// Cabeceras
fputcsv($output, ['Ruta', 'Litros Totales', 'Importe Total', 'Observacion']);

$gran_total_litros = 0;
$gran_total_importe = 0;

foreach ($reporte as $row) {
    $ruta = $row['ruta'] ?: 'SIN RUTA';
    $obs = ($row['unidades_distintas'] > 1) 
        ? "Cambio de unidad (" . $row['lista_unidades'] . ")"
        : "Unidad: " . $row['lista_unidades'];
        
    fputcsv($output, [
        $ruta,
        round($row['litros_totales'], 2),
        round($row['importe_total'], 2),
        $obs
    ]);
    
    $gran_total_litros += $row['litros_totales'];
    $gran_total_importe += $row['importe_total'];
}

// Espacio y totales
fputcsv($output, []);
fputcsv($output, ['GRAN TOTAL', round($gran_total_litros, 2), round($gran_total_importe, 2), '']);

fclose($output);
exit;
