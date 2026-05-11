<?php
// scripts/run_get_estado_cli.php
// Uso: php run_get_estado_cli.php <vista> <desde> <hasta> <cedis>
// vista: 'consolidado' o 'comparar'

// Evitar warnings en CLI
if (!isset($_SERVER['REQUEST_METHOD'])) {
    $_SERVER['REQUEST_METHOD'] = 'GET';
}

$vista = $argv[1] ?? 'consolidado';
$desde = $argv[2] ?? date('Y-m-d');
$hasta = $argv[3] ?? $desde;
$cedis = $argv[4] ?? '1';

// Simular parámetros GET
$_GET = [
    'desde' => $desde,
    'hasta' => $hasta,
    'cedis' => $cedis,
    'vista' => $vista,
    'comparar_por' => 'auto',
    'tipo_operacion' => 'ambas',
    'severidad' => 'operativa',
];

// Asegurar sesión y autenticación simulada
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
$_SESSION['usuario_id'] = 1;

// Incluir el endpoint (imprime JSON y hace exit)
require __DIR__ . '/../dashboard/api/get_estado_diario.php';

// Nota: el endpoint ya emite y termina la ejecución con jsonResponse().
