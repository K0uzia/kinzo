<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Formulaire d'une action de suivi : POST réel (sans JavaScript, redirection 303 vers $retour), jeton CSRF,
 * clé d'idempotence neuve (un double envoi ne compte qu'une fois). suivi.js l'envoie sans recharger (data-suivi).
 * @var string $action /suivi/vu/, /suivi/statut/, /suivi/revoir/
 * @var array<string, string|int|null> $champs champs cachés (media, id, portee, saison, episode, statut…)
 * @var string $retour chemin local de la page affichée
 * @var string $bouton classe du bouton @var string $contenu contenu du bouton, déjà échappé
 * Facultatif : string $classe (classe du formulaire), ?string $etiquette (aria-label du bouton),
 * ?string $confirmer (question posée avant l'envoi, avec JavaScript), bool $suivant (formulaire de l'épisode suivant),
 * ?string $date (identifiant du champ « Vu un autre jour ? », F8 : jour du visionnage, aujourd'hui si vide),
 * bool $js (false : envoi classique même avec JavaScript, la page suivante est l'adresse de retour),
 * string $lieu (deux boutons de l'épisode suivant sur la même page : « barre » pour celui du bas d'écran).
 * bool $siAbsent (bouton qui n'a de sens que hors de la liste, « Ajouter » : suivi.js le retire après une action réussie
 * sur le titre, comme le serveur ne l'afficherait plus : suivi.js le cache et montre « Dans Ma liste » posé juste avant).
 * bool $siComplet (« Tout vu » de la recherche : suivi.js le cache quand la série est finie, plus rien à cocher).
 * Après une action rechargée, « Annuler » s'affiche juste après le formulaire du bouton utilisé (App\Suivi\Geste).
 */
use App\Core\Csrf;
use App\Suivi\Geste;
use App\Suivi\Suivi;

$classe = isset($classe) && is_string($classe) ? $classe : '';
$etiquette = isset($etiquette) && is_string($etiquette) ? $etiquette : null;
$confirmer = isset($confirmer) && is_string($confirmer) ? $confirmer : null;
$date = isset($date) && is_string($date) ? $date : null;
$js = !isset($js) || $js !== false;
$lieu = isset($lieu) && is_string($lieu) ? $lieu : '';
$siAbsent = !empty($siAbsent);
$siComplet = !empty($siComplet);
$cible = Geste::cible($action, $champs, !empty($suivant), $lieu);
?>
<form<?= $classe !== '' ? ' class="' . e($classe) . '"' : '' ?> method="post" action="<?= e($action) ?>"<?= $js ? ' data-suivi' : '' ?><?= $confirmer !== null ? ' data-suivi-confirmer="' . e($confirmer) . '"' : '' ?><?= !empty($suivant) ? ' data-suivi-suivant' : '' ?><?= $siAbsent ? ' data-suivi-si-absent' : '' ?><?= $siComplet ? ' data-suivi-si-complet' : '' ?>>
<?= Csrf::field() ?>
<input type="hidden" name="cle" value="<?= e(Suivi::cle()) ?>">
<input type="hidden" name="retour" value="<?= e($retour) ?>">
<?php foreach ($champs as $nom => $valeur): if ($valeur === null) { continue; } ?>
<input type="hidden" name="<?= e((string) $nom) ?>" value="<?= e((string) $valeur) ?>">
<?php endforeach ?>
<?php if (!empty($suivant)): ?>
<input type="hidden" name="suivant" value="1">
<?php endif ?>
<?php if ($lieu !== ''): ?>
<input type="hidden" name="lieu" value="<?= e($lieu) ?>">
<?php endif ?>
<button class="<?= e($bouton) ?>" type="submit"<?= $etiquette !== null ? ' aria-label="' . e($etiquette) . '"' : '' ?>><?= $contenu ?></button>
<?php if ($date !== null): ?>
<details class="suivi-date">
  <summary>Vu un autre jour ?</summary>
  <label for="<?= e($date) ?>">Jour du visionnage</label>
  <input id="<?= e($date) ?>" name="le" type="date" min="1900-01-01" max="<?= e(date('Y-m-d')) ?>">
  <p class="p10-sous">Vide : aujourd'hui. Choisis le jour, puis appuie sur le bouton.</p>
</details>
<?php endif ?>
</form>
<?= $cible !== null ? Geste::apres($cible) : '' ?>
