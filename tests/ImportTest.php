<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

/**
 * Tests de l'import de l'historique (F16) sur une base SQLite temporaire, avec de fausses sources TMDB (aucun appel
 * réseau) et de petits exports fabriqués ici (aucune donnée réelle). php tests/ImportTest.php
 * Couvre : lecture des exports Letterboxd (ZIP) et TV Time (CSV), rapprochement (identifiant TheTVDB, titre + année,
 * titres à vérifier, introuvables), application au suivi, réimport sans doublon, cache des réponses de TMDB, archive
 * piégée (bombe, trop d'entrées, chiffrée, abîmée, noms inattendus), mauvais format, plafonds, fichier trop gros,
 * import d'un compte seulement dans ce compte, verrou, arrêt, purge, CSRF, connexion exigée, limite de débit.
 */

ob_start(); // session et en-têtes en ligne de commande
$base = sys_get_temp_dir() . '/import-test-' . bin2hex(random_bytes(4)) . '.sqlite';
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
use App\Core\HttpException;
use App\Core\Migrator;
use App\Import\Archive;
use App\Import\Correspondances;
use App\Import\ErreurImport;
use App\Import\Formats;
use App\Import\Import;
use App\Import\ImportController as I;
use App\Membre\MembreAuth;
use App\Oeuvres\Catalogue;
use App\Oeuvres\Source;
use App\Suivi\Suivi;

Migrator::run();

/** Fausse source des fiches : cinq films, une série (saison 1 de deux épisodes). */
final class SourceImport implements Source
{
    private const FILMS = [500 => ['Le Film', '2020-01-01'], 501 => ['Second film', '2019-05-01'], 502 => ['Homonyme', '2001-03-01'], 503 => ['Homonyme', '2001-09-01'], 504 => ['Troisième film', '2022-01-01']];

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
        return isset(self::FILMS[$id]) ? ['id' => $id, 'title' => self::FILMS[$id][0], 'release_date' => self::FILMS[$id][1], 'runtime' => 100, 'genres' => [['id' => 18, 'name' => 'Drame']], 'original_language' => 'fr'] : null;
    }

    public function serie(int $id): ?array
    {
        return $id !== 100 ? null : ['id' => 100, 'name' => 'La Série', 'first_air_date' => '2021-01-01', 'status' => 'Ended', 'genres' => [['id' => 18, 'name' => 'Drame']],
            'original_language' => 'fr', 'episode_run_time' => [], 'seasons' => [['season_number' => 1, 'episode_count' => 2]]];
    }

    public function saison(int $serie, int $numero): ?array
    {
        return $numero !== 1 ? null : ['episodes' => [
            ['episode_number' => 1, 'name' => 'Un', 'runtime' => 40, 'air_date' => '2021-01-01'],
            ['episode_number' => 2, 'name' => 'Deux', 'runtime' => 40, 'air_date' => '2021-01-08'],
        ]];
    }

    public function image(string $chemin, string $taille): ?string
    {
        return null;
    }
}

/** Faux rapprochement : compte ses appels (cache), deux « Homonyme » de la même année, un identifiant TheTVDB connu. */
final class CorrespondancesImport implements Correspondances
{
    public int $appels = 0;

    public function chercher(string $media, string $titre, ?int $annee): array
    {
        $this->appels++;
        $films = [
            ['id' => 500, 'titre' => 'Le Film', 'titre_original' => 'Le Film', 'annee' => 2020],
            ['id' => 501, 'titre' => 'Second film', 'titre_original' => 'Second Film', 'annee' => 2019],
            ['id' => 502, 'titre' => 'Homonyme', 'titre_original' => 'Homonyme', 'annee' => 2001],
            ['id' => 503, 'titre' => 'Homonyme', 'titre_original' => 'Homonym', 'annee' => 2001],
            ['id' => 504, 'titre' => 'Troisième film', 'titre_original' => 'Third Film', 'annee' => 2022],
        ];
        if ($media !== 'film') {
            return [];
        }
        return array_values(array_filter($films, static fn (array $f): bool => Import::normaliser($f['titre']) === Import::normaliser($titre) || Import::normaliser($f['titre_original']) === Import::normaliser($titre)));
    }

