<?php use App\View as V; use App\Slug as S; use App\Html as H;
/** @var array<string,string> $criteria @var array $result @var int $page @var int $limit
 *  @var array{provincia:list<array>} $facets */
$val = static fn(string $k): string => V::e($criteria[$k] ?? '');
$c = static fn(string $k): string => trim((string) ($criteria[$k] ?? ''));
$total = (int) $result['totalRows'];
$href = static function (array $over) use ($criteria): string {
    $q = array_filter(array_merge($criteria, $over), static fn($x) => $x !== '' && $x !== null);
    unset($q['page']);
    return '/banda' . ($q !== [] ? '?' . http_build_query($q) : '');
};
/** «1980», «1992 - 2008»; con extinción y sin fundación conocida, «s/f - 2008». */
$fechas = static function ($fund, $ext): string {
    $f = (int) $fund > 1800 ? (string) (int) $fund : '';
    $e = (int) $ext > 1800 ? (string) (int) $ext : '';
    return $e !== '' ? ($f !== '' ? $f : 's/f') . ' - ' . $e : $f;
};
$lugar = static fn($loc, $prov): string => $loc ? $loc . ($prov && $prov !== $loc ? " ($prov)" : '') : (string) $prov;

$orden = $c('orden') !== '' ? $c('orden') : 'nombre';
$dir = $c('dir') === 'desc' ? 'desc' : 'asc';
$th = static function (string $col, string $texto, string $clase) use ($href, $orden, $dir): string {
    $actual = $orden === $col;
    return '<th scope="col" class="' . $clase . '" aria-sort="' . ($actual ? ($dir === 'asc' ? 'ascending' : 'descending') : 'none') . '">'
        . H::orden($texto, $href(['orden' => $col, 'dir' => $actual && $dir === 'asc' ? 'desc' : 'asc'])) . '</th>';
};
$activos = [];
foreach (['titulo' => 'Nombre', 'localidad' => 'Localidad', 'provincia' => 'Provincia'] as $k => $rot) {
    if ($c($k) !== '') $activos[] = [$rot, $c($k), $href([$k => ''])];
}
ob_start(); ?>
                <label class="criterio"><span>Nombre</span><input class="campo" type="text" name="titulo" value="<?= $val('titulo') ?>"></label>
                <label class="criterio"><span>Localidad</span><input class="campo" type="text" name="localidad" value="<?= $val('localidad') ?>"></label>
                <label class="criterio"><span>Provincia</span><input class="campo" type="text" name="provincia" value="<?= $val('provincia') ?>"></label>
<?php $criterios = (string) ob_get_clean(); ?>
<?= V::capture('_buscador', [
    'titulo' => 'Bandas', 'total' => $total, 'ruta' => '/banda', 'campo' => 'titulo', 'rotulo' => 'Nombre de la banda',
    'criteria' => $criteria, 'criterios' => $criterios, 'enCriterios' => $c('localidad') !== '',
    'facetas' => V::capture('_facetas', ['grupos' => [['Provincia', array_map(static function (array $f) use ($c, $href): array {
        $on = $c('provincia') === (string) $f['K'];
        return [(string) $f['K'], (int) $f['N'], $on, $href(['provincia' => $on ? '' : $f['K']])];
    }, $facets['provincia'])]]]),
    'activos' => $activos,
]) ?>
<section class="resultados" aria-label="Resultados">
<?php if ($total === 0): ?>
    <p>No se han encontrado bandas con esos criterios.</p>
<?php else: ?>
    <table class="tabla num-1 num-ancho">
        <thead><tr>
            <?= $th('nombre', 'Nombre', 'p') ?>

            <?= $th('localidad', 'Localidad', 's') ?>

            <?= $th('fundacion', 'Fundación', 'n n1') ?>

        </tr></thead>
        <tbody>
<?php foreach ($result['data'] as $b): ?>
            <tr>
                <td class="p"><a href="<?= V::e(S::buildDetailPath('banda', $b['ID_BANDA'], (string) $b['NOMBRE_COMPLETO'])) ?>"><?= V::e($b['NOMBRE_COMPLETO']) ?></a></td>
                <td class="s"><?= V::e($lugar($b['LOCALIDAD'], $b['PROVINCIA'])) ?></td>
                <td class="n n1"><?= $fechas($b['FECHA_FUND'], $b['FECHA_EXT']) ?></td>
            </tr>
<?php endforeach; ?>
        </tbody>
    </table>
    <?= H::paginador($page, $total, $limit, '/banda', $criteria) ?>
<?php endif; ?>
</section>
