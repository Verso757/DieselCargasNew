<?php
// dashboard/api/get_taller_gastos_dashboard.php
require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/../../taller_gastos_helper.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');

verificarAutenticacion();

$conn = getConnection();
ensureTallerGastosSchema($conn);

$cedis = isset($_GET['cedis']) ? (int)$_GET['cedis'] : 0;
if (!in_array($cedis, [0, 1, 2, 3], true)) {
    $cedis = 0;
}

$anio = isset($_GET['anio']) ? (int)$_GET['anio'] : 0;
$mes = isset($_GET['mes']) ? (int)$_GET['mes'] : 0;
if ($mes < 0 || $mes > 12) $mes = 0;

$categoria = isset($_GET['categoria']) ? trim((string)$_GET['categoria']) : '';
$rubro = isset($_GET['rubro']) ? trim((string)$_GET['rubro']) : '';
$descripcion = isset($_GET['descripcion']) ? trim((string)$_GET['descripcion']) : '';
$unidad = isset($_GET['unidad']) ? trim((string)$_GET['unidad']) : '';

function buildWhereTg(int $cedis, int $anio, int $mes, string $categoria, string $rubro, string $descripcion, string $unidad, array $exclude = []): array {
    $where = [];
    $params = [];

    if ($anio > 0 && !in_array('anio', $exclude, true)) {
        $where[] = 'anio = :anio';
        $params['anio'] = $anio;
    }
    if ($mes > 0 && !in_array('mes', $exclude, true)) {
        $where[] = 'mes = :mes';
        $params['mes'] = $mes;
    }
    if ($cedis > 0 && !in_array('cedis', $exclude, true)) {
        $where[] = 'cedis = :cedis';
        $params['cedis'] = $cedis;
    }
    if ($categoria !== '' && !in_array('categoria', $exclude, true)) {
        $where[] = 'categoria = :categoria';
        $params['categoria'] = $categoria;
    }
    if ($rubro !== '' && !in_array('rubro', $exclude, true)) {
        $where[] = 'rubro = :rubro';
        $params['rubro'] = $rubro;
    }
    if ($descripcion !== '' && !in_array('descripcion', $exclude, true)) {
        $where[] = 'descripcion = :descripcion';
        $params['descripcion'] = $descripcion;
    }
    if ($unidad !== '' && !in_array('unidad', $exclude, true)) {
        $where[] = 'unidad = :unidad';
        $params['unidad'] = $unidad;
    }

    $sql = '';
    if ($where) {
        $sql = 'WHERE ' . implode(' AND ', $where);
    }

    return [$sql, $params];
}

function fetchAllAssoc(PDOStatement $stmt): array {
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    return is_array($rows) ? $rows : [];
}

