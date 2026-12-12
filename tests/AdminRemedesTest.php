<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

/**
 * Tests des remèdes de la page Système (App\Admin\Remedes) sur une base SQLite temporaire, des images, des sauvegardes,
 * un journal PHP et un verrou propres au test : garde de chaque action (404 hors administrateur, 403 sans jeton, code
 * redemandé zone fermée), effet réel (sauvegarde faite et vérifiée, passage de la tâche planifiée sans ses tâches longues
 * et sous son verrou, fiches TMDB purgées, imports bloqués repris, e-mails relancés une fois, DNS relu, clés VAPID
 * créées et chiffrées, mandataires réglés avec la même prudence que TRUSTED_PROXIES, migrations après une sauvegarde),
 * résultat rendu dans la carte, formulaires POST sans JavaScript, limite de débit, journal sans aucune valeur.
 * php tests/AdminRemedesTest.php (code de sortie 1 si un cas échoue).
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
$dossier = sys_get_temp_dir() . '/admin-remedes-' . bin2hex(random_bytes(4));
mkdir($dossier, 0700, true);
$base = $dossier . '/base.sqlite';
$_ENV['APP_ENV'] = 'local';
$_ENV['APP_KEY'] = str_repeat('c3', 32); // clé de test, jamais une vraie clé
$_ENV['APP_URL'] = 'https://site.exemple';
$_ENV['DB_DSN'] = 'sqlite:' . $base;
$_ENV['IMAGES_DIR'] = $dossier . '/images'; // images du test, jamais data/images
$_ENV['BACKUP_DIR'] = $dossier . '/sauvegardes'; // sauvegardes du test, jamais data/sauvegardes
$_ENV['BACKUP_KEY'] = str_repeat('4d', 32); // clé de test
$_ENV['TRUSTED_PROXIES'] = '192.0.2.0/24'; // repli du .env
$_ENV['TMDB_API_READ'] = '';
$_ENV['TMDB_API_KEY'] = '';
foreach (['SMTP_HOST', 'SMTP_PORT', 'SMTP_SECURE', 'SMTP_USER', 'SMTP_PASS', 'SMTP_PASSWORD', 'SMTP_FROM', 'MAIL_FROM', 'MAIL_CATCHER', 'VAPID_PUBLIC_KEY', 'VAPID_PRIVATE_KEY'] as $v) {
    $_ENV[$v] = '';
}
require dirname(__DIR__) . '/app/bootstrap.php';
require __DIR__ . '/admin-zone.php';

use App\Admin\Dns;
use App\Admin\Planifiee;
use App\Admin\Reglages;
use App\Admin\Taches;
use App\Admin\Zone;
use App\Communaute\Moderation;
use App\Core\Csrf;
use App\Core\Db;
use App\Core\FormGuard;
use App\Core\HttpException;
use App\Core\Migrator;
use App\Core\Request;
use App\Membre\MembreAuth;
use App\Notifications\Vapid;
use App\Sauvegarde\Sauvegarde;

Migrator::run();
$router = require dirname(__DIR__) . '/app/routes.php';
Taches::$fichier = $dossier . '/cron-etat.json';
Planifiee::$verrou = $dossier . '/cron.lock';
ini_set('error_log', $dossier . '/php-errors.log');
Dns::$resolveur = static fn (string $nom): ?array => match ($nom) {
    'kouzia.com' => ['v=spf1 include:_spf.mail.hostinger.com ~all'],
    '_dmarc.kouzia.com' => ['v=DMARC1; p=none'],
    default => [],
};

$echecs = 0;
$ok = static function (bool $vrai, string $cas) use (&$echecs): void {
    fwrite(STDOUT, ($vrai ? 'ok     ' : 'ÉCHEC  ') . $cas . PHP_EOL);
    $echecs += $vrai ? 0 : 1;
};
Csrf::$onReject = static function (int $statut, string $message): void {
    throw new HttpException($statut, $message);
};
$router->notFound = static function (): void {
    throw new HttpException(404);
};
$_SERVER['HTTP_HOST'] = 'site.exemple';
$_SERVER['HTTP_ORIGIN'] = 'https://site.exemple';
$_SERVER['REMOTE_ADDR'] = '203.0.113.7';
$route = static function (string $methode, string $uri, array $champs = [], bool $jeton = true) use ($router): array {
    $_SERVER['REQUEST_METHOD'] = $methode;
    $_SERVER['REQUEST_URI'] = $uri;
    $_GET = [];
    $_POST = $methode === 'POST' ? $champs + ($jeton ? ['_csrf' => Csrf::token()] : []) : [];
    ob_start();
    try {
        $router->dispatch($methode, (string) parse_url($uri, PHP_URL_PATH));
        return [(string) ob_get_clean(), null];
    } catch (HttpException $e) {
        ob_end_clean();
        return ['', $e];
    }
};
/** Page Système après une action, et le contenu de la carte visée par l'ancre de la redirection. @return array{0: string, 1: string} */
$suivre = static function (?HttpException $e) use ($route): array {
    if ($e === null || $e->location === null) {
        return ['', ''];
    }
    [$html] = $route('GET', (string) parse_url($e->location, PHP_URL_PATH));
    $ancre = (string) parse_url($e->location, PHP_URL_FRAGMENT);
    preg_match('#<li class="kza-tuile[^"]*" id="' . preg_quote($ancre, '#') . '">(.*?)</li>#s', $html, $m);
    return [$html, $m[1] ?? ''];
};
$journal = static fn (string $action): array => Db::run('SELECT * FROM admin_journal WHERE action = ? ORDER BY id', [$action])->fetchAll();
$sauvegardes = static fn (): array => glob($_ENV['BACKUP_DIR'] . '/*') ?: [];
// Le résumé des alertes a déjà été envoyé aujourd'hui : un passage de la tâche planifiée ne met rien en file d'envoi.
Reglages::ecrire('resume_envoye_le', now());

