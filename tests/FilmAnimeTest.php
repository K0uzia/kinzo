<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

/**
 * Film d'animation japonaise rangé en Anime partout où le site range par type (décisions du 2026-12-13), sur une base
 * SQLite temporaire, fiches posées en base (aucun appel à TMDB) : forme PHP et forme SQL de la règle, Ma liste (filtre,
 * compteurs, étiquettes Film et Anime), Mes stats (répartition par type, totaux inchangés, durée de film), tops,
 * favoris, défis (progression, idées, Incontournable du même type), Incontournables (libellé), fiche gardée /film/:id/.
 * php tests/FilmAnimeTest.php (code de sortie 1 si un cas échoue).
 */

ob_start(); // session et en-têtes en ligne de commande
$base = sys_get_temp_dir() . '/film-anime-test-' . bin2hex(random_bytes(4)) . '.sqlite';
$_ENV['APP_ENV'] = 'local';
$_ENV['APP_KEY'] = str_repeat('ab', 32); // clé de test, jamais une vraie clé
$_ENV['APP_URL'] = 'https://site.exemple';
$_ENV['DB_DSN'] = 'sqlite:' . $base;
$_ENV['IMAGES_DIR'] = $base . '-images';
$_ENV['TMDB_API_READ'] = '';
$_ENV['TMDB_API_KEY'] = '';
require dirname(__DIR__) . '/app/bootstrap.php';

use App\Avis\Top;
use App\Communaute\Favoris;
use App\Core\Db;
use App\Core\HttpException;
use App\Core\Migrator;
use App\Defis\Defis;
use App\Defis\Progression;
use App\Listes\Listes;
use App\Membre\MembreAuth;
use App\Oeuvres\Catalogue;
use App\Oeuvres\Format;
use App\Oeuvres\Source;
use App\Suivi\Liste;
use App\Suivi\PagesController as P;
use App\Suivi\Stats;

Migrator::run();

