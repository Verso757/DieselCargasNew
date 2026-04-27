<?php
// dashboard/index.php - Dashboard principal con KPIs
session_start();

// Headers no-cache
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Cache-Control: post-check=0, pre-check=0', false);
header('Pragma: no-cache');
header('Expires: 0');

// Verificar autenticación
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
    <title>Dashboard - Control de Diesel</title>
    <link rel="icon" href="../logo.png" type="image/png">
    <link rel="apple-touch-icon" href="../logo.png">
    <link rel="stylesheet" href="assets/dashboard-modern.css?v=2026-01-28-ui3">
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
</head>
<body data-page="dashboard" data-rol="<?= htmlspecialchars($usuario_rol) ?>">
    <div class="dashboard-layout">
        <!-- Sidebar -->
        <aside class="sidebar">
            <div class="logo-section">
                <img src="../logo.png" alt="Logo" class="logo-img">
                <h2>Control de Diesel</h2>
            </div>
            
            <nav class="nav-menu">
                <a href="index.php" class="nav-item active">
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

        <!-- Main Content -->
        <main class="main-content">
            <button class="menu-toggle" onclick="toggleSidebar()">☰</button>
            <header class="page-header">
                <h1>Dashboard</h1>
                <div class="header-actions">
                    <!-- Filtros Rápidos -->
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
                    
                    <button class="btn-refresh" onclick="cargarDatos()" title="Actualizar">🔄</button>
                    
                    <!-- Filtros Personalizados -->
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

            <!-- Alertas -->
            <div id="alertasBanner" class="alertas-banner hidden">
                <span class="alert-icon">⚠️</span>
                <span id="alertasTexto"></span>
            </div>

            <!-- Dashboard Grid - Layout optimizado -->
            <section class="dashboard-compact">
                
                <!-- FILA 1: KPIs principales (lo más importante arriba) -->
                <div class="kpis-row">
                    <div class="kpi-card">
                        <div class="kpi-content">
                            <div class="kpi-label">Total Litros</div>
                            <div class="kpi-value" id="kpiTotalLitros"><div class="skeleton"></div></div>
                            <canvas id="sparklineLitros" width="80" height="20" class="kpi-sparkline"></canvas>
                            <div class="kpi-change neutral" id="kpiLitrosTendencia">--</div>
                        </div>
                    </div>
                    <div class="kpi-card">
                        <div class="kpi-content">
                            <div class="kpi-label">Costo Total</div>
                            <div class="kpi-value" id="kpiCostoTotal"><div class="skeleton"></div></div>
                            <canvas id="sparklineCosto" width="80" height="20" class="kpi-sparkline"></canvas>
                            <div class="kpi-change neutral" id="kpiCostoTendencia">--</div>
                        </div>
                    </div>
                    <div class="kpi-card">
                        <div class="kpi-content">
                            <div class="kpi-label">Rendimiento</div>
                            <div class="kpi-value" id="kpiRendimiento"><div class="skeleton"></div></div>
                            <canvas id="sparklineRendimiento" width="80" height="20" class="kpi-sparkline"></canvas>
                            <div class="kpi-change neutral" id="kpiRendimientoTendencia">--</div>
                        </div>
                    </div>
                    <div class="kpi-card">
                        <div class="kpi-content">
                            <div class="kpi-label">Total Cargas</div>
                            <div class="kpi-value" id="kpiTotalCargas"><div class="skeleton"></div></div>
                            <canvas id="sparklineCargas" width="80" height="20" class="kpi-sparkline"></canvas>
                            <div class="kpi-change neutral" id="kpiCargasTendencia">--</div>
                        </div>
                    </div>
                    <div class="kpi-card">
                        <div class="kpi-content">
                            <div class="kpi-label">Cobertura</div>
                            <div class="kpi-value" id="kpiUnidadesCobertura"><div class="skeleton"></div></div>
                            <div class="kpi-change neutral" id="kpiUnidadesDetalle">--</div>
                        </div>
                    </div>
                </div>

                <!-- FILA 2: Comparativa semanal por unidad -->
                <div class="details-row">
                    <div class="compact-card" style="grid-column: 1 / -1;">
                        <div class="panel-header" style="gap: 10px; flex-wrap: wrap;">
                            <span>Consumo: Semana actual vs semana pasada</span>
                            <div style="display:flex; gap:10px; align-items:center; flex-wrap:wrap; justify-content:flex-end;">
                                <select id="consumoModo" class="tipo-unidad-select" style="height: 32px;">
                                    <option value="diferencia" selected>Diferencia</option>
                                    <option value="tabla">Tabla</option>
                                    <option value="comparativa">Comparativa</option>
                                </select>
                                <input id="consumoRutaFiltro" class="range-input" type="text" placeholder="Filtrar ruta (ej. 101)" style="height: 32px; width: 170px;" />
                                <select id="consumoMaxRutas" class="tipo-unidad-select" style="height: 32px;">
                                    <option value="0">Todas</option>
                                    <option value="15">15</option>
                                    <option value="25" selected>25</option>
                                    <option value="40">40</option>
                                </select>
                                <select id="consumoMetric" class="tipo-unidad-select" style="height: 32px;">
                                    <option value="litros" selected>Litros</option>
                                    <option value="costo">Ingreso</option>
                                </select>
                                <select id="consumoVista" class="tipo-unidad-select" style="height: 32px;">
                                    <option value="total" selected>Total</option>
                                    <option value="promedio">Promedio diario</option>
                                </select>
                                <select id="consumoComparativaPrev" class="tipo-unidad-select" style="height: 32px;">
                                    <option value="hasta_hoy" selected>Semana pasada hasta hoy</option>
                                    <option value="semana_completa">Semana pasada completa</option>
                                </select>
                                <label style="display:flex; gap:6px; align-items:center; font-size: 12px; color: var(--text-secondary);">
                                    <input id="consumoIncludeCon" type="checkbox" checked>
                                    Con consumo
                                </label>
                                <label style="display:flex; gap:6px; align-items:center; font-size: 12px; color: var(--text-secondary);">
                                    <input id="consumoIncludeSin" type="checkbox" checked>
                                    Sin consumo
                                </label>
                                <span class="panel-badge" id="consumoRangoLabel">--</span>
                            </div>
                        </div>
                        <div style="padding: 12px 20px 18px;">
                            <div id="consumoChartWrap" style="max-height: 520px; overflow:auto;">
                                <canvas id="consumoComparativaChart" height="240"></canvas>
                            </div>
                            <div id="consumoTableWrap" style="display:none; max-height: 520px; overflow:auto;">
                                <table class="data-table">
                                    <thead>
                                        <tr>
                                            <th>Ruta</th>
                                            <th>Actual</th>
                                            <th>Semana pasada</th>
                                            <th>Diferencia</th>
                                            <th>%</th>
                                        </tr>
                                    </thead>
                                    <tbody id="consumoComparativaTable">
                                        <tr>
                                            <td colspan="5" class="loading-cell">
                                                <div class="spinner"></div>
                                                <span>Cargando...</span>
                                            </td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                            <div id="consumoChartEmpty" style="display:none; color: var(--text-secondary); padding: 10px 0;">No hay datos suficientes para el periodo.</div>
                        </div>
                    </div>
                </div>

            </section>

        </main>
    </div>

    <script src="assets/dashboard.js?v=2026-01-30-dia-anterior"></script>
</body>
</html>
