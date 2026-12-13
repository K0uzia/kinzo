<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

/**
 * Tests des œuvres (recherche, fiches, saisons, affiches) sur une base SQLite temporaire, avec une fausse source TMDB :
 * aucun appel réseau. php tests/OeuvresTest.php (code de sortie 1 si un cas échoue).
 * Couvre : classement film, série, anime ; cache en base ; rafraîchissement ; TMDB en panne ; 404 ; purge à 6 mois ;
 * identifiants invalides ; fiches ouvertes au visiteur sans donnée de membre ; conversion d'affiche en WebP (si GD le permet) ;
 * tendances de la semaine (cache d'un jour, panne, purge) et accueil public ; résumés en anglais faute de français (vrai
 * client et faux client HTTP), avec et sans la migration 550.
 */

ob_start(); // la session et ses en-têtes en ligne de commande
$base = sys_get_temp_dir() . '/oeuvres-test-' . bin2hex(random_bytes(4)) . '.sqlite';
$images = sys_get_temp_dir() . '/oeuvres-images-' . bin2hex(random_bytes(4));
$_ENV['APP_ENV'] = 'local';
$_ENV['APP_KEY'] = str_repeat('cd', 32); // clé de test, jamais une vraie clé
$_ENV['APP_URL'] = 'https://site.exemple';
$_ENV['DB_DSN'] = 'sqlite:' . $base;
$_ENV['IMAGES_DIR'] = $base . '-images'; // images du test (marque de panne de TMDB comprise), jamais data/images
$_ENV['TMDB_API_READ'] = '';
$_ENV['TMDB_API_KEY'] = '';
require dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\Db;
use App\Core\HttpException;
use App\Core\Migrator;
use App\Core\View;
use App\Membre\MembreAuth;
use App\Oeuvres\Affiches;
use App\Oeuvres\Catalogue;
use App\Oeuvres\OeuvresController as O;
use App\Oeuvres\Source;
use App\Oeuvres\SourceIndisponible;
use App\Oeuvres\Tmdb;

Migrator::run();
Affiches::$dossier = $images;

/** Fausse source : réponses au format de TMDB, compteur d'appels, panne à la demande. */
final class FausseSource implements Source
{
    public function collection(int $id): ?array
    {
        return null;
    }

    public function decouvrir(string $media, array $filtres): array
    {
        return ['page' => 1, 'total_pages' => 0, 'results' => []];
    }

    public int $appels = 0;
    public bool $panne = false;
    public string $titreFilm = 'Dune';
    public ?string $image = null;
    /** @var array<string, string> octets par chemin d'image (choix du fond) */
    public array $images = [];
    /** @var list<string> images de fond sans texte proposées pour Dune (vide : aucune) */
    public array $fondsDune = [];
    /** @var list<string> tailles TMDB demandées, dans l'ordre */
    public array $tailles = [];

    public function recherche(string $texte, string $type, int $page): array
    {
        $this->compter();
        return ['page' => 1, 'total_pages' => 1, 'results' => $texte === 'rien' ? [] : [
            ['media_type' => 'movie', 'id' => 438631, 'title' => 'Dune', 'original_title' => 'Dune', 'release_date' => '2021-09-15', 'poster_path' => '/dune.jpg', 'genre_ids' => [878], 'original_language' => 'en'],
            ['media_type' => 'tv', 'id' => 95396, 'name' => 'Severance', 'original_name' => 'Severance', 'first_air_date' => '2022-02-17', 'poster_path' => '/sev.jpg', 'genre_ids' => [18], 'original_language' => 'en'],
            ['media_type' => 'tv', 'id' => 1429, 'name' => 'L\'Attaque des Titans', 'original_name' => 'Shingeki no Kyojin', 'first_air_date' => '2013-04-07', 'poster_path' => '/snk.jpg', 'genre_ids' => [16, 10759], 'original_language' => 'ja'],
            ['media_type' => 'person', 'id' => 7, 'name' => 'Une personne'],
            ['media_type' => 'movie', 'id' => 'pas-un-entier', 'title' => 'Piège'],
            ['media_type' => 'movie', 'id' => 99, 'title' => 'Chemin piégé', 'poster_path' => '/../../etc/passwd'],
        ]];
    }

    public function tendances(string $media): array
    {
        $this->compter();
        return ['page' => 1, 'results' => $media === 'film' ? [
            ['media_type' => 'movie', 'id' => 438631, 'title' => 'Dune', 'original_title' => 'Dune', 'release_date' => '2021-09-15', 'poster_path' => '/dune.jpg', 'backdrop_path' => '/dune-fond.jpg', 'genre_ids' => [878], 'original_language' => 'en'],
            ['media_type' => 'movie', 'id' => 'pas-un-entier', 'title' => 'Piège'],
            ['media_type' => 'movie', 'id' => 0, 'title' => 'Zéro'],
            ['media_type' => 'movie', 'id' => 550, 'title' => 'Fight Club', 'poster_path' => '/../../etc/passwd', 'backdrop_path' => '/fc-fond.jpg'],
            ...array_map(static fn (int $i): array => ['media_type' => 'movie', 'id' => 1000 + $i, 'title' => 'Film ' . $i, 'poster_path' => '/film' . $i . '.jpg'], range(1, 6)),
        ] : [
            ['media_type' => 'tv', 'id' => 1429, 'name' => 'L\'Attaque des Titans', 'original_name' => 'Shingeki no Kyojin', 'poster_path' => '/snk.jpg', 'genre_ids' => [16], 'original_language' => 'ja'],
            ['media_type' => 'person', 'id' => 7, 'name' => 'Une personne'],
            ['media_type' => 'tv', 'id' => 95396, 'name' => 'Severance', 'poster_path' => '/sev.jpg', 'genre_ids' => [18], 'original_language' => 'en'],
        ]];
    }

    public function recommandations(string $media, int $id): array
    {
        return ['results' => []];
    }

    public function connus(string $media): array
    {
        $this->compter();
        return ['results' => []];
    }

    public function film(int $id): ?array
    {
        $this->compter();
        return $id !== 438631 ? null : [
            'id' => 438631, 'title' => $this->titreFilm, 'original_title' => 'Dune', 'release_date' => '2021-09-15', 'runtime' => 155,
            'overview' => 'Paul Atréides part pour Arrakis.', 'genres' => [['id' => 878, 'name' => 'Science-Fiction'], ['id' => 12, 'name' => 'Aventure']],
            'poster_path' => '/dune.jpg', 'backdrop_path' => '/dune-fond.jpg', 'original_language' => 'en',
            'production_countries' => [['iso_3166_1' => 'US', 'name' => 'United States of America']],
            'credits' => ['crew' => [['job' => 'Director', 'name' => 'Denis Villeneuve'], ['job' => 'Writer', 'name' => 'Jon Spaihts']]],
            'images' => ['backdrops' => array_map(static fn (string $c): array => ['file_path' => $c, 'iso_639_1' => null], $this->fondsDune)],
        ];
    }

    public function serie(int $id): ?array
    {
        $this->compter();
        return match ($id) {
            95396 => ['id' => 95396, 'name' => 'Severance', 'original_name' => 'Severance', 'first_air_date' => '2022-02-17', 'status' => 'Returning Series',
                'genres' => [['id' => 18, 'name' => 'Drame']], 'original_language' => 'en', 'origin_country' => ['US'], 'episode_run_time' => [],
                'number_of_seasons' => 2, 'number_of_episodes' => 19, 'poster_path' => '/sev.jpg', 'backdrop_path' => null,
                'seasons' => [['season_number' => 0, 'name' => 'Épisodes spéciaux', 'episode_count' => 1], ['season_number' => 1, 'name' => 'Saison 1', 'episode_count' => 9, 'poster_path' => '/s1.jpg'], ['season_number' => 2, 'name' => 'Saison 2', 'episode_count' => 10]]],
            1429 => ['id' => 1429, 'name' => 'L\'Attaque des Titans', 'original_name' => 'Shingeki no Kyojin', 'first_air_date' => '2013-04-07', 'status' => 'Ended', 'last_air_date' => '2023-11-04',
                'genres' => [['id' => 16, 'name' => 'Animation']], 'original_language' => 'ja', 'origin_country' => ['JP'], 'episode_run_time' => [24],
                'seasons' => [['season_number' => 1, 'name' => 'Saison 1', 'episode_count' => 2]]],
            default => null,
        };
    }

