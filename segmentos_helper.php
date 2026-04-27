<?php
// segmentos_helper.php - Manejo de segmentos operativos por ruta/unidad real y puntos base de cálculo

require_once __DIR__ . '/unidad_operativa_helper.php';

if (!function_exists('segmentosColumnExists')) {
    function segmentosColumnExists(PDO $conn, string $table, string $column): bool {
        $stmt = $conn->prepare("SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t AND COLUMN_NAME = :c");
        $stmt->execute(['t' => $table, 'c' => $column]);
        return (int)$stmt->fetchColumn() > 0;
    }
}

if (!function_exists('ensureSegmentosSchema')) {
    function ensureSegmentosSchema(PDO $conn): void {
        static $done = false;
        if ($done) return;

        $stmtTable = $conn->prepare("SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ruta_unidad_segmentos'");
        $stmtTable->execute();
        if ((int)$stmtTable->fetchColumn() === 0) {
            $conn->exec("CREATE TABLE ruta_unidad_segmentos (
                id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                ruta VARCHAR(100) NOT NULL,
                unidad_id INT NOT NULL,
                unidad_numero VARCHAR(50) NOT NULL,
                fecha_inicio DATETIME NOT NULL,
                fecha_fin DATETIME NULL,
                activo TINYINT(1) NOT NULL DEFAULT 1,
                motivo_inicio VARCHAR(50) NOT NULL DEFAULT 'inicio_ruta',
                carga_inicio_id INT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                INDEX idx_segmento_ruta_activo (ruta, activo),
                INDEX idx_segmento_unidad (unidad_id),
                INDEX idx_segmento_fecha_inicio (fecha_inicio)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        }

        $alterMap = [
            'ruta_capturada' => "ALTER TABLE cargas_combustible ADD COLUMN ruta_capturada VARCHAR(100) NULL AFTER numero_unidad_real",
            'cedis_override' => "ALTER TABLE cargas_combustible ADD COLUMN cedis_override TINYINT NULL AFTER ruta_capturada",
            'unidad_id_calculo' => "ALTER TABLE cargas_combustible ADD COLUMN unidad_id_calculo INT NULL AFTER unidad_id",
            'segmento_id' => "ALTER TABLE cargas_combustible ADD COLUMN segmento_id BIGINT UNSIGNED NULL AFTER unidad_id_calculo",
            'es_punto_base' => "ALTER TABLE cargas_combustible ADD COLUMN es_punto_base TINYINT(1) NOT NULL DEFAULT 0 AFTER segmento_id",
            'motivo_base' => "ALTER TABLE cargas_combustible ADD COLUMN motivo_base VARCHAR(50) NULL AFTER es_punto_base",
        ];

        foreach ($alterMap as $column => $sql) {
            if (!segmentosColumnExists($conn, 'cargas_combustible', $column)) {
                $conn->exec($sql);
            }
        }

        $indexChecks = [
            'idx_cargas_segmento_id' => "ALTER TABLE cargas_combustible ADD INDEX idx_cargas_segmento_id (segmento_id)",
            'idx_cargas_unidad_calculo' => "ALTER TABLE cargas_combustible ADD INDEX idx_cargas_unidad_calculo (unidad_id_calculo)",
            'idx_cargas_ruta_capturada' => "ALTER TABLE cargas_combustible ADD INDEX idx_cargas_ruta_capturada (ruta_capturada)",
            'idx_cargas_cedis_override' => "ALTER TABLE cargas_combustible ADD INDEX idx_cargas_cedis_override (cedis_override)",
        ];

        foreach ($indexChecks as $indexName => $sql) {
            $stmt = $conn->prepare("SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'cargas_combustible' AND INDEX_NAME = :idx");
            $stmt->execute(['idx' => $indexName]);
            if ((int)$stmt->fetchColumn() === 0) {
                $conn->exec($sql);
            }
        }

        $done = true;
    }
}

if (!function_exists('getFechaOperativaCargaExpr')) {
    function getFechaOperativaCargaExpr(PDO $conn, string $alias = ''): string {
        $prefix = $alias !== '' ? rtrim($alias, '.') . '.' : '';
        return segmentosColumnExists($conn, 'cargas_combustible', 'fecha_captura_dispositivo')
            ? "COALESCE({$prefix}fecha_captura_dispositivo, {$prefix}fecha_carga)"
            : "{$prefix}fecha_carga";
    }
}

if (!function_exists('getRutaHistoricaExpr')) {
    function getRutaHistoricaExpr(PDO $conn, string $cargaAlias = 'c', string $unidadAlias = 'u'): string {
        $cPrefix = $cargaAlias !== '' ? rtrim($cargaAlias, '.') . '.' : '';
        $uPrefix = $unidadAlias !== '' ? rtrim($unidadAlias, '.') . '.' : '';

        if (segmentosColumnExists($conn, 'cargas_combustible', 'ruta_capturada')) {
            return "COALESCE({$cPrefix}ruta_capturada, {$uPrefix}ruta)";
        }

        return "{$uPrefix}ruta";
    }
}

if (!function_exists('getRutaCedisOverrides')) {
    function getRutaCedisOverrides(): array {
        return [
            '217' => 2,
        ];
    }
}

if (!function_exists('resolveRutaCedisOverride')) {
    function resolveRutaCedisOverride(string $ruta, int $cedis): int {
        $map = getRutaCedisOverrides();
        $ruta = trim($ruta);
        if ($ruta !== '' && isset($map[$ruta])) {
            $cedisOverride = (int)$map[$ruta];
            if (in_array($cedisOverride, [1, 2, 3], true)) {
                return $cedisOverride;
            }
        }
        return $cedis;
    }
}

if (!function_exists('buildCedisHistoricoWhere')) {
    /**
     * Construye un filtro SQL para CEDIS basado en la asignación operativa vigente
     * en la fecha de la carga (histórico), con soporte de overrides por ruta.
     *
     * @return array{sql:string, params:array<string, mixed>}  sql NO incluye prefijo "AND".
     */
    function buildCedisHistoricoWhere(PDO $conn, int $cedis, string $unidadIdExpr, string $fechaExpr, string $rutaExpr = '', string $cedisOverrideExpr = ''): array {
        $cedis = (int)$cedis;
        if (!in_array($cedis, [1, 2, 3], true)) {
            return ['sql' => '', 'params' => []];
        }

        ensureUnidadOperativaSchema($conn);

        // Importante: no usar EXISTS directo, porque si hay traslapes de asignaciones
        // (p.ej. filas viejas con fecha_fin NULL), la unidad puede quedar incluida en
        // múltiples CEDIS a la vez. Tomamos la asignación vigente más reciente.
        $cedisVigenteExpr = "(\n"
            . "    SELECT uoh.cedis\n"
            . "    FROM unidad_operativa_asignaciones uoh\n"
            . "    WHERE uoh.unidad_id = {$unidadIdExpr}\n"
            . "      AND uoh.fecha_inicio <= {$fechaExpr}\n"
            . "      AND (uoh.fecha_fin IS NULL OR uoh.fecha_fin > {$fechaExpr})\n"
            . "    ORDER BY uoh.fecha_inicio DESC, uoh.id DESC\n"
            . "    LIMIT 1\n"
            . ")";
        // Nota: PDO (MySQL) falla si el mismo placeholder nombrado aparece múltiples veces.
        // Usamos dos placeholders distintos cuando hay override manual.
        $phCalc = ':cedis_hist_calc';
        $phOverride = ':cedis_hist_override';
        $exists = "({$cedisVigenteExpr} = {$phCalc})";

        $wrapManualOverride = static function (string $baseSql) use ($cedisOverrideExpr, $phOverride): string {
            $cedisOverrideExpr = trim((string)$cedisOverrideExpr);
            if ($cedisOverrideExpr === '') {
                return $baseSql;
            }
            // Si la carga trae override manual, ese manda; si viene NULL, caer al cálculo histórico.
            return "( ({$cedisOverrideExpr} = {$phOverride}) OR (({$cedisOverrideExpr} IS NULL) AND ({$baseSql})) )";
        };

        $rutaExpr = trim((string)$rutaExpr);
        if ($rutaExpr === '') {
            $params = ['cedis_hist_calc' => $cedis];
            if (trim((string)$cedisOverrideExpr) !== '') {
                $params['cedis_hist_override'] = $cedis;
            }
            return ['sql' => $wrapManualOverride($exists), 'params' => $params];
        }

        $overrides = getRutaCedisOverrides();
        $allOverrideRoutes = array_keys($overrides);
        if (!$allOverrideRoutes) {
            $params = ['cedis_hist_calc' => $cedis];
            if (trim((string)$cedisOverrideExpr) !== '') {
                $params['cedis_hist_override'] = $cedis;
            }
            return ['sql' => $wrapManualOverride($exists), 'params' => $params];
        }

        $routesForCedis = [];
        foreach ($overrides as $ruta => $cedisOverride) {
            if ((int)$cedisOverride === $cedis) {
                $routesForCedis[] = (string)$ruta;
            }
        }

        $quote = static function (string $value): string {
            return "'" . str_replace("'", "''", $value) . "'";
        };

        $allList = implode(', ', array_map($quote, $allOverrideRoutes));
        $notInAll = "{$rutaExpr} NOT IN ({$allList})";

        if ($routesForCedis) {
            $inList = implode(', ', array_map($quote, $routesForCedis));
            $inFor = "{$rutaExpr} IN ({$inList})";
            $params = ['cedis_hist_calc' => $cedis];
            if (trim((string)$cedisOverrideExpr) !== '') {
                $params['cedis_hist_override'] = $cedis;
            }
            return [
                'sql' => $wrapManualOverride("( {$inFor} OR ( {$notInAll} AND {$exists} ) )"),
                'params' => $params,
            ];
        }

        $params = ['cedis_hist_calc' => $cedis];
        if (trim((string)$cedisOverrideExpr) !== '') {
            $params['cedis_hist_override'] = $cedis;
        }
        return [
            'sql' => $wrapManualOverride("( {$notInAll} AND {$exists} )"),
            'params' => $params,
        ];
    }
}

if (!function_exists('getRutasCatalogo')) {
    function getRutasCatalogo(PDO $conn, int $cedis = 0): array {
        ensureUnidadOperativaSchema($conn);
        $rutas = [];
        $cedisActualPorRuta = [];

        $joinOperativaAll = getUnidadOperativaDefaultJoin('u', 'uo');
        $rutaExprAll = getUnidadRutaActualExpr('u', 'uo');
        $stmtOwnership = $conn->query("SELECT {$rutaExprAll} AS ruta, COALESCE(uo.cedis, u.cedis, 1) AS cedis
                                       FROM unidades u
                                       {$joinOperativaAll}
                                       WHERE u.activo = 1
                                         AND {$rutaExprAll} IS NOT NULL
                                         AND {$rutaExprAll} != ''");
        foreach ($stmtOwnership->fetchAll(PDO::FETCH_ASSOC) as $rowOwnership) {
            $rutaOwnership = trim((string)($rowOwnership['ruta'] ?? ''));
            if ($rutaOwnership === '') continue;
            $cedisOwnership = (int)($rowOwnership['cedis'] ?? 0);
            if ($cedisOwnership <= 0) {
                $cedisOwnership = 1;
            }
            $cedisOwnership = resolveRutaCedisOverride($rutaOwnership, $cedisOwnership);
            if (!isset($cedisActualPorRuta[$rutaOwnership])) {
                $cedisActualPorRuta[$rutaOwnership] = [];
            }
            $cedisActualPorRuta[$rutaOwnership][$cedisOwnership] = true;
        }

        if ($cedis !== 0) {
            foreach ($cedisActualPorRuta as $rutaOwnership => $cedisMap) {
                if (isset($cedisMap[$cedis])) {
                    $rutas[$rutaOwnership] = true;
                }
            }

            foreach (getRutaCedisOverrides() as $rutaOverride => $cedisOverride) {
                if ((int)$cedisOverride === $cedis) {
                    $rutas[(string)$rutaOverride] = true;
                }
            }
        }

        $joinOperativa = getUnidadOperativaDefaultJoin('u', 'uo');
        $rutaExprUnidad = getUnidadRutaActualExpr('u', 'uo');
        $sqlUnidades = "SELECT DISTINCT {$rutaExprUnidad} AS ruta
                        FROM unidades u
                        {$joinOperativa}
                        WHERE u.activo = 1
                          AND {$rutaExprUnidad} IS NOT NULL
                          AND {$rutaExprUnidad} != ''";
        $paramsUnidades = [];
        if ($cedis !== 0) {
            $sqlUnidades .= " AND COALESCE(uo.cedis, u.cedis, 1) = :cedis";
            $paramsUnidades['cedis'] = $cedis;
        }
        $sqlUnidades .= " ORDER BY ruta ASC";

        $stmtUnidades = $conn->prepare($sqlUnidades);
        $stmtUnidades->execute($paramsUnidades);
        foreach ($stmtUnidades->fetchAll(PDO::FETCH_COLUMN) as $ruta) {
            $ruta = trim((string)$ruta);
            if ($ruta !== '') {
                if ($cedis !== 0 && isset($cedisActualPorRuta[$ruta]) && !isset($cedisActualPorRuta[$ruta][$cedis])) {
                    continue;
                }
                $rutas[$ruta] = true;
            }
        }

        $rutaExpr = getRutaHistoricaExpr($conn, 'c', 'u');
        $joinOperativaHistorica = getUnidadOperativaHistoricaJoin('c', 'u', 'uoh');
        $cedisExprHistorico = getUnidadCedisHistoricoExpr('u', 'uoh');
        $sqlHistoricas = "SELECT DISTINCT {$rutaExpr} AS ruta, {$cedisExprHistorico} AS cedis_hist
                          FROM cargas_combustible c
                          INNER JOIN unidades u ON u.id = c.unidad_id
                          {$joinOperativaHistorica}
                          WHERE {$rutaExpr} IS NOT NULL
                            AND {$rutaExpr} != ''
                            AND (c.estado IS NULL OR c.estado != 'rechazado')";

        $stmtHistoricas = $conn->prepare($sqlHistoricas);
        $stmtHistoricas->execute();
        foreach ($stmtHistoricas->fetchAll(PDO::FETCH_ASSOC) as $rowHistorica) {
            $ruta = trim((string)($rowHistorica['ruta'] ?? ''));
            if ($ruta !== '') {
                if ($cedis !== 0) {
                    if (isset($cedisActualPorRuta[$ruta])) {
                        if (!isset($cedisActualPorRuta[$ruta][$cedis])) {
                            continue;
                        }
                    } else {
                        $cedisHistorico = (int)($rowHistorica['cedis_hist'] ?? 0);
                        if ($cedisHistorico <= 0) {
                            $cedisHistorico = 1;
                        }
                        $cedisHistorico = resolveRutaCedisOverride($ruta, $cedisHistorico);
                        if ($cedisHistorico !== $cedis) {
                            continue;
                        }
                    }
                }
                $rutas[$ruta] = true;
            }
        }

        $lista = array_keys($rutas);
        sort($lista, SORT_NATURAL | SORT_FLAG_CASE);
        return $lista;
    }
}

if (!function_exists('resolveUnidadMeta')) {
    function resolveUnidadMeta(PDO $conn, int $unidadId): ?array {
        ensureUnidadOperativaSchema($conn);
        $joinOperativa = getUnidadOperativaDefaultJoin('u', 'uo');
        $rutaExpr = getUnidadRutaActualExpr('u', 'uo');
        $stmt = $conn->prepare("SELECT u.id, u.numero_unidad, {$rutaExpr} AS ruta
            FROM unidades u
            {$joinOperativa}
            WHERE u.id = :id
            LIMIT 1");
        $stmt->execute(['id' => $unidadId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }
}

if (!function_exists('resolveUnidadByNumero')) {
    function resolveUnidadByNumero(PDO $conn, ?string $numeroUnidad): ?array {
        $numeroUnidad = trim((string)$numeroUnidad);
        if ($numeroUnidad === '') return null;

                ensureUnidadOperativaSchema($conn);
                $joinOperativa = getUnidadOperativaDefaultJoin('u', 'uo');
                $rutaExpr = getUnidadRutaActualExpr('u', 'uo');
                $stmt = $conn->prepare("SELECT u.id, u.numero_unidad, {$rutaExpr} AS ruta
                        FROM unidades u
                        {$joinOperativa}
                        WHERE u.numero_unidad = :num
                            AND u.activo = 1
                        LIMIT 1");
        $stmt->execute(['num' => $numeroUnidad]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }
}

if (!function_exists('prepareCargaSegmentContext')) {
    function prepareCargaSegmentContext(PDO $conn, int $unidadAsignadaId, ?string $numeroUnidadReal, string $fechaOperativa, ?string $rutaForzada = null): array {
        ensureSegmentosSchema($conn);

        $unidadAsignada = resolveUnidadMeta($conn, $unidadAsignadaId);
        if (!$unidadAsignada) {
            throw new Exception('Unidad asignada no encontrada para segmentación');
        }

        $unidadReal = resolveUnidadByNumero($conn, $numeroUnidadReal);
        $unidadCalculo = $unidadReal ?: $unidadAsignada;
        $unidadCalculoId = (int)$unidadCalculo['id'];
        $unidadCalculoNumero = (string)$unidadCalculo['numero_unidad'];
        $rutaCapturada = trim((string)($rutaForzada !== null ? $rutaForzada : ($unidadAsignada['ruta'] ?? '')));

        if ($rutaCapturada === '') {
            $rutaCapturada = trim((string)($unidadCalculo['ruta'] ?? 'SIN_RUTA'));
        }

        $stmtActiveSame = $conn->prepare("SELECT id FROM ruta_unidad_segmentos WHERE ruta = :ruta AND unidad_id = :unidad_id AND activo = 1 ORDER BY fecha_inicio DESC, id DESC LIMIT 1");
        $stmtActiveSame->execute(['ruta' => $rutaCapturada, 'unidad_id' => $unidadCalculoId]);
        $existingSame = $stmtActiveSame->fetchColumn();

        if ($existingSame) {
            $conn->prepare("UPDATE ruta_unidad_segmentos SET fecha_fin = :fecha_fin, activo = 0 WHERE ruta = :ruta AND unidad_id != :unidad_id AND activo = 1")
                 ->execute(['fecha_fin' => $fechaOperativa, 'ruta' => $rutaCapturada, 'unidad_id' => $unidadCalculoId]);

            return [
                'ruta_capturada' => $rutaCapturada,
                'unidad_id_calculo' => $unidadCalculoId,
                'segmento_id' => (int)$existingSame,
                'es_punto_base' => 0,
                'motivo_base' => null,
            ];
        }

        $conn->prepare("UPDATE ruta_unidad_segmentos SET fecha_fin = :fecha_fin, activo = 0 WHERE ruta = :ruta AND activo = 1")
             ->execute(['fecha_fin' => $fechaOperativa, 'ruta' => $rutaCapturada]);

        $stmtAnyRoute = $conn->prepare("SELECT COUNT(*) FROM ruta_unidad_segmentos WHERE ruta = :ruta");
        $stmtAnyRoute->execute(['ruta' => $rutaCapturada]);
        $routeCount = (int)$stmtAnyRoute->fetchColumn();

        $stmtAnySame = $conn->prepare("SELECT COUNT(*) FROM ruta_unidad_segmentos WHERE ruta = :ruta AND unidad_id = :unidad_id");
        $stmtAnySame->execute(['ruta' => $rutaCapturada, 'unidad_id' => $unidadCalculoId]);
        $sameCount = (int)$stmtAnySame->fetchColumn();

        $motivoInicio = 'inicio_ruta';
        if ($sameCount > 0) {
            $motivoInicio = 'regreso_unidad';
        } elseif ($routeCount > 0) {
            $motivoInicio = 'cambio_unidad';
        }

        $stmtIns = $conn->prepare("INSERT INTO ruta_unidad_segmentos (ruta, unidad_id, unidad_numero, fecha_inicio, activo, motivo_inicio) VALUES (:ruta, :unidad_id, :unidad_numero, :fecha_inicio, 1, :motivo)");
        $stmtIns->execute([
            'ruta' => $rutaCapturada,
            'unidad_id' => $unidadCalculoId,
            'unidad_numero' => $unidadCalculoNumero,
            'fecha_inicio' => $fechaOperativa,
            'motivo' => $motivoInicio,
        ]);

        return [
            'ruta_capturada' => $rutaCapturada,
            'unidad_id_calculo' => $unidadCalculoId,
            'segmento_id' => (int)$conn->lastInsertId(),
            'es_punto_base' => 1,
            'motivo_base' => $motivoInicio,
        ];
    }
}

if (!function_exists('updateSegmentStartCarga')) {
    function updateSegmentStartCarga(PDO $conn, int $segmentoId, int $cargaId): void {
        ensureSegmentosSchema($conn);
        $stmt = $conn->prepare("UPDATE ruta_unidad_segmentos SET carga_inicio_id = COALESCE(carga_inicio_id, :carga_id) WHERE id = :segmento_id");
        $stmt->execute(['carga_id' => $cargaId, 'segmento_id' => $segmentoId]);
    }
}

if (!function_exists('recalculateSegmentById')) {
    function recalculateSegmentById(PDO $conn, int $segmentoId): int {
        ensureSegmentosSchema($conn);
        if ($segmentoId <= 0) return 0;

        $fechaExpr = getFechaOperativaCargaExpr($conn);
        $stmtC = $conn->prepare("SELECT id, fecha_carga, {$fechaExpr} AS fecha_operativa, kilometraje_actual, litros_cargados, es_punto_base, motivo_base
                                 FROM cargas_combustible
                                 WHERE segmento_id = :sid AND (estado IS NULL OR estado != 'rechazado')
                                 ORDER BY fecha_operativa ASC, id ASC");
        $stmtC->execute(['sid' => $segmentoId]);
        $cargas = $stmtC->fetchAll(PDO::FETCH_ASSOC);
        if (!$cargas) return 0;

        $prevKm = null;
        $prevFecha = null;
        $count = 0;

        foreach ($cargas as $idx => $c) {
            $id = (int)$c['id'];
            $kmAct = isset($c['kilometraje_actual']) ? (float)$c['kilometraje_actual'] : null;
            $litros = isset($c['litros_cargados']) ? (float)$c['litros_cargados'] : 0.0;
            $motivoExistente = isset($c['motivo_base']) && $c['motivo_base'] !== '' ? (string)$c['motivo_base'] : null;

            $kmAnt = null;
            $dif = null;
            $rend = null;
            $dias = null;
            $esBase = 0;
            $motivoBase = null;

            if ($idx === 0 || $prevKm === null || $kmAct === null) {
                $esBase = 1;
                $motivoBase = $motivoExistente ?: 'inicio_segmento';
            } else {
                $difCalc = $kmAct - $prevKm;
                if ($difCalc >= 0) {
                    $kmAnt = $prevKm;
                    $dif = $difCalc;
                    $rend = ($litros > 0) ? ($dif / $litros) : null;
                } else {
                    $esBase = 1;
                    $motivoBase = $motivoExistente ?: 'reinicio_odometro';
                }
            }

            if ($prevFecha && !$esBase) {
                $d1 = new DateTime($prevFecha);
                $d2 = new DateTime($c['fecha_operativa'] ?? $c['fecha_carga']);
                $dias = (int)$d1->diff($d2)->format('%a');
            }

            $upd = $conn->prepare("UPDATE cargas_combustible
                                   SET kilometraje_anterior = :km_ant,
                                       diferencia_km = :dif,
                                       rendimiento = :rend,
                                       dias_desde_ultima_carga = :dias,
                                       es_punto_base = :es_base,
                                       motivo_base = :motivo_base
                                   WHERE id = :id");
            $upd->execute([
                'km_ant' => $kmAnt,
                'dif' => $dif,
                'rend' => $rend,
                'dias' => $dias,
                'es_base' => $esBase,
                'motivo_base' => $motivoBase,
                'id' => $id,
            ]);

            $prevKm = $kmAct;
            $prevFecha = $c['fecha_operativa'] ?? $c['fecha_carga'];
            $count++;
        }

        return $count;
    }
}

if (!function_exists('rebuildSegmentContextsAndCalculations')) {
    function rebuildSegmentContextsAndCalculations(PDO $conn): array {
        ensureSegmentosSchema($conn);

        $isGoneAway = static function (PDOException $e): bool {
            $msg = strtolower((string)$e->getMessage());
            return strpos($msg, 'server has gone away') !== false
                || strpos($msg, 'lost connection') !== false
                || strpos($msg, ' 2006 ') !== false;
        };

        $conn->exec("UPDATE ruta_unidad_segmentos SET activo = 0, fecha_fin = COALESCE(fecha_fin, NOW()) WHERE activo = 1");
        $conn->exec("DELETE FROM ruta_unidad_segmentos");
        $conn->exec("UPDATE cargas_combustible SET segmento_id = NULL, unidad_id_calculo = NULL, es_punto_base = 0, motivo_base = NULL WHERE 1=1");

        $stmtUnidades = $conn->query("SELECT id, numero_unidad, ruta FROM unidades WHERE activo = 1");
        $unidadesActivas = $stmtUnidades->fetchAll(PDO::FETCH_ASSOC);
        $unidadesPorNumero = [];
        foreach ($unidadesActivas as $unidad) {
            $numero = trim((string)($unidad['numero_unidad'] ?? ''));
            if ($numero === '') continue;
            $unidadesPorNumero[$numero] = [
                'id' => (int)$unidad['id'],
                'numero_unidad' => $numero,
                'ruta' => (string)($unidad['ruta'] ?? ''),
            ];
        }

        $fechaExpr = getFechaOperativaCargaExpr($conn, 'c');
        $joinOperativaHistorica = getUnidadOperativaHistoricaJoin('c', 'u', 'uoh');
        $stmt = $conn->query("SELECT c.id, c.unidad_id, c.numero_unidad_real, u.numero_unidad AS numero_unidad_asignada, u.ruta AS ruta_actual, COALESCE(NULLIF(c.ruta_capturada, ''), NULLIF(uoh.ruta, ''), u.ruta) AS ruta_hist, {$fechaExpr} AS fecha_operativa
                              FROM cargas_combustible c
                              INNER JOIN unidades u ON u.id = c.unidad_id
                      {$joinOperativaHistorica}
                              ORDER BY fecha_operativa ASC, c.id ASC");
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $stmtInsertSegmento = $conn->prepare("INSERT INTO ruta_unidad_segmentos (ruta, unidad_id, unidad_numero, fecha_inicio, activo, motivo_inicio) VALUES (:ruta, :unidad_id, :unidad_numero, :fecha_inicio, 1, :motivo)");
        $stmtCerrarSegmento = $conn->prepare("UPDATE ruta_unidad_segmentos SET fecha_fin = :fecha_fin, activo = 0 WHERE id = :id");
        $stmtUpdateCarga = $conn->prepare("UPDATE cargas_combustible
                                   SET ruta_capturada = :ruta,
                                       unidad_id_calculo = :unidad_id_calculo,
                                       segmento_id = :segmento_id,
                                       es_punto_base = :es_punto_base,
                                       motivo_base = :motivo_base
                                   WHERE id = :id");
        $stmtMarkStart = $conn->prepare("UPDATE ruta_unidad_segmentos SET carga_inicio_id = COALESCE(carga_inicio_id, :carga_id) WHERE id = :segmento_id");
        $prepareStatements = static function () use (&$conn, &$stmtInsertSegmento, &$stmtCerrarSegmento, &$stmtUpdateCarga, &$stmtMarkStart): void {
            $stmtInsertSegmento = $conn->prepare("INSERT INTO ruta_unidad_segmentos (ruta, unidad_id, unidad_numero, fecha_inicio, activo, motivo_inicio) VALUES (:ruta, :unidad_id, :unidad_numero, :fecha_inicio, 1, :motivo)");
            $stmtCerrarSegmento = $conn->prepare("UPDATE ruta_unidad_segmentos SET fecha_fin = :fecha_fin, activo = 0 WHERE id = :id");
            $stmtUpdateCarga = $conn->prepare("UPDATE cargas_combustible
                                   SET ruta_capturada = :ruta,
                                       unidad_id_calculo = :unidad_id_calculo,
                                       segmento_id = :segmento_id,
                                       es_punto_base = :es_punto_base,
                                       motivo_base = :motivo_base
                                   WHERE id = :id");
            $stmtMarkStart = $conn->prepare("UPDATE ruta_unidad_segmentos SET carga_inicio_id = COALESCE(carga_inicio_id, :carga_id) WHERE id = :segmento_id");
        };
        $prepareStatements();

        $runWithReconnect = static function (callable $operation) use (&$conn, $prepareStatements, $isGoneAway) {
            $attempt = 0;
            while (true) {
                try {
                    return $operation();
                } catch (PDOException $e) {
                    if ($attempt === 0 && $isGoneAway($e) && function_exists('getConnection')) {
                        $attempt++;
                        $conn = getConnection();
                        ensureSegmentosSchema($conn);
                        $prepareStatements();
                        continue;
                    }
                    throw $e;
                }
            }
        };

        $segmentoActivoPorRuta = [];
        $rutaVista = [];
        $rutaUnidadVista = [];
        $segmentos = [];

        foreach ($rows as $row) {
            $unidadAsignadaId = (int)$row['unidad_id'];
            $unidadAsignadaNumero = (string)($row['numero_unidad_asignada'] ?? '');
            $numeroReal = trim((string)($row['numero_unidad_real'] ?? ''));
            $rutaHist = trim((string)($row['ruta_hist'] ?? ''));
            $fechaOperativa = (string)$row['fecha_operativa'];

            $unidadCalculo = $unidadesPorNumero[$numeroReal] ?? [
                'id' => $unidadAsignadaId,
                'numero_unidad' => $unidadAsignadaNumero,
                'ruta' => (string)($row['ruta_actual'] ?? ''),
            ];

            $rutaCapturada = $rutaHist !== '' ? $rutaHist : trim((string)($unidadCalculo['ruta'] ?? ''));
            if ($rutaCapturada === '') {
                $rutaCapturada = 'SIN_RUTA';
            }

            $unidadCalculoId = (int)$unidadCalculo['id'];
            $unidadCalculoNumero = (string)($unidadCalculo['numero_unidad'] ?? $unidadAsignadaNumero);
            $claveRutaUnidad = $rutaCapturada . '|' . $unidadCalculoId;

            $segmentoId = 0;
            $esPuntoBase = 0;
            $motivoBase = null;

            $activoRuta = $segmentoActivoPorRuta[$rutaCapturada] ?? null;
            if ($activoRuta && (int)$activoRuta['unidad_id'] === $unidadCalculoId) {
                $segmentoId = (int)$activoRuta['segmento_id'];
            } else {
                if ($activoRuta) {
                    $runWithReconnect(static function () use ($stmtCerrarSegmento, $fechaOperativa, $activoRuta): void {
                        $stmtCerrarSegmento->execute([
                        'fecha_fin' => $fechaOperativa,
                        'id' => (int)$activoRuta['segmento_id'],
                        ]);
                    });
                }

                $motivoInicio = 'inicio_ruta';
                if (!empty($rutaUnidadVista[$claveRutaUnidad])) {
                    $motivoInicio = 'regreso_unidad';
                } elseif (!empty($rutaVista[$rutaCapturada])) {
                    $motivoInicio = 'cambio_unidad';
                }

                $runWithReconnect(static function () use ($stmtInsertSegmento, $rutaCapturada, $unidadCalculoId, $unidadCalculoNumero, $fechaOperativa, $motivoInicio): void {
                    $stmtInsertSegmento->execute([
                    'ruta' => $rutaCapturada,
                    'unidad_id' => $unidadCalculoId,
                    'unidad_numero' => $unidadCalculoNumero,
                    'fecha_inicio' => $fechaOperativa,
                    'motivo' => $motivoInicio,
                    ]);
                });

                $segmentoId = (int)$conn->lastInsertId();
                $segmentoActivoPorRuta[$rutaCapturada] = [
                    'segmento_id' => $segmentoId,
                    'unidad_id' => $unidadCalculoId,
                ];
                $rutaVista[$rutaCapturada] = true;
                $rutaUnidadVista[$claveRutaUnidad] = true;
                $esPuntoBase = 1;
                $motivoBase = $motivoInicio;
            }

            $runWithReconnect(static function () use ($stmtUpdateCarga, $rutaCapturada, $unidadCalculoId, $segmentoId, $esPuntoBase, $motivoBase, $row): void {
                $stmtUpdateCarga->execute([
                'ruta' => $rutaCapturada,
                'unidad_id_calculo' => $unidadCalculoId,
                'segmento_id' => $segmentoId,
                'es_punto_base' => $esPuntoBase,
                'motivo_base' => $motivoBase,
                'id' => (int)$row['id'],
                ]);
            });

            if ($esPuntoBase) {
                $runWithReconnect(static function () use ($stmtMarkStart, $segmentoId, $row): void {
                    $stmtMarkStart->execute([
                        'carga_id' => (int)$row['id'],
                        'segmento_id' => $segmentoId,
                    ]);
                });
            }

            $segmentos[$segmentoId] = true;
        }

        $totalCargas = 0;
        foreach (array_keys($segmentos) as $segmentoId) {
            $totalCargas += (int)$runWithReconnect(static function () use (&$conn, $segmentoId): int {
                return recalculateSegmentById($conn, (int)$segmentoId);
            });
        }

        return [
            'total_segmentos' => count($segmentos),
            'total_cargas' => $totalCargas,
        ];
    }
}

if (!function_exists('syncSingleCargaContextAndRecalculate')) {
    function syncSingleCargaContextAndRecalculate(PDO $conn, int $cargaId, ?string $rutaForzada = null): array {
        ensureSegmentosSchema($conn);
        $fechaExpr = getFechaOperativaCargaExpr($conn, 'c');
        $joinOperativaHistorica = getUnidadOperativaHistoricaJoin('c', 'u', 'uoh');
        $stmt = $conn->prepare("SELECT c.id, c.unidad_id, c.numero_unidad_real, COALESCE(NULLIF(c.ruta_capturada, ''), NULLIF(uoh.ruta, ''), u.ruta) AS ruta_hist, {$fechaExpr} AS fecha_operativa, c.segmento_id AS old_segmento_id
                                FROM cargas_combustible c
                                INNER JOIN unidades u ON u.id = c.unidad_id
                    {$joinOperativaHistorica}
                                WHERE c.id = :id LIMIT 1");
        $stmt->execute(['id' => $cargaId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            throw new Exception('Carga no encontrada para sincronizar segmento');
        }

        $ctx = prepareCargaSegmentContext(
            $conn,
            (int)$row['unidad_id'],
            $row['numero_unidad_real'] ?? null,
            (string)$row['fecha_operativa'],
            $rutaForzada !== null ? $rutaForzada : ($row['ruta_hist'] ?? null)
        );

        $upd = $conn->prepare("UPDATE cargas_combustible
                               SET ruta_capturada = :ruta,
                                   unidad_id_calculo = :unidad_id_calculo,
                                   segmento_id = :segmento_id,
                                   es_punto_base = :es_punto_base,
                                   motivo_base = :motivo_base
                               WHERE id = :id");
        $upd->execute([
            'ruta' => $ctx['ruta_capturada'],
            'unidad_id_calculo' => $ctx['unidad_id_calculo'],
            'segmento_id' => $ctx['segmento_id'],
            'es_punto_base' => $ctx['es_punto_base'],
            'motivo_base' => $ctx['motivo_base'],
            'id' => $cargaId,
        ]);

        if (!empty($ctx['es_punto_base'])) {
            updateSegmentStartCarga($conn, (int)$ctx['segmento_id'], $cargaId);
        }

        $recalc = recalculateSegmentById($conn, (int)$ctx['segmento_id']);
        $oldSegmentoId = isset($row['old_segmento_id']) ? (int)$row['old_segmento_id'] : 0;
        if ($oldSegmentoId > 0 && $oldSegmentoId !== (int)$ctx['segmento_id']) {
            $recalc += recalculateSegmentById($conn, $oldSegmentoId);
        }

        return [
            'context' => $ctx,
            'recalculadas' => $recalc,
            'old_segmento_id' => $oldSegmentoId,
        ];
    }
}
