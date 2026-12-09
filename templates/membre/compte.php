<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Réglages (/reglages/, maquette docs/maquettes/reglages.md) : profil (pseudo, avatar, visibilité), adresse e-mail (reconfirmée), mot de passe,
 * préférences (thème F36 et réglages d'affichage, enregistrés avec le compte, aussi sans JavaScript ; raccourcis clavier F32,
 * avec JavaScript seulement ; lien vers le récap du calendrier), notifications
 * (templates/notifications/reglage, si les clés VAPID sont réglées), données (export,
 * suppression), liens des autres modules.
 * @var array{id: int, email: string, pseudo: string, avatar: string, visibilite: string, cree_le: string, derniere_connexion: ?string} $membre
 * @var array<string, mixed> $profil @var array<string, mixed> $adresse @var array<string, mixed> $motDePasse saisies et erreurs rendues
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
// Message d'une section (redirection vers son ancre) : en tête de cette section, pas sous le titre de la page.
$messagesDe = static fn (string $section): array => array_values(array_filter($flashes, static fn (array $f): bool => ($f['section'] ?? null) === $section));
// Réglages d'affichage enregistrés avec le compte, sinon ceux de départ (avec JavaScript, affichage.js recoche ceux de ce navigateur).
$affichage = isset($affichage) && is_array($affichage) ? Preferences::propre($affichage) : Preferences::defaut();
$avatars = Profil::avatars();
$visibilites = Profil::VISIBILITES;
// Notifications de nouveaux épisodes (templates/notifications/reglage) : seulement avec des clés VAPID réglées.
$notifications = class_exists(App\Notifications\Vapid::class) && App\Notifications\Vapid::disponible();
$ico = static fn (string $d): string => '<svg class="mbr-ico" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="' . $d . '"/></svg>';
?>
<div class="mbr mbr--compte">
<?php partial('ariane', ['etapes' => [['/', 'Accueil'], [M::page(), 'Réglages']]]) ?>
  <header class="mbr-entete">
    <div class="mbr-entete__profil">
      <span class="avatar mbr-entete__avatar"><?php partial('avatar', ['avatar' => $membre['avatar']]) ?></span>
      <div class="mbr-entete__textes">
        <p class="mbr-carte__surtitre">Ton compte</p>
        <h1 class="mbr-entete__titre">Réglages</h1>
        <p class="mbr-entete__intro">Salut <?= e($membre['pseudo']) ?>, sur Kinzo depuis le <?= e($depuis) ?>.</p>
      </div>
    </div>
    <form method="post" action="<?= e(M::chemin('deconnexion/')) ?>" data-deconnexion>
      <?= Csrf::field() ?>
      <input type="hidden" name="endpoint" value="">
      <button class="bouton-secondaire" type="submit"><?= $ico('M15 4h4v16h-4M10 8l-4 4 4 4M6 12h10') ?>Se déconnecter</button>
    </form>
  </header>
  <?php partial('membre/messages', ['flashes' => $flashes]) ?>
  <div class="mbr-compte">
    <nav class="mbr-sommaire" aria-label="Rubriques de mon compte">
      <ul>
        <?php foreach ($liens as $l): ?>
        <li><a class="mbr-sommaire__lien mbr-sommaire__lien--module" href="<?= e($l['url']) ?>"><?= $ico('M5 12h14M13 6l6 6-6 6') ?><?= e($l['libelle']) ?></a></li>
        <?php endforeach ?>
        <li><a class="mbr-sommaire__lien" href="#profil">Profil</a></li>
        <li><a class="mbr-sommaire__lien" href="#adresse">Adresse e-mail</a></li>
        <li><a class="mbr-sommaire__lien" href="#mot-de-passe">Mot de passe</a></li>
        <li><a class="mbr-sommaire__lien" href="#preferences">Préférences</a></li>
        <?php if ($notifications): ?><li><a class="mbr-sommaire__lien" href="#notifications">Notifications</a></li><?php endif ?>
        <li><a class="mbr-sommaire__lien" href="#donnees">Mes données</a></li>
      </ul>
    </nav>
    <div class="mbr-sections">
      <section class="mbr-section" id="profil" aria-labelledby="t-profil">
        <h2 class="mbr-section__titre" id="t-profil">Profil</h2>
        <?php partial('messages', ['messages' => $messagesDe('profil'), 'classe' => 'mbr-message']) ?>
        <form class="mbr-form" method="post" action="<?= e(M::chemin('profil/')) ?>" novalidate>
          <?= Csrf::field('membre-profil') ?>
          <?php partial('membre/champ', ['id' => 'p-pseudo', 'name' => 'pseudo', 'label' => 'Pseudo', 'value' => $val($profil, 'pseudo', $membre['pseudo']), 'autocomplete' => 'nickname', 'brut' => true, 'hint' => '3 à 20 caractères : lettres sans accent, chiffres ou _. Ton profil change d\'adresse avec lui.', 'error' => $err($profil, 'pseudo')]) ?>

          <?php $erreurAvatar = $err($profil, 'avatar'); $avatarCoche = $val($profil, 'avatar', $membre['avatar']); ?>
          <fieldset class="mbr-choix" aria-describedby="p-avatar-aide<?= $erreurAvatar !== null ? ' p-avatar-erreur' : '' ?>">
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
          <fieldset class="mbr-choix" aria-describedby="p-visibilite-aide<?= $erreurVisibilite !== null ? ' p-visibilite-erreur' : '' ?>">
            <legend class="mbr-choix__titre">Qui voit ton profil</legend>
            <p class="champ-aide" id="p-visibilite-aide">Ton profil regroupe tes derniers titres, tes stats, ton top 10, tes récaps et la comparaison avec toi. Ton choix s'applique tout de suite.</p>
            <?php if ($erreurVisibilite !== null): ?><p class="champ-erreur" id="p-visibilite-erreur"><?= $alerte ?><?= e($erreurVisibilite) ?></p><?php endif ?>
            <?php foreach ($visibilites as $valeur => [$libelle, $phrase]): ?>
            <div class="mbr-case mbr-case--radio">
              <input type="radio" id="p-visibilite-<?= e($valeur) ?>" name="visibilite" value="<?= e($valeur) ?>" aria-describedby="p-visibilite-<?= e($valeur) ?>-aide"<?= $valeur === $visibiliteCochee ? ' checked' : '' ?>>
              <label for="p-visibilite-<?= e($valeur) ?>"><?= e($libelle) ?></label>
              <p class="champ-aide mbr-case__aide" id="p-visibilite-<?= e($valeur) ?>-aide"><?= e($phrase) ?></p>
            </div>
            <?php endforeach ?>
          </fieldset>

          <div class="mbr-actions"><button class="bouton" type="submit">Enregistrer le profil</button></div>
        </form>
      </section>

      <section class="mbr-section" id="adresse" aria-labelledby="t-adresse">
        <h2 class="mbr-section__titre" id="t-adresse">Adresse e-mail</h2>
        <?php partial('messages', ['messages' => $messagesDe('adresse'), 'classe' => 'mbr-message']) ?>
        <p class="mbr-section__intro">Adresse actuelle : <strong class="mbr-adresse"><?= e($membre['email']) ?></strong>. Une nouvelle adresse ne remplace l'actuelle qu'après le clic sur le lien qu'elle reçoit.</p>
        <form class="mbr-form" method="post" action="<?= e(M::chemin('adresse/')) ?>" novalidate>
          <?= Csrf::field('membre-adresse') ?>
          <?php partial('membre/champ', ['id' => 'a-email', 'name' => 'email', 'label' => 'Nouvelle adresse e-mail', 'type' => 'email', 'value' => $val($adresse, 'email', ''), 'autocomplete' => 'email', 'error' => $err($adresse, 'email')]) ?>
          <?php partial('password', ['id' => 'a-mdp', 'name' => 'password', 'label' => 'Mot de passe actuel', 'autocomplete' => 'current-password', 'error' => $err($adresse, 'password')]) ?>
          <div class="mbr-actions"><button class="bouton-secondaire" type="submit">Changer d'adresse</button></div>
        </form>
      </section>

      <section class="mbr-section" id="mot-de-passe" aria-labelledby="t-mdp">
        <h2 class="mbr-section__titre" id="t-mdp">Mot de passe</h2>
        <?php partial('messages', ['messages' => $messagesDe('mot-de-passe'), 'classe' => 'mbr-message']) ?>
        <p class="mbr-section__intro">Tes autres sessions ouvertes seront fermées ; celle-ci reste active.</p>
        <form class="mbr-form" method="post" action="<?= e(M::chemin('mot-de-passe/')) ?>" novalidate>
          <?= Csrf::field('membre-mot-de-passe') ?>
          <input type="text" id="m-identifiant" value="<?= e($membre['email']) ?>" autocomplete="username" readonly hidden>
          <?php partial('password', ['id' => 'm-actuel', 'name' => 'actuel', 'label' => 'Mot de passe actuel', 'autocomplete' => 'current-password', 'error' => $err($motDePasse, 'actuel')]) ?>
          <?php partial('password', ['id' => 'm-nouveau', 'name' => 'password', 'label' => 'Nouveau mot de passe', 'autocomplete' => 'new-password', 'force' => true, 'identifiantId' => 'm-identifiant', 'error' => $err($motDePasse, 'password')]) ?>
          <div class="mbr-actions"><button class="bouton-secondaire" type="submit">Changer le mot de passe</button></div>
        </form>
      </section>

      <section class="mbr-section" id="preferences" aria-labelledby="t-preferences">
        <h2 class="mbr-section__titre" id="t-preferences">Préférences</h2>
        <?php partial('messages', ['messages' => $messagesDe('preferences'), 'classe' => 'mbr-message']) ?>
        <?php // Thème et réglages d'affichage (App\Membre\Preferences), enregistrés avec le compte : formulaire sans JavaScript ; avec lui (affichage.js), chaque choix s'applique et s'enregistre tout de suite, comme dans le panneau de l'en-tête. ?>
        <form class="mbr-form" method="post" action="<?= e(M::chemin('affichage/')) ?>" data-affichage-formulaire>
          <?= Csrf::field('membre-affichage') ?>
          <fieldset class="mbr-choix" aria-describedby="pref-theme-aide">
            <legend class="mbr-choix__titre">Thème</legend>
            <p class="champ-aide" id="pref-theme-aide">Enregistré avec ton compte, sur tous tes appareils, comme les réglages d'affichage. Le bouton de l'en-tête fait la même chose.</p>
            <div class="mbr-avatars">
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
          <fieldset class="mbr-choix">
            <legend class="mbr-choix__titre">Taille du texte</legend>
            <?php foreach (Preferences::TAILLES as $valeur => $libelle): $valeur = (string) $valeur; // clés numériques : entiers pour PHP ?>
            <div class="mbr-case mbr-case--radio">
              <input type="radio" id="pref-texte-<?= e($valeur) ?>" name="texte" value="<?= e($valeur) ?>" data-affichage="texte"<?= $valeur === $affichage['texte'] ? ' checked' : '' ?>>
              <label for="pref-texte-<?= e($valeur) ?>"><?= e($libelle) ?></label>
            </div>
            <?php endforeach ?>
          </fieldset>
          <fieldset class="mbr-choix" aria-describedby="pref-confort-aide">
            <legend class="mbr-choix__titre">Confort de lecture</legend>
            <p class="champ-aide" id="pref-confort-aide">Sur toutes les pages. Le bouton Réglages d'affichage de l'en-tête les change aussi.</p>
            <?php foreach (array_diff_key(Preferences::OPTIONS, array_flip(Preferences::INVERSES)) as $nom => [, $libelle, $aide]): ?>
            <div class="mbr-case">
              <input type="checkbox" id="pref-<?= e($nom) ?>" name="<?= e($nom) ?>" value="1" data-affichage="<?= e($nom) ?>" aria-describedby="pref-<?= e($nom) ?>-aide"<?= $affichage[$nom] ? ' checked' : '' ?>>
              <label for="pref-<?= e($nom) ?>"><?= e($libelle) ?></label>
              <p class="champ-aide mbr-case__aide" id="pref-<?= e($nom) ?>-aide"><?= e($aide) ?></p>
            </div>
            <?php endforeach ?>
          </fieldset>
          <fieldset class="mbr-choix">
            <legend class="mbr-choix__titre">Épisodes</legend>
            <?php // Case à la forme « Cacher… » (Preferences::INVERSES) : cochée, elle envoie 0 après le champ caché à 1. ?>
            <?php foreach (Preferences::INVERSES as $nom): [, $libelle, $aide] = Preferences::OPTIONS[$nom]; ?>
            <div class="mbr-case">
              <input type="hidden" name="<?= e($nom) ?>" value="1">
              <input type="checkbox" id="pref-<?= e($nom) ?>" name="<?= e($nom) ?>" value="0" data-affichage="<?= e($nom) ?>" data-affichage-inverse aria-describedby="pref-<?= e($nom) ?>-aide"<?= $affichage[$nom] ? '' : ' checked' ?>>
              <label for="pref-<?= e($nom) ?>"><?= e($libelle) ?></label>
              <p class="champ-aide mbr-case__aide" id="pref-<?= e($nom) ?>-aide"><?= e($aide) ?></p>
            </div>
            <?php endforeach ?>
          </fieldset>
          <div class="mbr-actions" data-affichage-envoyer><button class="bouton-secondaire" type="submit">Enregistrer l'affichage</button></div>
        </form>
        <div data-raccourcis-reglage hidden>
          <div class="mbr-case">
            <input type="checkbox" id="pref-raccourcis" aria-describedby="pref-raccourcis-aide" checked>
            <label for="pref-raccourcis">Raccourcis clavier</label>
            <p class="champ-aide mbr-case__aide" id="pref-raccourcis-aide">Sur ordinateur : <kbd>/</kbd> pour chercher, <kbd>V</kbd> pour cocher Vu sur une fiche, <kbd>←</kbd> et <kbd>→</kbd> pour passer d'un épisode à l'autre sur la page d'une saison. Jamais pendant que tu écris. Décoche pour les couper dans ce navigateur.</p>
          </div>
        </div>
        <p class="mbr-section__intro">Le récap des sorties de tes séries par e-mail, chaque lundi, se règle sur la page <a href="/calendrier/#recap">Calendrier</a>.</p>
      </section>
