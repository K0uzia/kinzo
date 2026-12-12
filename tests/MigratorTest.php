<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

/**
 * Découpage des migrations, fins de ligne LF et CRLF (une copie du dépôt sous Windows passe en CRLF) :
 *   php tests/MigratorTest.php        (code de sortie 1 si un cas échoue)
 * Couvre : séparateur « -- @separateur » reconnu en CRLF, mêmes instructions qu'en LF, déclencheurs entiers ;
 * toutes les migrations du dépôt appliquées en CRLF sur une base SQLite temporaire.
 */

ob_start();
$base = sys_get_temp_dir() . '/migrator-test-' . bin2hex(random_bytes(4)) . '.sqlite';
$dossier = sys_get_temp_dir() . '/migrator-test-' . bin2hex(random_bytes(4));
$_ENV['APP_ENV'] = 'local';
$_ENV['APP_KEY'] = str_repeat('a1', 32); // clé de test, jamais une vraie clé
$_ENV['DB_DSN'] = 'sqlite:' . $base;
$_ENV['IMAGES_DIR'] = $base . '-images'; // images du test (marque de panne de TMDB comprise), jamais data/images
require dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\Db;
use App\Core\Migrator;

$echecs = 0;
$ok = static function (bool $condition, string $cas) use (&$echecs): void {
    fwrite(STDOUT, ($condition ? 'ok     ' : 'ÉCHEC  ') . $cas . PHP_EOL);
    $echecs += $condition ? 0 : 1;
};

$lf = (string) file_get_contents(ROOT . '/migrations/490_communaute.sql');
$crlf = str_replace("\n", "\r\n", str_replace("\r\n", "\n", $lf));
$enLf = Migrator::statements($lf);
$enCrlf = Migrator::statements($crlf);
$ok(count($enCrlf) === count($enLf) && count($enLf) > 2, 'CRLF : autant d\'instructions qu\'en LF (' . count($enLf) . ')');
$declencheurs = array_values(array_filter($enCrlf, static fn (string $s): bool => str_contains($s, 'CREATE TRIGGER')));
$ok($declencheurs !== [] && array_filter($declencheurs, static fn (string $s): bool => !str_contains($s, 'BEGIN') || !str_ends_with(rtrim($s), 'END;') && !str_ends_with(rtrim($s), 'END')) === [], 'CRLF : chaque déclencheur garde son BEGIN et son END');

// Toutes les migrations du dépôt, converties en CRLF, appliquées sur une base vide.
mkdir($dossier);
foreach (glob(ROOT . '/migrations/*.sql') ?: [] as $fichier) {
    $texte = str_replace("\n", "\r\n", str_replace("\r\n", "\n", (string) file_get_contents($fichier)));
    file_put_contents($dossier . '/' . basename($fichier), $texte);
}
$erreur = null;
try {
    Migrator::run($dossier);
} catch (Throwable $e) {
    $erreur = $e->getMessage();
}
$ok($erreur === null, 'CRLF : toutes les migrations s\'appliquent' . ($erreur !== null ? ' (' . $erreur . ')' : ''));
$ok((int) Db::run("SELECT COUNT(*) FROM sqlite_master WHERE type = 'trigger' AND name = 'moderation_journal_sans_modification'")->fetchColumn() === 1, 'CRLF : déclencheur du journal de modération créé');

foreach (glob($dossier . '/*.sql') ?: [] as $fichier) {
    unlink($fichier);
}
rmdir($dossier);
@unlink($base);
@unlink($base . '-wal');
@unlink($base . '-shm');
fwrite(STDOUT, $echecs === 0 ? "Tout est bon.\n" : "$echecs échec(s).\n");
ob_end_clean();
exit($echecs === 0 ? 0 : 1);
