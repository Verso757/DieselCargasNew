<?php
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
    <title>Estado de Ruta x Día - Control de Diesel</title>
    <link rel="icon" href="../logo.png" type="image/png">
    <link rel="apple-touch-icon" href="../logo.png">
    <link rel="stylesheet" href="assets/dashboard-modern.css?v=2026-03-10-estado-diario">
    <link rel="stylesheet" href="assets/estado-diario.css?v=2026-03-10-mvp1">
</head>
<body data-page="estado-diario" data-rol="<?= htmlspecialchars($usuario_rol) ?>">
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
                <a href="estado_diario.php" class="nav-item active">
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

        <main class="main-content estado-diario-main">
            <button class="menu-toggle" onclick="toggleSidebar()">☰</button>
            <header class="page-header estado-diario-header">
                <div>
                    <h1>Estado de ruta x Día</h1>
                    <p class="page-subtitle">Calendario operativo con presupuesto, real y trazabilidad diaria, semanal y mensual.</p>
                </div>
                <div class="header-actions estado-diario-actions">
                    <button class="btn-refresh" onclick="estadoDiario.load(true)" title="Actualizar">🔄</button>
                </div>
            </header>

            <section class="estado-filtros-card">
                <div class="estado-filtros-grid">
                    <div class="filter-field">
                        <label for="edDesde">Desde</label>
                        <input type="date" id="edDesde" class="range-input">
                    </div>
                    <div class="filter-field">
                        <label for="edHasta">Hasta</label>
                        <input type="date" id="edHasta" class="range-input">
                    </div>
                    <div class="filter-field">
                        <label for="edTipoOperacion">Tipo</label>
                        <select id="edTipoOperacion" class="tipo-unidad-select">
                            <option value="rutas" selected>Rutas</option>
                            <option value="utilitarias">Utilitarias</option>
                            <option value="ambas">Ambas</option>
                        </select>
                    </div>
                    <div class="filter-field">
                        <label for="edCedis">CEDIS</label>
                        <select id="edCedis" class="tipo-unidad-select">
                            <option value="0" selected>Todos</option>
                            <option value="1">Mochis</option>
                            <option value="2">Guasave</option>
                            <option value="3">Culiacán</option>
                        </select>
                    </div>
                    <div class="filter-field">
                        <label for="edVista">Vista</label>
                        <select id="edVista" class="tipo-unidad-select">
                            <option value="consolidado" selected>Consolidado</option>
                            <option value="comparar">Comparar</option>
                        </select>
                    </div>
                    <div class="filter-field">
                        <label for="edCompararPor">Comparar por</label>
                        <select id="edCompararPor" class="tipo-unidad-select">
                            <option value="auto" selected>Automático</option>
                            <option value="ruta">Ruta</option>
                            <option value="unidad">Unidad</option>
                        </select>
                    </div>
                    <div class="filter-field">
                        <label for="edSeveridad">Sin presupuesto</label>
                        <select id="edSeveridad" class="tipo-unidad-select">
                            <option value="operativa" selected>Operativa</option>
                            <option value="estricta">Estricta</option>
                        </select>
                    </div>
                    <div class="filter-field filter-actions-inline">
                        <label>&nbsp;</label>
                        <button class="btn-secondary" type="button" id="edResetBtn">Limpiar filtros</button>
                    </div>
                </div>
                <div class="estado-selectors-grid">
                    <div class="filter-field full-width">
                        <label for="edRutasBtn">Rutas</label>
                        <div class="estado-dropdown" id="edRutasDropdown">
                            <button type="button" id="edRutasBtn" class="estado-dropdown-btn">Todas las rutas</button>
                            <div class="estado-dropdown-panel" id="edRutasPanel">
                                <div class="estado-dropdown-actions">
                                    <button type="button" data-target="rutas" data-action="all">Todas</button>
                                    <button type="button" data-target="rutas" data-action="clear">Limpiar</button>
                                </div>
                                <div id="edRutasOptions" class="estado-dropdown-options"></div>
                            </div>
                        </div>
                        <small id="edRutasHelp">Selecciona una o varias rutas.</small>
                    </div>
                    <div class="filter-field full-width">
                        <label for="edUnidadesBtn">Unidades</label>
                        <div class="estado-dropdown" id="edUnidadesDropdown">
                            <button type="button" id="edUnidadesBtn" class="estado-dropdown-btn">Todas las unidades</button>
                            <div class="estado-dropdown-panel" id="edUnidadesPanel">
                                <div class="estado-dropdown-actions">
                                    <button type="button" data-target="unidades" data-action="all">Todas</button>
                                    <button type="button" data-target="unidades" data-action="clear">Limpiar</button>
                                </div>
                                <div id="edUnidadesOptions" class="estado-dropdown-options"></div>
                            </div>
                        </div>
                        <small id="edUnidadesHelp">Solo se muestran unidades activas dentro de las rutas filtradas.</small>
                    </div>
                </div>
            </section>

            <section class="estado-kpis-grid" id="estadoKpisGrid">
                <article class="estado-kpi-card"><span class="estado-kpi-label">Litros presupuestados</span><strong id="edKpiPresupuesto">--</strong><small id="edKpiPresupuestoMeta">--</small></article>
                <article class="estado-kpi-card"><span class="estado-kpi-label">Litros reales</span><strong id="edKpiReal">--</strong><small id="edKpiPrecioPromedio">--</small></article>
                <article class="estado-kpi-card"><span class="estado-kpi-label">Diferencia</span><strong id="edKpiDelta">--</strong><small id="edKpiDiasExceso">--</small></article>
                <article class="estado-kpi-card"><span class="estado-kpi-label">Costo real</span><strong id="edKpiCosto">--</strong><small id="edKpiPromedio">--</small></article>
                <article class="estado-kpi-card estado-kpi-highlight"><span class="estado-kpi-label">Meta diaria restante</span><strong id="edKpiMetaRestante">--</strong><small id="edKpiRestanteMeta">--</small></article>
            </section>

            <section class="estado-context-card">
                <div id="estadoContexto" class="estado-context-wrap">Cargando contexto...</div>
            </section>

            <section class="estado-compare-card" id="estadoCompareSection" style="display:none;">
                <div class="estado-compare-header">
                    <div>
                        <h2>Comparativo lado a lado</h2>
                        <p id="estadoCompareSubtitle">Resumen por grupo dentro del rango seleccionado.</p>
                    </div>
                </div>
                <div id="estadoCompareCards" class="estado-compare-cards"></div>
                <div class="estado-compare-table-wrap">
                    <table class="estado-compare-table">
                        <thead id="estadoCompareHead"></thead>
                        <tbody id="estadoCompareBody"></tbody>
                    </table>
                </div>
            </section>

            <section class="estado-legend-card">
                <div class="legend-item"><span class="legend-swatch ok"></span>En meta / ahorro</div>
                <div class="legend-item"><span class="legend-swatch warn"></span>Exceso</div>
                <div class="legend-item"><span class="legend-swatch danger"></span>Exceso alto</div>
                <div class="legend-item"><span class="legend-swatch info"></span>Utilitaria sin presupuesto</div>
                <div class="legend-item"><span class="legend-swatch anomaly"></span>Ruta sin presupuesto</div>
                <div class="legend-item"><span class="legend-swatch empty"></span>Sin movimiento</div>
            </section>

            <section id="estadoCalendario" class="estado-calendario-wrap">
                <div class="estado-loading">Cargando calendario...</div>
            </section>
        </main>
    </div>

    <div class="modal-overlay" id="estadoDetalleModal" style="display:none;">
        <div class="modal-content-form estado-detalle-modal">
            <button class="modal-close" type="button" id="estadoDetalleClose">✕</button>
            <div class="modal-header">
                <h2 id="estadoDetalleTitulo">Detalle del día</h2>
                <div id="estadoDetalleSubtitulo" class="modal-subtitle"></div>
            </div>
            <div class="modal-body-form estado-detalle-body" id="estadoDetalleBody"></div>
            <div class="modal-actions-form estado-detalle-actions">
                <button class="btn-secondary" type="button" id="estadoDetalleCerrarBtn">Cerrar</button>
            </div>
        </div>
    </div>

    <script src="assets/estado-diario.js?v=2026-03-10-mvp1"></script>
</body>
</html>
