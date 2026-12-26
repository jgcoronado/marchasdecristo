# Rediseño de Marchas de Cristo — entrega (diciembre 2026)

Para Javi. Resume qué cambia en el rediseño que hemos preparado sobre la rama
`pre`, cómo ponerlo en marcha y qué queda por revisar con datos reales.

- **Base:** rama `pre`, commit `2c5cb5d`.
- **Estado:** nada commiteado ni subido. Todo va en un parche (ver «Cómo
  aplicarlo»).
- **Pruebas:** `php php/tools/ci_smoke.php` → 103/103 en local, con la base de
  prueba (`ci_fixture.php`). **No se ha probado con la base real.**

## Qué es

Una capa de diseño encima de lo que ya había, no una reescritura:

- Una hoja nueva, `redesign.css`, que se carga entre `app.css` y `dark.css`.
  `app.css` no se toca. Quitando esa línea de `layout.php` la web vuelve al
  aspecto anterior (las plantillas siguen funcionando).
- Cambios de marcado en siete plantillas.
- Una función nueva en `catalog.js`.
- Ningún cambio en rutas, consultas, base de datos ni `.htaccess`.

## La idea de diseño

La referencia es el papel que el mundo cofrade ya produce: el boletín, el
programa de mano y la partitura de atril.

- **Dos letras con remates.** Ibarra Real Nova para la marca, los títulos y
  los nombres de marcha, disco y banda. Source Serif 4 para todo lo que se
  lee (texto, tablas, menú, botones). Inter deja de usarse en pantalla.
- **Tinta, papel y dos colores planos.** Carmesí `#8f1527` (cabecera, botones,
  filtro activo) y albero `#f5ebcf` (fila bajo el ratón, destacados). Sin
  degradados ni sombras.
- **Líneas en vez de tarjetas.** Cada sección empieza con un filete negro y su
  título; el contenido va sobre el papel.
- **Etiquetas en cursiva**, no en mayúsculas espaciadas.
- **Marca solo tipográfica**: «Marchas de Cristo» y debajo «Base de datos de
  música procesional». Sin icono.

## Qué cambia, página a página

**Cabecera y pie (todas las páginas)**
- Cabecera carmesí con el nombre centrado, buscador a la izquierda y botón de
  tema a la derecha; menú debajo.
- En la portada el buscador de cabecera se oculta: va el grande de la página.
- Pie con nombre, cifras del catálogo, licencia y todas las secciones.
- `theme-color` pasa a carmesí (claro `#8f1527`, oscuro `#6b111e`).

**Portada**
- Se mantienen tu titular y tu texto de bienvenida.
- Las cifras van en una línea fina arriba; cada una enlaza a su sección.
- Buscador grande. Marcha del día, «Explorar» y «Últimas» sin cajas.

**Ficha de marcha**
- Cabecera como primera página de partitura: género arriba a la izquierda,
  autor y año a la derecha, título centrado y un pentagrama debajo.

**Ficha de banda**
- Fila de destacados: año de fundación (con años en activo), marchas
  estrenadas, discos y acompañamientos. Cada bloque lleva a su sección.
- «Fundación», «Estrenos» y «Discos propios» salen de la rejilla de datos:
  ya están en los destacados.
- Marchas estrenadas: gráfico de barras por décadas (pulsar una barra filtra
  la tabla) y lista de los cinco compositores más estrenados. La tabla sale
  abierta si hay 30 marchas o menos; con más, plegada como antes.
- Acompañamientos: cada año muestra su número de salidas.

**Listados**
- Marchas y bandas: buscador grande por título o nombre, que conserva los
  filtros activos.
- En todos: los filtros («Refinar por») pasan de estar plegados a verse
  siempre, como etiquetas. El activo va en carmesí con su aspa.
- «Búsqueda avanzada» se llama ahora «Más criterios».
- Orden y resultados por página como pestañas.

**Búsqueda (`/buscar`)**
- Buscador grande, accesos por tipo de resultado con su número y la palabra
  buscada resaltada (`<mark>`) en cada título, sin distinguir tildes.

**Tema oscuro**
- Mismo diseño sobre negro cálido; bloque nuevo al final de `dark.css`.

## Archivos

Modificados:

