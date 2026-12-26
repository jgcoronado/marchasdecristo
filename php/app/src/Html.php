<?php

declare(strict_types=1);

namespace App;

/**
 * Componentes de presentación reutilizables (ports de los componentes React:
 * Pagination, CdList, Timeline, CoverImage). Devuelven HTML como string.
 */
final class Html
{
    public static function e(mixed $v): string
    {
        return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
    }

    /**
     * Asegura esquema en una URL externa (banda.WEB y similares). Sin
     * http(s)://, el navegador la trata como ruta relativa y el enlace
     * apunta dentro del propio sitio en vez de salir fuera (visto en
     * producción: marchasdecristo.com/banda/www.amlacena.com).
     */
    public static function externalUrl(?string $url): ?string
    {
        $u = trim((string) $url);
        if ($u === '') return null;
        if (preg_match('~^https?://~i', $u) === 1) return $u;
        if (str_starts_with($u, '//')) return 'https:' . $u;
        return 'https://' . $u;
    }

    // ── Selector Provincia/Localidad (MunicipioRepo) ──────────────────────────
    /**
     * Los dos campos ".field" de Provincia y Localidad, en cascada (elegir
     * provincia habilita/filtra la localidad — ver public/assets/admin.js,
     * data-municipio-picker). El <form> contenedor necesita los atributos
     * data-municipio-picker, data-municipio-admin y data-municipio-csrf — ver
     * self::municipioFormAttrs() — para que el JS los encuentre; estos dos
     * campos no lo son en sí mismos porque envolverlos rompería el
     * .form-grid de dos columnas de los formularios que ya existen.
     */
    public static function municipioFields(string $localidad, ?string $provincia): string
    {
        $opts = '<option value="">— Selecciona una provincia —</option>';
        foreach (MunicipioRepo::provincias() as $p) {
            $sel = $p === $provincia ? ' selected' : '';
            $opts .= '<option value="' . self::e($p) . '"' . $sel . '>' . self::e($p) . '</option>';
        }
        $locVal = self::e($localidad);
        return <<<HTML
        <div class="field">
            <label class="field-label" for="PROVINCIA">Provincia</label>
            <select class="input" id="PROVINCIA" name="PROVINCIA" data-municipio-provincia>{$opts}</select>
        </div>
        <div class="field">
            <label class="field-label" for="LOCALIDAD">Localidad</label>
            <div class="autocomplete">
                <input class="input" id="LOCALIDAD" name="LOCALIDAD" type="text" autocomplete="off"
                       value="{$locVal}" data-municipio-localidad>
                <button type="button" class="autocomplete-clear" data-municipio-clear aria-label="Borrar localidad" title="Borrar localidad" hidden>&times;</button>
                <div class="suggest" hidden data-municipio-suggest></div>
            </div>
            <p class="field-help muted small">Escribe para buscar; si no aparece en la lista, podrás añadirla.</p>
        </div>
        HTML;
    }

    /** Atributos data-* que activan el selector — van en el <form> (o cualquier
     *  ancestro común de los dos campos de self::municipioFields()). */
    public static function municipioFormAttrs(bool $isAdmin, string $csrf): string
    {
        return 'data-municipio-picker data-municipio-admin="' . ($isAdmin ? '1' : '0') . '" data-municipio-csrf="' . self::e($csrf) . '"';
    }

    // ── CoverImage ───────────────────────────────────────────────────────────
    /**
     * URL de la portada, versionada con la huella de su contenido (?v=). Local
     * y PRO sirven la suya; PRE enseña la de PRO (ver 'cover_base_url').
     */
    public static function coverSrc(int $idDisco): string
    {
        $v = Media::portadaVersion($idDisco);
        return (string) ($GLOBALS['config']['cover_base_url'] ?? '') . '/cover/' . $idDisco . '.webp' . ($v !== '' ? '?v=' . $v : '');
    }

    /**
     * width/height reservan el hueco (el tamaño real lo pone el CSS). $lazy se
     * apaga en la ficha del disco, donde la portada se ve nada más entrar.
     */
    public static function cover(string $src, string $alt, string $class = '', int $lado = 200, bool $lazy = true): string
    {
        // JS mínimo: oculta la imagen si no existe y desactiva el menú contextual.
        return '<img class="' . self::e($class) . '" src="' . self::e($src) . '" alt="' . self::e($alt)
            . '" width="' . $lado . '" height="' . $lado . '" decoding="async"' . ($lazy ? ' loading="lazy"' : '')
            . ' oncontextmenu="return false" onerror="this.style.display=\'none\'">';
    }

