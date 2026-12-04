/* Autocomplete de autores para el formulario de marcha (JS mínimo, sin dependencias). */
(function () {
    const box = document.getElementById('autoresBox');
    const search = document.getElementById('autorSearch');
    const suggest = document.getElementById('autorSuggest');
    if (!box || !search || !suggest) return;

    const selectedIds = () =>
        Array.from(box.querySelectorAll('input[name="autoresIds[]"]')).map((i) => i.value);

    function addChip(id, label) {
        if (selectedIds().includes(String(id))) return;
        const chip = document.createElement('span');
        chip.className = 'chip';
        chip.dataset.id = id;
        const hidden = document.createElement('input');
        hidden.type = 'hidden';
        hidden.name = 'autoresIds[]';
        hidden.value = id;
        const span = document.createElement('span');
        span.textContent = label;
        const x = document.createElement('button');
        x.type = 'button';
        x.className = 'chip-x';
        x.setAttribute('aria-label', 'Quitar');
        x.textContent = '×';
        chip.append(hidden, span, x);
        box.appendChild(chip);
        triggerDuplicateCheck();
    }

    box.addEventListener('click', (e) => {
        if (e.target.classList.contains('chip-x')) {
            e.target.closest('.chip').remove();
            triggerDuplicateCheck();
        }
    });

    // API pública mínima para que otras páginas (p.ej. revisión de ingesta)
    // puedan añadir un autor ya conocido sin pasar por el cuadro de búsqueda.
    window.AutorAutocomplete = { addChip, selectedIds };

    function closeSuggest() { suggest.hidden = true; suggest.replaceChildren(); }

    let timer, controller;
    search.addEventListener('input', () => {
        const q = search.value.trim();
        clearTimeout(timer);
        if (q.length < 3) { closeSuggest(); return; }
        timer = setTimeout(async () => {
            if (controller) controller.abort();
            controller = new AbortController();
            try {
                const res = await fetch('/api/autor/fastSearch?nombre=' + encodeURIComponent(q),
                    { signal: controller.signal, credentials: 'same-origin' });
                const data = await res.json();
                const rows = Array.isArray(data.data) ? data.data : [];
                const sel = selectedIds();
                const items = rows.filter((r) => !sel.includes(String(r.ID_AUTOR)));
                if (!items.length) { closeSuggest(); return; }
                suggest.replaceChildren();
                items.forEach((r) => {
                    const label = r.NOMBRE_COMPLETO || ((r.APELLIDOS || '') + ' ' + (r.NOMBRE || '')).trim();
                    const b = document.createElement('button');
                    b.type = 'button';
                    b.className = 'suggest-item';
                    b.textContent = label;
                    b.addEventListener('click', () => {
                        clearTimeout(timer);
                        if (controller) { controller.abort(); controller = null; }
                        addChip(r.ID_AUTOR, label);
                        search.value = '';
                        closeSuggest();
                        search.focus();
                    });
                    suggest.appendChild(b);
                });
                suggest.hidden = false;
            } catch (e) { /* abortado o red: ignorar */ }
        }, 200);
    });

    document.addEventListener('mousedown', (e) => {
        if (!suggest.contains(e.target) && e.target !== search) closeSuggest();
    });
})();

/* Selector en cascada provincia → localidad (MunicipioRepo: catálogo cerrado,
   una localidad pertenece siempre a una única provincia). Se instancia sobre
   cualquier <select data-municipio-provincia> + <input data-municipio-localidad>
   que compartan contenedor — puede haber varios en la misma página. Si lo que
   se escribe no está en el catálogo, se ofrece añadirlo (admin: de alta en el
   momento; editor: se usa tal cual, viaja dentro de su propuesta y el admin lo
   da de alta al revisarla, con el mismo endpoint). */
