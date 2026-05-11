<?php
// dashboard/index.php — Dashboard principal "Estado de mando"
// Rediseñado con la identidad visual unificada (tema rojo).
require_once __DIR__ . '/includes/dashboard_init.php';
$dashboard_page_title = 'Dashboard · Control de Diesel';
$dashboard_page = 'dashboard';
$dashboard_nav_active = 'dashboard';
$dashboard_head_scripts = ['https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js'];
$dashboard_extra_styles = ['assets/dashboard-home.css?v=2026-04-25-unified-red'];
require_once __DIR__ . '/includes/dashboard_head.php';
require_once __DIR__ . '/includes/dashboard_shell_top.php';
require_once __DIR__ . '/includes/dashboard_main_open.php';
?>
<!-- Header de página -->
<header class="page-header dashboard-header">
    <div>
        <h1>Dashboard</h1>
        <p class="page-subtitle">Estado de mando · Vista general de la flota</p>
    </div>
    <div class="header-actions">
        <div class="quick-filters">
            <button class="quick-filter-btn" onclick="aplicarFiltroRapido('hoy')" data-period="hoy">Hoy</button>
            <button class="quick-filter-btn" onclick="aplicarFiltroRapido('dia-anterior')" data-period="dia-anterior">Día ant.</button>
            <button class="quick-filter-btn active" onclick="aplicarFiltroRapido('esta-semana')" data-period="esta-semana">Semana</button>
            <button class="quick-filter-btn" onclick="aplicarFiltroRapido('este-mes')" data-period="este-mes">Mes</button>
            <button class="quick-filter-btn" onclick="mostrarFiltrosPersonalizados()">⋯</button>
        </div>

        <div class="tipo-unidad-filter">
            <label for="tipoUnidadFilter">Tipo</label>
            <select id="tipoUnidadFilter" class="tipo-unidad-select">
                <option value="venta" selected>Venta</option>
                <option value="utilitaria">Utilitaria</option>
                <option value="todas">Todas</option>
            </select>
        </div>

        <div class="tipo-unidad-filter">
            <label for="cedisFilter">CEDIS</label>
            <select id="cedisFilter" class="tipo-unidad-select">
                <option value="0" selected>Todos</option>
                <option value="1">Mochis</option>
                <option value="2">Guasave</option>
                <option value="3">Culiacán</option>
            </select>
        </div>

        <button class="btn-secondary btn-refresh" onclick="cargarDatos()" title="Actualizar">
            <span aria-hidden="true">🔄</span>
        </button>

        <!-- Filtros personalizados -->
        <div class="custom-filters hidden" id="customFilters">
            <div class="filter-type-selector">
                <button class="filter-type-btn" onclick="cambiarTipoFiltro('mes')" id="btnMes">Mes</button>
                <button class="filter-type-btn active" onclick="cambiarTipoFiltro('rango')" id="btnRango">Rango</button>
            </div>
            <div class="range-control hidden" id="filtroMes">
                <input id="monthPicker" class="range-input" type="month">
            </div>
            <div class="range-control" id="filtroRango">
                <input id="fechaDesde" class="range-input" type="date">
                <span style="color: var(--text-tertiary);">→</span>
                <input id="fechaHasta" class="range-input" type="date">
            </div>
            <button class="btn-secondary" onclick="limpiarRango()">Limpiar</button>
        </div>
    </div>
</header>

<!-- ======================================================
     SECCIÓN 1 — HERO KPIs (5 indicadores principales)
