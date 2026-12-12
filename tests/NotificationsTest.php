<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

/**
 * Tests de l'appli installable et des notifications de nouveaux épisodes (fin de F25), sur une base SQLite temporaire,
 * avec une fausse source TMDB et un faux service de push local (tests/faux-push.php) : aucun appel réseau réel.
 * php tests/NotificationsTest.php (code de sortie 1 si un cas échoue).
 * Couvre : jeton VAPID ES256 vérifiable par la clé publique (R||S reconverti en DER), clés absentes, mal formées ou qui
 * ne forment pas une paire (fonction absente), liste blanche des services de push, clés du navigateur, abonnement
 * (CSRF, origine, plafond par compte, appareil repris par un autre compte), plage horaire, une notification par jour au
 * plus, membre sans appareil (rien), jour sans sortie, texte groupé ou d'une série, 404 et 410 qui suppriment, échecs
 * plafonnés, en-têtes d'envoi (TTL jusqu'à minuit, Urgency, Topic, corps vide) par un vrai envoi HTTP au faux service,
 * /notifications/dernieres/ en no-store et réservée à l'appareil abonné, manifeste, service worker (fichiers gardés,
 * aucune page de compte), page « Pas de réseau » sans session, réglages, export et suppression du compte,
 * déconnexion avec Clear-Site-Data (session fermée, reconnexion possible).
 */

// PHP sous Windows charge souvent openssl à la demande : relance une fois avec l'extension.
if (!extension_loaded('openssl')) {
    if (getenv('KINZO_TEST_OPENSSL') === false && function_exists('passthru')) {
        putenv('KINZO_TEST_OPENSSL=1');
        passthru(escapeshellarg(PHP_BINARY) . ' -d extension=openssl ' . escapeshellarg(__FILE__), $code);
        exit($code);
    }
    fwrite(STDOUT, 'ÉCHEC  extension openssl de PHP absente : notifications non testables.' . PHP_EOL);
    exit(1);
}

ob_start(); // session et en-têtes en ligne de commande
$base = sys_get_temp_dir() . '/notifications-test-' . bin2hex(random_bytes(4)) . '.sqlite';
$_ENV['APP_ENV'] = 'local';
$_ENV['APP_KEY'] = str_repeat('ab', 32); // clé de test, jamais une vraie clé
$_ENV['APP_URL'] = 'https://site.exemple';
$_ENV['DB_DSN'] = 'sqlite:' . $base;
$_ENV['IMAGES_DIR'] = $base . '-images'; // images du test (marque de panne de TMDB comprise), jamais data/images
$_ENV['TMDB_API_READ'] = '';
$_ENV['TMDB_API_KEY'] = '';
$_ENV['MAIL_CATCHER'] = '';
$_ENV['VAPID_PUBLIC_KEY'] = '';
$_ENV['VAPID_PRIVATE_KEY'] = '';
require dirname(__DIR__) . '/app/bootstrap.php';

use App\Calendrier\Calendrier;
use App\Core\Csrf;
use App\Core\Db;
use App\Core\HttpException;
use App\Core\Migrator;
use App\Core\View;
use App\Membre\MembreAuth;
use App\Membre\MembreController;
use App\Notifications\Abonnements;
use App\Notifications\Appli;
use App\Notifications\Episodes;
use App\Notifications\NotificationsController as N;
use App\Notifications\Push;
use App\Notifications\Vapid;
use App\Oeuvres\Catalogue;
use App\Oeuvres\Source;

Migrator::run();
(require ROOT . '/app/Notifications/routes.php')(new App\Core\Router()); // export du compte

/** Fausse source. Lundi 7 décembre 2026 : 100 Série Hebdo S02 É02 (É03 le 14) ; 200 Série Binge, saison 3 entière le 7. */
final class SourceNotifications implements Source
{
    public function collection(int $id): ?array
    {
        return null;
    }

    public function decouvrir(string $media, array $filtres): array
    {
        return ['page' => 1, 'total_pages' => 0, 'results' => []];
    }

    public function recherche(string $texte, string $type, int $page): array
    {
        return ['page' => 1, 'total_pages' => 0, 'results' => []];
    }

    public function tendances(string $media): array
    {
        return ['results' => []];
    }

    public function recommandations(string $media, int $id): array
    {
        return ['results' => []];
    }

    public function connus(string $media): array
    {
        return ['results' => []];
    }

    public function film(int $id): ?array
    {
        return null;
    }

    public function serie(int $id): ?array
    {
        $s = static fn (int $n, ?string $date, int $nb): array => ['season_number' => $n, 'name' => 'Saison ' . $n, 'air_date' => $date, 'episode_count' => $nb];
        [$nom, $saisons] = match ($id) {
            100 => ['Série Hebdo', [$s(1, '2025-01-10', 1), $s(2, '2026-11-30', 4)]],
            200 => ["Série Binge\r\nBcc: pirate@exemple.org", [$s(1, '2024-01-01', 1), $s(2, '2025-01-01', 1), $s(3, '2026-12-07', 8)]],
            default => [null, []],
        };
        if ($nom === null) {
            return null;
        }
        return ['id' => $id, 'name' => $nom, 'original_name' => $nom, 'first_air_date' => '2024-01-01', 'status' => 'Returning Series',
            'genres' => [['id' => 18, 'name' => 'Drame']], 'original_language' => 'fr', 'episode_run_time' => [40], 'poster_path' => '/s' . $id . '.jpg', 'seasons' => $saisons];
    }

