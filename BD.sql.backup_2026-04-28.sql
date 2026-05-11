-- Base de datos para sistema de carga de diesel
CREATE DATABASE IF NOT EXISTS diesel_control CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE diesel_control;

-- Tabla de CEDIS (Centros de Distribución)
CREATE TABLE cedis (
    id TINYINT AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(100) UNIQUE NOT NULL,
    activo TINYINT(1) DEFAULT 1,
    fecha_creacion TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_activo (activo)
) ENGINE=InnoDB;

-- Tabla de usuarios
CREATE TABLE usuarios (
    id INT AUTO_INCREMENT PRIMARY KEY,
    cedis_id TINYINT NULL COMMENT 'Si es NULL, tiene acceso a todos los CEDIS',
    username VARCHAR(50) UNIQUE NOT NULL,
    password VARCHAR(255) NOT NULL,
    nombre_completo VARCHAR(100) NOT NULL,
    rol ENUM('admin', 'supervisor', 'operador') DEFAULT 'operador',
    activo TINYINT(1) DEFAULT 1,
    fecha_creacion TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    ultimo_acceso TIMESTAMP NULL,
    FOREIGN KEY (cedis_id) REFERENCES cedis(id) ON DELETE SET NULL,
    INDEX idx_username (username),
    INDEX idx_activo (activo)
) ENGINE=InnoDB;

-- Tabla de unidades (rutas/vehículos)
CREATE TABLE unidades (
    id INT AUTO_INCREMENT PRIMARY KEY,
    cedis TINYINT NOT NULL DEFAULT 1,
    qr_code VARCHAR(100) UNIQUE NOT NULL,
    numero_unidad VARCHAR(50) NOT NULL,
    ruta VARCHAR(100) NOT NULL,
    vendedor VARCHAR(100) NOT NULL,
    tipo_unidad ENUM('venta','utilitaria','transporte') DEFAULT 'venta',
    tipo_combustible ENUM('Diesel','Gasolina') DEFAULT 'Diesel',
    placas VARCHAR(20),
    marca VARCHAR(50),
    modelo VARCHAR(50),
    capacidad_tanque DECIMAL(8,2),
    activo TINYINT(1) DEFAULT 1,
    fecha_registro TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    fecha_actualizacion TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (cedis) REFERENCES cedis(id) ON DELETE RESTRICT,
    INDEX idx_qr (qr_code),
    INDEX idx_numero (numero_unidad),
    INDEX idx_tipo_unidad (tipo_unidad),
    INDEX idx_tipo_combustible (tipo_combustible),
    INDEX idx_activo (activo)
) ENGINE=InnoDB;

-- Tabla principal de cargas de combustible
CREATE TABLE cargas_combustible (
    id INT AUTO_INCREMENT PRIMARY KEY,
    unidad_id INT NOT NULL,
    
    -- Datos de la carga
    litros_cargados DECIMAL(8,2) NOT NULL,
    precio_litro DECIMAL(8,2) NOT NULL,
    total_pagado DECIMAL(10,2) NOT NULL,
    tipo_combustible VARCHAR(50) DEFAULT 'Diesel',

    
    -- Kilometraje y cálculos
    kilometraje_actual INT NOT NULL,
    kilometraje_anterior INT,
    diferencia_km INT,
    rendimiento DECIMAL(8,2) COMMENT 'km por litro',
    dias_desde_ultima_carga INT,
    
    -- Ubicación
    latitud DECIMAL(10,8),
    longitud DECIMAL(11,8),
    gasolinera VARCHAR(200),
    dentro_geofence TINYINT(1) DEFAULT 1,
    
    -- Archivos
    foto_ticket VARCHAR(255),
    foto_odometro VARCHAR(255),
    firma_digital TEXT COMMENT 'Base64 de la firma',
    
    -- Metadatos
    observaciones TEXT,
    fecha_carga TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    fecha_sincronizacion TIMESTAMP NULL COMMENT 'Para modo offline',
    carga_offline TINYINT(1) DEFAULT 0,
    
    -- Control
    estado ENUM('pendiente', 'aprobado', 'rechazado', 'alerta') DEFAULT 'pendiente',
    motivo_alerta TEXT,
    usuario_aprobo INT,
    fecha_aprobacion TIMESTAMP NULL,
    
    FOREIGN KEY (unidad_id) REFERENCES unidades(id) ON DELETE CASCADE,
    FOREIGN KEY (usuario_aprobo) REFERENCES usuarios(id) ON DELETE SET NULL,
    INDEX idx_unidad (unidad_id),
    INDEX idx_fecha (fecha_carga),
    INDEX idx_estado (estado),
    INDEX idx_offline (carga_offline)
) ENGINE=InnoDB;


-- Tabla de alertas generadas
CREATE TABLE alertas (
    id INT AUTO_INCREMENT PRIMARY KEY,
    carga_id INT NOT NULL,
    tipo_alerta ENUM('carga_duplicada', 'rendimiento_bajo', 'inconsistencia_km', 'fuera_geofence', 'otra') NOT NULL,
    descripcion TEXT NOT NULL,
    severidad ENUM('baja', 'media', 'alta') DEFAULT 'media',
    revisada TINYINT(1) DEFAULT 0,
    fecha_alerta TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    
    FOREIGN KEY (carga_id) REFERENCES cargas_combustible(id) ON DELETE CASCADE,
    INDEX idx_carga (carga_id),
    INDEX idx_revisada (revisada),
    INDEX idx_tipo (tipo_alerta)
) ENGINE=InnoDB;

-- Tabla para logs de sincronización offline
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