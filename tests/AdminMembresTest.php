<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

/**
 * Tests de la page Membres de l'administration (décisions du 2026-12-11 et du 2026-12-12) sur une base SQLite temporaire :
 * garde de chaque adresse (404 hors administrateur, 403 sans jeton, code redemandé zone fermée), totaux, liste des comptes
 * (plus récents d'abord, tri, segments, début de pseudo, pagination par 25, adresse jamais en clair, action rapide),
 * recherche par adresse exacte en POST seulement (limite de débit, journal), fiche aux dates exactes sans adresse en
 * clair ni contenu du membre, liens envoyés
 * depuis APP_URL (jamais l'en-tête Host), double clic et envois simultanés = un seul e-mail, suppression à la demande
 * écrite (pseudo exact, date, jamais un administrateur, même chemin que le membre), journal en ajout seul et pseudo
 * rappelé à côté du numéro. php tests/AdminMembresTest.php (code de sortie 1 si un cas échoue).
 */

ob_start(); // session et en-têtes en ligne de commande
$base = sys_get_temp_dir() . '/admin-membres-' . bin2hex(random_bytes(4)) . '.sqlite';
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

use App\Admin\Garde;
use App\Admin\Journal;
use App\Admin\Membres;
use App\Admin\Taches;
use App\Admin\Zone;
use App\Communaute\Moderation;
use App\Core\Csrf;
use App\Core\Db;
use App\Core\FormGuard;
use App\Core\HttpException;
use App\Core\Migrator;
use App\Core\Session;
use App\Membre\MembreAuth;

Migrator::run();
$router = require dirname(__DIR__) . '/app/routes.php';
Taches::$fichier = sys_get_temp_dir() . '/admin-membres-cron-' . bin2hex(random_bytes(4)) . '.json';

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
/** Page suivant une redirection (message dans la page compris). */
$suivre = static function (?HttpException $e) use ($route): string {
    return $e !== null && $e->location !== null ? $route('GET', (string) $e->location)[0] : '';
};

$mdp = 'quatre chats sur le toit';
$creer = static function (string $pseudo, bool $confirme = true) use ($mdp): int {
    return Db::insert('INSERT INTO membres (email, pseudo, age_confirme_le, password_hash, confirme_le, cree_le, derniere_connexion, visibilite) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
        [$pseudo . '.secret@exemple.org', $pseudo, now(), password_hash($mdp, PASSWORD_ARGON2ID), $confirme ? now() : null, date('Y-m-d H:i:s', time() - 3 * 86400), $confirme ? now() : null, 'amis']);
};
$patron = $creer('patron');
$tom = $creer('tom');
$zoe = $creer('zoe', false);
$lea = $creer('lea');
// Inscriptions décalées d'une heure : patron, puis tom, zoe et lea (la plus récente).
foreach ([$patron => 4, $tom => 3, $zoe => 2, $lea => 1] as $id => $h) {
    Db::run('UPDATE membres SET cree_le = ? WHERE id = ?', [date('Y-m-d H:i:s', time() - 3 * 86400 + (4 - $h) * 3600), $id]);
}
$connecter = static function (string $pseudo) use ($mdp): bool {
    FormGuard::clear('membre-connexion');
    return MembreAuth::connexion($pseudo . '.secret@exemple.org', $mdp) === 'ok';
};
$envois = static fn (string $pseudo): int => (int) Db::run('SELECT COUNT(*) FROM outbox WHERE to_email = ?', [$pseudo . '.secret@exemple.org'])->fetchColumn();
$journal = static fn (string $action): array => Db::run('SELECT * FROM admin_journal WHERE action = ? ORDER BY id', [$action])->fetchAll();

