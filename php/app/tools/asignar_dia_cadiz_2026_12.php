<?php

declare(strict_types=1);

/*
 * One-shot (24-12-2026): La Merced y Señor de la Humillación, de Cádiz, salen
 * el Sábado de Pasión (dato de Javier). Tenían acompañamientos pero no estaban
 * en la nómina, y en /acompanamientos/cadiz caían en "Sin día asignado".
 *
 * Crea el día (el primero de la localidad, antes del Domingo de Ramos) y las
 * dos hermandades. No toca ningún contrato: se unen por HERMANDAD_SLUG.
 * El orden entre las dos es alfabético, no consta el de salida; se cambia en
 * el panel (/dashboard/semana-santa/cadiz).
 *
 * Re-ejecutable: lo que ya exista no se repite.
 *
 * Uso:
 *   php php/app/tools/asignar_dia_cadiz_2026_12.php             (simula)
 *   php php/app/tools/asignar_dia_cadiz_2026_12.php --aplicar
 *
 * Con --aplicar hace una copia de seguridad (VACUUM INTO) antes de tocar nada.
 */

require __DIR__ . '/_cli.php';
[, $db] = cliBootstrap('Alta abortada');

const LOCALIDAD = 'Cadiz'; // así está escrita en la BD, sin tilde
const DIA = 'Sábado de Pasión';
const HERMANDADES = ['la-merced' => 'La Merced', 'senor-de-la-humillacion' => 'Señor de la Humillación'];
$aplicar = in_array('--aplicar', $argv, true);

$pdo = new PDO('sqlite:' . $db, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$uno = static function (string $sql, array $p) use ($pdo): mixed {
    $st = $pdo->prepare($sql);
    $st->execute($p);
    return $st->fetchColumn();
};

try {
    $hayDia = $uno('SELECT ID_DIA FROM semana_santa_dia WHERE LOCALIDAD = ? AND NOMBRE = ?', [LOCALIDAD, DIA]) !== false;
    echo DIA . ': ' . ($hayDia ? 'ya existe' : 'se crea como primer día') . "\n";
    $faltan = [];
    foreach (HERMANDADES as $slug => $nombre) {
        $n = (int) $uno(
            'SELECT COUNT(*) FROM contrato c INNER JOIN contrato_localidad cl ON cl.ID_CONTRATO = c.ID_CONTRATO WHERE cl.LOCALIDAD = ? AND c.HERMANDAD_SLUG = ?',
            [LOCALIDAD, $slug]
        );
        $dia = $uno('SELECT DIA FROM hermandad WHERE LOCALIDAD = ? AND SLUG = ?', [LOCALIDAD, $slug]);
        if ($n === 0) {
            fwrite(STDERR, "Alta abortada: ningún contrato con el slug '$slug' en " . LOCALIDAD . ". No se escribe nada.\n");
            exit(1);
        }
        echo "$nombre: $n contratos, " . ($dia === false ? 'se da de alta' : "ya en la nómina ($dia)") . "\n";
        if ($dia === false) $faltan[$slug] = $nombre;
    }
    if ($hayDia && $faltan === []) {
        echo "nada que hacer\n";
        exit(0);
    }
    if (!$aplicar) {
        echo "simulación: nada escrito (repite con --aplicar)\n";
        exit(0);
    }

    $backupDir = dirname($db) . '/backups';
    if (!is_dir($backupDir) && !mkdir($backupDir, 0700, true) && !is_dir($backupDir)) {
        fwrite(STDERR, "Alta abortada: no se pudo crear $backupDir\n");
        exit(1);
    }
    $dest = $backupDir . '/mdc-' . date('Ymd-His') . '-pre-dia-cadiz.db';
    $pdo->exec("VACUUM INTO '" . str_replace("'", "''", $dest) . "'");
    echo "backup: $dest\n";

    $pdo->beginTransaction();
    $pdo->exec("UPDATE log_actor SET ACTOR = 'cli:asignar_dia_cadiz_2026_12' WHERE ID = 1");
    if (!$hayDia) {
        $pdo->prepare('UPDATE semana_santa_dia SET ORDEN = ORDEN + 1 WHERE LOCALIDAD = ?')->execute([LOCALIDAD]);
        $pdo->prepare('UPDATE hermandad SET DIA_ORDEN = DIA_ORDEN + 1 WHERE LOCALIDAD = ?')->execute([LOCALIDAD]);
        $pdo->prepare('INSERT INTO semana_santa_dia (LOCALIDAD, NOMBRE, ORDEN) VALUES (?, ?, 1)')->execute([LOCALIDAD, DIA]);
    }
    $ordenDia = (int) $uno('SELECT ORDEN FROM semana_santa_dia WHERE LOCALIDAD = ? AND NOMBRE = ?', [LOCALIDAD, DIA]);
    $orden = (int) $uno('SELECT COALESCE(MAX(ORDEN), 0) FROM hermandad WHERE LOCALIDAD = ? AND DIA = ?', [LOCALIDAD, DIA]);
    $ins = $pdo->prepare('INSERT INTO hermandad (LOCALIDAD, NOMBRE, SLUG, DIA, DIA_ORDEN, ORDEN, FUENTE) VALUES (?, ?, ?, ?, ?, ?, ?)');
    foreach ($faltan as $slug => $nombre) {
        $ins->execute([LOCALIDAD, $nombre, $slug, DIA, $ordenDia, ++$orden, 'Javier, 24-12-2026']);
    }
    $pdo->commit();
    $pdo->exec('PRAGMA wal_checkpoint(TRUNCATE)');
    echo "hecho\n";
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    fwrite(STDERR, 'Alta falló: ' . $e->getMessage() . "\n");
    exit(1);
}
