<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Médaille d'un palier (25, 50 ou 100 %), dessin décoratif : le texte voisin dit le palier et s'il est gagné. Ruban et
 * disque, chiffre du palier dans le disque ; gagnée : pleine (couleur du palier) ; à gagner : contour pointillé.
 * @var int $palier @var bool $gagne
 */
$palier = (int) $palier;
?>
<svg class="medaille medaille--<?= $palier ?><?= !empty($gagne) ? ' medaille--gagnee' : '' ?>" width="64" height="76" viewBox="0 0 64 76" aria-hidden="true" focusable="false"><path class="medaille__ruban" d="M18 2 H30 L36 26 L26 30 Z M46 2 H34 L28 26 L38 30 Z"/><circle class="medaille__disque" cx="32" cy="46" r="26"/><circle class="medaille__anneau" cx="32" cy="46" r="20"/><text class="medaille__texte" x="32" y="52" text-anchor="middle" font-size="17" font-weight="800"><?= $palier ?></text></svg>
