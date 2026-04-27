<?php
require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/../../segmentos_helper.php';

if (!function_exists('edColumnExists')) {
    function edColumnExists(PDO $conn, string $table, string $column): bool {
        $stmt = $conn->prepare("SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t AND COLUMN_NAME = :c");
        $stmt->execute(['t' => $table, 'c' => $column]);
        return (int)$stmt->fetchColumn() > 0;
    }
}

if (!function_exists('edParseArrayParam')) {
    function edParseArrayParam($value): array {
        if (is_array($value)) {
            $items = $value;
        } elseif (is_string($value) && trim($value) !== '') {
            $items = explode(',', $value);
        } else {
            return [];
        }

        $out = [];
        foreach ($items as $item) {
            $item = trim((string)$item);
            if ($item !== '') {
                $out[] = $item;
            }
        }
        return array_values(array_unique($out));
    }
}

if (!function_exists('edNormalizeTipoOperacion')) {
    function edNormalizeTipoOperacion(?string $value): string {
        $value = strtolower(trim((string)$value));
        return in_array($value, ['rutas', 'utilitarias', 'ambas'], true) ? $value : 'rutas';
    }
}

if (!function_exists('edNormalizeVista')) {
    function edNormalizeVista(?string $value): string {
        $value = strtolower(trim((string)$value));
        return in_array($value, ['consolidado', 'comparar'], true) ? $value : 'consolidado';
    }
}

if (!function_exists('edNormalizeCompararPor')) {
    function edNormalizeCompararPor(?string $value): string {
        $value = strtolower(trim((string)$value));
        return in_array($value, ['auto', 'ruta', 'unidad'], true) ? $value : 'auto';
    }
}

if (!function_exists('edNormalizeSeveridad')) {
    function edNormalizeSeveridad(?string $value): string {
        $value = strtolower(trim((string)$value));
        return in_array($value, ['operativa', 'estricta'], true) ? $value : 'operativa';
    }
}

if (!function_exists('edDateRangeDefaults')) {
    function edDateRangeDefaults(): array {
        $today = new DateTime();
        return [
            'desde' => $today->format('Y-m-01'),
            'hasta' => $today->format('Y-m-t'),
        ];
    }
}

if (!function_exists('edGetFiltros')) {
    function edGetFiltros(PDO $conn): array {
        $defaults = edDateRangeDefaults();
        $desde = trim((string)($_GET['desde'] ?? $defaults['desde']));
        $hasta = trim((string)($_GET['hasta'] ?? $defaults['hasta']));

        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $desde)) {
            $desde = $defaults['desde'];
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $hasta)) {
            $hasta = $defaults['hasta'];
        }
        if ($desde > $hasta) {
            [$desde, $hasta] = [$hasta, $desde];
        }

        $cedis = isset($_GET['cedis']) ? (int)$_GET['cedis'] : 0;
        if (!in_array($cedis, [0, 1, 2, 3], true)) {
            $cedis = 0;
        }

        $unidades = array_map('intval', edParseArrayParam($_GET['unidades'] ?? []));
        $unidades = array_values(array_filter(array_unique($unidades), static fn($id) => $id > 0));

        return [
            'desde' => $desde,
            'hasta' => $hasta,
            'tipo_operacion' => edNormalizeTipoOperacion($_GET['tipo_operacion'] ?? 'ambas'),
            'rutas' => edParseArrayParam($_GET['rutas'] ?? []),
            'unidades' => $unidades,
            'vista' => edNormalizeVista($_GET['vista'] ?? 'consolidado'),
            'comparar_por' => edNormalizeCompararPor($_GET['comparar_por'] ?? 'auto'),
            'severidad' => edNormalizeSeveridad($_GET['severidad'] ?? 'operativa'),
            'cedis' => edColumnExists($conn, 'unidades', 'cedis') ? $cedis : 0,
        ];
    }
}

if (!function_exists('edGetTipoWhere')) {
    function edGetTipoWhere(string $tipoOperacion, string $unidadAlias = 'u'): ?string {
        $prefix = $unidadAlias !== '' ? rtrim($unidadAlias, '.') . '.' : '';
        if ($tipoOperacion === 'utilitarias') {
            return "{$prefix}tipo_unidad = 'utilitaria'";
        }
        if ($tipoOperacion === 'rutas') {
            return "{$prefix}tipo_unidad IN ('venta', 'transporte')";
        }
        return null;
    }
}

