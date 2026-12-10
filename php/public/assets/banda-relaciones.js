/* Selector de "otra banda" (single-select) + fecha fin condicional al tipo juvenil.
   JS mínimo; el desplegable es el de suggest.js y bandaLabel viene de admin.js. */
(function () {
    const search = document.getElementById('otraBandaSearch');
    const hidden = document.getElementById('otraBandaId');
    const suggest = document.getElementById('otraBandaSuggest');
    const chosen = document.getElementById('otraBandaChosen');
    if (!search || !hidden || !suggest) return;

    Sugerencias.conectar({
        input: search,
        panel: suggest,
        min: 3,
        buscar: Sugerencias.api('/api/banda/fastSearch?q='),
        pintar: bandaLabel,
        elegir: (r) => {
            hidden.value = r.ID_BANDA;
            if (chosen) chosen.textContent = bandaLabel(r) + ' (#' + r.ID_BANDA + ')';
            search.value = '';
        },
    });

    // La fecha de fin solo tiene sentido para relaciones "juvenil".
    const tipo = document.getElementById('tipo');
    const finWrap = document.getElementById('fechaFinWrap');
    function syncFin() {
        if (finWrap) finWrap.style.display = (tipo && tipo.value === 'juvenil') ? '' : 'none';
    }
    if (tipo) { tipo.addEventListener('change', syncFin); syncFin(); }
})();
