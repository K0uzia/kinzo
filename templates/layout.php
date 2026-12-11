<?php
/**
 * Gabarit de page de Kinzo (piste 10 « Soirée ») : en-tête, pied de page, onglets du bas pour un compte connecté.
 * @var string $content @var string $title
 * Facultatif : string $description, string $canonical (pages indexables seules), bool $noindex,
 * bool $erreur (page d'erreur ; la session n'est lue que si la base répond),
 * list<string> $styles et $scripts (chemins de public/ ; ['src' => …, 'module' => true] pour un module),
 * ?array $prochain (barre « Prochain épisode » d'une fiche, F28 : partials/suivi/prochain),
 * bool $sansOnglets (page sans distraction, Bienvenue : pas d'onglets du bas), bool $suiviAuGeste (fiches : suivi.js
 * chargé par fiche.js au premier geste),
 * bool $heros (la page commence par un haut de page plein cadre : l'en-tête collant se pose dessus, transparent tant
 * qu'on n'a pas défilé, avec JavaScript seulement ; sans JavaScript il garde son fond plein).
 * Fenêtres (site.js) : la loupe ouvre la recherche (partials/recherche/fenetre), « Se connecter » et les liens vers la
 * connexion, la création de compte ou le mot de passe oublié ouvrent la fenêtre du compte (partials/membre/fenetre,
 * visiteur seulement, hors des pages /compte/). Sans JavaScript, ce sont des liens vers les vraies pages.
 * Téléphone, compte connecté : la page défile dans .defile, les barres du bas (prochain épisode, onglets) sont sous
 * elle dans le flux : elles ne recouvrent jamais un contenu ni un élément interactif.
 * Messages (Session::flash) : une phrase sous le premier h1 de la page, jamais une bulle flottante. Dernier geste de suivi
 * (« S01 É03 coché. Annuler ») : posé à côté du bouton utilisé (App\Suivi\Geste), sinon sous le h1.
 */
