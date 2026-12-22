<?php use App\View as V; use App\Slug as S; use App\Html as H;
/** @var array<string,string> $criteria @var array $result @var int $page @var int $limit
 *  @var array{decada:list<array>} $facets */
$c = static fn(string $k): string => trim((string) ($criteria[$k] ?? ''));
$total = (int) $result['totalRows'];
$href = static function (array $over) use ($criteria): string {
    $q = array_filter(array_merge($criteria, $over), static fn($x) => $x !== '' && $x !== null);
    unset($q['page']);
    return '/disco' . ($q !== [] ? '?' . http_build_query($q) : '');
};
$orden = $c('orden') !== '' ? $c('orden') : 'anio';
$dir = $c('dir') === 'desc' ? 'desc' : 'asc';
$th = static function (string $col, string $texto, string $clase) use ($href, $orden, $dir): string {
    $actual = $orden === $col;
    return '<th scope="col" class="' . $clase . '" aria-sort="' . ($actual ? ($dir === 'asc' ? 'ascending' : 'descending') : 'none') . '">'
        . H::orden($texto, $href(['orden' => $col, 'dir' => $actual && $dir === 'asc' ? 'desc' : 'asc'])) . '</th>';
};
$activos = [];
if ($c('nombre') !== '') $activos[] = ['Título', $c('nombre'), $href(['nombre' => ''])];
if ($c('decada') !== '') $activos[] = ['Década', $c('decada') . 's', $href(['decada' => ''])];
?>
<?= V::capture('_buscador', [
    'titulo' => 'Discos', 'total' => $total, 'ruta' => '/disco', 'campo' => 'nombre', 'rotulo' => 'Título del disco',
    'criteria' => $criteria, 'criterios' => '', 'enCriterios' => false,
    'facetas' => V::capture('_facetas', ['grupos' => [['Década', array_map(static function (array $f) use ($c, $href): array {
        $on = $c('decada') === (string) $f['K'];
        return [$f['K'] . 's', (int) $f['N'], $on, $href(['decada' => $on ? '' : $f['K']])];
    }, $facets['decada'])]]]),
    'activos' => $activos,
]) ?>
<section class="resultados" aria-label="Resultados">
<?php if ($total === 0): ?>
    <p>No se han encontrado discos con esos criterios.</p>
<?php else: ?>
    <table class="tabla num-1">
        <thead><tr>
            <?= $th('nombre', 'Disco', 'p') ?>

            <?= $th('banda', 'Banda', 's') ?>

            <?= $th('anio', 'Año', 'n n1') ?>

        </tr></thead>
        <tbody>
<?php foreach ($result['data'] as $d): ?>
            <tr>
                <td class="p"><a href="<?= V::e(S::buildDetailPath('disco', $d['ID_DISCO'], (string) $d['NOMBRE_CD'])) ?>"><?= V::e($d['NOMBRE_CD']) ?></a></td>
                <td class="s"><?php if (!empty($d['ID_BANDA'])): ?><a href="<?= V::e(S::buildDetailPath('banda', $d['ID_BANDA'], (string) $d['BANDA'])) ?>"><?= V::e($d['BANDA']) ?></a><?php endif; ?></td>
                <td class="n n1"><?= H::anio($d['FECHA_CD']) ?><?php if (!empty($d['TIENE_STREAMING'])): ?><span class="bajo" title="Se puede escuchar"><?= H::icono('altavoz', 'Se puede escuchar') ?></span><?php endif; ?></td>
            </tr>
<?php endforeach; ?>
        </tbody>
    </table>
    <?= H::paginador($page, $total, $limit, '/disco', $criteria) ?>
<?php endif; ?>
</section>
