<?php
// dashboard/estado_diario.php — Estado de ruta × día
// Rediseñado con la identidad visual unificada (taller_gastos.php)
require_once __DIR__ . '/includes/dashboard_init.php';

$is_presentacion = isset($_GET['presentacion']) && (string) $_GET['presentacion'] === '1';

$dashboard_page_title  = 'Estado de Ruta x Día · Control de Diesel';
$dashboard_page        = 'estado-diario';
$dashboard_nav_active  = 'estado_diario';
$dashboard_extra_styles = ['assets/estado-diario.css?v=2026-04-25-unified-red'];
$dashboard_body_attrs  = $is_presentacion ? 'data-presentacion="1"' : '';
$dashboard_main_class  = 'estado-diario-main';

require_once __DIR__ . '/includes/dashboard_head.php';
require_once __DIR__ . '/includes/dashboard_shell_top.php';
require_once __DIR__ . '/includes/dashboard_main_open.php';
?>
<?php if ($is_presentacion): ?>
    <a class="estado-presentacion-exit" href="estado_diario.php" title="Salir de modo presentación">↩ Modo normal</a>
<?php endif; ?>

<!-- Header de página unificado -->
<header class="page-header" id="estadoPageHeader">
    <div>
        <h1>Estado de ruta × día</h1>
        <p class="page-subtitle">Vista calendario consolidada con presupuesto vs real.</p>
    </div>
    <div class="header-actions">
        <button class="btn-secondary" type="button" onclick="estadoDiario.load(true)" title="Actualizar datos">
            <span aria-hidden="true">🔄</span> Actualizar
        </button>
        <?php if ($is_presentacion): ?>
            <a class="btn-secondary" href="estado_diario.php" title="Salir de modo presentación">Modo normal</a>
        <?php else: ?>
            <a class="btn-primary" href="estado_diario.php?presentacion=1" title="Modo presentación (proyector)">📺 Presentación</a>
        <?php endif; ?>
    </div>
</header>

<!-- Filtros (estilo unificado tipo filter-bar) -->
<section class="estado-filtros-card estado-filtros-collapsed" id="edFiltrosCard">
    <div class="estado-filtros-header">
        <div class="estado-filtros-header-left">
            <h2 class="estado-filtros-title">Filtros</h2>
            <div class="estado-filtros-quick">
                <div class="estado-quick-field">
                    <label for="edMesRapido">Mes</label>
                    <select id="edMesRapido" class="tg-select">
                        <option value="custom" selected>Personalizado</option>
                    </select>
                </div>
                <div class="estado-quick-field">
                    <label for="edTipoOperacion">Tipo</label>
                    <select id="edTipoOperacion" class="tg-select">
                        <option value="rutas">Rutas</option>
                        <option value="utilitarias">Utilitarias</option>
                        <option value="ambas" selected>Ambas</option>
                    </select>
                </div>
            </div>
            <div id="edFiltrosResumen" class="estado-filtros-resumen"></div>
        </div>
        <button type="button" class="btn-secondary estado-filtros-toggle" id="edFiltrosToggle" aria-expanded="false">Mostrar</button>
    </div>

    <div class="estado-filtros-content" id="edFiltrosContent">
        <div class="estado-filtros-stack">
            <div class="estado-filtros-section">
                <div class="estado-filtros-section-label">Período</div>
                <div class="estado-filtros-row estado-filtros-row--time">
                    <div class="filter-field">
                        <label for="edDesde">Desde</label>
                        <input type="date" id="edDesde" class="range-input">
                    </div>
                    <div class="filter-field">
                        <label for="edHasta">Hasta</label>
                        <input type="date" id="edHasta" class="range-input">
                    </div>
                </div>
            </div>

            <div class="estado-filtros-section">
                <div class="estado-filtros-section-label">Contexto</div>
                <div class="estado-filtros-row estado-filtros-row--context">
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
                </div>
            </div>

            <div class="estado-filtros-advanced-bar">
                <button type="button" class="estado-advanced-toggle" id="edAdvancedToggle" aria-expanded="false" aria-controls="edAdvancedFilters">
                    <span class="estado-advanced-toggle-title">Análisis y alcance</span>
                    <span class="estado-advanced-toggle-hint">Comparación, reglas y segmentación</span>
                    <span class="estado-advanced-chevron" aria-hidden="true">▾</span>
                </button>
                <span id="edAdvancedSummary" class="estado-advanced-summary"></span>
            </div>

            <div id="edAdvancedFilters" class="estado-filtros-advanced" role="region" aria-label="Filtros avanzados">
                <div class="estado-filtros-row estado-filtros-row--analysis">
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
                </div>
                <div class="estado-filtros-row estado-filtros-row--scope">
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
                    </div>
                </div>
                <div class="estado-filtros-row estado-filtros-row--actions">
                    <div class="estado-inline-actions">
                        <button class="btn-secondary" type="button" id="edResetBtn">Limpiar filtros</button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- KPIs en estilo unificado -->
