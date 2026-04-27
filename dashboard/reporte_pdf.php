<?php
// dashboard/reporte_pdf.php
require_once __DIR__ . '/../config.php';

// Verificar autenticación
session_start();
if (!isset($_SESSION['usuario_id'])) {
    header('Location: ../login.php');
    exit;
}

$conn = getConnection();
require_once __DIR__ . '/../unidad_operativa_helper.php';
require_once __DIR__ . '/../segmentos_helper.php';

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

    // Totales generales
    $gran_total_litros = 0;
    $gran_total_importe = 0;
    foreach ($reporte as $row) {
        $gran_total_litros += $row['litros_totales'];
        $gran_total_importe += $row['importe_total'];
    }

} catch (PDOException $e) {
    die("Error al generar el reporte: " . $e->getMessage());
}

$titleFecha = "Todas las fechas";
if (!empty($fecha_inicio) && !empty($fecha_fin)) {
    $titleFecha = "Del $fecha_inicio al $fecha_fin";
} elseif (!empty($fecha_inicio)) {
    $titleFecha = "Desde $fecha_inicio";
} elseif (!empty($fecha_fin)) {
    $titleFecha = "Hasta $fecha_fin";
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Reporte de Evidencias PDF</title>
    <style>
        body { font-family: Arial, sans-serif; font-size: 12px; color: #333; margin: 0; padding: 20px; }
        .header { text-align: center; margin-bottom: 20px; }
        .header h1 { margin: 0; font-size: 18px; color: #111827; }
        .header p { margin: 5px 0 0 0; font-size: 14px; color: #4b5563; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 20px; }
        th, td { padding: 8px 10px; border: 1px solid #d1d5db; text-align: left; }
        th { background-color: #f3f4f6; font-weight: bold; color: #1f2937; text-transform: uppercase; font-size: 11px; }
        tr:nth-child(even) { background-color: #f9fafb; }
        .text-right { text-align: right; }
        .text-center { text-align: center; }
        .totals-row { font-weight: bold; background-color: #e5e7eb !important; }
        .alert-text { color: #dc2626; font-weight: bold; font-size: 11px; }
        
        @media print {
            body { padding: 0; }
            .no-print { display: none !important; }
            @page { margin: 1cm; }
        }
        
        .btn-print {
            display: inline-block;
            padding: 10px 20px;
            background-color: #2563eb;
            color: white;
            text-decoration: none;
            border-radius: 5px;
            font-weight: bold;
            margin-bottom: 20px;
            cursor: pointer;
            border: none;
        }
        .btn-print:hover { background-color: #1d4ed8; }
    </style>
</head>
<body>
    <div class="no-print" style="text-align: right;">
        <button class="btn-print" onclick="window.print()">🖨️ Imprimir / Guardar PDF</button>
    </div>

    <div class="header">
        <h1>Reporte de Consumo por Ruta</h1>
        <p><?= htmlspecialchars($titleFecha) ?></p>
    </div>

    <table>
        <thead>
            <tr>
                <th>Ruta</th>
                <th class="text-right">Litros Totales</th>
                <th class="text-right">Importe Total</th>
                <th>Observación (Unidades en la Ruta)</th>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($reporte)): ?>
            <tr>
                <td colspan="4" class="text-center">No hay datos para el período seleccionado</td>
            </tr>
            <?php else: ?>
                <?php foreach ($reporte as $row): ?>
                <tr>
                    <td><?= htmlspecialchars($row['ruta'] ?: 'SIN RUTA') ?></td>
                    <td class="text-right"><?= number_format($row['litros_totales'], 2) ?> L</td>
                    <td class="text-right">$<?= number_format($row['importe_total'], 2) ?></td>
                    <td>
                        <?php if ($row['unidades_distintas'] > 1): ?>
                            <span class="alert-text">⚠️ Cambio de unidad detectado</span> 
                            (<?= htmlspecialchars($row['lista_unidades']) ?>)
                        <?php else: ?>
                            Unidad: <?= htmlspecialchars($row['lista_unidades']) ?>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
        <tfoot>
            <tr class="totals-row">
                <td class="text-right">GRAN TOTAL</td>
                <td class="text-right"><?= number_format($gran_total_litros, 2) ?> L</td>
                <td class="text-right">$<?= number_format($gran_total_importe, 2) ?></td>
                <td></td>
            </tr>
        </tfoot>
    </table>

    <script>
        // Opcional: auto-abrir el diálogo de impresión al cargar la página
        window.onload = function() {
            window.print();
        };
    </script>
</body>
</html>