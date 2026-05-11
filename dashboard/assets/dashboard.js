// dashboard/assets/dashboard.js

// Configuración de debug (cambiar a false en producción)
const DEBUG_MODE = false;

// Sistema de logging controlado
const debug = {
    log: (...args) => { if (DEBUG_MODE) console.log(...args); },
    error: (...args) => { if (DEBUG_MODE) console.error(...args); },
    warn: (...args) => { if (DEBUG_MODE) console.warn(...args); }
};

// Utility: Debounce helper
function debounce(func, wait) {
    let timeout;
    return function executedFunction(...args) {
        const later = () => {
            clearTimeout(timeout);
            func(...args);
        };
        clearTimeout(timeout);
        timeout = setTimeout(later, wait);
    };
}

let currentPage = 1;
let chartsInstances = {};
let selectedMonth = '';
let selectedDesde = '';
let selectedHasta = '';
let filterType = 'rango'; // 'mes' o 'rango'
let selectedTipoUnidad = 'venta'; // 'venta' | 'utilitaria' | 'todas'
let selectedCedis = '0'; // '0'=Todos | '1'=Mochis | '2'=Guasave | '3'=Culiacán
let refreshInterval = null;

// Presupuestos (filtro semanal)
let selectedWeek = '';
let selectedWeekStart = '';
let selectedWeekEnd = '';

// Onclick fallbacks (se sobreescriben en initWeekPickerPresupuestos)
window.goPrevWeek = window.goPrevWeek || function () {};
window.goNextWeek = window.goNextWeek || function () {};

// Cache de presupuestos por ruta/día (para el editor de una línea)
let presupuestosRutaCache = [];

const BODY_MODAL_CLASS = 'modal-open';
const BODY_SIDEBAR_CLASS = 'sidebar-open';

function initSidebarDesktopHover() {
    const layout = document.querySelector('.dashboard-layout');
    const sidebar = document.querySelector('.sidebar');
    if (!layout || !sidebar) return;

    let closeTimer = null;
    const canExpand = () => window.innerWidth > 768;

    const openDesktopSidebar = () => {
        if (!canExpand()) return;
        if (closeTimer) {
            clearTimeout(closeTimer);
            closeTimer = null;
        }
        layout.classList.add('sidebar-expanded');
    };

    const closeDesktopSidebar = () => {
        if (!canExpand()) {
            layout.classList.remove('sidebar-expanded');
            return;
        }

        if (document.activeElement && sidebar.contains(document.activeElement)) {
            return;
        }

        closeTimer = setTimeout(() => {
            layout.classList.remove('sidebar-expanded');
            closeTimer = null;
        }, 85);
    };

    sidebar.addEventListener('mouseenter', openDesktopSidebar);
    sidebar.addEventListener('mouseleave', closeDesktopSidebar);
    sidebar.addEventListener('focusin', openDesktopSidebar);
    sidebar.addEventListener('focusout', () => {
        requestAnimationFrame(() => {
            if (!sidebar.contains(document.activeElement)) {
                closeDesktopSidebar();
            }
        });
    });

    window.addEventListener('resize', () => {
        if (!canExpand()) {
            layout.classList.remove('sidebar-expanded');
        }
    });
}

function setBodyUiState(className, enabled) {
    if (!document.body) return;
    document.body.classList.toggle(className, Boolean(enabled));
}

function setModalOpenState(isOpen) {
    setBodyUiState(BODY_MODAL_CLASS, isOpen);
}

function setSidebarOpen(open) {
    const sidebar = document.querySelector('.sidebar');
    if (!sidebar) return;

    const shouldOpen = typeof open === 'boolean'
        ? open
        : !sidebar.classList.contains('active');

    sidebar.classList.toggle('active', shouldOpen);
    setBodyUiState(BODY_SIDEBAR_CLASS, shouldOpen && window.innerWidth <= 768);

    const toggleBtn = document.getElementById('dashboardMenuToggle') || document.querySelector('.menu-toggle');
    if (toggleBtn) {
        toggleBtn.setAttribute('aria-expanded', shouldOpen ? 'true' : 'false');
    }
}

// Función para toggle del sidebar en móviles
function toggleSidebar() {
    setSidebarOpen();
}

// Cerrar sidebar al hacer click fuera en móviles
document.addEventListener('click', (e) => {
    const sidebar = document.querySelector('.sidebar');
    const menuToggle = document.querySelector('.menu-toggle');
    
    if (window.innerWidth <= 768 && sidebar?.classList.contains('active')) {
        const clickInsideSidebar = sidebar.contains(e.target);
        const clickOnToggle = menuToggle ? menuToggle.contains(e.target) : false;
        if (!clickInsideSidebar && !clickOnToggle) {
            setSidebarOpen(false);
        }
    }
});

window.addEventListener('resize', () => {
    if (window.innerWidth > 768) {
        setSidebarOpen(false);
    }
});

document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape') {
        const sidebar = document.querySelector('.sidebar');
        if (window.innerWidth <= 768 && sidebar?.classList.contains('active')) {
            setSidebarOpen(false);
        }
    }
});

// === FILTROS RÁPIDOS ===
function aplicarFiltroRapido(period) {
    debug.log(`📅 Aplicando filtro rápido: ${period}`);
    const hoy = new Date();
    let desde, hasta;
    
    // Remover active de todos los botones
    document.querySelectorAll('.quick-filter-btn').forEach(btn => btn.classList.remove('active'));
    
    // Marcar como activo el botón clickeado (buscar por data-period)
    const btn = document.querySelector(`[data-period="${period}"]`);
    if (btn) btn.classList.add('active');
    
    // Ocultar filtros personalizados
    const customFilters = document.getElementById('customFilters');
    if (customFilters) customFilters.classList.add('hidden');
    
    switch(period) {
        case 'hoy':
            desde = hasta = formatDateISO(hoy);
            break;
        case 'dia-anterior':
            const ayer = new Date();
            ayer.setDate(ayer.getDate() - 1);
            desde = hasta = formatDateISO(ayer);
            break;
        case 'esta-semana':
            // Lunes de esta semana
            const primerDia = hoy.getDate() - hoy.getDay() + (hoy.getDay() === 0 ? -6 : 1);
            const lunes = new Date(hoy.setDate(primerDia));
            desde = formatDateISO(lunes);
            hasta = formatDateISO(new Date()); // Hoy
            break;
        case 'este-mes':
            const inicioMes = new Date(hoy.getFullYear(), hoy.getMonth(), 1);
            desde = formatDateISO(inicioMes);
            hasta = formatDateISO(new Date()); // Hoy
            break;
    }
    
    // Aplicar filtros
    filterType = 'rango';
    selectedDesde = desde;
    selectedHasta = hasta;
    
    debug.log(`✅ Filtro aplicado: ${desde} → ${hasta}`);
    
    // Actualizar inputs si existen
    const inputDesde = document.getElementById('fechaDesde');
    const inputHasta = document.getElementById('fechaHasta');
    if (inputDesde) inputDesde.value = desde;
    if (inputHasta) inputHasta.value = hasta;
    
    // Recargar datos
    debug.log('🔄 Recargando datos...');
    cargarDatos();
}

function mostrarFiltrosPersonalizados() {
    const customFilters = document.getElementById('customFilters');
    if (!customFilters) return;
    
    customFilters.classList.toggle('hidden');
    
    // Remover active de filtros rápidos
    document.querySelectorAll('.quick-filter-btn').forEach(btn => {
        if (!btn.textContent.includes('Personalizar')) {
            btn.classList.remove('active');
        }
    });
}

function formatDateISO(date) {
    const year = date.getFullYear();
    const month = String(date.getMonth() + 1).padStart(2, '0');
    const day = String(date.getDate()).padStart(2, '0');
    return `${year}-${month}-${day}`;
}

function getTipoUnidadParam() {
    return `tipo_unidad=${encodeURIComponent(selectedTipoUnidad || 'venta')}`;
}

function getCedisParam() {
    return `cedis=${encodeURIComponent(selectedCedis || '0')}`;
}

function initCedisFilter(page) {
    const sel = document.getElementById('cedisFilter');
    if (!sel) return;

    try {
        const stored = localStorage.getItem('diesel_cedis_filter');
        if (stored !== null && stored !== undefined && stored !== '') {
            sel.value = String(stored);
        }
    } catch (_) {}

    selectedCedis = sel.value || '0';

    const triggerReload = () => {
        if (typeof cargarDatos === 'function') cargarDatos();
        if (typeof cargarFaltantesPage === 'function') cargarFaltantesPage();
        if (typeof cargarUnidades === 'function') cargarUnidades();
        if (typeof cargarCorreccionesKm === 'function') cargarCorreccionesKm();
        if (typeof cargarPresupuestos === 'function') cargarPresupuestos();
        if (typeof cargarTallerGastosDashboard === 'function') cargarTallerGastosDashboard();
    };

    sel.addEventListener('change', () => {
        selectedCedis = sel.value || '0';
        try { localStorage.setItem('diesel_cedis_filter', String(selectedCedis)); } catch (_) {}
        triggerReload();
    });
}

function getDateFilterQuery() {
    if (filterType === 'mes' && selectedMonth) {
        return `mes=${encodeURIComponent(selectedMonth)}`;
    }
    if (filterType === 'rango' && selectedDesde && selectedHasta) {
        return `desde=${encodeURIComponent(selectedDesde)}&hasta=${encodeURIComponent(selectedHasta)}`;
    }
    return '';
}

function parseISODateLocal(dateISO) {
    const [y, m, d] = String(dateISO || '').split('-').map(n => parseInt(n, 10));
    if (!y || !m || !d) return null;
    return new Date(y, m - 1, d);
}

const PROJECT_START_ISO = '2026-01-12';

function clampMinISO(dateISO, minISO) {
    if (!dateISO) return minISO;
    if (!minISO) return dateISO;
    return String(dateISO) < String(minISO) ? String(minISO) : String(dateISO);
}

function isSundayISO(dateISO) {
    const dt = parseISODateLocal(dateISO);
    if (!dt) return false;
    return dt.getDay() === 0;
}

function addDaysISO(dateISO, days) {
    const dt = parseISODateLocal(dateISO);
    if (!dt) return '';
    dt.setDate(dt.getDate() + Number(days || 0));
    return formatDateISO(dt);
}

function getYesterdayISO() {
    const d = new Date();
    d.setDate(d.getDate() - 1);
    return formatDateISO(d);
}

function getSingleDayHumanLabel(dateISO) {
    const iso = String(dateISO || '');
    if (!iso) return '';
    if (iso === getYesterdayISO()) return 'Día anterior';
    return formatDateHumanISO(iso);
}

function getFaltantesDaysFromCurrentFilter() {
    // Devuelve lista de días ISO (YYYY-MM-DD) a evaluar en Faltantes.
    // Mes: todo el mes | Rango: todo el rango | Default: hoy
    let startISO = '';
    let endISO = '';

    if (filterType === 'rango' && selectedDesde && selectedHasta) {
        startISO = selectedDesde;
        endISO = selectedHasta;
    } else if (filterType === 'mes' && selectedMonth) {
        startISO = `${selectedMonth}-01`;
        const [y, m] = selectedMonth.split('-').map(n => parseInt(n, 10));
        if (y && m) {
            const last = new Date(y, m, 0);
            endISO = formatDateISO(last);
        }
    }

    if (!startISO || !endISO) {
        const hoy = new Date();
        const todayISO = formatDateISO(hoy);
        const clamped = clampMinISO(todayISO, PROJECT_START_ISO);
        if (!clamped || isSundayISO(clamped)) return [];
        return [clamped];
    }

    // Excluir días anteriores al inicio del proyecto
    startISO = clampMinISO(startISO, PROJECT_START_ISO);
    if (endISO && String(endISO) < String(startISO)) {
        return [];
    }

    // Limitar a un máximo razonable para no saturar llamadas
    const maxDays = 62;
    const out = [];
    let cur = startISO;
    for (let i = 0; i < maxDays; i++) {
        if (!isSundayISO(cur)) {
            out.push(cur);
        }
        if (cur === endISO) break;
        cur = addDaysISO(cur, 1);
        if (!cur) break;
    }
    return out;
}

function joinQueryParts(parts) {
    return parts.filter(Boolean).join('&');
}

function getFiltroHumanLabel() {
    if (filterType === 'mes' && selectedMonth) {
        return selectedMonth;
    }
    if (filterType === 'rango' && selectedDesde && selectedHasta) {
        if (selectedDesde === selectedHasta) {
            return getSingleDayHumanLabel(selectedDesde);
        }
        return `${formatDateHumanISO(selectedDesde)} → ${formatDateHumanISO(selectedHasta)}`;
    }
    return 'Últimos 7 días';
}

// Inicialización (espera a que CEDIS esté en el DOM si existe dashboard-cedis-sync.js)
document.addEventListener('DOMContentLoaded', () => {
    const page = document.body.dataset.page;
    initSidebarDesktopHover();

    const bootDashboardPage = () => {
        initCedisFilter(page);
        if (page === 'dashboard') {
            initDashboard();
        } else if (page === 'evidencias') {
            initEvidencias();
        } else if (page === 'unidades') {
            initUnidades();
        } else if (page === 'presupuestos') {
            initPresupuestos();
        } else if (page === 'faltantes') {
            initFaltantesPage();
        } else if (page === 'correcciones-km') {
            initCorreccionesKm();
        } else if (page === 'taller-gastos') {
            initTallerGastos();
        } else if (page === 'importar_gasolinera') {
            /* filtros CEDIS + UI; lógica principal en inline del PHP */
        }
    };

    let dieselBootOnce = false;
    const runBootOnce = () => {
        if (dieselBootOnce) return;
        dieselBootOnce = true;
        bootDashboardPage();
    };

    if (window.__dieselCedisReady) {
        runBootOnce();
    } else {
        document.addEventListener('diesel:cedis-ready', runBootOnce, { once: true });
        setTimeout(() => runBootOnce(), 4000);
    }
});

// === TALLER - GASTOS (dashboard interactivo) ===

let tgFilters = {
    anio: 0,
    mes: 0,
    categoria: '',
    rubro: '',
    descripcion: '',
    unidad: ''
};

let tgAutoYearApplied = false;

function initTallerGastos() {
    const anioSel = document.getElementById('tgAnio');
    const mesSel = document.getElementById('tgMes');

    if (anioSel && !anioSel.dataset.bound) {
        anioSel.dataset.bound = '1';
        anioSel.addEventListener('change', () => {
            tgFilters.anio = parseInt(String(anioSel.value || '0'), 10) || 0;
            cargarTallerGastosDashboard();
        });
    }

    if (mesSel && !mesSel.dataset.bound) {
        mesSel.dataset.bound = '1';
        mesSel.addEventListener('change', () => {
            tgFilters.mes = parseInt(String(mesSel.value || '0'), 10) || 0;
            cargarTallerGastosDashboard();
        });
    }

    cargarTallerGastosDashboard();
}

