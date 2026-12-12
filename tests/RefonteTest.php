<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

/**
 * Refonte des parcours, gros changements (décision du 2026-12-08, docs/maquettes/refonte-parcours/) sur une base SQLite
 * temporaire, sans appel réseau. php tests/RefonteTest.php (code de sortie 1 si un cas échoue).
 * Couvre : en-tête de 5 entrées et lien direct vers la recherche, plus de volet « Menu » ; barre du bas (Accueil, Ma
 * liste, Découvrir, Amis, Moi) ; entrée de l'espace courante sur toutes ses pages ; sous-navigation Ma liste ; Ce soir
 * pour tous et sous-onglet de Ma liste avec la barre du bas (décision du 2026-12-09) ; menu du compte courant sur les
 * sous-pages de son rattachement.
 */

ob_start(); // session et en-têtes en ligne de commande
$base = sys_get_temp_dir() . '/refonte-test-' . bin2hex(random_bytes(4)) . '.sqlite';
$_ENV['APP_ENV'] = 'local';
$_ENV['APP_KEY'] = str_repeat('ef', 32); // clé de test, jamais une vraie clé
$_ENV['APP_URL'] = 'https://site.exemple';
$_ENV['DB_DSN'] = 'sqlite:' . $base;
$_ENV['IMAGES_DIR'] = $base . '-images'; // images du test (marque de panne de TMDB comprise), jamais data/images
$_ENV['TMDB_API_READ'] = '';
$_ENV['TMDB_API_KEY'] = '';
require dirname(__DIR__) . '/app/bootstrap.php';
require __DIR__ . '/admin-zone.php';

use App\Calendrier\CalendrierController;
use App\Communaute\CommunauteController;
use App\Core\Db;
use App\Defis\DefisController;
use App\Listes\ListesController;
use App\Core\HttpException;
use App\Core\Migrator;
use App\Legal\LegalController;
use App\Membre\MembreAuth;
use App\Oeuvres\Catalogue;
use App\Oeuvres\Source;
use App\Suivi\GesteAttente;

Migrator::run();

/** Fausse source : un film (500) et une série (100), sans réseau. */
final class SourceRefonte implements Source
{
    public function recherche(string $texte, string $type, int $page): array { return ['page' => 1, 'total_pages' => 0, 'results' => []]; }
    public function tendances(string $media): array { return ['results' => []]; }
    public function connus(string $media): array { return ['results' => []]; }
    public function recommandations(string $media, int $id): array { return ['results' => []]; }
    public function collection(int $id): ?array { return null; }
    public function decouvrir(string $media, array $filtres): array { return ['page' => 1, 'total_pages' => 0, 'results' => []]; }
    public function image(string $chemin, string $taille): ?string { return null; }
    public function film(int $id): ?array
    {
        return $id !== 500 ? null : ['id' => 500, 'title' => 'Le Film', 'release_date' => '2020-01-01', 'runtime' => 110, 'genres' => [['id' => 18, 'name' => 'Drame']], 'original_language' => 'fr'];
    }
    public function serie(int $id): ?array
    {
        return $id !== 100 ? null : ['id' => 100, 'name' => 'La Série', 'first_air_date' => '2021-01-01', 'status' => 'Returning Series', 'genres' => [['id' => 18, 'name' => 'Drame']],
            'original_language' => 'fr', 'episode_run_time' => [], 'seasons' => [['season_number' => 1, 'episode_count' => 2]]];
    }
    public function saison(int $serie, int $numero): ?array
    {
        return $numero !== 1 ? null : ['episodes' => [['episode_number' => 1, 'name' => 'Un', 'runtime' => 30, 'air_date' => '2021-01-01'], ['episode_number' => 2, 'name' => 'Deux', 'runtime' => 30, 'air_date' => '2021-01-08']]];
    }
}
Catalogue::$source = new SourceRefonte();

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
/** Page rendue à une adresse (REQUEST_URI posé, requête GET). */
$page = static function (string $adresse, callable $action, array $get = []) use ($appeler): array {
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_SERVER['REQUEST_URI'] = $adresse . ($get !== [] ? '?' . http_build_query($get) : '');
    $_GET = $get;
    $_POST = [];
    return $appeler($action);
};
/** Partie d'une page entre deux marques (en-tête, barre du bas). */
$entre = static fn (string $html, string $debut, string $fin): string => (string) strstr((string) strstr($html, $debut), $fin, true);
$_SERVER['HTTP_HOST'] = 'site.exemple';
$mdp = 'quatre chats sur le toit';
foreach (['alex', 'lea', 'max'] as $p) {
    Db::insert('INSERT INTO membres (email, pseudo, age_confirme_le, password_hash, confirme_le, cree_le) VALUES (?, ?, ?, ?, ?, ?)',
        [$p . '@exemple.org', $p, now(), password_hash($mdp, PASSWORD_ARGON2ID), now(), now()]);
}
$ok(MembreAuth::connexion('alex@exemple.org', $mdp) === 'ok', 'compte alex connecté');

