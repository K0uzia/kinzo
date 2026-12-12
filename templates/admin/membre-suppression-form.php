<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Formulaire de suppression d'un compte à la demande écrite du membre : pseudo retapé à l'identique et date de la demande.
 * Servi dans la fenêtre de la fiche (JavaScript), dans la fiche elle-même après une erreur, et sur la page de
 * confirmation sans JavaScript ($depuis 'page'). Erreurs reliées à leur champ (aria-describedby, aria-invalid).
 * @var array<string, mixed> $compte @var ?array{pseudo: string, demande_le: string, erreurs: array<string, string>} $suppression
 * @var string $depuis 'fiche' ou 'page' @var string $prefixe préfixe des identifiants @var string $annuler bouton ou lien d'annulation (HTML)
 */
use App\Admin\Icones;
use App\Admin\MembresController;
use App\Core\Csrf;

$erreurs = $suppression['erreurs'] ?? [];
$icone = Icones::svg('erreur');
$p = $prefixe;
$premiere = isset($erreurs['pseudo']) ? 'pseudo' : (isset($erreurs['demande_le']) ? 'demande_le' : null);
?>
<form class="adm-pile" method="post" action="<?= e(MembresController::fiche((string) $compte['pseudo'])) ?>supprimer/" novalidate>
  <?= Csrf::field() ?>
  <input type="hidden" name="compte" value="<?= (int) $compte['id'] ?>">
  <input type="hidden" name="depuis" value="<?= e($depuis) ?>">
  <div class="adm-champ">
    <label class="adm-champ__libelle" for="<?= $p ?>-pseudo">Tape son pseudo pour confirmer</label>
    <span class="adm-champ__aide" id="<?= $p ?>-pseudo-aide">À l'identique : <strong><?= e((string) $compte['pseudo']) ?></strong>.</span>
<?php if (isset($erreurs['pseudo'])): ?>
    <span class="adm-champ__erreur" id="<?= $p ?>-pseudo-erreur"><?= $icone ?><?= e($erreurs['pseudo']) ?></span>
<?php endif ?>
    <input class="adm-saisie" id="<?= $p ?>-pseudo" name="pseudo" type="text" autocomplete="off" spellcheck="false" autocapitalize="none" required maxlength="40" value="<?= e((string) ($suppression['pseudo'] ?? '')) ?>" aria-describedby="<?= $p ?>-pseudo-aide<?= isset($erreurs['pseudo']) ? ' ' . $p . '-pseudo-erreur' : '' ?>"<?= isset($erreurs['pseudo']) ? ' aria-invalid="true"' : '' ?><?= $premiere === 'pseudo' ? ' autofocus' : '' ?>>
  </div>
  <div class="adm-champ">
    <label class="adm-champ__libelle" for="<?= $p ?>-date">Date de sa demande écrite</label>
    <span class="adm-champ__aide" id="<?= $p ?>-date-aide">Le jour de son e-mail ou de sa lettre, gardé au journal.</span>
<?php if (isset($erreurs['demande_le'])): ?>
    <span class="adm-champ__erreur" id="<?= $p ?>-date-erreur"><?= $icone ?><?= e($erreurs['demande_le']) ?></span>
<?php endif ?>
    <input class="adm-saisie" id="<?= $p ?>-date" name="demande_le" type="date" autocomplete="off" required max="<?= e(date('Y-m-d')) ?>" value="<?= e((string) ($suppression['demande_le'] ?? '')) ?>" aria-describedby="<?= $p ?>-date-aide<?= isset($erreurs['demande_le']) ? ' ' . $p . '-date-erreur' : '' ?>"<?= isset($erreurs['demande_le']) ? ' aria-invalid="true"' : '' ?><?= $premiere === 'demande_le' ? ' autofocus' : '' ?>>
  </div>
  <div class="kza-actions">
    <?= $annuler ?>
    <button class="btn btn--danger" type="submit">Supprimer le compte</button>
  </div>
</form>