function tgEscapeHtml(s) {
    return String(s ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');
}

function tgFormatCompactMoney(num) {
    const n = Number(num);
    if (!Number.isFinite(n)) return '--';
    const abs = Math.abs(n);
    if (abs >= 1_000_000) {
        return `${(n / 1_000_000).toFixed(1)} M`;
    }
    if (abs >= 1_000) {
        return `${(n / 1_000).toFixed(1)} mil`;
    }
    return new Intl.NumberFormat('es-MX', { maximumFractionDigits: 0 }).format(n);
}

function tgFormatCurrency(num) {
    const n = Number(num);
    if (!Number.isFinite(n)) return '--';
    return new Intl.NumberFormat('es-MX', { style: 'currency', currency: 'MXN' }).format(n);
}

function tgGetAccentColor() {
    return tgCssVar('--accent', '#da1929');
}

function tgCssVar(name, fallback = '') {
    try {
        const v = getComputedStyle(document.documentElement).getPropertyValue(name).trim();
        return v || fallback;
    } catch (_) {
        return fallback;
    }
}

function tgColorWithAlpha(color, alpha) {
    const c = String(color || '').trim();
    if (!c) return c;

    // #rgb or #rrggbb
    if (c[0] === '#') {
        let hex = c.slice(1);
        if (hex.length === 3) {
            hex = hex.split('').map(ch => ch + ch).join('');
        }
        if (hex.length === 6) {
            const r = parseInt(hex.slice(0, 2), 16);
            const g = parseInt(hex.slice(2, 4), 16);
            const b = parseInt(hex.slice(4, 6), 16);
            if ([r, g, b].every(Number.isFinite)) {
                return `rgba(${r}, ${g}, ${b}, ${alpha})`;
            }
        }
        return c;
    }

    // rgb(...) / rgba(...)
    const m = c.match(/^rgba?\(\s*(\d+)\s*,\s*(\d+)\s*,\s*(\d+)(?:\s*,\s*([0-9.]+))?\s*\)$/i);
    if (m) {
        const r = parseInt(m[1], 10);
        const g = parseInt(m[2], 10);
        const b = parseInt(m[3], 10);
        if ([r, g, b].every(Number.isFinite)) {
            return `rgba(${r}, ${g}, ${b}, ${alpha})`;
        }
    }

    return c;
}

function tgSetActiveFiltersText() {
    const el = document.getElementById('tgActiveFilters');
    if (!el) return;

    const parts = [];
    if (tgFilters.categoria) parts.push(`Categoría: ${tgEscapeHtml(tgFilters.categoria)}`);
    if (tgFilters.rubro) parts.push(`Rubro: ${tgEscapeHtml(tgFilters.rubro)}`);
    if (tgFilters.descripcion) parts.push(`Descripción: ${tgEscapeHtml(tgFilters.descripcion)}`);
    if (tgFilters.unidad) parts.push(`Unidad: ${tgEscapeHtml(tgFilters.unidad)}`);

    el.innerHTML = parts.length ? parts.join('<br>') : '<span style="color: var(--text-tertiary);">Sin filtros</span>';
}

function updateTallerKPICards(data) {
    // Update Total General
    const totalEl = document.getElementById('tgStatsTotal');
    if (totalEl) {
        const grand = Number(data?.totals?.grand || 0);
        totalEl.textContent = tgFormatCompactMoney(grand);
    }

    // Update Mayor Gasto (highest single expense description)
    const majorEl = document.getElementById('tgStatsMajor');
    const majorLabelEl = document.getElementById('tgStatsMajorLabel');
    if (majorEl && majorLabelEl) {
        const descripciones = Array.isArray(data?.totals?.descripciones) ? data.totals.descripciones : [];
        if (descripciones.length) {
            const maxDesc = descripciones.reduce((prev, current) => 
                (Number(current.total || 0) > Number(prev.total || 0)) ? current : prev
            );
            majorEl.textContent = tgFormatCompactMoney(Number(maxDesc.total || 0));
            majorLabelEl.textContent = String(maxDesc.descripcion || '—');
        } else {
            majorEl.textContent = '$0.00';
            majorLabelEl.textContent = 'N/A';
        }
    }

    // Update Top Rubro (highest category by cost)
    const rubroValEl = document.getElementById('tgStatsRubroVal');
    const rubroLabelEl = document.getElementById('tgStatsRubroLabel');
    if (rubroValEl && rubroLabelEl) {
        const rubros = Array.isArray(data?.totals?.rubros) ? data.totals.rubros : [];
        if (rubros.length) {
            const maxRubro = rubros.reduce((prev, current) => 
                (Number(current.total || 0) > Number(prev.total || 0)) ? current : prev
            );
            rubroValEl.textContent = tgFormatCompactMoney(Number(maxRubro.total || 0));
            rubroLabelEl.textContent = String(maxRubro.rubro || '—');
        } else {
            rubroValEl.textContent = '$0.00';
            rubroLabelEl.textContent = 'N/A';
        }
    }

    // Update Semana Pico (peak week by cost)
    const weekEl = document.getElementById('tgStatsWeek');
    const weekLabelEl = document.getElementById('tgStatsWeekLabel');
    if (weekEl && weekLabelEl) {
        const semanas = Array.isArray(data?.totals?.semanas) ? data.totals.semanas : [];
        if (semanas.length) {
            const maxSemana = semanas.reduce((prev, current) => 
                (Number(current.total || 0) > Number(prev.total || 0)) ? current : prev
            );
            weekEl.textContent = tgFormatCompactMoney(Number(maxSemana.total || 0));
            const weekNum = String(maxSemana.semana || '—');
            weekLabelEl.textContent = `Semana ${weekNum}`;
        } else {
            weekEl.textContent = '$0.00';
            weekLabelEl.textContent = 'N/A';
        }
    }
}

async function cargarTallerGastosDashboard() {
    if (document.body?.dataset?.page !== 'taller-gastos') return;

    const descBody = document.getElementById('tgDescBody');
    const rubroBody = document.getElementById('tgRubroBody');
    const catList = document.getElementById('tgCategoriaList');
    const totalEl = document.getElementById('tgGrandTotal');
    const emptyEl = document.getElementById('tgEmpty');
    const anioSel = document.getElementById('tgAnio');

    if (descBody) {
        descBody.innerHTML = '<tr><td colspan="2" style="text-align:center; padding: 18px; color: var(--text-tertiary);">Cargando…</td></tr>';
    }
    if (rubroBody) {
        rubroBody.innerHTML = '<tr><td colspan="2" style="text-align:center; padding: 18px; color: var(--text-tertiary);">Cargando…</td></tr>';
    }
    if (catList) {
        catList.innerHTML = '<div style="padding: 10px 0; color: var(--text-tertiary);">Cargando…</div>';
    }
    if (totalEl) totalEl.textContent = '--';
    if (emptyEl) emptyEl.style.display = 'none';

    tgSetActiveFiltersText();

    try {
        const qs = joinQueryParts([
            getCedisParam(),
            `anio=${encodeURIComponent(String(tgFilters.anio || 0))}`,
            `mes=${encodeURIComponent(String(tgFilters.mes || 0))}`,
            tgFilters.categoria ? `categoria=${encodeURIComponent(tgFilters.categoria)}` : '',
            tgFilters.rubro ? `rubro=${encodeURIComponent(tgFilters.rubro)}` : '',
            tgFilters.descripcion ? `descripcion=${encodeURIComponent(tgFilters.descripcion)}` : '',
            tgFilters.unidad ? `unidad=${encodeURIComponent(tgFilters.unidad)}` : '',
            `_t=${Date.now()}`,
        ]);

        const res = await fetch('api/get_taller_gastos_dashboard.php?' + qs, {
            credentials: 'same-origin',
            cache: 'no-store'
        });
        const data = await res.json();
        if (!data || !data.success) throw new Error(data?.message || 'No se pudo cargar');

        // Years select
        if (anioSel && Array.isArray(data?.meta?.years)) {
            const years = data.meta.years;
            const current = tgFilters.anio || (parseInt(String(anioSel.value || '0'), 10) || 0);

            const opts = ['<option value="0">Todos</option>'];
            years.forEach((y) => {
                opts.push(`<option value="${tgEscapeHtml(y)}">${tgEscapeHtml(y)}</option>`);
            });
            anioSel.innerHTML = opts.join('');

            const yearSet = new Set(years.map((y) => String(y)));
            if (current && yearSet.has(String(current))) {
                tgFilters.anio = current;
                anioSel.value = String(current);
            } else {
                tgFilters.anio = 0;
                anioSel.value = '0';
            }

            // Default: año más reciente (una sola vez) + recargar con ese filtro
            if (!tgAutoYearApplied && tgFilters.anio === 0 && years.length) {
                tgAutoYearApplied = true;
                tgFilters.anio = Number(years[0]) || 0;
                anioSel.value = String(tgFilters.anio);
                await cargarTallerGastosDashboard();
                return;
            }
        }

        // Total
        const grand = Number(data?.totals?.grand || 0);
        if (totalEl) totalEl.textContent = tgFormatCompactMoney(grand);

        // Update KPI Stat Cards
        updateTallerKPICards(data);

        // Categorías
        if (catList) {
            const cats = Array.isArray(data?.totals?.categoria) ? data.totals.categoria : [];
            const sum = cats.reduce((acc, it) => acc + (Number(it.total) || 0), 0);

            const makeItem = (label, value, total, active) => {
                const t = tgFormatCompactMoney(total);
                return `
                    <button type="button" class="taller-filter-item ${active ? 'active' : ''}" data-value="${tgEscapeHtml(value)}">
                        <span>${tgEscapeHtml(label)}</span>
                        <span class="taller-filter-amount">${tgEscapeHtml(t)}</span>
                    </button>
                `;
            };

            const html = [
                makeItem('Todas', '', sum, !tgFilters.categoria),
                ...cats.map((c) => makeItem(String(c.categoria || '—'), String(c.categoria || ''), Number(c.total || 0), String(c.categoria || '') === tgFilters.categoria))
            ].join('');
            catList.innerHTML = html || '<div style="padding: 10px 0; color: var(--text-tertiary);">Sin datos</div>';

            catList.querySelectorAll('.taller-filter-item').forEach((btn) => {
                btn.addEventListener('click', () => {
                    const val = String(btn.dataset.value || '');
                    tgFilters.categoria = (tgFilters.categoria === val) ? '' : val;
                    cargarTallerGastosDashboard();
                });
            });
        }

        tgSetActiveFiltersText();

        // Tablas
        if (descBody) {
            const rows = Array.isArray(data?.totals?.descripciones) ? data.totals.descripciones : [];
            if (!rows.length) {
                descBody.innerHTML = '<tr><td colspan="2" style="text-align:center; padding: 18px; color: var(--text-tertiary);">Sin datos</td></tr>';
            } else {
                descBody.innerHTML = rows.map((r) => {
                    const label = String(r.descripcion || '—');
                    const total = Number(r.total || 0);
                    const active = (label === tgFilters.descripcion);
                    return `
                        <tr class="tg-click-row ${active ? 'active' : ''}" data-descripcion="${tgEscapeHtml(label)}" style="cursor:pointer;">
                            <td>${tgEscapeHtml(label)}</td>
                            <td style="text-align:right; white-space:nowrap;">${tgEscapeHtml(tgFormatCompactMoney(total))}</td>
                        </tr>
                    `;
                }).join('');

                descBody.querySelectorAll('tr.tg-click-row').forEach((tr) => {
                    tr.addEventListener('click', () => {
                        const val = String(tr.dataset.descripcion || '');
                        tgFilters.descripcion = (tgFilters.descripcion === val) ? '' : val;
                        cargarTallerGastosDashboard();
                    });
                });
            }
        }

        if (rubroBody) {
            const rows = Array.isArray(data?.totals?.rubros) ? data.totals.rubros : [];
            if (!rows.length) {
                rubroBody.innerHTML = '<tr><td colspan="2" style="text-align:center; padding: 18px; color: var(--text-tertiary);">Sin datos</td></tr>';
            } else {
                rubroBody.innerHTML = rows.map((r) => {
                    const label = String(r.rubro || '—');
                    const total = Number(r.total || 0);
                    const active = (label === tgFilters.rubro);
                    return `
                        <tr class="tg-click-row ${active ? 'active' : ''}" data-rubro="${tgEscapeHtml(label)}" style="cursor:pointer;">
                            <td>${tgEscapeHtml(label)}</td>
                            <td style="text-align:right; white-space:nowrap;">${tgEscapeHtml(tgFormatCompactMoney(total))}</td>
                        </tr>
                    `;
                }).join('');

                rubroBody.querySelectorAll('tr.tg-click-row').forEach((tr) => {
                    tr.addEventListener('click', () => {
                        const val = String(tr.dataset.rubro || '');
                        tgFilters.rubro = (tgFilters.rubro === val) ? '' : val;
                        cargarTallerGastosDashboard();
                    });
                });
            }
        }

        // Charts
        tgRenderSemanaChart(Array.isArray(data?.totals?.semanas) ? data.totals.semanas : []);
        tgRenderUnidadChart(Array.isArray(data?.totals?.unidades) ? data.totals.unidades : []);

        // Empty state
        const hasAny = grand > 0 || (Array.isArray(data?.totals?.descripciones) && data.totals.descripciones.length);
        if (emptyEl) emptyEl.style.display = hasAny ? 'none' : 'block';
    } catch (e) {
        debug.error('Error cargarTallerGastosDashboard:', e);
        if (descBody) descBody.innerHTML = '<tr><td colspan="2" style="text-align:center; padding: 18px; color: var(--danger);">Error</td></tr>';
        if (rubroBody) rubroBody.innerHTML = '<tr><td colspan="2" style="text-align:center; padding: 18px; color: var(--danger);">Error</td></tr>';
        if (catList) catList.innerHTML = '<div style="padding: 10px 0; color: var(--danger);">Error</div>';
        if (totalEl) totalEl.textContent = '--';
        if (emptyEl) emptyEl.style.display = 'block';
    }
}

function tgRenderSemanaChart(rows) {
    const canvas = document.getElementById('tgSemanaChart');
    if (!canvas) return;
    if (typeof Chart === 'undefined') return;

    canvas.height = 170;

    const labels = [];
    const values = [];
    (Array.isArray(rows) ? rows : []).forEach((r) => {
        const w = r.semana;
        if (w === null || w === undefined || w === '') return;
        labels.push(String(w));
        values.push(Number(r.total || 0));
    });

    const accent = tgGetAccentColor();
    const textTertiary = tgCssVar('--text-tertiary', '#6b7280');
    const gridColor = tgColorWithAlpha(textTertiary, 0.18);
    const fillColor = tgColorWithAlpha(accent, 0.12);
    if (chartsInstances.tgSemana) {
        chartsInstances.tgSemana.destroy();
        chartsInstances.tgSemana = null;
    }

    chartsInstances.tgSemana = new Chart(canvas.getContext('2d'), {
        type: 'line',
        data: {
            labels,
            datasets: [{
                label: 'Total',
                data: values,
                borderColor: accent,
                backgroundColor: fillColor,
                tension: 0.28,
                fill: true,
                pointRadius: 3,
                pointHoverRadius: 5,
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: { display: false },
                tooltip: {
                    callbacks: {
                        label: (ctx) => tgFormatCurrency(ctx.parsed.y)
                    }
                }
            },
            scales: {
                x: {
                    grid: { display: false },
                    ticks: { color: textTertiary }
                },
                y: {
                    grid: { color: gridColor },
                    ticks: {
                        color: textTertiary,
                        callback: (v) => tgFormatCompactMoney(v)
                    }
                }
            }
        }
    });
}

function tgRenderUnidadChart(rows) {
    const canvas = document.getElementById('tgUnidadChart');
    if (!canvas) return;
    if (typeof Chart === 'undefined') return;

    const labels = [];
    const values = [];
    (Array.isArray(rows) ? rows : []).forEach((r) => {
        const u = String(r.unidad || '').trim();
        if (!u) return;
        labels.push(u);
        values.push(Number(r.total || 0));
    });

    const accent = tgGetAccentColor();
    const textTertiary = tgCssVar('--text-tertiary', '#6b7280');
    const gridColor = tgColorWithAlpha(textTertiary, 0.18);
    const barDefault = tgColorWithAlpha(accent, 0.25);
    const barActive = tgColorWithAlpha(accent, 0.9);
    const colors = labels.map((l) => (tgFilters.unidad && l === tgFilters.unidad) ? barActive : barDefault);

    const desired = Math.min(520, Math.max(240, 70 + labels.length * 18));
    canvas.height = desired;

    if (chartsInstances.tgUnidad) {
        chartsInstances.tgUnidad.destroy();
        chartsInstances.tgUnidad = null;
    }

    chartsInstances.tgUnidad = new Chart(canvas.getContext('2d'), {
        type: 'bar',
        data: {
            labels,
            datasets: [{
                label: 'Total',
                data: values,
                backgroundColor: colors,
                borderRadius: 8,
                maxBarThickness: 18,
            }]
        },
        options: {
            indexAxis: 'y',
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: { display: false },
                tooltip: {
                    callbacks: {
                        label: (ctx) => tgFormatCurrency(ctx.parsed.x)
                    }
                }
            },
            onClick: (_evt, elements) => {
                if (!elements || !elements.length) return;
                const idx = elements[0].index;
                const unit = labels[idx];
                if (!unit) return;
                tgFilters.unidad = (tgFilters.unidad === unit) ? '' : unit;
                cargarTallerGastosDashboard();
            },
            scales: {
                x: {
                    grid: { color: gridColor },
                    ticks: {
                        color: textTertiary,
                        callback: (v) => tgFormatCompactMoney(v)
                    }
                },
                y: {
                    grid: { display: false },
                    ticks: { color: textTertiary }
                }
            }
        }
    });
}

async function tgImportTallerGastosCsv() {
    const fileInput = document.getElementById('tgCsvFile');
    const replaceEl = document.getElementById('tgReplaceAll');
    const msgEl = document.getElementById('tgImportMsg');
    if (!fileInput || !fileInput.files || !fileInput.files[0]) {
        if (msgEl) msgEl.textContent = 'Selecciona un CSV primero.';
        return;
    }

    const fd = new FormData();
    fd.append('archivo', fileInput.files[0]);
    fd.append('replace_all', (replaceEl && replaceEl.checked) ? '1' : '0');

    if (msgEl) msgEl.textContent = 'Importando…';

    try {
        const res = await fetch('api/import_taller_gastos_csv.php', {
            method: 'POST',
            credentials: 'same-origin',
            body: fd
        });
        const out = await res.json();
        if (!out || !out.success) throw new Error(out?.message || 'No se pudo importar');
        if (msgEl) msgEl.textContent = `OK. Insertados: ${out.inserted ?? 0}, omitidos: ${out.skipped ?? 0}`;
        await cargarTallerGastosDashboard();
    } catch (e) {
        debug.error('tgImportTallerGastosCsv:', e);
        if (msgEl) msgEl.textContent = 'Error al importar.';
    }
}

function initDashboard() {
    initMonthPicker();

    const tipoSel = document.getElementById('tipoUnidadFilter');
    if (tipoSel) {
        selectedTipoUnidad = tipoSel.value || 'venta';
        tipoSel.addEventListener('change', () => {
            selectedTipoUnidad = tipoSel.value || 'venta';
            cargarDatos();
        });
    }

    // Aplicar siempre el filtro de semana por defecto para que coincida con el botón UI
    aplicarFiltroRapido('esta-semana');
}

function initFaltantesPage() {
    initMonthPicker();

    // Preparar ordenamiento por encabezados (Fecha/Ruta/Unidad/Vendedor/Combustible)
    ensureFaltantesSortHeader();

    const tipoSel = document.getElementById('tipoUnidadFilter');
    if (tipoSel) {
        selectedTipoUnidad = tipoSel.value || 'venta';
        tipoSel.addEventListener('change', () => {
            selectedTipoUnidad = tipoSel.value || 'venta';
            cargarDatos();
        });
    }

    if (!selectedDesde || !selectedHasta) {
        aplicarFiltroRapido('esta-semana');
        return;
    }
    cargarDatos();
}

function getFaltantesTbodyEl() {
    return document.getElementById('faltantesPageTable') || document.getElementById('faltantesTable');
}

function getFaltantesSortState() {
    if (!window.faltantesSortState) {
        window.faltantesSortState = { key: null, dir: 'asc' };
    }
    return window.faltantesSortState;
}

function normalizeSortString(val) {
    return String(val ?? '').trim();
}

function compareSmart(a, b) {
    const sa = normalizeSortString(a);
    const sb = normalizeSortString(b);
    return sa.localeCompare(sb, 'es-MX', { numeric: true, sensitivity: 'base' });
}

function sortFaltantesRows(rows) {
    const state = getFaltantesSortState();
    const key = state.key;
    const dirMul = state.dir === 'desc' ? -1 : 1;
    if (!key) return rows;

    const arr = Array.isArray(rows) ? rows.slice() : [];
    arr.sort((ra, rb) => {
        let va = '';
        let vb = '';
        switch (key) {
            case 'fecha':
                va = ra?.fecha || '';
                vb = rb?.fecha || '';
                break;
            case 'ruta':
                va = ra?.ruta || '';
                vb = rb?.ruta || '';
                break;
            case 'unidad':
                va = ra?.numero_unidad_real || ra?.numero_unidad || '';
                vb = rb?.numero_unidad_real || rb?.numero_unidad || '';
                break;
            case 'vendedor':
                va = ra?.vendedor || '';
                vb = rb?.vendedor || '';
                break;
            case 'combustible':
                va = ra?.tipo_combustible || '';
                vb = rb?.tipo_combustible || '';
                break;
            default:
                va = '';
                vb = '';
        }
        const c = compareSmart(va, vb);
        if (c !== 0) return c * dirMul;
        // desempate consistente
        const c2 = compareSmart(ra?.ruta || '', rb?.ruta || '');
        if (c2 !== 0) return c2;
        return compareSmart(ra?.numero_unidad || '', rb?.numero_unidad || '');
    });
    return arr;
}

function updateFaltantesSortIndicators() {
    const tbody = getFaltantesTbodyEl();
    const table = tbody ? tbody.closest('table') : document.querySelector('table.data-table');
    const thead = table ? table.querySelector('thead') : null;
    if (!thead) return;

    const state = getFaltantesSortState();
    thead.querySelectorAll('th.faltantes-sortable').forEach(th => {
        const k = th.getAttribute('data-sort') || '';
        if (state.key && k === state.key) {
            th.setAttribute('data-sort-dir', state.dir);
            th.classList.add('active');
        } else {
            th.removeAttribute('data-sort-dir');
            th.classList.remove('active');
        }
    });
}

function ensureFaltantesSortHeader() {
    const tbody = getFaltantesTbodyEl();
    const table = tbody ? tbody.closest('table') : document.querySelector('table.data-table');
    if (!table) return;
    const thead = table.querySelector('thead');
    if (!thead) return;
    if (thead.dataset.faltantesSortBound === '1') return;

    const ths = thead.querySelectorAll('tr th');
    if (!ths || ths.length < 6) return;

    const mapping = [
        { idx: 0, key: 'fecha' },
        { idx: 1, key: 'ruta' },
        { idx: 2, key: 'unidad' },
        { idx: 3, key: 'vendedor' },
        { idx: 4, key: 'combustible' }
    ];

    mapping.forEach(m => {
        const th = ths[m.idx];
        if (!th) return;
        th.classList.add('faltantes-sortable');
        th.setAttribute('data-sort', m.key);
        th.style.userSelect = 'none';
        th.addEventListener('click', () => {
            const state = getFaltantesSortState();
            if (state.key === m.key) {
                state.dir = (state.dir === 'asc') ? 'desc' : 'asc';
            } else {
                state.key = m.key;
                state.dir = 'asc';
            }
            updateFaltantesSortIndicators();
            renderFaltantesFromStoredData();
        });
    });

    thead.dataset.faltantesSortBound = '1';
    updateFaltantesSortIndicators();
}

function buildFaltantesRowHtml(u) {
    return `
        <tr>
            <td><strong>${escapeHtml(u.fecha || '')}</strong></td>
            <td><strong>${escapeHtml(u.ruta || '-')}</strong></td>
            <td>${escapeHtml(u.numero_unidad || '-')}</td>
            <td>${escapeHtml(u.vendedor || '-')}</td>
            <td><span class="badge badge-${u.tipo_combustible === 'Diesel' ? 'info' : 'warning'}">${escapeHtml(u.tipo_combustible || '-')}</span></td>
            <td>
                ${puedeCapturarEnDashboard()
                    ? `
                        <div style="display:flex; gap:8px; justify-content:flex-end; flex-wrap:wrap;">
                            <button class="btn-primary" type="button" onclick="event.stopPropagation(); iniciarCapturaFaltante(${u.id}, '${escapeJs(u.numero_unidad)}', '${escapeJs(u.tipo_combustible || '')}', '${escapeJs(u.fecha || '')}')">Registrar carga</button>
                            <button class="btn-secondary" type="button" onclick="event.stopPropagation(); marcarNoCargo(${u.id}, '${escapeJs(u.fecha || '')}', '${escapeJs(u.numero_unidad || '')}', '${escapeJs(u.ruta || '')}')">No cargó</button>
                        </div>
                    `
                    : '-'
                }
            </td>
        </tr>
    `;
}

function renderFaltantesFromStoredData() {
    const tbody = getFaltantesTbodyEl();
    if (!tbody) return;

    const allRows = window.faltantesData || [];
    if (!allRows.length) {
        const msg = window.faltantesEmptyMessage || '✓ No hay faltantes';
        tbody.innerHTML = `<tr><td colspan="6" class="loading-cell"><div style="color: #059669; font-weight: 500;">${msg}</div></td></tr>`;
        return;
    }

    const sorted = sortFaltantesRows(allRows);
    tbody.innerHTML = sorted.map(buildFaltantesRowHtml).join('');
}

function initPresupuestos() {
    initWeekPickerPresupuestos();
    initPresupuestosModalClose();
    cargarRutasPresupuesto();
    cargarDatos();
}

// === CORRECCIONES DE KILOMETRAJE (RUTAS ANÓMALAS) ===

let correccionesKmRutaSeleccionada = '';
let correccionesTipoSeleccionado = 'rendimiento';

function initCorreccionesKm() {
    const tipoSel = document.getElementById('correccionesTipo');
    const umbralPrecio = document.getElementById('correccionesUmbralPrecio');
    const subtitle = document.getElementById('correccionesSubtitle');

    initCorreccionesKmModalClose();

    if (tipoSel) {
        correccionesTipoSeleccionado = String(tipoSel.value || 'rendimiento');
        const syncUi = () => {
            correccionesTipoSeleccionado = String(tipoSel.value || 'rendimiento');
            if (umbralPrecio) umbralPrecio.style.display = (correccionesTipoSeleccionado === 'ingreso') ? 'block' : 'none';
            if (subtitle) {
                subtitle.textContent = (correccionesTipoSeleccionado === 'ingreso')
                    ? 'Rutas con precio/L alto (exceso de ingreso)'
                    : 'Rutas con km/L anómalos (Venta > 5, Utilitaria > 15)';
            }
        };
        syncUi();
        tipoSel.addEventListener('change', async () => {
            syncUi();
            limpiarDetalleCorreccionKm();
            await cargarCorreccionesKm();
        });
    }

    if (umbralPrecio && !umbralPrecio.dataset.bound) {
        umbralPrecio.dataset.bound = '1';
        umbralPrecio.addEventListener('change', async () => {
            if (correccionesTipoSeleccionado !== 'ingreso') return;
            limpiarDetalleCorreccionKm();
            await cargarCorreccionesKm();
        });
    }

    cargarCorreccionesKm();
}

function openCorreccionesDetalleModal() {
    const modal = document.getElementById('anomaliaDetalleModal');
    if (!modal) return;
    modal.style.display = 'flex';
    modal.classList.add('active');
    setModalOpenState(true);
}

function closeCorreccionesDetalleModal() {
    const modal = document.getElementById('anomaliaDetalleModal');
    if (!modal) return;
    modal.style.display = 'none';
    modal.classList.remove('active');
    setModalOpenState(false);
}

function cerrarModalCorreccionKm() {
    limpiarDetalleCorreccionKm();
}

function initCorreccionesKmModalClose() {
    const modal = document.getElementById('anomaliaDetalleModal');
    if (!modal || modal.dataset.bound) return;
    modal.dataset.bound = '1';

    modal.addEventListener('click', (e) => {
        if (e.target === modal) limpiarDetalleCorreccionKm();
    });

    const closeBtn = modal.querySelector('.modal-close');
    if (closeBtn) {
        closeBtn.addEventListener('click', (e) => {
            e.preventDefault();
            e.stopPropagation();
            limpiarDetalleCorreccionKm();
        });
    }
}

function limpiarDetalleCorreccionKm() {
    correccionesKmRutaSeleccionada = '';
    closeCorreccionesDetalleModal();
    const body = document.getElementById('anomaliaDetalleBody');
    if (body) body.innerHTML = '';
}

async function cargarCorreccionesKm() {
    const cardsEl = document.getElementById('anomaliasCards');
    const badgeEl = document.getElementById('anomaliasBadge');
    const emptyEl = document.getElementById('anomaliasEmpty');
    const umbralPrecio = document.getElementById('correccionesUmbralPrecio');
    if (!cardsEl) return;

    cardsEl.innerHTML = '';
    if (emptyEl) emptyEl.style.display = 'none';
    if (badgeEl) badgeEl.textContent = 'Cargando…';

    try {
        const tipo = correccionesTipoSeleccionado || 'rendimiento';
        let url = 'api/get_rutas_anomalias.php?' + joinQueryParts([getCedisParam(), `_t=${Date.now()}`]);
        if (tipo === 'ingreso') {
            const umbral = Math.max(0, parseFloat(String(umbralPrecio?.value || '30')) || 30);
            url = 'api/get_rutas_exceso_ingreso.php?' + joinQueryParts([
                'umbral_precio=' + encodeURIComponent(String(umbral)),
                getCedisParam(),
                `_t=${Date.now()}`
            ]);
        }

        const res = await fetch(url, {
            credentials: 'same-origin',
            cache: 'no-store'
        });
        const data = await res.json();
        if (!data || !data.success) {
            throw new Error(data?.message || 'No se pudieron cargar anomalias');
        }

        const rutas = Array.isArray(data.rutas) ? data.rutas : [];
        if (badgeEl) badgeEl.textContent = `${rutas.length} ruta(s)`;

        if (!rutas.length) {
            if (emptyEl) emptyEl.style.display = 'block';
            limpiarDetalleCorreccionKm();
            return;
        }

        rutas.forEach((r) => {
            const ruta = (r.ruta ?? '').toString();
            const tipo = correccionesTipoSeleccionado || 'rendimiento';
            const maxR = Number(r.max_rendimiento);
            const maxP = Number(r.max_precio);
            const total = Number(r.total_anomalias);
            const totalEx = Number(r.total_excesos);

            const card = document.createElement('div');
            card.className = 'kpi-card';
            card.style.cursor = 'pointer';
            card.dataset.ruta = ruta;

            const content = document.createElement('div');
            content.className = 'kpi-content';

            const label = document.createElement('div');
            label.className = 'kpi-label';
            label.textContent = `Ruta ${ruta}`;

            const value = document.createElement('div');
            value.className = 'kpi-value';
            if (tipo === 'ingreso') {
                value.textContent = Number.isFinite(maxP) ? `$${maxP.toFixed(2)}/L` : '--';
            } else {
                value.textContent = Number.isFinite(maxR) ? `${maxR.toFixed(2)} km/L` : '--';
            }

            const change = document.createElement('div');
            change.className = 'kpi-change neutral';
            if (tipo === 'ingreso') {
                change.textContent = Number.isFinite(totalEx) ? `${totalEx} carga(s) con exceso` : '';
            } else {
                change.textContent = Number.isFinite(total) ? `${total} carga(s) anómala(s)` : '';
            }

            content.appendChild(label);
            content.appendChild(value);
            content.appendChild(change);
            card.appendChild(content);

            card.addEventListener('click', () => {
                cargarDetalleCorreccionKm(ruta);
            });

            cardsEl.appendChild(card);
        });

        // Si había una ruta seleccionada, refrescar su detalle
        if (correccionesKmRutaSeleccionada) {
            const exists = rutas.some(x => (x.ruta ?? '').toString() === correccionesKmRutaSeleccionada);
            if (exists) {
                await cargarDetalleCorreccionKm(correccionesKmRutaSeleccionada);
            } else {
                limpiarDetalleCorreccionKm();
            }
        }
    } catch (err) {
        debug.error(err);
        if (badgeEl) badgeEl.textContent = 'Error';
        if (emptyEl) {
            emptyEl.style.display = 'block';
            emptyEl.textContent = 'No se pudo cargar el listado de correcciones.';
        }
    }
}

async function cargarDetalleCorreccionKm(ruta) {
    const modal = document.getElementById('anomaliaDetalleModal');
    const title = document.getElementById('anomaliaDetalleTitulo');
    const subtitle = document.getElementById('anomaliaDetalleSubtitulo');
    const body = document.getElementById('anomaliaDetalleBody');
    const umbralPrecio = document.getElementById('correccionesUmbralPrecio');

    if (!modal || !body) return;
    correccionesKmRutaSeleccionada = ruta;

    openCorreccionesDetalleModal();
    if (title) title.textContent = `Detalle - Ruta ${ruta}`;
    if (subtitle) subtitle.textContent = '';
    body.innerHTML = '<div style="color: var(--text-secondary);">Cargando detalle…</div>';

    try {
        const tipo = correccionesTipoSeleccionado || 'rendimiento';
        let url = 'api/get_anomalia_ruta_detalle.php?' + joinQueryParts([
            'ruta=' + encodeURIComponent(ruta),
            getCedisParam(),
            `_t=${Date.now()}`
        ]);
        if (tipo === 'ingreso') {
            const umbral = Math.max(0, parseFloat(String(umbralPrecio?.value || '30')) || 30);
            url = 'api/get_exceso_ingreso_ruta_detalle.php?' + joinQueryParts([
                'ruta=' + encodeURIComponent(ruta),
                'umbral_precio=' + encodeURIComponent(String(umbral)),
                getCedisParam(),
                `_t=${Date.now()}`
            ]);
        }

        const res = await fetch(url, {
            credentials: 'same-origin',
            cache: 'no-store'
        });

        const raw = await res.text();
        let data;
        try {
            data = JSON.parse(raw);
        } catch {
            throw new Error('Respuesta no-JSON del servidor (posible error PHP).');
        }

        if (!data || !data.success) {
            throw new Error(data?.message || 'No se pudo cargar el detalle');
        }

        const actual = data.actual;
        const anterior = data.anterior;
        if (!actual) {
            body.innerHTML = '<div style="color: var(--text-secondary);">No se encontró una carga anómala para esta ruta.</div>';
            return;
        }

        const fotoTicketActual = actual.foto_ticket ? ('../uploads/tickets/' + actual.foto_ticket) : '';
        const fotoOdoActual = actual.foto_odometro ? ('../uploads/odometros/' + actual.foto_odometro) : '';
        const fotoTicketAnt = anterior?.foto_ticket ? ('../uploads/tickets/' + anterior.foto_ticket) : '';
        const fotoOdoAnt = anterior?.foto_odometro ? ('../uploads/odometros/' + anterior.foto_odometro) : '';

        const kmActual = Number(actual.kilometraje_actual);
        const kmAnteriorCalc = Number(actual.kilometraje_anterior);
        const kmAnteriorReal = anterior ? Number(anterior.kilometraje_actual) : NaN;
        const rendimiento = Number(actual.rendimiento);
        const difKm = Number(actual.diferencia_km);

        const litrosAct = Number(actual.litros_cargados);
        const precioAct = Number(actual.precio_litro);
        const totalAct = Number(actual.total_pagado);
        const fechaAct = (actual.fecha_carga || actual.fecha_operativa || '') + '';

        const toDateTimeLocal = (s) => {
            if (!s) return '';
            const t = String(s).replace('T', ' ').trim();
            // "YYYY-MM-DD HH:MM:SS" -> "YYYY-MM-DDTHH:MM"
            const m = t.match(/^(\d{4}-\d{2}-\d{2})[\sT](\d{2}:\d{2})/);
            return m ? `${m[1]}T${m[2]}` : '';
        };

        const bloqueFotos = (label, ticketUrl, odoUrl) => {
            const ticketHtml = ticketUrl
                ? `<a href="${ticketUrl}" target="_blank" rel="noopener"><img src="${ticketUrl}" alt="${label} ticket" style="width: 100%; max-width: 260px; border-radius: var(--radius-md); border: 1px solid var(--border-color);" /></a>`
                : `<div style="color: var(--text-secondary);">Sin foto de ticket</div>`;
            const odoHtml = odoUrl
                ? `<a href="${odoUrl}" target="_blank" rel="noopener"><img src="${odoUrl}" alt="${label} odómetro" style="width: 100%; max-width: 260px; border-radius: var(--radius-md); border: 1px solid var(--border-color);" /></a>`
                : `<div style="color: var(--text-secondary);">Sin foto de odómetro</div>`;
            return `
                <div class="correcciones-fotos-grid">
                    <div>${ticketHtml}</div>
                    <div>${odoHtml}</div>
                </div>
            `;
        };

        const bloqueKm = (tipo === 'rendimiento') ? `
            <div class="correcciones-two-col">
                <div>
                    <label style="display:block; font-size: 12px; color: var(--text-secondary); margin-bottom: 6px;">Kilometraje carga actual</label>
                    <input id="corrKmActual" class="range-input" type="number" inputmode="numeric" value="${Number.isFinite(kmActual) ? kmActual : ''}" />
                    <div style="margin-top: 6px; font-size: 12px; color: var(--text-tertiary);">(Este es el KM que normalmente se corrige)</div>
                </div>
                <div>
                    <label style="display:block; font-size: 12px; color: var(--text-secondary); margin-bottom: 6px;">Kilometraje carga anterior</label>
                    <input id="corrKmAnterior" class="range-input" type="number" inputmode="numeric" value="${Number.isFinite(kmAnteriorReal) ? kmAnteriorReal : ''}" ${anterior ? '' : 'disabled'} />
                    <div style="margin-top: 6px; font-size: 12px; color: var(--text-tertiary);">KM anterior calculado en esta carga: ${Number.isFinite(kmAnteriorCalc) ? kmAnteriorCalc : '--'}</div>
                </div>
            </div>

            <div style="margin-top: 14px; display:flex; gap: 10px; align-items:center;">
                <button class="btn-primary" id="btnGuardarCorreccionKm">Guardar corrección y recalcular</button>
                <div id="corrKmMsg" style="font-size: 13px; color: var(--text-secondary);"></div>
            </div>
        ` : '';

        body.innerHTML = `
            <div class="correcciones-detalle-grid">
                <div>
                    <div style="color: var(--text-secondary); font-size: 13px; margin-bottom: 8px;">Unidad: <strong style="color: var(--text-primary);">${actual.numero_unidad ?? '--'}</strong> · Vendedor: <strong style="color: var(--text-primary);">${actual.vendedor ?? '--'}</strong> · Tipo: <strong style="color: var(--text-primary);">${actual.tipo_unidad ?? '--'}</strong></div>
                    <div style="color: var(--text-secondary); font-size: 13px; margin-bottom: 12px;">
                        ${tipo === 'rendimiento'
                            ? `Rendimiento actual: <strong style="color: var(--text-primary);">${Number.isFinite(rendimiento) ? rendimiento.toFixed(2) : '--'} km/L</strong> · Dif Km: <strong style="color: var(--text-primary);">${Number.isFinite(difKm) ? difKm.toFixed(0) : '--'}</strong>`
                            : `Precio/L: <strong style="color: var(--text-primary);">${Number.isFinite(precioAct) ? ('$' + precioAct.toFixed(2) + '/L') : '--'}</strong> · Litros: <strong style="color: var(--text-primary);">${Number.isFinite(litrosAct) ? litrosAct.toFixed(2) : '--'}</strong> · Total: <strong style="color: var(--text-primary);">${Number.isFinite(totalAct) ? ('$' + totalAct.toFixed(2)) : '--'}</strong>`
                        }
                    </div>

                    ${bloqueKm}

                    <div style="margin-top: 18px; padding-top: 14px; border-top: 1px solid var(--border-color);">
                        <div style="font-weight: 600; margin-bottom: 10px;">Editar datos de la carga</div>
                        <div class="correcciones-form-grid">
                            <div>
                                <label style="display:block; font-size: 12px; color: var(--text-secondary); margin-bottom: 6px;">Fecha de la carga</label>
                                <input id="corrFechaCarga" class="range-input" type="datetime-local" value="${escapeHtml(toDateTimeLocal(fechaAct))}" />
                            </div>
                            <div>
                                <label style="display:block; font-size: 12px; color: var(--text-secondary); margin-bottom: 6px;">Número de unidad</label>
                                <input id="corrNumeroUnidad" class="range-input" type="text" value="${escapeHtml(String(actual.numero_unidad ?? ''))}" />
                            </div>
                            <div>
                                <label style="display:block; font-size: 12px; color: var(--text-secondary); margin-bottom: 6px;">Litros cargados</label>
                                <input id="corrLitros" class="range-input" type="number" step="0.01" min="0" value="${Number.isFinite(litrosAct) ? litrosAct : ''}" />
                            </div>
                            <div>
                                <label style="display:block; font-size: 12px; color: var(--text-secondary); margin-bottom: 6px;">Precio por litro</label>
                                <input id="corrPrecio" class="range-input" type="number" step="0.01" min="0" value="${Number.isFinite(precioAct) ? precioAct : ''}" />
                            </div>
                            <div>
                                <label style="display:block; font-size: 12px; color: var(--text-secondary); margin-bottom: 6px;">Total pagado</label>
                                <input id="corrTotal" class="range-input" type="number" step="0.01" min="0" value="${Number.isFinite(totalAct) ? totalAct : ''}" />
                            </div>
                            <div style="display:flex; align-items:end; gap: 10px;">
                                <button class="btn-secondary" id="btnGuardarCorreccionCarga">Guardar datos de carga</button>
                                <div id="corrCargaMsg" style="font-size: 13px; color: var(--text-secondary);"></div>
                            </div>
                        </div>
                        <div style="margin-top: 6px; font-size: 12px; color: var(--text-tertiary);">Tip: si cambias unidad o fecha, se recalcula la secuencia de km de la(s) unidad(es).</div>
                    </div>
                </div>

                <div>
                    <div style="font-size: 13px; color: var(--text-secondary); margin-bottom: 10px;">Fotos carga actual</div>
                    ${bloqueFotos('Actual', fotoTicketActual, fotoOdoActual)}

                    <div style="font-size: 13px; color: var(--text-secondary); margin: 14px 0 10px;">Fotos carga anterior</div>
                    ${bloqueFotos('Anterior', fotoTicketAnt, fotoOdoAnt)}
                </div>
            </div>
        `;

        const btn = document.getElementById('btnGuardarCorreccionKm');
        const msg = document.getElementById('corrKmMsg');
        if (btn && tipo === 'rendimiento') {
            btn.addEventListener('click', async () => {
                const inputKmAct = document.getElementById('corrKmActual');
                const inputKmAnt = document.getElementById('corrKmAnterior');

                const nuevoAct = inputKmAct ? Number(inputKmAct.value) : NaN;
                const nuevoAnt = inputKmAnt && !inputKmAnt.disabled ? Number(inputKmAnt.value) : NaN;

                if (!Number.isFinite(nuevoAct) || nuevoAct <= 0) {
                    if (msg) msg.textContent = 'Kilometraje actual inválido.';
                    return;
                }

                if (inputKmAnt && !inputKmAnt.disabled) {
                    if (!Number.isFinite(nuevoAnt) || nuevoAnt <= 0) {
                        if (msg) msg.textContent = 'Kilometraje anterior inválido.';
                        return;
                    }
                }

                btn.disabled = true;
                btn.textContent = 'Guardando…';
                if (msg) msg.textContent = '';

                try {
                    const payload = {
                        carga_actual_id: Number(actual.id),
                        kilometraje_actual: Math.trunc(nuevoAct)
                    };

                    if (anterior && inputKmAnt && !inputKmAnt.disabled) {
                        payload.carga_anterior_id = Number(anterior.id);
                        payload.kilometraje_anterior = Math.trunc(nuevoAnt);
                    }

                    const resp = await fetch('api/corregir_kilometrajes.php', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json' },
                        credentials: 'same-origin',
                        body: JSON.stringify(payload)
                    });
                    const out = await resp.json();
                    if (!out || !out.success) {
                        throw new Error(out?.message || 'No se pudo guardar');
                    }

                    if (msg) msg.textContent = 'Corrección aplicada. Recalculado listo.';
                    await cargarCorreccionesKm();
                    // Refrescar detalle (si sigue existiendo)
                    await cargarDetalleCorreccionKm(ruta);
                } catch (e) {
                    debug.error(e);
                    if (msg) msg.textContent = 'Error al guardar: ' + (e?.message || '');
                } finally {
                    btn.disabled = false;
                    btn.textContent = 'Guardar corrección y recalcular';
                }
            });
        }

        // Guardar campos de carga
        const btnCarga = document.getElementById('btnGuardarCorreccionCarga');
        const msgCarga = document.getElementById('corrCargaMsg');
        const inFecha = document.getElementById('corrFechaCarga');
        const inUnidad = document.getElementById('corrNumeroUnidad');
        const inLitros = document.getElementById('corrLitros');
        const inPrecio = document.getElementById('corrPrecio');
        const inTotal = document.getElementById('corrTotal');

        const syncTotal = () => {
            if (!inLitros || !inPrecio || !inTotal) return;
            const l = Number(inLitros.value);
            const p = Number(inPrecio.value);
            if (Number.isFinite(l) && l > 0 && Number.isFinite(p) && p > 0) {
                const t = l * p;
                // solo auto-ajustar si el usuario no está editando total a propósito
                if (document.activeElement !== inTotal) {
                    inTotal.value = t.toFixed(2);
                }
            }
        };

        if (inLitros) inLitros.addEventListener('input', syncTotal);
        if (inPrecio) inPrecio.addEventListener('input', syncTotal);

        if (btnCarga) {
            btnCarga.addEventListener('click', async () => {
                const fecha = inFecha ? String(inFecha.value || '').trim() : '';
                const numU = inUnidad ? String(inUnidad.value || '').trim() : '';
                const litros = inLitros ? Number(inLitros.value) : NaN;
                const precio = inPrecio ? Number(inPrecio.value) : NaN;
                const total = inTotal ? Number(inTotal.value) : NaN;

                if (!fecha) {
                    if (msgCarga) msgCarga.textContent = 'Fecha inválida.';
                    return;
                }
                if (!numU) {
                    if (msgCarga) msgCarga.textContent = 'Número de unidad requerido.';
                    return;
                }
                if (!Number.isFinite(litros) || litros <= 0) {
                    if (msgCarga) msgCarga.textContent = 'Litros inválidos.';
                    return;
                }
                if (!Number.isFinite(precio) || precio <= 0) {
                    if (msgCarga) msgCarga.textContent = 'Precio/L inválido.';
                    return;
                }
                if (!Number.isFinite(total) || total <= 0) {
                    if (msgCarga) msgCarga.textContent = 'Total inválido.';
                    return;
                }

                btnCarga.disabled = true;
                btnCarga.textContent = 'Guardando…';
                if (msgCarga) msgCarga.textContent = '';

                try {
                    const payload = {
                        carga_id: Number(actual.id),
                        fecha_carga: fecha,
                        numero_unidad: numU,
                        litros_cargados: Number(litros.toFixed(2)),
                        precio_litro: Number(precio.toFixed(2)),
                        total_pagado: Number(total.toFixed(2)),
                    };

                    const resp = await fetch('api/corregir_carga_campos.php', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json' },
                        credentials: 'same-origin',
                        body: JSON.stringify(payload)
                    });
                    const out = await resp.json();
                    if (!out || !out.success) {
                        throw new Error(out?.message || 'No se pudo guardar');
                    }

                    if (msgCarga) msgCarga.textContent = out.recalculo ? 'Guardado. Se recalculó la unidad.' : 'Guardado.';
                    await cargarCorreccionesKm();
                    await cargarDetalleCorreccionKm(ruta);
                } catch (e) {
                    debug.error(e);
                    if (msgCarga) msgCarga.textContent = 'Error al guardar: ' + (e?.message || '');
                } finally {
                    btnCarga.disabled = false;
                    btnCarga.textContent = 'Guardar datos de carga';
                }
            });
        }
    } catch (err) {
        debug.error(err);
        body.innerHTML = '<div style="color: var(--text-secondary);">No se pudo cargar el detalle: ' + String(err?.message || '') + '</div>';
    }
}

