<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Suppression d'un compte sans JavaScript (/admin/membres/:pseudo/supprimer/) : carte centrée dans la coquille, même
 * formulaire que la fenêtre de la fiche.
 * @var array<string, mixed> $compte @var ?array{pseudo: string, demande_le: string, erreurs: array<string, string>} $suppression
 */
use App\Admin\MembresController;
use App\Core\View;

$fiche = MembresController::fiche((string) $compte['pseudo']);
?>
        <div class="kza-isolee">
          <p class="kza-isolee__surtitre">Membres</p>
          <h1 class="kza-isolee__titre">Supprimer le compte de <?= e((string) $compte['pseudo']) ?> ?</h1>
          <p>Seulement à sa demande écrite. Tout son historique part avec lui, sans retour possible ; il reçoit un e-mail qui le confirme.</p>
          <?= View::capture('admin/membre-suppression-form', ['compte' => $compte, 'suppression' => $suppression, 'depuis' => 'page', 'prefixe' => 'sup', 'annuler' => '<a class="btn btn--neutre" href="' . e($fiche) . '">Annuler</a>']) ?>
        </div>