$mdp = 'quatre chats sur le toit';
$creer = static function (string $pseudo) use ($mdp): int {
    return Db::insert('INSERT INTO membres (email, pseudo, age_confirme_le, password_hash, confirme_le, cree_le, derniere_connexion, visibilite) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
        [$pseudo . '.secret@exemple.org', $pseudo, now(), password_hash($mdp, PASSWORD_ARGON2ID), now(), now(), now(), 'amis']);
};
$patron = $creer('patron');
$tom = $creer('tom');
$connecter = static function (string $pseudo) use ($mdp): bool {
    FormGuard::clear('membre-connexion');
    return MembreAuth::connexion($pseudo . '.secret@exemple.org', $mdp) === 'ok';
};

$actions = ['sauvegarder', 'verifier', 'lancer', 'tmdb', 'imports', 'relancer', 'dns', 'cles', 'mandataires', 'migrations'];
$tous = static function (int $attendu, bool $jeton = true) use ($route, $actions): array {
    $refus = [];
    foreach ($actions as $a) {
        [, $e] = $route('POST', '/admin/systeme/' . $a . '/', ['cloudflare' => '1'], $jeton);
        if ($e === null || $e->status !== $attendu) {
            $refus[] = $a . ' ' . ($e?->status ?? 200);
        }
    }
    return $refus;
};

// ---------------------------------------------------------------- garde
$ok($tous(404) === [], 'visiteur : 404 sur chaque action de Système (rien ne dit qu\'elle existe)');
$ok($connecter('tom') && $tous(404) === [], 'membre sans le rôle : 404 partout, même avec un jeton valide');
MembreAuth::deconnexion();
$ok(Moderation::poserAdmin('patron', true) && $connecter('patron') && ouvrir_zone_admin($patron, $mdp), 'administrateur connecté, zone ouverte');
$ok($tous(403, false) === [] && $sauvegardes() === [] && Reglages::lire('vapid_public') === null, 'sans jeton : 403 partout, aucun effet');
Zone::fermer();
[, $e] = $route('POST', '/admin/systeme/sauvegarder/');
$ok($e !== null && str_starts_with((string) $e->location, '/admin/code/') && $sauvegardes() === [], 'zone fermée : renvoi vers le code, aucune sauvegarde');
Zone::ouvrir($patron);
foreach ($actions as $a) {
    [, $e] = $route('GET', '/admin/systeme/' . $a . '/');
    $get[$a] = $e !== null && $e->location === '/admin/systeme/';
}
$ok(!in_array(false, $get, true), 'GET d\'une action : retour à Système, rien de fait');

// ---------------------------------------------------------------- sauvegardes
[$html] = $route('GET', '/admin/systeme/');
$ok(preg_match('#<form class="kza-remede__form" method="post" action="/admin/systeme/sauvegarder/"><input type="hidden" name="_csrf"#', $html) === 1 && str_contains($html, 'Sauvegarder maintenant'),
    'aucune sauvegarde : « Sauvegarder maintenant », formulaire POST avec jeton (sans JavaScript)');