    public function saison(int $serie, int $numero): ?array
    {
        $this->compter();
        if ($serie !== 95396 || !in_array($numero, [0, 1, 2], true)) {
            return null;
        }
        if ($this->saisonSansEpisodes) {
            return ['name' => 'Saison ' . $numero];
        }
        if ($this->saisonVide) {
            return ['name' => 'Saison ' . $numero, 'episodes' => [['episode_number' => 1, 'name' => 'Épisode 1', 'overview' => ''], ['episode_number' => 2, 'name' => 'Épisode 2', 'overview' => '', 'still_path' => null]]];
        }
        return ['name' => 'Saison ' . $numero, 'episodes' => [
            ['episode_number' => 1, 'name' => 'Bonjour, Mme Cobel', 'overview' => 'Mark revient.', 'runtime' => 57, 'air_date' => '2025-01-17', 'still_path' => $this->still],
            ['episode_number' => 2, 'name' => '<script>alert(1)</script>', 'overview' => '', 'runtime' => null, 'air_date' => null],
            ['episode_number' => 2, 'name' => 'Doublon', 'overview' => ''],
        ]];
    }

    public bool $origineTropLourde = false;
    /** Saison rendue sans liste d'épisodes (réponse incomplète). */
    public bool $saisonSansEpisodes = false;
    /** Saison rendue sans image ni résumé d'épisode (TMDB pas encore complété en français). */
    public bool $saisonVide = false;
    /** Image (still_path) de l'épisode 1 de chaque saison de Severance. */
    public ?string $still = '/ep1.jpg';

    public function image(string $chemin, string $taille): ?string
    {
        $this->compter();
        $this->tailles[] = $taille;
        if ($this->origineTropLourde && $taille === 'original') {
            throw new App\Oeuvres\SourceIndisponible('Réponse de TMDB trop volumineuse.');
        }
        return $this->images[$chemin] ?? $this->image;
    }

    private function compter(): void
    {
        $this->appels++;
        if ($this->panne) {
            throw new SourceIndisponible('Panne simulée.');
        }
    }
}

$echecs = 0;
$ok = static function (bool $vrai, string $cas) use (&$echecs): void {
    fwrite(STDOUT, ($vrai ? 'ok     ' : 'ÉCHEC  ') . $cas . PHP_EOL);
    $echecs += $vrai ? 0 : 1;
};
$source = new FausseSource();
Catalogue::$source = $source;
$vieillir = static function (string $table, int $jours, string $colonne = 'recupere_le'): void {
    Db::run("UPDATE $table SET $colonne = ?", [date('Y-m-d H:i:s', time() - $jours * 86400)]);
};
/** Appel d'un contrôleur : HTML rendu, ou l'exception HTTP levée. @return array{0: string, 1: ?HttpException} */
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

// ---------------------------------------------------------------- règles simples
$ok(Catalogue::estAnime([16, 18], 'ja') && !Catalogue::estAnime([16], 'en') && !Catalogue::estAnime([18], 'ja'), 'anime : genre Animation et langue japonaise, les deux requis');
$ok(Catalogue::lien('anime', 1429) === '/anime/1429/' && Catalogue::lien('autre', 5) === '/film/5/', 'lien : type inconnu ramené à film');

// ---------------------------------------------------------------- recherche
$r = Catalogue::recherche('dune', 'tout', 1);
$types = array_column($r['resultats'], 'type', 'tmdb_id');
$ok($types === [438631 => 'film', 95396 => 'serie', 1429 => 'anime', 99 => 'film'], 'recherche : films, séries et anime classés, personnes et identifiants invalides écartés');
$piege = Db::run('SELECT affiche FROM oeuvres WHERE tmdb_id = 99')->fetchColumn();
$ok($piege === null, 'recherche : chemin d\'image hors format refusé (jamais dans un chemin de fichier)');
$ok((int) Db::run('SELECT COUNT(*) FROM oeuvres WHERE complet = 0')->fetchColumn() === 4, 'recherche : résultats posés en base comme lignes légères');
$ok(array_column(Catalogue::recherche('dune', 'anime', 1)['resultats'], 'tmdb_id') === [1429], 'recherche : filtre Anime');
$ok(array_column(Catalogue::recherche('dune', 'serie', 1)['resultats'], 'tmdb_id') === [95396], 'recherche : filtre Séries sans les anime');

// ---------------------------------------------------------------- fiches et cache
$source->appels = 0;
$f = Catalogue::film(438631);
$ok($f !== null && $f['complet'] === 1 && $f['genres'] === ['Science-fiction', 'Aventure'] && $f['realisation'] === ['Denis Villeneuve'] && (int) $f['duree'] === 155, 'fiche film : lue chez TMDB, genres (libellés français de la table) et réalisation gardés');
$ok($source->appels === 1, 'fiche film : un seul appel');
Catalogue::film(438631);
$ok($source->appels === 1, 'cache : fiche fraîche servie depuis la base, aucun appel');
$ok(Catalogue::recherche('dune', 'tout', 1)['resultats'][0]['complet'] === 1, 'recherche : une fiche complète n\'est pas écrasée par une ligne légère');

$vieillir('oeuvres', 8);
$source->titreFilm = 'Dune (nouveau titre)';
$f = Catalogue::film(438631);
$ok($source->appels === 3 && $f['titre'] === 'Dune (nouveau titre)', 'cache : fiche de plus de 7 jours relue chez TMDB');

$vieillir('oeuvres', 8);
$source->panne = true;
$f = Catalogue::film(438631);
$ok($f !== null && $f['titre'] === 'Dune (nouveau titre)', 'TMDB en panne : l\'ancienne fiche est servie');
try {
    Catalogue::serie(95396);
    $ok(false, 'TMDB en panne sans copie en base : erreur');
} catch (SourceIndisponible) {
    $ok(true, 'TMDB en panne sans copie en base : erreur (page 503 du site)');
}
$source->panne = false;
$ok(Catalogue::film(12345) === null, 'fiche inconnue chez TMDB : null (404)');

// ---------------------------------------------------------------- séries, saisons, anime
$s = Catalogue::serie(95396);
$ok($s !== null && $s['type'] === 'serie' && array_column($s['saisons'], 'numero') === [0, 1, 2], 'série : saisons posées, épisodes spéciaux compris');
$sa = Catalogue::saison($s, 2);
$ok($sa !== null && count($sa['episodes']) === 2 && $sa['episodes'][0]['titre'] === 'Bonjour, Mme Cobel' && (int) $sa['episodes'][0]['duree'] === 57, 'saison : épisodes gardés, doublon de numéro écarté');
$avant = $source->appels;
Catalogue::saison($s, 2);
$ok($source->appels === $avant, 'saison : servie depuis la base une fois lue');
$ok($sa['episodes'][0]['image'] === '/ep1.jpg' && $sa['episodes'][1]['image'] === null, 'saison : image de l\'épisode (still_path) gardée, absente sans image');
// Relecture : l'épisode garde sa ligne et sa miniature ; image changée chez TMDB, la copie part.
$ep1 = (int) $sa['episodes'][0]['id'];
$copie = Affiches::fichier('episode', $ep1, 'e185');
mkdir(dirname($copie), 0775, true);
file_put_contents($copie, 'copie');
$vieillir('saisons', 8, 'episodes_le');
$sa = Catalogue::saison($s, 2);
$ok((int) $sa['episodes'][0]['id'] === $ep1 && is_file($copie), 'saison relue : même épisode (même identifiant), miniature gardée');
$source->still = '/ep1-autre.jpg';
$vieillir('saisons', 8, 'episodes_le');
$sa = Catalogue::saison($s, 2);
$ok((int) $sa['episodes'][0]['id'] === $ep1 && $sa['episodes'][0]['image'] === '/ep1-autre.jpg' && !is_file($copie), 'saison relue : image changée chez TMDB, ancienne copie supprimée');
file_put_contents($copie, 'copie');
$ok(Catalogue::saison($s, 7) === null, 'saison absente de la série : null (404)');
// Saison marquée à jour seulement si TMDB a vraiment répondu ; saison lue vide (ni image ni résumé) relue le lendemain.
$s1 = static fn (): mixed => Db::run('SELECT episodes_le FROM saisons WHERE oeuvre_id = ? AND numero = 1', [$s['id']])->fetchColumn();
$dater = static fn (int $heures): mixed => Db::run('UPDATE saisons SET episodes_le = ? WHERE oeuvre_id = ? AND numero = 1', [date('Y-m-d H:i:s', time() - $heures * 3600), $s['id']]);
Db::run('UPDATE saisons SET episodes_le = NULL WHERE oeuvre_id = ? AND numero = 1', [$s['id']]); // jamais lue ($vieillir datait toutes les saisons)
$source->saisonSansEpisodes = true;
try {
    Catalogue::saison($s, 1);
    $ok(false, 'saison : réponse de TMDB sans liste d\'épisodes refusée');
} catch (SourceIndisponible) {
    $ok($s1() === null, 'saison : réponse de TMDB sans liste d\'épisodes, rien écrit, saison jamais marquée à jour');
}
$source->saisonSansEpisodes = false;
$source->saisonVide = true;
$sv = Catalogue::saison($s, 1);
$ok(count($sv['episodes']) === 2 && $sv['episodes'][0]['resume'] === null && $sv['episodes'][0]['image'] === null, 'saison : lue sans image ni résumé (TMDB incomplet)');
$dater(2);
$avant = $source->appels;
Catalogue::saison($s, 1);
$ok($source->appels === $avant, 'saison vide lue il y a 2 heures : servie depuis la base');
$source->saisonVide = false;
$dater(25);
$sv = Catalogue::saison($s, 1);
$ok($source->appels === $avant + 1 && $sv['episodes'][0]['image'] === '/ep1-autre.jpg' && $sv['episodes'][0]['resume'] === 'Mark revient.', 'saison sans image ni résumé : relue le lendemain, complétée');
$dater(25);
Catalogue::saison($s, 1);
$ok($source->appels === $avant + 1, 'saison complète : pas relue avant 7 jours');
$dater(8 * 24);
$le = $s1();
$source->panne = true;
$sv = Catalogue::saison($s, 1);
$source->panne = false;
$ok($sv !== null && count($sv['episodes']) === 2 && $s1() === $le, 'TMDB en panne : saison servie depuis la base, date inchangée (relue à la visite suivante)');
$a = Catalogue::serie(1429);
$ok($a !== null && $a['type'] === 'anime' && (int) $a['annee_fin'] === 2023, 'anime : série japonaise d\'animation, années de diffusion');

