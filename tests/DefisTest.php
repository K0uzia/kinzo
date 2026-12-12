<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

/**
 * Tests des défis (F24) et des badges (F18), V3 : calendrier de Kinzo, défis des membres (création, visibilité, 404
 * identiques), participations, progression calculée depuis les visionnages datés (période, type, genre, source, mesures),
 * classement entre amis, badges aux paliers de 25, 50 et 100 % (défis, Incontournables, listes perso), votes, favoris,
 * signalement et modération, droits des envois (CSRF, 404), export et suppression du compte, pages rendues.
 * Base SQLite temporaire, fausse source TMDB. php tests/DefisTest.php (code de sortie 1 si un cas échoue).
 */

ob_start(); // session et en-têtes en ligne de commande
$base = sys_get_temp_dir() . '/defis-test-' . bin2hex(random_bytes(4)) . '.sqlite';
$_ENV['APP_ENV'] = 'local';
$_ENV['APP_KEY'] = str_repeat('cd', 32); // clé de test, jamais une vraie clé
$_ENV['APP_URL'] = 'https://site.exemple';
$_ENV['DB_DSN'] = 'sqlite:' . $base;
$_ENV['IMAGES_DIR'] = $base . '-images'; // images du test (marque de panne de TMDB comprise), jamais data/images
$_ENV['TMDB_API_READ'] = '';
$_ENV['TMDB_API_KEY'] = '';
require dirname(__DIR__) . '/app/bootstrap.php';

use App\Communaute\CommunauteController as C;
use App\Communaute\Favoris;
use App\Communaute\ListesPerso;
use App\Communaute\Moderation;
use App\Communaute\Objets;
use App\Communaute\Votes;
use App\Core\Csrf;
use App\Core\Db;
use App\Core\FormGuard;
use App\Core\HttpException;
use App\Core\Migrator;
use App\Core\View;
use App\Defis\Badges;
use App\Defis\Defis;
use App\Defis\DefisController as D;
use App\Defis\Progression;
use App\Membre\MembreAuth;
use App\Oeuvres\Catalogue;
use App\Oeuvres\Source;
use App\Social\Amis;

Migrator::run();
$router = require dirname(__DIR__) . '/app/routes.php';

/** Films 600 à 610 (horreur : 600, 601, 602 ; familial : 603, 605 à 610 ; drame : 604), série 300 (comédie), anime 400. */
final class SourceDefis implements Source
{
    public function collection(int $id): ?array { return null; }
    public function decouvrir(string $media, array $filtres): array { return ['page' => 1, 'total_pages' => 0, 'results' => []]; }
    public function recherche(string $texte, string $type, int $page): array { return ['page' => 1, 'total_pages' => 0, 'results' => []]; }
    public function tendances(string $media): array { return ['results' => []]; }
    public function recommandations(string $media, int $id): array { return ['results' => []]; }
    public function connus(string $media): array { return ['results' => []]; }
    public function film(int $id): ?array
    {
        $genres = [600 => [27, 'Horreur'], 601 => [27, 'Horreur'], 602 => [27, 'Horreur'], 603 => [10751, 'Familial'], 604 => [18, 'Drame']][$id] ?? ($id >= 605 && $id <= 610 ? [10751, 'Familial'] : null);
        return $genres === null ? null : ['id' => $id, 'title' => 'Film ' . $id, 'release_date' => '2015-01-01', 'runtime' => 90, 'genres' => [['id' => $genres[0], 'name' => $genres[1]]], 'original_language' => 'en'];
    }
    public function serie(int $id): ?array
    {
        if ($id === 400) {
            return ['id' => 400, 'name' => 'Un Anime', 'first_air_date' => '2019-01-01', 'genres' => [['id' => 16, 'name' => 'Animation']], 'original_language' => 'ja', 'episode_run_time' => [24], 'seasons' => [['season_number' => 1, 'episode_count' => 3]]];
        }
        return $id === 300 ? ['id' => 300, 'name' => 'La Série', 'first_air_date' => '2021-01-01', 'genres' => [['id' => 35, 'name' => 'Comédie']], 'original_language' => 'fr', 'episode_run_time' => [30], 'seasons' => [['season_number' => 1, 'episode_count' => 3]]] : null;
    }
    public function saison(int $serie, int $numero): ?array { return ['episodes' => [['episode_number' => 1, 'name' => 'Un', 'runtime' => 30, 'air_date' => '2021-01-01']]]; }
    public function image(string $chemin, string $taille): ?string { return null; }
}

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
Catalogue::$source = new SourceDefis();
Csrf::$onReject = static function (int $statut, string $message): void {
    throw new HttpException($statut, $message);
};
$_SERVER['HTTP_HOST'] = 'site.exemple';
$_SERVER['HTTP_ORIGIN'] = 'https://site.exemple';
$_SERVER['REMOTE_ADDR'] = '203.0.113.9';