[, $e] = $route('POST', '/admin/systeme/sauvegarder/');
[$html, $carte] = $suivre($e);
$s = Sauvegarde::depuisConfig();
$v = $s->derniereVerification();
$ok(count($s->lister()) === 1 && $s->estChiffree() && $v !== null && $v['ok'] === true && $e->location === '/admin/systeme/#sauvegardes', 'sauvegarde faite, chiffrée et vérifiée');
$ok(str_contains($carte, 'kza-remede__resultat') && str_contains($carte, 'Sauvegarde faite') && str_contains($carte, 'et vérifiée') && !str_contains($carte, 'Sauvegarder maintenant'),
    'résultat dans la carte des sauvegardes, plus de remède (tuile au vert)');
$j = $journal('systeme.sauvegarde');
$ok(count($j) === 1 && $j[0]['resultat'] === 'reussi' && (int) $j[0]['admin_id'] === $patron && $j[0]['ip'] === '203.0.x.x', 'journal : sauvegarde à la main, réussie, IP masquée');
[, $e] = $route('POST', '/admin/systeme/verifier/');
[, $carte] = $suivre($e);
$ok(str_contains($carte, 'vérifiée : valide') && count($journal('systeme.verification')) === 1, 'vérifier : la plus récente, résultat dans la carte, noté au journal');
FormGuard::clear('admin-systeme-verifier');
for ($i = 0; $i < 6; $i++) {
    [, $e] = $route('POST', '/admin/systeme/verifier/');
}
[, $carte] = $suivre($e);
$ok(count($journal('systeme.verification')) === 6 && str_contains($carte, 'Déjà lancé plusieurs fois'), 'limite de débit : 5 vérifications par quart d\'heure, la sixième attend (rien de fait)');
FormGuard::clear('admin-systeme-verifier');

// ---------------------------------------------------------------- tâche planifiée
[$html] = $route('GET', '/admin/systeme/');
$ok(str_contains($html, 'action="/admin/systeme/lancer/"') && str_contains($html, 'Tâches Cron'), 'tâche jamais passée : « Lancer maintenant » et la ligne qui dit quoi régler');
[, $e] = $route('POST', '/admin/systeme/lancer/');
[$html, $carte] = $suivre($e);
$etat = Taches::lire();
$ok($etat !== null && $etat['a_la_main'] === true && $etat['planifiee'] === null && isset($etat['taches']['limites de débit']) && !isset($etat['taches']['fiches TMDB rafraîchies']) && !isset($etat['taches']['listes par genre']),
    'lancer : tâches courtes passées, longues laissées à la tâche planifiée, passage planifié toujours absent');
$ok(str_contains($carte, 'tâches réussies') && str_contains($carte, 'longues laissées') && str_contains($carte, 'Jamais passée') && str_contains($carte, 'Lancée à la main'),
    'résultat dans la carte ; la tuile reste en attention tant que la tâche de l\'hébergeur ne passe pas');
$j = $journal('systeme.tache');
$ok(count($j) === 1 && str_contains((string) $j[0]['cause'], 'laissées'), 'journal : passage à la main, nombres seulement');
$verrou = fopen(Planifiee::$verrou, 'c');
flock($verrou, LOCK_EX);
$avant = (string) file_get_contents(Taches::$fichier);
[, $e] = $route('POST', '/admin/systeme/lancer/');
[, $carte] = $suivre($e);
flock($verrou, LOCK_UN);
fclose($verrou);
$ok(str_contains($carte, 'déjà en cours') && (string) file_get_contents(Taches::$fichier) === $avant, 'verrou pris par un autre passage : rien de lancé, dit dans la carte');
$r = Planifiee::lancer(true, 0.0, ['a' => [static fn (): string => 'fait', false], 'b' => [static fn (): string => 'fait', false], 'c' => [static fn (): string => 'long', true]]);
$ok($r['faites'] === 1 && $r['laissees'] === 2, 'budget de secondes atteint : la première tâche passe, aucune ne démarre après, les longues jamais');
$r = Planifiee::lancer(false, 0.0, ['a' => [static fn (): string => 'fait', false], 'c' => [static fn (): string => 'long', true]]);
$etat = Taches::lire();
$ok($r['faites'] === 2 && $etat['planifiee'] !== null && $etat['a_la_main'] === false, 'tâche de l\'hébergeur : toutes les tâches, date du passage planifié gardée');

