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
    $rutaExpr = getRutaHistoricaExpr($conn, 'c', 'u');
    $fechaExpr = "COALESCE(fecha_captura_dispositivo, fecha_carga)";
    // Filtros (compatibles con get_kpis.php)
    $mes = isset($_GET['mes']) ? trim((string)$_GET['mes']) : null; // YYYY-MM
    $desde = isset($_GET['desde']) ? trim((string)$_GET['desde']) : null; // YYYY-MM-DD
    $hasta = isset($_GET['hasta']) ? trim((string)$_GET['hasta']) : null; // YYYY-MM-DD

    $whereFechas = "{$fechaExpr} >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)";
    $fechaParams = [];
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
    $cedisClause = $cedis !== 0 ? " AND u.cedis = :cedis" : '';
    $cedisParams = $cedis !== 0 ? ['cedis' => $cedis] : [];

    // Top 3 rutas con mejor rendimiento
    $stmt = $conn->prepare("
        SELECT 
            {$rutaExpr} AS ruta,
            AVG(c.rendimiento) as rendimiento_promedio,
            COUNT(c.id) as total_cargas,
            SUM(c.litros_cargados) as total_litros
        FROM cargas_combustible c
        JOIN unidades u ON c.unidad_id = u.id
        WHERE {$whereFechas}
          AND c.rendimiento IS NOT NULL
          AND c.rendimiento > 0
          AND c.estado != 'rechazado'
          {$tipoClause}
                    {$cedisClause}
        GROUP BY {$rutaExpr}
        HAVING COUNT(c.id) >= 3
        ORDER BY rendimiento_promedio DESC
        LIMIT 3
    ");
        $stmt->execute(array_merge($fechaParams, $tipoParams, $cedisParams));
    $topRutas = $stmt->fetchAll();

    // Bottom 2 rutas con peor rendimiento
    $stmt = $conn->prepare("
        SELECT 
            {$rutaExpr} AS ruta,
            AVG(c.rendimiento) as rendimiento_promedio,
            COUNT(c.id) as total_cargas,
            SUM(c.litros_cargados) as total_litros
        FROM cargas_combustible c
        JOIN unidades u ON c.unidad_id = u.id
        WHERE {$whereFechas}
          AND c.rendimiento IS NOT NULL
          AND c.rendimiento > 0
          AND c.estado != 'rechazado'
          {$tipoClause}
                    {$cedisClause}
        GROUP BY {$rutaExpr}
        HAVING COUNT(c.id) >= 3
        ORDER BY rendimiento_promedio ASC
        LIMIT 2
    ");
        $stmt->execute(array_merge($fechaParams, $tipoParams, $cedisParams));
    $flopRutas = $stmt->fetchAll();

    jsonResponse([
        'success' => true,
        'top_rutas' => $topRutas,
        'flop_rutas' => $flopRutas
    ]);

} catch (PDOException $e) {
    error_log("Error en get_ranking_rutas: " . $e->getMessage());
    jsonResponse(['success' => false, 'message' => 'Error al obtener ranking'], 500);
}
?>
