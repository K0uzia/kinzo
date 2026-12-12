<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

/**
 * Tests du tableau de bord d'administration (décision du 2026-12-11) sur une base SQLite temporaire : garde de chaque
 * route (404 hors administrateur, 403 sans jeton, Sécurité avant l'enrôlement, code d'accès ensuite), second facteur
 * (secret chiffré, codes de secours hachés et à usage unique, pas de rejeu, essais réservés avant la vérification, même
 * en parallèle, limite par IP), zone (15 min d'inactivité, 1 h au plus, liée à la connexion), journal en ajout seul,
 * file d'e-mails (sorte, relance unique si le lien vaut encore, retrait, plafond, compteurs, purge à 30 jours), masquage
 * des adresses, envoi aligné sur l'ERP (variables), faux serveur SMTP local, compte rendu de la tâche planifiée,
 * alertes et résumé quotidien, DNS en lecture seule. php tests/AdminTest.php (code de sortie 1 si un cas échoue).
 */

ob_start(); // session et en-têtes en ligne de commande
$base = sys_get_temp_dir() . '/admin-test-' . bin2hex(random_bytes(4)) . '.sqlite';
$etatCron = sys_get_temp_dir() . '/admin-test-cron-' . bin2hex(random_bytes(4)) . '.json';
$_ENV['APP_ENV'] = 'local';
$_ENV['APP_KEY'] = str_repeat('c3', 32); // clé de test, jamais une vraie clé
$_ENV['APP_URL'] = 'https://site.exemple';
$_ENV['DB_DSN'] = 'sqlite:' . $base;
$_ENV['IMAGES_DIR'] = $base . '-images'; // images du test (marque de panne de TMDB comprise), jamais data/images
$_ENV['TMDB_API_READ'] = '';
$_ENV['TMDB_API_KEY'] = '';
foreach (['SMTP_HOST', 'SMTP_PORT', 'SMTP_SECURE', 'SMTP_USER', 'SMTP_PASS', 'SMTP_PASSWORD', 'SMTP_FROM', 'MAIL_FROM', 'MAIL_CATCHER', 'BACKUP_KEY'] as $v) {
    $_ENV[$v] = '';
}
require dirname(__DIR__) . '/app/bootstrap.php';
require __DIR__ . '/admin-zone.php';

use App\Admin\AccesController as A;
use App\Admin\AdminController as T;
use App\Admin\Alertes;
use App\Admin\DeuxFacteurs;
use App\Admin\Dns;
use App\Admin\EmailsController as E;
use App\Admin\Garde;
use App\Admin\Journal;
use App\Admin\Masque;
use App\Admin\Resume;
use App\Admin\Taches;
use App\Admin\Totp;
use App\Admin\Zone;
use App\Communaute\Moderation;
use App\Core\Csrf;
use App\Core\Db;
use App\Core\FormGuard;
use App\Core\HttpException;
use App\Core\Key;
use App\Core\Mailer;
use App\Core\Migrator;
use App\Core\Outbox;
use App\Core\Session;
use App\Membre\Jetons;
use App\Membre\MembreAuth;

Migrator::run();
$router = require dirname(__DIR__) . '/app/routes.php';
// Compte rendu de la tâche planifiée : fichier temporaire du test (jamais data/ du dépôt).
Taches::$fichier = $etatCron;