// ---------------------------------------------------------------- TMDB
Db::run('INSERT INTO oeuvres (media, tmdb_id, type, titre, recupere_le) VALUES (?, ?, ?, ?, ?)', ['film', 9, 'film', 'Vieille fiche', date('Y-m-d H:i:s', time() - 200 * 86400)]);
[$html] = $route('GET', '/admin/systeme/');
$ok(str_contains($html, 'action="/admin/systeme/tmdb/"'), 'fiche au-delà de 180 jours : « Rafraîchir maintenant »');
[, $e] = $route('POST', '/admin/systeme/tmdb/');
[, $carte] = $suivre($e);
$ok((int) Db::run('SELECT COUNT(*) FROM oeuvres WHERE tmdb_id = 9')->fetchColumn() === 0 && str_contains($carte, 'supprimée') && !str_contains($carte, 'action="/admin/systeme/tmdb/"')
    && count($journal('systeme.tmdb')) === 1, 'rafraîchir : lot borné (TMDB absent ici), fiche trop vieille purgée, tuile revenue au vert');

// ---------------------------------------------------------------- imports
Db::run('INSERT INTO imports (membre_id, source, fichiers, etat, nb_lignes, nb_titres, verrou_le, cree_le, maj_le, fini_le) VALUES (?, ?, ?, ?, 0, 0, ?, ?, ?, NULL)',
    [$tom, 'tvtime', 'export.csv', 'en_cours', date('Y-m-d H:i:s', time() - 3600), now(), now()]);
[$html] = $route('GET', '/admin/systeme/');
$ok(str_contains($html, 'action="/admin/systeme/imports/"'), 'import bloqué : « Reprendre »');
[, $e] = $route('POST', '/admin/systeme/imports/');
[, $carte] = $suivre($e);
$ok(Db::run('SELECT COUNT(*) FROM imports WHERE verrou_le IS NOT NULL')->fetchColumn() == 0 && str_contains($carte, 'repris') && $journal('systeme.imports')[0]['cause'] === '1 repris sur 1, 0 lignes',
    'reprendre : verrou rendu, import avancé, noté au journal');

// ---------------------------------------------------------------- e-mails abandonnés
$message = static fn (?string $relance): int => Db::insert('INSERT INTO outbox (to_email, subject, body_text, send_after, attempts, failed_at, created_at, sorte, relance_le) VALUES (?, ?, ?, ?, 5, ?, ?, ?, ?)',
    ['lea.secret@exemple.org', 'Objet', 'Corps', now(), now(), now(), 'confirmation', $relance]);
$m1 = $message(null);
$m2 = $message(now());
[$html] = $route('GET', '/admin/systeme/');
$ok(str_contains($html, 'action="/admin/systeme/relancer/"'), 'e-mails abandonnés relançables : « Relancer »');
[, $e] = $route('POST', '/admin/systeme/relancer/');
[, $carte] = $suivre($e);
$l1 = Db::run('SELECT failed_at, relance_le FROM outbox WHERE id = ?', [$m1])->fetch();
$l2 = Db::run('SELECT failed_at FROM outbox WHERE id = ?', [$m2])->fetch();
$ok($l1['failed_at'] === null && $l1['relance_le'] !== null && $l2['failed_at'] !== null && str_contains($carte, '1 relancé') && str_contains($carte, '1 déjà relancé'),
    'relancer : une fois par message (le déjà relancé reste abandonné), résultat dans la carte');
$ok(array_column($journal('emails.relance'), 'resultat') === ['reussi', 'echec'] && !str_contains((string) json_encode($journal('emails.relance')), 'lea.secret'), 'journal : une ligne par message, numéro seulement');
Db::run('DELETE FROM outbox');

// ---------------------------------------------------------------- DNS
[, $e] = $route('POST', '/admin/systeme/dns/');
[, $carte] = $suivre($e);
$ok(Dns::dernier() !== null && Dns::dernier()['spf'] === 'present' && str_contains($carte, 'SPF présent') && $journal('systeme.dns') !== [], 'vérifier le DNS : relu, résultat dans la carte, noté au journal');

