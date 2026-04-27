<?php
// dashboard/faltantes.php - Vista dedicada para Resumen + Faltantes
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
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#111827">
    <title>Faltantes - Control de Diesel</title>
    <link rel="icon" href="../logo.png" type="image/png">
    <link rel="apple-touch-icon" href="../logo.png">
    <link rel="stylesheet" href="assets/dashboard-modern.css?v=2026-01-29-faltantes">
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
</head>
<body data-page="faltantes" data-rol="<?= htmlspecialchars($usuario_rol) ?>">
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
                <a href="faltantes.php" class="nav-item active">
                    <span class="icon">🧯</span>
                    <span>Faltantes</span>
                </a>
                <a href="correcciones_km.php" class="nav-item">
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
                    <h1>Faltantes</h1>
                    <p class="page-subtitle">Unidades sin carga (con filtros de fecha)</p>
                </div>
                <div class="header-actions">
                    <div class="quick-filters">
                        <button class="quick-filter-btn" onclick="aplicarFiltroRapido('hoy')" data-period="hoy">Hoy</button>
                        <button class="quick-filter-btn" onclick="aplicarFiltroRapido('dia-anterior')" data-period="dia-anterior">Día anterior</button>
                        <button class="quick-filter-btn active" onclick="aplicarFiltroRapido('esta-semana')" data-period="esta-semana">Esta Semana</button>
                        <button class="quick-filter-btn" onclick="aplicarFiltroRapido('este-mes')" data-period="este-mes">Este Mes</button>
                        <button class="quick-filter-btn" onclick="mostrarFiltrosPersonalizados()">Personalizar</button>
                    </div>

                    <div class="tipo-unidad-filter">
                        <label for="tipoUnidadFilter">Tipo:</label>
                        <select id="tipoUnidadFilter" class="tipo-unidad-select">
                            <option value="venta" selected>Venta</option>
                            <option value="utilitaria">Utilitaria</option>
                            <option value="todas">Todas</option>
                        </select>
                    </div>

                    <div class="tipo-unidad-filter">
                        <label for="cedisFilter">CEDIS:</label>
                        <select id="cedisFilter" class="tipo-unidad-select">
                            <option value="0" selected>Todos</option>
                            <option value="1">Mochis</option>
                            <option value="2">Guasave</option>
                            <option value="3">Culiacán</option>
                        </select>
                    </div>

                    <button class="btn-refresh" onclick="cargarFaltantesPage()" title="Actualizar">🔄</button>

                    <div class="custom-filters hidden" id="customFilters">
                        <div class="filter-type-selector">
                            <button class="filter-type-btn" onclick="cambiarTipoFiltro('mes')" id="btnMes">Por Mes</button>
                            <button class="filter-type-btn active" onclick="cambiarTipoFiltro('rango')" id="btnRango">Por Rango</button>
                        </div>
                        <div class="range-control hidden" id="filtroMes">
                            <input id="monthPicker" class="range-input" type="month">
                        </div>
                        <div class="range-control" id="filtroRango">
                            <input id="fechaDesde" class="range-input" type="date" placeholder="Desde">
                            <span style="color: var(--text-tertiary);">→</span>
                            <input id="fechaHasta" class="range-input" type="date" placeholder="Hasta">
                        </div>
                        <button class="btn-secondary" onclick="limpiarRango()">Limpiar</button>
                    </div>
                </div>
            </header>

            <section class="dashboard-compact">
                <div class="kpis-row" style="grid-template-columns: repeat(4, 1fr);">
                    <div class="kpi-card">
                        <div class="kpi-content">
                            <div class="kpi-label" id="resumenCargasLabel">Cargas</div>
                            <div class="kpi-value" id="resumenCargasHoy"><div class="skeleton"></div></div>
                            <div class="kpi-change neutral" id="faltantesFiltroLabel">--</div>
                        </div>
                    </div>
                    <div class="kpi-card">
                        <div class="kpi-content">
                            <div class="kpi-label">Cobertura</div>
                            <div class="kpi-value" id="resumenCobertura"><div class="skeleton"></div></div>
                            <div class="kpi-change neutral">Unidades con carga / total</div>
                        </div>
                    </div>
                    <div class="kpi-card">
                        <div class="kpi-content">
                            <div class="kpi-label">Costo/L Promedio</div>
                            <div class="kpi-value" id="resumenCostoPromedio"><div class="skeleton"></div></div>
                            <div class="kpi-change neutral">Promedio del periodo</div>
                        </div>
                    </div>
                    <div class="kpi-card">
                        <div class="kpi-content">
                            <div class="kpi-label">Rend. Bajo</div>
                            <div class="kpi-value" id="resumenRendimientoBajo"><div class="skeleton"></div></div>
                            <div class="kpi-change neutral">&lt; 3 km/L</div>
                        </div>
                    </div>
                </div>

                <div class="compact-card" style="margin-top: 16px;">
                    <div class="panel-header">
                        <span>Unidades sin Carga</span>
                        <span class="panel-badge" id="faltantesRange">--</span>
                    </div>
                    <div style="padding: 12px 20px 20px;">
                        <div id="faltantesSummary" class="modal-summary"></div>
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th>Fecha</th>
                                    <th>Ruta</th>
                                    <th>Unidad</th>
                                    <th>Vendedor</th>
                                    <th>Combustible</th>
                                    <th>Acción</th>
                                </tr>
                            </thead>
                            <tbody id="faltantesPageTable">
                                <tr>
                                    <td colspan="6" class="loading-cell">
                                        <div class="spinner"></div>
                                        <span>Cargando...</span>
                                    </td>
                                </tr>
                            </tbody>
                        </table>

                        <div id="faltantesCaptura" style="display:none; margin-top: 16px;"></div>
                        <div class="modal-actions-form" style="margin-top: 12px;">
                            <button class="btn-primary" onclick="descargarFaltantesCSV()">Descargar CSV</button>
                            <button class="btn-secondary" onclick="cargarFaltantesPage()">Actualizar</button>
                        </div>
                    </div>
                </div>
            </section>
        </main>
    </div>

    <script src="assets/dashboard.js?v=2026-01-30-dia-anterior"></script>
</body>
</html>
