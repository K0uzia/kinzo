<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

/**
 * Tests de la proposition du 2026-12-05 sur une base SQLite temporaire, avec une fausse source TMDB (aucun appel réseau).
 * php tests/PourToiTest.php (code de sortie 1 si un cas échoue).
 * Couvre : « Pour toi » (recommandations sans titre déjà en liste, raison écrite, bonus de genre, cache d'un jour,
 * plafond d'appels, repli sur les tendances, purge à 6 mois) ; moyenne des notes de Kinzo (aucune, sous le seuil, au
 * seuil, jamais qui a noté) et note de TMDB ; fiche lue par un visiteur sans aucune donnée de membre ; action d'un
 * visiteur renvoyée à la création de compte avec retour sur la fiche ; retour gardé par l'inscription.
 */

ob_start(); // session et en-têtes en ligne de commande
$base = sys_get_temp_dir() . '/pour-toi-test-' . bin2hex(random_bytes(4)) . '.sqlite';
$_ENV['APP_ENV'] = 'local';
$_ENV['APP_KEY'] = str_repeat('a1', 32); // clé de test, jamais une vraie clé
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
use App\Oeuvres\Catalogue;
use App\Oeuvres\OeuvresController as O;
use App\Oeuvres\Source;
use App\Suivi\Notes;
use App\Suivi\PourToi;
use App\Suivi\Suivi;

Migrator::run();

/** Fausse source : deux films vus ou en cours, leurs recommandations (avec et sans image de fond), des tendances. */
final class SourcePourToi implements Source
{
    public function collection(int $id): ?array
    {
        return null;
    }

    public function decouvrir(string $media, array $filtres): array
    {
        return ['page' => 1, 'total_pages' => 0, 'results' => []];
    }

    /** @var list<string> appels de recommandations, « media:id » */
    public array $appels = [];

    public function recherche(string $texte, string $type, int $page): array
    {
        return ['page' => 1, 'total_pages' => 0, 'results' => []];
    }

    public function tendances(string $media): array
    {
        return ['results' => $media === 'film'
            ? [['media_type' => 'movie', 'id' => 900, 'title' => 'Tendance film', 'backdrop_path' => '/t900.jpg', 'genre_ids' => [35]],
               ['media_type' => 'movie', 'id' => 10, 'title' => 'Déjà vu', 'backdrop_path' => '/t10.jpg']]
            : [['media_type' => 'tv', 'id' => 901, 'name' => 'Tendance série', 'backdrop_path' => '/t901.jpg', 'genre_ids' => [18], 'original_language' => 'en']]];
    }

    public function connus(string $media): array
    {
        return ['results' => []];
    }

    public function recommandations(string $media, int $id): array
    {
        $this->appels[] = $media . ':' . $id;
        $r = static fn (int $i, string $titre, array $genres, ?string $fond = '/f.jpg'): array
            => ['media_type' => 'movie', 'id' => $i, 'title' => $titre, 'genre_ids' => $genres, 'backdrop_path' => $fond, 'overview' => 'Une phrase. Une autre.', 'vote_average' => 7.25, 'vote_count' => 1200];
        return ['results' => match ($id) {
            10 => [$r(20, 'Déjà en liste', [18]), $r(30, 'Commun', [35]), $r(40, 'Drame recommandé', [18]), $r(50, 'Sans image', [18], null)],
            11 => [$r(30, 'Commun', [35]), $r(60, 'Autre', [35]), $r(11, 'Lui-même', [35])],
            default => [],
        }];
    }

    public function film(int $id): ?array
    {
        $titres = [10 => 'Le Premier', 11 => 'Le Second', 20 => 'Déjà en liste'];
        return isset($titres[$id]) ? ['id' => $id, 'title' => $titres[$id], 'release_date' => '2020-01-01', 'runtime' => 100,
            'backdrop_path' => '/p' . $id . '.jpg', 'genres' => [['id' => 18, 'name' => 'Drame']], 'original_language' => 'fr', 'vote_average' => 8.04, 'vote_count' => 24312] : null;
    }

