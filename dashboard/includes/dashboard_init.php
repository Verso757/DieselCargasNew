<?php
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Cache-Control: post-check=0, pre-check=0', false);
header('Pragma: no-cache');
header('Expires: 0');

if (!isset($_SESSION['usuario_id'])) {
    header('Location: ../login.php');
    exit;
}

$dashboard_user_name = $_SESSION['nombre_completo'] ?? $_SESSION['username'] ?? 'Usuario';
$dashboard_user_rol = $_SESSION['rol'] ?? 'usuario';

function dashboard_rol_norm(string $rol): string {
    $r = strtolower(trim($rol));
    if ($r === 'administrador' || $r === 'administrator') {
        return 'admin';
    }
    return $r;
}

function dashboard_can_manage_imports(string $rol): bool {
    return in_array(dashboard_rol_norm($rol), ['admin', 'supervisor', 'jefe'], true);
}
