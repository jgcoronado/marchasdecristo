# Marchas de Cristo — mejoras de SEO propuestas (diciembre 2026)

Informe para el dueño de la web. Sale de revisar el código de la rama `pre`
(`Pages.php`, `Seo.php`, `layout.php`, `robots.txt`, sitemaps) y las páginas
servidas en local con la base de prueba. No se han mirado datos de Search
Console ni de tráfico: las prioridades son por criterio técnico, no por datos
medidos. Conviene contrastarlas con Search Console antes de invertir tiempo.

## Resumen

La base técnica es buena y poco habitual en un proyecto así: URL limpias con
canónica, sitemaps por tipo, `robots.txt` correcto, filtros con `noindex` y
enlaces `nofollow`, datos estructurados en las fichas, migas de pan, imagen
propia para compartir por ficha, RSS e IndexNow.

Lo que falta no es técnica, sino **decirle a Google con palabras qué es cada
página**. Hoy el título de una ficha es solo el nombre («Consuelo Gitano —
Marchas de Cristo»), y nadie busca solo eso: busca «marcha consuelo gitano»,
«consuelo gitano cornetas y tambores autor», «marchas de las cigarreras».

| # | Mejora | Esfuerzo | Impacto esperado |
|---|--------|----------|------------------|
| 1 | Títulos de ficha con las palabras que se buscan | Bajo | Alto |
| 2 | Descripciones con más datos | Bajo | Medio |
| 3 | Datos estructurados en portada y correcciones en fichas | Bajo | Medio |
| 4 | Texto propio en las páginas de listado y agrupación | Medio | Alto |
| 5 | Nuevas páginas de agrupación (localidad, banda + estilo) | Medio | Alto |
| 6 | Fecha de modificación en los sitemaps | Medio | Bajo-medio |
| 7 | Rendimiento: letras e imágenes | Bajo | Bajo-medio |
| 8 | Biografías e historia de bandas y compositores | Alto | Alto a largo plazo |

---

## 1. Títulos de ficha (lo primero que haría)

Archivo: `php/app/src/Pages.php`, claves `'title'` de cada ficha.

| Página | Ahora | Propuesta |
|--------|-------|-----------|
| Marcha (línea ~530) | `Consuelo Gitano — Marchas de Cristo` | `Consuelo Gitano, marcha de José García Pérez (1995) — Marchas de Cristo` |
| Banda (~622) | `Las Cigarreras — Marchas de Cristo` | `Las Cigarreras (Sevilla): marchas, discos y acompañamientos — Marchas de Cristo` |
| Compositor (~565) | `José García Pérez — Marchas de Cristo` | `José García Pérez, compositor: sus 3 marchas procesionales — Marchas de Cristo` |
| Disco (~657) | `Sevilla Cofrade Vol. 1 — Marchas de Cristo` | `Sevilla Cofrade Vol. 1, disco de Las Cigarreras (1996) — Marchas de Cristo` |
| Portada (~100) | `Marchas de Cristo — Música procesional` | `Marchas de Cristo — Base de datos de marchas de cornetas y tambores y agrupación musical` |
| Listados (~198–244) | `Buscador de marchas procesionales — …` | `Marchas procesionales: catálogo completo de cornetas y tambores y agrupación musical — …` |

Reglas:

- Lo distintivo delante, la marca al final.
- Si el título pasa de unos 60–65 caracteres, se recorta primero la marca
  (`— Marchas de Cristo`), nunca el nombre.
- Con varios autores: el primero y «y otros».
- Sin año conocido: se omite el paréntesis.
- El `og:title` puede seguir siendo el nombre corto: al compartir queda mejor.

## 2. Descripciones

Las actuales son correctas pero cortas. No suben posiciones por sí mismas;
sí deciden si alguien pulsa el resultado. Meter los datos que ya tiene la
ficha:

- **Marcha**: añadir año, estilo y banda de estreno. Ejemplo: «Consuelo
  Gitano, marcha de cornetas y tambores compuesta por José García Pérez en
  1995 y estrenada por Las Cigarreras (Sevilla). Dedicada a la Hermandad de
  los Gitanos. Escúchala y consulta en qué discos está grabada.»
