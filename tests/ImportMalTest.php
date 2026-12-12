<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

/**
 * Tests de l'import MyAnimeList (F17) sur une base SQLite temporaire, sans réseau : fausse source TMDB, fausse table
 * AnimeAPI (lignes d'essai et lignes de remplissage), petits exports fabriqués ici (aucune donnée réelle d'un membre).
 * php tests/ImportMalTest.php
 * Couvre : lecture de l'export (XML et XML gzip), DOCTYPE et entités refusés, bombe gzip, plafonds, export de mangas,
 * statuts (Completed, Watching, On-Hold, Dropped, Plan to Watch), notes, dates absentes ou partielles, film, anime sans
 * correspondance (OVA non importé, TV cherché par son titre, ambiguïté « à vérifier »), place des parties de L'Attaque
 * des Titans dans une fausse série TMDB, numérotation absolue d'une longue série, partie ambiguë non importée, notes
 * différentes d'une partie à l'autre, épisodes sans date datés du jour de l'import, partie qui compte un ou deux
 * épisodes de plus que sa saison TMDB (saison entière, écart écrit), second envoi sans doublon, export plus récent, table AnimeAPI en échec (ancienne
 * gardée ; import en attente puis repris).
 */

ob_start();
$base = sys_get_temp_dir() . '/import-mal-test-' . bin2hex(random_bytes(4)) . '.sqlite';
$_ENV['APP_ENV'] = 'local';
$_ENV['APP_KEY'] = str_repeat('ef', 32); // clé de test, jamais une vraie clé
$_ENV['APP_URL'] = 'https://site.exemple';
$_ENV['DB_DSN'] = 'sqlite:' . $base;
$_ENV['IMAGES_DIR'] = $base . '-images'; // images du test (marque de panne de TMDB comprise), jamais data/images
$_ENV['TMDB_API_READ'] = '';
$_ENV['TMDB_API_KEY'] = '';
require dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\Db;
use App\Core\Migrator;
use App\Import\AnimeApi;
use App\Import\Correspondances;
use App\Import\ErreurImport;
use App\Import\Formats;
use App\Import\Import;
use App\Import\MyAnimeList;
use App\Import\Parties;
use App\Oeuvres\Catalogue;
use App\Oeuvres\Source;
use App\Oeuvres\SourceIndisponible;
use App\Suivi\Suivi;

Migrator::run();

/** Dates hebdomadaires à partir de $debut. @return list<string> */
function semaines(string $debut, int $n): array
{
    $t = strtotime($debut . ' 12:00:00 UTC');
    return array_map(static fn (int $i): string => gmdate('Y-m-d', $t + $i * 7 * 86400), range(0, $n - 1));
}

/**
 * Fausse source des fiches. 1429 : série en quatre saisons découpée comme L'Attaque des Titans chez TMDB (25, 12,
 * 12 + 10 après une coupure, 16 + 12 après une coupure) et des épisodes spéciaux ; 37854 : longue série (10, 5, 8) ;
 * 300 à 303 : séries d'une saison de 12 épisodes ; 500 : un film.
 */
final class SourceMal implements Source
{
    /** @return array<int, list<string>> numéro de saison => dates */
    public static function saisons(int $id): array
    {
        return match ($id) {
            1429 => [0 => semaines('2014-01-01', 3), 1 => semaines('2013-04-07', 25), 2 => semaines('2017-04-01', 12),
                3 => [...semaines('2018-07-23', 12), ...semaines('2019-04-29', 10)], 4 => [...semaines('2020-12-07', 16), ...semaines('2022-01-10', 12)]],
            37854 => [1 => semaines('1999-10-20', 10), 2 => semaines('2000-01-05', 5), 3 => semaines('2000-02-16', 8)],
            300, 301, 302, 303 => [1 => semaines('2020-01-01', 12)],
            304 => [0 => semaines('2008-03-28', 3), 1 => semaines('2007-10-05', 22), 2 => semaines('2008-10-03', 22)],
            default => [],
        };
    }

    public function serie(int $id): ?array
    {
        $saisons = self::saisons($id);
        if ($saisons === []) {
            return null;
        }
        return ['id' => $id, 'name' => 'Série ' . $id, 'first_air_date' => '2013-04-07', 'status' => 'Ended', 'genres' => [['id' => 16, 'name' => 'Animation']],
            'original_language' => 'ja', 'episode_run_time' => [24],
            'seasons' => array_map(static fn (int $n, array $d): array => ['season_number' => $n, 'episode_count' => count($d)], array_keys($saisons), $saisons)];
    }

    public function saison(int $serie, int $numero): ?array
    {
        $d = self::saisons($serie)[$numero] ?? null;
        return $d === null ? null : ['episodes' => array_map(static fn (int $i, string $date): array => ['episode_number' => $i + 1, 'name' => 'Épisode ' . ($i + 1), 'runtime' => 24, 'air_date' => $date], array_keys($d), $d)];
    }

    public function film(int $id): ?array
    {
        return $id === 500 ? ['id' => 500, 'title' => 'Le Film', 'release_date' => '2020-01-01', 'runtime' => 100, 'genres' => [['id' => 16, 'name' => 'Animation']], 'original_language' => 'ja'] : null;
    }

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

    public function image(string $chemin, string $taille): ?string
    {
        return null;
    }
}

/** Faux rapprochement : recherche par titre (un résultat, ou deux homonymes), identifiants des saisons. */
final class CorrespondancesMal implements Correspondances
{
    public int $appels = 0;

