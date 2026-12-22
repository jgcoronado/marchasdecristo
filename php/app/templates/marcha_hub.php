<?php use App\View as V; use App\Slug as S; use App\Html as H; use App\Repo;
/** Hub de catálogo indexable (C1): año / estilo / provincia.
 *  @var string $h1  @var string $intro  @var array $result  @var int $page
 *  @var string $basePath  canónica del hub sin ?page
 *  @var list<array{href:string,label:string,cnt:?int}> $vease
 *  @var ?array{autor:?array,estreno:?array,grabada:?array} $anuario  solo en el hub de año (N-08) */
$num = static fn($n): string => number_format((int) $n, 0, ',', '.');
$total = (int) $result['totalRows'];
?>
<div class="cab-lista">
    <nav class="ruta" aria-label="Ruta"><a href="/">Inicio</a> › <a href="/marcha">Marchas</a> › <?= V::e($h1) ?></nav>
    <h1><?= V::e($h1) ?> <span class="registros"><?= $num($total) ?> <?= $total === 1 ? 'registro' : 'registros' ?></span></h1>
</div>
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
    <?= V::capture('_tabla_marchas', ['filas' => $result['data'], 'columnas' => ['autor', 'anio', 'dedicatoria', 'localidad']]) ?>
    <?= H::paginador($page, $total, Repo::HUB_PAGE_SIZE, $basePath, [], []) ?>
</section>

<?php if ($vease !== []): ?>
<h2>Véase también</h2>
<table class="tabla num-1">
    <thead><tr><th scope="col" class="p">Listado</th><th scope="col" class="n n1">Marchas</th></tr></thead>
    <tbody>
<?php foreach ($vease as $vs): ?>
        <tr><td class="p"><a href="<?= V::e($vs['href']) ?>"><?= V::e($vs['label']) ?></a></td><td class="n n1"><?= $vs['cnt'] !== null ? $num($vs['cnt']) : '' ?></td></tr>
<?php endforeach; ?>
    </tbody>
</table>
<?php endif; ?>