$mdp = 'trois films par soir au moins';
$ids = [];
foreach (['ana' => 'public', 'ben' => 'amis', 'cyd' => 'public', 'dom' => 'amis'] as $pseudo => $visibilite) {
    $ids[$pseudo] = Db::insert('INSERT INTO membres (email, pseudo, age_confirme_le, password_hash, confirme_le, cree_le, visibilite) VALUES (?, ?, ?, ?, ?, ?, ?)',
        [$pseudo . '@exemple.org', $pseudo, now(), password_hash($mdp, PASSWORD_ARGON2ID), now(), now(), $visibilite]);
}
['ana' => $ana, 'ben' => $ben, 'cyd' => $cyd, 'dom' => $dom] = $ids;
Amis::demander($ana, 'ben');
Amis::repondre($ben, $ana, true);
Amis::demander($ana, 'dom');
Amis::repondre($dom, $ana, true);
$connecter = static function (string $pseudo) use ($mdp): bool {
    FormGuard::clear('membre-connexion');
    return MembreAuth::connexion($pseudo . '@exemple.org', $mdp) === 'ok';
};
$post = static function (array $champs, bool $jeton = true): void {
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $_POST = $champs + ($jeton ? ['_csrf' => Csrf::token()] : []);
};
$get = static function (string $uri, array $query = []): void {
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_SERVER['REQUEST_URI'] = $uri;
    $_GET = $query;
    $_POST = [];
};
/** Zones d'une page rendue (zones.js), dans l'ordre : nom => HTML de la zone. @return array<string, string> */
$zones = static function (string $html): array {
    $doc = new DOMDocument();
    $avant = libxml_use_internal_errors(true);
    $doc->loadHTML('<?xml encoding="utf-8"?>' . $html);
    libxml_clear_errors();
    libxml_use_internal_errors($avant);
    $sortie = [];
    foreach ((new DOMXPath($doc))->query('//*[@data-zone]') ?: [] as $z) {
        if ($z instanceof DOMElement) {
            $sortie[$z->getAttribute('data-zone')] = (string) $doc->saveHTML($z);
        }
    }
    return $sortie;
};
$voir = static function (int $membre, string $media, int $tmdb, string $quand, ?int $episode = null): void {
    Db::run('INSERT INTO visionnages (membre_id, media, tmdb_id, saison, episode, passage, vu_le) VALUES (?, ?, ?, ?, ?, 1, ?)', [$membre, $media, $tmdb, $episode !== null ? 1 : null, $episode, $quand]);
    // Suivi tenu comme par une coche : film vu, série en cours.
    if (Db::run('SELECT 1 FROM suivis WHERE membre_id = ? AND media = ? AND tmdb_id = ?', [$membre, $media, $tmdb])->fetchColumn() === false) {
        Db::run('INSERT INTO suivis (membre_id, media, tmdb_id, statut, passage, fois, maj_le, ajoute_le) VALUES (?, ?, ?, ?, 1, ?, ?, ?)', [$membre, $media, $tmdb, $media === 'film' ? 'vu' : 'en_cours', $media === 'film' ? 1 : 0, now(), now()]);
    }
    Progression::oublier();
};
foreach ([600, 601, 602, 603, 604] as $f) {
    Catalogue::film($f);
}
Catalogue::serie(300);
Catalogue::serie(400);
$aujourdhui = date('Y-m-d');
$maintenant = now();
$hier = date('Y-m-d H:i:s', time() - 86400 * 40);

$ok(Defis::actif(), 'migration 510 appliquée : défis actifs');

// ---------------------------------------------------------------- calendrier de Kinzo
$cal = Defis::calendrier();
$ok(count($cal) === 12 && isset($cal[10]) && $cal[10]['slug'] === 'octobre-horreur', 'calendrier : 12 mois valides, octobre de l\'horreur');
$an = (int) date('Y');
$oct = Defis::kinzo('octobre-horreur-' . $an);
$ok($oct !== null && $oct['debut'] === $an . '-10-01' && $oct['fin'] === $an . '-10-31' && $oct['objectif'] === 31 && $oct['origine'] === 'kinzo', 'calendrier : adresse avec l\'année, du 1er au 31 octobre, objectif 31');
$ok(Defis::kinzo('octobre-horreur-2025') === null && Defis::kinzo('octobre-horreur-' . ($an + 2)) === null && Defis::kinzo('octobre-horreur') === null && Defis::kinzo('inconnu-' . $an) === null,
    'calendrier : année avant la première, au-delà de l\'an prochain, sans année ou défi inconnu : rien');
$ok(Defis::kinzoDuMois(2027, 2)['fin'] === '2027-02-28' && Defis::periode(Defis::kinzoDuMois(2027, 2)) === 'Du 1er au 28 février 2027', 'calendrier : fin du mois exacte, période écrite');
$ok(count(Defis::prochains()) === 12 && Defis::prochains()[0]['debut'] === date('Y-m-01'), 'calendrier : 12 mois à partir du mois en cours');
$ok(!str_contains(implode(' ', array_column($cal, 'nom')) . implode(' ', array_column($cal, 'phrase')), "\u{2014}") && !str_contains(implode(' ', array_column($cal, 'phrase')), "\u{2013}"), 'calendrier : aucun tiret cadratin ni demi-cadratin');

// ---------------------------------------------------------------- création et validation
$base1 = ['nom' => 'Frissons', 'description' => 'Peur garantie.', 'debut' => $aujourdhui, 'fin' => date('Y-m-d', strtotime('+20 days')), 'mesure' => 'titres', 'objectif' => '4', 'type' => 'film', 'genre' => 'horreur', 'base' => '', 'visibilite' => 'public', 'sur_profil' => '1'];
$r = Defis::creer($ana, $base1);
$public = $r['defi'];
$ok($r['etat'] === 'ok' && preg_match('/^frissons-[a-z2-9]{5}$/', $public['slug']) === 1 && Defis::participe($ana, $public), 'création : slug du nom et 5 caractères au hasard, l\'auteur fait partie du défi');
$ok(Defis::kinzo($public['slug']) === null, 'création : l\'adresse d\'un défi de membre n\'a jamais la forme d\'un défi de Kinzo');
$err = static fn (array $champs): array => Defis::creer($ana, $champs + $base1)['erreurs'];
$ok(isset($err(['nom' => '  '])['nom'], $err(['debut' => '2020-01-01'])['debut'], $err(['fin' => '2020-01-01'])['fin'], $err(['objectif' => '0'])['objectif'], $err(['objectif' => '1001'])['objectif'], $err(['objectif' => '3,5'])['objectif']),
    'création : nom vide, début passé, fin avant le début, objectif hors de 1 à 1000 ou non entier refusés');
$ok(isset($err(['mesure' => 'episodes'])['mesure'], $err(['genre' => 'inconnu'])['genre'], $err(['type' => 'livre'])['type'], $err(['visibilite' => 'tous'])['visibilite'], $err(['debut' => '2026-02-30'])['debut']),
    'création : épisodes de films, genre, type et visibilité hors liste blanche, date impossible refusés');
$ok(isset($err(['fin' => date('Y-m-d', strtotime('+400 days'))])['fin']), 'création : un défi dure un an au plus');
$sansChoix = Defis::creer($ana, array_diff_key($base1, ['visibilite' => 1]) + ['nom' => 'Sans choix']);
$ok($sansChoix['defi']['visibilite'] === 'prive', 'création : sans choix, défi privé (jamais public par défaut)');
$listeBen = ListesPerso::creer($ben, ['nom' => 'Ma liste', 'visibilite' => 'amis'])['liste'];
$ok(isset($err(['base' => 'liste:' . $listeBen['id']])['base']), 'création : la liste d\'un autre ne sert pas de base');
$listeAna = ListesPerso::creer($ana, ['nom' => 'Entre nous', 'visibilite' => 'amis'])['liste'];
$ok(isset($err(['base' => 'liste:' . $listeAna['id'], 'genre' => ''])['visibilite']), 'création : un défi tiré d\'une liste entre amis ne peut pas être public');
$prive = Defis::creer($ana, ['nom' => 'Rien que moi', 'visibilite' => 'prive'] + $base1)['defi'];
$amis = Defis::creer($ana, ['nom' => 'Entre amis', 'visibilite' => 'amis', 'base' => 'liste:' . $listeAna['id'], 'genre' => '', 'type' => ''] + $base1)['defi'];
$ok($amis !== null && $amis['source'] === 'liste' && $amis['liste_id'] === $listeAna['id'], 'création : défi entre amis tiré de sa liste');