    // ── Enlaces de streaming (ficha pública) ─────────────────────────────────
    public const STREAMING_LABELS = [
        'spotify' => 'Spotify', 'apple' => 'Apple Music', 'deezer' => 'Deezer',
        'youtube' => 'YouTube', 'tidal' => 'Tidal', 'amazon' => 'Amazon Music',
    ];

    /**
     * Botonera de escucha: un botón por servicio, solo con su icono, todos del
     * mismo ancho y repartidos por la celda. El nombre va en aria-label y title.
     * Devuelve '' si no hay enlaces.
     *
     * Un servicio desconocido (un marcha.AUDIO que no es de ninguno de los
     * seis) lleva el altavoz genérico y la etiqueta «Escuchar».
     *
     * @param array<string,string> $enlaces [servicio => url]
     */
    public static function streaming(array $enlaces): string
    {
        if ($enlaces === []) return '';
        /** @var array<string,string>|null $iconos */
        static $iconos = null;
        $iconos ??= require APP_DIR . '/data/iconos_escucha.php';

        // Orden canónico de servicios (el de las etiquetas) y, detrás, el resto.
        $ordenado = array_intersect_key(array_replace(array_fill_keys(array_keys(self::STREAMING_LABELS), null), $enlaces), $enlaces);
        $out = '';
        foreach ($ordenado as $servicio => $url) {
            $label = self::STREAMING_LABELS[$servicio] ?? null;
            $texto = $label !== null ? 'Escuchar en ' . $label : 'Escuchar';
            $svg = isset($iconos[$servicio])
                ? '<svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="' . $iconos[$servicio] . '"/></svg>'
                : self::icono('altavoz');
            $out .= '<a class="stream-' . self::e($servicio) . '" href="' . self::e($url) . '" aria-label="' . self::e($texto)
                . '" title="' . self::e($label ?? 'Escuchar') . '" target="_blank" rel="noopener noreferrer nofollow">' . $svg . '</a>';
        }
        return '<div class="servicios' . (count($ordenado) > 4 ? ' servicios-muchos' : '') . '">' . $out . '</div>';
    }

    /**
     * Filas «Escuchar» de la ficha de marcha: [etiqueta => botonera]. Vacío si
     * no hay dónde oírla.
     *
     * Con la marcha ya antigua ($conVersiones) y grabaciones de las dos épocas
     * salen dos filas: una marcha de 1950 no se toca hoy como se estrenó, y
     * mezclarlas engaña sobre lo que se va a oír. Una versión sin enlaces no
     * lleva fila.
     *
     * @param array{original: array<string,string>, actual: array<string,string>} $porVersion
     * @param string|null $audio  marcha.AUDIO — su servicio se detecta. No lleva
     *                            año de grabación, así que cuenta como versión
     *                            actual, y gana al enlace curado del mismo
     *                            servicio: lo puso una persona en la ficha.
     * @return array<string,string>
     */
    public static function filasEscuchar(array $porVersion, ?string $audio, bool $conVersiones): array
    {
        $original = $porVersion['original'] ?? [];
        $actual = $porVersion['actual'] ?? [];
        $audio = trim((string) $audio);
        if ($audio !== '' && preg_match('~^https?://~i', $audio) === 1) {
            $svc = Media::embedDeUrl($audio)['servicio'] ?? 'otro';
            $actual = [$svc => $audio] + $actual;
        }
        if ($original === [] && $actual === []) return [];
        if (!$conVersiones || $original === []) {
            return ['Escuchar' => self::streaming($actual + $original)];
        }
        $filas = ['Versión original' => self::streaming($original)];
        if ($actual !== []) $filas['Versión actual'] = self::streaming($actual);
        return $filas;
    }

