<?php
// dashboard/api/guardar_presupuestos_ruta_semana.php
require_once __DIR__ . '/../../config.php';

header('Content-Type: application/json');
verificarAutenticacion();

// Solo admin y supervisor pueden editar presupuestos
if (!in_array($_SESSION['rol'], ['admin', 'supervisor'])) {
    jsonResponse(['success' => false, 'message' => 'No tienes permisos para realizar esta acción'], 403);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['success' => false, 'message' => 'Método no permitido'], 405);
}

$input = json_decode(file_get_contents('php://input'), true);
$ruta = isset($input['ruta']) ? trim((string)$input['ruta']) : '';
$litrosPorDia = $input['litros_por_dia'] ?? null;

if ($ruta === '' || !is_array($litrosPorDia)) {
    jsonResponse(['success' => false, 'message' => 'Datos incompletos'], 400);
}

try {
    $conn = getConnection();
    $conn->beginTransaction();

    $stmt = $conn->prepare("
        INSERT INTO presupuestos_ruta_semanal (ruta, dia_semana, litros_presupuesto, activo)
        VALUES (:ruta, :dia, :litros, 1)
        ON DUPLICATE KEY UPDATE
            litros_presupuesto = VALUES(litros_presupuesto),
            activo = 1,
            fecha_actualizacion = CURRENT_TIMESTAMP
    ");

    for ($dia = 0; $dia <= 6; $dia++) {
        if (!array_key_exists((string)$dia, $litrosPorDia) && !array_key_exists($dia, $litrosPorDia)) {
            continue;
        }
        $val = array_key_exists((string)$dia, $litrosPorDia) ? $litrosPorDia[(string)$dia] : $litrosPorDia[$dia];
        if ($val === '' || $val === null) {
            continue;
        }
        $litros = (float)$val;
        if (!is_finite($litros) || $litros < 0) {
            throw new Exception('Litros inválidos para día ' . $dia);
        }

        $stmt->execute([
            'ruta' => $ruta,
            'dia' => $dia,
            'litros' => $litros,
        ]);
    }

    $conn->commit();
    jsonResponse(['success' => true, 'message' => 'Presupuesto semanal guardado']);
} catch (PDOException $e) {
    if ($conn && $conn->inTransaction()) $conn->rollBack();

    if (stripos($e->getMessage(), 'presupuestos_ruta_semanal') !== false) {
        jsonResponse([
            'success' => false,
            'message' => 'Falta crear la tabla de presupuestos (presupuestos_ruta_semanal).',
        ], 500);
    }

    jsonResponse([
        'success' => false,
        'message' => 'Error al guardar presupuesto: ' . $e->getMessage(),
    ], 500);
} catch (Exception $e) {
    if ($conn && $conn->inTransaction()) $conn->rollBack();
    jsonResponse([
        'success' => false,
        'message' => 'Error al guardar presupuesto: ' . $e->getMessage(),
    ], 500);
}