- **Banda**: añadir año de fundación y, si hay, número de acompañamientos.
- **Compositor**: añadir las dos o tres marchas más grabadas por nombre.
- **Disco**: añadir año y los primeros títulos de la lista de pistas.

Límite orientativo: 150–160 caracteres.

Detalle a corregir: la descripción usa `&quot;` alrededor del título. Mejor
comillas latinas («»), que además es lo que usa el resto de la web.

## 3. Datos estructurados

Archivo: `php/app/src/Seo.php`.

**a) La portada no lleva ninguno.** Añadir `WebSite` (nombre, URL, idioma
`es`, descripción) y `Organization` o `Person` como editor, con `sameAs`
hacia el perfil de X. Ayuda a que Google muestre «Marchas de Cristo» como
nombre del sitio en los resultados en lugar del dominio.

**b) Marcha: propiedad mal usada.** La banda de estreno va en
`performanceLocation`, que es para un *lugar*. Lo correcto es
`firstPerformance`: un `MusicEvent`/`Event` con `performer` (la banda). Si no
hay fecha de estreno, basta con `performer` dentro del evento.

**c) Marcha: añadir** `genre` (Cornetas y Tambores / Agrupación Musical),
`inLanguage: "zxx"` (instrumental) y `composer` además de `creator`
(`composer` es la propiedad específica de `MusicComposition`).

**d) Banda: añadir** `foundingLocation` (hoy solo va `location`), `genre`,
`sameAs` con la web y redes cuando existan, `album` con sus discos
(`MusicAlbum` con nombre y URL) y `track` con sus estrenos más grabados.

**e) Compositor:** la biografía va hoy en `knowsAbout`, que significa «temas
que domina». Pasarla a `description`. Añadir `jobTitle: "Compositor"` y
`sameAs` si hay enlaces externos.

**f) Listados** (`/marcha`, `/banda`, `/autor`, `/disco`): no llevan nada.
Añadir `CollectionPage` + `BreadcrumbList`, como ya hacen las dedicatorias.

Validar cada cambio con la prueba de resultados enriquecidos de Google y con
validator.schema.org.

## 4. Texto en listados y páginas de agrupación

Las páginas `/marcha`, `/banda`, `/autor`, `/disco` y las agrupaciones
(«Marchas de 1995», «Marchas de la provincia de Sevilla»…) son las que pueden
posicionar para búsquedas genéricas («marchas de cornetas y tambores»,
«bandas de cornetas de Sevilla»), pero ahora son una tabla sin una sola
frase. Google no tiene de dónde sacar de qué va la página.

Propuesta: un párrafo de 2–4 frases bajo el título, generado con datos reales
para que no sea relleno. Ejemplo para la provincia de Sevilla (las cifras
son inventadas, solo ilustran el formato):

> 1.240 marchas procesionales vinculadas a la provincia de Sevilla, de 310
> compositores. La más antigua documentada es de 1924; la década con más
> estrenos, la de 2010. Las bandas que más han estrenado: Las Cigarreras,
> Tres Caídas y Virgen de los Reyes.

Además, el `<h1>` de los listados es «Marchas — 6 registros». Mejor
«Marchas procesionales» y el número en una línea aparte: el `h1` es la señal
más fuerte de la página y ahora se gasta en la palabra «registros».

## 5. Páginas de agrupación nuevas

Ya existen por año, por estilo, por provincia y por dedicatoria. Faltan las
que más se buscan con nombre de sitio:

- **Bandas por localidad y por provincia**: `/banda/sevilla`,
  `/banda/provincia/cadiz` → «Bandas de cornetas y tambores de Sevilla».
  Hoy solo existe como filtro (`/banda?provincia=…`), que va con `noindex`.
- **Marchas por localidad** (no solo provincia).
- **Compositores por provincia de nacimiento.**
- **Estilo + provincia**: «Agrupaciones musicales de Córdoba».