// ---------------------------------------------------------------- A et D : en-tête, barre du bas
[$html] = $page('/plan-du-site/', [LegalController::class, 'plan']);
$menu = $entre($html, '<nav class="menu"', '</nav>');
preg_match_all('#<a href="([^"]+)"[^>]*>([^<]+)#', $menu, $m);
$ok(array_combine($m[1], $m[2]) === ['/' => 'Accueil', '/liste/' => 'Ma liste', '/ce-soir/' => 'Ce soir', '/incontournables/' => 'Découvrir', '/amis/' => 'Amis', '/recherche/' => 'Recherche'],
    'en-tête : Accueil, Ma liste, Ce soir, Découvrir, Amis, et le lien direct vers la page de recherche');
$ok(str_contains($html, 'href="/recherche/" aria-label="Rechercher" data-recherche-ouvrir'), 'en-tête : la loupe reste (fenêtre de recherche)');
$ok(!str_contains($html, 'menu-mobile') && !str_contains($html, 'Toutes mes pages'), 'en-tête : plus de volet « Menu »');
$bas = $entre($html, '<nav class="onglets"', '</nav>');
preg_match_all('#<a href="([^"]+)"[^>]*>.*?<span>([^<]+)</span></a>#s', $bas, $m);
$ok(array_combine($m[1], $m[2]) === ['/' => 'Accueil', '/liste/' => 'Ma liste', '/incontournables/' => 'Découvrir', '/amis/' => 'Amis', '/@alex/' => 'Moi'],
    'barre du bas : Accueil, Ma liste, Découvrir, Amis, Moi (vers son profil), sans Recherche');
$ok(str_contains($bas, 'onglets__avatar'), 'barre du bas : « Moi » porte l\'avatar dessiné');
$ok(str_contains($html, '<body class="avec-onglets">') && strpos($html, '<body class="avec-onglets">') < strpos($html, '<div class="defile">'),
    'barre du bas : mise en page du téléphone marquée sur le body dès le début de la page (les onglets arrivent en fin de page)');
$ok(str_contains($html, '<summary class="avatar" aria-label="Menu du compte">') && str_contains($html, '>Mon profil</a>') && str_contains($html, '>Se déconnecter</button>'),
    'menu du compte de l\'avatar gardé');

// ---------------------------------------------------------------- Ce soir pour tous, sous-onglet de Ma liste (2026-12-09)
$ok(App\Social\Amis::ids((int) Db::run('SELECT id FROM membres WHERE pseudo = ?', ['alex'])->fetchColumn()) === [] &&str_contains($menu, '<a href="/ce-soir/">Ce soir'), 'en-tête : Ce soir pour un membre sans ami');
[$html, $e] = $page('/ce-soir/', [App\Comparaison\ComparaisonController::class, 'ceSoir']);
$ok($e === null && str_contains($entre($html, '<nav class="menu"', '</nav>'), '<a href="/ce-soir/" aria-current="page">Ce soir')
    && !str_contains($entre($html, '<nav class="menu"', '</nav>'), '<a href="/liste/" aria-current'),
    '/ce-soir/ : « Ce soir » courante dans l\'en-tête du grand écran, « Ma liste » non');
