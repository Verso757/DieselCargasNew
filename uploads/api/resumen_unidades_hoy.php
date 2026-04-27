<?php
// api/resumen_unidades_hoy.php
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
        $where .= " AND u.cedis = 1";
    }

    $stmt = $conn->prepare("
        SELECT 
            u.id,
            u.numero_unidad,
            u.ruta,
            u.vendedor,
            u.placas,
            u.marca,
            u.modelo,
            u.activo,
            COUNT(c.id) AS cargas_hoy,
            COALESCE(SUM(c.litros_cargados), 0) AS litros_hoy
        FROM unidades u
        LEFT JOIN cargas_combustible c
            ON c.unidad_id = u.id
           AND c.estado != 'rechazado'
           AND DATE(COALESCE(c.fecha_captura_dispositivo, c.fecha_carga)) = CURDATE()
        {$where}
        GROUP BY u.id
        ORDER BY u.numero_unidad ASC
    ");

    $stmt->execute();
    $unidades = $stmt->fetchAll();

    $totalUnidades = count($unidades);
    $cargadasHoy = 0;
    $litrosHoyTotal = 0.0;

    foreach ($unidades as $u) {
        $cargasHoy = (int)($u['cargas_hoy'] ?? 0);
        $litrosHoy = (float)($u['litros_hoy'] ?? 0);
        if ($cargasHoy > 0) {
            $cargadasHoy++;
        }
        $litrosHoyTotal += $litrosHoy;
    }

    $pendientesHoy = max(0, $totalUnidades - $cargadasHoy);

    jsonResponse([
        'success' => true,
        'fecha' => date('Y-m-d'),
        'totales' => [
            'unidades' => $totalUnidades,
            'cargadas_hoy' => $cargadasHoy,
            'pendientes_hoy' => $pendientesHoy,
            'litros_hoy_total' => round($litrosHoyTotal, 2),
        ],
        'unidades' => $unidades,
    ]);
} catch (PDOException $e) {
    error_log('Error en resumen_unidades_hoy: ' . $e->getMessage());
    jsonResponse(['success' => false, 'message' => 'Error al consultar el resumen de hoy'], 500);
}
?>