    public function saison(int $serie, int $numero): ?array
    {
        $ep = static fn (int $n, ?string $date): array => ['episode_number' => $n, 'name' => 'Titre secret ' . $n, 'overview' => 'Résumé secret.', 'runtime' => 40, 'air_date' => $date];
        $episodes = match ($serie . ':' . $numero) {
            '100:1' => [$ep(1, '2025-01-10')],
            '100:2' => [$ep(1, '2026-11-30'), $ep(2, '2026-12-07'), $ep(3, '2026-12-14'), $ep(4, null)],
            '200:1', '200:2' => [$ep(1, '2024-01-01')],
            '200:3' => array_map(static fn (int $n): array => $ep($n, '2026-12-07'), range(1, 8)),
            default => null,
        };
        return $episodes === null ? null : ['name' => 'Saison ' . $numero, 'episodes' => $episodes];
    }

    public function image(string $chemin, string $taille): ?string
    {
        return null;
    }
}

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
Catalogue::$source = new SourceNotifications();
Csrf::$onReject = static function (int $statut, string $message): void {
    throw new HttpException($statut, $message);
};
$paris = new DateTimeZone('Europe/Paris');
$horloge = static function (string $instant) use ($paris): void {
    Calendrier::$maintenant = new DateTimeImmutable($instant, $paris);
};
$horloge('2026-12-07 10:00');
$_SERVER['HTTP_HOST'] = 'site.exemple';
$_SERVER['HTTP_ORIGIN'] = 'https://site.exemple';
$_SERVER['HTTP_USER_AGENT'] = 'Mozilla/5.0 (Linux; Android 14; Pixel 8) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Mobile Safari/537.36';

// ---------------------------------------------------------------- clés VAPID et jeton
$ok(!Vapid::disponible() && Vapid::clePublique() === null, 'sans clés VAPID : fonction absente, aucune clé publique');
$cles = Vapid::generer();
$autre = Vapid::generer();
$_ENV['VAPID_PUBLIC_KEY'] = $cles['public'];
$_ENV['VAPID_PRIVATE_KEY'] = $autre['prive'];
Vapid::oublier();
$ok(!Vapid::disponible(), 'clés qui ne forment pas une paire : fonction absente');
$_ENV['VAPID_PRIVATE_KEY'] = $cles['prive'] . '=';
Vapid::oublier();
$ok(!Vapid::disponible(), 'clé privée mal formée (remplissage, base64 non strict) : fonction absente');
$_ENV['VAPID_PRIVATE_KEY'] = $cles['prive'];
Vapid::oublier();
$ok(Vapid::disponible() && Vapid::clePublique() === $cles['public'], 'paire valide : fonction disponible, clé publique servie');

$instant = 1796630400; // 2026-12-07 10:00 UTC
$jeton = Vapid::jeton('https://fcm.googleapis.com/fcm/send/abc', $instant);
$parties = explode('.', $jeton);
$entete = json_decode((string) Vapid::deb64($parties[0]), true);
$charge = json_decode((string) Vapid::deb64($parties[1] ?? ''), true);
$brut = Vapid::deb64($parties[2] ?? '');
$public = openssl_pkey_get_public(Vapid::pemPublic((string) Vapid::deb64($cles['public'])));
$ok(count($parties) === 3 && $entete === ['typ' => 'JWT', 'alg' => 'ES256'], 'jeton : trois parties, en-tête ES256');
$ok(is_array($charge) && $charge['aud'] === 'https://fcm.googleapis.com' && $charge['exp'] === $instant + 43200 && $charge['sub'] === 'mailto:kinzo@kouzia.com', 'jeton : origine du service, expiration à 12 h, contact');
$ok($brut !== null && strlen($brut) === 64 && openssl_verify($parties[0] . '.' . $parties[1], Vapid::brutVersDer($brut), $public, OPENSSL_ALGO_SHA256) === 1, 'jeton : signature R||S de 64 octets, vérifiée par la clé publique après reconversion en DER');
$ok(openssl_verify($parties[0] . '.' . $parties[1] . 'x', Vapid::brutVersDer($brut), $public, OPENSSL_ALGO_SHA256) === 0, 'jeton : une charge modifiée ne se vérifie plus');
$toutes = true;
for ($i = 0; $i < 40; $i++) {
    $p = explode('.', Vapid::jeton('https://updates.push.services.mozilla.com/wpush/v2/x'));
    $toutes = $toutes && openssl_verify($p[0] . '.' . $p[1], Vapid::brutVersDer((string) Vapid::deb64($p[2])), $public, OPENSSL_ALGO_SHA256) === 1;
}
$ok($toutes, 'jeton : 40 signatures (R ou S à zéros de tête compris) toutes vérifiées');
$ok(str_starts_with(Vapid::entete('https://web.push.apple.com/abc'), 'vapid t=') && str_ends_with(Vapid::entete('https://web.push.apple.com/abc'), ', k=' . $cles['public']), 'en-tête Authorization : « vapid t=…, k=… »');