<?php if ($notifications): ?>
<?= App\Core\View::capture('notifications/reglage', ['membre' => $membre['id'], 'messages' => $messagesDe('notifications')]) ?>
<?php endif ?>

      <section class="mbr-section" id="donnees" aria-labelledby="t-donnees">
        <h2 class="mbr-section__titre" id="t-donnees">Mes données</h2>
        <p class="mbr-section__intro">Télécharge tout ce que Kinzo garde sur toi : en JSON, lisible et réutilisable, ou en CSV pour un tableur (ta liste et chaque visionnage).</p>
        <div class="mbr-actions">
          <a class="bouton-secondaire" href="<?= e(M::chemin('mes-donnees.json')) ?>" download><?= $ico('M12 4v11M7 10l5 5 5-5M4 20h16') ?>Mes données (JSON)</a>
          <a class="bouton-secondaire" href="<?= e(M::chemin('mes-donnees.csv')) ?>" download><?= $ico('M12 4v11M7 10l5 5 5-5M4 20h16') ?>Mon historique (CSV)</a>
          <a class="bouton-secondaire bouton--danger" href="<?= e(M::chemin('suppression/')) ?>"><?= $ico('M4 7h16M10 11v6M14 11v6M6 7l1 13h10l1-13M9 7V4h6v3') ?>Supprimer mon compte</a>
        </div>
        <p class="mbr-section__intro">Tu viens de TV Time, de Letterboxd ou de MyAnimeList&nbsp;? <a href="<?= e(rtrim(M::page(), '/') . '/import/') ?>">Importe ton historique</a> sans rien ressaisir.</p>
      </section>
    </div>
  </div>
</div>
