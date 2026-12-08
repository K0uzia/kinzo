<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

/**
 * Refonte des parcours, gros changements (décision du 2026-12-08, docs/maquettes/refonte-parcours/) sur une base SQLite
 * temporaire, sans appel réseau. php tests/RefonteTest.php (code de sortie 1 si un cas échoue).
 * Couvre : en-tête de 5 entrées et lien direct vers la recherche, plus de volet « Menu » ; barre du bas (Accueil, Ma
 * liste, Découvrir, Amis, Moi) ; entrée de l'espace courante sur toutes ses pages ; sous-navigation Ma liste.
 */

ob_start(); // session et en-têtes en ligne de commande
$base = sys_get_temp_dir() . '/refonte-test-' . bin2hex(random_bytes(4)) . '.sqlite';
$_ENV['APP_ENV'] = 'local';
$_ENV['APP_KEY'] = str_repeat('ef', 32); // clé de test, jamais une vraie clé
$_ENV['APP_URL'] = 'https://site.exemple';
$_ENV['DB_DSN'] = 'sqlite:' . $base;
$_ENV['TMDB_API_READ'] = '';
$_ENV['TMDB_API_KEY'] = '';
require dirname(__DIR__) . '/app/bootstrap.php';

use App\Calendrier\CalendrierController;
use App\Communaute\CommunauteController;
use App\Core\Db;
use App\Defis\DefisController;
use App\Listes\ListesController;
use App\Core\HttpException;
use App\Core\Migrator;
use App\Legal\LegalController;
use App\Membre\MembreAuth;

Migrator::run();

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
/** Page rendue à une adresse (REQUEST_URI posé, requête GET). */
$page = static function (string $adresse, callable $action, array $get = []) use ($appeler): array {
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_SERVER['REQUEST_URI'] = $adresse . ($get !== [] ? '?' . http_build_query($get) : '');
    $_GET = $get;
    $_POST = [];
    return $appeler($action);
};
/** Partie d'une page entre deux marques (en-tête, barre du bas). */
$entre = static fn (string $html, string $debut, string $fin): string => (string) strstr((string) strstr($html, $debut), $fin, true);
$_SERVER['HTTP_HOST'] = 'site.exemple';
$mdp = 'quatre chats sur le toit';
foreach (['alex', 'lea', 'max'] as $p) {
    Db::insert('INSERT INTO membres (email, pseudo, age_confirme_le, password_hash, confirme_le, cree_le) VALUES (?, ?, ?, ?, ?, ?)',
        [$p . '@exemple.org', $p, now(), password_hash($mdp, PASSWORD_ARGON2ID), now(), now()]);
}
$ok(MembreAuth::connexion('alex@exemple.org', $mdp) === 'ok', 'compte alex connecté');

// ---------------------------------------------------------------- A et D : en-tête, barre du bas
[$html] = $page('/plan-du-site/', [LegalController::class, 'plan']);
$menu = $entre($html, '<nav class="menu"', '</nav>');
preg_match_all('#<a href="([^"]+)"[^>]*>([^<]+)#', $menu, $m);
$ok(array_combine($m[1], $m[2]) === ['/' => 'Accueil', '/liste/' => 'Ma liste', '/ce-soir/' => 'Ce soir', '/incontournables/' => 'Découvrir', '/amis/' => 'Amis', '/recherche/' => 'Recherche'],
    'en-tête : Accueil, Ma liste, Ce soir, Découvrir, Amis, et le lien direct vers la page de recherche');
$ok(str_contains($html, 'href="/recherche/" aria-label="Rechercher" data-recherche-ouvrir'), 'en-tête : la loupe reste (fenêtre de recherche)');
$ok(!str_contains($html, 'menu-mobile') && !str_contains($html, 'Toutes mes pages'), 'en-tête : plus de volet « Menu »');
$bas = $entre($html, '<nav class="onglets"', '</nav>');
preg_match_all('#<a href="([^"]+)"[^>]*>.*?<span>([^<]+)</span></a>#s', $bas, $m);
$ok(array_combine($m[1], $m[2]) === ['/' => 'Accueil', '/liste/' => 'Ma liste', '/incontournables/' => 'Découvrir', '/amis/' => 'Amis', '/@alex/' => 'Moi'],
    'barre du bas : Accueil, Ma liste, Découvrir, Amis, Moi (vers son profil), sans Recherche');
$ok(str_contains($bas, 'onglets__avatar'), 'barre du bas : « Moi » porte l\'avatar dessiné');
$ok(str_contains($html, '<summary class="avatar" aria-label="Menu du compte">') && str_contains($html, '>Mon profil</a>') && str_contains($html, '>Se déconnecter</button>'),
    'menu du compte de l\'avatar gardé');

