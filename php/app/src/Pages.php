<?php

declare(strict_types=1);

namespace App;

use Throwable;

/**
 * Controladores de las páginas públicas. Ports de los Server Components (app/.../page.tsx).
 */
final class Pages
{
    private static function base(): string
    {
        return rtrim((string) ($GLOBALS['config']['site_url'] ?? 'https://marchasdecristo.com'), '/');
    }

    /**
     * Secciones aún no publicadas fuera de local (dedicatorias, estado del
     * catálogo y acompañamientos): ver App\Secciones, que es donde se lista el
     * porqué de cada una y desde donde se republican. Aquí solo se consulta,
     * en las cuatro superficies que hay que apagar a la vez: la ruta (404), el
     * nav (layout.php), el sitemap y llms.txt.
     */
    private static function seccionVisible(string $seccion): bool
    {
        return Secciones::visible($seccion);
    }

    /** Principal, o de "Otras localidades" en un entorno donde se publican. */
    private static function localidadAcompVisible(string $localidad): bool
    {
        return Repo::esLocalidadAcompPrincipal($localidad) || self::seccionVisible(Secciones::ACOMPANAMIENTOS_OTRAS);
    }

    /** @return array{0:array<string,string>,1:bool,2:int,3:int} [criteria, hasQuery, page, limit] */
    private static function searchParams(): array
    {
        $flat = $_GET;
        unset($flat['page'], $flat['limit']);
        $criteria = [];
        $hasQuery = false;
        foreach ($flat as $k => $v) {
            if (!is_string($v)) continue;
            $criteria[$k] = $v;
            if (trim($v) !== '') $hasQuery = true;
        }
        $page = max(1, (int) ($_GET['page'] ?? 1));
        $limitIn = (int) ($_GET['limit'] ?? 20);
        $limit = in_array($limitIn, [10, 20, 50], true) ? $limitIn : 20;
        return [$criteria, $hasQuery, $page, $limit];
    }

    /**
     * Robots y canonical de los exploradores: indexable solo la versión limpia y
     * su ?page=N dentro de rango. Cualquier otro parámetro (filtros, orden, limit…)
     * genera combinaciones infinitas → noindex, follow (los enlaces a fichas se
     * siguen rastreando).
     * @return array{noindex:bool,canonical?:string}
     */
    private static function listadoMeta(string $path, int $page, int $totalRows, int $limit): array
    {
        $extra = array_diff(array_keys($_GET), ['page']);
        $paginas = max(1, (int) ceil($totalRows / max(1, $limit)));
        $pageRaw = $_GET['page'] ?? null;
        $pageOk = $pageRaw === null
            || (is_string($pageRaw) && ctype_digit($pageRaw) && (int) $pageRaw >= 1 && $page <= $paginas);
        if ($extra !== [] || !$pageOk) {
            return ['noindex' => true];
        }
        return [
            'noindex' => false,
            'canonical' => self::base() . $path . ($page > 1 ? '?page=' . $page : ''),
        ];
    }

    // ── Home ──────────────────────────────────────────────────────────────────
    public static function home(): void
    {
        Http::cachePublic(1800);
        $minHub = static fn(array $r): bool => (int) $r['N'] >= Repo::HUB_MIN_MARCHAS;
        $hubAniosVivos = array_values(array_filter(Repo::hubAnios(), $minHub));
        $hubEstilosVivos = array_values(array_filter(Repo::hubEstilos(), $minHub));
        $hubProvinciasVivas = array_values(array_filter(Repo::hubProvincias(), $minHub));
        $marchaDelDia = self::marchaDelDia();

        View::render('home', [
            'ultimas' => Repo::fetchUltimas(),
            // El recuento de acompañamientos es el mismo que da su índice.
            'estado' => [...Repo::fetchEstado(), 'ACOMPANAMIENTOS' => array_sum(array_map(
                static fn(array $ls): int => array_sum(array_column($ls, 'n')), self::acompPorProvincia()))],
            'marchaDelDia' => $marchaDelDia,
            'sugerencias' => self::homeSugerencias(
                $marchaDelDia,
                $hubEstilosVivos,
                // Más recientes primero: hubAnios() viene ordenado ASC por año.
                array_slice(array_reverse($hubAniosVivos), 0, 6),
                $hubProvinciasVivas
            ),
        ], [
            'title' => 'Marchas de Cristo — Música procesional',
            'canonical' => self::base() . '/',
            'description' => 'Descubre marchas procesionales, compositores, bandas y discos de música de Semana Santa.',
        ]);
    }

    /**
     * Selección determinista por fecha (UTC): el mismo día del calendario
     * siempre da la misma marcha, sin trabajo editorial ni estado que
     * mantener. Cambia de un día para otro porque cambia el "seed", no por
     * ningún cron ni tabla de programación.
     */
    private static function marchaDelDia(): ?array
    {
        $ids = Repo::marchaDelDiaCandidatos();
        if ($ids === []) {
            return null;
        }
        $seed = (int) gmdate('Ymd');
        $id = (string) $ids[$seed % count($ids)];
        return Repo::fetchMarcha($id);
    }

    /**
     * Hasta 8 accesos de descubrimiento para la columna estrecha de la home.
     * Primero los tres directamente relacionados con la marcha del día: el
     * año de la composición (hub), su compositor y su banda de estreno
     * (fichas directas, no hubs). Completa con enlaces generales de
     * catálogo (estilo/año/provincia/dedicatorias), sin repetir href.
     *
     * @param array<string,mixed>|null $mdd
     * @param list<array{K:string,N:int}> $hubEstilos
     * @param list<array{K:int,N:int}> $hubAniosRecientes
     * @param list<array{K:string,N:int}> $hubProvincias
     * @return list<array{href:string,label:string,cnt:?int,note:?string}>
     */
    private static function homeSugerencias(?array $mdd, array $hubEstilos, array $hubAniosRecientes, array $hubProvincias): array
    {
        $out = [];
        $seen = [];
        $add = static function (string $href, string $label, ?int $cnt, ?string $note = null) use (&$out, &$seen): void {
            if (isset($seen[$href]) || count($out) >= 8) return;
            $seen[$href] = true;
            $out[] = ['href' => $href, 'label' => $label, 'cnt' => $cnt, 'note' => $note];
        };

        if ($mdd !== null) {
            $anio = (string) ($mdd['FECHA'] ?? '');
            if (preg_match('/^\d{4}$/', $anio) === 1) {
                $add(self::anioHubPath($anio), "Marchas de $anio", (int) ($mdd['N_MISMO_ANIO'] ?? 0));
            }
            $primerAutor = ($mdd['AUTOR'] ?? [])[0] ?? null;
            if ($primerAutor !== null) {
                $add(
                    Slug::buildDetailPath('autor', $primerAutor['autorId'], (string) $primerAutor['nombre']),
                    (string) $primerAutor['nombre'],
                    null,
                    'compositor'
                );
            }
            if (!empty($mdd['BANDA_ESTRENO']) && !empty($mdd['BANDA_NOMBRE'])) {
                $add(
                    Slug::buildDetailPath('banda', $mdd['BANDA_ESTRENO'], (string) $mdd['BANDA_NOMBRE']),
                    (string) $mdd['BANDA_NOMBRE'],
                    null,
                    'banda de estreno'
                );
            }
        }

        foreach ($hubEstilos as $e) {
            $path = self::estiloHubPath((string) $e['K']);
            $label = self::estiloHubLabel((string) $e['K']);
            if ($path !== null && $label !== null) $add($path, 'Marchas de ' . $label, (int) $e['N']);
        }
        foreach ($hubAniosRecientes as $a) {
            $add(self::anioHubPath($a['K']), 'Marchas de ' . $a['K'], (int) $a['N']);
        }
        foreach ($hubProvincias as $pr) {
            $add(self::provinciaHubPath((string) $pr['K']), 'Marchas de la provincia de ' . $pr['K'], (int) $pr['N']);
        }
        if (self::seccionVisible(Secciones::DEDICATORIAS)) {
            $add('/dedicatorias', 'Dedicatorias — advocaciones y hermandades', null);
        }

        return $out;
    }

    // ── Listados / buscadores ─────────────────────────────────────────────────
    public static function marchaList(): void
    {
        [$criteria, $hasQuery, $page, $limit] = self::searchParams();
        // El explorador lista siempre (sin filtros = catálogo completo paginado).
        $qs = http_build_query($criteria);
        $result = Repo::searchMarchas($qs, $page, $limit);
        $facets = Repo::marchaFacets($qs);
        $hasQuery ? Http::noStore() : Http::cachePublic(3600);
        View::render('marcha_list', compact('criteria', 'result', 'page', 'limit', 'facets'), [
            'title' => 'Marchas procesionales de Semana Santa: catálogo y buscador — Marchas de Cristo',
            'description' => 'Catálogo de marchas procesionales de Semana Santa: busca por título, compositor, dedicatoria, localidad o provincia, y escucha sus grabaciones.',
            ...self::listadoMeta('/marcha', $page, (int) $result['totalRows'], $limit),
        ]);
    }

    public static function autorList(): void
    {
        [$criteria, $hasQuery, $page, $limit] = self::searchParams();
        // Explorador: lista siempre (sin filtros = catálogo completo paginado),
        // igual que bandaList y discoList. Antes devolvía null sin búsqueda y
        // /autor era un campo de texto sobre una pantalla en blanco: 927
        // compositores detrás de un formulario que no decía qué había dentro.
        $result = Repo::searchAutores(http_build_query($criteria), $page, $limit);
        $hasQuery ? Http::noStore() : Http::cachePublic(3600);
        View::render('autor_list', compact('criteria', 'result', 'page', 'limit'), [
            'title' => 'Buscador de compositores — Marchas de Cristo',
            'description' => 'Busca compositores de música procesional por nombre.',
            ...self::listadoMeta('/autor', $page, (int) $result['totalRows'], $limit),
        ]);
    }

    public static function bandaList(): void
    {
        [$criteria, $hasQuery, $page, $limit] = self::searchParams();
        // Explorador: lista siempre (sin filtros = catálogo completo paginado).
        $qs = http_build_query($criteria);
        $result = Repo::searchBandas($qs, $page, $limit);
        $facets = Repo::bandaFacets($qs);
        $hasQuery ? Http::noStore() : Http::cachePublic(3600);
        View::render('banda_list', compact('criteria', 'result', 'page', 'limit', 'facets'), [
            'title' => 'Buscador de bandas — Marchas de Cristo',
            'description' => 'Busca bandas de cornetas y tambores y agrupaciones musicales por nombre, localidad y provincia.',
            ...self::listadoMeta('/banda', $page, (int) $result['totalRows'], $limit),
        ]);
    }

