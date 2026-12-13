<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

/**
 * Étiquettes Film et Anime d'un film d'animation japonaise hors des cartes de recherche (décision du 2026-12-13) :
 * fiche, haut de l'accueil (carrousel), rangées « Si tu as aimé » et « Dans le même esprit », tendances de l'accueil
 * public (rangée Séries et anime), Ce soir, comparaison, profil, titres en commun, top ; un film ordinaire garde la seule
 * étiquette Film. Base SQLite temporaire, fiches posées en base (aucun appel à TMDB).
 * php tests/EtiquettesFilmAnimeTest.php (code de sortie 1 si un cas échoue).
 */

ob_start(); // session et en-têtes en ligne de commande
$base = sys_get_temp_dir() . '/etiquettes-film-anime-' . bin2hex(random_bytes(4)) . '.sqlite';
$_ENV['APP_ENV'] = 'local';
$_ENV['APP_KEY'] = str_repeat('ac', 32); // clé de test, jamais une vraie clé
$_ENV['APP_URL'] = 'https://site.exemple';
$_ENV['DB_DSN'] = 'sqlite:' . $base;
$_ENV['IMAGES_DIR'] = $base . '-images';
$_ENV['TMDB_API_READ'] = '';
$_ENV['TMDB_API_KEY'] = '';
require dirname(__DIR__) . '/app/bootstrap.php';

use App\Avis\Top;
use App\Comparaison\CeSoir;
use App\Comparaison\Comparaison;
use App\Core\Db;
use App\Core\HttpException;
use App\Core\Migrator;
use App\Core\View;
use App\Membre\MembreAuth;
use App\Oeuvres\Catalogue;
use App\Oeuvres\OeuvresController;
use App\Oeuvres\Source;
use App\Social\Amis;
use App\Social\Profils;

Migrator::run();

/** Aucune fiche chez TMDB : tout ce qui sert est déjà en base. */
final class SourceEtiquettes implements Source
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
/** Page rendue à une adresse (requête GET) ; null si elle lève une erreur HTTP. */
$page = static function (string $adresse, callable $action): ?string {
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_SERVER['REQUEST_URI'] = $adresse;
    $_GET = [];
    ob_start();
    try {
        $action();
        return (string) ob_get_clean();
    } catch (HttpException $e) {
        ob_end_clean();
        return null;
    }
};
/** Étiquettes de type (pastilles) d'un morceau de HTML, dans l'ordre. @return list<string> */
$pastilles = static function (string $html): array {
    preg_match_all('#<span class="pastille(?: pastille--[a-z]+)?">([^<]+)</span>#', $html, $m);
    return $m[1];
};
/** Carte (élément li) qui mène à $lien dans $html, ou ''. */
$carte = static function (string $html, string $lien): string {
    $i = strpos($html, 'href="' . $lien . '"');
    if ($i === false) {
        return '';
    }
    $debut = strrpos(substr($html, 0, $i), '<li');
    $fin = strpos($html, '</li>', $i);
    return $debut === false || $fin === false ? '' : substr($html, $debut, $fin - $debut);
};
Catalogue::$source = new SourceEtiquettes();
$_SERVER['HTTP_HOST'] = 'site.exemple';
$_SERVER['REMOTE_ADDR'] = '203.0.113.9';

