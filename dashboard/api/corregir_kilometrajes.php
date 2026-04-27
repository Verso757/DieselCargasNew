<?php
// dashboard/api/corregir_kilometrajes.php - Corrige kilometrajes (actual y/o anterior) y recalcula toda la unidad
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

$cargaActualId = isset($payload['carga_actual_id']) ? (int)$payload['carga_actual_id'] : 0;
$nuevoKmActual = isset($payload['kilometraje_actual']) ? (int)$payload['kilometraje_actual'] : null;

$cargaAnteriorId = isset($payload['carga_anterior_id']) ? (int)$payload['carga_anterior_id'] : 0;
$nuevoKmAnterior = array_key_exists('kilometraje_anterior', $payload) ? (int)$payload['kilometraje_anterior'] : null;

if ($cargaActualId <= 0 || $nuevoKmActual === null) {
    jsonResponse(['success' => false, 'message' => 'Datos incompletos'], 400);
}

try {
    $hasFechaCaptura = columnExists($conn, 'cargas_combustible', 'fecha_captura_dispositivo');
    $fechaExprAlias = $hasFechaCaptura ? 'COALESCE(c.fecha_captura_dispositivo, c.fecha_carga)' : 'c.fecha_carga';
    ensureSegmentosSchema($conn);

    $conn->beginTransaction();

    // Traer carga actual para unidad_id
    $stmt = $conn->prepare("SELECT id, unidad_id FROM cargas_combustible WHERE id = ?");
    $stmt->execute([$cargaActualId]);
    $cargaActual = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$cargaActual) {
        throw new Exception('Carga actual no encontrada');
    }

    $unidadId = (int)$cargaActual['unidad_id'];

    // Actualizar km actual
    $updAct = $conn->prepare("UPDATE cargas_combustible SET kilometraje_actual = :km WHERE id = :id");
    $updAct->execute(['km' => $nuevoKmActual, 'id' => $cargaActualId]);

    // Si mandan corrección para la anterior, validar que sea misma unidad
    if ($cargaAnteriorId > 0 && $nuevoKmAnterior !== null) {
        $stmtA = $conn->prepare("SELECT id, unidad_id FROM cargas_combustible WHERE id = ?");
        $stmtA->execute([$cargaAnteriorId]);
        $cargaAnt = $stmtA->fetch(PDO::FETCH_ASSOC);
        if (!$cargaAnt) {
            throw new Exception('Carga anterior no encontrada');
        }
        if ((int)$cargaAnt['unidad_id'] !== $unidadId) {
            throw new Exception('La carga anterior no pertenece a la misma unidad');
        }

        $updAnt = $conn->prepare("UPDATE cargas_combustible SET kilometraje_actual = :km WHERE id = :id");
        $updAnt->execute(['km' => $nuevoKmAnterior, 'id' => $cargaAnteriorId]);
    }

    // Recalcular con segmentación operativa completa
    $rebuild = rebuildSegmentContextsAndCalculations($conn);

    // Devolver datos actualizados (carga actual + anterior inmediata real)
    $stmtOut = $conn->prepare("SELECT c.*, {$fechaExprAlias} AS fecha_operativa, u.numero_unidad, u.vendedor, u.tipo_unidad, COALESCE(c.ruta_capturada, u.ruta) AS ruta
                               FROM cargas_combustible c
                               INNER JOIN unidades u ON u.id = c.unidad_id
                               WHERE c.id = ?");
    $stmtOut->execute([$cargaActualId]);
    $actualUpd = $stmtOut->fetch(PDO::FETCH_ASSOC);

    $anteriorUpd = null;
    if ($actualUpd) {
        $fechaOperativa = $actualUpd['fecha_operativa'] ?? $actualUpd['fecha_carga'];
                $stmtPrev = $conn->prepare("
                        SELECT c.*, {$fechaExprAlias} AS fecha_operativa
                        FROM cargas_combustible c
                        WHERE c.unidad_id = :uid
                            AND (c.estado IS NULL OR c.estado != 'rechazado')
                            AND (
                                {$fechaExprAlias} < :fecha1
                                OR ({$fechaExprAlias} = :fecha2 AND c.id < :id)
                            )
                        ORDER BY fecha_operativa DESC, c.id DESC
                        LIMIT 1
                ");
        $stmtPrev->execute([
            'uid' => $unidadId,
                        'fecha1' => $fechaOperativa,
                        'fecha2' => $fechaOperativa,
            'id' => $cargaActualId,
        ]);
        $anteriorUpd = $stmtPrev->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    $conn->commit();

    jsonResponse([
        'success' => true,
        'message' => 'Corrección guardada y recalculada',
        'unidad_id' => $unidadId,
        'rebuild' => $rebuild,
        'actual' => $actualUpd,
        'anterior' => $anteriorUpd,
    ]);
} catch (Exception $ex) {
    if ($conn->inTransaction()) {
        $conn->rollBack();
    }
    jsonResponse(['success' => false, 'message' => 'Error: ' . $ex->getMessage()], 500);
}
