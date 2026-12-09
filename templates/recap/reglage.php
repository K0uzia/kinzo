<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * « Qui voit mon récap » dans la rubrique Profil des Réglages (templates/membre/compte.php, même formulaire que la
 * visibilité du profil : App\Membre\Profil::valider) ; indépendant du profil, moi seul au départ (décision du 2026-12-09).
 * @var int $membre @var array<string, mixed> $saisie saisie rendue après un refus (recap_visibilite, _errors)
 */
use App\Recap\Recap;

$choix = is_string($saisie['recap_visibilite'] ?? null) ? $saisie['recap_visibilite'] : Recap::visibilite($membre);
$erreur = is_string($saisie['_errors']['recap_visibilite'] ?? null) ? $saisie['_errors']['recap_visibilite'] : null;
$alerte = '<svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true" focusable="false"><path d="M12 2a10 10 0 1 0 0 20 10 10 0 0 0 0-20Zm1 15h-2v-2h2Zm0-4h-2V7h2Z"/></svg>';
?>
          <fieldset class="mbr-choix" id="qui-voit-recap" aria-describedby="p-recap-aide<?= $erreur !== null ? ' p-recap-erreur' : '' ?>">
            <legend class="mbr-choix__titre">Qui voit ton récap</legend>
            <p class="champ-aide" id="p-recap-aide">Ton récap annuel, écran par écran. Ce choix ne dépend pas de celui de ton profil.</p>
            <?php if ($erreur !== null): ?><p class="champ-erreur" id="p-recap-erreur"><?= $alerte ?><?= e($erreur) ?></p><?php endif ?>
            <div class="mbr-cartes">
              <?php foreach (Recap::VISIBILITES as $valeur => [$libelle, $phrase]): ?>
              <div class="mbr-case mbr-case--radio mbr-case--carte">
                <input type="radio" id="p-recap-<?= e($valeur) ?>" name="recap_visibilite" value="<?= e($valeur) ?>" aria-describedby="p-recap-<?= e($valeur) ?>-aide"<?= $valeur === $choix ? ' checked' : '' ?>>
                <label for="p-recap-<?= e($valeur) ?>"><?= e($libelle) ?></label>
                <p class="champ-aide mbr-case__aide" id="p-recap-<?= e($valeur) ?>-aide"><?= e($phrase) ?></p>
              </div>
              <?php endforeach ?>
            </div>
          </fieldset>