$ok(str_contains($entre($html, '<nav class="onglets"', '</nav>'), '<a href="/liste/" aria-current="true">'), '/ce-soir/ : « Ma liste » courante dans la barre du bas');
$sous = $entre($html, '<nav class="conteneur sous-nav sous-nav--centree sous-nav--telephone" aria-label="Ma liste">', '</nav>');
preg_match_all('#<a href="([^"]+)"#', $sous, $m);
$ok($m[1] === ['/liste/', '/calendrier/', '/ce-soir/'] && str_contains($sous, '<li class="sous-nav__telephone"><a href="/ce-soir/" aria-current="page">Ce soir</a>'),
    '/ce-soir/ : sous-navigation Ma liste (avec la barre du bas seulement), centrée, Ce soir courant');
[$html] = $page('/calendrier/', [CalendrierController::class, 'page']);
$ok(str_contains($html, '<li class="sous-nav__telephone"><a href="/ce-soir/">Ce soir</a></li>') && str_contains($entre($html, '<nav class="onglets"', '</nav>'), '<a href="/liste/" aria-current="true">'),
    'calendrier : sous-onglet Ce soir (barre du bas seulement), « Ma liste » courante dans la barre du bas');

// ---------------------------------------------------------------- menu du compte : rattachement par entrée
$compte = static fn (string $html): string => $entre($html, '<nav aria-label="Mon compte">', '</nav>');
[$html] = $page('/compte/suppression/', [App\Membre\MembreController::class, 'suppression']);
$ok(str_contains($compte($html), '<a href="/reglages/" aria-current="true">Réglages</a>') && !str_contains($compte($html), '<a href="/@alex/" aria-current'),
    '/compte/suppression/ : « Réglages » courante dans le menu du compte');
$ok(str_contains($entre($html, '<nav class="onglets"', '</nav>'), '<a href="/@alex/" aria-current="true">'), '/compte/suppression/ : « Moi » courante dans la barre du bas');
[$html] = $page('/stats/', [App\Suivi\PagesController::class, 'stats']);
$ok(str_contains($compte($html), '<a href="/@alex/" aria-current="true">Mon profil</a>') && !str_contains($compte($html), '<a href="/reglages/" aria-current'),
    '/stats/ : « Mon profil » courante dans le menu du compte');
$ok(App\Navigation\Navigation::rubrique('/@alex/top/', 'alex') === 'profil' && App\Navigation\Navigation::rubrique('/stats/wrapped/2026/', 'alex') === 'profil'
    && App\Navigation\Navigation::rubrique('/@lea/top/', 'alex') === 'amis' && App\Navigation\Navigation::rubrique('/reglages/import/', 'alex') === 'reglages'
    && App\Navigation\Navigation::rubrique('/admin/signalements/', 'alex') === 'administration' && App\Navigation\Navigation::rubrique('/mentions/', 'alex') === null,
    'rubriques : section Moi (top, récap) au profil, profil d\'un ami dans Amis, import aux Réglages, Administration à part, pages légales sans rubrique');
App\Communaute\Moderation::poserAdmin('alex', true);
$alex = (int) App\Core\Db::run('SELECT id FROM membres WHERE pseudo = ?', ['alex'])->fetchColumn();
$ok(ouvrir_zone_admin($alex, $mdp), 'administration : second facteur enrôlé, zone ouverte');
[$html, $e] = $page('/admin/signalements/', [App\Communaute\ModerationController::class, 'page']);
$ok($e === null && !str_contains($html, '<nav aria-label="Mon compte">') && str_contains($html, '<a class="adm-nav__lien" href="/admin/signalements/" aria-current="page">'),
    '/admin/signalements/ : coquille de l\'administration (rubrique courante), sans l\'en-tête ni le menu du compte du site');
[$html] = $page('/calendrier/', [CalendrierController::class, 'page']);
$ok(preg_match('#<a href="/admin/">Administration( \(\d+ alertes?\))?</a>#', $compte($html)) === 1, 'site : « Administration » dans le menu du compte de l\'administrateur (avec le nombre d\'alertes)');
App\Communaute\Moderation::poserAdmin('alex', false);

[$html] = $page('/calendrier/', [CalendrierController::class, 'page']);
$ok(str_contains($entre($html, '<nav class="menu"', '</nav>'), '<a href="/liste/" aria-current="true">Ma liste'), 'calendrier : « Ma liste » courante dans l\'en-tête (même espace)');
$ok(str_contains($html, 'class="conteneur sous-nav" aria-label="Ma liste"'), 'calendrier : sous-navigation Ma liste');
$ok(str_contains($html, '<a href="/calendrier/" aria-current="page">Calendrier'), 'calendrier : onglet Calendrier courant');
$ok(preg_match('#<li><a href="/">Accueil</a></li>\s*<li><a href="/liste/">Ma liste</a></li>#', $html) === 1, 'calendrier : fil d\'Ariane « Accueil › Ma liste › Calendrier »');

