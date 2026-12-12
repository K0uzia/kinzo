<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

/**
 * Tests du récap annuel (F19) et des stats absurdes (F18) : ouverture au 1er décembre, écrans sautés faute de donnée,
 * équivalences sourcées (rien à 0 heure), binge (coche en lot écartée), série la plus longue terminée, pays, année et
 * acteur seulement d'après le cache, cimetière et pile, ami le plus compatible, accès des pages (récap personnel) et
 * lien partagé.
 * Base SQLite temporaire, fiches posées à la main dans le cache. php tests/RecapTest.php (code 1 si un cas échoue).
 */

ob_start(); // session et en-têtes en ligne de commande
$base = sys_get_temp_dir() . '/recap-test-' . bin2hex(random_bytes(4)) . '.sqlite';
$_ENV['APP_ENV'] = 'local';
$_ENV['APP_KEY'] = str_repeat('cd', 32); // clé de test, jamais une vraie clé
$_ENV['APP_URL'] = 'https://site.exemple';
$_ENV['DB_DSN'] = 'sqlite:' . $base;
$_ENV['IMAGES_DIR'] = $base . '-images'; // images du test (marque de panne de TMDB comprise), jamais data/images
$_ENV['TMDB_API_READ'] = '';
$_ENV['TMDB_API_KEY'] = '';
require dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\Db;
use App\Core\HttpException;
use App\Core\Migrator;
use App\Membre\MembreAuth;
use App\Recap\Absurdes;
use App\Recap\Blocs;
use App\Recap\Liens;
use App\Recap\Recap;
use App\Recap\RecapController as R;
use App\Social\Profils;

Migrator::run();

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
$_SERVER['HTTP_HOST'] = 'site.exemple';

$mdp = 'quatre chats sur le toit';
foreach (['alex' => 'amis', 'lea' => 'amis', 'zoe' => 'prive'] as $pseudo => $vis) {
    Db::insert('INSERT INTO membres (email, pseudo, age_confirme_le, password_hash, confirme_le, cree_le, visibilite) VALUES (?, ?, ?, ?, ?, ?, ?)',
        [$pseudo . '@exemple.org', $pseudo, now(), password_hash($mdp, PASSWORD_ARGON2ID), now(), now(), $vis]);
}
[$alex, $lea, $zoe] = [1, 2, 3];
Db::run('INSERT INTO amities (membre_a, membre_b, demandeur_id, etat, cree_le, maj_le) VALUES (1, 2, 1, ?, ?, ?)', ['acceptee', now(), now()]);
Db::run('INSERT INTO amities (membre_a, membre_b, demandeur_id, etat, cree_le, maj_le) VALUES (1, 3, 1, ?, ?, ?)', ['acceptee', now(), now()]);

// Cache des fiches : deux films (l'un sans pays ni distribution), une série de 4 épisodes de 50 min, une série de 10
// épisodes de 30 min (abandonnée), une série sans nombre d'épisodes (à voir).
$oeuvre = static function (string $media, int $tmdb, string $type, string $titre, ?int $duree, ?int $annee, ?string $pays, ?array $distribution, ?int $nb = null): int {
    return Db::insert('INSERT INTO oeuvres (media, tmdb_id, type, titre, annee, duree, genres, pays, details, nb_episodes, affiche, complet, recupere_le) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, ?)',
        [$media, $tmdb, $type, $titre, $annee, $duree, json_encode(['Drame']), $pays, $distribution !== null ? json_encode(['distribution' => $distribution]) : null, $nb, '/' . $tmdb . '.jpg', now()]);
};
$acteur = ['p' => 77, 'nom' => 'Une Actrice', 'role' => 'Elle'];
$oeuvre('film', 10, 'film', 'Film A', 120, 2014, '["FR"]', [$acteur]);
$oeuvre('film', 11, 'film', 'Film B', 90, 2014, null, null);
$s1 = $oeuvre('serie', 20, 'serie', 'Série Longue', null, 2020, '["US"]', [$acteur], 4);
$s2 = $oeuvre('serie', 21, 'serie', 'Série Abandonnée', null, 2019, '["GB"]', null, 10);
$oeuvre('serie', 22, 'serie', 'Série Inconnue', null, 2018, null, null, null);
foreach ([[$s1, 4, 50], [$s2, 10, 30]] as [$o, $n, $min]) {
    $saison = Db::insert('INSERT INTO saisons (oeuvre_id, numero, nb_episodes, recupere_le) VALUES (?, 1, ?, ?)', [$o, $n, now()]);
    for ($e = 1; $e <= $n; $e++) {
        Db::run('INSERT INTO episodes (saison_id, numero, duree) VALUES (?, ?, ?)', [$saison, $e, $min]);
    }
}
// Images de fond (décor des écrans) : tous les titres sauf la série inconnue.
Db::run("UPDATE oeuvres SET fond = '/f' || tmdb_id || '.jpg' WHERE tmdb_id IN (10, 11, 20, 21)");
$voir = static function (int $m, string $media, int $tmdb, ?int $s, ?int $e, string $le): void {
    Db::run('INSERT INTO visionnages (membre_id, media, tmdb_id, saison, episode, passage, vu_le) VALUES (?, ?, ?, ?, ?, 1, ?)', [$m, $media, $tmdb, $s, $e, $le]);
};
$suivre = static function (int $m, string $media, int $tmdb, string $statut, int $fois = 0, ?int $note = null): void {
    Db::run('INSERT INTO suivis (membre_id, media, tmdb_id, statut, passage, fois, maj_le, ajoute_le, note) VALUES (?, ?, ?, ?, 1, ?, ?, ?, ?)', [$m, $media, $tmdb, $statut, $fois, now(), now(), $note]);
};

// ---------------------------------------------------------------- ouverture
$t = static fn (string $d): int => (int) strtotime($d . ' 12:00:00');
$ok(Recap::etat(2026, $t('2026-11-30')) === 'bientot' && Recap::etat(2026, $t('2026-12-01')) === 'ouvert', 'ouverture : année en cours fermée le 30 novembre, ouverte le 1er décembre');
$ok(Recap::etat(2025, $t('2026-03-01')) === 'ouvert' && Recap::etat(2027, $t('2026-12-31')) === 'futur', 'ouverture : année passée ouverte, année future inexistante');
$ok(Recap::ouverture(2026) === '1er décembre 2026', 'ouverture : date écrite « 1er décembre 2026 »');

// ---------------------------------------------------------------- équivalences
$ok(Absurdes::equivalences(0) === [], 'équivalences : rien à 0 minute');
$ok(Absurdes::equivalences(20) === [], 'équivalences : rien sous le minimum (20 min)');
$eq = array_column(Absurdes::equivalences(115200), null, 'cle');
$ok(($eq['tour_du_monde']['grand'] ?? '') === '1 fois' && str_contains($eq['tour_du_monde']['phrase'], 'environ une fois') && str_contains($eq['tour_du_monde']['phrase'], 'Phileas'),
    'équivalences : 115 200 min (80 jours), le tour du monde de Phileas Fogg environ une fois');