    // ── Piezas del catálogo (rediseño 2026-12-c, ver catalogo.css) ───────────
    private const ICONOS = [
        'disco' => '<circle cx="12" cy="12" r="9.2"/><circle cx="12" cy="12" r="3"/>',
        'altavoz' => '<path d="M4 9.5v5h3.5L12 18.5v-13L7.5 9.5zM15.5 9a4.2 4.2 0 0 1 0 6M18 6.5a8 8 0 0 1 0 11"/>',
        'tambor' => '<ellipse cx="12" cy="8" rx="8" ry="3.2"/><path d="M4 8v8c0 1.8 3.6 3.2 8 3.2s8-1.4 8-3.2V8M4 9l5 9.6M20 9l-5 9.6M12 11.2v8"/>',
        'lupa' => '<circle cx="10.5" cy="10.5" r="6.5"/><path d="M15.5 15.5L21 21"/>',
        'menu' => '<path d="M3 6h18M3 12h18M3 18h18"/>',
    ];

    /** Icono de trazo. Con $texto lo lee un lector de pantalla; sin él, es decorativo. */
    public static function icono(string $nombre, string $texto = ''): string
    {
        return '<svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" '
            . ($texto !== '' ? 'role="img" aria-label="' . self::e($texto) . '">' : 'aria-hidden="true">')
            . self::ICONOS[$nombre] . '</svg>';
    }

    /** Año de cuatro cifras o cadena vacía: lo que no consta se deja en blanco. */
    public static function anio(mixed $v): string
    {
        return preg_match('/^\d{4}$/', (string) $v) === 1 ? (string) $v : '';
    }

    /** 297 → "4' 57''" */
    public static function duracion(mixed $segundos): string
    {
        $s = (int) $segundos;
        return $s > 0 ? intdiv($s, 60) . "' " . str_pad((string) ($s % 60), 2, '0', STR_PAD_LEFT) . "''" : '';
    }

    /**
     * Celda «Audio» de una marcha: disco si está grabada y altavoz si se puede
     * escuchar, en ese orden. Si solo hay uno, queda centrado en la celda.
     */
    public static function audio(mixed $grabaciones, mixed $seEscucha): string
    {
        $out = '';
        foreach (['disco' => [(int) $grabaciones > 0, 'Grabada en disco'], 'altavoz' => [!empty($seEscucha), 'Se puede escuchar']] as $icono => [$hay, $texto]) {
            if ($hay) $out .= '<span title="' . $texto . '">' . self::icono($icono, $texto) . '</span>';
        }
        return $out !== '' ? '<span class="audio">' . $out . '</span>' : '';
    }

    /** Qué significa cada icono de la columna «Audio»; va debajo de la tabla. */
    public static function leyendaAudio(): string
    {
        return '<p class="leyenda"><span>' . self::icono('disco') . ' Grabada en disco</span><span>'
            . self::icono('altavoz') . ' Se puede escuchar</span></p>';
    }

    /** Fila etiqueta / valor de una <dl class="datos">. $valor y $nota ya van escapados. */
    public static function dato(string $etiqueta, string $valor, string $nota = '', string $id = ''): string
    {
        return '<div class="dato"' . ($id !== '' ? ' id="' . self::e($id) . '"' : '') . '><dt>' . self::e($etiqueta) . '</dt><dd><div>' . $valor
            . ($nota !== '' ? '<span class="nota">' . $nota . '</span>' : '') . '</div></dd></div>';
    }

    /**
     * Barra de pestañas: enlaces a las secciones de la propia página. Todo el
     * contenido va en el HTML; catalog.js enseña una sección cada vez y, sin
     * JS, la página se lee entera y la barra hace de índice.
     *
     * @param array<string,string> $pestanas [id de la sección => rótulo]
     */
    public static function pestanas(array $pestanas, string $activa, string $nombre = 'Secciones de la ficha'): string
    {
        $out = '';
        foreach ($pestanas as $id => $rotulo) {
            $out .= '<a href="#' . self::e($id) . '" class="pest pest-' . self::e($id) . ($id === $activa ? ' activa' : '') . '">' . self::e($rotulo) . '</a>';
        }
        return '<div class="pests"><nav data-pestanas aria-label="' . self::e($nombre) . '">' . $out . '</nav></div>';
    }

    private const CORREO = 'contacto@marchasdecristo.com';

    /** El correo para leer sin JS: «contacto (arroba) …». */
    public static function correoLegible(): string
    {
        return self::e(str_replace(['@', '.'], [' (arroba) ', ' (punto) '], self::CORREO));
    }

