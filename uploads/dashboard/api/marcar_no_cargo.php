<?php
// dashboard/api/marcar_no_cargo.php
require_once __DIR__ . '/../../config.php';

header('Content-Type: application/json');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');

verificarAutenticacion();

session_start();
$rolRaw = strtolower(trim((string)($_SESSION['rol'] ?? 'operador')));
if ($rolRaw === 'administrador' || $rolRaw === 'administrator') {
    $rolRaw = 'admin';
}
$permitido = in_array($rolRaw, ['supervisor', 'admin', 'jefe'], true);
if (!$permitido) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'No tienes permisos para marcar "No cargó"']);
    exit;
}

$raw = file_get_contents('php://input');
$input = json_decode($raw, true);
if (!is_array($input)) {
    $input = $_POST;
}

$unidadId = isset($input['unidad_id']) ? (int)$input['unidad_id'] : 0;
$fecha = isset($input['fecha']) ? trim((string)$input['fecha']) : '';

if ($unidadId <= 0) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'unidad_id inválido']);
    exit;
}
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'fecha inválida (YYYY-MM-DD)']);
    exit;
}

try {
    $conn = getConnection();

    // Crear tabla si no existe (registro de justificación "no cargó")
    $conn->exec("CREATE TABLE IF NOT EXISTS no_cargo (
        id INT AUTO_INCREMENT PRIMARY KEY,
        unidad_id INT NOT NULL,
        fecha DATE NOT NULL,
        usuario_id INT NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uq_no_cargo_unidad_fecha (unidad_id, fecha),
        INDEX idx_no_cargo_fecha (fecha),
        INDEX idx_no_cargo_unidad (unidad_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $usuarioId = isset($_SESSION['usuario_id']) ? (int)$_SESSION['usuario_id'] : null;

    $stmt = $conn->prepare("INSERT INTO no_cargo (unidad_id, fecha, usuario_id)
        VALUES (:unidad_id, :fecha, :usuario_id)
        ON DUPLICATE KEY UPDATE usuario_id = VALUES(usuario_id)");

    $stmt->execute([
        'unidad_id' => $unidadId,
        'fecha' => $fecha,
        'usuario_id' => $usuarioId,
    ]);

    echo json_encode(['success' => true]);
} catch (Throwable $e) {
    error_log('Error marcar_no_cargo: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Error al marcar "No cargó"']);
}
