<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Fiche d'une œuvre, panneau « Ton suivi » (membre) : cœur (favori) et « Ajouter à une liste perso » (F20 ; « perso » :
 * à ne pas confondre avec « Ajouter à Ma liste », le statut À voir, décision du 2026-12-08). Le volet liste
 * ses listes en cases à cocher (cochée : le titre y est), plus un champ « Nouvelle liste » (créée privée) ; un seul
 * envoi range le titre partout (POST /suivi/listes/titre/). Sans JavaScript, retour sur la fiche ; avec, sans
 * rechargement (zones.js : le panneau est dans la zone « haut ») ; le volet s'ouvre alors dans la fenêtre des formulaires
 * (avis-fenetre.js), refus repris dans la fenêtre (bloc data-fenetre-bloc : message d'erreur sous le volet).
 * @var string $coeur HTML du cœur @var string $media @var int $tmdb @var string $titre @var string $retour @var string $pseudo
 * @var list<array{id: int, nom: string, slug: string, contient: bool}> $listes @var ?array{message: string, type: string} $message
 */
use App\Communaute\ListesPerso;
use App\Core\Csrf;
use App\Core\View;

$dans = count(array_filter($listes, static fn (array $l): bool => $l['contient']));
$ouvert = $message !== null && $message['type'] === 'erreur';
$id = 'ajout-liste-' . $media . '-' . $tmdb;
?>
<div class="fiche-communaute" data-fenetre-bloc>
<?= $coeur ?>
  <details class="ajout-liste" data-fenetre-titre="Ajouter à une liste perso"<?= $ouvert ? ' open' : '' ?>>
    <summary class="ajout-liste__ouvrir"><?php if ($dans > 0): ?><?= View::capture('partials/icone', ['nom' => 'liste']) ?><span>Listes <span class="ajout-liste__etat">(<?= $dans ?>)</span></span><span class="sr"> : <?= e($titre) ?> est dans <?= $dans ?> de tes listes. Ajouter ou retirer</span><?php else: ?><?= View::capture('communaute/icone', ['nom' => 'ajout']) ?><span>Ajouter à une liste perso</span><span class="sr"> : <?= e($titre) ?></span><?php endif ?></summary>
    <form class="ajout-liste__form" method="post" action="/suivi/listes/titre/">
<?= Csrf::field() ?>
      <input type="hidden" name="media" value="<?= e($media) ?>">
      <input type="hidden" name="tmdb" value="<?= (int) $tmdb ?>">
      <input type="hidden" name="retour" value="<?= e($retour) ?>">
<?php if ($listes !== []): ?>
      <fieldset class="ajout-liste__choix">
        <legend>Tes listes</legend>
<?php foreach ($listes as $l): ?>
        <input type="hidden" name="montrees[]" value="<?= $l['id'] ?>">
        <label class="ajout-liste__case"><input type="checkbox" name="listes[]" value="<?= $l['id'] ?>"<?= $l['contient'] ? ' checked' : '' ?>> <span><?= e($l['nom']) ?></span></label>
<?php endforeach ?>
      </fieldset>
<?php endif ?>
      <div class="champ ajout-liste__nouvelle">
        <label for="<?= e($id) ?>"><?= $listes === [] ? 'Ta première liste' : 'Ou une nouvelle liste' ?><?= $listes !== [] ? ' <span class="mbr-facultatif">(facultatif)</span>' : '' ?></label>
        <p class="champ-aide" id="<?= e($id) ?>-aide">Son nom, <?= ListesPerso::NOM_MAX ?> caractères au plus. Elle est créée pour toi seul : tu changeras qui la voit sur sa page.</p>
        <input id="<?= e($id) ?>" name="nouvelle" type="text" maxlength="<?= ListesPerso::NOM_MAX ?>" autocomplete="off" aria-describedby="<?= e($id) ?>-aide"<?= $listes === [] ? ' required' : '' ?><?= $ouvert ? ' aria-invalid="true"' : '' ?>>
      </div>
      <p class="ajout-liste__actions"><button class="bouton-secondaire" type="submit">Enregistrer</button> <a class="lien" href="/@<?= e(rawurlencode($pseudo)) ?>/listes/">Mes listes</a></p>
    </form>
  </details>
<?php if ($message !== null): ?>
<?php partial('messages', ['messages' => [$message], 'classe' => 'ajout-liste__message']) ?>
<?php endif ?>
</div>
