<?php

declare(strict_types=1);

namespace App;

/**
 * Rankings que cruzan más de una tabla (grabaciones, estrenos, dedicatorias y
 * acompañamientos). Los de una sola cifra siguen en Repo::fetchMas*().
 */
final class Rankings
{
    private const MAX = 10;

    /** Quién interpreta la pista: la banda del vínculo o, si no consta, la del disco. */
    private const EJECUTANTE = 'COALESCE(dm.DM_BANDA, d.BANDADISCO)';

    private const AUTOR = "TRIM(COALESCE(a.NOMBRE, '') || ' ' || COALESCE(a.APELLIDOS, ''))";

    /** No son una persona: no compiten entre compositores. */
    private const AUTOR_REAL = self::AUTOR . " NOT IN ('Popular', 'Autor Desconocido', 'Anónimo')";

    private const BANDA = "b.NOMBRE_BREVE || CASE WHEN COALESCE(b.LOCALIDAD, '') != '' THEN ' (' || b.LOCALIDAD || ')' ELSE '' END";

    /** @return list<array{ID_AUTOR:int,AUTOR:string,MARCHAS:int,N:int}> */
    public static function autoresMasGrabados(): array
    {
        return Db::all(
            'SELECT a.ID_AUTOR, ' . self::AUTOR . ' AS AUTOR, COUNT(DISTINCT dm.IDMARCHA) AS MARCHAS, COUNT(*) AS N
             FROM disco_marcha dm
             JOIN marcha_autor ma ON ma.ID_MARCHA = dm.IDMARCHA
             JOIN autor a ON a.ID_AUTOR = ma.ID_AUTOR
             WHERE ' . self::AUTOR_REAL . '
             GROUP BY a.ID_AUTOR ORDER BY N DESC, ORDEN(AUTOR) LIMIT ' . self::MAX
        );
    }

    /** @return list<array{ID_AUTOR:int,AUTOR:string,MARCHAS:int,N:int}> */
    public static function autoresConMasBandas(): array
    {
        return Db::all(
            'SELECT a.ID_AUTOR, ' . self::AUTOR . ' AS AUTOR, COUNT(*) AS MARCHAS, COUNT(DISTINCT m.BANDA_ESTRENO) AS N
             FROM marcha m
             JOIN marcha_autor ma ON ma.ID_MARCHA = m.ID_MARCHA
             JOIN autor a ON a.ID_AUTOR = ma.ID_AUTOR
             WHERE m.BANDA_ESTRENO != 0 AND ' . self::AUTOR_REAL . '
             GROUP BY a.ID_AUTOR ORDER BY N DESC, ORDEN(AUTOR) LIMIT ' . self::MAX
        );
    }

    /** @return list<array{ID_BANDA:int,BANDA:string,ID_AUTOR:int,AUTOR:string,N:int}> */
    public static function bandaYAutor(): array
    {
        return Db::all(
            'SELECT b.ID_BANDA, ' . self::BANDA . ' AS BANDA, a.ID_AUTOR, ' . self::AUTOR . ' AS AUTOR, COUNT(*) AS N
             FROM marcha m
             JOIN banda b ON b.ID_BANDA = m.BANDA_ESTRENO
             JOIN marcha_autor ma ON ma.ID_MARCHA = m.ID_MARCHA
             JOIN autor a ON a.ID_AUTOR = ma.ID_AUTOR
             WHERE b.ID_BANDA != 0 AND ' . self::AUTOR_REAL . '
             GROUP BY b.ID_BANDA, a.ID_AUTOR ORDER BY N DESC, ORDEN(BANDA), ORDEN(AUTOR) LIMIT ' . self::MAX
        );
    }

