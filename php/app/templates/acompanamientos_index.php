<?php use App\View as V;
/** Índice de acompañamientos: provincias y, en cada una, sus municipios con la
 *  capital primero (ver Pages::acompPorProvincia). Todos los municipios son
 *  enlaces en el HTML; en móvil acompanamientos.js pliega las listas largas.
 *  @var string $h1  @var int $registros  @var array<string,string> $criteria
 *  @var array<string,list<array{localidad:string,nombre:string,slug:string,n:int,principal:bool}>> $grupos */
$num = static fn(int $n): string => number_format($n, 0, ',', '.');
?>
<?= V::capture('_acomp_buscador', ['h1' => $h1, 'total' => $registros, 'unidad' => ['registro', 'registros'], 'criteria' => $criteria, 'grupos' => $grupos]) ?>
<section class="resultados" aria-label="Municipios">
    <p>Qué banda ha acompañado cada año a cada paso de Cristo, por provincias y municipios.</p>
<?php if ($grupos === []): ?>
    <p>Todavía no hay acompañamientos registrados.</p>
<?php endif; ?>
<?php foreach ($grupos as $provincia => $localidades): ?>
    <div class="prov">
        <h2><?= V::e((string) $provincia) ?> <span class="registros"><?= $num((int) array_sum(array_column($localidades, 'n'))) ?></span></h2>
        <ul data-municipios>
<?php foreach ($localidades as $l): ?>
            <li<?= $l['principal'] ? ' class="principal"' : '' ?>><a href="/acompanamientos/<?= V::e($l['slug']) ?>"><?= V::e($l['nombre']) ?> <span class="cnt"><?= $num($l['n']) ?></span></a></li>
<?php endforeach; ?>
        </ul>
    </div>
<?php endforeach; ?>
</section>
<script src="/assets/acompanamientos.js?v=<?= (int) @filemtime(PUBLIC_DIR . '/assets/acompanamientos.js') ?>" defer></script>
