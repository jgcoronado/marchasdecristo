<?php

declare(strict_types=1);

// Servidor embebido de PHP (php -S) en local: deja que sirva ficheros estáticos
// existentes (portadas, CSS) tal cual. En Apache esto lo resuelve el .htaccess.
if (PHP_SAPI === 'cli-server') {
    $file = __DIR__ . parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
    if (is_file($file)) {
        return false;
    }
}

// env.php (opcional, por host, NO versionado) permite mover APP_DIR/DATA_DIR
// fuera de su sitio por defecto. Lo genera el deploy de preproducción: el
// subdominio de PRE es hermano del docroot de PRO, así que sin este desvío
// ambos resolverían el MISMO app/ y PRE serviría el código de producción.
$envOverrides = is_file(__DIR__ . '/env.php') ? (array) require __DIR__ . '/env.php' : [];

define('PUBLIC_DIR', __DIR__);
define('BASE_DIR', dirname(__DIR__));   // php/ en local · /home/USER en HelioHost
define('APP_DIR', $envOverrides['app_dir'] ?? BASE_DIR . '/app');
define('DATA_DIR', $envOverrides['data_dir'] ?? BASE_DIR . '/data');
// Carpeta de portadas. Por defecto, la del propio docroot. PRE no tiene: su
// env.php apunta a la de PRO, y así lee los mismos ficheros que enseña (ver
// 'cover_base_url'). La variable de entorno es para CI, como DB_PATH.
define('COVER_DIR', getenv('COVER_DIR') ?: ($envOverrides['cover_dir'] ?? PUBLIC_DIR . '/cover'));

// Fail-safe de indexación: lo pone el propio deploy, así que un host de PRE al
// que aún le falte config.local.php ya nace con noindex en vez de duplicar
// producción en Google. config.local.php puede sobrescribirlo (config.php).
define('ENV_PREPRODUCCION', !empty($envOverrides['preproduccion']));

require APP_DIR . '/bootstrap.php';
