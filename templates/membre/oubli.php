<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/** Mot de passe oublié. @var bool $envoye @var array<string, mixed> $ancien @var list<array{message: string, type: string}> $flashes */
use App\Core\FormGuard;
use App\Membre\MembreMails as M;

$minutes = (int) config('membres.reinitialisation_minutes', 60);
?>
<div class="mbr mbr--auth">
  <div class="mbr-carte"<?= $envoye ? ' role="status"' : '' ?>>
    <p class="mbr-carte__surtitre">Ton compte</p>
<?php if ($envoye): ?>
    <h1 class="mbr-carte__titre">Regarde tes e-mails</h1>
    <p class="mbr-carte__intro">Si un compte existe avec cette adresse, un lien pour choisir un nouveau mot de passe vient de partir. Il est valable <?= $minutes ?> minutes et ne sert qu'une fois. Pense à regarder les indésirables.</p>
    <a class="bouton-secondaire bouton--plein" href="<?= e(M::chemin('connexion/')) ?>">Retour à la connexion</a>
<?php else: ?>
    <h1 class="mbr-carte__titre">Mot de passe oublié</h1>
    <p class="mbr-carte__intro">Indique l'adresse e-mail de ton compte : tu recevras un lien pour choisir un nouveau mot de passe.</p>
    <?php partial('membre/messages', ['flashes' => $flashes, 'erreur' => $ancien['_error'] ?? null, 'id' => 'o-erreur']) ?>
    <form class="mbr-form" method="post" action="<?= e(M::chemin('mot-de-passe-oublie/')) ?>" novalidate>
      <?= FormGuard::fields('membre-oubli') ?>
      <?php partial('membre/champ', ['id' => 'o-email', 'name' => 'email', 'label' => 'Adresse e-mail', 'type' => 'email', 'value' => (string) ($ancien['email'] ?? ''), 'autocomplete' => 'username', 'invalide' => isset($ancien['_error']), 'decrit' => isset($ancien['_error']) ? 'o-erreur' : null]) ?>
      <button class="bouton bouton--plein" type="submit">Recevoir le lien</button>
    </form>
    <p class="mbr-carte__bas"><a href="<?= e(M::chemin('connexion/')) ?>">Retour à la connexion</a></p>
<?php endif ?>
  </div>
</div>
