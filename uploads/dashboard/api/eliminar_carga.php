<?php
// dashboard/api/eliminar_carga.php
require_once __DIR__ . '/../../config.php';

header('Content-Type: application/json');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');

verificarAutenticacion();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['success' => false, 'message' => 'Método no permitido'], 405);
}

$rolRaw = strtolower(trim((string)($_SESSION['rol'] ?? 'usuario')));
if ($rolRaw === 'administrador' || $rolRaw === 'administrator') {
    $rolRaw = 'admin';
}

if (!in_array($rolRaw, ['admin', 'supervisor'], true)) {
    jsonResponse(['success' => false, 'message' => 'Sin permisos'], 403);
}

$data = json_decode(file_get_contents('php://input'), true);
$id = isset($data['id']) ? intval($data['id']) : 0;
$motivo = isset($data['motivo']) ? trim((string)$data['motivo']) : '';

if ($id <= 0 || $motivo === '') {
    jsonResponse(['success' => false, 'message' => 'Datos incompletos'], 400);
}

$conn = getConnection();

try {
    $conn->beginTransaction();

    $stmt = $conn->prepare("SELECT id, foto_ticket, foto_odometro, observaciones FROM cargas_combustible WHERE id = ? LIMIT 1");
    $stmt->execute([$id]);
    $carga = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$carga) {
        $conn->rollBack();
        jsonResponse(['success' => false, 'message' => 'No se encontró la carga'], 404);
    }

    $prevObs = (string)($carga['observaciones'] ?? '');
    $stamp = date('Y-m-d H:i:s');
    $usuarioId = (int)($_SESSION['usuario_id'] ?? 0);

    // Marcador de eliminación al inicio para poder ocultar fácilmente en listados
    $newObs = "[ELIMINADO] {$stamp} · usuario_id={$usuarioId} · motivo: {$motivo}";
    if ($prevObs !== '') {
        $newObs .= "\n" . $prevObs;
    }

    // Usar 'rechazado' para que el resto de reportes/queries que excluyen rechazados también excluyan eliminados
    $upd = $conn->prepare("\n        UPDATE cargas_combustible
        SET estado = 'rechazado',
            observaciones = :obs,
            fecha_aprobacion = NOW(),
            usuario_aprobo = :uid
        WHERE id = :id
    ");
    $upd->execute([
        ':obs' => $newObs,
        ':uid' => $usuarioId,
        ':id' => $id
    ]);

    // Eliminar archivos físicos si existen (sin afectar DB, porque ya queda oculta)
    $safeUnlink = function ($baseDir, $filename) {
        $name = trim((string)$filename);
        if ($name === '') return;
        // Evitar traversal (solo nombre de archivo)
        if (basename($name) !== $name) return;
        $path = rtrim($baseDir, '/\\') . DIRECTORY_SEPARATOR . $name;
        if (is_file($path)) {
            @unlink($path);
        }
    };

    $safeUnlink(UPLOAD_TICKETS, $carga['foto_ticket'] ?? '');
    $safeUnlink(UPLOAD_ODOMETROS, $carga['foto_odometro'] ?? '');

    $conn->commit();
    jsonResponse(['success' => true, 'message' => 'Carga eliminada']);

} catch (Exception $e) {
    if ($conn->inTransaction()) $conn->rollBack();
    error_log('Error eliminar_carga: ' . $e->getMessage());
    jsonResponse(['success' => false, 'message' => 'Error al eliminar'], 500);
}