(function () {
    function closeSuggest(el) { el.hidden = true; el.replaceChildren(); }

    function initMunicipioPicker(root) {
        const provSel = root.querySelector('[data-municipio-provincia]');
        const locInput = root.querySelector('[data-municipio-localidad]');
        const suggest = root.querySelector('[data-municipio-suggest]');
        if (!provSel || !locInput || !suggest) return;
        const isAdmin = root.dataset.municipioAdmin === '1';
        const csrf = root.dataset.municipioCsrf || '';

        function syncDisabled() {
            const hay = provSel.value.trim() !== '';
            locInput.disabled = !hay;
            locInput.placeholder = hay ? 'Escribe para buscar…' : 'Elige antes la provincia';
        }
        syncDisabled();

        // ✕ dentro del campo: vacía la localidad sin tocar la provincia.
        const clearBtn = root.querySelector('[data-municipio-clear]');
        function syncClear() { if (clearBtn) clearBtn.hidden = locInput.value === ''; }
        if (clearBtn) {
            clearBtn.addEventListener('click', () => {
                locInput.value = '';
                closeSuggest(suggest);
                syncClear();
                locInput.dispatchEvent(new Event('change', { bubbles: true }));
                if (!locInput.disabled) locInput.focus();
            });
            locInput.addEventListener('input', syncClear);
            new MutationObserver(syncClear).observe(locInput, { attributes: true, attributeFilter: ['value'] });
        }
        syncClear();

        provSel.addEventListener('change', () => {
            locInput.value = '';
            syncClear();
            syncDisabled();
            closeSuggest(suggest);
        });

        function addItem(text, cls, onClick) {
            const b = document.createElement('button');
            b.type = 'button';
            b.className = cls;
            b.textContent = text;
            b.addEventListener('click', onClick);
            suggest.appendChild(b);
        }

        async function crearYUsar(provincia, nombre) {
            try {
                const body = new URLSearchParams({ provincia, nombre, _csrf: csrf });
                const res = await fetch('/dashboard/municipio/add', {
                    method: 'POST', credentials: 'same-origin', body,
                });
                const data = await res.json();
                if (data.code !== 'CREATED') { alert('No se pudo añadir: ' + data.code); return; }
                locInput.value = nombre; syncClear();
            } catch (_) { alert('No se pudo añadir: error de red'); }
            closeSuggest(suggest);
            locInput.focus();
        }

        let timer, ctrl;
        locInput.addEventListener('input', () => {
            const provincia = provSel.value.trim();
            const q = locInput.value.trim();
            clearTimeout(timer);
            if (!provincia || q.length < 2) { closeSuggest(suggest); return; }
            timer = setTimeout(async () => {
                if (ctrl) ctrl.abort();
                ctrl = new AbortController();
                try {
                    const res = await fetch(
                        '/api/municipio/fastSearch?provincia=' + encodeURIComponent(provincia) + '&q=' + encodeURIComponent(q),
                        { signal: ctrl.signal, credentials: 'same-origin' }
                    );
                    const data = await res.json();
                    const items = Array.isArray(data.data) ? data.data : [];
                    suggest.replaceChildren();
                    const hayExacta = items.some((v) => v.toLowerCase() === q.toLowerCase());
                    items.forEach((val) => {
                        addItem(val, 'suggest-item', () => {
                            locInput.value = val; syncClear();
                            closeSuggest(suggest);
                            locInput.focus();
                        });
                    });
                    if (!hayExacta) {
                        addItem(
                            isAdmin ? '+ Añadir «' + q + '» a ' + provincia : 'Usar «' + q + '» (se propondrá al administrador)',
                            'suggest-item suggest-item-add',
                            () => { isAdmin ? crearYUsar(provincia, q) : (locInput.value = q, syncClear(), closeSuggest(suggest)); }
                        );
                    }
                    if (!items.length && hayExacta) { closeSuggest(suggest); return; }
                    suggest.hidden = false;
                } catch (_) { /* abortado */ }
            }, 200);
        });

        document.addEventListener('mousedown', (e) => {
            if (!suggest.contains(e.target) && e.target !== locInput) closeSuggest(suggest);
        });

        // API pública mínima: rellenar el par desde otro widget (p.ej. al elegir
        // una dedicatoria ya existente en la revisión de ingesta) sin pasar por
        // el buscador — dispara 'change' para que syncDisabled() se aplique.
        root.municipioSetValue = function (provincia, nombre) {
            if (provincia) {
                provSel.value = provincia;
                provSel.dispatchEvent(new Event('change'));
            }
            if (nombre) locInput.value = nombre;
            syncClear();
        };
    }

    document.querySelectorAll('[data-municipio-picker]').forEach(initMunicipioPicker);
})();

