-- Migration: Agregar campo para unidad real (física) que cargó
-- Fecha: 2026-01-20
-- Descripción: Permite registrar cuando la unidad física que carga difiere de la asignada a la ruta

-- Agregar columna para número de unidad real
ALTER TABLE cargas_combustible 
ADD COLUMN numero_unidad_real VARCHAR(50) NULL 
AFTER unidad_id
COMMENT 'Número de unidad física que realmente cargó (puede diferir de la asignada a la ruta)';

-- Agregar índice para búsquedas
ALTER TABLE cargas_combustible 
ADD INDEX idx_numero_unidad_real (numero_unidad_real);

-- Nota: Si la columna ya existe, esto dará error. Es normal, solo ejecuta una vez.
