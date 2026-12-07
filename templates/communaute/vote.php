<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Vote pour ou contre un contenu public d'un autre membre : un formulaire POST, deux boutons bascule (aria-pressed),
 * le score entre les deux. Le bouton déjà choisi annule le vote (valeur 0). Sans JavaScript, retour sur la page ; avec,
 * envoi sans rechargement (zones.js). Générique : liste, et plus tard defi.
 * @var string $sorte @var int $id @var string $nom @var string $retour @var int $mien -1, 0 ou 1 @var int $score
 * @var ?array{message: string, type: string} $message
 */
use App\Communaute\Votes;
use App\Core\Csrf;
use App\Core\View;

?>
<form class="vote" method="post" action="/suivi/vote/">
<?= Csrf::field() ?>
<input type="hidden" name="sorte" value="<?= e($sorte) ?>">
<input type="hidden" name="id" value="<?= (int) $id ?>">
<input type="hidden" name="retour" value="<?= e($retour) ?>">
<button id="vote-pour-<?= e($sorte) ?>-<?= (int) $id ?>" class="vote__bouton vote__bouton--pour" type="submit" name="valeur" value="<?= $mien === 1 ? '0' : '1' ?>" aria-pressed="<?= $mien === 1 ? 'true' : 'false' ?>"><?= View::capture('communaute/icone', ['nom' => 'haut', 'plein' => $mien === 1]) ?><span class="sr">Voter pour</span></button>
<p class="vote__score"><span class="sr">Score : </span><?= e(Votes::texte($score)) ?></p>
<button id="vote-contre-<?= e($sorte) ?>-<?= (int) $id ?>" class="vote__bouton vote__bouton--contre" type="submit" name="valeur" value="<?= $mien === -1 ? '0' : '-1' ?>" aria-pressed="<?= $mien === -1 ? 'true' : 'false' ?>"><?= View::capture('communaute/icone', ['nom' => 'bas', 'plein' => $mien === -1]) ?><span class="sr">Voter contre</span></button>
<?php if ($message !== null): ?>
<?php partial('messages', ['messages' => [$message], 'classe' => 'vote__message']) ?>
<?php endif ?>
</form>
