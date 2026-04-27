CREATE TABLE IF NOT EXISTS unidad_operativa_asignaciones (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

ALTER TABLE unidad_operativa_asignaciones
    MODIFY ruta VARCHAR(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
    MODIFY vendedor VARCHAR(150) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '';

INSERT INTO unidad_operativa_asignaciones (
    unidad_id, ruta, vendedor, cedis, es_default, activo, fecha_inicio, origen
)
SELECT
    u.id,
    COALESCE(u.ruta, ''),
    COALESCE(u.vendedor, ''),
    COALESCE(u.cedis, 1),
    1,
    CASE WHEN COALESCE(u.activo, 1) = 1 THEN 1 ELSE 0 END,
    COALESCE(u.fecha_actualizacion, u.fecha_registro, NOW()),
    'backfill'
FROM unidades u
LEFT JOIN unidad_operativa_asignaciones ua
    ON ua.unidad_id = u.id
   AND ua.es_default = 1
WHERE ua.id IS NULL;
    