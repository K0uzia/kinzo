<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Onglets de la famille du profil (maquette docs/maquettes/profil.md, « Refonte 2026-12-06 ») : vrais liens, page
 * courante soulignée (aria-current et trait ambre).
 * « Comparer » seulement entre amis (la comparaison répond 404 sinon). Chez soi : Mes stats (la page complète), Mon top,
 * Mes listes, Mes favoris.
 * View::capture('social/profil-onglets', ['pseudo' => $p, 'moi' => false, 'ami' => true, 'courante' => 'stats']);
 * @var string $pseudo @var bool $moi @var bool $ami @var string $courante profil, stats, top, listes, favoris, vs
 */
$adresse = '/@' . $pseudo . '/';
$onglets = ['profil' => [$adresse, $moi ? 'Mon profil' : 'Profil']];
$onglets['stats'] = [$moi ? '/stats/' : $adresse . 'stats/', $moi ? 'Mes stats' : 'Stats'];
$onglets['top'] = [$adresse . 'top/', $moi ? 'Mon top 10' : 'Top 10'];
// Listes perso (F20, V3) : une fois la migration 490 appliquée.
if (App\Communaute\Blocs::actif()) {
    $onglets['listes'] = [$adresse . 'listes/', $moi ? 'Mes listes' : 'Listes'];
    // Favoris du profil (/@pseudo/favoris/, refonte des parcours, question F) : un onglet chez soi comme chez un autre.
    $onglets['favoris'] = [$adresse . 'favoris/', $moi ? 'Mes favoris' : 'Favoris'];
}
// Téléphone, chez soi : libellés courts (« Listes » pour « Mes listes »), la rangée tient sans être coupée.
$courts = ['profil' => 'Profil', 'stats' => 'Stats', 'top' => 'Top 10', 'listes' => 'Listes', 'favoris' => 'Favoris'];
if ($ami && !$moi) {
    $onglets['vs'] = [$adresse . 'vs/', 'Comparer'];
}
?>
<nav class="conteneur profil-onglets" aria-label="<?= $moi ? 'Ton profil' : 'Profil de ' . e($pseudo) ?>">
  <ul>
<?php foreach ($onglets as $cle => [$href, $libelle]): ?>
    <li><a href="<?= e($href) ?>"<?= $cle === $courante ? ' aria-current="page"' : '' ?>><?php if ($moi && isset($courts[$cle])): ?><span class="profil-onglets__long"><?= e($libelle) ?></span><span class="profil-onglets__court"><?= e($courts[$cle]) ?></span><?php else: ?><?= e($libelle) ?><?php endif ?><?php if ($cle === $courante): ?><span class="trait" aria-hidden="true"></span><?php endif ?></a></li>
<?php endforeach ?>
  </ul>
</nav>
