<?php
// dashboard/unidades.php - Gestión de unidades
require_once __DIR__ . '/includes/dashboard_init.php';
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/includes/dashboard_cedis.php';
$connUnidades = getConnection();
$cedis_filter_opts = dashboard_cedis_filter_options($connUnidades);
$cedis_solo = dashboard_cedis_physical_list($connUnidades);

$dashboard_page_title = 'Unidades - Control de Diesel';
$dashboard_page = 'unidades';
$dashboard_nav_active = 'unidades';
require_once __DIR__ . '/includes/dashboard_head.php';
require_once __DIR__ . '/includes/dashboard_shell_top.php';
require_once __DIR__ . '/includes/dashboard_sidebar.php';
require_once __DIR__ . '/includes/dashboard_main_open.php';
?>
            <header class="page-header">
                <div>
                    <h1>Gestión de Unidades</h1>
                    <p class="page-subtitle">Catálogo físico de vehículos y asignación operativa actual</p>
                </div>
                <div class="header-actions">
                    <button class="btn-secondary" onclick="cargarUnidades()">🔄 Actualizar</button>
                    <button class="btn-primary" onclick="abrirModalNuevaUnidad()">➕ Nueva Unidad</button>
                </div>
            </header>

            <section class="table-card" style="margin-bottom: 18px;">
                <div style="padding: 16px 18px; color: var(--text-secondary); font-size: 13px; line-height: 1.6;">
                    <strong style="color: var(--text-primary);">Nuevo esquema:</strong>
                    cada registro sigue representando una <strong>unidad física</strong>.
                    Los campos de <strong>ruta</strong> y <strong>vendedor/chofer</strong> representan la
                    <strong>asignación operativa actual</strong>. Si una unidad ya existe y cambia de ruta,
                    el sistema la reutiliza y actualiza su asignación en lugar de duplicarla.
                </div>
            </section>

            <!-- Filtros -->
            <section class="filters-card">
                <div class="filter-group">
                    <label>Buscar</label>
                    <input type="text" id="searchUnidad" placeholder="Buscar por unidad física, ruta actual, vendedor..." onkeyup="filtrarUnidades()">
                </div>
                <div class="filter-group">
                    <label>Estado</label>
                    <select id="estadoFiltro" onchange="filtrarUnidades()">
                        <option value="">Todos</option>
                        <option value="1" selected>Activas</option>
                        <option value="0">Inactivas</option>
                    </select>
                </div>
                <div class="filter-group">
                    <label>Ruta</label>
                    <select id="rutaFiltro" onchange="filtrarUnidades()">
                        <option value="">Todas</option>
                    </select>
                </div>
                <div class="filter-group">
                    <label>CEDIS</label>
                    <select id="cedisFilter" onchange="cargarUnidades()">
                        <?php foreach ($cedis_filter_opts as $c): ?>
                            <option value="<?= (int) $c['id'] ?>"<?= ((int) $c['id'] === 0) ? ' selected' : '' ?>><?= htmlspecialchars($c['nombre']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="filter-group">
                    <label>Tipo</label>
                    <select id="tipoFiltro" onchange="filtrarUnidades()">
                        <option value="">Todos</option>
                        <option value="venta">De venta</option>
                        <option value="utilitaria">Utilitarias</option>
                        <option value="transporte">De transporte</option>
                    </select>
                </div>
                <div class="filter-group">
                    <label>Combustible</label>
                    <select id="combustibleFiltro" onchange="filtrarUnidades()">
                        <option value="">Todos</option>
                        <option value="Diesel">Diesel</option>
                        <option value="Gasolina">Gasolina</option>
                    </select>
                </div>
                <button class="btn-secondary" onclick="limpiarFiltros()">Limpiar</button>
            </section>

            <!-- Tabla de Unidades -->
            <section class="table-card">
                <div class="table-header">
                    <h3>🚛 Unidades Registradas</h3>
                    <span class="badge badge-info" id="unidadesCount">0</span>
                </div>
                <div class="table-container">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Unidad</th>
                                <th>Ruta actual</th>
                                <th>Responsable actual</th>
                                <th>Tipo</th>
                                <th>Combustible</th>
                                <th>Placas</th>
                                <th>Marca/Modelo</th>
                                <th>Capacidad</th>
                                <th>Estado</th>
                                <th>QR Code</th>
                                <th>Acciones</th>
                            </tr>
                        </thead>
                        <tbody id="unidadesTable">
                            <tr>
                                <td colspan="11" class="loading-cell">
                                    <div class="spinner"></div>
                                    <span>Cargando unidades...</span>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>

            <!-- Paginación -->
            <div class="pagination" id="pagination"></div>
        </main>
    </div>

    <!-- Modal de Unidad -->
    <div class="modal-overlay" id="unidadModal">
        <div class="modal-content-form">
            <button class="modal-close" onclick="cerrarModalUnidad()">✕</button>
            
            <div class="modal-header">
                <h2 id="modalTitle">Editar Unidad</h2>
                <p style="margin-top: 6px; color: var(--text-secondary); font-size: 13px;">
                    Ruta y responsable modifican la asignación operativa actual de la unidad física.
                </p>
            </div>
            
            <div class="modal-body-form">
                <form id="unidadForm" onsubmit="guardarUnidad(event)">
                    <input type="hidden" id="unidadId">
                    
                    <div class="form-grid">
                        <div class="form-group">
                            <label for="qrCode">Código QR físico *</label>
                            <input type="text" id="qrCode" required placeholder="Ej: QR-001">
                        </div>
                        
                        <div class="form-group">
                            <label for="numeroUnidad">Número de Unidad física *</label>
                            <input type="text" id="numeroUnidad" required placeholder="Ej: 512">
                        </div>
                        
                        <div class="form-group">
                            <label for="ruta">Ruta operativa actual *</label>
                            <input type="text" id="ruta" required placeholder="Ej: 102">
                        </div>
                        
                        <div class="form-group">
                            <label for="vendedor">Responsable actual *</label>
                            <input type="text" id="vendedor" required placeholder="Nombre del vendedor o chofer actual">
                        </div>

                        <div class="form-group">
                            <label for="unidadCedis">CEDIS *</label>
                            <select id="unidadCedis" required>
                                <?php foreach ($cedis_solo as $c): ?>
                                    <option value="<?= (int) $c['id'] ?>"><?= htmlspecialchars($c['nombre']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="form-group">
                            <label for="tipoUnidad">Tipo de Unidad *</label>
                            <select id="tipoUnidad" required>
                                <option value="venta">De venta</option>
                                <option value="utilitaria">Utilitaria (eventos, taller)</option>
                                <option value="transporte">De transporte</option>
                            </select>
                        </div>

                        <div class="form-group">
                            <label for="tipoCombustible">Tipo de Combustible *</label>
                            <select id="tipoCombustible" required>
                                <option value="Diesel">Diesel</option>
                                <option value="Gasolina">Gasolina</option>
                            </select>
                        </div>
                        
                        <div class="form-group">
                            <label for="placas">Placas</label>
                            <input type="text" id="placas" placeholder="Ej: ABC-123-X">
                        </div>
                        
                        <div class="form-group">
                            <label for="marca">Marca</label>
                            <input type="text" id="marca" placeholder="Ej: Mercedes-Benz">
                        </div>
                        
                        <div class="form-group">
                            <label for="modelo">Modelo</label>
                            <input type="text" id="modelo" placeholder="Ej: Actros 2023">
                        </div>
                        
                        <div class="form-group">
                            <label for="capacidadTanque">Capacidad Tanque (L)</label>
                            <input type="number" id="capacidadTanque" step="0.01" placeholder="Ej: 300">
                        </div>
                        
                        <div class="form-group full-width">
                            <label class="checkbox-label">
                                <input type="checkbox" id="activo" checked>
                                <span>Unidad Activa</span>
                            </label>
                        </div>
                    </div>
                    
                    <div class="modal-actions">
                        <button type="button" class="btn-secondary" onclick="cerrarModalUnidad()">Cancelar</button>
                        <button type="submit" class="btn-primary">Guardar Cambios</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="assets/dashboard-cedis-sync.js?v=<?= htmlspecialchars((string) $dashboard_assets_ver) ?>"></script>
    <script src="assets/dashboard.js?v=<?= htmlspecialchars((string) $dashboard_assets_ver) ?>"></script>
</body>
</html>