// ---------------------------------------------------------------- B : Défis rangé sous Découvrir
foreach ([['/incontournables/', [ListesController::class, 'index'], 'Incontournables'], ['/explorer/', [CommunauteController::class, 'explorer'], 'Listes des membres'], ['/defis/', [DefisController::class, 'index'], 'Défis']] as [$adresse, $action, $nom]) {
    [$html, $e] = $page($adresse, $action);
    $sous = $entre($html, '<nav class="conteneur sous-nav" aria-label="Découvrir">', '</nav>');
    preg_match_all('#<a href="([^"]+)"#', $sous, $m);
    $ok($e === null && $m[1] === ['/incontournables/', '/explorer/', '/defis/'] && str_contains($sous, '<a href="' . $adresse . '" aria-current="page">' . $nom),
        $adresse . ' : sous-navigation Découvrir (Incontournables, Listes des membres, Défis), onglet courant marqué');
    $ok(str_contains($entre($html, '<nav class="menu"', '</nav>'), '<a href="/incontournables/"' . ($adresse === '/incontournables/' ? ' aria-current="page"' : ' aria-current="true"') . '>Découvrir'),
        $adresse . ' : « Découvrir » courante dans l\'en-tête');
}
$ok(!str_contains($entre($html, '<nav class="menu"', '</nav>'), '/defis/'), 'en-tête : « Défis » n\'y est plus (rangé sous Découvrir)');

// ---------------------------------------------------------------- I : nom de la page /explorer/
[$html] = $page('/explorer/', [CommunauteController::class, 'explorer']);
$ok(str_contains($html, '<title>Listes des membres · Kinzo</title>') && str_contains($html, '<h1>Listes des membres</h1>') && !preg_match('#>\s*Explorer\s*<#', $html),
    '/explorer/ : « Listes des membres » (titre, h1, fil d\'Ariane), plus aucun « Explorer » à l\'écran');
[$html] = $page('/plan-du-site/', [LegalController::class, 'plan']);
$ok(str_contains($html, 'href="/explorer/">Listes des membres</a>') && str_contains($html, '>Mon suivi</h2>') && str_contains($html, 'href="/@alex/favoris/">Mes favoris</a>'),
    'plan du site d\'un membre : les quatre espaces, « Listes des membres », favoris du profil');

// ---------------------------------------------------------------- F : favoris d'un profil
$id = static fn (string $p): int => (int) Db::run('SELECT id FROM membres WHERE pseudo = ?', [$p])->fetchColumn();
[, $e] = $page('/favoris/', [CommunauteController::class, 'favoris'], ['type' => 'film']);
$ok($e !== null && $e->status === 301 && $e->location === '/@alex/favoris/?type=film', '/favoris/ : 301 vers /@alex/favoris/ pour le membre, filtre gardé');
[$html, $e] = $page('/@alex/favoris/', static fn () => CommunauteController::favorisProfil('alex'));
$ok($e === null && str_contains($html, '>Mes favoris</h1>') && str_contains($html, 'Rien de côté pour l\'instant') && str_contains($html, '<a href="/@alex/favoris/" aria-current="page">'),
    '/@alex/favoris/ chez soi : « Mes favoris », tête et onglet courant du profil');
[, $e] = $page('/@lea/favoris/', static fn () => CommunauteController::favorisProfil('lea'));
$ok($e !== null && $e->status === 404, '/@lea/favoris/ : profil réservé aux amis, 404 pour un membre qui n\'est pas son ami');
[, $e] = $page('/@inconnu/favoris/', static fn () => CommunauteController::favorisProfil('inconnu'));
$ok($e !== null && $e->status === 404 && $e->getMessage() === App\Social\Profils::INTROUVABLE, '/@inconnu/favoris/ : même 404 qu\'un profil fermé');
App\Social\Amis::demander($id('alex'), 'lea');
App\Social\Amis::repondre($id('lea'), $id('alex'), true);
[$html, $e] = $page('/@lea/favoris/', static fn () => CommunauteController::favorisProfil('lea'));
$ok($e === null && str_contains($html, '>Favoris de lea</h1>') && str_contains($html, 'lea n\'a encore rien mis de côté') && str_contains($html, '<a href="/@lea/vs/">Comparer'),
    '/@lea/favoris/ entre amis : « Favoris de lea », état vide propre, onglets d\'un ami');
