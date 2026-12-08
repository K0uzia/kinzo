<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Fenêtre des formulaires d'avis (décision du 2026-12-08 : formulaires de contexte en fenêtre, amélioration
 * progressive) : écrire, modifier ou supprimer son avis, signaler un avis public. Coquille vide, posée une fois par
 * fiche hors des zones relues (zones.js) ; avis-fenetre.js y déplace le contenu d'un volet [data-fenetre-titre] à son
 * ouverture et l'y remet à la fermeture (mêmes nœuds : saisie gardée, identifiants uniques). Fermeture au fond, croix,
 * Tab qui boucle : site.js (commun aux fenêtres) ; Échap : natif. Sans JavaScript, jamais ouverte : les volets se
 * déplient dans la page.
 */
ob_start();
partial('icone', ['nom' => 'fermer']);
$fermer = (string) ob_get_clean();
?>
<dialog class="fenetre fenetre--formulaire" id="fenetre-avis" aria-labelledby="fenetre-avis-titre" data-avis-fenetre>
  <button class="icone-bouton fenetre__fermer" type="button" data-fenetre-fermer aria-label="Fermer"><?= $fermer ?></button>
  <div class="fenetre__corps">
    <h2 class="fenetre__titre" id="fenetre-avis-titre">Ton avis</h2>
    <div class="fenetre__formulaire" data-avis-fenetre-contenu></div>
  </div>
</dialog>
<script src="<?= e(asset('/assets/js/avis-fenetre.js')) ?>" defer></script>
