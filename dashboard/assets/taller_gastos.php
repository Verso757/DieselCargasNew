<?php
// dashboard/taller_gastos.php - Dashboard interactivo de Gastos de Taller
session_start();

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

$rolRaw = strtolower(trim((string)$usuario_rol));
if ($rolRaw === 'administrador' || $rolRaw === 'administrator') {
    $rolRaw = 'admin';
}
$puedeImportar = in_array($rolRaw, ['admin', 'supervisor', 'jefe'], true);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#111827">
    <title>Taller - Gastos</title>
    <link rel="icon" href="../logo.png" type="image/png">
    <link rel="apple-touch-icon" href="../logo.png">
    <link rel="stylesheet" href="assets/dashboard-modern.css?v=2026-04-22-slim2">
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
</head>
<body data-page="taller-gastos" data-rol="<?= htmlspecialchars((string)$usuario_rol) ?>">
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
                <a href="correcciones_km.php" class="nav-item">
                    <span class="icon">🛠️</span>
                    <span>Correcciones</span>
                </a>
                <a href="taller_gastos.php" class="nav-item active">
                    <span class="icon">🧰</span>
                    <span>Taller - Gastos</span>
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
                        <div class="user-name"><?= htmlspecialchars((string)$usuario_nombre) ?></div>
                        <div class="user-role"><?= htmlspecialchars((string)$usuario_rol) ?></div>
                    </div>
                </div>
                <a href="../logout.php" class="logout-btn">Cerrar Sesión</a>
            </div>
        </aside>

        <main class="main-content">
            <button class="menu-toggle" onclick="toggleSidebar()">☰</button>

            <header class="page-header">
                <div>
                    <h1>Taller - Gastos</h1>
                    <p class="page-subtitle">Dashboard interactivo (filtra por categoría, rubro y unidad)</p>
                </div>
                <div class="header-actions">
                    <button class="btn-secondary" type="button" onclick="cargarTallerGastosDashboard()">🔄 Actualizar</button>
                </div>
            </header>

            <!-- Barra de filtros horizontal -->
            <section class="tg-filter-bar">
                <div class="tg-filter-group">
                    <span class="tg-filter-label">CEDIS</span>
                    <select id="cedisFilter" class="tg-select">
                        <option value="0" selected>Todos</option>
                        <option value="1">Mochis</option>
                        <option value="2">Guasave</option>
                        <option value="3">Culiacán</option>
                    </select>
                </div>
                <div class="tg-fdiv"></div>
                <div class="tg-filter-group">
                    <span class="tg-filter-label">Año</span>
                    <select id="tgAnio" class="tg-select">
                        <option value="0" selected>Todos</option>
                    </select>
                </div>
                <div class="tg-filter-group">
                    <span class="tg-filter-label">Mes</span>
                    <select id="tgMes" class="tg-select">
                        <option value="0" selected>Todos</option>
                        <option value="1">Enero</option>
                        <option value="2">Febrero</option>
                        <option value="3">Marzo</option>
                        <option value="4">Abril</option>
                        <option value="5">Mayo</option>
                        <option value="6">Junio</option>
                        <option value="7">Julio</option>
                        <option value="8">Agosto</option>
                        <option value="9">Septiembre</option>
                        <option value="10">Octubre</option>
                        <option value="11">Noviembre</option>
                        <option value="12">Diciembre</option>
                    </select>
                </div>
                <div class="tg-fdiv"></div>
                <div class="tg-filter-group tg-filter-group--cats">
                    <span class="tg-filter-label">Categoría</span>
                    <div id="tgCategoriaList" class="tg-chips"></div>
                </div>
                <div class="tg-filter-total">
                    <span class="tg-filter-total-label">Total</span>
                    <span class="tg-filter-total-value" id="tgGrandTotal">--</span>
                </div>
            </section>

            <!-- Indicador de filtros activos -->
            <div id="tgActiveFilters" class="tg-active-filters-bar" style="display:none;"></div>

            <!-- Paneles principales -->
            <section class="taller-panels">
                <div class="taller-charts-grid">
                    <div class="table-card">
                        <div class="table-header">
                            <h3>Total por Semana</h3>
                        </div>
                        <div class="taller-chart-pad">
                            <canvas id="tgSemanaChart" height="170"></canvas>
                        </div>
                    </div>

                    <div class="table-card">
                        <div class="table-header">
                            <h3>Total por Unidad</h3>
                            <span class="panel-badge">Click para filtrar</span>
                        </div>
                        <div class="taller-chart-pad">
                            <canvas id="tgUnidadChart" height="240"></canvas>
                        </div>
                    </div>
                </div>

                <div class="taller-top-grid">
                    <div class="table-card taller-table-card">
                        <div class="table-header">
                            <h3>Descripción</h3>
                            <span class="panel-badge">Click para filtrar</span>
                        </div>
                        <div class="table-container taller-table-container">
                            <table class="data-table">
                                <thead>
                                    <tr>
                                        <th>Descripción</th>
                                        <th style="text-align:right;">Costo</th>
                                    </tr>
                                </thead>
                                <tbody id="tgDescBody">
                                    <tr><td colspan="2" style="text-align:center; padding: 18px; color: var(--text-tertiary);">Cargando…</td></tr>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <div class="table-card taller-table-card">
                        <div class="table-header">
                            <h3>Rubro</h3>
                            <span class="panel-badge">Click para filtrar</span>
                        </div>
                        <div class="table-container taller-table-container">
                            <table class="data-table">
                                <thead>
                                    <tr>
                                        <th>Rubro</th>
                                        <th style="text-align:right;">Costo</th>
                                    </tr>
                                </thead>
                                <tbody id="tgRubroBody">
                                    <tr><td colspan="2" style="text-align:center; padding: 18px; color: var(--text-tertiary);">Cargando…</td></tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <div id="tgEmpty" class="empty-state" style="display:none;">No hay datos para mostrar. Si eres admin/supervisor, importa el CSV.</div>

                <?php if ($puedeImportar): ?>
                <div class="tg-import-strip">
                    <span class="tg-import-label">Importar CSV</span>
                    <div class="tg-import-actions">
                        <input id="tgCsvFile" class="tg-import-file" type="file" accept=".csv" />
                        <label class="tg-import-check">
                            <input id="tgReplaceAll" type="checkbox" />
                            Reemplazar todo
                        </label>
                        <button class="btn-primary" type="button" onclick="tgImportTallerGastosCsv()">Importar</button>
                        <span id="tgImportMsg" class="tg-import-msg"></span>
                    </div>
                </div>
                <?php endif; ?>
            </section>
        </main>
    </div>

    <script src="assets/dashboard.js?v=2026-04-20-ui-fixes3"></script>
    <script>
    (function() {
        const bar = document.getElementById('tgActiveFilters');
        if (!bar) return;
        const observer = new MutationObserver(function() {
            const hasSinFiltros = bar.innerHTML.includes('Sin filtros') || bar.innerHTML === '--' || bar.innerHTML === '';
            bar.style.display = hasSinFiltros ? 'none' : 'flex';
        });
        observer.observe(bar, { childList: true, subtree: true, characterData: true });
    })();
    </script>
</body>
</html>
