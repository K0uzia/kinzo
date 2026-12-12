<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

/**
 * Tests du calendrier (F25) sur une base SQLite temporaire, avec une fausse source TMDB : aucun appel réseau.
 * php tests/CalendrierTest.php (code de sortie 1 si un cas échoue).
 * Couvre : sorties de la semaine regroupées par jour, saison mise en ligne d'un coup, séries terminées, en pause ou d'un
 * autre membre écartées, « Plus tard » et « date pas encore annoncée » (jamais de date inventée), semaine vide, aucune
 * série, anti-spoiler, accès réservé aux comptes, CSRF, choix du récap (désactivé par défaut), récap hebdomadaire
 * (heure d'envoi, double passage de la tâche, semaine vide, liens depuis APP_URL, en-têtes sur une ligne), jeton de
 * désinscription en SHA-256 à usage unique, lien périmé, désinscription limitée au compte du lien, changement d'heure,
 * budget d'appels à TMDB, TMDB en panne, aperçu de l'accueil (copie en base seule), « Plus tard » sous une semaine vide,
 * jours sans sortie dans l'e-mail, export et suppression du compte, purge des liens.
 */

ob_start(); // session et en-têtes en ligne de commande
$base = sys_get_temp_dir() . '/calendrier-test-' . bin2hex(random_bytes(4)) . '.sqlite';
$_ENV['APP_ENV'] = 'local';
$_ENV['APP_KEY'] = str_repeat('ab', 32); // clé de test, jamais une vraie clé
$_ENV['APP_URL'] = 'https://site.exemple';
$_ENV['DB_DSN'] = 'sqlite:' . $base;
$_ENV['IMAGES_DIR'] = $base . '-images'; // images du test (marque de panne de TMDB comprise), jamais data/images
$_ENV['TMDB_API_READ'] = '';
$_ENV['TMDB_API_KEY'] = '';
$_ENV['MAIL_CATCHER'] = '';
require dirname(__DIR__) . '/app/bootstrap.php';

use App\Calendrier\Calendrier;
use App\Calendrier\CalendrierController as C;
use App\Calendrier\Recap;
use App\Core\Csrf;
use App\Core\Db;
use App\Core\HttpException;
use App\Core\Migrator;
use App\Core\View;
use App\Membre\MembreAuth;
use App\Oeuvres\Catalogue;
use App\Oeuvres\Source;
use App\Oeuvres\SourceIndisponible;

Migrator::run();

/**
 * Fausse source. Lundi 7 décembre 2026 (semaine 50) :
 * 100 Série Hebdo, en cours : S02 É02 aujourd'hui, É03 lundi prochain, É04 sans date.
 * 200 Série Binge, vue : saison 3 entière jeudi 10 (titre piégé avec retour à la ligne).
 * 300 Série Attente : saison 2 annoncée sans date ni épisode. 400 Série Finie (Ended). 500 Série Relancée : rien d'annoncé.
 * 600 Anime Futur : premier épisode le 14 janvier 2027. 700 Série de Léa : prochain épisode dans deux semaines.
 * 800 Série en pause : épisode aujourd'hui, mais en pause.
 */