$echecs = 0;
$ok = static function (bool $vrai, string $cas) use (&$echecs): void {
    fwrite(STDOUT, ($vrai ? 'ok     ' : 'ÉCHEC  ') . $cas . PHP_EOL);
    $echecs += $vrai ? 0 : 1;
};
/** @return array{0: string, 1: ?HttpException} */
$appeler = static function (callable $action, mixed ...$args): array {
    ob_start();
    try {
        $action(...$args);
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

$mdp = 'quatre chats sur le toit';
$ids = [];
foreach (['patron', 'tom'] as $pseudo) {
    $ids[$pseudo] = Db::insert('INSERT INTO membres (email, pseudo, age_confirme_le, password_hash, confirme_le, cree_le, visibilite) VALUES (?, ?, ?, ?, ?, ?, ?)',
        [$pseudo . '@exemple.org', $pseudo, now(), password_hash($mdp, PASSWORD_ARGON2ID), now(), now(), 'amis']);
}
['patron' => $patron, 'tom' => $tom] = $ids;
$connecter = static function (string $pseudo) use ($mdp): bool {
    FormGuard::clear('membre-connexion');
    return MembreAuth::connexion($pseudo . '@exemple.org', $mdp) === 'ok';
};
$requete = static function (string $methode, string $uri, array $champs = [], bool $jeton = true): void {
    $_SERVER['REQUEST_METHOD'] = $methode;
    $_SERVER['REQUEST_URI'] = $uri;
    $q = parse_url($uri, PHP_URL_QUERY);
    $_GET = [];
    if (is_string($q)) {
        parse_str($q, $_GET);
    }
    $_POST = $methode === 'POST' ? $champs + ($jeton ? ['_csrf' => Csrf::token()] : []) : [];
};
/** Passe par le routeur (méthode et chemin) : [html, exception]. */
$router->notFound = static function (): void {
    throw new HttpException(404);
};
$route = static function (string $methode, string $chemin, array $champs = [], bool $jeton = true) use ($router, $requete, $appeler): array {
    $requete($methode, $chemin, $champs, $jeton);
    return $appeler(static fn () => $router->dispatch($methode, (string) parse_url($chemin, PHP_URL_PATH)));
};
$code = static fn (string $secret, int $decalage = 0): string => Totp::hotp(Totp::base32Decode($secret), intdiv(time(), Totp::PERIOD) + $decalage);

$pages = ['/admin/', '/admin/code/', '/admin/securite/', '/admin/e-mails/', '/admin/e-mails/retirer/', '/admin/systeme/', '/admin/journal/', '/admin/session/etat/', '/admin/signalements/'];
$envois = ['/admin/code/', '/admin/sortir/', '/admin/session/prolonger/', '/admin/securite/enroler/', '/admin/securite/confirmer/', '/admin/securite/codes/',
    '/admin/e-mails/tester/', '/admin/e-mails/essai/', '/admin/e-mails/relancer/', '/admin/e-mails/retirer/', '/admin/e-mails/plafond/', '/admin/systeme/dns/', '/admin/signalements/decider/'];

// ---------------------------------------------------------------- garde : visiteur et membre sans le rôle
$tout404 = static function () use ($route, $pages, $envois): array {
    $refus = [];
    foreach ($pages as $p) {
        [, $e] = $route('GET', $p);
        $refus[] = 'GET ' . $p . ' ' . ($e?->status ?? 200) . ($e?->location ?? '');
        [, $e] = $route('POST', $p);
        $refus[] = 'POST ' . $p . ' ' . ($e?->status ?? 200) . ($e?->location ?? '');
    }
    foreach ($envois as $p) {
        [, $e] = $route('POST', $p);
        $refus[] = 'POST ' . $p . ' ' . ($e?->status ?? 200) . ($e?->location ?? '');
        [, $e] = $route('GET', $p);
        $refus[] = 'GET ' . $p . ' ' . ($e?->status ?? 200) . ($e?->location ?? '');
    }
    return array_values(array_filter($refus, static fn (string $r): bool => !str_ends_with($r, ' 404')));
};
$ok($tout404() === [], 'visiteur : 404 sur chaque adresse et chaque méthode de l\'administration (rien ne dit qu\'elle existe)');
$ok($connecter('tom'), 'compte tom (membre sans le rôle) connecté');
$ok($tout404() === [], 'membre sans le rôle : 404 partout, GET et POST avec jeton valide');
[, $e] = $route('POST', '/admin/e-mails/essai/', [], false);
$ok($e !== null && $e->status === 403 && $e->getMessage() === Csrf::REFUS, 'envoi sans jeton : 403 générique avant tout');
$_SERVER['HTTP_ORIGIN'] = 'https://autre.exemple';
[, $e] = $route('POST', '/admin/e-mails/essai/');
$ok($e !== null && $e->status === 403, 'envoi depuis une autre origine : 403');
$_SERVER['HTTP_ORIGIN'] = 'https://site.exemple';
[, $e] = $route('GET', '/admin/inconnue/');
$ok($e !== null && $e->status === 404, 'adresse inconnue sous /admin/ : 404');
MembreAuth::deconnexion();

// ---------------------------------------------------------------- administrateur sans second facteur : Sécurité seule
$ok(Moderation::poserAdmin('patron', true), 'rôle administrateur posé (script)');
$ok($connecter('patron'), 'compte patron (administrateur) connecté');
$versSecurite = [];
foreach (['/admin/', '/admin/e-mails/', '/admin/systeme/', '/admin/journal/', '/admin/signalements/', '/admin/code/'] as $p) {
    [, $e] = $route('GET', $p);
    $versSecurite[] = $e?->location;
}
$ok(array_unique($versSecurite) === [Garde::SECURITE], 'sans second facteur : chaque page renvoie vers Sécurité (enrôlement)');
[, $e] = $route('POST', '/admin/e-mails/essai/');
$ok($e !== null && $e->location === Garde::SECURITE, 'sans second facteur : envoi renvoyé vers Sécurité, rien d\'envoyé');
[$html, $e] = $route('GET', '/admin/securite/');
$ok($e === null && str_contains($html, '>Sécurité</h1>') && !str_contains($html, 'class="adm-barre"') && str_contains($html, 'action="/admin/securite/enroler/"') && str_contains($html, 'autocomplete="current-password"'), 'Sécurité avant l\'enrôlement : mot de passe du compte demandé');
$ok(count(Alertes::lister($patron)) > 0 && Alertes::lister($patron)[0]['lien'] === Garde::SECURITE, 'alerte en tête : second facteur à activer');
[, $e] = $route('POST', '/admin/securite/enroler/', ['password' => 'mauvais']);
[$html] = $route('GET', '/admin/securite/');
$ok(str_contains($html, DeuxFacteurs::MDP_REFUSE) && DeuxFacteurs::secretEnCours($patron) === null, 'enrôlement : mauvais mot de passe refusé, aucun secret');
FormGuard::clear('admin-mot-de-passe');
[, $e] = $route('POST', '/admin/securite/enroler/', ['password' => $mdp]);
$secret = DeuxFacteurs::secretEnCours($patron);
[$html] = $route('GET', '/admin/securite/');
$ok($secret !== null && preg_match('/^[A-Z2-7]{32}$/', $secret) === 1 && str_contains($html, '<svg') && str_contains($html, 'class="qr"') && str_contains($html, 'action="/admin/securite/confirmer/"'),
    'enrôlement : QR code dessiné par le serveur (SVG), clé et premier code demandés');
$stocke = (string) Db::run('SELECT secret FROM admin_facteurs WHERE membre_id = ?', [$patron])->fetchColumn();
$ok(str_starts_with($stocke, 'x1:') && !str_contains($stocke, (string) $secret) && !str_contains(base64_decode(substr($stocke, 3)), (string) $secret), 'secret chiffré au repos, jamais en clair en base');
$ok(DeuxFacteurs::ouvrir($stocke) === $secret && Key::hkdf('admin-totp') !== Key::derive('admin-totp') && strlen(Key::hkdf('admin-totp')) === 32, 'clé de chiffrement dérivée par HKDF (sous-clé propre à l\'usage)');
[, $e] = $route('POST', '/admin/securite/confirmer/', ['code' => '000000']);
$ok(!DeuxFacteurs::active($patron), 'enrôlement : mauvais premier code, rien d\'activé');
[, $e] = $route('POST', '/admin/securite/confirmer/', ['code' => $code((string) $secret)]);
$ok($e !== null && $e->location === Garde::SECURITE . '#codes' && DeuxFacteurs::active($patron) && Zone::valide($patron), 'enrôlement confirmé : second facteur actif, administration ouverte');
[$html] = $route('GET', '/admin/securite/');
preg_match_all('#<li><code>([a-z0-9]{4}-[a-z0-9]{4})</code></li>#', $html, $m);
$codesSecours = $m[1];
$ok(count($codesSecours) === 10 && count(array_unique($codesSecours)) === 10, '10 codes de secours montrés une fois');
[$html] = $route('GET', '/admin/securite/');
$ok(!str_contains($html, $codesSecours[0]) && str_contains($html, 'Il te reste 10 codes'), 'codes de secours : plus jamais montrés, nombre restant seulement');
$hachages = Db::run('SELECT code_hash FROM admin_codes_secours WHERE membre_id = ?', [$patron])->fetchAll(PDO::FETCH_COLUMN);
$ok(count($hachages) === 10 && !in_array(str_replace('-', '', $codesSecours[0]), $hachages, true) && !in_array(hash('sha256', str_replace('-', '', $codesSecours[0])), $hachages, true),
    'codes de secours stockés hachés avec une clé (ni en clair ni en SHA-256 simple)');
[, $e] = $route('POST', '/admin/securite/enroler/', ['password' => $mdp]);
$ok(DeuxFacteurs::commencer($patron, $mdp) === 'Le second facteur est déjà activé.', 'enrôlement déjà fait : refusé (remise à zéro en ligne de commande seulement)');

// ---------------------------------------------------------------- pages de l'administration
$pagesOk = [];
foreach (['/admin/' => 'Tableau de bord', '/admin/e-mails/' => 'E-mails', '/admin/systeme/' => 'Système', '/admin/journal/' => 'Journal', '/admin/securite/' => 'Sécurité', '/admin/signalements/' => 'Signalements'] as $p => $titre) {
    [$html, $e] = $route('GET', $p);
    $pagesOk[$p] = $e === null && substr_count($html, '<h1') === 1 && str_contains($html, '>' . $titre . '</h1>') && str_contains($html, 'aria-label="Navigation de l\'administration"')
        && str_contains($html, 'href="' . $p . '" aria-current="page"') && str_contains($html, 'data-minuteur') && str_contains($html, 'aria-label="Fil d\'Ariane"')
        && str_contains($html, 'class="adm-onglets-bas"') && str_contains($html, 'action="/admin/sortir/"') && str_contains($html, 'data-zone-reste')
        && !str_contains($html, 'class="pied"') && !str_contains($html, 'css/site.css') && str_contains($html, 'css/admin.css');
}
$ok(!in_array(false, $pagesOk, true), 'chaque page : coquille de l\'administration (barre latérale, page courante, fil d\'Ariane, onglets du bas, minuteur, Sortir), un h1, avertissement de fermeture, ni pied de page ni site.css');
[$html] = $route('GET', '/admin/');
$ok(str_contains($html, 'À traiter') && str_contains($html, 'Tâche planifiée') && str_contains($html, 'Activité récente') && substr_count($html, '<figure class="kza-graph">') === 2
    && substr_count($html, '<caption>') === 2 && str_contains($html, 'Coches, 7 jours'), 'tableau de bord : à traiter, indicateurs, deux graphiques avec leur tableau de données, état, activité récente');
[, $e] = $route('GET', '/admin/code/?retour=' . rawurlencode('/admin/journal/'));
$ok($e !== null && $e->location === '/admin/journal/', 'code d\'accès avec la zone ouverte : retour à la page demandée');
$ok(App\Navigation\Navigation::compte(['id' => $patron, 'pseudo' => 'patron'], true) !== [] && preg_match('/^Administration( \(\d+ alertes?\))?$/', (string) (App\Navigation\Navigation::compte(['id' => $patron, 'pseudo' => 'patron'], true)['/admin/'][0] ?? '')) === 1,
    'menu du compte : « Administration » avec le nombre d\'alertes, à la place de « Signalements »');

// ---------------------------------------------------------------- zone : inactivité, durée maximale, connexion
$t0 = time();
Zone::$horloge = static fn (): int => $t0 + 14 * 60;
$ok(Zone::valide($patron), 'zone : encore ouverte après 14 minutes sans action');
[, $e] = $route('GET', '/admin/journal/');
Zone::$horloge = static fn (): int => $t0 + 28 * 60;
$ok(Zone::valide($patron), 'zone : une action repousse la fermeture (28 minutes, 14 depuis la dernière action)');
// État lu par le minuteur (/admin/session/etat/ ne fait que Zone::etat) : rien ne bouge.
$vu = $_SESSION['admin_zone']['vu'];
$etat = Zone::etat($patron);
Zone::$horloge = static fn (): int => $t0 + 43 * 60;
$ok($etat['statut'] === 'valide' && $_SESSION['admin_zone']['vu'] === $vu && !Zone::valide($patron), 'zone : l\'état interrogé par le minuteur ne prolonge rien (fermée 15 minutes après la dernière action)');
[, $e] = $route('GET', '/admin/e-mails/');
$ok($e !== null && $e->location === '/admin/code/?retour=' . rawurlencode('/admin/e-mails/'), 'zone fermée : code redemandé, retour à la page gardé');
[, $e] = $route('POST', '/admin/e-mails/essai/');
$ok($e !== null && str_starts_with((string) $e->location, Garde::CODE), 'zone fermée : envoi renvoyé vers le code, rien d\'envoyé');
[$html] = $route('GET', '/admin/code/');
$ok(str_contains($html, '15 minutes sans action') && str_contains($html, 'autocomplete="one-time-code"'), 'page du code : raison de la fermeture, champ one-time-code');
Zone::$horloge = null;
Zone::ouvrir($patron);
Zone::$horloge = static fn (): int => time() + 50 * 60;
$_SESSION['admin_zone']['vu'] = time() + 49 * 60;
Zone::$horloge = static fn (): int => time() + 61 * 60;
$_SESSION['admin_zone']['vu'] = time() + 60 * 60;
$ok(Zone::etat($patron)['statut'] === 'absolue', 'zone : fermée au plus tard une heure après le code, même avec des actions');
Zone::$horloge = null;

// ---------------------------------------------------------------- code d'accès : vérification, rejeu, secours, plafonds
Zone::fermer();
FormGuard::clear('admin-code');
Db::run('UPDATE admin_facteurs SET essais = 0, essais_depuis = NULL, dernier_pas = NULL WHERE membre_id = ?', [$patron]);
$bon = $code((string) $secret);
[, $e] = $route('POST', '/admin/code/', ['code' => $bon, 'retour' => '/admin/systeme/']);
$ok($e !== null && $e->location === '/admin/systeme/' && Zone::valide($patron), 'bon code : administration ouverte, retour à la page demandée');
Zone::fermer();
$ok(DeuxFacteurs::verifier($patron, $bon) === 'refuse', 'même code rejoué : refusé (pas de rejeu)');
$ok(DeuxFacteurs::verifier($patron, $code((string) $secret, -1)) === 'refuse', 'code plus ancien que le dernier accepté : refusé');
FormGuard::clear('admin-code');
Db::run('UPDATE admin_facteurs SET essais = 0, essais_depuis = NULL WHERE membre_id = ?', [$patron]);
$ok(DeuxFacteurs::verifier($patron, $codesSecours[0]) === 'secours' && DeuxFacteurs::codesRestants($patron) === 9, 'code de secours accepté une fois (9 restants)');
$ok(DeuxFacteurs::verifier($patron, strtoupper(str_replace('-', ' ', $codesSecours[0]))) === 'refuse', 'code de secours déjà utilisé : refusé');
FormGuard::clear('admin-code');
Db::run('UPDATE admin_facteurs SET essais = 0, essais_depuis = NULL WHERE membre_id = ?', [$patron]);
$resultats = [];
for ($i = 0; $i < 5; $i++) {
    $resultats[] = DeuxFacteurs::verifier($patron, '123456');
    FormGuard::clear('admin-code');
}
$ok(!in_array('trop', $resultats, true) && DeuxFacteurs::verifier($patron, $code((string) $secret, 1)) === 'trop', 'cinq codes faux : le sixième, même bon, est refusé (délai par compte)');
[, $e] = $route('POST', '/admin/code/', ['code' => '111111']);
[$html] = $route('GET', '/admin/code/');
$ok(str_contains($html, e(DeuxFacteurs::TROP_ESSAIS)) && str_contains($html, 'aria-invalid="true"') && str_contains($html, 'aria-describedby="code-aide code-erreur"'), 'trop d\'essais : message relié au champ (aria-describedby, aria-invalid)');
Db::run('UPDATE admin_facteurs SET essais = 0, essais_depuis = NULL WHERE membre_id = ?', [$patron]);
FormGuard::clear('admin-code');
for ($i = 0; $i < 5; $i++) {
    DeuxFacteurs::verifier($patron, '123456');
    Db::run('UPDATE admin_facteurs SET essais = 0, essais_depuis = NULL WHERE membre_id = ?', [$patron]);
}
$ok(DeuxFacteurs::verifier($patron, $code((string) $secret, 1)) === 'trop', 'limite par IP : cinq essais faux de cette connexion, le suivant refusé');
FormGuard::clear('admin-code');
// Douze essais simultanés (processus séparés, même base) : le plafond de 5 tient (réservation par écriture conditionnelle).
Db::run('UPDATE admin_facteurs SET essais = 0, essais_depuis = NULL WHERE membre_id = ?', [$patron]);
$depart = sys_get_temp_dir() . '/admin-depart-' . bin2hex(random_bytes(4));
$procs = [];
for ($i = 0; $i < 12; $i++) {
    $procs[] = proc_open([PHP_BINARY, __DIR__ . '/admin-essai.php'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $tubes,
        null, ['APP_KEY' => $_ENV['APP_KEY'], 'DB_DSN' => $_ENV['DB_DSN'], 'ESSAI_DEPART' => $depart, 'ESSAI_COMPTE' => (string) $patron] + getenv());
    $sorties[$i] = $tubes;
}
usleep(300000);
touch($depart);
$reserves = '';
foreach ($procs as $i => $p) {
    $reserves .= stream_get_contents($sorties[$i][1]);
    fclose($sorties[$i][1]);
    fclose($sorties[$i][2]);
    proc_close($p);
}
@unlink($depart);
$ok(strlen($reserves) === 12 && substr_count($reserves, '1') === 5, 'douze essais simultanés : cinq réservés, sept refusés (' . $reserves . ')');
Db::run('UPDATE admin_facteurs SET essais = 0, essais_depuis = NULL WHERE membre_id = ?', [$patron]);
$ok(Garde::retour('/admin/e-mails/') === '/admin/e-mails/' && Garde::retour('//autre.exemple/') === null && Garde::retour('/admin/\\autre') === null
    && Garde::retour('/compte/') === null && Garde::retour('/admin/%2e%2e/compte/') === null && Garde::retour("/admin/\t/") === null && Garde::retour('https://autre.exemple/admin/') === null,
    'retour après le code : chemin local sous /admin/ seulement (ni //, ni barre inverse, ni .., ni contrôle, ni autre site)');

// ---------------------------------------------------------------- zone liée à la connexion
Zone::ouvrir($patron);
MembreAuth::changerMotDePasse($patron, $mdp, 'cinq chats sur le toit bleu');
$ok(!Zone::valide($patron), 'mot de passe changé : zone fermée, code redemandé');
Db::run('UPDATE membres SET password_hash = ? WHERE id = ?', [password_hash($mdp, PASSWORD_ARGON2ID), $patron]);
$ok($connecter('patron'), 'reconnexion');
Zone::ouvrir($patron);
MembreAuth::deconnexion();
$ok($connecter('patron') && !Zone::valide($patron), 'déconnexion puis reconnexion : zone fermée');
Zone::ouvrir($patron);
[, $e] = $route('POST', '/admin/sortir/');
$ok($e !== null && $e->location === '/' && !Zone::valide($patron) && MembreAuth::current() !== null, '« Sortir de l\'administration » : zone fermée, compte toujours connecté');
Zone::ouvrir($patron);

// ---------------------------------------------------------------- journal en ajout seul
$ligne = (int) Db::run('SELECT MAX(id) FROM admin_journal')->fetchColumn();
$refus = 0;
foreach (['UPDATE admin_journal SET action = ? WHERE id = ?' => ['acces.entree', $ligne], 'DELETE FROM admin_journal WHERE id = ?' => [$ligne]] as $sql => $p) {
    try {
        Db::run($sql, $p);
    } catch (PDOException) {
        $refus++;
    }
}
$ok($ligne > 0 && $refus === 2, 'journal : modification et suppression d\'une ligne récente refusées par la base');
Db::run('INSERT INTO admin_journal (cree_le, admin_id, action, resultat) VALUES (?, ?, ?, ?)', [date('Y-m-d H:i:s', time() - 400 * 86400), $patron, 'acces.entree', 'reussi']);
$ok(Journal::purger() === 1, 'journal : ligne de plus d\'un an purgée, les autres gardées');
$actions = Db::run('SELECT action FROM admin_journal')->fetchAll(PDO::FETCH_COLUMN);
$ok(in_array('acces.entree', $actions, true) && in_array('acces.code-refuse', $actions, true) && in_array('acces.trop-essais', $actions, true) && in_array('acces.secours', $actions, true)
    && in_array('securite.enrolement', $actions, true) && in_array('securite.mot-de-passe-refuse', $actions, true) && in_array('acces.sortie', $actions, true), 'journal : entrées, codes refusés, trop d\'essais, secours, enrôlement, sortie');
$tout = json_encode(Db::run('SELECT * FROM admin_journal')->fetchAll(), JSON_UNESCAPED_UNICODE);
$ok(!str_contains((string) $tout, '@exemple.org') && !str_contains((string) $tout, 'patron') && !str_contains((string) $tout, '203.0.113.7') && str_contains((string) $tout, '203.0.x.x'), 'journal : ni adresse, ni pseudo, IP masquée');
[$html] = $route('GET', '/admin/journal/?filtre=acces&periode=7');
$ok(str_contains($html, 'Entrée dans l&#039;administration') && str_contains($html, 'Code refusé') && str_contains($html, 'Aujourd&#039;hui') && str_contains($html, '<option value="acces" selected>') && str_contains($html, '<option value="7" selected>'), 'page Journal : filtre Accès, rangée du jour, tableau');
[$html] = $route('GET', '/admin/journal/?periode=tout&resultat=echec');
$ok(str_contains($html, 'Code refusé') && !str_contains($html, 'Entrée dans l&#039;administration'), 'page Journal : filtre sur le résultat (échecs seulement)');

// ---------------------------------------------------------------- e-mails : sorte, relance, retrait, plafond, compteurs
Db::run('DELETE FROM outbox');
$jeton = Jetons::emettre($tom, 'reinitialisation', 60);
App\Membre\MembreMails::reinitialisation('destinataire.long@exemple.org', $jeton);
$id = (int) Db::run('SELECT id FROM outbox ORDER BY id DESC LIMIT 1')->fetchColumn();
$l = Db::run('SELECT sorte, lien_jeton FROM outbox WHERE id = ?', [$id])->fetch();
$ok($l['sorte'] === 'reinitialisation' && $l['lien_jeton'] === hash('sha256', $jeton), 'file : sorte du message et empreinte du jeton de son lien (jamais le jeton)');
Db::run('UPDATE outbox SET failed_at = ?, attempts = 5, last_error = ? WHERE id = ?', [now(), 'réponse inattendue : 550 boîte inconnue destinataire.long@exemple.org (étape RCPT TO)', $id]);
[$html] = $route('GET', '/admin/e-mails/');
$ok(!str_contains($html, 'destinataire.long@exemple.org') && str_contains($html, "d\u{2022}\u{2022}\u{2022}@e\u{2022}\u{2022}\u{2022}.org") && str_contains($html, 'Lien de nouveau mot de passe') && !str_contains($html, $jeton),
    'page E-mails : adresse masquée partout (cause comprise), sorte affichée, ni corps ni jeton');
$ok(!preg_match('/[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\.[a-z]{2,}/', strip_tags(str_replace(['kinzo@kouzia.com'], '', $html))), 'page E-mails : aucune adresse entière (hors expéditeur du site)');
[, $e] = $route('POST', '/admin/e-mails/relancer/', ['id' => (string) $id]);
$ok(Db::run('SELECT failed_at FROM outbox WHERE id = ?', [$id])->fetchColumn() === null && Db::run('SELECT relance_le FROM outbox WHERE id = ?', [$id])->fetchColumn() !== null, 'relance : le message repart dans la file');
Db::run('UPDATE outbox SET failed_at = ? WHERE id = ?', [now(), $id]);
$ok(Outbox::relancer($id) === 'deja', 'relance : une seule fois par message');
$id2 = Outbox::queue('autre@exemple.org', 'Choisis un nouveau mot de passe', 'Lien', null, null, 0, 'reinitialisation', bin2hex(random_bytes(32)));
Db::run('UPDATE outbox SET failed_at = ? WHERE id = ?', [now(), $id2]);
$ok(Outbox::relancer($id2) === 'perime', 'relance : lien qui ne vaut plus (jeton inconnu ou utilisé) refusée');
$id3 = Outbox::queue('trois@exemple.org', 'Ton mot de passe a changé', 'Texte', null, null, 0, 'mot-de-passe-change');
Db::run('UPDATE outbox SET failed_at = ? WHERE id = ?', [now(), $id3]);
$doubles = [Outbox::relancer($id3), Outbox::relancer($id3)];
$ok($doubles === ['ok', 'deja'], 'relance : double clic, un seul effet');
[, $e] = $route('POST', '/admin/e-mails/retirer/', ['id' => (string) $id3]);
$ok((int) Db::run('SELECT COUNT(*) FROM outbox WHERE id = ?', [$id3])->fetchColumn() === 0, 'retrait : message effacé de la file');
[$html, $e] = $route('GET', '/admin/e-mails/retirer/?id=' . $id2);
$ok($e === null && str_contains($html, 'Retirer cet e-mail ?') && str_contains($html, 'action="/admin/e-mails/retirer/"'), 'retrait sans JavaScript : page de confirmation');
Db::run('UPDATE outbox SET failed_at = ? WHERE id = ?', [date('Y-m-d H:i:s', time() - 31 * 86400), $id2]);
Outbox::purgerAbandonnes();
$ok((int) Db::run('SELECT COUNT(*) FROM outbox WHERE id = ?', [$id2])->fetchColumn() === 0 && (int) Db::run('SELECT COUNT(*) FROM outbox WHERE id = ?', [$id])->fetchColumn() === 1, 'messages abandonnés depuis plus de 30 jours effacés, les autres gardés');
[, $e] = $route('POST', '/admin/e-mails/plafond/', ['plafond' => 'abc']);
[$html] = $route('GET', '/admin/e-mails/');
$ok(Outbox::plafond() === 50 && str_contains($html, 'Un nombre entier entre 1 et 1000.') && str_contains($html, 'aria-invalid="true"'), 'plafond : 50 par heure par défaut, saisie illisible refusée avec un message');
[, $e] = $route('POST', '/admin/e-mails/plafond/', ['plafond' => '2']);
$ok(Outbox::plafond() === 2, 'plafond réglé depuis l\'administration');

// Faux serveur SMTP local (capteur) : envoi réel par la file, plafond, compteurs, test de connexion, essai.
$journalSmtp = sys_get_temp_dir() . '/faux-smtp-' . bin2hex(random_bytes(4)) . '.log';
$smtp = proc_open([PHP_BINARY, __DIR__ . '/faux-smtp.php'], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $tubesSmtp, null, ['FAUX_SMTP_JOURNAL' => $journalSmtp] + getenv());
$port = is_resource($smtp) ? (int) trim((string) fgets($tubesSmtp[1])) : 0;
$ok($port > 0, 'faux serveur SMTP démarré sur 127.0.0.1 (port choisi par le système)');
$_ENV['MAIL_CATCHER'] = '127.0.0.1:' . $port;
Db::run('DELETE FROM outbox');
Db::run('DELETE FROM outbox_compteurs');
for ($i = 0; $i < 4; $i++) {
    Outbox::queue('membre' . $i . '@exemple.org', 'Récap', 'Texte', null, null, 0, 'recap-semaine');
}
$envoyes = Outbox::flush();
$ok($envoyes === 2 && Outbox::nombres()['attente'] === 2 && Outbox::compteurs()['heure'] === 2 && Outbox::compteurs()['aujourdhui'] === 2, 'plafond de 2 par heure : deux envoyés, deux attendent ; compteurs de l\'heure et du jour');
$ok(Outbox::flush() === 0 && count(array_filter(Alertes::lister($patron), static fn (array $a): bool => str_starts_with($a['texte'], 'Plafond'))) === 1, 'plafond atteint : rien de plus cette heure, alerte au tableau de bord');
$ok(count(file($journalSmtp) ?: []) === 2, 'faux serveur : deux messages reçus');
$ok(Mailer::mode() === 'capteur' && Mailer::check(Mailer::config()) === null, 'test de connexion : le capteur répond');
[, $e] = $route('POST', '/admin/e-mails/tester/');
[$html] = $route('GET', '/admin/e-mails/');
$ok(str_contains($html, 'Connexion réussie : le capteur répond.'), 'page E-mails : résultat du test dans la page');
Db::run('DELETE FROM outbox_compteurs');
FormGuard::clear('admin-essai');
[, $e] = $route('POST', '/admin/e-mails/essai/');
$ok(count(file($journalSmtp) ?: []) === 3, 'essai : un message part, vers l\'adresse du compte seulement');
[, $e] = $route('POST', '/admin/e-mails/essai/', ['to' => 'pirate@exemple.org']);
[$html] = $route('GET', '/admin/e-mails/');
$ok(count(file($journalSmtp) ?: []) === 3 && str_contains($html, 'Un essai par minute au plus'), 'essai : un par minute au plus ; aucune adresse saisie n\'est lue');
proc_terminate($smtp);
foreach ($tubesSmtp as $t) {
    fclose($t);
}
proc_close($smtp);
@unlink($journalSmtp);
$ok(str_starts_with(Mailer::check(['host' => '127.0.0.1', 'port' => $port, 'user' => '', 'password' => '', 'plain' => true]) ?? '', 'Port fermé'), 'serveur arrêté : « Port fermé ou serveur injoignable »');
$_ENV['MAIL_CATCHER'] = '';

// ---------------------------------------------------------------- envoi aligné sur l'ERP Kouzia
$_ENV['SMTP_HOST'] = 'smtp.exemple';
$_ENV['SMTP_USER'] = 'kinzo@exemple.org';
$_ENV['SMTP_PASS'] = 'secret-de-test';
$_ENV['SMTP_SECURE'] = 'false';
$c = Mailer::config();
$r = Mailer::resume();
$ok($c !== null && $c['port'] === 587 && $c['secure'] === false && $c['password'] === 'secret-de-test' && Mailer::mode() === 'smtp' && $r['chiffrement'] === 'STARTTLS obligatoire' && !in_array('secret-de-test', $r, true),
    'variables de l\'ERP : SMTP_PASS, SMTP_SECURE=false (STARTTLS, port 587 par défaut) ; mot de passe jamais dans le résumé affiché');
$_ENV['SMTP_SECURE'] = '';
$_ENV['SMTP_PASS'] = '';
$_ENV['SMTP_PASSWORD'] = 'ancien-nom';
$_ENV['SMTP_FROM'] = 'kinzo@exemple.org';
$c = Mailer::config();
$ok($c !== null && $c['port'] === 465 && !isset($c['secure']) && $c['password'] === 'ancien-nom' && $c['from'] === 'kinzo@exemple.org', 'ancien nom SMTP_PASSWORD gardé en repli ; SMTP_FROM pour l\'expéditeur ; 465 par défaut (SSL)');
$ok(str_starts_with(Mailer::cause('réponse inattendue : 535 5.7.8 refus (étape mot de passe)'), 'Le serveur refuse cet identifiant')
    && str_starts_with(Mailer::cause('réponse inattendue : 553 non autorisé (étape MAIL FROM)'), 'Le serveur refuse cet expéditeur')
    && str_starts_with(Mailer::cause('connexion impossible : refus', 465), 'Port fermé'), 'causes en clair reprises de l\'ERP : identifiant, expéditeur, port fermé');
foreach (['SMTP_HOST', 'SMTP_USER', 'SMTP_PASSWORD', 'SMTP_FROM'] as $v) {
    $_ENV[$v] = '';
}
$ok(Mailer::mode() === 'fichier', 'sans réglage en local : fichier (data/mail.log)');

// ---------------------------------------------------------------- tâche planifiée, alertes, résumé
$ok(Taches::lire() === null && count(array_filter(Alertes::lister(), static fn (array $a): bool => $a['texte'] === 'La tâche planifiée n\'est jamais passée sur ce serveur.')) === 1, 'alerte : tâche planifiée jamais passée');
Taches::enregistrer(['sauvegarde de la base' => ['ok' => true, 'compte' => 'rien à faire', 'duree' => 0.1], 'e-mails différés' => ['ok' => false, 'compte' => 'échec : refus pour alex@exemple.org depuis 198.51.100.4 jeton=abcdef0123456789abcdef', 'duree' => 0.2]], microtime(true) - 1, microtime(true));
$lu = Taches::lire();
$ok($lu !== null && $lu['taches']['sauvegarde de la base']['ok'] === true && $lu['taches']['e-mails différés']['ok'] === false && $lu['taches']['e-mails différés']['derniere_reussite'] === null
    && !str_contains((string) $lu['taches']['e-mails différés']['compte'], 'alex@exemple.org') && !str_contains((string) $lu['taches']['e-mails différés']['compte'], '198.51.100.4') && !str_contains((string) $lu['taches']['e-mails différés']['compte'], 'abcdef0123456789'),
    'compte rendu de la tâche planifiée : résultat de chaque tâche, dernière réussite, adresse, IP et jeton masqués');
$alertes = array_column(Alertes::lister(), 'texte');
$ok(in_array('Tâche « e-mails différés » en échec au dernier passage.', $alertes, true), 'alerte : tâche en échec au dernier passage');
[$html] = $route('GET', '/admin/systeme/');
$ok(str_contains($html, 'e-mails différés') && str_contains($html, 'Échec') && str_contains($html, 'class="kza-echec"') && str_contains($html, 'id="sauvegardes"'), 'page Système : tâches (échec en tête), sauvegardes');
Taches::enregistrer(['sauvegarde de la base' => ['ok' => true, 'compte' => 'ok', 'duree' => 0.1]], time() - 3600, time() - 3540);
$ok(in_array(true, array_map(static fn (string $t): bool => str_starts_with($t, 'La tâche planifiée n\'est pas passée depuis'), array_column(Alertes::lister(), 'texte')), true), 'alerte : tâche planifiée absente depuis plus de 30 minutes');
// Résumé : une fois par jour au plus, seulement s'il y a une alerte, sans donnée d'un membre.
Db::run('DELETE FROM outbox');
Resume::$dernier = null;
$compte1 = Resume::tache();
$ok(Resume::$dernier !== null && Resume::$dernier['to'] === 'patron@exemple.org' && str_contains(Resume::$dernier['text'], 'https://site.exemple/admin/') && !str_contains(Resume::$dernier['text'], 'tom@exemple.org')
    && (string) Db::run('SELECT sorte FROM outbox ORDER BY id DESC LIMIT 1')->fetchColumn() === 'resume-admin', 'résumé : envoyé à l\'administrateur, lien vers le tableau de bord');
$ok(str_starts_with(Resume::tache(), 'déjà envoyé') && (int) Db::run('SELECT COUNT(*) FROM outbox WHERE sorte = ?', ['resume-admin'])->fetchColumn() === 1, 'résumé : une fois par jour au plus');

// ---------------------------------------------------------------- DNS en lecture seule
Dns::$resolveur = static fn (string $nom): ?array => match ($nom) {
    'kouzia.com' => ['v=spf1 include:_spf.mail.hostinger.com ~all', 'google-site-verification=x'],
    'hostingermail2._domainkey.kouzia.com' => ['v=DKIM1; k=rsa; p=MIIB'],
    '_dmarc.kouzia.com' => [],
    default => [],
};
$d = Dns::verifier('kouzia.com');
$ok($d['spf'] === 'present' && $d['dkim'] === 'present' && $d['selecteur'] === 'hostingermail2' && $d['dmarc'] === 'absent' && Dns::dernier()['spf'] === 'present', 'DNS : SPF présent, DKIM trouvé sous son sélecteur, DMARC absent ; résultat gardé');
$ok((static function (): bool { try { Dns::verifier('kouzia.com; rm'); return false; } catch (InvalidArgumentException) { return true; } })(), 'DNS : nom de domaine invalide refusé');

// ---------------------------------------------------------------- masquage
$ok(Masque::email('alex@gmail.com') === "a\u{2022}\u{2022}\u{2022}@g\u{2022}\u{2022}\u{2022}.com" && Masque::ip('203.0.113.7') === '203.0.x.x' && !str_contains(Masque::texte('lien https://site.exemple/compte/confirmer/?jeton=0123456789abcdef0123'), '0123456789abcdef'),
    'masquage : adresse, IP et jeton');

// ---------------------------------------------------------------- remise à zéro (téléphone perdu)
DeuxFacteurs::remiseAZero($patron);
$ok(!DeuxFacteurs::active($patron) && DeuxFacteurs::codesRestants($patron) === 0 && in_array('securite.remise-a-zero', Db::run('SELECT action FROM admin_journal')->fetchAll(PDO::FETCH_COLUMN), true),
    'remise à zéro : second facteur et codes effacés, notée au journal');
[, $e] = $route('GET', '/admin/');
$ok($e !== null && $e->location === Garde::SECURITE, 'après la remise à zéro : nouvel enrôlement demandé');

// ---------------------------------------------------------------- confidentialité
ob_start();
App\Legal\LegalController::privacy();
$conf = (string) ob_get_clean();
$ok(str_contains($conf, 'Journal de l&#039;administration') || str_contains($conf, 'journal de l&#039;administration'), 'confidentialité : journal de l\'administration et sa durée');

@unlink($base);
@unlink($base . '-wal');
@unlink($base . '-shm');
@unlink($etatCron);
fwrite(STDOUT, PHP_EOL . ($echecs === 0 ? 'Administration : tous les cas passent.' : "$echecs cas en échec.") . PHP_EOL);
exit($echecs === 0 ? 0 : 1);
