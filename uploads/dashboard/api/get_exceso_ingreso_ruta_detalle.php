<?php
// dashboard/api/get_exceso_ingreso_ruta_detalle.php - Detalle de exceso de ingreso por ruta (carga actual + carga anterior)
require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/../../segmentos_helper.php';

verificarAutenticacion();
$conn = getConnection();

function columnExists(PDO $conn, string $table, string $column): bool {
    $stmt = $conn->prepare("SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t AND COLUMN_NAME = :c");
    $stmt->execute(['t' => $table, 'c' => $column]);
    return (int)$stmt->fetchColumn() > 0;
}

$ruta = isset($_GET['ruta']) ? trim($_GET['ruta']) : '';
if ($ruta === '') {
    jsonResponse(['success' => false, 'message' => 'Ruta requerida'], 400);
}

$cedis = isset($_GET['cedis']) ? (int)$_GET['cedis'] : 0;
if (!in_array($cedis, [0, 1, 2, 3], true)) {
    $cedis = 0;
}

try {
    $umbralPrecio = isset($_GET['umbral_precio']) ? (float)$_GET['umbral_precio'] : 30.0;
    if ($umbralPrecio <= 0) $umbralPrecio = 30.0;
    $rutaExpr = getRutaHistoricaExpr($conn, 'c', 'u');

    $fechaExpr = columnExists($conn, 'cargas_combustible', 'fecha_captura_dispositivo')
        ? 'COALESCE(c.fecha_captura_dispositivo, c.fecha_carga)'
        : 'c.fecha_carga';

    // 1) Elegir la carga más "cara" (máximo precio_litro) de la ruta
    $stmt = $conn->prepare("
        SELECT
            c.*,
            {$fechaExpr} AS fecha_operativa,
            u.numero_unidad,
            u.vendedor,
            u.tipo_unidad,
            {$rutaExpr} AS ruta
        FROM cargas_combustible c
        INNER JOIN unidades u ON u.id = c.unidad_id
        WHERE {$rutaExpr} = :ruta
          AND u.activo = 1
          " . ($cedis !== 0 ? " AND u.cedis = :cedis" : "") . "
          AND (c.estado IS NULL OR c.estado != 'rechazado')
          AND c.litros_cargados > 0
          AND c.precio_litro IS NOT NULL
          AND c.precio_litro > :umbral_precio
        ORDER BY c.precio_litro DESC, fecha_operativa DESC, c.id DESC
        LIMIT 1
    ");

    $bind = [
        'ruta' => $ruta,
        'umbral_precio' => $umbralPrecio,
    ];
    if ($cedis !== 0) {
        $bind['cedis'] = $cedis;
    }
    $stmt->execute($bind);

    $actual = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$actual) {
        jsonResponse(['success' => true, 'ruta' => $ruta, 'actual' => null, 'anterior' => null]);
    }

    $unidadId = (int)$actual['unidad_id'];
    $idActual = (int)$actual['id'];
    $fechaOperativa = $actual['fecha_operativa'] ?? $actual['fecha_carga'];

    // 2) Buscar la carga anterior inmediata de la misma unidad
    $stmtPrev = $conn->prepare("
        SELECT
            c.*,
            {$fechaExpr} AS fecha_operativa
        FROM cargas_combustible c
        WHERE c.unidad_id = :uid
          AND (c.estado IS NULL OR c.estado != 'rechazado')
          AND (
                {$fechaExpr} < :fecha1
                OR ({$fechaExpr} = :fecha2 AND c.id < :id)
          )
        ORDER BY fecha_operativa DESC, c.id DESC
        LIMIT 1
    ");

    $stmtPrev->execute([
        'uid' => $unidadId,
        'fecha1' => $fechaOperativa,
        'fecha2' => $fechaOperativa,
        'id' => $idActual,
    ]);

    $anterior = $stmtPrev->fetch(PDO::FETCH_ASSOC);

    jsonResponse([
        'success' => true,
        'umbrales' => [
            'precio_litro' => $umbralPrecio,
        ],
        'ruta' => $ruta,
        'actual' => $actual,
        'anterior' => $anterior ?: null,
    ]);
} catch (Exception $ex) {
    jsonResponse(['success' => false, 'message' => 'Error: ' . $ex->getMessage()], 500);
}
