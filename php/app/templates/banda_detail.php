<?php use App\View as V; use App\Slug as S; use App\Html as H;
/** @var array<string,mixed> $b @var string|null $url @var array<string,string> $enlaces
 *  @var array<int,list<array<string,mixed>>> $acomp Repo::acompanamientosDeBanda(), año → filas */
$t = static fn($v): bool => !($v === null || $v === '' || $v === 0 || $v === 0.0 || $v === false);
$num = static fn($n): string => number_format((int) $n, 0, ',', '.');

/** "1978–1986", "1996–hoy", "s/f–2000"… */
$yrs = static function ($fund, $ext): string {
    $f = (int) ($fund ?? 0);
    $e = (int) ($ext ?? 0);
    return ($f > 1800 ? $f : 's/f') . '–' . ($e > 1800 ? $e : 'hoy');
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
            $filas[] = ['gap', null, 'sin actividad', $etapas[$i - 1]['ANIO_FIN'] . '–' . $e['ANIO_INICIO'], null];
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
// Cierre del carril si la última fila es de la cadena principal.
$last = count($filas) - 1;
if (!str_contains($filas[$last][0], 'juv')) $filas[$last][0] .= ' last';

$nJuv = count(array_filter($filas, static fn(array $f): bool => $f[0] === 'juv'));
// Las etapas posteriores y los huecos son la misma formación, no cuentan aparte.
$nSuc = count(array_filter($filas, static fn(array $f): bool => $f[0] !== 'juv' && $f[0] !== 'gap' && !str_contains($f[0], 'etapa')));
$nDiscos = (int) $b['discosLength'];
$nMarchas = (int) $b['marchasLength'];
$acomp ??= [];
$nAcomp = array_sum(array_map('count', $acomp));
?>
<div class="crumbs">
    <span><a href="/">Inicio</a> › <a href="/banda">Bandas</a><?php if ($t($b['LOCALIDAD'])): ?> › <a href="<?= V::e('/banda?localidad=' . rawurlencode((string) $b['LOCALIDAD'])) ?>"><?= V::e($b['LOCALIDAD']) ?></a><?php endif; ?> › B-<?= $bid ?></span>
</div>

<article class="record">
    <span class="eyebrow">Banda<?php if ($t($b['LOCALIDAD'])): ?> · <?= V::e($b['LOCALIDAD']) ?><?php endif; ?></span>
    <h1><?= V::e($b['NOMBRE_BREVE']) ?></h1>

<?php
/* Rediseño 2026-12-b: las cifras de la banda salen de la rejilla de datos y
   pasan a una fila de destacados. Cada uno es un enlace a su sección. */
$anioHoy = (int) date('Y');
$enActivo = $fund > 1800 && $ext <= 1800 && count($etapas) <= 1;
$nAcompTotal = (int) ($nAcomp ?? 0);
/* Estrenos por década y compositores más estrenados (para el gráfico y la
   lista de la sección «Marchas estrenadas»). */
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
/* Con décadas de más de un siglo, «'00» es ambiguo (1900 o 2000): se escribe el año. */
$variosSiglos = count(array_unique(array_map(static fn(int $d): int => intdiv($d, 100), array_keys($porDecada)))) > 1;
$maxAut = $topAutores !== [] ? reset($topAutores)['n'] : 0;
?>
    <div class="destacados">
<?php if ($fund > 1800): ?>
        <a class="destacado destacado-principal" href="#formaciones">
            <b><?= $fund ?></b>
            <span><?= $enActivo ? 'Fundación · ' . ($anioHoy - $fund) . ' años en activo' : 'Año de fundación' ?></span>
        </a>
<?php endif; ?>
        <a class="destacado" href="#estrenos">
            <b><?= $num($nMarchas) ?></b>
            <span><?= $nMarchas === 1 ? 'marcha estrenada' : 'marchas estrenadas' ?></span>
        </a>
<?php if ($nDiscos > 0): ?>
        <a class="destacado" href="#discografia">
            <b><?= $num($nDiscos) ?></b>
            <span><?= $nDiscos === 1 ? 'disco propio' : 'discos propios' ?></span>
        </a>
<?php endif; ?>
<?php if ($nAcompTotal > 0): ?>
        <a class="destacado" href="#acompanamientos">
            <b><?= $num($nAcompTotal) ?></b>
            <span><?= $nAcompTotal === 1 ? 'acompañamiento' : 'acompañamientos' ?></span>
        </a>
<?php endif; ?>
    </div>

<?php /* Solo si la ficha no cabe en pantalla (ver marcha_detail.php). */ ?>
<?php if ($nMarchas + $nDiscos + count($acomp) >= 12): ?>
    <nav class="rectabs" aria-label="Secciones de la ficha">
        <a href="#datos">Datos</a>
        <a href="#formaciones">Formaciones</a>
<?php if ($nDiscos > 0): ?>
        <a href="#discografia">Discografía (<?= $num($nDiscos) ?>)</a>
<?php endif; ?>
        <a href="#estrenos">Estrenos (<?= $num($nMarchas) ?>)</a>
<?php if ($nAcomp > 0): ?>
        <a href="#acompanamientos">Acompañamientos (<?= $num($nAcomp) ?>)</a>
<?php endif; ?>
    </nav>
<?php endif; ?>

    <dl class="desc" id="datos">
<?php if ($t($b['NOMBRE_COMPLETO'])): ?>
        <div class="f"><dt>Nombre completo</dt><dd><?= V::e($b['NOMBRE_COMPLETO']) ?></dd></div>
<?php endif; ?>
<?php if ($t($b['LOCALIDAD'])): ?>
        <div class="f"><dt>Localidad</dt><dd><?= V::e($b['LOCALIDAD']) ?><?php if ($t($b['PROVINCIA'])): ?> (<?= V::e($b['PROVINCIA']) ?>)<?php endif; ?></dd></div>
<?php endif; ?>
<?php if (count($etapas) > 1): ?>
        <div class="f"><dt>Actividad</dt><dd><?= V::e(implode(' · ', array_map(static fn(array $e): string => $yrs($e['ANIO_INICIO'], $e['ANIO_FIN']), $etapas))) ?></dd></div>
<?php else: ?>
<?php /* La fundación va en los destacados de arriba. */ ?>
<?php if ($ext > 1800): ?>
        <div class="f"><dt>Extinción</dt><dd><?= $ext ?></dd></div>
<?php endif; ?>
<?php endif; ?>
<?php if ($t($b['DIR_MUS_ACTUAL'] ?? null)): ?>
        <div class="f"><dt>Dir. musical</dt><dd><?= V::e($b['DIR_MUS_ACTUAL']) ?></dd></div>
<?php endif; ?>
<?php if ($t($b['DIRECTOR_ACTUAL'] ?? null)): ?>
        <div class="f"><dt>Director</dt><dd><?= V::e($b['DIRECTOR_ACTUAL']) ?></dd></div>
<?php endif; ?>
<?php $webUrl = H::externalUrl($b['WEB'] ?? null); if ($t($webUrl)): ?>
        <div class="f"><dt>Web</dt><dd><a href="<?= V::e($webUrl) ?>" rel="noopener" target="_blank"><?= V::e(preg_replace('#^https?://#', '', (string) $webUrl)) ?> ↗</a></dd></div>
<?php endif; ?>
    </dl>
    <?= H::streaming($enlaces ?? []) ?>

    <div class="shead" id="formaciones">
        <h2>Formaciones</h2>
        <span class="n"><?= $nSuc === 1 ? '1 formación' : $nSuc . ' sucesivas' ?><?php if ($nJuv > 0): ?> · <?= $nJuv ?> juvenil<?= $nJuv > 1 ? 'es' : '' ?><?php endif; ?></span>
    </div>
    <ul class="lnB">
<?php foreach ($filas as [$cls, $fid, $nombre, $anios, $nEstF]): ?>
        <li class="<?= $cls ?>">
<?php if ($fid !== null): ?>
            <a class="nm" href="<?= V::e(S::buildDetailPath('banda', $fid, $nombre)) ?>"><?= V::e($nombre) ?></a>
<?php else: ?>
            <span class="nm"><?= V::e($nombre) ?></span>
<?php endif; ?>
<?php if ($nEstF !== null && (int) $nEstF > 0): ?>
            <span class="cnt2">(<?= $num($nEstF) ?> estreno<?= (int) $nEstF > 1 ? 's' : '' ?>)</span>
<?php endif; ?>
            <span class="lead"></span>
            <span class="yr"><?= V::e($anios) ?></span>
        </li>
<?php endforeach; ?>
    </ul>

<?php if ($nDiscos > 0): ?>
    <div class="shead" id="discografia">
        <h2>Discografía propia</h2>
        <span class="n"><?= $num($nDiscos) ?> discos · orden cronológico</span>
    </div>
<?php /* Rediseño 2026-12: la discografía propia pasa de tabla a rejilla de
         portadas. Son pocos discos por banda y ya van en orden cronológico,
         así que la ordenación de la tabla no se echa de menos; la portada sí
         ayuda a reconocer el disco. Sin portada, queda el hueco con el icono
         (H::cover oculta la imagen que no existe). */ ?>
    <ul class="disco-grid">
<?php foreach ($b['discos'] as $d): $anio = (int) ($d['FECHA_CD'] ?? 0); ?>
        <li><a class="disco-card" href="<?= V::e(S::buildDetailPath('disco', $d['ID_DISCO'], (string) $d['NOMBRE_CD'])) ?>">
            <span class="disco-card-cover"><?= H::cover(H::coverSrc((int) $d['ID_DISCO']), "Portada del disco '" . $d['NOMBRE_CD'] . "'") ?></span>
            <span class="disco-card-t"><?= V::e($d['NOMBRE_CD']) ?></span>
            <span class="disco-card-m"><?= $anio > 1800 ? $anio . ' · ' : '' ?><?= (int) $d['PISTAS'] ?> pistas</span>
        </a></li>
<?php endforeach; ?>
    </ul>
<?php endif; ?>

    <div class="shead" id="estrenos">
        <h2>Marchas estrenadas</h2>
<?php if ($nMarchas > 0): ?>
        <span class="n" id="est-count"><?= $num($nMarchas) ?> · más recientes primero</span>
<?php endif; ?>
    </div>
<?php if ($nMarchas === 0): ?>
    <p class="bio-empty">Sin estrenos documentados.</p>
<?php else: ?>
<?php if (count($porDecada) > 1 || count($topAutores) > 1): ?>
    <div class="resumen-estrenos">
<?php if (count($porDecada) > 1): ?>
        <div class="decadas<?= $variosSiglos ? ' siglos' : '' ?>" data-decadas="est-table" data-count="est-count">
            <p class="resumen-t">Por décadas <span class="resumen-ayuda">pulsa una para ver solo sus marchas</span></p>
            <div class="decadas-barras">
<?php foreach ($porDecada as $dec => $n): ?>
                <button type="button" class="decada" data-dec="<?= (int) $dec ?>" aria-pressed="false" aria-label="Años <?= (int) $dec ?>: <?= (int) $n ?> marcha<?= $n === 1 ? '' : 's' ?>" title="<?= (int) $n ?> marcha<?= $n === 1 ? '' : 's' ?> en los <?= (int) $dec ?>">
                    <span class="decada-n"><?= (int) $n ?></span>
                    <span class="decada-barra" style="height:<?= max(6, (int) round($n / $maxDec * 100)) ?>%"></span>
                    <span class="decada-l"><?= $variosSiglos ? (int) $dec : "'" . substr((string) $dec, 2) ?></span>
                </button>
<?php endforeach; ?>
            </div>
        </div>
<?php endif; ?>
<?php if (count($topAutores) > 1): ?>
        <div class="top-autores">
            <p class="resumen-t">Compositores más estrenados</p>
            <ol>
<?php foreach ($topAutores as $aid => $ta): ?>
                <li><a href="<?= V::e(S::buildDetailPath('autor', $aid, $ta['nombre'])) ?>">
                    <span class="top-nombre"><?= V::e($ta['nombre']) ?></span>
                    <span class="top-n"><?= (int) $ta['n'] ?></span>
                    <span class="top-barra"><span style="width:<?= (int) round($ta['n'] / $maxAut * 100) ?>%"></span></span>
                </a></li>
<?php endforeach; ?>
            </ol>
        </div>
<?php endif; ?>
    </div>
<?php endif; ?>
    <details class="collapse" id="est-detalle"<?= $nMarchas <= 30 ? ' open' : '' ?>>
    <summary class="collapse-title"><?= $nMarchas === 1 ? 'La marcha' : 'Las ' . $num($nMarchas) . ' marchas' ?></summary>
    <div class="collapse-content">
<?php if ($nMarchas >= 8): ?>
    <input class="filter est-filter" type="text" placeholder="filtrar…" aria-label="Filtrar marchas estrenadas" data-filter="est-table" data-count="est-count" data-total="<?= $nMarchas ?>">
<?php endif; ?>
    <div class="scrollx">
    <table class="reg apila" id="est-table" data-sortable>
        <thead><tr>
            <th>Marcha <span class="ar">↕</span></th>
            <th data-type="num">Año <span class="ar">↕</span></th>
            <th>Compositor <span class="ar">↕</span></th>
            <th class="num" data-type="num">Grab. <span class="ar">↕</span></th>
        </tr></thead>
        <tbody>
<?php foreach ($b['marchas'] as $m): ?>
            <tr data-dec="<?= $t($m['FECHA']) ? intdiv((int) $m['FECHA'], 10) * 10 : '' ?>">
                <td class="ap-t"><a href="<?= V::e(S::buildDetailPath('marcha', $m['ID_MARCHA'], (string) $m['TITULO'])) ?>"><?= V::e($m['TITULO']) ?></a></td>
                <td class="ap-d"><?= $t($m['FECHA']) ? (int) $m['FECHA'] : '—' ?></td>
                <td class="c2 ap-l">
<?php foreach ($m['AUTOR'] as $a): ?>
                    <div><a href="<?= V::e(S::buildDetailPath('autor', $a['autorId'], (string) $a['nombre'])) ?>"><?= V::e($a['nombre']) ?></a></div>
<?php endforeach; ?>
                </td>
                <td class="num ap-m<?= (int) $m['N_GRAB'] > 0 ? '' : ' ap-v' ?>" data-l="Grabaciones"><?= (int) $m['N_GRAB'] ?></td>
            </tr>
<?php endforeach; ?>
        </tbody>
    </table>
    </div>
    </div>
    </details>
<?php endif; ?>

<?php if ($nAcomp > 0): ?>
    <div class="shead" id="acompanamientos">
        <h2>Acompañamientos</h2>
        <span class="n"><?= $num($nAcomp) ?> · más recientes primero</span>
    </div>
    <div class="stack acomp-anios">
<?php $abierto = true; foreach ($acomp as $anio => $filasAnio): ?>
        <details class="collapse"<?= $abierto ? ' open' : '' ?>>
            <summary class="collapse-title"><span class="acomp-anio"><?= (int) $anio ?></span><span class="acomp-n"><?= count($filasAnio) ?> <?= count($filasAnio) === 1 ? 'salida' : 'salidas' ?></span></summary>
            <div class="collapse-content">
                <div class="scrollx">
                <table class="reg">
                    <thead><tr>
                        <th>Día</th>
                        <th>Hermandad</th>
                        <th>Localidad</th>
                    </tr></thead>
                    <tbody>
<?php foreach ($filasAnio as $f): $locUrl = '/acompanamientos/' . S::slugify((string) $f['LOCALIDAD']); ?>
                        <tr>
                            <td><?= $f['DIA'] !== null ? V::e($f['DIA']) : '<span class="muted">—</span>' ?></td>
                            <td><a href="<?= V::e($locUrl . ($f['EN_NOMINA'] ? '#h-' . $f['HERMANDAD_SLUG'] : '')) ?>"><?= V::e($f['HERMANDAD']) ?></a></td>
                            <td class="c2"><a href="<?= V::e($locUrl) ?>"><?= V::e($f['LOCALIDAD_NOMBRE']) ?></a></td>
                        </tr>
<?php endforeach; ?>
                    </tbody>
                </table>
                </div>
            </div>
        </details>
<?php $abierto = false; endforeach; ?>
    </div>
<?php endif; ?>

    <div class="ids">
<?php if (!empty($url)): ?>
        <span>permalink: <?= V::e(preg_replace('#^https?://#', '', (string) $url)) ?></span>
<?php endif; ?>
    </div>
</article>
