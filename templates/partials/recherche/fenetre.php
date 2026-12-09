<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Fenêtre de recherche, ouverte par la loupe de l'en-tête (site.js) : barre centrée sous l'en-tête, résultats en vrais
 * liens qui s'affichent pendant la frappe (recherche-fenetre.js, module demandé à l'approche de la loupe ; point d'accès
 * /recherche/resultats.json, mêmes données que la page).
 * Clavier : flèche bas du champ vers le premier résultat, flèches haut et bas entre les résultats, flèche haut du premier
 * vers le champ ; Entrée dans le champ ouvre la page de recherche complète (formulaire GET réel) ; Échap ferme (natif) et
 * le focus revient à la loupe. Sans JavaScript, la loupe est un lien vers /recherche/ et ce dialog ne s'ouvre jamais.
 * Résultat : construit par clonage du modèle (template), textes posés par textContent, jamais de HTML reçu.
 */
ob_start();
partial('icone', ['nom' => 'fermer']);
$fermer = (string) ob_get_clean();
?>
<dialog class="fenetre fenetre--recherche" id="fenetre-recherche" aria-labelledby="fr-titre" data-recherche-fenetre data-recherche-module="<?= e(asset('/assets/js/recherche-fenetre.js')) ?>">
  <form class="fenetre-recherche" action="/recherche/" method="get" role="search">
    <h2 class="sr" id="fr-titre">Rechercher</h2>
    <label class="fenetre-recherche__libelle" for="fr-q">Un film, une série, un anime</label>
    <div class="fenetre-recherche__ligne">
      <?php partial('icone', ['nom' => 'recherche']) ?>
      <input id="fr-q" name="q" type="search" maxlength="100" autocomplete="off" spellcheck="false" enterkeyhint="search" aria-describedby="fr-etat" data-recherche-champ autofocus>
      <button class="icone-bouton" type="button" data-fenetre-fermer aria-label="Fermer la recherche"><?= $fermer ?></button>
    </div>
    <p class="fenetre-recherche__etat" id="fr-etat" role="status" data-recherche-etat>Tape au moins 2 lettres.</p>
    <ul class="fenetre-recherche__liste" aria-label="Résultats" data-recherche-liste hidden></ul>
    <p class="fenetre-recherche__tout"><a class="lien-fleche" href="/recherche/" data-recherche-tout>Tous les résultats, filtres par genre et tri<?php partial('icone', ['nom' => 'chevron']) ?></a></p>
  </form>
  <template data-recherche-modele>
    <li><a class="fenetre-recherche__resultat" href="/"><span class="affiche fenetre-recherche__affiche"><img src="data:," alt="" width="46" height="69" decoding="async" hidden></span><span class="fenetre-recherche__texte"><span class="fenetre-recherche__titre"></span><span class="fenetre-recherche__meta"></span></span></a></li>
  </template>
</dialog>
