<?php use App\View as V; use App\Slug as S; use App\Html as H; use App\Pages as P; use App\EnlaceRepo as ER;
/** @var array<string,mixed> $m
 *  @var array{original: array<string,string>, actual: array<string,string>} $enlaces */
/** @var string|null $url  URL canónica absoluta (permalink) */
/** @var list<array<string,mixed>> $relacionadas  Repo::marchasRelacionadas */

// "truthy" al estilo JS: null, '', 0, 0.0 y false son falsos; '0' (string) es verdadero.
$t = static fn($v): bool => !($v === null || $v === '' || $v === 0 || $v === 0.0 || $v === false);

$num = static fn($n): string => number_format((int) $n, 0, ',', '.');

/** 208 → "3 min 28 s" */
$dur = static function ($seg): string {
    $s = (int) $seg;
    return $s > 0 ? intdiv($s, 60) . ' min ' . str_pad((string) ($s % 60), 2, '0', STR_PAD_LEFT) . ' s' : '';
};

/** Forma de lectura: "Nombre Apellidos" (o lo que exista). En la ficha se lee
 *  de corrido, así que no se invierte al estilo catálogo ("Apellidos, Nombre"). */
$autoridad = static function (array $a): string {
    $ap = trim((string) ($a['APELLIDOS'] ?? ''));
    $no = trim((string) ($a['NOMBRE'] ?? ''));
    if ($ap !== '' && $no !== '') return $no . ' ' . $ap;
    return $no !== '' ? $no : $ap;
};

$mid = (int) $m['ID_MARCHA'];
$tipo = $t($m['TIPO'] ?? null) ? ucfirst(mb_strtolower((string) $m['TIPO'])) : 'Marcha';
$estilo = match ($m['ESTILO'] ?? null) {
    'CCTT' => 'Cornetas y Tambores',
    'AM' => 'Agrupación Musical',
    default => '',
};
$duracion = $dur($m['DURACION_SEG'] ?? 0);
$autores = $m['AUTORES_FICHA'] ?? [];

// Localidad (Provincia) — se muestra pegada a la dedicatoria, no como fila
// propia. La provincia se omite si coincide con la localidad ("Sevilla").
$localidad = '';
if ($t($m['LOCALIDAD'])) {
    $mismaProvincia = $t($m['PROVINCIA']) && mb_strtolower((string) $m['PROVINCIA'], 'UTF-8') === mb_strtolower((string) $m['LOCALIDAD'], 'UTF-8');
    $localidad = (string) $m['LOCALIDAD'] . ($t($m['PROVINCIA']) && !$mismaProvincia ? ' (' . $m['PROVINCIA'] . ')' : '');
} elseif ($t($m['PROVINCIA'])) {
    $localidad = (string) $m['PROVINCIA'];
}

/* La BD abrevia el tipo de corporación al estilo del boletín impreso
   ("Hdad", "Cofr.", "Agrup Parr"). En la ficha se escriben enteras: el
   visitante no tiene por qué saber la jerga. Solo toca la palabra suelta —
   "Cofrentes" o "Hdades" no se ven afectados. */
$expandir = static fn(string $s): string => (string) preg_replace(
    ['/\bAgrup\.?\s*Parr\.?(?!\p{L})/iu', '/\bHdad\.?(?!\p{L})/iu', '/\bCofr\.?(?!\p{L})/iu'],
    ['Agrupación Parroquial', 'Hermandad', 'Cofradía'],
    $s
);

// Notas: la BD guarda '<br>' literales; se escapan y se restauran solo esos saltos.
$notas = '';
if ($t($m['DETALLES_MARCHA'])) {
    $notas = str_replace(['&lt;br&gt;', '&lt;br/&gt;', '&lt;br /&gt;'], '<br>', V::e($m['DETALLES_MARCHA']));
}