    /** @return list<array<string,mixed>> ID_MARCHA, TITULO, N y AUTOR (Repo::attachAutores) */
    public static function marchasConMasBandas(): array
    {
        $rows = Db::all(
            'SELECT m.ID_MARCHA, m.TITULO, COUNT(DISTINCT ' . self::EJECUTANTE . ') AS N
             FROM disco_marcha dm
             JOIN disco d ON d.ID_DISCO = dm.ID_DISCO
             JOIN marcha m ON m.ID_MARCHA = dm.IDMARCHA
             WHERE ' . self::EJECUTANTE . ' != 0
               AND m.ID_MARCHA IN (SELECT ID_MARCHA FROM marcha_autor)
             GROUP BY m.ID_MARCHA ORDER BY N DESC, ORDEN(m.TITULO) LIMIT ' . self::MAX
        );
        Repo::attachAutores($rows);
        return $rows;
    }

    /**
     * Bandas cuyos estrenos graban las demás. Una formación anterior, posterior
     * o juvenil de la misma banda (banda_relacion) no cuenta como «otra».
     * @return list<array{ID_BANDA:int,BANDA:string,BANDAS:int,N:int}>
     */
    public static function estrenosGrabadosPorOtras(): array
    {
        $familia = self::familias();
        $porBanda = [];
        foreach (Db::all(
            'SELECT m.BANDA_ESTRENO AS A, ' . self::EJECUTANTE . ' AS B, COUNT(*) AS N
             FROM disco_marcha dm
             JOIN disco d ON d.ID_DISCO = dm.ID_DISCO
             JOIN marcha m ON m.ID_MARCHA = dm.IDMARCHA
             WHERE m.BANDA_ESTRENO != 0 AND ' . self::EJECUTANTE . ' NOT IN (0, m.BANDA_ESTRENO)
             GROUP BY 1, 2'
        ) as $r) {
            $a = (int) $r['A'];
            $b = (int) $r['B'];
            if (($familia[$a] ?? $a) === ($familia[$b] ?? $b)) continue;
            $porBanda[$a] ??= ['ID_BANDA' => $a, 'BANDA' => '', 'BANDAS' => 0, 'N' => 0];
            $porBanda[$a]['BANDAS']++;
            $porBanda[$a]['N'] += (int) $r['N'];
        }
        usort($porBanda, static fn(array $x, array $y): int => [$y['N'], $y['BANDAS'], $x['ID_BANDA']] <=> [$x['N'], $x['BANDAS'], $y['ID_BANDA']]);
        $top = array_slice($porBanda, 0, self::MAX);
        foreach ($top as &$t) {
            $t['BANDA'] = (string) (Db::one('SELECT ' . self::BANDA . ' AS BANDA FROM banda b WHERE b.ID_BANDA = ?', [$t['ID_BANDA']])['BANDA'] ?? '');
        }
        unset($t);
        return $top;
    }

    /** @return array<int,int> banda → representante de su línea de formaciones */
    private static function familias(): array
    {
        $de = [];
        foreach (Db::all('SELECT ID_ORIGEN, ID_DESTINO FROM banda_relacion') as $r) {
            $o = (int) $r['ID_ORIGEN'];
            $d = (int) $r['ID_DESTINO'];
            $de[$o] ??= $o;
            $de[$d] ??= $d;
            [$viejo, $nuevo] = [$de[$d], $de[$o]];
            if ($viejo === $nuevo) continue;
            foreach ($de as $k => $v) {
                if ($v === $viejo) $de[$k] = $nuevo;
            }
        }
        return $de;
    }

