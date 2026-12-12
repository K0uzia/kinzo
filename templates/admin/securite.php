<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Sécurité de l'administration (/admin/securite/, maquette docs/maquettes/admin/maquette/securite.html) : bandeau (second
 * facteur, codes de secours restants, codes refusés et entrées sur 7 jours), dernières entrées en tableau, codes de
 * secours (montrés une seule fois, renouvellement confirmé dans une fenêtre), rappel de la remise à zéro. Avant
 * l'enrôlement (page isolée, seule ouverte) : mot de passe du compte, puis QR code dessiné par le serveur en SVG, clé à
 * recopier et premier code.
 * @var array{active: bool, depuis: ?string, codes: int, derniere_entree: ?string} $etat @var ?string $secret @var ?string $qr
 * @var ?list<string> $codes @var list<array{cree_le: string, action: string, resultat: string, ip: ?string}> $entrees
 * @var array{entrees: int, refus: int} $semaine @var ?string $erreurMdp @var ?string $erreurCode @var array<string, mixed> $membre
 */
use App\Admin\Format;
use App\Admin\Icones;
use App\Core\Csrf;

$ico = static fn (string $nom): string => Icones::svg($nom);
$total = (int) config('admin.codes_secours', 10);
$minutes = intdiv((int) config('admin.inactivite', 900), 60);
$derniere = null;
foreach ($entrees as $en) {
    if ($en['action'] === 'acces.entree') {
        $derniere = (string) $en['cree_le'];
        break;
    }
}
$derniere ??= $etat['derniere_entree'] !== null ? (string) $etat['derniere_entree'] : null;
$commande = '<code class="adm-mono">php scripts/admin.php ' . e((string) $membre['pseudo']) . ' --nouveau-code</code>';
?>
        <header class="adm-entete-page">
          <div class="adm-entete-page__textes">
            <h1 class="adm-entete-page__titre">Sécurité</h1>
            <p class="adm-entete-page__sous-titre"><?= $etat['active'] ? 'Second facteur actif. Zone fermée après ' . $minutes . ' min sans action, 1 heure au plus.' : 'Active le second facteur : sans lui, l\'administration reste fermée.' ?></p>
          </div>
        </header>
<?php if (!$etat['active']): ?>
        <section class="adm-carte" id="second-facteur" aria-labelledby="t-facteur">
          <div class="adm-carte__entete"><h2 class="adm-carte__titre" id="t-facteur">Second facteur</h2></div>
          <div class="adm-carte__corps adm-pile">
<?php if ($secret === null): ?>
            <p class="adm-meta">Une application d'authentification (Aegis, 2FAS, Google Authenticator, l'app Mots de passe de l'iPhone…) donne un code à 6 chiffres qui change toutes les 30 secondes. Pour commencer, saisis de nouveau le mot de passe de ton compte.</p>
            <form class="adm-pile kza-etroit" method="post" action="/admin/securite/enroler/" novalidate>
              <?= Csrf::field() ?>
              <div class="adm-champ">
                <label class="adm-champ__libelle" for="s-mdp">Mot de passe du compte</label>
<?php if ($erreurMdp !== null): ?>
                <span class="adm-champ__erreur" id="s-mdp-refus" role="alert"><?= $ico('erreur') ?><?= e($erreurMdp) ?></span>
<?php endif ?>
                <input class="adm-saisie" id="s-mdp" name="password" type="password" autocomplete="current-password" spellcheck="false" autocapitalize="off" required<?= $erreurMdp !== null ? ' aria-invalid="true" aria-describedby="s-mdp-refus" autofocus' : '' ?>>
              </div>
              <div class="adm-rangee"><button class="btn" type="submit">Continuer</button></div>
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
              <form class="adm-pile" method="post" action="/admin/securite/confirmer/" novalidate>
                <?= Csrf::field() ?>
                <div class="champ-code">
                  <label for="s-code">Premier code</label>
                  <p class="aide" id="s-code-aide">Le code à 6 chiffres affiché par l'application. Le QR code reste valable 10 minutes.</p>
<?php if ($erreurCode !== null): ?>
                  <p class="erreur" id="s-code-erreur"><?= $ico('erreur') ?><span><?= e($erreurCode) ?></span></p>
<?php endif ?>
                  <div class="code-cases" data-code-cases>
                    <input id="s-code" name="code" type="text" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" minlength="6" maxlength="6" spellcheck="false" required aria-describedby="s-code-aide<?= $erreurCode !== null ? ' s-code-erreur' : '' ?>"<?= $erreurCode !== null ? ' aria-invalid="true" autofocus' : '' ?>>
                    <div class="cases" aria-hidden="true"><span class="case-code"></span><span class="case-code"></span><span class="case-code"></span><span class="case-code"></span><span class="case-code"></span><span class="case-code"></span></div>
                  </div>
                </div>
                <div class="adm-rangee"><button class="btn" type="submit">Activer</button></div>
              </form>
            </div>
<?php endif ?>
          </div>
        </section>
