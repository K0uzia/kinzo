<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Tableau de bord de l'administration (/admin/, maquette docs/maquettes/admin/README.md) : ce qui demande une action, la
 * plus grave d'abord ; puis l'état de chaque domaine en une carte (chiffre et phrase) ; puis les dernières actions.
 * Ordre repris de sections/admin-accueil (alerte à action, indicateurs, activité récente), sans graphique.
 * @var list<array{niveau: string, texte: string, lien: string, action: string}> $alertes @var string $mode
 * @var array<string, int> $compteurs @var array{attente: int, abandonnes: int} $nombres @var ?array<string, mixed> $cron
 * @var array<string, mixed> $sauvegarde @var int $signalements @var array<string, ?int> $membres @var list<array<string, mixed>> $journal
 * @var array<string, mixed> $zone
 */
use App\Admin\Format;
use App\Core\View;

$n = count($alertes);
$modes = ['capteur' => 'E-mails capturés', 'smtp' => 'SMTP réel', 'fichier' => 'Fichier local', 'aucun' => 'Aucun envoi'];
$tachesOk = $cron !== null ? count(array_filter($cron['taches'], static fn (array $t): bool => !empty($t['ok']))) : 0;
$tachesTotal = $cron !== null ? count($cron['taches']) : 0;
?>
<?= View::capture('admin/tete', ['courante' => '/admin/', 'titre' => 'Administration']) ?>
<div class="conteneur admin">
  <header class="admin__tete">
    <h1>Administration</h1>
    <p class="admin__resume"><?= $n === 0 ? 'Tout va bien.' : ($n > 1 ? $n . ' choses demandent ton attention.' : 'Une chose demande ton attention.') ?><?php if ($cron !== null): ?> Dernier passage de la tâche planifiée <?= e(Format::ilYa($cron['fin'])) ?>.<?php endif ?></p>
  </header>

  <section class="admin-bloc" aria-labelledby="t-a-faire">
    <h2 id="t-a-faire">À faire</h2>
<?php if ($n === 0): ?>
    <p class="admin-ok"><?= View::capture('admin/pastille', ['ton' => 'succes', 'texte' => 'Tout va bien']) ?> Rien ne demande d'action pour l'instant.</p>
<?php else: ?>
    <ul class="admin-alertes">
<?php foreach ($alertes as $a): ?>
      <li class="admin-alerte admin-alerte--<?= e($a['niveau']) ?>">
        <?= View::capture('admin/pastille', ['ton' => $a['niveau'], 'texte' => $a['niveau'] === 'erreur' ? 'Erreur' : 'Attention']) ?>
        <span class="admin-alerte__texte"><?= e($a['texte']) ?></span>
        <a class="bouton-secondaire admin-alerte__action" href="<?= e($a['lien']) ?>"><?= e($a['action']) ?><span class="sr"> : <?= e($a['texte']) ?></span></a>
      </li>
<?php endforeach ?>
    </ul>
<?php endif ?>
  </section>

  <section class="admin-bloc" aria-labelledby="t-etat">
    <h2 id="t-etat">État</h2>
    <ul class="admin-cartes">
      <li class="admin-carte">
        <h3 class="admin-carte__titre"><a href="/admin/e-mails/">E-mails</a></h3>
        <p class="admin-carte__chiffre"><?= (int) $compteurs['aujourdhui'] ?><span class="admin-carte__unite"> envoyé<?= $compteurs['aujourdhui'] > 1 ? 's' : '' ?> aujourd'hui</span></p>
        <p class="admin-carte__phrase"><?= e($modes[$mode] ?? $mode) ?> · <?= (int) $nombres['attente'] ?> en attente<?= $nombres['abandonnes'] > 0 ? ' · ' . (int) $nombres['abandonnes'] . ' abandonné' . ($nombres['abandonnes'] > 1 ? 's' : '') : '' ?></p>
      </li>
      <li class="admin-carte">
        <h3 class="admin-carte__titre"><a href="/admin/systeme/#taches">Tâche planifiée</a></h3>
