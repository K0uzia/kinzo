<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

/**
 * Tests des notes, avis, réactions et du top 10 (V1 : F37 à F40), sur une base SQLite temporaire avec une fausse source
 * TMDB : aucun appel réseau. php tests/AvisTest.php (code de sortie 1 si un cas échoue).
 * Couvre : nettoyage et plafonds des textes, droits de lecture (ami, non-ami, profil public, privé, blocage), écriture,
 * modification et suppression d'un avis, note d'une saison et moyenne de Kinzo (seuil), moyenne des amis, spoilers
 * repliés puis montrés à qui a tout vu (F26), « j'aime » et réponses (droits, doublons, blocage), suppression d'une
 * réponse (auteur, auteur de l'avis, tiers refusé), limites de débit, stats par genre et « toi vs tes amis », top 10
 * (genre, liste, plafond, ordre, phrase, retrait, accès comme le profil), pages et formulaires (CSRF, session, 404
 * identique), échappement, export et suppression du compte.
 */

ob_start(); // session et en-têtes en ligne de commande
$base = sys_get_temp_dir() . '/avis-test-' . bin2hex(random_bytes(4)) . '.sqlite';
$_ENV['APP_ENV'] = 'local';
$_ENV['APP_KEY'] = str_repeat('ab', 32); // clé de test, jamais une vraie clé
$_ENV['APP_URL'] = 'https://site.exemple';
$_ENV['DB_DSN'] = 'sqlite:' . $base;
$_ENV['IMAGES_DIR'] = $base . '-images'; // images du test (marque de panne de TMDB comprise), jamais data/images
$_ENV['TMDB_API_READ'] = '';
$_ENV['TMDB_API_KEY'] = '';
require dirname(__DIR__) . '/app/bootstrap.php';

use App\Avis\Avis;
use App\Avis\AvisController as A;
use App\Avis\Blocs;
use App\Avis\Publics;
use App\Avis\Top;
use App\Core\Csrf;
use App\Core\Db;
use App\Core\FormGuard;
use App\Core\HttpException;
use App\Core\Migrator;
use App\Membre\MembreAuth;
use App\Oeuvres\Catalogue;
use App\Oeuvres\Source;
use App\Social\Amis;
use App\Social\Profils;

Migrator::run();