    /**
     * Atributos de un elemento con el correo. Nunca sale literal en el HTML
     * (anti-recolectores): va invertido y catalog.js lo recompone.
     */
    public static function correoAttrs(string $asunto = '', string $cuerpo = ''): string
    {
        [$usuario, $dominio] = explode('@', self::CORREO, 2);
        return 'data-correo data-u="' . strrev($usuario) . '" data-d="' . strrev($dominio) . '"'
            . ($asunto !== '' ? ' data-asunto="' . self::e($asunto) . '"' : '')
            . ($cuerpo !== '' ? ' data-cuerpo="' . self::e($cuerpo) . '"' : '');
    }

    /** Pie de una ficha: aviso de errores (correo ya rellenado; sin JS, a /contacto) y enlace permanente. */
    public static function permalink(?string $url, string $titulo): string
    {
        if ($url === null || $url === '') return '';
        $correo = self::correoAttrs('Corrección: ' . $titulo, "Ficha: $titulo\n$url\n\nQué hay que corregir:\n\n\nFuente donde se puede contrastar:\n");
        return '<p class="corregir">¿Ves un error o falta algo? <a href="/contacto" ' . $correo . '>Corregir esta ficha por correo</a></p>'
            . '<p class="permalink">Enlace permanente: <a href="' . self::e($url) . '">' . self::e((string) preg_replace('#^https?://#', '', $url)) . '</a></p>';
    }

    /** Enlace de una cabecera de tabla que ordena en el servidor. Sin flechas: el sentido lo dice aria-sort. */
    public static function orden(string $texto, string $href): string
    {
        return '<a rel="nofollow" class="ordena" href="' . self::e($href) . '">' . self::e($texto) . '</a>';
    }

    /** @param string $dato id de la tabla que filtra */
    public static function filtro(string $dato, string $rotulo): string
    {
        return '<div class="filtro"><input type="search" class="filter" placeholder="' . self::e($rotulo) . '" aria-label="' . self::e($rotulo)
            . '" data-filter="' . self::e($dato) . '" data-count="' . self::e($dato) . '-n"><span id="' . self::e($dato) . '-n" role="status"></span></div>';
    }

    /**
     * Paginador de un listado con el selector de resultados por página.
     *
     * @param array<string,string> $criteria criterios activos ('limit' y 'page' no viajan aquí)
     * @param list<int> $opciones tamaños de página; [] si es fijo (los hubs)
     */
    public static function paginador(int $pagina, int $total, int $limit, string $ruta, array $criteria, array $opciones = [10, 20, 50]): string
    {
        $limpios = array_filter($criteria, static fn($v): bool => trim((string) $v) !== '');
        $n = max(1, (int) ceil($total / $limit));
        $url = static function (int $p, int $lim) use ($ruta, $limpios, $opciones): string {
            // La página limpia (sin filtros, tamaño por defecto) es la única
            // indexable: su URL solo lleva ?page (ver Pages::listadoMeta).
            $q = $limpios + ($p > 1 ? ['page' => $p] : []) + ($opciones !== [] && $lim !== 20 ? ['limit' => $lim] : []);
            return $ruta . ($q !== [] ? '?' . http_build_query($q) : '');
        };
        $out = '<nav class="paginador" aria-label="Paginación">';
        if ($n > 1) {
            $out .= '<span class="pag-paginas">';
            $out .= $pagina > 1 ? '<a class="pag-flecha" rel="prev" aria-label="Página anterior" href="' . self::e($url($pagina - 1, $limit)) . '">‹</a>' : '<span class="pag-flecha" aria-hidden="true"></span>';
            foreach (self::pageList($pagina, $n) as $p) {
                if ($p === '…') $out .= '<span>…</span>';
                elseif ($p === $pagina) $out .= '<strong aria-current="page">' . $p . '</strong>';
                else $out .= '<a href="' . self::e($url((int) $p, $limit)) . '">' . $p . '</a>';
            }
            if ($pagina < $n) $out .= '<a class="pag-flecha" rel="next" aria-label="Página siguiente" href="' . self::e($url($pagina + 1, $limit)) . '">›</a>';
            $out .= '</span>';
        }
        if ($opciones !== [] && $total > min($opciones)) {
            $out .= '<span class="pag-tam">Por página ';
            foreach ($opciones as $o) {
                $out .= $o === $limit ? '<strong>' . $o . '</strong>' : '<a rel="nofollow" href="' . self::e($url(1, $o)) . '">' . $o . '</a>';
            }
            $out .= '</span>';
        }
        return $out . '</nav>';
    }

