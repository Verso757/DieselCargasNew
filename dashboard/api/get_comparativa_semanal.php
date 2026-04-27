<?php
require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/../../segmentos_helper.php';

header('Content-Type: application/json');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');

verificarAutenticacion();

try {
    $conn = getConnection();
    $fechaExpr = "COALESCE(c.fecha_captura_dispositivo, c.fecha_carga)";
    $rutaExpr = getRutaHistoricaExpr($conn, 'c', 'u');
    $unidadIdExpr = segmentosColumnExists($conn, 'cargas_combustible', 'unidad_id_calculo')
        ? 'COALESCE(c.unidad_id_calculo, c.unidad_id)'
        : 'c.unidad_id';
    $tipoUnidad = $_GET['tipo_unidad'] ?? 'venta';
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
    $cedisClause = '';
    $cedisParams = [];
    if ($cedis !== 0) {
        $cedisOverrideExpr = segmentosColumnExists($conn, 'cargas_combustible', 'cedis_override') ? 'c.cedis_override' : '';
        $cedisWhere = buildCedisHistoricoWhere($conn, $cedis, $unidadIdExpr, $fechaExpr, $rutaExpr, $cedisOverrideExpr);
        if ($cedisWhere['sql'] !== '') {
            $cedisClause = ' AND ' . $cedisWhere['sql'];
            $cedisParams = $cedisWhere['params'];
        }
    }

    // Esta semana (últimos 7 días)
    $stmt = $conn->prepare("
        SELECT 
            COALESCE(SUM(litros_cargados), 0) as litros,
            COALESCE(SUM(total_pagado), 0) as costo,
            COALESCE(AVG(rendimiento), 0) as rendimiento,
            COUNT(*) as cargas
        FROM cargas_combustible c
        JOIN unidades u ON c.unidad_id = u.id
        WHERE {$fechaExpr} >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)
          AND c.estado != 'rechazado'
          {$tipoClause}
            {$cedisClause}
    ");
        $stmt->execute(array_merge($tipoParams, $cedisParams));
    $estaSemana = $stmt->fetch();

    // Semana pasada (7-14 días atrás)
    $stmt = $conn->prepare("
        SELECT 
            COALESCE(SUM(litros_cargados), 0) as litros,
            COALESCE(SUM(total_pagado), 0) as costo,
            COALESCE(AVG(rendimiento), 0) as rendimiento,
            COUNT(*) as cargas
        FROM cargas_combustible c
        JOIN unidades u ON c.unidad_id = u.id
        WHERE {$fechaExpr} >= DATE_SUB(CURDATE(), INTERVAL 14 DAY)
          AND {$fechaExpr} < DATE_SUB(CURDATE(), INTERVAL 7 DAY)
          AND c.estado != 'rechazado'
          {$tipoClause}
            {$cedisClause}
    ");
        $stmt->execute(array_merge($tipoParams, $cedisParams));
    $semanaPasada = $stmt->fetch();

    // Calcular diferencias
    $diffLitros = $semanaPasada['litros'] > 0 ? (($estaSemana['litros'] - $semanaPasada['litros']) / $semanaPasada['litros']) * 100 : 0;
    $diffCosto = $semanaPasada['costo'] > 0 ? (($estaSemana['costo'] - $semanaPasada['costo']) / $semanaPasada['costo']) * 100 : 0;
    $diffRendimiento = $semanaPasada['rendimiento'] > 0 ? (($estaSemana['rendimiento'] - $semanaPasada['rendimiento']) / $semanaPasada['rendimiento']) * 100 : 0;
    $diffCargas = $estaSemana['cargas'] - $semanaPasada['cargas'];

    jsonResponse([
        'success' => true,
        'esta_semana' => $estaSemana,
        'semana_pasada' => $semanaPasada,
        'diferencias' => [
            'litros' => round($diffLitros, 1),
            'costo' => round($diffCosto, 1),
            'rendimiento' => round($diffRendimiento, 1),
            'cargas' => $diffCargas
        ]
    ]);

} catch (PDOException $e) {
    error_log("Error en get_comparativa_semanal: " . $e->getMessage());
    jsonResponse(['success' => false, 'message' => 'Error al obtener comparativa'], 500);
}
?>
