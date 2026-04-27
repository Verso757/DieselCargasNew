<?php
header('Content-Type: application/json; charset=utf-8');
require_once '../../config.php';
require_once '../../verificar_sesion.php';
require_once '../../segmentos_helper.php';

function jsonResponse($data, $statusCode = 200) {
    http_response_code($statusCode);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    $rutaExpr = getRutaHistoricaExpr($conn, 'c', 'u');
    $fechaExpr = "COALESCE(fecha_captura_dispositivo, fecha_carga)";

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

    // Top 3 rutas con mejor rendimiento (últimos 30 días)
    $stmt = $conn->prepare("
        SELECT 
            {$rutaExpr} AS ruta,
            AVG(c.rendimiento) as rendimiento_promedio,
            COUNT(c.id) as total_cargas,
            SUM(c.litros_cargados) as total_litros
        FROM cargas_combustible c
        JOIN unidades u ON c.unidad_id = u.id
        WHERE {$fechaExpr} >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
          AND c.rendimiento IS NOT NULL
          AND c.rendimiento > 0
          AND c.estado != 'rechazado'
                    {$tipoClause}
                    {$cedisClause}
        GROUP BY {$rutaExpr}
        HAVING COUNT(c.id) >= 5
        ORDER BY rendimiento_promedio DESC
        LIMIT 3
    ");
        $stmt->execute(array_merge($tipoParams, $cedisParams));
    $topRutas = $stmt->fetchAll();

    // Alertas críticas: rutas con rendimiento < 3 km/L (últimos 7 días)
    $stmt = $conn->prepare("
        SELECT 
            {$rutaExpr} AS ruta,
            u.numero_unidad,
            c.rendimiento,
            DATE({$fechaExpr}) as fecha
        FROM cargas_combustible c
        JOIN unidades u ON c.unidad_id = u.id
        WHERE {$fechaExpr} >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)
          AND c.rendimiento IS NOT NULL
          AND c.rendimiento < 3
          AND c.estado != 'rechazado'
                    {$tipoClause}
                    {$cedisClause}
        ORDER BY c.rendimiento ASC
        LIMIT 5
    ");
        $stmt->execute(array_merge($tipoParams, $cedisParams));
    $alertasCriticas = $stmt->fetchAll();

    // Tendencia del día: comparar hoy vs promedio de últimos 7 días
    $stmt = $conn->prepare("
        SELECT 
            COALESCE(AVG(c.rendimiento), 0) as rendimiento_hoy,
            COALESCE(SUM(c.litros_cargados), 0) as litros_hoy,
            COUNT(*) as cargas_hoy
        FROM cargas_combustible c
        JOIN unidades u ON c.unidad_id = u.id
        WHERE DATE({$fechaExpr}) = CURDATE()
          AND c.estado != 'rechazado'
          {$tipoClause}
          {$cedisClause}
    ");
    $stmt->execute(array_merge($tipoParams, $cedisParams));
    $hoy = $stmt->fetch();

    $stmt = $conn->prepare("
        SELECT 
            COALESCE(AVG(rendimiento), 0) as rendimiento_semanal,
            COALESCE(AVG(litros_por_dia), 0) as litros_promedio,
            COALESCE(AVG(cargas_por_dia), 0) as cargas_promedio
        FROM (
            SELECT 
                DATE({$fechaExpr}) as fecha,
                AVG(rendimiento) as rendimiento,
                SUM(litros_cargados) as litros_por_dia,
                COUNT(*) as cargas_por_dia
            FROM cargas_combustible c
            JOIN unidades u ON c.unidad_id = u.id
            WHERE {$fechaExpr} >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)
              AND {$fechaExpr} < CURDATE()
              AND c.estado != 'rechazado'
              {$tipoClause}
              {$cedisClause}
            GROUP BY DATE({$fechaExpr})
        ) as dias
    ");
    $stmt->execute(array_merge($tipoParams, $cedisParams));
    $semanal = $stmt->fetch();

    // Calcular porcentajes de diferencia
    $rendimientoDiff = 0;
    $litrosDiff = 0;
    $cargasDiff = 0;

    if ($semanal['rendimiento_semanal'] > 0) {
        $rendimientoDiff = (($hoy['rendimiento_hoy'] - $semanal['rendimiento_semanal']) / $semanal['rendimiento_semanal']) * 100;
    }
    if ($semanal['litros_promedio'] > 0) {
        $litrosDiff = (($hoy['litros_hoy'] - $semanal['litros_promedio']) / $semanal['litros_promedio']) * 100;
    }
    if ($semanal['cargas_promedio'] > 0) {
        $cargasDiff = (($hoy['cargas_hoy'] - $semanal['cargas_promedio']) / $semanal['cargas_promedio']) * 100;
    }

    jsonResponse([
        'success' => true,
        'top_rutas' => $topRutas,
        'alertas_criticas' => $alertasCriticas,
        'tendencia_dia' => [
            'hoy' => $hoy,
            'semanal' => $semanal,
            'diferencias' => [
                'rendimiento' => round($rendimientoDiff, 1),
                'litros' => round($litrosDiff, 1),
                'cargas' => round($cargasDiff, 1)
            ]
        ]
    ]);

} catch (PDOException $e) {
    error_log("Error en get_insights: " . $e->getMessage());
    jsonResponse(['success' => false, 'message' => 'Error al obtener insights'], 500);
}
?>
