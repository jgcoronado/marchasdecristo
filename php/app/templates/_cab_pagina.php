<?php use App\View as V; use App\Html as H;
/** Cabecera de página: ruta (con el botón de compartir en su misma línea, lo
 *  pone catalog.js), título y pestañas. La usan todas las páginas públicas
 *  menos la portada; las fichas, a través de _ficha_cab.
 *  @var list<array{0:string,1:?string}> $ruta  [texto, href|null] (sin «Inicio»)
 *  @var string $titulo
 *  @var ?string $sobre      arranque del título, en pequeño («Marchas dedicadas a»)
 *  @var ?string $registros  recuento, junto al título
 *  @var ?bool $banda        sobre la banda de color (por defecto) o sobre el papel
 *  @var ?array<string,string> $pestanas  [id => rótulo]; con menos de dos no hay barra
 *  @var ?string $dentro     HTML propio al pie de la cabecera */
$sobre ??= ''; $registros ??= ''; $banda ??= true; $pestanas ??= []; $dentro ??= '';
// Los nombres largos bajan de cuerpo en móvil para no partirse en dos líneas.
$largo = mb_strlen($titulo, 'UTF-8');
$clase = $largo > 30 ? 't-xl' : ($largo > 26 ? 't-l' : ($largo > 21 ? 't-m' : ''));
?>
<div class="<?= $banda ? 'ficha-cab' : 'cab-lista' ?>">
    <div class="ruta-fila"><nav class="ruta" aria-label="Ruta"><a href="/">Inicio</a><?php foreach ($ruta as [$texto, $href]): ?> › <?php if ($href !== null): ?><a href="<?= V::e($href) ?>"><?= V::e($texto) ?></a><?php else: ?><?= V::e($texto) ?><?php endif; ?><?php endforeach; ?></nav></div>
    <h1<?= $clase !== '' ? ' class="' . $clase . '"' : '' ?>><?php if ($sobre !== ''): ?><span class="sobre"><?= V::e($sobre) ?></span> <span class="nombre"><?= V::e($titulo) ?></span><?php else: ?><?= V::e($titulo) ?><?php endif; ?><?php if ($registros !== ''): ?> <span class="registros"><?= V::e($registros) ?></span><?php endif; ?></h1>
<?php if (count($pestanas) > 1): ?>
    <?= H::pestanas($pestanas, (string) array_key_first($pestanas)) ?>
<?php endif; ?>
<?= $dentro ?>
</div>
