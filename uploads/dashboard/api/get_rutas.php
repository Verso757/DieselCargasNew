<?php
// dashboard/api/get_rutas.php
require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/../../segmentos_helper.php';

header('Content-Type: application/json');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');
verificarAutenticacion();

try {
    $conn = getConnection();

    $cedis = isset($_GET['cedis']) ? (int)$_GET['cedis'] : 0;
    if (!in_array($cedis, [0, 1, 2, 3], true)) {
        $cedis = 0;
    }

    $rutas = getRutasCatalogo($conn, $cedis);

    jsonResponse([
        'success' => true,
        'rutas' => $rutas,
    ]);
} catch (Exception $e) {
    jsonResponse([
        'success' => false,
        'message' => 'Error al obtener rutas: ' . $e->getMessage(),
    ], 500);
}
