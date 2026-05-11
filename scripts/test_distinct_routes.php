<?php
require_once __DIR__ . '/../dashboard/api/estado_diario_common.php';
require_once __DIR__ . '/../config.php';
// Usage: php test_distinct_routes.php <vista> <desde> <hasta> <cedis>
$vista = $argv[1] ?? 'consolidado';
$desde = $argv[2] ?? date('Y-m-d');
$hasta = $argv[3] ?? $desde;
$cedis = isset($argv[4]) ? (int)$argv[4] : 1;
// simulate GET
$_GET = ['desde'=>$desde,'hasta'=>$hasta,'cedis'=>$cedis,'vista'=>$vista,'comparar_por'=>'auto','tipo_operacion'=>'ambas','severidad'=>'operativa'];
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
$_SESSION['usuario_id'] = 1;
try {
    $conn = getConnection();
    $filtros = edGetFiltros($conn);
    $where = edBuildCargaWhere($conn, $filtros, 'c', 'u');
    $fechaExpr = $where['fecha_expr'];
    $sql = "SELECT DATE({$fechaExpr}) AS fecha, COALESCE(c.ruta_capturada, u.ruta) AS ruta, COUNT(*) AS cnt\nFROM cargas_combustible c JOIN unidades u ON u.id = c.unidad_id\nWHERE {$where['where_sql']} AND COALESCE(u.tipo_unidad,'') <> 'utilitaria' AND COALESCE(c.ruta_capturada, u.ruta) IS NOT NULL AND COALESCE(c.ruta_capturada, u.ruta) != ''\nGROUP BY DATE({$fechaExpr}), ruta ORDER BY ruta ASC";
    $stmt = $conn->prepare($sql);
    $stmt->execute($where['params']);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    echo "Vista: {$vista}\n";
    echo "Distinct routes found: \n";
    foreach ($rows as $r) {
        echo "  fecha={$r['fecha']} ruta={$r['ruta']} cnt={$r['cnt']}\n";
    }
} catch (Throwable $e) {
    echo "Error: " . $e->getMessage() . "\n";
}
