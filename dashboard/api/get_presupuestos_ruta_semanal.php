<?php
// dashboard/api/get_presupuestos_ruta_semanal.php
require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/../../segmentos_helper.php';

header('Content-Type: application/json');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');
verificarAutenticacion();

try {
    $conn = getConnection();

    $cedis = isset($_GET['cedis']) ? (int)$_GET['cedis'] : 0;
    if (!in_array($cedis, [0, 1, 2, 3], true)) {
        $cedis = 0;
    }

    $stmt = $conn->query("SELECT ruta, dia_semana, litros_presupuesto, activo FROM presupuestos_ruta_semanal ORDER BY ruta ASC, dia_semana ASC");
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if ($cedis !== 0) {
        $rutasCatalogo = array_flip(getRutasCatalogo($conn, $cedis));
        $rows = array_values(array_filter($rows, static function ($row) use ($rutasCatalogo) {
            $ruta = trim((string)($row['ruta'] ?? ''));
            return $ruta !== '' && isset($rutasCatalogo[$ruta]);
        }));
    }

    $diasNombre = [
        0 => 'Lunes',
        1 => 'Martes',
        2 => 'Miércoles',
        3 => 'Jueves',
        4 => 'Viernes',
        5 => 'Sábado',
        6 => 'Domingo',
    ];

    foreach ($rows as &$r) {
        $r['dia_semana'] = (int)$r['dia_semana'];
        $r['litros_presupuesto'] = (float)$r['litros_presupuesto'];
        $r['activo'] = (int)$r['activo'];
        $r['dia_nombre'] = $diasNombre[$r['dia_semana']] ?? 'N/A';
    }
    unset($r);

    jsonResponse([
        'success' => true,
        'presupuestos' => $rows,
    ]);
} catch (PDOException $e) {
    if (stripos($e->getMessage(), 'presupuestos_ruta_semanal') !== false) {
        jsonResponse([
            'success' => false,
            'message' => 'Falta crear la tabla de presupuestos (presupuestos_ruta_semanal).',
        ], 500);
    }

    jsonResponse([
        'success' => false,
        'message' => 'Error al obtener presupuestos: ' . $e->getMessage(),
    ], 500);
} catch (Exception $e) {
    jsonResponse([
        'success' => false,
        'message' => 'Error al obtener presupuestos: ' . $e->getMessage(),
    ], 500);
}
