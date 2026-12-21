<?php

declare(strict_types=1);

/*
 * Sincroniza las portadas de los discos entre local (la maestra, como la BD) y
 * producción. PRE no tiene portadas propias: enseña las de PRO, así que con
 * subirlas a PRO quedan iguales en los dos.
 *
 *   php scripts/sync_portadas.php --pull            # baja de PRO las que falten en local
 *   php scripts/sync_portadas.php --push            # sube a PRO las nuevas y las cambiadas
 *   php scripts/sync_portadas.php --push --dry-run  # solo dice qué haría (vale con los dos)
 *
 *   --env-file RUTA   credenciales FTP (por defecto .env.ftp)
 *   --url URL         URL pública de la carpeta (por defecto https://marchasdecristo.com/cover)
 *   --local DIR       carpeta local (por defecto php/public/cover)
 *
 * Reglas:
 *   · Se compara el CONTENIDO (md5) de todas, no fechas ni tamaños.
 *   · No borra nada, ni en local ni en PRO: lo que sobra se informa.
 *   · --pull no pisa las locales; las distintas se informan.
 *   · --push guarda antes una copia fechada de lo que hay en PRO en
 *     php/data/backups/portadas-AAAAMMDD-HHMMSS/, sube cada fichero con otro
 *     nombre y lo renombra (nunca se sirve a medias) y comprueba el resultado.
 *   · Las antiguas en .jpg/.png, que la web no busca, se convierten al bajarlas.
 *
 * Lista y sube por FTP; baja por HTTP en paralelo, que son ficheros públicos y
 * por FTP serían minutos. sync_db_to_prod.php lo lanza con --push.
 */

require __DIR__ . '/lib/portadas_plan.php';

const CARPETA_REMOTA = 'marchasdecristo.com/cover';

$args = ['modo' => '', 'dryRun' => false, 'envFile' => __DIR__ . '/../.env.ftp',
         'url' => 'https://marchasdecristo.com/cover', 'local' => __DIR__ . '/../php/public/cover'];
$argv = $_SERVER['argv'];
for ($i = 1; $i < count($argv); $i++) {
    $a = $argv[$i];
    if ($a === '--pull' || $a === '--push') $args['modo'] = substr($a, 2);
    elseif ($a === '--dry-run') $args['dryRun'] = true;
    elseif ($a === '--env-file' && isset($argv[$i + 1])) $args['envFile'] = $argv[++$i];
    elseif ($a === '--url' && isset($argv[$i + 1])) $args['url'] = rtrim($argv[++$i], '/');
    elseif ($a === '--local' && isset($argv[$i + 1])) $args['local'] = rtrim($argv[++$i], '/');
    else { fwrite(STDERR, "Argumento no reconocido: $a\n"); exit(2); }
}
if ($args['modo'] === '') {
    fwrite(STDERR, "Uso: php scripts/sync_portadas.php --pull|--push [--dry-run]\n");
    exit(2);
}

function aborta(string $msg): never
{
    fwrite(STDERR, "\n⛔ ABORTADO: $msg\n");
    exit(1);
}

