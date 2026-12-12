<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

/**
 * public/.htaccess (Hostinger, LiteSpeed ou Apache), relu sans serveur : les expressions du fichier sont rejouées en PHP.
 * 1. POST : la liste des préfixes permis est exactement celle des premiers segments des routes POST de l'application
 *    (un formulaire ajouté sans mettre le fichier à jour serait refusé en 403 en ligne), et rien d'autre ne passe.
 * 2. Fichiers refusés : données, sauvegardes, secrets et sources refusés ; aucune adresse servie par l'application
 *    (/manifest.json, /sw.js, /sitemap.xml, /llms.txt, affiches...) ni aucun fichier de public/assets n'est touché.
 * 3. Cache : un an immutable avec ?v=, 7 jours pour CSS et JS, 30 jours pour images, polices et sons sans ?v=.
 * Le comportement réel de LiteSpeed se vérifie en ligne (procédure de mise en ligne, § 9).
 * php tests/HtaccessTest.php (code de sortie 1 si un cas échoue).
 */
$_ENV['APP_ENV'] = 'production';
$_ENV['APP_KEY'] = str_repeat('b2', 32); // clé de test, jamais une vraie clé
require dirname(__DIR__) . '/app/bootstrap.php';

$echecs = 0;
$ok = static function (bool $vrai, string $cas) use (&$echecs): void {
    fwrite(STDOUT, ($vrai ? 'ok     ' : 'ÉCHEC  ') . $cas . PHP_EOL);
    $echecs += $vrai ? 0 : 1;
};

$fichier = ROOT . '/public/.htaccess';
$texte = (string) file_get_contents($fichier);
$ok(preg_match('/[\x{2013}\x{2014}]/u', $texte) !== 1, '.htaccess : aucun tiret cadratin ni demi-cadratin');

/** Expression d'Apache (PCRE) entre guillemets ou nue, rendue utilisable par preg_match. */
$motif = static fn (string $expr, bool $sansCasse = false): string => '#' . str_replace('#', '\#', $expr) . '#' . ($sansCasse ? 'i' : '');

// 1. POST
$ok(preg_match('/RewriteCond %\{THE_REQUEST\} !(\S+) \[NC\]/', $texte, $m) === 1, 'POST : condition THE_REQUEST présente');
$permis = $motif($m[1] ?? '^$', true);
preg_match('/\(([a-z|@-]+)\)/', $m[1] ?? '', $l);
$prefixes = explode('|', $l[1] ?? '');
sort($prefixes);
/** @var App\Core\Router $router */
$router = require ROOT . '/app/routes.php';
$routes = $router->chemins('POST');
$segments = array_values(array_unique(array_map(static fn (string $c): string => explode('/', ltrim($c, '/'))[0], $routes)));
sort($segments);
$ok($prefixes === $segments, 'POST : préfixes permis = premiers segments des routes POST (' . implode(', ', $segments) . ')'
    . ($prefixes !== $segments ? ' ; écart : ' . implode(', ', array_merge(array_diff($segments, $prefixes), array_diff($prefixes, $segments))) : ''));
$refuses = array_filter($routes, static function (string $c) use ($permis): bool {
    $chemin = preg_replace('/\{[a-z_]+\}/', '12', $c);
    return preg_match($permis, 'POST ' . $chemin . '?x=1 HTTP/1.1') !== 1;
});
$ok($refuses === [], 'POST : les ' . count($routes) . ' routes POST passent' . ($refuses !== [] ? ' ; refusées : ' . implode(', ', $refuses) : ''));
foreach (['POST / HTTP/1.1', 'POST /index.php HTTP/1.1', 'POST /film/550/ HTTP/1.1', 'POST /comptes/x HTTP/1.1', 'POST https://autre/compte/ HTTP/1.1', 'PUT /compte/ HTTP/1.1'] as $req) {
    $ok(preg_match($permis, $req) !== 1, 'POST : refusé, ' . $req);
}