    public static function discoList(): void
    {
        [$criteria, $hasQuery, $page, $limit] = self::searchParams();
        // Explorador: lista siempre (sin filtros = catálogo completo paginado).
        $qs = http_build_query($criteria);
        $result = Repo::searchDiscos($qs, $page, $limit);
        $facets = Repo::discoFacets($qs);
        $hasQuery ? Http::noStore() : Http::cachePublic(3600);
        View::render('disco_list', compact('criteria', 'result', 'page', 'limit', 'facets'), [
            'title' => 'Buscador de discos — Marchas de Cristo',
            'description' => 'Busca discos de música procesional de Semana Santa por nombre.',
            ...self::listadoMeta('/disco', $page, (int) $result['totalRows'], $limit),
        ]);
    }

    // ── Hubs de catálogo indexables: año / estilo / provincia (C1) ───────────
    // A diferencia del explorador /marcha con filtros (noindex: combinaciones de query
    // infinitas), cada hub tiene URL propia estable, título/description propios
    // y entra en el sitemap. Son la escalera de indexación hacia las fichas.

    /** Slug público ↔ valor de BD de los hubs de estilo. */
    private const ESTILO_HUBS = [
        'cornetas-y-tambores' => ['db' => 'CCTT', 'label' => 'cornetas y tambores'],
        'agrupacion-musical'  => ['db' => 'AM', 'label' => 'agrupación musical'],
    ];

    /**
     * Hubs de advocación (familias de dedicatorias): agrupan por la palabra
     * clave de la dedicatoria todas las hermandades de España que la comparten
     * («la Esperanza» de Triana, Málaga, Córdoba…). Responden a búsquedas
     * genéricas («marchas de la esperanza», «marcha cautivo») que ningún hub de
     * hermandad concreta puede captar. slug => [palabra en dedicatoria, «a …» + nombre].
     */
    private const ADVOCACION_HUBS = [
        'esperanza'    => ['term' => 'esperanza',    'label' => 'la Esperanza'],
        'cautivo'      => ['term' => 'cautivo',      'label' => 'el Cautivo'],
        'amor'         => ['term' => 'amor',         'label' => 'el Amor'],
        'amargura'     => ['term' => 'amargura',     'label' => 'la Amargura'],
        'angustias'    => ['term' => 'angustias',    'label' => 'las Angustias'],
        'dolores'      => ['term' => 'dolores',      'label' => 'los Dolores'],
        'soledad'      => ['term' => 'soledad',      'label' => 'la Soledad'],
        'nazareno'     => ['term' => 'nazareno',     'label' => 'Jesús Nazareno'],
        'gran-poder'   => ['term' => 'gran poder',   'label' => 'el Gran Poder'],
        'macarena'     => ['term' => 'macarena',     'label' => 'la Macarena'],
        'misericordia' => ['term' => 'misericordia', 'label' => 'la Misericordia'],
        'penas'        => ['term' => 'penas',        'label' => 'las Penas'],
        'rosario'      => ['term' => 'rosario',      'label' => 'el Rosario'],
        'resurreccion' => ['term' => 'resurreccion', 'label' => 'la Resurrección'],
    ];

    /** «a la Esperanza», «al Cautivo»: contrae «a el». */
    private static function aAdvocacion(string $label): string
    {
        return str_starts_with($label, 'el ') ? 'al ' . substr($label, 3) : 'a ' . $label;
    }

    /** Hubs de advocación con sustancia: slug => [label, N]. @return array<string,array{label:string,N:int}> */
    private static function advocacionesVivas(): array
    {
        $out = [];
        foreach (self::ADVOCACION_HUBS as $slug => $def) {
            $n = Repo::contarAdvocacion($def['term']);
            if ($n >= Repo::HUB_MIN_MARCHAS) $out[$slug] = ['label' => $def['label'], 'N' => $n];
        }
        return $out;
    }

    /** Alias cortos aceptados con redirección 308 al slug canónico. */
    private const ESTILO_ALIAS = ['cctt' => 'cornetas-y-tambores', 'am' => 'agrupacion-musical'];

    public static function anioHubPath(string|int $anio): string
    {
        return '/marcha/ano/' . $anio;
    }

    public static function rankingsAnioPath(string|int $anio): string
    {
        return '/rankings/' . $anio;
    }

    public static function aniversariosAnioPath(string|int $anio): string
    {
        return '/aniversarios/' . $anio;
    }

    public static function provinciaHubPath(string $provincia): string
    {
        return '/marcha/provincia/' . Slug::slugify($provincia);
    }

    /** Ruta del hub para un valor de BD ('CCTT'/'AM'), o null si no es un estilo conocido. */
    public static function estiloHubPath(?string $db): ?string
    {
        foreach (self::ESTILO_HUBS as $slug => $def) {
            if ($def['db'] === $db) {
                return '/marcha/estilo/' . $slug;
            }
        }
        return null;
    }

    /** Etiqueta pública de un estilo de BD ('CCTT' → 'cornetas y tambores'). */
    public static function estiloHubLabel(?string $db): ?string
    {
        foreach (self::ESTILO_HUBS as $def) {
            if ($def['db'] === $db) {
                return $def['label'];
            }
        }
        return null;
    }

    public static function marchaAnioHub(array $p): void
    {
        $anio = (string) $p['anio'];
        if (preg_match('/^\d{4}$/', $anio) !== 1) {
            Http::notFound();
        }
        $page = max(1, (int) ($_GET['page'] ?? 1));
        $result = Repo::marchasDeAnio($anio, $page);
        $n = (int) $result['totalRows'];

        // Año anterior/siguiente con marchas, para tejer la malla de hubs.
        $prev = null;
        $next = null;
        foreach (Repo::hubAnios() as $a) {
            if ((int) $a['K'] < (int) $anio) {
                $prev = $a;
            } elseif ((int) $a['K'] > (int) $anio) {
                $next = $a;
                break;
            }
        }
        $vease = [];
        if ($prev !== null) {
            $vease[] = ['href' => self::anioHubPath($prev['K']), 'label' => 'Marchas de ' . $prev['K'], 'cnt' => (int) $prev['N']];
        }
        if ($next !== null) {
            $vease[] = ['href' => self::anioHubPath($next['K']), 'label' => 'Marchas de ' . $next['K'], 'cnt' => (int) $next['N']];
        }
        $vease[] = ['href' => self::rankingsAnioPath($anio), 'label' => "Rankings de $anio", 'cnt' => null];
        // Aniversario redondo (N-09): si las marchas de este año cumplen 25/50/
        // .../200 años en el año en curso, tejer el enlace hacia esa página.
        $anioActual = (int) gmdate('Y');
        $cumple = $anioActual - (int) $anio;
        if ($cumple > 0 && $cumple % 25 === 0 && in_array($cumple, Repo::ANIVERSARIO_TRAMOS, true)) {
            $vease[] = ['href' => self::aniversariosAnioPath($anioActual), 'label' => "Cumplen $cumple años en $anioActual", 'cnt' => null];
        }
        $vease[] = ['href' => '/marcha?fechaDesde=' . $anio . '&fechaHasta=' . $anio, 'label' => 'Afinar la búsqueda en el explorador', 'cnt' => null];

        $desc = $n === 1
            ? "La marcha procesional compuesta en $anio, con su compositor, banda de estreno y grabaciones."
            : "Catálogo de las $n marchas procesionales compuestas en $anio, con sus compositores, bandas de estreno y grabaciones.";

        // Anuario (N-08): resumen editorial del año, reutilizando las mismas
        // queries que alimentan /rankings/{año} — solo el primer puesto de
        // cada una, a modo de titular. Se omite en años thin: con 1-2
        // marchas el "compositor con más obras" es solo el autor de la única
        // fila que ya se ve en la tabla, no aporta nada nuevo.
        $anuario = null;
        if ($n >= Repo::HUB_MIN_MARCHAS) {
            $anuario = [
                'autor' => Repo::fetchMasAutorAnio($anio)[0] ?? null,
                'estreno' => Repo::fetchMasEstrenoAnio($anio)[0] ?? null,
                'grabada' => (Repo::fetchMasGrabadaAnio($anio)[0] ?? null),
            ];
        }

        self::renderMarchaHub([
            'path' => self::anioHubPath($anio),
            'criterios' => ['fechaDesde' => $anio, 'fechaHasta' => $anio],
            'h1' => "Marchas procesionales de $anio",
            'sobre' => 'Marchas procesionales de',
            'crumb' => $anio,
            'title' => "Marchas procesionales de $anio — Marchas de Cristo",
            'description' => $desc,
            'result' => $result,
            'page' => $page,
            'vease' => $vease,
            'anuario' => $anuario,
        ]);
    }

    public static function marchaEstiloHub(array $p): void
    {
        $slug = mb_strtolower((string) $p['slug'], 'UTF-8');
        if (isset(self::ESTILO_ALIAS[$slug])) {
            Http::redirect('/marcha/estilo/' . self::ESTILO_ALIAS[$slug]);
        }
        $def = self::ESTILO_HUBS[$slug] ?? null;
        if ($def === null) {
            Http::notFound();
        }
        $page = max(1, (int) ($_GET['page'] ?? 1));
        $result = Repo::marchasDeEstilo($def['db'], $page);
        $n = (int) $result['totalRows'];

        $vease = [];
        foreach (Repo::hubEstilos() as $e) {
            if ($e['K'] !== $def['db'] && ($path = self::estiloHubPath((string) $e['K'])) !== null) {
                $otro = self::ESTILO_HUBS[substr($path, strlen('/marcha/estilo/'))]['label'] ?? (string) $e['K'];
                $vease[] = ['href' => $path, 'label' => 'Marchas de ' . $otro, 'cnt' => (int) $e['N']];
            }
        }
        $vease[] = ['href' => '/marcha', 'label' => 'Explorador completo de marchas', 'cnt' => null];

        $desc = "Catálogo de las $n marchas procesionales de {$def['label']} de Semana Santa, con sus compositores, bandas de estreno y grabaciones para escuchar.";
        self::renderMarchaHub([
            'path' => '/marcha/estilo/' . $slug,
            'criterios' => ['estilo' => $def['db']],
            'h1' => 'Marchas de ' . $def['label'],
            'sobre' => 'Marchas de',
            'crumb' => ucfirst($def['label']),
            'title' => 'Marchas de ' . $def['label'] . ' — catálogo de Semana Santa · Marchas de Cristo',
            'description' => $desc,
            'result' => $result,
            'page' => $page,
            'vease' => $vease,
        ]);
    }

