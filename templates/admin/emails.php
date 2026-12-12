<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * E-mails de l'administration (/admin/e-mails/, maquette docs/maquettes/admin/maquette/e-mails.html) : en-tête avec
 * « Tester la connexion » et « M'envoyer un essai » (vers l'adresse du compte seulement), bandeau (mode, envoyés, en
 * attente, abandonnés), file d'envoi en tableau avec onglets (Tout, En attente, Abandonnés ; cause sous la sorte, Relancer
 * une fois si le lien vaut encore, Retirer confirmé dans une fenêtre, sur une page sans JavaScript), plafond par heure,
 * réglage de l'envoi. Jamais le corps d'un message ni une adresse entière. Repris de sections/admin-liste.
 * @var array<string, mixed> $resume @var array<string, int> $compteurs @var int $plafond @var list<array<string, mixed>> $attente
 * @var list<array<string, mixed>> $abandonnes @var ?array{valeur: string, erreur: string} $erreurPlafond @var string $moi
 */
use App\Admin\Format;
use App\Admin\Icones;
use App\Core\Csrf;
use App\Core\Outbox;
use App\Core\View;

$ico = static fn (string $nom): string => Icones::svg($nom);
$phrases = [
    'smtp' => ['succes', 'SMTP', 'réel : les e-mails partent', 'Les e-mails partent par le serveur ' . (string) $resume['hote'] . '.'],
    'capteur' => ['attention', 'Capteur', 'aucun e-mail ne part vraiment', 'Les e-mails sont capturés : aucun ne part vraiment vers les membres.'],
    'fichier' => ['neutre', 'Fichier', 'local : data/mail.log', 'Aucun envoi réglé : les e-mails restent dans un fichier du serveur (data/mail.log).'],
    'aucun' => ['erreur', 'Aucun', 'rien ne part', 'Aucun envoi réglé : rien ne part.'],
];
[$ton, $libelle, $evo, $phrase] = $phrases[$resume['mode']] ?? $phrases['aucun'];
$nA = count($abandonnes);
$relancables = count(array_filter($abandonnes, static fn (array $l): bool => $l['relance'] === null && $l['lien']));
$sousTitre = $phrase . ($nA > 0 ? ' ' . ($nA > 1 ? $nA . ' abandonnés à regarder.' : 'Un abandonné à regarder.') : '');
$etat = is_string($_GET['etat'] ?? null) && in_array($_GET['etat'], ['attente', 'abandonnes'], true) ? $_GET['etat'] : 'tout';
$min = (int) config('admin.plafond_min', 1);
$max = (int) config('admin.plafond_max', 1000);
$valeurPlafond = $erreurPlafond['valeur'] ?? (string) $plafond;
$jours = (int) config('admin.abandonnes_jours', 30);
$prochain = $attente !== [] ? $attente[0] : null;
$lignes = [];
if ($etat !== 'abandonnes') {
    foreach ($attente as $l) {
        $lignes[] = ['type' => 'attente'] + $l;
    }
}
if ($etat !== 'attente') {
    foreach ($abandonnes as $l) {
        $lignes[] = ['type' => 'abandonne'] + $l;
    }
}
$onglets = ['tout' => ['Tout', count($attente) + $nA, true], 'attente' => ['En attente', count($attente), true], 'abandonnes' => ['Abandonnés', $nA, false]];
?>
        <header class="adm-entete-page">
          <div class="adm-entete-page__textes">
            <h1 class="adm-entete-page__titre">E-mails</h1>
            <p class="adm-entete-page__sous-titre"><?= e($sousTitre) ?></p>
          </div>
          <div class="adm-entete-page__actions">
            <form method="post" action="/admin/e-mails/tester/"><?= Csrf::field() ?><button class="btn btn--neutre btn--petit" type="submit"><?= $ico('globe') ?>Tester la connexion</button></form>
            <form method="post" action="/admin/e-mails/essai/"><?= Csrf::field() ?><button class="btn btn--neutre btn--petit" type="submit"><?= $ico('envoi') ?>M'envoyer un essai</button></form>
          </div>
        </header>
        <section class="adm-carte adm-bandeau" id="envois" aria-labelledby="t-envois">
          <h2 class="adm-masque" id="t-envois">Envois</h2>
          <dl class="adm-indicateurs">
            <div class="adm-indicateur">
              <dt>Mode d'envoi</dt>
              <dd class="adm-indicateur__valeur"><?= e($libelle) ?></dd>
              <dd class="adm-indicateur__sous"><?= $resume['hote'] !== null ? e((string) $resume['hote']) . ', port ' . (int) $resume['port'] : 'aucun serveur' ?></dd>
              <dd class="adm-indicateur__evolution adm-indicateur__evolution--<?= $ton === 'succes' ? 'hausse' : ($ton === 'neutre' ? 'neutre' : 'attention') ?>"><?= $ico($ton === 'succes' ? 'ok' : ($ton === 'neutre' ? 'neutre' : 'attention')) ?><span><?= e($evo) ?></span></dd>
            </div>
            <div class="adm-indicateur">
              <dt>Envoyés aujourd'hui</dt>
              <dd class="adm-indicateur__valeur"><?= (int) $compteurs['aujourdhui'] ?></dd>
              <dd class="adm-indicateur__sous"><?= (int) $compteurs['semaine'] ?> sur 7 jours</dd>
            </div>
            <div class="adm-indicateur">
              <dt>En attente</dt>
              <dd class="adm-indicateur__valeur"><?= count($attente) ?></dd>
              <dd class="adm-indicateur__sous"><?= $prochain !== null ? ($prochain['en_cours'] ? 'un envoi en cours' : 'prochain le ' . e(Format::moment((string) $prochain['prevu']))) : 'file vide' ?></dd>
            </div>
            <div class="adm-indicateur">
              <dt>Abandonnés</dt>
              <dd class="adm-indicateur__valeur"><?= $nA ?></dd>
              <dd class="adm-indicateur__sous">effacés <?= $jours ?> jours après</dd>
