<?php use App\View as V; use App\Slug as S; use App\Pages as P; use App\Secciones;
/** @var list<array<string,mixed>> $masAutor, $masDedica, $masEstreno, $masGrabada
 *  @var list<array{K:int,N:int}> $anios  más reciente primero */
$num = static fn($n): string => number_format((int) $n, 0, ',', '.');
$decadas = [];
foreach ($anios as $a) $decadas[intdiv((int) $a['K'], 10) * 10][] = $a;
krsort($decadas);

$tablas = [
    'compositores' => ['Compositores', 'Compositores con más marchas', 'Compositor', 'Marchas',
        array_map(static fn(array $a): array => [(string) $a['AUTOR'], S::buildDetailPath('autor', $a['ID_AUTOR'], (string) $a['AUTOR']), (int) $a['MARCHAS']], $masAutor)],
    'bandas' => ['Bandas', 'Bandas con más estrenos', 'Banda', 'Estrenos',
        array_map(static fn(array $e): array => [(string) $e['BANDA'], S::buildDetailPath('banda', $e['ID_BANDA'], (string) $e['BANDA']), (int) $e['MARCHAS']], $masEstreno)],
    'marchas' => ['Marchas', 'Marchas más grabadas', 'Marcha', 'Grabaciones',
        array_map(static fn(array $g): array => [(string) $g['TITULO'], S::buildDetailPath('marcha', $g['ID_MARCHA'], (string) $g['TITULO']), (int) $g['GRABACIONES'], $g['AUTOR']], $masGrabada)],
    'hermandades' => ['Hermandades', 'Hermandades con más marchas dedicadas', 'Hermandad', 'Marchas',
        array_map(static fn(array $d): array => [$d['NOMBRE'] . (trim((string) $d['LOCALIDAD']) !== '' ? ' (' . $d['LOCALIDAD'] . ')' : ''),
            Secciones::visible(Secciones::DEDICATORIAS) ? P::dedicatoriaPath($d['ID_DEDIC'], (string) $d['NOMBRE'], $d['LOCALIDAD']) : null, (int) $d['N']], $masDedica)],
];
$tablas = array_filter($tablas, static fn(array $t): bool => $t[4] !== []);
$pestanas = array_map(static fn(array $t): string => $t[0], $tablas) + ($decadas !== [] ? ['por-ano' => 'Por año'] : []);
$activa = array_key_first($pestanas);
?>
<article class="ficha">
<?= V::capture('_cab_pagina', ['ruta' => [['Rankings', null]], 'titulo' => 'Rankings', 'registros' => 'de música procesional', 'pestanas' => $pestanas]) ?>

<?php foreach ($tablas as $id => [, $h2, $rotulo, $cuenta, $filas]): ?>
<section id="<?= $id ?>" class="seccion<?= $id === $activa ? ' activa' : '' ?>">
    <h2><?= V::e($h2) ?></h2>
    <?= V::capture('_tabla_ranking', ['rotulo' => $rotulo, 'cuenta' => $cuenta, 'filas' => $filas]) ?>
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