$eq = array_column(Absurdes::equivalences(57600), null, 'cle');
$ok(($eq['tour_du_monde']['grand'] ?? '') === "50\u{00A0}%" && str_contains($eq['tour_du_monde']['phrase'], 'environ 50'), 'équivalences : moitié du temps, « environ 50 % du tour du monde »');
$eq = array_column(Absurdes::equivalences(3531), null, 'cle');
$ok(($eq['harry_potter']['grand'] ?? '') === "12\u{00A0}fois" && !isset($eq['tour_du_monde']), 'équivalences : 3 531 min, Harry Potter lu 12 fois (296 min par lecture) ; tour du monde sous son minimum (5 %)');
$source = (string) file_get_contents(dirname(__DIR__) . '/config/recap.php');
$ok(stripos($source . json_encode(config('recap.equivalences'), JSON_UNESCAPED_UNICODE), 'huelgoat') === false, 'équivalences : aucune mention de Huelgoat (décision du 2026-12-10)');
foreach ((array) config('recap.equivalences') as $cle => $ref) {
    $ok((int) $ref['minutes'] > 0 && str_contains((string) $ref['fois'], '%s') && str_contains((string) $ref['part'], '%s'), 'équivalences : référence ' . $cle . ' complète');
}
$ok(substr_count($source, 'https://') >= 3 && substr_count($source, 'lu le 2026-') >= 3, 'équivalences : chaque référence a une adresse et une date de lecture');

// ---------------------------------------------------------------- binge
$v = static fn (string $media, string $le, int $duree): array => ['media' => $media, 'tmdb_id' => 1, 'vu_le' => $le, 'duree' => $duree];
$ok(Absurdes::binge([$v('serie', '2026-03-01 10:00:00', 50), $v('serie', '2026-03-01 11:00:00', 50), $v('serie', '2026-03-01 12:00:00', 50)])['minutes'] === 150, 'binge : trois épisodes le même jour, 150 min');
$ok(Absurdes::binge([$v('film', '2026-03-01 10:00:00', 180)]) === null, 'binge : un seul visionnage, pas de binge');
$ok(Absurdes::binge([$v('serie', '2026-03-01 10:00:00', 50), $v('serie', '2026-03-01 11:00:00', 50)]) === null, 'binge : moins de 2 h, pas de binge');
$lot = array_fill(0, 40, $v('serie', '2026-04-01 10:00:00', 45));
$ok((Absurdes::binge([...$lot, $v('serie', '2026-03-01 10:00:00', 90), $v('film', '2026-03-01 20:00:00', 100)])['jour'] ?? '') === '2026-03-01', 'binge : une journée de plus de 24 h (coche en lot) est écartée');

// ---------------------------------------------------------------- récap d'alex en 2026
foreach ([1, 2, 3, 4] as $e) {
    $voir($alex, 'serie', 20, 1, $e, '2026-03-14 ' . (10 + $e) . ':00:00');
}
$voir($alex, 'film', 10, null, null, '2026-05-02 21:00:00');
$voir($alex, 'film', 11, null, null, '2026-06-02 21:00:00');
$voir($alex, 'serie', 21, 1, 1, '2026-06-03 21:00:00');
$voir($alex, 'serie', 21, 1, 2, '2026-06-04 21:00:00');
$suivre($alex, 'serie', 20, 'vu', 1);
$suivre($alex, 'serie', 21, 'abandon');
$suivre($alex, 'film', 10, 'vu', 1, 9);
$suivre($alex, 'film', 11, 'vu', 1);
$suivre($alex, 'serie', 22, 'a_voir');
$suivre($alex, 'film', 12, 'a_voir'); // fiche absente du cache : 100 min par défaut
$voir($lea, 'film', 10, null, null, '2026-02-02 21:00:00');
$voir($zoe, 'film', 10, null, null, '2026-02-02 21:00:00');
$voir($zoe, 'film', 11, null, null, '2026-02-02 23:00:00');

$r = Recap::calculer($alex, 2026, true, true, 'alex', $t('2026-12-07'));
$ecrans = array_column($r['ecrans'], null, 'id');
$ok($r['minutes'] === 4 * 50 + 120 + 90 + 2 * 30, 'récap : temps de l\'année (4 × 50 + 120 + 90 + 2 × 30 min)');
$ok(array_key_first($ecrans) === 'ouverture' && ($ecrans['ouverture']['grand'] ?? '') === '2026' && ($ecrans['films']['grand'] ?? '') === '2' && ($ecrans['episodes']['grand'] ?? '') === '6', 'récap : ouverture, 2 films, 6 épisodes');
$ok(isset($ecrans['binge']) && str_contains($ecrans['binge']['phrase'], '14 mars') && str_contains($ecrans['binge']['phrase'], '4 épisodes'), 'récap : plus gros binge le 14 mars, 4 épisodes');
$ok(($ecrans['terminee']['affiche']['titre'] ?? '') === 'Série Longue' && str_contains($ecrans['terminee']['phrase'], '4 épisodes jusqu') && ($ecrans['terminee']['grand'] ?? '') === "3\u{00A0}h\u{00A0}20", 'récap : série la plus longue terminée (statut Vu), 4 épisodes, 3 h 20');
$ok(($ecrans['pays']['grand'] ?? '') === 'États-Unis', 'récap : pays le plus vu en temps, d\'après le cache (États-Unis, 200 min)');
$ok(($ecrans['annee']['grand'] ?? '') === '2014', 'récap : année de sortie aux titres les plus nombreux (2014, 2 titres)');
$ok(($ecrans['acteur']['grand'] ?? '') === 'Une Actrice', 'récap : tête d\'affiche croisée dans 2 titres');
$ok(($ecrans['note']['affiche']['titre'] ?? '') === 'Film A' && ($ecrans['note']['grand'] ?? '') === '4,5' && ($ecrans['note']['unite'] ?? '') === 'sur 5', 'récap : titre le mieux noté de l\'année, 4,5 sur 5');
$ok(($ecrans['ami']['avatar']['pseudo'] ?? '') === 'lea' && ($ecrans['ami']['grand'] ?? '') === "25\u{00A0}%", 'récap : ami le plus compatible de l\'année, profil visible (lea, 1 titre commun sur 4) ; zoe, profil privé, écartée');
$ok(($ecrans['ami']['sur'] ?? '') === 'Ton âme sœur de l\'année' && !str_contains(implode(' ', array_column($r['ecrans'], 'sur')), 'binôme'),
    'récap : l\'ami le plus compatible s\'appelle « Ton âme sœur de l\'année », jamais « binôme » (réservé au binôme de canapé de Mes stats)');
$restes = $ecrans['restes']['parts'] ?? [];
$ok(isset($restes['cimetiere']) && $restes['cimetiere']['grand'] === "4\u{00A0}h" && str_contains($restes['cimetiere']['phrase'], 'ta série abandonnée') && !isset($ecrans['cimetiere']), 'récap : cimetière, 8 épisodes restants de 30 min (4 h), dans l\'écran « Ce qui reste à voir »');
$ok(isset($restes['pile']) && str_contains($restes['pile']['phrase'], 'au moins') && str_contains($restes['pile']['phrase'], '(2 titres)') && $restes['pile']['grand'] === "1\u{00A0}h\u{00A0}40" && !isset($ecrans['pile']), 'récap : pile de la honte « au moins » 1 h 40 (film sans fiche à 100 min, série sans nombre d\'épisodes non comptée)');
$ok(($ecrans['films']['affiches'][0]['titre'] ?? '') === 'Film B' && ($ecrans['genre']['affiches'] ?? null) === [] && count($ecrans['mois']['barres'] ?? []) === 12, 'récap : affiches des films sans Film A (gardé pour le mieux noté), genre sans affiche (toutes déjà montrées), barres des 12 mois');
$ok(str_contains(Blocs::absurdes($alex, 'tout')['pile'] === null ? '' : 'pile', 'pile') && str_contains(\App\Core\View::capture('recap/absurdes', Blocs::absurdes($alex, 'tout', $t('2026-12-07')) + ['periode' => 'tout']), 'attendra son'), 'Mes stats : la série sans nombre d\'épisodes est signalée sous les cartes');
$ok(count(array_filter($r['ecrans'], static fn (array $e): bool => in_array($e['ton'], ['ambre', 'salle', 'rouge'], true))) === count($r['ecrans']), 'récap : chaque écran a sa couleur');

