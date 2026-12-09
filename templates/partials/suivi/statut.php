<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Choix du statut (F6), refonte du 2026-12-06 (docs/maquettes/fiches.md, point 9) : une pastille par statut, chacune un
 * vrai bouton d'envoi (name="statut") : un clic, sans JavaScript comme avec (suivi.js envoie la valeur du bouton utilisé).
 * Le statut actuel est marqué (aria-pressed), en commande segmentée commune (.segment, choix exclusifs du site ; dessin
 * des boutons dans oeuvres.css). Titre absent de la liste : légende « Ajouter à Ma liste » (l'ajout, même
 * mot que le bouton de la recherche et de l'accueil ; la phrase qui suit dit « ajouté à Ma liste, dans « À voir » »).
 * Film : À voir, Vu, Abandonné ; série et anime : les cinq statuts. « Vu » coche le film ou la série entière : déjà offert
 * par le grand bouton « Vu » (film) ou « Tout cocher la série » du même panneau, il n'est montré que s'il est le statut
 * actuel (recette générale, C26 : deux « Vu » dans « Ton suivi »).
 * @var string $media film ou serie @var int $tmdb @var ?string $statut statut actuel @var string $retour @var string $id identifiant du groupe
 */
use App\Core\Csrf;
use App\Suivi\Geste;
use App\Suivi\Suivi;

$choix = $media === 'film' ? array_intersect_key(Suivi::STATUTS, array_flip(Suivi::STATUTS_FILM)) : Suivi::STATUTS;
if ($statut !== 'vu') {
    unset($choix['vu']);
}
?>
<form class="suivi-statut suivi-statut--pastilles" method="post" action="/suivi/statut/" data-suivi>
<?= Csrf::field() ?>
<input type="hidden" name="cle" value="<?= e(Suivi::cle()) ?>">
<input type="hidden" name="retour" value="<?= e($retour) ?>">
<input type="hidden" name="media" value="<?= e($media) ?>">
<input type="hidden" name="id" value="<?= $tmdb ?>">
<fieldset class="statut-choix" id="<?= e($id) ?>">
  <legend class="statut-choix__legende"><?= $statut === null ? 'Ajouter à Ma liste' : 'Statut' ?></legend>
  <div class="statut-choix__liste segment">
<?php foreach ($choix as $cle => $libelle): ?>
    <button class="statut-choix__bouton statut-choix__bouton--<?= e($cle) ?>" type="submit" name="statut" value="<?= e($cle) ?>" aria-pressed="<?= $cle === $statut ? 'true' : 'false' ?>"><?= e($libelle) ?></button>
<?php endforeach ?>
  </div>
</fieldset>
</form>
<?= Geste::apres((string) Geste::cible('/suivi/statut/', ['media' => $media, 'id' => $tmdb])) ?>
