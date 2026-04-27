<?php
// dashboard/api/actualizar_evidencia.php
require_once __DIR__ . '/../../config.php';

header('Content-Type: application/json');

verificarAutenticacion();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Método no permitido']);
    exit;
}

$data = json_decode(file_get_contents('php://input'), true);

if (!isset($data['id']) || !isset($data['kilometraje_actual']) || !isset($data['litros_cargados'])) {
    echo json_encode(['success' => false, 'message' => 'Datos incompletos']);
    exit;
}

$id = $data['id'];
$kilometraje_actual = floatval($data['kilometraje_actual']);
$litros_cargados = floatval($data['litros_cargados']);

$conn = getConnection();

try {
    $conn->beginTransaction();

    // 1. Obtener datos actuales de la carga
    $stmt = $conn->prepare("SELECT *, COALESCE(fecha_captura_dispositivo, fecha_carga) AS fecha_operativa FROM cargas_combustible WHERE id = ?");
    $stmt->execute([$id]);
    $carga = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$carga) {
        throw new Exception("Carga no encontrada");
    }

    $unidad_id = $carga['unidad_id'];
    $fecha_operativa = $carga['fecha_operativa'] ?? $carga['fecha_carga'];

    // 2. Buscar la carga anterior para obtener el kilometraje anterior
    // Buscamos la carga de la misma unidad con fecha anterior o misma fecha pero ID menor
    $stmtPrev = $conn->prepare("
        SELECT * FROM cargas_combustible 
        WHERE unidad_id = ? 
        AND (
            COALESCE(fecha_captura_dispositivo, fecha_carga) < ?
            OR (COALESCE(fecha_captura_dispositivo, fecha_carga) = ? AND id < ?)
        )
        ORDER BY COALESCE(fecha_captura_dispositivo, fecha_carga) DESC, id DESC 
        LIMIT 1
    ");
    $stmtPrev->execute([$unidad_id, $fecha_operativa, $fecha_operativa, $id]);
    $cargaAnterior = $stmtPrev->fetch(PDO::FETCH_ASSOC);

    $kilometraje_anterior = 0;
    $diferencia_km = 0;
    $rendimiento = 0;

    if ($cargaAnterior) {
        $kilometraje_anterior = floatval($cargaAnterior['kilometraje_actual']);
        $diferencia_km = $kilometraje_actual - $kilometraje_anterior;
        
        if ($litros_cargados > 0) {
            $rendimiento = $diferencia_km / $litros_cargados;
        }
    } else {
        // Si no hay carga anterior, asumimos que es la primera o no podemos calcular diferencia
        // Podríamos usar el kilometraje_anterior que ya tenía si queremos, pero mejor recalculamos si es posible.
        // Si es la primera carga, diferencia_km podría ser 0 o basada en un kilometraje inicial de la unidad.
        // Por ahora, mantenemos la lógica de guardar_carga.php si es posible, pero aquí estamos editando.
        // Si no hay anterior, diferencia y rendimiento son 0 o null.
        $kilometraje_anterior = 0; // O null
    }

    // 3. Actualizar la carga actual
    $stmtUpdate = $conn->prepare("
        UPDATE cargas_combustible 
        SET kilometraje_actual = ?, 
            litros_cargados = ?,
            kilometraje_anterior = ?,
            diferencia_km = ?,
            rendimiento = ?
        WHERE id = ?
    ");
    
    $stmtUpdate->execute([
        $kilometraje_actual,
        $litros_cargados,
        $kilometraje_anterior,
        $diferencia_km,
        $rendimiento,
        $id
    ]);

    // 4. (Opcional pero recomendado) Actualizar la SIGUIENTE carga si existe
    // La siguiente carga tendrá como kilometraje_anterior el nuevo kilometraje_actual de esta carga
    $stmtNext = $conn->prepare("
        SELECT * FROM cargas_combustible 
        WHERE unidad_id = ? 
        AND (
            COALESCE(fecha_captura_dispositivo, fecha_carga) > ?
            OR (COALESCE(fecha_captura_dispositivo, fecha_carga) = ? AND id > ?)
        )
        ORDER BY COALESCE(fecha_captura_dispositivo, fecha_carga) ASC, id ASC 
        LIMIT 1
    ");
    $stmtNext->execute([$unidad_id, $fecha_operativa, $fecha_operativa, $id]);
    $cargaSiguiente = $stmtNext->fetch(PDO::FETCH_ASSOC);

    if ($cargaSiguiente) {
        $next_km_anterior = $kilometraje_actual;
        $next_km_actual = floatval($cargaSiguiente['kilometraje_actual']);
        $next_diferencia = $next_km_actual - $next_km_anterior;
        $next_litros = floatval($cargaSiguiente['litros_cargados']);
        $next_rendimiento = ($next_litros > 0) ? ($next_diferencia / $next_litros) : 0;

        $stmtUpdateNext = $conn->prepare("
            UPDATE cargas_combustible 
            SET kilometraje_anterior = ?,
                diferencia_km = ?,
                rendimiento = ?
            WHERE id = ?
        ");
        $stmtUpdateNext->execute([
            $next_km_anterior,
            $next_diferencia,
            $next_rendimiento,
            $cargaSiguiente['id']
        ]);
    }

    $conn->commit();

    echo json_encode([
        'success' => true, 
        'message' => 'Carga actualizada y recalculada correctamente',
        'datos' => [
            'kilometraje_actual' => $kilometraje_actual,
            'litros_cargados' => $litros_cargados,
            'rendimiento' => $rendimiento,
            'diferencia_km' => $diferencia_km
        ]
    ]);

} catch (Exception $e) {
    $conn->rollBack();
    echo json_encode(['success' => false, 'message' => 'Error al actualizar: ' . $e->getMessage()]);
}
