<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

/**
 * Réglages d'affichage (App\Membre\Preferences, migration 540) sur une base SQLite temporaire :
 *   php tests/PreferencesTest.php        (code de sortie 1 si un cas échoue)
 * Couvre : liste blanche des valeurs, enregistrement et relecture, envoi du formulaire et du panneau (jeton, origine),
 * rendu de <html> avant le premier affichage (membre avec et sans réglages, visiteur), Réglages sans JavaScript, export,
 * suppression du compte.
 */

ob_start(); // la session et ses en-têtes en ligne de commande
$base = sys_get_temp_dir() . '/preferences-test-' . bin2hex(random_bytes(4)) . '.sqlite';
$_ENV['APP_ENV'] = 'local';
$_ENV['APP_KEY'] = str_repeat('cd', 32); // clé de test, jamais une vraie clé
$_ENV['APP_URL'] = 'https://site.exemple';
$_ENV['DB_DSN'] = 'sqlite:' . $base;
$_ENV['IMAGES_DIR'] = $base . '-images'; // images du test (marque de panne de TMDB comprise), jamais data/images
require dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\Csrf;
use App\Core\Db;
use App\Core\HttpException;
use App\Core\Migrator;
use App\Core\View;
use App\Membre\MembreAuth;
use App\Membre\MembreController;
use App\Membre\Preferences as P;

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
Csrf::$onReject = static function (int $statut, string $message): void {
    throw new HttpException($statut, $message);
};
$_SERVER['HTTP_HOST'] = 'site.exemple';
$_SERVER['HTTP_ORIGIN'] = 'https://site.exemple';
$_SERVER['REQUEST_URI'] = '/reglages/';

$mdp = 'une lampe sous la pluie';
$creer = static fn (string $pseudo): int => Db::insert('INSERT INTO membres (email, pseudo, age_confirme_le, password_hash, confirme_le, cree_le) VALUES (?, ?, ?, ?, ?, ?)',
    [$pseudo . '@exemple.org', $pseudo, now(), password_hash($mdp, PASSWORD_ARGON2ID), now(), now()]);
$camille = $creer('camille');
$noe = $creer('noe');
$poster = static function (array $champs, bool $jeton = true, bool $json = false): void {
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $_SERVER['HTTP_ACCEPT'] = $json ? 'application/json' : 'text/html';
    $_POST = $champs + ($jeton ? ['_csrf' => Csrf::token()] : []);
};
$racine = static function (string $html): string {
    return preg_match('#<html[^>]*>#', $html, $m) === 1 ? $m[0] : '';
};
$page = static fn (): string => View::capture('layout', ['content' => '<h1>Essai</h1>', 'title' => 'Essai']);

// ---------------------------------------------------------------- liste blanche
$ok(P::propre(null) === P::defaut() && P::defaut()['theme'] === 'dark' && P::defaut()['texte'] === '100', 'départ : thème sombre, texte normal, aucun réglage');
$ok(P::propre(['theme' => '<script>', 'texte' => '999', 'contraste' => 'oui', 'liens' => 1, 'inconnu' => true]) === P::defaut(), 'valeurs inconnues : celles de départ, clé inconnue ignorée');
$tout = ['theme' => 'light', 'texte' => '130', 'contraste' => true, 'liens' => true, 'espacement' => true, 'mouvement' => true, 'police' => true, 'spoilers' => true];
$ok(P::propre($tout) === $tout && P::propre(['texte' => 115])['texte'] === '115', 'valeurs connues gardées (taille en nombre ou en texte)');
$ok(P::depuisFormulaire(['texte' => '115', 'contraste' => '1', 'liens' => 'on'], ['theme' => 'light'])
    === ['theme' => 'light', 'texte' => '115', 'contraste' => true, 'liens' => false, 'espacement' => false, 'mouvement' => false, 'police' => false, 'spoilers' => false],
    'formulaire : case cochée à « 1 » seulement, case absente décochée, thème absent gardé');
$ok(P::defaut()['spoilers'] === false && P::depuisFormulaire(['spoilers' => '0'], [])['spoilers'] === false && P::depuisFormulaire(['spoilers' => '1'], [])['spoilers'] === true
    && P::attributs(['spoilers' => true]) === ['data-theme' => 'dark', 'data-pref-spoilers' => 'visibles'] && P::attributs([]) === ['data-theme' => 'dark'],
    'spoilers des épisodes : cachés au départ ; « Cacher » coché (0 après le champ caché à 1) les garde cachés, décoché (1) les montre');

