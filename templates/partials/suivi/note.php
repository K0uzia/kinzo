<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Note privée sur 5 avec demi-points (F8), refonte du 2026-12-06 (docs/maquettes/fiches.md, point 9) : étoiles à
 * demi-points (même composant que la note d'une saison, avis/etoiles : dix boutons radio et « Sans note ») et bouton
 * « Noter » (aucun envoi au simple choix, WCAG 3.2.2). Seulement pour un titre de la liste. « Sans note » efface la note.
 * Visible de ses amis (F38), sauf profil privé. Styles des étoiles : avis.css (posé avec le bloc des avis, compte connecté).
 * P10 : un film qu'on vient de cocher sans JavaScript pose sa phrase (« Tu lui mets combien ? », « Annuler ») juste avant.
 * @var string $media film ou serie @var int $tmdb @var ?int $note demi-points (1 à 10) @var string $retour @var string $titre
 */
use App\Core\Csrf;
use App\Core\View;
use App\Suivi\Geste;
use App\Suivi\Suivi;

?>
<?= Geste::avantNote($media . ':' . $tmdb) ?>
<form class="suivi-statut suivi-note" method="post" action="/suivi/note/" data-suivi>
<?= Csrf::field() ?>
<input type="hidden" name="cle" value="<?= e(Suivi::cle()) ?>">
<input type="hidden" name="retour" value="<?= e($retour) ?>">
<input type="hidden" name="media" value="<?= e($media) ?>">
<input type="hidden" name="id" value="<?= $tmdb ?>">
<?= View::capture('avis/etoiles', ['id' => 'note-' . $tmdb, 'valeur' => $note, 'legende' => 'Ta note']) ?>
<p class="suivi-note__pied"><span class="p10-sous"><?= e(ucfirst(App\Avis\Avis::visibleDe())) ?>.</span> <button class="bouton-secondaire" type="submit">Noter<span class="sr"> <?= e($titre) ?></span></button></p>
</form>
<?= Geste::apres((string) Geste::cible('/suivi/note/', ['media' => $media, 'id' => $tmdb])) ?>
<?= App\Social\VuAvec::ligne($media, $tmdb, $retour, $titre) ?>
