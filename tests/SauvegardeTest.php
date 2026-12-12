<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

/**
 * Sauvegardes chiffrées (modules/sauvegarde-chiffree) sur une base Kinzo migrée, dans un dossier temporaire et avec une
 * clé de test : jamais data/ ni la BACKUP_KEY du .env.
 *   php tests/SauvegardeTest.php        (code de sortie 1 si un cas échoue)
 * Couvre : chiffrement, octet modifié, fichier tronqué ou rallongé refusés, restauration dans une base vide et dans
 * une base existante (sauvegarde de sécurité d'abord), rétention de 30 jours, lecture stricte de la clé.
 */

$dossier = sys_get_temp_dir() . '/sauvegarde-test-' . bin2hex(random_bytes(4));
mkdir($dossier, 0700, true);
$base = $dossier . '/kinzo.sqlite';
$_ENV['APP_ENV'] = 'local';
$_ENV['APP_KEY'] = str_repeat('ab', 32); // clé de test, jamais une vraie clé
$_ENV['DB_DSN'] = 'sqlite:' . $base;
$_ENV['IMAGES_DIR'] = $base . '-images'; // images du test (marque de panne de TMDB comprise), jamais data/images
require dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\Db;
use App\Core\Migrator;
use App\Sauvegarde\Sauvegarde;

Migrator::run();
Db::run("INSERT INTO membres (email, pseudo, age_confirme_le, password_hash, cree_le) VALUES ('un@exemple.org', 'un', :t, 'x', :t), ('deux@exemple.org', 'deux', :t, 'x', :t)", ['t' => now()]);

$echecs = 0;
$ok = static function (bool $vrai, string $cas) use (&$echecs): void {
    fwrite(STDOUT, ($vrai ? 'ok     ' : 'ÉCHEC  ') . $cas . PHP_EOL);
    $echecs += $vrai ? 0 : 1;
};
$cle = sodium_crypto_secretstream_xchacha20poly1305_keygen();
$reglages = (array) config('sauvegarde');
$nouvelle = static fn (string $b): Sauvegarde => new Sauvegarde($b, $dossier . '/sauvegardes', $cle, $reglages);
$membres = static fn (string $b): int => (int) (new PDO('sqlite:' . $b))->query('SELECT COUNT(*) FROM membres')->fetchColumn();

try {
    $s = $nouvelle($base);
    $r = $s->creer('quotidienne');
    $ok($r['chiffre'] && str_ends_with($r['nom'], '.sqlite.gz.enc'), 'sauvegarde chiffrée créée : ' . $r['nom']);
    $ok(PHP_OS_FAMILY === 'Windows' || (fileperms($r['fichier']) & 0777) === 0600, 'fichier en 0600');
    $ok(!str_contains((string) file_get_contents($r['fichier']), 'un@exemple.org'), 'aucune adresse en clair dans le fichier');
    $ok($s->verifier($r['fichier'])['ok'], 'sauvegarde intacte acceptée');

    // Intégrité : un octet modifié (en-tête, milieu, fin), tronqué ou rallongé, tout est refusé.
    $octets = (string) file_get_contents($r['fichier']);
    foreach ([10, intdiv(strlen($octets), 2), strlen($octets) - 1] as $position) {
        $altere = $octets;
        $altere[$position] = chr(ord($altere[$position]) ^ 1);
        file_put_contents($r['fichier'], $altere);
        $ok(!$s->verifier($r['fichier'])['ok'], "octet $position modifié : refusé");
    }
    file_put_contents($r['fichier'], substr($octets, 0, -40));
    $ok(!$s->verifier($r['fichier'])['ok'], 'fichier tronqué : refusé');
    file_put_contents($r['fichier'], $octets . 'x');
    $ok(!$s->verifier($r['fichier'])['ok'], 'fichier rallongé : refusé');
    file_put_contents($r['fichier'], $octets);
    $autre = new Sauvegarde($base, $dossier . '/sauvegardes', sodium_crypto_secretstream_xchacha20poly1305_keygen(), $reglages);
    $ok(!$autre->verifier($r['fichier'])['ok'], 'mauvaise clé : refusée');

    // Restauration dans une base vide (fichier absent) : base rendue telle qu'à la sauvegarde.
    $vide = $dossier . '/vide.sqlite';
    $res = $nouvelle($vide)->restaurer($r['fichier']);
    $ok($res['securite'] === null && $membres($vide) === 2, 'restauration dans une base vide : 2 comptes (' . $res['methode'] . ')');
    $ok((new PDO('sqlite:' . $vide))->query('PRAGMA integrity_check')->fetchColumn() === 'ok', 'base restaurée intègre');

    // Restauration sur une base existante : sauvegarde de sécurité d'abord, qui garde l'état d'avant.
    Db::run("INSERT INTO membres (email, pseudo, age_confirme_le, password_hash, cree_le) VALUES ('trois@exemple.org', 'trois', :t, 'x', :t)", ['t' => now()]);
    // Connexion du site fermée : sans l'extension sqlite3 (CT du hub), la restauration remplace le fichier, site arrêté.
    (new ReflectionProperty(Db::class, 'pdo'))->setValue(null, null);
    $res = $s->restaurer($r['fichier']);
    $ok($res['securite'] !== null && is_file($res['securite']), 'sauvegarde de sécurité faite avant de remplacer');
    $ok($membres($base) === 2, 'base remplacée : 2 comptes');
    $ok($s->verifier((string) $res['securite'])['comptes']['membres']['sauvegarde'] === 3, 'la sauvegarde de sécurité garde les 3 comptes d\'avant');

    // Rétention : 30 jours, rien de mensuel en plus ; la plus récente n'est jamais supprimée.
    $supprimes = $s->appliquerRetention(time() + 40 * 86400);
    $ok(count($supprimes) === 1 && count($s->lister()) === 1, 'rétention à 40 jours : seule la plus récente reste');

    // Clé lue strictement.
    $refus = static function (callable $f): bool {
        try {
            $f();
            return false;
        } catch (RuntimeException) {
            return true;
        }
    };
    $ok($refus(static fn () => Sauvegarde::cle(str_repeat('g', 64))), 'clé non hexadécimale refusée');
    $ok($refus(static fn () => Sauvegarde::cle(str_repeat('ab', 31))), 'clé trop courte refusée');
    $ok($refus(static fn () => Sauvegarde::cle(str_repeat('ab', 32), str_repeat('ab', 32))), 'clé égale à APP_KEY refusée');
    $ok(Sauvegarde::cle('') === null, 'clé vide : aucune (sauvegarde refusée hors local)');
    $prod = new Sauvegarde($base, $dossier . '/sauvegardes', null, ['exiger_chiffrement' => true] + $reglages);
    $ok($refus(static fn () => $prod->creer('quotidienne')), 'sans clé hors local : aucune sauvegarde en clair');
} finally {
    (new ReflectionProperty(Db::class, 'pdo'))->setValue(null, null); // connexion fermée avant d'effacer le dossier
    Sauvegarde::supprimerDossier($dossier);
}

fwrite(STDOUT, $echecs === 0 ? "Tout est bon.\n" : "$echecs échec(s).\n");
exit($echecs === 0 ? 0 : 1);