    public static function marchaAdvocacionHub(array $p): void
    {
        $slug = mb_strtolower((string) $p['slug'], 'UTF-8');
        $def = self::ADVOCACION_HUBS[$slug] ?? null;
        if ($def === null) {
            Http::notFound();
        }
        $page = max(1, (int) ($_GET['page'] ?? 1));
        $result = Repo::marchasDeAdvocacion($def['term'], $page);
        $n = (int) $result['totalRows'];

        $vease = [];
        foreach (self::advocacionesVivas() as $otro => $o) {
            if ($otro !== $slug) {
                $vease[] = ['href' => '/marcha/advocacion/' . $otro, 'label' => 'Marchas dedicadas ' . self::aAdvocacion($o['label']), 'cnt' => $o['N']];
            }
        }
        if (self::seccionVisible(Secciones::DEDICATORIAS)) {
            $vease[] = ['href' => '/dedicatorias', 'label' => 'Todas las hermandades y advocaciones', 'cnt' => null];
        }

        $desc = "Las $n marchas procesionales dedicadas " . self::aAdvocacion($def['label']) . " en las distintas hermandades de España,"
            . ' con sus compositores, bandas de estreno y grabaciones para escuchar.';
        self::renderMarchaHub([
            'path' => '/marcha/advocacion/' . $slug,
            'h1' => 'Marchas dedicadas ' . self::aAdvocacion($def['label']),
            'sobre' => 'Marchas dedicadas',
            'crumb' => ucfirst($def['label']),
            'title' => 'Marchas dedicadas ' . self::aAdvocacion($def['label']) . ' — Semana Santa · Marchas de Cristo',
            'description' => $desc,
            'result' => $result,
            'page' => $page,
            'vease' => $vease,
        ]);
    }

    public static function marchaProvinciaHub(array $p): void
    {
        $raw = (string) $p['slug'];
        $slug = Slug::slugify($raw);
        $prov = null;
        foreach (Repo::hubProvincias() as $r) {
            if (Slug::slugify((string) $r['K']) === $slug) {
                $prov = $r;
                break;
            }
        }
        if ($prov === null) {
            Http::notFound();
        }
        if ($raw !== $slug) {
            Http::redirect(self::provinciaHubPath((string) $prov['K']));
        }
        $page = max(1, (int) ($_GET['page'] ?? 1));
        $nombre = (string) $prov['K'];
        $result = Repo::marchasDeProvincia($nombre, $page);
        $n = (int) $result['totalRows'];

        $vease = [['href' => '/marcha?provincia=' . rawurlencode($nombre), 'label' => 'Afinar la búsqueda en el explorador', 'cnt' => null]];

        $desc = $n === 1
            ? "La marcha procesional de la provincia de $nombre, con su compositor, banda de estreno y grabaciones."
            : "Catálogo de las $n marchas procesionales de la provincia de $nombre, con sus compositores, bandas de estreno y grabaciones.";
        self::renderMarchaHub([
            'path' => self::provinciaHubPath($nombre),
            'criterios' => ['provincia' => $nombre],
            'h1' => "Marchas procesionales de $nombre",
            'sobre' => 'Marchas procesionales de',
            'crumb' => $nombre,
            'title' => "Marchas procesionales de la provincia de $nombre — Marchas de Cristo",
            'description' => $desc,
            'result' => $result,
            'page' => $page,
            'vease' => $vease,
        ]);
    }

    /**
     * Render común de los hubs: 404 si no hay marchas o la página se pasa,
     * canónica limpia (page 1) o con ?page=N, noindex si el hub es thin,
     * JSON-LD CollectionPage + breadcrumbs.
     *
     * 'sobre' es el arranque del h1 que la página pinta en pequeño. 'criterios'
     * es el mismo conjunto como filtros de /marcha, para buscar dentro de él;
     * las advocaciones no lo llevan: /marcha no busca por palabra entera.
     *
     * @param array{path:string,h1:string,sobre:string,crumb:string,title:string,description:string,
     *              result:array,page:int,vease:list<array{href:string,label:string,cnt:?int}>,
     *              criterios?:array<string,string>,anuario?:?array{autor:?array,estreno:?array,grabada:?array}} $o
     */
    private static function renderMarchaHub(array $o): void
    {
        $result = $o['result'];
        $total = (int) $result['totalRows'];
        if ($total === 0) {
            Http::notFound();
        }
        $page = (int) $o['page'];
        if ($page > (int) ceil($total / Repo::HUB_PAGE_SIZE)) {
            Http::notFound();
        }

        $base = self::base();
        $canonical = $base . $o['path'] . ($page > 1 ? '?page=' . $page : '');

        Http::cachePublic(3600);
        View::render('marcha_hub', [
            'crumb' => $o['crumb'],
            'sobre' => $o['sobre'],
            'nombre' => trim(substr($o['h1'], strlen($o['sobre']))),
            'intro' => $o['description'],
            'result' => $result,
            'page' => $page,
            'basePath' => $o['path'],
            'vease' => $o['vease'],
            'anuario' => $o['anuario'] ?? null,
            'criterios' => $o['criterios'] ?? [],
        ], [
            'title' => $o['title'],
            'description' => $o['description'],
            'canonical' => $canonical,
            'noindex' => $total < Repo::HUB_MIN_MARCHAS,
            'og' => ['type' => 'website', 'title' => $o['h1'], 'description' => $o['description'], 'url' => $canonical],
            'jsonld' => [
                Seo::marchaHub($o['h1'], $o['description'], $result['data'], $total, $canonical),
                Seo::breadcrumbs([
                    ['name' => 'Inicio', 'url' => $base],
                    ['name' => 'Marchas', 'url' => $base . '/marcha'],
                    ['name' => $o['crumb'], 'url' => $base . $o['path']],
                ]),
            ],
        ]);
    }

    // ── Detalles ──────────────────────────────────────────────────────────────

    /**
     * <title> de la ficha de marcha: «Título — marcha de Autor (año)». La gente
     * busca «<título> marcha», así que la palabra va en el título; la marca
     * solo se añade si cabe (~60 caracteres antes de que Google recorte).
     *
     * @param array<string,mixed> $m
     */
    private static function marchaTitle(array $m): string
    {
        $nombres = array_map(static fn(array $a): string => (string) $a['nombre'], $m['AUTOR']);
        $autores = View::listaY($nombres);
        $primero = $nombres[0] ?? '';
        $anio = preg_match('/^\d{4}/', (string) ($m['FECHA'] ?? ''), $mm) === 1 ? " ($mm[0])" : '';
        $t = (string) $m['TITULO'] . ' — marcha';
        $marca = ' · Marchas de Cristo';
        // De más a menos informativo; se queda con el primero que cabe en ~62
        // caracteres (lo que Google suele mostrar). Con muchos autores o título
        // largo se sacrifica primero la marca, luego el año, luego los coautores.
        $candidatos = [];
        if ($autores !== '') {
            $candidatos[] = "$t de $autores$anio$marca";
            $candidatos[] = "$t de $autores$anio";
            $candidatos[] = "$t de $autores";
            if (count($nombres) > 1) {
                $candidatos[] = "$t de $primero y otros$anio";
                $candidatos[] = "$t de $primero y otros";
            }
        }
        $candidatos[] = $t . $anio;
        $candidatos[] = $t;
        foreach ($candidatos as $c) {
            if (mb_strlen($c) <= 62) return $c;
        }
        return $t;
    }

    /**
     * Meta description: título, autor, año, dedicatoria y banda del estreno,
     * con una llamada a la acción (escuchar), en unos 155 caracteres.
     *
     * @param array<string,mixed> $m
     */
    private static function marchaDescription(array $m, string $autores): string
    {
        $anio = preg_match('/^\d{4}/', (string) ($m['FECHA'] ?? ''), $mm) === 1 ? $mm[0] : '';
        $d = 'Marcha procesional «' . $m['TITULO'] . '»'
            . ($autores !== '' ? ' de ' . $autores : '')
            . ($anio !== '' ? ' (' . $anio . ')' : '') . '.';
        if (!empty($m['DEDICATORIA'])) $d .= ' Dedicada a ' . $m['DEDICATORIA'] . '.';
        if (!empty($m['BANDA_ESTRENO']) && !empty($m['BANDA'])) $d .= ' Estrenada por ' . $m['BANDA'] . '.';
        $cierre = ' Escúchala, consulta sus grabaciones y datos.';
        return mb_strlen($d . $cierre) <= 170 ? $d . $cierre : $d;
    }

    public static function marchaDetail(array $p): void
    {
        $id = Slug::extractId($p['slugAndId']);
        if ($id === null) Http::notFound();
        $m = Repo::fetchMarcha($id);
        if ($m === null) Http::notFound();

        $canonical = Slug::buildDetailPath('marcha', $m['ID_MARCHA'], (string) $m['TITULO']);
        if ('/marcha/' . $p['slugAndId'] !== $canonical) Http::redirect($canonical);

        $base = self::base();
        $url = $base . $canonical;
        $autores = implode(', ', array_map(static fn(array $a): string => (string) $a['nombre'], $m['AUTOR']));
        // Tarjeta social (og:description): mismos datos que la og:image.
        $ogDesc = 'Marcha procesional compuesta por ' . View::listaY(array_map(static fn(array $a): string => (string) $a['nombre'], $m['AUTOR']))
            . (preg_match('/^\d{4}$/', (string) $m['FECHA']) === 1 ? ' (' . $m['FECHA'] . ')' : '');
        // La ficha de marcha separa versión original y actual (ver Html::escuchar),
        // así que necesita los enlaces agrupados, no aplanados.
        $enlaces = EnlaceRepo::publicadosPorVersionDe('marcha', (int) $m['ID_MARCHA']);
        // Enlaces internos de ficha a ficha: el rastreo no depende solo de los exploradores.
        $relacionadas = Repo::marchasRelacionadas(
            (int) $m['ID_MARCHA'],
            array_map(static fn(array $a): int => (int) $a['ID_AUTOR'], $m['AUTORES_FICHA'] ?? []),
            preg_match('/^\d{4}$/', (string) $m['FECHA']) === 1 ? (int) $m['FECHA'] : null,
            isset($m['LOCALIDAD']) ? (string) $m['LOCALIDAD'] : null,
            !empty($m['BANDA_ESTRENO']) ? (int) $m['BANDA_ESTRENO'] : null
        );

        Http::cachePublic(3600);
        View::render('marcha_detail', ['m' => $m, 'url' => $url, 'enlaces' => $enlaces, 'relacionadas' => $relacionadas], [
            'title' => self::marchaTitle($m),
            'canonical' => $url,
            'description' => self::marchaDescription($m, $autores),
            'og' => ['type' => 'music.song', 'title' => $m['TITULO'], 'description' => $ogDesc, 'url' => $url,
                     'image' => $base . Og::url('marcha', (int) $m['ID_MARCHA']), 'imageAlt' => 'Marcha procesional «' . $m['TITULO'] . '»'],
            'jsonld' => [
                Seo::marcha($m, $url),
                Seo::breadcrumbs([
                    ['name' => 'Inicio', 'url' => $base],
                    ['name' => 'Marchas', 'url' => $base . '/marcha'],
                    ['name' => $m['TITULO'], 'url' => $url],
                ]),
            ],
        ]);
    }