$adresses = [
    ['GET', '/admin/membres/'], ['POST', '/admin/membres/'],
    ['GET', '/admin/membres/tom/'], ['POST', '/admin/membres/tom/'],
    ['GET', '/admin/membres/tom/supprimer/'], ['POST', '/admin/membres/tom/supprimer/'],
    ['GET', '/admin/membres/tom/confirmation/'], ['POST', '/admin/membres/tom/confirmation/'],
    ['GET', '/admin/membres/tom/mot-de-passe/'], ['POST', '/admin/membres/tom/mot-de-passe/'],
    ['GET', '/admin/membres/inconnu/'],
];
$pas404 = static function () use ($route, $adresses): array {
    $refus = [];
    foreach ($adresses as [$m, $p]) {
        [, $e] = $route($m, $p, ['compte' => '2', 'q' => 'tom', 'pseudo' => 'tom', 'demande_le' => date('Y-m-d')]);
        if ($e === null || $e->status !== 404) {
            $refus[] = "$m $p " . ($e?->status ?? 200);
        }
    }
    return $refus;
};

// ---------------------------------------------------------------- garde
$ok($pas404() === [], 'visiteur : 404 sur chaque adresse de Membres, GET et POST (rien ne dit qu\'elle existe)');
$ok($connecter('tom'), 'compte tom (sans le rôle) connecté');
$ok($pas404() === [], 'membre sans le rôle : 404 partout, même avec un jeton valide');
[, $e] = $route('POST', '/admin/membres/lea/mot-de-passe/', ['compte' => (string) $lea], false);
$ok($e !== null && $e->status === 403 && $e->getMessage() === Csrf::REFUS && $envois('lea') === 0, 'envoi sans jeton : 403 générique, rien d\'envoyé');
MembreAuth::deconnexion();
$ok(Moderation::poserAdmin('patron', true) && $connecter('patron') && ouvrir_zone_admin($patron, $mdp), 'administrateur connecté, second facteur enrôlé, zone ouverte');
[, $e] = $route('POST', '/admin/membres/lea/mot-de-passe/', ['compte' => (string) $lea], false);
$ok($e !== null && $e->status === 403 && $envois('lea') === 0, 'administrateur, envoi sans jeton : 403, rien d\'envoyé');
$_SERVER['HTTP_ORIGIN'] = 'https://autre.exemple';
[, $e] = $route('POST', '/admin/membres/lea/mot-de-passe/', ['compte' => (string) $lea]);
$ok($e !== null && $e->status === 403 && $envois('lea') === 0, 'envoi depuis une autre origine : 403, rien d\'envoyé');
$_SERVER['HTTP_ORIGIN'] = 'https://site.exemple';
Zone::fermer();
[, $e] = $route('GET', '/admin/membres/tom/');
$ok($e !== null && $e->location === Garde::CODE . '?retour=' . rawurlencode('/admin/membres/tom/'), 'zone fermée : la fiche redemande le code, retour gardé');
[, $e] = $route('POST', '/admin/membres/lea/mot-de-passe/', ['compte' => (string) $lea]);
$ok($e !== null && str_starts_with((string) $e->location, Garde::CODE) && $envois('lea') === 0, 'zone fermée : action renvoyée vers le code, rien d\'envoyé');
[, $e] = $route('POST', '/admin/membres/lea/supprimer/', ['compte' => (string) $lea, 'pseudo' => 'lea', 'demande_le' => date('Y-m-d')]);
$ok($e !== null && str_starts_with((string) $e->location, Garde::CODE) && Membres::fiche('lea') !== null, 'zone fermée : suppression renvoyée vers le code, compte intact');
Zone::ouvrir($patron);
[, $e] = $route('GET', '/admin/membres/tom/mot-de-passe/');
$ok($e !== null && $e->location === '/admin/membres/tom/' && $envois('tom') === 0, 'méthode non prévue (GET d\'une action) : retour à la fiche, rien d\'envoyé');

// ---------------------------------------------------------------- page, totaux, tableau de bord
[$html, $e] = $route('GET', '/admin/membres/');
$ok($e === null && substr_count($html, '<h1') === 1 && str_contains($html, 'id="liste-titre">Membres ') && str_contains($html, 'href="/admin/membres/" aria-current="page"')
    && str_contains($html, 'action="/admin/membres/"') && str_contains($html, 'method="post"') && str_contains($html, 'data-minuteur'), 'page Membres : un h1, sous-navigation, recherche en POST, avertissement de fermeture');