<?php if ($cron === null): ?>
        <p class="admin-carte__chiffre">Jamais<span class="admin-carte__unite"> passée</span></p>
        <p class="admin-carte__phrase">Aucun compte rendu sur ce serveur.</p>
<?php else: ?>
        <p class="admin-carte__chiffre"><?= $tachesOk ?><span class="admin-carte__unite"> sur <?= $tachesTotal ?> réussies</span></p>
        <p class="admin-carte__phrase">Passée le <?= e(Format::moment($cron['fin'])) ?>.</p>
<?php endif ?>
      </li>
      <li class="admin-carte">
        <h3 class="admin-carte__titre"><a href="/admin/systeme/#sauvegardes">Sauvegardes</a></h3>
<?php if (!$sauvegarde['lisible']): ?>
        <p class="admin-carte__chiffre">Illisible</p>
        <p class="admin-carte__phrase">L'état des sauvegardes ne se lit pas.</p>
<?php else: ?>
        <p class="admin-carte__chiffre"><?= (int) $sauvegarde['nombre'] ?><span class="admin-carte__unite"> gardée<?= $sauvegarde['nombre'] > 1 ? 's' : '' ?></span></p>
        <p class="admin-carte__phrase"><?= $sauvegarde['derniere'] !== null ? 'Dernière le ' . e(Format::moment((string) $sauvegarde['derniere']['date'])) : 'Aucune sauvegarde' ?><?= $sauvegarde['verification'] !== null ? ' · vérifiée le ' . e(Format::jour((string) $sauvegarde['verification']['date'])) : ' · jamais vérifiée' ?>.</p>
<?php endif ?>
      </li>
      <li class="admin-carte">
        <h3 class="admin-carte__titre"><a href="/admin/signalements/">Signalements</a></h3>
        <p class="admin-carte__chiffre"><?= $signalements ?><span class="admin-carte__unite"> à décider</span></p>
        <p class="admin-carte__phrase"><?= $signalements === 0 ? 'Rien à traiter.' : 'Le plus ancien d\'abord.' ?></p>
      </li>
    </ul>
  </section>

  <section class="admin-bloc" aria-labelledby="t-membres">
    <h2 id="t-membres">Membres</h2>
    <dl class="admin-chiffres">
      <div><dt>Comptes confirmés</dt><dd><?= (int) $membres['confirmes'] ?></dd></div>
      <div><dt>Connectés sur 7 jours</dt><dd><?= (int) $membres['actifs7'] ?></dd></div>
      <div><dt>Inscriptions de la semaine</dt><dd><?= (int) $membres['semaine'] ?></dd></div>
    </dl>
    <p><a class="lien" href="/admin/membres/">Chercher un compte</a></p>
  </section>

  <section class="admin-bloc" aria-labelledby="t-actions">
    <h2 id="t-actions">Dernières actions</h2>
<?php if ($journal === []): ?>
    <p class="admin-vide">Aucune action notée pour l'instant.</p>
<?php else: ?>
    <ol class="admin-frise">
<?php foreach ($journal as $j): ?>
      <li class="admin-frise__ligne<?= $j['reussi'] ? '' : ' admin-frise__ligne--echec' ?>">
        <span class="admin-frise__heure"><?= e(Format::moment($j['date'])) ?></span>
        <span class="admin-frise__action"><?= e($j['libelle']) ?></span>
<?php if (!$j['reussi']): ?>
        <?= View::capture('admin/pastille', ['ton' => 'erreur', 'texte' => 'Échec']) ?>
<?php endif ?>
      </li>
<?php endforeach ?>
    </ol>
    <p><a class="lien" href="/admin/journal/">Tout le journal</a></p>
<?php endif ?>
  </section>
  <form class="admin-sortir" method="post" action="/admin/sortir/">
    <?= App\Core\Csrf::field() ?>
    <button class="bouton-secondaire" type="submit">Sortir de l'administration</button>
  </form>
</div>
<?= View::capture('admin/minuteur', ['zone' => $zone]) ?>
