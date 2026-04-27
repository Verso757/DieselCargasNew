<?php
// dashboard/api/guardar_unidad.php
require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/../../unidad_operativa_helper.php';

header('Content-Type: application/json');

// Verificar autenticación
verificarAutenticacion();

// Solo admin y supervisor pueden editar unidades
$rolRaw = strtolower(trim((string)($_SESSION['rol'] ?? 'usuario')));
if ($rolRaw === 'administrador' || $rolRaw === 'administrator') {
    $rolRaw = 'admin';
}
if (!in_array($rolRaw, ['admin', 'supervisor', 'jefe'], true)) {
    jsonResponse(['success' => false, 'message' => 'No tienes permisos para realizar esta acción'], 403);
}

try {
    $conn = getConnection();
    ensureUnidadOperativaSchema($conn);
    // Ensure schema: add tipo_unidad and tipo_combustible columns if missing
    try {
        $check = $conn->query("SHOW COLUMNS FROM unidades LIKE 'tipo_unidad'");
        if ($check->rowCount() === 0) {
            $conn->exec("ALTER TABLE unidades ADD COLUMN tipo_unidad ENUM('venta','utilitaria','transporte') DEFAULT 'venta' AFTER vendedor");
            $conn->exec("ALTER TABLE unidades ADD INDEX idx_tipo_unidad (tipo_unidad)");
        }

        $checkComb = $conn->query("SHOW COLUMNS FROM unidades LIKE 'tipo_combustible'");
        if ($checkComb->rowCount() === 0) {
            $conn->exec("ALTER TABLE unidades ADD COLUMN tipo_combustible ENUM('Diesel','Gasolina') DEFAULT 'Diesel' AFTER tipo_unidad");
            $conn->exec("ALTER TABLE unidades ADD INDEX idx_tipo_combustible (tipo_combustible)");
        }

        $checkCedis = $conn->query("SHOW COLUMNS FROM unidades LIKE 'cedis'");
        if ($checkCedis->rowCount() === 0) {
            $conn->exec("ALTER TABLE unidades ADD COLUMN cedis TINYINT NOT NULL DEFAULT 1 AFTER vendedor");
            $conn->exec("ALTER TABLE unidades ADD INDEX idx_cedis (cedis)");
        }
    } catch (Exception $e) {
        error_log('Schema check/add tipo_unidad failed: ' . $e->getMessage());
    }
    
    // Obtener datos JSON
    $input = json_decode(file_get_contents('php://input'), true);
    
    // Validar datos requeridos
    if (empty($input['numero_unidad']) || empty($input['ruta']) || empty($input['vendedor'])) {
        jsonResponse(['success' => false, 'message' => 'Datos incompletos. Unidad, ruta y vendedor son obligatorios'], 400);
    }
    
    $id = isset($input['id']) ? (int)$input['id'] : null;
    $qr_code = isset($input['qr_code']) ? trim((string)$input['qr_code']) : '';
    $numero_unidad = trim($input['numero_unidad']);
    $ruta = trim($input['ruta']);
    $vendedor = trim($input['vendedor']);
    $placas = isset($input['placas']) ? trim($input['placas']) : null;
    $tipo_unidad = isset($input['tipo_unidad']) ? trim($input['tipo_unidad']) : 'venta';
    $tipo_combustible = isset($input['tipo_combustible']) ? trim($input['tipo_combustible']) : 'Diesel';
    $marca = isset($input['marca']) ? trim($input['marca']) : null;
    $modelo = isset($input['modelo']) ? trim($input['modelo']) : null;
    $capacidad_tanque = isset($input['capacidad_tanque']) ? floatval($input['capacidad_tanque']) : null;
    $activo = isset($input['activo']) ? (int)$input['activo'] : 1;
    $cedis = isset($input['cedis']) ? (int)$input['cedis'] : 1;

    if ($qr_code === '') {
        // Alta rápida: si no viene QR, autogenerarlo
        try {
            $qr_code = 'AUTO-' . $numero_unidad . '-' . substr(bin2hex(random_bytes(8)), 0, 8);
        } catch (Exception $e) {
            $qr_code = 'AUTO-' . $numero_unidad . '-' . uniqid();
        }
    }

    $identity = resolveUnidadFisicaExistente($conn, [
        'qr_code' => $qr_code,
        'numero_unidad' => $numero_unidad,
        'placas' => $placas,
    ], $id ?: null);

    if ($identity['conflict']) {
        jsonResponse(['success' => false, 'message' => $identity['conflict']], 409);
    }

    $conn->beginTransaction();
    
    if ($id) {
        $existing = $identity['match'];
        if ($existing && (int)$existing['id'] !== $id) {
            $conn->rollBack();
            jsonResponse(['success' => false, 'message' => 'Ya existe otra unidad física con ese QR, número o placas'], 409);
        }

        // Actualizar unidad existente
        $sql = "UPDATE unidades SET 
                    qr_code = :qr_code,
                    numero_unidad = :numero_unidad,
                    ruta = :ruta,
                    vendedor = :vendedor,
                    cedis = :cedis,
                    tipo_unidad = :tipo_unidad,
                    tipo_combustible = :tipo_combustible,
                    placas = :placas,
                    marca = :marca,
                    modelo = :modelo,
                    capacidad_tanque = :capacidad_tanque,
                    activo = :activo
                WHERE id = :id";
        
        $stmt = $conn->prepare($sql);
        $stmt->bindValue(':id', $id, PDO::PARAM_INT);
        $stmt->bindValue(':qr_code', $qr_code);
        $stmt->bindValue(':numero_unidad', $numero_unidad);
        $stmt->bindValue(':ruta', $ruta);
        $stmt->bindValue(':vendedor', $vendedor);
        $stmt->bindValue(':cedis', $cedis, PDO::PARAM_INT);
        $stmt->bindValue(':tipo_unidad', $tipo_unidad);
        $stmt->bindValue(':tipo_combustible', $tipo_combustible);
        $stmt->bindValue(':placas', $placas);
        $stmt->bindValue(':marca', $marca);
        $stmt->bindValue(':modelo', $modelo);
        $stmt->bindValue(':capacidad_tanque', $capacidad_tanque);
        $stmt->bindValue(':activo', $activo, PDO::PARAM_INT);
        
        $stmt->execute();

        syncUnidadOperativaDefault($conn, $id, [
            'ruta' => $ruta,
            'vendedor' => $vendedor,
            'cedis' => $cedis,
        ], 'dashboard');

        $conn->commit();
        
        jsonResponse(['success' => true, 'message' => 'Unidad actualizada correctamente']);
        
    } else {
        // Crear nueva unidad o reasignar una física existente
        $matched = $identity['match'] ?? null;

        if ($matched) {
            $matchedId = (int)$matched['id'];
            $finalQr = $qr_code;
            $matchedQr = trim((string)($matched['qr_code'] ?? ''));
            if ($matchedQr !== '' && strncmp($qr_code, 'AUTO-', 5) === 0) {
                $finalQr = $matchedQr;
            }

            $sql = "UPDATE unidades SET 
                        qr_code = :qr_code,
                        numero_unidad = :numero_unidad,
                        ruta = :ruta,
                        vendedor = :vendedor,
                        cedis = :cedis,
                        tipo_unidad = :tipo_unidad,
                        tipo_combustible = :tipo_combustible,
                        placas = :placas,
                        marca = :marca,
                        modelo = :modelo,
                        capacidad_tanque = :capacidad_tanque,
                        activo = :activo
                    WHERE id = :id";

            $stmt = $conn->prepare($sql);
            $stmt->bindValue(':id', $matchedId, PDO::PARAM_INT);
            $stmt->bindValue(':qr_code', $finalQr);
            $stmt->bindValue(':numero_unidad', $numero_unidad);
            $stmt->bindValue(':ruta', $ruta);
            $stmt->bindValue(':vendedor', $vendedor);
            $stmt->bindValue(':cedis', $cedis, PDO::PARAM_INT);
            $stmt->bindValue(':tipo_unidad', $tipo_unidad);
            $stmt->bindValue(':tipo_combustible', $tipo_combustible);
            $stmt->bindValue(':placas', $placas ?: ($matched['placas'] ?? null));
            $stmt->bindValue(':marca', $marca);
            $stmt->bindValue(':modelo', $modelo);
            $stmt->bindValue(':capacidad_tanque', $capacidad_tanque);
            $stmt->bindValue(':activo', $activo, PDO::PARAM_INT);
            $stmt->execute();

            syncUnidadOperativaDefault($conn, $matchedId, [
                'ruta' => $ruta,
                'vendedor' => $vendedor,
                'cedis' => $cedis,
            ], 'dashboard');

            $conn->commit();

            jsonResponse([
                'success' => true,
                'message' => 'Unidad física existente actualizada y reasignada correctamente',
                'id' => $matchedId,
                'reused_existing' => true,
            ]);
        }

        $sql = "INSERT INTO unidades 
            (qr_code, numero_unidad, ruta, vendedor, cedis, tipo_unidad, tipo_combustible, placas, marca, modelo, capacidad_tanque, activo) 
            VALUES 
            (:qr_code, :numero_unidad, :ruta, :vendedor, :cedis, :tipo_unidad, :tipo_combustible, :placas, :marca, :modelo, :capacidad_tanque, :activo)";
        
        $stmt = $conn->prepare($sql);
        $stmt->bindValue(':qr_code', $qr_code);
        $stmt->bindValue(':numero_unidad', $numero_unidad);
        $stmt->bindValue(':ruta', $ruta);
        $stmt->bindValue(':vendedor', $vendedor);
        $stmt->bindValue(':cedis', $cedis, PDO::PARAM_INT);
        $stmt->bindValue(':tipo_unidad', $tipo_unidad);
        $stmt->bindValue(':tipo_combustible', $tipo_combustible);
        $stmt->bindValue(':placas', $placas);
        $stmt->bindValue(':marca', $marca);
        $stmt->bindValue(':modelo', $modelo);
        $stmt->bindValue(':capacidad_tanque', $capacidad_tanque);
        $stmt->bindValue(':activo', $activo, PDO::PARAM_INT);
        
        $stmt->execute();

        $newId = (int)$conn->lastInsertId();
        syncUnidadOperativaDefault($conn, $newId, [
            'ruta' => $ruta,
            'vendedor' => $vendedor,
            'cedis' => $cedis,
        ], 'dashboard');

        $conn->commit();
        
        jsonResponse(['success' => true, 'message' => 'Unidad creada correctamente', 'id' => $newId]);
    }
    
} catch (PDOException $e) {
    if (isset($conn) && $conn instanceof PDO && $conn->inTransaction()) {
        $conn->rollBack();
    }
    error_log("Error en guardar_unidad.php: " . $e->getMessage());
    jsonResponse(['success' => false, 'message' => 'Error al guardar unidad'], 500);
}