// ---------------------------------------------------------------- tâche planifiée : rafraîchir et purger
$vieillir('oeuvres', 151);
Db::run('UPDATE oeuvres SET recupere_le = ? WHERE tmdb_id = 1429', [date('Y-m-d H:i:s', time() - 100 * 86400)]);
$relues = Catalogue::rafraichir(10);
$fraiche = Db::run('SELECT recupere_le FROM oeuvres WHERE tmdb_id = 438631')->fetchColumn();
$ok($relues >= 2 && $fraiche >= date('Y-m-d H:i:s', time() - 60), 'tâche planifiée : fiches de plus de 150 jours relues');
$ok((string) Db::run('SELECT recupere_le FROM oeuvres WHERE tmdb_id = 1429')->fetchColumn() < date('Y-m-d H:i:s', time() - 99 * 86400), 'tâche planifiée : fiche de 100 jours laissée telle quelle');

$vieillir('oeuvres', 181);
$vieillir('saisons', 181);
$vieillir('saisons', 181, 'episodes_le');
Db::run('UPDATE oeuvres SET recupere_le = ? WHERE tmdb_id = 438631', [now()]);
Catalogue::purger();
$restent = Db::run('SELECT tmdb_id FROM oeuvres ORDER BY tmdb_id')->fetchAll(PDO::FETCH_COLUMN);
$ok(array_map('intval', $restent) === [438631], 'purge : tout ce qui a plus de 180 jours supprimé, le reste gardé');
$ok((int) Db::run('SELECT COUNT(*) FROM saisons')->fetchColumn() === 0 && (int) Db::run('SELECT COUNT(*) FROM episodes')->fetchColumn() === 0, 'purge : saisons et épisodes supprimés avec leur série');
$ok(!is_file($copie), 'purge : miniatures des épisodes supprimées avec leur saison (6 mois au plus, TMDB API Terms §1.C)');