// 2. Fichiers refusés
$ok(preg_match('/<FilesMatch "([^"]+)">\s*Require all denied/', $texte, $f) === 1, 'fichiers refusés : FilesMatch présent');
$refus = $motif($f[1] ?? '^$');
foreach (['.env', 'kinzo.sqlite', 'kinzo.sqlite-wal', 'kinzo.sqlite-shm', 'base.db', 'dump.sql', 'kinzo-20261212-030000-quotidienne.sqlite.gz.enc', 'README.md', 'php-errors.log', 'app.key', '.user.ini', 'deploy.sh', 'site.css.map', 'animeapi.tsv', 'paquet.zip', 'sauvegarde.tar', 'x.bak', 'x.old', 'x.orig'] as $nom) {
    $ok(preg_match($refus, $nom) === 1, "fichiers refusés : $nom");
}
$servis = ['manifest.json', 'sw.js', 'sitemap.xml', 'llms.txt', 'resultats.json', 'robots.txt', 'index.php', 'affiche-342.webp'];
foreach ($router->chemins('GET') as $c) {
    $servis[] = basename(preg_replace('/\{[a-z_]+\}/', 'x', $c));
}
$publics = [];
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(ROOT . '/public/assets', FilesystemIterator::SKIP_DOTS)) as $p) {
    $publics[] = $p->getFilename();
}
$touches = array_values(array_unique(array_filter([...$servis, ...$publics], static fn (string $n): bool => $n !== '' && preg_match($refus, $n) === 1)));
$ok($touches === [], 'fichiers refusés : aucune adresse de l\'application ni aucun des ' . count($publics) . ' fichiers de public/assets' . ($touches !== [] ? ' ; touchés : ' . implode(', ', $touches) : ''));

$ok(preg_match('/RewriteRule (\S+) - \[F,L\]/', $texte, $c) === 1, 'fichiers cachés : règle présente');
$caches = $motif($c[1] ?? '^$');
$ok(preg_match($caches, '.env') === 1 && preg_match($caches, '.git/config') === 1 && preg_match($caches, 'assets/.htaccess') === 1 && preg_match($caches, '.well-known/security.txt') !== 1 && preg_match($caches, 'assets/css/site.css') !== 1,
    'fichiers cachés : .env, .git, .htaccess refusés ; /.well-known/ et les fichiers ordinaires servis');
$ok(str_contains($texte, 'RewriteRule ^router\.php$ - [F,L]'), 'routeur de développement refusé');

// 3. Cache
$ok(preg_match('/RewriteCond %\{QUERY_STRING\} (\S+)\s+RewriteRule (\S+) - \[E=KINZO_VERSION:1\]/', $texte, $v) === 1, 'cache : ?v= repéré');
$avecV = $motif($v[1] ?? '^$');
$fichiersV = $motif($v[2] ?? '^$');
$ok(preg_match($avecV, 'v=1733900000') === 1 && preg_match($avecV, 'a=1&v=17') === 1 && preg_match($avecV, 'v=') !== 1 && preg_match($avecV, 'vv=12') !== 1 && preg_match($avecV, 'v=12abc') !== 1, 'cache : ?v=<date> seulement');
$ok(preg_match($fichiersV, 'assets/css/site.css') === 1 && preg_match($fichiersV, 'assets/polices/oswald/oswald-400-700-latin.woff2') === 1 && preg_match($fichiersV, 'sw.js') === 1, 'cache : feuilles, scripts et polices repérés avec ?v=');
$v1 = preg_match_all('/Header set Cache-Control "public, max-age=31536000, immutable" env=KINZO_VERSION/', $texte);
$ok($v1 === 2, 'cache : un an immutable avec ?v= (CSS et JS, images et polices)');
$ok(preg_match('/<FilesMatch "\\\\\.\(\?:css\|js\)\$">\s*Header set Cache-Control "public, max-age=604800"/', $texte) === 1, 'cache : CSS et JS sans ?v=, 7 jours');
$ok(preg_match('/woff2\|mp3\|ogg\|m4a\)\$">\s*Header set Cache-Control "public, max-age=2592000"/', $texte) === 1, 'cache : images, polices et sons sans ?v=, 30 jours');
$ok(!str_contains($texte, 'ExpiresDefault') && !str_contains($texte, 'Cache-Control "no-cache"'), 'cache : rien sur le HTML ni sur /sw.js (en-têtes de l\'application)');
$ok(str_contains($texte, 'Strict-Transport-Security "max-age=' . (int) config('security.hsts_max_age') . '" env=KINZO_HSTS')
    && str_contains($texte, '"^' . str_replace('.', '\.', (string) config('security.canonical_host')) . '$" KINZO_HSTS'), 'HSTS des fichiers statiques : même durée et même domaine que config/app.php');

fwrite(STDOUT, $echecs === 0 ? '.htaccess : tous les cas passent.' . PHP_EOL : ".htaccess : $echecs cas en échec." . PHP_EOL);
exit($echecs > 0 ? 1 : 0);