$c = Membres::chiffres();
$ok($c['confirmes'] === 3 && $c['attente'] === 1 && $c['actifs7'] === 3 && $c['semaine'] === 4 && $c['avertis'] === 0, 'totaux : confirmés, en attente, connectés sur 7 jours, inscriptions de la semaine, avertis');
$position = static fn (string $html, string $pseudo): int => (int) strpos($html, 'href="/admin/membres/' . $pseudo . '/"');
$ok($position($html, 'lea') > 0 && $position($html, 'lea') < $position($html, 'zoe') && $position($html, 'zoe') < $position($html, 'tom') && $position($html, 'tom') < $position($html, 'patron'),
    'liste : tous les comptes, les plus récents d\'abord');
$ok(!str_contains($html, '@exemple.org') && str_contains($html, "t\u{2022}\u{2022}\u{2022}@<wbr>e\u{2022}\u{2022}\u{2022}.org") && str_contains($html, 'Confirmé le ') && str_contains($html, '>En attente</span>')
    && str_contains($html, 'aria-sort="descending"') && str_contains($html, 'Admin</span>'), 'liste : adresse masquée, e-mail confirmé ou en attente, tri par inscription, état administrateur');
$ok(preg_match('#<form class="actions-ligne" method="post" action="/admin/membres/zoe/confirmation/">.*?name="retour" value="/admin/membres/"#s', $html) === 1
    && substr_count($html, 'class="actions-ligne"') === 1, 'liste : « Renvoyer le lien » sur le seul compte en attente, retour à la liste');
[$html] = $route('GET', '/admin/membres/?tri=pseudo');
$ok($position($html, 'lea') < $position($html, 'patron') && $position($html, 'patron') < $position($html, 'tom') && $position($html, 'tom') < $position($html, 'zoe') && str_contains($html, 'aria-sort="ascending"'), 'tri par pseudo, de A à Z');
[$html] = $route('GET', '/admin/membres/?tri=pseudo&sens=desc');
$ok($position($html, 'zoe') < $position($html, 'lea'), 'tri par pseudo, de Z à A');
[$html] = $route('GET', '/admin/membres/?tri=email%20DESC');
$ok($position($html, 'lea') < $position($html, 'patron'), 'colonne de tri inconnue : tri par défaut (liste blanche)');
[$html] = $route('GET', '/admin/membres/?etat=attente');
$ok($position($html, 'zoe') > 0 && $position($html, 'tom') === 0 && str_contains($html, 'href="/admin/membres/?etat=attente" aria-current="page"'), 'segment En attente : le seul compte non confirmé');
[$html] = $route('GET', '/admin/membres/?etat=confirmes');
$ok($position($html, 'zoe') === 0 && $position($html, 'tom') > 0, 'segment Confirmés');
[$html] = $route('GET', '/admin/membres/?q=t');
$ok($position($html, 'tom') > 0 && $position($html, 'patron') === 0 && $position($html, 'lea') === 0 && str_contains($html, 'Pseudo : t'), 'début de pseudo dans l\'adresse : « t » trouve tom, pas patron');
[$html] = $route('GET', '/admin/membres/?q=%25');
$ok($position($html, 'tom') === 0 && str_contains($html, e(Membres::AUCUN)), 'caractère joker dans la recherche : aucun résultat, jamais tout');
[$html] = $route('GET', '/admin/');
$ok(str_contains($html, 'id="t-membres"') && str_contains($html, 'href="/admin/membres/"'), 'tableau de bord : bloc Membres et lien');

