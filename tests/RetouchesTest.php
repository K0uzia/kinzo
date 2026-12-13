<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

/**
 * Retouches du 2026-12-05 sur une base SQLite temporaire, fausse source TMDB (aucun appel réseau) :
 * carrousel sans JavaScript ; point JSON de la recherche (mêmes données, aucune donnée de membre pour un visiteur, limite
 * de débit par IP sur les appels à TMDB, réponses gardées) ; filtres de la recherche par l'adresse (type, genre, tri,
 * découverte sans texte) ; fenêtre de connexion (mêmes formulaires, origine vérifiée, retour validé) ; fiche riche
 * (distribution, équipe, saga, images, bande-annonce en lien, jamais de lecteur intégré).
 * php tests/RetouchesTest.php (code de sortie 1 si un cas échoue).
 */

ob_start();
$base = sys_get_temp_dir() . '/retouches-test-' . bin2hex(random_bytes(4)) . '.sqlite';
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
use App\Core\HttpException;
use App\Core\Migrator;
use App\Core\View;
use App\Membre\MembreAuth;
use App\Membre\MembreController;
use App\Oeuvres\Catalogue;
use App\Oeuvres\OeuvresController as O;
use App\Oeuvres\Source;

Migrator::run();
$_SERVER['REMOTE_ADDR'] = '203.0.113.7';
$_SERVER['HTTP_HOST'] = 'site.exemple';

final class SourceRetouches implements Source
{
    public int $appels = 0;
    /** @var list<array{0: string, 1: array<string, string|int>}> */
    public array $decouvertes = [];

    /** @var list<array{0: string, 1: string, 2: int}> recherches par titre demandées (texte, type, page) */
    public array $recherches = [];

    public function recherche(string $texte, string $type, int $page): array
    {
        $this->appels++;
        $this->recherches[] = [$texte, $type, $page];
        if ($texte === 'ghibli') {
            // Film et série d'animation japonaise, film d'animation américain, série japonaise en prises de vue réelles.
            return ['page' => $page, 'total_pages' => 500, 'total_results' => 10000, 'results' => [
                ['media_type' => 'movie', 'id' => 129, 'title' => 'Le Voyage de Chihiro', 'release_date' => '2001-07-20', 'genre_ids' => [16, 14], 'original_language' => 'ja', 'vote_count' => 900],
                ['media_type' => 'tv', 'id' => 1429, 'name' => 'L\'Attaque des Titans', 'first_air_date' => '2013-04-07', 'genre_ids' => [16, 10759], 'original_language' => 'ja', 'vote_count' => 900],
                ['media_type' => 'movie', 'id' => 862, 'title' => 'Toy Story', 'release_date' => '1995-11-22', 'genre_ids' => [16, 35], 'original_language' => 'en', 'vote_count' => 900],
                ['media_type' => 'tv', 'id' => 7000, 'name' => 'Drame de Tokyo', 'first_air_date' => '2020-01-01', 'genre_ids' => [18], 'original_language' => 'ja', 'vote_count' => 900],
                ['media_type' => 'person', 'id' => 608, 'name' => 'Hayao Miyazaki'],
            ]];
        }
        if ($texte === 'zzqx') {
            return ['page' => 1, 'total_pages' => 0, 'total_results' => 0, 'results' => []];
        }
        if ($texte === 'gift') {
            return ['page' => 1, 'total_pages' => 1, 'total_results' => 1, 'results' => [
                ['media_type' => 'tv', 'id' => 13, 'name' => '기프트', 'original_name' => '기프트', 'first_air_date' => '2025-01-01', 'genre_ids' => [18], 'original_language' => 'ko', 'vote_count' => 30],
                ['media_type' => 'movie', 'id' => 14, 'title' => 'Le Voyage', 'original_title' => 'Путешествие', 'release_date' => '2019-01-01', 'genre_ids' => [18], 'original_language' => 'ru', 'vote_count' => 30],
            ]];
        }
        return ['page' => 1, 'total_pages' => 1, 'total_results' => 3, 'results' => [
            ['media_type' => 'movie', 'id' => 10, 'title' => 'Comédie peu connue', 'release_date' => '2001-01-01', 'genre_ids' => [35], 'popularity' => 2.0, 'vote_average' => 6.0, 'vote_count' => 50, 'poster_path' => '/a.jpg'],
            ['media_type' => 'movie', 'id' => 11, 'title' => 'Drame très vu', 'release_date' => '2020-05-05', 'genre_ids' => [18], 'popularity' => 90.0, 'vote_average' => 8.0, 'vote_count' => 900, 'poster_path' => '/b.jpg'],
            ['media_type' => 'tv', 'id' => 12, 'name' => 'Comédie en série', 'first_air_date' => '2015-03-03', 'genre_ids' => [35], 'popularity' => 40.0, 'vote_average' => 7.0, 'vote_count' => 300, 'original_language' => 'en'],
        ]];
    }

    public function decouvrir(string $media, array $filtres): array
    {
        $this->appels++;
        $this->decouvertes[] = [$media, $filtres];
        if (($filtres['page'] ?? 1) >= 7) {
            // Pages 7 et suivantes (500 pages) : films populaires qui mêlent un film d'animation japonaise et un film d'animation américain.
            return ['page' => $filtres['page'], 'total_pages' => 500, 'total_results' => 10000, 'results' => $media === 'film' ? [
                ['id' => 129, 'title' => 'Le Voyage de Chihiro', 'release_date' => '2001-07-20', 'genre_ids' => [16, 14], 'original_language' => 'ja'],
                ['id' => 862, 'title' => 'Toy Story', 'release_date' => '1995-11-22', 'genre_ids' => [16, 35], 'original_language' => 'en'],
            ] : [
                ['id' => 1429, 'name' => 'L\'Attaque des Titans', 'first_air_date' => '2013-04-07', 'genre_ids' => [16, 10759], 'original_language' => 'ja'],
                ['id' => 7000, 'name' => 'Drame de Tokyo', 'first_air_date' => '2020-01-01', 'genre_ids' => [18], 'original_language' => 'ja'],
            ]];
        }
        return ['page' => 1, 'total_pages' => 3, 'total_results' => 60, 'results' => [
            $media === 'film'
                ? ['id' => 20, 'title' => 'Découverte film', 'release_date' => '2024-01-01', 'genre_ids' => [35]]
                : ['id' => 21, 'name' => 'Découverte série', 'first_air_date' => '2023-01-01', 'genre_ids' => [35], 'original_language' => 'fr'],
        ]];
    }

