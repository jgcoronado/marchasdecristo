<?php use App\View as V; use App\Slug as S; use App\Html as H; use App\Pages as P; use App\EnlaceRepo as ER;
/** @var array<string,mixed> $m
 *  @var array{original: array<string,string>, actual: array<string,string>} $enlaces
 *  @var string|null $url  URL canónica absoluta (permalink)
 *  @var list<array<string,mixed>> $relacionadas  Repo::marchasRelacionadas, 8 como mucho */

// "truthy" al estilo JS: null, '', 0, 0.0 y false son falsos; '0' (string) es verdadero.
$t = static fn($v): bool => !($v === null || $v === '' || $v === 0 || $v === 0.0 || $v === false);
$num = static fn($n): string => number_format((int) $n, 0, ',', '.');
$enlace = static fn(string $tipo, mixed $id, string $nombre): string =>
    '<a href="' . V::e(S::buildDetailPath($tipo, $id, $nombre)) . '">' . V::e($nombre) . '</a>';

$mid = (int) $m['ID_MARCHA'];
$tipo = $t($m['TIPO'] ?? null) ? mb_strtoupper(mb_substr((string) $m['TIPO'], 0, 1, 'UTF-8'), 'UTF-8') . mb_strtolower(mb_substr((string) $m['TIPO'], 1, null, 'UTF-8'), 'UTF-8') : '';
$estilo = match ($m['ESTILO'] ?? null) {
    'CCTT' => 'Cornetas y Tambores',
    'AM' => 'Agrupación Musical',
    default => '',
};
$autores = $m['AUTORES_FICHA'] ?? [];
$anio = H::anio($m['FECHA']);

