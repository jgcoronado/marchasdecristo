<?php use App\View as V; use App\Slug as S; use App\Html as H; use App\Db;
/** Índice de dedicatorias: buscador común de los listados y, sin búsqueda, una
 *  pestaña por letra (todas van en el HTML).
 *  @var list<array{ID_DEDIC:int,NOMBRE:string,LOCALIDAD:string,PROVINCIA:?string,SLUG_KEY:string,N:int}> $items
 *  @var array{q:string,localidad:string,provincia:string} $criteria
 *  @var list<string> $provincias
 *  @var array<string,array{label:string,N:int}> $advocaciones  hubs de advocación (slug => label, N) */
$num = static fn($n): string => number_format((int) $n, 0, ',', '.');
$c = static fn(string $k): string => trim($criteria[$k] ?? '');
$hayFiltro = array_filter($criteria, static fn(string $v): bool => trim($v) !== '') !== [];

$activos = [];
foreach (['q' => 'Nombre', 'localidad' => 'Localidad', 'provincia' => 'Provincia'] as $k => $rot) {
    if ($c($k) === '') continue;
    $q = array_filter(array_merge($criteria, [$k => '']), static fn(string $v): bool => trim($v) !== '');
    $activos[] = [$rot, $c($k), '/dedicatorias' . ($q !== [] ? '?' . http_build_query($q) : '')];
}
// El filtro no distingue tildes ni mayúsculas: se marca la provincia de la lista que coincida.
$elegida = $c('provincia');
foreach ($provincias as $p) if (Db::noAcc($p) === Db::noAcc($elegida)) $elegida = $p;
if ($elegida !== '' && !in_array($elegida, $provincias, true)) array_unshift($provincias, $elegida);
ob_start(); ?>
                <label class="criterio"><span>Nombre</span><input class="campo" type="text" name="q" value="<?= V::e($c('q')) ?>"></label>
                <label class="criterio"><span>Localidad</span><input class="campo" type="text" name="localidad" value="<?= V::e($c('localidad')) ?>"></label>
                <label class="criterio"><span>Provincia</span><select class="campo" name="provincia"><option value="">Todas</option><?php foreach ($provincias as $p): ?><option<?= $p === $elegida ? ' selected' : '' ?>><?= V::e($p) ?></option><?php endforeach; ?></select></label>
<?php $criterios = (string) ob_get_clean();

/** @param list<array<string,mixed>> $lista */
$tabla = static function (array $lista) use ($num): void { ?>
    <table class="tabla num-1 num-ancho">
        <thead><tr><th scope="col" class="p">Dedicatoria</th><th scope="col" class="s">Localidad</th><th scope="col" class="n n1">Marchas</th></tr></thead>
        <tbody>
<?php foreach ($lista as $it): $loc = trim((string) $it['LOCALIDAD']); ?>
            <tr><td class="p"><a href="<?= V::e(S::buildDetailPath('dedicatoria', $it['ID_DEDIC'], $it['NOMBRE'] . ($loc !== '' ? ' ' . $loc : ''))) ?>"><?= V::e($it['NOMBRE']) ?></a></td><td class="s"><?= V::e($loc) ?></td><td class="n n1"><?= $num($it['N']) ?></td></tr>
<?php endforeach; ?>
        </tbody>
    </table>
<?php };

// Por letra inicial (derivada de SLUG_KEY: ya sin artículo ni prefijo).
$grupos = [];
foreach ($items as $it) {
    $ch = strtoupper(substr((string) $it['SLUG_KEY'], 0, 1));
    $grupos[$ch >= 'A' && $ch <= 'Z' ? $ch : '0-9'][] = $it;
}
ksort($grupos, SORT_STRING);
$primera = (string) array_key_first($grupos);
?>
<?= V::capture('_buscador', [
    'titulo' => 'Dedicatorias', 'total' => count($items), 'ruta' => '/dedicatorias', 'campo' => 'q', 'rotulo' => 'Hermandad o advocación',
    'criteria' => $criteria, 'criterios' => $criterios, 'enCriterios' => $c('localidad') !== '' || $c('provincia') !== '',
    'facetas' => '', 'activos' => $activos,
]) ?>
<section class="resultados" aria-label="Dedicatorias">
<?php if ($items === []): ?>
    <p><?= $hayFiltro ? 'No se han encontrado dedicatorias con esos criterios.' : 'Todavía no hay dedicatorias registradas.' ?></p>
<?php elseif ($hayFiltro): ?>
<?php $tabla($items); ?>
<?php else: ?>
    <p>Hermandades, cofradías y advocaciones a las que están dedicadas las marchas, por orden alfabético.</p>
    <?php if (count($grupos) > 1): ?><div class="letras"><?= H::pestanas(array_combine(
        array_map(static fn($L): string => "letra-$L", array_keys($grupos)), array_map('strval', array_keys($grupos))
    ), "letra-$primera", 'Letra inicial') ?></div><?php endif; ?>

<?php foreach ($grupos as $L => $lista): ?>
    <div id="letra-<?= V::e((string) $L) ?>" class="seccion<?= (string) $L === $primera ? ' activa' : '' ?>">
    <h2 class="seccion-t"><?= V::e((string) $L) ?></h2>
<?php $tabla($lista); ?>
    </div>
<?php endforeach; ?>
<?php endif; ?>
</section>
<?php if ($advocaciones !== []): ?>
<section class="prov prov-suelta">
    <h2>Por advocación</h2>
    <ul>
<?php foreach ($advocaciones as $slug => $o): ?>
        <li><a href="/marcha/advocacion/<?= V::e($slug) ?>"><?= V::e(ucfirst($o['label'])) ?> <span class="cnt"><?= $num($o['N']) ?></span></a></li>
<?php endforeach; ?>
    </ul>
</section>
<?php endif; ?>
