<?php
declare(strict_types=1);
// dashboard/taller_gastos.php  –  Taller · Gastos
// Rediseñado con la identidad visual unificada (tema rojo) + top navbar.

$dashboard_page_title = 'Taller · Gastos · Control de Diesel';
$dashboard_page       = 'taller-gastos';
$dashboard_nav_active = 'taller';

require_once __DIR__ . '/includes/dashboard_init.php';

// El rol ya está disponible en $_SESSION después de dashboard_init
$rol           = $_SESSION['rol'] ?? 'operador';
$puedeImportar = in_array($rol, ['admin', 'supervisor'], true);

require_once __DIR__ . '/includes/dashboard_head.php';
require_once __DIR__ . '/includes/dashboard_shell_top.php';
require_once __DIR__ . '/includes/dashboard_main_open.php';
?>
<style>
/* Ajustes específicos de página taller-gastos.
   La mayoría de componentes (tg-filter-bar, tg-kpi-row, tg-chips, etc.)
   ya están definidos en dashboard-theme.css. Aquí solo afinamos detalles. */
body[data-page="taller-gastos"] .main-content {
    background: var(--tg-surface);
}
body[data-page="taller-gastos"] .tg-table-card {
    display: flex;
    flex-direction: column;
    height: 320px;
}
body[data-page="taller-gastos"] .tg-table-card .tg-table-scroll {
    flex: 1;
    min-height: 0;
    max-height: none;
}
</style>

<!-- Header de página -->
<header class="page-header">
    <div>
        <h1>Taller · Gastos</h1>
        <p class="page-subtitle">Seguimiento de gastos de mantenimiento por CEDIS, categoría y unidad.</p>
    </div>
</header>

<!-- Barra de filtros -->
<div class="tg-filter-bar" id="filterBar">
    <div class="tg-filter-group">
        <span class="tg-filter-label">CEDIS</span>
        <select class="tg-select" id="fCedis">
            <option value="0">Todos</option>
        </select>
    </div>

    <div class="tg-fdiv"></div>

    <div class="tg-filter-group">
        <span class="tg-filter-label">Año</span>
        <select class="tg-select" id="fAnio">
            <option value="0">Todos</option>
        </select>
    </div>

    <div class="tg-filter-group">
        <span class="tg-filter-label">Mes</span>
        <select class="tg-select" id="fMes">
            <option value="0">Todos</option>
            <option value="1">Enero</option><option value="2">Febrero</option>
            <option value="3">Marzo</option><option value="4">Abril</option>
            <option value="5">Mayo</option><option value="6">Junio</option>
            <option value="7">Julio</option><option value="8">Agosto</option>
            <option value="9">Septiembre</option><option value="10">Octubre</option>
            <option value="11">Noviembre</option><option value="12">Diciembre</option>
        </select>
    </div>

    <div class="tg-fdiv"></div>

    <div class="tg-filter-group">
        <span class="tg-filter-label">Categoría</span>
        <div class="tg-chips" id="chipsCat">
            <span class="tg-chip active" data-cat="">Todas</span>
        </div>
    </div>

    <div class="tg-bar-total">
        <span class="tg-bar-total-label">Total</span>
        <span class="tg-bar-total-value" id="barTotal">--</span>
    </div>
</div>

<!-- Filtros activos -->
<div class="tg-active-bar hidden" id="activeBar"></div>

<!-- KPI Row -->
<div class="tg-kpi-row">
    <div class="tg-kpi-card">
        <div class="tg-kpi-label">Total General</div>
        <div class="tg-kpi-value accent" id="kpiTotal">--</div>
        <div class="tg-kpi-sub" id="kpiTotalSub">Todos los filtros activos</div>
    </div>
    <div class="tg-kpi-card info">
        <div class="tg-kpi-label">Mayor Gasto CEDIS</div>
        <div class="tg-kpi-value" id="kpiCedis">--</div>
        <div class="tg-kpi-sub" id="kpiCedisSub">--</div>
    </div>
    <div class="tg-kpi-card warning">
        <div class="tg-kpi-label">Top Categoría</div>
        <div class="tg-kpi-value" id="kpiCat">--</div>
        <div class="tg-kpi-sub" id="kpiCatSub">--</div>
    </div>
    <div class="tg-kpi-card success">
        <div class="tg-kpi-label">Semana Pico</div>
        <div class="tg-kpi-value" id="kpiSemana">--</div>
        <div class="tg-kpi-sub" id="kpiSemanaSub">--</div>
    </div>
