/* Marchas de Cristo — mejoras progresivas del catálogo (sin dependencias).
   Todo funciona sin JS; esto añade orden/filtro en tablas y el atajo "/". */
(function () {
    'use strict';

    // Orden por columna: <table data-sortable>, cabeceras con data-type="num" opcional.
    function initSort(table) {
        var tbody = table.querySelector('tbody');
        if (!tbody) return;
        var dir = {};
        var ths = Array.prototype.slice.call(table.querySelectorAll('thead th'));
        ths.forEach(function (th) {
            th.setAttribute('aria-sort', 'none');
            th.setAttribute('tabindex', '0');
        });

        // "3:45" o "1:03:45" (duración, R-02) -> segundos; si no tiene forma
        // de reloj, cae en parseFloat como antes.
        function numDeCelda(s) {
            var m = /^(?:(\d+):)?([0-5]?\d):([0-5]\d)$/.exec(s);
            if (m) return (m[1] ? parseInt(m[1], 10) * 3600 : 0) + parseInt(m[2], 10) * 60 + parseInt(m[3], 10);
            return parseFloat(s) || 0;
        }

        function sortByCol(th, i) {
            var type = th.getAttribute('data-type');
            var rows = Array.prototype.slice.call(tbody.querySelectorAll('tr'));
            dir[i] = !dir[i];
            rows.sort(function (a, b) {
                var x = (a.children[i] ? a.children[i].textContent : '').trim();
                var y = (b.children[i] ? b.children[i].textContent : '').trim();
                if (type === 'num') {
                    x = numDeCelda(x); y = numDeCelda(y);
                    return dir[i] ? x - y : y - x;
                }
                return dir[i] ? x.localeCompare(y, 'es') : y.localeCompare(x, 'es');
            }).forEach(function (r) { tbody.appendChild(r); });
            ths.forEach(function (h, j) {
                var ar = h.querySelector('.ar');
                if (j === i) {
                    h.setAttribute('aria-sort', dir[i] ? 'ascending' : 'descending');
                    if (ar) ar.textContent = dir[i] ? '↑' : '↓';
                } else {
                    h.setAttribute('aria-sort', 'none');
                    if (ar) ar.textContent = '↕';
                }
            });
        }

        ths.forEach(function (th, i) {
            th.addEventListener('click', function () { sortByCol(th, i); });
            th.addEventListener('keydown', function (e) {
                if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); sortByCol(th, i); }
            });
        });
    }

    // Filtro de filas: <input data-filter="id-tabla" data-count="id-contador" data-total="N">
    function initFilter(input) {
        var table = document.getElementById(input.getAttribute('data-filter'));
        if (!table) return;
        var tbody = table.querySelector('tbody');
        var count = document.getElementById(input.getAttribute('data-count') || '');
        var initial = count ? count.textContent : '';
        var total = parseInt(input.getAttribute('data-total') || '0', 10);
        input.addEventListener('input', function () {
            var q = input.value.trim().toLowerCase();
            var vis = 0;
            Array.prototype.forEach.call(tbody.querySelectorAll('tr'), function (r) {
                var hit = q === '' || r.textContent.toLowerCase().indexOf(q) !== -1;
                r.classList.toggle('hidden', !hit);
                if (hit) vis++;
            });
            if (count) count.textContent = q === '' ? initial : vis + ' de ' + (total || vis);
        });
    }

    // Fachada de vídeo: al pulsar, sustituye la miniatura por el iframe de
    // youtube-nocookie con autoplay. Hasta entonces no se carga nada de YouTube.
    function initYtFacade(embed) {
        var btn = embed.querySelector('.ytfacade');
        if (!btn) return;
        btn.addEventListener('click', function () {
            var id = embed.getAttribute('data-ytid');
            if (!id) return;
            var iframe = document.createElement('iframe');
            iframe.src = 'https://www.youtube-nocookie.com/embed/' + id +
                '?autoplay=1&rel=0';
            iframe.title = 'Reproductor de vídeo de YouTube';
            iframe.allow = 'accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture';
            iframe.setAttribute('allowfullscreen', '');
            embed.replaceChildren();
            embed.appendChild(iframe);
        });
    }

    // (Hubo aquí una fachada equivalente para Spotify/Deezer/Apple en la ficha
    // de marcha. Se retiró al unificar la sección "Escuchar" en una botonera:
    // el reproductor incrustado de un servicio le daba un peso visual que solo
    // reflejaba de qué columna de la BD venía el enlace.)

    // Envoltorios de tabla (.scrollx / .tableList): data-cabe si la tabla entra
    // a lo ancho (la cabecera puede quedarse fija) o data-desborda si no (sombra
    // en el borde con tabla oculta). Ver «Tablas: cabecera fija» en app.css. Se
    // vuelve a medir al cambiar de ancho (giro del móvil, desplegables).
    var scrollAnimado = window.CSS && CSS.supports && CSS.supports('animation-timeline', 'scroll()');
    function initEnvoltorio(w) {
        var t = w.querySelector(':scope > table');
        if (!t) return;
        // Ya enfocable desde la plantilla (p. ej. /datos): no se toca.
        var propio = w.hasAttribute('tabindex');
        var nombre = (function () {
            if (t.caption) return t.caption.textContent.trim();
            // El título de la sección o del desplegable que la contiene; si no
            // hay, el de la página.
            var sec = w.closest('section, details');
            var h = (sec && sec.querySelector('h2, h3, summary')) || document.querySelector('main h1');
            return h ? h.textContent.trim() : 'Tabla';
        })();

        function sombras() {
            w.classList.toggle('mas-inicio', w.scrollLeft > 1);
            w.classList.toggle('mas-fin', w.scrollLeft + w.clientWidth < w.scrollWidth - 1);
        }

        function medir() {
            if (!w.offsetParent && !t.offsetParent) return;   // plegado: ya se medirá al abrir
            var desborda = t.offsetWidth > w.clientWidth + 1;
            w.toggleAttribute('data-desborda', desborda);
            w.toggleAttribute('data-cabe', !desborda);
            if (!propio) {
                // Una región que se desplaza tiene que poder moverse con el teclado.
                if (desborda) {
                    w.setAttribute('tabindex', '0');
                    w.setAttribute('role', 'region');
                    w.setAttribute('aria-label', nombre);
                } else {
                    w.removeAttribute('tabindex');
                    w.removeAttribute('role');
                    w.removeAttribute('aria-label');
                }
            }
            if (!scrollAnimado) sombras();
        }

        if (!scrollAnimado) w.addEventListener('scroll', sombras, { passive: true });
        if (window.ResizeObserver) new ResizeObserver(medir).observe(w);
        else medir();
    }
    Array.prototype.forEach.call(document.querySelectorAll('.scrollx, .tableList'), initEnvoltorio);

    // Gráfico de décadas (ficha de banda): cada barra filtra la tabla de
    // estrenos por su década. <div data-decadas="id-tabla" data-count="id-contador">
    function initDecadas(box) {
        var table = document.getElementById(box.getAttribute('data-decadas'));
        if (!table) return;
        var count = document.getElementById(box.getAttribute('data-count') || '');
        var initial = count ? count.textContent : '';
        var btns = box.querySelectorAll('button[data-dec]');
        var rows = table.querySelectorAll('tbody tr');
        Array.prototype.forEach.call(btns, function (btn) {
            btn.addEventListener('click', function () {
                var on = btn.getAttribute('aria-pressed') !== 'true';
                var dec = btn.getAttribute('data-dec');
                var vis = 0;
                Array.prototype.forEach.call(btns, function (b) { b.setAttribute('aria-pressed', b === btn && on ? 'true' : 'false'); });
                box.classList.toggle('filtrando', on);
                Array.prototype.forEach.call(rows, function (r) {
                    var hit = !on || r.getAttribute('data-dec') === dec;
                    r.classList.toggle('dec-off', !hit);
                    if (hit) vis++;
                });
                if (count) count.textContent = on ? vis + ' de ' + rows.length + ' · años ' + dec.slice(2) : initial;
                var det = table.closest('details');
                if (det && on) det.open = true;
            });
        });
    }
    Array.prototype.forEach.call(document.querySelectorAll('[data-decadas]'), initDecadas);

    // Filtros («Refinar por»). En móvil arrancan plegados, salvo que ya haya uno
    // activo; y un grupo con muchas opciones enseña las más frecuentes y un
    // «ver todas» (las activas se ven siempre).
    function initFacetas(det) {
        var movil = window.matchMedia && window.matchMedia('(max-width: 639px)').matches;
        if (movil && !det.querySelector('a.fopt.on')) det.removeAttribute('open');
        var MAX = 8;
        Array.prototype.forEach.call(det.querySelectorAll('.fgroup'), function (g) {
            var opts = g.querySelectorAll('a.fopt');
            if (opts.length <= MAX + 2) return;
            var extra = [];
            Array.prototype.forEach.call(opts, function (a, i) {
                if (i >= MAX && !a.classList.contains('on')) { a.hidden = true; extra.push(a); }
            });
            if (!extra.length) return;
            var b = document.createElement('button');
            b.type = 'button'; b.className = 'fmas'; b.setAttribute('aria-expanded', 'false');
            b.textContent = 'ver todas (' + opts.length + ')';
            b.addEventListener('click', function () {
                var abrir = b.getAttribute('aria-expanded') !== 'true';
                extra.forEach(function (a) { a.hidden = !abrir; });
                b.setAttribute('aria-expanded', abrir ? 'true' : 'false');
                b.textContent = abrir ? 'ver menos' : 'ver todas (' + opts.length + ')';
            });
            g.appendChild(b);
        });
    }
    Array.prototype.forEach.call(document.querySelectorAll('.facet-rail-toggle'), initFacetas);

    Array.prototype.forEach.call(document.querySelectorAll('table[data-sortable]'), initSort);
    Array.prototype.forEach.call(document.querySelectorAll('input[data-filter]'), initFilter);
    Array.prototype.forEach.call(document.querySelectorAll('.ytembed[data-ytid]'), initYtFacade);

    // Autocompletado global (M3): desplegable en vivo contra /api/buscar.
    // Mejora progresiva — sin JS, el formulario envía a /buscar igualmente.
    function initAutocomplete(input) {
        var panel = document.getElementById('site-ac');
        if (!panel) return;
        var items = [];   // [{ url, el }]
        var active = -1;
        var timer = null;
        var lastQ = '';

        function close() {
            panel.hidden = true;
            panel.replaceChildren();
            input.setAttribute('aria-expanded', 'false');
            input.removeAttribute('aria-activedescendant');
            items = []; active = -1;
        }

        function setActive(i) {
            if (active >= 0 && items[active]) items[active].el.classList.remove('on');
            active = i;
            if (active >= 0 && items[active]) {
                items[active].el.classList.add('on');
                input.setAttribute('aria-activedescendant', items[active].el.id);
                items[active].el.scrollIntoView({ block: 'nearest' });
            } else {
                input.removeAttribute('aria-activedescendant');
            }
        }

        function render(data) {
            panel.replaceChildren();
            items = []; active = -1;
            var grupos = (data && data.grupos) || {};
            var n = 0;
            Object.keys(grupos).forEach(function (key) {
                var g = grupos[key];
                if (!g.items || !g.items.length) return;
                var head = document.createElement('div');
                head.className = 'ac-group';
                head.textContent = g.etiqueta;
                panel.appendChild(head);
                g.items.forEach(function (it) {
                    var a = document.createElement('a');
                    a.className = 'ac-item';
                    a.id = 'ac-opt-' + (n++);
                    a.href = it.url;
                    a.setAttribute('role', 'option');
                    var t = document.createElement('span');
                    t.className = 'ac-title';
                    t.textContent = it.titulo;
                    a.appendChild(t);
                    if (it.sub) {
                        var s = document.createElement('span');
                        s.className = 'ac-sub';
                        s.textContent = it.sub;
                        a.appendChild(s);
                    }
                    // mousedown (antes del blur del input) para no perder el clic.
                    a.addEventListener('mousedown', function (e) {
                        e.preventDefault();
                        window.location.href = it.url;
                    });
                    panel.appendChild(a);
                    items.push({ url: it.url, el: a });
                });
            });
            if (!items.length) {
                var empty = document.createElement('div');
                empty.className = 'ac-empty';
                empty.textContent = 'Sin coincidencias';
                panel.appendChild(empty);
            }
            panel.hidden = false;
            input.setAttribute('aria-expanded', 'true');
        }

        function fetchNow(query) {
            fetch('/api/buscar?q=' + encodeURIComponent(query), { headers: { 'Accept': 'application/json' } })
                .then(function (r) { return r.ok ? r.json() : null; })
                .then(function (data) {
                    if (!data || input.value.trim() !== query) return; // respuesta obsoleta
                    render(data);
                })
                .catch(function () { /* silencio: el submit a /buscar sigue funcionando */ });
        }

        input.addEventListener('input', function () {
            var query = input.value.trim();
            if (query === lastQ) return;
            lastQ = query;
            if (timer) clearTimeout(timer);
            if (query.length < 2) { close(); return; }
            timer = setTimeout(function () { fetchNow(query); }, 150);
        });

        input.addEventListener('keydown', function (e) {
            if (panel.hidden) return;
            if (e.key === 'ArrowDown') { e.preventDefault(); setActive(active + 1 >= items.length ? 0 : active + 1); }
            else if (e.key === 'ArrowUp') { e.preventDefault(); setActive(active - 1 < 0 ? items.length - 1 : active - 1); }
            else if (e.key === 'Enter') {
                if (active >= 0 && items[active]) { e.preventDefault(); window.location.href = items[active].url; }
                // sin opción activa → el formulario envía a /buscar
            } else if (e.key === 'Escape') { close(); }
        });

        input.addEventListener('blur', function () { setTimeout(close, 120); });
    }

    // "/" salta al buscador del catálogo (salvo que ya se esté escribiendo).
    var q = document.getElementById('site-q');
    if (q) {
        document.addEventListener('keydown', function (e) {
            var tag = document.activeElement ? document.activeElement.tagName : '';
            if (e.key === '/' && !/^(INPUT|TEXTAREA|SELECT)$/.test(tag)) {
                e.preventDefault();
                q.focus();
            }
        });
        initAutocomplete(q);
    }

    // Correo ofuscado (/contacto): el HTML trae usuario y dominio invertidos en
    // data-u/data-d para que los recolectores no encuentren la dirección; aquí
    // se recompone y se convierte en mailto.
    Array.prototype.forEach.call(document.querySelectorAll('[data-correo]'), function (el) {
        var rev = function (s) { return (s || '').split('').reverse().join(''); };
        var dir = rev(el.getAttribute('data-u')) + '@' + rev(el.getAttribute('data-d'));
        var href = 'mailto:' + dir + (el.getAttribute('data-asunto') ? '?subject=' + encodeURIComponent(el.getAttribute('data-asunto')) : '');
        if (el.tagName === 'A') {
            el.href = href;
            el.hidden = false;
        } else {
            el.textContent = dir;
        }
    });

    // Compartir: botón junto al <h1> de las páginas que lo admiten (<main
    // data-compartir>, ver layout.php). Abre el menú de compartir del sistema
    // (WhatsApp, Telegram…); donde no existe (casi todo escritorio Firefox),
    // copia el enlace. Se comparte solo la URL: la tarjeta (og:*) ya lleva
    // título y datos.
    var mainEl = document.getElementById('main-content');
    var h1 = mainEl && mainEl.hasAttribute('data-compartir') ? mainEl.querySelector('h1') : null;
    if (h1) {
        var fila = document.createElement('div');
        fila.className = 'h1-compartir';
        h1.parentNode.insertBefore(fila, h1);
        fila.appendChild(h1);

        var btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'compartir';
        btn.setAttribute('aria-label', 'Compartir');
        btn.title = 'Compartir';
        btn.innerHTML = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="18" cy="5" r="3"/><circle cx="6" cy="12" r="3"/><circle cx="18" cy="19" r="3"/><path d="M8.6 13.5l6.8 4M15.4 6.5l-6.8 4"/></svg>';
        var aviso = document.createElement('span');
        aviso.className = 'compartir-aviso';
        aviso.setAttribute('role', 'status');
        fila.appendChild(btn);
        fila.appendChild(aviso);

        var avisar = function (txt) {
            aviso.textContent = txt;
            setTimeout(function () { aviso.textContent = ''; }, 2500);
        };
        var copiar = function (url) {
            if (navigator.clipboard && navigator.clipboard.writeText) {
                return navigator.clipboard.writeText(url);
            }
            var ta = document.createElement('textarea');
            ta.value = url;
            ta.setAttribute('readonly', '');
            ta.style.position = 'fixed';
            ta.style.opacity = '0';
            document.body.appendChild(ta);
            ta.select();
            var ok = document.execCommand('copy');
            document.body.removeChild(ta);
            return ok ? Promise.resolve() : Promise.reject();
        };

        var copiarYAvisar = function (url) {
            copiar(url).then(
                function () { avisar('Enlace copiado'); },
                function () { avisar('No se pudo copiar el enlace'); }
            );
        };

        btn.addEventListener('click', function () {
            var url = location.href.split('#')[0];
            if (!navigator.share) { copiarYAvisar(url); return; }
            navigator.share({ url: url }).catch(function (err) {
                // AbortError = el usuario cerró el menú: no es un fallo.
                if (!err || err.name !== 'AbortError') copiarYAvisar(url);
            });
        });
    }
})();
