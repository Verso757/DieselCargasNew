<?php
// dashboard/api/get_comparativa_consumo_semanal_unidades.php
// Devuelve consumo por unidad (litros e ingreso) de la semana actual vs la semana anterior,
// tomando como fin el 'hasta' del filtro (o fin de mes / hoy).

require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/../../segmentos_helper.php';

verificarAutenticacion();
$conn = getConnection();

function columnExists(PDO $conn, string $table, string $column): bool {
    $stmt = $conn->prepare("SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t AND COLUMN_NAME = :c");
    $stmt->execute(['t' => $table, 'c' => $column]);
    return (int)$stmt->fetchColumn() > 0;
}

function toDateTimeEnd(string $dateYmd): string {
    return $dateYmd . ' 23:59:59';
}

function shiftDateYmd(string $dateYmd, int $days): string {
    $dt = DateTime::createFromFormat('Y-m-d', $dateYmd);
    if (!$dt) return $dateYmd;
    $dt->modify(($days >= 0 ? '+' : '') . $days . ' days');
    return $dt->format('Y-m-d');
}

function mondayOfISOWeek(string $dateYmd): string {
    $dt = DateTime::createFromFormat('Y-m-d', $dateYmd);
    if (!$dt) return $dateYmd;
    // ISO-8601: N (1=Lun..7=Dom)
    $dow = (int)$dt->format('N');
    $dt->modify('-' . ($dow - 1) . ' days');
    return $dt->format('Y-m-d');
}

function daysBetweenInclusive(string $startYmd, string $endYmd): int {
    $a = DateTime::createFromFormat('Y-m-d', $startYmd);
    $b = DateTime::createFromFormat('Y-m-d', $endYmd);
    if (!$a || !$b) return 0;
    $diff = (int)$a->diff($b)->format('%r%a');
    return $diff >= 0 ? ($diff + 1) : 0;
}