    public function chercher(string $media, string $titre, ?int $annee): array
    {
        $this->appels++;
        return match ($titre) {
            'Recherche Unique' => [['id' => 301, 'titre' => 'Recherche Unique', 'titre_original' => 'Recherche Unique', 'annee' => 2020]],
            'Homonyme Anime' => [['id' => 302, 'titre' => 'Homonyme Anime', 'titre_original' => 'Homonyme Anime', 'annee' => 2020],
                ['id' => 303, 'titre' => 'Homonyme Anime', 'titre_original' => 'Homonym Anime', 'annee' => 2021]],
            default => [],
        };
    }

    public function trouver(string $media, string $source, string $id): ?int
    {
        $this->appels++;
        return null;
    }

    public function saisons(int $serie): array
    {
        $this->appels++;
        $ids = [1429 => [0 => 3789, 1 => 3788, 2 => 84756, 3 => 98013, 4 => 126952], 37854 => [1 => 49188, 2 => 49189, 3 => 49190], 300 => [1 => 3001], 304 => [0 => 3040, 1 => 3041, 2 => 3042]];
        return array_map(static fn (int $n, int $id): array => ['id' => $id, 'numero' => $n, 'episodes' => null], array_keys($ids[$serie] ?? []), $ids[$serie] ?? []);
    }
}

$echecs = 0;
$ok = static function (bool $vrai, string $cas) use (&$echecs): void {
    fwrite(STDOUT, ($vrai ? 'ok     ' : 'ÉCHEC  ') . $cas . PHP_EOL);
    $echecs += $vrai ? 0 : 1;
};
/** @return ?string message de refus, null si accepté */
$refus = static function (callable $f): ?string {
    try {
        $f();
        return null;
    } catch (ErreurImport $e) {
        return $e->getMessage();
    }
};

/** Export MyAnimeList fabriqué. @param list<array<string, string|int>> $anime */
$export = static function (array $anime, int $type = 1): string {
    $x = "<?xml version=\"1.0\" encoding=\"UTF-8\" ?>\n\t\t<!--\n\t\t Created by XML Export feature at MyAnimeList.net\n\t\t Version 1.1.0\n\t\t-->\n<myanimelist>\n"
        . "\t<myinfo>\n\t\t<user_id>1</user_id>\n\t\t<user_name>essai</user_name>\n\t\t<user_export_type>$type</user_export_type>\n\t</myinfo>\n";
    foreach ($anime as $a) {
        $a += ['episodes' => 12, 'vus' => 0, 'debut' => '0000-00-00', 'fin' => '0000-00-00', 'score' => 0, 'revus' => 0, 'type' => 'TV'];
        $x .= "\t<anime>\n\t\t<series_animedb_id>{$a['id']}</series_animedb_id>\n\t\t<series_title><![CDATA[{$a['titre']}]]></series_title>\n"
            . "\t\t<series_type>{$a['type']}</series_type>\n\t\t<series_episodes>{$a['episodes']}</series_episodes>\n\t\t<my_id>0</my_id>\n"
            . "\t\t<my_watched_episodes>{$a['vus']}</my_watched_episodes>\n\t\t<my_start_date>{$a['debut']}</my_start_date>\n\t\t<my_finish_date>{$a['fin']}</my_finish_date>\n"
            . "\t\t<my_rated></my_rated>\n\t\t<my_score>{$a['score']}</my_score>\n\t\t<my_status>{$a['statut']}</my_status>\n\t\t<my_comments><![CDATA[]]></my_comments>\n"
            . "\t\t<my_times_watched>{$a['revus']}</my_times_watched>\n\t\t<my_tags><![CDATA[]]></my_tags>\n\t\t<update_on_import>0</update_on_import>\n\t</anime>\n";
    }
    return $x . "</myanimelist>\n";
};

// ---------------------------------------------------------------- fausse table AnimeAPI
$tsv = static function (array $lignes, bool $remplir = true): string {
    $t = "title\tanilist\tmyanimelist\tthemoviedb\tthemoviedb_season_id\tthemoviedb_type\tthetvdb\ttrakt_may_invalid\n";
    foreach ($lignes as $l) {
        $t .= implode("\t", $l) . "\n";
    }
    if ($remplir) {
        for ($i = 0; $i < 5100; $i++) {
            $t .= "Remplissage $i\t\t" . (800000 + $i) . "\t" . (900000 + $i) . "\t\tmovie\t\tFalse\n";
        }
    }
    return $t;
};
$table = [
    ['Shingeki no Kyojin', '', '16498', '1429', '3788', 'tv', '267440', 'False'],
    ['Shingeki no Kyojin Season 2', '', '25777', '1429', '84756', 'tv', '267440', 'False'],
    ['Shingeki no Kyojin Season 3', '', '35760', '1429', '98013', 'tv', '267440', 'False'],
    ['Shingeki no Kyojin Season 3 Part 2', '', '38524', '1429', '126952', 'tv', '267440', 'False'],
    ['Shingeki no Kyojin: The Final Season', '', '40028', '1429', '', 'tv', '267440', 'True'],
    ['Shingeki no Kyojin: The Final Season Part 2', '', '48583', '1429', '', 'tv', '267440', 'True'],
    ['Shingeki no Kyojin: The Final Season - Kanketsu-hen', '', '51535', '1429', '126952', 'tv', '267440', 'False'],
    ['"Titre ""entre guillemets"""', '', '18397', '1429', '', '', '', ''],
    ['Le Film', '', '57555', '500', '', 'movie', '', 'False'],
    ['Longue série', '', '21', '37854', '49188', 'tv', '81797', 'False'],
    ['Série en pause', '', '60489', '300', '3001', 'tv', '', 'False'],
    ['Série en cours', '', '61000', '302', '', 'tv', '', 'False'],
    ['Série abandonnée', '', '61001', '303', '', 'tv', '', 'False'],
    ['Une saison et un récapitulatif', '', '70001', '304', '3041', 'tv', '', 'False'],
    ['Deuxième saison et deux épisodes en plus', '', '70002', '304', '3042', 'tv', '', 'False'],
    ['Pas un nombre', '', 'abc', '1', '', 'tv', '', ''],
];

