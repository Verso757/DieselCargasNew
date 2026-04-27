<?php
// dashboard/api/get_kpis.php
require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/../../segmentos_helper.php';

header('Content-Type: application/json');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');

verificarAutenticacion();

$conn = getConnection();
ensureUnidadOperativaSchema($conn);
$rutaExpr = getRutaHistoricaExpr($conn, 'c', 'u');

// Determinar tipo de filtro
$filtroMes = isset($_GET['mes']) ? $_GET['mes'] : null;
$dias = isset($_GET['dias']) ? intval($_GET['dias']) : 30;
$desde = isset($_GET['desde']) ? $_GET['desde'] : null;
$hasta = isset($_GET['hasta']) ? $_GET['hasta'] : null;

$whereClause = '';
$whereClauseAlias = '';
$params = [];

$tipoUnidad = isset($_GET['tipo_unidad']) ? $_GET['tipo_unidad'] : 'venta';
$tiposValidos = ['venta','utilitaria','todas'];
if (!in_array($tipoUnidad, $tiposValidos, true)) {
    $tipoUnidad = 'venta';
}

$cedis = isset($_GET['cedis']) ? (int)$_GET['cedis'] : 0;
if (!in_array($cedis, [0, 1, 2, 3], true)) {
    $cedis = 0;
}

$needUnidadJoin = ($tipoUnidad !== 'todas') || ($cedis !== 0);
$tipoJoin = $needUnidadJoin ? "JOIN unidades u ON cargas_combustible.unidad_id = u.id" : '';
$tipoJoinAlias = $needUnidadJoin ? "JOIN unidades u ON c.unidad_id = u.id" : '';
$tipoClause = ($tipoUnidad !== 'todas') ? " AND u.tipo_unidad = :tipo_unidad" : '';
$tipoClauseAlias = ($tipoUnidad !== 'todas') ? " AND u.tipo_unidad = :tipo_unidad" : '';
$tipoParams = ($tipoUnidad !== 'todas') ? ['tipo_unidad' => $tipoUnidad] : [];

// Fecha operativa: fecha real de captura del dispositivo cuando exista; fallback a fecha_carga
$fechaExpr = 'COALESCE(fecha_captura_dispositivo, fecha_carga)';
$fechaExprAlias = 'COALESCE(c.fecha_captura_dispositivo, c.fecha_carga)';

$cedisClause = ($cedis !== 0)
        ? " AND EXISTS (
                        SELECT 1
                        FROM unidad_operativa_asignaciones uoh
                        WHERE uoh.unidad_id = cargas_combustible.unidad_id
                            AND uoh.fecha_inicio <= {$fechaExpr}
                            AND (uoh.fecha_fin IS NULL OR uoh.fecha_fin > {$fechaExpr})
                            AND uoh.cedis = :cedis
            )"
        : '';
$cedisClauseAlias = ($cedis !== 0)
        ? " AND EXISTS (
                        SELECT 1
                        FROM unidad_operativa_asignaciones uoh
                        WHERE uoh.unidad_id = c.unidad_id
                            AND uoh.fecha_inicio <= {$fechaExprAlias}
                            AND (uoh.fecha_fin IS NULL OR uoh.fecha_fin > {$fechaExprAlias})
                            AND uoh.cedis = :cedis
            )"
        : '';
$cedisParams = ($cedis !== 0) ? ['cedis' => $cedis] : [];