/** Un film (500, drame), un autre (501, comédie), une série (100, comédie, 1 saison de 2 épisodes), un anime (200). */
final class SourceAvis implements Source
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
            500 => ['id' => 500, 'title' => 'Le <b>Film</b>', 'release_date' => '2020-01-01', 'runtime' => 120, 'genres' => [['id' => 18, 'name' => 'Drame']], 'original_language' => 'fr'],
            501 => ['id' => 501, 'title' => 'La Comédie', 'release_date' => '2021-01-01', 'runtime' => 90, 'genres' => [['id' => 35, 'name' => 'Comédie']], 'original_language' => 'fr'],
            default => null,
        };
    }
    public function serie(int $id): ?array
    {
        return match ($id) {
            100 => ['id' => 100, 'name' => 'La Série', 'first_air_date' => '2021-01-01', 'genres' => [['id' => 35, 'name' => 'Comédie']], 'original_language' => 'fr',
                'episode_run_time' => [30], 'seasons' => [['season_number' => 1, 'episode_count' => 2]]],
            200 => ['id' => 200, 'name' => 'Un Anime', 'first_air_date' => '2022-01-01', 'genres' => [['id' => 16, 'name' => 'Animation']], 'original_language' => 'ja',
                'origin_country' => ['JP'], 'episode_run_time' => [24], 'seasons' => [['season_number' => 1, 'episode_count' => 1]]],
            default => null,
        };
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
Catalogue::$source = new SourceAvis();
Csrf::$onReject = static function (int $statut, string $message): void {
    throw new HttpException($statut, $message);
};
$_SERVER['HTTP_HOST'] = 'site.exemple';
$_SERVER['HTTP_ORIGIN'] = 'https://site.exemple';

$mdp = 'quatre chats sur le toit';
$ids = [];
foreach (['alex' => 'amis', 'lea' => 'amis', 'tom' => 'public', 'nora' => 'prive', 'sam' => 'amis', 'zoe' => 'public'] as $pseudo => $visibilite) {
    $ids[$pseudo] = Db::insert('INSERT INTO membres (email, pseudo, age_confirme_le, password_hash, confirme_le, cree_le, visibilite) VALUES (?, ?, ?, ?, ?, ?, ?)',
        [$pseudo . '@exemple.org', $pseudo, now(), password_hash($mdp, PASSWORD_ARGON2ID), now(), now(), $visibilite]);
}
['alex' => $alex, 'lea' => $lea, 'tom' => $tom, 'nora' => $nora, 'sam' => $sam, 'zoe' => $zoe] = $ids;
$connecter = static function (string $pseudo) use ($mdp): bool {
    FormGuard::clear('membre-connexion');
    Blocs::oublier();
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
$amis = static function (int $x, string $y, int $idY): void {
    Amis::demander($x, $y);
    Amis::repondre($idY, $x, true);
};
/** Titre dans la liste du membre, avec sa note (demi-points) et « fois » (passages finis). */
$suivre = static function (int $m, string $media, int $tmdb, ?int $note = null, int $fois = 0): void {
    Db::run('DELETE FROM suivis WHERE membre_id = ? AND media = ? AND tmdb_id = ?', [$m, $media, $tmdb]);
    Db::run('INSERT INTO suivis (membre_id, media, tmdb_id, statut, passage, fois, maj_le, ajoute_le, note) VALUES (?, ?, ?, ?, 1, ?, ?, ?, ?)',
        [$m, $media, $tmdb, $fois > 0 ? 'vu' : 'en_cours', $fois, now(), now(), $note]);
};
$fiche = static function (string $media, int $tmdb, int $saison = 0): string {
    Blocs::oublier();
    $o = Db::run('SELECT media, tmdb_id, type, titre FROM oeuvres WHERE media = ? AND tmdb_id = ?', [$media, $tmdb])->fetch();
    return Blocs::fiche($o, $saison, '/' . $o['type'] . '/' . $tmdb . '/');
};

Catalogue::film(500);
Catalogue::film(501);
$serie = Catalogue::serie(100);
Catalogue::saison($serie, 1);
Catalogue::serie(200);
$ok(Db::run('SELECT type FROM oeuvres WHERE media = ? AND tmdb_id = ?', ['serie', 200])->fetchColumn() === 'anime', 'préparation : 200 reconnu comme anime');

// Alex et Léa amis, Alex et Nora (profil privé) amis, Alex et Sam amis ; Tom (public) et Zoé ne sont amis de personne.
$amis($alex, 'lea', $lea);
$amis($alex, 'nora', $nora);
$amis($alex, 'sam', $sam);

// ---------------------------------------------------------------- textes saisis
$n = Avis::nettoyer("  Bien.\r\n\r\n\r\n\r\nVraiment.\t ", 500, false);
$ok($n === ['texte' => "Bien.\n\nVraiment.", 'erreur' => null], 'texte : retours unifiés, lignes vides ramenées à une, bords nettoyés, tabulation en espace');
$ok(Avis::nettoyer("une\nligne  de   plus", 200, true)['texte'] === 'une ligne de plus', 'réponse : une seule ligne, espaces répétées réduites');
$ok(Avis::nettoyer('   ', 500, false) === ['texte' => null, 'erreur' => null], 'texte : vide après nettoyage, null sans erreur');
$ok(Avis::nettoyer(str_repeat('é', 501), 500, false)['erreur'] === '500 caractères au plus : ton texte en compte 501.', 'texte : 501 caractères (accentués), refusé avec le compte');
$ok(Avis::nettoyer(str_repeat('é', 500), 500, false)['texte'] === str_repeat('é', 500), 'texte : 500 caractères accentués, accepté');
$ok(Avis::nettoyer("a\x07b", 500, false)['erreur'] !== null && Avis::nettoyer("a\u{202E}b", 500, false)['erreur'] !== null, 'texte : caractère de contrôle ou de direction, refusé');
$ok(Avis::nettoyer("\xC3\x28", 500, false)['erreur'] !== null && Avis::nettoyer(['x'], 500, false)['erreur'] !== null, 'texte : UTF-8 invalide ou tableau, refusé');
$ok(Avis::nettoyer('fin à', 500, false)['texte'] === 'fin à', 'texte : un caractère accentué en fin de texte reste entier');

// ---------------------------------------------------------------- écrire un avis
$ok(Avis::ecrire($alex, 'film', 500, 0, 'Super', false)['message'] === Avis::HORS_LISTE, 'avis : titre absent de la liste, refusé');
$suivre($alex, 'film', 500, 9, 1);
$suivre($alex, 'serie', 100, 8, 0);
$ok(Avis::ecrire($alex, 'film', 500, 2, 'x', false)['etat'] === 'refuse' && Avis::ecrire($alex, 'serie', 100, 7, 'x', false)['etat'] === 'refuse', 'avis : saison sur un film ou saison inconnue, refusé');
$r = Avis::ecrire($alex, 'film', 500, 0, "Le héros <script>alert(1)</script>\nmeurt à la fin.", true);
$ok($r === ['etat' => 'ok', 'message' => 'Avis publié.'], 'avis : publié');
$r = Avis::ecrire($alex, 'film', 500, 0, '', false);
$ok($r['etat'] === 'erreur' && Avis::mien($alex, 'film', 500, 0)['texte'] !== null, 'avis : texte vide, erreur de saisie, l\'avis publié ne change pas');
$ok(Avis::ecrire($alex, 'film', 500, 0, str_repeat('a', 501), false)['etat'] === 'erreur', 'avis : 501 caractères, erreur de saisie (plafond serveur)');
$mien = Avis::mien($alex, 'film', 500, 0);
$ok($mien['spoiler'] === true && str_contains((string) $mien['texte'], 'meurt') && $mien['ecrit_le'] !== null, 'avis : texte, case spoiler et date gardés');
$ok(Avis::ecrire($alex, 'film', 500, 0, "Le héros <script>alert(1)</script>\nmeurt à la fin.", true)['message'] === 'Avis modifié.'
    && (int) Db::run('SELECT COUNT(*) FROM avis WHERE membre_id = ?', [$alex])->fetchColumn() === 1, 'avis : un deuxième envoi modifie, une seule ligne');

// ---------------------------------------------------------------- qui lit quoi
$ok(Avis::peutLire($alex, $alex, 'prive') && Avis::peutLire($lea, $alex, 'amis') && !Avis::peutLire($tom, $alex, 'amis'), 'lecture : l\'auteur, un ami ; jamais un non-ami');
$ok(!Avis::peutLire($zoe, $tom, 'public'), 'lecture : profil public, un non-ami ne lit pas ses avis (visible des amis)');
$ok(!Avis::peutLire($alex, $nora, 'prive') && Avis::peutLire($nora, $alex, 'amis'), 'lecture : profil privé, même un ami ne lit pas ; lui lit ses amis');
$ok(array_keys(Avis::amisLisibles($alex)) === [$lea, $sam], 'lecture : amis lisibles d\'alex, sans l\'amie au profil privé');

// ---------------------------------------------------------------- notes des amis sur la fiche
$suivre($lea, 'film', 500, 8, 0);
$suivre($sam, 'film', 500, 6, 1);
$suivre($nora, 'film', 500, 2, 1);
$suivre($tom, 'film', 500, 1, 1);
$x = Avis::desAmis($alex, 'film', 500, 0);
$ok(array_map(static fn (array $a): array => [$a['ami']['pseudo'], $a['note']], $x) === [['lea', 8], ['sam', 6]], 'fiche : notes des amis lisibles seulement (ni non-ami, ni profil privé)');
$ok(Avis::moyenne(array_column($x, 'note')) === 3.5 && Avis::moyenne([8]) === null, 'fiche : moyenne des amis à partir de deux notes (4 et 3 donnent 3,5)');
$y = Avis::desAmis($lea, 'film', 500, 0);
$ok(count($y) === 1 && $y[0]['ami']['pseudo'] === 'alex' && $y[0]['note'] === 9 && $y[0]['avis'] !== null && $y[0]['avis']['spoiler'], 'fiche : lea lit la note et l\'avis d\'alex');
$ok(Avis::desAmis($tom, 'film', 500, 0) === [], 'fiche : tom, sans ami, ne lit rien');

// ---------------------------------------------------------------- bloc de la fiche (rendu)
$ok($connecter('lea'), 'compte lea connecté');
$html = $fiche('film', 500);
$ok(str_contains($html, 'Notes et avis de tes amis') && str_contains($html, 'href="/@alex/"') && str_contains($html, '4,5') && !str_contains($html, '<script>alert(1)</script>')
    && str_contains($html, '&lt;script&gt;alert(1)&lt;/script&gt;'), 'bloc : avis d\'un ami affiché, texte échappé');
$ok(str_contains($html, 'class="avis__spoiler"') && str_contains($html, 'Contient des spoilers') && str_contains($html, "Afficher l'avis"), 'bloc : avis à spoilers replié pour lea, qui n\'a pas tout vu');
$ok(preg_match('#<span class="avis__alerte"><svg class="ico"[^>]*aria-hidden="true"#', $html) === 1, 'bloc : « Contient des spoilers » en étiquette (cadenas décoratif), pas en bouton');
$ok(preg_match('#<div class="avis__reactions">\s*<form class="avis__jaime".*?</form>\s*<details class="avis__volet"#s', $html) === 1, 'bloc : « J\'aime » puis « Répondre », voisins dans les réactions (même rangée)');
$ok(str_contains($html, 'action="/suivi/avis/jaime/"') && str_contains($html, 'action="/suivi/avis/repondre/"') && str_contains($html, '<link rel="stylesheet" href="' . asset('/assets/css/avis.css') . '"'), 'bloc : « J\'aime » et « Répondre » sur l\'avis d\'un ami ; feuille de style demandée');
$ok(str_contains($html, 'Écris ton avis') && str_contains($html, 'name="spoiler"') && str_contains($html, 'maxlength="500"') && str_contains($html, 'name="visibilite" value="amis" checked'), 'bloc : formulaire de lea (500 caractères, case spoiler), portée choisie (« Mes amis » d\'abord)');
$suivre($lea, 'film', 500, 8, 1);
$html = $fiche('film', 500);
$ok(!str_contains($html, 'class="avis__spoiler"') && str_contains($html, "Tu as tout vu, il s'affiche."), 'bloc : lea a vu le film, l\'avis à spoilers s\'affiche (F26)');
$ok($connecter('tom'), 'compte tom connecté');
$html = $fiche('film', 500);
$ok(!str_contains($html, 'alex') && !str_contains($html, 'meurt') && !str_contains($html, 'class="avis-liste"') && str_contains($html, 'ajoute tes amis'), 'bloc : tom (non-ami) ne voit rien d\'alex ; carte seule et lien vers Amis');
MembreAuth::deconnexion();
Blocs::oublier();
$ok(Blocs::fiche(['media' => 'film', 'tmdb_id' => 500, 'type' => 'film', 'titre' => 'x'], 0, '/film/500/') === '' && Blocs::stats() === '', 'bloc : visiteur sans compte, rien');

// ---------------------------------------------------------------- saisons : note et moyenne de Kinzo
$ok(Avis::noterSaison($lea, 100, 1, 8)['message'] === Avis::HORS_LISTE, 'saison : série absente de la liste, refusé');
$ok(Avis::noterSaison($alex, 100, 3, 8)['etat'] === 'refuse' && Avis::noterSaison($alex, 100, 1, 11)['etat'] === 'refuse', 'saison : saison inconnue ou note hors échelle, refusé');
$ok(Avis::noterSaison($alex, 100, 1, 7)['message'] === 'Saison notée 3,5 sur 5.' && Avis::mien($alex, 'serie', 100, 1)['note'] === 7, 'saison : notée en demi-points');
$ok(Avis::kinzoSaison(100, 1) === ['nombre' => 1, 'moyenne' => 3.5], 'saison : une seule note, sa moyenne dès la première (décision du 2026-12-08)');
// Lue par tom, qui n'est pas l'ami d'alex : la moyenne seule, sans le pseudo de qui a noté.
$connecter('tom');
$html = $fiche('serie', 100, 1);
$ok(preg_match('~<p class="avis-moyenne"><strong class="avis-moyenne__chiffre">3,5</strong><span class="avis-moyenne__detail"><span class="avis-etoiles avis-etoiles--7" aria-hidden="true"></span><span>sur 5 pour 1 membre de Kinzo</span></span></p>~', $html) === 1
    && !str_contains($html, 'alex'), 'saison : une seule note, moyenne et « 1 membre de Kinzo » au singulier, jamais qui a noté');
foreach ([$lea, $sam] as $m) {
    $suivre($m, 'serie', 100);
}
Avis::noterSaison($lea, 100, 1, 9);
$ok(Avis::kinzoSaison(100, 1) === ['nombre' => 2, 'moyenne' => 4.0], 'saison : moyenne de Kinzo dès les premières notes (3,5 ; 4,5 donnent 4)');
$html = $fiche('serie', 100, 1);
$ok(str_contains($html, 'sur 5 pour 2 membres de Kinzo') && !str_contains($html, 'assez de notes'), 'saison : moyenne de Kinzo affichée avec le nombre de membres, plus de phrase d\'attente');
MembreAuth::deconnexion();
Avis::noterSaison($sam, 100, 1, 10);
$ok(Avis::kinzoSaison(100, 1) === ['nombre' => 3, 'moyenne' => 4.3], 'saison : moyenne de Kinzo dès trois notes (3,5 ; 4,5 ; 5 donnent 4,3)');
$ok(array_map(static fn (array $a): array => [$a['ami']['pseudo'], $a['note']], Avis::desAmis($alex, 'serie', 100, 1)) === [['sam', 10], ['lea', 9]], 'saison : notes des amis tirées de la saison, pas de la série');
Avis::ecrire($alex, 'serie', 100, 1, 'Belle saison.', false);
Avis::noterSaison($alex, 100, 1, null);
$ok(Avis::mien($alex, 'serie', 100, 1)['note'] === null && Avis::mien($alex, 'serie', 100, 1)['texte'] === 'Belle saison.', 'saison : note effacée, l\'avis reste');
$ok(Avis::supprimer($alex, 'serie', 100, 1) && Avis::mien($alex, 'serie', 100, 1) === null, 'saison : ni note ni avis, la ligne part');
Avis::noterSaison($alex, 100, 1, 7);
Avis::ecrire($alex, 'serie', 100, 1, 'Encore.', false);
$ok(Avis::supprimer($alex, 'serie', 100, 1) && Avis::mien($alex, 'serie', 100, 1)['note'] === 7 && Avis::mien($alex, 'serie', 100, 1)['texte'] === null, 'saison : avis supprimé, la note de la saison reste');
$ok(!Avis::supprimer($alex, 'serie', 100, 1), 'saison : supprimer un avis absent, faux');
// Spoiler d'une saison : replié tant que le lecteur n'a pas coché tous ses épisodes.
$ok(!Avis::aToutVu($lea, 'serie', 100, 1), 'saison : lea n\'a rien coché, pas tout vu');
Db::run('INSERT INTO visionnages (membre_id, media, tmdb_id, saison, episode, passage, vu_le) VALUES (?, ?, ?, 1, 1, 1, ?), (?, ?, ?, 1, 2, 1, ?)', [$lea, 'serie', 100, now(), $lea, 'serie', 100, now()]);
$ok(Avis::aToutVu($lea, 'serie', 100, 1), 'saison : les deux épisodes cochés, tout vu');

// ---------------------------------------------------------------- réactions
$avisAlex = Avis::mien($alex, 'film', 500, 0)['id'];
$ok(Avis::aimer($alex, $avisAlex, true)['etat'] === 'refuse', 'j\'aime : son propre avis, refusé');
$ok(Avis::aimer($tom, $avisAlex, true)['etat'] === 'introuvable' && Avis::aimer($nora, 999999, true)['etat'] === 'introuvable', 'j\'aime : non-ami ou avis inexistant, même réponse « introuvable »');
$ok(Avis::aimer($lea, $avisAlex, true)['etat'] === 'ok' && Avis::aimer($lea, $avisAlex, true)['etat'] === 'ok'
    && (int) Db::run('SELECT COUNT(*) FROM avis_jaime WHERE avis_id = ?', [$avisAlex])->fetchColumn() === 1, 'j\'aime : un seul par membre, même envoyé deux fois');
Avis::aimer($sam, $avisAlex, true);
$re = Avis::reactions($alex, [$avisAlex => $alex]);
$ok($re[$avisAlex]['jaime'] === 2 && !$re[$avisAlex]['moi'] && Avis::reactions($lea, [$avisAlex => $alex])[$avisAlex]['moi'], 'j\'aime : deux, et lea voit qu\'elle aime');
$ok(Avis::aimer($sam, $avisAlex, false)['etat'] === 'ok' && Avis::reactions($alex, [$avisAlex => $alex])[$avisAlex]['jaime'] === 1, 'j\'aime : retiré');
$ok(Avis::repondre($tom, $avisAlex, 'coucou')['etat'] === 'introuvable', 'réponse : non-ami, introuvable');
$ok(Avis::repondre($lea, $avisAlex, str_repeat('x', 201))['etat'] === 'erreur' && Avis::repondre($lea, $avisAlex, ' ')['etat'] === 'erreur', 'réponse : trop longue ou vide, erreur de saisie');
$ok(Avis::repondre($lea, $avisAlex, "Pas d'accord\navec toi")['etat'] === 'ok' && Avis::repondre($lea, $avisAlex, "Pas d'accord avec toi")['etat'] === 'ok'
    && Db::run('SELECT texte FROM avis_reponses WHERE avis_id = ?', [$avisAlex])->fetchAll(PDO::FETCH_COLUMN) === ['Pas d\'accord avec toi'], 'réponse : une ligne, double envoi ignoré');
$ok(Avis::repondre($alex, $avisAlex, 'Tu verras.')['etat'] === 'refuse' && Db::run('SELECT COUNT(*) FROM avis_reponses WHERE avis_id = ? AND membre_id = ?', [$avisAlex, $alex])->fetchColumn() == 0,
    'réponse : l\'auteur ne se répond pas sous son propre avis, refusé par le serveur');
// Réponse de l'auteur sous son avis écrite avant cette règle : toujours lue, et supprimable.
Db::run('INSERT INTO avis_reponses (avis_id, membre_id, texte, cree_le) VALUES (?, ?, ?, ?)', [$avisAlex, $alex, 'Tu verras.', now()]);
$ok(Avis::repondre($sam, $avisAlex, 'Moi aussi <b>')['etat'] === 'ok', 'réponse : un autre ami répond');
$reps = Avis::reactions($lea, [$avisAlex => $alex])[$avisAlex]['reponses'];
$ok(array_column($reps, 'pseudo') === ['lea', 'alex', 'sam'] && array_column($reps, 'supprimable') === [true, false, false], 'réponse : lea ne peut supprimer que la sienne');
$ok(array_column(Avis::reactions($alex, [$avisAlex => $alex])[$avisAlex]['reponses'], 'supprimable') === [true, true, true], 'réponse : alex peut supprimer toutes les réponses sur son avis');
$repSam = (int) Db::run('SELECT id FROM avis_reponses WHERE membre_id = ?', [$sam])->fetchColumn();
$repLea = (int) Db::run('SELECT id FROM avis_reponses WHERE membre_id = ?', [$lea])->fetchColumn();
$ok(!Avis::supprimerReponse($lea, $repSam) && !Avis::supprimerReponse($tom, $repSam), 'réponse : un tiers ne supprime pas la réponse d\'un autre');
$ok(Avis::supprimerReponse($alex, $repSam) && Avis::supprimerReponse($lea, $repLea), 'réponse : supprimée par l\'auteur de l\'avis, et par son auteur');
// Blocage : alex bloque sam ; les réactions de sam ne se montrent plus, sam ne lit plus et ne réagit plus.
Avis::repondre($sam, $avisAlex, 'Avant le blocage');
Avis::aimer($sam, $avisAlex, true);
Amis::bloquer($alex, $sam);
$re = Avis::reactions($lea, [$avisAlex => $alex])[$avisAlex];
$ok(!in_array('sam', array_column($re['reponses'], 'pseudo'), true) && $re['jaime'] === 1, 'blocage : réponse et « j\'aime » du membre bloqué cachés à tous');
$ok(Avis::repondre($sam, $avisAlex, 'encore')['etat'] === 'introuvable' && Avis::aimer($sam, $avisAlex, true)['etat'] === 'introuvable' && Avis::desAmis($sam, 'film', 500, 0) === [], 'blocage : le membre bloqué ne lit plus et ne réagit plus');
$ok(Avis::lisible($sam, $avisAlex) === null && Avis::lisible($lea, $avisAlex) !== null, 'blocage : avis introuvable pour le bloqué, toujours lisible d\'un ami');

// ---------------------------------------------------------------- suppression d'un avis : ses réactions partent
Avis::ecrire($lea, 'film', 500, 0, 'Bof.', false);
$avisLea = Avis::mien($lea, 'film', 500, 0)['id'];
Avis::aimer($alex, $avisLea, true);
Avis::repondre($alex, $avisLea, 'Ah bon ?');
$ok(Avis::supprimer($lea, 'film', 500, 0) && (int) Db::run('SELECT COUNT(*) FROM avis_jaime WHERE avis_id = ?', [$avisLea])->fetchColumn() === 0
    && (int) Db::run('SELECT COUNT(*) FROM avis_reponses WHERE avis_id = ?', [$avisLea])->fetchColumn() === 0 && Avis::mien($lea, 'film', 500, 0) === null, 'avis supprimé : « j\'aime » et réponses partent avec lui');

// ---------------------------------------------------------------- stats (F38)
$suivre($alex, 'film', 501, 4, 1);
$g = Avis::moyennesParGenre($alex);
$ok(array_column($g, 'genre') === ['Drame', 'Comédie'] && $g[1] === ['genre' => 'Comédie', 'moyenne' => 3.0, 'nombre' => 2] && $g[0]['moyenne'] === 4.5, 'stats : moyenne par genre, du mieux noté au moins bien (drame : 4,5 ; comédie : 4 et 2 donnent 3)');
$v = Avis::versusAmis($alex);
$ok($v['moi'] === ['nombre' => 3, 'moyenne' => 3.5] && count($v['duos']) === 1 && $v['duos'][0]['ami']['pseudo'] === 'lea'
    && $v['duos'][0]['communs'] === 1 && $v['duos'][0]['moi'] === 4.5 && $v['duos'][0]['lui'] === 4.0, 'stats : toi vs tes amis, sur les titres notés tous les deux, sans bloqué ni profil privé');
$r = Blocs::repartition($alex);
$ok(array_keys($r) === range(1, 10) && $r[4] === 1 && $r[8] === 1 && $r[9] === 1 && array_sum($r) === 3 && array_sum(Blocs::repartition($zoe)) === 0, 'stats : répartition des notes de 0,5 à 5 (2, 4 et 4,5 : une fois chacune), notes absentes à 0');

// ---------------------------------------------------------------- top 10
$ok(Top::ajouter($alex, 'film', 'film', 777)['etat'] === 'refuse', 'top : titre absent de la liste, refusé');
$suivre($alex, 'serie', 200);
$ok(Top::ajouter($alex, 'serie', 'serie', 200)['etat'] === 'refuse' && Top::ajouter($alex, 'film', 'serie', 100)['etat'] === 'refuse', 'top : un anime hors du top séries, une série hors du top films');
$ok(Top::ajouter($alex, 'film', 'film', 500)['message'] === 'Ajouté à ton top films, en 1re place.' && Top::ajouter($alex, 'film', 'film', 501)['message'] === 'Ajouté à ton top films, en 2e place.', 'top : ajouts dans l\'ordre');
$ok(Top::ajouter($alex, 'film', 'film', 500)['message'] === 'Déjà dans ton top films.' && count(Top::lire($alex, 'film')) === 2, 'top : un doublon ne s\'ajoute pas');
$ok(Top::ajouter($alex, 'mixte', 'serie', 200)['etat'] === 'ok' && Top::ajouter($alex, 'anime', 'serie', 200)['etat'] === 'ok' && Top::ajouter($alex, 'mixte', 'film', 500)['etat'] === 'ok', 'top : mixte accepte tout, anime accepte l\'anime');
$ok(Top::positions($alex, 'film', 500) === ['film' => 1, 'mixte' => 2], 'top : places d\'un titre dans ses listes');
$ok(Top::deplacer($alex, 'film', 'film:501', 'haut') && array_column(Top::lire($alex, 'film'), 'cle') === ['film:501', 'film:500'], 'top : monter');
$ok(!Top::deplacer($alex, 'film', 'film:501', 'haut') && !Top::deplacer($alex, 'film', 'film:999', 'bas'), 'top : déjà en tête, ou titre absent, rien ne bouge');
$ok(!Top::ordonner($alex, 'film', ['film:500']) && !Top::ordonner($alex, 'film', ['film:500', 'film:500']) && !Top::ordonner($alex, 'film', ['film:500', 'film:777']), 'top : ordre incomplet, doublé ou étranger, refusé');
$ok(Top::ordonner($alex, 'film', ['film:500', 'film:501']) && array_column(Top::lire($alex, 'film'), 'rang') === [1, 2] && Top::lire($alex, 'film')[0]['cle'] === 'film:500', 'top : nouvel ordre complet (glisser-déposer)');
$ok(Top::phrase($alex, 'film', 'film:500', 'Le <i>meilleur</i>, point.')['etat'] === 'ok' && Top::lire($alex, 'film')[0]['phrase'] === 'Le <i>meilleur</i>, point.', 'top : phrase enregistrée');
$ok(Top::phrase($alex, 'film', 'film:500', str_repeat('a', 141))['etat'] === 'erreur' && Top::phrase($alex, 'film', 'film:777', 'x')['etat'] === 'refuse', 'top : phrase trop longue, ou titre absent, refusé');
Top::deplacer($alex, 'film', 'film:500', 'bas');
$ok(Top::lire($alex, 'film')[1]['phrase'] === 'Le <i>meilleur</i>, point.', 'top : la phrase suit son titre quand l\'ordre change');
for ($i = 1; $i <= 8; $i++) {
    Db::run('INSERT INTO tops (membre_id, liste, rang, media, tmdb_id, cree_le) VALUES (?, ?, ?, ?, ?, ?)', [$alex, 'film', 2 + $i, 'film', 9000 + $i, now()]);
}
$suivre($alex, 'film', 9100);
Db::run('INSERT INTO oeuvres (media, tmdb_id, type, titre, recupere_le) VALUES (?, ?, ?, ?, ?)', ['film', 9100, 'film', 'Le Onzième', now()]);
$ok(Top::ajouter($alex, 'film', 'film', 9100)['message'] === 'Ton top films a déjà dix titres : retires-en un d\'abord.', 'top : dix titres au plus');
$ok(Top::retirer($alex, 'film', 'film:501') && array_column(Top::lire($alex, 'film'), 'rang') === range(1, 9) && !Top::retirer($alex, 'film', 'film:501'), 'top : retrait, rangs refaits sans trou');
$ok(Top::comptes($alex) === ['film' => 9, 'serie' => 0, 'anime' => 1, 'mixte' => 2] && Top::parDefaut(Top::comptes($tom)) === 'film', 'top : comptes par liste, liste par défaut');

// ---------------------------------------------------------------- page du top : accès comme le profil
$get('/@alex/top/');
[, $e] = $appeler([A::class, 'top'], 'alex');
$ok($e !== null && $e->status === 303 && str_starts_with((string) $e->location, '/compte/connexion/'), 'page du top : visiteur renvoyé vers la connexion');
$ok($connecter('tom'), 'compte tom connecté');
$statuts = [];
foreach (['alex', 'nora', 'personne', 'Alex', 'alex%2F..'] as $cible) {
    $get('/@' . $cible . '/top/');
    [, $e] = $appeler([A::class, 'top'], $cible);
    $statuts[$cible] = $e !== null ? $e->status . ' ' . $e->getMessage() : 'affiché';
}
$ok(array_unique(array_values($statuts)) === ['404 ' . Profils::INTROUVABLE], 'page du top : réservé aux amis, privé, inconnu, majuscules, chemin piégé : même 404 que le profil');
$ok($connecter('lea'), 'compte lea connecté');
$get('/@alex/top/', ['liste' => 'film']);
[$html, $e] = $appeler([A::class, 'top'], 'alex');
$ok($e === null && str_contains($html, '<h1 id="t-top">Top 10 d&#039;alex</h1>') && str_contains($html, 'noindex') && str_contains($html, 'Le &lt;i&gt;meilleur&lt;/i&gt;, point.'), 'page du top : ami, classement visible, phrase échappée, noindex');
$ok(!str_contains($html, 'action="/suivi/top/') && !str_contains($html, 'data-reord ') && !str_contains($html, 'top.js'), 'page du top : aucun contrôle pour un autre que le propriétaire');
$ok(!str_contains($html, '/film/9001/'), 'page du top : titre sorti du cache, caché aux autres');
$get('/@alex/top/', ['liste' => 'serie']);
[$html] = $appeler([A::class, 'top'], 'alex');
$ok(str_contains($html, "alex n'a pas encore de top séries.") && str_contains($html, 'aria-current="page">Séries'), 'page du top : liste vide d\'un autre, une phrase');
Amis::bloquer($lea, $alex);
$get('/@alex/top/');
[, $e] = $appeler([A::class, 'top'], 'alex');
$ok($e !== null && $e->status === 404, 'page du top : blocage, 404');
Amis::debloquer($lea, $alex);
$amis($alex, 'lea', $lea);
$ok($connecter('zoe'), 'compte zoe connecté');
Db::run('UPDATE membres SET visibilite = ? WHERE id = ?', ['public', $alex]);
$get('/@alex/top/', ['liste' => 'film']);
[$html, $e] = $appeler([A::class, 'top'], 'alex');
$ok($e === null && str_contains($html, 'Top 10 d&#039;alex'), 'page du top : profil public, visible d\'un membre qui n\'est pas ami');
Db::run('UPDATE membres SET visibilite = ? WHERE id = ?', ['amis', $alex]);
$ok($connecter('alex'), 'compte alex connecté');
$get('/@alex/top/', ['liste' => 'film']);
[$html, $e] = $appeler([A::class, 'top'], 'alex');
$ok($e === null && str_contains($html, 'Mon top 10') && str_contains($html, 'data-reord ') && str_contains($html, 'action="/suivi/top/ordre/"') && str_contains($html, 'name="sens" value="haut"')
    && str_contains($html, 'action="/suivi/top/phrase/"') && str_contains($html, 'action="/suivi/top/retirer/"') && str_contains($html, 'src="' . asset('/assets/js/top.js') . '"'), 'page du top : propriétaire, Monter, Descendre, phrase, retrait, script du glisser');
$ok(str_contains($html, 'Titre indisponible pour le moment'), 'page du top : titre sorti du cache, montré au seul propriétaire pour qu\'il le retire');
$get('/@alex/top/', ['liste' => 'serie']);
[$html] = $appeler([A::class, 'top'], 'alex');
$ok(str_contains($html, 'Ton top 10 séries est vide.') && str_contains($html, 'href="/recherche/"') && substr_count($html, 'class="bouton"') === 1, 'page du top : top vide du propriétaire, phrase et une seule action');

// ---------------------------------------------------------------- formulaires : CSRF, session, droits
$actions = ['ecrire', 'supprimer', 'noter', 'jaime', 'repondre', 'supprimerReponse', 'topAjouter', 'topOrdre', 'topPhrase', 'topRetirer'];
foreach ($actions as $action) {
    $post(['media' => 'film', 'id' => '500', 'saison' => '0', 'avis' => (string) $avisAlex, 'aime' => '1', 'texte' => 'x', 'liste' => 'film', 'cle' => 'film:500', 'sens' => 'bas', 'reponse' => '1', 'note' => '4'], false);
    [, $e] = $appeler([A::class, $action]);
    $ok($e !== null && $e->status === 403 && $e->getMessage() === Csrf::REFUS, 'CSRF : ' . $action . ' sans jeton, 403 générique');
}
$_SERVER['HTTP_ORIGIN'] = 'https://autre.exemple';
$post(['avis' => (string) $avisLea, 'aime' => '1']);
[, $e] = $appeler([A::class, 'jaime']);
$_SERVER['HTTP_ORIGIN'] = 'https://site.exemple';
$ok($e !== null && $e->status === 403, 'CSRF : envoi venu d\'un autre site, 403');
$jeton = Csrf::token();
MembreAuth::deconnexion();
$_SERVER['REQUEST_METHOD'] = 'POST';
$_POST = ['_csrf' => Csrf::token(), 'media' => 'film', 'id' => '500', 'texte' => 'x'];
[, $e] = $appeler([A::class, 'ecrire']);
$ok($e !== null && $e->status === 403, 'session : envoi sans compte connecté, 403');
$ok($connecter('lea'), 'compte lea connecté');
$post(['media' => 'film', 'id' => '500', 'saison' => '0', 'texte' => 'Mon avis <b>gras</b>', 'spoiler' => '1', 'retour' => '/film/500/']);
[, $e] = $appeler([A::class, 'ecrire']);
$ok($e !== null && $e->status === 303 && $e->location === '/film/500/' && Avis::mien($lea, 'film', 500, 0)['spoiler'],
    'formulaire : avis publié, retour sur la fiche sans ancre (sinon le navigateur ignore autofocus et la confirmation n\'est pas lue)');
$html = $fiche('film', 500);
$ok(str_contains($html, 'Avis publié.') && str_contains($html, 'Mon avis &lt;b&gt;gras&lt;/b&gt;') && str_contains($html, 'Modifier ou supprimer mon avis') && str_contains($html, 'Supprimer mon avis'), 'formulaire : message posé dans la carte, avis rendu échappé, Modifier et Supprimer');
$ok(preg_match('#<h3 id="t-mon-avis">Ton avis</h3>\s*<p class="message message--fait" role="status" tabindex="-1" autofocus><svg[^>]*class="ico"[^>]*>.*?</svg>Avis publié\.</p>#s', $html) === 1,
    'formulaire : avis publié, confirmation visible (coche) en tête de la carte, annoncée et focus au chargement (sans JavaScript)');
$post(['media' => 'film', 'id' => '500', 'saison' => '0', 'texte' => str_repeat('b', 520), 'retour' => '/film/500/']);
[, $e] = $appeler([A::class, 'ecrire']);
$html = $fiche('film', 500);
$ok($e !== null && $e->status === 303 && str_contains($html, '500 caractères au plus : ton texte en compte 520.') && str_contains($html, 'aria-invalid="true"') && str_contains($html, str_repeat('b', 520))
    && str_contains($html, '<details class="avis-modifier" data-fenetre-titre="Modifier ton avis" open>'), 'formulaire : texte trop long, erreur reliée au champ, saisie rendue, volet ouvert');
$post(['media' => 'film', 'id' => '500', 'saison' => '0', 'texte' => 'x', 'retour' => '//piege.exemple/']);
[, $e] = $appeler([A::class, 'ecrire']);
$ok($e !== null && $e->location === '/', 'formulaire : retour vers un autre site, ramené à l\'accueil');
$post(['media' => 'film', 'id' => '500', 'saison' => '0', 'texte' => str_repeat('c', 520), 'retour' => '/film/500/']);
[, $e] = $appeler([A::class, 'ecrire']);
$fiche('film', 500);
$ok($e !== null && $e->location === '/film/500/#avis-moi', 'formulaire : texte refusé, retour à l\'ancre de la carte (le champ en erreur y est)');
// Saison : même carte que la fiche d'un titre (décision du 2026-12-08) : note en demi-étoiles dans son propre formulaire
// (« Noter », bouton secondaire), puis l'avis ; un seul bouton principal.
$html = $fiche('serie', 100, 1);
$ok(preg_match('~<h3 id="t-ta-note">Ta note<span class="sr"> sur la saison 1</span></h3>\s*(<p class="message[^>]*>.*?</p>\s*)?<form class="suivi-note" method="post" action="/suivi/avis/noter/">.*?</section>\s*<aside[^>]*id="avis-moi"[^>]*>\s*<h3 id="t-mon-avis">Ton avis<span class="sr"> sur la saison 1</span></h3>~s', $html) === 1
    && str_contains($html, 'class="etoiles-saisie"') && substr_count($html, 'name="note" value="') === 11 && str_contains($html, 'name="note" value="9" checked')
    && !str_contains($html, '<select') && substr_count($html, 'class="bouton ') === 1 && str_contains($html, '<summary>Écrire ton avis</summary>'),
    'saison : note en étoiles (dix demi-points et « Sans note ») en tête de la carte, comme sur les fiches, un seul bouton principal');
$saisonLea = ['media' => 'serie', 'id' => '100', 'saison' => '1', 'retour' => '/serie/100/saison/1/'];
$post($saisonLea + ['note' => '', 'texte' => '  ']);
[, $e] = $appeler([A::class, 'ecrire']);
$ok($e !== null && $e->location === '/serie/100/saison/1/' && ($_SESSION['avis_message']['message'] ?? '') === 'Note de la saison effacée.' && Avis::mien($lea, 'serie', 100, 1) === null, 'saison : « Sans note » et avis vide, la note part');
$post($saisonLea + ['note' => '', 'texte' => '']);
[, $e] = $appeler([A::class, 'ecrire']);
$ok($e !== null && ($_SESSION['avis_message']['message'] ?? '') === 'Choisis une note ou écris quelques mots.' && $_SESSION['avis_message']['type'] === 'erreur' && Avis::mien($lea, 'serie', 100, 1) === null, 'saison : ni note ni avis, erreur sans écriture');
$post($saisonLea + ['note' => '7', 'texte' => 'Belle fin.', 'spoiler' => '1']);
[, $e] = $appeler([A::class, 'ecrire']);
$m = Avis::mien($lea, 'serie', 100, 1);
$ok(($_SESSION['avis_message']['message'] ?? '') === 'Avis publié, saison notée 3,5 sur 5.' && $m['note'] === 7 && $m['texte'] === 'Belle fin.' && $m['spoiler'], 'saison : note et avis d\'un seul envoi');
$post($saisonLea + ['note' => '7', 'texte' => 'Belle fin, vraiment.']);
[, $e] = $appeler([A::class, 'ecrire']);
$ok(($_SESSION['avis_message']['message'] ?? '') === 'Avis modifié.', 'saison : note inchangée, le message ne parle que de l\'avis');
$post($saisonLea + ['note' => '10', 'texte' => '']);
[, $e] = $appeler([A::class, 'ecrire']);
$m = Avis::mien($lea, 'serie', 100, 1);
$html = $fiche('serie', 100, 1);
$ok(str_contains($html, 'Ton avis est vide : écris quelques mots, ou supprime-le.') && $m['note'] === 7 && $m['texte'] === 'Belle fin, vraiment.'
    && str_contains($html, '<details class="avis-modifier" data-fenetre-titre="Modifier ton avis" open>') && str_contains($html, 'name="note" value="10" checked'), 'saison : avis vidé, refusé sans rien changer ; volet rouvert, étoiles saisies rendues');
foreach (['11', '0', '3.5', 'x'] as $faux) {
    $post($saisonLea + ['note' => $faux, 'texte' => 'x']);
    [, $e] = $appeler([A::class, 'ecrire']);
    $ok($e !== null && $e->status === 400 && Avis::mien($lea, 'serie', 100, 1)['texte'] === 'Belle fin, vraiment.', 'saison : note « ' . $faux . ' » hors échelle, 400 sans écriture');
}
foreach ([['media' => 'livre', 'id' => '500'], ['media' => 'film', 'id' => '0'], ['media' => 'film', 'id' => '500', 'saison' => '1'], ['media' => 'film', 'id' => '5x']] as $champs) {
    $post($champs + ['texte' => 'x']);
    [, $e] = $appeler([A::class, 'ecrire']);
    $ok($e !== null && $e->status === 400, 'formulaire : cible invalide (' . http_build_query($champs) . '), 400');
}
$post(['avis' => (string) $avisAlex, 'aime' => '2']);
[, $e] = $appeler([A::class, 'jaime']);
$ok($e !== null && $e->status === 400, 'formulaire : « j\'aime » à valeur inconnue, 400');
$avisTom = Db::insert('INSERT INTO avis (membre_id, media, tmdb_id, saison, texte, spoiler, ecrit_le, cree_le) VALUES (?, ?, ?, 0, ?, 0, ?, ?)', [$tom, 'film', 500, 'Avis de tom', now(), now()]);
foreach ([(string) $avisTom, '999999'] as $cible) {
    $post(['avis' => $cible, 'aime' => '1', 'retour' => '/film/500/']);
    [, $e] = $appeler([A::class, 'jaime']);
    $rep[$cible] = $e !== null ? $e->status . ' ' . $e->getMessage() : '';
    $post(['avis' => $cible, 'texte' => 'Salut', 'retour' => '/film/500/']);
    [, $e] = $appeler([A::class, 'repondre']);
    $rep[$cible . 'r'] = $e !== null ? $e->status . ' ' . $e->getMessage() : '';
}
$ok(array_unique(array_values($rep)) === ['404 ' . Avis::INTROUVABLE], 'droits : avis d\'un non-ami ou inexistant, même 404 pour « j\'aime » et « répondre »');
$post(['avis' => (string) $avisAlex, 'aime' => '1', 'retour' => '/film/500/']);
[, $e] = $appeler([A::class, 'jaime']);
$ok($e !== null && $e->status === 303 && $e->location === '/film/500/', 'formulaire : « j\'aime », retour sur la fiche (la confirmation posée sur l\'avis prend le focus)');
$html = $fiche('film', 500);
$ok(preg_match('~<li class="avis" id="avis-' . $avisAlex . '">.*?<p class="message message--fait avis__message" role="status" tabindex="-1" autofocus>.*?Tu aimes l&#039;avis de alex\.</p>~s', $html) === 1,
    'formulaire : « j\'aime » confirmé sur l\'avis visé (coche, phrase annoncée)');
$post(['avis' => (string) $avisAlex, 'texte' => 'Bien vu', 'retour' => '/film/500/']);
[, $e] = $appeler([A::class, 'repondre']);
$html = $fiche('film', 500);
$ok($e !== null && $e->location === '/film/500/' && preg_match('#<li class="avis" id="avis-' . $avisAlex . '">.*?message--fait avis__message[^>]*>.*?Réponse envoyée\.</p>#s', $html) === 1,
    'formulaire : réponse envoyée, confirmée sur l\'avis visé');
$post(['avis' => (string) $avisAlex, 'texte' => str_repeat('c', 250), 'retour' => '/film/500/']);
[, $e] = $appeler([A::class, 'repondre']);
$html = $fiche('film', 500);
$ok(str_contains($html, '200 caractères au plus') && str_contains($html, '<details class="avis__volet" open>'), 'formulaire : réponse trop longue, erreur, volet rouvert');
$repAlex = (int) Db::run('SELECT id FROM avis_reponses WHERE membre_id = ? ORDER BY id DESC', [$alex])->fetchColumn();
$post(['reponse' => (string) $repAlex, 'avis' => (string) $avisAlex, 'retour' => '/film/500/']);
[, $e] = $appeler([A::class, 'supprimerReponse']);
$ok($e !== null && $e->status === 404 && Db::run('SELECT 1 FROM avis_reponses WHERE id = ?', [$repAlex])->fetchColumn() !== false, 'droits : lea ne supprime pas la réponse d\'alex sur l\'avis d\'alex, 404');
// Son propre avis : les réponses des amis se lisent dessous, sans « Répondre » (on ne se répond pas à soi-même).
$connecter('alex');
$html = $fiche('film', 500);
$mienHtml = preg_match('~<li class="avis avis--mien" id="avis-' . $avisAlex . '">.*?<div class="avis-moi__pied">~s', $html, $mm) === 1 ? $mm[0] : '';
$ok($mienHtml !== '' && str_contains($mienHtml, '<ul class="avis__reponses" aria-label="Réponses à ton avis">') && str_contains($mienHtml, 'Bien vu')
    && !str_contains($mienHtml, 'avis__volet') && !str_contains($mienHtml, 'action="/suivi/avis/repondre/"') && !str_contains($mienHtml, 'Répondre'),
    'son avis : réponses des amis lisibles, aucun « Répondre » dessous');
$post(['avis' => (string) $avisAlex, 'texte' => 'Merci', 'retour' => '/film/500/']);
$appeler([A::class, 'repondre']);
$ok(Db::run('SELECT COUNT(*) FROM avis_reponses WHERE avis_id = ? AND texte = ?', [$avisAlex, 'Merci'])->fetchColumn() == 0, 'son avis : réponse postée à la main sous son propre avis, refusée sans écriture');
$connecter('lea');
// Top par formulaire : toujours la liste du membre connecté, jamais celle d'un autre.
$suivre($lea, 'film', 501, 6, 1);
$html = $fiche('film', 501);
$ok(str_contains($html, 'name="liste" value="film">Ajouter à mon top films</button>') && str_contains($html, 'name="liste" value="mixte">Ajouter à mon top mixte</button>') && !str_contains($html, '<select'), 'top : un bouton par top où le titre peut entrer, sans liste déroulante');
$post(['media' => 'film', 'id' => '501', 'liste' => 'film', 'retour' => '/film/501/']);
[, $e] = $appeler([A::class, 'topAjouter']);
$ok($e !== null && $e->location === '/film/501/' && array_column(Top::lire($lea, 'film'), 'cle') === ['film:501'] && count(Top::lire($alex, 'film')) === 9, 'formulaire : ajout au top de lea seulement');
$post(['liste' => 'film', 'cle' => 'film:500', 'sens' => 'bas']);
[, $e] = $appeler([A::class, 'topOrdre']);
$ok($e !== null && $e->status === 303 && str_starts_with((string) $e->location, '/@lea/top/?liste=film') && Top::lire($alex, 'film')[0]['cle'] === 'film:500', 'formulaire : « Descendre » un titre absent de son top ne touche pas le top d\'alex');
$post(['liste' => 'film', 'ids' => 'film:500,film:501']);
[, $e] = $appeler([A::class, 'topOrdre']);
$ok($e !== null && $e->status === 303 && Top::lire($lea, 'film')[0]['cle'] === 'film:501', 'formulaire : ordre complet étranger refusé (sans JavaScript, redirection)');
$post(['liste' => 'film', 'cle' => 'film:501', 'phrase' => 'Drôle.']);
[, $e] = $appeler([A::class, 'topPhrase']);
$ok($e !== null && $e->location === '/@lea/top/?liste=film#top-film-501' && Top::lire($lea, 'film')[0]['phrase'] === 'Drôle.', 'formulaire : phrase, retour sur la ligne du titre');
$post(['liste' => 'perso', 'cle' => 'film:501']);
[, $e] = $appeler([A::class, 'topRetirer']);
$ok($e !== null && $e->status === 400, 'formulaire : liste inconnue, 400');

// ---------------------------------------------------------------- profil et stats (rendu)
Blocs::oublier();
$html = Blocs::profil(['id' => $alex, 'pseudo' => 'alex', 'avatar' => 'pop-corn', 'visibilite' => 'amis']);
$ok(str_contains($html, 'Son top 10') && str_contains($html, 'Voir son top') && str_contains($html, 'Ses derniers avis') && str_contains($html, 'meurt') && !str_contains($html, 'class="avis__spoiler"'), 'profil : top et derniers avis pour une amie, spoiler montré (elle a vu le film)');
Blocs::oublier();
$haut = Blocs::profil(['id' => $alex, 'pseudo' => 'alex', 'avatar' => 'pop-corn', 'visibilite' => 'amis'], 'top');
$bas = Blocs::profil(['id' => $alex, 'pseudo' => 'alex', 'avatar' => 'pop-corn', 'visibilite' => 'amis'], 'avis');
$ok(str_contains($haut, 'Son top 10') && !str_contains($haut, 'derniers avis') && str_contains($bas, 'Ses derniers avis') && !str_contains($bas, 'Son top 10') && !str_contains($haut . $bas, 'avis.css'), 'profil : top en tête et avis en fin de page, posés séparément, stylés par social.css (sans avis.css)');
$ok($connecter('zoe'), 'compte zoe connecté');
Db::run('UPDATE membres SET visibilite = ? WHERE id = ?', ['public', $alex]);
$html = Blocs::profil(['id' => $alex, 'pseudo' => 'alex', 'avatar' => 'pop-corn', 'visibilite' => 'public']);
$ok(str_contains($html, 'Son top 10') && !str_contains($html, 'derniers avis') && !str_contains($html, 'meurt'), 'profil public vu d\'un non-ami : le top, jamais les avis');
Db::run('UPDATE membres SET visibilite = ? WHERE id = ?', ['amis', $alex]);
$ok($connecter('alex'), 'compte alex connecté');
$html = Blocs::stats();
$ok(str_contains($html, 'Ta note moyenne par genre') && str_contains($html, '<span class="stats-notes__nom">Comédie <span') && str_contains($html, 'Toi vs tes amis') && str_contains($html, 'href="/@lea/"'), 'stats : moyenne par genre et toi vs tes amis');
$ok(str_contains($html, '<span class="sr">Note de </span>4,5</span>') && str_contains($html, '<span class="sr"> : </span>1<span class="sr"> titre</span>') && !str_contains($html, 'avis.css') && str_contains($html, 'Sur 3 titres notés'), 'stats : histogramme des notes, chaque colonne écrite (note et nombre de titres) ; styles dans stats.css, sans avis.css');
$ok(str_contains($html, 'class="stats-duos stats-duos--seul"') && !str_contains($html, '<table') && preg_match('/Tu mets [0-9]+(,[0-9])? points? de (plus|moins) en moyenne\.|Vous notez pareil\./', $html) === 1
    && str_contains($html, 'href="/@lea/vs/"'), 'stats : une carte par ami (pas de tableau qui déborde), écart écrit en clair, lien vers la comparaison');

// ---------------------------------------------------------------- avis publics (décision du 2026-12-08)
$ok(Publics::actif() && Avis::mien($alex, 'film', 500, 0)['visibilite'] === 'amis' && Avis::mien($lea, 'film', 500, 0)['visibilite'] === 'amis', 'avis publics : migration 530 appliquée, les avis déjà écrits restent entre amis');
MembreAuth::deconnexion();
$ok($fiche('film', 500) === '', 'visiteur : aucun avis public, rien de plus sur la fiche (ni section ni feuille)');
$connecter('lea');
$html = $fiche('film', 501);
$ok(str_contains($html, '<legend>Qui le lit ?</legend>') && str_contains($html, 'name="visibilite" value="amis" checked') && !str_contains($html, 'value="public" checked') && str_contains($html, 'href="/mentions/#publier"'),
    'formulaire : choix « Mes amis » ou « Public », « Mes amis » coché pour un nouvel avis, conditions de publication liées');
$ok(preg_match('~<details class="avis-ecrire" data-fenetre-titre="Écrire ton avis">\s*<summary>Écrire ton avis</summary>\s*<form class="avis-form"~', $html) === 1
    && !str_contains($html, '<dialog'),
    'fenêtre : le volet « Écrire ton avis » porte tout le formulaire (ouvert en fenêtre avec JavaScript, déplié sans lui) ; la fenêtre est posée par le gabarit (CommunauteTest)');
$suivre($zoe, 'film', 500, 7, 1);
$ok(Avis::ecrire($zoe, 'film', 500, 0, 'Public <i>et</i> sans spoiler.', false, 'public')['message'] === 'Avis publié pour tous.' && Avis::mien($zoe, 'film', 500, 0)['visibilite'] === 'public', 'avis public : publié, choix enregistré');
$avisZoe = Avis::mien($zoe, 'film', 500, 0)['id'];
MembreAuth::deconnexion();
$html = $fiche('film', 500);
$ok(str_contains($html, 'Avis des membres') && str_contains($html, 'Public &lt;i&gt;et&lt;/i&gt; sans spoiler.') && str_contains($html, '<strong class="avis__pseudo">zoe</strong>') && str_contains($html, '3,5')
    && str_contains($html, 'avis-publics.css') && str_contains($html, 'avis.css'), 'visiteur : avis public lu, texte échappé, pseudo sans lien (profils réservés aux comptes), note de l\'auteur, feuilles demandées');
$ok(!str_contains($html, 'meurt') && !str_contains($html, 'gras') && !str_contains($html, 'Avis de tom') && !str_contains($html, 'action="/suivi/') && !str_contains($html, 'fenetre-avis'), 'visiteur : aucun avis « Mes amis », aucun formulaire ni fenêtre');
$ok(str_contains($html, 'href="mailto:') && str_contains($html, 'par e-mail</span></a>') && str_contains($html, 'href="/compte/inscription/?retour=%2Ffilm%2F500%2F&amp;geste=avis"'), 'visiteur : « Signaler par e-mail » et « Écrire un avis » vers la création du compte, qui garde le geste');
$ok($connecter('tom'), 'compte tom connecté');
$html = $fiche('film', 500);
$publicTom = preg_match('~<section class="p10-bloc avis-bloc avis-publics".*?</section>~s', $html, $mm) === 1 ? $mm[0] : '';
$ok(str_contains($publicTom, 'href="/@zoe/"') && str_contains($publicTom, 'action="/suivi/avis/jaime/"') && str_contains($publicTom, 'name="sorte" value="avis"') && str_contains($publicTom, 'id="signaler-avis-' . $avisZoe . '"')
    && !str_contains($publicTom, 'action="/suivi/avis/repondre/"'), 'membre : avis public d\'une inconnue, lien vers son profil public, « J\'aime » et « Signaler », pas de « Répondre »');
$ok(!str_contains($html, 'meurt') && !str_contains($html, 'gras'), 'membre : un avis « Mes amis » ne se lit jamais d\'un inconnu');
$ok(Avis::lisible($tom, $avisAlex) === null && Avis::aimer($tom, $avisAlex, true)['etat'] === 'introuvable', 'avis « Mes amis » : ni lu ni aimé d\'un inconnu');
$ok(Avis::aimer($tom, $avisZoe, true)['etat'] === 'ok' && Publics::pour(0, 'film', 500, 0, [], 'aimes')[0]['jaime'] === 1, 'avis public : aimé par un membre connecté, nombre lu de tous');
$ok(Avis::repondre($tom, $avisZoe, 'Coucou')['etat'] === 'introuvable', 'avis public : les réponses restent entre amis');
Amis::bloquer($zoe, $tom);
$ok(Publics::pour($tom, 'film', 500, 0, [], 'aimes') === [] && Avis::aimer($tom, $avisZoe, true)['etat'] === 'introuvable' && Publics::pour(0, 'film', 500, 0, [], 'aimes')[0]['jaime'] === 0,
    'blocage : l\'avis public n\'est plus lu du bloqué, ni aimé ; son « j\'aime » ne compte plus');
Amis::debloquer($zoe, $tom);
// Sans doublon : une amie lit l'avis public de zoe dans « Notes et avis de tes amis », pas une deuxième fois dessous.
$amis($zoe, 'lea', $lea);
$connecter('lea');
$html = $fiche('film', 500);
$ok(substr_count($html, 'id="avis-' . $avisZoe . '"') === 1 && !str_contains($html, 'id="avis-membres"') && str_contains($html, 'id="signaler-avis-' . $avisZoe . '"'),
    'sans doublon : l\'avis public d\'une amie dans la section des amis seulement, avec « Signaler »');
$ok(Avis::repondre($lea, $avisZoe, 'Bien dit')['etat'] === 'ok', 'avis public d\'une amie : elle peut y répondre');
// Repassé entre amis : le « j'aime » de tom (pas un ami de zoe) part, le visiteur ne le lit plus.
$ok(Avis::ecrire($zoe, 'film', 500, 0, 'Public <i>et</i> sans spoiler.', false, 'amis')['message'] === 'Avis modifié : il n\'est plus public.' && Publics::pour(0, 'film', 500, 0, [], 'aimes') === []
    && (int) Db::run('SELECT COUNT(*) FROM avis_jaime WHERE avis_id = ? AND membre_id = ?', [$avisZoe, $tom])->fetchColumn() === 0, 'repassé en « Mes amis » : plus public, « j\'aime » des non-amis retirés');
$ok(Avis::ecrire($zoe, 'film', 500, 0, 'Public <i>et</i> sans spoiler.', false)['message'] === 'Avis modifié.' && Avis::mien($zoe, 'film', 500, 0)['visibilite'] === 'amis', 'sans choix posté : la visibilité ne change pas');
$post(['media' => 'film', 'id' => '501', 'saison' => '0', 'texte' => 'Drôle.', 'visibilite' => 'tous', 'retour' => '/film/501/']);
[, $e] = $appeler([A::class, 'ecrire']);
$ok($e !== null && $e->status === 400 && Avis::mien($lea, 'film', 501, 0) === null, 'formulaire : visibilité inconnue, 400 sans écriture');
$post(['media' => 'film', 'id' => '501', 'saison' => '0', 'texte' => 'Drôle.', 'visibilite' => 'public', 'retour' => '/film/501/']);
[, $e] = $appeler([A::class, 'ecrire']);
$html = $fiche('film', 501);
$ok($e !== null && $e->status === 303 && Avis::mien($lea, 'film', 501, 0)['visibilite'] === 'public' && str_contains($html, 'Avis publié pour tous.') && str_contains($html, 'Public : tout visiteur de la fiche le lit')
    && str_contains($html, '<summary>Modifier ou supprimer mon avis</summary>') && str_contains($html, 'name="visibilite" value="public" checked'), 'formulaire : avis public, confirmation visible, portée écrite, choix modifiable ensuite');
$export = Avis::exporter($lea);
$ok(in_array('public', array_column($export['avis'], 'visibilite'), true) && in_array('amis', array_column($export['avis'], 'visibilite'), true), 'export : le choix « Mes amis » ou « Public » de chaque avis');
Avis::ecrire($zoe, 'film', 500, 0, 'Encore public.', false, 'public');
Db::run('DELETE FROM membres WHERE id = ?', [$zoe]);
$ok(Avis::mien($zoe, 'film', 500, 0) === null && Publics::pour(0, 'film', 500, 0, [], 'aimes') === [], 'suppression du compte : ses avis publics partent avec lui');
$connecter('alex');

// ---------------------------------------------------------------- limite de débit
Db::run('DELETE FROM rate_limits');
$refus = null;
for ($i = 1; $i <= Avis::REPONSES_PAR_HEURE + 1; $i++) {
    $r = Avis::repondre($lea, $avisAlex, 'Réponse ' . $i);
    if ($r['etat'] !== 'ok') {
        $refus = [$i, $r['message']];
        break;
    }
}
$ok($refus === [Avis::REPONSES_PAR_HEURE + 1, Avis::TROP], 'débit : ' . Avis::REPONSES_PAR_HEURE . ' réponses par heure et par compte, la suivante refusée');
Db::run('DELETE FROM rate_limits');

// ---------------------------------------------------------------- export et suppression du compte
$export = Avis::exporter($alex);
$ok(count($export['avis']) === 2 && $export['avis'][0]['texte'] !== null && count($export['top']) === 12 && $export['reponses'] !== [] && !str_contains(json_encode($export), 'lea@'), 'export : avis, notes de saison, réponses et top du membre');
Db::run('DELETE FROM membres WHERE id = ?', [$alex]);
$ok((int) Db::run('SELECT COUNT(*) FROM avis WHERE membre_id = ?', [$alex])->fetchColumn() === 0 && (int) Db::run('SELECT COUNT(*) FROM tops WHERE membre_id = ?', [$alex])->fetchColumn() === 0
    && (int) Db::run('SELECT COUNT(*) FROM avis_reponses WHERE membre_id = ?', [$alex])->fetchColumn() === 0, 'suppression du compte : avis, réponses et top partent avec lui');

set_error_handler(static fn (): bool => true);
foreach (glob($base . '*') ?: [] as $f) {
    unlink($f);
}
restore_error_handler();
ob_end_flush();
fwrite(STDOUT, ($echecs === 0 ? 'Tous les cas passent.' : "$echecs cas en échec.") . PHP_EOL);
exit($echecs === 0 ? 0 : 1);
