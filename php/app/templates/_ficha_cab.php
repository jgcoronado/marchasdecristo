<?php use App\View as V; use App\Html as H;
/** Cabecera de una ficha: ruta, título y pestañas sobre la banda de color.
 *  @var list<array{0:string,1:?string}> $ruta  [texto, href|null]
 *  @var string $titulo
 *  @var array<string,string> $pestanas  [id => rótulo]; con menos de dos no hay barra */
?>
<div class="ficha-cab">
    <nav class="ruta" aria-label="Ruta"><?php foreach ($ruta as $i => [$texto, $href]): ?><?= $i > 0 ? ' › ' : '' ?><?php if ($href !== null): ?><a href="<?= V::e($href) ?>"><?= V::e($texto) ?></a><?php else: ?><?= V::e($texto) ?><?php endif; ?><?php endforeach; ?></nav>
    <h1><?= V::e($titulo) ?></h1>
<?php if (count($pestanas) > 1): ?>
    <?= H::pestanas($pestanas, (string) array_key_first($pestanas)) ?>
<?php endif; ?>
</div>