/* Autocomplete de banda de estreno (single-select) en el formulario de marcha. */
(function () {
    const hidden  = document.getElementById('BANDA_ESTRENO');
    const search  = document.getElementById('bandaEstrenoSearch');
    const suggest = document.getElementById('bandaEstrenoSuggest');
    const clear   = document.getElementById('bandaEstrenoClear');
    if (!hidden || !search || !suggest) return;

    function close() { suggest.hidden = true; suggest.replaceChildren(); }

    // El estilo de la marcha se deduce del tipo de banda, que va como prefijo
    // del nombre breve: «AM …» → AM, «BCT …» → CCTT.
    const estiloSel = document.getElementById('ESTILO');
    const ESTILO_POR_PREFIJO = { AM: 'AM', BCT: 'CCTT' };

    function setChosen(id, label, nombreBreve) {
        hidden.value = id;
        search.value = label + ' (#' + id + ')';
        const estilo = ESTILO_POR_PREFIJO[String(nombreBreve || '').split(' ')[0]];
        if (estiloSel && estilo) estiloSel.value = estilo;
        close();
        search.focus();
        if (window.triggerDuplicateCheck) window.triggerDuplicateCheck();
    }

    if (clear) {
        clear.addEventListener('click', () => {
            hidden.value = '';
            search.value = '';
            close();
            if (window.triggerDuplicateCheck) window.triggerDuplicateCheck();
        });
    }

    let timer, ctrl;
    search.addEventListener('input', () => {
        const q = search.value.trim();
        // Si el usuario borra el campo, limpiar el hidden también.
        if (q === '') hidden.value = '';
        clearTimeout(timer);
        if (q.length < 3) { close(); return; }
        timer = setTimeout(async () => {
            if (ctrl) ctrl.abort();
            ctrl = new AbortController();
            try {
                const res = await fetch('/api/banda/fastSearch?q=' + encodeURIComponent(q),
                    { signal: ctrl.signal, credentials: 'same-origin' });
                const data = await res.json();
                const rows = Array.isArray(data.data) ? data.data : [];
                if (!rows.length) { close(); return; }
                suggest.replaceChildren();
                rows.forEach((r) => {
                    const label = r.LABEL || ('#' + r.ID_BANDA);
                    const b = document.createElement('button');
                    b.type = 'button';
                    b.className = 'suggest-item';
                    b.textContent = label;
                    b.addEventListener('click', () => setChosen(r.ID_BANDA, label, r.NOMBRE_BREVE));
                    suggest.appendChild(b);
                });
                suggest.hidden = false;
            } catch (_) { /* abortado */ }
        }, 200);
    });

    document.addEventListener('mousedown', (e) => {
        if (!suggest.contains(e.target) && e.target !== search) close();
    });
})();

/* Dedicatoria del formulario de marcha: al escribir «hdad» se despliegan las
   hermandades de la Semana Santa de la localidad elegida (lo que siga a «hdad»
   filtra la lista). Elegir una deja «Hdad <nombre>», el formato del catálogo;
   cualquier otro texto se guarda tal cual. */
