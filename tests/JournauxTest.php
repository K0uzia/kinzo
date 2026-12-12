<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

/**
 * Aucun jeton dans les journaux (rule lecons-securite, « Journaux, clés et secrets »).
 * 1. Kinzo : chaque lien à jeton (confirmation, nouveau mot de passe, nouvelle adresse, désinscription du récap du
 *    calendrier, lien secret du Wrapped et son ancienne forme), en GET et en POST, valide, mal tapé ou inconnu, avec un
 *    Referer qui porte un jeton, est servi dans un processus à part ; ni son journal d'erreurs ni la base ne gardent un
 *    jeton en clair. Aucun appel de journal du code ne reçoit l'adresse demandée, la requête ou le Referer.
 * Le journal d'accès de l'hébergeur (Hostinger : adresse demandée et IP complètes, 7 jours) ne se règle pas : ce que
 * Kinzo ne peut pas y garantir est écrit dans la procédure de mise en ligne (§ 8).
 * Base SQLite temporaire. php tests/JournauxTest.php (code 1 si un cas échoue).
 */

ob_start();
$racine = dirname(__DIR__);
$tmp = sys_get_temp_dir() . '/journaux-test-' . bin2hex(random_bytes(4));
mkdir($tmp . '/images', 0775, true);
$base = $tmp . '/kinzo.sqlite';
$journal = $tmp . '/php-errors.log';
$env = [
    'APP_ENV' => 'production',
    'APP_KEY' => str_repeat('ef', 32), // clé de test, jamais une vraie clé
    'APP_URL' => 'https://site.exemple',
    'DB_DSN' => 'sqlite:' . $base,
    'TMDB_API_READ' => '',
    'TMDB_API_KEY' => '',
    'IMAGES_DIR' => $tmp . '/images',
    'MAIL_CATCHER' => '',
];
$_ENV = $env + $_ENV;
require $racine . '/app/bootstrap.php';
ini_set('error_log', $journal);

use App\Core\Db;
use App\Core\Migrator;
use App\Membre\Jetons;
use App\Recap\Liens;

Migrator::run();

$echecs = 0;
$ok = static function (bool $vrai, string $cas) use (&$echecs): void {
    fwrite(STDOUT, ($vrai ? 'ok     ' : 'ÉCHEC  ') . $cas . PHP_EOL);
    $echecs += $vrai ? 0 : 1;
};

// ---------------------------------------------------------------- 1. Kinzo

Db::insert('INSERT INTO membres (email, pseudo, age_confirme_le, password_hash, confirme_le, cree_le, visibilite) VALUES (?, ?, ?, ?, ?, ?, ?)',
    ['alex@exemple.org', 'alex', now(), password_hash('quatre chats sur le toit', PASSWORD_ARGON2ID), now(), now(), 'amis']);
$id = 1;
$jetons = [
    'confirmation' => Jetons::emettre($id, 'confirmation', 60),
    'reinitialisation' => Jetons::emettre($id, 'reinitialisation', 60),
    'adresse' => Jetons::emettre($id, 'adresse', 60, 'nouvelle@exemple.org'),
    'wrapped' => Liens::creer($id, (int) date('Y')),
    'calendrier' => App\Calendrier\Recap::jeton($id),
];
// Formes inconnues mais plausibles (lien recopié de travers) : à ne jamais journaliser non plus.
$jetons['inconnu-hex'] = bin2hex(random_bytes(32));
$jetons['inconnu-wrapped'] = rtrim(strtr(base64_encode(random_bytes(18)), '+/', '-_'), '=');
$referer = 'https://site.exemple/wrapped/' . $jetons['wrapped'] . '/';

$b = rtrim((string) config('membres.base', '/compte'), '/');
$requetes = [
    ['GET', '/wrapped/' . $jetons['wrapped'] . '/', [], []],
    ['GET', '/wrapped/' . $jetons['wrapped'], [], []],
    ['GET', '/wrapped/' . $jetons['inconnu-wrapped'] . '/', [], []],
    ['GET', '/recap/' . $jetons['wrapped'] . '/', [], []],
    ['GET', '/wrapprd/' . $jetons['wrapped'] . '/', [], []],
    ['GET', "$b/confirmer", ['jeton' => $jetons['confirmation']], []],
    ['POST', "$b/confirmer", [], ['jeton' => $jetons['confirmation']]],
    ['GET', "$b/confirmer/", ['jeton' => $jetons['confirmation']], []],
    ['GET', "$b/nouveau-mot-de-passe", ['jeton' => $jetons['reinitialisation']], []],
    ['POST', "$b/nouveau-mot-de-passe", [], ['jeton' => $jetons['reinitialisation'], 'password' => 'un mot de passe assez long']],
    ['GET', "$b/adresse/confirmer", ['jeton' => $jetons['adresse']], []],
    ['POST', "$b/adresse/confirmer", [], ['jeton' => $jetons['adresse']]],
    ['GET', "$b/adresse/confirmer", ['jeton' => $jetons['inconnu-hex']], []],
    ['GET', '/calendrier/desinscription/', ['jeton' => $jetons['calendrier']], []],
    ['POST', '/calendrier/desinscription/', [], ['jeton' => $jetons['calendrier']]],
    ['GET', '/calendrier/desinscription/', ['jeton' => $jetons['inconnu-hex']], []],
    ['GET', '/' . $jetons['inconnu-hex'] . '/', ['jeton' => $jetons['inconnu-hex']], []],
];

