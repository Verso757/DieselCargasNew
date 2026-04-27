<?php
// dashboard/faltantes.php - Vista dedicada para Resumen + Faltantes
require_once __DIR__ . '/includes/dashboard_init.php';
$dashboard_page_title = 'Faltantes - Control de Diesel';
$dashboard_page = 'faltantes';
$dashboard_nav_active = 'faltantes';
$dashboard_head_scripts = ['https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js'];
require_once __DIR__ . '/includes/dashboard_head.php';
require_once __DIR__ . '/includes/dashboard_shell_top.php';
require_once __DIR__ . '/includes/dashboard_sidebar.php';
require_once __DIR__ . '/includes/dashboard_main_open.php';
?>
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
                        <div class="table-container">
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
                        </div>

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

    <script src="assets/dashboard-cedis-sync.js?v=<?= htmlspecialchars((string) $dashboard_assets_ver) ?>"></script>
    <script src="assets/dashboard.js?v=<?= htmlspecialchars((string) $dashboard_assets_ver) ?>"></script>
</body>
</html>
