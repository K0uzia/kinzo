<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Menu déroulant à liens réels, repris de la brique composants/menu-deroulant de la boîte à outils Kouzia : details et
 * summary, valeur courante dans le bouton, vrais liens avec aria-current. Sans JavaScript : details natif, un lien
 * recharge la page. Avec : site.js (details[data-menu]) le ferme par Échap (focus rendu au bouton) et par un clic à côté,
 * et en ferme un autre ouvert ; la page qui l'utilise le ferme quand la tabulation en sort (recherche.js).
 * Le panneau s'ouvre toujours sous le bouton (un select natif s'ouvre du côté où il reste le plus de place, souvent vers
 * le haut pour une longue liste), à la largeur du bouton (jamais hors de l'écran), hauteur bornée et défilement interne.
 * partial('menu-deroulant', [
 *     'nom' => 'genre', 'label' => 'Genre', 'navLabel' => 'Genres', 'grille' => false, 'chevron' => $svg,
 *     'items' => [['url' => '/recherche/?genre=comedie', 'label' => 'Comédie', 'current' => true, 'data' => ['valeur' => 'comedie']], ...],
 * ]);
 * nom : data-filtre du details (repère du script). grille : choix courts en grille (initiales), 'large' => true sur un
 * choix qui prend toute la rangée. hidden : choix présent mais masqué (le script le montre). data : attributs data-*.
 * @var string $nom @var string $label @var string $navLabel @var string $chevron icône SVG décorative (aria-hidden)
 * @var bool|null $grille
 * @var list<array{url: string, label: string, current?: bool, hidden?: bool, large?: bool, data?: array<string, string|int>}> $items
 */
$courant = null;
foreach ($items as $item) {
    if (!empty($item['current'])) {
        $courant = $item;
    }
}
?>
<details class="menu-deroulant<?= !empty($grille) ? ' menu-deroulant--grille' : '' ?>" data-menu data-filtre="<?= e($nom) ?>">
  <summary class="menu-deroulant-bouton"><span class="sr"><?= e($label) ?> : </span><span class="menu-deroulant-valeur" data-menu-valeur><?= e($courant['label'] ?? ($items[0]['label'] ?? '')) ?></span><?= $chevron ?></summary>
  <nav class="menu-deroulant-liste" aria-label="<?= e($navLabel) ?>">
<?php foreach ($items as $item): ?>
    <a href="<?= e($item['url']) ?>"<?php foreach ($item['data'] ?? [] as $cle => $valeur): ?> data-<?= e((string) $cle) ?>="<?= e((string) $valeur) ?>"<?php endforeach ?><?= !empty($item['large']) ? ' data-large' : '' ?><?= !empty($item['current']) ? ' aria-current="page"' : '' ?><?= !empty($item['hidden']) ? ' hidden' : '' ?>><?= e($item['label']) ?></a>
<?php endforeach ?>
  </nav>
</details>