    public function trouver(string $media, string $source, string $id): ?int
    {
        $this->appels++;
        return $media === 'serie' && $source === 'tvdb' && $id === '121361' ? 100 : null;
    }

    public function saisons(int $serie): array
    {
        return [];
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

/**
 * Archive ZIP fabriquée à la main. $options par nom : methode (0 ou 8), brut (données compressées fournies), taille
 * (taille annoncée), crc, chiffre (drapeau de chiffrement).
 * @param array<string, string> $fichiers @param array<string, array<string, mixed>> $options
 */
$zip = static function (array $fichiers, array $options = []): string {
    $local = '';
    $central = '';
    foreach ($fichiers as $nom => $contenu) {
        $o = $options[$nom] ?? [];
        $methode = $o['methode'] ?? 8;
        $donnees = $o['brut'] ?? ($methode === 8 ? (string) gzdeflate($contenu) : $contenu);
        $crc = $o['crc'] ?? (int) hexdec(hash('crc32b', $contenu));
        $taille = $o['taille'] ?? strlen($contenu);
        $drapeaux = !empty($o['chiffre']) ? 1 : 0;
        $position = strlen($local);
        $local .= pack('VvvvvvVVVvv', 0x04034b50, 20, $drapeaux, $methode, 0, 0, $crc, strlen($donnees), $taille, strlen($nom), 0) . $nom . $donnees;
        $central .= pack('VvvvvvvVVVvvvvvVV', 0x02014b50, 20, 20, $drapeaux, $methode, 0, 0, $crc, strlen($donnees), $taille, strlen($nom), 0, 0, 0, 0, 0, $position) . $nom;
    }
    return $local . $central . pack('VvvvvVVv', 0x06054b50, 0, 0, count($fichiers), count($fichiers), strlen($central), strlen($local), 0);
};

Catalogue::$source = new SourceImport();
$tmdb = new CorrespondancesImport();
Import::$source = $tmdb;
Csrf::$onReject = static function (int $statut, string $message): void {
    throw new HttpException($statut, $message);
};
$_SERVER['HTTP_HOST'] = 'site.exemple';
$_SERVER['HTTP_ORIGIN'] = 'https://site.exemple';
$_SERVER['REQUEST_METHOD'] = 'POST';

$mdp = 'quatre chats sur le toit';
foreach (['alex', 'lea', 'max'] as $pseudo) {
    Db::insert('INSERT INTO membres (email, pseudo, age_confirme_le, password_hash, confirme_le, cree_le) VALUES (?, ?, ?, ?, ?, ?)',
        [$pseudo . '@exemple.org', $pseudo, now(), password_hash($mdp, PASSWORD_ARGON2ID), now(), now()]);
}
[$alex, $lea, $max] = [1, 2, 3];
$vus = static fn (int $m, ?int $id = null): int => (int) Db::run('SELECT COUNT(*) FROM visionnages WHERE membre_id = ?' . ($id !== null ? ' AND tmdb_id = ' . $id : ''), [$m])->fetchColumn();
$tout = ['titres' => 100, 'lignes' => 1000, 'secondes' => 30];
$limites = ['archive' => (array) Import::reglage('archive'), 'csv' => (array) Import::reglage('csv')];

// ---------------------------------------------------------------- exports fabriqués (Letterboxd)
$journal = "Date,Name,Year,Letterboxd URI,Rating,Rewatch,Tags,Watched Date\n"
    . "2024-01-05,Le Film,2020,https://boxd.it/a1,4,,,2024-01-04\n"
    . "2024-03-01,Le Film,2020,https://boxd.it/a2,4.5,Yes,\"un, deux\",2024-02-28\n"
    . "2024-04-01,Homonyme,2001,https://boxd.it/a3,,,,2024-03-30\n"
    . "2024-04-02,Inconnu du bataillon,1999,https://boxd.it/a4,,,,2024-04-02\n";
$vusLb = "Date,Name,Year,Letterboxd URI\n2024-01-05,Le Film,2020,https://boxd.it/f1\n2023-06-10,Second film,2019,https://boxd.it/f2\n";
$notes = "Date,Name,Year,Letterboxd URI,Rating\n2024-01-05,Le Film,2020,https://boxd.it/f1,3.5\n2023-06-10,Second film,2019,https://boxd.it/f2,5\n";
$aVoir = "Date,Name,Year,Letterboxd URI\n2024-02-01,Le Film,2020,https://boxd.it/f1\n2024-02-02,Troisième film,2022,https://boxd.it/f3\n";
$archiveLb = $zip(['diary.csv' => "\xEF\xBB\xBF" . $journal, 'watched.csv' => $vusLb, 'ratings.csv' => $notes, 'watchlist.csv' => $aVoir,
    'profile.csv' => "Date Joined,Username\n2020-01-01,personne\n", 'lists/' => '', 'lists/ma-liste.csv' => "x\n"]);

// ---------------------------------------------------------------- lecture des formats
$lu = Formats::lire([['nom' => 'letterboxd-export.zip', 'octets' => $archiveLb]], $limites);
$sortes = array_count_values(array_column($lu['entrees'], 'sorte'));
$ok($lu['source'] === 'letterboxd' && count($lu['entrees']) === 10 && $sortes === ['vu' => 6, 'note' => 2, 'a_voir' => 2], 'Letterboxd : archive lue, 10 lignes (6 visionnages, 2 notes, 2 à voir), profil et listes ignorés');
$rewatch = array_values(array_filter($lu['entrees'], static fn (array $e): bool => $e['revu']));
$ok(count($rewatch) === 1 && $rewatch[0]['date'] === '2024-02-28' && $rewatch[0]['titre'] === 'Le Film', 'Letterboxd : revisionnage reconnu (Rewatch = Yes), date de visionnage gardée');
$ok(array_column(array_filter($lu['entrees'], static fn (array $e): bool => $e['sorte'] === 'note'), 'note') === [7, 10], 'Letterboxd : notes 3,5 et 5 rangées en demi-points (7 et 10)');
$lu2 = Formats::lire([['nom' => 'diary.csv', 'octets' => $journal], ['nom' => 'watchlist.csv', 'octets' => $aVoir]], $limites);
$ok(count($lu2['entrees']) === 6 && array_column($lu2['entrees'], 'empreinte') === array_column(array_filter($lu['entrees'], static fn (array $e): bool => in_array($e['fichier'], ['lb_journal', 'lb_a_voir'], true)), 'empreinte'),
    'Letterboxd : CSV envoyés à part, mêmes lignes et mêmes empreintes que dans l\'archive');
$ok($refus(static fn () => Formats::lire([['nom' => 'liste.csv', 'octets' => $vusLb]], $limites)) !== null, 'Letterboxd : watched ou watchlist sans nom reconnaissable refusé (même en-tête, jamais deviné)');

// ---------------------------------------------------------------- import complet (P5)
$id = Import::creer($alex, [['nom' => 'letterboxd.zip', 'octets' => $archiveLb]]);
$r = Import::avancer($id, $tout);
$imp = Db::run('SELECT * FROM imports WHERE id = ?', [$id])->fetch();
$b = Import::bilan($imp);
$ok($imp['etat'] === 'en_cours' && $b['nb_a_verifier'] === 1 && $b['a_verifier'][0]['titre'] === 'Homonyme' && count($b['a_verifier'][0]['choix']) === 2, 'rapprochement : deux « Homonyme » de 2001, titre à vérifier, rien de deviné');
$ok($vus($alex, 500) === 2 && $vus($alex, 501) === 1 && $vus($alex, 502) + $vus($alex, 503) === 0, 'suivi : Le Film vu 2 fois (journal et revisionnage), Second film vu, l\'homonyme attend le choix');
$dates = Db::run('SELECT vu_le FROM visionnages WHERE membre_id = ? AND tmdb_id = 500 ORDER BY vu_le', [$alex])->fetchAll(PDO::FETCH_COLUMN);
$ok($dates === ['2024-01-04 12:00:00', '2024-02-28 12:00:00'], 'suivi : dates de visionnage de l\'export gardées');
$ok(Suivi::ligne($alex, 'film', 500)['note'] === 7 && Suivi::ligne($alex, 'film', 501)['note'] === 10 && Suivi::ligne($alex, 'film', 504)['statut'] === 'a_voir' && Suivi::ligne($alex, 'film', 500)['statut'] === 'vu',
    'suivi : notes posées, Troisième film « À voir », Le Film reste « Vu » (déjà vu, pas remis à voir)');
$ok($b['lignes']['non_importe'] === 1 && $b['non_importes'][0]['titre'] === 'Inconnu du bataillon' && $b['non_importes'][0]['raison'] === 'Film introuvable chez TMDB.', 'introuvable : listé « non importé » avec sa raison, jamais remplacé');
$ok(Import::choisir($alex, [(int) $b['a_verifier'][0]['id'] => '999']) === 0, 'à vérifier : un identifiant qui n\'est pas un candidat est ignoré');
$ok(Import::choisir($lea, [(int) $b['a_verifier'][0]['id'] => '502']) === 0, 'à vérifier : le titre d\'un autre compte ne se tranche pas');
$ok(Import::choisir($alex, [(int) $b['a_verifier'][0]['id'] => '502']) === 1, 'à vérifier : le membre choisit parmi les candidats');
Import::avancer($id, $tout);
$imp = Db::run('SELECT * FROM imports WHERE id = ?', [$id])->fetch();
$b = Import::bilan($imp);
$ok($vus($alex, 502) === 1 && $imp['etat'] === 'termine' && $b['lignes'] === ['importe' => 7, 'deja' => 2, 'non_importe' => 1, 'attente' => 0], 'fin : homonyme importé, import terminé (7 importées, 2 déjà dans le suivi, 1 non importée)');
$ok($vus($lea) === 0 && $vus($max) === 0 && Import::enCours($lea) === null, 'compte : l\'import d\'alex ne touche que son suivi');

// ---------------------------------------------------------------- réimport sans doublon, cache
$avant = [$vus($alex), $tmdb->appels];
$id2 = Import::creer($alex, [['nom' => 'letterboxd.zip', 'octets' => $archiveLb]]);
Import::avancer($id2, $tout);
$imp2 = Db::run('SELECT * FROM imports WHERE id = ?', [$id2])->fetch();
$ok((int) $imp2['nb_deja'] === 9 && (int) $imp2['nb_lignes'] === 1 && $imp2['etat'] === 'termine' && $vus($alex) === $avant[0], 'réimport : le même fichier ne double rien (9 lignes déjà faites, seul l\'introuvable est retenté)');
$ok($tmdb->appels === $avant[1], 'cache : le titre déjà cherché n\'appelle pas TMDB une seconde fois');
$plus = $zip(['diary.csv' => $journal . "2024-05-01,Le Film,2020,https://boxd.it/a5,,Yes,,2024-05-01\n"]);
$id3 = Import::creer($alex, [['nom' => 'letterboxd.zip', 'octets' => $plus]]);
Import::avancer($id3, $tout);
$ok($vus($alex, 500) === 3 && $tmdb->appels === $avant[1], 'export plus récent : seule la nouvelle ligne s\'ajoute (Le Film vu 3 fois), réponse de TMDB tirée du cache');
$ok($refus(static fn () => Import::creer($alex, [['nom' => 'x.zip', 'octets' => $zip(['ratings.csv' => "Date,Name,Year,Letterboxd URI,Rating\n2024-01-05,Le Film,2020,https://boxd.it/f1,\n"])]])) !== null, 'export sans aucune ligne utile (film sans note) : refusé avec un message');

// ---------------------------------------------------------------- TV Time (CSV de l'export RGPD)
$episodes = "ep_id,series_name,ep_no,s_no,user_id,episode_id,created_at,key,season_number,s_id,episode_number\n"
    . "11,La Série,1,1,77,11,2024-05-01 22:30:00,watch-episode-121361-1-1,1,121361,1\n"
    . "12,La Série,2,1,77,12,2024-05-03 20:00:00,watch-episode-121361-1-2,1,121361,2\n"
    . "11,La Série,1,1,77,11,2024-06-01 20:00:00,rewatch-episode-121361-1-1,1,121361,1\n"
    . "99,La Série,9,9,77,99,2024-06-02 20:00:00,watch-episode-121361-9-9,9,121361,9\n"
    . ",La Série,,,77,,2024-05-01 22:30:00,user-series-121361,,121361,\n"
    . ",,,,77,,2024-05-01 22:30:00,count-watched-episodes,,,\n";
$films = "series_id,user_id,type,updated_at,created_at,series_name,entity_type,movie_name,release_date,watch_date\n"
    . ",77,watch,2024-07-01 10:00:00,2024-07-01 10:00:00,,movie,Le Film,2020-01-01,\n"
    . ",77,towatch,2024-07-02 10:00:00,2024-07-02 10:00:00,,movie,Second film,2019-05-01,\n"
    . "121361,77,follow,2024-07-02 10:00:00,2024-07-02 10:00:00,La Série,series,,0001-01-01,\n";
$id4 = Import::creer($lea, [['nom' => 'tracking-prod-records-v2.csv', 'octets' => $episodes], ['nom' => 'tracking-prod-records.csv', 'octets' => $films]]);
Import::avancer($id4, $tout);
$imp4 = Db::run('SELECT * FROM imports WHERE id = ?', [$id4])->fetch();
$b4 = Import::bilan($imp4);
$ok($imp4['source'] === 'tvtime' && (int) $imp4['nb_lignes'] === 6, 'TV Time : 4 épisodes et 2 films lus ; état des séries, compteurs et suivis ignorés');
$ok($vus($lea, 100) === 3 && Suivi::ligne($lea, 'serie', 100)['statut'] === 'vu', 'TV Time : série retrouvée par son identifiant TheTVDB, 3 visionnages (revisionnage compris), série vue en entier');
$premier = Db::run('SELECT vu_le FROM visionnages WHERE membre_id = ? AND tmdb_id = 100 ORDER BY id LIMIT 1', [$lea])->fetchColumn();
$ok($premier === '2024-05-02 12:00:00', 'TV Time : heure lue en UTC, jour rendu à l\'heure de Paris (22 h 30 UTC = lendemain)');
$ok($vus($lea, 500) === 1 && Suivi::ligne($lea, 'film', 501)['statut'] === 'a_voir', 'TV Time : film vu et film à voir rapprochés par titre et année');
$ok($b4['lignes']['non_importe'] === 1 && $b4['non_importes'][0]['raison'] === 'Épisode S09 É09 inconnu chez TMDB.' && $imp4['etat'] === 'termine', 'TV Time : épisode inconnu de TMDB listé « non importé »');
$ok(Suivi::ligne($alex, 'serie', 100) === null && $vus($alex, 100) === 0, 'compte : l\'import de lea n\'écrit rien chez alex');
$ok($b['sans_date'] === 0 && $b4['sans_date'] === 0 && (int) Db::run('SELECT COUNT(*) FROM visionnages WHERE date_inconnue = 1')->fetchColumn() === 0,
    'Letterboxd et TV Time : chaque visionnage importé porte la date de l\'export, aucun marqué sans date (décision du 2026-12-09)');
$ancien = "tv_show_name,episode_season_number,episode_number,updated_at,episode_id\nLa Série,1,2,2024-05-03 20:00:00,12\n";
$ok(Formats::lire([['nom' => 'seen_episode.csv', 'octets' => $ancien]], $limites)['entrees'][0]['episode'] === 2, 'TV Time : export ancien (seen_episode.csv) lu');

// ---------------------------------------------------------------- formats refusés et plafonds
$ok(str_contains((string) $refus(static fn () => Formats::lire([['nom' => 'diary.csv', 'octets' => "<?php echo 'x';\nName,Year\n"]], $limites)), 'pas un tableau CSV'), 'format : code déguisé en CSV refusé (contenu vérifié, pas l\'extension)');
$ok(str_contains((string) $refus(static fn () => Formats::lire([['nom' => 'diary.csv', 'octets' => "Name\0\0\x01binaire"]], $limites)), 'pas un tableau CSV'), 'format : fichier binaire refusé');
$ok(str_contains((string) $refus(static fn () => Formats::lire([['nom' => 'export.csv', 'octets' => "Titre,Date\nx,y\n"]], $limites)), 'pas un export reconnu'), 'format : CSV d\'un autre outil refusé');
$ok(str_contains((string) $refus(static fn () => Formats::lire([['nom' => 'a.csv', 'octets' => $journal], ['nom' => 'b.csv', 'octets' => $episodes]], $limites)), 'un seul service'), 'format : TV Time et Letterboxd dans le même envoi refusés');
$ok(str_contains((string) $refus(static fn () => Formats::lire([['nom' => 'a.csv', 'octets' => $journal], ['nom' => 'diary.csv', 'octets' => $journal]], $limites)), 'deux fois'), 'format : le même fichier envoyé deux fois refusé');
$petit = $limites;
$petit['csv']['lignes'] = 3;
$ok(str_contains((string) $refus(static fn () => Formats::lire([['nom' => 'diary.csv', 'octets' => $journal]], $petit)), 'dépasse 3 lignes'), 'plafond : nombre de lignes d\'un CSV');
$petit = $limites;
$petit['csv']['colonnes'] = 5;
$ok($refus(static fn () => Formats::lire([['nom' => 'diary.csv', 'octets' => $journal]], $petit)) !== null, 'plafond : nombre de colonnes d\'un CSV');

// ---------------------------------------------------------------- archives piégées
$lim = ['fichiers' => 10, 'octets_fichier' => 2 * 1024 * 1024, 'octets_total' => 3 * 1024 * 1024];
$flux = deflate_init(ZLIB_ENCODING_RAW);
$bombe = '';
$bloc = str_repeat("\0", 1 << 20);
for ($i = 0; $i < 40; $i++) {
    $bombe .= deflate_add($flux, $bloc, ZLIB_NO_FLUSH);
}
$bombe .= deflate_add($flux, '', ZLIB_FINISH);
$ok(strlen($bombe) < 100000 && str_contains((string) $refus(static fn () => Archive::lire($zip(['diary.csv' => 'x'], ['diary.csv' => ['brut' => $bombe, 'taille' => 10]]), ['diary.csv'], $lim)), 'bien trop grosse'),
    'bombe zip : 40 Mo de zéros annoncés 10 octets, arrêtée en comptant les octets réellement décompressés');
$moyen = str_repeat("a,b\n", 500000); // 2 Mo chacun : chaque fichier passe, le total dépasse 3 Mo
$ok(str_contains((string) $refus(static fn () => Archive::lire($zip(['diary.csv' => $moyen, 'watched.csv' => $moyen]), ['diary.csv', 'watched.csv'], $lim)), 'bien trop grosse'), 'archive : plafond du total décompressé');
$beaucoup = [];
for ($i = 0; $i < 11; $i++) {
    $beaucoup['f' . $i . '.txt'] = 'x';
}
$ok(str_contains((string) $refus(static fn () => Archive::lire($zip($beaucoup), ['diary.csv'], $lim)), 'trop de fichiers'), 'archive : nombre d\'entrées plafonné avant toute lecture');
$ok(str_contains((string) $refus(static fn () => Archive::lire($zip(['diary.csv' => $journal], ['diary.csv' => ['chiffre' => true]]), ['diary.csv'], $lim)), 'mot de passe'), 'archive : chiffrée refusée (ouvrir d\'abord l\'export de TV Time)');
$ok(str_contains((string) $refus(static fn () => Archive::lire($zip(['diary.csv' => $journal], ['diary.csv' => ['crc' => 12345]]), ['diary.csv'], $lim)), 'intégrité'), 'archive : contrôle d\'intégrité (CRC32) en échec refusé');
$ok($refus(static fn () => Archive::lire(substr($archiveLb, 0, 200), ['diary.csv'], $lim)) !== null, 'archive : tronquée refusée');
$ok($refus(static fn () => Archive::lire("PK\x03\x04" . random_bytes(64), ['diary.csv'], $lim)) !== null, 'archive : contenu au hasard refusé');
$piege = $zip(['../../diary.csv' => $journal, 'user.csv' => "email\nquelqu-un@exemple.org\n", 'access_token.csv' => "token\nabc\n"]);
$ok(Archive::lire($piege, Formats::ATTENDUS['tvtime'], $lim) === [] && str_contains((string) $refus(static fn () => Formats::lire([['nom' => 'x.zip', 'octets' => $piege]], $limites)), 'Aucun fichier d\'historique'),
    'archive : noms inattendus jamais lus (chemin remontant, jetons, compte), rien écrit sur disque');
$range = $zip(['letterboxd-alex-2026/diary.csv' => $journal, 'letterboxd-alex-2026/watched.csv' => $vusLb]);
$ok(array_keys(Archive::lire($range, Formats::ATTENDUS['letterboxd'], $lim)) === ['diary.csv', 'watched.csv'], 'archive : dossier recompressé par le membre lu comme sa racine');
$stocke = $zip(['diary.csv' => $journal], ['diary.csv' => ['methode' => 0]]);
$ok((Archive::lire($stocke, ['diary.csv'], $lim)['diary.csv'] ?? '') === $journal, 'archive : fichier stocké sans compression lu');

// ---------------------------------------------------------------- fichiers reçus (taille)
$maxOctets = (int) Import::reglage('octets');
$recu = static fn (int $erreur, int $taille): array => ['name' => ['export.zip'], 'tmp_name' => [__FILE__], 'error' => [$erreur], 'size' => [$taille]];
$ok(str_contains((string) $refus(static fn () => I::fichiers($recu(UPLOAD_ERR_OK, $maxOctets + 1))), 'dépasse la taille'), 'envoi : fichier trop gros refusé avant lecture');
$ok(str_contains((string) $refus(static fn () => I::fichiers($recu(UPLOAD_ERR_INI_SIZE, 0))), 'dépasse la taille'), 'envoi : fichier refusé par PHP (trop gros), message clair');
$ok(str_contains((string) $refus(static fn () => I::fichiers($recu(UPLOAD_ERR_OK, 100))), 'n\'a pas abouti'), 'envoi : fichier qui n\'a pas été reçu par le formulaire refusé (jamais un chemin du serveur)');
$ok(str_contains((string) $refus(static fn () => I::fichiers(['name' => [''], 'tmp_name' => [''], 'error' => [UPLOAD_ERR_NO_FILE], 'size' => [0]])), 'Choisis'), 'envoi : aucun fichier choisi');

// ---------------------------------------------------------------- verrou, arrêt, purge
$id5 = Import::creer($max, [['nom' => 'diary.csv', 'octets' => $journal]]);
Db::run('UPDATE imports SET verrou_le = ? WHERE id = ?', [now(), $id5]);
$r = Import::avancer($id5, $tout);
$ok($r['occupe'] && $vus($max) === 0, 'verrou : un import déjà en cours de traitement n\'est pas traité deux fois');
$ok(str_contains((string) $refus(static fn () => Import::creer($max, [['nom' => 'diary.csv', 'octets' => $journal]])), 'déjà en cours'), 'un seul import en cours par compte');
$ok(!Import::arreter($alex, $id5), 'arrêt : l\'import d\'un autre compte ne s\'arrête pas');
$ok(Import::arreter($max, $id5) && Db::run('SELECT etat FROM imports WHERE id = ?', [$id5])->fetchColumn() === 'arrete'
    && (int) Db::run('SELECT COUNT(*) FROM import_lignes WHERE import_id = ? AND etat = ?', [$id5, 'attente'])->fetchColumn() === 0, 'arrêt : lignes restantes non importées, import arrêté');
Db::run('UPDATE imports SET fini_le = ? WHERE id = ?', [date('Y-m-d H:i:s', time() - 40 * 86400), $id]);
$ok(Import::purger() === 1 && Db::run('SELECT 1 FROM imports WHERE id = ?', [$id])->fetchColumn() === false
    && (int) Db::run('SELECT COUNT(*) FROM import_faits WHERE membre_id = ?', [$alex])->fetchColumn() >= 9, 'purge : import fini depuis 30 jours supprimé, empreintes gardées avec le compte');
$id6 = Import::creer($alex, [['nom' => 'letterboxd.zip', 'octets' => $archiveLb]]);
$ok((int) Db::run('SELECT nb_deja FROM imports WHERE id = ?', [$id6])->fetchColumn() === 9, 'purge : après la purge, réimporter ne double toujours rien (seul l\'introuvable est retenté)');
Import::arreter($alex, $id6);
$ok(array_column(Import::exporter($alex), 'source') !== [] && !isset(Import::exporter($alex)[0]['membre_id']), 'export du compte : résumé des imports');

// ---------------------------------------------------------------- contrôleur : connexion, CSRF, débit
$_POST = ['_csrf' => Csrf::token()];
[, $e] = $appeler([I::class, 'continuer']);
$ok($e !== null && $e->status === 403, 'contrôleur : envoi sans compte connecté refusé (403)');
$ok(MembreAuth::connexion('lea@exemple.org', $mdp) === 'ok', 'compte lea connecté');
$_POST = [];
[, $e] = $appeler([I::class, 'continuer']);
$ok($e !== null && $e->status === 403 && $e->getMessage() === Csrf::REFUS, 'CSRF : jeton absent, envoi refusé (403 générique)');
$_POST = ['_csrf' => str_repeat('0', 64)];
[, $e] = $appeler([I::class, 'arreter']);
$ok($e !== null && $e->status === 403, 'CSRF : jeton faux, arrêt refusé (403)');
$_SERVER['HTTP_ORIGIN'] = 'https://autre.exemple';
$_POST = ['_csrf' => Csrf::token()];
[, $e] = $appeler([I::class, 'envoyer']);
$ok($e !== null && $e->status === 403, 'CSRF : envoi venu d\'un autre site refusé (403)');
$_SERVER['HTTP_ORIGIN'] = 'https://site.exemple';
$_FILES = [];
$_POST = ['_csrf' => Csrf::token()];
[, $e] = $appeler([I::class, 'envoyer']);
$ok($e !== null && $e->status === 303 && $e->location === '/reglages/import/' && str_contains(json_encode($_SESSION['flash'] ?? [], JSON_UNESCAPED_UNICODE), 'Choisis'), 'envoi sans fichier : retour à la page avec une phrase');
unset($_SESSION['flash']);
$_POST = ['_csrf' => Csrf::token(), 'choix' => [(string) Db::run('SELECT MAX(id) FROM import_titres')->fetchColumn() => '500']];
[, $e] = $appeler([I::class, 'verifier']);
$ok($e !== null && $e->status === 303 && str_contains(json_encode($_SESSION['flash'] ?? [], JSON_UNESCAPED_UNICODE), 'Choisis'), 'contrôleur : choix sur un titre qui n\'est pas à lea sans effet');
$envois = (int) Import::reglage('envois')['max'];
for ($i = 0; $i < $envois; $i++) {
    unset($_SESSION['flash']);
    $_POST = ['_csrf' => Csrf::token()];
    $appeler([I::class, 'envoyer']);
}
$ok(str_contains(json_encode($_SESSION['flash'] ?? [], JSON_UNESCAPED_UNICODE), 'Trop d'), 'limite de débit : envois plafonnés par compte et par IP');

// ---------------------------------------------------------------- page
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI'] = '/reglages/import/';
$_POST = [];
unset($_SESSION['flash']);
[$html, $e] = $appeler([I::class, 'afficher']);
$ok($e === null && str_contains($html, '<header class="profil-entete mbr-bandeau">') && str_contains($html, '<h1>Importer mon historique</h1>') && str_contains($html, 'name="fichiers[]"') && str_contains($html, 'enctype="multipart/form-data"') && str_contains($html, 'Import terminé'),
    'page : compte rendu du dernier import et formulaire d\'envoi');
$ok(substr_count($html, 'class="bouton"') === 1 && !preg_match('/[\x{2013}\x{2014}]/u', $html), 'page : un seul bouton principal, aucun tiret cadratin ni demi-cadratin');

ob_end_flush();
fwrite(STDOUT, $echecs === 0 ? "Tous les cas passent.\n" : "$echecs cas en échec.\n");
exit($echecs === 0 ? 0 : 1);
