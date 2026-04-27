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
    $hoy = date('Y-m-d');

    // Filtros (compatibles con get_kpis.php)
    $mes = isset($_GET['mes']) ? trim((string)$_GET['mes']) : null; // YYYY-MM
    $desde = isset($_GET['desde']) ? trim((string)$_GET['desde']) : null; // YYYY-MM-DD
    $hasta = isset($_GET['hasta']) ? trim((string)$_GET['hasta']) : null; // YYYY-MM-DD

    $whereFechas = "DATE({$fechaExpr}) = :hoy";
    $fechaParams = ['hoy' => $hoy];

    if ($mes) {
        $fechaInicio = $mes . '-01';
        $fechaFin = date('Y-m-t', strtotime($fechaInicio)) . ' 23:59:59';
        $whereFechas = "{$fechaExpr} BETWEEN :inicio AND :fin";
        $fechaParams = ['inicio' => $fechaInicio, 'fin' => $fechaFin];
    } elseif ($desde && $hasta) {
        $fechaInicio = $desde;
        $fechaFin = $hasta . ' 23:59:59';
        $whereFechas = "{$fechaExpr} BETWEEN :inicio AND :fin";
        $fechaParams = ['inicio' => $fechaInicio, 'fin' => $fechaFin];
    }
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

    // Total cargas (según filtro)
    $stmt = $conn->prepare("
        SELECT COUNT(*) as total
        FROM cargas_combustible c
        JOIN unidades u ON c.unidad_id = u.id
        WHERE {$whereFechas}
          AND c.estado != 'rechazado'
          {$tipoClause}
            {$cedisClause}
    ");
        $stmt->execute(array_merge($fechaParams, $tipoParams, $cedisParams));
    $cargasHoy = $stmt->fetch()['total'];

    // Cobertura de unidades (solo venta)
    if ($tipoUnidad === 'todas') {
        if ($cedis !== 0) {
            $stmt = $conn->prepare("SELECT COUNT(*) FROM unidades WHERE activo = 1 AND cedis = :cedis");
            $stmt->execute(['cedis' => $cedis]);
            $totalVenta = (int) $stmt->fetchColumn();
        } else {
            $stmt = $conn->query("SELECT COUNT(*) FROM unidades WHERE activo = 1");
            $totalVenta = (int) $stmt->fetchColumn();
        }
    } else {
        $sql = "SELECT COUNT(*) FROM unidades WHERE tipo_unidad = :tipo AND activo = 1";
        if ($cedis !== 0) {
            $sql .= " AND cedis = :cedis";
        }
        $stmt = $conn->prepare($sql);
        $bind = ['tipo' => $tipoUnidad];
        if ($cedis !== 0) $bind['cedis'] = $cedis;
        $stmt->execute($bind);
        $totalVenta = (int) $stmt->fetchColumn();
    }

    $stmt = $conn->prepare("
        SELECT COUNT(DISTINCT c.unidad_id)
        FROM cargas_combustible c
        JOIN unidades u ON c.unidad_id = u.id
        WHERE {$whereFechas}
          AND c.estado != 'rechazado'
          {$tipoClause}
            {$cedisClause}
    ");
        $stmt->execute(array_merge($fechaParams, $tipoParams, $cedisParams));
    $unidadesConCarga = (int) $stmt->fetchColumn();
    $cobertura = $totalVenta > 0 ? ($unidadesConCarga / $totalVenta) * 100 : 0;

    // Gasto promedio por litro
    $stmt = $conn->prepare("
        SELECT AVG(c.precio_litro) as promedio
        FROM cargas_combustible c
        JOIN unidades u ON c.unidad_id = u.id
        WHERE {$whereFechas}
          AND c.estado != 'rechazado'
          AND c.precio_litro > 0
          {$tipoClause}
            {$cedisClause}
    ");
        $stmt->execute(array_merge($fechaParams, $tipoParams, $cedisParams));
    $gastoPromedio = $stmt->fetch()['promedio'];

    // Unidades con rendimiento bajo (<3 km/L)
    $stmt = $conn->prepare("
        SELECT COUNT(DISTINCT c.unidad_id) as total
        FROM cargas_combustible c
        JOIN unidades u ON c.unidad_id = u.id
        WHERE {$whereFechas}
          AND c.rendimiento IS NOT NULL
          AND c.rendimiento < 3
          AND c.estado != 'rechazado'
          {$tipoClause}
            {$cedisClause}
    ");
        $stmt->execute(array_merge($fechaParams, $tipoParams, $cedisParams));
    $rendimientoBajo = $stmt->fetch()['total'];

    // Alertas críticas
        $fechaExprAlert = "COALESCE(c.fecha_captura_dispositivo, c.fecha_carga)";
        $stmt = $conn->prepare("
                SELECT COUNT(*) as total
                FROM alertas a
                JOIN cargas_combustible c ON a.carga_id = c.id
                JOIN unidades u ON c.unidad_id = u.id
                WHERE DATE({$fechaExprAlert}) >= DATE_SUB(CURDATE(), INTERVAL 2 DAY)
                    AND a.revisada = 0
                    AND a.severidad IN ('media', 'alta')
                    {$tipoClause}
                    {$cedisClause}
        ");
        $stmt->execute(array_merge($tipoParams, $cedisParams));
    $alertasPendientes = $stmt->fetch()['total'];

    jsonResponse([
        'success' => true,
        'cargas_hoy' => $cargasHoy,
        'cobertura' => round($cobertura, 1),
        'unidades_con_carga' => $unidadesConCarga,
        'total_unidades_venta' => $totalVenta,
        'gasto_promedio' => round($gastoPromedio ?? 0, 2),
        'rendimiento_bajo' => $rendimientoBajo,
        'alertas_pendientes' => $alertasPendientes
    ]);

} catch (PDOException $e) {
    error_log("Error en get_resumen_dia: " . $e->getMessage());
    jsonResponse(['success' => false, 'message' => 'Error al obtener resumen'], 500);
}
?>