// ---------------------------------------------------------------- affiches
$gd = function_exists('imagewebp') && function_exists('imagecreatetruecolor') && function_exists('imagejpeg');
if ($gd) {
    $img = imagecreatetruecolor(400, 600);
    imagefill($img, 0, 0, imagecolorallocate($img, 200, 120, 40));
    ob_start();
    imagejpeg($img, null, 90);
    $source->image = (string) ob_get_clean();
    $id = (int) Db::run('SELECT id FROM oeuvres WHERE tmdb_id = 438631')->fetchColumn();
    [$sortie] = $appeler(static fn () => O::image('oeuvre', (string) $id, 'a185'));
    $fichier = Affiches::fichier('oeuvre', $id, 'a185');
    $info = is_file($fichier) ? getimagesize($fichier) : false;
    $ok($info !== false && $info[2] === IMAGETYPE_WEBP && $info[0] === 185 && $sortie === file_get_contents($fichier), 'affiche : convertie en WebP à 185 px, rangée hors de public/ puis servie');
    $avant = $source->appels;
    $appeler(static fn () => O::image('oeuvre', (string) $id, 'a185'));
    $ok($source->appels === $avant, 'affiche : récupérée une seule fois');
    $ok(!Affiches::convertir('pas une image', 185, $images . '/x.webp') && !is_file($images . '/x.webp'), 'affiche : contenu illisible refusé');
    $appeler(static fn () => O::image('oeuvre', (string) $id, 'a780'));
    $info = getimagesize(Affiches::fichier('oeuvre', $id, 'a780'));
    $ok($info !== false && $info[0] === 400 && end($source->tailles) === 'w780', 'affiche : grand format lu en w780 chez TMDB, jamais agrandi au-delà de la source (400 px)');
    $avant = $source->appels;
    touch(Affiches::fichier('oeuvre', $id, 'a780'), time() - 100 * 86400);
    $appeler(static fn () => O::image('oeuvre', (string) $id, 'a240'));
    $info = getimagesize(Affiches::fichier('oeuvre', $id, 'a240'));
    $ok($source->appels === $avant && $info !== false && $info[0] === 240 && filemtime(Affiches::fichier('oeuvre', $id, 'a240')) === filemtime(Affiches::fichier('oeuvre', $id, 'a780')),
        'affiche : taille intermédiaire tirée de la plus grande copie locale, sans appel à TMDB, même âge que sa source (purge à 180 jours)');
    $source->panne = true;
    [, $e] = $appeler(static fn () => O::image('oeuvre', (string) $id, 'f300'));
    $source->panne = false;
    $marque = $images . '/panne-tmdb';
    $attr = (string) Affiches::attributs('oeuvre', $id, ['a185', 'a342'], '/x.jpg', '8rem');
    $ok($e !== null && $e->status === 503 && is_file($marque) && Affiches::attributs('oeuvre', $id, Affiches::FOND, '/x.jpg', '100vw') === null
        && str_contains($attr, 'a185.webp') && str_contains($attr, 'a240.webp') && str_contains($attr, 'a342.webp'),
        'image : TMDB en panne, la page ne propose que les copies servies sans elle (aucune : pas de balise, le cadre seul)');
    unlink($marque);
    $ok(Affiches::attributs('oeuvre', $id, Affiches::FOND, '/x.jpg', '100vw') !== null, 'image : panne passée (fichier retiré ou de plus de 5 minutes), toutes les tailles proposées');
    $source->tailles = [];
    $avant = $source->appels;
    Affiches::$apresEnvoi = true;
    $appeler(static fn () => O::image('oeuvre', (string) $id, 'f1920'));
    $servie = is_file(Affiches::fichier('oeuvre', $id, 'f1920')) && !is_file(Affiches::fichier('oeuvre', $id, 'f2560'));
    Affiches::finirDifferes();
    $ok($servie && $source->tailles === ['original'] && $source->appels === $avant + 1 && is_file(Affiches::fichier('oeuvre', $id, 'f2560')),
        'fond : 1920 servi d\'abord, 2560 tiré de la même lecture de l\'image d\'origine après l\'envoi (PHP-FPM)');
    @unlink(Affiches::fichier('oeuvre', $id, 'f1920'));
    @unlink(Affiches::fichier('oeuvre', $id, 'f1440'));
    @unlink(Affiches::fichier('oeuvre', $id, 'f2560'));
    Affiches::$apresEnvoi = false;
    $appeler(static fn () => O::image('oeuvre', (string) $id, 'f1920'));
    $ok(is_file(Affiches::fichier('oeuvre', $id, 'f1920')) && !is_file(Affiches::fichier('oeuvre', $id, 'f2560')),
        'fond : sans fin de réponse anticipée (serveur de développement), les autres formats attendent leur première demande');
    @unlink(Affiches::fichier('oeuvre', $id, 'f1920'));
    $source->tailles = [];
    $source->origineTropLourde = true;
    $appeler(static fn () => O::image('oeuvre', (string) $id, 'f1920'));
    $source->origineTropLourde = false;
    $ok($source->tailles === ['original', 'w1280'] && is_file(Affiches::fichier('oeuvre', $id, 'f1920')),
        'fond : image d\'origine trop lourde chez TMDB, repli sur w1280 au lieu d\'une erreur');
    $source->tailles = [];
    $appeler(static fn () => O::image('oeuvre', (string) $id, 'a1280'));
    $info = getimagesize(Affiches::fichier('oeuvre', $id, 'a1280'));
    $ok($source->tailles === ['original'] && $info !== false && $info[0] === 400, 'affiche plein écran : tirée de l\'image d\'origine, jamais agrandie (400 px)');
    @unlink(Affiches::fichier('oeuvre', $id, 'a1280'));
    $source->tailles = [];
    $source->origineTropLourde = true;
    $appeler(static fn () => O::image('oeuvre', (string) $id, 'a1280'));
    $source->origineTropLourde = false;
    $ok($source->tailles === ['original', 'w780'] && is_file(Affiches::fichier('oeuvre', $id, 'a1280')), 'affiche plein écran : origine trop lourde, repli sur w780 (plus grande affiche nommée de TMDB)');
    $ancien = $images . '/oeuvre/a185/' . $id . '.webp';
    $autreVersion = $images . '/v1/oeuvre/a185/' . $id . '.webp';
    foreach ([$ancien, $autreVersion] as $f) {
        mkdir(dirname($f), 0775, true);
        file_put_contents($f, 'ancienne copie');
    }
    Affiches::purger(180);
    $ok(!is_file($ancien) && !is_file($autreVersion) && is_file($fichier), 'affiche : copies des anciens formats purgées, copie à jour gardée');
    touch($fichier, time() - 181 * 86400);
    Affiches::purger(180);
    $ok(!is_file($fichier), 'affiche : supprimée après 180 jours');
    // Miniature d'un épisode : fabriquée à la demande (w300 chez TMDB), purgée à 180 jours comme les autres copies.
    Catalogue::saison(Catalogue::serie(95396), 1);
    $ep = (int) Db::run("SELECT e.id FROM episodes e JOIN saisons s ON s.id = e.saison_id WHERE s.numero = 1 AND e.numero = 1")->fetchColumn();
    $source->tailles = [];
    [$sortie] = $appeler(static fn () => O::image('episode', (string) $ep, 'e300'));
    $mini = Affiches::fichier('episode', $ep, 'e300');
    $info = is_file($mini) ? getimagesize($mini) : false;
    $ok($ep > 0 && $source->tailles === ['w300'] && $info !== false && $info[2] === IMAGETYPE_WEBP && $info[0] === 300 && $sortie === file_get_contents($mini), 'miniature d\'épisode : lue en w300 chez TMDB, convertie en WebP, servie');
    $avant = $source->appels;
    $appeler(static fn () => O::image('episode', (string) $ep, 'e185'));
    $ok($source->appels === $avant && is_file(Affiches::fichier('episode', $ep, 'e185')), 'miniature d\'épisode : petite taille tirée de la copie locale, sans appel à TMDB');
    $source->tailles = [];
    $source->origineTropLourde = true;
    $appeler(static fn () => O::image('episode', (string) $ep, 'e600'));
    $source->origineTropLourde = false;
    $ok($source->tailles === ['original', 'w300'] && is_file(Affiches::fichier('episode', $ep, 'e600')), 'miniature en grand (épisode suivant) : image d\'origine trop lourde, repli sur w300 (plus grande taille de TMDB pour un épisode)');
    touch($mini, time() - 181 * 86400);
    Affiches::purger(180);
    $ok(!is_file($mini), 'miniature d\'épisode : supprimée après 180 jours');
    // Budget des grandes images : grain coûteux refait jusqu'à la qualité 65, image ordinaire gardée à 82.
    $webp = static function (\GdImage $im, int $q): string {
        ob_start();
        imagewebp($im, null, $q);
        return (string) ob_get_clean();
    };
    $png = static function (\GdImage $im): string {
        ob_start();
        imagepng($im);
        return (string) ob_get_clean();
    };
    mt_srand(7);
    $grain = imagecreatetruecolor(1280, 720);
    for ($x = 0; $x < 1280; $x++) {
        for ($y = 0; $y < 720; $y++) {
            imagesetpixel($grain, $x, $y, mt_rand(0, 0xFFFFFF));
        }
    }
    $uni = imagecreatetruecolor(1280, 720);
    imagefill($uni, 0, 0, imagecolorallocate($uni, 30, 60, 90));
    $ok(Affiches::convertir($png($grain), 1280, $images . '/grain.webp') && file_get_contents($images . '/grain.webp') === $webp($grain, 65)
        && Affiches::convertir($png($uni), 1280, $images . '/uni.webp') && file_get_contents($images . '/uni.webp') === $webp($uni, 82),
        'image : grande image au grain coûteux refaite à la qualité 65, image ordinaire gardée à 82');
    // Version précédente : copie dans le budget reprise telle quelle (sans TMDB), copie hors budget purgée puis refaite.
    $reprise = $images . '/v2/oeuvre/a500/' . $id . '.webp';
    $lourde = $images . '/v2/oeuvre/f1280/' . $id . '.webp';
    $parPurge = $images . '/v2/oeuvre/a342/' . $id . '.webp';
    foreach ([$reprise, $lourde, $parPurge] as $f) {
        if (!is_dir(dirname($f))) {
            mkdir(dirname($f), 0775, true);
        }
    }
    foreach (['a500', 'f1280', 'a342'] as $f) {
        @unlink(Affiches::fichier('oeuvre', $id, $f));
    }
    file_put_contents($reprise, $webp($img, 82));
    file_put_contents($parPurge, $webp($img, 82));
    file_put_contents($lourde, $webp($grain, 82));
    touch($reprise, time() - 10 * 86400);
    $avant = $source->appels;
    [$sortie] = $appeler(static fn () => O::image('oeuvre', (string) $id, 'a500'));
    $ok($source->appels === $avant && !is_file($reprise) && $sortie === $webp($img, 82) && abs(filemtime(Affiches::fichier('oeuvre', $id, 'a500')) - (time() - 10 * 86400)) <= 2,
        'image : copie de la version précédente dans le budget reprise telle quelle, même âge, sans appel à TMDB');
    Affiches::purger(180);
    $ok(!is_file($lourde) && !is_file(Affiches::fichier('oeuvre', $id, 'f1280')) && !is_file($parPurge) && is_file(Affiches::fichier('oeuvre', $id, 'a342')),
        'image : purge, copie précédente hors budget supprimée (refaite à la demande), copie dans le budget reprise');
} else {
    fwrite(STDOUT, 'passé  affiche : GD avec WebP absent, conversion non testée' . PHP_EOL);
}
$ok(Affiches::sizesGrille([[0, 1, 0]]) === '(min-width: 116.28rem) 100rem, (min-width: 69.77rem) 86vw, (min-width: 62rem) 60rem, calc(100vw - 2rem)'
    && str_contains(Affiches::sizesGrille([[0, 3, 0.75], [48, 3, 1.25], [64, 6, 1.25]]), '(min-width: 64rem) calc((60rem - 6.25rem) / 6), (min-width: 62rem) calc((60rem - 2.5rem) / 3)')
    && str_starts_with(Affiches::sizesRemplissage(9.5, 1), '(min-width: 116.28rem) calc((100rem - 8rem) / 9)'),
    'images : sizes recopiés des grilles CSS (conteneur, colonnes, écarts)');
$attributs = (string) Affiches::attributs('oeuvre', 7, ['a185', 'a342'], '/x.jpg', '8rem');
$ok(preg_match('#a185\.webp\?v=[0-9a-f]{8} 185w, [^,]+a240\.webp\?v=[0-9a-f]{8} 240w, [^,]+a342\.webp\?v=[0-9a-f]{8} 342w#', $attributs) === 1
    && !str_contains((string) Affiches::attributs('oeuvre', 7, ['f480', 'f780'], '/x.jpg', '8rem'), 'f300'),
    'images : srcset complété des tailles intermédiaires entre la plus petite et la plus grande demandées');
$ok(Affiches::cache(true) === 'public, max-age=2592000, immutable' && Affiches::cache(false) === 'public, max-age=86400',
    'images : adresse à jour (?v= juste) gardée 30 jours sans revalidation, autre adresse un jour');
$ok(Affiches::url('oeuvre', 7, 'e185', '/x.jpg') === null && Affiches::url('episode', 7, 'a185', '/x.jpg') === null && str_starts_with((string) Affiches::url('episode', 7, 'e300', '/x.jpg'), '/images/episode/7/e300.webp?v='),
    'images : formats des miniatures (e*) réservés aux épisodes, et seulement eux');
