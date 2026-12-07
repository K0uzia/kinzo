<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Barre de progression d'une liste, décorative (le texte voisin dit « 34 / 100 vus ») : SVG dont la largeur est un
 * attribut (la CSP refuse les styles en ligne) ; grande barre : paliers à 25, 50 et 100 % marqués d'un point, plein une fois atteint.
 * listes.js met à jour data-listes-barre et les paliers après une coche sans rechargement.
 * @var int $vus @var int $total Facultatif : bool $grande (en-tête de la page d'une liste)
 */
use App\Listes\Listes;

$p = Listes::palier((int) $vus, (int) $total);
// Au moins 2 % dessinés dès le premier titre vu : un trait d'un pixel ne se verrait pas.
$largeur = $vus > 0 ? max(2, $p['part']) : 0;
?>
<div class="listes-barre<?= !empty($grande) ? ' listes-barre--grande' : '' ?>" aria-hidden="true">
  <svg class="listes-barre__svg" viewBox="0 0 100 1" preserveAspectRatio="none" focusable="false"><rect class="listes-barre__fond" width="100" height="1"/><rect class="listes-barre__part" width="<?= $largeur ?>" height="1"<?= !empty($grande) ? ' data-listes-barre' : '' ?>/></svg>
<?php // Paliers seulement sur la grande barre, que la phrase « Prochain palier » explique. ?>
<?php foreach (!empty($grande) ? Listes::PALIERS : [] as $palier): ?>
  <span class="listes-barre__palier listes-barre__palier--<?= $palier ?><?= $p['part'] >= $palier ? ' listes-barre__palier--atteint' : '' ?>"<?= !empty($grande) ? ' data-listes-palier="' . $palier . '"' : '' ?>></span>
<?php endforeach ?>
</div>
