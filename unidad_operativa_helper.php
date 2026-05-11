<?php
// unidad_operativa_helper.php - Separa catálogo físico de la asignación operativa actual

if (!function_exists('unidadOperativaColumnExists')) {
    function unidadOperativaColumnExists(PDO $conn, string $table, string $column): bool {
        $stmt = $conn->prepare("SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t AND COLUMN_NAME = :c");
        $stmt->execute(['t' => $table, 'c' => $column]);
        return (int)$stmt->fetchColumn() > 0;
    }
}

if (!function_exists('ensureUnidadOperativaSchema')) {
    function ensureUnidadOperativaSchema(PDO $conn): void {
        static $done = false;
        if ($done) {
            return;
        }

        $stmtTable = $conn->prepare("SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'unidad_operativa_asignaciones'");
        $stmtTable->execute();
        if ((int)$stmtTable->fetchColumn() === 0) {
            $conn->exec("CREATE TABLE unidad_operativa_asignaciones (
                id INT AUTO_INCREMENT PRIMARY KEY,
                unidad_id INT NOT NULL,
                ruta VARCHAR(100) NOT NULL DEFAULT '',
                vendedor VARCHAR(150) NOT NULL DEFAULT '',
                cedis TINYINT NOT NULL DEFAULT 1,
                es_default TINYINT(1) NOT NULL DEFAULT 1,
                activo TINYINT(1) NOT NULL DEFAULT 1,
                fecha_inicio DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                fecha_fin DATETIME NULL,
                origen VARCHAR(30) NOT NULL DEFAULT 'manual',
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                INDEX idx_uoa_unidad (unidad_id),
                INDEX idx_uoa_default (unidad_id, es_default, activo),
                INDEX idx_uoa_ruta (ruta),
                INDEX idx_uoa_fecha_inicio (fecha_inicio)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        }

        try {
            $stmtCollation = $conn->query("SELECT COLLATION_NAME FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'unidad_operativa_asignaciones' AND COLUMN_NAME = 'ruta' LIMIT 1");
            $rutaCollation = (string)($stmtCollation->fetchColumn() ?: '');
            if ($rutaCollation !== '' && strcasecmp($rutaCollation, 'utf8mb4_unicode_ci') !== 0) {
                $conn->exec("ALTER TABLE unidad_operativa_asignaciones MODIFY ruta VARCHAR(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT ''");
            }

            $stmtCollationVend = $conn->query("SELECT COLLATION_NAME FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'unidad_operativa_asignaciones' AND COLUMN_NAME = 'vendedor' LIMIT 1");
            $vendedorCollation = (string)($stmtCollationVend->fetchColumn() ?: '');
            if ($vendedorCollation !== '' && strcasecmp($vendedorCollation, 'utf8mb4_unicode_ci') !== 0) {
                $conn->exec("ALTER TABLE unidad_operativa_asignaciones MODIFY vendedor VARCHAR(150) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT ''");
            }
        } catch (Exception $e) {
            error_log('No se pudo normalizar collation de unidad_operativa_asignaciones: ' . $e->getMessage());
        }

        $hasCedis = unidadOperativaColumnExists($conn, 'unidades', 'cedis');
        $cedisExpr = $hasCedis ? 'COALESCE(u.cedis, 1)' : '1';

        $hasFechaCaptura = unidadOperativaColumnExists($conn, 'cargas_combustible', 'fecha_captura_dispositivo');
        $minCargaExpr = $hasFechaCaptura
            ? 'MIN(COALESCE(c.fecha_captura_dispositivo, c.fecha_carga))'
            : 'MIN(c.fecha_carga)';

        $minCargaJoin = "LEFT JOIN (\n"
            . "    SELECT c.unidad_id, {$minCargaExpr} AS min_carga\n"
            . "    FROM cargas_combustible c\n"
            . "    GROUP BY c.unidad_id\n"
            . ") mc ON mc.unidad_id = u.id";

        $sqlBackfill = "INSERT INTO unidad_operativa_asignaciones (
                unidad_id, ruta, vendedor, cedis, es_default, activo, fecha_inicio, origen
            )
            SELECT 
                u.id,
                COALESCE(u.ruta, ''),
                COALESCE(u.vendedor, ''),
                {$cedisExpr},
                1,
                CASE WHEN COALESCE(u.activo, 1) = 1 THEN 1 ELSE 0 END,
                COALESCE(mc.min_carga, u.fecha_registro, u.fecha_actualizacion, NOW()),
                'backfill'
            FROM unidades u
            {$minCargaJoin}
            LEFT JOIN unidad_operativa_asignaciones ua
                ON ua.unidad_id = u.id
               AND ua.es_default = 1
            WHERE ua.id IS NULL";
        $conn->exec($sqlBackfill);

        $done = true;
    }
}