    public function tendances(string $media): array
    {
        $this->appels++;
        return ['results' => array_map(static fn (int $i): array => ['media_type' => 'movie', 'id' => 300 + $i, 'title' => 'Tendance ' . $i, 'backdrop_path' => '/f' . $i . '.jpg', 'poster_path' => '/p' . $i . '.jpg'], range(1, 5))];
    }

    public function connus(string $media): array
    {
        return ['results' => []];
    }

    public function recommandations(string $media, int $id): array
    {
        return ['results' => []];
    }

    public function film(int $id): ?array
    {
        $this->appels++;
        return $id !== 1 ? null : [
            'id' => 1, 'title' => 'Le Grand Film', 'original_title' => 'The Big Movie', 'release_date' => '2020-02-02', 'runtime' => 120,
            'overview' => 'Une histoire.', 'genres' => [['id' => 18, 'name' => 'Drame']], 'poster_path' => '/g.jpg', 'backdrop_path' => '/g-fond.jpg',
            'original_language' => 'en', 'production_countries' => [['iso_3166_1' => 'FR']], 'budget' => 165000000, 'revenue' => 411000000, 'status' => 'Released',
            'production_companies' => [['name' => 'Studio A']], 'belongs_to_collection' => ['id' => 77, 'name' => 'La Saga'],
            'credits' => [
                'cast' => [
                    ['id' => 501, 'name' => 'Actrice Une', 'character' => 'Héroïne', 'profile_path' => '/p501.jpg'],
                    ['id' => 502, 'name' => 'Acteur Deux', 'character' => 'Rival', 'profile_path' => '/../../etc/passwd'],
                    ['id' => 'x', 'name' => 'Piège'],
                ],
                'crew' => [['job' => 'Director', 'name' => 'Réa Lisa'], ['job' => 'Original Music Composer', 'name' => 'Musi Cien']],
            ],
            'videos' => ['results' => [
                ['site' => 'Vimeo', 'key' => 'abcdefghijk', 'type' => 'Trailer'],
                ['site' => 'YouTube', 'key' => 'bad key"><script>', 'type' => 'Trailer'],
                ['site' => 'YouTube', 'key' => 'Ab_cd-EF123', 'type' => 'Trailer', 'iso_639_1' => 'fr', 'name' => 'Bande-annonce VF', 'official' => true],
            ]],

            'release_dates' => ['results' => [['iso_3166_1' => 'FR', 'release_dates' => [['certification' => '12']]]]],
            'images' => ['backdrops' => [['file_path' => '/g-fond.jpg', 'iso_639_1' => null], ['file_path' => '/autre.jpg', 'iso_639_1' => null], ['file_path' => '/texte.jpg', 'iso_639_1' => 'en']], 'posters' => [['file_path' => '/aff2.jpg', 'iso_639_1' => 'fr']]],
            'recommendations' => ['results' => [['media_type' => 'movie', 'id' => 2, 'title' => 'Recommandé']]],
            'similar' => ['results' => [['id' => 3, 'title' => 'Semblable']]],
        ];
    }

