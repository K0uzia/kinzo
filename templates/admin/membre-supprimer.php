<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Suppression d'un compte sans JavaScript (/admin/membres/:pseudo/supprimer/) : page isolée et centrée, même formulaire
 * que la fenêtre de la fiche.
 * @var array<string, mixed> $compte @var ?array{pseudo: string, demande_le: string, erreurs: array<string, string>} $suppression
 * @var array<string, mixed> $zone
 */
use App\Admin\MembresController;
use App\Core\View;

$fiche = MembresController::fiche((string) $compte['pseudo']);
?>
<?= View::capture('admin/tete', ['courante' => $fiche . 'supprimer/', 'titre' => 'Supprimer ' . $compte['pseudo'], 'parent' => [MembresController::ADRESSE, 'Membres']]) ?>
<div class="mbr mbr--auth">
  <div class="mbr-carte">
    <p class="mbr-carte__surtitre">Membres</p>
    <h1 class="mbr-carte__titre">Supprimer le compte de <?= e((string) $compte['pseudo']) ?> ?</h1>
    <p>Seulement à sa demande écrite. Tout son historique part avec lui, sans retour possible ; il reçoit un e-mail qui le confirme.</p>
    <?= View::capture('admin/membre-suppression-form', ['compte' => $compte, 'suppression' => $suppression, 'depuis' => 'page', 'prefixe' => 'sup', 'annuler' => '<a class="bouton-secondaire" href="' . e($fiche) . '">Annuler</a>']) ?>
  </div>
</div>
<?= View::capture('admin/minuteur', ['zone' => $zone]) ?>
