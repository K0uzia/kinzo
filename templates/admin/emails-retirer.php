<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Confirmation du retrait d'un e-mail, sans JavaScript (/admin/e-mails/retirer/?id=) : page isolée et centrée.
 * @var array{id: int, sorte: string, destinataire: string, abandonne: bool} $message @var array<string, mixed> $zone
 */
use App\Core\Csrf;
use App\Core\View;

$id = (int) $message['id'];
?>
<?= View::capture('admin/tete', ['courante' => '/admin/e-mails/retirer/', 'titre' => 'Retirer un e-mail']) ?>
<div class="mbr mbr--auth">
  <div class="mbr-carte">
    <p class="mbr-carte__surtitre">E-mails</p>
    <h1 class="mbr-carte__titre">Retirer cet e-mail ?</h1>
    <p>« <?= e($message['sorte']) ?> » pour <?= e($message['destinataire']) ?> (message <?= $id ?><?= $message['abandonne'] ? ', abandonné' : ', en attente' ?>) sera effacé de la file sans être envoyé.</p>
    <form class="admin-confirmer__actions" method="post" action="/admin/e-mails/retirer/">
      <?= Csrf::field() ?>
      <input type="hidden" name="id" value="<?= $id ?>">
      <a class="bouton-secondaire" href="/admin/e-mails/">Annuler</a>
      <button class="bouton bouton--danger" type="submit">Retirer</button>
    </form>
  </div>
</div>
<?= View::capture('admin/minuteur', ['zone' => $zone]) ?>