// ---------------------------------------------------------------- liste blanche et clés du navigateur
$acceptes = ['https://fcm.googleapis.com/fcm/send/abc:def', 'https://updates.push.services.mozilla.com/wpush/v2/gAAAA', 'https://web.push.apple.com/QGx', 'https://wns2-par02p.notify.windows.com/w/?token=AbC'];
$refuses = ['http://fcm.googleapis.com/fcm/send/abc', 'https://fcm.googleapis.com.pirate.exemple/x', 'https://pirate.exemple/fcm.googleapis.com', 'https://user@fcm.googleapis.com/x',
    'https://fcm.googleapis.com:8443/x', 'https://notify.windows.com/x', 'https://127.0.0.1/x', 'https://fcm.googleapis.com', "https://fcm.googleapis.com/x\r\nX: y", 'https://fcm.googleapis.com/' . str_repeat('a', 2100), 'javascript:alert(1)'];
$ok(array_filter($acceptes, [Abonnements::class, 'hoteAccepte']) === $acceptes, 'liste blanche : Google, Mozilla, Apple, Microsoft acceptés');
$ok(array_filter($refuses, [Abonnements::class, 'hoteAccepte']) === [], 'liste blanche : HTTP, autre hôte, faux sous-domaine, identifiant, port, IP, sans chemin, retour à la ligne, trop long refusés');
$p256dh = Vapid::b64("\x04" . random_bytes(64));
$auth = Vapid::b64(random_bytes(16));
$abo = static fn (string $endpoint, ?string $a = null): array => ['endpoint' => $endpoint, 'p256dh' => $p256dh, 'auth' => $a ?? $auth];
// Clés refusées écrites octet par octet : 65 octets tirés au hasard commencent par 0x04 une fois sur 256 et formaient
// alors un point valide (test qui échouait au hasard).
$point = static fn (string $octets): array => ['endpoint' => $acceptes[0], 'p256dh' => Vapid::b64($octets), 'auth' => $auth];
$ok(Abonnements::valider($abo($acceptes[0])) !== null && Abonnements::valider($point("\x02" . random_bytes(64))) === null
    && Abonnements::valider($point("\x04" . random_bytes(63))) === null && Abonnements::valider($point("\x04" . random_bytes(65))) === null
    && Abonnements::valider($abo($acceptes[0], Vapid::b64(random_bytes(8)))) === null, 'clés du navigateur : point P-256 non compressé (0x04, 65 octets) et secret de 16 octets exigés');
$ok(Abonnements::appareil($_SERVER['HTTP_USER_AGENT']) === 'Chrome sur Android' && Abonnements::appareil('Mozilla/5.0 (iPhone; CPU iPhone OS 17_2 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.2 Mobile/15E148 Safari/604.1') === 'Safari sur iPhone'
    && Abonnements::appareil('Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:133.0) Gecko/20100101 Firefox/133.0') === 'Firefox sur Windows', 'nom de l\'appareil : navigateur et système, jamais l\'agent entier');

// ---------------------------------------------------------------- comptes et abonnement
$mdp = 'quatre chats sur le toit';
foreach (['alex', 'lea', 'zoe'] as $pseudo) {
    Db::insert('INSERT INTO membres (email, pseudo, age_confirme_le, password_hash, confirme_le, cree_le) VALUES (?, ?, ?, ?, ?, ?)',
        [$pseudo . '@exemple.org', $pseudo, now(), password_hash($mdp, PASSWORD_ARGON2ID), now(), now()]);
}
[$alex, $lea, $zoe] = [1, 2, 3];
$suivre = static function (int $membre, int $tmdb, string $statut): void {
    Db::run('INSERT INTO suivis (membre_id, media, tmdb_id, statut, passage, fois, maj_le, ajoute_le) VALUES (?, ?, ?, ?, 1, 0, ?, ?)', [$membre, 'serie', $tmdb, $statut, now(), now()]);
};
$suivre($alex, 100, 'en_cours');
$suivre($alex, 200, 'vu');
$suivre($zoe, 100, 'en_cours');
Calendrier::lire($alex, null, null, 20); // fiches et saisons en cache (la tâche du calendrier le fait en ligne)

$ok(MembreAuth::connexion('alex@exemple.org', $mdp) === 'ok', 'compte alex connecté');
$_SERVER['REQUEST_METHOD'] = 'POST';
$_POST = $abo('https://fcm.googleapis.com/fcm/send/alex-pixel') + ['_csrf' => ''];
[, $e] = $appeler([N::class, 'abonner']);
$ok($e !== null && $e->status === 403 && Abonnements::liste($alex) === [], 'abonnement : jeton CSRF absent, refusé (403)');
$_SERVER['HTTP_ORIGIN'] = 'https://autre.exemple';
$_POST['_csrf'] = Csrf::token();
[, $e] = $appeler([N::class, 'abonner']);
$ok($e !== null && $e->status === 403 && Abonnements::liste($alex) === [], 'abonnement : envoi venu d\'un autre site, refusé (403)');
$_SERVER['HTTP_ORIGIN'] = 'https://site.exemple';
[, $e] = $appeler([N::class, 'abonner']);
$liste = Abonnements::liste($alex);
$ok($e !== null && $e->location === '/reglages/#notifications' && count($liste) === 1 && $liste[0]['appareil'] === 'Chrome sur Android'
    && $liste[0]['empreinte'] === hash('sha256', 'https://fcm.googleapis.com/fcm/send/alex-pixel'), 'abonnement : appareil enregistré, retour sur la section');
