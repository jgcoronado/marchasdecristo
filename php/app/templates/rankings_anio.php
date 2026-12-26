<?php use App\View as V; use App\Slug as S;
/** Récords de un año concreto (N-07): drill-down de /rankings.
 *  @var string $h1  @var string $anio
 *  @var list<array<string,mixed>> $masAutor, $masEstreno, $masGrabada
 *  @var list<array{href:string,label:string,cnt:?int}> $vease */
$tablas = [
    'compositores' => ['Compositores', "Compositores de $anio", 'Compositor', 'Marchas',
        array_map(static fn(array $a): array => [(string) $a['AUTOR'], S::buildDetailPath('autor', $a['ID_AUTOR'], (string) $a['AUTOR']), (int) $a['MARCHAS']], $masAutor)],
    'bandas' => ['Bandas', "Bandas que más estrenaron en $anio", 'Banda', 'Estrenos',
        array_map(static fn(array $e): array => [(string) $e['BANDA'], S::buildDetailPath('banda', $e['ID_BANDA'], (string) $e['BANDA']), (int) $e['MARCHAS']], $masEstreno)],
    'marchas' => ['Marchas', "Marchas de $anio más grabadas", 'Marcha', 'Grabaciones',
        array_map(static fn(array $g): array => [(string) $g['TITULO'], S::buildDetailPath('marcha', $g['ID_MARCHA'], (string) $g['TITULO']), (int) $g['GRABACIONES'], $g['AUTOR']], $masGrabada)],
];
$tablas = array_filter($tablas, static fn(array $t): bool => $t[4] !== []);
$pestanas = array_map(static fn(array $t): string => $t[0], $tablas);
$activa = array_key_first($pestanas);
?>
<article class="ficha">
<?= V::capture('_cab_pagina', ['ruta' => [['Rankings', '/rankings'], [$anio, null]], 'titulo' => $h1, 'pestanas' => $pestanas]) ?>

<?php if ($tablas === []): ?>
<p>No hay datos suficientes de <?= V::e($anio) ?> para calcular rankings todavía.</p>
<?php endif; ?>
<?php foreach ($tablas as $id => [, $h2, $rotulo, $cuenta, $filas]): ?>
<section id="<?= $id ?>" class="seccion<?= $id === $activa ? ' activa' : '' ?>">
    <h2><?= V::e($h2) ?></h2>
    <?= V::capture('_tabla_ranking', ['rotulo' => $rotulo, 'cuenta' => $cuenta, 'filas' => $filas]) ?>
</section>
<?php endforeach; ?>

<?= V::capture('_vease', ['vease' => $vease]) ?>
</article>
