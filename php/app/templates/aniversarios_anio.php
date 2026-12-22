<?php use App\View as V; use App\Pages as P;
/** Marchas que cumplen aniversario redondo en un año (N-09).
 *  @var string $h1  @var string $anio
 *  @var list<array{ANIOS:int,ANIO_COMPUESTO:int,result:array}> $tramos
 *  @var list<array{href:string,label:string,cnt:?int}> $vease */
$num = static fn($n): string => number_format((int) $n, 0, ',', '.');
?>
<div class="stack list-page">
    <div class="crumbs">
        <span><a href="/">Inicio</a> › <a href="/aniversarios">Aniversarios</a> › <?= V::e($anio) ?></span>
    </div>

    <div class="toolbar">
        <h1 class="rescount"><?= V::e($h1) ?></h1>
    </div>

    <p class="welcome-text">Marchas procesionales que cumplen un aniversario redondo (25, 50, 75, 100 años o
        más) en <?= V::e($anio) ?>, agrupadas por el año en que se compusieron.</p>

    <div class="stack">
<?php foreach ($tramos as $t):
    $centenario = $t['ANIOS'] % 100 === 0;
    $result = $t['result'];
    $total = (int) $result['totalRows']; ?>
        <details class="collapse" open>
            <summary class="collapse-title"><?php if ($centenario): ?>🎉 <?php endif; ?><?= $t['ANIOS'] ?> años — compuestas en <?= $t['ANIO_COMPUESTO'] ?><?php if ($centenario): ?> (centenario)<?php endif; ?></summary>
            <div class="collapse-content">
                <?= V::capture('_tabla_marchas', ['filas' => $result['data'], 'columnas' => ['autor', 'dedicatoria', 'localidad']]) ?>
<?php if ($total > (int) $result['rowsReturned']): ?>
                <p class="muted">Mostrando <?= $num($result['rowsReturned']) ?> de <?= $num($total) ?> —
                    <a href="<?= V::e(P::anioHubPath($t['ANIO_COMPUESTO'])) ?>">ver el catálogo completo de <?= $t['ANIO_COMPUESTO'] ?></a>.</p>
<?php endif; ?>
            </div>
        </details>
<?php endforeach; ?>
    </div>

<?php if ($vease !== []): ?>
    <div class="shead"><h2>Véase también</h2></div>
    <ul class="vease">
<?php foreach ($vease as $vs): ?>
        <li><a href="<?= V::e($vs['href']) ?>"><?= V::e($vs['label']) ?></a><?php if ($vs['cnt'] !== null): ?> <span class="cnt"><?= $num($vs['cnt']) ?> registros</span><?php endif; ?></li>
<?php endforeach; ?>
    </ul>
<?php endif; ?>
</div>
