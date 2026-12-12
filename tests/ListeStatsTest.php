<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

/**
 * Tests de Ma liste (F9, F33), Mes stats (F10), Bienvenue (F21), note et jour du visionnage (F8), historique en CSV (F3)
 * et durée lue dans le cache (règle des 6 mois de TMDB), sur une base SQLite temporaire avec une fausse source TMDB.
 * php tests/ListeStatsTest.php (code de sortie 1 si un cas échoue).
 */

ob_start(); // session et en-têtes en ligne de commande
$base = sys_get_temp_dir() . '/liste-test-' . bin2hex(random_bytes(4)) . '.sqlite';
$_ENV['APP_ENV'] = 'local';
$_ENV['APP_KEY'] = str_repeat('ab', 32); // clé de test, jamais une vraie clé
$_ENV['APP_URL'] = 'https://site.exemple';
$_ENV['DB_DSN'] = 'sqlite:' . $base;
$_ENV['IMAGES_DIR'] = $base . '-images'; // images du test (marque de panne de TMDB comprise), jamais data/images
$_ENV['TMDB_API_READ'] = '';
$_ENV['TMDB_API_KEY'] = '';
require dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\Csrf;
use App\Core\Db;
use App\Core\Export;
use App\Core\HttpException;
use App\Core\Migrator;
use App\Core\View;
use App\Membre\MembreAuth;
use App\Oeuvres\Catalogue;
use App\Oeuvres\Source;
use App\Suivi\Durees;
use App\Suivi\Liste;
use App\Suivi\PagesController as P;
use App\Suivi\Stats;
use App\Suivi\Suivi;
use App\Suivi\SuiviController as S;

Migrator::run();

