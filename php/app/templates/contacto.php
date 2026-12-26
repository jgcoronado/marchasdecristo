<?php use App\View as V; use App\Html as H;
/**
 * Página «Contacto»: correo y perfil de X para aportes y correcciones.
 *
 * El correo nunca se escribe literal: usuario y dominio van invertidos en
 * data-u/data-d y catalog.js los recompone (sin JS se lee «(arroba)»).
 *
 * @var string $correo  Vacío = «Próximamente» (ver Pages::contacto).
 */
$asunto = 'Aporte a Marchas de Cristo';
$correoHtml = 'Próximamente. Mientras tanto, escríbeme por X.';
if ($correo !== '') {
    [$usuario, $dominio] = explode('@', $correo, 2);
    $datos = 'data-correo data-u="' . V::e(strrev($usuario)) . '" data-d="' . V::e(strrev($dominio)) . '"';
    $correoHtml = '<span ' . $datos . '>' . V::e($usuario . ' (arroba) ' . str_replace('.', ' (punto) ', $dominio)) . '</span>'
        . '<div class="acciones"><a class="boton" ' . $datos . ' data-asunto="' . V::e($asunto) . '" hidden>Escribir un correo</a></div>';
}
?>
<article class="ficha">
<?= V::capture('_cab_pagina', ['ruta' => [['Contacto', null]], 'titulo' => 'Contacto']) ?>

<p class="prosa">Marchas de Cristo es un proyecto personal de Javier Guerra que quiere documentar la música
    procesional con rigor. Si tienes datos, correcciones o sugerencias, me encantará leerlos.</p>
<dl class="datos">
    <?= H::dato('Correo', $correoHtml) ?>

    <?= H::dato('X (Twitter)', '<a href="https://x.com/JaviWarSVQ" rel="me noopener" target="_blank">@JaviWarSVQ</a>', 'Comentarios rápidos, novedades y mensajes directos') ?>

</dl>
<p class="nota-pie">Respondo en cuanto puedo; normalmente en unos días. Tu correo solo se usará para contestarte.</p>

<h2>Qué puedes aportar</h2>
<p class="prosa"><strong>Interesan especialmente los libretos de los CD</strong>: suelen recoger autores,
    fechas de composición, dedicatorias y bandas que no aparecen en ninguna otra parte. Una foto o
    transcripción del libreto es una de las aportaciones más valiosas.</p>
<ul class="prosa">
    <li>Correcciones de fechas, autores o dedicatorias de una marcha.</li>
    <li>Marchas, bandas o discos que falten en el catálogo.</li>
    <li>Acompañamientos musicales de tu hermandad o localidad.</li>
</ul>

<h2>Para que tu aporte sea útil</h2>
<p class="prosa">Envía el dato <strong>junto con una fuente donde se pueda contrastar</strong>
    (libreto de CD, programa de mano, web de la banda o hermandad, prensa…). Sin fuente es difícil
    publicarlo. Si es una corrección, indica también el enlace a la ficha afectada.</p>

<h2>Partituras y audios</h2>
<p class="prosa">Marchas de Cristo es un catálogo de datos: <strong>no tiene partituras ni
    grabaciones</strong>. Los audios y vídeos de las fichas son enlaces a plataformas externas
    (YouTube, Spotify, Apple Music…), así que no se pueden atender peticiones de partituras o archivos de audio.</p>
</article>