try {
    $mes = isset($_GET['mes']) ? trim((string)$_GET['mes']) : null; // YYYY-MM
    $desde = isset($_GET['desde']) ? trim((string)$_GET['desde']) : null; // YYYY-MM-DD
    $hasta = isset($_GET['hasta']) ? trim((string)$_GET['hasta']) : null; // YYYY-MM-DD

    // Comparativa semana pasada: hasta hoy (mismo offset) vs semana completa
    $prevMode = isset($_GET['prev_mode']) ? trim((string)$_GET['prev_mode']) : 'hasta_hoy';
    if (!in_array($prevMode, ['hasta_hoy', 'semana_completa'], true)) {
        $prevMode = 'hasta_hoy';
    }

    // Determinar el "hasta" base
    if ($mes && preg_match('/^\d{4}-\d{2}$/', $mes)) {
        $fechaInicio = $mes . '-01';
        $fechaFin = date('Y-m-t', strtotime($fechaInicio));
        $hastaBase = $fechaFin;
    } elseif ($hasta && preg_match('/^\d{4}-\d{2}-\d{2}$/', $hasta)) {
        $hastaBase = $hasta;
    } else {
        $hastaBase = (new DateTime())->format('Y-m-d');
    }

    // Semana actual: Lunes de la semana de hastaBase -> hastaBase
    $curEnd = $hastaBase;
    $curStart = mondayOfISOWeek($curEnd);

    // Semana anterior: siempre inicia el lunes anterior
    $prevStart = shiftDateYmd($curStart, -7);

    // Fin de semana anterior:
    // - hasta_hoy: mismo offset que la semana actual (Lun..día actual)
    // - semana_completa: Lun..Dom
    if ($prevMode === 'semana_completa') {
        $prevEnd = shiftDateYmd($prevStart, 6);
    } else {
        $daysCur = daysBetweenInclusive($curStart, $curEnd);
        $offset = max(0, min(6, $daysCur - 1));
        $prevEnd = shiftDateYmd($prevStart, $offset);
    }

    $diasActual = daysBetweenInclusive($curStart, $curEnd);
    $diasAnterior = daysBetweenInclusive($prevStart, $prevEnd);

    $hasFechaCaptura = columnExists($conn, 'cargas_combustible', 'fecha_captura_dispositivo');
    $fechaExpr = $hasFechaCaptura ? 'COALESCE(c.fecha_captura_dispositivo, c.fecha_carga)' : 'c.fecha_carga';
    $rutaExpr = getRutaHistoricaExpr($conn, 'c', 'u');

    // Tipo de unidad
    $tipoUnidad = isset($_GET['tipo_unidad']) ? (string)$_GET['tipo_unidad'] : 'venta';
    $tiposValidos = ['venta', 'utilitaria', 'todas'];
    if (!in_array($tipoUnidad, $tiposValidos, true)) {
        $tipoUnidad = 'venta';
    }

    $tipoClause = $tipoUnidad !== 'todas' ? ' AND u.tipo_unidad = :tipo_unidad' : '';

    $cedis = isset($_GET['cedis']) ? (int)$_GET['cedis'] : 0;
    if (!in_array($cedis, [0, 1, 2, 3], true)) {
        $cedis = 0;
    }
    $cedisClause = $cedis !== 0 ? ' AND u.cedis = :cedis' : '';

    // Traer rutas con consumos agregados por periodos (incluye 0)
    // Nota: Algunos entornos con PDO (emulación OFF) fallan si se repite el mismo placeholder
    // nombrado varias veces. Por compatibilidad, usamos placeholders únicos.
    $sql = "
        SELECT
            {$rutaExpr} AS ruta,
            COALESCE(SUM(CASE WHEN {$fechaExpr} BETWEEN :cur_start_1 AND :cur_end_1 THEN c.litros_cargados ELSE 0 END), 0) AS litros_actual,
            COALESCE(SUM(CASE WHEN {$fechaExpr} BETWEEN :cur_start_2 AND :cur_end_2 THEN c.total_pagado ELSE 0 END), 0) AS costo_actual,
            COALESCE(SUM(CASE WHEN {$fechaExpr} BETWEEN :prev_start_1 AND :prev_end_1 THEN c.litros_cargados ELSE 0 END), 0) AS litros_prev,
            COALESCE(SUM(CASE WHEN {$fechaExpr} BETWEEN :prev_start_2 AND :prev_end_2 THEN c.total_pagado ELSE 0 END), 0) AS costo_prev
        FROM unidades u
        LEFT JOIN cargas_combustible c
               ON c.unidad_id = u.id
              AND (c.estado IS NULL OR c.estado != 'rechazado')
              AND {$fechaExpr} BETWEEN :prev_start_join AND :cur_end_join
        WHERE u.activo = 1
        {$tipoClause}
        {$cedisClause}
        GROUP BY {$rutaExpr}
        ORDER BY {$rutaExpr} ASC
    ";

    $stmt = $conn->prepare($sql);
    $curEndTs = toDateTimeEnd($curEnd);
    $prevEndTs = toDateTimeEnd($prevEnd);

    $params = [
        'cur_start_1' => $curStart,
        'cur_end_1' => $curEndTs,
        'cur_start_2' => $curStart,
        'cur_end_2' => $curEndTs,
        'prev_start_1' => $prevStart,
        'prev_end_1' => $prevEndTs,
        'prev_start_2' => $prevStart,
        'prev_end_2' => $prevEndTs,
        'prev_start_join' => $prevStart,
        'cur_end_join' => $curEndTs,
    ];
    if ($tipoUnidad !== 'todas') {
        $params['tipo_unidad'] = $tipoUnidad;
    }
    if ($cedis !== 0) {
        $params['cedis'] = $cedis;
    }

    $stmt->execute($params);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    jsonResponse([
        'success' => true,
        'rango_actual' => ['desde' => $curStart, 'hasta' => $curEnd, 'dias' => $diasActual],
        'rango_anterior' => ['desde' => $prevStart, 'hasta' => $prevEnd, 'dias' => $diasAnterior, 'modo' => $prevMode],
        'tipo_unidad' => $tipoUnidad,
        'rutas' => $rows,
    ]);
} catch (Exception $ex) {
    jsonResponse(['success' => false, 'message' => 'Error: ' . $ex->getMessage()], 500);
}
