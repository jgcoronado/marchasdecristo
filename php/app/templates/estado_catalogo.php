<?php use App\View as V; use App\Slug as S; use App\Html as H;
/** @var array{total:int,conAudio:int,pct:float} $global
 *  @var list<array{K:int,TOTAL:int,CON_AUDIO:int,PCT:float}> $porAnio
 *  @var list<array{ID_BANDA:int,BANDA:string,TOTAL:int,CON_AUDIO:int,PCT:float}> $porBanda */
$num = static fn($n): string => number_format((int) $n, 0, ',', '.');
$pct = static fn(float $p): string => number_format($p, 1, ',', '.') . ' %';

/** @param list<array{0:string,1:string,2:int,3:int,4:float}> $filas [nombre, href, total, con audio, %] */
$tabla = static function (string $id, string $rotulo, bool $numerica, array $filas) use ($num, $pct): void { ?>
    <table class="tabla num-2 num-ancho2" id="<?= $id ?>" data-sortable<?= $numerica ? '' : ' data-tope="30"' ?>>
        <thead><tr>
            <th scope="col" class="p"<?= $numerica ? ' data-type="num"' : '' ?>><?= $rotulo ?></th>
            <th scope="col" class="n pc" data-type="num">Con audio</th>
            <th scope="col" class="n n1" data-type="num">Marchas</th>
            <th scope="col" class="n n2" data-type="num">Con audio<span class="pc"> (%)</span></th>
        </tr></thead>
        <tbody>
<?php foreach ($filas as [$nombre, $href, $total, $con, $p]): ?>
            <tr>
                <td class="p"><a href="<?= V::e($href) ?>"><?= V::e($nombre) ?></a></td>
                <td class="n pc" data-v="<?= $con ?>"><?= $num($con) ?></td>
                <td class="n n1" data-v="<?= $total ?>"><?= $num($total) ?></td>
                <td class="n n2" data-v="<?= $p ?>"><?= $pct($p) ?><span class="nota mov"><?= $num($con) ?></span></td>
            </tr>
<?php endforeach; ?>
        </tbody>
    </table>
<?php };
$pestanas = ($porAnio !== [] ? ['por-anio' => 'Por año'] : []) + ($porBanda !== [] ? ['por-banda' => 'Por banda'] : []);
$activa = array_key_first($pestanas);
?>
<article class="ficha">
<?= V::capture('_cab_pagina', ['ruta' => [['Estado del catálogo', null]], 'titulo' => 'Estado del catálogo']) ?>

<p class="prosa">Cuántas marchas se pueden escuchar ya desde su ficha, en YouTube o en una plataforma de streaming, y
    cuántas faltan por enlazar.</p>
<dl class="datos" id="datos">
    <?= H::dato('Con audio', $pct($global['pct']), $num($global['conAudio']) . ' de ' . $num($global['total']) . ' marchas') ?>

    <?= H::dato('Sin audio', $num($global['total'] - $global['conAudio']) . ' marchas') ?>

</dl>

<?php if (count($pestanas) > 1): ?>
<div class="pests-suelta"><?= H::pestanas($pestanas, (string) $activa, 'Cobertura') ?></div>
<?php endif; ?>
<?php if ($porAnio !== []): ?>
<section id="por-anio" class="seccion activa">
    <h2>Por año <span class="registros"><?= $num(count($porAnio)) ?> años</span></h2>
<?php $tabla('anio-table', 'Año', true, array_map(static fn(array $a): array => [(string) $a['K'], '/marcha/ano/' . $a['K'], $a['TOTAL'], $a['CON_AUDIO'], $a['PCT']], $porAnio)); ?>
</section>
<?php endif; ?>
<?php if ($porBanda !== []): ?>
<section id="por-banda" class="seccion<?= $activa === 'por-banda' ? ' activa' : '' ?>">
    <h2>Por banda <span class="registros">las de 3 o más estrenos</span></h2>
<?php if (count($porBanda) >= 8): ?>
    <?= H::filtro('banda-table', 'Filtrar bandas') ?>
<?php endif; ?>
<?php $tabla('banda-table', 'Banda', false, array_map(static fn(array $b): array => [(string) $b['BANDA'], S::buildDetailPath('banda', $b['ID_BANDA'], (string) $b['BANDA']), $b['TOTAL'], $b['CON_AUDIO'], $b['PCT']], $porBanda)); ?>
</section>
<?php endif; ?>
</article>
