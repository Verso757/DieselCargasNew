<?php
require_once __DIR__ . '/../dashboard/api/estado_diario_common.php';
require_once __DIR__ . '/../config.php';
// simulate GET
$_GET = [
    'desde' => $argv[1] ?? date('Y-m-d'),
    'hasta' => $argv[2] ?? ($argv[1] ?? date('Y-m-d')),
    'cedis' => $argv[3] ?? 1,
    'vista' => $argv[4] ?? 'consolidado',
    'comparar_por' => 'auto',
    'tipo_operacion' => 'ambas',
    'severidad' => 'operativa',
];
// Avoid session warning
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
try {
    $conn = getConnection();
    $filtros = edGetFiltros($conn);
    $compararPor = edResolveCompararPor($filtros);
    $where = edBuildCargaWhere($conn, $filtros, 'c', 'u');
    $fechaExpr = $where['fecha_expr'];
    $rutaExpr = $where['ruta_expr'];

    $dimensionSql = "'total'";
    if ($compararPor === 'ruta') {
        $dimensionSql = $rutaExpr;
    } elseif ($compararPor === 'unidad') {
        $dimensionSql = "CONCAT(u.numero_unidad, ' · ', COALESCE({$rutaExpr}, 'SIN_RUTA'))";
    }

    $sql = "
        SELECT
            DATE({$fechaExpr}) AS fecha,
            {$rutaExpr} AS ruta,
            u.id AS unidad_id,
            u.numero_unidad,
            u.tipo_unidad,
            {$dimensionSql} AS dimension,
            COALESCE(SUM(c.litros_cargados), 0) AS litros,
            COALESCE(SUM(c.total_pagado), 0) AS costo,
            AVG(CASE WHEN c.precio_litro > 0 THEN c.precio_litro END) AS precio_promedio,
            COUNT(DISTINCT c.id) AS total_cargas,
            SUM(CASE WHEN COALESCE(c.es_punto_base, 0) = 1 THEN 1 ELSE 0 END) AS cargas_base,
            AVG(CASE WHEN c.rendimiento > 0 THEN c.rendimiento END) AS rendimiento_promedio,
            SUM(CASE WHEN COALESCE(c.es_punto_base, 0) = 1 THEN c.litros_cargados ELSE 0 END) AS litros_base,
            MAX(CASE WHEN COALESCE(c.es_punto_base, 0) = 1 THEN c.motivo_base ELSE NULL END) AS motivo_base,
            COALESCE(SUM(COALESCE(a.total_alertas, 0)), 0) AS total_alertas,
            MAX(COALESCE(a.flag_rendimiento_bajo, 0)) AS flag_rendimiento_bajo,
            MAX(CASE WHEN COALESCE(c.es_punto_base, 0) = 1 AND c.motivo_base IN ('cambio_unidad', 'regreso_unidad') THEN 1 ELSE 0 END) AS flag_cambio_unidad
        FROM cargas_combustible c
        INNER JOIN unidades u ON u.id = c.unidad_id
        LEFT JOIN (
            SELECT
                carga_id,
                COUNT(*) AS total_alertas,
                MAX(CASE WHEN tipo_alerta = 'rendimiento_bajo' THEN 1 ELSE 0 END) AS flag_rendimiento_bajo
            FROM alertas
            GROUP BY carga_id
        ) a ON a.carga_id = c.id
        WHERE {$where['where_sql']}
        GROUP BY DATE({$fechaExpr}), ruta, u.id, u.numero_unidad, u.tipo_unidad, dimension
        ORDER BY DATE({$fechaExpr}) ASC, dimension ASC, ruta ASC, u.numero_unidad ASC
    ";

    echo "FULL SQL:\n" . $sql . "\n";
    $stmt = $conn->prepare($sql);
    // Debug: print WHERE SQL and params
    echo "WHERE SQL:\n" . $where['where_sql'] . "\n";
    echo "PARAMS: " . json_encode($where['params']) . "\n";
    $stmt->execute($where['params']);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    echo "Total rows: " . count($rows) . "\n";
    $routesFound = [];
    $ids = [];
    foreach ($rows as $r) {
        $ids[] = $r['unidad_id'] ?? ($r['id'] ?? '(no-id)');
        $rt = trim((string)$r['ruta']);
        if ($rt !== '') {
            if (!isset($routesFound[$rt])) $routesFound[$rt] = 0;
            $routesFound[$rt]++;
        }
        if ((int)($r['unidad_id'] ?? 0) === 31) {
            echo "-- Detalle fila para unidad_id=31: ruta='" . ($r['ruta'] ?? '') . "' litros='" . ($r['litros'] ?? '') . "' tipo_unidad='" . ($r['tipo_unidad'] ?? '') . "'\n";
            var_export($r);
            echo "\n";
        }
    }
    echo "Row unidad_ids: " . implode(',', $ids) . "\n";
    echo "Rutas encontradas: " . implode(',', array_keys($routesFound)) . "\n";
    foreach ($routesFound as $rt => $count) {
        echo "  ruta {$rt}: {$count} filas\n";
    }
    if (!isset($routesFound['134'])) {
        echo "Ruta 134 NO está en el resultado SQL para consolidado.\n";
    } else {
        echo "Ruta 134 encontrada {$routesFound['134']} veces.\n";
    }
} catch (Throwable $e) {
    echo "Error: " . $e->getMessage() . "\n";
}
