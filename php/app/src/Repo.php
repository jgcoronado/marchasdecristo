<?php

declare(strict_types=1);

namespace App;

/**
 * Capa de lectura — port de nextjs/lib/api.ts.
 *
 * Diferencia intencionada: la serialización de autores NO usa json_group_array
 * (SQLite 3.34 de HelioHost puede no traer JSON1). En su lugar se agrupan en PHP
 * con autoresFor(). El resto del SQL es fiel al original para garantizar paridad.
 */
final class Repo
{
    // ── Helpers ────────────────────────────────────────────────────────────

    private static function buildFtsQuery(string $raw): ?string
    {
        $cleaned = trim((string) preg_replace('/[^\p{L}\p{N}\s]/u', ' ', $raw));
        if ($cleaned === '') {
            return null;
        }
        $tokens = preg_split('/\s+/', $cleaned) ?: [];
        return implode(' ', array_map(static fn(string $t): string => '"' . $t . '"', $tokens));
    }

    /** Palabras que se escriben al buscar y no distinguen nada. */
    private const PALABRAS_VACIAS = ['a', 'al', 'de', 'del', 'el', 'en', 'la', 'las', 'los', 'y'];
    private const PALABRAS_HERMANDAD = ['cofradia', 'cofradias', 'hdad', 'hdades', 'hermandad', 'hermandades'];

