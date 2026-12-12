<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Sécurité de l'administration (/admin/securite/) : second facteur (état ; sinon enrôlement en deux temps : mot de passe
 * du compte, puis QR code dessiné par le serveur en SVG, clé à recopier et premier code), codes de secours (montrés une
 * seule fois, nombre restant, renouvellement confirmé dans une fenêtre), dernières entrées, rappel de la remise à zéro.
 * @var array{active: bool, depuis: ?string, codes: int, derniere_entree: ?string} $etat @var ?string $secret @var ?string $qr
 * @var ?list<string> $codes @var list<array{cree_le: string, ip: ?string}> $entrees @var ?string $erreurMdp
 * @var ?string $erreurCode @var array<string, mixed> $membre @var array<string, mixed> $zone
 */
use App\Admin\Format;
use App\Core\Csrf;
use App\Core\View;

$erreurIcone = '<svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true" focusable="false"><path d="M12 2a10 10 0 1 0 0 20 10 10 0 0 0 0-20Zm1 15h-2v-2h2Zm0-4h-2V7h2Z"/></svg>';
?>
<?= View::capture('admin/tete', ['courante' => '/admin/securite/', 'titre' => 'Sécurité', 'nav' => $etat['active']]) ?>
<div class="conteneur admin">
  <header class="admin__tete">
    <h1>Sécurité</h1>
    <p class="admin__resume"><?= $etat['active'] ? 'Le second facteur protège l\'entrée de l\'administration.' : 'Active le second facteur : sans lui, l\'administration reste fermée.' ?></p>
  </header>

  <section class="admin-bloc" id="second-facteur" aria-labelledby="t-facteur">
    <h2 id="t-facteur">Second facteur</h2>
<?php if ($etat['active']): ?>
    <p class="admin-ok"><?= View::capture('admin/pastille', ['ton' => 'succes', 'texte' => 'Activé']) ?> Depuis le <?= e(Format::jour((string) $etat['depuis'])) ?>. Le code de ton application d'authentification est demandé à chaque entrée.</p>
<?php elseif ($secret === null): ?>
    <p>Une application d'authentification (Aegis, 2FAS, Google Authenticator, l'app Mots de passe de l'iPhone…) donne un code à 6 chiffres qui change toutes les 30 secondes. Pour commencer, saisis de nouveau le mot de passe de ton compte.</p>
    <form class="admin-form" method="post" action="/admin/securite/enroler/" novalidate>
      <?= Csrf::field() ?>
      <?php partial('password', ['id' => 's-mdp', 'name' => 'password', 'label' => 'Mot de passe du compte', 'autocomplete' => 'current-password', 'invalide' => $erreurMdp !== null, 'decrit' => $erreurMdp !== null ? 's-mdp-refus' : null]) ?>
<?php if ($erreurMdp !== null): ?>
      <p class="champ-erreur" id="s-mdp-refus" role="alert"><?= $erreurIcone ?><?= e($erreurMdp) ?></p>
<?php endif ?>
      <button class="bouton" type="submit">Continuer</button>
    </form>
<?php else: ?>
    <ol class="admin-etapes">
      <li>Dans ton application d'authentification, ajoute un compte en scannant ce QR code.</li>
      <li>Sans appareil photo : saisis la clé à la main (type « basé sur le temps »).</li>
      <li>Tape le code à 6 chiffres que l'application affiche pour Kinzo.</li>
    </ol>
    <div class="admin-enrolement">
      <figure class="qr-carte">
        <div class="qr-plaque"><?= $qr ?></div>
        <figcaption class="qr-legende">Clé à recopier : <code class="admin-cle"><?= e(trim(chunk_split($secret, 4, ' '))) ?></code></figcaption>
      </figure>
      <form class="admin-form" method="post" action="/admin/securite/confirmer/" novalidate>
        <?= Csrf::field() ?>
        <div class="champ-code">
          <label for="s-code">Premier code</label>
          <p class="aide" id="s-code-aide">Le code à 6 chiffres affiché par l'application. Le QR code reste valable 10 minutes.</p>
<?php if ($erreurCode !== null): ?>
          <p class="erreur" id="s-code-erreur"><?= $erreurIcone ?><span><?= e($erreurCode) ?></span></p>
