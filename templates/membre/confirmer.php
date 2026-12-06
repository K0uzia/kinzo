<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Confirmation de l'adresse : le lien reçu, puis le mot de passe choisi à l'inscription (un tiers qui aurait inscrit
 * cette adresse ne récupère pas le compte). @var string $jeton @var bool $valide @var array<string, string> $erreurs
 * @var list<array{message: string, type: string}> $flashes
 */
use App\Core\FormGuard;
use App\Membre\MembreMails as M;
?>
<div class="mbr mbr--auth">
  <div class="mbr-carte">
    <p class="mbr-carte__surtitre">Ton compte</p>
<?php if (!$valide): ?>
    <h1 class="mbr-carte__titre">Lien expiré</h1>
    <p class="mbr-carte__intro">Ce lien n'est plus valable : il ne sert qu'une fois, a une durée limitée et est remplacé par tout nouvel envoi. Connecte-toi avec ton adresse et ton mot de passe : un nouveau lien partira si ton compte n'est pas encore confirmé.</p>
    <a class="bouton bouton--plein" href="<?= e(M::chemin('connexion/')) ?>">Aller à la connexion</a>
<?php else: ?>
    <h1 class="mbr-carte__titre">Confirme ton adresse</h1>
    <p class="mbr-carte__intro">Dernière étape : tape le mot de passe choisi à l'inscription pour activer ton compte.</p>
    <?php partial('membre/messages', ['flashes' => $flashes]) ?>
    <form class="mbr-form" method="post" action="<?= e(M::chemin('confirmer')) ?>" novalidate>
      <?= FormGuard::fields('membre-confirmation') ?>
      <input type="hidden" name="jeton" value="<?= e($jeton) ?>">
      <?php partial('password', ['id' => 'k-mdp', 'name' => 'password', 'label' => 'Mot de passe', 'autocomplete' => 'current-password', 'error' => $erreurs['password'] ?? null]) ?>
      <button class="bouton bouton--plein" type="submit">Activer mon compte</button>
    </form>
    <p class="mbr-carte__bas">Tu n'as pas créé ce compte, ou tu ne connais pas ce mot de passe ? <a href="<?= e(M::chemin('mot-de-passe-oublie/')) ?>">Choisir un nouveau mot de passe</a></p>
<?php endif ?>
  </div>
</div>