$ok(str_contains($entre($html, '<nav class="menu"', '</nav>'), '<a href="/amis/" aria-current="true">Amis'), 'favoris d\'un ami : « Amis » courante dans l\'en-tête');
Db::run("UPDATE membres SET visibilite = 'prive' WHERE pseudo = 'lea'");
[, $e] = $page('/@lea/favoris/', static fn () => CommunauteController::favorisProfil('lea'));
$ok($e !== null && $e->status === 404, '/@lea/favoris/ : profil devenu privé, 404 même pour un ami');
Db::run("UPDATE membres SET visibilite = 'amis' WHERE pseudo = 'lea'");

// ---------------------------------------------------------------- G : confidentialité à jour
$amis = (string) (array_values(array_filter((array) config('legal.traitements'), static fn (array $t): bool => $t['nom'] === 'Tes amis'))[0]['finalite'] ?? '');
$listesTexte = (string) (array_values(array_filter((array) config('legal.traitements'), static fn (array $t): bool => $t['nom'] === 'Tes listes, favoris et votes'))[0]['finalite'] ?? '');
$ok(str_contains($amis, 'ce que tu regardes en ce moment (tes séries et anime en cours') && str_contains($listesTexte, 'page Listes des membres') && !str_contains($listesTexte, 'Explorer'),
    'confidentialité : séries en cours montrées selon la visibilité du profil, page Listes des membres nommée');

// ---------------------------------------------------------------- H : geste gardé pendant l'inscription
$ok(GesteAttente::depuis('vu', '/film/500/') === ['geste' => 'vu', 'media' => 'film', 'tmdb' => 500, 'retour' => '/film/500/']
    && GesteAttente::depuis('vu', '/serie/100/')['geste'] === 'ajout' && GesteAttente::depuis('ajout', '/anime/100/')['media'] === 'serie',
    'geste : Vu d\'un film, Vu d\'une série rangé en Ajouter (épisodes inconnus), anime lu comme une série');
$ok(GesteAttente::depuis('supprimer', '/film/500/') === null && GesteAttente::depuis('vu', '/recherche/') === null && GesteAttente::depuis('vu', '//autre.exemple/film/500/') === null
    && GesteAttente::depuis('vu', '/film/500/?x=1') === null && GesteAttente::depuis(['vu'], '/film/500/') === null,
    'geste : inconnu, page qui n\'est pas une fiche, adresse piégée ou tableau refusés');
$ok(GesteAttente::lien('vu', '/film/500/') === '/compte/inscription/?retour=%2Ffilm%2F500%2F&geste=vu' && GesteAttente::lien('vu', '/recherche/') === '/compte/inscription/?retour=%2Frecherche%2F',
    'geste : lien de création de compte qui le porte, sans geste hors d\'une fiche');
MembreAuth::deconnexion();
$avantSuivis = (int) Db::run('SELECT COUNT(*) FROM suivis')->fetchColumn();
[$html] = $page('/film/500/', static fn () => App\Oeuvres\OeuvresController::film('500'));
$ok(str_contains($html, 'href="/compte/inscription/?retour=%2Ffilm%2F500%2F&amp;geste=vu" data-geste-titre="Crée ton compte pour cocher Le Film"')
    && str_contains($html, 'data-geste-annonce="Ton « Vu » sur Le Film sera fait dès que tu auras confirmé ton adresse."') && str_contains($html, '&amp;geste=note" data-geste-titre="Crée ton compte pour noter Le Film"'),
    'fiche, visiteur : Vu, Ajouter, Noter mènent à la création de compte avec le geste, titre et phrase de la fenêtre');
