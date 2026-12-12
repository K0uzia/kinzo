<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Politique de confidentialité (RGPD art. 13), traitements lus dans config/legal.php (nom, données, finalité, base si
 * elle diffère du contrat, durée). @var string $page_titre @var list<array<string, mixed>> $traitements
 */
$email = (string) config('legal.email', '');
?>
<?php partial('ariane', ['etapes' => [['/', 'Accueil'], ['/confidentialite/', $page_titre]]]) ?>
<article class="legal conteneur">
  <h1><?= e($page_titre) ?></h1>
  <p class="legal__intro">Kinzo garde le strict nécessaire pour tenir ton journal. Aucune publicité, aucun traceur, aucun cookie en dehors de celui qui te garde connecté.</p>
  <section aria-labelledby="c-donnees">
    <h2 id="c-donnees">Ce que Kinzo garde, et combien de temps</h2>
    <ul class="legal__cartes">
<?php foreach ($traitements as $t): ?>
      <li>
        <h3><?= e((string) ($t['nom'] ?? '')) ?></h3>
        <dl>
          <div><dt>Quoi</dt><dd><?= e((string) ($t['donnees'] ?? '')) ?></dd></div>
          <div><dt>Pourquoi</dt><dd><?= e((string) ($t['finalite'] ?? '')) ?></dd></div>
<?php if (is_string($t['base'] ?? null)): ?>
          <div><dt>Sur quelle base</dt><dd><?= e($t['base']) ?></dd></div>
<?php endif ?>
          <div><dt>Combien de temps</dt><dd><?= e((string) ($t['duree'] ?? '')) ?></dd></div>
        </dl>
      </li>
<?php endforeach ?>
    </ul>
    <p>Base légale : le contrat qui te lie à Kinzo quand tu crées ton compte (RGPD, article 6, 1, b), qui couvre aussi ce que tu demandes toi-même (amis, import, récap par e-mail, notifications) ; l'intérêt légitime pour les journaux de sécurité (article 6, 1, f).</p>
  </section>
  <section aria-labelledby="c-cookies">
    <h2 id="c-cookies">Cookies</h2>
    <p>Un seul cookie, technique, qui te garde connecté. Il n'a pas besoin de ton accord et ne sert à rien d'autre. Aucune mesure d'audience, aucun bouton de réseau social, aucune police ni aucun script chargés ailleurs.</p>
    <p>Sans compte, ou tant que tu n'as rien changé une fois connecté, ton thème et tes réglages d'affichage (taille du texte, contraste, liens soulignés, espacement, animations, police) restent dans ton navigateur (stockage local), sans cookie, et ne sont jamais envoyés au serveur. Une fois connecté, les changer les enregistre avec ton compte, pour tous tes appareils (voir « Tes réglages d'affichage » plus haut) ; une copie reste dans le navigateur. Si tu coupes les raccourcis clavier, ce choix reste dans ton navigateur, sans cookie. Thème, réglages et raccourcis reviennent à leur état de départ si tu effaces les données du site ; ils restent quand tu te déconnectes. La déconnexion efface les fichiers que Kinzo garde dans ton navigateur pour l'usage hors ligne et coupe les notifications de cet appareil.</p>
  </section>
  <section aria-labelledby="c-destinataires">
    <h2 id="c-destinataires">Qui voit tes données</h2>
    <p>Personne d'autre que l'éditeur de Kinzo. Rien n'est vendu ni partagé. Deux prestataires techniques traitent tes données pour le compte de Kinzo : Hostinger, qui héberge le serveur, la base et ses sauvegardes chiffrées, ainsi que la messagerie de kouzia.com par laquelle partent les e-mails de Kinzo ; Cloudflare, placé devant le site, qui reçoit chaque requête (ton adresse IP et la page demandée) pour la transmettre au serveur et le protéger, sans cookie ni script ajouté. Si tu actives les notifications, le service de notification de ton navigateur (Google, Mozilla, Apple ou Microsoft) reçoit l'adresse d'envoi de ton appareil et un signal vide, sans aucun texte. Les affiches sont copiées sur le serveur de Kinzo : ton navigateur ne contacte jamais TMDB.</p>
  </section>
  <section aria-labelledby="c-droits">
    <h2 id="c-droits">Tes droits</h2>
    <p>Tu peux consulter, corriger, télécharger ou supprimer tes données à tout moment depuis la page Réglages de ton compte, avec « Mes données (JSON) », « Mon historique (CSV) » et « Supprimer mon compte ». Tu peux aussi t'opposer à un traitement ou en demander la limitation.</p>
<?php if ($email !== ''): ?>
    <p>Une question, une demande : écris à <a href="mailto:<?= e($email) ?>"><?= e($email) ?></a>. Réponse sous un mois au plus.</p>
<?php endif ?>
    <p>Si tu estimes que tes droits ne sont pas respectés, tu peux saisir la <a href="https://www.cnil.fr/fr/plaintes">CNIL</a>.</p>
    <p>Kinzo est ouvert à partir de 15 ans.</p>
  </section>
</article>