function getPresupuestoSemanaInputs() {
    const arr = [];
    for (let i = 0; i < 6; i++) {
        const el = document.getElementById(`presLitros${i}`);
        if (el) arr.push(el);
    }
    return arr;
}

async function cargarRutasPresupuesto() {
    const rutaSel = document.getElementById('presRutaSelect');
    if (!rutaSel) return;

    try {
        // Fallbacks por si el dashboard se sirve desde otra base URL
        const paths = ['api/get_rutas.php', 'dashboard/api/get_rutas.php', '../dashboard/api/get_rutas.php'];
        let data = null;
        let lastErr = null;
        for (const p of paths) {
            try {
                const qs = joinQueryParts([getCedisParam(), `_t=${Date.now()}`]);
                const url = p + (p.includes('?') ? '&' : '?') + qs;
                const res = await fetch(url, { credentials: 'same-origin', cache: 'no-store' });
                data = await res.json();
                if (data && typeof data === 'object') break;
            } catch (e) {
                lastErr = e;
            }
        }
        if (!data) throw lastErr || new Error('No se pudo cargar rutas');
        if (!data.success) {
            rutaSel.innerHTML = '<option value="">Error al cargar rutas</option>';
            return;
        }

        const rutas = data.rutas || [];
        if (!rutas.length) {
            rutaSel.innerHTML = '<option value="">Sin rutas</option>';
            return;
        }

        rutaSel.innerHTML = ['<option value="">Selecciona una ruta</option>', ...rutas.map(r => `<option value="${escapeHtml(String(r))}">${escapeHtml(String(r))}</option>`)].join('');
    } catch (e) {
        debug.error('Error cargar rutas presupuesto:', e);
        rutaSel.innerHTML = '<option value="">Error al cargar rutas</option>';
    }
}

async function cargarPresupuestosRuta() {
    try {
        const qs = joinQueryParts([`_t=${Date.now()}`]);
        const res = await fetch('api/get_presupuestos_ruta_semanal.php?' + qs, { credentials: 'same-origin', cache: 'no-store' });
        const data = await res.json();

        // cache para editor
        presupuestosRutaCache = Array.isArray(data.presupuestos) ? data.presupuestos : [];

        if (!data.success) {
            debug.warn('cargarPresupuestosRuta:', data.message || 'Error al cargar presupuestos');
            presupuestosRutaCache = [];
        }
    } catch (e) {
        debug.error('Error cargar presupuestos:', e);
        presupuestosRutaCache = [];
    }
}

function syncEditorSemanaFromCache() {
    const rutaSel = document.getElementById('presRutaSelect');
    if (!rutaSel) return;
    const ruta = String(rutaSel.value || '').trim();

    const inputs = getPresupuestoSemanaInputs();
    if (!inputs.length) return;

    // limpiar si no hay ruta
    if (!ruta) {
        for (const el of inputs) el.value = '';
        return;
    }

    for (let dia = 0; dia < 6; dia++) {
        const el = document.getElementById(`presLitros${dia}`);
        if (!el) continue;
        const found = (presupuestosRutaCache || []).find(p => String(p.ruta || '').trim() === ruta && Number(p.dia_semana) === dia && Number(p.activo) === 1);
        if (!found) {
            el.value = '';
            continue;
        }
        const litros = Number(found.litros_presupuesto);
        el.value = Number.isFinite(litros) ? String(litros) : '';
    }
}

function limpiarFormularioPresupuestoSemana() {
    const inputs = getPresupuestoSemanaInputs();
    for (const el of inputs) el.value = '';
}

async function guardarPresupuestoSemanaSeleccionada() {
    const rutaSel = document.getElementById('presRutaSelect');
    if (!rutaSel) return;
    const ruta = String(rutaSel.value || '').trim();
    if (!ruta) {
        alert('Selecciona una ruta');
        return;
    }

    const litros_por_dia = {};
    for (let dia = 0; dia < 6; dia++) {
        const el = document.getElementById(`presLitros${dia}`);
        if (!el) continue;
        const raw = String(el.value ?? '').trim();
        if (raw === '') continue;
        const num = Number(raw);
        if (!Number.isFinite(num) || num < 0) {
            alert('Hay litros inválidos (solo números >= 0)');
            return;
        }
        litros_por_dia[String(dia)] = num;
    }

    try {
        const res = await fetch('api/guardar_presupuestos_ruta_semana.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            credentials: 'same-origin',
            body: JSON.stringify({ ruta, litros_por_dia })
        });
        const data = await res.json();
        if (!data.success) {
            alert(data.message || 'Error al guardar');
            return;
        }
        await cargarPresupuestosRuta();
        syncEditorSemanaFromCache();
        await actualizarComparativaPresupuestoRutaSemanal();
        alert('Presupuesto guardado');
    } catch (e) {
        debug.error('Error guardarPresupuestoSemanaSeleccionada:', e);
        alert('Error al guardar');
    }
}

function escapeHtml(str) {
    return String(str)
        .replaceAll('&', '&amp;')
        .replaceAll('<', '&lt;')
        .replaceAll('>', '&gt;')
        .replaceAll('"', '&quot;')
        .replaceAll("'", '&#039;');
}

function escapeJs(str) {
    return String(str)
        .replaceAll('\\', '\\\\')
        .replaceAll("'", "\\'")
        .replaceAll('\n', '\\n')
        .replaceAll('\r', '\\r')
        .replaceAll('\u2028', '')
        .replaceAll('\u2029', '');
}

function cssEscape(str) {
    if (window.CSS && typeof window.CSS.escape === 'function') {
        return window.CSS.escape(String(str));
    }
    return String(str)
        .replaceAll('\\', '\\\\')
        .replaceAll('"', '\\"');
}

function initMonthPicker() {
    const monthInput = document.getElementById('monthPicker');
    const desdeInput = document.getElementById('fechaDesde');
    const hastaInput = document.getElementById('fechaHasta');
    
    // Debounced version para evitar múltiples llamadas
    const cargarDatosDebounced = debounce(cargarDatos, 500);
    
    if (monthInput) {
        // Set current month as default
        const now = new Date();
        const currentMonth = `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}`;
        selectedMonth = currentMonth;
        monthInput.value = currentMonth;
        
        // Listen for changes
        monthInput.addEventListener('change', function() {
            selectedMonth = this.value;
            cargarDatosDebounced();
        });
    }
    
    if (desdeInput && hastaInput) {
        // Set today as default for both dates
        const now = new Date();
        const today = `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}-${String(now.getDate()).padStart(2, '0')}`;
        
        selectedDesde = today;
        selectedHasta = today;
        desdeInput.value = today;
        hastaInput.value = today;
        
        // Listen for changes
        desdeInput.addEventListener('change', function() {
            selectedDesde = this.value;
            if (selectedHasta && selectedDesde > selectedHasta) {
                hastaInput.value = selectedDesde;
                selectedHasta = selectedDesde;
            }
            cargarDatosDebounced();
        });
        
        hastaInput.addEventListener('change', function() {
            selectedHasta = this.value;
            if (selectedDesde && selectedHasta < selectedDesde) {
                desdeInput.value = selectedHasta;
                selectedDesde = selectedHasta;
            }
            cargarDatosDebounced();
        });
    }
}

function cambiarTipoFiltro(tipo) {
    filterType = tipo;
    
    // Update buttons
    document.getElementById('btnMes').classList.toggle('active', tipo === 'mes');
    document.getElementById('btnRango').classList.toggle('active', tipo === 'rango');
    
    // Toggle inputs
    document.getElementById('filtroMes').classList.toggle('hidden', tipo !== 'mes');
    document.getElementById('filtroRango').classList.toggle('hidden', tipo !== 'rango');
    
    cargarDatos();
}

function cargarDatos() {
    const page = document.body.dataset.page;
    if (page === 'dashboard') {
        cargarKPIs();
        return;
    }
    if (page === 'faltantes') {
        actualizarResumenDia();
        cargarFaltantesPage();
        return;
    }
    if (page === 'presupuestos') {
        // La matriz no depende del rango/mes, pero refrescar no estorba
        cargarRutasPresupuesto();
        cargarPresupuestosRuta().then(() => syncEditorSemanaFromCache());
        actualizarComparativaPresupuestoRutaSemanal();
        return;
    }
}

function initWeekPickerPresupuestos() {
    const weekInput = document.getElementById('weekPicker');
    const rangeLabel = document.getElementById('weekRangeLabel');
    const prevBtn = document.getElementById('prevWeekBtn');
    const nextBtn = document.getElementById('nextWeekBtn');
    const desdeInput = document.getElementById('presDesde');
    const hastaInput = document.getElementById('presHasta');
    if (!weekInput) return;

    const now = new Date();
    selectedWeek = getISOWeekString(now);
    weekInput.value = selectedWeek;

    const range = getWeekRangeFromISOWeek(selectedWeek);
    selectedWeekStart = range.start;
    selectedWeekEnd = range.end;
    if (desdeInput) desdeInput.value = selectedWeekStart;
    if (hastaInput) hastaInput.value = selectedWeekEnd;
    if (rangeLabel) rangeLabel.textContent = `Semana: ${formatDateHumanISO(range.start)} - ${formatDateHumanISO(range.end)}`;

    weekInput.addEventListener('change', function () {
        selectedWeek = this.value;
        const r = getWeekRangeFromISOWeek(selectedWeek);
        selectedWeekStart = r.start;
        selectedWeekEnd = r.end;
        if (desdeInput) desdeInput.value = selectedWeekStart;
        if (hastaInput) hastaInput.value = selectedWeekEnd;
        if (rangeLabel) rangeLabel.textContent = `Semana: ${formatDateHumanISO(r.start)} - ${formatDateHumanISO(r.end)}`;
        cargarDatos();
    });

    const shift = (deltaWeeks) => {
        const current = selectedWeek || weekInput.value;
        const r = getWeekRangeFromISOWeek(current);
        const monday = new Date(r.monday);
        monday.setDate(monday.getDate() + (deltaWeeks * 7));
        const newWeek = getISOWeekString(monday);
        selectedWeek = newWeek;
        weekInput.value = newWeek;
        const r2 = getWeekRangeFromISOWeek(newWeek);
        selectedWeekStart = r2.start;
        selectedWeekEnd = r2.end;
        if (desdeInput) desdeInput.value = selectedWeekStart;
        if (hastaInput) hastaInput.value = selectedWeekEnd;
        if (rangeLabel) rangeLabel.textContent = `Semana: ${formatDateHumanISO(r2.start)} - ${formatDateHumanISO(r2.end)}`;
        cargarDatos();
    };

    window.aplicarRangoPresupuesto = function () {
        const desde = String(desdeInput?.value || '').trim();
        const hasta = String(hastaInput?.value || '').trim();
        if (!desde || !hasta) {
            alert('Selecciona fecha desde y hasta');
            return;
        }
        if (desde > hasta) {
            alert('El rango es inválido: "Desde" no puede ser mayor que "Hasta"');
            return;
        }
        selectedWeekStart = desde;
        selectedWeekEnd = hasta;
        if (rangeLabel) rangeLabel.textContent = `Rango: ${formatDateHumanISO(desde)} - ${formatDateHumanISO(hasta)}`;
        cargarDatos();
    };

    // Exponer funciones globales para onclick
    window.goPrevWeek = () => shift(-1);
    window.goNextWeek = () => shift(1);
}

function getISOWeekString(date) {
    // ISO week: semana basada en jueves
    const d = new Date(Date.UTC(date.getFullYear(), date.getMonth(), date.getDate()));
    const dayNum = d.getUTCDay() || 7; // 1..7 (Lun..Dom)
    d.setUTCDate(d.getUTCDate() + 4 - dayNum);
    const yearStart = new Date(Date.UTC(d.getUTCFullYear(), 0, 1));
    const weekNo = Math.ceil((((d - yearStart) / 86400000) + 1) / 7);
    const year = d.getUTCFullYear();
    return `${year}-W${String(weekNo).padStart(2, '0')}`;
}

function getWeekRangeFromISOWeek(isoWeek) {
    // isoWeek: YYYY-Www
    if (!isoWeek || !/^\d{4}-W\d{2}$/.test(isoWeek)) {
        // fallback a semana actual
        const now = new Date();
        return getWeekRangeFromISOWeek(getISOWeekString(now));
    }
    const [yPart, wPart] = isoWeek.split('-W');
    const year = parseInt(yPart, 10);
    const week = parseInt(wPart, 10);

    // Lunes de la semana 1 (la que contiene el 4 de enero)
    const jan4 = new Date(year, 0, 4);
    const jan4Dow = (jan4.getDay() + 6) % 7; // 0=Lun
    const mondayWeek1 = new Date(year, 0, 4 - jan4Dow);
    const monday = new Date(mondayWeek1);
    monday.setDate(mondayWeek1.getDate() + (week - 1) * 7);

    const sunday = new Date(monday);
    sunday.setDate(monday.getDate() + 6);

    const start = `${monday.getFullYear()}-${String(monday.getMonth() + 1).padStart(2, '0')}-${String(monday.getDate()).padStart(2, '0')}`;
    const end = `${sunday.getFullYear()}-${String(sunday.getMonth() + 1).padStart(2, '0')}-${String(sunday.getDate()).padStart(2, '0')}`;
    return { start, end, monday, sunday };
}

async function cargarKPIs() {
    debug.log('=== Iniciando carga de KPIs ===');
    
    // Mostrar loading state
    const kpiCards = document.querySelectorAll('.kpi-card');
    kpiCards.forEach(card => card.classList.add('loading'));
    
    try {
        let url = 'api/get_kpis.php?';
        
        if (filterType === 'mes' && selectedMonth) {
            url += `mes=${selectedMonth}`;
        } else if (filterType === 'rango' && selectedDesde && selectedHasta) {
            url += `desde=${selectedDesde}&hasta=${selectedHasta}`;
        } else {
            // fallback: mes actual
            const now = new Date();
            const currentMonth = `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}`;
            url += `mes=${currentMonth}`;
        }

        url += (url.includes('?') ? '&' : '') + getTipoUnidadParam();
        url += (url.includes('?') ? '&' : '') + getCedisParam();
        
        debug.log('Fetching:', url);
        const response = await fetch(url + (url.includes('?') ? '&' : '?') + '_t=' + Date.now(), { credentials: 'same-origin', cache: 'no-store' });
        const data = await response.json();
        debug.log('Response KPIs:', data);
        
        if (data.success) {
            actualizarKPICards(data.kpis, data.tendencias, data.sparklines || []);
            actualizarGraficas(data.graficas);
        } else {
            debug.error('KPIs no disponibles:', data);
        }
    } catch (error) {
        debug.error('Error al cargar KPIs:', error);
    } finally {
        // Remover loading state
        kpiCards.forEach(card => card.classList.remove('loading'));
    }
    
    // Cargar secciones principales
    debug.log('🔄 Cargando secciones del dashboard...');
    actualizarAlertasBanner();
    actualizarComparativaConsumoSemanalUnidades();
}

// === FUNCIONES PARA NUEVAS SECCIONES ===

async function actualizarAlertasBanner() {
    debug.log('🚨 Cargando Alertas Críticas...');
    try {
        const response = await fetch('api/get_alertas_criticas.php?' + joinQueryParts([getTipoUnidadParam(), getCedisParam(), `_t=${Date.now()}`]), { 
            credentials: 'same-origin', 
            cache: 'no-store' 
        });
        debug.log('Alertas - Response status:', response.status);
        const data = await response.json();
        debug.log('Alertas - Data:', data);
        
        const banner = document.getElementById('alertasBanner');
        const alertasTexto = document.getElementById('alertasTexto');
        if (!banner) return;

        if (data.success && data.alertas && data.alertas.length > 0) {
            // Simplificar a un solo mensaje de alerta
            const alerta = data.alertas[0];
            if (alertasTexto) {
                alertasTexto.textContent = alerta.mensaje;
            } else {
                banner.innerHTML = `<span class="alert-icon">⚠️</span><span>${alerta.mensaje}</span>`;
            }
            banner.classList.remove('hidden');
        } else {
            banner.classList.add('hidden');
        }
    } catch (error) {
        debug.error('Error al cargar alertas críticas:', error);
    }
}

async function actualizarResumenDia() {
    debug.log('📊 Cargando Resumen del Día...');
    try {
        const elCargas = document.getElementById('resumenCargasHoy');
        const elCobertura = document.getElementById('resumenCobertura');
        const elCosto = document.getElementById('resumenCostoPromedio');
        const elRb = document.getElementById('resumenRendimientoBajo');
        if (!elCargas && !elCobertura && !elCosto && !elRb) return;

        const qs = joinQueryParts([getDateFilterQuery(), getTipoUnidadParam(), getCedisParam(), `_t=${Date.now()}`]);
        const response = await fetch('api/get_resumen_dia.php?' + qs, { 
            credentials: 'same-origin', 
            cache: 'no-store' 
        });
        debug.log('Resumen Día - Response status:', response.status);
        const data = await response.json();
        debug.log('Resumen Día - Data:', data);
        
        if (data.success) {
            if (elCargas) elCargas.textContent = data.cargas_hoy;
            if (elCobertura) elCobertura.textContent = `${data.cobertura}% (${data.unidades_con_carga}/${data.total_unidades_venta})`;
            if (elCosto) elCosto.textContent = `$${data.gasto_promedio.toFixed(2)}`;
            
            if (elRb) {
                elRb.textContent = data.rendimiento_bajo;
                elRb.className = 'metric-value ' + (data.rendimiento_bajo > 0 ? 'warning' : 'success');
            }

            const labelEl = document.getElementById('resumenCargasLabel');
            if (labelEl) {
                if (filterType === 'rango' && selectedDesde && selectedHasta && selectedDesde === selectedHasta) {
                    labelEl.textContent = 'Cargas (día)';
                } else if ((filterType === 'rango' && selectedDesde && selectedHasta) || (filterType === 'mes' && selectedMonth)) {
                    labelEl.textContent = 'Cargas (periodo)';
                } else {
                    labelEl.textContent = 'Cargas';
                }
            }
        }
    } catch (error) {
        debug.error('Error al cargar resumen del día:', error);
    }
}

