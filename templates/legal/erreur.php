<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/** Page d'erreur au gabarit du site. @var int $status @var string $error_title @var string $error_intro @var list<array<string, mixed>> $liens */
$suggestions = array_values(array_filter($liens, static fn (array $l): bool => isset($l['url']) && $l['url'] !== '/'));
?>
<section class="legal legal--erreur conteneur">
  <p class="legal__surtitre">Erreur <?= e((string) $status) ?></p>
  <h1><?= e($error_title) ?></h1>
  <p class="legal__intro"><?= e($error_intro) ?></p>
  <p><a class="bouton" href="/">Retour à l'accueil</a></p>
<?php if ($suggestions !== []): ?>
  <nav aria-labelledby="e-suggestions">
    <h2 id="e-suggestions">Tu cherchais peut-être</h2>
    <ul class="legal__suggestions">
<?php foreach ($suggestions as $l): ?>
      <li><a class="lien-fleche" href="<?= e((string) $l['url']) ?>"><?= e((string) ($l['label'] ?? '')) ?></a></li>
<?php endforeach ?>
    </ul>
  </nav>
<?php endif ?>
</section>
