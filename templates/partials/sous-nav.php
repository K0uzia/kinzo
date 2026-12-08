<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Sous-navigation d'un espace (maquettes refonte-parcours/navigation.md, points 5 et 6) : onglets sous le h1, vrais liens,
 * page courante soulignée en ambre (même dessin que les onglets du profil, profil-onglets.css, remontée dans l'en-tête
 * par le gabarit). Espaces : « decouvrir » (Incontournables, Listes des membres, Défis) et « liste » (Ma liste, Calendrier).
 * partial('sous-nav', ['espace' => 'decouvrir', 'courante' => '/defis/']);
 * @var string $espace @var string $courante adresse de l'onglet courant
 * Facultatif : bool $dans (posée dans un bloc déjà en .conteneur : pas de second conteneur).
 */
$espaces = App\Navigation\Navigation::sousNavigations();
$onglets = $espaces[$espace] ?? null;
if ($onglets === null || count($onglets['liens']) < 2) {
    return;
}
?>
<link rel="stylesheet" href="<?= e(asset('/assets/css/profil-onglets.css')) ?>">
<nav class="<?= !empty($dans) ? '' : 'conteneur ' ?>profil-onglets sous-nav" aria-label="<?= e($onglets['nom']) ?>">
  <ul>
<?php foreach ($onglets['liens'] as $href => $libelle): ?>
    <li><a href="<?= e($href) ?>"<?= $href === $courante ? ' aria-current="page"' : '' ?>><?= e($libelle) ?><?php if ($href === $courante): ?><span class="trait" aria-hidden="true"></span><?php endif ?></a></li>
<?php endforeach ?>
  </ul>
</nav>
