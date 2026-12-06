<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Note privée sur 5 avec demi-points (F8) : liste et bouton « Noter » (aucun envoi au simple changement, WCAG 3.2.2).
 * Seulement pour un titre de la liste. « Pas de note » efface la note. Visible du membre seul (F38 l'ouvrira aux amis en V1).
 * @var string $media film ou serie @var int $tmdb @var ?int $note demi-points (1 à 10) @var string $retour @var string $titre
 */
use App\Core\Csrf;
use App\Suivi\Geste;
use App\Suivi\Suivi;

$id = 'note-' . $tmdb;
?>
<form class="suivi-statut suivi-note" method="post" action="/suivi/note/" data-suivi>
<?= Csrf::field() ?>
<input type="hidden" name="cle" value="<?= e(Suivi::cle()) ?>">
<input type="hidden" name="retour" value="<?= e($retour) ?>">
<input type="hidden" name="media" value="<?= e($media) ?>">
<input type="hidden" name="id" value="<?= $tmdb ?>">
<div class="statut">
  <label for="<?= e($id) ?>">Ta note <span class="p10-sous">(visible de toi seul)</span></label>
  <div class="suivi-statut__ligne">
    <select id="<?= e($id) ?>" name="note">
      <option value=""<?= $note === null ? ' selected' : '' ?>>Pas de note</option>
<?php for ($n = Suivi::NOTE_MAX; $n >= 1; $n--): ?>
      <option value="<?= $n ?>"<?= $note === $n ? ' selected' : '' ?>><?= e(Suivi::noteTexte($n)) ?> sur 5</option>
<?php endfor ?>
    </select>
    <button class="bouton-secondaire" type="submit">Noter<span class="sr"> <?= e($titre) ?></span></button>
  </div>
</div>
</form>
<?= Geste::apres((string) Geste::cible('/suivi/note/', ['media' => $media, 'id' => $tmdb])) ?>
