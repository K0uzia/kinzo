<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

/**
 * « Dans le même esprit » des fiches (demande du 2026-12-12) sur une base SQLite temporaire, fausse source TMDB (aucun
 * appel réseau) : requête de découverte tirée de l'œuvre (mots-clés parlants, genre principal, animation obligatoire ou
 * exclue, anime en japonais, plancher de votes), titres exclus (l'œuvre, sa saga, « Si tu as aimé »), repli sous le
 * minimum (liste masquée, jamais similar de TMDB), un seul appel de plus par relecture et aucun à l'affichage, panne de
 * TMDB sans effet sur la liste en base, fiches en cache d'avant le changement (liste masquée, relue une fois en page).
 * php tests/EspritTest.php (code de sortie 1 si un cas échoue).
 */

ob_start();
$base = sys_get_temp_dir() . '/esprit-test-' . bin2hex(random_bytes(4)) . '.sqlite';
$_ENV['APP_ENV'] = 'local';
$_ENV['APP_KEY'] = str_repeat('ef', 32); // clé de test, jamais une vraie clé
$_ENV['APP_URL'] = 'https://site.exemple';
$_ENV['DB_DSN'] = 'sqlite:' . $base;
$_ENV['IMAGES_DIR'] = $base . '-images'; // images du test (marque de panne de TMDB comprise), jamais data/images
$_ENV['TMDB_API_READ'] = '';
$_ENV['TMDB_API_KEY'] = '';
require dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\Db;
use App\Core\HttpException;
use App\Core\Migrator;
use App\Oeuvres\Catalogue;
use App\Oeuvres\OeuvresController as O;
use App\Oeuvres\Source;
use App\Oeuvres\SourceIndisponible;

Migrator::run();
$_SERVER['REMOTE_ADDR'] = '203.0.113.9';
$_SERVER['HTTP_HOST'] = 'site.exemple';
$_SERVER['REQUEST_METHOD'] = 'GET';

final class SourceEsprit implements Source
{
    /** @var list<array{0: string, 1: array<string, string|int>}> */
    public array $decouvertes = [];
    /** @var array<string, int> appels par sorte */
    public array $appels = [];
    public bool $panneDecouverte = false;
    /** Nombre de titres rendus par la découverte. */
    public int $nombre = 12;
    /** @var array<int, array<string, mixed>> fiches brutes par identifiant TMDB (films et séries) */
    public array $fiches = [];

    private function compter(string $sorte): void
    {
        $this->appels[$sorte] = ($this->appels[$sorte] ?? 0) + 1;
    }

    public function recherche(string $texte, string $type, int $page): array { return ['page' => 1, 'total_pages' => 0, 'results' => []]; }
    public function tendances(string $media): array { return ['results' => []]; }
    public function connus(string $media): array { return ['results' => []]; }
    public function recommandations(string $media, int $id): array { return ['results' => []]; }
    public function saison(int $serie, int $numero): ?array { return null; }
    public function image(string $chemin, string $taille): ?string { return null; }

    public function decouvrir(string $media, array $filtres): array
    {
        $this->compter('decouvrir');
        $this->decouvertes[] = [$media, $filtres];
        if ($this->panneDecouverte) {
            throw new SourceIndisponible('TMDB muet (test).');
        }
        // Titres 900 à 900 + nombre ; 2 (recommandé) et 5 (saga) glissés en tête pour vérifier qu'ils sont écartés.
        $film = $media === 'film';
        $titre = static fn (int $id): array => $film
            ? ['id' => $id, 'title' => 'Esprit ' . $id, 'release_date' => '2015-01-01', 'genre_ids' => [16, 14], 'poster_path' => '/e' . $id . '.jpg', 'vote_count' => 900]
            : ['id' => $id, 'name' => 'Esprit ' . $id, 'first_air_date' => '2015-01-01', 'genre_ids' => [16, 10759], 'original_language' => 'ja', 'poster_path' => '/e' . $id . '.jpg', 'vote_count' => 900];
        return ['page' => 1, 'total_pages' => 1, 'results' => [
            $titre(2), $titre(5), ['id' => 77, 'media_type' => 'person', 'name' => 'Une personne'],
            ...array_map($titre, range(900, 899 + $this->nombre)),
        ]];
    }