    // ── Pagination ───────────────────────────────────────────────────────────
    /**
     * $includeLimit=false omite el parámetro `limit` de las URLs (hubs con tamaño
     * de página fijo: así solo existe una URL por página, sin variantes duplicadas).
     */
    public static function pagination(int $currentPage, int $totalRows, int $limit, string $basePath, array $criteria, bool $includeLimit = true): string
    {
        $totalPages = (int) ceil($totalRows / $limit);
        if ($totalPages <= 1) return '';

        $url = static function (int $page) use ($basePath, $criteria, $limit, $includeLimit): string {
            $params = array_merge($criteria, ['page' => (string) $page]);
            if ($includeLimit) {
                $params['limit'] = (string) $limit;
            }
            return $basePath . '?' . http_build_query($params);
        };

        $out = '<nav class="pagination" aria-label="Paginación">';
        if ($currentPage > 1) {
            $out .= '<a class="btn btn-sm btn-ghost" href="' . self::e($url($currentPage - 1)) . '">‹ Anterior</a>';
        }
        foreach (self::pageList($currentPage, $totalPages) as $p) {
            if ($p === '…') {
                $out .= '<span class="ellipsis">…</span>';
            } else {
                $cls = $p === $currentPage ? 'btn btn-sm btn-neutral' : 'btn btn-sm btn-ghost';
                $out .= '<a class="' . $cls . '" href="' . self::e($url((int) $p)) . '">' . $p . '</a>';
            }
        }
        if ($currentPage < $totalPages) {
            $out .= '<a class="btn btn-sm btn-ghost" href="' . self::e($url($currentPage + 1)) . '">Siguiente ›</a>';
        }
        return $out . '</nav>';
    }

    /** @return list<int|string> */
    private static function pageList(int $current, int $total): array
    {
        if ($total <= 7) return range(1, $total);
        $pages = [1];
        if ($current > 3) $pages[] = '…';
        for ($p = max(2, $current - 1); $p <= min($total - 1, $current + 1); $p++) $pages[] = $p;
        if ($current < $total - 2) $pages[] = '…';
        $pages[] = $total;
        return $pages;
    }

    // ── CdList ───────────────────────────────────────────────────────────────
    public static function cdList(array $disco): string
    {
        $coverSrc = self::coverSrc((int) $disco['ID_DISCO']);
        $discoPath = Slug::buildDetailPath('disco', $disco['ID_DISCO'], (string) $disco['NOMBRE_CD']);
        $hasBanda = !empty($disco['ID_BANDA']) && !empty($disco['BANDA']);
        $bandaPath = $hasBanda ? Slug::buildDetailPath('banda', $disco['ID_BANDA'], (string) $disco['BANDA']) : null;

        if ($hasBanda) {
            $sub = '<a class="link" href="' . self::e($bandaPath) . '">' . self::e($disco['BANDA']) . '</a>';
        } elseif (!empty($disco['DISCOS']) && (int) $disco['DISCOS'] > 1) {
            $sub = self::e($disco['DISCOS']) . ' CDs, ' . self::e($disco['PISTAS'] ?? '') . ' marchas';
        } else {
            $sub = self::e($disco['PISTAS'] ?? '') . ' marchas';
        }

        return '<ul class="cdlist">'
            . '<li class="cdlist-row">'
            . '<div class="cdlist-cover"><a href="' . self::e($discoPath) . '">'
            . self::cover($coverSrc, "Portada del disco '" . $disco['NOMBRE_CD'] . "'", 'cover-thumb', 51) . '</a></div>'
            . '<div class="cdlist-main"><a class="cdlist-title link" href="' . self::e($discoPath) . '">'
            . self::e($disco['NOMBRE_CD']) . '</a>'
            . '<div class="cdlist-sub">' . $sub . '</div></div>'
            . '<div class="cdlist-date">' . self::e($disco['FECHA_CD']) . '</div>'
            . '</li></ul>';
    }

