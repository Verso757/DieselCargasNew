<?php
// scripts/query_estado_diario_diff.php
// Ejecuta consultas para comparar estado diario (control y objetivo) por fecha.

require_once __DIR__ . '/../config.php';

$argvDates = array_slice($argv, 1);
$fecha_control = $argvDates[0] ?? '2026-04-23';
$fecha_target = $argvDates[1] ?? '2026-04-25';
$dates = [$fecha_control, $fecha_target];
$cedis = 1; // Mochis

try {
    $conn = getConnection();
} catch (Throwable $e) {
    echo json_encode(['error' => 'No se pudo conectar a la BD: ' . $e->getMessage()], JSON_UNESCAPED_UNICODE);
    exit(1);
}

function execQuery(PDO $conn, string $sql, array $params = []): array {
    $stmt = $conn->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

$ctebase = <<<'SQL'
WITH raw_cargas AS (
  SELECT
    c.id,
    c.unidad_id,
    u.numero_unidad,
    u.tipo_unidad,
    c.litros_cargados,
    c.precio_litro,
    c.total_pagado,
    c.estado,
    c.observaciones,
    COALESCE(c.fecha_captura_dispositivo, c.fecha_carga) AS fecha_operativa,
    COALESCE(NULLIF(c.ruta_capturada, ''), (
      SELECT uoh.ruta
      FROM unidad_operativa_asignaciones uoh
      WHERE uoh.unidad_id = c.unidad_id
        AND uoh.fecha_inicio <= COALESCE(c.fecha_captura_dispositivo, c.fecha_carga)
      ORDER BY uoh.fecha_inicio DESC, uoh.id DESC
      LIMIT 1
    ), u.ruta) AS ruta_hist,
    COALESCE((
      SELECT uoh.cedis
      FROM unidad_operativa_asignaciones uoh
      WHERE uoh.unidad_id = c.unidad_id
        AND uoh.fecha_inicio <= COALESCE(c.fecha_captura_dispositivo, c.fecha_carga)
      ORDER BY uoh.fecha_inicio DESC, uoh.id DESC
      LIMIT 1
    ), u.cedis, 1) AS cedis_hist,
    c.cedis_override,
    c.unidad_id_calculo,
    c.segmento_id,
    c.es_punto_base,
    c.motivo_base,
    (SELECT COUNT(*) FROM alertas a WHERE a.carga_id = c.id) AS total_alertas
  FROM cargas_combustible c
  JOIN unidades u ON u.id = c.unidad_id
  WHERE (c.estado IS NULL OR c.estado != 'rechazado')
)
SQL;

$result = [];

foreach ($dates as $d) {
    // 1) Filas crudas
    $sql_raw = $ctebase . "\nSELECT * FROM raw_cargas WHERE DATE(fecha_operativa) = :date ORDER BY id";
    $raw = execQuery($conn, $sql_raw, ['date' => $d]);

    // 2) Consolidado (filtro CEDIS = $cedis)
    $sql_cons = $ctebase . "\nSELECT DATE(fecha_operativa) AS fecha, ROUND(SUM(litros_cargados),2) AS litros_total, COUNT(*) AS total_cargas, ROUND(SUM(total_pagado),2) AS costo_total FROM raw_cargas WHERE DATE(fecha_operativa) = :date AND ((cedis_override IS NOT NULL AND cedis_override = :cedis_a) OR (cedis_override IS NULL AND cedis_hist = :cedis_b))";
    $cons = execQuery($conn, $sql_cons, ['date' => $d, 'cedis_a' => $cedis, 'cedis_b' => $cedis]);

    // 3) Por ruta (excluye utilitarias)
    $sql_route = $ctebase . "\nSELECT COALESCE(NULLIF(ruta_hist,''),'SIN_RUTA') AS ruta, ROUND(SUM(litros_cargados),2) AS litros, COUNT(*) AS cargas, ROUND(SUM(total_pagado),2) AS costo FROM raw_cargas WHERE DATE(fecha_operativa) = :date AND ruta_hist IS NOT NULL AND ruta_hist <> '' AND tipo_unidad <> 'utilitaria' AND ((cedis_override IS NOT NULL AND cedis_override = :cedis_c) OR (cedis_override IS NULL AND cedis_hist = :cedis_d)) GROUP BY ruta_hist ORDER BY litros DESC";
    $routes = execQuery($conn, $sql_route, ['date' => $d, 'cedis_c' => $cedis, 'cedis_d' => $cedis]);

    // 4) Totales por tipo_unidad
    $sql_tipo = $ctebase . "\nSELECT tipo_unidad, ROUND(SUM(litros_cargados),2) AS litros, COUNT(*) AS cargas FROM raw_cargas WHERE DATE(fecha_operativa) = :date AND ((cedis_override IS NOT NULL AND cedis_override = :cedis_e) OR (cedis_override IS NULL AND cedis_hist = :cedis_f)) GROUP BY tipo_unidad";
    $types = execQuery($conn, $sql_tipo, ['date' => $d, 'cedis_e' => $cedis, 'cedis_f' => $cedis]);

    // 5) Comprobación suma raw vs suma por ruta
    $sql_total_raw = $ctebase . "\nSELECT IFNULL(SUM(litros_cargados),0) AS total_raw FROM raw_cargas WHERE DATE(fecha_operativa) = :date AND ((cedis_override IS NOT NULL AND cedis_override = :cedis_g) OR (cedis_override IS NULL AND cedis_hist = :cedis_h))";
    $total_raw = execQuery($conn, $sql_total_raw, ['date' => $d, 'cedis_g' => $cedis, 'cedis_h' => $cedis]);

    $sql_total_by_route = $ctebase . "\nSELECT IFNULL(SUM(l),0) AS total_by_route FROM (SELECT SUM(litros_cargados) AS l FROM raw_cargas WHERE DATE(fecha_operativa) = :date AND ruta_hist IS NOT NULL AND ruta_hist <> '' AND tipo_unidad <> 'utilitaria' AND ((cedis_override IS NOT NULL AND cedis_override = :cedis_i) OR (cedis_override IS NULL AND cedis_hist = :cedis_j)) GROUP BY ruta_hist) t";
    $total_by_route = execQuery($conn, $sql_total_by_route, ['date' => $d, 'cedis_i' => $cedis, 'cedis_j' => $cedis]);

    $result[$d] = [
        'consolidado' => $cons[0] ?? null,
        'por_ruta' => $routes,
        'por_tipo_unidad' => $types,
        'totales' => [
            'total_raw' => isset($total_raw[0]['total_raw']) ? (float)$total_raw[0]['total_raw'] : 0.0,
            'total_by_route' => isset($total_by_route[0]['total_by_route']) ? (float)$total_by_route[0]['total_by_route'] : 0.0,
        ],
        // incluir filas crudas solo para la fecha objetivo (posible salida grande)
        'raw_rows' => $d === $fecha_target ? $raw : [],
    ];
}

echo json_encode(['success' => true, 'dates' => [$fecha_control, $fecha_target], 'cedis' => $cedis, 'result' => $result], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);


