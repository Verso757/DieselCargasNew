<?php
// dashboard/api/corregir_carga_campos.php - Corrige campos de una carga (fecha, unidad, litros, precio, total) y recalcula si es necesario
require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/../../segmentos_helper.php';

verificarAutenticacion();
$conn = getConnection();

function columnExists(PDO $conn, string $table, string $column): bool {
    $stmt = $conn->prepare("SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t AND COLUMN_NAME = :c");
    $stmt->execute(['t' => $table, 'c' => $column]);
    return (int)$stmt->fetchColumn() > 0;
}

$rol = $_SESSION['rol'] ?? 'operador';
if (!in_array($rol, ['admin', 'supervisor'])) {
    jsonResponse(['success' => false, 'message' => 'No autorizado'], 403);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['success' => false, 'message' => 'Método no permitido'], 405);
}

$payload = json_decode(file_get_contents('php://input'), true);
if (!is_array($payload)) {
    jsonResponse(['success' => false, 'message' => 'JSON inválido'], 400);
}

$cargaId = isset($payload['carga_id']) ? (int)$payload['carga_id'] : 0;
if ($cargaId <= 0) {
    jsonResponse(['success' => false, 'message' => 'carga_id requerido'], 400);
}

$numeroUnidad = array_key_exists('numero_unidad', $payload) ? trim((string)$payload['numero_unidad']) : null;
$fechaCargaIn = array_key_exists('fecha_carga', $payload) ? trim((string)$payload['fecha_carga']) : null;

$kilometrajeActual = array_key_exists('kilometraje_actual', $payload) ? (float)$payload['kilometraje_actual'] : null;
$litros = array_key_exists('litros_cargados', $payload) ? (float)$payload['litros_cargados'] : null;
$precio = array_key_exists('precio_litro', $payload) ? (float)$payload['precio_litro'] : null;
$total = array_key_exists('total_pagado', $payload) ? (float)$payload['total_pagado'] : null;

$tipoCombustible = array_key_exists('tipo_combustible', $payload) ? trim((string)$payload['tipo_combustible']) : null;
$ruta = array_key_exists('ruta', $payload) ? trim((string)$payload['ruta']) : null;
$gasolinera = array_key_exists('gasolinera', $payload) ? trim((string)$payload['gasolinera']) : null;
$observaciones = array_key_exists('observaciones', $payload) ? trim((string)$payload['observaciones']) : null;
$numeroUnidadReal = array_key_exists('numero_unidad_real', $payload) ? trim((string)$payload['numero_unidad_real']) : null;
$cedisOverrideIn = array_key_exists('cedis_override', $payload) ? $payload['cedis_override'] : null;

function parseFechaCarga(?string $s): ?string {
    if ($s === null || $s === '') return null;
    // Acepta "YYYY-MM-DDTHH:MM" o "YYYY-MM-DD HH:MM:SS"
    $s = str_replace('T', ' ', $s);
    if (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/', $s)) {
        return $s . ':00';
    }
    if (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $s)) {
        return $s;
    }
    return null;
}

