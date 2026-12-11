<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

/**
 * Aucun jeton dans les journaux (rule lecons-securite, « Journaux, clés et secrets »).
 * 1. Kinzo : chaque lien à jeton (confirmation, nouveau mot de passe, nouvelle adresse, désinscription du récap du
 *    calendrier, lien secret du Wrapped et son ancienne forme), en GET et en POST, valide, mal tapé ou inconnu, avec un
 *    Referer qui porte un jeton, est servi dans un processus à part ; ni son journal d'erreurs ni la base ne gardent un
 *    jeton en clair. Aucun appel de journal du code ne reçoit l'adresse demandée, la requête ou le Referer.
 * 2. nginx : les map et le format de journal de docs/livrables/sources/nginx-kinzo.conf sont rejoués (mêmes expressions,
 *    même ordre de choix que nginx) sur des adresses à jeton, mal tapées comprises, et sur des adresses ordinaires
 *    qui doivent rester lisibles. La syntaxe elle-même se contrôle sur le CT (nginx -t).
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

// ---------------------------------------------------------------- 2. nginx

/**
 * Lecture d'un fichier de configuration nginx : directives, blocs, chaînes entre guillemets, commentaires.
 * Échappements comme nginx : \" \' \\ et \t \r \n traduits, toute autre barre oblique inverse gardée.
 * @return list<array{nom: string, args: list<string>, bloc: ?array}>
 */
$lire = static function (string $texte): array {
    $finir = static fn (string $brut): string => (string) preg_replace_callback('/\\\\(.)/s', static fn (array $m): string => match ($m[1]) {
        '"', '\'', '\\' => $m[1],
        't' => "\t",
        'r' => "\r",
        'n' => "\n",
        default => '\\' . $m[1],
    }, $brut);
    // Jetons : mots, chaînes, et les signes ; { }.
    $jetons = [];
    $n = strlen($texte);
    for ($i = 0; $i < $n;) {
        $c = $texte[$i];
        if (ctype_space($c)) {
            $i++;
        } elseif ($c === '#') {
            $i = ($p = strpos($texte, "\n", $i)) === false ? $n : $p;
        } elseif (in_array($c, [';', '{', '}'], true)) {
            $jetons[] = ['signe' => $c];
            $i++;
        } elseif ($c === '"' || $c === '\'') {
            $j = $i + 1;
            while ($j < $n && $texte[$j] !== $c) {
                $j += $texte[$j] === '\\' ? 2 : 1;
            }
            if ($j >= $n) {
                throw new RuntimeException('guillemet non refermé');
            }
            $jetons[] = ['v' => $finir(substr($texte, $i + 1, $j - $i - 1))];
            $i = $j + 1;
        } else {
            $j = $i;
            while ($j < $n && !ctype_space($texte[$j]) && !in_array($texte[$j], [';', '{', '}'], true)) {
                $j += $texte[$j] === '\\' ? 2 : 1;
            }
            $jetons[] = ['v' => $finir(substr($texte, $i, $j - $i))];
            $i = $j;
        }
    }
    $pos = 0;
    $bloc = static function (bool $interieur) use (&$bloc, &$pos, $jetons): array {
        $liste = [];
        $mots = [];
        while ($pos < count($jetons)) {
            $j = $jetons[$pos++];
            if (isset($j['v'])) {
                $mots[] = $j['v'];
            } elseif ($j['signe'] === ';') {
                if ($mots === []) {
                    throw new RuntimeException('point-virgule isolé');
                }
                $liste[] = ['nom' => array_shift($mots), 'args' => $mots, 'bloc' => null];
                $mots = [];
            } elseif ($j['signe'] === '{') {
                if ($mots === []) {
                    throw new RuntimeException('bloc sans directive');
                }
                $liste[] = ['nom' => array_shift($mots), 'args' => $mots, 'bloc' => $bloc(true)];
                $mots = [];
            } else {
                if (!$interieur || $mots !== []) {
                    throw new RuntimeException('accolade fermante en trop ou directive sans point-virgule');
                }
                return $liste;
            }
        }
        if ($interieur || $mots !== []) {
            throw new RuntimeException('accolade ou point-virgule manquant');
        }
        return $liste;
    };
    return $bloc(false);
};