<?php if ($nA > 0): ?>
              <dd class="adm-indicateur__evolution adm-indicateur__evolution--attention"><?= $ico('attention') ?><span><strong><?= $relancables ?></strong> <?= $relancables > 1 ? 'peuvent' : 'peut' ?> être relancé<?= $relancables > 1 ? 's' : '' ?></span></dd>
<?php endif ?>
            </div>
          </dl>
        </section>
        <section class="adm-carte" id="abandonnes" aria-labelledby="file-titre">
          <div class="adm-carte__entete"><h2 class="adm-carte__titre" id="file-titre">File d'envoi</h2><span class="adm-meta">Plafond : <?= (int) $compteurs['heure'] ?> sur <?= $plafond ?> cette heure-ci</span></div>
          <nav class="adm-onglets kza-onglets-carte" aria-label="États des e-mails">
            <ul>
<?php foreach ($onglets as $cle => [$nom, $nombre, $neutre]): ?>
              <li><a href="/admin/e-mails/<?= $cle !== 'tout' ? '?etat=' . $cle : '' ?>#abandonnes"<?= $cle === $etat ? ' aria-current="page"' : '' ?>><?= e($nom) ?><span class="adm-compteur<?= $neutre || $nombre === 0 ? ' adm-compteur--neutre' : '' ?>" aria-hidden="true"><?= $nombre ?></span><span class="adm-masque">, <?= $nombre ?> e-mail<?= $nombre > 1 ? 's' : '' ?></span></a></li>
<?php endforeach ?>
            </ul>
          </nav>
<?php if ($lignes === []): ?>
          <div class="adm-carte__corps"><p class="adm-meta"><?= match ($etat) { 'attente' => 'Aucun e-mail en attente.', 'abandonnes' => 'Aucun e-mail abandonné.', default => 'Aucun e-mail en attente, aucun abandonné.' } ?></p></div>
<?php else: ?>
          <div class="adm-tableau-cadre">
            <table class="adm-tableau adm-tableau--empile kza-tableau">
              <caption class="adm-masque">File d'envoi des e-mails : en attente puis abandonnés</caption>
              <thead><tr><th scope="col">Sorte et cause</th><th scope="col">Destinataire</th><th scope="col">État</th><th scope="col" class="adm-num">Essais</th><th scope="col" class="adm-col-actions"><span class="adm-masque">Actions</span></th></tr></thead>
              <tbody>
<?php foreach ($lignes as $l): $id = (int) $l['id']; $abandonne = $l['type'] === 'abandonne'; ?>
                <tr>
                  <th scope="row"><?= e((string) $l['sorte']) ?><span class="adm-masque"> (message <?= $id ?>)</span><?php if ($abandonne): ?><span class="kza-cause"><?= e((string) $l['cause']) ?><?= $l['relance'] !== null ? ' Déjà relancé le ' . e(Format::moment((string) $l['relance'])) . ' : une seule relance par message.' : (!$l['lien'] ? ' Lien périmé : le membre doit redemander un e-mail.' : '') ?></span><?php endif ?></th>
                  <td data-label="Destinataire"><span class="adm-mono"><?= e((string) $l['destinataire']) ?></span></td>
                  <td data-label="État"><?php if ($abandonne): ?><?= Icones::pastille('erreur', 'Abandonné') ?><span class="adm-meta"><time datetime="<?= e(str_replace(' ', 'T', substr((string) $l['le'], 0, 16))) ?>"><?= e(Format::moment((string) $l['le'])) ?></time></span><?php elseif ($l['en_cours']): ?><?= Icones::pastille('info', 'En cours d\'envoi') ?><?php else: ?><?= Icones::pastille('info', 'En attente') ?><span class="adm-meta"><time datetime="<?= e(str_replace(' ', 'T', substr((string) $l['prevu'], 0, 16))) ?>">prévu le <?= e(Format::moment((string) $l['prevu'])) ?></time></span><?php endif ?></td>
                  <td data-label="Essais" class="adm-num"><?= (int) $l['essais'] ?></td>
                  <td class="adm-col-actions"><div class="adm-rangee">
