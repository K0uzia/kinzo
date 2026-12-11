<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Système (/admin/systeme/), partie indispensable : tâche planifiée (dernier passage, durée, résultat de chaque tâche,
 * une tâche en échec en tête ; tableau en cartes sur téléphone, brique composants/tableau-cartes-mobile), sauvegardes en
 * lecture seule (aucun bouton : restauration en ligne de commande), SPF, DKIM et DMARC de la messagerie (lecture seule,
 * relus par un bouton).
 * @var ?array<string, mixed> $cron @var array<string, mixed> $sauvegarde @var ?array<string, mixed> $dns @var ?string $domaine
 * @var int $alerteMinutes @var array<string, mixed> $zone
 */
use App\Admin\Format;
use App\Core\Csrf;
use App\Core\View;

$taches = $cron !== null ? $cron['taches'] : [];
uasort($taches, static fn (array $a, array $b): int => (int) !empty($a['ok']) <=> (int) !empty($b['ok']));
$echecs = count(array_filter($taches, static fn (array $t): bool => empty($t['ok'])));
$enRetard = $cron !== null && time() - (int) strtotime((string) $cron['fin']) > $alerteMinutes * 60;
$resume = match (true) {
    $cron === null => 'La tâche planifiée n\'est jamais passée sur ce serveur.',
    $echecs > 0 => 'Tâche planifiée passée ' . Format::ilYa((string) $cron['fin']) . ' : ' . ($echecs > 1 ? $echecs . ' tâches en échec.' : 'une tâche en échec.'),
    default => 'Tâche planifiée passée ' . Format::ilYa((string) $cron['fin']) . ', tout a réussi.',
};
$dnsLibelles = ['present' => ['succes', 'Présent'], 'absent' => ['erreur', 'Absent'], 'a-verifier' => ['attention', 'À vérifier']];
?>
<?= View::capture('admin/tete', ['courante' => '/admin/systeme/', 'titre' => 'Système']) ?>
<div class="conteneur admin">
  <header class="admin__tete">
    <h1>Système</h1>
    <p class="admin__resume"><?= e($resume) ?></p>
  </header>

  <section class="admin-bloc" id="taches" aria-labelledby="t-taches">
    <h2 id="t-taches">Tâche planifiée</h2>
<?php if ($cron === null): ?>
    <p class="admin-vide">Aucun compte rendu : sur le serveur, la tâche <code>php scripts/cron.php</code> doit passer toutes les 15 minutes.</p>
<?php else: ?>
    <dl class="admin-chiffres">
      <div><dt>Dernier passage</dt><dd class="admin-chiffres__texte"><?= e(Format::moment((string) $cron['fin'])) ?></dd></div>
      <div><dt>Durée</dt><dd class="admin-chiffres__texte"><?= e(str_replace('.', ',', (string) $cron['duree'])) ?>&nbsp;s</dd></div>
      <div><dt>Tâches réussies</dt><dd><?= count($taches) - $echecs ?> sur <?= count($taches) ?></dd></div>
    </dl>
<?php if ($enRetard): ?>
    <p class="message message--erreur" role="alert">Pas de passage depuis plus de <?= $alerteMinutes ?> minutes : la tâche planifiée ne tourne plus.</p>
<?php endif ?>
    <table class="admin-table">
      <thead><tr><th scope="col">Tâche</th><th scope="col">Résultat</th><th scope="col">Compte rendu</th><th scope="col">Durée</th><th scope="col">Dernière réussite</th></tr></thead>
      <tbody>
<?php foreach ($taches as $nom => $t): ?>
        <tr<?= empty($t['ok']) ? ' class="admin-table__echec"' : '' ?>>
          <th scope="row"><?= e((string) $nom) ?></th>
          <td data-label="Résultat"><?= View::capture('admin/pastille', empty($t['ok']) ? ['ton' => 'erreur', 'texte' => 'Échec'] : ['ton' => 'succes', 'texte' => 'Réussie']) ?></td>
          <td data-label="Compte rendu"><?= e((string) $t['compte']) ?></td>
          <td data-label="Durée"><?= e(str_replace('.', ',', (string) round((float) $t['duree'], 2))) ?>&nbsp;s</td>
          <td data-label="Dernière réussite"><?= $t['derniere_reussite'] !== null ? e(Format::moment((string) $t['derniere_reussite'])) : 'jamais' ?></td>
        </tr>