// Fiches : film anime (Chihiro, fiche complète), deux autres films anime, un film ordinaire (fiche complète), un film
// d'animation américain, une série, une série anime.
$fiche = static function (string $media, int $tmdb, string $type, string $titre, ?string $langue, array $genres, bool $complet = false): int {
    return Db::insert('INSERT INTO oeuvres (media, tmdb_id, type, titre, annee, duree, genres, langue, affiche, fond, resume, details, votes_tmdb, complet, recupere_le)'
        . ' VALUES (?, ?, ?, ?, 2001, ?, ?, ?, ?, ?, ?, ?, 500, ?, ?)',
        [$media, $tmdb, $type, $titre, $media === 'film' ? 100 : 24, json_encode($genres, JSON_UNESCAPED_UNICODE), $langue, '/a' . $tmdb . '.jpg', '/f' . $tmdb . '.jpg',
            'Un résumé.', $complet ? '{"esprit":null}' : null, $complet ? 1 : 0, now()]);
};
$chihiro = $fiche('film', 129, 'film', 'Le Voyage de Chihiro', 'ja', ['Animation', 'Fantastique'], true);
$fiche('film', 4935, 'film', 'Le Château ambulant', 'ja', ['Animation', 'Aventure']);
$fiche('film', 8392, 'film', 'Mon voisin Totoro', 'ja', ['Animation', 'Familial']);
$leFilm = $fiche('film', 500, 'film', 'Le Film', 'fr', ['Drame'], true);
$fiche('film', 862, 'film', 'Toy Story', 'en', ['Animation', 'Comédie']);
$fiche('serie', 100, 'serie', 'La Série', 'fr', ['Drame']);
$fiche('serie', 1429, 'anime', 'L\'Attaque des Titans', 'ja', ['Animation', 'Action']);
$id = static fn (string $media, int $tmdb): int => (int) Db::run('SELECT id FROM oeuvres WHERE media = ? AND tmdb_id = ?', [$media, $tmdb])->fetchColumn();
$ligne = static fn (string $media, int $tmdb): array => Catalogue::film($tmdb) ?? [];

// Rangées de la fiche de Chihiro : « Si tu as aimé » (film anime, film ordinaire, série) et « Dans le même esprit ».
foreach ([[4935, 'film'], [500, 'film'], [100, 'serie']] as $rang => [$tmdb, $media]) {
    Db::run('INSERT INTO recommandations (source_id, rang, oeuvre_id) VALUES (?, ?, ?)', [$chihiro, $rang + 1, $id($media, $tmdb)]);
}
Db::run('INSERT INTO recommandations_lectures (source_id, essaye_le, reussi_le) VALUES (?, ?, ?)', [$chihiro, now(), now()]);
foreach ([8392, 862] as $rang => $tmdb) {
    Db::run('INSERT INTO oeuvres_liees (source_id, sorte, rang, oeuvre_id) VALUES (?, ?, ?, ?)', [$chihiro, 'similaire', $rang + 1, $id('film', $tmdb)]);
}

// ---------------------------------------------------------------- fiche (visiteur)
$html = $page('/film/129/', static fn () => OeuvresController::film('129')) ?? '';
$tete = (string) strstr((string) strstr($html, '<p class="fiche-heros__types">'), '</p>', true);
$ok($pastilles($tete) === ['Film', 'Anime'], 'fiche d\'un film anime : étiquettes Film et Anime');
$ok(str_contains($html, 'id="t-oeuvre"') && !str_contains($html, '/anime/129/'), 'fiche d\'un film anime : servie à /film/129/, jamais renvoyée vers /anime/');
$html500 = $page('/film/500/', static fn () => OeuvresController::film('500')) ?? '';
$tete500 = (string) strstr((string) strstr($html500, '<p class="fiche-heros__types">'), '</p>', true);
$ok($pastilles($tete500) === ['Film'], 'fiche d\'un film ordinaire : étiquette Film seule');

// ---------------------------------------------------------------- rangées « Si tu as aimé » et « Dans le même esprit »
$recommandes = (string) strstr((string) strstr($html, 'id="rangee-t-recommandes"'), '</ul>', true);
$similaires = (string) strstr((string) strstr($html, 'id="rangee-t-similaires"'), '</ul>', true);
$ok($pastilles($carte($recommandes, '/film/4935/')) === ['Film', 'Anime'], 'Si tu as aimé : film anime avec Film et Anime, fiche /film/4935/');
$ok($pastilles($carte($recommandes, '/film/500/')) === ['Film'], 'Si tu as aimé : film ordinaire avec Film seul');
$ok($pastilles($carte($recommandes, '/serie/100/')) === ['Série'], 'Si tu as aimé : série avec Série seule');
$ok($pastilles($carte($similaires, '/film/8392/')) === ['Film', 'Anime'], 'Dans le même esprit : film anime avec Film et Anime');
$ok($pastilles($carte($similaires, '/film/862/')) === ['Film'], 'Dans le même esprit : film d\'animation américain avec Film seul');