Catalogue::$source = new SourceMal();
$tmdb = new CorrespondancesMal();
Import::$source = $tmdb;
$appelsTable = 0;
AnimeApi::$lire = static function () use (&$appelsTable, $tsv, $table): string {
    $appelsTable++;
    return $tsv($table);
};

foreach (['alex', 'lea', 'max'] as $pseudo) {
    Db::insert('INSERT INTO membres (email, pseudo, age_confirme_le, password_hash, confirme_le, cree_le) VALUES (?, ?, ?, ?, ?, ?)',
        [$pseudo . '@exemple.org', $pseudo, now(), 'x', now(), now()]);
}
[$alex, $lea, $max] = [1, 2, 3];
$tout = ['titres' => 100, 'lignes' => 5000, 'secondes' => 60];
$limites = ['archive' => (array) Import::reglage('archive'), 'csv' => (array) Import::reglage('csv'), 'mal' => (array) Import::reglage('mal')];
$vus = static fn (int $m, ?int $id = null): int => (int) Db::run('SELECT COUNT(*) FROM visionnages WHERE membre_id = ?' . ($id !== null ? ' AND tmdb_id = ' . $id : ''), [$m])->fetchColumn();
$vu = static fn (int $m, int $id, int $s, int $e): bool => Db::run('SELECT 1 FROM visionnages WHERE membre_id = ? AND tmdb_id = ? AND saison = ? AND episode = ?', [$m, $id, $s, $e])->fetchColumn() !== false;
$raison = static fn (int $import, string $titre): array => Db::run('SELECT DISTINCT l.raison FROM import_lignes l JOIN import_titres t ON t.id = l.titre_id WHERE l.import_id = ? AND t.titre = ? AND l.etat = ?', [$import, $titre, 'non_importe'])->fetchAll(PDO::FETCH_COLUMN);

// ---------------------------------------------------------------- export d'essai
$fin = '2024-01-10';
$anime = [
    ['id' => 16498, 'titre' => 'Shingeki no Kyojin', 'episodes' => 25, 'vus' => 25, 'fin' => $fin, 'statut' => 'Completed', 'score' => 9],
    ['id' => 25777, 'titre' => 'Shingeki no Kyojin Season 2', 'episodes' => 12, 'vus' => 12, 'fin' => $fin, 'statut' => 'Completed', 'score' => 8],
    ['id' => 35760, 'titre' => 'Shingeki no Kyojin Season 3', 'episodes' => 12, 'vus' => 12, 'fin' => $fin, 'statut' => 'Completed'],
    ['id' => 38524, 'titre' => 'Shingeki no Kyojin Season 3 Part 2', 'episodes' => 10, 'vus' => 10, 'fin' => $fin, 'statut' => 'Completed'],
    ['id' => 40028, 'titre' => 'Shingeki no Kyojin: The Final Season', 'episodes' => 16, 'vus' => 16, 'fin' => $fin, 'statut' => 'Completed'],
    ['id' => 48583, 'titre' => 'Shingeki no Kyojin: The Final Season Part 2', 'episodes' => 12, 'vus' => 12, 'fin' => $fin, 'statut' => 'Completed'],
    ['id' => 51535, 'titre' => 'Shingeki no Kyojin: The Final Season - Kanketsu-hen', 'type' => 'Special', 'episodes' => 2, 'vus' => 2, 'fin' => $fin, 'statut' => 'Completed'],
    ['id' => 57555, 'titre' => 'Le Film', 'type' => 'Movie', 'episodes' => 1, 'vus' => 1, 'fin' => '2024-02-03', 'statut' => 'Completed', 'score' => 9],
    ['id' => 21, 'titre' => 'Longue série', 'episodes' => 23, 'vus' => 23, 'fin' => '2024-03-01', 'statut' => '2'],
    ['id' => 60489, 'titre' => 'Série en pause', 'type' => 'ONA', 'episodes' => 12, 'vus' => 3, 'statut' => 'On-Hold'],
    ['id' => 61000, 'titre' => 'Série en cours', 'episodes' => 12, 'vus' => 4, 'debut' => '2024-04-01', 'statut' => 'Watching'],
    ['id' => 61001, 'titre' => 'Série abandonnée', 'episodes' => 0, 'vus' => 2, 'statut' => 'Dropped'],
    ['id' => 999001, 'titre' => 'Homonyme Anime', 'statut' => 'Plan to Watch'],
    ['id' => 999002, 'titre' => 'Recherche Unique', 'episodes' => 12, 'vus' => 12, 'fin' => '2023-05-00', 'statut' => 'Completed', 'score' => 7],
    ['id' => 999003, 'titre' => 'OVA perdue', 'type' => 'OVA', 'episodes' => 1, 'vus' => 1, 'statut' => 'Dropped'],
    ['id' => 999004, 'titre' => 'Statut inconnu', 'statut' => 'Rewatching?'],
    ['id' => 70001, 'titre' => 'Une saison et un récapitulatif', 'episodes' => 23, 'vus' => 23, 'fin' => '2023-02-01', 'statut' => 'Completed'],
    ['id' => 70002, 'titre' => 'Deuxième saison et deux épisodes en plus', 'episodes' => 24, 'vus' => 24, 'fin' => '2023-03-01', 'statut' => 'Completed', 'score' => 10],
];
$xml = $export($anime);
$gz = gzencode($xml);

