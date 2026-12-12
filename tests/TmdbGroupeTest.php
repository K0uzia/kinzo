<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

/**
 * Lectures regroupées chez TMDB pour le premier affichage d'une fiche, avec le vrai client (App\Oeuvres\Tmdb) et un faux
 * client HTTP (transport) : aucun appel réseau. php tests/TmdbGroupeTest.php (code de sortie 1 si un cas échoue).
 * Couvre : série jamais vue et sa saison en un seul appel ; candidats du fond lus en un seul lot parallèle et fond choisi
 * à la lecture ; saga d'un film lue après l'envoi de la page (web) ou tout de suite (ligne de commande) ; saga gardée
 * quand elle n'est pas relue ; panne des images ou de la saga sans effet sur la fiche.
 */

ob_start();
$base = sys_get_temp_dir() . '/tmdb-groupe-test-' . bin2hex(random_bytes(4)) . '.sqlite';
$images = sys_get_temp_dir() . '/tmdb-groupe-images-' . bin2hex(random_bytes(4));
$_ENV['APP_ENV'] = 'local';
$_ENV['APP_KEY'] = str_repeat('cd', 32); // clé de test, jamais une vraie clé
$_ENV['APP_URL'] = 'https://site.exemple';
$_ENV['DB_DSN'] = 'sqlite:' . $base;
$_ENV['IMAGES_DIR'] = $base . '-images'; // images du test (marque de panne de TMDB comprise), jamais data/images
$_ENV['TMDB_API_READ'] = '';
$_ENV['TMDB_API_KEY'] = '';
require dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\Db;
use App\Core\Migrator;
use App\Oeuvres\Affiches;
use App\Oeuvres\Catalogue;
use App\Oeuvres\SourceIndisponible;
use App\Oeuvres\Tmdb;

Migrator::run();
Affiches::$dossier = $images;

$echecs = 0;
$ok = static function (bool $vrai, string $cas) use (&$echecs): void {
    fwrite(STDOUT, ($vrai ? 'ok     ' : 'ÉCHEC  ') . $cas . PHP_EOL);
    $echecs += $vrai ? 0 : 1;
};

/** Image JPEG unie de luminance $gris (0 à 255), pour le choix du fond. */
$jpeg = static function (int $gris): string {
    if (!function_exists('imagecreatetruecolor')) {
        return '';
    }
    $im = imagecreatetruecolor(40, 22);
    imagefill($im, 0, 0, imagecolorallocate($im, $gris, $gris, $gris));
    ob_start();
    imagejpeg($im);
    return (string) ob_get_clean();
};
$octets = ['/f0.jpg' => $jpeg(0), '/f1.jpg' => $jpeg(128), '/f2.jpg' => $jpeg(255)];