    // ── Timeline (banda) ─────────────────────────────────────────────────────
    public static function timeline(array $banda): string
    {
        $fund = (int) ($banda['FECHA_FUND'] ?? 0);
        $ext = $banda['FECHA_EXT'] ?? null;
        $path = Slug::buildDetailPath('banda', $banda['ID_BANDA'], (string) $banda['NOMBRE_BREVE']);
        $endLabel = $ext !== null ? self::e($ext) : 'Hoy';

        $out = '<ul class="timeline">';
        $out .= '<li><span class="tl-date">' . ($fund > 1800 ? $fund : 's/f') . '</span>'
            . '<span class="tl-dot"></span>'
            . '<span class="tl-box"><a class="link" href="' . self::e($path) . '">' . self::e($banda['NOMBRE_BREVE']) . '</a></span></li>';
        $out .= '<li><span class="tl-date">' . $endLabel . '</span>'
            . '<span class="tl-dot"></span>'
            . ($ext !== null ? '<span class="tl-box">Desaparece la banda</span>' : '') . '</li>';
        return $out . '</ul>';
    }

    // ── Linaje (árbol genealógico de la banda) ───────────────────────────────
    private const LN_CARD = 170;   // ancho de tarjeta (px), debe coincidir con .ln-card en app.css
    private const LN_GAP = 22;     // separación entre tarjetas (px)
    private const LN_SIDE = 210;   // reserva lateral para juveniles/madre (px)

    private static function lnYear(mixed $v): int
    {
        return (int) $v;
    }

    /** "1978–1986", "1991–", "s/f–2000"… */
    private static function lnYears(mixed $fund, mixed $ext): string
    {
        $f = self::lnYear($fund);
        $e = self::lnYear($ext);
        $s = $f > 1800 ? (string) $f : 's/f';
        return $e > 1800 ? $s . '–' . $e : $s . '–';
    }

    private static function lnCard(array $n, bool $focus = false, string $extra = ''): string
    {
        $years = self::lnYears($n['FUND'] ?? null, $n['EXT'] ?? null);
        $name = self::e($n['NOMBRE'] ?? '');
        if ($focus) {
            $inner = '<span class="ln-name">' . $name . '</span>';
        } else {
            $path = Slug::buildDetailPath('banda', $n['ID'], (string) ($n['NOMBRE'] ?? ''));
            $inner = '<a class="ln-name" href="' . self::e($path) . '">' . $name . '</a>';
        }
        $chip = '';
        if (!$focus && isset($n['TIPO'])) {
            $labels = ['renombrado' => 'Renombrada', 'fusion' => 'Fusión', 'division' => 'División'];
            $chip = '<span class="ln-chip ' . self::e($n['TIPO']) . '">' . ($labels[$n['TIPO']] ?? self::e($n['TIPO'])) . '</span>';
        }
        return '<div class="ln-card ' . ($focus ? 'is-focus' : '') . ' ' . $extra . '">'
            . $chip . $inner . '<span class="ln-yr">' . self::e($years) . '</span></div>';
    }

    /** Centros x (px) de las tarjetas de una fila de $n elementos, centrada en $w. */
    private static function lnCenters(int $n, int $w): array
    {
        $rowW = $n * self::LN_CARD + max(0, $n - 1) * self::LN_GAP;
        $left = ($w - $rowW) / 2;
        $c = [];
        for ($k = 0; $k < $n; $k++) {
            $c[] = $left + $k * (self::LN_CARD + self::LN_GAP) + self::LN_CARD / 2;
        }
        return $c;
    }

    /** Conector SVG entre una fila superior y una inferior; color según el tipo de arista. */
    private static function lnBracket(int $nUpper, int $nLower, string $tipo, int $w): string
    {
        $h = 34;
        $rail = 17;
        $cu = self::lnCenters($nUpper, $w);
        $cl = self::lnCenters($nLower, $w);
        $lines = '';
        foreach ($cu as $x) $lines .= '<line x1="' . $x . '" y1="0" x2="' . $x . '" y2="' . $rail . '"/>';
        foreach ($cl as $x) $lines .= '<line x1="' . $x . '" y1="' . $rail . '" x2="' . $x . '" y2="' . $h . '"/>';
        $all = array_merge($cu, $cl);
        if (count($all) > 1) {
            $lines .= '<line x1="' . min($all) . '" y1="' . $rail . '" x2="' . max($all) . '" y2="' . $rail . '"/>';
        }
        $cls = in_array($tipo, ['renombrado', 'fusion', 'division'], true) ? $tipo : 'renombrado';
        return '<svg class="ln-svg ' . $cls . '" width="' . $w . '" height="' . $h . '" aria-hidden="true">' . $lines . '</svg>';
    }