$styles = isset($styles) && is_array($styles) ? $styles : [];
$scripts = isset($scripts) && is_array($scripts) ? $scripts : [];
// Une page d'erreur lit aussi la session, sauf si la panne vient de la base : elle s'affiche alors sans compte.
try {
    $compte = class_exists('App\Membre\MembreAuth') ? \App\Membre\MembreAuth::current() : null;
} catch (\Throwable) {
    $compte = null;
}
$chemin = current_path();
// Navigation en quatre espaces (App\Navigation\Navigation, décision du 2026-12-08) : chaque entrée (en-tête, barre du bas,
// menu du compte) reste courante sur toutes les pages de son rattachement (Découvrir sur Incontournables, Listes des
// membres et Défis ; Ma liste sur le Calendrier, et sur Ce soir dans la barre du bas ; Réglages sur la suppression du
// compte…). Contenu des membres (V3) : Signalements dans le menu du compte pour l'administrateur, après la migration 490.
$communaute = $compte && class_exists('App\Communaute\Blocs') && \App\Communaute\Blocs::actif();
$rubrique = $compte ? \App\Navigation\Navigation::rubrique($chemin, (string) $compte['pseudo']) : null;
$ariaCourant = static function (string $href, array $rattachement) use ($chemin, $rubrique): string {
    $valeur = \App\Navigation\Navigation::courant($href, $rattachement, $chemin, $rubrique);
    return $valeur !== null ? ' aria-current="' . $valeur . '"' : '';
};
$menu = $compte ? \App\Navigation\Navigation::menu() : [];
$onglets = $compte && empty($sansOnglets) ? \App\Navigation\Navigation::onglets($compte) : [];
$menuCompte = $compte ? \App\Navigation\Navigation::compte($compte, $communaute && \App\Communaute\Moderation::estAdmin((int) $compte['id'])) : [];
// Bouton « Wrapped » (décision du 2026-12-10) : pendant la mise en avant du récap de l'année seulement (Navigation::wrapped).
try {
    $wrapped = $compte && empty($erreur) ? \App\Navigation\Navigation::wrapped($compte) : null;
} catch (\Throwable) {
    $wrapped = null;
}
$credit = config('credit');
// Trait de la page courante (menu du haut, onglets du bas) : élément à part pour glisser d'un lien à l'autre pendant la
// transition entre pages (view-transition-name dans site.css) ; décor seul.
$trait = '<span class="trait" aria-hidden="true"></span>';
// Patron unique du titre d'onglet : le nom du site à la fin s'il n'y est pas déjà.
$titre = str_contains((string) $title, 'Kinzo') ? (string) $title : $title . ' · Kinzo';
$flashes = \App\Core\Session::takeFlashes();
// Feuilles du suivi, demandées par les seules pages qui portent un formulaire de suivi (fiches, accueil, Ma liste,
// recherche, listes…) : posées après les feuilles propres à la page, à leur place d'origine dans la cascade.
$suivi = array_values(array_intersect(['/assets/css/suivi.css', '/assets/css/accueil-compte.css'], $styles));
$styles = [...array_values(array_diff($styles, $suivi)), ...$suivi];
// Coche sans rechargement (suivi.js) et zones relues (zones.js), membre : demandés par site.js au premier geste, s'ils
// servent dans la page (data-suivi-script, data-zones-script sur main), jamais avec elle. Fiches : déclarés par leur haut
// ($suiviAuGeste).
$auGeste = [];
if ($compte) {
    if (empty($suiviAuGeste)) {
        $auGeste['data-suivi-script'] = asset('/assets/js/suivi.js');
    }
    if (in_array('/assets/js/zones.js', $scripts, true)) {
        $auGeste['data-zones-script'] = asset('/assets/js/zones.js');
    }
    $scripts = array_values(array_filter($scripts, static fn ($s): bool => !in_array($s, ['/assets/js/suivi.js', '/assets/js/zones.js'], true)));
    $scripts[] = '/assets/js/raccourcis.js';
}
// Moments forts et chiffres qui comptent (moments.js) : avec la page qui en montre dès son arrivée ([data-monte],
// [data-moment-nouveau]) ; sinon, membre, demandés avec suivi.js et zones.js (ils l'appellent après une action).
// Leurs styles (gestes.css : moments, chiffres, question de suivi.js) viennent avec eux : dans l'en-tête avec moments.js,
// sinon demandés par site.js avec les scripts, avant toute action (hors du poids de la page à son arrivée).
if (preg_match('#\sdata-(?:monte|moment-nouveau)[\s=>]#', (string) $content) === 1) {
    $scripts[] = '/assets/js/moments.js';
    $styles[] = '/assets/css/gestes.css';
} elseif ($compte) {
    $auGeste['data-moments-script'] = asset('/assets/js/moments.js');
    $auGeste['data-feuille-gestes'] = asset('/assets/css/gestes.css');
}
$heros = !empty($heros);
// Fenêtre du compte : visiteur, hors des pages du compte (leurs formulaires sont déjà dans la page).
$fenetreCompte = $compte === null && empty($erreur) && !str_starts_with($chemin, \App\Membre\MembreMails::chemin(''));
// Récap ouvert par un lien secret (/recap/{jeton}/) : le jeton ne part jamais dans une autre adresse (connexion, inscription).
$lienSecret = str_starts_with($chemin, \App\Recap\Liens::CHEMIN);
$retourPage = $lienSecret ? null : \App\Membre\MembreController::retour(\App\Suivi\SuiviController::retourCourant());
// Même page : feuille et scripts de la fenêtre du compte demandés au premier survol, focus ou clic d'un lien vers le compte
// (fenetre-compte-geste.js), pas avec elle (récap déjà lourd, objectif de 100 Ko par page).
$compteAuClic = [];
if ($fenetreCompte && $lienSecret) {
    $compteAuClic = ['data-compte-feuille' => asset('/assets/css/espace-membre.css'), 'data-compte-scripts' => asset('/assets/js/mot-de-passe.js') . ' ' . asset('/assets/js/fenetre-compte.js')];
    $scripts[] = '/assets/js/fenetre-compte-geste.js';
} elseif ($fenetreCompte) {
    $styles[] = '/assets/css/espace-membre.css';
    $scripts[] = '/assets/js/mot-de-passe.js';
    $scripts[] = '/assets/js/fenetre-compte.js';
}
$styles[] = '/assets/css/fenetres.css';
$scripts[] = '/assets/js/site.js';
// Un fichier demandé par la page et par le gabarit n'est chargé qu'une fois.
$styles = array_values(array_unique($styles));
$scripts = array_values(array_unique($scripts, SORT_REGULAR));
$prochain = isset($prochain) && is_array($prochain) ? $prochain : null;
$barre = '';
if ($prochain !== null) {
    ob_start();
    partial('suivi/prochain', $prochain);
    $barre = (string) ob_get_clean();
}
if (class_exists('App\Suivi\Geste')) {
    [$content, $barre] = \App\Suivi\Geste::placer([(string) $content, $barre]);
}
if ($flashes !== []) {
    ob_start();
    partial('messages', ['messages' => $flashes]);
    $phrases = (string) ob_get_clean();
    $sousTitre = preg_replace('#</h1>#', '</h1>' . PHP_EOL . $phrases, (string) $content, 1, $n);
    $content = $n === 1 ? (string) $sousTitre : $phrases . $content;
}
// Feuilles posées par un bloc dans le contenu (avis, communauté, défis du profil) : remontées dans l'en-tête, après celles
// de la page (même rang dans la cascade), une seule fois. Laissées dans le corps, Firefox dessine le bloc sans son style
// puis le redessine (saut visible) et Chromium suspend l'affichage de la suite de la page jusqu'à leur arrivée.
$remontees = [];
$content = (string) preg_replace_callback('#<link rel="stylesheet" href="([^"<>]+)">\R?#', static function (array $m) use (&$remontees): string {
    $remontees[] = html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5);
    return '';
}, (string) $content);
$remontees = array_values(array_diff(array_unique($remontees), array_map('asset', ['/assets/css/charte.css', '/assets/css/site.css', ...array_map('strval', $styles)])));
// Polices de la charte (charte.css, seule source de leurs adresses) : demandées dès l'en-tête avec les feuilles, là au
// premier affichage ; sinon le texte paraît dans la police de repli puis change de largeur (lignes qui sautent).
$polices = [];
if (is_file(ROOT . '/public/assets/css/charte.css')) {
    preg_match_all('#url\("(/assets/polices/[a-z0-9/._-]+\.woff2)"\)#', (string) file_get_contents(ROOT . '/public/assets/css/charte.css'), $m);
    $polices = array_values(array_unique($m[1]));
}
// Réglages d'affichage (App\Membre\Preferences, panneau de l'en-tête) : ceux du compte posés ici, avant le premier
// affichage, sur chaque appareil du membre (data-preferences="compte") ; sinon ceux du navigateur, posés par theme.js
// (data-preferences="membre" : un membre qui n'a encore rien enregistré, ses choix partiront avec son compte).
// Base sans la migration 540 : réglages du navigateur seulement.
$racine = ['data-theme' => 'dark'];
if ($compte) {
    try {
        $reglages = \App\Membre\Preferences::lire((int) $compte['id']);
    } catch (\Throwable) {
        $reglages = false;
    }
    if ($reglages !== false) {
        $racine = ($reglages !== null ? \App\Membre\Preferences::attributs($reglages) : $racine) + ['data-preferences' => $reglages !== null ? 'compte' : 'membre'];
    }
}
// Effets des réglages (preferences.css, juste après site.css) : posés quand ils peuvent servir dès l'arrivée (visiteur ou
// membre aux réglages gardés dans le navigateur : theme.js les pose ; réglage enregistré avec le compte ; page Réglages, où
// affichage.js les applique) ; sinon demandés par affichage.js avec sa feuille, avant que sa fenêtre paraisse.
$feuillePreferences = ($racine['data-preferences'] ?? '') !== 'compte'
    || array_diff(preg_grep('#^data-pref-#', array_keys($racine)), ['data-pref-spoilers']) !== []
    || in_array('/assets/js/affichage.js', $scripts, true);