    public function collection(int $id): ?array
    {
        $this->appels++;
        return $id !== 77 ? null : ['name' => 'La Saga', 'parts' => [['id' => 5, 'title' => 'Suite', 'release_date' => '2024-01-01'], ['id' => 1, 'title' => 'Le Grand Film', 'release_date' => '2020-02-02'], ['id' => 4, 'title' => 'Origine', 'release_date' => '2010-01-01']]];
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
$source = new SourceRetouches();
Catalogue::$source = $source;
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
$json = static function (array $get) use ($appeler): array {
    $_GET = $get;
    $_SERVER['REQUEST_URI'] = '/recherche/resultats.json?' . http_build_query($get);
    [$sortie] = $appeler(static fn () => O::rechercheJson());
    $d = json_decode($sortie, true);
    return is_array($d) ? $d : [];
};

// ---------------------------------------------------------------- carrousel sans JavaScript
$_GET = [];
$_SERVER['REQUEST_URI'] = '/';
[$html] = $appeler(static fn () => View::render('pages/accueil-public', [
    'title' => 'Kinzo', 'styles' => [], 'scripts' => ['/assets/js/carrousel.js'], 'heros' => true,
    'films' => [], 'series' => [], 'une' => Catalogue::tendancesMelees(),
], 'layout'));
$ok(str_contains($html, 'class="heros__commandes" hidden') && substr_count($html, 'class="heros__diapo"') === 5, 'carrousel : sans JavaScript, commandes cachées, 5 diapositives dans une bande au doigt');
$ok(preg_match_all('#<a class="lien-fleche" href="/film/30\d/">#', $html) === 5 && substr_count($html, '<noscript><picture') === 4, 'carrousel : chaque titre est un vrai lien, images suivantes en noscript');
$ok(str_contains($html, 'data-carrousel-annonce') && str_contains($html, 'aria-live="polite"') && str_contains($html, 'aria-label="1 sur 5 : '), 'carrousel : zone d\'annonce de la position, diapositives nommées « 1 sur 5 »');
$ok(str_contains($html, '<body class="avec-heros">') && str_contains($html, 'data-entete'), 'en-tête : page à haut plein cadre marquée, en-tête repérable par site.js');

// ---------------------------------------------------------------- point JSON de la recherche
$avant = $source->appels;
$d = $json(['q' => 'comedie']);
$ok(($d['resultats'][0]['lien'] ?? '') === '/film/10/' && count($d['resultats']) === 3 && $source->appels === $avant + 1, 'JSON : résultats de la recherche, liens vers les fiches');
$ok(!array_key_exists('etat', $d['resultats'][0]) && !array_key_exists('ajout', $d['resultats'][0]) && !array_key_exists('vu', $d['resultats'][0]), 'JSON : visiteur, aucune donnée de membre (ni état, ni actions)');
$ok(str_starts_with((string) ($d['resultats'][0]['affiche']['src'] ?? ''), '/images/oeuvre/'), 'JSON : affiche servie par Kinzo, jamais une adresse de TMDB');
$json(['q' => 'comedie']);
$ok($source->appels === $avant + 1, 'JSON : même demande servie depuis la base, aucun nouvel appel à TMDB');
$avant = $source->appels;
$d = $json(['q' => 'c']);
$ok($d['resultats'] === [] && $source->appels === $avant, 'JSON : une seule lettre, aucun appel');
Db::run('DELETE FROM rate_limits');
$limite = (int) config('tmdb.recherche_limite', 120);
for ($i = 0; $i < $limite; $i++) {
    $json(['q' => 'titre ' . $i]);
}
$d = $json(['q' => 'titre de trop']);
$ok(($d['erreur'] ?? '') === 'debit', 'JSON : limite de débit par adresse IP atteinte, demande refusée (429)');
$d = $json(['q' => 'comedie']);
$ok(count($d['resultats'] ?? []) === 3, 'JSON : une réponse gardée reste servie à la limite (aucun appel à TMDB)');
$_SERVER['REMOTE_ADDR'] = '203.0.113.8';
$d = $json(['q' => 'titre de trop']);
$ok(($d['erreur'] ?? '') === '' && count($d['resultats'] ?? []) === 3, 'JSON : limite comptée par adresse IP');
$_SERVER['HTTP_X_FORWARDED_FOR'] = '198.51.100.1';
$_SERVER['REMOTE_ADDR'] = '203.0.113.7';
$d = $json(['q' => 'titre falsifié']);
$ok(($d['erreur'] ?? '') === 'debit', 'JSON : X-Forwarded-For falsifié ne contourne pas la limite');
unset($_SERVER['HTTP_X_FORWARDED_FOR']);
Db::run('DELETE FROM rate_limits');

// Membre : état écrit (F34) et actions possibles.
$mdp = 'quatre chats sur le toit';
Db::insert('INSERT INTO membres (email, pseudo, age_confirme_le, password_hash, confirme_le, cree_le) VALUES (?, ?, ?, ?, ?, ?)',
    ['alex@exemple.org', 'alex', now(), password_hash($mdp, PASSWORD_ARGON2ID), now(), now()]);
MembreAuth::connexion('alex@exemple.org', $mdp);
$d = $json(['q' => 'comedie']);
$ok(array_key_exists('etat', $d['resultats'][0]) && $d['resultats'][0]['ajout'] === true && $d['resultats'][0]['vu'] === true && $d['resultats'][2]['vu'] === false, 'JSON : membre, état et actions de chaque titre');
$ok($d['resultats'][0]['toutVu'] === false && $d['resultats'][2]['toutVu'] === true && $d['resultats'][2]['statut'] === null, 'JSON : « Tout vu » proposé pour une série absente de la liste, jamais pour un film');
Db::run("INSERT INTO suivis (membre_id, media, tmdb_id, statut, passage, fois, maj_le, ajoute_le) VALUES ((SELECT id FROM membres WHERE pseudo = 'alex'), 'serie', ?, 'vu', 1, 1, ?, ?)", [$d['resultats'][2]['id'], now(), now()]);
$d = $json(['q' => 'comedie']);
$ok($d['resultats'][2]['toutVu'] === false && $d['resultats'][2]['statut'] === 'vu' && $d['resultats'][2]['ajout'] === false, 'JSON : série finie, ni « Tout vu » ni « Ajouter », « Dans Ma liste » vers l\'onglet Vu');
MembreAuth::deconnexion();

// ---------------------------------------------------------------- filtres par l'adresse
$d = $json(['q' => 'comedie', 'genre' => 'comedie']);
$ok(array_column($d['resultats'], 'id') === [10, 12] && $d['genre'] === 'comedie', 'filtres : genre Comédie, films et séries de ce genre seulement');
$d = $json(['q' => 'comedie', 'tri' => 'popularite']);
$ok(array_column($d['resultats'], 'id') === [11, 12, 10], 'filtres : tri par popularité');
$d = $json(['q' => 'comedie', 'tri' => 'annee']);
$ok(array_column($d['resultats'], 'id') === [11, 12, 10], 'filtres : tri par année, la plus récente d\'abord');
$d = $json(['q' => 'comedie', 'type' => 'serie', 'genre' => 'pas-un-genre', 'tri' => 'n\'importe']);
$ok(array_column($d['resultats'], 'id') === [12] && $d['genre'] === null && $d['tri'] === 'pertinence', 'filtres : type Séries ; genre et tri inconnus ignorés');
$source->decouvertes = [];
$d = $json(['type' => 'serie', 'genre' => 'comedie', 'tri' => 'note']);
[$media, $f] = $source->decouvertes[0] ?? ['', []];
$ok($media === 'serie' && ($f['with_genres'] ?? '') === '35' && ($f['sort_by'] ?? '') === 'vote_average.desc' && isset($f['vote_count.gte']) && array_column($d['resultats'], 'id') === [21], 'découverte : sans texte, /discover avec genre, tri et nombre de votes minimal');
$source->decouvertes = [];
$json(['type' => 'anime']);
$ok(($source->decouvertes[0][1]['with_original_language'] ?? '') === 'ja' && ($source->decouvertes[0][1]['with_genres'] ?? '') === '16', 'découverte : anime, animation japonaise');
$source->decouvertes = [];
$json(['genre' => 'horreur']);
$ok(count($source->decouvertes) === 1 && $source->decouvertes[0][0] === 'film', 'découverte : genre sans équivalent chez les séries, films seuls');
$_GET = ['q' => 'comedie', 'type' => 'film', 'genre' => 'comedie', 'tri' => 'note'];
$_SERVER['REQUEST_URI'] = '/recherche/?q=comedie&type=film&genre=comedie&tri=note';
[$html] = $appeler(static fn () => O::recherche());
$ok(str_contains($html, 'data-valeur="comedie" data-listes="genre anime" aria-current="page">Comédie</a>') && str_contains($html, 'data-valeur="note" aria-current="page">Note</a>') && str_contains($html, 'data-type="film" aria-current="page"')
    && str_contains($html, '<span class="sr">Genre : </span><span class="menu-deroulant-valeur" data-menu-valeur>Comédie</span>')
    && str_contains($html, 'name="genre" value="comedie" data-recherche-genre>') && str_contains($html, 'name="tri" value="note" data-recherche-tri>'), 'page : filtres de l\'adresse repris dans les menus (choix marqué, valeur dans le bouton) et dans les champs cachés du formulaire');
$ok(str_contains($html, 'href="/recherche/?q=comedie&amp;type=serie&amp;genre=comedie&amp;tri=note"') && str_contains($html, 'data-recherche-appliquer'), 'page : liens de type qui gardent les autres filtres, « Appliquer » sans JavaScript');
$ok(str_contains($html, 'href="/film/10/"') && !str_contains($html, 'href="/serie/12/"'), 'page : résultats filtrés comme le JSON');
$ok(!str_contains($html, '<select') && substr_count($html, '<details class="menu-deroulant') === 4 && count(Catalogue::genresFiltre()) > 7 && str_contains($html, 'name="de" type="number"') && str_contains($html, 'name="a" type="number"'),
    'page : genre, sortie, tri et initiale en menus déroulants de liens (plus de 7 choix ; un select natif s\'ouvrait vers le haut), années précises en deux champs');
$ok(str_contains($html, 'href="/recherche/?q=comedie&amp;type=film&amp;genre=horreur&amp;tri=note" data-valeur="horreur" data-listes="genre anime">') && str_contains($html, 'href="/recherche/?q=comedie&amp;type=film&amp;genre=comedie" data-valeur="pertinence">')
    && str_contains($html, 'href="/recherche/?q=comedie&amp;type=film&amp;genre=comedie&amp;tri=note&amp;lettre=b" data-valeur="b">') && str_contains($html, 'class="menu-deroulant menu-deroulant--grille" data-menu data-filtre="lettre"'),
    'menus : chaque choix est un lien qui garde les autres filtres ; Pertinence montrée avec un texte, tri par défaut omis ; initiales en grille');
// Safari donne le focus à main (tabindex -1), pas au lien cliqué, dès l'appui : fermer le menu à ce focusout perdait le clic
// (vu dans WebKit le 2026-12-13). Seule une sortie au clavier le ferme ; essai réel dans un navigateur au banc de recette.
$rechercheJs = (string) file_get_contents(ROOT . '/public/assets/js/recherche.js');
$ok(str_contains($rechercheJs, "document.addEventListener('pointerdown', (ev) => { appui = ev.target.closest ? ev.target.closest('details[data-filtre]') : null; }, true);")
    && str_contains($rechercheJs, "document.addEventListener('keydown', () => { appui = null; }, true);")
    && str_contains($rechercheJs, 'if (menu && menu !== appui && ev.relatedTarget && !menu.contains(ev.relatedTarget)) menu.open = false;'),
    'menus : un choix cliqué ferme le menu par le clic, jamais par la perte du focus à l\'appui (Safari)');
$_GET = ['type' => 'film', 'page' => '2'];
$_SERVER['REQUEST_URI'] = '/recherche/?type=film&page=2';
[$html] = $appeler(static fn () => O::recherche());
$ok(str_contains($html, 'href="/recherche/?type=film&amp;genre=horreur" data-valeur="horreur" data-listes="genre anime">') && str_contains($html, 'data-valeur="pertinence" hidden>Pertinence</a>')
    && str_contains($html, 'href="/recherche/?type=film&amp;de=1990&amp;a=1999" data-valeur="1990" data-de="1990" data-a="1999">') && str_contains($html, 'href="/recherche/?type=film&amp;sortie=precis" data-valeur="precis">')
    && str_contains($html, '<div class="recherche__choix">') && str_contains($html, 'name="sortie" value="precis" data-recherche-sortie disabled>'),
    'menus sans texte : page remise à 1 par un choix, Pertinence masquée, décennies en liens De et À, Période précise en sortie=precis');
$_GET = ['type' => 'film', 'sortie' => 'precis', 'page' => '2'];
$_SERVER['REQUEST_URI'] = '/recherche/?type=film&sortie=precis&page=2';
[$html] = $appeler(static fn () => O::recherche());
$ok(str_contains($html, '<div class="recherche__choix" data-precis>') && str_contains($html, 'data-valeur="precis" aria-current="page">Période précise</a>')
    && str_contains($html, 'name="sortie" value="precis" data-recherche-sortie>') && str_contains($html, 'href="/recherche/?type=serie&amp;sortie=precis" data-type="serie"'),
    'Période précise sans année : De et À montrés, choix marqué, gardée par le formulaire et par les autres liens');

// ---------------------------------------------------------------- filtres du 2026-12-08 : années, A à Z, initiale, pages, affichage
$d = $json(['q' => 'comedie', 'de' => '2010', 'a' => '2020']);
$ok(array_column($d['resultats'], 'id') === [11, 12] && str_contains((string) $d['statut'], 'sur cette page') && str_contains((string) $d['aide'], 'page affichée'), 'texte : années appliquées à la page reçue de TMDB, et la page le dit');
$d = $json(['q' => 'comedie', 'de' => '2020', 'a' => '2010']);
$e = $json(['q' => 'comedie', 'de' => '1200', 'a' => 'abcd']);
$ok($d['de'] === 2010 && $d['a'] === 2020 && $e['de'] === null && $e['a'] === null, 'années : inversées remises dans l\'ordre, hors bornes ignorées');
$d = $json(['q' => 'comedie', 'tri' => 'az']);
$e = $json(['q' => 'comedie', 'tri' => 'za']);
$ok(array_column($d['resultats'], 'id') === [12, 10, 11] && array_column($e['resultats'], 'id') === [11, 10, 12], 'texte : ordre alphabétique sur la page (titre affiché, sans accents)');
$d = $json(['q' => 'comedie', 'lettre' => 'd']);
$ok(array_column($d['resultats'], 'id') === [11] && $d['lettre'] === 'd', 'texte : initiale D sur la page reçue');
$ok(Catalogue::initiale('L\'Odyssée') === 'l' && Catalogue::initiale('« Élise »') === 'e' && Catalogue::initiale('2001') === 'autre' && Catalogue::initiale('東京') === 'autre'
    && strcmp(Catalogue::cleTitre('Star Wars : Andor'), Catalogue::cleTitre('Star Wars, épisode I')) < 0, 'initiale : signes et accents ignorés, chiffres et autres écritures à part ; titres rangés par leurs mots');
$source->decouvertes = [];
$d = $json(['type' => 'film', 'tri' => 'az', 'de' => '1990', 'a' => '1999']);
$f = $source->decouvertes[0][1] ?? [];
$ok(($f['sort_by'] ?? '') === 'title.asc' && isset($f['vote_count.gte']) && ($f['primary_release_date.gte'] ?? '') === '1990-01-01' && ($f['primary_release_date.lte'] ?? '') === '1999-12-31'
    && str_starts_with((string) $d['statut'], 'De A à Z, sortis de 1990 à 1999'), 'découverte : années et ordre alphabétique demandés à TMDB, titres assez votés');
$source->decouvertes = [];
$json(['type' => 'serie', 'tri' => 'za', 'de' => '2000']);
$f = $source->decouvertes[0][1] ?? [];
$ok(($f['sort_by'] ?? '') === 'name.desc' && ($f['first_air_date.gte'] ?? '') === '2000-01-01' && !isset($f['first_air_date.lte']), 'découverte : séries de Z à A depuis 2000');
$d = $json(['tri' => 'pertinence']);
$e = $json(['type' => 'film', 'lettre' => 'x']);
$ok($d['tri'] === 'popularite' && $e['resultats'] === [] && str_contains((string) $e['statut'], 'Aucun titre de cette page') && str_contains((string) $e['aide'], 'première lettre'), 'découverte : popularité par défaut, initiale sur la page reçue (TMDB ne cherche pas par lettre)');
$_GET = ['type' => 'film', 'page' => '3', 'vue' => 'affiches', 'par' => '4'];
$_SERVER['REQUEST_URI'] = '/recherche/?type=film&page=3&vue=affiches&par=4';
[$html] = $appeler(static fn () => O::recherche());
$ok(str_contains($html, 'data-page="1"') && str_contains($html, 'data-page="3" aria-current="page"') && !str_contains($html, 'data-page="4"')
    && str_contains($html, 'href="/recherche/?type=film&amp;page=2&amp;vue=affiches&amp;par=4" rel="prev"'), 'pages : numéros du bloc en vrais liens, page courante marquée, précédente qui garde filtres et affichage');
$ok(str_contains($html, 'resultats resultats--affiches resultats--par-4') && str_contains($html, 'data-vue="affiches" aria-current="true"') && str_contains($html, 'data-par="4" aria-current="true"'), 'affichage : vue et titres par ligne de l\'adresse, sans JavaScript');
$_GET = ['type' => 'film', 'vue' => 'nimporte', 'par' => '9'];
$_SERVER['REQUEST_URI'] = '/recherche/?type=film&vue=nimporte&par=9';
[$html] = $appeler(static fn () => O::recherche());
$ok(str_contains($html, 'resultats resultats--cartes resultats--par-2'), 'affichage : valeurs inconnues ignorées, cartes par défaut');

// ---------------------------------------------------------------- retours du 2026-12-08 : sortie, affiches, au-delà, panne
$d = $json(['q' => 'comedie', 'sortie' => '2010', 'de' => '1950', 'a' => '']);
$e = $json(['q' => 'comedie', 'sortie' => 'precis', 'de' => '1990', 'a' => '1995']);
$f = $json(['q' => 'comedie', 'sortie' => '', 'de' => '1990', 'a' => '1995']);
$g = $json(['q' => 'comedie', 'sortie' => 'pas-un-choix', 'de' => '1990']);
$ok($d['de'] === 2010 && $d['a'] === 2019 && $e['de'] === 1990 && $e['a'] === 1995 && $f['de'] === null && $f['a'] === null && $g['de'] === 1990 && $g['a'] === null,
    'sortie : décennie envoyée sans JavaScript l\'emporte sur De et À, « Période précise » les lit, « Toutes » les vide, choix inconnu ignoré');
$ok(O::sortie(2000, 2009) === '2000' && O::sortie(null, 1949) === 'avant-1950' && O::sortie(null, null) === '' && O::sortie(1990, 2003) === 'precis'
    && O::sortie((int) date('Y'), (int) date('Y')) === 'annee', 'sortie : choix retrouvé depuis les années de l\'adresse');
$_GET = ['de' => '1980', 'a' => '1989', 'vue' => 'affiches', 'par' => '2'];
$_SERVER['REQUEST_URI'] = '/recherche/?de=1980&a=1989&vue=affiches&par=2';
[$html] = $appeler(static fn () => O::recherche());
$ok(str_contains($html, 'data-valeur="1980" data-de="1980" data-a="1989" aria-current="page">Années 1980</a>') && str_contains($html, 'class="pastille resultat__badge" data-r="badge" aria-hidden="true">Film</span>')
    && str_contains($html, 'class="affiche__titre resultat__repli" data-r="titre" aria-hidden="true">Découverte film</span>'),
    'page : décennie choisie dans « Sortie », type posé sur l\'affiche et titre dans le cadre d\'un titre sans affiche (cachés des lecteurs d\'écran, déjà dans le lien)');
$_GET = ['q' => 'comedie', 'vue' => 'affiches', 'par' => '2'];
$_SERVER['REQUEST_URI'] = '/recherche/?q=comedie&vue=affiches&par=2';
[$html] = $appeler(static fn () => O::recherche());
$ok(str_contains($html, '&quot;affiches-2&quot;:&quot;(min-width: 116.28rem) 30rem, (min-width: 70.94rem) 30rem') && preg_match('/srcset="[^"]*a1140\.webp[^"]*" sizes="\(min-width: 116\.28rem\) 30rem/', $html) === 1,
    'affiches : taille affichée par titres par ligne (30 rem au plus) et formats jusqu\'à a1140 (densité 2 nette)');
$textes = new ReflectionMethod(O::class, 'textesRecherche');
$demande = ['texte' => '', 'type' => 'film', 'genre' => null, 'tri' => 'popularite', 'page' => 40, 'de' => null, 'a' => null, 'lettre' => null];
$t = $textes->invoke(null, $demande, 0, 11, false, false);
$u = $textes->invoke(null, ['texte' => 'star'] + $demande, 0, 0, true, false);
$ok($t['titre'] === 'Page 40 : au-delà des résultats' && $t['statut'] === 'Les résultats s\'arrêtent à la page 11.' && $u['titre'] === 'Recherche indisponible pour le moment',
    'textes : page au-delà de la dernière dite, titre de panne de TMDB (plus « Résultats pour »)');

// ---------------------------------------------------------------- finitions du 2026-12-05 : seuil de votes, lang, sans résultat
$trier = new ReflectionMethod(Catalogue::class, 'trier');
$tries = $trier->invoke(null, [
    ['media_type' => 'movie', 'id' => 1, 'title' => 'Film confidentiel', 'vote_average' => 9.5, 'vote_count' => Catalogue::votesMin('film') - 1],
    ['media_type' => 'movie', 'id' => 2, 'title' => 'Film très vu', 'vote_average' => 7.0, 'vote_count' => Catalogue::votesMin('film')],
    ['media_type' => 'tv', 'id' => 3, 'name' => 'Série assez vue', 'vote_average' => 8.0, 'vote_count' => Catalogue::votesMin('serie')],
], 'note');
$ok(array_column($tries, 'id') === [3, 2, 1] && Catalogue::votesMin('film') >= 200 && Catalogue::votesMin('serie') >= 200, 'tri « Note » : sous le seuil de votes (config tmdb.note_votes_min), le titre passe après les autres');
$source->decouvertes = [];
$json(['type' => 'tout', 'genre' => 'comedie', 'tri' => 'note', 'page' => '2']);
$seuils = array_column(array_map(static fn (array $d): array => [$d[0], $d[1]['vote_count.gte'] ?? null], $source->decouvertes), 1, 0);
$ok($seuils === ['film' => Catalogue::votesMin('film'), 'serie' => Catalogue::votesMin('serie')], 'découverte triée par note : seuil de votes de la config par média');
$ok(Catalogue::langueTitre('기프트', 'ko') === 'ko' && Catalogue::langueTitre('रामायणम्', 'sa') === 'sa' && Catalogue::langueTitre('ONE PIECE', 'ja') === null
    && Catalogue::langueTitre('Dune', 'en') === null && Catalogue::langueTitre('東京', 'xx') === null && Catalogue::langueTitre('東京', 'ja"x') === null
    && Catalogue::langueTitre('無間道', 'cn') === 'yue' && Catalogue::langueTitre(null, 'ko') === null, 'lang : écriture non latine seulement, code de langue vérifié');
$d = $json(['q' => 'gift']);
$ok(($d['resultats'][0]['langueTitre'] ?? '') === 'ko' && array_key_exists('original', $d['resultats'][0] ?? []) && $d['resultats'][0]['original'] === null && array_key_exists('langueTitre', $d['resultats'][1] ?? []) && $d['resultats'][1]['langueTitre'] === null && ($d['resultats'][1]['langueOriginal'] ?? '') === 'ru', 'JSON : langue du titre et du titre d\'origine en écriture non latine');
$_GET = ['q' => 'gift'];
$_SERVER['REQUEST_URI'] = '/recherche/?q=gift';
[$html] = $appeler(static fn () => O::recherche());
$ok(str_contains($html, 'data-r="titre" lang="ko">기프트</span>') && str_contains($html, 'data-r="original" lang="ru">Путешествие</span>') && str_contains($html, '<span lang="ko">기프트</span>') && str_contains($html, '>Le Voyage</span>'), 'page : lang sur les titres en écriture non latine (titre, titre d\'origine, textes masqués des boutons)');
$_GET = ['q' => 'zzqx', 'type' => 'film'];
$_SERVER['REQUEST_URI'] = '/recherche/?q=zzqx&type=film';
[$html] = $appeler(static fn () => O::recherche());
$ok(str_contains($html, 'Rien trouvé pour « zzqx »') && str_contains($html, 'Vérifie l&#039;orthographe') && str_contains($html, 'href="/recherche/?q=zzqx">Chercher dans tous les types et genres')
    && str_contains($html, 'href="/recherche/?type=film&amp;genre=drame" data-genre="drame"') && !preg_match('/data-r-genres hidden/', $html), 'sans résultat : titre qui le dit, pistes, lien sans filtre, genres vers la découverte');
$_GET = ['q' => 'comedie'];
$_SERVER['REQUEST_URI'] = '/recherche/?q=comedie';
[$html] = $appeler(static fn () => O::recherche());
$ok(str_contains($html, 'Résultats pour « comedie »') && str_contains($html, 'data-r-genres hidden') && str_contains($html, 'data-r-sans-filtre hidden'), 'avec résultats : pistes et genres cachés');
$_GET = [];

// ---------------------------------------------------------------- types, catégories d'anime et pages (2026-12-13)
$ids = static fn (array $d): array => array_column($d['resultats'] ?? [], 'id');
$source->recherches = [];
$d = $json(['q' => 'ghibli', 'type' => 'anime']);
$ok($ids($d) === [129, 1429] && ($source->recherches[0][1] ?? '') === 'tout', 'Anime avec un titre : films et séries d\'animation japonaise (recherche multiple), ni Toy Story ni série japonaise en prises de vue réelles');
$ok(($d['resultats'][0]['lien'] ?? '') === '/film/129/' && $d['resultats'][0]['filmAnime'] === true && ($d['resultats'][1]['lien'] ?? '') === '/anime/1429/' && $d['resultats'][1]['filmAnime'] === false,
    'Anime : le film garde sa fiche /film/:id/ (étiquettes Film et Anime), la série la sienne /anime/:id/');
$d = $json(['q' => 'ghibli', 'type' => 'film']);
$e = $json(['q' => 'ghibli', 'type' => 'serie']);
$f = $json(['q' => 'ghibli']);
$ok($ids($d) === [862] && $ids($e) === [7000] && $ids($f) === [129, 1429, 862, 7000], 'Films sans le film anime, Séries sans la série anime, Tout avec les quatre');
$source->decouvertes = [];
$d = $json(['type' => 'anime', 'page' => '7']);
$medias = array_column($source->decouvertes, 0);
$filtresAnime = array_column($source->decouvertes, 1);
$ok($medias === ['film', 'serie'] && array_unique(array_column($filtresAnime, 'with_original_language')) === ['ja'] && array_unique(array_column($filtresAnime, 'with_genres')) === ['16'] && $ids($d) === [129, 1429],
    'Anime sans titre : découverte des films et des séries d\'animation japonaise, en alternance, autres titres écartés');
$d = $json(['type' => 'film', 'page' => '7']);
$e = $json(['type' => 'serie', 'page' => '7']);
$ok($ids($d) === [862] && $ids($e) === [7000], 'découverte Films sans le film anime, Séries sans la série anime');
$_GET = ['type' => 'anime', 'page' => '7'];
$_SERVER['REQUEST_URI'] = '/recherche/?type=anime&page=7';
[$html] = $appeler(static fn () => O::recherche());
$ok(preg_match('#href="/film/129/".*?data-r="type">Film</span><span class="pastille pastille--anime" data-r="type-anime">Anime</span>#s', $html) === 1
    && preg_match('#href="/anime/1429/".*?data-r="type">Anime</span><span data-r="annee">#s', $html) === 1 && str_contains($html, 'data-r="badge-anime" aria-hidden="true">Anime</span>'),
    'page : étiquettes Film et Anime sur la carte et sur l\'affiche du film anime, une seule sur la série anime');

// Clé des réponses gardées : une réponse gardée avec l'ancienne définition d'Anime (séries seules) n'est jamais resservie.
$cle = new ReflectionMethod(Catalogue::class, 'cleRecherche');
$ancienne = hash('sha256', json_encode(['naruto', 'anime', null, 'pertinence', 1], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
Db::run('INSERT INTO recherches (cle, reponse, cree_le) VALUES (?, ?, ?)', [$ancienne, json_encode(['ids' => [], 'page' => 1, 'pages' => 1, 'total' => 0]), now()]);
$ok($cle->invoke(null, 'naruto', 'anime', null, 'pertinence', 1, null, null, null) !== $ancienne && !Catalogue::rechercheEnCache('naruto', 'anime', null, 'pertinence', 1),
    'clé : versionnée, une réponse gardée sous l\'ancienne définition n\'est plus servie');
$avant = $source->appels;
$json(['q' => 'ghibli', 'type' => 'anime']);
$ok($source->appels === $avant, 'clé : la réponse gardée sous la nouvelle définition est resservie sans appel');

// Pages : jusqu'à 500 (limite de TMDB), blocs de 5, accès direct à une page lointaine.
$source->decouvertes = [];
$_GET = ['type' => 'anime', 'page' => '487'];
$_SERVER['REQUEST_URI'] = '/recherche/?type=anime&page=487';
[$html] = $appeler(static fn () => O::recherche());
$ok(($source->decouvertes[0][1]['page'] ?? 0) === 487 && str_contains($html, 'data-page="486"') && str_contains($html, 'data-page="487" aria-current="page"') && str_contains($html, 'data-page="490"') && !str_contains($html, 'data-page="491"')
    && str_contains($html, 'href="/recherche/?type=anime&amp;page=488" rel="next"') && str_contains($html, 'page 487 sur 500'), 'pages : page 487 demandée à TMDB, bloc 486 à 490, suivante 488');
$d = $json(['type' => 'anime', 'page' => '500']);
$e = $json(['type' => 'anime', 'page' => '501']);
$f = $json(['type' => 'anime', 'page' => '9999']);
$ok($d['page'] === 500 && $d['pages'] === 500 && $e['page'] === 500 && $f['page'] === 1, 'pages : 500 au plus, au-delà ramené à 500, nombre trop long ignoré');
$_GET = ['type' => 'anime', 'page' => '500'];
$_SERVER['REQUEST_URI'] = '/recherche/?type=anime&page=500';
[$html] = $appeler(static fn () => O::recherche());
$ok(str_contains($html, 'data-page="496"') && str_contains($html, 'data-page="500" aria-current="page"') && preg_match('/data-r-suivante hidden/', $html) === 1, 'pages : dernière page 500, bloc 496 à 500, pas de suivante');
Db::run('DELETE FROM rate_limits');
for ($i = 0; $i < $limite; $i++) {
    $json(['type' => 'anime', 'page' => (string) (100 + $i)]);
}
$d = $json(['type' => 'anime', 'page' => '450']);
$ok(($d['erreur'] ?? '') === 'debit', 'pages : la limite de débit des appels à TMDB s\'applique aux pages lointaines');
Db::run('DELETE FROM rate_limits');

// Catégories d'anime : liste Catégorie, paramètres envoyés à TMDB, slug inconnu, catégorie ignorée avec un autre type.
$categories = Catalogue::categoriesAnime();
$ok(isset($categories['shonen'], $categories['isekai'], $categories['romance']) && !isset($categories['ecchi']) && !isset($categories['hentai']) && !isset($categories['documentaire'])
    && array_key_first($categories) === 'shonen' && $categories['shonen'] === 'Shōnen', 'catégories : publics et univers retenus, rien d\'adulte, genres sans sens pour un anime absents');
$source->decouvertes = [];
$d = $json(['type' => 'anime', 'genre' => 'shonen']);
$ok($d['genre'] === 'shonen' && count($source->decouvertes) === 2 && array_unique(array_column(array_column($source->decouvertes, 1), 'with_keywords')) === ['207826']
    && array_unique(array_column(array_column($source->decouvertes, 1), 'with_genres')) === ['16'], 'catégorie Shōnen : mot-clé 207826 demandé à TMDB pour les films et les séries, animation japonaise gardée');
$source->decouvertes = [];
$json(['type' => 'anime', 'genre' => 'romance']);
$parMedia = array_column($source->decouvertes, 1, 0);
$ok(($parMedia['film']['with_genres'] ?? '') === '16,10749' && !isset($parMedia['film']['with_keywords']) && ($parMedia['serie']['with_genres'] ?? '') === '16' && ($parMedia['serie']['with_keywords'] ?? '') === '9840',
    'catégorie Romance : genre Romance chez les films, mot-clé chez les séries (TMDB n\'a pas ce genre pour les séries)');
$source->decouvertes = [];
$json(['type' => 'anime', 'genre' => 'action']);
$parMedia = array_column($source->decouvertes, 1, 0);
$ok(($parMedia['film']['with_genres'] ?? '') === '16,28' && ($parMedia['serie']['with_genres'] ?? '') === '16,10759' && !isset($parMedia['film']['with_keywords']), 'catégorie Action : genres TMDB des films et des séries');
$d = $json(['type' => 'anime', 'genre' => 'pas-une-categorie']);
$e = $json(['type' => 'film', 'genre' => 'shonen']);
$f = $json(['type' => 'anime', 'genre' => 'thriller']);
$ok($d['genre'] === null && $e['genre'] === null && $f['genre'] === null, 'catégorie inconnue, catégorie d\'anime avec Films, genre sans catégorie d\'anime : ignorés');
$source->recherches = [];
$d = $json(['q' => 'ghibli', 'type' => 'anime', 'genre' => 'shonen']);
$ok($ids($d) === [129, 1429] && $d['genre'] === 'shonen' && str_contains((string) $d['aide'], 'catégorie Shōnen ne s\'applique pas'), 'catégorie à mots-clés avec un titre : pas appliquée, la page le dit');
$d = $json(['q' => 'ghibli', 'type' => 'anime', 'genre' => 'fantastique']);
$ok($ids($d) === [129] && !str_contains((string) $d['aide'], 'ne s\'applique pas'), 'catégorie par genres avec un titre : appliquée à la page reçue');
$_GET = ['type' => 'anime', 'genre' => 'isekai'];
$_SERVER['REQUEST_URI'] = '/recherche/?type=anime&genre=isekai';
[$html] = $appeler(static fn () => O::recherche());
$ok(str_contains($html, 'aria-hidden="true">Catégorie</span>') && str_contains($html, '<span class="sr">Catégorie : </span><span class="menu-deroulant-valeur" data-menu-valeur>Isekai</span>')
    && str_contains($html, 'aria-label="Catégories"') && str_contains($html, 'data-valeur="isekai" data-listes="anime" aria-current="page">Isekai</a>')
    && str_contains($html, 'data-valeur="thriller" data-listes="genre" hidden>Thriller</a>') && str_contains($html, 'data-valeur="action" data-listes="genre anime">Action</a>'),
    'page Anime : liste Catégorie, choix des genres seuls masqués, choix communs gardés');
$ok(str_contains($html, 'href="/recherche/?type=film" data-type="film"') && str_contains($html, 'href="/recherche/?type=anime&amp;genre=isekai" data-type="anime"'), 'page : un type sans cette catégorie remet le genre à « Tous »');
$_GET = ['type' => 'film', 'genre' => 'action'];
$_SERVER['REQUEST_URI'] = '/recherche/?type=film&genre=action';
[$html] = $appeler(static fn () => O::recherche());
$ok(str_contains($html, 'aria-hidden="true">Genre</span>') && str_contains($html, 'data-valeur="shonen" data-listes="anime" hidden>Shōnen</a>') && str_contains($html, 'href="/recherche/?type=anime&amp;genre=action" data-type="anime"'),
    'page Films : liste Genre, catégories d\'anime masquées, genre commun gardé en passant à Anime');
$_GET = [];

// ---------------------------------------------------------------- fenêtre de connexion
$_GET = [];
$_SERVER['REQUEST_URI'] = '/film/1/';
[$html] = $appeler(static fn () => O::film('1'));
$ok(str_contains($html, 'id="fenetre-compte"') && str_contains($html, 'action="/compte/connexion/"') && str_contains($html, 'action="/compte/inscription/"') && str_contains($html, 'action="/compte/mot-de-passe-oublie/"'), 'fenêtre du compte : connexion, création et mot de passe oublié, mêmes adresses que les pages');
$ok(substr_count($html, 'name="retour" value="/film/1/"') >= 2 && str_contains($html, 'id="fi-age" name="age" value="1" required') && substr_count($html, 'name="_form"') + substr_count($html, 'site_web-membre') >= 3, 'fenêtre du compte : retour sur la fiche, case 15 ans, pot de miel et délai de chaque formulaire');
$ok(str_contains($html, 'class="lien-connexion" href="/compte/connexion/?retour=%2Ffilm%2F1%2F"'), 'sans JavaScript : « Se connecter » mène à la page, avec retour');
$_SERVER['REQUEST_URI'] = '//autre.exemple/piege';
[$html] = $appeler(static fn () => O::film('1'));
$ok(!str_contains($html, 'autre.exemple'), 'fenêtre du compte : adresse de retour hostile jamais reprise');
$ok(MembreController::retour('//autre.exemple') === null && MembreController::retour('/\\autre.exemple') === null && MembreController::retour('/%09/autre') === null
    && MembreController::retour('https://autre.exemple/') === null && MembreController::retour('/film/1/') === '/film/1/', 'retour : chemin local seul (is_local_path)');
Csrf::$onReject = static function (int $statut): never { throw new HttpException($statut, 'refus'); };
$_SERVER['REQUEST_METHOD'] = 'POST';
$_SERVER['HTTP_ORIGIN'] = 'https://autre.exemple';
$_POST = ['email' => 'alex@exemple.org', 'password' => $mdp, 'retour' => '/film/1/'];
[, $e] = $appeler(static fn () => MembreController::seConnecter());
$ok($e !== null && $e->getCode() === 403 || ($e !== null && str_contains($e->getMessage(), 'refus')), 'connexion par la fenêtre : envoi d\'une autre origine refusé');
$ok(MembreAuth::current() === null, 'connexion par la fenêtre : aucune session ouverte après le refus');
unset($_SERVER['HTTP_ORIGIN']);
$_POST = [];
$_SERVER['REQUEST_METHOD'] = 'GET';

// ---------------------------------------------------------------- fiche riche
$_SERVER['REQUEST_URI'] = '/film/1/';
[$html] = $appeler(static fn () => O::film('1'));
$f = Catalogue::film(1);
$ok(array_column($f['details']['distribution'], 'nom') === ['Actrice Une', 'Acteur Deux'] && str_contains($html, '<span class="personne__nom">Actrice Une</span>') && str_contains($html, 'Héroïne'), 'fiche : distribution avec rôles, identifiant invalide écarté');
$ok(str_contains($html, '/images/personne/') && (int) Db::run('SELECT COUNT(*) FROM personnes WHERE affiche IS NULL')->fetchColumn() === 1, 'fiche : photos des personnes servies par Kinzo, chemin piégé refusé');
$ok(str_contains($html, 'Réa Lisa') && str_contains($html, 'Musi Cien') && str_contains($html, '165 millions de dollars') && str_contains($html, '411 millions de dollars') && str_contains($html, 'Déconseillé aux moins de 12 ans') && !str_contains($html, 'Mots-clés'), 'fiche : équipe, budget, recettes, classification, sans mots-clés (en anglais chez TMDB)');
$ok(str_contains($html, 'href="https://www.youtube.com/watch?v=Ab_cd-EF123" target="_blank" rel="noopener noreferrer"') && str_contains($html, 'Tu quittes Kinzo'), 'bande-annonce : lien YouTube en nouvel onglet, rel noopener noreferrer, on quitte Kinzo');
$ok(!str_contains($html, '<iframe') && !str_contains($html, 'youtube.com/embed') && !str_contains($html, 'ytimg') && !str_contains($html, 'bad key'), 'bande-annonce : aucun lecteur intégré, aucune image de YouTube, clé piégée écartée');
$ok(array_column(Catalogue::liees($f, 'saga'), 'tmdb_id') === [4, 5] && str_contains($html, 'href="/film/4/"') && str_contains($html, 'href="/film/2/"') && !str_contains($html, 'href="/film/3/"'), 'fiche : saga dans l\'ordre de sortie (sans le film lui-même), recommandés en liens, similar de TMDB plus montré');
$ok(count(Catalogue::images($f)) === 2 && str_contains($html, 'data-approche') && str_contains($html, '<noscript><img'), 'fiche : images supplémentaires (sans texte incrusté), posées à l\'approche, noscript sans JavaScript');

// ---------------------------------------------------------------- nettoyage
set_error_handler(static fn (): bool => true);
foreach (glob($base . '*') ?: [] as $fichier) {
    unlink($fichier);
}
restore_error_handler();
ob_end_flush();
fwrite(STDOUT, ($echecs === 0 ? 'Tous les cas passent.' : "$echecs cas en échec.") . PHP_EOL);
exit($echecs === 0 ? 0 : 1);