// ---------------------------------------------------------------- clés des notifications
Vapid::oublier();
[$html] = $route('GET', '/admin/systeme/');
$ok(!Vapid::disponible() && str_contains($html, 'action="/admin/systeme/cles/"'), 'sans clés : « Créer les clés »');
[, $e] = $route('POST', '/admin/systeme/cles/');
[$html, $carte] = $suivre($e);
$public = Reglages::lire('vapid_public');
$scelle = Reglages::lire('vapid_prive');
$paire = Reglages::vapid();
$ok($public !== null && $scelle !== null && str_starts_with($scelle, 'x1:') && $paire !== null && !str_contains($scelle, $paire['prive']) && strlen((string) Vapid::deb64($paire['prive'])) === 32,
    'clés créées : publique en clair, privée chiffrée (sous-clé « vapid »), jamais en clair en base');
$ok(Vapid::disponible() && Vapid::clePublique() === $public && str_contains(Vapid::entete('https://push.exemple/abc'), 'k=' . $public), 'l\'envoi des notifications lit la paire de la base (en-tête VAPID)');
$ok(!str_contains($html, $paire['prive']) && !str_contains($html, $scelle) && str_contains($carte, 'Clés créées') && !str_contains($carte, 'action="/admin/systeme/cles/"'), 'clé privée absente du HTML, tuile au vert');
$j = $journal('systeme.cles');
$ok(count($j) === 1 && $j[0]['cause'] === null && !str_contains((string) json_encode($j), $public), 'journal : création notée, sans valeur');
[, $e] = $route('POST', '/admin/systeme/cles/');
$ok(Reglages::lire('vapid_public') === $public && str_contains($suivre($e)[1], 'déjà en service'), 'clés en service : jamais remplacées');
$env = Vapid::generer();
$_ENV['VAPID_PUBLIC_KEY'] = $env['public'];
$_ENV['VAPID_PRIVATE_KEY'] = $env['prive'];
Vapid::oublier();
$ok(Vapid::clePublique() === $public, 'base et .env : la base prime');
Reglages::effacer('vapid_public');
Reglages::effacer('vapid_prive');
Vapid::oublier();
$ok(Vapid::clePublique() === $env['public'], 'rien en base : repli sur le .env');
Reglages::ecrire('vapid_public', (string) $public);
Reglages::ecrire('vapid_prive', substr((string) $scelle, 0, -6) . (str_ends_with((string) $scelle, 'AAAA==') ? 'BBBB==' : 'AAAA=='));
Vapid::oublier();
$ok(Reglages::vapid() === null && Vapid::clePublique() === $env['public'], 'clé privée illisible (valeur altérée, autre APP_KEY) : repli sur le .env');
Reglages::effacer('vapid_public');
Reglages::effacer('vapid_prive');
$_ENV['VAPID_PUBLIC_KEY'] = '';
$_ENV['VAPID_PRIVATE_KEY'] = '';
Vapid::oublier();

// ---------------------------------------------------------------- mandataires
Request::declarer(null);
$_SERVER['REMOTE_ADDR'] = '173.245.48.5';
$_SERVER['HTTP_CF_CONNECTING_IP'] = '198.51.100.7';
$ok(Request::ip() === '173.245.48.5' && Request::diagnostic()['origine'] === 'env', 'Cloudflare non déclaré (.env : une autre plage) : l\'adresse de Cloudflare est retenue');
[$html] = $route('GET', '/admin/systeme/');
$ok(str_contains($html, 'Déclarer Cloudflare') && str_contains($html, 'name="plages" value="192.0.2.0/24"'), '« Déclarer Cloudflare » garde les plages déjà déclarées');
[, $e] = $route('POST', '/admin/systeme/mandataires/', ['cloudflare' => '1', 'plages' => '192.0.2.0/24']);
[, $carte] = $suivre($e);
$ok(Reglages::mandataires() === 'cloudflare,192.0.2.0/24' && Request::ip() === '198.51.100.7' && Request::diagnostic()['origine'] === 'administration' && str_contains($carte, 'Cloudflare et 1 plage'),
    'Cloudflare déclaré depuis l\'administration : adresse du visiteur retenue, résultat dans la carte');
