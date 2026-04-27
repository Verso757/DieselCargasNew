<?php
// dashboard/api/get_evidencias.php
require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/../../unidad_operativa_helper.php';
require_once __DIR__ . '/../../segmentos_helper.php';

header('Content-Type: application/json');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');

verificarAutenticacion();

$busqueda = isset($_GET['busqueda']) ? $_GET['busqueda'] : '';
$estado = isset($_GET['estado']) ? $_GET['estado'] : '';
$fecha_inicio = isset($_GET['fecha_inicio']) ? $_GET['fecha_inicio'] : '';
$fecha_fin = isset($_GET['fecha_fin']) ? $_GET['fecha_fin'] : '';
$pagina = isset($_GET['pagina']) ? intval($_GET['pagina']) : 1;
$por_pagina = isset($_GET['por_pagina']) ? intval($_GET['por_pagina']) : 12;

$cedis = isset($_GET['cedis']) ? (int)$_GET['cedis'] : 0;
if (!in_array($cedis, [0, 1, 2, 3], true)) {
    $cedis = 0;
}

$offset = ($pagina - 1) * $por_pagina;

$conn = getConnection();

try {
    ensureUnidadOperativaSchema($conn);
    ensureSegmentosSchema($conn);
    $unidadIdExpr = segmentosColumnExists($conn, 'cargas_combustible', 'unidad_id_calculo')
        ? 'COALESCE(c.unidad_id_calculo, c.unidad_id)'
        : 'c.unidad_id';
    // Importante: para filtros por CEDIS/operativa, usar la unidad "real" de cálculo
    // (si existe unidad_id_calculo por swaps). Mantener alias `u` para mostrar la unidad capturada.
    $joinOperativaHistorica = getUnidadOperativaHistoricaJoin('c', 'ucalc', 'uoh');
    $cedisExprHistorico = getUnidadCedisHistoricoExpr('ucalc', 'uoh');
    $hasCedisOverride = segmentosColumnExists($conn, 'cargas_combustible', 'cedis_override');
    $cedisFinalExpr = $hasCedisOverride ? "COALESCE(c.cedis_override, {$cedisExprHistorico})" : $cedisExprHistorico;

    // Construir query
    $where = ["1=1"];
    // Ocultar eliminadas (soft-delete) por defecto
    $where[] = "(c.observaciones IS NULL OR c.observaciones NOT LIKE '[ELIMINADO]%')";
    $params = [];

    if (!empty($busqueda)) {
        $where[] = "(u.numero_unidad LIKE :busqueda_unidad OR u.vendedor LIKE :busqueda_vendedor OR c.gasolinera LIKE :busqueda_gasolinera)";
        $params['busqueda_unidad'] = "%$busqueda%";
        $params['busqueda_vendedor'] = "%$busqueda%";
        $params['busqueda_gasolinera'] = "%$busqueda%";
    }

    if (!empty($estado)) {
        $where[] = "c.estado = :estado";
        $params['estado'] = $estado;
    }

    if (!empty($fecha_inicio)) {
        $where[] = "DATE(COALESCE(c.fecha_captura_dispositivo, c.fecha_carga)) >= :fecha_inicio";
        $params['fecha_inicio'] = $fecha_inicio;
    }

    if (!empty($fecha_fin)) {
        $where[] = "DATE(COALESCE(c.fecha_captura_dispositivo, c.fecha_carga)) <= :fecha_fin";
        $params['fecha_fin'] = $fecha_fin;
    }

    if ($cedis !== 0) {
        $where[] = "{$cedisFinalExpr} = :cedis";
        $params['cedis'] = $cedis;
    }

    $whereClause = implode(' AND ', $where);

    // Contar total
    $stmt = $conn->prepare("
        SELECT COUNT(*) as total
        FROM cargas_combustible c
        JOIN unidades u ON c.unidad_id = u.id
        JOIN unidades ucalc ON ucalc.id = {$unidadIdExpr}
        {$joinOperativaHistorica}
        WHERE $whereClause
    ");
    $stmt->execute($params);
    $total = $stmt->fetch()['total'];

    // Obtener evidencias
    $stmt = $conn->prepare("
        SELECT 
            c.id,
            c.fecha_carga,
            COALESCE(c.fecha_captura_dispositivo, c.fecha_carga) AS fecha_operativa,
            c.carga_offline,
            c.fecha_sincronizacion,
            c.fecha_captura_dispositivo,
            c.numero_unidad_real,
            c.ruta_capturada,
            c.es_punto_base,
            c.motivo_base,
            u.numero_unidad,
            COALESCE(c.ruta_capturada, u.ruta) AS ruta,
            u.vendedor,
            {$cedisExprHistorico} AS cedis_calculado,
            " . ($hasCedisOverride ? "c.cedis_override," : "NULL AS cedis_override,") . "
            {$cedisFinalExpr} AS cedis,
            c.gasolinera,
            c.litros_cargados,
            c.total_pagado,
            c.rendimiento,
            c.foto_ticket,
            c.foto_odometro,
            c.estado,
            c.observaciones,
            c.kilometraje_actual,
            c.diferencia_km,
            c.precio_litro
        FROM cargas_combustible c
        JOIN unidades u ON c.unidad_id = u.id
        JOIN unidades ucalc ON ucalc.id = {$unidadIdExpr}
        {$joinOperativaHistorica}
        WHERE $whereClause
        ORDER BY COALESCE(c.fecha_captura_dispositivo, c.fecha_carga) DESC, c.id DESC
        LIMIT {$por_pagina} OFFSET {$offset}
    ");
    // Bind dynamic filters
    if (isset($params['busqueda_unidad'])) {
        $stmt->bindValue(':busqueda_unidad', $params['busqueda_unidad'], PDO::PARAM_STR);
    }
    if (isset($params['busqueda_vendedor'])) {
        $stmt->bindValue(':busqueda_vendedor', $params['busqueda_vendedor'], PDO::PARAM_STR);
    }
    if (isset($params['busqueda_gasolinera'])) {
        $stmt->bindValue(':busqueda_gasolinera', $params['busqueda_gasolinera'], PDO::PARAM_STR);
    }
    if (isset($params['estado'])) {
        $stmt->bindValue(':estado', $params['estado'], PDO::PARAM_STR);
    }
    if (isset($params['fecha_inicio'])) {
        $stmt->bindValue(':fecha_inicio', $params['fecha_inicio'], PDO::PARAM_STR);
    }
    if (isset($params['fecha_fin'])) {
        $stmt->bindValue(':fecha_fin', $params['fecha_fin'], PDO::PARAM_STR);
    }
    if (isset($params['cedis'])) {
        $stmt->bindValue(':cedis', $params['cedis'], PDO::PARAM_INT);
    }

    // Ejecutar
    $stmt->execute();
    $evidencias = $stmt->fetchAll();
    
    // Log de depuración
    error_log("Total evidencias encontradas: " . count($evidencias));
    error_log("Query ejecutada: SELECT... WHERE $whereClause");
    error_log("Total en contador: " . $total);

    jsonResponse([
        'success' => true,
        'evidencias' => $evidencias,
        'total' => $total,
        'pagina' => $pagina,
        'total_paginas' => ceil($total / $por_pagina)
    ]);

} catch (PDOException $e) {
    error_log("Error en get_evidencias: " . $e->getMessage());
    error_log("SQL State: " . $e->getCode());
    error_log("Stack trace: " . $e->getTraceAsString());
    jsonResponse(['success' => false, 'message' => 'Error al obtener evidencias', 'debug' => $e->getMessage()], 500);
}
?>
