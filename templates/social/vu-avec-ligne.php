<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Ligne « Vu avec… » du panneau « Ton suivi » (F23), sous la note : les amis marqués sur ce titre, puis le formulaire
 * dans un volet [data-fenetre-titre] : ouvert dans la fenêtre commune des formulaires avec JavaScript (avis-fenetre.js,
 * décision du 2026-12-08), déplié dans le panneau sans lui. Une case par ami, cochée s'il est déjà marqué ; Enregistrer
 * remplace la liste (tout décocher l'efface). Confirmation du dernier envoi (« C'est noté : vu avec Léa. ») sous la
 * ligne, à côté de ce qu'elle confirme. Classes de suivi.css : la fiche ne charge pas la feuille du social.
 * @var list<string> $avec pseudos marqués @var list<string> $amis pseudos des amis @var string $media @var int $tmdb
 * @var string $retour @var string $titre @var ?array{message: string, type: string} $message
 */
use App\Core\Csrf;
use App\Social\VuAvec;

$volet = 'vu-avec-' . $media . '-' . $tmdb;
?>
<div class="vu-avec-ligne">
<?php if ($avec !== []): ?>
  <p class="p10-sous vu-avec-ligne__texte">Vu avec <?= e(VuAvec::noms($avec)) ?>.</p>
<?php endif ?>
  <details class="vu-avec-volet" id="<?= e($volet) ?>" data-fenetre-titre="Vu avec qui ?">
    <summary class="lien vu-avec-volet__ouvrir"><?php if ($avec !== []): ?>Modifier<span class="sr"> avec qui tu as vu <?= e($titre) ?></span><?php else: ?>Vu avec un ami ?<span class="sr"> <?= e($titre) ?></span><?php endif ?></summary>
    <form class="vu-avec-volet__form" method="post" action="/suivi/vu-avec/">
<?= Csrf::field() ?>
      <input type="hidden" name="media" value="<?= e($media) ?>">
      <input type="hidden" name="id" value="<?= $tmdb ?>">
      <input type="hidden" name="retour" value="<?= e($retour) ?>">
      <fieldset class="vu-avec-volet__amis">
        <legend class="vu-avec-volet__question">Coche les amis avec qui tu as regardé <?= e($titre) ?>.</legend>
<?php foreach ($amis as $pseudo): ?>
        <label class="vu-avec-volet__ami"><input type="checkbox" name="avec[]" value="<?= e($pseudo) ?>"<?= in_array($pseudo, $avec, true) ? ' checked' : '' ?>> <span><?= e($pseudo) ?></span></label>
<?php endforeach ?>
      </fieldset>
      <p class="p10-sous vu-avec-volet__aide">Tout décocher : vu sans ami. Ton binôme de canapé apparaît dans tes stats.</p>
      <p class="vu-avec-volet__actions"><button class="bouton-secondaire" type="submit">Enregistrer</button></p>
    </form>
  </details>
<?php if ($message !== null): ?>
<?php partial('messages', ['messages' => [$message], 'classe' => 'vu-avec-ligne__message', 'confirmation' => true]) ?>
<?php endif ?>
</div>