if (!function_exists('ensureUnidadOperativaCubreFecha')) {
    /**
     * Asegura que exista una asignación operativa (UOA) que cubra la fecha indicada.
     * Útil cuando entran cargas offline con fecha operativa anterior al alta de la unidad,
     * para que los filtros por CEDIS histórico no excluyan esas cargas.
     *
     * @return bool true si insertó una UOA histórica; false si ya existía cobertura o no aplicó.
     */
    function ensureUnidadOperativaCubreFecha(PDO $conn, int $unidadId, string $fechaOperativa, array $prefer = []): bool {
        ensureUnidadOperativaSchema($conn);

        if ($unidadId <= 0) {
            return false;
        }
        $fechaOperativa = trim($fechaOperativa);
        if ($fechaOperativa === '') {
            return false;
        }

                // PDO MySQL con emulacion desactivada no permite repetir placeholders.
                $stmtCovered = $conn->prepare("SELECT id
                        FROM unidad_operativa_asignaciones
                        WHERE unidad_id = :uid
                            AND fecha_inicio <= :fecha_ini
                            AND (fecha_fin IS NULL OR fecha_fin > :fecha_fin)
                        ORDER BY fecha_inicio DESC, id DESC
                        LIMIT 1");
                $stmtCovered->execute([
                        'uid' => $unidadId,
                        'fecha_ini' => $fechaOperativa,
                        'fecha_fin' => $fechaOperativa,
                ]);
        $covered = (int)$stmtCovered->fetchColumn();
        if ($covered > 0) {
            return false;
        }

        $stmtNext = $conn->prepare("SELECT id, ruta, vendedor, cedis, fecha_inicio
            FROM unidad_operativa_asignaciones
            WHERE unidad_id = :uid
              AND fecha_inicio > :fecha
            ORDER BY fecha_inicio ASC, id ASC
            LIMIT 1");
        $stmtNext->execute(['uid' => $unidadId, 'fecha' => $fechaOperativa]);
        $next = $stmtNext->fetch(PDO::FETCH_ASSOC) ?: null;

        $stmtPrev = $conn->prepare("SELECT id, ruta, vendedor, cedis, fecha_inicio, fecha_fin
            FROM unidad_operativa_asignaciones
            WHERE unidad_id = :uid
              AND fecha_inicio <= :fecha
            ORDER BY fecha_inicio DESC, id DESC
            LIMIT 1");
        $stmtPrev->execute(['uid' => $unidadId, 'fecha' => $fechaOperativa]);
        $prev = $stmtPrev->fetch(PDO::FETCH_ASSOC) ?: null;

        $base = $next ?: $prev;

        if (!$base) {
            $stmtU = $conn->prepare("SELECT ruta, vendedor" . (unidadOperativaColumnExists($conn, 'unidades', 'cedis') ? ", cedis" : "") . "
                FROM unidades
                WHERE id = :id
                LIMIT 1");
            $stmtU->execute(['id' => $unidadId]);
            $u = $stmtU->fetch(PDO::FETCH_ASSOC) ?: [];
            $base = [
                'ruta' => (string)($u['ruta'] ?? ''),
                'vendedor' => (string)($u['vendedor'] ?? ''),
                'cedis' => (int)($u['cedis'] ?? 1),
                'fecha_inicio' => null,
            ];
        }

        $ruta = trim((string)($prefer['ruta'] ?? ''));
        if ($ruta === '') {
            $ruta = trim((string)($base['ruta'] ?? ''));
        }

        $vendedor = trim((string)($prefer['vendedor'] ?? ''));
        if ($vendedor === '') {
            $vendedor = trim((string)($base['vendedor'] ?? ''));
        }

        $cedis = isset($prefer['cedis']) ? (int)$prefer['cedis'] : (int)($base['cedis'] ?? 1);
        if ($cedis <= 0) {
            $cedis = 1;
        }

        $fechaFin = null;
        if ($next && !empty($next['fecha_inicio'])) {
            $fechaFin = (string)$next['fecha_inicio'];
        }

        if ($fechaFin !== null && $fechaFin <= $fechaOperativa) {
            // No insertar rangos inválidos.
            return false;
        }

        $stmtIns = $conn->prepare('INSERT INTO unidad_operativa_asignaciones (unidad_id, ruta, vendedor, cedis, es_default, activo, fecha_inicio, fecha_fin, origen)
            VALUES (:uid, :ruta, :vend, :cedis, 0, 1, :fi, :ff, :origen)');
        $stmtIns->execute([
            'uid' => $unidadId,
            'ruta' => $ruta,
            'vend' => $vendedor,
            'cedis' => $cedis,
            'fi' => $fechaOperativa,
            'ff' => $fechaFin,
            'origen' => 'auto_backfill_carga',
        ]);

        return true;
    }
}

if (!function_exists('getUnidadOperativaDefaultJoin')) {
    function getUnidadOperativaDefaultJoin(string $unidadAlias = 'u', string $operativaAlias = 'uo'): string {
        $unidadAlias = trim($unidadAlias) ?: 'u';
        $operativaAlias = trim($operativaAlias) ?: 'uo';

        return "LEFT JOIN unidad_operativa_asignaciones {$operativaAlias}
                ON {$operativaAlias}.id = (
                    SELECT uo2.id
                    FROM unidad_operativa_asignaciones uo2
                    WHERE uo2.unidad_id = {$unidadAlias}.id
                      AND uo2.es_default = 1
                      AND uo2.activo = 1
                    ORDER BY uo2.fecha_inicio DESC, uo2.id DESC
                    LIMIT 1
                )";
    }
}

if (!function_exists('getUnidadRutaActualExpr')) {
    function getUnidadRutaActualExpr(string $unidadAlias = 'u', string $operativaAlias = 'uo'): string {
        $unidadAlias = trim($unidadAlias) ?: 'u';
        $operativaAlias = trim($operativaAlias) ?: 'uo';
        return "COALESCE(NULLIF({$operativaAlias}.ruta COLLATE utf8mb4_unicode_ci, ''), {$unidadAlias}.ruta COLLATE utf8mb4_unicode_ci)";
    }
}

if (!function_exists('getUnidadOperativaHistoricaJoin')) {
    function getUnidadOperativaHistoricaJoin(string $cargaAlias = 'c', string $unidadAlias = 'u', string $operativaAlias = 'uoh'): string {
        $cargaAlias = trim($cargaAlias) ?: 'c';
        $unidadAlias = trim($unidadAlias) ?: 'u';
        $operativaAlias = trim($operativaAlias) ?: 'uoh';

        return "LEFT JOIN unidad_operativa_asignaciones {$operativaAlias}
                ON {$operativaAlias}.id = COALESCE(
                    (
                        SELECT uo3.id
                        FROM unidad_operativa_asignaciones uo3
                        WHERE uo3.unidad_id = {$unidadAlias}.id
                          AND uo3.fecha_inicio <= COALESCE({$cargaAlias}.fecha_captura_dispositivo, {$cargaAlias}.fecha_carga)
                        ORDER BY uo3.fecha_inicio DESC, uo3.id DESC
                        LIMIT 1
                    ),
                    (
                        SELECT uo4.id
                        FROM unidad_operativa_asignaciones uo4
                        WHERE uo4.unidad_id = {$unidadAlias}.id
                          AND uo4.ruta = COALESCE(NULLIF({$cargaAlias}.ruta_capturada, ''), {$unidadAlias}.ruta)
                        ORDER BY uo4.fecha_inicio ASC, uo4.id ASC
                        LIMIT 1
                    ),
                    (
                        SELECT uo5.id
                        FROM unidad_operativa_asignaciones uo5
                        WHERE uo5.unidad_id = {$unidadAlias}.id
                        ORDER BY uo5.fecha_inicio ASC, uo5.id ASC
                        LIMIT 1
                    )
                )";
    }
}

if (!function_exists('getUnidadCedisHistoricoExpr')) {
    function getUnidadCedisHistoricoExpr(string $unidadAlias = 'u', string $operativaAlias = 'uoh'): string {
        $unidadAlias = trim($unidadAlias) ?: 'u';
        $operativaAlias = trim($operativaAlias) ?: 'uoh';
        return "COALESCE({$operativaAlias}.cedis, {$unidadAlias}.cedis, 1)";
    }
}

if (!function_exists('getUnidadVendedorActualExpr')) {
    function getUnidadVendedorActualExpr(string $unidadAlias = 'u', string $operativaAlias = 'uo'): string {
        $unidadAlias = trim($unidadAlias) ?: 'u';
        $operativaAlias = trim($operativaAlias) ?: 'uo';
        return "COALESCE(NULLIF({$operativaAlias}.vendedor COLLATE utf8mb4_unicode_ci, ''), {$unidadAlias}.vendedor COLLATE utf8mb4_unicode_ci)";
    }
}

if (!function_exists('resolveUnidadFisicaExistente')) {
    function resolveUnidadFisicaExistente(PDO $conn, array $criteria, ?int $excludeId = null): array {
        ensureUnidadOperativaSchema($conn);

        $qr = trim((string)($criteria['qr_code'] ?? ''));
        $numeroUnidad = trim((string)($criteria['numero_unidad'] ?? ''));
        $placas = trim((string)($criteria['placas'] ?? ''));

        $matches = [];

        $queries = [];
        if ($qr !== '') {
            $queries['qr'] = [
                'sql' => "SELECT id, qr_code, numero_unidad, placas, ruta, vendedor, tipo_unidad, tipo_combustible, activo
                          FROM unidades
                          WHERE REPLACE(REPLACE(REPLACE(qr_code, CHAR(13), ''), CHAR(10), ''), CHAR(9), '') = :value",
                'value' => $qr,
            ];
        }
        if ($numeroUnidad !== '') {
            $queries['numero'] = [
                'sql' => "SELECT id, qr_code, numero_unidad, placas, ruta, vendedor, tipo_unidad, tipo_combustible, activo
                          FROM unidades
                          WHERE numero_unidad = :value",
                'value' => $numeroUnidad,
            ];
        }
        if ($placas !== '') {
            $queries['placas'] = [
                'sql' => "SELECT id, qr_code, numero_unidad, placas, ruta, vendedor, tipo_unidad, tipo_combustible, activo
                          FROM unidades
                          WHERE placas = :value",
                'value' => $placas,
            ];
        }

        foreach ($queries as $type => $meta) {
            $sql = $meta['sql'];
            if ($excludeId !== null) {
                $sql .= " AND id != :exclude_id";
            }
            $sql .= " ORDER BY activo DESC, id ASC LIMIT 5";

            $stmt = $conn->prepare($sql);
            $params = ['value' => $meta['value']];
            if ($excludeId !== null) {
                $params['exclude_id'] = $excludeId;
            }
            $stmt->execute($params);
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $rowId = (int)$row['id'];
                if (!isset($matches[$rowId])) {
                    $row['_criteria'] = [$type];
                    $matches[$rowId] = $row;
                } else {
                    $matches[$rowId]['_criteria'][] = $type;
                }
            }
        }

        if (count($matches) > 1) {
            return [
                'match' => null,
                'conflict' => 'Se encontraron varias unidades físicas posibles con los datos capturados. Revisa número, QR y placas antes de continuar.',
                'matches' => array_values($matches),
            ];
        }

        return [
            'match' => count($matches) === 1 ? array_values($matches)[0] : null,
            'conflict' => null,
            'matches' => array_values($matches),
        ];
    }
}

if (!function_exists('syncUnidadOperativaDefault')) {
    function syncUnidadOperativaDefault(PDO $conn, int $unidadId, array $data, string $origen = 'manual'): int {
        ensureUnidadOperativaSchema($conn);

        $ruta = trim((string)($data['ruta'] ?? ''));
        $vendedor = trim((string)($data['vendedor'] ?? ''));
        $cedis = isset($data['cedis']) ? (int)$data['cedis'] : 1;
        $fechaInicio = trim((string)($data['fecha_inicio'] ?? ''));
        if ($fechaInicio === '') {
            $fechaInicio = date('Y-m-d H:i:s');
        }

        $stmtCurrent = $conn->prepare("SELECT id, ruta, vendedor, cedis
            FROM unidad_operativa_asignaciones
            WHERE unidad_id = :unidad_id
              AND es_default = 1
              AND activo = 1
            ORDER BY fecha_inicio DESC, id DESC
            LIMIT 1");
        $stmtCurrent->execute(['unidad_id' => $unidadId]);
        $current = $stmtCurrent->fetch(PDO::FETCH_ASSOC) ?: null;

        if ($current
            && trim((string)$current['ruta']) === $ruta
            && trim((string)$current['vendedor']) === $vendedor
            && (int)$current['cedis'] === $cedis) {
            syncUnidadOperativaMirror($conn, $unidadId, $ruta, $vendedor, $cedis);
            return (int)$current['id'];
        }

        $stmtClose = $conn->prepare("UPDATE unidad_operativa_asignaciones
            SET activo = 0,
                es_default = 0,
                fecha_fin = COALESCE(fecha_fin, :fecha_fin)
            WHERE unidad_id = :unidad_id
              AND activo = 1
              AND es_default = 1");
        $stmtClose->execute([
            'fecha_fin' => $fechaInicio,
            'unidad_id' => $unidadId,
        ]);

        $stmtInsert = $conn->prepare("INSERT INTO unidad_operativa_asignaciones
            (unidad_id, ruta, vendedor, cedis, es_default, activo, fecha_inicio, origen)
            VALUES
            (:unidad_id, :ruta, :vendedor, :cedis, 1, 1, :fecha_inicio, :origen)");
        $stmtInsert->execute([
            'unidad_id' => $unidadId,
            'ruta' => $ruta,
            'vendedor' => $vendedor,
            'cedis' => $cedis,
            'fecha_inicio' => $fechaInicio,
            'origen' => $origen,
        ]);

        syncUnidadOperativaMirror($conn, $unidadId, $ruta, $vendedor, $cedis);

        return (int)$conn->lastInsertId();
    }
}

if (!function_exists('syncUnidadOperativaMirror')) {
    function syncUnidadOperativaMirror(PDO $conn, int $unidadId, string $ruta, string $vendedor, int $cedis = 1): void {
        $sql = "UPDATE unidades SET ruta = :ruta, vendedor = :vendedor";
        $params = [
            'ruta' => $ruta,
            'vendedor' => $vendedor,
            'id' => $unidadId,
        ];

        if (unidadOperativaColumnExists($conn, 'unidades', 'cedis')) {
            $sql .= ", cedis = :cedis";
            $params['cedis'] = $cedis;
        }

        $sql .= " WHERE id = :id";
        $stmt = $conn->prepare($sql);
        $stmt->execute($params);
    }
}
