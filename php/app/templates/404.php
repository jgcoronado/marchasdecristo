<?php use App\View as V;
// Ruta pedida, sin query string, para que el visitante vea qué ha fallado.
$ruta = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
echo V::capture('_error', ['codigo' => '404', 'titulo' => 'Página no encontrada', 'texto' => 'No hay nada en <code>' . V::e($ruta) . '</code>. '
    . 'Puede que el enlace esté mal escrito o que la ficha ya no forme parte del catálogo.']);