try {
    $hasFechaCaptura = columnExists($conn, 'cargas_combustible', 'fecha_captura_dispositivo');
    $fechaExprAlias = $hasFechaCaptura ? 'COALESCE(c.fecha_captura_dispositivo, c.fecha_carga)' : 'c.fecha_carga';
    ensureSegmentosSchema($conn);

    // Traer carga actual para unidad_id (y número actual)
    $stmt = $conn->prepare("SELECT c.id, c.unidad_id, c.fecha_carga, u.numero_unidad
                            FROM cargas_combustible c
                            INNER JOIN unidades u ON u.id = c.unidad_id
                            WHERE c.id = ?");
    $stmt->execute([$cargaId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$row) {
        throw new Exception('Carga no encontrada');
    }

    $oldUnidadId = (int)$row['unidad_id'];
    $oldNumeroUnidad = (string)($row['numero_unidad'] ?? '');
    $oldFechaCarga = (string)($row['fecha_carga'] ?? '');

    $newUnidadId = $oldUnidadId;
    $fechaCargaSql = parseFechaCarga($fechaCargaIn);

    $cambioUnidad = false;
    $cambioFecha = false;

    if ($numeroUnidad !== null && $numeroUnidad !== '' && $numeroUnidad !== $oldNumeroUnidad) {
        $stmtU = $conn->prepare("SELECT id FROM unidades WHERE numero_unidad = :num AND activo = 1 LIMIT 1");
        $stmtU->execute(['num' => $numeroUnidad]);
        $uid = $stmtU->fetchColumn();
        if (!$uid) {
            throw new Exception('La unidad ' . $numeroUnidad . ' no existe o está inactiva');
        }
        $newUnidadId = (int)$uid;
        $cambioUnidad = true;
    }

    if ($fechaCargaSql !== null && $fechaCargaSql !== '' && $fechaCargaSql !== $oldFechaCarga) {
        $cambioFecha = true;
    }

    // Validar numéricos si vienen
    if ($kilometrajeActual !== null && (!is_finite($kilometrajeActual) || $kilometrajeActual <= 0)) {
        throw new Exception('Kilometraje inválido');
    }
    if ($litros !== null && (!is_finite($litros) || $litros <= 0)) {
        throw new Exception('Litros inválidos');
    }
    if ($precio !== null && (!is_finite($precio) || $precio <= 0)) {
        throw new Exception('Precio/L inválido');
    }
    if ($total !== null && (!is_finite($total) || $total <= 0)) {
        throw new Exception('Total inválido');
    }

    if ($tipoCombustible !== null && $tipoCombustible !== '' && !in_array(strtolower($tipoCombustible), ['diesel', 'gasolina'], true)) {
        throw new Exception('Combustible inválido');
    }
    if ($ruta !== null && $ruta === '') {
        throw new Exception('Ruta inválida');
    }

    // Armar UPDATE dinámico
    $sets = [];
    $params = ['id' => $cargaId];

    $hasCedisOverride = columnExists($conn, 'cargas_combustible', 'cedis_override');
    if ($hasCedisOverride && array_key_exists('cedis_override', $payload)) {
        // null / '' / 0 => limpiar override
        if ($cedisOverrideIn === null || $cedisOverrideIn === '' || (is_numeric($cedisOverrideIn) && (int)$cedisOverrideIn === 0)) {
            $sets[] = 'cedis_override = NULL';
        } else {
            $cedisOverride = (int)$cedisOverrideIn;
            if (!in_array($cedisOverride, [1, 2, 3], true)) {
                throw new Exception('CEDIS inválido');
            }
            $sets[] = 'cedis_override = :cedis_override';
            $params['cedis_override'] = $cedisOverride;
        }
    }

    if ($cambioUnidad) {
        $sets[] = 'unidad_id = :unidad_id';
        $params['unidad_id'] = $newUnidadId;
    }
    if ($fechaCargaSql !== null) {
        $sets[] = 'fecha_carga = :fecha_carga';
        $params['fecha_carga'] = $fechaCargaSql;
        // Si existe fecha_captura_dispositivo, actualizarla también para que la "fecha operativa" refleje el cambio.
        if ($hasFechaCaptura) {
            $sets[] = 'fecha_captura_dispositivo = :fecha_captura';
            $params['fecha_captura'] = $fechaCargaSql;
        }
    }
    if ($kilometrajeActual !== null) {
        $sets[] = 'kilometraje_actual = :km_actual';
        $params['km_actual'] = $kilometrajeActual;
    }
    if ($litros !== null) {
        $sets[] = 'litros_cargados = :litros';
        $params['litros'] = $litros;
    }
    if ($precio !== null) {
        $sets[] = 'precio_litro = :precio';
        $params['precio'] = $precio;
    }
    if ($total !== null) {
        $sets[] = 'total_pagado = :total';
        $params['total'] = $total;
    }

    if ($tipoCombustible !== null) {
        $sets[] = 'tipo_combustible = :tipo';
        $params['tipo'] = ($tipoCombustible === '') ? null : $tipoCombustible;
    }
    if ($gasolinera !== null) {
        $sets[] = 'gasolinera = :gasolinera';
        $params['gasolinera'] = ($gasolinera === '') ? null : $gasolinera;
    }
    if ($observaciones !== null) {
        $sets[] = 'observaciones = :obs';
        $params['obs'] = ($observaciones === '') ? null : $observaciones;
    }
    if ($numeroUnidadReal !== null) {
        $sets[] = 'numero_unidad_real = :unidad_real';
        $params['unidad_real'] = ($numeroUnidadReal === '') ? null : $numeroUnidadReal;
    }
    if ($ruta !== null) {
        $sets[] = 'ruta_capturada = :ruta_capturada';
        $params['ruta_capturada'] = $ruta;
    }

    if (!$sets) {
        jsonResponse(['success' => false, 'message' => 'No hay cambios que guardar'], 400);
    }

    $conn->beginTransaction();

    $sql = 'UPDATE cargas_combustible SET ' . implode(', ', $sets) . ' WHERE id = :id';
    $upd = $conn->prepare($sql);
    $upd->execute($params);

    $rebuild = rebuildSegmentContextsAndCalculations($conn);

    $conn->commit();

    // Devolver carga actualizada
    $stmtOut = $conn->prepare("SELECT c.*, {$fechaExprAlias} AS fecha_operativa, u.numero_unidad, u.vendedor, u.tipo_unidad, COALESCE(c.ruta_capturada, u.ruta) AS ruta
                               FROM cargas_combustible c
                               INNER JOIN unidades u ON u.id = c.unidad_id
                               WHERE c.id = ?");
    $stmtOut->execute([$cargaId]);
    $out = $stmtOut->fetch(PDO::FETCH_ASSOC);

    jsonResponse([
        'success' => true,
        'message' => 'Carga actualizada',
        'actual' => $out,
        'recalculo' => true,
        'rebuild' => $rebuild,
        'unidad_anterior_id' => $oldUnidadId,
        'unidad_nueva_id' => $newUnidadId,
    ]);
} catch (Exception $ex) {
    if ($conn->inTransaction()) {
        $conn->rollBack();
    }
    jsonResponse(['success' => false, 'message' => 'Error: ' . $ex->getMessage()], 500);
}