if (!function_exists('imagewebp')) aborta('este PHP no tiene GD con WebP.');
$env = [];
foreach (is_file($args['envFile']) ? (file($args['envFile'], FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: []) : [] as $linea) {
    if (str_starts_with(trim($linea), '#') || !str_contains($linea, '=')) continue;
    [$k, $v] = explode('=', $linea, 2);
    $env[trim($k)] = trim($v);
}
foreach (['FTP_HOST', 'FTP_USER', 'FTP_PASSWORD'] as $req) {
    if (empty($env[$req])) aborta("falta $req en {$args['envFile']}.");
}
$base = 'ftp://' . $env['FTP_HOST'] . ':' . (int) ($env['FTP_PORT'] ?? 21) . '/';
$raiz = trim($env['FTP_REMOTE_DIR'] ?? '', '/');
$remota = ($raiz !== '' ? $raiz . '/' : '') . CARPETA_REMOTA;

// Una sola conexión de control para todo: abrirla por fichero multiplica el tiempo.
$ftp = curl_init();
/** @param array<int,mixed> $opts */
$ftpHaz = static function (array $opts) use ($ftp, $env): string|false {
    curl_reset($ftp);
    curl_setopt_array($ftp, $opts + [
        CURLOPT_USERPWD => $env['FTP_USER'] . ':' . $env['FTP_PASSWORD'],
        CURLOPT_FTP_USE_EPSV => false,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 15,
        CURLOPT_TIMEOUT => 60,
    ]);
    $r = curl_exec($ftp);
    return is_string($r) ? $r : ($r ? '' : false);
};

/**
 * Baja ficheros públicos a $dir, de 6 en 6. Devuelve los que fallaron.
 *
 * @param list<string> $nombres
 * @return list<string>
 */
function bajaHttp(string $url, array $nombres, string $dir): array
{
    $mh = curl_multi_init();
    curl_multi_setopt($mh, CURLMOPT_MAX_HOST_CONNECTIONS, 6);
    $chs = [];
    foreach ($nombres as $n) {
        // ?sync=: que ninguna caché intermedia devuelva la versión anterior.
        $ch = curl_init($url . '/' . $n . '?sync=' . bin2hex(random_bytes(4)));
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 15, CURLOPT_TIMEOUT => 120]);
        curl_multi_add_handle($mh, $ch);
        $chs[$n] = $ch;
    }
    do {
        curl_multi_exec($mh, $quedan);
        if ($quedan > 0) curl_multi_select($mh, 1.0);
    } while ($quedan > 0);
    $fallos = [];
    foreach ($chs as $n => $ch) {
        $body = (string) curl_multi_getcontent($ch);
        $ok = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE) === 200 && $body !== ''
            && file_put_contents($dir . '/' . $n, $body) === strlen($body);
        if (!$ok) $fallos[] = (string) $n;
        curl_multi_remove_handle($mh, $ch);
    }
    return $fallos;
}

function borraCarpeta(string $dir): void
{
    foreach (glob($dir . '/*') ?: [] as $f) @unlink($f);
    @rmdir($dir);
}

/** @param list<int> $ids */
function lista(string $titulo, array $ids): void
{
    if ($ids !== []) echo "  $titulo (" . count($ids) . '): ' . implode(', ', $ids) . "\n";
}

// ── 1. Qué hay en PRO ────────────────────────────────────────────────────
echo "Listando $remota por FTP…\n";
$salida = $ftpHaz([CURLOPT_URL => $base . $remota . '/', CURLOPT_FTPLISTONLY => true]);
if ($salida === false) aborta('no se pudo listar: ' . curl_error($ftp));
$nombres = array_map('basename', array_filter(array_map('trim', explode("\n", $salida))));
$nombres = array_values(preg_grep('/^[1-9]\d*\.(webp|jpe?g|png)$/i', $nombres) ?: []);
if ($nombres === []) aborta('la carpeta remota sale vacía; no me fío y no sigo.');
$antiguas = portadasAntiguas($nombres);

// Dos ejecuciones en el mismo segundo no pueden compartir carpeta.
do {
    $copia = __DIR__ . '/../php/data/backups/portadas-' . date('Ymd-His');
} while (is_dir($copia) && sleep(1) === 0);
if (!@mkdir($copia, 0o755, true)) aborta("no se pudo crear $copia.");
// Solo se conserva si se va a subir algo: el marcador lo quita el paso 2b.
$descartar = new ArrayObject([$copia]);
register_shutdown_function(static function () use ($descartar): void {
    foreach ($descartar as $dir) borraCarpeta((string) $dir);
});
echo 'Bajando ' . count($nombres) . " ficheros para comparar su contenido…\n";
$fallos = bajaHttp($args['url'], $nombres, $copia);
if ($fallos !== []) aborta('no se pudieron bajar: ' . implode(', ', $fallos));

