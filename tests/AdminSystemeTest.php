<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

/**
 * Tests de la partie « utile » de la page Système (App\Admin\Etat) sur une base SQLite temporaire : données de TMDB
 * (cache, rafraîchissement, limite des 180 jours, tendances, correspondances), imports (nombres), notifications
 * (présence des clés, jamais leur valeur), serveur (migrations), journal PHP (adresses, IP et jetons masqués), page
 * rendue pour l'administrateur et 404 pour les autres. php tests/AdminSystemeTest.php (code de sortie 1 si un cas échoue).
 */

// Clés de notification créées par openssl, souvent chargée à la demande sous Windows : relance une fois avec l'extension.
if (!extension_loaded('openssl')) {
    if (getenv('KINZO_TEST_OPENSSL') === false && function_exists('passthru')) {
        putenv('KINZO_TEST_OPENSSL=1');
        passthru(escapeshellarg(PHP_BINARY) . ' -d extension=openssl ' . escapeshellarg(__FILE__), $code);
        exit($code);
    }
    fwrite(STDOUT, 'ÉCHEC  extension openssl de PHP absente : clés de notification non testables.' . PHP_EOL);
    exit(1);
}

ob_start();
$base =sys_get_temp_dir() . '/admin-systeme-' . bin2hex(random_bytes(4)) . '.sqlite';
$journalPhp = sys_get_temp_dir() . '/admin-systeme-php-' . bin2hex(random_bytes(4)) . '.log';
$_ENV['APP_ENV'] = 'local';
$_ENV['APP_KEY'] = str_repeat('c3', 32); // clé de test, jamais une vraie clé
$_ENV['APP_URL'] = 'https://site.exemple';
$_ENV['DB_DSN'] = 'sqlite:' . $base;
$_ENV['IMAGES_DIR'] = $base . '-images'; // images du test (marque de panne de TMDB comprise), jamais data/images
$_ENV['TMDB_API_READ'] = '';
$_ENV['TMDB_API_KEY'] = '';
foreach (['SMTP_HOST', 'SMTP_PORT', 'SMTP_SECURE', 'SMTP_USER', 'SMTP_PASS', 'SMTP_PASSWORD', 'SMTP_FROM', 'MAIL_FROM', 'MAIL_CATCHER', 'BACKUP_KEY', 'VAPID_PUBLIC_KEY', 'VAPID_PRIVATE_KEY'] as $v) {
    $_ENV[$v] = '';
}
require dirname(__DIR__) . '/app/bootstrap.php';
require __DIR__ . '/admin-zone.php';

use App\Admin\Etat;
use App\Admin\Taches;
use App\Communaute\Moderation;
use App\Core\Csrf;
use App\Core\Db;
use App\Core\FormGuard;
use App\Core\HttpException;
use App\Core\Migrator;
use App\Membre\MembreAuth;
use App\Notifications\Vapid;

Migrator::run();
$router = require dirname(__DIR__) . '/app/routes.php';
Taches::$fichier = sys_get_temp_dir() . '/admin-systeme-cron-' . bin2hex(random_bytes(4)) . '.json';
// Journal PHP du test : fichier temporaire (jamais data/php-errors.log du dépôt).
ini_set('error_log', $journalPhp);

$echecs = 0;
$ok = static function (bool $vrai, string $cas) use (&$echecs): void {
    fwrite(STDOUT, ($vrai ? 'ok     ' : 'ÉCHEC  ') . $cas . PHP_EOL);
    $echecs += $vrai ? 0 : 1;
};
$router->notFound = static function (): void {
    throw new HttpException(404);
};
Csrf::$onReject = static function (int $statut, string $message): void {
    throw new HttpException($statut, $message);
};
$_SERVER['HTTP_HOST'] = 'site.exemple';
$_SERVER['HTTP_ORIGIN'] = 'https://site.exemple';
$_SERVER['REMOTE_ADDR'] = '203.0.113.7';
$get = static function (string $uri) use ($router): array {
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_SERVER['REQUEST_URI'] = $uri;
    $_GET = [];
    ob_start();
    try {
        $router->dispatch('GET', $uri);
        return [(string) ob_get_clean(), null];
    } catch (HttpException $e) {
        ob_end_clean();
        return ['', $e];
    }
};

