<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

/**
 * Tests des finitions de la V1 (lot G) sur une base SQLite temporaire, sans appel réseau.
 * php tests/FinitionsV1Test.php (code de sortie 1 si un cas échoue).
 * Couvre : choix du thème (F36) et des raccourcis clavier (F32) dans Réglages, absents sans JavaScript (attribut hidden
 * dans le HTML servi) ; raccourcis annoncés sur la page Accessibilité ; règles du script des raccourcis (jamais dans un
 * champ, jamais avec Ctrl, Alt ou Cmd, désactivables, aucune construction de HTML) ; lien « Importer mon historique » des
 * états vides de Ma liste (F31) ; politique de confidentialité à jour des traitements de la V1 (amis, import, récap),
 * durées lues dans la configuration réelle.
 */

ob_start(); // session et en-têtes en ligne de commande
$base = sys_get_temp_dir() . '/finitions-v1-test-' . bin2hex(random_bytes(4)) . '.sqlite';
$_ENV['APP_ENV'] = 'local';
$_ENV['APP_KEY'] = str_repeat('cd', 32); // clé de test, jamais une vraie clé
$_ENV['APP_URL'] = 'https://site.exemple';
$_ENV['DB_DSN'] = 'sqlite:' . $base;
$_ENV['IMAGES_DIR'] = $base . '-images'; // images du test (marque de panne de TMDB comprise), jamais data/images
$_ENV['TMDB_API_READ'] = '';
$_ENV['TMDB_API_KEY'] = '';
require dirname(__DIR__) . '/app/bootstrap.php';

use App\Calendrier\Calendrier;
use App\Core\Db;
use App\Core\HttpException;
use App\Core\Migrator;
use App\Import\Import;
use App\Legal\LegalController;
use App\Membre\MembreAuth;
use App\Membre\MembreController;
use App\Suivi\PagesController;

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
$_SERVER['HTTP_HOST'] = 'site.exemple';
$_SERVER['REQUEST_METHOD'] = 'GET';
$_GET = [];
$mdp = 'quatre chats sur le toit';
Db::insert('INSERT INTO membres (email, pseudo, age_confirme_le, password_hash, confirme_le, cree_le) VALUES (?, ?, ?, ?, ?, ?)',
    ['alex@exemple.org', 'alex', now(), password_hash($mdp, PASSWORD_ARGON2ID), now(), now()]);
$ok(MembreAuth::connexion('alex@exemple.org', $mdp) === 'ok', 'compte alex connecté');

// ---------------------------------------------------------------- Réglages : thème (F36) et raccourcis (F32)
$_SERVER['REQUEST_URI'] = '/reglages/';
[$html] = $appeler([MembreController::class, 'compte']);
$ok(str_contains($html, '<h2 class="mbr-section__titre" id="t-preferences">Préférences</h2>') && str_contains($html, 'href="#preferences">Préférences</a>'), 'Réglages : rubrique Préférences et son lien dans le sommaire');
$ok(str_contains($html, 'name="theme" value="dark" data-affichage="theme" checked') && str_contains($html, 'name="theme" value="light" data-affichage="theme">'), 'F36 : choix Salle ou Jour, sombre coché par défaut (réglages d\'affichage du compte, aussi sans JavaScript)');
$ok(str_contains($html, 'src="/assets/img/theme-salle.svg"') && str_contains($html, 'src="/assets/img/theme-jour.svg"') && is_file(ROOT . '/public/assets/img/theme-salle.svg') && is_file(ROOT . '/public/assets/img/theme-jour.svg'), 'F36 : chaque thème montré en vignette (fichiers présents)');
$ok(preg_match('#<div class="mbr-prefs__clavier" data-raccourcis-reglage hidden>#', $html) === 1 && str_contains($html, 'id="pref-raccourcis"') && str_contains($html, '<kbd>/</kbd>') && str_contains($html, '<kbd>V</kbd>'), 'F32 : case « Raccourcis clavier » et aide, cachées sans JavaScript');
$ok(str_contains($html, 'href="/calendrier/#recap"'), 'Réglages : le récap par e-mail renvoie à sa page (Calendrier)');
$ok(preg_match('#<form class="mbr-form" method="post" action="/compte/affichage/" data-affichage-formulaire>(?:(?!</form>).)*name="theme"#s', $html) === 1, 'F36 : le choix du thème part avec les réglages d\'affichage du compte (App\Membre\Preferences)');

// ---------------------------------------------------------------- scripts : thème et raccourcis
$theme = (string) file_get_contents(ROOT . '/public/assets/js/theme.js');
$raccourcis = (string) file_get_contents(ROOT . '/public/assets/js/raccourcis.js');
$ok(str_contains($theme, "'kinzo-theme'") && str_contains($theme, '[data-theme-choix]') && !str_contains($theme, 'document.cookie'), 'F36 : même stockage que le bouton de l\'en-tête (kinzo-theme), sans cookie');
$ok(str_contains($raccourcis, 'e.ctrlKey || e.altKey || e.metaKey') && str_contains($raccourcis, "input, textarea, select") && str_contains($raccourcis, "dialog[open]"), 'F32 : jamais avec Ctrl, Alt ou Cmd, jamais dans un champ, jamais avec une fenêtre ouverte');
$ok(str_contains($raccourcis, "'kinzo-raccourcis'") && str_contains($raccourcis, "!== '0'") && str_contains($raccourcis, 'aria-keyshortcuts'), 'F32 (WCAG 2.1.4) : désactivables, choix gardé dans le navigateur, annoncés par aria-keyshortcuts');
$ok(preg_match('/innerHTML|outerHTML|insertAdjacentHTML|DOMParser|eval\(|document\.write/', $raccourcis . $theme) === 0, 'scripts : aucune construction de HTML ni évaluation de code');
$ok(!str_contains($raccourcis, "\u{2014}") && !str_contains($raccourcis, "\u{2013}"), 'scripts : aucun tiret cadratin ni demi-cadratin');

