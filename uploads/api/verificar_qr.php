<?php
// api/verificar_qr.php - Verifica si un código QR ya existe
require_once '../config.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['success' => false, 'message' => 'Método no permitido'], 405);
}

$input = json_decode(file_get_contents('php://input'), true);
$qrCode = $input['qr_code'] ?? '';

$qrCode = preg_replace('/[\x00-\x1F\x7F]/u', '', (string)$qrCode);
$qrCode = trim($qrCode);

if ($qrCode === '') {
    jsonResponse(['success' => false, 'message' => 'Código QR no proporcionado'], 400);
}

try {
    $conn = getConnection();
    $stmt = $conn->prepare("SELECT id FROM unidades WHERE REPLACE(REPLACE(REPLACE(qr_code, CHAR(13), ''), CHAR(10), ''), CHAR(9), '') = :qr_code");
    $stmt->execute(['qr_code' => $qrCode]);
    $existe = $stmt->fetch();

    jsonResponse([
        'success' => true,
        'existe' => $existe !== false
    ]);
} catch (PDOException $e) {
    error_log('Error verificando QR: ' . $e->getMessage());
    jsonResponse(['success' => false, 'message' => 'Error al verificar QR'], 500);
}
?>