// ---------------------------------------------------------------- visibilité et 404 identiques
$vis = static fn (int $l, array $d): bool => Defis::visible($l, $d['slug']) !== null;
$ok($vis($ana, $prive) && !$vis($ben, $prive) && !$vis($cyd, $prive), 'privé : son auteur seul, pas même un ami');
$ok($vis($ben, $amis) && !$vis($cyd, $amis), 'entre amis : un ami oui, un autre membre non');
$ok($vis($cyd, $public) && $vis($ben, $public), 'public : tout membre connecté');
Amis::bloquer($cyd, $ana);
$ok(!$vis($cyd, $public), 'blocage : le défi public n\'est plus visible');
Amis::debloquer($cyd, $ana);
$get('/defis/');
[, $e] = $appeler([D::class, 'index']);
$ok($e !== null && $e->status === 303 && str_starts_with((string) $e->location, '/compte/connexion/'), 'page /defis/ sans session : renvoi vers la connexion');
$ok($connecter('cyd'), 'compte cyd connecté');
$reponses = [];
foreach (['inconnu-abcde', $prive['slug'], $amis['slug'], strtoupper($public['slug']), '..%2Fetc', 'octobre-horreur-2019', str_repeat('a', 80)] as $slug) {
    $get('/defis/' . $slug . '/');
    [, $e] = $appeler([D::class, 'defi'], $slug);
    $reponses[] = $e !== null ? $e->status . ' ' . $e->getMessage() : 'affiché';
}
$ok(array_unique($reponses) === ['404 ' . Defis::INTROUVABLE], 'défi inconnu, privé, entre amis, majuscules, chemin piégé, année fermée, trop long : même 404, même phrase');

// ---------------------------------------------------------------- envois : CSRF et droits
$post(['defi' => $public['slug'], 'retour' => '/defis/'], false);
[, $e] = $appeler([D::class, 'rejoindre']);
$ok($e !== null && $e->status === 403 && $e->getMessage() === Csrf::REFUS && !Defis::participe($cyd, $public), 'CSRF : rejoindre sans jeton, 403 générique, rien d\'écrit');
$post(['defi' => $prive['slug'], 'retour' => '/defis/']);
[, $e] = $appeler([D::class, 'rejoindre']);
$ok($e !== null && $e->status === 404 && $e->getMessage() === Defis::INTROUVABLE && !Defis::participe($cyd, $prive), 'rejoindre un défi privé d\'un autre : même 404');
foreach (['modifier' => ['nom' => 'Volé', 'visibilite' => 'prive'], 'supprimer' => []] as $action => $champs) {
    $post(['defi' => (string) $public['id']] + $champs);
    [, $e] = $appeler([D::class, $action]);
    $ok($e !== null && $e->status === 404, $action . ' le défi d\'un autre : 404');
}
$ok(Defis::parId($public['id'])['nom'] === 'Frissons', 'droits : le défi d\'ana n\'a pas bougé');
$post(['defi' => $public['slug'], 'retour' => '//autre.exemple/']);
[, $e] = $appeler([D::class, 'rejoindre']);
$ok($e !== null && $e->status === 303 && $e->location === $public['adresse'] && Defis::participe($cyd, $public), 'rejoindre : participation écrite, retour hors du site remplacé par l\'adresse du défi');
$post(['defi' => $public['slug']]);
$appeler([D::class, 'rejoindre']);
$ok((int) Db::run('SELECT COUNT(*) FROM defis_participations WHERE membre_id = ? AND defi_id = ?', [$cyd, $public['id']])->fetchColumn() === 1, 'rejoindre deux fois : une seule participation');

// ---------------------------------------------------------------- progression
$voir($cyd, 'film', 600, $maintenant);
$voir($cyd, 'film', 600, $maintenant); // revisionnage : le titre compte une fois
$voir($cyd, 'film', 604, $maintenant); // drame : hors genre
$voir($cyd, 'film', 601, $hier); // avant le début
$voir($cyd, 'serie', 300, $maintenant, 1); // série : hors type
$p = Progression::calculer($cyd, $public);
$ok($p['valeur'] === 1 && $p['part'] === 25 && count($p['titres']) === 1 && $p['titres'][0]['tmdb_id'] === 600, 'progression titres : un film d\'horreur compté une fois ; hors genre, hors type et avant le début écartés');
$voir($cyd, 'film', 601, $maintenant);
$ok(Progression::calculer($cyd, $public)['valeur'] === 2, 'progression : un nouveau film vu pendant le défi avance la barre');
// Visionnage importé sans date pendant le défi (décision du 2026-12-09) : jamais compté.
$sansDate = Db::insert('INSERT INTO visionnages (membre_id, media, tmdb_id, saison, episode, passage, vu_le) VALUES (?, ?, ?, NULL, NULL, 1, ?)', [$cyd, 'film', 602, $maintenant]);
Progression::oublier();
$avecDate = Progression::calculer($cyd, $public)['valeur'];
Db::run('UPDATE visionnages SET date_inconnue = 1 WHERE id = ?', [$sansDate]);
Progression::oublier();
$ok($avecDate === 3 && Progression::calculer($cyd, $public)['valeur'] === 2, 'progression : le même film compte daté (3), plus du tout importé sans date (2)');
Db::run('DELETE FROM visionnages WHERE id = ?', [$sansDate]);
Progression::oublier();
$episodes = Defis::creer($ben, ['nom' => 'Épisodes', 'mesure' => 'episodes', 'type' => '', 'genre' => '', 'objectif' => '3', 'visibilite' => 'amis'] + $base1)['defi'];
$voir($ben, 'serie', 300, $maintenant, 1);
$voir($ben, 'serie', 400, $maintenant, 1);
$voir($ben, 'serie', 400, $maintenant, 2);
$voir($ben, 'film', 603, $maintenant);
$pe = Progression::calculer($ben, $episodes);
$ok($pe['valeur'] === 3 && count($pe['titres']) === 2, 'progression épisodes : trois épisodes (série et anime), le film ne compte pas');
$animeSeul = Defis::creer($ben, ['nom' => 'Anime', 'mesure' => 'episodes', 'type' => 'anime', 'genre' => '', 'objectif' => '3', 'visibilite' => 'amis'] + $base1)['defi'];
$ok(Progression::calculer($ben, $animeSeul)['valeur'] === 2, 'progression : type anime, la série ne compte pas');
$heures = Defis::creer($ben, ['nom' => 'Heures', 'mesure' => 'heures', 'type' => '', 'genre' => '', 'objectif' => '2', 'visibilite' => 'amis'] + $base1)['defi'];
$ph = Progression::calculer($ben, $heures);
$ok($ph['minutes'] === 30 + 24 + 24 + 90 && $ph['valeur'] === 2 && $ph['part'] === 100, 'progression heures : durées des stats (30 + 24 + 24 + 90 min), 2 h entières');
$ok(Progression::calculer($dom, $public)['valeur'] === 0, 'progression : les visionnages d\'un autre ne comptent pas');
// Source Incontournable : seuls ses titres comptent.
Db::run('INSERT INTO listes_lectures (liste, essaye_le, reussi_le) VALUES (?, ?, ?)', ['horreur', now(), now()]);
foreach ([600, 602] as $i => $f) {
    Db::run('INSERT INTO listes_titres (liste, rang, oeuvre_id) VALUES (?, ?, (SELECT id FROM oeuvres WHERE media = ? AND tmdb_id = ?))', ['horreur', $i + 1, 'film', $f]);
}
$inc = Defis::creer($cyd, ['nom' => 'Classiques', 'base' => 'inc:horreur', 'genre' => '', 'objectif' => '2', 'visibilite' => 'public'] + $base1)['defi'];
$ok(Progression::calculer($cyd, $inc)['valeur'] === 1, 'source Incontournable : 600 compte, 601 (hors liste) non');
$get('/defis/' . $inc['slug'] . '/');
[$html, $e] = $appeler([D::class, 'defi'], $inc['slug']);
$ok($e === null && str_contains($html, 'À cocher') && str_contains($html, 'Film 602') && !str_contains($html, 'Film 600</a>'), 'page du défi : titres de la liste pas encore vus à cocher (602), le vu (600) absent');
// Zones relues sans rechargement après une coche ou un envoi (zones.js) : tout ce qui dépend de l'état est dans une zone.
$zd = $zones($html);
$ok(array_keys($zd) === ['defi-apercu', 'defi-tete', 'defi-badges', 'defi-actions', 'defi-amis', 'defi-comptes', 'defi-a-cocher'] && substr_count($html, 'data-zone=') === count($zd),
    'zones du défi : bande d\'affiches, tête et progression, badges, actions, entre amis, titres comptés, titres à cocher ; chaque nom une fois');
