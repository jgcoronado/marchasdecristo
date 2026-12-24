<?php use App\View as V;
/** Cabecera de /acompanamientos y de su búsqueda: el buscador común de los
 *  listados con los criterios de acompañamientos.
 *  @var string $h1  @var int $total  @var array{0:string,1:string} $unidad
 *  @var array<string,string> $criteria  @var array<string,list<array>> $grupos */
$c = static fn(string $k): string => trim((string) ($criteria[$k] ?? ''));
$campos = ['hermandad' => 'Hermandad', 'paso' => 'Paso', 'banda' => 'Banda', 'municipio' => 'Municipio'];
$activos = [];
foreach (['q' => 'Buscado'] + $campos + ['provincia' => 'Provincia', 'anio' => 'Año'] as $k => $rot) {
    if ($c($k) === '') continue;
    $q = array_filter(array_merge($criteria, [$k => '']), static fn(string $v): bool => trim($v) !== '');
    $activos[] = [$rot, $c($k), '/acompanamientos' . ($q !== [] ? '?' . http_build_query($q) : '')];
}
$provincias = array_map('strval', array_keys($grupos));
ob_start(); ?>
<?php foreach ($campos as $k => $rot): ?>
                <label class="criterio"><span><?= $rot ?></span><input class="campo" type="text" name="<?= $k ?>" value="<?= V::e($c($k)) ?>"></label>
<?php endforeach; ?>
                <label class="criterio"><span>Provincia</span><select class="campo" name="provincia"><option value="">Todas</option><?php foreach ($provincias as $p): ?><option<?= $p === $c('provincia') ? ' selected' : '' ?>><?= V::e($p) ?></option><?php endforeach; ?></select></label>
                <label class="criterio"><span>Año</span><input class="campo" type="text" inputmode="numeric" pattern="[0-9]{4}" name="anio" value="<?= V::e($c('anio')) ?>"></label>
<?php $criterios = (string) ob_get_clean();
$soloQ = array_filter(array_keys($criteria), static fn(string $k): bool => $k !== 'q' && $c($k) !== '') === [];
echo V::capture('_buscador', [
    'titulo' => $h1, 'total' => $total, 'unidad' => $unidad, 'ruta' => '/acompanamientos', 'campo' => 'q', 'rotulo' => 'Hermandad, paso, banda o municipio',
    'criteria' => $criteria, 'criterios' => $criterios, 'enCriterios' => !$soloQ, 'facetas' => '', 'activos' => $activos,
]);
