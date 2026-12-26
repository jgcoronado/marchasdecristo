<?php use App\View as V;
/**
 * Resultados de la búsqueda global (M3). Destino sin-JS del formulario de la
 * cabecera y "ver todo" con más resultados por tipo. El desplegable en vivo lo
 * pinta catalog.js contra /api/buscar; aquí se renderiza en servidor.
 *
 * @var string $q
 * @var int $total
 * @var int $tope  máximo de resultados por tipo
 * @var array<string,array{etiqueta:string,items:list<array{tipo:string,titulo:string,sub:string,url:string}>,mixta?:bool}> $grupos
 */
$grupos = array_filter($grupos, static fn(array $g): bool => $g['items'] !== []);
// Un tipo que llega al tope tiene más: «20+» y enlace a su listado.
$n = static fn(array $g): string => count($g['items']) . (count($g['items']) >= $tope ? '+' : '');
$hayMas = array_filter($grupos, static fn(array $g): bool => count($g['items']) >= $tope) !== [];
$listado = ['marchas' => '/marcha?titulo=', 'compositores' => '/autor?nombre=', 'bandas' => '/banda?titulo=', 'discos' => '/disco?nombre='];
?>
<?= V::capture('_cab_pagina', ['ruta' => [['Buscar', null]], 'titulo' => 'Buscar', 'registros' => $total > 0 ? $total . ($hayMas ? '+' : '') . ($total === 1 ? ' resultado' : ' resultados') : '', 'banda' => false]) ?>
<div class="buscador">
    <form class="directa" action="/buscar" method="get" role="search" aria-label="Nueva búsqueda">
        <input class="campo" type="search" name="q" value="<?= V::e($q) ?>"
               placeholder="Marcha, compositor, banda o disco" aria-label="Buscar en el catálogo"<?= $q === '' ? ' autofocus' : '' ?>>
        <button class="boton" type="submit">Buscar</button>
    </form>
</div>
<?php if ($q === ''): ?>
<p>Escribe para buscar a la vez entre marchas, compositores, bandas y discos.</p>
<?php elseif ($total === 0): ?>
<p>No se ha encontrado nada para «<?= V::e($q) ?>». Prueba con menos palabras o comprueba la ortografía.</p>
<?php else: ?>
<?php if (count($grupos) > 1): ?>
<nav class="tipos" aria-label="Tipos de resultado">
<?php foreach ($grupos as $gk => $grupo): ?>
    <a href="#g-<?= V::e($gk) ?>"><?= V::e($grupo['etiqueta']) ?> <span class="cnt"><?= $n($grupo) ?></span></a>
<?php endforeach; ?>
</nav>
<?php endif; ?>
<?php foreach ($grupos as $gk => $grupo): ?>
<section id="g-<?= V::e($gk) ?>">
    <h2><?= V::e($grupo['etiqueta']) ?> <span class="registros"><?= $n($grupo) ?></span></h2>
    <ul class="hallazgos">
<?php foreach ($grupo['items'] as $it): ?>
        <li><a href="<?= V::e($it['url']) ?>"><?= V::resaltar((string) $it['titulo'], $q) ?></a><?php if ($it['sub'] !== ''): ?><span class="linea"><?= V::e($it['sub']) ?></span><?php endif; ?></li>
<?php endforeach; ?>
    </ul>
<?php if (count($grupo['items']) >= $tope && empty($grupo['mixta'])): /* /marcha solo busca en el título */ ?>
    <p class="mas"><a href="<?= V::e($listado[$gk] . rawurlencode($q)) ?>" rel="nofollow">Ver más <?= V::e(mb_strtolower($grupo['etiqueta'], 'UTF-8')) ?></a></p>
<?php endif; ?>
</section>
<?php endforeach; ?>
<?php endif; ?>