Con las mismas reglas que ya se aplican: URL propia y canónica, entrada en
el sitemap, texto introductorio (punto 4) y un mínimo de elementos para
existir (por ejemplo 5), para no crear páginas casi vacías.

Enlazado interno: cada ficha debería enlazar a sus agrupaciones. En la ficha
de banda, «Sevilla» en la miga de pan apunta hoy a `/banda?localidad=Sevilla`
(filtro, `noindex`); cuando exista la página propia, debe apuntar a ella.

## 6. Sitemaps

No llevan `<lastmod>` porque las tablas no guardan fecha de modificación
(está anotado en `Pages.php`, línea ~1135). Merece la pena añadir una columna
`UPDATED_AT` a marcha, autor, banda y disco, rellenada en cada edición del
panel y en la sincronización. Google usa `lastmod` para decidir qué volver a
rastrear, y con miles de fichas eso acelera que los cambios aparezcan.
Solo sirve si la fecha es real: no poner la fecha del día a todo.

## 7. Rendimiento

- **Letras** (hecho en este rediseño): se precargan las dos que se ven
  primero (`<link rel="preload">` en `layout.php`). El rediseño usa cinco
  ficheros de letra; si se quiere afinar, la 600 cursiva de Source Serif se
  usa muy poco y se puede quitar.
- **Carátulas de discos**: comprobar que todas llevan `width`, `height`,
  `loading="lazy"` y un `alt` descriptivo («Portada del disco X de Y»). No lo
  he podido verificar: la base de prueba no trae imágenes.
- **Caché de HTML**: las páginas se sirven con `max-age=3600`. Está bien para
  visitantes; solo tener en cuenta que un cambio tarda hasta una hora en
  verse en un navegador que ya la visitó.
- Medir con PageSpeed Insights la portada, una ficha de marcha con vídeo y un
  listado, en móvil.

## 8. Contenido (lo que más pesa a largo plazo)

Una ficha con solo datos compite mal contra una página que cuenta algo. Lo
que da ventaja duradera es el texto que nadie más tiene:

- **Historia breve de cada banda** (5–10 líneas): origen, cambios de nombre,
  hitos. Empezar por las 50 bandas con más estrenos.
- **Biografía de compositores**: el campo `BIO` ya existe; priorizar los que
  tienen más marchas.
- **Nota de cada marcha**: a quién se dedicó y por qué, cuándo se estrenó,
  curiosidades. Empezar por las más grabadas (el ranking ya las ordena).
- **Aniversarios**: la sección ya existe; cada año genera búsquedas («25 años
  de…»). Enlazarla desde la portada en las semanas previas.

## Cambios de este rediseño con efecto en SEO

Para que consten:

- **Ficha de banda**: nuevas cifras destacadas, gráfico de estrenos por
  década y lista de compositores más estrenados. Son enlaces internos nuevos
  hacia compositores; el gráfico son botones y no crea URL.
- **Listados**: los filtros pasan de estar plegados a verse siempre. Siguen
  siendo enlaces `rel="nofollow"` hacia páginas `noindex`: no cambia nada
  para el rastreo.
- **Búsqueda** (`/buscar`): se resaltan las palabras buscadas. Sigue
  bloqueada en `robots.txt` y con `noindex`.
- **Ficha de marcha**: el `<h1>` sigue siendo el título de la marcha; el
  autor y el año pasan a una línea encima, en texto normal.
- **Tipografía**: precarga de letras (punto 7).
- Dos pruebas de `ci_smoke.php` se han ajustado porque el resultado de
  búsqueda ahora lleva el resaltado (`<mark>`).

## Cómo medir si funciona

1. Search Console → Rendimiento, filtrando por tipo de URL (`/marcha/`,
   `/banda/`…): comparar clics, impresiones y CTR las 4 semanas antes y
   después de cambiar los títulos.
2. Search Console → Páginas: vigilar que las agrupaciones nuevas pasan a
   «Indexada» y no a «Rastreada: actualmente sin indexar».
3. Search Console → Mejoras: errores de datos estructurados tras el punto 3.
