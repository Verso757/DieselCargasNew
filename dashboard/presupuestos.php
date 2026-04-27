<?php
// dashboard/presupuestos.php - Presupuestos y comparativa por ruta
// Rediseñado con la identidad visual unificada (taller_gastos.php)
require_once __DIR__ . '/includes/dashboard_init.php';
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../segmentos_helper.php';

$rutas_iniciales = [];
try {
    $conn = getConnection();
    $rutas_iniciales = getRutasCatalogo($conn, 0);
    if (!is_array($rutas_iniciales)) {
        $rutas_iniciales = [];
    }
} catch (Throwable $e) {
    $rutas_iniciales = [];
}

$dashboard_page_title = 'Presupuestos · Control de Diesel';
$dashboard_page       = 'presupuestos';
$dashboard_nav_active = 'presupuestos';
require_once __DIR__ . '/includes/dashboard_head.php';
require_once __DIR__ . '/includes/dashboard_shell_top.php';
require_once __DIR__ . '/includes/dashboard_main_open.php';
?>
<style>
body[data-page="presupuestos"] {
    --pres-good: #059669;
    --pres-bad:  #dc2626;
    --pres-warn: #ca8a04;
}

body[data-page="presupuestos"] .pres-toolbar {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 10px;
}

body[data-page="presupuestos"] .pres-week-nav {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    background: #fff;
    border: 1px solid var(--border-color);
    border-radius: var(--radius-md);
    padding: 4px 6px;
    box-shadow: var(--shadow-xs);
}
body[data-page="presupuestos"] .pres-week-nav input[type="week"],
body[data-page="presupuestos"] .pres-week-nav input[type="date"] {
    height: 30px;
    border: none;
    background: transparent;
    padding: 0 6px;
    font-size: 12.5px;
    font-weight: 600;
}
body[data-page="presupuestos"] .pres-week-nav input[type="week"]:focus,
body[data-page="presupuestos"] .pres-week-nav input[type="date"]:focus { box-shadow: none; }
body[data-page="presupuestos"] .pres-arrow-btn {
    width: 30px; height: 30px;
    border-radius: var(--radius-sm);
    border: 1px solid transparent;
    background: var(--bg-tertiary);
    color: var(--text-secondary);
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 12px;
    transition: all var(--transition-fast);
}
body[data-page="presupuestos"] .pres-arrow-btn:hover { background: var(--accent-light); color: var(--accent); border-color: var(--accent); }

body[data-page="presupuestos"] .pres-week-label {
    font-size: 11px;
    color: var(--text-tertiary);
    margin-left: 4px;
}

body[data-page="presupuestos"] .pres-form-card {
    margin-bottom: 14px;
    transition: all 0.25s ease;
}
body[data-page="presupuestos"] .pres-form-toolbar {
    display: flex;
    flex-wrap: wrap;
    align-items: flex-end;
    gap: 12px;
    padding: 14px 16px 6px;
}
body[data-page="presupuestos"] .pres-form-toolbar > div:first-child { flex: 1; min-width: 240px; }

body[data-page="presupuestos"] .pres-form-grid {
    display: grid;
    grid-template-columns: repeat(6, minmax(0, 1fr));
    gap: 8px;
    padding: 10px 16px 16px;
}
body[data-page="presupuestos"] .pres-day {
    background: var(--bg-secondary);
    border: 1px solid var(--border-color);
    border-radius: var(--radius-md);
    padding: 8px 6px 10px;
    text-align: center;
    transition: border-color var(--transition-fast);
}
body[data-page="presupuestos"] .pres-day:focus-within { border-color: var(--accent); background: var(--accent-lighter); }
body[data-page="presupuestos"] .pres-day-label {
    font-size: 10px;
    font-weight: 800;
    text-transform: uppercase;
    letter-spacing: 0.08em;
    color: var(--text-tertiary);
    margin-bottom: 6px;
}
body[data-page="presupuestos"] .pres-day input {
    width: 100%;
    height: 36px;
    text-align: center;
    font-size: 13px;
    font-weight: 700;
    font-variant-numeric: tabular-nums;
    border: 1px solid var(--border-color);
    border-radius: var(--radius-sm);
    background: #fff;
}

@media (max-width: 980px) { body[data-page="presupuestos"] .pres-form-grid { grid-template-columns: repeat(3, 1fr); } }
@media (max-width: 540px) { body[data-page="presupuestos"] .pres-form-grid { grid-template-columns: repeat(2, 1fr); } }

