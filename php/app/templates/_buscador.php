<?php use App\View as V; use App\Html as H;
/** Cabecera común de los listados: título, pestañas Directa / Por criterios y
 *  filtros. En escritorio los filtros van siempre debajo de «Directa»; en móvil
 *  tienen su propia pestaña.
 *
 *  @var string $titulo  @var int $total  @var string $ruta
 *  @var ?array{0:string,1:string} $unidad  opcional: qué cuenta $total (singular, plural)
 *  @var string $campo  nombre del parámetro de la búsqueda directa
 *  @var string $rotulo  qué se escribe en ella
 *  @var array<string,string> $criteria
 *  @var string $criterios  HTML de los campos de «Por criterios» ('' = sin pestaña)
 *  @var bool $enCriterios  la búsqueda actual usa campos que solo están ahí
 *  @var string $facetas   HTML de _facetas ('' = sin filtros)
 *  @var list<array{0:string,1:string,2:string}> $activos  [rótulo, valor, href sin ese filtro] */
$unidad ??= ['registro', 'registros'];
$pestanas = ['directa' => 'Directa'] + ($criterios !== '' ? ['criterios' => 'Por criterios'] : []) + ($facetas !== '' ? ['filtros' => 'Filtros'] : []);
$activa = $enCriterios && $criterios !== '' ? 'criterios' : 'directa';
$panel = static fn(string $id): string => 'id="' . $id . '" class="seccion seccion-' . $id . ($id === $activa ? ' activa' : '') . '"';
?>
<?= V::capture('_cab_pagina', ['ruta' => [[$titulo, null]], 'titulo' => $titulo, 'registros' => number_format($total, 0, ',', '.') . ' ' . $unidad[$total === 1 ? 0 : 1], 'banda' => false]) ?>
<?php if (count($pestanas) > 1): ?>
<?= H::pestanas($pestanas, $activa, 'Formas de buscar') ?>
<?php endif; ?>
<div class="buscador<?= $criterios === '' ? ' sin-criterios' : '' ?>">
    <section <?= $panel('directa') ?> aria-label="Búsqueda directa">
        <form class="directa" action="<?= $ruta ?>" method="get" role="search" aria-label="<?= V::e('Buscar en ' . mb_strtolower($titulo, 'UTF-8')) ?>">
            <input class="campo" type="search" name="<?= $campo ?>" value="<?= V::e($criteria[$campo] ?? '') ?>" placeholder="<?= V::e($rotulo) ?>" aria-label="<?= V::e($rotulo) ?>">
<?php foreach ($criteria as $k => $v): if ($k === $campo || trim((string) $v) === '') continue; ?>
            <input type="hidden" name="<?= V::e($k) ?>" value="<?= V::e((string) $v) ?>">
<?php endforeach; ?>
            <button class="boton" type="submit">Buscar</button>
        </form>
    </section>
<?php if ($facetas !== ''): ?>
    <section <?= $panel('filtros') ?> aria-label="Filtros">
<?= $facetas ?>
    </section>
<?php endif; ?>
<?php if ($criterios !== ''): ?>
    <section <?= $panel('criterios') ?> aria-label="Búsqueda por criterios">
        <form action="<?= $ruta ?>" method="get" role="search" aria-label="Búsqueda por criterios">
            <div class="criterios">
<?= $criterios ?>
            </div>
            <div class="criterios-pie"><button class="boton" type="submit">Buscar</button><a class="boton boton-2" href="<?= $ruta ?>">Nueva búsqueda</a></div>
        </form>
    </section>
<?php endif; ?>
</div>
<?php if ($activos !== []): ?>
<p class="activos"><span>Filtros activos</span>
<?php foreach ($activos as [$k, $v, $href]): ?>
    <a rel="nofollow" href="<?= V::e($href) ?>" aria-label="<?= V::e("Quitar el filtro $k: $v") ?>"><?= V::e($k) ?>: <strong><?= V::e($v) ?></strong> <span aria-hidden="true">×</span></a>
<?php endforeach; ?>
    <a class="limpiar" href="<?= $ruta ?>">Limpiar filtros</a>
</p>
<?php endif; ?>