$nGrab = (int) $m['discosLength'];
// FECHA puede venir normalizada a 's/f': solo los años reales enlazan a su hub.
$anioOk = preg_match('/^\d{4}$/', (string) $m['FECHA']) === 1;
?>
<div class="crumbs">
    <span><a href="/">Inicio</a> › <a href="/marcha">Marchas</a><?php if ($anioOk): ?> › <a href="<?= V::e(P::anioHubPath((string) $m['FECHA'])) ?>"><?= V::e($m['FECHA']) ?></a><?php endif; ?> › M-<?= $mid ?></span>
</div>

<article class="record record-partitura">
<?php /* Cabecera de partitura: como en la primera página de un papel de
         atril, el género arriba a la izquierda, el autor y el año arriba a la
         derecha, el título centrado y, debajo, el pentagrama. */
$partAutores = V::listaY(array_map(static fn(array $a): string => trim(($a['NOMBRE'] ?? '') . ' ' . ($a['APELLIDOS'] ?? '')), $autores)); ?>
    <div class="partitura-linea">
        <span class="eyebrow"><?= V::e(implode(' · ', array_filter([$tipo === 'Marcha procesional' ? 'Marcha' : $tipo, $estilo]))) ?></span>
        <span class="partitura-autor"><?= V::e($partAutores) ?><?php if ($anioOk): ?><?= $partAutores !== '' ? ', ' : '' ?><?= V::e((string) $m['FECHA']) ?><?php endif; ?></span>
    </div>
    <h1><?= V::e($m['TITULO']) ?></h1>
    <div class="pentagrama" aria-hidden="true"></div>

<?php
/* Sección Escuchar: una sola botonera homogénea, y partida en dos pestañas
   (original / actual) cuando la marcha lleva ya bastantes años sobre la calle
   y sus grabaciones de época y actuales no se parecen. Ver Html::escuchar. */
$enl = $enlaces ?? ['original' => [], 'actual' => []];
$anioMarcha = $anioOk ? (int) $m['FECHA'] : null;
$escuchar = H::escuchar($enl, $m['AUDIO'] ?? null, ER::admiteVersiones($anioMarcha), $mid);
$hayEscuchar = $escuchar !== '';
?>
<?php /* Las anclas solo se pintan si la ficha no cabe en pantalla. Con pocas
         grabaciones llevaban a secciones visibles sin desplazarse: ruido. */ ?>
<?php if ($nGrab >= 12): ?>
    <nav class="rectabs" aria-label="Secciones de la ficha">
        <a href="#datos">Datos</a>
<?php if ($hayEscuchar): ?>
        <a href="#escuchar">Escuchar</a>
<?php endif; ?>
        <a href="#grabaciones">Grabaciones (<?= $num($nGrab) ?>)</a>
    </nav>
<?php endif; ?>

    <dl class="desc" id="datos">
<?php /* Una fila por dato. Compositores comparten fila (uno por línea dentro
         del <dd>). Grabaciones se elimina: la sección de abajo ya muestra el
         recuento. Dedicatoria lleva la localidad a continuación en la misma
         celda. Tipo se omite casi siempre (ver condición al final). */ ?>
<?php if ($autores !== []): ?>
        <div class="f"><dt><?= count($autores) > 1 ? 'Compositores' : 'Compositor' ?></dt><dd><?php foreach ($autores as $i => $a): ?><?= $i > 0 ? '<br>' : '' ?><a href="<?= V::e(S::buildDetailPath('autor', $a['ID_AUTOR'], trim(($a['NOMBRE'] ?? '') . ' ' . ($a['APELLIDOS'] ?? '')))) ?>"><?= V::e($autoridad($a)) ?></a><?php if ((int) $a['N_MARCHAS'] > 1): ?> <span class="cnt"><?= $num($a['N_MARCHAS']) ?> marchas compuestas</span><?php endif; ?><?php endforeach; ?></dd></div>
<?php endif; ?>
<?php if ($t($m['BANDA_ESTRENO'])): ?>
        <div class="f"><dt>Estrenada por</dt><dd><a href="<?= V::e(S::buildDetailPath('banda', $m['BANDA_ESTRENO'], (string) $m['BANDA_NOMBRE'])) ?>"><?= V::e($m['BANDA_NOMBRE']) ?></a><?php if ($t($m['BANDA_LOC'])): ?>, <?= V::e($m['BANDA_LOC']) ?><?php endif; ?><?php if ((int) $m['BANDA_ESTRENOS'] > 1): ?> <span class="cnt"><?= $num($m['BANDA_ESTRENOS']) ?> marchas estrenadas</span><?php endif; ?></dd></div>
