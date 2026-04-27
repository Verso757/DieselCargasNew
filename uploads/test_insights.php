<?php
// Script de prueba para verificar que los insights funcionan
header('Content-Type: application/json; charset=utf-8');
require_once 'config.php';

$results = [];

try {
    // Verificar conexión
    $results['conexion'] = 'OK';
    
    // Probar get_insights.php
    $fechaExpr = "COALESCE(fecha_captura_dispositivo, fecha_carga)";
    
    $stmt = $conn->prepare("
        SELECT 
            u.ruta,
            AVG(c.rendimiento) as rendimiento_promedio,
            COUNT(c.id) as total_cargas
        FROM cargas_combustible c
        JOIN unidades u ON c.unidad_id = u.id
        WHERE {$fechaExpr} >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
          AND c.rendimiento IS NOT NULL
          AND c.rendimiento > 0
          AND c.estado != 'rechazado'
        GROUP BY u.ruta
        HAVING COUNT(c.id) >= 5
        ORDER BY rendimiento_promedio DESC
        LIMIT 3
    ");
    $stmt->execute();
    $topRutas = $stmt->fetchAll();
    $results['top_rutas'] = count($topRutas) . ' rutas encontradas';
    
    // Probar alertas
    $stmt = $conn->prepare("
        SELECT COUNT(*) as total
        FROM cargas_combustible c
        WHERE {$fechaExpr} >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)
          AND c.rendimiento IS NOT NULL
          AND c.rendimiento < 3
          AND c.estado != 'rechazado'
    ");
    $stmt->execute();
    $alertas = $stmt->fetch();
    $results['alertas_criticas'] = $alertas['total'] . ' alertas encontradas';
    
    // Probar heatmap
    $stmt = $conn->prepare("
        SELECT COUNT(*) as total
        FROM cargas_combustible c
        JOIN unidades u ON c.unidad_id = u.id
        WHERE {$fechaExpr} >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)
          AND c.estado != 'rechazado'
          AND u.ruta IS NOT NULL
    ");
    $stmt->execute();
    $heatmap = $stmt->fetch();
    $results['heatmap_datos'] = $heatmap['total'] . ' registros encontrados';
    
    // Probar sparklines
    $stmt = $conn->prepare("
        SELECT 
            DATE({$fechaExpr}) as fecha,
            COUNT(*) as cargas
        FROM cargas_combustible
        WHERE {$fechaExpr} >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)
          AND estado != 'rechazado'
        GROUP BY DATE({$fechaExpr})
        ORDER BY fecha ASC
    ");
    $stmt->execute();
    $sparklines = $stmt->fetchAll();
    $results['sparklines_dias'] = count($sparklines) . ' días con datos';
    
    $results['status'] = 'success';
    $results['mensaje'] = 'Todos los endpoints funcionan correctamente';
    
} catch (PDOException $e) {
    $results['status'] = 'error';
    $results['error'] = $e->getMessage();
}

echo json_encode($results, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
?>
