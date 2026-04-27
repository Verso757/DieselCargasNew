<?php
// dashboard/api/get_rutas_exceso_ingreso.php - Lista rutas con cargas con precio/litro anómalo (exceso de ingreso)
require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/../../segmentos_helper.php';

verificarAutenticacion();
$conn = getConnection();

try {
    $umbralPrecio = isset($_GET['umbral_precio']) ? (float)$_GET['umbral_precio'] : 30.0;
    if ($umbralPrecio <= 0) $umbralPrecio = 30.0;
    $rutaExpr = getRutaHistoricaExpr($conn, 'c', 'u');

    $cedis = isset($_GET['cedis']) ? (int)$_GET['cedis'] : 0;
    if (!in_array($cedis, [0, 1, 2, 3], true)) {
        $cedis = 0;
    }
    $cedisClause = $cedis !== 0 ? ' AND u.cedis = :cedis' : '';

    $sql = "
        SELECT
            {$rutaExpr} AS ruta,
            MAX(c.precio_litro) AS max_precio,
            COUNT(*) AS total_excesos
        FROM cargas_combustible c
        INNER JOIN unidades u ON u.id = c.unidad_id
        WHERE u.activo = 1
                    {$cedisClause}
          AND (c.estado IS NULL OR c.estado != 'rechazado')
          AND c.litros_cargados > 0
          AND c.precio_litro IS NOT NULL
          AND c.precio_litro > :umbral_precio
        GROUP BY {$rutaExpr}
        ORDER BY max_precio DESC
    ";

    $stmt = $conn->prepare($sql);
    $bind = ['umbral_precio' => $umbralPrecio];
    if ($cedis !== 0) {
        $bind['cedis'] = $cedis;
    }
    $stmt->execute($bind);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    jsonResponse([
        'success' => true,
        'umbrales' => [
            'precio_litro' => $umbralPrecio,
        ],
        'rutas' => $rows,
    ]);
} catch (Exception $ex) {
    jsonResponse(['success' => false, 'message' => 'Error: ' . $ex->getMessage()], 500);
}
