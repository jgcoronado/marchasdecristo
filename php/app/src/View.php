<?php

declare(strict_types=1);

namespace App;

/**
 * Renderizado con plantillas PHP nativas. Una vista se captura en un buffer y se
 * inyecta dentro de layout.php como $content.
 */
final class View
{
    /**
     * @param array<string,mixed> $data  variables para la plantilla
     * @param array<string,mixed> $meta  title, description, noindex, og, jsonld
     */
    public static function render(string $template, array $data = [], array $meta = []): void
    {
        $content = self::capture($template, $data);
        $config = $GLOBALS['config'];
        require APP_DIR . '/templates/layout.php';
    }

    /** @param array<string,mixed> $data */
    public static function capture(string $template, array $data = []): string
    {
        extract($data, EXTR_SKIP);
        ob_start();
        require APP_DIR . '/templates/' . $template . '.php';
        return (string) ob_get_clean();
    }

    /** Escape HTML seguro para interpolar en las plantillas. */
    public static function e(mixed $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }

    /**
     * Escapa $txt y envuelve en <mark> las palabras de $q, sin distinguir
     * mayúsculas ni tildes (a/á, n/ñ…). Busca sobre el texto SIN escapar y
     * escapa cada trozo por separado: buscar sobre el HTML ya escapado partía
     * entidades («qu» sobre «&quot;» daba «&<mark>qu</mark>ot;»).
     */
    public static function resaltar(string $txt, string $q): string
    {
        $mapa = ['a' => 'aá', 'e' => 'eé', 'i' => 'ií', 'o' => 'oó', 'u' => 'uúü', 'n' => 'nñ'];
        $base = strtr(mb_strtolower($q), ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u']);
        $pats = [];
        foreach (preg_split('/\s+/u', trim($base)) ?: [] as $w) {
            if (mb_strlen($w) < 2) {
                continue;
            }
            $pat = '';
            foreach (mb_str_split($w) as $ch) {
                $pat .= isset($mapa[$ch]) ? '[' . $mapa[$ch] . ']' : preg_quote($ch, '/');
            }
            $pats[] = $pat;
        }
        if ($pats === []) {
            return self::e($txt);
        }
        // Con una sola captura, los índices impares son las coincidencias.
        $partes = preg_split('/(' . implode('|', $pats) . ')/iu', $txt, -1, PREG_SPLIT_DELIM_CAPTURE);
        if ($partes === false) {
            return self::e($txt);
        }
        $out = '';
        foreach ($partes as $i => $p) {
            if ($p === '') {
                continue;
            }
            $out .= $i % 2 === 1 ? '<mark>' . self::e($p) . '</mark>' : self::e($p);
        }
        return $out;
    }

    /**
     * Enumeración en castellano: «A», «A y B», «A, B y C». La conjunción pasa
     * a «e» ante sonido /i/ («Pedro Morales e Ignacio…»), no ante diptongo
     * («… y Hierro»).
     *
     * @param list<string> $items
     */
    public static function listaY(array $items): string
    {
        $items = array_values(array_filter(array_map('trim', $items), static fn(string $s): bool => $s !== ''));
        if (count($items) < 2) {
            return $items[0] ?? '';
        }
        $ultimo = array_pop($items);
        $conj = preg_match('/^h?[ií](?![aeiouáéíóú])/iu', $ultimo) === 1 ? ' e ' : ' y ';
        return implode(', ', $items) . $conj . $ultimo;
    }
}