try {
    // Years list (ignora filtros)
    $yearsStmt = $conn->query('SELECT DISTINCT anio FROM taller_gastos WHERE anio > 0 ORDER BY anio DESC');
    $years = array_values(array_filter(array_map('intval', $yearsStmt ? $yearsStmt->fetchAll(PDO::FETCH_COLUMN) : [])));

    // Meses disponibles por año (opcional)
    $months = [];
    if ($anio > 0) {
        $stmtM = $conn->prepare('SELECT DISTINCT mes FROM taller_gastos WHERE anio = :anio AND mes BETWEEN 1 AND 12 ORDER BY mes ASC');
        $stmtM->execute(['anio' => $anio]);
        $months = array_values(array_filter(array_map('intval', $stmtM->fetchAll(PDO::FETCH_COLUMN) ?: [])));
    }

    // Total general (aplica todos los filtros)
    [$whereAll, $paramsAll] = buildWhereTg($cedis, $anio, $mes, $categoria, $rubro, $descripcion, $unidad, []);
    $stmtTotal = $conn->prepare("SELECT COALESCE(SUM(total), 0) AS total FROM taller_gastos {$whereAll}");
    $stmtTotal->execute($paramsAll);
    $grandTotal = (float)($stmtTotal->fetchColumn() ?: 0);

    // Totales por CEDIS (ignora filtro cedis)
    [$whereCedis, $paramsCedis] = buildWhereTg($cedis, $anio, $mes, $categoria, $rubro, $descripcion, $unidad, ['cedis']);
    $stmt = $conn->prepare("SELECT cedis, COALESCE(MAX(cedis_nombre), '') AS nombre, COALESCE(SUM(total), 0) AS total
        FROM taller_gastos
        {$whereCedis}
        GROUP BY cedis
        ORDER BY total DESC");
    $stmt->execute($paramsCedis);
    $byCedis = fetchAllAssoc($stmt);

    // Totales por categoría (ignora filtro categoria)
    [$whereCat, $paramsCat] = buildWhereTg($cedis, $anio, $mes, $categoria, $rubro, $descripcion, $unidad, ['categoria']);
    $stmt = $conn->prepare("SELECT categoria, COALESCE(SUM(total), 0) AS total
        FROM taller_gastos
        {$whereCat}
        GROUP BY categoria
        ORDER BY total DESC");
    $stmt->execute($paramsCat);
    $byCategoria = fetchAllAssoc($stmt);

    // Top rubros (ignora filtro rubro)
    [$whereR, $paramsR] = buildWhereTg($cedis, $anio, $mes, $categoria, $rubro, $descripcion, $unidad, ['rubro']);
    $stmt = $conn->prepare("SELECT rubro, COALESCE(SUM(total), 0) AS total
        FROM taller_gastos
        {$whereR}
        GROUP BY rubro
        ORDER BY total DESC
        LIMIT 20");
    $stmt->execute($paramsR);
    $topRubros = fetchAllAssoc($stmt);

    // Asegurar que el rubro seleccionado aparezca aunque no esté en el top
    if ($rubro !== '') {
        $exists = false;
        foreach ($topRubros as $rr) {
            if (isset($rr['rubro']) && (string)$rr['rubro'] === $rubro) {
                $exists = true;
                break;
            }
        }
        if (!$exists) {
            $whereSel = $whereR ? ($whereR . ' AND rubro = :sel_rubro') : 'WHERE rubro = :sel_rubro';
            $paramsSel = $paramsR;
            $paramsSel['sel_rubro'] = $rubro;
            $stmtSel = $conn->prepare("SELECT rubro, COALESCE(SUM(total), 0) AS total FROM taller_gastos {$whereSel} GROUP BY rubro");
            $stmtSel->execute($paramsSel);
            $rowSel = $stmtSel->fetch(PDO::FETCH_ASSOC);
            if (is_array($rowSel) && isset($rowSel['rubro'])) {
                $topRubros[] = $rowSel;
            }
        }
    }

    // Top descripciones (ignora filtro descripcion)
    [$whereD, $paramsD] = buildWhereTg($cedis, $anio, $mes, $categoria, $rubro, $descripcion, $unidad, ['descripcion']);
    $stmt = $conn->prepare("SELECT descripcion, COALESCE(SUM(total), 0) AS total
        FROM taller_gastos
        {$whereD}
        GROUP BY descripcion
        ORDER BY total DESC
        LIMIT 30");
    $stmt->execute($paramsD);
    $topDescripciones = fetchAllAssoc($stmt);

    // Asegurar que la descripción seleccionada aparezca aunque no esté en el top
    if ($descripcion !== '') {
        $exists = false;
        foreach ($topDescripciones as $dd) {
            if (isset($dd['descripcion']) && (string)$dd['descripcion'] === $descripcion) {
                $exists = true;
                break;
            }
        }
        if (!$exists) {
            $whereSel = $whereD ? ($whereD . ' AND descripcion = :sel_descripcion') : 'WHERE descripcion = :sel_descripcion';
            $paramsSel = $paramsD;
            $paramsSel['sel_descripcion'] = $descripcion;
            $stmtSel = $conn->prepare("SELECT descripcion, COALESCE(SUM(total), 0) AS total FROM taller_gastos {$whereSel} GROUP BY descripcion");
            $stmtSel->execute($paramsSel);
            $rowSel = $stmtSel->fetch(PDO::FETCH_ASSOC);
            if (is_array($rowSel) && isset($rowSel['descripcion'])) {
                $topDescripciones[] = $rowSel;
            }
        }
    }

    // Total por semana (aplica todos los filtros)
    $stmt = $conn->prepare("SELECT semana, COALESCE(SUM(total), 0) AS total
        FROM taller_gastos
        {$whereAll}
        GROUP BY semana
        ORDER BY semana ASC");
    $stmt->execute($paramsAll);
    $bySemana = fetchAllAssoc($stmt);

    // Top unidades (ignora filtro unidad)
    [$whereU, $paramsU] = buildWhereTg($cedis, $anio, $mes, $categoria, $rubro, $descripcion, $unidad, ['unidad']);
    $stmt = $conn->prepare("SELECT unidad, COALESCE(SUM(total), 0) AS total
        FROM taller_gastos
        {$whereU}
        GROUP BY unidad
        ORDER BY total DESC
        LIMIT 20");
    $stmt->execute($paramsU);
    $topUnidades = fetchAllAssoc($stmt);

    // Asegurar que la unidad seleccionada aparezca aunque no esté en el top
    if ($unidad !== '') {
        $exists = false;
        foreach ($topUnidades as $uu) {
            if (isset($uu['unidad']) && (string)$uu['unidad'] === $unidad) {
                $exists = true;
                break;
            }
        }
        if (!$exists) {
            $whereSel = $whereU ? ($whereU . ' AND unidad = :sel_unidad') : 'WHERE unidad = :sel_unidad';
            $paramsSel = $paramsU;
            $paramsSel['sel_unidad'] = $unidad;
            $stmtSel = $conn->prepare("SELECT unidad, COALESCE(SUM(total), 0) AS total FROM taller_gastos {$whereSel} GROUP BY unidad");
            $stmtSel->execute($paramsSel);
            $rowSel = $stmtSel->fetch(PDO::FETCH_ASSOC);
            if (is_array($rowSel) && isset($rowSel['unidad'])) {
                $topUnidades[] = $rowSel;
            }
        }
    }

    jsonResponse([
        'success' => true,
        'filters' => [
            'cedis' => $cedis,
            'anio' => $anio,
            'mes' => $mes,
            'categoria' => $categoria,
            'rubro' => $rubro,
            'descripcion' => $descripcion,
            'unidad' => $unidad,
        ],
        'meta' => [
            'years' => $years,
            'months' => $months,
        ],
        'totals' => [
            'grand' => $grandTotal,
            'cedis' => $byCedis,
            'categoria' => $byCategoria,
            'rubros' => $topRubros,
            'descripciones' => $topDescripciones,
            'semanas' => $bySemana,
            'unidades' => $topUnidades,
        ],
    ]);
} catch (Throwable $e) {
    error_log('get_taller_gastos_dashboard error: ' . $e->getMessage());
    jsonResponse(['success' => false, 'message' => 'Error al cargar el dashboard de gastos.'], 500);
}
