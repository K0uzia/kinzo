<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/** Connexion d'un membre. @var array<string, mixed> $ancien @var string|null $retour @var list<array{message: string, type: string}> $flashes */
use App\Core\FormGuard;
use App\Membre\MembreMails as M;

$erreur = is_string($ancien['_error'] ?? null) ? $ancien['_error'] : null;
// Adresse ou mot de passe refusés : les deux champs en erreur, décrits par le même message (on ne dit jamais lequel).
$refus = $erreur === App\Membre\MembreAuth::ECHEC_CONNEXION;
// Autre refus (page restée ouverte, trop d'essais) : le focus va au mot de passe à retaper.
$focusMdp = $erreur !== null && !$refus;
?>
<div class="mbr mbr--auth">
  <div class="mbr-carte">
    <p class="mbr-carte__surtitre">Ton compte</p>
    <h1 class="mbr-carte__titre">Connexion</h1>
    <p class="mbr-carte__intro">Connecte-toi pour retrouver ta liste et cocher l'épisode suivant.</p>
    <?php partial('membre/messages', ['flashes' => $flashes, 'erreur' => $erreur, 'info' => $ancien['_info'] ?? null, 'id' => 'c-erreur']) ?>
    <form class="mbr-form" method="post" action="<?= e(M::chemin('connexion/')) ?>" novalidate>
      <?= FormGuard::fields('membre-connexion') ?>
      <?php if ($retour !== null): ?><input type="hidden" name="retour" value="<?= e($retour) ?>"><?php endif ?>
      <?php partial('membre/champ', ['id' => 'c-email', 'name' => 'email', 'label' => 'Adresse e-mail', 'type' => 'email', 'value' => (string) ($ancien['email'] ?? ''), 'autocomplete' => 'username', 'invalide' => $refus, 'decrit' => $refus ? 'c-erreur' : null]) ?>
      <?php partial('password', ['id' => 'c-mdp', 'name' => 'password', 'label' => 'Mot de passe', 'autocomplete' => 'current-password', 'forgotUrl' => M::chemin('mot-de-passe-oublie/'), 'invalide' => $refus || $focusMdp, 'decrit' => $erreur !== null ? 'c-erreur' : null]) ?>
      <button class="bouton bouton--plein" type="submit">Se connecter</button>
    </form>
    <p class="mbr-carte__bas">Pas encore de compte ? <a href="<?= e(M::chemin('inscription/')) ?>">Créer ton compte</a></p>
  </div>
</div>
