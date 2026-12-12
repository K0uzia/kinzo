<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Formulaire de suppression d'un compte à la demande écrite du membre : pseudo retapé à l'identique et date de la demande.
 * Servi dans la fenêtre de la fiche (JavaScript), dans la fiche elle-même après une erreur, et sur la page de
 * confirmation sans JavaScript ($depuis 'page'). Erreurs reliées à leur champ (aria-describedby, aria-invalid).
 * @var array<string, mixed> $compte @var ?array{pseudo: string, demande_le: string, erreurs: array<string, string>} $suppression
 * @var string $depuis 'fiche' ou 'page' @var string $prefixe préfixe des identifiants @var string $annuler bouton ou lien d'annulation (HTML)
 */
use App\Admin\MembresController;
use App\Core\Csrf;

$erreurs = $suppression['erreurs'] ?? [];
$icone = '<svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true" focusable="false"><path d="M12 2a10 10 0 1 0 0 20 10 10 0 0 0 0-20Zm1 15h-2v-2h2Zm0-4h-2V7h2Z"/></svg>';
$p = $prefixe;
$premiere = isset($erreurs['pseudo']) ? 'pseudo' : (isset($erreurs['demande_le']) ? 'demande_le' : null);
?>
<form class="admin-form admin-suppression" method="post" action="<?= e(MembresController::fiche((string) $compte['pseudo'])) ?>supprimer/" novalidate>
  <?= Csrf::field() ?>
  <input type="hidden" name="compte" value="<?= (int) $compte['id'] ?>">
  <input type="hidden" name="depuis" value="<?= e($depuis) ?>">
  <div class="champ">
    <label for="<?= $p ?>-pseudo">Tape son pseudo pour confirmer</label>
    <p class="champ-aide" id="<?= $p ?>-pseudo-aide">À l'identique : <strong><?= e((string) $compte['pseudo']) ?></strong>.</p>
<?php if (isset($erreurs['pseudo'])): ?>
    <p class="champ-erreur" id="<?= $p ?>-pseudo-erreur"><?= $icone ?><?= e($erreurs['pseudo']) ?></p>
<?php endif ?>
    <input id="<?= $p ?>-pseudo" name="pseudo" type="text" autocomplete="off" spellcheck="false" autocapitalize="none" required maxlength="40" value="<?= e((string) ($suppression['pseudo'] ?? '')) ?>" aria-describedby="<?= $p ?>-pseudo-aide<?= isset($erreurs['pseudo']) ? ' ' . $p . '-pseudo-erreur' : '' ?>"<?= isset($erreurs['pseudo']) ? ' aria-invalid="true"' : '' ?><?= $premiere === 'pseudo' ? ' autofocus' : '' ?>>
  </div>
  <div class="champ">
    <label for="<?= $p ?>-date">Date de sa demande écrite</label>
    <p class="champ-aide" id="<?= $p ?>-date-aide">Le jour de son e-mail ou de sa lettre, gardé au journal.</p>
<?php if (isset($erreurs['demande_le'])): ?>
    <p class="champ-erreur" id="<?= $p ?>-date-erreur"><?= $icone ?><?= e($erreurs['demande_le']) ?></p>
<?php endif ?>
    <input id="<?= $p ?>-date" name="demande_le" type="date" autocomplete="off" required max="<?= e(date('Y-m-d')) ?>" value="<?= e((string) ($suppression['demande_le'] ?? '')) ?>" aria-describedby="<?= $p ?>-date-aide<?= isset($erreurs['demande_le']) ? ' ' . $p . '-date-erreur' : '' ?>"<?= isset($erreurs['demande_le']) ? ' aria-invalid="true"' : '' ?><?= $premiere === 'demande_le' ? ' autofocus' : '' ?>>
  </div>
  <div class="admin-confirmer__actions">
    <?= $annuler ?>
    <button class="bouton bouton--danger" type="submit">Supprimer le compte</button>
  </div>
</form>