// ---------------------------------------------------------------- lecture de l'export
$lu = Formats::lire([['nom' => 'animelist_1765000000_-_1.xml.gz', 'octets' => $gz]], $limites);
$lu2 = Formats::lire([['nom' => 'export.xml', 'octets' => $xml]], $limites);
$ok($lu['source'] === 'mal' && $lu['fichiers'] === ['animelist_1765000000_-_1.xml.gz'] && array_column($lu['entrees'], 'empreinte') === array_column($lu2['entrees'], 'empreinte'),
    'lecture : export .xml.gz et .xml donnent les mêmes lignes et les mêmes empreintes');
$ok(MyAnimeList::reconnu($gz) && MyAnimeList::reconnu($xml) && !MyAnimeList::reconnu("Date,Name\n") && Formats::lire([['nom' => 'liste.csv', 'octets' => $xml]], $limites)['source'] === 'mal',
    'lecture : format reconnu par le contenu, pas par l\'extension');
$par = static function (array $entrees, string $id): array {
    $s = [];
    foreach ($entrees as $e) {
        if ($e['ext_id'] === $id) {
            $s[$e['sorte']] = ($s[$e['sorte']] ?? 0) + 1;
        }
    }
    return $s;
};
$e = $lu['entrees'];
$ok($par($e, '16498') === ['vu' => 25, 'note' => 1] && $par($e, '57555') === ['vu' => 1, 'note' => 1] && $par($e, '21') === ['vu' => 23],
    'statuts : Completed (et le code 2) donnent un visionnage par épisode, un seul pour un film, plus la note');
$ok($par($e, '60489') === ['vu' => 3, 'pause' => 1] && $par($e, '61000') === ['vu' => 4, 'en_cours' => 1] && $par($e, '61001') === ['vu' => 2, 'abandon' => 1] && $par($e, '999001') === ['a_voir' => 1],
    'statuts : On-Hold, Watching, Dropped donnent les épisodes vus et le statut ; Plan to Watch donne « à voir »');
$ok($par($e, '999004') === [] && $par($e, '999003') === ['vu' => 1, 'abandon' => 1], 'statuts : statut inconnu ignoré ; OVA abandonné : son épisode vu et le statut');
$dates = [];
foreach ($e as $x) {
    if ($x['sorte'] === 'vu') {
        $dates[$x['ext_id']][$x['date'] ?? 'aucune'] = true;
    }
}
$ok(array_keys($dates['16498']) === [$fin] && array_keys($dates['999002']) === ['aucune'] && array_keys($dates['61000']) === ['aucune'],
    'dates : fin complète gardée ; fin partielle (2023-05-00) ou statut en cours : sans date, jamais inventée');
$notes = array_column(array_filter($e, static fn (array $x): bool => $x['sorte'] === 'note'), 'note', 'ext_id');
$ok($notes === ['16498' => 9, '25777' => 8, '57555' => 9, '999002' => 7, '70002' => 10], 'notes : 9 sur 10 rangé 9 demi-points (4,5 sur 5), 0 = aucune note');

// ---------------------------------------------------------------- formats refusés et plafonds
$petit = ['octets_xml' => 1024 * 1024, 'entrees' => 10, 'champ' => 500];
$ok(str_contains((string) $refus(static fn () => MyAnimeList::lire("<?xml version=\"1.0\"?>\n<!DOCTYPE myanimelist [<!ENTITY a \"aaaa\"><!ENTITY b \"&a;&a;&a;\">]>\n<myanimelist><anime><series_title>&b;</series_title></anime></myanimelist>", $petit)), 'interdites'),
    'XML : DOCTYPE et entités refusés avant toute lecture');
$ok(str_contains((string) $refus(static fn () => MyAnimeList::lire("<?xml version=\"1.0\"?><myanimelist><!ENTITY x SYSTEM \"file:///etc/passwd\"></myanimelist>", $petit)), 'interdites'), 'XML : entité externe refusée');
$bombe = gzencode(str_repeat(' ', 3 * 1024 * 1024), 9);
$ok(strlen($bombe) < 20000 && str_contains((string) $refus(static fn () => MyAnimeList::lire($bombe, $petit)), 'bien trop gros'), 'gzip : bombe (3 Mo de blancs en quelques Ko) arrêtée en comptant les octets produits');
$ok($refus(static fn () => MyAnimeList::lire("\x1f\x8b" . random_bytes(200), $petit)) !== null, 'gzip : fichier abîmé refusé');
$ok(str_contains((string) $refus(static fn () => MyAnimeList::lire($export(array_fill(0, 11, ['id' => 1, 'titre' => 'x', 'statut' => 'Completed'])), $petit)), 'plus de 10'), 'plafond : nombre d\'entrées');
$ok(str_contains((string) $refus(static fn () => MyAnimeList::lire($export([], 2), $petit)), 'mangas'), 'export des mangas refusé avec une phrase claire');
$ok(str_contains((string) $refus(static fn () => MyAnimeList::lire("<?xml version=\"1.0\"?><autre><myanimelist/></autre>", $petit)), 'pas un export'), 'racine autre que myanimelist refusée');
$ok(str_contains((string) $refus(static fn () => MyAnimeList::lire(substr($xml, 0, 900), $petit)), 'abîmé'), 'XML tronqué refusé');
$ok(str_contains((string) $refus(static fn () => Formats::lire([['nom' => 'a.xml', 'octets' => $xml], ['nom' => 'diary.csv', 'octets' => "Date,Name,Year,Letterboxd URI,Rating,Rewatch,Tags,Watched Date\n"]], $limites)), 'un seul service'),
    'MyAnimeList et Letterboxd dans le même envoi refusés');
