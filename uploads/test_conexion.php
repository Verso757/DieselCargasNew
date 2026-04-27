<?php
// test_conexion.php - Prueba de conexión a la base de datos
header('Content-Type: application/json');

require_once 'config.php';

$resultado = [
    'timestamp' => date('Y-m-d H:i:s'),
    'conexion_bd' => false,
    'sesion_activa' => false,
    'usuario' => null,
    'tablas' => [],
    'mensaje' => ''
];

// Verificar sesión
if (isset($_SESSION['usuario_id'])) {
    $resultado['sesion_activa'] = true;
    $resultado['usuario'] = [
        'id' => $_SESSION['usuario_id'],
        'username' => $_SESSION['username'] ?? 'N/A',
        'nombre' => $_SESSION['nombre_completo'] ?? 'N/A',
        'rol' => $_SESSION['rol'] ?? 'N/A'
    ];
}

// Probar conexión a BD
try {
    $conn = getConnection();
    $resultado['conexion_bd'] = true;
    $resultado['mensaje'] = 'Conexión exitosa a la base de datos';
    
    // Verificar tablas principales
    $tablas = ['usuarios', 'unidades', 'cargas_combustible'];
    foreach ($tablas as $tabla) {
        try {
            $stmt = $conn->query("SELECT COUNT(*) as total FROM $tabla");
            $count = $stmt->fetch();
            $resultado['tablas'][$tabla] = [
                'existe' => true,
                'registros' => $count['total']
            ];
        } catch (PDOException $e) {
            $resultado['tablas'][$tabla] = [
                'existe' => false,
                'error' => $e->getMessage()
            ];
        }
    }
    
    // Información de conexión (ocultar contraseña)
    $resultado['config'] = [
        'host' => DB_HOST,
        'database' => DB_NAME,
        'user' => DB_USER
    ];
    
} catch (PDOException $e) {
    $resultado['conexion_bd'] = false;
    $resultado['mensaje'] = 'Error de conexión: ' . $e->getMessage();
}

echo json_encode($resultado, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
?>
