<?php use App\View as V;
/** «Véase también»: listados relacionados, con su recuento si lo tienen.
 *  @var list<array{href:string,label:string,cnt:?int}> $vease */
if ($vease === []) return;
?>
<h2>Véase también</h2>
<table class="tabla num-1">
    <thead><tr><th scope="col" class="p">Listado</th><th scope="col" class="n n1">Marchas</th></tr></thead>
    <tbody>
<?php foreach ($vease as $vs): ?>
        <tr><td class="p"><a href="<?= V::e($vs['href']) ?>"><?= V::e($vs['label']) ?></a></td><td class="n n1"><?= $vs['cnt'] !== null ? number_format($vs['cnt'], 0, ',', '.') : '' ?></td></tr>
<?php endforeach; ?>
    </tbody>
</table>