async function actualizarRankingRutas() {
    debug.log('🏆 Cargando Ranking de Rutas...');
    try {
        const container = document.getElementById('rankingRutasContent');
        if (!container) return;

        const qs = joinQueryParts([getDateFilterQuery(), getTipoUnidadParam(), getCedisParam(), `_t=${Date.now()}`]);
        const response = await fetch('api/get_ranking_rutas.php?' + qs, { 
            credentials: 'same-origin', 
            cache: 'no-store' 
        });
        debug.log('Ranking - Response status:', response.status);
        const data = await response.json();
        debug.log('Ranking - Data:', data);
        const rangoEl = document.getElementById('rankingRangoLabel');
        if (rangoEl) rangoEl.textContent = getFiltroHumanLabel();
        
        if (!data.success || (!data.top_rutas.length && !data.flop_rutas.length)) {
            container.innerHTML = '<div class="no-data" style="padding: 20px; text-align: center; color: #6b7280;">No hay datos suficientes</div>';
            return;
        }

        let html = '';
        
        // Top Rutas (2 mejores)
        const topRutas = data.top_rutas.slice(0, 2);
        const flopRutas = data.flop_rutas.slice(0, 1);

        if (topRutas.length > 0) {
            html += '<div class="ranking-section mejores">';
            html += '<div class="ranking-title">Mejores Rutas</div>';
            topRutas.forEach((ruta, idx) => {
                html += `
                    <div class="ranking-item">
                        <div class="ranking-info">
                            <div class="ranking-position">${idx + 1}</div>
                            <div>
                                <div class="ranking-ruta">${ruta.ruta || 'Sin ruta'}</div>
                                <div class="ranking-meta">${ruta.total_cargas} cargas · ${parseFloat(ruta.total_litros).toFixed(0)} L</div>
                            </div>
                        </div>
                        <div class="ranking-value">${parseFloat(ruta.rendimiento_promedio).toFixed(2)} km/L</div>
                    </div>
                `;
            });
            html += '</div>';
        }

        // Flop Rutas (1 peor)
        if (flopRutas.length > 0) {
            html += '<div class="ranking-section peores">';
            html += '<div class="ranking-title">Rutas a Mejorar</div>';
            flopRutas.forEach((ruta) => {
                html += `
                    <div class="ranking-item">
                        <div class="ranking-info">
                            <div class="ranking-position">!</div>
                            <div>
                                <div class="ranking-ruta">${ruta.ruta || 'Sin ruta'}</div>
                                <div class="ranking-meta">${ruta.total_cargas} cargas · ${parseFloat(ruta.total_litros).toFixed(0)} L</div>
                            </div>
                        </div>
                        <div class="ranking-value">${parseFloat(ruta.rendimiento_promedio).toFixed(2)} km/L</div>
                    </div>
                `;
            });
            html += '</div>';
        }

        container.innerHTML = html;
    } catch (error) {
        debug.error('Error al cargar ranking rutas:', error);
        const container = document.getElementById('rankingRutasContent');
        if (container) {
            container.innerHTML = '<div class="error-message" style="padding: 20px; text-align: center; color: #dc2626;">Error al cargar datos</div>';
        }
    }
}

// === Comparativa: Semana actual vs pasada (por unidad) ===

let consumoComparativaCache = null;
let consumoComparativaCacheKey = '';

