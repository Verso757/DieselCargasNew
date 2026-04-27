<?php
// Test directo de los endpoints
session_start();
$_SESSION['usuario_id'] = 1;
$_SESSION['nombre_completo'] = 'Test User';

echo "=== TEST DE ENDPOINTS ===\n\n";

$endpoints = [
    'get_resumen_dia.php',
    'get_ranking_rutas.php',
    'get_comparativa_semanal.php',
    'get_alertas_criticas.php',
    'get_presupuesto_tracking.php'
];

foreach ($endpoints as $endpoint) {
    echo "📍 Testing: $endpoint\n";
    echo str_repeat('-', 50) . "\n";
    
    ob_start();
    try {
        include "api/$endpoint";
    } catch (Exception $e) {
        echo "ERROR: " . $e->getMessage() . "\n";
    }
    $output = ob_get_clean();
    
    // Decodificar JSON si es posible
    $json = json_decode($output, true);
    if ($json) {
        echo json_encode($json, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . "\n";
    } else {
        echo $output . "\n";
    }
    
    echo "\n\n";
}

echo "=== FIN DE TESTS ===\n";
?>
