<?php
// dashboard/api/get_comparativa_presupuesto_ruta.php
require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/../../segmentos_helper.php';

header('Content-Type: application/json');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');
verificarAutenticacion();

$conn = getConnection();

$filtroMes = isset($_GET['mes']) ? $_GET['mes'] : null;
$desde = isset($_GET['desde']) ? $_GET['desde'] : null;
$hasta = isset($_GET['hasta']) ? $_GET['hasta'] : null;

$tipoUnidad = isset($_GET['tipo_unidad']) ? (string)$_GET['tipo_unidad'] : 'venta';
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
$cedisParams = $cedis !== 0 ? ['cedis' => $cedis] : [];

try {
    $rutaExpr = getRutaHistoricaExpr($conn, 'c', 'u');
    $joinOperativaHistorica = getUnidadOperativaHistoricaJoin('c', 'u', 'uoh');
    // Rango por defecto: mes actual
    if ($filtroMes) {
        $fechaInicio = $filtroMes . '-01 00:00:00';
        $fechaFin = date('Y-m-t 23:59:59', strtotime($filtroMes . '-01'));
    } elseif ($desde && $hasta) {
        $fechaInicio = $desde . ' 00:00:00';
        $fechaFin = $hasta . ' 23:59:59';
    } else {
        $fechaInicio = date('Y-m-01 00:00:00');
        $fechaFin = date('Y-m-t 23:59:59');
    }

    // Nota: el filtro por CEDIS en Presupuestos se basa en el catálogo de rutas (ownership)
    // para evitar que datos históricos de cedis/unidad “cuelen” rutas en fechas antiguas.
    $rutasClause = '';
    $rutasParams = [];
    $rutasCatalogo = [];
    if ($cedis !== 0) {
        $rutasCatalogo = getRutasCatalogo($conn, $cedis);
        if (!empty($rutasCatalogo)) {
            $placeholders = [];
            foreach ($rutasCatalogo as $idx => $ruta) {
                $ph = ':ruta' . $idx;
                $placeholders[] = $ph;
                $rutasParams[$ph] = $ruta;
            }
            $rutasClause = " AND {$rutaExpr} IN (" . implode(', ', $placeholders) . ")";
        } else {
            $rutasClause = ' AND 1=0';
        }
    }

    // 1) Litros reales por ruta y día de semana (0=Lun..6=Dom) + rendimiento
    // Usamos el rendimiento ya calculado en la tabla, filtrando valores anómalos
    // Un rendimiento > 10 km/L es sospechoso (probablemente se olvidó una carga)
    $estadoClause = "(c.estado IS NULL OR c.estado != 'rechazado')";
    if (isset($_GET['severidad']) && $_GET['severidad'] === 'estricta') {
        $estadoClause .= " AND (c.observaciones IS NOT NULL AND (c.observaciones LIKE '%[IMPORTADO GASOLINERA]%' OR c.observaciones LIKE '%[IMPORTADO EXCEL]%'))";
    }

    $stmt = $conn->prepare("
        SELECT
            {$rutaExpr} AS ruta,
            WEEKDAY(COALESCE(c.fecha_captura_dispositivo, c.fecha_carga)) AS dia_semana,
            COALESCE(SUM(c.litros_cargados), 0) AS litros_cargados,
            COUNT(DISTINCT DATE(COALESCE(c.fecha_captura_dispositivo, c.fecha_carga))) AS dias_operados,
            COALESCE(SUM(CASE WHEN c.rendimiento <= 10 THEN c.diferencia_km ELSE 0 END), 0) AS km_validos,
            COALESCE(SUM(CASE WHEN c.rendimiento <= 10 THEN c.litros_cargados ELSE 0 END), 0) AS litros_validos,
            AVG(CASE WHEN c.rendimiento > 0 AND c.rendimiento <= 10 THEN c.rendimiento ELSE NULL END) AS rendimiento_promedio,
            COUNT(*) AS total_cargas,
            SUM(CASE WHEN c.rendimiento > 10 THEN 1 ELSE 0 END) AS cargas_anomalas
                FROM cargas_combustible c
                INNER JOIN unidades u ON u.id = c.unidad_id
                {$joinOperativaHistorica}
        WHERE COALESCE(c.fecha_captura_dispositivo, c.fecha_carga) BETWEEN :inicio AND :fin
                    AND {$estadoClause}
                    AND WEEKDAY(COALESCE(c.fecha_captura_dispositivo, c.fecha_carga)) BETWEEN 0 AND 6
                    {$tipoClause}
                    {$rutasClause}
        GROUP BY {$rutaExpr}, WEEKDAY(COALESCE(c.fecha_captura_dispositivo, c.fecha_carga))
    ");
        $stmt->execute(array_merge(['inicio' => $fechaInicio, 'fin' => $fechaFin], $tipoParams, $rutasParams));
    $actuales = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // 1.1) Calcular precio promedio de las cargas en este período
    $stmtPrecio = $conn->prepare("
        SELECT AVG(c.precio_litro) AS precio_promedio
        FROM cargas_combustible c
        INNER JOIN unidades u ON u.id = c.unidad_id
        {$joinOperativaHistorica}
        WHERE COALESCE(c.fecha_captura_dispositivo, c.fecha_carga) BETWEEN :inicio AND :fin
          AND {$estadoClause}
          AND c.precio_litro > 0
            AND WEEKDAY(COALESCE(c.fecha_captura_dispositivo, c.fecha_carga)) BETWEEN 0 AND 6
          {$tipoClause}
                    {$rutasClause}
    ");
                $stmtPrecio->execute(array_merge(['inicio' => $fechaInicio, 'fin' => $fechaFin], $tipoParams, $rutasParams));
    $precioData = $stmtPrecio->fetch(PDO::FETCH_ASSOC);
    $precioPromedio = $precioData && $precioData['precio_promedio'] ? (float)$precioData['precio_promedio'] : 24.50;

    // 2) Presupuestos (si no existe la tabla, devolvemos error claro)
    if ($cedis !== 0) {
            if (!empty($rutasCatalogo)) {
                $stmt = $conn->prepare("
                    SELECT ruta, dia_semana, litros_presupuesto
                    FROM presupuestos_ruta_semanal
                    WHERE activo = 1
                      AND ruta IN (" . implode(', ', array_keys($rutasParams)) . ")
                ");
                $stmt->execute($rutasParams);
            } else {
                $stmt = $conn->prepare("SELECT ruta, dia_semana, litros_presupuesto FROM presupuestos_ruta_semanal WHERE 1 = 0");
                $stmt->execute();
            }
    } else {
        $stmt = $conn->prepare("
            SELECT ruta, dia_semana, litros_presupuesto
            FROM presupuestos_ruta_semanal
            WHERE activo = 1
        ");
        $stmt->execute();
    }
    $presupuestos = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Merge por clave ruta|dia
    $map = [];

    foreach ($actuales as $row) {
        $ruta = (string)($row['ruta'] ?? '');
        $dia = (int)($row['dia_semana'] ?? 0);
        $key = $ruta . '|' . $dia;
        $litros = (float)($row['litros_cargados'] ?? 0);
        // Usamos el rendimiento promedio filtrado (sin anomalías)
        $rendimiento = isset($row['rendimiento_promedio']) ? round((float)$row['rendimiento_promedio'], 2) : null;
        $anomalas = (int)($row['cargas_anomalas'] ?? 0);
        
        $map[$key] = [
            'ruta' => $ruta,
            'dia_semana' => $dia,
            'litros_cargados' => $litros,
            'rendimiento' => $rendimiento,
            'total_cargas' => (int)($row['total_cargas'] ?? 0),
            'cargas_anomalas' => $anomalas,
            'dias_operados' => (int)($row['dias_operados'] ?? 0),
            'litros_presupuesto' => null,
        ];
    }

    foreach ($presupuestos as $row) {
        $ruta = (string)($row['ruta'] ?? '');
        $dia = (int)($row['dia_semana'] ?? 0);
        $key = $ruta . '|' . $dia;
        if (!isset($map[$key])) {
            $map[$key] = [
                'ruta' => $ruta,
                'dia_semana' => $dia,
                'litros_cargados' => 0.0,
                'rendimiento' => null,
                'total_cargas' => 0,
                'cargas_anomalas' => 0,
                'dias_operados' => 0,
                'litros_presupuesto' => null,
            ];
        }
        $map[$key]['litros_presupuesto'] = (float)($row['litros_presupuesto'] ?? 0);
    }

    $diasNombre = [
        0 => 'Lunes',
        1 => 'Martes',
        2 => 'Miércoles',
        3 => 'Jueves',
        4 => 'Viernes',
        5 => 'Sábado',
        6 => 'Domingo',
    ];

    $filas = array_values($map);
    foreach ($filas as &$f) {
        $f['dia_nombre'] = $diasNombre[$f['dia_semana']] ?? 'N/A';
        if ($f['litros_presupuesto'] === null) {
            $f['diferencia_litros'] = null;
        } else {
            // Diferencia = Presupuesto - Real (positivo = faltó, negativo = excedió)
            $f['diferencia_litros'] = (float)$f['litros_presupuesto'] - (float)$f['litros_cargados'];
        }
    }
    unset($f);

    usort($filas, function ($a, $b) {
        $r = strcmp((string)$a['ruta'], (string)$b['ruta']);
        if ($r !== 0) return $r;
        return ((int)$a['dia_semana']) <=> ((int)$b['dia_semana']);
    });

    jsonResponse([
        'success' => true,
        'rango' => [
            'inicio' => $fechaInicio,
            'fin' => $fechaFin,
        ],
        'precio_promedio' => round($precioPromedio, 2),
        'filas' => $filas,
    ]);
} catch (PDOException $e) {
    // Si la tabla no existe aún
    if (stripos($e->getMessage(), 'presupuestos_ruta_semanal') !== false) {
        jsonResponse([
            'success' => false,
            'message' => 'Falta crear la tabla de presupuestos (presupuestos_ruta_semanal).',
        ], 500);
    }

    jsonResponse([
        'success' => false,
        'message' => 'Error al obtener comparativa: ' . $e->getMessage(),
    ], 500);
} catch (Exception $e) {
    jsonResponse([
        'success' => false,
        'message' => 'Error al obtener comparativa: ' . $e->getMessage(),
    ], 500);
}
