<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Icônes du contenu des membres, même dessin que partials/icone (traits de 2,2, bouts ronds), décoratives : le nom
 * accessible est porté par le contrôle. Cœur plein : tracé rempli de la couleur du texte.
 * View::capture('communaute/icone', ['nom' => 'coeur', 'plein' => true]);
 * @var string $nom coeur, haut, bas, drapeau, ajout, globe, amis, rangement
 */
$traces = [
    'coeur' => 'M12 20.2 L4.6 12.9 a4.6 4.6 0 0 1 6.5-6.5 L12 7.3 l0.9-0.9 a4.6 4.6 0 0 1 6.5 6.5 Z',
    'haut' => 'M12 5 L19 13 H15 V19 H9 V13 H5 Z',
    'bas' => 'M12 19 L5 11 H9 V5 H15 V11 H19 Z',
    'drapeau' => 'M6 21 V4 M6 4 H17 L14.5 8 L17 12 H6',
    'ajout' => 'M12 5 V19 M5 12 H19',
    'globe' => 'M12 3.5a8.5 8.5 0 1 0 0 17a8.5 8.5 0 1 0 0-17z M3.5 12 H20.5 M12 3.5 c-3 3.2-3 13.8 0 17 M12 3.5 c3 3.2 3 13.8 0 17',
    'amis' => 'M9 11a3.5 3.5 0 1 0 0-7a3.5 3.5 0 1 0 0 7z M2.5 20 c0.6-3.6 3.2-5.5 6.5-5.5 s5.9 1.9 6.5 5.5 M16 4.3 a3.4 3.4 0 0 1 0 6.4 M18 14.8 c2 0.7 3.2 2.5 3.5 5.2',
    'rangement' => 'M8 5 L5 8 M8 5 L11 8 M8 5 V19 M16 19 L13 16 M16 19 L19 16 M16 19 V5',
];
$plein = !empty($plein);
?>
<svg class="ico" width="1.25em" height="1.25em" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="<?= e($traces[$nom]) ?>" fill="<?= $plein ? 'currentColor' : 'none' ?>" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg>
