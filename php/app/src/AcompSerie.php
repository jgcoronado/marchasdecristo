<?php

declare(strict_types=1);

namespace App;

/**
 * Presentación de /acompanamientos/{localidad} y de su búsqueda: por cada paso,
 * la serie completa de bandas, de lo más reciente a lo más antiguo.
 *
 * Solo presentación: recibe lo que ya devuelve NominaRepo::acompanamientosPorNomina()
 * (días → hermandades → pasos con 'rangos' de Repo::agruparAcompanamientos)
 * y no consulta nada. No rellena datos: un año sin contrato sale como
 * "sin registro", nunca como continuación de la banda anterior.
 *
 * - Cada paso empieza en su primer año con registro (petición de Javier: nada
 *   de "sin registro" antes de que haya datos) y acaba en el último año con
 *   datos de la localidad, común a toda la página.
 * - ANIOS_SIN_PROCESION no cuentan como acompañamientos, haya o no contratos
 *   cargados en esos años (los contratos siguen en la base de datos). Si antes
 *   y después toca lo mismo, no cortan la línea: 1997–2026. Si cambia, salen
 *   como "sin procesiones" (Javier, 24-12-2026).
 * - Rangos que se solapan en años (ida/vuelta, dos bandas o un error de
 *   carga): solo los años compartidos salen en una fila con las dos bandas. No
 *   se corrige nada: se pinta tal cual está en la base de datos.
 */
final class AcompSerie
{
    /** Años en que no salió ninguna procesión (pandemia). */
    public const ANIOS_SIN_PROCESION = [2020, 2021];

    /**
     * @param list<array> $dias  NominaRepo::acompanamientosPorNomina()['dias']
     * @param list<array> $fuera NominaRepo::acompanamientosPorNomina()['fuera'] (forma de agruparAcompanamientos)
     * @return array{eje:array{ini:int,fin:int}, nContratos:int, dias:list<array>}
     */
    public static function construir(array $dias, array $fuera): array
    {
        // 1) Normaliza a día → hermandad → paso{nombre, rangos}, sin vacíos.
        $norm = [];
        foreach ($dias as $d) {
            $hs = [];
            foreach ($d['hermandades'] as $h) {
                $pasos = [];
                foreach ($h['pasos'] as $p) {
                    if (($p['rangos'] ?? []) !== []) {
                        $pasos[] = ['nombre' => (string) $p['NOMBRE'], 'rangos' => $p['rangos']];
                    }
                }
                foreach ($h['sinPaso'] ?? [] as $t) {
                    if ($t['rangos'] !== []) {
                        $pasos[] = ['nombre' => (string) $t['titular'], 'rangos' => $t['rangos']];
                    }
                }
                if ($pasos !== []) {
                    $hs[] = ['slug' => (string) $h['SLUG'], 'nombre' => (string) $h['NOMBRE'], 'pasos' => $pasos];
                }
            }
            if ($hs !== []) {
                $norm[] = ['nombre' => Repo::nombreJornada((string) $d['NOMBRE']), 'hermandades' => $hs];
            }
        }
        $hsFuera = [];
        foreach ($fuera as $h) {
            $pasos = [];
            foreach ($h['titulares'] as $t) {
                if ($t['rangos'] !== []) {
                    $pasos[] = ['nombre' => $t['titular'] ?? 'Sin especificar', 'rangos' => $t['rangos']];
                }
            }
            if ($pasos !== []) {
                $hsFuera[] = ['slug' => (string) $h['slug'], 'nombre' => (string) $h['nombre'], 'pasos' => $pasos];
            }
        }
        if ($hsFuera !== []) {
            $norm[] = ['nombre' => 'Sin día asignado', 'hermandades' => $hsFuera];
        }

        // 2) Eje y recuento, sin los años en que no hubo procesiones.
        $anios = [];
        $nContratos = 0;
        foreach ($norm as $d) {
            foreach ($d['hermandades'] as $h) {
                foreach ($h['pasos'] as $p) {
                    foreach ($p['rangos'] as $rg) {
                        foreach (self::aniosConProcesion($rg) as $y) {
                            $anios[$y] = true;
                            $nContratos++;
                        }
                    }
                }
            }
        }
        $fin = $anios === [] ? (int) date('Y') : max(array_keys($anios));
        $ini = $anios === [] ? $fin : min(array_keys($anios));
        $eje = ['ini' => $ini, 'fin' => $fin];

        // 3) Vista.
        $usados = [];
        $outDias = [];
        foreach ($norm as $d) {
            $slugDia = self::slugUnico('d-' . Slug::slugify($d['nombre']), $usados);
            $outHs = [];
            foreach ($d['hermandades'] as $h) {
                $pasos = [];
                foreach ($h['pasos'] as $p) {
                    $filas = self::serie($p['rangos'], $fin);
                    if ($filas !== []) $pasos[] = ['nombre' => $p['nombre'], 'serie' => $filas];
                }
                if ($pasos === []) continue;
                $outHs[] = ['slug' => $h['slug'], 'nombre' => $h['nombre'], 'pasos' => $pasos];
            }
            if ($outHs === []) continue;
            $outDias[] = ['nombre' => $d['nombre'], 'slug' => $slugDia, 'hermandades' => $outHs];
        }

        return ['eje' => $eje, 'nContratos' => $nContratos, 'dias' => $outDias];
    }