<section class="estado-kpis-grid" id="estadoKpisGrid">
    <article class="estado-kpi-card">
        <span class="estado-kpi-label">Litros presupuestados</span>
        <strong id="edKpiPresupuesto">--</strong>
        <small id="edKpiPresupuestoMeta">--</small>
    </article>
    <article class="estado-kpi-card">
        <span class="estado-kpi-label">Litros reales</span>
        <strong id="edKpiReal">--</strong>
        <small id="edKpiRealMeta">--</small>
    </article>
    <article class="estado-kpi-card estado-kpi-precio">
        <span class="estado-kpi-label">Precio promedio / L</span>
        <strong id="edKpiPrecioLitro">--</strong>
        <small id="edKpiPrecioLitroMeta">--</small>
    </article>
    <article class="estado-kpi-card">
        <span class="estado-kpi-label">Diferencia</span>
        <strong id="edKpiDelta">--</strong>
        <small id="edKpiDiasExceso">--</small>
    </article>
    <article class="estado-kpi-card">
        <span class="estado-kpi-label">Costo real</span>
        <strong id="edKpiCosto">--</strong>
        <small id="edKpiPromedio">--</small>
    </article>
    <article class="estado-kpi-card estado-kpi-highlight">
        <span class="estado-kpi-label">Meta diaria restante</span>
        <strong id="edKpiMetaRestante">--</strong>
        <small id="edKpiRestanteMeta">--</small>
    </article>
</section>

<!-- Comparativo lado a lado (oculto por defecto) -->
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

<!-- Calendario -->
<section id="estadoCalendario" class="estado-calendario-wrap">
    <div class="estado-loading">
        <div class="spinner"></div>
        Cargando calendario…
    </div>
</section>

        </main>
    </div>

    <!-- Modal de detalle de día -->
    <div class="modal-overlay" id="estadoDetalleModal" style="display:none;">
        <div class="modal-content-form estado-detalle-modal">
            <button class="modal-close" type="button" id="estadoDetalleClose" aria-label="Cerrar">✕</button>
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

    <script src="assets/dashboard-cedis-sync.js?v=<?= htmlspecialchars((string) $dashboard_assets_ver) ?>"></script>
    <script src="assets/estado-diario.js?v=2026-04-25-unified-red"></script>
    <script>
    /* Inicializar filtros colapsados + sincronizar texto del botón Mostrar/Ocultar */
    (function () {
        const card   = document.getElementById('edFiltrosCard');
        const toggle = document.getElementById('edFiltrosToggle');
        if (!card || !toggle) return;

        function syncBtn() {
            const collapsed = card.classList.contains('estado-filtros-collapsed');
            toggle.textContent = collapsed ? 'Mostrar' : 'Ocultar';
            toggle.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
        }

        // Asegurar estado inicial colapsado
        card.classList.add('estado-filtros-collapsed');
        syncBtn();

        // Si el JS de estado-diario ya tiene un handler propio, lo dejamos correr;
        // este escucha "después" para mantener el texto sincronizado.
        toggle.addEventListener('click', function () {
            // Espera al siguiente tick por si el otro handler togglea la clase
            setTimeout(function () {
                // Si ningún otro handler lo cambió, lo togglemos manualmente
                if (!toggle.dataset.handled) {
                    card.classList.toggle('estado-filtros-collapsed');
                }
                syncBtn();
            }, 0);
        }, true);

        // Observar cambios de la clase para mantener el botón actualizado
        const observer = new MutationObserver(syncBtn);
        observer.observe(card, { attributes: true, attributeFilter: ['class'] });
    })();
    </script>
</body>
</html>