[$html] = $page('/calendrier/', [CalendrierController::class, 'page']);
$ok(str_contains($entre($html, '<nav class="menu"', '</nav>'), '<a href="/liste/" aria-current="true">Ma liste'), 'calendrier : « Ma liste » courante dans l\'en-tête (même espace)');
$ok(str_contains($html, 'class="conteneur profil-onglets sous-nav" aria-label="Ma liste"'), 'calendrier : sous-navigation Ma liste');
$ok(str_contains($html, '<a href="/calendrier/" aria-current="page">Calendrier'), 'calendrier : onglet Calendrier courant');
$ok(preg_match('#<li><a href="/">Accueil</a></li>\s*<li><a href="/liste/">Ma liste</a></li>#', $html) === 1, 'calendrier : fil d\'Ariane « Accueil › Ma liste › Calendrier »');

// ---------------------------------------------------------------- B : Défis rangé sous Découvrir
foreach ([['/incontournables/', [ListesController::class, 'index'], 'Incontournables'], ['/explorer/', [CommunauteController::class, 'explorer'], 'Listes des membres'], ['/defis/', [DefisController::class, 'index'], 'Défis']] as [$adresse, $action, $nom]) {
    [$html, $e] = $page($adresse, $action);
    $sous = $entre($html, '<nav class="conteneur profil-onglets sous-nav sous-nav--centree" aria-label="Découvrir">', '</nav>');
    preg_match_all('#<a href="([^"]+)"#', $sous, $m);
    $ok($e === null && $m[1] === ['/incontournables/', '/explorer/', '/defis/'] && str_contains($sous, '<a href="' . $adresse . '" aria-current="page">' . $nom),
        $adresse . ' : sous-navigation Découvrir (Incontournables, Listes des membres, Défis), onglet courant marqué');
    $ok(str_contains($entre($html, '<nav class="menu"', '</nav>'), '<a href="/incontournables/"' . ($adresse === '/incontournables/' ? ' aria-current="page"' : ' aria-current="true"') . '>Découvrir'),
        $adresse . ' : « Découvrir » courante dans l\'en-tête');
}
$ok(!str_contains($entre($html, '<nav class="menu"', '</nav>'), '/defis/'), 'en-tête : « Défis » n\'y est plus (rangé sous Découvrir)');

// ---------------------------------------------------------------- F : favoris d'un profil
$id = static fn (string $p): int => (int) Db::run('SELECT id FROM membres WHERE pseudo = ?', [$p])->fetchColumn();
[, $e] = $page('/favoris/', [CommunauteController::class, 'favoris'], ['type' => 'film']);
$ok($e !== null && $e->status === 301 && $e->location === '/@alex/favoris/?type=film', '/favoris/ : 301 vers /@alex/favoris/ pour le membre, filtre gardé');
[$html, $e] = $page('/@alex/favoris/', static fn () => CommunauteController::favorisProfil('alex'));
$ok($e === null && str_contains($html, '>Mes favoris</h1>') && str_contains($html, 'Rien de côté pour l\'instant') && str_contains($html, '<a href="/@alex/favoris/" aria-current="page">'),
    '/@alex/favoris/ chez soi : « Mes favoris », tête et onglet courant du profil');
[, $e] = $page('/@lea/favoris/', static fn () => CommunauteController::favorisProfil('lea'));
$ok($e !== null && $e->status === 404, '/@lea/favoris/ : profil réservé aux amis, 404 pour un membre qui n\'est pas son ami');
[, $e] = $page('/@inconnu/favoris/', static fn () => CommunauteController::favorisProfil('inconnu'));
$ok($e !== null && $e->status === 404 && $e->getMessage() === App\Social\Profils::INTROUVABLE, '/@inconnu/favoris/ : même 404 qu\'un profil fermé');
App\Social\Amis::demander($id('alex'), 'lea');
App\Social\Amis::repondre($id('lea'), $id('alex'), true);
[$html, $e] = $page('/@lea/favoris/', static fn () => CommunauteController::favorisProfil('lea'));
$ok($e === null && str_contains($html, '>Favoris de lea</h1>') && str_contains($html, 'lea n\'a encore rien mis de côté') && str_contains($html, '<a href="/@lea/vs/">Comparer'),
    '/@lea/favoris/ entre amis : « Favoris de lea », état vide propre, onglets d\'un ami');
$ok(str_contains($entre($html, '<nav class="menu"', '</nav>'), '<a href="/amis/" aria-current="true">Amis'), 'favoris d\'un ami : « Amis » courante dans l\'en-tête');
Db::run("UPDATE membres SET visibilite = 'prive' WHERE pseudo = 'lea'");
[, $e] = $page('/@lea/favoris/', static fn () => CommunauteController::favorisProfil('lea'));
$ok($e !== null && $e->status === 404, '/@lea/favoris/ : profil devenu privé, 404 même pour un ami');
Db::run("UPDATE membres SET visibilite = 'amis' WHERE pseudo = 'lea'");

// ---------------------------------------------------------------- nettoyage
set_error_handler(static fn (): bool => true);
foreach (glob($base . '*') ?: [] as $fichier) {
    unlink($fichier);
}
restore_error_handler();
ob_end_flush();
fwrite(STDOUT, ($echecs === 0 ? 'Tous les cas passent.' : $echecs . ' cas en échec.') . PHP_EOL);
exit($echecs === 0 ? 0 : 1);
