<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

/**
 * Tests du suivi (F6 à F8, F26 à F29, F34, F35) sur une base SQLite temporaire, avec une fausse source TMDB.
 * php tests/SuiviTest.php (code de sortie 1 si un cas échoue).
 * Couvre : statuts, coche d'un épisode, d'une saison, d'une série ; revisionnage avec et sans confirmation ;
 * annulation ; annulation d'un autre membre refusée (403) ; double envoi ; temps restant ; CSRF manquant refusé ;
 * chemin de retour piégé ramené à un chemin local ; anti-spoiler ; accueil connecté ; état dans la recherche ;
 * P10 (film vu : « Noter » proposé, puis « Écrire ton avis »).
 */

ob_start(); // session et en-têtes en ligne de commande
$base = sys_get_temp_dir() . '/suivi-test-' . bin2hex(random_bytes(4)) . '.sqlite';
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
use App\Membre\MembreAuth;
use App\Oeuvres\Catalogue;
use App\Oeuvres\OeuvresController as O;
use App\Oeuvres\Source;
use App\Suivi\GesteAttente;
use App\Suivi\Suivi;
use App\Suivi\SuiviController as S;

Migrator::run();

/** Fausse source : un film, une série (saisons 0, 1, 2 ; un épisode de la saison 2 pas encore diffusé). */
final class SourceSuivi implements Source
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
        return ['page' => 1, 'total_pages' => 1, 'results' => [
            ['media_type' => 'movie', 'id' => 500, 'title' => 'Le Film', 'release_date' => '2020-01-01', 'genre_ids' => [18], 'original_language' => 'fr'],
            ['media_type' => 'tv', 'id' => 100, 'name' => 'La Série', 'first_air_date' => '2021-01-01', 'genre_ids' => [18], 'original_language' => 'fr'],
            ['media_type' => 'tv', 'id' => 300, 'name' => 'Autre série', 'first_air_date' => '2021-01-01', 'genre_ids' => [18], 'original_language' => 'fr'],
        ]];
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
            ? [['media_type' => 'movie', 'id' => 500, 'title' => 'Le Film', 'release_date' => '2020-01-01', 'poster_path' => '/film.jpg', 'genre_ids' => [18], 'original_language' => 'fr'],
               ['media_type' => 'movie', 'id' => 501, 'title' => 'Second film', 'release_date' => '2019-01-01', 'genre_ids' => [18], 'original_language' => 'fr']]
            : [['media_type' => 'tv', 'id' => 300, 'name' => 'Autre série', 'first_air_date' => '2021-01-01', 'genre_ids' => [18], 'original_language' => 'fr']]];
    }

    public function film(int $id): ?array
    {
        return $id !== 500 ? null : ['id' => 500, 'title' => 'Le Film', 'release_date' => '2020-01-01', 'runtime' => 110, 'genres' => [['id' => 18, 'name' => 'Drame']], 'original_language' => 'fr'];
    }

    public function serie(int $id): ?array
    {
        if (!in_array($id, [100, 300], true)) {
            return null;
        }
        return ['id' => $id, 'name' => $id === 100 ? 'La Série' : 'Autre série', 'first_air_date' => '2021-01-01', 'status' => 'Returning Series',
            'genres' => [['id' => 18, 'name' => 'Drame']], 'original_language' => 'fr', 'episode_run_time' => [],
            'seasons' => [['season_number' => 0, 'name' => 'Spéciaux', 'episode_count' => 1], ['season_number' => 1, 'episode_count' => 3], ['season_number' => 2, 'episode_count' => 2]]];
    }

    public function saison(int $serie, int $numero): ?array
    {
        return match ($numero) {
            0 => ['episodes' => [['episode_number' => 1, 'name' => 'Bonus', 'runtime' => 20, 'air_date' => '2021-06-01']]],
            1 => ['episodes' => [
                ['episode_number' => 1, 'name' => 'Le début', 'overview' => 'Tout commence.', 'runtime' => 50, 'air_date' => '2021-01-01'],
                ['episode_number' => 2, 'name' => 'Le secret', 'overview' => 'Révélation.', 'runtime' => 40, 'air_date' => '2021-01-08'],
                ['episode_number' => 3, 'name' => 'La fin', 'overview' => '', 'runtime' => null, 'air_date' => '2021-01-15'],
            ]],
            2 => ['episodes' => [
                ['episode_number' => 1, 'name' => 'Retour', 'runtime' => 60, 'air_date' => '2022-01-01'],
                ['episode_number' => 2, 'name' => 'Pas encore', 'runtime' => null, 'air_date' => '2099-01-01'],
            ]],
            default => null,
        };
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
Catalogue::$source = new SourceSuivi();
Csrf::$onReject = static function (int $statut, string $message): void {
    throw new HttpException($statut, $message);
};
$_SERVER['HTTP_HOST'] = 'site.exemple';
$_SERVER['HTTP_ORIGIN'] = 'https://site.exemple';
$_SERVER['REQUEST_METHOD'] = 'POST';

$mdp = 'quatre chats sur le toit';
foreach (['alex', 'lea'] as $pseudo) {
    Db::insert('INSERT INTO membres (email, pseudo, age_confirme_le, password_hash, confirme_le, cree_le) VALUES (?, ?, ?, ?, ?, ?)',
        [$pseudo . '@exemple.org', $pseudo, now(), password_hash($mdp, PASSWORD_ARGON2ID), now(), now()]);
}
$alex = 1;
$lea = 2;
$cle = static fn (): string => Suivi::cle();
$d = static fn (string $media, int $id, string $portee, ?int $s = null, ?int $e = null, bool $revu = false, ?string $k = null): array
    => ['media' => $media, 'tmdb' => $id, 'portee' => $portee, 'saison' => $s, 'episode' => $e, 'revu' => $revu, 'cle' => $k ?? Suivi::cle()];
$nbVus = static fn (int $m, ?int $id = null): int => (int) Db::run('SELECT COUNT(*) FROM visionnages WHERE membre_id = ?' . ($id !== null ? ' AND tmdb_id = ' . $id : ''), [$m])->fetchColumn();
$serie = static fn (): array => Catalogue::serie(100);

// ---------------------------------------------------------------- statuts (F6)
$r = Suivi::changerStatut($alex, 'film', 500, 'a_voir', $cle());
$ok($r['etat'] === 'ok' && Suivi::ligne($alex, 'film', 500)['statut'] === 'a_voir', 'statut : film ajouté À voir');
$ok($r['message'] === 'Le Film : ajouté à Ma liste, dans « À voir ».', 'statut : un titre qui entre dans la liste, la phrase dit où il est rangé (« Ajouter à Ma liste »)');
$ok(in_array(500, array_map(static fn (array $t): int => (int) $t['tmdb'], App\Suivi\Liste::lire($alex, 'a_voir', 'tout', 'recent', true)['titres']), true), 'statut : le titre ajouté est dans Ma liste, onglet À voir');
$ok(Suivi::libelle(Suivi::ligne($alex, 'film', 500)) === 'À voir', 'statut : écrit en toutes lettres (À voir)');
$ok(Suivi::changerStatut($alex, 'film', 500, 'pause', $cle())['etat'] === 'refuse', 'statut : « En pause » refusé pour un film');
$ok(Suivi::changerStatut($alex, 'film', 500, 'a_voir', $cle())['etat'] === 'refuse', 'statut : même statut, rien à changer');
$ok(Suivi::changerStatut($alex, 'serie', 300, 'pause', $cle())['etat'] === 'ok' && Suivi::libelle(Suivi::ligne($alex, 'serie', 300)) === 'En pause', 'statut : série en pause');
$ok(Suivi::changerStatut($alex, 'serie', 999, 'a_voir', $cle())['etat'] === 'introuvable', 'statut : œuvre inconnue refusée');

// ---------------------------------------------------------------- coche d'un épisode (F7) et temps restant (F35)
Catalogue::saison($serie(), 2); // saison 2 en base : durées connues, épisode à venir exclu
$r = Suivi::cocher($alex, $d('serie', 100, 'episode', 1, 1));
$e = Suivi::etatSerie($alex, $serie());
$ok($r['etat'] === 'ok' && $nbVus($alex, 100) === 1 && $e['statut'] === 'en_cours', 'coche : un épisode coché, la série passe En cours');
$ok($e['vus'] === 1 && $e['total'] === 4, 'progression : 1 / 4 (épisodes spéciaux et épisode pas encore diffusé hors du compte)');
$ok($e['suivant']['code'] === 'S01 É02' && $e['suivant']['titre'] === 'Le secret', 'épisode suivant : S01 É02, son titre écrit même jamais vu (décision du 2026-12-09)');
$ok($e['reste'] === 150 && Suivi::reste($e['reste']) === "reste\u{00A0}2\u{00A0}h\u{00A0}30", 'temps restant : 40 + 50 (durée manquante = moyenne) + 60 = reste 2 h 30');
$ok(Suivi::cocher($alex, $d('serie', 100, 'episode', 1, 9))['etat'] === 'introuvable' && Suivi::cocher($alex, $d('serie', 999, 'episode', 1, 1))['etat'] === 'introuvable', 'coche : épisode ou œuvre inconnus refusés');
$ok(Suivi::cocher($alex, $d('film', 100, 'episode', 1, 1))['etat'] === 'introuvable', 'coche : portée incohérente avec le genre refusée');

// ---------------------------------------------------------------- double envoi
$k = $cle();
$r1 = Suivi::cocher($alex, $d('serie', 100, 'episode', 1, 2, false, $k));
$r2 = Suivi::cocher($alex, $d('serie', 100, 'episode', 1, 2, false, $k));
$ok($r1['etat'] === 'ok' && $r2['etat'] === 'deja' && $nbVus($alex, 100) === 2, 'double envoi : même clé, un seul visionnage');

// ---------------------------------------------------------------- revisionnage d'un épisode (F8, F29)
$r = Suivi::cocher($alex, $d('serie', 100, 'episode', 1, 1));
$ok($r['etat'] === 'confirmer' && $r['question'] === 'Tu l\'as revu ?' && $nbVus($alex, 100) === 2, 'revu : recocher un épisode vu demande « Tu l\'as revu ? », rien n\'est compté');
$r = Suivi::cocher($alex, $d('serie', 100, 'episode', 1, 1, true));
$ok($r['etat'] === 'ok' && $nbVus($alex, 100) === 3 && Suivi::etatSerie($alex, $serie())['vus'] === 2, 'revu confirmé : un visionnage de plus, la progression ne bouge pas');

// ---------------------------------------------------------------- annulation (F27)
$avant = $nbVus($alex, 100);
$r = Suivi::cocher($alex, $d('serie', 100, 'episode', 1, 3));
$ok($nbVus($alex, 100) === $avant + 1, 'annulation : épisode coché');
$a = Suivi::annuler($alex, (string) $r['jeton']);
$ok($a['etat'] === 'ok' && $nbVus($alex, 100) === $avant && Suivi::etatSerie($alex, $serie())['suivant']['code'] === 'S01 É03', 'annulation : visionnage retiré, épisode suivant revenu');
$ok(Suivi::annuler($alex, (string) $r['jeton'])['etat'] === 'deja', 'annulation : un second clic ne défait rien de plus');
$r1 = Suivi::cocher($alex, $d('serie', 100, 'episode', 1, 3));
$r2 = Suivi::cocher($alex, $d('serie', 100, 'episode', 0, 1));
$ok(Suivi::annuler($alex, (string) $r1['jeton'])['etat'] === 'tard' && $nbVus($alex, 100) === $avant + 2, 'annulation : refusée quand un geste plus récent a suivi sur le même titre');
Suivi::annuler($alex, (string) $r2['jeton']);
Suivi::annuler($alex, (string) $r1['jeton']);
$ok($nbVus($alex, 100) === $avant, 'annulation : dans l\'ordre, du plus récent au plus ancien');
$r = Suivi::changerStatut($alex, 'serie', 100, 'pause', $cle());
Suivi::annuler($alex, (string) $r['jeton']);
$ok(Suivi::ligne($alex, 'serie', 100)['statut'] === 'en_cours', 'annulation : statut d\'avant rétabli');
$r = Suivi::changerStatut($alex, 'film', 500, 'abandon', $cle());
Db::run('UPDATE suivi_actions SET cree_le = ? WHERE jeton_hash = ?', [date('Y-m-d H:i:s', time() - Suivi::ANNULATION_SECONDES - 5), hash('sha256', (string) $r['jeton'])]);
$ok(Suivi::annuler($alex, (string) $r['jeton'])['etat'] === 'tard', 'annulation : refusée après le délai');

// ---------------------------------------------------------------- saison, série, revisionnage de la série
$r = Suivi::cocher($alex, $d('serie', 100, 'saison', 1));
$e = Suivi::etatSerie($alex, $serie());
$ok($r['etat'] === 'ok' && $e['vus'] === 3 && $e['suivant']['code'] === 'S02 É01', 'saison : les épisodes restants de la saison 1 cochés');
$ok(Suivi::cocher($alex, $d('serie', 100, 'saison', 1))['etat'] === 'confirmer', 'saison : déjà cochée en entier, « Tu as revu toute la saison 1 ? »');
$r = Suivi::cocher($alex, $d('serie', 100, 'serie'));
$e = Suivi::etatSerie($alex, $serie());
$ok($r['etat'] === 'ok' && $e['complet'] && $e['statut'] === 'vu' && $e['fois'] === 1 && $e['libelle'] === 'Vu', 'série : tout cochée, statut Vu automatique');
$ok(Suivi::cocher($alex, $d('serie', 100, 'serie'))['etat'] === 'confirmer', 'série : recochée, « Tu as revu toute la série ? » d\'abord');
$avant = $nbVus($alex, 100);
$r = Suivi::cocher($alex, $d('serie', 100, 'serie', null, null, true));
$e = Suivi::etatSerie($alex, $serie());
$ok($r['etat'] === 'ok' && $e['passage'] === 2 && $e['fois'] === 2 && $e['libelle'] === 'Vu 2×' && $nbVus($alex, 100) === $avant + 4, 'série revue : 2e passage compté, « Vu 2× », les anciens visionnages restent');
$r = Suivi::revoir($alex, 100, $cle());
$e = Suivi::etatSerie($alex, $serie());
$ok($r['etat'] === 'ok' && $e['passage'] === 3 && $e['vus'] === 0 && $e['statut'] === 'en_cours' && $e['fois'] === 2, '« Revoir la série » : 3e passage, cases à zéro, passages précédents gardés');
$ok(isset($e['dejaVus']['1:1']) && $e['suivant']['titre'] === 'Le début', 'anti-spoiler : un épisode déjà vu dans un passage précédent garde son titre');
$ok(Suivi::revoir($alex, 100, $cle())['etat'] === 'refuse', '« Revoir la série » refusé tant que le passage n\'est pas fini');

// ---------------------------------------------------------------- film (P1, F29)
$r = Suivi::cocher($alex, $d('film', 500, 'film'));
$ok($r['etat'] === 'ok' && Suivi::etatFilm($alex, Catalogue::film(500))['libelle'] === 'Vu', 'film : vu');
$r = Suivi::cocher($alex, $d('film', 500, 'film'));
$ok($r['etat'] === 'confirmer' && str_contains((string) $r['bouton'], '2e fois'), 'film : recoché, « Oui, je l\'ai revu (2e fois) » demandé');
Suivi::cocher($alex, $d('film', 500, 'film', null, null, true));
$ok(Suivi::etatFilm($alex, Catalogue::film(500))['libelle'] === 'Vu 2×' && array_sum(array_column(array_filter(App\Suivi\Durees::visionnages($alex), static fn (array $v): bool => $v['tmdb_id'] === 500), 'duree')) === 220, 'film revu : « Vu 2× », 2 × 110 min comptées');
$q = Suivi::question($alex, $d('film', 500, 'film'));
$ok($q !== null && str_contains((string) $q['bouton'], '3e fois') && $nbVus($alex, 500) === 2, 'page « Tu l\'as revu ? » : question posée sans rien écrire');

// ---------------------------------------------------------------- contrôleur : CSRF, accès, retour, double envoi
$ok(MembreAuth::connexion('alex@exemple.org', $mdp) === 'ok', 'compte alex connecté');
$poster = static function (array $champs, callable $action) use ($appeler): array {
    $_POST = $champs + ['_csrf' => Csrf::token(), 'cle' => Suivi::cle()];
    return $appeler($action);
};
[, $e] = $poster(['media' => 'serie', 'id' => '100', 'portee' => 'episode', 'saison' => '1', 'episode' => '1', 'retour' => '/serie/100/', '_csrf' => ''], [S::class, 'vu']);
$ok($e !== null && $e->status === 403 && $e->location === null, 'CSRF : jeton absent, envoi refusé (403)');
// Refus par défaut (sans rappel de test) : exception 403 rendue par le contrôleur frontal, message générique, rien de la session.
$rappel = Csrf::$onReject;
Csrf::$onReject = null;
foreach (['' => 'absent', str_repeat('0', 64) => 'faux'] as $jeton => $cas) {
    $_POST = ['media' => 'serie', 'id' => '100', 'portee' => 'episode', 'saison' => '1', 'episode' => '1', 'retour' => '/serie/100/', '_csrf' => $jeton, 'cle' => Suivi::cle()];
    [, $e] = $appeler([S::class, 'vu']);
    $m = $e !== null ? $e->getMessage() : '';
    $ok($e !== null && $e->status === 403 && $e->location === null && $m === Csrf::REFUS && !str_contains($m, Csrf::token()) && !str_contains($m, session_id()) && !str_contains($m, 'media'), 'CSRF : jeton ' . $cas . ', 403 générique sans jeton, session ni champ');
}
Csrf::$onReject = $rappel;
$_SERVER['HTTP_ORIGIN'] = 'https://autre.exemple';
[, $e] = $poster(['media' => 'serie', 'id' => '100', 'portee' => 'episode', 'saison' => '1', 'episode' => '1', 'retour' => '/serie/100/'], [S::class, 'vu']);
$ok($e !== null && $e->status === 403, 'CSRF : envoi venu d\'un autre site refusé (403)');
$_SERVER['HTTP_ORIGIN'] = 'https://site.exemple';
$avant = $nbVus($alex);
[, $e] = $poster(['media' => 'serie', 'id' => '100', 'portee' => 'episode', 'saison' => '1', 'episode' => '1', 'retour' => '/serie/100/'], [S::class, 'vu']);
$geste = $_SESSION['geste'] ?? [];
$ok($e !== null && $e->status === 303 && $e->location === '/serie/100/' && $nbVus($alex) === $avant + 1, 'sans JavaScript : coche puis redirection 303 vers la page d\'origine');
$ok(preg_match('/^[a-f0-9]{32}$/', (string) ($geste['jeton'] ?? '')) === 1 && $geste['message'] === 'S01 É01 coché.' && ($geste['contexte'] ?? null) === 'La Série' && $geste['cible'] === 'serie:100|vu:episode:1:1|0|' && ($_SESSION['flash'] ?? []) === [], 'sans JavaScript : le geste est gardé pour la page suivante, aucune notification');
// Page suivante : « Annuler » juste après la case cochée, focus posé dessus, aucune bulle ni délai.
$page = static function () use ($appeler): string {
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_SERVER['REQUEST_URI'] = '/serie/100/';
    [$html] = $appeler(static fn () => O::serie('100'));
    $_SERVER['REQUEST_METHOD'] = 'POST';
    return $html;
};
$html = $page();
$ok(preg_match('#data-episode="1:1">\s*<form class="episode__coche".*?</form>\s*<form class="geste" method="post" action="/suivi/annuler/" data-geste>#s', $html) === 1 && substr_count($html, 'data-geste') === 1, 'sans JavaScript : « Annuler » posé sur la ligne de l\'épisode coché, une seule fois');
$ok(str_contains($html, 'name="token" value="' . $geste['jeton'] . '"') && str_contains($html, '<span class="geste__texte" id="geste-texte"><span class="sr">La Série : </span>S01 É01 coché.</span> <button class="geste__annuler" type="submit" aria-describedby="geste-texte" autofocus>Annuler</button>'), 'sans JavaScript : phrase du geste, série nommée en texte masqué, et focus sur « Annuler »');
$ok(!str_contains($html, '<!--geste:') && !str_contains($html, 'class="notes"') && !str_contains($html, 'notifications.js') && !str_contains($html, 'data-annuler-secondes'), 'aucune bulle flottante, aucun délai, aucune marque oubliée');
$ok(!str_contains($page(), 'data-geste'), 'au changement de page ou au rechargement, « Annuler » n\'est plus proposé');
$_POST = ['_csrf' => Csrf::token(), 'token' => $geste['jeton'], 'back' => '/serie/100/', 'cible' => $geste['cible']];
[, $e] = $appeler([S::class, 'annuler']);
$ok($e !== null && $e->location === '/serie/100/' && $nbVus($alex) === $avant, 'sans JavaScript : « Annuler » défait la coche');
$html = $page();
$ok(preg_match('#data-episode="1:1">.*?</form>\s*<p class="geste message--fait" data-geste tabindex="-1" autofocus><svg[^>]*>.*?</svg><span>Annulé\.</span></p>#s', $html) === 1, 'sans JavaScript : « Annulé. » à la même place (coche et phrase), le focus y reste');
// Annulation possible après la coche, puis plus proposée après une autre action.
$poster(['media' => 'serie', 'id' => '100', 'portee' => 'episode', 'saison' => '1', 'episode' => '1', 'retour' => '/serie/100/'], [S::class, 'vu']);
$premier = (string) ($_SESSION['geste']['jeton'] ?? '');
$html = $page();
$ok($premier !== '' && str_contains($html, 'name="token" value="' . $premier . '"'), 'annulation proposée sans JavaScript après la coche');
$poster(['media' => 'serie', 'id' => '100', 'portee' => 'episode', 'saison' => '1', 'episode' => '2', 'retour' => '/serie/100/', 'suivant' => '1'], [S::class, 'vu']);
$second = (string) ($_SESSION['geste']['jeton'] ?? '');
$html = $page();
$ok($second !== $premier && !str_contains($html, $premier) && substr_count($html, 'data-geste') === 1 && str_contains($html, 'name="token" value="' . $second . '"'), 'après une autre action, seule la dernière est proposée');
$ok(preg_match('#class="p10-panneau__suivant">.*?data-suivi-suivant>.*?</form>\s*<form class="geste"#s', $html) === 1, 'coche par le bouton de l\'épisode suivant : « Annuler » à côté de ce bouton');
$ok(Suivi::annuler($alex, $premier)['etat'] === 'tard', 'le serveur refuse l\'annulation du geste remplacé sur le même titre');
Suivi::annuler($alex, $second);
Suivi::annuler($alex, $premier);
$ok($nbVus($alex) === $avant, 'annulations remises dans l\'ordre');
foreach (['//autre.exemple/', '/\\autre.exemple', '/%5Cautre.exemple', '/%2F/autre.exemple', "/\tautre", 'https://autre.exemple/', 'javascript:alert(1)'] as $piege) {
    $ok(S::retour($piege) === '/', 'retour piégé ramené à « / » : ' . addcslashes($piege, "\t"));
}
$ok(S::retour('/recherche/?q=dune&type=film') === '/recherche/?q=dune&type=film', 'retour : chemin local gardé avec sa requête');
[, $e] = $poster(['media' => 'serie', 'id' => '100', 'portee' => 'episode', 'saison' => '1', 'episode' => '2', 'retour' => '//autre.exemple/'], [S::class, 'vu']);
$ok($e !== null && $e->location === '/', 'retour piégé : la redirection reste sur le site');
[, $e] = $poster(['media' => 'serie', 'id' => '100', 'portee' => 'episode', 'saison' => '1', 'episode' => '2', 'retour' => '/serie/100/'], [S::class, 'vu']);
$ok($e !== null && str_starts_with((string) $e->location, '/suivi/revu/?') && str_contains((string) $e->location, 'episode=2'), 'sans JavaScript : épisode déjà vu, page « Tu l\'as revu ? »');
foreach ([['id' => 'abc'], ['id' => '0'], ['saison' => '-1'], ['episode' => '1.5'], ['portee' => 'tout'], ['cle' => 'pas-une-cle']] as $mauvais) {
    [, $e] = $poster($mauvais + ['media' => 'serie', 'id' => '100', 'portee' => 'episode', 'saison' => '1', 'episode' => '1', 'retour' => '/'], [S::class, 'vu']);
    $ok($e !== null && $e->status === 400, 'demande invalide refusée (400) : ' . json_encode($mauvais));
}
[, $e] = $poster(['media' => 'serie', 'id' => '100', 'portee' => 'episode', 'saison' => '1', 'episode' => '42', 'retour' => '/'], [S::class, 'vu']);
$ok($e !== null && $e->status === 404, 'épisode inconnu refusé (404)');
$k = $cle();
$avant = $nbVus($alex);
$poster(['media' => 'film', 'id' => '500', 'portee' => 'film', 'revu' => '1', 'retour' => '/film/500/', 'cle' => $k], [S::class, 'vu']);
$poster(['media' => 'film', 'id' => '500', 'portee' => 'film', 'revu' => '1', 'retour' => '/film/500/', 'cle' => $k], [S::class, 'vu']);
$ok($nbVus($alex) === $avant + 1, 'double clic sur « Oui, je l\'ai revu » : un seul visionnage');

// Jeton d'annulation d'un autre membre : 403, rien n'est défait.
$r = Suivi::cocher($alex, $d('serie', 100, 'episode', 1, 3));
$ok(MembreAuth::connexion('lea@exemple.org', $mdp) === 'ok', 'compte lea connecté');
$avant = $nbVus($alex);
$_POST = ['_csrf' => Csrf::token(), 'token' => (string) $r['jeton'], 'back' => '/'];
[, $e] = $appeler([S::class, 'annuler']);
$ok($e !== null && $e->status === 403 && $nbVus($alex) === $avant, 'annulation : la coche d\'un autre membre est refusée (403), rien n\'est défait');
$ok(Suivi::ligne($lea, 'serie', 100) === null && Suivi::etatSerie($lea, $serie())['vus'] === 0, 'accès : le suivi d\'alex n\'apparaît jamais chez lea');

// ---------------------------------------------------------------- P10 : film vu, Kinzo propose de le noter puis d'écrire un avis
$film = static function () use ($appeler): string {
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_SERVER['REQUEST_URI'] = '/film/500/';
    [$html] = $appeler(static fn () => O::film('500'));
    $_SERVER['REQUEST_METHOD'] = 'POST';
    return $html;
};
[, $e] = $poster(['media' => 'film', 'id' => '500', 'portee' => 'film', 'retour' => '/film/500/'], [S::class, 'vu']);
$g = $_SESSION['geste'] ?? [];
$ok($e !== null && $e->location === '/film/500/' && $g['message'] === 'Le Film : vu. Tu lui mets combien ?' && ($g['lien']['href'] ?? '') === '/film/500/#note-500', 'P10 sans JavaScript : film vu, la phrase demande la note et propose « Noter » vers la note de la fiche');
$html = $film();
$ok(preg_match('#name="portee" value="film">.*?</details>\s*</form>\s*<form class="geste" method="post" action="/suivi/annuler/" data-geste>.*?Le Film : vu\. Tu lui mets combien \?</span> <a class="geste__lien" href="/film/500/\#note-500">Noter<span class="sr"> Le Film</span></a> <button class="geste__annuler" type="submit" aria-describedby="geste-texte" autofocus>Annuler</button></form>#s', $html) === 1
    && substr_count($html, 'data-geste') === 1 && strpos($html, 'data-geste') < strpos($html, 'id="t-avis"'),
    'P10 sans JavaScript : phrase et « Annuler » (focus) juste après le bouton « Vu » utilisé, une seule fois ; « Noter » mène à la carte de la note');
$ok(preg_match('#<section class="p10-carte avis-moi avis-note" id="ta-note" aria-labelledby="t-ta-note">\s*<h3 id="t-ta-note">Ta note</h3>\s*<form class="suivi-note" method="post" action="/suivi/note/" data-suivi>.*?<legend class="sr">Ta note</legend>.*?</section>\s*<aside class="p10-carte avis-moi" id="avis-moi" aria-labelledby="t-mon-avis">\s*<h3 id="t-mon-avis">Ton avis</h3>#s', $html) === 1
    && substr_count($html, 'action="/suivi/note/"') === 1,
    'fiche : deux cartes distinctes, « Ta note » (le seul formulaire de la note, légende lue seulement) puis « Ton avis »');
$ok(preg_match('#id="statut-500".*?</form>\s*<p class="p10-sous"><a class="lien" href="\#note-500">Noter<span class="sr"> Le Film</span></a></p>#s', $html) === 1,
    'Ton suivi : sous le statut, accès rapide à la note (lien vers la carte « Ta note »)');
$ok(str_contains($html, '<fieldset class="etoiles-saisie" id="note-500">'), 'P10 : l\'ancre du lien « Noter » existe sur la fiche');
$ok(S::noter($lea, 500) === ['href' => '/film/500/#note-500', 'texte' => 'Noter', 'detail' => ' Le Film'], 'P10 : même lien « Noter » dans la réponse JSON, d\'où qu\'on coche (recherche, Ma liste, accueil)');
[, $e] = $poster(['media' => 'film', 'id' => '500', 'note' => '7', 'retour' => '/film/500/'], [S::class, 'note']);
$g = $_SESSION['geste'] ?? [];
$ok($g['message'] === 'Noté 3,5 sur 5.' && ($g['lien']['href'] ?? '') === '/film/500/#avis-ecrire' && $g['jeton'] === null, 'P10 : film noté sans avis, « Écrire ton avis » proposé');
$html = $film();
$ok(preg_match('#<p class="geste message--fait" data-geste tabindex="-1" autofocus><svg[^>]*class="ico"[^>]*>.*?</svg><span>Noté 3,5 sur 5\. <a class="geste__lien" href="/film/500/\#avis-ecrire">Écrire ton avis<span class="sr"> sur ce film</span></a></span></p>#s', $html) === 1,
    'P10 : note confirmée par une coche et la phrase, avec « Écrire ton avis » vers le formulaire de l\'avis');
$ok(substr_count($html, 'Écrire ton avis') === 1 && !str_contains($html, '<details class="avis-ecrire">') && preg_match('#data-geste[^>]*>.*?Noté 3,5 sur 5\..*?</p>\s*</section>\s*<aside[^>]*id="avis-moi"[^>]*>\s*<h3 id="t-mon-avis">Ton avis</h3>\s*<form class="avis-form" id="avis-ecrire" method="post" action="/suivi/avis/ecrire/">#s', $html) === 1,
    'P10 : juste après la note, un seul « Écrire ton avis » (le lien de la phrase), formulaire de l\'avis déplié juste dessous');
$ok(preg_match('#<p class="p10-sous">Ta note : 3,5 sur 5\. <a class="lien" href="\#note-500">Changer<span class="sr"> ta note</span></a></p>#', $html) === 1,
    'Ton suivi : la note se lit sous le statut, avec un lien pour la changer');
$_SESSION['geste'] = null;
$html = $film();
$ok(substr_count($html, '<summary>Écrire ton avis</summary>') === 1 && !str_contains($html, 'geste__lien') && !str_contains($html, 'id="avis-ecrire"'), 'P10 : page suivante, le formulaire vide se replie derrière son « Écrire ton avis »');
$_SESSION['geste'] = null;
$poster(['media' => 'film', 'id' => '500', 'portee' => 'film', 'revu' => '1', 'retour' => '/film/500/'], [S::class, 'vu']);
$g = $_SESSION['geste'] ?? [];
$ok($g['message'] === 'Le Film : vu 2 fois.' && $g['lien'] === null && S::noter($lea, 500) === null, 'P10 : film déjà noté, revu sans proposer de note');
Db::run("UPDATE suivis SET note = NULL WHERE membre_id = ? AND media = 'film' AND tmdb_id = 500", [$lea]);
$poster(['media' => 'film', 'id' => '500', 'statut' => 'abandon', 'retour' => '/film/500/'], [S::class, 'statut']);
$ok($_SESSION['geste']['lien'] === null && !str_contains((string) $_SESSION['geste']['message'], 'combien'), 'P10 : un statut autre que Vu ne propose pas de note');
$poster(['media' => 'serie', 'id' => '300', 'portee' => 'episode', 'saison' => '1', 'episode' => '1', 'retour' => '/serie/300/'], [S::class, 'vu']);
$ok($_SESSION['geste']['lien'] === null && $_SESSION['geste']['message'] === 'S01 É01 coché.', 'P10 : rien pour un épisode de série');
$_SESSION['geste'] = null;
foreach (['visionnages', 'suivis', 'suivi_actions'] as $table) {
    Db::run("DELETE FROM $table WHERE membre_id = ?", [$lea]);
}

// ---------------------------------------------------------------- pages : fiche, accueil, recherche
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI'] = '/';
$html = View::capture('suivi/accueil', ['pseudo' => 'lea', 'retour' => '/', 'pourToi' => []] + Suivi::accueil($lea));
$ok(str_contains($html, 'Par quoi tu commences ?') && substr_count($html, 'class="bouton"') === 1 && str_contains($html, '<a class="bouton" href="/bienvenue/">Remplir en 2 minutes</a>')
    && str_contains($html, 'Tes premiers pas') && substr_count($html, 'class="premiers-pas__pas"') === 3 && str_contains($html, 'href="/amis/"'),
    'accueil : compte neuf, « Remplir en 2 minutes » seul bouton plein dans le haut, puis les trois premiers pas (remplir, ami, importer)');
$html = View::capture('suivi/accueil', ['pseudo' => 'lea', 'retour' => '/', 'pourToi' => [], 'premiersPas' => App\Suivi\PremiersPas::accueil($lea), 'sansAmi' => true] + Suivi::accueil($lea));
$ok(App\Suivi\PremiersPas::faits($lea) === ['remplir' => false, 'ami' => false, 'importer' => false] && str_contains($html, '0 sur 3 fait') && !str_contains($html, 'Ajoute un ami pour comparer'),
    'premiers pas : rien de fait ; pas de carte « Ajoute un ami » en double dans « Et aussi »');
Suivi::cocher($lea, $d('film', 500, 'film'));
$html = View::capture('suivi/accueil', ['pseudo' => 'lea', 'retour' => '/', 'pourToi' => []] + Suivi::accueil($lea));
$ok(!str_contains($html, 'Par quoi tu commences ?') && str_contains($html, 'Rien en cours ni à voir') && str_contains($html, 'Ton titre est rangé dans Ma liste') && substr_count($html, 'class="bouton"') === 1 && str_contains($html, 'href="/liste/"'), 'accueil : un film vu, rien en cours ni à voir, jamais l\'état « liste vide »');
$pas = App\Suivi\PremiersPas::accueil($lea);
$html = View::capture('suivi/accueil', ['pseudo' => 'lea', 'retour' => '/', 'pourToi' => [], 'premiersPas' => $pas, 'sansAmi' => true] + Suivi::accueil($lea));
$ok($pas === ['remplir' => false, 'ami' => false, 'importer' => false] && str_contains($html, '0 sur 3 fait') && str_contains($html, '<h3 class="premiers-pas__nom">Remplir ma liste</h3>')
    && str_contains($html, 'href="/ce-soir/">Que regarder ce soir<') && !str_contains($html, 'avec tes amis') && !str_contains($html, 'Ton récap'),
    'premiers pas : un seul titre (celui gardé du visiteur) ne remplit pas la liste ; sans ami ni historique, lien vers Ce soir gardé (sans « avec tes amis »), pas de récap');
foreach ([501, 502, 503, 504] as $i) {
    Db::run('INSERT INTO suivis (membre_id, media, tmdb_id, statut, maj_le) VALUES (?, ?, ?, ?, ?)', [$lea, 'film', $i, 'a_voir', now()]);
}
$pas = App\Suivi\PremiersPas::accueil($lea);
$html = View::capture('suivi/accueil', ['pseudo' => 'lea', 'retour' => '/', 'pourToi' => [], 'premiersPas' => $pas, 'sansAmi' => false] + Suivi::accueil($lea));
$ok($pas === ['remplir' => true, 'ami' => false, 'importer' => false] && str_contains($html, '1 sur 3 fait') && substr_count($html, 'premiers-pas__pas--fait') === 1,
    'premiers pas : remplir coché à ' . App\Suivi\PremiersPas::TITRES . ' titres suivis, ami et importer restent à faire');
Db::run('DELETE FROM suivis WHERE membre_id = ? AND tmdb_id IN (501, 502, 503, 504)', [$lea]);
App\Social\Amis::demander($lea, 'alex');
$ok(App\Suivi\PremiersPas::faits($lea)['ami'], 'premiers pas : « Ajouter un ami » coché dès la demande envoyée');
Db::run('DELETE FROM amities');
Db::run('UPDATE membres SET cree_le = ? WHERE id = ?', [date('Y-m-d H:i:s', time() - 40 * 86400), $lea]);
$ok(App\Suivi\PremiersPas::accueil($lea) === null, 'premiers pas : plus montrés après 30 jours à un compte qui suit déjà des titres');
$html = View::capture('suivi/accueil', ['pseudo' => 'lea', 'retour' => '/', 'pourToi' => [], 'premiersPas' => null, 'sansAmi' => true] + Suivi::accueil($lea));
$ok(str_contains($html, '<a class="raccourci" href="/amis/"><span class="raccourci__titre">Amis</span><span class="raccourci__texte">Ajoute un ami pour comparer vos goûts.</span>'), 'Et aussi : carte « Ajoute un ami » tant que le membre n\'a pas d\'ami');
Db::run('UPDATE membres SET cree_le = ? WHERE id = ?', [now(), $lea]);
foreach (['visionnages', 'suivis'] as $table) {
    Db::run("DELETE FROM $table WHERE membre_id = ? AND media = 'film' AND tmdb_id = 500", [$lea]);
}
Suivi::cocher($lea, $d('serie', 100, 'episode', 1, 1));
$html = View::capture('suivi/accueil', ['pseudo' => 'lea', 'retour' => '/', 'pourToi' => []] + Suivi::accueil($lea));
$haut = (string) strstr((string) strstr($html, '<div class="heros-reprendre"'), '</div>', true);
$ok(str_contains($haut, 'La Série') && str_contains($haut, 'S01 É02') && str_contains($haut, 'name="portee" value="episode"') && str_contains($haut, 'name="episode" value="2"') && str_contains($haut, 'class="bouton-vu heros-reprendre__vu"') && !str_contains($html, 'heros--court'),
    'accueil : série en cours, épisode suivant et son bouton « Vu » dans le haut plein cadre, l\'image en grand (refonte des parcours, C)');
$ok(!str_contains($html, '<h2 id="t-reprendre">À cocher</h2>') && !str_contains($html, 'Rien en cours'), 'accueil : une seule série en cours, pas répétée dans « À cocher », jamais « Rien en cours »');
$ok(str_contains($haut, "reste\u{00A0}2\u{00A0}h\u{00A0}30"), 'accueil : temps restant à côté de la série en cours');
$ok(!str_contains($html, 'Tout voir<span class="sr"> : séries en cours'), 'accueil : pas de « Tout voir » quand toutes les séries en cours sont montrées');

$_SERVER['REQUEST_URI'] = '/serie/100/';
[$html] = $appeler(static fn () => O::serie('100'));
$ok(str_contains($html, '<span class="sr">Épisode 1 : </span>Le début</p>') && !str_contains((string) strstr((string) strstr($html, '<ol class="episodes'), '</ol>', true), 'Titre caché')
    && preg_match('#<details class="episode__cache"><summary><span class="episode__afficher"><svg.*?</svg><span class="episode__mot">Afficher</span><span class="sr"> le résumé de l\'épisode 2</span></span><span class="episode__masquer"><svg.*?</svg><span class="sr">Masquer le résumé de l\'épisode 2</span></span></summary></details>\s*</div>\s*<div class="episode__corps">\s*<p class="episode__ligne">(?:(?!</p>).)*</p>\s*<p class="episode__titre"><span class="sr">Épisode 2 : </span>Le secret</p>\s*<p class="episode__resume-cache">Résumé caché</p>\s*<p class="episode__resume episode__resume--cache">Révélation\.</p>#us', $html) === 1
    && preg_match('#<details class="episode__plus"><summary>Résumé<span class="sr"> de l\'épisode 1</span></summary><p class="episode__resume">Tout commence\.</p></details>#u', $html) === 1,
    'fiche : titres visibles, vus ou non ; résumé d\'un épisode non vu caché derrière « Afficher » (anti-spoiler), celui d\'un épisode vu derrière « Résumé »');
App\Membre\Preferences::enregistrer($lea, ['spoilers' => true]);
[$montre] = $appeler(static fn () => O::serie('100'));
App\Membre\Preferences::enregistrer($lea, []);
$ok(!str_contains($montre, 'episode__cache') && !str_contains($montre, 'Résumé caché') && preg_match('#<span class="sr">Épisode 2 : </span>Le secret</p>\s*<p class="episode__resume">Révélation\.</p>#u', $montre) === 1,
    'fiche : réglage « Cacher les spoilers » décoché, résumé d\'un épisode non vu montré directement, sans pastille ni « Résumé caché »');
$ok(str_contains($html, 'id="t-suivi"') && str_contains($html, 'class="bouton-vu bouton-vu--grand"') && str_contains($html, 'Épisode 1 vu. Le revoir ou le décocher'), 'fiche : panneau « Ton suivi » rempli, coches des épisodes');
$ok(substr_count($html, 'data-suivi-champ="titre" data-suivi-oeuvre="serie:100">Le secret<') === 2 && !str_contains($html, 'Titre caché'),
    'fiche : « Ton suivi » et la barre du prochain épisode écrivent le titre de l\'épisode suivant, même jamais vu');
$ok(!str_contains($html, 'statut-choix__bouton--vu') && str_contains($html, 'statut-choix__bouton--pause') && str_contains($html, 'Tout cocher la série'),
    'fiche : un seul « Vu » dans « Ton suivi » (pastille de statut « Vu » montrée seulement quand c\'est le statut actuel ; « Tout cocher la série » la remplace)');
$ok(str_contains($html, 'class="prochain-barre"') && str_contains($html, 'Tout cocher la saison 1'), 'fiche : barre « Prochain épisode » et « Tout cocher la saison »');
$ok(strpos($html, 'Saison 2') < strpos($html, 'Épisodes spéciaux'), 'fiche : épisodes spéciaux après les saisons numérotées');
$ok(str_contains($html, '<title>La Série · Kinzo</title>'), 'titre d\'onglet : « · Kinzo » à la fin');

$_GET = ['q' => 'serie'];
$_SERVER['REQUEST_URI'] = '/recherche/?q=serie';
[$html] = $appeler(static fn () => O::recherche());
$ok(str_contains($html, 'data-suivi-libelle="serie:100">En cours</span>') && str_contains($html, 'name="retour" value="/recherche/?q=serie"'), 'recherche : état « En cours » écrit dans le résultat, retour à la même recherche');
$ok(preg_match('#Ajouter à Ma liste<span class="sr"> : Le Film \(film(, \d{4})?\), dans À voir</span>#', $html) === 1 && str_contains($html, 'name="portee" value="film"'), 'recherche : « Vu » et « Ajouter à Ma liste » (libellé explicite) sur un film absent de la liste');
$ok(preg_match('#<a class="bouton-secondaire bouton-dans-liste" id="dans-liste-film-500" href="/liste/\?statut=a_voir" data-suivi-dans-liste="film:500" hidden>#', $html) === 1
    && preg_match('#<a class="bouton-secondaire bouton-dans-liste" id="dans-liste-serie-100" href="/liste/\?statut=en_cours" data-suivi-dans-liste="serie:100">#', $html) === 1,
    'recherche : « Dans Ma liste » caché avant l\'ajout (suivi.js le montre), montré pour un titre de la liste, vers l\'onglet de son statut');
$ok(preg_match('#<form class="resultat__tout-vu" method="post" action="/suivi/vu/" data-suivi data-suivi-confirmer="Tout cocher La Série \?" data-suivi-si-complet>.*?name="id" value="100">\s*<input type="hidden" name="portee" value="serie">#s', $html) === 1,
    'recherche : « Tout vu » sur une série pas finie (portée série, question avant, caché quand elle est finie)');
$lignes = Suivi::lignes($alex, [['media' => 'film', 'tmdb_id' => 500], ['media' => 'serie', 'tmdb_id' => 100]]);
$ok(Suivi::libelle($lignes['film:500'] ?? null) === 'Vu 3×' && Suivi::libelle($lignes['serie:100'] ?? null) === 'En cours', 'recherche : « Vu 3× » pour un film revu');
$ok(preg_match('#<form class="resultat__ajout"[^>]* data-suivi-si-absent>#', $html) === 1, 'recherche : « Ajouter » marqué pour être retiré après une action sur le titre (suivi.js)');

// ---------------------------------------------------------------- zones relues après une action sans rechargement (zones.js)
$_SERVER['REQUEST_METHOD'] = 'GET';
$_GET = [];
$_SERVER['REQUEST_URI'] = '/film/500/';
[$html] = $appeler(static fn () => O::film('500'));
$ok(preg_match('#<div data-zone="haut" data-suivi-script="[^"]*/suivi\.js\?v=\w+" data-zones-script="[^"]*/zones\.js\?v=\w+">#', $html) === 1 && str_contains($html, 'data-zone="avis"') && !preg_match('#<script src="[^"]*(?:zones|suivi)\.js#', $html),
    'fiche film : zones du haut et des avis ; pour un membre, suivi.js et zones.js demandés au premier geste (site.js), jamais avec la page');
$_SERVER['REQUEST_URI'] = '/serie/100/';
[$html] = $appeler(static fn () => O::serie('100'));
$ok(str_contains($html, '<div data-zone="haut" data-suivi-script="') && str_contains($html, 'data-zone="episodes"') && str_contains($html, 'data-zone="prochain"') && substr_count($html, 'data-zone="haut"') === 1,
    'fiche série : zones du haut, des épisodes et de la barre du prochain épisode, chacune une fois');
$_SERVER['REQUEST_URI'] = '/serie/100/saison/1/';
[$html] = $appeler(static fn () => O::saison('100', '1'));
$ok(str_contains($html, 'data-zone="progression"') && str_contains($html, 'data-zone="episodes"') && str_contains($html, 'data-zone="avis"'), 'page de saison : zones de la progression, des épisodes et des avis');
$_SERVER['REQUEST_METHOD'] = 'POST';

// ---------------------------------------------------------------- « Tu l'as revu ? » sans session : retour gardé
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI'] = '/suivi/revu/?media=film&id=500&portee=film&retour=%2Ffilm%2F500%2F';
$session = $_SESSION;
$_SESSION = [];
[, $e] = $appeler([S::class, 'revu']);
$ok($e !== null && $e->status === 303 && $e->location === '/compte/connexion/?retour=' . rawurlencode($_SERVER['REQUEST_URI']), 'revu sans session : connexion puis retour sur la question');
$_SERVER['REQUEST_URI'] = '//autre.exemple/suivi/revu/';
[, $e] = $appeler([S::class, 'revu']);
$ok($e !== null && $e->location === '/compte/connexion/', 'revu sans session : adresse non locale, aucun retour');
$_SESSION = $session;
$_SERVER['REQUEST_METHOD'] = 'POST';

// ---------------------------------------------------------------- vu toujours dans Ma liste (retour de l'humain du 2026-12-08)
// Toute coche d'un titre absent de la liste (film, épisode, saison, série entière, statut « Vu ») le fait entrer dans Ma
// liste, sur l'onglet de son statut : Vu, ou En cours pour une série vue en partie. Recherche, accueil, fiches, défis et
// import passent tous par Suivi::cocher ou Suivi::changerStatut.
foreach (['sam', 'tom'] as $pseudo) {
    Db::insert('INSERT INTO membres (email, pseudo, age_confirme_le, password_hash, confirme_le, cree_le) VALUES (?, ?, ?, ?, ?, ?)',
        [$pseudo . '@exemple.org', $pseudo, now(), password_hash($mdp, PASSWORD_ARGON2ID), now(), now()]);
}
$sam = (int) Db::run('SELECT id FROM membres WHERE pseudo = ?', ['sam'])->fetchColumn();
$tom = (int) Db::run('SELECT id FROM membres WHERE pseudo = ?', ['tom'])->fetchColumn();
$dansOnglet = static fn (int $m, string $statut, string $media, int $id): bool => in_array($media . ':' . $id,
    array_map(static fn (array $t): string => $t['media'] . ':' . $t['tmdb'], App\Suivi\Liste::lire($m, $statut, 'tout', null, true)['titres']), true);
Suivi::cocher($sam, $d('film', 500, 'film'));
$ok($dansOnglet($sam, 'vu', 'film', 500), 'vu dans Ma liste : film coché « Vu » hors de la liste, onglet Vu');
Suivi::cocher($sam, $d('serie', 100, 'episode', 1, 1));
$ok($dansOnglet($sam, 'en_cours', 'serie', 100), 'vu dans Ma liste : un épisode coché hors de la liste, série dans En cours');
Suivi::cocher($sam, $d('serie', 300, 'serie'));
$ok($dansOnglet($sam, 'vu', 'serie', 300), 'vu dans Ma liste : « Tout vu » hors de la liste (épisodes diffusés), série dans Vu');
Suivi::cocher($tom, $d('serie', 100, 'saison', 1));
$ok($dansOnglet($tom, 'en_cours', 'serie', 100), 'vu dans Ma liste : saison cochée hors de la liste, série dans En cours');
Suivi::changerStatut($tom, 'serie', 300, 'vu', $cle());
Suivi::changerStatut($tom, 'film', 500, 'vu', $cle());
$ok($dansOnglet($tom, 'vu', 'serie', 300) && $dansOnglet($tom, 'vu', 'film', 500), 'vu dans Ma liste : statut « Vu » choisi hors de la liste, film et série dans Vu');
$orphelins = (int) Db::run('SELECT COUNT(*) FROM visionnages v WHERE v.membre_id IN (?, ?) AND NOT EXISTS (SELECT 1 FROM suivis s WHERE s.membre_id = v.membre_id AND s.media = v.media AND s.tmdb_id = v.tmdb_id)', [$sam, $tom])->fetchColumn();
$ok($orphelins === 0, 'vu dans Ma liste : aucun visionnage sans son titre dans la liste');

// ---------------------------------------------------------------- export et purge
$export = Suivi::exporter($alex);
$ok(count($export['visionnages']) === $nbVus($alex) && count($export['suivis']) === 3, 'export : suivis et visionnages du membre');
Db::run('UPDATE suivi_actions SET cree_le = ?', [date('Y-m-d H:i:s', time() - 2 * 86400)]);
$avant = $nbVus($alex);
$ok(Suivi::purger() > 0 && (int) Db::run('SELECT COUNT(*) FROM suivi_actions')->fetchColumn() === 0 && $nbVus($alex) === $avant, 'purge : actions de plus d\'un jour supprimées, visionnages gardés');
Db::run('DELETE FROM membres WHERE id = ?', [$alex]);
$ok($nbVus($alex) === 0 && Suivi::ligne($alex, 'serie', 100) === null, 'compte supprimé : son suivi part avec lui');

// ---------------------------------------------------------------- geste d'un visiteur gardé : recherche et cases d'épisodes (question H)
$ok(GesteAttente::depuis('episode-1-3', '/serie/100/saison/1/') === ['geste' => 'episode', 'media' => 'serie', 'tmdb' => 100, 'retour' => '/serie/100/saison/1/', 'saison' => 1, 'episode' => 3]
    && GesteAttente::valeur(GesteAttente::depuis('episode-1-3', '/serie/100/')) === 'episode-1-3' && GesteAttente::depuis('vu', '/serie/100/saison/2/')['geste'] === 'ajout',
    'geste : un épisode gardé depuis la fiche ou la page de sa saison');
$ok(GesteAttente::depuis('episode-1-3', '/film/500/') === null && GesteAttente::depuis('vu', '/film/500/saison/1/') === null && GesteAttente::depuis('episode-1-0', '/serie/100/') === null
    && GesteAttente::depuis('episode-1-3-4', '/serie/100/') === null && GesteAttente::depuis('episode-x-3', '/serie/100/') === null,
    'geste : épisode d\'un film, saison d\'un film, épisode 0 ou mal écrit refusés');
MembreAuth::deconnexion();
$_SERVER['REQUEST_METHOD'] = 'GET';
$_GET = ['q' => 'serie'];
$_SERVER['REQUEST_URI'] = '/recherche/?q=serie';
[$html] = $appeler(static fn () => O::recherche());
$ok(str_contains($html, 'href="/compte/inscription/?retour=%2Ffilm%2F500%2F&amp;geste=vu" data-geste-titre="Crée ton compte pour cocher Le Film"')
    && str_contains($html, 'href="/compte/inscription/?retour=%2Fserie%2F100%2F&amp;geste=vu" data-geste-titre="Crée ton compte pour ajouter La Série"')
    && str_contains($html, 'href="/compte/inscription/?retour=%2Ffilm%2F500%2F&amp;geste=ajout" data-geste-titre="Crée ton compte pour ajouter Le Film"'),
    'recherche, visiteur : Vu, Tout vu (rangé en Ajouter) et Ajouter mènent à la création de compte qui garde le geste, fait sur la fiche du résultat');
[$json] = $appeler(static fn () => O::rechercheJson());
$film = array_values(array_filter((array) (json_decode($json, true)['resultats'] ?? []), static fn (array $r): bool => $r['media'] === 'film'))[0] ?? [];
$ok(($film['gestes']['vu']['href'] ?? '') === '/compte/inscription/?retour=%2Ffilm%2F500%2F&geste=vu' && str_starts_with((string) ($film['gestes']['vu']['annonce'] ?? ''), 'Ton « Vu » sur Le Film')
    && !isset($film['etat']), 'recherche sans rechargement, visiteur : lien, titre et phrase du geste dans le JSON, aucune donnée de membre');
$_GET = [];
$_SERVER['REQUEST_URI'] = '/serie/100/saison/1/';
[$html] = $appeler(static fn () => O::saison('100', '1'));
$ok(str_contains($html, '<a class="case" href="/compte/inscription/?retour=%2Fserie%2F100%2Fsaison%2F1%2F&amp;geste=episode-1-3" data-geste-titre="Crée ton compte pour cocher S01 É03 de La Série" data-geste-annonce="Ton « Vu » sur S01 É03 de La Série sera fait dès que tu auras confirmé ton adresse." aria-label="Marquer l\'épisode 3 comme vu : crée ton compte">'),
    'page de saison, visiteur : chaque case garde son épisode');
$_SERVER['REQUEST_URI'] = '/serie/100/';
[$html] = $appeler(static fn () => O::serie('100'));
$ok(preg_match('#<a class="case" href="/compte/inscription/\?retour=%2Fserie%2F100%2F&amp;geste=episode-[0-9]+-1" data-geste-titre="Crée ton compte pour cocher S0[0-9] É01 de La Série"#', $html) === 1,
    'fiche d\'une série, visiteur : les cases d\'épisodes gardent leur épisode');
$_GET = ['retour' => '/serie/100/saison/1/', 'geste' => 'episode-1-3'];
$_SERVER['REQUEST_URI'] = '/compte/inscription/';
[$html] = $appeler(static fn () => App\Membre\MembreController::inscription());
$ok(str_contains($html, '<input type="hidden" name="geste" value="episode-1-3">') && str_contains($html, 'Ton « Vu » sur S01 É03 de La Série sera fait'), 'page Créer ton compte (sans JavaScript) : épisode gardé dans le formulaire');
$_GET = [];
Db::insert('INSERT INTO membres (email, pseudo, age_confirme_le, password_hash, confirme_le, cree_le) VALUES (?, ?, ?, ?, ?, ?)', ['neo@exemple.org', 'neo', now(), password_hash($mdp, PASSWORD_ARGON2ID), now(), now()]);
$neo = (int) Db::run('SELECT id FROM membres WHERE pseudo = ?', ['neo'])->fetchColumn();
GesteAttente::garder('episode-1-3', '/serie/100/saison/1/');
$ok((GesteAttente::attente()['episode'] ?? null) === 3, 'inscription envoyée : l\'épisode gardé dans la session');
$_SESSION['geste'] = null;
$ok(GesteAttente::appliquer($neo) === '/serie/100/saison/1/' && (int) Db::run('SELECT COUNT(*) FROM visionnages WHERE membre_id = ? AND tmdb_id = 100 AND saison = 1 AND episode = 3', [$neo])->fetchColumn() === 1
    && ($_SESSION['geste']['message'] ?? '') === 'C\'est noté : S01 É03 de La Série est coché.' && Suivi::ligne($neo, 'serie', 100)['statut'] === 'en_cours',
    'confirmation : l\'épisode est coché, retour sur la page de sa saison, « C\'est noté : S01 É03 de La Série est coché. », série dans En cours');
$_SERVER['REQUEST_METHOD'] = 'POST';

// ---------------------------------------------------------------- retirer un visionnage à tout moment (retour du 2026-12-09)
Db::insert('INSERT INTO membres (email, pseudo, age_confirme_le, password_hash, confirme_le, cree_le) VALUES (?, ?, ?, ?, ?, ?)', ['zoe@exemple.org', 'zoe', now(), password_hash($mdp, PASSWORD_ARGON2ID), now(), now()]);
$zoe = (int) Db::run('SELECT id FROM membres WHERE pseudo = ?', ['zoe'])->fetchColumn();
$etatFilm = static fn (): array => Suivi::etatFilm($zoe, Catalogue::film(500));
Suivi::cocher($zoe, $d('film', 500, 'film') + ['le' => '2025-03-01']);
Suivi::cocher($zoe, $d('film', 500, 'film', null, null, true) + ['le' => '2026-11-20']);
$r = Suivi::cocher($zoe, $d('film', 500, 'film'));
$ok($r['etat'] === 'confirmer' && $r['retirer'] === 'Retirer le dernier visionnage', 'film vu deux fois, recoché : « Tu l\'as revu ? » propose aussi de retirer le dernier visionnage');
$r = Suivi::retirer($zoe, $d('film', 500, 'film'));
$f = $etatFilm();
$ok($r['etat'] === 'ok' && $f['fois'] === 1 && $f['statut'] === 'vu' && $f['libelle'] === 'Vu' && substr($f['dates'][0], 0, 10) === '2025-03-01' && $r['message'] === 'Le Film : visionnage du ' . App\Oeuvres\Format::date('2026-11-20') . ' retiré (vu 1 fois).',
    'film revu : « Retirer » enlève le dernier visionnage (le plus récent), « Vu » reste avec le premier');
$a = Suivi::annuler($zoe, (string) $r['jeton']);
$f = $etatFilm();
$ok($a['etat'] === 'ok' && $f['fois'] === 2 && $f['libelle'] === 'Vu 2×' && substr($f['dates'][0], 0, 10) === '2026-11-20', '« Annuler » d\'un retrait : le visionnage revient à sa date, « Vu 2× »');
Suivi::retirer($zoe, $d('film', 500, 'film'));
$r = Suivi::retirer($zoe, $d('film', 500, 'film'));
$f = $etatFilm();
$ok($r['etat'] === 'ok' && $f['fois'] === 0 && $f['statut'] === 'a_voir' && $f['libelle'] === 'À voir' && $r['message'] === 'Le Film : visionnage retiré, de retour dans « À voir ».', 'film : dernier visionnage retiré, le film repasse dans « À voir » (reste dans Ma liste)');
$ok(Suivi::retirer($zoe, $d('film', 500, 'film'))['etat'] === 'refuse', 'film : rien à retirer, refusé');
$ok(Suivi::retirer($zoe, $d('film', 501, 'film'))['etat'] !== 'ok', 'film hors de la liste : rien n\'est retiré');
$k = $cle();
Suivi::cocher($zoe, $d('film', 500, 'film'));
$ok(Suivi::retirer($zoe, $d('film', 500, 'film', null, null, false, $k))['etat'] === 'ok' && Suivi::retirer($zoe, $d('film', 500, 'film', null, null, false, $k))['etat'] === 'deja', 'retrait : double envoi de la même clé, un seul effet');
// Série : épisode, saison, série entière, passage revu.
$etatZoe = static fn (): array => Suivi::etatSerie($zoe, $serie());
Suivi::cocher($zoe, $d('serie', 100, 'saison', 1));
$r = Suivi::cocher($zoe, $d('serie', 100, 'episode', 1, 2));
$ok($r['etat'] === 'confirmer' && $r['retirer'] === 'Pas vu, le décocher', 'épisode déjà coché, recoché : « Pas vu, le décocher » proposé avec « Tu l\'as revu ? »');
$minutes = static fn (): int => array_sum(array_column(array_filter(App\Suivi\Durees::visionnages($zoe), static fn (array $v): bool => $v['tmdb_id'] === 100), 'duree'));
$avantMinutes = $minutes();
$r = Suivi::retirer($zoe, $d('serie', 100, 'episode', 1, 2));
$e = $etatZoe();
$ok($r['etat'] === 'ok' && $r['message'] === 'S01 É02 décoché.' && !isset($e['vusPassage']['1:2']) && isset($e['vusPassage']['1:1']) && $e['suivant']['code'] === 'S01 É02' && $e['vus'] === 2, 'épisode : « Pas vu » le décoche, progression et épisode suivant suivent');
$ok($avantMinutes - $minutes() === 40, 'épisode retiré : ses 40 minutes quittent les heures et les stats');
Suivi::cocher($zoe, $d('serie', 100, 'serie'));
$e = $etatZoe();
$ok($e['complet'] && $e['statut'] === 'vu' && $e['fois'] === 1, 'série cochée en entier : Vu');
$r = Suivi::retirer($zoe, $d('serie', 100, 'episode', 2, 1));
$e = $etatZoe();
$ok($r['etat'] === 'ok' && !$e['complet'] && $e['statut'] === 'en_cours' && $e['fois'] === 0 && $e['libelle'] === 'En cours', 'série finie, un épisode décoché : de nouveau En cours, plus « Vu »');
$r = Suivi::retirer($zoe, $d('serie', 100, 'saison', 1));
$e = $etatZoe();
$ok($r['etat'] === 'ok' && $r['message'] === 'Saison 1 décochée (3 épisodes).' && array_filter(array_keys($e['vusPassage']), static fn (string $k): bool => str_starts_with($k, '1:')) === [], 'saison : « Tout décocher la saison 1 » retire ses 3 épisodes');
$ok(Suivi::retirer($zoe, $d('serie', 100, 'saison', 1))['etat'] === 'refuse', 'saison déjà décochée : rien à retirer, refusé');
Suivi::cocher($zoe, $d('serie', 100, 'episode', 2, 1));
Suivi::cocher($zoe, $d('serie', 100, 'episode', 0, 1));
$r = Suivi::retirer($zoe, $d('serie', 100, 'serie'));
$e = $etatZoe();
$ok($r['etat'] === 'ok' && $r['message'] === 'La Série : tout décoché (2 épisodes).' && $e['vusPassage'] === [] && $e['vus'] === 0 && $nbVus($zoe, 100) === 0, 'série : « Tout décocher la série » retire tout le passage, spéciaux compris');
$a = Suivi::annuler($zoe, (string) ($r['jeton'] ?? ''));
$ok($a['etat'] === 'ok' && $nbVus($zoe, 100) === 2 && isset($etatZoe()['vusPassage']['0:1']), '« Annuler » de « Tout décocher la série » : les épisodes reviennent');
Suivi::cocher($zoe, $d('serie', 100, 'serie'));
Suivi::revoir($zoe, 100, $cle());
Suivi::cocher($zoe, $d('serie', 100, 'episode', 1, 1));
$avantPassage = $nbVus($zoe, 100);
$r = Suivi::retirer($zoe, $d('serie', 100, 'serie'));
$e = $etatZoe();
$ok($r['etat'] === 'ok' && $e['passage'] === 1 && $e['statut'] === 'vu' && $e['fois'] === 1 && $e['libelle'] === 'Vu' && $e['complet'] && $nbVus($zoe, 100) === $avantPassage - 1,
    '2e passage décoché en entier : retour au 1er passage, vu en entier, ses visionnages gardés');
// Contrôleur : sans JavaScript, redirection 303, « Annuler » posé à côté de la case de l'épisode.
$ok(MembreAuth::connexion('zoe@exemple.org', $mdp) === 'ok', 'compte zoe connecté');
Suivi::revoir($zoe, 100, $cle());
Suivi::cocher($zoe, $d('serie', 100, 'episode', 1, 1));
$_SERVER['REQUEST_METHOD'] = 'POST';
[, $e] = $poster(['media' => 'serie', 'id' => '100', 'portee' => 'episode', 'saison' => '1', 'episode' => '1', 'retour' => '/serie/100/', 'le' => '2025-01-01', 'quand' => 'inconnu'], [S::class, 'retirer']);
$g = $_SESSION['geste'] ?? [];
$ok($e !== null && $e->status === 303 && $e->location === '/serie/100/' && ($g['cible'] ?? '') === 'serie:100|retirer:episode:1:1|0|' && $g['message'] === 'S01 É01 décoché.' && !isset($etatZoe()['vusPassage']['1:1']),
    'POST /suivi/retirer/ : épisode décoché (jour et « Vu quand ? » d\'un formulaire de coche ignorés), 303 vers la page, geste gardé');
$html = $page();
$ok(preg_match('#data-episode="1:1">\s*<form class="episode__coche".*?</form>\s*<form class="geste" method="post" action="/suivi/annuler/" data-geste>.*?S01 É01 décoché\.#s', $html) === 1, 'page suivante : « S01 É01 décoché. Annuler » sur la ligne de l\'épisode');
[, $e] = $poster(['media' => 'serie', 'id' => '100', 'portee' => 'episode', 'saison' => '1', 'episode' => 'x', 'retour' => '/serie/100/'], [S::class, 'retirer']);
$ok($e !== null && $e->status === 400, 'POST /suivi/retirer/ : demande invalide, 400');
[, $e] = $poster(['media' => 'serie', 'id' => '100', 'portee' => 'episode', 'saison' => '1', 'episode' => '1', 'retour' => '/serie/100/', '_csrf' => ''], [S::class, 'retirer']);
$ok($e !== null && $e->status === 403, 'POST /suivi/retirer/ : sans jeton CSRF, 403');
Suivi::cocher($zoe, $d('serie', 100, 'saison', 1));
$html = $page();
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI'] = '/serie/100/saison/1/';
[$saison1] = $appeler(static fn () => O::saison('100', '1'));
$ok(str_contains($html, '<details class="suivi-retirer" id="retirer-100" data-fenetre-titre="Tout décocher la série ?">') && str_contains($html, '3 épisodes cochés repassent en pas vus')
    && str_contains($html, '<dialog class="fenetre fenetre--formulaire" id="fenetre-avis"') && !str_contains($html, 'id="retirer-100-2"')
    && str_contains($saison1, '<details class="suivi-retirer" id="retirer-100-1" data-fenetre-titre="Tout décocher la saison 1 ?">') && str_contains($saison1, 'name="portee" value="saison">'),
    'fiche : « Tout décocher la série », page de la saison : « Tout décocher la saison 1 », volets de confirmation ouverts dans la fenêtre commune (rien pour une saison sans coche)');
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI'] = '/film/500/';
Suivi::cocher($zoe, $d('film', 500, 'film', null, null, true));
[$html] = $appeler(static fn () => O::film('500'));
$ok(str_contains($html, '<button class="lien suivi-retirer__ouvrir" type="submit">Pas vu ? Retirer ce visionnage<span class="sr"> : Le Film, vu le '), 'fiche film vu une fois : « Pas vu ? Retirer ce visionnage » dans « Ton suivi »');
Suivi::cocher($zoe, $d('film', 500, 'film', null, null, true));
[$html] = $appeler(static fn () => O::film('500'));
$ok(preg_match('#<form class="suivi-retirer-film" method="post" action="/suivi/retirer/" data-suivi>.*?<button class="lien suivi-retirer__ouvrir" type="submit">Retirer le dernier visionnage<span class="sr"> : Le Film, vu le #s', $html) === 1,
    'fiche film vu deux fois : « Retirer le dernier visionnage » dans « Ton suivi »');
$_GET = ['media' => 'serie', 'id' => '100', 'portee' => 'episode', 'saison' => '1', 'episode' => '2', 'retour' => '/serie/100/'];
[$html] = $appeler([S::class, 'revu']);
$ok(str_contains($html, '<form class="suivi-revu__actions" method="post" action="/suivi/retirer/">') && str_contains($html, '>Pas vu, le décocher</button>') && str_contains($html, '>Ne rien changer</a>'), 'sans JavaScript, « Tu l\'as revu ? » : « Pas vu, le décocher » en second formulaire');
$_GET = [];
$_SERVER['REQUEST_METHOD'] = 'POST';

// ---------------------------------------------------------------- nettoyage
set_error_handler(static fn (): bool => true);
foreach (glob($base . '*') ?: [] as $f) {
    unlink($f);
}
restore_error_handler();
ob_end_flush();
fwrite(STDOUT, ($echecs === 0 ? 'Tous les cas passent.' : "$echecs cas en échec.") . PHP_EOL);
exit($echecs === 0 ? 0 : 1);
