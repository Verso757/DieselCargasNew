<?php
// dashboard/api/actualizar_estado_carga.php
require_once __DIR__ . '/../../config.php';

header('Content-Type: application/json');

verificarAutenticacion();

$data = json_decode(file_get_contents('php://input'), true);

if (!isset($data['id']) || !isset($data['estado'])) {
    jsonResponse(['success' => false, 'message' => 'Datos incompletos'], 400);
}

$id = intval($data['id']);
$estado = $data['estado'];
$comentarios = isset($data['comentarios']) ? $data['comentarios'] : null;

if (!in_array($estado, ['aprobado', 'rechazado', 'pendiente'])) {
    jsonResponse(['success' => false, 'message' => 'Estado no válido'], 400);
}

$conn = getConnection();

try {
    $stmt = $conn->prepare("
        UPDATE cargas_combustible 
        SET estado = :estado, 
            observaciones = :observaciones,
            fecha_aprobacion = NOW(),
            usuario_aprobo = :usuario_id
        WHERE id = :id
    ");
    
    $stmt->execute([
        'estado' => $estado,
        'observaciones' => $comentarios,
        'usuario_id' => $_SESSION['usuario_id'],
        'id' => $id
    ]);

    if ($stmt->rowCount() > 0) {
        jsonResponse(['success' => true, 'message' => 'Estado actualizado correctamente']);
    } else {
        jsonResponse(['success' => false, 'message' => 'No se encontró la carga'], 404);
    }

} catch (PDOException $e) {
    error_log("Error en actualizar_estado_carga: " . $e->getMessage());
    error_log("SQL State: " . $e->getCode());
    jsonResponse(['success' => false, 'message' => 'Error al actualizar estado'], 500);
}
?>
