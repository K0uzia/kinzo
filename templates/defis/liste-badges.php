<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Badges d'un membre (Badges::duMembre) : un par défi ou liste, au palier le plus haut (médaille, « 100 % », nom, sorte,
 * date). Lien vers le défi ou la liste quand le lecteur peut l'ouvrir ; sinon le nom seul (objet disparu, chez son
 * titulaire). Au-delà de $max : les plus récents, et le nombre total dit au-dessus par l'appelant.
 * Moments forts (docs/maquettes/animations.md) : chaque badge porte sa clé (data-moment, zones.js le salue s'il apparaît
 * après une action) ; chez son titulaire ($salue), un badge gagné dans cette requête est salué à son arrivée à l'écran.
 * @var list<array<string, mixed>> $badges Facultatif : int $max, bool $salue
 */
use App\Core\View;
use App\Defis\Badges;
use App\Defis\Defis;

$max = isset($max) && is_int($max) ? $max : count($badges);
$salue = !empty($salue);
?>
<ul class="badges">
<?php foreach (array_slice($badges, 0, $max) as $b): $nouveau = $salue && Badges::nouveau((string) $b['sorte'], (string) $b['cle'], $b['paliers']); ?>
  <li class="badge" data-moment="<?= e('badge-' . $b['sorte'] . '-' . $b['cle'] . '-' . $b['palier']) ?>"<?= $nouveau ? ' data-moment-nouveau' : ' data-apparition' ?>>
<?= View::capture('defis/medaille', ['palier' => (int) $b['palier'], 'gagne' => true]) ?>
    <span class="badge__texte">
      <span class="badge__palier"><?= (int) $b['palier'] ?>&nbsp;%<span class="sr"> :</span></span>
<?php if ($b['adresse'] !== null): ?>
      <a class="badge__nom" href="<?= e((string) $b['adresse']) ?>"><?= e((string) $b['nom']) ?></a>
<?php else: ?>
      <span class="badge__nom"><?= e((string) $b['nom']) ?></span>
<?php endif ?>
      <span class="p10-sous"><?= e(Badges::SORTES[$b['sorte']] ?? '') ?>, le <?= e(Defis::date((string) $b['obtenu_le'])) ?></span>
    </span>
  </li>
<?php endforeach ?>
</ul>
