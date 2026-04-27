<?php
// dashboard/api/get_unidades.php
require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/../../segmentos_helper.php';

header('Content-Type: application/json');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');

// Verificar autenticación
verificarAutenticacion();

try {
    $conn = getConnection();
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
    
    // Construir WHERE dinámicamente
    $where = [];
    $params = [];
    
    if ($busqueda !== '') {
        $where[] = "(numero_unidad LIKE :busqueda OR ruta LIKE :busqueda OR vendedor LIKE :busqueda OR placas LIKE :busqueda)";
        $params[':busqueda'] = "%{$busqueda}%";
    }
    
    if ($estado !== '') {
        $where[] = "activo = :estado";
        $params[':estado'] = $estado;
    }
    
    if ($ruta !== '') {
        $where[] = "ruta = :ruta";
        $params[':ruta'] = $ruta;
    }
    if ($tipo !== '') {
        $where[] = "tipo_unidad = :tipo";
        $params[':tipo'] = $tipo;
    }
    if ($combustible !== '') {
        $where[] = "tipo_combustible = :combustible";
        $params[':combustible'] = $combustible;
    }

    if ($cedis !== 0) {
        $where[] = "cedis = :cedis";
        $params[':cedis'] = $cedis;
    }
    
    $whereClause = count($where) > 0 ? 'WHERE ' . implode(' AND ', $where) : '';
    
    // Contar total
    $sqlCount = "SELECT COUNT(*) as total FROM unidades {$whereClause}";
    $stmtCount = $conn->prepare($sqlCount);
    foreach ($params as $key => $value) {
        $stmtCount->bindValue($key, $value);
    }
    $stmtCount->execute();
    $total = $stmtCount->fetch(PDO::FETCH_ASSOC)['total'];
    
    // Obtener unidades
    $sql = "SELECT 
                id,
                qr_code,
                numero_unidad,
                ruta,
                vendedor,
                tipo_unidad,
                tipo_combustible,
                cedis,
                placas,
                marca,
                modelo,
                capacidad_tanque,
                activo,
                fecha_registro,
                fecha_actualizacion
            FROM unidades 
            {$whereClause}
            ORDER BY numero_unidad ASC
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
