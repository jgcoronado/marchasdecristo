<?php use App\View as V; use App\Slug as S; use App\Html as H; use App\AcompSerie;
/** @var array<string,mixed> $b @var string|null $url @var array<string,string> $enlaces
 *  @var ?list<array<string,mixed>> $suBanda  Pages::estrenadasPorSuBanda()
 *  @var array<int,list<array<string,mixed>>> $acomp Repo::acompanamientosDeBanda(), año → filas */
$t = static fn($v): bool => !($v === null || $v === '' || $v === 0 || $v === 0.0 || $v === false);
$num = static fn($n): string => number_format((int) $n, 0, ',', '.');

/** "1978 - 1986", "1996 - hoy", "s/f - 2000"… */
$yrs = static function ($fund, $ext): string {
    $f = (int) ($fund ?? 0);
    $e = (int) ($ext ?? 0);
    return ($f > 1800 ? $f : 's/f') . ' - ' . ($e > 1800 ? $e : 'hoy');
};

/** Años de otra formación del linaje: sus etapas si se refundó, si no fundación–extinción. */
$etapasMap = $b['ETAPAS_MAP'] ?? [];
$yrsDe = static fn(array $n): string => isset($etapasMap[(int) $n['ID']])
    ? implode(' · ', array_map(static fn(array $e): string => $yrs($e['ANIO_INICIO'], $e['ANIO_FIN']), $etapasMap[(int) $n['ID']]))
    : $yrs($n['FUND'], $n['EXT']);

$bid = (int) $b['ID_BANDA'];
$fund = (int) ($b['FECHA_FUND'] ?? 0);
$ext = (int) ($b['FECHA_EXT'] ?? 0);
$estrenos = $b['ESTRENOS_MAP'] ?? [];
$nEst = (int) ($estrenos[$bid] ?? $b['marchasLength']);

// Línea de sucesión (§09-B del dossier): predecesoras (de la más antigua) →
// foco → sucesoras; madres/juveniles cuelgan con ramal punteado. Sin linaje,
// la propia banda es el único nodo (absorbe la antigua timeline).
$lin = $b['linaje'] ?? null;
$filas = [];  // [clases, id|null(foco), nombre, años, estrenos|null]
if ($lin !== null) {
    foreach ($lin['madres'] as $m2) {
        $filas[] = ['normal', (int) $m2['ID_BANDA'], (string) $m2['NOMBRE_BREVE'], $yrs($m2['FECHA_INICIO'] ?? null, $m2['FECHA_FIN'] ?? null), $estrenos[(int) $m2['ID_BANDA']] ?? null];
    }
    for ($i = count($lin['up']) - 1; $i >= 0; $i--) {
        foreach ($lin['up'][$i] as $n) {
            $filas[] = ['normal', (int) $n['ID'], (string) $n['NOMBRE'], $yrsDe($n), $estrenos[(int) $n['ID']] ?? null];
        }
    }
}
$esMadre = $lin !== null && $lin['madres'] !== [];
// Sucesoras (fusión, renombrado…) en orden, con su año de inicio para
// colocarlas tras la etapa de la que salen. Sin fundación conocida, salen de
// la primera etapa (el año 0 las pone antes de cualquier refundación).
$sucesoras = [];
if ($lin !== null) {
    foreach ($lin['down'] as $lvl) {
        foreach ($lvl as $n) {
            $sucesoras[] = [(int) ($n['FUND'] ?? 0), ['normal', (int) $n['ID'], (string) $n['NOMBRE'], $yrsDe($n), $estrenos[(int) $n['ID']] ?? null]];
        }
    }
}
// Varias etapas (banda_etapa): una fila de foco por etapa. Antes de cada
// etapa posterior van las sucesoras que empezaron antes que ella (BCT Caído y
// Fuensanta, 2008, sale de la etapa 1992–2008, no de la refundación de 2022).
// Si nada se interpone, el hueco entre etapas es una fila "sin actividad"; si
// hay sucesoras en medio, la etapa se marca "(refundada)" para que no parezca
// que viene de ellas. Los estrenos van una sola vez, en la primera.
$etapas = $b['etapas'] ?? [];
if (count($etapas) > 1) {
    foreach ($etapas as $i => $e) {
        $previas = 0;
        while ($i > 0 && $sucesoras !== [] && $sucesoras[0][0] < $e['ANIO_INICIO']) {
            $filas[] = array_shift($sucesoras)[1];
            $previas++;
        }
        if ($i > 0 && $previas === 0) {
            $filas[] = ['gap', null, 'sin actividad', $etapas[$i - 1]['ANIO_FIN'] . ' - ' . $e['ANIO_INICIO'], null];
        }
        $nombre = (string) $b['NOMBRE_BREVE'] . ($i > 0 && $previas > 0 ? ' (refundada)' : '');
        $filas[] = [($esMadre ? 'focus juv' : 'focus') . ($i > 0 ? ' etapa' : ''), null, $nombre, $yrs($e['ANIO_INICIO'], $e['ANIO_FIN']), $i === 0 ? $nEst : null];
    }
} else {
    $filas[] = [$esMadre ? 'focus juv' : 'focus', null, (string) $b['NOMBRE_BREVE'], $yrs($b['FECHA_FUND'], $b['FECHA_EXT']), $nEst];
}
foreach ($sucesoras as [, $fila]) $filas[] = $fila;
if ($lin !== null) {
    foreach ($lin['juveniles'] as $j) {
        $filas[] = ['juv', (int) $j['ID_BANDA'], $j['NOMBRE_BREVE'] . ' (juvenil)', $yrs($j['FECHA_INICIO'] ?? null, $j['FECHA_FIN'] ?? null), $estrenos[(int) $j['ID_BANDA']] ?? null];
    }
}
$nDiscos = (int) $b['discosLength'];
$nMarchas = (int) $b['marchasLength'];
$acomp ??= [];
$nAcomp = array_sum(array_map('count', $acomp));