// Les mieux notés (retour de l'humain du 2026-12-10 : « meilleure note top 3 ») : trois titres au plus, départagés par la
// note, puis le visionnage le plus récent de l'année, puis le titre ; aucun titre noté : pas d'écran ; un seul : sa grande
// affiche ; deux ou trois : le podium, sans case vide ni titre inventé.
$noe = Db::insert('INSERT INTO membres (email, pseudo, age_confirme_le, password_hash, confirme_le, cree_le, visibilite) VALUES (?, ?, ?, ?, ?, ?, ?)',
    ['noe@exemple.org', 'noe', now(), password_hash($mdp, PASSWORD_ARGON2ID), now(), now(), 'amis']);
foreach ([30 => 'Podium A', 31 => 'Podium B', 32 => 'Podium C', 33 => 'Podium D', 34 => 'Podium E'] as $id => $titre) {
    $oeuvre('film', $id, 'film', $titre, 100, 2020, null, null);
}
$ecranNote = static function (int $m) use ($t): ?array {
    foreach (Recap::calculer($m, 2026, true, true, 'noe', $t('2026-12-07'))['ecrans'] as $e) {
        if ($e['id'] === 'note') {
            return $e;
        }
    }
    return null;
};
$voir($noe, 'film', 30, null, null, '2026-01-10 21:00:00');
$ok(Recap::mieuxNotes($noe, '2026-01-01 00:00:00', '2027-01-01 00:00:00') === [] && $ecranNote($noe) === null, 'mieux notés : aucun titre noté, pas d\'écran (rien d\'inventé)');
$suivre($noe, 'film', 30, 'vu', 1, 8);
$e = $ecranNote($noe);
$ok($e !== null && $e['compo'] === 'geant' && $e['podium'] === [] && $e['sur'] === 'Le mieux noté' && $e['grand'] === '4' && $e['affiche']['titre'] === 'Podium A',
    'mieux notés : un seul titre noté, sa note en grand (4 sur 5 ; son affiche est déjà celle de l\'ouverture), sans podium');
$voir($noe, 'film', 31, null, null, '2026-02-10 21:00:00');
$suivre($noe, 'film', 31, 'vu', 1, 10);
$e = $ecranNote($noe);
$ok($e !== null && $e['compo'] === 'podium' && array_column($e['podium'], 'titre') === ['Podium B', 'Podium A'] && array_column($e['podium'], 'note') === ['5', '4']
    && $e['sur'] === 'Les mieux notés' && $e['phrase'] === 'Podium B en tête, devant Podium A.', 'mieux notés : deux titres notés, un podium de deux places (5 puis 4 sur 5), aucune troisième case');
// Égalité de note : le titre vu le plus récemment dans l'année passe devant ; même jour : ordre alphabétique.
$voir($noe, 'film', 32, null, null, '2026-03-10 21:00:00');
$suivre($noe, 'film', 32, 'vu', 1, 10);
$voir($noe, 'film', 33, null, null, '2026-03-10 21:00:00');
$suivre($noe, 'film', 33, 'vu', 1, 10);
$voir($noe, 'film', 34, null, null, '2025-12-31 21:00:00'); // vu l'année d'avant : hors du récap 2026
$suivre($noe, 'film', 34, 'vu', 1, 10);
$top = Recap::mieuxNotes($noe, '2026-01-01 00:00:00', '2027-01-01 00:00:00');
$ok(array_column($top, 'titre') === ['Podium C', 'Podium D', 'Podium B'], 'mieux notés : trois au plus ; à note égale, le plus récemment vu d\'abord, puis l\'ordre alphabétique ; un titre vu une autre année n\'entre pas');
$e = $ecranNote($noe);
$ok($e !== null && $e['compo'] === 'podium' && count($e['podium']) === 3 && $e['phrase'] === 'Podium C en tête, devant Podium D et Podium B.'
    && array_filter($e['podium'], static fn (array $l): bool => $l['titre'] === '' || $l['note'] === '' || !isset($l['affiche']['titre'])) === [],
    'mieux notés : podium de trois places, chacune son titre, sa note et son affiche (ou un cadre à son titre)');
$html = \App\Core\View::capture('recap/recap', ['etat' => 'ouvert', 'annee' => 2026, 'moi' => true, 'pseudo' => 'noe', 'ariane' => [['/', 'Accueil'], ['/stats/wrapped/2026/', 'Wrapped 2026']], 'lien' => null,
    'recap' => Recap::calculer($noe, 2026, true, true, 'noe', $t('2026-12-07'))]);
$ok(preg_match('/<ol class="recap-podium recap-podium--3" data-recap-cascade="600">/', $html) === 1 && substr_count($html, '<li class="recap-podium__place">') === 3
    && str_contains($html, '<span class="recap-podium__note">5<span class="recap__unite"> sur 5</span></span><span class="recap-podium__titre">Podium C</span>'),
    'mieux notés : le podium s\'affiche en liste ordonnée, note et titre en texte lisible');
Db::run('DELETE FROM suivis WHERE membre_id = ?', [$noe]);
Db::run('DELETE FROM visionnages WHERE membre_id = ?', [$noe]);

// Lecture automatique : chaque écran a sa durée, d'après ce qu'il y a à lire et à regarder, bornée à 4,5 et 5,3 secondes
// (rythme d'un réel, retour du 2026-12-10, puis écrans rallongés de 2 s le même jour ; amorce de 0,7 s en plus : 4,5 à
// 6 s à l'écran) ; l'ouverture, 4,5 secondes.
$ok(count(array_filter($r['ecrans'], static fn (array $e): bool => is_int($e['duree'] ?? null) && $e['duree'] >= 4500 && $e['duree'] <= (isset($e['parts']) ? 6500 : 5300))) === count($r['ecrans'])
    && $r['ecrans'][0]['id'] === 'ouverture' && $r['ecrans'][0]['duree'] === 4500, 'durée : chaque écran entre 4,5 et 5,3 secondes (6,5 pour un écran fusionné en cases), l\'ouverture 4,5 secondes (écrans rallongés de 2 s le 2026-12-10)');
$court = ['id' => 'x', 'compo' => 'geant', 'sur' => 'Le compteur', 'grand' => '2', 'phrase' => 'films.'];
$long = ['phrase' => str_repeat('Une phrase longue à lire. ', 3)] + $court;
$ok(Recap::duree($court) === 4500 && Recap::duree($long) > Recap::duree($court) && Recap::duree(['phrase' => str_repeat('a', 2000)] + $court) === 5300, 'durée : 4,5 s au moins, plus longue pour plus de texte, 5,3 s au plus (avec l\'amorce de 0,7 s : 6 s)');
$moyen = ['phrase' => 'Une phrase de longueur moyenne, ni trop courte ni trop longue.'] + $court;
$ok(Recap::duree(['compo' => 'liste', 'classement' => array_fill(0, 4, [])] + $moyen) > Recap::duree(['compo' => 'geant'] + $moyen)
    && Recap::duree(['compo' => 'grille'] + $moyen) > Recap::duree(['compo' => 'geant'] + $moyen), 'durée : plus longue pour un classement ou des affiches à regarder');

