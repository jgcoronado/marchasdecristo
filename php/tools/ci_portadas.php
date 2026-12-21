<?php

declare(strict_types=1);

/*
 * Pruebas de las portadas de disco: normalización, URL versionada, que PRE lea
 * la carpeta de PRO sin escribir en ella, y el plan de scripts/sync_portadas.php.
 *
 * Uso: php php/tools/ci_portadas.php
 */

use App\Html;
use App\Media;

require __DIR__ . '/ci_boot.php';
require dirname(__DIR__, 2) . '/scripts/lib/portadas_plan.php';

$dir = sys_get_temp_dir() . '/ci-portadas-' . getmypid();
@mkdir($dir . '/cover', 0775, true);
$dbPath = ciBoot($dir . '/mdc.db');
define('COVER_DIR', $dir . '/cover'); // como hace public/index.php con el env.php de PRE

/** Imagen lisa de prueba. */
$pinta = static function (string $f, int $w, int $h, int $rojo = 200): void {
    $img = imagecreatetruecolor(max(1, $w), max(1, $h));
    imagefilledrectangle($img, 0, 0, $w, $h, (int) imagecolorallocate($img, $rojo, 20, 20));
    str_ends_with($f, '.webp') ? imagewebp($img, $f) : imagejpeg($img, $f);
};
$lado = static fn(string $f): array => array_slice((array) getimagesize($f), 0, 2);

$tests = [];

$tests['se recorta al cuadrado, hasta 600 px y sin ampliar'] = static function () use ($dir, $pinta, $lado): void {
    foreach ([[300, 100, 100], [200, 172, 172], [1200, 630, 600], [2000, 2000, 600]] as [$w, $h, $esperado]) {
        $pinta("$dir/o.jpg", $w, $h);
        assertIgual(null, Media::normalizarPortada("$dir/o.jpg", "$dir/d.webp"), "{$w}x$h se guarda");
        assertIgual([$esperado, $esperado], $lado("$dir/d.webp"), "{$w}x$h");
    }
    file_put_contents("$dir/o.jpg", '<?php echo 1;');
    assertIgual('PORTADA_NO_ES_IMAGEN', Media::normalizarPortada("$dir/o.jpg", "$dir/d.webp"), 'lo que no es imagen se rechaza');
};

$tests['la URL lleva la huella y cambia con la imagen; PRE da la misma con el host de PRO'] = static function () use ($dir, $pinta): void {
    assertIgual('/cover/7.webp', Html::coverSrc(7), 'sin fichero, sin versión');
    $pinta("$dir/cover/7.webp", 200, 200);
    $antes = Html::coverSrc(7);
    assertCierto(preg_match('~^/cover/7\.webp\?v=[0-9a-f]{8}$~', $antes) === 1, "versionada: $antes");
    touch("$dir/cover/7.webp", 1);
    clearstatcache();
    assertIgual($antes, Html::coverSrc(7), 'la fecha no cuenta');
    $GLOBALS['config']['cover_base_url'] = 'https://marchasdecristo.com';
    assertIgual('https://marchasdecristo.com' . $antes, Html::coverSrc(7), 'PRE');
    unset($GLOBALS['config']['cover_base_url']);
    $pinta("$dir/cover/7.webp", 200, 200, 90);
    assertCierto(Html::coverSrc(7) !== $antes, 'otra imagen, otra URL');
};

$tests['fuera de local no se escribe en la carpeta de portadas'] = static function () use ($dir, $pinta): void {
    $pinta("$dir/p.webp", 200, 200);
    $GLOBALS['config']['env'] = 'production';
    try {
        assertIgual('PORTADA_SOLO_LOCAL', Media::instalarPortada("$dir/p.webp", 8), 'instalar');
        assertIgual('PORTADA_SOLO_LOCAL', Media::guardarPortada([], 8), 'guardar');
        assertCierto(!is_file("$dir/cover/8.webp"), 'no queda nada escrito');
    } finally {
        $GLOBALS['config']['env'] = 'local';
    }
    assertIgual(null, Media::instalarPortada("$dir/p.webp", 8), 'en local sí');
};

$tests['el tope anunciado nunca supera el de PHP'] = static function (): void {
    assertCierto(Media::portadaMaxBytes() <= Media::PORTADA_MAX_BYTES, 'ni el nuestro');
    assertCierto(Media::portadaMaxBytes() <= ini_parse_quantity((string) ini_get('upload_max_filesize')), 'ni upload_max_filesize');
};

$tests['sync: sube nuevas y cambiadas, informa de las que sobran y convierte las antiguas'] = static function () use ($dir, $pinta, $lado): void {
    assertIgual(['soloLocal' => [3], 'distintas' => [2], 'soloRemoto' => [4]],
        planPortadas([1 => 'a', 2 => 'b', 3 => 'c'], [1 => 'a', 2 => 'x', 4 => 'd']), 'plan');
    assertIgual([408 => '408.jpg'], portadasAntiguas(['1.webp', '1.png', '408.jpg', 'default.png']), 'antiguas');

    @mkdir("$dir/s");
    $pinta("$dir/s/5.webp", 60, 60);
    file_put_contents("$dir/s/6.webp", 'no soy webp');
    $pinta("$dir/s/default.webp", 60, 60);
    [$ok, $malas] = portadasDeCarpeta("$dir/s");
    assertIgual([5], array_keys($ok), 'solo las válidas');
    assertIgual(['6.webp', 'default.webp'], $malas, 'descartadas');

    $pinta("$dir/o.jpg", 200, 193);
    assertCierto(portadaAWebp("$dir/o.jpg", "$dir/s/441.webp"), 'convierte');
    assertIgual([200, 193], $lado("$dir/s/441.webp"), 'sin recortar');
};

$salida = ciEjecuta($tests);
ciLimpia($dbPath);
foreach (['/s', '/cover', ''] as $sub) {
    foreach (glob($dir . $sub . '/*') ?: [] as $f) @unlink($f);
    @rmdir($dir . $sub);
}
exit($salida);
