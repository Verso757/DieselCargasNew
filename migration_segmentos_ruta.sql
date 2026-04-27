-- Segmentación operativa por ruta + unidad real para evitar rendimientos irreales por cambios de odómetro

CREATE TABLE IF NOT EXISTS ruta_unidad_segmentos (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

ALTER TABLE cargas_combustible
    ADD COLUMN ruta_capturada VARCHAR(100) NULL AFTER numero_unidad_real,
    ADD COLUMN unidad_id_calculo INT NULL AFTER unidad_id,
    ADD COLUMN segmento_id BIGINT UNSIGNED NULL AFTER unidad_id_calculo,
    ADD COLUMN es_punto_base TINYINT(1) NOT NULL DEFAULT 0 AFTER segmento_id,
    ADD COLUMN motivo_base VARCHAR(50) NULL AFTER es_punto_base;

ALTER TABLE cargas_combustible
    ADD INDEX idx_cargas_segmento_id (segmento_id),
    ADD INDEX idx_cargas_unidad_calculo (unidad_id_calculo),
    ADD INDEX idx_cargas_ruta_capturada (ruta_capturada);

-- Después de aplicar esta migración, ejecutar dashboard/api/recalcular_todas.php para reconstruir segmentos históricos.
