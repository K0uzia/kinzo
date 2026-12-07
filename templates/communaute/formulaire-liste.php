<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Champs d'une liste perso (création et modification) : nom, description, qui la voit (trois choix, « Toi seul » par
 * défaut : jamais publique sans le choisir), case « La montrer sur mon profil ». Erreurs en texte, reliées au champ
 * (aria-describedby, aria-invalid). « Tous les membres » renvoie aux conditions de publication.
 * @var string $prefixe préfixe des identifiants (nouvelle, modifier) @var array<string, mixed> $valeurs
 * @var array<string, string> $erreurs
 */
use App\Communaute\ListesPerso;
use App\Core\View;

$v = static fn (string $cle): string => is_string($valeurs[$cle] ?? null) ? $valeurs[$cle] : '';
$visibilite = isset(ListesPerso::VISIBILITES[$v('visibilite')]) ? $v('visibilite') : 'prive';
$surProfil = array_key_exists('sur_profil', $valeurs) ? in_array($valeurs['sur_profil'], ['1', 1, true], true) : true;
?>
<?php partial('membre/champ', ['id' => $prefixe . '-nom', 'name' => 'nom', 'label' => 'Nom de la liste', 'value' => $v('nom'), 'autocomplete' => 'off',
    'hint' => ListesPerso::NOM_MAX . ' caractères au plus.', 'error' => $erreurs['nom'] ?? null]) ?>
<div class="champ">
  <label for="<?= e($prefixe) ?>-description">Description <span class="mbr-facultatif">(facultatif)</span></label>
  <p class="champ-aide" id="<?= e($prefixe) ?>-description-aide">Ce qui réunit ces titres, en une ou deux phrases. <?= ListesPerso::DESCRIPTION_MAX ?> caractères au plus.</p>
<?php if (isset($erreurs['description'])): ?>
  <p class="champ-erreur" id="<?= e($prefixe) ?>-description-erreur"><?= e($erreurs['description']) ?></p>
<?php endif ?>
  <textarea id="<?= e($prefixe) ?>-description" name="description" rows="3" maxlength="<?= ListesPerso::DESCRIPTION_MAX ?>" aria-describedby="<?= e($prefixe) ?>-description-aide<?= isset($erreurs['description']) ? ' ' . e($prefixe) . '-description-erreur' : '' ?>"<?= isset($erreurs['description']) ? ' aria-invalid="true"' . autofocus_erreur(true) : '' ?>><?= e($v('description')) ?></textarea>
</div>
<fieldset class="liste-form__visibilite">
  <legend>Qui la voit ?</legend>
<?php foreach (ListesPerso::VISIBILITES as $valeur => [$libelle, $phrase]): ?>
  <label class="liste-form__choix"><input type="radio" name="visibilite" value="<?= e($valeur) ?>"<?= $valeur === $visibilite ? ' checked' : '' ?>><span class="liste-form__choix-texte"><span class="liste-form__choix-nom"><?= View::capture('communaute/visibilite', ['visibilite' => $valeur]) ?></span><span class="liste-form__choix-phrase"><?= e($phrase) ?></span></span></label>
<?php endforeach ?>
  <p class="champ-aide liste-form__conditions">Une liste ouverte à tous les membres suit les <a class="lien" href="/mentions/#publier">conditions de publication</a> : tout membre peut la signaler.</p>
</fieldset>
<label class="liste-form__case"><input type="checkbox" name="sur_profil" value="1"<?= $surProfil ? ' checked' : '' ?>> La montrer sur mon profil, à qui peut la voir</label>
