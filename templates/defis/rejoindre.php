<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * « Rejoindre le défi » ou « Quitter le défi » : vrai formulaire POST (jeton CSRF, retour sur la page) ; avec JavaScript,
 * envoi sans rechargement (zones.js : le bloc est dans une zone). Identifiant stable, le même pour les deux boutons :
 * après l'envoi, le focus passe au bouton qui remplace celui qu'on vient d'utiliser, à la même place à l'écran.
 * @var array<string, mixed> $defi @var bool $participe @var string $retour Facultatif : string $classe (bouton « Rejoindre »)
 */
use App\Core\Csrf;

$cle = 'defi-' . (string) $defi['slug'];
?>
<?php if ($participe): ?>
<form class="defi-quitter" method="post" action="/suivi/defis/quitter/">
<?= Csrf::field() ?>
<input type="hidden" name="defi" value="<?= e((string) $defi['slug']) ?>">
<input type="hidden" name="retour" value="<?= e($retour) ?>">
<button id="<?= e($cle) ?>-participation" class="defi-quitter__bouton" type="submit">Quitter le défi<span class="sr"> : <?= e((string) $defi['nom']) ?></span></button>
</form>
<?php else: ?>
<form class="defi-rejoindre" method="post" action="/suivi/defis/rejoindre/">
<?= Csrf::field() ?>
<input type="hidden" name="defi" value="<?= e((string) $defi['slug']) ?>">
<input type="hidden" name="retour" value="<?= e($retour) ?>">
<button id="<?= e($cle) ?>-participation" class="<?= e(isset($classe) && is_string($classe) ? $classe : 'bouton') ?>" type="submit">Rejoindre le défi<span class="sr"> : <?= e((string) $defi['nom']) ?></span></button>
</form>
<?php endif ?>