if (!is_dir($args['local']) && !mkdir($args['local'], 0o775, true)) aborta("no se pudo crear {$args['local']}.");
[$local, $malas] = portadasDeCarpeta($args['local']);
[$remoto, $malasPro] = portadasDeCarpeta($copia);
if ($malas !== []) echo '  ⚠ Locales que no son una portada WebP válida, se ignoran: ' . implode(', ', $malas) . "\n";
if ($malasPro !== []) echo '  ⚠ En PRO hay ficheros .webp dañados: ' . implode(', ', $malasPro) . "\n";
$plan = planPortadas($local, $remoto);
echo 'Local: ' . count($local) . ' · PRO: ' . count($remoto) . "\n";

// ── 2a. PRO → local ──────────────────────────────────────────────────────
if ($args['modo'] === 'pull') {
    $convertir = array_diff_key($antiguas, $local);
    lista('Faltan en local', $plan['soloRemoto']);
    lista('Antiguas por convertir a WebP', array_keys($convertir));
    lista('Distintas, se queda la local', $plan['distintas']);
    if ($args['dryRun']) { echo "--dry-run: no se escribe nada.\n"; exit(0); }
    $errores = 0;
    foreach ($plan['soloRemoto'] as $id) {
        if (!copy("$copia/$id.webp", "{$args['local']}/$id.webp")) $errores++;
    }
    foreach ($convertir as $id => $n) {
        if (!portadaAWebp("$copia/$n", "{$args['local']}/$id.webp")) { fwrite(STDERR, "  No se pudo convertir $n\n"); $errores++; }
    }
    $hechas = count($plan['soloRemoto']) + count($convertir) - $errores;
    echo "\n" . ($errores === 0 ? '✅' : '⚠') . " $hechas portada(s) nuevas en local" . ($errores > 0 ? " · $errores con error" : '') . ".\n";
    exit($errores === 0 ? 0 : 1);
}

// ── 2b. local → PRO ──────────────────────────────────────────────────────
lista('Nuevas', $plan['soloLocal']);
lista('Cambiadas, sustituyen a la de PRO', $plan['distintas']);
lista('Solo en PRO, no se tocan', $plan['soloRemoto']);
$subir = [...$plan['soloLocal'], ...$plan['distintas']];
if ($subir === []) { echo "✅ PRO ya está al día.\n"; exit(0); }
if ($args['dryRun']) { echo "--dry-run: no se sube nada.\n"; exit(0); }

$descartar->exchangeArray([]);
echo "Copia de lo que hay en PRO: php/data/backups/" . basename($copia) . "/\n";
$subidas = [];
foreach ($subir as $id) {
    $f = "{$args['local']}/$id.webp";
    $fh = fopen($f, 'rb');
    $ok = $fh !== false && $ftpHaz([
        CURLOPT_URL => $base . "$remota/$id.webp.subiendo",
        CURLOPT_UPLOAD => true,
        CURLOPT_INFILE => $fh,
        CURLOPT_INFILESIZE => filesize($f),
        // POSTQUOTE corre dentro de la carpeta de la URL: nombres sin ruta.
        CURLOPT_POSTQUOTE => ["RNFR $id.webp.subiendo", "RNTO $id.webp"],
    ]) !== false;
    if (is_resource($fh)) fclose($fh);
    if ($ok) $subidas[] = $id;
    else fwrite(STDERR, "  Error subiendo $id.webp: " . curl_error($ftp) . "\n");
}

// ── 3. Comprobar lo que ha quedado en PRO ────────────────────────────────
$verif = sys_get_temp_dir() . '/mdc-portadas-' . bin2hex(random_bytes(4));
mkdir($verif);
bajaHttp($args['url'], array_map(static fn(int $id): string => "$id.webp", $subidas), $verif);
[$quedo] = portadasDeCarpeta($verif);
borraCarpeta($verif);
$bien = array_filter($subidas, static fn(int $id): bool => ($quedo[$id] ?? '') === $local[$id]);
$mal = array_values(array_diff($subir, $bien));
echo "\n" . count($bien) . ' de ' . count($subir) . " portada(s) subidas y comprobadas.\n";
if ($mal !== []) {
    fwrite(STDERR, '⛔ Sin subir o distintas en PRO: ' . implode(', ', $mal) . ". Vuelve a lanzar el script.\n");
    exit(1);
}
echo "✅ PRO (y PRE, que enseña las suyas) al día.\n";
