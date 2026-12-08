<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Saisie d'une note sur 5 en demi-étoiles (F38), sans script : dix boutons radio (0,5 à 5) puis « Sans note ».
 * Chaque demi-étoile est un vrai bouton radio (flèches du clavier, nom accessible « 3,5 sur 5 ») ; étoile pleine ou en
 * contour selon le choix (forme, pas seulement couleur), par :has() ; la valeur choisie s'écrit à côté (décor : le bouton
 * coché la porte déjà). Posé dans le formulaire de l'avis d'une saison (templates/avis/fiche.php).
 * @var string $id préfixe unique des champs @var ?int $valeur demi-points (1 à 10), null : sans note @var string $legende
 * Légende lue seulement : la carte qui porte les étoiles est déjà titrée « Ta note ».
 */
use App\Avis\Avis;

?>
          <fieldset class="etoiles-saisie" id="<?= e($id) ?>">
            <legend class="sr"><?= e($legende) ?></legend>
            <div class="etoiles-saisie__ligne">
              <span class="etoiles-saisie__etoiles">
<?php for ($n = 1; $n <= 10; $n++): ?>
                <label class="etoiles-saisie__demi<?= $n % 2 === 0 ? ' etoiles-saisie__demi--d' : '' ?>"><input type="radio" name="note" value="<?= $n ?>"<?= $valeur === $n ? ' checked' : '' ?>><span class="sr"><?= e(Avis::chiffre($n)) ?> sur 5</span></label>
<?php endfor ?>
              </span>
              <span class="etoiles-saisie__valeur" aria-hidden="true"></span>
            </div>
            <label class="avis-case etoiles-saisie__aucune"><input type="radio" name="note" value=""<?= $valeur === null ? ' checked' : '' ?>> Sans note</label>
          </fieldset>