async function actualizarComparativaConsumoSemanalUnidades() {
    const canvas = document.getElementById('consumoComparativaChart');
    if (!canvas) return;

    const modoSel = document.getElementById('consumoModo');
    const rutaFiltroInput = document.getElementById('consumoRutaFiltro');
    const maxSel = document.getElementById('consumoMaxRutas');
    const metricSel = document.getElementById('consumoMetric');
    const vistaSel = document.getElementById('consumoVista');
    const prevModeSel = document.getElementById('consumoComparativaPrev');
    const includeCon = document.getElementById('consumoIncludeCon');
    const includeSin = document.getElementById('consumoIncludeSin');
    const badge = document.getElementById('consumoRangoLabel');
    const empty = document.getElementById('consumoChartEmpty');
    const wrap = document.getElementById('consumoChartWrap');
    const tableWrap = document.getElementById('consumoTableWrap');
    const tableBody = document.getElementById('consumoComparativaTable');

    // Listeners (solo una vez)
    if (modoSel && !modoSel.dataset.bound) {
        modoSel.dataset.bound = '1';
        modoSel.addEventListener('change', () => actualizarComparativaConsumoSemanalUnidades());
    }
    if (metricSel && !metricSel.dataset.bound) {
        metricSel.dataset.bound = '1';
        metricSel.addEventListener('change', () => actualizarComparativaConsumoSemanalUnidades());
    }
    if (rutaFiltroInput && !rutaFiltroInput.dataset.bound) {
        rutaFiltroInput.dataset.bound = '1';
        const onType = debounce(() => actualizarComparativaConsumoSemanalUnidades(), 200);
        rutaFiltroInput.addEventListener('input', onType);
    }
    if (maxSel && !maxSel.dataset.bound) {
        maxSel.dataset.bound = '1';
        maxSel.addEventListener('change', () => actualizarComparativaConsumoSemanalUnidades());
    }
    if (vistaSel && !vistaSel.dataset.bound) {
        vistaSel.dataset.bound = '1';
        vistaSel.addEventListener('change', () => actualizarComparativaConsumoSemanalUnidades());
    }
    if (prevModeSel && !prevModeSel.dataset.bound) {
        prevModeSel.dataset.bound = '1';
        prevModeSel.addEventListener('change', () => actualizarComparativaConsumoSemanalUnidades());
    }
    if (includeCon && !includeCon.dataset.bound) {
        includeCon.dataset.bound = '1';
        includeCon.addEventListener('change', () => actualizarComparativaConsumoSemanalUnidades());
    }
    if (includeSin && !includeSin.dataset.bound) {
        includeSin.dataset.bound = '1';
        includeSin.addEventListener('change', () => actualizarComparativaConsumoSemanalUnidades());
    }

    if (empty) empty.style.display = 'none';
    if (tableBody && tableWrap && (modoSel?.value || 'tabla') === 'tabla') {
        tableBody.innerHTML = '<tr><td colspan="5" class="loading-cell"><div class="spinner"></div><span>Cargando...</span></td></tr>';
    }

    try {
        const prevMode = prevModeSel ? String(prevModeSel.value || 'hasta_hoy') : 'hasta_hoy';
        const baseQs = joinQueryParts([getDateFilterQuery(), getTipoUnidadParam(), getCedisParam(), `prev_mode=${encodeURIComponent(prevMode)}`]);
        const cacheKey = baseQs;
        let data = null;

        if (consumoComparativaCache && consumoComparativaCacheKey === cacheKey) {
            data = consumoComparativaCache;
        } else {
            const qs = baseQs + `&_t=${Date.now()}`;
            const res = await fetch('api/get_comparativa_consumo_semanal_unidades.php?' + qs, {
                credentials: 'same-origin',
                cache: 'no-store'
            });

            const raw = await res.text();
            try {
                data = JSON.parse(raw);
            } catch {
                const preview = String(raw || '').trim().slice(0, 200);
                throw new Error(`Respuesta no-JSON (${res.status}). ${preview ? 'Inicio: ' + preview : ''}`);
            }
            if (!res.ok || !data || !data.success) throw new Error(data?.message || `No se pudo cargar comparativa (${res.status})`);

            consumoComparativaCache = data;
            consumoComparativaCacheKey = cacheKey;
        }

        const cur = data.rango_actual;
        const prev = data.rango_anterior;
        const diasCur = Number(cur?.dias || 0);
        const diasPrev = Number(prev?.dias || 0);
        if (badge && cur && prev) {
            const modoPrevLabel = String(prev?.modo || prevMode) === 'semana_completa' ? ' (semana pasada completa)' : ' (semana pasada hasta hoy)';
            badge.textContent = `${formatDateHumanISO(cur.desde)} → ${formatDateHumanISO(cur.hasta)} (${diasCur} días) vs ${formatDateHumanISO(prev.desde)} → ${formatDateHumanISO(prev.hasta)} (${diasPrev} días)${modoPrevLabel}`;
        }

        const rutas = Array.isArray(data.rutas) ? data.rutas : [];
        const metric = metricSel ? String(metricSel.value || 'litros') : 'litros';
        const vista = vistaSel ? String(vistaSel.value || 'total') : 'total';
        const modo = modoSel ? String(modoSel.value || 'tabla') : 'tabla';
        const showCon = includeCon ? !!includeCon.checked : true;
        const showSin = includeSin ? !!includeSin.checked : true;
        const filtroRuta = String(rutaFiltroInput?.value || '').trim();
        const maxRutas = Math.max(0, parseInt(String(maxSel?.value || '0'), 10) || 0);

        const denomCur = vista === 'promedio' ? Math.max(1, diasCur) : 1;
        const denomPrev = vista === 'promedio' ? Math.max(1, diasPrev) : 1;

        const parseRutaNum = (rutaVal) => {
            const s = String(rutaVal ?? '').trim();
            const m = s.match(/\d+/);
            if (!m) return NaN;
            return Number(m[0]);
        };

        let filtered = rutas
            .map(r => {
                const litrosA = Number(r.litros_actual);
                const litrosP = Number(r.litros_prev);
                const costoA = Number(r.costo_actual);
                const costoP = Number(r.costo_prev);
                const curValRaw = metric === 'costo' ? costoA : litrosA;
                const prevValRaw = metric === 'costo' ? costoP : litrosP;
                const curVal = (Number.isFinite(curValRaw) ? curValRaw : 0) / denomCur;
                const prevVal = (Number.isFinite(prevValRaw) ? prevValRaw : 0) / denomPrev;
                const delta = curVal - prevVal;
                const pct = prevVal > 0 ? (delta / prevVal) * 100 : null;
                return {
                    ...r,
                    _curVal: curVal,
                    _prevVal: prevVal,
                    _delta: delta,
                    _pct: pct
                };
            })
            .filter(r => {
                const hasConsumo = r._curVal > 0;
                if (hasConsumo && showCon) return true;
                if (!hasConsumo && showSin) return true;
                return false;
            })
            // Orden ascendente por ruta (numérico cuando aplique)
            .sort((a, b) => {
                const na = parseRutaNum(a.ruta);
                const nb = parseRutaNum(b.ruta);
                if (Number.isFinite(na) && Number.isFinite(nb)) return na - nb;
                return String(a.ruta || '').localeCompare(String(b.ruta || ''));
            });

        if (filtroRuta) {
            const f = filtroRuta.toLowerCase();
            filtered = filtered.filter(r => String(r.ruta || '').toLowerCase().includes(f));
        }

        if (maxRutas > 0 && filtered.length > maxRutas) {
            filtered = filtered.slice(0, maxRutas);
        }

        if (!filtered.length) {
            if (empty) empty.style.display = 'block';
            if (chartsInstances.consumoComparativa) { chartsInstances.consumoComparativa.destroy(); chartsInstances.consumoComparativa = null; }
            if (wrap) wrap.style.display = 'none';
            if (tableWrap) tableWrap.style.display = 'none';
            return;
        }

        // Alternar vistas
        if (wrap) wrap.style.display = (modo === 'tabla') ? 'none' : 'block';
        if (tableWrap) tableWrap.style.display = (modo === 'tabla') ? 'block' : 'none';

        // TABLA: la forma más legible con muchas rutas
        if (modo === 'tabla') {
            if (chartsInstances.consumoComparativa) { chartsInstances.consumoComparativa.destroy(); chartsInstances.consumoComparativa = null; }

            const suf = vista === 'promedio' ? '/día' : '';
            const formatVal = (v) => {
                const n = Number(v);
                if (!Number.isFinite(n)) return '--';
                return metric === 'costo' ? `$${n.toFixed(2)}${suf}` : `${n.toFixed(2)} L${suf}`;
            };
            const formatDelta = (d) => {
                const n = Number(d);
                if (!Number.isFinite(n)) return '--';
                const sign = n >= 0 ? '+' : '-';
                const abs = Math.abs(n);
                return metric === 'costo' ? `${sign}$${abs.toFixed(2)}${suf}` : `${sign}${abs.toFixed(2)} L${suf}`;
            };

            // En tabla es mejor ver primero mayores cambios
            const rows = [...filtered].sort((a, b) => Math.abs(b._delta) - Math.abs(a._delta));

            const danger = getComputedStyle(document.documentElement).getPropertyValue('--danger').trim();
            const success = getComputedStyle(document.documentElement).getPropertyValue('--success').trim();
            const neutral = getComputedStyle(document.documentElement).getPropertyValue('--text-tertiary').trim();

            if (tableBody) {
                tableBody.innerHTML = rows.map(r => {
                    const delta = Number(r._delta);
                    const pct = r._pct;
                    // En 'Diferencia' un delta negativo (actual < pasada) es ahorro => verde
                    const color = delta < 0 ? success : delta > 0 ? danger : neutral;
                    const pctText = (pct === null || !Number.isFinite(Number(pct))) ? '--' : `${pct >= 0 ? '+' : ''}${Number(pct).toFixed(1)}%`;
                    const rutaTxt = String(r.ruta || '').trim() || 'Sin ruta';
                    return `
                        <tr>
                            <td><strong>${escapeHtml(rutaTxt)}</strong></td>
                            <td>${escapeHtml(formatVal(r._curVal))}</td>
                            <td>${escapeHtml(formatVal(r._prevVal))}</td>
                            <td style="color:${escapeHtml(color)}; font-weight:600;">${escapeHtml(formatDelta(delta))}</td>
                            <td style="color:${escapeHtml(color)};">${escapeHtml(pctText)}</td>
                        </tr>
                    `;
                }).join('');
            }
            return;
        }

        // Ajustar alto para muchas rutas (evitar que se vea encimado)
        const dynamicHeight = Math.max(280, filtered.length * 26 + 140);
        canvas.height = dynamicHeight;
        if (wrap) wrap.scrollTop = 0;

        const labels = filtered.map(r => {
            const raw = String(r.ruta || '').trim();
            if (!raw) return 'Sin ruta';
            return raw.toLowerCase().startsWith('ruta') ? raw : `Ruta ${raw}`;
        });
        const curVals = filtered.map(r => r._curVal);
        const prevVals = filtered.map(r => r._prevVal);
        const deltaVals = filtered.map(r => r._delta);

        if (chartsInstances.consumoComparativa) {
            chartsInstances.consumoComparativa.destroy();
        }

        const css = getComputedStyle(document.documentElement);
        const primary = (css.getPropertyValue('--accent') || '').trim();
        const danger = (css.getPropertyValue('--danger') || '').trim();
        const success = (css.getPropertyValue('--success') || '').trim();

        const isDiff = modo === 'diferencia';

        chartsInstances.consumoComparativa = new Chart(canvas.getContext('2d'), {
            type: 'bar',
            data: {
                labels,
                datasets: [
                    ...(isDiff
                        ? [{
                            label: 'Diferencia (actual - pasada)',
                            data: deltaVals,
                            // En 'Diferencia' un delta negativo (actual < pasada) es ahorro => verde
                            backgroundColor: deltaVals.map(v => (Number(v) <= 0 ? success : danger)),
                            borderColor: deltaVals.map(v => (Number(v) <= 0 ? success : danger)),
                            borderWidth: 1,
                            borderRadius: 6,
                            barThickness: 10,
                            categoryPercentage: 0.92,
                            barPercentage: 0.92
                        }]
                        : [
                            {
                                label: 'Semana actual',
                                data: curVals,
                                backgroundColor: 'rgba(59, 130, 246, 0.75)',
                                borderColor: primary,
                                borderWidth: 1,
                                borderRadius: 6,
                                barThickness: 8,
                                categoryPercentage: 0.9,
                                barPercentage: 0.9
                            },
                            {
                                label: 'Semana pasada',
                                data: prevVals,
                                backgroundColor: 'rgba(107, 114, 128, 0.55)',
                                borderColor: 'rgba(107, 114, 128, 1)',
                                borderWidth: 1,
                                borderRadius: 6,
                                barThickness: 8,
                                categoryPercentage: 0.9,
                                barPercentage: 0.9
                            }
                        ])
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                indexAxis: 'y',
                layout: { padding: { left: 8, right: 8, top: 6, bottom: 6 } },
                plugins: {
                    legend: { position: 'top' },
                    tooltip: {
                        callbacks: {
                            title: (items) => {
                                const idx = items?.[0]?.dataIndex ?? 0;
                                const r = filtered[idx];
                                const raw = String(r?.ruta || '').trim();
                                return raw ? (raw.toLowerCase().startsWith('ruta') ? raw : `Ruta ${raw}`) : 'Sin ruta';
                            },
                            label: (ctx) => {
                                const val = Number(ctx.parsed.x);
                                const suf = vista === 'promedio' ? '/día' : '';
                                if (metric === 'costo') return `${ctx.dataset.label}: $${val.toFixed(2)}${suf}`;
                                return `${ctx.dataset.label}: ${val.toFixed(2)} L${suf}`;
                            },
                            afterBody: (items) => {
                                const idx = items?.[0]?.dataIndex ?? 0;
                                const r = filtered[idx];
                                const delta = Number(r?._delta);
                                const pct = r?._pct;
                                const suf = vista === 'promedio' ? '/día' : '';
                                const deltaStr = metric === 'costo'
                                    ? `$${Math.abs(delta).toFixed(2)}${suf}`
                                    : `${Math.abs(delta).toFixed(2)} L${suf}`;
                                const sign = delta >= 0 ? '+' : '-';
                                const pctStr = (pct === null || !Number.isFinite(Number(pct))) ? '' : ` (${pct >= 0 ? '+' : ''}${Number(pct).toFixed(1)}%)`;
                                return [`Diferencia: ${sign}${deltaStr}${pctStr}`];
                            }
                        }
                    }
                },
                scales: {
                    x: {
                        suggestedMin: isDiff ? undefined : 0,
                        ticks: {
                            callback: (value) => {
                                const n = Number(value);
                                if (!Number.isFinite(n)) return value;
                                if (metric === 'costo') return '$' + n.toFixed(0);
                                return n.toFixed(0);
                            }
                        },
                        grid: { color: 'rgba(148, 163, 184, 0.15)' }
                    },
                    y: {
                        grid: { display: false },
                        ticks: { autoSkip: false, padding: 10, font: { size: 11 } }
                    }
                }
            }
        });
    } catch (e) {
        debug.error('Error comparativa semanal unidades:', e);
        if (empty) {
            empty.style.display = 'block';
            empty.textContent = 'Error al cargar la gráfica: ' + String(e?.message || '');
        }
    }
}

// === Faltantes en página dedicada ===

async function cargarFaltantesPage() {
    // Reutiliza la lógica del modal, pero sin abrirlo
    await cargarFaltantesEnVista(false);
}

async function cargarFaltantesEnVista(openModal) {
    try {
        let url = 'api/get_unidades_sin_carga.php?' + joinQueryParts([getTipoUnidadParam(), getCedisParam()]);
        const tbody = document.getElementById('faltantesPageTable') || document.getElementById('faltantesTable');
        const summary = document.getElementById('faltantesSummary');
        const rangeEl = document.getElementById('faltantesRange');
        const capturaEl = document.getElementById('faltantesCaptura');

        const filtroLabel = document.getElementById('faltantesFiltroLabel');
        if (filtroLabel) filtroLabel.textContent = getFiltroHumanLabel();

        const days = getFaltantesDaysFromCurrentFilter();
        if (!days.length) {
            if (rangeEl) {
                const tipoLabel = selectedTipoUnidad === 'todas' ? 'Todas' : selectedTipoUnidad === 'utilitaria' ? 'Utilitarias' : 'Venta';
                rangeEl.textContent = `${getFiltroHumanLabel()} · ${tipoLabel}`;
            }
            if (summary) {
                summary.innerHTML = '<div style="font-size: 12px; color: var(--text-secondary); margin-bottom: 12px;">Sin días para mostrar (excluidos domingos y fechas anteriores al inicio del proyecto).</div>';
            }
            if (tbody) {
                tbody.innerHTML = '<tr><td colspan="6" class="loading-cell"><div style="color: #059669; font-weight: 500;">✓ No hay faltantes en el periodo</div></td></tr>';
            }
            window.faltantesData = [];
            window.faltantesEmptyMessage = '✓ No hay faltantes en el periodo';
            ensureFaltantesSortHeader();
            renderFaltantesFromStoredData();
            return;
        }

        if (tbody) {
            tbody.innerHTML = '<tr><td colspan="6" class="loading-cell"><div class="spinner"></div><span>Cargando...</span></td></tr>';
        }
        if (capturaEl) {
            capturaEl.innerHTML = '';
            capturaEl.style.display = 'none';
        }

        if (days.length === 1) {
            const dayISO = days[0];
            const res = await fetch(url + `&desde=${encodeURIComponent(dayISO)}&hasta=${encodeURIComponent(dayISO)}&_t=${Date.now()}`, { credentials: 'same-origin', cache: 'no-store' });
            const data = await res.json();

            if (!data.success) {
                if (tbody) tbody.innerHTML = '<tr><td colspan="6" class="loading-cell" style="color: var(--danger);">Error al cargar unidades</td></tr>';
            } else {
                const sinCarga = data.unidades || [];
                const totalVenta = parseInt(data.total_venta) || 0;
                const conCarga = totalVenta - sinCarga.length;

                if (summary) {
                    summary.innerHTML = `
                        <div style="display: grid; grid-template-columns: repeat(3, 1fr); gap: 12px; margin-bottom: 16px;">
                            <div style="text-align: center; padding: 16px; background: #f8f9fa; border-radius: 8px; border: 1px solid #e5e7eb;">
                                <div style="font-size: 24px; font-weight: 700; color: #1a1a1a;">${totalVenta}</div>
                                <div style="font-size: 11px; color: #6b7280; text-transform: uppercase; letter-spacing: 0.5px;">Total</div>
                            </div>
                            <div style="text-align: center; padding: 16px; background: #ecfdf5; border-radius: 8px; border: 1px solid #a7f3d0;">
                                <div style="font-size: 24px; font-weight: 700; color: #059669;">${conCarga}</div>
                                <div style="font-size: 11px; color: #6b7280; text-transform: uppercase; letter-spacing: 0.5px;">Con Carga</div>
                            </div>
                            <div style="text-align: center; padding: 16px; background: #fef2f2; border-radius: 8px; border: 1px solid #fecaca;">
                                <div style="font-size: 24px; font-weight: 700; color: #dc2626;">${sinCarga.length}</div>
                                <div style="font-size: 11px; color: #6b7280; text-transform: uppercase; letter-spacing: 0.5px;">Sin Carga</div>
                            </div>
                        </div>
                    `;
                }

                if (rangeEl) {
                    const tipoLabel = selectedTipoUnidad === 'todas' ? 'Todas' : selectedTipoUnidad === 'utilitaria' ? 'Utilitarias' : 'Venta';
                    rangeEl.textContent = `${getSingleDayHumanLabel(dayISO)} · ${tipoLabel}`;
                }

                const rows = sinCarga
                    .map(u => ({ ...u, fecha: dayISO }))
                    .sort((a, b) => String(a.ruta || '').localeCompare(String(b.ruta || '')) || String(a.numero_unidad || '').localeCompare(String(b.numero_unidad || '')));

                window.faltantesData = rows;

                window.faltantesEmptyMessage = '✓ No hay faltantes en el día';
                ensureFaltantesSortHeader();
                renderFaltantesFromStoredData();
            }
        } else {
            const tipoLabel = selectedTipoUnidad === 'todas' ? 'Todas' : selectedTipoUnidad === 'utilitaria' ? 'Utilitarias' : 'Venta';
            if (rangeEl) {
                rangeEl.textContent = `${formatDateHumanISO(days[0])} → ${formatDateHumanISO(days[days.length - 1])} · ${tipoLabel}`;
            }
            if (summary) {
                summary.innerHTML = `
                    <div style="display:flex; justify-content:space-between; gap:12px; flex-wrap:wrap; margin-bottom: 12px;">
                        <div style="font-size: 12px; color: var(--text-secondary);">Mostrando faltantes por día dentro del rango.</div>
                        <div style="font-size: 12px; color: var(--text-tertiary);">Días: <strong>${days.length}</strong></div>
                    </div>
                `;
            }

            const allRows = [];
            for (let i = 0; i < days.length; i++) {
                const d = days[i];
                if (tbody) {
                    tbody.innerHTML = `<tr><td colspan="6" class="loading-cell"><div class="spinner"></div><span>Cargando ${i + 1}/${days.length}…</span></td></tr>`;
                }
                const res = await fetch(url + `&desde=${encodeURIComponent(d)}&hasta=${encodeURIComponent(d)}&_t=${Date.now()}`, { credentials: 'same-origin', cache: 'no-store' });
                const data = await res.json();
                if (!data.success) continue;
                const sinCarga = (data.unidades || []).map(u => ({ ...u, fecha: d }));
                allRows.push(...sinCarga);
            }

            const rows = allRows.sort((a, b) =>
                String(a.fecha || '').localeCompare(String(b.fecha || '')) ||
                String(a.ruta || '').localeCompare(String(b.ruta || '')) ||
                String(a.numero_unidad || '').localeCompare(String(b.numero_unidad || ''))
            );
            window.faltantesData = rows;

            window.faltantesEmptyMessage = '✓ No hay faltantes en el periodo';
            ensureFaltantesSortHeader();
            renderFaltantesFromStoredData();

            if (summary) {
                const totalFaltantes = rows.length;
                summary.innerHTML = `
                    <div style="display: grid; grid-template-columns: repeat(3, 1fr); gap: 12px; margin-bottom: 16px;">
                        <div style="text-align: center; padding: 16px; background: #f8f9fa; border-radius: 8px; border: 1px solid #e5e7eb;">
                            <div style="font-size: 24px; font-weight: 700; color: #1a1a1a;">${days.length}</div>
                            <div style="font-size: 11px; color: #6b7280; text-transform: uppercase; letter-spacing: 0.5px;">Días</div>
                        </div>
                        <div style="text-align: center; padding: 16px; background: #fef2f2; border-radius: 8px; border: 1px solid #fecaca;">
                            <div style="font-size: 24px; font-weight: 700; color: #dc2626;">${totalFaltantes}</div>
                            <div style="font-size: 11px; color: #6b7280; text-transform: uppercase; letter-spacing: 0.5px;">Faltantes</div>
                        </div>
                        <div style="text-align: center; padding: 16px; background: #fff7ed; border-radius: 8px; border: 1px solid #fed7aa;">
                            <div style="font-size: 24px; font-weight: 700; color: #c2410c;">${(totalFaltantes / Math.max(days.length, 1)).toFixed(1)}</div>
                            <div style="font-size: 11px; color: #6b7280; text-transform: uppercase; letter-spacing: 0.5px;">Prom/Día</div>
                        </div>
                    </div>
                `;
            }
        }

        if (openModal) {
            const modal = document.getElementById('faltantesModal');
            if (modal) {
                modal.classList.add('active');
                document.body.style.overflow = 'hidden';
            }
        }
    } catch (e) {
        debug.error('Error faltantes:', e);
        alert('Error al obtener unidades faltantes');
    }
}

async function actualizarComparativaSemanal() {
    debug.log('📊 Cargando Comparativa Semanal...');
    try {
        const response = await fetch('api/get_comparativa_semanal.php?' + joinQueryParts([getTipoUnidadParam(), getCedisParam(), `_t=${Date.now()}`]), { 
            credentials: 'same-origin', 
            cache: 'no-store' 
        });
        debug.log('Comparativa - Response status:', response.status);
        const data = await response.json();
        debug.log('Comparativa - Data:', data);
        const container = document.getElementById('comparativaContent');
        
        if (!data.success) {
            container.innerHTML = '<div class="no-data">No hay datos disponibles</div>';
            return;
        }

        const diff = data.diferencias;
        
        const html = `
            <div class="comparativa-grid">
                <div class="comparativa-metric">
                    <div class="metric-icon">⛽</div>
                    <div class="metric-details">
                        <div class="metric-label">Litros</div>
                        <div class="metric-value">${parseFloat(data.esta_semana.litros).toLocaleString()}</div>
                        <div class="metric-change ${diff.litros >= 0 ? 'positive' : 'negative'}">
                            ${diff.litros >= 0 ? '↑' : '↓'} ${Math.abs(diff.litros).toFixed(1)}%
                        </div>
                    </div>
                </div>
                
                <div class="comparativa-metric">
                    <div class="metric-icon">💰</div>
                    <div class="metric-details">
                        <div class="metric-label">Costo</div>
                        <div class="metric-value">$${parseFloat(data.esta_semana.costo).toLocaleString()}</div>
                        <div class="metric-change ${diff.costo <= 0 ? 'positive' : 'negative'}">
                            ${diff.costo >= 0 ? '↑' : '↓'} ${Math.abs(diff.costo).toFixed(1)}%
                        </div>
                    </div>
                </div>
                
                <div class="comparativa-metric">
                    <div class="metric-icon">📈</div>
                    <div class="metric-details">
                        <div class="metric-label">Rendimiento</div>
                        <div class="metric-value">${parseFloat(data.esta_semana.rendimiento).toFixed(2)} km/L</div>
                        <div class="metric-change ${diff.rendimiento >= 0 ? 'positive' : 'negative'}">
                            ${diff.rendimiento >= 0 ? '↑' : '↓'} ${Math.abs(diff.rendimiento).toFixed(1)}%
                        </div>
                    </div>
                </div>
                
                <div class="comparativa-metric">
                    <div class="metric-icon">📋</div>
                    <div class="metric-details">
                        <div class="metric-label">Cargas</div>
                        <div class="metric-value">${data.esta_semana.cargas}</div>
                        <div class="metric-change ${diff.cargas >= 0 ? 'positive' : 'negative'}">
                            ${diff.cargas >= 0 ? '+' : ''}${diff.cargas}
                        </div>
                    </div>
                </div>
            </div>
        `;
        
        container.innerHTML = html;
    } catch (error) {
        debug.error('Error al cargar comparativa semanal:', error);
        document.getElementById('comparativaContent').innerHTML = '<div class="error-message">Error al cargar datos</div>';
    }
}

async function actualizarPresupuestoTracker() {
    debug.log('💰 Cargando Presupuesto Tracker...');
    try {
        const response = await fetch('api/get_presupuesto_tracking.php?' + joinQueryParts([getTipoUnidadParam(), getCedisParam(), `_t=${Date.now()}`]), { 
            credentials: 'same-origin', 
            cache: 'no-store' 
        });
        debug.log('Presupuesto - Response status:', response.status);
        const data = await response.json();
        debug.log('Presupuesto - Data:', data);
        const container = document.getElementById('presupuestoContent');
        const mesElement = document.getElementById('presupuestoMes');
        
        if (!data.success) {
            container.innerHTML = '<div class="no-data">No hay datos disponibles</div>';
            return;
        }

        // Actualizar badge con mes actual
        const meses = ['Ene', 'Feb', 'Mar', 'Abr', 'May', 'Jun', 'Jul', 'Ago', 'Sep', 'Oct', 'Nov', 'Dic'];
        mesElement.textContent = meses[new Date().getMonth()] + ' ' + new Date().getFullYear();

        const porcentaje = Math.min(data.porcentaje, 100);
        const estadoClass = data.estado === 'excedido' ? 'danger' : data.estado === 'alerta' ? 'warning' : 'success';
        const estadoIcon = data.estado === 'excedido' ? '🔴' : data.estado === 'alerta' ? '⚠️' : '✅';

        const html = `
            <div class="presupuesto-summary">
                <div class="presupuesto-amounts">
                    <div class="amount-item">
                        <div class="amount-label">Gastado</div>
                        <div class="amount-value">$${parseFloat(data.gastado).toLocaleString('es-MX', {minimumFractionDigits: 2})}</div>
                    </div>
                    <div class="amount-divider"></div>
                    <div class="amount-item">
                        <div class="amount-label">Presupuesto</div>
                        <div class="amount-value">$${parseFloat(data.presupuesto).toLocaleString('es-MX', {minimumFractionDigits: 2})}</div>
                    </div>
                </div>
                
                <div class="presupuesto-bar">
                    <div class="bar-track">
                        <div class="bar-fill ${estadoClass}" style="width: ${porcentaje}%">
                            <span class="bar-label">${data.porcentaje.toFixed(1)}%</span>
                        </div>
                    </div>
                </div>
                
                <div class="presupuesto-footer">
                    <div class="presupuesto-status ${estadoClass}">
                        ${estadoIcon} ${data.estado === 'excedido' ? 'Presupuesto Excedido' : data.estado === 'alerta' ? 'Cerca del Límite' : 'Dentro del Presupuesto'}
                    </div>
                    <div class="presupuesto-projection">
                        <span class="projection-label">Proyección mes:</span>
                        <span class="projection-value ${data.diferencia > 0 ? 'negative' : 'positive'}">
                            $${parseFloat(data.proyeccion).toLocaleString('es-MX', {minimumFractionDigits: 2})}
                            ${data.diferencia !== 0 ? `(${data.diferencia > 0 ? '+' : ''}$${parseFloat(data.diferencia).toLocaleString('es-MX', {minimumFractionDigits: 0})})` : ''}
                        </span>
                    </div>
                    <div class="presupuesto-days">Día ${data.dia_actual} de ${data.dias_del_mes}</div>
                </div>
            </div>
        `;
        
        container.innerHTML = html;
    } catch (error) {
        debug.error('Error al cargar presupuesto tracking:', error);
        document.getElementById('presupuestoContent').innerHTML = '<div class="error-message">Error al cargar datos</div>';
    }
}

async function actualizarInsights() {
    try {
        const qs = joinQueryParts([getDateFilterQuery(), getTipoUnidadParam(), getCedisParam(), `_t=${Date.now()}`]);
        const response = await fetch('api/get_insights.php?' + qs, { 
            credentials: 'same-origin', 
            cache: 'no-store' 
        });
        const data = await response.json();
        
        if (data.success) {
            renderTopRutas(data.top_rutas);
            renderAlertas(data.alertas_criticas);
            renderTendenciaDia(data.tendencia_dia);
        }
    } catch (error) {
        debug.error('Error al cargar insights:', error);
    }
}

function renderTopRutas(rutas) {
    const container = document.getElementById('topRutasContent');
    if (!container) return;

    if (!rutas || rutas.length === 0) {
        container.innerHTML = '<div class="insight-empty">No hay datos suficientes</div>';
        return;
    }

    const medals = ['🥇', '🥈', '🥉'];
    const html = rutas.map((ruta, index) => `
        <div class="insight-item">
            <div class="insight-medal">${medals[index]}</div>
            <div class="insight-details">
                <div class="insight-ruta">${ruta.ruta || 'Sin ruta'}</div>
                <div class="insight-metric">${parseFloat(ruta.rendimiento_promedio).toFixed(2)} km/L</div>
            </div>
            <div class="insight-badge">${parseInt(ruta.total_cargas)} cargas</div>
        </div>
    `).join('');

    container.innerHTML = html;
}

function renderAlertas(alertas) {
    const container = document.getElementById('alertasContent');
    if (!container) return;

    if (!alertas || alertas.length === 0) {
        container.innerHTML = '<div class="insight-success">✅ Sin alertas críticas</div>';
        return;
    }

    const html = `
        <div class="insight-alerta-count">${alertas.length} unidad${alertas.length > 1 ? 'es' : ''} con rendimiento crítico</div>
        ${alertas.slice(0, 3).map(alerta => `
            <div class="insight-item alerta">
                <div class="insight-details">
                    <div class="insight-ruta">${alerta.numero_unidad} - ${alerta.ruta || 'Sin ruta'}</div>
                    <div class="insight-metric">${parseFloat(alerta.rendimiento).toFixed(2)} km/L</div>
                </div>
                <div class="insight-badge danger">${alerta.fecha}</div>
            </div>
        `).join('')}
    `;

    container.innerHTML = html;
}

function renderTendenciaDia(tendencia) {
    const container = document.getElementById('tendenciaDiaContent');
    if (!container) return;

    const { hoy, semanal, diferencias } = tendencia;

    const rendimientoIcon = diferencias.rendimiento > 0 ? '↑' : diferencias.rendimiento < 0 ? '↓' : '━';
    const rendimientoClass = diferencias.rendimiento > 0 ? 'positive' : diferencias.rendimiento < 0 ? 'negative' : 'neutral';

    const cargasIcon = diferencias.cargas > 0 ? '↑' : diferencias.cargas < 0 ? '↓' : '━';
    const cargasClass = diferencias.cargas > 0 ? 'positive' : diferencias.cargas < 0 ? 'negative' : 'neutral';

    const html = `
        <div class="tendencia-grid">
            <div class="tendencia-item">
                <div class="tendencia-label">Rendimiento</div>
                <div class="tendencia-value">${parseFloat(hoy.rendimiento_hoy || 0).toFixed(2)} km/L</div>
                <div class="tendencia-diff ${rendimientoClass}">
                    <span>${rendimientoIcon}</span> ${Math.abs(diferencias.rendimiento).toFixed(1)}%
                </div>
            </div>
            <div class="tendencia-item">
                <div class="tendencia-label">Cargas</div>
                <div class="tendencia-value">${parseInt(hoy.cargas_hoy || 0)}</div>
                <div class="tendencia-diff ${cargasClass}">
                    <span>${cargasIcon}</span> ${Math.abs(diferencias.cargas).toFixed(0)}%
                </div>
            </div>
            <div class="tendencia-item">
                <div class="tendencia-label">Litros</div>
                <div class="tendencia-value">${new Intl.NumberFormat('es-MX').format(Math.round(hoy.litros_hoy || 0))}</div>
                <div class="tendencia-info">vs promedio 7d</div>
            </div>
        </div>
    `;

    container.innerHTML = html;
}

async function actualizarHeatmap() {
    const container = document.getElementById('heatmapContainer');
    if (!container) return;

    try {
        const qs = joinQueryParts([getDateFilterQuery(), getTipoUnidadParam(), getCedisParam(), `_t=${Date.now()}`]);
        const response = await fetch('api/get_heatmap_data.php?' + qs, { 
            credentials: 'same-origin', 
            cache: 'no-store' 
        });
        const data = await response.json();
        
        if (data.success) {
            renderHeatmap(data);
        } else {
            container.innerHTML = '<div class="heatmap-error">Error al cargar datos</div>';
        }
    } catch (error) {
        debug.error('Error al cargar heatmap:', error);
        container.innerHTML = '<div class="heatmap-error">Error al cargar mapa de calor</div>';
    }
}

function renderHeatmap(data) {
    const container = document.getElementById('heatmapContainer');
    if (!container) return;

    const { matriz, rutas, dias, stats } = data;

    if (!rutas || rutas.length === 0) {
        container.innerHTML = '<div class="heatmap-empty">No hay datos suficientes para mostrar</div>';
        return;
    }

    // Función para calcular el color según los litros
    function getHeatColor(litros, min, max) {
        if (litros === 0) return '#f5f5f5';
        
        const normalized = (litros - min) / (max - min || 1);
        
        // Gradiente de blanco -> amarillo -> naranja -> rojo
        if (normalized < 0.25) {
            const t = normalized / 0.25;
            return interpolateColor('#fff9e6', '#fff3cd', t);
        } else if (normalized < 0.5) {
            const t = (normalized - 0.25) / 0.25;
            return interpolateColor('#fff3cd', '#ffe082', t);
        } else if (normalized < 0.75) {
            const t = (normalized - 0.5) / 0.25;
            return interpolateColor('#ffe082', '#ff9800', t);
        } else {
            const t = (normalized - 0.75) / 0.25;
            return interpolateColor('#ff9800', '#f44336', t);
        }
    }

    function interpolateColor(color1, color2, factor) {
        const c1 = hexToRgb(color1);
        const c2 = hexToRgb(color2);
        const r = Math.round(c1.r + factor * (c2.r - c1.r));
        const g = Math.round(c1.g + factor * (c2.g - c1.g));
        const b = Math.round(c1.b + factor * (c2.b - c1.b));
        return `rgb(${r}, ${g}, ${b})`;
    }

    function hexToRgb(hex) {
        const result = /^#?([a-f\d]{2})([a-f\d]{2})([a-f\d]{2})$/i.exec(hex);
        return result ? {
            r: parseInt(result[1], 16),
            g: parseInt(result[2], 16),
            b: parseInt(result[3], 16)
        } : { r: 255, g: 255, b: 255 };
    }

    // Generar tabla HTML
    let html = '<div class="heatmap-scroll"><table class="heatmap-table">';
    
    // Header con días
    html += '<thead><tr><th class="heatmap-ruta-header">Ruta</th>';
    dias.forEach(dia => {
        html += `<th class="heatmap-dia-header">${dia}</th>`;
    });
    html += '</tr></thead><tbody>';

    // Filas por ruta
    rutas.forEach(ruta => {
        html += `<tr><td class="heatmap-ruta-cell">${ruta}</td>`;
        
        const rutaData = matriz[ruta] || [];
        rutaData.forEach((diaData, index) => {
            const litros = diaData.litros || 0;
            const color = getHeatColor(litros, stats.min_litros, stats.max_litros);
            const textColor = litros > stats.max_litros * 0.6 ? '#ffffff' : '#1a1a1a';
            
            const tooltipData = litros > 0 ? 
                `${Math.round(litros)} L\n${diaData.cargas || 0} cargas\n${(diaData.rendimiento || 0).toFixed(2)} km/L` : 
                'Sin datos';
            
            html += `<td class="heatmap-cell" 
                style="background-color: ${color}; color: ${textColor}"
                title="${tooltipData}"
                data-litros="${litros}">
                ${litros > 0 ? Math.round(litros) : '-'}
            </td>`;
        });
        
        html += '</tr>';
    });

    html += '</tbody></table></div>';
    container.innerHTML = html;
}

// Variables globales para ordenamiento
let ordenActualComparativa = 'ruta'; // 'ruta', 'ahorro', 'exceso'
let datosComparativaCache = null;
const RUTAS_EXCLUIDAS_KPI = new Set(['125']);

function rutaExcluidaEnKPI(ruta) {
    const key = String(ruta || '').trim().toUpperCase();
    return RUTAS_EXCLUIDAS_KPI.has(key);
}

function parseISODateLocal(isoDate) {
    if (!isoDate || !/^\d{4}-\d{2}-\d{2}$/.test(String(isoDate))) return null;
    const [y, m, d] = String(isoDate).split('-').map(n => parseInt(n, 10));
    if (!y || !m || !d) return null;
    return new Date(y, m - 1, d);
}

function endOfDayLocal(date) {
    const d = new Date(date);
    d.setHours(23, 59, 59, 999);
    return d;
}

function getCutoffDateForRange(startISO, endISO) {
    const start = parseISODateLocal(startISO);
    const end = parseISODateLocal(endISO);
    if (!start || !end) return endOfDayLocal(new Date());

    const now = new Date();
    const todayEnd = endOfDayLocal(new Date(now.getFullYear(), now.getMonth(), now.getDate()));
    const endEnd = endOfDayLocal(end);

    // Si la semana/rango está en el futuro, no hay acumulado "a la fecha"
    if (todayEnd < start) {
        const beforeStart = new Date(start);
        beforeStart.setHours(0, 0, 0, 0);
        beforeStart.setMilliseconds(beforeStart.getMilliseconds() - 1);
        return beforeStart;
    }

    return (todayEnd < endEnd) ? todayEnd : endEnd;
}

function isDayIndexIncluded(mondayDate, idx, cutoffDate) {
    if (!mondayDate || !cutoffDate) return true;
    const base = new Date(mondayDate);
    const day = new Date(base);
    day.setDate(base.getDate() + idx);
    return endOfDayLocal(day) <= cutoffDate;
}

function getWeekdayOccurrenceCounts(startISO, endISO, cutoffDate = null) {
    const counts = [0, 0, 0, 0, 0, 0, 0];
    const start = parseISODateLocal(startISO);
    const end = parseISODateLocal(endISO);
    if (!start || !end) return counts;

    const limitEnd = new Date(end);
    if (cutoffDate instanceof Date && Number.isFinite(cutoffDate.getTime())) {
        const cutoffLocal = new Date(cutoffDate);
        cutoffLocal.setHours(23, 59, 59, 999);
        if (cutoffLocal < limitEnd) {
            limitEnd.setTime(cutoffLocal.getTime());
        }
    }

    if (limitEnd < start) return counts;

    const cur = new Date(start);
    cur.setHours(0, 0, 0, 0);
    limitEnd.setHours(23, 59, 59, 999);

    while (cur <= limitEnd) {
        const dow = cur.getDay();
        const phpDow = dow === 0 ? 6 : dow - 1;
        counts[phpDow] += 1;
        cur.setDate(cur.getDate() + 1);
    }

    return counts;
}

async function actualizarComparativaPresupuestoRutaSemanal() {
    const container = document.getElementById('comparativaMatrizBody');
    if (!container) return;

    let start = selectedWeekStart;
    let end = selectedWeekEnd;
    let mondayDate = null;

    if (!start || !end) {
        const r = getWeekRangeFromISOWeek(selectedWeek || getISOWeekString(new Date()));
        start = r.start;
        end = r.end;
        mondayDate = r.monday;
    } else {
        const r = getWeekRangeFromISOWeek(selectedWeek || getISOWeekString(new Date()));
        mondayDate = r.monday;
    }

    try {
        const cedis = selectedCedis || '0';
        const qsComparativa = joinQueryParts([
            `desde=${encodeURIComponent(start)}`,
            `hasta=${encodeURIComponent(end)}`,
            `cedis=${encodeURIComponent(cedis)}`,
            typeof getTipoUnidadParam === 'function' ? getTipoUnidadParam() : '',
            typeof getSeveridadParam === 'function' ? getSeveridadParam() : '',
            `_t=${Date.now()}`
        ]);
        const urlComparativa = `api/get_comparativa_presupuesto_ruta.php?${qsComparativa}`;

        const fetchJsonSafe = async (url) => {
            const res = await fetch(url, { credentials: 'same-origin', cache: 'no-store' });
            const text = await res.text();
            try {
                return { ok: res.ok, data: JSON.parse(text), text, status: res.status };
            } catch (err) {
                return { ok: false, data: null, text, status: res.status };
            }
        };

        const compResp = await fetchJsonSafe(urlComparativa);
        if (!(compResp.ok && compResp.data && compResp.data.success)) {
            const msg = (compResp.data && compResp.data.message)
                ? compResp.data.message
                : 'Error al cargar comparativa';
            container.innerHTML = `<div style="text-align:center; padding: 2rem; color:#d32f2f;">${msg}</div>`;
            return;
        }

        const data = compResp.data;
        const filas = Array.isArray(data.filas) ? data.filas : [];
        if (!filas.length) {
            container.innerHTML = '<div style="text-align:center; padding: 2rem; color:#757575;">Sin datos en la semana</div>';
            const cutoff = getCutoffDateForRange(start, end);
            const weekdayCounts = getWeekdayOccurrenceCounts(start, end, cutoff);
            actualizarKPIsPresupuesto(new Map(), mondayDate, data.precio_promedio || 24.50, cutoff, weekdayCounts);
            return;
        }

        const map = new Map();
        for (const r of filas) {
            const ruta = String(r.ruta || '');
            const dia = Number(r.dia_semana);
            if (!ruta || !Number.isInteger(dia) || dia < 0 || dia > 6) continue;
            if (rutaExcluidaEnKPI(ruta)) continue;
            if (!map.has(ruta)) map.set(ruta, Array.from({ length: 7 }, () => ({ p: null, c: 0, r: null, d: 0 })));
            const arr = map.get(ruta);
            const p = (r.litros_presupuesto === null || r.litros_presupuesto === undefined) ? null : Number(r.litros_presupuesto);
            const c = Number(r.litros_cargados);
            const d = Number(r.dias_operados || 0);
            const rend = r.rendimiento !== null && r.rendimiento !== undefined ? Number(r.rendimiento) : null;
            arr[dia] = {
                p: Number.isFinite(p) ? p : null,
                c: Number.isFinite(c) ? c : 0,
                r: Number.isFinite(rend) ? rend : null,
                d: Number.isFinite(d) ? d : 0,
            };
        }

        const precioPromedio = data.precio_promedio || 24.50;
        const cutoff = getCutoffDateForRange(start, end);
        const weekdayCounts = getWeekdayOccurrenceCounts(start, end, cutoff);

        datosComparativaCache = { map, mondayDate, precioPromedio, cutoff, weekdayCounts, start, end };

        actualizarKPIsPresupuesto(map, mondayDate, precioPromedio, cutoff, weekdayCounts);
        renderizarTablaComparativa(map, mondayDate, precioPromedio, cutoff, weekdayCounts);

    } catch (e) {
        debug.error('Error comparativa semanal:', e);
        const msg = e && e.message ? e.message : 'Error al cargar comparativa';
        container.innerHTML = `<div style="text-align:center; padding: 2rem; color:#d32f2f;">${msg}</div>`;
    }
}

function actualizarKPIsPresupuesto(map, mondayDate, precioPromedio, cutoffDate, weekdayCounts = null) {
    let totalAhorro = 0;
    let totalExceso = 0;
    let totalPresupuesto = 0;
    let totalCargado = 0;
    let rutasConPresupuesto = 0;
    let rutasEnAhorro = 0;
    let rutasEnExceso = 0;
    
    for (const [ruta, arr] of map.entries()) {
        if (rutaExcluidaEnKPI(ruta)) continue;

        let ahorroRuta = 0;
        let excesoRuta = 0;
        let tienePresupuesto = false;
        let rutaEvaluada = false;

        for (let idx = 0; idx < arr.length; idx++) {
            const cell = arr[idx];
            // En vez de usar el conteo estático de días posibles (weekdayCounts), 
            // usamos la cantidad real de días operados devuelta por la BD.
            // Asi coincide exactamente con el "Presupuesto Operado" del módulo Estado Diario.
            const ocurrencias = cell.d > 0 ? cell.d : 0;

            if (cell.p !== null) {
                tienePresupuesto = true;

                // Si no hay cargas (real=0), no asumimos “ahorro”.
                // Evita inflar KPIs cuando la ruta no operó o faltan registros.
                if (!(cell.c > 0) || ocurrencias === 0) {
                    continue;
                }

                rutaEvaluada = true;
                const presupuestoAcumulado = cell.p * ocurrencias;
                totalPresupuesto += presupuestoAcumulado;
                totalCargado += cell.c;
                
                const dif = cell.c - presupuestoAcumulado;
                if (dif < 0) {
                    ahorroRuta += Math.abs(dif);
                } else if (dif > 0) {
                    excesoRuta += dif;
                }
            } else if (cell.c > 0) {
                // Si operó pero no hay presupuesto, todo el consumo se va a exceso.
                rutaEvaluada = true;
                totalCargado += cell.c;
                excesoRuta += cell.c;
            }
        }
        
        // Solo contamos rutas “evaluadas” (con presupuesto y al menos una carga)
        if (tienePresupuesto && rutaEvaluada) {
            rutasConPresupuesto++;
            totalAhorro += ahorroRuta;
            totalExceso += excesoRuta;
            
            if (ahorroRuta > excesoRuta) rutasEnAhorro++;
            else if (excesoRuta > ahorroRuta) rutasEnExceso++;
        }
    }
    
    // Usar precio promedio real del período
    const precio = precioPromedio || 24.50;
    
    // Actualizar KPIs en el DOM
    document.getElementById('kpiTotalAhorro').textContent = totalAhorro.toFixed(1) + ' L';
    document.getElementById('kpiTotalAhorroMXN').textContent = `≈ $${(totalAhorro * precio).toLocaleString('es-MX', {minimumFractionDigits: 2, maximumFractionDigits: 2})} MXN ($${precio.toFixed(2)}/L)`;
    
    document.getElementById('kpiTotalExceso').textContent = totalExceso.toFixed(1) + ' L';
    document.getElementById('kpiTotalExcesoMXN').textContent = `≈ $${(totalExceso * precio).toLocaleString('es-MX', {minimumFractionDigits: 2, maximumFractionDigits: 2})} MXN ($${precio.toFixed(2)}/L)`;
    
    const balanceNeto = totalAhorro - totalExceso;
    const balanceNetoEl = document.getElementById('kpiBalanceNeto');
    balanceNetoEl.textContent = (balanceNeto >= 0 ? '+' : '') + balanceNeto.toFixed(1) + ' L';
    balanceNetoEl.style.color = balanceNeto >= 0 ? '#059669' : '#dc2626';
    document.getElementById('kpiBalanceNetoMXN').textContent = `≈ ${balanceNeto >= 0 ? '+' : ''}$${(balanceNeto * precio).toLocaleString('es-MX', {minimumFractionDigits: 2, maximumFractionDigits: 2})} MXN`;
    
    document.getElementById('kpiTotalPresupuestado').textContent = totalPresupuesto.toFixed(1) + ' L';
    document.getElementById('kpiTotalPresupuestadoMXN').textContent = `≈ $${(totalPresupuesto * precio).toLocaleString('es-MX', {minimumFractionDigits: 2, maximumFractionDigits: 2})} MXN`;

    document.getElementById('kpiTotalConsumido').textContent = totalCargado.toFixed(1) + ' L';
    document.getElementById('kpiTotalConsumidoMXN').textContent = `≈ $${(totalCargado * precio).toLocaleString('es-MX', {minimumFractionDigits: 2, maximumFractionDigits: 2})} MXN`;
}

function ordenarComparativa(tipo) {
    if (!datosComparativaCache) return;
    
    ordenActualComparativa = tipo;
    
    // Actualizar botones activos
    document.getElementById('btnOrdenRuta').classList.remove('btn-primary');
    document.getElementById('btnOrdenRuta').classList.add('btn-secondary');
    document.getElementById('btnOrdenAhorro').classList.remove('btn-primary');
    document.getElementById('btnOrdenAhorro').classList.add('btn-secondary');
    document.getElementById('btnOrdenExceso').classList.remove('btn-primary');
    document.getElementById('btnOrdenExceso').classList.add('btn-secondary');
    
    if (tipo === 'ruta') {
        document.getElementById('btnOrdenRuta').classList.remove('btn-secondary');
        document.getElementById('btnOrdenRuta').classList.add('btn-primary');
    } else if (tipo === 'ahorro') {
        document.getElementById('btnOrdenAhorro').classList.remove('btn-secondary');
        document.getElementById('btnOrdenAhorro').classList.add('btn-primary');
    } else if (tipo === 'exceso') {
        document.getElementById('btnOrdenExceso').classList.remove('btn-secondary');
        document.getElementById('btnOrdenExceso').classList.add('btn-primary');
    }
    
    renderizarTablaComparativa(
        datosComparativaCache.map,
        datosComparativaCache.mondayDate,
        datosComparativaCache.precioPromedio,
        datosComparativaCache.cutoff,
        datosComparativaCache.weekdayCounts
    );
}

function renderizarTablaComparativa(map, mondayDate, precioPromedio, cutoffDate, weekdayCounts = null) {
    const container = document.getElementById('comparativaMatrizBody');
    if (!container) return;

    // Días y fechas
    const dias = ['Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb', 'Dom'];
    const fechas = [];
    const base = mondayDate ? new Date(mondayDate) : new Date();
    for (let i = 0; i < 7; i++) {
        const d = new Date(base);
        d.setDate(base.getDate() + i);
        const dd = String(d.getDate()).padStart(2, '0');
        const mm = String(d.getMonth() + 1).padStart(2, '0');
        fechas.push(`${dd}/${mm}`);
    }

    // Calcular totales por ruta para ordenamiento
    const rutasConTotales = [];
    for (const [ruta, arr] of map.entries()) {
        let totalAhorro = 0;
        let totalExceso = 0;
        let totalPresupuesto = 0;
        let totalCargado = 0;

        for (let idx = 0; idx < arr.length; idx++) {
            const cell = arr[idx];
            const ocurrencias = cell.d > 0 ? cell.d : 0;
            if (ocurrencias <= 0) continue;

            if (cell.p !== null) {
                const presupuestoAcumulado = cell.p * ocurrencias;
                totalPresupuesto += presupuestoAcumulado;
                totalCargado += cell.c;
                // Si no hay cargas, no lo tratamos como “ahorro” automático.
                if (cell.c > 0) {
                    const dif = cell.c - presupuestoAcumulado;
                    if (dif < 0) totalAhorro += Math.abs(dif);
                    else if (dif > 0) totalExceso += dif;
                }
            } else if (cell.c > 0) {
                totalCargado += cell.c;
                totalExceso += cell.c;
            }
        }
        
        rutasConTotales.push({ ruta, arr, totalAhorro, totalExceso, totalPresupuesto, totalCargado });
    }
    
    // Ordenar según criterio seleccionado
    if (ordenActualComparativa === 'ahorro') {
        rutasConTotales.sort((a, b) => b.totalAhorro - a.totalAhorro);
    } else if (ordenActualComparativa === 'exceso') {
        rutasConTotales.sort((a, b) => b.totalExceso - a.totalExceso);
    } else {
        rutasConTotales.sort((a, b) => a.ruta.localeCompare(b.ruta));
    }

    const fmt = (v) => (v === null || v === undefined || !Number.isFinite(Number(v))) ? '-' : Number(v).toFixed(1);

    // Renderizar cards por ruta - versión compacta (detalle en popup)
    const cardsHTML = rutasConTotales.map(({ruta, arr, totalAhorro, totalExceso, totalPresupuesto, totalCargado}) => {
        const cumplimiento = totalPresupuesto > 0 ? (totalCargado / totalPresupuesto) * 100 : 0;
        const balanceNeto = totalAhorro - totalExceso;

        const fmtL = (v) => {
            const n = Number(v);
            if (!Number.isFinite(n)) return '0';
            return String(Math.round(n));
        };
        const fmtPct = (v) => {
            const n = Number(v);
            if (!Number.isFinite(n)) return '0';
            return String(Math.round(n));
        };
        
        // Determinar estado general de la ruta
        let estadoClass, estadoTexto;
        if (totalPresupuesto === 0) {
            estadoClass = 'neutral';
            estadoTexto = 'Sin presupuesto';
        } else if (totalCargado <= 0) {
            estadoClass = 'neutral';
            estadoTexto = 'Pendiente';
        } else if (balanceNeto > 0) {
            estadoClass = 'positivo';
            estadoTexto = `A:${fmtL(balanceNeto)}L`;
        } else if (balanceNeto < 0) {
            estadoClass = 'negativo';
            estadoTexto = `X:${fmtL(Math.abs(balanceNeto))}L`;
        } else {
            estadoClass = 'neutral';
            estadoTexto = 'En presupuesto';
        }

        const rutaSafe = escapeJs(ruta);
        return `
            <div class="ruta-card ${estadoClass}" onclick="abrirModalPresDetalle('${rutaSafe}')" style="cursor:pointer;">
                <div class="ruta-header" style="padding-bottom: 0;">
                    <div class="ruta-info">
                        <span class="ruta-numero">${escapeHtml(ruta)}</span>
                        <span class="ruta-stats">P:${fmtL(totalPresupuesto)} · R:${fmtL(totalCargado)} · E:<span class="${cumplimiento > 100 ? 'text-danger' : cumplimiento > 0 ? 'text-success' : ''}">${fmtPct(cumplimiento)}%</span></span>
                    </div>
                    <div class="ruta-balance-box ${estadoClass}">
                        <span>${estadoClass === 'neutral' ? estadoTexto : estadoTexto}</span>
                    </div>
                </div>
            </div>
        `;
    }).join('');

    container.innerHTML = `
        <div class="comparativa-header">
            <div class="leyenda">
                <span class="leyenda-item"><span class="dot positivo"></span> Ahorro</span>
                <span class="leyenda-item"><span class="dot negativo"></span> Exceso</span>
                <span class="leyenda-item"><span class="dot pendiente"></span> Pendiente</span>
            </div>
        </div>
        <div class="rutas-lista">
            ${cardsHTML || '<div class="empty-state">No hay datos para mostrar</div>'}
        </div>
    `;
}

function cerrarModalPresDetalle() {
    const modal = document.getElementById('presDetalleModal');
    if (!modal) return;
    modal.style.display = 'none';
    modal.classList.remove('active');
    setModalOpenState(false);
}

function initPresupuestosModalClose() {
    const modal = document.getElementById('presDetalleModal');
    if (!modal) return;

    // Cerrar al hacer click fuera
    modal.addEventListener('click', (e) => {
        if (e.target === modal) cerrarModalPresDetalle();
    });

    // Cerrar con ✕ (por si el onclick inline falla)
    const closeBtn = modal.querySelector('.modal-close');
    if (closeBtn) {
        closeBtn.addEventListener('click', (e) => {
            e.preventDefault();
            e.stopPropagation();
            cerrarModalPresDetalle();
        });
    }
}

function abrirModalPresDetalle(ruta) {
    const modal = document.getElementById('presDetalleModal');
    const titulo = document.getElementById('presDetalleTitulo');
    const subtitulo = document.getElementById('presDetalleSubtitulo');
    const body = document.getElementById('presDetalleBody');
    if (!modal || !titulo || !subtitulo || !body) return;
    if (!datosComparativaCache || !datosComparativaCache.map) return;

    const arr = datosComparativaCache.map.get(String(ruta)) || null;
    if (!arr) return;

    const dias = ['Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb', 'Dom'];
    const weekdayCounts = Array.isArray(datosComparativaCache.weekdayCounts)
        ? datosComparativaCache.weekdayCounts
        : [1, 1, 1, 1, 1, 1, 1];
    const rangeStart = String(datosComparativaCache.start || '').trim();
    const rangeEnd = String(datosComparativaCache.end || '').trim();
    const esRangoPersonalizado = Boolean(rangeStart && rangeEnd && rangeStart !== rangeEnd);
    const fechas = [];
    const base = datosComparativaCache.mondayDate ? new Date(datosComparativaCache.mondayDate) : new Date();
    for (let i = 0; i < 7; i++) {
        const d = new Date(base);
        d.setDate(base.getDate() + i);
        const dd = String(d.getDate()).padStart(2, '0');
        const mm = String(d.getMonth() + 1).padStart(2, '0');
        fechas.push(`${dd}/${mm}`);
    }

    const fmt = (v) => (v === null || v === undefined || !Number.isFinite(Number(v))) ? '-' : Number(v).toFixed(1);
    const fmtL = (v) => {
        const n = Number(v);
        if (!Number.isFinite(n)) return '-';
        return fmt(n) + ' L';
    };

    const diasHTML = arr.map((cell, idx) => {
        const presu = cell.p;
        const carga = Number(cell.c || 0);
        const rend = cell.r;
        const ocurrencias = (cell.d > 0) ? cell.d : 0;
        const mostrarDia = ocurrencias > 0 || carga > 0 || (presu !== null && esRangoPersonalizado === false);
        const presupuestoAcumulado = (presu !== null && mostrarDia && ocurrencias > 0) ? (Number(presu) * ocurrencias) : null;

        const diaLabelExtra = ocurrencias > 1 ? `x${ocurrencias}` : '';
        const fechaLabel = esRangoPersonalizado ? '' : (fechas[idx] || '');

        let cellClass = '';
        let difClass = 'neutral';
        let difText = '—';
        let presuText = '—';
        let realText = '—';

        if (!mostrarDia && presu === null && carga <= 0) {
            cellClass = 'vacia';
        } else {
            presuText = (presupuestoAcumulado === null) ? '-' : `${fmtL(presupuestoAcumulado)}`;
            realText = (carga > 0) ? fmtL(carga) : '—';

            if (presupuestoAcumulado !== null) {
                if (carga <= 0) {
                    difClass = 'pendiente';
                    difText = 'Pendiente';
                } else {
                    const dif = carga - presupuestoAcumulado;
                    if (Math.abs(dif) < 0.0001) {
                        difClass = 'neutral';
                        difText = '0.0';
                    } else if (dif < 0) {
                        // Ahorro
                        difClass = 'positivo';
                        difText = `A:${fmt(Math.abs(dif))}`;
                    } else {
                        // Exceso
                        difClass = 'negativo';
                        difText = `X:${fmt(dif)}`;
                    }
                }
            } else if (carga > 0) {
                // Hubo consumo real pero sin presupuesto => todo es exceso
                difClass = 'negativo';
                difText = `X:${fmt(carga)}`;
                cellClass = 'alerta';
            } else {
                difClass = 'neutral';
                difText = '—';
            }
        }

        const rendText = (!mostrarDia)
            ? ''
            : ((rend !== null && rend !== undefined && Number.isFinite(Number(rend)))
                ? `${Number(rend).toFixed(1)} km/L`
                : '-');

        const headerSecondLineParts = [];
        if (fechaLabel) headerSecondLineParts.push(`<span class="dia-fecha">${escapeHtml(fechaLabel)}</span>`);
        if (diaLabelExtra) headerSecondLineParts.push(`<span class="dia-fecha">${escapeHtml(diaLabelExtra)}</span>`);

        return `
            <div class="dia-celda ${cellClass}">
                <div class="dia-header">
                    <span>${escapeHtml(dias[idx])}</span>
                    ${headerSecondLineParts.join('')}
                </div>
                <div class="celda-presu">P: ${escapeHtml(presuText)}</div>
                <div class="celda-carga">${escapeHtml(realText)}</div>
                <div class="celda-dif ${difClass}">${escapeHtml(difText)}</div>
                <div class="celda-rend">${escapeHtml(rendText)}</div>
            </div>
        `;
    }).join('');

    titulo.textContent = `Ruta ${ruta}`;
    if (rangeStart && rangeEnd) {
        subtitulo.textContent = `${formatDateHumanISO(rangeStart)} → ${formatDateHumanISO(rangeEnd)}`;
    } else {
        subtitulo.textContent = `${fechas[0]} → ${fechas[5]}`;
    }
    body.innerHTML = `
        <div class="ruta-card neutral">
            <div class="dias-grid">
                ${diasHTML}
            </div>
        </div>
    `;

    modal.style.display = 'flex';
    modal.classList.add('active');
    setModalOpenState(true);
}

function toggleRutaExpand(header) {
    const card = header.closest('.ruta-card');
    const contenido = card.querySelector('.ruta-contenido');
    const expandIcon = card.querySelector('.expand-icon');
    
    if (contenido.classList.contains('expanded')) {
        contenido.classList.remove('expanded');
        expandIcon.textContent = '▼';
    } else {
        contenido.classList.add('expanded');
        expandIcon.textContent = '▲';
    }
}

async function cargarPresupuestoMatriz() {
    const tbody = document.getElementById('presupuestoMatrizTable');
    if (!tbody) return;

    try {
        const qs = joinQueryParts([getCedisParam(), `_t=${Date.now()}`]);
        const [rutasRes, presupRes] = await Promise.all([
            fetch('api/get_rutas.php?' + qs, { credentials: 'same-origin', cache: 'no-store' }),
            fetch('api/get_presupuestos_ruta_semanal.php?' + qs, { credentials: 'same-origin', cache: 'no-store' })
        ]);

        const rutasData = await rutasRes.json();
        const presupData = await presupRes.json();

        if (!rutasData.success) {
            tbody.innerHTML = `<tr><td colspan="8" style="text-align:center; padding: 1rem; color:#d32f2f;">${rutasData.message || 'Error al cargar rutas'}</td></tr>`;
            return;
        }
        if (!presupData.success) {
            tbody.innerHTML = `<tr><td colspan="8" style="text-align:center; padding: 1rem; color:#d32f2f;">${presupData.message || 'Error al cargar presupuestos'}</td></tr>`;
            return;
        }

        const rutas = rutasData.rutas || [];
        const presupuestos = presupData.presupuestos || [];

        if (!rutas.length) {
            tbody.innerHTML = '<tr><td colspan="8" style="text-align:center; padding: 1rem; color:#757575;">No hay rutas activas</td></tr>';
            return;
        }

        // map: ruta|dia -> litros
        const map = new Map();
        for (const p of presupuestos) {
            const ruta = String(p.ruta || '');
            const dia = Number(p.dia_semana);
            if (!ruta || !Number.isInteger(dia)) continue;
            map.set(`${ruta}|${dia}`, Number(p.litros_presupuesto));
        }

        tbody.innerHTML = rutas.map(rutaRaw => {
            const ruta = String(rutaRaw);
            const cells = [];
            for (let dia = 0; dia <= 5; dia++) {
                const val = map.get(`${ruta}|${dia}`);
                const safeVal = Number.isFinite(val) ? String(val) : '';
                cells.push(`<td><input data-ruta="${escapeHtml(ruta)}" data-dia="${dia}" class="presupuesto-cell" type="number" min="0" step="0.01" value="${escapeHtml(safeVal)}" style="width: 90px; padding: 0.35rem 0.5rem; border: 1px solid var(--border-color); border-radius: 8px;"></td>`);
            }

            return `
                <tr>
                    <td><strong>${escapeHtml(ruta)}</strong></td>
                    ${cells.join('')}
                    <td>
                        <button class="btn-primary" type="button" onclick="guardarPresupuestoSemanaRuta('${escapeJs(ruta)}')">Guardar</button>
                    </td>
                </tr>
            `;
        }).join('');
    } catch (e) {
        debug.error('Error cargarPresupuestoMatriz:', e);
        tbody.innerHTML = '<tr><td colspan="9" style="text-align:center; padding: 1rem; color:#d32f2f;">Error al cargar la tabla</td></tr>';
    }
}

async function guardarPresupuestoSemanaRuta(ruta) {
    const inputs = Array.from(document.querySelectorAll(`input.presupuesto-cell[data-ruta="${cssEscape(ruta)}"]`));
    if (!inputs.length) {
        alert('No se encontraron celdas para esa ruta');
        return;
    }

    const litros_por_dia = {};
    for (const inp of inputs) {
        const dia = Number(inp.getAttribute('data-dia'));
        const raw = String(inp.value ?? '').trim();
        if (!raw) continue;
        const num = Number(raw);
        if (!Number.isFinite(num) || num < 0) {
            alert('Hay litros inválidos en la fila');
            return;
        }
        litros_por_dia[String(dia)] = num;
    }

    try {
        const res = await fetch('api/guardar_presupuestos_ruta_semana.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            credentials: 'same-origin',
            body: JSON.stringify({ ruta, litros_por_dia })
        });
        const data = await res.json();
        if (!data.success) {
            alert(data.message || 'Error al guardar');
            return;
        }
        await actualizarComparativaPresupuestoRutaSemanal();
        alert('Presupuesto guardado');
    } catch (e) {
        debug.error('Error guardarPresupuestoSemanaRuta:', e);
        alert('Error al guardar');
    }
}