$fichier = $racine . '/docs/livrables/sources/nginx-kinzo.conf';
$conf = (string) file_get_contents($fichier);
try {
    $directives = $lire($conf);
    $ok(true, 'nginx-kinzo.conf : accolades et points-virgules équilibrés');
} catch (RuntimeException $e) {
    $directives = [];
    $ok(false, 'nginx-kinzo.conf : ' . $e->getMessage());
}
$ok(preg_match('/[\x{2013}\x{2014}]/u', $conf) !== 1, 'nginx-kinzo.conf : aucun tiret cadratin ni demi-cadratin');

$maps = [];
$format = null;
foreach ($directives as $d) {
    if ($d['nom'] === 'map' && $d['bloc'] !== null) {
        $entrees = [];
        foreach ($d['bloc'] as $e) {
            $entrees[] = ['cle' => $e['nom'], 'valeur' => $e['args'][0] ?? ''];
        }
        $maps[ltrim($d['args'][1], '$')] = ['source' => ltrim($d['args'][0], '$'), 'entrees' => $entrees];
    } elseif ($d['nom'] === 'log_format' && ($d['args'][0] ?? '') === 'masq_journal') {
        $format = implode('', array_slice($d['args'], 1));
    }
}
$ok($format !== null, 'log_format masq_journal présent');
$format ??= '';
preg_match_all('/\$\{?([A-Za-z0-9_]+)/', $format, $m);
$interdites = array_values(array_filter($m[1], static fn (string $v): bool => preg_match('/^(request|request_uri|uri|document_uri|args|query_string|arg_.*|http_referer|http_cookie|http_authorization|remote_addr|binary_remote_addr|realip_remote_addr|request_body)$/', $v) === 1));
$ok($interdites === [], 'format du journal : aucune variable en clair (adresse, requête, Referer, IP)' . ($interdites !== [] ? ' : ' . implode(', ', $interdites) : ''));
$inconnues = array_values(array_filter($m[1], static fn (string $v): bool => !isset($maps[$v]) && !in_array($v, ['time_local', 'request_method', 'server_protocol', 'status', 'body_bytes_sent', 'http_user_agent', 'request_time'], true)));
$ok($inconnues === [], 'format du journal : chaque variable masquée a sa map' . ($inconnues !== [] ? ' : ' . implode(', ', $inconnues) : ''));

/**
 * Valeur d'une variable pour une requête, comme nginx : chaîne exacte d'abord, puis la première expression qui
 * correspond (ordre du fichier, « ~* » sans casse), sinon default ; les captures nommées entrent dans la valeur.
 * @param array<string, string> $requete variables de nginx connues (request_uri, http_referer, remote_addr...)
 */
$valeur = static function (string $nom, array $requete) use (&$valeur, $maps): string {
    if (!isset($maps[$nom])) {
        return $requete[$nom] ?? '';
    }
    $map = $maps[$nom];
    $source = $valeur($map['source'], $requete);
    $remplir = static function (string $modele, array $captures) use (&$valeur, $requete): string {
        return (string) preg_replace_callback('/\$\{?([A-Za-z0-9_]+)\}?/', static function (array $v) use ($captures, &$valeur, $requete): string {
            return array_key_exists($v[1], $captures) ? (string) $captures[$v[1]] : $valeur($v[1], $requete);
        }, $modele);
    };
    $defaut = null;
    foreach ($map['entrees'] as $e) {
        if ($e['cle'] === 'default') {
            $defaut = $e['valeur'];
        } elseif (!str_starts_with($e['cle'], '~') && strcasecmp($e['cle'], $source) === 0) {
            return $remplir($e['valeur'], []);
        }
    }
    foreach ($map['entrees'] as $e) {
        if (str_starts_with($e['cle'], '~')) {
            $sans = str_starts_with($e['cle'], '~*');
            $motif = "\x01" . substr($e['cle'], $sans ? 2 : 1) . "\x01" . ($sans ? 'i' : '');
            if (preg_match($motif, $source, $c) === 1) {
                return $remplir($e['valeur'], array_filter($c, 'is_string', ARRAY_FILTER_USE_KEY));
            }
        }
    }
    return $defaut !== null ? $remplir($defaut, []) : '';
};
$ligne = static function (string $adresse, string $referer = '', string $ip = '203.0.113.45') use ($format, $valeur): string {
    $requete = ['request_uri' => $adresse, 'http_referer' => $referer, 'remote_addr' => $ip, 'time_local' => '11/Dec/2026:20:00:00 +0100',
        'request_method' => 'GET', 'server_protocol' => 'HTTP/1.1', 'status' => '200', 'body_bytes_sent' => '1234', 'http_user_agent' => 'Essai', 'request_time' => '0.010'];
    return (string) preg_replace_callback('/\$\{?([A-Za-z0-9_]+)\}?/', static fn (array $v): string => $valeur($v[1], $requete), $format);
};

