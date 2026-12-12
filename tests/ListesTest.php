<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

/**
 * Tests des listes par genre (F14) sur une base SQLite temporaire, avec une fausse source TMDB : aucun appel réseau.
 * php tests/ListesTest.php (code de sortie 1 si un cas échoue).
 * Couvre : définitions de la configuration, constitution par la découverte de TMDB (filtres, ordre, doublons, taille,
 * type), cache et relecture, panne de TMDB, conservation de 6 mois et purge, progression (un titre compte une fois,
 * série en cours exclue), paliers, nombre de titres vus par membre et classement des amis (F15 : non-ami, profil
 * privé, blocage et demande en attente absents ; ex aequo), pages (accès, filtres, « Tout afficher »,
 * coche par le formulaire du suivi, échappement), et droits : visiteur renvoyé vers la connexion, un compte ne voit
 * jamais la progression d'un autre.
 */

ob_start(); // session et en-têtes en ligne de commande
$base = sys_get_temp_dir() . '/listes-test-' . bin2hex(random_bytes(4)) . '.sqlite';
$_ENV['APP_ENV'] = 'local';
$_ENV['APP_KEY'] = str_repeat('ef', 32); // clé de test, jamais une vraie clé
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
use App\Listes\Listes;
use App\Listes\ListesController as L;
use App\Membre\MembreAuth;
use App\Oeuvres\Catalogue;
use App\Oeuvres\Source;
use App\Oeuvres\SourceIndisponible;
use App\Suivi\Suivi;
use App\Suivi\SuiviController as S;

Migrator::run();

/**
 * Fausse découverte : films d'horreur 1001 à 1030 (deux pages, 1020 répété en tête de la page 2), anime 2001 à 2004
 * avec une série coréenne (2900) et un anime sans titre écartés. Compteur d'appels et panne à la demande.
 */
final class SourceListes implements Source
{
    /** @var list<array{media: string, filtres: array<string, string|int>}> */
    public array $appels = [];
    public bool $panne = false;

    public function decouvrir(string $media, array $filtres): array
    {
        if ($this->panne) {
            throw new SourceIndisponible('panne simulée');
        }
        $this->appels[] = ['media' => $media, 'filtres' => $filtres];
        $page = (int) ($filtres['page'] ?? 1);
        if ($media === 'film') {
            $ids = $page === 1 ? range(1001, 1020) : ($page === 2 ? [1020, ...range(1021, 1030)] : []);
            $res = array_map(static fn (int $id): array => ['id' => $id, 'title' => $id === 1003 ? '<script>alert(1)</script>' : 'Horreur ' . $id,
                'release_date' => '1980-01-01', 'genre_ids' => [27], 'original_language' => 'en', 'poster_path' => '/a' . $id . '.jpg', 'vote_average' => 8.1, 'vote_count' => 5000], $ids);
            return ['page' => $page, 'total_pages' => 2, 'results' => $res];
        }
        return ['page' => 1, 'total_pages' => 1, 'results' => [
            ['id' => 2001, 'name' => 'Anime Un', 'genre_ids' => [16], 'original_language' => 'ja', 'first_air_date' => '2010-01-01', 'poster_path' => '/b2001.jpg'],
            ['id' => 2900, 'name' => 'Série coréenne', 'genre_ids' => [16], 'original_language' => 'ko', 'first_air_date' => '2010-01-01'],
            ['id' => 2002, 'name' => 'Anime Deux', 'genre_ids' => [16, 10759], 'original_language' => 'ja', 'first_air_date' => '2012-01-01', 'poster_path' => '/b2002.jpg'],
            ['id' => 2003, 'genre_ids' => [16], 'original_language' => 'ja'],
            ['id' => 2004, 'name' => 'Anime Quatre', 'genre_ids' => [16], 'original_language' => 'ja', 'first_air_date' => '2015-01-01'],
        ]];
    }

    public function film(int $id): ?array
    {
        return $id >= 1001 && $id <= 1030 ? ['id' => $id, 'title' => 'Horreur ' . $id, 'release_date' => '1980-01-01', 'runtime' => 100,
            'genres' => [['id' => 27, 'name' => 'Horreur']], 'original_language' => 'en'] : null;
    }

    public function serie(int $id): ?array
    {
        return $id === 2001 ? ['id' => 2001, 'name' => 'Anime Un', 'first_air_date' => '2010-01-01', 'genres' => [['id' => 16, 'name' => 'Animation']],
            'original_language' => 'ja', 'episode_run_time' => [24], 'seasons' => [['season_number' => 1, 'episode_count' => 2]]] : null;
    }