    public static function autorDetail(array $p): void
    {
        $id = Slug::extractId($p['slugAndId']);
        if ($id === null) Http::notFound();
        $a = Repo::fetchAutor($id);
        if ($a === null) Http::notFound();

        $fullName = trim(($a['NOMBRE'] ?? '') . ' ' . ($a['APELLIDOS'] ?? ''));
        $canonical = Slug::buildDetailPath('autor', $a['ID_AUTOR'], $fullName);
        if ('/autor/' . $p['slugAndId'] !== $canonical) Http::redirect($canonical);

        $base = self::base();
        $url = $base . $canonical;
        $pm = (require APP_DIR . '/data/patrimonio_musical.php')[(int) $a['ID_AUTOR']] ?? null;
        $nMarchas = (int) $a['marchasLength'] . ((int) $a['marchasLength'] === 1 ? ' marcha' : ' marchas');

        Http::cachePublic(3600);
        View::render('autor_detail', ['a' => $a, 'fullName' => $fullName, 'url' => $url, 'pm' => $pm], [
            'title' => $fullName . ' — Marchas de Cristo',
            'canonical' => $url,
            'description' => 'Compositor de música procesional. Ha compuesto ' . $nMarchas . '.'
                . (!empty($a['LUGAR_NAC']) ? ' Natural de ' . $a['LUGAR_NAC'] . '.' : ''),
            'og' => ['type' => 'profile', 'title' => $fullName, 'description' => 'Compositor de ' . $nMarchas . ' de música procesional', 'url' => $url,
                     'image' => $base . Og::url('autor', (int) $a['ID_AUTOR']), 'imageAlt' => 'Compositor ' . $fullName],
            'jsonld' => [
                Seo::autor($a, $url),
                Seo::breadcrumbs([
                    ['name' => 'Inicio', 'url' => $base],
                    ['name' => 'Autores', 'url' => $base . '/autor'],
                    ['name' => $fullName, 'url' => $url],
                ]),
            ],
        ]);
    }

    public static function bandaDetail(array $p): void
    {
        $id = Slug::extractId($p['slugAndId']);
        if ($id === null) Http::notFound();
        $b = Repo::fetchBanda($id);
        if ($b === null) Http::notFound();

        $canonical = Slug::buildDetailPath('banda', $b['ID_BANDA'], (string) $b['NOMBRE_COMPLETO']);
        if ('/banda/' . $p['slugAndId'] !== $canonical) Http::redirect($canonical);

        $base = self::base();
        $url = $base . $canonical;

        $enlaces = EnlaceRepo::publicadosDe('banda', (int) $b['ID_BANDA']);

        // Mismo fallback que /acompanamientos: las tablas de contratos pueden
        // no estar migradas en un host, y eso no debe tumbar la ficha.
        $acomp = [];
        if (self::seccionVisible(Secciones::ACOMPANAMIENTOS)) {
            try {
                $acomp = Repo::acompanamientosDeBanda((int) $b['ID_BANDA']);
            } catch (\Throwable $e) {
                error_log('[banda acompanamientos] ' . $e->getMessage());
            }
            // Las filas de "Otras localidades" no se enseñan donde esa sección
            // no está publicada; un año que se queda sin filas desaparece.
            foreach ($acomp as $anio => $filasAnio) {
                $filasAnio = array_values(array_filter($filasAnio, static fn(array $f): bool => self::localidadAcompVisible($f['LOCALIDAD'])));
                if ($filasAnio === []) {
                    unset($acomp[$anio]);
                    continue;
                }
                foreach ($filasAnio as &$f) $f['LOCALIDAD_NOMBRE'] = self::localidadConTildes($f['LOCALIDAD']);
                unset($f);
                $acomp[$anio] = $filasAnio;
            }
        }

        Http::cachePublic(3600);
        View::render('banda_detail', ['b' => $b, 'url' => $url, 'enlaces' => $enlaces, 'acomp' => $acomp,
            'suBanda' => $acomp !== [] ? self::estrenadasPorSuBanda((int) $b['ID_BANDA']) : []], [
            'title' => $b['NOMBRE_BREVE'] . ' — Marchas de Cristo',
            'canonical' => $url,
            // ID 0 es el comodín «Varias bandas» (fuera del sitemap): sin indexar.
            'noindex' => (int) $b['ID_BANDA'] === 0,
            'description' => $b['NOMBRE_COMPLETO'] . ', banda de ' . $b['LOCALIDAD'] . '. Ha grabado ' . (int) $b['discosLength'] . ((int) $b['discosLength'] === 1 ? ' disco' : ' discos') . ' y estrenado ' . (int) $b['marchasLength'] . ((int) $b['marchasLength'] === 1 ? ' marcha.' : ' marchas.'),
            'og' => ['type' => 'music.playlist', 'title' => $b['NOMBRE_BREVE'], 'description' => rtrim('Banda de música procesional' . (trim((string) $b['LOCALIDAD']) !== '' ? ' de ' : ' · ') . Repo::bandaLocEstrenos((string) $b['LOCALIDAD'], (int) $b['marchasLength']), ' ·'), 'url' => $url,
                     'image' => $base . Og::url('banda', (int) $b['ID_BANDA']), 'imageAlt' => 'Banda ' . $b['NOMBRE_BREVE']],
            'jsonld' => [
                Seo::banda($b, $url),
                Seo::breadcrumbs([
                    ['name' => 'Inicio', 'url' => $base],
                    ['name' => 'Bandas', 'url' => $base . '/banda'],
                    ['name' => $b['NOMBRE_BREVE'], 'url' => $url],
                ]),
            ],
        ]);
    }

    public static function discoDetail(array $p): void
    {
        $id = Slug::extractId($p['slugAndId']);
        if ($id === null) Http::notFound();
        $d = Repo::fetchDisco($id);
        if ($d === null) Http::notFound();

        $canonical = Slug::buildDetailPath('disco', $d['ID_DISCO'], (string) $d['NOMBRE_CD']);
        if ('/disco/' . $p['slugAndId'] !== $canonical) Http::redirect($canonical);

        $base = self::base();
        $url = $base . $canonical;

        $enlaces = EnlaceRepo::publicadosDe('disco', (int) $d['ID_DISCO']);

        Http::cachePublic(3600);
        View::render('disco_detail', ['d' => $d, 'url' => $url, 'enlaces' => $enlaces], [
            'title' => $d['NOMBRE_CD'] . ' — Marchas de Cristo',
            'canonical' => $url,
            'description' => 'Disco de música procesional "' . $d['NOMBRE_CD'] . '" de ' . $d['BANDA'] . '. Contiene ' . (int) $d['marchasLength'] . ((int) $d['marchasLength'] === 1 ? ' marcha.' : ' marchas.'),
            'og' => ['type' => 'music.album', 'title' => $d['NOMBRE_CD'], 'description' => 'Álbum de música procesional de ' . $d['BANDA'] . ((int) $d['FECHA_CD'] > 1800 ? ', ' . (int) $d['FECHA_CD'] : ''), 'url' => $url,
                     'image' => $base . Og::url('disco', (int) $d['ID_DISCO']), 'imageAlt' => 'Disco «' . $d['NOMBRE_CD'] . '»'],
            'jsonld' => [
                Seo::disco($d, $url),
                Seo::breadcrumbs([
                    ['name' => 'Inicio', 'url' => $base],
                    ['name' => 'Discos', 'url' => $base . '/disco'],
                    ['name' => $d['NOMBRE_CD'], 'url' => $url],
                ]),
            ],
        ]);
    }

    // ── Dedicatorias: hubs de advocación (N-01 / N-02) ──────────────────────────

    /** N-02 · índice A–Z de advocaciones, filtrable por localidad/provincia. */
    public static function dedicatoriaList(): void
    {
        if (!self::seccionVisible(Secciones::DEDICATORIAS)) {
            Http::notFound();
        }
        $localidad = trim((string) ($_GET['localidad'] ?? ''));
        $provincia = trim((string) ($_GET['provincia'] ?? ''));
        $q = trim((string) ($_GET['q'] ?? ''));
        $hasQuery = $q !== '' || $localidad !== '' || $provincia !== '';
        $criteria = ['q' => $q, 'localidad' => $localidad, 'provincia' => $provincia];

        $base = self::base();
        $items = Repo::dedicatoriaIndex($localidad !== '' ? $localidad : null, $provincia !== '' ? $provincia : null, $q !== '' ? $q : null);
        $provincias = array_values(array_unique(array_filter(array_map(
            static fn(array $d): string => trim((string) $d['PROVINCIA']),
            $hasQuery ? Repo::dedicatoriaIndex() : $items
        ))));
        usort($provincias, static fn(string $a, string $b): int => strcmp(Db::noAcc($a), Db::noAcc($b)));
        // Filtrado = vista de utilidad sobre el índice; el índice sin filtrar es
        // el que se indexa y entra en el sitemap (mismo criterio que /marcha).
        $hasQuery ? Http::noStore() : Http::cachePublic(3600);
        $advocaciones = $hasQuery ? [] : self::advocacionesVivas();
        View::render('dedicatoria_list', compact('items', 'criteria', 'provincias', 'advocaciones'), [
            'title' => 'Dedicatorias — advocaciones y hermandades · Marchas de Cristo',
            'description' => 'Directorio de advocaciones y hermandades a las que están dedicadas '
                . 'las marchas procesionales del catálogo, con el número de marchas de cada una.',
            'noindex' => $hasQuery,
            'canonical' => $hasQuery ? null : $base . '/dedicatorias',
            'jsonld' => $hasQuery ? [] : [
                Seo::breadcrumbs([
                    ['name' => 'Inicio', 'url' => $base],
                    ['name' => 'Dedicatorias', 'url' => $base . '/dedicatorias'],
                ]),
            ],
        ]);
    }

