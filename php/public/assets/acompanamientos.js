/* Marchas de Cristo — acompañamientos. Mejora progresiva: sin JS el índice
   enseña todos los municipios y cada localidad su histórico entero. */
(function () {
    'use strict';

    // Índice: en móvil, una provincia con muchos municipios enseña los primeros.
    var MAX = 11;
    if (window.matchMedia && window.matchMedia('(max-width: 639px)').matches) {
        Array.prototype.forEach.call(document.querySelectorAll('[data-municipios]'), function (ul) {
            var extra = Array.prototype.slice.call(ul.children, MAX);
            if (extra.length < 2) return;
            extra.forEach(function (li) { li.hidden = true; });
            var li = document.createElement('li');
            var b = document.createElement('button');
            b.type = 'button';
            b.className = 'ver-todas';
            b.textContent = 'Ver los ' + ul.children.length;
            b.addEventListener('click', function () {
                extra.forEach(function (x) { x.hidden = false; });
                extra[0].querySelector('a').focus();
                li.remove();
            });
            li.appendChild(b);
            ul.appendChild(li);
        });
    }

    var caja = document.querySelector('[data-acomp-filtros]');
    if (!caja) return;

    // Provincia y municipio: llevan a su página. Al volver atrás, el navegador
    // puede recordar lo elegido: se repone lo de esta página.
    Array.prototype.forEach.call(caja.querySelectorAll('[data-ir]'), function (sel) {
        sel.addEventListener('change', function () { window.location.href = sel.value; });
        window.addEventListener('pageshow', function () {
            var op = sel.querySelector('option[selected]');
            if (op) sel.value = op.value;
        });
    });

    function plano(s) { return s.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, ''); }

    var texto = caja.querySelector('[data-f="texto"]');
    var dia = caja.querySelector('[data-f="dia"]');
    var anio = caja.querySelector('[data-f="anio"]');
    var vacio = document.querySelector('[data-acomp-vacio]');
    var dias = Array.prototype.map.call(document.querySelectorAll('.acomp-dia'), function (sec) {
        return {
            el: sec,
            id: sec.getAttribute('aria-labelledby'),
            pasos: Array.prototype.map.call(sec.querySelectorAll('.acomp'), function (a) {
                return {
                    el: a,
                    nombre: plano(a.querySelector('.acomp-cab').textContent),
                    filas: Array.prototype.map.call(a.querySelectorAll('.acomp-serie > li'), function (li) {
                        return {
                            el: li, ini: +li.dataset.ini, fin: +li.dataset.fin,
                            lineas: Array.prototype.map.call(li.querySelectorAll('.linea'), function (l) {
                                return { el: l, t: plano(l.textContent) };
                            })
                        };
                    })
                };
            })
        };
    });

    function filtrar() {
        var palabras = plano(texto.value).split(/[\s,()]+/).filter(Boolean);
        var y = +anio.value;
        var tiene = function (t) { return palabras.every(function (p) { return t.indexOf(p) !== -1; }); };
        var total = 0;
        dias.forEach(function (d) {
            var enDia = 0;
            d.pasos.forEach(function (p) {
                // Si coincide la hermandad o el paso, su serie; si es una banda, solo sus años.
                var entero = tiene(p.nombre);
                var vis = 0;
                p.filas.forEach(function (f) {
                    var algo = false;
                    f.lineas.forEach(function (l) {
                        var ok = entero || tiene(l.t);
                        l.el.hidden = !ok;
                        algo = algo || ok;
                    });
                    var ok = (entero || algo) && (!y || (y >= f.ini && y <= f.fin));
                    f.el.hidden = !ok;
                    if (ok) vis++;
                });
                var visible = vis > 0 && (!dia.value || dia.value === d.id);
                p.el.hidden = !visible;
                if (visible) enDia++;
            });
            d.el.hidden = enDia === 0;
            total += enDia;
        });
        vacio.hidden = total > 0;
    }

    texto.addEventListener('input', filtrar);
    dia.addEventListener('change', filtrar);
    anio.addEventListener('change', filtrar);
    // Lo escrito que el navegador repone al volver atrás.
    window.addEventListener('pageshow', filtrar);
})();