(function () {
    const input   = document.getElementById('DEDICATORIA');
    const suggest = document.getElementById('dedicatoriaSuggest');
    const locInput = document.getElementById('LOCALIDAD');
    if (!input || !suggest || !locInput) return;

    function close() { suggest.hidden = true; suggest.replaceChildren(); }
    const noAcc = (s) => s.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase();

    const cache = {};
    async function hermandades(localidad) {
        if (!cache[localidad]) {
            cache[localidad] = fetch('/api/hermandad/porLocalidad?localidad=' + encodeURIComponent(localidad),
                { credentials: 'same-origin' })
                .then((res) => res.json())
                .then((data) => (Array.isArray(data.data) ? data.data : []))
                .catch(() => { delete cache[localidad]; return []; });
        }
        return cache[localidad];
    }

    input.addEventListener('input', async () => {
        const m = input.value.match(/^\s*hdad\.?\s*(.*)$/i);
        const localidad = locInput.value.trim();
        if (!m || localidad === '') { close(); return; }
        const filtro = noAcc(m[1].trim());
        const valorPedido = input.value;
        const nombres = (await hermandades(localidad)).filter((n) => noAcc(n).includes(filtro));
        if (input.value !== valorPedido) return; // se siguió escribiendo
        if (!nombres.length) { close(); return; }
        suggest.replaceChildren();
        nombres.forEach((n) => {
            const b = document.createElement('button');
            b.type = 'button';
            b.className = 'suggest-item';
            b.textContent = n;
            b.addEventListener('click', () => {
                input.value = 'Hdad ' + n;
                close();
                input.focus();
            });
            suggest.appendChild(b);
        });
        suggest.hidden = false;
    });

    document.addEventListener('mousedown', (e) => {
        if (!suggest.contains(e.target) && e.target !== input) close();
    });
})();

/* Comprobación de duplicados: avisa si ya existe una marcha con título similar
   (≥ 80 % con un autor común, o ≥ 90 % en la misma banda de estreno; criterio en
   AdminRepo::posiblesDuplicadosMarcha). Se dispara al cambiar el título, los
   autores o la banda de estreno. En la revisión de ingesta, además, muestra la
   casilla de confirmación sin la que el servidor no deja crear la marcha. */
(function () {
    const tituloInput = document.getElementById('TITULO');
    const alert = document.getElementById('duplicateAlert');
    if (!tituloInput || !alert) return;

    const excludeId = (typeof window._marchaExcludeId !== 'undefined') ? window._marchaExcludeId : 0;
    const bandaInput = document.getElementById('BANDA_ESTRENO');
    const confirmar = document.getElementById('confirmarNoDuplicado');
    // Si el servidor ya avisó al pintar la página, la casilla se queda visible.
    const confirmarInicial = confirmar ? !confirmar.hidden : false;

    function getAutorIds() {
        return Array.from(document.querySelectorAll('input[name="autoresIds[]"]')).map((i) => i.value);
    }

    function mostrar(hayHits) {
        alert.hidden = !hayHits;
        if (confirmar) confirmar.hidden = !(hayHits || confirmarInicial);
    }

    let timer, ctrl;

    function triggerCheck() {
        const titulo = tituloInput.value.trim();
        const ids = getAutorIds();
        const banda = bandaInput ? String(bandaInput.value || '').trim() : '';
        clearTimeout(timer);
        mostrar(false);
        if (titulo.length < 3 || (ids.length === 0 && !(Number(banda) > 0))) return;
        timer = setTimeout(async () => {
            if (ctrl) ctrl.abort();
            ctrl = new AbortController();
            try {
                const params = new URLSearchParams({ titulo, excludeId });
                ids.forEach((id) => params.append('autorIds[]', id));
                if (Number(banda) > 0) params.set('banda', banda);
                const res = await fetch('/api/marcha/checkDuplicate?' + params.toString(),
                    { signal: ctrl.signal, credentials: 'same-origin' });
                const data = await res.json();
                const hits = Array.isArray(data.data) ? data.data : [];
                if (!hits.length) { mostrar(false); return; }
                const links = hits.map((h) =>
                    '<a href="/dashboard/marcha/' + h.ID_MARCHA + '" target="_blank">' +
                    escHtml(h.TITULO) + ' (M-' + h.ID_MARCHA +
                    (h.FECHA ? ', ' + h.FECHA : '') + (h.BANDA ? ', ' + escHtml(h.BANDA) : '') +
                    ', ' + Math.round(h.sim * 100) + '% similitud, ' + escHtml(h.motivo || '') + ')</a>'
                ).join('; ');
                alert.innerHTML = '⚠️ Posible duplicado — ya existe una marcha similar: ' + links + '. Revísala antes de continuar.';
                mostrar(true);
            } catch (_) { /* abortado o red */ }
        }, 400);
    }

    function escHtml(s) {
        return String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }

    tituloInput.addEventListener('input', triggerCheck);
    // En la ingesta la banda es un campo numérico editable; en el formulario de
    // marcha es un hidden que rellena su autocompletado (llama a triggerDuplicateCheck).
    if (bandaInput && bandaInput.type !== 'hidden') bandaInput.addEventListener('input', triggerCheck);

    // Se llama también desde el bloque de autores al añadir/quitar chips.
    window.triggerDuplicateCheck = triggerCheck;
})();

