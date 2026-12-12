<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Haut commun des pages de l'administration : fil d'Ariane (Accueil › Administration › page), puis la sous-navigation
 * de l'administration (même composant que partials/sous-nav : pastilles, page courante en aplat inversé).
 * View::capture('admin/tete', ['courante' => '/admin/e-mails/', 'titre' => 'E-mails']) ; $nav false : sans sous-navigation
 * (page du code, avant l'entrée). $parent ([adresse, nom]) : étape intermédiaire du fil d'Ariane, et entrée de la
 * sous-navigation marquée (aria-current="true") quand la page courante n'y figure pas (fiche d'un compte sous Membres).
 * @var string $courante @var string $titre
 */
use App\Admin\Vue;

$etapes = [['/', 'Accueil'], ['/admin/', 'Administration']];
$parent = isset($parent) && is_array($parent) ? $parent : null;
if ($parent !== null) {
    $etapes[] = $parent;
}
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
    <li><a href="<?= e($href) ?>"<?= $href === $courante ? ' aria-current="page"' : ($parent !== null && $href === $parent[0] ? ' aria-current="true"' : '') ?>><?= e($libelle) ?></a></li>
<?php endforeach ?>
  </ul>
</nav>
