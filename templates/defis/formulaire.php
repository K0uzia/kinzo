<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Champs d'un défi de membre. Création ($complet) : nom, description, premier et dernier jour, ce qui se compte et
 * l'objectif, type, genre, base (aucune, un Incontournable, une de ses listes), qui le voit, case du profil.
 * Modification : nom, description, qui le voit, case du profil (la règle ne change plus). « Toi seul » par défaut : jamais
 * public sans le choisir. Erreurs en texte, reliées au champ (aria-describedby, aria-invalid), premier champ en erreur
 * mis au point (autofocus_erreur).
 * @var string $prefixe @var array<string, mixed> $valeurs @var array<string, string> $erreurs @var bool $complet
 * @var list<array<string, mixed>> $listes ses listes perso (création)
 */
use App\Communaute\ListesPerso;
use App\Core\View;
use App\Defis\Defis;
use App\Listes\Listes;

$v = static fn (string $cle): string => is_string($valeurs[$cle] ?? null) ? $valeurs[$cle] : '';
$visibilite = isset(ListesPerso::VISIBILITES[$v('visibilite')]) ? $v('visibilite') : 'prive';
$surProfil = array_key_exists('sur_profil', $valeurs) ? in_array($valeurs['sur_profil'], ['1', 1, true], true) : true;
// Champ simple : libellé, aide, erreur, contrôle (déjà écrit, attributs d'accessibilité ajoutés ici).
$champ = static function (string $nom, string $libelle, string $aide, string $controle) use ($prefixe, $erreurs): string {
    $id = $prefixe . '-' . $nom;
    $erreur = $erreurs[$nom] ?? null;
    $decrit = trim(($aide !== '' ? $id . '-aide ' : '') . ($erreur !== null ? $id . '-erreur' : ''));
    $attributs = ' id="' . e($id) . '"' . ($decrit !== '' ? ' aria-describedby="' . e($decrit) . '"' : '') . ($erreur !== null ? ' aria-invalid="true"' . autofocus_erreur(true) : '');
    return '<div class="champ"><label for="' . e($id) . '">' . e($libelle) . '</label>'
        . ($aide !== '' ? '<p class="champ-aide" id="' . e($id) . '-aide">' . e($aide) . '</p>' : '')
        . ($erreur !== null ? '<p class="champ-erreur" id="' . e($id) . '-erreur">' . e($erreur) . '</p>' : '')
        . preg_replace('/^<(input|select|textarea)/', '<$1' . $attributs, $controle, 1) . '</div>';
};
$options = static function (array $choix, string $courant): string {
    $html = '';
    foreach ($choix as $valeur => $libelle) {
        $html .= '<option value="' . e((string) $valeur) . '"' . ((string) $valeur === $courant ? ' selected' : '') . '>' . e((string) $libelle) . '</option>';
    }
    return $html;
};
?>
<?php partial('membre/champ', ['id' => $prefixe . '-nom', 'name' => 'nom', 'label' => 'Nom du défi', 'value' => $v('nom'), 'autocomplete' => 'off',
    'hint' => Defis::NOM_MAX . ' caractères au plus. Par exemple : Marathon Ghibli.', 'error' => $erreurs['nom'] ?? null]) ?>
<?= $champ('description', 'Description (facultatif)', 'Le thème, la règle du jeu, une provocation amicale. ' . Defis::DESCRIPTION_MAX . ' caractères au plus.',
    '<textarea name="description" rows="3" maxlength="' . Defis::DESCRIPTION_MAX . '">' . e($v('description')) . '</textarea>') ?>
<?php if ($complet):
    $aujourdhui = date('Y-m-d');
    $genres = ['' => 'Tous les genres'] + array_map(static fn (array $g): string => (string) $g[0], (array) config('tmdb.genres_filtre', []));
    $bases = ['' => 'Aucune : tout titre du type et du genre choisis'];
    foreach (Listes::definitions() as $slug => $def) {
        $bases['inc:' . $slug] = 'Incontournable : ' . $def['nom'];
    }
    foreach ($listes as $l) {
        $bases['liste:' . $l['id']] = 'Ma liste : ' . $l['nom'];
    }