?>
<!doctype html>
<html lang="fr"<?php foreach ($racine as $nom => $valeur): ?> <?= $nom ?>="<?= e($valeur) ?>"<?php endforeach ?>>
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<script src="<?= e(asset('/assets/js/theme.js')) ?>"></script>
<title><?= e($titre) ?></title>
<?php if (isset($description) && is_string($description) && $description !== ''): ?>
<meta name="description" content="<?= e($description) ?>">
<?php endif ?>
<?php if (!empty($noindex) || empty($canonical)): ?>
<meta name="robots" content="noindex">
<?php else: ?>
<link rel="canonical" href="<?= e((string) $canonical) ?>">
<?php // Partage (pages indexables) : og:image et twitter:image absents tant qu'aucune vraie image 1200 x 630 n'existe. ?>
<meta property="og:type" content="website">
<meta property="og:site_name" content="Kinzo">
<meta property="og:locale" content="fr_FR">
<meta property="og:url" content="<?= e((string) $canonical) ?>">
<meta property="og:title" content="<?= e($titre) ?>">
<?php if (isset($description) && is_string($description) && $description !== ''): ?>
<meta property="og:description" content="<?= e($description) ?>">
<?php endif ?>
<meta name="twitter:card" content="summary">
<meta name="twitter:title" content="<?= e($titre) ?>">
<?php if (isset($description) && is_string($description) && $description !== ''): ?>
<meta name="twitter:description" content="<?= e($description) ?>">
<?php endif ?>
<?php endif ?>
<meta name="theme-color" content="#0e0d0c">
<link rel="icon" href="/assets/kinzo-mark.svg" type="image/svg+xml">
<?php // Appli installable (App\Notifications\Appli) : manifeste servi depuis la racine, icône de l'écran d'accueil d'iOS. ?>
<link rel="manifest" href="/manifest.json">
<link rel="apple-touch-icon" href="<?= e(asset('/assets/img/appli/icone-apple-180.png')) ?>">
<?php if (class_exists('App\Notifications\Appli') && \App\Notifications\Appli::retirerServiceWorker()): // page qui suit la déconnexion : site.js retire service worker, abonnement et Cache Storage ?>
<meta name="kinzo-appli" content="retirer">
<?php endif ?>
<?php foreach ($polices as $police): ?>
<link rel="preload" href="<?= e($police) ?>" as="font" type="font/woff2" crossorigin>
<?php endforeach ?>
<link rel="stylesheet" href="<?= e(asset('/assets/css/charte.css')) ?>">
<link rel="stylesheet" href="<?= e(asset('/assets/css/site.css')) ?>">
<?php if ($feuillePreferences): ?>
<link rel="stylesheet" href="<?= e(asset('/assets/css/preferences.css')) ?>">
<?php endif ?>
<?php foreach ($styles as $href): ?>
<link rel="stylesheet" href="<?= e(asset((string) $href)) ?>">
<?php endforeach ?>
<?php foreach ($remontees as $href): ?>
<link rel="stylesheet" href="<?= e($href) ?>">
<?php endforeach ?>
<?php foreach ($scripts as $src): $module = is_array($src) && !empty($src['module']); $src = is_array($src) ? (string) $src['src'] : (string) $src; ?>
<script src="<?= e(asset($src)) ?>"<?= $module ? ' type="module"' : ' defer' ?>></script>
<?php endforeach ?>
<?php // Préchargement à l'intention : config/prechargement.php (texte autorisé par son empreinte dans la CSP). ?>
<script type="speculationrules"><?= (string) config('prechargement') ?></script>
</head>
<?php
// avec-onglets : la mise en page du téléphone (.defile qui défile, barres du bas dessous) est posée dès le premier octet ;
// déduite des onglets (:has), elle ne s'appliquait qu'à leur arrivée, en fin de page, et déplaçait la barre du prochain
// épisode (décalage de 0,1 mesuré sur une fiche série en réseau lent). avec-prochain, pour la même raison : la place de
// la barre du prochain épisode est réservée dès le premier affichage (site.css, --barres-h), pas à son arrivée.
$classesCorps = array_filter([$heros ? 'avec-heros' : '', $onglets ? 'avec-onglets' : '', $onglets && $barre !== '' ? 'avec-prochain' : '']);
?>
<body<?= $classesCorps !== [] ? ' class="' . implode(' ', $classesCorps) . '"' : '' ?>>
<div class="defile">
<a class="evitement" href="#contenu">Aller au contenu</a>
<header class="entete<?= $wrapped !== null ? ' entete--wrapped' : '' ?>" data-entete>
  <div class="conteneur entete__ligne">
    <a class="logo" href="/"<?= $chemin === '/' ? ' aria-current="page"' : '' ?>><img src="/assets/kinzo-mark.svg" width="40" height="40" alt=""><span>Kinzo</span></a>