    /** Ruta canónica de una dedicatoria: el nombre y, si consta, la localidad. */
    public static function dedicatoriaPath(int|string $id, string $nombre, ?string $localidad): string
    {
        $loc = trim((string) $localidad);
        return Slug::buildDetailPath('dedicatoria', $id, $nombre . ($loc !== '' ? ' ' . $loc : ''));
    }

    /** N-01 · hub de una advocación: todas sus marchas dedicadas. */
    public static function dedicatoriaDetail(array $p): void
    {
        if (!self::seccionVisible(Secciones::DEDICATORIAS)) {
            Http::notFound();
        }
        $id = Slug::extractId($p['slugAndId']);
        if ($id === null) Http::notFound();
        $d = Repo::fetchDedicatoria($id);
        if ($d === null) Http::notFound();

        $loc = trim((string) $d['LOCALIDAD']);
        $canonical = self::dedicatoriaPath($d['ID_DEDIC'], $d['NOMBRE'], $loc);
        if ('/dedicatoria/' . $p['slugAndId'] !== $canonical) Http::redirect($canonical);

        $base = self::base();
        $url = $base . $canonical;
        $titular = $d['NOMBRE'] . ($loc !== '' ? ' (' . $loc . ')' : '');
        $thin = $d['N'] < Repo::DEDIC_MIN_MARCHAS;
        $personal = (int) ($d['PERSONAL'] ?? 0) === 1;

        Http::cachePublic(3600);
        View::render('dedicatoria_detail', ['d' => $d, 'url' => $url], [
            'title' => 'Marchas dedicadas a ' . $titular . ' — Marchas de Cristo',
            'canonical' => $url,
            'description' => 'Catálogo de ' . $d['N'] . ' marcha' . ($d['N'] === 1 ? '' : 's')
                . ' procesional' . ($d['N'] === 1 ? '' : 'es') . ' dedicada' . ($d['N'] === 1 ? '' : 's')
                . ' a ' . $titular . ', con sus compositores y grabaciones.',
            'noindex' => $thin || $personal,
            'og' => ['type' => 'website', 'title' => 'Marchas dedicadas a ' . $d['NOMBRE'],
                'description' => $d['N'] . ' marchas procesionales dedicadas a ' . $titular, 'url' => $url],
            'jsonld' => [
                Seo::dedicatoria($d, $url),
                Seo::breadcrumbs([
                    ['name' => 'Inicio', 'url' => $base],
                    ['name' => 'Dedicatorias', 'url' => $base . '/dedicatorias'],
                    ['name' => $titular, 'url' => $url],
                ]),
            ],
        ]);
    }

    // ── Rankings (N-07) ──────────────────────────────────────────────────────
    // /estadisticas se renombra a /rankings (301 permanente): mismo contenido,
    // ahora con drill-down por año (rankingsAnioHub) bajo el mismo espacio de
    // nombres.
    public static function estadisticas(): void
    {
        Http::redirect('/rankings', 301);
    }

    /**
     * Rankings::estrenadasPorSuBanda() lista para pintar: localidad con tildes y
     * enlace a las marchas de la dedicatoria o, si no tiene página, a la
     * hermandad en Acompañamientos. [] si la sección no está publicada o el
     * host no tiene sus tablas.
     * @return list<array<string,mixed>>
     */
    private static function estrenadasPorSuBanda(?int $idBanda): array
    {
        if (!self::seccionVisible(Secciones::ACOMPANAMIENTOS)) return [];
        try {
            $filas = Rankings::estrenadasPorSuBanda($idBanda, self::localidadAcompVisible(...));
        } catch (\Throwable $e) {
            error_log('[estrenadas por su banda] ' . $e->getMessage());
            return [];
        }
        foreach ($filas as &$f) {
            $d = Repo::dedicatoriaDe($f['DEDICATORIA'], $f['DEDIC_LOC']);
            $f['LOCALIDAD_NOMBRE'] = self::localidadConTildes($f['LOCALIDAD']);
            $f['HREF'] = $d !== null
                ? self::dedicatoriaPath($d['ID_DEDIC'], (string) $d['NOMBRE'], $d['LOCALIDAD'])
                : '/acompanamientos/' . Slug::slugify($f['LOCALIDAD']) . ($f['EN_NOMINA'] ? '#h-' . $f['HERMANDAD_SLUG'] : '');
        }
        unset($f);
        return $filas;
    }

    public static function rankingsIndex(): void
    {
        $base = self::base();
        $anios = array_reverse(Repo::hubAnios()); // más reciente primero
        Http::cachePublic(1800);
        View::render('rankings_index', [
            'masAutor' => Repo::fetchMasAutor(),
            'masDedica' => Repo::fetchMasDedica(),
            'masEstreno' => Repo::fetchMasEstreno(),
            'masGrabada' => Repo::fetchMasGrabada(),
            'autorGrabado' => Rankings::autoresMasGrabados(),
            'autorBandas' => Rankings::autoresConMasBandas(),
            'bandaGrabada' => Rankings::estrenosGrabadosPorOtras(),
            'bandaAutor' => Rankings::bandaYAutor(),
            'marchaBandas' => Rankings::marchasConMasBandas(),
            'suBanda' => self::estrenadasPorSuBanda(null),
            'anios' => $anios,
        ], [
            'title' => 'Rankings de música procesional — Marchas de Cristo',
            'description' => 'Los compositores con más marchas, bandas con más estrenos y marchas más grabadas de siempre, y los récords de cada año.',
            'canonical' => $base . '/rankings',
            'jsonld' => [
                Seo::breadcrumbs([
                    ['name' => 'Inicio', 'url' => $base],
                    ['name' => 'Rankings', 'url' => $base . '/rankings'],
                ]),
            ],
        ]);
    }

    /**
     * R-07 del roadmap (issue #16): página pública con el KPI de cobertura de
     * audio — % de marchas con alguna escucha enlazada, global/por año/por
     * banda. Es el tablero honesto de "lo que falta" que la campaña de audio
     * (P1 · M2) necesita para medirse antes/después, y de paso el mapa de
     * curación (peor cobertura primero) para decidir por dónde seguir.
     */
    public static function estadoCatalogo(): void
    {
        if (!self::seccionVisible(Secciones::ESTADO_CATALOGO)) {
            Http::notFound();
        }
        $base = self::base();
        Http::cachePublic(1800);
        View::render('estado_catalogo', [
            'global' => Repo::coberturaGlobal(),
            'porAnio' => Repo::coberturaPorAnio(),
            'porBanda' => Repo::coberturaPorBanda(),
        ], [
            'title' => 'Estado del catálogo — cobertura de audio — Marchas de Cristo',
            'description' => 'Cuántas marchas del catálogo tienen ya una grabación enlazada para escuchar, '
                . 'y cuántas faltan todavía: el KPI de cobertura, global, por año y por banda.',
            'canonical' => $base . '/estado-catalogo',
            'jsonld' => [
                Seo::breadcrumbs([
                    ['name' => 'Inicio', 'url' => $base],
                    ['name' => 'Estado del catálogo', 'url' => $base . '/estado-catalogo'],
                ]),
            ],
        ]);
    }

    public static function rankingsAnioHub(array $p): void
    {
        $anio = (string) $p['anio'];
        if (preg_match('/^\d{4}$/', $anio) !== 1) {
            Http::notFound();
        }

        // Solo existen rankings para años con marchas reales (mismo universo
        // que el hub de año, C1); reutiliza esa lista para el 404 y para
        // tejer prev/next, en vez de otra consulta.
        $n = null;
        $prev = null;
        $next = null;
        foreach (Repo::hubAnios() as $a) {
            if ((int) $a['K'] === (int) $anio) {
                $n = (int) $a['N'];
            } elseif ((int) $a['K'] < (int) $anio) {
                $prev = $a;
            } elseif ($next === null) {
                $next = $a;
            }
        }
        if ($n === null) {
            Http::notFound();
        }

        $masAutor = Repo::fetchMasAutorAnio($anio);
        $masEstreno = Repo::fetchMasEstrenoAnio($anio);
        $masGrabada = Repo::fetchMasGrabadaAnio($anio);

        $vease = [];
        if ($prev !== null) {
            $vease[] = ['href' => self::rankingsAnioPath($prev['K']), 'label' => 'Rankings de ' . $prev['K'], 'cnt' => null];
        }
        if ($next !== null) {
            $vease[] = ['href' => self::rankingsAnioPath($next['K']), 'label' => 'Rankings de ' . $next['K'], 'cnt' => null];
        }
        $vease[] = ['href' => self::anioHubPath($anio), 'label' => "Catálogo completo de $anio", 'cnt' => $n];
        $vease[] = ['href' => '/rankings', 'label' => 'Rankings de siempre', 'cnt' => null];

        $base = self::base();
        $canonical = $base . self::rankingsAnioPath($anio);
        $h1 = "Récords de $anio";
        $desc = "Compositores, bandas de estreno y marchas más grabadas de $anio: los récords de la temporada.";

        Http::cachePublic(3600);
        View::render('rankings_anio', [
            'h1' => $h1,
            'anio' => $anio,
            'masAutor' => $masAutor,
            'masEstreno' => $masEstreno,
            'masGrabada' => $masGrabada,
            'vease' => $vease,
        ], [
            'title' => "$h1 — Marchas de Cristo",
            'description' => $desc,
            'canonical' => $canonical,
            // Mismo umbral que los hubs de catálogo (C1): un año con muy pocas
            // marchas da rankings triviales (todo empatado a 1), thin content.
            'noindex' => $n < Repo::HUB_MIN_MARCHAS,
            'jsonld' => [
                Seo::marchaHub($h1, $desc, $masGrabada, count($masGrabada), $canonical),
                Seo::breadcrumbs([
                    ['name' => 'Inicio', 'url' => $base],
                    ['name' => 'Rankings', 'url' => $base . '/rankings'],
                    ['name' => $anio, 'url' => $canonical],
                ]),
            ],
        ]);
    }

    // ── Aniversarios (N-09) ──────────────────────────────────────────────────
    // /aniversarios sin año es un punto de entrada estable pero cambia cada
    // 1 de enero, así que redirige (temporal, no 301) al año en curso — el
    // contenido real e indexable vive en /aniversarios/{año}.
    public static function aniversariosIndex(): void
    {
        Http::redirect(self::aniversariosAnioPath(gmdate('Y')), 302);
    }

