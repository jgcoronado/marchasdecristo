<?php

declare(strict_types=1);

namespace App;

/**
 * Utilidades de medios. `embedDeUrl()` reconoce la URL pública de cada servicio
 * (YouTube, Spotify, Deezer, Apple Music) y da su reproductor incrustable; se
 * usa para identificar de qué servicio es un enlace y para previsualizarlo en
 * el panel al editarlo.
 *
 * La ficha de marcha ya NO incrusta reproductores: todas sus escuchas son
 * botones idénticos (ver Html::escuchar), así que no se pide nada a terceros
 * hasta que el visitante decide salir al servicio. El único embed que queda es
 * el vídeo de la "marcha del día" de la portada.
 */
final class Media
{
    /**
     * Reproductor incrustable de una URL pública, o null si el servicio no lo
     * tiene (o la URL no se reconoce). `alto` es la altura en píxeles del
     * reproductor de audio; para el vídeo de YouTube manda la proporción 16:9,
     * así que va a null.
     *
     * @return array{servicio:string, embed:string, url:string, alto:?int, thumb:?string}|null
     */
    public static function embedDeUrl(?string $url): ?array
    {
        $url = trim((string) $url);
        if ($url === '') return null;

        $id = self::youtubeId($url);
        if ($id !== null) {
            return ['servicio' => 'youtube', 'embed' => self::youtubeEmbed($id),
                    'url' => $url, 'alto' => null, 'thumb' => self::youtubeThumb($id)];
        }

        // Spotify: open.spotify.com/track|album/<id>, con posible /intl-xx/ delante.
        if (preg_match('~open\.spotify\.com/(?:intl-[a-z]{2}/)?(track|album|episode)/([A-Za-z0-9]+)~i', $url, $m) === 1) {
            return ['servicio' => 'spotify', 'embed' => 'https://open.spotify.com/embed/' . strtolower($m[1]) . '/' . $m[2],
                    'url' => $url, 'alto' => strtolower($m[1]) === 'track' ? 152 : 352, 'thumb' => null];
        }

        // Deezer: deezer.com/<idioma>/track|album/<id>.
        if (preg_match('~deezer\.com/(?:[a-z]{2}/)?(track|album)/(\d+)~i', $url, $m) === 1) {
            return ['servicio' => 'deezer', 'embed' => 'https://widget.deezer.com/widget/auto/' . strtolower($m[1]) . '/' . $m[2],
                    'url' => $url, 'alto' => strtolower($m[1]) === 'track' ? 152 : 300, 'thumb' => null];
        }

        // Apple Music: la pista se enlaza como .../album/<slug>/<idAlbum>?i=<idPista>,
        // y su reproductor es el del álbum posicionado en esa pista.
        if (preg_match('~music\.apple\.com/([a-z]{2})/album/[^/]*/?(\d+)~i', $url, $m) === 1) {
            $embed = 'https://embed.music.apple.com/' . strtolower($m[1]) . '/album/' . $m[2];
            $esPista = preg_match('~[?&]i=(\d+)~', $url, $p) === 1;
            if ($esPista) $embed .= '?i=' . $p[1];
            return ['servicio' => 'apple', 'embed' => $embed, 'url' => $url,
                    'alto' => $esPista ? 175 : 450, 'thumb' => null];
        }

        return null;
    }

    /**
     * Extrae el ID de 11 caracteres de una URL de YouTube, o null si la cadena
     * no es una URL de YouTube reconocible (p.ej. texto suelto o un enlace de
     * otro servicio). Cubre www./m./youtube-nocookie.com, youtu.be y las rutas
     * watch / embed / shorts / v, con parámetros extra en cualquier orden.
     */
    public static function youtubeId(?string $url): ?string
    {
        if ($url === null) {
            return null;
        }
        $url = trim($url);
        if ($url === '') {
            return null;
        }
        $re = '~(?:youtube(?:-nocookie)?\.com/(?:watch\?(?:[^#]*&)?v=|embed/|shorts/|v/)|youtu\.be/)([A-Za-z0-9_-]{11})~';
        return preg_match($re, $url, $m) === 1 ? $m[1] : null;
    }

    /**
     * Miniatura del vídeo. hqdefault siempre existe; en un contenedor 16:9 con
     * object-fit: cover se recortan las bandas negras del 4:3 original.
     */
    public static function youtubeThumb(string $id): string
    {
        return 'https://i.ytimg.com/vi/' . $id . '/hqdefault.jpg';
    }

    /**
     * URL de incrustación sin cookies (youtube-nocookie). No se carga hasta que
     * el usuario pulsa la fachada, así que ninguna cookie de terceros se envía
     * en la primera visita.
     */
    public static function youtubeEmbed(string $id): string
    {
        return 'https://www.youtube-nocookie.com/embed/' . $id;
    }

    // ── Portadas de disco ───────────────────────────────────────────────────