$ok(str_contains($zd['defi-a-cocher'], 'id="defi-a-cocher"') && str_contains($zd['defi-a-cocher'], 'Film 602') && str_contains($zd['defi-tete'], 'liste-genre__chiffre">1<'),
    'zone à cocher : liste repérée (la phrase du geste y prend la place du titre coché), 602 dedans ; tête : 1 compté');
$voir($cyd, 'film', 602, $maintenant);
$get('/defis/' . $inc['slug'] . '/');
[$html, $e] = $appeler([D::class, 'defi'], $inc['slug']);
$zd = $zones($html);
$ok($e === null && !str_contains($zd['defi-a-cocher'], 'Film 602') && str_contains($zd['defi-comptes'], 'Film 602') && str_contains($zd['defi-tete'], 'liste-genre__chiffre">2<')
    && str_contains($zd['defi-tete'], 'Défi réussi') && substr_count($zd['defi-badges'], ', gagné') === 3 && !str_contains($zd['defi-actions'], 'Cocher la suite'),
    'page relue après la coche de 602 : le titre quitte la zone à cocher pour les titres comptés, 2 sur 2, défi réussi, trois badges, plus de « Cocher la suite »');
// Coche retirée : la suite des tests garde son état.
Db::run('DELETE FROM visionnages WHERE membre_id = ? AND media = ? AND tmdb_id = ?', [$cyd, 'film', 602]);
Db::run('DELETE FROM suivis WHERE membre_id = ? AND media = ? AND tmdb_id = ?', [$cyd, 'film', 602]);
Progression::oublier();
// Source liste perso : ses titres ; liste supprimée, plus rien ne compte.
ListesPerso::ajouter($ana, $listeAna['id'], 'film', 603);
$voir($ben, 'film', 603, $maintenant);
Defis::rejoindre($ben, $amis);
$ok(Progression::calculer($ben, $amis)['valeur'] === 1, 'source liste perso : le titre de la liste compte');
ListesPerso::supprimer($ana, $listeAna['id']);
$amisApres = Defis::parId($amis['id']);
Progression::oublier();
$ok($amisApres !== null && $amisApres['liste_id'] === null && Progression::calculer($ben, $amisApres)['valeur'] === 0 && str_contains(Defis::regle($amisApres), 'supprimée'),
    'liste supprimée : le défi reste, plus rien ne compte, la règle le dit');

// ---------------------------------------------------------------- date de participation (décision du 2026-12-08)
$jour = static fn (int $j, string $heure): string => date('Y-m-d', strtotime($j . ' days')) . ' ' . $heure;
$tard = Defis::creer($ben, ['nom' => 'Rejoint en route', 'genre' => '', 'objectif' => '4', 'visibilite' => 'public'] + $base1)['defi'];
Db::run('UPDATE defis SET debut = ?, cree_le = ? WHERE id = ?', [date('Y-m-d', strtotime('-10 days')), $jour(-6, '20:00:00'), $tard['id']]);
$tard = Defis::parId($tard['id']);
Defis::rejoindre($dom, $tard);
Db::run('UPDATE defis_participations SET rejoint_le = ? WHERE membre_id = ? AND defi_id = ?', [$jour(-3, '15:00:00'), $dom, $tard['id']]);
$voir($dom, 'film', 603, $jour(-4, '23:30:00')); // la veille du jour où il a rejoint
$voir($dom, 'film', 604, $jour(-3, '08:00:00')); // le jour même, avant l'heure
$pt = Progression::calculer($dom, $tard);
$ok($pt['valeur'] === 1 && array_column($pt['titres'], 'tmdb_id') === [604], 'participation : vu la veille du jour où il a rejoint, pas compté ; le jour même (avant l\'heure), compté');
$ok(Defis::rejointLe($dom, $tard) === date('Y-m-d', strtotime('-3 days')) && Defis::rejointLe($cyd, $tard) === null && Progression::calculer($cyd, $tard)['valeur'] === 0,
    'participation : jour où il a rejoint ; qui n\'y participe pas, rien ne compte');
