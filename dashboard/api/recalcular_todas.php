<?php
// dashboard/api/recalcular_todas.php - Recalcula diferencias y rendimientos en todas las cargas por unidad
require_once '../../config.php';
require_once '../../segmentos_helper.php';

@set_time_limit(0);
@ignore_user_abort(true);

verificarAutenticacion();
$conn = getConnection();

$rol = $_SESSION['rol'] ?? 'usuario';
if (!in_array($rol, ['admin', 'supervisor'])) {
    jsonResponse(['success' => false, 'message' => 'No autorizado'], 403);
}

try {
    ensureSegmentosSchema($conn);
    $rebuild = rebuildSegmentContextsAndCalculations($conn);
    $stmtU = $conn->query("SELECT COUNT(DISTINCT COALESCE(unidad_id_calculo, unidad_id)) FROM cargas_combustible WHERE estado IS NULL OR estado != 'rechazado'");
    $totalUnidades = (int)$stmtU->fetchColumn();

    jsonResponse([
        'success' => true,
        'message' => 'Recalculo completado',
        'total_unidades' => $totalUnidades,
        'total_cargas' => $rebuild['total_cargas'] ?? 0,
        'total_segmentos' => $rebuild['total_segmentos'] ?? 0,
        'resumen' => [],
    ]);
} catch (Exception $ex) {
    jsonResponse(['success' => false, 'message' => 'Error al recalcular: ' . $ex->getMessage()], 500);
}