// Une image ne revient jamais d'un écran à l'autre : fond de l'ouverture (titre le plus regardé, aussi l'affiche de fin),
// écrans à un titre montrés en image, rangées, tombes.
$images = [(int) $ecrans['ouverture']['fond']['oeuvre_id']];
foreach ($r['ecrans'] as $e) {
    if (in_array($e['compo'], ['plein', 'affiche'], true) && isset($e['affiche'])) {
        $images[] = (int) $e['affiche']['oeuvre_id'];
    }
    foreach ($e['affiches'] ?? [] as $o) {
        $images[] = (int) $o['oeuvre_id'];
    }
    foreach ($e['tombes'] ?? [] as $l) {
        if ($l['affiche'] !== null) {
            $images[] = (int) $l['affiche']['oeuvre_id'];
        }
    }
}
$ok(count($images) === count(array_unique($images)), 'récap : aucune affiche montrée deux fois (' . count($images) . ' images)');
// Décor : une image de fond d'un titre du membre, jamais deux fois, jamais celle de l'ouverture, jamais celle d'un titre
// dont l'affiche est déjà sur l'écran (sauf écran à un titre : le mieux noté pose son affiche sur sa propre image).
$decors = [(int) $ecrans['ouverture']['fond']['oeuvre_id']];
$ailleurs = true;
foreach ($r['ecrans'] as $e) {
    if (isset($e['decor'])) {
        $decors[] = (int) $e['decor']['oeuvre_id'];
        $ailleurs = $ailleurs && $e['decor']['fond'] !== null && !in_array($e['decor']['oeuvre_id'], array_column($e['affiches'] ?? [], 'oeuvre_id'), true);
    }
}
$ok(count($decors) > 1 && count($decors) === count(array_unique($decors)) && $ailleurs, 'récap : décors tirés des titres du membre, aucun montré deux fois, jamais sur l\'affiche du même titre (' . (count($decors) - 1) . ' écrans)');
$ok(!isset($ecrans['heures']['decor']) || $ecrans['heures']['decor']['titre'] !== $ecrans['ouverture']['fond']['titre'], 'récap : le compteur prend l\'image du titre suivant, pas celle de l\'ouverture');
$ok(($ecrans['terminee']['compo'] ?? '') === 'geant' && ($ecrans['terminee']['grand'] ?? '') === "3\u{00A0}h\u{00A0}20", 'récap : série terminée qui est aussi le titre le plus regardé, sans son affiche (déjà à l\'ouverture), sa durée en grand');
$voisins = true;
foreach ($r['ecrans'] as $i => $e) {
    $voisins = $voisins && ($i === 0 || ($e['ton'] !== $r['ecrans'][$i - 1]['ton'] && $e['compo'] !== $r['ecrans'][$i - 1]['compo']));
}
$ok($voisins, 'récap : deux écrans voisins n\'ont ni la même couleur ni la même composition');
$ok(count(array_unique(array_column($r['ecrans'], 'compo'))) >= count($r['ecrans']) - 3, 'récap : compositions variées (' . implode(', ', array_column($r['ecrans'], 'compo')) . ')');

$autre = Recap::calculer($alex, 2026, false, false, 'alex', $t('2026-12-07'));
$ids = array_column($autre['ecrans'], 'id');
$ok(!in_array('note', $ids, true) && !in_array('ami', $ids, true), 'récap d\'un ami : sans ses notes (non lisibles) ni son âme sœur');
$passe = Recap::calculer($alex, 2026, true, true, 'alex', $t('2027-01-15'));
$ok(!in_array('restes', array_column($passe['ecrans'], 'id'), true), 'récap d\'une année passée : ni cimetière ni pile (état d\'aujourd\'hui)');
$ok(Recap::calculer($alex, 2025, true, true, 'alex')['ecrans'] === [], 'récap : année sans visionnage, aucun écran');
$seul = Recap::calculer($lea, 2026, true, true, 'lea', $t('2026-12-07'));
$ids = array_column($seul['ecrans'], 'id');
$ok(!in_array('binge', $ids, true) && !in_array('mois', $ids, true) && !in_array('annee', $ids, true) && !in_array('episodes', $ids, true), 'récap avec un seul film : binge, mois, année de sortie et épisodes sautés');
$ok(Absurdes::pays([['media' => 'film', 'tmdb_id' => 11, 'duree' => 90]]) === null && Absurdes::acteur([['media' => 'film', 'tmdb_id' => 11, 'duree' => 90]]) === null, 'absurdes : pays et acteur masqués quand le cache ne les a pas (jamais estimés)');

// Visionnages importés sans date (décision du 2026-12-09) : d'aucune année, d'aucun jour.
$ok(Absurdes::binge(array_map(static fn (array $x): array => $x + ['sans_date' => true], [$v('serie', '2026-03-01 10:00:00', 90), $v('serie', '2026-03-01 11:00:00', 90)])) === null,
    'binge : visionnages sans date jamais comptés dans une journée');
foreach ([3, 4, 5, 6, 7, 8] as $e) {
    Db::run('INSERT INTO visionnages (membre_id, media, tmdb_id, saison, episode, passage, vu_le, date_inconnue) VALUES (?, ?, ?, ?, ?, 1, ?, 1)', [$alex, 'serie', 21, 1, $e, '2026-12-05 10:00:00']);
}
Db::run('INSERT INTO visionnages (membre_id, media, tmdb_id, saison, episode, passage, vu_le, date_inconnue) VALUES (?, ?, ?, ?, ?, 1, ?, 1)', [$lea, 'film', 11, null, null, '2025-12-05 10:00:00']);
$sd = Recap::calculer($alex, 2026, true, true, 'alex', $t('2026-12-07'));
$sdEcrans = array_column($sd['ecrans'], null, 'id');
$ok($sd['minutes'] === $r['minutes'] && ($sdEcrans['episodes']['grand'] ?? '') === '6' && array_column($sdEcrans['mois']['barres'] ?? [], 'part') === array_column($ecrans['mois']['barres'], 'part')
    && !in_array(2025, Recap::annees($lea, $t('2026-12-07')), true), 'récap : visionnages sans date hors du récap (temps, épisodes, mois) et d\'aucune année');
Db::run('DELETE FROM visionnages WHERE date_inconnue = 1');

// ---------------------------------------------------------------- Mes stats : « Les absurdes »
$ok(MembreAuth::connexion('alex@exemple.org', $mdp) === 'ok', 'compte alex connecté');
$bloc = Blocs::stats('tout');
$ok(str_contains($bloc, 'Les absurdes') && str_contains($bloc, 'Le cimetière') && str_contains($bloc, 'La pile de la honte'), 'Mes stats : bloc « Les absurdes » avec cimetière et pile');
$ok(str_contains(Blocs::acces($t('2026-12-07')), '/stats/wrapped/2026/') && !str_contains(Blocs::acces($t('2026-11-07')), '/stats/wrapped/2026/'), 'Mes stats : lien du Wrapped 2026 en décembre seulement');
$ok(str_contains(Blocs::acces($t('2027-01-15')), 'Ton Wrapped 2026 est prêt') && !str_contains(Blocs::acces($t('2027-01-16')), 'est prêt')
    && str_contains(Blocs::acces($t('2027-01-16')), 'href="/stats/wrapped/2026/"') && !str_contains(Blocs::acces($t('2027-01-16')) . Blocs::acces($t('2026-12-07')), 'récap'),
    'Mes stats : Wrapped 2026 mis en avant jusqu\'au 15 janvier, puis toujours ouvert en lien ; jamais « récap »');

