<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

/**
 * Tests des réglages d'envoi saisis dans l'administration (décision du 2026-12-12, App\Admin\ReglagesEnvoi, page
 * /admin/e-mails/) sur une base SQLite temporaire : 404 hors administrateur, 403 sans jeton, mot de passe chiffré en base
 * (sous-clé « smtp ») et absent du HTML, du journal et des e-mails, champ vide qui garde le mot de passe, retours à la ligne
 * et caractères de contrôle refusés dans chaque champ, priorité capteur > réglages saisis > variables du .env, jamais en
 * développement, mot de passe illisible après un changement de clé, test de connexion sur un faux serveur SMTP local
 * (limite de débit), retour aux variables du site. php tests/ReglagesEnvoiTest.php (code de sortie 1 si un cas échoue).
 */

ob_start(); // session et en-têtes en ligne de commande
$base = sys_get_temp_dir() . '/reglages-envoi-' . bin2hex(random_bytes(4)) . '.sqlite';
$_ENV['APP_ENV'] = 'local';
$_ENV['APP_KEY'] = str_repeat('c3', 32); // clé de test, jamais une vraie clé
$_ENV['APP_URL'] = 'https://site.exemple';
$_ENV['DB_DSN'] = 'sqlite:' . $base;
$_ENV['IMAGES_DIR'] = $base . '-images'; // images du test, jamais data/images
$_ENV['TMDB_API_READ'] = '';
$_ENV['TMDB_API_KEY'] = '';
foreach (['SMTP_HOST', 'SMTP_PORT', 'SMTP_SECURE', 'SMTP_USER', 'SMTP_PASS', 'SMTP_PASSWORD', 'SMTP_FROM', 'MAIL_FROM', 'MAIL_CATCHER', 'BACKUP_KEY'] as $v) {
    $_ENV[$v] = '';
}
require dirname(__DIR__) . '/app/bootstrap.php';
require __DIR__ . '/admin-zone.php';

use App\Admin\ReglagesEnvoi;
use App\Admin\Taches;
use App\Communaute\Moderation;
use App\Core\Csrf;
use App\Core\Db;
use App\Core\FormGuard;
use App\Core\HttpException;
use App\Core\Key;
use App\Core\Mailer;
use App\Core\Migrator;
use App\Membre\MembreAuth;

Migrator::run();
$router = require dirname(__DIR__) . '/app/routes.php';
Taches::$fichier = sys_get_temp_dir() . '/reglages-envoi-cron-' . bin2hex(random_bytes(4)) . '.json';

$echecs = 0;
$ok = static function (bool $vrai, string $cas) use (&$echecs): void {
    fwrite(STDOUT, ($vrai ? 'ok     ' : 'ÉCHEC  ') . $cas . PHP_EOL);
    $echecs += $vrai ? 0 : 1;
};
/** @return array{0: string, 1: ?HttpException} */
$appeler = static function (callable $action): array {
    ob_start();
    try {
        $action();
        return [(string) ob_get_clean(), null];
    } catch (HttpException $e) {
        ob_end_clean();
        return ['', $e];
    }
};
Csrf::$onReject = static function (int $statut, string $message): void {
    throw new HttpException($statut, $message);
};
$_SERVER['HTTP_HOST'] = 'site.exemple';
$_SERVER['HTTP_ORIGIN'] = 'https://site.exemple';
$_SERVER['REMOTE_ADDR'] = '203.0.113.7';
$router->notFound = static function (): void {
    throw new HttpException(404);
};
$route = static function (string $methode, string $uri, array $champs = [], bool $jeton = true) use ($router, $appeler): array {
    $_SERVER['REQUEST_METHOD'] = $methode;
    $_SERVER['REQUEST_URI'] = $uri;
    $_GET = [];
    $q = parse_url($uri, PHP_URL_QUERY);
    if (is_string($q)) {
        parse_str($q, $_GET);
    }
    $_POST = $methode === 'POST' ? $champs + ($jeton ? ['_csrf' => Csrf::token()] : []) : [];
    return $appeler(static fn () => $router->dispatch($methode, (string) parse_url($uri, PHP_URL_PATH)));
};
$suivre = static function (?HttpException $e) use ($route): string {
    return $e !== null && $e->location !== null ? $route('GET', (string) $e->location)[0] : '';
};