/** Aucune fiche chez TMDB : tout ce qui sert est déjà en base. */
final class SourceVide implements Source
{
    public function recherche(string $texte, string $type, int $page): array { return ['page' => 1, 'total_pages' => 0, 'results' => []]; }
    public function tendances(string $media): array { return ['results' => []]; }
    public function connus(string $media): array { return ['results' => []]; }
    public function recommandations(string $media, int $id): array { return ['results' => []]; }
    public function film(int $id): ?array { return null; }
    public function serie(int $id): ?array { return null; }
    public function collection(int $id): ?array { return null; }
    public function decouvrir(string $media, array $filtres): array { return ['page' => 1, 'total_pages' => 0, 'results' => []]; }
    public function saison(int $serie, int $numero): ?array { return null; }
    public function image(string $chemin, string $taille): ?string { return null; }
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
Catalogue::$source = new SourceVide();
$_SERVER['HTTP_HOST'] = 'site.exemple';
$_SERVER['REMOTE_ADDR'] = '203.0.113.9';

// Fiches : film anime (Chihiro), film d'animation américain, film, film japonais sans genre connu, film sans langue,
// série anime, série.
$fiche = static function (string $media, int $tmdb, string $type, string $titre, ?string $langue, ?array $genres, ?int $duree, int $votes): int {
    return Db::insert('INSERT INTO oeuvres (media, tmdb_id, type, titre, annee, duree, genres, langue, affiche, votes_tmdb, recupere_le) VALUES (?, ?, ?, ?, 2001, ?, ?, ?, ?, ?, ?)',
        [$media, $tmdb, $type, $titre, $duree, $genres !== null ? json_encode($genres, JSON_UNESCAPED_UNICODE) : null, $langue, '/a' . $tmdb . '.jpg', $votes, now()]);
};
$fiche('film', 129, 'film', 'Le Voyage de Chihiro', 'ja', ['Animation', 'Fantastique'], 125, 900);
$fiche('film', 862, 'film', 'Toy Story', 'en', ['Animation', 'Comédie'], 81, 800);
$fiche('film', 500, 'film', 'Le Film', 'fr', ['Drame'], 110, 700);
$fiche('film', 998, 'film', 'Sans genre', 'ja', null, 90, 600);
$fiche('film', 999, 'film', 'Sans langue', null, ['Animation'], 90, 500);
$fiche('serie', 1429, 'anime', 'L\'Attaque des Titans', 'ja', ['Animation', 'Action'], 24, 400);
$fiche('serie', 100, 'serie', 'La Série', 'fr', ['Drame'], null, 300);

// ---------------------------------------------------------------- la règle, en PHP et en SQL
$ligne = static fn (string $media, int $tmdb): array => Db::run('SELECT * FROM oeuvres WHERE media = ? AND tmdb_id = ?', [$media, $tmdb])->fetch();
$ok(Catalogue::rangement($ligne('film', 129)) === 'anime' && Catalogue::estFilmAnime($ligne('film', 129)), 'règle : ligne brute (genres en JSON), film d\'animation japonaise rangé en anime');
$ok(Catalogue::rangement($ligne('film', 862)) === 'film' && Catalogue::rangement($ligne('film', 998)) === 'film' && Catalogue::rangement($ligne('film', 999)) === 'film',
    'règle : animation américaine, japonais sans genre, animation sans langue : films');
$ok(Catalogue::rangement($ligne('serie', 1429)) === 'anime' && Catalogue::rangement($ligne('serie', 100)) === 'serie', 'règle : série anime en anime, série en série');
$ok(Catalogue::rangement(['media' => 'film', 'type' => null]) === 'film' && Catalogue::rangement(['media' => 'serie', 'type' => null]) === 'serie',
    'règle : fiche sortie du cache, film pour un film, série sinon');
$ok(Catalogue::rangement(['media' => 'film', 'type' => 'film', 'langue' => 'ja', 'film_anime' => true]) === 'anime'
    && Catalogue::rangement(['media' => 'film', 'type' => 'film', 'langue' => 'ja', 'genres' => ['Animation']]) === 'anime', 'règle : ligne légère et fiche décodée, même rangement');
$accord = true;
foreach (Db::run('SELECT o.*, ' . Catalogue::sqlFilmAnime('o') . ' AS fa, NOT ' . Catalogue::sqlFilmAnime('o') . ' AS pas_fa FROM oeuvres o')->fetchAll() as $o) {
    $accord = $accord && ((int) $o['fa'] === 1) === Catalogue::estFilmAnime($o) && $o['pas_fa'] !== null;
}
$ok($accord, 'règle : la forme SQL range chaque fiche comme la forme PHP, jamais NULL (NOT sûr pour une langue ou des genres absents)');
$ok(Format::types('film', true) === 'Film · Anime' && Format::types('film') === 'Film' && substr_count(Format::pastilles('film', true), 'class="pastille') === 2
    && str_contains(Format::pastilles('film', true), 'pastille--anime">Anime') && substr_count(Format::pastilles('serie'), 'class="pastille') === 1, 'étiquettes : Film et Anime pour un film anime, une seule sinon');

// ---------------------------------------------------------------- Ma liste
$mdp = 'quatre chats sur le toit';
foreach (['alex', 'lea'] as $pseudo) {
    Db::insert('INSERT INTO membres (email, pseudo, age_confirme_le, password_hash, confirme_le, cree_le) VALUES (?, ?, ?, ?, ?, ?)',
        [$pseudo . '@exemple.org', $pseudo, now(), password_hash($mdp, PASSWORD_ARGON2ID), now(), now()]);
}
$alex = 1;
$lea = 2;
$suivre = static function (int $membre, string $media, int $tmdb, string $statut): void {
    Db::run('INSERT INTO suivis (membre_id, media, tmdb_id, statut, passage, fois, maj_le, ajoute_le) VALUES (?, ?, ?, ?, 1, ?, ?, ?)',
        [$membre, $media, $tmdb, $statut, $statut === 'vu' ? 1 : 0, now(), now()]);
};
$suivre($alex, 'film', 129, 'vu');
$suivre($alex, 'film', 862, 'vu');
$suivre($alex, 'film', 500, 'vu');
$suivre($alex, 'serie', 1429, 'vu');
$suivre($alex, 'serie', 100, 'a_voir');
$noms = static fn (array $l): array => array_map(static fn (array $t): string => $t['media'] . ':' . $t['tmdb'], $l['titres']);
$anime = Liste::lire($alex, 'vu', 'anime', 'titre', false);
$films = Liste::lire($alex, 'vu', 'film', 'titre', false);
$ok($noms($anime) === ['serie:1429', 'film:129'] && $anime['titres'][1]['type'] === 'film' && $anime['titres'][1]['filmAnime'] === true,
    'Ma liste : Anime montre la série anime et le film anime (type film gardé, étiquette Anime)');
$ok($noms($films) === ['film:500', 'film:862'] && $films['titres'][0]['filmAnime'] === false, 'Ma liste : Films sans le film anime');
$ok(P::nombresParType($alex, 'vu') === ['tout' => 4, 'film' => 2, 'serie' => 0, 'anime' => 2] && Liste::lire($alex, 'vu', 'tout', 'titre', false)['nombre'] === 4,
    'Ma liste : compteurs du filtre Type rangés de même, total inchangé');
$ok(MembreAuth::connexion('alex@exemple.org', $mdp) === 'ok', 'compte alex connecté');
$_GET = ['statut' => 'vu', 'type' => 'anime'];
$_SERVER['REQUEST_URI'] = '/liste/?statut=vu&type=anime';
[$html] = $appeler([P::class, 'liste']);
$ok(str_contains($html, 'href="/film/129/"') && preg_match('#<span class="pastille">Film</span><span class="pastille pastille--anime">Anime</span>#', $html) === 1,
    'page Ma liste : le film anime sous Anime, fiche /film/129/, pastilles Film et Anime');
$ok(str_contains($html, 'Anime <span class="segment__nombre">2<span class="sr"> titres</span>') && str_contains($html, 'Films <span class="segment__nombre">2<span class="sr"> titres</span>'),
    'page Ma liste : filtre Type, Films 2 et Anime 2');
$_GET = ['statut' => 'vu', 'type' => 'film', 'vue' => 'liste'];
$_SERVER['REQUEST_URI'] = '/liste/?statut=vu&type=film&vue=liste';
[$html] = $appeler([P::class, 'liste']);
$ok(!str_contains($html, 'href="/film/129/"') && str_contains($html, 'href="/film/500/"'), 'page Ma liste : le film anime absent des Films');
$_GET = ['statut' => 'vu', 'type' => 'anime', 'vue' => 'liste'];
$_SERVER['REQUEST_URI'] = '/liste/?statut=vu&type=anime&vue=liste';
[$html] = $appeler([P::class, 'liste']);
$ok(str_contains($html, 'Film · Anime · 2001'), 'page Ma liste en lignes : « Film · Anime » sous le titre');

// ---------------------------------------------------------------- Mes stats
$vu = static fn (int $m, string $media, int $tmdb, ?int $s, ?int $e) => Db::run('INSERT INTO visionnages (membre_id, media, tmdb_id, saison, episode, passage, vu_le) VALUES (?, ?, ?, ?, ?, 1, ?)', [$m, $media, $tmdb, $s, $e, now()]);
$vu($alex, 'film', 129, null, null);
$vu($alex, 'film', 500, null, null);
$vu($alex, 'serie', 1429, 1, 1);
$vu($alex, 'serie', 100, 1, 1);
$s = Stats::calculer($alex, 'tout');
$ok($s['types'] === ['film' => 110, 'serie' => 45, 'anime' => 125 + 24], 'stats : film anime compté dans Anime pour sa durée de film (125 min), pas dans Films');
$ok($s['minutes'] === 110 + 45 + 125 + 24 && $s['films'] === 2 && $s['series'] === 2 && $s['episodes'] === 2, 'stats : totaux généraux inchangés (temps, 2 films vus, 2 séries, 2 épisodes)');

// ---------------------------------------------------------------- tops
$ok(Top::ajouter($alex, 'film', 'film', 129)['etat'] === 'refuse' && Top::ajouter($alex, 'anime', 'film', 129)['etat'] === 'ok' && Top::ajouter($alex, 'mixte', 'film', 129)['etat'] === 'ok',
    'top : un film anime va dans le top anime et le mixte, plus dans le top des films');
$ok(Top::ajouter($alex, 'film', 'film', 500)['etat'] === 'ok' && Top::ajouter($alex, 'anime', 'film', 500)['etat'] === 'refuse', 'top : un film reste dans le top des films');
$ok(Top::listesPour(Catalogue::rangement($ligne('film', 129))) === ['anime', 'mixte'], 'top : listes proposées sur la fiche d\'un film anime');

// ---------------------------------------------------------------- favoris
Db::run('INSERT INTO favoris (membre_id, sorte, objet_id, cree_le) VALUES (?, ?, ?, ?), (?, ?, ?, ?)', [$alex, 'film', 129, now(), $alex, 'film', 500, now()]);
$g = Favoris::groupes($alex, $alex);
$ok(array_column($g['anime'] ?? [], 'id') === [129] && ($g['anime'][0]['filmAnime'] ?? null) === true && ($g['anime'][0]['adresse'] ?? '') === '/film/129/' && array_column($g['film'] ?? [], 'id') === [500],
    'favoris : film anime dans le groupe Anime (adresse /film/129/), film dans Films');

// ---------------------------------------------------------------- défis
$jour = date('Y-m-d');
$champs = ['description' => '', 'debut' => $jour, 'fin' => date('Y-m-d', strtotime('+10 days')), 'mesure' => 'titres', 'objectif' => '5', 'genre' => '', 'base' => '', 'visibilite' => 'prive', 'sur_profil' => ''];
$dAnime = Defis::creer($lea, ['nom' => 'Anime du mois', 'type' => 'anime'] + $champs)['defi'];
$dFilm = Defis::creer($lea, ['nom' => 'Films du mois', 'type' => 'film'] + $champs)['defi'];
$ok($dAnime !== null && $dFilm !== null, 'défis : deux défis lancés (Anime, Films)');
$vu($lea, 'film', 129, null, null);
$vu($lea, 'film', 500, null, null);
Progression::oublier();
$titresDefi = static fn (array $d): array => array_map(static fn (array $t): string => $t['media'] . ':' . $t['tmdb_id'], Progression::calculer($lea, $d)['titres']);
$ok($titresDefi($dAnime) === ['film:129'] && Progression::calculer($lea, $dAnime)['valeur'] === 1, 'défi Anime : le film anime vu compte');
$ok($titresDefi($dFilm) === ['film:500'], 'défi Films : le film anime ne compte pas, le film oui');
$idees = static fn (array $d): array => array_map(static fn (array $t): string => $t['media'] . ':' . $t['tmdb_id'], Defis::idees($d, $alex, 20));
$sansSuivi = Db::insert('INSERT INTO membres (email, pseudo, age_confirme_le, password_hash, confirme_le, cree_le) VALUES (?, ?, ?, ?, ?, ?)', ['cyd@exemple.org', 'cyd', now(), 'x', now(), now()]);
$ideesDe = static fn (array $d): array => array_map(static fn (array $t): string => $t['media'] . ':' . $t['tmdb_id'], Defis::idees($d, $sansSuivi, 20));
$ok($ideesDe($dAnime) === ['film:129', 'serie:1429'], 'idées du défi Anime : film anime et série anime');
$ok($ideesDe($dFilm) === ['film:862', 'film:500', 'film:998', 'film:999'], 'idées du défi Films : sans le film anime, fiches sans langue ou sans genre gardées');
$incontournable = ['type' => 'film', 'source' => 'incontournable', 'incontournable' => 'animation'];
$ok(Defis::dansType($incontournable, 'anime') && !Defis::dansType(['type' => 'film', 'source' => 'genre', 'incontournable' => null], 'anime')
    && !Defis::dansType(['type' => 'serie', 'source' => 'incontournable', 'incontournable' => 'animation'], 'anime') && Defis::dansType(['type' => null, 'source' => 'genre'], 'anime'),
    'défi sur un Incontournable du même type : la liste décide (un film anime des classiques de l\'animation compte)');

// ---------------------------------------------------------------- Incontournables
$def = static fn (string $slug): array => Listes::definition($slug) ?? ['type' => '?', 'genres' => [], 'langue' => null];
$ok(Listes::libelleType($def('animation-japonaise')) === 'Films · Anime' && Listes::libelleType($def('animation')) === 'Films'
    && Listes::libelleType($def('anime')) === 'Anime' && Listes::libelleType($def('series-animees')) === 'Séries', 'Incontournables : la liste des films d\'animation japonais porte Films et Anime');
$ok(Listes::definition('animation-japonaise')['type'] === 'film' && Listes::definition('animation-japonaise')['genres'] === [16], 'Incontournables : la liste des films d\'animation japonais garde sa définition (contenu inchangé)');

// ---------------------------------------------------------------- nettoyage
MembreAuth::deconnexion();
$_GET = [];
set_error_handler(static fn (): bool => true);
foreach (glob($base . '*') ?: [] as $f) {
    is_dir($f) ? null : unlink($f);
}
restore_error_handler();
ob_end_flush();
fwrite(STDOUT, ($echecs === 0 ? 'Tous les cas passent.' : "$echecs cas en échec.") . PHP_EOL);
exit($echecs === 0 ? 0 : 1);