/** Faux client HTTP : chaque lot reçu (adresses lues ensemble) est noté ; panne à la demande par sorte d'appel. */
$lots = [];
$panne = ['image' => false, 'collection' => false];
$entetesVus = [];
$film = static fn (int $id): array => [
    'id' => $id, 'title' => 'Film ' . $id, 'release_date' => '2020-01-01', 'poster_path' => '/a' . $id . '.jpg', 'backdrop_path' => '/f0.jpg',
    'belongs_to_collection' => ['id' => 500 + $id, 'name' => 'Saga ' . $id], 'original_language' => 'en',
    'images' => ['backdrops' => [['file_path' => '/f1.jpg', 'iso_639_1' => null], ['file_path' => '/f2.jpg', 'iso_639_1' => null], ['file_path' => '/texte.jpg', 'iso_639_1' => 'en']]],
];
$transport = static function (array $adresses, array $entetes) use (&$lots, &$panne, &$entetesVus, $octets, $film): array {
    $lots[] = array_values($adresses);
    $entetesVus = $entetes;
    $sortie = [];
    foreach ($adresses as $cle => $url) {
        $chemin = (string) parse_url($url, PHP_URL_PATH);
        parse_str((string) parse_url($url, PHP_URL_QUERY), $q);
        $ajouts = explode(',', (string) ($q['append_to_response'] ?? ''));
        if (str_starts_with($chemin, '/t/p/')) {
            if ($panne['image']) {
                throw new SourceIndisponible('Panne simulée des images.');
            }
            $nom = substr($chemin, strrpos($chemin, '/'));
            $sortie[$cle] = isset($octets[$nom]) ? [200, $octets[$nom]] : [404, ''];
            continue;
        }
        if (preg_match('#^/3/movie/(\d+)$#', $chemin, $m) === 1) {
            $corps = $film((int) $m[1]);
        } elseif (preg_match('#^/3/collection/(\d+)$#', $chemin, $m) === 1) {
            if ($panne['collection']) {
                throw new SourceIndisponible('Panne simulée de la saga.');
            }
            $f = (int) $m[1] - 500;
            $corps = ['id' => (int) $m[1], 'parts' => [
                ['id' => $f, 'title' => 'Film ' . $f, 'release_date' => '2020-01-01'],
                ['id' => $f + 1, 'title' => 'Suite', 'release_date' => '2024-01-01'],
                ['id' => $f + 2, 'title' => 'Origines', 'release_date' => '2005-01-01'],
            ]];
        } elseif (preg_match('#^/3/tv/(\d+)$#', $chemin, $m) === 1) {
            $corps = ['id' => (int) $m[1], 'name' => 'Série ' . $m[1], 'first_air_date' => '2019-01-01', 'original_language' => 'en',
                'seasons' => [['season_number' => 0, 'episode_count' => 1], ['season_number' => 1, 'episode_count' => 3], ['season_number' => 2, 'episode_count' => 2]]];
            foreach ($ajouts as $a) {
                if (preg_match('#^season/(\d+)$#', $a, $s) === 1) {
                    $corps[$a] = ['name' => 'Saison ' . $s[1], 'episodes' => array_map(static fn (int $e): array => ['episode_number' => $e, 'name' => 'Épisode ' . $e, 'overview' => 'Résumé.'], range(1, 3))];
                }
            }
        } elseif (preg_match('#^/3/tv/(\d+)/season/(\d+)$#', $chemin, $m) === 1) {
            // Résumés en français : aucune seconde lecture en anglais (couverte par OeuvresTest).
            $corps = ['name' => 'Saison ' . $m[2], 'episodes' => [['episode_number' => 1, 'name' => 'Seul', 'overview' => 'Résumé.']]];
        } else {
            $sortie[$cle] = [404, '{}'];
            continue;
        }
        $sortie[$cle] = [200, json_encode($corps, JSON_THROW_ON_ERROR)];
    }
    return $sortie;
};
Catalogue::$source = new Tmdb('jeton-de-test', '', 'https://api.exemple/3', 'https://img.exemple/t/p', 'fr-FR', 4.0, 3 * 1024 * 1024, $transport);
$chemins = static fn (array $lot): array => array_map(static fn (string $u): string => (string) parse_url($u, PHP_URL_PATH), $lot);
$saga = static fn (int $oeuvreId): array => Db::run('SELECT o.tmdb_id FROM oeuvres_liees l JOIN oeuvres o ON o.id = l.oeuvre_id WHERE l.source_id = ? AND l.sorte = ? ORDER BY l.rang', [$oeuvreId, 'saga'])->fetchAll(PDO::FETCH_COLUMN);

// ---------------------------------------------------------------- série jamais vue : saison jointe
$lots = [];
$serie = Catalogue::serie(88, null, 1);
$ok($serie !== null && count($lots) === 1, 'série jamais vue : un seul appel à TMDB');
$ok(str_contains($lots[0][0] ?? '', 'season%2F1') && str_contains($lots[0][0] ?? '', 'aggregate_credits'), 'saison 1 jointe à la fiche (append_to_response)');
$ok(in_array('Authorization: Bearer jeton-de-test', $entetesVus, true), 'jeton envoyé en en-tête');
$s1 = Catalogue::saison((array) $serie, 1);
$ok($s1 !== null && count($s1['episodes']) === 3 && count($lots) === 1, 'épisodes de la saison 1 servis sans second appel');
$s2 = Catalogue::saison((array) $serie, 2);
$ok($s2 !== null && count($lots) === 2 && $chemins($lots[1]) === ['/3/tv/88/season/2'], 'autre saison : lue à part, comme avant');
$lots = [];
Catalogue::serie(88);
$ok($lots === [], 'série fraîche : aucun appel');

