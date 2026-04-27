<?php
header('Content-Type: application/json; charset=utf-8');
require_once '../../config.php';
require_once '../../verificar_sesion.php';
require_once '../../segmentos_helper.php';

function jsonResponse($data, $statusCode = 200) {
    http_response_code($statusCode);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

try {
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

    // Obtener datos de la última semana completa (lunes a domingo)
    $stmt = $conn->prepare("
        SELECT 
            {$rutaExpr} AS ruta,
            DAYOFWEEK({$fechaExpr}) as dia_semana,
            DAYNAME({$fechaExpr}) as nombre_dia,
            DATE({$fechaExpr}) as fecha,
            COALESCE(SUM(c.litros_cargados), 0) as total_litros,
            COALESCE(AVG(c.rendimiento), 0) as rendimiento_promedio,
            COUNT(c.id) as total_cargas,
            COALESCE(SUM(c.total_pagado), 0) as total_costo
        FROM cargas_combustible c
        JOIN unidades u ON c.unidad_id = u.id
        WHERE {$fechaExpr} >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)
          AND c.estado != 'rechazado'
                    AND {$rutaExpr} IS NOT NULL
                    AND {$rutaExpr} != ''
                    {$tipoClause}
                    {$cedisClause}
                GROUP BY {$rutaExpr}, DATE({$fechaExpr}), DAYOFWEEK({$fechaExpr})
                ORDER BY {$rutaExpr}, DATE({$fechaExpr})
    ");
        $stmt->execute(array_merge($tipoParams, $cedisParams));
    $datos = $stmt->fetchAll();

    // Obtener lista de rutas únicas
    $stmt = $conn->prepare("
                SELECT DISTINCT {$rutaExpr} AS ruta
        FROM cargas_combustible c
        JOIN unidades u ON c.unidad_id = u.id
        WHERE {$fechaExpr} >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
          AND c.estado != 'rechazado'
                    AND {$rutaExpr} IS NOT NULL
                    AND {$rutaExpr} != ''
                    {$tipoClause}
                    {$cedisClause}
                ORDER BY {$rutaExpr}
    ");
        $stmt->execute(array_merge($tipoParams, $cedisParams));
    $rutas = $stmt->fetchAll(PDO::FETCH_COLUMN);

    // Crear matriz: ruta => [dia1, dia2, ..., dia7]
    $dias = ['Domingo', 'Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado'];
    
    $matriz = [];
    foreach ($rutas as $ruta) {
        $matriz[$ruta] = array_fill(0, 7, [
            'litros' => 0,
            'rendimiento' => 0,
            'cargas' => 0,
            'costo' => 0
        ]);
    }

    // Llenar matriz con datos
    foreach ($datos as $row) {
        $ruta = $row['ruta'];
        $dia = intval($row['dia_semana']) - 1; // DAYOFWEEK devuelve 1-7 (domingo=1)
        
        if (isset($matriz[$ruta])) {
            $matriz[$ruta][$dia] = [
                'litros' => floatval($row['total_litros']),
                'rendimiento' => floatval($row['rendimiento_promedio']),
                'cargas' => intval($row['total_cargas']),
                'costo' => floatval($row['total_costo']),
                'fecha' => $row['fecha']
            ];
        }
    }

    // Calcular estadísticas para escalar colores
    $todos_litros = [];
    foreach ($matriz as $ruta_data) {
        foreach ($ruta_data as $dia_data) {
            if ($dia_data['litros'] > 0) {
                $todos_litros[] = $dia_data['litros'];
            }
        }
    }

    $stats = [
        'min_litros' => !empty($todos_litros) ? min($todos_litros) : 0,
        'max_litros' => !empty($todos_litros) ? max($todos_litros) : 0,
        'avg_litros' => !empty($todos_litros) ? array_sum($todos_litros) / count($todos_litros) : 0
    ];

    jsonResponse([
        'success' => true,
        'matriz' => $matriz,
        'rutas' => $rutas,
        'dias' => $dias,
        'stats' => $stats
    ]);

} catch (PDOException $e) {
    error_log("Error en get_heatmap_data: " . $e->getMessage());
    jsonResponse(['success' => false, 'message' => 'Error al obtener datos del heatmap'], 500);
}
?>
