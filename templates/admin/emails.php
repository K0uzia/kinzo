<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * E-mails de l'administration (/admin/e-mails/) : mode d'envoi en grand (point focal), test de la connexion, e-mail
 * d'essai vers l'adresse du compte, envois et plafond, file en attente, messages abandonnés (relance une fois si le lien
 * vaut encore, retrait confirmé dans une fenêtre ; sans JavaScript, sur une page de confirmation). Jamais le corps d'un
 * message ni une adresse entière. Écran « Échecs d'envoi » repris de sections/admin-messagerie.
 * @var array<string, mixed> $resume @var array<string, int> $compteurs @var int $plafond @var list<array<string, mixed>> $attente
 * @var list<array<string, mixed>> $abandonnes @var ?array{valeur: string, erreur: string} $erreurPlafond @var string $moi
 * @var array<string, mixed> $zone
 */
use App\Admin\Format;
use App\Core\Csrf;
use App\Core\View;

$phrases = [
    'smtp' => ['succes', 'SMTP réel', 'Les e-mails partent par le serveur ' . (string) $resume['hote'] . '.'],
    'capteur' => ['attention', 'Capturés', 'Les e-mails sont capturés : aucun ne part vraiment vers les membres.'],
    'fichier' => ['neutre', 'Fichier local', 'Aucun envoi réglé : les e-mails restent dans un fichier du serveur (data/mail.log).'],
    'aucun' => ['erreur', 'Aucun envoi', 'Aucun envoi réglé : rien ne part.'],
];
[$ton, $libelle, $phrase] = $phrases[$resume['mode']] ?? $phrases['aucun'];
$min = (int) config('admin.plafond_min', 1);
$max = (int) config('admin.plafond_max', 1000);
$valeurPlafond = $erreurPlafond['valeur'] ?? (string) $plafond;
$jours = (int) config('admin.abandonnes_jours', 30);
?>
<?= View::capture('admin/tete', ['courante' => '/admin/e-mails/', 'titre' => 'E-mails']) ?>
<div class="conteneur admin">
  <header class="admin__tete">
    <h1>E-mails</h1>
    <p class="admin__resume"><?= e($phrase) ?></p>
  </header>

  <section class="admin-bloc" aria-labelledby="t-mode">
    <h2 id="t-mode">Mode d'envoi</h2>
    <div class="admin-mode">
      <p class="admin-mode__valeur"><?= View::capture('admin/pastille', ['ton' => $ton, 'texte' => $libelle]) ?></p>
<?php if ($resume['hote'] !== null): ?>
      <dl class="admin-dl">
        <div><dt>Serveur</dt><dd><?= e((string) $resume['hote']) ?>, port <?= (int) $resume['port'] ?></dd></div>
        <div><dt>Chiffrement</dt><dd><?= e((string) $resume['chiffrement']) ?></dd></div>
        <div><dt>Expéditeur</dt><dd><?= e((string) $resume['expediteur']) ?></dd></div>
<?php if ($resume['identifiant'] !== null): ?>
        <div><dt>Identifiant</dt><dd><?= e((string) $resume['identifiant']) ?></dd></div>
        <div><dt>Mot de passe</dt><dd><?= $resume['mot_de_passe'] ? 'réglé (jamais affiché)' : 'absent' ?></dd></div>
<?php endif ?>
      </dl>
<?php endif ?>
      <p class="admin-note">Le serveur d'envoi se règle dans les variables du site (SMTP_HOST, SMTP_PORT, SMTP_SECURE, SMTP_USER, SMTP_PASS, SMTP_FROM), jamais depuis une page.</p>
      <div class="admin-actions">
        <form method="post" action="/admin/e-mails/tester/">
          <?= Csrf::field() ?>
          <button class="bouton-secondaire" type="submit">Tester la connexion</button>
        </form>
        <form method="post" action="/admin/e-mails/essai/">
          <?= Csrf::field() ?>
          <button class="bouton" type="submit">M'envoyer un essai</button>
        </form>
      </div>
      <p class="admin-note">L'essai part vers l'adresse de ton compte (<?= e($moi) ?>), une fois par minute au plus.</p>
    </div>
  </section>

  <section class="admin-bloc" id="envois" aria-labelledby="t-envois">
    <h2 id="t-envois">Envois</h2>
    <dl class="admin-chiffres">
      <div><dt>Aujourd'hui</dt><dd><?= (int) $compteurs['aujourdhui'] ?></dd></div>
      <div><dt>7 derniers jours</dt><dd><?= (int) $compteurs['semaine'] ?></dd></div>
      <div><dt>Abandonnés sur 7 jours</dt><dd><?= (int) $compteurs['abandonnes_semaine'] ?></dd></div>
      <div><dt>Cette heure, sur <?= $plafond ?> au plus</dt><dd><?= (int) $compteurs['heure'] ?></dd></div>
    </dl>
    <form class="admin-form admin-form--ligne" method="post" action="/admin/e-mails/plafond/" novalidate>
      <?= Csrf::field() ?>
      <div class="champ">
        <label for="plafond">Plafond par heure</label>
        <p class="champ-aide" id="plafond-aide">Au-delà, les e-mails attendent l'heure suivante (le récap de la semaine part pour tous les membres d'un coup). Entre <?= $min ?> et <?= $max ?>.</p>
