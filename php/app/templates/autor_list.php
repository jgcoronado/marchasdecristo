<?php use App\View as V; use App\Slug as S; use App\Html as H; use App\Mapa;
/** @var array<string,string> $criteria @var array $result @var int $page @var int $limit */
$val = static fn(string $k): string => V::e($criteria[$k] ?? '');
$c = static fn(string $k): string => trim((string) ($criteria[$k] ?? ''));
$total = (int) $result['totalRows'];
$href = static function (array $over) use ($criteria): string {
    $q = array_filter(array_merge($criteria, $over), static fn($x) => $x !== '' && $x !== null);
    unset($q['page']);
    return '/autor' . ($q !== [] ? '?' . http_build_query($q) : '');
};
/** "PROVINCIA|N" del subselect → "Sevilla (12)". */
$masDedicadas = static function (?string $v): string {
    if ($v === null || $v === '') return '';
    [$prov, $n] = explode('|', $v, 2);
    return $prov . ' (' . $n . ')';
};
$orden = static function (array $a): string {
    $ap = trim((string) ($a['APELLIDOS'] ?? '')); $no = trim((string) ($a['NOMBRE'] ?? ''));
    return $ap !== '' && $no !== '' ? $ap . ', ' . $no : $ap . $no;
};

$activos = [];
if ($c('nombre') !== '') $activos[] = ['Nombre', $c('nombre'), $href(['nombre' => ''])];
if ($c('nacDesde') !== '' || $c('nacHasta') !== '') {
    $rango = $c('nacDesde') === '' ? 'hasta ' . $c('nacHasta') : ($c('nacHasta') === '' ? 'desde ' . $c('nacDesde') : $c('nacDesde') . ' a ' . $c('nacHasta'));
    $activos[] = ['Año de nacimiento', $rango, $href(['nacDesde' => '', 'nacHasta' => ''])];
}
if ($c('minMarchas') !== '') $activos[] = ['Marchas', 'más de ' . $c('minMarchas'), $href(['minMarchas' => ''])];
if ($c('provincia') !== '') $activos[] = ['Provincia con más marchas', $c('provincia'), $href(['provincia' => ''])];
if ($c('fallecido') !== '') $activos[] = ['Solo', 'fallecidos', $href(['fallecido' => ''])];
$enCriterios = array_filter(['nacDesde', 'nacHasta', 'minMarchas', 'provincia', 'fallecido'], static fn(string $k): bool => $c($k) !== '') !== [];

// Defunción: solo cuando alguna fila la tiene, para no dejar una columna vacía.
$hayDef = array_filter($result['data'], static fn(array $a): bool => (int) ($a['F_DEF'] ?? 0) > 1000) !== [];
ob_start(); ?>
                <label class="criterio"><span>Nombre</span><input class="campo" type="text" name="nombre" value="<?= $val('nombre') ?>"></label>
                <div class="criterio" role="group" aria-labelledby="cr-nac"><span id="cr-nac">Año de nacimiento</span><span class="rango"><input class="campo" type="text" inputmode="numeric" maxlength="4" name="nacDesde" value="<?= $val('nacDesde') ?>" aria-label="Nacido desde"> a <input class="campo" type="text" inputmode="numeric" maxlength="4" name="nacHasta" value="<?= $val('nacHasta') ?>" aria-label="Nacido hasta"></span></div>
                <label class="criterio"><span>Más de X marchas</span><input class="campo" type="number" min="1" name="minMarchas" value="<?= $val('minMarchas') ?>"></label>
                <label class="criterio"><span>Provincia con más marchas</span><select class="campo" name="provincia"><option value="">Cualquiera</option><?php foreach (Mapa::provinciasOrdenExplorador() as $p): ?><option<?= $c('provincia') === $p ? ' selected' : '' ?>><?= V::e($p) ?></option><?php endforeach; ?></select></label>
                <label class="criterio"><span>Solo fallecidos</span><input type="checkbox" name="fallecido" value="1"<?= $c('fallecido') !== '' ? ' checked' : '' ?>></label>
<?php $criterios = (string) ob_get_clean(); ?>
<?= V::capture('_buscador', [
    'titulo' => 'Compositores', 'total' => $total, 'ruta' => '/autor', 'campo' => 'nombre', 'rotulo' => 'Nombre del compositor',
    'criteria' => $criteria, 'criterios' => $criterios, 'enCriterios' => $enCriterios, 'facetas' => '', 'activos' => $activos,
]) ?>
<section class="resultados" aria-label="Resultados">
<?php if ($total === 0): ?>
    <p>No se han encontrado compositores con esos criterios.</p>
<?php else: ?>
    <table class="tabla num-2">
        <thead><tr>
            <th scope="col" class="p">Nombre</th>
            <th scope="col" class="n n1"><span class="mov">Nac.</span><span class="pc">Nacimiento</span></th>
<?php if ($hayDef): ?>
            <th scope="col" class="n pc">Fallecimiento</th>
<?php endif; ?>
            <th scope="col" class="n n2">Marchas</th>
            <th scope="col" class="s">Provincia con más marchas dedicadas</th>
        </tr></thead>
        <tbody>
<?php foreach ($result['data'] as $a): $mas = $masDedicadas($a['TOP_PROVINCIA_N']); $def = (int) ($a['F_DEF'] ?? 0); ?>
            <tr>
                <td class="p"><a href="<?= V::e(S::buildDetailPath('autor', $a['ID_AUTOR'], (string) $a['NOMBRE_COMPLETO'])) ?>"><?= V::e($orden($a)) ?></a></td>
                <td class="n n1"><?= H::anio($a['F_NAC']) ?></td>
<?php if ($hayDef): ?>
                <td class="n pc"><?= $def > 1000 ? $def : '' ?></td>
<?php endif; ?>
                <td class="n n2"><?= (int) $a['MARCHAS'] ?></td>
                <td class="s"><?php if ($mas !== ''): ?><span class="mov">Más dedicadas: </span><?= V::e($mas) ?><?php endif; ?></td>
            </tr>
<?php endforeach; ?>
        </tbody>
    </table>
    <?= H::paginador($page, $total, $limit, '/autor', $criteria) ?>
<?php endif; ?>
</section>
