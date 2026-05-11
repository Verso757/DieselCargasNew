<?php
// dashboard/api/get_cedis.php - Obtiene la lista dinámica de CEDIS activos
require_once __DIR__ . '/../../config.php';

header('Content-Type: application/json');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

try {
    verificarAutenticacion();
    $conn = getConnection();
    
    $stmt = $conn->prepare("SELECT id, nombre FROM cedis WHERE activo = 1 ORDER BY id ASC");
    $stmt->execute();
    $cedis = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    jsonResponse([
        'success' => true,
        'data' => $cedis
    ]);
} catch (Throwable $e) {
    error_log('Error en get_cedis: ' . $e->getMessage());
    jsonResponse(['success' => false, 'message' => 'Error al obtener lista de CEDIS'], 500);
}