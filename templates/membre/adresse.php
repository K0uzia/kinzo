<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/** Confirmation d'une nouvelle adresse (bouton : un robot de messagerie qui ouvre le lien ne la confirme pas). @var string $jeton @var string|null $nouvelle */
use App\Core\FormGuard;
use App\Membre\MembreMails as M;
?>
<div class="mbr mbr--auth">
  <div class="mbr-carte">
    <p class="mbr-carte__surtitre">Ton compte</p>
<?php if ($nouvelle === null): ?>
    <h1 class="mbr-carte__titre">Lien expiré</h1>
    <p class="mbr-carte__intro">Ce lien n'est plus valable. Refais la demande depuis ton compte : ton adresse actuelle n'a pas changé.</p>
    <a class="bouton bouton--plein" href="<?= e(M::page()) ?>">Aller à mon compte</a>
<?php else: ?>
    <h1 class="mbr-carte__titre">Confirmer la nouvelle adresse</h1>
    <p class="mbr-carte__intro">Ton compte utilisera désormais <strong class="mbr-adresse"><?= e($nouvelle) ?></strong> pour la connexion et les messages.</p>
    <form class="mbr-form" method="post" action="<?= e(M::chemin('adresse/confirmer')) ?>">
      <?= FormGuard::fields('membre-adresse-confirmation') ?>
      <input type="hidden" name="jeton" value="<?= e($jeton) ?>">
      <button class="bouton bouton--plein" type="submit">Confirmer cette adresse</button>
    </form>
<?php endif ?>
  </div>
</div>