    /**
     * Palabras de una búsqueda escrita con naturalidad, sin tildes ni signos:
     * «Hermandad de los Gitanos» → [gitanos]. Si solo hay palabras vacías se
     * devuelven todas, para no convertir la búsqueda en un listado completo.
     * @return list<string>
     */
    public static function palabrasBusqueda(?string $q, bool $sinHermandad = false): array
    {
        $todas = preg_split('/[^\p{L}\p{N}]+/u', Db::noAcc($q), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $vacias = $sinHermandad ? [...self::PALABRAS_VACIAS, ...self::PALABRAS_HERMANDAD] : self::PALABRAS_VACIAS;
        $utiles = array_values(array_diff($todas, $vacias));
        return array_slice($utiles !== [] ? $utiles : $todas, 0, 8);
    }

    /** Muta la fila: FECHA null o '' → 's/f'. Espejo de normalizeFecha(). */
    private static function normalizeFecha(array &$row): void
    {
        if (!array_key_exists('FECHA', $row)) {
            return;
        }
        if ($row['FECHA'] === null || $row['FECHA'] === '') {
            $row['FECHA'] = 's/f';
        }
    }

    /**
     * Autores por marcha, agrupados en PHP (equivale al json_group_array del SQL).
     * La concatenación del nombre se hace EN SQL para replicar la propagación de
     * NULL de SQLite (NOMBRE || ' ' || APELLIDOS con APELLIDOS NULL → NULL).
     *
     * @param  list<int> $marchaIds
     * @return array<int, list<array{autorId:int, nombre:?string}>>
     */
    private static function autoresFor(array $marchaIds): array
    {
        if ($marchaIds === []) {
            return [];
        }
        $placeholders = implode(',', array_fill(0, count($marchaIds), '?'));
        $rows = Db::all(
            "SELECT ma.ID_MARCHA AS mid, a.ID_AUTOR,
                    (a.NOMBRE || ' ' || a.APELLIDOS) AS nombre
             FROM marcha_autor ma
             INNER JOIN autor a ON a.ID_AUTOR = ma.ID_AUTOR
             WHERE ma.ID_MARCHA IN ($placeholders)
             ORDER BY ma.ID_MARCHA, a.APELLIDOS",
            array_values($marchaIds)
        );

        $map = [];
        $seen = [];
        foreach ($rows as $r) {
            $mid = (int) $r['mid'];
            $aid = (int) $r['ID_AUTOR'];
            $key = $mid . '#' . $aid;
            if (isset($seen[$key])) {
                continue; // DISTINCT
            }
            $seen[$key] = true;
            $map[$mid][] = ['autorId' => $aid, 'nombre' => $r['nombre']];
        }
        return $map;
    }

    /** Asigna la lista de autores a cada fila (por ID_MARCHA). */
    public static function attachAutores(array &$rows): void
    {
        $ids = [];
        foreach ($rows as $r) {
            if (isset($r['ID_MARCHA'])) {
                $ids[] = (int) $r['ID_MARCHA'];
            }
        }
        $map = self::autoresFor($ids);
        foreach ($rows as &$r) {
            $mid = isset($r['ID_MARCHA']) ? (int) $r['ID_MARCHA'] : 0;
            $r['AUTOR'] = $map[$mid] ?? [];
        }
        unset($r);
    }

    // ── Marcha ───────────────────────────────────────────────────────────────

    public static function fetchMarcha(string $id): ?array
    {
        $marcha = Db::one(
            "SELECT m.ID_MARCHA, m.TITULO, m.DEDICATORIA, m.LOCALIDAD, m.PROVINCIA, m.AUDIO, m.FECHA,
                    m.BANDA_ESTRENO, m.DETALLES_MARCHA, m.TIPO, m.ESTILO, m.DURACION_SEG,
                    b.NOMBRE_BREVE AS BANDA_NOMBRE, b.LOCALIDAD AS BANDA_LOC,
                    b.NOMBRE_COMPLETO AS BANDA_NOMBRE_COMPLETO,
                    (b.NOMBRE_BREVE || ' (' || b.LOCALIDAD || ')') AS BANDA
             FROM marcha m
             LEFT OUTER JOIN banda b ON b.ID_BANDA = m.BANDA_ESTRENO
             WHERE m.ID_MARCHA = ?
               AND EXISTS (SELECT 1 FROM marcha_autor ma WHERE ma.ID_MARCHA = m.ID_MARCHA)",
            [$id]
        );
        if ($marcha === null) {
            return null;
        }
        self::normalizeFecha($marcha);
        $mid = (int) $marcha['ID_MARCHA'];
        $marcha['AUTOR'] = self::autoresFor([$mid])[$mid] ?? [];

        // Autores en forma de autoridad ("Apellidos, Nombre") con recuento de obra,
        // para el asiento y la descripción de la ficha de catálogo.
        $marcha['AUTORES_FICHA'] = Db::all(
            "SELECT a.ID_AUTOR, a.NOMBRE, a.APELLIDOS, a.F_NAC, a.F_DEF,
                    (SELECT COUNT(*) FROM marcha_autor x WHERE x.ID_AUTOR = a.ID_AUTOR) AS N_MARCHAS
             FROM marcha_autor ma INNER JOIN autor a ON a.ID_AUTOR = ma.ID_AUTOR
             WHERE ma.ID_MARCHA = ? ORDER BY a.APELLIDOS",
            [$id]
        );

        $marcha['DEDIC'] = self::dedicatoriaDe((string) ($marcha['DEDICATORIA'] ?? ''), (string) ($marcha['LOCALIDAD'] ?? ''));

        $marcha['BANDA_ESTRENOS'] = 0;
        if (!empty($marcha['BANDA_ESTRENO'])) {
            $row = Db::one('SELECT COUNT(*) AS n FROM marcha WHERE BANDA_ESTRENO = ?', [$marcha['BANDA_ESTRENO']]);
            $marcha['BANDA_ESTRENOS'] = (int) ($row['n'] ?? 0);
        }

        // Grabaciones: una fila por aparición en disco, con pista y banda intérprete
        // (la del vínculo dm.DM_BANDA si existe; si no, la banda propietaria del disco).
        $discos = Db::all(
            "SELECT d.ID_DISCO, d.NOMBRE_CD, d.FECHA_CD, dm.NUMEROMARCHA, dm.DURACION_SEG,
                    COALESCE(dm.PERCUSION, d.PERCUSION, 0) AS PERCUSION,
                    COALESCE(bi.ID_BANDA, b.ID_BANDA) AS ID_BANDA,
                    COALESCE(bi.NOMBRE_BREVE, b.NOMBRE_BREVE) AS BANDA_BREVE,
                    COALESCE(bi.LOCALIDAD, b.LOCALIDAD) AS BANDA_LOC,
                    (COALESCE(bi.NOMBRE_BREVE, b.NOMBRE_BREVE) || ' (' || COALESCE(bi.LOCALIDAD, b.LOCALIDAD) || ')') AS BANDA
             FROM disco d
             INNER JOIN disco_marcha dm ON dm.ID_DISCO = d.ID_DISCO
             LEFT OUTER JOIN banda b  ON b.ID_BANDA  = d.BANDADISCO
             LEFT OUTER JOIN banda bi ON bi.ID_BANDA = dm.DM_BANDA
             WHERE dm.IDMARCHA = ? ORDER BY d.FECHA_CD ASC, d.NOMBRE_CD ASC",
            [$id]
        );
        $marcha['discosLength'] = count($discos);
        $marcha['discos'] = $discos;

        $primera = null;
        foreach ($discos as $d) {
            $y = (int) ($d['FECHA_CD'] ?? 0);
            if ($y > 1800 && ($primera === null || $y < $primera)) $primera = $y;
        }
        $marcha['PRIMERA_GRABACION'] = $primera;

        // Posición en el catálogo y registros vecinos (‹ M-x · n de N · M-y ›).
        $valid = 'EXISTS (SELECT 1 FROM marcha_autor ma WHERE ma.ID_MARCHA = m.ID_MARCHA)';
        $marcha['REG_TOTAL'] = (int) (Db::one("SELECT COUNT(*) AS n FROM marcha m WHERE $valid")['n'] ?? 0);
        $marcha['REG_POS'] = (int) (Db::one("SELECT COUNT(*) AS n FROM marcha m WHERE m.ID_MARCHA <= ? AND $valid", [$id])['n'] ?? 0);
        $marcha['REG_PREV'] = Db::one("SELECT m.ID_MARCHA, m.TITULO FROM marcha m WHERE m.ID_MARCHA < ? AND $valid ORDER BY m.ID_MARCHA DESC LIMIT 1", [$id]);
        $marcha['REG_NEXT'] = Db::one("SELECT m.ID_MARCHA, m.TITULO FROM marcha m WHERE m.ID_MARCHA > ? AND $valid ORDER BY m.ID_MARCHA ASC LIMIT 1", [$id]);

        // Recuentos para las remisiones «véase también».
        $marcha['N_MISMO_ANIO'] = 0;
        if (!empty($marcha['FECHA'])) {
            $marcha['N_MISMO_ANIO'] = (int) (Db::one("SELECT COUNT(*) AS n FROM marcha m WHERE m.FECHA = ? AND $valid", [$marcha['FECHA']])['n'] ?? 0);
        }
        $marcha['N_MISMA_PROV'] = 0;
        if (!empty($marcha['PROVINCIA'])) {
            $marcha['N_MISMA_PROV'] = (int) (Db::one("SELECT COUNT(*) AS n FROM marcha m WHERE m.PROVINCIA = ? AND $valid", [$marcha['PROVINCIA']])['n'] ?? 0);
        }
        $marcha['N_MISMO_ESTILO'] = 0;
        if (!empty($marcha['ESTILO'])) {
            $marcha['N_MISMO_ESTILO'] = (int) (Db::one("SELECT COUNT(*) AS n FROM marcha m WHERE m.ESTILO = ? AND $valid", [$marcha['ESTILO']])['n'] ?? 0);
        }

        // Fecha de publicación del vídeo (solo para las marchas creadas vía la
        // ingesta de YouTube): habilita uploadDate en el VideoObject, que Google
        // exige para los rich results de vídeo. Sin este dato no se emite el
        // VideoObject (los audios heredados no lo tienen), pero el reproductor
        // embebido se muestra igual.
        $marcha['VIDEO_UPLOAD'] = null;
        $ytid = Media::youtubeId($marcha['AUDIO'] ?? null);
        if ($ytid !== null) {
            $row = Db::one(
                "SELECT PUBLICADO_AT FROM ingest_candidato
                 WHERE MARCHA_CREADA = ? AND VIDEO_ID = ? AND PUBLICADO_AT IS NOT NULL AND PUBLICADO_AT != ''
                 ORDER BY REVIEWED_AT DESC LIMIT 1",
                [$id, $ytid]
            );
            $marcha['VIDEO_UPLOAD'] = $row['PUBLICADO_AT'] ?? null;
        }
        return $marcha;
    }

    /** Margen de años para considerar «de fechas similares» dos marchas. */
    private const RELACIONADAS_MARGEN = 3;

    /**
     * Marchas relacionadas para la ficha. Cuatro criterios, por orden:
     *   1. mismo autor y misma banda de estreno, otro año;
     *   2. mismo autor, otra banda, años similares (± RELACIONADAS_MARGEN);
     *   3. misma banda, otro autor, mismo año;
     *   4. misma localidad, otro autor y otra banda, años similares.
     * Se toma una de cada criterio por vuelta hasta llegar a $max, así que un
     * criterio con muchas marchas no desplaza a los demás. Dentro de cada uno
     * van primero las de año más próximo.
     *
     * Un dato que no consta no cuenta como distinto: sin banda de estreno
     * conocida la marcha no entra en los criterios que comparan bandas, salvo
     * que sea la de la ficha la que no la tiene.
     *
     * @param list<int> $autorIds
     * @return list<array<string,mixed>> ID_MARCHA, TITULO, FECHA, BANDA_ESTRENO, BANDA_BREVE, BANDA_LOC, AUTOR
     */
    public static function marchasRelacionadas(int $id, array $autorIds, ?int $anio, ?string $localidad, ?int $bandaEstreno, int $max = 5): array
    {
        $banda = ($bandaEstreno ?? 0) > 0 ? (int) $bandaEstreno : null;
        $localidad = trim((string) $localidad);
        $ph = $autorIds !== [] ? implode(',', array_fill(0, count($autorIds), '?')) : 'NULL';
        $deAutor = "EXISTS (SELECT 1 FROM marcha_autor ma WHERE ma.ID_MARCHA = m.ID_MARCHA AND ma.ID_AUTOR IN ($ph))";
        $conAutor = 'EXISTS (SELECT 1 FROM marcha_autor ma WHERE ma.ID_MARCHA = m.ID_MARCHA)';
        $otraBanda = $banda !== null ? 'm.BANDA_ESTRENO > 0 AND m.BANDA_ESTRENO != ?' : '1=1';
        $valOtraBanda = $banda !== null ? [$banda] : [];
        $similar = 'm.FECHA BETWEEN ? AND ?';
        $valSimilar = $anio !== null ? [$anio - self::RELACIONADAS_MARGEN, $anio + self::RELACIONADAS_MARGEN] : [];

        $criterios = [];
        if ($autorIds !== [] && $banda !== null) {
            $criterios[] = ["$deAutor AND m.BANDA_ESTRENO = ?" . ($anio !== null ? ' AND m.FECHA != ?' : ''),
                [...$autorIds, $banda, ...($anio !== null ? [$anio] : [])]];
        }
        if ($autorIds !== [] && $anio !== null) {
            $criterios[] = ["$deAutor AND $otraBanda AND $similar", [...$autorIds, ...$valOtraBanda, ...$valSimilar]];
        }
        if ($banda !== null && $anio !== null) {
            $criterios[] = ["$conAutor AND NOT $deAutor AND m.BANDA_ESTRENO = ? AND m.FECHA = ?", [...$autorIds, $banda, $anio]];
        }
        if ($localidad !== '' && $anio !== null) {
            $criterios[] = ["$conAutor AND NOT $deAutor AND m.LOCALIDAD = ? AND $otraBanda AND $similar",
                [...$autorIds, $localidad, ...$valOtraBanda, ...$valSimilar]];
        }

        $grupos = [];
        foreach ($criterios as [$cond, $vals]) {
            $grupos[] = Db::all(
                "SELECT m.ID_MARCHA, m.TITULO, m.FECHA, m.BANDA_ESTRENO,
                        b.NOMBRE_BREVE AS BANDA_BREVE, b.LOCALIDAD AS BANDA_LOC
                 FROM marcha m LEFT OUTER JOIN banda b ON b.ID_BANDA = m.BANDA_ESTRENO
                 WHERE m.ID_MARCHA != ? AND $cond
                 ORDER BY ABS(m.FECHA - ?), m.TITULO LIMIT ?",
                [$id, ...$vals, $anio ?? 0, $max]
            );
        }

        // Una por criterio y vuelta; $g recuerda de qué criterio viene cada una
        // para devolverlas agrupadas (primero las del mismo autor).
        $out = [];
        for ($vuelta = 0; $vuelta < $max; $vuelta++) {
            foreach ($grupos as $g => $filas) {
                if (count($out) >= $max || !isset($filas[$vuelta])) continue;
                $out[(int) $filas[$vuelta]['ID_MARCHA']] ??= $filas[$vuelta] + ['G' => $g];
            }
        }
        if ($out === []) return [];

        usort($out, static fn(array $x, array $y): int => $x['G'] <=> $y['G']);
        foreach ($out as &$r) {
            unset($r['G']);
            self::normalizeFecha($r);
        }
        unset($r);
        self::attachAutores($out);
        return $out;
    }

    /**
     * ¿Se puede escuchar la marcha? Un enlace curado (enlace_streaming) o el de
     * marcha.AUDIO, que la ficha también enseña en «Escuchar»: con solo los
     * curados, más de mil marchas con audio salían como si no lo tuvieran.
     */
    private const SQL_TIENE_RRSS = "(m.AUDIO LIKE 'http%' OR EXISTS (SELECT 1 FROM enlace_streaming es
                            WHERE es.TIPO_ENT = 'marcha' AND es.ID_ENT = m.ID_MARCHA)) AS TIENE_RRSS";

    /**
     * WHERE + values de la búsqueda de marchas. $exclude omite un criterio
     * (para calcular facetas sin su propio filtro; 'fecha' excluye desde+hasta).
     * @return array{0:string,1:list<mixed>}
     */
    private static function marchaWhere(array $params, ?string $exclude = null): array
    {
        $conditions = [];
        $values = [];
        $on = static fn(string $k): bool => $k !== $exclude && !empty($params[$k]);

        $titulo = $exclude !== 'titulo' ? (string) ($params['titulo'] ?? '') : '';
        $fts = $titulo !== '' ? self::buildFtsQuery($titulo) : null;
        if ($fts !== null) {
            $conditions[] = 'm.ID_MARCHA IN (SELECT rowid FROM marcha_fts WHERE marcha_fts MATCH ?)';
            $values[] = $fts;
        }
        if ($exclude !== 'fecha' && !empty($params['fechaDesde'])) { $conditions[] = 'm.FECHA >= ?'; $values[] = $params['fechaDesde']; }
        if ($exclude !== 'fecha' && !empty($params['fechaHasta'])) { $conditions[] = 'm.FECHA <= ?'; $values[] = $params['fechaHasta']; }
        // Autor: cada palabra debe estar en el nombre, los apellidos o el nombre
        // artístico de un mismo compositor ("lópez cristóbal" vale igual).
        if ($on('autor')) {
            $palabras = preg_split('/[\s,]+/u', (string) $params['autor'], -1, PREG_SPLIT_NO_EMPTY) ?: [];
            $porPalabra = [];
            foreach (array_slice($palabras, 0, 8) as $palabra) {
                $porPalabra[] = "NOACC(COALESCE(a.NOMBRE, '') || ' ' || COALESCE(a.APELLIDOS, '') || ' ' || COALESCE(a.NOMBRE_ART, '')) LIKE ?";
                $values[] = '%' . Db::noAcc($palabra) . '%';
            }
            if ($porPalabra !== []) {
                $conditions[] = 'EXISTS (SELECT 1 FROM marcha_autor ma2 JOIN autor a ON a.ID_AUTOR = ma2.ID_AUTOR
                                 WHERE ma2.ID_MARCHA = m.ID_MARCHA AND ' . implode(' AND ', $porPalabra) . ')';
            }
        }
        if ($on('dedicatoria')) { $conditions[] = 'NOACC(m.DEDICATORIA) LIKE ?'; $values[] = '%' . Db::noAcc($params['dedicatoria']) . '%'; }
        if ($on('localidad')) { $conditions[] = 'NOACC(m.LOCALIDAD) LIKE ?'; $values[] = '%' . Db::noAcc($params['localidad']) . '%'; }
        if ($on('provincia')) { $conditions[] = 'NOACC(m.PROVINCIA) LIKE ?'; $values[] = '%' . Db::noAcc($params['provincia']) . '%'; }
        if ($on('tipo')) { $conditions[] = 'm.TIPO = ?'; $values[] = $params['tipo']; }
        if ($on('estilo')) { $conditions[] = 'm.ESTILO = ?'; $values[] = $params['estilo']; }

        $where = $conditions !== [] ? implode(' AND ', $conditions) : '1=1';
        return ["EXISTS (SELECT 1 FROM marcha_autor ma WHERE ma.ID_MARCHA = m.ID_MARCHA) AND $where", $values];
    }

    public static function searchMarchas(string $query, int $page = 1, int $limit = 20): array
    {
        parse_str($query, $params);
        [$baseWhere, $values] = self::marchaWhere($params);

        // El sentido por defecto es el natural de cada columna (título A-Z, año y
        // grabaciones de más a menos); ?dir= lo invierte desde la cabecera.
        $dir = (string) ($params['dir'] ?? '');
        $orderBy = match ((string) ($params['orden'] ?? '')) {
            'grabaciones' => 'N_GRAB ' . ($dir === 'asc' ? 'ASC' : 'DESC') . ', ORDEN(m.TITULO) ASC',
            'fecha' => ($dir === 'asc' ? 'm.FECHA IS NULL, m.FECHA ASC' : 'm.FECHA DESC') . ', ORDEN(m.TITULO) ASC',
            default => 'ORDEN(m.TITULO) ' . ($dir === 'desc' ? 'DESC' : 'ASC'),
        };

        $countRow = Db::one("SELECT COUNT(*) AS n FROM marcha m WHERE $baseWhere", $values);
        $totalRows = (int) ($countRow['n'] ?? 0);
        $offset = ($page - 1) * $limit;

        $rows = Db::all(
            "SELECT m.ID_MARCHA, m.TITULO, m.DEDICATORIA, m.LOCALIDAD, m.PROVINCIA, m.AUDIO, m.FECHA,
                    m.BANDA_ESTRENO, b.NOMBRE_BREVE AS BANDA_BREVE,
                    (SELECT COUNT(*) FROM disco_marcha dm WHERE dm.IDMARCHA = m.ID_MARCHA) AS N_GRAB,
                    " . self::SQL_TIENE_RRSS . "
             FROM marcha m
             LEFT OUTER JOIN banda b ON b.ID_BANDA = m.BANDA_ESTRENO
             WHERE $baseWhere
             ORDER BY $orderBy LIMIT ? OFFSET ?",
            [...$values, $limit, $offset]
        );
        foreach ($rows as &$r) {
            self::normalizeFecha($r);
        }
        unset($r);
        self::attachAutores($rows);

        return ['rowsReturned' => count($rows), 'totalRows' => $totalRows, 'data' => $rows];
    }

    /**
     * Facetas del explorador de marchas: tipo, estilo, provincia y década, cada
     * una contada sobre el resultado filtrado sin su propio criterio.
     * @return array{tipo:list<array>,estilo:list<array>,provincia:list<array>,decada:list<array>}
     */
    public static function marchaFacets(string $query): array
    {
        parse_str($query, $params);

        [$w, $v] = self::marchaWhere($params, 'tipo');
        $tipo = Db::all("SELECT m.TIPO AS K, COUNT(*) AS N FROM marcha m
                         WHERE $w AND m.TIPO IS NOT NULL AND m.TIPO != ''
                         GROUP BY m.TIPO ORDER BY N DESC LIMIT 6", $v);

        [$w, $v] = self::marchaWhere($params, 'estilo');
        $estilo = Db::all("SELECT m.ESTILO AS K, COUNT(*) AS N FROM marcha m
                           WHERE $w AND m.ESTILO IS NOT NULL AND m.ESTILO != ''
                           GROUP BY m.ESTILO ORDER BY N DESC LIMIT 6", $v);

        [$w, $v] = self::marchaWhere($params, 'provincia');
        $prov = Db::all("SELECT m.PROVINCIA AS K, COUNT(*) AS N FROM marcha m
                         WHERE $w AND m.PROVINCIA IS NOT NULL AND m.PROVINCIA != ''
                         GROUP BY m.PROVINCIA ORDER BY N DESC LIMIT 8", $v);

        [$w, $v] = self::marchaWhere($params, 'fecha');
        $dec = Db::all("SELECT (m.FECHA / 10) * 10 AS K, COUNT(*) AS N FROM marcha m
                        WHERE $w AND m.FECHA > 1900
                        GROUP BY K ORDER BY K DESC LIMIT 8", $v);

        return ['tipo' => $tipo, 'estilo' => $estilo, 'provincia' => $prov, 'decada' => $dec];
    }

    // ── Hubs de catálogo: año / estilo / provincia (C1, indexables) ──────────

    /**
     * Umbral de marchas para que un hub sea indexable y entre en el sitemap
     * (mismo criterio que DEDIC_MIN_MARCHAS: por debajo sería página thin).
     */
    public const HUB_MIN_MARCHAS = 2;

    /** Filas por página en los hubs (fijo: sin selector de límite). */
    public const HUB_PAGE_SIZE = 100;

    /**
     * Listado paginado de un hub: marchas vivas (con autor) que cumplen la
     * condición dada, con banda de estreno y nº de grabaciones, como el
     * explorador. Orden alfabético por título (consistente con /marcha).
     *
     * @param  list<mixed> $values
     * @return array{rowsReturned:int,totalRows:int,data:list<array<string,mixed>>}
     */
    private static function hubMarchas(string $condition, array $values, int $page): array
    {
        $where = "EXISTS (SELECT 1 FROM marcha_autor ma WHERE ma.ID_MARCHA = m.ID_MARCHA) AND $condition";
        $totalRows = (int) (Db::one("SELECT COUNT(*) AS n FROM marcha m WHERE $where", $values)['n'] ?? 0);
        $limit = self::HUB_PAGE_SIZE;
        $offset = ($page - 1) * $limit;

        $rows = Db::all(
            "SELECT m.ID_MARCHA, m.TITULO, m.DEDICATORIA, m.LOCALIDAD, m.PROVINCIA, m.FECHA,
                    m.BANDA_ESTRENO, b.NOMBRE_BREVE AS BANDA_BREVE,
                    (SELECT COUNT(*) FROM disco_marcha dm WHERE dm.IDMARCHA = m.ID_MARCHA) AS N_GRAB,
                    " . self::SQL_TIENE_RRSS . "
             FROM marcha m
             LEFT OUTER JOIN banda b ON b.ID_BANDA = m.BANDA_ESTRENO
             WHERE $where
             ORDER BY ORDEN(m.TITULO) ASC LIMIT ? OFFSET ?",
            [...$values, $limit, $offset]
        );
        foreach ($rows as &$r) {
            self::normalizeFecha($r);
        }
        unset($r);
        self::attachAutores($rows);

        return ['rowsReturned' => count($rows), 'totalRows' => $totalRows, 'data' => $rows];
    }

    public static function marchasDeAnio(string $anio, int $page = 1): array
    {
        return self::hubMarchas('m.FECHA = ?', [$anio], $page);
    }

    /** Múltiplos de 25 años cubiertos por /aniversarios/{año} (centenarios incluidos). */
    public const ANIVERSARIO_TRAMOS = [25, 50, 75, 100, 125, 150, 175, 200];

    /**
     * Marchas que cumplen aniversario "redondo" (25/50/.../200 años) en
     * $anio: una entrada por cada tramo con marchas reales ese año de
     * composición (los años sin coincidencia se omiten, no se rellenan
     * vacíos). Reutiliza hubMarchas vía marchasDeAnio, así que cada entrada
     * ya trae compositor/provincia/grabaciones con la misma forma que el hub
     * de año — hasta HUB_PAGE_SIZE por tramo (basta para destacar; el enlace
     * al hub del año de composición cubre el catálogo completo si hay más).
     * @return list<array{ANIOS:int,ANIO_COMPUESTO:int,result:array}>
     */
    public static function aniversariosDe(string $anio): array
    {
        $anioInt = (int) $anio;
        $out = [];
        foreach (self::ANIVERSARIO_TRAMOS as $m) {
            $anioComp = $anioInt - $m;
            if ($anioComp < 1000) continue;
            $result = self::marchasDeAnio((string) $anioComp, 1);
            if ((int) $result['totalRows'] > 0) {
                $out[] = ['ANIOS' => $m, 'ANIO_COMPUESTO' => $anioComp, 'result' => $result];
            }
        }
        return $out;
    }

    /** $estilo es el valor de BD: 'CCTT' o 'AM'. */
    public static function marchasDeEstilo(string $estilo, int $page = 1): array
    {
        return self::hubMarchas('m.ESTILO = ?', [$estilo], $page);
    }

    /** $provincia es el nombre exacto de BD (resuelto antes desde el slug). */
    public static function marchasDeProvincia(string $provincia, int $page = 1): array
    {
        return self::hubMarchas('m.PROVINCIA = ?', [$provincia], $page);
    }

    /**
     * Condición SQL de un hub de advocación (familia de dedicatorias): la
     * palabra aparece completa en la dedicatoria, sin acentos ni mayúsculas
     * («amor» no casa «Amorós»), y se excluyen las dedicatorias personales
     * («A María…», «Al Cristo…»), como hace el índice /dedicatorias.
     * @return array{0:string,1:list<string>}
     */
    private static function advocacionCond(string $term): array
    {
        return [
            "(' ' || NOACC(m.DEDICATORIA) || ' ') LIKE ?
             AND NOACC(m.DEDICATORIA) NOT LIKE 'a %' AND NOACC(m.DEDICATORIA) NOT LIKE 'al %'",
            ['% ' . Db::noAcc($term) . ' %'],
        ];
    }

    /** Marchas cuya dedicatoria contiene la advocación $term (hub /marcha/advocacion/…). */
    public static function marchasDeAdvocacion(string $term, int $page = 1): array
    {
        [$cond, $vals] = self::advocacionCond($term);
        return self::hubMarchas($cond, $vals, $page);
    }

    /** Nº de marchas vivas de una advocación, para el sitemap y los enlaces entre hubs. */
    public static function contarAdvocacion(string $term): int
    {
        [$cond, $vals] = self::advocacionCond($term);
        return (int) (Db::one(
            "SELECT COUNT(*) AS n FROM marcha m
             WHERE EXISTS (SELECT 1 FROM marcha_autor ma WHERE ma.ID_MARCHA = m.ID_MARCHA) AND $cond",
            $vals
        )['n'] ?? 0);
    }

    /**
     * Años con marchas vivas, con recuento. Alimenta el sitemap y los enlaces
     * año anterior/siguiente del hub.
     * @return list<array{K:int,N:int}>
     */
    public static function hubAnios(): array
    {
        return Db::all(
            "SELECT m.FECHA AS K, COUNT(*) AS N FROM marcha m
             WHERE m.FECHA > 1000
               AND EXISTS (SELECT 1 FROM marcha_autor ma WHERE ma.ID_MARCHA = m.ID_MARCHA)
             GROUP BY m.FECHA ORDER BY m.FECHA ASC"
        );
    }

    /**
     * Estilos con marchas vivas, con recuento (solo los dos valores curados).
     * @return list<array{K:string,N:int}>
     */
    public static function hubEstilos(): array
    {
        return Db::all(
            "SELECT m.ESTILO AS K, COUNT(*) AS N FROM marcha m
             WHERE m.ESTILO IN ('CCTT', 'AM')
               AND EXISTS (SELECT 1 FROM marcha_autor ma WHERE ma.ID_MARCHA = m.ID_MARCHA)
             GROUP BY m.ESTILO ORDER BY N DESC"
        );
    }

    /**
     * Provincias con marchas vivas, con recuento, de más a menos marchas.
     * Sirve para el sitemap, para resolver slug → nombre y para la home.
     * @return list<array{K:string,N:int}>
     */
    public static function hubProvincias(): array
    {
        return Db::all(
            "SELECT m.PROVINCIA AS K, COUNT(*) AS N FROM marcha m
             WHERE m.PROVINCIA IS NOT NULL AND m.PROVINCIA != ''
               AND EXISTS (SELECT 1 FROM marcha_autor ma WHERE ma.ID_MARCHA = m.ID_MARCHA)
             GROUP BY m.PROVINCIA ORDER BY N DESC, m.PROVINCIA ASC"
        );
    }

    // ── Admin: cargadores en crudo (para formularios de edición) ─────────────

    /** Fila cruda de marcha (sin normalizar FECHA, sin filtrar por autores). */
    public static function fetchMarchaRaw(string $id): ?array
    {
        return Db::one('SELECT * FROM marcha WHERE ID_MARCHA = ?', [$id]);
    }

    // ── Admin: curación de estilo (CCTT / AM) ─────────────────────────────────

    /**
     * Listado paginado de marchas para /dashboard/estilos, con la banda de
     * estreno y la de la primera grabación como contexto para decidir el
     * estilo a mano (mismo criterio que usa migrate_marcha_estilo.php).
     * @param array{estado?:string,q?:string} $filters
     * @return array{rowsReturned:int,totalRows:int,data:list<array<string,mixed>>}
     */
    public static function marchasEstiloAdmin(array $filters, int $page = 1, int $limit = 50): array
    {
        $conditions = [];
        $values = [];

        $estado = (string) ($filters['estado'] ?? 'pendiente');
        if ($estado === 'pendiente') {
            $conditions[] = 'm.ESTILO IS NULL';
        } elseif (in_array($estado, ['CCTT', 'AM'], true)) {
            $conditions[] = 'm.ESTILO = ?';
            $values[] = $estado;
        } // 'todos' → sin condición

        $q = trim((string) ($filters['q'] ?? ''));
        if ($q !== '') {
            $conditions[] = 'NOACC(m.TITULO) LIKE ?';
            $values[] = '%' . Db::noAcc($q) . '%';
        }
        $where = $conditions !== [] ? implode(' AND ', $conditions) : '1=1';

        $countRow = Db::one("SELECT COUNT(*) AS n FROM marcha m WHERE $where", $values);
        $total = (int) ($countRow['n'] ?? 0);
        $offset = ($page - 1) * $limit;

        $rows = Db::all(
            "SELECT m.ID_MARCHA, m.TITULO, m.FECHA, m.ESTILO, m.BANDA_ESTRENO,
                    be.NOMBRE_BREVE AS BANDA_ESTRENO_NOMBRE,
                    (SELECT bg.NOMBRE_BREVE
                       FROM disco_marcha dm
                       INNER JOIN disco d ON d.ID_DISCO = dm.ID_DISCO
                       LEFT OUTER JOIN banda bg ON bg.ID_BANDA = COALESCE(dm.DM_BANDA, d.BANDADISCO)
                      WHERE dm.IDMARCHA = m.ID_MARCHA
                      ORDER BY d.FECHA_CD ASC, d.NOMBRE_CD ASC LIMIT 1) AS PRIMERA_GRAB_BANDA
             FROM marcha m
             LEFT OUTER JOIN banda be ON be.ID_BANDA = m.BANDA_ESTRENO
             WHERE $where
             ORDER BY ORDEN(m.TITULO) ASC
             LIMIT ? OFFSET ?",
            [...$values, $limit, $offset]
        );
        foreach ($rows as &$r) {
            self::normalizeFecha($r);
        }
        unset($r);

        return ['rowsReturned' => count($rows), 'totalRows' => $total, 'data' => $rows];
    }

    /** Recuentos por estado para las pestañas de /dashboard/estilos. */
    public static function marchaEstiloCounts(): array
    {
        $row = Db::one(
            "SELECT COUNT(*) AS TODOS,
                    SUM(CASE WHEN ESTILO IS NULL THEN 1 ELSE 0 END) AS PENDIENTE,
                    SUM(CASE WHEN ESTILO = 'CCTT' THEN 1 ELSE 0 END) AS CCTT,
                    SUM(CASE WHEN ESTILO = 'AM' THEN 1 ELSE 0 END) AS AM
             FROM marcha"
        ) ?? [];
        return [
            'todos' => (int) ($row['TODOS'] ?? 0),
            'pendiente' => (int) ($row['PENDIENTE'] ?? 0),
            'CCTT' => (int) ($row['CCTT'] ?? 0),
            'AM' => (int) ($row['AM'] ?? 0),
        ];
    }

    /** Autores actuales de una marcha: [{ID_AUTOR, NOMBRE_COMPLETO}]. */
    public static function currentAutoresForMarcha(string $id): array
    {
        return Db::all(
            "SELECT a.ID_AUTOR, (a.NOMBRE || ' ' || a.APELLIDOS) AS NOMBRE_COMPLETO
             FROM marcha_autor ma INNER JOIN autor a ON a.ID_AUTOR = ma.ID_AUTOR
             WHERE ma.ID_MARCHA = ? ORDER BY a.APELLIDOS",
            [$id]
        );
    }

    /** Fila cruda de autor (para el formulario de edición). */
    public static function fetchAutorRaw(string $id): ?array
    {
        return Db::one('SELECT * FROM autor WHERE ID_AUTOR = ?', [$id]);
    }

    /** @param list<int> $ids  @return list<array{ID_AUTOR:int,NOMBRE_COMPLETO:string}> */
    public static function autoresByIds(array $ids): array
    {
        if ($ids === []) return [];
        $ph = implode(',', array_fill(0, count($ids), '?'));
        return Db::all(
            "SELECT ID_AUTOR, (NOMBRE || ' ' || APELLIDOS) AS NOMBRE_COMPLETO
             FROM autor WHERE ID_AUTOR IN ($ph) ORDER BY APELLIDOS",
            array_values($ids)
        );
    }

    /**
     * Predictivo de dedicatorias (panel de ingesta): combinaciones distintas de
     * DEDICATORIA/LOCALIDAD/PROVINCIA ya usadas en marchas existentes, para no
     * reescribir a mano hermandades que ya están en la BD. Ordenado por
     * frecuencia (la combinación más repetida primero).
     *
     * @return list<array{DEDICATORIA:string,LOCALIDAD:?string,PROVINCIA:?string,N:int}>
     */
    /**
     * Predictivo de dedicatorias (7+ caracteres). Con $prioLocalidad (la de la
     * banda del candidato en la ingesta), las de esa localidad van primero:
     * "Hdad Esperanza" casa en media Andalucía y la buena suele ser la de casa.
     */
    public static function searchDedicatorias(string $q, int $limit = 10, string $prioLocalidad = ''): array
    {
        if (mb_strlen($q) < 7) return [];
        return Db::all(
            "SELECT DEDICATORIA, LOCALIDAD, PROVINCIA, COUNT(*) AS N
             FROM marcha
             WHERE DEDICATORIA IS NOT NULL AND DEDICATORIA <> '' AND DEDICATORIA LIKE ?
             GROUP BY DEDICATORIA, LOCALIDAD, PROVINCIA
             ORDER BY (? <> '' AND LOCALIDAD = ? COLLATE NOCASE) DESC, N DESC, DEDICATORIA ASC
             LIMIT ?",
            ['%' . $q . '%', $prioLocalidad, $prioLocalidad, $limit]
        );
    }

    /**
     * Dedicatorias que ya tienen marchas de una localidad (y provincia, si se
     * da), para elegir de la lista en la ingesta en cuanto se fija la
     * localidad. Fuera las personales ("A Manuel Rodríguez", dedicatoria.PERSONAL):
     * aquí se buscan hermandades. Las marchas sin provincia también cuentan.
     * @return list<array{DEDICATORIA:string, LOCALIDAD:string, PROVINCIA:?string, N:int}>
     */
    public static function dedicatoriasDeLocalidad(string $localidad, string $provincia = ''): array
    {
        if (trim($localidad) === '') return [];
        return Db::all(
            "SELECT m.DEDICATORIA, MAX(m.LOCALIDAD) AS LOCALIDAD, MAX(m.PROVINCIA) AS PROVINCIA, COUNT(*) AS N
             FROM marcha m
             LEFT JOIN dedicatoria_alias da ON da.VARIANTE = m.DEDICATORIA AND da.LOCALIDAD = COALESCE(m.LOCALIDAD, '')
             LEFT JOIN dedicatoria d ON d.ID_DEDIC = da.ID_DEDIC
             WHERE m.DEDICATORIA IS NOT NULL AND m.DEDICATORIA <> ''
               AND m.LOCALIDAD = ? COLLATE NOCASE
               AND (? = '' OR IFNULL(m.PROVINCIA, '') IN ('', ?))
               AND COALESCE(d.PERSONAL, 0) = 0
             GROUP BY m.DEDICATORIA
             ORDER BY m.DEDICATORIA COLLATE NOCASE ASC",
            [$localidad, $provincia, $provincia]
        );
    }

    // ── Autor ────────────────────────────────────────────────────────────────

    public static function fetchAutor(string $id): ?array
    {
        $autor = Db::one('SELECT * FROM autor WHERE ID_AUTOR = ?', [$id]);
        if ($autor === null) {
            return null;
        }
        $marchas = Db::all(
            "SELECT m.ID_MARCHA, m.TITULO, m.FECHA, m.DEDICATORIA, m.LOCALIDAD, m.PROVINCIA,
                    m.BANDA_ESTRENO, b.NOMBRE_BREVE AS BANDA_BREVE, b.LOCALIDAD AS BANDA_LOC,
                    (SELECT COUNT(*) FROM disco_marcha dm WHERE dm.IDMARCHA = m.ID_MARCHA) AS N_GRAB,
                    " . self::SQL_TIENE_RRSS . "
             FROM marcha m
             INNER JOIN marcha_autor ma ON ma.ID_MARCHA = m.ID_MARCHA
             LEFT OUTER JOIN banda b ON b.ID_BANDA = m.BANDA_ESTRENO
             WHERE ma.ID_AUTOR = ? ORDER BY m.FECHA ASC",
            [$id]
        );
        foreach ($marchas as &$r) {
            self::normalizeFecha($r);
        }
        unset($r);
        $autor['marchasLength'] = count($marchas);
        $autor['marchas'] = $marchas;

        // Ficha de catálogo: grabaciones totales, periodo de actividad,
        // banda con más estrenos de su obra y posición del registro.
        $autor['N_GRAB_TOTAL'] = array_sum(array_map(static fn(array $x): int => (int) $x['N_GRAB'], $marchas));
        $years = array_values(array_filter(array_map(static fn(array $x): int => (int) $x['FECHA'], $marchas), static fn(int $y): bool => $y > 1000));
        $autor['ACT_DESDE'] = $years !== [] ? min($years) : 0;
        $autor['ACT_HASTA'] = $years !== [] ? max($years) : 0;
        $autor['BANDA_PPAL'] = Db::one(
            "SELECT b.ID_BANDA, b.NOMBRE_BREVE, b.LOCALIDAD, COUNT(*) AS N
             FROM marcha m
             INNER JOIN banda b ON b.ID_BANDA = m.BANDA_ESTRENO
             INNER JOIN marcha_autor ma ON ma.ID_MARCHA = m.ID_MARCHA
             WHERE ma.ID_AUTOR = ? GROUP BY b.ID_BANDA ORDER BY N DESC LIMIT 1",
            [$id]
        );
        // Destino de su obra: marchas por municipio al que están dedicadas.
        $destino = [];
        foreach ($marchas as $m) {
            $loc = trim((string) ($m['LOCALIDAD'] ?? ''));
            if ($loc === '') continue;
            $prov = trim((string) ($m['PROVINCIA'] ?? ''));
            $destino[$loc . '|' . $prov] ??= ['LOCALIDAD' => $loc, 'PROVINCIA' => $prov, 'N' => 0];
            $destino[$loc . '|' . $prov]['N']++;
        }
        usort($destino, static fn(array $x, array $y): int => $y['N'] <=> $x['N'] ?: strcmp(Db::noAcc($x['LOCALIDAD']), Db::noAcc($y['LOCALIDAD'])));
        $autor['DESTINO'] = $destino;
        $autor['REG_TOTAL'] = (int) (Db::one('SELECT COUNT(*) AS n FROM autor')['n'] ?? 0);
        $autor['REG_POS'] = (int) (Db::one('SELECT COUNT(*) AS n FROM autor WHERE ID_AUTOR <= ?', [$id])['n'] ?? 0);
        return $autor;
    }

    /**
     * Autores cuyo NOMBRE, APELLIDOS o NOMBRE_ART contienen (por subcadena,
     * insensible a mayúsculas/acentos) cada palabra de $q — igual criterio
     * que searchDedicatorias/searchBandas, en vez de FTS5 (que solo hace
     * match de palabra completa y por eso el predictivo de autor iba peor
     * que el de dedicatoria). Pensado para autocompletar desde 3 caracteres.
     *
     * @return list<array{ID_AUTOR:int,NOMBRE_COMPLETO:string}>
     */
    public static function autorCandidatosPorTexto(string $q, int $limit = 15, bool $cualquiera = false): array
    {
        $tokens = preg_split('/\s+/u', trim(Db::noAcc($q)), -1, PREG_SPLIT_NO_EMPTY);
        if ($tokens === []) return [];

        if ($cualquiera) {
            $tokens = array_values(array_filter($tokens, static fn(string $t): bool => mb_strlen($t) >= 4));
            if ($tokens === []) return [];
        }
        $conditions = [];
        $values = [];
        foreach ($tokens as $t) {
            $conditions[] = '(NOACC(NOMBRE) LIKE ? OR NOACC(APELLIDOS) LIKE ? OR NOACC(NOMBRE_ART) LIKE ?)';
            $needle = '%' . $t . '%';
            array_push($values, $needle, $needle, $needle);
        }
        $where = implode($cualquiera ? ' OR ' : ' AND ', $conditions);

        return Db::all(
            "SELECT ID_AUTOR, (NOMBRE || ' ' || APELLIDOS) AS NOMBRE_COMPLETO
             FROM autor WHERE $where
             ORDER BY ORDEN(COALESCE(APELLIDOS, '') || ' ' || COALESCE(NOMBRE, '')) ASC LIMIT ?",
            [...$values, $limit]
        );
    }

    /**
     * Mejor autor existente para un nombre de texto libre (p.ej. extraído de
     * un título de YouTube), comparado por similitud de texto. Devuelve null
     * si no hay ningún candidato con solapamiento léxico.
     *
     * @return array{ID_AUTOR:int,NOMBRE_COMPLETO:string,score:float}|null
     */
    public static function mejorAutorPorNombre(string $nombre): ?array
    {
        $rows = self::autorCandidatosPorTexto($nombre, 50);
        if ($rows === []) {
            // Sin solapamiento de TODAS las palabras (typo, segundo apellido de más…):
            // se recuperan los que comparten alguna palabra significativa.
            $rows = self::autorCandidatosPorTexto($nombre, 50, true);
        }

        $mejor = null;
        foreach ($rows as $r) {
            $score = self::similitudNombre($nombre, (string) $r['NOMBRE_COMPLETO']);
            if ($mejor === null || $score > $mejor['score']) {
                $mejor = ['ID_AUTOR' => (int) $r['ID_AUTOR'], 'NOMBRE_COMPLETO' => (string) $r['NOMBRE_COMPLETO'], 'score' => $score];
            }
        }
        return $mejor;
    }

    /** Similitud de nombres de persona insensible al orden ("Pérez, Juan" == "Juan Pérez"). */
    private static function similitudNombre(string $a, string $b): float
    {
        $orden = static function (string $s): string {
            $t = preg_split('/[\s,]+/u', trim(Db::noAcc($s)), -1, PREG_SPLIT_NO_EMPTY) ?: [];
            sort($t);
            return implode(' ', $t);
        };
        return max(Similarity::ratio($a, $b), Similarity::ratio($orden($a), $orden($b)));
    }

    /**
     * Resuelve el texto libre de autores de un candidato (P_AUTORES) contra la
     * tabla autor. Separa por "/", ";", " - ", " y " y por comas, entendiendo
     * que "Apellidos, Nombre" es UNA persona: junta dos trozos contiguos si
     * el nombre resultante coincide con un autor existente.
     *
     * @return array{0:list<array{ID_AUTOR:int,NOMBRE_COMPLETO:string,score:float}>,1:list<string>}
     *         [autores con coincidencia ≥ $umbral, textos sin resolver]
     */
    public static function resolverAutoresTexto(string $raw, float $umbral = 0.9): array
    {
        $auto = [];
        $sugeridos = [];
        $vistos = [];
        $anadir = static function (array $m) use (&$auto, &$vistos): void {
            if (!isset($vistos[$m['ID_AUTOR']])) { $vistos[$m['ID_AUTOR']] = true; $auto[] = $m; }
        };

        $grupos = preg_split('~\s*(?:/|;|\s[-–—]\s|\sy\s|\se\s)\s*~u', $raw) ?: [];
        foreach ($grupos as $grupo) {
            $trozos = array_values(array_filter(array_map('trim', explode(',', $grupo)), static fn(string $t): bool => $t !== ''));
            $n = count($trozos);
            for ($i = 0; $i < $n; $i++) {
                if ($i + 1 < $n) {
                    $m = self::mejorAutorPorNombre($trozos[$i + 1] . ' ' . $trozos[$i]);
                    if ($m !== null && $m['score'] >= $umbral) { $anadir($m); $i++; continue; }
                }
                $m = self::mejorAutorPorNombre($trozos[$i]);
                if ($m !== null && $m['score'] >= $umbral) { $anadir($m); continue; }
                $sugeridos[] = $trozos[$i];
            }
        }
        return [$auto, array_values(array_unique($sugeridos))];
    }

    /**
     * Año de nacimiento en formato libre (adv-form /autor): 4 dígitos tal
     * cual, o los 2 últimos interpretados como 19XX — el catálogo no tiene
     * compositores nacidos en el s. XXI, así que no hace falta desambiguar
     * más. Entrada que no encaja en ninguno de los dos formatos se ignora.
     */
    private static function normalizeAnio(string $raw): ?int
    {
        $raw = trim($raw);
        if (preg_match('/^\d{4}$/', $raw) === 1) return (int) $raw;
        if (preg_match('/^\d{2}$/', $raw) === 1) return (int) ('19' . $raw);
        return null;
    }

    /** Provincia con más marchas dedicadas entre las de un autor (bare, para el WHERE). */
    private const AUTOR_TOP_PROVINCIA_SQL = "(SELECT m2.PROVINCIA FROM marcha_autor ma2
         JOIN marcha m2 ON m2.ID_MARCHA = ma2.ID_MARCHA
         WHERE ma2.ID_AUTOR = a.ID_AUTOR AND m2.PROVINCIA IS NOT NULL AND m2.PROVINCIA != ''
         GROUP BY m2.PROVINCIA ORDER BY COUNT(*) DESC, m2.PROVINCIA ASC LIMIT 1)";

    /**
     * WHERE + values de la búsqueda de compositores. $exclude omite un
     * criterio (para facetas futuras, misma convención que bandaWhere/marchaWhere).
     * @return array{0:string,1:list<mixed>}
     */
    private static function autorWhere(array $params, ?string $exclude = null): array
    {
        $conditions = [];
        $values = [];
        $on = static fn(string $k): bool => $k !== $exclude && !empty($params[$k]);

        $nombre = $exclude !== 'nombre' ? (string) ($params['nombre'] ?? '') : '';
        $fts = $nombre !== '' ? self::buildFtsQuery($nombre) : null;
        if ($fts !== null) {
            $conditions[] = 'a.ID_AUTOR IN (SELECT rowid FROM autor_fts WHERE autor_fts MATCH ?)';
            $values[] = $fts;
        }

        $nacDesde = $exclude !== 'nacDesde' ? self::normalizeAnio((string) ($params['nacDesde'] ?? '')) : null;
        if ($nacDesde !== null) { $conditions[] = 'a.F_NAC >= ?'; $values[] = $nacDesde; }

        $nacHasta = $exclude !== 'nacHasta' ? self::normalizeAnio((string) ($params['nacHasta'] ?? '')) : null;
        if ($nacHasta !== null) { $conditions[] = 'a.F_NAC <= ?'; $values[] = $nacHasta; }

        if ($on('fallecido')) { $conditions[] = 'a.F_DEF IS NOT NULL'; }

        if ($on('minMarchas') && ctype_digit((string) $params['minMarchas'])) {
            $conditions[] = '(SELECT COUNT(*) FROM marcha_autor ma3 WHERE ma3.ID_AUTOR = a.ID_AUTOR) > ?';
            $values[] = (int) $params['minMarchas'];
        }

        if ($on('provincia')) {
            $conditions[] = self::AUTOR_TOP_PROVINCIA_SQL . ' = ?';
            $values[] = $params['provincia'];
        }

        $where = $conditions !== [] ? implode(' AND ', $conditions) : '1=1';
        return [$where, $values];
    }

    public static function searchAutores(string $query, int $page = 1, int $limit = 20): array
    {
        parse_str($query, $params);
        [$where, $values] = self::autorWhere($params);

        $countRow = Db::one("SELECT COUNT(*) AS n FROM autor a WHERE $where", $values);
        $totalRows = (int) ($countRow['n'] ?? 0);
        $offset = ($page - 1) * $limit;

        $rows = Db::all(
            "SELECT a.*, (a.NOMBRE || ' ' || a.APELLIDOS) AS NOMBRE_COMPLETO,
                    (SELECT COUNT(ma.ID_MARCHA) FROM marcha_autor ma WHERE ma.ID_AUTOR = a.ID_AUTOR) AS MARCHAS,
                    (SELECT m2.PROVINCIA || '|' || COUNT(*) FROM marcha_autor ma2
                     JOIN marcha m2 ON m2.ID_MARCHA = ma2.ID_MARCHA
                     WHERE ma2.ID_AUTOR = a.ID_AUTOR AND m2.PROVINCIA IS NOT NULL AND m2.PROVINCIA != ''
                     GROUP BY m2.PROVINCIA ORDER BY COUNT(*) DESC, m2.PROVINCIA ASC LIMIT 1) AS TOP_PROVINCIA_N
             FROM autor a WHERE $where ORDER BY ORDEN(COALESCE(a.APELLIDOS, '') || ' ' || COALESCE(a.NOMBRE, '')) ASC LIMIT ? OFFSET ?",
            [...$values, $limit, $offset]
        );
        return ['rowsReturned' => count($rows), 'totalRows' => $totalRows, 'data' => $rows];
    }

    // ── Banda ──────────────────────────────────────────────────────────────

    public static function fetchBanda(string $id): ?array
    {
        $banda = Db::one('SELECT * FROM banda WHERE ID_BANDA = ?', [$id]);
        if ($banda === null) {
            return null;
        }

        $timeline = [[
            'ID_BANDA'    => $banda['ID_BANDA'],
            'FECHA_FUND'  => $banda['FECHA_FUND'],
            'FECHA_EXT'   => $banda['FECHA_EXT'],
            'NOMBRE_BREVE' => $banda['NOMBRE_BREVE'],
        ]];

        $discos = Db::all(
            "SELECT DISTINCT d.ID_DISCO, d.NOMBRE_CD, d.FECHA_CD,
                    (SELECT COUNT(m.ID_DM) FROM disco_marcha m WHERE m.ID_DISCO = d.ID_DISCO) AS PISTAS,
                    (SELECT MAX(m.N_DISCO) FROM disco_marcha m WHERE m.ID_DISCO = d.ID_DISCO) AS DISCOS
             FROM disco d WHERE d.BANDADISCO = ? ORDER BY d.FECHA_CD ASC",
            [$id]
        );

        $marchas = Db::all(
            "SELECT m.TITULO, m.ID_MARCHA, m.DEDICATORIA, m.LOCALIDAD, m.FECHA,
                    (SELECT COUNT(*) FROM disco_marcha dm WHERE dm.IDMARCHA = m.ID_MARCHA) AS N_GRAB,
                    " . self::SQL_TIENE_RRSS . "
             FROM marcha m
             WHERE m.BANDA_ESTRENO = ?
               AND EXISTS (SELECT 1 FROM marcha_autor am WHERE am.ID_MARCHA = m.ID_MARCHA)
             ORDER BY m.FECHA DESC, ORDEN(m.TITULO) ASC",
            [$id]
        );
        self::attachAutores($marchas); // fetchBanda solo aplica formatAutor, NO normalizeFecha

        usort($timeline, static fn(array $a, array $b): int => (int) $a['FECHA_FUND'] <=> (int) $b['FECHA_FUND']);

        $banda['timeline'] = $timeline;
        $banda['linaje'] = self::bandaLinaje($id);
        $banda['etapas'] = self::bandaEtapas((int) $id);
        $banda['discosLength'] = count($discos);
        $banda['discos'] = $discos;
        $banda['marchasLength'] = count($marchas);
        $banda['marchas'] = $marchas;

        // Estrenos por formación (línea de sucesión) y posición del registro.
        $ids = [(int) $banda['ID_BANDA']];
        if ($banda['linaje'] !== null) {
            foreach (array_merge($banda['linaje']['up'], $banda['linaje']['down']) as $lvl) {
                foreach ($lvl as $n) $ids[] = (int) $n['ID'];
            }
            foreach (array_merge($banda['linaje']['juveniles'], $banda['linaje']['madres']) as $n) {
                $ids[] = (int) $n['ID_BANDA'];
            }
        }
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $map = [];
        foreach (Db::all("SELECT BANDA_ESTRENO AS B, COUNT(*) AS N FROM marcha WHERE BANDA_ESTRENO IN ($ph) GROUP BY BANDA_ESTRENO", $ids) as $r) {
            $map[(int) $r['B']] = (int) $r['N'];
        }
        $banda['ESTRENOS_MAP'] = $map;
        // Etapas de las otras formaciones del linaje: una predecesora refundada
        // no debe salir como "1992–hoy" (su resumen) sino con sus tramos.
        $etapasMap = [];
        foreach (array_unique($ids) as $otra) {
            if ($otra === (int) $banda['ID_BANDA']) continue;
            $et = self::bandaEtapas($otra);
            if (count($et) > 1) $etapasMap[$otra] = $et;
        }
        $banda['ETAPAS_MAP'] = $etapasMap;
        $banda['REG_TOTAL'] = (int) (Db::one('SELECT COUNT(*) AS n FROM banda')['n'] ?? 0);
        $banda['REG_POS'] = (int) (Db::one('SELECT COUNT(*) AS n FROM banda WHERE ID_BANDA <= ?', [$id])['n'] ?? 0);
        return $banda;
    }

    /**
     * WHERE + values de la búsqueda de bandas. $exclude omite un criterio
     * (para calcular facetas sin su propio filtro).
     * @return array{0:string,1:list<mixed>}
     */
    private static function bandaWhere(array $params, ?string $exclude = null): array
    {
        $conditions = [];
        $values = [];
        $on = static fn(string $k): bool => $k !== $exclude && !empty($params[$k]);
        // Cada palabra, en el nombre breve (el que se ve), el completo o la localidad.
        foreach (self::palabrasBusqueda((string) ($params['titulo'] ?? '')) as $palabra) {
            $conditions[] = '(NOACC(b.NOMBRE_BREVE) LIKE ? OR NOACC(b.NOMBRE_COMPLETO) LIKE ? OR NOACC(b.LOCALIDAD) LIKE ?)';
            array_push($values, "%$palabra%", "%$palabra%", "%$palabra%");
        }
        if ($on('localidad')) { $conditions[] = 'NOACC(b.LOCALIDAD) LIKE ?'; $values[] = '%' . Db::noAcc($params['localidad']) . '%'; }
        if ($on('provincia')) { $conditions[] = 'NOACC(b.PROVINCIA) LIKE ?'; $values[] = '%' . Db::noAcc($params['provincia']) . '%'; }
        $where = $conditions !== [] ? implode(' AND ', $conditions) : '1=1';
        return [$where, $values];
    }

    /** Columnas ordenables del explorador de bandas: clave pública → SQL. */
    private const BANDA_ORDEN = ['nombre' => 'ORDEN(b.NOMBRE_BREVE)', 'localidad' => 'ORDEN(b.LOCALIDAD)', 'fundacion' => 'b.FECHA_FUND'];

    public static function searchBandas(string $query, int $page = 1, int $limit = 20): array
    {
        parse_str($query, $params);
        [$where, $values] = self::bandaWhere($params);

        // Sin 'orden' explícito se preserva el orden histórico (paridad con Next).
        if (isset(self::BANDA_ORDEN[(string) ($params['orden'] ?? '')])) {
            $col = self::BANDA_ORDEN[$params['orden']];
            $dir = ((string) ($params['dir'] ?? '')) === 'desc' ? 'DESC' : 'ASC';
            $orderBy = "$col $dir, ORDEN(b.NOMBRE_BREVE) ASC";
        } else {
            $orderBy = 'ORDEN(b.NOMBRE_BREVE) ASC';
        }

        $countRow = Db::one("SELECT COUNT(*) AS n FROM banda b WHERE $where", $values);
        $totalRows = (int) ($countRow['n'] ?? 0);
        $offset = ($page - 1) * $limit;

        $rows = Db::all(
            "SELECT b.ID_BANDA, b.NOMBRE_BREVE, b.NOMBRE_COMPLETO, b.PROVINCIA,
                    b.LOCALIDAD, b.FECHA_FUND, b.FECHA_EXT,
                    (b.NOMBRE_BREVE || ' (' || b.LOCALIDAD || ')') AS BANDA
             FROM banda b WHERE $where
             GROUP BY b.ID_BANDA ORDER BY $orderBy LIMIT ? OFFSET ?",
            [...$values, $limit, $offset]
        );
        return ['rowsReturned' => count($rows), 'totalRows' => $totalRows, 'data' => $rows];
    }

    /**
     * Facetas del explorador de bandas: provincia, contada sin su propio filtro.
     * @return array{provincia:list<array>}
     */
    public static function bandaFacets(string $query): array
    {
        parse_str($query, $params);
        [$w, $v] = self::bandaWhere($params, 'provincia');
        $prov = Db::all("SELECT b.PROVINCIA AS K, COUNT(*) AS N FROM banda b
                         WHERE $w AND b.PROVINCIA IS NOT NULL AND b.PROVINCIA != ''
                         GROUP BY b.PROVINCIA ORDER BY N DESC, b.PROVINCIA ASC LIMIT 12", $v);
        return ['provincia' => $prov];
    }

    /** Fila cruda de banda (para el panel de relaciones). */
    public static function fetchBandaRaw(string $id): ?array
    {
        return Db::one('SELECT * FROM banda WHERE ID_BANDA = ?', [$id]);
    }

    /**
     * Bandas cuyo NOMBRE_BREVE, NOMBRE_COMPLETO o LOCALIDAD contienen (subcadena,
     * insensible a mayúsculas/acentos) cada palabra de $q. Para el autocompletar
     * del selector "otra banda" en las relaciones de linaje.
     *
     * @return list<array{ID_BANDA:int,NOMBRE_BREVE:string,LOCALIDAD:?string,LABEL:string}>
     */
    public static function bandaCandidatosPorTexto(string $q, int $limit = 15): array
    {
        $tokens = preg_split('/\s+/u', trim(Db::noAcc($q)), -1, PREG_SPLIT_NO_EMPTY);
        if ($tokens === []) return [];

        $conditions = [];
        $values = [];
        foreach ($tokens as $t) {
            $conditions[] = '(NOACC(NOMBRE_BREVE) LIKE ? OR NOACC(NOMBRE_COMPLETO) LIKE ? OR NOACC(LOCALIDAD) LIKE ?)';
            $needle = '%' . $t . '%';
            array_push($values, $needle, $needle, $needle);
        }
        $where = implode(' AND ', $conditions);

        return Db::all(
            "SELECT ID_BANDA, NOMBRE_BREVE, LOCALIDAD,
                    (NOMBRE_BREVE || CASE WHEN LOCALIDAD IS NOT NULL AND LOCALIDAD <> ''
                                          THEN ' (' || LOCALIDAD || ')' ELSE '' END) AS LABEL
             FROM banda WHERE $where
             ORDER BY ORDEN(NOMBRE_BREVE) ASC LIMIT ?",
            [...$values, $limit]
        );
    }

    /**
     * Relaciones de linaje en las que participa una banda (como origen o destino),
     * con el nombre de las dos puntas resuelto. Ordenadas por tipo y fecha.
     *
     * @return list<array<string,mixed>>
     */
    public static function bandaRelaciones(string $id): array
    {
        return Db::all(
            "SELECT r.ID_RELACION, r.TIPO, r.FECHA_INICIO, r.FECHA_FIN, r.NOTA,
                    r.ID_ORIGEN, r.ID_DESTINO,
                    bo.NOMBRE_BREVE AS ORIGEN_NOMBRE, bo.LOCALIDAD AS ORIGEN_LOC,
                    bd.NOMBRE_BREVE AS DESTINO_NOMBRE, bd.LOCALIDAD AS DESTINO_LOC
             FROM banda_relacion r
             LEFT JOIN banda bo ON bo.ID_BANDA = r.ID_ORIGEN
             LEFT JOIN banda bd ON bd.ID_BANDA = r.ID_DESTINO
             WHERE r.ID_ORIGEN = ? OR r.ID_DESTINO = ?
             ORDER BY r.TIPO ASC, r.FECHA_INICIO ASC",
            [$id, $id]
        );
    }

    /**
     * Etapas de actividad de una banda (021_banda_etapa.sql), de la más antigua
     * a la más reciente. Vacío si la banda tiene una sola etapa (la de
     * FECHA_FUND/FECHA_EXT) o si el host aún no tiene la tabla: el código puede
     * llegar a PRO antes que la BD con la migración, y la ficha no debe dar 500.
     *
     * @return list<array{ID_ETAPA:int,ANIO_INICIO:int,ANIO_FIN:int|null,NOTA:string|null}>
     */
    public static function bandaEtapas(int $id): array
    {
        try {
            $rows = Db::all(
                'SELECT ID_ETAPA, ANIO_INICIO, ANIO_FIN, NOTA FROM banda_etapa WHERE ID_BANDA = ? ORDER BY ANIO_INICIO ASC',
                [$id]
            );
        } catch (\PDOException $e) {
            error_log('[banda_etapa] ' . $e->getMessage());
            return [];
        }
        return array_map(static fn(array $r): array => [
            'ID_ETAPA' => (int) $r['ID_ETAPA'],
            'ANIO_INICIO' => (int) $r['ANIO_INICIO'],
            'ANIO_FIN' => $r['ANIO_FIN'] !== null ? (int) $r['ANIO_FIN'] : null,
            'NOTA' => $r['NOTA'],
        ], $rows);
    }

    /**
     * Linaje de una banda para la ficha pública. Recorre `banda_relacion` por
     * niveles (BFS) hacia atrás (predecesoras) y hacia delante (sucesoras), más
     * las juveniles (lateral) y la madre si la banda es juvenil. Cada nodo lleva
     * el TIPO de la arista que lo conecta hacia el lado del foco (para el chip).
     * De-duplica por banda y corta a 5 niveles y en ciclos.
     *
     * @return array{focus:array,up:list<list<array>>,down:list<list<array>>,juveniles:list<array>,madres:list<array>}|null
     */
    public static function bandaLinaje(string $id): ?array
    {
        $focus = Db::one(
            'SELECT ID_BANDA, NOMBRE_BREVE, LOCALIDAD, FECHA_FUND, FECHA_EXT FROM banda WHERE ID_BANDA = ?',
            [$id]
        );
        if ($focus === null) return null;
        $fid = (int) $focus['ID_BANDA'];

        $bfs = static function (string $dir) use ($fid): array {
            // 'up' = predecesoras (aristas cuyo DESTINO es el nodo → tomamos ORIGEN).
            $anchor = $dir === 'up' ? 'ID_DESTINO' : 'ID_ORIGEN';
            $take   = $dir === 'up' ? 'ID_ORIGEN' : 'ID_DESTINO';
            $levels = [];
            $frontier = [$fid];
            $visited = [$fid => true];
            $depth = 0;
            while ($frontier !== [] && $depth < 5) {
                $ph = implode(',', array_fill(0, count($frontier), '?'));
                $rows = Db::all(
                    "SELECT r.TIPO, r.$take AS BID, b.NOMBRE_BREVE, b.LOCALIDAD, b.FECHA_FUND, b.FECHA_EXT
                     FROM banda_relacion r JOIN banda b ON b.ID_BANDA = r.$take
                     WHERE r.$anchor IN ($ph) AND r.TIPO IN ('renombrado','fusion','division')
                     ORDER BY b.FECHA_FUND ASC, b.NOMBRE_BREVE ASC",
                    $frontier
                );
                $nodes = [];
                $next = [];
                foreach ($rows as $r) {
                    $bid = (int) $r['BID'];
                    if (isset($visited[$bid])) continue;
                    $visited[$bid] = true;
                    $nodes[] = [
                        'ID' => $bid, 'NOMBRE' => $r['NOMBRE_BREVE'], 'LOC' => $r['LOCALIDAD'],
                        'FUND' => $r['FECHA_FUND'], 'EXT' => $r['FECHA_EXT'], 'TIPO' => $r['TIPO'],
                    ];
                    $next[] = $bid;
                }
                if ($nodes === []) break;
                $levels[] = $nodes;
                $frontier = $next;
                $depth++;
            }
            return $levels;
        };

        $up = $bfs('up');
        $down = $bfs('down');
        $juveniles = Db::all(
            "SELECT r.FECHA_INICIO, r.FECHA_FIN, b.ID_BANDA, b.NOMBRE_BREVE, b.LOCALIDAD
             FROM banda_relacion r JOIN banda b ON b.ID_BANDA = r.ID_DESTINO
             WHERE r.ID_ORIGEN = ? AND r.TIPO = 'juvenil' ORDER BY r.FECHA_INICIO ASC",
            [$fid]
        );
        $madres = Db::all(
            "SELECT r.FECHA_INICIO, r.FECHA_FIN, b.ID_BANDA, b.NOMBRE_BREVE, b.LOCALIDAD
             FROM banda_relacion r JOIN banda b ON b.ID_BANDA = r.ID_ORIGEN
             WHERE r.ID_DESTINO = ? AND r.TIPO = 'juvenil' ORDER BY r.FECHA_INICIO ASC",
            [$fid]
        );

        if ($up === [] && $down === [] && $juveniles === [] && $madres === []) return null;
        return ['focus' => $focus, 'up' => $up, 'down' => $down, 'juveniles' => $juveniles, 'madres' => $madres];
    }

    // ── Disco ──────────────────────────────────────────────────────────────

    public static function fetchDisco(string $id): ?array
    {
        $disco = Db::one(
            "SELECT d.ID_DISCO, d.NOMBRE_CD, d.FECHA_CD, d.d_DETALLES, b.ID_BANDA,
                    b.NOMBRE_BREVE AS BANDA_BREVE, b.NOMBRE_COMPLETO AS BANDA_COMPLETO, b.LOCALIDAD AS BANDA_LOC,
                    (SELECT MAX(m.N_DISCO) FROM disco_marcha m WHERE m.ID_DISCO = d.ID_DISCO) AS DISCOS,
                    (b.NOMBRE_BREVE || ' (' || b.LOCALIDAD || ')') AS BANDA
             FROM disco d LEFT JOIN banda b ON b.ID_BANDA = d.BANDADISCO
             WHERE d.ID_DISCO = ?",
            [$id]
        );
        if ($disco === null) {
            return null;
        }
        $disco['REG_TOTAL'] = (int) (Db::one('SELECT COUNT(*) AS n FROM disco')['n'] ?? 0);
        $disco['REG_POS'] = (int) (Db::one('SELECT COUNT(*) AS n FROM disco WHERE ID_DISCO <= ?', [$id])['n'] ?? 0);
        $marchas = Db::all(
            "SELECT dm.N_DISCO, dm.NUMEROMARCHA, m.ID_MARCHA, m.TITULO, m.FECHA,
                    CASE WHEN dm.DM_ENLAZADA IS NULL THEN 0 ELSE 1 END AS ENLAZADA
             FROM disco d
             INNER JOIN disco_marcha dm ON dm.ID_DISCO = d.ID_DISCO
             INNER JOIN marcha m ON m.ID_MARCHA = dm.IDMARCHA
             WHERE d.ID_DISCO = ?
               AND EXISTS (SELECT 1 FROM marcha_autor am WHERE am.ID_MARCHA = m.ID_MARCHA)
             ORDER BY dm.N_DISCO ASC, dm.NUMEROMARCHA ASC, dm.DM_ENLAZADA ASC",
            [$id]
        );
        foreach ($marchas as &$r) {
            self::normalizeFecha($r);
        }
        unset($r);
        self::attachAutores($marchas);

        $disco['marchasLength'] = count($marchas);
        $disco['marchas'] = $marchas;
        return $disco;
    }

    /**
     * WHERE + values de la búsqueda de discos. $exclude omite un criterio
     * (para calcular facetas sin su propio filtro).
     * @return array{0:string,1:list<mixed>}
     */
    private static function discoWhere(array $params, ?string $exclude = null): array
    {
        $conditions = [];
        $values = [];
        foreach (self::palabrasBusqueda((string) ($params['nombre'] ?? '')) as $palabra) {
            $conditions[] = 'NOACC(d.NOMBRE_CD) LIKE ?';
            $values[] = "%$palabra%";
        }
        if ($exclude !== 'decada' && !empty($params['decada'])) {
            $d0 = (int) $params['decada'];
            $conditions[] = 'd.FECHA_CD BETWEEN ? AND ?';
            $values[] = $d0; $values[] = $d0 + 9;
        }
        $where = $conditions !== [] ? implode(' AND ', $conditions) : '1=1';
        return [$where, $values];
    }

    /** Columnas ordenables del explorador de discos: clave pública → SQL. */
    private const DISCO_ORDEN = ['nombre' => 'ORDEN(d.NOMBRE_CD)', 'banda' => 'ORDEN(b.NOMBRE_BREVE)', 'anio' => 'd.FECHA_CD'];

    public static function searchDiscos(string $query, int $page = 1, int $limit = 20): array
    {
        parse_str($query, $params);
        [$where, $values] = self::discoWhere($params);

        // Sin 'orden' explícito se preserva el orden histórico (paridad con Next).
        if (isset(self::DISCO_ORDEN[(string) ($params['orden'] ?? '')])) {
            $col = self::DISCO_ORDEN[$params['orden']];
            $dir = ((string) ($params['dir'] ?? '')) === 'desc' ? 'DESC' : 'ASC';
            $orderBy = "$col $dir, ORDEN(d.NOMBRE_CD) ASC";
        } else {
            $orderBy = 'd.FECHA_CD ASC';
        }

        $countRow = Db::one("SELECT COUNT(*) AS n FROM disco d WHERE $where", $values);
        $totalRows = (int) ($countRow['n'] ?? 0);
        $offset = ($page - 1) * $limit;

        $rows = Db::all(
            "SELECT d.ID_DISCO, d.NOMBRE_CD, d.FECHA_CD, b.ID_BANDA,
                    (b.NOMBRE_BREVE || ' (' || b.LOCALIDAD || ')') AS BANDA,
                    EXISTS (SELECT 1 FROM enlace_streaming es
                            WHERE es.TIPO_ENT = 'disco' AND es.ID_ENT = d.ID_DISCO) AS TIENE_STREAMING
             FROM disco d LEFT JOIN banda b ON b.ID_BANDA = d.BANDADISCO
             WHERE $where ORDER BY $orderBy LIMIT ? OFFSET ?",
            [...$values, $limit, $offset]
        );
        return ['rowsReturned' => count($rows), 'totalRows' => $totalRows, 'data' => $rows];
    }

    /**
     * Facetas del explorador de discos: década (de FECHA_CD), sin su propio filtro.
     * @return array{decada:list<array>}
     */
    public static function discoFacets(string $query): array
    {
        parse_str($query, $params);
        [$w, $v] = self::discoWhere($params, 'decada');
        $dec = Db::all("SELECT (d.FECHA_CD / 10) * 10 AS K, COUNT(*) AS N FROM disco d
                        WHERE $w AND d.FECHA_CD > 1900
                        GROUP BY K ORDER BY K DESC LIMIT 10", $v);
        return ['decada' => $dec];
    }

    // ── Búsqueda global unificada (M3) ───────────────────────────────────────

    /**
     * Consulta FTS5 de PREFIJO: cada token pasa a "token"* para que "amarg"
     * encuentre "amargura". Espacio entre términos = AND implícito en FTS5.
     * Solo letras/números (se descartan signos) → sintaxis FTS siempre válida.
     */
    private static function buildFtsPrefixQuery(string $raw): ?string
    {
        $cleaned = trim((string) preg_replace('/[^\p{L}\p{N}\s]/u', ' ', $raw));
        if ($cleaned === '') {
            return null;
        }
        $tokens = preg_split('/\s+/', $cleaned) ?: [];
        return implode(' ', array_map(static fn(string $t): string => '"' . $t . '"*', $tokens));
    }

    /**
     * Búsqueda unificada sobre las cuatro entidades y las dedicatorias para una sola caja: la usan
     * la página /buscar y el autocompletado público (/api/buscar). Devuelve como
     * mucho $limit resultados por tipo, cada uno con lo justo para pintar una
     * fila (id, etiqueta, subtítulo) y su URL canónica.
     *
     * Matching por tipo — decisión deliberada, no uniforme:
     *   · marchas y compositores: FTS5 de PREFIJO (marcha_fts / autor_fts ya
     *     existen; son las tablas grandes → índice invertido, no full-scan).
     *   · bandas y discos: LIKE por subcadena con NOACC (no tienen tabla FTS y
     *     son diminutas — 270 y 430 filas; el escaneo es instantáneo y permite
     *     coincidencia a mitad de palabra, como el resto de predictivos del
     *     panel, ver autorCandidatosPorTexto).
     * El issue del consejo sugería "prefijos FTS5"; se honra donde hay FTS y se
     * cae a LIKE donde no lo hay, sin bloquear la función por ello.
     *
     * Si ninguna marcha tiene todas las palabras en el título ni hay compositor
     * con ellas, se buscan repartidas entre título y autor («la saeta serrat»);
     * entonces 'mixta' es true.
     *
     * Las dedicatorias (hermandades y advocaciones) siguen el criterio de su
     * índice, dedicatoriaIndex(), con más marchas primero.
     *
     * @return array{marchas:list<array>,autores:list<array>,bandas:list<array>,dedicatorias:list<array>,discos:list<array>,total:int,mixta:bool}
     */
    public static function buscarGlobal(string $q, int $limit = 8): array
    {
        $out = ['marchas' => [], 'autores' => [], 'bandas' => [], 'dedicatorias' => [], 'discos' => [], 'total' => 0, 'mixta' => false];
        if (mb_strlen(trim($q)) < 2) {
            return $out;
        }

        // ── Marchas y compositores: FTS5 de prefijo ──────────────────────────
        $fts = self::buildFtsPrefixQuery($q);
        if ($fts !== null) {
            $marchas = Db::all(
                "SELECT m.ID_MARCHA, m.TITULO, m.FECHA, m.PROVINCIA
                 FROM marcha m
                 WHERE m.ID_MARCHA IN (SELECT rowid FROM marcha_fts WHERE marcha_fts MATCH ?)
                   AND EXISTS (SELECT 1 FROM marcha_autor ma WHERE ma.ID_MARCHA = m.ID_MARCHA)
                 ORDER BY ORDEN(m.TITULO) ASC LIMIT ?",
                [$fts, $limit]
            );
            $out['autores'] = Db::all(
                "SELECT a.ID_AUTOR, (a.NOMBRE || ' ' || a.APELLIDOS) AS NOMBRE_COMPLETO,
                        (SELECT COUNT(*) FROM marcha_autor ma WHERE ma.ID_AUTOR = a.ID_AUTOR) AS N_MARCHAS
                 FROM autor a
                 WHERE a.ID_AUTOR IN (SELECT rowid FROM autor_fts WHERE autor_fts MATCH ?)
                 ORDER BY ORDEN(COALESCE(a.APELLIDOS, '') || ' ' || COALESCE(a.NOMBRE, '')) ASC LIMIT ?",
                [$fts, $limit]
            );

            $palabras = self::palabrasBusqueda($q);
            if ($marchas === [] && $out['autores'] === [] && count($palabras) > 1) {
                $conds = [];
                $vals = [];
                foreach ($palabras as $p) {
                    $conds[] = '(m.ID_MARCHA IN (SELECT rowid FROM marcha_fts WHERE marcha_fts MATCH ?)
                        OR m.ID_MARCHA IN (SELECT ma.ID_MARCHA FROM marcha_autor ma
                            WHERE ma.ID_AUTOR IN (SELECT rowid FROM autor_fts WHERE autor_fts MATCH ?)))';
                    array_push($vals, '"' . $p . '"*', '"' . $p . '"*');
                }
                $marchas = Db::all(
                    'SELECT m.ID_MARCHA, m.TITULO, m.FECHA, m.PROVINCIA FROM marcha m
                     WHERE EXISTS (SELECT 1 FROM marcha_autor ma WHERE ma.ID_MARCHA = m.ID_MARCHA)
                       AND ' . implode(' AND ', $conds) . ' ORDER BY ORDEN(m.TITULO) ASC LIMIT ?',
                    [...$vals, $limit]
                );
                $out['mixta'] = $marchas !== [];
            }
            foreach ($marchas as &$r) {
                self::normalizeFecha($r);
            }
            unset($r);
            self::attachAutores($marchas);
            $out['marchas'] = $marchas;
        }

        // ── Bandas y discos: LIKE por subcadena (AND de tokens) ──────────────
        $tokens = self::palabrasBusqueda($q);
        if ($tokens !== []) {
            $condsBanda = [];
            $valsBanda = [];
            foreach ($tokens as $t) {
                $condsBanda[] = '(NOACC(b.NOMBRE_BREVE) LIKE ? OR NOACC(b.NOMBRE_COMPLETO) LIKE ? OR NOACC(b.LOCALIDAD) LIKE ?)';
                $needle = '%' . $t . '%';
                array_push($valsBanda, $needle, $needle, $needle);
            }
            $out['bandas'] = Db::all(
                "SELECT b.ID_BANDA, b.NOMBRE_BREVE, b.NOMBRE_COMPLETO, b.LOCALIDAD
                 FROM banda b WHERE " . implode(' AND ', $condsBanda) . "
                 ORDER BY ORDEN(b.NOMBRE_BREVE) ASC LIMIT ?",
                [...$valsBanda, $limit]
            );

            $condsDisco = [];
            $valsDisco = [];
            foreach ($tokens as $t) {
                $condsDisco[] = 'NOACC(d.NOMBRE_CD) LIKE ?';
                $valsDisco[] = '%' . $t . '%';
            }
            $out['discos'] = Db::all(
                "SELECT d.ID_DISCO, d.NOMBRE_CD, d.FECHA_CD, b.NOMBRE_BREVE AS BANDA_BREVE
                 FROM disco d LEFT JOIN banda b ON b.ID_BANDA = d.BANDADISCO
                 WHERE " . implode(' AND ', $condsDisco) . "
                 ORDER BY ORDEN(d.NOMBRE_CD) ASC LIMIT ?",
                [...$valsDisco, $limit]
            );

            if (Secciones::visible(Secciones::DEDICATORIAS)) {
                $dedicatorias = self::dedicatoriaIndex(nombre: $q);
                usort($dedicatorias, static fn(array $a, array $b): int => $b['N'] <=> $a['N']);
                $out['dedicatorias'] = array_slice($dedicatorias, 0, $limit);
            }
        }

        $out['total'] = count($out['marchas']) + count($out['autores'])
            + count($out['bandas']) + count($out['dedicatorias']) + count($out['discos']);
        return $out;
    }

    /**
     * La búsqueda con las erratas corregidas («consuelo jitano» → «consuelo
     * gitano»), o null si no hay corrección que dé resultados. Solo se llama
     * cuando la original no ha encontrado nada: recorre el vocabulario entero.
     *
     * Se corrige cada palabra de 4 letras o más por la que no empiece ninguna
     * del catálogo, a una letra de distancia (dos, desde 7 letras). Entre las candidatas gana
     * la que suena igual (b/v, g/j, c/s/z, ll/y, h) y, después, la más frecuente.
     */
    public static function corregirBusqueda(string $q): ?string
    {
        $palabras = array_filter(self::palabrasBusqueda($q), static fn(string $p): bool => strlen($p) >= 4 && strlen($p) <= 40);
        if ($palabras === []) return null;

        // Vocabulario sin tildes: [frecuencia, forma escrita más usada].
        $textos = array_column(Db::all(
            "SELECT TITULO AS T FROM marcha
             UNION ALL SELECT COALESCE(NOMBRE, '') || ' ' || COALESCE(APELLIDOS, '') || ' ' || COALESCE(NOMBRE_ART, '') FROM autor
             UNION ALL SELECT COALESCE(NOMBRE_BREVE, '') || ' ' || COALESCE(NOMBRE_COMPLETO, '') || ' ' || COALESCE(LOCALIDAD, '') FROM banda
             UNION ALL SELECT NOMBRE_CD FROM disco
             UNION ALL SELECT NOMBRE || ' ' || LOCALIDAD FROM dedicatoria"
        ), 'T');
        $formas = array_count_values(preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower(implode(' ', $textos), 'UTF-8'), -1, PREG_SPLIT_NO_EMPTY) ?: []);
        arsort($formas);
        $vocabulario = [];
        foreach ($formas as $forma => $n) {
            $plana = Db::noAcc((string) $forma);
            if (strlen($plana) < 3) continue;
            $vocabulario[$plana] ??= [0, (string) $forma];
            $vocabulario[$plana][0] += $n;
        }

        $cambios = [];
        foreach ($palabras as $p) {
            $candidatas = [];
            foreach ($vocabulario as $v => [$n, $forma]) {
                $v = (string) $v;
                if (str_starts_with($v, $p)) continue 2; // está bien escrita
                if (abs(strlen($v) - strlen($p)) > 2) continue;
                $d = levenshtein($p, $v);
                if ($d > (strlen($p) >= 7 ? 2 : 1)) continue;
                $candidatas[$forma] = [$d + levenshtein(self::sonido($p), self::sonido($v)), -$n];
            }
            if ($candidatas === []) return null;
            asort($candidatas);
            $cambios[$p] = array_slice(array_map('strval', array_keys($candidatas)), 0, 3);
        }
        if ($cambios === []) return null;

        // La mejor combinación que encuentre algo (como mucho, seis intentos).
        $combinaciones = [[]];
        foreach ($cambios as $p => $formas) {
            $siguientes = [];
            foreach ($combinaciones as $c) {
                foreach ($formas as $f) $siguientes[] = $c + [$p => $f];
            }
            $combinaciones = $siguientes;
        }
        usort($combinaciones, static fn(array $a, array $b): int
            => array_sum(array_map(static fn($p, $f): int => (int) array_search($f, $cambios[$p], true), array_keys($a), $a))
            <=> array_sum(array_map(static fn($p, $f): int => (int) array_search($f, $cambios[$p], true), array_keys($b), $b)));
        foreach (array_slice($combinaciones, 0, 6) as $c) {
            $corregida = (string) preg_replace_callback('/[\p{L}\p{N}]+/u', static fn(array $m): string => $c[Db::noAcc($m[0])] ?? $m[0], trim($q));
            if (self::buscarGlobal($corregida, 1)['total'] > 0) return $corregida;
        }
        return null;
    }

    /** Cómo suena una palabra (ya sin tildes), a grandes rasgos. */
    private static function sonido(string $p): string
    {
        $p = (string) preg_replace(['/g(?=[ei])/', '/c(?=[ei])|z/', '/qu(?=[ei])|c/', '/gu(?=[ei])/'], ['j', 's', 'k', 'g'], $p);
        $p = strtr($p, ['ll' => 'y', 'v' => 'b', 'h' => '', 'x' => 's']);
        return (string) preg_replace('/(.)\1+/', '$1', $p);
    }

    // ── Datos mínimos para la og:image dinámica (M4) ─────────────────────────

    /**
     * Tipo, título y líneas de datos para pintar la tarjeta social de una
     * entidad. Consultas ligeras (una o dos por entidad), no las fetch*
     * completas. Cada línea solo aparece si el dato existe en la base; las
     * bandas van con su nombre oficial completo (el breve solo si falta).
     *
     * @return array{overline:string,titulo:string,lineas:list<string>}|null  null si no existe
     */
    public static function ogDatos(string $tipo, int $id): ?array
    {
        switch ($tipo) {
            case 'marcha':
                $r = Db::one(
                    "SELECT m.TITULO, m.FECHA, COALESCE(NULLIF(b.NOMBRE_COMPLETO, ''), b.NOMBRE_BREVE) AS BANDA
                     FROM marcha m
                     LEFT JOIN banda b ON b.ID_BANDA = m.BANDA_ESTRENO
                     WHERE m.ID_MARCHA = ?
                       AND EXISTS (SELECT 1 FROM marcha_autor ma WHERE ma.ID_MARCHA = m.ID_MARCHA)",
                    [$id]
                );
                if ($r === null) return null;
                // Todos los compositores, en el orden de la ficha; si no caben,
                // Og recorta la línea con «…».
                $autores = self::autoresFor([$id])[$id] ?? [];
                $compositores = View::listaY(array_map(static fn(array $a): string => (string) $a['nombre'], $autores));
                $anio = (!empty($r['FECHA'])) ? (int) $r['FECHA'] : null;
                $banda = trim((string) ($r['BANDA'] ?? ''));
                return ['overline' => 'Marcha procesional', 'titulo' => (string) $r['TITULO'], 'lineas' => self::lineas([
                    trim($compositores . ($anio ? ' · ' . $anio : ''), ' ·'),
                    $banda !== '' ? 'Estreno: ' . $banda : '',
                ])];

            case 'autor':
                // Años: solo de las marchas que tienen fecha. Si todas la
                // tienen, «Fechadas entre…»; si no, «Entre…» (no afirma que
                // estén todas fechadas).
                $r = Db::one(
                    "SELECT TRIM(NOMBRE || ' ' || APELLIDOS) AS NOMBRE,
                            COUNT(ma.ID_MARCHA) AS N, COUNT(m.FECHA) AS N_FECHA,
                            MIN(m.FECHA) AS DESDE, MAX(m.FECHA) AS HASTA
                     FROM autor a
                     LEFT JOIN marcha_autor ma ON ma.ID_AUTOR = a.ID_AUTOR
                     LEFT JOIN marcha m ON m.ID_MARCHA = ma.ID_MARCHA
                     WHERE a.ID_AUTOR = ?
                     GROUP BY a.ID_AUTOR",
                    [$id]
                );
                if ($r === null) return null;
                $n = (int) $r['N'];
                $nFecha = (int) $r['N_FECHA'];
                $desde = (int) $r['DESDE'];
                $hasta = (int) $r['HASTA'];
                $fechas = '';
                if ($nFecha > 0 && $desde > 0) {
                    $todas = $nFecha === $n;
                    $fechas = $desde === $hasta
                        ? ($todas ? ($n === 1 ? 'Fechada en ' : 'Fechadas en ') . $desde : '')
                        : ($todas ? 'Fechadas entre ' : 'Entre ') . $desde . ' y ' . $hasta;
                }
                return ['overline' => 'Compositor', 'titulo' => (string) $r['NOMBRE'], 'lineas' => self::lineas([
                    $n === 1 ? '1 marcha' : number_format($n, 0, ',', '.') . ' marchas',
                    $fechas,
                ])];

            case 'banda':
                // Estrenos con el mismo criterio que la ficha (fetchBanda →
                // marchasLength): solo marchas vivas (con autor).
                $r = Db::one(
                    "SELECT b.NOMBRE_BREVE, b.NOMBRE_COMPLETO, b.LOCALIDAD,
                            (SELECT COUNT(*) FROM marcha m
                             WHERE m.BANDA_ESTRENO = b.ID_BANDA
                               AND EXISTS (SELECT 1 FROM marcha_autor am WHERE am.ID_MARCHA = m.ID_MARCHA)) AS N
                     FROM banda b WHERE b.ID_BANDA = ?",
                    [$id]
                );
                if ($r === null) return null;
                $titulo = (string) ($r['NOMBRE_COMPLETO'] ?: $r['NOMBRE_BREVE']);
                $n = (int) $r['N'];
                return ['overline' => 'Banda', 'titulo' => $titulo, 'lineas' => self::lineas([
                    (string) ($r['LOCALIDAD'] ?? ''),
                    $n > 0 ? number_format($n, 0, ',', '.') . ($n === 1 ? ' estreno' : ' estrenos') : '',
                ])];

            case 'disco':
                // Nº de marchas con el criterio de la ficha (fetchDisco →
                // marchasLength): pistas de marchas vivas (con autor).
                $r = Db::one(
                    "SELECT d.NOMBRE_CD, d.FECHA_CD,
                            COALESCE(NULLIF(b.NOMBRE_COMPLETO, ''), b.NOMBRE_BREVE) AS BANDA,
                            (SELECT COUNT(*) FROM disco_marcha dm
                             INNER JOIN marcha m ON m.ID_MARCHA = dm.IDMARCHA
                             WHERE dm.ID_DISCO = d.ID_DISCO
                               AND EXISTS (SELECT 1 FROM marcha_autor am WHERE am.ID_MARCHA = m.ID_MARCHA)) AS N
                     FROM disco d LEFT JOIN banda b ON b.ID_BANDA = d.BANDADISCO
                     WHERE d.ID_DISCO = ?",
                    [$id]
                );
                if ($r === null) return null;
                // Mismo filtro de año que la og:description de la ficha.
                $anio = ((int) $r['FECHA_CD'] > 1800) ? (int) $r['FECHA_CD'] : null;
                $n = (int) $r['N'];
                return ['overline' => 'Disco', 'titulo' => (string) $r['NOMBRE_CD'], 'lineas' => self::lineas([
                    (string) ($r['BANDA'] ?? ''),
                    trim(($anio ? (string) $anio : '') . ($n > 0 ? ' · ' . ($n === 1 ? '1 marcha' : $n . ' marchas') : ''), ' ·'),
                ])];
        }
        return null;
    }

    /**
     * Quita las líneas vacías de la tarjeta social.
     *
     * @param list<string> $lineas
     * @return list<string>
     */
    private static function lineas(array $lineas): array
    {
        return array_values(array_filter(array_map('trim', $lineas), static fn(string $l): bool => $l !== ''));
    }

    /**
     * «Sevilla · 124 estrenos» para la og:description de una banda. Sin
     * estrenos, solo la localidad.
     */
    public static function bandaLocEstrenos(string $localidad, int $estrenos): string
    {
        $n = $estrenos > 0 ? number_format($estrenos, 0, ',', '.') . ($estrenos === 1 ? ' estreno' : ' estrenos') : '';
        return trim(trim($localidad) . ($n !== '' ? ' · ' . $n : ''), ' ·');
    }

    // ── Últimas incorporaciones ──────────────────────────────────────────────

    public static function fetchUltimas(): array
    {
        $rows = Db::all(
            "SELECT m.ID_MARCHA, m.TITULO, m.FECHA, m.BANDA_ESTRENO, b.NOMBRE_BREVE AS BANDA_BREVE, b.LOCALIDAD AS BANDA_LOC
             FROM marcha m
             LEFT OUTER JOIN banda b ON b.ID_BANDA = m.BANDA_ESTRENO
             WHERE EXISTS (SELECT 1 FROM marcha_autor ma WHERE ma.ID_MARCHA = m.ID_MARCHA)
             ORDER BY m.ID_MARCHA DESC LIMIT 5"
        );
        foreach ($rows as &$r) {
            self::normalizeFecha($r);
        }
        unset($r);
        self::attachAutores($rows);
        return $rows;
    }

    // ── Marcha del día (home, C3) ─────────────────────────────────────────────

    /**
     * IDs candidatos para "marcha del día": marchas vivas (con autor),
     * priorizando las que tienen audio embebido (mejor experiencia, con
     * reproductor visible). Si ninguna marcha tiene audio aún, cae a
     * cualquier marcha viva para no dejar la sección vacía.
     *
     * @return list<int>
     */
    public static function marchaDelDiaCandidatos(): array
    {
        $ids = static fn(array $rows): array => array_map(static fn(array $r): int => (int) $r['ID_MARCHA'], $rows);

        $conAudio = Db::all(
            "SELECT m.ID_MARCHA FROM marcha m
             WHERE m.AUDIO IS NOT NULL AND m.AUDIO != ''
               AND EXISTS (SELECT 1 FROM marcha_autor ma WHERE ma.ID_MARCHA = m.ID_MARCHA)
             ORDER BY m.ID_MARCHA"
        );
        if ($conAudio !== []) {
            return $ids($conAudio);
        }
        return $ids(Db::all(
            "SELECT m.ID_MARCHA FROM marcha m
             WHERE EXISTS (SELECT 1 FROM marcha_autor ma WHERE ma.ID_MARCHA = m.ID_MARCHA)
             ORDER BY m.ID_MARCHA"
        ));
    }

    // ── Dedicatorias: hubs de advocación (N-01 / N-02) ───────────────────────

    /**
     * Umbral de marchas para considerar un hub «con sustancia» y por tanto
     * indexable. Por debajo, el hub duplicaría una única ficha (página thin);
     * resuelve igualmente pero va noindex y no aparece en el índice ni el sitemap.
     */
    public const DEDIC_MIN_MARCHAS = 2;

    /**
     * ¿Es una dedicatoria PARTICULAR (a una persona o grupo concreto: "A Manuel
     * Rodríguez Ruiz", "Al Padre Del Autor", "A La Banda De Las Cigarreras") en
     * vez de institucional (hermandad, cofradía, agrupación, advocación mariana
     * o cristológica: "Hdad Esperanza", "Virgen Del Carmen", "Cristo De La
     * Expiración")? Heurística: el primer token del nombre (sin acentos ni
     * mayúsculas) es exactamente "a" o "al" — la preposición de dedicatoria a
     * alguien concreto. No confunde "Agrupación" o "Asociación" porque exige
     * coincidencia del token completo, no solo el prefijo.
     */
    public static function esDedicatoriaPersonal(string $nombre): bool
    {
        $first = explode(' ', trim(Db::noAcc($nombre)))[0] ?? '';
        return $first === 'a' || $first === 'al';
    }

    /**
     * Índice A–Z de advocaciones con recuento de marchas (pantalla N-02). Solo
     * canónicas institucionales (PERSONAL = 0) con ≥ DEDIC_MIN_MARCHAS marchas
     * vivas (con autor); opcionalmente filtradas por localidad, provincia
     * o nombre (LIKE, insensible a mayúsculas/acentos, igual que Repo::searchMarchas).
     * Se ordena por SLUG_KEY, cuya parte de nombre ya viene sin artículo ni
     * prefijo de tipo, de modo que «La Estrella» alfabetiza por «Estrella».
     *
     * @return list<array{ID_DEDIC:int,NOMBRE:string,LOCALIDAD:string,PROVINCIA:?string,SLUG_KEY:string,N:int}>
     */
    public static function dedicatoriaIndex(?string $localidad = null, ?string $provincia = null, ?string $nombre = null): array
    {
        $sql =
            "SELECT d.ID_DEDIC, d.NOMBRE, d.LOCALIDAD, d.PROVINCIA, d.SLUG_KEY,
                    COUNT(m.ID_MARCHA) AS N
             FROM dedicatoria d
             JOIN dedicatoria_alias da ON da.ID_DEDIC = d.ID_DEDIC
             JOIN marcha m ON m.DEDICATORIA = da.VARIANTE
                          AND COALESCE(m.LOCALIDAD, '') = da.LOCALIDAD
             WHERE d.PERSONAL = 0
               AND EXISTS (SELECT 1 FROM marcha_autor ma WHERE ma.ID_MARCHA = m.ID_MARCHA)";
        $params = [];
        if ($localidad !== null && trim($localidad) !== '') {
            $sql .= ' AND NOACC(d.LOCALIDAD) LIKE ?';
            $params[] = '%' . Db::noAcc($localidad) . '%';
        }
        if ($provincia !== null && trim($provincia) !== '') {
            $sql .= ' AND NOACC(d.PROVINCIA) LIKE ?';
            $params[] = '%' . Db::noAcc($provincia) . '%';
        }
        // Cada palabra, en el nombre, sus variantes o la localidad («gitanos sevilla»).
        foreach (self::palabrasBusqueda($nombre, true) as $palabra) {
            $sql .= ' AND (NOACC(d.NOMBRE) LIKE ? OR NOACC(d.LOCALIDAD) LIKE ? OR EXISTS (SELECT 1 FROM dedicatoria_alias dx WHERE dx.ID_DEDIC = d.ID_DEDIC AND NOACC(dx.VARIANTE) LIKE ?))';
            array_push($params, "%$palabra%", "%$palabra%", "%$palabra%");
        }
        $sql .= ' GROUP BY d.ID_DEDIC HAVING N >= ' . self::DEDIC_MIN_MARCHAS . ' ORDER BY d.SLUG_KEY';
        return Db::all($sql, $params);
    }

    /**
     * Hub de una advocación (pantalla N-01): la canónica + sus marchas dedicadas
     * (con autores, año, banda de estreno y nº de grabaciones), en orden
     * cronológico. Devuelve null si no existe o no tiene marchas vivas.
     *
     * @return array{ID_DEDIC:int,NOMBRE:string,LOCALIDAD:string,PROVINCIA:?string,SLUG_KEY:string,PERSONAL:int,marchas:list<array<string,mixed>>,N:int}|null
     */
    public static function fetchDedicatoria(string $id): ?array
    {
        $d = Db::one(
            'SELECT ID_DEDIC, NOMBRE, LOCALIDAD, PROVINCIA, SLUG_KEY, PERSONAL FROM dedicatoria WHERE ID_DEDIC = ?',
            [$id]
        );
        if ($d === null) {
            return null;
        }
        $marchas = Db::all(
            "SELECT m.ID_MARCHA, m.TITULO, m.FECHA, m.LOCALIDAD, m.PROVINCIA, m.AUDIO,
                    m.BANDA_ESTRENO, b.NOMBRE_BREVE AS BANDA_BREVE,
                    (SELECT COUNT(*) FROM disco_marcha dm WHERE dm.IDMARCHA = m.ID_MARCHA) AS N_GRAB,
                    " . self::SQL_TIENE_RRSS . "
             FROM marcha m
             JOIN dedicatoria_alias da ON da.VARIANTE = m.DEDICATORIA
                                      AND da.LOCALIDAD = COALESCE(m.LOCALIDAD, '')
             LEFT OUTER JOIN banda b ON b.ID_BANDA = m.BANDA_ESTRENO
             WHERE da.ID_DEDIC = ?
               AND EXISTS (SELECT 1 FROM marcha_autor ma WHERE ma.ID_MARCHA = m.ID_MARCHA)
             ORDER BY (m.FECHA IS NULL OR m.FECHA = ''), m.FECHA, ORDEN(m.TITULO)",
            [$id]
        );
        if ($marchas === []) {
            return null;
        }
        self::attachAutores($marchas);
        $d['marchas'] = $marchas;
        $d['N'] = count($marchas);
        return $d;
    }

    /**
     * Página de dedicatoria a la que lleva el texto DEDICATORIA de una marcha, o
     * null si no la tiene en el índice público (personal, o con menos de
     * DEDIC_MIN_MARCHAS marchas: solo llevaría de vuelta a la misma marcha).
     *
     * @return array{ID_DEDIC:int,NOMBRE:string,LOCALIDAD:string,N:int}|null
     */
    public static function dedicatoriaDe(string $dedicatoria, string $localidad): ?array
    {
        if ($dedicatoria === '' || !Secciones::visible(Secciones::DEDICATORIAS)) return null;
        $d = Db::one(
            'SELECT d.ID_DEDIC, d.NOMBRE, d.LOCALIDAD
             FROM dedicatoria_alias da JOIN dedicatoria d ON d.ID_DEDIC = da.ID_DEDIC
             WHERE da.VARIANTE = ? AND da.LOCALIDAD = ? AND d.PERSONAL = 0',
            [$dedicatoria, $localidad]
        );
        if ($d === null) return null;
        $d['N'] = (int) (Db::one(
            "SELECT COUNT(*) AS n FROM marcha m
             JOIN dedicatoria_alias da ON da.VARIANTE = m.DEDICATORIA AND da.LOCALIDAD = COALESCE(m.LOCALIDAD, '')
             WHERE da.ID_DEDIC = ? AND EXISTS (SELECT 1 FROM marcha_autor ma WHERE ma.ID_MARCHA = m.ID_MARCHA)",
            [$d['ID_DEDIC']]
        )['n'] ?? 0);
        return $d['N'] >= self::DEDIC_MIN_MARCHAS ? $d : null;
    }

    /**
     * Listado de canónicas para el panel de curación.
     *   - $soloPersonales: solo las marcadas PERSONAL = 1 (para auditar la
     *     heurística de exclusión del índice público).
     *   - si no, sin `$q` devuelve las que agrupan más de una variante
     *     (candidatas a revisar la fusión automática); con `$q` busca por
     *     nombre, localidad o cualquier variante.
     *
     * @return list<array{ID_DEDIC:int,NOMBRE:string,LOCALIDAD:string,N_VAR:int,N_MAR:int,PERSONAL:int}>
     */
    public static function dedicatoriasAdmin(?string $q, int $limit = 300, bool $soloPersonales = false): array
    {
        $q = trim((string) $q);
        $sel =
            "SELECT d.ID_DEDIC, d.NOMBRE, d.LOCALIDAD, d.PERSONAL,
                    (SELECT COUNT(*) FROM dedicatoria_alias da WHERE da.ID_DEDIC = d.ID_DEDIC) AS N_VAR,
                    (SELECT COUNT(*) FROM dedicatoria_alias da
                       JOIN marcha m ON m.DEDICATORIA = da.VARIANTE
                                    AND COALESCE(m.LOCALIDAD, '') = da.LOCALIDAD
                       WHERE da.ID_DEDIC = d.ID_DEDIC) AS N_MAR
             FROM dedicatoria d ";
        if ($soloPersonales) {
            return Db::all(
                $sel . 'WHERE d.PERSONAL = 1 ORDER BY N_MAR DESC, d.SLUG_KEY LIMIT ' . (int) $limit
            );
        }
        if ($q === '') {
            return Db::all(
                $sel . 'WHERE N_VAR > 1 ORDER BY N_VAR DESC, d.SLUG_KEY LIMIT ' . (int) $limit
            );
        }
        $like = '%' . Db::noAcc($q) . '%';
        return Db::all(
            $sel .
            "WHERE NOACC(d.NOMBRE) LIKE ? OR NOACC(d.LOCALIDAD) LIKE ?
                OR EXISTS (SELECT 1 FROM dedicatoria_alias da
                           WHERE da.ID_DEDIC = d.ID_DEDIC AND NOACC(da.VARIANTE) LIKE ?)
             ORDER BY d.SLUG_KEY LIMIT " . (int) $limit,
            [$like, $like, $like]
        );
    }

    /**
     * Canónica + sus variantes (con recuento de marchas) para el formulario de
     * curación. Devuelve null si la canónica no existe.
     *
     * @return array{ID_DEDIC:int,NOMBRE:string,LOCALIDAD:string,PROVINCIA:?string,PERSONAL:int,variantes:list<array<string,mixed>>}|null
     */
    public static function fetchDedicatoriaAdmin(string $id): ?array
    {
        $d = Db::one('SELECT ID_DEDIC, NOMBRE, LOCALIDAD, PROVINCIA, PERSONAL FROM dedicatoria WHERE ID_DEDIC = ?', [$id]);
        if ($d === null) {
            return null;
        }
        $d['variantes'] = Db::all(
            "SELECT da.VARIANTE, da.LOCALIDAD,
                    (SELECT COUNT(*) FROM marcha m
                       WHERE m.DEDICATORIA = da.VARIANTE
                         AND COALESCE(m.LOCALIDAD, '') = da.LOCALIDAD) AS N_MAR
             FROM dedicatoria_alias da
             WHERE da.ID_DEDIC = ?
             ORDER BY N_MAR DESC, da.VARIANTE COLLATE NOCASE",
            [$id]
        );
        return $d;
    }

    // ── Stats ────────────────────────────────────────────────────────────────

    public static function fetchEstado(): array
    {
        return Db::counts();
    }

    public static function fetchMasAutor(): array
    {
        return Db::all(
            "SELECT a.ID_AUTOR, COUNT(m.ID_MARCHA) AS MARCHAS,
                    (a.NOMBRE || ' ' || a.APELLIDOS) AS AUTOR
             FROM autor a
             INNER JOIN marcha_autor am ON am.ID_AUTOR = a.ID_AUTOR
             INNER JOIN marcha m ON m.ID_MARCHA = am.ID_MARCHA
             GROUP BY a.ID_AUTOR, a.NOMBRE, a.APELLIDOS
             ORDER BY MARCHAS DESC LIMIT 10"
        );
    }

    /**
     * Hermandades con 15 marchas dedicadas o más. Cuenta por dedicatoria
     * canónica, juntando sus variantes: la misma cifra que da su página.
     * @return list<array{ID_DEDIC:int,NOMBRE:string,LOCALIDAD:string,N:int}>
     */
    public static function fetchMasDedica(): array
    {
        return Db::all(
            "SELECT d.ID_DEDIC, d.NOMBRE, d.LOCALIDAD, COUNT(m.ID_MARCHA) AS N
             FROM dedicatoria d
             JOIN dedicatoria_alias da ON da.ID_DEDIC = d.ID_DEDIC
             JOIN marcha m ON m.DEDICATORIA = da.VARIANTE AND COALESCE(m.LOCALIDAD, '') = da.LOCALIDAD
             WHERE d.PERSONAL = 0
               AND EXISTS (SELECT 1 FROM marcha_autor ma WHERE ma.ID_MARCHA = m.ID_MARCHA)
               AND EXISTS (SELECT 1 FROM dedicatoria_alias h WHERE h.ID_DEDIC = d.ID_DEDIC AND h.VARIANTE LIKE '%Hdad%')
             GROUP BY d.ID_DEDIC HAVING N >= 15 ORDER BY N DESC, d.SLUG_KEY"
        );
    }

    public static function fetchMasEstreno(): array
    {
        return Db::all(
            "SELECT b.ID_BANDA, COUNT(m.ID_MARCHA) AS MARCHAS,
                    (b.NOMBRE_BREVE || ' (' || b.LOCALIDAD || ')') AS BANDA
             FROM marcha m INNER JOIN banda b ON b.ID_BANDA = m.BANDA_ESTRENO
             WHERE b.ID_BANDA != 0
             GROUP BY b.ID_BANDA, b.NOMBRE_BREVE, b.LOCALIDAD
             ORDER BY MARCHAS DESC LIMIT 20"
        );
    }

    // ── R-07: estado del catálogo — cobertura de audio ──────────────────────
    // "Tiene escucha" = AUDIO propio en `marcha` (histórico, sobre todo
    // YouTube) o al menos un enlace en `enlace_streaming` (Spotify/Deezer/
    // Apple/YouTube de la ingesta o del panel). Mismo criterio que
    // Media::reproductor() para la ficha pública, pero en SQL agregado.
    private const SQL_TIENE_AUDIO = "(
        (m.AUDIO IS NOT NULL AND TRIM(m.AUDIO) != '')
        OR EXISTS (SELECT 1 FROM enlace_streaming es WHERE es.TIPO_ENT = 'marcha' AND es.ID_ENT = m.ID_MARCHA)
    )";

    /**
     * Cobertura global de audio: total de marchas catalogadas (con autor) y
     * cuántas tienen alguna escucha enlazada. Base del KPI de la página
     * pública "estado del catálogo" (issue #16, R-07 del roadmap).
     *
     * @return array{total:int, conAudio:int, pct:float}
     */
    public static function coberturaGlobal(): array
    {
        $row = Db::one(
            "SELECT COUNT(*) AS TOTAL,
                    SUM(CASE WHEN " . self::SQL_TIENE_AUDIO . " THEN 1 ELSE 0 END) AS CON_AUDIO
             FROM marcha m
             WHERE EXISTS (SELECT 1 FROM marcha_autor ma WHERE ma.ID_MARCHA = m.ID_MARCHA)"
        );
        $total = (int) ($row['TOTAL'] ?? 0);
        $conAudio = (int) ($row['CON_AUDIO'] ?? 0);
        return ['total' => $total, 'conAudio' => $conAudio, 'pct' => $total > 0 ? round($conAudio * 100 / $total, 1) : 0.0];
    }

    /**
     * Cobertura de audio por año de estreno, más reciente primero. Años sin
     * ninguna marcha catalogada no aparecen (no hay nada que cubrir).
     *
     * @return list<array{K:int, TOTAL:int, CON_AUDIO:int, PCT:float}>
     */
    public static function coberturaPorAnio(): array
    {
        $rows = Db::all(
            "SELECT m.FECHA AS K, COUNT(*) AS TOTAL,
                    SUM(CASE WHEN " . self::SQL_TIENE_AUDIO . " THEN 1 ELSE 0 END) AS CON_AUDIO
             FROM marcha m
             WHERE m.FECHA > 1000
               AND EXISTS (SELECT 1 FROM marcha_autor ma WHERE ma.ID_MARCHA = m.ID_MARCHA)
             GROUP BY m.FECHA ORDER BY m.FECHA DESC"
        );
        foreach ($rows as &$r) {
            $r['K'] = (int) $r['K'];
            $r['TOTAL'] = (int) $r['TOTAL'];
            $r['CON_AUDIO'] = (int) $r['CON_AUDIO'];
            $r['PCT'] = $r['TOTAL'] > 0 ? round($r['CON_AUDIO'] * 100 / $r['TOTAL'], 1) : 0.0;
        }
        unset($r);
        return $rows;
    }

    /**
     * Cobertura de audio por banda de estreno, peor cobertura primero: es el
     * mapa de curación (qué banda conviene revisar antes en la campaña de
     * audio, P1/M2 del roadmap). Se excluyen las bandas con menos de
     * `$minMarchas` para no destacar ruido de una sola marcha sin escucha.
     *
     * @return list<array{ID_BANDA:int, BANDA:string, TOTAL:int, CON_AUDIO:int, PCT:float}>
     */
    public static function coberturaPorBanda(int $minMarchas = 3): array
    {
        // $minMarchas se interpola directo (no vía "?"): PDO::execute() con un
        // array liga todos los parámetros como TEXT por defecto, y SQLite
        // compara por storage class cuando no hay afinidad de columna
        // declarada — que es el caso de COUNT(*), un valor calculado. Con el
        // entero ligado como '3' (texto), "COUNT(*) >= '3'" da siempre falso
        // (INTEGER se considera menor que TEXT en esa comparación), así que
        // esta HAVING nunca puede ir por bind normal. Seguro porque el tipo
        // `int` en la firma ya garantiza que no es texto arbitrario.
        $rows = Db::all(
            "SELECT b.ID_BANDA, (b.NOMBRE_BREVE || ' (' || b.LOCALIDAD || ')') AS BANDA,
                    COUNT(*) AS TOTAL,
                    SUM(CASE WHEN " . self::SQL_TIENE_AUDIO . " THEN 1 ELSE 0 END) AS CON_AUDIO
             FROM marcha m INNER JOIN banda b ON b.ID_BANDA = m.BANDA_ESTRENO
             WHERE b.ID_BANDA != 0
               AND EXISTS (SELECT 1 FROM marcha_autor ma WHERE ma.ID_MARCHA = m.ID_MARCHA)
             GROUP BY b.ID_BANDA, b.NOMBRE_BREVE, b.LOCALIDAD
             HAVING COUNT(*) >= {$minMarchas}
             ORDER BY (CAST(CON_AUDIO AS REAL) / TOTAL) ASC, TOTAL DESC"
        );
        foreach ($rows as &$r) {
            $r['ID_BANDA'] = (int) $r['ID_BANDA'];
            $r['TOTAL'] = (int) $r['TOTAL'];
            $r['CON_AUDIO'] = (int) $r['CON_AUDIO'];
            $r['PCT'] = $r['TOTAL'] > 0 ? round($r['CON_AUDIO'] * 100 / $r['TOTAL'], 1) : 0.0;
        }
        unset($r);
        return $rows;
    }

    public static function fetchMasGrabada(): array
    {
        $rows = Db::all(
            "SELECT COUNT(dm.IDMARCHA) AS GRABACIONES, m.ID_MARCHA, m.TITULO
             FROM disco_marcha dm INNER JOIN marcha m ON m.ID_MARCHA = dm.IDMARCHA
             WHERE EXISTS (SELECT 1 FROM marcha_autor ma WHERE ma.ID_MARCHA = m.ID_MARCHA)
             GROUP BY dm.IDMARCHA, m.ID_MARCHA, m.TITULO
             ORDER BY GRABACIONES DESC LIMIT 20"
        );
        self::attachAutores($rows);
        return $rows;
    }

    // ── Rankings por año (N-07): mismas queries que fetchMas*, acotadas a un
    // año concreto — no son "de siempre" sino el récord de esa temporada. ────
    public static function fetchMasAutorAnio(string $anio): array
    {
        return Db::all(
            "SELECT a.ID_AUTOR, COUNT(m.ID_MARCHA) AS MARCHAS,
                    (a.NOMBRE || ' ' || a.APELLIDOS) AS AUTOR
             FROM autor a
             INNER JOIN marcha_autor am ON am.ID_AUTOR = a.ID_AUTOR
             INNER JOIN marcha m ON m.ID_MARCHA = am.ID_MARCHA
             WHERE m.FECHA = ?
             GROUP BY a.ID_AUTOR, a.NOMBRE, a.APELLIDOS
             ORDER BY MARCHAS DESC LIMIT 10",
            [$anio]
        );
    }

    public static function fetchMasEstrenoAnio(string $anio): array
    {
        return Db::all(
            "SELECT b.ID_BANDA, COUNT(m.ID_MARCHA) AS MARCHAS,
                    (b.NOMBRE_BREVE || ' (' || b.LOCALIDAD || ')') AS BANDA
             FROM marcha m INNER JOIN banda b ON b.ID_BANDA = m.BANDA_ESTRENO
             WHERE b.ID_BANDA != 0 AND m.FECHA = ?
             GROUP BY b.ID_BANDA, b.NOMBRE_BREVE, b.LOCALIDAD
             ORDER BY MARCHAS DESC LIMIT 20",
            [$anio]
        );
    }

    public static function fetchMasGrabadaAnio(string $anio): array
    {
        $rows = Db::all(
            "SELECT COUNT(dm.IDMARCHA) AS GRABACIONES, m.ID_MARCHA, m.TITULO
             FROM disco_marcha dm INNER JOIN marcha m ON m.ID_MARCHA = dm.IDMARCHA
             WHERE m.FECHA = ? AND EXISTS (SELECT 1 FROM marcha_autor ma WHERE ma.ID_MARCHA = m.ID_MARCHA)
             GROUP BY dm.IDMARCHA, m.ID_MARCHA, m.TITULO
             ORDER BY GRABACIONES DESC LIMIT 20",
            [$anio]
        );
        self::attachAutores($rows);
        return $rows;
    }

    // ── Acompañamientos (rehecho 2026-08-29: por localidad → hermandad → paso,
    // reemplaza a /temporada, que agrupaba por año y solo enseñaba una
    // temporada cada vez). `contrato` sigue siendo una fila por año — el
    // colapso en rangos (1991-2023: misma banda) es puramente de
    // presentación, ver agruparAcompanamientos(). ────────────────────────────

    /**
     * Slugs de las localidades de acompañamientos publicadas en todos los
     * entornos (las 9 con datos a 2026-09-28). Cualquier otra que se cargue
     * es "Otras localidades" y solo se ve donde lo esté
     * Secciones::ACOMPANAMIENTOS_OTRAS.
     */
    public const ACOMP_LOCALIDADES_PRINCIPALES = [
        'almeria', 'cadiz', 'cordoba', 'granada', 'huelva',
        'jaen', 'jerez-de-la-frontera', 'malaga', 'sevilla',
    ];

    public static function esLocalidadAcompPrincipal(string $localidad): bool
    {
        return in_array(Slug::slugify($localidad), self::ACOMP_LOCALIDADES_PRINCIPALES, true);
    }

    /**
     * Localidades del ACOMPAÑAMIENTO (contrato_localidad.LOCALIDAD, no
     * banda.LOCALIDAD — ver 009_contrato_localidad.sql) con al menos un
     * contrato, para el índice de /acompanamientos y el sitemap. Las filas
     * de contrato sin fila en contrato_localidad (no debería haberlas desde
     * que addContratoRango() la exige siempre) caen en 'Sin localidad' en vez
     * de desaparecer. N son todos los contratos (panel); N_PUB, los que se
     * enseñan en la web, sin los años en que no hubo procesiones.
     * @return list<array{LOCALIDAD:string,N:int,N_PUB:int}>
     */
    public static function acompanamientosLocalidades(): array
    {
        return Db::all(
            "SELECT COALESCE(cl.LOCALIDAD, 'Sin localidad') AS LOCALIDAD, COUNT(*) AS N,
                    SUM(c.ANIO NOT IN (" . implode(',', AcompSerie::ANIOS_SIN_PROCESION) . ")) AS N_PUB
             FROM contrato c LEFT JOIN contrato_localidad cl ON cl.ID_CONTRATO = c.ID_CONTRATO
             WHERE " . self::sqlContratoSinCruzDeGuia() . "
             GROUP BY COALESCE(cl.LOCALIDAD, 'Sin localidad')
             ORDER BY LOCALIDAD = 'Sin localidad', LOCALIDAD ASC"
        );
    }

    /**
     * Slug de ruta (/acompanamientos/{slug}) → LOCALIDAD literal, igual que
     * HERMANDAD_SLUG pero sin columna dedicada: la lista de localidades es
     * corta (una decena, no miles), así que comparar slugs en PHP sobre
     * acompanamientosLocalidades() es más simple que mantener otra columna.
     */
    public static function resolverLocalidadPorSlug(string $slug): ?string
    {
        foreach (self::acompanamientosLocalidades() as $l) {
            if (Slug::slugify((string) $l['LOCALIDAD']) === $slug) {
                return (string) $l['LOCALIDAD'];
            }
        }
        return null;
    }

    /**
     * Todos los contratos de una localidad, cualquier año — a diferencia de
     * la vieja temporada() (un año cada vez), aquí se trae el histórico
     * completo para poder colapsarlo en rangos por hermandad/paso.
     *
     * Orden de hermandades: si la localidad tiene nómina real en `hermandad`
     * (012_hermandad_paso.sql — hoy solo Córdoba y Jerez), se usa el orden de
     * la Semana Santa (DIA_ORDEN, ORDEN); las hermandades con contrato pero
     * sin fila en `hermandad` todavía (enlace por SLUG) caen al final,
     * alfabéticas. Si la localidad no tiene nómina en absoluto (Sevilla,
     * Málaga, Huelva, Cádiz, Granada de momento), el JOIN no casa nada y el
     * orden es puramente alfabético por HERMANDAD_SLUG, como antes. Dentro de
     * cada hermandad, ANIO ASC (agruparAcompanamientos colapsa consecutivos y
     * luego invierte a reciente→antiguo).
     * @return list<array{ID_CONTRATO:int,HERMANDAD:string,HERMANDAD_SLUG:string,
     *                     TITULAR:?string,ANIO:int,ID_BANDA:int,BANDA:string}>
     */
    public static function acompanamientosPorLocalidad(string $localidad): array
    {
        if ($localidad === 'Sin localidad') {
            return Db::all(
                "SELECT c.ID_CONTRATO, c.HERMANDAD, c.HERMANDAD_SLUG, c.TITULAR, c.ANIO,
                        b.ID_BANDA, (b.NOMBRE_BREVE || ' (' || b.LOCALIDAD || ')') AS BANDA
                 FROM contrato c
                 INNER JOIN banda b ON b.ID_BANDA = c.ID_BANDA
                 LEFT JOIN contrato_localidad cl ON cl.ID_CONTRATO = c.ID_CONTRATO
                 WHERE cl.ID_CONTRATO IS NULL AND " . self::sqlContratoSinCruzDeGuia() . "
                 ORDER BY c.HERMANDAD_SLUG ASC, c.ANIO ASC"
            );
        }
        // TITULAR: si el contrato cuelga de un paso de la nómina (contrato_paso),
        // manda el nombre del paso, como en el panel; si no, un TITULAR con otra
        // redacción ("El Rescatado" vs "Nuestro Padre Jesús Nazareno Rescatado")
        // pintaba en la web un paso que no existe.
        return Db::all(
            "SELECT c.ID_CONTRATO, c.HERMANDAD, c.HERMANDAD_SLUG, COALESCE(p.NOMBRE, c.TITULAR) AS TITULAR, c.ANIO,
                    b.ID_BANDA, (b.NOMBRE_BREVE || ' (' || b.LOCALIDAD || ')') AS BANDA
             FROM contrato c
             INNER JOIN banda b ON b.ID_BANDA = c.ID_BANDA
             INNER JOIN contrato_localidad cl ON cl.ID_CONTRATO = c.ID_CONTRATO
             LEFT JOIN hermandad h ON h.LOCALIDAD = cl.LOCALIDAD AND h.SLUG = c.HERMANDAD_SLUG
             LEFT JOIN contrato_paso cp ON cp.ID_CONTRATO = c.ID_CONTRATO
             LEFT JOIN paso p ON p.ID_PASO = cp.ID_PASO AND p.ID_HERMANDAD = h.ID_HERMANDAD
             WHERE cl.LOCALIDAD = ? AND " . self::sqlContratoSinCruzDeGuia() . "
             ORDER BY (h.ID_HERMANDAD IS NULL) ASC, h.DIA_ORDEN ASC, h.ORDEN ASC,
                      c.HERMANDAD_SLUG ASC, c.ANIO ASC",
            [$localidad]
        );
    }

    /**
     * Textos por los que se puede encontrar un acompañamiento, sin repetir
     * (una fila por localidad, hermandad, paso y banda): con esto
     * AcompBusqueda descarta las localidades sin coincidencias antes de montar
     * sus series.
     * @return list<array{LOCALIDAD:string,HERMANDAD:string,HERMANDAD_NOMINA:?string,TITULAR:?string,PASO:?string,ID_BANDA:int,BREVE:?string,COMPLETO:string,BANDA_LOCALIDAD:?string}>
     */
    public static function acompanamientosTextos(): array
    {
        return Db::all(
            "SELECT DISTINCT cl.LOCALIDAD, c.HERMANDAD, h.NOMBRE AS HERMANDAD_NOMINA, c.TITULAR, p.NOMBRE AS PASO,
                    b.ID_BANDA, b.NOMBRE_BREVE AS BREVE, b.NOMBRE_COMPLETO AS COMPLETO, b.LOCALIDAD AS BANDA_LOCALIDAD
             FROM contrato c
             INNER JOIN banda b ON b.ID_BANDA = c.ID_BANDA
             INNER JOIN contrato_localidad cl ON cl.ID_CONTRATO = c.ID_CONTRATO
             LEFT JOIN hermandad h ON h.LOCALIDAD = cl.LOCALIDAD AND h.SLUG = c.HERMANDAD_SLUG
             LEFT JOIN contrato_paso cp ON cp.ID_CONTRATO = c.ID_CONTRATO
             LEFT JOIN paso p ON p.ID_PASO = cp.ID_PASO
             WHERE " . self::sqlContratoSinCruzDeGuia()
        );
    }

    /** Años con acompañamientos en una localidad (selector de la vista por año del panel).
     *  @return list<array{ANIO:int,N:int}> */
    public static function aniosAcompanamientos(string $localidad): array
    {
        return Db::all(
            'SELECT c.ANIO, COUNT(*) AS N FROM contrato c
             INNER JOIN contrato_localidad cl ON cl.ID_CONTRATO = c.ID_CONTRATO
             WHERE cl.LOCALIDAD = ? AND ' . self::sqlContratoSinCruzDeGuia() . ' GROUP BY c.ANIO ORDER BY c.ANIO DESC',
            [$localidad]
        );
    }

    /**
     * Jornadas de la nómina (slugify(hermandad.DIA)) → [etiqueta, orden común].
     * Algunas cargas escriben los días sin tilde ("Miercoles Santo") y el
     * DIA_ORDEN no es comparable entre ciudades, así que la ficha de banda, que
     * mezcla localidades, pone la tilde y ordena con esta secuencia única. El
     * nombre propio de cada ciudad se respeta: Madrugá (Sevilla, Cádiz, Huelva),
     * Madrugada (Córdoba, Jaén) y Noche de Jesús (Jerez) ocupan el mismo hueco.
     */
    private const JORNADAS = [
        'viernes-de-dolores'      => ['Viernes de Dolores', 1],
        'sabado-de-pasion'        => ['Sábado de Pasión', 2],
        'domingo-de-ramos'        => ['Domingo de Ramos', 3],
        'lunes-santo'             => ['Lunes Santo', 4],
        'martes-santo'            => ['Martes Santo', 5],
        'miercoles-santo'         => ['Miércoles Santo', 6],
        'jueves-santo'            => ['Jueves Santo', 7],
        'madruga'                 => ['Madrugá', 8],
        'madrugada'               => ['Madrugada', 8],
        'noche-de-jesus'          => ['Noche de Jesús', 8],
        'viernes-santo'           => ['Viernes Santo', 9],
        'sabado-santo'            => ['Sábado Santo', 10],
        'domingo-de-resurreccion' => ['Domingo de Resurrección', 11],
    ];

    /** Nombre de jornada con tildes ("Sabado de Pasion" → "Sábado de Pasión"); si no está en JORNADAS, tal cual. */
    public static function nombreJornada(string $dia): string
    {
        return self::JORNADAS[Slug::slugify($dia)][0] ?? $dia;
    }

    /** Puesto de la jornada en la Semana Santa; 99 si no está en JORNADAS y 100 sin día. */
    public static function ordenJornada(?string $dia): int
    {
        return $dia === null ? 100 : (self::JORNADAS[Slug::slugify($dia)][1] ?? 99);
    }

    /**
     * Acompañamientos de una banda para su ficha: año → una fila por
     * hermandad (varios pasos o ida y vuelta el mismo año cuentan una vez),
     * años de más reciente a más antiguo y, dentro del año, por jornada,
     * localidad y orden de carrera. DIA es el de ese año (NominaRepo::sqlDiaDeContrato:
     * día extra del paso, día histórico o el actual); una hermandad que ese
     * año fue con la banda dos días distintos sale una vez por día. Sin
     * hermandad en la nómina, DIA es null y va al final.
     * Cruces de guía y años sin procesiones fuera, como en el resto de
     * pantallas de acompañamientos.
     * @return array<int, list<array{DIA:?string,HERMANDAD:string,HERMANDAD_SLUG:string,
     *                              LOCALIDAD:string,EN_NOMINA:bool}>>
     */
    public static function acompanamientosDeBanda(int $idBanda): array
    {
        $rows = Db::all(
            "SELECT c.ANIO, cl.LOCALIDAD, c.HERMANDAD_SLUG,
                    MIN(COALESCE(h.NOMBRE, c.HERMANDAD)) AS HERMANDAD,
                    " . NominaRepo::sqlDiaDeContrato() . " AS DIA_SALIDA, MIN(h.ORDEN) AS ORDEN, MIN(h.ID_HERMANDAD) AS ID_HERMANDAD
             FROM contrato c
             INNER JOIN contrato_localidad cl ON cl.ID_CONTRATO = c.ID_CONTRATO
             LEFT JOIN hermandad h ON h.LOCALIDAD = cl.LOCALIDAD AND h.SLUG = c.HERMANDAD_SLUG
             LEFT JOIN contrato_paso cp ON cp.ID_CONTRATO = c.ID_CONTRATO
             WHERE c.ID_BANDA = ? AND c.ANIO NOT IN (" . implode(',', AcompSerie::ANIOS_SIN_PROCESION) . ") AND " . self::sqlContratoSinCruzDeGuia() . "
             GROUP BY c.ANIO, cl.LOCALIDAD, c.HERMANDAD_SLUG, DIA_SALIDA", // alias propio: «DIA» casaría con h.DIA
            [$idBanda]
        );

        $porAnio = [];
        foreach ($rows as $r) {
            $jornada = $r['DIA_SALIDA'] !== null ? (self::JORNADAS[Slug::slugify((string) $r['DIA_SALIDA'])] ?? [(string) $r['DIA_SALIDA'], 99]) : [null, 100];
            $porAnio[(int) $r['ANIO']][] = [
                'DIA' => $jornada[0],
                'HERMANDAD' => (string) $r['HERMANDAD'],
                'HERMANDAD_SLUG' => (string) $r['HERMANDAD_SLUG'],
                'LOCALIDAD' => (string) $r['LOCALIDAD'],
                'EN_NOMINA' => $r['ID_HERMANDAD'] !== null,
                '_k' => [$jornada[1], Slug::slugify((string) $r['LOCALIDAD']), (int) $r['ORDEN'], Slug::slugify((string) $r['HERMANDAD'])],
            ];
        }
        krsort($porAnio);
        foreach ($porAnio as &$filas) {
            usort($filas, static fn(array $a, array $b): int => $a['_k'] <=> $b['_k']);
            foreach ($filas as &$f) unset($f['_k']);
            unset($f);
        }
        unset($filas);
        return $porAnio;
    }

    /**
     * Acompañamientos de una banda para la pestaña del panel
     * (/dashboard/banda/{id}): a diferencia de la ficha pública, una fila por
     * contrato — con su paso y su id para poder borrarla — y con todas las
     * localidades y las cruces de guía. Mismo orden que acompanamientosDeBanda().
     * PASO: el de contrato_paso, o el TITULAR tal cual si no está enlazado.
     * @return array<int, list<array{ID_CONTRATO:int,DIA:?string,HERMANDAD:string,PASO:?string,
     *                              TRAMO:?string,LOCALIDAD:string,PROVINCIA:?string}>>
     */
    public static function acompanamientosDeBandaAdmin(int $idBanda): array
    {
        $rows = Db::all(
            "SELECT c.ID_CONTRATO, c.ANIO, cl.LOCALIDAD, lp.PROVINCIA,
                    COALESCE(h.NOMBRE, c.HERMANDAD) AS HERMANDAD, " . NominaRepo::sqlDiaDeContrato() . " AS DIA, h.ORDEN,
                    COALESCE(p.NOMBRE, c.TITULAR) AS PASO, p.ORDEN AS PASO_ORDEN, ct.TRAMO
             FROM contrato c
             INNER JOIN contrato_localidad cl ON cl.ID_CONTRATO = c.ID_CONTRATO
             LEFT JOIN localidad_provincia lp ON lp.LOCALIDAD = cl.LOCALIDAD
             LEFT JOIN hermandad h ON h.LOCALIDAD = cl.LOCALIDAD AND h.SLUG = c.HERMANDAD_SLUG
             LEFT JOIN contrato_paso cp ON cp.ID_CONTRATO = c.ID_CONTRATO
             LEFT JOIN paso p ON p.ID_PASO = cp.ID_PASO
             LEFT JOIN contrato_tramo ct ON ct.ID_CONTRATO = c.ID_CONTRATO
             WHERE c.ID_BANDA = ?",
            [$idBanda]
        );

        $porAnio = [];
        foreach ($rows as $r) {
            $jornada = $r['DIA'] !== null ? (self::JORNADAS[Slug::slugify((string) $r['DIA'])][1] ?? 99) : 100;
            $porAnio[(int) $r['ANIO']][] = [
                'ID_CONTRATO' => (int) $r['ID_CONTRATO'],
                'DIA' => $r['DIA'] !== null ? (string) $r['DIA'] : null,
                'HERMANDAD' => (string) $r['HERMANDAD'],
                'PASO' => $r['PASO'] !== null ? (string) $r['PASO'] : null,
                'TRAMO' => $r['TRAMO'] !== null ? (string) $r['TRAMO'] : null,
                'LOCALIDAD' => (string) $r['LOCALIDAD'],
                'PROVINCIA' => $r['PROVINCIA'] !== null ? (string) $r['PROVINCIA'] : null,
                '_k' => [$jornada, Slug::slugify((string) $r['LOCALIDAD']), (int) $r['ORDEN'], Slug::slugify((string) $r['HERMANDAD']), (int) $r['PASO_ORDEN']],
            ];
        }
        krsort($porAnio);
        foreach ($porAnio as &$filas) {
            usort($filas, static fn(array $a, array $b): int => $a['_k'] <=> $b['_k']);
            foreach ($filas as &$f) unset($f['_k']);
            unset($f);
        }
        unset($filas);
        return $porAnio;
    }

    /**
     * Agrupa las filas de acompanamientosPorLocalidad() en hermandad → paso →
     * rangos de años con la misma banda, más reciente primero (petición
     * expresa: al revés del orden habitual "más antiguo arriba" de este tipo
     * de listados, y terminando en 1980 porque ahí se acaba el histórico
     * cargado — no se rellenan huecos ni años sin contrato conocido, eso
     * inventaría datos).
     *
     * Un hueco entre dos años (p.ej. hay 1991 y 1993 pero no 1992) NUNCA se
     * fusiona en un solo rango aunque la banda coincida: solo se colapsan
     * años consecutivos de verdad, fila a fila.
     *
     * Dentro de una hermandad, si TODOS los contratos comparten el mismo
     * TITULAR (o todos lo tienen vacío) se devuelve un único grupo con
     * titular=null (sin subtítulo en la plantilla, como en el ejemplo con una
     * sola línea de "Paso Cristo"). Si hay TITULAR distintos (varios pasos:
     * Cruz de Guía, Paso de Misterio…) cada uno sale como su propio grupo con
     * su texto tal cual está en la fila — sin normalizar variantes de
     * redacción, eso también sería inventar/corregir un dato sin confirmar.
     *
     * "posibleDuplicado" en un rango: otro TITULAR de la misma hermandad tiene
     * un rango con la misma banda en años que se solapan — casi seguro el
     * mismo paso real cargado dos veces con redacciones de TITULAR distintas
     * (ver docs/acompanamientos-nomina-2026.md §Deuda). Es una pista para el
     * panel, no una fusión automática: el admin decide y borra a mano.
     *
     * @param list<array{ID_CONTRATO:int,HERMANDAD:string,HERMANDAD_SLUG:string,
     *                    TITULAR:?string,ANIO:int,ID_BANDA:int,BANDA:string}> $rows
     * @return list<array{slug:string,nombre:string,titulares:list<array{
     *                    titular:?string,
     *                    rangos:list<array{anioInicio:int,anioFin:int,idBanda:int,
     *                                       banda:string,actual:bool,contratos:list<int>,
     *                                       posibleDuplicado:bool}>}>}>
     */
    /** TITULAR con el que se etiqueta la cruz de guía en `contrato` (única forma
     * vista hasta ahora: "Cruz de Guia", sin tilde). Comparación sin
     * mayúsculas/tilde para no depender de que todas las cargas futuras
     * escriban exactamente igual. */
    private static function esCruzDeGuia(string $titular): bool
    {
        $t = str_replace(['í', 'Í'], ['i', 'I'], trim($titular));
        return strcasecmp($t, 'Cruz de Guia') === 0;
    }

    /**
     * Condición SQL que deja FUERA las cruces de guía de las pantallas de
     * acompañamientos (petición del 2026-09-26: ocultarlas "de momento", sin
     * borrar nada de la BD). Es cruz de guía si su TITULAR lo dice (misma
     * comparación que esCruzDeGuia()) o si cuelga de un paso ES_CRUZ_GUIA.
     * Para volver a enseñarlas basta con que devuelva '1'.
     * @param string $titular columna con el TITULAR (p. ej. 'c.TITULAR')
     * @param string $pasos   expresión con los ID_PASO asociados, válida dentro de IN (…)
     */
    public static function sqlSinCruzDeGuia(string $titular, string $pasos): string
    {
        return "NOT (lower(replace(replace(trim(COALESCE($titular, '')), 'í', 'i'), 'Í', 'i')) = 'cruz de guia'"
            . " OR EXISTS (SELECT 1 FROM paso pcg WHERE pcg.ID_PASO IN ($pasos) AND pcg.ES_CRUZ_GUIA = 1))";
    }

    /** sqlSinCruzDeGuia() para una consulta sobre `contrato c`. */
    public static function sqlContratoSinCruzDeGuia(): string
    {
        return self::sqlSinCruzDeGuia('c.TITULAR', 'SELECT cpcg.ID_PASO FROM contrato_paso cpcg WHERE cpcg.ID_CONTRATO = c.ID_CONTRATO');
    }

    /**
     * $aniosSinSalida: años en que no hubo procesión (nadie los pasa ya desde
     * que se eliminó `temporada_sin_salida` — ver 018_drop_temporada_sin_salida.sql
     * — pero el parámetro se conserva porque la lógica sigue siendo válida si
     * algún día vuelve a hacer falta). No cortan una línea: si la misma banda
     * estaba en 2019 y vuelve en 2022, se entiende que no hubo cambio y sale
     * una sola línea 2015–2026 (sus contratos siguen siendo los reales; no se
     * inventa ninguno para los años sin salida).
     */
    public static function agruparAcompanamientos(array $rows, array $aniosSinSalida = []): array
    {
        $sinSalida = array_flip($aniosSinSalida);
        // ¿Hay continuidad de $fin a $anio? Sí si son seguidos o todo lo de en medio fue año sin salida.
        $seguido = static function (int $fin, int $anio) use ($sinSalida): bool {
            if ($anio <= $fin) return false;
            for ($y = $fin + 1; $y < $anio; $y++) {
                if (!isset($sinSalida[$y])) return false;
            }
            return true;
        };
        $porHermandad = [];
        foreach ($rows as $r) {
            $slug = (string) $r['HERMANDAD_SLUG'];
            $porHermandad[$slug]['nombre'] ??= $r['HERMANDAD'];
            $porHermandad[$slug]['rows'][] = $r;
        }

        $out = [];
        foreach ($porHermandad as $slug => $h) {
            $porTitular = [];
            foreach ($h['rows'] as $r) {
                $key = trim((string) ($r['TITULAR'] ?? ''));
                $porTitular[$key]['label'] ??= $key;
                $porTitular[$key]['rows'][] = $r;
            }
            $variosTitulares = count($porTitular) > 1;

            $titularesOut = [];
            foreach ($porTitular as $key => $t) {
                $rangos = [];
                foreach ($t['rows'] as $r) {
                    $anio = (int) $r['ANIO'];
                    $idBanda = (int) $r['ID_BANDA'];
                    $tramo = $r['TRAMO'] ?? null; // ida/vuelta (016), solo lo trae la vista sobre la nómina
                    // Se busca la línea de ESTA banda que acaba justo el año
                    // anterior, no solo la última: si otra banda toca el mismo
                    // paso un año intermedio, su fila cae en medio (orden por
                    // ANIO) y partía en dos una racha continua.
                    $i = null;
                    foreach ($rangos as $k => $rgPrev) {
                        if ($rgPrev['idBanda'] === $idBanda && $rgPrev['tramo'] === $tramo && $seguido($rgPrev['anioFin'], $anio)) { $i = $k; break; }
                    }
                    if ($i !== null) {
                        $rangos[$i]['anioFin'] = $anio;
                        $rangos[$i]['contratos'][] = (int) $r['ID_CONTRATO'];
                    } else {
                        $rangos[] = [
                            'anioInicio' => $anio,
                            'anioFin' => $anio,
                            'idBanda' => $idBanda,
                            'tramo' => $tramo,
                            'banda' => (string) $r['BANDA'],
                            'contratos' => [(int) $r['ID_CONTRATO']],
                            'posibleDuplicado' => false,
                        ];
                    }
                }
                // reciente → antiguo, por año final (una línea larga que llega a
                // hoy va antes que otra corta que empezó más tarde)
                usort($rangos, static fn(array $a, array $b): int => [$b['anioFin'], $b['anioInicio'], $a['tramo'] ?? ''] <=> [$a['anioFin'], $a['anioInicio'], $b['tramo'] ?? '']);
                foreach ($rangos as $i => &$rg) {
                    $rg['actual'] = ($i === 0);
                }
                unset($rg);

                $titularesOut[] = [
                    'titular' => $variosTitulares ? ($t['label'] !== '' ? $t['label'] : 'Sin especificar') : null,
                    'esCruzDeGuia' => self::esCruzDeGuia($key),
                    'rangos' => $rangos,
                ];
            }

            // La cruz de guía no es un paso pero va siempre la primera en la
            // procesión — igual que fija 012_hermandad_paso.sql (ORDEN = 0)
            // para cuando haya nómina real. Orden estable: entre el resto no
            // se toca nada.
            usort($titularesOut, static fn(array $a, array $b): int => (int) $b['esCruzDeGuia'] <=> (int) $a['esCruzDeGuia']);

            // Posible duplicado: dos TITULAR distintos ("Paso de Misterio" /
            // "Paso de Cristo"...) con la MISMA banda en años que se solapan
            // casi seguro son el mismo paso real cargado dos veces con
            // redacciones distintas (ver docs/acompanamientos-nomina-2026.md
            // §Deuda). No se fusionan solos — Regla 1, esto lo confirma un
            // humano — solo se marcan para que el panel los destaque y se
            // puedan seleccionar juntos para borrar.
            if ($variosTitulares) {
                foreach ($titularesOut as $ti => &$ta) {
                    foreach ($ta['rangos'] as &$rgA) {
                        foreach ($titularesOut as $tj => $tb) {
                            if ($tj === $ti) continue;
                            foreach ($tb['rangos'] as $rgB) {
                                if ($rgA['idBanda'] === $rgB['idBanda']
                                    && $rgA['anioInicio'] <= $rgB['anioFin']
                                    && $rgB['anioInicio'] <= $rgA['anioFin']) {
                                    $rgA['posibleDuplicado'] = true;
                                    break 2;
                                }
                            }
                        }
                    }
                    unset($rgA);
                }
                unset($ta);
            }

            foreach ($titularesOut as &$to) {
                unset($to['esCruzDeGuia']);
            }
            unset($to);

            $out[] = ['slug' => $slug, 'nombre' => $h['nombre'], 'titulares' => $titularesOut];
        }

        return $out;
    }
}
