<?php
// verificar_sesion.php - Verifica si hay sesión activa
header('Content-Type: application/json');
session_start();

if (isset($_SESSION['usuario_id'])) {
    echo json_encode([
        'autenticado' => true,
        'usuario' => [
            'id' => $_SESSION['usuario_id'],
            'username' => $_SESSION['username'] ?? '',
            'nombre' => $_SESSION['nombre_completo'] ?? '',
            'rol' => $_SESSION['rol'] ?? ''
        ]
    ]);
} else {
    echo json_encode([
        'autenticado' => false,
        'redirect' => 'login.php'
    ]);
}
?>