    /** "1991–2023" o "2003". */
    public static function anios(int $ini, int $fin): string
    {
        return $ini === $fin ? (string) $ini : $ini . '–' . $fin;
    }

    /**
     * Resumen por hermandad de los acompañamientos de una banda: las del último
     * año con datos y las anteriores, por día de salida y cada una con sus periodos seguidos (del
     * más reciente al más antiguo). Los años sin procesiones no cortan un
     * periodo; un año sin registro, sí. El día es el de la última vez.
     *
     * @param array<int,list<array<string,mixed>>> $porAnio  Repo::acompanamientosDeBanda(), del año más reciente al más antiguo
     * @return array{ultimo:int,actuales:list<array<string,mixed>>,anteriores:list<array<string,mixed>>}
     *         cada fila es la del último año más PERIODOS (list<string>) y DIAS (list<string>)
     */
    public static function porHermandad(array $porAnio): array
    {
        $ultimo = $porAnio === [] ? 0 : max(array_keys($porAnio));
        $hs = [];
        foreach ($porAnio as $anio => $filas) {
            foreach ($filas as $f) {
                $k = $f['LOCALIDAD'] . '|' . $f['HERMANDAD_SLUG'];
                $hs[$k] ??= $f + ['DIAS' => [], '_a' => []];
                $hs[$k]['_a'][$anio] = true;
                if ($f['DIA'] !== null && $anio === max(array_keys($hs[$k]['_a']))) $hs[$k]['DIAS'][] = $f['DIA'];
            }
        }

        $filas = [];
        foreach ($hs as $h) {
            $anios = array_keys($h['_a']);
            sort($anios);
            $tramos = [];
            foreach ($anios as $y) {
                $n = count($tramos) - 1;
                $seguido = $n >= 0 && self::aniosConProcesion(['anioInicio' => $tramos[$n][1] + 1, 'anioFin' => $y]) === [$y];
                if ($seguido) $tramos[$n][1] = $y;
                else $tramos[] = [$y, $y];
            }
            $h['PERIODOS'] = array_map(static fn(array $t): string => self::anios($t[0], $t[1]), array_reverse($tramos));
            $h['_fin'] = $anios[count($anios) - 1];
            $filas[] = $h;
        }
        // Por jornada; en la misma, la que dejó más tarde primero y, si no, el
        // orden que ya traen (localidad y carrera).
        usort($filas, static fn(array $a, array $b): int => [Repo::ordenJornada($a['DIAS'][0] ?? null), $b['_fin']] <=> [Repo::ordenJornada($b['DIAS'][0] ?? null), $a['_fin']]);

        $out = ['ultimo' => $ultimo, 'actuales' => [], 'anteriores' => []];
        foreach ($filas as $h) {
            $grupo = $h['_fin'] === $ultimo ? 'actuales' : 'anteriores';
            unset($h['_a'], $h['_fin']);
            $out[$grupo][] = $h;
        }
        return $out;
    }

