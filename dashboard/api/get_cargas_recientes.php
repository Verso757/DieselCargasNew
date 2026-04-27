<?php
// dashboard/api/get_cargas_recientes.php
require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/../../segmentos_helper.php';

header('Content-Type: application/json');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');

verificarAutenticacion();

$limite = isset($_GET['limite']) ? intval($_GET['limite']) : 10;
if ($limite < 1) $limite = 10;
if ($limite > 100) $limite = 100;
$incluirAlertas = isset($_GET['alertas']) && $_GET['alertas'] === 'true';

$tipoUnidad = isset($_GET['tipo_unidad']) ? $_GET['tipo_unidad'] : 'venta';
$tiposValidos = ['venta','utilitaria','todas'];
if (!in_array($tipoUnidad, $tiposValidos, true)) {
    $tipoUnidad = 'venta';
}
$tipoClause = $tipoUnidad !== 'todas' ? " AND u.tipo_unidad = :tipo_unidad" : '';
$tipoParams = $tipoUnidad !== 'todas' ? ['tipo_unidad' => $tipoUnidad] : [];

$cedis = isset($_GET['cedis']) ? (int)$_GET['cedis'] : 0;
if (!in_array($cedis, [0, 1, 2, 3], true)) {
    $cedis = 0;
}
$conn = getConnection();
$rutaExpr = getRutaHistoricaExpr($conn, 'c', 'u');
$unidadIdExpr = segmentosColumnExists($conn, 'cargas_combustible', 'unidad_id_calculo')
    ? 'COALESCE(c.unidad_id_calculo, c.unidad_id)'
    : 'c.unidad_id';

$cedisClause = '';
$cedisParams = [];
if ($cedis !== 0) {
    $fechaExpr = "COALESCE(c.fecha_captura_dispositivo, c.fecha_carga)";
    $cedisOverrideExpr = segmentosColumnExists($conn, 'cargas_combustible', 'cedis_override') ? 'c.cedis_override' : '';
    $cedisWhere = buildCedisHistoricoWhere($conn, $cedis, $unidadIdExpr, $fechaExpr, $rutaExpr, $cedisOverrideExpr);
    if ($cedisWhere['sql'] !== '') {
        $cedisClause = ' AND ' . $cedisWhere['sql'];
        $cedisParams = $cedisWhere['params'];
    }
}

try {
    if ($incluirAlertas) {
        // Cargas con alertas (rendimiento bajo, litros excesivos, etc.)
        $stmt = $conn->prepare("
            SELECT 
                c.id,
                c.fecha_carga,
                COALESCE(c.fecha_captura_dispositivo, c.fecha_carga) AS fecha_operativa,
                c.carga_offline,
                c.fecha_sincronizacion,
                c.fecha_captura_dispositivo,
                c.numero_unidad_real,
                u.numero_unidad,
                {$rutaExpr} AS ruta,
                c.litros_cargados,
                c.rendimiento,
                c.total_pagado,
                c.gasolinera,
                c.estado,
                CASE
                    WHEN c.rendimiento < 2.5 AND c.rendimiento IS NOT NULL THEN 'Rendimiento bajo'
                    WHEN c.litros_cargados > 600 THEN 'Litros excesivos'
                    WHEN c.total_pagado > 15000 THEN 'Costo elevado'
                    ELSE 'Normal'
                END as tipo_alerta
            FROM cargas_combustible c
            JOIN unidades u ON c.unidad_id = u.id
                        WHERE COALESCE(c.fecha_captura_dispositivo, c.fecha_carga) >= DATE_SUB(NOW(), INTERVAL 7 DAY)
              AND (
                  (c.rendimiento < 2.5 AND c.rendimiento IS NOT NULL) OR
                  c.litros_cargados > 600 OR
                  c.total_pagado > 15000
              )
              {$tipoClause}
              {$cedisClause}
                        ORDER BY COALESCE(c.fecha_captura_dispositivo, c.fecha_carga) DESC, c.id DESC
            LIMIT {$limite}
        ");
    } else {
        // Cargas recientes normales
        $stmt = $conn->prepare("
            SELECT 
                c.id,
                c.fecha_carga,
                COALESCE(c.fecha_captura_dispositivo, c.fecha_carga) AS fecha_operativa,
                c.carga_offline,
                c.fecha_sincronizacion,
                c.fecha_captura_dispositivo,
                c.numero_unidad_real,
                u.numero_unidad,
                {$rutaExpr} AS ruta,
                u.vendedor,
                c.litros_cargados,
                c.total_pagado,
                c.rendimiento,
                c.gasolinera,
                c.estado
            FROM cargas_combustible c
            JOIN unidades u ON c.unidad_id = u.id
            WHERE 1=1
              {$tipoClause}
                            {$cedisClause}
            ORDER BY COALESCE(c.fecha_captura_dispositivo, c.fecha_carga) DESC, c.id DESC
            LIMIT {$limite}
        ");
    }
    // Ejecutar
        $stmt->execute(array_merge($tipoParams, $cedisParams));
    $cargas = $stmt->fetchAll();

    jsonResponse([
        'success' => true,
        'cargas' => $cargas
    ]);

} catch (PDOException $e) {
    error_log("Error en get_cargas_recientes: " . $e->getMessage());
    error_log("SQL State: " . $e->getCode());
    error_log("Stack trace: " . $e->getTraceAsString());
    jsonResponse(['success' => false, 'message' => 'Error al obtener cargas', 'debug' => $e->getMessage()], 500);
}
?>
