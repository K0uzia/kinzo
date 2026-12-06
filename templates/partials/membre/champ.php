<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Champ texte de l'espace membre, ordre GOV.UK : libellé, aide, erreur, puis le champ (classes de modules/securite-formulaires).
 * partial('membre/champ', ['id' => 'i-pseudo', 'name' => 'pseudo', 'label' => 'Pseudo', 'value' => $v, 'autocomplete' => 'nickname',
 *                          'error' => $erreurs['pseudo'] ?? null]);
 * Facultatif : type (text), hint, required (vrai), facultatif (mention « facultatif » au libellé), inputmode,
 * brut (sans correcteur ni majuscule automatique, comme une adresse e-mail : pseudo),
 * invalide (champ en erreur sans message propre) et decrit (id du message global qui le décrit, connexion).
 * Premier champ en erreur de la page : autofocus.
 * @var string $id @var string $name @var string $label
 */
$type = isset($type) && is_string($type) ? $type : 'text';
$value = isset($value) && is_string($value) ? $value : '';
$hint = isset($hint) && is_string($hint) && $hint !== '' ? $hint : null;
$error = isset($error) && is_string($error) && $error !== '' ? $error : null;
$facultatif = !empty($facultatif);
$requis = !$facultatif && ($required ?? true);
$invalide = $error !== null || !empty($invalide);
$decrit = trim(($hint !== null ? "$id-aide " : '') . ($error !== null ? "$id-erreur " : '') . (isset($decrit) && is_string($decrit) ? $decrit : ''));
?>
<div class="champ">
  <label for="<?= e($id) ?>"><?= e($label) ?><?php if ($facultatif): ?> <span class="mbr-facultatif">(facultatif)</span><?php endif ?></label>
  <?php if ($hint !== null): ?><p class="champ-aide" id="<?= e($id) ?>-aide"><?= e($hint) ?></p><?php endif ?>
  <?php if ($error !== null): ?><p class="champ-erreur" id="<?= e($id) ?>-erreur"><svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true" focusable="false"><path d="M12 2a10 10 0 1 0 0 20 10 10 0 0 0 0-20Zm1 15h-2v-2h2Zm0-4h-2V7h2Z"/></svg><?= e($error) ?></p><?php endif ?>
  <input id="<?= e($id) ?>" name="<?= e($name) ?>" type="<?= e($type) ?>" value="<?= e($value) ?>"<?= isset($autocomplete) ? ' autocomplete="' . e((string) $autocomplete) . '"' : '' ?><?= isset($inputmode) ? ' inputmode="' . e((string) $inputmode) . '"' : '' ?><?= $type === 'email' || !empty($brut) ? ' spellcheck="false" autocapitalize="off"' : '' ?><?= $requis ? ' required' : '' ?><?= $decrit !== '' ? ' aria-describedby="' . e($decrit) . '"' : '' ?><?= $invalide ? ' aria-invalid="true"' : '' ?><?= autofocus_erreur($invalide) ?>>
</div>