$_POST = $abo('https://pirate.exemple/push') + ['_csrf' => Csrf::token()];
[, $e] = $appeler([N::class, 'abonner']);
$ok($e !== null && count(Abonnements::liste($alex)) === 1 && ($_SESSION['flash'][count($_SESSION['flash']) - 1]['message'] ?? '') === Abonnements::INVALIDE, 'abonnement : service de push inconnu refusé, message dans la section');
$_POST = $abo('https://updates.push.services.mozilla.com/wpush/v2/alex-firefox') + ['_csrf' => Csrf::token()];
$appeler([N::class, 'abonner']);
for ($i = 3; $i <= 10; $i++) {
    Abonnements::enregistrer($alex, $abo('https://fcm.googleapis.com/fcm/send/alex-' . $i), 'Chrome');
}
$ok(Abonnements::enregistrer($alex, $abo('https://fcm.googleapis.com/fcm/send/alex-11'), 'Chrome') === Abonnements::TROP && count(Abonnements::liste($alex)) === 10, 'plafond : 10 appareils par compte, le 11e refusé');
for ($i = 3; $i <= 10; $i++) {
    Abonnements::retirerAdresse($alex, 'https://fcm.googleapis.com/fcm/send/alex-' . $i);
}
$ok(Abonnements::enregistrer($lea, $abo('https://fcm.googleapis.com/fcm/send/partage'), 'Chrome') === null && Abonnements::enregistrer($alex, $abo('https://fcm.googleapis.com/fcm/send/partage'), 'Chrome') === null
    && Abonnements::liste($lea) === [] && count(Abonnements::liste($alex)) === 3, 'même navigateur réabonné par un autre compte : il passe à ce compte');
Abonnements::retirerAdresse($alex, 'https://fcm.googleapis.com/fcm/send/partage');
$authLea = Vapid::b64(random_bytes(16));
Abonnements::enregistrer($lea, $abo('https://web.push.apple.com/lea-iphone', $authLea), 'iPhone Safari');

// ---------------------------------------------------------------- envoi : plage horaire, une par jour
$appels = [];
$reponses = [];
Push::$transport = static function (string $url, array $entetes) use (&$appels, &$reponses): int {
    $appels[] = ['url' => $url, 'entetes' => $entetes];
    return $reponses[$url] ?? 201;
};
$horloge('2026-12-07 17:59');
$ok(Episodes::envoyer() === 0 && $appels === [], 'plage horaire : rien avant 18 h (heure de Paris)');
$horloge('2026-12-07 18:30');
$ok(Episodes::envoyer() === 1, 'envoi : alex notifié (deux appareils), lea sans sortie, zoe sans appareil');
$ok(count($appels) === 2 && $appels[0]['url'] === 'https://fcm.googleapis.com/fcm/send/alex-pixel' && $appels[1]['url'] === 'https://updates.push.services.mozilla.com/wpush/v2/alex-firefox', 'envoi : un push par appareil d\'alex, aucun pour lea ni pour zoe');
$entetes = $appels[0]['entetes'];
$ok(in_array('TTL: 19800', $entetes, true) && in_array('Urgency: normal', $entetes, true) && in_array('Topic: nouveaux-episodes', $entetes, true) && in_array('Content-Length: 0', $entetes, true)
    && (bool) preg_grep('/^Authorization: vapid t=[\w-]+\.[\w-]+\.[\w-]+, k=' . preg_quote($cles['public'], '/') . '$/', $entetes), 'en-têtes : VAPID, TTL jusqu\'à minuit à Paris (5 h 30), Urgency, Topic, corps vide');
$ligne = Db::run('SELECT titre, corps, lien FROM notifications_envois WHERE membre_id = ? AND jour = ?', [$alex, '2026-12-07'])->fetch();
$ok($ligne === ['titre' => '2 de tes séries ont du nouveau aujourd\'hui', 'corps' => 'Série Binge Bcc: pirate@exemple.org (S03 É01 à É08) et Série Hebdo (S02 É02)', 'lien' => '/calendrier/'], 'texte : plusieurs séries groupées, lien vers le calendrier, retours à la ligne retirés du titre');
$ok(!str_contains((string) $ligne['corps'], 'secret'), 'texte : ni titre ni résumé d\'épisode (anti-spoiler)');
$ok(Db::run('SELECT titre FROM notifications_envois WHERE membre_id = ? AND jour = ?', [$lea, '2026-12-07'])->fetchColumn() === null
    && (int) Db::run('SELECT COUNT(*) FROM notifications_envois WHERE membre_id = ?', [$zoe])->fetchColumn() === 0, 'jour sans sortie : ligne vide (plus relu de la journée) ; membre sans appareil : rien');
$appels = [];
$horloge('2026-12-07 19:00');
$ok(Episodes::envoyer() === 0 && $appels === [], 'une notification par jour au plus : passage suivant, aucun push');
$horloge('2026-12-07 23:30');
$ok(Episodes::envoyer() === 0, 'plage horaire : rien après 22 h');
$ok(Abonnements::liste($alex) !== [] && Db::run('SELECT dernier_succes FROM notifications_abonnements WHERE endpoint_hash = ?', [hash('sha256', 'https://fcm.googleapis.com/fcm/send/alex-pixel')])->fetchColumn() !== null, 'succès noté sur l\'appareil');

// ---------------------------------------------------------------- composition d'une seule série
$une = Episodes::composer([['oeuvre' => ['titre' => 'Série Hebdo', 'type' => 'serie', 'tmdb_id' => 100], 'saison' => 2, 'debut' => 3, 'fin' => null, 'nouvelleSaison' => false]]);
$saison = Episodes::composer([['oeuvre' => ['titre' => 'Anime Neuf', 'type' => 'anime', 'tmdb_id' => 300], 'saison' => 1, 'debut' => 1, 'fin' => 12, 'nouvelleSaison' => true]]);
$ok($une === ['titre' => 'Série Hebdo', 'corps' => 'Nouvel épisode aujourd\'hui : S02 É03', 'lien' => '/serie/100/'] && $saison !== null && $saison['corps'] === 'Début de la série aujourd\'hui : S01 É01 à É12' && $saison['lien'] === '/anime/300/' && Episodes::composer([]) === null,
    'texte : une série (lien vers sa fiche), début d\'un anime, rien sans sortie');