// Ubicación: "Localidad (Provincia)"; la provincia se omite si coincide ("Sevilla").
$ubicacion = '';
if ($t($m['LOCALIDAD'])) {
    $misma = $t($m['PROVINCIA']) && mb_strtolower((string) $m['PROVINCIA'], 'UTF-8') === mb_strtolower((string) $m['LOCALIDAD'], 'UTF-8');
    $ubicacion = $m['LOCALIDAD'] . ($t($m['PROVINCIA']) && !$misma ? ' (' . $m['PROVINCIA'] . ')' : '');
} elseif ($t($m['PROVINCIA'])) {
    $ubicacion = (string) $m['PROVINCIA'];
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
$notas = $t($m['DETALLES_MARCHA'])
    ? str_replace(['&lt;br&gt;', '&lt;br/&gt;', '&lt;br /&gt;'], '<br>', V::e($m['DETALLES_MARCHA'])) : '';

$nGrab = (int) $m['discosLength'];
$destacadas = array_slice($relacionadas, 0, 5);
$nRel = count($relacionadas);

$pestanas = ['datos' => 'Datos', 'grabaciones' => 'Grabaciones (' . $num($nGrab) . ')'];
// Con cinco o menos, la pestaña repetiría lo que ya enseña Datos.
if ($nRel > 5) $pestanas['relacionadas'] = "Relacionadas ($nRel)";

// "Véase también": listados del catálogo a los que pertenece la marcha. El
// autor y la banda ya están enlazados en los datos.
$vease = [];
if ($anio !== '' && (int) $m['N_MISMO_ANIO'] > 1) {
    $vease[] = [P::anioHubPath($anio), "Marchas del año $anio", (int) $m['N_MISMO_ANIO']];
}
if ($estilo !== '' && (int) ($m['N_MISMO_ESTILO'] ?? 0) > 1 && ($estiloHub = P::estiloHubPath((string) $m['ESTILO'])) !== null) {
    $vease[] = [$estiloHub, 'Marchas de ' . mb_strtolower($estilo, 'UTF-8'), (int) $m['N_MISMO_ESTILO']];
}
if ($t($m['PROVINCIA']) && (int) $m['N_MISMA_PROV'] > 1) {
    $vease[] = [P::provinciaHubPath((string) $m['PROVINCIA']), 'Marchas de la provincia de ' . $m['PROVINCIA'], (int) $m['N_MISMA_PROV']];
}

$celdaAutor = static fn(array $r): string => V::e(implode(', ', array_map(static fn(array $a): string => (string) $a['nombre'], $r['AUTOR'])));
$celdaBanda = static fn(array $r): string => (int) ($r['BANDA_ESTRENO'] ?? 0) > 0 && !empty($r['BANDA_BREVE'])
    ? V::e($r['BANDA_BREVE'] . (!empty($r['BANDA_LOC']) ? ' (' . $r['BANDA_LOC'] . ')' : '')) : '';
?>
<article class="ficha">
<?= V::capture('_ficha_cab', [
    'ruta' => [['Inicio', '/'], ['Marchas', '/marcha'], ...($anio !== '' ? [[$anio, P::anioHubPath($anio)]] : []), ["M-$mid", null]],
    'titulo' => (string) $m['TITULO'], 'pestanas' => $pestanas,
]) ?>

<section id="datos" class="seccion activa dos" aria-label="Datos">
    <div>
    <dl class="datos">
<?php if ($autores !== []): ?>
        <?= H::dato(count($autores) > 1 ? 'Autores' : 'Autor', implode('', array_map(static function (array $a) use ($enlace, $num): string {
            $nombre = trim(($a['NOMBRE'] ?? '') . ' ' . ($a['APELLIDOS'] ?? ''));
            return '<div>' . $enlace('autor', $a['ID_AUTOR'], $nombre)
                . ((int) $a['N_MARCHAS'] > 1 ? '<span class="nota">' . $num($a['N_MARCHAS']) . ' marchas compuestas</span>' : '') . '</div>';
        }, $autores))) ?>

<?php endif; ?>
<?php if ($t($m['BANDA_ESTRENO'])): ?>
        <?= H::dato('Estrenada por', $enlace('banda', $m['BANDA_ESTRENO'], (string) $m['BANDA_NOMBRE']) . ($t($m['BANDA_LOC']) ? ', ' . V::e($m['BANDA_LOC']) : ''),
            (int) $m['BANDA_ESTRENOS'] > 1 ? $num($m['BANDA_ESTRENOS']) . ' marchas estrenadas' : '') ?>

<?php endif; ?>
<?php if ($anio !== ''): ?>
        <?= H::dato('Año composición', $anio) ?>

<?php endif; ?>
<?php if ($t($m['DEDICATORIA']) && $m['DEDICATORIA'] !== '0'): ?>
        <?= H::dato('Dedicatoria', V::e($expandir((string) $m['DEDICATORIA']))) ?>

<?php endif; ?>
<?php if ($ubicacion !== ''): ?>
        <?= H::dato('Ubicación', V::e($ubicacion)) ?>

<?php endif; ?>
<?php if ($tipo !== ''): ?>
        <?= H::dato('Tipo', V::e($tipo)) ?>

<?php endif; ?>
<?php if ($estilo !== ''): ?>
        <?= H::dato('Estilo', V::e($estilo)) ?>

<?php endif; ?>
<?php if ((int) ($m['DURACION_SEG'] ?? 0) > 0): ?>
        <?= H::dato('Duración', V::e(H::duracion($m['DURACION_SEG']))) ?>

<?php endif; ?>
<?php foreach (H::filasEscuchar($enlaces, $m['AUDIO'] ?? null, ER::admiteVersiones($anio !== '' ? (int) $anio : null)) as $rotulo => $botones): ?>
        <?= H::dato($rotulo, $botones) ?>

<?php endforeach; ?>
    </dl>
<?php if ($notas !== ''): ?>
    <h2>Notas</h2>
    <p class="prosa"><?= $notas ?></p>
<?php endif; ?>
    </div>

    <div>
<?php if ($destacadas !== []): ?>
    <h2>Marchas relacionadas</h2>
    <table class="tabla num-1" id="rel-table">
        <thead><tr><th scope="col" class="p">Marcha</th><th scope="col" class="n n1">Año</th></tr></thead>
        <tbody>
<?php foreach ($destacadas as $r): ?>
            <tr><td class="p"><?= $enlace('marcha', $r['ID_MARCHA'], (string) $r['TITULO']) ?><span class="linea"><?= $celdaAutor($r) ?></span><span class="linea"><?= $celdaBanda($r) ?></span></td><td class="n n1"><?= H::anio($r['FECHA']) ?></td></tr>
<?php endforeach; ?>
        </tbody>
    </table>
<?php endif; ?>
<?php if ($vease !== []): ?>
    <h2>Véase también</h2>
    <table class="tabla num-1">
        <thead><tr><th scope="col" class="p">Listado</th><th scope="col" class="n n1">Marchas</th></tr></thead>
        <tbody>
<?php foreach ($vease as [$href, $texto, $n]): ?>
            <tr><td class="p"><a href="<?= V::e($href) ?>"><?= V::e($texto) ?></a></td><td class="n n1"><?= $num($n) ?></td></tr>
<?php endforeach; ?>
        </tbody>
    </table>
<?php endif; ?>
    </div>
</section>

<section id="grabaciones" class="seccion" aria-label="Grabaciones">
    <h2 class="seccion-t">Grabaciones</h2>
<?php if ($nGrab === 0): ?>
    <p>Aún sin grabaciones documentadas.</p>
<?php else: ?>
<?php if ($nGrab >= 10): ?>
    <?= H::filtro('grab-table', 'Filtrar grabaciones') ?>
<?php endif; ?>
    <table class="tabla num-2 con-disco" id="grab-table" data-sortable>
        <thead><tr>
            <th scope="col" class="p">Banda</th>
            <th scope="col" class="pc">Localidad</th>
            <th scope="col" class="s">Disco</th>
            <th scope="col" class="n n1" data-type="num">Año</th>
            <th scope="col" class="n n2" data-type="num"><span class="mov">Dur.</span><span class="pc">Duración</span></th>
        </tr></thead>
        <tbody>
<?php foreach ($m['discos'] as $d): $seg = (int) ($d['DURACION_SEG'] ?? 0); ?>
            <tr>
                <td class="p"><?php if ($t($d['ID_BANDA'])): ?><?= $enlace('banda', $d['ID_BANDA'], (string) $d['BANDA_BREVE']) ?><?php if ($t($d['BANDA_LOC'])): ?><span class="linea mov"><?= V::e($d['BANDA_LOC']) ?></span><?php endif; ?><?php endif; ?></td>
                <td class="pc"><?= $t($d['ID_BANDA']) ? V::e($d['BANDA_LOC']) : '' ?></td>
                <td class="s"><?= $enlace('disco', $d['ID_DISCO'], (string) $d['NOMBRE_CD']) ?></td>
                <td class="n n1"><?= H::anio($d['FECHA_CD']) ?></td>
                <?php /* La duración es la REAL de la pista. Si la grabación abre con
                         intro de percusión (~40 s), el tambor explica por qué dura
                         más que las demás; el descuento solo se aplica al calcular
                         la mediana de la ficha. */ ?>
                <td class="n n2" data-v="<?= $seg ?>"><?= V::e(H::duracion($seg)) ?><?php if (!empty($d['PERCUSION'])): ?><span class="bajo" title="Empieza con una introducción de percusión"><?= H::icono('tambor', 'Con introducción de percusión') ?></span><?php endif; ?></td>
            </tr>
<?php endforeach; ?>
        </tbody>
    </table>
<?php endif; ?>
</section>

<?php if ($nRel > 5): ?>
<section id="relacionadas" class="seccion" aria-label="Marchas relacionadas">
    <h2 class="seccion-t">Más marchas relacionadas</h2>
    <table class="tabla num-1" data-sortable>
        <thead><tr>
            <th scope="col" class="p">Marcha</th>
            <th scope="col" class="s">Autor</th>
            <th scope="col" class="s">Banda de estreno</th>
            <th scope="col" class="n n1" data-type="num">Año</th>
        </tr></thead>
        <tbody>
<?php foreach ($relacionadas as $r): ?>
            <tr>
                <td class="p"><?= $enlace('marcha', $r['ID_MARCHA'], (string) $r['TITULO']) ?></td>
                <td class="s"><?= $celdaAutor($r) ?></td>
                <td class="s"><?= $celdaBanda($r) ?></td>
                <td class="n n1"><?= H::anio($r['FECHA']) ?></td>
            </tr>
<?php endforeach; ?>
        </tbody>
    </table>
</section>
<?php endif; ?>

<?= H::permalink($url) ?>

</article>
