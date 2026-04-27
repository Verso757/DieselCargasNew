<?php
// api/registrar_unidad.php - Registra una nueva unidad
header('Content-Type: application/json');
require_once '../config.php';

// Log para debug
error_log("Registro de unidad iniciado");

$input = json_decode(file_get_contents('php://input'), true);

// Log de datos recibidos
error_log("Datos recibidos: " . json_encode($input));

$qr_code = $input['qr_code'] ?? '';
$numero_unidad = $input['numero_unidad'] ?? '';
$ruta = $input['ruta'] ?? '';
$vendedor = $input['vendedor'] ?? '';
$placas = $input['placas'] ?? null;
$marca = $input['marca'] ?? null;
$modelo = $input['modelo'] ?? null;
$capacidad_tanque = $input['capacidad_tanque'] ?? null;

// Normalizar QR (evita que se guarden saltos de línea/caracteres invisibles)
$qr_code = preg_replace('/[\x00-\x1F\x7F]/u', '', (string)$qr_code);
$qr_code = trim($qr_code);

// Validar campos requeridos
if (!$qr_code || !$numero_unidad || !$ruta || !$vendedor) {
    error_log("Faltan campos requeridos");
    echo json_encode([
        'success' => false, 
        'message' => 'Faltan campos requeridos',
        'campos' => [
            'qr_code' => !empty($qr_code),
            'numero_unidad' => !empty($numero_unidad),
            'ruta' => !empty($ruta),
            'vendedor' => !empty($vendedor)
        ]
    ]);
    exit;
}

try {
    $conn = getConnection();
    error_log("Conexión establecida");

    // Si existe CEDIS, la app móvil registra por defecto en Mochis
    $hasCedis = false;
    try {
        $check = $conn->query("SHOW COLUMNS FROM unidades LIKE 'cedis'");
        $hasCedis = $check && $check->rowCount() > 0;
    } catch (Exception $e) {
        $hasCedis = false;
    }
    
    // Verificar si el QR ya existe (robusto ante CR/LF/TAB en registros antiguos)
    $stmt = $conn->prepare("SELECT id FROM unidades WHERE REPLACE(REPLACE(REPLACE(qr_code, CHAR(13), ''), CHAR(10), ''), CHAR(9), '') = :qr_code");
    $stmt->execute(['qr_code' => $qr_code]);
    if ($stmt->fetch()) {
        error_log("QR ya existe: $qr_code");
        echo json_encode(['success' => false, 'message' => 'El código QR ya está registrado']);
        exit;
    }
    
    // Verificar si el número de unidad ya existe
    $stmt = $conn->prepare("SELECT id FROM unidades WHERE numero_unidad = :numero_unidad");
    $stmt->execute(['numero_unidad' => $numero_unidad]);
    if ($stmt->fetch()) {
        error_log("Número de unidad ya existe: $numero_unidad");
        echo json_encode(['success' => false, 'message' => 'El número de unidad ya está registrado']);
        exit;
    }
    
    // Insertar nueva unidad (nota: el campo es 'activo', no 'estado')
    if ($hasCedis) {
        $stmt = $conn->prepare("
            INSERT INTO unidades (
                qr_code, numero_unidad, ruta, vendedor, cedis,
                placas, marca, modelo, capacidad_tanque, 
                activo, fecha_registro
            ) VALUES (
                :qr_code, :numero_unidad, :ruta, :vendedor, 1,
                :placas, :marca, :modelo, :capacidad_tanque,
                1, NOW()
            )
        ");
    } else {
        $stmt = $conn->prepare("
            INSERT INTO unidades (
                qr_code, numero_unidad, ruta, vendedor, 
                placas, marca, modelo, capacidad_tanque, 
                activo, fecha_registro
            ) VALUES (
                :qr_code, :numero_unidad, :ruta, :vendedor,
                :placas, :marca, :modelo, :capacidad_tanque,
                1, NOW()
            )
        ");
    }
    
    $resultado = $stmt->execute([
        'qr_code' => $qr_code,
        'numero_unidad' => $numero_unidad,
        'ruta' => $ruta,
        'vendedor' => $vendedor,
        'placas' => $placas,
        'marca' => $marca,
        'modelo' => $modelo,
        'capacidad_tanque' => $capacidad_tanque
    ]);
    
    $unidad_id = $conn->lastInsertId();
    error_log("Unidad registrada exitosamente. ID: $unidad_id");
    
    echo json_encode([
        'success' => true,
        'message' => 'Unidad registrada exitosamente',
        'unidad_id' => $unidad_id
    ]);
    
} catch (PDOException $e) {
    error_log("Error registrando unidad: " . $e->getMessage());
    error_log("SQL Error Code: " . $e->getCode());
    error_log("SQL State: " . ($e->errorInfo[0] ?? 'N/A'));
    
    echo json_encode([
        'success' => false, 
        'message' => 'Error al registrar unidad: ' . $e->getMessage(),
        'error_code' => $e->getCode(),
        'debug' => [
            'qr_code' => $qr_code,
            'numero_unidad' => $numero_unidad
        ]
    ]);
}
?>
