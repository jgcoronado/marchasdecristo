<?php use App\View as V; use App\Slug as S; use App\Html as H;
/** @var array<string,string> $criteria @var array $result @var int $page @var int $limit
 *  @var array{decada:list<array>} $facets */
$val = static fn(string $k): string => V::e($criteria[$k] ?? '');
$num = static fn($n): string => number_format((int) $n, 0, ',', '.');

/** URL del explorador con los criterios actuales más/menos los cambios dados. */
$href = static function (array $over) use ($criteria): string {
    $q = array_filter(array_merge($criteria, $over), static fn($x) => $x !== '' && $x !== null);
    unset($q['page']);
    return '/disco' . ($q !== [] ? '?' . http_build_query($q) : '');
};
$orden = (string) ($criteria['orden'] ?? 'anio');
$dir = (string) ($criteria['dir'] ?? 'asc');
/** Enlace de cabecera ordenable: alterna asc/desc al reordenar por la misma columna. */
$sortHref = static function (string $col) use ($href, $orden, $dir): string {
    $next = ($orden === $col && $dir === 'asc') ? 'desc' : 'asc';
    return $href(['orden' => $col, 'dir' => $next]);
};
$arrow = static fn(string $col): string => $orden === $col ? ($dir === 'asc' ? '↑' : '↓') : '↕';
$ariaSort = static fn(string $col): string => $orden === $col ? ($dir === 'asc' ? 'ascending' : 'descending') : 'none';

$total = (int) $result['totalRows'];
$hayFiltro = array_filter($criteria, static fn($x) => trim((string) $x) !== '') !== [];
?>
<div class="stack list-page">
    <div class="toolbar">
        <h1 class="rescount">Discos — <b><?= $num($total) ?></b> registros</h1>
<?php if ($hayFiltro): ?>
        <a class="clearall" href="/disco">limpiar filtros ×</a>
<?php endif; ?>
    </div>

    <form class="list-search" action="/disco" method="GET" role="search" aria-label="Buscar discos">
        <svg class="list-search-ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
        <input type="search" name="nombre" value="<?= $val('nombre') ?>" placeholder="Nombre del disco…" aria-label="Buscar discos">
<?php foreach ($criteria as $ck => $cv): if ($ck === 'nombre' || $ck === 'page' || trim((string) $cv) === '') continue; ?>
        <input type="hidden" name="<?= V::e($ck) ?>" value="<?= V::e((string) $cv) ?>">
<?php endforeach; ?>
        <button class="btn btn-neutral" type="submit">Buscar</button>
    </form>

    <details class="facet-rail-toggle" open>
        <summary class="rail-title">Refinar por</summary>
        <div class="facet-groups">
<?php if ($facets['decada'] !== []): ?>
            <div class="fgroup">
                <div class="ftitle">Década</div>
<?php foreach ($facets['decada'] as $f):
    $d0 = (string) $f['K'];
    $on = ($criteria['decada'] ?? '') === $d0; ?>
                <a rel="nofollow" class="fopt<?= $on ? ' on' : '' ?>" href="<?= V::e($href(['decada' => $on ? '' : $d0])) ?>"><?= V::e($d0) ?>s<?php if ($on): ?> <span class="x">×</span><?php endif; ?><span class="fcount"><?= $num($f['N']) ?></span></a>
<?php endforeach; ?>
            </div>
<?php endif; ?>
        </div>
    </details>

    <div class="toolbar toolbar-orden">
        <?= H::porPagina($limit, '/disco', $criteria) ?>
    </div>

    <section>
<?php if ($total === 0): ?>
            <p class="bio-empty">No se han encontrado discos con esos criterios.</p>
<?php else: ?>
            <div class="scrollx tableList">
            <table class="reg apila">
                <thead><tr>
                    <th aria-sort="<?= $ariaSort('nombre') ?>"><a rel="nofollow" class="sortcol" href="<?= V::e($sortHref('nombre')) ?>">Nombre <span class="ar"><?= $arrow('nombre') ?></span></a></th>
                    <th aria-sort="<?= $ariaSort('banda') ?>"><a rel="nofollow" class="sortcol" href="<?= V::e($sortHref('banda')) ?>">Banda <span class="ar"><?= $arrow('banda') ?></span></a></th>
                    <th aria-sort="<?= $ariaSort('anio') ?>"><a rel="nofollow" class="sortcol" href="<?= V::e($sortHref('anio')) ?>">Año <span class="ar"><?= $arrow('anio') ?></span></a></th>
                    <th class="col-escucha" title="¿Hay dónde escucharlo?">Escuchar</th>
                </tr></thead>
                <tbody>
<?php foreach ($result['data'] as $d): ?>
                    <tr>
                        <td class="ap-t"><a href="<?= V::e(S::buildDetailPath('disco', $d['ID_DISCO'], (string) $d['NOMBRE_CD'])) ?>"><?= V::e($d['NOMBRE_CD']) ?></a></td>
                        <td class="ap-l">
<?php if (!empty($d['ID_BANDA'])): ?>
                            <a href="<?= V::e(S::buildDetailPath('banda', $d['ID_BANDA'], (string) $d['BANDA'])) ?>"><?= V::e($d['BANDA']) ?></a>
<?php else: ?>
                            <span class="muted">—</span>
<?php endif; ?>
                        </td>
                        <td class="ap-d"><?= !empty($d['FECHA_CD']) ? V::e($d['FECHA_CD']) : '—' ?></td>
                        <td class="col-escucha ap-m<?= empty($d['TIENE_STREAMING']) ? ' ap-v' : '' ?>" data-l="Escuchar">
<?php if (!empty($d['TIENE_STREAMING'])): ?>
                            <span class="ico-escucha" role="img" aria-label="Disponible en streaming" title="Disponible en streaming">
                                <svg viewBox="0 0 16 16" width="15" height="15" aria-hidden="true" focusable="false">
                                    <circle cx="8" cy="8" r="7" fill="none" stroke="currentColor" stroke-width="1.4"/>
                                    <path d="M6.4 5.2 11 8l-4.6 2.8Z" fill="currentColor"/>
                                </svg>
                            </span>
<?php else: ?>
                            <span class="muted" aria-label="Sin enlaces de streaming" title="Sin enlaces de streaming">—</span>
<?php endif; ?>
                        </td>
                    </tr>
<?php endforeach; ?>
                </tbody>
            </table>
            </div>
            <?= H::pagination($page, $total, $limit, '/disco', $criteria) ?>
<?php endif; ?>
    </section>
</div>