<?php if ($abandonne && $l['relance'] === null && $l['lien']): ?>
                    <form method="post" action="/admin/e-mails/relancer/"><?= Csrf::field() ?><input type="hidden" name="id" value="<?= $id ?>"><button class="btn btn--neutre btn--petit" type="submit"><?= $ico('relancer') ?>Relancer<span class="adm-masque"> le message <?= $id ?></span></button></form>
<?php endif ?>
<?php if ($abandonne || !$l['en_cours']): ?>
                    <?= View::capture('admin/retirer', ['message' => $l]) ?>
<?php endif ?>
                  </div></td>
                </tr>
<?php endforeach ?>
              </tbody>
            </table>
          </div>
<?php endif ?>
          <div class="adm-carte__pied"><p class="adm-meta">Abandonné : après <?= Outbox::MAX_ATTEMPTS ?> essais, ou un refus définitif du serveur ; effacé <?= $jours ?> jours après. Le corps d'un e-mail n'est jamais montré (il contient des liens personnels). Un e-mail envoyé quitte la file : seuls les compteurs restent.</p></div>
        </section>
        <div class="kza-grille kza-grille--large-etroite">
          <section class="adm-carte" id="reglage" aria-labelledby="reglage-titre">
            <div class="adm-carte__entete"><h2 class="adm-carte__titre" id="reglage-titre">Réglage de l'envoi</h2><span class="adm-meta">Lu dans les variables du site</span></div>
            <div class="adm-carte__corps adm-pile">
<?php if ($resume['hote'] !== null): ?>
              <dl class="adm-definitions">
                <dt>Serveur</dt><dd><?= e((string) $resume['hote']) ?>, port <?= (int) $resume['port'] ?></dd>
                <dt>Chiffrement</dt><dd><?= e((string) $resume['chiffrement']) ?></dd>
                <dt>Expéditeur</dt><dd><?= e((string) $resume['expediteur']) ?></dd>
<?php if ($resume['identifiant'] !== null): ?>
                <dt>Identifiant</dt><dd><span class="adm-mono"><?= e((string) $resume['identifiant']) ?></span></dd>
                <dt>Mot de passe</dt><dd><?= $resume['mot_de_passe'] ? 'réglé (jamais affiché)' : 'absent' ?></dd>
<?php endif ?>
              </dl>
<?php else: ?>
              <p class="adm-meta">Aucun serveur d'envoi réglé.</p>
<?php endif ?>
              <p class="adm-meta">Le serveur d'envoi se règle dans les variables du site (SMTP_HOST, SMTP_PORT, SMTP_SECURE, SMTP_USER, SMTP_PASS, SMTP_FROM). L'essai part vers l'adresse de ton compte (<?= e($moi) ?>), une fois par minute au plus.</p>
            </div>
          </section>
          <section class="adm-carte" id="plafond-carte" aria-labelledby="plafond-titre">
            <div class="adm-carte__entete"><h2 class="adm-carte__titre" id="plafond-titre">Plafond par heure</h2></div>
            <form class="adm-carte__corps adm-pile" method="post" action="/admin/e-mails/plafond/" novalidate>
              <?= Csrf::field() ?>
              <div class="adm-champ">
                <label class="adm-champ__libelle" for="plafond">E-mails par heure au plus</label>
                <span class="adm-champ__aide" id="plafond-aide">Au-delà, les e-mails attendent l'heure suivante (le récap de la semaine part pour tous les membres d'un coup). Entre <?= $min ?> et <?= $max ?>.</span>
<?php if ($erreurPlafond !== null): ?>
                <span class="adm-champ__erreur" id="plafond-erreur"><?= $ico('erreur') ?><?= e($erreurPlafond['erreur']) ?></span>
<?php endif ?>
                <input class="adm-saisie" id="plafond" name="plafond" type="text" inputmode="numeric" autocomplete="off" value="<?= e($valeurPlafond) ?>" required aria-describedby="plafond-aide<?= $erreurPlafond !== null ? ' plafond-erreur' : '' ?>"<?= $erreurPlafond !== null ? ' aria-invalid="true" autofocus' : '' ?>>
              </div>
              <div class="adm-rangee"><button class="btn btn--neutre" type="submit">Régler</button></div>
            </form>
          </section>
        </div>
