<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Fenêtre du compte (visiteur) : connexion, création de compte et mot de passe oublié dans un même dialog, ouvert par
 * site.js depuis tout lien vers ces trois pages. Mêmes formulaires que les pages (mêmes adresses d'envoi, pot de miel,
 * délai, origine, case 15 ans), champs aux identifiants préfixés « f » pour rester uniques dans la page.
 * Une vue à la fois (attribut hidden) ; le dialog est nommé par le titre de la vue affichée. Réponse du serveur
 * (erreur, « Regarde tes e-mails ») : reprise dans la fenêtre par site.js ; sans JavaScript, la vraie page.
 * Croix hors du corps qui défile : toujours visible sur téléphone. Sans JavaScript, ce dialog n'est jamais ouvert.
 * @var ?string $retour page affichée (chemin local déjà validé par MembreController::retour), rendue après la connexion
 * @var array<string, string> $auClic feuille et scripts de la fenêtre chargés au premier geste (layout.php, site.js)
 */
use App\Core\FormGuard;
use App\Membre\MembreMails as M;

$retour = isset($retour) && is_string($retour) && $retour !== '/' ? $retour : null;
$champRetour = $retour !== null ? '<input type="hidden" name="retour" value="' . e($retour) . '">' : '';
$auClic = isset($auClic) && is_array($auClic) ? $auClic : [];
ob_start();
partial('icone', ['nom' => 'fermer']);
$fermer = (string) ob_get_clean();
?>
<dialog class="fenetre fenetre--compte" id="fenetre-compte" aria-labelledby="fc-titre-connexion" data-compte-fenetre<?php foreach ($auClic as $nom => $valeur): ?> <?= e((string) $nom) ?>="<?= e((string) $valeur) ?>"<?php endforeach ?>>
  <button class="icone-bouton fenetre__fermer" type="button" data-fenetre-fermer aria-label="Fermer"><?= $fermer ?></button>
  <div class="fenetre__corps">
    <section class="fenetre__vue" data-compte-vue="connexion" data-page="<?= e(M::chemin('connexion/')) ?>" aria-labelledby="fc-titre-connexion">
      <h2 class="fenetre__titre" id="fc-titre-connexion">Connexion</h2>
      <p class="fenetre__intro">Retrouve ta liste et coche l'épisode suivant.</p>
      <form class="mbr-form" method="post" action="<?= e(M::chemin('connexion/')) ?>" novalidate>
        <?= FormGuard::fields('membre-connexion') ?>
        <?= $champRetour ?>
        <?php partial('membre/champ', ['id' => 'fc-email', 'name' => 'email', 'label' => 'Adresse e-mail', 'type' => 'email', 'autocomplete' => 'username']) ?>
        <?php partial('password', ['id' => 'fc-mdp', 'name' => 'password', 'label' => 'Mot de passe', 'autocomplete' => 'current-password', 'forgotUrl' => M::chemin('mot-de-passe-oublie/')]) ?>
        <button class="bouton bouton--plein" type="submit">Se connecter</button>
      </form>
      <p class="fenetre__bas">Pas encore de compte ? <a class="lien" href="<?= e(M::chemin('inscription/')) ?>">Créer ton compte</a></p>
    </section>
    <section class="fenetre__vue" data-compte-vue="inscription" data-page="<?= e(M::chemin('inscription/')) ?>" aria-labelledby="fc-titre-inscription" hidden>
      <h2 class="fenetre__titre" id="fc-titre-inscription" data-compte-titre="Créer ton compte">Créer ton compte</h2>
      <p class="fenetre__intro">Gratuit, sans pub, sans pistage. Tous les champs sont obligatoires.</p>
<?php // Geste demandé sur une fiche (lien data-geste-titre, App\Suivi\GesteAttente) : posé par fenetre-compte.js, fait à la confirmation. ?>
      <p class="fenetre__intro" data-compte-annonce hidden></p>
      <form class="mbr-form" method="post" action="<?= e(M::chemin('inscription/')) ?>" novalidate>
        <?= FormGuard::fields('membre-inscription') ?>
        <?= $champRetour ?>
        <input type="hidden" name="geste" value="">
        <?php partial('membre/champ', ['id' => 'fi-pseudo', 'name' => 'pseudo', 'label' => 'Pseudo', 'autocomplete' => 'nickname', 'brut' => true, 'hint' => '3 à 20 caractères : lettres sans accent, chiffres ou _.']) ?>
        <?php partial('membre/champ', ['id' => 'fi-email', 'name' => 'email', 'label' => 'Adresse e-mail', 'type' => 'email', 'autocomplete' => 'email', 'hint' => 'Un lien de confirmation y part. Personne d\'autre ne la voit.']) ?>
        <?php partial('password', ['id' => 'fi-mdp', 'name' => 'password', 'label' => 'Mot de passe', 'autocomplete' => 'new-password', 'hint' => 'Une courte phrase de plusieurs mots : facile à retenir, dure à deviner.', 'force' => true, 'identifiantId' => 'fi-email']) ?>
        <div class="mbr-case">
          <input type="checkbox" id="fi-age" name="age" value="1" required>
          <label for="fi-age">J'ai 15 ans ou plus</label>
        </div>
        <p class="mbr-mention">Tes données servent seulement à faire marcher ton compte. Tu peux les télécharger ou supprimer ton compte quand tu veux. <a href="<?= e((string) config('membres.confidentialite', '/confidentialite/')) ?>">Politique de confidentialité</a></p>
        <button class="bouton bouton--plein" type="submit">Créer mon compte</button>
      </form>
      <p class="fenetre__bas">Déjà un compte&nbsp;? <a class="lien" href="<?= e(M::chemin('connexion/')) ?>">Se connecter</a></p>
    </section>
    <section class="fenetre__vue" data-compte-vue="oubli" data-page="<?= e(M::chemin('mot-de-passe-oublie/')) ?>" aria-labelledby="fc-titre-oubli" hidden>
      <h2 class="fenetre__titre" id="fc-titre-oubli">Mot de passe oublié</h2>
      <p class="fenetre__intro">Indique l'adresse e-mail de ton compte : tu recevras un lien pour choisir un nouveau mot de passe.</p>
      <form class="mbr-form" method="post" action="<?= e(M::chemin('mot-de-passe-oublie/')) ?>" novalidate>
        <?= FormGuard::fields('membre-oubli') ?>
        <?php partial('membre/champ', ['id' => 'fo-email', 'name' => 'email', 'label' => 'Adresse e-mail', 'type' => 'email', 'autocomplete' => 'username']) ?>
        <button class="bouton bouton--plein" type="submit">Recevoir le lien</button>
      </form>
      <p class="fenetre__bas"><a class="lien" href="<?= e(M::chemin('connexion/')) ?>">Retour à la connexion</a></p>
    </section>
  </div>
</dialog>
