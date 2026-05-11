<?php
// dashboard/archivos.php - Expediente Digital de Unidades
require_once __DIR__ . '/includes/dashboard_init.php';
$dashboard_page_title = 'Documentos - Control de Diesel';
$dashboard_page = 'archivos';
$dashboard_nav_active = 'archivos';
require_once __DIR__ . '/includes/dashboard_head.php';
require_once __DIR__ . '/includes/dashboard_shell_top.php';
require_once __DIR__ . '/includes/dashboard_main_open.php';
?>
            <header class="page-header">
                <div>
                    <h1>Expediente Digital</h1>
                    <p class="page-subtitle">Gestión de pólizas, tarjetas de circulación, tags y documentos por unidad</p>
                </div>
                <div class="header-actions">
                    <button class="btn-secondary" onclick="cargarDocumentos()">🔄 Actualizar</button>
                    <button class="btn-primary" onclick="abrirModalNuevoDoc()">➕ Subir Documento</button>
                </div>
            </header>

            <!-- KPIs de Documentos -->
            <section class="dashboard-compact" style="margin-bottom: 20px;">
                <div class="kpis-row" style="grid-template-columns: repeat(3, 1fr);">
                    <div class="kpi-card">
                        <div class="kpi-content">
                            <div class="kpi-label">Documentos Vigentes</div>
                            <div class="kpi-value success" id="kpiVigentes"><div class="skeleton"></div></div>
                        </div>
                    </div>
                    <div class="kpi-card">
                        <div class="kpi-content">
                            <div class="kpi-label">Por Vencer (Próx. 30 días)</div>
                            <div class="kpi-value warning" id="kpiPorVencer"><div class="skeleton"></div></div>
                        </div>
                    </div>
                    <div class="kpi-card" style="border-right: none;">
                        <div class="kpi-content">
                            <div class="kpi-label">Vencidos</div>
                            <div class="kpi-value danger" id="kpiVencidos"><div class="skeleton"></div></div>
                        </div>
                    </div>
                </div>
            </section>

            <!-- Filtros -->
            <section class="filters-card">
                <div class="filter-group">
                    <label>Buscar (Unidad o Referencia)</label>
                    <input type="text" id="searchDoc" placeholder="Buscar..." onkeyup="filtrarDocs()">
                </div>
                <div class="filter-group">
                    <label>Tipo Documento</label>
                    <select id="tipoDocFiltro" class="range-input" onchange="filtrarDocs()">
                        <option value="">Todos</option>
                    </select>
                </div>
                <div class="filter-group">
                    <label>Estado</label>
                    <select id="estadoDocFiltro" class="range-input" onchange="filtrarDocs()">
                        <option value="">Todos</option>
                        <option value="vigente" selected>Vigentes</option>
                        <option value="alerta">Por vencer</option>
                        <option value="vencido">Vencidos</option>
                        <option value="historico">Historial (Inactivos)</option>
                    </select>
                </div>
                <div class="filter-group">
                    <label>&nbsp;</label>
                    <button class="btn-secondary" style="width:100%" onclick="limpiarFiltrosDocs()">Limpiar</button>
                </div>
            </section>

            <!-- Tabla de Documentos -->
            <section class="table-card">
                <div class="table-header">
                    <h3>📁 Expedientes y Documentación</h3>
                </div>
                <div class="table-container">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Unidad</th>
                                <th>Tipo</th>
                                <th>Referencia</th>
                                <th>Monto</th>
                                <th>Vencimiento</th>
                                <th>Estado</th>
                                <th>Subido por</th>
                                <th>Acciones</th>
                            </tr>
                        </thead>
                        <tbody id="docsTableBody">
                            <tr>
                                <td colspan="8" class="loading-cell">
                                    <div class="spinner"></div>
                                    <span>Cargando documentos...</span>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>
        </main>
    </div>

    <!-- Modal Subir Documento -->
    <div class="modal-overlay" id="modalDoc" style="display:none; z-index: 1000;">
        <div class="modal-content-form">
            <button class="modal-close" onclick="cerrarModalDoc()">✕</button>
            <div class="modal-header">
                <h2 id="modalDocTitle">Subir Nuevo Documento</h2>
                <p class="modal-subtitle">El archivo quedará vinculado al expediente de la unidad.</p>
            </div>
            
            <div class="modal-body-form">
                <form id="formDoc" onsubmit="guardarDocumento(event)">
                    <div class="form-grid">
                        <div class="form-group">
                            <label>Unidad *</label>
                            <select id="docUnidad" required class="range-input" style="width:100%;">
                                <option value="">Selecciona unidad...</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label>Tipo de Documento *</label>
                            <select id="docTipo" required class="range-input" style="width:100%;" onchange="verificarRequisitoVencimiento()">
                                <option value="">Selecciona tipo...</option>
                            </select>
                        </div>
                        <div class="form-group span-2">
                            <label>Número / Folio / Referencia</label>
                            <input type="text" id="docReferencia" placeholder="Ej. POL-123456789" class="range-input">
                        </div>
                        <div class="form-group">
                            <label>Fecha de Emisión (Opcional)</label>
                            <input type="date" id="docEmision" class="range-input">
                        </div>
                        <div class="form-group">
                            <label>Monto / Costo (Opcional)</label>
                            <input type="number" id="docMonto" step="0.01" min="0" placeholder="0.00" class="range-input">
                        </div>
                        <div class="form-group">
                            <label>Fecha de Vencimiento <span id="reqVencimiento" style="color:var(--danger); display:none;">*</span></label>
                            <input type="date" id="docVencimiento" class="range-input">
                        </div>
                        <div class="form-group">
                            <label>Avisar días antes del vencimiento</label>
                            <input type="number" id="docAlertar" value="30" min="1" max="90" class="range-input">
                        </div>
                        <div class="form-group">
                            <label>Archivo (PDF, JPG, PNG) *</label>
                            <input type="file" id="docArchivo" required accept=".pdf,image/jpeg,image/png" class="range-input" style="padding: 9px;">
                        </div>
                        <div class="form-group span-2">
                            <label>Notas adicionales</label>
                            <textarea id="docNotas" rows="2" class="range-input" placeholder="Comentarios sobre este documento..."></textarea>
                        </div>
                    </div>
                    <div class="modal-actions-form" style="margin-top: 20px;">
                        <button type="button" class="btn-secondary" onclick="cerrarModalDoc()">Cancelar</button>
                        <button type="submit" class="btn-primary" id="btnGuardarDoc">Subir y Guardar</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Modal Visor PDF/Imagen -->
    <div class="modal-overlay" id="modalVisor" style="display:none; z-index: 2000;">
        <div class="modal-content-form" style="max-width: 900px; height: 85vh; display: flex; flex-direction: column;">
            <div class="modal-header" style="display: flex; justify-content: space-between; align-items: center;">
                <h2 id="visorTitle">Visor de Documento</h2>
                <button class="btn-secondary" style="height: 32px; padding: 0 10px;" onclick="document.getElementById('modalVisor').style.display='none'">Cerrar</button>
            </div>
            <div class="modal-body-form" style="flex: 1; padding: 0; background: #333; display: flex; justify-content: center; align-items: center; overflow: hidden;">
                <iframe id="visorIframe" style="width: 100%; height: 100%; border: none; display:none;"></iframe>
                <img id="visorImg" style="max-width: 100%; max-height: 100%; object-fit: contain; display:none;">
            </div>
        </div>
    </div>

    <script src="assets/dashboard.js?v=<?= htmlspecialchars((string) $dashboard_assets_ver) ?>"></script>
    <script>
        // Variable global para manejar el catálogo y los requerimientos de fechas
        let catalogoTipos = [];

        function abrirModalNuevoDoc() {
            document.getElementById('formDoc').reset();
            document.getElementById('reqVencimiento').style.display = 'none';
            document.getElementById('docVencimiento').required = false;
            
            const modal = document.getElementById('modalDoc');
            modal.style.display = 'flex';
            document.body.classList.add('modal-open');
        }

        function cerrarModalDoc() {
            const modal = document.getElementById('modalDoc');
            modal.style.display = 'none';
            document.body.classList.remove('modal-open');
        }

        function abrirVisor(rutaUrl, tipo) {
            const modal = document.getElementById('modalVisor');
            const iframe = document.getElementById('visorIframe');
            const img = document.getElementById('visorImg');
            
            iframe.style.display = 'none';
            img.style.display = 'none';
            
            if (tipo === 'pdf') {
                iframe.src = rutaUrl;
                iframe.style.display = 'block';
            } else {
                img.src = rutaUrl;
                img.style.display = 'block';
            }
            
            modal.style.display = 'flex';
        }

        function verificarRequisitoVencimiento() {
            const select = document.getElementById('docTipo');
            const idSeleccionado = parseInt(select.value);
            const inputVencimiento = document.getElementById('docVencimiento');
            const asterisk = document.getElementById('reqVencimiento');
            
            const tipo = catalogoTipos.find(t => t.id === idSeleccionado);
            
            if (tipo && tipo.requiere_vencimiento == 1) {
                inputVencimiento.required = true;
                asterisk.style.display = 'inline';
            } else {
                inputVencimiento.required = false;
                asterisk.style.display = 'none';
            }
        }

        function limpiarFiltrosDocs() {
            document.getElementById('searchDoc').value = '';
            document.getElementById('tipoDocFiltro').value = '';
            document.getElementById('estadoDocFiltro').value = 'vigente';
            cargarDocumentos();
        }

        function filtrarDocs() {
            cargarDocumentos();
        }

        document.addEventListener('DOMContentLoaded', () => {
            cargarDocumentos();
        });

        async function cargarDocumentos() {
            const search = document.getElementById('searchDoc').value;
            const tipo = document.getElementById('tipoDocFiltro').value;
            const estado = document.getElementById('estadoDocFiltro').value;

            try {
                const res = await fetch(`api/get_archivos.php?busqueda=${encodeURIComponent(search)}&tipo=${tipo}&estado=${estado}`, { credentials: 'same-origin' });
                let data;
                try {
                    data = await res.json();
                } catch (parseErr) {
                    document.getElementById('docsTableBody').innerHTML = '<tr><td colspan="8" style="text-align:center; color:var(--danger);">Respuesta inválida del servidor</td></tr>';
                    return;
                }

                if (!res.ok || !data.success) {
                    const msg = (data && data.message) ? data.message : 'Error al cargar documentos';
                    if (res.status === 401) {
                        // No autenticado: redirigir a login
                        window.location.href = '../login.php';
                        return;
                    }
                    // Mostrar mensaje de error en la tabla y limpiar KPIs
                    try { document.getElementById('kpiVigentes').textContent = '--'; } catch(_) {}
                    try { document.getElementById('kpiPorVencer').textContent = '--'; } catch(_) {}
                    try { document.getElementById('kpiVencidos').textContent = '--'; } catch(_) {}
                    document.getElementById('docsTableBody').innerHTML = `<tr><td colspan="8" style="text-align:center; padding:20px; color:var(--danger);">${msg}</td></tr>`;
                    return;
                }

                if (data.success) {
                    catalogoTipos = data.catalogos.tipos;
                    
                    const selTipoFiltro = document.getElementById('tipoDocFiltro');
                    const selTipoForm = document.getElementById('docTipo');
                    const selUnidad = document.getElementById('docUnidad');

                    // Llenar selects si están vacíos
                    if (selTipoFiltro.options.length <= 1) {
                        catalogoTipos.forEach(t => {
                            selTipoFiltro.add(new Option(t.nombre, t.id));
                            selTipoForm.add(new Option(t.nombre, t.id));
                        });
                    }
                    if (selUnidad.options.length <= 1) {
                        data.catalogos.unidades.forEach(u => {
                            selUnidad.add(new Option(`${u.numero_unidad} - ${u.tipo_unidad}`, u.id));
                        });
                    }

                    document.getElementById('kpiVigentes').textContent = data.kpis.vigentes;
                    document.getElementById('kpiPorVencer').textContent = data.kpis.por_vencer;
                    document.getElementById('kpiVencidos').textContent = data.kpis.vencidos;

                    const tbody = document.getElementById('docsTableBody');
                    if (!data.documentos.length) {
                        tbody.innerHTML = '<tr><td colspan="8" style="text-align:center; padding:20px; color:var(--text-tertiary);">No se encontraron documentos</td></tr>';
                        return;
                    }

                    tbody.innerHTML = data.documentos.map(d => {
                        let estadoHtml = '';
                        if (d.activo == 0) {
                            estadoHtml = '<span class="badge badge-secondary">Histórico</span>';
                        } else if (d.dias_restantes !== null && d.dias_restantes < 0) {
                            estadoHtml = '<span class="badge badge-danger">Vencido</span>';
                        } else if (d.dias_restantes !== null && d.dias_restantes <= d.alertar_dias) {
                            estadoHtml = `<span class="badge badge-warning">Vence en ${d.dias_restantes} días</span>`;
                        } else {
                            estadoHtml = '<span class="badge badge-success">Vigente</span>';
                        }

                        const montoHtml = d.monto ? `$${parseFloat(d.monto).toLocaleString('es-MX', {minimumFractionDigits:2})}` : '--';
                        const isPdf = d.archivo_path.toLowerCase().endsWith('.pdf');
                        const fileUrl = `../uploads/documentos/${d.archivo_path}`;

                        return `
                            <tr>
                                <td><strong>${d.numero_unidad}</strong></td>
                                <td>${d.tipo_nombre}</td>
                                <td>${d.numero_referencia || '--'}</td>
                                <td>${montoHtml}</td>
                                <td>${d.fecha_vencimiento || '--'}</td>
                                <td>${estadoHtml}</td>
                                <td>${d.subido_por}</td>
                                <td><button class="btn-secondary" onclick="abrirVisor('${fileUrl}', '${isPdf ? 'pdf' : 'img'}')">👁️ Ver</button></td>
                            </tr>
                        `;
                    }).join('');
                }
            } catch (error) {
                document.getElementById('docsTableBody').innerHTML = '<tr><td colspan="8" style="text-align:center; color:var(--danger);">Error al cargar datos</td></tr>';
            }
        }

        async function guardarDocumento(e) {
            e.preventDefault();
            const btn = document.getElementById('btnGuardarDoc');
            btn.disabled = true;
            btn.textContent = 'Subiendo...';

            const fd = new FormData();
            fd.append('unidad_id', document.getElementById('docUnidad').value);
            fd.append('tipo_documento_id', document.getElementById('docTipo').value);
            fd.append('numero_referencia', document.getElementById('docReferencia').value);
            fd.append('fecha_emision', document.getElementById('docEmision').value);
            fd.append('fecha_vencimiento', document.getElementById('docVencimiento').value);
            fd.append('alertar_dias', document.getElementById('docAlertar').value);
            fd.append('monto', document.getElementById('docMonto').value);
            fd.append('notas', document.getElementById('docNotas').value);
            fd.append('archivo', document.getElementById('docArchivo').files[0]);

            try {
                const res = await fetch('api/guardar_archivo.php', { method: 'POST', body: fd });
                const data = await res.json();
                if (data.success) {
                    alert('Documento guardado con éxito');
                    cerrarModalDoc();
                    cargarDocumentos();
                } else {
                    alert('Error: ' + data.message);
                }
            } catch (error) {
                alert('Error de red al subir el archivo');
            } finally {
                btn.disabled = false;
                btn.textContent = 'Subir y Guardar';
            }
        }
    </script>
</body>
</html>