$_SERVER['REMOTE_ADDR'] = '203.0.113.50';
Request::declarer(null);
$ok(Request::ip() === '203.0.113.50', 'connexion hors des plages avec un en-tête de Cloudflare : en-tête ignoré');
$_SERVER['REMOTE_ADDR'] = '203.0.113.7';
unset($_SERVER['HTTP_CF_CONNECTING_IP']);
foreach (['0.0.0.0/0', '::/0', '198.0.0.0/4', 'pas-une-ip', '192.0.2.1/33', '<script>'] as $mauvais) {
    [, $e] = $route('POST', '/admin/systeme/mandataires/', ['plages' => $mauvais]);
    $refuses[$mauvais] = Reglages::mandataires() === 'cloudflare,192.0.2.0/24';
}
[$html, $carte] = $suivre($e);
$ok(!in_array(false, $refuses, true), 'plage trop large ou illisible : refusée, réglage inchangé');
[, $e] = $route('POST', '/admin/systeme/mandataires/', ['plages' => '198.0.0.0/4']);
[$html, $carte] = $suivre($e);
$ok(str_contains($html, 'aria-invalid="true" aria-describedby="m-plages-erreur"') && str_contains($html, '<details class="adm-depliant" open>') && str_contains($carte, 'Plage refusée'),
    'refus : erreur reliée au champ, détails ouverts, dit dans la carte');
[, $e] = $route('POST', '/admin/systeme/mandataires/', ['effacer' => '1']);
Request::declarer(null);
$ok(Reglages::mandataires() === null && Request::diagnostic()['origine'] === 'env' && Request::declarees()['autres'] === ['192.0.2.0/24'], 'revenir au .env : réglage effacé, .env repris');
$j = (string) json_encode($journal('systeme.mandataires'), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
$ok(!str_contains($j, '192.0.2') && !str_contains($j, '198.0.0.0') && str_contains($j, 'saisie refusée') && str_contains($j, 'retour au .env'), 'journal : sans aucune plage, nombres seulement');
FormGuard::clear('admin-systeme-mandataires');

// ---------------------------------------------------------------- migrations
Db::pdo()->exec('DROP TABLE envoi_reglages');
Db::run('DELETE FROM schema_migrations WHERE name = ?', ['610_reglages_envoi.sql']);
[$html] = $route('GET', '/admin/systeme/');
$ok(str_contains($html, 'action="/admin/systeme/migrations/"'), 'migration en attente : « Appliquer les migrations »');
$avant = count(Sauvegarde::depuisConfig()->lister());
[, $e] = $route('POST', '/admin/systeme/migrations/');
[, $carte] = $suivre($e);
$noms = array_column(Sauvegarde::depuisConfig()->lister(), 'type');
$ok(count(Sauvegarde::depuisConfig()->lister()) === $avant + 1 && in_array('avant-migration', $noms, true) && Db::run('SELECT COUNT(*) FROM schema_migrations WHERE name = ?', ['610_reglages_envoi.sql'])->fetchColumn() == 1
    && str_contains($carte, '1 migration appliquée'), 'migrations : sauvegarde de sécurité d\'abord, puis appliquées, résultat dans la carte');

// ---------------------------------------------------------------- page sans avertissement de PHP
[$html] = $route('GET', '/admin/systeme/');
$log = is_file($dossier . '/php-errors.log') ? (string) file_get_contents($dossier . '/php-errors.log') : '';
$ok(!str_contains($html, 'Warning') && !str_contains($log, 'Undefined') && !str_contains($log, 'PHP Warning'), 'page Système : aucun avertissement de PHP (variable ou clé manquante)');

// ---------------------------------------------------------------- journal sans valeur
$tout = (string) json_encode(Db::run('SELECT * FROM admin_journal')->fetchAll(), JSON_UNESCAPED_UNICODE);
$ok(!str_contains($tout, '@exemple.org') && !str_contains($tout, (string) $public) && !str_contains($tout, '198.51.100.7') && !str_contains($tout, $_ENV['BACKUP_KEY']), 'journal : ni adresse, ni clé, ni IP en clair');
[$html] = $route('GET', '/admin/journal/?filtre=systeme');
$ok(str_contains($html, 'Sauvegarde faite à la main') && str_contains($html, 'Clés des notifications créées') && !str_contains($html, 'Entrée dans l&#039;administration'), 'journal filtré sur Système');

MembreAuth::deconnexion();
Db::run('DELETE FROM outbox');
Sauvegarde::supprimerDossier($dossier . '/sauvegardes');
foreach (glob($dossier . '/*') ?: [] as $f) {
    is_file($f) && @unlink($f);
}
fwrite(STDOUT, PHP_EOL . ($echecs === 0 ? 'Remèdes de Système : tous les cas passent.' : "$echecs cas en échec.") . PHP_EOL);
exit($echecs === 0 ? 0 : 1);
