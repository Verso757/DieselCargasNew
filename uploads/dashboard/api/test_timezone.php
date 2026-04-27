<?php
require_once __DIR__ . '/../../config.php';

header('Content-Type: text/plain; charset=utf-8');

echo "=== PRUEBA DE ZONA HORARIA ===\n\n";

// Hora de PHP
echo "PHP date_default_timezone_get(): " . date_default_timezone_get() . "\n";
echo "PHP date('Y-m-d H:i:s'): " . date('Y-m-d H:i:s') . "\n";
echo "PHP time(): " . time() . "\n\n";

// Hora de MySQL
$conn = getConnection();

$result = $conn->query("SELECT NOW() as mysql_now, CURRENT_TIMESTAMP as mysql_timestamp, @@session.time_zone as timezone")->fetch();

echo "MySQL @@session.time_zone: " . $result['timezone'] . "\n";
echo "MySQL NOW(): " . $result['mysql_now'] . "\n";
echo "MySQL CURRENT_TIMESTAMP: " . $result['mysql_timestamp'] . "\n\n";

// Comparar con cargas recientes
$stmt = $conn->query("
    SELECT 
        id,
        fecha_carga,
        DATE(fecha_carga) as fecha_solo,
        DATE(NOW()) as fecha_hoy,
        DATEDIFF(NOW(), fecha_carga) as dias_diff
    FROM cargas_combustible 
    ORDER BY fecha_carga DESC 
    LIMIT 5
");

echo "=== ÚLTIMAS 5 CARGAS ===\n";
while ($row = $stmt->fetch()) {
    echo "ID: {$row['id']} | Fecha: {$row['fecha_carga']} | Días diff: {$row['dias_diff']}\n";
}

echo "\n=== FILTRO: Últimos 7 días ===\n";
$stmt = $conn->prepare("
    SELECT COUNT(*) as total
    FROM cargas_combustible
    WHERE fecha_carga >= DATE_SUB(NOW(), INTERVAL 7 DAY)
");
$stmt->execute();
$result = $stmt->fetch();
echo "Total cargas en últimos 7 días: " . $result['total'] . "\n";

?>