// ---------------------------------------------------------------- données de TMDB
$vieux = static fn (int $jours): string => date('Y-m-d H:i:s', time() - $jours * 86400);
$oeuvre = static function (int $tmdb, string $recupere): void {
    Db::run('INSERT INTO oeuvres (media, tmdb_id, type, titre, recupere_le) VALUES (?, ?, ?, ?, ?)', ['film', $tmdb, 'film', 'Titre ' . $tmdb, $recupere]);
};
$oeuvre(1, $vieux(2));
$oeuvre(2, $vieux(160));
$oeuvre(3, $vieux(200));
Db::run('INSERT INTO tendances_lectures (media, essaye_le, reussi_le) VALUES (?, ?, ?), (?, ?, ?)', ['film', $vieux(0), $vieux(3), 'serie', $vieux(1), $vieux(1)]);
$t = Etat::tmdb();
$ok($t['lisible'] && $t['fiches'] === 3 && $t['ancienne'] === 200 && $t['aRafraichir'] === 2 && $t['auDela'] === 1, 'TMDB : fiches, plus ancienne, à rafraîchir (150 jours), au-delà de 180 jours');
$films = array_values(array_filter($t['tendances'], static fn (array $x): bool => $x['media'] === 'film'))[0] ?? null;
$series = array_values(array_filter($t['tendances'], static fn (array $x): bool => $x['media'] === 'serie'))[0] ?? null;
$ok($films !== null && $films['age'] === 3 && $films['echec'] !== null && $series !== null && $series['echec'] === null, 'tendances : âge de la dernière lecture réussie, dernier échec');
$ok($t['correspondances'] === null || $t['correspondances']['age'] === null, 'correspondances anime : jamais téléchargées');

// ---------------------------------------------------------------- imports et notifications
$membre = Db::insert('INSERT INTO membres (email, pseudo, age_confirme_le, password_hash, confirme_le, cree_le) VALUES (?, ?, ?, ?, ?, ?)',
    ['patron.secret@exemple.org', 'patron', now(), password_hash('quatre chats sur le toit', PASSWORD_ARGON2ID), now(), now()]);
$import = static function (string $etat, ?string $verrou, ?string $fini) use ($membre): void {
    Db::run('INSERT INTO imports (membre_id, source, fichiers, etat, nb_lignes, nb_titres, verrou_le, cree_le, maj_le, fini_le) VALUES (?, ?, ?, ?, 0, 0, ?, ?, ?, ?)',
        [$membre, 'tvtime', 'export.csv', $etat, $verrou, now(), now(), $fini]);
};
$import('en_cours', null, null);
$import('en_cours', date('Y-m-d H:i:s', time() - 3600), null);
$import('arrete', null, $vieux(2));
$import('arrete', null, $vieux(20));
$i = Etat::imports();
$ok($i['lisible'] && $i['enCours'] === 2 && $i['bloques'] === 1 && $i['arretes'] === 1, 'imports : en cours, bloqués (verrou trop vieux), arrêtés cette semaine');
$n = Etat::notifications();
$ok($n['lisible'] && $n['cles'] === false && $n['appareils'] === 0, 'notifications : clés absentes, aucun appareil');
$cles = Vapid::generer();
$_ENV['VAPID_PUBLIC_KEY'] = $cles['public'];
$_ENV['VAPID_PRIVATE_KEY'] = $cles['prive'];
Vapid::oublier();
$ok(Etat::notifications()['cles'] === true, 'notifications : clés présentes');

// ---------------------------------------------------------------- serveur
$a = Etat::application();
$ok($a['php'] === PHP_VERSION && $a['migrations'] === count(glob(dirname(__DIR__) . '/migrations/*.sql') ?: []) && $a['attente'] === [] && is_int($a['base']) && $a['base'] > 0,
    'serveur : version de PHP, migrations toutes appliquées, taille de la base');

// ---------------------------------------------------------------- journal PHP
file_put_contents($journalPhp, "[12-Dec-2026 10:00:00 Europe/Paris] PHP Warning: ancienne ligne\n"
    . "  suite d'une trace sans date\n"
    . "[12-Dec-2026 11:00:00 Europe/Paris] PHP Warning: clé absente in " . realpath(ROOT) . DIRECTORY_SEPARATOR . 'templates' . DIRECTORY_SEPARATOR . "page.php on line 3
"
    . "[12-Dec-2026 11:30:00 Europe/Paris] E-mail : refus pour lea.martin@gmail.com depuis 198.51.100.23, lien https://site.exemple/compte/confirmer?jeton=" . str_repeat('ab', 32) . "\n");
