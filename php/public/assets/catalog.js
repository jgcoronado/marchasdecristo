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

        // data-v manda cuando lo que se ve no se ordena solo (iconos, minutos).
        function valor(td) {
            if (!td) return '';
            return td.hasAttribute('data-v') ? td.getAttribute('data-v') : td.textContent.trim();
        }

        function sortByCol(th, i) {
            var type = th.getAttribute('data-type');
            var rows = Array.prototype.slice.call(tbody.querySelectorAll('tr'));
            dir[i] = !dir[i];
            rows.sort(function (a, b) {
                var x = valor(a.children[i]);
                var y = valor(b.children[i]);
                if (type === 'num') {
                    x = numDeCelda(x); y = numDeCelda(y);
                    return dir[i] ? x - y : y - x;
                }
                return dir[i] ? x.localeCompare(y, 'es') : y.localeCompare(x, 'es');
            }).forEach(function (r) { tbody.appendChild(r); });
            table.dispatchEvent(new CustomEvent('mdc:filas'));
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

    // Sin mayúsculas ni tildes: «jesus» encuentra «Jesús».
    function plano(s) {
        return s.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '');
    }

    // Filtro de filas: <input data-filter="id-tabla" data-count="id-contador" data-total="N">
    function initFilter(input) {
        var table = document.getElementById(input.getAttribute('data-filter'));
        if (!table) return;
        var tbody = table.querySelector('tbody');
        var count = document.getElementById(input.getAttribute('data-count') || '');
        var initial = count ? count.textContent : '';
        var total = parseInt(input.getAttribute('data-total') || '0', 10) || tbody.rows.length;
        input.addEventListener('input', function () {
            var q = plano(input.value.trim());
            var vis = 0;
            Array.prototype.forEach.call(tbody.querySelectorAll('tr'), function (r) {
                var hit = q === '' || plano(r.textContent).indexOf(q) !== -1;
                r.classList.toggle('hidden', !hit);
                if (hit) vis++;
            });
            if (count) count.textContent = q === '' ? initial : vis + ' de ' + total;
            table.dispatchEvent(new CustomEvent('mdc:filas'));
        });
    }

    // Tabla larga: <table data-tope="30"> enseña las primeras filas, en el orden
    // que tenga, y un «Ver las N». Al filtrar se busca en todas.
    function initTope(table) {
        var tope = parseInt(table.getAttribute('data-tope'), 10);
        var filas = table.querySelector('tbody').rows;
        if (filas.length <= tope) return;
        var p = document.createElement('p');
        p.className = 'mas';
        var b = document.createElement('button');
        b.type = 'button';
        b.className = 'ver-todas';
        b.textContent = table.getAttribute('data-tope-rotulo') || 'Ver las ' + filas.length;
        p.appendChild(b);
        table.insertAdjacentElement('afterend', p);
        function aplicar() {
            var filtrando = table.querySelector('tr.hidden, tr.dec-off') !== null;
            Array.prototype.forEach.call(filas, function (r, i) { r.classList.toggle('resto', !filtrando && i >= tope); });
            p.hidden = filtrando;
        }
        table.addEventListener('mdc:filas', aplicar);
        b.addEventListener('click', function () {
            var primera = filas[tope];
            tope = filas.length;
            aplicar();
            p.remove();
            var a = primera.querySelector('a');
            if (a) a.focus();
        });
        aplicar();
    }

    // Bloque plegado: <div class="plegado" data-plegado="Ver los 44 años">. El
    // botón lo abre del todo; el CSS solo lo esconde si hay JS.
    function initPlegado(caja) {
        var p = document.createElement('p');
        p.className = 'mas';
        var b = document.createElement('button');
        b.type = 'button';
        b.className = 'ver-todas';
        b.textContent = caja.getAttribute('data-plegado');
        p.appendChild(b);
        caja.parentNode.insertBefore(p, caja);
        b.addEventListener('click', function () {
            caja.classList.add('abierto');
            p.remove();
            var a = caja.querySelector('a');
            if (a) a.focus({ preventScroll: true });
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
    // estrenos por su década y la abre. <div data-decadas="id-tabla" data-count="id-contador">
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
                table.dispatchEvent(new CustomEvent('mdc:filas'));
                if (!count) return;
                count.textContent = on ? 'Años ' + dec + ' a ' + (parseInt(dec, 10) + 9) + ': ' + vis + ' de ' + rows.length + '. ' : initial;
                if (!on) return;
                var todas = document.createElement('button');
                todas.type = 'button';
                todas.className = 'ver-todas';
                todas.textContent = 'Ver todas';
                todas.addEventListener('click', function () { btn.click(); });
                count.appendChild(todas);
                // Las marchas están en otra pestaña: se abre.
                var panel = table.closest('.seccion');
                if (panel) document.dispatchEvent(new CustomEvent('mdc:abrir', { detail: panel.id }));
            });
        });
    }
    Array.prototype.forEach.call(document.querySelectorAll('[data-decadas]'), initDecadas);

    // Filtros de un listado: una fila con muchas opciones enseña las más
    // frecuentes y un «Ver las N» (la activa se ve siempre).
    function initFaceta(ops) {
        var MAX = 8;
        var todas = ops.querySelectorAll('a');
        if (todas.length <= MAX) return;
        var extra = Array.prototype.filter.call(todas, function (a, i) {
            return i >= MAX && !a.classList.contains('activa');
        });
        if (!extra.length) return;
        extra.forEach(function (a) { a.hidden = true; });
        var b = document.createElement('button');
        b.type = 'button';
        b.className = 'ver-todas';
        b.textContent = 'Ver las ' + todas.length;
        b.addEventListener('click', function () {
            extra.forEach(function (a) { a.hidden = false; });
            extra[0].focus();
            b.remove();
        });
        ops.appendChild(b);
    }
    Array.prototype.forEach.call(document.querySelectorAll('.faceta-ops'), initFaceta);

    // Pestañas: <nav data-pestanas> con enlaces a las secciones .seccion de la
    // página, que vienen todas en el HTML. Se enseña una cada vez. Un ancla que
    // caiga dentro de una sección (la de la URL o la de cualquier enlace de la
    // página) abre la suya.
    function initPestanas(nav) {
        var tabs = Array.prototype.slice.call(nav.querySelectorAll('a'));
        var paneles = tabs.map(function (a) { return document.getElementById(a.hash.slice(1)); });
        nav.setAttribute('role', 'tablist');
        tabs.forEach(function (a, i) {
            a.id = 'pest-' + a.hash.slice(1);
            a.setAttribute('role', 'tab');
            a.setAttribute('aria-controls', a.hash.slice(1));
            paneles[i].setAttribute('role', 'tabpanel');
            paneles[i].setAttribute('aria-labelledby', a.id);
        });

        function abrir(n) {
            tabs.forEach(function (a, i) {
                var si = i === n;
                a.classList.toggle('activa', si);
                a.setAttribute('aria-selected', si ? 'true' : 'false');
                a.tabIndex = si ? 0 : -1;
                paneles[i].classList.toggle('activa', si);
            });
            // Que la pestaña elegida se vea entera en la barra, sin mover la página.
            var a = tabs[n];
            if (a.offsetLeft < nav.scrollLeft + nav.offsetLeft) nav.scrollLeft = a.offsetLeft - nav.offsetLeft;
            else if (a.offsetLeft + a.offsetWidth > nav.offsetLeft + nav.scrollLeft + nav.clientWidth) nav.scrollLeft = a.offsetLeft + a.offsetWidth - nav.offsetLeft - nav.clientWidth;
        }

        function cualContiene(id) {
            var el = id && document.getElementById(id);
            for (var i = 0; el && i < paneles.length; i++) if (paneles[i].contains(el)) return i;
            return -1;
        }

        function irA(id, desplazar) {
            var n = cualContiene(id);
            if (n < 0) return false;
            abrir(n);
            // Una sección entera se abre con las pestañas a la vista; un punto
            // de dentro, en el propio punto.
            if (desplazar) (paneles[n].id === id ? nav : document.getElementById(id)).scrollIntoView();
            return true;
        }

        nav.addEventListener('click', function (e) {
            var n = tabs.indexOf(e.target.closest('a'));
            if (n < 0 || e.ctrlKey || e.metaKey || e.shiftKey) return;
            e.preventDefault();
            abrir(n);
            history.replaceState(null, '', tabs[n].hash);
        });
        nav.addEventListener('keydown', function (e) {
            var n = tabs.indexOf(document.activeElement);
            var visibles = tabs.filter(function (a) { return a.offsetParent; });
            var v = visibles.indexOf(tabs[n]);
            var d = e.key === 'ArrowRight' ? 1 : e.key === 'ArrowLeft' ? -1 : 0;
            if (v < 0 || !d) return;
            e.preventDefault();
            var sig = visibles[(v + d + visibles.length) % visibles.length];
            abrir(tabs.indexOf(sig));
            sig.focus();
        });
        document.addEventListener('click', function (e) {
            var a = e.target.closest && e.target.closest('a[href^="#"]');
            if (!a || nav.contains(a)) return;
            if (irA(a.hash.slice(1), true)) { e.preventDefault(); history.replaceState(null, '', a.hash); }
        });
        window.addEventListener('hashchange', function () { irA(location.hash.slice(1), true); });
        document.addEventListener('mdc:abrir', function (e) { irA(e.detail, true); });

        abrir(Math.max(0, tabs.findIndex(function (a) { return a.classList.contains('activa'); })));
        if (location.hash) irA(location.hash.slice(1), true);
    }
    Array.prototype.forEach.call(document.querySelectorAll('[data-pestanas]'), initPestanas);

    // Lupa de la cabecera (móvil): despliega el buscador del sitio. En la portada
    // lleva al suyo.
    var menu = document.querySelector('.cab-menu');
    Array.prototype.forEach.call(document.querySelectorAll('[data-abre-buscador]'), function (a) {
        a.addEventListener('click', function (e) {
            var campo = document.getElementById('site-q');
            if (!campo) return;
            e.preventDefault();
            var caja = document.getElementById('cab-buscar');
            if (caja) {
                var abierta = caja.classList.toggle('abierto');
                a.setAttribute('aria-expanded', abierta ? 'true' : 'false');
                if (!abierta) return;
            }
            if (menu) menu.open = false;
            campo.focus();
        });
    });
    // Menú y buscador ocupan el mismo sitio bajo la cabecera: abrir uno cierra el otro.
    if (menu) menu.addEventListener('toggle', function () {
        var caja = document.getElementById('cab-buscar');
        if (!menu.open || !caja || !caja.classList.contains('abierto')) return;
        caja.classList.remove('abierto');
        document.querySelector('[data-abre-buscador]').setAttribute('aria-expanded', 'false');
    });

    Array.prototype.forEach.call(document.querySelectorAll('table[data-sortable]'), initSort);
    Array.prototype.forEach.call(document.querySelectorAll('input[data-filter]'), initFilter);
    Array.prototype.forEach.call(document.querySelectorAll('table[data-tope]'), initTope);
    Array.prototype.forEach.call(document.querySelectorAll('[data-plegado]'), initPlegado);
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

        // Cuántas sugerencias hay, para lectores de pantalla.
        var aviso = document.createElement('div');
        aviso.className = 'visually-hidden';
        aviso.setAttribute('role', 'status');
        document.body.appendChild(aviso);

        function close() {
            aviso.textContent = '';
            panel.hidden = true;
            panel.replaceChildren();
            input.setAttribute('aria-expanded', 'false');
            input.removeAttribute('aria-activedescendant');
            items = []; active = -1;
        }

        function setActive(i) {
            if (active >= 0 && items[active]) {
                items[active].el.classList.remove('on');
                items[active].el.setAttribute('aria-selected', 'false');
            }
            active = i;
            if (active >= 0 && items[active]) {
                items[active].el.classList.add('on');
                items[active].el.setAttribute('aria-selected', 'true');
                input.setAttribute('aria-activedescendant', items[active].el.id);
                items[active].el.scrollIntoView({ block: 'nearest' });
            } else {
                input.removeAttribute('aria-activedescendant');
            }
        }

        function render(data) {
            panel.replaceChildren();
            items = []; active = -1;
            input.removeAttribute('aria-activedescendant');
            var grupos = (data && data.grupos) || {};
            var n = 0;
            if (data && data.corregida) {
                var nota = document.createElement('div');
                nota.className = 'ac-group';
                nota.setAttribute('role', 'presentation');
                nota.textContent = 'Resultados de «' + data.corregida + '»';
                panel.appendChild(nota);
            }
            Object.keys(grupos).forEach(function (key) {
                var g = grupos[key];
                if (!g.items || !g.items.length) return;
                var head = document.createElement('div');
                head.className = 'ac-group';
                head.setAttribute('role', 'presentation');
                head.textContent = g.etiqueta;
                panel.appendChild(head);
                g.items.forEach(function (it) {
                    var a = document.createElement('a');
                    a.className = 'ac-item';
                    a.id = 'ac-opt-' + (n++);
                    a.href = it.url;
                    a.setAttribute('role', 'option');
                    a.setAttribute('aria-selected', 'false');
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
                empty.setAttribute('role', 'presentation');
                empty.textContent = 'Sin coincidencias';
                panel.appendChild(empty);
            }
            panel.hidden = false;
            input.setAttribute('aria-expanded', 'true');
            aviso.textContent = (data && data.corregida ? 'Resultados de «' + data.corregida + '»: ' : '') + (!items.length ? 'Sin coincidencias'
                : items.length === 1 ? '1 sugerencia' : items.length + ' sugerencias');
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
        var params = [['subject', 'data-asunto'], ['body', 'data-cuerpo']].filter(function (p) { return el.getAttribute(p[1]); })
            .map(function (p) { return p[0] + '=' + encodeURIComponent(el.getAttribute(p[1]).replace(/\n/g, '\r\n')); });
        var href = 'mailto:' + dir + (params.length ? '?' + params.join('&') : '');
        if (el.tagName === 'A') {
            el.href = href;
            el.hidden = false;
        } else {
            // Si no cabe en una línea, que parta por la arroba.
            el.replaceChildren(dir.split('@')[0] + '@', document.createElement('wbr'), dir.split('@')[1]);
        }
    });

    // Compartir: botón al final de la línea de la ruta, encima del título, en
    // las páginas que lo admiten (<main data-compartir>, ver layout.php). Ahí no
    // le quita ancho al <h1>. Abre el menú de compartir del sistema (WhatsApp,
    // Telegram…); donde no existe (casi todo escritorio Firefox), copia el
    // enlace. Se comparte solo la URL: la tarjeta (og:*) ya lleva título y datos.
    var fila = document.querySelector('main[data-compartir] .ruta-fila');
    if (fila) {
        var btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'compartir';
        btn.setAttribute('aria-label', 'Compartir esta página');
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