    /** Tipo dominante de una fila (para colorear el conector): fusión > división > renombrado. */
    private static function lnRowTipo(array $nodes): string
    {
        $t = array_column($nodes, 'TIPO');
        if (in_array('fusion', $t, true)) return 'fusion';
        if (in_array('division', $t, true)) return 'division';
        return 'renombrado';
    }

    private static function lnRow(array $nodes): string
    {
        $cards = '';
        foreach ($nodes as $n) $cards .= self::lnCard($n);
        return '<div class="ln-row">' . $cards . '</div>';
    }

    /**
     * Árbol de linaje de la banda. $l viene de Repo::bandaLinaje().
     * @param array{focus:array,up:list<list<array>>,down:list<list<array>>,juveniles:list<array>,madres:list<array>} $l
     */
    public static function linaje(array $l): string
    {
        $up = $l['up'];
        $down = $l['down'];
        $focus = $l['focus'];
        $juv = $l['juveniles'];
        $mad = $l['madres'];

        // Ancho del contenedor: la fila más ancha; y reserva lateral si hay juveniles/madre.
        $w = self::LN_CARD;
        foreach (array_merge($up, $down) as $lvl) {
            $w = max($w, count($lvl) * self::LN_CARD + (count($lvl) - 1) * self::LN_GAP);
        }
        if ($juv !== [] || $mad !== []) $w = max($w, self::LN_CARD + 2 * self::LN_SIDE);
        $w = (int) $w;

        $out = '';

        // Predecesoras: de la más antigua (arriba) a las inmediatas, con conector a la de abajo.
        for ($i = count($up) - 1; $i >= 0; $i--) {
            $out .= self::lnRow($up[$i]);
            $lowerN = $i > 0 ? count($up[$i - 1]) : 1;
            $out .= self::lnBracket(count($up[$i]), $lowerN, self::lnRowTipo($up[$i]), $w);
        }

        // Fila del foco (con juveniles a la derecha y madre a la izquierda).
        $sideR = '';
        foreach ($juv as $j) {
            $sideR .= '<span class="ln-ylink"><span class="ln-dash"></span><span class="ln-ytag">juvenil</span></span>'
                . self::lnCard(['ID' => $j['ID_BANDA'], 'NOMBRE' => $j['NOMBRE_BREVE'], 'LOC' => $j['LOCALIDAD'],
                    'FUND' => $j['FECHA_INICIO'], 'EXT' => $j['FECHA_FIN']], false, 'is-youth');
        }
        $sideL = '';
        foreach ($mad as $m) {
            $sideL .= self::lnCard(['ID' => $m['ID_BANDA'], 'NOMBRE' => $m['NOMBRE_BREVE'], 'LOC' => $m['LOCALIDAD'],
                    'FUND' => $m['FECHA_INICIO'], 'EXT' => $m['FECHA_FIN']], false, 'is-youth')
                . '<span class="ln-ylink"><span class="ln-ytag">juvenil de</span><span class="ln-dash"></span></span>';
        }
        $focusNode = ['ID' => $focus['ID_BANDA'], 'NOMBRE' => $focus['NOMBRE_BREVE'],
            'FUND' => $focus['FECHA_FUND'], 'EXT' => $focus['FECHA_EXT']];
        $out .= '<div class="ln-focusrow">'
            . '<div class="ln-side ln-side-left">' . $sideL . '</div>'
            . self::lnCard($focusNode, true)
            . '<div class="ln-side ln-side-right">' . $sideR . '</div>'
            . '</div>';

        // Sucesoras: de las inmediatas hacia abajo.
        for ($i = 0; $i < count($down); $i++) {
            $upperN = $i === 0 ? 1 : count($down[$i - 1]);
            $out .= self::lnBracket($upperN, count($down[$i]), self::lnRowTipo($down[$i]), $w);
            $out .= self::lnRow($down[$i]);
        }

        return '<div class="lin"><div class="lin-inner" style="width:' . $w . 'px">' . $out . '</div></div>';
    }
}
