<?php
// dashboard/importar_gasolinera.php - Importar reporte de gasolinera (CSV)
require_once __DIR__ . '/includes/dashboard_init.php';
$canImport = dashboard_can_manage_imports($dashboard_user_rol);

$dashboard_page_title = 'Importar Excel - Control de Diesel';
$dashboard_page = 'importar_gasolinera';
$dashboard_nav_active = 'importar';
require_once __DIR__ . '/includes/dashboard_head.php';
require_once __DIR__ . '/includes/dashboard_shell_top.php';
require_once __DIR__ . '/includes/dashboard_sidebar.php';
require_once __DIR__ . '/includes/dashboard_main_open.php';
?>
            <header class="page-header">
                <div>
                    <h1>Importar Excel (CSV)</h1>
                    <p class="page-subtitle">Formato manual con encabezados + detección de duplicados + totales por CEDIS</p>
                </div>
                <div class="header-actions">
                    <div class="header-filter">
                        <label for="cedisFilter">CEDIS (opcional)</label>
                        <select id="cedisFilter" class="filter-select">
                            <option value="0">Todos</option>
                            <option value="1">Mochis</option>
                            <option value="2">Guasave</option>
                            <option value="3">Culiacán</option>
                        </select>
                    </div>
                </div>
            </header>

            <section class="tables-section" style="grid-template-columns: 1fr;">
                <div class="table-card">
                    <div class="table-header">
                        <h3>Subir archivo</h3>
                    </div>
                    <div style="padding: 14px;">
                        <?php if (!$canImport): ?>
                            <div style="padding: 12px; border: 1px solid #fecaca; background:#fef2f2; border-radius: 10px; color:#991b1b;">
                                No tienes permisos para importar. Solo admin/supervisor/jefe.
                            </div>
                        <?php else: ?>
                            <div style="font-size: 13px; color: var(--text-secondary); margin-bottom: 10px;">
                                Sube tu Excel exportado a <strong>CSV</strong>.
                                <br>Si el archivo trae estos encabezados, se usará el <strong>modo manual</strong> automáticamente:
                                <div style="margin-top:6px; font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, 'Liberation Mono', 'Courier New', monospace; font-size:12px; color: var(--text-secondary);">
                                    UNIDAD,RUTA,KM,FECHA,COMBUSTIBLE,CARGA,PRECIO,IMPORTE,CEDIS
                                </div>
                            </div>

                            <div style="font-size: 13px; color: var(--text-secondary); margin-bottom: 10px; padding: 12px; border: 1px solid var(--border-color); border-radius: 10px; background: var(--bg-secondary); max-width: 780px; line-height: 1.6;">
                                Si una unidad ya existe físicamente por <strong>No. económico</strong>, <strong>QR</strong> o <strong>placas</strong>,
                                el sistema ahora <strong>reutiliza esa unidad física</strong> y actualiza su <strong>asignación operativa actual</strong>
                                en vez de pedir un alta duplicada.
                            </div>

                            <form id="frmImport" style="display:flex; flex-direction:column; gap: 10px; max-width: 640px;">
                                <input type="file" id="fileCsv" accept=".csv" class="range-input" required>

                                <label style="display:flex; align-items:center; gap: 8px; font-size: 13px; color: var(--text-secondary);">
                                    <input type="checkbox" id="chkExcluirMochis" checked>
                                    Excluir unidades de <strong>Mochis</strong> (importar solo externas)
                                </label>

                                <label style="display:flex; align-items:center; gap: 8px; font-size: 13px; color: var(--text-secondary);">
                                    <input type="checkbox" id="chkPreview" checked>
                                    Vista previa (no guarda nada)
                                </label>

                                <label style="display:flex; align-items:center; gap: 8px; font-size: 13px; color: var(--text-secondary);">
                                    <input type="checkbox" id="chkOverwrite">
                                    Sobreescribir duplicados (si ya existe la carga)
                                </label>

                                <label style="display:flex; align-items:center; gap: 8px; font-size: 13px; color: var(--text-secondary);">
                                    <input type="checkbox" id="chkAutoCreateUnits">
                                    Crear unidades faltantes automáticamente
                                </label>

                                <div style="display:flex; gap: 10px;">
                                    <button class="btn-primary" type="submit">Procesar</button>
                                    <button class="btn-secondary" type="button" onclick="limpiarSalida()">Limpiar</button>
                                </div>
                            </form>

                            <div id="out" style="margin-top: 14px;"></div>
                        <?php endif; ?>
                    </div>
                </div>
            </section>
        </main>
    </div>

    <div id="modalAltaUnidad" class="modal-overlay" style="display:none; z-index: 9999; align-items:center; justify-content:center;">
        <div class="modal-content-form import-modal-content" style="width: min(720px, 100%); background: var(--bg-primary); border: 1px solid var(--border-color); border-radius: 14px; box-shadow: 0 18px 60px rgba(0,0,0,.35); overflow:hidden;">
            <div style="padding: 14px 16px; border-bottom: 1px solid var(--border-color); display:flex; align-items:center; justify-content:space-between; gap: 12px;">
                <div>
                    <div style="font-weight:800;">Alta o reasignación operativa</div>
                    <div id="altaUnidadHint" style="font-size: 13px; color: var(--text-secondary);"></div>
                </div>
                <button type="button" class="btn-secondary" onclick="cerrarAltaUnidad()">Cerrar</button>
            </div>

            <div style="padding: 14px 16px;">
                <form id="frmAltaUnidad" style="display:grid; grid-template-columns: 1fr 1fr; gap: 10px;">
                    <div>
                        <label style="display:block; font-size: 12px; color: var(--text-secondary); margin-bottom: 6px;">No. Econ / Unidad física</label>
                        <input id="auNumero" class="range-input" required>
                    </div>
                    <div>
                        <label style="display:block; font-size: 12px; color: var(--text-secondary); margin-bottom: 6px;">Placas (opcional)</label>
                        <input id="auPlacas" class="range-input">
                    </div>

                    <div>
                        <label style="display:block; font-size: 12px; color: var(--text-secondary); margin-bottom: 6px;">Ruta operativa actual</label>
                        <input id="auRuta" class="range-input" required>
                    </div>
                    <div>
                        <label style="display:block; font-size: 12px; color: var(--text-secondary); margin-bottom: 6px;">Responsable actual</label>
                        <input id="auVendedor" class="range-input" required>
                    </div>

                    <div style="grid-column: 1 / -1; font-size: 12px; color: var(--text-secondary); background: var(--bg-secondary); border: 1px solid var(--border-color); border-radius: 10px; padding: 10px 12px; line-height: 1.5;">
                        Si la unidad física ya existe, no se duplicará: se reutilizará y solo se actualizará su asignación operativa actual.
                    </div>

                    <div>
                        <label style="display:block; font-size: 12px; color: var(--text-secondary); margin-bottom: 6px;">Tipo unidad</label>
                        <select id="auTipoUnidad" class="range-input">
                            <option value="venta" selected>venta</option>
                            <option value="utilitaria">utilitaria</option>
                            <option value="transporte">transporte</option>
                        </select>
                    </div>
                    <div>
                        <label style="display:block; font-size: 12px; color: var(--text-secondary); margin-bottom: 6px;">Tipo combustible</label>
                        <select id="auTipoComb" class="range-input">
                            <option value="Diesel" selected>Diesel</option>
                            <option value="Gasolina">Gasolina</option>
                        </select>
                    </div>

                    <div>
                        <label style="display:block; font-size: 12px; color: var(--text-secondary); margin-bottom: 6px;">CEDIS</label>
                        <select id="auCedis" class="range-input">
                            <option value="1" selected>Mochis</option>
                            <option value="2">Guasave</option>
                            <option value="3">Culiacán</option>
                        </select>
                    </div>

                    <div style="grid-column: 1 / -1; display:flex; align-items:center; justify-content:space-between; gap: 10px; margin-top: 6px;">
                        <div id="altaUnidadMsg" style="font-size: 13px; color: var(--text-secondary);"></div>
                        <div style="display:flex; gap: 10px;">
                            <button type="button" class="btn-secondary" onclick="cerrarAltaUnidad()">Cancelar</button>
                            <button type="submit" class="btn-primary">Guardar y reprocesar</button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="assets/dashboard-cedis-sync.js?v=<?= htmlspecialchars((string) $dashboard_assets_ver) ?>"></script>
    <script src="assets/dashboard.js?v=<?= htmlspecialchars((string) $dashboard_assets_ver) ?>"></script>
    <script>
        let __ultimaRespuesta = null;
        let __altaUnidadPayload = null;

        function limpiarSalida() {
            const out = document.getElementById('out');
            if (out) out.innerHTML = '';
        }

        function esc(s) {
            return String(s ?? '').replaceAll('&','&amp;').replaceAll('<','&lt;').replaceAll('>','&gt;').replaceAll('"','&quot;').replaceAll("'",'&#039;');
        }

        function fmtNum(n, d = 2) {
            const val = Number(n || 0);
            return Number.isFinite(val) ? val.toLocaleString('es-MX', { minimumFractionDigits: d, maximumFractionDigits: d }) : '0.00';
        }

        function renderResult(data) {
            const out = document.getElementById('out');
            if (!out) return;

            __ultimaRespuesta = data;

            if (!data || !data.success) {
                out.innerHTML = `<div style="padding: 12px; border: 1px solid #fecaca; background:#fef2f2; border-radius: 10px; color:#991b1b;">${esc(data?.message || 'Error')}</div>`;
                if (data?.hint) {
                    out.innerHTML += `<div style="margin-top: 8px; color: var(--text-secondary); font-size: 13px;">${esc(data.hint)}</div>`;
                }
                if (Array.isArray(data?.no_identificadas) && data.no_identificadas.length) {
                    const det = Array.isArray(data?.no_identificadas_detalle) ? data.no_identificadas_detalle : [];
                    out.innerHTML += renderNoIdentificadas(det.length ? det : data.no_identificadas.map(x => ({ key: x })));
                }
                return;
            }

            const ni = Array.isArray(data.no_identificadas) ? data.no_identificadas : [];
            const niDet = Array.isArray(data.no_identificadas_detalle) ? data.no_identificadas_detalle : [];
            const tot = data?.resumen_totales || {};
            const tBruto = tot?.archivo_bruto_combustible || {};
            const tArchivo = tot?.archivo || {};
            const tAsociadas = tot?.asociadas || {};
            const tImportar = tot?.a_importar || {};
            const diag = data?.parseo_diagnostico || {};
            const desc = diag?.descartes || {};
            const dSinFecha = desc?.sin_fecha || {};
            const dSinLts = desc?.sin_litros || {};
            const dSinPrecio = desc?.sin_precio || {};
            const dSinKms = desc?.sin_kms || {};
            const modo = String(data.modo || '');
            const showLegacyMatch = modo !== 'excel_manual';
            out.innerHTML = `
                <div style="padding: 12px; border: 1px solid #bbf7d0; background:#f0fdf4; border-radius: 10px; color:#065f46;">
                    <div style="font-weight: 700; margin-bottom: 6px;">${esc(data.nota || 'Listo')}</div>
                    <div style="font-size: 13px;">Encontradas: <strong>${esc(data.total_encontradas)}</strong> · Asociadas: <strong>${esc(data.total_asociadas)}</strong> · Insertadas: <strong>${esc(data.insertadas)}</strong> · Actualizadas: <strong>${esc(data.actualizadas ?? 0)}</strong> · Duplicadas: <strong>${esc(data.duplicadas)}</strong>${(typeof data.duplicadas_litros === 'number' && data.duplicadas_litros > 0) ? ` (${fmtNum(data.duplicadas_litros, 2)} L)` : ''}</div>
                    ${showLegacyMatch ? `<div style="font-size: 13px; margin-top: 4px;">Comparadas (match): <strong>${esc(data.comparadas ?? 0)}</strong> · Ambiguas: <strong>${esc(data.ambiguas ?? 0)}</strong> · Ventana: <strong>${esc(data.match_window_minutes ?? '')}</strong> min · KM tol: <strong>${esc(data.km_tol ?? '')}</strong></div>` : ''}
                    ${ni.length ? `<div style="font-size: 13px; margin-top: 6px;">No identificadas: <strong>${ni.length}</strong></div>` : ''}
                </div>
                <div style="display:grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 10px; margin-top: 12px;">
                    <div style="padding: 10px; border: 1px solid var(--border-color); border-radius: 10px; background: var(--bg-secondary);">
                        <div style="font-size: 12px; color: var(--text-secondary);">Archivo bruto combustible</div>
                        <div style="font-size: 14px; font-weight: 700;">${fmtNum(tBruto.litros, 2)} L</div>
                        <div style="font-size: 12px; color: var(--text-secondary);">${fmtNum(tBruto.importe, 2)} MXN</div>
                    </div>
                    <div style="padding: 10px; border: 1px solid var(--border-color); border-radius: 10px; background: var(--bg-secondary);">
                        <div style="font-size: 12px; color: var(--text-secondary);">Archivo válido</div>
                        <div style="font-size: 14px; font-weight: 700;">${fmtNum(tArchivo.litros, 2)} L</div>
                        <div style="font-size: 12px; color: var(--text-secondary);">${fmtNum(tArchivo.importe, 2)} MXN</div>
                    </div>
                    <div style="padding: 10px; border: 1px solid var(--border-color); border-radius: 10px; background: var(--bg-secondary);">
                        <div style="font-size: 12px; color: var(--text-secondary);">Asociadas a unidad</div>
                        <div style="font-size: 14px; font-weight: 700;">${fmtNum(tAsociadas.litros, 2)} L</div>
                        <div style="font-size: 12px; color: var(--text-secondary);">${fmtNum(tAsociadas.importe, 2)} MXN</div>
                    </div>
                    <div style="padding: 10px; border: 1px solid #a7f3d0; border-radius: 10px; background: #ecfdf5;">
                        <div style="font-size: 12px; color: #065f46;">Se importará</div>
                        <div style="font-size: 14px; font-weight: 700; color: #065f46;">${fmtNum(tImportar.litros, 2)} L</div>
                        <div style="font-size: 12px; color: #065f46;">${fmtNum(tImportar.importe, 2)} MXN</div>
                    </div>
                </div>
                <div style="margin-top: 10px; padding: 10px; border: 1px dashed var(--border-color); border-radius: 10px; background: var(--bg-secondary);">
                    <div style="font-size: 12px; color: var(--text-secondary); margin-bottom: 6px;">Diagnóstico de parseo</div>
                    <div style="font-size: 12px; color: var(--text-secondary);">
                        Filas combustible detectadas: <strong>${esc(diag?.filas_combustible_detectadas ?? 0)}</strong> ·
                        Filas válidas: <strong>${esc(diag?.filas_validas ?? 0)}</strong>
                    </div>
                    <div style="font-size: 12px; color: var(--text-secondary); margin-top: 4px;">
                        Descartadas sin fecha: <strong>${esc(dSinFecha.filas ?? 0)}</strong> · sin litros: <strong>${esc(dSinLts.filas ?? 0)}</strong> · sin precio: <strong>${esc(dSinPrecio.filas ?? 0)}</strong> · sin kms: <strong>${esc(dSinKms.filas ?? 0)}</strong>
                    </div>
                </div>
            `;

            // Totales por CEDIS (modo manual)
            const porCedis = tot?.por_cedis || null;
            if (porCedis && (porCedis.archivo || porCedis.a_guardar)) {
                const labelCedis = (c) => c === '1' ? 'Mochis' : (c === '2' ? 'Guasave' : (c === '3' ? 'Culiacán' : `CEDIS ${c}`));
                const rows = ['1','2','3'].map(c => {
                    const a = porCedis.archivo?.[c] || { litros: 0, importe: 0, cargas: 0 };
                    const g = porCedis.a_guardar?.[c] || { litros: 0, importe: 0, cargas: 0 };
                    return `
                        <tr>
                            <td><strong>${esc(labelCedis(c))}</strong></td>
                            <td style="text-align:right;">${esc(a.cargas ?? 0)}</td>
                            <td style="text-align:right;">${fmtNum(a.litros, 2)}</td>
                            <td style="text-align:right;">${fmtNum(a.importe, 2)}</td>
                            <td style="text-align:right;">${esc(g.cargas ?? 0)}</td>
                            <td style="text-align:right;">${fmtNum(g.litros, 2)}</td>
                            <td style="text-align:right;">${fmtNum(g.importe, 2)}</td>
                        </tr>
                    `;
                }).join('');

                const dupByCedis = porCedis.duplicadas || null;
                const dupLine = ['1','2','3']
                    .map(c => {
                        const d = dupByCedis?.[c] || { litros: 0, importe: 0, cargas: 0 };
                        return (Number(d.litros) > 0) ? `${labelCedis(c)}: ${fmtNum(d.litros, 2)} L` : null;
                    })
                    .filter(Boolean)
                    .join(' · ');

                out.innerHTML += `
                    <div class="table-card" style="margin-top: 12px;">
                        <div class="table-header"><h3>Totales por CEDIS</h3></div>
                        <div style="overflow:auto;">
                            <table class="data-table">
                                <thead>
                                    <tr>
                                        <th>CEDIS</th>
                                        <th style="text-align:right;">Cargas archivo</th>
                                        <th style="text-align:right;">Litros archivo</th>
                                        <th style="text-align:right;">Importe archivo</th>
                                        <th style="text-align:right;">Cargas a guardar</th>
                                        <th style="text-align:right;">Litros a guardar</th>
                                        <th style="text-align:right;">Importe a guardar</th>
                                    </tr>
                                </thead>
                                <tbody>${rows}</tbody>
                            </table>
                        </div>
                        ${dupLine ? `<div style="padding: 10px 12px; font-size: 13px; color: #92400e;">Duplicadas (no se guardarían): <strong>${esc(dupLine)}</strong></div>` : ''}
                    </div>
                `;
            }

            if (ni.length) {
                out.innerHTML += renderNoIdentificadas(niDet.length ? niDet : ni.map(x => ({ key: x })));
            }

            if (data.dry_run && Array.isArray(data.preview) && data.preview.length) {
                if (Array.isArray(data.preview_por_dia) && data.preview_por_dia.length) {
                    const rowsDia = data.preview_por_dia.map(d => `
                        <tr>
                            <td><strong>${esc(d.fecha)}</strong></td>
                            <td style="text-align:right;">${esc(d.cargas)}</td>
                            <td style="text-align:right;">${esc(d.unidades)}</td>
                            <td style="text-align:right;">${fmtNum(d.litros, 2)}</td>
                            <td style="text-align:right;">${fmtNum(d.importe, 2)}</td>
                        </tr>
                    `).join('');

                    out.innerHTML += `
                        <div class="table-card" style="margin-top: 12px;">
                            <div class="table-header"><h3>Preview por día</h3></div>
                            <div style="padding: 12px; color: var(--text-secondary); font-size: 13px;">
                                Resumen de lo que se importaría por fecha (útil cuando el archivo trae varios días).
                            </div>
                            <div style="overflow:auto;">
                                <table class="data-table">
                                    <thead>
                                        <tr>
                                            <th>Fecha</th>
                                            <th style="text-align:right;">Cargas</th>
                                            <th style="text-align:right;">Unidades</th>
                                            <th style="text-align:right;">Litros</th>
                                            <th style="text-align:right;">Importe</th>
                                        </tr>
                                    </thead>
                                    <tbody>${rowsDia}</tbody>
                                </table>
                            </div>
                        </div>
                    `;
                }

                const rows = data.preview.map(r => {
                    const s = r.src || {};
                    return `
                        <tr>
                            <td>${esc(r.numero_unidad_real)}</td>
                            <td>${esc(r.ruta_actual || '—')}</td>
                            <td>${esc(s.fecha)}</td>
                            <td style="text-align:right;">${esc(s.kms)}</td>
                            <td style="text-align:right;">${esc(s.litros)}</td>
                            <td style="text-align:right;">${esc(s.precio)}</td>
                            <td style="text-align:right;">${esc(s.importe)}</td>
                            <td>${esc(s.producto)}</td>
                            <td>${esc(r.tipo_combustible)}</td>
                            <td>${esc(s.estacion)}</td>
                            <td style="text-align:right;">
                                <button class="btn-secondary" type="button" onclick='abrirAltaUnidad(${JSON.stringify({
                                    key: `preview_${String(r.numero_unidad_real || '').replace(/[^a-zA-Z0-9_-]/g, '')}`,
                                    usuario_reporte: r.numero_unidad_real,
                                    no_econ: r.numero_unidad_real,
                                    ruta_actual: r.ruta_actual || '',
                                    vendedor_actual: r.vendedor_actual || '',
                                    cedis: r.cedis || 0
                                }).replaceAll("'", "\\'")})'>Reasignar</button>
                            </td>
                        </tr>
                    `;
                }).join('');

                out.innerHTML += `
                    <div class="table-card" style="margin-top: 12px;">
                        <div class="table-header"><h3>Vista previa (primeras ${data.preview.length})</h3></div>
                        <div style="overflow:auto;">
                            <table class="data-table">
                                <thead>
                                    <tr>
                                        <th>Unidad</th>
                                        <th>Ruta actual</th>
                                        <th>Fecha</th>
                                        <th style="text-align:right;">Kms</th>
                                        <th style="text-align:right;">Lts</th>
                                        <th style="text-align:right;">Precio</th>
                                        <th style="text-align:right;">Importe</th>
                                        <th>Producto</th>
                                        <th>Combustible</th>
                                        <th>Estación</th>
                                        <th style="text-align:right;">Acción</th>
                                    </tr>
                                </thead>
                                <tbody>${rows}</tbody>
                            </table>
                        </div>
                        <div style="padding: 12px; display:flex; gap: 10px; justify-content:flex-end;">
                            <button class="btn-primary" type="button" onclick="importarAhora()">Importar ahora</button>
                        </div>
                    </div>
                `;
            }

            // Comparativa
            if (Array.isArray(data.comparativa) && data.comparativa.length) {
                const rows = data.comparativa.slice(0, 50).map(it => {
                    const s = it.src || {};
                    const m = it.match || {};
                    const d = it.diff || {};
                    return `
                        <tr>
                            <td>${esc(it.unidad)}</td>
                            <td>${esc(s.fecha)}</td>
                            <td>${esc(m.fecha)}</td>
                            <td style="text-align:right;">${esc(s.litros)}</td>
                            <td style="text-align:right;">${esc(m.litros)}</td>
                            <td style="text-align:right;">${esc(s.importe)}</td>
                            <td style="text-align:right;">${esc(m.importe)}</td>
                            <td style="text-align:right;">${esc(s.kms)}</td>
                            <td style="text-align:right;">${esc(m.kms)}</td>
                            <td style="text-align:right;">${esc(d.minutos ?? '')}</td>
                            <td style="text-align:right;">${esc(m.id)}</td>
                        </tr>
                    `;
                }).join('');

                out.innerHTML += `
                    <div class="table-card" style="margin-top: 12px;">
                        <div class="table-header"><h3>Comparativa (coincidencias encontradas)</h3></div>
                        <div style="padding: 12px; color: var(--text-secondary); font-size: 13px;">
                            Estas filas del reporte ya tienen un registro en el sistema dentro de la ventana configurada; por seguridad no se insertaron como nuevas.
                        </div>
                        <div style="overflow:auto;">
                            <table class="data-table">
                                <thead>
                                    <tr>
                                        <th>Unidad</th>
                                        <th>Fecha reporte</th>
                                        <th>Fecha sistema</th>
                                        <th style="text-align:right;">Lts rep</th>
                                        <th style="text-align:right;">Lts sis</th>
                                        <th style="text-align:right;">$ rep</th>
                                        <th style="text-align:right;">$ sis</th>
                                        <th style="text-align:right;">Km rep</th>
                                        <th style="text-align:right;">Km sis</th>
                                        <th style="text-align:right;">Δmin</th>
                                        <th style="text-align:right;">ID sis</th>
                                    </tr>
                                </thead>
                                <tbody>${rows}</tbody>
                            </table>
                        </div>
                    </div>
                `;
            }

            if (Array.isArray(data.ambiguas_detalle) && data.ambiguas_detalle.length) {
                out.innerHTML += `
                    <div style="margin-top: 12px; padding: 12px; border: 1px solid #fed7aa; background:#fffbeb; border-radius: 10px; color:#92400e;">
                        Hay coincidencias <strong>ambiguas</strong> (más de 1 posible match). Recomendación: reduce la ventana (min) o baja la tolerancia de KM para afinar.
                    </div>
                `;
            }
        }

        async function procesarImport(dryRun) {
            const file = document.getElementById('fileCsv')?.files?.[0];
            if (!file) return;

            const fd = new FormData();
            fd.append('archivo', file);
            fd.append('excluir_mochis', document.getElementById('chkExcluirMochis')?.checked ? '1' : '0');
            fd.append('cedis', String(parseInt(document.getElementById('cedisFilter')?.value || '0', 10) || 0));
            fd.append('dry_run', dryRun ? '1' : '0');
            fd.append('overwrite_duplicates', document.getElementById('chkOverwrite')?.checked ? '1' : '0');
            fd.append('auto_create_units', document.getElementById('chkAutoCreateUnits')?.checked ? '1' : '0');

            const out = document.getElementById('out');
            if (out) out.innerHTML = '<div style="padding: 12px; color: var(--text-secondary);">Procesando…</div>';

            const res = await fetch('api/importar_reporte_gasolinera.php', { method: 'POST', credentials: 'same-origin', body: fd });
            const raw = await res.text();
            let data;
            try { data = JSON.parse(raw); } catch (e) { data = { success:false, message:'Respuesta no JSON', debug: raw }; }
            renderResult(data);
        }

        function renderNoIdentificadas(items) {
            const arr = Array.isArray(items) ? items : [];
            if (!arr.length) return '';

            const formatCoincidencias = (it) => {
                const arrCoin = Array.isArray(it?.coincidencias) ? it.coincidencias : [];
                if (!arrCoin.length) return '—';
                return arrCoin.slice(0, 3).map(c => {
                    const cedisTxt = c.cedis === 1 ? 'Mochis' : (c.cedis === 2 ? 'Guasave' : (c.cedis === 3 ? 'Culiacán' : `CEDIS ${c.cedis}`));
                    return `${esc(c.numero_unidad)} · Ruta ${esc(c.ruta_actual || '—')} · ${esc(cedisTxt)}`;
                }).join('<br>');
            };

            const rows = arr.map((it) => {
                const key = it?.key ?? it?.ident ?? '';
                const usuario = it?.usuario_reporte ?? '';
                const noEcon = it?.no_econ ?? '';
                const placas = it?.placas ?? '';
                const veh = it?.vehiculo ?? '';
                const linea = it?.linea ?? '';
                return `
                    <tr>
                        <td>${esc(key)}</td>
                        <td>${esc(usuario)}</td>
                        <td>${esc(noEcon)}</td>
                        <td>${esc(placas)}</td>
                        <td>${esc(veh)}</td>
                        <td>${formatCoincidencias(it)}</td>
                        <td style="text-align:right;">${esc(linea)}</td>
                        <td style="text-align:right;">
                            <button class="btn-primary" type="button" onclick='abrirAltaUnidad(${JSON.stringify(it).replaceAll("'", "\\'")})'>Alta / reasignación</button>
                        </td>
                    </tr>
                `;
            }).join('');

            return `
                <div class="table-card" style="margin-top: 12px;">
                    <div class="table-header" style="display:flex; align-items:center; justify-content:space-between; gap: 10px;">
                        <h3>Unidades no identificadas</h3>
                        <button class="btn-secondary" type="button" onclick="reprocesarUltimo()">Reprocesar</button>
                    </div>
                    <div style="padding: 12px; color: var(--text-secondary); font-size: 13px;">
                        Si una unidad no existe en el sistema, puedes darla de alta aquí. Si ya existe físicamente, también puedes reutilizarla actualizando su asignación operativa actual y luego reprocesar el CSV.
                    </div>
                    <div style="overflow:auto;">
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th>Key</th>
                                    <th>Usuario (Unidad)</th>
                                    <th>No. Econ</th>
                                    <th>Placas</th>
                                    <th>Vehículo</th>
                                    <th>Coincidencias</th>
                                    <th style="text-align:right;">Línea</th>
                                    <th style="text-align:right;">Acción</th>
                                </tr>
                            </thead>
                            <tbody>${rows}</tbody>
                        </table>
                    </div>
                </div>
            `;
        }

        function abrirAltaUnidad(item) {
            __altaUnidadPayload = item || null;
            const modal = document.getElementById('modalAltaUnidad');
            const hint = document.getElementById('altaUnidadHint');
            const msg = document.getElementById('altaUnidadMsg');

            const sugerido = (item?.usuario_reporte || item?.no_econ || item?.vehiculo || item?.ident || item?.key || '').toString();
            document.getElementById('auNumero').value = sugerido;
            document.getElementById('auPlacas').value = (item?.placas || '').toString();

            document.getElementById('auRuta').value = (item?.ruta_actual || localStorage.getItem('import_gasolinera_ruta') || '').toString();
            document.getElementById('auVendedor').value = (item?.vendedor_actual || localStorage.getItem('import_gasolinera_vendedor') || '').toString();
            document.getElementById('auTipoUnidad').value = 'venta';

            // Default CEDIS: usa el filtro de la página si está seleccionado, si no fallback a localStorage, si no 1
            const pageCedis = document.getElementById('cedisFilter')?.value;
            const storedCedis = localStorage.getItem('diesel_cedis_filter');
            const cedisDefault = String(item?.cedis || pageCedis || storedCedis || '1');
            const auCedis = document.getElementById('auCedis');
            if (auCedis) {
                auCedis.value = (cedisDefault === '2' || cedisDefault === '3' || cedisDefault === '1') ? cedisDefault : '1';
            }

            hint.textContent = item?.key ? `Identificador: ${item.key}` : '';
            msg.textContent = '';

            modal.style.display = 'flex';
            document.body.classList.add('modal-open');
        }

        function cerrarAltaUnidad() {
            const modal = document.getElementById('modalAltaUnidad');
            if (modal) modal.style.display = 'none';
            document.body.classList.remove('modal-open');
            __altaUnidadPayload = null;
        }

        async function crearUnidadDesdeModal() {
            const numero_unidad = document.getElementById('auNumero').value.trim();
            const placas = document.getElementById('auPlacas').value.trim();
            const ruta = document.getElementById('auRuta').value.trim();
            const vendedor = document.getElementById('auVendedor').value.trim();
            const tipo_unidad = document.getElementById('auTipoUnidad').value;
            const tipo_combustible = document.getElementById('auTipoComb').value;
            const cedisRaw = document.getElementById('auCedis')?.value;
            const cedis = parseInt(String(cedisRaw ?? '1'), 10);

            const msg = document.getElementById('altaUnidadMsg');
            msg.textContent = 'Guardando…';

            localStorage.setItem('import_gasolinera_ruta', ruta);
            localStorage.setItem('import_gasolinera_vendedor', vendedor);

            // Generar QR automáticamente (backend también lo soporta si va vacío)
            const qr_code = `AUTO-${numero_unidad}-${Date.now().toString(36)}`;

            const payload = {
                qr_code,
                numero_unidad,
                ruta,
                vendedor,
                placas: placas || null,
                tipo_unidad,
                tipo_combustible,
                cedis: (cedis === 1 || cedis === 2 || cedis === 3) ? cedis : 1,
                activo: 1
            };

            const res = await fetch('api/guardar_unidad.php', {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify(payload)
            });
            const raw = await res.text();
            let data;
            try { data = JSON.parse(raw); } catch (e) { data = { success:false, message:'Respuesta no JSON', debug: raw }; }

            if (!data?.success) {
                msg.textContent = data?.message || 'No se pudo guardar la unidad';
                return;
            }

            msg.textContent = data?.reused_existing
                ? 'Unidad física existente reutilizada. Reprocesando…'
                : 'Unidad física creada. Reprocesando…';
            cerrarAltaUnidad();
            await reprocesarUltimo();
        }

        async function reprocesarUltimo() {
            const preview = document.getElementById('chkPreview')?.checked;
            await procesarImport(!!preview);
        }

        async function importarAhora() {
            if (!confirm('¿Deseas importar y guardar estas cargas?')) return;
            document.getElementById('chkPreview').checked = false;
            await procesarImport(false);
        }

        document.getElementById('frmImport')?.addEventListener('submit', async (e) => {
            e.preventDefault();
            const preview = document.getElementById('chkPreview')?.checked;
            await procesarImport(!!preview);
        });

        document.getElementById('frmAltaUnidad')?.addEventListener('submit', async (e) => {
            e.preventDefault();
            await crearUnidadDesdeModal();
        });
    </script>
</body>
</html>
