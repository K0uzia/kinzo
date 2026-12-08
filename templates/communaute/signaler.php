<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * « Signaler » un contenu public d'un autre membre (DSA art. 16) : volet replié (details, sans JavaScript), motif dans une
 * liste, précision facultative et bornée, renvoi aux conditions de publication. Déjà signalé : une phrase, plus de
 * formulaire. Envoi sans rechargement avec JavaScript (zones.js). Générique : liste, défi, avis public d'une fiche (un
 * volet par avis, d'où l'ancre « signaler-avis-<id> » ; CommunauteController::signaler y revient). Styles : signaler.css,
 * demandée ici une fois par page. Volet ouvert dans une fenêtre avec JavaScript (data-fenetre-titre, avis-fenetre.js),
 * déplié dans la page sans lui.
 * @var string $sorte @var int $id @var string $nom @var string $retour @var bool $deja
 * @var ?array{message: string, type: string} $message
 */
use App\Communaute\Blocs;
use App\Communaute\Moderation;
use App\Core\Csrf;
use App\Core\View;

$cle = e($sorte . '-' . $id);
$ouvert = $message !== null && $message['type'] === 'erreur';
$ancre = $sorte === 'avis' ? 'signaler-avis-' . $id : 'signaler';
// Ce qui est masqué, accordé : « la liste est masquée », « le défi est masqué », « l'avis est masqué ».
$masque = match ($sorte) {
    'liste' => 'la liste est masquée',
    'avis' => 'l\'avis est masqué',
    default => 'le contenu est masqué',
};
$titreFenetre = match ($sorte) {
    'liste' => 'Signaler cette liste',
    'avis' => 'Signaler cet avis',
    'defi' => 'Signaler ce défi',
    default => 'Signaler',
};
?>
<?= Blocs::styleSignaler() ?>
<div class="signaler" id="<?= e($ancre) ?>">
<?php if ($message !== null): ?>
<?php partial('messages', ['messages' => [$message], 'classe' => 'signaler__message', 'id' => 'signaler-erreur-' . $cle]) ?>
<?php endif ?>
<?php if ($deja): ?>
  <p class="signaler__deja"><?= View::capture('communaute/icone', ['nom' => 'drapeau']) ?>Tu as signalé <?= e(Moderation::ce($sorte)) ?>. La décision t'est envoyée par e-mail.</p>
<?php else: ?>
  <details class="signaler__volet" data-fenetre-titre="<?= e($titreFenetre) ?>"<?= $ouvert ? ' open' : '' ?>>
    <summary class="signaler__ouvrir"><?= View::capture('communaute/icone', ['nom' => 'drapeau']) ?>Signaler<span class="sr"> : <?= e($nom) ?></span></summary>
    <form class="signaler__form" method="post" action="/suivi/signaler/">
<?= Csrf::field() ?>
      <input type="hidden" name="sorte" value="<?= e($sorte) ?>">
      <input type="hidden" name="id" value="<?= (int) $id ?>">
      <input type="hidden" name="retour" value="<?= e($retour) ?>">
      <fieldset class="signaler__motifs">
        <legend>Qu'est-ce qui ne va pas ?</legend>
<?php foreach (Moderation::MOTIFS as $valeur => $libelle): ?>
        <label class="signaler__motif"><input type="radio" name="motif" value="<?= e($valeur) ?>" required<?= $ouvert ? ' aria-describedby="signaler-erreur-' . $cle . '"' : '' ?>> <?= e($libelle) ?></label>
<?php endforeach ?>
      </fieldset>
      <div class="champ">
        <label for="signaler-precision-<?= $cle ?>">Précision <span class="mbr-facultatif">(facultatif)</span></label>
        <p class="champ-aide" id="signaler-aide-<?= $cle ?>"><?= Moderation::PRECISION_MAX ?> caractères au plus. Ton pseudo est vu de l'éditeur de Kinzo seulement, jamais de l'auteur.</p>
        <textarea id="signaler-precision-<?= $cle ?>" name="precision" rows="3" maxlength="<?= Moderation::PRECISION_MAX ?>" aria-describedby="signaler-aide-<?= $cle ?>"></textarea>
      </div>
      <p class="signaler__suite">Kinzo regarde chaque signalement. Si <?= $masque ?>, son auteur reçoit la raison ; toi, tu reçois la décision par e-mail. <a class="lien" href="/mentions/#publier">Conditions de publication</a></p>
      <button class="bouton-secondaire bouton--danger" type="submit">Envoyer le signalement</button>
    </form>
  </details>
<?php endif ?>
</div>
