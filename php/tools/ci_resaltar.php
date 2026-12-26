<?php

declare(strict_types=1);

/*
 * Pruebas de View::resaltar (resaltado de /buscar) y Db::claveOrden (orden alfabético).
 *
 * Por qué importa: el resaltado envuelve en <mark> las palabras buscadas. Si se
 * busca sobre el texto ya escapado, una consulta como «qu» parte la entidad
 * &quot; de un título con comillas y el visitante ve «&quot;» en pantalla.
 *
 * Uso: php php/tools/ci_resaltar.php
 */

use App\Db;
use App\View;

require __DIR__ . '/../app/src/View.php';
require __DIR__ . '/../app/src/Db.php';

$fallos = 0;
function comprobar(string $nombre, bool $ok): void
{
    global $fallos;
    echo ($ok ? 'ok   ' : 'FAIL ') . $nombre . "\n";
    if (!$ok) {
        $fallos++;
    }
}

// 1. Nunca se parte una entidad: sin las marcas, el resultado es el escapado.
$titulos = ['La "Quinta" Angustia', 'Mater Dolorosa & Esperanza', "O'Donnell en la Madrugá", 'a < b > c'];
foreach ($titulos as $t) {
    foreach (['qu', 'quot', 'amp', '039', 'lt', 'gt', 'mat', 'don'] as $q) {
        $out = View::resaltar($t, $q);
        comprobar("entidades intactas: «{$t}» con «{$q}»", strip_tags($out) === View::e($t));
    }
}

// 2. Sin distinguir tildes ni mayúsculas, y conserva el texto original.
comprobar('tildes: García', View::resaltar('García Pérez', 'garcia') === '<mark>García</mark> Pérez');
comprobar('ñ: Año', View::resaltar('Año Nuevo', 'ano') === '<mark>Año</mark> Nuevo');
comprobar('mayúsculas', View::resaltar('CONSUELO Gitano', 'consuelo') === '<mark>CONSUELO</mark> Gitano');
comprobar('varias palabras', View::resaltar('Consuelo Gitano', 'gitano consuelo') === '<mark>Consuelo</mark> <mark>Gitano</mark>');

// 3. Palabras de una sola letra no se marcan; sin consulta, solo se escapa.
comprobar('una letra', View::resaltar('Ana', 'a') === 'Ana');
comprobar('consulta vacía', View::resaltar('A & B', '') === 'A &amp; B');

// 4. Lo marcado también va escapado.
comprobar('marca escapada', View::resaltar('Q&A', 'q&') === '<mark>Q&amp;</mark>A');

// 5. Orden alfabético: ni tildes, ni mayúsculas, ni signos iniciales.
$titulos = ['Zambra', '…Y bajó la luna', 'Ángel', '¿Quién?', 'Bendición', '"Misericordia"'];
usort($titulos, static fn(string $a, string $b): int => strcmp(Db::claveOrden($a), Db::claveOrden($b)));
comprobar('orden alfabético', $titulos === ['Ángel', 'Bendición', '"Misericordia"', '¿Quién?', '…Y bajó la luna', 'Zambra']);

exit($fallos === 0 ? 0 : 1);
