<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Membres de l'administration (/admin/membres/, maquette docs/maquettes/admin/README.md, « Membres (utile) ») : totaux,
 * puis la recherche d'un compte (point focal). Aucune liste de comptes, ni triable, ni exportable. La recherche part en
 * POST : une adresse e-mail n'entre jamais dans l'adresse d'une page.
 * @var array{confirmes: int, attente: int, actifs7: int, actifs30: int, semaine: int, avertis: ?int, ceMois: ?int} $chiffres
 * @var ?array{valeur: string, erreur: string} $recherche @var array<string, mixed> $zone
 */
use App\Core\Csrf;
use App\Core\View;

$jours = (int) config('membres.non_confirmes_jours', 7);
$erreur = $recherche['erreur'] ?? null;
$icone = '<svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true" focusable="false"><path d="M12 2a10 10 0 1 0 0 20 10 10 0 0 0 0-20Zm1 15h-2v-2h2Zm0-4h-2V7h2Z"/></svg>';
$c = $chiffres;
?>
<?= View::capture('admin/tete', ['courante' => '/admin/membres/', 'titre' => 'Membres']) ?>
<div class="conteneur admin">
  <header class="admin__tete">
    <h1>Membres</h1>
    <p class="admin__resume">Pour aider un membre qui te l'a demandé. Aucune liste de comptes : cherche-le par son pseudo ou son adresse e-mail entière.</p>
  </header>

  <section class="admin-bloc admin-recherche" id="recherche" aria-labelledby="t-recherche">
    <h2 id="t-recherche">Chercher un compte</h2>
    <form class="admin-form admin-form--recherche" method="post" action="/admin/membres/" novalidate>
      <?= Csrf::field() ?>
      <div class="champ">
        <label for="q">Pseudo ou adresse e-mail exacte</label>
        <p class="champ-aide" id="q-aide">Une adresse ne trouve que l'adresse entière, sans faute. Rien ne s'affiche de son journal, de ses listes ni de ses amis.</p>
<?php if ($erreur !== null): ?>
        <p class="champ-erreur" id="q-erreur" role="alert"><?= $icone ?><?= e($erreur) ?></p>
<?php endif ?>
        <input id="q" name="q" type="text" autocomplete="off" spellcheck="false" autocapitalize="none" maxlength="190" required value="<?= e((string) ($recherche['valeur'] ?? '')) ?>" aria-describedby="q-aide<?= $erreur !== null ? ' q-erreur' : '' ?>"<?= $erreur !== null ? ' aria-invalid="true" autofocus' : '' ?>>
      </div>
      <button class="bouton" type="submit">Chercher</button>
    </form>
  </section>

  <section class="admin-bloc" aria-labelledby="t-totaux">
    <h2 id="t-totaux">En chiffres</h2>
    <dl class="admin-chiffres admin-chiffres--grille">
      <div><dt>Comptes confirmés</dt><dd><?= $c['confirmes'] ?></dd></div>
      <div><dt>En attente de confirmation</dt><dd><?= $c['attente'] ?></dd></div>
      <div><dt>Connectés sur 7 jours</dt><dd><?= $c['actifs7'] ?></dd></div>
      <div><dt>Connectés sur 30 jours</dt><dd><?= $c['actifs30'] ?></dd></div>
      <div><dt>Inscriptions de la semaine</dt><dd><?= $c['semaine'] ?></dd></div>
<?php if ($c['avertis'] !== null): ?>
      <div><dt>Avertis pour inactivité</dt><dd><?= $c['avertis'] ?></dd></div>
      <div><dt>À supprimer ce mois</dt><dd><?= (int) $c['ceMois'] ?></dd></div>
<?php endif ?>
    </dl>
    <p class="admin-note">Un compte jamais confirmé est supprimé au bout de <?= $jours ?> jours ; un compte sans connexion depuis 3 ans, 30 jours après un e-mail d'avertissement.</p>
  </section>
</div>
<?= View::capture('admin/minuteur', ['zone' => $zone]) ?>