$mdp = 'quatre chats sur le toit';
$creer = static function (string $pseudo) use ($mdp): int {
    return Db::insert('INSERT INTO membres (email, pseudo, age_confirme_le, password_hash, confirme_le, cree_le, visibilite) VALUES (?, ?, ?, ?, ?, ?, ?)',
        [$pseudo . '@exemple.org', $pseudo, now(), password_hash($mdp, PASSWORD_ARGON2ID), now(), now(), 'amis']);
};
$patron = $creer('patron');
$creer('tom');
$connecter = static function (string $pseudo) use ($mdp): bool {
    FormGuard::clear('membre-connexion');
    return MembreAuth::connexion($pseudo . '@exemple.org', $mdp) === 'ok';
};
$secret = 'Mot-De-Passe-SMTP-tres-secret';
$valides = ['hote' => 'smtp.hostinger.com', 'port' => '465', 'securite' => 'ssl', 'identifiant' => 'kinzo@kouzia.com', 'mot_de_passe' => $secret, 'expediteur' => 'kinzo@kouzia.com', 'nom' => 'Kinzo'];
$adresses = [['POST', '/admin/e-mails/reglages/'], ['GET', '/admin/e-mails/reglages/'], ['POST', '/admin/e-mails/reglages/effacer/'], ['GET', '/admin/e-mails/reglages/effacer/']];

// ---------------------------------------------------------------- garde
$toutes404 = static function () use ($route, $adresses, $valides): bool {
    foreach ($adresses as [$m, $p]) {
        [, $e] = $route($m, $p, $valides);
        if ($e === null || $e->status !== 404) {
            return false;
        }
    }
    return true;
};
$ok($toutes404(), 'visiteur : 404 sur chaque adresse des réglages, GET et POST');
$ok($connecter('tom') && $toutes404(), 'membre sans le rôle : 404, même avec un jeton valide');
$ok(ReglagesEnvoi::lire() === null, 'rien d\'enregistré par un non-administrateur');
$ok(Moderation::poserAdmin('patron', true) && $connecter('patron') && ouvrir_zone_admin($patron, $mdp), 'administrateur entré (second facteur, zone ouverte)');
[, $e] = $route('POST', '/admin/e-mails/reglages/', $valides, false);
$ok($e !== null && $e->status === 403 && ReglagesEnvoi::lire() === null, 'sans jeton CSRF : 403, rien d\'enregistré');

// ---------------------------------------------------------------- enregistrement, chiffrement, affichage
[, $e] = $route('POST', '/admin/e-mails/reglages/', $valides);
$r = ReglagesEnvoi::lire();
$ok($e !== null && $e->location === '/admin/e-mails/#reglage' && $r !== null && $r['hote'] === 'smtp.hostinger.com' && $r['port'] === 465 && $r['securite'] === 'ssl', 'réglages enregistrés, retour à la carte des réglages');
$brut = (string) Db::run('SELECT mot_de_passe FROM envoi_reglages WHERE id = 1')->fetchColumn();
$ok(str_starts_with($brut, 'x1:') && !str_contains($brut, $secret) && Mailer::reveal($brut) === $secret, 'mot de passe chiffré en base (XChaCha20-Poly1305, préfixe x1:), relu par Mailer::reveal');
$ok(!str_contains((string) base64_decode(substr($brut, 3)), $secret), 'mot de passe introuvable même décodé du base64');
$autreUsage = Key::hkdf('admin-totp');
try {
    $n = SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES;
    $b = (string) base64_decode(substr($brut, 3));
    $lu = sodium_crypto_aead_xchacha20poly1305_ietf_decrypt(substr($b, $n), 'smtp', substr($b, 0, $n), $autreUsage);
} catch (Throwable) {
    $lu = false;
}
$ok($lu === false && Key::hkdf('smtp') !== $autreUsage, 'une clé, un usage : la sous-clé du second facteur ne déchiffre pas le mot de passe SMTP');
$html = $suivre($e);
$ok(str_contains($html, 'Réglages d&#039;envoi enregistrés') && str_contains($html, 'value="smtp.hostinger.com"') && !str_contains($html, $secret)
    && str_contains($html, 'name="mot_de_passe" type="password" autocomplete="new-password" spellcheck="false" autocapitalize="off" maxlength="500" value=""')
    && str_contains($html, 'Laisse vide pour garder celui enregistré'), 'page E-mails : message, valeurs reprises, mot de passe jamais réaffiché (champ vide)');