/** Deux films (110 min, durée inconnue), une série (saison 1 : 50, 40 et ? min), un anime (24 min annoncées). */
final class SourceListe implements Source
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
        return ['results' => $media === 'film'
            ? [['media_type' => 'movie', 'id' => 500, 'title' => 'Le Film', 'genre_ids' => [18], 'original_language' => 'fr'],
               ['media_type' => 'movie', 'id' => 501, 'title' => 'Zèbre', 'genre_ids' => [35], 'original_language' => 'fr']]
            : [['media_type' => 'tv', 'id' => 100, 'name' => 'La Série', 'genre_ids' => [18], 'original_language' => 'fr']]];
    }

    public function film(int $id): ?array
    {
        return match ($id) {
            500 => ['id' => 500, 'title' => 'Le Film', 'release_date' => '2020-01-01', 'runtime' => 110, 'genres' => [['id' => 18, 'name' => 'Drame'], ['id' => 53, 'name' => 'Thriller']], 'original_language' => 'fr'],
            501 => ['id' => 501, 'title' => 'Élan', 'release_date' => '2019-01-01', 'runtime' => 0, 'genres' => [['id' => 35, 'name' => 'Comédie']], 'original_language' => 'fr'],
            default => null,
        };
    }

    public function serie(int $id): ?array
    {
        return match ($id) {
            100 => ['id' => 100, 'name' => 'La Série', 'first_air_date' => '2021-01-01', 'genres' => [['id' => 18, 'name' => 'Drame'], ['id' => 10759, 'name' => 'Action & Adventure'], ['id' => 28, 'name' => 'Action']], 'original_language' => 'fr',
                'episode_run_time' => [], 'seasons' => [['season_number' => 1, 'episode_count' => 3]]],
            200 => ['id' => 200, 'name' => 'Anime', 'first_air_date' => '2021-01-01', 'genres' => [['id' => 16, 'name' => 'Animation']], 'original_language' => 'ja',
                'episode_run_time' => [24], 'seasons' => [['season_number' => 1, 'episode_count' => 2]]],
            default => null,
        };
    }

    public function saison(int $serie, int $numero): ?array
    {
        if ($numero !== 1) {
            return null;
        }
        return $serie === 100
            ? ['episodes' => [
                ['episode_number' => 1, 'name' => 'Un', 'runtime' => 50, 'air_date' => '2021-01-01'],
                ['episode_number' => 2, 'name' => 'Deux', 'runtime' => 40, 'air_date' => '2021-01-08'],
                ['episode_number' => 3, 'name' => 'Trois', 'runtime' => null, 'air_date' => '2021-01-15'],
            ]]
            : ['episodes' => [['episode_number' => 1, 'name' => 'A', 'air_date' => '2021-01-01'], ['episode_number' => 2, 'name' => 'B', 'air_date' => '2021-01-08']]];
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
Catalogue::$source = new SourceListe();
Csrf::$onReject = static function (int $statut, string $message): void {
    throw new HttpException($statut, $message);
};
$_SERVER['HTTP_HOST'] = 'site.exemple';
$_SERVER['HTTP_ORIGIN'] = 'https://site.exemple';

$mdp = 'quatre chats sur le toit';
foreach (['alex', 'lea'] as $pseudo) {
    Db::insert('INSERT INTO membres (email, pseudo, age_confirme_le, password_hash, confirme_le, cree_le) VALUES (?, ?, ?, ?, ?, ?)',
        [$pseudo . '@exemple.org', $pseudo, now(), password_hash($mdp, PASSWORD_ARGON2ID), now(), now()]);
}
$alex = 1;
$lea = 2;
$d = static fn (string $media, int $id, string $portee, ?int $s = null, ?int $e = null, ?string $le = null): array
    => ['media' => $media, 'tmdb' => $id, 'portee' => $portee, 'saison' => $s, 'episode' => $e, 'revu' => false, 'cle' => Suivi::cle(), 'le' => $le];
$somme = static fn (int $m): int => array_sum(array_column(Durees::visionnages($m), 'duree'));

// ---------------------------------------------------------------- durée lue dans le cache, jamais copiée
$ok(!in_array('duree', array_column(Db::run('PRAGMA table_info(visionnages)')->fetchAll(), 'name'), true), 'historique : aucune durée de TMDB copiée dans visionnages');
Suivi::cocher($alex, $d('film', 500, 'film'));
Suivi::cocher($alex, $d('film', 501, 'film'));
$ok($somme($alex) === 110 + 100, 'durée : film 110 min lue dans la fiche ; durée inconnue (0) : 100 min par défaut');
Db::run('UPDATE oeuvres SET duree = 120 WHERE media = ? AND tmdb_id = ?', ['film', 500]);
$ok($somme($alex) === 120 + 100, 'durée : la fiche rafraîchie change la durée comptée (aucune copie figée)');
Db::run('DELETE FROM oeuvres WHERE media = ? AND tmdb_id = ?', ['film', 500]);
$ok($somme($alex) === 100 + 100 && count(Durees::visionnages($alex)) === 2, 'durée : fiche purgée, le visionnage reste et compte 100 min par défaut');
Catalogue::film(500);
Suivi::cocher($alex, $d('serie', 100, 'saison', 1));
$vs = array_values(array_filter(Durees::visionnages($alex), static fn (array $v): bool => $v['media'] === 'serie'));
$ok(array_column($vs, 'duree') === [50, 40, 45], 'durée : épisodes 50 et 40 min, durée manquante = moyenne des épisodes connus (45)');
Suivi::cocher($alex, $d('serie', 200, 'serie'));
$anime = array_values(array_filter(Durees::visionnages($alex), static fn (array $v): bool => $v['tmdb_id'] === 200));
$ok(array_column($anime, 'duree') === [24, 24] && $anime[0]['type'] === 'anime', 'durée : anime sans durée d\'épisode, 24 min annoncées');

// ---------------------------------------------------------------- jour du visionnage (F8)
$hier = date('Y-m-d', time() - 86400);
Suivi::cocher($lea, $d('film', 501, 'film', null, null, '2024-03-02'));
$ok((string) Db::run('SELECT vu_le FROM visionnages WHERE membre_id = ?', [$lea])->fetchColumn() === '2024-03-02 12:00:00', 'date : film vu un jour passé choisi, à midi ce jour-là');
foreach (['2024-02-30', date('Y-m-d', time() + 86400), '1899-12-31', '02/03/2024', '2024-3-2'] as $mauvais) {
    $ok(S::demande(['media' => 'film', 'id' => '501', 'portee' => 'film', 'cle' => Suivi::cle(), 'le' => $mauvais]) === null, 'date : refusée (' . $mauvais . ')');
}
$ok((S::demande(['media' => 'film', 'id' => '501', 'portee' => 'film', 'cle' => Suivi::cle(), 'le' => $hier])['le'] ?? null) === $hier
    && array_key_exists('le', $vide = (array) S::demande(['media' => 'film', 'id' => '501', 'portee' => 'film', 'cle' => Suivi::cle(), 'le' => ''])) && $vide['le'] === null, 'date : hier acceptée, vide = aujourd\'hui');

// ---------------------------------------------------------------- note sur 5 avec demi-points (F8)
$ok(Suivi::noter($alex, 'film', 500, 7)['etat'] === 'ok' && Suivi::ligne($alex, 'film', 500)['note'] === 7 && Suivi::noteTexte(7) === '3,5', 'note : 3,5 sur 5 rangée en demi-points');
$ok(Suivi::noter($alex, 'film', 500, 11)['etat'] === 'refuse' && Suivi::noter($alex, 'film', 500, 0)['etat'] === 'refuse', 'note : hors de 0,5 à 5 refusée');
$ok(Suivi::noter($lea, 'film', 500, 10)['etat'] === 'refuse' && Suivi::ligne($alex, 'film', 500)['note'] === 7, 'note : titre absent de la liste de lea, refusée ; la note d\'alex ne bouge pas');
$ok(Suivi::noter($alex, 'film', 500, null)['etat'] === 'ok' && Suivi::ligne($alex, 'film', 500)['note'] === null, 'note : effacée');
Suivi::noter($alex, 'film', 500, 9);
$ok(MembreAuth::connexion('alex@exemple.org', $mdp) === 'ok', 'compte alex connecté');
$_SERVER['REQUEST_METHOD'] = 'POST';
foreach (['0', '11', '3.5', 'abc'] as $mauvaise) {
    $_POST = ['_csrf' => Csrf::token(), 'cle' => Suivi::cle(), 'media' => 'film', 'id' => '500', 'note' => $mauvaise, 'retour' => '/film/500/'];
    [, $e] = $appeler([S::class, 'note']);
    $ok($e !== null && $e->status === 400, 'note : valeur « ' . $mauvaise . ' » refusée (400)');
}
$_POST = ['_csrf' => '', 'cle' => Suivi::cle(), 'media' => 'film', 'id' => '500', 'note' => '2', 'retour' => '/film/500/'];
[, $e] = $appeler([S::class, 'note']);
$ok($e !== null && $e->status === 403 && Suivi::ligne($alex, 'film', 500)['note'] === 9, 'note : sans jeton CSRF, refusée (403)');
$_POST = ['_csrf' => Csrf::token(), 'cle' => Suivi::cle(), 'media' => 'film', 'id' => '500', 'note' => '8', 'retour' => '/film/500/'];
[, $e] = $appeler([S::class, 'note']);
$ok($e !== null && $e->status === 303 && $e->location === '/film/500/' && Suivi::ligne($alex, 'film', 500)['note'] === 8, 'note : envoi sans JavaScript, 4 sur 5, retour à la fiche');

// ---------------------------------------------------------------- stats (F10)
$st = Stats::calculer($alex, 'tout');
// Alex : film 500 (110 min, relu), film 501 (100 min par défaut), série 100 : 50 + 40 + 45, anime 200 : 2 × 24.
$ok($st['minutes'] === 110 + 100 + 135 + 48 && $st['films'] === 2 && $st['series'] === 2 && $st['episodes'] === 5, 'stats : temps total, 2 films, 2 séries, 5 épisodes');
$ok($st['types'] === ['film' => 210, 'serie' => 135, 'anime' => 48], 'stats : répartition par type');
$ok($st['genres']['Action'] === 135 && $st['genres']['Aventure'] === 135 && !isset($st['genres']['Action & Adventure']), 'stats : genre combiné des séries réparti sur les genres simples, même temps jamais compté deux fois dans un genre');
$ok(App\Oeuvres\Format::genres(['Science-Fiction & Fantastique', 'Science-Fiction', 'Drame']) === ['Science-fiction', 'Fantastique', 'Drame'], 'genres : table de correspondance, libellés en français, sans doublon');
$ok($st['genres']['Drame'] === 110 + 135 && $st['genres']['Thriller'] === 110 && $st['genres']['Comédie'] === 100 && array_key_first($st['genres']) === 'Drame', 'stats : un titre compte dans chacun de ses genres, le plus regardé d\'abord');
Suivi::cocher($alex, ['revu' => true] + $d('film', 500, 'film'));
$st2 = Stats::calculer($alex, 'tout');
$ok($st2['minutes'] === $st['minutes'] + 110 && $st2['films'] === 2, 'stats : un revisionnage ajoute son temps, le film compte une fois');
// Revisionnages (section 8, « Nouvelles stats ») : passages après le premier, par film ou par épisode.
$ok($st['revus'] === null, 'revisionnages : aucun titre revu, aucune donnée (bloc absent)');
$rv = $st2['revus'];
$ok($rv !== null && $rv['minutes'] === 110 && $rv['part'] === (int) round(100 * 110 / $st2['minutes']) && $rv['part'] === 22
    && ($rv['titre']['tmdb_id'] ?? 0) === 500 && $rv['titre']['fois'] === 1 && $rv['titre']['minutes'] === 110, 'revisionnages : film revu une fois, 110 min à revoir, 22 % du temps, titre le plus revu');
$dernier = (int) Db::run('SELECT MAX(id) FROM visionnages')->fetchColumn();
for ($i = 0; $i < 3; $i++) {
    Suivi::cocher($alex, ['revu' => true] + $d('serie', 100, 'episode', 1, 1));
}
$rv = Stats::calculer($alex, 'tout')['revus'];
$ok($rv['minutes'] === 110 + 3 * 50 && ($rv['titre']['tmdb_id'] ?? 0) === 100 && $rv['titre']['media'] === 'serie' && $rv['titre']['fois'] === 3 && $rv['titre']['minutes'] === 150,
    'revisionnages : un épisode revu 3 fois (150 min) passe devant le film (110 min) ; heures à revoir additionnées');
Db::run('UPDATE visionnages SET vu_le = ? WHERE membre_id = ? AND media = ? AND id <= ?', [(date('Y') - 1) . '-06-01 20:00:00', $alex, 'serie', $dernier]);
$an = Stats::calculer($alex, 'annee');
$ok($an['revus']['minutes'] === 260 && $an['revus']['part'] === (int) round(100 * 260 / $an['minutes']), 'revisionnages : épisode vu l\'an dernier et revu cette année, compté dans « Cette année »');
Db::run('UPDATE oeuvres SET titre = ? WHERE media = ? AND tmdb_id = ?', ['', 'serie', 100]);
$ok((Stats::calculer($alex, 'tout')['revus']['titre']['tmdb_id'] ?? 0) === 500, 'revisionnages : titre sans nom dans le cache jamais montré, le suivant le remplace');
Db::run('UPDATE oeuvres SET titre = ? WHERE media = ? AND tmdb_id = ?', ['La Série', 'serie', 100]);
Db::run('DELETE FROM visionnages WHERE id > ?', [$dernier]);
$ok(Stats::calculer($alex, 'tout')['revus']['minutes'] === 110, 'revisionnages : cas remis en place');
Db::run('UPDATE visionnages SET vu_le = ? WHERE membre_id = ? AND media = ?', [(date('Y') - 1) . '-06-01 20:00:00', $alex, 'serie']);
$an = Stats::calculer($alex, 'annee');
$ok($an['episodes'] === 0 && $an['series'] === 0 && $an['films'] === 2, 'stats : période « cette année », les épisodes de l\'an dernier sortent');
$ok(Stats::jours(3456) === '2,4' && Stats::calculer($lea, 'tout')['minutes'] === 100, 'stats : jours à une décimale ; chaque membre ne voit que ses visionnages');
// Rythme (refonte du 2026-12-06) : dates fixées le temps des cas, puis remises.
$datesAvant = Db::run('SELECT id, vu_le FROM visionnages WHERE membre_id = ?', [$alex])->fetchAll();
Db::run('UPDATE visionnages SET vu_le = ? WHERE membre_id = ? AND media = ?', ['2025-06-01 20:00:00', $alex, 'serie']);
Db::run('UPDATE visionnages SET vu_le = ? WHERE membre_id = ? AND media = ?', ['2026-03-02 21:00:00', $alex, 'film']);
Db::run('UPDATE visionnages SET vu_le = ? WHERE id = (SELECT MAX(id) FROM visionnages WHERE membre_id = ? AND media = ?)', ['2026-03-07 20:00:00', $alex, 'film']);
$t = (int) strtotime('2026-03-20 12:00:00');
$r = Stats::calculer($alex, 'tout', $t);
$ok($r['minutes'] === 503 && $r['semaine'] === [1 => 210, 2 => 0, 3 => 0, 4 => 0, 5 => 0, 6 => 110, 7 => 183], 'stats : temps par jour de la semaine (lundi 210, samedi 110, dimanche 183), somme égale au total');
$pts = $r['chrono']['points'];
$ok($r['chrono']['pas'] === 'mois' && count($pts) === 10 && $pts[0] === ['cle' => '2025-06', 'court' => 'juin', 'long' => 'juin 2025', 'minutes' => 183]
    && end($pts) === ['cle' => '2026-03', 'court' => 'mars', 'long' => 'mars 2026', 'minutes' => 320] && $pts[1]['minutes'] === 0, 'stats : mois par mois depuis le premier visionnage, mois vides compris');
$ok($r['premier'] === '2025-06-01' && $r['parSemaine'] === 12, 'stats : moyenne par semaine depuis le premier visionnage (503 min sur 41,7 semaines)');
$ok(count(Stats::calculer($alex, 'tout', (int) strtotime('2027-02-10 12:00:00'))['chrono']['points']) === Stats::MOIS_MAX, 'stats : 12 mois au plus depuis toujours');
$r = Stats::calculer($alex, 'annee', $t);
$ok(array_column($r['chrono']['points'], 'minutes') === [0, 0, 320] && $r['minutes'] === 320, 'stats : cette année, de janvier à ce mois');
$r = Stats::calculer($alex, 'mois', $t);
$ok($r['chrono']['pas'] === 'semaine' && array_column($r['chrono']['points'], 'minutes') === [320, 0, 0] && $r['chrono']['points'][0]['long'] === 'du 1er au 7 mars' && $r['chrono']['points'][2]['court'] === '15 au 21'
    && $r['parSemaine'] === 121, 'stats : ce mois, semaine par semaine jusqu\'à aujourd\'hui ; moyenne sur 2,6 semaines');
$ok(Stats::calculer($alex, 'mois', (int) strtotime('2026-03-10 12:00:00'))['parSemaine'] === null && Stats::calculer($lea, 'mois', $t)['chrono']['points'] === [], 'stats : pas de moyenne sous deux semaines ; aucun visionnage, aucune colonne');
$ok(Stats::heuresCourtes(0) === '0' && Stats::heuresCourtes(1) === '0,1' && Stats::heuresCourtes(24) === '0,4' && Stats::heuresCourtes(144) === '2,4' && Stats::heuresCourtes(600) === '10' && Stats::heuresCourtes(3725) === '62'
    && Stats::dateLongue('2026-04-14') === '14 avril 2026' && Stats::dateLongue('2026-05-01') === '1er mai 2026', 'stats : heures courtes des colonnes, dates en toutes lettres');
foreach ($datesAvant as $l) {
    Db::run('UPDATE visionnages SET vu_le = ? WHERE id = ?', [$l['vu_le'], $l['id']]);
}
// Visionnage importé sans date (décision du 2026-12-09) : dans les totaux, jamais dans une période ni dans le rythme.
$tout = Stats::calculer($alex, 'tout');
$an = Stats::calculer($alex, 'annee');
$semaine = Suivi::accueil($alex)['semaine'];
$sd = (int) Db::run('SELECT id FROM visionnages WHERE membre_id = ? AND media = ? AND tmdb_id = ?', [$alex, 'film', 501])->fetchColumn();
Db::run('UPDATE visionnages SET date_inconnue = 1 WHERE id = ?', [$sd]);
$tout2 = Stats::calculer($alex, 'tout');
$an2 = Stats::calculer($alex, 'annee');
$ok($tout2['minutes'] === $tout['minutes'] && $tout2['films'] === $tout['films'] && $tout2['sansDate'] === 1 && $tout['sansDate'] === 0
    && array_sum($tout2['semaine']) === array_sum($tout['semaine']) - 100 && array_sum(array_column($tout2['chrono']['points'], 'minutes')) === array_sum(array_column($tout['chrono']['points'], 'minutes')) - 100,
    'sans date : compté dans le total « Depuis toujours », absent des jours de la semaine et des mois');
$ok($an2['minutes'] === $an['minutes'] - 100 && $an2['films'] === $an['films'] - 1, 'sans date : absent de « Cette année » (100 min et un film de moins)');
$semaine2 = Suivi::accueil($alex)['semaine'];
$ok($semaine2['films'] === $semaine['films'] - 1 && $semaine2['minutes'] === $semaine['minutes'] - 100 && count(array_filter(Durees::visionnages($alex), static fn (array $v): bool => $v['sans_date'])) === 1,
    'sans date : absent des 7 derniers jours de l\'accueil, gardé dans l\'historique');
$_SERVER['REQUEST_METHOD'] = 'GET';
$_GET = [];
$_SERVER['REQUEST_URI'] = '/stats/';
[$html] = $appeler([P::class, 'stats']);
$ok(str_contains($html, '1 visionnage importé sans date compte dans tes totaux, mais pas dans les périodes.'), 'page Mes stats : une phrase dit le visionnage sans date');
Db::run('UPDATE visionnages SET date_inconnue = 0 WHERE id = ?', [$sd]);
[$html] = $appeler([P::class, 'stats']);
$ok(!str_contains($html, 'importé sans date') && !str_contains($html, 'importés sans date'), 'page Mes stats : aucune phrase sans visionnage sans date');
$_SERVER['REQUEST_METHOD'] = 'POST';

// ---------------------------------------------------------------- Ma liste (F9, F33)
Suivi::changerStatut($alex, 'serie', 100, 'pause', Suivi::cle());
$l = Liste::lire($alex, null, 'tout', 'presque', false);
$ok($l['total'] === 4 && $l['compteurs'] === ['a_voir' => 0, 'en_cours' => 0, 'vu' => 3, 'pause' => 1, 'abandon' => 0], 'liste : nombre de titres par statut');
$ok($l['statut'] === 'vu' && count($l['titres']) === 3, 'liste : sans statut choisi, le premier qui a des titres (Vu)');
$l = Liste::lire($alex, 'vu', 'film', 'titre', false);
$ok(array_column($l['titres'], 'titre') === ['Élan', 'Le Film'] && $l['compteurs']['vu'] === 2, 'liste : type Films, tri par titre sans tenir compte des accents');
$ok(Liste::lire($alex, 'vu', 'anime', 'presque', false)['titres'][0]['libelle'] === 'Vu', 'liste : type Anime, état écrit en toutes lettres');
$ok(Liste::lire($alex, 'vu', 'tout', 'presque', false)['tri'] === 'recent' && !isset(Liste::tris('vu')['presque']) && isset(Liste::tris('en_cours')['presque']) && Liste::lire($alex, 'en_cours', 'tout', null, false)['tri'] === 'presque', 'liste : « Presque fini » seulement pour En cours et En pause, sinon « Ajouté récemment »');
$ok(App\Suivi\PagesController::adresseListe(['statut' => 'vu', 'type' => 'tout', 'tri' => 'presque', 'vue' => 'grille', 'tout' => null]) === '/liste/?statut=vu' && App\Suivi\PagesController::adresseListe(['statut' => 'vu', 'type' => 'tout', 'tri' => 'titre', 'vue' => 'grille', 'tout' => null]) === '/liste/?statut=vu&tri=titre', 'liste : adresse sans tri sans objet ni tri par défaut');
$p = Liste::lire($alex, 'pause', 'tout', 'presque', false)['titres'][0];
$ok($p['vus'] === 3 && $p['total'] === 3, 'liste : progression d\'une série lue dans le cache');
Db::run('UPDATE suivis SET statut = ? WHERE membre_id = ?', ['en_cours', $alex]);
Suivi::cocher($alex, ['revu' => true] + $d('serie', 100, 'serie'));
Suivi::revoir($alex, 100, Suivi::cle());
Suivi::cocher($alex, $d('serie', 100, 'episode', 1, 1));
Db::run('UPDATE suivis SET statut = ?, passage = 1, fois = 0 WHERE membre_id = ? AND tmdb_id = 200', ['en_cours', $alex]);
Db::run('DELETE FROM visionnages WHERE membre_id = ? AND tmdb_id = 200 AND episode = 2', [$alex]);
$titres = Liste::lire($alex, 'en_cours', 'tout', 'presque', false)['titres'];
$ok(array_slice(array_column($titres, 'tmdb'), 0, 2) === [200, 100] && count($titres) === 4 &&$titres[0]['reste'] === 24 && $titres[1]['reste'] === 85, 'liste : « Presque fini », 24 min restantes avant 1 h 25, puis les films');
$ok(Liste::lire($lea, null, 'tout', 'presque', false)['total'] === 1 && Liste::lire($lea, 'en_cours', 'tout', 'presque', false)['titres'] === [], 'accès : la liste de lea ne contient rien d\'alex');
for ($i = 0; $i < 63; $i++) {
    Db::run('INSERT INTO suivis (membre_id, media, tmdb_id, statut, passage, fois, maj_le, ajoute_le) VALUES (?, ?, ?, ?, 1, 0, ?, ?)', [$lea, 'film', 9000 + $i, 'a_voir', now(), now()]);
    Db::run('INSERT INTO oeuvres (media, tmdb_id, type, titre, complet, recupere_le) VALUES (?, ?, ?, ?, 1, ?)', ['film', 9000 + $i, 'film', 'Film ' . $i, now()]);
}
$ok(count(Liste::lire($lea, 'a_voir', 'tout', 'recent', false)['titres']) === Liste::PAR_PAGE && count(Liste::lire($lea, 'a_voir', 'tout', 'recent', true)['titres']) === 63, 'liste : 60 titres puis « Tout afficher » (63)');

$_SERVER['REQUEST_METHOD'] = 'GET';
$_GET = ['statut' => 'en_cours', 'vue' => 'liste'];
$_SERVER['REQUEST_URI'] = '/liste/?statut=en_cours&vue=liste';
[$html] = $appeler([P::class, 'liste']);
$ok(str_contains($html, '<meta name="robots" content="noindex">') && str_contains($html, 'href="/liste/?statut=a_voir&amp;vue=liste"') && str_contains($html, 'aria-current="page">En cours'), 'page Ma liste : noindex, filtres en vrais liens, statut courant marqué');
$ok(str_contains($html, 'href="/anime/200/"') && str_contains($html, 'name="episode" value="2"') && str_contains($html, "reste\u{00A0}24\u{00A0}min"), 'page Ma liste (vue liste) : lien vers la fiche, « Vu » de l\'épisode suivant, temps restant');
$_GET = ['statut' => 'pas-un-statut', 'tri' => '<script>', 'type' => 'serie'];
[$html] = $appeler([P::class, 'liste']);
$ok(!str_contains($html, '<script>') && str_contains($html, 'aria-current="true">Séries'), 'page Ma liste : valeurs inconnues ramenées aux choix permis');

// ---------------------------------------------------------------- pages : stats, bienvenue, états vides
$_GET = [];
$_SERVER['REQUEST_URI'] = '/stats/';
[$html] = $appeler([P::class, 'stats']);
$ok(str_contains($html, 'Tes genres') && str_contains($html, '<p class="stats-champion__nom">') && str_contains($html, 'films vus') && str_contains($html, 'Quand tu regardes'), 'page Mes stats : billet, genre en tête, rythme');
$ok(str_contains($html, 'aria-current="true">Depuis toujours</a>') && str_contains($html, 'href="/stats/?periode=mois"') && !str_contains($html, '<select') && str_contains($html, 'src="' . asset('/assets/js/stats.js') . '"') && !str_contains($html, ' style="'), 'page Mes stats : période en vrais liens, courante marquée ; aucun style en ligne');
$ok(str_contains($html, 'class="conteneur profil-entete"') && str_contains($html, '<h1 id="t-stats">Mes stats</h1>') && preg_match('#<nav class="conteneur profil-onglets"[^>]*>.*?<a href="/stats/" aria-current="page">#s', $html) === 1
    && str_contains($html, 'href="/@alex/"') && str_contains($html, 'href="' . asset('/assets/css/profil-onglets.css') . '"'),
    'page Mes stats : haut de la famille du profil (bandeau compact, onglets, Mes stats courant), fil d\'Ariane par le profil');
// Alex : la série 100 revue en entier puis son épisode 1 (4 épisodes revus, 185 min), le film 500 revu une fois (110 min).
$revusHtml = substr($html, (int) strpos($html, 'class="stats-revus"'), 2000);
$ok(str_contains($html, 'Tes revisionnages') && str_contains($revusHtml, 'Ton titre le plus revu') && str_contains($revusHtml, 'href="/serie/100/">La Série</a>')
    && str_contains($revusHtml, "4\u{00A0}épisodes revus, 3\u{00A0}h\u{00A0}05") && str_contains($revusHtml, "4\u{00A0}h\u{00A0}55") && str_contains($revusHtml, 'Part de ton temps') && str_contains($revusHtml, Stats::calculer($alex, 'tout')['revus']['part'] . "\u{00A0}%"),
    'page Mes stats : bloc des revisionnages (titre le plus revu lié à sa fiche, heures à revoir, part du temps)');
$ok(Stats::heures(0) === "0\u{00A0}h" && Stats::heures(95) === "1\u{00A0}h\u{00A0}35" && App\Oeuvres\Format::duree(45) === "45\u{00A0}min", 'durées : espaces insécables entre nombre et unité, jamais coupées en fin de ligne');
$html = View::capture('legal/confidentialite', ['page_titre' => 'Confidentialité', 'traitements' => []]);
$ok(str_contains($html, 'ton thème et tes réglages d\'affichage') && str_contains($html, 'stockage local') && str_contains($html, 'sans cookie') && str_contains($html, 'enregistre avec ton compte'), 'confidentialité : thème et réglages d\'affichage cités (navigateur sans cookie, puis compte une fois connecté)');
$html = View::capture('legal/credits', ['page_titre' => 'Crédits', 'polices' => []]);
$tmdb = substr($html, (int) strpos($html, 'id="cr-tmdb"'), (int) strpos($html, 'id="cr-polices"') - (int) strpos($html, 'id="cr-tmdb"'));
$ok(str_contains($tmdb, '<a class="legal__tmdb" href="https://www.themoviedb.org"><img src="/assets/img/tmdb.svg') && str_contains($tmdb, 'alt="TMDB"'), 'crédits : logo approuvé de TMDB dans « Fiches et affiches », lien vers themoviedb.org');
$ok(MembreAuth::connexion('lea@exemple.org', $mdp) === 'ok', 'compte lea connecté');
Db::run('DELETE FROM suivis WHERE membre_id = ?', [$lea]);
Db::run('DELETE FROM visionnages WHERE membre_id = ?', [$lea]);
[$html] = $appeler([P::class, 'stats']);
$ok(str_contains($html, 'Coche un premier titre pour voir tes stats') && substr_count($html, 'class="bouton"') === 1 && !str_contains($html, 'Tes genres'), 'page Mes stats vide : une phrase, une seule action');
$_SERVER['REQUEST_URI'] = '/liste/';
[$html] = $appeler([P::class, 'liste']);
$ok(str_contains($html, 'Ta liste est vide') && str_contains($html, 'href="/bienvenue/"') && substr_count($html, 'class="bouton"') === 1 && str_contains($html, '<a class="lien-fleche" href="/recherche/">Chercher un titre<'), 'page Ma liste vide : « Remplir en 2 minutes » seul bouton, « Chercher un titre » en lien (F31)');
$_SERVER['REQUEST_URI'] = '/bienvenue/';
[$html] = $appeler([P::class, 'bienvenue']);
$ok(str_contains($html, 'Tu l\'as vu ?') && str_contains($html, '1 / 3') && str_contains($html, 'name="retour" value="/bienvenue/?n=2"') && str_contains($html, 'href="/bienvenue/?n=2"') && !str_contains($html, 'class="onglets"'), 'Bienvenue : premier titre, Vu revient au suivant, Pas vu passe, sans onglets du bas');
$ok(!str_contains($html, ' data-suivi>') && str_contains($html, 'name="portee" value="film"'), 'Bienvenue : « Vu » en envoi classique (la page suivante est le titre suivant)');
Suivi::cocher($lea, $d('serie', 100, 'serie'));
$_SERVER['REQUEST_URI'] = '/stats/';
$_GET = [];
[$html] = $appeler([P::class, 'stats']);
$ok(str_contains($html, 'Ce que tu regardes') && !str_contains($html, 'Tes revisionnages') && !str_contains($html, 'stats-revus'), 'page Mes stats : rien de revu, bloc des revisionnages absent');
$_SERVER['REQUEST_URI'] = '/bienvenue/';
$_GET = ['n' => '2'];
[$html] = $appeler([P::class, 'bienvenue']);
$ok(str_contains($html, '3 / 3') && str_contains($html, 'Élan'), 'Bienvenue : un titre déjà dans la liste est sauté');
$_GET = ['n' => '4'];
[$html] = $appeler([P::class, 'bienvenue']);
$ok(str_contains($html, 'C\'est noté') && str_contains($html, 'href="/liste/"'), 'Bienvenue : fin, « Voir ma liste »');

// ---------------------------------------------------------------- historique en CSV (F3)
Db::run('UPDATE oeuvres SET titre = ? WHERE media = ? AND tmdb_id = ?', ['=HYPERLINK("http://piege.exemple")', 'serie', 100]);
Db::run('UPDATE membres SET pseudo = ? WHERE id = ?', ['@lea', $lea]);
ob_start();
Export::ecrireCsv(fopen('php://output', 'wb'), P::lignesCsv($lea));
$csv = (string) ob_get_clean();
$ok(str_contains($csv, "'=HYPERLINK(") && !str_contains($csv, ';=HYPERLINK') && str_contains($csv, ";'@lea"), 'CSV : titre et pseudo qui commencent par = ou @ neutralisés par une apostrophe');
foreach (["=1+1", "+cmd", "-2+3", "@SUM(A1)", "\tx", "\rx", '  =1'] as $piege) {
    $ok(str_starts_with(Export::cellule($piege), "'"), 'CSV : cellule « ' . addcslashes($piege, "\t\r") . ' » neutralisée');
}
$lignesLea = substr_count($csv, "\r\n");
$ok(str_contains($csv, 'Visionnage;') && str_contains($csv, '"Ma liste";') && !str_contains($csv, 'Le Film') && $lignesLea === 1 + 5 + 1 + 3, 'CSV : compte, titres et visionnages de lea seulement (rien d\'alex)');
$ok(str_contains($csv, ';"Sans date"' . "\r\n") && substr_count($csv, ";non\r\n") === 3, 'CSV : colonne « Sans date » (non pour chaque visionnage daté)');
$_SERVER['REQUEST_URI'] = '/compte/mes-donnees.csv';
[$sortie, $e] = $appeler(static function (): void {
    // Le contrôleur termine par exit après l'envoi : on lit seulement les lignes produites pour le membre connecté.
    foreach (P::lignesCsv((int) MembreAuth::current()['id']) as $ligne) {
        echo implode(';', array_map([Export::class, 'cellule'], $ligne)), "\n";
    }
});
$ok($e === null && str_contains($sortie, "'@lea") && !str_contains($sortie, 'alex@exemple.org'), 'CSV : le membre connecté ne reçoit que ses données');

// ---------------------------------------------------------------- « Vu quand ? » des coches en lot (décision du 2026-12-09)
$zoe = Db::insert('INSERT INTO membres (email, pseudo, age_confirme_le, password_hash, confirme_le, cree_le) VALUES (?, ?, ?, ?, ?, ?)',
    ['zoe@exemple.org', 'zoe', now(), password_hash($mdp, PASSWORD_ARGON2ID), now(), now()]);
$q = static fn (array $src): ?array => S::demande($src + ['media' => 'serie', 'id' => '100', 'cle' => Suivi::cle()]);
$ok(($q(['portee' => 'serie', 'quand' => 'sortie'])['quand'] ?? null) === 'sortie' && ($q(['portee' => 'saison', 'saison' => '1', 'quand' => 'inconnu'])['quand'] ?? null) === 'inconnu'
    && $q(['portee' => 'serie'])['quand'] === null && $q(['portee' => 'serie', 'quand' => 'hier']) === null && $q(['portee' => 'episode', 'saison' => '1', 'episode' => '1', 'quand' => 'inconnu']) === null,
    'Vu quand : accepté pour une saison ou une série, refusé pour un épisode seul ou une valeur inconnue');
$dates = static fn (int $m, int $tmdb): array => Db::run('SELECT vu_le, date_inconnue FROM visionnages WHERE membre_id = ? AND tmdb_id = ? ORDER BY saison, episode, id', [$m, $tmdb])->fetchAll(PDO::FETCH_NUM);
Suivi::cocher($zoe, ['quand' => 'sortie'] + $d('serie', 100, 'serie'));
$ok($dates($zoe, 100) === [['2021-01-01 12:00:00', 0], ['2021-01-08 12:00:00', 0], ['2021-01-15 12:00:00', 0]], 'Vu quand, à la sortie : chaque épisode daté de sa diffusion');
Suivi::cocher($zoe, ['quand' => 'inconnu'] + $d('serie', 200, 'saison', 1));
$ok(array_column($dates($zoe, 200), 1) === [1, 1] && Durees::nombreSansDate($zoe) === 2, 'Vu quand, je ne sais plus : épisodes sans date');
Suivi::cocher($zoe, ['quand' => 'sortie'] + $d('film', 500, 'film'));
Suivi::cocher($zoe, ['quand' => 'aujourdhui'] + $d('film', 501, 'film'));
$ok($dates($zoe, 500) === [['2020-01-01 12:00:00', 0]] && substr((string) $dates($zoe, 501)[0][0], 0, 10) === date('Y-m-d') && $dates($zoe, 501)[0][1] === 0,
    'Vu quand d\'un film : à sa sortie (date de sortie), aujourd\'hui (maintenant)');
Db::run('UPDATE oeuvres SET nb_saisons = ? WHERE media = ? AND tmdb_id = ?', [3, 'serie', 100]);
$ok(Suivi::quandParDefaut('serie', 100) === 'inconnu' && Suivi::quandParDefaut('serie', 200) === 'aujourdhui' && Suivi::quandParDefaut('saison', 100) === 'aujourdhui' && Suivi::quandParDefaut('film', 500) === 'aujourdhui',
    'Vu quand : « Je ne sais plus » coché d\'avance pour une série de plus d\'une saison, sinon « Aujourd\'hui »');
$formulaire = static function (array $vars): string {
    ob_start();
    partial('suivi/formulaire', $vars + ['action' => '/suivi/vu/', 'retour' => '/serie/100/', 'bouton' => 'bouton', 'contenu' => 'Tout vu']);
    return (string) ob_get_clean();
};
$lot = $formulaire(['champs' => ['media' => 'serie', 'id' => 100, 'portee' => 'serie']]);
$ok(str_contains($lot, '<fieldset class="suivi-quand" data-suivi-quand data-fenetre-titre="Vu quand ?">') && str_contains($lot, '<legend class="suivi-quand__question">Vu quand ?</legend>')
    && str_contains($lot, 'name="quand" value="inconnu" checked') && substr_count($lot, 'type="radio" name="quand"') === 3 && strpos($lot, 'suivi-quand') < strpos($lot, '<button'),
    'Vu quand : boutons radio dans le formulaire de la coche en lot (sans JavaScript), avant le bouton, prêts pour la fenêtre');
$ok(!str_contains($formulaire(['champs' => ['media' => 'serie', 'id' => 100, 'portee' => 'episode', 'saison' => 1, 'episode' => 1]]), 'suivi-quand')
    && !str_contains($formulaire(['champs' => ['media' => 'film', 'id' => 500, 'portee' => 'film']]), 'suivi-quand'), 'Vu quand : jamais pour un épisode seul ni un film hors de Remplir ma liste');
$bienvenue = $formulaire(['champs' => ['media' => 'film', 'id' => 500, 'portee' => 'film'], 'quand' => true, 'quandEnLigne' => true]);
$ok(str_contains($bienvenue, '<fieldset class="suivi-quand suivi-quand--en-ligne">') && str_contains($bienvenue, 'À sa sortie') && str_contains($bienvenue, 'value="aujourdhui" checked'),
    'Vu quand de Remplir ma liste : dans la carte, « À sa sortie » pour un film, « Aujourd\'hui » coché d\'avance');
Db::run('UPDATE visionnages SET vu_le = ? WHERE membre_id = ? AND tmdb_id = 200', [date('Y-m-d H:i:s', time() + 60), $zoe]);
$derniers = array_column(App\Social\Profils::derniersVus($zoe), 'vu_le', 'tmdb_id');
$ok(($derniers[200] ?? null) === '' && ($derniers[100] ?? '') === '2021-01-15 12:00:00', 'derniers vus : aucun jour pour un titre vu sans date, le jour pour les autres');

// ---------------------------------------------------------------- accès sans session
MembreAuth::deconnexion();
foreach (['liste', 'stats', 'bienvenue', 'csv'] as $page) {
    $_SERVER['REQUEST_URI'] = '/' . $page . '/';
    [, $e] = $appeler([P::class, $page]);
    $ok($e !== null && $e->status === 303 && str_starts_with((string) $e->location, '/compte/connexion/'), 'accès : ' . $page . ' sans session, renvoi vers la connexion');
}

// ---------------------------------------------------------------- nettoyage
set_error_handler(static fn (): bool => true);
foreach (glob($base . '*') ?: [] as $f) {
    unlink($f);
}
restore_error_handler();
ob_end_flush();
fwrite(STDOUT, ($echecs === 0 ? 'Tous les cas passent.' : "$echecs cas en échec.") . PHP_EOL);
exit($echecs === 0 ? 0 : 1);