$voir($ben, 'film', 601, $jour(-8, '21:00:00')); // pendant le défi, avant son lancement
$voir($ben, 'film', 602, $jour(-6, '09:00:00')); // jour du lancement
$idsBen = static fn (): array => array_map(static fn (array $t): int => $t['tmdb_id'], Progression::calculer($ben, Defis::parId($tard['id']))['titres']);
$avant = $idsBen();
sort($avant);
$ok($avant === [602, 603], 'auteur : compté à partir du jour du lancement (602 ce jour-là, 603 aujourd\'hui), pas avant (601)');
Defis::quitter($ben, $tard);
Defis::rejoindre($ben, $tard);
$apres = $idsBen();
sort($apres);
$ok($apres === [602, 603], 'auteur : quitter puis revenir, toujours compté depuis le lancement');
Badges::actualiser($dom);
Db::run('UPDATE defis_participations SET rejoint_le = ? WHERE membre_id = ? AND defi_id = ?', [$maintenant, $dom, $tard['id']]);
Progression::oublier();
Badges::actualiser($dom);
$ok(Progression::calculer($dom, $tard)['valeur'] === 0 && array_map('intval', Db::run('SELECT palier FROM badges WHERE membre_id = ? AND sorte = ? AND cle = ?', [$dom, 'defi', (string) $tard['id']])->fetchAll(PDO::FETCH_COLUMN)) === [25],
    'badges : un badge gagné reste, même si la progression retombe');

// ---------------------------------------------------------------- à venir, fini
$avenir = Defis::creer($ana, ['nom' => 'Plus tard', 'debut' => date('Y-m-d', strtotime('+5 days')), 'fin' => date('Y-m-d', strtotime('+9 days'))] + $base1)['defi'];
$ok(Defis::etat($avenir) === 'a_venir' && Defis::temps($avenir) === 'Commence dans 5 jours' && Progression::calculer($ana, $avenir)['valeur'] === 0 && Defis::rejoindre($cyd, $avenir)['etat'] === 'ok',
    'défi à venir : rien ne compte encore, on peut le rejoindre d\'avance');
Db::run('UPDATE defis SET debut = ?, fin = ? WHERE id = ?', [date('Y-m-d', strtotime('-10 days')), date('Y-m-d', strtotime('-1 day')), $avenir['id']]);
$fini = Defis::parId($avenir['id']);
$ok(Defis::etat($fini) === 'fini' && Defis::rejoindre($dom, $fini)['etat'] === 'refuse' && !Defis::participe($dom, $fini), 'défi fini : on ne le rejoint plus');

// ---------------------------------------------------------------- classement entre amis
Defis::rejoindre($ana, $public);
Defis::rejoindre($dom, $public);
$voir($dom, 'film', 600, $maintenant);
$voir($dom, 'film', 601, $maintenant);
$voir($ana, 'film', 602, $maintenant);
$c = Progression::classement($ana, $public);
$ok(array_column($c, 'pseudo') === ['dom', 'ana'] && array_column($c, 'rang') === [1, 2] && $c[1]['moi'], 'classement : ana et ses amis inscrits, rangés par valeur ; cyd (pas ami) absent');
$voir($ana, 'film', 600, $maintenant);
$c = Progression::classement($ana, $public);
$ok(array_column($c, 'rang') === [1, 1], 'classement : ex aequo au même rang');

// ---------------------------------------------------------------- badges
Progression::oublier();
Badges::actualiser($cyd); // cyd : 2 sur 4 au défi public (50 %), 1 sur 2 au défi Classiques (50 %)
$paliers = static fn (int $m, string $sorte, string $cle): array => array_map('intval', Db::run('SELECT palier FROM badges WHERE membre_id = ? AND sorte = ? AND cle = ? ORDER BY palier', [$m, $sorte, $cle])->fetchAll(PDO::FETCH_COLUMN));
$ok($paliers($cyd, 'defi', (string) $public['id']) === [25, 50], 'badges : 2 sur 4, paliers 25 et 50 %');
$voir($cyd, 'film', 602, $maintenant);
Progression::oublier();
Badges::actualiser($cyd);
$ok($paliers($cyd, 'defi', (string) $public['id']) === [25, 50] && $paliers($cyd, 'defi', (string) $inc['id']) === [25, 50, 100], 'badges : 3 sur 4 reste à 50 % ; 2 sur 2 donne 100 %');
$ok(Badges::nouveau('defi', (string) $inc['id'], [100]) && !Badges::nouveau('defi', (string) $public['id'], [100]) && !Badges::nouveau('defi', 'inconnu', [25, 50, 100]),
    'badges : le palier écrit pendant la requête est signalé nouveau (moment fort), pas un palier jamais gagné');
