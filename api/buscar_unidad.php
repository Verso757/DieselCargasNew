<?php
// api/buscar_unidad.php
require_once '../config.php';
require_once '../unidad_operativa_helper.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['success' => false, 'message' => 'Método no permitido'], 405);
}

$input = json_decode(file_get_contents('php://input'), true);

if (!isset($input['qr_code']) || empty($input['qr_code'])) {
    jsonResponse(['success' => false, 'message' => 'Código requerido'], 400);
}

$lookupCode = preg_replace('/[\x00-\x1F\x7F]/u', '', (string)$input['qr_code']);
$lookupCode = trim($lookupCode);
$lookupRoute = preg_replace('/^ruta\s*/iu', '', $lookupCode);
$lookupRoute = trim((string)$lookupRoute);
$isNumericLookup = preg_match('/^\d+$/', $lookupCode) === 1;
$looksLikeQrCode = preg_match('/^(auto-|qr:)/i', $lookupCode) === 1;
$conn = getConnection();

function columnExists(PDO $conn, string $table, string $column): bool {
    $stmt = $conn->prepare("SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t AND COLUMN_NAME = :c");
    $stmt->execute(['t' => $table, 'c' => $column]);
    return (int)$stmt->fetchColumn() > 0;
}

try {
    ensureUnidadOperativaSchema($conn);
    $joinOperativa = getUnidadOperativaDefaultJoin('u', 'uo');
    $rutaExpr = getUnidadRutaActualExpr('u', 'uo');
    $vendedorExpr = getUnidadVendedorActualExpr('u', 'uo');

    $baseSql = "
        SELECT u.id, u.qr_code, u.numero_unidad, {$rutaExpr} AS ruta, {$vendedorExpr} AS vendedor, u.placas,
               u.marca, u.modelo, u.capacidad_tanque, u.activo
        FROM unidades u
        {$joinOperativa}
        WHERE u.activo = 1
    ";

    $unidad = null;

    // Orden de búsqueda (ya no se usa QR en operación):
    // - Primero número de unidad
    // - Luego ruta (ruta actual)
    // - Solo como compatibilidad: QR si el texto parece un código del sistema (AUTO-... o prefijo QR:)
    $searches = [];

    // Número de unidad exacto
    $searches[] = [
        'sql' => $baseSql . " AND u.numero_unidad = :value LIMIT 1",
        'value' => $lookupCode,
    ];

    // Ruta exacta (ruta actual)
    if ($lookupRoute !== '') {
        $searches[] = [
            'sql' => $baseSql . " AND TRIM(LOWER({$rutaExpr})) = TRIM(LOWER(:value)) ORDER BY u.numero_unidad ASC LIMIT 1",
            'value' => $lookupRoute,
        ];
    }

    if ($looksLikeQrCode) {
        // Compatibilidad (si alguien captura un código AUTO-...):
        $searches[] = [
            'sql' => $baseSql . " AND REPLACE(REPLACE(REPLACE(u.qr_code, CHAR(13), ''), CHAR(10), ''), CHAR(9), '') = :value LIMIT 1",
            'value' => $lookupCode,
        ];
    }

    foreach ($searches as $search) {
        $stmt = $conn->prepare($search['sql']);
        $stmt->execute(['value' => $search['value']]);
        $unidad = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($unidad) {
            break;
        }
    }
    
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