// ---------------------------------------------------------------- relecture par l'appareil
$_SERVER['REQUEST_METHOD'] = 'GET';
$horloge('2026-12-07 18:31');
$relire = static function (string $endpoint, string $cle) use ($appeler): array {
    Appli::$entetes = [];
    $_SERVER['HTTP_X_ABONNEMENT'] = $endpoint;
    $_SERVER['HTTP_X_ABONNEMENT_CLE'] = $cle;
    [$corps, $e] = $appeler([N::class, 'dernieres']);
    unset($_SERVER['HTTP_X_ABONNEMENT'], $_SERVER['HTTP_X_ABONNEMENT_CLE']);
    return [$corps, $e, Appli::$entetes];
};
[$corps, $e, $entetes] = $relire('https://fcm.googleapis.com/fcm/send/alex-pixel', $auth);
$ok($e === null && json_decode($corps, true) === ['titre' => '2 de tes séries ont du nouveau aujourd\'hui', 'corps' => 'Série Binge Bcc: pirate@exemple.org (S03 É01 à É08) et Série Hebdo (S02 É02)', 'lien' => '/calendrier/']
    && in_array('Cache-Control: no-store', $entetes, true), 'relecture : l\'appareil abonné lit sa notification du jour, en no-store');
[, $e, $entetes] = $relire('', '');
$ok($e !== null && $e->status === 403 && in_array('Cache-Control: no-store', $entetes, true), 'relecture : sans abonnement, refusée (403), en no-store');
[, $e] = $relire('https://fcm.googleapis.com/fcm/send/alex-pixel', Vapid::b64(random_bytes(16)));
$ok($e !== null && $e->status === 403, 'relecture : adresse connue mais secret faux, refusée');
[, $e] = $relire('https://web.push.apple.com/lea-iphone', $auth);
$ok($e !== null && $e->status === 403, 'relecture : appareil d\'un autre membre avec un autre secret, refusée');
[$corps] = $relire('https://web.push.apple.com/lea-iphone', $authLea);
$ok(json_decode($corps, true) === Episodes::GENERIQUE, 'relecture : jour sans notification, texte générique (rien d\'un autre membre)');

// ---------------------------------------------------------------- 410, 404 et échecs
$horloge('2026-12-14 18:05');
$appels = [];
$reponses = ['https://updates.push.services.mozilla.com/wpush/v2/alex-firefox' => 410];
$ok(Episodes::envoyer() === 1 && count($appels) === 2, 'lendemain de semaine : nouvel envoi le jour de S02 É03');
$ok(array_column(Abonnements::liste($alex), 'appareil') === ['Chrome sur Android'], 'réponse 410 : abonnement supprimé');
$ok(Db::run('SELECT titre, corps, lien FROM notifications_envois WHERE membre_id = ? AND jour = ?', [$alex, '2026-12-14'])->fetch() === ['titre' => 'Série Hebdo', 'corps' => 'Nouvel épisode aujourd\'hui : S02 É03', 'lien' => '/serie/100/'], 'texte : une seule série, son épisode, lien vers sa fiche');
$id = Abonnements::liste($alex)[0]['id'];
Abonnements::noter($id, Push::ECHEC);
$ok((int) Db::run('SELECT echecs FROM notifications_abonnements WHERE id = ?', [$id])->fetchColumn() === 1, 'échec (refus, panne) : compté, abonnement gardé');
Db::run('UPDATE notifications_abonnements SET echecs = 4 WHERE id = ?', [$id]);
Abonnements::noter($id, Push::ECHEC);
$ok(Abonnements::liste($alex) === [], '5 échecs de suite : abonnement retiré');
Abonnements::enregistrer($alex, $abo('https://fcm.googleapis.com/fcm/send/alex-pixel'), 'Chrome');
$reponses = ['https://fcm.googleapis.com/fcm/send/alex-pixel' => 404];
$horloge('2026-12-21 18:00');
Db::run('UPDATE episodes SET date_diffusion = ? WHERE date_diffusion = ?', ['2026-12-21', '2026-12-14']);
Episodes::envoyer();
$ok(Abonnements::liste($alex) === [], 'réponse 404 : abonnement supprimé');

