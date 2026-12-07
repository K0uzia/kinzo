<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Flèches d'une rangée qui défile (docs/maquettes/fiches.md, point 2), posées dans l'en-tête de sa section. Cachées sans
 * JavaScript (la rangée défile au doigt et à la barre) ; fiche.js les montre quand la rangée déborde, les grise au bout
 * (aria-disabled : le focus reste sur le bouton) et fait avancer la rangée d'une largeur visible.
 * @var string $liste identifiant de la rangée @var string $nom nom de la rangée, pour les noms accessibles
 */
ob_start();
partial('icone', ['nom' => 'chevron']);
$chevron = (string) ob_get_clean();
?>
      <div class="defileur" data-defileur="<?= e($liste) ?>" hidden>
        <button class="defileur__bouton defileur__bouton--precedent" type="button" aria-controls="<?= e($liste) ?>" aria-disabled="true" data-defileur-sens="-1"><?= $chevron ?><span class="sr">Précédents : <?= e($nom) ?></span></button>
        <button class="defileur__bouton" type="button" aria-controls="<?= e($liste) ?>" data-defileur-sens="1"><?= $chevron ?><span class="sr">Suivants : <?= e($nom) ?></span></button>
      </div>
