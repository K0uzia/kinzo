<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

/**
 * Tests du contenu des membres (V3) : listes perso (F20), favoris, votes, signalements, modération (DSA art. 16 et 17),
 * Explorer, export et suppression du compte, sur une base SQLite temporaire avec une fausse source TMDB.
 * Chaque droit est vérifié (403, 404) et chaque refus qui pourrait révéler une liste est comparé à celui d'une liste
 * inconnue. php tests/CommunauteTest.php (code de sortie 1 si un cas échoue).
 */

ob_start(); // session et en-têtes en ligne de commande
$base = sys_get_temp_dir() . '/communaute-test-' . bin2hex(random_bytes(4)) . '.sqlite';
$_ENV['APP_ENV'] = 'local';
$_ENV['APP_KEY'] = str_repeat('ef', 32); // clé de test, jamais une vraie clé
$_ENV['APP_URL'] = 'https://site.exemple';
$_ENV['DB_DSN'] = 'sqlite:' . $base;
$_ENV['TMDB_API_READ'] = '';
$_ENV['TMDB_API_KEY'] = '';
require dirname(__DIR__) . '/app/bootstrap.php';

use App\Communaute\Blocs;
use App\Communaute\CommunauteController as C;
use App\Communaute\Favoris;
use App\Communaute\ListesPerso;
use App\Communaute\ListesPersoController as L;
use App\Communaute\Mails;
use App\Communaute\Moderation;
use App\Communaute\ModerationController as M;
use App\Communaute\Objets;
use App\Communaute\Votes;
use App\Core\Csrf;
use App\Core\Db;
use App\Core\FormGuard;
use App\Core\HttpException;
use App\Core\Migrator;
use App\Core\Session;
use App\Membre\MembreAuth;
use App\Oeuvres\Catalogue;
use App\Oeuvres\Source;
use App\Social\Amis;

Migrator::run();
// Routes chargées d'abord : elles branchent l'export et le nettoyage avant suppression du compte.
$router = require dirname(__DIR__) . '/app/routes.php';