foreach ([['oeuvre', '..%2F..%2Fapp', 'a185'], ['oeuvre', '0', 'a185'], ['autre', '1', 'a185'], ['oeuvre', '1', 'original'], ['oeuvre', '999999', 'a185'], ['oeuvre', '1', 'e185'], ['episode', '1', 'a185'], ['episode', '999999', 'e185']] as [$g, $i, $fmt]) {
    [, $e] = $appeler(static fn () => O::image($g, $i, $fmt));
    $ok($e !== null && $e->status === 404, "image : $g/$i/$fmt refusée (404)");
}

// ---------------------------------------------------------------- pages : ouvertes au visiteur, sans donnée de membre
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI'] = '/film/438631/';
foreach (['recherche' => static fn () => O::recherche(), 'film' => static fn () => O::film('438631'), 'série' => static fn () => O::serie('95396'),
    'anime' => static fn () => O::anime('1429'), 'saison' => static fn () => O::saison('95396', '1')] as $nom => $action) {
    [$html, $e] = $appeler($action);
    $ok($e === null && str_contains((string) $html, 'name="robots" content="noindex"') && !str_contains((string) $html, 'name="_csrf"') && session_status() !== PHP_SESSION_ACTIVE,
        "visiteur : $nom lisible sans compte, en noindex, sans formulaire ni session");
}
[$html] = $appeler(static fn () => O::film('438631'));
$inscription = '/compte/inscription/?retour=' . rawurlencode('/film/438631/');
$ok(str_contains($html, 'href="' . e($inscription) . '"') && !str_contains($html, 'Ton suivi') && str_contains($html, 'Tu l&#039;as vu ?') && !str_contains($html, 'href="/liste/"'),
    'visiteur : « Vu », « Ajouter », « Noter » mènent à la création de compte avec retour sur la fiche ; invitation à la place de « Ton suivi »');

$mdp = 'quatre chats sur le toit';
Db::insert('INSERT INTO membres (email, pseudo, age_confirme_le, password_hash, confirme_le, cree_le) VALUES (?, ?, ?, ?, ?, ?)',
    ['alex@exemple.org', 'alex', now(), password_hash($mdp, PASSWORD_ARGON2ID), now(), now()]);
$ok(MembreAuth::connexion('alex@exemple.org', $mdp) === 'ok', 'compte d\'essai connecté');

foreach (['abc', '0', '-1', '1.5', '12345678901', '1%2F..'] as $mauvais) {
    [, $e] = $appeler(static fn () => O::film($mauvais));
    $ok($e !== null && $e->status === 404, "identifiant invalide refusé sans appel : $mauvais");
}
[, $e] = $appeler(static fn () => O::saison('95396', 'x'));
$ok($e !== null && $e->status === 404, 'numéro de saison invalide : 404');
[, $e] = $appeler(static fn () => O::film('12345'));
$ok($e !== null && $e->status === 404, 'film inconnu chez TMDB : 404 du site');

$_SERVER['REQUEST_URI'] = '/film/438631/';
[$html] = $appeler(static fn () => O::film('438631'));
$ok(str_contains($html, '<h1 id="t-oeuvre"><span aria-hidden="true"><span class="mot">Dune</span> <span class="mot">(nouveau</span> <span class="mot">titre)</span></span><span class="sr">Dune (nouveau titre)</span></h1>') && str_contains($html, 'name="robots" content="noindex"'), 'fiche film : rendue (titre lu en casse normale), noindex');
$ok(str_contains($html, 'fetchpriority="high"') && str_contains($html, '/images/oeuvre/'), 'fiche film : image principale servie par Kinzo, prioritaire');
$ok(str_contains($html, 'n\'est ni approuvé, ni certifié, ni autrement validé par TMDB'), 'fiche film : crédit TMDB au pied de page');
$ok(!str_contains($html, 'image.tmdb.org') && !str_contains($html, 'themoviedb.org/t/p'), 'fiche film : aucune image chargée depuis TMDB par le navigateur');

$_SERVER['REQUEST_URI'] = '/serie/95396/';
[$html] = $appeler(static fn () => O::serie('95396'));
$ok(!str_contains((string) strstr((string) strstr($html, '<ol class="episodes'), '</ol>', true), 'Titre caché') && str_contains($html, '<span class="sr">Épisode 2 : </span>&lt;script&gt;alert(1)&lt;/script&gt;</p>') && !str_contains($html, '<script>alert')
    && preg_match('#<div class="episode__media">\s*<div class="episode__vignette episode__vignette--image episode__vignette--cachee" aria-hidden="true">(?:(?!</div>).)*</div>\s*<details class="episode__cache"><summary><span class="episode__afficher"><svg[^>]*aria-hidden="true"[^>]*>.*?</svg><span class="episode__mot">Afficher</span><span class="sr"> l\'image et le résumé de l\'épisode 1</span></span><span class="episode__masquer"><svg[^>]*aria-hidden="true"[^>]*>.*?</svg><span class="sr">Masquer l\'image et le résumé de l\'épisode 1</span></span></summary></details>\s*</div>\s*<div class="episode__corps">\s*<p class="episode__ligne">(?:(?!</p>).)*</p>\s*<p class="episode__titre"><span class="sr">Épisode 1 : </span>Bonjour, Mme Cobel</p>\s*<p class="episode__resume-cache">Résumé caché</p>\s*<p class="episode__resume episode__resume--cache">Mark revient\.</p>#us', $html) === 1,
    'fiche série : titres visibles ; pastille « Afficher » sur la miniature (hors du décor caché aux lecteurs d\'écran), « Résumé caché » sous le titre, « Masquer l\'image et le résumé » une fois ouvert ; texte de TMDB échappé');
$ok(preg_match('#<li class="episode episode--suivant"[^>]*>(?:(?!</li>).)*?srcset="[^"]+e400\.webp[^"]+e600\.webp[^"]+" sizes="92px" data-sizes="\(min-width: 116\.28rem\) 30\.83rem, [^"]*\(min-width: 62rem\) 27\.75rem, [^"]*calc\(100vw - 3\.5rem\)"#s', $html) === 1,
    'fiche série : miniatures en grand (jusqu\'à 600 px, largeur des colonnes de la grille), celle de l\'épisode suivant sur toute la carte d\'un téléphone');
$ok(preg_match('#<div class="episode__vignette episode__vignette--image episode__vignette--cachee" aria-hidden="true"><img src="/images/episode/\d+/e185\.webp\?v=[0-9a-f]{8}" srcset="[^"]+e300\.webp[^"]+" sizes="92px" data-sizes="[^"]+" alt="" width="300" height="169" loading="lazy"#', $html) === 1
    && str_contains($html, '<div class="episode__vignette" aria-hidden="true"><span class="episode__num">EP.02</span></div>'),
    'fiche série : miniature d\'un épisode pas vu floutée (classe), chargée à l\'approche en 185 px (vraie taille dans data-sizes, posée à l\'ouverture), cadre réservé ; sans image, le numéro seul');
$ok(str_contains($html, '<p class="episode__ligne"><span class="episode__suivre">À suivre</span>'), 'fiche série : étiquettes, durée et date sur une ligne au-dessus du titre (aucune colonne fixe à côté)');
$_SERVER['REQUEST_URI'] = '/film/438631/';
$galerie = View::capture('oeuvres/morceaux/details', ['oeuvre' => Catalogue::film(438631), 'riche' => ['images' => [['id' => 5, 'fond' => '/autre.jpg', 'affiche' => null], ['id' => 6, 'fond' => null, 'affiche' => '/aff.jpg']]]]);
$ok(preg_match('#<ul class="rangee rangee--images" id="rangee-images" data-galerie="/assets/(min/)?js/galerie\.js\?v=\d+" data-galerie-style="/assets/(min/)?css/galerie\.css\?v=\d+">#', $galerie) === 1
    && str_contains($galerie, 'href="/images/image/5/f1920.webp?v=') && !str_contains($galerie, 'download') && !str_contains($galerie, 'galerie.js" defer'),
    'images d\'une fiche : liens vers l\'image seule (sans JavaScript), galerie demandée au clic, jamais avec la page, aucun téléchargement');
$_SERVER['REQUEST_URI'] = '/serie/95396/?saison=0';
$_GET = ['saison' => '0'];
[$html] = $appeler(static fn () => O::serie('95396'));
$ok(str_contains($html, 'data-fiche-saisons="Épisodes spéciaux, ') && preg_match('#href="/serie/95396/saison/0/" data-saison="0" data-sans-prechargement aria-current="true"#', $html) === 1
    && str_contains($html, 'href="/serie/95396/saison/1/" data-saison="1" data-sans-prechargement>'),
    'fiche série, ?saison=0 : saison choisie ouverte sur la fiche (zone des épisodes relue par saisons.js), pastilles toujours en liens vers la page de la saison, jamais préchargées');