<?php endif ?>
          <div class="code-cases" data-code-cases>
            <input id="s-code" name="code" type="text" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" minlength="6" maxlength="6" spellcheck="false" required aria-describedby="s-code-aide<?= $erreurCode !== null ? ' s-code-erreur' : '' ?>"<?= $erreurCode !== null ? ' aria-invalid="true" autofocus' : '' ?>>
            <div class="cases" aria-hidden="true"><span class="case-code"></span><span class="case-code"></span><span class="case-code"></span><span class="case-code"></span><span class="case-code"></span><span class="case-code"></span></div>
          </div>
        </div>
        <button class="bouton" type="submit">Activer</button>
      </form>
    </div>
<?php endif ?>
  </section>

<?php if ($etat['active']): ?>
  <section class="admin-bloc" id="codes" aria-labelledby="t-codes">
    <h2 id="t-codes">Codes de secours</h2>
<?php if ($codes !== null && $codes !== []): ?>
    <p><strong>Note-les maintenant, hors de ton téléphone</strong> (gestionnaire de mots de passe, papier) : ils ne seront plus montrés. Chacun ouvre l'administration une seule fois, si ton téléphone n'est pas là.</p>
    <ol class="admin-codes" aria-label="Codes de secours">
<?php foreach ($codes as $c): ?>
      <li><code><?= e($c) ?></code></li>
<?php endforeach ?>
    </ol>
<?php else: ?>
    <p><?= $etat['codes'] > 1 ? 'Il te reste ' . $etat['codes'] . ' codes de secours.' : ($etat['codes'] === 1 ? 'Il te reste un seul code de secours.' : 'Il ne te reste aucun code de secours.') ?><?= $etat['codes'] <= 3 ? ' Crée de nouveaux codes.' : '' ?></p>
<?php endif ?>
    <button class="bouton-secondaire admin-js-seul" type="button" data-confirmer="confirmer-codes">Créer de nouveaux codes</button>
    <dialog class="fenetre admin-confirmer" id="confirmer-codes" aria-labelledby="confirmer-codes-titre">
      <h2 class="fenetre__titre" id="confirmer-codes-titre">Créer de nouveaux codes ?</h2>
      <p>Les codes de secours actuels ne marcheront plus. Les nouveaux seront montrés une seule fois.</p>
      <form class="admin-confirmer__actions" method="post" action="/admin/securite/codes/">
        <?= Csrf::field() ?>
        <button class="bouton-secondaire" type="button" data-fenetre-fermer>Annuler</button>
        <button class="bouton" type="submit">Créer les codes</button>
      </form>
    </dialog>
    <form class="admin-sans-js" method="post" action="/admin/securite/codes/"><?= Csrf::field() ?><button class="bouton-secondaire" type="submit">Créer de nouveaux codes (les anciens ne marcheront plus)</button></form>
  </section>

  <section class="admin-bloc" aria-labelledby="t-entrees">
    <h2 id="t-entrees">Dernières entrées</h2>
<?php if ($entrees === []): ?>
    <p class="admin-vide">Aucune entrée notée.</p>
<?php else: ?>
    <ul class="admin-liste">
<?php foreach ($entrees as $en): ?>
      <li><?= e(Format::moment((string) $en['cree_le'])) ?><?= $en['ip'] !== null ? ' · depuis ' . e((string) $en['ip']) : '' ?></li>
<?php endforeach ?>
    </ul>
    <p><a class="lien" href="/admin/journal/?filtre=acces">Tout le journal des accès</a></p>
<?php endif ?>
  </section>
<?php endif ?>

  <section class="admin-bloc" aria-labelledby="t-perdu">
    <h2 id="t-perdu">Téléphone perdu</h2>
    <p>Sans code de secours, sur le serveur (accès SSH de l'hébergement, dans le dossier du site) : <code class="admin-commande">php scripts/admin.php <?= e((string) $membre['pseudo']) ?> --nouveau-code</code>, puis un nouvel enrôlement ici.</p>
  </section>
</div>
<?= View::capture('admin/minuteur', ['zone' => $zone]) ?>