if (!function_exists('edBuildCargaWhere')) {
    function edBuildCargaWhere(PDO $conn, array $filtros, string $cargaAlias = 'c', string $unidadAlias = 'u'): array {
        $fechaExpr = getFechaOperativaCargaExpr($conn, $cargaAlias);
        $rutaExpr = getRutaHistoricaExpr($conn, $cargaAlias, $unidadAlias);

        $estadoClause = "({$cargaAlias}.estado IS NULL OR {$cargaAlias}.estado != 'rechazado')";
        if (($filtros['severidad'] ?? 'operativa') === 'estricta') {
            // Modo estricta: pensado para cuadrar contra el reporte de gasolinera.
            // Solo contar cargas importadas del CSV.
            $estadoClause .= " AND ({$cargaAlias}.observaciones IS NOT NULL AND ({$cargaAlias}.observaciones LIKE '%[IMPORTADO GASOLINERA]%' OR {$cargaAlias}.observaciones LIKE '%[IMPORTADO EXCEL]%'))";
        }
        $clauses = [
            "DATE({$fechaExpr}) BETWEEN :desde AND :hasta",
            $estadoClause,
        ];
        $params = [
            'desde' => $filtros['desde'],
            'hasta' => $filtros['hasta'],
        ];

        $tipoWhere = edGetTipoWhere($filtros['tipo_operacion'], $unidadAlias);
        if ($tipoWhere) {
            $clauses[] = $tipoWhere;
        }

        if (!empty($filtros['cedis'])) {
            $cedisFiltro = (int)$filtros['cedis'];
            $unidadIdExpr = edColumnExists($conn, 'cargas_combustible', 'unidad_id_calculo')
                ? "COALESCE({$cargaAlias}.unidad_id_calculo, {$cargaAlias}.unidad_id)"
                : "{$cargaAlias}.unidad_id";
            $cedisOverrideExpr = edColumnExists($conn, 'cargas_combustible', 'cedis_override')
                ? "{$cargaAlias}.cedis_override"
                : '';
            $cedisWhere = buildCedisHistoricoWhere(
                $conn,
                $cedisFiltro,
                $unidadIdExpr,
                $fechaExpr,
                $rutaExpr,
                $cedisOverrideExpr
            );
            if ($cedisWhere['sql'] !== '') {
                $clauses[] = $cedisWhere['sql'];
                $params = array_merge($params, $cedisWhere['params']);
            }
        }

        if (!empty($filtros['rutas'])) {
            $routePlaceholders = [];
            foreach (array_values($filtros['rutas']) as $idx => $ruta) {
                $ph = 'ruta_' . $idx;
                $routePlaceholders[] = ':' . $ph;
                $params[$ph] = $ruta;
            }
            $clauses[] = "{$rutaExpr} IN (" . implode(', ', $routePlaceholders) . ")";
        }

        if (!empty($filtros['unidades'])) {
            $unitPlaceholders = [];
            foreach (array_values($filtros['unidades']) as $idx => $unidadId) {
                $ph = 'unidad_' . $idx;
                $unitPlaceholders[] = ':' . $ph;
                $params[$ph] = (int)$unidadId;
            }
            $clauses[] = "{$unidadAlias}.id IN (" . implode(', ', $unitPlaceholders) . ")";
        }

        return [
            'where_sql' => implode("\n  AND ", $clauses),
            'params' => $params,
            'fecha_expr' => $fechaExpr,
            'ruta_expr' => $rutaExpr,
        ];
    }
}

if (!function_exists('edResolveCompararPor')) {
    function edResolveCompararPor(array $filtros): ?string {
        if (($filtros['vista'] ?? 'consolidado') !== 'comparar') {
            return null;
        }

        $compararPor = $filtros['comparar_por'] ?? 'auto';
        if ($compararPor !== 'auto') {
            return $compararPor;
        }

        if (count($filtros['rutas'] ?? []) > 1) {
            return 'ruta';
        }

        if (count($filtros['unidades'] ?? []) > 1) {
            return 'unidad';
        }

        return !empty($filtros['rutas']) ? 'ruta' : 'unidad';
    }
}