// ---------------------------------------------------------------- Accessibilité : raccourcis annoncés
[$html] = $appeler([LegalController::class, 'accessibility']);
$ok(str_contains($html, '<h2 id="a-raccourcis">Raccourcis clavier</h2>') && str_contains($html, 'Tu peux les couper dans Réglages'), 'Accessibilité : raccourcis décrits, avec la façon de les couper');

// ---------------------------------------------------------------- États vides (F31)
$_SERVER['REQUEST_URI'] = '/liste/';
[$html] = $appeler([PagesController::class, 'liste']);
$ok(str_contains($html, 'Ta liste est vide') && str_contains($html, 'href="/reglages/import/">Importer mon historique<') && substr_count($html, 'class="bouton"') === 1, 'Ma liste vide : « Remplir en 2 minutes » seul bouton principal, lien « Importer mon historique »');
$ok(\App\Import\ImportController::page() === '/reglages/import/', 'import : adresse de la page d\'import');
$accueil = App\Core\View::capture('suivi/accueil', ['pseudo' => 'alex', 'retour' => '/', 'pourToi' => [], 'encours' => [], 'avoir' => [],
    'semaine' => ['minutes' => 0, 'episodes' => 0, 'films' => 0], 'statuts' => []]);
$ok(str_contains($accueil, 'Tes premiers pas') && str_contains($accueil, 'href="/reglages/import/">Importer mon historique<') && !str_contains($accueil, 't-sorties'), 'accueil vide : lien « Importer mon historique », pas de sorties de la semaine');

// ---------------------------------------------------------------- Politique de confidentialité
[$html] = $appeler([LegalController::class, 'privacy']);
$texte = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
$ok(!str_contains($texte, 'fonction à venir') && str_contains($texte, '« vu avec »') && str_contains($texte, 'Qui voit ton profil') && str_contains($texte, 'pendant 30 jours'), 'confidentialité : amis, demandes, blocages et « vu avec », visibles selon le profil, délai des demandes refusées');
$ok((int) Import::reglage('conservation_jours') === 30 && str_contains($texte, '30 jours après sa fin') && str_contains($texte, 'jamais gardé') && str_contains($texte, 'empreinte'), 'confidentialité : import (fichier jamais gardé, compte rendu 30 jours comme config/import.php, empreintes gardées avec le compte)');
$ok((int) Calendrier::reglage('desinscription_jours') === 60 && str_contains($texte, 'Récap du calendrier par e-mail') && str_contains($texte, 'marche 60 jours') && str_contains($texte, 'Sur quelle base') && str_contains($texte, 'ta demande'), 'confidentialité : récap (finalité, base : ta demande, adresse du compte, liens de 60 jours comme config/calendrier.php)');
$ok(str_contains($texte, 'raccourcis clavier') && !str_contains($texte, "\u{2014}") && !str_contains($texte, "\u{2013}"), 'confidentialité : préférence des raccourcis dans le navigateur ; aucun tiret cadratin ni demi-cadratin');

// ---------------------------------------------------------------- Plan du site (retour de l'humain du 2026-12-08)
$_SERVER['REQUEST_URI'] = '/plan-du-site/';
[$html] = $appeler([LegalController::class, 'plan']);
$ok(str_contains($html, '<meta name="robots" content="noindex">') && str_contains($html, 'href="/liste/">Ma liste</a>') && str_contains($html, 'href="/@alex/">Mon profil</a>') && str_contains($html, 'href="/reglages/import/">Importer mon historique</a>'),
    'plan du site, membre : ses pages (Ma liste, profil, import), page en noindex');
$ok(str_contains($html, '<a class="pied__plan" href="/plan-du-site/" aria-current="page">Plan du site</a>'), 'pied de page : lien « Plan du site », marqué page courante sur le plan');
$session = $_SESSION;
$_SESSION = [];
[$html] = $appeler([LegalController::class, 'plan']);
$_SESSION = $session;
$ok(preg_match('#<link rel="canonical" href="[^"]*/plan-du-site/">#', $html) === 1 && !str_contains($html, 'noindex') && str_contains($html, '>Créer mon compte</a>') && str_contains($html, 'href="/mentions/">Mentions légales</a>') && !str_contains($html, 'href="/liste/">'),
    'plan du site, visiteur : pages publiques et entrées du compte, indexable (canonique)');
ob_start();
LegalController::sitemap();
$ok(str_contains((string) ob_get_clean(), '/plan-du-site/</loc>'), 'plan du site : dans sitemap.xml, comme les pages légales');
$_SERVER['REQUEST_URI'] = '/page-inexistante/';
[$html] = $appeler(static fn () => LegalController::errorPage(404));
$ok(substr_count($html, 'href="/plan-du-site/"') === 2, 'page 404 : « Plan du site » dans les suggestions et au pied de page');

// ---------------------------------------------------------------- nettoyage
set_error_handler(static fn (): bool => true);
foreach (glob($base . '*') ?: [] as $fichier) {
    unlink($fichier);
}
restore_error_handler();
ob_end_flush();
fwrite(STDOUT, ($echecs === 0 ? 'Tous les cas passent.' : "$echecs cas en échec.") . PHP_EOL);
exit($echecs === 0 ? 0 : 1);
