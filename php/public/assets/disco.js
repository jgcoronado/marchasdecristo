/* Marchas de Cristo — pantallas de disco del panel (alta y edición).
   Dos buscadores con el mismo patrón que los de admin.js: teclear → consultar
   → elegir de la lista → guardar el ID en un <input hidden>. Sin dependencias.

   1. Banda propietaria del disco (/api/banda/fastSearch).
   2. Marcha que se añade como pista (/api/marcha/fastSearch), que además
      acepta el ID exacto: en la carátula suele venir el número, no el título. */
(function () {
    'use strict';

    /**
     * Cablea un buscador de los de arriba.
     * @param {object} o raíz, campo de texto, hidden, panel, endpoint, mínimo de
     *                   caracteres, y funciones para pintar y etiquetar cada fila.
     */
    function autocompletar(o) {
        if (!o.input || !o.hidden || !o.panel) return;

        Sugerencias.conectar({
            input: o.input,
            panel: o.panel,
            min: o.min,
            buscar: Sugerencias.api(o.url),
            pintar: o.pintar,
            elegir: function (r) {
                var id = o.id(r), etiqueta = o.etiqueta(r);
                o.hidden.value = id;
                o.input.value = etiqueta;
                if (o.alElegir) o.alElegir(id, etiqueta);
            },
        });

        // Si se vacía el campo hay que vaciar el hidden: si no, quedaría
        // seleccionado el último ID elegido aunque en pantalla no se vea.
        o.input.addEventListener('input', function () {
            if (o.input.value.trim() === '') o.hidden.value = '';
        });
    }

    // Opción de marcha: título y, debajo, número, fecha y autores.
    function pintarMarcha(r) {
        return Sugerencias.linea(r.TITULO, ['#' + r.ID_MARCHA, r.FECHA, r.AUTORES].filter(Boolean).join(' · '));
    }

    // ── Banda propietaria ───────────────────────────────────────────────────
    var bandaRaiz = document.querySelector('[data-banda-picker]');
    if (bandaRaiz) {
        autocompletar({
            input: bandaRaiz.querySelector('[data-banda-input]'),
            hidden: bandaRaiz.querySelector('[data-banda-id]'),
            panel: bandaRaiz.querySelector('[data-banda-suggest]'),
            url: '/api/banda/fastSearch?q=',
            min: 3,
            pintar: function (r) { return r.LABEL || ('#' + r.ID_BANDA); },
            id: function (r) { return r.ID_BANDA; },
            etiqueta: function (r) { return (r.LABEL || ('#' + r.ID_BANDA)) + ' (#' + r.ID_BANDA + ')'; },
        });
    }

    // ── Marcha que se añade como pista ──────────────────────────────────────
    // Solo existe en la ficha del disco (formulario de alta manual). La
    // pantalla de importación reutiliza este mismo fichero pero solo trae
    // buscadores por fila, así que este bloque se salta sin cortar el resto.
    var pistaRaiz = document.querySelector('[data-marcha-picker]');
    if (pistaRaiz) cablearAltaManual(pistaRaiz);

    function cablearAltaManual(pistaRaiz) {
        var previa = document.querySelector('[data-pista-previa]');
        var previaTitulo = previa && previa.querySelector('[data-previa-titulo]');
        var previaSub = previa && previa.querySelector('[data-previa-sub]');
        var numeroInput = document.querySelector('[data-pista-numero]');
        var volumenInput = document.querySelector('[data-pista-volumen]');
        var previaNum = previa && previa.querySelector('[data-previa-num]');

        function refrescarNumero() {
            if (!previaNum) return;
            var n = numeroInput && numeroInput.value ? numeroInput.value : '—';
            var v = volumenInput && volumenInput.value ? volumenInput.value : '1';
            previaNum.textContent = (volumenInput && volumenInput.max !== '1' && Number(v) > 1)
                ? ('vol. ' + v + ' · pista ' + n) : ('pista ' + n);
        }
        if (numeroInput) numeroInput.addEventListener('input', refrescarNumero);
        if (volumenInput) volumenInput.addEventListener('input', refrescarNumero);

        autocompletar({
            input: pistaRaiz.querySelector('[data-marcha-input]'),
            hidden: pistaRaiz.querySelector('[data-marcha-id]'),
            panel: pistaRaiz.querySelector('[data-marcha-suggest]'),
            url: '/api/marcha/fastSearch?q=',
            // 1 carácter basta si es un ID; el servidor ya exige 3 para texto.
            min: 1,
            pintar: pintarMarcha,
            id: function (r) { return r.ID_MARCHA; },
            etiqueta: function (r) { return r.TITULO + ' (#' + r.ID_MARCHA + ')'; },
            alElegir: function (id, etiqueta) {
                if (!previa) return;
                previa.hidden = false;
                if (previaTitulo) previaTitulo.textContent = etiqueta;
                if (previaSub) previaSub.textContent = 'Marcha #' + id;
                refrescarNumero();
            },
        });
    }

    // ── Editar pista existente ──────────────────────────────────────────────
    // Cada fila de "Contenido del disco" trae su propia fila oculta con un
    // formulario de edición (marcha, número, volumen, duración). Un botón
    // "Editar" la muestra; hay un picker de marcha por fila, así que se
    // cablean todos con querySelectorAll en vez de uno solo como el de arriba.
    document.querySelectorAll('[data-marcha-picker-edit]').forEach(function (raiz) {
        autocompletar({
            input: raiz.querySelector('[data-marcha-input]'),
            hidden: raiz.querySelector('[data-marcha-id]'),
            panel: raiz.querySelector('[data-marcha-suggest]'),
            url: '/api/marcha/fastSearch?q=',
            min: 1,
            pintar: pintarMarcha,
            id: function (r) { return r.ID_MARCHA; },
            etiqueta: function (r) { return r.TITULO + ' (#' + r.ID_MARCHA + ')'; },
        });
    });

    function filaEdicion(btn, attr) {
        var pid = btn.getAttribute(attr);
        return document.querySelector('[data-pista-edit-row="' + pid + '"]');
    }
    document.querySelectorAll('[data-pista-editar]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var fila = filaEdicion(btn, 'data-pista-editar');
            if (fila) fila.hidden = !fila.hidden;
        });
    });
    document.querySelectorAll('[data-pista-editar-cancelar]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var fila = filaEdicion(btn, 'data-pista-editar-cancelar');
            if (fila) fila.hidden = true;
        });
    });
})();
