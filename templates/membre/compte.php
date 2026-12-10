<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Réglages (/reglages/, maquette docs/maquettes/refonte-parcours/reglages.md) : bandeau de la section « Moi » (dessin du
 * profil, sans ses onglets), sommaire des rubriques (colonne collante sur ordinateur, onglets sur téléphone ; rubrique
 * en vue marquée par reglages.js), puis les rubriques :
 * - Profil : pseudo, avatar, visibilité, envoi classique (l'avatar de l'en-tête change avec lui) ;
 * - Compte : adresse e-mail et mot de passe résumés en une ligne, formulaires en volets [data-fenetre-titre] ouverts dans
 *   la fenêtre des formulaires avec JavaScript (avis-fenetre.js ; refus gardé dans la fenêtre, réussite : ligne relue,
 *   data-zone), dépliés dans la page sans lui (ouverts d'office après un refus) ; déconnexion ;
 * - Préférences : réglages d'affichage (App\Membre\Preferences) au dessin du panneau de l'en-tête (affichage.css),
 *   appliqués et enregistrés à chaque choix avec JavaScript (affichage.js), par le bouton sans lui ; raccourcis clavier
 *   (F32, avec JavaScript seulement) ; lien vers le récap du calendrier ;
 * - Notifications (templates/notifications/reglage, si les clés VAPID sont réglées) ;
 * - Mes données : import, export, suppression du compte (volet en fenêtre, envoi classique : la page change).
 * @var array{id: int, email: string, pseudo: string, avatar: string, visibilite: string, cree_le: string, derniere_connexion: ?string} $membre
 * @var array<string, mixed> $profil @var array<string, mixed> $adresse @var array<string, mixed> $motDePasse saisies et erreurs rendues
 * Facultatif : array<string, string> $suppression erreurs de la suppression envoyée depuis cette page.
 * @var list<array{url: string, libelle: string, description?: string}> $liens @var list<array{message: string, type: string}> $flashes
 */
use App\Core\Csrf;
use App\Membre\MembreMails as M;
use App\Membre\Preferences;
use App\Membre\Profil;

$err = static fn (array $f, string $k): ?string => is_string($f['_errors'][$k] ?? null) ? $f['_errors'][$k] : null;
$val = static fn (array $f, string $k, string $defaut): string => is_string($f[$k] ?? null) ? $f[$k] : $defaut;
$mois = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];
$depuis = (int) substr($membre['cree_le'], 8, 2) . ' ' . $mois[(int) substr($membre['cree_le'], 5, 2) - 1] . ' ' . substr($membre['cree_le'], 0, 4);
$alerte = '<svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true" focusable="false"><path d="M12 2a10 10 0 1 0 0 20 10 10 0 0 0 0-20Zm1 15h-2v-2h2Zm0-4h-2V7h2Z"/></svg>';
// Message d'une rubrique (redirection vers son ancre) : en tête de cette rubrique, pas sous le titre de la page.
$messagesDe = static fn (string $section): array => array_values(array_filter($flashes, static fn (array $f): bool => ($f['section'] ?? null) === $section));
// Réglages d'affichage enregistrés avec le compte, sinon ceux de départ (avec JavaScript, affichage.js recoche ceux de ce navigateur).
$affichage = isset($affichage) && is_array($affichage) ? Preferences::propre($affichage) : Preferences::defaut();
$avatars = Profil::avatars();
$visibilites = Profil::VISIBILITES;
$suppression = isset($suppression) && is_array($suppression) ? $suppression : [];
// Notifications de nouveaux épisodes (templates/notifications/reglage) : seulement avec des clés VAPID réglées.
$notifications = class_exists(App\Notifications\Vapid::class) && App\Notifications\Vapid::disponible();
$ico = static fn (string $d): string => '<svg class="mbr-ico" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="' . $d . '"/></svg>';
$visible = match ($membre['visibilite']) {
    'public' => 'Ton profil est public : tous les membres de Kinzo le voient.',
    'prive' => 'Ton profil est privé : toi seul le vois.',
    default => 'Ton profil est réservé à tes amis.',
};
// Rubriques du sommaire : ancre => nom.
$rubriques = ['profil' => 'Profil', 'compte' => 'Compte', 'preferences' => 'Préférences', ...($notifications ? ['notifications' => 'Notifications'] : []), 'donnees' => 'Mes données'];
// Volets du compte : ouverts d'office après un refus (sans JavaScript, le formulaire reste visible avec ses erreurs).
$adresseOuverte = ($adresse['_errors'] ?? []) !== [];
$mdpOuvert = ($motDePasse['_errors'] ?? []) !== [];
$suppressionOuverte = $suppression !== [];
// Interrupteur de la rubrique Préférences (dessin du panneau de l'en-tête) ; $inverse : case « Cacher… » cochée quand
// la valeur est fausse, envoyée à 0 après son champ caché à 1 (Preferences::INVERSES).
$interrupteur = static function (string $nom) use ($affichage): void {
    [, $libelle, $aide] = Preferences::OPTIONS[$nom];
    $inverse = in_array($nom, Preferences::INVERSES, true);
    $coche = $inverse ? !$affichage[$nom] : (bool) $affichage[$nom];
    ?>
              <li><label class="affichage__option" for="pref-<?= e($nom) ?>">
                <span class="affichage__texte"><span class="affichage__libelle" id="pref-<?= e($nom) ?>-nom"><?= e($libelle) ?></span><span class="affichage__aide" id="pref-<?= e($nom) ?>-aide"><?= e($aide) ?></span></span>
                <?php if ($inverse): ?><input type="hidden" name="<?= e($nom) ?>" value="1"><?php endif ?>
                <input class="affichage__interrupteur" type="checkbox" role="switch" aria-labelledby="pref-<?= e($nom) ?>-nom" id="pref-<?= e($nom) ?>" name="<?= e($nom) ?>" value="<?= $inverse ? '0' : '1' ?>" data-affichage="<?= e($nom) ?>"<?= $inverse ? ' data-affichage-inverse' : '' ?> aria-describedby="pref-<?= e($nom) ?>-aide"<?= $coche ? ' checked' : '' ?>>
              </label></li>
<?php
};
?>
<div class="mbr mbr--compte">
<?php partial('ariane', ['etapes' => [['/', 'Accueil'], [M::page(), 'Réglages']]]) ?>
  <header class="profil-entete mbr-bandeau">
    <span class="avatar profil-entete__avatar"><?php partial('avatar', ['avatar' => $membre['avatar']]) ?></span>
    <div class="profil-entete__texte">
      <h1>Réglages</h1>
      <p class="profil-entete__meta"><span><?= e($visible) ?></span><span>Sur Kinzo depuis le <?= e($depuis) ?>.</span></p>
    </div>
    <div class="profil-entete__action"><a class="bouton-secondaire" href="/@<?= e(rawurlencode($membre['pseudo'])) ?>/">Voir mon profil</a></div>
  </header>
  <?php partial('membre/messages', ['flashes' => $flashes]) ?>
  <div class="mbr-compte">
    <nav class="mbr-sommaire onglets-filtre" aria-label="Rubriques des réglages" data-reglages-sommaire>
      <ul>
        <?php foreach ($rubriques as $ancre => $nom): ?>
        <li><a class="mbr-sommaire__lien" href="#<?= e($ancre) ?>"><?= e($nom) ?></a></li>
        <?php endforeach ?>
        <?php foreach ($liens as $l): ?>
        <li><a class="mbr-sommaire__lien" href="<?= e($l['url']) ?>"><?= e($l['libelle']) ?></a></li>
        <?php endforeach ?>
      </ul>
    </nav>
    <div class="mbr-sections">
      <section class="mbr-section" id="profil" aria-labelledby="t-profil">
        <h2 class="mbr-section__titre" id="t-profil">Profil</h2>
        <?php partial('messages', ['messages' => $messagesDe('profil'), 'classe' => 'mbr-message']) ?>
        <form class="mbr-form mbr-form--profil" method="post" action="<?= e(M::chemin('profil/')) ?>" novalidate>
          <?= Csrf::field('membre-profil') ?>
          <?php partial('membre/champ', ['id' => 'p-pseudo', 'name' => 'pseudo', 'label' => 'Pseudo', 'value' => $val($profil, 'pseudo', $membre['pseudo']), 'autocomplete' => 'nickname', 'brut' => true, 'hint' => '3 à 20 caractères : lettres sans accent, chiffres ou _. Ton profil change d\'adresse avec lui.', 'error' => $err($profil, 'pseudo')]) ?>

          <?php $erreurAvatar = $err($profil, 'avatar'); $avatarCoche = $val($profil, 'avatar', $membre['avatar']); ?>
          <fieldset class="mbr-choix mbr-choix--avatar" aria-describedby="p-avatar-aide<?= $erreurAvatar !== null ? ' p-avatar-erreur' : '' ?>">
            <legend class="mbr-choix__titre">Avatar</legend>
            <p class="champ-aide" id="p-avatar-aide">Un dessin pour te reconnaître, à côté de ton pseudo.</p>
            <?php if ($erreurAvatar !== null): ?><p class="champ-erreur" id="p-avatar-erreur"><?= $alerte ?><?= e($erreurAvatar) ?></p><?php endif ?>
            <div class="mbr-avatars">
              <?php foreach ($avatars as $nom => $libelle): ?>
              <label class="mbr-avatar">
                <input class="mbr-avatar__radio" type="radio" name="avatar" value="<?= e($nom) ?>"<?= $nom === $avatarCoche ? ' checked' : '' ?>>
                <span class="avatar mbr-avatar__dessin"><?php partial('avatar', ['avatar' => $nom]) ?></span>
                <span class="mbr-avatar__nom"><?= e($libelle) ?></span>
                <span class="mbr-avatar__coche"><?php partial('icone', ['nom' => 'coche']) ?></span>
              </label>
              <?php endforeach ?>
            </div>
          </fieldset>

          <?php $erreurVisibilite = $err($profil, 'visibilite'); $visibiliteCochee = $val($profil, 'visibilite', $membre['visibilite']); ?>
          <fieldset class="mbr-choix mbr-choix--visibilite" aria-describedby="p-visibilite-aide<?= $erreurVisibilite !== null ? ' p-visibilite-erreur' : '' ?>">
            <legend class="mbr-choix__titre">Qui voit ton profil</legend>
            <p class="champ-aide" id="p-visibilite-aide">Ton profil regroupe tes derniers titres, tes stats, ton top 10 et la comparaison avec toi.</p>
            <?php if ($erreurVisibilite !== null): ?><p class="champ-erreur" id="p-visibilite-erreur"><?= $alerte ?><?= e($erreurVisibilite) ?></p><?php endif ?>
            <div class="mbr-cartes">
              <?php foreach ($visibilites as $valeur => [$libelle, $phrase]): ?>
              <div class="mbr-case mbr-case--radio mbr-case--carte">
                <input type="radio" id="p-visibilite-<?= e($valeur) ?>" name="visibilite" value="<?= e($valeur) ?>" aria-describedby="p-visibilite-<?= e($valeur) ?>-aide"<?= $valeur === $visibiliteCochee ? ' checked' : '' ?>>
                <label for="p-visibilite-<?= e($valeur) ?>"><?= e($libelle) ?></label>
                <p class="champ-aide mbr-case__aide" id="p-visibilite-<?= e($valeur) ?>-aide"><?= e($phrase) ?></p>
              </div>
              <?php endforeach ?>
            </div>
          </fieldset>

          <div class="mbr-actions"><button class="bouton" type="submit">Enregistrer le profil</button></div>
        </form>
      </section>

      <section class="mbr-section" id="compte" aria-labelledby="t-compte">
        <h2 class="mbr-section__titre" id="t-compte">Compte</h2>
        <ul class="mbr-lignes">
          <li class="mbr-ligne" id="adresse" data-zone="adresse">
            <div class="mbr-ligne__texte">
              <h3 class="mbr-ligne__titre">Adresse e-mail</h3>
              <p class="mbr-ligne__valeur mbr-adresse-ligne"><?= e($membre['email']) ?></p>
              <?php partial('messages', ['messages' => $messagesDe('adresse'), 'classe' => 'mbr-message']) ?>
            </div>
            <details class="mbr-volet" data-fenetre-titre="Changer d'adresse e-mail"<?= $adresseOuverte ? ' open' : '' ?>>
              <summary class="bouton-secondaire">Changer<span class="sr"> d'adresse e-mail</span></summary>
              <p class="mbr-section__intro">Adresse actuelle : <strong class="mbr-adresse"><?= e($membre['email']) ?></strong>. Elle reste valable jusqu'au clic sur le lien que reçoit la nouvelle.</p>
              <form class="mbr-form" method="post" action="<?= e(M::chemin('adresse/')) ?>" novalidate>
                <?= Csrf::field('membre-adresse') ?>
                <?php partial('membre/champ', ['id' => 'a-email', 'name' => 'email', 'label' => 'Nouvelle adresse e-mail', 'type' => 'email', 'value' => $val($adresse, 'email', ''), 'autocomplete' => 'email', 'error' => $err($adresse, 'email')]) ?>
                <?php partial('password', ['id' => 'a-mdp', 'name' => 'password', 'label' => 'Mot de passe actuel', 'autocomplete' => 'current-password', 'error' => $err($adresse, 'password')]) ?>
                <div class="mbr-actions"><button class="bouton" type="submit">Envoyer le lien</button></div>
              </form>
            </details>
          </li>
          <li class="mbr-ligne" id="mot-de-passe" data-zone="mot-de-passe">
            <div class="mbr-ligne__texte">
              <h3 class="mbr-ligne__titre">Mot de passe</h3>
              <p class="mbr-ligne__valeur">En le changeant, tu fermes tes autres sessions ouvertes.</p>
              <?php partial('messages', ['messages' => $messagesDe('mot-de-passe'), 'classe' => 'mbr-message']) ?>
            </div>
            <details class="mbr-volet" data-fenetre-titre="Changer de mot de passe"<?= $mdpOuvert ? ' open' : '' ?>>
              <summary class="bouton-secondaire">Changer<span class="sr"> de mot de passe</span></summary>
              <p class="mbr-section__intro">Tes autres sessions ouvertes seront fermées ; celle-ci reste active.</p>
              <form class="mbr-form" method="post" action="<?= e(M::chemin('mot-de-passe/')) ?>" novalidate>
                <?= Csrf::field('membre-mot-de-passe') ?>
                <input type="text" id="m-identifiant" value="<?= e($membre['email']) ?>" autocomplete="username" readonly hidden>
                <?php partial('password', ['id' => 'm-actuel', 'name' => 'actuel', 'label' => 'Mot de passe actuel', 'autocomplete' => 'current-password', 'error' => $err($motDePasse, 'actuel')]) ?>
                <?php partial('password', ['id' => 'm-nouveau', 'name' => 'password', 'label' => 'Nouveau mot de passe', 'autocomplete' => 'new-password', 'force' => true, 'identifiantId' => 'm-identifiant', 'error' => $err($motDePasse, 'password')]) ?>
                <div class="mbr-actions"><button class="bouton" type="submit">Changer le mot de passe</button></div>
              </form>
            </details>
          </li>
          <li class="mbr-ligne">
            <div class="mbr-ligne__texte">
              <h3 class="mbr-ligne__titre">Session</h3>
              <p class="mbr-ligne__valeur">Connecté sur cet appareil. Te déconnecter y coupe aussi les notifications.</p>
            </div>
            <form method="post" action="<?= e(M::chemin('deconnexion/')) ?>" data-deconnexion>
              <?= Csrf::field() ?>
              <input type="hidden" name="endpoint" value="">
              <button class="bouton-secondaire" type="submit"><?= $ico('M15 4h4v16h-4M10 8l-4 4 4 4M6 12h10') ?>Se déconnecter</button>
            </form>
          </li>
        </ul>
      </section>

      <section class="mbr-section" id="preferences" aria-labelledby="t-preferences">
        <h2 class="mbr-section__titre" id="t-preferences">Préférences</h2>
        <?php partial('messages', ['messages' => $messagesDe('preferences'), 'classe' => 'mbr-message']) ?>
        <p class="mbr-section__intro">Sur toutes les pages et tous tes appareils. Le bouton Réglages d'affichage de l'en-tête change les mêmes.</p>
        <?php // Thème et réglages d'affichage (App\Membre\Preferences), enregistrés avec le compte : formulaire sans JavaScript ; avec lui (affichage.js), chaque choix s'applique et s'enregistre tout de suite, comme dans le panneau de l'en-tête. ?>
        <form class="mbr-form" method="post" action="<?= e(M::chemin('affichage/')) ?>" data-affichage-formulaire>
          <?= Csrf::field('membre-affichage') ?>
          <div class="mbr-prefs">
          <div class="mbr-paire">
          <fieldset class="affichage__groupe">
            <legend class="affichage__legende">Thème</legend>
            <div class="mbr-avatars mbr-themes">
              <?php foreach (['dark' => ['salle', 'Salle (sombre)'], 'light' => ['jour', 'Jour (clair)']] as $valeur => [$image, $libelle]): ?>
              <label class="mbr-avatar">
                <input class="mbr-avatar__radio" type="radio" name="theme" value="<?= e($valeur) ?>" data-affichage="theme"<?= $valeur === $affichage['theme'] ? ' checked' : '' ?>>
                <img src="/assets/img/theme-<?= e($image) ?>.svg" width="96" height="64" alt="">
                <span class="mbr-avatar__nom"><?= e($libelle) ?></span>
                <span class="mbr-avatar__coche"><?php partial('icone', ['nom' => 'coche']) ?></span>
              </label>
              <?php endforeach ?>
            </div>
          </fieldset>
          <fieldset class="affichage__groupe">
            <legend class="affichage__legende">Texte</legend>
            <fieldset class="affichage__sous-groupe">
              <legend class="sr">Taille du texte</legend>
              <div class="affichage__segments affichage__segments--tailles">
                <?php foreach (Preferences::TAILLES as $valeur => $libelle): $valeur = (string) $valeur; // clés numériques : entiers pour PHP ?>
                <label class="affichage__segment">
                  <input type="radio" id="pref-texte-<?= e($valeur) ?>" name="texte" value="<?= e($valeur) ?>" data-affichage="texte"<?= $valeur === $affichage['texte'] ? ' checked' : '' ?>>
                  <span class="affichage__choix"><span class="affichage__exemple" aria-hidden="true">Aa</span><span><?= e($libelle) ?></span></span>
                </label>
                <?php endforeach ?>
              </div>
            </fieldset>
            <ul class="affichage__options">
