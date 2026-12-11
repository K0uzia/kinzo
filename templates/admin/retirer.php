<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * « Retirer » un e-mail de la file : lien vers la page de confirmation (sans JavaScript) ; avec JavaScript, admin.js
 * ouvre la fenêtre de confirmation à la place (data-confirmer), focus rendu au lien à la fermeture.
 * @var array{id: int, sorte: string, destinataire: string} $message
 */
use App\Core\Csrf;

$id = (int) $message['id'];
?>
<a class="bouton-secondaire bouton--danger" href="/admin/e-mails/retirer/?id=<?= $id ?>" data-confirmer="retirer-<?= $id ?>">Retirer<span class="sr"> le message <?= $id ?></span></a>
<dialog class="fenetre admin-confirmer" id="retirer-<?= $id ?>" aria-labelledby="retirer-<?= $id ?>-titre">
  <h2 class="fenetre__titre" id="retirer-<?= $id ?>-titre">Retirer cet e-mail ?</h2>
  <p>« <?= e($message['sorte']) ?> » pour <?= e($message['destinataire']) ?> (message <?= $id ?>) sera effacé de la file sans être envoyé.</p>
  <form class="admin-confirmer__actions" method="post" action="/admin/e-mails/retirer/">
    <?= Csrf::field() ?>
    <input type="hidden" name="id" value="<?= $id ?>">
    <button class="bouton-secondaire" type="button" data-fenetre-fermer>Annuler</button>
    <button class="bouton bouton--danger" type="submit">Retirer</button>
  </form>
</dialog>
