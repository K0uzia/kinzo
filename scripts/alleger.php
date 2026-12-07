<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

/*
 * Copies servies des feuilles de style et des scripts, sans commentaires (App\Core\Allegement) :
 *   php scripts/alleger.php      refait public/assets/min/css et public/assets/min/js depuis public/assets/css et js
 * Fichiers générés, jamais versionnés ni modifiés à la main ; lancé à la construction du paquet de mise en ligne
 * (docs/livrables/sources/06-procedure-mise-en-ligne.md). En local, asset() refait aussi une copie périmée à la volée.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require dirname(__DIR__) . '/app/bootstrap.php';

$public = ROOT . '/public';
$avant = 0;
$apres = 0;
foreach (App\Core\Allegement::tout($public) as $copie) {
    $source = str_replace(App\Core\Allegement::DOSSIER, '/assets', $copie);
    $avant += strlen(gzencode((string) file_get_contents($public . $source), 6));
    $apres += strlen(gzencode((string) file_get_contents($public . $copie), 6));
}
printf("Copies sans commentaires refaites dans public%s : %.1f Ko compressés au lieu de %.1f Ko (toutes les feuilles et scripts).%s", App\Core\Allegement::DOSSIER, $apres / 1024, $avant / 1024, PHP_EOL);
