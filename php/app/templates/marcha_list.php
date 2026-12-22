<?php use App\View as V; use App\Html as H; use App\Mapa;
/** @var array<string,string> $criteria @var array $result @var int $page @var int $limit
 *  @var array{tipo:list<array>,estilo:list<array>,provincia:list<array>,decada:list<array>} $facets */
$val = static fn(string $k): string => V::e($criteria[$k] ?? '');
$c = static fn(string $k): string => trim((string) ($criteria[$k] ?? ''));
$total = (int) $result['totalRows'];
/** URL del listado con los criterios actuales más/menos los cambios dados. */
$href = static function (array $over) use ($criteria): string {
    $q = array_filter(array_merge($criteria, $over), static fn($x) => $x !== '' && $x !== null);
    unset($q['page']);
    return '/marcha' . ($q !== [] ? '?' . http_build_query($q) : '');
};
$estilos = ['CCTT' => 'Cornetas y Tambores', 'AM' => 'Agrupación Musical'];
$frase = static fn(string $s): string => mb_strtoupper(mb_substr($s, 0, 1, 'UTF-8'), 'UTF-8') . mb_strtolower(mb_substr($s, 1, null, 'UTF-8'), 'UTF-8');

$opciones = static function (string $k, callable $texto) use ($facets, $c, $href): array {
    return array_map(static function (array $f) use ($k, $texto, $c, $href): array {
        $v = (string) $f['K'];
        $on = $c($k) === $v;
        return [$texto($v), (int) $f['N'], $on, $href([$k => $on ? '' : $v])];
    }, $facets[$k]);
};
$decadas = array_map(static function (array $f) use ($c, $href): array {
    $d0 = (string) $f['K']; $d9 = (string) ((int) $f['K'] + 9);
    $on = $c('fechaDesde') === $d0 && $c('fechaHasta') === $d9;
    return [$d0 . 's', (int) $f['N'], $on, $href(['fechaDesde' => $on ? '' : $d0, 'fechaHasta' => $on ? '' : $d9])];
}, $facets['decada']);

$activos = [];
foreach (['titulo' => 'Título', 'autor' => 'Autor', 'dedicatoria' => 'Dedicatoria', 'localidad' => 'Localidad', 'provincia' => 'Provincia', 'tipo' => 'Tipo', 'estilo' => 'Estilo'] as $k => $rot) {
    if ($c($k) === '') continue;
    $activos[] = [$rot, match ($k) { 'estilo' => $estilos[$c($k)] ?? $c($k), 'tipo' => $frase($c($k)), default => $c($k) }, $href([$k => ''])];
}
if ($c('fechaDesde') !== '' || $c('fechaHasta') !== '') {
    $rango = $c('fechaDesde') === '' ? 'hasta ' . $c('fechaHasta') : ($c('fechaHasta') === '' ? 'desde ' . $c('fechaDesde') : $c('fechaDesde') . ' a ' . $c('fechaHasta'));
    $activos[] = ['Años', $rango, $href(['fechaDesde' => '', 'fechaHasta' => ''])];
}

$provincias = Mapa::provinciasOrdenExplorador();
if ($c('provincia') !== '' && !in_array($c('provincia'), $provincias, true)) array_unshift($provincias, $c('provincia'));
ob_start(); ?>
                <label class="criterio"><span>Título</span><input class="campo" type="text" name="titulo" value="<?= $val('titulo') ?>"></label>
                <label class="criterio"><span>Autor</span><input class="campo" type="text" name="autor" value="<?= $val('autor') ?>"></label>
                <label class="criterio"><span>Dedicatoria</span><input class="campo" type="text" name="dedicatoria" value="<?= $val('dedicatoria') ?>"></label>
                <div class="criterio" role="group" aria-labelledby="cr-anios"><span id="cr-anios">Años</span><span class="rango"><input class="campo" type="text" inputmode="numeric" maxlength="4" name="fechaDesde" value="<?= $val('fechaDesde') ?>" aria-label="Desde el año"> a <input class="campo" type="text" inputmode="numeric" maxlength="4" name="fechaHasta" value="<?= $val('fechaHasta') ?>" aria-label="Hasta el año"></span></div>
                <label class="criterio"><span>Localidad</span><input class="campo" type="text" name="localidad" value="<?= $val('localidad') ?>"></label>
                <label class="criterio"><span>Provincia</span><select class="campo" name="provincia"><option value="">Cualquiera</option><?php foreach ($provincias as $p): ?><option<?= $c('provincia') === $p ? ' selected' : '' ?>><?= V::e($p) ?></option><?php endforeach; ?></select></label>
<?php foreach (['tipo', 'estilo', 'orden', 'dir'] as $k): if ($c($k) !== ''): ?>
                <input type="hidden" name="<?= $k ?>" value="<?= $val($k) ?>">
<?php endif; endforeach; ?>
<?php $criterios = (string) ob_get_clean();

// Orden desde la cabecera. Cada columna tiene un sentido natural (título A-Z;
// año y audio, de más a menos): volver a pulsarla lo invierte con ?dir=.
$orden = $c('orden'); $dir = $c('dir');
$cab = static function (string $clave, string $natural) use ($orden, $dir, $href): array {
    $actual = $orden === $clave;
    $sentido = $dir === 'asc' || $dir === 'desc' ? $dir : $natural;
    $inverso = $natural === 'asc' ? 'desc' : 'asc';
    return [$href(['orden' => $clave, 'dir' => $actual && $sentido === $natural ? $inverso : '']),
        $actual ? ($sentido === 'asc' ? 'ascending' : 'descending') : 'none'];
};
?>
<?= V::capture('_buscador', [
    'titulo' => 'Marchas', 'total' => $total, 'ruta' => '/marcha', 'campo' => 'titulo', 'rotulo' => 'Título de la marcha',
    'criteria' => $criteria, 'criterios' => $criterios,
    'enCriterios' => $c('autor') !== '' || $c('dedicatoria') !== '' || $c('localidad') !== '',
    'facetas' => V::capture('_facetas', ['grupos' => [
        ['Tipo', $opciones('tipo', $frase)],
        ['Estilo', $opciones('estilo', static fn(string $k): string => $estilos[$k] ?? $k)],
        ['Provincia', $opciones('provincia', static fn(string $k): string => $k)],
        ['Década', $decadas],
    ]]),
    'activos' => $activos,
]) ?>
<section class="resultados" aria-label="Resultados">
<?php if ($total === 0): ?>
    <p>No se han encontrado marchas con esos criterios.</p>
<?php else: ?>
    <?= V::capture('_tabla_marchas', ['filas' => $result['data'], 'columnas' => ['autor', 'anio', 'dedicatoria', 'localidad'],
        'enlaces' => ['marcha' => $cab('', 'asc'), 'anio' => $cab('fecha', 'desc'), 'audio' => $cab('grabaciones', 'desc')]]) ?>
    <?= H::paginador($page, $total, $limit, '/marcha', $criteria) ?>
<?php endif; ?>
</section>