// ---------------------------------------------------------------- réglage coupé
Abonnements::enregistrer($alex, $abo('https://fcm.googleapis.com/fcm/send/alex-pixel'), 'Chrome');
$_SERVER['REQUEST_METHOD'] = 'POST';
$_POST = ['endpoint' => 'https://fcm.googleapis.com/fcm/send/alex-pixel', '_csrf' => Csrf::token()];
[, $e] = $appeler([N::class, 'retirer']);
$ok($e !== null && $e->location === '/reglages/#notifications' && Abonnements::liste($alex) === [], '« Couper sur cet appareil » : abonnement retiré');
$appels = [];
$horloge('2026-12-28 18:00');
Db::run('UPDATE episodes SET date_diffusion = ? WHERE date_diffusion = ?', ['2026-12-28', '2026-12-21']);
$ok(Episodes::envoyer() === 0 && $appels === [], 'réglage coupé (aucun appareil) : rien n\'est envoyé, même un jour de sortie');
Abonnements::enregistrer($alex, $abo('https://fcm.googleapis.com/fcm/send/alex-pixel'), 'Chrome');
$idLea = Abonnements::liste($lea)[0]['id'];
$_POST = ['id' => (string) $idLea, '_csrf' => Csrf::token()];
$appeler([N::class, 'retirer']);
$ok(count(Abonnements::liste($lea)) === 1, '« Retirer » : l\'appareil d\'un autre membre n\'est jamais retiré');
$_POST = ['id' => (string) Abonnements::liste($alex)[0]['id'], '_csrf' => Csrf::token()];
$appeler([N::class, 'retirer']);
$ok(Abonnements::liste($alex) === [], '« Retirer » : appareil retiré depuis la liste');
$_ENV['VAPID_PRIVATE_KEY'] = '';
Vapid::oublier();
$ok(Episodes::tache() === 'clés VAPID absentes, rien à faire', 'tâche planifiée sans clés : rien, aucune erreur');
$_ENV['VAPID_PRIVATE_KEY'] = $cles['prive'];
Vapid::oublier();

// ---------------------------------------------------------------- vrai envoi HTTP au faux service de push
$port = 0;
$serveur = null;
$journal = sys_get_temp_dir() . '/faux-push-' . bin2hex(random_bytes(4)) . '.log';
for ($essai = 0; $essai < 5 && $serveur === null; $essai++) {
    $port = random_int(18100, 18999);
    $commande = [PHP_BINARY, ...(getenv('KINZO_TEST_OPENSSL') === '1' ? ['-d', 'extension=openssl'] : []), '-S', '127.0.0.1:' . $port, __DIR__ . '/faux-push.php'];
    $proc = proc_open($commande, [0 => ['pipe', 'r'], 1 => ['file', sys_get_temp_dir() . '/faux-push-sortie.log', 'a'], 2 => ['file', sys_get_temp_dir() . '/faux-push-sortie.log', 'a']], $tubes, null, ['FAUX_PUSH_JOURNAL' => $journal] + getenv());
    if (!is_resource($proc)) {
        continue;
    }
    for ($t = 0; $t < 40; $t++) {
        set_error_handler(static fn (): bool => true); // attente du démarrage : refus de connexion attendu
        $c = fsockopen('127.0.0.1', $port, $errno, $errstr, 0.2);
        restore_error_handler();
        if ($c !== false) {
            fclose($c);
            $serveur = $proc;
            break;
        }
        usleep(100000);
    }
    if ($serveur === null) {
        proc_terminate($proc);
    }
}
$ok($serveur !== null, 'faux service de push démarré sur 127.0.0.1');
if ($serveur !== null) {
    $horloge('2026-12-07 18:30');
    $faux = 'http://127.0.0.1:' . $port;
    Push::$transport = static fn (string $url, array $entetes): int => Push::http($faux . (str_contains($url, 'parti') ? '/parti' : '/ok'), $entetes, 5);
    $ok(Push::envoyer('https://fcm.googleapis.com/fcm/send/vrai', 3600) === Push::OK, 'HTTP : le faux service vérifie la signature VAPID et répond 201');
    $ok(Push::envoyer('https://fcm.googleapis.com/fcm/send/parti', 3600) === Push::PARTI, 'HTTP : réponse 410 du faux service lue comme appareil parti');
    $lignes = array_map(static fn (string $l): array => (array) json_decode($l, true), file($journal, FILE_IGNORE_NEW_LINES) ?: []);
    $premiere = $lignes[0] ?? [];
    $ok(($premiere['methode'] ?? '') === 'POST' && ($premiere['signature'] ?? false) === true && ($premiere['aud'] ?? '') === 'https://fcm.googleapis.com' && ($premiere['ttl'] ?? '') === '3600'
        && ($premiere['urgency'] ?? '') === 'normal' && ($premiere['topic'] ?? '') === 'nouveaux-episodes' && (string) ($premiere['longueur'] ?? '') === '0' && ($premiere['corps'] ?? 'x') === '', 'HTTP : POST vide (corps de 0 octet), TTL, Urgency, Topic reçus');
    $_ENV['VAPID_PUBLIC_KEY'] = $autre['public'];
    $_ENV['VAPID_PRIVATE_KEY'] = $autre['prive'];
    Vapid::oublier();
    $jetonAutre = Vapid::entete('https://fcm.googleapis.com/x');
    $_ENV['VAPID_PUBLIC_KEY'] = $cles['public'];
    $_ENV['VAPID_PRIVATE_KEY'] = $cles['prive'];
    Vapid::oublier();
    $falsifie = preg_replace('/k=[\w-]+$/', 'k=' . $cles['public'], $jetonAutre);
    $ok(Push::http($faux . '/ok', ['Authorization: ' . $falsifie, 'TTL: 60', 'Content-Length: 0'], 5) === 401, 'HTTP : jeton signé par une autre clé refusé par le faux service (401)');
    $ok(Push::http('http://127.0.0.1:1/ok', ['TTL: 60', 'Content-Length: 0'], 2) === 0, 'HTTP : service injoignable, statut 0 (échec compté), aucune erreur affichée');
    proc_terminate($serveur);
    proc_close($serveur);
}
Push::$transport = null;
@unlink($journal);