body[data-page="presupuestos"] .pres-comparativa-body {
    display: flex;
    flex-direction: column;
    max-height: calc(100vh - 320px);
    overflow-y: auto;
    padding: 12px 14px;
    gap: 8px;
}

body[data-page="presupuestos"] .pres-sort-btn.active {
    background: var(--accent);
    color: #fff;
    border-color: var(--accent);
}

body[data-page="presupuestos"] .modal-body-form { padding: 18px 22px; }
</style>

<header class="page-header">
    <div>
        <h1>Presupuestos</h1>
        <p class="page-subtitle">Litros por ruta / día vs real</p>
    </div>
    <div class="header-actions">
        <div class="tipo-unidad-filter">
            <label for="cedisFilter">CEDIS</label>
            <select id="cedisFilter" class="tipo-unidad-select" style="min-width:130px;">
                <option value="0" selected>Todos</option>
                <option value="1">Mochis</option>
                <option value="2">Guasave</option>
                <option value="3">Culiacán</option>
            </select>
        </div>
        <button class="btn-secondary" onclick="cargarDatos()" title="Actualizar">
            <span aria-hidden="true">🔄</span> Actualizar
        </button>
        <div class="pres-toolbar">
            <div class="pres-week-nav" title="Selección de semana">
                <button id="prevWeekBtn" class="pres-arrow-btn" type="button" title="Semana anterior" onclick="goPrevWeek()">◀</button>
                <input id="weekPicker" type="week" value="" aria-label="Semana">
                <button id="nextWeekBtn" class="pres-arrow-btn" type="button" title="Semana siguiente" onclick="goNextWeek()">▶</button>
            </div>
            <div class="pres-week-nav" title="Rango personalizado">
                <input id="presDesde" type="date" title="Desde" style="max-width:140px;">
                <span style="color:var(--text-tertiary); font-size:12px;">→</span>
                <input id="presHasta" type="date" title="Hasta" style="max-width:140px;">
                <button id="btnAplicarRangoPres" class="btn-secondary" type="button" onclick="aplicarRangoPresupuesto()" style="height:30px; padding:0 10px; font-size:12px;">Aplicar</button>
            </div>
            <button id="btnPresupuestoToggle" class="btn-primary" type="button" title="Alta / Modificación de Presupuesto" onclick="toggleFormularioPresupuesto()">
                <span aria-hidden="true">🧾</span> Nuevo / Editar
            </button>
            <span id="weekRangeLabel" class="pres-week-label"></span>
        </div>
    </div>
</header>

<!-- Alta / Modificación (oculto por defecto; se abre con el botón) -->
<div id="formularioPresupuesto" class="table-card pres-form-card" style="display:none;">
    <div class="table-header">
        <h3>Alta / Modificación de Presupuesto</h3>
        <div style="display:flex; gap:8px;">
            <button class="btn-primary" type="button" onclick="guardarPresupuestoSemanaSeleccionada()">Guardar</button>
            <button class="btn-secondary" type="button" onclick="limpiarFormularioPresupuestoSemana()">Limpiar</button>
        </div>
    </div>
    <div class="pres-form-toolbar">
        <div>
            <label for="presRutaSelect">Ruta</label>
            <select id="presRutaSelect" class="range-input" style="width:100%;">
                <option value="">Selecciona una ruta</option>
                <?php foreach ($rutas_iniciales as $ruta): ?>
                    <option value="<?= htmlspecialchars((string)$ruta, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars((string)$ruta, ENT_QUOTES, 'UTF-8') ?></option>
                <?php endforeach; ?>
            </select>
        </div>
    </div>

    <div class="pres-form-grid">
        <?php
        $dias = ['Lun','Mar','Mié','Jue','Vie','Sáb'];
        foreach ($dias as $i => $d): ?>
        <div class="pres-day">
            <div class="pres-day-label"><?= $d ?></div>
            <input id="presLitros<?= $i ?>" type="number" min="0" step="0.01" placeholder="L" inputmode="decimal">
        </div>
        <?php endforeach; ?>
    </div>
</div>