// Unidades faltantes modal
async function verUnidadesFaltantes() {
    try {
        // Si el dashboard ya no tiene modal (porque Faltantes es una pestaña), redirigir.
        const modalEl = document.getElementById('faltantesModal');
        if (!modalEl) {
            // Si estamos en la página dedicada, refrescar sin perder filtros.
            const page = document.body?.dataset?.page;
            if (page === 'faltantes') {
                await cargarFaltantesPage();
                return;
            }

            window.location.href = 'faltantes.php';
            return;
        }

        await cargarFaltantesEnVista(true);
        return;

        let url = 'api/get_unidades_sin_carga.php?' + joinQueryParts([getTipoUnidadParam(), getCedisParam()]);
        const tbody = document.getElementById('faltantesTable');
        const summary = document.getElementById('faltantesSummary');
        const rangeEl = document.getElementById('faltantesRange');
        const capturaEl = document.getElementById('faltantesCaptura');

        const days = getFaltantesDaysFromCurrentFilter();
        if (tbody) {
            tbody.innerHTML = '<tr><td colspan="6" class="loading-cell"><div class="spinner"></div><span>Cargando...</span></td></tr>';
        }
        if (capturaEl) {
            capturaEl.innerHTML = '';
            capturaEl.style.display = 'none';
        }

        if (days.length === 1) {
            const dayISO = days[0];
            const res = await fetch(url + `&desde=${encodeURIComponent(dayISO)}&hasta=${encodeURIComponent(dayISO)}&_t=${Date.now()}`, { credentials: 'same-origin', cache: 'no-store' });
            const data = await res.json();

            if (!data.success) {
                if (tbody) tbody.innerHTML = '<tr><td colspan="6" class="loading-cell" style="color: var(--danger);">Error al cargar unidades</td></tr>';
            } else {
                const sinCarga = data.unidades || [];
                const totalVenta = parseInt(data.total_venta) || 0;
                const conCarga = totalVenta - sinCarga.length;

                if (summary) {
                    summary.innerHTML = `
                        <div style="display: grid; grid-template-columns: repeat(3, 1fr); gap: 12px; margin-bottom: 16px;">
                            <div style="text-align: center; padding: 16px; background: #f8f9fa; border-radius: 8px; border: 1px solid #e5e7eb;">
                                <div style="font-size: 24px; font-weight: 700; color: #1a1a1a;">${totalVenta}</div>
                                <div style="font-size: 11px; color: #6b7280; text-transform: uppercase; letter-spacing: 0.5px;">Total</div>
                            </div>
                            <div style="text-align: center; padding: 16px; background: #ecfdf5; border-radius: 8px; border: 1px solid #a7f3d0;">
                                <div style="font-size: 24px; font-weight: 700; color: #059669;">${conCarga}</div>
                                <div style="font-size: 11px; color: #6b7280; text-transform: uppercase; letter-spacing: 0.5px;">Con Carga</div>
                            </div>
                            <div style="text-align: center; padding: 16px; background: #fef2f2; border-radius: 8px; border: 1px solid #fecaca;">
                                <div style="font-size: 24px; font-weight: 700; color: #dc2626;">${sinCarga.length}</div>
                                <div style="font-size: 11px; color: #6b7280; text-transform: uppercase; letter-spacing: 0.5px;">Sin Carga</div>
                            </div>
                        </div>
                    `;
                }

                if (rangeEl) {
                    const tipoLabel = selectedTipoUnidad === 'todas' ? 'Todas' : selectedTipoUnidad === 'utilitaria' ? 'Utilitarias' : 'Venta';
                    rangeEl.textContent = `${formatDateHumanISO(dayISO)} · ${tipoLabel}`;
                }

                const rows = sinCarga
                    .map(u => ({ ...u, fecha: dayISO }))
                    .sort((a, b) => String(a.ruta || '').localeCompare(String(b.ruta || '')) || String(a.numero_unidad || '').localeCompare(String(b.numero_unidad || '')));

                window.faltantesData = rows;

                if (!rows.length) {
                    if (tbody) tbody.innerHTML = '<tr><td colspan="6" class="loading-cell"><div style="color: #059669; font-weight: 500;">✓ No hay faltantes en el día</div></td></tr>';
                } else if (tbody) {
                    tbody.innerHTML = rows.map(u => `
                        <tr>
                            <td><strong>${escapeHtml(u.fecha || '')}</strong></td>
                            <td><strong>${escapeHtml(u.ruta || '-')}</strong></td>
                            <td>${escapeHtml(u.numero_unidad || '-')}</td>
                            <td>${escapeHtml(u.vendedor || '-')}</td>
                            <td><span class="badge badge-${u.tipo_combustible === 'Diesel' ? 'info' : 'warning'}">${escapeHtml(u.tipo_combustible || '-')}</span></td>
                            <td>
                                ${puedeCapturarEnDashboard()
                                    ? `
                                        <div style="display:flex; gap:8px; justify-content:flex-end; flex-wrap:wrap;">
                                            <button class="btn-primary" type="button" onclick="event.stopPropagation(); iniciarCapturaFaltante(${u.id}, '${escapeJs(u.numero_unidad)}', '${escapeJs(u.tipo_combustible || '')}', '${escapeJs(u.fecha || '')}')">Registrar carga</button>
                                            <button class="btn-secondary" type="button" onclick="event.stopPropagation(); marcarNoCargo(${u.id}, '${escapeJs(u.fecha || '')}', '${escapeJs(u.numero_unidad || '')}', '${escapeJs(u.ruta || '')}')">No cargó</button>
                                        </div>
                                    `
                                    : '-'
                                }
                            </td>
                        </tr>
                    `).join('');
                }
            }
        } else {
            const tipoLabel = selectedTipoUnidad === 'todas' ? 'Todas' : selectedTipoUnidad === 'utilitaria' ? 'Utilitarias' : 'Venta';
            if (rangeEl) {
                rangeEl.textContent = `${formatDateHumanISO(days[0])} → ${formatDateHumanISO(days[days.length - 1])} · ${tipoLabel}`;
            }
            if (summary) {
                summary.innerHTML = `
                    <div style="display:flex; justify-content:space-between; gap:12px; flex-wrap:wrap; margin-bottom: 12px;">
                        <div style="font-size: 12px; color: var(--text-secondary);">Mostrando faltantes por día dentro del rango.</div>
                        <div style="font-size: 12px; color: var(--text-tertiary);">Días: <strong>${days.length}</strong></div>
                    </div>
                `;
            }

            const allRows = [];
            for (let i = 0; i < days.length; i++) {
                const d = days[i];
                if (tbody) {
                    tbody.innerHTML = `<tr><td colspan="6" class="loading-cell"><div class="spinner"></div><span>Cargando ${i + 1}/${days.length}…</span></td></tr>`;
                }
                const res = await fetch(url + `&desde=${encodeURIComponent(d)}&hasta=${encodeURIComponent(d)}&_t=${Date.now()}`, { credentials: 'same-origin', cache: 'no-store' });
                const data = await res.json();
                if (!data.success) continue;
                const sinCarga = (data.unidades || []).map(u => ({ ...u, fecha: d }));
                allRows.push(...sinCarga);
            }

            const rows = allRows.sort((a, b) =>
                String(a.fecha || '').localeCompare(String(b.fecha || '')) ||
                String(a.ruta || '').localeCompare(String(b.ruta || '')) ||
                String(a.numero_unidad || '').localeCompare(String(b.numero_unidad || ''))
            );
            window.faltantesData = rows;

            if (!rows.length) {
                if (tbody) tbody.innerHTML = '<tr><td colspan="6" class="loading-cell"><div style="color: #059669; font-weight: 500;">✓ No hay faltantes en el periodo</div></td></tr>';
            } else if (tbody) {
                tbody.innerHTML = rows.map(u => `
                    <tr>
                        <td><strong>${escapeHtml(u.fecha || '')}</strong></td>
                        <td><strong>${escapeHtml(u.ruta || '-')}</strong></td>
                        <td>${escapeHtml(u.numero_unidad || '-')}</td>
                        <td>${escapeHtml(u.vendedor || '-')}</td>
                        <td><span class="badge badge-${u.tipo_combustible === 'Diesel' ? 'info' : 'warning'}">${escapeHtml(u.tipo_combustible || '-')}</span></td>
                        <td>
                            ${puedeCapturarEnDashboard()
                                ? `
                                    <div style="display:flex; gap:8px; justify-content:flex-end; flex-wrap:wrap;">
                                        <button class="btn-primary" type="button" onclick="event.stopPropagation(); iniciarCapturaFaltante(${u.id}, '${escapeJs(u.numero_unidad)}', '${escapeJs(u.tipo_combustible || '')}', '${escapeJs(u.fecha || '')}')">Registrar carga</button>
                                        <button class="btn-secondary" type="button" onclick="event.stopPropagation(); marcarNoCargo(${u.id}, '${escapeJs(u.fecha || '')}', '${escapeJs(u.numero_unidad || '')}', '${escapeJs(u.ruta || '')}')">No cargó</button>
                                    </div>
                                `
                                : '-'
                            }
                        </td>
                    </tr>
                `).join('');
            }

            if (summary) {
                const totalFaltantes = rows.length;
                summary.innerHTML = `
                    <div style="display: grid; grid-template-columns: repeat(3, 1fr); gap: 12px; margin-bottom: 16px;">
                        <div style="text-align: center; padding: 16px; background: #f8f9fa; border-radius: 8px; border: 1px solid #e5e7eb;">
                            <div style="font-size: 24px; font-weight: 700; color: #1a1a1a;">${days.length}</div>
                            <div style="font-size: 11px; color: #6b7280; text-transform: uppercase; letter-spacing: 0.5px;">Días</div>
                        </div>
                        <div style="text-align: center; padding: 16px; background: #fef2f2; border-radius: 8px; border: 1px solid #fecaca;">
                            <div style="font-size: 24px; font-weight: 700; color: #dc2626;">${totalFaltantes}</div>
                            <div style="font-size: 11px; color: #6b7280; text-transform: uppercase; letter-spacing: 0.5px;">Faltantes</div>
                        </div>
                        <div style="text-align: center; padding: 16px; background: #fff7ed; border-radius: 8px; border: 1px solid #fed7aa;">
                            <div style="font-size: 24px; font-weight: 700; color: #c2410c;">${(totalFaltantes / Math.max(days.length, 1)).toFixed(1)}</div>
                            <div style="font-size: 11px; color: #6b7280; text-transform: uppercase; letter-spacing: 0.5px;">Prom/Día</div>
                        </div>
                    </div>
                `;
            }
        }

        const modal = document.getElementById('faltantesModal');
        if (modal) {
            modal.classList.add('active');
        }
        document.body.style.overflow = 'hidden';
    } catch (e) {
        debug.error('Error faltantes:', e);
        alert('Error al obtener unidades faltantes');
    }
}

