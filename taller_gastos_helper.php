<?php
// taller_gastos_helper.php - Esquema y utilidades para dashboard Taller/Gastos

if (!function_exists('tallerGastosTableExists')) {
    function tallerGastosTableExists(PDO $conn, string $table): bool {
        $stmt = $conn->prepare("SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t");
        $stmt->execute(['t' => $table]);
        return (int)$stmt->fetchColumn() > 0;
    }
}

if (!function_exists('ensureTallerGastosSchema')) {
    function ensureTallerGastosSchema(PDO $conn): void {
        static $done = false;
        if ($done) return;

        if (!tallerGastosTableExists($conn, 'taller_gastos')) {
            $conn->exec("CREATE TABLE taller_gastos (
                id BIGINT AUTO_INCREMENT PRIMARY KEY,
                cedis TINYINT NOT NULL DEFAULT 0,
                cedis_nombre VARCHAR(60) NOT NULL DEFAULT '',
                tipo VARCHAR(60) NOT NULL DEFAULT '',
                rubro VARCHAR(120) NOT NULL DEFAULT '',
                descripcion VARCHAR(220) NOT NULL DEFAULT '',
                fecha DATE NULL,
                semana TINYINT NULL,
                unidad VARCHAR(60) NOT NULL DEFAULT '',
                mes TINYINT NULL,
                mes_nombre VARCHAR(20) NOT NULL DEFAULT '',
                categoria VARCHAR(60) NOT NULL DEFAULT '',
                total DECIMAL(12,2) NOT NULL DEFAULT 0,
                anio SMALLINT NOT NULL DEFAULT 0,
                source_hash CHAR(40) NOT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY uniq_tg_hash (source_hash),
                INDEX idx_tg_anio_mes (anio, mes),
                INDEX idx_tg_anio_semana (anio, semana),
                INDEX idx_tg_cedis (cedis),
                INDEX idx_tg_categoria (categoria),
                INDEX idx_tg_rubro (rubro),
                INDEX idx_tg_unidad (unidad)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        }

        $done = true;
    }
}

if (!function_exists('tallerGastosNormalizeText')) {
    function tallerGastosNormalizeText($value): string {
        if ($value === null) return '';
        $s = (string)$value;
        $s = str_replace(["\u00A0", "\xC2\xA0"], ' ', $s);
        return trim($s);
    }
}

if (!function_exists('tallerGastosToDecimal')) {
    function tallerGastosToDecimal($value): ?float {
        $s = tallerGastosNormalizeText($value);
        if ($s === '') return null;

        $s = str_replace(['$', 'MXN'], '', $s);
        $s = trim($s);
        if ($s === '') return null;

        $hasComma = strpos($s, ',') !== false;
        $hasDot = strpos($s, '.') !== false;

        if ($hasComma && $hasDot) {
            // Heurística: el separador decimal suele ser el último que aparece.
            $lastComma = strrpos($s, ',');
            $lastDot = strrpos($s, '.');
            if ($lastComma !== false && $lastDot !== false && $lastComma > $lastDot) {
                // 1.234,56 -> quitar miles '.' y decimal ','
                $s = str_replace('.', '', $s);
                $s = str_replace(',', '.', $s);
            } else {
                // 1,234.56 -> quitar miles ','
                $s = str_replace(',', '', $s);
            }
        } elseif ($hasComma && !$hasDot) {
            // 1234,56
            $s = str_replace('.', '', $s);
            $s = str_replace(',', '.', $s);
        } else {
            // 1234.56 o 1,234
            $s = str_replace(',', '', $s);
        }

        if (!is_numeric($s)) {
            if (preg_match('/-?[0-9]+(?:\.[0-9]+)?/', $s, $m)) {
                $s = $m[0];
            }
        }
        if (!is_numeric($s)) return null;
        return (float)$s;
    }
}

if (!function_exists('tallerGastosCedisToId')) {
    function tallerGastosCedisToId(PDO $conn, string $cedisNombre): int {
        $s = mb_strtolower(trim($cedisNombre), 'UTF-8');
        
        // Si escribieron el ID directamente en el Excel (ej. "1", "2")
        if (is_numeric($s) && (int)$s > 0) {
            return (int)$s;
        }
        
        static $map = null;
        if ($map === null) {
            $map = [];
            try {
                $stmt = $conn->query("SELECT id, nombre FROM cedis WHERE activo = 1");
                while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                    $normName = mb_strtolower(trim($row['nombre']), 'UTF-8');
                    $normName = str_replace(['á', 'é', 'í', 'ó', 'ú'], ['a', 'e', 'i', 'o', 'u'], $normName);
                    $map[(int)$row['id']] = $normName;
                }
            } catch (Throwable $e) {}
        }

        $s = str_replace(['á', 'é', 'í', 'ó', 'ú'], ['a', 'e', 'i', 'o', 'u'], $s);
        
        foreach ($map as $id => $name) {
            if ($s === $name || strpos($s, $name) !== false) {
                return $id;
            }
        }
        return 0;
    }
}

if (!function_exists('tallerGastosMesToNumber')) {
    function tallerGastosMesToNumber(string $mesNombre): int {
        $s = mb_strtolower(trim($mesNombre), 'UTF-8');
        $s = str_replace(['á', 'é', 'í', 'ó', 'ú'], ['a', 'e', 'i', 'o', 'u'], $s);
        $map = [
            'enero' => 1,
            'febrero' => 2,
            'marzo' => 3,
            'abril' => 4,
            'mayo' => 5,
            'junio' => 6,
            'julio' => 7,
            'agosto' => 8,
            'septiembre' => 9,
            'setiembre' => 9,
            'octubre' => 10,
            'noviembre' => 11,
            'diciembre' => 12,
        ];
        return (int)($map[$s] ?? 0);
    }
}

if (!function_exists('tallerGastosParseFecha')) {
    function tallerGastosParseFecha(string $fechaRaw, int $anio, int $mesFallback = 0): ?string {
        $s = mb_strtolower(trim($fechaRaw), 'UTF-8');
        $s = str_replace(['á', 'é', 'í', 'ó', 'ú'], ['a', 'e', 'i', 'o', 'u'], $s);
        if ($s === '' || $anio <= 0) return null;

        // Formato esperado: "1-ene" / "16-abr".
        if (preg_match('/^(\d{1,2})\s*[-\/]\s*([a-z]{3,})$/', $s, $m)) {
            $day = (int)$m[1];
            $mon = (string)$m[2];
            $mon = substr($mon, 0, 3);
            $map = [
                'ene' => 1,
                'feb' => 2,
                'mar' => 3,
                'abr' => 4,
                'may' => 5,
                'jun' => 6,
                'jul' => 7,
                'ago' => 8,
                'sep' => 9,
                'set' => 9,
                'oct' => 10,
                'nov' => 11,
                'dic' => 12,
            ];
            $month = (int)($map[$mon] ?? 0);
            if ($month <= 0) $month = $mesFallback;
            if ($month <= 0 || $day <= 0 || $day > 31) return null;
            return sprintf('%04d-%02d-%02d', $anio, $month, $day);
        }

        // Fallback: intentar YYYY-MM-DD
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $s, $m)) {
            return sprintf('%04d-%02d-%02d', (int)$m[1], (int)$m[2], (int)$m[3]);
        }

        return null;
    }
}

?>
