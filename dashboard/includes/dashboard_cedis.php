<?php
declare(strict_types=1);

/**
 * Catálogo de CEDIS: intenta leer IDs distintos desde unidades.cedis; si falla, usa 1–3.
 *
 * @return list<array{id:int, nombre:string}>
 */
function dashboard_cedis_physical_list(?PDO $conn): array {
    $defaultLabels = [
        1 => 'Mochis',
        2 => 'Guasave',
        3 => 'Culiacán',
    ];
    $ids = [1, 2, 3];

    if ($conn instanceof PDO) {
        try {
            $q = $conn->query("SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
                WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'unidades' AND COLUMN_NAME = 'cedis'");
            if ($q && (int) $q->fetchColumn() > 0) {
                $st = $conn->query('SELECT DISTINCT CAST(cedis AS UNSIGNED) AS cid FROM unidades WHERE cedis IS NOT NULL ORDER BY cid');
                $rows = $st ? $st->fetchAll(PDO::FETCH_COLUMN) : [];
                $parsed = [];
                foreach ($rows as $v) {
                    $n = (int) $v;
                    if ($n > 0) {
                        $parsed[] = $n;
                    }
                }
                if ($parsed !== []) {
                    $ids = $parsed;
                }
            }
        } catch (Throwable $e) {
            // mantener ids por defecto
        }
    }

    $out = [];
    foreach ($ids as $id) {
        $out[] = [
            'id' => $id,
            'nombre' => $defaultLabels[$id] ?? ('CEDIS ' . $id),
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
