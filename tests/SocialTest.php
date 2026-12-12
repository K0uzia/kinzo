<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

/**
 * Tests du social (V1) : amis réciproques (F11), blocage (F40), profils et visibilité (F2), « Vu avec… » et binôme de
 * canapé (F23), sur une base SQLite temporaire avec une fausse source TMDB. Chaque droit est vérifié (403, 404) et
 * chaque réponse qui pourrait révéler un compte est comparée à celle d'un pseudo inconnu.
 * php tests/SocialTest.php (code de sortie 1 si un cas échoue).
 */

ob_start(); // session et en-têtes en ligne de commande
$base = sys_get_temp_dir() . '/social-test-' . bin2hex(random_bytes(4)) . '.sqlite';
$_ENV['APP_ENV'] = 'local';
$_ENV['APP_KEY'] = str_repeat('cd', 32); // clé de test, jamais une vraie clé
$_ENV['APP_URL'] = 'https://site.exemple';
$_ENV['DB_DSN'] = 'sqlite:' . $base;
$_ENV['IMAGES_DIR'] = $base . '-images'; // images du test (marque de panne de TMDB comprise), jamais data/images
$_ENV['TMDB_API_READ'] = '';
$_ENV['TMDB_API_KEY'] = '';
require dirname(__DIR__) . '/app/bootstrap.php';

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
use App\Social\SocialController as S;
use App\Social\VuAvec;

Migrator::run();