====================================================== -->
<section class="dh-kpis-row">
    <div class="dh-kpi-card">
        <div class="dh-kpi-label">Total Litros</div>
        <div class="dh-kpi-value" id="kpiTotalLitros"><div class="skeleton"></div></div>
        <canvas id="sparklineLitros" class="dh-kpi-sparkline" width="120" height="28"></canvas>
        <div class="dh-kpi-change neutral" id="kpiLitrosTendencia">--</div>
    </div>
    <div class="dh-kpi-card">
        <div class="dh-kpi-label">Costo Total</div>
        <div class="dh-kpi-value" id="kpiCostoTotal"><div class="skeleton"></div></div>
        <canvas id="sparklineCosto" class="dh-kpi-sparkline" width="120" height="28"></canvas>
        <div class="dh-kpi-change neutral" id="kpiCostoTendencia">--</div>
    </div>
    <div class="dh-kpi-card">
        <div class="dh-kpi-label">Rendimiento</div>
        <div class="dh-kpi-value" id="kpiRendimiento"><div class="skeleton"></div></div>
        <canvas id="sparklineRendimiento" class="dh-kpi-sparkline" width="120" height="28"></canvas>
        <div class="dh-kpi-change neutral" id="kpiRendimientoTendencia">--</div>
    </div>
    <div class="dh-kpi-card">
        <div class="dh-kpi-label">Total Cargas</div>
        <div class="dh-kpi-value" id="kpiTotalCargas"><div class="skeleton"></div></div>
        <canvas id="sparklineCargas" class="dh-kpi-sparkline" width="120" height="28"></canvas>
        <div class="dh-kpi-change neutral" id="kpiCargasTendencia">--</div>
    </div>
    <div class="dh-kpi-card">
        <div class="dh-kpi-label">Cobertura</div>
        <div class="dh-kpi-value" id="kpiUnidadesCobertura"><div class="skeleton"></div></div>
        <div class="dh-kpi-coverage-meta" id="kpiUnidadesDetalle">--</div>
    </div>
</section>

<!-- Banner de alertas (oculto por defecto, queda por compatibilidad) -->
<div id="alertasBanner" class="alertas-banner hidden" style="display:none;"></div>
<span id="alertasTexto" class="hidden"></span>

<!-- ======================================================
     SECCIÓN 2 — REQUIERE ATENCIÓN
====================================================== -->
<section class="dh-attention">
    <div class="dh-attention-header">
        <h2 class="dh-section-title">Requiere atención</h2>
        <span class="dh-section-sub" id="dhAtencionMeta">Hoy</span>
    </div>
    <div class="dh-attention-grid" id="dhAtencionGrid">
        <a href="estado_diario.php" class="dh-attention-card dh-attention-card--warn" id="cardSinCarga">
            <div class="dh-attention-icon">🚨</div>
            <div class="dh-attention-body">
                <div class="dh-attention-count" id="dhSinCargaCount">--</div>
                <div class="dh-attention-label">Unidades sin carga hoy</div>
                <div class="dh-attention-sub" id="dhSinCargaSub">Cargando…</div>
            </div>
            <div class="dh-attention-arrow" aria-hidden="true">→</div>
        </a>
        <a href="estado_diario.php" class="dh-attention-card dh-attention-card--danger" id="cardExceso">
            <div class="dh-attention-icon">⚠️</div>
            <div class="dh-attention-body">
                <div class="dh-attention-count" id="dhExcesoCount">--</div>
                <div class="dh-attention-label">Rutas con exceso > 20%</div>
                <div class="dh-attention-sub" id="dhExcesoSub">Últimos 7 días</div>
            </div>
            <div class="dh-attention-arrow" aria-hidden="true">→</div>
        </a>
    </div>
</section>

<!-- ======================================================
     SECCIÓN 3 — TENDENCIA DIARIA
====================================================== -->
<section class="table-card">
    <div class="table-header">
        <h3>Tendencia de consumo diario</h3>
        <span class="panel-badge" id="dhTendenciaRango">--</span>
    </div>
    <div class="dh-chart-wrap">
        <canvas id="chartTendenciaDiaria"></canvas>
    </div>
</section>

<!-- ======================================================
     SECCIÓN 4 — VS PRESUPUESTO (con rango propio)
