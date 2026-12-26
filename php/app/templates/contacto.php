<?php use App\View as V; use App\Html as H;
/** Página «Contacto»: correo (ofuscado, ver Html::correoAttrs) y perfil de X para aportes y correcciones. */
$correoHtml = '<span ' . H::correoAttrs() . '>' . H::correoLegible() . '</span>'
    . '<div class="acciones"><a class="boton" ' . H::correoAttrs('Aporte a Marchas de Cristo') . ' hidden>Escribir un correo</a></div>';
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
    publicarlo. Para corregir una ficha, usa «Corregir esta ficha por correo», al final de cada una:
    el mensaje ya lleva su dirección.</p>

<h2>Partituras y audios</h2>
<p class="prosa">Marchas de Cristo es un catálogo de datos: <strong>no tiene partituras ni
    grabaciones</strong>. Los audios y vídeos de las fichas son enlaces a plataformas externas
    (YouTube, Spotify, Apple Music…), así que no se pueden atender peticiones de partituras o archivos de audio.</p>
</article>
