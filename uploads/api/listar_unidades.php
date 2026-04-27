<?php
// api/listar_unidades.php
require_once '../config.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    jsonResponse(['success' => false, 'message' => 'Método no permitido'], 405);
}

$conn = getConnection();

function columnExists(PDO $conn, string $table, string $column): bool {
    $stmt = $conn->prepare("SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t AND COLUMN_NAME = :c");
    $stmt->execute(['t' => $table, 'c' => $column]);
    return (int)$stmt->fetchColumn() > 0;
}

try {
    $hasCedis = columnExists($conn, 'unidades', 'cedis');
    $where = "WHERE u.activo = 1";
    if ($hasCedis) {
        // La app móvil solo opera Mochis
        $where .= " AND u.cedis = 1";
    }

    $stmt = $conn->prepare("
        SELECT 
            u.id,
            u.qr_code,
            u.numero_unidad,
            u.ruta,
            u.vendedor,
            u.placas,
            u.marca,
            u.modelo,
            u.capacidad_tanque,
            u.activo,
            u.fecha_registro,
            COUNT(c.id) as total_cargas,
            MAX(c.fecha_carga) as ultima_carga
        FROM unidades u
        LEFT JOIN cargas_combustible c ON u.id = c.unidad_id
        {$where}
        GROUP BY u.id
        ORDER BY u.numero_unidad ASC
    ");
    
    $stmt->execute();
    $unidades = $stmt->fetchAll();
    
    jsonResponse([
        'success' => true,
        'unidades' => $unidades
    ]);
    
} catch (PDOException $e) {
    error_log("Error en listar_unidades: " . $e->getMessage());
    jsonResponse(['success' => false, 'message' => 'Error al listar unidades'], 500);
}
?>