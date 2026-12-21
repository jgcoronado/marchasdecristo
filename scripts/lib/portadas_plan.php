<?php

declare(strict_types=1);

/*
 * Lógica sin red de scripts/sync_portadas.php, aparte para poder probarla
 * (php/tools/ci_portadas.php).
 */

/**
 * Portadas válidas de una carpeta: {ID}.webp que de verdad son WebP.
 *
 * @return array{0:array<int,string>,1:list<string>} [ID => md5, ficheros descartados]
 */
function portadasDeCarpeta(string $dir): array
{
    $ok = $malas = [];
    foreach (glob(rtrim($dir, '/') . '/*.webp') ?: [] as $f) {
        $info = @getimagesize($f);
        if (preg_match('/^[1-9]\d*$/', basename($f, '.webp')) !== 1 || $info === false || $info['mime'] !== 'image/webp') {
            $malas[] = basename($f);
            continue;
        }
        $ok[(int) basename($f, '.webp')] = (string) md5_file($f);
    }
    ksort($ok);
    return [$ok, $malas];
}

/**
 * Compara por contenido. 'soloRemoto' nunca implica borrar: se informa y ya.
 *
 * @param array<int,string> $local  ID => md5
 * @param array<int,string> $remoto ID => md5
 * @return array{soloLocal:list<int>,distintas:list<int>,soloRemoto:list<int>}
 */
function planPortadas(array $local, array $remoto): array
{
    $distintas = [];
    foreach (array_intersect_key($local, $remoto) as $id => $md5) {
        if ($md5 !== $remoto[$id]) $distintas[] = $id;
    }
    return [
        'soloLocal' => array_keys(array_diff_key($local, $remoto)),
        'distintas' => $distintas,
        'soloRemoto' => array_keys(array_diff_key($remoto, $local)),
    ];
}

/**
 * IDs que en remoto solo están en .jpg/.png, formatos que la web ya no busca.
 *
 * @param list<string> $nombres ficheros de la carpeta remota
 * @return array<int,string> ID => nombre del fichero
 */
function portadasAntiguas(array $nombres): array
{
    $out = [];
    foreach ($nombres as $n) {
        if (preg_match('/^([1-9]\d*)\.(jpe?g|png)$/i', $n, $m) === 1 && !in_array($m[1] . '.webp', $nombres, true)) {
            $out[(int) $m[1]] = $n;
        }
    }
    ksort($out);
    return $out;
}

/** Pasa una portada antigua a WebP sin recortarla ni cambiarle el tamaño. */
function portadaAWebp(string $origen, string $destino): bool
{
    $img = @imagecreatefromstring((string) @file_get_contents($origen));
    if ($img === false) return false;
    imagepalettetotruecolor($img);
    imagealphablending($img, false);
    imagesavealpha($img, true);
    $tmp = $destino . '.tmp';
    if (!imagewebp($img, $tmp, 80) || !@rename($tmp, $destino)) { // 80 = Media::PORTADA_CALIDAD_WEBP
        @unlink($tmp);
        return false;
    }
    @chmod($destino, 0o644);
    return true;
}
