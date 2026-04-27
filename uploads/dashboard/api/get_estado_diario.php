<?php
require_once __DIR__ . '/estado_diario_common.php';

header('Content-Type: application/json');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');
verificarAutenticacion();

try {
    $conn = getConnection();
    $filtros = edGetFiltros($conn);
    $compararPor = edResolveCompararPor($filtros);
    $mesesNombre = [1 => 'Enero', 2 => 'Febrero', 3 => 'Marzo', 4 => 'Abril', 5 => 'Mayo', 6 => 'Junio', 7 => 'Julio', 8 => 'Agosto', 9 => 'Septiembre', 10 => 'Octubre', 11 => 'Noviembre', 12 => 'Diciembre'];

    $where = edBuildCargaWhere($conn, $filtros, 'c', 'u');
    $fechaExpr = $where['fecha_expr'];
    $rutaExpr = $where['ruta_expr'];

    $dimensionSql = "'total'";
    if ($compararPor === 'ruta') {
        $dimensionSql = $rutaExpr;
    } elseif ($compararPor === 'unidad') {
        $dimensionSql = "CONCAT(u.numero_unidad, ' · ', COALESCE({$rutaExpr}, 'SIN_RUTA'))";
    }

    $sql = "
        SELECT
            DATE({$fechaExpr}) AS fecha,
            {$rutaExpr} AS ruta,
            u.id AS unidad_id,
            u.numero_unidad,
            u.tipo_unidad,
            {$dimensionSql} AS dimension,
            COALESCE(SUM(c.litros_cargados), 0) AS litros,
            COALESCE(SUM(c.total_pagado), 0) AS costo,
            AVG(CASE WHEN c.precio_litro > 0 THEN c.precio_litro END) AS precio_promedio,
            COUNT(*) AS total_cargas,
            SUM(CASE WHEN COALESCE(c.es_punto_base, 0) = 1 THEN 1 ELSE 0 END) AS cargas_base,
            AVG(CASE WHEN c.rendimiento > 0 THEN c.rendimiento END) AS rendimiento_promedio,
            SUM(CASE WHEN COALESCE(c.es_punto_base, 0) = 1 THEN c.litros_cargados ELSE 0 END) AS litros_base,
            MAX(CASE WHEN COALESCE(c.es_punto_base, 0) = 1 THEN c.motivo_base ELSE NULL END) AS motivo_base,
            SUM(CASE WHEN a.id IS NOT NULL THEN 1 ELSE 0 END) AS total_alertas,
            MAX(CASE WHEN a.tipo_alerta = 'rendimiento_bajo' THEN 1 ELSE 0 END) AS flag_rendimiento_bajo,
            MAX(CASE WHEN COALESCE(c.es_punto_base, 0) = 1 AND c.motivo_base IN ('cambio_unidad', 'regreso_unidad') THEN 1 ELSE 0 END) AS flag_cambio_unidad
        FROM cargas_combustible c
        INNER JOIN unidades u ON u.id = c.unidad_id
        LEFT JOIN alertas a ON a.carga_id = c.id
        WHERE {$where['where_sql']}
        GROUP BY DATE({$fechaExpr}), ruta, u.id, u.numero_unidad, u.tipo_unidad, dimension
        ORDER BY DATE({$fechaExpr}) ASC, dimension ASC, ruta ASC, u.numero_unidad ASC
    ";

    $stmt = $conn->prepare($sql);
    $stmt->execute($where['params']);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $budgetMeta = edGetBudgetRoutes($conn, $filtros);
    $budgetMap = edGetBudgetMap($conn, $budgetMeta['routes']);
    $allDates = edEnumerateDates($filtros['desde'], $filtros['hasta']);

    $byDate = [];
    $byDateDimension = [];
    $availableRoutes = [];
    $availableUnits = [];
    $availableDimensions = [];
    $totalLitros = 0.0;
    $totalCosto = 0.0;
    $totalPresupuesto = 0.0;
    $daysWithExcess = 0;
    $daysRecovered = 0;
    $priceAccumulator = 0.0;
    $priceAccumulatorDays = 0;

    foreach ($rows as $row) {
        $fecha = (string)$row['fecha'];
        $ruta = trim((string)($row['ruta'] ?? ''));
        $dimension = trim((string)($row['dimension'] ?? 'total')) ?: 'total';
        $unidadId = (int)($row['unidad_id'] ?? 0);
        $unidadNumero = trim((string)($row['numero_unidad'] ?? ''));
        $tipoUnidad = trim((string)($row['tipo_unidad'] ?? ''));
        $litros = (float)($row['litros'] ?? 0);
        $costo = (float)($row['costo'] ?? 0);
        $precioPromedio = isset($row['precio_promedio']) ? (float)$row['precio_promedio'] : null;
        $totalCargas = (int)($row['total_cargas'] ?? 0);
        $cargasBase = (int)($row['cargas_base'] ?? 0);
        $rendimientoPromedio = isset($row['rendimiento_promedio']) ? (float)$row['rendimiento_promedio'] : null;
        $totalAlertas = (int)($row['total_alertas'] ?? 0);

        if ($ruta !== '') {
            $availableRoutes[$ruta] = true;
        }
        if ($unidadId > 0) {
            $availableUnits[$unidadId] = [
                'id' => $unidadId,
                'numero_unidad' => $unidadNumero,
                'ruta' => $ruta,
                'tipo_unidad' => $tipoUnidad,
            ];
        }
        $availableDimensions[$dimension] = true;

        if (!isset($byDate[$fecha])) {
            $byDate[$fecha] = [
                'fecha' => $fecha,
                'litros_real' => 0.0,
                'costo_real' => 0.0,
                'cargas' => 0,
                'cargas_base' => 0,
                'alertas' => 0,
                'rutas' => [],
                'unidades' => [],
                'precio_promedio_real' => null,
                'rendimiento_promedio' => null,
                'presupuesto_litros' => 0.0,
                'presupuesto_disponible' => false,
                'sin_presupuesto_rutas' => [],
                'sin_presupuesto_utilitarias' => [],
                'flags' => [
                    'cambio_unidad' => false,
                    'rendimiento_bajo' => false,
                ],
            ];
        }

        $byDate[$fecha]['litros_real'] += $litros;
        $byDate[$fecha]['costo_real'] += $costo;
        $byDate[$fecha]['cargas'] += $totalCargas;
        $byDate[$fecha]['cargas_base'] += $cargasBase;
        $byDate[$fecha]['alertas'] += $totalAlertas;
        if ($ruta !== '') {
            $byDate[$fecha]['rutas'][$ruta] = true;
        }
        if ($unidadId > 0) {
            $byDate[$fecha]['unidades'][$unidadId] = true;
        }
        if ($precioPromedio !== null && $precioPromedio > 0) {
            if ($byDate[$fecha]['precio_promedio_real'] === null) {
                $byDate[$fecha]['precio_promedio_real'] = $precioPromedio;
            } else {
                $byDate[$fecha]['precio_promedio_real'] = ($byDate[$fecha]['precio_promedio_real'] + $precioPromedio) / 2;
            }
        }
        if ($rendimientoPromedio !== null && $rendimientoPromedio > 0) {
            if ($byDate[$fecha]['rendimiento_promedio'] === null) {
                $byDate[$fecha]['rendimiento_promedio'] = $rendimientoPromedio;
            } else {
                $byDate[$fecha]['rendimiento_promedio'] = ($byDate[$fecha]['rendimiento_promedio'] + $rendimientoPromedio) / 2;
            }
        }
        if (!empty($row['flag_cambio_unidad'])) {
            $byDate[$fecha]['flags']['cambio_unidad'] = true;
        }
        if (!empty($row['flag_rendimiento_bajo'])) {
            $byDate[$fecha]['flags']['rendimiento_bajo'] = true;
        }

        $isoDow = (int)(new DateTime($fecha))->format('N') - 1;
        if ($tipoUnidad === 'utilitaria') {
            $byDate[$fecha]['sin_presupuesto_utilitarias'][$unidadId > 0 ? (string)$unidadId : $unidadNumero] = [
                'unidad_id' => $unidadId,
                'numero_unidad' => $unidadNumero,
                'litros' => $litros,
            ];
        } elseif ($ruta !== '') {
            if (isset($budgetMap[$ruta][$isoDow])) {
                $byDate[$fecha]['presupuesto_litros'] += (float)$budgetMap[$ruta][$isoDow];
                $byDate[$fecha]['presupuesto_disponible'] = true;
            } else {
                $byDate[$fecha]['sin_presupuesto_rutas'][$ruta] = true;
            }
        }

        if (!isset($byDateDimension[$fecha])) {
            $byDateDimension[$fecha] = [];
        }
        if (!isset($byDateDimension[$fecha][$dimension])) {
            $byDateDimension[$fecha][$dimension] = [
                'dimension' => $dimension,
                'litros_real' => 0.0,
                'costo_real' => 0.0,
                'cargas' => 0,
                'cargas_base' => 0,
                'presupuesto_litros' => 0.0,
                'presupuesto_disponible' => false,
                'rutas' => [],
                'unidades' => [],
            ];
        }
        $byDateDimension[$fecha][$dimension]['litros_real'] += $litros;
        $byDateDimension[$fecha][$dimension]['costo_real'] += $costo;
        $byDateDimension[$fecha][$dimension]['cargas'] += $totalCargas;
        $byDateDimension[$fecha][$dimension]['cargas_base'] += $cargasBase;
        if ($ruta !== '') {
            $byDateDimension[$fecha][$dimension]['rutas'][$ruta] = true;
        }
        if ($unidadId > 0) {
            $byDateDimension[$fecha][$dimension]['unidades'][$unidadId] = true;
        }
        if ($tipoUnidad !== 'utilitaria' && $ruta !== '' && isset($budgetMap[$ruta][$isoDow])) {
            $byDateDimension[$fecha][$dimension]['presupuesto_litros'] += (float)$budgetMap[$ruta][$isoDow];
            $byDateDimension[$fecha][$dimension]['presupuesto_disponible'] = true;
        }
    }

    $days = [];
    $runningPresupuesto = 0.0;
    $runningReal = 0.0;
    $priceFallback = null;

    foreach ($allDates as $fecha) {
        $entry = $byDate[$fecha] ?? [
            'fecha' => $fecha,
            'litros_real' => 0.0,
            'costo_real' => 0.0,
            'cargas' => 0,
            'cargas_base' => 0,
            'alertas' => 0,
            'rutas' => [],
            'unidades' => [],
            'precio_promedio_real' => null,
            'rendimiento_promedio' => null,
            'presupuesto_litros' => 0.0,
            'presupuesto_disponible' => false,
            'sin_presupuesto_rutas' => [],
            'sin_presupuesto_utilitarias' => [],
            'flags' => [
                'cambio_unidad' => false,
                'rendimiento_bajo' => false,
            ],
        ];

        $entry['rutas'] = array_values(array_keys($entry['rutas']));
        $entry['unidades'] = array_values(array_map('intval', array_keys($entry['unidades'])));
        $entry['sin_presupuesto_rutas'] = array_values(array_keys($entry['sin_presupuesto_rutas']));
        $entry['sin_presupuesto_utilitarias'] = array_values($entry['sin_presupuesto_utilitarias']);

        $entry['diferencia_litros'] = (float)$entry['litros_real'] - (float)$entry['presupuesto_litros'];
        $entry['cumplimiento_pct'] = $entry['presupuesto_litros'] > 0 ? round(($entry['litros_real'] / $entry['presupuesto_litros']) * 100, 1) : null;

        $isRouteAnomaly = !empty($entry['sin_presupuesto_rutas']);
        $hasUtilitariaInfo = !empty($entry['sin_presupuesto_utilitarias']);
        if ($isRouteAnomaly) {
            $entry['estado_visual'] = 'sin-presupuesto-ruta';
        } elseif ($entry['presupuesto_litros'] <= 0 && $hasUtilitariaInfo) {
            $entry['estado_visual'] = 'sin-presupuesto-utilitaria';
        } elseif ($entry['diferencia_litros'] > 0.01) {
            $entry['estado_visual'] = $entry['diferencia_litros'] > max(20, $entry['presupuesto_litros'] * 0.1) ? 'exceso-alto' : 'exceso';
        } elseif ($entry['diferencia_litros'] < -0.01) {
            $entry['estado_visual'] = 'ahorro';
        } elseif ($entry['litros_real'] > 0) {
            $entry['estado_visual'] = 'en-meta';
        } else {
            $entry['estado_visual'] = 'sin-movimiento';
        }

        if ($entry['precio_promedio_real'] !== null && $entry['precio_promedio_real'] > 0) {
            $priceFallback = $entry['precio_promedio_real'];
            $priceAccumulator += $entry['precio_promedio_real'];
            $priceAccumulatorDays++;
        }
        $entry['precio_promedio_real'] = $entry['precio_promedio_real'] !== null
            ? round($entry['precio_promedio_real'], 2)
            : ($priceFallback !== null ? round($priceFallback, 2) : null);

        $runningPresupuesto += (float)$entry['presupuesto_litros'];
        $runningReal += (float)$entry['litros_real'];
        $entry['acumulado'] = [
            'presupuesto_litros' => round($runningPresupuesto, 2),
            'litros_real' => round($runningReal, 2),
            'diferencia_litros' => round($runningReal - $runningPresupuesto, 2),
        ];

        $remainingDates = array_values(array_filter($allDates, static fn($d) => $d > $fecha));
        $remainingBudget = 0.0;
        foreach ($remainingDates as $futureDate) {
            $future = $byDate[$futureDate] ?? null;
            if ($future && isset($future['presupuesto_litros'])) {
                $remainingBudget += (float)$future['presupuesto_litros'];
            } else {
                $isoDow = (int)(new DateTime($futureDate))->format('N') - 1;
                foreach ($budgetMeta['routes'] as $rutaBudget) {
                    if (isset($budgetMap[$rutaBudget][$isoDow])) {
                        $remainingBudget += (float)$budgetMap[$rutaBudget][$isoDow];
                    }
                }
            }
        }
        $daysRemaining = count($remainingDates);
        $remainingAllowance = $remainingBudget - max(0, $entry['acumulado']['diferencia_litros']);
        $targetDaily = $daysRemaining > 0 ? ($remainingAllowance / $daysRemaining) : null;
        $recentAvg = null;
        $recentWindow = [];
        foreach ($days as $prevDay) {
            if ($prevDay['litros_real'] > 0) {
                $recentWindow[] = $prevDay['litros_real'];
            }
            if (count($recentWindow) >= 7) {
                break;
            }
        }
        if ($recentWindow) {
            $recentAvg = array_sum($recentWindow) / count($recentWindow);
        }
        $entry['recuperacion'] = [
            'dias_restantes' => $daysRemaining,
            'presupuesto_restante_litros' => round($remainingBudget, 2),
            'desviacion_acumulada_litros' => round($entry['acumulado']['diferencia_litros'], 2),
            'meta_diaria_restante_litros' => $targetDaily !== null ? round($targetDaily, 2) : null,
            'promedio_reciente_litros' => $recentAvg !== null ? round($recentAvg, 2) : null,
            'recuperable' => $targetDaily === null ? null : ($recentAvg === null ? true : ($targetDaily >= max(0, $recentAvg * 0.8))),
        ];

        if ($entry['diferencia_litros'] > 0.01) {
            $daysWithExcess++;
        } elseif ($entry['diferencia_litros'] < -0.01) {
            $daysRecovered++;
        }

        $totalLitros += (float)$entry['litros_real'];
        $totalCosto += (float)$entry['costo_real'];
        $totalPresupuesto += (float)$entry['presupuesto_litros'];

        if (!empty($byDateDimension[$fecha])) {
            foreach ($byDateDimension[$fecha] as &$detailDimension) {
                $detailDimension['rutas'] = array_values(array_keys($detailDimension['rutas']));
                $detailDimension['unidades'] = array_values(array_map('intval', array_keys($detailDimension['unidades'])));
                $detailDimension['diferencia_litros'] = round((float)$detailDimension['litros_real'] - (float)$detailDimension['presupuesto_litros'], 2);
                $detailDimension['litros_real'] = round((float)$detailDimension['litros_real'], 2);
                $detailDimension['costo_real'] = round((float)$detailDimension['costo_real'], 2);
                $detailDimension['presupuesto_litros'] = round((float)$detailDimension['presupuesto_litros'], 2);
            }
            unset($detailDimension);
        }
        $entry['comparacion'] = array_values($byDateDimension[$fecha] ?? []);

        $entry['litros_real'] = round((float)$entry['litros_real'], 2);
        $entry['costo_real'] = round((float)$entry['costo_real'], 2);
        $entry['presupuesto_litros'] = round((float)$entry['presupuesto_litros'], 2);
        $entry['diferencia_litros'] = round((float)$entry['diferencia_litros'], 2);
        if ($entry['rendimiento_promedio'] !== null) {
            $entry['rendimiento_promedio'] = round((float)$entry['rendimiento_promedio'], 2);
        }

        $days[] = $entry;
    }

    $avgPrice = $priceAccumulatorDays > 0 ? ($priceAccumulator / $priceAccumulatorDays) : null;
    $avgDaily = count($days) > 0 ? ($totalLitros / count($days)) : 0;
    $overallDelta = $totalLitros - $totalPresupuesto;
    $remainingDaysCount = 0;
    $remainingBudgetTotal = 0.0;
    $todayIso = date('Y-m-d');
    foreach ($days as $day) {
        if ($day['fecha'] > $todayIso) {
            $remainingDaysCount++;
            $remainingBudgetTotal += (float)$day['presupuesto_litros'];
        }
    }
    $neededDaily = $remainingDaysCount > 0 ? (($remainingBudgetTotal - max(0, $overallDelta)) / $remainingDaysCount) : null;

    $months = [];
    foreach ($days as $day) {
        $monthKey = substr($day['fecha'], 0, 7);
        if (!isset($months[$monthKey])) {
            [$yearMonth, $monthMonth] = array_map('intval', explode('-', $monthKey));
            $months[$monthKey] = [
                'key' => $monthKey,
                'label' => (($mesesNombre[$monthMonth] ?? $monthKey) . ' ' . $yearMonth),
                'days' => [],
            ];
        }
        $months[$monthKey]['days'][] = $day;
    }

    jsonResponse([
        'success' => true,
        'filtros' => [
            'aplicados' => $filtros,
            'comparar_resuelto' => $compararPor,
        ],
        'resumen' => [
            'litros_presupuestados' => round($totalPresupuesto, 2),
            'litros_reales' => round($totalLitros, 2),
            'desviacion_litros' => round($overallDelta, 2),
            'costo_real' => round($totalCosto, 2),
            'precio_promedio_real' => $avgPrice !== null ? round($avgPrice, 2) : null,
            'promedio_diario_litros' => round($avgDaily, 2),
            'dias_excedidos' => $daysWithExcess,
            'dias_ahorro' => $daysRecovered,
            'meta_diaria_restante_litros' => $neededDaily !== null ? round($neededDaily, 2) : null,
            'presupuesto_restante_litros' => round($remainingBudgetTotal, 2),
            'dias_restantes' => $remainingDaysCount,
        ],
        'catalogos' => [
            'rutas' => array_values(array_keys($availableRoutes)),
            'unidades' => array_values($availableUnits),
            'dimensiones' => array_values(array_keys($availableDimensions)),
        ],
        'meta' => [
            'partial_budget_reference' => !empty($budgetMeta['partial_reference']),
            'budget_routes' => $budgetMeta['routes'],
        ],
        'months' => array_values($months),
        'days' => $days,
    ]);
} catch (Throwable $e) {
    error_log('Error en get_estado_diario: ' . $e->getMessage());
    jsonResponse([
        'success' => false,
        'message' => 'Error al obtener estado diario: ' . $e->getMessage(),
    ], 500);
}