<?php $interrupteur('police') ?>
            </ul>
          </fieldset>
          </div>
          <fieldset class="affichage__groupe">
            <legend class="affichage__legende">Lecture</legend>
            <ul class="affichage__options">
<?php $interrupteur('contraste'); $interrupteur('liens'); $interrupteur('espacement') ?>
            </ul>
          </fieldset>
          <div class="mbr-prefs__pile">
          <fieldset class="affichage__groupe">
            <legend class="affichage__legende">Mouvement</legend>
            <ul class="affichage__options">
<?php $interrupteur('mouvement') ?>
            </ul>
          </fieldset>
          <fieldset class="affichage__groupe">
            <legend class="affichage__legende">Épisodes</legend>
            <ul class="affichage__options">
<?php foreach (Preferences::INVERSES as $nom) { $interrupteur($nom); } ?>
            </ul>
          </fieldset>
          </div>
          <?php // Raccourcis (raccourcis.js, réglage de ce navigateur, sans nom : jamais envoyé avec le formulaire), rangés avec les autres groupes. ?>
          <div class="mbr-prefs__clavier" data-raccourcis-reglage hidden>
          <fieldset class="affichage__groupe">
            <legend class="affichage__legende">Clavier</legend>
            <ul class="affichage__options">
              <li><label class="affichage__option" for="pref-raccourcis">
                <span class="affichage__texte"><span class="affichage__libelle" id="pref-raccourcis-nom">Raccourcis clavier</span><span class="affichage__aide" id="pref-raccourcis-aide">Sur ordinateur : <kbd>/</kbd> pour chercher, <kbd>V</kbd> pour cocher Vu sur une fiche, <kbd>←</kbd> et <kbd>→</kbd> pour passer d'un épisode à l'autre sur la page d'une saison. Jamais pendant que tu écris. Dans ce navigateur.</span></span>
                <input class="affichage__interrupteur" type="checkbox" role="switch" aria-labelledby="pref-raccourcis-nom" id="pref-raccourcis" aria-describedby="pref-raccourcis-aide" checked>
              </label></li>
            </ul>
          </fieldset>
          </div>
          </div>
          <p class="mbr-etat" role="status" data-affichage-etat></p>
          <div class="mbr-actions" data-affichage-envoyer><button class="bouton" type="submit">Enregistrer l'affichage</button></div>
        </form>
        <p class="mbr-section__intro">Le récap des sorties de tes séries par e-mail, chaque lundi, se règle sur la page <a href="/calendrier/#recap">Calendrier</a>.</p>
      </section>