// ---------------------------------------------------------------- recherche
[, $e] = $route('POST', '/admin/membres/', ['q' => '@Tom', 'etat' => 'confirmes', 'tri' => 'pseudo']);
$ok($e !== null && $e->location === '/admin/membres/?etat=confirmes&q=tom&tri=pseudo' && $journal('membres.recherche') === [], 'recherche par pseudo (« @Tom ») : la liste filtrée dans l\'adresse, sans ligne au journal (le pseudo est public)');
[, $e] = $route('POST', '/admin/membres/', ['q' => ' Tom.Secret@Exemple.org ']);
$j = $journal('membres.recherche');
$ok($e !== null && $e->location === '/admin/membres/tom/' && count($j) === 1 && (int) $j[0]['objet_id'] === $tom && $j[0]['resultat'] === 'reussi', 'recherche par adresse exacte : la fiche, une ligne au journal (numéro du compte)');
[, $e] = $route('POST', '/admin/membres/', ['q' => 'tom.secret@exemple']);
$html = $suivre($e);
$ok($e !== null && $e->location === '/admin/membres/' && str_contains($html, e(Membres::AUCUN)) && str_contains($html, 'aria-invalid="true"') && str_contains($html, 'aria-describedby="q-erreur"'),
    'adresse incomplète : « Aucun compte ne correspond. », relié au champ');
[, $e] = $route('POST', '/admin/membres/', ['q' => 'personne@exemple.org']);
$html2 = $suivre($e);
[, $e] = $route('POST', '/admin/membres/', ['q' => 'to!']);
$ok(str_contains($html2, e(Membres::AUCUN)) && str_contains($suivre($e), e(Membres::AUCUN)), 'adresse inconnue, pseudo illisible : même phrase');
$avantRecherche = count($journal('membres.recherche'));
[$html, $e] = $route('GET', '/admin/membres/?q=tom.secret%40exemple.org');
$ok($e !== null && $e->location === '/admin/membres/' && count($journal('membres.recherche')) === $avantRecherche,
    'aucune recherche par l\'adresse de la page (GET) : le formulaire part en POST, l\'adresse n\'entre pas dans l\'URL ni dans la page');
FormGuard::clear('admin-recherche-adresse-' . $patron);
$reponses = [];
for ($i = 0; $i < 11; $i++) {
    $limite = false;
    $reponses[] = Membres::chercher($patron, 'lea.secret@exemple.org', $limite) !== null ? 'trouve' : ($limite ? 'limite' : 'rien');
}
$ok(array_count_values($reponses) === ['trouve' => 10, 'limite' => 1], 'limite de débit : 10 recherches par adresse, la onzième attend');
[, $e] = $route('POST', '/admin/membres/', ['q' => 'lea.secret@exemple.org']);
$html = $suivre($e);
$ok(str_contains($html, 'Beaucoup de recherches par adresse') && !str_contains($html, 'lea.secret@exemple.org'), 'limite atteinte : message, adresse saisie non reprise dans la page');
FormGuard::clear('admin-recherche-adresse-' . $patron);

// ---------------------------------------------------------------- fiche
[$html, $e] = $route('GET', '/admin/membres/tom/');
$fiche = Membres::fiche('tom');
$ok(str_contains($html, 'Inscrit le ' . e(App\Admin\Format::moment((string) $fiche['inscrit']))) && str_contains($html, '<dt>E-mail confirmé</dt><dd>le ' . e(App\Admin\Format::moment((string) $fiche['confirmeLe'])))
    && str_contains($html, '<dt>Dernière connexion</dt><dd>' . e(App\Admin\Format::moment((string) $fiche['connexion']))) && !str_contains($html, 'au mois près') && !str_contains($html, 'Jamais visible ici'),
    'fiche : dates exactes d\'inscription, de confirmation et de dernière connexion, sans phrase d\'explication');
$ok($e === null && str_contains($html, '>tom</h1>') && str_contains($html, "t\u{2022}\u{2022}\u{2022}@e\u{2022}\u{2022}\u{2022}.org") && str_contains($html, 'href="/admin/membres/" aria-current="true"')
    && str_contains($html, 'Membres</a>') && str_contains($html, 'action="/admin/membres/tom/mot-de-passe/"') && !str_contains($html, 'action="/admin/membres/tom/confirmation/"'),
    'fiche : pseudo, adresse masquée, Membres marqué dans la sous-navigation, lien de mot de passe (pas de confirmation : compte confirmé)');
