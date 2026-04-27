<?php
// dashboard/api/get_rutas_anomalias.php - Lista rutas con rendimientos anómalos por umbral de tipo de unidad
require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/../../segmentos_helper.php';

verificarAutenticacion();
$conn = getConnection();

try {
    $umbralVenta = 5.0;
    $umbralUtilitaria = 15.0;
    $rutaExpr = getRutaHistoricaExpr($conn, 'c', 'u');

    $cedis = isset($_GET['cedis']) ? (int)$_GET['cedis'] : 0;
    if (!in_array($cedis, [0, 1, 2, 3], true)) {
        $cedis = 0;
    }
    $cedisClause = $cedis !== 0 ? ' AND u.cedis = :cedis' : '';

    $sql = "
        SELECT
            {$rutaExpr} AS ruta,
            MAX(c.rendimiento) AS max_rendimiento,
            COUNT(*) AS total_anomalias
        FROM cargas_combustible c
        INNER JOIN unidades u ON u.id = c.unidad_id
        WHERE u.activo = 1
                    {$cedisClause}
          AND (c.estado IS NULL OR c.estado != 'rechazado')
          AND c.rendimiento IS NOT NULL
          AND c.rendimiento > 0
          AND (
                (u.tipo_unidad = 'venta' AND c.rendimiento > :umbral_venta)
             OR (u.tipo_unidad = 'utilitaria' AND c.rendimiento > :umbral_utilitaria)
          )
        GROUP BY {$rutaExpr}
        ORDER BY max_rendimiento DESC
    ";

    $stmt = $conn->prepare($sql);
    $bind = [
        'umbral_venta' => $umbralVenta,
        'umbral_utilitaria' => $umbralUtilitaria,
    ];
    if ($cedis !== 0) {
        $bind['cedis'] = $cedis;
    }
    $stmt->execute($bind);

    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    jsonResponse([
        'success' => true,
        'umbrales' => [
            'venta' => $umbralVenta,
            'utilitaria' => $umbralUtilitaria,
        ],
        'rutas' => $rows,
    ]);
} catch (Exception $ex) {
    jsonResponse(['success' => false, 'message' => 'Error: ' . $ex->getMessage()], 500);
}