$ok(str_contains($html, '<input type="hidden" name="geste" value="">') && str_contains($html, 'data-compte-annonce hidden'), 'fenêtre du compte : champ du geste vide et phrase cachée, remplis par le lien ouvert');
[$html] = $page('/compte/inscription/', [App\Membre\MembreController::class, 'inscription'], ['retour' => '/film/500/', 'geste' => 'vu']);
$ok(str_contains($html, '<input type="hidden" name="geste" value="vu">') && str_contains($html, 'Ton « Vu » sur Le Film sera fait dès que tu auras confirmé ton adresse.'),
    'page Créer ton compte (sans JavaScript) : geste gardé dans le formulaire, phrase qui l\'annonce');
$ok((int) Db::run('SELECT COUNT(*) FROM suivis')->fetchColumn() === $avantSuivis && GesteAttente::attente() === null, 'GET avec ?geste= : rien coché, rien gardé (le geste ne part qu\'avec le formulaire envoyé)');

Db::insert('INSERT INTO membres (email, pseudo, age_confirme_le, password_hash, confirme_le, cree_le) VALUES (?, ?, ?, ?, ?, ?)',
    ['neuf@exemple.org', 'neuf', now(), password_hash($mdp, PASSWORD_ARGON2ID), now(), now()]);
$neuf = $id('neuf');
GesteAttente::garder('vu', '/film/500/');
$ok(GesteAttente::attente()['geste'] === 'vu', 'inscription envoyée : geste gardé dans la session de ce navigateur');
[$html] = $page('/compte/inscription/', [App\Membre\MembreController::class, 'inscription'], ['envoye' => '1', 'retour' => '/film/500/']);
$ok(str_contains($html, 'Regarde tes e-mails') && str_contains($html, 'Ton « Vu » sur Le Film sera fait'), '« Regarde tes e-mails » : le geste à venir est annoncé');
$_SESSION['geste'] = null;
$suite = GesteAttente::appliquer($neuf);
$ligne = Db::run('SELECT statut FROM suivis WHERE membre_id = ? AND media = ? AND tmdb_id = ?', [$neuf, 'film', 500])->fetchColumn();
$ok($suite === '/film/500/' && $ligne === 'vu' && ($_SESSION['geste']['message'] ?? '') === 'C\'est noté : Le Film est coché.' && is_string($_SESSION['geste']['jeton'] ?? null)
    && ($_SESSION['geste']['lien']['href'] ?? '') === '/bienvenue/', 'confirmation : film coché, retour sur sa fiche, « C\'est noté : Le Film est coché. », Annuler et Remplir ma liste');
$ok(GesteAttente::appliquer($neuf) === null && (int) Db::run('SELECT COUNT(*) FROM visionnages WHERE membre_id = ?', [$neuf])->fetchColumn() === 1, 'geste appliqué une seule fois');
GesteAttente::garder('ajout', '/serie/100/');
$_SESSION['membre-geste']['expire'] = time() - 1;
$ok(GesteAttente::appliquer($neuf) === null && Db::run('SELECT 1 FROM suivis WHERE membre_id = ? AND media = ? AND tmdb_id = ?', [$neuf, 'serie', 100])->fetchColumn() === false, 'geste de plus de 48 heures : oublié, rien fait');
GesteAttente::garder('vu', '/serie/100/');
$ok(GesteAttente::appliquer($neuf) === '/serie/100/' && Db::run('SELECT statut FROM suivis WHERE membre_id = ? AND media = ? AND tmdb_id = ?', [$neuf, 'serie', 100])->fetchColumn() === 'a_voir'
    && str_contains((string) ($_SESSION['geste']['message'] ?? ''), 'La Série est dans Ma liste'), 'Vu d\'une série : ajoutée à Ma liste (À voir)');
App\Core\Session::takeFlashes();
GesteAttente::garder('note', '/film/500/');
$ok(GesteAttente::appliquer($neuf) === '/film/500/#note-500' && str_contains((string) (App\Core\Session::takeFlashes()[0]['message'] ?? ''), 'Mets ta note à Le Film juste ici'), 'Noter : retour sur la note de la fiche, phrase qui y invite');

// ---------------------------------------------------------------- nettoyage
set_error_handler(static fn (): bool => true);
foreach (glob($base . '*') ?: [] as $fichier) {
    unlink($fichier);
}
restore_error_handler();
ob_end_flush();
fwrite(STDOUT, ($echecs === 0 ? 'Tous les cas passent.' : $echecs . ' cas en échec.') . PHP_EOL);
exit($echecs === 0 ? 0 : 1);
