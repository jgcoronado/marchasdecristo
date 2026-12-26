<?php use App\View as V; use App\Slug as S; use App\Html as H;
/** @var array<string,mixed> $a @var string $fullName @var string|null $url @var int|null $pm */
$t = static fn($v): bool => !($v === null || $v === '' || $v === 0 || $v === 0.0 || $v === false);
$num = static fn($n): string => number_format((int) $n, 0, ',', '.');

$aid = (int) $a['ID_AUTOR'];
$ap = trim((string) ($a['APELLIDOS'] ?? ''));
$nac = (int) ($a['F_NAC'] ?? 0);
$def = (int) ($a['F_DEF'] ?? 0);
$letra = $ap !== '' ? mb_strtoupper(mb_substr($ap, 0, 1)) : '';
$nM = (int) $a['marchasLength'];
$nG = (int) $a['N_GRAB_TOTAL'];
$ppal = $a['BANDA_PPAL'] ?? null;
$destino = $a['DESTINO'];
$nD = count($destino);

$pestanas = ['datos' => 'Datos', 'obra' => 'Marchas (' . $num($nM) . ')'];
if ($nD > 0) $pestanas['destino'] = "Destino ($nD)";

/** @param list<array{LOCALIDAD:string,PROVINCIA:string,N:int}> $filas */
$tablaDestino = static function (array $filas, bool $ordena) use ($num): void { ?>
    <table class="tabla num-1"<?= $ordena ? ' data-sortable' : '' ?>>
        <thead><tr><th scope="col" class="p">Municipio</th><th scope="col" class="s">Provincia</th><th scope="col" class="n n1" data-type="num">Marchas</th></tr></thead>
        <tbody>
<?php foreach ($filas as $f): ?>
            <tr><td class="p"><?= V::e($f['LOCALIDAD']) ?></td><td class="s"><?= V::e($f['PROVINCIA']) ?></td><td class="n n1"><?= $num($f['N']) ?></td></tr>
<?php endforeach; ?>
        </tbody>
    </table>
<?php };
?>
<article class="ficha">
<?= V::capture('_ficha_cab', [
    'ruta' => [['Inicio', '/'], ['Compositores', '/autor'], ...($letra !== '' ? [[$letra, null]] : []), ["A-$aid", null]],
    'titulo' => $fullName, 'pestanas' => $pestanas,
]) ?>

<section id="datos" class="seccion activa<?= $nD > 0 ? ' dos' : '' ?>" aria-label="Datos">
    <div>
    <dl class="datos">
<?php if ($t($a['NOMBRE_ART'])): ?>
        <?= H::dato('Nombre artístico', V::e($a['NOMBRE_ART'])) ?>

<?php endif; ?>
<?php if ($nac > 1000 || $t($a['LUGAR_NAC'])): ?>
        <?= H::dato('Nacimiento', V::e(implode(', ', array_filter([trim((string) ($a['LUGAR_NAC'] ?? '')), $nac > 1000 ? (string) $nac : ''])))) ?>

<?php endif; ?>
<?php if ($def > 1000): ?>
        <?= H::dato('Fallecimiento', (string) $def) ?>

<?php endif; ?>
<?php if ((int) $a['ACT_DESDE'] > 0): ?>
        <?= H::dato('Actividad', $a['ACT_DESDE'] === $a['ACT_HASTA'] ? (string) $a['ACT_DESDE'] : $a['ACT_DESDE'] . ' - ' . $a['ACT_HASTA']) ?>

<?php endif; ?>
        <?= H::dato('Marchas', $num($nM)) ?>

<?php if ($nG > 0): ?>
        <?= H::dato('Grabaciones de su obra', $num($nG)) ?>

<?php endif; ?>
<?php if ($ppal && (int) $ppal['N'] > 1): ?>
        <?= H::dato('Banda principal', '<a href="' . V::e(S::buildDetailPath('banda', $ppal['ID_BANDA'], (string) $ppal['NOMBRE_BREVE'])) . '">' . V::e($ppal['NOMBRE_BREVE']) . '</a>'
            . ($t($ppal['LOCALIDAD']) ? ', ' . V::e($ppal['LOCALIDAD']) : ''), $num($ppal['N']) . ' estrenos') ?>

<?php endif; ?>
<?php if (!empty($pm)): ?>
        <?= H::dato('Para banda de música', '<a href="https://www.patrimoniomusical.com/bd-autor-' . (int) $pm . '" target="_blank" rel="noopener">Ver ficha en Patrimonio Musical</a>') ?>

<?php endif; ?>
    </dl>
<?php if ($t($a['BIO'])): ?>
    <h2 id="bio">Biografía</h2>
    <p class="prosa"><?= str_replace(['&lt;br&gt;', '&lt;br/&gt;', '&lt;br /&gt;'], '<br>', V::e($a['BIO'])) ?></p>
<?php endif; ?>
    </div>
<?php if ($nD > 0): ?>
    <div class="pc">
    <h2>Destino de sus marchas</h2>
<?php $tablaDestino(array_slice($destino, 0, 8), false); ?>
<?php if ($nD > 8): ?>
    <p class="mas"><a href="#destino">Ver los <?= $nD ?> municipios</a></p>
<?php endif; ?>
    </div>
<?php endif; ?>
</section>

<section id="obra" class="seccion" aria-label="Marchas">
    <h2 class="seccion-t">Marchas</h2>
<?php if ($nM >= 10): ?>
    <?= H::filtro('obra-table', 'Filtrar marchas') ?>
<?php endif; ?>
    <?= V::capture('_tabla_marchas', ['filas' => $a['marchas'], 'columnas' => ['dedicatoria', 'banda', 'anio'], 'id' => 'obra-table', 'ordenaJs' => true]) ?>
</section>

<?php if ($nD > 0): ?>
<section id="destino" class="seccion" aria-label="Destino">
    <h2 class="seccion-t">Destino de sus marchas</h2>
<?php $tablaDestino($destino, true); ?>
</section>
<?php endif; ?>

<?= H::permalink($url, $fullName) ?>

</article>