$journal = json_encode(Db::run('SELECT * FROM admin_journal')->fetchAll(), JSON_UNESCAPED_UNICODE);
$ok(str_contains((string) $journal, 'emails.reglages') && !str_contains((string) $journal, $secret) && !str_contains((string) $journal, 'smtp.hostinger.com') && !str_contains((string) $journal, 'kinzo@kouzia.com'),
    'enregistrement noté au journal, sans aucune valeur');
[$html] = $route('GET', '/admin/journal/');
$ok(str_contains($html, 'Réglages d&#039;envoi enregistrés') && !str_contains($html, $secret), 'page Journal : « Réglages d\'envoi enregistrés », sans valeur');

// Mot de passe vide : celui enregistré est gardé.
[, $e] = $route('POST', '/admin/e-mails/reglages/', ['mot_de_passe' => '', 'port' => '587', 'securite' => 'starttls'] + $valides);
$r = ReglagesEnvoi::lire();
$ok($r !== null && $r['port'] === 587 && $r['securite'] === 'starttls' && Mailer::reveal($r['mot_de_passe']) === $secret, 'mot de passe laissé vide : celui enregistré est gardé, le reste change');

// ---------------------------------------------------------------- injections et saisies invalides
$avant = ReglagesEnvoi::lire();
$injections = [
    'hote' => "smtp.hostinger.com\r\nRCPT TO:<pirate@exemple.org>",
    'identifiant' => "kinzo@kouzia.com\r\nAUTH PLAIN",
    'expediteur' => "kinzo@kouzia.com\r\nBcc: pirate@exemple.org",
    'nom' => "Kinzo\nBcc: pirate@exemple.org",
    'mot_de_passe' => "secret\r\nQUIT",
    'port' => "465\n",
];
$refuses = [];
foreach ($injections as $champ => $valeur) {
    FormGuard::clear('admin-reglages-envoi');
    [, $e] = $route('POST', '/admin/e-mails/reglages/', [$champ => $valeur] + $valides);
    $html = $suivre($e);
    $refuses[$champ] = ReglagesEnvoi::lire() == $avant && str_contains($html, 'aria-invalid="true"') && str_contains($html, 'id="env-' . $champ . '-erreur"')
        && preg_match('/value="[^"]*[\r\n][^"]*"/', $html) === 0 && !str_contains($html, 'secret QUIT');
}
$ok(!in_array(false, $refuses, true), 'retour à la ligne refusé dans chaque champ (serveur, port, identifiant, mot de passe, expéditeur, nom), erreur reliée au champ, rien d\'enregistré : ' . json_encode($refuses));
FormGuard::clear('admin-reglages-envoi');
[, $e] = $route('POST', '/admin/e-mails/reglages/', ['port' => '99999', 'securite' => 'aucune', 'expediteur' => 'pas une adresse', 'hote' => 'smtp hostinger'] + $valides);
$html = $suivre($e);
$ok(ReglagesEnvoi::lire() == $avant && str_contains($html, 'id="env-port-erreur"') && str_contains($html, 'id="env-securite-erreur"') && str_contains($html, 'id="env-expediteur-erreur"') && str_contains($html, 'id="env-hote-erreur"'),
    'port hors bornes, sécurité inconnue, adresse et serveur illisibles : refusés, chacun avec son message');

// ---------------------------------------------------------------- priorité : capteur, réglages saisis, .env
$_ENV['SMTP_HOST'] = 'smtp.variables.exemple';
$_ENV['SMTP_USER'] = 'variables@exemple.org';
$_ENV['SMTP_PASS'] = 'secret-des-variables';
$c = Mailer::config();
$ok(Mailer::mode() === 'smtp' && $c !== null && $c['host'] === 'smtp.variables.exemple' && Mailer::$source === 'variables', 'développement : les réglages saisis ne servent jamais à envoyer (variables du .env seulement)');
$_ENV['APP_ENV'] = 'production';
$c = Mailer::config();
$ok($c !== null && $c['host'] === 'smtp.hostinger.com' && $c['password'] === $secret && $c['secure'] === false && $c['port'] === 587 && $c['from'] === 'kinzo@kouzia.com' && Mailer::$source === 'administration',
    'en ligne : les réglages saisis passent avant les variables du .env');
