<?php
// dashboard/importar_gasolinera.php - Importar reporte de gasolinera (CSV)
session_start();

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Cache-Control: post-check=0, pre-check=0', false);
header('Pragma: no-cache');
header('Expires: 0');

if (!isset($_SESSION['usuario_id'])) {
    header('Location: ../login.php');
    exit;
}

$usuario_nombre = $_SESSION['nombre_completo'] ?? $_SESSION['username'] ?? 'Usuario';
$usuario_rol = $_SESSION['rol'] ?? 'usuario';

$rolNorm = strtolower(trim((string)$usuario_rol));
if ($rolNorm === 'administrador' || $rolNorm === 'administrator') $rolNorm = 'admin';
$canImport = in_array($rolNorm, ['admin', 'supervisor'], true);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#111827">
    <title>Importar Gasolinera - Control de Diesel</title>
    <link rel="icon" href="../logo.png" type="image/png">
    <link rel="apple-touch-icon" href="../logo.png">
    <link rel="stylesheet" href="assets/dashboard-modern.css?v=2026-02-10-import1">
</head>
<body data-page="importar_gasolinera" data-rol="<?= htmlspecialchars($usuario_rol) ?>">
    <div class="dashboard-layout">
        <aside class="sidebar">
            <div class="logo-section">
                <img src="../logo.png" alt="Logo" class="logo-img">
                <h2>Control de Diesel</h2>
            </div>
            <nav class="nav-menu">
                <a href="index.php" class="nav-item"><span class="icon">📊</span><span>Dashboard</span></a>
                <a href="estado_diario.php" class="nav-item"><span class="icon">🗓️</span><span>Estado de ruta x Día</span></a>
                <a href="evidencias.php" class="nav-item"><span class="icon">📸</span><span>Evidencias</span></a>
                <a href="importar_gasolinera.php" class="nav-item active"><span class="icon">📥</span><span>Importar Gasolinera</span></a>
                <a href="unidades.php" class="nav-item"><span class="icon">🚛</span><span>Unidades</span></a>
                <a href="presupuestos.php" class="nav-item"><span class="icon">🧾</span><span>Presupuestos</span></a>
                <a href="faltantes.php" class="nav-item"><span class="icon">🧯</span><span>Faltantes</span></a>
                <a href="correcciones_km.php" class="nav-item"><span class="icon">🛠️</span><span>Correcciones</span></a>
                <a href="../index.php" class="nav-item"><span class="icon">📱</span><span>App Móvil</span></a>
            </nav>
            <div class="user-section">
                <div class="user-info">
                    <span class="user-icon">👤</span>
                    <div>
                        <div class="user-name"><?= htmlspecialchars($usuario_nombre) ?></div>
                        <div class="user-role"><?= htmlspecialchars($usuario_rol) ?></div>
                    </div>
                </div>
                <a href="../logout.php" class="logout-btn">Cerrar Sesión</a>
            </div>
        </aside>

        <main class="main-content">
            <button class="menu-toggle" onclick="toggleSidebar()">☰</button>
            <header class="page-header">
                <div>
                    <h1>Importar reporte de gasolinera</h1>
                    <p class="page-subtitle">Carga automática desde el reporte (CSV exportado desde Excel)</p>
                </div>
                <div class="header-actions">
                    <div class="header-filter">
                        <label for="cedisFilter">CEDIS</label>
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
                                No tienes permisos para importar. Solo admin/supervisor.
                            </div>
                        <?php else: ?>
                            <div style="font-size: 13px; color: var(--text-secondary); margin-bottom: 10px;">
                                Este importador está pensado para el reporte como el de tu foto: detecta <strong>Vehiculo</strong>, <strong>Fecha/Hora</strong>, <strong>Kms</strong>, <strong>Producto</strong>, <strong>Precio</strong>, <strong>Lts</strong> e <strong>Importe</strong>.
                                <br>Por ahora soporta <strong>CSV</strong>. (En Excel: Guardar como → CSV)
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

                                <div style="display:grid; grid-template-columns: 1fr 1fr; gap: 10px;">
                                    <div>
                                        <label style="display:block; font-size: 12px; color: var(--text-secondary); margin-bottom: 6px;">
                                            Ventana de match (min)
                                        </label>
                                        <input type="number" id="matchWindow" class="range-input" min="10" step="10" value="720">
                                        <div style="font-size: 11px; color: var(--text-tertiary); margin-top: 4px;">Ej: 720 = 12 horas</div>
                                    </div>
                                    <div>
                                        <label style="display:block; font-size: 12px; color: var(--text-secondary); margin-bottom: 6px;">
                                            Tolerancia KM (±)
                                        </label>
                                        <input type="number" id="kmTol" class="range-input" min="0" step="1" value="5">
                                        <div style="font-size: 11px; color: var(--text-tertiary); margin-top: 4px;">Ej: 5 = ±5 km</div>
                                    </div>
                                </div>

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

    <div id="modalAltaUnidad" style="display:none; position:fixed; inset:0; background: rgba(0,0,0,.55); z-index: 9999; align-items:center; justify-content:center; padding: 18px;">
        <div style="width: min(720px, 100%); background: var(--bg-primary); border: 1px solid var(--border-color); border-radius: 14px; box-shadow: 0 18px 60px rgba(0,0,0,.35); overflow:hidden;">
            <div style="padding: 14px 16px; border-bottom: 1px solid var(--border-color); display:flex; align-items:center; justify-content:space-between; gap: 12px;">
                <div>
                    <div style="font-weight:800;">Dar de alta unidad</div>
                    <div id="altaUnidadHint" style="font-size: 13px; color: var(--text-secondary);"></div>
                </div>
                <button type="button" class="btn-secondary" onclick="cerrarAltaUnidad()">Cerrar</button>
            </div>

            <div style="padding: 14px 16px;">
                <form id="frmAltaUnidad" style="display:grid; grid-template-columns: 1fr 1fr; gap: 10px;">
                    <div>
                        <label style="display:block; font-size: 12px; color: var(--text-secondary); margin-bottom: 6px;">No. Econ / Unidad</label>
                        <input id="auNumero" class="range-input" required>
                    </div>
                    <div>
                        <label style="display:block; font-size: 12px; color: var(--text-secondary); margin-bottom: 6px;">Placas (opcional)</label>
                        <input id="auPlacas" class="range-input">
                    </div>

                    <div>
                        <label style="display:block; font-size: 12px; color: var(--text-secondary); margin-bottom: 6px;">Ruta</label>
                        <input id="auRuta" class="range-input" required>
                    </div>
                    <div>
                        <label style="display:block; font-size: 12px; color: var(--text-secondary); margin-bottom: 6px;">Vendedor</label>
                        <input id="auVendedor" class="range-input" required>
                    </div>

                    <div>
                        <label style="display:block; font-size: 12px; color: var(--text-secondary); margin-bottom: 6px;">Tipo unidad</label>
                        <select id="auTipoUnidad" class="range-input">
                            <option value="utilitaria" selected>utilitaria</option>
                            <option value="venta">venta</option>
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
                            <button type="submit" class="btn-primary">Crear unidad</button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="assets/dashboard.js?v=2026-01-30-dia-anterior"></script>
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
            out.innerHTML = `
                <div style="padding: 12px; border: 1px solid #bbf7d0; background:#f0fdf4; border-radius: 10px; color:#065f46;">
                    <div style="font-weight: 700; margin-bottom: 6px;">${esc(data.nota || 'Listo')}</div>
                    <div style="font-size: 13px;">Encontradas: <strong>${esc(data.total_encontradas)}</strong> · Asociadas: <strong>${esc(data.total_asociadas)}</strong> · Insertadas: <strong>${esc(data.insertadas)}</strong> · Duplicadas: <strong>${esc(data.duplicadas)}</strong></div>
                    <div style="font-size: 13px; margin-top: 4px;">Comparadas (match): <strong>${esc(data.comparadas ?? 0)}</strong> · Ambiguas: <strong>${esc(data.ambiguas ?? 0)}</strong> · Ventana: <strong>${esc(data.match_window_minutes ?? '')}</strong> min · KM tol: <strong>${esc(data.km_tol ?? '')}</strong></div>
                    ${ni.length ? `<div style="font-size: 13px; margin-top: 6px;">No identificadas: <strong>${ni.length}</strong></div>` : ''}
                </div>
            `;

            if (ni.length) {
                out.innerHTML += renderNoIdentificadas(niDet.length ? niDet : ni.map(x => ({ key: x })));
            }

            if (data.dry_run && Array.isArray(data.preview) && data.preview.length) {
                const rows = data.preview.map(r => {
                    const s = r.src || {};
                    return `
                        <tr>
                            <td>${esc(r.numero_unidad_real)}</td>
                            <td>${esc(s.fecha)}</td>
                            <td style="text-align:right;">${esc(s.kms)}</td>
                            <td style="text-align:right;">${esc(s.litros)}</td>
                            <td style="text-align:right;">${esc(s.precio)}</td>
                            <td style="text-align:right;">${esc(s.importe)}</td>
                            <td>${esc(s.producto)}</td>
                            <td>${esc(r.tipo_combustible)}</td>
                            <td>${esc(s.estacion)}</td>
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
                                        <th>Fecha</th>
                                        <th style="text-align:right;">Kms</th>
                                        <th style="text-align:right;">Lts</th>
                                        <th style="text-align:right;">Precio</th>
                                        <th style="text-align:right;">Importe</th>
                                        <th>Producto</th>
                                        <th>Combustible</th>
                                        <th>Estación</th>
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
            fd.append('dry_run', dryRun ? '1' : '0');
            fd.append('match_window_minutes', String(parseInt(document.getElementById('matchWindow')?.value || '720', 10) || 720));
            fd.append('km_tol', String(parseInt(document.getElementById('kmTol')?.value || '5', 10) || 5));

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
                        <td style="text-align:right;">${esc(linea)}</td>
                        <td style="text-align:right;">
                            <button class="btn-primary" type="button" onclick='abrirAltaUnidad(${JSON.stringify(it).replaceAll("'", "\\'")})'>Dar de alta ahora</button>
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
                        Si una unidad no existe en el sistema, puedes darla de alta aquí y luego reprocesar el CSV.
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

            document.getElementById('auRuta').value = localStorage.getItem('import_gasolinera_ruta') || '';
            document.getElementById('auVendedor').value = localStorage.getItem('import_gasolinera_vendedor') || '';

            // Default CEDIS: usa el filtro de la página si está seleccionado, si no fallback a localStorage, si no 1
            const pageCedis = document.getElementById('cedisFilter')?.value;
            const storedCedis = localStorage.getItem('diesel_cedis_filter');
            const cedisDefault = String(pageCedis || storedCedis || '1');
            const auCedis = document.getElementById('auCedis');
            if (auCedis) {
                auCedis.value = (cedisDefault === '2' || cedisDefault === '3' || cedisDefault === '1') ? cedisDefault : '1';
            }

            hint.textContent = item?.key ? `Identificador: ${item.key}` : '';
            msg.textContent = '';

            modal.style.display = 'flex';
        }

        function cerrarAltaUnidad() {
            const modal = document.getElementById('modalAltaUnidad');
            if (modal) modal.style.display = 'none';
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
            msg.textContent = 'Creando…';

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
                msg.textContent = data?.message || 'No se pudo crear la unidad';
                return;
            }

            msg.textContent = 'Unidad creada. Reprocesando…';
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