async function marcarNoCargo(unidadId, fechaISO, numeroUnidad, ruta) {
    if (!puedeCapturarEnDashboard()) return;
    const fecha = String(fechaISO || '').trim();
    if (!fecha) return alert('Falta la fecha para marcar "No cargó"');

    const unidadLabel = (ruta ? `Ruta ${ruta}` : 'Unidad') + (numeroUnidad ? ` · ${numeroUnidad}` : '');
    const ok = confirm(`Marcar "No cargó" para ${unidadLabel}\nDía: ${fecha}\n\nEsto quitará la unidad de faltantes para ese día.`);
    if (!ok) return;

    try {
        const res = await fetch('api/marcar_no_cargo.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            credentials: 'same-origin',
            body: JSON.stringify({ unidad_id: Number(unidadId), fecha })
        });
        const data = await res.json();
        if (!data.success) {
            alert(data.message || 'No se pudo marcar "No cargó"');
            return;
        }
        await verUnidadesFaltantes();
    } catch (e) {
        debug.error('Error marcarNoCargo:', e);
        alert('Error al marcar "No cargó"');
    }
}

function puedeCapturarEnDashboard() {
    const rolRaw = (document.body && document.body.dataset && document.body.dataset.rol) ? String(document.body.dataset.rol) : '';
    const rol = rolRaw.trim().toLowerCase();
    // Aceptar variantes comunes
    return rol === 'supervisor' || rol === 'admin' || rol === 'administrador' || rol === 'administrator' || rol === 'jefe';
}

function getDefaultCapturaDateTimeLocal() {
    // Usar el final del rango seleccionado como default; si es mes, usar el último día del mes.
    let base = new Date();

    if (filterType === 'rango' && selectedHasta) {
        const s = `${selectedHasta}T12:00`;
        const ms = Date.parse(s);
        if (Number.isFinite(ms)) base = new Date(ms);
    } else if (filterType === 'mes' && selectedMonth) {
        // último día del mes
        const [y, m] = selectedMonth.split('-').map(n => parseInt(n, 10));
        if (y && m) {
            const last = new Date(y, m, 0); // día 0 del siguiente mes
            base = last;
        }
    }

    const yyyy = base.getFullYear();
    const mm = String(base.getMonth() + 1).padStart(2, '0');
    const dd = String(base.getDate()).padStart(2, '0');
    const hh = String(base.getHours()).padStart(2, '0');
    const mi = String(base.getMinutes()).padStart(2, '0');
    return `${yyyy}-${mm}-${dd}T${hh}:${mi}`;
}

function iniciarCapturaFaltante(unidadId, numeroUnidad, tipoCombustible, fechaISO) {
    const capturaEl = document.getElementById('faltantesCaptura');
    if (!capturaEl) return;
    if (!puedeCapturarEnDashboard()) return;

    let dtDefault = getDefaultCapturaDateTimeLocal();
    const fechaBase = String(fechaISO || '').trim();
    if (fechaBase) {
        // Establecer hora media para evitar desfases por zona/medianoche
        dtDefault = `${fechaBase}T12:00`;
    }
    const tipoDefaultRaw = String(tipoCombustible || 'Diesel').trim();
    const tipoDefault = tipoDefaultRaw.toLowerCase().startsWith('gas') ? 'Gasolina' : 'Diesel';

    capturaEl.style.display = 'block';
    capturaEl.innerHTML = `
        <div style="border: 1px solid var(--border-color); border-radius: var(--radius-lg); padding: 14px; background: var(--bg-secondary);">
            <div style="display:flex; justify-content: space-between; align-items:center; gap: 10px; margin-bottom: 10px;">
                <div>
                    <div style="font-weight: 700; color: var(--text-primary);">Registrar carga · Unidad ${escapeHtml(numeroUnidad)}</div>
                    ${fechaBase ? `<div style="font-size: 12px; color: var(--text-secondary);">Día: <strong>${escapeHtml(fechaBase)}</strong></div>` : ''}
                    <div style="font-size: 12px; color: var(--text-tertiary);">Supervisor/Admin: permite fecha pasada (máx. 60 días)</div>
                </div>
                <button class="btn-secondary" type="button" onclick="cancelarCapturaFaltante()">Cerrar</button>
            </div>

            <div style="display:grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 10px;">
                <div>
                    <label style="font-size: 12px; color: var(--text-secondary); font-weight: 600;">Fecha/Hora</label>
                    <input id="capFecha" class="range-input" type="datetime-local" value="${dtDefault}" style="width:100%;" />
                </div>
                <div>
                    <label style="font-size: 12px; color: var(--text-secondary); font-weight: 600;">Tipo de combustible</label>
                    <select id="capTipoCombustible" class="range-input" style="width:100%;">
                        <option value="Diesel" ${tipoDefault === 'Diesel' ? 'selected' : ''}>Diesel</option>
                        <option value="Gasolina" ${tipoDefault === 'Gasolina' ? 'selected' : ''}>Gasolina</option>
                    </select>
                </div>
                <div>
                    <label style="font-size: 12px; color: var(--text-secondary); font-weight: 600;">Kilometraje</label>
                    <input id="capKm" class="range-input" type="number" min="0" step="1" placeholder="Ej. 123456" style="width:100%;" />
                </div>
                <div>
                    <label style="font-size: 12px; color: var(--text-secondary); font-weight: 600;">Litros</label>
                    <input id="capLitros" class="range-input" type="number" min="0" step="0.01" placeholder="Ej. 50" style="width:100%;" oninput="syncTotalCaptura()" />
                </div>
                <div>
                    <label style="font-size: 12px; color: var(--text-secondary); font-weight: 600;">Precio/L</label>
                    <input id="capPrecio" class="range-input" type="number" min="0" step="0.01" placeholder="Ej. 24.50" style="width:100%;" oninput="syncTotalCaptura()" />
                </div>
                <div>
                    <label style="font-size: 12px; color: var(--text-secondary); font-weight: 600;">Total</label>
                    <input id="capTotal" class="range-input" type="number" min="0" step="0.01" placeholder="Auto" style="width:100%;" readonly />
                </div>
                <div>
                    <label style="font-size: 12px; color: var(--text-secondary); font-weight: 600;">Gasolinera (opcional)</label>
                    <input id="capGas" class="range-input" type="text" placeholder="Nombre" style="width:100%;" />
                </div>
                <div style="grid-column: 1 / -1;">
                    <label style="font-size: 12px; color: var(--text-secondary); font-weight: 600;">Observaciones (opcional)</label>
                    <input id="capObs" class="range-input" type="text" placeholder="Notas" style="width:100%;" />
                </div>
            </div>

            <div style="display:flex; justify-content:flex-end; gap: 10px; margin-top: 12px;">
                <button id="capGuardarBtn" class="btn-primary" type="button" onclick="guardarCapturaFaltante(${Number(unidadId)}, '${escapeJs(numeroUnidad)}', '${escapeJs(tipoCombustible)}')">Guardar</button>
            </div>
        </div>
    `;

    // Mejor UX: autocalcular, llevar a la vista y enfocar
    syncTotalCaptura();
    try { capturaEl.scrollIntoView({ behavior: 'smooth', block: 'start' }); } catch (_) {}
    setTimeout(() => {
        const kmEl = document.getElementById('capKm');
        if (kmEl) kmEl.focus();
    }, 80);
}

function cancelarCapturaFaltante() {
    const capturaEl = document.getElementById('faltantesCaptura');
    if (!capturaEl) return;
    capturaEl.innerHTML = '';
    capturaEl.style.display = 'none';
}

function syncTotalCaptura() {
    const litros = Number(document.getElementById('capLitros')?.value || 0);
    const precio = Number(document.getElementById('capPrecio')?.value || 0);
    const totalEl = document.getElementById('capTotal');
    if (!totalEl) return;
    const total = (Number.isFinite(litros) ? litros : 0) * (Number.isFinite(precio) ? precio : 0);
    totalEl.value = total > 0 ? total.toFixed(2) : '';
}

async function guardarCapturaFaltante(unidadId, numeroUnidad, tipoCombustible) {
    if (!puedeCapturarEnDashboard()) return;

    const btn = document.getElementById('capGuardarBtn');
    if (btn && btn.disabled) return;

    const fecha = String(document.getElementById('capFecha')?.value || '').trim();
    const tipoSel = String(document.getElementById('capTipoCombustible')?.value || '').trim();
    const km = String(document.getElementById('capKm')?.value || '').trim();
    const litros = String(document.getElementById('capLitros')?.value || '').trim();
    const precio = String(document.getElementById('capPrecio')?.value || '').trim();
    const total = String(document.getElementById('capTotal')?.value || '').trim();
    const gas = String(document.getElementById('capGas')?.value || '').trim();
    const obs = String(document.getElementById('capObs')?.value || '').trim();

    if (!fecha) return alert('Selecciona fecha/hora');
    if (!tipoSel) return alert('Selecciona tipo de combustible');
    if (!km) return alert('Captura kilometraje');
    if (!litros) return alert('Captura litros');
    if (!precio) return alert('Captura precio por litro');

    const fd = new FormData();
    fd.append('unidad_id', String(unidadId));
    fd.append('numero_unidad_real', String(numeroUnidad));
    fd.append('tipo_combustible', String(tipoSel || tipoCombustible || 'Diesel'));
    fd.append('kilometraje', String(km));
    fd.append('litros', String(litros));
    fd.append('precio_litro', String(precio));
    fd.append('total_pagado', String(total || (Number(litros) * Number(precio)).toFixed(2)));
    fd.append('fecha_captura_personalizada', String(fecha));
    if (gas) fd.append('gasolinera', gas);
    if (obs) fd.append('observaciones', obs);

    try {
        if (btn) {
            btn.disabled = true;
            btn.textContent = 'Guardando…';
        }
        const res = await fetch('../api/guardar_carga.php', {
            method: 'POST',
            credentials: 'same-origin',
            body: fd
        });
        const data = await res.json();
        if (!data.success) {
            alert(data.message || 'No se pudo guardar');
            return;
        }
        cancelarCapturaFaltante();
        // refrescar secciones y modal
        await cargarKPIs();
        alert('Carga registrada');
        // Reabrir modal para refrescar lista de faltantes
        await verUnidadesFaltantes();
    } catch (e) {
        debug.error('Error guardarCapturaFaltante:', e);
        alert('Error al guardar');
    } finally {
        if (btn) {
            btn.disabled = false;
            btn.textContent = 'Guardar';
        }
    }
}

function cerrarModalFaltantes() {
    const modal = document.getElementById('faltantesModal');
    const capturaEl = document.getElementById('faltantesCaptura');
    if (capturaEl) {
        capturaEl.innerHTML = '';
        capturaEl.style.display = 'none';
    }
    if (modal) {
        modal.classList.remove('active');
        modal.style.display = '';
    }
    document.body.style.overflow = '';
}

function descargarFaltantesCSV() {
    const lista = sortFaltantesRows((window.faltantesData || []));
    if (!lista.length) {
        alert('No hay datos para exportar');
        return;
    }
    const headers = ['Fecha','Ruta','Unidad','Vendedor','Combustible'];
    const rows = lista.map(u => [u.fecha || '', u.ruta || '', u.numero_unidad || '', u.vendedor || '', u.tipo_combustible || '']);
    const csv = [headers.join(','), ...rows.map(r => r.map(val => String(val).replace(/,/g,' ')).join(','))].join('\n');
    const blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    let fecha;
    if (filterType === 'mes') {
        fecha = selectedMonth || 'mes';
    } else if (filterType === 'rango') {
        fecha = `${selectedDesde}_a_${selectedHasta}`;
    } else {
        fecha = 'fecha';
    }
    a.download = `unidades_sin_carga_${fecha}.csv`;
    document.body.appendChild(a);
    a.click();
    document.body.removeChild(a);
    URL.revokeObjectURL(url);
}

function formatDateHumanISO(str) {
    if (!str) return '';
    const [y,m,d] = String(str).split('-').map(v => parseInt(v, 10));
    const dt = new Date(y, (m - 1), d);
    return dt.toLocaleDateString('es-MX', { day: '2-digit', month: 'short', year: 'numeric' });
}

function formatMonthHuman(monthStr) {
    if (!monthStr) return '';
    const [year, month] = monthStr.split('-');
    const date = new Date(parseInt(year), parseInt(month) - 1, 1);
    return date.toLocaleDateString('es-MX', { month: 'long', year: 'numeric' });
}

function formatDayHuman(dayStr) {
    if (!dayStr) return '';
    const [year, month, day] = dayStr.split('-');
    const date = new Date(parseInt(year), parseInt(month) - 1, parseInt(day));
    return date.toLocaleDateString('es-MX', { day: 'numeric', month: 'long', year: 'numeric' });
}

function limpiarRango() {
    const now = new Date();
    
    if (filterType === 'mes') {
        const input = document.getElementById('monthPicker');
        const currentMonth = `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}`;
        selectedMonth = currentMonth;
        if (input) input.value = currentMonth;
    } else if (filterType === 'rango') {
        const desdeInput = document.getElementById('fechaDesde');
        const hastaInput = document.getElementById('fechaHasta');
        const today = `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}-${String(now.getDate()).padStart(2, '0')}`;
        const weekAgo = new Date(now);
        weekAgo.setDate(weekAgo.getDate() - 6);
        const desde = `${weekAgo.getFullYear()}-${String(weekAgo.getMonth() + 1).padStart(2, '0')}-${String(weekAgo.getDate()).padStart(2, '0')}`;
        
        selectedDesde = desde;
        selectedHasta = today;
        if (desdeInput) desdeInput.value = desde;
        if (hastaInput) hastaInput.value = today;
    }
    
    cargarDatos();
}

function toggleCargasRecientes() {
    const container = document.getElementById('cargasTableContainer');
    const btn = document.getElementById('cargasCollapseBtn');
    
    if (container.style.display === 'none') {
        container.style.display = 'block';
        btn.textContent = '▲';
    } else {
        container.style.display = 'none';
        btn.textContent = '▼';
    }
}

function renderSparkline(canvasId, data, color) {
    const canvas = document.getElementById(canvasId);
    if (!canvas || !data || data.length === 0) return;

    const ctx = canvas.getContext('2d');
    const width = canvas.width;
    const height = canvas.height;
    const padding = 2;

    // Limpiar canvas
    ctx.clearRect(0, 0, width, height);

    // Encontrar min/max para escalar
    const max = Math.max(...data, 1); // Evitar división por 0
    const min = Math.min(...data, 0);
    const range = max - min || 1;

    // Calcular puntos
    const points = data.map((value, index) => ({
        x: padding + (index / (data.length - 1 || 1)) * (width - padding * 2),
        y: height - padding - ((value - min) / range) * (height - padding * 2)
    }));

    // Dibujar línea
    ctx.beginPath();
    ctx.strokeStyle = color;
    ctx.lineWidth = 1.5;
    ctx.lineJoin = 'round';
    ctx.lineCap = 'round';

    points.forEach((point, index) => {
        if (index === 0) {
            ctx.moveTo(point.x, point.y);
        } else {
            ctx.lineTo(point.x, point.y);
        }
    });

    ctx.stroke();

    // Dibujar gradiente de relleno
    const gradient = ctx.createLinearGradient(0, 0, 0, height);
    gradient.addColorStop(0, color + '40'); // 25% opacity
    gradient.addColorStop(1, color + '00'); // 0% opacity

    ctx.lineTo(width - padding, height - padding);
    ctx.lineTo(padding, height - padding);
    ctx.closePath();
    ctx.fillStyle = gradient;
    ctx.fill();
}

function actualizarKPICards(kpis, tendencias, sparklines = []) {
    // Litros
    document.getElementById('kpiTotalLitros').textContent = 
        new Intl.NumberFormat('es-MX').format(Math.round(parseFloat(kpis.total_litros) || 0));
    actualizarTendencia('kpiLitrosTendencia', parseFloat(tendencias.litros) || 0);
    
    // Costo
    document.getElementById('kpiCostoTotal').textContent = 
        new Intl.NumberFormat('es-MX', { style: 'currency', currency: 'MXN' }).format(parseFloat(kpis.total_costo) || 0);
    actualizarTendencia('kpiCostoTendencia', parseFloat(tendencias.costo) || 0);
    
    // Rendimiento
    const rendimiento = parseFloat(kpis.rendimiento_promedio);
    document.getElementById('kpiRendimiento').textContent = 
        rendimiento ? rendimiento.toFixed(2) + ' km/L' : 'N/A';
    actualizarTendencia('kpiRendimientoTendencia', parseFloat(tendencias.rendimiento) || 0);
    
    // Cargas
    document.getElementById('kpiTotalCargas').textContent = parseInt(kpis.total_cargas) || 0;
    actualizarTendencia('kpiCargasTendencia', parseFloat(tendencias.cargas) || 0);

    // Cobertura de unidades de venta
    const totalVenta = parseInt(kpis.total_unidades_venta) || 0;
    const unidadesConCarga = parseInt(kpis.unidades_con_carga) || 0;
    const sinCarga = Math.max(totalVenta - unidadesConCarga, 0);

    const coberturaEl = document.getElementById('kpiUnidadesCobertura');
    if (coberturaEl) {
        coberturaEl.textContent = totalVenta ? `${unidadesConCarga} / ${totalVenta}` : `${unidadesConCarga}`;
    }

    const detalleEl = document.getElementById('kpiUnidadesDetalle');
    if (detalleEl) {
        if (totalVenta === 0) {
            detalleEl.innerHTML = '<span>ℹ️</span> Sin unidades de venta registradas';
            detalleEl.className = 'kpi-change neutral';
        } else {
            const cobertura = totalVenta ? (unidadesConCarga / totalVenta) * 100 : 0;
            let icon = 'ℹ️';
            let clase = 'kpi-change neutral';

            if (cobertura >= 90) {
                icon = '✅';
                clase = 'kpi-change positive';
            } else if (cobertura < 60) {
                icon = '⚠️';
                clase = 'kpi-change negative';
            }

            detalleEl.innerHTML = `<span>${icon}</span> ${cobertura.toFixed(0)}% cobertura (${sinCarga} sin carga)`;
            detalleEl.className = clase;
        }
    }

    // Renderizar sparklines
    if (sparklines && sparklines.length > 0) {
        renderSparkline('sparklineLitros', sparklines.map(d => parseFloat(d.litros)), '#3b82f6');
        renderSparkline('sparklineCosto', sparklines.map(d => parseFloat(d.costo)), '#10b981');
        renderSparkline('sparklineRendimiento', sparklines.map(d => parseFloat(d.rendimiento)), '#f59e0b');
        renderSparkline('sparklineCargas', sparklines.map(d => parseInt(d.cargas)), '#ef4444');
    }
    
    // Remover skeleton
    document.querySelectorAll('.skeleton').forEach(el => el.classList.remove('skeleton'));
}

function actualizarTendencia(id, valor) {
    const el = document.getElementById(id);
    if (!el) return;
    
    // Si el valor es 0 o muy pequeño, mostrar "Sin cambios"
    if (Math.abs(valor) < 0.1) {
        el.innerHTML = `<span>━</span> Sin cambios`;
        el.className = 'kpi-change neutral';
        return;
    }
    
    const icon = valor > 0 ? '↑' : '↓';
    const clase = valor > 0 ? 'positive' : 'negative';
    
    el.innerHTML = `<span>${icon}</span> ${Math.abs(valor).toFixed(1)}%`;
    el.className = 'kpi-change ' + clase;
}

function actualizarGraficas(datos) {
    debug.log('=== Actualizando Gráficas ===');
    debug.log('Datos recibidos:', datos);

    const consumoEl = document.getElementById('consumoChart');
    if (!consumoEl) {
        debug.warn('No existe consumoChart, se omite gráfica');
        return;
    }
    
    if (!datos || datos.length === 0) {
        debug.warn('No hay datos para gráficas');
        if (chartsInstances.consumo) {
            chartsInstances.consumo.destroy();
            chartsInstances.consumo = null;
        }
        return;
    }
    
    const fechas = datos.map(d => {
        const parts = String(d.fecha).split('-');
        const year = parseInt(parts[0], 10);
        const month = parseInt(parts[1], 10) - 1;
        const day = parseInt(parts[2], 10);
        return new Date(year, month, day).toLocaleDateString('es-MX', { day: '2-digit', month: 'short' });
    });
    const litros = datos.map(d => parseFloat(d.litros) || 0);
    const costos = datos.map(d => parseFloat(d.costo) || 0);
    
    debug.log('Fechas procesadas:', fechas);
    debug.log('Litros procesados:', litros);
    debug.log('Costos procesados:', costos);
    
    // Gráfica combinada: Consumo (litros) + Costo
    if (chartsInstances.consumo) {
        chartsInstances.consumo.destroy();
    }
    
    const ctxConsumo = consumoEl.getContext('2d');
    chartsInstances.consumo = new Chart(ctxConsumo, {
        type: 'line',
        data: {
            labels: fechas,
            datasets: [
                {
                    label: 'Litros',
                    data: litros,
                    borderColor: '#1976d2',
                    backgroundColor: 'rgba(25, 118, 210, 0.1)',
                    tension: 0.4,
                    fill: true,
                    yAxisID: 'y'
                },
                {
                    label: 'Costo (MXN)',
                    data: costos,
                    borderColor: '#388e3c',
                    backgroundColor: 'rgba(56, 142, 60, 0.1)',
                    tension: 0.4,
                    fill: true,
                    yAxisID: 'y1'
                }
            ]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            interaction: {
                mode: 'index',
                intersect: false,
            },
            plugins: {
                legend: { 
                    display: true,
                    position: 'top'
                },
                tooltip: {
                    callbacks: {
                        label: function(context) {
                            let label = context.dataset.label || '';
                            if (label) {
                                label += ': ';
                            }
                            if (context.parsed.y !== null) {
                                if (context.datasetIndex === 0) {
                                    label += new Intl.NumberFormat('es-MX').format(context.parsed.y) + ' L';
                                } else {
                                    label += '$' + new Intl.NumberFormat('es-MX').format(context.parsed.y);
                                }
                            }
                            return label;
                        }
                    }
                }
            },
            scales: {
                y: {
                    type: 'linear',
                    display: true,
                    position: 'left',
                    beginAtZero: true,
                    ticks: {
                        callback: value => new Intl.NumberFormat('es-MX').format(value) + ' L'
                    },
                    title: {
                        display: true,
                        text: 'Litros'
                    }
                },
                y1: {
                    type: 'linear',
                    display: true,
                    position: 'right',
                    beginAtZero: true,
                    grid: {
                        drawOnChartArea: false,
                    },
                    ticks: {
                        callback: value => '$' + new Intl.NumberFormat('es-MX').format(value)
                    },
                    title: {
                        display: true,
                        text: 'Costo (MXN)'
                    }
                }
            }
        }
    });
}

async function actualizarTablaAlertas() {
    debug.log('=== Cargando alertas ===');
    
    const tbody = document.getElementById('alertasTable');
    if (!tbody) {
        debug.error('No se encontró alertasTable');
        return;
    }
    
    // Mostrar loading state
    tbody.innerHTML = '<tr><td colspan="4" style="text-align: center; padding: 2rem;"><div class="spinner"></div> Cargando...</td></tr>';
    
    try {
        const response = await fetch('api/get_cargas_recientes.php?' + joinQueryParts([
            'alertas=true',
            'limite=5',
            getTipoUnidadParam(),
            getCedisParam(),
            `_t=${Date.now()}`
        ]), {
            credentials: 'same-origin',
            cache: 'no-store'
        });
        const data = await response.json();
        debug.log('Response Alertas:', data);
        
        if (!tbody) {
            debug.error('No se encontró alertasTable');
            return;
        }
        
        if (data.success && data.cargas && data.cargas.length > 0) {
            // Actualizar contador
            const countEl = document.getElementById('alertasCount');
            if (countEl) countEl.textContent = data.cargas.length;
            
            tbody.innerHTML = data.cargas.map(c => {
                const fecha = new Date(getFechaOperativa(c));
                const rendimiento = c.rendimiento ? parseFloat(c.rendimiento).toFixed(2) : 'N/A';
                const descripcion = c.tipo_alerta || `${parseFloat(c.litros_cargados).toFixed(1)}L - $${parseFloat(c.total_pagado).toFixed(0)}`;
                const severidad = c.rendimiento && parseFloat(c.rendimiento) < 3 ? 'Alta' : 'Media';
                const badgeClass = severidad === 'Alta' ? 'badge-danger' : 'badge-warning';
                
                return `
                    <tr>
                        <td><strong>${fecha.toLocaleDateString('es-MX', { day: '2-digit', month: 'short' })}</strong></td>
                        <td><span style="font-weight: 600; color: #1976d2;">${c.numero_unidad}</span></td>
                        <td>${c.tipo_alerta || 'Carga'}</td>
                        <td>${descripcion}</td>
                        <td><span class="badge ${badgeClass}">${severidad}</span></td>
                    </tr>
                `;
            }).join('');
        } else {
            tbody.innerHTML = '<tr><td colspan="5" style="text-align: center; padding: 2rem; color: #757575;">No hay alertas recientes</td></tr>';
        }
    } catch (error) {
        debug.error('Error al cargar alertas:', error);
        const tbody = document.getElementById('alertasTable');
        if (tbody) {
            tbody.innerHTML = '<tr><td colspan="5" style="text-align: center; padding: 2rem; color: #d32f2f;">Error al cargar alertas</td></tr>';
        }
    }
}

