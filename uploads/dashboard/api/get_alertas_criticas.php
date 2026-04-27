<?php
require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/../../segmentos_helper.php';

header('Content-Type: application/json');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');

verificarAutenticacion();

try {
    $conn = getConnection();
    $rutaExpr = getRutaHistoricaExpr($conn, 'c', 'u');
    $fechaExpr = "COALESCE(fecha_captura_dispositivo, fecha_carga)";
    $tipoUnidad = $_GET['tipo_unidad'] ?? 'venta';
    $tiposValidos = ['venta','utilitaria','todas'];
    if (!in_array($tipoUnidad, $tiposValidos, true)) {
        $tipoUnidad = 'venta';
    }
    $tipoClause = $tipoUnidad !== 'todas' ? " AND u.tipo_unidad = :tipo_unidad" : '';
    $tipoParams = $tipoUnidad !== 'todas' ? ['tipo_unidad' => $tipoUnidad] : [];

    $cedis = isset($_GET['cedis']) ? (int)$_GET['cedis'] : 0;
    if (!in_array($cedis, [0, 1, 2, 3], true)) {
        $cedis = 0;
    }
    $cedisClause = $cedis !== 0 ? " AND u.cedis = :cedis" : '';
    $cedisParams = $cedis !== 0 ? ['cedis' => $cedis] : [];
    $alertas = [];

    // Unidades con rendimiento crítico hoy (<2 km/L)
    $stmt = $conn->prepare("
        SELECT 
            u.numero_unidad,
            {$rutaExpr} AS ruta,
            c.rendimiento,
            DATE({$fechaExpr}) as fecha
        FROM cargas_combustible c
        JOIN unidades u ON c.unidad_id = u.id
        WHERE DATE({$fechaExpr}) = CURDATE()
          AND c.rendimiento IS NOT NULL
          AND c.rendimiento < 2
          AND c.estado != 'rechazado'
          {$tipoClause}
                    {$cedisClause}
        ORDER BY c.rendimiento ASC
        LIMIT 3
    ");
        $stmt->execute(array_merge($tipoParams, $cedisParams));
    $rendimientoCritico = $stmt->fetchAll();

    foreach ($rendimientoCritico as $r) {
        $alertas[] = [
            'tipo' => 'rendimiento_critico',
            'mensaje' => "Unidad {$r['numero_unidad']}" . (!empty($r['ruta']) ? " / ruta {$r['ruta']}" : '') . " con {$r['rendimiento']} km/L hoy",
            'severidad' => 'alta',
            'icono' => '🚨'
        ];
    }

    // Unidades sin cargar desde hace 2+ días
    $ultimoRutaJoin = "
        LEFT JOIN (
            SELECT c1.unidad_id, COALESCE(c1.ruta_capturada, u1.ruta) AS ruta_ultima
            FROM cargas_combustible c1
            INNER JOIN unidades u1 ON u1.id = c1.unidad_id
            INNER JOIN (
                SELECT unidad_id, MAX(id) AS max_id
                FROM cargas_combustible
                WHERE estado IS NULL OR estado != 'rechazado'
                GROUP BY unidad_id
            ) ult ON ult.max_id = c1.id
        ) ru ON ru.unidad_id = u.id
    ";
        if ($tipoUnidad === 'todas') {
            $stmt = $conn->prepare("
                SELECT u.numero_unidad, COALESCE(ru.ruta_ultima, u.ruta) AS ruta
                FROM unidades u
                {$ultimoRutaJoin}
                WHERE u.activo = 1
                    {$cedisClause}
                    AND NOT EXISTS (
                        SELECT 1 FROM cargas_combustible c
                        WHERE c.unidad_id = u.id
                        AND DATE({$fechaExpr}) >= DATE_SUB(CURDATE(), INTERVAL 2 DAY)
                        AND c.estado != 'rechazado'
                    )
                LIMIT 5
            ");
            $stmt->execute($cedisParams);
        } else {
            $stmt = $conn->prepare("
                SELECT u.numero_unidad, COALESCE(ru.ruta_ultima, u.ruta) AS ruta
                FROM unidades u
                {$ultimoRutaJoin}
                WHERE u.tipo_unidad = :tipo_unidad
                    AND u.activo = 1
                    {$cedisClause}
                    AND NOT EXISTS (
                        SELECT 1 FROM cargas_combustible c
                        WHERE c.unidad_id = u.id
                        AND DATE({$fechaExpr}) >= DATE_SUB(CURDATE(), INTERVAL 2 DAY)
                        AND c.estado != 'rechazado'
                    )
                LIMIT 5
            ");
            $stmt->execute(array_merge(['tipo_unidad' => $tipoUnidad], $cedisParams));
        }
    $sinCargar = $stmt->fetchAll();

    if (count($sinCargar) > 0) {
        $alertas[] = [
            'tipo' => 'sin_carga',
            'mensaje' => count($sinCargar) . " unidades sin cargar desde hace 2+ días",
            'severidad' => 'media',
            'icono' => '⚠️',
            'unidades' => $sinCargar
        ];
    }

    // Alertas de sistema pendientes (verificar si tabla existe)
    $alertasSistema = 0;
    try {
        $stmt = $conn->prepare("
            SELECT COUNT(*) as total
            FROM alertas a
            WHERE a.revisada = 0
              AND a.severidad IN ('media', 'alta')
              AND a.fecha_generacion >= DATE_SUB(NOW(), INTERVAL 24 HOUR)
        ");
        $stmt->execute();
        $alertasSistema = $stmt->fetch()['total'];
    } catch (Exception $e) {
        // Tabla alertas no existe, ignorar
    }

    if ($alertasSistema > 0) {
        $alertas[] = [
            'tipo' => 'sistema',
            'mensaje' => "{$alertasSistema} alertas del sistema pendientes de revisión",
            'severidad' => 'media',
            'icono' => '📋'
        ];
    }

    jsonResponse([
        'success' => true,
        'alertas' => $alertas,
        'total' => count($alertas)
    ]);

} catch (PDOException $e) {
    error_log("Error en get_alertas_criticas: " . $e->getMessage());
    jsonResponse(['success' => false, 'message' => 'Error al obtener alertas'], 500);
}
?>
