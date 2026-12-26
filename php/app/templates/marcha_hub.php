<?php use App\View as V; use App\Slug as S; use App\Html as H; use App\Repo;
/** Hub de catálogo indexable (C1): año / estilo / provincia.
 *  @var string $crumb  @var string $sobre  @var string $nombre  el <h1>, en dos partes
 *  @var string $intro  @var array $result  @var int $page
 *  @var string $basePath  canónica del hub sin ?page
 *  @var list<array{href:string,label:string,cnt:?int}> $vease
 *  @var array<string,string> $criterios  el hub como filtros de /marcha ([] = sin buscador)
 *  @var ?array{autor:?array,estreno:?array,grabada:?array} $anuario  solo en el hub de año (N-08) */
$num = static fn($n): string => number_format((int) $n, 0, ',', '.');
$total = (int) $result['totalRows'];
$nPag = count($result['data']);
$tope = 30;
?>
<?= V::capture('_cab_pagina', ['ruta' => [['Marchas', '/marcha'], [$crumb, null]], 'sobre' => $sobre, 'titulo' => $nombre, 'registros' => $num($total) . ($total === 1 ? ' registro' : ' registros')]) ?>
<?php if ($criterios !== [] && $total > $tope): ?>
<div class="buscador buscador-hub">
    <form class="directa" action="/marcha" method="get" role="search" aria-label="<?= V::e('Buscar en ' . $crumb) ?>">
        <input class="campo" type="search" name="titulo" required placeholder="<?= V::e('Título en ' . $crumb) ?>" aria-label="<?= V::e('Título en ' . $crumb) ?>">
<?php foreach ($criterios as $k => $v): ?>
        <input type="hidden" name="<?= V::e($k) ?>" value="<?= V::e($v) ?>">
<?php endforeach; ?>
        <button class="boton" type="submit">Buscar</button>
    </form>
</div>
<?php endif; ?>
<p class="prosa"><?= V::e($intro) ?></p>

<?php if (!empty($anuario)): ?>
<h2>Resumen del año</h2>
<dl class="datos">
<?php if ($anuario['autor']): $a = $anuario['autor']; ?>
    <?= H::dato('Compositor con más marchas', '<a href="' . V::e(S::buildDetailPath('autor', $a['ID_AUTOR'], (string) $a['AUTOR'])) . '">' . V::e($a['AUTOR']) . '</a>', $num($a['MARCHAS']) . ' marchas') ?>

<?php endif; ?>
<?php if ($anuario['estreno']): $e = $anuario['estreno']; ?>
    <?= H::dato('Banda con más estrenos', '<a href="' . V::e(S::buildDetailPath('banda', $e['ID_BANDA'], (string) $e['BANDA'])) . '">' . V::e($e['BANDA']) . '</a>', $num($e['MARCHAS']) . ((int) $e['MARCHAS'] === 1 ? ' estreno' : ' estrenos')) ?>

<?php endif; ?>
<?php if ($anuario['grabada']): $g = $anuario['grabada']; ?>
    <?= H::dato('Marcha más grabada', '<a href="' . V::e(S::buildDetailPath('marcha', $g['ID_MARCHA'], (string) $g['TITULO'])) . '">' . V::e($g['TITULO']) . '</a>', $num($g['GRABACIONES']) . ((int) $g['GRABACIONES'] === 1 ? ' grabación' : ' grabaciones')) ?>

<?php endif; ?>
</dl>
<h2>Marchas</h2>
<?php endif; ?>

<section class="resultados" aria-label="Marchas">
    <?= V::capture('_tabla_marchas', ['filas' => $result['data'], 'columnas' => ['autor', 'anio', 'dedicatoria', 'localidad'],
        'tope' => $tope, 'topeRotulo' => $total > $nPag ? "Ver las $nPag de esta página" : '']) ?>
    <?= H::paginador($page, $total, Repo::HUB_PAGE_SIZE, $basePath, [], []) ?>
</section>

<?= V::capture('_vease', ['vease' => $vease]) ?>