async function actualizarTablaCargasRecientes() {
    debug.log('=== Cargando últimas cargas ===');
    
    const timeline = document.getElementById('cargasTimeline');
    if (!timeline) {
        debug.error('No se encontró cargasTimeline');
        return;
    }
    
    timeline.innerHTML = '<div class="timeline-loading"><div class="spinner"></div><span>Cargando...</span></div>';
    
    try {
        const response = await fetch('api/get_cargas_recientes.php?' + joinQueryParts([
            'limite=3',
            getTipoUnidadParam(),
            getCedisParam(),
            `_t=${Date.now()}`
        ]), {
            credentials: 'same-origin',
            cache: 'no-store'
        });
        const data = await response.json();
        debug.log('Response Cargas:', data);
        
        if (data.success && data.cargas && data.cargas.length > 0) {
            timeline.innerHTML = data.cargas.map(c => {
                const fecha = new Date(getFechaOperativa(c));
                const rendimiento = c.rendimiento ? parseFloat(c.rendimiento).toFixed(2) : 'N/A';
                const rendimientoClass = c.rendimiento && parseFloat(c.rendimiento) > 6 ? 'good' : c.rendimiento && parseFloat(c.rendimiento) < 3 ? 'bad' : 'normal';
                
                const horaFormato = fecha.toLocaleTimeString('es-MX', { hour: '2-digit', minute: '2-digit' });
                const fechaFormato = fecha.toLocaleDateString('es-MX', { day: '2-digit', month: 'short' });
                
                return `
                    <div class="timeline-item">
                        <div class="timeline-time">
                            <div class="timeline-date">${fechaFormato}</div>
                            <div class="timeline-hour">${horaFormato}</div>
                        </div>
                        <div class="timeline-dot"></div>
                        <div class="timeline-content">
                            <div class="timeline-header">
                                <span class="timeline-unidad">${c.numero_unidad || 'N/A'}</span>
                                <span class="timeline-ruta">${c.ruta || 'Sin ruta'}</span>
                            </div>
                            <div class="timeline-details">
                                <div class="timeline-metric">
                                    <span class="metric-icon">⛽</span>
                                    <span class="metric-value">${parseFloat(c.litros_cargados).toFixed(1)}L</span>
                                </div>
                                <div class="timeline-metric">
                                    <span class="metric-icon">💰</span>
                                    <span class="metric-value">${new Intl.NumberFormat('es-MX', {style: 'currency', currency: 'MXN'}).format(parseFloat(c.total_pagado) || 0)}</span>
                                </div>
                                <div class="timeline-metric ${rendimientoClass}">
                                    <span class="metric-icon">📈</span>
                                    <span class="metric-value">${rendimiento} km/L</span>
                                </div>
                            </div>
                        </div>
                    </div>
                `;
            }).join('');
            debug.log(`Renderizadas ${data.cargas.length} cargas en timeline`);
        } else {
            timeline.innerHTML = '<div class="timeline-empty">📭 No hay cargas recientes</div>';
        }
    } catch (error) {
        debug.error('Error al cargar cargas recientes:', error);
        timeline.innerHTML = '<div class="timeline-error">❌ Error al cargar cargas</div>';
    }
}

// ===== GESTOR DE EVIDENCIAS =====
function initEvidencias() {
    setupFiltros();
    cargarEvidencias();
}

function setupFiltros() {
    // Los filtros ya tienen onchange en el HTML, no necesitamos addEventListener aquí
}

function getFechaOperativa(row) {
    if (!row) return null;
    return row.fecha_operativa || row.fecha_captura_dispositivo || row.fecha_carga || null;
}

// Utilidades de fecha
function formatDate(d) {
    const y = d.getFullYear();
    const m = String(d.getMonth() + 1).padStart(2, '0');
    const day = String(d.getDate()).padStart(2, '0');
    return `${y}-${m}-${day}`;
}

// Función limpiarRango() eliminada (duplicada) - usar la del dashboard principal

function filtrarEvidencias() {
    currentPage = 1;
    cargarEvidencias();
}

function limpiarFiltros() {
    document.getElementById('searchInput').value = '';
    document.getElementById('estadoFiltro').value = '';
    document.getElementById('fechaDesde').value = '';
    document.getElementById('fechaHasta').value = '';
    currentPage = 1;
    cargarEvidencias();
}

async function cargarEvidencias() {
    try {
        const params = new URLSearchParams({
            busqueda: document.getElementById('searchInput')?.value || '',
            estado: document.getElementById('estadoFiltro')?.value || '',
            fecha_inicio: document.getElementById('fechaDesde')?.value || '',
            fecha_fin: document.getElementById('fechaHasta')?.value || '',
            pagina: currentPage,
            por_pagina: 12
        });
        
        const response = await fetch(`api/get_evidencias.php?${params}`, {
            credentials: 'same-origin'
        });
        const data = await response.json();
        
        if (data.success) {
            renderEvidencias(data.evidencias);
            renderPaginacion(data.pagina, data.total_paginas);
        } else {
            debug.error('Evidencias no disponibles:', data.message);
        }
    } catch (error) {
        debug.error('Error al cargar evidencias:', error);
    }
}

function renderEvidencias(evidencias) {
    const grid = document.getElementById('evidenciasGrid');
    if (!grid) {
        debug.error('No se encontró el elemento evidenciasGrid');
        return;
    }
    
    if (evidencias.length === 0) {
        grid.innerHTML = `
            <div class="evidencias-empty">
                <div class="empty-icon">📸</div>
                <div class="empty-text">No hay evidencias que mostrar</div>
                <div class="empty-hint">Ajusta los filtros o verifica que existan cargas registradas</div>
            </div>
        `;
        return;
    }
    
    grid.innerHTML = evidencias.map(e => {
        const fecha = getFechaOperativa(e);
        const fechaObj = new Date(fecha);
        const fechaFormateada = fechaObj.toLocaleDateString('es-MX', { 
            day: '2-digit', 
            month: 'short',
            year: 'numeric'
        });
        
        const litros = parseFloat(e.litros_cargados) || 0;
        const costo = parseFloat(e.total_pagado) || 0;
        const rendimiento = e.rendimiento ? parseFloat(e.rendimiento).toFixed(2) : 'N/A';
        
        // Determinar clase de estado
        let estadoClass = 'estado-pendiente';
        let estadoIcon = '⏳';
        if (e.estado === 'aprobado') {
            estadoClass = 'estado-aprobado';
            estadoIcon = '✓';
        } else if (e.estado === 'rechazado') {
            estadoClass = 'estado-rechazado';
            estadoIcon = '✗';
        }
        
        // URL de imagen de ticket (preview)
        const ticketUrl = e.foto_ticket ? `../uploads/${e.foto_ticket}` : '';
        const placeholderSvg = 'data:image/svg+xml,%3Csvg xmlns=%27http://www.w3.org/2000/svg%27 width=%27280%27 height=%27200%27%3E%3Crect fill=%27%23f5f5f5%27 width=%27280%27 height=%27200%27/%3E%3Ctext x=%2750%25%27 y=%2750%25%27 dominant-baseline=%27middle%27 text-anchor=%27middle%27 fill=%27%23757575%27 font-size=%2714%27%3ESin imagen%3C/text%3E%3C/svg%3E';
        
        return `
            <div class="evidencia-card-new ${estadoClass}" onclick="abrirModalEvidencia(${e.id})">
                <div class="evidencia-image-container">
                    <img src="${ticketUrl}" alt="Ticket" class="evidencia-image" loading="lazy" onerror="this.src='${placeholderSvg}'">
                    <div class="evidencia-overlay">
                        <span class="overlay-icon">🔍</span>
                        <span class="overlay-text">Ver detalles</span>
                    </div>
                    <div class="evidencia-estado-badge ${estadoClass}">
                        <span>${estadoIcon}</span>
                        <span>${e.estado || 'pendiente'}</span>
                    </div>
                </div>
                <div class="evidencia-content">
                    <div class="evidencia-header">
                        <div class="evidencia-unidad">
                            <span class="unidad-icon">🚛</span>
                            <span class="unidad-numero">${e.numero_unidad || 'N/A'}</span>
                        </div>
                        <div class="evidencia-fecha">${fechaFormateada}</div>
                    </div>
                    <div class="evidencia-detalles">
                        <div class="detalle-item">
                            <span class="detalle-icon">⛽</span>
                            <span class="detalle-label">Litros:</span>
                            <span class="detalle-valor">${litros.toFixed(1)}L</span>
                        </div>
                        <div class="detalle-item">
                            <span class="detalle-icon">💵</span>
                            <span class="detalle-label">Costo:</span>
                            <span class="detalle-valor">$${costo.toFixed(2)}</span>
                        </div>
                        <div class="detalle-item">
                            <span class="detalle-icon">📊</span>
                            <span class="detalle-label">Rendimiento:</span>
                            <span class="detalle-valor">${rendimiento} km/L</span>
                        </div>
                    </div>
                    <div class="evidencia-footer">
                        <div class="footer-info">
                            <span class="info-icon">📍</span>
                            <span class="info-text">${e.nombre_gasolinera || 'Sin gasolinera'}</span>
                        </div>
                        <div class="footer-ruta">
                            <span class="ruta-badge">${e.ruta || 'Sin ruta'}</span>
                        </div>
                    </div>
                </div>
            </div>
        `;
    }).join('');
}

function renderPaginacion(paginaActual, totalPaginas) {
    const container = document.getElementById('pagination');
    if (!container) return;
    let html = '';
    
    // Botón anterior
    html += `<button class="page-btn" onclick="cambiarPagina(${paginaActual - 1})" ${paginaActual <= 1 ? 'disabled' : ''}>‹</button>`;
    
    // Páginas
    for (let i = 1; i <= totalPaginas; i++) {
        if (i === 1 || i === totalPaginas || (i >= paginaActual - 2 && i <= paginaActual + 2)) {
            html += `<button class="page-btn ${i === paginaActual ? 'active' : ''}" onclick="cambiarPagina(${i})">${i}</button>`;
        } else if (i === paginaActual - 3 || i === paginaActual + 3) {
            html += `<span>...</span>`;
        }
    }
    
    // Botón siguiente
    html += `<button class="page-btn" onclick="cambiarPagina(${paginaActual + 1})" ${paginaActual >= totalPaginas ? 'disabled' : ''}>›</button>`;
    
    container.innerHTML = html;
}

function cambiarPagina(pagina) {
    currentPage = pagina;
    cargarEvidencias();
    window.scrollTo({ top: 0, behavior: 'smooth' });
}

async function abrirModalEvidencia(id) {
    try {
        const params = new URLSearchParams({ busqueda: id });
        const response = await fetch(`api/get_evidencias.php?${params}&_t=${Date.now()}`, {
            credentials: 'same-origin',
            cache: 'no-store'
        });
        const data = await response.json();
        
        if (data.success && data.evidencias.length > 0) {
            const e = data.evidencias[0];
            
            // Actualizar info grid
            const infoGrid = document.getElementById('infoGrid');
            if (infoGrid) {
                infoGrid.innerHTML = `
                    <div class="info-item">
                        <div class="info-label">Unidad</div>
                        <div class="info-value">${e.numero_unidad}</div>
                    </div>
                    <div class="info-item">
                        <div class="info-label">Fecha</div>
                        <div class="info-value">${new Date(getFechaOperativa(e)).toLocaleDateString('es-MX')}</div>
                    </div>
                    <div class="info-item">
                        <div class="info-label">Vendedor</div>
                        <div class="info-value">${e.vendedor || 'N/A'}</div>
                    </div>
                    <div class="info-item">
                        <div class="info-label">Gasolinera</div>
                        <div class="info-value">${e.gasolinera || 'N/A'}</div>
                    </div>
                    <div class="info-item">
                        <div class="info-label">Litros</div>
                        <div class="info-value">${e.litros_cargados}L</div>
                    </div>
                    <div class="info-item">
                        <div class="info-label">Costo</div>
                        <div class="info-value">${new Intl.NumberFormat('es-MX', {style: 'currency', currency: 'MXN'}).format(e.total_pagado)}</div>
                    </div>
                    <div class="info-item">
                        <div class="info-label">Rendimiento</div>
                        <div class="info-value">${e.rendimiento ? parseFloat(e.rendimiento).toFixed(2) + ' km/L' : 'N/A'}</div>
                    </div>
                    <div class="info-item">
                        <div class="info-label">Estado</div>
                        <div class="info-value"><span class="badge ${getBadgeClass(e.estado)}">${e.estado}</span></div>
                    </div>
                `;
            }
            
            // Imágenes
            const mainImage = document.getElementById('mainImage');
            const thumbTicket = document.getElementById('thumbTicket');
            const thumbOdometro = document.getElementById('thumbOdometro');
            const thumbFirma = document.getElementById('thumbFirma');
            
            if (mainImage) {
                mainImage.src = `../uploads/${e.foto_ticket}`;
                mainImage.dataset.tipo = 'ticket';
                mainImage.dataset.cargaId = e.id;
                mainImage.dataset.ticket = e.foto_ticket;
                mainImage.dataset.odometro = e.foto_odometro;
                mainImage.dataset.firma = e.firma;
                mainImage.dataset.rotacion = 0;
            }
            
            if (thumbTicket) thumbTicket.src = `../uploads/${e.foto_ticket}`;
            if (thumbOdometro) thumbOdometro.src = `../uploads/${e.foto_odometro}`;
            if (thumbFirma) thumbFirma.src = `../uploads/${e.firma}`;
            
            document.getElementById('evidenciaModal').classList.add('active');
            setModalOpenState(true);
        }
    } catch (error) {
        debug.error('Error al cargar evidencia:', error);
    }
}

function cerrarModalEvidencia() {
    const modal = document.getElementById('evidenciaModal');
    if (modal) modal.classList.remove('active');
    setModalOpenState(false);
}

function cambiarImagen(tipo) {
    const img = document.getElementById('mainImage');
    if (!img) return;
    
    const archivo = tipo === 'ticket' ? img.dataset.ticket : 
                   tipo === 'odometro' ? img.dataset.odometro : 
                   img.dataset.firma;
    
    img.src = `../uploads/${archivo}`;
    img.dataset.tipo = tipo;
    img.dataset.rotacion = 0;
    img.style.transform = 'rotate(0deg)';
}

function rotarImagen() {
    const img = document.getElementById('mainImage');
    if (!img) return;
    
    let rotacion = parseInt(img.dataset.rotacion || 0);
    rotacion = (rotacion + 90) % 360;
    img.dataset.rotacion = rotacion;
    img.style.transform = `rotate(${rotacion}deg)`;
}

function descargarImagen() {
    const img = document.getElementById('mainImage');
    if (!img) return;
    
    const a = document.createElement('a');
    a.href = img.src;
    a.download = `evidencia_${img.dataset.cargaId}_${img.dataset.tipo}.jpg`;
    a.click();
}

function ampliarImagen() {
    const img = document.getElementById('mainImage');
    if (!img) return;
    
    window.open(img.src, '_blank');
}

async function actualizarEstadoCarga(id, estado) {
    const comentario = estado === 'rechazado' ? prompt('Motivo del rechazo (opcional):') : null;
    
    if (estado === 'rechazado' && comentario === null) return;
    
    try {
        const response = await fetch('api/actualizar_estado_carga.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                id: id,
                estado: estado,
                comentarios: comentario
            }),
            credentials: 'same-origin'
        });
        
        const data = await response.json();
        
        if (data.success) {
            alert(data.message);
            cerrarModalEvidencia();
            cargarEvidencias();
        } else {
            alert('Error: ' + data.message);
        }
    } catch (error) {
        debug.error('Error al actualizar estado:', error);
        alert('Error al actualizar el estado de la carga');
    }
}

// Utilidades
function getBadgeClass(estado) {
    const classes = {
        'pendiente': 'warning',
        'aprobado': 'success',
        'rechazado': 'danger'
    };
    return classes[estado] || 'info';
}

// ===== GESTIÓN DE UNIDADES =====
let unidadesList = [];
let unidadesCurrentPage = 1;

function initUnidades() {
    cargarUnidades();
}

async function cargarUnidades() {
    try {
        const search = document.getElementById('searchUnidad')?.value || '';
        const estado = document.getElementById('estadoFiltro')?.value || '';
        const ruta = document.getElementById('rutaFiltro')?.value || '';
        const tipo = document.getElementById('tipoFiltro')?.value || '';
        const combustible = document.getElementById('combustibleFiltro')?.value || '';
        const cedis = document.getElementById('cedisFilter')?.value || '0';
        
        const params = new URLSearchParams({
            busqueda: search,
            estado: estado,
            ruta: ruta,
            tipo: tipo,
            combustible: combustible,
            cedis: cedis,
            pagina: unidadesCurrentPage,
            por_pagina: 20
        });
        
        debug.log('Fetching:', `api/get_unidades.php?${params}`);
        const response = await fetch(`api/get_unidades.php?${params}&_t=${Date.now()}`, {
            credentials: 'same-origin',
            cache: 'no-store'
        });
        const data = await response.json();
        debug.log('Response Unidades:', data);
        
        if (data.success) {
            unidadesList = data.data.unidades;
            renderUnidades(data.data.unidades);
            renderPaginacionUnidades(data.data.pagina, data.data.total_paginas);
            actualizarFiltroRutas(data.data.rutas);
            
            // Actualizar contador
            const countEl = document.getElementById('unidadesCount');
            if (countEl) countEl.textContent = data.data.total;
        } else {
            debug.error('Error en respuesta:', data.message);
            const tbody = document.getElementById('unidadesTable');
            if (tbody) tbody.innerHTML = `<tr><td colspan="11" style="text-align: center; padding: 2rem; color: #d32f2f;">Error: ${data.message}</td></tr>`;
        }
    } catch (error) {
        debug.error('Error al cargar unidades:', error);
        const tbody = document.getElementById('unidadesTable');
        if (tbody) tbody.innerHTML = '<tr><td colspan="11" style="text-align: center; padding: 2rem; color: #d32f2f;">Error de conexión</td></tr>';
    }
}

function renderUnidades(unidades) {
    const tbody = document.getElementById('unidadesTable');
    if (!tbody) return;
    
    if (unidades.length === 0) {
        tbody.innerHTML = '<tr><td colspan="11" style="text-align: center; padding: 2rem; color: #757575;">No se encontraron unidades</td></tr>';
        return;
    }
    
    tbody.innerHTML = unidades.map(u => `
        <tr>
            <td><strong style="color: #1976d2;">${u.numero_unidad}</strong></td>
            <td>${u.ruta}</td>
            <td>${u.vendedor}</td>
            <td>${formatTipoUnidad(u.tipo_unidad)}</td>
            <td>${formatCombustible(u.tipo_combustible)}</td>
            <td>${u.placas || '<span style="color: #999;">-</span>'}</td>
            <td>${u.marca ? `${u.marca} ${u.modelo || ''}` : '<span style="color: #999;">-</span>'}</td>
            <td>${u.capacidad_tanque ? u.capacidad_tanque + ' L' : '<span style="color: #999;">-</span>'}</td>
            <td>
                <span class="badge ${u.activo == 1 ? 'badge-success' : 'badge-danger'}">
                    ${u.activo == 1 ? 'Activa' : 'Inactiva'}
                </span>
            </td>
            <td><code style="background: #e3f2fd; padding: 0.25rem 0.5rem; border-radius: 4px; font-size: 0.75rem;">${u.qr_code}</code></td>
            <td>
                <button class="btn-icon" onclick='editarUnidad(${JSON.stringify(u)})' title="Editar">
                    ✏️
                </button>
                <button class="btn-icon" onclick="toggleEstadoUnidad(${Number(u.id)}, ${u.activo == 1 ? 0 : 1}, '${String(u.numero_unidad || '').replace(/'/g, "\\'")}')" title="${u.activo == 1 ? 'Desactivar' : 'Activar'}" style="margin-left: 6px;">
                    ${u.activo == 1 ? '🗑️' : '✅'}
                </button>
            </td>
        </tr>
    `).join('');
}

function actualizarFiltroRutas(rutas) {
    const select = document.getElementById('rutaFiltro');
    if (!select) return;
    
    const currentValue = select.value;
    select.innerHTML = '<option value="">Todas</option>' + 
        rutas.map(r => `<option value="${r}">${r}</option>`).join('');
    select.value = currentValue;
}

function renderPaginacionUnidades(paginaActual, totalPaginas) {
    const container = document.getElementById('pagination');
    if (!container || totalPaginas <= 1) {
        if (container) container.innerHTML = '';
        return;
    }
    
    let html = '';
    html += `<button class="page-btn" onclick="cambiarPaginaUnidades(${paginaActual - 1})" ${paginaActual <= 1 ? 'disabled' : ''}>‹</button>`;
    
    for (let i = 1; i <= totalPaginas; i++) {
        if (i === 1 || i === totalPaginas || (i >= paginaActual - 2 && i <= paginaActual + 2)) {
            html += `<button class="page-btn ${i === paginaActual ? 'active' : ''}" onclick="cambiarPaginaUnidades(${i})">${i}</button>`;
        } else if (i === paginaActual - 3 || i === paginaActual + 3) {
            html += `<span>...</span>`;
        }
    }
    
    html += `<button class="page-btn" onclick="cambiarPaginaUnidades(${paginaActual + 1})" ${paginaActual >= totalPaginas ? 'disabled' : ''}>›</button>`;
    container.innerHTML = html;
}

function cambiarPaginaUnidades(pagina) {
    unidadesCurrentPage = pagina;
    cargarUnidades();
}

function filtrarUnidades() {
    unidadesCurrentPage = 1;
    cargarUnidades();
}

function limpiarFiltros() {
    document.getElementById('searchUnidad').value = '';
    document.getElementById('estadoFiltro').value = '1';
    document.getElementById('rutaFiltro').value = '';
    document.getElementById('tipoFiltro').value = '';
    document.getElementById('combustibleFiltro').value = '';
    filtrarUnidades();
}

function abrirModalNuevaUnidad() {
    document.getElementById('modalTitle').textContent = 'Nueva Unidad Física';
    document.getElementById('unidadForm').reset();
    document.getElementById('unidadId').value = '';
    document.getElementById('activo').checked = true;
    document.getElementById('tipoUnidad').value = 'venta';
    document.getElementById('tipoCombustible').value = 'Diesel';
    const cedisSel = document.getElementById('unidadCedis');
    if (cedisSel) {
        const allowed = [...cedisSel.querySelectorAll('option')].map((o) => String(o.value));
        const globalCedis = String(document.getElementById('cedisFilter')?.value || '');
        const first = allowed[0] || '1';
        cedisSel.value = allowed.includes(globalCedis) && globalCedis !== '0' ? globalCedis : first;
    }
    document.getElementById('unidadModal').classList.add('active');
    setModalOpenState(true);
}

function editarUnidad(unidad) {
    document.getElementById('modalTitle').textContent = 'Editar Unidad Física';
    document.getElementById('unidadId').value = unidad.id;
    document.getElementById('qrCode').value = unidad.qr_code;
    document.getElementById('numeroUnidad').value = unidad.numero_unidad;
    document.getElementById('ruta').value = unidad.ruta;
    document.getElementById('vendedor').value = unidad.vendedor;
    const cedisUnidad = String(unidad.cedis ?? '1');
    const uc = document.getElementById('unidadCedis');
    const allowedUc = uc ? [...uc.querySelectorAll('option')].map((o) => String(o.value)) : [];
    uc.value = allowedUc.includes(cedisUnidad) ? cedisUnidad : (allowedUc[0] || '1');
    document.getElementById('tipoUnidad').value = unidad.tipo_unidad || 'venta';
    document.getElementById('tipoCombustible').value = unidad.tipo_combustible || 'Diesel';
    document.getElementById('placas').value = unidad.placas || '';
    document.getElementById('marca').value = unidad.marca || '';
    document.getElementById('modelo').value = unidad.modelo || '';
    document.getElementById('capacidadTanque').value = unidad.capacidad_tanque || '';
    document.getElementById('activo').checked = unidad.activo == 1;
    document.getElementById('unidadModal').classList.add('active');
    setModalOpenState(true);
}

function cerrarModalUnidad() {
    document.getElementById('unidadModal').classList.remove('active');
    setModalOpenState(false);
}

async function toggleEstadoUnidad(id, activo, numeroUnidad) {
    const accion = activo === 1 ? 'activar' : 'desactivar';
    const ok = confirm(`¿Deseas ${accion} la unidad ${numeroUnidad}?`);
    if (!ok) return;

    try {
        const response = await fetch('api/toggle_unidad_activa.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            credentials: 'same-origin',
            body: JSON.stringify({ id, activo })
        });

        const result = await response.json();
        if (!result.success) {
            alert('Error: ' + (result.message || 'No se pudo actualizar la unidad'));
            return;
        }

        alert(result.message || 'Estado actualizado');
        cargarUnidades();
    } catch (error) {
        debug.error('Error al cambiar estado de unidad:', error);
        alert('Error al actualizar el estado de la unidad');
    }
}

async function guardarUnidad(event) {
    event.preventDefault();
    
    const id = document.getElementById('unidadId').value;
    const datos = {
        qr_code: document.getElementById('qrCode').value,
        numero_unidad: document.getElementById('numeroUnidad').value,
        ruta: document.getElementById('ruta').value,
        vendedor: document.getElementById('vendedor').value,
        cedis: document.getElementById('unidadCedis').value,
        tipo_unidad: document.getElementById('tipoUnidad').value,
        tipo_combustible: document.getElementById('tipoCombustible').value,
        placas: document.getElementById('placas').value,
        marca: document.getElementById('marca').value,
        modelo: document.getElementById('modelo').value,
        capacidad_tanque: document.getElementById('capacidadTanque').value,
        activo: document.getElementById('activo').checked ? 1 : 0
    };
    
    if (id) {
        datos.id = id;
    }
    
    try {
        const response = await fetch('api/guardar_unidad.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            credentials: 'same-origin',
            body: JSON.stringify(datos)
        });
        
        const result = await response.json();
        
        if (result.success) {
            const okMsg = result.reused_existing
                ? `${result.message}\n\nSe reutilizó la unidad física existente y se actualizó su asignación operativa actual.`
                : result.message;
            alert(okMsg);
            cerrarModalUnidad();
            cargarUnidades();
        } else {
            alert('Error: ' + result.message);
        }
    } catch (error) {
        debug.error('Error al guardar unidad:', error);
        alert('Error al guardar la unidad');
    }
}

function formatTipoUnidad(tipo) {
    switch (tipo) {
        case 'venta': return 'De venta';
        case 'utilitaria': return 'Utilitaria';
        case 'transporte': return 'De transporte';
        default: return '-';
    }
}

function formatCombustible(tipo) {
    if (tipo === 'Gasolina') return 'Gasolina';
    if (tipo === 'Diesel') return 'Diesel';
    return '-';
}

// Cerrar modal al hacer clic fuera
window.onclick = function(event) {
    const modalEvidencia = document.getElementById('evidenciaModal');
    if (event.target === modalEvidencia) {
        cerrarModalEvidencia();
    }
    
    const modalUnidad = document.getElementById('unidadModal');
    if (event.target === modalUnidad) {
        cerrarModalUnidad();
    }
}
