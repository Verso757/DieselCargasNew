<?php
declare(strict_types=1);

/**
 * Catálogo de CEDIS: intenta leer IDs distintos desde unidades.cedis; si falla, usa 1–3.
 *
 * @return list<array{id:int, nombre:string}>
 */
function dashboard_cedis_physical_list(?PDO $conn): array {
    $out = [];

    if ($conn instanceof PDO) {
        try {
            $stmt = $conn->query("SELECT id, nombre FROM cedis WHERE activo = 1 ORDER BY id ASC");
            if ($stmt) {
                while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                    $out[] = [
                        'id' => (int)$row['id'],
                        'nombre' => $row['nombre']
                    ];
                }
                return $out;
            }
        } catch (Throwable $e) {
            // mantener ids por defecto
        }
    }

    // Fallback de emergencia si falla la BD
    if (empty($out)) {
        $out = [
            ['id' => 1, 'nombre' => 'Mochis'],
            ['id' => 2, 'nombre' => 'Guasave'],
            ['id' => 3, 'nombre' => 'Culiacán']
        ];
    }

    return $out;
}

/**
 * Opciones para filtros (incluye "Todos" con id 0).
 *
 * @return list<array{id:int, nombre:string}>
 */
function dashboard_cedis_filter_options(?PDO $conn): array {
    $items = dashboard_cedis_physical_list($conn);
    return array_merge(
        [['id' => 0, 'nombre' => 'Todos']],
        $items
    );
}