// Jetons de la forme de Kinzo (64 hexadécimaux, 24 caractères base64url) ; celui du Wrapped porte une majuscule.
$hex = bin2hex(random_bytes(32));
do {
    $b64 = rtrim(strtr(base64_encode(random_bytes(18)), '+/', '-_'), '=');
} while (preg_match('/[A-Z]/', $b64) !== 1);
$site = 'https://kinzo.kouzia.com';
$masques = [
    ['/wrapped/' . $b64 . '/', $site . '/wrapped/' . $b64 . '/', [$b64]],
    ['/wrapped/' . $b64, '', [$b64]],
    ['/wrapped/' . substr($b64, 0, 9) . '/', '', [substr($b64, 0, 9)]],
    ['/recap/' . $b64 . '/', '', [$b64]],
    ['/wrapprd/' . $b64 . '/', '', [$b64]],
    ["$b/confirmer?jeton=$hex", '', [$hex]],
    ["$b/nouveau-mot-de-passe?jeton=$hex&retour=%2F", $site . "$b/nouveau-mot-de-passe?jeton=$hex", [$hex]],
    ["$b/adresse/confirmer?jeton=$hex", '', [$hex]],
    ["/calendrier/desinscription/?jeton=$hex", '', [$hex]],
    ["$b/confirmer/?JETON=" . substr($hex, 0, 20), '', [substr($hex, 0, 20)]],
    ['/' . $hex . '/', '', [$hex]],
    ['/x/' . $hex . '/' . $b64 . '/', '', [$hex, $b64]],
    ['/recherche/?q=' . $hex, '', [$hex]],
    ['/recherche/?q=' . $b64 . '&type=film', '', [$b64]],
    ['/assets/css/site.css?v=1733900000', $site . '/wrapped/' . $b64 . '/', [$b64]],
    ['/assets/js/site.js?v=1733900000', $site . "/calendrier/desinscription/?jeton=$hex", [$hex]],
    ['/notifications/dernieres/', 'https://autre.exemple/reinitialiser?token=' . substr($hex, 0, 12), [substr($hex, 0, 12)]],
];
foreach ($masques as [$adresse, $ref, $secrets]) {
    $l = $ligne($adresse, $ref);
    $fuites = array_filter($secrets, static fn (string $s): bool => str_contains($l, $s));
    $ok($fuites === [] && str_contains($l, '[masque]'), 'journal nginx : ' . (strlen($adresse) > 40 ? substr($adresse, 0, 40) . '...' : $adresse) . ($ref !== '' ? ' (Referer à jeton)' : '') . ' masqué');
}
foreach ([
    '/film/550/', '/serie/1399/saison/2/', '/incontournables/films-d-horreur/', '/stats/wrapped/2026/', '/@alex/listes/soirees-frissons/',
    '/@un_pseudo_de_vingt_c/', '/recherche/?q=alien&type=film', '/assets/js/site.js?v=1733900000', '/images/oeuvre/12/affiche-342.webp',
] as $adresse) {
    $l = $ligne($adresse, $site . '/liste/');
    $ok(str_contains($l, '"GET ' . $adresse . ' HTTP/1.1"') && str_contains($l, '"' . $site . '/liste/"'), "journal nginx : $adresse lisible, Referer ordinaire gardé");
}
$l = $ligne('/', $hex);
$ok(!str_contains($l, $hex) && str_contains($l, ' "" '), 'journal nginx : Referer qui n\'est pas une adresse (jeton seul) laissé vide');
$ok(str_starts_with($ligne('/', '', '203.0.113.45'), '203.0.113.0 - '), 'journal nginx : IPv4 sans son dernier octet');
$ok(str_starts_with($ligne('/', '', '2001:db8:85a3:8d3:1319:8a2e:370:7348'), '2001:db8:85a3:: - '), 'journal nginx : IPv6 réduite à son /48');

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