$ok(!str_contains($html, 'tom.secret') && !str_contains($html, '@exemple.org'), 'fiche : adresse jamais en clair dans le HTML');
$ok(!str_contains($html, 'href="/@tom/') && !str_contains($html, 'Ses listes') && !str_contains($html, 'Ses amis'), 'fiche : rien du journal, des listes ni du profil du membre');
[$html] = $route('GET', '/admin/membres/zoe/');
$ok(str_contains($html, 'action="/admin/membres/zoe/confirmation/"') && str_contains($html, 'En attente de confirmation'), 'fiche d\'un compte non confirmé : « Renvoyer le lien de confirmation »');
[$html] = $route('GET', '/admin/membres/patron/');
$ok(str_contains($html, 'Compte administrateur') && !str_contains($html, 'data-confirmer="supprimer-compte"'), 'fiche d\'un administrateur : pas de suppression');
[, $e] = $route('GET', '/admin/membres/inconnu/');
$ok($e !== null && $e->location === '/admin/membres/' && str_contains($suivre($e), e(Membres::AUCUN)), 'pseudo inconnu : retour à la recherche, même phrase');
[, $e] = $route('GET', '/admin/membres/..%2F..%2Fcompte/');
$ok($e !== null && ($e->status === 404 || $e->location === '/admin/membres/'), 'pseudo illisible dans l\'adresse : refusé');

// ---------------------------------------------------------------- liens envoyés
// Requête arrivée sous un autre nom d'hôte (en-tête Host forgé, origine assortie pour passer la garde d'origine).
$_SERVER['HTTP_HOST'] = 'autre.exemple';
$_SERVER['HTTP_ORIGIN'] = 'https://autre.exemple';
[, $e] = $route('POST', '/admin/membres/lea/mot-de-passe/', ['compte' => (string) $lea]);
$_SERVER['HTTP_HOST'] = 'site.exemple';
$_SERVER['HTTP_ORIGIN'] = 'https://site.exemple';
$html = $suivre($e);
$msg = Db::run('SELECT * FROM outbox WHERE to_email = ? ORDER BY id DESC', ['lea.secret@exemple.org'])->fetch();
$ok($msg !== false && $msg['sorte'] === 'reinitialisation' && preg_match('#https://site\.exemple/compte/nouveau-mot-de-passe\?jeton=[a-f0-9]{64}#', (string) $msg['body_text']) === 1
    && !str_contains((string) $msg['body_text'], 'autre.exemple'), 'lien de nouveau mot de passe : construit depuis APP_URL, jamais depuis l\'en-tête Host');
$_SERVER['HTTP_HOST'] = 'site.exemple';
$ok(str_contains($html, 'Lien de nouveau mot de passe envoyé à l') && !str_contains($html, 'lea.secret'), 'message dans la page : adresse masquée');
$j = $journal('membres.mot-de-passe');
$ok(count($j) === 1 && (int) $j[0]['objet_id'] === $lea && $j[0]['objet_sorte'] === 'compte' && $j[0]['resultat'] === 'reussi' && $j[0]['ip'] === '203.0.x.x', 'journal : lien envoyé, numéro du compte, IP masquée');
[, $e] = $route('POST', '/admin/membres/lea/mot-de-passe/', ['compte' => (string) $lea]);
$ok($envois('lea') === 1 && str_contains($suivre($e), 'vient de partir') && count($journal('membres.mot-de-passe')) === 2 && $journal('membres.mot-de-passe')[1]['resultat'] === 'echec',
    'double clic : second envoi refusé, un seul e-mail, refus noté au journal');
$ok(Db::run('SELECT COUNT(*) FROM membres WHERE id = ? AND password_hash IS NOT NULL', [$lea])->fetchColumn() == 1 && MembreAuth::connexion('lea.secret@exemple.org', $mdp) === 'ok',
    'mot de passe du membre inchangé (l\'administrateur n\'en fixe jamais)');