?>
<div class="defi-form__ligne">
<?= $champ('debut', 'Premier jour', '', '<input name="debut" type="date" required min="' . e($aujourdhui) . '" value="' . e($v('debut') !== '' ? $v('debut') : $aujourdhui) . '">') ?>
<?= $champ('fin', 'Dernier jour', 'Compris dans le défi.', '<input name="fin" type="date" required min="' . e($aujourdhui) . '" value="' . e($v('fin') !== '' ? $v('fin') : date('Y-m-d', strtotime('+30 days'))) . '">') ?>
</div>
<div class="defi-form__ligne">
<?= $champ('objectif', 'Objectif', 'Un nombre de 1 à ' . Defis::OBJECTIF_MAX . '.', '<input name="objectif" type="number" inputmode="numeric" required min="1" max="' . Defis::OBJECTIF_MAX . '" step="1" value="' . e($v('objectif') !== '' ? $v('objectif') : '10') . '">') ?>
<?= $champ('mesure', 'Ce qui se compte', '', '<select name="mesure">' . $options(['titres' => 'Titres vus', 'episodes' => 'Épisodes vus', 'heures' => 'Heures devant l\'écran'], $v('mesure') !== '' ? $v('mesure') : 'titres') . '</select>') ?>
</div>
<div class="defi-form__ligne">
<?= $champ('type', 'Type', '', '<select name="type">' . $options(['' => 'Films, séries et anime', 'film' => 'Films', 'serie' => 'Séries', 'anime' => 'Anime'], $v('type')) . '</select>') ?>
<?= $champ('genre', 'Genre', '', '<select name="genre">' . $options($genres, $v('genre')) . '</select>') ?>
</div>
<?= $champ('base', 'Titres de quelle liste ?', 'Facultatif. Avec une liste, seuls ses titres comptent, et tes amis les cochent depuis la page du défi.', '<select name="base">' . $options($bases, $v('base')) . '</select>') ?>
<?php endif ?>
<fieldset class="liste-form__visibilite"<?= isset($erreurs['visibilite']) ? ' aria-describedby="' . e($prefixe) . '-visibilite-erreur"' : '' ?>>
  <legend>Qui le voit ?</legend>
<?php if (isset($erreurs['visibilite'])): ?>
  <p class="champ-erreur" id="<?= e($prefixe) ?>-visibilite-erreur"><?= e($erreurs['visibilite']) ?></p>
<?php endif ?>
<?php foreach (ListesPerso::VISIBILITES as $valeur => [$libelle]): ?>
  <label class="liste-form__choix"><input type="radio" name="visibilite" value="<?= e($valeur) ?>"<?= $valeur === $visibilite ? ' checked' : '' ?><?= isset($erreurs['visibilite']) && $valeur === $visibilite ? autofocus_erreur(true) : '' ?>><span class="liste-form__choix-texte"><span class="liste-form__choix-nom"><?= View::capture('communaute/visibilite', ['visibilite' => $valeur]) ?></span><span class="liste-form__choix-phrase"><?= e(['prive' => 'Personne d\'autre ne le voit.', 'amis' => 'Tes amis le voient et peuvent le rejoindre.', 'public' => 'Tout membre connecté le voit, le rejoint et le vote.'][$valeur]) ?></span></span></label>
<?php endforeach ?>
  <p class="champ-aide liste-form__conditions">Un défi ouvert à tous les membres suit les <a class="lien" href="/mentions/#publier">conditions de publication</a> : tout membre peut le signaler.</p>
</fieldset>
<label class="liste-form__case"><input type="checkbox" name="sur_profil" value="1"<?= $surProfil ? ' checked' : '' ?>> Le montrer sur mon profil, à qui peut le voir</label>