// ---------------------------------------------------------------- pages et accès
$_SERVER['REQUEST_URI'] = '/stats/wrapped/2026/';
[$html, $e] = $appeler(static fn () => R::moi('2026'));
$ok($e === null && str_contains($html, 'data-recap') && str_contains($html, 'Télécharger l\'image') && str_contains($html, 'noindex'), 'page : Wrapped 2026 d\'alex, écrans et bouton d\'image');
$ok(str_contains($html, '<title>Wrapped 2026 · Kinzo</title>') && str_contains($html, '>Ton Wrapped</h1>') && str_contains($html, '>Partager ton Wrapped</h2>') && str_contains($html, 'Ton Wrapped 2026</h2>')
    && preg_match('#<li[^>]*>\s*<a href="/stats/wrapped/2026/"[^>]*>Wrapped 2026</a>#', $html) + preg_match('#"name":\s*"Wrapped 2026"#', $html) >= 1,
    'page : nommée « Wrapped » (titre, ouverture, fin, partage, fil d\'Ariane)');
$ok(!preg_match('/>[^<]*\b[Rr]écap\b[^<]*</u', preg_replace('#<(script|style)\b.*?</\1>#s', '', $html)), 'page : aucun « récap » dans le texte affiché');
$ok(substr_count($html, 'id="ecran-equivalences"') === 1 && substr_count($html, 'id="ecran-restes"') === 1 && !str_contains($html, 'id="ecran-eq-') && !str_contains($html, 'id="ecran-cimetiere"')
    && !str_contains($html, 'id="ecran-pile"') && str_contains($html, '>Le cimetière</h3>') && str_contains($html, '>La pile de la honte</h3>') && stripos($html, 'huelgoat') === false,
    'écrans fusionnés : équivalences en un écran, cimetière et pile en un écran (titres en h3), aucune mention de Huelgoat');
$ok(preg_match('/(Warning|Notice|Deprecated)<\/b>:|Undefined array key/', $html) !== 1, 'page : aucun avertissement PHP dans le Wrapped');
$ok(!str_contains($html, 'binôme') && (!str_contains($html, 'recap-duo') || str_contains($html, 'Ton âme sœur de l')), 'page : écran de l\'ami le plus compatible titré « Ton âme sœur de l\'année », aucun « binôme »');

// Story animée : sans JavaScript, ni barre, ni bouton Pause, ni partage (hidden, montrés par recap.js) ; une durée par
// écran ; les années ne comptent pas ; partage par une fenêtre du site, sans script ni lien tiers, sans lien vers le récap.
$ok(preg_match('/<div class="recap__haut" hidden data-recap-haut>/', $html) === 1 && preg_match('/<button class="recap__lecture" type="button" hidden data-recap-lecture>/', $html) === 1,
    'story : barre de progression et bouton Pause cachés sans JavaScript');
$ok(str_contains($html, '>Mettre en pause<') && substr_count($html, 'class="recap__remplie"') === substr_count($html, ' data-ecran'), 'story : bouton Pause nommé, une barre par écran');
$ok(preg_match('/id="ecran-ouverture".*?<p class="recap__depart" hidden data-recap-depart><button class="bouton recap__commencer" type="button" data-recap-commencer>Commencer<\/button>/s', $html) === 1
    && preg_match('/<button class="recap__lecture recap__quitter" type="button" hidden data-recap-quitter aria-label="Quitter le plein écran">/', $html) === 1
    && substr_count($html, '<span class="recap__projecteur" aria-hidden="true" inert data-recap-projecteur>') === 1,
    'plein écran : Commencer sur l\'ouverture et Quitter, cachés sans JavaScript ; un seul faisceau décoratif et inerte pour la scène');
// Firefox : le multiply du décor remplacé par son équivalent sans mélange (filtre #recap-ombre, une fois dans la page) ;
// décor et image de l'ouverture dans des calques qui défilent, inertes (jamais atteints au clavier).
$ok(substr_count($html, '<filter id="recap-ombre" color-interpolation-filters="sRGB">') === 1
    && preg_match_all('/<span class="recap__fond" aria-hidden="true" inert><span class="recap__cale"><img /', $html) === substr_count($html, 'class="recap__fond"'),
    'Firefox : filtre du décor présent une fois, image de l\'ouverture dans son calque, décor et fond inertes');
// Décor des écrans : l'image de fond d'un titre du membre, décorative, chargée à l'approche ; côtés alternés sur grand écran.
preg_match_all('/<span class="recap__decor" aria-hidden="true" inert><img [^>]*>/', $html, $decors);
$ok(count($decors[0]) > 0 && count($decors[0]) === substr_count($html, 'class="recap__decor"') && array_filter($decors[0], static fn (string $d): bool => !str_contains($d, 'alt=""') || !str_contains($d, 'loading="lazy"') || !preg_match('#src="/images/oeuvre/\d+/f\d+\.webp#', $d)) === [],
    'décor : image de fond servie par Kinzo, décorative (alt vide), chargée à l\'approche (' . count($decors[0]) . ' écrans)');
preg_match_all('/<section [^>]*data-ecran[^>]*>/', $html, $sections);
$avecDuree = array_filter($sections[0], static fn (string $s): bool => preg_match('/data-duree="(\d+)"/', $s, $m) === 1 && (int) $m[1] >= 4500 && (int) $m[1] <= 6500);
$ok(count($avecDuree) === count($sections[0]) - 1 && !str_contains(end($sections[0]), 'data-duree'), 'story : une durée sur chaque écran, aucune sur le dernier (la lecture s\'y arrête)');
$ok(preg_match('/id="ecran-ouverture".*?<p class="recap__grand[^"]*">2026/s', $html) === 1 && preg_match('/<p class="recap__grand[^"]*" data-recap-compte>/', $html) === 1,
    'story : les chiffres comptent, l\'année de l\'ouverture non');
$ok(preg_match('/data-recap-aide="auto"/', $html) === 1 && preg_match('/hidden data-recap-aide="manuel"/', $html) === 1 && str_contains($html, 'data-recap-sans-js'), 'story : aides lecture automatique et manuelle cachées, phrase sans JavaScript');
$ok(preg_match('/<button class="bouton" type="button" hidden aria-haspopup="dialog" data-recap-ouvrir>Partager l\'image<\/button>/', $html) === 1
    && preg_match('/<dialog class="fenetre recap-partage"[^>]*data-recap-partage>/', $html) === 1 && !preg_match('/<dialog[^>]*\bopen\b/', $html),
    'partage : bouton caché sans JavaScript, fenêtre fermée');
$ok(str_contains($html, 'value="story" checked') && str_contains($html, 'value="carre"') && str_contains($html, 'data-recap-partager') && str_contains($html, 'data-recap-copier'), 'partage : formats story et carré, partager, télécharger, copier');
$ok(preg_match('/<script[^>]+src="(https?:)?\/\//', $html) !== 1 && preg_match('/<iframe|share(r|Article)|twitter\.com|facebook\.com|intent\/tweet/i', $html) !== 1, 'partage : aucun script ni bouton tiers');
$ok(str_contains($html, 'data-site="' . parse_url((string) config('legal.url'), PHP_URL_HOST) . '"') && !str_contains($html, 'data-site="http'),'partage : seule l\'adresse du site accompagne l\'image (jamais celle du récap)');
// Son (décision du 2026-12-09) : bouton caché sans JavaScript, coupé au départ, aucun lecteur ni fichier chargé par la
// page ; chaque fichier existe, sous CC0 ou CC BY (décision du 2026-12-10), cité sur /credits/ et dans NOTICE.
$ok(preg_match('/<button class="recap__lecture recap__son" type="button" hidden aria-pressed="false" data-recap-son data-sons="([^"]+)" data-son-module="[^"]*\/recap-son\.js[^"]*">/', $html, $m) === 1
    && preg_match('/<audio|<video|\.mp3"[^>]*rel="preload"/', $html) !== 1, 'son : bouton Son caché sans JavaScript, coupé, aucun lecteur ni préchargement');
