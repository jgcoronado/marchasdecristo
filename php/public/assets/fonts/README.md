# Fuentes web

Rediseño 2026-12: dos familias con papeles separados, subconjunto latino, en
woff2.

- **Source Serif 4**, pesos 500 y 600: marca, títulos y encabezados.
- **Inter**, pesos 400, 500 y 600: navegación, tablas, botones, filtros y datos.

Licencia SIL Open Font License 1.1: `OFL-SourceSerif4.txt` y `OFL-Inter.txt`.

Origen: paquetes npm `@fontsource/source-serif-4` 5.3.2 e `@fontsource/inter`
5.3.1, ficheros `*-latin-{peso}-normal.woff2`, renombrados a
`source-serif-4-{peso}.woff2` e `inter-{peso}.woff2`, que son los nombres que
espera el `@font-face` de `app.css`. Para actualizarlas basta con volver a
copiar esos ficheros.

~118 KB en total. `.htaccess` ya les da Cache-Control de 30 días (el
`FilesMatch` incluye `woff2?`) y la CSP los permite por `default-src 'self'`.

Las tarjetas de Open Graph (Og.php) siguen dibujándose con IBM Plex desde
`php/app/fonts/`, con su propio `OFL.txt`; pasarlas a estas familias es un
cambio aparte. Los woff2 de IBM Plex que vivían aquí se retiraron con el
rediseño (vuelven con `git revert` del commit).

## Rediseño 2026-12-b

Dos letras con remates, ninguna sin ellos (ver `redesign.css`):

- **Ibarra Real Nova**, 600 y 700: marca, títulos y nombres propios (marchas,
  discos, bandas). Origen: `@fontsource/ibarra-real-nova` 5.3.1.
- **Source Serif 4**, 400, 400 cursiva, 500, 600 y 600 cursiva: todo lo que se
  lee (texto, tablas, menú, botones). Los ficheros nuevos son
  `source-serif-4-400-normal`, `-400-italic` y `-600-italic`, del mismo
  `@fontsource/source-serif-4` 5.3.2.

Inter sigue declarada en `app.css` pero ya no se descarga en pantalla.
Licencias SIL OFL 1.1: `OFL-IbarraRealNova.txt` y `OFL-SourceSerif4.txt`.

## Diseño del catálogo 2026-12-c

Las letras que se usan hoy (ver `catalogo.css`, que las declara):

- **Ibarra Real Nova** 700: marca y títulos. La misma de arriba.
- **PT Sans** 400 y 700 (`pt-sans-{peso}.woff2`): texto y tablas. Subconjunto
  latino de `@fontsource/pt-sans`, sin cambios. Licencia: `OFL-PTSans.txt`.
- **Open Sans condensada** 400 y 700 (`open-sans-condensed-{peso}.woff2`):
  pestañas, enlaces de tabla, menú y botones. Son instancias estáticas a
  anchura 75 de la Open Sans variable de Google Fonts, recortadas al alfabeto
  latino con fonttools. Licencia: `OFL-OpenSans.txt`.

Source Serif 4 e Inter siguen declaradas en las hojas anteriores, pero ninguna
página las pide ya.
