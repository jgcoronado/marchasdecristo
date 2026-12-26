<?php use App\View as V;
/** Cabecera de una ficha: la común (_cab_pagina) con la ruta entera, «Inicio»
 *  incluido, tal como la escriben las fichas.
 *  @var list<array{0:string,1:?string}> $ruta  @var string $titulo
 *  @var array<string,string> $pestanas */
echo V::capture('_cab_pagina', ['ruta' => array_slice($ruta, 1), 'titulo' => $titulo, 'pestanas' => $pestanas]);