| Archivo | Cambio |
|---------|--------|
| `php/app/templates/layout.php` | Carga de `redesign.css`, precarga de dos letras, marca, pie, buscador de cabecera, `theme-color` |
| `php/app/templates/home.php` | Cabecera de portada, cifras, buscador |
| `php/app/templates/marcha_detail.php` | Cabecera de partitura |
| `php/app/templates/banda_detail.php` | Destacados, gráfico por décadas, compositores, acompañamientos |
| `php/app/templates/banda_list.php` | Buscador grande, filtros abiertos |
| `php/app/templates/marcha_list.php` | Buscador grande, filtros abiertos |
| `php/app/templates/buscar.php` | Buscador, accesos por tipo, resaltado |
| `php/public/assets/catalog.js` | `initDecadas()`: filtro de la tabla por década |
| `php/public/assets/dark.css` | Bloque «Rediseño 2026-12-b» al final |
| `php/public/assets/fonts/README.md` | Letras nuevas y su origen |
| `php/tools/ci_smoke.php` | Dos pruebas de `/buscar` ajustadas al resaltado |

Nuevos:

- `php/public/assets/redesign.css`
- `php/public/assets/fonts/ibarra-real-nova-600-normal.woff2`, `-700-normal.woff2`
- `php/public/assets/fonts/source-serif-4-400-normal.woff2`, `-400-italic.woff2`, `-600-italic.woff2`
- `php/public/assets/fonts/OFL-IbarraRealNova.txt`
- `docs/seo-mejoras-2026-12.md`
- `docs/rediseno-2026-12-entrega.md` (este documento)

Las letras son SIL OFL 1.1, de los paquetes npm
`@fontsource/ibarra-real-nova` 5.3.1 y `@fontsource/source-serif-4` 5.3.2.
Se sirven desde el propio dominio: la CSP no cambia.

## Cómo aplicarlo

El parche `rediseno-2026-12.patch` contiene todo, letras incluidas.

1. Situarse en `pre` y comprobar que no se ha movido desde `2c5cb5d`
   (si hay commits nuevos, puede haber que resolver algún conflicto en las
   plantillas).
2. Probarlo en una rama aparte:

```bash
git checkout pre && git checkout -b rediseno-2026-12
```

```bash
git apply --index --binary rediseno-2026-12.patch
```

3. Levantar el servidor local con la base real y revisar (lista de abajo).

```bash
scripts/dev_server.sh 8765
```

4. Pasar las pruebas.

```bash
php php/tools/ci_smoke.php http://localhost:8765 local
```

5. Cuando esté conforme, fusionar en `pre`. Ojo: subir a `pre` despliega solo
   en preproducción.

## Qué revisar con la base real

La base de prueba tiene 6 marchas y 3 bandas, así que esto no se ha podido
comprobar:

1. **Gráfico por décadas y compositores más estrenados** en una banda con
   mucha obra (por ejemplo Las Cigarreras o Tres Caídas). Solo aparecen con
   más de una década o más de un compositor; con la base de prueba no salen.
   Comprobar también que pulsar una barra filtra la tabla y abre el
   desplegable cuando hay más de 30 marchas.
2. **Filtros a la vista en listados con muchas opciones** (provincias,
   décadas). Si la lista de provincias ocupa demasiado, se puede volver a
   plegar solo ese grupo.
3. **Tablas largas**: legibilidad de un listado de 50 filas en móvil.
4. **Títulos largos** en la cabecera de partitura (se centran y parten en
   varias líneas) y nombres de banda largos en los destacados.
5. **Carátulas de discos**: la base de prueba no trae imágenes.
6. **Bandas con varias etapas, refundadas o extinguidas**: el destacado de
   fundación dice «años en activo» solo si no hay fecha de extinción ni más
   de una etapa; en el resto pone «Año de fundación».
7. **Compositores, discos y dedicatorias**: heredan el estilo nuevo de
   filtros y tablas, pero no tienen el buscador grande. Si gusta, se añade
   igual que en marchas y bandas.
8. **Impresión**: `redesign.css` va entero bajo `@media screen`, así que la
   hoja de impresión no debería cambiar. Conviene imprimir una ficha.

## Decisiones que son tuyas

- **El carmesí.** Es una propuesta. Cambiar de color es tocar `--acc` y
  `--enlace` en `redesign.css` (y sus equivalentes en `dark.css`); hay que
  mantener el contraste (enlace ≥ 4,5:1 sobre el fondo).
- **Inter.** Sigue declarada en `app.css` aunque ya no se descarga en
  pantalla. Se puede dejar o limpiar.