// ---------------------------------------------------------------- enregistrement et relecture
$ok(P::lire($camille) === null, 'membre neuf : rien d\'enregistré (ce navigateur garde ses réglages)');
P::enregistrer($camille, ['texte' => '130', 'police' => true, 'piege' => '<b>']);
$ok(P::lire($camille) === ['theme' => 'dark', 'texte' => '130', 'contraste' => false, 'liens' => false, 'espacement' => false, 'mouvement' => false, 'police' => true, 'spoilers' => false]
    && !str_contains((string) Db::run('SELECT preferences FROM membres WHERE id = ?', [$camille])->fetchColumn(), 'piege'), 'enregistrés puis relus, nettoyés avant l\'écriture');
Db::run('UPDATE membres SET preferences = ? WHERE id = ?', ['{pas du json', $noe]);
$ok(P::lire($noe) === P::defaut(), 'valeur illisible en base : réglages de départ, jamais d\'erreur');
Db::run('UPDATE membres SET preferences = NULL WHERE id = ?', [$noe]);
$ok(P::attributs(['theme' => 'light', 'texte' => '115', 'liens' => true]) === ['data-theme' => 'light', 'data-pref-texte' => '115', 'data-pref-liens' => 'souligne'], 'attributs de html : thème, taille, réglages actifs seulement');

// ---------------------------------------------------------------- envoi (Réglages sans JavaScript, panneau)
$ok(MembreAuth::connexion('camille@exemple.org', $mdp) === 'ok', 'connexion de Camille');
$poster(['theme' => 'light', 'texte' => '115', 'contraste' => '1', 'espacement' => '1']);
[, $e] = $appeler(static fn () => MembreController::affichage());
$ok($e !== null && $e->location === '/reglages/#preferences' && P::lire($camille) === ['theme' => 'light', 'texte' => '115', 'contraste' => true, 'liens' => false, 'espacement' => true, 'mouvement' => false, 'police' => false, 'spoilers' => false],
    'formulaire sans JavaScript : enregistré, retour sur la rubrique Préférences');
$poster(['theme' => 'dark', 'texte' => '130', 'mouvement' => '1'], true, true);
[$sortie] = $appeler(static fn () => MembreController::affichage());
$json = json_decode($sortie, true);
$ok(is_array($json) && $json['ok'] === true && $json['preferences']['texte'] === '130' && P::lire($camille)['mouvement'] === true && P::lire($camille)['contraste'] === false,
    'panneau (JSON) : l\'ensemble des réglages remplace le précédent');
$avant = P::lire($camille);
$poster(['theme' => 'light', 'texte' => '100'], false);
[, $e] = $appeler(static fn () => MembreController::affichage());
$ok($e !== null && $e->status === 403 && P::lire($camille) === $avant, 'sans jeton CSRF : refusé, rien ne change');
$_SERVER['HTTP_ORIGIN'] = 'https://autre.exemple';
$poster(['theme' => 'light', 'texte' => '100']);
[, $e] = $appeler(static fn () => MembreController::affichage());
$ok($e !== null && $e->status === 403 && P::lire($camille) === $avant, 'envoi venu d\'un autre site : refusé, rien ne change');
$_SERVER['HTTP_ORIGIN'] = 'https://site.exemple';
$_SERVER['REQUEST_METHOD'] = 'GET';
$_POST = [];

// ---------------------------------------------------------------- rendu : avant le premier affichage, sur tout appareil
$html = $page();
$ok($racine($html) === '<html lang="fr" data-theme="dark" data-pref-texte="130" data-pref-mouvement="reduit" data-preferences="compte">', 'membre : réglages du compte posés sur html par le serveur');
$ok(strpos($html, 'theme.js') < strpos($html, '<body') && strpos($racine($html), 'data-pref') !== false, 'theme.js dans l\'en-tête, réglages déjà là avant le corps');
$ok(preg_match('#<button class="icone-bouton" type="button" data-affichage-ouvrir aria-expanded="false" aria-label="Réglages d\'affichage"[^>]* data-url="/compte/affichage/" data-jeton="[0-9a-f]{64}">#', $html) === 1
    && str_contains($html, 'data-script="/assets/') && str_contains($html, 'data-feuille="/assets/'), 'bouton de l\'en-tête : nom accessible, script et feuille chargés au clic, adresse d\'envoi et jeton');