MembreAuth::deconnexion();
$ok($connecter('patron') && ouvrir_zone_admin($patron, $mdp), 'retour de l\'administrateur');
// Deux envois simultanés (processus séparés, même base) : un seul lien, un seul e-mail.
$depart = sys_get_temp_dir() . '/admin-lien-' . bin2hex(random_bytes(4));
$procs = [];
$sorties = [];
for ($i = 0; $i < 2; $i++) {
    $procs[] = proc_open([PHP_BINARY, __DIR__ . '/admin-lien.php'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $tubes, null,
        ['APP_KEY' => $_ENV['APP_KEY'], 'APP_URL' => $_ENV['APP_URL'], 'DB_DSN' => $_ENV['DB_DSN'], 'LIEN_DEPART' => $depart, 'LIEN_COMPTE' => (string) $tom, 'LIEN_ADMIN' => (string) $patron] + getenv());
    $sorties[$i] = $tubes;
}
usleep(300000);
touch($depart);
$resultats = [];
foreach ($procs as $i => $p) {
    $resultats[] = trim((string) stream_get_contents($sorties[$i][1]));
    fclose($sorties[$i][1]);
    fclose($sorties[$i][2]);
    proc_close($p);
}
@unlink($depart);
sort($resultats);
$ok($resultats === ['ok', 'recent'] && $envois('tom') === 1, 'deux envois simultanés : un seul lien, un seul e-mail (' . implode(', ', $resultats) . ')');
[, $e] = $route('POST', '/admin/membres/tom/confirmation/', ['compte' => (string) $tom]);
$ok(str_contains($suivre($e), 'déjà confirmé') && $envois('tom') === 1, 'confirmation d\'un compte déjà confirmé : rien d\'envoyé');
[, $e] = $route('POST', '/admin/membres/zoe/confirmation/', ['compte' => (string) $zoe]);
$msg = Db::run('SELECT * FROM outbox WHERE to_email = ? ORDER BY id DESC', ['zoe.secret@exemple.org'])->fetch();
$ok($msg !== false && $msg['sorte'] === 'confirmation' && preg_match('#https://site\.exemple/compte/confirmer\?jeton=[a-f0-9]{64}#', (string) $msg['body_text']) === 1 && array_column($journal('membres.confirmation'), 'resultat') === ['echec', 'reussi'],
    'lien de confirmation renvoyé (APP_URL), noté au journal');
[, $e] = $route('POST', '/admin/membres/zoe/confirmation/', ['compte' => (string) $zoe, 'retour' => '/admin/membres/?etat=attente']);
$ok($e !== null && $e->location === '/admin/membres/?etat=attente' && str_contains($suivre($e), 'vient de partir') && $envois('zoe') === 1, 'action rapide depuis la liste : retour à la même vue, double envoi refusé');
foreach (['//autre.exemple/', '/admin/membres/zoe/', 'https://autre.exemple/admin/membres/', '/admin/journal/'] as $mauvais) {
    [, $e] = $route('POST', '/admin/membres/zoe/confirmation/', ['compte' => (string) $zoe, 'retour' => $mauvais]);
    $retours[] = $e?->location;
}
$ok(array_unique($retours) === ['/admin/membres/zoe/#actions'], 'retour hors de la liste des membres : refusé, retour à la fiche');
[, $e] = $route('POST', '/admin/membres/zoe/mot-de-passe/', ['compte' => (string) $tom]);
$ok($e !== null && $e->location === '/admin/membres/' && $envois('zoe') === 1 && $envois('tom') === 1, 'numéro de compte qui ne correspond pas au pseudo : rien d\'envoyé');

// ---------------------------------------------------------------- suppression
$supprimer = static fn (string $pseudo, array $champs): array => $route('POST', '/admin/membres/' . $pseudo . '/supprimer/', $champs);
[$html] = $route('GET', '/admin/membres/lea/');
$ok(str_contains($html, 'data-confirmer="supprimer-compte"') && str_contains($html, 'href="/admin/membres/lea/supprimer/"') && str_contains($html, '<dialog') && str_contains($html, 'name="demande_le"'),
    'fiche : « Supprimer ce compte » ouvre une fenêtre (lien vers une page sans JavaScript)');
[$html, $e] = $route('GET', '/admin/membres/lea/supprimer/');
$ok($e === null && str_contains($html, 'Supprimer le compte de lea') && str_contains($html, 'name="depuis" value="page"'), 'page de confirmation sans JavaScript');
$avant = $envois('lea');
[, $e] = $supprimer('lea', ['compte' => (string) $lea, 'pseudo' => 'Lea', 'demande_le' => date('Y-m-d')]);
$html = $suivre($e);
$ok(Membres::fiche('lea') !== null && $e->location === '/admin/membres/lea/' && str_contains($html, 'Tape le pseudo exact') && str_contains($html, 'aria-invalid="true"'), 'pseudo retapé différent (« Lea ») : refusé, erreur reliée au champ');
[, $e] = $supprimer('lea', ['compte' => (string) $lea, 'pseudo' => '', 'demande_le' => date('Y-m-d')]);
$ok(Membres::fiche('lea') !== null, 'pseudo vide : refusé');
[, $e] = $supprimer('lea', ['compte' => (string) $lea, 'pseudo' => 'lea', 'demande_le' => '']);
$ok(Membres::fiche('lea') !== null && str_contains($suivre($e), 'date de la demande'), 'sans date de demande : refusé');
[, $e] = $supprimer('lea', ['compte' => (string) $lea, 'pseudo' => 'lea', 'demande_le' => date('Y-m-d', time() + 3 * 86400)]);
$ok(Membres::fiche('lea') !== null && str_contains($suivre($e), 'dans le futur'), 'date dans le futur : refusée');
[, $e] = $supprimer('lea', ['compte' => (string) $lea, 'pseudo' => 'lea', 'demande_le' => '2001-01-01', 'depuis' => 'page']);
$ok(Membres::fiche('lea') !== null && $e->location === '/admin/membres/lea/supprimer/' && str_contains($suivre($e), 'avant la création du compte'), 'date avant l\'inscription : refusée (sans JavaScript, retour à la page de confirmation)');
[, $e] = $supprimer('patron', ['compte' => (string) $patron, 'pseudo' => 'patron', 'demande_le' => date('Y-m-d')]);
$ok(Membres::fiche('patron') !== null && str_contains($suivre($e), 'administrateur ne se supprime pas'), 'compte administrateur : jamais supprimé d\'ici');
$echecsSup = array_values(array_filter($journal('membres.suppression'), static fn (array $l): bool => $l['resultat'] === 'echec'));
$ok(count($echecsSup) === 6 && $envois('lea') === $avant, 'chaque refus noté au journal (6), aucun e-mail');
// Le membre lea a des données (avis, liste) : elles partent avec lui, par le même chemin que sa propre suppression.
$jour = date('Y-m-d', time() - 86400);
[, $e] = $supprimer('lea', ['compte' => (string) $lea, 'pseudo' => 'lea', 'demande_le' => $jour]);
$html = $suivre($e);
$fin = $journal('membres.suppression');
$derniere = end($fin);
$msg = Db::run('SELECT * FROM outbox WHERE to_email = ? ORDER BY id DESC', ['lea.secret@exemple.org'])->fetch();
$ok(Membres::fiche('lea') === null && Db::run('SELECT COUNT(*) FROM membres WHERE id = ?', [$lea])->fetchColumn() == 0 && Db::run('SELECT COUNT(*) FROM membre_jetons WHERE membre_id = ?', [$lea])->fetchColumn() == 0,
    'pseudo exact et date : compte et liens effacés');
$ok($msg !== false && $msg['sorte'] === 'suppression' && $e->location === '/admin/membres/' && str_contains($html, 'Compte ' . $lea . ' supprimé'), 'e-mail « Ton compte est supprimé » en file, message dans la page');
$ok($derniere !== false && $derniere['resultat'] === 'reussi' && (int) $derniere['objet_id'] === $lea && $derniere['cause'] === 'demande écrite du ' . $jour, 'journal : suppression réussie, numéro du compte et date de la demande');
[, $e] = $supprimer('lea', ['compte' => (string) $lea, 'pseudo' => 'lea', 'demande_le' => $jour]);
$ok($e !== null && $e->location === '/admin/membres/' && Db::run('SELECT COUNT(*) FROM outbox WHERE to_email = ? AND sorte = ?', ['lea.secret@exemple.org', 'suppression'])->fetchColumn() == 1,
    'double clic sur la suppression : un seul e-mail');

// ---------------------------------------------------------------- journal
$lignes = Db::run('SELECT * FROM admin_journal')->fetchAll();
$texte = json_encode($lignes, JSON_UNESCAPED_UNICODE);
$ok(!str_contains((string) $texte, '@exemple.org') && !str_contains((string) $texte, '"tom"') && !str_contains((string) $texte, 'lea"') && !str_contains((string) $texte, 'secret'),
    'journal : ni adresse ni pseudo, numéros seulement');
$ok((static function (): bool { try { Db::run('UPDATE admin_journal SET resultat = ? WHERE action = ?', ['reussi', 'membres.suppression']); return false; } catch (PDOException) { return true; } })()
    && (static function (): bool { try { Db::run('DELETE FROM admin_journal WHERE action LIKE ?', ['membres.%']); return false; } catch (PDOException) { return true; } })(),
    'journal en ajout seul : modification et suppression refusées');
[$html] = $route('GET', '/admin/journal/?filtre=membres');
$ok(str_contains($html, 'Lien de mot de passe envoyé') && str_contains($html, 'Suppression d&#039;un compte à sa demande') && !str_contains($html, 'Entrée dans l&#039;administration')
    && str_contains($html, '<option value="membres" selected>'), 'journal filtré sur Membres');
$ok(str_contains($html, 'compte ' . $tom . ' (<a class="adm-lien" href="/admin/membres/tom/">tom</a>)') && str_contains($html, 'compte ' . $lea) && !str_contains($html, '>lea</a>'),
    'journal : pseudo rappelé à côté du numéro tant que le compte existe');
foreach (['/admin/', '/admin/journal/', '/admin/membres/', '/admin/membres/tom/', '/admin/membres/zoe/', '/admin/e-mails/'] as $p) {
    [$html] = $route('GET', $p);
    $clair[$p] = str_contains($html, '.secret@exemple.org');
}
$ok(!in_array(true, $clair, true), 'aucune adresse en clair dans les pages de l\'administration (' . implode(', ', array_keys(array_filter($clair))) . ')');

// ---------------------------------------------------------------- pagination
for ($i = 1; $i <= 30; $i++) {
    Db::run('INSERT INTO membres (email, pseudo, age_confirme_le, password_hash, confirme_le, cree_le, visibilite) VALUES (?, ?, ?, ?, ?, ?, ?)',
        ['m' . $i . '.secret@exemple.org', sprintf('membre%02d', $i), now(), 'x', now(), date('Y-m-d H:i:s', time() - 86400 + $i * 60), 'amis']);
}
$total = (int) Db::run('SELECT COUNT(*) FROM membres')->fetchColumn();
[$html] = $route('GET', '/admin/membres/');
[$html2] = $route('GET', '/admin/membres/?page=2');
[, $e3] = $route('GET', '/admin/membres/?page=9');
$ok(substr_count($html, 'class="is-main"') === 25 && substr_count($html2, 'class="is-main"') === $total - 25 && str_contains($html, '1 à 25</strong> sur ' . $total)
    && str_contains($html, 'rel="next"') && str_contains($html2, 'rel="prev"') && strpos($html, 'membre30') < strpos($html, 'membre29') && $e3 !== null && $e3->status === 404,
    'pagination par 25, plus récents d\'abord, page hors limites en 404');
$ok(!str_contains($html . $html2, '.secret@exemple.org'), 'pagination : aucune adresse en clair');

// La file n'envoie rien en partant (sinon data/mail.log du dépôt).
Db::run('DELETE FROM outbox');
@unlink($base);
@unlink($base . '-wal');
@unlink($base . '-shm');
@unlink(Taches::$fichier);
fwrite(STDOUT, PHP_EOL . ($echecs === 0 ? 'Membres de l\'administration : tous les cas passent.' : "$echecs cas en échec.") . PHP_EOL);
exit($echecs === 0 ? 0 : 1);