// Noms seuls quand chaque fichier est /assets/son/{nom}.mp3 (recap.js refait l'adresse), sinon JSON.
$attribut = html_entity_decode($m[1] ?? '{}', ENT_QUOTES);
$fichiers = str_starts_with($attribut, '{') ? json_decode($attribut, true)
    : array_combine($n = explode(' ', $attribut), array_map(static fn (string $x): string => '/assets/son/' . $x . '.mp3', $n));
$ok(is_array($fichiers) && $fichiers === array_map(static fn (array $s): string => (string) $s['fichier'], (array) config('recap.sons')), 'son : chaque fichier relu depuis la page tel que config/recap.php le déclare');
$sons = (array) config('recap.sons');
$notice = (string) file_get_contents(dirname(__DIR__) . '/NOTICE');
$credits = (string) file_get_contents(dirname(__DIR__) . '/templates/legal/credits.php');
$ok(is_array($fichiers) && array_keys($fichiers) === ['musique', 'projecteur', 'sonnette', 'vent', 'glas', 'bulle-1', 'bulle-2', 'bulle-3', 'bulle-4', 'plop', 'carte-1', 'carte-2', 'glisse', 'bois', 'remontoir', 'rideau', 'confettis', 'tampon', 'frappe', 'declic', 'interrupteur', 'livre', 'pierre', 'murmure', 'dechirure'] && array_filter($sons, static fn (array $s): bool => !is_file(dirname(__DIR__) . '/public' . $s['fichier'])
    || filesize(dirname(__DIR__) . '/public' . $s['fichier']) > (str_ends_with($s['fichier'], '/musique.mp3') ? 600 : 50) * 1024 || !in_array($s['licence'], ['CC0 1.0', 'CC BY 4.0'], true) || !str_starts_with((string) ($s['licence_url'] ?? ''), 'https://creativecommons.org/')
    || !str_starts_with($s['source'], 'https://') || ($s['source_nom'] ?? '') === '' || $s['titre'] === '' || $s['auteur'] === '' || $s['modif'] === ''
    || !str_contains($notice, basename($s['fichier'])) || !str_contains($notice, $s['source']) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $s['lu_le']) !== 1) === []
    && str_contains($credits, "config('recap.sons'"), 'son : la musique, le projecteur, la sonnette, le vent, la cloche et les bruitages de la mise en scène (revus le 2026-12-11), présents, musique sous 600 Ko et bruitages sous 50 Ko, CC0 ou CC BY avec lien de licence, titre, auteur, source et modifications, date de lecture, cités dans NOTICE et sur /credits/');
$ok(!preg_match('/Qvantor|Chime|Achievement|Whoosh|Wide Open|Macak|253758|CHallSmith|870811|Silent Film/i', $notice . json_encode($sons)) && array_diff(array_map('basename', glob(dirname(__DIR__) . '/public/assets/son/*') ?: []), ['musique.mp3', 'projecteur.mp3', 'sonnette.mp3', 'vent.mp3', 'glas.mp3', 'bulle-1.mp3', 'bulle-2.mp3', 'bulle-3.mp3', 'bulle-4.mp3', 'plop.mp3', 'carte-1.mp3', 'carte-2.mp3', 'glisse.mp3', 'bois.mp3', 'remontoir.mp3', 'rideau.mp3', 'confettis.mp3', 'tampon.mp3', 'frappe.mp3', 'declic.mp3', 'interrupteur.mp3', 'livre.mp3', 'pierre.mp3', 'murmure.mp3', 'dechirure.mp3']) === [], 'son : plus aucun carillon, « succès », whoosh, caisse enregistreuse ni ancien projecteur, aucun fichier son en trop');
// Bruitages (revus le 2026-12-11) : chaque son que recap.js joue (ses appels, et les repères de la mise en scène rangés
// dans recap-son.js) existe dans config/recap.php (sons) ; plus de caisse
// enregistreuse ; la sonnette et la cloche restent basses (retour de l'humain : « la clochette trop fort »).
$js = (string) file_get_contents(dirname(__DIR__) . '/public/assets/js/recap.js') . file_get_contents(dirname(__DIR__) . '/public/assets/js/recap-son.js');
preg_match_all("/bruit\\('([a-z0-9-]+)'|son: (?:'([a-z0-9-]+)'|\\[([^\\]]+)\\])/", $js, $appels, PREG_SET_ORDER);
$joues = [];
foreach ($appels as $a) {
    foreach (array_filter([$a[1] ?? '', $a[2] ?? '']) as $n) {
        $joues[] = $n;
    }
    if (($a[3] ?? '') !== '') {
        preg_match_all("/'([a-z0-9-]+)'/", $a[3], $v);
        array_push($joues, ...$v[1]);
    }
}
$ok(count($joues) >= 20 && array_diff(array_unique($joues), array_keys($sons)) === [] && !str_contains($js, "'billet'") && !str_contains(json_encode($sons), 'Cash Register')
    && preg_match("/bruit\\('sonnette', 0\\.(\\d+)/", $js, $sn) === 1 && (float) ('0.' . $sn[1]) <= 0.25 && preg_match("/bruit\\('glas', 0\\.(\\d+)/", $js, $gl) === 1 && (float) ('0.' . $gl[1]) <= 0.15,
    'son : chaque bruitage joué par recap.js est déclaré (config/recap.php), plus de caisse enregistreuse, sonnette et cloche basses');
$ok(($sons['musique']['titre'] ?? '') === 'Essaouira' && ($sons['musique']['auteur'] ?? '') === 'Amine Maxwell' && ($sons['musique']['licence'] ?? '') === 'CC BY 4.0'
    && ($sons['musique']['source'] ?? '') === 'https://archive.org/details/amine-maxwell-essaouira' && ($sons['musique']['origine'] ?? '') === 'https://soundcloud.com/aminemaxwell/essaouira'
    && str_contains($notice, 'https://soundcloud.com/aminemaxwell/essaouira') && str_contains($notice, 'https://creativecommons.org/licenses/by/4.0/') && str_contains($notice, 'Amine Maxwell')
    && str_contains($page_credits = \App\Core\View::capture('legal/credits', ['page_titre' => 'Crédits', 'polices' => []]), '«&nbsp;Essaouira&nbsp;», par Amine Maxwell')
    && str_contains($page_credits, '<a href="https://archive.org/details/amine-maxwell-essaouira">archive.org</a>, d\'abord publié sur <a href="https://soundcloud.com/aminemaxwell/essaouira">SoundCloud</a>')
    && str_contains($page_credits, '<a href="https://creativecommons.org/licenses/by/4.0/deed.fr">CC BY 4.0</a>') && str_contains($page_credits, e((string) $sons['musique']['modif']))
    && !preg_match('/domaine public par leurs auteurs|CHallSmith|Silent Film/i', $page_credits), "son : la musique est « Essaouira » d'Amine Maxwell (choix de l'humain du 2026-12-10), CC BY 4.0 : titre, auteur, sources SoundCloud et archive.org, licence et modifications cités dans NOTICE et sur /credits/");
