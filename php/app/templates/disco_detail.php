<?php use App\View as V; use App\Slug as S; use App\Html as H;
/** @var array<string,mixed> $d @var string|null $url @var array<string,string> $enlaces */
$t = static fn($v): bool => !($v === null || $v === '' || $v === 0 || $v === 0.0 || $v === false);
$num = static fn($n): string => number_format((int) $n, 0, ',', '.');

$did = (int) $d['ID_DISCO'];
$anio = (int) ($d['FECHA_CD'] ?? 0);
$multi = (int) $d['DISCOS'] > 1;
$nP = (int) $d['marchasLength'];
$detalles = $d['D_DETALLES'] ?? $d['d_DETALLES'] ?? null;
$banda = $t($d['ID_BANDA'])
    ? '<a href="' . V::e(S::buildDetailPath('banda', $d['ID_BANDA'], (string) ($d['BANDA_COMPLETO'] ?: $d['BANDA_BREVE']))) . '">%s</a>' : null;
?>
<article class="ficha">
<?= V::capture('_ficha_cab', [
    'ruta' => [['Inicio', '/'], ['Discos', '/disco'], ...($anio > 1800 ? [[(string) $anio, null]] : []), ["D-$did", null]],
    'titulo' => (string) $d['NOMBRE_CD'], 'pestanas' => [],
]) ?>

<div class="disco">
    <div class="disco-portada"><?= H::cover(H::coverSrc($did), "Portada del disco '" . $d['NOMBRE_CD'] . "'", '', 260, false) ?></div>
    <dl class="datos" id="datos">
<?php if ($banda !== null): ?>
        <?= H::dato('Banda', sprintf($banda, V::e($d['BANDA_BREVE'])) . ($t($d['BANDA_LOC']) ? ', ' . V::e($d['BANDA_LOC']) : '')) ?>

<?php endif; ?>
<?php if ($anio > 1800): ?>
        <?= H::dato('Año grabación', (string) $anio) ?>

<?php endif; ?>
<?php if ($multi): ?>
        <?= H::dato('Volúmenes', (string) (int) $d['DISCOS']) ?>

<?php endif; ?>
        <?= H::dato('Número de pistas', $num($nP)) ?>

<?php if (!empty($enlaces)): ?>
        <?= H::dato('Escuchar', H::streaming($enlaces)) ?>

<?php endif; ?>
    </dl>
</div>

<?php if ($t($detalles)): ?>
<h2 id="notas">Notas</h2>
<p class="prosa"><?= str_replace(['&lt;br&gt;', '&lt;br/&gt;', '&lt;br /&gt;'], '<br>', V::e($detalles)) ?></p>
<?php endif; ?>

<h2 id="contenido">Marchas incluidas</h2>
<?php if ($nP >= 10): ?>
<?= H::filtro('pistas-table', 'Filtrar marchas') ?>
<?php endif; ?>
<table class="tabla num-1 con-inicio" id="pistas-table" data-sortable>
    <thead><tr>
<?php if ($multi): ?>
        <th scope="col" class="n pc" data-type="num">Volumen</th>
<?php endif; ?>
        <th scope="col" class="n n0" data-type="num">Pista</th>
        <th scope="col" class="p">Marcha</th>
        <th scope="col" class="s">Autor</th>
        <th scope="col" class="n n1" data-type="num">Año</th>
    </tr></thead>
    <tbody>
<?php foreach ($d['marchas'] as $m): ?>
        <tr>
<?php if ($multi): ?>
            <td class="n pc"><?= (int) $m['N_DISCO'] ?></td>
<?php endif; ?>
            <td class="n n0"<?= $multi ? ' data-v="' . ((int) $m['N_DISCO'] * 1000 + (int) $m['NUMEROMARCHA']) . '"' : '' ?>><?= (int) $m['NUMEROMARCHA'] ?><?php if ($multi): ?><span class="bajo mov">Vol. <?= (int) $m['N_DISCO'] ?></span><?php endif; ?></td>
            <td class="p"><a href="<?= V::e(S::buildDetailPath('marcha', $m['ID_MARCHA'], (string) $m['TITULO'])) ?>"><?= V::e($m['TITULO']) ?></a></td>
            <td class="s"><?= implode(', ', array_map(static fn(array $a): string => '<a href="' . V::e(S::buildDetailPath('autor', $a['autorId'], (string) $a['nombre'])) . '">' . V::e($a['nombre']) . '</a>', $m['AUTOR'])) ?></td>
            <td class="n n1"><?= H::anio($m['FECHA']) ?></td>
        </tr>
<?php endforeach; ?>
    </tbody>
</table>

<?php if ($banda !== null): ?>
<h2>Véase también</h2>
<p class="mas"><?= sprintf($banda, V::e('Ficha y discografía de ' . $d['BANDA_BREVE'])) ?></p>
<?php endif; ?>

<?= H::permalink($url) ?>

</article>
