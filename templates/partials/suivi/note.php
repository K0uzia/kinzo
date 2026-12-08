<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Note privée sur 5 avec demi-points (F8) d'un titre de la liste : étoiles à demi-points (même composant que la note
 * d'une saison, avis/etoiles : dix boutons radio et « Sans note ») et bouton « Noter » (aucun envoi au simple choix,
 * WCAG 3.2.2). « Sans note » efface la note. Visible de ses amis (F38), sauf profil privé.
 * Posée dans la carte « Ta note » de la fiche (templates/avis/fiche.php ; carte « Ton avis » juste après, retour de
 * l'humain du 2026-12-08) ; styles dans avis.css. P10 : « Noter », dans la phrase d'un film coché, et l'accès à la note
 * du panneau « Ton suivi » mènent ici (#note-<id>). Après l'envoi, la phrase du geste (coche, « Noté 4 sur 5. », plus
 * « Écrire ton avis » pour un film sans avis) se pose juste après ce formulaire.
 * @var string $media film ou serie @var int $tmdb @var ?int $note demi-points (1 à 10) @var string $retour @var string $titre
 */
use App\Core\Csrf;
use App\Core\View;
use App\Suivi\Geste;
use App\Suivi\Suivi;

?>
<form class="suivi-note" method="post" action="/suivi/note/" data-suivi>
<?= Csrf::field() ?>
<input type="hidden" name="cle" value="<?= e(Suivi::cle()) ?>">
<input type="hidden" name="retour" value="<?= e($retour) ?>">
<input type="hidden" name="media" value="<?= e($media) ?>">
<input type="hidden" name="id" value="<?= $tmdb ?>">
<?= View::capture('avis/etoiles', ['id' => 'note-' . $tmdb, 'valeur' => $note, 'legende' => 'Ta note']) ?>
<p class="suivi-note__pied"><button class="bouton-secondaire" type="submit">Noter<span class="sr"> <?= e($titre) ?></span></button></p>
</form>
<?= Geste::apres((string) Geste::cible('/suivi/note/', ['media' => $media, 'id' => $tmdb])) ?>