$long = $export([['id' => 7, 'titre' => str_repeat('é', 2000), 'statut' => 'Completed']]);
$ok(mb_strlen(MyAnimeList::lire($long, $petit)[0]['series_title']) === 500, 'plafond : longueur d\'un champ');

// ---------------------------------------------------------------- table AnimeAPI
$ok(count(AnimeApi::analyser($tsv($table), 5000)) === 5100 + 15 - 1, 'table : lignes utiles gardées (identifiant MyAnimeList valide et TMDB ou TheTVDB), le reste écarté');
$ok(!in_array(18397, array_column(AnimeApi::analyser($tsv($table), 5000), 0), true),
    'table : identifiant TMDB sans type ni TheTVDB non gardé');

// Table vide et téléchargement en échec : l'import attend, rien n'est deviné.
AnimeApi::$lire = static function (): string {
    throw new SourceIndisponible('réseau coupé (essai)');
};
$id = Import::creer($alex, [['nom' => 'animelist.xml.gz', 'octets' => $gz]]);
$r = Import::avancer($id, $tout);
$ok($r['panne'] && (int) Db::run('SELECT COUNT(*) FROM import_titres WHERE import_id = ? AND etat = ?', [$id, 'a_chercher'])->fetchColumn() === 17 && $vus($alex) === 0,
    'table vide et téléchargement en échec : import en attente, aucun titre rapproché ni rien coché');
$ok(AnimeApi::etat()['erreur'] !== null && AnimeApi::etat()['maj_le'] === null, 'table : échec noté (dernier essai), sans table');
$r = Import::avancer($id, $tout);
$ok($r['panne'], 'table : pas de nouvel essai à chaque lot juste après un échec');
Db::run('UPDATE anime_correspondances_maj SET essai_le = ? WHERE id = 1', [date('Y-m-d H:i:s', time() - 7 * 3600)]);
AnimeApi::$lire = static function () use (&$appelsTable, $tsv, $table): string {
    $appelsTable++;
    return $tsv($table);
};

// ---------------------------------------------------------------- import complet
$r = Import::avancer($id, $tout);
$imp = Db::run('SELECT * FROM imports WHERE id = ?', [$id])->fetch();
$b = Import::bilan($imp);
$ok(!$r['panne'] && $appelsTable === 1 && AnimeApi::etat()['lignes'] === 5114, 'table téléchargée à la demande au lot suivant (5 114 anime)');

// L'Attaque des Titans : chaque partie à sa place, la saison donnée par AnimeAPI vérifiée par la taille.
$aot = static fn (int $s, int $e): bool => $vu($alex, 1429, $s, $e);
$ok($aot(1, 1) && $aot(1, 25) && $aot(2, 12) && $aot(3, 1) && $aot(3, 12), 'Attaque des Titans : saisons 1 et 2 et saison 3 partie 1 à leur place');
$ok($aot(3, 13) && $aot(3, 22) && (int) Db::run('SELECT debut FROM import_titres WHERE import_id = ? AND ext_id = ?', [$id, '38524'])->fetchColumn() === 49, 'Attaque des Titans : saison 3 partie 2 (rangée en saison 4 par AnimeAPI) placée en saison 3, épisodes 13 à 22');
$ok($aot(4, 1) && $aot(4, 16) && $aot(4, 17) && $aot(4, 28), 'Attaque des Titans : saison finale parties 1 et 2 (sans saison chez AnimeAPI) en saison 4, épisodes 1 à 16 puis 17 à 28');
$ok($vus($alex, 1429) === 87 && Suivi::ligne($alex, 'serie', 1429)['statut'] === 'vu', 'Attaque des Titans : 87 épisodes, un passage par épisode, série vue en entier');
$ok((string) Db::run('SELECT MIN(vu_le) FROM visionnages WHERE membre_id = ? AND tmdb_id = 1429', [$alex])->fetchColumn() === $fin . ' 12:00:00', 'dates : épisodes datés du jour de fin de la partie');
$ok(str_contains(implode(' ', $raison($id, 'Shingeki no Kyojin: The Final Season - Kanketsu-hen')), 'Épisodes spéciaux'), 'Attaque des Titans : épisodes spéciaux (Kanketsu-hen) non importés, raison écrite');
$ok(str_contains(implode(' ', $raison($id, 'Shingeki no Kyojin')), 'Notes différentes') && Suivi::ligne($alex, 'serie', 1429)['note'] === null, 'notes : 4,5 et 4 sur deux parties de la même série, aucune reprise, raison écrite');

// Film, longue série, statuts.
$ok($vus($alex, 500) === 1 && (string) Db::run('SELECT vu_le FROM visionnages WHERE membre_id = ? AND tmdb_id = 500', [$alex])->fetchColumn() === '2024-02-03 12:00:00' && Suivi::ligne($alex, 'film', 500)['note'] === 9,
    'film : vu à sa date de fin, noté 4,5 sur 5');
