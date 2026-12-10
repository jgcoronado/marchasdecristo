/* Predictivo del panel: una instancia independiente por cada caja de búsqueda.
   El desplegable es el de suggest.js. Sin JS, las cajas siguen funcionando
   como formularios normales. */
(function () {
    function initBox(box) {
        const tipo    = box.dataset.dashBox;
        const input   = box.querySelector('[data-dash-input]');
        const suggest = box.querySelector('[data-dash-suggest]');
        if (!input || !suggest) return;

        const buscar = Sugerencias.api('/api/dashboard/fastSearch?tipo=' + encodeURIComponent(tipo) + '&q=');

        Sugerencias.conectar({
            input,
            panel: suggest,
            espera: 180,
            abrirAlEnfocar: true,
            // Un número solo (ID) se acepta con 1+ dígitos; texto desde 3 caracteres.
            buscar: (q, signal) => (q.length < 3 && !/^\d+$/.test(q) ? [] : buscar(q, signal)),
            pintar: (r) => {
                const f = document.createDocumentFragment();
                const id = document.createElement('span');
                id.className = 'suggest-id';
                id.textContent = '#' + r.id;
                f.append(id, document.createTextNode(r.label || ''));
                if (r.meta) {
                    const m = document.createElement('span');
                    m.className = 'suggest-meta';
                    m.textContent = r.meta;
                    f.appendChild(m);
                }
                return f;
            },
            elegir: (r) => { if (r.url) window.location.href = r.url; },
        });
    }

    document.querySelectorAll('[data-dash-box]').forEach(initBox);
})();