$enActivo = $fund > 1800 && $ext <= 1800 && count($etapas) <= 1;
/* Estrenos por década y compositores más estrenados. */
$porDecada = []; $porAutor = [];
foreach ($b['marchas'] as $mm) {
    $y = (int) ($mm['FECHA'] ?? 0);
    if ($y > 1800) { $d = intdiv($y, 10) * 10; $porDecada[$d] = ($porDecada[$d] ?? 0) + 1; }
    foreach ($mm['AUTOR'] as $aa) {
        $k = (int) $aa['autorId'];
        $porAutor[$k] ??= ['n' => 0, 'nombre' => (string) $aa['nombre']];
        $porAutor[$k]['n']++;
    }
}
ksort($porDecada);
uasort($porAutor, static fn(array $x, array $y): int => $y['n'] <=> $x['n'] ?: strcmp($x['nombre'], $y['nombre']));
$topAutores = array_slice($porAutor, 0, 5, true);
$maxDec = $porDecada !== [] ? max($porDecada) : 0;

$pestanas = ['datos' => 'Datos'];
if ($nDiscos > 0) $pestanas['discografia'] = 'Discos (' . $num($nDiscos) . ')';
$pestanas['estrenos'] = 'Estrenos (' . $num($nMarchas) . ')';
if ($nAcomp > 0) $pestanas['acompanamientos'] = 'Acompañamientos (' . $num($nAcomp) . ')';
?>
<article class="ficha">
<?= V::capture('_ficha_cab', [
    'ruta' => [['Inicio', '/'], ['Bandas', '/banda'],
        ...($t($b['LOCALIDAD']) ? [[(string) $b['LOCALIDAD'], '/banda?localidad=' . rawurlencode((string) $b['LOCALIDAD'])]] : []), ["B-$bid", null]],
    'titulo' => (string) $b['NOMBRE_BREVE'], 'pestanas' => $pestanas,
]) ?>

<section id="datos" class="seccion activa dos" aria-label="Datos">
    <div>
    <dl class="datos">
<?php if ($t($b['NOMBRE_COMPLETO'])): ?>
        <?= H::dato('Nombre completo', V::e($b['NOMBRE_COMPLETO'])) ?>

<?php endif; ?>
<?php if (count($etapas) > 1): ?>
        <?= H::dato('Actividad', V::e(implode(', ', array_map(static fn(array $e): string => $yrs($e['ANIO_INICIO'], $e['ANIO_FIN']), $etapas)))) ?>

<?php else: ?>
<?php if ($fund > 1800): $anios = (int) date('Y') - $fund; ?>
        <?= H::dato('Fundación', (string) $fund, $enActivo && $anios > 0 ? $anios . ($anios === 1 ? ' año' : ' años') . ' en activo' : '') ?>

<?php endif; ?>
<?php if ($ext > 1800): ?>
        <?= H::dato('Extinción', (string) $ext) ?>

<?php endif; ?>
<?php endif; ?>
<?php if ($t($b['LOCALIDAD'])): ?>
        <?= H::dato('Localidad', V::e($b['LOCALIDAD'] . ($t($b['PROVINCIA']) && $b['PROVINCIA'] !== $b['LOCALIDAD'] ? ' (' . $b['PROVINCIA'] . ')' : ''))) ?>

<?php endif; ?>
<?php if ($t($b['DIR_MUS_ACTUAL'] ?? null)): ?>
        <?= H::dato('Dirección musical', V::e($b['DIR_MUS_ACTUAL'])) ?>