    public function film(int $id): ?array
    {
        $this->compter('film');
        return $this->fiches[$id] ?? null;
    }

    public function serie(int $id): ?array
    {
        $this->compter('serie');
        return $this->fiches[$id] ?? null;
    }

    public function collection(int $id): ?array
    {
        $this->compter('collection');
        return $id !== 700 ? null : ['name' => 'La Saga', 'parts' => [['id' => 1, 'title' => 'Raya', 'release_date' => '2021-03-03'], ['id' => 5, 'title' => 'Raya 2', 'release_date' => '2026-01-01']]];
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
$source = new SourceEsprit();
Catalogue::$source = $source;
Catalogue::$apresEnvoi = false; // lectures différées faites tout de suite, dans l'ordre (comme en ligne de commande)

$mots = static fn (string $cle, array $liste): array => [$cle => array_map(static fn (array $m): array => ['id' => $m[0], 'name' => $m[1]], $liste)];
$genres = static fn (array $ids): array => array_map(static fn (int $id): array => ['id' => $id, 'name' => 'Genre ' . $id], $ids);

// ---------------------------------------------------------------- requête construite sur l'œuvre
$raya = [
    'id' => 1, 'title' => 'Raya et le dernier dragon', 'release_date' => '2021-03-03', 'original_language' => 'en', 'poster_path' => '/r.jpg',
    'genres' => $genres([16, 28, 12, 14, 10751]), 'belongs_to_collection' => ['id' => 700, 'name' => 'La Saga'],
    'keywords' => $mots('keywords', [[179431, 'duringcreditsstinger'], [12554, 'dragon'], [187056, 'Woman Director'], [2343, 'magic'], [3799, 'princess'],
        [12554, 'dragon'], [10, 'warrior woman'], [11, 'trust'], [12, 'southeast asia'], [13, 'betrayal']]),
    'recommendations' => ['results' => [['id' => 2, 'title' => 'Recommandé', 'genre_ids' => [16]], ['id' => 3, 'title' => 'Autre recommandé', 'genre_ids' => [16]]]],
];
$r = Catalogue::requeteEsprit('film', $raya);
$ok($r !== null && $r['with_keywords'] === '12554|2343|3799|10|11', 'requête : cinq premiers mots-clés parlants, l\'un ou l\'autre, sans doublon ni mots-clés vides de sens (générique, réalisatrice)');
$ok($r !== null && $r['with_genres'] === '16' && !isset($r['without_genres']) && !isset($r['with_original_language']), 'requête : œuvre animée, animation obligatoire');
$ok($r !== null && $r['sort_by'] === 'vote_count.desc' && $r['vote_count.gte'] === 200 && $r['page'] === 1, 'requête : titres connus d\'abord, plancher de votes des films');

$vraie = ['id' => 10, 'title' => 'Inception', 'genres' => $genres([28, 878, 12]), 'keywords' => $mots('keywords', [[1, 'dream'], [2, 'heist']])];
$r = Catalogue::requeteEsprit('film', $vraie);
$ok($r !== null && $r['with_genres'] === '28' && $r['without_genres'] === '16' && $r['with_keywords'] === '1|2', 'requête : prises de vue réelles, genre principal, animation exclue');

$anime = ['id' => 20, 'name' => 'Frieren', 'original_language' => 'ja', 'genres' => $genres([16, 10759, 10765]), 'keywords' => $mots('results', [[210024, 'anime'], [3, 'elf'], [4, 'based on manga'], [5, 'journey']])];
$r = Catalogue::requeteEsprit('serie', $anime);
$ok($r !== null && $r['with_genres'] === '16' && $r['with_original_language'] === 'ja' && $r['with_keywords'] === '3|5' && $r['vote_count.gte'] === 100, 'requête : anime (mots-clés des séries), animation et japonais obligatoires, plancher des séries');

$serieAnimee = ['id' => 21, 'name' => 'Arcane', 'original_language' => 'en', 'genres' => $genres([16, 10765]), 'keywords' => $mots('results', [[6, 'steampunk']])];
$r = Catalogue::requeteEsprit('serie', $serieAnimee);
$ok($r !== null && $r['with_genres'] === '16' && !isset($r['with_original_language']), 'requête : série animée non japonaise, animation obligatoire, toutes langues');

$ok(Catalogue::requeteEsprit('film', ['id' => 30, 'genres' => $genres([18]), 'keywords' => $mots('keywords', [[179431, 'duringcreditsstinger'], [818, 'based on novel or book']])]) === null
    && Catalogue::requeteEsprit('film', ['id' => 31, 'genres' => $genres([18])]) === null
    && Catalogue::requeteEsprit('serie', ['id' => 32, 'keywords' => $mots('keywords', [[7, 'mauvaise clé']])]) === null,
    'requête : aucun mot-clé parlant (ou mots-clés des films sur une série) : aucune requête');
$sansGenre = Catalogue::requeteEsprit('film', ['id' => 33, 'keywords' => $mots('keywords', [[8, 'robot']])]);
$ok($sansGenre !== null && !isset($sansGenre['with_genres']) && $sansGenre['without_genres'] === '16', 'requête : œuvre sans genre, mots-clés seuls, animation exclue');

// ---------------------------------------------------------------- titres retenus
$page = $source->decouvrir('film', []);
$t = Catalogue::titresEsprit('film', 1, $page, [2, 5]);
$ok(count($t) === 12 && array_column($t, 'tmdb_id') === range(900, 911), 'titres : recommandé, saga et personne écartés, ordre de TMDB gardé');
$t = Catalogue::titresEsprit('film', 900, ['results' => [...$page['results'], ...$page['results']]], []);
$ok(count($t) === 13 && !in_array(900, array_column($t, 'tmdb_id'), true) && count(array_unique(array_column($t, 'tmdb_id'))) === 13, 'titres : l\'œuvre elle-même écartée, doublons retirés');
$ok(count(Catalogue::titresEsprit('film', 1, ['results' => array_fill(0, 30, $page['results'][3])], [])) === 0
    && count(Catalogue::titresEsprit('film', 1, ['results' => array_slice($page['results'], 3, 2)], [])) === 0
    && count(Catalogue::titresEsprit('film', 1, ['results' => array_slice($page['results'], 3, 3)], [])) === 3,
    'titres : moins de trois titres, aucun (la liste se masque) ; trois, gardés');
$serieDansFilms = ['id' => 950, 'media_type' => 'tv', 'name' => 'Série', 'genre_ids' => [16]];
$ok(!in_array(950, array_column(Catalogue::titresEsprit('film', 1, ['results' => [...array_slice($page['results'], 3, 4), $serieDansFilms]], []), 'tmdb_id'), true), 'titres : autre média écarté');
$ok(count(Catalogue::titresEsprit('film', 1, ['results' => array_slice($page['results'], 0, 25)], [])) <= 20, 'titres : 20 au plus');

// ---------------------------------------------------------------- lecture d'une fiche
$source->decouvertes = [];
$source->appels = [];
$source->fiches[1] = $raya;
$_SERVER['REQUEST_URI'] = '/film/1/';
[$html] = $appeler(static fn () => O::film('1'));
$f = Catalogue::film(1);
$ok(($source->appels['film'] ?? 0) === 1 && ($source->appels['decouvrir'] ?? 0) === 1 && ($source->appels['collection'] ?? 0) === 1, 'fiche lue : un seul appel de plus (la découverte), après la saga');
$ok($source->decouvertes[0][0] === 'film' && $source->decouvertes[0][1]['with_keywords'] === '12554|2343|3799|10|11' && $f['details']['esprit'] === $source->decouvertes[0][1],
    'fiche lue : la requête envoyée est celle de l\'œuvre, gardée avec la fiche');
$liees = array_column(Catalogue::liees($f, 'similaire'), 'tmdb_id');
$ok($liees === range(900, 911), 'fiche lue : « Dans le même esprit » sans le titre, sa saga (5) ni « Si tu as aimé » (2)');
$ok(str_contains($html, 'Dans le même esprit') && str_contains($html, 'href="/film/900/"') && str_contains($html, 'role="tab"'), 'page : onglets « Si tu as aimé » et « Dans le même esprit », liens vers les titres');
$ok(!str_contains($html, 'princess') && !str_contains($html, 'warrior woman') && !str_contains($html, '12554'), 'page : mots-clés jamais affichés');

[$html] = $appeler(static fn () => O::film('1'));
$ok(($source->appels['film'] ?? 0) === 1 && ($source->appels['decouvrir'] ?? 0) === 1 && str_contains($html, 'href="/film/900/"'), 'affichage suivant : aucun appel, liste servie depuis la base');

// TMDB muet pour la découverte à la relecture : fiche relue, liste d'avant gardée.
Db::run('UPDATE oeuvres SET recupere_le = ? WHERE media = ? AND tmdb_id = ?', [date('Y-m-d H:i:s', time() - 8 * 86400), 'film', 1]);
$source->panneDecouverte = true;
[$html] = $appeler(static fn () => O::film('1'));
$ok(($source->appels['film'] ?? 0) === 2 && ($source->appels['decouvrir'] ?? 0) === 2 && array_column(Catalogue::liees(Catalogue::film(1), 'similaire'), 'tmdb_id') === range(900, 911) && str_contains($html, 'href="/film/900/"'),
    'relecture, découverte en panne : fiche servie, liste d\'avant gardée');
$source->panneDecouverte = false;

// Trop peu de titres à la relecture : liste masquée, jamais remplacée par autre chose.
Db::run('UPDATE oeuvres SET recupere_le = ? WHERE media = ? AND tmdb_id = ?', [date('Y-m-d H:i:s', time() - 8 * 86400), 'film', 1]);
$source->nombre = 2;
[$html] = $appeler(static fn () => O::film('1'));
$ok(Catalogue::liees(Catalogue::film(1), 'similaire') === [] && !str_contains($html, 'Dans le même esprit') && str_contains($html, 'Si tu as aimé') && !str_contains($html, 'role="tab"'),
    'relecture, moins de trois titres : « Dans le même esprit » masqué, « Si tu as aimé » seul, sans onglets');
$source->nombre = 12;

// Œuvre devenue sans mot-clé parlant : liste retirée, aucun appel de découverte.
Db::run('UPDATE oeuvres SET recupere_le = ? WHERE media = ? AND tmdb_id = ?', [date('Y-m-d H:i:s', time() - 8 * 86400), 'film', 1]);
$source->fiches[1]['keywords'] = $mots('keywords', [[179431, 'duringcreditsstinger']]);
$avant = $source->appels['decouvrir'];
[$html] = $appeler(static fn () => O::film('1'));
$ok($source->appels['decouvrir'] === $avant && Catalogue::liees(Catalogue::film(1), 'similaire') === [] && Catalogue::film(1)['details']['esprit'] === null, 'relecture, aucun mot-clé parlant : aucun appel, aucune liste');
$source->fiches[1] = $raya;

// ---------------------------------------------------------------- anime
$source->fiches[20] = $anime + ['first_air_date' => '2023-09-29', 'poster_path' => '/fr.jpg', 'seasons' => [],
    'recommendations' => ['results' => [['id' => 901, 'name' => 'Recommandé', 'genre_ids' => [16], 'original_language' => 'ja']]]];
$_SERVER['REQUEST_URI'] = '/anime/20/';
[$html] = $appeler(static fn () => O::anime('20'));
$dernier = end($source->decouvertes);
$a = Catalogue::serie(20);
$ok($a['type'] === 'anime' && $dernier[0] === 'serie' && $dernier[1]['with_original_language'] === 'ja' && $dernier[1]['with_genres'] === '16', 'anime : découverte des séries, animation japonaise');
$ok(array_column(Catalogue::liees($a, 'similaire'), 'tmdb_id') === [2, 5, 900, ...range(902, 911)] && str_contains($html, 'Dans le même esprit') && str_contains($html, 'href="/anime/902/"'),
    'anime : recommandé (901) écarté, pas de saga pour une série, liste montrée');

// ---------------------------------------------------------------- fiches en cache d'avant le changement
// Fiche fraîche lue avec similar (details sans la clé esprit) : liste masquée ; relue une fois quand elle est montrée en
// page, jamais par les autres lectures (liste, calendrier, coches).
$source->fiches[40] = ['id' => 40, 'title' => 'Ancien', 'release_date' => '2010-01-01', 'genres' => $genres([18]), 'original_language' => 'fr',
    'keywords' => $mots('keywords', [[9, 'paris, france']])];
Db::insert('INSERT INTO oeuvres (media, tmdb_id, type, titre, details, complet, recupere_le) VALUES (?, ?, ?, ?, ?, 1, ?)', ['film', 40, 'film', 'Ancien', json_encode(['distribution' => []]), date('Y-m-d H:i:s')]);
$ancien = (int) Db::run('SELECT id FROM oeuvres WHERE tmdb_id = 40')->fetchColumn();
$semblable = Db::insert('INSERT INTO oeuvres (media, tmdb_id, type, titre, complet, recupere_le) VALUES (?, ?, ?, ?, 0, ?)', ['film', 41, 'film', 'Semblable de TMDB', date('Y-m-d H:i:s')]);
Db::run('INSERT INTO oeuvres_liees (source_id, sorte, rang, oeuvre_id) VALUES (?, ?, 1, ?)', [$ancien, 'similaire', $semblable]);
$appelsFilm = $source->appels['film'];
$f = Catalogue::film(40);
$ok($source->appels['film'] === $appelsFilm && Catalogue::liees($f, 'similaire') === [], 'fiche en cache d\'avant : lue hors page sans appel, ancienne liste (similar) jamais montrée');
$_SERVER['REQUEST_URI'] = '/film/40/';
[$html] = $appeler(static fn () => O::film('40'));
$f = Catalogue::film(40);
$ok($source->appels['film'] === $appelsFilm + 1 && array_key_exists('esprit', $f['details']) && !in_array(41, array_column(Catalogue::liees($f, 'similaire'), 'tmdb_id'), true)
    && end($source->decouvertes)[1]['without_genres'] === '16' && str_contains($html, 'href="/film/900/"') && !str_contains($html, 'href="/film/41/"'),
    'fiche en cache d\'avant, montrée en page : relue une fois, nouvelle liste, l\'ancienne retirée');
[$html] = $appeler(static fn () => O::film('40'));
$ok($source->appels['film'] === $appelsFilm + 1, 'fiche relue : affichages suivants sans appel');

// ---------------------------------------------------------------- nettoyage
set_error_handler(static fn (): bool => true);
foreach (glob($base . '*') ?: [] as $fichier) {
    unlink($fichier);
}
restore_error_handler();
ob_end_flush();
fwrite(STDOUT, ($echecs === 0 ? 'Tous les cas passent.' : "$echecs cas en échec.") . PHP_EOL);
exit($echecs === 0 ? 0 : 1);
