<?php
// api/verificar_qr.php
require_once '../config.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['success' => false, 'message' => 'Método no permitido'], 405);
}

$input = json_decode(file_get_contents('php://input'), true);

if (!isset($input['qr_code']) || empty($input['qr_code'])) {
    jsonResponse(['success' => false, 'message' => 'Código QR requerido'], 400);
}

$qrCode = preg_replace('/[\x00-\x1F\x7F]/u', '', (string)$input['qr_code']);
$qrCode = trim($qrCode);
$conn = getConnection();

try {
    $stmt = $conn->prepare("SELECT id FROM unidades WHERE REPLACE(REPLACE(REPLACE(qr_code, CHAR(13), ''), CHAR(10), ''), CHAR(9), '') = :qr_code");
    $stmt->execute(['qr_code' => $qrCode]);
    $existe = $stmt->fetch();
    
    jsonResponse([
        'success' => true,
        'existe' => $existe !== false
    ]);
    
} catch (PDOException $e) {
    error_log("Error en verificar_qr: " . $e->getMessage());
    jsonResponse(['success' => false, 'message' => 'Error al verificar'], 500);
}
?>