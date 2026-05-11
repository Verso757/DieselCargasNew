-- phpMyAdmin SQL Dump
-- version 5.2.2
-- https://www.phpmyadmin.net/
--
-- Servidor: 127.0.0.1:3306
-- Tiempo de generación: 28-04-2026 a las 23:32:26
-- Versión del servidor: 11.8.6-MariaDB-log
-- Versión de PHP: 7.2.34

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/!*40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT *!/;
/!*40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS *!/;
/!*40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION *!/;
/!*40101 SET NAMES utf8mb4 *!/;

--
-- Base de datos: `u752784733_diesel`
--

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `alertas`
--

CREATE TABLE `alertas` (
    `id` int(11) NOT NULL,
    `carga_id` int(11) NOT NULL,
    `tipo_alerta` enum('carga_duplicada','rendimiento_bajo','inconsistencia_km','fuera_geofence','otra') NOT NULL,
    `descripcion` text NOT NULL,
    `severidad` enum('baja','media','alta') DEFAULT 'media',
    `revisada` tinyint(1) DEFAULT 0,
    `fecha_alerta` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `cargas_combustible`
--

CREATE TABLE `cargas_combustible` (
    `id` int(11) NOT NULL,
    `unidad_id` int(11) NOT NULL,
    `unidad_id_calculo` int(11) DEFAULT NULL,
    `segmento_id` bigint(20) UNSIGNED DEFAULT NULL,
    `es_punto_base` tinyint(1) NOT NULL DEFAULT 0,
    `motivo_base` varchar(50) DEFAULT NULL,
    `numero_unidad_real` varchar(50) DEFAULT NULL,
    `ruta_capturada` varchar(100) DEFAULT NULL,
    `cedis_override` tinyint(4) DEFAULT NULL,
    `litros_cargados` decimal(8,2) NOT NULL,
    `precio_litro` decimal(8,2) NOT NULL,
    `total_pagado` decimal(10,2) NOT NULL,
    `tipo_combustible` varchar(50) DEFAULT 'Diesel',
    `kilometraje_actual` int(11) NOT NULL,
    `kilometraje_anterior` int(11) DEFAULT NULL,
    `diferencia_km` int(11) DEFAULT NULL,
    `rendimiento` decimal(8,2) DEFAULT NULL COMMENT 'km por litro',
    `dias_desde_ultima_carga` int(11) DEFAULT NULL,
    `latitud` decimal(10,8) DEFAULT NULL,
    `longitud` decimal(11,8) DEFAULT NULL,
    `gasolinera` varchar(200) DEFAULT NULL,
    `dentro_geofence` tinyint(1) DEFAULT 1,
    `foto_ticket` varchar(255) DEFAULT NULL,
    `foto_odometro` varchar(255) DEFAULT NULL,
    `observaciones` text DEFAULT NULL,
    `fecha_carga` timestamp NULL DEFAULT current_timestamp(),
    `fecha_sincronizacion` timestamp NULL DEFAULT NULL COMMENT 'Para modo offline',
    `carga_offline` tinyint(1) DEFAULT 0,
    `estado` enum('pendiente','aprobado','rechazado','alerta') DEFAULT 'pendiente',
    `motivo_alerta` text DEFAULT NULL,
    `usuario_aprobo` int(11) DEFAULT NULL,
    `fecha_aprobacion` timestamp NULL DEFAULT NULL,
    `fecha_captura_dispositivo` datetime DEFAULT NULL COMMENT 'Fecha/hora capturada en el dispositivo (puede ser offline)'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `catalogo_documentos`
--

CREATE TABLE `catalogo_documentos` (
    `id` int(11) NOT NULL,
    `nombre` varchar(100) NOT NULL COMMENT 'Póliza, Tarjeta de Circulación, Verificación, Tag...',
    `requiere_vencimiento` tinyint(1) DEFAULT 1 COMMENT '0=No vence (ej. Factura), 1=Sí vence (ej. Póliza)',
    `activo` tinyint(1) DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `cedis`
--

CREATE TABLE `cedis` (
    `id` tinyint(4) NOT NULL,
    `nombre` varchar(100) NOT NULL,
    `activo` tinyint(1) DEFAULT 1,
    `fecha_creacion` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `no_cargo`
--

CREATE TABLE `no_cargo` (
    `id` int(11) NOT NULL,
    `unidad_id` int(11) NOT NULL,
    `fecha` date NOT NULL,
    `usuario_id` int(11) DEFAULT NULL,
    `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
    `updated_at` timestamp NULL DEFAULT NULL ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `presupuestos_ruta_semanal`
--

CREATE TABLE `presupuestos_ruta_semanal` (
    `id` int(11) NOT NULL,
    `ruta` varchar(100) NOT NULL,
    `dia_semana` tinyint(3) UNSIGNED NOT NULL,
    `litros_presupuesto` decimal(8,2) NOT NULL,
    `activo` tinyint(1) DEFAULT 1,
    `fecha_creacion` timestamp NULL DEFAULT current_timestamp(),
    `fecha_actualizacion` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `ruta_unidad_segmentos`
--

CREATE TABLE `ruta_unidad_segmentos` (
    `id` bigint(20) UNSIGNED NOT NULL,
    `ruta` varchar(100) NOT NULL,
    `unidad_id` int(11) NOT NULL,
    `unidad_numero` varchar(50) NOT NULL,
    `fecha_inicio` datetime NOT NULL,
    `fecha_fin` datetime DEFAULT NULL,
    `activo` tinyint(1) NOT NULL DEFAULT 1,
    `motivo_inicio` varchar(50) NOT NULL DEFAULT 'inicio_ruta',
    `carga_inicio_id` int(11) DEFAULT NULL,
    `created_at` timestamp NULL DEFAULT current_timestamp(),
    `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `sync_log`
--

CREATE TABLE `sync_log` (
    `id` int(11) NOT NULL,
    `carga_id` int(11) DEFAULT NULL,
    `accion` varchar(50) DEFAULT NULL,
    `estado` enum('exitoso','fallido','pendiente') DEFAULT 'pendiente',
    `error_mensaje` text DEFAULT NULL,
    `fecha_intento` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `taller_gastos`
--

CREATE TABLE `taller_gastos` (
    `id` bigint(20) NOT NULL,
    `cedis` tinyint(4) NOT NULL DEFAULT 0,
    `cedis_nombre` varchar(60) NOT NULL DEFAULT '',
    `tipo` varchar(60) NOT NULL DEFAULT '',
    `rubro` varchar(120) NOT NULL DEFAULT '',
    `descripcion` varchar(220) NOT NULL DEFAULT '',
    `fecha` date DEFAULT NULL,
    `semana` tinyint(4) DEFAULT NULL,
    `unidad` varchar(60) NOT NULL DEFAULT '',
    `mes` tinyint(4) DEFAULT NULL,
    `mes_nombre` varchar(20) NOT NULL DEFAULT '',
    `categoria` varchar(60) NOT NULL DEFAULT '',
    `total` decimal(12,2) NOT NULL DEFAULT 0.00,
    `anio` smallint(6) NOT NULL DEFAULT 0,
    `source_hash` char(40) NOT NULL,
    `created_at` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `ultimas_cargas_unidad`
--

CREATE ALGORITHM=UNDEFINED DEFINER=`u752784733_diesel`@`127.0.0.1` SQL SECURITY DEFINER VIEW `ultimas_cargas_unidad`  AS SELECT `c`.`id` AS `id`, `c`.`unidad_id` AS `unidad_id`, `c`.`litros_cargados` AS `litros_cargados`, `c`.`precio_litro` AS `precio_litro`, `c`.`total_pagado` AS `total_pagado`, `c`.`tipo_combustible` AS `tipo_combustible`, `c`.`folio_ticket` AS `folio_ticket`, `c`.`kilometraje_actual` AS `kilometraje_actual`, `c`.`kilometraje_anterior` AS `kilometraje_anterior`, `c`.`diferencia_km` AS `diferencia_km`, `c`.`rendimiento` AS `rendimiento`, `c`.`dias_desde_ultima_carga` AS `dias_desde_ultima_carga`, `c`.`latitud` AS `latitud`, `c`.`longitud` AS `longitud`, `c`.`gasolinera` AS `gasolinera`, `c`.`dentro_geofence` AS `dentro_geofence`, `c`.`foto_ticket` AS `foto_ticket`, `c`.`foto_odometro` AS `foto_odometro`, `c`.`firma_digital` AS `firma_digital`, `c`.`observaciones` AS `observaciones`, `c`.`fecha_carga` AS `fecha_carga`, `c`.`fecha_sincronizacion` AS `fecha_sincronizacion`, `c`.`carga_offline` AS `carga_offline`, `c`.`estado` AS `estado`, `c`.`motivo_alerta` AS `motivo_alerta`, `c`.`usuario_aprobo` AS `usuario_aprobo`, `c`.`fecha_aprobacion` AS `fecha_aprobacion`, `u`.`numero_unidad` AS `numero_unidad`, `u`.`ruta` AS `ruta`, row_number() over ( partition by `c`.`unidad_id` order by `c`.`fecha_carga` desc) AS `row_num` FROM (`cargas_combustible` `c` join `unidades` `u` on(`c`.`unidad_id` = `u`.`id`)) WHERE `c`.`estado` <> 'rechazado' ;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `unidades`
--

CREATE TABLE `unidades` (
    `id` int(11) NOT NULL,
    `qr_code` varchar(100) NOT NULL,
    `numero_unidad` varchar(50) NOT NULL,
    `ruta` varchar(100) NOT NULL,
    `vendedor` varchar(100) NOT NULL,
    `tipo_unidad` enum('venta','utilitaria','transporte') NOT NULL DEFAULT 'venta',
    `tipo_combustible` enum('Diesel','Gasolina') NOT NULL DEFAULT 'Diesel',
    `cedis` tinyint(4) NOT NULL DEFAULT 1,
    `placas` varchar(20) DEFAULT NULL,
    `marca` varchar(50) DEFAULT NULL,
    `modelo` varchar(50) DEFAULT NULL,
    `capacidad_tanque` decimal(8,2) DEFAULT NULL,
    `activo` tinyint(1) DEFAULT 1,
    `fecha_registro` timestamp NULL DEFAULT current_timestamp(),
    `fecha_actualizacion` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `unidades_documentos`
--

CREATE TABLE `unidades_documentos` (
    `id` int(11) NOT NULL,
    `unidad_id` int(11) NOT NULL,
    `tipo_documento_id` int(11) NOT NULL,
    `numero_referencia` varchar(100) DEFAULT NULL COMMENT 'Folio, número de póliza, ID del Tag, etc.',
    `archivo_path` varchar(255) NOT NULL COMMENT 'Ruta del PDF o imagen subida',
    `fecha_emision` date DEFAULT NULL,
    `fecha_vencimiento` date DEFAULT NULL,
    `alertar_dias` int(11) DEFAULT 30 COMMENT 'Días antes del vencimiento para lanzar alerta',
    `notas` text DEFAULT NULL,
    `activo` tinyint(1) DEFAULT 1 COMMENT '1=Vigente, 0=Histórico/Renovado',
    `fecha_creacion` timestamp DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `unidad_operativa_asignaciones`
--

CREATE TABLE `unidad_operativa_asignaciones` (
    `id` int(11) NOT NULL,
    `unidad_id` int(11) NOT NULL,
    `ruta` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
    `vendedor` varchar(150) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
    `cedis` tinyint(4) NOT NULL DEFAULT 1,
    `es_default` tinyint(1) NOT NULL DEFAULT 1,
    `activo` tinyint(1) NOT NULL DEFAULT 1,
    `fecha_inicio` datetime NOT NULL DEFAULT current_timestamp(),
    `fecha_fin` datetime DEFAULT NULL,
    `origen` varchar(30) NOT NULL DEFAULT 'manual',
    `created_at` timestamp NULL DEFAULT current_timestamp(),
    `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `sync_log`
--

CREATE TABLE `sync_log` (
    `id` int(11) NOT NULL,
    `carga_id` int(11) DEFAULT NULL,
    `accion` varchar(50) DEFAULT NULL,
    `estado` enum('exitoso','fallido','pendiente') DEFAULT 'pendiente',
    `error_mensaje` text DEFAULT NULL,
    `fecha_intento` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

-- Filtros y indices (AJUSTAR después de import si es necesario)

COMMIT;

/!*40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT *!/;
/!*40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS *!/;
/!*40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION *!/;
CREATE TABLE sync_log (
    id INT AUTO_INCREMENT PRIMARY KEY,
    carga_id INT,
    accion VARCHAR(50),
    estado ENUM('exitoso', 'fallido', 'pendiente') DEFAULT 'pendiente',
    error_mensaje TEXT,
    fecha_intento TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    
    FOREIGN KEY (carga_id) REFERENCES cargas_combustible(id) ON DELETE CASCADE,
    INDEX idx_estado (estado),
    INDEX idx_fecha (fecha_intento)
) ENGINE=InnoDB;

-- Presupuesto semanal por ruta (litros esperados por día de semana)
-- dia_semana usa WEEKDAY(): 0=Lunes ... 6=Domingo
CREATE TABLE presupuestos_ruta_semanal (
    id INT AUTO_INCREMENT PRIMARY KEY,
    ruta VARCHAR(100) NOT NULL,
    dia_semana TINYINT UNSIGNED NOT NULL,
    litros_presupuesto DECIMAL(8,2) NOT NULL,
    activo TINYINT(1) DEFAULT 1,
    fecha_creacion TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    fecha_actualizacion TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_ruta_dia (ruta, dia_semana),
    INDEX idx_ruta (ruta),
    INDEX idx_activo (activo)
) ENGINE=InnoDB;

-- Vista para obtener últimas 3 cargas por unidad
CREATE VIEW ultimas_cargas_unidad AS
SELECT 
    c.*,
    u.numero_unidad,
    u.ruta,
    ROW_NUMBER() OVER (PARTITION BY c.unidad_id ORDER BY c.fecha_carga DESC) as row_num
FROM cargas_combustible c
INNER JOIN unidades u ON c.unidad_id = u.id
WHERE c.estado != 'rechazado';

-- Insertar usuario admin por defecto
INSERT INTO usuarios (username, password, nombre_completo, rol) 
VALUES ('admin', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'Administrador', 'admin');
-- Contraseña: password (cambiar en producción)

-- --------------------------------------------------------
-- MÓDULO DE EXPEDIENTE DIGITAL (ARCHIVOS)
-- --------------------------------------------------------

-- 1. Catálogo maestro de tipos de documento
CREATE TABLE catalogo_documentos (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(100) NOT NULL UNIQUE COMMENT 'Póliza, Tarjeta de Circulación, Verificación, Tag...',
    requiere_vencimiento TINYINT(1) DEFAULT 1 COMMENT '0=No vence, 1=Sí vence',
    activo TINYINT(1) DEFAULT 1
) ENGINE=InnoDB;

INSERT INTO catalogo_documentos (nombre, requiere_vencimiento) VALUES 
('Póliza de Seguro', 1),
('Tarjeta de Circulación', 1),
('Verificación Vehicular', 1),
('Tag de Casetas', 0),
('Tag de Gasolina', 0),
('Factura de Vehículo', 0);

-- 2. Tabla relacional de archivos por unidad
CREATE TABLE unidades_documentos (
    id INT AUTO_INCREMENT PRIMARY KEY,
    unidad_id INT NOT NULL,
    tipo_documento_id INT NOT NULL,
    usuario_id INT NULL COMMENT 'Usuario que subió el documento',
    numero_referencia VARCHAR(100) NULL COMMENT 'Folio, número de póliza, ID del Tag, etc.',
    archivo_path VARCHAR(255) NOT NULL COMMENT 'Ruta del PDF o imagen subida',
    fecha_emision DATE NULL,
    fecha_vencimiento DATE NULL,
    alertar_dias INT DEFAULT 30 COMMENT 'Días antes del vencimiento para lanzar alerta',
    monto DECIMAL(12,2) NULL COMMENT 'Monto o costo (ej. factura, póliza)',
    notas TEXT NULL,
    activo TINYINT(1) DEFAULT 1 COMMENT '1=Vigente, 0=Histórico/Renovado',
    fecha_creacion TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (unidad_id) REFERENCES unidades(id) ON DELETE CASCADE,
    FOREIGN KEY (tipo_documento_id) REFERENCES catalogo_documentos(id) ON DELETE RESTRICT,
    FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE SET NULL,
    INDEX idx_unidad (unidad_id),
    INDEX idx_vencimiento (fecha_vencimiento),
    INDEX idx_activo (activo)
) ENGINE=InnoDB;