$ok($vus($alex, 37854) === 23 && $vu($alex, 37854, 2, 1) && $vu($alex, 37854, 3, 8), 'longue série : numérotation absolue à travers les saisons (épisode 11 = saison 2, épisode 1)');
$aujourdhui = date('Y-m-d');
$ok(Suivi::ligne($alex, 'serie', 300)['statut'] === 'pause' && $vus($alex, 300) === 3 && $vu($alex, 300, 1, 3) && !$vu($alex, 300, 1, 4)
    && (int) Db::run('SELECT COUNT(*) FROM visionnages WHERE membre_id = ? AND tmdb_id = 300 AND vu_le LIKE ?', [$alex, $aujourdhui . '%'])->fetchColumn() === 3,
    'On-Hold : série en pause ; les 3 épisodes vus, sans date dans l\'export, datés du jour de l\'import');
$ok($vus($alex, 302) === 4 && $vus($alex, 303) === 2, 'Watching et Dropped : épisodes vus sans date datés du jour de l\'import (4 et 2)');
$ok(Suivi::ligne($alex, 'serie', 302)['statut'] === 'en_cours' && Suivi::ligne($alex, 'serie', 303)['statut'] === 'abandon', 'Watching : en cours ; Dropped : abandonné');
$ok($raison($id, 'OVA perdue') === ['Épisode spécial ou court métrage introuvable chez TMDB.'], 'OVA sans correspondance : non importé, raison écrite');
$ok($vus($alex, 301) === 12 && Suivi::ligne($alex, 'serie', 301)['note'] === 7 && $raison($id, 'Recherche Unique') === [],
    'TV sans correspondance retrouvé par son titre ; fin partielle (2023-05-00) : épisodes datés du jour de l\'import, la note suit');
$ok($vus($alex, 304) === 44 && $vu($alex, 304, 1, 22) && $vu($alex, 304, 2, 22) && Suivi::ligne($alex, 'serie', 304)['note'] === 10,
    'écart : 23 et 24 épisodes sur MyAnimeList contre 22 et 22 chez TMDB, les deux saisons cochées en entier');
$ok($raison($id, 'Une saison et un récapitulatif') === ['MyAnimeList compte 1 épisode de plus que la saison TMDB, cochée en entier.']
    && $raison($id, 'Deuxième saison et deux épisodes en plus') === ['MyAnimeList compte 2 épisodes de plus que la saison TMDB, cochée en entier.'],
    'écart : noté pour chaque partie');
$titresNon = array_column($b['non_importes'], 'titre');
$ok(array_column($b['ecarts'], 'titre') === ['Deuxième saison et deux épisodes en plus', 'Une saison et un récapitulatif'] && !in_array('Une saison et un récapitulatif', $titresNon, true)
    && !in_array('Deuxième saison et deux épisodes en plus', $titresNon, true), 'bilan : écarts rangés à part (« À savoir »), jamais parmi les titres non importés');
$ok($b['sans_date'] === 3 + 4 + 2 + 12, 'bilan : visionnages sans date dans l\'export comptés (' . $b['sans_date'] . ')');
// Décision du 2026-12-09 : marqués en base, dans les totaux, jamais dans une période.
$sansDate = static fn (int $tmdb): int => (int) Db::run('SELECT COUNT(*) FROM visionnages WHERE membre_id = ? AND tmdb_id = ? AND date_inconnue = 1', [$alex, $tmdb])->fetchColumn();
$ok($sansDate(300) === 3 && $sansDate(302) === 4 && $sansDate(303) === 2 && $sansDate(301) === 12 && $sansDate(1429) === 0 && $sansDate(500) === 0
    && App\Suivi\Durees::nombreSansDate($alex) === $b['sans_date'], 'sans date : visionnages marqués en base (21), les datés jamais');
$semaineSql = (int) Db::run('SELECT COUNT(*) FROM visionnages WHERE membre_id = ? AND episode IS NOT NULL AND vu_le >= ? AND date_inconnue = 0', [$alex, date('Y-m-d H:i:s', time() - 7 * 86400)])->fetchColumn();
$ok(Suivi::accueil($alex)['semaine']['episodes'] === $semaineSql && count(array_filter(App\Suivi\Durees::visionnages($alex), static fn (array $v): bool => $v['tmdb_id'] === 300)) === 3
    && count(array_filter(App\Suivi\Durees::visionnages($alex, date('Y-m-d H:i:s', time() - 7 * 86400)), static fn (array $v): bool => $v['tmdb_id'] === 300)) === 0,
    'sans date : hors des 7 derniers jours de l\'accueil, gardés dans l\'historique entier');
$toujours = App\Suivi\Stats::calculer($alex, 'tout');
$annee = App\Suivi\Stats::calculer($alex, 'annee');
$ok($toujours['sansDate'] === 21 && $toujours['episodes'] >= 21 + 87 && $annee['episodes'] === (int) Db::run('SELECT COUNT(*) FROM visionnages WHERE membre_id = ? AND episode IS NOT NULL AND vu_le >= ? AND date_inconnue = 0', [$alex, date('Y-01-01 00:00:00')])->fetchColumn()
    && array_sum($toujours['semaine']) < $toujours['minutes'], 'sans date : dans le total « Depuis toujours », hors de « Cette année » et des jours de la semaine');
$ok($b['nb_a_verifier'] === 1 && $b['a_verifier'][0]['titre'] === 'Homonyme Anime' && count($b['a_verifier'][0]['choix']) === 2 && $imp['etat'] === 'en_cours',
    'ambiguïté : deux séries du même titre, « à vérifier », rien de deviné');