$_GET = ['saison' => '9'];
[$html] = $appeler(static fn () => O::serie('95396'));
$ok(!str_contains($html, 'data-fiche-saisons="Épisodes spéciaux') && !str_contains($html, 'data-saison="9"') && str_contains($html, 'aria-current="true"'), 'fiche série, saison inconnue demandée : la saison ouverte d\'habitude');
$_GET = [];
$_SERVER['REQUEST_URI'] = '/serie/95396/';
[, $e] = $appeler(static fn () => O::anime('95396'));
$ok($e !== null && $e->status === 301 && $e->location === '/serie/95396/', 'série demandée en anime : redirection vers /serie/');
[, $e] = $appeler(static fn () => O::serie('1429'));
$ok($e !== null && $e->status === 301 && $e->location === '/anime/1429/', 'anime demandé en série : redirection vers /anime/');

$_SERVER['REQUEST_URI'] = '/serie/95396/saison/2/';
[$html] = $appeler(static fn () => O::saison('95396', '2'));
$ok(str_contains($html, '<h1 id="t-saison"><span aria-hidden="true">Saison 2</span><span class="sr">Saison 2</span></h1>') && str_contains($html, 'href="/serie/95396/saison/1/" rel="prev"') && str_contains($html, 'href="/serie/95396/saison/0/" rel="next"'), 'saison : page rendue, épisodes spéciaux après la dernière saison numérotée');
[, $e] = $appeler(static fn () => O::saison('95396', '9'));
$ok($e !== null && $e->status === 404, 'saison inexistante : 404');
// Saison longue (retour de l'humain du 2026-12-09 : 61 épisodes d'un coup) : pages de 24, vrais liens vers #episodes.
$idSaison2 = (int) Db::run('SELECT s.id FROM saisons s JOIN oeuvres o ON o.id = s.oeuvre_id WHERE o.tmdb_id = 95396 AND s.numero = 2')->fetchColumn();
foreach (range(3, 61) as $num) {
    Db::run('INSERT INTO episodes (saison_id, numero, titre, resume, duree, date_diffusion) VALUES (?, ?, ?, ?, 50, ?)', [$idSaison2, $num, 'Épisode long ' . $num, '', '2025-02-01']);
}
$saisonPage = static function (?string $page) use ($appeler): string {
    $_GET = $page !== null ? ['page' => $page] : [];
    $_SERVER['REQUEST_URI'] = '/serie/95396/saison/2/' . ($page !== null ? '?page=' . $page : '');
    return $appeler(static fn () => O::saison('95396', '2'))[0];
};
$p1 = $saisonPage(null);
$ok(substr_count($p1, 'data-episode="2:') === 24 && str_contains($p1, 'data-episode="2:24"') && !str_contains($p1, 'data-episode="2:25"')
    && str_contains($p1, '<p class="fiche-tete__compte">Épisodes 1 à 24 sur 61</p>') && str_contains($p1, 'data-page-saison="Saison 2, épisodes 1 à 24 sur 61"')
    && str_contains($p1, '<nav class="episodes-pages" aria-label="Pages d\'épisodes">') && !str_contains($p1, 'rel="prev" data-page')
    && str_contains($p1, 'href="/serie/95396/saison/2/#episodes" data-page="1" aria-current="page"') && str_contains($p1, 'href="/serie/95396/saison/2/?page=2#episodes" rel="next" data-page="2"')
    && str_contains($p1, 'href="/serie/95396/saison/2/?page=3#episodes" data-page="3">'),
    'saison de 61 épisodes : 24 par page, « Épisodes 1 à 24 sur 61 », pages 1 à 3 en vrais liens vers la liste, Suivante');
$p2 = $saisonPage('2');
$ok(str_contains($p2, 'data-episode="2:25"') && str_contains($p2, 'data-episode="2:48"') && !str_contains($p2, 'data-episode="2:24"') && !str_contains($p2, 'data-episode="2:49"')
    && str_contains($p2, 'rel="prev" data-page="1"') && str_contains($p2, 'rel="next" data-page="3"') && str_contains($p2, '<title>Severance, Saison 2, épisodes page 2 · Kinzo</title>')
    && str_contains($p2, 'name="retour" value="/serie/95396/saison/2/?page=2"'), 'saison, page 2 : épisodes 25 à 48, Précédente et Suivante, titre de l\'onglet, retour des coches sur la même page');
$p3 = $saisonPage('99');
$ok(substr_count($p3, 'data-episode="2:') === 13 && str_contains($p3, 'data-page="3" aria-current="page"') && !str_contains($p3, 'rel="next" data-page'), 'saison, page au-delà de la dernière : la dernière (13 épisodes), sans Suivante');
$ok(str_contains($saisonPage('0'), 'data-episode="2:1"') && str_contains($saisonPage('x'), 'data-episode="2:1"'), 'saison, page invalide : la première');
Db::run('DELETE FROM episodes WHERE saison_id = ? AND numero >= 3', [$idSaison2]);
$_GET = [];
$p1 = $saisonPage(null);
$ok(!str_contains($p1, 'episodes-pages') && !str_contains($p1, 'fiche-tete__compte'), 'saison courte : ni pages ni compte');

$_GET = ['q' => 'dune'];
[$html] = $appeler(static fn () => O::recherche());
$ok(str_contains($html, 'href="/film/438631/"') && str_contains($html, 'href="/anime/1429/"') && str_contains($html, 'loading="lazy"'), 'recherche : résultats en liens vers les fiches, affiches en chargement différé');
$_GET = ['q' => 'rien'];
[$html] = $appeler(static fn () => O::recherche());
$ok(str_contains($html, 'Rien trouvé.'), 'recherche : état sans résultat');
$_GET = [];
[$html] = $appeler(static fn () => O::recherche());
// Sans texte tapé : découverte par type et genre (proposition du 2026-12-05), filtres présents.
$ok(str_contains($html, 'name="q"') && str_contains($html, 'À découvrir') && str_contains($html, 'Type de titre') && str_contains($html, 'name="genre"'), 'recherche : sans texte, découverte et filtres');
$source->panne = true;
$_GET = ['q' => 'dune en panne'];
[$html] = $appeler(static fn () => O::recherche());
$ok(str_contains($html, 'ne répond pas pour le moment'), 'recherche : erreur de TMDB affichée dans la page');
Db::run('DELETE FROM oeuvres');
$_SERVER['REQUEST_URI'] = '/film/438631/';
[, $e] = $appeler(static fn () => O::film('438631'));
$ok($e !== null && $e->status === 503, 'fiche : TMDB en panne sans copie, 503 du site');
$source->panne = false;

// ---------------------------------------------------------------- tendances (accueil public)
$source->panne = false;
$avant = $source->appels;
$films = Catalogue::tendances('film');
$attendus = ['Dune', 'Fight Club', 'Film 1', 'Film 2', 'Film 3', 'Film 4', 'Film 5', 'Film 6'];
$ok(array_column($films, 'titre') === $attendus && $source->appels === $avant + 1, 'tendances : ordre de TMDB gardé, identifiants non entiers ou nuls écartés');
$fc = $films[1] ?? [];
$ok(array_key_exists('affiche', $fc) && $fc['affiche'] === null && ($fc['fond'] ?? null) === '/fc-fond.jpg' && ($films[0]['fond'] ?? null) === '/dune-fond.jpg', 'tendances : chemin d\'image piégé refusé, image de fond gardée');
Catalogue::tendances('film');
$ok($source->appels === $avant + 1, 'tendances : relues une fois par jour au plus (cache en base)');
$series = Catalogue::tendances('serie');
$ok(array_column($series, 'type', 'titre') === ['L\'Attaque des Titans' => 'anime', 'Severance' => 'serie'], 'tendances : séries et anime classés, personnes écartées');
$ok(Catalogue::tendances('anime') === [] && Catalogue::tendances('../film') === [], 'tendances : genre inconnu refusé sans appel');
$vieillir('tendances_lectures', 2, 'reussi_le');
$vieillir('tendances_lectures', 2, 'essaye_le');
$source->panne = true;
$avant = $source->appels;
$ok(array_column(Catalogue::tendances('film'), 'titre') === $attendus && $source->appels === $avant + 1, 'tendances : TMDB en panne, liste de moins de 7 jours servie');
Catalogue::tendances('film');
$ok($source->appels === $avant + 1, 'tendances : après un échec, pas de nouvel essai avant une heure');
$vieillir('tendances_lectures', 8, 'reussi_le');
$vieillir('tendances_lectures', 2, 'essaye_le');
$ok(Catalogue::tendances('film') === [], 'tendances : TMDB en panne et liste trop vieille, liste vide (section masquée)');
$source->panne = false;
Db::run('DELETE FROM tendances_lectures');
Catalogue::tendances('film');
Catalogue::tendances('serie');
$html = View::capture('pages/accueil-public', ['films' => Catalogue::tendances('film'), 'series' => Catalogue::tendances('serie'), 'une' => Catalogue::tendancesMelees()]);
$ok(str_contains($html, 'href="/film/438631/"') && str_contains($html, '>Film 5</span>') && !str_contains($html, '>Film 6</span>') && !str_contains($html, '>Fight Club</span>') && substr_count($html, 'fetchpriority="high"') === 1,
    'accueil public : affiches réelles en liens vers leurs fiches, une seule image prioritaire (celle du haut)');