    /** Lado máximo de la portada guardada. Las fichas la pintan a 16rem. */
    private const PORTADA_LADO = 600;

    /** Tope del fichero subido. */
    public const PORTADA_MAX_BYTES = 6 * 1024 * 1024;

    /** Calidad WebP de la portada guardada: a 200 px pesa ~10 KB frente a ~80 KB en PNG. */
    public const PORTADA_CALIDAD_WEBP = 80;

    /**
     * Directorio donde viven las portadas: {docroot}/cover/{ID_DISCO}.webp.
     * PUBLIC_DIR y no una ruta relativa a app/: en el host el docroot
     * (marchasdecristo.com/) es hermano de app/, no app/../public.
     * COVER_DIR (public/index.php) lo desvía en PRE a la carpeta de PRO.
     */
    public static function portadaDir(): string
    {
        if (defined('COVER_DIR')) return (string) constant('COVER_DIR');
        return (defined('PUBLIC_DIR') ? PUBLIC_DIR : dirname(__DIR__, 2) . '/public') . '/cover';
    }

    public static function portadaPath(int $idDisco): string
    {
        return self::portadaDir() . '/' . $idDisco . '.webp';
    }

    public static function portadaExiste(int $idDisco): bool
    {
        return is_file(self::portadaPath($idDisco));
    }

    /**
     * Huella del contenido de la portada, para versionar su URL (?v=): se
     * sirven con 30 días de caché y sin ella una portada reemplazada seguía
     * viéndose vieja. Es del contenido y no de la fecha para que local, PRE y
     * PRO den la misma URL. '' si no hay fichero (o no se puede leer).
     */
    public static function portadaVersion(int $idDisco): string
    {
        $f = self::portadaPath($idDisco);
        return is_file($f) ? substr((string) @md5_file($f), 0, 8) : '';
    }

    /**
     * Tope real de subida: el nuestro o el de PHP, el que sea menor. El
     * formulario anunciaba 6 MB aunque upload_max_filesize cortase en 2.
     */
    public static function portadaMaxBytes(): int
    {
        $max = self::PORTADA_MAX_BYTES;
        foreach (['upload_max_filesize', 'post_max_size'] as $clave) {
            $v = ini_parse_quantity((string) ini_get($clave));
            if ($v > 0) $max = min($max, $v);   // 0 = sin límite
        }
        return $max;
    }

    /** portadaMaxBytes() en MB, para los textos del panel («6», «2», «1,5»). */
    public static function portadaMaxMb(): string
    {
        return str_replace('.', ',', (string) round(self::portadaMaxBytes() / 1048576, 1));
    }

    /**
     * ¿El POST superó post_max_size? PHP lo entrega entonces con $_POST y
     * $_FILES vacíos, y sin mirarlo el error que salía era «la sesión ha
     * caducado» (faltaba el token CSRF).
     */
    public static function postDesbordado(): bool
    {
        return $_POST === [] && $_FILES === [] && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0;
    }

    /**
     * Guarda la portada subida como public/cover/{ID_DISCO}.webp.
     *
     * El fichero NO se mueve tal cual: se descodifica con GD y se vuelve a
     * codificar a WebP. Eso normaliza el formato (se aceptan JPEG/PNG/WebP/GIF y
     * todos acaban en .webp, que es lo que espera Html::coverSrc) y, de paso,
     * descarta cualquier carga útil incrustada en el fichero original — un
     * .jpg con PHP dentro deja de serlo al reencodificarlo.
     *
     * El tipo se decide por el contenido real (getimagesize), nunca por la
     * extensión ni por el Content-Type que manda el navegador, que el cliente
     * controla.
     *
     * @param  array{name?:string,type?:string,tmp_name?:string,error?:int,size?:int} $file entrada de $_FILES
     * @return string|null código de error, o null si se guardó bien
     */
    public static function guardarPortada(array $file, int $idDisco): ?string
    {
        // En PRE la carpeta de portadas es la de producción: solo local escribe.
        if (!Entorno::permiteEscrituraDirecta()) return 'PORTADA_SOLO_LOCAL';
        return self::guardarPortadaEn($file, self::portadaPath($idDisco));
    }

    /**
     * Lo mismo que guardarPortada() pero a una ruta cualquiera: la portada que
     * acompaña a una propuesta se valida y se normaliza a WebP al enviarla, y
     * se guarda junto al JSON de la propuesta (no en el docroot) hasta que el
     * admin la acepte — ver instalarPortada().
     *
     * @param  array{name?:string,type?:string,tmp_name?:string,error?:int,size?:int} $file entrada de $_FILES
     * @return string|null código de error, o null si se guardó bien
     */
    public static function guardarPortadaEn(array $file, string $destino): ?string
    {
        $err = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE) return 'PORTADA_DEMASIADO_GRANDE';
        if ($err !== UPLOAD_ERR_OK) return 'PORTADA_SUBIDA_FALLIDA';

