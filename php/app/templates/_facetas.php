<?php use App\View as V;
/** Filtros de un listado: una fila por criterio y sus valores con recuento.
 *  @var list<array{0:string,1:list<array{0:string,1:int,2:bool,3:string}>}> $grupos
 *       [rótulo, [[texto, recuento, activo, href], …]] */
?>
<?php foreach ($grupos as [$rotulo, $opciones]): if ($opciones === []) continue; ?>
<div class="faceta">
    <p class="faceta-t"><?= V::e($rotulo) ?></p>
    <div class="faceta-ops">
<?php foreach ($opciones as [$texto, $n, $activo, $href]): ?>
        <a rel="nofollow" href="<?= V::e($href) ?>"<?= $activo ? ' class="activa" aria-label="Quitar el filtro ' . V::e($rotulo . ': ' . $texto) . '"' : '' ?>><?= V::e($texto) ?> <span class="cnt"><?= $activo ? '×' : number_format($n, 0, ',', '.') ?></span></a>
<?php endforeach; ?>
    </div>
</div>
<?php endforeach; ?>