// ---------------------------------------------------------------- haut de l'accueil (carrousel)
$heros = View::capture('partials/oeuvres/heros', ['diapos' => [['oeuvre' => $ligne('film', 129), 'raison' => 'Pour toi'], ['oeuvre' => $ligne('film', 500), 'raison' => 'Pour toi']],
    'nom' => 'Pour toi', 'accroche' => '<h1 id="heros-titre">Salut</h1>', 'variante' => 'public', 'retour' => '/']);
$diapos = array_slice(explode('class="heros__diapo"', $heros), 1);
$meta = static fn (string $d): string => (string) strstr((string) strstr($d, '<p class="heros__meta">'), '</p>', true);
$ok(count($diapos) === 2 && $pastilles($meta($diapos[0])) === ['Film', 'Anime'], 'haut de l\'accueil : film anime avec Film et Anime');
$ok(count($diapos) === 2 && $pastilles($meta($diapos[1])) === ['Film'], 'haut de l\'accueil : film ordinaire avec Film seul');

// ---------------------------------------------------------------- tendances de l'accueil public
$decode = static fn (array $l): array => ['genres' => json_decode((string) $l['genres'], true)] + $l;
$films = [];
foreach ([500, 862, 129, 4935, 8392] as $tmdb) {
    $films[] = $decode(Db::run('SELECT * FROM oeuvres WHERE media = ? AND tmdb_id = ?', ['film', $tmdb])->fetch());
}
for ($n = 1; $n <= 6; $n++) {
    $fiche('film', 7000 + $n, 'film', 'Film ' . $n, 'fr', ['Drame']);
    $fiche('serie', 8000 + $n, 'serie', 'Série ' . $n, 'fr', ['Drame']);
}
$films = [...$films, ...array_map(static fn (int $n): array => $decode(Db::run('SELECT * FROM oeuvres WHERE media = ? AND tmdb_id = ?', ['film', 7000 + $n])->fetch()), range(1, 6))];
$series = array_map(static fn (int $n): array => $decode(Db::run('SELECT * FROM oeuvres WHERE media = ? AND tmdb_id = ?', ['serie', 8000 + $n])->fetch()), range(1, 6));
$public = View::capture('pages/accueil-public', ['films' => $films, 'series' => $series, 'une' => []]);
$rangee = static fn (string $nom): string => (string) strstr((string) strstr($public, '<h3 class="tendances__rangee">' . $nom . '</h3>'), '</ul>', true);
$ok(!str_contains($rangee('Films'), '/film/129/') && str_contains($rangee('Films'), '/film/500/') && str_contains($rangee('Films'), '/film/862/'),
    'accueil public : la rangée Films n\'a plus de film anime');
$ok(str_contains($rangee('Séries et anime'), '/film/129/') && strpos($rangee('Séries et anime'), '/serie/8003/') < strpos($rangee('Séries et anime'), '/film/129/'),
    'accueil public : un film anime rejoint la rangée Séries et anime, à son rang (fiche /film/129/)');

