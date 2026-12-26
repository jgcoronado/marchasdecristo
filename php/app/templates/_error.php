<?php use App\View as V;
/** Cuerpo común de las páginas de error: qué ha pasado, buscador y secciones.
 *  No consulta la base de datos (la página de error 500 puede deberse a ella).
 *  @var string $codigo  @var string $titulo  @var string $texto  HTML ya escapado */
?>
<?= V::capture('_cab_pagina', ['ruta' => [["Error $codigo", null]], 'titulo' => $titulo]) ?>
<p class="prosa"><?= $texto ?></p>
<form class="directa" action="/buscar" method="get" role="search" aria-label="Buscar en el catálogo">
    <input class="campo" type="search" name="q" placeholder="Marcha, compositor, banda o disco" aria-label="Buscar en el catálogo">
    <button class="boton" type="submit">Buscar</button>
</form>
<h2>Secciones</h2>
<ul class="hallazgos">
<?php foreach (['/' => 'Inicio', '/marcha' => 'Marchas', '/autor' => 'Compositores', '/banda' => 'Bandas', '/disco' => 'Discos'] as $href => $rotulo): ?>
    <li><a href="<?= $href ?>"><?= $rotulo ?></a></li>
<?php endforeach; ?>
</ul>
