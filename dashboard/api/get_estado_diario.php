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
            COUNT(DISTINCT c.id) AS total_cargas,
            SUM(CASE WHEN COALESCE(c.es_punto_base, 0) = 1 THEN 1 ELSE 0 END) AS cargas_base,
            AVG(CASE WHEN c.rendimiento > 0 THEN c.rendimiento END) AS rendimiento_promedio,
            SUM(CASE WHEN COALESCE(c.es_punto_base, 0) = 1 THEN c.litros_cargados ELSE 0 END) AS litros_base,
            MAX(CASE WHEN COALESCE(c.es_punto_base, 0) = 1 THEN c.motivo_base ELSE NULL END) AS motivo_base,
            COALESCE(SUM(COALESCE(a.total_alertas, 0)), 0) AS total_alertas,
            MAX(COALESCE(a.flag_rendimiento_bajo, 0)) AS flag_rendimiento_bajo,
            MAX(CASE WHEN COALESCE(c.es_punto_base, 0) = 1 AND c.motivo_base IN ('cambio_unidad', 'regreso_unidad') THEN 1 ELSE 0 END) AS flag_cambio_unidad
        FROM cargas_combustible c
        INNER JOIN unidades u ON u.id = c.unidad_id
        LEFT JOIN (
            SELECT
                carga_id,
                COUNT(*) AS total_alertas,
                MAX(CASE WHEN tipo_alerta = 'rendimiento_bajo' THEN 1 ELSE 0 END) AS flag_rendimiento_bajo
            FROM alertas
            GROUP BY carga_id
        ) a ON a.carga_id = c.id
        WHERE {$where['where_sql']}
        GROUP BY DATE({$fechaExpr}), ruta, u.id, u.numero_unidad, u.tipo_unidad, dimension
        ORDER BY DATE({$fechaExpr}) ASC, dimension ASC, ruta ASC, u.numero_unidad ASC
    ";

    $stmt = $conn->prepare($sql);
    $stmt->execute($where['params']);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $budgetMeta = edGetBudgetRoutes($conn, $filtros);
    $budgetMap = edGetBudgetMap($conn, $budgetMeta['routes']);
    // Ensure we capture DISTINCT operated routes per date (non-utilitarias)
    // This avoids losing routes when aggregation collapses multiple cargas
    // into a single row (e.g., same unidad with cargas on different rutas).
    $distinctRoutesByDate = [];
    try {
        $distinctSql = "SELECT DATE({$fechaExpr}) AS fecha, COALESCE(c.ruta_capturada, u.ruta) AS ruta
            FROM cargas_combustible c
            JOIN unidades u ON u.id = c.unidad_id
            WHERE {$where['where_sql']} AND COALESCE(u.tipo_unidad, '') <> 'utilitaria' AND COALESCE(c.ruta_capturada, u.ruta) IS NOT NULL AND COALESCE(c.ruta_capturada, u.ruta) != ''
            GROUP BY DATE({$fechaExpr}), ruta";
        $distinctStmt = $conn->prepare($distinctSql);
        $distinctStmt->execute($where['params']);
        foreach ($distinctStmt->fetchAll(PDO::FETCH_ASSOC) as $dr) {
            $f = (string)($dr['fecha'] ?? '');
            $r = trim((string)($dr['ruta'] ?? ''));
            if ($f === '' || $r === '') continue;
            if (!isset($distinctRoutesByDate[$f])) $distinctRoutesByDate[$f] = [];
            $distinctRoutesByDate[$f][$r] = true;
        }
    } catch (Throwable $e) {
        error_log('edDistinctRoutes error: ' . $e->getMessage());
        $distinctRoutesByDate = [];
    }
    $allDates = edEnumerateDates($filtros['desde'], $filtros['hasta']);

    $byDate = [];
    $byDateDimension = [];
    $byDateRoute = [];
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

    $isoDowCache = [];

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

        if (!isset($isoDowCache[$fecha])) {
            $isoDowCache[$fecha] = (int)(new DateTime($fecha))->format('N') - 1;
        }
        $isoDowRow = $isoDowCache[$fecha];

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
                'rutas_budget' => [],
                'unidades' => [],
                'precio_promedio_real' => null,
                'rendimiento_promedio' => null,
                'presupuesto_litros' => 0.0,
                'presupuesto_disponible' => false,
                'sin_presupuesto_rutas' => [],
                'sin_presupuesto_utilitarias' => [],
                'rutas_cambio_unidad' => [],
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
            if ($tipoUnidad !== 'utilitaria') {
                $byDate[$fecha]['rutas_budget'][$ruta] = true;
            }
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
            if ($ruta !== '') {
                $byDate[$fecha]['rutas_cambio_unidad'][$ruta] = true;
            }
        }
        if (!empty($row['flag_rendimiento_bajo'])) {
            $byDate[$fecha]['flags']['rendimiento_bajo'] = true;
        }

        if ($tipoUnidad === 'utilitaria') {
            $byDate[$fecha]['sin_presupuesto_utilitarias'][$unidadId > 0 ? (string)$unidadId : $unidadNumero] = [
                'unidad_id' => $unidadId,
                'numero_unidad' => $unidadNumero,
                'litros' => $litros,
            ];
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
                'rutas_budget' => [],
                'unidades' => [],
            ];
        }
        $byDateDimension[$fecha][$dimension]['litros_real'] += $litros;
        $byDateDimension[$fecha][$dimension]['costo_real'] += $costo;
        $byDateDimension[$fecha][$dimension]['cargas'] += $totalCargas;
        $byDateDimension[$fecha][$dimension]['cargas_base'] += $cargasBase;
        if ($ruta !== '') {
            $byDateDimension[$fecha][$dimension]['rutas'][$ruta] = true;
            if ($tipoUnidad !== 'utilitaria') {
                $byDateDimension[$fecha][$dimension]['rutas_budget'][$ruta] = true;
            }
        }
        if ($unidadId > 0) {
            $byDateDimension[$fecha][$dimension]['unidades'][$unidadId] = true;
        }
        // Presupuesto por dimensión se calcula después (por ruta única), para evitar duplicarlo por unidad.

        if ($ruta !== '' && $tipoUnidad !== 'utilitaria') {
            if (!isset($byDateRoute[$fecha])) {
                $byDateRoute[$fecha] = [];
            }
            if (!isset($byDateRoute[$fecha][$ruta])) {
                $byDateRoute[$fecha][$ruta] = [
                    'ruta' => $ruta,
                    'litros_real' => 0.0,
                    'costo_real' => 0.0,
                    'cargas' => 0,
                    'unidades' => [],
                    'presupuesto_litros' => isset($budgetMap[$ruta][$isoDowRow]) ? (float)$budgetMap[$ruta][$isoDowRow] : 0.0,
                    'presupuesto_disponible' => isset($budgetMap[$ruta][$isoDowRow]),
                ];
            }

            $byDateRoute[$fecha][$ruta]['litros_real'] += $litros;
            $byDateRoute[$fecha][$ruta]['costo_real'] += $costo;
            $byDateRoute[$fecha][$ruta]['cargas'] += $totalCargas;
            if ($unidadId > 0) {
                $byDateRoute[$fecha][$ruta]['unidades'][$unidadId] = true;
            }
        }
    }

    $days = [];
    $runningPresupuesto = 0.0;
    $runningReal = 0.0;
    $runningDifferenceCost = 0.0;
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
            'rutas_budget' => [],
            'unidades' => [],
            'precio_promedio_real' => null,
            'rendimiento_promedio' => null,
            'presupuesto_litros' => 0.0,
            'presupuesto_disponible' => false,
            'sin_presupuesto_rutas' => [],
            'sin_presupuesto_utilitarias' => [],
            'rutas_cambio_unidad' => [],
            'flags' => [
                'cambio_unidad' => false,
                'rendimiento_bajo' => false,
            ],
        ];

        $entry['rutas'] = array_values(array_keys($entry['rutas']));
        $entryRoutesBudget = array_values(array_keys($entry['rutas_budget'] ?? []));
        $entry['unidades'] = array_values(array_map('intval', array_keys($entry['unidades'])));
        // Merge distinct operated routes for this date to avoid missing routes
        // when aggregation collapsed cargas into a single ruta for a unidad.
        if (!empty($distinctRoutesByDate[$fecha])) {
            foreach (array_keys($distinctRoutesByDate[$fecha]) as $dr) {
                $entry['rutas_budget'][$dr] = true;
            }
            $entryRoutesBudget = array_values(array_keys($entry['rutas_budget'] ?? []));
        }
        // Presupuesto "operado": rutas únicas observadas en cargas (no por unidad)
        $isoDow = (int)(new DateTime($fecha))->format('N') - 1;
        $presupuestoDia = 0.0;
        $presupuestoDisponible = false;
        $sinPresupuestoRutas = [];
        foreach ($entryRoutesBudget as $rutaBudget) {
            if (isset($budgetMap[$rutaBudget][$isoDow])) {
                $presupuestoDia += (float)$budgetMap[$rutaBudget][$isoDow];
                $presupuestoDisponible = true;
            } else {
                $sinPresupuestoRutas[$rutaBudget] = true;
            }
        }

        // Presupuesto "plan": referencia completa del filtro (aunque no haya cargas)
        $presupuestoPlanDia = 0.0;
        foreach ($budgetMeta['routes'] as $rutaPlan) {
            if (isset($budgetMap[$rutaPlan][$isoDow])) {
                $presupuestoPlanDia += (float)$budgetMap[$rutaPlan][$isoDow];
            }
        }
        $entry['presupuesto_litros'] = $presupuestoDia;
        $entry['presupuesto_plan_litros'] = round($presupuestoPlanDia, 2);
        $entry['presupuesto_disponible'] = $presupuestoDisponible;
        $entry['sin_presupuesto_rutas'] = array_values(array_keys($sinPresupuestoRutas));
        $entry['sin_presupuesto_utilitarias'] = array_values($entry['sin_presupuesto_utilitarias']);
        $entry['rutas_cambio_unidad'] = array_values(array_keys($entry['rutas_cambio_unidad']));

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
        $entry['costo_diferencia_estimado'] = $entry['precio_promedio_real'] !== null
            ? round((float)$entry['diferencia_litros'] * (float)$entry['precio_promedio_real'], 2)
            : null;

        $runningPresupuesto += (float)$entry['presupuesto_litros'];
        $runningReal += (float)$entry['litros_real'];
        $runningDifferenceCost += (float)($entry['costo_diferencia_estimado'] ?? 0);
        $entry['acumulado'] = [
            'presupuesto_litros' => round($runningPresupuesto, 2),
            'litros_real' => round($runningReal, 2),
            'diferencia_litros' => round($runningReal - $runningPresupuesto, 2),
            'costo_diferencia_estimado' => round($runningDifferenceCost, 2),
        ];

        $remainingDates = array_values(array_filter($allDates, static fn($d) => $d > $fecha));
        $remainingBudget = 0.0;
        foreach ($remainingDates as $futureDate) {
            $future = $byDate[$futureDate] ?? null;
            // Preferir presupuesto planificado si existe (evita 0.00 en días sin cargas)
            $planned = null;
            if ($future && isset($future['presupuesto_plan_litros'])) {
                $planned = (float)$future['presupuesto_plan_litros'];
            }
            if ($planned !== null && $planned > 0) {
                $remainingBudget += $planned;
                continue;
            }

            $isoDow = (int)(new DateTime($futureDate))->format('N') - 1;
            foreach ($budgetMeta['routes'] as $rutaBudget) {
                if (isset($budgetMap[$rutaBudget][$isoDow])) {
                    $remainingBudget += (float)$budgetMap[$rutaBudget][$isoDow];
                }
            }
        }
        $daysRemaining = count($remainingDates);
        $remainingAllowance = $remainingBudget - max(0, $entry['acumulado']['diferencia_litros']);
        $targetDailyRaw = $daysRemaining > 0 ? ($remainingAllowance / $daysRemaining) : null;
        $targetDaily = $targetDailyRaw !== null ? max(0, $targetDailyRaw) : null;
        $deficitIrrecuperable = $remainingAllowance < 0 ? abs($remainingAllowance) : 0.0;
        $recentAvg = null;
        $recentWindow = array_slice(array_values(array_filter(
            array_map(static fn(array $prevDay): float => (float)($prevDay['litros_real'] ?? 0), $days),
            static fn(float $litros): bool => $litros > 0
        )), -7);
        if ($recentWindow) {
            $recentAvg = array_sum($recentWindow) / count($recentWindow);
        }
        $recuperable = null;
        if ($targetDaily !== null) {
            if ($remainingAllowance < 0) {
                $recuperable = false;
            } else {
                $recuperable = $recentAvg === null ? true : ($targetDaily >= max(0, $recentAvg * 0.8));
            }
        }

        $entry['recuperacion'] = [
            'dias_restantes' => $daysRemaining,
            'presupuesto_restante_litros' => round($remainingBudget, 2),
            'desviacion_acumulada_litros' => round($entry['acumulado']['diferencia_litros'], 2),
            'meta_diaria_restante_litros' => $targetDaily !== null ? round($targetDaily, 2) : null,
            'meta_diaria_raw_litros' => $targetDailyRaw !== null ? round($targetDailyRaw, 2) : null,
            'deficit_irrecuperable_litros' => round($deficitIrrecuperable, 2),
            'promedio_reciente_litros' => $recentAvg !== null ? round($recentAvg, 2) : null,
            'recuperable' => $recuperable,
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
                $dimRoutesBudget = array_values(array_keys($detailDimension['rutas_budget'] ?? []));
                $detailDimension['unidades'] = array_values(array_map('intval', array_keys($detailDimension['unidades'])));
                $dimPres = 0.0;
                $dimDisponible = false;
                foreach ($dimRoutesBudget as $dimRuta) {
                    if (isset($budgetMap[$dimRuta][$isoDow])) {
                        $dimPres += (float)$budgetMap[$dimRuta][$isoDow];
                        $dimDisponible = true;
                    }
                }
                $detailDimension['presupuesto_litros'] = $dimPres;
                $detailDimension['presupuesto_disponible'] = $dimDisponible;
                $detailDimension['diferencia_litros'] = round((float)$detailDimension['litros_real'] - (float)$detailDimension['presupuesto_litros'], 2);
                $detailDimension['litros_real'] = round((float)$detailDimension['litros_real'], 2);
                $detailDimension['costo_real'] = round((float)$detailDimension['costo_real'], 2);
                $detailDimension['presupuesto_litros'] = round((float)$detailDimension['presupuesto_litros'], 2);
            }
            unset($detailDimension);
        }
        $entry['comparacion'] = array_values($byDateDimension[$fecha] ?? []);

        $entry['rutas_detalle'] = [];
        $entry['top_exceso_rutas'] = [];
        if (!empty($byDateRoute[$fecha])) {
            foreach ($byDateRoute[$fecha] as $rutaDetalle) {
                $rutaDetalle['unidades'] = array_values(array_map('intval', array_keys($rutaDetalle['unidades'])));
                $rutaDetalle['litros_real'] = round((float)$rutaDetalle['litros_real'], 2);
                $rutaDetalle['costo_real'] = round((float)$rutaDetalle['costo_real'], 2);
                $rutaDetalle['presupuesto_litros'] = round((float)$rutaDetalle['presupuesto_litros'], 2);
                $rutaDetalle['diferencia_litros'] = round((float)$rutaDetalle['litros_real'] - (float)$rutaDetalle['presupuesto_litros'], 2);
                $entry['rutas_detalle'][] = $rutaDetalle;
            }

            usort($entry['rutas_detalle'], static function (array $a, array $b): int {
                if (($b['diferencia_litros'] ?? 0) === ($a['diferencia_litros'] ?? 0)) {
                    return strnatcasecmp((string)($a['ruta'] ?? ''), (string)($b['ruta'] ?? ''));
                }
                return ($b['diferencia_litros'] <=> $a['diferencia_litros']);
            });

            $entry['top_exceso_rutas'] = array_values(array_slice(array_filter(
                $entry['rutas_detalle'],
                static fn(array $rutaDetalle): bool => !empty($rutaDetalle['presupuesto_disponible']) && (float)($rutaDetalle['diferencia_litros'] ?? 0) > 0
            ), 0, 3));
        }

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
    $overallDeltaCost = round($runningDifferenceCost, 2);
    $remainingDaysCount = 0;
    $remainingBudgetTotal = 0.0;
    $todayIso = date('Y-m-d');
    foreach ($days as $day) {
        if ($day['fecha'] > $todayIso) {
            $remainingDaysCount++;
            if (isset($day['presupuesto_plan_litros']) && (float)$day['presupuesto_plan_litros'] > 0) {
                $remainingBudgetTotal += (float)$day['presupuesto_plan_litros'];
                continue;
            }
            $isoDow = (int)(new DateTime($day['fecha']))->format('N') - 1;
            foreach ($budgetMeta['routes'] as $rutaBudget) {
                if (isset($budgetMap[$rutaBudget][$isoDow])) {
                    $remainingBudgetTotal += (float)$budgetMap[$rutaBudget][$isoDow];
                }
            }
        }
    }
    $neededDailyRaw = $remainingDaysCount > 0 ? (($remainingBudgetTotal - max(0, $overallDelta)) / $remainingDaysCount) : null;
    $neededDaily = $neededDailyRaw !== null ? max(0, $neededDailyRaw) : null;

    $rutasCatalogo = edGetCatalogRoutes($conn, $filtros);
    $unidadesCatalogo = edGetCatalogUnits($conn, $filtros);

    $dimensionesCatalogo = array_values(array_keys($availableDimensions));
    if ($compararPor === 'ruta') {
        sort($dimensionesCatalogo, SORT_NATURAL | SORT_FLAG_CASE);
    } elseif ($compararPor === 'unidad') {
        rsort($dimensionesCatalogo, SORT_NATURAL | SORT_FLAG_CASE);
    }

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
            'desviacion_costo_estimado' => $overallDeltaCost,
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
            'rutas' => $rutasCatalogo,
            'unidades' => $unidadesCatalogo,
            'dimensiones' => $dimensionesCatalogo,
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
