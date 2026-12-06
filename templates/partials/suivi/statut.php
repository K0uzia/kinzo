<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Choix du statut (F6) : liste et bouton « OK » (aucun envoi au simple changement de la liste, WCAG 3.2.2).
 * Film : À voir, Vu, Abandonné ; série et anime : les cinq statuts. « Vu » coche le film ou la série entière.
 * @var string $media film ou serie @var int $tmdb @var ?string $statut statut actuel @var string $retour @var string $id identifiant du champ
 */
use App\Core\Csrf;
use App\Suivi\Geste;
use App\Suivi\Suivi;

$choix = $media === 'film' ? array_intersect_key(Suivi::STATUTS, array_flip(Suivi::STATUTS_FILM)) : Suivi::STATUTS;
?>
<form class="suivi-statut" method="post" action="/suivi/statut/" data-suivi>
<?= Csrf::field() ?>
<input type="hidden" name="cle" value="<?= e(Suivi::cle()) ?>">
<input type="hidden" name="retour" value="<?= e($retour) ?>">
<input type="hidden" name="media" value="<?= e($media) ?>">
<input type="hidden" name="id" value="<?= $tmdb ?>">
<div class="statut">
  <label for="<?= e($id) ?>">Statut</label>
  <div class="suivi-statut__ligne">
    <select id="<?= e($id) ?>" name="statut">
<?php if ($statut === null): ?>
      <option value="" selected disabled>Choisir</option>
<?php endif ?>
<?php foreach ($choix as $cle => $libelle): ?>
      <option value="<?= e($cle) ?>"<?= $cle === $statut ? ' selected' : '' ?>><?= e($libelle) ?></option>
<?php endforeach ?>
    </select>
    <button class="bouton-secondaire" type="submit">OK</button>
  </div>
</div>
</form>
<?= Geste::apres((string) Geste::cible('/suivi/statut/', ['media' => $media, 'id' => $tmdb])) ?>