<?php else: ?>
        <section class="adm-carte adm-bandeau" id="second-facteur" aria-labelledby="t-facteur">
          <h2 class="adm-masque" id="t-facteur">Accès</h2>
          <dl class="adm-indicateurs">
            <div class="adm-indicateur"><dt>Second facteur</dt><dd class="adm-indicateur__valeur">Actif</dd><dd class="adm-indicateur__sous">depuis le <?= e(Format::jour((string) $etat['depuis'])) ?></dd></div>
            <div class="adm-indicateur"><dt>Codes de secours</dt><dd class="adm-indicateur__valeur"><?= (int) $etat['codes'] ?> <small>sur <?= $total ?></small></dd><dd class="adm-indicateur__sous">un code ne sert qu'une fois</dd></div>
            <div class="adm-indicateur"><dt>Codes refusés, 7 jours</dt><dd class="adm-indicateur__valeur"><?= (int) $semaine['refus'] ?></dd><dd class="adm-indicateur__sous">5 essais, puis 15 minutes d'attente</dd></div>
            <div class="adm-indicateur"><dt>Entrées, 7 jours</dt><dd class="adm-indicateur__valeur"><?= (int) $semaine['entrees'] ?></dd><dd class="adm-indicateur__sous"><?= $derniere !== null ? 'dernière le ' . e(Format::moment($derniere)) : 'aucune' ?></dd></div>
          </dl>
        </section>
<?php if ($codes !== null && $codes !== []): ?>
        <section class="adm-carte" id="codes" aria-labelledby="t-codes">
          <div class="adm-carte__entete"><h2 class="adm-carte__titre" id="t-codes">Tes codes de secours</h2></div>
          <div class="adm-carte__corps adm-pile">
            <p><strong>Note-les maintenant, hors de ton téléphone</strong> (gestionnaire de mots de passe, papier) : ils ne seront plus montrés. Chacun ouvre l'administration une seule fois, si ton téléphone n'est pas là.</p>
            <ol class="admin-codes" aria-label="Codes de secours">
<?php foreach ($codes as $c): ?>
              <li><code><?= e($c) ?></code></li>
<?php endforeach ?>
            </ol>
          </div>
        </section>
<?php endif ?>
        <div class="kza-grille kza-grille--large-etroite">
          <section class="adm-carte" aria-labelledby="t-entrees">
            <div class="adm-carte__entete"><h2 class="adm-carte__titre" id="t-entrees">Dernières entrées</h2><a class="adm-lien" href="/admin/journal/?filtre=acces">Journal des accès</a></div>
<?php if ($entrees === []): ?>
            <div class="adm-carte__corps"><p class="adm-meta">Aucune entrée notée.</p></div>
<?php else: ?>
            <div class="adm-tableau-cadre">
              <table class="adm-tableau adm-tableau--empile kza-tableau">
                <caption class="adm-masque">Cinq dernières tentatives d'entrée dans l'administration</caption>
                <thead><tr><th scope="col">Quand</th><th scope="col">Résultat</th><th scope="col">Adresse IP</th></tr></thead>
                <tbody>
<?php foreach ($entrees as $en): $ok = $en['resultat'] === 'reussi' && $en['action'] !== 'acces.code-refuse' && $en['action'] !== 'acces.trop-essais'; ?>
                  <tr><th scope="row"><time datetime="<?= e(str_replace(' ', 'T', substr((string) $en['cree_le'], 0, 16))) ?>"><?= e(Format::moment((string) $en['cree_le'])) ?></time></th><td data-label="Résultat"><?= Icones::pastille($ok ? 'succes' : 'erreur', $ok ? ($en['action'] === 'acces.secours' ? 'Code de secours' : 'Réussi') : 'Échec') ?></td><td data-label="Adresse IP"><span class="adm-mono"><?= e((string) ($en['ip'] ?? 'inconnue')) ?></span></td></tr>
<?php endforeach ?>
                </tbody>
              </table>
            </div>
<?php endif ?>
          </section>
          <section class="adm-carte" aria-labelledby="t-secours">
            <div class="adm-carte__entete"><h2 class="adm-carte__titre" id="t-secours">Codes de secours</h2></div>
            <div class="adm-carte__corps adm-pile">
              <p class="adm-meta"><?= $etat['codes'] > 1 ? 'Il te reste ' . $etat['codes'] . ' codes de secours.' : ($etat['codes'] === 1 ? 'Il te reste un seul code de secours.' : 'Il ne te reste aucun code de secours.') ?><?= $etat['codes'] <= 3 ? ' Crée de nouveaux codes.' : '' ?> En créer de nouveaux rend les anciens inutilisables.</p>
              <div class="adm-rangee">
                <button class="btn btn--neutre btn--petit admin-js-seul" type="button" data-confirmer="confirmer-codes"><?= $ico('cle') ?>Créer de nouveaux codes</button>
                <form class="admin-sans-js" method="post" action="/admin/securite/codes/"><?= Csrf::field() ?><button class="btn btn--neutre btn--petit" type="submit"><?= $ico('cle') ?>Créer de nouveaux codes (les anciens ne marcheront plus)</button></form>
              </div>
              <dialog class="adm-dialogue" id="confirmer-codes" aria-labelledby="confirmer-codes-titre">
                <h2 class="adm-dialogue__titre" id="confirmer-codes-titre">Créer de nouveaux codes ?</h2>
                <p>Les codes de secours actuels ne marcheront plus. Les nouveaux seront montrés une seule fois.</p>
                <form class="kza-actions" method="post" action="/admin/securite/codes/">
                  <?= Csrf::field() ?>
                  <button class="btn btn--neutre" type="button" data-fenetre-fermer>Annuler</button>
                  <button class="btn" type="submit">Créer les codes</button>
                </form>
              </dialog>
              <p class="adm-meta">Téléphone perdu sans code de secours : sur le serveur (accès SSH de l'hébergement, dans le dossier du site), <?= $commande ?>, puis un nouvel enrôlement ici.</p>
            </div>
          </section>
        </div>
<?php endif ?>
<?php if (!$etat['active']): ?>
        <p class="kza-hors-carte">Téléphone perdu sans code de secours : sur le serveur (accès SSH de l'hébergement, dans le dossier du site), <?= $commande ?>.</p>
<?php endif ?>