        $tmp = (string) ($file['tmp_name'] ?? '');
        if ($tmp === '' || !is_uploaded_file($tmp)) return 'PORTADA_SUBIDA_FALLIDA';
        if ((int) ($file['size'] ?? 0) > self::PORTADA_MAX_BYTES) return 'PORTADA_DEMASIADO_GRANDE';

        return self::normalizarPortada($tmp, $destino);
    }

    /**
     * Recorta al cuadrado, limita a PORTADA_LADO y escribe en WebP.
     *
     * @return string|null código de error, o null si se guardó bien
     */
    public static function normalizarPortada(string $origen, string $destino): ?string
    {
        if (!function_exists('imagewebp')) return 'PORTADA_WEBP_NO_SOPORTADO';
        $info = @getimagesize($origen);
        if ($info === false) return 'PORTADA_NO_ES_IMAGEN';
        [$w, $h] = $info;
        if ($w < 50 || $h < 50) return 'PORTADA_DEMASIADO_PEQUENA';
        // Tope de píxeles antes de descodificar: una imagen de 20 000×20 000
        // ocuparía gigabytes en memoria aunque el fichero pese poco.
        if ($w * $h > 50_000_000) return 'PORTADA_DEMASIADO_GRANDE';

        $src = @imagecreatefromstring((string) file_get_contents($origen));
        if ($src === false) return 'PORTADA_NO_ES_IMAGEN';

        // Cuadrada y con el lado limitado, como el resto del catálogo.
        // El lado sale del recorte (el lado CORTO): con el largo, una imagen de
        // 300×100 se guardaba ampliada ×3.
        $corte = min($w, $h);
        $lado = min(self::PORTADA_LADO, $corte);
        $dst = imagecreatetruecolor($lado, $lado);
        imagealphablending($dst, false);
        imagesavealpha($dst, true);
        imagefill($dst, 0, 0, imagecolorallocatealpha($dst, 0, 0, 0, 127));
        // Recorte central al cuadrado, sin deformar la imagen original.
        $ok = imagecopyresampled($dst, $src, 0, 0, (int) (($w - $corte) / 2), (int) (($h - $corte) / 2), $lado, $lado, $corte, $corte);
        if (!$ok) { return 'PORTADA_NO_ES_IMAGEN'; }

        $dir = dirname($destino);
        if (!is_dir($dir) && !@mkdir($dir, 0o775, true) && !is_dir($dir)) { return 'PORTADA_DIR_NO_ESCRIBIBLE'; }
        if (!is_writable($dir)) { return 'PORTADA_DIR_NO_ESCRIBIBLE'; }

        // Escritura atómica: si el proceso muere a medias, la portada anterior
        // sigue intacta en vez de quedar un WebP truncado servido a todo el mundo.
        $tmpOut = $dir . '/.' . basename($destino) . '.' . bin2hex(random_bytes(4)) . '.tmp';
        $guardado = imagewebp($dst, $tmpOut, self::PORTADA_CALIDAD_WEBP);
        if (!$guardado) { @unlink($tmpOut); return 'PORTADA_ESCRITURA_FALLIDA'; }
        if (!@rename($tmpOut, $destino)) { @unlink($tmpOut); return 'PORTADA_ESCRITURA_FALLIDA'; }
        @chmod($destino, 0o644);
        return null;
    }

    /**
     * Instala como portada del disco un WebP ya normalizado por
     * guardarPortadaEn() — el adjunto de una propuesta aceptada. Se copia (no
     * se mueve: el original se archiva con la propuesta) con la misma
     * escritura atómica, y antes se comprueba que sigue siendo un WebP: el
     * fichero ha viajado por FTP desde producción.
     *
     * @return string|null código de error, o null si se instaló bien
     */
    public static function instalarPortada(string $webp, int $idDisco): ?string
    {
        if (!Entorno::permiteEscrituraDirecta()) return 'PORTADA_SOLO_LOCAL';
        $info = is_file($webp) ? @getimagesize($webp) : false;
        if ($info === false || $info['mime'] !== 'image/webp') return 'PORTADA_NO_ES_IMAGEN';

        $dir = self::portadaDir();
        if (!is_dir($dir) && !@mkdir($dir, 0o775, true) && !is_dir($dir)) { return 'PORTADA_DIR_NO_ESCRIBIBLE'; }
        if (!is_writable($dir)) { return 'PORTADA_DIR_NO_ESCRIBIBLE'; }

        $tmpOut = $dir . '/.' . $idDisco . '.' . bin2hex(random_bytes(4)) . '.tmp';
        if (!@copy($webp, $tmpOut)) { @unlink($tmpOut); return 'PORTADA_ESCRITURA_FALLIDA'; }
        if (!@rename($tmpOut, self::portadaPath($idDisco))) { @unlink($tmpOut); return 'PORTADA_ESCRITURA_FALLIDA'; }
        @chmod(self::portadaPath($idDisco), 0o644);
        return null;
    }
}
