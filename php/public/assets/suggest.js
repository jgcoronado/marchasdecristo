/* Desplegable de sugerencias del panel: un único componente para todos los
   buscadores «teclear → consultar → elegir de la lista». Sin dependencias.

   Sigue el patrón combobox de ARIA con aria-activedescendant: el foco no sale
   nunca del campo; las flechas mueven la opción activa, Intro la elige, Escape
   cierra. Las opciones son role="option" dentro de un role="listbox" (el
   .suggest de siempre) y un aviso educado dice cuántas hay.

   Uso:
     Sugerencias.conectar({
       input, panel,                 // el campo y su <div class="suggest">
       buscar: (q, signal) => [...], // array o promesa de array (vacío = cerrar)
       pintar: (item) => 'texto' | Node,
       elegir: (item) => { ... },    // el panel ya se cierra solo
       clase:  (item) => 'suggest-item-add',   // opcional, clase extra
       min: 3,                       // caracteres para consultar (def. 1)
       espera: 200,                  // ms de pausa al teclear (def. 200)
       abrirAlEnfocar: false,        // consultar también al entrar al campo
     });
   Devuelve { cerrar, actualizar }. Llamarlo dos veces sobre el mismo campo
   devuelve la instancia ya creada. */
(function () {
    'use strict';

    var instancias = new WeakMap();
    var nOpcion = 0;
    var nPanel = 0;

    // Un solo aviso «polite» para toda la página (guía de accesibilidad:
    // centralizar las regiones vivas y no anunciar a cada tecla).
    var aviso = null;
    var avisoTimer = null;
    function anunciar(texto) {
        if (!aviso) {
            aviso = document.createElement('div');
            aviso.className = 'visually-hidden';
            aviso.setAttribute('role', 'status');
            document.body.appendChild(aviso);
        }
        clearTimeout(avisoTimer);
        avisoTimer = setTimeout(function () { aviso.textContent = texto; }, 500);
    }

    function conectar(o) {
        var input = o.input;
        var panel = o.panel;
        if (!input || !panel) return null;
        if (instancias.has(input)) return instancias.get(input);

        var min = o.min === undefined ? 1 : o.min;
        var espera = o.espera === undefined ? 200 : o.espera;
        var items = [];     // [{ item, el }]
        var activa = -1;
        var timer = null;
        var ctrl = null;
        var turno = 0;      // descarta respuestas que llegan tarde

        if (!panel.id) panel.id = 'sugerencias-' + (++nPanel);
        panel.setAttribute('role', 'listbox');
        if (!panel.hasAttribute('aria-label')) panel.setAttribute('aria-label', 'Sugerencias');
        input.setAttribute('role', 'combobox');
        input.setAttribute('aria-autocomplete', 'list');
        input.setAttribute('aria-controls', panel.id);
        input.setAttribute('aria-expanded', 'false');
        input.setAttribute('autocomplete', 'off');

        function cerrar() {
            clearTimeout(timer);
            turno++;
            if (ctrl) { ctrl.abort(); ctrl = null; }
            panel.hidden = true;
            panel.replaceChildren();
            items = [];
            activa = -1;
            input.setAttribute('aria-expanded', 'false');
            input.removeAttribute('aria-activedescendant');
        }

        function marcar(i) {
            if (activa >= 0 && items[activa]) {
                items[activa].el.classList.remove('is-on');
                items[activa].el.setAttribute('aria-selected', 'false');
            }
            activa = i;
            if (activa >= 0 && items[activa]) {
                var el = items[activa].el;
                el.classList.add('is-on');
                el.setAttribute('aria-selected', 'true');
                input.setAttribute('aria-activedescendant', el.id);
                el.scrollIntoView({ block: 'nearest' });
            } else {
                input.removeAttribute('aria-activedescendant');
            }
        }

        function elegir(i) {
            var it = items[i];
            if (!it) return;
            cerrar();
            if (o.elegir) o.elegir(it.item);
        }

        function pintar(lista) {
            panel.replaceChildren();
            items = [];
            activa = -1;
            input.removeAttribute('aria-activedescendant');
            lista.forEach(function (item, i) {
                var el = document.createElement('div');
                el.id = 'sugerencia-' + (++nOpcion);
                el.className = 'suggest-item' + (o.clase && o.clase(item) ? ' ' + o.clase(item) : '');
                el.setAttribute('role', 'option');
                el.setAttribute('aria-selected', 'false');
                var contenido = o.pintar ? o.pintar(item) : String(item);
                if (typeof contenido === 'string') el.textContent = contenido;
                else el.appendChild(contenido);
                el.addEventListener('click', function () { elegir(i); });
                panel.appendChild(el);
                items.push({ item: item, el: el });
            });
            if (!items.length) { cerrar(); return; }
            panel.hidden = false;
            input.setAttribute('aria-expanded', 'true');
            anunciar(items.length === 1 ? '1 sugerencia' : items.length + ' sugerencias');
        }

        function actualizar(ms) {
            var q = input.value.trim();
            clearTimeout(timer);
            if (q.length < min) { cerrar(); return; }
            var mio = ++turno;
            timer = setTimeout(function () {
                if (ctrl) ctrl.abort();
                ctrl = typeof AbortController === 'function' ? new AbortController() : null;
                Promise.resolve(o.buscar(q, ctrl ? ctrl.signal : undefined))
                    .then(function (lista) {
                        if (mio !== turno) return;   // se siguió escribiendo
                        pintar(Array.isArray(lista) ? lista : []);
                    })
                    .catch(function () { /* abortado o red: se deja como estaba */ });
            }, ms === undefined ? espera : ms);
        }

        input.addEventListener('input', function () { actualizar(); });
        if (o.abrirAlEnfocar) input.addEventListener('focus', function () { actualizar(0); });
        input.addEventListener('blur', cerrar);
        // Pulsar en la lista no debe quitar el foco al campo: el blur cerraría
        // el panel antes de que llegase el clic.
        panel.addEventListener('mousedown', function (e) { e.preventDefault(); });

        input.addEventListener('keydown', function (e) {
            if (e.isComposing) return;   // Intro de un IME no elige nada
            if (panel.hidden) {
                if (e.key === 'ArrowDown' && input.value.trim().length >= min) {
                    e.preventDefault();
                    actualizar(0);
                }
                return;
            }
            if (e.key === 'ArrowDown') {
                e.preventDefault();
                marcar(activa + 1 >= items.length ? 0 : activa + 1);
            } else if (e.key === 'ArrowUp') {
                e.preventDefault();
                marcar(activa - 1 < 0 ? items.length - 1 : activa - 1);
            } else if (e.key === 'Enter' && activa >= 0) {
                e.preventDefault();
                elegir(activa);
            } else if (e.key === 'Escape') {
                // Que Escape cierre la lista y no, además, el <dialog> que la contenga.
                e.preventDefault();
                e.stopPropagation();
                cerrar();
            }
        });

        var api = { cerrar: cerrar, actualizar: actualizar };
        instancias.set(input, api);
        return api;
    }

    /** Consulta GET a un endpoint del panel que responde { data: [...] }. */
    function api(url) {
        return function (q, signal) {
            return fetch(url + encodeURIComponent(q), { signal: signal, credentials: 'same-origin' })
                .then(function (r) { return r.json(); })
                .then(function (d) { return Array.isArray(d.data) ? d.data : []; });
        };
    }

    /** Opción en dos niveles: título en negrita y una línea gris debajo. */
    function linea(titulo, meta) {
        var f = document.createDocumentFragment();
        var t = document.createElement('strong');
        t.textContent = titulo;
        f.appendChild(t);
        if (meta) {
            var m = document.createElement('span');
            m.className = 'suggest-meta';
            m.textContent = meta;
            f.appendChild(m);
        }
        return f;
    }

    window.Sugerencias = { conectar: conectar, api: api, linea: linea };
})();