/* Autocomplete de banda (single-select) en el formulario de alta de contrato
   (temporada, N-04). Mismo patrón que el selector de banda de estreno, con
   un "Seleccionada:" aparte en vez de escribir la elección en el buscador
   (igual que banda-relaciones.js). */
(function () {
    const search  = document.getElementById('contratoBandaSearch');
    const hidden  = document.getElementById('ID_BANDA');
    const suggest = document.getElementById('contratoBandaSuggest');
    const chosen  = document.getElementById('contratoBandaChosen');
    if (!search || !hidden || !suggest) return;

    function close() { suggest.hidden = true; suggest.replaceChildren(); }

    function setChosen(id, label) {
        hidden.value = id;
        if (chosen) chosen.textContent = label + ' (#' + id + ')';
        search.value = '';
        close();
        search.focus();
    }

    let timer, ctrl;
    search.addEventListener('input', () => {
        const q = search.value.trim();
        if (q === '') hidden.value = '';
        clearTimeout(timer);
        if (q.length < 3) { close(); return; }
        timer = setTimeout(async () => {
            if (ctrl) ctrl.abort();
            ctrl = new AbortController();
            try {
                const res = await fetch('/api/banda/fastSearch?q=' + encodeURIComponent(q),
                    { signal: ctrl.signal, credentials: 'same-origin' });
                const data = await res.json();
                const rows = Array.isArray(data.data) ? data.data : [];
                if (!rows.length) { close(); return; }
                suggest.replaceChildren();
                rows.forEach((r) => {
                    const label = r.LABEL || ('#' + r.ID_BANDA);
                    const b = document.createElement('button');
                    b.type = 'button';
                    b.className = 'suggest-item';
                    b.textContent = label;
                    b.addEventListener('click', () => setChosen(r.ID_BANDA, label));
                    suggest.appendChild(b);
                });
                suggest.hidden = false;
            } catch (_) { /* abortado */ }
        }, 200);
    });

    document.addEventListener('mousedown', (e) => {
        if (!suggest.contains(e.target) && e.target !== search) close();
    });
})();
/* Edición inline de la banda de un contrato de temporada (N-04/N-05): la
   celda "Banda" alterna entre el enlace fijo y un formulario con el mismo
   autocompletado que el alta, para corregir un error de banda sin borrar y
   recrear el contrato (que perdería ID_CONTRATO y el orden de alta que usa
   Repo::temporada). Delegado sobre la tabla porque hay una fila por
   contrato — puede haber cientos.*/
