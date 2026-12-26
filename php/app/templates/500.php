<?php use App\View as V;
echo V::capture('_error', ['codigo' => '500', 'titulo' => 'Algo ha fallado', 'texto' => 'Ha ocurrido un error en el servidor al preparar esta página. '
    . 'Prueba de nuevo en unos minutos; si se repite, avísanos desde <a href="/contacto">contacto</a> indicando la dirección de la página.']);
