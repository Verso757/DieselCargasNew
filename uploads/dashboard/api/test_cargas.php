<?php
// Test temporal para verificar cargas de la unidad con ruta 128
require_once __DIR__ . '/../../config.php';

header('Content-Type: application/json');

verificarAutenticacion();

if (!in_array($_SESSION['rol'] ?? 'usuario', ['admin', 'supervisor'])) {
    jsonResponse(['success' => false, 'message' => 'No autorizado'], 403);
}

$conn = getConnection();

try {
    // Verificar la unidad con ruta 128
    $stmt = $conn->query("SELECT id, numero_unidad, ruta, vendedor FROM unidades WHERE ruta = '128'");
    $unidad = $stmt->fetch();
    
    echo "=== UNIDAD CON RUTA 128 ===\n";
    print_r($unidad);
    
    if ($unidad) {
        // Verificar cargas de esta unidad
        $stmt = $conn->prepare("SELECT * FROM cargas_combustible WHERE unidad_id = :unidad_id");
        $stmt->execute(['unidad_id' => $unidad['id']]);
        $cargas = $stmt->fetchAll();
        
        echo "\n\n=== CARGAS DE LA UNIDAD ===\n";
        echo "Total cargas: " . count($cargas) . "\n";
        print_r($cargas);
    }
    
    // Verificar el JOIN completo
    echo "\n\n=== JOIN COMPLETO ===\n";
    $stmt = $conn->query("
        SELECT 
            c.id,
            c.fecha_carga,
            u.numero_unidad,
            u.ruta,
            u.vendedor,
            c.litros_cargados,
            c.total_pagado
        FROM cargas_combustible c
        JOIN unidades u ON c.unidad_id = u.id
        WHERE u.ruta = '128'
    ");
    $resultado = $stmt->fetchAll();
    
    echo "Total registros con JOIN: " . count($resultado) . "\n";
    print_r($resultado);
    
} catch (Exception $e) {
    jsonResponse(['success' => false, 'message' => 'Error en test'], 500);
}
?>