$ok(Import::choisir($alex, [(int) $b['a_verifier'][0]['id'] => '302']) === 1, 'à vérifier : le membre choisit');
Import::avancer($id, $tout);
$imp = Db::run('SELECT * FROM imports WHERE id = ?', [$id])->fetch();
$ok($imp['etat'] === 'termine' && Suivi::ligne($alex, 'serie', 302)['statut'] === 'en_cours', 'à vérifier : titre à voir déjà en cours dans la liste, pas remis à voir ; import terminé');
$ok($vus($lea) === 0 && $vus($max) === 0, 'compte : l\'import d\'alex ne touche que son suivi');

// ---------------------------------------------------------------- second envoi, export plus récent
$avant = $vus($alex);
$faits = (int) Db::run('SELECT COUNT(*) FROM import_faits WHERE membre_id = ?', [$alex])->fetchColumn();
$id2 = Import::creer($alex, [['nom' => 'animelist.xml.gz', 'octets' => $gz]]);
Import::avancer($id2, $tout);
$imp2 = Db::run('SELECT * FROM imports WHERE id = ?', [$id2])->fetch();
$ok((int) $imp2['nb_deja'] === $faits && $vus($alex) === $avant && $imp2['etat'] === 'termine', 'second envoi : rien de doublé (' . $faits . ' lignes déjà faites)');
$plusRecent = $anime;
$plusRecent[9] = ['id' => 60489, 'titre' => 'Série en pause', 'type' => 'ONA', 'episodes' => 12, 'vus' => 12, 'fin' => '2024-06-01', 'statut' => 'Completed'];
$id3 = Import::creer($alex, [['nom' => 'animelist.xml', 'octets' => $export($plusRecent)]]);
Import::avancer($id3, $tout);
$ok($vus($alex, 300) === 12 && $vus($alex) === $avant + 9 && Suivi::ligne($alex, 'serie', 300)['statut'] === 'vu', 'export plus récent : les 9 épisodes vus depuis s\'ajoutent, les 3 déjà importés ne sont pas doublés');

// ---------------------------------------------------------------- partie seule et ambiguë
$id4 = Import::creer($lea, [['nom' => 'animelist.xml', 'octets' => $export([$anime[5]])]]);
Import::avancer($id4, $tout);
$ok($vus($lea) === 0 && str_contains(implode(' ', $raison($id4, 'Shingeki no Kyojin: The Final Season Part 2')), 'incertain chez TMDB : saison 2, saison 3 ou saison 4, épisode 17'),
    'partie seule de 12 épisodes sans saison chez AnimeAPI : trois places possibles, non importée, raison écrite');

// ---------------------------------------------------------------- Parties seules (sans base)
$saisons = [];
foreach (SourceMal::saisons(1429) as $n => $d) {
    if ($n >= 1) {
        $saisons[] = ['numero' => $n, 'episodes' => array_map(static fn (int $i, string $x): array => ['numero' => $i + 1, 'date' => $x], array_keys($d), $d)];
    }
}
$p = Parties::placer($saisons, [['id' => 1, 'type' => 'TV', 'n' => 12, 'vus' => 12, 'saison' => 2, 'place' => null], ['id' => 2, 'type' => 'TV', 'n' => 12, 'vus' => 12, 'saison' => 2, 'place' => null]]);
$ok(isset($p[1]['raison'], $p[2]['raison']), 'Parties : deux entrées qui réclament la même place au même tour, aucune placée');
$p = Parties::placer($saisons, [['id' => 1, 'type' => 'TV', 'n' => 0, 'vus' => 5, 'saison' => 4, 'place' => null]]);
$ok(($p[1]['debut'] ?? null) === 25 + 12 + 22 && $p[1]['longueur'] === 5, 'Parties : nombre d\'épisodes inconnu, épisodes vus depuis le début de la saison donnée');
$p = Parties::placer($saisons, [['id' => 1, 'type' => 'TV', 'n' => 29, 'vus' => 29, 'saison' => 1, 'place' => null]]);
$ok(isset($p[1]['raison']), 'Parties : quatre épisodes de plus que sa saison sans finir en fin de saison, non placée (jamais devinée)');
$p = Parties::placer($saisons, [['id' => 1, 'type' => 'TV', 'n' => 26, 'vus' => 26, 'saison' => 1, 'place' => null]]);
$ok(($p[1]['debut'] ?? null) === 0 && $p[1]['longueur'] === 25 && $p[1]['ecart'] === 1, 'Parties : un épisode de plus que sa saison, saison entière, écart rendu');
$p = Parties::placer($saisons, [['id' => 1, 'type' => 'TV', 'n' => 23, 'vus' => 23, 'saison' => 3, 'place' => null], ['id' => 2, 'type' => 'TV', 'n' => 10, 'vus' => 10, 'saison' => 3, 'place' => null]]);
$ok(isset($p[1]['raison']) && ($p[2]['debut'] ?? null) === 25 + 12 + 12, 'Parties : écart refusé pour une saison partagée avec une autre partie (décalage), la règle de taille reste');
$p = Parties::placer($saisons, [['id' => 1, 'type' => 'TV', 'n' => 14, 'vus' => 3, 'saison' => 2, 'place' => null]]);
$ok(($p[1]['longueur'] ?? null) === 12, 'Parties : statut partiel, place plafonnée à la taille de la saison TMDB');