<?php endif; ?>
<?php if ($t($m['FECHA'])): ?>
        <div class="f"><dt>Año</dt><dd><?= V::e($m['FECHA']) ?></dd></div>
<?php endif; ?>
<?php $hayDedic = $t($m['DEDICATORIA']) && $m['DEDICATORIA'] !== '0'; ?>
<?php if ($hayDedic): ?>
        <div class="f"><dt>Dedicatoria</dt><dd><?= V::e($expandir((string) $m['DEDICATORIA'])) ?><?php if ($localidad !== ''): ?>, <?= V::e($localidad) ?><?php endif; ?></dd></div>
<?php elseif ($localidad !== ''): ?>
        <div class="f"><dt>Localidad</dt><dd><?= V::e($localidad) ?></dd></div>
<?php endif; ?>
<?php if ($estilo !== ''): ?>
        <div class="f"><dt>Estilo</dt><dd><?= V::e($estilo) ?></dd></div>
<?php endif; ?>
<?php if ($duracion !== ''): ?>
        <div class="f"><dt>Duración</dt><dd><?= V::e($duracion) ?></dd></div>
<?php endif; ?>
<?php if ($t($m['TIPO']) && mb_strtolower($tipo, 'UTF-8') !== 'marcha procesional'): ?>
        <div class="f"><dt>Tipo</dt><dd><?= V::e($tipo) ?></dd></div>
<?php endif; ?>
    </dl>

<?php /* Escuchar va abierto: es lo que la mayoría de visitantes viene a hacer.
         Plegado tras un <details> se llevaba un clic el contenido principal de
         la ficha. Ya no hay reproductor incrustado: todas las escuchas son
         botones idénticos, así que no se carga nada de terceros hasta que el
         visitante decide irse al servicio. */ ?>
<?php if ($hayEscuchar): ?>
    <div class="shead" id="escuchar"><h2>Escuchar</h2></div>
    <?= $escuchar ?>
<?php endif; ?>

<?php if ($notas !== ''): ?>
    <div class="shead"><h2>Notas</h2></div>
    <p class="notas"><?= $notas ?></p>
<?php endif; ?>

    <div class="shead" id="grabaciones">
        <h2>Grabaciones</h2>
<?php if ($nGrab > 0): ?>
        <span class="n" id="grab-count"><?= $num($nGrab) ?> · orden cronológico</span>
<?php if ($nGrab >= 8): ?>
        <input class="filter" type="text" placeholder="filtrar grabaciones…" aria-label="Filtrar grabaciones" data-filter="grab-table" data-count="grab-count" data-total="<?= $nGrab ?>">
<?php endif; ?>
<?php endif; ?>
    </div>
<?php if ($nGrab === 0): ?>
    <p class="bio-empty">Aún sin grabaciones documentadas.</p>
<?php else: ?>
<?php /* Ordenar una tabla de dos filas no ordena nada: con menos de tres
         grabaciones la cabecera se queda quieta y sin flechas. */
$ordenable = count($m['discos']) > 2; ?>
    <div class="scrollx">
    <table class="reg apila" id="grab-table"<?= $ordenable ? ' data-sortable' : '' ?>>
        <thead><tr>
            <th data-type="num">Año<?php if ($ordenable): ?> <span class="ar">↕</span><?php endif; ?></th>
            <th>Grabación<?php if ($ordenable): ?> <span class="ar">↕</span><?php endif; ?></th>
            <th>Banda<?php if ($ordenable): ?> <span class="ar">↕</span><?php endif; ?></th>
            <th data-type="num">Duración<?php if ($ordenable): ?> <span class="ar">↕</span><?php endif; ?></th>
        </tr></thead>
        <tbody>