Badges::actualiser($cyd);
$ok((int) Db::run('SELECT COUNT(*) FROM badges WHERE membre_id = ?', [$cyd])->fetchColumn() === count(Db::run('SELECT DISTINCT sorte, cle, palier FROM badges WHERE membre_id = ?', [$cyd])->fetchAll()), 'badges : relire ne double rien');
$ok($paliers($cyd, 'incontournable', 'horreur') === [25, 50, 100], 'badges : Incontournable complété (2 titres vus sur 2)');
$ok($paliers($dom, 'defi', (string) $public['id']) === [] && Badges::actualiser($dom) >= 2 && $paliers($dom, 'defi', (string) $public['id']) === [25, 50], 'badges : attribués au membre lui-même, à la lecture');
Defis::quitter($cyd, $inc);
Badges::actualiser($cyd);
$ok($paliers($cyd, 'defi', (string) $inc['id']) === [25, 50, 100] && !Defis::participe($cyd, $inc), 'badges : quitter le défi garde les badges gagnés');
$sansParticiper = Defis::creer($dom, ['nom' => 'Pas rejoint', 'visibilite' => 'public', 'objectif' => '1'] + $base1)['defi'];
Defis::quitter($dom, $sansParticiper);
Badges::actualiser($cyd);
$ok($paliers($cyd, 'defi', (string) $sansParticiper['id']) === [], 'badges : un défi non rejoint n\'en donne pas, même atteint');
// Listes perso : seulement à partir de badges.liste_min_titres titres, les siennes et celles en favori.
$grande = ListesPerso::creer($ben, ['nom' => 'Grande liste', 'visibilite' => 'public'])['liste'];
$petite = ListesPerso::creer($ben, ['nom' => 'Petite liste', 'visibilite' => 'public'])['liste'];
for ($i = 1; $i <= 10; $i++) {
    Db::run('INSERT INTO listes_perso_titres (liste_id, rang, media, tmdb_id, ajoute_le) VALUES (?, ?, ?, ?, ?)', [$grande['id'], $i, 'film', 700 + $i, now()]);
}
Db::run('INSERT INTO listes_perso_titres (liste_id, rang, media, tmdb_id, ajoute_le) VALUES (?, 1, ?, ?, ?)', [$petite['id'], 'film', 701, now()]);
foreach ([701, 702, 703] as $f) {
    Db::run('INSERT INTO suivis (membre_id, media, tmdb_id, statut, passage, fois, maj_le, ajoute_le) VALUES (?, ?, ?, ?, 1, 1, ?, ?)', [$cyd, 'film', $f, 'vu', now(), now()]);
}
Badges::actualiser($cyd);
$ok($paliers($cyd, 'liste', (string) $grande['id']) === [], 'badges de liste : une liste d\'un autre sans favori n\'en donne pas');
Favoris::basculer($cyd, 'liste', $grande['id'], true);
Favoris::basculer($cyd, 'liste', $petite['id'], true);
Badges::actualiser($cyd);
$ok($paliers($cyd, 'liste', (string) $grande['id']) === [25] && $paliers($cyd, 'liste', (string) $petite['id']) === [], 'badges de liste : liste en favori de 10 titres, 3 vus, 25 % ; liste d\'un titre, aucun');
// Affichage selon le lecteur.
ListesPerso::modifier($ben, $grande['id'], ['nom' => 'Grande liste', 'visibilite' => 'prive']);
$vusParAna = array_column(Badges::duMembre($cyd, $ana), 'nom');
$vusParCyd = array_column(Badges::duMembre($cyd, $cyd), 'nom');
$ok(!in_array('Grande liste', $vusParAna, true) && in_array('Grande liste', $vusParCyd, true) && in_array('Classiques', $vusParAna, true), 'badges montrés : la liste devenue privée n\'apparaît plus aux autres, son titulaire la garde');
$b = Badges::duMembre($cyd, $cyd);
$ok(count(array_filter($b, static fn (array $x): bool => $x['sorte'] === 'incontournable')) === 1 && $b !== [] && max(array_column($b, 'palier')) === 100, 'badges montrés : un badge par objet, au palier le plus haut');

// ---------------------------------------------------------------- votes, favoris, signalement, modération
$ok(Votes::voter($cyd, 'defi', $public['id'], 1)['etat'] === 'ok' && Votes::score('defi', $public['id']) === 1, 'vote : défi public d\'un autre');
$ok(Votes::voter($ana, 'defi', $public['id'], 1)['etat'] === 'refuse', 'vote : pas sur son propre défi');
$ok(Votes::voter($ben, 'defi', $amis['id'], 1)['etat'] === 'refuse', 'vote : pas sur un défi entre amis (seul le public se vote)');
$ok(Votes::voter($cyd, 'defi', $prive['id'], 1)['etat'] === 'introuvable', 'vote : défi privé d\'un autre, même réponse qu\'un défi inconnu');
$ok(Favoris::basculer($cyd, 'defi', $public['id'], true)['etat'] === 'ok' && Favoris::est($cyd, 'defi', $public['id']) && Favoris::basculer($cyd, 'defi', $prive['id'], true)['etat'] === 'introuvable', 'favori : défi visible oui, défi privé d\'un autre non');
$ok(in_array('Frissons', array_column(Favoris::tous($cyd, $cyd), 'nom'), true), 'favori : le défi apparaît dans les favoris (groupe Défis)');
$ok(Moderation::signaler($cyd, 'defi', $public['id'], 'spam', 'Pub.')['etat'] === 'ok' && in_array('defi', Objets::moderables(), true), 'signalement : défi public d\'un autre ; la sorte se modère');
Db::run('UPDATE membres SET admin = 1 WHERE id = ?', [$dom]);
$r = Moderation::decider($dom, 'defi', $public['id'], 'masquer', 'Publicité déguisée.');
$ok($r['etat'] === 'ok' && !$vis($cyd, $public) && $vis($ana, $public) && $vis($dom, $public), 'modération : défi masqué, invisible des autres, visible de son auteur et de l\'administrateur');
$ok(Defis::rejoindre($ben, Defis::parId($public['id']))['etat'] === 'refuse', 'modération : un défi masqué ne se rejoint plus');
$ok(Moderation::decider($dom, 'defi', $public['id'], 'retablir', 'Corrigé.')['etat'] === 'ok' && $vis($cyd, $public), 'modération : défi rétabli');
Defis::modifier($ana, $public['id'], ['nom' => 'Frissons', 'visibilite' => 'amis', 'sur_profil' => '1']);
$ok(Votes::score('defi', $public['id']) === 0 && Defis::parId($public['id'])['debut'] === $public['debut'], 'modifier : plus public, ses votes partent ; la règle et la période ne bougent pas');
Defis::modifier($ana, $public['id'], ['nom' => 'Frissons', 'visibilite' => 'public', 'sur_profil' => '1']);

// ---------------------------------------------------------------- pages
Defis::rejoindre($cyd, Defis::kinzoDuMois((int) date('Y', strtotime('first day of next month')), (int) date('n', strtotime('first day of next month'))));
$get('/defis/');
[$html, $e] = $appeler([D::class, 'index']);
$ok($e === null && str_contains($html, 'Le défi du mois') && str_contains($html, 'Le calendrier de Kinzo') && str_contains($html, 'action="/suivi/defis/creer/"') && str_contains($html, 'Mes badges'),
    'page /defis/ : défi du mois, calendrier, lancer un défi, badges');
$ok(str_contains($html, 'Frissons') && !str_contains($html, 'Rien que moi'), 'page /defis/ : défi public d\'un autre listé, défi privé absent');
$ok(!str_contains($html, 'Warning') && !str_contains($html, 'Notice') && !str_contains($html, 'Deprecated'), 'page /defis/ : aucun avertissement PHP dans la page');
$ok(preg_match('/<h1[^>]*>/', $html) === 1 && substr_count($html, '<h1') === 1 && !str_contains($html, "\u{2014}") && !str_contains($html, "\u{2013}"), 'page /defis/ : un seul h1, aucun tiret cadratin');
$zi = $zones($html);
$ok(array_keys($zi) === ['defi-mois', 'defis-rejoints', 'defis-badges', 'defis-calendrier'] && substr_count($html, 'data-zone=') === count($zi) && str_contains($zi['defis-calendrier'], 'Rejoint'),
    'page /defis/ : zones relues après « Rejoindre » (défi du mois, mes défis, badges, calendrier qui marque « Rejoint »), chaque nom une fois');
