<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Réglages, section « Notifications » (seulement si les clés VAPID sont réglées) : activer ou couper sur cet appareil
 * (notifications.js : autorisation du navigateur demandée au clic seulement, jamais à l'ouverture de la page), liste des
 * appareils abonnés avec « Retirer » (formulaires, sans JavaScript), une ligne par appareil ; au-delà de 3, les 2 plus
 * récents restent visibles et les autres passent dans un dépliant natif (details) : la page ne grandit pas avec le nombre
 * d'appareils (10 au plus). iPhone et iPad : la phrase sur l'écran d'accueil n'apparaît que dans Safari hors de l'appli
 * installée (le seul cas où le push manque sur iOS 16.4 et plus).
 * @var int $membre @var list<array{message: string, type: string, section?: string}> $messages
 */
use App\Core\Csrf;
use App\Notifications\Abonnements;
use App\Notifications\Vapid;

$appareils = Abonnements::liste($membre);
$mois = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];
$date = static fn (string $d): string => (int) substr($d, 8, 2) . ' ' . $mois[(int) substr($d, 5, 2) - 1] . ' ' . substr($d, 0, 4);
$debut = (int) config('notifications.heure_debut', 18);
// Jusqu'à 3 appareils : tous visibles. Au-delà : les 2 plus récents, puis le dépliant (jamais un dépliant d'un seul).
$visibles = count($appareils) <= 3 ? $appareils : array_slice($appareils, 0, 2);
$suite = array_slice($appareils, count($visibles));
$ligne = static function (array $a) use ($date): void { ?>
          <li class="notif__appareil" data-notif-empreinte="<?= e($a['empreinte']) ?>">
            <span class="notif__texte">
              <span class="notif__nom"><?= e($a['appareil']) ?><span class="notif__ici" hidden> (cet appareil)</span></span>
              <span class="notif__date">depuis le <?= e($date($a['cree_le'])) ?></span>
            </span>
            <form method="post" action="/notifications/retirer/">
              <?= Csrf::field('notifications') ?>
              <input type="hidden" name="id" value="<?= e((string) $a['id']) ?>">
              <button class="bouton-secondaire" type="submit" aria-label="Retirer <?= e($a['appareil']) ?>, abonné depuis le <?= e($date($a['cree_le'])) ?>">Retirer</button>
            </form>
          </li>
<?php };
?>
      <section class="mbr-section" id="notifications" aria-labelledby="t-notifications">
        <h2 class="mbr-section__titre" id="t-notifications">Notifications</h2>
        <?php partial('messages', ['messages' => $messages, 'classe' => 'mbr-message']) ?>
        <div class="notif__colonnes">
        <div class="notif__colonne">
        <p class="mbr-section__intro">Notifications de nouveaux épisodes : un signal sur ton téléphone ou ton ordinateur le jour où sort un épisode d'une série ou d'un anime que tu suis. Une seule par jour au plus, en fin de journée (à partir de <?= e((string) $debut) ?>&nbsp;h), et rien les jours sans sortie.</p>
        <div class="notif" data-notif data-notif-cle="<?= e((string) Vapid::clePublique()) ?>" hidden>
          <p class="mbr-section__intro notif__etat" data-notif-etat role="status"></p>
          <div class="mbr-actions">
            <form method="post" action="/notifications/abonnement/" data-notif-activer data-envoi-libre hidden>
              <?= Csrf::field('notifications') ?>
              <input type="hidden" name="endpoint" value="">
              <input type="hidden" name="p256dh" value="">
              <input type="hidden" name="auth" value="">
              <button class="bouton-secondaire" type="submit">Activer sur cet appareil</button>
            </form>
            <form method="post" action="/notifications/retirer/" data-notif-couper data-envoi-libre hidden>
              <?= Csrf::field('notifications') ?>
              <input type="hidden" name="endpoint" value="">
              <button class="bouton-secondaire" type="submit">Couper sur cet appareil</button>
            </form>
          </div>
        </div>
        <p class="mbr-section__intro" data-notif-sans-script>Pour les activer, ouvre cette page dans un navigateur avec JavaScript : c'est lui qui demande ton accord.</p>
        <p class="notif__note">Te déconnecter coupe les notifications sur cet appareil (réactive-les après ta reconnexion) ; ton thème et tes raccourcis restent.</p>
        </div>
        <div class="notif__colonne">
        <h3 class="notif__titre">Appareils abonnés</h3>
<?php if ($appareils === []): ?>
        <p class="mbr-section__intro">Aucun appareil pour le moment.</p>
<?php else: ?>
        <ul class="notif__appareils">
<?php foreach ($visibles as $a) { $ligne($a); } ?>
        </ul>
<?php if ($suite !== []): ?>
        <details class="notif__suite">
          <summary><span class="notif__voir">Voir les <?= count($suite) ?> autres appareils</span><span class="notif__masquer">Masquer les <?= count($suite) ?> autres appareils</span><?php partial('icone', ['nom' => 'chevron']) ?></summary>
          <ul class="notif__appareils">
<?php foreach ($suite as $a) { $ligne($a); } ?>
          </ul>
        </details>
<?php endif ?>
<?php endif ?>
        </div>
        </div>
      </section>