// ---------------------------------------------------------------- table : échec qui garde l'ancienne
$n = (int) Db::run('SELECT COUNT(*) FROM anime_correspondances')->fetchColumn();
AnimeApi::$lire = static fn (): string => "title\tmyanimelist\tthemoviedb\n" . "x\t1\t2\n";
$e1 = null;
try {
    AnimeApi::telecharger();
} catch (SourceIndisponible $ex) {
    $e1 = $ex->getMessage();
}
AnimeApi::$lire = static fn (): string => $tsv($table, false);
$e2 = null;
try {
    AnimeApi::telecharger();
} catch (SourceIndisponible $ex) {
    $e2 = $ex->getMessage();
}
AnimeApi::$lire = static function (): string {
    throw new SourceIndisponible('réseau coupé (essai)');
};
$e3 = null;
try {
    AnimeApi::telecharger();
} catch (SourceIndisponible $ex) {
    $e3 = $ex->getMessage();
}
$ok(str_contains((string) $e1, 'colonne') && str_contains((string) $e2, 'utiles') && $e3 !== null && (int) Db::run('SELECT COUNT(*) FROM anime_correspondances')->fetchColumn() === $n && AnimeApi::trouver(16498) !== null,
    'table : colonnes changées, fichier trop court ou réseau coupé, l\'ancienne table reste en place');
$ok(str_contains(AnimeApi::entretenir(), 'à jour'), 'tâche planifiée : table récente, rien à télécharger');

// ---------------------------------------------------------------- page : compte rendu
$imp = Db::run('SELECT * FROM imports WHERE id = ?', [$id])->fetch();
$html = App\Core\View::capture('import/import', ['import' => $imp, 'bilan' => Import::bilan($imp), 'octets' => (int) Import::reglage('octets'), 'page' => '/reglages/import/']);
$savoir = (string) strstr((string) strstr($html, '>À savoir</h3>'), '</ul>', true);
$nonImp = (string) strstr($html, '>Titres non importés</h3>');
$ok(substr_count($html, 'Sans date dans ton export') === 1 && str_contains($savoir, '21 visionnages, comptés dans tes totaux mais pas dans les périodes') && str_contains($savoir, '<strong>Une saison et un récapitulatif</strong>, saison cochée en entier&nbsp;: MyAnimeList compte 1 épisode de plus que la saison TMDB.')
    && !str_contains($nonImp, 'cochée en entier') && !str_contains($savoir, 'lignes'), 'page : « À savoir » dit les visionnages sans date (dans les totaux, pas dans les périodes) et les saisons cochées en entier, sans pastille ; absents des non importés');

// ---------------------------------------------------------------- reprise des imports déjà faits (migration 560)
$marques = static fn (): int => (int) Db::run('SELECT COUNT(*) FROM visionnages WHERE membre_id = ? AND date_inconnue = 1', [$alex])->fetchColumn();
$lignesSansDate = (int) Db::run('SELECT COUNT(*) FROM import_lignes l JOIN imports i ON i.id = l.import_id WHERE i.membre_id = ? AND l.sorte = ? AND l.etat = ? AND l.vu_le IS NULL', [$alex, 'vu', 'importe'])->fetchColumn();
$reprise = array_values(array_filter(Migrator::statements(str_replace('{{engine}}', '', (string) file_get_contents(dirname(__DIR__) . '/migrations/560_visionnages_sans_date.sql'))),
    static fn (string $s): bool => !str_starts_with($s, 'ALTER')));
$rejouer = static function () use ($reprise): void {
    Db::run('UPDATE visionnages SET date_inconnue = 0');
    foreach ($reprise as $s) {
        Db::pdo()->exec($s);
    }
};
$avantReprise = $marques();
$rejouer();
$ok($avantReprise === $lignesSansDate && $marques() === $avantReprise && $sansDate(1429) === 0 && $sansDate(300) === 3,
    'reprise : chaque visionnage importé sans date retrouvé par sa ligne d\'import (' . $avantReprise . '), les datés jamais marqués');
$creeLe = (string) Db::run('SELECT cree_le FROM imports WHERE id = ?', [$id])->fetchColumn();
$main = Db::insert('INSERT INTO visionnages (membre_id, media, tmdb_id, saison, episode, passage, vu_le) VALUES (?, ?, ?, ?, ?, ?, ?)', [$alex, 'serie', 303, 1, 1, 2, $creeLe]);
$rejouer();
$ok($marques() === $avantReprise - 1 && $sansDate(303) === 1, 'reprise : épisode aussi coché à la main pendant l\'import, ambigu, aucun de ses visionnages marqué');
Db::run('DELETE FROM visionnages WHERE id = ?', [$main]);
$rejouer();
$ok(str_contains($html, '<summary><span>MyAnimeList') && preg_match('/[\x{2013}\x{2014}]/u', $html) === 0, 'page : MyAnimeList proposé, aucun tiret cadratin ni demi-cadratin');

// ---------------------------------------------------------------- migration : suppression en cascade intacte
Db::run('DELETE FROM imports WHERE id = ?', [$id]);
$ok((int) Db::run('SELECT COUNT(*) FROM import_titres WHERE import_id = ?', [$id])->fetchColumn() === 0 && (int) Db::run('SELECT COUNT(*) FROM import_lignes WHERE import_id = ?', [$id])->fetchColumn() === 0,
    'migration : tables recréées, suppression d\'un import toujours en cascade');

ob_end_flush();
fwrite(STDOUT, $echecs === 0 ? "Tous les cas passent.\n" : "$echecs cas en échec.\n");
exit($echecs === 0 ? 0 : 1);
