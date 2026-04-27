<?php
// api/buscar_unidad.php
require_once '../config.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['success' => false, 'message' => 'Método no permitido'], 405);
}

$input = json_decode(file_get_contents('php://input'), true);

if (!isset($input['qr_code']) || empty($input['qr_code'])) {
    jsonResponse(['success' => false, 'message' => 'Código QR requerido'], 400);
}

$qrCode = preg_replace('/[\x00-\x1F\x7F]/u', '', (string)$input['qr_code']);
$qrCode = trim($qrCode);
$conn = getConnection();

function columnExists(PDO $conn, string $table, string $column): bool {
    $stmt = $conn->prepare("SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t AND COLUMN_NAME = :c");
    $stmt->execute(['t' => $table, 'c' => $column]);
    return (int)$stmt->fetchColumn() > 0;
}

try {
    $hasCedis = columnExists($conn, 'unidades', 'cedis');
    $cedisClause = $hasCedis ? " AND cedis = 1" : '';

    // Buscar unidad por QR
    $stmt = $conn->prepare("
        SELECT id, qr_code, numero_unidad, ruta, vendedor, placas, 
               marca, modelo, capacidad_tanque, activo
                FROM unidades 
                WHERE REPLACE(REPLACE(REPLACE(qr_code, CHAR(13), ''), CHAR(10), ''), CHAR(9), '') = :qr_code
                    AND activo = 1
                    {$cedisClause}
    ");
    
    $stmt->execute(['qr_code' => $qrCode]);
    $unidad = $stmt->fetch();
    
    if (!$unidad) {
        jsonResponse(['success' => false, 'message' => 'Unidad no encontrada o inactiva'], 404);
    }
    
    // Obtener las últimas 3 cargas de esta unidad
    $stmt = $conn->prepare("
        SELECT 
            litros_cargados,
            rendimiento,
            kilometraje_actual,
            fecha_carga,
            gasolinera,
            total_pagado
        FROM cargas_combustible
        WHERE unidad_id = :unidad_id 
          AND estado != 'rechazado'
        ORDER BY fecha_carga DESC
        LIMIT 3
    ");
    
    $stmt->execute(['unidad_id' => $unidad['id']]);
    $ultimasCargas = $stmt->fetchAll();
    
    jsonResponse([
        'success' => true,
        'unidad' => $unidad,
        'ultimas_cargas' => $ultimasCargas
    ]);
    
} catch (PDOException $e) {
    error_log("Error en buscar_unidad: " . $e->getMessage());
    jsonResponse(['success' => false, 'message' => 'Error al buscar unidad'], 500);
}
?>