====================================================== -->
<section class="table-card">
    <div class="table-header dh-section-with-controls">
        <h3>Cumplimiento vs Presupuesto</h3>
        <div class="dh-section-controls">
            <span class="tg-filter-label">Desde</span>
            <input type="date" id="vpDesde" class="dh-mini-date">
            <span class="tg-filter-label">Hasta</span>
            <input type="date" id="vpHasta" class="dh-mini-date">
            <button class="btn-secondary dh-mini-btn" onclick="cargarVsPresupuesto()">Aplicar</button>
            <span class="panel-badge" id="vpResumen">--</span>
        </div>
    </div>
    <div class="table-container dh-vp-wrap">
        <table class="data-table">
            <thead>
                <tr>
                    <th style="width:50px;">#</th>
                    <th>Ruta</th>
                    <th class="num">Presupuesto (L)</th>
                    <th class="num">Real (L)</th>
                    <th class="num">Diferencia</th>
                    <th class="num">Cumpl. %</th>
                    <th>Estado</th>
                </tr>
            </thead>
            <tbody id="vpTableBody">
                <tr><td colspan="7" style="text-align:center; padding:24px;"><div class="spinner"></div></td></tr>
            </tbody>
        </table>
    </div>
</section>

<!-- ======================================================
     SECCIÓN 5 — TOPS / RANKINGS (con rango propio)
====================================================== -->
<section class="dh-tops-section">
    <div class="dh-tops-header">
        <h2 class="dh-section-title">Tops del período</h2>
        <div class="dh-section-controls">
            <span class="tg-filter-label">Desde</span>
            <input type="date" id="topDesde" class="dh-mini-date">
            <span class="tg-filter-label">Hasta</span>
            <input type="date" id="topHasta" class="dh-mini-date">
            <button class="btn-secondary dh-mini-btn" onclick="cargarTops()">Aplicar</button>
        </div>
    </div>

    <div class="dh-tops-grid">
        <div class="table-card">
            <div class="table-header">
                <h3 class="dh-top-title dh-top-title--good">🥇 Top 5 mejor rendimiento</h3>
            </div>
            <div class="table-container">
                <table class="data-table">
                    <thead>
                        <tr><th>#</th><th>Unidad</th><th>Ruta</th><th class="num">km/L</th></tr>
                    </thead>
                    <tbody id="topRendimientosBody">
                        <tr><td colspan="4" style="text-align:center; padding:18px;"><div class="spinner"></div></td></tr>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="table-card">
            <div class="table-header">
                <h3 class="dh-top-title">⛽ Top 5 unidades por consumo</h3>
            </div>
            <div class="table-container">
                <table class="data-table">
                    <thead>
                        <tr><th>#</th><th>Unidad</th><th>Ruta</th><th class="num">Litros</th></tr>
                    </thead>
                    <tbody id="topUnidadesBody">
                        <tr><td colspan="4" style="text-align:center; padding:18px;"><div class="spinner"></div></td></tr>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="table-card">
            <div class="table-header">
                <h3 class="dh-top-title">⛽ Top 5 gasolineras</h3>
            </div>
            <div class="table-container">
                <table class="data-table">
                    <thead>
                        <tr><th>#</th><th>Gasolinera</th><th class="num">Cargas</th><th class="num">Litros</th></tr>
                    </thead>
                    <tbody id="topGasolinerasBody">
                        <tr><td colspan="4" style="text-align:center; padding:18px;"><div class="spinner"></div></td></tr>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="table-card">
            <div class="table-header">
                <h3 class="dh-top-title dh-top-title--bad">🚩 Top 5 rutas con exceso</h3>
            </div>
            <div class="table-container">
                <table class="data-table">
                    <thead>
                        <tr><th>#</th><th>Ruta</th><th class="num">Diferencia</th><th class="num">Cumpl. %</th></tr>
                    </thead>
                    <tbody id="topExcesoRutasBody">
                        <tr><td colspan="4" style="text-align:center; padding:18px;"><div class="spinner"></div></td></tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</section>

<!-- ======================================================
     SECCIÓN 6 — COMPARATIVA SEMANAL POR UNIDAD (mantener)