// Chaque requête dans son propre processus (une redirection ou une page d'erreur termine le script), comme
// public/index.php : routes, en-têtes, routeur. Journal d'erreurs de PHP redirigé vers le fichier de ce test.
$enveloppe = $tmp . '/requete.php';
file_put_contents($enveloppe, <<<'PHP'
<?php
declare(strict_types=1);
ob_start();
$r = json_decode((string) base64_decode($argv[1]), true, 16, JSON_THROW_ON_ERROR);
$_ENV = $r['env'] + $_ENV;
$_SERVER = $r['server'] + $_SERVER;
$_GET = $r['get'];
$_POST = $r['post'];
$_COOKIE = [];
require $r['racine'] . '/app/bootstrap.php';
ini_set('error_log', $r['journal']);
if ($r['temoin']) {
    error_log('temoin du journal');
}
$router = require ROOT . '/app/routes.php';
$router->error = static fn (int $status) => abort($status);
$path = current_path();
App\Core\Headers::send($path);
try {
    $router->dispatch($_SERVER['REQUEST_METHOD'], $path);
} catch (App\Core\HttpException $e) {
    $e->location !== null ? $e->send() : abort($e->status, $e->getMessage() !== '' ? $e->getMessage() : null);
}
PHP);

$codes = [];
foreach ($requetes as $i => [$methode, $chemin, $get, $post]) {
    $requete = $chemin . ($get !== [] ? '?' . http_build_query($get) : '');
    $donnees = [
        'racine' => $racine,
        'journal' => $journal,
        'temoin' => $i === 0,
        'env' => $env,
        'get' => $get,
        'post' => $post,
        'server' => [
            'REQUEST_METHOD' => $methode,
            'REQUEST_URI' => $requete,
            'QUERY_STRING' => (string) parse_url($requete, PHP_URL_QUERY),
            'HTTP_HOST' => 'site.exemple',
            'HTTPS' => 'on',
            'REMOTE_ADDR' => '203.0.113.9',
            'HTTP_USER_AGENT' => 'Essai',
            'HTTP_REFERER' => $referer,
            'HTTP_ORIGIN' => 'https://site.exemple',
        ],
    ];
    $sortie = [];
    exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($enveloppe) . ' ' . escapeshellarg(base64_encode(json_encode($donnees, JSON_THROW_ON_ERROR))) . ' 2>&1', $sortie, $code);
    $codes["$methode $requete"] = $code;
}
$fatales = array_keys(array_filter($codes, static fn (int $c): bool => $c !== 0));
$ok($fatales === [], count($codes) . ' requêtes à jeton servies sans erreur fatale' . ($fatales !== [] ? ' (' . implode(', ', $fatales) . ')' : ''));

$lu = is_file($journal) ? (string) file_get_contents($journal) : '';
$ok(str_contains($lu, 'temoin du journal'), 'le journal d\'erreurs des requêtes est bien celui que le test relit');
foreach ($jetons as $nom => $jeton) {
    $ok(!str_contains($lu, $jeton), "journal d'erreurs : jeton « $nom » absent");
}
$ok(!str_contains($lu, '?jeton=') && !str_contains($lu, '/wrapped/') && !str_contains($lu, '/recap/'), 'journal d\'erreurs : aucune adresse à jeton');

// Base : un jeton n'y est jamais gardé en clair (empreinte SHA-256 seulement), ni dans une trace de débit ou d'action.
$enClair = [];
foreach (Db::run("SELECT name FROM sqlite_master WHERE type = 'table'")->fetchAll(PDO::FETCH_COLUMN) as $table) {
    foreach (Db::run('SELECT * FROM "' . str_replace('"', '""', (string) $table) . '"')->fetchAll(PDO::FETCH_ASSOC) as $ligne) {
        foreach ($ligne as $valeur) {
            foreach ($jetons as $nom => $jeton) {
                if (is_string($valeur) && str_contains($valeur, $jeton)) {
                    $enClair[] = "$table ($nom)";
                }
            }
        }
    }
}
$ok($enClair === [], 'base : aucun jeton en clair' . ($enClair !== [] ? ' (' . implode(', ', array_unique($enClair)) . ')' : ''));

// Code : aucun appel de journal (error_log, écriture d'un .log) ne reçoit l'adresse demandée, la requête, le Referer ou un jeton.
$suspects = [];
foreach (['app', 'scripts', 'config', 'public'] as $dossier) {
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($racine . '/' . $dossier, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $f) {
        if (!$f->isFile() || $f->getExtension() !== 'php') {
            continue;
        }
        foreach (file($f->getPathname()) ?: [] as $n => $ligne) {
            if (preg_match('/error_log\(|\.log[\'"]/', $ligne) === 1
                && preg_match('/REQUEST_URI|QUERY_STRING|HTTP_REFERER|\$_GET|\$_REQUEST|current_path\(|\$jeton|\$token|\$cle\b/', $ligne) === 1) {
                $suspects[] = $dossier . substr($f->getPathname(), strlen($racine . '/' . $dossier)) . ':' . ($n + 1);
            }
        }
    }
}
$ok($suspects === [], 'code : aucun journal ne reçoit d\'adresse ni de jeton' . ($suspects !== [] ? ' (' . implode(', ', $suspects) . ')' : ''));

// Nettoyage (la base reste ouverte par ce processus : effacée par le système avec le dossier temporaire sinon).
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($tmp, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $f) {
    if ($f->isDir()) {
        rmdir($f->getPathname());
    } elseif (!str_starts_with($f->getFilename(), 'kinzo.sqlite')) {
        unlink($f->getPathname());
    }
}

ob_end_flush();
fwrite(STDOUT, $echecs === 0 ? 'Journaux : tous les cas passent.' . PHP_EOL : "Journaux : $echecs cas en échec." . PHP_EOL);
exit($echecs > 0 ? 1 : 0);
