<?php use App\View as V; use App\Slug as S;
/** Clasificación: puesto, nombre y cifra. Los empates comparten puesto.
 *  @var string $rotulo  qué se clasifica  @var string $cuenta  qué se cuenta
 *  @var list<array{0:string,1:?string,2:int,3?:list<array{autorId:int|string,nombre:string}>}> $filas
 *       [nombre, href|null, cifra, autores] */
$puesto = 0; $previa = null;
$conAutor = isset($filas[0][3]);
?>
<table class="tabla num-1 con-inicio num-ancho">
    <thead><tr><th scope="col" class="n n0"><abbr title="Puesto">N.º</abbr></th><th scope="col" class="p"><?= V::e($rotulo) ?></th><?php if ($conAutor): ?><th scope="col" class="s">Autor</th><?php endif; ?><th scope="col" class="n n1"><?= V::e($cuenta) ?></th></tr></thead>
    <tbody>
<?php foreach ($filas as $i => $f): if ($f[2] !== $previa) { $puesto = $i + 1; $previa = $f[2]; } ?>
        <tr>
            <td class="n n0"><?= $puesto ?></td>
            <td class="p"><?= $f[1] !== null ? '<a href="' . V::e($f[1]) . '">' . V::e($f[0]) . '</a>' : V::e($f[0]) ?></td>
<?php if ($conAutor): ?>
            <td class="s"><?= implode(', ', array_map(static fn(array $a): string => '<a href="' . V::e(S::buildDetailPath('autor', $a['autorId'], (string) $a['nombre'])) . '">' . V::e($a['nombre']) . '</a>', $f[3] ?? [])) ?></td>
<?php endif; ?>
            <td class="n n1"><?= number_format($f[2], 0, ',', '.') ?></td>
        </tr>
<?php endforeach; ?>
    </tbody>
</table>
