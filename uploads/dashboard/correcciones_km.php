<?php
// dashboard/correcciones_km.php - Módulo de corrección de kilometrajes anómalos
session_start();

// Headers no-cache
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Cache-Control: post-check=0, pre-check=0', false);
header('Pragma: no-cache');
header('Expires: 0');

if (!isset($_SESSION['usuario_id'])) {
    header('Location: ../login.php');
    exit;
}

$usuario_nombre = $_SESSION['nombre_completo'] ?? $_SESSION['username'] ?? 'Usuario';
$usuario_rol = $_SESSION['rol'] ?? 'usuario';
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#111827">
    <title>Correcciones - Control de Diesel</title>
    <link rel="icon" href="../logo.png" type="image/png">
    <link rel="apple-touch-icon" href="../logo.png">
    <link rel="stylesheet" href="assets/dashboard-modern.css?v=2026-01-29-correcciones-km">
</head>
<body data-page="correcciones-km" data-rol="<?= htmlspecialchars($usuario_rol) ?>">
    <div class="dashboard-layout">
        <aside class="sidebar">
            <div class="logo-section">
                <img src="../logo.png" alt="Logo" class="logo-img">
                <h2>Control de Diesel</h2>
            </div>

            <nav class="nav-menu">
                <a href="index.php" class="nav-item">
                    <span class="icon">📊</span>
                    <span>Dashboard</span>
                </a>
                <a href="estado_diario.php" class="nav-item">
                    <span class="icon">🗓️</span>
                    <span>Estado de ruta x Día</span>
                </a>
                <a href="evidencias.php" class="nav-item">
                    <span class="icon">📸</span>
                    <span>Evidencias</span>
                </a>
                <a href="importar_gasolinera.php" class="nav-item">
                    <span class="icon">📥</span>
                    <span>Importar Gasolinera</span>
                </a>
                <a href="unidades.php" class="nav-item">
                    <span class="icon">🚛</span>
                    <span>Unidades</span>
                </a>
                <a href="presupuestos.php" class="nav-item">
                    <span class="icon">🧾</span>
                    <span>Presupuestos</span>
                </a>
                <a href="faltantes.php" class="nav-item">
                    <span class="icon">🧯</span>
                    <span>Faltantes</span>
                </a>
                <a href="correcciones_km.php" class="nav-item active">
                    <span class="icon">🛠️</span>
                    <span>Correcciones</span>
                </a>
                <a href="../index.php" class="nav-item">
                    <span class="icon">📱</span>
                    <span>App Móvil</span>
                </a>
            </nav>

            <div class="user-section">
                <div class="user-info">
                    <span class="user-icon">👤</span>
                    <div>
                        <div class="user-name"><?= htmlspecialchars($usuario_nombre) ?></div>
                        <div class="user-role"><?= htmlspecialchars($usuario_rol) ?></div>
                    </div>
                </div>
                <a href="../logout.php" class="logout-btn">Cerrar Sesión</a>
            </div>
        </aside>

        <main class="main-content">
            <button class="menu-toggle" onclick="toggleSidebar()">☰</button>

            <header class="page-header">
                <div>
                    <h1>Correcciones</h1>
                    <p class="page-subtitle" id="correccionesSubtitle">Rutas con km/L anómalos (Venta &gt; 5, Utilitaria &gt; 15)</p>
                </div>
                <div class="header-actions">
                    <select id="correccionesTipo" class="tipo-unidad-select" style="height: 32px;">
                        <option value="rendimiento" selected>Km/L</option>
                        <option value="ingreso">Exceso ingreso</option>
                    </select>
                    <select id="cedisFilter" class="tipo-unidad-select" style="height: 32px;">
                        <option value="0" selected>Todos</option>
                        <option value="1">Mochis</option>
                        <option value="2">Guasave</option>
                        <option value="3">Culiacán</option>
                    </select>
                    <input id="correccionesUmbralPrecio" class="range-input" type="number" step="0.01" min="0" value="30" style="height: 32px; width: 150px; display:none;" placeholder="Precio/L >" />
                    <button class="btn-secondary" onclick="cargarCorreccionesKm()">🔄 Actualizar</button>
                </div>
            </header>

            <section class="dashboard-compact">
                <div class="compact-card">
                    <div class="panel-header">
                        <span>Rutas en Corrección</span>
                        <span class="panel-badge" id="anomaliasBadge">--</span>
                    </div>
                    <div style="padding: 12px 12px 6px;">
                        <div class="kpis-row" id="anomaliasCards" style="grid-template-columns: repeat(5, 1fr);"></div>
                        <div id="anomaliasEmpty" style="padding: 14px 10px; color: var(--text-secondary); display:none;">No hay rutas anómalas en este momento.</div>
                    </div>
                </div>

                <div class="compact-card" id="anomaliaDetalleCard" style="display:none;">
                    <div class="panel-header">
                        <span id="anomaliaDetalleTitulo">Detalle</span>
                        <button class="link-btn" onclick="limpiarDetalleCorreccionKm()">Cerrar</button>
                    </div>
                    <div style="padding: 16px 20px;">
                        <div id="anomaliaDetalleBody"></div>
                    </div>
                </div>
            </section>
        </main>
    </div>

    <script src="assets/dashboard.js?v=2026-01-30-dia-anterior"></script>
</body>
</html>
