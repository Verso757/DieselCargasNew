<?php
// Iniciar sesión como si fuera el usuario real
session_start();
$_SESSION['usuario_id'] = 1;
$_SESSION['nombre_completo'] = 'Test User';
$_SESSION['rol'] = 'admin';

echo "=== PROBANDO ENDPOINT: get_resumen_dia.php ===\n\n";

// Capturar output
ob_start();
include __DIR__ . '/api/get_resumen_dia.php';
$output = ob_get_clean();

echo "Output completo:\n";
echo $output;
echo "\n\n";

// Intentar decodificar JSON
$json = json_decode($output, true);
if ($json) {
    echo "✅ JSON válido:\n";
    print_r($json);
} else {
    echo "❌ JSON inválido. Error: " . json_last_error_msg() . "\n";
}
?>