$ok(($sons['projecteur']['source'] ?? '') === 'https://freesound.org/people/imagery2/sounds/458569/' && ($sons['projecteur']['auteur'] ?? '') === 'imagery2', "son : le projecteur est « 35mm-film-projector-start » d'imagery2 (choix de l'humain du 2026-12-10)");
foreach (['2099', 'abcd', '26', '2026x'] as $mauvais) {
    [, $e] = $appeler(static fn () => R::moi($mauvais));
    $ok($e !== null && $e->status === 404, 'page : année « ' . $mauvais . ' » introuvable');
}
// Récap personnel (décision du 2026-12-09) : visible de son seul membre ; /@pseudo/recap/ d'un autre, même 404 qu'un
// pseudo inconnu ; partage par un lien secret (App\Recap\Liens), en lecture, avec ou sans compte.
[, $e] = $appeler(static fn () => R::ami('alex', '2026'));
$ok($e !== null && $e->status === 303 && $e->location === '/stats/wrapped/2026/', 'page : son propre pseudo renvoie vers /stats/wrapped/2026/');
[, $e] = $appeler(static fn () => R::ancienne('2026'));
$ok($e !== null && $e->status === 301 && $e->location === '/stats/wrapped/2026/', 'ancienne adresse /stats/recap/2026/ : 301 vers /stats/wrapped/2026/');
[, $e] = $appeler(static fn () => R::ancienne('2099'));
$ok($e !== null && $e->status === 404, 'ancienne adresse d\'une année future : 404');
[, $e] = $appeler(static fn () => R::ami('zoe', '2026'));
$ok($e !== null && $e->status === 404 && $e->getMessage() === Profils::INTROUVABLE, 'page : récap de zoe (son amie), même 404 qu\'un pseudo inconnu');
[, $e2] = $appeler(static fn () => R::ami('personne', '2026'));
$ok($e2 !== null && $e2->status === 404 && $e2->getMessage() === $e->getMessage(), 'page : pseudo inconnu, même réponse');
$ok(Liens::actif() && str_contains($html, 'action="/stats/wrapped/2026/lien/"') && str_contains($html, '>Partager le lien</button>')
    && preg_match('/data-recap-lien-montre hidden>/', $html) === 1 && preg_match('/data-recap-lien-etat hidden>/', $html) === 1 && str_contains($html, 'value=""'),
    'fin du récap : « Partager le lien », sans lien ni « Couper le lien » au départ');
[$html] = $appeler(static fn () => \App\Social\SocialController::profil('alex'));
$ok(str_contains($html, '/stats/wrapped/2026/') && str_contains($html, 'Ton Wrapped') && !str_contains($html, '/stats/recap/') && !str_contains($html, '/@alex/recap/') && !str_contains($html, 'recap/visibilite') && !str_contains($html, 'Qui le voit'),
    'profil : chez soi, le Wrapped mène à /stats/wrapped/, sans réglage « Qui le voit »');
$compte = static fn (): int => (int) Db::run('SELECT COUNT(*) FROM recap_liens WHERE membre_id = ?', [$alex])->fetchColumn();
\App\Core\Csrf::$onReject = static function (int $statut, string $message): void {
    throw new HttpException($statut, $message);
};
$_SERVER['HTTP_ORIGIN'] = 'https://site.exemple';
$_POST = [];
[, $e] = $appeler(static fn () => R::creerLien('2026'));
$ok($e !== null && $e->status === 403 && $compte() === 0, 'lien : POST sans jeton CSRF refusé (403), aucun lien créé');
$_POST = ['_csrf' => \App\Core\Csrf::token()];
[, $e] = $appeler(static fn () => R::creerLien('2099'));
$ok($e !== null && $e->status === 404 && $compte() === 0, 'lien : année future refusée');
[, $e] = $appeler(static fn () => R::creerLien('2026'));
$ok($e !== null && $e->status === 303 && $e->location === '/stats/wrapped/2026/#ecran-fin' && $compte() === 1, 'lien : créé, retour sur la fin du Wrapped');
$_POST = [];
[$html] = $appeler(static fn () => R::moi('2026'));
$jeton1 = preg_match('#value="https://site\.exemple/wrapped/([A-Za-z0-9_-]{24})/"#', $html, $m) === 1 ? $m[1] : '';
$ok($jeton1 !== '' && preg_match('/data-recap-lien-creer hidden>/', $html) === 1 && preg_match('/data-recap-lien-etat>/', $html) === 1 && str_contains($html, 'il ne s\'affichera plus ici'),
    'lien : sans JavaScript, l\'adresse s\'affiche une fois dans la page (https://site.exemple/wrapped/…/), avec « Couper le lien »');
$ok((int) Db::run('SELECT COUNT(*) FROM recap_liens WHERE jeton_hash = ?', [hash('sha256', $jeton1)])->fetchColumn() === 1
    && (int) Db::run('SELECT COUNT(*) FROM recap_liens WHERE jeton_hash = ?', [$jeton1])->fetchColumn() === 0, 'lien : seul le SHA-256 du jeton est en base (jeton de 144 bits)');
[$html] = $appeler(static fn () => R::moi('2026'));
$ok(!str_contains($html, $jeton1) && str_contains($html, '>Nouveau lien</button>') && str_contains($html, 'Lien actif depuis le ') && preg_match('/data-recap-lien-etat>/', $html) === 1,
    'lien : page suivante, l\'adresse n\'est plus montrée ; « Nouveau lien » et « Couper le lien »');
MembreAuth::deconnexion();
$_SERVER['REQUEST_URI'] = '/recap/' . $jeton1 . '/';
[, $e] = $appeler(static fn () => R::ancienLien($jeton1));
$ok($e !== null && $e->status === 301 && $e->location === '/wrapped/' . $jeton1 . '/', 'ancien lien /recap/{jeton}/ : 301 vers /wrapped/{jeton}/, même jeton, chemin du site');
[, $e] = $appeler(static fn () => R::ancienLien('..%2F..%2Fetc'));
$ok($e !== null && $e->status === 404 && $e->location === null, 'ancien lien de forme fausse : 404, aucune redirection');
$_SERVER['REQUEST_URI'] = '/wrapped/' . $jeton1 . '/';
[$html, $e] = $appeler(static fn () => R::partage($jeton1));
$ok($e === null && str_contains($html, 'Le Wrapped de alex') && str_contains($html, 'Le Wrapped 2026 de alex</h2>') && str_contains($html, '<meta name="robots" content="noindex">'),
    'lien : un visiteur sans compte ouvre le récap d\'alex, en noindex');
$ok(!str_contains($html, 'data-recap-ouvrir') && !str_contains($html, 'data-recap-partage') && !str_contains($html, 'data-recap-lien') && !str_contains($html, '/lien/')
    && !str_contains($html, 'recap-duo') && !str_contains($html, 'meilleure note') && str_contains($html, 'Découvrir Kinzo'),
    'lien : en lecture, sans partage de l\'image ni du lien, sans l\'ami le plus compatible ni la meilleure note');
$ok(str_contains($html, 'href="/compte/connexion/"') && !str_contains($html, 'retour=%2Fwrapped%2F') && !str_contains($html, 'value="/wrapped/'),
    'lien : le jeton ne part dans aucune autre adresse (connexion, inscription sans « retour »)');
$ok(str_contains($html, 'data-compte-fenetre') && preg_match('#data-compte-scripts="[^"]*/mot-de-passe\.js[^"]*/fenetre-compte\.js#', $html) === 1 && str_contains($html, '/fenetre-compte-geste.js')
    && preg_match('#<script src="[^"]*/(?:fenetre-compte|mot-de-passe)\.js#', $html) === 0 && preg_match('#<link rel="stylesheet" href="[^"]*/espace-membre\.css#', $html) === 0,
    'lien : fenêtre du compte dans la page, sa feuille et ses scripts demandés au premier geste (objectif de 100 Ko)');
