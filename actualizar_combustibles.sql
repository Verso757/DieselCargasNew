-- Script para actualizar tipos de combustible existentesok
-- Ejecutar este script para cambiar "Diesel Premium" a "Diesel"

USE diesel_control;

-- Actualizar cargas existentes con "Diesel Premium" a "Diesel"
UPDATE cargas_combustible 
SET tipo_combustible = 'Diesel' 
WHERE tipo_combustible LIKE '%Premium%';

-- Ver resumen de tipos de combustible en cargas
SELECT tipo_combustible, COUNT(*) as total
FROM cargas_combustible
GROUP BY tipo_combustible
ORDER BY total DESC;

-- Ver tipos de combustible en unidades
SELECT tipo_combustible, COUNT(*) as total
FROM unidades
GROUP BY tipo_combustible
ORDER BY total DESC;

-- Mensaje de confirmación
SELECT 'Tipos de combustible actualizados correctamente' as resultado;


