<?php use App\View as V;
/**
 * Página «Datos» (M1): licencia CC BY 4.0, política de citación y puntos de
 * acceso a los datos (API JSON, feeds, sitemap, llms.txt).
 *
 * @var array{MARCHAS:int,AUTORES:int,BANDAS:int,DISCOS:int}|null $counts
 * @var array{nombre:string,nombre_completo:string,url:string,atribucion:string} $licencia
 * @var string $base
 * @var string $ejemploApi  URL real de ejemplo de la API (una ficha con datos)
 */
$num = static fn(int $n): string => number_format($n, 0, ',', '.');
?>
<article class="ficha">
<?= V::capture('_cab_pagina', ['ruta' => [['Datos y licencia', null]], 'titulo' => 'Datos y licencia']) ?>

<p class="prosa">Marchas de Cristo es una base de datos de música procesional española de acceso libre.
<?php if ($counts !== null): ?>
    <?= $num($counts['MARCHAS']) ?> marchas, <?= $num($counts['AUTORES']) ?> compositores, <?= $num($counts['BANDAS']) ?> bandas y <?= $num($counts['DISCOS']) ?> discos,
<?php endif; ?>
    publicados bajo licencia Creative Commons para que puedas consultarlos, reutilizarlos y citarlos.</p>

<h2>Licencia</h2>
<p class="prosa">Los datos se publican bajo licencia
    <a href="<?= V::e($licencia['url']) ?>" rel="license nofollow noopener" target="_blank"><?= V::e($licencia['nombre_completo']) ?> (<?= V::e($licencia['nombre']) ?>)</a>.
    Puedes usarlos, copiarlos y redistribuirlos, incluso con fines comerciales, siempre que
    <strong>cites la fuente con un enlace a marchasdecristo.com</strong>. Por ejemplo:</p>
<p class="cita"><code>Datos: marchasdecristo.com (CC BY 4.0)</code></p>

<h2>API JSON</h2>
<p class="prosa">Cada ficha está disponible como JSON de solo lectura, con su URL canónica y el bloque de licencia.
    El <code>{id}</code> es el número al final de la dirección de la ficha: el de
    <code>/marcha/consuelo-gitano-330</code> es <code>330</code>.</p>
<table class="tabla num-0">
    <thead><tr><th scope="col" class="p">Recurso</th><th scope="col" class="s">Dirección</th></tr></thead>
    <tbody>
<?php foreach (['Marcha' => 'marcha', 'Compositor' => 'autor', 'Banda' => 'banda', 'Disco' => 'disco'] as $rotulo => $tipo): ?>
        <tr><td class="p"><strong><?= $rotulo ?></strong></td><td class="s"><code>/api/<?= $tipo ?>/{id}.json</code></td></tr>
<?php endforeach; ?>
    </tbody>
</table>
<p class="mas"><a href="<?= V::e($ejemploApi) ?>" rel="nofollow">Ver un ejemplo</a></p>

<h2>Novedades</h2>
<p class="prosa">Las últimas marchas incorporadas al catálogo, para seguirlas desde un lector de noticias.</p>
<div class="acciones"><a class="boton" href="<?= V::e($base) ?>/feed.xml">RSS</a><a class="boton boton-2" href="<?= V::e($base) ?>/feed.json">JSON Feed</a></div>

<h2>Buscadores y asistentes de IA</h2>
<p class="prosa">Guía de uso y citación en formato legible por máquinas y mapa completo del sitio.</p>
<div class="acciones"><a class="boton boton-2" href="<?= V::e($base) ?>/llms.txt">llms.txt</a><a class="boton boton-2" href="<?= V::e($base) ?>/sitemap_index.xml">Mapa del sitio</a></div>
</article>