    public static function aniversariosAnioHub(array $p): void
    {
        $anio = (string) $p['anio'];
        if (preg_match('/^\d{4}$/', $anio) !== 1) {
            Http::notFound();
        }
        // Fuera de este rango el espacio de URLs sería infinito (cualquier
        // año de 4 cifras) sin contenido real que mostrar — 404 en vez de
        // dejarlo abierto a un rastreador.
        $anioActual = (int) gmdate('Y');
        if ((int) $anio < 1900 || (int) $anio > $anioActual + 1) {
            Http::notFound();
        }

        $tramos = Repo::aniversariosDe($anio);
        if ($tramos === []) {
            Http::notFound();
        }
        $total = array_sum(array_map(static fn(array $t): int => (int) $t['result']['totalRows'], $tramos));

        $muestra = [];
        foreach ($tramos as $t) {
            foreach ($t['result']['data'] as $m) {
                $muestra[] = $m;
                if (count($muestra) >= 30) break 2;
            }
        }

        // Año anterior y siguiente, solo si su página existe (mismas
        // condiciones que los 404 de arriba).
        $vease = [];
        foreach ([(int) $anio - 1, (int) $anio + 1] as $otro) {
            if ($otro >= 1900 && $otro <= $anioActual + 1 && Repo::aniversariosDe((string) $otro) !== []) {
                $vease[] = ['href' => self::aniversariosAnioPath($otro), 'label' => (string) $otro, 'cnt' => null];
            }
        }

        $base = self::base();
        $canonical = $base . self::aniversariosAnioPath($anio);
        $h1 = "Aniversarios de $anio";
        $desc = "Marchas procesionales que cumplen 25, 50, 75, 100 años o más en $anio, agrupadas por el año en que se compusieron.";

        Http::cachePublic(3600);
        View::render('aniversarios_anio', [
            'h1' => $h1,
            'anio' => $anio,
            'tramos' => $tramos,
            'vease' => $vease,
        ], [
            'title' => "$h1 — Marchas de Cristo",
            'description' => $desc,
            'canonical' => $canonical,
            'noindex' => $total < Repo::HUB_MIN_MARCHAS,
            'jsonld' => [
                Seo::marchaHub($h1, $desc, $muestra, $total, $canonical),
                Seo::breadcrumbs([
                    ['name' => 'Inicio', 'url' => $base],
                    ['name' => 'Aniversarios', 'url' => $canonical],
                ]),
            ],
        ]);
    }

    // ── Acompañamientos (N-04, rehecho 2026-08-29): históricos banda↔hermandad
    // por localidad y paso — reemplaza a /temporada, que agrupaba por año y
    // solo enseñaba una temporada cada vez. ─────────────────────────────────
    public static function acompanamientosIndex(): void
    {
        if (!self::seccionVisible(Secciones::ACOMPANAMIENTOS)) {
            Http::notFound();
        }
        [$criteria, $hasQuery, $page, $limit] = self::searchParams();
        $criteria = array_intersect_key($criteria, array_flip(AcompBusqueda::CAMPOS));
        $grupos = self::acompPorProvincia();
        $registros = 0;
        foreach ($grupos as $ls) $registros += array_sum(array_column($ls, 'n'));

        $canonical = self::base() . '/acompanamientos';
        $h1 = 'Acompañamientos';
        $datos = ['h1' => $h1, 'grupos' => $grupos, 'registros' => $registros, 'criteria' => $criteria];
        $meta = [
            'title' => "$h1 — Marchas de Cristo",
            'description' => 'Qué banda ha tocado cada año tras cada paso de Cristo, hermandad a hermandad — por localidad.',
        ];

        // Con criterios es una búsqueda: combinaciones infinitas, noindex.
        if (array_filter(array_map('trim', $criteria), static fn(string $v): bool => $v !== '') !== []) {
            $pasos = [];
            try {
                $pasos = AcompBusqueda::buscar($criteria, $grupos, static fn(string $l): array => self::serieDeLocalidad($l));
            } catch (\Throwable $e) {
                error_log('[acompanamientos] ' . $e->getMessage());
            }
            $page = min($page, max(1, (int) ceil(count($pasos) / $limit)));
            Http::noStore();
            View::render('acompanamientos_buscar', $datos + [
                'total' => count($pasos), 'page' => $page, 'limit' => $limit,
                'pasos' => array_slice($pasos, ($page - 1) * $limit, $limit),
            ], $meta + ['noindex' => true]);
            return;
        }

        $hasQuery ? Http::noStore() : Http::cachePublic(3600);
        View::render('acompanamientos_index', $datos, $meta + [
            'canonical' => $canonical,
            'noindex' => $_GET !== [] || $registros < Repo::HUB_MIN_MARCHAS,
            'jsonld' => [
                Seo::breadcrumbs([
                    ['name' => 'Inicio', 'url' => self::base()],
                    ['name' => $h1, 'url' => $canonical],
                ]),
            ],
        ]);
    }

    /** Capital de las provincias que no se llaman como ella. */
    private const CAPITALES = [
        'alava' => 'vitoria', 'asturias' => 'oviedo', 'baleares' => 'palma', 'cantabria' => 'santander',
        'castellon' => 'castellon-de-la-plana', 'guipuzcoa' => 'san-sebastian', 'la-rioja' => 'logrono',
        'las-palmas' => 'las-palmas-de-gran-canaria', 'navarra' => 'pamplona', 'vizcaya' => 'bilbao',
    ];

    /**
     * Provincia → localidades publicadas con acompañamientos. Provincias en
     * orden alfabético; dentro, la capital primero (en Cádiz, Jerez de la
     * Frontera la segunda) y el resto alfabético. Es el orden del índice y el
     * de los selectores de cada localidad.
     * @return array<string,list<array{localidad:string,nombre:string,slug:string,n:int,principal:bool}>>
     */
    private static function acompPorProvincia(): array
    {
        $out = [];
        try {
            $filas = [];
            foreach (Repo::acompanamientosLocalidades() as $l) {
                if ((int) $l['N_PUB'] > 0 && self::localidadAcompVisible((string) $l['LOCALIDAD'])) {
                    $filas[(string) $l['LOCALIDAD']] = (int) $l['N_PUB'];
                }
            }
            foreach (Admin::localidadesPorProvincia(array_map('strval', array_keys($filas))) as $prov => $ls) {
                $slugProv = Slug::slugify((string) $prov);
                $fijas = [self::CAPITALES[$slugProv] ?? $slugProv];
                if ($slugProv === 'cadiz') $fijas[] = 'jerez-de-la-frontera';
                $grupo = [];
                foreach ($ls as $l) {
                    $slug = Slug::slugify($l);
                    $puesto = array_search($slug, $fijas, true);
                    $grupo[$puesto === false ? count($fijas) + count($grupo) : $puesto] = [
                        'localidad' => $l, 'nombre' => self::localidadConTildes($l), 'slug' => $slug,
                        'n' => $filas[$l], 'principal' => $puesto !== false,
                    ];
                }
                ksort($grupo);
                $out[(string) $prov === '' ? 'Sin provincia' : (string) $prov] = array_values($grupo);
            }
        } catch (\Throwable $e) {
            error_log('[acompanamientos] ' . $e->getMessage());
        }
        return $out;
    }

    /**
     * Serie de una localidad. Con nómina (día → hermandad → paso), la misma
     * lectura que el panel: trae el día, el orden de los pasos y el tramo. Sin
     * nómina, todo va a "Sin día asignado" con la agrupación plana.
     * @return array{eje:array{ini:int,fin:int},nContratos:int,dias:list<array>}
     */
    private static function serieDeLocalidad(string $localidad): array
    {
        if (NominaRepo::tieneNomina($localidad)) {
            $n = NominaRepo::acompanamientosPorNomina($localidad);
            return AcompSerie::construir($n['dias'], $n['fuera']);
        }
        return AcompSerie::construir([], Repo::agruparAcompanamientos(Repo::acompanamientosPorLocalidad($localidad)));
    }

    /**
     * Nombre de localidad para pintar en pantalla. En la BD varias están sin
     * tilde ("Cadiz", "Cordoba", "Malaga") y de ese valor sale la dirección
     * (/acompanamientos/cadiz), así que no se toca: solo al mostrarla, si
     * coincide sin tildes con una provincia de Mapa::PROVINCIAS (son
     * capitales), se usa su forma escrita ("Cádiz"). Si no, tal cual.
     */
    private static function localidadConTildes(string $localidad): string
    {
        $slug = Slug::slugify($localidad);
        foreach (Mapa::PROVINCIAS as $provincia) {
            if (Slug::slugify($provincia) === $slug) {
                return $provincia;
            }
        }
        return $localidad;
    }

    public static function acompanamientos(array $p): void
    {
        if (!self::seccionVisible(Secciones::ACOMPANAMIENTOS)) {
            Http::notFound();
        }
        $slug = (string) $p['localidad'];
        // Dirección de cuando la localidad iba con el artículo pospuesto
        // ("Molares (Los)"); ver app/tools/normalizar_articulo_localidad.php.
        if ($slug === 'molares-los') {
            Http::redirect('/acompanamientos/los-molares', 301);
        }
        $localidad = null;
        $serie = AcompSerie::construir([], []);
        // Fallback defensivo, igual que antes en /temporada: las tablas de
        // contratos y nómina pueden no estar migradas aún en este host.
        try {
            $localidad = Repo::resolverLocalidadPorSlug($slug);
            if ($localidad !== null) $serie = self::serieDeLocalidad($localidad);
        } catch (\Throwable $e) {
            error_log('[acompanamientos] ' . $e->getMessage());
        }
        // Slug que no resuelve a ninguna localidad con datos = 404, igual que
        // cualquier otro slug desconocido del sitio — no hay universo cerrado
        // de localidades válidas que listar aparte.
        if ($localidad === null || !self::localidadAcompVisible($localidad)) {
            Http::notFound();
        }

        // En Málaga se dice "trono", no "paso".
        $pieza = Slug::slugify($localidad) === 'malaga' ? 'trono' : 'paso';

        $base = self::base();
        $canonical = $base . '/acompanamientos/' . $slug;
        // A partir de aquí solo se pinta: el nombre con tildes (la dirección
        // sigue saliendo de $slug, que no las lleva).
        $localidad = self::localidadConTildes($localidad);
        $h1 = "Acompañamientos en $localidad";
        $desc = "Qué banda ha tocado cada año tras cada $pieza de Cristo en $localidad, hermandad a hermandad, desde " . $serie['eje']['ini'] . '.';

        Http::cachePublic(3600);
        View::render('acompanamientos', [
            'h1' => $h1,
            'localidad' => $localidad,
            'pieza' => $pieza,
            'serie' => $serie,
            'slug' => $slug,
            'grupos' => self::acompPorProvincia(),
        ], [
            'title' => "$h1 — Marchas de Cristo",
            'description' => $desc,
            'canonical' => $canonical,
            // Todavía de alta manual: no indexar una localidad vacía o con
            // apenas 1-2 contratos (thin), igual que los demás hubs con
            // Repo::HUB_MIN_MARCHAS.
            'noindex' => $serie['nContratos'] < Repo::HUB_MIN_MARCHAS,
            'jsonld' => [
                Seo::breadcrumbs([
                    ['name' => 'Inicio', 'url' => $base],
                    ['name' => 'Acompañamientos', 'url' => $base . '/acompanamientos'],
                    ['name' => $localidad, 'url' => $canonical],
                ]),
            ],
        ]);
    }