<?php endif; ?>
<?php if ($t($b['DIRECTOR_ACTUAL'] ?? null)): ?>
        <?= H::dato('Director', V::e($b['DIRECTOR_ACTUAL'])) ?>

<?php endif; ?>
        <?= H::dato('Marchas estrenadas', $num($nMarchas)) ?>

<?php if ($nDiscos > 0): ?>
        <?= H::dato('Discos propios', $num($nDiscos)) ?>

<?php endif; ?>
<?php if ($nAcomp > 0): ?>
        <?= H::dato('Acompañamientos', $num($nAcomp)) ?>

<?php endif; ?>
<?php if (!empty($enlaces)): ?>
        <?= H::dato('Escuchar', H::streaming($enlaces)) ?>

<?php endif; ?>
    </dl>
    </div>

    <div>
<?php /* La línea de sucesión, en orden: predecesoras, esta banda (en negrita y
         sin enlace) y sucesoras; las juveniles, detrás. */ ?>
    <h2 id="formaciones">Formaciones</h2>
    <table class="tabla num-2 num-ancho1">
        <thead><tr><th scope="col" class="p">Nombre</th><th scope="col" class="n n1">Años</th><th scope="col" class="n n2">Estrenos</th></tr></thead>
        <tbody>
<?php foreach ($filas as [$cls, $fid, $nombre, $anios, $nEstF]): ?>
            <tr><td class="p"><?php if ($fid !== null): ?><a href="<?= V::e(S::buildDetailPath('banda', $fid, $nombre)) ?>"><?= V::e($nombre) ?></a><?php elseif ($cls === 'gap'): ?><?= V::e($nombre) ?><?php else: ?><strong><?= V::e($nombre) ?></strong><?php endif; ?></td><td class="n n1"><?= V::e($anios) ?></td><td class="n n2"><?= (int) $nEstF > 0 ? $num($nEstF) : '' ?></td></tr>
<?php endforeach; ?>
        </tbody>
    </table>

<?php if (!empty($suBanda)): ?>
    <h2>Marchas a hermandades que acompañó</h2>
    <table class="tabla num-1 num-ancho">
        <thead><tr><th scope="col" class="p">Hermandad</th><th scope="col" class="s">Localidad</th><th scope="col" class="n n1">Marchas</th></tr></thead>
        <tbody>
<?php foreach ($suBanda as $h): ?>
            <tr><td class="p"><a href="<?= V::e($h['HREF']) ?>"><?= V::e($h['HERMANDAD']) ?></a></td><td class="s"><?= V::e($h['LOCALIDAD_NOMBRE']) ?></td><td class="n n1"><?= $num($h['N']) ?></td></tr>
<?php endforeach; ?>
        </tbody>
    </table>
<?php endif; ?>

<?php if (count($topAutores) > 1): ?>
    <h2>Compositores más estrenados</h2>
    <table class="tabla num-1 num-ancho">
        <thead><tr><th scope="col" class="p">Compositor</th><th scope="col" class="n n1">Estrenos</th></tr></thead>
        <tbody>
<?php foreach ($topAutores as $aid => $ta): ?>
            <tr><td class="p"><a href="<?= V::e(S::buildDetailPath('autor', $aid, $ta['nombre'])) ?>"><?= V::e($ta['nombre']) ?></a></td><td class="n n1"><?= (int) $ta['n'] ?></td></tr>
<?php endforeach; ?>
        </tbody>
    </table>
<?php endif; ?>

<?php if (count($porDecada) > 1): ?>
    <h2>Estrenos por década <span class="registros">pulsa una para ver sus marchas</span></h2>
    <div class="decadas" data-decadas="est-table" data-count="est-table-n">
<?php foreach ($porDecada as $dec => $n): ?>
        <button type="button" data-dec="<?= (int) $dec ?>" aria-pressed="false" aria-label="Años <?= (int) $dec ?>: <?= (int) $n ?> marcha<?= $n === 1 ? '' : 's' ?>"><span><?= (int) $dec ?>s</span><span class="barra"><span style="width:<?= max(2, (int) round($n / $maxDec * 100)) ?>%"></span></span><span><?= (int) $n ?></span></button>
<?php endforeach; ?>
    </div>
<?php endif; ?>
    </div>
</section>

<?php if ($nDiscos > 0): ?>
<section id="discografia" class="seccion" aria-label="Discos">
    <h2 class="seccion-t">Discografía propia</h2>
    <table class="tabla num-2 con-inicio con-portada" data-sortable>
        <thead><tr>
            <th scope="col" class="n n0">Portada</th>
            <th scope="col" class="p">Disco</th>
            <th scope="col" class="n n1" data-type="num">Año</th>
            <th scope="col" class="n n2" data-type="num">Pistas</th>
        </tr></thead>
        <tbody>