    /** @param array{anioInicio:int, anioFin:int} $rango @return list<int> */
    private static function aniosConProcesion(array $rango): array
    {
        return array_values(array_diff(range((int) $rango['anioInicio'], (int) $rango['anioFin']), self::ANIOS_SIN_PROCESION));
    }

    /**
     * Una fila por tramo de años en que el conjunto de bandas no cambia. Así
     * solo se juntan bandas en los años que de verdad tienen dos contratos
     * (p. ej. 1998 con dos bandas sale como fila propia), en vez de encadenar
     * solapes de un año en un bloque largo. [] si no hay ningún año que pintar.
     *
     * @param list<array<string,mixed>> $rangos de Repo::agruparAcompanamientos()
     * @return list<array{ini:int,fin:int,tipo:string,vigente:bool,lineas:list<array{idBanda:int,banda:string,tramo:?string}>}>
     *         tipo: 'bandas' | 'sin-registro' | 'sin-procesiones'
     */
    private static function serie(array $rangos, int $fin): array
    {
        $ordenTramo = static fn(?string $t): int => match ($t) { 'ida' => 0, 'vuelta' => 1, default => 2 };
        $porAnio = [];
        foreach ($rangos as $k => $rg) {
            foreach (self::aniosConProcesion($rg) as $y) $porAnio[$y][] = $k;
        }
        if ($porAnio === []) return [];

        $filas = [];
        for ($y = min(array_keys($porAnio)); $y <= $fin; $y++) {
            $idx = $porAnio[$y] ?? [];
            $tipo = in_array($y, self::ANIOS_SIN_PROCESION, true) ? 'sin-procesiones' : ($idx === [] ? 'sin-registro' : 'bandas');
            $ult = array_key_last($filas);
            if ($ult !== null && $filas[$ult]['tipo'] === $tipo && $filas[$ult]['idx'] === $idx) {
                $filas[$ult]['fin'] = $y;
            } else {
                $filas[] = ['ini' => $y, 'fin' => $y, 'tipo' => $tipo, 'idx' => $idx];
            }
        }

        // Mismas bandas antes y después de los años sin procesiones: una sola línea.
        $firma = static function (array $f) use ($rangos): array {
            $bandas = array_map(static fn(int $k): string => $rangos[$k]['idBanda'] . '|' . ($rangos[$k]['tramo'] ?? ''), $f['idx']);
            sort($bandas);
            return [$f['tipo'], $bandas];
        };
        $unidas = [];
        foreach ($filas as $f) {
            $n = count($unidas);
            if ($n >= 2 && $unidas[$n - 1]['tipo'] === 'sin-procesiones' && $firma($unidas[$n - 2]) === $firma($f)) {
                array_pop($unidas);
                $unidas[$n - 2]['fin'] = $f['fin'];
                continue;
            }
            $unidas[] = $f;
        }

        return array_reverse(array_map(static function (array $f) use ($rangos, $fin, $ordenTramo): array {
            $lineas = [];
            foreach ($f['idx'] as $k) {
                $rg = $rangos[$k];
                $lineas[] = [
                    'idBanda' => (int) $rg['idBanda'],
                    'banda' => (string) $rg['banda'],
                    'tramo' => ($rg['tramo'] ?? '') !== '' ? (string) $rg['tramo'] : null,
                ];
            }
            usort($lineas, static fn(array $a, array $b): int => $ordenTramo($a['tramo']) <=> $ordenTramo($b['tramo']));
            return ['ini' => $f['ini'], 'fin' => $f['fin'], 'tipo' => $f['tipo'], 'vigente' => $f['fin'] === $fin, 'lineas' => $lineas];
        }, $unidas));
    }

    /** @param array<string,true> $usados */
    private static function slugUnico(string $slug, array &$usados): string
    {
        $s = $slug;
        for ($i = 2; isset($usados[$s]); $i++) {
            $s = $slug . '-' . $i;
        }
        $usados[$s] = true;
        return $s;
    }
}
