<?php use App\View as V; use App\Slug as S; use App\Media as MD; use App\Html as H;
/** @var list<array<string,mixed>> $ultimas */
/** @var array{MARCHAS:int,AUTORES:int,BANDAS:int,DISCOS:int,ACOMPANAMIENTOS:?int}|null $estado */
/** @var array<string,mixed>|null $marchaDelDia */
/** @var list<array{href:string,label:string,cnt:?int,note:?string}> $sugerencias */
$num = static fn($n): string => number_format((int) $n, 0, ',', '.');
?>
<div class="portada">
    <h1>Bienvenido a Marchas de Cristo</h1>
<?php /* El buscador usa los mismos id que el de la cabecera (site-q / site-ac),
         que en la portada no se pinta (ver $searchEnCabecera en layout.php), así
         que catalog.js le engancha el autocompletado y el atajo "/" sin cambios. */ ?>
    <form class="directa site-buscar" action="/buscar" method="get" role="search" aria-label="Buscar en todo el sitio" autocomplete="off">
        <input class="campo" id="site-q" type="search" name="q" value=""
               placeholder="Marcha, compositor, banda o disco" aria-label="Buscar en el catálogo"
               role="combobox" aria-expanded="false" aria-controls="site-ac" aria-autocomplete="list" autocomplete="off">
        <button type="submit" class="boton">Buscar</button>
        <div id="site-ac" class="ac-panel" role="listbox" aria-label="Sugerencias" hidden></div>
    </form>
    <p class="prosa">La más completa base de datos de música procesional para los estilos de cornetas y tambores y
        agrupación musical de España. Desde los inicios del género hasta las marchas de más rabiosa actualidad, con la
        más completa información sobre autores, bandas y discos.</p>
<?php if ($estado):
    $cifras = [
        ['/marcha', $estado['MARCHAS'], 'marchas'],
        ['/autor', $estado['AUTORES'], 'compositores'],
        ['/banda', $estado['BANDAS'], 'bandas'],
        ['/disco', $estado['DISCOS'], 'discos'],
    ];
    if (!empty($estado['ACOMPANAMIENTOS'])) {
        $cifras[] = ['/acompanamientos', $estado['ACOMPANAMIENTOS'], 'acompañamientos'];
    }
?>
    <div class="cifras">
<?php foreach ($cifras as [$href, $n, $label]): $tag = \App\Secciones::visible(ltrim($href, '/')) ? 'a' : 'span'; ?>
        <<?= $tag ?><?= $tag === 'a' ? ' href="' . $href . '"' : '' ?>><strong><?= $num($n) ?></strong> <?= $label ?></<?= $tag ?>>
<?php endforeach; ?>
    </div>
<?php endif; ?>

    <div class="dos">
<?php if ($marchaDelDia):
    $mdd = $marchaDelDia;
    $ytid = MD::youtubeId($mdd['AUDIO'] ?? null);
?>
    <section>
        <h2>Marcha del día</h2>
<?php if ($ytid !== null): ?>
        <div class="ytembed" data-ytid="<?= V::e($ytid) ?>">
            <button type="button" class="ytfacade" aria-label="Reproducir el vídeo (carga YouTube al pulsar)">
                <img class="ytfacade-img" src="<?= V::e(MD::youtubeThumb($ytid)) ?>" alt="" loading="lazy" width="480" height="270">
                <span class="ytfacade-play" aria-hidden="true"></span>
            </button>
        </div>
<?php endif; ?>
        <dl class="datos">
            <?= H::dato('Marcha', '<a href="' . V::e(S::buildDetailPath('marcha', $mdd['ID_MARCHA'], (string) $mdd['TITULO'])) . '">' . V::e($mdd['TITULO']) . '</a>') ?>

            <?= H::dato(count($mdd['AUTOR']) > 1 ? 'Autores' : 'Autor', implode(', ', array_map(static fn(array $a): string => '<a href="' . V::e(S::buildDetailPath('autor', $a['autorId'], (string) $a['nombre'])) . '">' . V::e($a['nombre']) . '</a>', $mdd['AUTOR']))) ?>

<?php if (!empty($mdd['BANDA_ESTRENO']) && !empty($mdd['BANDA_NOMBRE'])): ?>
            <?= H::dato('Estrenada por', '<a href="' . V::e(S::buildDetailPath('banda', $mdd['BANDA_ESTRENO'], (string) $mdd['BANDA_NOMBRE'])) . '">' . V::e($mdd['BANDA_NOMBRE']) . '</a>' . (!empty($mdd['BANDA_LOC']) ? ', ' . V::e($mdd['BANDA_LOC']) : '')) ?>

<?php endif; ?>
<?php if (H::anio($mdd['FECHA'] ?? '') !== ''): ?>
            <?= H::dato('Año', H::anio($mdd['FECHA'])) ?>

<?php endif; ?>
        </dl>
    </section>
<?php endif; ?>

    <div>
<?php if ($ultimas): ?>
    <section>
        <h2>Últimas incorporaciones</h2>
        <table class="tabla num-1">
            <thead><tr><th scope="col" class="p">Marcha</th><th scope="col" class="n n1">Año</th></tr></thead>
            <tbody>
<?php foreach ($ultimas as $m): ?>
                <tr><td class="p"><a href="<?= V::e(S::buildDetailPath('marcha', $m['ID_MARCHA'], (string) $m['TITULO'])) ?>"><?= V::e($m['TITULO']) ?></a><span class="linea"><?= V::e(implode(', ', array_map(static fn(array $a): string => (string) $a['nombre'], $m['AUTOR']))) ?></span><?php if (!empty($m['BANDA_BREVE'])): ?><span class="linea"><?= V::e($m['BANDA_BREVE'] . (!empty($m['BANDA_LOC']) ? ', ' . $m['BANDA_LOC'] : '')) ?></span><?php endif; ?></td><td class="n n1"><?= H::anio($m['FECHA']) ?></td></tr>
<?php endforeach; ?>
            </tbody>
        </table>
    </section>
<?php endif; ?>
<?php if ($sugerencias !== []): ?>
    <section>
        <h2>Explorar el catálogo</h2>
        <table class="tabla num-1 num-ancho">
            <thead><tr><th scope="col" class="p">Listado</th><th scope="col" class="n n1">Marchas</th></tr></thead>
            <tbody>
<?php foreach ($sugerencias as $s): ?>
                <tr><td class="p"><a href="<?= V::e($s['href']) ?>"><?= V::e($s['label']) ?></a><?php if ($s['note'] !== null): ?><span class="linea"><?= V::e(mb_strtoupper(mb_substr($s['note'], 0, 1)) . mb_substr($s['note'], 1)) ?></span><?php endif; ?></td><td class="n n1"><?= $s['cnt'] !== null ? $num($s['cnt']) : '' ?></td></tr>
<?php endforeach; ?>
            </tbody>
        </table>
    </section>
<?php endif; ?>
    </div>
    </div>

    <p class="creado">Creado por Javier Guerra, <a href="https://x.com/JaviWarSVQ">@JaviWarSVQ</a></p>
</div>
