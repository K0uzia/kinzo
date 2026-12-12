<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Confirmation du retrait d'un e-mail, sans JavaScript (/admin/e-mails/retirer/?id=) : carte centrée dans la coquille.
 * @var array{id: int, sorte: string, destinataire: string, abandonne: bool} $message
 */
use App\Core\Csrf;

$id = (int) $message['id'];
?>
        <div class="kza-isolee">
          <p class="kza-isolee__surtitre">E-mails</p>
          <h1 class="kza-isolee__titre">Retirer cet e-mail ?</h1>
          <p>« <?= e($message['sorte']) ?> » pour <span class="adm-mono"><?= e($message['destinataire']) ?></span> (message <?= $id ?><?= $message['abandonne'] ? ', abandonné' : ', en attente' ?>) sera effacé de la file sans être envoyé.</p>
          <form method="post" action="/admin/e-mails/retirer/">
            <?= Csrf::field() ?>
            <input type="hidden" name="id" value="<?= $id ?>">
            <div class="kza-actions">
              <a class="btn btn--neutre" href="/admin/e-mails/">Annuler</a>
              <button class="btn btn--danger" type="submit">Retirer</button>
            </div>
          </form>
        </div>