    // ── Búsqueda global unificada (M3) ────────────────────────────────────────
    public static function buscar(): void
    {
        // Página de utilidad, no de contenido: noindex (como el explorador) y
        // sin caché (depende de la query). El desplegable en vivo va por
        // /api/buscar; esta página es el destino sin-JS del formulario y el
        // "ver todo" con más resultados por tipo.
        Http::noStore();
        $q = trim((string) ($_GET['q'] ?? ''));
        // Se pasan las claves del resultado como variables separadas ($q,
        // $total, $grupos): View::capture usa extract(EXTR_SKIP) y un
        // 'data' => … colisionaría con su propio parámetro $data (se saltaría).
        $res = Api::buscarItems($q, 20) + ['tope' => 20];

        $titulo = $q !== '' ? '“' . $q . '” — Buscar' : 'Buscar';
        View::render('buscar', $res, [
            'title' => $titulo . ' — Marchas de Cristo',
            'description' => 'Busca marchas procesionales, compositores, bandas, hermandades y discos en el catálogo de Marchas de Cristo.',
            'noindex' => true,
        ]);
    }

    // ── Sitemaps: índice + un hijo por tipo ──────────────────────────────────
    // Sin <lastmod>: marcha/autor/banda/disco no tienen fecha de modificación
    // por fila, y el mtime del .db (cambia en cada sync, para las 7.700 URLs a
    // la vez) es una señal que Google aprende a ignorar. Si algún día hay
    // UPDATED_AT por fila, se emite por entidad. Tampoco changefreq/priority,
    // que Google no usa. Dividido por tipo para ver en Search Console la
    // cobertura de cada uno.

    /** Tipos de sitemap hijo, en el orden del índice. */
    private const SITEMAP_TIPOS = ['paginas', 'marchas', 'autores', 'bandas', 'discos', 'dedicatorias'];

    /** @return list<string> */
    private static function sitemapTiposVisibles(): array
    {
        // 'dedicatorias' es el último: filtrarlo no deja huecos en la lista.
        return array_filter(
            self::SITEMAP_TIPOS,
            static fn(string $t): bool => $t !== 'dedicatorias' || self::seccionVisible(Secciones::DEDICATORIAS)
        );
    }

    /** URL antigua, ya enviada a Search Console: redirige al índice. */
    public static function sitemapLegacy(): void
    {
        header('Location: ' . self::base() . '/sitemap_index.xml', true, 301);
        exit;
    }

    public static function sitemapIndex(): void
    {
        header('Content-Type: application/xml; charset=UTF-8');
        Http::cachePublic(3600);
        $base = self::base();
        echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        echo '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
        foreach (self::sitemapTiposVisibles() as $t) {
            echo '<sitemap><loc>' . htmlspecialchars($base . '/sitemaps/' . $t . '.xml', ENT_XML1, 'UTF-8') . '</loc></sitemap>' . "\n";
        }
        echo '</sitemapindex>' . "\n";
    }

    public static function sitemapTipo(array $p): void
    {
        $tipo = (string) ($p['tipo'] ?? '');
        if (!in_array($tipo, self::sitemapTiposVisibles(), true)) {
            Http::notFound();
        }
        $paths = self::sitemapPaths($tipo);
        header('Content-Type: application/xml; charset=UTF-8');
        Http::cachePublic(3600);
        $base = self::base();
        echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
        foreach ($paths as $path) {
            echo '<url><loc>' . htmlspecialchars($base . $path, ENT_XML1, 'UTF-8') . '</loc></url>' . "\n";
        }
        echo '</urlset>' . "\n";
    }

