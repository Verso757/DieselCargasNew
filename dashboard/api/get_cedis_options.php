<?php
declare(strict_types=1);

session_start();
header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['usuario_id'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'No autorizado']);
    exit;
}

require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/../includes/dashboard_cedis.php';

try {
    $conn = getConnection();
    $items = dashboard_cedis_physical_list($conn);
    $withTodos = dashboard_cedis_filter_options($conn);
    echo json_encode([
        'success' => true,
        'cedis' => $withTodos,
        'cedis_sin_todos' => $items,
    ]);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Error al cargar CEDIS']);
}