<?php if ($menu): ?>
    <nav class="menu" aria-label="Menu principal">
      <ul>
<?php foreach ($menu as $href => [$libelle, $rattachement]): $ici = $ariaCourant($href, $rattachement); ?>
        <li<?= $href === '/recherche/' ? ' class="menu__recherche"' : '' ?>><a href="<?= e($href) ?>"<?= $ici ?>><?= e($libelle) ?><?= $ici !== '' ? $trait : '' ?></a></li>
<?php endforeach ?>
      </ul>
    </nav>
<?php endif ?>
    <div class="entete__actions">
<?php if ($wrapped !== null): // Seule pastille pleine de l'en-tête ; texte masqué (lu) quand la ligne manque de place (site.css). ?>
      <a class="wrapped-bouton" href="<?= e($wrapped['href']) ?>"<?= $chemin === $wrapped['href'] ? ' aria-current="page"' : '' ?>><?php partial('icone', ['nom' => 'bobine']) ?><span class="wrapped-bouton__texte"><span class="sr">Ton </span><?= e($wrapped['libelle']) ?><span class="sr"> <?= $wrapped['annee'] ?></span></span></a>
<?php endif ?>
<?php // Réglages d'affichage, thème compris (seule commande du thème de l'en-tête) : fenêtre, sa feuille et son script chargés au premier clic (theme.js) ; avec JavaScript seulement (site.css). Membre : enregistrés avec le compte. ?>
      <div class="affichage">
        <button class="icone-bouton" type="button" data-affichage-ouvrir aria-expanded="false" aria-label="Réglages d'affichage" aria-haspopup="dialog" title="Réglages d'affichage" data-script="<?= e(asset('/assets/js/affichage.js')) ?>" data-feuille="<?= e(asset('/assets/css/affichage.css')) ?>"<?php if (!$feuillePreferences): ?> data-feuille-preferences="<?= e(asset('/assets/css/preferences.css')) ?>"<?php endif ?><?php if (isset($racine['data-preferences'])): ?> data-url="<?= e(\App\Membre\MembreMails::chemin('affichage/')) ?>" data-jeton="<?= e(\App\Core\Csrf::token()) ?>"<?php endif ?>><?php partial('icone', ['nom' => 'affichage']) ?></button>
      </div>
      <a class="icone-bouton" href="/recherche/" aria-label="Rechercher" data-recherche-ouvrir<?= str_starts_with($chemin, '/recherche/') ? ' aria-current="page"' : '' ?>><?php partial('icone', ['nom' => 'recherche']) ?></a>