<!-- KPIs de Presupuestos -->
<div class="tg-kpi-row" id="presKpiRow">
    <div class="tg-kpi-card success">
        <div class="tg-kpi-label">Total Ahorrado</div>
        <div class="tg-kpi-value success" id="kpiTotalAhorro">--</div>
        <div class="tg-kpi-sub" id="kpiTotalAhorroMXN">--</div>
    </div>
    <div class="tg-kpi-card danger">
        <div class="tg-kpi-label">Total Exceso</div>
        <div class="tg-kpi-value danger" id="kpiTotalExceso">--</div>
        <div class="tg-kpi-sub" id="kpiTotalExcesoMXN">--</div>
    </div>
    <div class="tg-kpi-card">
        <div class="tg-kpi-label">Balance Neto</div>
        <div class="tg-kpi-value accent" id="kpiBalanceNeto">--</div>
        <div class="tg-kpi-sub" id="kpiBalanceNetoMXN">--</div>
    </div>
    <div class="tg-kpi-card info">
        <div class="tg-kpi-label">Total Presupuestado</div>
        <div class="tg-kpi-value info" id="kpiTotalPresupuestado">--</div>
        <div class="tg-kpi-sub" id="kpiTotalPresupuestadoMXN">--</div>
    </div>
    <div class="tg-kpi-card warning">
        <div class="tg-kpi-label">Total Consumido</div>
        <div class="tg-kpi-value warning" id="kpiTotalConsumido">--</div>
        <div class="tg-kpi-sub" id="kpiTotalConsumidoMXN">--</div>
    </div>
</div>

<!-- Comparativa por Ruta -->
<div class="table-card">
    <div class="table-header">
        <h3>Comparativa por Ruta (Semanal)</h3>
        <div style="display:flex; gap:8px; align-items:center;">
            <span class="tg-filter-label">Ordenar</span>
            <button class="btn-secondary pres-sort-btn active" onclick="ordenarComparativa('ruta')" id="btnOrdenRuta" style="padding:6px 12px; font-size:12px;">Ruta</button>
            <button class="btn-secondary pres-sort-btn" onclick="ordenarComparativa('ahorro')" id="btnOrdenAhorro" style="padding:6px 12px; font-size:12px;">Ahorro</button>
            <button class="btn-secondary pres-sort-btn" onclick="ordenarComparativa('exceso')" id="btnOrdenExceso" style="padding:6px 12px; font-size:12px;">Exceso</button>
        </div>
    </div>
    <div id="comparativaMatrizBody" class="pres-comparativa-body">
        <div class="tg-empty">
            <div class="spinner"></div>
            <div class="tg-empty-title">Cargando comparativa…</div>
            <div class="tg-empty-sub">Calculando litros por ruta y día.</div>
        </div>
    </div>
</div>

<!-- Modal detalle por ruta/día -->
<div class="modal-overlay" id="presDetalleModal" onclick="cerrarModalPresDetalle()">
    <div class="modal-content-form" onclick="event.stopPropagation()">
        <button class="modal-close" type="button" onclick="cerrarModalPresDetalle()" aria-label="Cerrar">✕</button>
        <div class="modal-header">
            <h2 id="presDetalleTitulo">Detalle</h2>
            <div id="presDetalleSubtitulo" class="modal-subtitle"></div>
        </div>
        <div class="modal-body-form" id="presDetalleBody"></div>
        <div class="modal-actions-form">
            <button class="btn-secondary" type="button" onclick="cerrarModalPresDetalle()">Cerrar</button>
        </div>
    </div>
</div>

        </main>
    </div>

    <script src="assets/dashboard-cedis-sync.js?v=<?= htmlspecialchars((string) $dashboard_assets_ver) ?>"></script>
    <script src="assets/dashboard.js?v=<?= htmlspecialchars((string) $dashboard_assets_ver) ?>"></script>
    <script>
        function toggleFormularioPresupuesto() {
            const formulario = document.getElementById('formularioPresupuesto');
            if (!formulario) return;
            const isOpen = formulario.style.display !== 'none' && formulario.style.display !== '';
            formulario.style.display = isOpen ? 'none' : 'block';
        }

        // Resaltar el botón de orden activo
        (function () {
            const sortButtons = document.querySelectorAll('.pres-sort-btn');
            const origOrdenar = window.ordenarComparativa;
            window.ordenarComparativa = function (criterio) {
                sortButtons.forEach(b => b.classList.remove('active'));
                const target = document.getElementById('btnOrden' + criterio.charAt(0).toUpperCase() + criterio.slice(1));
                if (target) target.classList.add('active');
                if (typeof origOrdenar === 'function') return origOrdenar(criterio);
            };
        })();

        window.addEventListener('load', () => {
            if (typeof cargarRutasPresupuesto === 'function') {
                cargarRutasPresupuesto();
            }
        });
    </script>
</body>
</html>
