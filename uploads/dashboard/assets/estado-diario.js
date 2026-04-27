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

    function $(id) {
        return document.getElementById(id);
    }

    function initRefs() {
        ['edDesde', 'edHasta', 'edTipoOperacion', 'edCedis', 'edVista', 'edCompararPor', 'edSeveridad',
         'edRutasBtn', 'edRutasPanel', 'edRutasOptions', 'edRutasHelp', 'edUnidadesBtn', 'edUnidadesPanel', 'edUnidadesOptions', 'edUnidadesHelp',
         'edResetBtn', 'estadoCalendario', 'estadoDetalleModal', 'estadoDetalleTitulo', 'estadoDetalleSubtitulo', 'estadoDetalleBody',
         'estadoDetalleClose', 'estadoDetalleCerrarBtn', 'edKpiPresupuesto', 'edKpiPresupuestoMeta', 'edKpiReal', 'edKpiPrecioPromedio',
            'edKpiDelta', 'edKpiDiasExceso', 'edKpiCosto', 'edKpiPromedio', 'edKpiMetaRestante', 'edKpiRestanteMeta', 'estadoContexto',
            'estadoCompareSection', 'estadoCompareCards', 'estadoCompareHead', 'estadoCompareBody', 'estadoCompareSubtitle']
            .forEach(id => { els[id] = $(id); });
    }

    function toggleSidebar() {
        const sidebar = document.querySelector('.sidebar');
        if (sidebar) sidebar.classList.toggle('active');
    }
    window.toggleSidebar = toggleSidebar;

    function defaultDates() {
        const today = toISO(new Date());
        return { first: today, last: today };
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

    function summarizeRange(startISO, endISO, currentISO) {
        const days = (state.data?.days || []).filter(day => day.fecha >= startISO && day.fecha <= endISO);
        const toCurrent = days.filter(day => day.fecha <= currentISO);
        const future = days.filter(day => day.fecha > currentISO);
        const litrosReal = toCurrent.reduce((sum, day) => sum + Number(day.litros_real || 0), 0);
        const litrosPres = toCurrent.reduce((sum, day) => sum + Number(day.presupuesto_litros || 0), 0);
        const litrosRestantes = future.reduce((sum, day) => sum + Number(day.presupuesto_litros || 0), 0);
        const desviacion = litrosReal - litrosPres;
        const diasRestantes = future.length;
        const metaDiaria = diasRestantes > 0 ? ((litrosRestantes - Math.max(0, desviacion)) / diasRestantes) : null;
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
            promedioReciente,
            recuperable: metaDiaria == null ? null : (promedioReciente == null ? true : metaDiaria >= (promedioReciente * 0.8)),
        };
    }

    function renderRecoveryCard(title, stats) {
        return `
            <div class="estado-note-list">
                <div class="estado-note ${stats.recuperable === false ? 'danger' : 'info'}"><strong>${escapeHtml(title)}</strong><br>Desviación acumulada: ${formatLiters(stats.desviacion || 0)}</div>
                <div class="estado-note info">Presupuesto consumido: ${formatLiters(stats.presupuesto || 0)} · Real: ${formatLiters(stats.real || 0)}</div>
                <div class="estado-note info">Días restantes: ${stats.diasRestantes || 0} · Presupuesto restante: ${formatLiters(stats.presupuestoRestante || 0)}</div>
                <div class="estado-note ${stats.recuperable === false ? 'warn' : 'ok'}">Meta diaria para corregir: ${stats.metaDiaria != null ? formatLiters(stats.metaDiaria) : '--'}</div>
                <div class="estado-note info">Promedio reciente: ${stats.promedioReciente != null ? formatLiters(stats.promedioReciente) : '--'}</div>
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
        params.set('tipo_operacion', els.edTipoOperacion.value || 'rutas');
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
            renderContext(data);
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

        renderDropdownOptions('rutas', (catalogos.rutas || []).map(r => ({ value: String(r), label: String(r) })));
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
        if (els.edRutasBtn) {
            const count = state.selectedRoutes.size;
            els.edRutasBtn.textContent = count === 0 ? `Todas las rutas (${routesAvailable})` : (count === 1 ? `Ruta ${Array.from(state.selectedRoutes)[0]}` : `${count} rutas seleccionadas`);
        }
        if (els.edUnidadesBtn) {
            const count = state.selectedUnits.size;
            els.edUnidadesBtn.textContent = count === 0 ? `Todas las unidades (${unitsAvailable})` : (count === 1 ? `Unidad ${state.unitMap.get(Array.from(state.selectedUnits)[0])?.numero_unidad || Array.from(state.selectedUnits)[0]}` : `${count} unidades seleccionadas`);
        }
        if (els.edRutasHelp) {
            els.edRutasHelp.textContent = `${routesAvailable} rutas disponibles.`;
        }
        if (els.edUnidadesHelp) {
            els.edUnidadesHelp.textContent = `${unitsAvailable} unidades disponibles dentro del filtro de rutas.`;
        }
    }

    function renderSummary(summary) {
        const difference = getDifferenceMeta(summary.desviacion_litros || 0);
        els.edKpiPresupuesto.textContent = formatLiters(summary.litros_presupuestados || 0);
        els.edKpiPresupuestoMeta.textContent = `${summary.dias_restantes || 0} días restantes`;
        els.edKpiReal.textContent = formatLiters(summary.litros_reales || 0);
        els.edKpiPrecioPromedio.textContent = summary.precio_promedio_real ? `Precio prom. ${formatCurrency(summary.precio_promedio_real)}` : 'Sin precio promedio';
        els.edKpiDelta.textContent = difference.text;
        els.edKpiDiasExceso.textContent = `${summary.dias_excedidos || 0} días excedidos · ${summary.dias_ahorro || 0} con ahorro`;
        els.edKpiCosto.textContent = formatCurrency(summary.costo_real || 0);
        els.edKpiPromedio.textContent = `Promedio diario ${formatLiters(summary.promedio_diario_litros || 0)}`;
        els.edKpiMetaRestante.textContent = summary.meta_diaria_restante_litros !== null && summary.meta_diaria_restante_litros !== undefined
            ? formatLiters(summary.meta_diaria_restante_litros)
            : '--';
        els.edKpiRestanteMeta.textContent = `Presupuesto restante ${formatLiters(summary.presupuesto_restante_litros || 0)}`;
    }

    function renderContext(data) {
        if (!els.estadoContexto) return;
        const filtros = data?.filtros?.aplicados || {};
        const comparar = data?.filtros?.comparar_resuelto;
        const rutas = getSelectedRoutes();
        const unidades = getSelectedUnits();
        const pills = [
            `<span class="estado-context-pill"><strong>Rango</strong> ${escapeHtml(formatDateLabel(filtros.desde || els.edDesde.value))} → ${escapeHtml(formatDateLabel(filtros.hasta || els.edHasta.value))}</span>`,
            `<span class="estado-context-pill"><strong>Tipo</strong> ${escapeHtml((filtros.tipo_operacion || 'rutas'))}</span>`,
            `<span class="estado-context-pill"><strong>Vista</strong> ${escapeHtml(filtros.vista || 'consolidado')}${comparar ? ` · ${escapeHtml(comparar)}` : ''}</span>`,
            `<span class="estado-context-pill"><strong>Rutas</strong> ${rutas.length ? escapeHtml(String(rutas.length)) : 'Todas'}</span>`,
            `<span class="estado-context-pill"><strong>Unidades</strong> ${unidades.length ? escapeHtml(String(unidades.length)) : 'Todas'}</span>`,
        ];
        els.estadoContexto.innerHTML = pills.join('');
    }

    function renderCompare(data) {
        const compareMode = data?.filtros?.aplicados?.vista === 'comparar';
        const compareKey = data?.filtros?.comparar_resuelto;
        const days = data?.days || [];
        const dimensions = Array.from(new Set(days.flatMap(day => (day.comparacion || []).map(row => String(row.dimension || 'Total')).filter(Boolean))));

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

        const summaries = Array.from(summaryMap.values()).sort((a, b) => b.real - a.real);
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
        const cells = [];

        for (let i = 0; i < startOffset; i++) {
            cells.push('<div class="estado-day-cell estado-day-empty"></div>');
        }
        for (let day = 1; day <= totalDays; day++) {
            const iso = `${year}-${String(monthNum).padStart(2, '0')}-${String(day).padStart(2, '0')}`;
            const item = map.get(iso);
            cells.push(renderDayCell(iso, item));
        }
        while (cells.length % 7 !== 0) {
            cells.push('<div class="estado-day-cell estado-day-empty"></div>');
        }

        const monthSummary = summarizeDays(days);

        return `
            <article class="estado-month-card">
                <div class="estado-month-header">
                    <div>
                        <div class="estado-month-title">${escapeHtml(monthLabel(month.key || first.slice(0, 7)))}</div>
                        <div class="estado-month-meta">${days.length} días en rango</div>
                    </div>
                    <div class="estado-month-summary">
                        <span class="estado-month-chip"><strong>Pres</strong> ${formatLiters(monthSummary.presupuesto)}</span>
                        <span class="estado-month-chip"><strong>Real</strong> ${formatLiters(monthSummary.real)}</span>
                        <span class="estado-month-chip"><strong>Diferencia</strong> ${escapeHtml(getDifferenceMeta(monthSummary.delta).text)}</span>
                        <span class="estado-month-chip"><strong>Días excedidos</strong> ${monthSummary.daysExcess}</span>
                    </div>
                </div>
                <div class="estado-month-grid">
                    ${weekdays.map(d => `<div class="estado-weekday">${d}</div>`).join('')}
                    ${cells.join('')}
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
                <div class="estado-day-cell estado-state-sin-movimiento" data-fecha="${escapeAttr(iso)}">
                    <div class="estado-day-head"><div class="estado-day-number">${Number(iso.slice(-2))}</div></div>
                    <div class="estado-day-footer"><span>Sin datos</span></div>
                </div>`;
        }

        const badges = [];
        if (item.cargas_base > 0) badges.push('<span class="estado-badge base">Base</span>');
        if (item.flags?.cambio_unidad) badges.push('<span class="estado-badge cambio">Cambio unidad</span>');
        if (item.alertas > 0 || item.flags?.rendimiento_bajo) badges.push('<span class="estado-badge alerta">Alertas</span>');
        if ((item.sin_presupuesto_utilitarias || []).length > 0) badges.push('<span class="estado-badge info">Utilitaria</span>');

        const difference = getDifferenceMeta(item.diferencia_litros || 0);
        const progressPct = Number(item.presupuesto_litros || 0) > 0 ? Math.min(160, (Number(item.litros_real || 0) / Number(item.presupuesto_litros || 0)) * 100) : 0;
        const progressClass = progressPct > 120 ? 'danger' : (progressPct > 100 ? 'warn' : '');
        const footerMeta = [];
        footerMeta.push(`${item.cargas || 0} cargas`);
        if ((item.rutas || []).length > 0) {
            footerMeta.push(`${(item.rutas || []).length} ruta${(item.rutas || []).length === 1 ? '' : 's'}`);
        }
        return `
            <div class="estado-day-cell estado-state-${escapeAttr(item.estado_visual || 'sin-movimiento')}" data-fecha="${escapeAttr(iso)}">
                <div class="estado-day-head">
                    <div class="estado-day-number">${Number(iso.slice(-2))}</div>
                    <div class="estado-day-badges">${badges.join('')}</div>
                </div>
                <div class="estado-day-metrics">
                    <div class="estado-line"><span>Pres</span><span>${formatLiters(item.presupuesto_litros || 0)}</span></div>
                    <div class="estado-line"><span>Real</span><span>${formatLiters(item.litros_real || 0)}</span></div>
                    <div class="estado-line estado-line-difference ${difference.tone}"><span>Diferencia</span><span>${escapeHtml(difference.status)}</span></div>
                    <div class="estado-line estado-line-amount ${difference.tone}"><span>${escapeHtml(difference.value)}</span><span></span></div>
                </div>
                ${Number(item.presupuesto_litros || 0) > 0 ? `<div class="estado-progress"><div class="estado-progress-bar ${progressClass}" style="width:${progressPct}%;"></div></div>` : ''}
                <div class="estado-day-footer">
                    <span>${escapeHtml(footerMeta.join(' · '))}</span>
                </div>
            </div>`;
    }

    function openDay(fecha) {
        const day = (state.data?.days || []).find(d => d.fecha === fecha);
        if (!day) return;
        els.estadoDetalleTitulo.textContent = `Detalle del ${formatDateLabel(fecha)}`;
        els.estadoDetalleSubtitulo.textContent = `${(state.data?.filtros?.comparar_resuelto || 'consolidado').toUpperCase()} · ${day.cargas || 0} cargas registradas`;
        els.estadoDetalleBody.innerHTML = renderDayDetail(day);
        els.estadoDetalleModal.style.display = 'flex';
    }

    function renderDayDetail(day) {
        const weekRange = getWeekRangeISO(day.fecha);
        const monthRange = getMonthRangeISO(day.fecha);
        const weekStats = summarizeRange(weekRange.start, weekRange.end, day.fecha);
        const monthStats = summarizeRange(monthRange.start, monthRange.end, day.fecha);
        const comparacionRows = (day.comparacion || []).map(row => `
            <tr>
                <td>${escapeHtml(row.dimension || 'Total')}</td>
                <td>${formatLiters(row.presupuesto_litros || 0)}</td>
                <td>${formatLiters(row.litros_real || 0)}</td>
                <td>${escapeHtml(getDifferenceMeta(row.diferencia_litros || 0).text)}</td>
                <td>${row.cargas || 0}</td>
            </tr>`).join('') || '<tr><td colspan="5">Sin comparativos para este día.</td></tr>';

        const notes = [];
        if ((day.sin_presupuesto_rutas || []).length) {
            notes.push(`<div class="estado-note danger">Ruta(s) sin presupuesto: ${escapeHtml(day.sin_presupuesto_rutas.join(', '))}</div>`);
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
            notes.push('<div class="estado-note info">Hubo reinicio de línea base por cambio/regreso de unidad.</div>');
        }
        if (!notes.length) {
            notes.push('<div class="estado-note ok">Sin incidencias relevantes.</div>');
        }

        const recuperacion = day.recuperacion || {};
        return `
            <div class="estado-detail-grid">
                <div class="estado-detail-card"><h4>Presupuesto</h4><strong>${formatLiters(day.presupuesto_litros || 0)}</strong><span>Litros del día</span></div>
                <div class="estado-detail-card"><h4>Real</h4><strong>${formatLiters(day.litros_real || 0)}</strong><span>${day.cargas || 0} cargas</span></div>
                <div class="estado-detail-card"><h4>Diferencia</h4><strong>${escapeHtml(getDifferenceMeta(day.diferencia_litros || 0).text)}</strong><span>Costo ${formatCurrency(day.costo_real || 0)}</span></div>
                <div class="estado-detail-card"><h4>Acumulado</h4><strong>${escapeHtml(getDifferenceMeta(day.acumulado?.diferencia_litros || 0).text)}</strong><span>Diferencia acumulada</span></div>
            </div>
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
                        recuperable: recuperacion.recuperable,
                    })}
                </div>
            </div>
            <div class="estado-detail-sections">
                <div class="estado-panel">
                    <h3>Incidencias</h3>
                    <div class="estado-note-list">${notes.join('')}</div>
                </div>
                <div class="estado-panel">
                    <h3>Contexto del día</h3>
                    <div class="estado-note-list">
                        <div class="estado-note info">Rutas: ${escapeHtml((day.rutas || []).join(', ') || 'N/A')}</div>
                        <div class="estado-note info">Unidades: ${escapeHtml((day.unidades || []).map(id => state.unitMap.get(String(id))?.numero_unidad || String(id)).join(', ') || 'N/A')}</div>
                        <div class="estado-note info">Precio promedio real: ${day.precio_promedio_real != null ? formatCurrency(day.precio_promedio_real) : '--'}</div>
                        <div class="estado-note info">Rendimiento promedio: ${day.rendimiento_promedio != null ? `${formatNumber(day.rendimiento_promedio, 2)} km/L` : '--'}</div>
                    </div>
                </div>
            </div>
            <div class="estado-detail-sections">
                <div class="estado-panel">
                    <h3>Cierre semanal</h3>
                    ${renderRecoveryCard(`${formatDateLabel(weekStats.inicio)} → ${formatDateLabel(weekStats.fin)}`, weekStats)}
                </div>
                <div class="estado-panel">
                    <h3>Cierre mensual</h3>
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
    }

    function bind() {
        const dates = defaultDates();
        els.edDesde.value = dates.first;
        els.edHasta.value = dates.last;

        [els.edDesde, els.edHasta, els.edTipoOperacion, els.edCedis, els.edVista, els.edCompararPor, els.edSeveridad]
            .forEach(el => el?.addEventListener('change', () => load(true)));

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
            load(true);
        });

        els.edResetBtn?.addEventListener('click', () => {
            const datesReset = defaultDates();
            els.edDesde.value = datesReset.first;
            els.edHasta.value = datesReset.last;
            els.edTipoOperacion.value = 'rutas';
            els.edCedis.value = '0';
            els.edVista.value = 'consolidado';
            els.edCompararPor.value = 'auto';
            els.edSeveridad.value = 'operativa';
            state.selectedRoutes.clear();
            state.selectedUnits.clear();
            load(true);
        });

        els.estadoDetalleClose?.addEventListener('click', closeModal);
        els.estadoDetalleCerrarBtn?.addEventListener('click', closeModal);
        els.estadoDetalleModal?.addEventListener('click', evt => {
            if (evt.target === els.estadoDetalleModal) closeModal();
        });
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

document.addEventListener('DOMContentLoaded', () => estadoDiario.init());
