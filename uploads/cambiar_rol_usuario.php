<?php
// Script para cambiar el rol de un usuario
require_once 'config.php';

if (php_sapi_name() !== 'cli') {
    die('Este script solo puede ejecutarse desde la línea de comandos');
}

echo "=== CAMBIAR ROL DE USUARIO ===\n\n";

try {
    $conn = getConnection();
    
    // Listar usuarios
    $stmt = $conn->query('SELECT id, username, nombre_completo, rol FROM usuarios ORDER BY id');
    $usuarios = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    echo "Usuarios disponibles:\n";
    foreach ($usuarios as $u) {
        echo "  [{$u['id']}] {$u['username']} ({$u['nombre_completo']}) - Rol actual: {$u['rol']}\n";
    }
    
    echo "\nIngresa el ID del usuario: ";
    $userId = trim(fgets(STDIN));
    
    if (!is_numeric($userId)) {
        die("Error: ID inválido\n");
    }
    
    echo "\nRoles disponibles:\n";
    echo "  1. operador\n";
    echo "  2. supervisor\n";
    echo "  3. admin\n";
    echo "\nSelecciona el nuevo rol (1-3): ";
    $rolOpcion = trim(fgets(STDIN));
    
    $roles = [
        '1' => 'operador',
        '2' => 'supervisor',
        '3' => 'admin'
    ];
    
    if (!isset($roles[$rolOpcion])) {
        die("Error: Opción inválida\n");
    }
    
    $nuevoRol = $roles[$rolOpcion];
    
    // Actualizar rol
    $stmt = $conn->prepare('UPDATE usuarios SET rol = :rol WHERE id = :id');
    $stmt->execute(['rol' => $nuevoRol, 'id' => $userId]);
    
    if ($stmt->rowCount() > 0) {
        echo "\n✅ Rol actualizado exitosamente a: $nuevoRol\n";
        
        // Mostrar usuario actualizado
        $stmt = $conn->prepare('SELECT username, nombre_completo, rol FROM usuarios WHERE id = :id');
        $stmt->execute(['id' => $userId]);
        $usuario = $stmt->fetch();
        
        echo "\nUsuario actualizado:\n";
        echo "  Usuario: {$usuario['username']}\n";
        echo "  Nombre: {$usuario['nombre_completo']}\n";
        echo "  Nuevo Rol: {$usuario['rol']}\n";
    } else {
        echo "\n❌ No se encontró el usuario o no hubo cambios\n";
    }
    
} catch (Exception $e) {
    echo "\n❌ Error: " . $e->getMessage() . "\n";
}