    public function saison(int $serie, int $numero): ?array
    {
        return $serie === 2001 && $numero === 1 ? ['episodes' => [['episode_number' => 1, 'air_date' => '2010-01-01'], ['episode_number' => 2, 'air_date' => '2010-01-08']]] : null;
    }

    public function recherche(string $texte, string $type, int $page): array
    {
        return ['page' => 1, 'total_pages' => 0, 'results' => []];
    }

    public function tendances(string $media): array
    {
        return ['results' => []];
    }

    public function connus(string $media): array
    {
        return ['results' => []];
    }

    public function recommandations(string $media, int $id): array
    {
        return ['results' => []];
    }

    public function collection(int $id): ?array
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
$source = new SourceListes();
Catalogue::$source = $source;
Csrf::$onReject = static function (int $statut, string $message): void {
    throw new HttpException($statut, $message);
};
$_SERVER['HTTP_HOST'] = 'site.exemple';
$_SERVER['HTTP_ORIGIN'] = 'https://site.exemple';
$_SERVER['REQUEST_METHOD'] = 'GET';

$reglages = [
    'relire_jours' => 30, 'essai_minutes' => 60, 'relectures_par_vue' => 1, 'affiches' => 10,
    'listes' => [
        'horreur' => ['nom' => '22 classiques de l\'horreur', 'phrase' => 'Les mieux notés.', 'type' => 'film', 'genres' => [27], 'sans_genres' => [16, 99], 'taille' => 22, 'votes_min' => 2000],
        'anime' => ['nom' => 'Anime', 'phrase' => 'Les anime.', 'type' => 'anime', 'genres' => [16], 'taille' => 10, 'votes_min' => 300],
        'exclu-mal-forme' => ['nom' => 'Mal formée', 'phrase' => '', 'type' => 'film', 'genres' => [27], 'sans_genres' => ['16'], 'taille' => 10, 'votes_min' => 0],
        'exclu-contradictoire' => ['nom' => 'Contradictoire', 'phrase' => '', 'type' => 'film', 'genres' => [27], 'sans_genres' => [27], 'taille' => 10, 'votes_min' => 0],
        'livres' => ['nom' => 'Livres', 'phrase' => '', 'type' => 'livre', 'genres' => [1], 'taille' => 10, 'votes_min' => 0],
        '../piege' => ['nom' => 'Piège', 'phrase' => '', 'type' => 'film', 'genres' => [27], 'taille' => 10, 'votes_min' => 0],
    ],
];
Listes::poserReglages($reglages);

// ---------------------------------------------------------------- définitions
$defs = Listes::definitions();
$ok(array_keys($defs) === ['horreur', 'anime'], 'configuration : type inconnu, slug invalide, genres exclus mal formés ou contradictoires écartés, ordre gardé');
$ok($defs['horreur']['sans_genres'] === [16, 99] && $defs['anime']['sans_genres'] === [], 'configuration : genres exclus lus, aucun par défaut');
$ok($defs['anime']['langue'] === 'ja' && $defs['horreur']['langue'] === null, 'configuration : un anime est toujours cherché en japonais');
$ok(Listes::definition('../piege') === null && Listes::definition('inconnue') === null, 'configuration : slug inconnu ou piégé, aucune liste');

// ---------------------------------------------------------------- constitution par la découverte de TMDB
$titres = Listes::titres('horreur');
$f = $source->appels[0]['filtres'] ?? [];
$ok($source->appels[0]['media'] === 'film' && $f['sort_by'] === 'vote_average.desc' && $f['vote_count.gte'] === 2000 && $f['with_genres'] === '27' && $f['page'] === 1 && !isset($f['with_original_language']) && $f['without_genres'] === '16|99'
    && $f['primary_release_date.lte'] === date('Y-m-d', (int) strtotime('-2 years')),
    'découverte : films du genre, les mieux notés d\'abord, au moins 2 000 votes');
$ok(count($source->appels) === 2 && count($titres) === 22, 'découverte : deux pages lues, liste coupée à sa taille (22)');
$ok(array_column($titres, 'tmdb_id') === [...range(1001, 1020), 1021, 1022] && array_column($titres, 'rang') === range(1, 22), 'découverte : ordre de TMDB, titre répété d\'une page à l\'autre compté une fois, rangs 1 à 22');
$ok((int) Db::run('SELECT COUNT(*) FROM oeuvres WHERE media = ? AND tmdb_id BETWEEN 1001 AND 1030', ['film'])->fetchColumn() >= 22, 'découverte : titres gardés dans le cache des œuvres (affiches servies par Kinzo)');
Listes::titres('horreur');
$ok(count($source->appels) === 2, 'cache : liste relue depuis la base, aucun nouvel appel à TMDB');
$anime = Listes::titres('anime');
$fa = $source->appels[2]['filtres'] ?? [];
$ok($source->appels[2]['media'] === 'serie' && $fa['with_original_language'] === 'ja' && $fa['with_genres'] === '16' && $fa['vote_count.gte'] === 300 && isset($fa['first_air_date.lte']), 'découverte anime : séries d\'animation en japonais, sorties il y a plus de 2 ans');
$ok(array_column($anime, 'tmdb_id') === [2001, 2002, 2004] && array_unique(array_column($anime, 'type')) === ['anime'], 'découverte anime : série non japonaise et titre sans nom écartés');
$ok(!isset($fa['without_genres']), 'découverte anime : aucun genre exclu sans réglage');
// Séries animées (séries d'animation hors anime) : même découverte, les anime japonais écartés par leur type.
$animees = ['slug' => 'essai-animees', 'nom' => 'Séries animées', 'phrase' => '', 'type' => 'serie', 'genres' => [16], 'sans_genres' => [10762], 'langue' => null, 'taille' => 10, 'votes_min' => 500];
$appelsAvant = count($source->appels);
$ok(Listes::relire($animees) && Db::run('SELECT o.tmdb_id FROM listes_titres lt JOIN oeuvres o ON o.id = lt.oeuvre_id WHERE lt.liste = ? ORDER BY lt.rang', ['essai-animees'])->fetchAll(PDO::FETCH_COLUMN) === [2900]
    && !isset($source->appels[$appelsAvant]['filtres']['with_original_language']) && $source->appels[$appelsAvant]['filtres']['without_genres'] === '10762',
    'découverte séries animées : anime japonais écartés, série d\'animation coréenne gardée, jeunesse exclue chez TMDB');
Db::run('DELETE FROM listes_titres WHERE liste = ?', ['essai-animees']);
Db::run('DELETE FROM listes_lectures WHERE liste = ?', ['essai-animees']);

// ---------------------------------------------------------------- relecture, panne, conservation
$vieux = date('Y-m-d H:i:s', time() - 40 * 86400);
Db::run('UPDATE listes_lectures SET reussi_le = ?, essaye_le = ? WHERE liste = ?', [$vieux, $vieux, 'horreur']);
$ok(Listes::aRelire('horreur'), 'relecture : liste lue il y a 40 jours, à relire (relire_jours 30)');
$source->panne = true;
$ok(count(Listes::titres('horreur')) === 22, 'panne de TMDB : l\'ancienne copie reste montrée');
$ok(!Listes::aRelire('horreur') && (string) Db::run('SELECT reussi_le FROM listes_lectures WHERE liste = ?', ['horreur'])->fetchColumn() === $vieux, 'panne de TMDB : essai noté, pas de nouvel essai avant une heure, lecture réussie gardée');
$source->panne = false;
Db::run('UPDATE listes_lectures SET essaye_le = ? WHERE liste = ?', [$vieux, 'horreur']);
$avant = count($source->appels);
Listes::titres('horreur');
$ok(count($source->appels) === $avant + 2 && (string) Db::run('SELECT reussi_le FROM listes_lectures WHERE liste = ?', ['horreur'])->fetchColumn() > $vieux, 'relecture : TMDB revenu, liste relue et datée du jour');
Db::run('UPDATE listes_lectures SET reussi_le = ?, essaye_le = ? WHERE liste = ?', [date('Y-m-d H:i:s', time() - 200 * 86400), now(), 'anime']);
$ok(Listes::titres('anime', false) === [] && !isset(Listes::progressions(1)['anime']), 'conservation : lecture de plus de 6 mois, plus rien montré (TMDB API Terms §1.C)');
$ok(Listes::purger() === 3 && (int) Db::run('SELECT COUNT(*) FROM listes_titres WHERE liste = ?', ['anime'])->fetchColumn() === 0, 'purge : titres d\'une lecture de plus de 6 mois supprimés');
Db::run('INSERT INTO listes_lectures (liste, essaye_le, reussi_le) VALUES (?, ?, ?)', ['ancienne', now(), now()]);
Db::run('INSERT INTO listes_titres (liste, rang, oeuvre_id) SELECT ?, 1, id FROM oeuvres LIMIT 1', ['ancienne']);
$ok(Listes::purger() === 1 && Db::run('SELECT 1 FROM listes_lectures WHERE liste = ?', ['ancienne'])->fetchColumn() === false, 'purge : liste retirée de la configuration, titres et lecture supprimés');
Db::run('UPDATE listes_lectures SET essaye_le = ? WHERE liste = ?', [$vieux, 'anime']);
Listes::titres('anime');

// ---------------------------------------------------------------- progression
$mdp = 'quatre chats sur le toit';
foreach (['alex', 'lea'] as $pseudo) {
    Db::insert('INSERT INTO membres (email, pseudo, age_confirme_le, password_hash, confirme_le, cree_le) VALUES (?, ?, ?, ?, ?, ?)',
        [$pseudo . '@exemple.org', $pseudo, now(), password_hash($mdp, PASSWORD_ARGON2ID), now(), now()]);
}
$alex = 1;
$lea = 2;
$suivi = static function (int $m, string $media, int $tmdb, string $statut, int $fois): void {
    Db::run('INSERT INTO suivis (membre_id, media, tmdb_id, statut, passage, fois, maj_le, ajoute_le) VALUES (?, ?, ?, ?, 1, ?, ?, ?)', [$m, $media, $tmdb, $statut, $fois, now(), now()]);
};
$suivi($alex, 'film', 1001, 'vu', 1);
$suivi($alex, 'film', 1002, 'vu', 3);
$suivi($alex, 'film', 1004, 'a_voir', 0);
$suivi($alex, 'film', 1005, 'abandon', 0);
$suivi($alex, 'film', 1029, 'vu', 1); // hors de la liste (rang 29 > taille 22)
$suivi($alex, 'serie', 2001, 'en_cours', 0);
$suivi($alex, 'serie', 2002, 'en_cours', 1); // vue en entier une fois, revisionnage en cours
$p = Listes::progressions($alex);
$ok($p['horreur'] === ['vus' => 2, 'total' => 22], 'progression : 2 films vus sur 22, « Vu 3× » compte une fois, À voir et Abandonné ne comptent pas, titre hors liste ignoré');
$ok($p['anime'] === ['vus' => 1, 'total' => 3], 'progression : série en cours non comptée, série déjà vue en entier comptée');
$pLea = Listes::progressions($lea);
ksort($pLea);
$ok($pLea === ['anime' => ['vus' => 0, 'total' => 3], 'horreur' => ['vus' => 0, 'total' => 22]], 'progression : lea ne voit rien des coches d\'alex');
$ok(Listes::vusParMembres('horreur', [$alex, $lea, 0, $alex]) === [$alex => 2, $lea => 0] && Listes::vusParMembres('inconnue', [$alex]) === [], 'F15 : titres vus par membre, membre sans coche à 0, liste inconnue vide');
$ok(Listes::palier(0, 100) === ['part' => 0, 'atteint' => null, 'prochain' => 25, 'reste' => 25]
    && Listes::palier(34, 100) === ['part' => 34, 'atteint' => 25, 'prochain' => 50, 'reste' => 16]
    && Listes::palier(1, 3) === ['part' => 33, 'atteint' => 25, 'prochain' => 50, 'reste' => 1]
    && Listes::palier(99, 100) === ['part' => 99, 'atteint' => 50, 'prochain' => 100, 'reste' => 1]
    && Listes::palier(22, 22) === ['part' => 100, 'atteint' => 100, 'prochain' => null, 'reste' => 0]
    && Listes::palier(0, 0)['part'] === 0, 'paliers : 25, 50, 100 %, titres restants arrondis au-dessus, 100 % seulement quand tout est vu');
Db::run('DELETE FROM oeuvres WHERE media = ? AND tmdb_id = ?', ['film', 1022]);
$ok(count(Listes::titres('horreur', false)) === 21 && Listes::progressions($alex)['horreur']['total'] === 21, 'cascade : une fiche purgée sort de la liste');

// ---------------------------------------------------------------- pages : accès
foreach (['/incontournables/' => static fn () => L::index(), '/incontournables/horreur/' => static fn () => L::liste('horreur')] as $chemin => $page) {
    $_SERVER['REQUEST_URI'] = $chemin;
    [, $e] = $appeler($page);
    $ok($e !== null && $e->status === 303 && $e->location === '/compte/connexion/?retour=' . rawurlencode($chemin), 'accès : visiteur sur ' . $chemin . ' renvoyé vers la connexion, retour gardé');
}
$ok(MembreAuth::connexion('alex@exemple.org', $mdp) === 'ok', 'compte alex connecté');
foreach (['inconnue', '..', 'HORREUR'] as $slug) {
    $_SERVER['REQUEST_URI'] = '/incontournables/' . $slug . '/';
    [, $e] = $appeler(static fn () => L::liste($slug));
    $ok($e !== null && $e->status === 404, 'liste « ' . $slug . ' » : 404');
}

// ---------------------------------------------------------------- page /listes/
$_GET = [];
$_SERVER['REQUEST_URI'] = '/incontournables/';
[$html] = $appeler(static fn () => L::index());
$ok(str_contains($html, '<meta name="robots" content="noindex">') && str_contains($html, '<h1>Incontournables</h1>'), 'page Incontournables : noindex, un seul titre');
// Section « Mes listes commencées » : jusqu'à « Les autres listes », ou jusqu'à la fin du contenu quand toutes sont
// commencées (sans section suivante, la longueur négative coupait la page selon la taille du pied de page).
$debutCommencees = (int) strpos($html, 't-commencees');
$commencees = substr($html, $debutCommencees, (int) (strpos($html, 't-toutes') ?: strpos($html, '</main>')) - $debutCommencees);
$ok(strpos($commencees, '/incontournables/anime/') < strpos($commencees, '/incontournables/horreur/') && str_contains($commencees, '2</span> / 21 vus'), 'page Listes : listes commencées, la plus avancée d\'abord (1 sur 3 avant 2 sur 21)');
$ap = Listes::apercus();
$ok(count($ap['horreur']) === 4 && count($ap['anime']) === 2 && array_intersect(array_column($ap['horreur'], 'id'), array_column($ap['anime'], 'id')) === [], 'mosaïque : quatre affiches au plus par liste (titres sans affiche écartés), jamais reprises d\'une liste voisine');
$ok(str_contains($html, '<h3 id="t-vedette">Anime</h3>') && str_contains($html, 'href="/incontournables/anime/?filtre=pas-vus">Continuer') && substr_count($html, 'class="bouton"') === 1, 'page Listes : la liste la plus avancée en grand, un seul bouton « Continuer » vers ses titres pas vus');
$ok(substr_count($html, 'class="liste-carte"') === 0 && !str_contains($html, 't-toutes') && str_contains($html, '<template data-approche><img src="/images/oeuvre/'), 'page Listes : listes commencées avec leur mosaïque (posée à l\'approche), pas répétées dans la galerie ; galerie vide masquée');
$_GET = [];
[$html] = (static function () use ($appeler, $lea, $mdp): array {
    MembreAuth::connexion('lea@exemple.org', $mdp);
    return $appeler(static fn () => L::index());
})();
$ok(!str_contains($html, 't-commencees') && substr_count($html, 'class="liste-carte"') === 2 && str_contains($html, 'Toutes les listes') && str_contains($html, 'Films · 21 titres') && !str_contains($html, ' vus</span>'), 'page Listes (lea) : rien de commencé, section masquée, galerie de toutes les listes, aucune progression d\'alex');

// ---------------------------------------------------------------- page d'une liste
$_SERVER['REQUEST_URI'] = '/incontournables/horreur/';
[$html] = $appeler(static fn () => L::liste('horreur'));
$ok(substr_count($html, 'liste-titre--vu') === 0 && str_contains($html, 'data-listes-vus>0<'), 'page d\'une liste (lea) : aucune affiche cochée, 0 vu (les coches d\'alex restent à alex)');
MembreAuth::connexion('alex@exemple.org', $mdp);
[$html] = $appeler(static fn () => L::liste('horreur'));
$ok(str_contains($html, '<meta name="robots" content="noindex">') && str_contains($html, '<h1>22 classiques de l&#039;horreur</h1>') && str_contains($html, 'data-listes-vus>2<') && str_contains($html, '/ 21 vus') && str_contains($html, "Au moins 2\u{00A0}000 votes, sortis il y a plus de 2 ans."), 'page d\'une liste : noindex, nom, critères, « 2 / 21 vus »');
$ok(str_contains($html, 'Prochain palier : 25') && str_contains($html, 'encore 4 titres'), 'page d\'une liste : prochain palier et titres restants (25 % de 21 : 6, 2 vus)');
$ok(substr_count($html, '<li class="liste-titre') === 10 && str_contains($html, 'Tout afficher (21 titres)') && str_contains($html, 'href="/incontournables/horreur/?tout=1"'), 'page d\'une liste : 10 premières affiches, « Tout afficher (21 titres) »');
$ok(str_contains($html, 'value="1" data-listes-titre="film:1001"') && substr_count($html, 'liste-titre liste-titre--vu') === 2, 'page d\'une liste : rang dans l\'ordre (ol, value), deux affiches marquées Vu');
$ok(str_contains($html, 'action="/suivi/vu/" data-suivi>') && str_contains($html, 'name="portee" value="film"') && str_contains($html, 'name="_csrf"') && str_contains($html, 'name="retour" value="/incontournables/horreur/"'), 'page d\'une liste : chaque affiche est un vrai formulaire du suivi (CSRF, retour sur la liste)');
$ok(preg_match('/aria-label="Cocher Horreur 1004 \(film(, \d{4})?\) comme vu"/', $html) === 1 && preg_match('/aria-label="Horreur 1001 \(film(, \d{4})?\), vu\. Cocher un nouveau visionnage"/', $html) === 1, 'page d\'une liste : nom accessible de chaque affiche (type et année : deux titres homonymes restent distincts), état écrit');
$ok(str_contains($html, '&lt;script&gt;alert(1)&lt;/script&gt;') && !str_contains($html, '<script>alert(1)'), 'page d\'une liste : titre venu de TMDB échappé');
$ok(str_contains($html, 'href="/film/1001/"') && str_contains($html, 'href="/incontournables/horreur/?filtre=pas-vus"') && str_contains($html, 'aria-current="page">Tous'), 'page d\'une liste : nom vers la fiche, filtres en vrais liens');
$ok(!str_contains($html, 't-amis') && !str_contains($html, 'Entre amis'), 'page d\'une liste : classement des amis masqué sans donnée (F15 à venir)');
$_GET = ['filtre' => 'vus'];
$_SERVER['REQUEST_URI'] = '/incontournables/horreur/?filtre=vus';
[$html] = $appeler(static fn () => L::liste('horreur'));
$ok(substr_count($html, '<li class="liste-titre') === 2 && !str_contains($html, 'Tout afficher'), 'filtre Vus : les deux titres vus');
$_GET = ['filtre' => 'pas-vus', 'tout' => '1'];
[$html] = $appeler(static fn () => L::liste('horreur'));
$ok(substr_count($html, '<li class="liste-titre') === 19 && !str_contains($html, 'liste-titre--vu'), 'filtre Pas vus et « Tout afficher » : les 19 autres');
$_GET = ['filtre' => '<script>', 'tout' => 'oui'];
[$html] = $appeler(static fn () => L::liste('horreur'));
$ok(substr_count($html, '<li class="liste-titre') === 10 && str_contains($html, 'aria-current="page">Tous') && !str_contains($html, '<script>'), 'filtre inconnu : ramené à Tous, sans « Tout afficher »');
$_GET = [];
$_SERVER['REQUEST_URI'] = '/incontournables/anime/';
[$html] = $appeler(static fn () => L::liste('anime'));
$ok(str_contains($html, 'name="portee" value="serie"') && str_contains($html, 'data-suivi-confirmer="Cocher toute la série ?"') && str_contains($html, 'comme vue en entier'), 'liste d\'anime : affiche = série entière, confirmation avec JavaScript');

// ---------------------------------------------------------------- cocher depuis la liste (formulaire du suivi)
$_SERVER['REQUEST_METHOD'] = 'POST';
$_POST = ['_csrf' => Csrf::token(), 'cle' => Suivi::cle(), 'media' => 'film', 'id' => '1004', 'portee' => 'film', 'retour' => '/incontournables/horreur/?filtre=pas-vus'];
[, $e] = $appeler([S::class, 'vu']);
$ok($e !== null && $e->status === 303 && $e->location === '/incontournables/horreur/?filtre=pas-vus' && Listes::progressions($alex)['horreur']['vus'] === 3, 'coche sans JavaScript : retour sur la liste filtrée, 3 / 21');
$_POST = ['_csrf' => Csrf::token(), 'cle' => Suivi::cle(), 'media' => 'film', 'id' => '1004', 'portee' => 'film', 'retour' => '/incontournables/horreur/'];
[, $e] = $appeler([S::class, 'vu']);
$ok($e !== null && str_starts_with((string) $e->location, '/suivi/revu/') && Listes::progressions($alex)['horreur']['vus'] === 3, 'recocher un titre vu : « Tu l\'as revu ? » d\'abord (F29), la progression ne bouge pas');
$_POST = ['_csrf' => '', 'cle' => Suivi::cle(), 'media' => 'film', 'id' => '1006', 'portee' => 'film', 'retour' => '/incontournables/horreur/'];
[, $e] = $appeler([S::class, 'vu']);
$ok($e !== null && $e->status === 403 && Listes::progressions($alex)['horreur']['vus'] === 3, 'coche sans jeton CSRF : refusée (403)');
MembreAuth::deconnexion();
$_POST = ['_csrf' => Csrf::token(), 'cle' => Suivi::cle(), 'media' => 'film', 'id' => '1006', 'portee' => 'film', 'retour' => '/incontournables/horreur/'];
[, $e] = $appeler([S::class, 'vu']);
$ok($e !== null && $e->status === 403 && Listes::progressions($lea)['horreur']['vus'] === 0 && Listes::progressions($alex)['horreur']['vus'] === 3, 'coche sans session : refusée (403), rien d\'écrit');
$_SERVER['REQUEST_METHOD'] = 'GET';
$_POST = [];

// ---------------------------------------------------------------- relectures limitées par affichage de /listes/
Db::run('DELETE FROM listes_lectures');
Db::run('DELETE FROM listes_titres');
MembreAuth::connexion('alex@exemple.org', $mdp);
$avant = count($source->appels);
$_SERVER['REQUEST_URI'] = '/incontournables/';
[$html] = $appeler(static fn () => L::index());
$ok(count($source->appels) === $avant + 3 && Db::run('SELECT COUNT(DISTINCT liste) FROM listes_titres')->fetchColumn() === 2
    && substr_count($html, '<span class="mosaique__case"><template data-approche><img') === 6,
    'page Listes : au premier affichage, chaque liste jamais lue est lue chez TMDB et sa carte a ses affiches (4 + 2 anime)');
$appeler(static fn () => L::index());
$ok(count($source->appels) === $avant + 3, 'page Listes : copies à jour, aucun appel à TMDB');
$vieille = date('Y-m-d H:i:s', time() - 40 * 86400);
Db::run('UPDATE listes_lectures SET essaye_le = ?, reussi_le = ?', [$vieille, $vieille]);
$appeler(static fn () => L::index());
$ok(count($source->appels) === $avant + 5 && (int) Db::run('SELECT COUNT(*) FROM listes_lectures WHERE reussi_le = ?', [$vieille])->fetchColumn() === 1,
    'page Listes : copies seulement à rafraîchir, une seule relue par affichage (relectures_par_vue)');
Db::run('DELETE FROM listes_lectures');
Db::run('DELETE FROM listes_titres');
$source->panne = true;
$appeler(static fn () => L::index());
$ok(count($source->appels) === $avant + 5 && (int) Db::run('SELECT COUNT(*) FROM listes_lectures')->fetchColumn() === 1,
    'page Listes : TMDB muet, un seul essai par affichage (pas une attente par liste)');
$source->panne = false;
$source->panne = true;
Db::run('DELETE FROM listes_lectures');
Db::run('DELETE FROM listes_titres');
$_SERVER['REQUEST_URI'] = '/incontournables/horreur/';
[$html, $e] = $appeler(static fn () => L::liste('horreur'));
$ok($e === null && str_contains($html, 'TMDB, qui ne répond pas') && !str_contains($html, 'listes-grille'), 'TMDB en panne et rien en base : la page le dit, sans grille');
$source->panne = false;

// ---------------------------------------------------------------- classement des amis (F15)
Db::run('DELETE FROM listes_lectures');
Listes::titres('horreur');
$membre = static function (string $pseudo, string $visibilite) use ($mdp): int {
    $id = Db::insert('INSERT INTO membres (email, pseudo, age_confirme_le, password_hash, confirme_le, cree_le) VALUES (?, ?, ?, ?, ?, ?)',
        [$pseudo . '@exemple.org', $pseudo, now(), password_hash($mdp, PASSWORD_ARGON2ID), now(), now()]);
    Db::run('UPDATE membres SET visibilite = ? WHERE id = ?', [$visibilite, $id]);
    return $id;
};
$amitie = static function (int $x, int $y, string $etat = 'acceptee'): void {
    Db::run('INSERT INTO amities (membre_a, membre_b, demandeur_id, etat, cree_le, maj_le) VALUES (?, ?, ?, ?, ?, ?)', [min($x, $y), max($x, $y), $x, $etat, now(), now()]);
};
$vus = static function (int $m, array $ids) use ($suivi): void {
    foreach ($ids as $t) {
        $suivi($m, 'film', $t, 'vu', 1);
    }
};
$ok(Listes::classement('horreur', $alex) === [], 'F15 : aucun ami, classement vide (section masquée)');
$noe = $membre('noe', 'amis');
$sam = $membre('sam', 'prive');
$tom = $membre('tom', 'public');
$zoe = $membre('zoe', 'public');
$max = $membre('max', 'public');
$vus($lea, [1001, 1002, 1003, 1005, 1006]);
$vus($noe, [1001, 1002, 1004]);
$vus($sam, range(1001, 1010));
$vus($tom, range(1001, 1008));
$vus($zoe, range(1001, 1009));
$vus($max, range(1001, 1007));
$amitie($alex, $lea);
$amitie($alex, $noe);
$amitie($alex, $sam);
$amitie($tom, $alex);
Db::run('INSERT INTO blocages (membre_id, bloque_id, cree_le) VALUES (?, ?, ?)', [$tom, $alex, now()]);
$amitie($max, $alex, 'attente');
$c = Listes::classement('horreur', $alex);
$ok(array_column($c, 'pseudo') === ['lea', 'alex', 'noe'], 'F15 : alex et ses amis au profil visible ; ami au profil privé, ami qui l\'a bloqué, non-ami public et demande en attente absents');
$ok(array_column($c, 'vus') === [5, 3, 3] && array_column($c, 'rang') === [1, 2, 2] && array_column($c, 'moi') === [false, true, false], 'F15 : rangés par titres vus, ex aequo au même rang (1, 2, 2), ligne du membre marquée');
$ok(Listes::classement('inconnue', $alex) === [], 'F15 : liste inconnue, classement vide');
$_GET = [];
$_SERVER['REQUEST_URI'] = '/incontournables/horreur/';
MembreAuth::connexion('alex@exemple.org', $mdp);
[$html] = $appeler(static fn () => L::liste('horreur'));
$amisHtml = substr($html, (int) strpos($html, 't-amis'));
$ok(str_contains($html, '<h2 id="t-amis">Entre amis</h2>') && str_contains($amisHtml, 'href="/@lea/"') && str_contains($amisHtml, 'href="/@noe/"') && str_contains($amisHtml, '(toi)')
    && !str_contains($amisHtml, '@sam') && !str_contains($amisHtml, '@tom') && !str_contains($amisHtml, '@zoe') && !str_contains($amisHtml, '@max'),
    'F15 : page d\'une liste, section « Entre amis » avec les profils des amis, sans les comptes exclus');
$ok(str_contains($amisHtml, 'liste-amis__ligne liste-amis__ligne--podium liste-amis__ligne--premier') && str_contains($amisHtml, '<td class="liste-amis__vus">5 / ' . count(Listes::titres('horreur', false)) . '</td>'), 'F15 : premier du classement mis en avant, titres vus sur le total de la liste');
$ok(str_contains($amisHtml, '<tbody data-listes-amis>') && preg_match('/liste-amis__moi" data-vus="\d+" data-pseudo="[^"]+"/', $amisHtml) === 1,
    'F15 : « Entre amis » porte les nombres et pseudos que listes.js relit après une coche sans rechargement');
MembreAuth::connexion('lea@exemple.org', $mdp);
$ok(array_column(Listes::classement('horreur', $lea), 'pseudo') === ['lea', 'alex'], 'F15 : vu par lea, son seul ami alex');
Db::run('UPDATE membres SET visibilite = ? WHERE id = ?', ['prive', $alex]);
$ok(Listes::classement('horreur', $lea) === [], 'F15 : alex passe son profil en privé, il sort du classement de lea (section masquée)');
Db::run('UPDATE membres SET visibilite = ? WHERE id = ?', ['amis', $alex]);
[$html] = $appeler(static fn () => L::liste('horreur'));
$ok(str_contains($html, 'Entre amis') && !str_contains(substr($html, (int) strpos($html, 't-amis')), '@noe'), 'F15 : un ami d\'alex qui n\'est pas celui de lea n\'apparaît pas chez lea');
MembreAuth::connexion('alex@exemple.org', $mdp);

// ---------------------------------------------------------------- tâche planifiée
Listes::titres('anime');
Db::run('UPDATE listes_lectures SET reussi_le = ?, essaye_le = ?', [$vieux, $vieux]);
$ok(str_starts_with(Listes::entretenir(), '1 relue(s)'), 'tâche planifiée : copies seulement à rafraîchir, une seule relue par passage');
Db::run('DELETE FROM listes_lectures');
Db::run('DELETE FROM listes_titres');
$ok(str_starts_with(Listes::entretenir(), '2 relue(s)') && (int) Db::run('SELECT COUNT(DISTINCT liste) FROM listes_titres')->fetchColumn() === 2,
    'tâche planifiée : toutes les listes jamais lues lues dès le premier passage');

// ---------------------------------------------------------------- anciennes adresses /listes/
$_SERVER['REQUEST_URI'] = '/listes/';
[, $e1] = $appeler(static fn () => L::ancienne());
$_SERVER['REQUEST_URI'] = '/listes/horreur/?filtre=pas-vus';
[, $e2] = $appeler(static fn () => L::ancienne('horreur'));
$_SERVER['REQUEST_URI'] = '/listes/..%2Fautre/';
[, $e3] = $appeler(static fn () => L::ancienne('../autre'));
$ok($e1?->status === 301 && $e1->location === '/incontournables/'
    && $e2?->status === 301 && $e2->location === '/incontournables/horreur/?filtre=pas-vus'
    && $e3?->status === 301 && $e3->location === '/incontournables/',
    'anciennes adresses /listes/ : redirection permanente vers /incontournables/, filtres gardés, slug invalide vers la galerie');

// ---------------------------------------------------------------- nettoyage
Listes::poserReglages(null);
set_error_handler(static fn (): bool => true);
foreach (glob($base . '*') ?: [] as $fichier) {
    unlink($fichier);
}
restore_error_handler();
ob_end_flush();
fwrite(STDOUT, ($echecs === 0 ? 'Tous les cas passent.' : "$echecs cas en échec.") . PHP_EOL);
exit($echecs === 0 ? 0 : 1);
