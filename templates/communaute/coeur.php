<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Cœur (favori) d'un objet : formulaire POST d'un bouton bascule (aria-pressed), jeton CSRF ; sans JavaScript, retour
 * sur la page ; avec, envoi sans rechargement (zones.js : le bloc est dans une zone de la page). L'état se lit dans le
 * bouton lui-même (cœur plein ou vide, état « enfoncé » lu par les lecteurs d'écran ; libellé « Favori » qui ne change
 * pas, motif des boutons bascule), jamais dans la couleur seule.
 * Générique : film, serie, liste, et plus tard defi (App\Communaute\Blocs::coeur).
 * @var string $sorte @var int $id @var string $nom nom de l'objet (lu par les lecteurs d'écran) @var string $retour
 * Identifiant stable du bouton (coeur-<sorte>-<id>) : après un envoi sans rechargement, le focus y revient (zones.js).
 * data-zone-seule : seul ce formulaire est relu après l'envoi, rien d'autre de la page ne bouge (zones.js).
 * @var bool $pose @var string $classe @var ?array{message: string, type: string} $message
 */
use App\Core\Csrf;
use App\Core\View;

?>
<form class="coeur<?= $classe !== '' ? ' ' . e($classe) : '' ?>" method="post" action="/suivi/favori/" data-zone-seule>
<?= Csrf::field() ?>
<input type="hidden" name="sorte" value="<?= e($sorte) ?>">
<input type="hidden" name="id" value="<?= (int) $id ?>">
<input type="hidden" name="etat" value="<?= $pose ? '0' : '1' ?>">
<input type="hidden" name="retour" value="<?= e($retour) ?>">
<button id="coeur-<?= e($sorte) ?>-<?= (int) $id ?>" class="coeur__bouton<?= $pose ? ' coeur__bouton--pose' : '' ?>" type="submit" aria-pressed="<?= $pose ? 'true' : 'false' ?>"><?= View::capture('communaute/icone', ['nom' => 'coeur', 'plein' => $pose]) ?><span class="coeur__texte">Favori</span><span class="sr"> : <?= e($nom) ?></span></button>
<?php if ($message !== null): ?>
<?php partial('messages', ['messages' => [$message], 'classe' => 'coeur__message']) ?>
<?php endif ?>
</form>
