<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Fenêtre des formulaires de contexte (décision du 2026-12-08 : formulaires de contexte en fenêtre, amélioration
 * progressive) : avis (écrire, modifier, supprimer, signaler), liste perso et défi (créer, modifier, supprimer, signaler,
 * ajouter des titres), fiche (ajouter à une liste perso). Coquille vide, posée une fois par le gabarit (layout.php) sur
 * toute page d'un membre qui porte un volet [data-fenetre-titre], hors des zones relues (zones.js) ; avis-fenetre.js y
 * déplace le contenu du volet à son ouverture et l'y remet à la fermeture (mêmes nœuds : saisie gardée, identifiants
 * uniques). Annonce : phrase lue après une relecture dans la fenêtre (recherche, ajout), la page derrière étant inerte.
 * Fermeture au fond, croix, Tab qui boucle : site.js (commun aux fenêtres) ; Échap : natif. Sans JavaScript, jamais
 * ouverte : les volets se déplient dans la page.
 * avis-fenetre.js (module, data-avis-fenetre-script) n'est demandé qu'à la première ouverture d'un volet, par site.js
 * (survol ou focus d'un déclencheur : demandé d'avance) ; il ne pèse pas sur le chargement de la page.
 */
ob_start();
partial('icone', ['nom' => 'fermer']);
$fermer = (string) ob_get_clean();
?>
<dialog class="fenetre fenetre--formulaire" id="fenetre-avis" aria-labelledby="fenetre-avis-titre" data-avis-fenetre-script="<?= e(asset('/assets/js/avis-fenetre.js')) ?>" data-avis-fenetre>
  <button class="icone-bouton fenetre__fermer" type="button" data-fenetre-fermer aria-label="Fermer"><?= $fermer ?></button>
  <div class="fenetre__corps">
    <h2 class="fenetre__titre" id="fenetre-avis-titre">Ton avis</h2>
    <div class="fenetre__formulaire" data-avis-fenetre-contenu></div>
    <p class="sr" role="status" data-avis-fenetre-annonce></p>
  </div>
</dialog>
