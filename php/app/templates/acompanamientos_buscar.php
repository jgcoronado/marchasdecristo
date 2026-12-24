<?php use App\View as V; use App\Html as H;
/** Resultados de buscar acompañamientos en todas las localidades (AcompBusqueda).
 *  @var string $h1  @var int $total  @var int $page  @var int $limit
 *  @var array<string,string> $criteria  @var array<string,list<array>> $grupos
 *  @var list<array{provincia:string,municipio:string,slug:string,dia:string,hermandad:string,hermandadSlug:string,paso:string,serie:list<array>}> $pasos */
?>
<?= V::capture('_acomp_buscador', ['h1' => $h1, 'total' => $total, 'unidad' => ['paso', 'pasos'], 'criteria' => $criteria, 'grupos' => $grupos]) ?>
<section class="resultados" aria-label="Resultados">
<?php if ($total === 0): ?>
    <p><?= in_array((int) ($criteria['anio'] ?? 0), App\AcompSerie::ANIOS_SIN_PROCESION, true) ? 'En ' . (int) $criteria['anio'] . ' no hubo procesiones.' : 'No se han encontrado acompañamientos con esos criterios.' ?></p>
<?php else: ?>
    <div class="acomps">
<?php foreach ($pasos as $p): ?>
<?= V::capture('_acomp_paso', [
    'hermandad' => $p['hermandad'], 'paso' => $p['paso'], 'serie' => $p['serie'], 'id' => '',
    'lugar' => [$p['municipio'], $p['provincia'], '/acompanamientos/' . $p['slug'] . '#h-' . $p['hermandadSlug']],
]) ?>
<?php endforeach; ?>
    </div>
    <?= H::paginador($page, $total, $limit, '/acompanamientos', $criteria) ?>
<?php endif; ?>
</section>
