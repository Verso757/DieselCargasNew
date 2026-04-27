<?php
// dashboard/correcciones_km.php - Módulo de corrección de kilometrajes anómalos
require_once __DIR__ . '/includes/dashboard_init.php';
$dashboard_page_title = 'Correcciones - Control de Diesel';
$dashboard_page = 'correcciones-km';
$dashboard_nav_active = 'correcciones';
require_once __DIR__ . '/includes/dashboard_head.php';
require_once __DIR__ . '/includes/dashboard_shell_top.php';
require_once __DIR__ . '/includes/dashboard_sidebar.php';
require_once __DIR__ . '/includes/dashboard_main_open.php';
?>

            <header class="page-header">
                <div>
                    <h1>Correcciones</h1>
                    <p class="page-subtitle" id="correccionesSubtitle">Rutas con km/L anómalos (Venta &gt; 5, Utilitaria &gt; 15)</p>
                </div>
                <div class="header-actions">
                    <select id="correccionesTipo" class="tipo-unidad-select" style="height: 32px;">
                        <option value="rendimiento" selected>Km/L</option>
                        <option value="ingreso">Exceso ingreso</option>
                    </select>
                    <select id="cedisFilter" class="tipo-unidad-select" style="height: 32px;">
                        <option value="0" selected>Todos</option>
                        <option value="1">Mochis</option>
                        <option value="2">Guasave</option>
                        <option value="3">Culiacán</option>
                    </select>
                    <input id="correccionesUmbralPrecio" class="range-input" type="number" step="0.01" min="0" value="30" style="height: 32px; width: 150px; display:none;" placeholder="Precio/L >" />
                    <button class="btn-secondary" onclick="cargarCorreccionesKm()">🔄 Actualizar</button>
                </div>
            </header>

            <section class="dashboard-compact">
                <div class="compact-card">
                    <div class="panel-header">
                        <span>Rutas en Corrección</span>
                        <span class="panel-badge" id="anomaliasBadge">--</span>
                    </div>
                    <div style="padding: 12px 12px 6px;">
                        <div class="kpis-row" id="anomaliasCards"></div>
                        <div id="anomaliasEmpty" style="padding: 14px 10px; color: var(--text-secondary); display:none;">No hay rutas anómalas en este momento.</div>
                    </div>
                </div>
            </section>

            <!-- Modal detalle por ruta (Correcciones) -->
            <div class="modal-overlay" id="anomaliaDetalleModal" onclick="cerrarModalCorreccionKm()">
                <div class="modal-content-form" onclick="event.stopPropagation()">
                    <button class="modal-close" type="button" onclick="cerrarModalCorreccionKm()">✕</button>
                    <div class="modal-header">
                        <h2 id="anomaliaDetalleTitulo">Detalle</h2>
                        <div id="anomaliaDetalleSubtitulo" class="modal-subtitle"></div>
                    </div>
                    <div class="modal-body-form" id="anomaliaDetalleBody"></div>
                    <div class="modal-actions-form" style="padding: 16px 24px; display:flex; justify-content:flex-end; gap: 10px; margin-top: 0;">
                        <button class="btn-secondary" type="button" onclick="cerrarModalCorreccionKm()">Cerrar</button>
                    </div>
                </div>
            </div>
        </main>
    </div>

    <script src="assets/dashboard-cedis-sync.js?v=<?= htmlspecialchars((string) $dashboard_assets_ver) ?>"></script>
    <script src="assets/dashboard.js?v=<?= htmlspecialchars((string) $dashboard_assets_ver) ?>"></script>
</body>
</html>
