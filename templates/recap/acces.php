<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Accès au Wrapped (récap annuel) depuis Mes stats (App\Recap\Blocs::acces) : en décembre, une contremarque compacte (le talon du
 * billet du haut, même perforation) avec un lien-bouton secondaire ; le billet reste le point focal. Sinon, les années
 * passées en une ligne.
 * @var ?int $une année en cours ouverte @var list<int> $passees
 */
?>
<?php if ($une !== null): ?>
  <section class="stats-recap" aria-labelledby="t-recap">
    <div class="stats-recap__texte">
      <h2 class="stats-recap__titre" id="t-recap">Ton Wrapped <?= $une ?> est prêt</h2>
      <p class="stats-recap__phrase">Ton année écran par écran, et une image à garder.</p>
    </div>
    <div class="stats-recap__actions">
      <a class="bouton-secondaire stats-recap__lien" href="<?= e(App\Recap\Recap::adresse($une)) ?>">Voir mon Wrapped <?= $une ?></a>
<?php foreach ($passees as $a): ?>
      <a class="lien stats-recap__passees-lien" href="<?= e(App\Recap\Recap::adresse($a)) ?>">Wrapped <?= $a ?></a>
<?php endforeach ?>
    </div>
  </section>
<?php else: ?>
  <p class="stats-recap__passees">Tes Wrapped : <?php foreach ($passees as $i => $a): ?><?= $i > 0 ? ', ' : '' ?><a class="lien" href="<?= e(App\Recap\Recap::adresse($a)) ?>"><?= $a ?></a><?php endforeach ?>.</p>
<?php endif ?>
