<?php use App\View as V; use App\Slug as S; use App\Pages as P; use App\Secciones;
/** @var list<array<string,mixed>> $masAutor, $masDedica, $masEstreno, $masGrabada
 *  @var list<array<string,mixed>> $autorGrabado, $autorBandas, $bandaGrabada, $bandaAutor, $marchaBandas  de Rankings
 *  @var list<array<string,mixed>> $suBanda  Rankings::estrenadasPorSuBanda() con LOCALIDAD_NOMBRE y HREF
 *  @var list<array{K:int,N:int}> $anios  más reciente primero */
$num = static fn($n): string => number_format((int) $n, 0, ',', '.');
$decadas = [];
foreach ($anios as $a) $decadas[intdiv((int) $a['K'], 10) * 10][] = $a;
krsort($decadas);

$autor = static fn(array $a, string $sub): array => [(string) $a['AUTOR'], S::buildDetailPath('autor', $a['ID_AUTOR'], (string) $a['AUTOR']), (int) $a['N'], $sub];
$banda = static fn(array $b, int $n): array => [(string) $b['BANDA'], S::buildDetailPath('banda', $b['ID_BANDA'], (string) $b['BANDA']), $n];
$marcha = static fn(array $m, int $n): array => [(string) $m['TITULO'], S::buildDetailPath('marcha', $m['ID_MARCHA'], (string) $m['TITULO']), $n, $m['AUTOR']];
$cuantas = static fn($n, string $uno, string $varios): string => $num($n) . ' ' . ((int) $n === 1 ? $uno : $varios);

// Pestaña => [rótulo, tablas]; cada tabla: título, qué se clasifica, qué se cuenta, filas y cabecera de la segunda línea.
$secciones = [
    'compositores' => ['Compositores', [
        ['Compositores con más marchas', 'Compositor', 'Marchas',
            array_map(static fn(array $a): array => [(string) $a['AUTOR'], S::buildDetailPath('autor', $a['ID_AUTOR'], (string) $a['AUTOR']), (int) $a['MARCHAS']], $masAutor), ''],
        ['Compositores más grabados', 'Compositor', 'Grabaciones',
            array_map(static fn(array $a): array => $autor($a, $cuantas($a['MARCHAS'], 'marcha grabada', 'marchas grabadas')), $autorGrabado), 'Obra grabada'],
        ['Compositores que han estrenado con más bandas', 'Compositor', 'Bandas',
            array_map(static fn(array $a): array => $autor($a, $cuantas($a['MARCHAS'], 'estreno', 'estrenos')), $autorBandas), 'Estrenos'],
    ]],
    'bandas' => ['Bandas', [
        ['Bandas con más estrenos', 'Banda', 'Estrenos', array_map(static fn(array $b): array => $banda($b, (int) $b['MARCHAS']), $masEstreno), ''],
        ['Estrenos más grabados por otras bandas', 'Banda', 'Grabaciones',
            array_map(static fn(array $b): array => [...$banda($b, (int) $b['N']), 'por ' . $cuantas($b['BANDAS'], 'banda', 'bandas')], $bandaGrabada), 'Grabados'],
        ['Banda y compositor con más estrenos juntos', 'Banda', 'Estrenos',
            array_map(static fn(array $b): array => [...$banda($b, (int) $b['N']), [['autorId' => $b['ID_AUTOR'], 'nombre' => (string) $b['AUTOR']]]], $bandaAutor), 'Compositor'],
    ]],
    'marchas' => ['Marchas', [
        ['Marchas más grabadas', 'Marcha', 'Grabaciones', array_map(static fn(array $m): array => $marcha($m, (int) $m['GRABACIONES']), $masGrabada), 'Autor'],
        ['Marchas grabadas por más bandas', 'Marcha', 'Bandas', array_map(static fn(array $m): array => $marcha($m, (int) $m['N']), $marchaBandas), 'Autor'],
    ]],
    'hermandades' => ['Hermandades', [
        ['Hermandades con más marchas dedicadas', 'Hermandad', 'Marchas',
            array_map(static fn(array $d): array => [$d['NOMBRE'] . (trim((string) $d['LOCALIDAD']) !== '' ? ' (' . $d['LOCALIDAD'] . ')' : ''),
                Secciones::visible(Secciones::DEDICATORIAS) ? P::dedicatoriaPath($d['ID_DEDIC'], (string) $d['NOMBRE'], $d['LOCALIDAD']) : null, (int) $d['N']], $masDedica), ''],
        ['Estrenadas por su banda', 'Hermandad', 'Marchas',
            array_map(static fn(array $h): array => [$h['HERMANDAD'] . ' (' . $h['LOCALIDAD_NOMBRE'] . ')', $h['HREF'], (int) $h['N'],
                [['nombre' => $h['BANDA'], 'href' => S::buildDetailPath('banda', $h['ID_BANDA'], $h['BANDA'])]]], $suBanda), 'Banda'],
    ]],
];
foreach ($secciones as $id => [, $ts]) $secciones[$id][1] = array_filter($ts, static fn(array $t): bool => $t[3] !== []);
$secciones = array_filter($secciones, static fn(array $s): bool => $s[1] !== []);
$pestanas = array_map(static fn(array $s): string => $s[0], $secciones) + ($decadas !== [] ? ['por-ano' => 'Por año'] : []);
$activa = array_key_first($pestanas);
?>
<article class="ficha">
<?= V::capture('_cab_pagina', ['ruta' => [['Rankings', null]], 'titulo' => 'Rankings', 'registros' => 'de música procesional', 'pestanas' => $pestanas]) ?>

<?php foreach ($secciones as $id => [, $ts]): ?>
<section id="<?= $id ?>" class="seccion<?= $id === $activa ? ' activa' : '' ?>">
<?php foreach ($ts as [$h2, $rotulo, $cuenta, $filas, $sub]): ?>
    <h2><?= V::e($h2) ?></h2>
    <?= V::capture('_tabla_ranking', ['rotulo' => $rotulo, 'cuenta' => $cuenta, 'filas' => $filas, 'rotuloSub' => $sub, 'tope' => 10]) ?>
<?php endforeach; ?>
</section>
<?php endforeach; ?>
<?php if ($decadas !== []): ?>
<section id="por-ano" class="seccion<?= $activa === 'por-ano' ? ' activa' : '' ?>">
    <h2>Récords de cada año</h2>
<?php foreach ($decadas as $d => $lista): ?>
    <div class="prov" id="decada-<?= $d ?>">
        <h3><?= $d ?> - <?= $d + 9 ?> <span class="registros"><?= $num(array_sum(array_column($lista, 'N'))) ?></span></h3>
        <ul class="anios">
<?php foreach ($lista as $a): ?>
            <li><a href="<?= V::e(P::rankingsAnioPath($a['K'])) ?>"><?= (int) $a['K'] ?> <span class="cnt"><?= $num($a['N']) ?></span></a></li>
<?php endforeach; ?>
        </ul>
    </div>
<?php endforeach; ?>
</section>
<?php endif; ?>
<?php if (Secciones::visible(Secciones::ESTADO_CATALOGO)): ?>
<p class="mas"><a href="/estado-catalogo">Qué falta por documentar: estado del catálogo</a></p>
<?php endif; ?>
</article>