<?php foreach ($m['discos'] as $d):
    $anio = (int) ($d['FECHA_CD'] ?? 0);
?>
            <tr>
                <td class="ap-d"><?= $anio > 1800 ? $anio : '—' ?></td>
                <td class="ap-t"><a href="<?= V::e(S::buildDetailPath('disco', $d['ID_DISCO'], (string) $d['NOMBRE_CD'])) ?>"><?= V::e($d['NOMBRE_CD']) ?></a></td>
                <td class="c2 ap-l"><?php if ($t($d['ID_BANDA'])): ?><a href="<?= V::e(S::buildDetailPath('banda', $d['ID_BANDA'], (string) $d['BANDA_BREVE'])) ?>"><?= V::e($d['BANDA_BREVE']) ?></a><?php if ($t($d['BANDA_LOC'])): ?> - <?= V::e($d['BANDA_LOC']) ?><?php endif; ?><?php else: ?><span class="muted">—</span><?php endif; ?></td>
                <?php /* La duración mostrada es la REAL del track. Si la grabación
                         abre con intro de percusión (~40 s de tambores), se marca
                         con el icono para explicar por qué es más larga que las
                         demás; el descuento solo se aplica al calcular la mediana. */ ?>
                <td class="ap-m<?= empty($d['DURACION_SEG']) ? ' ap-v' : '' ?>" data-l="Duración"><?php if (!empty($d['DURACION_SEG'])): ?>
                    <?= gmdate('i:s', (int) $d['DURACION_SEG']) ?><?php if (!empty($d['PERCUSION'])): ?><span class="perc" role="img" title="Empieza con introducción de percusión (unos 40 s de tambores antes de la marcha)" aria-label="Con introducción de percusión"><svg viewBox="0 0 32 32" width="16" height="16" fill="currentColor" aria-hidden="true"><path d="M 27.1875 5.09375 L 16.125 10.34375 C 15.804688 10.128906 15.414063 10 15 10 C 13.894531 10 13 10.894531 13 12 C 13 13.105469 13.894531 14 15 14 C 16.050781 14 16.921875 13.1875 17 12.15625 L 23.0625 9.28125 C 24.878906 10.046875 26 11.046875 26 12 C 26 13.886719 21.722656 16 16 16 C 10.277344 16 6 13.886719 6 12 C 6 10.113281 10.277344 8 16 8 C 16.171875 8 16.328125 7.996094 16.5 8 L 20.03125 6.34375 C 18.777344 6.132813 17.433594 6 16 6 C 9.160156 6 4 8.578125 4 12 L 4 22 C 4 22.988281 4.445313 23.894531 5.125 24.625 C 5.804688 25.355469 6.730469 25.945313 7.8125 26.4375 C 9.976563 27.421875 12.839844 28 16 28 C 19.160156 28 22.023438 27.421875 24.1875 26.4375 C 25.269531 25.945313 26.195313 25.355469 26.875 24.625 C 27.554688 23.894531 28 22.988281 28 22 L 28 12 C 28 10.523438 27.023438 9.210938 25.375 8.1875 L 28.03125 6.90625 Z M 6 15.40625 C 7.015625 16.171875 8.378906 16.800781 10 17.25 L 10 25.15625 C 9.5 25 9.042969 24.816406 8.625 24.625 C 7.71875 24.210938 7.027344 23.714844 6.59375 23.25 C 6.160156 22.785156 6 22.394531 6 22 Z M 26 15.40625 L 26 22 C 26 22.394531 25.839844 22.785156 25.40625 23.25 C 24.972656 23.714844 24.28125 24.210938 23.375 24.625 C 22.957031 24.816406 22.5 25 22 25.15625 L 22 17.25 C 23.621094 16.800781 24.984375 16.171875 26 15.40625 Z M 12 17.6875 C 13.242188 17.894531 14.582031 18 16 18 C 17.417969 18 18.757813 17.894531 20 17.6875 L 20 25.625 C 18.769531 25.855469 17.421875 26 16 26 C 14.578125 26 13.230469 25.855469 12 25.625 Z"/></svg></span><?php endif; ?>
                <?php else: ?><span class="muted">—</span><?php endif; ?></td>
            </tr>
