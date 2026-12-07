<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * « Ton binôme de canapé » dans Mes stats (F23) : l'ami avec qui tu as passé le plus de temps devant l'écran sur la
 * période, puis les deux suivants. Sans « vu avec » sur la période : une phrase qui dit comment le remplir.
 * @var list<array{pseudo: string, avatar: string, minutes: int, titres: int, profil: bool}> $binomes @var string $periode
 */
use App\Suivi\Stats;

$premier = $binomes[0] ?? null;
$titres = static fn (int $n): string => $n . ($n > 1 ? ' titres' : ' titre');
?>
  <section class="p10-bloc mes-stats__bloc binome" aria-labelledby="t-binome">
    <div class="titre-ligne">
      <h2 id="t-binome">Ton binôme de canapé</h2>
      <a class="lien-fleche" href="/amis/">Tes amis<?php partial('icone', ['nom' => 'chevron']) ?></a>
    </div>
<?php if ($premier !== null): ?>
    <p class="p10-sous binome__aide">D'après tes « Vu avec » : le temps passé sur les titres regardés avec chaque ami.</p>
<?php endif ?>
<?php if ($premier === null): ?>
    <p class="p10-sous">Sur la fiche d'un titre de ta liste, indique « Vu avec » tes amis : celui avec qui tu passes le plus de temps devant l'écran apparaîtra ici.</p>
<?php else: ?>
    <div class="binome__rangee">
    <div class="binome__carte">
      <span class="avatar binome__avatar"><?php partial('avatar', ['avatar' => $premier['avatar']]) ?></span>
      <p class="binome__texte"><?php if ($premier['profil']): ?><a class="binome__pseudo" href="/@<?= e($premier['pseudo']) ?>/"><?= e($premier['pseudo']) ?></a><?php else: ?><span class="binome__pseudo"><?= e($premier['pseudo']) ?></span><?php endif ?><span><span class="chiffre binome__heures"><?= e(Stats::heures($premier['minutes'])) ?></span> devant l'écran ensemble, <span class="insecable">sur <?= e($titres($premier['titres'])) ?></span></span></p>
    </div>
<?php if (count($binomes) > 1): ?>
    <ol class="binome__suivants">
<?php foreach (array_slice($binomes, 1) as $b): ?>
      <li class="binome__suivant"><span class="avatar binome__petit"><?php partial('avatar', ['avatar' => $b['avatar']]) ?></span><span class="binome__suivant-texte"><?php if ($b['profil']): ?><a class="binome__nom" href="/@<?= e($b['pseudo']) ?>/"><?= e($b['pseudo']) ?></a><?php else: ?><strong class="binome__nom"><?= e($b['pseudo']) ?></strong><?php endif ?><span class="p10-sous"><?= e(Stats::heures($b['minutes'])) ?> ensemble, <?= e($titres($b['titres'])) ?></span></span></li>
<?php endforeach ?>
    </ol>
<?php else: ?>
    <p class="binome__seul p10-sous">Marque « Vu avec » sur d'autres titres : tes autres amis de canapé apparaîtront ici.</p>
<?php endif ?>
    </div>
<?php endif ?>
  </section>