<?php if ($compte): ?>
<?php // Menu du compte sur l'avatar (décision du 2026-12-08) : details, sans JavaScript aussi ; Échap et clic ailleurs par site.js (data-menu). Déconnexion : vrai formulaire POST (adresse d'envoi des notifications jointe par site.js). ?>
      <details class="menu-compte" data-menu>
        <summary class="avatar" aria-label="Menu du compte"><?php partial('avatar', ['avatar' => (string) ($compte['avatar'] ?? '')]) ?></summary>
        <div class="menu-compte__panneau">
          <p class="menu-compte__qui"><?= e((string) $compte['pseudo']) ?></p>
          <nav aria-label="Mon compte">
            <ul>
<?php foreach ($menuCompte as $href => [$libelle, $rattachement]): ?>
              <li><a href="<?= e($href) ?>"<?= $ariaCourant($href, $rattachement) ?>><?= e($libelle) ?></a></li>
<?php endforeach ?>
            </ul>
          </nav>
          <form method="post" action="<?= e(\App\Membre\MembreMails::chemin('deconnexion/')) ?>" data-deconnexion>
            <?= \App\Core\Csrf::field() ?>
            <input type="hidden" name="endpoint" value="">
            <button type="submit">Se déconnecter</button>
          </form>
        </div>
      </details>
<?php else: $suiteVisiteur = $retourPage !== null && $retourPage !== '/' ? '?retour=' . rawurlencode($retourPage) : ''; ?>
      <a class="lien-connexion" href="<?= e(\App\Membre\MembreMails::chemin('connexion/') . $suiteVisiteur) ?>"><span class="lien-connexion__texte">Se connecter</span><span class="lien-connexion__court"><span class="lien-connexion__lie"> à ton </span>compte</span></a>
<?php // Visiteur (navigation.md, point 8) : « Créer un compte » en bouton secondaire quand la ligne a la place ; sinon la fenêtre du compte le propose. ?>
<?php if (!str_starts_with($chemin, \App\Membre\MembreMails::chemin(''))): ?>
      <a class="bouton-secondaire entete__inscription" href="<?= e(\App\Membre\MembreMails::chemin('inscription/') . $suiteVisiteur) ?>">Créer un compte</a>
<?php endif ?>
<?php endif ?>
    </div>
  </div>