$ok(str_contains($html, 'aria-roledescription="carrousel"') && str_contains($html, 'aria-label="1 sur 2 : Dune"') && substr_count($html, 'class="bouton"') === 1,
    'accueil public : carrousel des tendances qui ont une image de fond, un seul bouton principal');
$html = View::capture('pages/accueil-public', ['films' => [], 'series' => []]);
$ok(str_contains($html, 'Créer mon compte') && str_contains($html, 'class="couverture"') && str_contains($html, 'action="/recherche/"') && !str_contains($html, 'tendances__affiches') && !str_contains($html, '/images/'),
    'accueil public : sans tendances, couverture de la charte en haut, recherche gardée, affiches masquées');
$vieillir('oeuvres', 181);
Catalogue::purger();
$ok((int) Db::run('SELECT COUNT(*) FROM tendances')->fetchColumn() === 0, 'tendances : œuvres purgées à 6 mois, sorties de la liste');

// ---------------------------------------------------------------- image de fond la plus lisible (revue de la fiche film, P1)
if ($gd) {
    $jpeg = static function (int $gris): string {
        $img = imagecreatetruecolor(300, 169);
        imagefill($img, 0, 0, imagecolorallocate($img, $gris, $gris, $gris));
        ob_start();
        imagejpeg($img, null, 90);
        return (string) ob_get_clean();
    };
    $source->images = ['/dune-fond.jpg' => $jpeg(12), '/sombre.jpg' => $jpeg(40), '/clair.jpg' => $jpeg(120), '/blanc.jpg' => $jpeg(250)];
    $source->fondsDune = ['/sombre.jpg', '/clair.jpg', '/blanc.jpg', '/../../etc/passwd'];
    $ok(Affiches::luminance($jpeg(250)) > 0.9 && Affiches::luminance($jpeg(12)) < 0.1 && Affiches::luminance('pas une image') === null, 'fond : luminance mesurée avec GD (0 noir, 1 blanc), image illisible ignorée');
    Db::run('UPDATE oeuvres SET recupere_le = ? WHERE tmdb_id = 438631', [date('Y-m-d H:i:s', time() - 8 * 86400)]);
    $dune = Catalogue::film(438631);
    $ok($dune['fond'] === '/dune-fond.jpg' && json_decode((string) $dune['fonds'], true) === ['/dune-fond.jpg', '/sombre.jpg', '/clair.jpg', '/blanc.jpg'], 'fond : images sans texte proposées gardées en attente du choix, chemin piégé écarté');
    $id = (int) $dune['id'];
    $appeler(static fn () => O::image('oeuvre', (string) $id, 'f780'));
    $l = Db::run('SELECT fond, fonds FROM oeuvres WHERE id = ?', [$id])->fetch();
    $ok($l['fond'] === '/clair.jpg' && $l['fonds'] === '[]' && is_file(Affiches::fichier('oeuvre', $id, 'f780')), 'fond : la plus lisible retenue à la copie (ni la plus sombre, ni le blanc qui délave le dégradé)');
    $avant = $source->appels;
    $appeler(static fn () => O::image('oeuvre', (string) $id, 'f1280'));
    $ok($source->appels === $avant + 1, 'fond : choix fait une seule fois (la seconde taille ne remesure rien)');
    Db::run('UPDATE oeuvres SET recupere_le = ? WHERE id = ?', [date('Y-m-d H:i:s', time() - 8 * 86400), $id]);
    Catalogue::film(438631);
    $l = Db::run('SELECT fond, fonds FROM oeuvres WHERE id = ?', [$id])->fetch();
    $ok($l['fond'] === '/clair.jpg' && $l['fonds'] === '[]' && is_file(Affiches::fichier('oeuvre', $id, 'f780')), 'fond : fiche rafraîchie, le choix tient tant que TMDB propose encore cette image');
    $source->fondsDune = [];
    $source->images = [];
}

// ---------------------------------------------------------------- résumés en anglais faute de français (décision du 2026-12-09)
// Vrai client (Tmdb) et faux client HTTP : chaque appel noté avec sa langue. Série 4242 : saison 1 sans aucun résumé en
// français (anglais : épisode 1 seulement), saison 2 avec un résumé en français.
$appelsHttp = [];
$panneAnglais = false;
$saisonFaite = static function (int $serie, int $n, string $langue) use (&$panneAnglais): array {
    if ($langue === 'en-US' && $panneAnglais) {
        throw new SourceIndisponible('Panne simulée de la lecture en anglais.');
    }
    $resumes = match (true) {
        $n === 1 && $langue === 'en-US' => ['Mark returns.', ''],
        $n === 1 => ['', '   '],
        $langue === 'en-US' => ['In English.', 'In English too.'],
        default => ['Un résumé.', ''],
    };
    return ['name' => 'Saison ' . $n, 'episodes' => array_map(static fn (int $e): array => [
        'episode_number' => $e, 'name' => $langue === 'en-US' ? 'Episode title ' . $e : 'Épisode ' . $e, 'overview' => $resumes[$e - 1],
    ], [1, 2])];
};
$transportResumes = static function (array $adresses, array $entetes) use (&$appelsHttp, $saisonFaite): array {
    $sortie = [];
    foreach ($adresses as $cle => $url) {
        $chemin = (string) parse_url($url, PHP_URL_PATH);
        parse_str((string) parse_url($url, PHP_URL_QUERY), $q);
        $langue = (string) ($q['language'] ?? '');
        $appelsHttp[] = $chemin . ' ' . $langue;
        if (preg_match('#^/3/tv/(\d+)$#', $chemin, $m) === 1) {
            $corps = ['id' => (int) $m[1], 'name' => 'Série ' . $m[1], 'first_air_date' => '2019-01-01', 'original_language' => 'en',
                'seasons' => [['season_number' => 1, 'episode_count' => 2], ['season_number' => 2, 'episode_count' => 2]]];
            foreach (explode(',', (string) ($q['append_to_response'] ?? '')) as $a) {
                if (preg_match('#^season/(\d+)$#', $a, $s) === 1) {
                    $corps[$a] = $saisonFaite((int) $m[1], (int) $s[1], $langue);
                }
            }
        } elseif (preg_match('#^/3/tv/(\d+)/season/(\d+)$#', $chemin, $m) === 1) {
            $corps = $saisonFaite((int) $m[1], (int) $m[2], $langue);
        } else {
            $sortie[$cle] = [404, '{}'];
            continue;
        }
        $sortie[$cle] = [200, json_encode($corps, JSON_THROW_ON_ERROR)];
    }
    return $sortie;
};
$tmdbResumes = new Tmdb('jeton-de-test', '', 'https://api.exemple/3', 'https://img.exemple/t/p', 'fr-FR', 4.0, 3 * 1024 * 1024, $transportResumes);
Catalogue::$source = $tmdbResumes;
$ok(Catalogue::resumesLangue(), 'migration 550 appliquée : résumés de secours actifs');
$sr = Catalogue::serie(4242);
$appelsHttp = [];
$sa = Catalogue::saison((array) $sr, 1);
$ok($appelsHttp === ['/3/tv/4242/season/1 fr-FR', '/3/tv/4242/season/1 en-US'], 'saison sans aucun résumé en français : une seule seconde lecture, en anglais');
$ok($sa['episodes'][0]['resume'] === 'Mark returns.' && $sa['episodes'][0]['resume_langue'] === 'en', 'résumé anglais gardé avec sa langue');
$ok($sa['episodes'][0]['titre'] === 'Épisode 1', 'titre : celui du français, jamais remplacé par l\'anglais');
$ok($sa['episodes'][1]['resume'] === null && $sa['episodes'][1]['resume_langue'] === null, 'épisode sans résumé dans les deux langues : rien, sans langue');
$appelsHttp = [];
$sa2 = Catalogue::saison((array) $sr, 2);
$ok($appelsHttp === ['/3/tv/4242/season/2 fr-FR'], 'saison avec un résumé en français : aucun second appel');
$ok($sa2['episodes'][0]['resume'] === 'Un résumé.' && $sa2['episodes'][0]['resume_langue'] === null && $sa2['episodes'][1]['resume'] === null, 'saison en français : épisode sans résumé laissé vide, jamais complété en anglais');
// Saison jointe à la première lecture de la fiche : même règle.
$appelsHttp = [];
$sj = Catalogue::serie(4343, null, 1);
$sja = Catalogue::saison((array) $sj, 1);
$ok($appelsHttp === ['/3/tv/4343 fr-FR', '/3/tv/4343/season/1 en-US'] && $sja['episodes'][0]['resume_langue'] === 'en', 'saison jointe à la fiche sans résumé : complétée en anglais, un appel de plus');
// Anglais muet : la saison s'écrit en français, sans résumé, sans erreur.
$panneAnglais = true;
Db::run('UPDATE saisons SET episodes_le = ? WHERE oeuvre_id = ? AND numero = 1', [date('Y-m-d H:i:s', time() - 8 * 86400), $sr['id']]);
$sp = Catalogue::saison((array) $sr, 1);
$ok($sp['episodes'][0]['resume'] === null && $sp['episodes'][0]['resume_langue'] === null && $sp['episodes_le'] >= date('Y-m-d', time() - 86400), 'lecture en anglais en panne : saison écrite en français, sans résumé ni erreur');
$panneAnglais = false;
Db::run('UPDATE saisons SET episodes_le = ? WHERE oeuvre_id = ? AND numero = 1', [date('Y-m-d H:i:s', time() - 8 * 86400), $sr['id']]);
Catalogue::saison((array) $sr, 1);
// Affichage : lang="en" et « (en anglais) », caché tant que l'épisode n'est pas vu (F26).
MembreAuth::deconnexion();
$_SERVER['REQUEST_URI'] = '/serie/4242/saison/1/';
[$html, $e] = $appeler(static fn () => O::saison('4242', '1'));
$ok($e === null && str_contains($html, '<p class="episode__resume episode__resume--cache"><span lang="en">Mark returns.</span> (en anglais)</p>'), 'page : résumé anglais avec lang="en" et la mention « (en anglais) »');
$ok(preg_match('#<details class="episode__cache">(?:(?!</li>).)*<p class="episode__resume-cache">Résumé caché</p>\s*<p class="episode__resume episode__resume--cache"><span lang="en">Mark returns\.#us', $html) === 1, 'page : résumé anglais d\'un épisode non vu caché comme les autres');
Catalogue::$source = $source;