<?php if ($erreurPlafond !== null): ?>
        <p class="champ-erreur" id="plafond-erreur"><svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true" focusable="false"><path d="M12 2a10 10 0 1 0 0 20 10 10 0 0 0 0-20Zm1 15h-2v-2h2Zm0-4h-2V7h2Z"/></svg><?= e($erreurPlafond['erreur']) ?></p>
<?php endif ?>
        <input id="plafond" name="plafond" type="text" inputmode="numeric" autocomplete="off" value="<?= e($valeurPlafond) ?>" required aria-describedby="plafond-aide<?= $erreurPlafond !== null ? ' plafond-erreur' : '' ?>"<?= $erreurPlafond !== null ? ' aria-invalid="true" autofocus' : '' ?>>
      </div>
      <button class="bouton-secondaire" type="submit">Régler</button>
    </form>
  </section>

  <section class="admin-bloc" id="attente" aria-labelledby="t-attente">
    <h2 id="t-attente">En attente</h2>
<?php if ($attente === []): ?>
    <p class="admin-vide">Aucun e-mail en attente.</p>
<?php else: ?>
    <table class="admin-table">
      <thead><tr><th scope="col">E-mail</th><th scope="col">Destinataire</th><th scope="col">Prévu</th><th scope="col">Essais</th><th scope="col"><span class="sr">Action</span></th></tr></thead>
      <tbody>
<?php foreach ($attente as $l): ?>
        <tr>
          <th scope="row"><?= e($l['sorte']) ?></th>
          <td data-label="Destinataire"><?= e($l['destinataire']) ?></td>
          <td data-label="Prévu"><?= $l['en_cours'] ? 'en cours d\'envoi' : e(Format::moment($l['prevu'])) ?></td>
          <td data-label="Essais"><?= (int) $l['essais'] ?></td>
          <td><?php if (!$l['en_cours']): ?><?= View::capture('admin/retirer', ['message' => $l]) ?><?php endif ?></td>
        </tr>
<?php endforeach ?>
      </tbody>
    </table>
<?php endif ?>
  </section>

  <section class="admin-bloc" id="abandonnes" aria-labelledby="t-abandonnes">
    <h2 id="t-abandonnes">Abandonnés</h2>
    <p class="admin-note">Après <?= \App\Core\Outbox::MAX_ATTEMPTS ?> essais, ou un refus définitif du serveur. Effacés <?= $jours ?> jours après l'abandon.</p>
<?php if ($abandonnes === []): ?>
    <p class="admin-vide">Aucun e-mail abandonné.</p>
<?php else: ?>
    <ul class="admin-abandonnes">
<?php foreach ($abandonnes as $l): ?>
      <li class="admin-abandonne">
        <h3 class="admin-abandonne__titre"><?= e($l['sorte']) ?><span class="admin-abandonne__numero"> · message <?= (int) $l['id'] ?></span></h3>
        <dl class="admin-dl">
          <div><dt>Destinataire</dt><dd><?= e($l['destinataire']) ?></dd></div>
          <div><dt>Abandonné le</dt><dd><?= e(Format::moment($l['le'])) ?>, après <?= (int) $l['essais'] ?> essai<?= $l['essais'] > 1 ? 's' : '' ?></dd></div>
          <div><dt>Cause</dt><dd><?= e($l['cause']) ?></dd></div>
        </dl>
        <div class="admin-actions">
<?php if ($l['relance'] !== null): ?>
          <p class="admin-note"><?= View::capture('admin/pastille', ['ton' => 'neutre', 'texte' => 'Déjà relancé']) ?> le <?= e(Format::moment($l['relance'])) ?> : une seule relance par message.</p>
<?php elseif (!$l['lien']): ?>
          <p class="admin-note"><?= View::capture('admin/pastille', ['ton' => 'attention', 'texte' => 'Lien périmé']) ?> Le membre doit redemander un e-mail.</p>
<?php else: ?>
          <form method="post" action="/admin/e-mails/relancer/">
            <?= Csrf::field() ?>
            <input type="hidden" name="id" value="<?= (int) $l['id'] ?>">
            <button class="bouton-secondaire" type="submit">Relancer<span class="sr"> le message <?= (int) $l['id'] ?></span></button>
          </form>
<?php endif ?>
          <?= View::capture('admin/retirer', ['message' => $l]) ?>
        </div>
      </li>
<?php endforeach ?>
    </ul>
<?php endif ?>
  </section>
</div>
<?= View::capture('admin/minuteur', ['zone' => $zone]) ?>