<?php endforeach; ?>
        </tbody>
    </table>
    </div>
<?php endif; ?>

<?php if (!empty($relacionadas)): ?>
    <div class="shead"><h2>Marchas relacionadas</h2></div>
    <ul class="vease">
<?php foreach ($relacionadas as $r): ?>
        <li><a href="<?= V::e(S::buildDetailPath('marcha', $r['ID_MARCHA'], (string) $r['TITULO'])) ?>"><?= V::e($r['TITULO']) ?></a><?php if ($r['AUTOR'] !== []): ?> — <?= V::e(V::listaY(array_map(static fn(array $a): string => (string) $a['nombre'], $r['AUTOR']))) ?><?php endif; ?><?php if (preg_match('/^\d{4}$/', (string) $r['FECHA']) === 1): ?> <span class="cnt"><?= V::e($r['FECHA']) ?></span><?php endif; ?></li>
<?php endforeach; ?>
    </ul>
<?php endif; ?>

<?php
$vease = [];
foreach ($autores as $a) {
    $p = S::buildDetailPath('autor', $a['ID_AUTOR'], trim(($a['NOMBRE'] ?? '') . ' ' . ($a['APELLIDOS'] ?? '')));
    $label = (int) $a['N_MARCHAS'] > 1
        ? 'las ' . $num($a['N_MARCHAS']) . ' marchas del compositor'
        : 'ficha del compositor';
    $vease[] = '<a href="' . V::e($p) . '">' . V::e($autoridad($a)) . '</a> — ' . $label . ' <span class="cnt">A-' . (int) $a['ID_AUTOR'] . '</span>';
}
if ($t($m['BANDA_ESTRENO']) && (int) $m['BANDA_ESTRENOS'] > 1) {
    $p = S::buildDetailPath('banda', $m['BANDA_ESTRENO'], (string) $m['BANDA_NOMBRE']);
    $vease[] = '<a href="' . V::e($p) . '">' . V::e($m['BANDA_NOMBRE']) . '</a> — los ' . $num($m['BANDA_ESTRENOS']) . ' estrenos de la banda <span class="cnt">B-' . (int) $m['BANDA_ESTRENO'] . '</span>';
}
if ($anioOk && (int) $m['N_MISMO_ANIO'] > 1) {
    $vease[] = '<a href="' . V::e(P::anioHubPath((string) $m['FECHA'])) . '">Marchas del año ' . V::e($m['FECHA']) . '</a> <span class="cnt">' . $num($m['N_MISMO_ANIO']) . ' registros</span>';
}
if ($estilo !== '' && (int) ($m['N_MISMO_ESTILO'] ?? 0) > 1 && ($estiloHub = P::estiloHubPath((string) $m['ESTILO'])) !== null) {
    $vease[] = '<a href="' . V::e($estiloHub) . '">Marchas de ' . V::e(mb_strtolower($estilo, 'UTF-8')) . '</a> <span class="cnt">' . $num($m['N_MISMO_ESTILO']) . ' registros</span>';
}
if ($t($m['PROVINCIA']) && (int) $m['N_MISMA_PROV'] > 1) {
    $vease[] = '<a href="' . V::e(P::provinciaHubPath((string) $m['PROVINCIA'])) . '">Marchas de la provincia de ' . V::e($m['PROVINCIA']) . '</a> <span class="cnt">' . $num($m['N_MISMA_PROV']) . ' registros</span>';
}
?>
<?php if ($vease !== []): ?>
    <div class="shead"><h2>Véase también</h2></div>
    <ul class="vease">
<?php foreach ($vease as $vs): ?>
        <li><?= $vs ?></li>
<?php endforeach; ?>
    </ul>
<?php endif; ?>

    <div class="ids">
<?php if (!empty($url)): ?>
        <span>permalink: <a href="<?= V::e($url) ?>"><?= V::e(preg_replace('#^https?://#', '', (string) $url)) ?></a></span>
<?php endif; ?>
    </div>
</article>
