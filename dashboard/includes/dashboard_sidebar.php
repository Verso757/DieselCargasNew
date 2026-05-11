<?php
declare(strict_types=1);

if (!isset($dashboard_nav_active)) {
    throw new RuntimeException('Definir $dashboard_nav_active antes de dashboard_sidebar.php');
}

$nav      = (string) $dashboard_nav_active;
$rolN     = dashboard_rol_norm($dashboard_user_rol);
$canImport = dashboard_can_manage_imports($dashboard_user_rol);

if (!function_exists('dash_nav_active')) {
    function dash_nav_active(string $key, string $current): string {
        return $key === $current ? ' nav-item active' : ' nav-item';
    }
}

// Iniciales para el avatar de usuario
$userInitial = strtoupper(mb_substr(trim((string)$dashboard_user_name), 0, 1, 'UTF-8'));
if ($userInitial === '') { $userInitial = '·'; }
?>
<aside class="sidebar" id="dashboardSidebar" aria-label="Menú principal">
    <div class="logo-section">
        <img src="../logo.png" alt="" class="logo-img" width="56" height="56" decoding="async">
        <h2>Control de Diesel</h2>
        <p class="logo-tagline">Panel operativo</p>
    </div>

    <nav class="nav-menu" aria-label="Secciones">
        <div class="nav-group">
            <div class="nav-group-label">Operación del día</div>
            <a href="estado_diario.php" class="<?= trim(dash_nav_active('estado_diario', $nav)) ?>" data-nav="estado_diario">
                <span class="icon" aria-hidden="true">🗓️</span>
                <span class="nav-text">Estado de ruta × día</span>
            </a>
            <a href="faltantes.php" class="<?= trim(dash_nav_active('faltantes', $nav)) ?>" data-nav="faltantes">
                <span class="icon" aria-hidden="true">🧯</span>
                <span class="nav-text">Faltantes</span>
            </a>
            <a href="evidencias.php" class="<?= trim(dash_nav_active('evidencias', $nav)) ?>" data-nav="evidencias">
                <span class="icon" aria-hidden="true">📸</span>
                <span class="nav-text">Evidencias</span>
            </a>
        </div>

        <div class="nav-group">
            <div class="nav-group-label">Análisis</div>
            <a href="index.php" class="<?= trim(dash_nav_active('dashboard', $nav)) ?>" data-nav="dashboard">
                <span class="icon" aria-hidden="true">📊</span>
                <span class="nav-text">Dashboard</span>
            </a>
            <a href="presupuestos.php" class="<?= trim(dash_nav_active('presupuestos', $nav)) ?>" data-nav="presupuestos">
                <span class="icon" aria-hidden="true">🧾</span>
                <span class="nav-text">Presupuestos</span>
            </a>
        </div>

        <div class="nav-group">
            <div class="nav-group-label">Catálogo</div>
            <a href="unidades.php" class="<?= trim(dash_nav_active('unidades', $nav)) ?>" data-nav="unidades">
                <span class="icon" aria-hidden="true">🚛</span>
                <span class="nav-text">Unidades</span>
            </a>
            <a href="archivos.php" class="<?= trim(dash_nav_active('archivos', $nav)) ?>" data-nav="archivos">
                <span class="icon" aria-hidden="true">📁</span>
                <span class="nav-text">Documentos</span>
            </a>
            <?php if ($canImport): ?>
            <a href="importar_gasolinera.php" class="<?= trim(dash_nav_active('importar', $nav)) ?>" data-nav="importar">
                <span class="icon" aria-hidden="true">📥</span>
                <span class="nav-text">Importar Excel</span>
            </a>
            <?php endif; ?>
        </div>

        <div class="nav-group">
            <div class="nav-group-label">Mantenimiento</div>
            <a href="correcciones_km.php" class="<?= trim(dash_nav_active('correcciones', $nav)) ?>" data-nav="correcciones">
                <span class="icon" aria-hidden="true">🛠️</span>
                <span class="nav-text">Correcciones km</span>
            </a>
            <a href="taller_gastos.php" class="<?= trim(dash_nav_active('taller', $nav)) ?>" data-nav="taller">
                <span class="icon" aria-hidden="true">🧰</span>
                <span class="nav-text">Taller · Gastos</span>
            </a>
        </div>

        <div class="nav-group nav-group--footer">
            <a href="../index.php" class="nav-item nav-item--app" data-nav="app">
                <span class="icon" aria-hidden="true">📱</span>
                <span class="nav-text">App captura</span>
            </a>
        </div>
    </nav>

    <div class="user-section">
        <div class="user-info">
            <span class="user-icon" aria-hidden="true"><?= htmlspecialchars($userInitial, ENT_QUOTES, 'UTF-8') ?></span>
            <div>
                <div class="user-name"><?= htmlspecialchars((string)$dashboard_user_name, ENT_QUOTES, 'UTF-8') ?></div>
                <div class="user-role"><?= htmlspecialchars((string)$dashboard_user_rol, ENT_QUOTES, 'UTF-8') ?></div>
            </div>
        </div>
        <a href="../logout.php" class="logout-btn">Cerrar sesión</a>
    </div>
</aside>