====================================================== -->
<section class="table-card">
    <div class="table-header" style="gap: 10px; flex-wrap: wrap;">
        <h3>Consumo: Semana actual vs semana pasada</h3>
        <div class="dh-consumo-controls">
            <select id="consumoModo" class="tipo-unidad-select" style="height: 32px;">
                <option value="diferencia" selected>Diferencia</option>
                <option value="tabla">Tabla</option>
                <option value="comparativa">Comparativa</option>
            </select>
            <input id="consumoRutaFiltro" class="range-input" type="text" placeholder="Filtrar ruta (ej. 101)" style="height: 32px; width: 160px;">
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
                <option value="hasta_hoy" selected>Sem. pasada hasta hoy</option>
                <option value="semana_completa">Sem. pasada completa</option>
            </select>
            <label class="dh-checkbox-label">
                <input id="consumoIncludeCon" type="checkbox" checked> Con consumo
            </label>
            <label class="dh-checkbox-label">
                <input id="consumoIncludeSin" type="checkbox" checked> Sin consumo
            </label>
            <span class="panel-badge" id="consumoRangoLabel">--</span>
        </div>
    </div>
    <div class="dh-consumo-body">
        <div id="consumoChartWrap" style="max-height: 520px; overflow:auto;">
            <canvas id="consumoComparativaChart" height="240"></canvas>
        </div>
        <div id="consumoTableWrap" style="display:none; max-height: 520px; overflow:auto;">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Ruta</th>
                        <th class="num">Actual</th>
                        <th class="num">Sem. pasada</th>
                        <th class="num">Diferencia</th>
                        <th class="num">%</th>
                    </tr>
                </thead>
                <tbody id="consumoComparativaTable">
                    <tr><td colspan="5" style="text-align:center; padding:24px;"><div class="spinner"></div></td></tr>
                </tbody>
            </table>
        </div>
        <div id="consumoChartEmpty" style="display:none; color: var(--text-tertiary); padding: 16px 0; text-align:center;">No hay datos suficientes para el periodo.</div>
    </div>
</section>