// ---------------------------------------------------------------- Ce soir, comparaison, profil, top
$mdp = 'quatre chats sur le toit';
foreach (['alex', 'lea'] as $p) {
    Db::insert('INSERT INTO membres (email, pseudo, age_confirme_le, password_hash, confirme_le, cree_le) VALUES (?, ?, ?, ?, ?, ?)',
        [$p . '@exemple.org', $p, now(), password_hash($mdp, PASSWORD_ARGON2ID), now(), now()]);
}
$alex = (int) Db::run('SELECT id FROM membres WHERE pseudo = ?', ['alex'])->fetchColumn();
$lea = (int) Db::run('SELECT id FROM membres WHERE pseudo = ?', ['lea'])->fetchColumn();
Db::run('INSERT INTO amities (membre_a, membre_b, demandeur_id, etat, cree_le, maj_le) VALUES (?, ?, ?, ?, ?, ?)', [min($alex, $lea), max($alex, $lea), $alex, 'acceptee', now(), now()]);
foreach ([$alex, $lea] as $m) {
    foreach ([[129, 'vu'], [500, 'vu'], [4935, 'a_voir'], [862, 'a_voir']] as [$tmdb, $statut]) {
        Db::run('INSERT INTO suivis (membre_id, media, tmdb_id, statut, maj_le, ajoute_le) VALUES (?, ?, ?, ?, ?, ?)', [$m, 'film', $tmdb, $statut, now(), now()]);
    }
    foreach ([129, 500] as $tmdb) {
        Db::run('INSERT INTO visionnages (membre_id, media, tmdb_id, passage, vu_le) VALUES (?, ?, ?, 1, ?)', [$m, 'film', $tmdb, now()]);
    }
}
Db::run('INSERT INTO tops (membre_id, liste, rang, media, tmdb_id, phrase, cree_le) VALUES (?, ?, ?, ?, ?, ?, ?), (?, ?, ?, ?, ?, ?, ?)',
    [$alex, 'mixte', 1, 'film', 129, null, now(), $alex, 'mixte', 2, 'film', 500, null, now()]);
/** filmAnime de chaque titre d'une liste, par identifiant TMDB. @param list<array<string, mixed>> $titres @return array<int, bool> */
$parTitre = static fn (array $titres): array => array_column(array_map(static fn (array $t): array => [(int) $t['tmdb_id'], $t['filmAnime'] ?? null], $titres), 1, 0);
$ok($parTitre(Amis::enCommun($alex, $lea, 6)) === [129 => true, 500 => false] || $parTitre(Amis::enCommun($alex, $lea, 6)) === [500 => false, 129 => true],
    'titres en commun (comparaison, stats d\'un ami) : film anime marqué, film ordinaire non');
$ok($parTitre(Profils::derniersVus($lea)) + [] == [129 => true, 500 => false], 'profil, derniers vus : film anime marqué, film ordinaire non');
$ok($parTitre(Comparaison::aRegarder($alex, $lea)['titres']) == [4935 => true, 862 => false], 'comparaison, à regarder ensemble : film anime marqué, film ordinaire non');
$ok($parTitre(CeSoir::proposer($alex, [], null)['titres']) == [4935 => true, 862 => false], 'Ce soir : film anime marqué, film ordinaire non');
$top = array_map(static fn (array $t): array => ['tmdb_id' => $t['tmdb_id'], 'filmAnime' => $t['oeuvre']['filmAnime'] ?? null], Top::lire($alex, 'mixte'));
$ok($parTitre($top) == [129 => true, 500 => false], 'top : film anime marqué, film ordinaire non');
$ok(Profils::enCours($lea) === [], 'profil, en cours : aucune série en cours (forme inchangée)');

// Pages rendues : comparaison et top d'alex vus par lea.
$ok(MembreAuth::connexion('lea@exemple.org', $mdp) === 'ok', 'compte lea connecté');
$vs = $page('/@alex/vs/', static fn () => App\Comparaison\ComparaisonController::vs('alex')) ?? '';
$ok($pastilles($carte($vs, '/film/129/')) === ['Film', 'Anime'] && $pastilles($carte($vs, '/film/500/')) === ['Film'], 'comparaison : Film et Anime sur le film anime, Film seul sur le film');
$cesoir = $page('/ce-soir/', static function (): void {
    $_GET = ['temps' => 'nuit'];
    App\Comparaison\ComparaisonController::ceSoir();
}) ?? '';
$texte = static fn (string $html, string $lien): string => (string) strstr((string) strstr((string) strstr($html, 'href="' . $lien . '"'), '<p class="ce-soir__duree-texte">'), '</p>', true);
$ok($pastilles($texte($cesoir, '/film/4935/')) === ['Film', 'Anime'] && $pastilles($texte($cesoir, '/film/862/')) === ['Film'], 'Ce soir : Film et Anime sur le film anime, Film seul sur le film');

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