- **`php/app/templates/banda_detail.php`:** he añadido `?? null` a
  `DIR_MUS_ACTUAL`, `DIRECTOR_ACTUAL` y `WEB`, porque la base de prueba no
  trae esas columnas y saltaban avisos. Con la base real no cambia nada. Si
  prefieres, se arregla en `ci_fixture.php` y se quita.

## SEO

Va en un documento aparte: `docs/seo-mejoras-2026-12.md`. Son propuestas, no
están aplicadas, salvo la precarga de las dos letras principales en
`layout.php`. Lo más rentable, por orden:

1. Títulos de ficha con autor, año, localidad y la palabra «marcha».
2. Un párrafo de texto en listados y páginas de agrupación.
3. Páginas propias por localidad (hoy solo existen como filtro no indexable).
4. Datos estructurados en la portada y dos propiedades mal usadas en
   `Seo.php` (`performanceLocation` en marcha, `knowsAbout` en compositor).

Las prioridades son por criterio técnico: no se han mirado datos de Search
Console.

## Segunda tanda (2026-12-26): resto de pantallas públicas

- **Cabecera común** (`_cab_pagina.php`) en todas las páginas públicas menos la
  portada: ruta, título y, si hacen falta, pestañas. `_ficha_cab.php` delega en ella.
- **Compartir** pasa de estar junto al `<h1>` al final de la línea de ruta
  (`.ruta-fila`), sin marco y con 44 px de zona pulsable. El título dispone de todo
  el ancho y baja de cuerpo según su longitud (`t-m`, `t-l`, `t-xl`).
- **Rehechas con las piezas del rediseño:** estadísticas (`/rankings` y por año),
  aniversarios, estado del catálogo, dedicatorias (índice y ficha), hubs, búsqueda,
  contacto, datos, 404, 500 y mantenimiento.
- **Dedicatorias** se busca por nombre o alias sin distinguir tildes y enseña una
  letra cada vez. Las tablas largas arrancan con 30 filas y «Ver las N»
  (`data-tope`); sin JS sale todo.
- **CSS:** retiradas las reglas que ya no usa ninguna plantilla.
- **Fuera de esta tanda:** el panel y `/rosario`.

## Tras la auditoría móvil (2026-12-26)

- **Búsqueda por palabras** (`Repo::palabrasBusqueda`): bandas por nombre breve,
  completo o localidad; discos en cualquier orden; dedicatorias y acompañamientos
  sin «hermandad de los…»; la global prueba título y autor juntos si no hay otra cosa.
- **Accesibilidad:** foco visible en el pie y no tapado por la cabecera de tabla,
  autocompletado anunciado, enlaces de tabla de 24 px o más, cabecera de una línea a 320 px.
- **Decisiones:** enlaces sin subrayado (en textos se distinguen por la negrita
  estrecha entre texto normal), tablas ordenables sin flechas, pestaña
  «Acompañamientos» con su nombre entero, correcciones por correo (enlace ya
  rellenado al pie de cada ficha) y una sola cifra de acompañamientos: la del índice.
- **Buscador general:** incluye dedicatorias y enlaza a la búsqueda de acompañamientos.
  Si no hay nada, busca sin erratas (`Repo::corregirBusqueda`) y lo dice; `/api/buscar`
  lo devuelve en `corregida`.
- **Orden alfabético** con `ORDEN()` (`Db::claveOrden`): sin tildes ni signos iniciales.
- **Dedicatorias enlazadas:** la ficha de marcha y el ranking de hermandades llevan a su
  página cuando está en el índice público (`Repo::dedicatoriaDe`). El ranking cuenta por
  dedicatoria canónica, no por el texto, y da la misma cifra que esa página.
- **Páginas largas:** los acompañamientos de una banda se abren con un resumen por
  hermandad (`AcompSerie::porHermandad`) y el año a año queda plegado (`data-plegado`);
  2020 y 2021 ya no cuentan ahí. Estrenos y hubs arrancan con 30 filas. Los hubs de año,
  provincia y estilo llevan un buscador por título que filtra en `/marcha`, no en la
  página visible. Sin JS sale todo.
- **Rankings cruzados** (`App\Rankings`): compositores más grabados y con más bandas,
  estrenos que graban otras bandas (sin contar las formaciones de la misma), tándem de
  banda y compositor, marchas grabadas por más bandas y marchas que estrena la banda que
  acompaña a la hermandad (también en la ficha de banda). Esta última casa dedicatoria y
  nómina por nombre: las que se llaman distinto en cada sitio no salen.