</header>
<main id="contenu" tabindex="-1"<?php foreach ($auGeste as $nom => $valeur): ?> <?= $nom ?>="<?= e($valeur) ?>"<?php endforeach ?>>
<?= $content ?>
<?php // Région d'annonce de la page, vide au chargement : gestes de suivi (membre) et message posé après un envoi (site.js). ?>
<p class="sr" role="status" data-suivi-annonce></p>
</main>
<footer class="pied">
  <div class="conteneur pied__colonnes">
    <div class="pied__marque">
      <a class="logo" href="/"><img src="/assets/kinzo-mark.svg" width="32" height="32" alt=""><span>Kinzo</span></a>
<?php // Plan du site (retour de l'humain du 2026-12-08) : à la suite de la phrase de Kinzo ; sur la ligne du copyright, il envoyait le crédit à la ligne vers 800 px. ?>
      <p>Ton journal de films, séries et anime. Gratuit, sans publicité, sans traceur. <a class="pied__plan" href="/plan-du-site/"<?= $chemin === '/plan-du-site/' ? ' aria-current="page"' : '' ?>>Plan du site</a></p>
    </div>
<?php // Pied court (docs/maquettes/refonte-parcours/pied-de-page.md) : aucune liste des pages, que l'en-tête, les onglets et le menu du compte portent déjà. ?>
    <nav class="pied__legal" aria-labelledby="pied-legal">
      <h2 id="pied-legal">Légal</h2>
      <ul>
        <li><a href="/mentions/">Mentions légales</a></li>
        <li><a href="/confidentialite/">Confidentialité</a></li>
        <li><a href="/credits/">Crédits</a></li>
        <li><a href="/accessibilite/">Accessibilité</a></li>
      </ul>
    </nav>
    <div class="pied__donnees">
      <h2>Données des œuvres</h2>
      <p>Fiches et affiches : <a class="pied__tmdb-logo" href="https://www.themoviedb.org"><img src="<?= e(asset('/assets/img/tmdb.svg')) ?>" width="108" height="14" alt="TMDB" loading="lazy" decoding="async"></a></p>
      <p class="pied__tmdb">Ce site utilise TMDB et les API de TMDB, mais n'est ni approuvé, ni certifié, ni autrement validé par TMDB.</p>
    </div>
  </div>
<?php $debut = (int) config('legal.annee_debut', (int) date('Y')); $annee = (int) date('Y') ?>
  <div class="conteneur pied__bas">
    <p class="pied__droits">© <?= $annee > $debut ? $debut . '-' . $annee : $debut ?> <?= e((string) config('legal.nom', 'Kinzo')) ?>. Tous droits réservés.</p>
<?php if (is_array($credit)): ?>
    <p class="pied__credit"><?= e((string) $credit['avant']) ?><a href="<?= e((string) $credit['lien']['url']) ?>"><?= e((string) $credit['lien']['texte']) ?></a><?= e(str_replace(' EI', "\u{00A0}EI", (string) $credit['apres']) . (string) $credit['fin']) ?></p>
<?php endif ?>
  </div>
</footer>
</div>
<?= $barre ?>
<?php if ($onglets): ?>
<nav class="onglets" aria-label="Navigation rapide">
  <ul>
<?php foreach ($onglets as $href => [$libelle, $icone, $rattachement]): $ici = $ariaCourant($href, $rattachement); ?>
    <li><a href="<?= e($href) ?>"<?= $ici ?>><?= $ici !== '' ? $trait : '' ?><?php if ($icone !== null): partial('icone', ['nom' => $icone]); else: ?><span class="avatar onglets__avatar" aria-hidden="true"><?php partial('avatar', ['avatar' => (string) ($compte['avatar'] ?? '')]) ?></span><?php endif ?><span><?= e($libelle) ?></span></a></li>
<?php endforeach ?>
  </ul>
</nav>
<?php endif ?>
<?php partial('recherche/fenetre') ?>
<?php if ($fenetreCompte) { partial('membre/fenetre', ['retour' => $retourPage, 'auClic' => $compteAuClic]); } ?>
<?php // Formulaires de contexte en fenêtre (décision du 2026-12-08) : une fenêtre par page, dès qu'un volet s'y ouvre. ?>
<?php if ($compte && str_contains((string) $content, 'data-fenetre-titre')) { partial('fenetre-formulaire'); } ?>
</body>
</html>