if (!function_exists('edGetBudgetRoutes')) {
    function edGetBudgetRoutes(PDO $conn, array $filtros): array {
        if (($filtros['tipo_operacion'] ?? 'rutas') === 'utilitarias') {
            return ['routes' => [], 'partial_reference' => false];
        }

        if (!empty($filtros['rutas'])) {
            return [
                'routes' => array_values(array_unique($filtros['rutas'])),
                'partial_reference' => !empty($filtros['unidades']),
            ];
        }

        $sql = "SELECT DISTINCT ruta FROM unidades WHERE activo = 1 AND ruta IS NOT NULL AND ruta != ''";
        $params = [];
        $clauses = [];
        $tipoWhere = edGetTipoWhere($filtros['tipo_operacion'] ?? 'rutas', '');
        if ($tipoWhere) {
            $clauses[] = $tipoWhere;
        }
        if (!empty($filtros['cedis'])) {
            $clauses[] = "(CASE WHEN ruta = '217' THEN 2 ELSE COALESCE(cedis, 1) END) = :cedis";
            $params['cedis'] = (int)$filtros['cedis'];
        }
        if (!empty($filtros['unidades'])) {
            $placeholders = [];
            foreach (array_values($filtros['unidades']) as $idx => $unidadId) {
                $ph = 'unidad_budget_' . $idx;
                $placeholders[] = ':' . $ph;
                $params[$ph] = (int)$unidadId;
            }
            $clauses[] = "id IN (" . implode(', ', $placeholders) . ")";
        }
        if ($clauses) {
            $sql .= ' AND ' . implode(' AND ', $clauses);
        }
        $sql .= ' ORDER BY ruta ASC';

        $stmt = $conn->prepare($sql);
        $stmt->execute($params);
        return [
            'routes' => array_values(array_filter(array_map('trim', $stmt->fetchAll(PDO::FETCH_COLUMN)))),
            'partial_reference' => !empty($filtros['unidades']),
        ];
    }
}

if (!function_exists('edGetCatalogRoutes')) {
    function edGetCatalogRoutes(PDO $conn, array $filtros): array {
        if (($filtros['tipo_operacion'] ?? 'rutas') === 'utilitarias') {
            return [];
        }

        $rutas = getRutasCatalogo($conn, (int)($filtros['cedis'] ?? 0));
        sort($rutas, SORT_NATURAL | SORT_FLAG_CASE);
        return $rutas;
    }
}

if (!function_exists('edGetCatalogUnits')) {
    function edGetCatalogUnits(PDO $conn, array $filtros): array {
        $sql = "SELECT id, numero_unidad, ruta, tipo_unidad FROM unidades WHERE activo = 1";
        $params = [];
        $clauses = [];

        $tipoWhere = edGetTipoWhere($filtros['tipo_operacion'] ?? 'rutas', '');
        if ($tipoWhere) {
            $clauses[] = $tipoWhere;
        }

        if (!empty($filtros['cedis']) && edColumnExists($conn, 'unidades', 'cedis')) {
            $clauses[] = 'cedis = :cedis';
            $params['cedis'] = (int)$filtros['cedis'];
        }

        if (!empty($filtros['rutas'])) {
            $routePlaceholders = [];
            foreach (array_values($filtros['rutas']) as $idx => $ruta) {
                $ph = 'catalog_route_' . $idx;
                $routePlaceholders[] = ':' . $ph;
                $params[$ph] = $ruta;
            }
            $clauses[] = 'ruta IN (' . implode(', ', $routePlaceholders) . ')';
        }

        if ($clauses) {
            $sql .= ' AND ' . implode(' AND ', $clauses);
        }

        $sql .= ' ORDER BY numero_unidad DESC';

        $stmt = $conn->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }
}

if (!function_exists('edGetBudgetMap')) {
    function edGetBudgetMap(PDO $conn, array $routes): array {
        if (empty($routes)) {
            return [];
        }

        $placeholders = [];
        $params = [];
        foreach (array_values($routes) as $idx => $route) {
            $ph = 'budget_route_' . $idx;
            $placeholders[] = ':' . $ph;
            $params[$ph] = $route;
        }

        $stmt = $conn->prepare("SELECT ruta, dia_semana, litros_presupuesto FROM presupuestos_ruta_semanal WHERE activo = 1 AND ruta IN (" . implode(', ', $placeholders) . ")");
        $stmt->execute($params);
        $map = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $ruta = trim((string)($row['ruta'] ?? ''));
            $dia = (int)($row['dia_semana'] ?? -1);
            if ($ruta === '' || $dia < 0 || $dia > 6) {
                continue;
            }
            $map[$ruta][$dia] = (float)($row['litros_presupuesto'] ?? 0);
        }
        return $map;
    }
}

if (!function_exists('edEnumerateDates')) {
    function edEnumerateDates(string $desde, string $hasta): array {
        $dates = [];
        $current = new DateTime($desde);
        $end = new DateTime($hasta);
        while ($current <= $end) {
            $dates[] = $current->format('Y-m-d');
            $current->modify('+1 day');
        }
        return $dates;
    }
}