$j = Etat::journalPhp();
$ok(is_array($j) && count($j) === 3 && $j[1]['message'] === 'PHP Warning: clé absente in templates' . DIRECTORY_SEPARATOR . 'page.php on line 3', 'journal PHP : chemins relatifs au dossier du site');
$ok(is_array($j) && count($j) === 3 && str_starts_with($j[0]['date'], '2026-12-12 11:30') && $j[2]['message'] === 'PHP Warning: ancienne ligne', 'journal PHP : entrées datées, les plus récentes d\'abord, lignes de suite ignorées');
$ok(!str_contains($j[0]['message'], 'lea.martin') && !str_contains($j[0]['message'], '198.51.100.23') && !str_contains($j[0]['message'], str_repeat('ab', 32)) && str_contains($j[0]['message'], '198.51.x.x'),
    'journal PHP : adresse, IP et jeton masqués');
ini_set('error_log', $journalPhp . '.absent');
$ok(Etat::journalPhp() === null, 'journal PHP absent : dit, sans erreur');
ini_set('error_log', $journalPhp);

// ---------------------------------------------------------------- page
[, $e] = $get('/admin/systeme/');
$ok($e !== null && $e->status === 404, 'visiteur : 404');
$ok(Moderation::poserAdmin('patron', true), 'rôle administrateur posé');
FormGuard::clear('membre-connexion');
$ok(MembreAuth::connexion('patron.secret@exemple.org', 'quatre chats sur le toit') === 'ok' && ouvrir_zone_admin($membre, 'quatre chats sur le toit'), 'administrateur entré');
[$html, $e] = $get('/admin/systeme/');
$ok($e === null && str_contains($html, 'id="t-tmdb"') && str_contains($html, 'id="t-imports"') && str_contains($html, 'id="t-notifications"') && str_contains($html, 'id="t-serveur"') && str_contains($html, 'id="t-journal-php"'),
    'page Système : TMDB, imports, notifications, serveur, journal PHP');
$ok(str_contains($html, 'au-delà de 180 jours : la purge ne passe pas') && str_contains($html, 'action="/admin/systeme/tmdb/"') && str_contains($html, '<table class="adm-tableau adm-tableau--empile kza-tableau">') && str_contains($html, 'Présentes'),
    'page Système : fiches au-delà des 180 jours avec « Rafraîchir maintenant », journal PHP en tableau, clés présentes');
$ok(!str_contains($html, (string) $_ENV['VAPID_PUBLIC_KEY']) && !str_contains($html, (string) $_ENV['VAPID_PRIVATE_KEY']) && !str_contains($html, 'lea.martin') && !str_contains($html, '198.51.100.23'),
    'page Système : ni valeur de clé, ni adresse, ni IP en clair');

// Connexion derrière Cloudflare : diagnostic en lecture seule, IP masquée.
$_SERVER['REMOTE_ADDR'] = '173.245.48.5';
$_SERVER['HTTP_CF_CONNECTING_IP'] = '198.51.100.7';
App\Core\Request::declarer('');
[$html] = $get('/admin/systeme/');
$ok(str_contains($html, 'id="t-connexion"') && str_contains($html, 'Cloudflare non déclaré') && str_contains($html, 'Déclarer Cloudflare') && str_contains($html, '173.245.x.x') && !str_contains($html, '173.245.48.5'),
    'page Système : connexion de Cloudflare non déclarée, « Déclarer Cloudflare » et adresse de Cloudflare masquée');
App\Core\Request::declarer('cloudflare');
[$html] = $get('/admin/systeme/');
$ok(str_contains($html, '198.51.x.x') && str_contains($html, '(en-tête de Cloudflare)') && !str_contains($html, '198.51.100.7') && !str_contains($html, 'Cloudflare non déclaré') && !str_contains($html, 'Déclarer Cloudflare'),
    'page Système : Cloudflare déclaré, IP du visiteur retenue, masquée');
$_SERVER['REMOTE_ADDR'] = '203.0.113.9';
[$html] = $get('/admin/systeme/');
$ok(str_contains($html, '203.0.x.x (adresse de la connexion)') && !str_contains($html, '198.51.100.7'),
    'page Système : connexion directe avec un en-tête de Cloudflare, en-tête ignoré');
App\Core\Request::declarer(null);
unset($_SERVER['REMOTE_ADDR'], $_SERVER['HTTP_CF_CONNECTING_IP']);

MembreAuth::deconnexion();
Db::run('DELETE FROM outbox');
@unlink($base);
@unlink($base . '-wal');
@unlink($base . '-shm');
@unlink($journalPhp);
@unlink(Taches::$fichier);
fwrite(STDOUT, PHP_EOL . ($echecs === 0 ? 'Système de l\'administration : tous les cas passent.' : "$echecs cas en échec.") . PHP_EOL);
exit($echecs === 0 ? 0 : 1);
