<?php use App\View as V; use App\Slug as S; use App\Html as H;
/** Tabla de marchas, la misma en el buscador, los hubs, la ficha de compositor,
 *  la de banda y la de dedicatoria. En móvil la fila enseña el título y, debajo,
 *  las columnas de texto; el año y el audio quedan a la derecha.
 *
 *  @var list<array<string,mixed>> $filas  con TIENE_RRSS y N_GRAB (Repo)
 *  @var list<string> $columnas  autor | anio | dedicatoria | localidad | banda; el audio va siempre
 *  @var ?string $id           id de la tabla (para el filtro y las décadas)
 *  @var ?bool $ordenaJs       ordenar en el navegador al pulsar la cabecera
 *  @var ?int $tope            filas a la vista de entrada; el resto, con un botón (catalog.js)
 *  @var ?string $topeRotulo   texto de ese botón, si no vale «Ver las N»
 *  @var ?array<string,array{0:string,1:string}> $enlaces  columna => [href, aria-sort], si ordena el servidor */
$id ??= ''; $ordenaJs ??= false; $enlaces ??= []; $tope ??= 0; $topeRotulo ??= '';
$rotulos = ['marcha' => 'Marcha', 'autor' => 'Autor', 'anio' => 'Año', 'dedicatoria' => 'Dedicatoria', 'localidad' => 'Localidad', 'banda' => 'Banda de estreno', 'audio' => 'Audio'];
// La localidad acompaña a la dedicatoria en su misma línea en móvil: su propia
// columna solo se ve en pantallas anchas.
$conLocalidad = in_array('localidad', $columnas, true);
$clase = fn(string $c): string => match ($c) { 'marcha' => 'p', 'anio' => 'n n1', 'audio' => in_array('anio', $columnas, true) ? 'n n2' : 'n n1', 'localidad' => 'pc', default => 's' };
$dato = static fn(mixed $v): string => in_array((string) $v, ['', '0'], true) ? '' : (string) $v;
?>
<table class="tabla <?= in_array('anio', $columnas, true) ? 'num-2' : 'num-1' ?>"<?= $id !== '' ? ' id="' . V::e($id) . '"' : '' ?><?= $ordenaJs ? ' data-sortable' : '' ?><?= $tope > 0 ? ' data-tope="' . $tope . '"' . ($topeRotulo !== '' ? ' data-tope-rotulo="' . V::e($topeRotulo) . '"' : '') : '' ?>>
    <thead><tr>
<?php foreach (['marcha', ...$columnas, 'audio'] as $c): ?>
        <th scope="col" class="<?= $clase($c) ?> col-<?= $c ?>"<?= $c === 'anio' || $c === 'audio' ? ' data-type="num"' : '' ?><?= isset($enlaces[$c]) ? ' aria-sort="' . $enlaces[$c][1] . '"' : '' ?>><?= isset($enlaces[$c]) ? H::orden($rotulos[$c], $enlaces[$c][0]) : $rotulos[$c] ?></th>
<?php endforeach; ?>
    </tr></thead>
    <tbody>
<?php foreach ($filas as $m):
    $anio = H::anio($m['FECHA'] ?? null);
    $dedic = $dato($m['DEDICATORIA'] ?? '');
    $loc = $dato($m['LOCALIDAD'] ?? ''); ?>
        <tr<?= $id === 'est-table' ? ' data-dec="' . ($anio !== '' ? intdiv((int) $anio, 10) * 10 : '') . '"' : '' ?>>
            <td class="p"><a href="<?= V::e(S::buildDetailPath('marcha', $m['ID_MARCHA'], (string) $m['TITULO'])) ?>"><?= V::e($m['TITULO']) ?></a></td>
<?php foreach ($columnas as $c): ?>
            <td class="<?= $clase($c) ?>"><?php
    if ($c === 'anio') {
        echo $anio;
    } elseif ($c === 'autor') {
        echo implode(', ', array_map(static fn(array $a): string => '<a href="' . V::e(S::buildDetailPath('autor', $a['autorId'], (string) $a['nombre'])) . '">' . V::e($a['nombre']) . '</a>', $m['AUTOR'] ?? []));
    } elseif ($c === 'dedicatoria') {
        echo V::e($dedic);
        if ($conLocalidad && $loc !== '') echo '<span class="mov">' . ($dedic !== '' ? ', ' : '') . V::e($loc) . '</span>';
        elseif (!$conLocalidad && $loc !== '') echo ($dedic !== '' ? ', ' : '') . V::e($loc);
    } elseif ($c === 'localidad') {
        echo V::e($loc);
    } elseif ($c === 'banda' && !empty($m['BANDA_ESTRENO']) && !empty($m['BANDA_BREVE'])) {
        echo '<a href="' . V::e(S::buildDetailPath('banda', $m['BANDA_ESTRENO'], (string) $m['BANDA_BREVE'])) . '">' . V::e($m['BANDA_BREVE']) . '</a>'
            . (!empty($m['BANDA_LOC']) ? ' (' . V::e($m['BANDA_LOC']) . ')' : '');
    } ?></td>
<?php endforeach; ?>
            <td class="<?= $clase('audio') ?>" data-v="<?= (int) ($m['N_GRAB'] ?? 0) + (!empty($m['TIENE_RRSS']) ? 0.5 : 0) ?>"><?= H::audio($m['N_GRAB'] ?? 0, $m['TIENE_RRSS'] ?? false) ?></td>
        </tr>
<?php endforeach; ?>
    </tbody>
</table>
<?= H::leyendaAudio() ?>
