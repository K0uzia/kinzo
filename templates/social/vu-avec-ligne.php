<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Ligne « Vu avec… » du panneau « Ton suivi » (F23), sous la note : les amis marqués sur ce titre et un lien vers le
 * formulaire (page /suivi/vu-avec/). Classes du panneau seulement : la fiche ne charge pas la feuille du social.
 * @var list<string> $avec pseudos @var string $lien @var string $titre
 */
use App\Social\VuAvec;

?>
<p class="p10-sous vu-avec-ligne"><?php if ($avec !== []): ?>Vu avec <?= e(VuAvec::noms($avec)) ?>. <a class="lien" href="<?= e($lien) ?>">Modifier<span class="sr"> avec qui tu as vu <?= e($titre) ?></span></a><?php else: ?><a class="lien" href="<?= e($lien) ?>">Vu avec un ami ?<span class="sr"> <?= e($titre) ?></span></a><?php endif ?></p>
