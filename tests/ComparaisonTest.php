<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

/**
 * Tests de la comparaison (F12, F13, F30) et de « Ce soir » (F22), sur une base SQLite temporaire avec une fausse source
 * TMDB, sans appel réseau. Calcul du pourcentage (même source que la page Amis), cas sans titre, accès (ami seulement,
 * profil visible, blocage, réponse identique à un pseudo inconnu), temps disponible, listes sans titre commun,
 * « On lance » (CSRF, amis revérifiés, rien d'écrit chez les amis).
 * php tests/ComparaisonTest.php (code de sortie 1 si un cas échoue).
 */

ob_start(); // session et en-têtes en ligne de commande
$base = sys_get_temp_dir() . '/comparaison-test-' . bin2hex(random_bytes(4)) . '.sqlite';
$_ENV['APP_ENV'] = 'local';
$_ENV['APP_KEY'] = str_repeat('ef', 32); // clé de test, jamais une vraie clé
$_ENV['APP_URL'] = 'https://site.exemple';
$_ENV['DB_DSN'] = 'sqlite:' . $base;
$_ENV['IMAGES_DIR'] = $base . '-images'; // images du test (marque de panne de TMDB comprise), jamais data/images
$_ENV['TMDB_API_READ'] = '';
$_ENV['TMDB_API_KEY'] = '';
require dirname(__DIR__) . '/app/bootstrap.php';

use App\Comparaison\CeSoir;
use App\Comparaison\Comparaison;
use App\Comparaison\ComparaisonController as C;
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
use App\Social\Profils;
use App\Suivi\Suivi;

Migrator::run();