$_ENV['MAIL_CATCHER'] = '127.0.0.1:2525';
$c = Mailer::config();
$ok(Mailer::mode() === 'capteur' && $c !== null && $c['host'] === '127.0.0.1' && Mailer::$source === 'capteur', 'capteur (MAIL_CATCHER) prioritaire sur les réglages saisis');
$_ENV['MAIL_CATCHER'] = '';
$_ENV['APP_KEY'] = str_repeat('d4', 32);
$reflet = new ReflectionProperty(Key::class, 'key');
$reflet->setValue(null, null);
$c = Mailer::config();
$ok(ReglagesEnvoi::motDePasseIllisible() && $c !== null && $c['host'] === 'smtp.variables.exemple', 'APP_KEY changée : mot de passe illisible, les variables du .env reprennent la main');
$_ENV['APP_KEY'] = str_repeat('c3', 32);
$reflet->setValue(null, null);
$_ENV['APP_ENV'] = 'local';
foreach (['SMTP_HOST', 'SMTP_USER', 'SMTP_PASS'] as $v) {
    $_ENV[$v] = '';
}

// ---------------------------------------------------------------- test de connexion : faux serveur SMTP local
$journalSmtp = sys_get_temp_dir() . '/faux-smtp-reglages-' . bin2hex(random_bytes(4)) . '.log';
$smtp = proc_open([PHP_BINARY, __DIR__ . '/faux-smtp.php'], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $tubes, null, ['FAUX_SMTP_JOURNAL' => $journalSmtp] + getenv());
$port = is_resource($smtp) ? (int) trim((string) fgets($tubes[1])) : 0;
$ok($port > 0, 'faux serveur SMTP démarré sur 127.0.0.1');
// Le faux serveur ne propose pas STARTTLS : le test doit le dire en clair, sans rien envoyer.
FormGuard::clear('admin-reglages-envoi');
[, $e] = $route('POST', '/admin/e-mails/reglages/', ['hote' => '127.0.0.1', 'port' => (string) $port, 'securite' => 'starttls', 'mot_de_passe' => ''] + $valides);
FormGuard::clear('admin-test-envoi');
[, $e] = $route('POST', '/admin/e-mails/tester/');
$html = $suivre($e);
$r = ReglagesEnvoi::lire();
$ok($e !== null && $e->location === '/admin/e-mails/#reglage' && str_contains($html, 'Connexion refusée') && str_contains($html, 'ne propose pas de connexion chiffrée') && $r['test_ok'] === false && $r['teste_le'] !== null
    && !str_contains($html, $secret), 'tester : réglages saisis essayés, cause du refus en clair (STARTTLS absent), résultat gardé, mot de passe absent');
$ok(!is_file($journalSmtp) || count(file($journalSmtp) ?: []) === 0, 'tester : rien n\'est envoyé');
for ($i = 0; $i < 5; $i++) {
    [, $e] = $route('POST', '/admin/e-mails/tester/');
}
$html = $suivre($e);
$ok(str_contains($html, 'Beaucoup d&#039;essais'), 'tester : limite de débit (5 par minute)');
proc_terminate($smtp);
foreach ($tubes as $t) {
    fclose($t);
}
proc_close($smtp);
@unlink($journalSmtp);

// Aucun e-mail ni journal ne contient le mot de passe.
$tout = json_encode([Db::run('SELECT * FROM outbox')->fetchAll(), Db::run('SELECT * FROM admin_journal')->fetchAll()], JSON_UNESCAPED_UNICODE);
$ok(!str_contains((string) $tout, $secret), 'mot de passe absent de la file d\'e-mails et du journal');

// ---------------------------------------------------------------- retour aux variables du site
[, $e] = $route('POST', '/admin/e-mails/reglages/effacer/', [], false);
$ok($e !== null && $e->status === 403 && ReglagesEnvoi::lire() !== null, 'effacer sans jeton : 403');
[, $e] = $route('POST', '/admin/e-mails/reglages/effacer/');
$ok(ReglagesEnvoi::lire() === null && str_contains($suivre($e), 'les variables du site reprennent la main'), 'réglages effacés : variables du site');
$ok(count(Db::run('SELECT * FROM admin_journal WHERE action = ?', ['emails.reglages-effaces'])->fetchAll()) === 1, 'effacement noté au journal');
[$html, $e] = $route('GET', '/admin/e-mails/');
$ok($e === null && str_contains($html, "Rien d'enregistré ici") && str_contains($html, 'action="/admin/e-mails/reglages/"'), 'page E-mails : formulaire vide, prêt pour une nouvelle saisie');

@unlink($base);
fwrite(STDOUT, $echecs === 0 ? 'Réglages d\'envoi : tous les cas passent.' . PHP_EOL : $echecs . ' cas en échec.' . PHP_EOL);
exit($echecs === 0 ? 0 : 1);