final class SourceCalendrier implements Source
{
    public int $appels = 0;
    public bool $panne = false;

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
        return ['page' => 1, 'total_pages' => 0, 'results' => []];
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
        return ['results' => []];
    }

    public function film(int $id): ?array
    {
        return null;
    }

    public function serie(int $id): ?array
    {
        $this->compter();
        $s = static fn (int $n, ?string $date, int $nb): array => ['season_number' => $n, 'name' => 'Saison ' . $n, 'air_date' => $date, 'episode_count' => $nb];
        [$nom, $statut, $saisons, $genres, $langue] = match ($id) {
            100 => ['Série Hebdo', 'Returning Series', [$s(0, '2025-01-01', 1), $s(1, '2025-01-10', 2), $s(2, '2026-11-30', 4)], [18], 'fr'],
            200 => ["Série Binge\r\nBcc: pirate@exemple.org", 'Returning Series', [$s(1, '2024-01-01', 1), $s(2, '2025-01-01', 1), $s(3, '2026-12-10', 8)], [18], 'en'],
            300 => ['Série Attente', 'Returning Series', [$s(1, '2025-03-01', 1), $s(2, null, 0)], [18], 'fr'],
            400 => ['Série Finie', 'Ended', [$s(1, '2026-12-01', 3)], [18], 'fr'],
            500 => ['Série Relancée', 'Returning Series', [$s(1, '2025-05-01', 1)], [18], 'fr'],
            600 => ['Anime Futur', 'In Production', [$s(1, '2027-01-14', 12)], [16], 'ja'],
            700 => ['Série de Léa', 'Returning Series', [$s(1, '2026-11-01', 6)], [18], 'fr'],
            800 => ['Série en pause', 'Returning Series', [$s(1, '2026-11-30', 3)], [18], 'fr'],
            default => [null, null, [], [], null],
        };
        if ($nom === null) {
            return null;
        }
        return ['id' => $id, 'name' => $nom, 'original_name' => $nom, 'first_air_date' => '2024-01-01', 'status' => $statut,
            'genres' => array_map(static fn (int $g): array => ['id' => $g, 'name' => $g === 16 ? 'Animation' : 'Drame'], $genres),
            'original_language' => $langue, 'episode_run_time' => [40], 'poster_path' => '/s' . $id . '.jpg', 'seasons' => $saisons];
    }

    public function saison(int $serie, int $numero): ?array
    {
        $this->compter();
        $ep = static fn (int $n, ?string $date): array => ['episode_number' => $n, 'name' => 'Titre secret ' . $n, 'overview' => 'Résumé secret.', 'runtime' => 40, 'air_date' => $date];
        $episodes = match ($serie . ':' . $numero) {
            '100:0' => [$ep(1, '2025-01-01')],
            '100:1' => [$ep(1, '2025-01-10'), $ep(2, '2025-01-17')],
            '100:2' => [$ep(1, '2026-11-30'), $ep(2, '2026-12-07'), $ep(3, '2026-12-14'), $ep(4, null)],
            '200:1', '200:2' => [$ep(1, '2024-01-01')],
            '200:3' => array_map(static fn (int $n): array => $ep($n, '2026-12-10'), range(1, 8)),
            '300:1' => [$ep(1, '2025-03-01')],
            '300:2' => [],
            '400:1' => [$ep(1, '2026-12-01'), $ep(2, '2026-12-07'), $ep(3, '2026-12-08')],
            '500:1' => [$ep(1, '2025-05-01')],
            '600:1' => [$ep(1, '2027-01-14'), $ep(2, '2027-01-21')],
            '700:1' => [$ep(1, '2026-11-01'), $ep(2, '2026-12-21')],
            '800:1' => [$ep(1, '2026-11-30'), $ep(2, '2026-12-07')],
            default => null,
        };
        return $episodes === null ? null : ['name' => 'Saison ' . $numero, 'episodes' => $episodes];
    }

    public function image(string $chemin, string $taille): ?string
    {
        return null;
    }

    private function compter(): void
    {
        $this->appels++;
        if ($this->panne) {
            throw new SourceIndisponible('Panne simulée.');
        }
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
$source = new SourceCalendrier();
Catalogue::$source = $source;
Csrf::$onReject = static function (int $statut, string $message): void {
    throw new HttpException($statut, $message);
};
$paris = new DateTimeZone('Europe/Paris');
$horloge = static function (string $instant) use ($paris): void {
    Calendrier::$maintenant = new DateTimeImmutable($instant, $paris);
};
$horloge('2026-12-07 10:00');
$_SERVER['HTTP_HOST'] = 'site.exemple';
$_SERVER['HTTP_ORIGIN'] = 'https://site.exemple';

$mdp = 'quatre chats sur le toit';
foreach (['alex', 'lea', 'zoe'] as $pseudo) {
    Db::insert('INSERT INTO membres (email, pseudo, age_confirme_le, password_hash, confirme_le, cree_le) VALUES (?, ?, ?, ?, ?, ?)',
        [$pseudo . '@exemple.org', $pseudo, now(), password_hash($mdp, PASSWORD_ARGON2ID), now(), now()]);
}
[$alex, $lea, $zoe] = [1, 2, 3];
$suivre = static function (int $membre, int $tmdb, string $statut): void {
    Db::run('INSERT INTO suivis (membre_id, media, tmdb_id, statut, passage, fois, maj_le, ajoute_le) VALUES (?, ?, ?, ?, 1, 0, ?, ?)', [$membre, 'serie', $tmdb, $statut, now(), now()]);
};
foreach ([100 => 'en_cours', 200 => 'vu', 300 => 'en_cours', 400 => 'en_cours', 500 => 'vu', 600 => 'en_cours', 800 => 'pause'] as $id => $statut) {
    $suivre($alex, $id, $statut);
}
$suivre($lea, 700, 'en_cours');
$tout = static fn (int $m): array => Calendrier::lire($m, null, null, 50);

// ---------------------------------------------------------------- dates et libellés
$ok(Calendrier::libelleJour('2026-12-07') === 'Aujourd\'hui' && Calendrier::libelleJour('2026-12-08') === 'Demain' && Calendrier::libelleJour('2026-12-10') === 'jeudi 10 décembre', 'jours : Aujourd\'hui, Demain, puis la date en toutes lettres');
$ok(Calendrier::dateLongue('2027-01-01') === 'vendredi 1er janvier 2027' && Calendrier::dateLongue('2026-02-30') === '', 'date : « 1er », année hors de l\'année en cours, date impossible refusée');
$ok(Calendrier::code(3, 1, 8) === 'S03 É01 à É08' && Calendrier::code(2, 5) === 'S02 É05' && Calendrier::code(2, null) === 'Saison 2', 'codes : épisode, suite d\'épisodes, saison seule');

// ---------------------------------------------------------------- calendrier d'un membre
$c = $tout($alex);
$parDate = [];
foreach ($c['jours'] as $j) {
    foreach ($j['sorties'] as $s) {
        $parDate[$j['date']][] = $s['oeuvre']['tmdb_id'] . ' ' . Calendrier::code($s['saison'], $s['debut'], $s['fin']);
    }
}
$ok($parDate === ['2026-12-07' => ['100 S02 É02'], '2026-12-10' => ['200 S03 É01 à É08']], 'semaine : sorties regroupées par jour, saison mise en ligne d\'un coup sur une seule ligne');
$ok($c['debut'] === '2026-12-07' && $c['fin'] === '2026-12-13' && $c['suivies'] === 5, 'semaine : 7 jours à partir d\'aujourd\'hui ; terminée (Ended) et en pause écartées');
$binge = $c['jours'][1]['sorties'][0];
$ok($binge['nouvelleSaison'] === true && App\Calendrier\Mail::note($binge) === 'Nouvelle saison', 'nouvelle saison signalée');
$plus = array_map(static fn (array $p): string => $p['oeuvre']['tmdb_id'] . ' ' . ($p['prochain'] === null ? '-' : Calendrier::code($p['prochain']['saison'], $p['prochain']['episode']) . ' ' . ($p['prochain']['date'] ?? 'sans date')), $c['plusTard']);
$ok($plus === ['600 S01 É01 2027-01-14', '300 Saison 2 sans date', '500 -'], 'plus tard : date connue d\'abord, puis saison annoncée sans date, puis rien d\'annoncé');
$ok(!in_array(700, array_map(static fn (array $p): int => (int) $p['oeuvre']['tmdb_id'], $c['plusTard']), true), 'la série d\'un autre membre n\'apparaît jamais');

// ---------------------------------------------------------------- pages
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI'] = '/calendrier/';
[, $e] = $appeler([C::class, 'page']);
$ok($e !== null && $e->status === 303 && str_starts_with((string) $e->location, '/compte/connexion/?retour=%2Fcalendrier%2F'), 'accès : visiteur renvoyé vers la connexion, retour sur le calendrier');
$ok(MembreAuth::connexion('alex@exemple.org', $mdp) === 'ok', 'compte alex connecté');
[$html] = $appeler([C::class, 'page']);
$ok(str_contains($html, '<span class="cal-jour__nom">Aujourd&#039;hui</span>') && str_contains($html, '<span class="cal-jour__nom">Jeudi</span> <span class="cal-jour__date">10 décembre</span>') && str_contains($html, 'S03 É01 à É08'), 'page : jours en titre, sorties de la semaine');
$ok(substr_count($html, 'date pas encore annoncée') === 2 && str_contains($html, 'jeudi 14 janvier 2027'), 'page : « date pas encore annoncée » quand TMDB n\'a pas de date, date connue sinon');
$ok(!str_contains($html, 'Titre secret') && !str_contains($html, 'Résumé secret'), 'anti-spoiler : ni titre ni résumé d\'épisode à venir');
$ok(!str_contains($html, 'Série Finie') && !str_contains($html, 'Série en pause') && !str_contains($html, 'Série de Léa'), 'page : séries terminées, en pause ou d\'un autre membre absentes');
$ok(str_contains($html, 'name="recap" value="1" aria-describedby="recap-aide">') && !preg_match('/name="recap"[^>]*checked/', $html), 'récap : case non pré-cochée par défaut');
$ok(!Recap::actif($alex), 'récap : désactivé par défaut');
$ok(str_contains($html, '<meta name="robots" content="noindex">'), 'page : noindex');

// ---------------------------------------------------------------- choix du récap : CSRF et enregistrement
$_SERVER['REQUEST_METHOD'] = 'POST';
$_POST = ['recap' => '1', '_csrf' => ''];
[, $e] = $appeler([C::class, 'recap']);
$ok($e !== null && $e->status === 403 && !Recap::actif($alex), 'CSRF : jeton absent, choix refusé (403)');
$_SERVER['HTTP_ORIGIN'] = 'https://autre.exemple';
$_POST = ['recap' => '1', '_csrf' => Csrf::token()];
[, $e] = $appeler([C::class, 'recap']);
$ok($e !== null && $e->status === 403 && !Recap::actif($alex), 'CSRF : envoi venu d\'un autre site refusé (403)');
$_SERVER['HTTP_ORIGIN'] = 'https://site.exemple';
[, $e] = $appeler([C::class, 'recap']);
$ok($e !== null && $e->location === '/calendrier/#recap' && Recap::actif($alex), 'récap activé, retour sur la section du formulaire');
$ok((string) Db::run('SELECT derniere_semaine FROM calendrier_recaps WHERE membre_id = ?', [$alex])->fetchColumn() === '2026-W50', 'récap : inscription en cours de semaine, premier envoi la semaine suivante');
$_SERVER['REQUEST_METHOD'] = 'GET';
[$html] = $appeler([C::class, 'page']);
$ok(str_contains($html, "C&#039;est noté : ton premier récap arrive le lundi\u{00A0}14\u{00A0}décembre au matin.") && preg_match('/name="recap"[^>]*checked/', $html) === 1, 'récap : phrase de confirmation dans la section, case cochée');
[$html] = $appeler([C::class, 'page']);
$ok(!str_contains($html, 'C&#039;est noté'), 'récap : la phrase ne revient pas au rechargement');

// ---------------------------------------------------------------- récap hebdomadaire
$outbox = static fn (): int => (int) Db::run('SELECT COUNT(*) FROM outbox')->fetchColumn();
$horloge('2026-12-08 09:00');
$ok(Recap::envoyer() === 0 && $outbox() === 0, 'récap : rien la semaine de l\'inscription');
$horloge('2026-12-14 07:59');
$ok(Recap::envoyer() === 0 && $outbox() === 0, 'récap : rien avant lundi 8 h (heure de Paris)');
$horloge('2026-12-14 08:00');
$_SERVER['HTTP_HOST'] = 'autre.exemple'; // le lien ne doit jamais venir de l'en-tête Host
$ok(Recap::envoyer() === 1 && $outbox() === 1, 'récap : mis en file lundi à 8 h');
$_SERVER['HTTP_HOST'] = 'site.exemple';
$ok(Recap::envoyer() === 0 && $outbox() === 1, 'double passage de la tâche planifiée : jamais deux récaps la même semaine');
$m = Db::run('SELECT * FROM outbox')->fetch();
$ok($m['to_email'] === 'alex@exemple.org' && str_contains((string) $m['body_text'], 'S02 É03') && str_contains((string) $m['body_text'], 'lundi 14 décembre'), 'récap : sorties de la semaine du membre, par jour');
$ok(preg_match('/[\r\n]/', (string) $m['subject']) !== 1 && !str_contains((string) $m['body_text'], "\r\nBcc") && !str_contains((string) $m['body_html'], "\nBcc"), 'récap : objet sur une ligne, aucun retour à la ligne venu d\'un titre');
$ok(str_contains((string) $m['body_text'], 'https://site.exemple/calendrier/') && !str_contains((string) $m['body_text'] . $m['body_html'], 'autre.exemple'), 'récap : liens construits depuis APP_URL, jamais depuis Host');
$ok(!str_contains((string) $m['body_html'], 'Titre secret') && str_contains((string) $m['body_html'], '<html lang="fr">'), 'récap HTML : anti-spoiler, langue déclarée');
preg_match('#/calendrier/desinscription/\?jeton=([a-f0-9]{64})#', (string) $m['body_text'], $t);
$jeton = $t[1] ?? '';
$ok($jeton !== '' && (int) Db::run('SELECT COUNT(*) FROM calendrier_jetons WHERE jeton_hash = ?', [hash('sha256', $jeton)])->fetchColumn() === 1
    && (int) Db::run('SELECT COUNT(*) FROM calendrier_jetons WHERE jeton_hash = ?', [$jeton])->fetchColumn() === 0, 'jeton de désinscription : seul son SHA-256 est gardé');
file_put_contents(sys_get_temp_dir() . '/calendrier-recap.html', (string) $m['body_html']);

// Semaine vide : rien n'est envoyé, la semaine compte comme traitée.
Recap::choisir($lea, true);
$horloge('2026-12-21 08:30');
Db::run('DELETE FROM outbox');
Calendrier::rafraichir(50); // comme la tâche planifiée : dates rafraîchies avant l'envoi
$envoyes = Recap::envoyer();
$semaines = Db::run('SELECT membre_id, derniere_semaine FROM calendrier_recaps ORDER BY membre_id')->fetchAll(PDO::FETCH_KEY_PAIR);
$ok($envoyes === 1 && $outbox() === 1 && Db::run('SELECT to_email FROM outbox')->fetchColumn() === 'lea@exemple.org', 'récap de Léa : son épisode du 21 décembre seulement');
$ok($semaines === [$alex => '2026-W52', $lea => '2026-W52'], 'semaine vide (Alex) : aucun e-mail, semaine traitée');

// ---------------------------------------------------------------- désinscription par le lien
$_SERVER['REQUEST_METHOD'] = 'GET';
$_GET = ['jeton' => $jeton];
[$html] = $appeler([C::class, 'desinscription']);
$ok(str_contains($html, 'Me désinscrire') && Recap::actif($alex), 'lien du récap : une page avec un bouton, le simple chargement ne change rien');
$_SERVER['REQUEST_METHOD'] = 'POST';
$_SERVER['HTTP_ORIGIN'] = 'https://autre.exemple';
$_POST = ['jeton' => $jeton];
[, $e] = $appeler([C::class, 'desinscrire']);
$ok($e !== null && $e->status === 403 && Recap::actif($alex), 'désinscription venue d\'un autre site refusée (403)');
$_SERVER['HTTP_ORIGIN'] = 'https://site.exemple';
[, $e] = $appeler([C::class, 'desinscrire']);
$ok($e !== null && $e->location === '/calendrier/desinscription/?fait=1' && !Recap::actif($alex) && Recap::actif($lea), 'désinscription en un clic : seul le compte du lien est désinscrit');
[$html, $e] = $appeler([C::class, 'desinscrire']);
$ok($e === null && str_contains($html, 'Ce lien ne marche plus'), 'lien déjà utilisé : refusé sans erreur');
$_SERVER['REQUEST_METHOD'] = 'GET';
$_GET = ['jeton' => '../' . str_repeat('a', 61)];
[$html] = $appeler([C::class, 'desinscription']);
$ok(str_contains($html, 'Ce lien ne marche plus'), 'jeton mal formé : refusé');
$vieux = Recap::jeton($lea);
Db::run('UPDATE calendrier_jetons SET expire_le = ? WHERE jeton_hash = ?', [date('Y-m-d H:i:s', time() - 60), hash('sha256', $vieux)]);
$ok(!Recap::desinscrire($vieux) && Recap::actif($lea), 'lien expiré : refusé, rien ne change');
$_GET = ['fait' => '1'];
[$html] = $appeler([C::class, 'desinscription']);
$ok(str_contains($html, '>C\'est fait</h1>'), 'désinscription faite : confirmation');
Db::run('UPDATE calendrier_jetons SET utilise_le = ? WHERE utilise_le IS NOT NULL', [date('Y-m-d H:i:s', time() - 2 * 86400)]);
$ok(Recap::purger() >= 2, 'purge : liens expirés ou utilisés supprimés');

// ---------------------------------------------------------------- volumes : semaine vide, aucune série
$horloge('2026-12-07 10:00');
$_GET = [];
$ok(MembreAuth::connexion('lea@exemple.org', $mdp) === 'ok', 'compte léa connecté');
[$html] = $appeler([C::class, 'page']);
$ok(str_contains($html, 'Aucune sortie cette semaine pour tes séries.') && str_contains($html, 'Série de Léa') && str_contains($html, 'S01 É02, le <span class="insecable">lundi 21 décembre</span>.'), 'semaine vide : phrase, et la série en « Plus tard » à sa date');
$ok(MembreAuth::connexion('zoe@exemple.org', $mdp) === 'ok', 'compte zoé connecté');
[$html] = $appeler([C::class, 'page']);
$ok(str_contains($html, 'Chercher une série') && !str_contains($html, 'id="recap"') && !str_contains($html, 'Les 7 prochains jours'), 'aucune série suivie : une phrase et une seule action, ni semaine ni récap');

// ---------------------------------------------------------------- changement d'heure (Europe/Paris)
$horloge('2027-03-28 01:30');
$avant = Calendrier::aujourdhui()->format('Y-m-d');
$horloge('2027-03-28 03:30');
$ok($avant === '2027-03-28' && Calendrier::aujourdhui()->format('Y-m-d') === '2027-03-28', 'heure d\'été : même jour avant et après le passage à 3 h');
$ok(Calendrier::jours(Calendrier::aujourdhui(), 7) === ['2027-03-28', '2027-03-29', '2027-03-30', '2027-03-31', '2027-04-01', '2027-04-02', '2027-04-03'], 'heure d\'été : 7 jours distincts, aucun sauté ni doublé');
Calendrier::$maintenant = new DateTimeImmutable('2027-03-28T22:30:00Z');
$ok(Calendrier::aujourdhui()->format('Y-m-d') === '2027-03-29', 'jour compté à l\'heure de Paris, pas en UTC (22 h 30 UTC = 0 h 30 à Paris)');
$horloge('2027-10-30 12:00');
$ok(Calendrier::jours(Calendrier::aujourdhui(), 3) === ['2027-10-30', '2027-10-31', '2027-11-01'], 'heure d\'hiver : le 31 octobre (25 heures) compte une fois');
$horloge('2027-03-29 07:59');
$tot = Recap::heureVenue();
$horloge('2027-03-29 08:00');
$ok(!$tot && Recap::heureVenue() && Recap::semaine() === '2027-W13', 'heure d\'été : récap à 8 h heure de Paris, semaine ISO juste');

// ---------------------------------------------------------------- budget d'appels à TMDB, panne
$horloge('2026-12-07 10:00');
Db::run('DELETE FROM oeuvres');
$source->appels = 0;
$c = Calendrier::lire($alex, null, null, 0);
$ok($source->appels === 0 && $c['enAttente'] === 6 && $c['jours'] === [], 'cache vide et aucun appel permis : rien d\'inventé, séries signalées en attente');
$source->appels = 0;
$lus = Calendrier::rafraichir(4);
$ok($lus === 4 && $source->appels === 4, 'tâche planifiée : appels à TMDB plafonnés');
Calendrier::rafraichir(100);
$source->appels = 0;
Calendrier::rafraichir(100);
$ok($source->appels === 0, 'tâche planifiée : rien de relu tant que les dates sont fraîches');
$ok((int) Db::run('SELECT COUNT(*) FROM saisons s JOIN oeuvres o ON o.id = s.oeuvre_id WHERE o.tmdb_id = 400 AND s.episodes_le IS NOT NULL')->fetchColumn() === 0, 'tâche planifiée : épisodes d\'une série terminée jamais relus');
Db::run('UPDATE oeuvres SET recupere_le = ?', [date('Y-m-d H:i:s', time() - 3 * 86400)]);
Db::run('UPDATE saisons SET episodes_le = ? WHERE episodes_le IS NOT NULL', [date('Y-m-d H:i:s', time() - 2 * 86400)]);
$source->panne = true;
$c = Calendrier::lire($alex);
$ok(count($c['jours']) === 2 && $c['enAttente'] === 0, 'TMDB en panne : les dates en base servent');
$source->panne = false;

// ---------------------------------------------------------------- accueil, semaine vide, e-mail (finitions V1)
$source->appels = 0;
$ap = Calendrier::apercu($alex);
$ok($source->appels === 0 && array_map(static fn (array $s): string => $s['oeuvre']['tmdb_id'] . ' ' . $s['date'], $ap) === ['100 2026-12-07', '200 2026-12-10'], 'accueil : sorties de la semaine dans l\'ordre des jours, copie en base seule (aucun appel à TMDB)');
$suivre($zoe, 100, 'en_cours');
Db::run('UPDATE episodes SET date_diffusion = ? WHERE date_diffusion = ?', ['2026-12-09', '2026-12-14']);
$ok(array_map(static fn (array $s): string => $s['oeuvre']['tmdb_id'] . ' ' . $s['date'], Calendrier::apercu($zoe)) === ['100 2026-12-07'] && count(Calendrier::lire($zoe, null, null, 0)['jours']) === 2, 'accueil : une seule carte par série (S02 É02 le 7 ; É03 le 9 reste dans le calendrier)');
Db::run('UPDATE episodes SET date_diffusion = ? WHERE date_diffusion = ?', ['2026-12-14', '2026-12-09']);
Db::run('DELETE FROM suivis WHERE membre_id = ?', [$zoe]);
$ok(count(Calendrier::apercu($alex, 1)) === 1 && Calendrier::apercu($zoe) === [] && Calendrier::apercu($lea) === [], 'accueil : nombre plafonné ; aucune sortie dans les 7 jours, rien (section masquée)');
$ok(MembreAuth::connexion('alex@exemple.org', $mdp) === 'ok', 'compte alex connecté');
$accueil = static fn (): string => View::capture('suivi/accueil', ['pseudo' => 'alex', 'retour' => '/', 'pourToi' => [], 'encours' => [], 'avoir' => [],
    'semaine' => ['minutes' => 0, 'episodes' => 0, 'films' => 0], 'statuts' => ['en_cours' => 2]]);
$html = $accueil();
$sorties = substr($html, (int) strpos($html, 't-sorties'));
$ok(str_contains($html, '<h2 id="t-sorties">Sorties de la semaine</h2>') && str_contains($sorties, 'href="/calendrier/"') && str_contains($sorties, '>Aujourd&#039;hui</time> · <span class="insecable">S02 É02</span>') && str_contains($sorties, 'S03 É01 à É08')
    && !str_contains($sorties, 'Titre secret'), 'accueil : section « Sorties de la semaine », jour et épisode, lien vers le calendrier, sans titre d\'épisode');
MembreAuth::connexion('zoe@exemple.org', $mdp);
$ok(!str_contains($accueil(), 't-sorties'), 'accueil : section masquée sans sortie');
$horloge('2026-12-15 10:00');
MembreAuth::connexion('alex@exemple.org', $mdp);
[$html] = $appeler([C::class, 'page']);
$principal = (int) strpos($html, 'calendrier__principal');
$cote = (int) strpos($html, 'calendrier__cote');
$ensuite = (int) strpos($html, 'id="t-ensuite"');
$ok(str_contains($html, 'Aucune sortie cette semaine') && $principal > 0 && $ensuite > $principal && $ensuite < $cote, 'semaine vide : « Plus tard » remonte sous l\'encadré, dans la colonne principale (aucune colonne vide)');
$horloge('2026-12-07 10:00');
$mail = App\Calendrier\Mail::recap('alex', Calendrier::lire($alex, null, null, 0), str_repeat('a', 64));
$ok($mail !== null && substr_count($mail['text'], 'Rien de prévu.') === 5 && substr_count($mail['html'], 'Rien de prévu.') === 5 && str_contains($mail['text'], "Mardi 8 décembre\nRien de prévu."), 'e-mail : chaque jour de la semaine a sa ligne, un jour sans sortie le dit, comme la page');

// ---------------------------------------------------------------- export et suppression du compte
$ok(Recap::exporter($lea) === ['recap_par_email' => true, 'choisi_le' => Db::run('SELECT choisi_le FROM calendrier_recaps WHERE membre_id = ?', [$lea])->fetchColumn()], 'export du compte : choix du récap et sa date');
Recap::jeton($lea);
Db::run('DELETE FROM membres WHERE id = ?', [$lea]);
$ok((int) Db::run('SELECT COUNT(*) FROM calendrier_recaps WHERE membre_id = ?', [$lea])->fetchColumn() === 0
    && (int) Db::run('SELECT COUNT(*) FROM calendrier_jetons WHERE membre_id = ?', [$lea])->fetchColumn() === 0, 'suppression du compte : choix et liens supprimés avec lui');

Calendrier::$maintenant = null;
@unlink($base);
fwrite(STDOUT, PHP_EOL . ($echecs === 0 ? 'Calendrier : tous les cas verts.' : "Calendrier : $echecs cas en échec.") . PHP_EOL);
exit($echecs === 0 ? 0 : 1);