    /**
     * Marchas dedicadas a una hermandad y estrenadas por una banda que la ha
     * acompañado algún año, por pareja hermandad-banda. La dedicatoria y la
     * nómina no comparten clave: casan por localidad y nombre
     * (claveHermandad); la que se llame distinto en cada sitio no sale.
     *
     * @param ?int $idBanda  solo las de esa banda; null = todas
     * @param callable(string):bool $visible  qué localidades se enseñan
     * @return list<array{ID_BANDA:int,BANDA:string,HERMANDAD:string,HERMANDAD_SLUG:string,LOCALIDAD:string,
     *                    EN_NOMINA:bool,DEDICATORIA:string,DEDIC_LOC:string,N:int}>
     */
    public static function estrenadasPorSuBanda(?int $idBanda, callable $visible, int $max = self::MAX): array
    {
        $deBanda = $idBanda !== null ? ' = ' . $idBanda : ' != 0';
        $acomp = [];
        foreach (Db::all(
            "SELECT c.ID_BANDA, cl.LOCALIDAD, c.HERMANDAD_SLUG, MIN(COALESCE(h.NOMBRE, c.HERMANDAD)) AS HERMANDAD, MIN(h.ID_HERMANDAD) AS ID_HERMANDAD
             FROM contrato c
             JOIN contrato_localidad cl ON cl.ID_CONTRATO = c.ID_CONTRATO
             LEFT JOIN hermandad h ON h.LOCALIDAD = cl.LOCALIDAD AND h.SLUG = c.HERMANDAD_SLUG
             WHERE c.ID_BANDA $deBanda AND c.ANIO NOT IN (" . implode(',', AcompSerie::ANIOS_SIN_PROCESION) . ') AND ' . Repo::sqlContratoSinCruzDeGuia() . '
             GROUP BY c.ID_BANDA, cl.LOCALIDAD, c.HERMANDAD_SLUG'
        ) as $r) {
            if (!$visible((string) $r['LOCALIDAD'])) continue;
            $acomp[$r['ID_BANDA'] . '|' . Slug::slugify((string) $r['LOCALIDAD']) . '|' . self::claveHermandad((string) $r['HERMANDAD'])] ??= $r;
        }

        $filas = [];
        foreach (Db::all(
            "SELECT m.BANDA_ESTRENO AS ID_BANDA, b.NOMBRE_BREVE AS BANDA, m.DEDICATORIA, COALESCE(m.LOCALIDAD, '') AS LOCALIDAD, COUNT(*) AS N
             FROM marcha m JOIN banda b ON b.ID_BANDA = m.BANDA_ESTRENO
             WHERE m.BANDA_ESTRENO $deBanda AND COALESCE(m.DEDICATORIA, '') != ''
               AND m.ID_MARCHA IN (SELECT ID_MARCHA FROM marcha_autor)
             GROUP BY m.BANDA_ESTRENO, m.DEDICATORIA, m.LOCALIDAD ORDER BY N DESC"
        ) as $r) {
            $k = $r['ID_BANDA'] . '|' . Slug::slugify((string) $r['LOCALIDAD']) . '|' . self::claveHermandad((string) $r['DEDICATORIA']);
            $a = $acomp[$k] ?? null;
            if ($a === null) continue;
            $filas[$k] ??= [
                'ID_BANDA' => (int) $r['ID_BANDA'], 'BANDA' => (string) $r['BANDA'],
                'HERMANDAD' => (string) $a['HERMANDAD'], 'HERMANDAD_SLUG' => (string) $a['HERMANDAD_SLUG'], 'LOCALIDAD' => (string) $a['LOCALIDAD'],
                'EN_NOMINA' => $a['ID_HERMANDAD'] !== null,
                'DEDICATORIA' => (string) $r['DEDICATORIA'], 'DEDIC_LOC' => (string) $r['LOCALIDAD'], 'N' => 0,
            ];
            $filas[$k]['N'] += (int) $r['N'];
        }
        usort($filas, static fn(array $x, array $y): int => [$y['N'], Db::claveOrden($x['HERMANDAD']), $x['ID_BANDA']] <=> [$x['N'], Db::claveOrden($y['HERMANDAD']), $y['ID_BANDA']]);
        return array_slice($filas, 0, $max);
    }

    /** «Hdad de los Gitanos», «Hdad Los Gitanos» y «Los Gitanos» → «gitanos». */
    public static function claveHermandad(string $nombre): string
    {
        $s = (string) preg_replace('/^(a-la-)?(hdad|hermandad)-/', '', Slug::slugify($nombre));
        return (string) preg_replace('/^((la|el|los|las|de|del)-)+/', '', $s);
    }
}
