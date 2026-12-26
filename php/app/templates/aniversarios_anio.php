<?php use App\View as V; use App\Pages as P;
/** Marchas que cumplen aniversario redondo en un año (N-09): una pestaña por
 *  aniversario.
 *  @var string $h1  @var string $anio
 *  @var list<array{ANIOS:int,ANIO_COMPUESTO:int,result:array}> $tramos
 *  @var list<array{href:string,label:string,cnt:?int}> $vease */
$num = static fn($n): string => number_format((int) $n, 0, ',', '.');
$pestanas = [];
foreach ($tramos as $t) $pestanas['cumplen-' . $t['ANIOS']] = $t['ANIOS'] . ' años (' . $num($t['result']['totalRows']) . ')';
?>
<article class="ficha">
<?= V::capture('_cab_pagina', ['ruta' => [['Aniversarios', null], [$anio, null]], 'titulo' => $h1, 'pestanas' => $pestanas]) ?>

<?php foreach ($tramos as $i => $t):
    $result = $t['result'];
    $total = (int) $result['totalRows']; ?>
<section id="cumplen-<?= $t['ANIOS'] ?>" class="seccion<?= $i === 0 ? ' activa' : '' ?>">
    <h2><?= $t['ANIOS'] % 100 === 0 ? 'Centenario' : $t['ANIOS'] . ' años' ?> <span class="registros">compuestas en <?= $t['ANIO_COMPUESTO'] ?></span></h2>
    <?= V::capture('_tabla_marchas', ['filas' => $result['data'], 'columnas' => ['autor', 'dedicatoria', 'localidad']]) ?>
<?php if ($total > (int) $result['rowsReturned']): ?>
    <p class="mas"><a href="<?= V::e(P::anioHubPath($t['ANIO_COMPUESTO'])) ?>">Ver las <?= $num($total) ?> marchas de <?= $t['ANIO_COMPUESTO'] ?></a></p>
<?php endif; ?>
</section>
<?php endforeach; ?>

<?php if ($vease !== []): ?>
<h2>Otros años</h2>
<p class="mas"><?php foreach ($vease as $vs): ?><a href="<?= V::e($vs['href']) ?>"><?= V::e($vs['label']) ?></a><?php endforeach; ?></p>
<?php endif; ?>
</article>