</div>

<!-- CEDIS comparativa -->
<div class="table-card" style="margin-bottom:14px;">
    <div class="table-header">
        <h3>Gasto por CEDIS</h3>
        <span class="panel-badge" id="badgeCedisTotal">--</span>
    </div>
    <div class="tg-cedis-row" id="cedisCards">
        <div class="tg-empty"><div class="spinner"></div><div class="tg-empty-sub">Cargando…</div></div>
    </div>
</div>

<!-- Gráficas -->
<div class="tg-charts-grid">
    <div class="table-card">
        <div class="table-header">
            <h3>Gasto por Semana</h3>
            <span class="panel-badge" id="badgeSemanas">--</span>
        </div>
        <div class="tg-chart-wrap">
            <canvas id="chartSemanas"></canvas>
        </div>
    </div>

    <div class="table-card">
        <div class="table-header">
            <h3>Distribución por Categoría</h3>
        </div>
        <div class="tg-chart-wrap">
            <canvas id="chartCategorias"></canvas>
        </div>
    </div>
</div>

<!-- Tablas Top Rubros + Top Unidades -->
<div class="tg-tables-grid">
    <div class="table-card tg-table-card">
        <div class="table-header" style="flex-shrink:0;">
            <h3>Top Rubros</h3>
            <button class="link-btn" onclick="tg.clearRubro()">Limpiar</button>
        </div>
        <div class="tg-table-scroll">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Rubro</th>
                        <th class="num">Monto</th>
                        <th class="num">%</th>
                    </tr>
                </thead>
                <tbody id="tbRubros">
                    <tr><td colspan="4" class="loading-cell" style="text-align:center; padding:24px;"><div class="spinner"></div></td></tr>
                </tbody>
            </table>
        </div>
    </div>

    <div class="table-card tg-table-card">
        <div class="table-header" style="flex-shrink:0;">
            <h3>Por Unidad</h3>
            <button class="link-btn" onclick="tg.clearUnidad()">Limpiar</button>
        </div>
        <div class="tg-table-scroll">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Unidad</th>
                        <th class="num">Monto</th>
                        <th class="num">%</th>
                    </tr>
                </thead>
                <tbody id="tbUnidades">
                    <tr><td colspan="4" class="loading-cell" style="text-align:center; padding:24px;"><div class="spinner"></div></td></tr>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Tabla Descripciones (ancho completo) -->
<div class="table-card">
    <div class="table-header">
        <h3>Detalle por Descripción</h3>
        <button class="link-btn" onclick="tg.clearDescripcion()">Limpiar selección</button>
    </div>
    <div class="table-container">
        <table class="data-table">
            <thead>
                <tr>
                    <th>#</th>
                    <th>Descripción</th>
                    <th class="num">Monto</th>
                    <th style="min-width:120px;">Proporción</th>
                </tr>
            </thead>
            <tbody id="tbDescripciones">
                <tr><td colspan="4" class="loading-cell" style="text-align:center; padding:24px;"><div class="spinner"></div></td></tr>
            </tbody>
        </table>
    </div>
</div>

<!-- Import strip (solo admin/supervisor) -->
<?php if ($puedeImportar): ?>
<div class="tg-import-strip" id="importStrip">
    <span class="tg-import-label">Importar CSV de gastos</span>
    <div class="tg-import-actions">
        <input type="file" id="csvFile" accept=".csv,.xlsx" class="tg-file-input">
        <label class="tg-check-label">
            <input type="checkbox" id="chkReplace"> Reemplazar todo
        </label>
        <button class="btn-primary" onclick="tg.importar()">
            <span aria-hidden="true">📥</span> Importar
        </button>
        <span class="tg-import-msg" id="importMsg"></span>
    </div>
</div>
<?php endif; ?>

<!-- ============================================================
     JAVASCRIPT  (sin cambios funcionales — solo formateo)
============================================================ -->
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
<script>
const fmt = v => {
    if (v === null || v === undefined) return '--';
    const n = parseFloat(v);
    if (isNaN(n)) return '--';
    return '$' + n.toLocaleString('es-MX', { minimumFractionDigits: 0, maximumFractionDigits: 0 });
};
const pct = (v, total) => total > 0 ? ((v / total) * 100).toFixed(1) + '%' : '0%';
const MESES = ['', 'Enero','Febrero','Marzo','Abril','Mayo','Junio',
               'Julio','Agosto','Septiembre','Octubre','Noviembre','Diciembre'];
