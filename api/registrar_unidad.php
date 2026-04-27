<?php
// api/registrar_unidad.php - Registra una nueva unidad
header('Content-Type: application/json');
require_once '../config.php';
require_once '../unidad_operativa_helper.php';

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
    ensureUnidadOperativaSchema($conn);
    error_log("Conexión establecida");

    // Si existe CEDIS, la app móvil registra por defecto en Mochis
    $hasCedis = false;
    try {
        $check = $conn->query("SHOW COLUMNS FROM unidades LIKE 'cedis'");
        $hasCedis = $check && $check->rowCount() > 0;
    } catch (Exception $e) {
        $hasCedis = false;
    }
    
    $identity = resolveUnidadFisicaExistente($conn, [
        'qr_code' => $qr_code,
        'numero_unidad' => $numero_unidad,
        'placas' => $placas,
    ]);
    if ($identity['conflict']) {
        error_log('Conflicto de identidad física: ' . $identity['conflict']);
        echo json_encode(['success' => false, 'message' => $identity['conflict']]);
        exit;
    }

    $conn->beginTransaction();

    $matched = $identity['match'] ?? null;
    if ($matched) {
        $matchedId = (int)$matched['id'];
        $finalQr = $qr_code;
        $matchedQr = trim((string)($matched['qr_code'] ?? ''));
        if ($matchedQr !== '' && strncmp($qr_code, 'AUTO-', 5) === 0) {
            $finalQr = $matchedQr;
        }

        if ($hasCedis) {
            $stmt = $conn->prepare("UPDATE unidades SET
                    qr_code = :qr_code,
                    numero_unidad = :numero_unidad,
                    ruta = :ruta,
                    vendedor = :vendedor,
                    cedis = 1,
                    placas = :placas,
                    marca = :marca,
                    modelo = :modelo,
                    capacidad_tanque = :capacidad_tanque,
                    activo = 1
                WHERE id = :id");
        } else {
            $stmt = $conn->prepare("UPDATE unidades SET
                    qr_code = :qr_code,
                    numero_unidad = :numero_unidad,
                    ruta = :ruta,
                    vendedor = :vendedor,
                    placas = :placas,
                    marca = :marca,
                    modelo = :modelo,
                    capacidad_tanque = :capacidad_tanque,
                    activo = 1
                WHERE id = :id");
        }

        $stmt->execute([
            'id' => $matchedId,
            'qr_code' => $finalQr,
            'numero_unidad' => $numero_unidad,
            'ruta' => $ruta,
            'vendedor' => $vendedor,
            'placas' => $placas ?: ($matched['placas'] ?? null),
            'marca' => $marca,
            'modelo' => $modelo,
            'capacidad_tanque' => $capacidad_tanque,
        ]);

        syncUnidadOperativaDefault($conn, $matchedId, [
            'ruta' => $ruta,
            'vendedor' => $vendedor,
            'cedis' => 1,
        ], 'app');

        $conn->commit();
        error_log("Unidad existente reasignada exitosamente. ID: $matchedId");

        echo json_encode([
            'success' => true,
            'message' => 'Unidad existente actualizada y reasignada exitosamente',
            'unidad_id' => $matchedId,
            'reused_existing' => true,
        ]);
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
    syncUnidadOperativaDefault($conn, (int)$unidad_id, [
        'ruta' => $ruta,
        'vendedor' => $vendedor,
        'cedis' => 1,
    ], 'app');
    $conn->commit();
    error_log("Unidad registrada exitosamente. ID: $unidad_id");
    
    echo json_encode([
        'success' => true,
        'message' => 'Unidad registrada exitosamente',
        'unidad_id' => $unidad_id
    ]);
    
} catch (PDOException $e) {
    if (isset($conn) && $conn instanceof PDO && $conn->inTransaction()) {
        $conn->rollBack();
    }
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
