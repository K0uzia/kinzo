<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/** Nouveau mot de passe par le lien reçu. @var string $jeton @var bool $valide @var array<string, string> $erreurs @var list<array{message: string, type: string}> $flashes */
use App\Core\FormGuard;
use App\Membre\MembreMails as M;
?>
<div class="mbr mbr--auth">
  <div class="mbr-carte">
    <p class="mbr-carte__surtitre">Ton compte</p>
<?php if (!$valide): ?>
    <h1 class="mbr-carte__titre">Lien expiré</h1>
    <p class="mbr-carte__intro">Ce lien n'est plus valable : il ne sert qu'une fois, a une durée limitée et est remplacé par toute nouvelle demande.</p>
    <a class="bouton bouton--plein" href="<?= e(M::chemin('mot-de-passe-oublie/')) ?>">Demander un nouveau lien</a>
<?php else: ?>
    <h1 class="mbr-carte__titre">Nouveau mot de passe</h1>
    <p class="mbr-carte__intro">Tes sessions ouvertes avec l'ancien mot de passe seront fermées.</p>
    <?php partial('membre/messages', ['flashes' => $flashes]) ?>
    <form class="mbr-form" method="post" action="<?= e(M::chemin('nouveau-mot-de-passe')) ?>" novalidate>
      <?= FormGuard::fields('membre-reinitialisation') ?>
      <input type="hidden" name="jeton" value="<?= e($jeton) ?>">
      <?php partial('password', ['id' => 'n-mdp', 'name' => 'password', 'label' => 'Nouveau mot de passe', 'autocomplete' => 'new-password', 'hint' => 'Une courte phrase de plusieurs mots : facile à retenir, dure à deviner.', 'force' => true, 'error' => $erreurs['password'] ?? null]) ?>
      <button class="bouton bouton--plein" type="submit">Enregistrer le mot de passe</button>
    </form>
<?php endif ?>
  </div>
</div>
