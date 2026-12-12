<?php use App\View as V;
/**
 * Resultados de la búsqueda global (M3). Destino sin-JS del formulario de la
 * cabecera y "ver todo" con más resultados por tipo. El desplegable en vivo lo
 * pinta catalog.js contra /api/buscar; aquí se renderiza en servidor.
 *
 * @var string $q
 * @var int $total
 * @var array<string,array{etiqueta:string,items:list<array{tipo:string,titulo:string,sub:string,url:string}>}> $grupos
 */
?>
<article class="record buscar-pagina">
    <h1>Buscar en el catálogo</h1>

    <form class="list-search" action="/buscar" method="get" role="search" aria-label="Nueva búsqueda">
        <svg class="list-search-ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
        <input type="search" name="q" value="<?= V::e($q) ?>"
               placeholder="Buscar en el catálogo…"
               aria-label="Buscar en el catálogo" autofocus>
        <button class="btn btn-neutral" type="submit">Buscar</button>
    </form>

<?php if ($q === ''): ?>
    <p class="asiento">Escribe para buscar a la vez entre marchas procesionales, compositores, bandas y discos.</p>
<?php elseif ($total === 0): ?>
    <p class="bio-empty">No se ha encontrado nada para «<?= V::e($q) ?>». Prueba con menos palabras o comprueba la ortografía.</p>
<?php else: ?>
    <p class="asiento"><b><?= (int) $total ?></b> resultado<?= $total === 1 ? '' : 's' ?> para «<?= V::e($q) ?>».</p>
    <nav class="buscar-tipos" aria-label="Tipos de resultado">
<?php foreach ($grupos as $gk => $grupo): if ($grupo['items'] === []) continue; ?>
        <a href="#g-<?= V::e((string) $gk) ?>"><?= V::e($grupo['etiqueta']) ?> <b><?= count($grupo['items']) ?></b></a>
<?php endforeach; ?>
    </nav>

    <div class="stack buscar-grupos">
<?php foreach ($grupos as $gk => $grupo): if ($grupo['items'] === []) continue; ?>
        <section class="card" id="g-<?= V::e((string) $gk) ?>">
            <div class="shead"><h2><?= V::e($grupo['etiqueta']) ?> <span class="cnt">(<?= count($grupo['items']) ?>)</span></h2></div>
            <ul class="buscar-lista">
<?php foreach ($grupo['items'] as $it): ?>
                <li>
                    <a href="<?= V::e($it['url']) ?>"><?= V::resaltar((string) $it['titulo'], $q) ?></a>
<?php if ($it['sub'] !== ''): ?>
                    <span class="buscar-sub"><?= V::e($it['sub']) ?></span>
<?php endif; ?>
                </li>
<?php endforeach; ?>
            </ul>
        </section>
<?php endforeach; ?>
    </div>
<?php endif; ?>
</article>