<?php endforeach ?>
      </tbody>
    </table>
<?php if ($echecs > 0): ?>
    <p class="admin-note">Le détail d'un échec est dans le journal PHP du serveur (data/php-errors.log).</p>
<?php endif ?>
<?php endif ?>
  </section>

  <section class="admin-bloc" id="sauvegardes" aria-labelledby="t-sauvegardes">
    <h2 id="t-sauvegardes">Sauvegardes</h2>
<?php if (!$sauvegarde['lisible']): ?>
    <p class="message message--erreur" role="alert">L'état des sauvegardes ne se lit pas (réglage de la base ou de la clé).</p>
<?php else: $d = $sauvegarde['derniere']; $v = $sauvegarde['verification']; ?>
    <dl class="admin-dl admin-dl--large">
      <div><dt>Dernière sauvegarde</dt><dd><?= $d !== null ? e(Format::moment((string) $d['date'])) . ', ' . e(Format::taille((int) $d['taille'])) : 'aucune' ?></dd></div>
      <div><dt>Dernière vérification</dt><dd><?php if ($v === null): ?>jamais<?php else: ?><?= View::capture('admin/pastille', $v['ok'] ? ['ton' => 'succes', 'texte' => 'Réussie'] : ['ton' => 'erreur', 'texte' => 'Échec']) ?> le <?= e(Format::moment((string) $v['date'])) ?><?php endif ?></dd></div>
      <div><dt>Gardées</dt><dd><?= (int) $sauvegarde['nombre'] ?> (<?= (int) $sauvegarde['retention'] ?> jours)</dd></div>
      <div><dt>Chiffrement</dt><dd><?= $sauvegarde['chiffree'] ? 'actif' : 'inactif (aucune clé de sauvegarde réglée)' ?></dd></div>
    </dl>
<?php endif ?>
    <p class="admin-note">Restauration en ligne de commande seulement : <code>php scripts/sauvegarde.php restaurer</code>. Copie hors du serveur : sauvegarde planifiée de Proxmox.</p>
  </section>

  <section class="admin-bloc" id="messagerie" aria-labelledby="t-messagerie">
    <h2 id="t-messagerie">Messagerie<?= $domaine !== null ? ' de ' . e($domaine) : '' ?></h2>
    <p class="admin-note">SPF, DKIM et DMARC lus dans le DNS par le serveur, en lecture seule. Ils se règlent chez Cloudflare et chez l'hébergeur de la messagerie.</p>
<?php if ($dns === null): ?>
    <p class="admin-vide">Pas encore vérifié.</p>
<?php else: ?>
    <dl class="admin-dl">
<?php foreach (['spf' => 'SPF', 'dkim' => 'DKIM', 'dmarc' => 'DMARC'] as $cle => $nom): [$tonDns, $texteDns] = $dnsLibelles[$dns[$cle]] ?? $dnsLibelles['a-verifier']; ?>
      <div><dt><?= $nom ?></dt><dd><?= View::capture('admin/pastille', ['ton' => $tonDns, 'texte' => $texteDns]) ?><?= $cle === 'dkim' && !empty($dns['selecteur']) ? ' (sélecteur ' . e((string) $dns['selecteur']) . ')' : '' ?></dd></div>
<?php endforeach ?>
    </dl>
    <p class="admin-note">Vérifié le <?= e(Format::moment((string) $dns['date'])) ?><?= $dns['dkim'] === 'a-verifier' ? ' ; DKIM introuvable sous les sélecteurs connus : à vérifier chez l\'hébergeur de la messagerie' : '' ?>.</p>
<?php endif ?>
<?php if ($domaine !== null): ?>
    <form method="post" action="/admin/systeme/dns/">
      <?= Csrf::field() ?>
      <button class="bouton-secondaire" type="submit">Vérifier le DNS</button>
    </form>
<?php endif ?>
  </section>
</div>
<?= View::capture('admin/minuteur', ['zone' => $zone]) ?>
