<?php
// dashboard/api/get_unidades_sin_carga.php
require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/../../segmentos_helper.php';

header('Content-Type: application/json');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');
verificarAutenticacion();

$conn = getConnection();

$soloVenta = isset($_GET['solo_venta']) ? (int)$_GET['solo_venta'] : 1;
$tipoUnidad = isset($_GET['tipo_unidad']) ? $_GET['tipo_unidad'] : null;
$tiposValidos = ['venta','utilitaria','todas'];
if ($tipoUnidad !== null && !in_array($tipoUnidad, $tiposValidos, true)) {
    $tipoUnidad = 'venta';
}
$mes = isset($_GET['mes']) ? $_GET['mes'] : null; // YYYY-MM
$dias = isset($_GET['dias']) ? (int)$_GET['dias'] : null;
$desde = isset($_GET['desde']) ? $_GET['desde'] : null; // YYYY-MM-DD
$hasta = isset($_GET['hasta']) ? $_GET['hasta'] : null; // YYYY-MM-DD

$cedis = isset($_GET['cedis']) ? (int)$_GET['cedis'] : 0;
if (!in_array($cedis, [0, 1, 2, 3], true)) {
    $cedis = 0;
}

try {
    // Asegurar tabla de justificaciones "no cargó"
    $conn->exec("CREATE TABLE IF NOT EXISTS no_cargo (
        id INT AUTO_INCREMENT PRIMARY KEY,
        unidad_id INT NOT NULL,
        fecha DATE NOT NULL,
        usuario_id INT NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uq_no_cargo_unidad_fecha (unidad_id, fecha),
        INDEX idx_no_cargo_fecha (fecha),
        INDEX idx_no_cargo_unidad (unidad_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    // Construir rango de fechas
    $whereFechas = '';
    $params = [];
    $whereFechasNc = '';

    if ($mes) {
        $fechaInicio = $mes . '-01';
        $fechaFin = date('Y-m-t', strtotime($fechaInicio)) . ' 23:59:59';
        $whereFechas = 'COALESCE(c.fecha_captura_dispositivo, c.fecha_carga) BETWEEN :inicio AND :fin';
        $params[':inicio'] = $fechaInicio;
        $params[':fin'] = $fechaFin;

        // no_cargo guarda DATE
        $whereFechasNc = 'nc.fecha BETWEEN :inicio_nc AND :fin_nc';
        $params[':inicio_nc'] = $fechaInicio;
        $params[':fin_nc'] = date('Y-m-t', strtotime($fechaInicio));
    } elseif ($desde && $hasta) {
        $whereFechas = 'COALESCE(c.fecha_captura_dispositivo, c.fecha_carga) BETWEEN :inicio AND :fin';
        $params[':inicio'] = $desde;
        $params[':fin'] = $hasta . ' 23:59:59';

        $whereFechasNc = 'nc.fecha BETWEEN :inicio_nc AND :fin_nc';
        $params[':inicio_nc'] = $desde;
        $params[':fin_nc'] = $hasta;
    } elseif ($dias !== null) {
        if ($dias <= 1) {
            $whereFechas = 'DATE(COALESCE(c.fecha_captura_dispositivo, c.fecha_carga)) = CURDATE()';
            $whereFechasNc = 'nc.fecha = CURDATE()';
        } else {
            $whereFechas = 'COALESCE(c.fecha_captura_dispositivo, c.fecha_carga) >= DATE_SUB(NOW(), INTERVAL :dias DAY)';
            $params[':dias'] = $dias;
            $whereFechasNc = 'nc.fecha >= DATE_SUB(CURDATE(), INTERVAL :dias_nc DAY)';
            $params[':dias_nc'] = $dias;
        }
    } else {
        // Por defecto últimos 7 días
        $whereFechas = 'COALESCE(c.fecha_captura_dispositivo, c.fecha_carga) >= DATE_SUB(NOW(), INTERVAL :dias DAY)';
        $params[':dias'] = 7;
        $whereFechasNc = 'nc.fecha >= DATE_SUB(CURDATE(), INTERVAL :dias_nc DAY)';
        $params[':dias_nc'] = 7;
    }

    if ($tipoUnidad === 'todas') {
        $tipoClause = '';
    } elseif ($tipoUnidad) {
        $tipoClause = "u.tipo_unidad = :tipo_unidad AND";
    } else {
        $tipoClause = $soloVenta ? "u.tipo_unidad = 'venta' AND" : '';
    }

    $cedisClause = $cedis !== 0 ? " AND u.cedis = :cedis" : '';

    $ultimoRutaJoin = "
        LEFT JOIN (
            SELECT c1.unidad_id, COALESCE(c1.ruta_capturada, u1.ruta) AS ruta_ultima
            FROM cargas_combustible c1
            INNER JOIN unidades u1 ON u1.id = c1.unidad_id
            INNER JOIN (
                SELECT unidad_id, MAX(id) AS max_id
                FROM cargas_combustible
                WHERE estado IS NULL OR estado != 'rechazado'
                GROUP BY unidad_id
            ) ult ON ult.max_id = c1.id
        ) ru ON ru.unidad_id = u.id
    ";

    $sql = "
        SELECT u.id, u.numero_unidad, COALESCE(ru.ruta_ultima, u.ruta) AS ruta, u.vendedor, u.tipo_combustible
        FROM unidades u
        {$ultimoRutaJoin}
        WHERE $tipoClause u.activo = 1
        {$cedisClause}
        AND NOT EXISTS (
            SELECT 1 FROM cargas_combustible c
            WHERE c.unidad_id = u.id
              AND c.estado != 'rechazado'
              AND $whereFechas
        )
        AND NOT EXISTS (
            SELECT 1 FROM no_cargo nc
            WHERE nc.unidad_id = u.id
              AND $whereFechasNc
        )
        ORDER BY u.numero_unidad ASC
    ";

    $stmt = $conn->prepare($sql);
    foreach ($params as $k => $v) {
        $stmt->bindValue($k, $v);
    }
    if ($tipoUnidad && $tipoUnidad !== 'todas') {
        $stmt->bindValue(':tipo_unidad', $tipoUnidad);
    }
    if ($cedis !== 0) {
        $stmt->bindValue(':cedis', $cedis);
    }
    $stmt->execute();
    $unidades = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Total unidades según filtro
    if ($tipoUnidad === 'todas') {
        if ($cedis !== 0) {
            $stmt = $conn->prepare("SELECT COUNT(*) FROM unidades WHERE activo = 1 AND cedis = :cedis");
            $stmt->execute(['cedis' => $cedis]);
            $totalVenta = (int) $stmt->fetchColumn();
        } else {
            $stmt = $conn->query("SELECT COUNT(*) FROM unidades WHERE activo = 1");
            $totalVenta = (int) $stmt->fetchColumn();
        }
    } elseif ($tipoUnidad) {
        $sql = "SELECT COUNT(*) FROM unidades WHERE tipo_unidad = :tipo AND activo = 1";
        if ($cedis !== 0) {
            $sql .= " AND cedis = :cedis";
        }
        $stmt = $conn->prepare($sql);
        $bind = ['tipo' => $tipoUnidad];
        if ($cedis !== 0) $bind['cedis'] = $cedis;
        $stmt->execute($bind);
        $totalVenta = (int) $stmt->fetchColumn();
    } else {
        if ($cedis !== 0) {
            $stmt = $conn->prepare("SELECT COUNT(*) FROM unidades WHERE tipo_unidad = 'venta' AND activo = 1 AND cedis = :cedis");
            $stmt->execute(['cedis' => $cedis]);
            $totalVenta = (int) $stmt->fetchColumn();
        } else {
            $stmt = $conn->query("SELECT COUNT(*) FROM unidades WHERE tipo_unidad = 'venta' AND activo = 1");
            $totalVenta = (int) $stmt->fetchColumn();
        }
    }

    echo json_encode([ 'success' => true, 'unidades' => $unidades, 'total_venta' => $totalVenta ]);

} catch (PDOException $e) {
    error_log('Error get_unidades_sin_carga: ' . $e->getMessage());
    echo json_encode([ 'success' => false, 'message' => 'Error al obtener unidades' ]);
}