/** Les titres que « On lance » relit : film 600 (95 min), série 601 (sans durée connue), film 602 (200 min). */
final class SourceComparaison implements Source
{
    public function collection(int $id): ?array { return null; }
    public function decouvrir(string $media, array $filtres): array { return ['page' => 1, 'total_pages' => 0, 'results' => []]; }
    public function recherche(string $texte, string $type, int $page): array { return ['page' => 1, 'total_pages' => 0, 'results' => []]; }
    public function tendances(string $media): array { return ['results' => []]; }
    public function recommandations(string $media, int $id): array { return ['results' => []]; }
    public function connus(string $media): array { return ['results' => []]; }
    public function film(int $id): ?array
    {
        return match ($id) {
            600 => ['id' => 600, 'title' => 'Court', 'release_date' => '2020-01-01', 'runtime' => 95, 'genres' => [['id' => 18, 'name' => 'Drame']], 'original_language' => 'fr'],
            602 => ['id' => 602, 'title' => 'Très long', 'release_date' => '2021-01-01', 'runtime' => 200, 'genres' => [['id' => 18, 'name' => 'Drame']], 'original_language' => 'fr'],
            default => null,
        };
    }
    public function serie(int $id): ?array
    {
        return $id === 601 ? ['id' => 601, 'name' => 'Feuilleton', 'first_air_date' => '2021-01-01', 'genres' => [['id' => 35, 'name' => 'Comédie']], 'original_language' => 'fr',
            'episode_run_time' => [], 'seasons' => []] : null;
    }
    public function saison(int $serie, int $numero): ?array { return null; }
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
Catalogue::$source = new SourceComparaison();
Csrf::$onReject = static function (int $statut, string $message): void {
    throw new HttpException($statut, $message);
};
$_SERVER['HTTP_HOST'] = 'site.exemple';
$_SERVER['HTTP_ORIGIN'] = 'https://site.exemple';

$mdp = 'quatre chats sur le toit';
$ids = [];
foreach (['alex' => 'public', 'lea' => 'amis', 'tom' => 'public', 'nora' => 'prive', 'sam' => 'amis', 'zoe' => 'public', 'kim' => 'public'] as $pseudo => $visibilite) {
    $ids[$pseudo] = Db::insert('INSERT INTO membres (email, pseudo, age_confirme_le, password_hash, confirme_le, cree_le, visibilite) VALUES (?, ?, ?, ?, ?, ?, ?)',
        [$pseudo . '@exemple.org', $pseudo, now(), password_hash($mdp, PASSWORD_ARGON2ID), now(), now(), $visibilite]);
}
['alex' => $alex, 'lea' => $lea, 'tom' => $tom, 'nora' => $nora, 'sam' => $sam, 'zoe' => $zoe, 'kim' => $kim] = $ids;
$amis = static function (int $x, int $y): void {
    Db::run('INSERT INTO amities (membre_a, membre_b, demandeur_id, etat, cree_le, maj_le) VALUES (?, ?, ?, ?, ?, ?)', [min($x, $y), max($x, $y), $x, 'acceptee', now(), now()]);
};
// alex est ami avec lea, tom, nora (profil privé) et kim ; sam et zoe ne sont pas ses amis ; tom et zoe sont amis.
foreach ([[$alex, $lea], [$alex, $tom], [$alex, $nora], [$alex, $kim], [$tom, $zoe]] as [$x, $y]) {
    $amis($x, $y);
}
$oeuvre = static function (string $media, int $tmdb, string $type, string $titre, array $genres, ?int $duree): void {
    Db::run('INSERT INTO oeuvres (media, tmdb_id, type, titre, genres, duree, complet, recupere_le) VALUES (?, ?, ?, ?, ?, ?, 0, ?)',
        [$media, $tmdb, $type, $titre, json_encode($genres), $duree, now()]);
};
$oeuvre('film', 500, 'film', 'Le Film', ['Drame'], 120);
$oeuvre('film', 501, 'film', 'La Comédie', ['Comédie', 'Drame'], 90);
$oeuvre('film', 502, 'film', 'Bagarre', ['Action'], 110);
$oeuvre('serie', 100, 'serie', 'La Série', ['Comédie'], 30);
$oeuvre('film', 600, 'film', 'Court', ['Drame'], 95);
$oeuvre('serie', 601, 'serie', 'Feuilleton', ['Comédie'], null);
$oeuvre('film', 602, 'film', 'Très long', ['Drame'], 200);
$vu = static function (int $membre, string $media, int $tmdb, int $passage = 1, ?int $saison = null, ?int $episode = null): void {
    Db::run('INSERT INTO visionnages (membre_id, media, tmdb_id, saison, episode, passage, vu_le) VALUES (?, ?, ?, ?, ?, ?, ?)',
        [$membre, $media, $tmdb, $saison, $episode, $passage, now()]);
};
$suivi = static function (int $membre, string $media, int $tmdb, string $statut): void {
    Db::run('INSERT INTO suivis (membre_id, media, tmdb_id, statut, passage, fois, maj_le) VALUES (?, ?, ?, ?, 1, 0, ?)', [$membre, $media, $tmdb, $statut, now()]);
};
// alex : 500 vu deux fois (revu), 501, 502. lea : 500, 501, un épisode de la série 100. Union 4, vus par les deux 2.
$vu($alex, 'film', 500, 1);
$vu($alex, 'film', 500, 2);
$vu($alex, 'film', 501);
$vu($alex, 'film', 502);
$vu($lea, 'film', 500);
$vu($lea, 'film', 501);
$vu($lea, 'serie', 100, 1, 1, 1);
$vu($nora, 'film', 500);
// Listes À voir : alex 600 et 601 ; lea 600, 601 et 602 ; nora (profil privé) 602 ; tom et zoe rien.
$suivi($alex, 'film', 600, 'a_voir');
$suivi($alex, 'serie', 601, 'a_voir');
$suivi($lea, 'film', 600, 'a_voir');
$suivi($lea, 'serie', 601, 'a_voir');
$suivi($lea, 'film', 602, 'a_voir');
$suivi($nora, 'film', 602, 'a_voir');

$connecter = static function (string $pseudo) use ($mdp): bool {
    FormGuard::clear('membre-connexion');
    return MembreAuth::connexion($pseudo . '@exemple.org', $mdp) === 'ok';
};
$get = static function (string $uri, array $query = []): void {
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_SERVER['REQUEST_URI'] = $uri;
    $_GET = $query;
    $_POST = [];
};
$post = static function (array $champs, bool $jeton = true): void {
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $_SERVER['REQUEST_URI'] = '/ce-soir/lancer/';
    $_GET = [];
    $_POST = $champs + ($jeton ? ['_csrf' => Csrf::token()] : []);
};

// ---------------------------------------------------------------- calcul
$c = Comparaison::chiffres($alex, $lea);
$ok($c === ['pourcent' => 50, 'toi' => 1, 'communs' => 2, 'lui' => 1, 'union' => 4], 'chiffres : 2 vus par les deux sur 4 vus par l\'un, 50 %, un titre revu compte une fois');
$ok($c['pourcent'] === Amis::compatibilite($alex, $lea) && Comparaison::chiffres($lea, $alex)['pourcent'] === 50, 'pourcentage : même source que la page Amis, symétrique');
$ok(Comparaison::chiffres($alex, $tom) === ['pourcent' => 0, 'toi' => 3, 'communs' => 0, 'lui' => 0, 'union' => 3], 'aucun titre en commun : 0 %');
$ok(Comparaison::chiffres($tom, $zoe) === ['pourcent' => null, 'toi' => 0, 'communs' => 0, 'lui' => 0, 'union' => 0], 'aucun titre vu des deux côtés : pas de pourcentage');
$g = Comparaison::genres($alex, $lea);
$ok($g === [['genre' => 'Drame', 'toi' => 2, 'lui' => 2], ['genre' => 'Comédie', 'toi' => 1, 'lui' => 2], ['genre' => 'Action', 'toi' => 1, 'lui' => 0]], 'duel par genre : un titre compte dans chacun de ses genres, une fois');
$ok(Comparaison::genres($tom, $zoe) === [], 'duel par genre : vide sans titre');
$e = Comparaison::vusEnsemble($alex, $lea);
$parTitre = array_column($e, null, 'tmdb_id');
$ok(count($e) === 2 && $parTitre[500]['toi'] === 2 && $parTitre[500]['lui'] === 1 && $parTitre[501]['toi'] === 1, 'vus tous les deux : passages de chacun (toi 2×, lea 1×)');
$r = Comparaison::aRegarder($alex, $lea);
$ids = array_column($r['titres'], 'tmdb_id');
sort($ids);
$ok($r['total'] === 2 && $ids === [600, 601], 'à regarder ensemble : titres des deux listes À voir seulement');
$ok(Comparaison::aRegarder($alex, $tom) === ['titres' => [], 'total' => 0], 'à regarder ensemble : vide sans titre commun');

// ---------------------------------------------------------------- accès à la comparaison
$ok(Comparaison::ami($alex, 'lea')['id'] === $lea, 'accès : ami au profil réservé aux amis');
$ok(Comparaison::ami($alex, 'nora') === null, 'accès : ami au profil privé refusé');
$ok(Comparaison::ami($alex, 'zoe') === null && Comparaison::ami($alex, 'sam') === null, 'accès : non-ami refusé, même au profil public');
$ok(Comparaison::ami($alex, 'Lea') === null && Comparaison::ami($alex, 'inconnu') === null && Comparaison::ami($alex, 'alex') === null, 'accès : pseudo mal formé, inconnu ou soi-même refusé');

$get('/@lea/vs/');
[, $ex] = $appeler([C::class, 'vs'], 'lea');
$ok($ex !== null && $ex->status === 303 && str_contains((string) $ex->location, 'connexion'), 'visiteur : renvoyé vers la connexion');

$ok($connecter('alex'), 'connexion d\'alex');
[$html, $ex] = $appeler([C::class, 'vs'], 'lea');
$ok($ex === null && str_contains($html, '50&nbsp;%') && str_contains($html, 'Duel par genre') && str_contains($html, 'id="calcul"') && str_contains($html, 'Toi 2×, lea 1×'), 'page : pourcentage, duel, passages et calcul affichés');
$ok(str_contains($html, 'À regarder ensemble') && str_contains($html, '/ce-soir/?avec%5B0%5D=lea'), 'page : à regarder ensemble et lien Ce soir');
[$html, $ex] = $appeler([C::class, 'vs'], 'tom');
$ok($ex === null && str_contains($html, '0&nbsp;%') && !str_contains($html, 'À regarder ensemble') && !str_contains($html, 'Vus tous les deux'), 'page sans titre commun : 0 %, sections vides masquées');
$refus = [];
foreach (['nora', 'zoe', 'sam', 'inconnu', 'Lea', 'lea%20'] as $pseudo) {
    [, $ex] = $appeler([C::class, 'vs'], $pseudo);
    $refus[$pseudo] = $ex !== null ? $ex->status . ' ' . $ex->getMessage() : 'affichée';
}
$ok(count(array_unique($refus)) === 1 && $refus['inconnu'] === '404 ' . Profils::INTROUVABLE, 'refus : profil privé, non-ami et pseudo inconnu donnent la même 404');
[, $ex] = $appeler([C::class, 'vs'], 'alex');
$ok($ex !== null && $ex->status === 303 && $ex->location === '/amis/', 'soi-même : renvoyé vers Amis');
// Blocage : l'amitié tombe, la comparaison répond comme un pseudo inconnu, dans les deux sens.
Amis::bloquer($kim, $alex);
[, $ex] = $appeler([C::class, 'vs'], 'kim');
$ok($ex !== null && $ex->status . ' ' . $ex->getMessage() === $refus['inconnu'], 'bloqué : même 404 qu\'un pseudo inconnu');
$ok(Comparaison::ami($kim, 'alex') === null, 'bloqué : rien dans l\'autre sens non plus');

// ---------------------------------------------------------------- Ce soir : amis et temps
$a = CeSoir::amis($alex);
$ok(array_column($a['choix'], 'pseudo') === ['lea', 'tom'] && $a['caches'] === 1, 'ce soir : amis au profil visible seulement, profil privé compté à part');
$ok(CeSoir::presents($alex, ['nora']) === null && CeSoir::presents($alex, ['sam']) === null && CeSoir::presents($alex, ['inconnu']) === null && CeSoir::presents($alex, ['kim']) === null, 'ce soir : profil privé, non-ami, inconnu, bloqué refusés');
$ok(CeSoir::presents($alex, array_fill(0, CeSoir::AMIS_MAX + 1, 'lea')) === null, 'ce soir : trop d\'amis refusé');
$ok([CeSoir::plusLong('90'), CeSoir::plusLong('120'), CeSoir::plusLong('180'), CeSoir::plusLong('nuit'), CeSoir::plusLong('45')] === ['120', '180', 'nuit', null, null], 'ce soir : temps plus long proposé, jamais le temps déjà choisi');
$presentsLea = CeSoir::presents($alex, ['lea']);
$p = CeSoir::proposer($alex, $presentsLea, 90);
$ok(array_column($p['titres'], 'tmdb_id') === [601] && $p['titres'][0]['duree'] === Suivi::DUREE_DEFAUT['serie'] && $p['titres'][0]['episodes'] === 2, 'temps 1 h 30 : film de 95 min écarté, série à épisodes de 45 min, 2 épisodes');
$p = CeSoir::proposer($alex, $presentsLea, 120);
$ok(array_column($p['titres'], 'tmdb_id') === [600, 601] && $p['titres'][0]['qui'] === ['toi', 'lea'] && $p['listes'] === 2, 'temps 2 h : film de 95 min et série, dans les deux listes');
$ok(!in_array(602, array_column(CeSoir::proposer($alex, $presentsLea, null)['titres'], 'tmdb_id'), true), 'titre d\'une seule liste sur deux : écarté, même toute la nuit');
$p = CeSoir::proposer($alex, CeSoir::presents($alex, ['lea', 'tom']), null);
$ok(array_column($p['titres'], 'listes') === [2, 2] && $p['listes'] === 3, 'trois listes : titres dans deux listes sur trois');
$p = CeSoir::proposer($alex, [], null);
$ok(array_column($p['titres'], 'tmdb_id') === [600, 601] && $p['listes'] === 1, 'personne de coché : sa liste seule');
$p = CeSoir::proposer($alex, CeSoir::presents($alex, ['tom']), null);
$ok($p['titres'] === [] && $p['vides'] === false && $p['communs'] === 0, 'sans titre commun : aucune proposition, listes non vides, plus de temps n\'y changerait rien');
$ok(CeSoir::proposer($alex, $presentsLea, 90)['communs'] === 2, 'temps trop court : titres communs comptés avant le temps');
$p = CeSoir::proposer($tom, CeSoir::presents($tom, ['zoe']), 180);
$ok($p['titres'] === [] && $p['vides'] === true, 'listes À voir vides : dit comme tel');
$ok(!in_array(602, array_column(CeSoir::proposer($alex, [], null)['titres'], 'tmdb_id'), true), 'liste du profil privé jamais lue');

// ---------------------------------------------------------------- Ce soir : page
$get('/ce-soir/');
[$html, $ex] = $appeler([C::class, 'ceSoir']);
$ok($ex === null && str_contains($html, 'Avec qui') && !str_contains($html, 'id="idees"'), 'page : formulaire, propositions masquées avant l\'envoi');
$get('/ce-soir/', ['avec' => ['lea'], 'temps' => '120']);
[$html, $ex] = $appeler([C::class, 'ceSoir']);
$ok($ex === null && str_contains($html, 'id="idees"') && str_contains($html, 'Court') && str_contains($html, 'de vos deux listes À voir') && !str_contains($html, 'Dans 2 listes sur 2'), 'page : propositions après envoi');
$get('/ce-soir/', ['avec' => ['tom'], 'temps' => '90']);
[$html] = $appeler([C::class, 'ceSoir']);
$ok(str_contains($html, 'Aucun titre n\'est dans deux de vos listes') && !str_contains($html, 'temps=120'), 'page : aucun titre commun, pas de « plus long » inutile');
$get('/ce-soir/', ['avec' => ['lea'], 'temps' => '90']);
[$html] = $appeler([C::class, 'ceSoir']);
$ok(str_contains($html, 'Feuilleton') && !str_contains($html, '>Court<'), 'page : film de 95 min écarté en 1 h 30');
foreach ([['avec' => ['nora'], 'temps' => '120'], ['avec' => ['sam']], ['temps' => '45'], ['avec' => 'lea'], ['avec' => ['a b']]] as $q) {
    $get('/ce-soir/', $q);
    [, $ex] = $appeler([C::class, 'ceSoir']);
    $ok($ex !== null && $ex->status === 400, 'page : demande refusée (' . http_build_query($q) . ')');
}

// ---------------------------------------------------------------- On lance
$post(['media' => 'serie', 'id' => '601', 'cle' => Suivi::cle(), 'avec' => ['lea']], false);
[, $ex] = $appeler([C::class, 'lancer']);
$ok($ex !== null && $ex->status === 403, 'on lance : sans jeton CSRF, 403');
$post(['media' => 'serie', 'id' => '601', 'cle' => Suivi::cle(), 'avec' => ['nora']]);
[, $ex] = $appeler([C::class, 'lancer']);
$ok($ex !== null && $ex->status === 400 && (Suivi::ligne($alex, 'serie', 601)['statut'] ?? null) === 'a_voir', 'on lance : ami au profil privé refusé, rien écrit');
$cle = Suivi::cle();
$post(['media' => 'serie', 'id' => '601', 'cle' => $cle, 'avec' => ['lea']]);
[, $ex] = $appeler([C::class, 'lancer']);
$ok($ex !== null && $ex->status === 303 && $ex->location === '/serie/601/', 'on lance : renvoi vers la fiche');
$ok((Suivi::ligne($alex, 'serie', 601)['statut'] ?? null) === 'en_cours', 'on lance : la série passe En cours');
$ok(str_contains((string) (Session::takeFlashes()[0]['message'] ?? ''), 'vu avec lea'), 'on lance : message dans la page, vu avec lea');
$ok((int) Db::run('SELECT COUNT(*) FROM vu_avec WHERE membre_id = ? AND media = ? AND tmdb_id = ? AND ami_id = ?', [$alex, 'serie', 601, $lea])->fetchColumn() === 1, 'on lance : vu avec enregistré');
$ok((Suivi::ligne($lea, 'serie', 601)['statut'] ?? null) === 'a_voir' && (int) Db::run('SELECT COUNT(*) FROM vu_avec WHERE membre_id = ?', [$lea])->fetchColumn() === 0, 'on lance : liste de lea inchangée');
$post(['media' => 'serie', 'id' => '601', 'cle' => $cle, 'avec' => ['lea']]);
[, $ex] = $appeler([C::class, 'lancer']);
$ok($ex !== null && $ex->status === 303 && (int) Db::run('SELECT COUNT(*) FROM vu_avec WHERE membre_id = ?', [$alex])->fetchColumn() === 1, 'on lance : double envoi, un seul effet');
Session::takeFlashes();
$post(['media' => 'film', 'id' => '602', 'cle' => Suivi::cle()]);
[, $ex] = $appeler([C::class, 'lancer']);
$ok($ex !== null && $ex->status === 404 && Suivi::ligne($alex, 'film', 602) === null, 'on lance : titre hors de sa liste et sans ami présent, 404');
$post(['media' => 'film', 'id' => '602', 'cle' => Suivi::cle(), 'avec' => ['lea']]);
[, $ex] = $appeler([C::class, 'lancer']);
$ok($ex !== null && $ex->status === 303 && (Suivi::ligne($alex, 'film', 602)['statut'] ?? null) === 'a_voir', 'on lance : film de la liste de lea, entre dans sa liste À voir');
foreach ([['media' => 'livre', 'id' => '1', 'cle' => Suivi::cle()], ['media' => 'film', 'id' => '0', 'cle' => Suivi::cle()], ['media' => 'film', 'id' => '600', 'cle' => 'x'], ['media' => 'film', 'id' => '600', 'cle' => Suivi::cle(), 'avec' => ['sam']]] as $champs) {
    $post($champs);
    [, $ex] = $appeler([C::class, 'lancer']);
    $ok($ex !== null && $ex->status === 400, 'on lance : demande refusée (' . http_build_query($champs) . ')');
}

set_error_handler(static fn (): bool => true);
foreach (glob($base . '*') ?: [] as $f) {
    unlink($f);
}
restore_error_handler();
ob_end_flush();
fwrite(STDOUT, ($echecs === 0 ? 'Tous les cas passent.' : "$echecs cas en échec.") . PHP_EOL);
exit($echecs === 0 ? 0 : 1);