$ok(!str_contains($html, 'id="affichage-panneau"'), 'panneau absent du HTML : dessiné au premier clic');
$feuille = static fn (string $h): bool => preg_match('#<link rel="stylesheet" href="/assets/[a-z/]*site\.css[^"]*">\R<link rel="stylesheet" href="/assets/[a-z/]*preferences\.css[^"]*">#', $h) === 1;
$ok($feuille($html) && !str_contains($html, 'data-feuille-preferences='), 'réglage enregistré avec le compte : preferences.css juste après site.css, dès l\'arrivée');
P::enregistrer($camille, ['theme' => 'light', 'spoilers' => true]);
$sans = $page();
$ok(!str_contains($sans, 'preferences.css">') && preg_match('#data-affichage-ouvrir[^>]* data-feuille-preferences="/assets/[a-z/]*preferences\.css[^"]*"#', $sans) === 1,
    'compte sans réglage d\'affichage (thème et spoilers à part) : preferences.css demandée par le panneau seulement');
$ok($feuille(View::capture('layout', ['content' => '<h1>Essai</h1>', 'title' => 'Essai', 'scripts' => ['/assets/js/affichage.js']])), 'page Réglages (affichage.js) : preferences.css dès l\'arrivée');
P::enregistrer($camille, ['theme' => 'dark', 'texte' => '130', 'mouvement' => true]);
$reglages = View::capture('membre/compte', ['membre' => MembreAuth::current(), 'profil' => [], 'adresse' => [], 'motDePasse' => [], 'liens' => [], 'flashes' => [], 'affichage' => P::lire($camille)]);
$ok(str_contains($reglages, 'action="/compte/affichage/"') && str_contains($reglages, 'id="pref-texte-130" name="texte" value="130" data-affichage="texte" checked')
    && str_contains($reglages, 'id="pref-mouvement" name="mouvement" value="1" data-affichage="mouvement" aria-describedby="pref-mouvement-aide" checked')
    && !str_contains($reglages, 'id="pref-contraste" name="contraste" value="1" data-affichage="contraste" aria-describedby="pref-contraste-aide" checked')
    && str_contains($reglages, 'name="theme" value="dark" data-affichage="theme" checked') && str_contains($reglages, 'Enregistrer l\'affichage'), 'Réglages sans JavaScript : formulaire coché selon le compte, bouton d\'envoi');

MembreAuth::deconnexion();
$ok(MembreAuth::connexion('noe@exemple.org', $mdp) === 'ok', 'connexion de Noé');
$noePage = $page();
$ok(str_ends_with($racine($noePage), ' data-theme="dark" data-preferences="membre">') && $feuille($noePage), 'membre sans réglages enregistrés : ceux du navigateur (theme.js, preferences.css dès l\'arrivée), envoyés au premier changement');
MembreAuth::deconnexion();
$html = $page();
$ok($racine($html) === '<html lang="fr" data-theme="dark">' && str_contains($html, 'data-affichage-ouvrir') && !str_contains($html, 'data-jeton=') && $feuille($html), 'visiteur : thème sombre, réglages du navigateur (preferences.css dès l\'arrivée), bouton sans adresse d\'envoi');

// ---------------------------------------------------------------- export et suppression
$export = MembreAuth::exporter($camille);
$ok(($export['compte']['preferences_affichage'] ?? null) === P::lire($camille) && array_key_exists('preferences_affichage', MembreAuth::exporter($noe)['compte'])
    && MembreAuth::exporter($noe)['compte']['preferences_affichage'] === null, 'export : réglages d\'affichage du compte (null s\'il n\'y en a pas)');
$ok(MembreAuth::connexion('camille@exemple.org', $mdp) === 'ok' && MembreAuth::supprimer($camille, $mdp) === [], 'suppression du compte de Camille');
$ok((int) Db::run('SELECT COUNT(*) FROM membres WHERE id = ? OR preferences LIKE ?', [$camille, '%"texte":"130"%'])->fetchColumn() === 0, 'suppression : réglages partis avec le compte');

ob_end_clean();
@unlink($base);
@unlink($base . '-wal');
@unlink($base . '-shm');
fwrite(STDOUT, $echecs === 0 ? 'Préférences : tous les cas passent.' . PHP_EOL : "Préférences : $echecs cas en échec." . PHP_EOL);
exit($echecs === 0 ? 0 : 1);
