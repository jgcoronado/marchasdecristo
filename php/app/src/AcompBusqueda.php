<?php

declare(strict_types=1);

namespace App;

/**
 * Búsqueda de acompañamientos en todas las localidades (/acompanamientos?q=…).
 * Devuelve pasos con su serie: primero los que coinciden por hermandad, paso o
 * localidad y después los que solo coinciden por la banda. Cada grupo, en el
 * orden del índice (provincia, capital primero) y en el de cada localidad.
 *
 * Si lo que coincide es la hermandad, el paso o la localidad, sale la serie
 * entera; si es una banda, solo los años de esa banda (Javier, 24-12-2026).
 */
final class AcompBusqueda
{
    /** Parámetros admitidos: 'q' busca en todo; el resto, cada uno en lo suyo. */
    public const CAMPOS = ['q', 'hermandad', 'paso', 'banda', 'municipio', 'provincia', 'anio'];

    /**
     * @param array<string,string> $criteria
     * @param array<string,list<array{localidad:string,nombre:string,slug:string,n:int,principal:bool}>> $grupos
     * @param callable(string):array{eje:array,nContratos:int,dias:list<array>} $serieDe
     * @return list<array{provincia:string,municipio:string,slug:string,dia:string,hermandad:string,hermandadSlug:string,paso:string,serie:list<array>}>
     */
    public static function buscar(array $criteria, array $grupos, callable $serieDe): array
    {
        $t = [];
        foreach (self::CAMPOS as $c) $t[$c] = self::palabras((string) ($criteria[$c] ?? ''));
        $anio = $t['anio'] === [] ? null : (int) $t['anio'][0];

        if (in_array($anio, AcompSerie::ANIOS_SIN_PROCESION, true)) return [];

        // Bandas que coinciden con 'q' y con 'banda', y localidades con algo que mirar.
        $bandasQ = [];
        $bandasB = [];
        $textos = [];
        foreach (Repo::acompanamientosTextos() as $r) {
            $id = (int) $r['ID_BANDA'];
            if (!isset($bandasQ[$id])) {
                $nombre = Db::noAcc($r['BREVE'] . ' ' . $r['COMPLETO']);
                $loc = Db::noAcc((string) $r['BANDA_LOCALIDAD']);
                $bandasQ[$id] = self::esBanda($t['q'], $nombre, $loc);
                $bandasB[$id] = self::esBanda($t['banda'], $nombre, $loc);
            }
            $textos[(string) $r['LOCALIDAD']][] = [$id, Db::noAcc(implode(' ', [$r['HERMANDAD'], $r['HERMANDAD_NOMINA'], $r['TITULAR'], $r['PASO']]))];
        }

        $porNombre = [];
        $porBanda = [];
        foreach ($grupos as $provincia => $localidades) {
            if (!self::contiene(Db::noAcc((string) $provincia), $t['provincia'])) continue;
            foreach ($localidades as $l) {
                if (!self::contiene(Db::noAcc($l['nombre']), $t['municipio'])) continue;
                $lugar = ' ' . Db::noAcc($l['nombre'] . ' ' . $provincia);
                $hay = false;
                foreach ($textos[$l['localidad']] ?? [] as [$id, $texto]) {
                    if (($bandasQ[$id] || self::contiene($texto . $lugar, $t['q'])) && ($t['banda'] === [] || $bandasB[$id])) {
                        $hay = true;
                        break;
                    }
                }
                if (!$hay) continue;
                foreach ($serieDe($l['localidad'])['dias'] as $d) {
                    foreach ($d['hermandades'] as $h) {
                        if (!self::contiene(Db::noAcc($h['nombre']), $t['hermandad'])) continue;
                        foreach ($h['pasos'] as $p) {
                            if (!self::contiene(Db::noAcc($p['nombre']), $t['paso'])) continue;
                            $entero = self::contiene(Db::noAcc($h['nombre'] . ' ' . $p['nombre']) . $lugar, $t['q']);
                            $filas = self::filas($p['serie'], $anio, static fn(int $id): bool
                                => ($entero || ($bandasQ[$id] ?? false)) && ($t['banda'] === [] || ($bandasB[$id] ?? false)), $entero && $t['banda'] === []);
                            if ($filas === []) continue;
                            $fila = [
                                'provincia' => (string) $provincia, 'municipio' => $l['nombre'], 'slug' => $l['slug'],
                                'dia' => (string) $d['nombre'], 'hermandad' => (string) $h['nombre'], 'hermandadSlug' => (string) $h['slug'],
                                'paso' => (string) $p['nombre'], 'serie' => $filas,
                            ];
                            if ($entero) $porNombre[] = $fila;
                            else $porBanda[] = $fila;
                        }
                    }
                }
            }
        }
        return array_merge($porNombre, $porBanda);
    }

    /**
     * @param list<array> $serie
     * @param callable(int):bool $bandaOk
     * @param bool $huecos conservar los años sin registro y sin procesiones
     * @return list<array>
     */
    private static function filas(array $serie, ?int $anio, callable $bandaOk, bool $huecos): array
    {
        $out = [];
        foreach ($serie as $f) {
            if ($anio !== null && ($anio < $f['ini'] || $anio > $f['fin'])) continue;
            if ($f['tipo'] !== 'bandas') {
                if ($huecos) $out[] = $f;
                continue;
            }
            $f['lineas'] = array_values(array_filter($f['lineas'], static fn(array $l): bool => $bandaOk($l['idBanda'])));
            if ($f['lineas'] !== []) $out[] = $f;
        }
        return $out;
    }

    /** @return list<string> */
    private static function palabras(string $s): array
    {
        return array_values(array_filter(preg_split('/[\s,()]+/u', Db::noAcc($s)) ?: [], static fn(string $p): bool => $p !== ''));
    }

    /** ¿Están todas las palabras en el texto (ya sin tildes)? Sin palabras, sí. @param list<string> $palabras */
    private static function contiene(string $texto, array $palabras): bool
    {
        foreach ($palabras as $p) {
            if (!str_contains($texto, $p)) return false;
        }
        return true;
    }

    /**
     * La localidad de la banda ayuda a precisar («cautivo málaga») pero no basta:
     * si no, buscar «Sevilla» devolvería toda banda sevillana en cualquier sitio.
     * @param list<string> $palabras
     */
    private static function esBanda(array $palabras, string $nombre, string $localidad): bool
    {
        if ($palabras === [] || !self::contiene($nombre . ' ' . $localidad, $palabras)) return false;
        foreach ($palabras as $p) {
            if (str_contains($nombre, $p) && !str_contains($localidad, $p)) return true;
        }
        return false;
    }
}
