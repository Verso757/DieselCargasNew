<?php
// dashboard/api/guardar_presupuesto_ruta.php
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
$dia_semana = isset($input['dia_semana']) ? (int)$input['dia_semana'] : -1;
$litros_presupuesto = isset($input['litros_presupuesto']) ? (float)$input['litros_presupuesto'] : null;
$activo = isset($input['activo']) ? (int)$input['activo'] : 1;
$activo = ($activo === 0) ? 0 : 1;

if ($ruta === '' || $dia_semana < 0 || $dia_semana > 6 || $litros_presupuesto === null) {
    jsonResponse(['success' => false, 'message' => 'Datos incompletos o inválidos'], 400);
}

if (!is_finite($litros_presupuesto) || $litros_presupuesto < 0) {
    jsonResponse(['success' => false, 'message' => 'Litros inválidos'], 400);
}

try {
    $conn = getConnection();

    $stmt = $conn->prepare("
        INSERT INTO presupuestos_ruta_semanal (ruta, dia_semana, litros_presupuesto, activo)
        VALUES (:ruta, :dia, :litros, :activo)
        ON DUPLICATE KEY UPDATE
            litros_presupuesto = VALUES(litros_presupuesto),
            activo = VALUES(activo),
            fecha_actualizacion = CURRENT_TIMESTAMP
    ");

    $stmt->execute([
        'ruta' => $ruta,
        'dia' => $dia_semana,
        'litros' => $litros_presupuesto,
        'activo' => $activo,
    ]);

    jsonResponse([
        'success' => true,
        'message' => 'Presupuesto guardado',
    ]);
} catch (PDOException $e) {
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
    jsonResponse([
        'success' => false,
        'message' => 'Error al guardar presupuesto: ' . $e->getMessage(),
    ], 500);
}
