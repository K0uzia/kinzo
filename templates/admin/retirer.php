<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * « Retirer » un e-mail de la file : lien vers la page de confirmation (sans JavaScript) ; avec JavaScript, admin.js
 * ouvre la fenêtre de confirmation à la place (data-confirmer), focus rendu au lien à la fermeture.
 * @var array{id: int, sorte: string, destinataire: string} $message
 */
use App\Admin\Icones;
use App\Core\Csrf;

$id = (int) $message['id'];
?>
<a class="btn btn--neutre btn--petit" href="/admin/e-mails/retirer/?id=<?= $id ?>" data-confirmer="retirer-<?= $id ?>"><?= Icones::svg('corbeille') ?>Retirer<span class="adm-masque"> le message <?= $id ?></span></a>
<dialog class="adm-dialogue" id="retirer-<?= $id ?>" aria-labelledby="retirer-<?= $id ?>-titre">
  <h2 class="adm-dialogue__titre" id="retirer-<?= $id ?>-titre">Retirer cet e-mail ?</h2>
  <p>« <?= e($message['sorte']) ?> » pour <span class="adm-mono"><?= e($message['destinataire']) ?></span> (message <?= $id ?>) sera effacé de la file sans être envoyé.</p>
  <form class="kza-actions" method="post" action="/admin/e-mails/retirer/">
    <?= Csrf::field() ?>
    <input type="hidden" name="id" value="<?= $id ?>">
    <button class="btn btn--neutre" type="button" data-fenetre-fermer>Annuler</button>
    <button class="btn btn--danger" type="submit">Retirer</button>
  </form>
</dialog>