// ---------------------------------------------------------------- film jamais vu, page web : fond tout de suite, saga après l'envoi
Catalogue::$apresEnvoi = true;
$lots = [];
$f = Catalogue::film(77);
$ok($f !== null && count($lots) === 2, 'film jamais vu : deux lots avant la page (fiche, puis candidats du fond)');
$ok($chemins($lots[1] ?? []) === ['/t/p/w300/f0.jpg', '/t/p/w300/f1.jpg', '/t/p/w300/f2.jpg'], 'candidats du fond lus ensemble, en parallèle (fond avec texte écarté)');
if (function_exists('imagecreatetruecolor')) {
    $ok(($f['fond'] ?? null) === '/f1.jpg' && ($f['fonds'] ?? null) === '[]', 'fond le plus lisible choisi à la lecture, choix noté fait');
}
$ok(Catalogue::aFaireApresEnvoi() && $saga((int) $f['id']) === [], 'saga pas encore lue : la page part sans l\'attendre');
Catalogue::finirDifferes();
$ok(count($lots) === 3 && $chemins($lots[2]) === ['/3/collection/577'] && !Catalogue::aFaireApresEnvoi(), 'saga lue après l\'envoi');
$ok($saga((int) $f['id']) === [79, 78], 'saga en base, dans l\'ordre de sortie, sans le film lui-même');

// Fiche relue (7 jours passés) : saga pas relue avant l'envoi, celle en base reste.
Db::run('UPDATE oeuvres SET recupere_le = ? WHERE id = ?', [date('Y-m-d H:i:s', time() - 8 * 86400), $f['id']]);
$lots = [];
Catalogue::film(77);
$ok(count($lots) === 1 && $saga((int) $f['id']) === [79, 78], 'fiche relue : fond déjà choisi gardé sans relire les candidats, saga gardée');
Catalogue::finirDifferes();

// Panne : candidats du fond, puis saga.
$panne['image'] = true;
$panne['collection'] = true;
$f2 = Catalogue::film(90);
$ok($f2 !== null && is_string($f2['fonds']) && $f2['fonds'] !== '[]', 'images de TMDB muettes : fiche servie, choix du fond laissé à la première copie');
Catalogue::finirDifferes();
$ok($saga((int) $f2['id']) === [], 'saga muette après l\'envoi : aucune erreur, fiche intacte');
$panne = ['image' => false, 'collection' => false];

// ---------------------------------------------------------------- ligne de commande : saga lue tout de suite
Catalogue::$apresEnvoi = false;
$lots = [];
$f3 = Catalogue::film(177);
$ok(count($lots) === 3 && !Catalogue::aFaireApresEnvoi() && $saga((int) $f3['id']) === [179, 178], 'tâche planifiée : saga lue avec la fiche');

// ---------------------------------------------------------------- client : chemins d'images refusés sans appel
$lots = [];
$r = Catalogue::source()->images(['/../../etc/passwd', '/f2.jpg'], 'w300');
$ok($r['/../../etc/passwd'] === null && count($lots) === 1 && $chemins($lots[0]) === ['/t/p/w300/f2.jpg'], 'chemin d\'image invalide jamais demandé');
$lots = [];
$ok(Catalogue::source()->image('/f1.jpg', 'w9999') === null && $lots === [], 'taille inconnue : aucun appel');

// ---------------------------------------------------------------- nettoyage
set_error_handler(static fn (): bool => true);
foreach (glob($base . '*') ?: [] as $fichier) {
    unlink($fichier);
}
restore_error_handler();
$it = is_dir($images) ? new RecursiveIteratorIterator(new RecursiveDirectoryIterator($images, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) : [];
foreach ($it as $fichier) {
    $fichier->isDir() ? rmdir($fichier->getPathname()) : unlink($fichier->getPathname());
}
is_dir($images) && rmdir($images);

ob_end_flush();
fwrite(STDOUT, ($echecs === 0 ? 'Tous les cas passent.' : "$echecs cas en échec.") . PHP_EOL);
exit($echecs === 0 ? 0 : 1);
