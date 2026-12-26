<?php use App\View as V;
/** Acompañamientos históricos de una localidad: día → hermandad y paso → serie
 *  de bandas, de lo más reciente a lo más antiguo. Todo a la vista, sin
 *  desplegables (condición de Javier); los filtros solo recortan si se usan.
 *  La vista la monta App\AcompSerie; aquí solo se pinta.
 *  @var string $localidad  @var string $slug
 *  @var string $pieza ('paso' | 'trono')
 *  @var array{eje:array{ini:int,fin:int},nContratos:int,dias:list<array>} $serie
 *  @var array<string,list<array{localidad:string,nombre:string,slug:string,n:int,principal:bool}>> $grupos */
$dias = $serie['dias'];
$n = $serie['nContratos'];
$suyas = [];
foreach ($grupos as $ls) {
    if (in_array($slug, array_column($ls, 'slug'), true)) $suyas = $ls;
}
$ids = [];
?>
<?php ob_start(); ?>
    <?php /* Solo con JS: sin él, el histórico se lee entero y a otro municipio se va por el índice. */ ?>
    <div class="acomp-filtros" data-acomp-filtros>
        <label><span>Provincia</span><select class="campo" data-ir><?php foreach ($grupos as $prov => $ls): ?><option value="/acompanamientos/<?= V::e($ls[0]['slug']) ?>"<?= $ls === $suyas ? ' selected' : '' ?>><?= V::e((string) $prov) ?></option><?php endforeach; ?></select></label>
        <label><span>Municipio</span><select class="campo" data-ir><?php foreach ($suyas as $l): ?><option value="/acompanamientos/<?= V::e($l['slug']) ?>"<?= $l['slug'] === $slug ? ' selected' : '' ?>><?= V::e($l['nombre']) ?></option><?php endforeach; ?></select></label>
        <label class="f-texto"><span>Filtrar</span><input class="campo" type="search" data-f="texto" placeholder="<?= V::e("Hermandad, $pieza o banda") ?>"></label>
        <label><span>Día</span><select class="campo" data-f="dia"><option value="">Todos</option><?php foreach ($dias as $d): ?><option value="<?= V::e($d['slug']) ?>"><?= V::e($d['nombre']) ?></option><?php endforeach; ?></select></label>
        <label><span>Año</span><select class="campo" data-f="anio"><option value="">Todos</option><?php for ($y = $serie['eje']['fin']; $y >= $serie['eje']['ini']; $y--): if (in_array($y, App\AcompSerie::ANIOS_SIN_PROCESION, true)) continue; ?><option><?= $y ?></option><?php endfor; ?></select></label>
    </div>
<?php $filtros = (string) ob_get_clean(); ?>
<?= V::capture('_cab_pagina', ['ruta' => [['Acompañamientos', '/acompanamientos'], [$localidad, null]], 'sobre' => 'Acompañamientos en', 'titulo' => $localidad,
    'registros' => number_format($n, 0, ',', '.') . ($n === 1 ? ' registro' : ' registros'), 'dentro' => $filtros]) ?>
<?php if ($dias === []): ?>
<p>Todavía no hay acompañamientos registrados para <?= V::e($localidad) ?>.</p>
<?php endif; ?>
<p class="acomp-vacio" role="status" data-acomp-vacio hidden>No hay acompañamientos con esos filtros.</p>
<?php foreach ($dias as $d): ?>
<section class="acomp-dia" aria-labelledby="<?= V::e($d['slug']) ?>">
    <h2 id="<?= V::e($d['slug']) ?>"><?= V::e($d['nombre']) ?></h2>
    <div class="acomps">
<?php foreach ($d['hermandades'] as $h): foreach ($h['pasos'] as $p):
    // El ancla de la hermandad (la enlaza la ficha de banda), solo en su primer bloque.
    $id = isset($ids[$h['slug']]) ? '' : 'h-' . $h['slug'];
    $ids[$h['slug']] = true; ?>
<?= V::capture('_acomp_paso', ['hermandad' => $h['nombre'], 'paso' => $p['nombre'], 'serie' => $p['serie'], 'id' => $id, 'lugar' => null]) ?>
<?php endforeach; endforeach; ?>
    </div>
</section>
<?php endforeach; ?>
<script src="/assets/acompanamientos.js?v=<?= (int) @filemtime(PUBLIC_DIR . '/assets/acompanamientos.js') ?>" defer></script>