// ---------------------------------------------------------------- base sans la migration 545 (colonne episodes.image)
// Serveur pas encore migré : la fiche s'affiche sans miniatures, jamais d'erreur fatale.
$sans545 = sys_get_temp_dir() . '/oeuvres-migrations-' . bin2hex(random_bytes(4));
mkdir($sans545);
foreach (glob(ROOT . '/migrations/*.sql') ?: [] as $f) {
    if (basename($f) < '545') {
        copy($f, $sans545 . '/' . basename($f));
    }
}
(new ReflectionProperty(Db::class, 'pdo'))->setValue(null, null);
$_ENV['DB_DSN'] = 'sqlite:' . $base . '-sans545';
Migrator::run($sans545);
(new ReflectionProperty(Catalogue::class, 'imagesEpisodes'))->setValue(null, null);
(new ReflectionProperty(Catalogue::class, 'resumesLangue'))->setValue(null, null);
$colonnes = array_column(Db::run('PRAGMA table_info(episodes)')->fetchAll(), 'name');
$ok(!in_array('image', $colonnes, true) && !Catalogue::imagesEpisodes(), 'base sans la migration 545 : colonne image absente, détectée');
MembreAuth::deconnexion();
$_SERVER['REQUEST_URI'] = '/serie/95396/';
[$html, $e] = $appeler(static fn () => O::serie('95396'));
$ok($e === null && str_contains($html, 'Bonjour, Mme Cobel') && !str_contains($html, '/images/episode/'), 'sans la migration 545 : fiche série affichée avec ses épisodes, sans miniatures');
$s = Catalogue::serie(95396);
Db::run('UPDATE saisons SET episodes_le = ? WHERE oeuvre_id = ?', [date('Y-m-d H:i:s', time() - 8 * 86400), $s['id']]);
$sa = Catalogue::saison($s, (int) $s['saisons'][1]['numero']);
$ok($sa !== null && $sa['episodes'] !== [] && !array_key_exists('image', $sa['episodes'][0]), 'sans la migration 545 : saison relue et réécrite sans la colonne image');
[, $e] = $appeler(static fn () => Affiches::servir('episode', (string) $sa['episodes'][0]['id'], 'e185'));
$ok($e !== null && $e->status === 404, 'sans la migration 545 : miniature d\'épisode demandée, 404');
$ok(Catalogue::purger() >= 0, 'sans la migration 545 : purge sans erreur');
(new ReflectionProperty(Db::class, 'pdo'))->setValue(null, null);
array_map('unlink', glob($sans545 . '/*.sql') ?: []);
rmdir($sans545);

// ---------------------------------------------------------------- base sans la migration 550 (colonne episodes.resume_langue)
// Serveur pas encore migré : résumés en français seulement, aucun appel en anglais, jamais d'erreur fatale ; la migration
// passée ensuite date du 2026-12-01 les saisons sans aucun résumé, relues à la visite suivante.
$sans550 = sys_get_temp_dir() . '/oeuvres-migrations-' . bin2hex(random_bytes(4));
mkdir($sans550);
foreach (glob(ROOT . '/migrations/*.sql') ?: [] as $f) {
    if (basename($f) < '550') {
        copy($f, $sans550 . '/' . basename($f));
    }
}
$_ENV['DB_DSN'] = 'sqlite:' . $base . '-sans550';
Migrator::run($sans550);
(new ReflectionProperty(Catalogue::class, 'imagesEpisodes'))->setValue(null, null);
(new ReflectionProperty(Catalogue::class, 'resumesLangue'))->setValue(null, null);
$colonnes = array_column(Db::run('PRAGMA table_info(episodes)')->fetchAll(), 'name');
$ok(!in_array('resume_langue', $colonnes, true) && !Catalogue::resumesLangue() && Catalogue::imagesEpisodes(), 'base sans la migration 550 : colonne resume_langue absente, détectée');
Catalogue::$source = $tmdbResumes;
$sr = Catalogue::serie(4242);
$appelsHttp = [];
$sa = Catalogue::saison((array) $sr, 1);
$ok($appelsHttp === ['/3/tv/4242/season/1 fr-FR'] && $sa['episodes'][0]['resume'] === null && !array_key_exists('resume_langue', $sa['episodes'][0]), 'sans la migration 550 : saison sans résumé écrite en français, aucun appel en anglais');
$_SERVER['REQUEST_URI'] = '/serie/4242/saison/1/';
[$html, $e] = $appeler(static fn () => O::saison('4242', '1'));
$ok($e === null && !str_contains($html, '(en anglais)'), 'sans la migration 550 : page de la saison affichée sans erreur');
Catalogue::saison((array) $sr, 2);
Migrator::run();
(new ReflectionProperty(Catalogue::class, 'resumesLangue'))->setValue(null, null);
$dates = Db::run('SELECT numero, episodes_le FROM saisons WHERE oeuvre_id = ? ORDER BY numero', [$sr['id']])->fetchAll(PDO::FETCH_KEY_PAIR);
$ok($dates[1] === '2026-12-01 00:00:00' && $dates[2] > '2026-12-01 00:00:00', 'migration 550 : saison sans aucun résumé datée pour être relue, saison avec résumé inchangée');
$appelsHttp = [];
$sa = Catalogue::saison((array) $sr, 1);
$ok(count($appelsHttp) === 2 && $sa['episodes'][0]['resume_langue'] === 'en', 'après la migration 550 : saison relue à la visite suivante, complétée en anglais');
Catalogue::$source = $source;
(new ReflectionProperty(Db::class, 'pdo'))->setValue(null, null);
array_map('unlink', glob($sans550 . '/*.sql') ?: []);
rmdir($sans550);

// ---------------------------------------------------------------- nettoyage
// Base temporaire : sous Windows, encore ouverte par PDO jusqu'à la fin du processus ; son effacement y est seulement tenté.
set_error_handler(static fn (): bool => true);
foreach (glob($base . '*') ?: [] as $f) {
    unlink($f);
}
restore_error_handler();
$it = is_dir($images) ? new RecursiveIteratorIterator(new RecursiveDirectoryIterator($images, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) : [];
foreach ($it as $f) {
    $f->isDir() ? rmdir($f->getPathname()) : unlink($f->getPathname());
}
is_dir($images) && rmdir($images);

ob_end_flush();
fwrite(STDOUT, ($echecs === 0 ? 'Tous les cas passent.' : "$echecs cas en échec.") . PHP_EOL);
exit($echecs === 0 ? 0 : 1);
