<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

/**
 * Bouton « Vu » et sa phrase gardent leur contraste pendant leurs animations : php tests/ContrasteAnimationsTest.php
 * Entrée du panneau « Ton suivi » des fiches, coche du bouton et phrase du geste animées par transform ou échelle
 * seulement, jamais par une opacité partielle (texte mesuré à 1,01:1 au début de l'entrée du panneau, à 1,55:1 au début
 * de celle de la phrase). Mesure image par image : axe-core pendant l'animation, à 390 px, thèmes Salle et Jour.
 */
$css = dirname(__DIR__) . '/public/assets/css/';

$echecs = 0;
$verifier = static function (bool $ok, string $cas) use (&$echecs): void {
    echo ($ok ? 'ok    ' : 'ÉCHEC ') . $cas . PHP_EOL;
    $echecs += $ok ? 0 : 1;
};

/** Corps d'une règle @keyframes (accolades équilibrées), null si elle manque. */
$keyframes = static function (string $texte, string $nom): ?string {
    if (preg_match('/@keyframes\s+' . preg_quote($nom, '/') . '\s*\{/', $texte, $m, PREG_OFFSET_CAPTURE) !== 1) {
        return null;
    }
    $debut = $m[0][1] + strlen($m[0][0]);
    $niveau = 1;
    for ($i = $debut, $n = strlen($texte); $i < $n; $i++) {
        $niveau += $texte[$i] === '{' ? 1 : ($texte[$i] === '}' ? -1 : 0);
        if ($niveau === 0) {
            return substr($texte, $debut, $i - $debut);
        }
    }
    return null;
};

foreach ([['oeuvres.css', 'fiche-panneau', 'entrée du panneau « Ton suivi » (boutons Vu et statuts)'], ['site.css', 'geste-icone', 'coche du bouton Vu au geste'], ['site.css', 'geste-entre', 'phrase « Vu. Annuler » au geste']] as [$fichier, $nom, $role]) {
    $corps = $keyframes((string) file_get_contents($css . $fichier), $nom);
    $verifier($corps !== null && !str_contains($corps, 'opacity'), "$fichier : @keyframes $nom sans opacité ($role)");
}

echo $echecs === 0 ? "Tout est bon.\n" : "$echecs échec(s).\n";
exit($echecs === 0 ? 0 : 1);
