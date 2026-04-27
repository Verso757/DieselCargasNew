<?php
// dashboard/evidencias.php - Gestor de evidencias
require_once __DIR__ . '/includes/dashboard_init.php';
$dashboard_page_title = 'Evidencias - Control de Diesel';
$dashboard_page = 'evidencias';
$dashboard_nav_active = 'evidencias';
require_once __DIR__ . '/includes/dashboard_head.php';
require_once __DIR__ . '/includes/dashboard_shell_top.php';
require_once __DIR__ . '/includes/dashboard_sidebar.php';
require_once __DIR__ . '/includes/dashboard_main_open.php';
?>
            <header class="page-header">
                <div>
                    <h1>Gestor de Evidencias</h1>
                    <p class="page-subtitle">Revisión y validación de cargas</p>
                </div>
                <div class="header-actions">
                    <button class="btn-secondary" onclick="cargarEvidencias()">🔄 Actualizar</button>
                    <button class="btn-success" onclick="abrirReporteExcel()" style="background-color: #10b981; border-color: #10b981;">📊 Generar Excel</button>
                    <button class="btn-success" onclick="abrirReportePDF()">📄 Generar PDF</button>
                    <button class="btn-primary" id="btnRecalcularTodas" onclick="recalcularTodas()">⚙️ Recalcular todas</button>
                </div>
            </header>

            <!-- Filtros -->
            <section class="filters-section">
                <div class="filters-card">
                    <div class="filter-group">
                        <label>Buscar por Unidad/Folio</label>
                        <input type="text" id="searchInput" placeholder="Buscar..." onkeyup="filtrarEvidencias()">
                    </div>
                    <div class="filter-group">
                        <label>Ruta</label>
                        <select id="rutaFiltro" onchange="filtrarEvidencias()">
                            <option value="">Todas</option>
                        </select>
                    </div>
                    <div class="filter-group">
                        <label>CEDIS</label>
                        <select id="cedisFilter">
                            <option value="0" selected>Todos</option>
                            <option value="1">Mochis</option>
                            <option value="2">Guasave</option>
                            <option value="3">Culiacán</option>
                        </select>
                    </div>
                    <div class="filter-group">
                        <label>Desde</label>
                        <input type="date" id="fechaDesdeFiltro" onchange="cargarEvidencias()" oninput="cargarEvidencias()">
                    </div>
                    <div class="filter-group">
                        <label>Hasta</label>
                        <input type="date" id="fechaHastaFiltro" onchange="cargarEvidencias()" oninput="cargarEvidencias()">
                    </div>
                    <div class="filter-group">
                        <label>Estado</label>
                        <select id="estadoFiltro" onchange="cargarEvidencias()">
                            <option value="">Todos</option>
                            <option value="aprobado">Aprobado</option>
                            <option value="pendiente">Pendiente</option>
                            <option value="rechazado">Rechazado</option>
                        </select>
                    </div>
                    <div class="filter-group">
                        <button class="btn-primary" onclick="limpiarFiltros()">Limpiar</button>
                    </div>
                </div>
            </section>

            <!-- Tabla de Evidencias -->
            <section class="evidencias-list-container">
                <div class="table-container">
                    <table class="evidencias-table" id="evidenciasTable">
                        <thead>
                            <tr>
                                <th class="sortable" data-sort="fecha" onclick="ordenarEvidencias('fecha')">Fecha</th>
                                <th class="sortable" data-sort="unidad" onclick="ordenarEvidencias('unidad')">Unidad</th>
                                <th class="sortable" data-sort="ruta" onclick="ordenarEvidencias('ruta')">Ruta</th>
                                <th class="sortable" data-sort="vendedor" onclick="ordenarEvidencias('vendedor')">Vendedor</th>
                                <th class="sortable" data-sort="gasolinera" onclick="ordenarEvidencias('gasolinera')">Gasolinera</th>
                                <th class="sortable" data-sort="litros" onclick="ordenarEvidencias('litros')">Litros</th>
                                <th class="sortable" data-sort="costo" onclick="ordenarEvidencias('costo')">Costo</th>
                                <th class="sortable" data-sort="rendimiento" onclick="ordenarEvidencias('rendimiento')">Rendimiento</th>
                                <th class="sortable" data-sort="estado" onclick="ordenarEvidencias('estado')">Estado</th>
                                <th>Acción</th>
                            </tr>
                        </thead>
                        <tbody id="evidenciasGrid">
                            <tr>
                                <td colspan="10" style="text-align: center; padding: 2rem;">
                                    <div class="spinner"></div>
                                    <p>Cargando evidencias...</p>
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

    <!-- Modal de Evidencia -->
    <div class="modal-overlay" id="evidenciaModal">
        <div class="modal-evidencia">
            <button class="modal-close" onclick="cerrarModalEvidencia()">✕</button>
            
            <div class="modal-body">
                <div class="evidencia-info">
                    <h2>Detalles de la Carga</h2>
                    <div class="info-grid" id="infoGrid">
                        <!-- Se llenará dinámicamente -->
                    </div>
                </div>

                <div class="evidencia-gallery">
                    <div class="gallery-main">
                        <img id="mainImage" src="" alt="Evidencia principal">
                        <div class="image-controls">
                            <button onclick="rotarImagen()">🔄 Rotar</button>
                            <button onclick="descargarImagen()">⬇️ Descargar</button>
                            <button onclick="ampliarImagen()">🔍 Ampliar</button>
                        </div>
                    </div>
                    
                    <div class="gallery-thumbs">
                        <div class="thumb-item" onclick="cambiarImagen('ticket', this)">
                            <img id="thumbTicket" src="" alt="Ticket">
                            <span>Ticket</span>
                        </div>
                        <div class="thumb-item" onclick="cambiarImagen('odometro', this)">
                            <img id="thumbOdometro" src="" alt="Odómetro">
                            <span>Odómetro</span>
                        </div>
                    </div>
                </div>
            </div>

            <div class="modal-actions">
                <button class="btn-secondary" id="btnCerrarModal" onclick="cerrarModalEvidencia()">Cerrar</button>
                <button class="btn-primary" id="btnEditar" onclick="habilitarEdicion()">✏️ Editar</button>
                <button class="btn-success" id="btnGuardar" onclick="guardarEdicion()" style="display: none;">💾 Guardar y Recalcular</button>
                <button class="btn-secondary" id="btnCancelar" onclick="cancelarEdicion()" style="display: none;">🚫 Cancelar</button>
                <button class="btn-success" id="btnAprobar" onclick="aprobarCarga()">✓ Aprobar</button>
                <button class="btn-danger" id="btnRechazar" onclick="rechazarCarga()">✗ Rechazar</button>
                <button class="btn-danger" id="btnEliminar" onclick="eliminarCarga()" style="display: none;">🗑️ Eliminar</button>
            </div>
        </div>
    </div>

    <script src="assets/dashboard-cedis-sync.js?v=<?= htmlspecialchars((string) $dashboard_assets_ver) ?>"></script>
    <script>
        function abrirReportePDF() {
            const fechaInicio = document.getElementById('fechaDesdeFiltro')?.value || '';
            const fechaFin = document.getElementById('fechaHastaFiltro')?.value || '';
            const cedis = document.getElementById('cedisFilter')?.value || '0';
            
            const params = new URLSearchParams({
                fecha_inicio: fechaInicio,
                fecha_fin: fechaFin,
                cedis: cedis
            });
            window.open(`reporte_pdf.php?${params.toString()}`, '_blank');
        }

        function abrirReporteExcel() {
            const fechaInicio = document.getElementById('fechaDesdeFiltro')?.value || '';
            const fechaFin = document.getElementById('fechaHastaFiltro')?.value || '';
            const cedis = document.getElementById('cedisFilter')?.value || '0';
            
            const params = new URLSearchParams({
                fecha_inicio: fechaInicio,
                fecha_fin: fechaFin,
                cedis: cedis
            });
            window.location.href = `reporte_excel.php?${params.toString()}`;
        }

        let evidenciaActual = null;
        let imagenActualTipo = 'ticket';
        let rotacionActual = 0;
        let todasEvidencias = [];
        let evidenciasFiltradas = [];
        let paginaActual = 1;
        const itemsPorPagina = 12;
        const EVIDENCIAS_STATE_KEY = 'diesel_evidencias_state_v1';

        let sortKey = 'fecha';
        let sortDir = 'desc';

        function normalizarEstadoFiltrosEvidencias(estado = {}) {
            const pagina = Number.parseInt(estado?.paginaActual, 10);
            const diaLegacy = String(estado?.dia || '');
            const desde = String(estado?.desde || diaLegacy);
            const hasta = String(estado?.hasta || diaLegacy);
            return {
                search: String(estado?.search || ''),
                ruta: String(estado?.ruta || ''),
                desde,
                hasta,
                estado: String(estado?.estado || ''),
                paginaActual: Number.isFinite(pagina) && pagina > 0 ? pagina : 1,
                sortKey: String(estado?.sortKey || 'fecha'),
                sortDir: String(estado?.sortDir || 'desc') === 'asc' ? 'asc' : 'desc'
            };
        }

        function obtenerEstadoFiltrosEvidencias() {
            return normalizarEstadoFiltrosEvidencias({
                search: document.getElementById('searchInput')?.value || '',
                ruta: document.getElementById('rutaFiltro')?.value || '',
                desde: document.getElementById('fechaDesdeFiltro')?.value || '',
                hasta: document.getElementById('fechaHastaFiltro')?.value || '',
                estado: document.getElementById('estadoFiltro')?.value || '',
                paginaActual,
                sortKey,
                sortDir
            });
        }

        function guardarEstadoFiltrosEvidencias(estado = obtenerEstadoFiltrosEvidencias()) {
            try {
                localStorage.setItem(EVIDENCIAS_STATE_KEY, JSON.stringify(normalizarEstadoFiltrosEvidencias(estado)));
            } catch (_) {}
        }

        function leerEstadoFiltrosEvidencias() {
            try {
                const raw = localStorage.getItem(EVIDENCIAS_STATE_KEY);
                if (!raw) return normalizarEstadoFiltrosEvidencias();
                return normalizarEstadoFiltrosEvidencias(JSON.parse(raw));
            } catch (_) {
                return normalizarEstadoFiltrosEvidencias();
            }
        }

        function aplicarEstadoFiltrosEvidencias(estado = {}, options = {}) {
            const { skipSave = false } = options;
            const estadoNormalizado = normalizarEstadoFiltrosEvidencias(estado);

            const searchInput = document.getElementById('searchInput');
            const rutaFiltro = document.getElementById('rutaFiltro');
            const fechaDesdeFiltro = document.getElementById('fechaDesdeFiltro');
            const fechaHastaFiltro = document.getElementById('fechaHastaFiltro');
            const estadoFiltro = document.getElementById('estadoFiltro');

            if (searchInput) searchInput.value = estadoNormalizado.search;
            if (fechaDesdeFiltro) fechaDesdeFiltro.value = estadoNormalizado.desde;
            if (fechaHastaFiltro) fechaHastaFiltro.value = estadoNormalizado.hasta;
            if (estadoFiltro) estadoFiltro.value = estadoNormalizado.estado;
            if (rutaFiltro) {
                const rutaExiste = Array.from(rutaFiltro.options).some(opt => String(opt.value) === estadoNormalizado.ruta);
                rutaFiltro.value = rutaExiste ? estadoNormalizado.ruta : '';
            }

            sortKey = estadoNormalizado.sortKey;
            sortDir = estadoNormalizado.sortDir;
            paginaActual = estadoNormalizado.paginaActual;

            filtrarEvidencias({ preservePage: true, skipSave });
        }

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

        function toggleSidebar() {
            const sidebar = document.querySelector('.sidebar');
            if (!sidebar) return;
            const nextState = !sidebar.classList.contains('active');
            sidebar.classList.toggle('active', nextState);
            document.body.classList.toggle('sidebar-open', nextState && window.innerWidth <= 768);
        }

        document.addEventListener('click', (e) => {
            const sidebar = document.querySelector('.sidebar');
            const menuToggle = document.querySelector('.menu-toggle');
            if (window.innerWidth <= 768 && sidebar?.classList.contains('active')) {
                const clickedSidebar = sidebar.contains(e.target);
                const clickedToggle = menuToggle ? menuToggle.contains(e.target) : false;
                if (!clickedSidebar && !clickedToggle) {
                    sidebar.classList.remove('active');
                    document.body.classList.remove('sidebar-open');
                }
            }
        });

        window.addEventListener('resize', () => {
            if (window.innerWidth > 768) {
                document.querySelector('.sidebar')?.classList.remove('active');
                document.body.classList.remove('sidebar-open');
            }
        });

        initSidebarDesktopHover();

        function getFechaOperativa(ev) {
            if (!ev) return '';
            return ev.fecha_operativa || ev.fecha_captura_dispositivo || ev.fecha_carga || '';
        }

        function cedisNombre(cedis) {
            const v = Number.parseInt(cedis, 10);
            switch (v) {
                case 1: return 'Mochis';
                case 2: return 'Guasave';
                case 3: return 'Culiacán';
                default: return 'N/A';
            }
        }

        function renderCedisLabel(evidencia) {
            const calculado = evidencia?.cedis_calculado ?? evidencia?.cedis;
            const override = evidencia?.cedis_override;
            const finalCedis = evidencia?.cedis;

            const nombreFinal = cedisNombre(finalCedis);
            const nombreCalc = cedisNombre(calculado);

            const hasOverride = override !== null && override !== undefined && String(override) !== '';
            if (hasOverride) {
                const diff = (Number.parseInt(override, 10) !== Number.parseInt(calculado, 10));
                const title = diff ? `Calculado: ${nombreCalc}` : 'Corrección manual';
                return `${nombreFinal} <span class="badge badge-warning" title="${title.replace(/"/g, '&quot;')}">Manual</span>`;
            }
            return `${nombreFinal}`;
        }

        async function cargarEvidencias(estadoObjetivo = null) {
            try {
            const estadoActual = normalizarEstadoFiltrosEvidencias(estadoObjetivo || obtenerEstadoFiltrosEvidencias());

                if (estadoObjetivo && typeof estadoObjetivo === 'object') {
                    const searchInput = document.getElementById('searchInput');
                    const fechaDesdeFiltro = document.getElementById('fechaDesdeFiltro');
                    const fechaHastaFiltro = document.getElementById('fechaHastaFiltro');
                    const estadoFiltro = document.getElementById('estadoFiltro');
                    if (searchInput) searchInput.value = String(estadoActual.search || '');
                    if (fechaDesdeFiltro) fechaDesdeFiltro.value = String(estadoActual.desde || '');
                    if (fechaHastaFiltro) fechaHastaFiltro.value = String(estadoActual.hasta || '');
                    if (estadoFiltro) estadoFiltro.value = String(estadoActual.estado || '');
                }

                const cedisSel = document.getElementById('cedisFilter');
                const cedisVal = cedisSel ? String(cedisSel.value || '0') : (localStorage.getItem('diesel_cedis_filter') || '0');
                const searchActual = String(document.getElementById('searchInput')?.value || estadoActual.search || '').trim();
                let desde = String(document.getElementById('fechaDesdeFiltro')?.value || estadoActual.desde || '').trim();
                let hasta = String(document.getElementById('fechaHastaFiltro')?.value || estadoActual.hasta || '').trim();
                const estadoVal = String(document.getElementById('estadoFiltro')?.value || estadoActual.estado || '').trim();

                estadoActual.search = searchActual;
                estadoActual.desde = desde;
                estadoActual.hasta = hasta;
                estadoActual.estado = estadoVal;

                if (desde && hasta && desde > hasta) {
                    const tmp = desde;
                    desde = hasta;
                    hasta = tmp;
                    estadoActual.desde = desde;
                    estadoActual.hasta = hasta;
                    const desdeEl = document.getElementById('fechaDesdeFiltro');
                    const hastaEl = document.getElementById('fechaHastaFiltro');
                    if (desdeEl) desdeEl.value = desde;
                    if (hastaEl) hastaEl.value = hasta;
                }

                const params = new URLSearchParams();
                params.set('por_pagina', '2000');
                params.set('cedis', String(cedisVal || '0'));
                if (searchActual) params.set('busqueda', searchActual);
                if (desde) params.set('fecha_inicio', desde);
                if (hasta) params.set('fecha_fin', hasta);
                if (estadoVal) params.set('estado', estadoVal);

                const response = await fetch('api/get_evidencias.php?' + params.toString(), { credentials: 'same-origin', cache: 'no-store' });
                const data = await response.json();
                
                console.log('Datos recibidos de API:', data);
                console.log('Total de evidencias:', data.evidencias?.length);
                
                if (data.success) {
                    todasEvidencias = data.evidencias;
                    cargarRutasUnicas(estadoActual.ruta);
                    aplicarEstadoFiltrosEvidencias(estadoActual, { skipSave: true });
                    console.log('Evidencias filtradas:', evidenciasFiltradas);
                }
            } catch (error) {
                console.error('Error:', error);
                mostrarError('Error al cargar evidencias');
            }
        }

        function ordenarEvidencias(key) {
            if (sortKey === key) {
                sortDir = (sortDir === 'asc') ? 'desc' : 'asc';
            } else {
                sortKey = key;
                // Por defecto: fecha desc, numéricos desc, texto asc
                if (key === 'fecha' || key === 'litros' || key === 'costo' || key === 'rendimiento') {
                    sortDir = 'desc';
                } else {
                    sortDir = 'asc';
                }
            }
            aplicarOrdenEvidencias();
            paginaActual = 1;
            renderizarEvidencias();
            guardarEstadoFiltrosEvidencias();
        }

        function aplicarOrdenEvidencias() {
            if (!Array.isArray(evidenciasFiltradas)) return;

            const dir = (sortDir === 'asc') ? 1 : -1;

            const getNum = (v) => {
                const n = Number(v);
                return Number.isFinite(n) ? n : 0;
            };

            const getStr = (v) => String(v ?? '').toLowerCase();

            const getDateMs = (ev) => {
                const s = getFechaOperativa(ev);
                if (!s) return 0;
                // s suele venir como 'YYYY-MM-DD HH:mm:ss' o 'YYYY-MM-DD'
                const iso = String(s).trim().replace(' ', 'T');
                const ms = Date.parse(iso);
                return Number.isFinite(ms) ? ms : 0;
            };

            evidenciasFiltradas.sort((a, b) => {
                let va;
                let vb;

                switch (sortKey) {
                    case 'fecha':
                        va = getDateMs(a);
                        vb = getDateMs(b);
                        return (va - vb) * dir;
                    case 'unidad':
                        va = getStr(a.numero_unidad_real || a.numero_unidad);
                        vb = getStr(b.numero_unidad_real || b.numero_unidad);
                        return va.localeCompare(vb) * dir;
                    case 'ruta':
                        va = getStr(a.ruta);
                        vb = getStr(b.ruta);
                        return va.localeCompare(vb) * dir;
                    case 'vendedor':
                        va = getStr(a.vendedor);
                        vb = getStr(b.vendedor);
                        return va.localeCompare(vb) * dir;
                    case 'gasolinera':
                        va = getStr(a.gasolinera);
                        vb = getStr(b.gasolinera);
                        return va.localeCompare(vb) * dir;
                    case 'litros':
                        va = getNum(a.litros_cargados);
                        vb = getNum(b.litros_cargados);
                        return (va - vb) * dir;
                    case 'costo':
                        va = getNum(a.total_pagado);
                        vb = getNum(b.total_pagado);
                        return (va - vb) * dir;
                    case 'rendimiento':
                        va = getNum(a.rendimiento);
                        vb = getNum(b.rendimiento);
                        return (va - vb) * dir;
                    case 'estado':
                        va = getStr(a.estado);
                        vb = getStr(b.estado);
                        return va.localeCompare(vb) * dir;
                    default:
                        return 0;
                }
            });

            actualizarIndicadoresOrden();
        }

        function actualizarIndicadoresOrden() {
            const headers = document.querySelectorAll('.evidencias-table th.sortable');
            headers.forEach(th => {
                th.removeAttribute('data-sort-dir');
                if (th.getAttribute('data-sort') === sortKey) {
                    th.setAttribute('data-sort-dir', sortDir);
                }
            });
        }

        function renderizarEvidencias() {
            const tbody = document.getElementById('evidenciasGrid');
            const inicio = (paginaActual - 1) * itemsPorPagina;
            const fin = inicio + itemsPorPagina;
            const evidenciasPagina = evidenciasFiltradas.slice(inicio, fin);

            if (evidenciasPagina.length === 0) {
                tbody.innerHTML = '<tr><td colspan="10" style="text-align: center; padding: 2rem; color: #757575;">No se encontraron evidencias</td></tr>';
                return;
            }

            tbody.innerHTML = evidenciasPagina.map(ev => {
                // Determinar si la unidad real difiere de la asignada
                const unidadAsignada = ev.numero_unidad || 'N/A';
                const unidadReal = ev.numero_unidad_real || unidadAsignada;
                const esDiferente = unidadReal !== unidadAsignada && ev.numero_unidad_real;
                
                return `
                <tr onclick='abrirModalEvidencia(${JSON.stringify(ev).replace(/'/g, "&apos;")})' style="cursor: pointer;">
                    <td>${formatearFecha(getFechaOperativa(ev))}</td>
                    <td>
                        <strong>${esDiferente 
                            ? `${unidadReal} <span class="badge badge-warning" title="Unidad asignada a ruta: ${unidadAsignada}">⚠️</span>` 
                            : unidadAsignada
                        }</strong>
                    </td>
                    <td>${ev.ruta || 'N/A'}${obtenerBadgePuntoBase(ev)}</td>
                    <td>${ev.vendedor || 'N/A'}</td>
                    <td>${ev.gasolinera || 'N/A'}</td>
                    <td>${parseFloat(ev.litros_cargados).toFixed(1)} L</td>
                    <td>${formatearMoneda(ev.total_pagado)}</td>
                    <td>${formatearRendimiento(ev.rendimiento)}</td>
                    <td>
                        <span class="badge badge-${ev.estado}">${ev.estado || 'pendiente'}</span>
                        ${(String(ev.carga_offline) === '1' || ev.carga_offline === 1)
                            ? `<span class="badge badge-warning" title="${ev.fecha_sincronizacion ? ('Sincronizado: ' + new Date(ev.fecha_sincronizacion).toLocaleString('es-MX')) : 'Registrado sin sincronización'}">offline</span>`
                            : ''
                        }
                    </td>
                    <td><button class="btn-view" onclick="event.stopPropagation(); abrirModalEvidencia(${JSON.stringify(ev).replace(/'/g, "&apos;")})">👁️ Ver</button></td>
                </tr>
            `;
            }).join('');

            renderizarPaginacion();
            cargarRutasUnicas(document.getElementById('rutaFiltro')?.value || '');
        }

        function renderizarPaginacion() {
            const totalPaginas = Math.ceil(evidenciasFiltradas.length / itemsPorPagina);
            const paginacion = document.getElementById('pagination');
            
            if (totalPaginas <= 1) {
                paginacion.innerHTML = '';
                return;
            }

            let html = '<button onclick="cambiarPagina(' + (paginaActual - 1) + ')" ' + (paginaActual === 1 ? 'disabled' : '') + '>← Anterior</button>';
            
            for (let i = 1; i <= totalPaginas; i++) {
                if (i === 1 || i === totalPaginas || (i >= paginaActual - 2 && i <= paginaActual + 2)) {
                    html += '<button class="' + (i === paginaActual ? 'active' : '') + '" onclick="cambiarPagina(' + i + ')">' + i + '</button>';
                } else if (i === paginaActual - 3 || i === paginaActual + 3) {
                    html += '<span>...</span>';
                }
            }
            
            html += '<button onclick="cambiarPagina(' + (paginaActual + 1) + ')" ' + (paginaActual === totalPaginas ? 'disabled' : '') + '>Siguiente →</button>';
            
            paginacion.innerHTML = html;
        }

        function cambiarPagina(pagina) {
            const totalPaginas = Math.ceil(evidenciasFiltradas.length / itemsPorPagina);
            if (pagina < 1 || pagina > totalPaginas) return;
            paginaActual = pagina;
            renderizarEvidencias();
            guardarEstadoFiltrosEvidencias();
            window.scrollTo({ top: 0, behavior: 'smooth' });
        }

        function filtrarEvidencias(options = {}) {
            const { preservePage = false, skipSave = false } = options;
            const search = document.getElementById('searchInput').value.toLowerCase();
            const ruta = document.getElementById('rutaFiltro').value;
            const desde = document.getElementById('fechaDesdeFiltro').value;
            const hasta = document.getElementById('fechaHastaFiltro').value;
            const estado = document.getElementById('estadoFiltro').value;

            let desdeFiltro = String(desde || '');
            let hastaFiltro = String(hasta || '');
            if (desdeFiltro && hastaFiltro && desdeFiltro > hastaFiltro) {
                const tmp = desdeFiltro;
                desdeFiltro = hastaFiltro;
                hastaFiltro = tmp;
                const desdeEl = document.getElementById('fechaDesdeFiltro');
                const hastaEl = document.getElementById('fechaHastaFiltro');
                if (desdeEl) desdeEl.value = desdeFiltro;
                if (hastaEl) hastaEl.value = hastaFiltro;
            }

            evidenciasFiltradas = todasEvidencias.filter(ev => {
                const unidadAsignada = String(ev.numero_unidad || '').toLowerCase();
                const unidadReal = String(ev.numero_unidad_real || '').toLowerCase();
                const folio = String(ev.folio || '').toLowerCase();
                const matchSearch = !search || 
                    unidadAsignada.includes(search) ||
                    unidadReal.includes(search) ||
                    folio.includes(search);
                
                const matchRuta = !ruta || String(ev.ruta) === String(ruta);
                const fechaOp = getFechaOperativa(ev);
                const fechaDia = fechaOp ? String(fechaOp).slice(0, 10) : '';
                const matchDesde = !desdeFiltro || (fechaDia && fechaDia >= desdeFiltro);
                const matchHasta = !hastaFiltro || (fechaDia && fechaDia <= hastaFiltro);
                const matchEstado = !estado || ev.estado === estado;

                return matchSearch && matchRuta && matchDesde && matchHasta && matchEstado;
            });

            if (!preservePage) {
                paginaActual = 1;
            }
            aplicarOrdenEvidencias();

            const totalPaginas = Math.max(1, Math.ceil(evidenciasFiltradas.length / itemsPorPagina));
            paginaActual = Math.min(Math.max(Number(paginaActual) || 1, 1), totalPaginas);

            renderizarEvidencias();
            if (!skipSave) {
                guardarEstadoFiltrosEvidencias();
            }
        }

        function cargarRutasUnicas(rutaSeleccionada = null) {
            const rutasSet = new Set();
            todasEvidencias.forEach(ev => {
                if (ev.ruta) rutasSet.add(ev.ruta);
            });
            
            const rutaSelect = document.getElementById('rutaFiltro');
            if (!rutaSelect) return;

            const rutaActual = rutaSeleccionada !== null ? String(rutaSeleccionada || '') : String(rutaSelect.value || '');
            const rutasActuales = Array.from(rutaSelect.options).map(opt => opt.value);
            const rutasNuevas = Array.from(rutasSet).sort();
            
            if (JSON.stringify(rutasActuales.slice(1)) !== JSON.stringify(rutasNuevas)) {
                rutaSelect.innerHTML = '<option value="">Todas</option>' + 
                    rutasNuevas.map(ruta => `<option value="${ruta}">${ruta}</option>`).join('');
            }

            const rutaExiste = rutasNuevas.some(ruta => String(ruta) === rutaActual);
            rutaSelect.value = rutaExiste ? rutaActual : '';
        }

        function limpiarFiltros() {
            document.getElementById('searchInput').value = '';
            document.getElementById('rutaFiltro').value = '';
            document.getElementById('fechaDesdeFiltro').value = '';
            document.getElementById('fechaHastaFiltro').value = '';
            document.getElementById('estadoFiltro').value = '';
            paginaActual = 1;
            filtrarEvidencias();
        }

        function abrirModalEvidencia(evidencia) {
            evidenciaActual = evidencia;
            rotacionActual = 0;
            imagenActualTipo = 'ticket';

            const rolRaw = (document.body?.dataset?.rol || 'usuario');
            const rol = String(rolRaw).toLowerCase().trim();
            const rolNorm = (rol === 'administrador' || rol === 'administrator') ? 'admin' : rol;
            const canDelete = (rolNorm === 'admin' || rolNorm === 'supervisor');
            const canEdit = (rolNorm === 'admin' || rolNorm === 'supervisor');

            // Resetear botones
            document.getElementById('btnEditar').style.display = canEdit ? 'inline-block' : 'none';
            document.getElementById('btnAprobar').style.display = 'inline-block';
            document.getElementById('btnRechazar').style.display = 'inline-block';
            document.getElementById('btnCerrarModal').style.display = 'inline-block';
            document.getElementById('btnGuardar').style.display = 'none';
            document.getElementById('btnCancelar').style.display = 'none';
            document.getElementById('btnEliminar').style.display = canDelete ? 'inline-block' : 'none';

            // Determinar si la unidad real difiere de la asignada
            const unidadAsignada = evidencia.numero_unidad || 'N/A';
            const unidadReal = evidencia.numero_unidad_real || unidadAsignada;
            const esDiferente = unidadReal !== unidadAsignada && evidencia.numero_unidad_real;
            const fechaOperativa = getFechaOperativa(evidencia);
            const detallePuntoBase = obtenerDetallePuntoBase(evidencia);
            
            // Llenar información
            document.getElementById('infoGrid').innerHTML = `
                <div class="info-item"><label>Unidad (asignada):</label><span id="spanUnidadAsignada" data-val="${unidadAsignada}">${unidadAsignada}</span></div>
                <div class="info-item"><label>Unidad real:</label><span id="spanUnidadReal" data-val="${evidencia.numero_unidad_real || ''}">${esDiferente ? `<strong>${unidadReal}</strong>` : (evidencia.numero_unidad_real ? unidadReal : '—')}</span></div>
                <div class="info-item"><label>Ruta:</label><span id="spanRuta" data-val="${evidencia.ruta || ''}">${evidencia.ruta || 'N/A'}</span></div>
                ${detallePuntoBase ? `<div class="info-item full-width"><label>Línea base:</label><span style="color: #d97706; font-weight: 600;">${detallePuntoBase}</span></div>` : ''}
                <div class="info-item"><label>Vendedor:</label><span>${evidencia.vendedor || 'N/A'}</span></div>
                <div class="info-item"><label>CEDIS:</label><span id="spanCedis" data-val="${(evidencia.cedis_override ?? '')}" data-calculado="${(evidencia.cedis_calculado ?? evidencia.cedis ?? '')}">${renderCedisLabel(evidencia)}</span></div>
                <div class="info-item"><label>Fecha:</label><span id="spanFecha" data-val="${fechaOperativa || ''}">${formatearFechaCompleta(fechaOperativa)}</span></div>
                <div class="info-item"><label>Litros:</label><span id="spanLitros" data-val="${evidencia.litros_cargados}">${parseFloat(evidencia.litros_cargados).toFixed(2)} L</span></div>
                <div class="info-item"><label>Precio/Litro:</label><span id="spanPrecio" data-val="${evidencia.precio_litro}">${formatearMoneda(evidencia.precio_litro)}</span></div>
                <div class="info-item"><label>Total Pagado:</label><span id="spanTotal" data-val="${evidencia.total_pagado}">${formatearMoneda(evidencia.total_pagado)}</span></div>
                <div class="info-item"><label>Combustible:</label><span id="spanCombustible" data-val="${evidencia.tipo_combustible || 'Diesel'}">${evidencia.tipo_combustible || 'Diesel'}</span></div>
                <div class="info-item"><label>Kilometraje:</label><span id="spanKm" data-val="${evidencia.kilometraje_actual}">${formatearEntero(evidencia.kilometraje_actual)} km</span></div>
                <div class="info-item"><label>Dif. Km:</label><span id="spanDifKm">${formatearDiferenciaKm(evidencia.diferencia_km)}</span></div>
                <div class="info-item"><label>Rendimiento:</label><span id="spanRendimiento">${formatearRendimiento(evidencia.rendimiento)}</span></div>
                <div class="info-item"><label>Gasolinera:</label><span id="spanGasolinera" data-val="${evidencia.gasolinera || ''}">${evidencia.gasolinera || 'N/A'}</span></div>
                <div class="info-item full-width"><label>Observaciones:</label><span id="spanObs" data-val="${evidencia.observaciones || ''}">${evidencia.observaciones ? evidencia.observaciones : '—'}</span></div>
            `;

            // Cargar imágenes
            document.getElementById('thumbTicket').src = '../uploads/tickets/' + evidencia.foto_ticket;
            document.getElementById('thumbOdometro').src = '../uploads/odometros/' + evidencia.foto_odometro;
            
            cambiarImagen('ticket');
            
            document.getElementById('evidenciaModal').classList.add('active');
            document.body.style.overflow = 'hidden';
        }

        function cerrarModalEvidencia() {
            document.getElementById('evidenciaModal').classList.remove('active');
            document.body.style.overflow = '';
            evidenciaActual = null;
        }

        function cambiarImagen(tipo, triggerEl = null) {
            imagenActualTipo = tipo;
            rotacionActual = 0;
            const mainImage = document.getElementById('mainImage');
            
            const paths = {
                ticket: '../uploads/tickets/' + evidenciaActual.foto_ticket,
                odometro: '../uploads/odometros/' + evidenciaActual.foto_odometro
            };
            
            mainImage.src = paths[tipo];
            mainImage.style.transform = 'rotate(0deg)';
            
            document.querySelectorAll('.thumb-item').forEach(el => el.classList.remove('active'));
            const thumbActivo = triggerEl || document.querySelector(`.thumb-item[onclick*="'${tipo}'"]`);
            thumbActivo?.classList.add('active');
        }

        function rotarImagen() {
            rotacionActual = (rotacionActual + 90) % 360;
            document.getElementById('mainImage').style.transform = `rotate(${rotacionActual}deg)`;
        }

        function descargarImagen() {
            const img = document.getElementById('mainImage');
            const link = document.createElement('a');
            link.href = img.src;
            link.download = `${imagenActualTipo}_${evidenciaActual.numero_unidad}_${Date.now()}.jpg`;
            link.click();
        }

        function ampliarImagen() {
            const img = document.getElementById('mainImage');
            window.open(img.src, '_blank');
        }

        async function aprobarCarga() {
            if (!confirm('¿Aprobar esta carga?')) return;
            
            try {
                const response = await fetch('api/actualizar_estado_carga.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    credentials: 'same-origin',
                    body: JSON.stringify({
                        id: evidenciaActual.id,
                        estado: 'aprobado',
                        comentarios: null
                    })
                });
                
                const data = await response.json();
                if (data.success) {
                    alert('Carga aprobada exitosamente');
                    cerrarModalEvidencia();
                    await cargarEvidencias();
                }
            } catch (error) {
                alert('Error al aprobar la carga');
            }
        }

        async function rechazarCarga() {
            const motivo = prompt('¿Motivo del rechazo?');
            if (!motivo) return;
            
            try {
                const response = await fetch('api/actualizar_estado_carga.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    credentials: 'same-origin',
                    body: JSON.stringify({
                        id: evidenciaActual.id,
                        estado: 'rechazado',
                        comentarios: motivo
                    })
                });
                
                const data = await response.json();
                if (data.success) {
                    alert('Carga rechazada');
                    cerrarModalEvidencia();
                    await cargarEvidencias();
                }
            } catch (error) {
                alert('Error al rechazar la carga');
            }
        }

        async function eliminarCarga() {
            if (!evidenciaActual?.id) return;

            const rolRaw = (document.body?.dataset?.rol || 'usuario');
            const rol = String(rolRaw).toLowerCase().trim();
            const rolNorm = (rol === 'administrador' || rol === 'administrator') ? 'admin' : rol;
            if (!(rolNorm === 'admin' || rolNorm === 'supervisor')) {
                alert('No tienes permisos para eliminar cargas');
                return;
            }

            const motivo = prompt('Motivo de eliminación (obligatorio):');
            if (!motivo || !String(motivo).trim()) return;

            const unidad = evidenciaActual.numero_unidad_real || evidenciaActual.numero_unidad || '';
            const fecha = getFechaOperativa(evidenciaActual) || '';
            const ok = confirm(`Eliminar esta carga/evidencia?\n\nUnidad: ${unidad}\nFecha: ${fecha}\n\nEsto ocultará la carga del sistema y no contará en reportes. Esta acción no se puede deshacer.`);
            if (!ok) return;

            try {
                const response = await fetch('api/eliminar_carga.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    credentials: 'same-origin',
                    cache: 'no-store',
                    body: JSON.stringify({ id: evidenciaActual.id, motivo })
                });

                const rawText = await response.text();
                let data;
                try {
                    data = JSON.parse(rawText);
                } catch (e) {
                    console.error('Respuesta no JSON:', rawText);
                    alert('Error al eliminar: el servidor no devolvió JSON.\nPosible sesión expirada o error interno.');
                    return;
                }

                if (!response.ok || !data.success) {
                    const msg = data?.message || `HTTP ${response.status}`;
                    alert('No se pudo eliminar: ' + msg);
                    return;
                }
                alert('Carga eliminada');
                cerrarModalEvidencia();
                await cargarEvidencias();
            } catch (e) {
                console.error(e);
                alert('Error al eliminar la carga');
            }
        }

        function formatearFecha(fecha) {
            return new Date(fecha).toLocaleString('es-MX', { 
                year: 'numeric', month: 'short', day: 'numeric',
                hour: '2-digit', minute: '2-digit'
            });
        }

        function formatearFechaCompleta(fecha) {
            return new Date(fecha).toLocaleString('es-MX', { 
                year: 'numeric', month: 'long', day: 'numeric',
                hour: '2-digit', minute: '2-digit'
            });
        }

        function toDateTimeLocalValue(fecha) {
            if (!fecha) return '';
            const s = String(fecha).trim();
            if (!s) return '';
            // Soporta "YYYY-MM-DD HH:MM:SS" o ISO
            const isoLike = s.includes('T') ? s : s.replace(' ', 'T');
            const d = new Date(isoLike);
            if (Number.isNaN(d.getTime())) return '';
            const pad = (n) => String(n).padStart(2, '0');
            return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}T${pad(d.getHours())}:${pad(d.getMinutes())}`;
        }

        function formatearMoneda(valor) {
            return parseFloat(valor).toLocaleString('es-MX', { style: 'currency', currency: 'MXN' });
        }

        function formatearEntero(valor) {
            return parseInt(valor).toLocaleString('es-MX');
        }

        function tieneNumero(valor) {
            if (valor === null || valor === undefined || valor === '') return false;
            const num = Number(valor);
            return Number.isFinite(num);
        }

        function formatearRendimiento(valor) {
            if (!tieneNumero(valor)) return 'N/A';
            return Number(valor).toFixed(2) + ' km/L';
        }

        function formatearDiferenciaKm(valor) {
            if (!tieneNumero(valor)) return 'N/A';
            return formatearEntero(Number(valor)) + ' km';
        }

        function obtenerDetallePuntoBase(evidencia) {
            if (!evidencia || !(String(evidencia.es_punto_base) === '1' || evidencia.es_punto_base === 1)) return '';

            const motivo = String(evidencia.motivo_base || '').trim();
            const mensajes = {
                inicio_ruta: 'Inicio de línea base para esta ruta; el rendimiento empezará a calcularse con la siguiente carga válida.',
                cambio_unidad: 'La ruta está trabajando con una unidad distinta a la habitual; el rendimiento se reinició desde esta carga.',
                regreso_unidad: 'La ruta regresó a una unidad previa; el rendimiento se reinició desde esta carga.',
                reinicio_odometro: 'Se detectó reinicio/inconsistencia de odómetro; el rendimiento se reinició desde esta carga.',
                inicio_segmento: 'Se inició una nueva línea base de rendimiento.',
            };

            return mensajes[motivo] || 'Carga tomada como línea base; el rendimiento se calculará en la siguiente carga.';
        }

        function obtenerBadgePuntoBase(evidencia) {
            const detalle = obtenerDetallePuntoBase(evidencia);
            if (!detalle) return '';
            return ` <span class="badge badge-warning" title="${detalle.replace(/"/g, '&quot;')}">Base</span>`;
        }

        function mostrarError(mensaje) {
            alert(mensaje);
        }

        function habilitarEdicion() {
            const spanUnidadAsignada = document.getElementById('spanUnidadAsignada');
            const spanUnidadReal = document.getElementById('spanUnidadReal');
            const spanRuta = document.getElementById('spanRuta');
            const spanCedis = document.getElementById('spanCedis');
            const spanFecha = document.getElementById('spanFecha');
            const spanLitros = document.getElementById('spanLitros');
            const spanPrecio = document.getElementById('spanPrecio');
            const spanTotal = document.getElementById('spanTotal');
            const spanCombustible = document.getElementById('spanCombustible');
            const spanKm = document.getElementById('spanKm');
            const spanGasolinera = document.getElementById('spanGasolinera');
            const spanObs = document.getElementById('spanObs');

            const valUnidadAsignada = spanUnidadAsignada?.getAttribute('data-val') || '';
            const valUnidadReal = spanUnidadReal?.getAttribute('data-val') || '';
            const valRuta = spanRuta?.getAttribute('data-val') || '';
            const valCedisOverride = spanCedis?.getAttribute('data-val') || '';
            const valCedisCalculado = spanCedis?.getAttribute('data-calculado') || '';
            const valFecha = spanFecha?.getAttribute('data-val') || '';
            const valLitros = spanLitros?.getAttribute('data-val') || '';
            const valPrecio = spanPrecio?.getAttribute('data-val') || '';
            const valTotal = spanTotal?.getAttribute('data-val') || '';
            const valCombustible = spanCombustible?.getAttribute('data-val') || 'Diesel';
            const valKm = spanKm?.getAttribute('data-val') || '';
            const valGasolinera = spanGasolinera?.getAttribute('data-val') || '';
            const valObs = spanObs?.getAttribute('data-val') || '';

            spanUnidadAsignada.innerHTML = `<input type="text" id="inputUnidadAsignada" value="${valUnidadAsignada}" style="width: 140px; padding: 5px;" placeholder="Ej. 123">`;
            spanUnidadReal.innerHTML = `<input type="text" id="inputUnidadReal" value="${valUnidadReal}" style="width: 140px; padding: 5px;" placeholder="Opcional">`;
            spanRuta.innerHTML = `<input type="text" id="inputRuta" value="${valRuta}" style="width: 160px; padding: 5px;" placeholder="Ej. Ruta 5">`;
            if (spanCedis) {
                const calcName = cedisNombre(valCedisCalculado);
                spanCedis.innerHTML = `
                    <select id="inputCedisOverride" style="width: 160px; padding: 5px;">
                        <option value="" ${valCedisOverride === '' ? 'selected' : ''}>Automático (${calcName})</option>
                        <option value="1" ${String(valCedisOverride) === '1' ? 'selected' : ''}>Mochis</option>
                        <option value="2" ${String(valCedisOverride) === '2' ? 'selected' : ''}>Guasave</option>
                        <option value="3" ${String(valCedisOverride) === '3' ? 'selected' : ''}>Culiacán</option>
                    </select>
                `;
            }
            spanFecha.innerHTML = `<input type="datetime-local" id="inputFecha" value="${toDateTimeLocalValue(valFecha)}" style="width: 190px; padding: 5px;">`;
            spanLitros.innerHTML = `<input type="number" id="inputLitros" value="${valLitros}" step="0.01" style="width: 120px; padding: 5px;">`;
            spanPrecio.innerHTML = `<input type="number" id="inputPrecio" value="${valPrecio}" step="0.01" style="width: 120px; padding: 5px;">`;
            spanTotal.innerHTML = `<input type="number" id="inputTotal" value="${valTotal}" step="0.01" style="width: 120px; padding: 5px;" placeholder="(auto)">`;
            spanCombustible.innerHTML = `
                <select id="inputCombustible" style="width: 140px; padding: 5px;">
                    <option value="Diesel" ${String(valCombustible).toLowerCase() === 'diesel' ? 'selected' : ''}>Diesel</option>
                    <option value="Gasolina" ${String(valCombustible).toLowerCase() === 'gasolina' ? 'selected' : ''}>Gasolina</option>
                </select>
            `;
            spanKm.innerHTML = `<input type="number" id="inputKm" value="${valKm}" step="1" style="width: 120px; padding: 5px;">`;
            spanGasolinera.innerHTML = `<input type="text" id="inputGasolinera" value="${valGasolinera}" style="width: 240px; padding: 5px;" placeholder="Nombre">`;
            spanObs.innerHTML = `<textarea id="inputObs" rows="2" style="width: 100%; padding: 8px; resize: vertical;" placeholder="Opcional">${valObs}</textarea>`;
            
            document.getElementById('btnEditar').style.display = 'none';
            document.getElementById('btnAprobar').style.display = 'none';
            document.getElementById('btnRechazar').style.display = 'none';
            document.getElementById('btnCerrarModal').style.display = 'none';
            
            document.getElementById('btnGuardar').style.display = 'inline-block';
            document.getElementById('btnCancelar').style.display = 'inline-block';
        }

        function cancelarEdicion() {
            abrirModalEvidencia(evidenciaActual);
        }

        async function guardarEdicion() {
            const inputUnidadAsignada = document.getElementById('inputUnidadAsignada');
            const inputUnidadReal = document.getElementById('inputUnidadReal');
            const inputRuta = document.getElementById('inputRuta');
            const inputCedisOverride = document.getElementById('inputCedisOverride');
            const inputFecha = document.getElementById('inputFecha');
            const inputLitros = document.getElementById('inputLitros');
            const inputPrecio = document.getElementById('inputPrecio');
            const inputTotal = document.getElementById('inputTotal');
            const inputCombustible = document.getElementById('inputCombustible');
            const inputKm = document.getElementById('inputKm');
            const inputGasolinera = document.getElementById('inputGasolinera');
            const inputObs = document.getElementById('inputObs');

            if (!inputUnidadAsignada || !inputFecha || !inputLitros || !inputKm) return;

            const nuevosLitros = parseFloat(inputLitros.value);
            const nuevoKm = parseFloat(inputKm.value);

            if (isNaN(nuevosLitros) || isNaN(nuevoKm)) {
                alert('Por favor ingrese valores válidos (Litros y Kilometraje)');
                return;
            }

            const numeroUnidadAsignada = String(inputUnidadAsignada.value || '').trim();
            if (!numeroUnidadAsignada) {
                alert('La unidad (asignada) es requerida');
                return;
            }

            const ruta = String(inputRuta?.value || '').trim();
            if (!ruta) {
                alert('La ruta es requerida');
                return;
            }

            const fechaCarga = String(inputFecha.value || '').trim();
            if (!fechaCarga) {
                alert('La fecha es requerida');
                return;
            }

            const precio = inputPrecio && inputPrecio.value !== '' ? parseFloat(inputPrecio.value) : null;
            const total = inputTotal && inputTotal.value !== '' ? parseFloat(inputTotal.value) : null;
            if (precio !== null && Number.isNaN(precio)) {
                alert('Precio/L inválido');
                return;
            }
            if (total !== null && Number.isNaN(total)) {
                alert('Total inválido');
                return;
            }

            const combustible = String(inputCombustible?.value || 'Diesel');
            const gasolinera = String(inputGasolinera?.value || '').trim();
            const obs = String(inputObs?.value || '').trim();
            const unidadReal = String(inputUnidadReal?.value || '').trim();

            const cedisOverrideRaw = String(inputCedisOverride?.value ?? '').trim();
            const cedisOverride = cedisOverrideRaw === '' ? null : Number.parseInt(cedisOverrideRaw, 10);
            if (cedisOverride !== null && ![1, 2, 3].includes(cedisOverride)) {
                alert('CEDIS inválido');
                return;
            }

            let totalFinal = total;
            if ((totalFinal === null || totalFinal === 0) && precio !== null && Number.isFinite(precio) && Number.isFinite(nuevosLitros)) {
                totalFinal = Math.round((precio * nuevosLitros) * 100) / 100;
            }

            if (!confirm('¿Desea guardar los cambios y recalcular si aplica?')) return;
            
            try {
                const response = await fetch('api/corregir_carga_campos.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    credentials: 'same-origin',
                    cache: 'no-store',
                    body: JSON.stringify({
                        carga_id: evidenciaActual.id,
                        numero_unidad: numeroUnidadAsignada,
                        numero_unidad_real: unidadReal || null,
                        ruta,
                        cedis_override: cedisOverride,
                        fecha_carga: fechaCarga,
                        kilometraje_actual: nuevoKm,
                        litros_cargados: nuevosLitros,
                        precio_litro: precio,
                        total_pagado: totalFinal,
                        tipo_combustible: combustible,
                        gasolinera: gasolinera || null,
                        observaciones: obs || null
                    })
                });

                const rawText = await response.text();
                let data;
                try {
                    data = JSON.parse(rawText);
                } catch (e) {
                    console.error('Respuesta no JSON:', rawText);
                    alert('Error: el servidor no devolvió JSON (posible sesión expirada).');
                    return;
                }
                
                if (data.success) {
                    alert('Actualizado correctamente.');

                    if (data.actual) {
                        evidenciaActual = { ...evidenciaActual, ...data.actual };
                    }

                    // Refrescar lista para que ruta/unidad/fecha se vean de inmediato
                    await cargarEvidencias();

                    // Re-abrir con el registro refrescado (incluye CEDIS calculado/final)
                    const refreshed = Array.isArray(todasEvidencias)
                        ? todasEvidencias.find(ev => String(ev?.id) === String(evidenciaActual?.id))
                        : null;
                    if (refreshed) {
                        evidenciaActual = refreshed;
                    }

                    // Recargar modal con datos actualizados
                    abrirModalEvidencia(evidenciaActual);
                } else {
                    alert('Error: ' + (data.message || 'No fue posible actualizar'));
                }
            } catch (error) {
                console.error(error);
                alert('Error al guardar cambios');
            }
        }

        async function recalcularTodas() {
            if (!confirm('Esto recalculará rendimiento y diferencia de km para todas las cargas (excepto rechazadas). ¿Desea continuar?')) return;
            const btn = document.getElementById('btnRecalcularTodas');
            const originalHtml = btn.innerHTML;
            btn.disabled = true;
            btn.innerHTML = '<span>⏳</span> Recalculando...';
            try {
                const response = await fetch('api/recalcular_todas.php', {
                    method: 'POST',
                    credentials: 'same-origin'
                });
                const rawText = await response.text();
                let data;
                try {
                    data = JSON.parse(rawText);
                } catch (_) {
                    alert('Error al recalcular todas. El servidor no devolvió JSON.\n\n' + rawText.slice(0, 500));
                    return;
                }

                if (response.ok && data.success) {
                    alert(`Recalculadas ${data.total_cargas} cargas en ${data.total_unidades} unidades.`);
                    await cargarEvidencias();
                } else {
                    alert('Error: ' + (data.message || `HTTP ${response.status}`));
                }
            } catch (error) {
                console.error(error);
                alert('Error al recalcular todas: ' + (error?.message || 'desconocido'));
            } finally {
                btn.disabled = false;
                btn.innerHTML = originalHtml;
            }
        }

        // Inicializar (CEDIS se completa con dashboard-cedis-sync.js)
        let __evidenciasBootOnce = false;
        function bootEvidenciasPage() {
            if (__evidenciasBootOnce) return;
            __evidenciasBootOnce = true;
            const cedisSel = document.getElementById('cedisFilter');
            if (cedisSel) {
                cedisSel.addEventListener('change', () => {
                    try { localStorage.setItem('diesel_cedis_filter', String(cedisSel.value || '0')); } catch (_) {}
                    cargarEvidencias();
                });
            }

            const estadoInicial = leerEstadoFiltrosEvidencias();
            cargarEvidencias(estadoInicial);

            document.addEventListener('keydown', (e) => {
                if (e.key === 'Escape' && document.getElementById('evidenciaModal').classList.contains('active')) {
                    cerrarModalEvidencia();
                }
            });
        }

        window.addEventListener('load', () => {
            if (window.__dieselCedisReady) {
                bootEvidenciasPage();
            } else {
                document.addEventListener('diesel:cedis-ready', bootEvidenciasPage, { once: true });
                setTimeout(() => bootEvidenciasPage(), 4000);
            }
        });
    </script>
</body>
</html>
