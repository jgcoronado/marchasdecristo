<?php use App\View as V; use App\Slug as S; use App\AcompSerie as A;
/** Un paso con su serie de bandas. Lo comparten la página de localidad y la
 *  búsqueda (que además dice el municipio).
 *  @var string $hermandad  @var string $paso  @var list<array> $serie  de AcompSerie
 *  @var string $id  id del bloque ('' = sin id)
 *  @var ?array{0:string,1:string,2:string} $lugar  [municipio, provincia, href] o null */
?>
<article class="acomp"<?= $id !== '' ? ' id="' . V::e($id) . '"' : '' ?>>
    <header class="acomp-cab">
        <h3><?= $lugar !== null ? '<a href="' . V::e($lugar[2]) . '">' . V::e($hermandad) . '</a>' : V::e($hermandad) ?></h3>
<?php if ($lugar !== null): ?>
        <p class="acomp-lugar"><?= V::e($lugar[0] . ($lugar[1] !== $lugar[0] ? ' (' . $lugar[1] . ')' : '')) ?></p>
<?php endif; ?>
        <p class="acomp-paso"><?= V::e($paso) ?></p>
    </header>
    <ol class="acomp-serie">
<?php foreach ($serie as $f): ?>
        <li data-ini="<?= $f['ini'] ?>" data-fin="<?= $f['fin'] ?>"<?= $f['tipo'] !== 'bandas' ? ' class="hueco"' : ($f['vigente'] ? ' class="vig"' : '') ?>><span class="anio"><?= V::e(A::anios($f['ini'], $f['fin'])) ?></span><span><?php
        if ($f['tipo'] === 'sin-registro') echo 'sin registro';
        elseif ($f['tipo'] === 'sin-procesiones') echo 'sin procesiones';
        else foreach ($f['lineas'] as $l): ?><span class="linea"><?= $l['tramo'] !== null ? V::e($l['tramo']) . ' ' : '' ?><a href="<?= V::e(S::buildDetailPath('banda', $l['idBanda'], $l['banda'])) ?>"><?= V::e($l['banda']) ?></a></span><?php endforeach; ?></span></li>
<?php endforeach; ?>
    </ol>
</article>
