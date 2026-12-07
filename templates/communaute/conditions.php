<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Conditions de publication du contenu des membres (config legal.publication), une seule source : /mentions/#publier,
 * page de modération (liste à puces de legal.css). Une valeur absente masque son bloc.
 * Facultatif : string $niveau (h2 ou h3, niveau des intertitres ; h3 par défaut)
 */
$c = (array) config('legal.publication', []);
$h = isset($niveau) && in_array($niveau, ['h2', 'h3'], true) ? $niveau : 'h3';
$email = (string) config('legal.email', '');
$interdit = array_values(array_filter((array) ($c['interdit'] ?? []), 'is_string'));
?>
<?php if (is_string($c['intro'] ?? null)): ?>
<p><?= e($c['intro']) ?></p>
<?php endif ?>
<?php if ($interdit !== []): ?>
<<?= $h ?>>Ce qui est interdit</<?= $h ?>>
<ul class="legal__liste">
<?php foreach ($interdit as $ligne): ?>
  <li><?= e($ligne) ?></li>
<?php endforeach ?>
</ul>
<?php endif ?>
<?php if (is_string($c['signaler'] ?? null)): ?>
<<?= $h ?>>Comment signaler</<?= $h ?>>
<p><?= e($c['signaler']) ?><?php if ($email !== ''): ?> Contact : <a href="mailto:<?= e($email) ?>"><?= e($email) ?></a>.<?php endif ?></p>
<?php endif ?>
<?php if (is_string($c['suite'] ?? null)): ?>
<<?= $h ?>>Ce qui se passe ensuite</<?= $h ?>>
<p><?= e($c['suite']) ?></p>
<?php endif ?>
