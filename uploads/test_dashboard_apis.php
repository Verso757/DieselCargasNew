<?php
// Script de prueba para verificar APIs del dashboard
session_start();

// Simular sesión autenticada
$_SESSION['usuario_id'] = 1;
$_SESSION['username'] = 'admin';
$_SESSION['rol'] = 'admin';

echo "=== TEST DE APIs DEL DASHBOARD ===\n\n";

// Test 1: KPIs
echo "1. Testing get_kpis.php...\n";
$output = shell_exec('php dashboard/api/get_kpis.php 2>&1');
$result = @json_decode($output, true);
if ($result && isset($result['success'])) {
    echo "   ✅ KPIs: " . ($result['success'] ? 'OK' : 'ERROR - ' . ($result['message'] ?? 'Unknown')) . "\n";
} else {
    echo "   ❌ KPIs: ERROR - Respuesta inválida\n";
    echo "   Output: " . substr($output, 0, 200) . "\n";
}

// Test 2: Unidades
echo "\n2. Testing get_unidades.php...\n";
$ch = curl_init('http://localhost/dashboard/api/get_unidades.php');
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_COOKIE, session_name() . '=' . session_id());
$response = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

$result = @json_decode($response, true);
if ($result && isset($result['success'])) {
    echo "   ✅ Unidades: " . ($result['success'] ? 'OK' : 'ERROR - ' . ($result['message'] ?? 'Unknown')) . "\n";
    if ($result['success'] && isset($result['unidades'])) {
        echo "   Total unidades: " . count($result['unidades']) . "\n";
    }
} else {
    echo "   ❌ Unidades: HTTP $httpCode - Verificar configuración\n";
}

// Test 3: Comparativa Presupuesto
echo "\n3. Testing get_comparativa_presupuesto_ruta.php...\n";
$desde = date('Y-m-d', strtotime('monday this week'));
$hasta = date('Y-m-d', strtotime('sunday this week'));
$url = "http://localhost/dashboard/api/get_comparativa_presupuesto_ruta.php?desde=$desde&hasta=$hasta";

$ch = curl_init($url);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_COOKIE, session_name() . '=' . session_id());
$response = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

$result = @json_decode($response, true);
if ($result && isset($result['success'])) {
    echo "   ✅ Comparativa: " . ($result['success'] ? 'OK' : 'ERROR - ' . ($result['message'] ?? 'Unknown')) . "\n";
    if ($result['success'] && isset($result['precio_promedio'])) {
        echo "   Precio promedio: $" . $result['precio_promedio'] . "/L\n";
        echo "   Filas de datos: " . count($result['filas'] ?? []) . "\n";
    }
} else {
    echo "   ❌ Comparativa: HTTP $httpCode - Verificar configuración\n";
}

echo "\n=== RESUMEN ===\n";
echo "Si ves errores HTTP, verifica:\n";
echo "1. Que el servidor web esté corriendo\n";
echo "2. Que la ruta base sea correcta\n";
echo "3. Que las sesiones estén funcionando\n\n";
echo "Para probar en navegador, abre: http://localhost/dashboard/\n";
