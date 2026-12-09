<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

/*
 * Passe sans date les coches en lot déjà faites d'un membre (décision du 2026-12-09) : les visionnages écrits à la même
 * seconde, au moins SEUIL épisodes d'un même titre (« Tout vu », saison entière, avant la question « Vu quand ? »). Ils
 * restent dans les totaux, ils sortent des périodes (7 derniers jours, mois, année, défis, récap).
 *   php scripts/sans-date.php <pseudo> [--seuil=10] [--base=chemin.sqlite] [--appliquer]
 * Sans --appliquer : essai, la liste de ce qui changerait, rien n'est écrit. --base : une autre base SQLite que celle du
 * site (une copie, pour essayer). Jamais touchés : les visionnages déjà sans date, les films, et ceux datés à midi
 * (jour choisi par « Vu un autre jour ? » ou date d'un export, pas l'heure de la coche).
 * Code de sortie : 0 si tout s'est bien passé, 1 sinon.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$pseudo = null;
$seuil = 10;
$appliquer = false;
$base = null;
foreach (array_slice($argv, 1) as $arg) {
    if ($arg === '--appliquer') {
        $appliquer = true;
    } elseif (str_starts_with($arg, '--seuil=')) {
        $valeur = substr($arg, 8);
        if (preg_match('/^[1-9][0-9]{0,4}$/', $valeur) !== 1 || (int) $valeur < 2) {
            fwrite(STDERR, 'Seuil invalide : un nombre entier, 2 au moins.' . PHP_EOL);
            exit(1);
        }
        $seuil = (int) $valeur;
    } elseif (str_starts_with($arg, '--base=')) {
        $base = substr($arg, 7);
        if ($base === '' || !is_file($base)) {
            fwrite(STDERR, 'Base introuvable : ' . $base . PHP_EOL);
            exit(1);
        }
    } elseif ($pseudo === null && !str_starts_with($arg, '--')) {
        $pseudo = $arg;
    } else {
        fwrite(STDERR, 'Argument inconnu : ' . $arg . PHP_EOL);
        exit(1);
    }
}
if ($pseudo === null) {
    fwrite(STDERR, 'Usage : php scripts/sans-date.php <pseudo> [--seuil=10] [--base=chemin.sqlite] [--appliquer]' . PHP_EOL);
    exit(1);
}
if ($base !== null) {
    $_ENV['DB_DSN'] = 'sqlite:' . $base;
}

require dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\Db;
use App\Suivi\Durees;

$dsn = (string) (require ROOT . '/config/database.php')['dsn'];
fwrite(STDOUT, 'Base : ' . (str_starts_with($dsn, 'sqlite:') ? substr($dsn, 7) : 'celle du fichier .env (DB_DSN)') . PHP_EOL);
if (!Durees::marquesSansDate()) {
    fwrite(STDERR, 'La migration 560 n\'est pas appliquée sur cette base : lance d\'abord php scripts/migrate.php.' . PHP_EOL);
    exit(1);
}
$membre = Db::run('SELECT id FROM membres WHERE pseudo = ?', [$pseudo])->fetchColumn();
if ($membre === false) {
    fwrite(STDERR, 'Aucun membre « ' . $pseudo . ' ».' . PHP_EOL);
    exit(1);
}
$lots = Db::run('SELECT v.media, v.tmdb_id, v.vu_le, COUNT(*) AS n, o.titre FROM visionnages v LEFT JOIN oeuvres o ON o.media = v.media AND o.tmdb_id = v.tmdb_id'
    . " WHERE v.membre_id = ? AND v.date_inconnue = 0 AND v.media = 'serie' AND v.episode IS NOT NULL AND v.vu_le NOT LIKE ?"
    // Seuil écrit en entier dans la requête : lié en texte, SQLite compare un nombre et un texte et la condition est toujours fausse.
    . ' GROUP BY v.media, v.tmdb_id, v.vu_le, o.titre HAVING COUNT(*) >= ' . (int) $seuil . ' ORDER BY v.vu_le, v.tmdb_id', [(int) $membre, '% 12:00:00'])->fetchAll();
if ($lots === []) {
    fwrite(STDOUT, 'Aucune coche en lot d\'au moins ' . $seuil . ' épisodes d\'un même titre à la même seconde : rien à changer.' . PHP_EOL);
    exit(0);
}
$total = 0;
fwrite(STDOUT, ($appliquer ? 'Passés sans date' : 'Passeraient sans date') . ' (au moins ' . $seuil . ' épisodes d\'un même titre à la même seconde) :' . PHP_EOL);
foreach ($lots as $l) {
    $total += (int) $l['n'];
    fwrite(STDOUT, sprintf('  %s (série %d) : %d épisodes cochés le %s', is_string($l['titre']) ? $l['titre'] : 'titre absent du cache', (int) $l['tmdb_id'], (int) $l['n'], (string) $l['vu_le']) . PHP_EOL);
}
if (!$appliquer) {
    fwrite(STDOUT, 'Essai : ' . $total . ' visionnages, rien n\'est écrit. Copie la base avant d\'écrire (par exemple cp data/dev.sqlite data/dev-avant-sans-date.sqlite),'
        . ' puis relance avec --appliquer.' . PHP_EOL);
    exit(0);
}
$n = Db::transaction(static function () use ($lots, $membre): int {
    $n = 0;
    foreach ($lots as $l) {
        $n += Db::run("UPDATE visionnages SET date_inconnue = 1 WHERE membre_id = ? AND media = ? AND tmdb_id = ? AND vu_le = ? AND date_inconnue = 0 AND episode IS NOT NULL",
            [(int) $membre, $l['media'], (int) $l['tmdb_id'], $l['vu_le']])->rowCount();
    }
    return $n;
});
fwrite(STDOUT, $n . ' visionnages passés sans date : comptés dans les totaux, plus dans les périodes.' . PHP_EOL);
exit(0);
