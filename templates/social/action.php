<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Formulaire d'un seul bouton du social (accepter, refuser, retirer, bloquer, débloquer, demander) : POST réel, jeton
 * CSRF, membre visé par son pseudo (vérifié par le serveur), redirection 303 vers la page.
 * View::capture('social/action', ['action' => '/amis/accepter/', 'pseudo' => $p, 'bouton' => 'bouton-secondaire',
 *   'libelle' => 'Accepter', 'sr' => ' la demande de ' . $p]); facultatif : string $retour (page où revenir).
 * @var string $action @var string $pseudo @var string $bouton @var string $libelle @var string $sr texte lu en plus
 */
use App\Core\Csrf;

?>
<form class="social-action" method="post" action="<?= e($action) ?>">
<?= Csrf::field() ?>
<input type="hidden" name="pseudo" value="<?= e($pseudo) ?>">
<?php if (isset($retour) && is_string($retour)): ?>
<input type="hidden" name="retour" value="<?= e($retour) ?>">
<?php endif ?>
<button class="<?= e($bouton) ?>" type="submit"><?= e($libelle) ?><?php if (($sr ?? '') !== ''): ?><span class="sr"><?= e((string) $sr) ?></span><?php endif ?></button>
</form>
