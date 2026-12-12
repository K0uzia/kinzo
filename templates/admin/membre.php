<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Fiche d'un compte dans l'administration (/admin/membres/:pseudo/) : état du compte seulement (adresse masquée, dates au
 * mois près), jamais son journal, ses listes ni ses amis. Actions notées au journal : renvoyer le lien de confirmation,
 * envoyer un lien de nouveau mot de passe ; « Supprimer ce compte » en zone séparée, confirmé dans une fenêtre (sans
 * JavaScript, sur une page), jamais pour un compte administrateur.
 * @var array<string, mixed> $compte @var ?array{pseudo: string, demande_le: string, erreurs: array<string, string>} $suppression
 * @var array<string, mixed> $zone
 */
use App\Admin\Format;
use App\Admin\MembresController;
use App\Core\Csrf;
use App\Core\View;

$f = $compte;
$fiche = MembresController::fiche((string) $f['pseudo']);
$minutes = (int) config('membres.reinitialisation_minutes', 60);
$heures = intdiv((int) config('membres.confirmation_minutes', 2880), 60);
$etat = match (true) {
    !$f['confirme'] => 'en attente de confirmation',
    $f['bloque'] !== null => 'connexion suspendue',
    $f['averti'] !== null => 'averti pour inactivité',
    default => 'confirmé',
};
?>
<?= View::capture('admin/tete', ['courante' => $fiche, 'titre' => (string) $f['pseudo'], 'parent' => [MembresController::ADRESSE, 'Membres']]) ?>
<div class="conteneur admin">
  <header class="admin__tete admin-compte">
    <span class="avatar admin-compte__avatar"><?php partial('avatar', ['avatar' => (string) $f['avatar']]) ?></span>
    <div class="admin-compte__texte">
      <h1><?= e((string) $f['pseudo']) ?></h1>
      <p class="admin__resume">Compte <?= (int) $f['id'] ?>, <?= e($etat) ?>.</p>
    </div>
  </header>

  <section class="admin-bloc" aria-labelledby="t-compte">
    <h2 id="t-compte">Le compte</h2>
    <dl class="admin-dl admin-dl--large">
      <div><dt>Adresse e-mail</dt><dd><?= e((string) $f['adresse']) ?></dd></div>
      <div><dt>Inscrit</dt><dd>en <?= e(Format::mois((string) $f['inscrit'])) ?></dd></div>
      <div><dt>Confirmé</dt><dd><?= View::capture('admin/pastille', $f['confirme'] ? ['ton' => 'succes', 'texte' => 'Oui'] : ['ton' => 'attention', 'texte' => 'Pas encore']) ?></dd></div>
      <div><dt>Dernière connexion</dt><dd><?= $f['connexion'] !== null ? 'en ' . e(Format::mois((string) $f['connexion'])) : 'jamais' ?></dd></div>
<?php if ($f['bloque'] !== null): ?>
      <div><dt>Connexion suspendue</dt><dd>jusqu'au <?= e(Format::moment((string) $f['bloque'])) ?> (trop d'essais)</dd></div>
<?php endif ?>
<?php if ($f['averti'] !== null): ?>
      <div><dt>Averti pour inactivité</dt><dd>le <?= e(Format::jour((string) $f['averti'])) ?>, suppression prévue le <?= e(Format::jour((string) $f['suppression'])) ?> sans connexion d'ici là</dd></div>
<?php endif ?>
      <div><dt>Rôle</dt><dd><?= $f['admin'] ? 'administrateur' : 'membre' ?></dd></div>
    </dl>
    <p class="admin-note">Son journal, ses notes, ses listes, ses amis et son Wrapped ne se voient pas d'ici, et personne ne se connecte à sa place.</p>
  </section>

  <section class="admin-bloc" id="actions" aria-labelledby="t-actions">
    <h2 id="t-actions">L'aider</h2>
    <ul class="admin-aides">
<?php if (!$f['confirme']): ?>
      <li class="admin-aide">
        <p>Il n'a pas reçu l'e-mail de confirmation : un nouveau lien part à son adresse (valable <?= $heures ?> heures), l'ancien ne marche plus.</p>
        <form method="post" action="<?= e($fiche) ?>confirmation/">
          <?= Csrf::field() ?>
          <input type="hidden" name="compte" value="<?= (int) $f['id'] ?>">
          <button class="bouton-secondaire" type="submit">Renvoyer le lien de confirmation</button>
        </form>
      </li>
<?php endif ?>
      <li class="admin-aide">
        <p>Il a oublié son mot de passe : un lien part à son adresse (valable <?= $minutes ?> minutes), il choisit lui-même le nouveau.</p>
        <form method="post" action="<?= e($fiche) ?>mot-de-passe/">
          <?= Csrf::field() ?>
          <input type="hidden" name="compte" value="<?= (int) $f['id'] ?>">
          <button class="bouton-secondaire" type="submit">Envoyer un lien de nouveau mot de passe</button>
        </form>
      </li>
    </ul>
  </section>

  <section class="admin-bloc admin-danger" id="supprimer" aria-labelledby="t-supprimer">
    <h2 id="t-supprimer">Supprimer ce compte</h2>
<?php if ($f['admin']): ?>
    <p>Compte administrateur : il ne se supprime pas d'ici.</p>
<?php else: ?>
    <p>Seulement à sa demande écrite (e-mail ou lettre). Tout son historique part avec lui, sans retour possible, comme s'il le supprimait lui-même ; il reçoit un e-mail qui le confirme.</p>
<?php if ($suppression !== null): ?>
    <?= View::capture('admin/membre-suppression-form', ['compte' => $f, 'suppression' => $suppression, 'depuis' => 'fiche', 'prefixe' => 'sup', 'annuler' => '<a class="bouton-secondaire" href="' . e($fiche) . '">Annuler</a>']) ?>
<?php else: ?>
    <a class="bouton-secondaire bouton--danger" href="<?= e($fiche) ?>supprimer/" data-confirmer="supprimer-compte">Supprimer ce compte</a>
    <dialog class="fenetre admin-confirmer" id="supprimer-compte" aria-labelledby="supprimer-compte-titre">
      <h2 class="fenetre__titre" id="supprimer-compte-titre">Supprimer le compte de <?= e((string) $f['pseudo']) ?> ?</h2>
      <p>Tout son historique part avec lui, sans retour possible.</p>
      <?= View::capture('admin/membre-suppression-form', ['compte' => $f, 'suppression' => null, 'depuis' => 'fiche', 'prefixe' => 'fen', 'annuler' => '<button class="bouton-secondaire" type="button" data-fenetre-fermer>Annuler</button>']) ?>
    </dialog>
<?php endif ?>
<?php endif ?>
  </section>
</div>
<?= View::capture('admin/minuteur', ['zone' => $zone]) ?>
