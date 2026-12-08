<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Bande de quatre affiches d'un défi (Defis::apercu : titres comptés, puis idées), décorative : une case sans affiche garde
 * la couleur du type. Mosaïque des Incontournables (listes.css), affiches posées à l'approche.
 * @var list<array{id: int, type: string, affiche: ?string}> $apercu @var string $classe @var string $sizes
 * Facultatif : ?string $type (couleur des cases vides)
 */
use App\Oeuvres\Affiches;

$type = isset($type) && is_string($type) && in_array($type, ['serie', 'anime'], true) ? $type : 'film';
?>
<span class="mosaique mosaique--<?= e($type) ?> <?= e($classe) ?>" aria-hidden="true">
<?php for ($i = 0; $i < 4; $i++):
    $o = $apercu[$i] ?? null;
    $image = $o !== null ? Affiches::attributs('oeuvre', (int) $o['id'], [...Affiches::AFFICHE_PETITE, 'a500'], $o['affiche'], $sizes) : null;
?>
  <span class="mosaique__case"><?php if ($image !== null): ?><?= Affiches::differee('<img ' . $image . ' alt="" width="185" height="278" decoding="async">') ?><?php endif ?></span>
<?php endfor ?>
</span>
