<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Plan du site (App\Legal\LegalController::plan) : les pages qu'on peut ouvrir, groupées ; visiteur ou membre connecté.
 * @var string $page_titre @var list<array{0: string, 1: list<array{0: string, 1: string}>}> $groupes @var bool $membre
 */
$chemin = current_path();
?>
<?php partial('ariane', ['etapes' => [['/', 'Accueil'], ['/plan-du-site/', $page_titre]]]) ?>
<article class="legal plan conteneur">
  <h1><?= e($page_titre) ?></h1>
  <p class="legal__intro"><?= $membre ? 'Toutes tes pages, rangées par usage.' : 'Toutes les pages de Kinzo ouvertes sans compte, et de quoi en créer un.' ?></p>
  <div class="plan__groupes">
<?php foreach ($groupes as $i => [$titre, $liens]): ?>
    <section aria-labelledby="plan-<?= $i ?>">
      <h2 id="plan-<?= $i ?>"><?= e($titre) ?></h2>
      <ul class="legal__liste">
<?php foreach ($liens as [$href, $libelle]): ?>
        <li><a href="<?= e($href) ?>"<?= $href === $chemin ? ' aria-current="page"' : '' ?>><?= e($libelle) ?></a></li>
<?php endforeach ?>
      </ul>
    </section>
<?php endforeach ?>
  </div>
  <p class="plan__note">Les fiches des films, séries et anime, et leurs saisons, s'ouvrent depuis la <a href="/recherche/">recherche</a><?= $membre ? ' ; la comparaison avec un ami et ses listes, depuis la page <a href="/amis/">Amis</a>' : '' ?>.</p>
</article>
