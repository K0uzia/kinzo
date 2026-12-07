<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Explorer /explorer/ (maquette docs/maquettes/explorer.md) : listes publiques des membres, classées par score ou par
 * date (deux onglets en vrais liens), 24 par page, « Listes suivantes » et « Listes précédentes » en vrais liens. La
 * première carte de la première page en vedette (en largeur), les suivantes en grille régulière. Vide : état centré.
 * @var list<array<string, mixed>> $listes @var string $pseudo @var int $total @var string $tri @var int $page @var int $pages @var int $moi
 * @var array<int, list<array<string, mixed>>> $apercus @var array<int, array{vus: int, total: int}> $progressions
 */
use App\Communaute\CommunauteController as C;
use App\Core\View;

$n = count($listes);
?>
<?php partial('ariane', ['etapes' => [['/', 'Accueil'], ['/explorer/', 'Explorer']]]) ?>
<div class="conteneur explorer">
  <header class="listes-perso__tete">
    <h1>Explorer</h1>
    <p class="listes-perso__resume">Les listes publiques des membres de Kinzo. Vote pour celles qui te plaisent, signale ce qui n'a rien à faire ici.</p>
    <p class="explorer__conditions"><a class="lien" href="/mentions/#publier">Conditions de publication</a></p>
  </header>
<?php if ($total === 0): ?>
  <section class="favoris__vide" aria-labelledby="t-vide">
    <h2 id="t-vide">Aucune liste publique pour l'instant</h2>
    <p>Rends une de tes listes publique pour ouvrir le bal : elle arrivera ici.</p>
    <p class="favoris__vide-actions"><a class="bouton" href="/@<?= e(rawurlencode($pseudo)) ?>/listes/">Mes listes</a></p>
  </section>
<?php else: ?>
  <nav class="liste-genre__filtres explorer__tris" aria-label="Classer les listes">
    <ul>
<?php foreach (C::TRIS as $cle => $libelle): ?>
      <li><a href="<?= e(C::adresse($cle)) ?>"<?= $cle === $tri ? ' aria-current="page"' : '' ?>><?= e($libelle) ?></a></li>
<?php endforeach ?>
    </ul>
  </nav>
  <p class="explorer__synthese"><?= $total ?> <?= $total > 1 ? 'listes publiques' : 'liste publique' ?><?= $pages > 1 ? ', page ' . $page . ' sur ' . $pages : '' ?>.</p>
  <ul class="listes-perso__grille listes-perso__grille--n<?= min(3, $page === 1 ? $n - 1 : $n) ?>">
<?php foreach ($listes as $i => $l): ?>
    <li<?= $i === 0 && $page === 1 ? ' class="listes-perso__vedette"' : '' ?> data-apparition>
<?= View::capture('communaute/carte-liste', ['liste' => $l, 'nombre' => (int) $l['nb'], 'apercu' => $apercus[$l['id']] ?? [], 'progression' => $progressions[$l['id']] ?? null, 'sur' => $tri === 'recentes' ? 'La plus récente' : 'En tête du classement',
    'score' => (int) $l['score'], 'scoreZero' => true, 'auteur' => true, 'moi' => $l['membre_id'] === $moi, 'gestion' => false, 'grande' => $i === 0 && $page === 1, 'titre' => 'h2']) ?>
    </li>
<?php endforeach ?>
  </ul>
<?php if ($pages > 1): ?>
  <nav class="explorer__pages" aria-label="Pages d'Explorer">
<?php if ($page > 1): ?>
    <a class="bouton-secondaire" href="<?= e(C::adresse($tri, $page - 1)) ?>" rel="prev">Listes précédentes</a>
<?php endif ?>
    <ul class="explorer__numeros">
<?php for ($k = 1; $k <= $pages; $k++): ?>
      <li><a href="<?= e(C::adresse($tri, $k)) ?>"<?= $k === $page ? ' aria-current="page"' : '' ?>><span class="sr">Page </span><?= $k ?></a></li>
<?php endfor ?>
    </ul>
<?php if ($page < $pages): ?>
    <a class="bouton-secondaire" href="<?= e(C::adresse($tri, $page + 1)) ?>" rel="next">Listes suivantes</a>
<?php endif ?>
  </nav>
<?php endif ?>
<?php endif ?>
</div>
