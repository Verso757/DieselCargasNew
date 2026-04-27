<?php
require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/../../unidad_operativa_helper.php';

header('Content-Type: application/json; charset=utf-8');

verificarAutenticacion();

$rolRaw = strtolower(trim((string)($_SESSION['rol'] ?? 'usuario')));
if ($rolRaw === 'administrador' || $rolRaw === 'administrator') {
    $rolRaw = 'admin';
}
if (!in_array($rolRaw, ['admin', 'supervisor', 'jefe'], true)) {
    jsonResponse(['success' => false, 'message' => 'No tienes permisos para realizar esta acción'], 403);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['success' => false, 'message' => 'Método no permitido'], 405);
}

$input = json_decode(file_get_contents('php://input'), true);
$id = isset($input['id']) ? (int)$input['id'] : 0;
$activo = isset($input['activo']) ? (int)$input['activo'] : -1;

if ($id <= 0 || !in_array($activo, [0, 1], true)) {
    jsonResponse(['success' => false, 'message' => 'Parámetros inválidos'], 400);
}

try {
    $conn = getConnection();
    ensureUnidadOperativaSchema($conn);

    $stmtUnidad = $conn->prepare("SELECT id, ruta, vendedor, COALESCE(cedis, 1) AS cedis FROM unidades WHERE id = :id LIMIT 1");
    $stmtUnidad->execute(['id' => $id]);
    $unidad = $stmtUnidad->fetch(PDO::FETCH_ASSOC);

    if (!$unidad) {
        jsonResponse(['success' => false, 'message' => 'Unidad no encontrada'], 404);
    }

    $conn->beginTransaction();

    $stmtUpdate = $conn->prepare("UPDATE unidades SET activo = :activo WHERE id = :id");
    $stmtUpdate->execute([
        'activo' => $activo,
        'id' => $id,
    ]);

    if ($activo === 0) {
        $stmtClose = $conn->prepare("UPDATE unidad_operativa_asignaciones
            SET activo = 0,
                es_default = 0,
                fecha_fin = COALESCE(fecha_fin, NOW())
            WHERE unidad_id = :unidad_id
              AND activo = 1
              AND es_default = 1");
        $stmtClose->execute(['unidad_id' => $id]);
    } else {
        syncUnidadOperativaDefault($conn, $id, [
            'ruta' => (string)($unidad['ruta'] ?? ''),
            'vendedor' => (string)($unidad['vendedor'] ?? ''),
            'cedis' => (int)($unidad['cedis'] ?? 1),
        ], 'dashboard');
    }

    $conn->commit();

    jsonResponse([
        'success' => true,
        'message' => $activo === 1 ? 'Unidad activada correctamente' : 'Unidad desactivada correctamente',
    ]);
} catch (Throwable $e) {
    if (isset($conn) && $conn instanceof PDO && $conn->inTransaction()) {
        $conn->rollBack();
    }
    error_log('Error toggle_unidad_activa.php: ' . $e->getMessage());
    jsonResponse(['success' => false, 'message' => 'No se pudo actualizar el estado de la unidad'], 500);
}
