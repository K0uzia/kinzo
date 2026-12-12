<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

/**
 * Adresse du visiteur et HTTPS derrière Cloudflare (App\Core\Request, rule lecons-securite « Entrées et requêtes ») :
 * un en-tête de transfert (CF-Connecting-IP, X-Forwarded-For, X-Forwarded-Proto) n'est cru que d'une connexion venue
 * d'une plage déclarée ; CF-Connecting-IP seulement d'une adresse de Cloudflare. Réglage TRUSTED_PROXIES : « cloudflare »,
 * IP ou CIDR, le reste ignoré. Plages de config/cloudflare.php valides et datées.
 * php tests/MandatairesTest.php (code de sortie 1 si un cas échoue).
 */
$_ENV['APP_ENV'] = 'production';
$_ENV['APP_KEY'] = str_repeat('a1', 32); // clé de test, jamais une vraie clé
$_ENV['TRUSTED_PROXIES'] = '';
require dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\Request;

$echecs = 0;
$ok = static function (bool $vrai, string $cas) use (&$echecs): void {
    fwrite(STDOUT, ($vrai ? 'ok     ' : 'ÉCHEC  ') . $cas . PHP_EOL);
    $echecs += $vrai ? 0 : 1;
};

/** Requête simulée : adresse de connexion et en-têtes ; tout le reste effacé. */
$requete = static function (string $remote, array $entetes = [], bool $https = false): void {
    foreach (['REMOTE_ADDR', 'HTTPS', 'HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR', 'HTTP_X_FORWARDED_PROTO'] as $k) {
        unset($_SERVER[$k]);
    }
    $_SERVER['REMOTE_ADDR'] = $remote;
    if ($https) {
        $_SERVER['HTTPS'] = 'on';
    }
    foreach ($entetes as $k => $v) {
        $_SERVER['HTTP_' . strtoupper(str_replace('-', '_', $k))] = $v;
    }
};
$faux = ['CF-Connecting-IP' => '6.6.6.6', 'X-Forwarded-For' => '6.6.6.6', 'X-Forwarded-Proto' => 'https'];

// Plages de Cloudflare : toutes valides, IPv4 et IPv6, date du relevé écrite dans le fichier.
$plages = (array) config('security.cloudflare', []);
$ok(count($plages) >= 20 && array_filter($plages, static fn ($p): bool => !Request::plageValide((string) $p)) === [], 'config/cloudflare.php : ' . count($plages) . ' plages, toutes valides');
$ok(in_array('173.245.48.0/20', $plages, true) && in_array('2606:4700::/32', $plages, true), 'config/cloudflare.php : plages IPv4 et IPv6');
$ok(preg_match('/Relevées le \d{4}-\d{2}-\d{2} sur https:\/\/www\.cloudflare\.com\/ips-v4/', (string) file_get_contents(dirname(__DIR__) . '/config/cloudflare.php')) === 1, 'config/cloudflare.php : source et date du relevé');

// 1. Aucun mandataire déclaré (réglage par défaut) : REMOTE_ADDR seul, même depuis Cloudflare.
Request::declarer(null);
$requete('203.0.113.9', $faux);
$ok(Request::ip() === '203.0.113.9' && !Request::isHttps(), 'aucun mandataire : en-têtes falsifiés ignorés, IP et HTTP gardés');
$requete('173.245.48.5', $faux);
$ok(Request::ip() === '173.245.48.5', 'aucun mandataire : une connexion de Cloudflare garde l\'adresse de Cloudflare');

// 2. TRUSTED_PROXIES=cloudflare.
Request::declarer('cloudflare');
$requete('203.0.113.9', $faux);
$ok(Request::ip() === '203.0.113.9', 'cloudflare : en-têtes falsifiés depuis une IP hors plage, IP de la connexion gardée');
$ok(!Request::isHttps(), 'cloudflare : X-Forwarded-Proto falsifié depuis une IP hors plage, HTTP gardé');
$requete('2001:db8::9', ['CF-Connecting-IP' => '2001:db8::66', 'X-Forwarded-For' => '2001:db8::66']);
$ok(Request::ip() === '2001:db8::9', 'cloudflare : en-têtes falsifiés depuis une IPv6 hors plage, IP gardée');

$requete('173.245.48.5', ['CF-Connecting-IP' => '198.51.100.7', 'X-Forwarded-For' => '6.6.6.6, 198.51.100.7', 'X-Forwarded-Proto' => 'https']);
$ok(Request::ip() === '198.51.100.7', 'cloudflare : depuis une plage de Cloudflare, IP du visiteur lue dans CF-Connecting-IP');
$ok(Request::isHttps(), 'cloudflare : depuis une plage de Cloudflare, X-Forwarded-Proto lu');
$requete('2606:4700:10::ac43:1', ['CF-Connecting-IP' => '2001:db8::5']);
$ok(Request::ip() === '2001:db8::5', 'cloudflare : connexion IPv6 de Cloudflare, IPv6 du visiteur lue');
$requete('162.158.1.1', ['X-Forwarded-For' => '6.6.6.6, 198.51.100.7, 162.158.1.1']);
$ok(Request::ip() === '198.51.100.7', 'cloudflare : CF-Connecting-IP retiré en route (CDN de l\'hébergeur), dernière adresse hors plage de X-Forwarded-For');
$requete('104.16.0.1', ['CF-Connecting-IP' => 'abc', 'X-Forwarded-For' => '198.51.100.8']);
$ok(Request::ip() === '198.51.100.8', 'cloudflare : CF-Connecting-IP illisible ignoré');
$requete('104.16.0.1', ['CF-Connecting-IP' => '', 'X-Forwarded-For' => 'pas-une-ip']);
$ok(Request::ip() === '104.16.0.1', 'cloudflare : aucun en-tête lisible, adresse de la connexion gardée');
$requete('198.51.100.7', ['CF-Connecting-IP' => '198.51.100.7']);
$ok(Request::ip() === '198.51.100.7', 'cloudflare : adresse déjà remise par le serveur (hors plage) gardée telle quelle');