// ---------------------------------------------------------------- manifeste, service worker, page hors ligne
$m = Appli::manifeste();
$ok($m['display'] === 'standalone' && $m['start_url'] === '/' && $m['scope'] === '/' && $m['background_color'] === '#0e0d0c' && $m['theme_color'] === '#0e0d0c'
    && array_column($m['icons'], 'purpose') === ['any', 'any', 'maskable', 'maskable'] && array_column($m['icons'], 'sizes') === ['192x192', '512x512', '192x192', '512x512'], 'manifeste : appli autonome, couleurs du thème Salle, icônes 192 et 512, masquables');
$toutesIcones = true;
foreach ([...array_column($m['icons'], 'src'), asset('/assets/img/appli/icone-apple-180.png'), asset('/assets/img/appli/badge-96.png')] as $src) {
    $fichier = ROOT . '/public' . strtok($src, '?');
    $taille = is_file($fichier) ? getimagesize($fichier) : false;
    $toutesIcones = $toutesIcones && $taille !== false && $taille['mime'] === 'image/png';
}
$ok($toutesIcones && getimagesize(ROOT . '/public/assets/img/appli/icone-apple-180.png')[0] === 180, 'icônes : fichiers PNG présents (192, 512, masquables, Apple 180, badge)');
$sw = Appli::serviceWorker();
preg_match('/^const FICHIERS = (\[.*\]);$/m', $sw, $f);
$fichiers = json_decode($f[1] ?? '[]', true);
$prives = array_filter((array) $fichiers, static function (string $u): bool {
    foreach ((array) config('security.private_prefixes', []) as $p) {
        if (str_starts_with($u, rtrim((string) $p, '/'))) {
            return true;
        }
    }
    return false;
});
$ok(is_array($fichiers) && $fichiers[0] === '/hors-ligne/' && $prives === [] && count(array_filter($fichiers, static fn (string $u): bool => str_starts_with($u, '/assets/'))) === count($fichiers) - 1,
    'service worker : seule la page hors ligne et des fichiers de /assets/ sont gardés, aucune page privée');
$ok(preg_match('/^const VERSION = "[0-9a-f]{16}";$/m', $sw) === 1 && preg_match("/credentials: ?page \\? 'omit'/", $sw) === 1 && str_contains($sw, 'no-store|private') && !str_contains($sw, 'innerHTML'), 'service worker : version, page hors ligne demandée sans cookie, réponses private ou no-store refusées');
unset($_COOKIE[App\Core\Session::name()]);
$_SERVER['REQUEST_URI'] = '/hors-ligne/';
$_SERVER['REQUEST_METHOD'] = 'GET';
$sauve = $_SESSION;
$_SESSION = [];
[$html] = $appeler([N::class, 'horsLigne']);
$_SESSION = $sauve;
foreach ($fichiers as $u) {
    if ($u !== '/hors-ligne/' && !str_contains($u, 'polices') && !str_contains($html, '"' . $u . '"')) {
        $ok(false, 'page hors ligne : ' . $u . ' gardé mais absent de la page');
    }
}
$ok(str_contains($html, '<h1>Pas de réseau</h1>') && str_contains($html, '<meta name="robots" content="noindex">') && !str_contains($html, 'alex') && !str_contains($html, '_csrf'), 'page « Pas de réseau » : gabarit du site, noindex, sans compte ni formulaire');
$ok(str_contains($html, '<link rel="manifest" href="/manifest.json">') && str_contains($html, 'rel="apple-touch-icon"') && str_contains($html, '<meta name="theme-color" content="#0e0d0c">'), 'gabarit : manifeste, icône Apple, couleur du thème');

// ---------------------------------------------------------------- réglages
$_SERVER['REQUEST_URI'] = '/reglages/';
MembreAuth::connexion('alex@exemple.org', $mdp);
Abonnements::enregistrer($alex, $abo('https://fcm.googleapis.com/fcm/send/alex-pixel'), $_SERVER['HTTP_USER_AGENT']);
$reglages = static fn (): string => View::capture('membre/compte', ['membre' => MembreAuth::current(), 'profil' => [], 'adresse' => [], 'motDePasse' => [], 'liens' => [], 'flashes' => []]);
$html = $reglages();
$ok(str_contains($html, 'id="notifications"') && str_contains($html, 'data-notif-cle="' . $cles['public'] . '"') && str_contains($html, 'Chrome sur Android') && str_contains($html, 'name="id" value="')
    && str_contains($html, 'data-notif-empreinte="' . hash('sha256', 'https://fcm.googleapis.com/fcm/send/alex-pixel') . '"') && !str_contains($html, 'alex-pixel'), 'réglages : section, clé publique, appareils avec « Retirer », adresse d\'envoi jamais écrite dans la page');
$ok(preg_match('/<div class="notif" data-notif[^>]* hidden>/', $html) === 1 && str_contains($html, 'data-notif-sans-script'), 'réglages : boutons montrés par le script seulement, phrase sans JavaScript');
$extras = [];
foreach (['ipad', 'mac', 'pc', 'tele'] as $i => $nom) {
    $extras[] = 'https://fcm.googleapis.com/fcm/send/alex-' . $nom;
    Abonnements::enregistrer($alex, $abo(end($extras)), 'Chrome');
    if ($i === 1) {
        $html = $reglages();
        $ok(substr_count($html, 'class="notif__appareil"') === 3 && !str_contains($html, 'notif__suite'), 'réglages, 3 appareils : tous visibles, sans dépliant');
    }
}
$html = $reglages();
$debut = (int) strpos($html, '<details class="notif__suite">');
$ok($debut > 0 && str_contains($html, 'Voir les 3 autres appareils') && substr_count(substr($html, 0, $debut), 'class="notif__appareil"') === 2
    && substr_count(substr($html, $debut), 'class="notif__appareil"') === 3 && substr_count($html, 'action="/notifications/retirer/">') === 5,
    'réglages, 5 appareils : les 2 plus récents visibles, les 3 autres dans le dépliant natif, chacun avec « Retirer » (sans JavaScript)');
