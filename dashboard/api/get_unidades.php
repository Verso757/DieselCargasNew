<?php
// dashboard/api/get_unidades.php
require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/../../segmentos_helper.php';
require_once __DIR__ . '/../../unidad_operativa_helper.php';

header('Content-Type: application/json');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');

// Verificar autenticación
// verificarAutenticacion();

try {
    $conn = getConnection();
    ensureUnidadOperativaSchema($conn);
    // Ensure schema: add tipo_unidad and tipo_combustible columns if missing
    try {
        $check = $conn->query("SHOW COLUMNS FROM unidades LIKE 'tipo_unidad'");
        if ($check->rowCount() === 0) {
            $conn->exec("ALTER TABLE unidades ADD COLUMN tipo_unidad ENUM('venta','utilitaria','transporte') DEFAULT 'venta' AFTER vendedor");
            $conn->exec("ALTER TABLE unidades ADD INDEX idx_tipo_unidad (tipo_unidad)");
        }

        $checkComb = $conn->query("SHOW COLUMNS FROM unidades LIKE 'tipo_combustible'");
        if ($checkComb->rowCount() === 0) {
            $conn->exec("ALTER TABLE unidades ADD COLUMN tipo_combustible ENUM('Diesel','Gasolina') DEFAULT 'Diesel' AFTER tipo_unidad");
            $conn->exec("ALTER TABLE unidades ADD INDEX idx_tipo_combustible (tipo_combustible)");
        }

        $checkCedis = $conn->query("SHOW COLUMNS FROM unidades LIKE 'cedis'");
        if ($checkCedis->rowCount() === 0) {
            $conn->exec("ALTER TABLE unidades ADD COLUMN cedis TINYINT NOT NULL DEFAULT 1 AFTER tipo_combustible");
            $conn->exec("ALTER TABLE unidades ADD INDEX idx_unidades_cedis (cedis)");
        }
    } catch (Exception $e) {
        // Non-blocking: log and continue
        error_log('Schema check/add tipo_unidad failed: ' . $e->getMessage());
    }
    
    $joinOperativa = getUnidadOperativaDefaultJoin('u', 'uo');
    $rutaExpr = getUnidadRutaActualExpr('u', 'uo');
    $vendedorExpr = getUnidadVendedorActualExpr('u', 'uo');
    $cedisExpr = "CASE WHEN {$rutaExpr} = '217' THEN 2 ELSE COALESCE(uo.cedis, u.cedis, 1) END";

    // Parámetros de paginación y filtros
    $pagina = isset($_GET['pagina']) ? (int)$_GET['pagina'] : 1;
    $por_pagina = isset($_GET['por_pagina']) ? (int)$_GET['por_pagina'] : 20;
    if ($pagina < 1) $pagina = 1;
    if ($por_pagina < 1) $por_pagina = 20;
    if ($por_pagina > 100) $por_pagina = 100;
    $offset = ($pagina - 1) * $por_pagina;
    
    $busqueda = isset($_GET['busqueda']) ? trim($_GET['busqueda']) : '';
    $estado = isset($_GET['estado']) ? $_GET['estado'] : '';
    $ruta = isset($_GET['ruta']) ? trim($_GET['ruta']) : '';
    $tipo = isset($_GET['tipo']) ? trim($_GET['tipo']) : '';
    $combustible = isset($_GET['combustible']) ? trim($_GET['combustible']) : '';
    $cedis = isset($_GET['cedis']) ? (int)$_GET['cedis'] : 0;
    if (!in_array($cedis, [0, 1, 2, 3], true)) {
        $cedis = 0;
    }
    
    file_put_contents(__DIR__.'/log_search.txt', date('Y-m-d H:i:s') . ' - Busqueda: ' . $busqueda . " Params: " . json_encode($_GET). "\n", FILE_APPEND);
    
    // Construir WHERE dinámicamente
    $where = [];
    $params = [];
    
    if ($busqueda !== '') {
        $busquedaLike = "%{$busqueda}%";
        $where[] = "(
            CAST(u.numero_unidad AS CHAR) LIKE :busqueda_numero
            OR {$rutaExpr} LIKE :busqueda_ruta
            OR {$vendedorExpr} LIKE :busqueda_vendedor
            OR COALESCE(u.placas, '') LIKE :busqueda_placas
            OR COALESCE(u.qr_code, '') LIKE :busqueda_qr
            OR CONCAT_WS(' ', COALESCE(u.marca, ''), COALESCE(u.modelo, '')) LIKE :busqueda_modelo
        )";
        $params[':busqueda_numero'] = $busquedaLike;
        $params[':busqueda_ruta'] = $busquedaLike;
        $params[':busqueda_vendedor'] = $busquedaLike;
        $params[':busqueda_placas'] = $busquedaLike;
        $params[':busqueda_qr'] = $busquedaLike;
        $params[':busqueda_modelo'] = $busquedaLike;
    }
    
    if ($estado !== '') {
        $where[] = "u.activo = :estado";
        $params[':estado'] = $estado;
    }
    
    if ($ruta !== '') {
        $where[] = "{$rutaExpr} = :ruta";
        $params[':ruta'] = $ruta;
    }
    if ($tipo !== '') {
        $where[] = "u.tipo_unidad = :tipo";
        $params[':tipo'] = $tipo;
    }
    if ($combustible !== '') {
        $where[] = "u.tipo_combustible = :combustible";
        $params[':combustible'] = $combustible;
    }

    if ($cedis !== 0) {
        $where[] = "{$cedisExpr} = :cedis";
        $params[':cedis'] = $cedis;
    }
    
    $whereClause = count($where) > 0 ? 'WHERE ' . implode(' AND ', $where) : '';
    
    // Contar total
    $sqlCount = "SELECT COUNT(*) as total FROM unidades u {$joinOperativa} {$whereClause}";
    $stmtCount = $conn->prepare($sqlCount);
    foreach ($params as $key => $value) {
        $stmtCount->bindValue($key, $value);
    }
    $stmtCount->execute();
    $total = $stmtCount->fetch(PDO::FETCH_ASSOC)['total'];
    
    // Obtener unidades
    $sql = "SELECT 
                u.id,
                u.qr_code,
                u.numero_unidad,
                {$rutaExpr} AS ruta,
                {$vendedorExpr} AS vendedor,
                u.tipo_unidad,
                u.tipo_combustible,
                {$cedisExpr} AS cedis,
                u.placas,
                u.marca,
                u.modelo,
                u.capacidad_tanque,
                u.activo,
                u.fecha_registro,
                u.fecha_actualizacion
            FROM unidades u
            {$joinOperativa}
            {$whereClause}
            ORDER BY u.numero_unidad ASC
            LIMIT {$por_pagina} OFFSET {$offset}";
    
    $stmt = $conn->prepare($sql);
    foreach ($params as $key => $value) {
        $stmt->bindValue($key, $value);
    }
    $stmt->execute();
    $unidades = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Obtener rutas únicas para el filtro
    $rutas = getRutasCatalogo($conn, $cedis);

    // Tipos disponibles
    $tipos = ['venta','utilitaria','transporte'];
    $combustibles = ['Diesel','Gasolina'];
    
    jsonResponse([
        'success' => true,
        'message' => 'Unidades obtenidas',
        'data' => [
            'unidades' => $unidades,
            'rutas' => $rutas,
            'tipos' => $tipos,
            'combustibles' => $combustibles,
            'total' => (int)$total,
            'pagina' => $pagina,
            'total_paginas' => ceil($total / $por_pagina)
        ]
    ]);
    
} catch (PDOException $e) {
    error_log("Error en get_unidades.php: " . $e->getMessage());
    jsonResponse([
        'success' => false,
        'message' => 'Error al obtener unidades'
    ], 500);
}
