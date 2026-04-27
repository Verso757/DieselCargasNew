/**
 * Carga opciones CEDIS desde la API y repobla selects conocidos.
 * Emite `diesel:cedis-ready` cuando termina (éxito o fallback).
 */
(function () {
    'use strict';

    function esc(s) {
        return String(s ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    function defaultPayload() {
        const cedis = [
            { id: 0, nombre: 'Todos' },
            { id: 1, nombre: 'Mochis' },
            { id: 2, nombre: 'Guasave' },
            { id: 3, nombre: 'Culiacán' },
        ];
        return {
            success: true,
            cedis: cedis,
            cedis_sin_todos: cedis.filter(function (c) { return Number(c.id) !== 0; }),
        };
    }

    function applyPayload(data) {
        var withTodos = data.cedis || [];
        var physical = data.cedis_sin_todos || withTodos.filter(function (c) { return Number(c.id) !== 0; });
        var htmlTodos = withTodos.map(function (c) {
            return '<option value="' + esc(c.id) + '">' + esc(c.nombre) + '</option>';
        }).join('');
        var htmlPhys = physical.map(function (c) {
            return '<option value="' + esc(c.id) + '">' + esc(c.nombre) + '</option>';
        }).join('');

        function fill(id, html, isFilter) {
            var el = document.getElementById(id);
            if (!el) return;
            var prev = el.value;
            el.innerHTML = html;
            var allowed = {};
            var opts = isFilter ? withTodos : physical;
            opts.forEach(function (c) {
                allowed[String(c.id)] = true;
            });
            if (allowed[String(prev)]) {
                el.value = String(prev);
            } else if (isFilter) {
                el.value = '0';
            } else if (physical[0]) {
                el.value = String(physical[0].id);
            }
        }

        fill('cedisFilter', htmlTodos, true);
        fill('edCedis', htmlTodos, true);
        fill('unidadCedis', htmlPhys, false);
        fill('auCedis', htmlPhys, false);

        try {
            var stored = localStorage.getItem('diesel_cedis_filter');
            if (stored !== null && stored !== '') {
                ['cedisFilter', 'edCedis'].forEach(function (id) {
                    var el = document.getElementById(id);
                    if (!el) return;
                    var ok = false;
                    for (var i = 0; i < withTodos.length; i++) {
                        if (String(withTodos[i].id) === String(stored)) ok = true;
                    }
                    if (ok) el.value = String(stored);
                });
            }
        } catch (_) {}

        window.__dieselCedisDataset = { withTodos: withTodos, physical: physical };
    }

    async function go() {
        var data = defaultPayload();
        try {
            var r = await fetch('api/get_cedis_options.php', { credentials: 'same-origin', cache: 'no-store' });
            var j = await r.json();
            if (j && j.success && Array.isArray(j.cedis)) {
                data = j;
            }
        } catch (_) {
            /* fallback */
        }
        applyPayload(data);
        window.__dieselCedisReady = true;
        document.dispatchEvent(new CustomEvent('diesel:cedis-ready'));
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', go);
    } else {
        go();
    }
})();
