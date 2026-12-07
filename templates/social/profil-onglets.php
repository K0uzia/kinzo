<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Onglets de la famille du profil (maquette docs/maquettes/profil.md, « Refonte 2026-12-06 ») : vrais liens, page
 * courante soulignée (aria-current et trait ambre).
 * « Comparer » seulement entre amis (la comparaison répond 404 sinon). Chez soi : Mes stats (la page complète) et Mon top.
 * View::capture('social/profil-onglets', ['pseudo' => $p, 'moi' => false, 'ami' => true, 'courante' => 'stats']);
 * @var string $pseudo @var bool $moi @var bool $ami @var string $courante profil, stats, top, vs
 */
$adresse = '/@' . $pseudo . '/';
$onglets = ['profil' => [$adresse, $moi ? 'Mon profil' : 'Profil']];
$onglets['stats'] = [$moi ? '/stats/' : $adresse . 'stats/', $moi ? 'Mes stats' : 'Stats'];
$onglets['top'] = [$adresse . 'top/', $moi ? 'Mon top 10' : 'Top 10'];
if ($ami && !$moi) {
    $onglets['vs'] = [$adresse . 'vs/', 'Comparer'];
}
?>
<nav class="conteneur profil-onglets" aria-label="<?= $moi ? 'Ton profil' : 'Profil de ' . e($pseudo) ?>">
  <ul>
<?php foreach ($onglets as $cle => [$href, $libelle]): ?>
    <li><a href="<?= e($href) ?>"<?= $cle === $courante ? ' aria-current="page"' : '' ?>><?= e($libelle) ?><?php if ($cle === $courante): ?><span class="trait" aria-hidden="true"></span><?php endif ?></a></li>
<?php endforeach ?>
  </ul>
</nav>