$ok(str_contains($html, 'href="/defis/?lancer=1#lancer" data-fenetre-volet="lancer"') && str_contains($html, 'id="lancer" data-fenetre-titre="Lancer un défi"') && substr_count($html, 'data-avis-fenetre>') === 1,
    'page /defis/ : « Lancer un défi » (lien du haut et volet) en fenêtre avec JavaScript, page ?lancer=1 sans lui');
$get($inc['adresse']);
[$html] = $appeler([D::class, 'defi'], $inc['slug']);
$ok(str_contains($html, 'id="modifier" data-fenetre-titre="Modifier ton défi"') && str_contains($html, 'data-fenetre-titre="Supprimer ton défi"') && substr_count($html, 'data-avis-fenetre>') === 1,
    'défi de son auteur : modifier et supprimer en fenêtre');
$get('/defis/' . $public['slug'] . '/');
[$html, $e] = $appeler([D::class, 'defi'], $public['slug']);
$ok($e === null && str_contains($html, 'action="/suivi/vote/"') && str_contains($html, 'Tu as signalé ce défi') && str_contains($html, 'action="/suivi/favori/"') && !str_contains($html, '/suivi/defis/modifier/'),
    'défi public d\'un autre : vote, favori, signalement déjà fait rappelé, aucune gestion');
$ok(str_contains($html, 'Quitter le défi') && str_contains($html, 'Badges à gagner') && str_contains($html, 'Ce qui compte déjà'), 'défi rejoint : quitter, badges à gagner, titres qui comptent');
$k = Defis::kinzoDuMois((int) date('Y'), (int) date('n'));
$get($k['adresse']);
[$html, $e] = $appeler([D::class, 'defi'], $k['slug']);
$ok($e === null && str_contains($html, 'Rejoindre le défi') && !str_contains($html, 'action="/suivi/vote/"'), 'défi de Kinzo : rejoindre, sans vote ni signalement');
$ok(str_contains(View::capture('defis/badges', ['profil' => ['id' => $cyd, 'pseudo' => 'cyd', 'visibilite' => 'public']]), 'Mes défis et badges'), 'profil : bloc des défis et badges');
MembreAuth::deconnexion();
$ok($connecter('ben'), 'compte ben connecté');
$ok(View::capture('defis/badges', ['profil' => ['id' => $cyd, 'pseudo' => 'cyd', 'visibilite' => 'amis']]) === '', 'profil : rien pour qui ne voit pas le profil');

// ---------------------------------------------------------------- Explorer et favoris (défis publics)
$explorer = static function () use ($get, $appeler): string {
    $get('/explorer/');
    [$html, $e] = $appeler([C::class, 'explorer']);
    return $e === null ? $html : '';
};
$html = $explorer();
$ok(str_contains($html, 'Défis publics') && str_contains($html, 'href="' . $public['adresse'] . '"') && str_contains($html, 'href="' . $inc['adresse'] . '"') && str_contains($html, 'defis.css'),
    'Explorer : section « Défis publics », défis publics des autres en cartes, feuille des défis posée');
$ok(!str_contains($html, $prive['adresse']) && !str_contains($html, $amis['adresse']) && !str_contains($html, $fini['adresse']), 'Explorer : défi privé, entre amis (même d\'un ami) et fini absents');
Defis::masquer($sansParticiper['id'], 'Test.');
$html = $explorer();
$ok(str_contains($html, $public['adresse']) && !str_contains($html, $sansParticiper['adresse']), 'Explorer : défi masqué par la modération absent');
Defis::retablir($sansParticiper['id']);
Amis::bloquer($cyd, $ben);
$html = $explorer();
$ok(str_contains($html, $public['adresse']) && !str_contains($html, $inc['adresse']), 'Explorer : défi d\'un membre qui a bloqué le lecteur absent');
Amis::debloquer($cyd, $ben);
$ok(Favoris::basculer($ben, 'defi', $public['id'], true)['etat'] === 'ok', 'favori : ben garde le défi public d\'ana');
$favorisBen = static function (array $query = []) use ($get, $appeler): string {
    $get('/@ben/favoris/', $query);
    [$html, $e] = $appeler([C::class, 'favorisProfil'], 'ben');
    return $e === null ? $html : '';
};
$html = $favorisBen();
$ok(str_contains($html, 'Défis en favori') && str_contains($html, 'href="' . $public['adresse'] . '"') && str_contains($html, '1 défi') && str_contains($html, 'defis.css'), 'Mes favoris : le défi en carte, compté dans la phrase, feuille des défis posée');
$ok(str_contains($favorisBen(['type' => 'defi']), 'href="' . $public['adresse'] . '"'), 'Mes favoris : filtre ?type=defi');
// Profil de ben lu par son amie ana : ses favoris y sont ; chez lui, ils ont leur onglet (refonte des parcours, 2026-12-08).
$blocProfil = App\Communaute\Blocs::profil(['id' => $ben, 'pseudo' => 'ben', 'visibilite' => 'amis'], $ana);
$ok(str_contains($blocProfil, 'Défis en favori') && str_contains($blocProfil, 'href="' . $public['adresse'] . '"')
    && !str_contains(App\Communaute\Blocs::profil(['id' => $ben, 'pseudo' => 'ben', 'visibilite' => 'amis'], $ben), 'Défis en favori'), 'profil : le défi en favori montré à un ami, onglet Mes favoris chez soi');
Defis::modifier($ana, $public['id'], ['nom' => 'Frissons', 'visibilite' => 'prive', 'sur_profil' => '1']);
$html = $favorisBen();
$ok(str_contains($html, '>Mes favoris</h1>') && !str_contains($html, $public['adresse']) &&!str_contains(App\Communaute\Blocs::profil(['id' => $ben, 'pseudo' => 'ben', 'visibilite' => 'amis'], $ben), $public['adresse']) && Favoris::est($ben, 'defi', $public['id']),
    'favori : défi devenu privé retiré de Mes favoris et du profil d\'un autre, sans être effacé');
Defis::modifier($ana, $public['id'], ['nom' => 'Frissons', 'visibilite' => 'public', 'sur_profil' => '1']);