const CHART_COLORS = [
    '#2563eb', '#3b82f6', '#1d4ed8', '#60a5fa', '#93c5fd',
    '#0ea5e9', '#0284c7', '#06b6d4', '#0891b2', '#0e7490',
    '#1e40af', '#1e3a8a', '#312e81', '#4338ca', '#4f46e5'
];

const state = {
    cedis: 0, anio: 0, mes: 0,
    categoria: '', rubro: '', descripcion: '', unidad: ''
};

let charts = {};

const tg = {
    async load() {
        const params = new URLSearchParams({
            cedis: state.cedis, anio: state.anio, mes: state.mes,
            categoria: state.categoria, rubro: state.rubro,
            descripcion: state.descripcion, unidad: state.unidad,
        });
        try {
            const res = await fetch('api/get_taller_gastos_dashboard.php?' + params);
            if (!res.ok) throw new Error('HTTP ' + res.status);
            const d = await res.json();
            if (!d.success) throw new Error(d.message || 'Error');
            tg.render(d);
        } catch (err) {
            console.error('taller_gastos error:', err);
            document.getElementById('kpiTotal').textContent = 'Error';
        }
    },

    render(d) {
        const { totals, meta } = d;

        const selAnio = document.getElementById('fAnio');
        const valAnio = state.anio;
        selAnio.innerHTML = '<option value="0">Todos</option>';
        (meta.years || []).forEach(y => {
            selAnio.appendChild(new Option(y, y, false, y == valAnio));
        });

        const grand = parseFloat(totals.grand) || 0;
        document.getElementById('kpiTotal').textContent = fmt(grand);
        document.getElementById('barTotal').textContent = fmt(grand);

        if (totals.cedis && totals.cedis.length > 0) {
            const top = totals.cedis[0];
            document.getElementById('kpiCedis').textContent    = fmt(top.total);
            document.getElementById('kpiCedisSub').textContent = top.nombre || ('CEDIS ' + top.cedis);
        }
        if (totals.categoria && totals.categoria.length > 0) {
            const top = totals.categoria[0];
            document.getElementById('kpiCat').textContent    = top.categoria || '--';
            document.getElementById('kpiCatSub').textContent = fmt(top.total);
        }
        if (totals.semanas && totals.semanas.length > 0) {
            const sorted = [...totals.semanas].sort((a, b) => b.total - a.total);
            const top = sorted[0];
            document.getElementById('kpiSemana').textContent    = 'Semana ' + (top.semana || '--');
            document.getElementById('kpiSemanaSub').textContent = fmt(top.total);
        }

        const parts = [];
        if (state.anio)      parts.push(state.anio);
        if (state.mes)       parts.push(MESES[state.mes]);
        if (state.cedis)     parts.push('CEDIS ' + state.cedis);
        if (state.categoria) parts.push(state.categoria);
        document.getElementById('kpiTotalSub').textContent = parts.length ? parts.join(' · ') : 'Todos los filtros';

        tg.renderCedis(totals.cedis || [], grand);
        tg.renderCatChips(totals.categoria || [], grand);
        tg.renderChartSemanas(totals.semanas || []);
        tg.renderChartCategorias(totals.categoria || []);
        tg.renderTablaRubros(totals.rubros || [], grand);
        tg.renderTablaUnidades(totals.unidades || [], grand);
        tg.renderTablaDescripciones(totals.descripciones || [], grand);
        tg.renderActiveBar();
    },

    renderCedis(cedis, grand) {
        const el = document.getElementById('cedisCards');
        document.getElementById('badgeCedisTotal').textContent = fmt(grand);
        if (!cedis.length) {
            el.innerHTML = '<div class="tg-empty"><div class="tg-empty-sub">Sin datos</div></div>';
            return;
        }
        const max = Math.max(...cedis.map(c => parseFloat(c.total) || 0));
        el.innerHTML = cedis.map(c => {
            const t = parseFloat(c.total) || 0;
            const w = max > 0 ? Math.round((t / max) * 100) : 0;
            const p = grand > 0 ? ((t / grand) * 100).toFixed(1) : '0';
            const nm = c.nombre || ('CEDIS ' + c.cedis);
            const act = state.cedis == c.cedis ? 'active' : '';
            return `
                <div class="tg-cedis-card ${act}" onclick="tg.toggleCedis(${c.cedis})">
                    <div class="tg-cedis-name">${nm}</div>
                    <div class="tg-cedis-total">${fmt(t)}</div>
                    <div class="tg-cedis-pct">${p}% del total</div>
                    <div class="tg-cedis-bar-wrap"><div class="tg-cedis-bar" style="width:${w}%"></div></div>
                </div>`;
        }).join('');
    },

    renderCatChips(cats, grand) {
        const wrap = document.getElementById('chipsCat');
        const active = state.categoria;
        let html = `<span class="tg-chip ${active === '' ? 'active' : ''}" data-cat="" onclick="tg.setCategoria('')">Todas</span>`;
        cats.forEach(c => {
            const t = parseFloat(c.total) || 0;
            const p = grand > 0 ? ((t / grand) * 100).toFixed(1) : '0';
            const act = active === c.categoria ? 'active' : '';
            html += `
                <span class="tg-chip ${act}" data-cat="${c.categoria}" onclick="tg.setCategoria('${c.categoria.replace(/'/g, "\\'")}')">
                    ${c.categoria}
                    <span class="tg-chip-sub">${p}%</span>
                </span>`;
        });
        wrap.innerHTML = html;
    },

    renderChartSemanas(semanas) {
        if (!semanas.length) {
            const c = document.getElementById('chartSemanas');
            c.parentElement.innerHTML = '<div class="tg-empty"><div class="tg-empty-icon">📅</div><div class="tg-empty-sub">Sin datos semanales</div></div>';
            return;
        }
        const labels = semanas.map(s => 'Sem ' + s.semana);
        const data = semanas.map(s => parseFloat(s.total) || 0);
        const maxVal = Math.max(...data);
        const bg = data.map(v => v === maxVal ? '#da1929' : '#fca5a5');

        document.getElementById('badgeSemanas').textContent = semanas.length + ' semanas';

        if (charts.semanas) charts.semanas.destroy();
        charts.semanas = new Chart(document.getElementById('chartSemanas'), {
            type: 'bar',
            data: { labels, datasets: [{ data, backgroundColor: bg, borderRadius: 5, borderSkipped: false }] },
            options: {
                responsive: true, maintainAspectRatio: true,
                plugins: { legend: { display: false }, tooltip: { callbacks: { label: ctx => ' ' + fmt(ctx.raw) } } },
                scales: {
                    y: { ticks: { callback: v => '$' + (v / 1000).toFixed(0) + 'k', font: { size: 10 } }, grid: { color: '#f0f0f0' } },
                    x: { ticks: { font: { size: 10 } }, grid: { display: false } }
                }
            }
        });
    },

    renderChartCategorias(cats) {
        if (!cats.length) {
            const c = document.getElementById('chartCategorias');
            c.parentElement.innerHTML = '<div class="tg-empty"><div class="tg-empty-icon">🏷️</div><div class="tg-empty-sub">Sin datos de categorías</div></div>';
            return;
        }
        const top = cats.slice(0, 10);
        const labels = top.map(c => c.categoria || '(sin cat.)');
        const data = top.map(c => parseFloat(c.total) || 0);

        if (charts.cats) charts.cats.destroy();
        charts.cats = new Chart(document.getElementById('chartCategorias'), {
            type: 'doughnut',
            data: { labels, datasets: [{ data, backgroundColor: CHART_COLORS.slice(0, top.length), borderWidth: 0 }] },
            options: {
                responsive: true, maintainAspectRatio: true, cutout: '62%',
                plugins: {
                    legend: { position: 'right', labels: { font: { size: 10 }, boxWidth: 10, padding: 8 } },
                    tooltip: { callbacks: { label: ctx => ' ' + fmt(ctx.raw) } }
                }
            }
        });
    },

    renderTablaRubros(rubros, grand) {
        const tb = document.getElementById('tbRubros');
        if (!rubros.length) {
            tb.innerHTML = `<tr><td colspan="4"><div class="tg-empty"><div class="tg-empty-sub">Sin rubros</div></div></td></tr>`;
            return;
        }
        tb.innerHTML = rubros.map((r, i) => {
            const t = parseFloat(r.total) || 0;
            const p = pct(t, grand);
            const w = grand > 0 ? Math.round((t / grand) * 100) : 0;
            const act = state.rubro === r.rubro ? 'active' : '';
            return `
                <tr class="tg-click-row ${act}" onclick="tg.toggleRubro('${(r.rubro || '').replace(/'/g, "\\'")}')">
                    <td style="color:var(--text-tertiary); font-size:11px;">${i + 1}</td>
                    <td>
                        <div class="tg-progress-cell">
                            <span style="font-size:12px;">${r.rubro || '(sin rubro)'}</span>
                            <div class="tg-progress-bar-wrap"><div class="tg-progress-bar" style="width:${w}%"></div></div>
                        </div>
                    </td>
                    <td class="num" style="font-weight:600; white-space:nowrap;">${fmt(t)}</td>
                    <td class="num" style="color:var(--text-tertiary); font-size:11px;">${p}</td>
                </tr>`;
        }).join('');
    },

    renderTablaUnidades(unidades, grand) {
        const tb = document.getElementById('tbUnidades');
        if (!unidades.length) {
            tb.innerHTML = `<tr><td colspan="4"><div class="tg-empty"><div class="tg-empty-sub">Sin unidades</div></div></td></tr>`;
            return;
        }
        tb.innerHTML = unidades.map((u, i) => {
            const t = parseFloat(u.total) || 0;
            const p = pct(t, grand);
            const w = grand > 0 ? Math.round((t / grand) * 100) : 0;
            const act = state.unidad === u.unidad ? 'active' : '';
            return `
                <tr class="tg-click-row ${act}" onclick="tg.toggleUnidad('${(u.unidad || '').replace(/'/g, "\\'")}')">
                    <td style="color:var(--text-tertiary); font-size:11px;">${i + 1}</td>
                    <td>
                        <div class="tg-progress-cell">
                            <span style="font-size:12px; font-weight:600;">${u.unidad || '(s/n)'}</span>
                            <div class="tg-progress-bar-wrap"><div class="tg-progress-bar" style="width:${w}%"></div></div>
                        </div>
                    </td>
                    <td class="num" style="font-weight:600; white-space:nowrap;">${fmt(t)}</td>
                    <td class="num" style="color:var(--text-tertiary); font-size:11px;">${p}</td>
                </tr>`;
        }).join('');
    },

    renderTablaDescripciones(descs, grand) {
        const tb = document.getElementById('tbDescripciones');
        if (!descs.length) {
            tb.innerHTML = `<tr><td colspan="4"><div class="tg-empty"><div class="tg-empty-icon">📋</div><div class="tg-empty-title">Sin datos para mostrar</div><?php if ($puedeImportar): ?><div class="tg-empty-sub">Importa el CSV desde la sección de abajo</div><?php endif; ?></div></td></tr>`;
            return;
        }
        tb.innerHTML = descs.map((d2, i) => {
            const t = parseFloat(d2.total) || 0;
            const w = grand > 0 ? Math.round((t / grand) * 100) : 0;
            const act = state.descripcion === d2.descripcion ? 'active' : '';
            return `
                <tr class="tg-click-row ${act}" onclick="tg.toggleDescripcion('${(d2.descripcion || '').replace(/'/g, "\\'")}')">
                    <td style="color:var(--text-tertiary); font-size:11px;">${i + 1}</td>
                    <td style="font-size:12px;">${d2.descripcion || '(sin descripción)'}</td>
                    <td class="num" style="font-weight:600; white-space:nowrap; font-size:13px;">${fmt(t)}</td>
                    <td style="min-width:120px;">
                        <div class="tg-progress-bar-wrap" style="height:8px; border-radius:4px;">
                            <div class="tg-progress-bar" style="width:${w}%; height:8px; border-radius:4px;"></div>
                        </div>
                    </td>
                </tr>`;
        }).join('');
    },

    renderActiveBar() {
        const bar = document.getElementById('activeBar');
        const chips = [];
        if (state.anio)        chips.push({ label: 'Año: ' + state.anio,         clear: () => { state.anio = 0; document.getElementById('fAnio').value = 0; tg.load(); } });
        if (state.mes)         chips.push({ label: 'Mes: ' + MESES[state.mes],   clear: () => { state.mes = 0; document.getElementById('fMes').value = 0; tg.load(); } });
        if (state.cedis)       chips.push({ label: 'CEDIS: ' + state.cedis,      clear: () => tg.toggleCedis(state.cedis) });
        if (state.categoria)   chips.push({ label: 'Cat: ' + state.categoria,    clear: () => tg.setCategoria('') });
        if (state.rubro)       chips.push({ label: 'Rubro: ' + state.rubro,      clear: () => tg.clearRubro() });
        if (state.descripcion) chips.push({ label: 'Desc: ' + state.descripcion.substring(0, 30), clear: () => tg.clearDescripcion() });
        if (state.unidad)      chips.push({ label: 'Unidad: ' + state.unidad,    clear: () => tg.clearUnidad() });

        if (!chips.length) { bar.classList.add('hidden'); return; }
        bar.classList.remove('hidden');
        bar.innerHTML = '<strong>Filtros activos:</strong> ' + chips.map(c =>
            `<span class="tg-active-chip" onclick="(${c.clear.toString()})()">${c.label} ✕</span>`
        ).join('');
    },

    toggleCedis(id) {
        state.cedis = state.cedis == id ? 0 : id;
        document.getElementById('fCedis').value = state.cedis;
        tg.load();
    },
    setCategoria(cat)    { state.categoria = cat; tg.load(); },
    toggleRubro(r)       { state.rubro = state.rubro === r ? '' : r; tg.load(); },
    clearRubro()         { state.rubro = ''; tg.load(); },
    toggleUnidad(u)      { state.unidad = state.unidad === u ? '' : u; tg.load(); },
    clearUnidad()        { state.unidad = ''; tg.load(); },
    toggleDescripcion(d) { state.descripcion = state.descripcion === d ? '' : d; tg.load(); },
    clearDescripcion()   { state.descripcion = ''; tg.load(); },

    async importar() {
        const file = document.getElementById('csvFile').files[0];
        if (!file) { alert('Selecciona un archivo CSV'); return; }
        const replace = document.getElementById('chkReplace').checked ? '1' : '0';
        const msg = document.getElementById('importMsg');
        msg.textContent = 'Importando…';
        msg.style.color = 'var(--text-secondary)';
        const fd = new FormData();
        fd.append('archivo', file);
        fd.append('replace_all', replace);
        try {
            const r = await fetch('api/import_taller_gastos_csv.php', { method: 'POST', body: fd });
            let d;
            try {
                d = await r.json();
            } catch (parseErr) {
                msg.textContent = '❌ Error: Respuesta inválida del servidor. Verifica los logs.';
                msg.style.color = 'var(--danger)';
                return;
            }
            
            if (d.success) {
                msg.textContent = `✅ ${d.message || 'Importado exitosamente'} (${d.inserted || 0} insertados, ${d.skipped || 0} omitidos)`;
                msg.style.color = 'var(--success)';
                setTimeout(() => tg.load(), 800);
            } else {
                let errorText = d.message || 'Error desconocido en la importación';
                if (d.hint) errorText += ' (' + d.hint + ')';
                msg.textContent = '❌ ' + errorText;
                msg.style.color = 'var(--danger)';
            }
        } catch (e) {
            msg.textContent = '❌ Error de red: ' + e.message;
            msg.style.color = 'var(--danger)';
        }
    }
};

document.getElementById('fCedis').addEventListener('change', e => { state.cedis = parseInt(e.target.value) || 0; tg.load(); });
document.getElementById('fAnio').addEventListener('change', e => { state.anio = parseInt(e.target.value) || 0; tg.load(); });
document.getElementById('fMes').addEventListener('change',  e => { state.mes  = parseInt(e.target.value) || 0; tg.load(); });

(async () => {
    try {
        const r = await fetch('api/get_cedis_options.php');
        if (r.ok) {
            const d = await r.json();
            if (d.success && Array.isArray(d.cedis)) {
                const sel = document.getElementById('fCedis');
                sel.innerHTML = '<option value="0">Todos</option>';
                d.cedis.forEach(c => sel.appendChild(new Option(c.nombre, c.id)));
            }
        }
    } catch (_) { /* usa solo valores de BD */ }
})();

tg.load();
</script>

<?php require_once __DIR__ . '/includes/dashboard_shell_bottom.php'; ?>