try {
    if ($filtroMes) {
        // Filtro por mes específico (formato: YYYY-MM)
        $fechaInicio = $filtroMes . '-01';
        $fechaFin = date('Y-m-t', strtotime($fechaInicio)); // Último día del mes
        
        // Total litros y costo del mes
        $stmt = $conn->prepare("
            SELECT 
                COALESCE(SUM(litros_cargados), 0) as total_litros,
                COALESCE(SUM(total_pagado), 0) as total_costo,
                COALESCE(AVG(rendimiento), 0) as rendimiento_promedio,
                COUNT(*) as total_cargas
            FROM cargas_combustible
            {$tipoJoin}
                        WHERE {$fechaExpr} >= :fecha_inicio
                            AND {$fechaExpr} <= :fecha_fin
              AND estado != 'rechazado'
              {$tipoClause}
              {$cedisClause}
        ");
        $stmt->execute(array_merge(['fecha_inicio' => $fechaInicio, 'fecha_fin' => $fechaFin], $tipoParams, $cedisParams));
        $kpis = $stmt->fetch();
        
        // Tendencias (comparar con mes anterior)
        $mesAnterior = date('Y-m', strtotime($filtroMes . '-01 -1 month'));
        $fechaInicioAnt = $mesAnterior . '-01';
        $fechaFinAnt = date('Y-m-t', strtotime($fechaInicioAnt));
        
        $stmt = $conn->prepare("
            SELECT 
                COALESCE(SUM(litros_cargados), 0) as total_litros_anterior,
                COALESCE(SUM(total_pagado), 0) as total_costo_anterior,
                COALESCE(AVG(rendimiento), 0) as rendimiento_anterior,
                COUNT(*) as total_cargas_anterior
            FROM cargas_combustible
            {$tipoJoin}
                        WHERE {$fechaExpr} >= :fecha_inicio
                            AND {$fechaExpr} <= :fecha_fin
              AND estado != 'rechazado'
              {$tipoClause}
              {$cedisClause}
        ");
        $stmt->execute(array_merge(['fecha_inicio' => $fechaInicioAnt, 'fecha_fin' => $fechaFinAnt], $tipoParams, $cedisParams));
        $anterior = $stmt->fetch();

        $whereClause = "{$fechaExpr} BETWEEN :fecha_inicio AND :fecha_fin";
        $whereClauseAlias = "{$fechaExprAlias} BETWEEN :fecha_inicio AND :fecha_fin";
        $params = ['fecha_inicio' => $fechaInicio, 'fecha_fin' => $fechaFin];
        
    } else if ($desde && $hasta) {
        // Filtro por rango de fechas exacto
        $fechaInicio = $desde;
        $fechaFin = $hasta . ' 23:59:59';

        $stmt = $conn->prepare("\n            SELECT \n                COALESCE(SUM(litros_cargados), 0) as total_litros,\n                COALESCE(SUM(total_pagado), 0) as total_costo,\n                COALESCE(AVG(rendimiento), 0) as rendimiento_promedio,\n                COUNT(*) as total_cargas\n            FROM cargas_combustible\n            {$tipoJoin}\n            WHERE {$fechaExpr} BETWEEN :fecha_inicio AND :fecha_fin\n              AND estado != 'rechazado'\n              {$tipoClause}\n              {$cedisClause}\n        ");
        $stmt->execute(array_merge(['fecha_inicio' => $fechaInicio, 'fecha_fin' => $fechaFin], $tipoParams, $cedisParams));
        $kpis = $stmt->fetch();

        // Periodo anterior del mismo tamaño (opcional)
        $periodoDias = max(1, (int) round((strtotime($fechaFin) - strtotime($fechaInicio)) / 86400) + 1);
        $antFin = date('Y-m-d', strtotime("$fechaInicio -1 day"));
        $antInicio = date('Y-m-d', strtotime("$antFin -" . ($periodoDias - 1) . " day"));

        $stmt = $conn->prepare("\n            SELECT \n                COALESCE(SUM(litros_cargados), 0) as total_litros_anterior,\n                COALESCE(SUM(total_pagado), 0) as total_costo_anterior,\n                COALESCE(AVG(rendimiento), 0) as rendimiento_anterior,\n                COUNT(*) as total_cargas_anterior\n            FROM cargas_combustible\n            {$tipoJoin}\n            WHERE {$fechaExpr} BETWEEN :fecha_inicio AND :fecha_fin\n              AND estado != 'rechazado'\n              {$tipoClause}\n              {$cedisClause}\n        ");
        $stmt->execute(array_merge(['fecha_inicio' => $antInicio, 'fecha_fin' => $antFin], $tipoParams, $cedisParams));
        $anterior = $stmt->fetch();

        $whereClause = "{$fechaExpr} BETWEEN :fecha_inicio AND :fecha_fin";
        $whereClauseAlias = "{$fechaExprAlias} BETWEEN :fecha_inicio AND :fecha_fin";
        $params = ['fecha_inicio' => $fechaInicio, 'fecha_fin' => $fechaFin];

    } else {
        if ($dias <= 1) {
            // Totales del día actual
            $stmt = $conn->prepare("
                SELECT 
                    COALESCE(SUM(litros_cargados), 0) as total_litros,
                    COALESCE(SUM(total_pagado), 0) as total_costo,
                    COALESCE(AVG(rendimiento), 0) as rendimiento_promedio,
                    COUNT(*) as total_cargas
                FROM cargas_combustible
                {$tipoJoin}
                                WHERE DATE({$fechaExpr}) = CURDATE()
                  AND estado != 'rechazado'
                  {$tipoClause}
                        {$cedisClause}
            ");
                    $stmt->execute(array_merge($tipoParams, $cedisParams));
            $kpis = $stmt->fetch();

            // Comparar con día anterior
            $stmt = $conn->prepare("
                SELECT 
                    COALESCE(SUM(litros_cargados), 0) as total_litros_anterior,
                    COALESCE(SUM(total_pagado), 0) as total_costo_anterior,
                    COALESCE(AVG(rendimiento), 0) as rendimiento_anterior,
                    COUNT(*) as total_cargas_anterior
                FROM cargas_combustible
                {$tipoJoin}
                                WHERE DATE({$fechaExpr}) = DATE_SUB(CURDATE(), INTERVAL 1 DAY)
                  AND estado != 'rechazado'
                  {$tipoClause}
                        {$cedisClause}
            ");
                    $stmt->execute(array_merge($tipoParams, $cedisParams));
            $anterior = $stmt->fetch();

            $whereClause = "DATE({$fechaExpr}) = CURDATE()";
            $whereClauseAlias = "DATE({$fechaExprAlias}) = CURDATE()";
            $params = [];
        } else {
            // Filtro por rango de días
            $stmt = $conn->prepare("
                SELECT 
                    COALESCE(SUM(litros_cargados), 0) as total_litros,
                    COALESCE(SUM(total_pagado), 0) as total_costo,
                    COALESCE(AVG(rendimiento), 0) as rendimiento_promedio,
                    COUNT(*) as total_cargas
                FROM cargas_combustible
                {$tipoJoin}
                                WHERE {$fechaExpr} >= DATE_SUB(NOW(), INTERVAL :dias DAY)
                  AND estado != 'rechazado'
                  {$tipoClause}
                        {$cedisClause}
            ");
                    $stmt->execute(array_merge(['dias' => $dias], $tipoParams, $cedisParams));
            $kpis = $stmt->fetch();

            // Tendencias (comparar con periodo anterior)
            $stmt = $conn->prepare("
                SELECT 
                    COALESCE(SUM(litros_cargados), 0) as total_litros_anterior,
                    COALESCE(SUM(total_pagado), 0) as total_costo_anterior,
                    COALESCE(AVG(rendimiento), 0) as rendimiento_anterior,
                    COUNT(*) as total_cargas_anterior
                FROM cargas_combustible
                {$tipoJoin}
                                WHERE {$fechaExpr} >= DATE_SUB(NOW(), INTERVAL :dias2 DAY)
                                    AND {$fechaExpr} < DATE_SUB(NOW(), INTERVAL :dias DAY)
                  AND estado != 'rechazado'
                  {$tipoClause}
                        {$cedisClause}
            ");
                    $stmt->execute(array_merge(['dias' => $dias, 'dias2' => $dias * 2], $tipoParams, $cedisParams));
            $anterior = $stmt->fetch();

            $whereClause = "{$fechaExpr} >= DATE_SUB(NOW(), INTERVAL :dias DAY)";
            $whereClauseAlias = "{$fechaExprAlias} >= DATE_SUB(NOW(), INTERVAL :dias DAY)";
            $params = ['dias' => $dias];
        }
    }

    if ($tipoClause) {
        $whereClause .= $tipoClause;
        $whereClauseAlias .= $tipoClauseAlias;
        $params = array_merge($params, $tipoParams);
    }

    if ($cedisClause) {
        $whereClause .= $cedisClause;
        $whereClauseAlias .= $cedisClauseAlias;
        $params = array_merge($params, $cedisParams);
    }

    // Calcular tendencias
    $tendencias = [
        'litros' => calcularTendencia($kpis['total_litros'], $anterior['total_litros_anterior']),
        'costo' => calcularTendencia($kpis['total_costo'], $anterior['total_costo_anterior']),
        'rendimiento' => calcularTendencia($kpis['rendimiento_promedio'], $anterior['rendimiento_anterior']),
        'cargas' => calcularTendencia($kpis['total_cargas'], $anterior['total_cargas_anterior'])
    ];

    // Datos para gráficas (por día)
    $sql = "
        SELECT 
            DATE({$fechaExpr}) as fecha,
            SUM(litros_cargados) as litros,
            SUM(total_pagado) as costo
                FROM cargas_combustible
                {$tipoJoin}
        WHERE $whereClause
          AND estado != 'rechazado'
        GROUP BY DATE({$fechaExpr})
        ORDER BY fecha ASC
    ";
    $stmt = $conn->prepare($sql);
    $stmt->execute($params);
    $graficas = $stmt->fetchAll();

    // Datos para sparklines (últimos 7 días completos)
    $sql = "
        SELECT 
            DATE({$fechaExpr}) as fecha,
            COALESCE(SUM(litros_cargados), 0) as litros,
            COALESCE(SUM(total_pagado), 0) as costo,
            COALESCE(AVG(rendimiento), 0) as rendimiento,
            COUNT(*) as cargas
                FROM cargas_combustible
                {$tipoJoin}
        WHERE {$fechaExpr} >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)
          AND {$fechaExpr} < CURDATE()
          AND estado != 'rechazado'
                    {$tipoClause}
                                        {$cedisClause}
        GROUP BY DATE({$fechaExpr})
        ORDER BY fecha ASC
    ";
    $stmt = $conn->prepare($sql);
        $stmt->execute(array_merge($tipoParams, $cedisParams));
    $sparklineData = $stmt->fetchAll();

    // Top rendimientos
    $sql = "
        SELECT 
            u.numero_unidad,
            MAX({$rutaExpr}) AS ruta,
            AVG(c.rendimiento) as rendimiento_promedio,
            COUNT(c.id) as total_cargas
        FROM cargas_combustible c
        JOIN unidades u ON c.unidad_id = u.id
                WHERE $whereClauseAlias
          AND c.rendimiento IS NOT NULL
          AND c.estado != 'rechazado'
        GROUP BY u.id
        HAVING COUNT(c.id) >= 3
        ORDER BY rendimiento_promedio DESC
        LIMIT 5
    ";
    $stmt = $conn->prepare($sql);
    $stmt->execute($params);
    $topRendimientos = $stmt->fetchAll();

    // Unidades más activas
    $sql = "
        SELECT 
            u.numero_unidad,
            MAX({$rutaExpr}) AS ruta,
            COUNT(c.id) as total_cargas,
            SUM(c.litros_cargados) as total_litros
        FROM cargas_combustible c
        JOIN unidades u ON c.unidad_id = u.id
                WHERE $whereClauseAlias
          AND c.estado != 'rechazado'
        GROUP BY u.id
        ORDER BY total_cargas DESC
        LIMIT 5
    ";
    $stmt = $conn->prepare($sql);
    $stmt->execute($params);
    $topUnidades = $stmt->fetchAll();

    // Gasolineras frecuentes
    $sql = "
        SELECT 
            gasolinera,
            COUNT(*) as total_cargas,
            SUM(litros_cargados) as total_litros
                FROM cargas_combustible
                {$tipoJoin}
        WHERE $whereClause
          AND gasolinera IS NOT NULL
          AND gasolinera != ''
          AND estado != 'rechazado'
        GROUP BY gasolinera
        ORDER BY total_cargas DESC
        LIMIT 5
    ";
    $stmt = $conn->prepare($sql);
    $stmt->execute($params);
    $topGasolineras = $stmt->fetchAll();

        // Cobertura de unidades según tipo
        if ($tipoUnidad === 'todas') {
            if ($cedis !== 0) {
                $stmt = $conn->prepare("SELECT COUNT(*) FROM unidades WHERE activo = 1 AND cedis = :cedis");
                $stmt->execute(['cedis' => $cedis]);
                $totalUnidadesVenta = (int) $stmt->fetchColumn();
            } else {
                $stmt = $conn->query("SELECT COUNT(*) FROM unidades WHERE activo = 1");
                $totalUnidadesVenta = (int) $stmt->fetchColumn();
            }
        } else {
            $sqlCount = "SELECT COUNT(*) FROM unidades WHERE tipo_unidad = :tipo AND activo = 1";
            if ($cedis !== 0) {
                $sqlCount .= " AND cedis = :cedis";
            }
            $stmt = $conn->prepare($sqlCount);
            $bind = ['tipo' => $tipoUnidad];
            if ($cedis !== 0) $bind['cedis'] = $cedis;
            $stmt->execute($bind);
            $totalUnidadesVenta = (int) $stmt->fetchColumn();
        }

        $sqlUnidades = "
            SELECT COUNT(DISTINCT c.unidad_id)
            FROM cargas_combustible c
            {$tipoJoinAlias}
            WHERE $whereClauseAlias
                AND c.estado != 'rechazado'
        ";
        $stmt = $conn->prepare($sqlUnidades);
        $stmt->execute($params);
        $unidadesConCarga = (int) $stmt->fetchColumn();

        $kpis['total_unidades_venta'] = $totalUnidadesVenta;
        $kpis['unidades_con_carga'] = $unidadesConCarga;
        $kpis['unidades_sin_carga'] = max($totalUnidadesVenta - $unidadesConCarga, 0);

    jsonResponse([
        'success' => true,
        'kpis' => $kpis,
        'tendencias' => $tendencias,
        'graficas' => $graficas,
        'sparklines' => $sparklineData,
        'topRendimientos' => $topRendimientos,
        'topUnidades' => $topUnidades,
        'topGasolineras' => $topGasolineras
    ]);

} catch (PDOException $e) {
    error_log("Error en get_kpis: " . $e->getMessage());
    jsonResponse(['success' => false, 'message' => 'Error al obtener KPIs'], 500);
}

function calcularTendencia($actual, $anterior) {
    if ($anterior == 0) return 0;
    return round((($actual - $anterior) / $anterior) * 100, 1);
}
?>