    public function serie(int $id): ?array
    {
        return null;
    }

    public function saison(int $serie, int $numero): ?array
    {
        return null;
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
$source = new SourcePourToi();
Catalogue::$source = $source;
$_SERVER['HTTP_HOST'] = 'site.exemple';

foreach (['alex', 'lea', 'sam', 'nora'] as $pseudo) {
    Db::insert('INSERT INTO membres (email, pseudo, age_confirme_le, password_hash, confirme_le, cree_le) VALUES (?, ?, ?, ?, ?, ?)',
        [$pseudo . '@exemple.org', $pseudo, now(), password_hash('quatre chats sur le toit', PASSWORD_ARGON2ID), now(), now()]);
}
[$alex, $lea, $sam, $nora] = [1, 2, 3, 4];
$d = static fn (int $id): array => ['media' => 'film', 'tmdb' => $id, 'portee' => 'film', 'saison' => null, 'episode' => null, 'revu' => false, 'cle' => Suivi::cle()];
foreach ([10, 11, 20] as $id) {
    Catalogue::film($id);
}

// ---------------------------------------------------------------- Pour toi
Suivi::cocher($alex, $d(10));
Suivi::cocher($alex, $d(11));
Suivi::changerStatut($alex, 'film', 20, 'a_voir', Suivi::cle());
$titres = PourToi::titres($alex);
$noms = array_map(static fn (array $t): string => (string) $t['oeuvre']['titre'], $titres);
$ok(!in_array('Déjà en liste', $noms, true) && !in_array('Lui-même', $noms, true) && !in_array('Le Premier', $noms, true), 'pour toi : aucun titre déjà dans la liste (à voir, vu), ni la source elle-même');
$ok(!in_array('Sans image', $noms, true), 'pour toi : titre sans image de fond écarté (le haut de page est une image)');
$ok(($noms[0] ?? '') === 'Commun', 'pour toi : un titre recommandé par deux sources passe devant');
$ok(str_starts_with((string) ($titres[0]['raison'] ?? ''), 'Parce que tu as vu Le '), 'pour toi : chaque titre porte sa raison écrite');
$ok(($noms[1] ?? '') === 'Drame recommandé', 'pour toi : bonus pour un genre parmi les plus regardés (Drame)');
$ok(in_array('Tendance série', $noms, true) && in_array('Tendance film', $noms, true) && !in_array('Déjà vu', $noms, true) && count($titres) === 5,
    'pour toi : complété par les tendances de la semaine, sans titre déjà vu');
$appels = count($source->appels);
PourToi::titres($alex);
$ok(count($source->appels) === $appels, 'pour toi : recommandations gardées un jour en base, aucun nouvel appel à TMDB');
$ok($appels === 2, 'pour toi : deux appels à TMDB au plus par affichage (tmdb.recommandations_appels)');
$ok(array_column(PourToi::titres($lea), 'raison') === array_fill(0, 3, 'En tendance cette semaine'), 'pour toi : rien de regardé, repli sur les tendances');
Db::run("UPDATE recommandations_lectures SET essaye_le = '2000-01-01 00:00:00', reussi_le = '2000-01-01 00:00:00'");
Catalogue::purger();
$ok((int) Db::run('SELECT COUNT(*) FROM recommandations')->fetchColumn() === 0, 'pour toi : recommandations lues il y a plus de 6 mois purgées');

// ---------------------------------------------------------------- notes
$film = Catalogue::film(10);
$ok(Notes::kinzo('film', 10) === ['nombre' => 0, 'moyenne' => null], 'notes : aucune note, aucune moyenne');
$html = View::capture('partials/oeuvres/notes', ['oeuvre' => $film]);
$ok(str_contains($html, 'Pas encore de note sur Kinzo') && str_contains($html, '>8</strong> sur 10') && str_contains($html, "24\u{202F}312 votes"), 'notes : « Pas encore de note sur Kinzo », note de TMDB sur 10 avec ses votes');
Suivi::cocher($lea, $d(10));
Suivi::noter($alex, 'film', 10, 9);
$ok(Notes::kinzo('film', 10) === ['nombre' => 1, 'moyenne' => 4.5], 'notes : une seule note, sa moyenne affichée dès la première (décision du 2026-12-08)');
$html = View::capture('partials/oeuvres/notes', ['oeuvre' => $film]);
$ok(str_contains($html, '>4,5</strong> sur 5') && str_contains($html, '>(1 note)</span>') && !str_contains($html, 'assez de notes') && !str_contains($html, 'alex') && !str_contains($html, '/@'),
    'notes : une note, « 1 note » au singulier, jamais qui a noté (ni pseudo ni lien de profil)');
Suivi::noter($lea, 'film', 10, 8);
$ok(Notes::kinzo('film', 10) === ['nombre' => 2, 'moyenne' => 4.3], 'notes : deux notes (4,5 ; 4), moyenne 4,3');
Suivi::cocher($sam, $d(10));
Suivi::noter($sam, 'film', 10, 10);
$ok(Notes::kinzo('film', 10) === ['nombre' => 3, 'moyenne' => 4.5], 'notes : trois notes (4,5 ; 4 ; 5), moyenne 4,5 sur 5');
$html = View::capture('partials/oeuvres/notes', ['oeuvre' => $film]);
$ok(str_contains($html, '>4,5</strong> sur 5') && str_contains($html, '3 notes') && !str_contains($html, 'alex') && !str_contains($html, 'sam'), 'notes : moyenne et nombre affichés, jamais qui a noté');

// ---------------------------------------------------------------- fiche lue par un visiteur
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI'] = '/film/10/';
$_COOKIE = [];
[$html, $e] = $appeler(static fn () => O::film('10'));
$ok($e === null && str_contains($html, 'Le Premier') && !str_contains($html, 'Ton suivi') && !str_contains($html, 'Mes visionnages')
    && !str_contains($html, 'dernière fois') && !str_contains($html, 'alex') && !str_contains($html, 'name="note"'), 'visiteur : fiche lisible, sans aucune donnée de membre (suivi, visionnages, note)');
$inscription = '/compte/inscription/?retour=' . rawurlencode('/film/10/');
$principal = (string) strstr($html, '<main');
$ok(str_contains($principal, 'href="' . e($inscription . '&geste=vu') . '"') && str_contains($principal, 'href="' . e($inscription . '&geste=ajout') . '"') && str_contains($principal, 'href="' . e($inscription . '&geste=note') . '"') && !str_contains($html, 'action="/suivi/'),
    'visiteur : « Vu », « Ajouter », « Noter » mènent à la création de compte avec retour sur la fiche et le geste demandé');
$ok(str_contains((string) strstr($html, '<main', true), 'class="bouton-secondaire entete__inscription" href="' . e($inscription) . '">Créer un compte</a>'), 'visiteur : « Créer un compte » dans l\'en-tête, avec retour sur la page');
$ok(str_contains($html, '>4,5</strong> sur 5'), 'visiteur : moyenne de Kinzo visible sur la fiche');
$_SERVER['REQUEST_URI'] = '/film/10/?retour=//autre.exemple';
$ok(O::entrees('//autre.exemple')['inscription'] === '/compte/inscription/', 'visiteur : un retour qui sort du site est ignoré');
$html = View::capture('membre/inscription', ['ancien' => [], 'erreurs' => [], 'envoye' => false, 'flashes' => [], 'retour' => '/film/10/']);
$ok(str_contains($html, 'name="retour" value="/film/10/"') && str_contains($html, 'href="/compte/connexion/?retour=%2Ffilm%2F10%2F"'), 'inscription : la page de retour suit le formulaire et le lien « Se connecter »');

ob_end_flush();
fwrite(STDOUT, ($echecs === 0 ? 'Tous les cas passent.' : "$echecs cas en échec.") . PHP_EOL);
exit($echecs === 0 ? 0 : 1);