/** Un film (500, 120 min) et une série (100, épisodes de 30 min). */
final class SourceSociale implements Source
{
    public function collection(int $id): ?array { return null; }
    public function decouvrir(string $media, array $filtres): array { return ['page' => 1, 'total_pages' => 0, 'results' => []]; }
    public function recherche(string $texte, string $type, int $page): array { return ['page' => 1, 'total_pages' => 0, 'results' => []]; }
    public function tendances(string $media): array { return ['results' => []]; }
    public function recommandations(string $media, int $id): array { return ['results' => []]; }
    public function connus(string $media): array { return ['results' => []]; }
    public function film(int $id): ?array
    {
        return $id === 500 ? ['id' => 500, 'title' => 'Le Film', 'release_date' => '2020-01-01', 'runtime' => 120, 'genres' => [['id' => 18, 'name' => 'Drame']], 'original_language' => 'fr'] : null;
    }
    public function serie(int $id): ?array
    {
        return $id === 100 ? ['id' => 100, 'name' => 'La Série', 'first_air_date' => '2021-01-01', 'genres' => [['id' => 35, 'name' => 'Comédie']], 'original_language' => 'fr',
            'episode_run_time' => [30], 'seasons' => [['season_number' => 1, 'episode_count' => 2]]] : null;
    }
    public function saison(int $serie, int $numero): ?array
    {
        return $serie === 100 && $numero === 1 ? ['episodes' => [['episode_number' => 1, 'name' => 'Un', 'runtime' => 30, 'air_date' => '2021-01-01'], ['episode_number' => 2, 'name' => 'Deux', 'runtime' => 30, 'air_date' => '2021-01-08']]] : null;
    }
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
Catalogue::$source = new SourceSociale();
Csrf::$onReject = static function (int $statut, string $message): void {
    throw new HttpException($statut, $message);
};
$_SERVER['HTTP_HOST'] = 'site.exemple';
$_SERVER['HTTP_ORIGIN'] = 'https://site.exemple';

$mdp = 'quatre chats sur le toit';
$ids = [];
foreach (['alex' => 'public', 'lea' => 'amis', 'tom' => 'public', 'nora' => 'prive', 'sam' => 'amis', 'zoe' => 'public'] as $pseudo => $visibilite) {
    $ids[$pseudo] = Db::insert('INSERT INTO membres (email, pseudo, age_confirme_le, password_hash, confirme_le, cree_le, visibilite) VALUES (?, ?, ?, ?, ?, ?, ?)',
        [$pseudo . '@exemple.org', $pseudo, now(), password_hash($mdp, PASSWORD_ARGON2ID), now(), now(), $visibilite]);
}
// Compte jamais confirmé : traité comme un pseudo inconnu partout.
$ids['fantome'] = Db::insert('INSERT INTO membres (email, pseudo, age_confirme_le, password_hash, cree_le, visibilite) VALUES (?, ?, ?, ?, ?, ?)',
    ['fantome@exemple.org', 'fantome', now(), password_hash($mdp, PASSWORD_ARGON2ID), now(), 'public']);
['alex' => $alex, 'lea' => $lea, 'tom' => $tom, 'nora' => $nora, 'sam' => $sam, 'zoe' => $zoe] = $ids;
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
$flash = static function (): string {
    $f = Session::takeFlashes();
    return (string) ($f[0]['message'] ?? '');
};
$nbLignes = static fn (): int => (int) Db::run('SELECT COUNT(*) FROM amities')->fetchColumn();

// ---------------------------------------------------------------- pseudo saisi
$ok(Amis::pseudo(' @Lea ') === 'lea' && Amis::pseudo('a b') === null && Amis::pseudo('lé') === null && Amis::pseudo(['x']) === null && Amis::pseudo('ab') === null, 'pseudo : @ et majuscules retirés, format du pseudo exigé');

// ---------------------------------------------------------------- demande : réponse identique
$r1 = Amis::demander($alex, 'lea');
$r2 = Amis::demander($alex, 'personne');
$r3 = Amis::demander($alex, 'fantome');
$ok($r1['etat'] === 'envoyee' && $r2['etat'] === 'envoyee' && $r3['etat'] === 'envoyee', 'demande : même état pour un compte, un pseudo inconnu et un compte non confirmé');
$ok($r1['message'] === sprintf(Amis::ENVOYEE, 'lea') && $r2['message'] === sprintf(Amis::ENVOYEE, 'personne') && $r3['message'] === sprintf(Amis::ENVOYEE, 'fantome'), 'demande : même phrase, seul le pseudo saisi change');
$ok($nbLignes() === 1 && Amis::lien($alex, $lea)['etat'] === 'attente' && Amis::lien($alex, $lea)['demandeur_id'] === $alex, 'demande : une ligne en attente, rien pour un pseudo inconnu ni un compte non confirmé');
$ok(Amis::demander($alex, 'lea')['etat'] === 'envoyee' && $nbLignes() === 1, 'demande : un doublon ne crée rien et répond pareil');
$ok(array_column(Amis::recues($lea), 'pseudo') === ['alex'] && Amis::recues($alex) === [] && !Amis::sontAmis($alex, $lea), 'demande : reçue par lea seule ; pas encore amis');
$ok(Amis::demander($alex, 'alex')['etat'] === 'refuse', 'demande : son propre pseudo, refusée avec une phrase');

// ---------------------------------------------------------------- refus : son auteur n'en sait rien
$ok(Amis::repondre($lea, $alex, false) && Amis::lien($alex, $lea)['etat'] === 'refusee' && Amis::recues($lea) === [], 'refus : la demande quitte la page de lea');
$ok(Amis::demander($alex, 'lea') === ['etat' => 'envoyee', 'message' => sprintf(Amis::ENVOYEE, 'lea')] && Amis::lien($alex, $lea)['etat'] === 'refusee' && Amis::recues($lea) === [], 'refus : nouvelle demande d\'alex, même réponse, ignorée pendant 30 jours');
$ok(Profils::relation($alex, $lea) === 'envoyee' && Profils::relation($lea, $alex) === 'aucun', 'refus : alex voit toujours « Demande envoyée », lea ne voit plus rien qui attend');
Db::run('UPDATE amities SET maj_le = ? WHERE membre_a = ? AND membre_b = ?', [date('Y-m-d H:i:s', time() - 31 * 86400), min($alex, $lea), max($alex, $lea)]);
Amis::demander($alex, 'lea');
$ok(Amis::lien($alex, $lea)['etat'] === 'attente' && count(Amis::recues($lea)) === 1, 'refus : après 30 jours, une nouvelle demande arrive');

// ---------------------------------------------------------------- acceptation
$ok(!Amis::repondre($alex, $lea, true), 'accepter : l\'auteur ne peut pas accepter sa propre demande');
$ok(Amis::repondre($lea, $alex, true) && Amis::sontAmis($alex, $lea) && Amis::sontAmis($lea, $alex), 'accepter : amis réciproques');
$ok(array_column(Amis::liste($alex), 'pseudo') === ['lea'] && array_column(Amis::liste($lea), 'pseudo') === ['alex'], 'accepter : chacun dans la liste de l\'autre');
$ok(!Amis::repondre($lea, $alex, true) && !Amis::repondre($lea, $tom, true), 'accepter : aucune demande qui attend, refusé');
$ok(Amis::demander($alex, 'lea')['etat'] === 'refuse' && Amis::sontAmis($alex, $lea), 'demande : déjà amis, phrase dédiée, rien ne change');
// Demande croisée : tom a demandé alex, alex demande tom : acceptation.
Amis::demander($tom, 'alex');
$croisee = Amis::demander($alex, 'tom');
$ok($croisee['etat'] === 'amis' && Amis::sontAmis($alex, $tom), 'demande croisée : sa demande attendait, vous êtes amis');

// ---------------------------------------------------------------- compatibilité
$vu = static function (int $m, string $media, int $tmdb, ?int $s = null, ?int $e = null, string $le = '2026-11-20 20:00:00'): void {
    Db::run('INSERT INTO visionnages (membre_id, media, tmdb_id, saison, episode, passage, vu_le) VALUES (?, ?, ?, ?, ?, 1, ?)', [$m, $media, $tmdb, $s, $e, $le]);
    if (Db::run('SELECT 1 FROM suivis WHERE membre_id = ? AND media = ? AND tmdb_id = ?', [$m, $media, $tmdb])->fetchColumn() === false) {
        Db::run('INSERT INTO suivis (membre_id, media, tmdb_id, statut, passage, fois, maj_le, ajoute_le) VALUES (?, ?, ?, ?, 1, 1, ?, ?)', [$m, $media, $tmdb, 'vu', now(), now()]);
    }
};
$ok(Amis::compatibilite($alex, $lea) === null, 'compatibilité : rien vu de part et d\'autre, pas de pourcentage');
Catalogue::film(500);
Catalogue::serie(100);
$vu($alex, 'film', 500);
$vu($alex, 'film', 500);
$vu($alex, 'serie', 100, 1, 1);
$vu($alex, 'serie', 100, 1, 2);
$vu($alex, 'film', 501);
$vu($lea, 'film', 500);
$vu($lea, 'film', 777);
// Alex : 500, 100, 501 ; Léa : 500, 777. Commun : 500 ; au moins l'un : 4 titres.
$ok(Amis::compatibilite($alex, $lea) === 25 && Amis::compatibilite($lea, $alex) === 25, 'compatibilité : titres vus par les deux ÷ par au moins l\'un (1 / 4 = 25 %), revu compté une fois');

// ---------------------------------------------------------------- visibilité des profils
$ok(Profils::visible($tom, 'alex') !== null && Profils::visible($zoe, 'alex') !== null, 'profil public : visible de tout membre');
$ok(Profils::visible($alex, 'lea') !== null && Profils::visible($tom, 'lea') === null, 'profil réservé aux amis : visible d\'un ami, invisible d\'un autre membre');
Amis::demander($nora, 'alex');
Amis::repondre($alex, $nora, true);
$ok(Amis::sontAmis($alex, $nora) && Profils::visible($alex, 'nora') === null && Profils::visible($nora, 'nora') !== null, 'profil privé : invisible même d\'un ami, visible de son propriétaire');
$ok(Profils::visible($alex, 'personne') === null && Profils::visible($alex, 'fantome') === null, 'profil : pseudo inconnu ou compte non confirmé, null');

// ---------------------------------------------------------------- pages : réservées aux comptes, 404 identique
$get('/@alex/');
[, $e1] = $appeler([S::class, 'profil'], 'alex');
$get('/@personne/');
[, $e2] = $appeler([S::class, 'profil'], 'personne');
$ok($e1 !== null && $e2 !== null && $e1->status === 303 && $e2->status === 303 && str_starts_with((string) $e1->location, '/compte/connexion/') && str_starts_with((string) $e2->location, '/compte/connexion/'), 'profil sans session : renvoi vers la connexion, qu\'il existe ou non');
foreach (['amis', 'vuAvec'] as $page) {
    $get('/' . $page . '/');
    [, $e] = $appeler([S::class, $page]);
    $ok($e !== null && $e->status === 303 && str_starts_with((string) $e->location, '/compte/connexion/'), 'accès : ' . $page . ' sans session, renvoi vers la connexion');
}
$ok($connecter('tom'), 'compte tom connecté');
$statuts = [];
foreach (['personne', 'fantome', 'lea', 'nora', 'Alex', 'alex%2F..'] as $cible) {
    $get('/@' . $cible . '/');
    [, $e] = $appeler([S::class, 'profil'], $cible);
    $statuts[$cible] = $e !== null ? $e->status . ' ' . $e->getMessage() : 'affiché';
    [, $e] = $appeler([S::class, 'profilStats'], $cible);
    $statuts[$cible . '/stats'] = $e !== null ? $e->status . ' ' . $e->getMessage() : 'affiché';
}
$attendu = '404 ' . Profils::INTROUVABLE;
$ok(array_unique(array_values($statuts)) === [$attendu], 'profil et stats : inconnu, non confirmé, réservé aux amis, privé, majuscules, chemin piégé : même 404, même phrase');
$get('/@alex/');
Db::run('UPDATE suivis SET note = 7 WHERE membre_id = ? AND media = ? AND tmdb_id = ?', [$alex, 'film', 500]);
[$html, $e] = $appeler([S::class, 'profil'], 'alex');
$ok(str_contains($html, 'aria-label="Profil de alex"') && str_contains($html, 'href="/@alex/top/"') && str_contains($html, '>Comparer</a>') && str_contains($html, 'aria-current="page">Profil'), 'profil d\'un ami : onglets Profil, Stats, Top 10, Comparer (vrais liens, page courante marquée)');
$ok(substr_count($html, 'href="/@alex/vs/"') === 1, 'profil d\'un ami : « Comparer » une seule fois, dans les onglets');
$ok(str_contains($html, 'Sa note : </span><strong>3,5</strong>'), 'profil d\'un ami : sa note sur ses derniers titres vus (déjà lisible sur les fiches)');
$ok($e === null && str_contains($html, '<meta name="robots" content="noindex">') && str_contains($html, '<h1 id="t-profil">alex</h1>') && str_contains($html, 'Profil public'), 'profil public : affiché à un membre connecté, noindex');
$ok(str_contains($html, 'Dans tes amis') && !str_contains($html, 'Ajouter en ami') && str_contains($html, 'films vus') && str_contains($html, 'href="/@alex/stats/"'), 'profil d\'un ami : « Vous êtes amis », chiffres, lien vers ses stats');
$ok(str_contains($html, '>En ce moment</h2>') && str_contains($html, 'Le Film') && str_contains($html, 'href="/film/500/"') && str_contains($html, 'Vu le'), 'profil : « En ce moment », derniers titres vus, liens vers les fiches, date');
// Séries en cours montrées à qui voit le profil (décision du 2026-12-08, G) : l'ami voit où alex en est.
$statutSerie = (string) Db::run('SELECT statut FROM suivis WHERE membre_id = ? AND media = ? AND tmdb_id = ?', [$alex, 'serie', 100])->fetchColumn();
Db::run('UPDATE suivis SET statut = ? WHERE membre_id = ? AND media = ? AND tmdb_id = ?', ['en_cours', $alex, 'serie', 100]);
[$html] = $appeler([S::class, 'profil'], 'alex');
$ok(str_contains($html, 'profil-titre__encours">En cours') && str_contains($html, 'S01 É02'), 'profil d\'un ami : ses séries en cours dans « En ce moment », avec le dernier épisode vu');
Db::run('UPDATE suivis SET statut = ? WHERE membre_id = ? AND media = ? AND tmdb_id = ?', [$statutSerie, $alex, 'serie', 100]);
$ok(!str_contains($html, 'alex@exemple.org'), 'profil : aucune adresse e-mail dans la page');
[$html, $e] = $appeler([S::class, 'profilStats'], 'alex');
$ok($e === null && str_contains($html, 'Stats d&#039;alex') && str_contains($html, 'Ses genres') && str_contains($html, '<span class="profil-genres__nom">Drame</span>') && str_contains($html, 'href="/@alex/vs/"'), 'stats d\'un profil visible : chiffres et genres, en lecture seule');

[, $e] = $appeler([S::class, 'profilStats'], 'tom');
$ok($e !== null && $e->status === 303 && $e->location === '/stats/', 'stats de son propre profil : renvoi vers Mes stats (période au choix)');
// ---------------------------------------------------------------- page Amis
$ok($connecter('zoe'), 'compte zoe connecté (aucun ami)');
$get('/amis/');
[$html, $e] = $appeler([S::class, 'amis']);
$ok($e === null && str_contains($html, 'Pas encore d\'ami ici.') && str_contains($html, 'action="/amis/demander/"') && substr_count($html, 'class="bouton"') === 1 && str_contains($html, 'noindex'), 'page Amis vide : phrase, formulaire d\'ajout seule action, noindex');
$get('/@zoe/');
[$html] = $appeler([S::class, 'profil'], 'zoe');
$ok(str_contains($html, '<h2 id="t-premiers-pas">Ton profil se remplit à chaque titre coché</h2>') && str_contains($html, '<a class="bouton premiers-pas__action" href="/bienvenue/">Remplir en 2 minutes</a>')
    && str_contains($html, 'href="/amis/"') && str_contains($html, 'href="/reglages/import/"') && str_contains($html, 'premiers-pas.css') && !str_contains($html, 'profil-vide'),
    'profil vide chez soi : trois premiers pas en cartes (Remplir en bouton plein, Ajouter un ami, Importer), feuille posée');
$get('/@alex/');
[$html] = $appeler([S::class, 'profil'], 'alex');
$ok(str_contains($html, 'Ajouter en ami') && str_contains($html, 'name="retour" value="/@alex/"') && !str_contains($html, 'Dans tes amis'), 'profil public d\'un inconnu : « Ajouter en ami », retour au profil');
$ok(!str_contains($html, 'Sa note') && !str_contains($html, 'profil-eval') && !str_contains($html, 'href="/@alex/vs/"') && !str_contains($html, 'action="/amis/retirer/"'), 'profil public d\'un inconnu : ni ses notes, ni onglet Comparer, ni menu Retirer');
$ok($connecter('alex'), 'compte alex connecté');
Amis::demander($sam, 'alex');
$get('/amis/');
[$html, $e] = $appeler([S::class, 'amis']);
$ok($e === null && str_contains($html, 'Demandes reçues') && str_contains($html, '<strong class="demande__pseudo">sam</strong> veut être ton ami') && str_contains($html, 'action="/amis/accepter/"') && str_contains($html, 'action="/amis/refuser/"'), 'page Amis : demande reçue avec Accepter et Refuser');
$ok(substr_count($html, 'class="bouton ') + substr_count($html, 'class="bouton"') === 1 && str_contains($html, 'class="bouton demande__accepter"') && str_contains($html, 'class="bouton-secondaire amis-ajout__envoyer"'), 'page Amis : une demande attend, « Accepter » est le seul bouton plein');
$ok(str_contains($html, '1 demande t&#039;attend.') && !str_contains($html, '% en commun avec toi'), 'page Amis : résumé du haut, aucun pourcentage pour une demande au profil fermé');
$ok(str_contains($html, 'href="/@lea/"') && str_contains($html, '25&nbsp;%') && str_contains($html, 'en commun') && str_contains($html, 'action="/amis/retirer/"') && str_contains($html, 'href="/@lea/vs/"'), 'page Amis : ami avec lien vers son profil, compatibilité, Comparer, Retirer');
$ok(str_contains($html, 'Ton pseudo : <strong class="amis-partage__pseudo">@alex</strong>') && str_contains($html, 'data-amis-copier="alex" hidden'), 'page Amis : son propre pseudo à partager, « Copier » seulement avec JavaScript');
$ok(str_contains($html, 'Dernier vu') && str_contains($html, 'tous les deux'), 'page Amis : titres vus tous les deux et dernier titre vu (profil visible)');
$debutNora = strpos($html, 'data-amis-carte="nora"');
$nora = $debutNora === false ? '' : substr($html, $debutNora, (int) strpos($html, '</li>', $debutNora) - $debutNora);
$ok($nora !== '' && !str_contains($html, 'href="/@nora/"') && str_contains($nora, 'Profil privé') && !str_contains($nora, '&nbsp;%') && !str_contains($nora, 'Dernier vu') && !str_contains($nora, '/vs/') && str_contains($nora, 'data-commun="-1"'), 'page Amis : ami au profil privé, sans lien qui mènerait à une 404, ni pourcentage, ni dernier vu, ni comparaison');
$_GET['tri'] = 'pseudo';
[$html] = $appeler([S::class, 'amis']);
$ok(strpos($html, 'data-amis-carte="lea"') < strpos($html, 'data-amis-carte="nora"') && str_contains($html, 'href="/amis/?tri=pseudo" data-tri="pseudo" aria-current="true"'), 'page Amis : tri par pseudo, choix courant marqué');
$_GET['tri'] = '<script>';
[$html, $e] = $appeler([S::class, 'amis']);
$ok($e === null && str_contains($html, 'data-tri="commun" aria-current="true"') && !str_contains($html, '<script>'), 'page Amis : tri inconnu, tri par défaut');
unset($_GET['tri']);

// ---------------------------------------------------------------- formulaires : CSRF, session, droits
foreach (['demander', 'accepter', 'refuser', 'retirer', 'bloquer', 'debloquer', 'enregistrerVuAvec'] as $action) {
    $post(['pseudo' => 'sam', 'media' => 'film', 'id' => '500'], false);
    [, $e] = $appeler([S::class, $action]);
    $ok($e !== null && $e->status === 403 && $e->getMessage() === Csrf::REFUS, 'CSRF : ' . $action . ' sans jeton, 403 générique');
}
$_SERVER['HTTP_ORIGIN'] = 'https://autre.exemple';
$post(['pseudo' => 'sam']);
[, $e] = $appeler([S::class, 'accepter']);
$_SERVER['HTTP_ORIGIN'] = 'https://site.exemple';
$ok($e !== null && $e->status === 403 && Amis::recues($alex) !== [], 'CSRF : envoi venu d\'un autre site, 403, rien ne change');
$post(['pseudo' => 'sam']);
[, $e] = $appeler([S::class, 'accepter']);
$ok($e !== null && $e->status === 303 && $e->location === '/amis/' && Amis::sontAmis($alex, $sam) && str_contains($flash(), 'Vous êtes amis'), 'accepter : POST, amis, retour à la page Amis');
$post(['pseudo' => 'sam']);
[, $e] = $appeler([S::class, 'accepter']);
$ok($e !== null && $e->status === 404 && $e->getMessage() === Amis::INTROUVABLE, 'accepter : plus de demande qui attend, 404');
foreach (['zoe', 'personne'] as $cible) {
    $post(['pseudo' => $cible]);
    [, $e] = $appeler([S::class, 'refuser']);
    $reponses[$cible] = $e !== null ? $e->status . ' ' . $e->getMessage() : '';
}
$ok($reponses['zoe'] === $reponses['personne'] && str_starts_with($reponses['zoe'], '404'), 'refuser : demande inexistante, même 404 que le compte existe ou non');
$post(['pseudo' => 'zoe']);
[, $e] = $appeler([S::class, 'retirer']);
$ok($e !== null && $e->status === 404 && !Amis::sontAmis($alex, $zoe), 'retirer : pas amis, 404');
$post(['pseudo' => 'Pas un pseudo !']);
[, $e] = $appeler([S::class, 'demander']);
$old = Session::old('ajout-ami');
$ok($e !== null && $e->status === 303 && $e->location === '/amis/#ajout' && ($old['erreur'] ?? '') === Amis::PSEUDO_INVALIDE && ($old['pseudo'] ?? '') === 'Pas un pseudo !', 'demander : pseudo mal formé, erreur sur le champ, saisie gardée');
$post(['pseudo' => 'zoe', 'retour' => '/@zoe/']);
[, $e] = $appeler([S::class, 'demander']);
$ok($e !== null && $e->status === 303 && $e->location === '/@zoe/' && $flash() === sprintf(Amis::ENVOYEE, 'zoe'), 'demander : depuis un profil, retour au profil, phrase identique');
$post(['pseudo' => 'zoe', 'retour' => '//piege.exemple/']);
[, $e] = $appeler([S::class, 'demander']);
$ok($e !== null && $e->location === '/amis/', 'demander : retour vers un autre site ignoré');
Session::takeFlashes();

// ---------------------------------------------------------------- limite de débit
Db::run('DELETE FROM rate_limits');
$limite = null;
for ($i = 0; $i <= Amis::DEMANDES_PAR_HEURE; $i++) {
    $limite = Amis::demander($sam, 'inconnu' . $i);
}
$ok($limite['message'] === Amis::TROP && Amis::demander($sam, 'lea')['message'] === Amis::TROP, 'limite : 20 demandes par heure et par compte, la 21e refusée, compte réel ou non');
$ok(Amis::demander($tom, 'inconnu')['etat'] === 'envoyee', 'limite : un autre compte n\'est pas touché par la limite de sam');
Db::run('DELETE FROM rate_limits');
$_SERVER['REMOTE_ADDR'] = '203.0.113.9';
for ($i = 0; $i < Amis::DEMANDES_PAR_HEURE * 2; $i++) {
    Db::run('INSERT INTO rate_limits (bucket, ip, created_at) VALUES (?, ?, ?)', ['amis-demande', '203.0.113.9', now()]);
}
$ok(Amis::demander($zoe, 'inconnu')['message'] === Amis::TROP, 'limite : 40 demandes par heure et par IP, refusées au-delà');
unset($_SERVER['REMOTE_ADDR']);
Db::run('DELETE FROM rate_limits');

// ---------------------------------------------------------------- Vu avec (F23)
$ok(VuAvec::enregistrer($alex, 'film', 500, ['lea', 'tom'])['etat'] === 'ok' && array_column(VuAvec::amisDuTitre($alex, 'film', 500), 'pseudo') === ['lea', 'tom'], 'vu avec : deux amis marqués sur un film de la liste');
$ok(VuAvec::enregistrer($alex, 'film', 500, ['zoe'])['etat'] === 'refuse' && count(VuAvec::amisDuTitre($alex, 'film', 500)) === 2, 'vu avec : un membre qui n\'est pas ami, refusé, rien ne change');
$ok(VuAvec::enregistrer($alex, 'film', 9999, ['lea'])['etat'] === 'introuvable', 'vu avec : titre absent de la liste, refusé');
$ok(VuAvec::enregistrer($alex, 'serie', 100, ['lea'])['message'] === 'C\'est noté : vu avec lea.', 'vu avec : phrase de confirmation');
$b = VuAvec::binomes($alex, 'tout');
// Léa : film 500 vu deux fois (2 × 120) + série 100 (2 × 30) = 300 min sur 2 titres ; Tom : film 500, 240 min.
$ok(array_column($b, 'pseudo') === ['lea', 'tom'] && $b[0]['minutes'] === 300 && $b[0]['titres'] === 2 && $b[1]['minutes'] === 240, 'binôme : lea d\'abord (5 h sur 2 titres, revisionnage compté), puis tom');
Db::run('UPDATE visionnages SET vu_le = ? WHERE membre_id = ? AND media = ?', [(date('Y') - 1) . '-06-01 20:00:00', $alex, 'film']);
$ok(array_column(VuAvec::binomes($alex, 'annee'), 'minutes') === [60] && VuAvec::binomes($lea, 'tout') === [], 'binôme : période « cette année », l\'an dernier sort ; lea n\'a rien marqué');
$ok(VuAvec::enregistrer($alex, 'serie', 100, [])['etat'] === 'ok' && VuAvec::amisDuTitre($alex, 'serie', 100) === [], 'vu avec : tout décocher efface');
$get('/suivi/vu-avec/', ['media' => 'film', 'id' => '500', 'retour' => '/film/500/']);
[$html, $e] = $appeler([S::class, 'vuAvec']);
$ok($e === null && str_contains($html, 'Vu avec qui ?') && str_contains($html, 'value="lea" checked') && str_contains($html, 'value="sam">') && str_contains($html, 'name="retour" value="/film/500/"'), 'page Vu avec : une case par ami, cochée si marqué, retour à la fiche');
$get('/suivi/vu-avec/', ['media' => 'film', 'id' => '777']);
[, $e] = $appeler([S::class, 'vuAvec']);
$ok($e !== null && $e->status === 404, 'page Vu avec : titre hors de ma liste (dans celle de lea), 404');
$get('/suivi/vu-avec/', ['media' => 'livre', 'id' => '1']);
[, $e] = $appeler([S::class, 'vuAvec']);
$ok($e !== null && $e->status === 400, 'page Vu avec : paramètres invalides, 400');
$post(['media' => 'film', 'id' => '500', 'avec' => ['sam'], 'retour' => '/film/500/']);
[, $e] = $appeler([S::class, 'enregistrerVuAvec']);
$ok($e !== null && $e->status === 303 && $e->location === '/film/500/' && array_column(VuAvec::amisDuTitre($alex, 'film', 500), 'pseudo') === ['sam'], 'vu avec : POST, remplacé par sam, retour à la fiche');
$post(['media' => 'film', 'id' => '500', 'avec' => ['zoe']]);
[, $e] = $appeler([S::class, 'enregistrerVuAvec']);
$ok($e !== null && $e->status === 400, 'vu avec : POST avec un non-ami, 400');
$post(['media' => 'film', 'id' => '500', 'avec' => 'sam']);
[, $e] = $appeler([S::class, 'enregistrerVuAvec']);
$ok($e !== null && $e->status === 400, 'vu avec : champ mal formé, 400');
Session::takeFlashes();
// Ligne posée dans « Ton suivi » (la note est dans la carte « Ta note et ton avis » depuis le 2026-12-08).
$note = VuAvec::ligne('film', 500, '/film/500/', 'Le Film');
$ok(str_contains($note, 'Vu avec sam.') && preg_match('~<details class="vu-avec-volet" id="vu-avec-film-500" data-fenetre-titre="Vu avec qui \?">\s*<summary class="lien vu-avec-volet__ouvrir">Modifier<span class="sr"> avec qui tu as vu Le Film</span></summary>\s*<form class="vu-avec-volet__form" method="post" action="/suivi/vu-avec/">~', $note) === 1
    && str_contains($note, 'name="retour" value="/film/500/"') && str_contains($note, 'value="sam" checked') && str_contains($note, 'value="lea">') && !str_contains($note, 'href="/suivi/vu-avec/'),
    'fiche : ligne « Vu avec sam », formulaire dans un volet ouvert en fenêtre (une case par ami, cochée si marqué), sans changer de page');
$ok(str_contains($note, '<p class="message message--fait vu-avec-ligne__message" role="status" tabindex="-1" autofocus>') && str_contains($note, 'C&#039;est noté : vu avec sam.</p>') && Session::takeFlashes() === [],
    'vu avec : confirmation posée sous la ligne de la fiche (retour sur la fiche), pas sous le titre de la page');
$ok(!str_contains(VuAvec::ligne('film', 500, '/film/500/', 'Le Film'), 'est noté'), 'vu avec : confirmation lue une seule fois');
$get('/stats/');
[$html] = $appeler([App\Suivi\PagesController::class, 'stats']);
$ok(str_contains($html, 'Ton binôme de canapé') && str_contains($html, 'href="' . asset('/assets/css/social.css') . '"'), 'Mes stats : bloc du binôme de canapé');

// ---------------------------------------------------------------- blocage
VuAvec::enregistrer($alex, 'film', 500, ['tom']);
VuAvec::enregistrer($tom, 'film', 500, []);
Db::run('INSERT INTO suivis (membre_id, media, tmdb_id, statut, passage, fois, maj_le, ajoute_le) VALUES (?, ?, ?, ?, 1, 1, ?, ?)', [$tom, 'serie', 100, 'vu', now(), now()]);
VuAvec::enregistrer($tom, 'serie', 100, ['alex']);
$ok($connecter('tom'), 'compte tom connecté');
$post(['pseudo' => 'alex']);
[, $e] = $appeler([S::class, 'bloquer']);
$ok($e !== null && $e->status === 303 && Amis::aBloque($tom, $alex) && !Amis::sontAmis($alex, $tom), 'bloquer : amitié rompue, blocage posé');
Session::takeFlashes();
$ok(VuAvec::amisDuTitre($alex, 'film', 500) === [] && (int) Db::run('SELECT COUNT(*) FROM vu_avec WHERE (membre_id = ? AND ami_id = ?) OR (membre_id = ? AND ami_id = ?)', [$alex, $tom, $tom, $alex])->fetchColumn() === 0, 'bloquer : les « vu avec » entre eux effacés dans les deux sens');
$ok(Profils::visible($alex, 'tom') === null && Profils::visible($tom, 'alex') === null, 'bloquer : les deux profils publics deviennent invisibles l\'un pour l\'autre');
$avant = $nbLignes();
$rb = Amis::demander($alex, 'tom');
$ok($rb === ['etat' => 'envoyee', 'message' => sprintf(Amis::ENVOYEE, 'tom')] && $nbLignes() === $avant && Amis::recues($tom) === [], 'bloquer : la demande du membre bloqué répond comme un pseudo inconnu et n\'arrive pas');
$ok(str_contains(Amis::demander($tom, 'alex')['message'], 'Débloque-le d\'abord'), 'bloquer : celui qui bloque doit débloquer avant de demander');
$post(['pseudo' => 'personne']);
[, $e] = $appeler([S::class, 'bloquer']);
$ok($e !== null && $e->status === 303 && str_contains($flash(), 'personne est bloqué') && Amis::bloques($tom) !== [] && count(Amis::bloques($tom)) === 1, 'bloquer : pseudo inconnu, même réponse, rien d\'enregistré');
$get('/amis/');
[$html] = $appeler([S::class, 'amis']);
$ok(str_contains($html, 'Membres bloqués') && str_contains($html, 'action="/amis/debloquer/"'), 'page Amis : membres bloqués, Débloquer');
$post(['pseudo' => 'zoe']);
[, $e] = $appeler([S::class, 'debloquer']);
$ok($e !== null && $e->status === 404, 'débloquer : membre non bloqué, 404');
$post(['pseudo' => 'alex']);
[, $e] = $appeler([S::class, 'debloquer']);
$ok($e !== null && $e->status === 303 && !Amis::bloque($alex, $tom) && !Amis::sontAmis($alex, $tom) && Profils::visible($tom, 'alex') !== null, 'débloquer : profil de nouveau visible, sans amitié rendue');

// ---------------------------------------------------------------- retirer
$ok($connecter('alex'), 'compte alex connecté');
VuAvec::enregistrer($alex, 'film', 500, ['lea']);
$post(['pseudo' => 'lea']);
[, $e] = $appeler([S::class, 'retirer']);
$ok($e !== null && $e->status === 303 && !Amis::sontAmis($alex, $lea) && Amis::lien($alex, $lea) === null && VuAvec::amisDuTitre($alex, 'film', 500) === [], 'retirer : plus amis, ligne et « vu avec » effacés');
$ok(Profils::visible($alex, 'lea') === null, 'retirer : le profil réservé aux amis redevient invisible');

// ---------------------------------------------------------------- export et suppression du compte
Amis::demander($alex, 'zoe');
$export = Amis::exporter($alex);
$ok(array_column($export['amis'], 'pseudo') === ['nora', 'sam'] && array_column($export['demandes_envoyees'], 'pseudo') === ['zoe'] && $export['vu_avec'] === [], 'export : amis, demandes envoyées, « vu avec »');
$ok(!str_contains((string) json_encode($export), '@exemple.org'), 'export : aucune adresse e-mail d\'un autre membre');
Db::run('DELETE FROM membres WHERE id = ?', [$sam]);
$ok(array_column(Amis::liste($alex), 'pseudo') === ['nora'] && (int) Db::run('SELECT COUNT(*) FROM amities WHERE membre_a = ? OR membre_b = ?', [$sam, $sam])->fetchColumn() === 0, 'suppression d\'un compte : ses amitiés partent avec lui (cascade)');

// ---------------------------------------------------------------- routes
$router = require dirname(__DIR__) . '/app/routes.php';
$ok($router->has('/@alex/') && $router->has('/@alex/stats/') && $router->has('/amis/') && $router->has('/amis/demander/', 'POST') && $router->has('/suivi/vu-avec/', 'POST') && !$router->has('/amis/demander/'), 'routes : profils, amis, formulaires en POST seulement');
$ok(isset(MembreAuth::$exports['social']), 'routes : données sociales jointes à l\'export du compte');

// ---------------------------------------------------------------- nettoyage
set_error_handler(static fn (): bool => true);
foreach (glob($base . '*') ?: [] as $f) {
    unlink($f);
}
restore_error_handler();
ob_end_flush();
fwrite(STDOUT, ($echecs === 0 ? 'Tous les cas passent.' : "$echecs cas en échec.") . PHP_EOL);
exit($echecs === 0 ? 0 : 1);
