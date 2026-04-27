<?php
header('Content-Type: application/json; charset=utf-8');

// Test básico sin requerir sesión ni BD
echo json_encode([
    'success' => true,
    'message' => 'API funcionando correctamente',
    'timestamp' => date('Y-m-d H:i:s'),
    'server' => $_SERVER['SERVER_NAME'] ?? 'unknown'
], JSON_UNESCAPED_UNICODE);
exit;
?>
