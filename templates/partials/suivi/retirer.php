<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * « Tout décocher » une saison ou toute la série (retour de l'humain du 2026-12-09 : un « Vu » doit pouvoir s'enlever à
 * tout moment) : volet replié dont le contenu sert de confirmation (combien d'épisodes repassent en pas vus, « Oui, tout
 * décocher »), ouvert dans la fenêtre commune des formulaires avec JavaScript (data-fenetre-titre, avis-fenetre.js : page
 * relue sans recharger), déplié sur place sans lui. POST /suivi/retirer/ (Suivi::retirer) ; « Annuler » ensuite, à côté
 * du bouton qui coche la même chose (App\Suivi\Geste).
 * @var int $tmdb @var string $portee saison ou serie @var ?int $saison numéro (portee saison) @var int $nombre épisodes
 * cochés dans le passage en cours @var string $retour @var string $titre titre de l'œuvre
 */
use App\Core\Csrf;
use App\Suivi\Suivi;

$saison = $portee === 'saison' ? (int) $saison : null;
$nom = $saison === null ? 'la série' :($saison === 0 ? 'les épisodes spéciaux' : 'la saison ' . $saison);
$volet = 'retirer-' . $tmdb . ($saison !== null ? '-' . $saison : '');
?>
<details class="suivi-retirer" id="<?= e($volet) ?>" data-fenetre-titre="<?= e('Tout décocher ' . $nom . ' ?') ?>">
  <summary class="suivi-retirer__ouvrir">Tout décocher <?= e($nom) ?><span class="sr"> : <?= e($titre) ?></span></summary>
  <form class="suivi-retirer__form" method="post" action="/suivi/retirer/">
<?= Csrf::field() ?>
    <input type="hidden" name="cle" value="<?= e(Suivi::cle()) ?>">
    <input type="hidden" name="retour" value="<?= e($retour) ?>">
    <input type="hidden" name="media" value="serie">
    <input type="hidden" name="id" value="<?= $tmdb ?>">
    <input type="hidden" name="portee" value="<?= e($portee) ?>">
<?php if ($saison !== null): ?>
    <input type="hidden" name="saison" value="<?= $saison ?>">
<?php endif ?>
    <p class="suivi-retirer__texte"><?= $nombre ?> <?= $nombre > 1 ? 'épisodes cochés repassent' : 'épisode coché repasse' ?> en pas vu<?= $nombre > 1 ? 's' : '' ?> : ta progression, tes heures, tes stats et tes défis suivent. Tu pourras annuler.</p>
    <p class="suivi-retirer__actions"><button class="bouton-secondaire" type="submit">Oui, tout décocher<span class="sr"> <?= e($nom) ?></span></button></p>
  </form>
</details>
