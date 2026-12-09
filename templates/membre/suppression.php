<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/** Suppression du compte. @var array<string, mixed> $membre @var array<string, string> $erreurs @var list<array{message: string, type: string}> $flashes */
use App\Core\Csrf;
use App\Membre\MembreMails as M;

$cocheErreur = $erreurs['confirmer'] ?? null;
?>
<div class="mbr mbr--auth">
<?php partial('ariane', ['etapes' => [['/', 'Accueil'], [M::page(), 'Réglages'], [M::chemin('suppression/'), 'Supprimer mon compte']]]) ?>
  <div class="mbr-carte">
    <p class="mbr-carte__surtitre">Ton compte</p>
    <h1 class="mbr-carte__titre">Supprimer mon compte</h1>
    <p class="mbr-carte__intro">Ton compte, ton profil et tout ton historique (vus, notes, listes) seront supprimés définitivement. Tu peux d'abord <a href="<?= e(M::chemin('mes-donnees.json')) ?>" download>télécharger tes données</a>.</p>
    <?php partial('membre/messages', ['flashes' => $flashes, 'erreur' => $erreurs['_'] ?? null]) ?>
    <form class="mbr-form" method="post" action="<?= e(M::chemin('suppression/')) ?>" novalidate>
      <?= Csrf::field('membre-suppression') ?>
      <?php partial('password', ['id' => 's-mdp', 'name' => 'password', 'label' => 'Mot de passe', 'autocomplete' => 'current-password', 'hint' => 'Pour confirmer que c\'est bien toi.', 'error' => $erreurs['password'] ?? null]) ?>
      <div class="mbr-case<?= $cocheErreur !== null ? ' mbr-case--erreur' : '' ?>">
        <?php if ($cocheErreur !== null): ?><p class="champ-erreur" id="s-confirmer-erreur"><svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true" focusable="false"><path d="M12 2a10 10 0 1 0 0 20 10 10 0 0 0 0-20Zm1 15h-2v-2h2Zm0-4h-2V7h2Z"/></svg><?= e($cocheErreur) ?></p><?php endif ?>
        <input type="checkbox" id="s-confirmer" name="confirmer" value="1" required<?= $cocheErreur !== null ? ' aria-invalid="true" aria-describedby="s-confirmer-erreur"' : '' ?><?= autofocus_erreur($cocheErreur !== null) ?>>
        <label for="s-confirmer">Je comprends que la suppression est définitive.</label>
      </div>
      <div class="mbr-actions">
        <button class="bouton bouton--danger" type="submit">Supprimer définitivement</button>
        <a class="lien" href="<?= e(M::page()) ?>">Garder mon compte</a>
      </div>
    </form>
  </div>
</div>