// 3. Liste d'adresses déclarées à la main : X-Forwarded-For lu, CF-Connecting-IP jamais (ce n'est pas Cloudflare).
Request::declarer('198.18.0.0/15, 192.0.2.1');
$requete('198.18.1.2', ['CF-Connecting-IP' => '6.6.6.6', 'X-Forwarded-For' => '198.51.100.7, 198.19.9.9', 'X-Forwarded-Proto' => 'https']);
$ok(Request::ip() === '198.51.100.7' && Request::isHttps(), 'liste CIDR : X-Forwarded-For lu de droite à gauche, CF-Connecting-IP ignoré');
$requete('192.0.2.1', ['X-Forwarded-For' => '198.51.100.9']);
$ok(Request::ip() === '198.51.100.9', 'liste : IP seule déclarée');
$requete('192.0.2.2', ['X-Forwarded-For' => '198.51.100.9']);
$ok(Request::ip() === '192.0.2.2', 'liste : IP voisine non déclarée, en-tête ignoré');

// 4. Réglage lu strictement.
$a = Request::analyser('Cloudflare, bonjour, 198.18.0.0/99, 300.1.1.1, 198.18.0.0/15 ; 2001:db8::/129, 2001:db8::/48', $plages);
$ok(count($a['cloudflare']) === count($plages) && $a['autres'] === ['198.18.0.0/15', '2001:db8::/48'], 'réglage : « cloudflare » sans casse, mots et plages invalides ignorés');
$ok(Request::analyser('', $plages) === ['cloudflare' => [], 'autres' => []], 'réglage vide : aucun mandataire');
Request::declarer('bonjour');
$requete('173.245.48.5', $faux);
$ok(Request::ip() === '173.245.48.5', 'réglage illisible : aucun mandataire, rien n\'est cru');

// 5. Diagnostic de l'administration : jamais d'adresse en clair dans ce qu'il rend.
Request::declarer('cloudflare');
$requete('173.245.48.5', ['CF-Connecting-IP' => '198.51.100.7', 'X-Forwarded-Proto' => 'https']);
$d = Request::diagnostic();
$ok($d['cloudflare'] && $d['cloudflareDeclare'] && $d['enteteCloudflare'] && $d['source'] === 'cf-connecting-ip' && $d['https'], 'diagnostic : connexion de Cloudflare, déclarée, adresse lue dans son en-tête, HTTPS');
$requete('203.0.113.9', ['CF-Connecting-IP' => '6.6.6.6']);
$d = Request::diagnostic();
$ok(!$d['cloudflare'] && $d['enteteCloudflare'] && $d['source'] === 'connexion' && $d['ip'] === '203.0.113.9', 'diagnostic : connexion directe avec un en-tête falsifié, adresse de la connexion');
Request::declarer('');
$requete('173.245.48.5', ['CF-Connecting-IP' => '198.51.100.7']);
$d = Request::diagnostic();
$ok($d['cloudflare'] && !$d['cloudflareDeclare'] && $d['source'] === 'connexion', 'diagnostic : Cloudflare non déclaré, signalé');
Request::declarer(null);

// 6. Le réglage vient bien de la variable d'environnement TRUSTED_PROXIES (processus à part : configuration lue une fois).
$script = sys_get_temp_dir() . '/mandataires-' . bin2hex(random_bytes(4)) . '.php';
file_put_contents($script, '<?php require ' . var_export(dirname(__DIR__) . '/app/bootstrap.php', true) . ';'
    . ' $_SERVER["REMOTE_ADDR"] = "173.245.48.5"; $_SERVER["HTTP_CF_CONNECTING_IP"] = "198.51.100.7"; echo App\Core\Request::ip();');
putenv('APP_ENV=production');
putenv('APP_KEY=' . str_repeat('a1', 32));
putenv('TRUSTED_PROXIES=cloudflare');
$avec = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($script));
putenv('TRUSTED_PROXIES=');
$sans = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($script));
putenv('TRUSTED_PROXIES');
unlink($script);
$ok(trim($avec) === '198.51.100.7' && trim($sans) === '173.245.48.5', 'TRUSTED_PROXIES de l\'environnement : lu par la configuration (avec : visiteur ; vide : Cloudflare)');

fwrite(STDOUT, $echecs === 0 ? 'Mandataires : tous les cas passent.' . PHP_EOL : "Mandataires : $echecs cas en échec." . PHP_EOL);
exit($echecs > 0 ? 1 : 0);
