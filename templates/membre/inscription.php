<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Inscription d'un membre, ou confirmation d'envoi (?envoye=1 : même page que l'adresse soit nouvelle ou non).
 * @var array<string, mixed> $ancien @var array<string, string> $erreurs @var bool $envoye @var list<array{message: string, type: string}> $flashes
 * @var ?string $retour page d'où vient le visiteur (chemin local validé), gardée jusqu'à la connexion ou la confirmation
 * Facultatif : ?array $geste (geste demandé sur une fiche, App\Suivi\GesteAttente : champ caché du formulaire),
 * ?string $annonce (phrase qui dit que ce geste sera fait à la confirmation, avant et après l'envoi).
 */
use App\Core\FormGuard;
use App\Membre\MembreMails as M;

$v = static fn (string $k): string => is_string($ancien[$k] ?? null) ? $ancien[$k] : '';
$heures = intdiv((int) config('membres.confirmation_minutes', 2880), 60);
$erreur = is_string($ancien['_error'] ?? null) ? $ancien['_error'] : ($erreurs !== [] && !isset($erreurs['_']) ? 'Ton compte n\'est pas créé : corrige les champs signalés.' : null);
$ageErreur = $erreurs['age'] ?? null;
$retour = isset($retour) && is_string($retour) ? $retour : null;
$connexion = M::chemin('connexion/') . ($retour !== null ? '?retour=' . rawurlencode($retour) : '');
$geste = isset($geste) && is_array($geste) ? $geste : null;
$annonce = isset($annonce) && is_string($annonce) ? $annonce : null;
?>
<div class="mbr mbr--auth">
<?php if ($envoye): ?>
  <div class="mbr-carte" role="status">
    <p class="mbr-carte__surtitre">Ton compte</p>
    <h1 class="mbr-carte__titre">Regarde tes e-mails</h1>
    <p class="mbr-carte__intro">Si cette adresse peut recevoir un compte, un lien de confirmation vient d'y partir. Ouvre-le dans les <?= $heures ?> heures puis tape ton mot de passe : ton compte sera actif.</p>
<?php if ($annonce !== null): ?>
    <p class="mbr-carte__intro"><?= e($annonce) ?></p>
<?php endif ?>
    <ul class="mbr-etapes">
      <li>Pense à regarder les indésirables.</li>
      <li>Rien reçu après quelques minutes ? Connecte-toi : un nouveau lien partira.</li>
    </ul>
    <a class="bouton-secondaire bouton--plein" href="<?= e($connexion) ?>">Aller à la connexion</a>
  </div>
<?php else: ?>
  <div class="mbr-carte mbr-carte--large">
    <p class="mbr-carte__surtitre">Ton compte</p>
    <h1 class="mbr-carte__titre">Créer ton compte</h1>
    <p class="mbr-carte__intro">Ton journal de films, séries et anime, au même endroit. Tous les champs sont obligatoires.</p>
<?php if ($annonce !== null): ?>
    <p class="mbr-carte__intro"><?= e($annonce) ?></p>
<?php endif ?>
    <?php partial('membre/messages', ['flashes' => $flashes, 'erreur' => $erreur]) ?>
    <form class="mbr-form" method="post" action="<?= e(M::chemin('inscription/')) ?>" novalidate>
      <?= FormGuard::fields('membre-inscription') ?>
      <?php if ($retour !== null): ?><input type="hidden" name="retour" value="<?= e($retour) ?>"><?php endif ?>
      <?php if ($geste !== null): ?><input type="hidden" name="geste" value="<?= e(\App\Suivi\GesteAttente::valeur($geste)) ?>"><?php endif ?>
      <?php partial('membre/champ', ['id' => 'i-pseudo', 'name' => 'pseudo', 'label' => 'Pseudo', 'value' => $v('pseudo'), 'autocomplete' => 'nickname', 'brut' => true, 'hint' => '3 à 20 caractères : lettres sans accent, chiffres ou _. Tes amis te trouvent avec.', 'error' => $erreurs['pseudo'] ?? null]) ?>
      <?php partial('membre/champ', ['id' => 'i-email', 'name' => 'email', 'label' => 'Adresse e-mail', 'type' => 'email', 'value' => $v('email'), 'autocomplete' => 'email', 'hint' => 'Un lien de confirmation y part. Personne d\'autre ne la voit.', 'error' => $erreurs['email'] ?? null]) ?>
      <?php partial('password', ['id' => 'i-mdp', 'name' => 'password', 'label' => 'Mot de passe', 'autocomplete' => 'new-password', 'hint' => 'Une courte phrase de plusieurs mots : facile à retenir, dure à deviner.', 'force' => true, 'identifiantId' => 'i-email', 'error' => $erreurs['password'] ?? null]) ?>
      <div class="mbr-case<?= $ageErreur !== null ? ' mbr-case--erreur' : '' ?>">
        <?php if ($ageErreur !== null): ?><p class="champ-erreur" id="i-age-erreur"><svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true" focusable="false"><path d="M12 2a10 10 0 1 0 0 20 10 10 0 0 0 0-20Zm1 15h-2v-2h2Zm0-4h-2V7h2Z"/></svg><?= e($ageErreur) ?></p><?php endif ?>
        <input type="checkbox" id="i-age" name="age" value="1" required<?= $v('age') === '1' ? ' checked' : '' ?><?= $ageErreur !== null ? ' aria-invalid="true" aria-describedby="i-age-erreur"' : '' ?><?= autofocus_erreur($ageErreur !== null) ?>>
        <label for="i-age">J'ai 15 ans ou plus</label>
      </div>
      <p class="mbr-mention">Tes données servent seulement à faire marcher ton compte. Tu peux les télécharger ou supprimer ton compte quand tu veux. <a href="<?= e((string) config('membres.confidentialite', '/confidentialite/')) ?>">Politique de confidentialité</a></p>
      <button class="bouton bouton--plein" type="submit">Créer mon compte</button>
    </form>
    <p class="mbr-carte__bas">Déjà un compte&nbsp;? <a href="<?= e($connexion) ?>">Se connecter</a></p>
  </div>
<?php endif ?>
</div>
