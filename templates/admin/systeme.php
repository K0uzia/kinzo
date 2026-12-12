<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Système (/admin/systeme/) : tâche planifiée (dernier passage, durée, résultat de chaque tâche, une tâche en échec en
 * tête ; tableau en cartes sur téléphone, brique composants/tableau-cartes-mobile), sauvegardes en lecture seule (aucun
 * bouton : restauration en ligne de commande), données de TMDB, imports, notifications, serveur (App\Admin\Etat),
 * connexion de la requête en cours derrière Cloudflare (App\Core\Request::diagnostic, IP masquée), SPF, DKIM et DMARC de
 * la messagerie (lecture seule, relus par un bouton), journal PHP (dépliant, données masquées).
 * @var ?array<string, mixed> $cron @var array<string, mixed> $sauvegarde @var ?array<string, mixed> $dns @var ?string $domaine
 * @var array<string, mixed> $tmdb @var array<string, mixed> $imports @var array<string, mixed> $notifications
 * @var array<string, mixed> $application @var ?list<array{date: string, message: string}> $journalPhp
 * @var array<string, mixed> $connexion @var int $alerteMinutes @var array<string, mixed> $zone
 */
use App\Admin\Format;
use App\Admin\Masque;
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
$ilYa = static fn (int $jours): string => match ($jours) { 0 => 'aujourd\'hui', 1 => 'hier', default => 'il y a ' . $jours . ' jours' };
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
    <p class="admin-vide">Aucun compte rendu : la tâche planifiée de l'hébergement (Tâches Cron de hPanel) doit lancer <code>scripts/cron.php</code> du dossier du site toutes les 15 minutes.</p>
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
    <p class="admin-note">Le détail d'un échec est dans le <a class="lien" href="#journal-php">journal PHP</a>, plus bas.</p>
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
    <p class="admin-note">Restauration en ligne de commande seulement (accès SSH de l'hébergement, dans le dossier du site) : <code>php scripts/sauvegarde.php restaurer</code>. Les sauvegardes restent sur le serveur, dans <code>data/sauvegardes</code> : leur copie ailleurs se fait hors de Kinzo (procédure de mise en ligne).</p>
  </section>

  <section class="admin-bloc" id="tmdb" aria-labelledby="t-tmdb">
    <h2 id="t-tmdb">Données de TMDB</h2>
<?php if (!$tmdb['lisible']): ?>
    <p class="message message--erreur" role="alert">Les données de TMDB ne se lisent pas dans la base.</p>
<?php else: $c = $tmdb['correspondances']; ?>
    <dl class="admin-chiffres admin-chiffres--grille">
      <div><dt>Fiches en cache</dt><dd><?= (int) $tmdb['fiches'] ?></dd></div>
      <div><dt>Plus ancienne (jours)</dt><dd><?= (int) ($tmdb['ancienne'] ?? 0) ?></dd></div>
      <div><dt>À rafraîchir (plus de <?= (int) $tmdb['rafraichirJours'] ?> jours)</dt><dd><?= (int) $tmdb['aRafraichir'] ?></dd></div>
      <div><dt>Au-delà de <?= (int) $tmdb['conservationJours'] ?> jours</dt><dd><?= (int) $tmdb['auDela'] ?></dd></div>
    </dl>
<?php if ($tmdb['auDela'] > 0): ?>
    <p class="message message--erreur" role="alert">Des fiches dépassent <?= (int) $tmdb['conservationJours'] ?> jours : les conditions de TMDB l'interdisent, la purge de la tâche planifiée ne passe pas.</p>
<?php endif ?>
    <dl class="admin-dl">
<?php foreach ($tmdb['tendances'] as $t): ?>
      <div><dt>Tendances (<?= $t['media'] === 'film' ? 'films' : 'séries' ?>)</dt><dd><?= $t['age'] !== null ? 'lues ' . e($ilYa((int) $t['age'])) : 'jamais lues' ?><?php if ($t['echec'] !== null): ?> · <?= View::capture('admin/pastille', ['ton' => 'attention', 'texte' => 'Échec']) ?> le <?= e(Format::moment((string) $t['echec'])) ?><?php endif ?></dd></div>
<?php endforeach ?>
<?php if ($tmdb['tendances'] === []): ?>
      <div><dt>Tendances</dt><dd>jamais lues</dd></div>
<?php endif ?>
      <div><dt>Correspondances anime</dt><dd><?php if ($c === null || $c['age'] === null): ?>jamais téléchargées<?php else: ?>téléchargées <?= e($ilYa((int) $c['age'])) ?>, <?= (int) $c['lignes'] ?> lignes<?php endif ?><?php if ($c !== null && $c['erreur'] !== null): ?> · <?= View::capture('admin/pastille', ['ton' => 'attention', 'texte' => 'Échec']) ?><?= $c['essai'] !== null ? ' le ' . e(Format::moment((string) $c['essai'])) : '' ?> : <?= e((string) $c['erreur']) ?><?php endif ?></dd></div>
    </dl>
<?php endif ?>
  </section>

  <section class="admin-bloc" id="imports" aria-labelledby="t-imports">
    <h2 id="t-imports">Imports</h2>
<?php if (!$imports['lisible']): ?>
    <p class="message message--erreur" role="alert">Les imports ne se lisent pas dans la base.</p>
<?php else: ?>
    <dl class="admin-chiffres admin-chiffres--grille">
      <div><dt>En cours</dt><dd><?= (int) $imports['enCours'] ?></dd></div>
      <div><dt>Bloqués</dt><dd><?= (int) $imports['bloques'] ?></dd></div>
      <div><dt>Arrêtés cette semaine</dt><dd><?= (int) $imports['arretes'] ?></dd></div>
    </dl>
    <p class="admin-note">Nombres seulement. Un import bloqué garde un verrou plus vieux que prévu : la tâche planifiée le reprend à un prochain passage.</p>
<?php endif ?>
  </section>

  <section class="admin-bloc" id="notifications" aria-labelledby="t-notifications">
    <h2 id="t-notifications">Notifications</h2>
<?php if (!$notifications['lisible']): ?>
    <p class="message message--erreur" role="alert">Les abonnements aux notifications ne se lisent pas dans la base.</p>
<?php else: ?>
    <dl class="admin-dl">
      <div><dt>Clés d'envoi</dt><dd><?= View::capture('admin/pastille', $notifications['cles'] ? ['ton' => 'succes', 'texte' => 'Présentes'] : ['ton' => 'attention', 'texte' => 'Absentes']) ?></dd></div>
      <div><dt>Appareils abonnés</dt><dd><?= (int) $notifications['appareils'] ?></dd></div>
      <div><dt>En échec</dt><dd><?= (int) $notifications['echecs'] ?></dd></div>
    </dl>
<?php if (!$notifications['cles']): ?>
    <p class="admin-note">Sans clés, aucune notification ne part. Elles se créent par <code class="admin-commande">make vapid</code> sur ton poste et se rangent dans le <code>.env</code> du serveur ; leur valeur ne s'affiche jamais ici.</p>
<?php endif ?>
<?php endif ?>
  </section>

  <section class="admin-bloc" id="serveur" aria-labelledby="t-serveur">
    <h2 id="t-serveur">Serveur</h2>
    <dl class="admin-dl">
      <div><dt>Version de PHP</dt><dd><?= e((string) $application['php']) ?></dd></div>
      <div><dt>Migrations</dt><dd><?= (int) $application['migrations'] ?> appliquées<?php if ($application['attente'] !== []): ?> · <?= View::capture('admin/pastille', ['ton' => 'attention', 'texte' => count($application['attente']) . ' en attente']) ?> <?= e(implode(', ', $application['attente'])) ?><?php else: ?>, aucune en attente<?php endif ?></dd></div>
      <div><dt>Base de données</dt><dd><?= $application['base'] !== null ? e(Format::taille((int) $application['base'])) : 'taille inconnue' ?></dd></div>
      <div><dt>Images servies</dt><dd><?= $application['images'] !== null ? ($application['imagesPlus'] ? 'au moins ' : '') . e(Format::taille((int) $application['images'])) . ' (' . (int) $application['fichiers'] . ' fichiers)' : 'dossier absent' ?></dd></div>
    </dl>
    <p class="admin-note">La place libre du disque n'est pas montrée : selon l'hébergement, PHP lit le disque entier du serveur et non le quota du site.</p>
  </section>

  <section class="admin-bloc" id="connexion" aria-labelledby="t-connexion">
    <h2 id="t-connexion">Connexion</h2>
    <p class="admin-note">Ce que voit Kinzo de la requête qui affiche cette page : de quoi vérifier, une fois en ligne, que l'adresse retenue pour les limites de débit est bien la tienne et non celle de Cloudflare.</p>
    <dl class="admin-dl">
      <div><dt>La connexion vient de Cloudflare</dt><dd><?= View::capture('admin/pastille', $connexion['cloudflare'] ? ['ton' => 'succes', 'texte' => 'Oui'] : ['ton' => 'attention', 'texte' => 'Non']) ?></dd></div>
      <div><dt>Mandataires déclarés</dt><dd><?= e(implode(', ', array_filter([$connexion['cloudflareDeclare'] ? 'Cloudflare' : null, $connexion['autres'] > 0 ? $connexion['autres'] . ' adresse' . ($connexion['autres'] > 1 ? 's' : '') . ' ou plage' . ($connexion['autres'] > 1 ? 's' : '') : null])) ?: 'aucun') ?></dd></div>
      <div><dt>IP retenue</dt><dd><?= e(Masque::ip((string) $connexion['ip'])) ?> (<?= e(match ($connexion['source']) { 'cf-connecting-ip' => 'lue dans l\'en-tête de Cloudflare', 'x-forwarded-for' => 'lue dans la chaîne des mandataires', default => 'adresse de la connexion' }) ?>)</dd></div>
      <div><dt>HTTPS vu par Kinzo</dt><dd><?= View::capture('admin/pastille', $connexion['https'] ? ['ton' => 'succes', 'texte' => 'Oui'] : ['ton' => 'attention', 'texte' => 'Non']) ?></dd></div>
    </dl>
<?php if ($connexion['cloudflare'] && !$connexion['cloudflareDeclare']): ?>
    <p class="message message--erreur" role="alert">La connexion vient de Cloudflare, mais Cloudflare n'est pas déclaré : tous les visiteurs ont l'air d'avoir les adresses de Cloudflare, et les limites de débit les comptent ensemble. Ajouter <code>TRUSTED_PROXIES=cloudflare</code> au <code>.env</code> du serveur.</p>
<?php elseif ($connexion['cloudflare'] && $connexion['source'] === 'connexion'): ?>
    <p class="admin-note">Aucun en-tête de Cloudflare lisible : l'adresse retenue est celle de Cloudflare.</p>
<?php elseif (!$connexion['cloudflare'] && $connexion['enteteCloudflare']): ?>
    <p class="admin-note">L'en-tête de Cloudflare est ignoré, car la connexion ne vient pas d'une de ses adresses. C'est normal si le serveur a déjà remis l'adresse du visiteur (l'IP retenue est alors bien la tienne) ; sinon, cette page a été ouverte sans passer par Cloudflare.</p>
<?php elseif (!$connexion['cloudflare']): ?>
    <p class="admin-note">Connexion directe, sans Cloudflare.</p>
<?php endif ?>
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
  <section class="admin-bloc" id="journal-php" aria-labelledby="t-journal-php">
    <h2 id="t-journal-php">Journal PHP</h2>
<?php if ($journalPhp === null): ?>
    <p class="admin-vide">Aucun journal d'erreurs lisible sur ce serveur.</p>
<?php elseif ($journalPhp === []): ?>
    <p class="admin-vide">Aucune erreur notée.</p>
<?php else: ?>
    <details class="admin-deplier">
      <summary>Afficher les <?= count($journalPhp) ?> dernières entrées</summary>
      <ol class="admin-frise">
<?php foreach ($journalPhp as $l): ?>
        <li class="admin-frise__ligne"><span class="admin-frise__heure"><?= e(Format::moment($l['date'])) ?></span><span class="admin-frise__cause"><?= e($l['message']) ?></span></li>
<?php endforeach ?>
      </ol>
    </details>
    <p class="admin-note">Adresses e-mail, adresses IP et jetons masqués. Gardé 6 mois, comme les autres journaux techniques.</p>
<?php endif ?>
  </section>
</div>
<?= View::capture('admin/minuteur', ['zone' => $zone]) ?>
