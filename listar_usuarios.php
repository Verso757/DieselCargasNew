<?php
// Script temporal para listar usuarios
require_once 'config.php';

try {
    $conn = getConnection();
    $stmt = $conn->query('
        SELECT 
            id, 
            username, 
            nombre_completo, 
            rol, 
            activo,
            DATE_FORMAT(fecha_creacion, "%Y-%m-%d %H:%i") as fecha_creacion,
            DATE_FORMAT(ultimo_acceso, "%Y-%m-%d %H:%i") as ultimo_acceso
        FROM usuarios 
        ORDER BY id
    ');
    
    $usuarios = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    echo "=== USUARIOS EN EL SISTEMA ===\n\n";
    echo "Total de usuarios: " . count($usuarios) . "\n\n";
    
    foreach ($usuarios as $u) {
        echo "ID: {$u['id']}\n";
        echo "Usuario: {$u['username']}\n";
        echo "Nombre: {$u['nombre_completo']}\n";
        echo "Rol: {$u['rol']}\n";
        echo "Activo: " . ($u['activo'] ? 'Sí' : 'No') . "\n";
        echo "Creado: {$u['fecha_creacion']}\n";
        echo "Último acceso: " . ($u['ultimo_acceso'] ?: 'Nunca') . "\n";
        echo str_repeat('-', 50) . "\n";
    }
    
} catch (Exception $e) {
    echo "Error: " . $e->getMessage() . "\n";
}