// ---------------------------------------------------------------- retour sur /defis/ après une coche faite sur une fiche
// Cas signalé le 2026-12-09 : deux films familiaux cochés sur leur fiche, ouverte depuis une affiche de /defis/ ; au retour
// arrière, Chromium rendait la page gardée dans son historique (no-store compris) : « 2 sur 6 », mêmes affiches. Le serveur
// relit bien la progression et les idées ; zones.js relit les zones d'une page ainsi restaurée.
$eve = Db::insert('INSERT INTO membres (email, pseudo, age_confirme_le, password_hash, confirme_le, cree_le, visibilite) VALUES (?, ?, ?, ?, ?, ?, ?)',
    ['eve@exemple.org', 'eve', now(), password_hash($mdp, PASSWORD_ARGON2ID), now(), now(), 'public']);
foreach (range(605, 610) as $f) {
    Catalogue::film($f);
    Db::run('UPDATE oeuvres SET affiche = ? WHERE media = ? AND tmdb_id = ?', ['/f' . $f . '.jpg', 'film', $f]);
}
MembreAuth::deconnexion();
$ok($connecter('eve'), 'compte eve connecté');
$famille = Defis::creer($eve, ['nom' => 'En famille', 'genre' => 'familial', 'objectif' => '6', 'visibilite' => 'prive'] + $base1)['defi'];
$voir($eve, 'film', 603, now());
$pageDefis = static function () use ($get, $appeler): string {
    $get('/defis/');
    [$html, $e] = $appeler([D::class, 'index']);
    return $e === null ? $html : '';
};
$html = $pageDefis();
$carte = $zones($html)['defis-rejoints'] ?? '';
$ok($famille !== null && str_contains($carte, 'defi-carte__chiffre">1<') && str_contains($carte, '>Film 605<') && str_contains($carte, '>Film 606<') && !str_contains($carte, '>Film 609<'),
    'retour sur /defis/ : avant les coches, 1 sur 6, affiches des films familiaux pas encore vus (605 et 606 en tête)');
$voir($eve, 'film', 605, now());
$voir($eve, 'film', 606, now());
$html = $pageDefis();
$carte = $zones($html)['defis-rejoints'] ?? '';
$ok(str_contains($carte, 'defi-carte__chiffre">3<') && !str_contains($carte, '>Film 605<') && !str_contains($carte, '>Film 606<') && str_contains($carte, '>Film 609<') && str_contains($carte, '>Film 610<'),
    'retour sur /defis/ : page relue après deux coches, 3 sur 6, les deux films vus remplacés par d\'autres idées');
$zonesJs = (string) file_get_contents(dirname(__DIR__) . '/public/assets/js/zones.js');
$siteJs = (string) file_get_contents(dirname(__DIR__) . '/public/assets/js/site.js');
// zones.js demandé au premier geste (main[data-zones-script], site.js) ; page rendue depuis l'historique avant tout geste :
// site.js le demande et relit les zones, comme zones.js le fait lui-même une fois chargé.
$ok(preg_match('#<main id="contenu"[^>]* data-zones-script="/assets/[a-z/]*js/zones\.js#', $html) === 1 && !preg_match('#<script src="[^"]*zones\.js#', $html)
    && str_contains($zonesJs, "window.addEventListener('pageshow', (e) => { if (e.persisted && hautes(document).length) rafraichir({}); });")
    && str_contains($siteJs, "if (!e.persisted || window.kinzoZones || !document.querySelector('[data-zone]')) return;")
    && str_contains($siteJs, 'charger().then(() => { if (window.kinzoZones) window.kinzoZones.rafraichir({}); });'),
    'retour sur /defis/ : compteur et affiches dans une zone, relue par zones.js quand le navigateur rend la page depuis son historique');
MembreAuth::deconnexion();
$ok($connecter('ben'), 'compte ben reconnecté');

// ---------------------------------------------------------------- routes, export, suppression
$ok($router->has('/defis/') && $router->has('/defis/x/') && $router->has('/suivi/defis/rejoindre/', 'POST') && !$router->has('/suivi/defis/rejoindre/') && $router->has('/suivi/defis/creer/', 'POST'), 'routes : pages et envois en POST seulement');
$export = MembreAuth::exporter($ana);
$ok(isset($export['defis']['crees'], $export['defis']['rejoints'], $export['badges']) && in_array('Frissons', array_column($export['defis']['crees'], 'nom'), true) && count($export['defis']['rejoints']) >= 2,
    'export : défis créés, participations et badges');
$ok(!str_contains((string) json_encode($export), 'cyd@exemple.org'), 'export : aucune adresse d\'un autre membre');
$badgesCyd = (int) Db::run('SELECT COUNT(*) FROM badges WHERE membre_id = ?', [$cyd])->fetchColumn();
$ok(MembreAuth::supprimer($ana, $mdp) === [], 'suppression du compte d\'ana');
$ok((int) Db::run('SELECT COUNT(*) FROM defis WHERE membre_id = ?', [$ana])->fetchColumn() === 0 && (int) Db::run('SELECT COUNT(*) FROM defis_participations WHERE membre_id = ? OR defi_id = ?', [$ana, $public['id']])->fetchColumn() === 0
    && (int) Db::run('SELECT COUNT(*) FROM badges WHERE membre_id = ?', [$ana])->fetchColumn() === 0, 'suppression : ses défis, ses participations, celles des autres à ses défis et ses badges partent');
$ok(!Favoris::est($cyd, 'defi', $public['id']) && (int) Db::run('SELECT COUNT(*) FROM signalements WHERE sorte = ? AND objet_id = ?', ['defi', $public['id']])->fetchColumn() === 0, 'suppression : favoris et signalements des autres sur ses défis partent');
$ok((int) Db::run('SELECT COUNT(*) FROM badges WHERE membre_id = ?', [$cyd])->fetchColumn() === $badgesCyd, 'suppression : les badges des autres, gagnés sur ses défis, restent');
$d2 = Defis::creer($ben, ['nom' => 'À jeter', 'visibilite' => 'public', 'objectif' => '1'] + $base1)['defi'];
Favoris::basculer($cyd, 'defi', $d2['id'], true);
Votes::voter($cyd, 'defi', $d2['id'], 1);
$ok(Defis::supprimer($ben, $d2['id']) && !Favoris::est($cyd, 'defi', $d2['id']) && Votes::score('defi', $d2['id']) === 0 && !Defis::supprimer($ben, $d2['id']), 'défi supprimé : favoris et votes partent ; deuxième suppression refusée');

// ---------------------------------------------------------------- nettoyage
set_error_handler(static fn (): bool => true);
foreach (glob($base . '*') ?: [] as $f) {
    unlink($f);
}
restore_error_handler();
ob_end_flush();
fwrite(STDOUT, ($echecs === 0 ? 'Tous les cas passent.' : "$echecs cas en échec.") . PHP_EOL);
exit($echecs === 0 ? 0 : 1);