(function () {
    const table = document.querySelector('[data-contratos-table]');
    if (!table) return;

    function closeSuggest(row) {
        const suggest = row.querySelector('[data-banda-edit-suggest]');
        if (suggest) { suggest.hidden = true; suggest.replaceChildren(); }
    }

    function abrir(row) {
        row.querySelector('[data-banda-display]').hidden = true;
        const form = row.querySelector('[data-banda-edit-form]');
        form.hidden = false;
        const search = form.querySelector('[data-banda-edit-search]');
        search.focus();
        search.select();
    }

    function cerrar(row) {
        row.querySelector('[data-banda-edit-form]').hidden = true;
        row.querySelector('[data-banda-display]').hidden = false;
        closeSuggest(row);
    }

    table.addEventListener('click', (e) => {
        const editBtn = e.target.closest('[data-editar-banda]');
        if (editBtn) { abrir(editBtn.closest('tr')); return; }
        const cancelBtn = e.target.closest('[data-editar-cancelar]');
        if (cancelBtn) cerrar(cancelBtn.closest('tr'));
    });

    let timer, ctrl;
    table.addEventListener('input', (e) => {
        const search = e.target.closest('[data-banda-edit-search]');
        if (!search) return;
        const row = search.closest('tr');
        const hidden = row.querySelector('[data-banda-edit-hidden]');
        const suggest = row.querySelector('[data-banda-edit-suggest]');
        const q = search.value.trim();
        // Exige reelegir de la lista, igual que el autocompletado del alta:
        // así nunca se guarda un ID_BANDA que no corresponda al texto escrito.
        hidden.value = '';
        clearTimeout(timer);
        if (q.length < 3) { closeSuggest(row); return; }
        timer = setTimeout(async () => {
            if (ctrl) ctrl.abort();
            ctrl = new AbortController();
            try {
                const res = await fetch('/api/banda/fastSearch?q=' + encodeURIComponent(q),
                    { signal: ctrl.signal, credentials: 'same-origin' });
                const data = await res.json();
                const rows = Array.isArray(data.data) ? data.data : [];
                if (!rows.length) { closeSuggest(row); return; }
                suggest.replaceChildren();
                rows.forEach((r) => {
                    const label = r.LABEL || ('#' + r.ID_BANDA);
                    const b = document.createElement('button');
                    b.type = 'button';
                    b.className = 'suggest-item';
                    b.textContent = label;
                    b.addEventListener('click', () => {
                        hidden.value = r.ID_BANDA;
                        search.value = label;
                        closeSuggest(row);
                    });
                    suggest.appendChild(b);
                });
                suggest.hidden = false;
            } catch (_) { /* abortado */ }
        }, 200);
    });

    table.addEventListener('submit', (e) => {
        const form = e.target.closest('[data-banda-edit-form]');
        if (!form) return;
        const hidden = form.querySelector('[data-banda-edit-hidden]');
        if (!hidden.value) {
            e.preventDefault();
            alert('Elige una banda de la lista antes de guardar (o cancela si no quieres cambiarla).');
        }
    });

    document.addEventListener('mousedown', (e) => {
        table.querySelectorAll('[data-banda-edit-suggest]:not([hidden])').forEach((suggest) => {
            const row = suggest.closest('tr');
            const search = row.querySelector('[data-banda-edit-search]');
            if (!suggest.contains(e.target) && e.target !== search) closeSuggest(row);
        });
    });
})();

/* ✕ genérico dentro de un campo de texto: <button data-clear-for="ID_INPUT">
   vacía el input. Se muestra solo si el campo tiene texto. */
(function () {
    document.querySelectorAll('[data-clear-for]').forEach(function (btn) {
        var input = document.getElementById(btn.dataset.clearFor);
        if (!input) return;
        function sync() { btn.hidden = input.value === ''; }
        ['input', 'focus', 'blur', 'change'].forEach(function (ev) { input.addEventListener(ev, sync); });
        btn.addEventListener('click', function () {
            input.value = '';
            sync();
            input.dispatchEvent(new Event('input', { bubbles: true }));
            input.focus();
        });
        sync();
    });
})();