    /**
     * Paths (sin host) de un sitemap hijo: hubs solo con sustancia, comodín
     * banda 0 fuera, secciones no publicadas fuera.
     * @return list<string>
     */
    private static function sitemapPaths(string $tipo): array
    {
        $out = [];
        try {
            switch ($tipo) {
                case 'paginas':
                    $out = [
                        '/', '/marcha', '/autor', '/banda', '/disco', '/rankings',
                        // Solo el año en curso (N-09): a diferencia de los hubs de año, no
                        // hay un universo cerrado de "años válidos" para aniversarios —
                        // cualquier año lo es — así que solo se anuncia el vigente; los
                        // años pasados siguen accesibles (y rastreables) vía prev/next.
                        self::aniversariosAnioPath(gmdate('Y')),
                        '/datos', '/contacto',
                    ];
                    // Secciones aún no publicadas en este entorno (App\Secciones): no
                    // anunciar una URL que la propia web responde con 404.
                    if (self::seccionVisible(Secciones::DEDICATORIAS)) {
                        $out[] = '/dedicatorias';
                    }
                    if (self::seccionVisible(Secciones::ESTADO_CATALOGO)) {
                        $out[] = '/estado-catalogo';
                    }
                    // Hubs de catálogo (C1): solo los que tienen sustancia (≥ HUB_MIN_MARCHAS).
                    foreach (Repo::hubAnios() as $r) {
                        if ((int) $r['N'] >= Repo::HUB_MIN_MARCHAS) {
                            $out[] = self::anioHubPath($r['K']);
                            // Rankings por año (N-07): mismo umbral de sustancia que el hub.
                            $out[] = self::rankingsAnioPath($r['K']);
                        }
                    }
                    foreach (Repo::hubEstilos() as $r) {
                        $path = self::estiloHubPath((string) $r['K']);
                        if ($path !== null && (int) $r['N'] >= Repo::HUB_MIN_MARCHAS) {
                            $out[] = $path;
                        }
                    }
                    foreach (array_keys(self::advocacionesVivas()) as $slug) {
                        $out[] = '/marcha/advocacion/' . $slug;
                    }
                    foreach (Repo::hubProvincias() as $r) {
                        if ((int) $r['N'] >= Repo::HUB_MIN_MARCHAS) {
                            $out[] = self::provinciaHubPath((string) $r['K']);
                        }
                    }
                    // Acompañamientos (N-04) en su propio try: tabla nueva que necesita
                    // migración manual en el host (ver docs/pendientes-post-cutover.md),
                    // no debe tumbar el resto del sitemap si aún no se ha aplicado.
                    if (self::seccionVisible(Secciones::ACOMPANAMIENTOS)) {
                        $out[] = '/acompanamientos';
                        try {
                            foreach (Repo::acompanamientosLocalidades() as $r) {
                                if ((int) $r['N'] >= Repo::HUB_MIN_MARCHAS && self::localidadAcompVisible((string) $r['LOCALIDAD'])) {
                                    $out[] = '/acompanamientos/' . Slug::slugify((string) $r['LOCALIDAD']);
                                }
                            }
                        } catch (Throwable $e) {
                            error_log('[sitemap:acompanamientos] ' . $e->getMessage());
                        }
                    }
                    break;
                case 'marchas':
                    // Mismo filtro que fetchMarcha: una marcha sin autor da 404.
                    foreach (Db::all('SELECT ID_MARCHA AS id, TITULO AS label FROM marcha
                                      WHERE EXISTS (SELECT 1 FROM marcha_autor ma WHERE ma.ID_MARCHA = marcha.ID_MARCHA)') as $r) {
                        $out[] = Slug::buildDetailPath('marcha', $r['id'], (string) $r['label']);
                    }
                    break;
                case 'autores':
                    foreach (Db::all("SELECT ID_AUTOR AS id, (NOMBRE || ' ' || APELLIDOS) AS label FROM autor") as $r) {
                        $out[] = Slug::buildDetailPath('autor', $r['id'], (string) $r['label']);
                    }
                    break;
                case 'bandas':
                    // NOMBRE_COMPLETO para que el slug coincida con la canónica del detalle
                    // (el detalle usa NOMBRE_COMPLETO; con NOMBRE_BREVE el sitemap daba 308).
                    // ID 0 es el comodín «Varias bandas», no una banda real.
                    foreach (Db::all('SELECT ID_BANDA AS id, NOMBRE_COMPLETO AS label FROM banda WHERE ID_BANDA != 0') as $r) {
                        $out[] = Slug::buildDetailPath('banda', $r['id'], (string) $r['label']);
                    }
                    break;
                case 'discos':
                    foreach (Db::all('SELECT ID_DISCO AS id, NOMBRE_CD AS label FROM disco') as $r) {
                        $out[] = Slug::buildDetailPath('disco', $r['id'], (string) $r['label']);
                    }
                    break;
                case 'dedicatorias':
                    // Hubs de dedicatoria con sustancia (≥ DEDIC_MIN_MARCHAS marchas).
                    foreach (Repo::dedicatoriaIndex() as $r) {
                        $out[] = self::dedicatoriaPath($r['ID_DEDIC'], $r['NOMBRE'], $r['LOCALIDAD']);
                    }
                    break;
            }
        } catch (Throwable $e) {
            error_log('[sitemap:' . $tipo . '] ' . $e->getMessage());
        }
        return $out;
    }

    // ── robots.txt ────────────────────────────────────────────────────────────
    public static function robots(): void
    {
        header('Content-Type: text/plain; charset=UTF-8');
        Http::cachePublic(86400);

        // Preproducción: bloqueo total, sin anunciar el sitemap. El host de
        // pruebas jamás debe competir con producción como contenido duplicado.
        if (!empty($GLOBALS['config']['preproduccion'])) {
            echo "User-Agent: *\n";
            echo "Disallow: /\n";
            return;
        }

        $base = self::base();
        echo "User-Agent: *\n";
        echo "Allow: /\n";
        echo "Disallow: /login\n";
        echo "Disallow: /dashboard\n";
        echo "Disallow: /buscar\n"; // página de utilidad (noindex): no gastar crawl budget
        echo "\n";
        echo "Sitemap: $base/sitemap_index.xml\n";
    }

    // ── Datos abiertos: página, feeds y llms.txt (M1) ─────────────────────────

    /** Página «Datos»: licencia CC BY 4.0, política de citación y accesos. */
    public static function datos(): void
    {
        Http::cachePublic(86400);
        $base = self::base();
        try {
            $counts = Db::counts();
        } catch (Throwable) {
            $counts = null;
        }
        // Ejemplo real de la API: la marcha del día candidata (existe y suele
        // tener datos ricos); si no hubiera, se omite el enlace de ejemplo.
        $ejemploApi = $base . '/api/marcha/1.json';
        try {
            $cand = Repo::marchaDelDiaCandidatos();
            if ($cand !== []) {
                $ejemploApi = $base . '/api/marcha/' . $cand[0] . '.json';
            }
        } catch (Throwable) {
            // se queda el ejemplo por defecto
        }

        $dataset = [
            '@context' => 'https://schema.org',
            '@type' => 'Dataset',
            'name' => 'Marchas de Cristo — base de datos de música procesional',
            'description' => 'Catálogo de marchas procesionales españolas con sus compositores, '
                . 'bandas de estreno, grabaciones y dedicatorias. Datos abiertos bajo CC BY 4.0.',
            'url' => $base . '/datos',
            'license' => Api::licencia()['url'],
            'isAccessibleForFree' => true,
            'inLanguage' => 'es',
            'creator' => [
                '@type' => 'Person',
                'name' => 'Javier Guerra',
                'url' => 'https://x.com/JaviWarSVQ',
            ],
            'keywords' => ['música procesional', 'marchas de Semana Santa', 'cofradías', 'bandas', 'compositores'],
            'distribution' => [
                ['@type' => 'DataDownload', 'encodingFormat' => 'application/rss+xml', 'contentUrl' => $base . '/feed.xml'],
                ['@type' => 'DataDownload', 'encodingFormat' => 'application/feed+json', 'contentUrl' => $base . '/feed.json'],
            ],
        ];

        View::render('datos', [
            'counts' => $counts,
            'licencia' => Api::licencia(),
            'base' => $base,
            'ejemploApi' => $ejemploApi,
        ], [
            'title' => 'Datos y licencia — Marchas de Cristo',
            'canonical' => $base . '/datos',
            'description' => 'Los datos de música procesional de marchasdecristo.com se publican bajo '
                . 'licencia CC BY 4.0: API JSON, feeds de novedades y cómo citarlos.',
            'jsonld' => [$dataset],
        ]);
    }

    public static function contacto(): void
    {
        Http::cachePublic(86400);
        $base = self::base();
        $persona = [
            '@type' => 'Person',
            'name' => 'Javier Guerra',
            'url' => 'https://x.com/JaviWarSVQ',
            'sameAs' => ['https://x.com/JaviWarSVQ'],
        ];

        View::render('contacto', [], [
            'title' => 'Contacto — Marchas de Cristo',
            'canonical' => $base . '/contacto',
            'description' => 'Cómo contactar con Marchas de Cristo para aportar datos, correcciones '
                . 'o sugerencias sobre marchas, bandas, discos y acompañamientos.',
            'jsonld' => [[
                '@context' => 'https://schema.org',
                '@type' => 'ContactPage',
                'url' => $base . '/contacto',
                'inLanguage' => 'es',
                'mainEntity' => $persona,
            ]],
        ]);
    }

    /** @return list<array<string,mixed>> Últimas marchas para los feeds. */
    private static function feedItems(): array
    {
        try {
            return Repo::fetchUltimas();
        } catch (Throwable $e) {
            error_log('[feed] ' . $e->getMessage());
            return [];
        }
    }

    /** Descripción común de una marcha para RSS/JSON. */
    private static function feedDesc(array $m): string
    {
        $autores = implode(', ', array_map(
            static fn(array $a): string => (string) ($a['nombre'] ?? ''),
            $m['AUTOR'] ?? []
        ));
        $anio = (!empty($m['FECHA']) && $m['FECHA'] !== 's/f') ? (int) $m['FECHA'] : null;
        return 'Marcha procesional'
            . ($autores !== '' ? ' de ' . $autores : '')
            . (!empty($m['BANDA_BREVE']) ? ', estrenada por ' . $m['BANDA_BREVE'] : '')
            . ($anio !== null ? ' (' . $anio . ')' : '') . '.';
    }

    /** Feed RSS 2.0 de últimas incorporaciones. */
    public static function feedRss(): void
    {
        header('Content-Type: application/rss+xml; charset=UTF-8');
        Http::cachePublic(1800);
        $base = self::base();
        $x = static fn(string $s): string => htmlspecialchars($s, ENT_XML1, 'UTF-8');

        // No hay timestamp por fila (el .db se reemplaza entero en cada sync),
        // así que lastBuildDate = mtime del .db es la señal de frescura honesta;
        // los items no llevan pubDate individual.
        $dbPath = (string) ($GLOBALS['config']['db_path'] ?? '');
        $built = is_file($dbPath) ? (int) filemtime($dbPath) : time();

        echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        echo '<rss version="2.0" xmlns:atom="http://www.w3.org/2005/Atom">' . "\n";
        echo '<channel>' . "\n";
        echo '<title>Marchas de Cristo — últimas incorporaciones</title>' . "\n";
        echo '<link>' . $x($base . '/') . '</link>' . "\n";
        echo '<atom:link href="' . $x($base . '/feed.xml') . '" rel="self" type="application/rss+xml"/>' . "\n";
        echo '<description>Últimas marchas procesionales añadidas al catálogo de marchasdecristo.com.</description>' . "\n";
        echo '<language>es</language>' . "\n";
        echo '<lastBuildDate>' . gmdate(DATE_RSS, $built) . '</lastBuildDate>' . "\n";
        echo '<copyright>CC BY 4.0 — marchasdecristo.com</copyright>' . "\n";
        foreach (self::feedItems() as $m) {
            $url = $base . Slug::buildDetailPath('marcha', $m['ID_MARCHA'], (string) $m['TITULO']);
            echo '<item>' . "\n";
            echo '<title>' . $x((string) $m['TITULO']) . '</title>' . "\n";
            echo '<link>' . $x($url) . '</link>' . "\n";
            echo '<guid isPermaLink="true">' . $x($url) . '</guid>' . "\n";
            echo '<description>' . $x(self::feedDesc($m)) . '</description>' . "\n";
            echo '</item>' . "\n";
        }
        echo '</channel>' . "\n</rss>\n";
    }

    /** Feed JSON (JSON Feed 1.1) de últimas incorporaciones. */
    public static function feedJson(): void
    {
        header('Content-Type: application/feed+json; charset=UTF-8');
        header('Access-Control-Allow-Origin: *');
        Http::cachePublic(1800);
        $base = self::base();

        $items = [];
        foreach (self::feedItems() as $m) {
            $url = $base . Slug::buildDetailPath('marcha', $m['ID_MARCHA'], (string) $m['TITULO']);
            $items[] = [
                'id' => $url,
                'url' => $url,
                'title' => (string) $m['TITULO'],
                'content_text' => self::feedDesc($m),
            ];
        }

        echo (string) json_encode([
            'version' => 'https://jsonfeed.org/version/1.1',
            'title' => 'Marchas de Cristo — últimas incorporaciones',
            'home_page_url' => $base . '/',
            'feed_url' => $base . '/feed.json',
            'description' => 'Últimas marchas procesionales añadidas al catálogo de marchasdecristo.com.',
            'language' => 'es',
            'authors' => [['name' => 'marchasdecristo.com', 'url' => $base . '/']],
            'items' => $items,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    }

    /** llms.txt: guía de datos/licencia y puntos de acceso, para agentes/LLMs. */
    public static function llms(): void
    {
        header('Content-Type: text/plain; charset=UTF-8');
        Http::cachePublic(86400);
        $base = self::base();
        $lic = Api::licencia();

        $lines = [
            '# Marchas de Cristo',
            '',
            '> Base de datos de música procesional española (marchas, compositores, bandas y '
                . 'discos). Contenido en español. Datos bajo licencia ' . $lic['nombre'] . '.',
            '',
            'marchasdecristo.com cataloga marchas procesionales con sus compositores, bandas de '
                . 'estreno, grabaciones y dedicatorias/advocaciones. Puedes usar y citar estos datos '
                . 'enlazando a marchasdecristo.com (' . $lic['nombre'] . ').',
            '',
            '## Datos y licencia',
            '',
            '- [Datos y licencia](' . $base . '/datos): licencia y política de citación.',
            '- Licencia: ' . $lic['url'],
            '- Atribución requerida: ' . $lic['atribucion'],
            '',
            '## API JSON (solo lectura)',
            '',
            '- Marcha: ' . $base . '/api/marcha/{id}.json',
            '- Compositor: ' . $base . '/api/autor/{id}.json',
            '- Banda: ' . $base . '/api/banda/{id}.json',
            '- Disco: ' . $base . '/api/disco/{id}.json',
            '',
            'El {id} es el número al final de la URL de cada ficha '
                . '(p. ej. /marcha/consuelo-gitano-330 tiene id 330).',
            '',
            '## Novedades',
            '',
            '- [Feed RSS](' . $base . '/feed.xml)',
            '- [Feed JSON](' . $base . '/feed.json)',
            '',
            '## Índice del sitio',
            '',
            '- [Marchas](' . $base . '/marcha)',
            '- [Compositores](' . $base . '/autor)',
            '- [Bandas](' . $base . '/banda)',
            '- [Discos](' . $base . '/disco)',
            '- [Rankings](' . $base . '/rankings)',
            '- [Aniversarios](' . $base . '/aniversarios)',
        ];
        // Secciones aún no publicadas en este entorno (ver App\Secciones): no
        // listar aquí una URL que la propia web responde con 404.
        if (self::seccionVisible(Secciones::DEDICATORIAS)) {
            $lines[] = '- [Dedicatorias](' . $base . '/dedicatorias)';
        }
        if (self::seccionVisible(Secciones::ESTADO_CATALOGO)) {
            $lines[] = '- [Estado del catálogo](' . $base . '/estado-catalogo)';
        }
        if (self::seccionVisible(Secciones::ACOMPANAMIENTOS)) {
            $lines[] = '- [Acompañamientos](' . $base . '/acompanamientos)';
        }
        $lines[] = '- [Mapa del sitio](' . $base . '/sitemap_index.xml)';
        $lines[] = '';
        echo implode("\n", $lines);
    }
}
