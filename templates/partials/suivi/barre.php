<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Barre de progression décorative (le texte voisin dit « 12 / 26 épisodes vus ») : SVG dont la largeur est un attribut,
 * la CSP refuse les styles en ligne. suivi.js met data-suivi-barre à jour après une coche.
 * @var int $part 0 à 100 @var string $oeuvre « serie:95396 »
 */
$part = max(0, min(100, (int) $part));
?>
<svg class="barre-suivi" viewBox="0 0 100 1" preserveAspectRatio="none" aria-hidden="true" focusable="false"><rect class="barre-suivi__fond" width="100" height="1"/><rect class="barre-suivi__part" width="<?= $part ?>" height="1" data-suivi-barre="<?= e($oeuvre) ?>"/></svg>