<?php if ($notifications): ?>
<?= App\Core\View::capture('notifications/reglage', ['membre' => $membre['id'], 'messages' => $messagesDe('notifications')]) ?>
<?php endif ?>

      <section class="mbr-section" id="donnees" aria-labelledby="t-donnees">
        <h2 class="mbr-section__titre" id="t-donnees">Mes données</h2>
        <ul class="mbr-lignes">
          <li class="mbr-ligne">
            <div class="mbr-ligne__texte">
              <h3 class="mbr-ligne__titre">Importer mon historique</h3>
              <p class="mbr-ligne__valeur">Tu viens de TV Time, de Letterboxd ou de MyAnimeList&nbsp;? Kinzo remplit ta liste sans rien ressaisir.</p>
            </div>
            <a class="bouton-secondaire" href="<?= e(rtrim(M::page(), '/') . '/import/') ?>"><?= $ico('M12 20V9M7 14l5-5 5 5M4 4h16') ?>Importer</a>
          </li>
          <li class="mbr-ligne">
            <div class="mbr-ligne__texte">
              <h3 class="mbr-ligne__titre">Télécharger mes données</h3>
              <p class="mbr-ligne__valeur">Tout ce que Kinzo garde sur toi en JSON, ou ta liste et chaque visionnage en CSV pour un tableur.</p>
            </div>
            <div class="mbr-ligne__actions">
              <a class="bouton-secondaire" href="<?= e(M::chemin('mes-donnees.json')) ?>" download><?= $ico('M12 4v11M7 10l5 5 5-5M4 20h16') ?>JSON<span class="sr"> : toutes mes données</span></a>
              <a class="bouton-secondaire" href="<?= e(M::chemin('mes-donnees.csv')) ?>" download><?= $ico('M12 4v11M7 10l5 5 5-5M4 20h16') ?>CSV<span class="sr"> : mon historique</span></a>
            </div>
          </li>
          <li class="mbr-ligne" id="suppression">
            <div class="mbr-ligne__texte">
              <h3 class="mbr-ligne__titre">Supprimer mon compte</h3>
              <p class="mbr-ligne__valeur">Définitif : ton profil et tout ton historique partent avec lui.</p>
            </div>
            <?php $cocheErreur = $suppression['confirmer'] ?? null; ?>
            <details class="mbr-volet" data-fenetre-titre="Supprimer mon compte"<?= $suppressionOuverte ? ' open' : '' ?>>
              <summary class="bouton-secondaire bouton--danger"><?= $ico('M4 7h16M10 11v6M14 11v6M6 7l1 13h10l1-13M9 7V4h6v3') ?>Supprimer<span class="sr"> mon compte</span></summary>
              <p class="mbr-section__intro">Ton compte, ton profil et tout ton historique (vus, notes, listes) seront supprimés définitivement. Tu peux d'abord <a href="<?= e(M::chemin('mes-donnees.json')) ?>" download>télécharger tes données</a>.</p>
              <?php if (isset($suppression['_'])): ?><p class="message message--erreur mbr-message" role="alert"><?= e($suppression['_']) ?></p><?php endif ?>
              <?php // Envoi classique, même depuis la fenêtre (data-envoi="normal") : la réussite mène à l'accueil, un refus revient ici, volet ouvert. ?>
              <form class="mbr-form" method="post" action="<?= e(M::chemin('suppression/')) ?>" novalidate data-envoi="normal">
                <?= Csrf::field('membre-suppression') ?>
                <input type="hidden" name="depuis" value="reglages">
                <?php partial('password', ['id' => 's-mdp', 'name' => 'password', 'label' => 'Mot de passe', 'autocomplete' => 'current-password', 'hint' => 'Pour confirmer que c\'est bien toi.', 'error' => $suppression['password'] ?? null]) ?>
                <div class="mbr-case<?= $cocheErreur !== null ? ' mbr-case--erreur' : '' ?>">
                  <?php if ($cocheErreur !== null): ?><p class="champ-erreur" id="s-confirmer-erreur"><?= $alerte ?><?= e($cocheErreur) ?></p><?php endif ?>
                  <input type="checkbox" id="s-confirmer" name="confirmer" value="1" required<?= $cocheErreur !== null ? ' aria-invalid="true" aria-describedby="s-confirmer-erreur"' : '' ?><?= autofocus_erreur($cocheErreur !== null) ?>>
                  <label for="s-confirmer">Je comprends que la suppression est définitive.</label>
                </div>
                <?php // « Garder mon compte » : dans la fenêtre seulement (site.js la ferme) ; dans la page, le volet se replie par son bouton. ?>
                <div class="mbr-actions"><button class="bouton bouton--danger" type="submit">Supprimer définitivement</button><button class="bouton-secondaire mbr-garder" type="button" data-fenetre-fermer>Garder mon compte</button></div>
              </form>
            </details>
          </li>
        </ul>
      </section>
    </div>
  </div>
</div>