<?php require_once __DIR__ . '/includes/dashboard_shell_bottom.php'; ?>
    <script src="assets/dashboard-cedis-sync.js?v=<?= htmlspecialchars((string) $dashboard_assets_ver) ?>"></script>
    <script src="assets/dashboard.js?v=<?= htmlspecialchars((string) $dashboard_assets_ver) ?>"></script>
    <script>
    /* ================================================================
       DASHBOARD HOME — Lógica adicional para nuevas secciones
       (no modifica dashboard.js existente; lo complementa)
    ================================================================ */
    (function () {
        const fmtNum = v => {
            if (v === null || v === undefined || isNaN(v)) return '--';
            return Number(v).toLocaleString('es-MX', { maximumFractionDigits: 2 });
        };
        const getCssVar = (name, fallback = '') => {
            try {
                const val = getComputedStyle(document.documentElement).getPropertyValue(name).trim();
                return val || fallback;
            } catch (e) {
                return fallback;
            }
        };
        const fmtMoney = v => {
            if (v === null || v === undefined || isNaN(v)) return '--';
            return '$' + Number(v).toLocaleString('es-MX', { maximumFractionDigits: 0 });
        };
        const fmtDate = d => {
            if (!d) return '';
            const dt = new Date(d + 'T00:00:00');
            return dt.toLocaleDateString('es-MX', { day: '2-digit', month: 'short' });
        };
        const todayISO = () => new Date().toISOString().slice(0, 10);
        const daysAgoISO = n => {
            const d = new Date();
            d.setDate(d.getDate() - n);
            return d.toISOString().slice(0, 10);
        };

        // ---------- Init de los selectores de fecha por sección ----------
        const init = () => {
            const lastWeek = daysAgoISO(6);
            const today = todayISO();
            const setIfEmpty = (id, val) => {
                const el = document.getElementById(id);
                if (el && !el.value) el.value = val;
            };
            setIfEmpty('vpDesde', lastWeek);
            setIfEmpty('vpHasta', today);
            setIfEmpty('topDesde', daysAgoISO(29));
            setIfEmpty('topHasta', today);
        };

        // ---------- Sección "Atención" ----------
        async function cargarAtencion() {
            const tipo = document.getElementById('tipoUnidadFilter')?.value || 'venta';
            const cedis = document.getElementById('cedisFilter')?.value || '0';
            const today = todayISO();

            // Unidades sin carga hoy
            try {
                const r = await fetch(`api/get_unidades_sin_carga.php?desde=${today}&hasta=${today}&tipo_unidad=${tipo}&cedis=${cedis}`);
                if (r.ok) {
                    const d = await r.json();
                    const arr = d.unidades || d.data || [];
                    const count = Array.isArray(arr) ? arr.length : (d.total || 0);
                    document.getElementById('dhSinCargaCount').textContent = count;
                    document.getElementById('dhSinCargaSub').textContent =
                        count === 0 ? '✅ Toda la flota cargada' : `Click para revisar`;
                    const card = document.getElementById('cardSinCarga');
                    card.classList.toggle('dh-attention-card--ok', count === 0);
                }
            } catch (e) {
                document.getElementById('dhSinCargaCount').textContent = '?';
            }

            // Rutas con exceso > 20% últimos 7 días
            try {
                const desde = daysAgoISO(6);
                const r = await fetch(`api/get_rutas_exceso_ingreso.php?desde=${desde}&hasta=${today}&cedis=${cedis}`);
                if (r.ok) {
                    const d = await r.json();
                    const rutas = d.rutas || d.data || [];
                    const conExceso = (Array.isArray(rutas) ? rutas : [])
                        .filter(r => parseFloat(r.exceso_pct || r.cumplimiento_pct || 0) > 20).length;
                    document.getElementById('dhExcesoCount').textContent = conExceso;
                    document.getElementById('dhExcesoSub').textContent =
                        conExceso === 0 ? '✅ Sin excesos relevantes' : 'Últimos 7 días';
                    const card = document.getElementById('cardExceso');
                    card.classList.toggle('dh-attention-card--ok', conExceso === 0);
                }
            } catch (e) {
                document.getElementById('dhExcesoCount').textContent = '?';
            }
        }

        // ---------- Sección "Tendencia diaria" ----------
        let chartTend = null;
        function pintarTendencia(graficas) {
            const canvas = document.getElementById('chartTendenciaDiaria');
            if (!canvas || !Array.isArray(graficas) || graficas.length === 0) return;
            const labels = graficas.map(g => fmtDate(g.fecha));
            const data = graficas.map(g => parseFloat(g.litros) || 0);
            const accentColor = getCssVar('--accent', '#2563eb');

            const badge = document.getElementById('dhTendenciaRango');
            if (badge && graficas.length > 0) {
                badge.textContent = `${fmtDate(graficas[0].fecha)} → ${fmtDate(graficas[graficas.length - 1].fecha)}`;
            }

            if (chartTend) chartTend.destroy();
            chartTend = new Chart(canvas, {
                type: 'line',
                data: {
                    labels,
                    datasets: [{
                        label: 'Litros',
                        data,
                        borderColor: accentColor,
                        backgroundColor: accentColor + '14', // ~8% opacity
                        borderWidth: 2,
                        tension: 0.3,
                        fill: true,
                        pointRadius: 3,
                        pointBackgroundColor: accentColor
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: { display: false },
                        tooltip: { callbacks: { label: ctx => fmtNum(ctx.raw) + ' L' } }
                    },
                    scales: {
                        y: { ticks: { callback: v => fmtNum(v) + ' L', font: { size: 10 } }, grid: { color: '#f0f0f0' } },
                        x: { ticks: { font: { size: 10 }, maxRotation: 45 }, grid: { display: false } }
                    }
                }
            });
        }

        // Hook al cargarDatos del dashboard.js: cuando termine de pintar KPIs, pintamos tendencia
        const origAplicarFiltro = window.aplicarFiltroRapido;
        const interceptar = () => {
            // Esperamos a que el JS principal traiga la respuesta de get_kpis y la guarde en window.__kpisData (si lo expone)
            // Si no, pollings por las graficas que pintamos en el canvas legacy
            const tryFetchKpis = async () => {
                const tipo = document.getElementById('tipoUnidadFilter')?.value || 'venta';
                const cedis = document.getElementById('cedisFilter')?.value || '0';
                const desde = document.getElementById('fechaDesde')?.value || daysAgoISO(6);
                const hasta = document.getElementById('fechaHasta')?.value || todayISO();
                try {
                    const r = await fetch(`api/get_kpis.php?desde=${desde}&hasta=${hasta}&tipo_unidad=${tipo}&cedis=${cedis}`);
                    if (r.ok) {
                        const d = await r.json();
                        if (d.success && Array.isArray(d.graficas)) pintarTendencia(d.graficas);
                    }
                } catch (e) {}
            };
            tryFetchKpis();
        };

        // ---------- Sección "vs Presupuesto" ----------
        async function cargarVsPresupuesto() {
            const desde = document.getElementById('vpDesde').value;
            const hasta = document.getElementById('vpHasta').value;
            const cedis = document.getElementById('cedisFilter')?.value || '0';
            const tbody = document.getElementById('vpTableBody');
            const resumen = document.getElementById('vpResumen');

            tbody.innerHTML = '<tr><td colspan="7" style="text-align:center; padding:18px;"><div class="spinner"></div></td></tr>';

            try {
                const url = `api/get_estado_diario.php?desde=${desde}&hasta=${hasta}&cedis=${cedis}&tipo_operacion=rutas`;
                const d = await fetch(url).then(r => r.json());
                if (!d.success) throw new Error(d.message || 'Error');

                const rowsData = [];
                (d.days || []).forEach(day => {
                    (day.rutas_detalle || []).forEach(ruta => {
                        rowsData.push({
                            ruta: ruta.ruta,
                            presupuesto: ruta.presupuesto_litros,
                            real: ruta.litros_real,
                            diff: ruta.diferencia_litros,
                            disponible: ruta.presupuesto_disponible,
                        });
                    });
                });

                const byRuta = {};
                rowsData.forEach(f => {
                    if (!f.disponible) return;
                    if (!byRuta[f.ruta]) byRuta[f.ruta] = { ruta: f.ruta, presupuesto: 0, real: 0 };
                    byRuta[f.ruta].presupuesto += parseFloat(f.presupuesto) || 0;
                    byRuta[f.ruta].real += parseFloat(f.real) || 0;
                });

                const rows = Object.values(byRuta).map(r => {
                    const diff = r.real - r.presupuesto;
                    const pct = r.presupuesto > 0 ? (r.real / r.presupuesto) * 100 : null;
                    return { ...r, diff, pct };
                }).sort((a, b) => b.diff - a.diff);

                if (rows.length === 0) {
                    tbody.innerHTML = '<tr><td colspan="7" class="tg-empty"><div class="tg-empty-sub">Sin datos en el rango</div></td></tr>';
                    resumen.textContent = '0 rutas';
                    return;
                }

                let totalPres = 0, totalReal = 0;
                tbody.innerHTML = rows.map((r, i) => {
                    totalPres += r.presupuesto;
                    totalReal += r.real;
                    const cls = r.diff > 0 ? 'text-danger' : (r.diff < 0 ? 'text-success' : '');
                    const estado = r.diff > 0 ? `<span class="dh-state-pill dh-state--bad">Exceso</span>`
                                : r.diff < 0 ? `<span class="dh-state-pill dh-state--good">Ahorro</span>`
                                : `<span class="dh-state-pill">En meta</span>`;
                    return `
                        <tr>
                            <td style="color:var(--text-tertiary);">${i+1}</td>
                            <td><strong>${r.ruta}</strong></td>
                            <td class="num">${fmtNum(r.presupuesto)}</td>
                            <td class="num">${fmtNum(r.real)}</td>
                            <td class="num ${cls}" style="font-weight:700;">${r.diff > 0 ? '+' : ''}${fmtNum(r.diff)}</td>
                            <td class="num">${r.pct !== null ? r.pct.toFixed(1) + '%' : '--'}</td>
                            <td>${estado}</td>
                        </tr>`;
                }).join('');

                const cumplGlobal = totalPres > 0 ? ((totalReal / totalPres) * 100).toFixed(1) : '--';
                resumen.textContent = `${rows.length} rutas · ${cumplGlobal}% global`;
            } catch (e) {
                tbody.innerHTML = `<tr><td colspan="7" class="tg-empty"><div class="tg-empty-sub">Error: ${e.message}</div></td></tr>`;
                resumen.textContent = 'Error';
            }
        }

        // ---------- Sección "Tops" ----------
        async function cargarTops() {
            const desde = document.getElementById('topDesde').value;
            const hasta = document.getElementById('topHasta').value;
            const tipo = document.getElementById('tipoUnidadFilter')?.value || 'venta';
            const cedis = document.getElementById('cedisFilter')?.value || '0';

            // Top rendimientos / unidades / gasolineras desde get_kpis
            try {
                const url = `api/get_kpis.php?desde=${desde}&hasta=${hasta}&tipo_unidad=${tipo}&cedis=${cedis}`;
                const r = await fetch(url);
                const d = await r.json();
                if (d.success) {
                    pintarTopRendimientos(d.topRendimientos || []);
                    pintarTopUnidades(d.topUnidades || []);
                    pintarTopGasolineras(d.topGasolineras || []);
                }
                else {
                    throw new Error(d.message || 'Error API');
                }
            } catch (e) {
                console.error('Top KPIs error:', e);
                document.getElementById('topRendimientosBody').innerHTML = '<tr><td colspan="4" class="tg-empty"><div class="tg-empty-sub">Sin datos</div></td></tr>';
                document.getElementById('topUnidadesBody').innerHTML = '<tr><td colspan="4" class="tg-empty"><div class="tg-empty-sub">Sin datos</div></td></tr>';
                document.getElementById('topGasolinerasBody').innerHTML = '<tr><td colspan="4" class="tg-empty"><div class="tg-empty-sub">Sin datos</div></td></tr>';
            }

            // Top rutas con exceso desde get_estado_diario
            try {
                const url = `api/get_estado_diario.php?desde=${desde}&hasta=${hasta}&cedis=${cedis}&tipo_operacion=rutas`;
                const d = await fetch(url).then(r => r.json());
                if (!d.success) throw new Error(d.message || 'Error');

                const rowsData = [];
                (d.days || []).forEach(day => {
                    (day.rutas_detalle || []).forEach(ruta => {
                        rowsData.push({
                            ruta: ruta.ruta,
                            presupuesto: ruta.presupuesto_litros,
                            real: ruta.litros_real,
                            diff: ruta.diferencia_litros,
                            disponible: ruta.presupuesto_disponible,
                        });
                    });
                });

                const byRuta = {};
                rowsData.forEach(f => {
                    if (!f.disponible) return;
                    if (!byRuta[f.ruta]) byRuta[f.ruta] = { ruta: f.ruta, presupuesto: 0, real: 0 };
                    byRuta[f.ruta].presupuesto += parseFloat(f.presupuesto) || 0;
                    byRuta[f.ruta].real += parseFloat(f.real) || 0;
                });
                const rows = Object.values(byRuta)
                    .map(r => ({ ...r, diff: r.real - r.presupuesto, pct: r.presupuesto > 0 ? (r.real / r.presupuesto) * 100 : 0 }))
                    .filter(r => r.diff > 0)
                    .sort((a, b) => b.diff - a.diff)
                    .slice(0, 5);
                pintarTopExcesoRutas(rows);
            } catch (e) {
                document.getElementById('topExcesoRutasBody').innerHTML = '<tr><td colspan="4" class="tg-empty"><div class="tg-empty-sub">Sin datos</div></td></tr>';
            }
        }

        function pintarTopRendimientos(arr) {
            const tb = document.getElementById('topRendimientosBody');
            if (!arr.length) { tb.innerHTML = '<tr><td colspan="4" class="tg-empty"><div class="tg-empty-sub">Sin datos</div></td></tr>'; return; }
            tb.innerHTML = arr.slice(0, 5).map((u, i) => `
                <tr>
                    <td style="color:var(--text-tertiary);">${i+1}</td>
                    <td><strong>${u.numero_unidad || '--'}</strong></td>
                    <td>${u.ruta || '--'}</td>
                    <td class="num text-success" style="font-weight:700;">${fmtNum(u.rendimiento_promedio)}</td>
                </tr>`).join('');
        }
        function pintarTopUnidades(arr) {
            const tb = document.getElementById('topUnidadesBody');
            if (!arr.length) { tb.innerHTML = '<tr><td colspan="4" class="tg-empty"><div class="tg-empty-sub">Sin datos</div></td></tr>'; return; }
            tb.innerHTML = arr.slice(0, 5).map((u, i) => `
                <tr>
                    <td style="color:var(--text-tertiary);">${i+1}</td>
                    <td><strong>${u.numero_unidad || '--'}</strong></td>
                    <td>${u.ruta || '--'}</td>
                    <td class="num" style="font-weight:700;">${fmtNum(u.total_litros)}</td>
                </tr>`).join('');
        }
        function pintarTopGasolineras(arr) {
            const tb = document.getElementById('topGasolinerasBody');
            if (!arr.length) { tb.innerHTML = '<tr><td colspan="4" class="tg-empty"><div class="tg-empty-sub">Sin datos</div></td></tr>'; return; }
            tb.innerHTML = arr.slice(0, 5).map((g, i) => `
                <tr>
                    <td style="color:var(--text-tertiary);">${i+1}</td>
                    <td>${g.gasolinera || '--'}</td>
                    <td class="num">${g.total_cargas || 0}</td>
                    <td class="num" style="font-weight:700;">${fmtNum(g.total_litros)}</td>
                </tr>`).join('');
        }
        function pintarTopExcesoRutas(rows) {
            const tb = document.getElementById('topExcesoRutasBody');
            if (!rows.length) { tb.innerHTML = '<tr><td colspan="4" class="tg-empty"><div class="tg-empty-sub">Sin excesos en el rango</div></td></tr>'; return; }
            tb.innerHTML = rows.map((r, i) => `
                <tr>
                    <td style="color:var(--text-tertiary);">${i+1}</td>
                    <td><strong>${r.ruta}</strong></td>
                    <td class="num text-danger" style="font-weight:700;">+${fmtNum(r.diff)} L</td>
                    <td class="num">${r.pct.toFixed(1)}%</td>
                </tr>`).join('');
        }

        // ---------- Exponer al scope global y arrancar ----------
        window.cargarVsPresupuesto = cargarVsPresupuesto;
        window.cargarTops = cargarTops;

        document.addEventListener('DOMContentLoaded', () => {
            init();
            cargarAtencion();
            cargarVsPresupuesto();
            cargarTops();
            interceptar();

            // Re-cargar tendencia y atención cuando cambien los filtros globales
            ['tipoUnidadFilter', 'cedisFilter'].forEach(id => {
                document.getElementById(id)?.addEventListener('change', () => {
                    cargarAtencion();
                    interceptar();
                });
            });
        });

        // Cuando dashboard.js dispare cargarDatos(), también refrescar nuestras secciones
        const origCargarDatos = window.cargarDatos;
        if (typeof origCargarDatos === 'function') {
            window.cargarDatos = function () {
                const r = origCargarDatos.apply(this, arguments);
                setTimeout(() => {
                    cargarAtencion();
                    interceptar();
                }, 100);
                return r;
            };
        }
    })();
    </script>
</body>
</html>
