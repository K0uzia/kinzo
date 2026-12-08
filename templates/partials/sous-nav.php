<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Sous-navigation d'un espace (maquettes refonte-parcours/navigation.md, points 5 et 6) : onglets entre le fil d'Ariane
 * et le h1 (l'espace d'abord, puis la page et ses propres filtres), vrais liens, page courante soulignée en ambre (même
 * dessin que les onglets du profil, profil-onglets.css, remontée dans l'en-tête par le gabarit). Espaces : « decouvrir »
 * (Incontournables, Listes des membres, Défis ; centrée comme les titres de ces pages) et « liste » (Ma liste,
 * Calendrier ; alignée à gauche comme leurs titres).
 * partial('sous-nav', ['espace' => 'decouvrir', 'courante' => '/defis/']);
 * @var string $espace @var string $courante adresse de l'onglet courant
 */
$espaces = App\Navigation\Navigation::sousNavigations();
$onglets = $espaces[$espace] ?? null;
if ($onglets === null || count($onglets['liens']) < 2) {
    return;
}
?>
<link rel="stylesheet" href="<?= e(asset('/assets/css/profil-onglets.css')) ?>">
<nav class="conteneur profil-onglets sous-nav<?= $onglets['centree'] ? ' sous-nav--centree' : '' ?>" aria-label="<?= e($onglets['nom']) ?>">
  <ul>
<?php foreach ($onglets['liens'] as $href => $libelle): ?>
    <li><a href="<?= e($href) ?>"<?= $href === $courante ? ' aria-current="page"' : '' ?>><?= e($libelle) ?><?php if ($href === $courante): ?><span class="trait" aria-hidden="true"></span><?php endif ?></a></li>
<?php endforeach ?>
  </ul>
</nav>
