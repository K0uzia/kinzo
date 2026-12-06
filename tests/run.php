<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

/**
 * Lance chaque tests/*Test.php dans son propre processus PHP : php tests/run.php
 * Code de sortie 1 si un fichier de test échoue ou si aucun test n'est trouvé.
 */
$fichiers = glob(__DIR__ . '/*Test.php') ?: [];
sort($fichiers);
if ($fichiers === []) {
    fwrite(STDERR, "Aucun test trouvé dans tests/.\n");
    exit(1);
}

$echecs = [];
foreach ($fichiers as $fichier) {
    $nom = basename($fichier);
    fwrite(STDOUT, "== $nom" . PHP_EOL);
    passthru(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($fichier), $code);
    if ($code !== 0) {
        $echecs[] = $nom;
    }
}

$total = count($fichiers);
if ($echecs !== []) {
    fwrite(STDOUT, PHP_EOL . count($echecs) . " fichier(s) de test en échec sur $total : " . implode(', ', $echecs) . PHP_EOL);
    exit(1);
}
fwrite(STDOUT, PHP_EOL . "$total fichier(s) de test, tous verts." . PHP_EOL);
exit(0);
