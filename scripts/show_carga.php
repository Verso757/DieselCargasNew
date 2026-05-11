<?php
require_once __DIR__ . '/../config.php';
$id = (int)($argv[1] ?? 5054);
try {
    $conn = getConnection();
    $stmt = $conn->prepare('SELECT id, unidad_id, ruta_capturada, fecha_captura_dispositivo, fecha_carga, cedis_override FROM cargas_combustible WHERE id = :id');
    $stmt->execute(['id' => $id]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    var_export($row);
} catch (Throwable $e) {
    echo 'Error: ' . $e->getMessage() . "\n";
}
