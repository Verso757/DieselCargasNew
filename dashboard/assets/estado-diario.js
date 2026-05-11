const estadoDiario = (() => {
    const state = {
        data: null,
        routeMap: new Map(),
        unitMap: new Map(),
        selectedRoutes: new Set(),
        selectedUnits: new Set(),
    };

    const els = {};
    const weekdays = ['Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb', 'Dom'];
    const monthNames = ['Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio', 'Julio', 'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre'];
    const quickMonthCount = 12;

    function $(id) {
        return document.getElementById(id);
    }

    function initRefs() {
        ['edMesRapido', 'edDesde', 'edHasta', 'edTipoOperacion', 'edCedis', 'edVista', 'edCompararPor', 'edSeveridad',
         'edRutasBtn', 'edRutasPanel', 'edRutasOptions', 'edRutasHelp', 'edUnidadesBtn', 'edUnidadesPanel', 'edUnidadesOptions', 'edUnidadesHelp',
            'edResetBtn', 'edAdvancedToggle', 'edAdvancedFilters', 'edAdvancedSummary', 'estadoCalendario', 'estadoDetalleModal', 'estadoDetalleTitulo', 'estadoDetalleSubtitulo', 'estadoDetalleBody',
         'estadoDetalleClose', 'estadoDetalleCerrarBtn', 'edKpiPresupuesto', 'edKpiPresupuestoMeta', 'edKpiReal', 'edKpiRealMeta',
                'edKpiPrecioLitro', 'edKpiPrecioLitroMeta', 'edKpiDelta', 'edKpiDiasExceso', 'edKpiCosto', 'edKpiPromedio', 'edKpiMetaRestante', 'edKpiRestanteMeta',
            'estadoCompareSection', 'estadoCompareCards', 'estadoCompareHead', 'estadoCompareBody', 'estadoCompareSubtitle',
            'edFiltrosCard', 'edFiltrosToggle', 'edFiltrosContent', 'edFiltrosResumen']
            .forEach(id => { els[id] = $(id); });
    }

    function buildFiltrosResumen() {
        const desde = els.edDesde?.value ? formatDateLabel(els.edDesde.value) : '';
        const hasta = els.edHasta?.value ? formatDateLabel(els.edHasta.value) : '';
        const tipo = (els.edTipoOperacion?.value || 'ambas');
        const cedis = (els.edCedis?.options?.[els.edCedis.selectedIndex]?.textContent || '').trim();
        const vista = (els.edVista?.options?.[els.edVista.selectedIndex]?.textContent || '').trim();
        const rutaTxt = (els.edRutasBtn?.textContent || '').trim();
        const unidadTxt = (els.edUnidadesBtn?.textContent || '').trim();

        const bits = [];
        if (desde && hasta) bits.push(`${desde} → ${hasta}`);
        if (cedis) bits.push(`CEDIS ${cedis}`);
        if (tipo) bits.push(`Tipo ${tipo}`);
        if (vista) bits.push(vista);
        if (rutaTxt) bits.push(rutaTxt);
        if (unidadTxt) bits.push(unidadTxt);
        return bits.join(' · ');
    }

    function updateFiltrosResumen() {
        if (!els.edFiltrosResumen) return;
        els.edFiltrosResumen.textContent = buildFiltrosResumen();
    }

    function setFiltrosCollapsed(collapsed) {
        if (!els.edFiltrosCard || !els.edFiltrosToggle || !els.edFiltrosContent) return;
        els.edFiltrosCard.classList.toggle('estado-filtros-collapsed', collapsed);
        els.edFiltrosContent.style.display = collapsed ? 'none' : 'block';
        els.edFiltrosToggle.textContent = collapsed ? 'Mostrar' : 'Ocultar';
        els.edFiltrosToggle.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
        updateFiltrosResumen();
        try {
            localStorage.setItem('ed_filtros_collapsed', collapsed ? '1' : '0');
        } catch (_) {
            // ignore
        }
    }

    function setAdvancedOpen(forceOpen) {
        const shouldOpen = els.edAdvancedToggle ? Boolean(forceOpen) : true;
        els.edAdvancedFilters?.classList.toggle('open', shouldOpen);
        els.edAdvancedToggle?.classList.toggle('open', shouldOpen);
        if (els.edAdvancedToggle) {
            els.edAdvancedToggle.setAttribute('aria-expanded', shouldOpen ? 'true' : 'false');
        }
    }

    function toggleSidebar() {
        const sidebar = document.querySelector('.sidebar');
        if (sidebar) sidebar.classList.toggle('active');
    }
    window.toggleSidebar = toggleSidebar;

    function defaultDates() {
        const now = new Date();
        const first = `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}-01`;
        const last = toISO(new Date(now.getFullYear(), now.getMonth() + 1, 0));
        return { first, last };
    }

    function toISO(date) {
        return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`;
    }

    function formatNumber(value, decimals = 2) {
        const num = Number(value || 0);
        return new Intl.NumberFormat('es-MX', { minimumFractionDigits: decimals, maximumFractionDigits: decimals }).format(num);
    }

    function formatLiters(value) {
        return `${formatNumber(value, 2)} L`;
    }

    function formatCurrency(value) {
        return new Intl.NumberFormat('es-MX', { style: 'currency', currency: 'MXN', maximumFractionDigits: 2 }).format(Number(value || 0));
    }

    function formatRouteLabel(route) {
        const text = String(route || '').trim();
        if (!text) return 'Sin ruta';
        if (text === '125' || /^ruta\s*125$/i.test(text)) return 'Cambaceo (125)';
        if (/^\d+$/.test(text)) return `Ruta ${text}`;
        return text;
    }

    function getDifferenceCostMeta(value) {
        const num = Number(value);
        if (!Number.isFinite(num)) {
            return {
                tone: '',
                text: 'Sin precio promedio para estimar importe',
            };
        }
        if (num > 0) {
            return {
                tone: 'delta-positive',
                text: `Pérdida ${formatCurrency(num)}`,
            };
        }
        if (num < 0) {
            return {
                tone: 'delta-negative',
                text: `A favor ${formatCurrency(Math.abs(num))}`,
            };
        }
        return {
            tone: '',
            text: `En meta ${formatCurrency(0)}`,
        };
    }

    function getDifferenceMeta(value) {
        const num = Number(value || 0);
        if (num > 0) {
            return {
                tone: 'delta-positive',
                status: 'Pérdida',
                value: formatLiters(num),
                text: `Pérdida ${formatLiters(num)}`,
            };
        }
        if (num < 0) {
            return {
                tone: 'delta-negative',
                status: 'A favor',
                value: formatLiters(Math.abs(num)),
                text: `A favor ${formatLiters(Math.abs(num))}`,
            };
        }
        return {
            tone: '',
            status: 'En meta',
            value: formatLiters(0),
            text: 'En meta 0.00 L',
        };
    }

    function formatDateLabel(iso) {
        const [y, m, d] = String(iso).split('-').map(Number);
        const date = new Date(y, (m || 1) - 1, d || 1);
        return `${d} ${monthNames[date.getMonth()]} ${y}`;
    }

    function monthLabel(key) {
        const [y, m] = String(key).split('-').map(Number);
        return `${monthNames[(m || 1) - 1]} ${y}`;
    }

    function parseISO(iso) {
        const [y, m, d] = String(iso || '').split('-').map(Number);
        return new Date(y || 0, (m || 1) - 1, d || 1);
    }

    function addDaysISO(iso, days) {
        const date = parseISO(iso);
        date.setDate(date.getDate() + Number(days || 0));
        return toISO(date);
    }

    function getWeekRangeISO(iso) {
        const date = parseISO(iso);
        const day = (date.getDay() + 6) % 7;
        const start = addDaysISO(iso, -day);
        const end = addDaysISO(start, 6);
        return { start, end };
    }

    function getMonthRangeISO(iso) {
        const date = parseISO(iso);
        const start = `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-01`;
        const end = toISO(new Date(date.getFullYear(), date.getMonth() + 1, 0));
        return { start, end };
    }

    function buildQuickMonthOptions() {
        if (!els.edMesRapido) return;
        const now = new Date();
        const options = ['<option value="custom">Personalizado</option>'];
        for (let offset = 0; offset < quickMonthCount; offset++) {
            const date = new Date(now.getFullYear(), now.getMonth() - offset, 1);
            const start = toISO(date);
            const end = toISO(new Date(date.getFullYear(), date.getMonth() + 1, 0));
            const value = `${start}|${end}`;
            const label = `${monthNames[date.getMonth()]} ${date.getFullYear()}`;
            options.push(`<option value="${escapeAttr(value)}">${escapeHtml(label)}</option>`);
        }
        els.edMesRapido.innerHTML = options.join('');
    }

    function syncQuickMonthFromDates() {
        if (!els.edMesRapido || !els.edDesde?.value || !els.edHasta?.value) return;
        const range = getMonthRangeISO(els.edDesde.value);
        const exactMonth = els.edDesde.value === range.start && els.edHasta.value === range.end;
        els.edMesRapido.value = exactMonth ? `${range.start}|${range.end}` : 'custom';
    }

    function applyQuickMonth(value) {
        if (!value || value === 'custom') {
            syncQuickMonthFromDates();
            return;
        }
        const [start, end] = String(value).split('|');
        if (!start || !end) return;
        els.edDesde.value = start;
        els.edHasta.value = end;
    }

    function summarizeRange(startISO, endISO, currentISO) {
        const days = (state.data?.days || []).filter(day => day.fecha >= startISO && day.fecha <= endISO);
        const toCurrent = days.filter(day => day.fecha <= currentISO);
        const future = days.filter(day => day.fecha > currentISO);
        const litrosReal = toCurrent.reduce((sum, day) => sum + Number(day.litros_real || 0), 0);
        const getBudget = (day) => {
            const planned = day?.presupuesto_plan_litros;
            if (planned !== null && planned !== undefined) return Number(planned || 0);
            return Number(day?.presupuesto_litros || 0);
        };
        const litrosPres = toCurrent.reduce((sum, day) => sum + getBudget(day), 0);
        const litrosRestantes = future.reduce((sum, day) => sum + getBudget(day), 0);
        const desviacion = litrosReal - litrosPres;
        const diasRestantes = future.length;
        const metaDiariaRaw = diasRestantes > 0 ? ((litrosRestantes - Math.max(0, desviacion)) / diasRestantes) : null;
        const deficitIrrecuperable = Math.max(0, Math.max(0, desviacion) - litrosRestantes);
        const metaDiaria = metaDiariaRaw == null ? null : Math.max(0, metaDiariaRaw);
        const recentRealDays = toCurrent.filter(day => Number(day.litros_real || 0) > 0).slice(-7);
        const promedioReciente = recentRealDays.length
            ? recentRealDays.reduce((sum, day) => sum + Number(day.litros_real || 0), 0) / recentRealDays.length
            : null;
        return {
            inicio: startISO,
            fin: endISO,
            real: litrosReal,
            presupuesto: litrosPres,
            desviacion,
            presupuestoRestante: litrosRestantes,
            diasRestantes,
            metaDiaria,
            metaDiariaRaw,
            promedioReciente,
            deficitIrrecuperable,
            recuperable: metaDiariaRaw == null ? null : (metaDiariaRaw < 0 ? false : (promedioReciente == null ? true : metaDiaria >= (promedioReciente * 0.8))),
        };
    }

    function renderRecoveryCard(title, stats) {
        const difference = getDifferenceMeta(stats.desviacion || 0);
        const metaRestanteText = stats.metaDiaria != null
            ? formatLiters(stats.metaDiaria)
            : '--';
        const projectedDiff = (stats.promedioReciente != null && Number(stats.diasRestantes || 0) > 0)
            ? (Number(stats.desviacion || 0) + (Number(stats.promedioReciente || 0) * Number(stats.diasRestantes || 0)) - Number(stats.presupuestoRestante || 0))
            : null;
        const projectedMeta = projectedDiff != null
            ? `Proyección al cierre si mantienes tu promedio reciente: ${getDifferenceMeta(projectedDiff).text}`
            : null;
        const metaRestanteNote = stats.recuperable === false && Number(stats.deficitIrrecuperable || 0) > 0
            ? `Ya no alcanza ni llevando el resto del periodo a 0.00 L/día; faltaría recortar ${formatLiters(stats.deficitIrrecuperable || 0)} adicionales.`
            : `Para cerrar en meta, el máximo promedio diario restante sería: ${metaRestanteText}`;
        return `
            <div class="estado-note-list">
                <div class="estado-note ${stats.recuperable === false ? 'danger' : 'info'}"><strong>${escapeHtml(title)}</strong><br>Hasta este día el periodo va: ${escapeHtml(difference.text)}</div>
                <div class="estado-note info">Lo presupuestado consumido hasta hoy: ${formatLiters(stats.presupuesto || 0)} · Lo real consumido: ${formatLiters(stats.real || 0)}</div>
                <div class="estado-note info">Lo que todavía queda del periodo: ${stats.diasRestantes || 0} días · ${formatLiters(stats.presupuestoRestante || 0)} de presupuesto</div>
                <div class="estado-note ${stats.recuperable === false ? 'warn' : 'ok'}">${escapeHtml(metaRestanteNote)}</div>
                <div class="estado-note info">Tu promedio reciente de consumo va en: ${stats.promedioReciente != null ? formatLiters(stats.promedioReciente) : '--'}</div>
                ${projectedMeta ? `<div class="estado-note info">${escapeHtml(projectedMeta)}</div>` : ''}
            </div>`;
    }

    function getSelectedRoutes() {
        return Array.from(state.selectedRoutes);
    }

    function getSelectedUnits() {
        return Array.from(state.selectedUnits);
    }

    function buildQuery() {
        const params = new URLSearchParams();
        params.set('desde', els.edDesde.value);
        params.set('hasta', els.edHasta.value);
        params.set('tipo_operacion', els.edTipoOperacion.value || 'ambas');
        params.set('cedis', els.edCedis.value || '0');
        params.set('vista', els.edVista.value || 'consolidado');
        params.set('comparar_por', els.edCompararPor.value || 'auto');
        params.set('severidad', els.edSeveridad.value || 'operativa');
        getSelectedRoutes().forEach(v => params.append('rutas[]', v));
        getSelectedUnits().forEach(v => params.append('unidades[]', v));
        return params.toString();
    }

    function setLoading(message = 'Cargando calendario...') {
        if (els.estadoCalendario) {
            els.estadoCalendario.innerHTML = `<div class="estado-loading">${escapeHtml(message)}</div>`;
        }
    }

    async function load(force = false) {
        if (!force && state.loading) return;
        state.loading = true;
        setLoading();
        try {
            const res = await fetch(`api/get_estado_diario.php?${buildQuery()}&_t=${Date.now()}`, { credentials: 'same-origin', cache: 'no-store' });
            const data = await res.json();
            if (!data.success) throw new Error(data.message || 'No se pudo cargar el estado diario');
            state.data = data;
            syncCatalogs(data.catalogos || {});
            renderSummary(data.resumen || {});
            renderCompare(data);
            renderCalendar(data.months || []);
        } catch (err) {
            setLoading(err?.message || 'Error al cargar el calendario');
        } finally {
            state.loading = false;
        }
    }

    function syncCatalogs(catalogos) {
        state.routeMap = new Map((catalogos.rutas || []).map(r => [String(r), String(r)]));
        state.unitMap = new Map((catalogos.unidades || []).map(u => [String(u.id), u]));

        state.selectedRoutes = new Set(getSelectedRoutes().filter(route => state.routeMap.has(String(route))));

        const routeFilter = new Set(getSelectedRoutes());
        const units = (catalogos.unidades || []).filter(u => {
            if (!routeFilter.size) return true;
            return !u.ruta || routeFilter.has(String(u.ruta));
        });
        const availableUnitIds = new Set(units.map(u => String(u.id)));
        state.selectedUnits = new Set(getSelectedUnits().filter(id => availableUnitIds.has(String(id))));

        renderDropdownOptions('rutas', (catalogos.rutas || []).map(r => ({ value: String(r), label: formatRouteLabel(r) })));
        renderDropdownOptions('unidades', units.map(u => ({ value: String(u.id), label: `${u.numero_unidad}` })));
        updateDropdownSummaries(units.length, catalogos.rutas?.length || 0);
    }

    function renderDropdownOptions(target, options) {
        const isRoutes = target === 'rutas';
        const container = isRoutes ? els.edRutasOptions : els.edUnidadesOptions;
        const selected = isRoutes ? state.selectedRoutes : state.selectedUnits;
        if (!container) return;
        container.innerHTML = options.map(opt => `
            <label class="estado-option-row">
                <input type="checkbox" data-target="${target}" value="${escapeAttr(opt.value)}" ${selected.has(String(opt.value)) ? 'checked' : ''}>
                <span>${escapeHtml(opt.label)}</span>
            </label>
        `).join('') || '<div class="estado-option-empty">Sin opciones</div>';
    }

    function updateDropdownSummaries(unitsAvailable = 0, routesAvailable = 0) {
        const routesCount = state.selectedRoutes.size;
        const unitsCount = state.selectedUnits.size;

        if (els.edRutasBtn) {
            els.edRutasBtn.textContent = routesCount === 0 ? `Todas las rutas (${routesAvailable})` : (routesCount === 1 ? formatRouteLabel(Array.from(state.selectedRoutes)[0]) : `${routesCount} rutas seleccionadas`);
        }
        if (els.edUnidadesBtn) {
            els.edUnidadesBtn.textContent = unitsCount === 0 ? `Todas las unidades (${unitsAvailable})` : (unitsCount === 1 ? `Unidad ${state.unitMap.get(Array.from(state.selectedUnits)[0])?.numero_unidad || Array.from(state.selectedUnits)[0]}` : `${unitsCount} unidades seleccionadas`);
        }
        if (els.edRutasHelp) {
            els.edRutasHelp.textContent = `${routesAvailable} rutas disponibles.`;
        }
        if (els.edUnidadesHelp) {
            els.edUnidadesHelp.textContent = `${unitsAvailable} unidades disponibles dentro del filtro de rutas.`;
        }
        if (els.edAdvancedSummary) {
            const routeText = routesCount === 0
                ? `Todas las rutas (${routesAvailable})`
                : (routesCount === 1 ? formatRouteLabel(Array.from(state.selectedRoutes)[0]) : `${routesCount} rutas`);
            const unitText = unitsCount === 0
                ? `Todas las unidades (${unitsAvailable})`
                : (unitsCount === 1 ? `1 unidad` : `${unitsCount} unidades`);
            els.edAdvancedSummary.textContent = `${routeText} · ${unitText}`;
        }
        setAdvancedOpen(routesCount > 0 || unitsCount > 0);
    }

    function renderSummary(summary) {
        const difference = getDifferenceMeta(summary.desviacion_litros || 0);
        const differenceCost = getDifferenceCostMeta(summary.desviacion_costo_estimado);
        els.edKpiPresupuesto.textContent = formatLiters(summary.litros_presupuestados || 0);
        els.edKpiPresupuestoMeta.textContent = `${summary.dias_restantes || 0} días restantes`;
        els.edKpiReal.textContent = formatLiters(summary.litros_reales || 0);
        const presL = Number(summary.litros_presupuestados || 0);
        const realL = Number(summary.litros_reales || 0);
        if (els.edKpiRealMeta) {
            if (presL > 0) {
                els.edKpiRealMeta.textContent = `${((realL / presL) * 100).toFixed(1)}% del presupuesto`;
            } else {
                els.edKpiRealMeta.textContent = 'Sin presupuesto de litros en el periodo';
            }
        }
        if (els.edKpiPrecioLitro) {
            els.edKpiPrecioLitro.textContent = summary.precio_promedio_real
                ? formatCurrency(summary.precio_promedio_real)
                : '—';
        }
        if (els.edKpiPrecioLitroMeta) {
            els.edKpiPrecioLitroMeta.textContent = summary.precio_promedio_real
                ? 'Promedio ponderado del periodo'
                : 'Sin cargas con precio por litro';
        }
        els.edKpiDelta.textContent = difference.text;
        els.edKpiDiasExceso.textContent = `Importe de la diferencia ${differenceCost.text} · ${summary.dias_excedidos || 0} días excedidos`;
        els.edKpiCosto.textContent = formatCurrency(summary.costo_real || 0);
        els.edKpiPromedio.textContent = `Promedio diario ${formatLiters(summary.promedio_diario_litros || 0)}`;
        els.edKpiMetaRestante.textContent = summary.meta_diaria_restante_litros !== null && summary.meta_diaria_restante_litros !== undefined
            ? formatLiters(summary.meta_diaria_restante_litros)
            : '--';
        els.edKpiRestanteMeta.textContent = `Presupuesto restante ${formatLiters(summary.presupuesto_restante_litros || 0)}`;
    }

    function renderCompare(data) {
        const compareMode = data?.filtros?.aplicados?.vista === 'comparar';
        const compareKey = data?.filtros?.comparar_resuelto;
        const days = data?.days || [];
        const dimensions = Array.from(new Set(days.flatMap(day => (day.comparacion || []).map(row => String(row.dimension || 'Total')).filter(Boolean))));

        if (compareKey === 'ruta') {
            dimensions.sort((a, b) => String(a).localeCompare(String(b), 'es', { numeric: true, sensitivity: 'base' }));
        }

        if (!compareMode || dimensions.length <= 1) {
            if (els.estadoCompareSection) els.estadoCompareSection.style.display = 'none';
            return;
        }

        if (els.estadoCompareSection) els.estadoCompareSection.style.display = 'block';
        if (els.estadoCompareSubtitle) {
            els.estadoCompareSubtitle.textContent = `Comparación por ${compareKey || 'grupo'} dentro del rango seleccionado.`;
        }

        const summaryMap = new Map();
        dimensions.forEach(dim => summaryMap.set(dim, { dimension: dim, real: 0, presupuesto: 0, delta: 0, cargas: 0, dias: 0 }));

        days.forEach(day => {
            (day.comparacion || []).forEach(row => {
                const dim = String(row.dimension || 'Total');
                const current = summaryMap.get(dim) || { dimension: dim, real: 0, presupuesto: 0, delta: 0, cargas: 0, dias: 0 };
                current.real += Number(row.litros_real || 0);
                current.presupuesto += Number(row.presupuesto_litros || 0);
                current.delta += Number(row.diferencia_litros || 0);
                current.cargas += Number(row.cargas || 0);
                current.dias += 1;
                summaryMap.set(dim, current);
            });
        });

        const summaries = Array.from(summaryMap.values()).sort((a, b) => {
            if (compareKey === 'ruta') {
                return String(a.dimension || '').localeCompare(String(b.dimension || ''), 'es', { numeric: true, sensitivity: 'base' });
            }
            return b.real - a.real;
        });
        els.estadoCompareCards.innerHTML = summaries.map(item => {
            const avg = item.dias > 0 ? item.real / item.dias : 0;
            const difference = getDifferenceMeta(item.delta);
            return `
                <article class="estado-compare-summary">
                    <h3>${escapeHtml(item.dimension)}</h3>
                    <strong>${formatLiters(item.real)}</strong>
                    <span class="mini">Presupuesto ${formatLiters(item.presupuesto)}</span>
                    <span class="mini">Diferencia ${escapeHtml(difference.text)}</span>
                    <span class="mini">Promedio diario ${formatLiters(avg)} · ${item.cargas} cargas</span>
                </article>`;
        }).join('');

        els.estadoCompareHead.innerHTML = `
            <tr>
                <th>Fecha</th>
                ${dimensions.map(dim => `<th>${escapeHtml(shortDimensionLabel(dim))}</th>`).join('')}
            </tr>`;

        els.estadoCompareBody.innerHTML = days.map(day => {
            const rowMap = new Map((day.comparacion || []).map(row => [String(row.dimension || 'Total'), row]));
            const cols = dimensions.map(dim => {
                const row = rowMap.get(dim);
                if (!row) {
                    return '<td>—</td>';
                }
                const difference = getDifferenceMeta(row.diferencia_litros || 0);
                return `
                    <td>
                        <div class="estado-compare-value">
                            <strong>Real ${formatLiters(row.litros_real || 0)}</strong>
                            <span class="${difference.tone}">Diferencia ${escapeHtml(difference.text)}</span>
                        </div>
                    </td>`;
            }).join('');
            return `<tr><td>${escapeHtml(formatDateLabel(day.fecha))}</td>${cols}</tr>`;
        }).join('');
    }

    function renderCalendar(months) {
        if (!els.estadoCalendario) return;
        if (!months.length) {
            els.estadoCalendario.innerHTML = '<div class="estado-empty">No hay datos para el rango seleccionado.</div>';
            return;
        }
        els.estadoCalendario.innerHTML = months.map(renderMonth).join('');
        els.estadoCalendario.querySelectorAll('.estado-day-cell[data-fecha]').forEach(cell => {
            cell.addEventListener('click', () => openDay(cell.dataset.fecha));
        });
    }

    function renderMonth(month) {
        const days = month.days || [];
        const first = days[0]?.fecha;
        if (!first) return '';
        const [year, monthNum] = first.split('-').map(Number);
        const firstDate = new Date(year, monthNum - 1, 1);
        const lastDate = new Date(year, monthNum, 0);
        const startOffset = (firstDate.getDay() + 6) % 7;
        const totalDays = lastDate.getDate();
        const map = new Map(days.map(d => [d.fecha, d]));
        const weeks = [];
        let currentWeek = [];

        for (let i = 0; i < startOffset; i++) {
            currentWeek.push('<div class="estado-day-cell estado-day-empty"></div>');
        }
        for (let day = 1; day <= totalDays; day++) {
            const iso = `${year}-${String(monthNum).padStart(2, '0')}-${String(day).padStart(2, '0')}`;
            const item = map.get(iso);
            currentWeek.push(renderDayCell(iso, item));
            if (currentWeek.length === 7) {
                weeks.push(`<div class="estado-week-row">${currentWeek.join('')}</div>`);
                currentWeek = [];
            }
        }
        if (currentWeek.length) {
            weeks.push(`<div class="estado-week-row">${currentWeek.join('')}</div>`);
        }

        const monthSummary = summarizeDays(days);

        return `
            <article class="estado-month-card">
                <div class="estado-month-header">
                    <div>
                        <div class="estado-month-title">${escapeHtml(monthLabel(month.key || first.slice(0, 7)))}</div>
                        <div class="estado-month-meta">${days.length} días en rango</div>
                    </div>
                    <div class="estado-month-summary-line">
                        <strong>Pres</strong> ${formatLiters(monthSummary.presupuesto)}
                        <span class="sep">·</span>
                        <strong>Real</strong> ${formatLiters(monthSummary.real)}
                        <span class="sep">·</span>
                        <strong>Dif</strong> ${escapeHtml(getDifferenceMeta(monthSummary.delta).text)}
                        <span class="sep">·</span>
                        <strong>Excesos</strong> ${monthSummary.daysExcess}
                    </div>
                </div>
                <div class="estado-month-grid">
                    <div class="estado-weekdays">
                        ${weekdays.map(d => `<div class="estado-weekday">${d}</div>`).join('')}
                    </div>
                    <div class="estado-weeks">
                        ${weeks.join('')}
                    </div>
                </div>
            </article>
        `;
    }

    function summarizeDays(days) {
        return (days || []).reduce((acc, day) => {
            acc.real += Number(day.litros_real || 0);
            acc.presupuesto += Number(day.presupuesto_litros || 0);
            if (Number(day.diferencia_litros || 0) > 0) acc.daysExcess += 1;
            acc.delta = acc.real - acc.presupuesto;
            return acc;
        }, { real: 0, presupuesto: 0, delta: 0, daysExcess: 0 });
    }

    function shortDimensionLabel(value) {
        const text = String(value || 'Total').trim();
        return text.length > 18 ? `${text.slice(0, 18)}…` : text;
    }

    function renderDayCell(iso, item) {
        if (!item) {
            return `
                <div class="estado-day-cell estado-day-muted estado-state-sin-movimiento" data-fecha="${escapeAttr(iso)}" data-empty="1">
                    <div class="estado-day-head">
                        <div class="estado-day-number">${Number(iso.slice(-2))}</div>
                        <span class="estado-day-status">Sin datos</span>
                    </div>
                    <div class="estado-day-delta">
                        <span class="estado-day-delta-label">Fuera de rango</span>
                        <strong>0.00 L</strong>
                    </div>
                    <div class="estado-day-meta">No incluido en el rango seleccionado</div>
                </div>`;
        }

        const totalCargas = Number(item.cargas || 0);
        const litrosReal = Number(item.litros_real || 0);
        const hasMovement = totalCargas > 0 || litrosReal > 0;

        const difference = hasMovement ? getDifferenceMeta(item.diferencia_litros || 0) : { tone: '', status: 'Sin movimiento', value: formatLiters(0), text: 'Sin movimiento' };

        let badgeText = '';
        if (item.alertas > 0 || item.flags?.rendimiento_bajo) badgeText = 'Alertas';
        else if (Number(item.cargas_base || 0) > 0) badgeText = 'Base';
        else if ((item.sin_presupuesto_utilitarias || []).length > 0) badgeText = 'Utilitaria';
        else if (item.flags?.cambio_unidad) badgeText = 'Cambio';

        const badgeSummary = badgeText
            ? `<span class="estado-day-status">${escapeHtml(badgeText)}</span>`
            : '';

        return `
            <div class="estado-day-cell ${hasMovement ? '' : 'estado-no-movement'} estado-state-${escapeAttr(item.estado_visual || 'sin-movimiento')}" data-fecha="${escapeAttr(iso)}">
                <div class="estado-day-head">
                    <div class="estado-day-number">${Number(iso.slice(-2))}</div>
                    ${badgeSummary}
                </div>
                <div class="estado-day-body">
                    <div class="estado-day-delta ${difference.tone}">
                        <span class="estado-day-delta-label">${escapeHtml(difference.status)}</span>
                        <strong>${escapeHtml(difference.value)}</strong>
                    </div>
                    <div class="estado-day-summary" ${hasMovement ? '' : 'style="display:none"'}>
                        <span>Pres ${formatLiters(item.presupuesto_litros || 0)}</span>
                        <span>Real ${formatLiters(item.litros_real || 0)}</span>
                    </div>
                </div>
            </div>`;
    }

    function openDay(fecha) {
        const day = (state.data?.days || []).find(d => d.fecha === fecha);
        if (!day) {
            openEmptyDay(fecha);
            return;
        }
        els.estadoDetalleTitulo.textContent = `Detalle del ${formatDateLabel(fecha)}`;
        els.estadoDetalleSubtitulo.textContent = `${(state.data?.filtros?.comparar_resuelto || 'consolidado').toUpperCase()} · ${day.cargas || 0} cargas registradas`;
        els.estadoDetalleBody.innerHTML = renderDayDetail(day);
        els.estadoDetalleModal.style.display = 'flex';
        document.body.classList.add('modal-open');
    }

    function openEmptyDay(fecha) {
        const filtros = state.data?.filtros?.aplicados || {};
        const desde = String(filtros.desde || '');
        const hasta = String(filtros.hasta || '');
        const isOutOfRange = Boolean(desde && hasta && (fecha < desde || fecha > hasta));
        const rangeText = (desde && hasta)
            ? `${formatDateLabel(desde)} → ${formatDateLabel(hasta)}`
            : 'rango actual';

        const weekRange = getWeekRangeISO(fecha);
        const monthRange = getMonthRangeISO(fecha);
        const weekStats = summarizeRange(weekRange.start, weekRange.end, fecha);
        const monthStats = summarizeRange(monthRange.start, monthRange.end, fecha);

        els.estadoDetalleTitulo.textContent = `Detalle del ${formatDateLabel(fecha)}`;
        els.estadoDetalleSubtitulo.textContent = isOutOfRange
            ? `FUERA DE RANGO · ${rangeText}`
            : `SIN DATOS · ${rangeText}`;
        els.estadoDetalleBody.innerHTML = `
            <div class="estado-detail-sections estado-detail-sections-single">
                <div class="estado-panel">
                    <h3>Sin información para este día</h3>
                    <div class="estado-note-list">
                        <div class="estado-note ${isOutOfRange ? 'warn' : 'info'}">${isOutOfRange
                            ? `Este día no está incluido en el rango seleccionado (${escapeHtml(rangeText)}).`
                            : `No se encontraron registros para este día dentro del rango seleccionado.`}
                        </div>
                        <div class="estado-note info">Tip: ajusta <strong>Desde/Hasta</strong> o usa el selector de <strong>Mes rápido</strong> para incluir esta fecha.</div>
                    </div>
                </div>
            </div>
            <div class="estado-detail-sections">
                <div class="estado-panel">
                    <h3>Seguimiento semanal</h3>
                    ${renderRecoveryCard(`${formatDateLabel(weekStats.inicio)} → ${formatDateLabel(weekStats.fin)}`, weekStats)}
                </div>
                <div class="estado-panel">
                    <h3>Seguimiento mensual</h3>
                    ${renderRecoveryCard(`${formatDateLabel(monthStats.inicio)} → ${formatDateLabel(monthStats.fin)}`, monthStats)}
                </div>
            </div>`;
        els.estadoDetalleModal.style.display = 'flex';
        document.body.classList.add('modal-open');
    }

    function renderDayDetail(day) {
        const isConsolidated = (state.data?.filtros?.aplicados?.vista || 'consolidado') === 'consolidado';
        const weekRange = getWeekRangeISO(day.fecha);
        const monthRange = getMonthRangeISO(day.fecha);
        const weekStats = summarizeRange(weekRange.start, weekRange.end, day.fecha);
        const monthStats = summarizeRange(monthRange.start, monthRange.end, day.fecha);
        const difference = getDifferenceMeta(day.diferencia_litros || 0);
        const comparacionRows = (day.comparacion || []).map(row => `
            <tr>
                <td>${escapeHtml(row.dimension || 'Total')}</td>
                <td>${formatLiters(row.presupuesto_litros || 0)}</td>
                <td>${formatLiters(row.litros_real || 0)}</td>
                <td>${escapeHtml(getDifferenceMeta(row.diferencia_litros || 0).text)}</td>
                <td>${row.cargas || 0}</td>
            </tr>`).join('') || '<tr><td colspan="5">Sin comparativos para este día.</td></tr>';

        const topRutasRows = (day.top_exceso_rutas || []).map((row, index) => `
            <div class="estado-top-item warn">
                <div class="estado-top-rank">#${index + 1}</div>
                <div class="estado-top-main">
                    <strong>${escapeHtml(formatRouteLabel(row.ruta || ''))}</strong>
                    <span>Pres ${formatLiters(row.presupuesto_litros || 0)} · Real ${formatLiters(row.litros_real || 0)}</span>
                </div>
                <div class="estado-top-diff delta-positive">Pérdida ${formatLiters(row.diferencia_litros || 0)}</div>
            </div>`).join('');

        const consolidatedSummary = isConsolidated
            ? `
                <div class="estado-detail-sections estado-detail-sections-single">
                    <div class="estado-panel estado-panel-highlight ${difference.tone || ''}">
                        <h3>Resumen del día</h3>
                        <div class="estado-day-summary">
                            <strong>${escapeHtml(difference.text)}</strong>
                            <p>${Number(day.diferencia_litros || 0) > 0
                                ? `El consolidado del día cerró por encima del presupuesto.`
                                : (Number(day.diferencia_litros || 0) < 0
                                    ? `El consolidado del día cerró con ahorro contra presupuesto.`
                                    : `El consolidado del día quedó exactamente en meta.`)}</p>
                        </div>
                    </div>
                </div>`
            : '';

        const topRutasPanel = isConsolidated
            ? `
                <div class="estado-panel">
                    <h3>Top 3 rutas con mayor exceso</h3>
                    <div class="estado-top-list">
                        ${topRutasRows || '<div class="estado-note ok">Ninguna ruta se pasó del presupuesto en este día.</div>'}
                    </div>
                </div>`
            : '';

        const notes = [];
        if ((day.sin_presupuesto_rutas || []).length) {
            notes.push(`<div class="estado-note danger">Ruta(s) sin presupuesto: ${escapeHtml(day.sin_presupuesto_rutas.map(formatRouteLabel).join(', '))}</div>`);
        }
        if ((day.sin_presupuesto_utilitarias || []).length) {
            notes.push(`<div class="estado-note info">Utilitarias sin presupuesto: ${escapeHtml(day.sin_presupuesto_utilitarias.map(u => u.numero_unidad).join(', '))}</div>`);
        }
        if ((day.diferencia_litros || 0) > 0) {
            notes.push(`<div class="estado-note warn">La operación va ${formatLiters(day.diferencia_litros)} arriba del presupuesto del día.</div>`);
        } else if ((day.diferencia_litros || 0) < 0) {
            notes.push(`<div class="estado-note ok">El día cerró con ahorro de ${formatLiters(Math.abs(day.diferencia_litros || 0))}.</div>`);
        }
        if (day.flags?.cambio_unidad) {
            const rutasCambio = (day.rutas_cambio_unidad || []).map(formatRouteLabel);
            notes.push(`<div class="estado-note info">Hubo reinicio de línea base por cambio/regreso de unidad en: ${escapeHtml(rutasCambio.join(', ') || 'ruta no identificada')}.</div>`);
        }
        if (!notes.length) {
            notes.push('<div class="estado-note ok">Sin incidencias relevantes.</div>');
        }

        const recuperacion = day.recuperacion || {};
        const differenceCost = getDifferenceCostMeta(day.costo_diferencia_estimado);
        const accumulatedDifferenceCost = getDifferenceCostMeta(day.acumulado?.costo_diferencia_estimado);
        return `
            <div class="estado-detail-grid">
                <div class="estado-detail-card"><h4>Presupuesto</h4><strong>${formatLiters(day.presupuesto_litros || 0)}</strong><span>Litros del día</span></div>
                <div class="estado-detail-card"><h4>Real</h4><strong>${formatLiters(day.litros_real || 0)}</strong><span>${day.cargas || 0} cargas</span></div>
                <div class="estado-detail-card"><h4>Diferencia</h4><strong>${escapeHtml(getDifferenceMeta(day.diferencia_litros || 0).text)}</strong><span>Importe estimado de la diferencia: ${escapeHtml(differenceCost.text)}</span></div>
                <div class="estado-detail-card"><h4>Costo del día</h4><strong>${formatCurrency(day.costo_real || 0)}</strong><span>Importe real total cargado ese día</span></div>
                <div class="estado-detail-card"><h4>Acumulado</h4><strong>${escapeHtml(getDifferenceMeta(day.acumulado?.diferencia_litros || 0).text)}</strong><span>Impacto acumulado: ${escapeHtml(accumulatedDifferenceCost.text)}</span></div>
            </div>
            ${consolidatedSummary}
            <div class="estado-detail-sections">
                <div class="estado-panel">
                    <h3>Comparativo del día</h3>
                    <table class="estado-detail-table">
                        <thead>
                            <tr><th>Grupo</th><th>Pres</th><th>Real</th><th>Diferencia</th><th>Cargas</th></tr>
                        </thead>
                        <tbody>${comparacionRows}</tbody>
                    </table>
                </div>
                <div class="estado-panel">
                    <h3>Trazabilidad y corrección</h3>
                    ${renderRecoveryCard('Resto del periodo filtrado', {
                        desviacion: recuperacion.desviacion_acumulada_litros || 0,
                        presupuesto: day.acumulado?.presupuesto_litros || 0,
                        real: day.acumulado?.litros_real || 0,
                        presupuestoRestante: recuperacion.presupuesto_restante_litros || 0,
                        diasRestantes: recuperacion.dias_restantes || 0,
                        metaDiaria: recuperacion.meta_diaria_restante_litros,
                        promedioReciente: recuperacion.promedio_reciente_litros,
                        deficitIrrecuperable: recuperacion.deficit_irrecuperable_litros || 0,
                        recuperable: recuperacion.recuperable,
                    })}
                </div>
            </div>
            <div class="estado-detail-sections">
                ${topRutasPanel}
                <div class="estado-panel">
                    <h3>Incidencias</h3>
                    <div class="estado-note-list">${notes.join('')}</div>
                </div>
                <div class="estado-panel">
                    <h3>Contexto del día</h3>
                    <div class="estado-note-list">
                        <div class="estado-note info">Rutas: ${escapeHtml((day.rutas || []).map(formatRouteLabel).join(', ') || 'N/A')}</div>
                        <div class="estado-note info">Unidades: ${escapeHtml((day.unidades || []).map(id => state.unitMap.get(String(id))?.numero_unidad || String(id)).join(', ') || 'N/A')}</div>
                        <div class="estado-note info">Precio promedio real: ${day.precio_promedio_real != null ? formatCurrency(day.precio_promedio_real) : '--'}</div>
                        <div class="estado-note info">Rendimiento promedio: ${day.rendimiento_promedio != null ? `${formatNumber(day.rendimiento_promedio, 2)} km/L` : '--'}</div>
                    </div>
                </div>
            </div>
            <div class="estado-detail-sections">
                <div class="estado-panel">
                    <h3>Seguimiento semanal</h3>
                    ${renderRecoveryCard(`${formatDateLabel(weekStats.inicio)} → ${formatDateLabel(weekStats.fin)}`, weekStats)}
                </div>
                <div class="estado-panel">
                    <h3>Seguimiento mensual</h3>
                    ${renderRecoveryCard(`${formatDateLabel(monthStats.inicio)} → ${formatDateLabel(monthStats.fin)}`, monthStats)}
                </div>
            </div>`;
    }

    function escapeHtml(value) {
        return String(value ?? '').replace(/[&<>"']/g, ch => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ch]));
    }

    function escapeAttr(value) {
        return escapeHtml(value);
    }

    function closeModal() {
        els.estadoDetalleModal.style.display = 'none';
        document.body.classList.remove('modal-open');
    }

    function bind() {
        buildQuickMonthOptions();
        const dates = defaultDates();
        els.edDesde.value = dates.first;
        els.edHasta.value = dates.last;
        syncQuickMonthFromDates();
        updateFiltrosResumen();

        // Collapsible filters (persisted)
        if (els.edFiltrosToggle) {
            let collapsed = false;
            try {
                const stored = localStorage.getItem('ed_filtros_collapsed');
                if (stored === '1' || stored === '0') {
                    collapsed = stored === '1';
                } else {
                    collapsed = Boolean(els.edFiltrosCard?.classList.contains('estado-filtros-collapsed'));
                }
            } catch (_) {
                collapsed = Boolean(els.edFiltrosCard?.classList.contains('estado-filtros-collapsed'));
            }
            setFiltrosCollapsed(collapsed);
            if (!els.edFiltrosToggle.dataset.bound) {
                els.edFiltrosToggle.addEventListener('click', () => {
                    const next = !els.edFiltrosCard?.classList.contains('estado-filtros-collapsed');
                    setFiltrosCollapsed(next);
                });
                els.edFiltrosToggle.dataset.bound = '1';
            }
        }

        els.edMesRapido?.addEventListener('change', () => {
            applyQuickMonth(els.edMesRapido.value);
            updateFiltrosResumen();
            load(true);
        });

        [els.edDesde, els.edHasta].forEach(el => el?.addEventListener('change', () => {
            syncQuickMonthFromDates();
            updateFiltrosResumen();
            load(true);
        }));

        [els.edTipoOperacion, els.edCedis, els.edVista, els.edCompararPor, els.edSeveridad]
            .forEach(el => el?.addEventListener('change', () => {
                updateFiltrosResumen();
                load(true);
            }));

        els.edAdvancedToggle?.addEventListener('click', () => {
            const isOpen = els.edAdvancedFilters?.classList.contains('open');
            setAdvancedOpen(!isOpen);
        });

        [
            [els.edRutasBtn, els.edRutasPanel],
            [els.edUnidadesBtn, els.edUnidadesPanel],
        ].forEach(([btn, panel]) => {
            btn?.addEventListener('click', (evt) => {
                evt.stopPropagation();
                document.querySelectorAll('.estado-dropdown-panel.open').forEach(p => {
                    if (p !== panel) p.classList.remove('open');
                });
                panel?.classList.toggle('open');
            });
        });

        document.addEventListener('click', (evt) => {
            if (!evt.target.closest('.estado-dropdown')) {
                document.querySelectorAll('.estado-dropdown-panel.open').forEach(p => p.classList.remove('open'));
            }
        });

        document.addEventListener('change', (evt) => {
            const input = evt.target;
            if (!(input instanceof HTMLInputElement) || input.type !== 'checkbox' || !input.dataset.target) return;
            const target = input.dataset.target;
            const set = target === 'rutas' ? state.selectedRoutes : state.selectedUnits;
            if (input.checked) set.add(String(input.value));
            else set.delete(String(input.value));

            if (target === 'rutas') {
                syncCatalogs(state.data?.catalogos || { rutas: Array.from(state.routeMap.keys()), unidades: Array.from(state.unitMap.values()) });
            } else {
                updateDropdownSummaries(Array.from(state.unitMap.values()).filter(u => {
                    const rutas = getSelectedRoutes();
                    return !rutas.length || rutas.includes(String(u.ruta));
                }).length, state.routeMap.size);
            }
            updateFiltrosResumen();
            load(true);
        });

        document.addEventListener('click', (evt) => {
            const btn = evt.target.closest('.estado-dropdown-actions button');
            if (!btn) return;
            const target = btn.dataset.target;
            const action = btn.dataset.action;
            const isRoutes = target === 'rutas';
            const set = isRoutes ? state.selectedRoutes : state.selectedUnits;
            const values = isRoutes
                ? Array.from(state.routeMap.keys())
                : Array.from(state.unitMap.values()).filter(u => {
                    const rutas = getSelectedRoutes();
                    return !rutas.length || rutas.includes(String(u.ruta));
                }).map(u => String(u.id));
            if (action === 'all') {
                set.clear();
                values.forEach(v => set.add(String(v)));
            } else {
                set.clear();
            }
            if (isRoutes) {
                syncCatalogs(state.data?.catalogos || { rutas: Array.from(state.routeMap.keys()), unidades: Array.from(state.unitMap.values()) });
            } else {
                renderDropdownOptions('unidades', Array.from(state.unitMap.values()).filter(u => {
                    const rutas = getSelectedRoutes();
                    return !rutas.length || rutas.includes(String(u.ruta));
                }).map(u => ({ value: String(u.id), label: `${u.numero_unidad}` })));
                updateDropdownSummaries(Array.from(state.unitMap.values()).filter(u => {
                    const rutas = getSelectedRoutes();
                    return !rutas.length || rutas.includes(String(u.ruta));
                }).length, state.routeMap.size);
            }
            updateFiltrosResumen();
            load(true);
        });

        els.edResetBtn?.addEventListener('click', () => {
            const datesReset = defaultDates();
            els.edDesde.value = datesReset.first;
            els.edHasta.value = datesReset.last;
            syncQuickMonthFromDates();
            els.edTipoOperacion.value = 'ambas';
            els.edCedis.value = '0';
            els.edVista.value = 'consolidado';
            els.edCompararPor.value = 'auto';
            els.edSeveridad.value = 'operativa';
            state.selectedRoutes.clear();
            state.selectedUnits.clear();
            setAdvancedOpen(false);
            updateFiltrosResumen();
            load(true);
        });

        els.estadoDetalleClose?.addEventListener('click', closeModal);
        els.estadoDetalleCerrarBtn?.addEventListener('click', closeModal);
        els.estadoDetalleModal?.addEventListener('click', evt => {
            if (evt.target === els.estadoDetalleModal) closeModal();
        });

        setAdvancedOpen(false);
    }

    return {
        init() {
            initRefs();
            bind();
            load(true);
        },
        load,
    };
})();

let __estadoDiarioStarted = false;
function startEstadoDiarioApp() {
    if (__estadoDiarioStarted) return;
    __estadoDiarioStarted = true;
    estadoDiario.init();
}

document.addEventListener('DOMContentLoaded', () => {
    if (window.__dieselCedisReady) {
        startEstadoDiarioApp();
        return;
    }
    document.addEventListener('diesel:cedis-ready', startEstadoDiarioApp, { once: true });
    setTimeout(() => startEstadoDiarioApp(), 4000);
});

function wireEstadoFiltrosFallback() {
    const toggle = document.getElementById('edFiltrosToggle');
    const card = document.getElementById('edFiltrosCard');
    const content = document.getElementById('edFiltrosContent');
    if (!toggle || !card || !content) return;
    if (toggle.dataset.bound) return;

    const syncToggle = () => {
        const collapsed = card.classList.contains('estado-filtros-collapsed');
        content.style.display = collapsed ? 'none' : 'block';
        toggle.textContent = collapsed ? 'Mostrar' : 'Ocultar';
        toggle.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
    };

    toggle.addEventListener('click', () => {
        const next = !card.classList.contains('estado-filtros-collapsed');
        card.classList.toggle('estado-filtros-collapsed', next);
        try {
            localStorage.setItem('ed_filtros_collapsed', next ? '1' : '0');
        } catch (_) {
            // ignore
        }
        syncToggle();
    });
    toggle.dataset.bound = 'fallback';
    syncToggle();
}

document.addEventListener('DOMContentLoaded', () => {
    setTimeout(wireEstadoFiltrosFallback, 600);
});
