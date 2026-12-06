<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Saison précédente et suivante (brique sections/navigation-fiches, sans vignette) ; rien sans voisine.
 * @var ?array{url: string, titre: string} $precedent @var ?array{url: string, titre: string} $suivant @var string $nom
 */
if ($precedent === null && $suivant === null) {
    return;
}
?>
<nav class="conteneur navigation-fiches" aria-label="<?= e($nom) ?>">
  <ul class="navigation-fiches__liste">
<?php if ($precedent !== null): ?>
    <li class="navigation-fiches__element navigation-fiches__element--precedent"><a class="navigation-fiches__carte" href="<?= e($precedent['url']) ?>" rel="prev"><svg class="navigation-fiches__fleche" viewBox="0 0 16 16" width="1.25em" height="1.25em" aria-hidden="true" focusable="false"><path d="M10 3.5 5.5 8l4.5 4.5" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></svg><span class="navigation-fiches__texte"><span class="navigation-fiches__sens">Précédente</span><span class="navigation-fiches__titre"><?= e($precedent['titre']) ?></span></span></a></li>
<?php endif ?>
<?php if ($suivant !== null): ?>
    <li class="navigation-fiches__element navigation-fiches__element--suivant"><a class="navigation-fiches__carte" href="<?= e($suivant['url']) ?>" rel="next"><span class="navigation-fiches__texte"><span class="navigation-fiches__sens">Suivante</span><span class="navigation-fiches__titre"><?= e($suivant['titre']) ?></span></span><svg class="navigation-fiches__fleche" viewBox="0 0 16 16" width="1.25em" height="1.25em" aria-hidden="true" focusable="false"><path d="M6 3.5 10.5 8 6 12.5" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></svg></a></li>
<?php endif ?>
  </ul>
</nav>
