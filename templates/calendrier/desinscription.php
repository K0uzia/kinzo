<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Désinscription du récap par le lien d'un e-mail (F25) : une question et un seul bouton (le simple chargement ne
 * change rien : les antivirus de messagerie suivent les liens), puis « C'est fait ». Lien périmé ou déjà utilisé : la
 * page dit où changer le choix. Page isolée, centrée.
 * @var string $etat question, fait ou perime @var string $jeton @var bool $connecte
 */
?>
<?php // Visiteur sans session : pas de lien vers le calendrier, réservé aux comptes. ?>
<?php partial('ariane', ['etapes' => $connecte ? [['/', 'Accueil'], ['/calendrier/', 'Calendrier'], ['/calendrier/desinscription/', 'Récap par e-mail']] : [['/', 'Accueil'], ['/calendrier/desinscription/', 'Récap par e-mail']]]) ?>
<section class="conteneur suivi-vide calendrier-desinscription" aria-labelledby="t-desinscription">
  <img class="suivi-vide__logo" src="/assets/kinzo-mark.svg" width="160" height="160" alt="">
<?php if ($etat === 'question'): ?>
  <h1 id="t-desinscription">Ne plus recevoir le récap ?</h1>
  <p class="suivi-vide__texte">Tu ne recevras plus les sorties de la semaine par e-mail. Ton calendrier reste sur Kinzo, et tu peux réactiver le récap quand tu veux.</p>
  <form method="post" action="/calendrier/desinscription/">
    <input type="hidden" name="jeton" value="<?= e($jeton) ?>">
    <button class="bouton" type="submit">Me désinscrire</button>
  </form>
<?php elseif ($etat === 'fait'): ?>
  <h1 id="t-desinscription">C'est fait</h1>
  <p class="suivi-vide__texte">Plus de récap par e-mail. Tes prochains épisodes restent sur ta page Calendrier.</p>
  <a class="lien" href="/calendrier/">Voir mon calendrier</a>
<?php else: ?>
  <h1 id="t-desinscription">Ce lien ne marche plus</h1>
  <p class="suivi-vide__texte">Il a déjà servi ou il est trop ancien. Pour arrêter ou reprendre le récap, <span class="insecable">connecte-toi&nbsp;:</span> le choix est sur ta page Calendrier.</p>
  <a class="lien" href="/calendrier/#recap">Aller au calendrier</a>
<?php endif ?>
</section>
