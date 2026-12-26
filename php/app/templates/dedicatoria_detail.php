<?php use App\View as V; use App\Html as H;
/** @var array{ID_DEDIC:int,NOMBRE:string,LOCALIDAD:string,PROVINCIA:?string,SLUG_KEY:string,marchas:list<array<string,mixed>>,N:int} $d
 *  @var string $url */
$t = static fn($v): bool => !($v === null || $v === '' || $v === 0 || $v === 0.0 || $v === false);
$num = static fn($n): string => number_format((int) $n, 0, ',', '.');

$did = (int) $d['ID_DEDIC'];
$loc = trim((string) $d['LOCALIDAD']);
$prov = trim((string) ($d['PROVINCIA'] ?? ''));
$nM = (int) $d['N'];
$conAudio = 0;
foreach ($d['marchas'] as $m) { if (!empty($m['TIENE_RRSS'])) $conAudio++; }
// La misma letra que en el índice (SLUG_KEY: sin artículo ni prefijo).
$letra = strtoupper(substr((string) $d['SLUG_KEY'], 0, 1));
if ($letra < 'A' || $letra > 'Z') $letra = '';

?>
<article class="ficha">
<?= V::capture('_cab_pagina', [
    'ruta' => [['Dedicatorias', '/dedicatorias'], ...($letra !== '' ? [[$letra, "/dedicatorias#letra-$letra"]] : []), ["D-$did", null]],
    'sobre' => 'Marchas dedicadas a', 'titulo' => (string) $d['NOMBRE'],
]) ?>

<dl class="datos">
<?php if ($loc !== ''): ?>
    <?= H::dato('Localidad', V::e($loc)) ?>

<?php endif; ?>
<?php if ($prov !== ''): ?>
    <?= H::dato('Provincia', '<a href="/marcha?provincia=' . V::e(rawurlencode($prov)) . '">' . V::e($prov) . '</a>') ?>

<?php endif; ?>
    <?= H::dato('Marchas dedicadas', $num($nM)) ?>

<?php if ($conAudio > 0): ?>
    <?= H::dato('Se pueden escuchar', $num($conAudio) . ' (' . (int) round($conAudio / $nM * 100) . ' %)') ?>

<?php endif; ?>
</dl>

<h2>Marchas dedicadas</h2>
<?php if ($nM >= 10): ?>
<?= H::filtro('ded-table', 'Filtrar marchas') ?>
<?php endif; ?>
<?php /* Sin la columna de dedicatoria: es la de la página. */ ?>
<?= V::capture('_tabla_marchas', ['filas' => $d['marchas'], 'columnas' => ['autor', 'banda', 'anio'], 'id' => 'ded-table', 'ordenaJs' => true]) ?>

<h2>Véase también</h2>
<p class="mas"><a href="/dedicatorias">Índice de dedicatorias</a><?php if ($prov !== ''): ?><a href="/marcha?provincia=<?= V::e(rawurlencode($prov)) ?>">Marchas de la provincia de <?= V::e($prov) ?></a><?php endif; ?></p>

<?= H::permalink($url, 'Marchas dedicadas a ' . $d['NOMBRE']) ?>

</article>
