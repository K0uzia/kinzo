<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

/*
 * Télécharge la table de correspondance des anime (AnimeAPI, MyAnimeList vers TMDB) et la range dans la base :
 *   php scripts/correspondances-anime.php      (ou make correspondances-anime)
 * La tâche planifiée (scripts/cron.php) le fait aussi une fois par semaine, et un import MyAnimeList le fait à la
 * demande si la table est vide. Échec : l'ancienne table reste, le message est écrit ici et dans le journal.
 * Ce que le script garde du fichier, et pourquoi (ODbL, article 4.6) : en-tête de app/Import/AnimeApi.php.
 * Code de sortie : 0 si la table est à jour, 1 en cas d'échec.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require dirname(__DIR__) . '/app/bootstrap.php';

try {
    $n = App\Import\AnimeApi::telecharger();
    fwrite(STDOUT, 'Table de correspondance des anime à jour : ' . $n . ' anime reliés à TMDB ou TheTVDB.' . PHP_EOL);
    exit(0);
} catch (Throwable $e) {
    fwrite(STDERR, 'Échec : ' . $e->getMessage() . ' (ancienne table gardée).' . PHP_EOL);
    exit(1);
}