/** Trois films (500, 501, 502), une série (100) et un anime (200). */
final class SourceCommunaute implements Source
{
    public function collection(int $id): ?array { return null; }
    public function decouvrir(string $media, array $filtres): array { return ['page' => 1, 'total_pages' => 0, 'results' => []]; }
    public function recherche(string $texte, string $type, int $page): array { return ['page' => 1, 'total_pages' => 0, 'results' => []]; }
    public function tendances(string $media): array { return ['results' => []]; }
    public function recommandations(string $media, int $id): array { return ['results' => []]; }
    public function connus(string $media): array { return ['results' => []]; }
    public function film(int $id): ?array
    {
        return in_array($id, [500, 501, 502], true) ? ['id' => $id, 'title' => 'Film ' . $id, 'release_date' => '2020-01-01', 'runtime' => 100, 'genres' => [['id' => 18, 'name' => 'Drame']], 'original_language' => 'fr'] : null;
    }
    public function serie(int $id): ?array
    {
        if ($id === 200) {
            return ['id' => 200, 'name' => 'Un Anime', 'first_air_date' => '2019-01-01', 'genres' => [['id' => 16, 'name' => 'Animation']], 'original_language' => 'ja', 'episode_run_time' => [24], 'seasons' => [['season_number' => 1, 'episode_count' => 1]]];
        }
        return $id === 100 ? ['id' => 100, 'name' => 'La Série', 'first_air_date' => '2021-01-01', 'genres' => [['id' => 35, 'name' => 'Comédie']], 'original_language' => 'fr', 'episode_run_time' => [30], 'seasons' => [['season_number' => 1, 'episode_count' => 1]]] : null;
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
Catalogue::$source = new SourceCommunaute();
Csrf::$onReject = static function (int $statut, string $message): void {
    throw new HttpException($statut, $message);
};
$_SERVER['HTTP_HOST'] = 'site.exemple';
$_SERVER['HTTP_ORIGIN'] = 'https://site.exemple';
$_SERVER['REMOTE_ADDR'] = '203.0.113.7';

$mdp = 'quatre chats sur le toit';
$ids = [];
foreach (['alex' => 'public', 'lea' => 'amis', 'tom' => 'public', 'nora' => 'prive', 'boss' => 'amis'] as $pseudo => $visibilite) {
    $ids[$pseudo] = Db::insert('INSERT INTO membres (email, pseudo, age_confirme_le, password_hash, confirme_le, cree_le, visibilite) VALUES (?, ?, ?, ?, ?, ?, ?)',
        [$pseudo . '@exemple.org', $pseudo, now(), password_hash($mdp, PASSWORD_ARGON2ID), now(), now(), $visibilite]);
}
['alex' => $alex, 'lea' => $lea, 'tom' => $tom, 'nora' => $nora, 'boss' => $boss] = $ids;
Amis::demander($alex, 'lea');
Amis::repondre($lea, $alex, true);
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
$compter = static fn (string $table): int => (int) Db::run('SELECT COUNT(*) FROM ' . $table)->fetchColumn();
Catalogue::film(500);
Catalogue::film(501);
Catalogue::serie(100);
Catalogue::serie(200);

$ok(Blocs::actif(), 'migration 490 appliquée : blocs actifs');

// ---------------------------------------------------------------- création, slug, validation
$r = ListesPerso::creer($alex, ['nom' => '  Soirées   frissons ', 'description' => "Pour avoir peur.\n\nÀ deux.", 'visibilite' => 'public', 'sur_profil' => '1']);
$publique = $r['liste'];
$ok($r['etat'] === 'ok' && $publique['slug'] === 'soirees-frissons' && $publique['nom'] === 'Soirées frissons' && $publique['visibilite'] === 'public', 'création : nom nettoyé, slug sans accent, visibilité choisie');
$ok(ListesPerso::creer($alex, ['nom' => 'Soirées frissons', 'visibilite' => 'prive'])['liste']['slug'] === 'soirees-frissons-2', 'création : même nom, slug rendu unique chez ce membre');
$ok(ListesPerso::creer($lea, ['nom' => 'Soirées frissons', 'visibilite' => 'prive'])['liste']['slug'] === 'soirees-frissons', 'création : même slug permis chez un autre membre');
$ok(ListesPerso::creer($alex, ['nom' => '   ', 'visibilite' => 'prive'])['erreurs']['nom'] === 'Donne un nom à ta liste.', 'création : nom vide refusé');
$ok(isset(ListesPerso::creer($alex, ['nom' => str_repeat('a', 81)])['erreurs']['nom']), 'création : nom de plus de 80 caractères refusé');
$ok(isset(ListesPerso::creer($alex, ['nom' => 'Ok', 'visibilite' => 'tous'])['erreurs']['visibilite']), 'création : visibilité hors liste blanche refusée');
$ok(isset(ListesPerso::creer($alex, ['nom' => "Pi\u{202E}ege"])['erreurs']['nom']), 'création : caractère de direction refusé');
$ok(ListesPerso::creer($alex, ['nom' => 'Sans choix'])['liste']['visibilite'] === 'prive', 'création : sans choix, liste privée (jamais publique par défaut)');
$ok(ListesPerso::slug('Ça, c\'est « super » !') === 'ca-c-est-super' && ListesPerso::slug('!!!') === 'liste', 'slug : ponctuation retirée, repli « liste »');
$privee = ListesPerso::creer($alex, ['nom' => 'Rien que moi', 'visibilite' => 'prive'])['liste'];
$entreAmis = ListesPerso::creer($alex, ['nom' => 'Entre amis', 'visibilite' => 'amis', 'sur_profil' => '1'])['liste'];
$cachee = ListesPerso::creer($alex, ['nom' => 'Pas sur le profil', 'visibilite' => 'public'])['liste'];

// ---------------------------------------------------------------- titres
$ok(ListesPerso::ajouter($alex, $publique['id'], 'film', 500)['etat'] === 'ok' && ListesPerso::ajouter($alex, $publique['id'], 'serie', 100)['etat'] === 'ok'
    && ListesPerso::ajouter($alex, $publique['id'], 'serie', 200)['etat'] === 'ok', 'titres : film, série et anime ajoutés');
$ok(ListesPerso::ajouter($alex, $publique['id'], 'film', 500)['etat'] === 'deja', 'titres : un titre déjà dans la liste n\'est pas doublé');
$ok(ListesPerso::ajouter($alex, $publique['id'], 'film', 999)['etat'] === 'introuvable', 'titres : titre inconnu de TMDB refusé');
$ok(ListesPerso::ajouter($lea, $publique['id'], 'film', 501)['etat'] === 'introuvable', 'titres : la liste d\'un autre ne reçoit rien');
$ok(array_map(static fn (array $t): string => $t['media'] . $t['tmdb_id'] . '@' . $t['rang'], ListesPerso::titres($publique['id'])) === ['film500@1', 'serie100@2', 'serie200@3'], 'titres : ordre d\'ajout, rangs 1 à 3');
$ok(ListesPerso::deplacer($alex, $publique['id'], 'serie', 200, 'haut') && !ListesPerso::deplacer($alex, $publique['id'], 'film', 500, 'haut') && !ListesPerso::deplacer($lea, $publique['id'], 'film', 500, 'bas'),
    'ranger : monter d\'un cran ; déjà en tête ou liste d\'un autre, refusé');
$ok(array_column(ListesPerso::titres($publique['id']), 'tmdb_id') === [500, 200, 100], 'ranger : ordre libre enregistré');
ListesPerso::ajouter($alex, $publique['id'], 'film', 501);
$ok(ListesPerso::retirer($alex, $publique['id'], 'serie', 200) && array_column(ListesPerso::titres($publique['id']), 'rang') === [1, 2, 3], 'retirer : les rangs suivants remontent, sans trou');
ListesPerso::ajouter($alex, $publique['id'], 'serie', 200);
ListesPerso::ajouter($alex, $entreAmis['id'], 'film', 500);

// ---------------------------------------------------------------- progression du lecteur
Db::run('INSERT INTO suivis (membre_id, media, tmdb_id, statut, passage, fois, maj_le, ajoute_le) VALUES (?, ?, ?, ?, 1, 1, ?, ?)', [$lea, 'film', 500, 'vu', now(), now()]);
Db::run('INSERT INTO suivis (membre_id, media, tmdb_id, statut, passage, fois, maj_le, ajoute_le) VALUES (?, ?, ?, ?, 1, 0, ?, ?)', [$lea, 'serie', 100, 'en_cours', now(), now()]);
$ok(ListesPerso::progressions($lea, [$publique['id']])[$publique['id']] === ['vus' => 1, 'total' => 4], 'progression : film vu compté, série en cours pas encore (règle des Incontournables)');

// ---------------------------------------------------------------- visibilité
$vis = static fn (int $lecteur, array $l): bool => ListesPerso::visible($lecteur, 'alex', $l['slug']) !== null;
$ok($vis($alex, $privee) && !$vis($lea, $privee) && !$vis($tom, $privee), 'privée : son auteur seul, pas même un ami');
$ok($vis($lea, $entreAmis) && !$vis($tom, $entreAmis), 'entre amis : un ami oui, un autre membre non');
$ok($vis($tom, $publique) && $vis($lea, $publique) && $vis($nora, $publique), 'publique : tout membre connecté');
Amis::bloquer($tom, $alex);
$ok(!$vis($tom, $publique) && !$vis($alex, ListesPerso::creer($tom, ['nom' => 'Bloquée', 'visibilite' => 'public'])['liste'] + ['slug' => 'x']), 'blocage : plus rien de visible dans un sens ni dans l\'autre');
Amis::debloquer($tom, $alex);
$ok(ListesPerso::visible($tom, 'alex', '../etc') === null && ListesPerso::visible($tom, 'ALEX', $publique['slug']) === null && ListesPerso::visible($tom, 'alex', 'Soirees-Frissons') === null, 'adresse : slug et pseudo validés à la forme exacte');
$ok(array_column(ListesPerso::duMembre($alex, $tom), 'nom') === ['Soirées frissons'] && count(ListesPerso::duMembre($alex, $alex)) === 6,
    'profil : un autre ne voit que les listes ouvertes et montrées sur le profil ; l\'auteur les voit toutes');

// ---------------------------------------------------------------- pages : connexion, 404 identique
$get('/@alex/listes/soirees-frissons/');
[, $e] = $appeler([L::class, 'liste'], 'alex', 'soirees-frissons');
$ok($e !== null && $e->status === 303 && str_starts_with((string) $e->location, '/compte/connexion/'), 'page d\'une liste sans session : renvoi vers la connexion');
foreach ([[C::class, 'favoris'], [C::class, 'explorer']] as $page) {
    $get('/x/');
    [, $e] = $appeler($page);
    $ok($e !== null && $e->status === 303 && str_starts_with((string) $e->location, '/compte/connexion/'), 'page ' . $page[1] . ' sans session : renvoi vers la connexion');
}
$ok($connecter('tom'), 'compte tom connecté');
$reponses = [];
foreach (['inconnue', $privee['slug'], $entreAmis['slug'], 'Soirees-frissons', 'soirees-frissons%2F..'] as $slug) {
    $get('/@alex/listes/' . $slug . '/');
    [, $e] = $appeler([L::class, 'liste'], 'alex', $slug);
    $reponses[] = $e !== null ? $e->status . ' ' . $e->getMessage() : 'affichée';
}
$get('/@personne/listes/x/');
[, $e] = $appeler([L::class, 'liste'], 'personne', 'x');
$reponses[] = $e->status . ' ' . $e->getMessage();
$ok(array_unique($reponses) === ['404 ' . ListesPerso::INTROUVABLE], 'liste inconnue, privée, entre amis, majuscules, chemin piégé, pseudo inconnu : même 404, même phrase');
$get('/@alex/listes/soirees-frissons/');
[$html, $e] = $appeler([L::class, 'liste'], 'alex', 'soirees-frissons');
$ok($e === null && str_contains($html, 'Soirées frissons') && str_contains($html, 'action="/suivi/vote/"') && str_contains($html, 'action="/suivi/signaler/"') && !str_contains($html, '/suivi/listes/modifier/'),
    'liste publique d\'un autre : vote et signalement, aucune gestion');
$ok(str_contains($html, '<details class="signaler__volet" data-fenetre-titre="Signaler cette liste">') && substr_count($html, '<dialog class="fenetre fenetre--formulaire" id="fenetre-avis"') === 1
    && str_contains($html, 'avis-fenetre.js') && str_contains($html, 'data-avis-fenetre-annonce'),
    'liste d\'un autre : « Signaler » en fenêtre avec JavaScript (volet titré), une seule fenêtre posée par le gabarit');
$ok(str_contains($html, 'Pour avoir peur.') && !str_contains($html, '<script>alert'), 'liste : description affichée, échappée');

// ---------------------------------------------------------------- CSRF et droits des envois
$post(['liste' => (string) $publique['id'], 'nom' => 'Volée', 'visibilite' => 'prive'], false);
[, $e] = $appeler([L::class, 'modifier']);
$ok($e !== null && $e->status === 403 && $e->getMessage() === Csrf::REFUS, 'CSRF : envoi sans jeton, 403 générique');
$post(['liste' => (string) $publique['id'], 'nom' => 'Volée', 'visibilite' => 'prive']);
[, $e] = $appeler([L::class, 'modifier']);
$ok($e !== null && $e->status === 404 && ListesPerso::parId($publique['id'])['nom'] === 'Soirées frissons', 'modifier la liste d\'un autre : 404, rien ne change');
foreach (['supprimer' => [], 'ajouter' => ['media' => 'film', 'tmdb' => '502'], 'retirer' => ['media' => 'film', 'tmdb' => '500'], 'deplacer' => ['media' => 'film', 'tmdb' => '500', 'sens' => 'bas']] as $action => $champs) {
    $post(['liste' => (string) $publique['id']] + $champs);
    [, $e] = $appeler([L::class, $action]);
    $ok($e !== null && $e->status === 404, $action . ' sur la liste d\'un autre : 404');
}
$ok(count(ListesPerso::titres($publique['id'])) === 4, 'droits : la liste d\'alex n\'a pas bougé');
$_SERVER['HTTP_ORIGIN'] = 'https://autre.exemple';
$post(['sorte' => 'liste', 'id' => (string) $publique['id'], 'etat' => '1', 'retour' => '/']);
[, $e] = $appeler([C::class, 'favori']);
$ok($e !== null && $e->status === 403, 'origine d\'un autre site : 403');
$_SERVER['HTTP_ORIGIN'] = 'https://site.exemple';

// ---------------------------------------------------------------- favoris
$post(['sorte' => 'liste', 'id' => (string) $publique['id'], 'etat' => '1', 'retour' => '/@alex/listes/soirees-frissons/']);
[, $e] = $appeler([C::class, 'favori']);
$ok($e !== null && $e->status === 303 && $e->location === '/@alex/listes/soirees-frissons/' && Favoris::est($tom, 'liste', $publique['id']), 'favori : posé, retour sur la page');
$ok(Favoris::basculer($tom, 'liste', $publique['id'], true)['etat'] === 'ok' && (int) Db::run('SELECT COUNT(*) FROM favoris WHERE membre_id = ?', [$tom])->fetchColumn() === 1, 'favori : un seul par objet');
$ok(Favoris::basculer($tom, 'liste', $privee['id'], true)['etat'] === 'introuvable' && Favoris::basculer($tom, 'film', 777, true)['etat'] === 'introuvable', 'favori : liste invisible ou titre inconnu refusés');
$post(['sorte' => 'membre', 'id' => '1', 'etat' => '1']);
[, $e] = $appeler([C::class, 'favori']);
$ok($e !== null && $e->status === 400, 'favori : sorte hors liste blanche, 400');
Favoris::basculer($tom, 'film', 500, true);
Favoris::basculer($tom, 'serie', 200, true);
Favoris::basculer($tom, 'serie', 100, true);
$g = Favoris::groupes($tom, $tom);
$ok(array_keys($g) === ['film', 'serie', 'anime', 'liste'] && $g['anime'][0]['nom'] === 'Un Anime', 'favoris : rangés par sorte, anime à part');
$ok(Blocs::message('favori-liste-' . $publique['id']) !== null, 'favori : phrase gardée pour le bloc du cœur');
ListesPerso::modifier($alex, $publique['id'], ['nom' => 'Soirées frissons', 'visibilite' => 'amis', 'sur_profil' => '1']);
$ok(!isset(Favoris::groupes($tom, $tom)['liste']) && Favoris::est($tom, 'liste', $publique['id']), 'favoris : liste devenue invisible, plus montrée mais pas effacée');
ListesPerso::modifier($alex, $publique['id'], ['nom' => 'Soirées frissons', 'description' => "Pour avoir peur.\n\nÀ deux.", 'visibilite' => 'public', 'sur_profil' => '1']);
$ok(Favoris::basculer($tom, 'serie', 100, false)['etat'] === 'ok' && !Favoris::est($tom, 'serie', 100), 'favori : retiré');

// ---------------------------------------------------------------- votes
$ok(Votes::voter($tom, 'liste', $publique['id'], 1)['etat'] === 'ok' && Votes::voter($lea, 'liste', $publique['id'], -1)['etat'] === 'ok' && Votes::score('liste', $publique['id']) === 0, 'vote : pour et contre, score 0');
$ok(Votes::voter($tom, 'liste', $publique['id'], 1)['etat'] === 'ok' && Votes::score('liste', $publique['id']) === 0 && $compter('votes') === 2, 'vote : un seul par compte et par objet');
$ok(Votes::voter($lea, 'liste', $publique['id'], 1)['etat'] === 'ok' && Votes::score('liste', $publique['id']) === 2, 'vote : changé de contre à pour');
$ok(Votes::voter($lea, 'liste', $publique['id'], 0)['etat'] === 'ok' && Votes::score('liste', $publique['id']) === 1 && Votes::mien($lea, 'liste', $publique['id']) === 0, 'vote : annulé');
$ok(Votes::voter($alex, 'liste', $publique['id'], 1)['etat'] === 'refuse', 'vote : jamais sur son propre contenu');
$ok(Votes::voter($lea, 'liste', $entreAmis['id'], 1)['etat'] === 'refuse' && Votes::voter($tom, 'liste', $privee['id'], 1)['etat'] === 'introuvable', 'vote : liste non publique refusée, invisible inconnue');
$post(['sorte' => 'liste', 'id' => (string) $publique['id'], 'valeur' => '2']);
[, $e] = $appeler([C::class, 'vote']);
$ok($e !== null && $e->status === 400, 'vote : valeur hors de -1, 0, 1 : 400');
$post(['sorte' => 'liste', 'id' => (string) $publique['id'], 'valeur' => '-1', 'retour' => '//autre.exemple/']);
[, $e] = $appeler([C::class, 'vote']);
$ok($e !== null && $e->status === 303 && $e->location === '/' && Votes::mien($tom, 'liste', $publique['id']) === -1, 'vote : envoi enregistré, retour vers un autre site ramené à l\'accueil');
$get('/@alex/listes/soirees-frissons/');
[$html] = $appeler([L::class, 'liste'], 'alex', 'soirees-frissons');
$ok(preg_match('#<div class="vote-bloc">\s*<form class="vote".*?</form>\s*<p class="message message--fait vote__message" tabindex="-1" autofocus data-sans-focus>.*?Ton vote contre est compté\.</p>#s', $html) === 1
    && str_contains($html, 'aria-pressed="true"') && preg_match('#<p [^>]*vote__message[^>]*role=#', $html) === 0,
    'vote : confirmé sous les boutons (coche, phrase), bouton enfoncé ; focus au chargement sans JavaScript, gardé sur le bouton avec ; sans role="status" (lue une seule fois, par la région d\'annonce)');
$zonesJs = (string) file_get_contents(ROOT . '/public/assets/js/zones.js');
$ok(str_contains($zonesJs, "!message.hasAttribute('data-sans-focus')") && str_contains($zonesJs, 'annonce.textContent = texte.textContent.trim()'),
    'vote avec JavaScript : la phrase data-sans-focus ne prend pas le focus et passe une fois par la région d\'annonce');
[$html] = $appeler([L::class, 'liste'], 'alex', 'soirees-frissons');
$ok(!str_contains($html, 'Ton vote contre est compté.'), 'vote : confirmation lue une seule fois');
Votes::voter($tom, 'liste', $publique['id'], 1);
ListesPerso::modifier($alex, $cachee['id'], ['nom' => 'Pas sur le profil', 'visibilite' => 'public']);
Votes::voter($tom, 'liste', $cachee['id'], 1);
ListesPerso::modifier($alex, $cachee['id'], ['nom' => 'Pas sur le profil', 'visibilite' => 'amis']);
$ok(Votes::score('liste', $cachee['id']) === 0, 'vote : une liste qui n\'est plus publique perd ses votes');

// ---------------------------------------------------------------- Explorer
ListesPerso::ajouter($lea, ListesPerso::creer($lea, ['nom' => 'De Léa', 'visibilite' => 'public'])['liste']['id'], 'film', 501);
ListesPerso::creer($lea, ['nom' => 'Vide et publique', 'visibilite' => 'public']);
$e1 = ListesPerso::publiques($tom, 'mieux', 1);
$ok(array_column($e1['listes'], 'nom') === ['Soirées frissons', 'De Léa'] && $e1['total'] === 2, 'Explorer : publiques et non vides seulement, la mieux notée d\'abord');
$ok(array_column(ListesPerso::publiques($tom, 'recentes', 1)['listes'], 'nom')[0] === 'De Léa', 'Explorer : la plus récente d\'abord');
Amis::bloquer($lea, $tom);
$ok(array_column(ListesPerso::publiques($tom, 'mieux', 1)['listes'], 'nom') === ['Soirées frissons'], 'Explorer : liste d\'un membre qui t\'a bloqué absente');
Amis::debloquer($lea, $tom);

// ---------------------------------------------------------------- signalements
$ok(Moderation::signaler($alex, 'liste', $publique['id'], 'spam', '')['etat'] === 'refuse', 'signaler : jamais son propre contenu');
$ok(Moderation::signaler($lea, 'liste', $entreAmis['id'], 'spam', '')['etat'] === 'refuse', 'signaler : contenu non public refusé');
$ok(Moderation::signaler($tom, 'liste', $publique['id'], 'pas-un-motif', '')['etat'] === 'erreur' && Moderation::signaler($tom, 'liste', $publique['id'], 'spam', str_repeat('x', 301))['etat'] === 'erreur', 'signaler : motif hors liste et précision trop longue refusés');
$ok(Moderation::signaler($tom, 'liste', $publique['id'], 'spam', 'Liens de téléchargement.')['etat'] === 'ok', 'signaler : enregistré');
$ok(Moderation::signaler($tom, 'liste', $publique['id'], 'haine', '')['etat'] === 'deja' && $compter('signalements') === 1, 'signaler : un seul par compte et par objet');
$ok(Moderation::signaler($lea, 'liste', $publique['id'], 'autre', '')['etat'] === 'ok', 'signaler : un deuxième membre');
for ($i = 0; $i < Moderation::PAR_JOUR; $i++) {
    $l = ListesPerso::creer($lea, ['nom' => 'Lot ' . $i, 'visibilite' => 'public'])['liste'];
    Db::run('UPDATE listes_perso SET cree_le = ? WHERE id = ?', [date('Y-m-d H:i:s', time() - 7200), $l['id']]);
    $dernier = Moderation::signaler($nora, 'liste', $l['id'], 'spam', '');
}
$ok($dernier['etat'] === 'limite', 'signaler : limite de débit (compte et connexion) atteinte avant ' . Moderation::PAR_JOUR . ' signalements');
FormGuard::clear('signalement');

// ---------------------------------------------------------------- modération : accès
$get('/admin/signalements/');
[, $e] = $appeler([M::class, 'page']);
$ok($e !== null && $e->status === 404 && $e->getMessage() === '', 'administration : membre sans le rôle, 404 d\'une adresse inconnue');
$ok(Moderation::decider($tom, 'liste', $publique['id'], 'masquer', 'Spam.')['etat'] === 'introuvable' && ListesPerso::parId($publique['id'])['masquee_le'] === null, 'décider sans le rôle : refusé, rien de masqué');
MembreAuth::deconnexion();
$get('/admin/signalements/');
[, $e] = $appeler([M::class, 'page']);
$ok($e !== null && $e->status === 404 && $e->getMessage() === '', 'administration : visiteur, même 404');
$ok(Moderation::poserAdmin('boss', true) && !Moderation::poserAdmin('personne', true), 'rôle administrateur : posé par pseudo (script), pseudo inconnu refusé');
$ok($connecter('boss'), 'compte boss (administrateur) connecté');
$get('/admin/signalements/');
[$html, $e] = $appeler([M::class, 'page']);
$ok($e === null && str_contains($html, 'Soirées frissons') && str_contains($html, 'Liens de téléchargement.') && str_contains($html, 'action="/admin/signalements/decider/"'), 'administration : contenu signalé, motifs et décisions');
$post(['sorte' => 'liste', 'id' => (string) $publique['id'], 'decision' => 'masquer', 'raison' => ''], false);
[, $e] = $appeler([M::class, 'decider']);
$ok($e !== null && $e->status === 403, 'décider : sans jeton, 403');
$post(['sorte' => 'liste', 'id' => (string) $publique['id'], 'decision' => 'masquer', 'raison' => '   ']);
[, $e] = $appeler([M::class, 'decider']);
$ok($e !== null && $e->status === 303 && ListesPerso::parId($publique['id'])['masquee_le'] === null, 'masquer : raison obligatoire');

// ---------------------------------------------------------------- modération : masquer
$avant = $compter('outbox');
$post(['sorte' => 'liste', 'id' => (string) $publique['id'], 'decision' => 'masquer', 'raison' => 'Liens vers un site de téléchargement illégal.']);
[, $e] = $appeler([M::class, 'decider']);
$l = ListesPerso::parId($publique['id']);
$ok($e !== null && $e->status === 303 && $l['masquee_le'] !== null && $l['masquee_raison'] === 'Liens vers un site de téléchargement illégal.', 'masquer : liste masquée avec sa raison');
$ok($compter('outbox') === $avant + 3 && (int) Db::run('SELECT COUNT(*) FROM outbox WHERE to_email = ? AND body_text LIKE ?', ['alex@exemple.org', '%Liens vers un site de téléchargement illégal.%'])->fetchColumn() === 1,
    'masquer : raison envoyée à l\'auteur, décision aux deux membres qui ont signalé');
$ok(str_contains((string) Db::run('SELECT body_text FROM outbox WHERE to_email = ?', ['alex@exemple.org'])->fetchColumn(), 'https://site.exemple/@alex/listes/soirees-frissons/'), 'masquer : lien absolu depuis APP_URL');
$ok(!$vis($tom, $publique) && !$vis($lea, $publique) && $vis($alex, $publique) && $vis($boss, $publique), 'masquée : invisible des autres, visible de l\'auteur et de l\'administrateur');
$ok(!in_array('Soirées frissons', array_column(ListesPerso::publiques($tom, 'mieux', 1)['listes'], 'nom'), true), 'masquée : absente d\'Explorer');
$ok(Votes::voter($lea, 'liste', $publique['id'], 1)['etat'] === 'introuvable' && Moderation::signaler($nora, 'liste', $publique['id'], 'spam', '')['etat'] === 'introuvable', 'masquée : ni vote ni signalement');
$ok((int) Db::run('SELECT COUNT(*) FROM signalements WHERE sorte = ? AND objet_id = ? AND etat = ?', ['liste', $publique['id'], 'masque'])->fetchColumn() === 2, 'masquer : signalements classés « masqué »');
$ok(Moderation::decider($boss, 'liste', $publique['id'], 'masquer', 'Encore.')['etat'] === 'refuse', 'masquer : déjà masquée, refusé');
$j = Moderation::journal();
$ok(count($j) === 1 && $j[0]['decision'] === 'masquer' && $j[0]['auteur_id'] === $alex && $j[0]['admin_id'] === $boss && $j[0]['signalements'] === 2, 'journal : une ligne, identifiants seulement');
$refus = 0;
foreach (['UPDATE moderation_journal SET raison = ?', 'DELETE FROM moderation_journal WHERE raison <> ?'] as $sql) {
    try {
        Db::run($sql, ['x']);
    } catch (\PDOException) {
        $refus++;
    }
}
$ok($refus === 2 && count(Moderation::journal()) === 1, 'journal : modification et suppression refusées par la base (ajout seul)');
$ok($connecter('alex'), 'compte alex connecté');
$get('/@alex/listes/soirees-frissons/');
[$html] = $appeler([L::class, 'liste'], 'alex', 'soirees-frissons');
$ok(str_contains($html, 'Masquée par la modération') && str_contains($html, 'Liens vers un site de téléchargement illégal.'), 'masquée : l\'auteur lit la raison sur sa liste');

// ---------------------------------------------------------------- formulaires de contexte en fenêtre (décision du 2026-12-08)
$ok(str_contains($html, '<details class="liste-gestion__volet" id="ajout" data-fenetre-titre="Ajouter des titres" data-fenetre-reste')
    && str_contains($html, 'id="modifier" data-fenetre-titre="Modifier ta liste"') && str_contains($html, '<details class="liste-gestion__volet liste-gestion__volet--danger" data-fenetre-titre="Supprimer ta liste">')
    && substr_count($html, 'data-avis-fenetre>') === 1 && !str_contains($html, 'data-fenetre-titre="Ranger'),
    'liste de l\'auteur : ajouter des titres (la fenêtre reste ouverte), modifier et supprimer en fenêtre ; ranger reste un mode de la page');
$get('/@alex/listes/');
[$html] = $appeler([L::class, 'index'], 'alex');
$ok(str_contains($html, 'id="nouvelle" data-fenetre-titre="Nouvelle liste"') && substr_count($html, 'data-avis-fenetre>') === 1, 'mes listes : « Nouvelle liste » en fenêtre');
$ok(str_contains($html, 'class="conteneur profil-entete"') && str_contains($html, '<h1 id="t-listes">Mes listes</h1>') && substr_count($html, '<h1') === 1
    && preg_match('#<nav class="conteneur profil-onglets"[^>]*>.*?<a href="/@alex/listes/" aria-current="page">#s', $html) === 1,
    'mes listes : même haut que la famille du profil (bandeau compact, un seul titre, puis les onglets)');
$fiche = Blocs::fiche(['type' => 'film', 'tmdb_id' => 500, 'titre' => 'Fight Club'], '/film/500/');
$ok(str_contains($fiche, '<div class="fiche-communaute" data-fenetre-bloc>') && str_contains($fiche, '<details class="ajout-liste" data-fenetre-titre="Ajouter à une liste perso">'), 'fiche : « Ajouter à une liste perso » en fenêtre, refus repris de son bloc');
// Page lue par le script de la fenêtre après un envoi arrivé ailleurs (liste créée) : le message attend l'ouverture.
$_SERVER += ['HTTP_SEC_FETCH_MODE' => 'cors', 'HTTP_SEC_FETCH_DEST' => 'empty', 'HTTP_REFERER' => 'https://site.exemple/@alex/listes/'];
Session::flash('Liste créée.', 'succes');
$_SERVER['REQUEST_URI'] = '/@alex/listes/nouvelle-liste/';
$garde = Session::takeFlashes();
$_SERVER['REQUEST_URI'] = '/@alex/listes/';
$lue = Session::takeFlashes();
$_SERVER['HTTP_SEC_FETCH_MODE'] = 'navigate';
Session::flash('Ouverte.', 'succes');
$_SERVER['REQUEST_URI'] = '/@alex/listes/autre/';
$ouverte = Session::takeFlashes();
unset($_SERVER['HTTP_SEC_FETCH_MODE'], $_SERVER['HTTP_SEC_FETCH_DEST'], $_SERVER['HTTP_REFERER']);
$ok($garde === [] && array_column($lue, 'message') === ['Liste créée.'] && array_column($ouverte, 'message') === ['Ouverte.'],
    'message : gardé quand le script lit une autre page (il l\'ouvre ensuite), lu sur la même page ou à une vraie ouverture');

// ---------------------------------------------------------------- rétablir, garder
$ok(Moderation::decider($boss, 'liste', $publique['id'], 'retablir', '')['etat'] === 'ok' && $vis($tom, $publique), 'rétablir : de nouveau visible');
Moderation::signaler($nora, 'liste', $publique['id'], 'autre', 'Je ne sais pas.');
$ok(Moderation::decider($boss, 'liste', $publique['id'], 'garder', '')['etat'] === 'ok' && $vis($tom, $publique) && Moderation::ouverts($boss) === array_values(array_filter(Moderation::ouverts($boss), static fn (array $o): bool => $o['objet']['id'] !== $publique['id'])), 'garder : contenu en ligne, signalement classé');
$ok(Moderation::decider($boss, 'liste', $publique['id'], 'garder', '')['etat'] === 'refuse', 'garder : plus rien à classer, refusé');

// ---------------------------------------------------------------- fiche : « Ajouter à une liste »
$post(['media' => 'film', 'tmdb' => '501', 'montrees' => [(string) $privee['id'], (string) $entreAmis['id']], 'listes' => [(string) $privee['id']], 'nouvelle' => 'Pour dimanche', 'retour' => '/film/501/']);
[, $e] = $appeler([L::class, 'titre']);
$nouvelle = ListesPerso::visible($alex, 'alex', 'pour-dimanche');
$ok($e !== null && $e->location === '/film/501/#t-suivi' && $nouvelle !== null && $nouvelle['visibilite'] === 'prive'
    && in_array(501, array_column(ListesPerso::titres($privee['id']), 'tmdb_id'), true) && array_column(ListesPerso::titres($nouvelle['id']), 'tmdb_id') === [501], 'fiche : titre rangé dans la liste cochée et dans une nouvelle liste privée');
$post(['media' => 'film', 'tmdb' => '500', 'montrees' => [(string) $entreAmis['id'], (string) ListesPerso::visible($lea, 'lea', 'de-lea')['id']], 'listes' => [], 'retour' => '/film/500/']);
$appeler([L::class, 'titre']);
$ok(ListesPerso::titres($entreAmis['id']) === [] && count(ListesPerso::titres(ListesPerso::visible($lea, 'lea', 'de-lea')['id'])) === 1, 'fiche : décochée, retirée de sa liste ; la liste d\'un autre ne bouge pas');
$post(['media' => 'film', 'tmdb' => '500', 'montrees' => ['abc'], 'retour' => '/']);
[, $e] = $appeler([L::class, 'titre']);
$ok($e !== null && $e->status === 400, 'fiche : identifiant de liste invalide, 400');

// ---------------------------------------------------------------- reprise visuelle : pile, classement, récap du profil
$ok($connecter('lea'), 'compte lea connecté');
$get('/explorer/');
[$html] = $appeler([C::class, 'explorer']);
$ok(str_contains($html, 'class="pile pile--n') && str_contains($html, 'liste-perso__rang') && str_contains($html, 'Numéro 1 du classement'), 'Explorer : piles d\'affiches et place au classement (lue par un lecteur d\'écran)');
$ok(str_contains($html, 'class="explorer__rangee') && str_contains($html, 'liste-perso--top') && !str_contains($html, 'N° ') && str_contains($html, 'class="listes-barre"') && !str_contains($html, 'liste-perso__jauge'),
    'Explorer : la suite en rangée de grandes affiches, la place en chiffre (plus de « N° »), même barre de progression que partout');
$get('/explorer/', ['tri' => 'recentes']);
[$html] = $appeler([C::class, 'explorer']);
$ok(str_contains($html, 'class="pile pile--n') && !str_contains($html, 'liste-perso__rang'), 'Explorer, les plus récentes : pas de place au classement');
$get('/@alex/listes/');
[$html] = $appeler([L::class, 'index'], 'alex');
$ok(str_contains($html, 'class="pile pile--n') && !str_contains($html, 'mosaique'), 'listes d\'un profil : piles d\'affiches, plus de mosaïque');
Db::run('INSERT INTO visionnages (membre_id, media, tmdb_id, passage, vu_le) VALUES (?, ?, ?, 1, ?)', [$alex, 'film', 500, '2025-06-01 20:00:00']);
$get('/@alex/');
[$html] = $appeler([App\Social\SocialController::class, 'profil'], 'alex');
$ok(!str_contains($html, '/recap/'), 'profil d\'un ami, récap réglé sur « moi seul » (départ) : aucun lien de récap');
App\Recap\Recap::choisirVisibilite($alex, 'amis'); // « Qui voit mon récap » : ses amis (décision du 2026-12-09)
[$html] = $appeler([App\Social\SocialController::class, 'profil'], 'alex');
$ok(str_contains($html, 'href="/@alex/recap/2025/"') && str_contains($html, 'Son récap 2025'), 'profil d\'un ami : lien vers son récap d\'une année passée avec des données');
$ok(!str_contains($html, 'profil-talon'), 'profil d\'un ami sans récap de l\'année : pas de talon');
$anneeCourante = (int) date('Y');
Db::run('INSERT INTO visionnages (membre_id, media, tmdb_id, passage, vu_le) VALUES (?, ?, ?, 2, ?)', [$alex, 'film', 500, $anneeCourante . '-01-02 20:00:00']);
$get('/@alex/');
[$html] = $appeler([App\Social\SocialController::class, 'profil'], 'alex');
$ok(App\Recap\Recap::etat($anneeCourante) === 'ouvert'
    ? str_contains($html, 'class="conteneur profil-scene profil-scene--talon"') && preg_match('#<a class="profil-talon__lien" href="/@alex/recap/' . $anneeCourante . '/">.*?Son récap.*?' . $anneeCourante . '#s', $html) === 1
        && str_contains($html, 'Avant : <span class="profil-talon__an"><a href="/@alex/recap/2025/">') && !str_contains($html, 'class="profil-scene__recap"')
    : !str_contains($html, 'profil-talon') && str_contains($html, 'Son récap 2025'),
    'profil d\'un ami : récap de l\'année ouvert en talon du billet, années passées dedans (sinon le lien des années passées)');
$get('/@tom/');
[$html] = $appeler([App\Social\SocialController::class, 'profil'], 'tom');
$ok($html !== '' && !str_contains($html, '/recap/'), 'profil sans visionnage : aucun lien de récap');
Db::run('DELETE FROM visionnages WHERE membre_id = ?', [$alex]);
// Finitions : au podium, une liste de trois titres garde la bande de quatre (image de fond) ; ailleurs, trois affiches
// centrées comme avant ; score sur la rangée de l'auteur, jamais seul sur sa ligne.
$troisTitres = array_map(static fn (int $i): array => ['id' => $i, 'type' => 'film', 'affiche' => '/a' . $i . '.jpg', 'fond' => '/f' . $i . '.jpg'], [1, 2, 3]);
$listeEssai = ['id' => 7, 'nom' => 'Essai', 'pseudo' => 'lea', 'slug' => 'essai', 'avatar' => 'popcorn', 'visibilite' => 'public', 'masquee_le' => null, 'sur_profil' => 1];
$podium = App\Core\View::capture('communaute/carte-liste', ['liste' => $listeEssai, 'nombre' => 3, 'apercu' => $troisTitres, 'score' => 3, 'auteur' => true, 'podium' => true, 'rang' => 2, 'progression' => ['vus' => 1, 'total' => 3]]);
$grille = App\Core\View::capture('communaute/carte-liste', ['liste' => $listeEssai, 'nombre' => 3, 'apercu' => $troisTitres, 'score' => 3, 'auteur' => true]);
$ok(str_contains($podium, 'pile pile--n3 pile--fond') && str_contains($podium, 'class="pile__fond"'), 'Explorer, podium : trois titres sur l\'image de fond, bande de la longueur des voisines');
$ok(str_contains($grille, 'pile pile--n3"') && !str_contains($grille, 'pile__fond'), 'carte de liste hors podium : trois affiches sans image de fond, comme avant');
$ok(preg_match('#<span class="liste-perso__ligne">\s*<span class="liste-perso__auteur">.*?</span></span>\s*<span class="liste-carte__meta">.*?liste-perso__score#s', $podium) === 1,
    'carte de liste : auteur et score dans la même rangée');

// ---------------------------------------------------------------- export, suppression du compte
$export = MembreAuth::exporter($alex);
$ok(isset($export['listes'], $export['favoris'], $export['votes'], $export['signalements']) && in_array('Soirées frissons', array_column($export['listes'], 'nom'), true) && count($export['listes'][0]['titres']) > 0, 'export : listes (et titres), favoris, votes, signalements');
$ok(!str_contains((string) json_encode($export), 'lea@exemple.org'), 'export : aucune adresse d\'un autre membre');
$listesAlex = (int) Db::run('SELECT COUNT(*) FROM listes_perso WHERE membre_id = ?', [$alex])->fetchColumn();
$ok($listesAlex > 0 && MembreAuth::supprimer($alex, $mdp) === [], 'suppression du compte d\'alex');
$ok((int) Db::run('SELECT COUNT(*) FROM listes_perso WHERE membre_id = ?', [$alex])->fetchColumn() === 0 && (int) Db::run('SELECT COUNT(*) FROM listes_perso_titres t LEFT JOIN listes_perso l ON l.id = t.liste_id WHERE l.id IS NULL')->fetchColumn() === 0,
    'suppression : ses listes et leurs titres partent');
$ok((int) Db::run('SELECT COUNT(*) FROM favoris WHERE sorte = ? AND objet_id = ?', ['liste', $publique['id']])->fetchColumn() === 0 && (int) Db::run('SELECT COUNT(*) FROM votes WHERE sorte = ? AND objet_id = ?', ['liste', $publique['id']])->fetchColumn() === 0
    && (int) Db::run('SELECT COUNT(*) FROM signalements WHERE auteur_id = ? OR membre_id = ?', [$alex, $alex])->fetchColumn() === 0, 'suppression : favoris, votes et signalements des autres sur ses listes partent aussi');
$ok(count(Moderation::journal()) === 3 && array_unique(array_column(Moderation::journal(), 'auteur_id')) === [$alex], 'suppression : le journal de modération garde l\'identifiant seul');
$ok(Favoris::est($tom, 'film', 500), 'suppression : les favoris des autres sur des œuvres restent');

// ---------------------------------------------------------------- liste supprimée, purge
$l = ListesPerso::visible($lea, 'lea', 'de-lea');
Favoris::basculer($tom, 'liste', $l['id'], true);
Votes::voter($tom, 'liste', $l['id'], 1);
$ok(ListesPerso::supprimer($lea, $l['id']) && !Favoris::est($tom, 'liste', $l['id']) && Votes::score('liste', $l['id']) === 0 && !ListesPerso::supprimer($lea, $l['id']), 'liste supprimée : ses favoris et ses votes partent ; deuxième suppression refusée');
Db::run('UPDATE signalements SET traite_le = ? WHERE etat <> ?', [date('Y-m-d H:i:s', time() - 200 * 86400), 'ouvert']);
$ok(Moderation::purger() >= 0 && (int) Db::run('SELECT COUNT(*) FROM signalements WHERE etat <> ?', ['ouvert'])->fetchColumn() === 0 && count(Moderation::journal()) === 3, 'purge : signalements traités depuis 6 mois effacés, journal de moins d\'un an gardé');

// ---------------------------------------------------------------- avis publics des fiches (décision du 2026-12-08)
Db::run('DELETE FROM suivis WHERE membre_id = ? AND media = ? AND tmdb_id = ?', [$lea, 'film', 500]);
Db::run('INSERT INTO suivis (membre_id, media, tmdb_id, statut, passage, fois, maj_le, ajoute_le, note) VALUES (?, ?, ?, ?, 1, 1, ?, ?, 7)', [$lea, 'film', 500, 'vu', now(), now()]);
App\Avis\Avis::ecrire($lea, 'film', 500, 0, 'Entre amis seulement.', false);
$avisLea = (int) Db::run('SELECT id FROM avis WHERE membre_id = ?', [$lea])->fetchColumn();
$ok(Moderation::signaler($tom, 'avis', $avisLea, 'spam', '')['etat'] === 'introuvable' && Objets::decrire('avis', $avisLea, $tom) === null, 'avis « Mes amis » : ni lu ni signalé par un inconnu (même réponse qu\'un avis inexistant)');
App\Avis\Avis::ecrire($lea, 'film', 500, 0, 'Achetez sur pirate.exemple', false, 'public');
$ok($connecter('tom'), 'compte tom connecté');
$post(['sorte' => 'avis', 'id' => (string) $avisLea, 'motif' => 'spam', 'precision' => 'Lien pirate.', 'retour' => '/film/500/']);
[, $e] = $appeler([C::class, 'signaler']);
$ok($e !== null && $e->status === 303 && $e->location === '/film/500/#signaler-avis-' . $avisLea && Moderation::dejaSignale($tom, 'avis', $avisLea),
    'avis public : signalé par le formulaire, retour à son propre volet');
$post(['sorte' => 'avis', 'id' => (string) $avisLea, 'aime' => '1']);
[, $e] = $appeler([C::class, 'vote']);
$ok($e !== null && $e->status === 400, 'avis public : ni vote ni favori (sorte hors de leurs listes blanches)');
$ok(Moderation::signaler($lea, 'avis', $avisLea, 'spam', '')['etat'] === 'refuse', 'avis public : son auteur ne le signale pas');
$ok($connecter('boss'), 'compte boss (administrateur) connecté');
$get('/admin/signalements/');
[$html] = $appeler([M::class, 'page']);
$ok(str_contains($html, 'Avis public') && str_contains($html, 'Achetez sur pirate.exemple') && str_contains($html, 'href="/film/500/#avis-' . $avisLea . '"'), 'administration : avis signalé, son texte et le lien vers lui sur la fiche');
Mails::$dernier = null;
$post(['sorte' => 'avis', 'id' => (string) $avisLea, 'decision' => 'masquer', 'raison' => 'Publicité pour un site illégal.']);
[, $e] = $appeler([M::class, 'decider']);
$masque = App\Avis\Avis::mien($lea, 'film', 500, 0);
$ok($e !== null && $e->status === 303 && $masque['masque'] === 'Publicité pour un site illégal.' && App\Avis\Publics::pour($tom, 'film', 500, 0, [], 'aimes') === [] && App\Avis\Publics::pour(0, 'film', 500, 0, [], 'aimes') === [],
    'avis masqué : raison posée, plus lu ni d\'un membre ni d\'un visiteur');
$ok(Mails::$dernier !== null && Mails::$dernier['to'] === 'tom@exemple.org' && Moderation::journal()[0]['sorte'] === 'avis'
    && (int) Db::run('SELECT COUNT(*) FROM signalements WHERE sorte = ? AND etat = ?', ['avis', 'masque'])->fetchColumn() === 1, 'avis masqué : décision à qui l\'a signalé, journal, signalement classé');
$ok(in_array(['sorte' => 'avis', 'id' => $avisLea], Objets::masques(), true), 'avis masqué : dans les contenus masqués (Rétablir)');
$ok(Moderation::decider($boss, 'avis', $avisLea, 'retablir', '')['etat'] === 'ok' && count(App\Avis\Publics::pour(0, 'film', 500, 0, [], 'aimes')) === 1, 'avis rétabli : de nouveau lu de tous');
$ok(App\Avis\Avis::supprimer($lea, 'film', 500, 0) && (int) Db::run('SELECT COUNT(*) FROM signalements WHERE sorte = ? AND objet_id = ?', ['avis', $avisLea])->fetchColumn() === 0, 'avis supprimé : ses signalements partent avec lui');

// ---------------------------------------------------------------- objets génériques (défis à venir)
Objets::enregistrer('defi', ['decrire' => static fn (int $id, int $lecteur): ?array => $id === 1 ? ['sorte' => 'defi', 'id' => 1, 'nom' => 'Défi', 'type' => 'defi', 'adresse' => '/defis/x/', 'auteur' => $lea, 'public' => true, 'masque' => false, 'raison' => null, 'texte' => null] : null]);
$ok(Votes::voter($tom, 'defi', 1, 1)['etat'] === 'ok' && Favoris::basculer($tom, 'defi', 1, true)['etat'] === 'ok' && Moderation::signaler($tom, 'defi', 1, 'spam', '')['etat'] === 'ok', 'générique : une sorte enregistrée (défi) se vote, se met en favori et se signale sans autre code');

// ---------------------------------------------------------------- routes
$ok($router->has('/@alex/listes/') && $router->has('/@alex/listes/x/') && $router->has('/favoris/') && $router->has('/explorer/') && $router->has('/admin/signalements/')
    && $router->has('/suivi/favori/', 'POST') && $router->has('/suivi/vote/', 'POST') && $router->has('/suivi/signaler/', 'POST') && !$router->has('/suivi/vote/'), 'routes : pages et envois en POST seulement');
$ok(isset(MembreAuth::$exports['listes'], MembreAuth::$exports['favoris']), 'routes : listes et favoris joints à l\'export du compte');
$ok(Mails::$dernier !== null && !preg_match('/[\r\n]/', Mails::$dernier['subject']), 'e-mails : objet sur une ligne');

// ---------------------------------------------------------------- nettoyage
set_error_handler(static fn (): bool => true);
foreach (glob($base . '*') ?: [] as $f) {
    unlink($f);
}
restore_error_handler();
ob_end_flush();
fwrite(STDOUT, ($echecs === 0 ? 'Tous les cas passent.' : "$echecs cas en échec.") . PHP_EOL);
exit($echecs === 0 ? 0 : 1);
