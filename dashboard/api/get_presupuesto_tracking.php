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
    $fechaExpr = "COALESCE(fecha_captura_dispositivo, fecha_carga)";
    $joinOperativaHistorica = getUnidadOperativaHistoricaJoin('c', 'u', 'uoh');
    $cedisExprHistorico = getUnidadCedisHistoricoExpr('u', 'uoh');
    $mesActual = date('Y-m');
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
    $cedisClause = $cedis !== 0 ? " AND {$cedisExprHistorico} = :cedis" : '';
    $cedisParams = $cedis !== 0 ? ['cedis' => $cedis] : [];

    // Total gastado este mes
        $stmt = $conn->prepare("
                SELECT COALESCE(SUM(c.total_pagado), 0) as total_gastado
                FROM cargas_combustible c
                JOIN unidades u ON c.unidad_id = u.id
                {$joinOperativaHistorica}
                WHERE DATE_FORMAT({$fechaExpr}, '%Y-%m') = :mes
                    AND c.estado != 'rechazado'
                    {$tipoClause}
                    {$cedisClause}
        ");
        $stmt->execute(array_merge(['mes' => $mesActual], $tipoParams, $cedisParams));
    $gastado = (float) $stmt->fetch()['total_gastado'];

    // Presupuesto total del mes (suma de todas las rutas)
    if ($cedis !== 0) {
        $rutasCatalogo = getRutasCatalogo($conn, $cedis);
        if (!empty($rutasCatalogo)) {
            $placeholders = [];
            $bind = [];
            foreach ($rutasCatalogo as $idx => $ruta) {
                $ph = ':ruta' . $idx;
                $placeholders[] = $ph;
                $bind[$ph] = $ruta;
            }
            $stmt = $conn->prepare(" 
                SELECT COALESCE(SUM(p.presupuesto), 0) as total_presupuesto
                FROM presupuestos_ruta_semanal p
                WHERE p.anio = YEAR(CURDATE())
                  AND p.mes = MONTH(CURDATE())
                  AND p.ruta IN (" . implode(', ', $placeholders) . ")
            ");
            $stmt->execute($bind);
        } else {
            $stmt = $conn->query("SELECT 0 as total_presupuesto");
        }
    } else {
        $stmt = $conn->prepare(" 
            SELECT COALESCE(SUM(presupuesto), 0) as total_presupuesto
            FROM presupuestos_ruta_semanal
            WHERE anio = YEAR(CURDATE())
              AND mes = MONTH(CURDATE())
        ");
        $stmt->execute();
    }
    $presupuesto = (float) $stmt->fetch()['total_presupuesto'];

    // Si no hay presupuesto definido, estimamos basándonos en mes anterior
    if ($presupuesto == 0) {
        $mesAnterior = date('Y-m', strtotime('-1 month'));
                $stmt = $conn->prepare("
                        SELECT COALESCE(SUM(c.total_pagado), 0) as total
                        FROM cargas_combustible c
                        JOIN unidades u ON c.unidad_id = u.id
                        {$joinOperativaHistorica}
                        WHERE DATE_FORMAT({$fechaExpr}, '%Y-%m') = :mes
                            AND c.estado != 'rechazado'
                            {$tipoClause}
                            {$cedisClause}
                ");
                $stmt->execute(array_merge(['mes' => $mesAnterior], $tipoParams, $cedisParams));
        $presupuesto = (float) $stmt->fetch()['total'];
    }

    // Calcular porcentaje y proyección
    $porcentaje = $presupuesto > 0 ? ($gastado / $presupuesto) * 100 : 0;
    $diasDelMes = date('t');
    $diaActual = date('j');
    $proyeccion = $diaActual > 0 ? ($gastado / $diaActual) * $diasDelMes : 0;
    $diferencia = $proyeccion - $presupuesto;

    jsonResponse([
        'success' => true,
        'gastado' => round($gastado, 2),
        'presupuesto' => round($presupuesto, 2),
        'porcentaje' => round($porcentaje, 1),
        'proyeccion' => round($proyeccion, 2),
        'diferencia' => round($diferencia, 2),
        'dias_del_mes' => $diasDelMes,
        'dia_actual' => $diaActual,
        'estado' => $porcentaje > 100 ? 'excedido' : ($porcentaje > 80 ? 'alerta' : 'bien')
    ]);

} catch (PDOException $e) {
    error_log("Error en get_presupuesto_tracking: " . $e->getMessage());
    jsonResponse(['success' => false, 'message' => 'Error al obtener tracking'], 500);
}
?>
