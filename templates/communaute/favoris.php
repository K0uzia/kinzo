<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Mes favoris /favoris/ (maquette docs/maquettes/favoris.md) : phrase qui résume, puis une seule grille de titres (films,
 * séries et anime mêlés, du plus récent au plus ancien, type et année sous l'affiche, affiches à la taille du profil),
 * filtrée par des liens (Tous, Films, Séries, Anime, Listes : ?type=, vrais liens, page courante marquée), et les listes en
 * favori en cartes de listes. Un ou deux titres : affiches agrandies et centrées. Au-delà de 24 titres : « Tout afficher »
 * (?tout=1). Vide : état centré.
 * @var list<array<string, mixed>> $oeuvres titres du filtre @var array<string, int> $comptes groupe => nombre
 * @var list<array<string, mixed>> $listes listes en favori @var string $type filtre (tous, film, serie, anime)
 * @var string $pseudo @var array<int, int> $nombres @var array<int, list<array<string, mixed>>> $apercus
 * @var array<int, array{vus: int, total: int}> $progressions @var bool $tout
 */
use App\Communaute\Favoris;
use App\Core\View;
use App\Oeuvres\Affiches;
use App\Oeuvres\Catalogue;
use App\Oeuvres\Format;

$total = array_sum($comptes);
$noms = ['film' => ['film', 'films'], 'serie' => ['série', 'séries'], 'anime' => ['anime', 'anime'], 'liste' => ['liste', 'listes'], 'defi' => ['défi', 'défis']];
$parties = [];
foreach ($comptes as $g => $n) {
    $parties[] = $n . ' ' . $noms[$g][$n > 1 ? 1 : 0];
}
$titresTotal = array_sum(array_intersect_key($comptes, array_flip(['film', 'serie', 'anime'])));
$filtres = ['tous' => ['Tous', $total]];
foreach (['film', 'serie', 'anime', 'liste'] as $g) {
    if (($comptes[$g] ?? 0) > 0) {
        $filtres[$g] = [Favoris::GROUPES[$g], $comptes[$g]];
    }
}
$montres = $tout ? $oeuvres : array_slice($oeuvres, 0, 24);
$peu = count($montres) <= 2;
$sizes = $peu ? '14rem' : Affiches::sizesRemplissage(10.5, 1.5);
$coeur = View::capture('communaute/icone', ['nom' => 'coeur', 'plein' => true]);
$adresse = static fn (string $t, bool $tout = false): string => '/favoris/' . (($q = http_build_query(array_filter(['type' => $t !== 'tous' ? $t : null, 'tout' => $tout ? '1' : null]))) !== '' ? '?' . $q : '');
?>
<?php partial('ariane', ['etapes' => [['/', 'Accueil'], ['/favoris/', 'Mes favoris']]]) ?>
<div class="conteneur favoris">
  <header class="listes-perso__tete">
    <h1>Mes favoris</h1>
<?php if ($total > 0): ?>
    <p class="listes-perso__resume"><?= $total ?> <?= $total > 1 ? 'favoris' : 'favori' ?> : <?= e(implode(', ', $parties)) ?>. <?= $total > 1 ? 'Ils se' : 'Il se' ?> montre<?= $total > 1 ? 'nt' : '' ?> sur <a class="lien" href="/@<?= e(rawurlencode($pseudo)) ?>/">ton profil</a>, à qui peut le voir.</p>
<?php endif ?>
  </header>
<?php if ($total === 0): ?>
  <section class="favoris__vide" aria-labelledby="t-vide">
    <span class="favoris__vide-coeur" aria-hidden="true"><?= $coeur ?></span>
    <h2 id="t-vide">Rien de côté pour l'instant</h2>
    <p>Touche le cœur d'une fiche ou d'une liste pour la garder ici.</p>
    <p class="favoris__vide-actions"><a class="bouton" href="/recherche/">Chercher un titre</a><a class="lien-fleche" href="/explorer/">Explorer les listes<?php partial('icone', ['nom' => 'chevron']) ?></a></p>
  </section>
<?php else: ?>
<?php if (count($filtres) > 2): ?>
    <nav class="liste-genre__filtres favoris__filtres" aria-label="Filtrer les favoris">
      <ul>
<?php foreach ($filtres as $cle => [$libelle, $n]): ?>
        <li><a href="<?= e($adresse($cle)) ?>"<?= $cle === $type ? ' aria-current="page"' : '' ?>><?= e($libelle) ?> <span class="liste-genre__nombre"><?= $n ?></span></a></li>
<?php endforeach ?>
      </ul>
    </nav>
<?php endif ?>
<?php if ($oeuvres !== []): ?>
  <section class="favoris__groupe" id="favoris-titres" aria-labelledby="t-favoris-titres">
    <h2 id="t-favoris-titres"<?= $listes === [] || $type !== 'tous' ? ' class="sr"' : '' ?>>Titres en favori</h2>
    <ul class="favoris__affiches<?= $peu ? ' favoris__affiches--peu' : '' ?>">
<?php foreach ($montres as $o):
    $image = Affiches::attributs('oeuvre', (int) $o['oeuvre_id'], ['a185', 'a342', 'a500'], $o['affiche'], $sizes);
    $langue = Catalogue::langueTitre($o['nom'], $o['langue'] ?? null);
    $t = (string) $o['type'];
?>
      <li data-apparition>
        <a class="carte-affiche profil-titre favoris__carte" href="<?= e((string) $o['adresse']) ?>">
          <span class="affiche affiche--<?= e($t) ?> profil-titre__affiche">
<?php if ($image !== null): ?>
            <?= Affiches::differee('<img ' . $image . ' alt="" width="342" height="513" decoding="async">') ?>
<?php else: ?>
            <span class="affiche__titre" aria-hidden="true"><?= e((string) $o['nom']) ?></span>
<?php endif ?>
          </span>
          <span class="profil-titre__texte">
            <span class="carte-affiche__nom"<?= $langue !== null ? ' lang="' . e($langue) . '"' : '' ?>><?= e((string) $o['nom']) ?></span>
            <span class="profil-titre__date"><?= e(Format::type($t)) ?><?= $o['annee'] !== null ? ' · ' . (int) $o['annee'] : '' ?></span>
          </span>
        </a>
      </li>
<?php endforeach ?>
    </ul>
<?php if (count($montres) < count($oeuvres)): ?>
    <p class="listes-perso__tout"><a class="bouton-secondaire" href="<?= e($adresse($type, true)) ?>#favoris-titres">Tout afficher (<?= count($oeuvres) ?> titres)</a></p>
<?php endif ?>
  </section>
<?php endif ?>
<?php if ($listes !== [] && in_array($type, ['tous', 'liste'], true)): ?>
  <section class="favoris__groupe" id="favoris-listes" aria-labelledby="t-favoris-listes">
    <h2 id="t-favoris-listes">Listes en favori</h2>
    <ul class="listes-perso__grille listes-perso__grille--n<?= min(3, count($listes)) ?>">
<?php foreach ($listes as $o): $l = $o['liste']; ?>
      <li<?= count($listes) === 1 ? ' class="listes-perso__vedette"' : '' ?> data-apparition>
<?= View::capture('communaute/carte-liste', ['liste' => $l, 'nombre' => $nombres[$l['id']] ?? 0, 'apercu' => $apercus[$l['id']] ?? [], 'progression' => $progressions[$l['id']] ?? null,
    'auteur' => true, 'moi' => $l['pseudo'] === $pseudo, 'gestion' => false, 'grande' => count($listes) === 1]) ?>
      </li>
<?php endforeach ?>
    </ul>
  </section>
<?php endif ?>
<?php endif ?>
</div>
