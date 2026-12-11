<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Haut commun des pages de l'administration : fil d'Ariane (Accueil › Administration › page), puis la sous-navigation
 * de l'administration (même composant que partials/sous-nav : pastilles, page courante en aplat inversé).
 * View::capture('admin/tete', ['courante' => '/admin/e-mails/', 'titre' => 'E-mails']) ; $nav false : sans sous-navigation
 * (page du code, avant l'entrée).
 * @var string $courante @var string $titre
 */
use App\Admin\Vue;

$etapes = [['/', 'Accueil'], ['/admin/', 'Administration']];
if ($courante !== '/admin/') {
    $etapes[] = [$courante, $titre];
}
partial('ariane', ['etapes' => $etapes]);
if (($nav ?? true) === false) {
    return;
}
?>
<link rel="stylesheet" href="<?= e(asset('/assets/css/profil-onglets.css')) ?>">
<nav class="conteneur sous-nav" aria-label="Administration">
  <ul>
<?php foreach (Vue::PAGES as $href => $libelle): ?>
    <li><a href="<?= e($href) ?>"<?= $href === $courante ? ' aria-current="page"' : '' ?>><?= e($libelle) ?></a></li>
<?php endforeach ?>
  </ul>
</nav>