<?php foreach ($b['discos'] as $d): $href = V::e(S::buildDetailPath('disco', $d['ID_DISCO'], (string) $d['NOMBRE_CD'])); ?>
            <tr>
                <td class="n n0"><a href="<?= $href ?>" tabindex="-1" aria-hidden="true"><?= H::cover(H::coverSrc((int) $d['ID_DISCO']), '', '', 72) ?></a></td>
                <td class="p"><a href="<?= $href ?>"><?= V::e($d['NOMBRE_CD']) ?></a></td>
                <td class="n n1"><?= H::anio($d['FECHA_CD']) ?></td>
                <td class="n n2"><?= (int) $d['PISTAS'] ?: '' ?></td>
            </tr>
<?php endforeach; ?>
        </tbody>
    </table>
</section>
<?php endif; ?>

<section id="estrenos" class="seccion" aria-label="Estrenos">
    <h2 class="seccion-t">Marchas estrenadas</h2>
<?php if ($nMarchas === 0): ?>
    <p>Sin estrenos documentados.</p>
<?php else: ?>
<?php if ($nMarchas >= 10): ?>
    <?= H::filtro('est-table', 'Filtrar estrenos') ?>
<?php else: ?>
    <div class="filtro"><span id="est-table-n" role="status"></span></div>
<?php endif; ?>
    <?= V::capture('_tabla_marchas', ['filas' => $b['marchas'], 'columnas' => ['autor', 'anio'], 'id' => 'est-table', 'ordenaJs' => true, 'tope' => 30]) ?>
<?php endif; ?>
</section>

<?php if ($nAcomp > 0): ?>
<section id="acompanamientos" class="seccion" aria-label="Acompañamientos">
    <h2 class="seccion-t">Acompañamientos</h2>
<?php
$porHdad = AcompSerie::porHermandad($acomp);
$hrefHdad = static fn(array $f): string => '/acompanamientos/' . S::slugify((string) $f['LOCALIDAD']) . ($f['EN_NOMINA'] ? '#h-' . $f['HERMANDAD_SLUG'] : '');
foreach ([['En ' . $porHdad['ultimo'], $porHdad['actuales'], ''], ['Antes', $porHdad['anteriores'], ' data-tope="10"']] as [$titulo, $filasHdad, $tope]):
    if ($filasHdad === []) continue; ?>
    <h3><?= $titulo ?></h3>
    <table class="tabla num-1 num-ancho"<?= $tope ?>>
        <thead><tr><th scope="col" class="p">Hermandad</th><th scope="col" class="s">Localidad</th><th scope="col" class="s">Día</th><th scope="col" class="n n1">Años</th></tr></thead>
        <tbody>
<?php foreach ($filasHdad as $f): ?>
            <tr><td class="p"><a href="<?= V::e($hrefHdad($f)) ?>"><?= V::e($f['HERMANDAD']) ?></a></td><td class="s"><a href="<?= V::e('/acompanamientos/' . S::slugify((string) $f['LOCALIDAD'])) ?>"><?= V::e($f['LOCALIDAD_NOMBRE']) ?></a></td><td class="s"><?= V::e(V::listaY($f['DIAS'])) ?></td><td class="n n1"><div><?php foreach ($f['PERIODOS'] as $per): ?><span class="periodo"><?= $per ?></span> <?php endforeach; ?></div></td></tr>
<?php endforeach; ?>
        </tbody>
    </table>
<?php endforeach; ?>
<?php if (count($acomp) > 1): ?>
    <h3>Año a año</h3>
    <div class="plegado" data-plegado="Ver los <?= count($acomp) ?> años">
<?php foreach ($acomp as $anio => $filasAnio): ?>
    <h4><?= (int) $anio ?></h4>
    <table class="tabla con-dia">
        <thead><tr><th scope="col" class="dia">Día</th><th scope="col" class="p">Hermandad</th><th scope="col" class="s">Localidad</th></tr></thead>
        <tbody>
<?php foreach ($filasAnio as $f): ?>
            <tr><td class="dia"><?= $f['DIA'] !== null ? V::e($f['DIA']) : '' ?></td><td class="p"><a href="<?= V::e($hrefHdad($f)) ?>"><?= V::e($f['HERMANDAD']) ?></a></td><td class="s"><a href="<?= V::e('/acompanamientos/' . S::slugify((string) $f['LOCALIDAD'])) ?>"><?= V::e($f['LOCALIDAD_NOMBRE']) ?></a></td></tr>
<?php endforeach; ?>
        </tbody>
    </table>
<?php endforeach; ?>
    </div>
<?php endif; ?>
</section>
<?php endif; ?>

<?= H::permalink($url, (string) $b['NOMBRE_BREVE']) ?>

</article>