[, $e] = $appeler(static fn () => R::ami('alex', '2026'));
$ok($e !== null && $e->status === 404 && $e->getMessage() === Profils::INTROUVABLE, 'page : un visiteur sur /@alex/recap/2026/, même 404 qu\'un pseudo inconnu');
foreach (['', 'abc', str_repeat('a', 24), substr($jeton1, 0, 23), $jeton1 . 'x', '..%2F..%2Fetc', strtoupper($jeton1) === $jeton1 ? strtolower($jeton1) : strtoupper($jeton1)] as $faux) {
    [, $e] = $appeler(static fn () => R::partage($faux));
    $ok($e !== null && $e->status === 404 && $e->getMessage() === 'Page introuvable.', 'lien : faux jeton « ' . $faux . ' », 404');
}
$ok(MembreAuth::connexion('lea@exemple.org', $mdp) === 'ok', 'compte lea connecté');
[, $e] = $appeler(static fn () => R::ami('alex', '2026'));
$ok($e !== null && $e->status === 404 && $e->getMessage() === Profils::INTROUVABLE, 'page : lea, amie d\'alex, même 404 qu\'un pseudo inconnu');
[$html] = $appeler(static fn () => \App\Social\SocialController::profil('alex'));
$ok(str_contains($html, 'Dans tes amis') && !str_contains(strstr($html, '<main') ?: $html, 'wrapped/20') && !str_contains($html, 'profil-talon'), 'profil : lea voit le profil d\'alex, mais ni talon ni lien du Wrapped dans la page (le bouton de l\'en-tête mène au sien)');
[$html, $e] = $appeler(static fn () => R::partage($jeton1));
$ok($e === null && str_contains($html, 'Le Wrapped de alex') && !str_contains($html, 'data-recap-lien') && str_contains($html, 'Retour à l&#039;accueil'), 'lien : lea, connectée, l\'ouvre aussi en lecture');
MembreAuth::deconnexion();
$ok(MembreAuth::connexion('alex@exemple.org', $mdp) === 'ok', 'compte alex connecté');
$_POST = ['_csrf' => \App\Core\Csrf::token()];
$appeler(static fn () => R::creerLien('2026'));
$_POST = [];
[$html] = $appeler(static fn () => R::moi('2026'));
$jeton2 = preg_match('#/wrapped/([A-Za-z0-9_-]{24})/"#', $html, $m) === 1 ? $m[1] : '';
[, $e] = $appeler(static fn () => R::partage($jeton1));
[$html2, $e2] = $appeler(static fn () => R::partage($jeton2));
$ok($jeton2 !== '' && $jeton2 !== $jeton1 && $compte() === 1 && $e !== null && $e->status === 404 && $e2 === null && str_contains($html2, 'Le Wrapped de alex'),
    'lien : recréé, l\'ancien ne marche plus (404), le nouveau ouvre le récap ; un seul lien par année');
$_POST = [];
[, $e] = $appeler(static fn () => R::couperLien('2026'));
$ok($e !== null && $e->status === 403 && $compte() === 1, 'lien : « Couper le lien » sans jeton CSRF refusé (403), le lien reste');
$_POST = ['_csrf' => \App\Core\Csrf::token()];
[, $e] = $appeler(static fn () => R::couperLien('2026'));
$_POST = [];
[, $e2] = $appeler(static fn () => R::partage($jeton2));
$ok($e !== null && $e->status === 303 && $e->location === '/stats/wrapped/2026/#ecran-fin' && $compte() === 0 && $e2 !== null && $e2->status === 404, 'lien : coupé, il ne s\'ouvre plus (404)');
[$html] = $appeler(static fn () => R::moi('2026'));
$ok(str_contains($html, '>Partager le lien</button>') && str_contains($html, 'Lien coupé : il ne s&#039;ouvre plus.') && preg_match('/data-recap-lien-etat hidden>/', $html) === 1,
    'lien : sans JavaScript, la phrase « Lien coupé » dans la fin du récap, « Partager le lien » revient');
$_POST = ['_csrf' => \App\Core\Csrf::token()];
$appeler(static fn () => R::creerLien('2025'));
$_POST = [];
$ok(App\Recap\Liens::duMembre($alex) !== [] && array_column(App\Recap\Liens::duMembre($alex), 'annee') === [2025], 'lien : dans l\'export des données (année et date, jamais le jeton)');
// Base sans la migration 580 : aucun lien, aucune erreur.
$actif = new ReflectionProperty(Liens::class, 'actif');
$actif->setValue(null, false);
[$html, $e] = $appeler(static fn () => R::moi('2026'));
[, $e2] = $appeler(static fn () => R::partage($jeton2));
$ok($e === null && str_contains($html, 'data-recap') && !str_contains($html, 'data-recap-lien') && Liens::duMembre($alex) === [] && $e2 !== null && $e2->status === 404,
    'sans la migration 580 : récap servi sans « Partager le lien », lien en 404');
$actif->setValue(null, null);
MembreAuth::deconnexion();

// Mise en avant : du 1er décembre au 15 janvier inclus (talon, accueil, Mes stats), sinon rien.
$ok(Recap::enAvant($t('2026-11-30')) === null && Recap::enAvant($t('2026-12-01')) === 2026 && Recap::enAvant($t('2026-12-31')) === 2026
    && Recap::enAvant($t('2027-01-15')) === 2026 && Recap::enAvant($t('2027-01-16')) === null && Recap::enAvant($t('2027-06-01')) === null,
    'mise en avant : du 1er décembre au 15 janvier inclus');
// Bouton « Wrapped » de la navigation (décision du 2026-12-10) : même période, membre qui a vu quelque chose cette année-là.
$nav = static fn (int $id, string $jour): ?array => App\Navigation\Navigation::wrapped(['id' => $id], $t($jour));
$ok(($nav($alex, '2026-12-01')['href'] ?? '') === '/stats/wrapped/2026/' && ($nav($alex, '2027-01-15')['annee'] ?? 0) === 2026
    && $nav($alex, '2026-11-30') === null && $nav($alex, '2027-01-16') === null && ($nav($alex, '2026-12-10')['libelle'] ?? '') === 'Wrapped',
    'navigation : bouton « Wrapped » du 1er décembre au 15 janvier, vers le Wrapped de l\'année');
$vide = (int) Db::run("SELECT id FROM membres WHERE pseudo NOT IN ('alex', 'lea') AND id NOT IN (SELECT membre_id FROM visionnages WHERE vu_le >= '2026-01-01' AND date_inconnue = 0) LIMIT 1")->fetchColumn();
$ok($vide === 0 || $nav($vide, '2026-12-10') === null, 'navigation : aucun bouton « Wrapped » sans visionnage daté de l\'année');
[, $e] = $appeler(static fn () => R::moi('2026'));
$ok($e !== null && $e->status === 303 && str_starts_with((string) $e->location, '/compte/connexion/'), 'accès : sans session, renvoi vers la connexion');

// ---------------------------------------------------------------- nettoyage
set_error_handler(static fn (): bool => true);
foreach (glob($base . '*') ?: [] as $f) {
    unlink($f);
}
restore_error_handler();
ob_end_flush();
fwrite(STDOUT, ($echecs === 0 ? 'Tous les cas passent.' : "$echecs cas en échec.") . PHP_EOL);
exit($echecs === 0 ? 0 : 1);