foreach ($extras as $endpoint) {
    Db::run('DELETE FROM notifications_abonnements WHERE endpoint_hash = ?', [hash('sha256', $endpoint)]);
}
$_ENV['VAPID_PRIVATE_KEY'] = '';
Vapid::oublier();
$ok(!str_contains($reglages(), 'id="notifications"') && !str_contains($reglages(), '#notifications'), 'réglages sans clés VAPID : section et lien absents');
$_ENV['VAPID_PRIVATE_KEY'] = $cles['prive'];
Vapid::oublier();

// ---------------------------------------------------------------- export et suppression du compte
$export = MembreAuth::exporter($alex)['notifications'] ?? null;
$ok(is_array($export) && count($export) === 1 && $export[0]['appareil'] === 'Chrome sur Android' && !str_contains((string) json_encode($export), 'fcm'), 'export du compte : appareils et dates, sans adresse d\'envoi ni clé');
Db::run('DELETE FROM membres WHERE id = ?', [$lea]);
$ok((int) Db::run('SELECT COUNT(*) FROM notifications_abonnements WHERE membre_id = ?', [$lea])->fetchColumn() === 0
    && (int) Db::run('SELECT COUNT(*) FROM notifications_envois WHERE membre_id = ?', [$lea])->fetchColumn() === 0, 'suppression du compte : appareils et notifications supprimés avec lui');
$ok(Episodes::purger() >= 0 && (int) Db::run('SELECT COUNT(*) FROM notifications_envois WHERE jour < ?', [Calendrier::aujourdhui()->modify('-30 day')->format('Y-m-d')])->fetchColumn() === 0, 'purge : notifications de plus de 30 jours supprimées');

// ---------------------------------------------------------------- déconnexion (dernier cas : la redirection arrête le script)
$site = (string) file_get_contents(ROOT . '/public/assets/js/site.js');
$ok(str_contains($site, 'meta[name="kinzo-appli"][content="retirer"]') && str_contains($site, 'reg.unregister()') && str_contains($site, 'caches.delete(') && str_contains($site, 'abonnement.unsubscribe()')
    && !str_contains($site, 'deconnexionPrete') && str_contains((string) file_get_contents(ROOT . '/public/assets/js/notifications.js'), "document.querySelectorAll('form[data-deconnexion]')")
    && str_contains($site, "document.querySelectorAll('form[data-deconnexion]')")
    && !str_contains($site, 'localStorage'), 'adresse de push jointe au chargement par site.js et notifications.js à chaque bouton de déconnexion (Réglages, menu du compte ; envoi jamais retenu), puis désabonnement, service worker désinscrit, Cache Storage vidé, stockage local gardé');
$ok(str_contains($reglages(), 'data-deconnexion>') && str_contains((string) file_get_contents(ROOT . '/templates/layout.php'), '<meta name="kinzo-appli" content="retirer">'), 'bouton de déconnexion joint son adresse de push ; marque de la page qui suit dans le gabarit');
Abonnements::enregistrer($alex, $abo('https://updates.push.services.mozilla.com/wpush/v2/alex-autre'), 'Firefox');
Appli::$entetes = [];
$_SERVER['REQUEST_METHOD'] = 'POST';
$_POST = ['_csrf' => Csrf::token(), 'endpoint' => 'https://fcm.googleapis.com/fcm/send/alex-pixel'];
register_shutdown_function(static function () use (&$echecs, $ok, $mdp, $base, $alex): void {
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    $ok(in_array('Clear-Site-Data: "cache"', Appli::$entetes, true) && !str_contains(implode("
", Appli::$entetes), 'storage'), 'déconnexion : Clear-Site-Data « cache » seul, stockage local gardé (thème, raccourcis)');
    $ok(array_column(Abonnements::liste($alex), 'empreinte') === [hash('sha256', 'https://updates.push.services.mozilla.com/wpush/v2/alex-autre')], 'déconnexion : abonnement de cet appareil retiré côté serveur, les autres appareils gardés');
    $ok(Appli::retirerServiceWorker() && !Appli::retirerServiceWorker(), 'page qui suit la déconnexion : marque de retrait du service worker, une seule fois');
    $ok(MembreAuth::current() === null, 'déconnexion : session du membre fermée');
    $ok(MembreAuth::connexion('alex@exemple.org', $mdp) === 'ok' && MembreAuth::current() !== null, 'reconnexion possible après la déconnexion');
    Calendrier::$maintenant = null;
    @unlink($base);
    fwrite(STDOUT, PHP_EOL . ($echecs === 0 ? 'Notifications : tous les cas verts.' : "Notifications : $echecs cas en échec.") . PHP_EOL);
    exit($echecs === 0 ? 0 : 1);
});
MembreController::deconnexion();
fwrite(STDOUT, 'ÉCHEC  la déconnexion aurait dû rediriger' . PHP_EOL);
exit(1);
