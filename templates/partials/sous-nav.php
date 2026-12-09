<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Sous-navigation d'un espace (maquettes refonte-parcours/navigation.md, points 5 et 6) : onglets entre le fil d'Ariane
 * et le h1 (l'espace d'abord, puis la page et ses propres filtres), vrais liens en pastilles, page courante en aplat inversé :
 * un dessin à elle, distinct des onglets soulignés des filtres (profil-onglets.css, remontée dans l'en-tête par le gabarit). Espaces : « decouvrir »
 * (Incontournables, Listes des membres, Défis ; centrée comme les titres de ces pages) et « liste » (Ma liste,
 * Calendrier ; alignée à gauche comme leurs titres ; Ce soir en plus avec la barre du bas, décision du 2026-12-09).
 * Onglets « telephone » (App\Navigation\Navigation::sousNavigations) : montrés seulement avec la barre du bas (site.css),
 * l'en-tête du grand écran a déjà leur entrée. Facultatif : bool $telephone (toute la sous-navigation seulement avec la
 * barre du bas : Ce soir), bool $centree (aligne la sous-navigation sur un titre centré).
 * partial('sous-nav', ['espace' => 'decouvrir', 'courante' => '/defis/']);
 * @var string $espace @var string $courante adresse de l'onglet courant
 */
$espaces = App\Navigation\Navigation::sousNavigations();
$onglets = $espaces[$espace] ?? null;
if ($onglets === null || count($onglets['liens']) < 2) {
    return;
}
$centree = isset($centree) ? (bool) $centree : $onglets['centree'];
$classes = 'conteneur sous-nav' . ($centree ? ' sous-nav--centree' : '') . (!empty($telephone) ? ' sous-nav--telephone' : '');
?>
<link rel="stylesheet" href="<?= e(asset('/assets/css/profil-onglets.css')) ?>">
<nav class="<?= $classes ?>" aria-label="<?= e($onglets['nom']) ?>">
  <ul>
<?php foreach ($onglets['liens'] as $href => $libelle): ?>
    <li<?= in_array($href, $onglets['telephone'], true) ? ' class="sous-nav__telephone"' : '' ?>><a href="<?= e($href) ?>"<?= $href === $courante ? ' aria-current="page"' : '' ?>><?= e($libelle) ?></a></li>
<?php endforeach ?>
  </ul>
</nav>
