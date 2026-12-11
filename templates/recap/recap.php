<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Wrapped, le récap annuel (F19 ; maquette docs/maquettes/recap.md ; nom public du 2026-12-10, Recap::NOM). Sans JavaScript : les écrans les uns sous les autres, en cartes
 * portrait. Avec JavaScript (recap.js) : un écran à la fois ; Commencer (sur l'ouverture) ouvre le plein écran (croix
 * Quitter) et lance la lecture : chaque écran défile seul (durée de l'écran : data-duree, calculée par Recap::duree, plus
 * sa mise en scène), barre de progression qui se remplit, bouton Pause et Lecture (anneau qui se remplit pendant l'écran),
 * bouton Son (coupé au départ, rien ne se charge avant un clic : recap.js), toucher à gauche ou à droite, flèches
 * du clavier, boutons Précédent et Suivant ; mouvement réduit : écrans manuels, sans bouton Pause. Mise en scène
 * (recap.css) : rideau, volet, iris ou montée entre deux écrans, un faisceau de projecteur pour toute la scène, titre en
 * amorce, chiffres marqués data-recap-compte qui comptent, enfants d'un data-recap-cascade qui arrivent l'un après l'autre.
 * Plein écran sur ordinateur aussi : chaque écran est composé pour l'écran large (recap.css), sur le décor tiré des titres
 * du membre (Recap::calculer, decor).
 * Dernier écran, son propre récap seulement : partage de l'image (API Web Share du navigateur), sinon téléchargement et
 * texte à copier ; « Partager le lien » (App\Recap\Liens : lien secret, un par année, que le membre peut couper ;
 * recap-partage.js le crée sans recharger, puis le partage ou le copie ; sans JavaScript, le lien s'affiche dans la page).
 * Récap ouvert par un lien partagé ($retour) : en lecture, sans partage ni lien. Aucun script ni bouton tiers.
 * Chaque écran a sa composition (App\Recap\Recap::MISE) : le sur-titre est son titre (h1 pour l'ouverture, h2 ensuite),
 * le grand chiffre et la phrase se lisent dans cet ordre ; tout visuel est décoratif (aria-hidden), les proportions
 * sont dessinées en SVG (aucun style en ligne : CSP). Images : affiches et fonds servis par Kinzo
 * (App\Oeuvres\Affiches) ; seule l'image de l'ouverture est chargée d'emblée.
 * @var string $etat ouvert|bientot @var int $annee @var bool $moi @var string $pseudo
 * @var array{ecrans: list<array<string, mixed>>, fin: ?array<string, mixed>, minutes: int} $recap
 * @var list<array{0: string, 1: string}> $ariane
 * @var ?array{annee: int, adresse: ?string, depuis: ?string} $lien lien secret (son propre récap, migration 580 appliquée)
 * @var ?array{0: string, 1: string} $retour récap ouvert par un lien partagé : lien de retour
 */
use App\Oeuvres\Affiches;
use App\Recap\Recap;

$ecrans = $recap['ecrans'];
$fin = $recap['fin'];
$lien ??= null;
[$retour, $retourNom] = $moi ? ['/stats/', 'Retour à mes stats'] : ($retour ?? ['/', 'Retour à l\'accueil']);
/** Affiche d'un titre (décorative). */
$affiche = static function (?array $o, string $classe, string $sizes, array $formats = Affiches::AFFICHE, bool $tot = false): string {
    if ($o === null) {
        return '';
    }
    $img = $o['oeuvre_id'] !== null ? Affiches::attributs('oeuvre', (int) $o['oeuvre_id'], $formats, $o['affiche'], $sizes) : null;
    return '<span class="affiche affiche--' . e((string) $o['type']) . ' ' . e($classe) . '" aria-hidden="true">'
        . ($img !== null ? '<img ' . $img . ' alt="" width="500" height="750"' . ($tot ? ' fetchpriority="high"' : ' loading="lazy"') . ' decoding="async">'
            : '<span class="affiche__titre">' . e((string) $o['titre']) . '</span>') . '</span>';
};
/** Texte échappé dont les mots composés (« peut-être ») ne se coupent pas au trait d'union. */
$insec = static fn (string $t): string => (string) preg_replace('/(\S+-\S+)/u', '<span class="recap__insec">$1</span>', e($t));
/** Classe de taille du grand chiffre : court (« 2026 », « 108 h »), moyen (« 22 fois »), long (un nom). */
[$joursNombre, $joursUnite] = $fin !== null ? explode("\u{00A0}", (string) $fin['jours'], 2) + [1 => ''] : ['', ''];
$taille = static fn (array $e): string => !empty($e['long']) ? 'long' : (mb_strlen((string) ($e['grand'] ?? '')) <= 5 ? 'court' : 'moyen');
/** Grand chiffre qui compte jusqu'à sa valeur : un nombre, jamais une année (ouverture, année de sortie) ni un nom. */
$compte = static fn (array $e): bool => empty($e['long']) && !in_array($e['id'], ['ouverture', 'annee'], true) && preg_match('/\d/', (string) ($e['grand'] ?? '')) === 1;
/** Écran en deux côtés sur grand écran (texte et visuel, recap.css) : les côtés alternent d'un tel écran au suivant. */
$deuxCotes = static fn (array $e): bool => in_array($e['compo'], ['grille', 'liste', 'anneau', 'remplissage', 'eventail', 'portrait'], true);
$miroir = false;
// Code-barres du talon (décor) : des barres entières, en unités de la boîte (rien ne se coupe au bord, quelle que soit la
// largeur), motif fixe ; rendu net (crispEdges).
$barres = '';
$finCode = 0;
foreach ([2, 1, 1, 3, 1, 2, 3, 1, 1, 2, 1, 1, 2, 3, 1, 2, 1, 1, 3, 2, 1] as $k => $largeur) {
    if ($k % 2 === 0) {
        $barres .= '<rect x="' . $finCode . '" width="' . $largeur . '" height="20"/>';
    }
    $finCode += $largeur + ($k % 2 === 0 ? 0 : 1);
}
// Sons (config/recap.php) : leurs seuls noms quand chacun est /assets/son/{nom}.mp3 (recap.js en refait l'adresse),
// sinon nom et fichier en JSON.
$fichiers = array_map(static fn (array $s): string => (string) $s['fichier'], (array) config('recap.sons', []));
$sons = array_filter($fichiers, static fn (string $f, string $n): bool => $f !== '/assets/son/' . $n . '.mp3', ARRAY_FILTER_USE_BOTH) === []
    ? implode(' ', array_keys($fichiers)) : (string) json_encode($fichiers, JSON_UNESCAPED_SLASHES);
$codeBarres = '<svg class="recap-fin__code" viewBox="0 0 ' . $finCode . ' 20" preserveAspectRatio="none" focusable="false" aria-hidden="true">' . $barres . '</svg>';
?>
<?php partial('ariane', ['etapes' => $ariane]) ?>
<?php if ($ecrans === []): ?>
<div class="conteneur recap-vide">
<?php if ($etat === 'bientot'): ?>
  <h1>Ton Wrapped <?= $annee ?> arrive bientôt</h1>
  <p class="recap-vide__phrase">Il ouvre le <?= e(Recap::ouverture($annee)) ?>. D'ici là, chaque épisode coché compte : pas de pression.</p>
<?php else: ?>
  <h1>Wrapped <?= $annee ?></h1>
  <p class="recap-vide__phrase">Rien de coché en <?= $annee ?><?= (int) date('Y') === $annee ? ' pour l\'instant' : '' ?>. Une année de repos, ça arrive.</p>
<?php endif ?>
  <a class="bouton" href="<?= e($retour) ?>"><?= e($moi ? 'Voir mes stats' : $retourNom) ?></a>
</div>
<?php else: ?>
<div class="recap" data-recap data-annee="<?= $annee ?>">
<div class="recap__cadre">
  <div class="recap__scene" data-recap-scene>
    <div class="recap__haut" hidden data-recap-haut>
      <ol class="recap__progres" aria-hidden="true">
<?php foreach ($ecrans as $e): ?>
        <li class="recap__barre"><span class="recap__remplie"></span></li>
<?php endforeach ?>
        <li class="recap__barre"><span class="recap__remplie"></span></li>
      </ol>
      <button class="recap__lecture recap__son" type="button" hidden aria-pressed="false" data-recap-son data-sons="<?= e($sons) ?>" data-son-module="<?= e(asset('/assets/js/recap-son.js')) ?>">
        <svg class="ico" width="1.25em" height="1.25em" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M3.5 9.5 H7 L11.5 5.5 V18.5 L7 14.5 H3.5 Z" fill="currentColor" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round"/><path class="recap__son-coupe" d="M15.5 9.5 L20.5 14.5 M20.5 9.5 L15.5 14.5" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"/><path class="recap__son-ondes" d="M15 9 Q17 12 15 15 M18 6.5 Q21.5 12 18 17.5" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"/></svg>
        <span class="sr">Son</span>
      </button>
      <button class="recap__lecture" type="button" hidden data-recap-lecture>
        <span class="recap__minuteur" aria-hidden="true" data-recap-minuteur><span><span></span></span><span><span></span></span></span>
        <svg class="ico recap__lecture-pause" width="1.25em" height="1.25em" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M8.5 5 V19 M15.5 5 V19" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round"/></svg>
        <svg class="ico recap__lecture-joue" width="1.25em" height="1.25em" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M8 5 L19 12 L8 19 Z" fill="currentColor" stroke="currentColor" stroke-width="2" stroke-linejoin="round"/></svg>
        <span class="sr" data-recap-lecture-nom>Mettre en pause</span>
      </button>
      <button class="recap__lecture recap__quitter" type="button" hidden data-recap-quitter aria-label="Quitter le plein écran"><?php partial('icone', ['nom' => 'fermer']) ?></button>
    </div>
    <span class="recap__rideau" aria-hidden="true"><span></span><span></span></span>
    <span class="recap__flash" aria-hidden="true"></span>
    <span class="recap__decompte" aria-hidden="true" data-recap-decompte><span class="recap__decompte-cadran"><span class="recap__decompte-balai"></span><svg class="recap__decompte-mire" viewBox="0 0 100 100" focusable="false"><circle cx="50" cy="50" r="49"/><circle cx="50" cy="50" r="41"/></svg><span class="recap__decompte-chiffres"><span>3</span><span>2</span><span>1</span></span></span><span class="recap__decompte-aide"><span class="recap__aide-doigt">Touche l'écran pour passer</span><span class="recap__aide-souris">Clique ou appuie sur une touche pour passer</span></span></span>
    <span class="recap__projecteur" aria-hidden="true" inert data-recap-projecteur><svg width="0" height="0"><filter id="recap-ombre" color-interpolation-filters="sRGB"><feColorMatrix values="0 0 0 0 0 0 0 0 0 0 0 0 0 0 0 0 -1 0 1 0"/></filter></svg></span>
<?php foreach ($ecrans as $i => $e):
    $t = $i === 0 ? 'h1' : 'h2';
    $c = (string) $e['compo'];
    $id = (string) $e['id'];
    $grand = '<p class="recap__grand recap__grand--' . $taille($e) . '"' . ($compte($e) ? ' data-recap-compte' : '') . '>' . e((string) ($e['grand'] ?? ''))
        . (isset($e['unite']) ? '<span class="recap__unite"> ' . e((string) $e['unite']) . '</span>' : '') . '</p>';
    $phrase = '<p class="recap__phrase">' . $insec((string) ($e['phrase'] ?? '')) . '</p>';
    $sur = '<' . $t . ' class="recap__sur" id="t-' . e($id) . '">' . e((string) $e['sur']) . '</' . $t . '>';
    $cote = '';
    if ($deuxCotes($e)) {
        $cote = $miroir ? ' recap__ecran--miroir' : '';
        $miroir = !$miroir;
    }
?>
    <section class="recap__ecran recap__ecran--<?= e((string) $e['ton']) ?> recap-c-<?= e($c) ?><?= $cote ?>" id="ecran-<?= e($id) ?>" aria-labelledby="t-<?= e($id) ?>" data-ecran data-duree="<?= (int) $e['duree'] ?>">
<?php if (!empty($e['decor']) && ($di = Affiches::attributs('oeuvre', (int) $e['decor']['oeuvre_id'], Affiches::FOND, $e['decor']['fond'], '100vw')) !== null):
    // Décor : l'image de fond d'un titre du membre lié à l'écran (Recap::calculer), en duo de couleurs sur l'ambre et le
    // rouge ; recap.js en tire la teinte des lumières de l'écran. ?>
      <span class="recap__decor" aria-hidden="true" inert><img <?= $di ?> alt="" width="1280" height="720" loading="lazy" decoding="async" data-recap-teinte></span>
<?php endif ?>
<?php if ($c === 'plein'):
    // Image plein cadre sous un dégradé sombre (décision du 2026-12-04) : l'image de fond (sans texte incrusté) du titre
    // le plus regardé à l'ouverture, de la série terminée ensuite ; son affiche à défaut.
    $o = $e['fond'] ?? $e['affiche'];
    $img = Affiches::attributs('oeuvre', (int) $o['oeuvre_id'], Affiches::FOND, $o['fond'] ?? null, '100vw')
        ?? Affiches::attributs('oeuvre', (int) $o['oeuvre_id'], Affiches::AFFICHE_GRANDE, $o['affiche'], '(orientation: landscape) 60vw, 100vw');
    if ($img !== null): ?>
      <span class="recap__fond" aria-hidden="true" inert><span class="recap__cale"><img <?= $img ?> alt="" width="1280" height="720"<?= $i === 0 ? ' fetchpriority="high"' : ' loading="lazy"' ?> decoding="async" data-recap-teinte></span></span>
<?php endif ?>
      <?= $sur ?>

      <?= $grand ?>

      <?= $phrase ?>

<?php if ($i === 0): ?>
      <p class="recap__depart" hidden data-recap-depart><button class="bouton recap__commencer" type="button" data-recap-commencer>Commencer</button></p>
      <p class="recap__aide" hidden data-recap-aide="auto"><span class="recap__aide-doigt">Ça défile tout seul. Touche à gauche ou à droite pour naviguer, garde le doigt posé pour une pause.</span><span class="recap__aide-souris">Ça défile tout seul. Clique à gauche ou à droite, ou prends les flèches du clavier ; Espace met en pause.</span></p>
      <p class="recap__aide" hidden data-recap-aide="manuel"><span class="recap__aide-doigt">Touche à droite, ou appuie sur la flèche, pour la suite.</span><span class="recap__aide-souris">Clique à droite, ou prends la flèche droite du clavier, pour la suite.</span></p>
<?php endif ?>
<?php elseif ($c === 'geant'):
    if (empty($e['cases'])):
        // Sans jours (série terminée, mieux noté sans image) : la bobine de la cabine de projection derrière le chiffre. ?>
      <svg class="recap-scene recap-bobine" viewBox="0 0 200 200" focusable="false" aria-hidden="true"><defs><radialGradient id="recap-bobine-metal" cx="0.38" cy="0.32" r="0.75"><stop offset="0" class="recap-bobine__reflet"/><stop offset="0.55" class="recap-bobine__metal"/><stop offset="1" class="recap-bobine__metal-ombre"/></radialGradient></defs><circle cx="100" cy="100" r="96" fill="url(#recap-bobine-metal)"/><circle class="recap-bobine__film" cx="100" cy="100" r="32"/><circle class="recap-bobine__creux" cx="100" cy="100" r="14"/><?php for ($t = 0; $t < 6; $t++): $a = deg2rad(60 * $t - 90); ?><circle class="recap-bobine__creux" cx="<?= round(100 + 52 * cos($a), 2) ?>" cy="<?= round(100 + 52 * sin($a), 2) ?>" r="26"/><?php endfor ?><circle class="recap-bobine__bord" cx="100" cy="100" r="96"/></svg>
<?php endif ?>
      <?= $sur ?>

      <?= $grand ?>

<?php if (!empty($e['cases'])):
    // Un billet de cinéma par jour passé devant l'écran ; le dernier, entamé, est déchiré à sa part (au quart près). ?>
      <span class="recap-billets" aria-hidden="true" data-recap-cascade="1100"><?php foreach ($e['cases'] as $part): $q = (int) round(4 * (float) $part); ?><i class="recap-billet<?= $q < 4 ? ' recap-billet--q' . max(1, $q) : '' ?>"></i><?php endforeach ?></span>
<?php endif ?>
      <?= $phrase ?>

<?php elseif ($c === 'grille'): $n = count($e['affiches']); ?>
      <?= $sur ?>

<?php if ($n > 0): ?>
      <span class="recap-mur recap-mur--<?= $n ?>" aria-hidden="true" data-recap-cascade>
<?php foreach ($e['affiches'] as $o): ?>
        <?= $affiche($o, 'recap-mur__affiche', '(orientation: landscape) and (min-width: 48rem) 18vw, 30vw') ?>

<?php endforeach ?>
      </span>
<?php endif ?>
      <div class="recap-legende"><?= $grand ?><?= $phrase ?></div>
<?php elseif ($c === 'liste'): ?>
      <?= $sur ?>

      <?= $grand ?>

      <?= $phrase ?>

<?php if (!empty($e['classement'])): ?>
      <ol class="recap-classement" data-recap-cascade>
<?php foreach ($e['classement'] as $l): ?>
        <li><span class="recap-classement__titre"><?= e((string) $l['titre']) ?></span> <span class="recap-classement__nombre"><?= (int) $l['episodes'] ?>&nbsp;<?= $l['episodes'] > 1 ? 'épisodes' : 'épisode' ?></span><span class="recap-classement__barre" aria-hidden="true"><svg class="recap-classement__part" width="<?= max(4, (int) $l['part']) ?>%" height="100%" focusable="false"></svg></span></li>
<?php endforeach ?>
      </ol>
<?php endif ?>
<?php elseif ($c === 'barres'): $nb = count($e['barres']); ?>
      <?= $sur ?>

      <?= $grand ?>

      <?= $phrase ?>

<?php // Un mois, une barre : une boîte dont la hauteur est un attribut du SVG (la CSP refuse les styles en ligne), aux
      // coins arrondis par la feuille de style, qui monte de sous la ligne de base sans jamais se déformer (recap.css). La
      // barre du mois record porte sa durée ; sous chaque barre, le nom court du mois (l'initiale sur une scène étroite). ?>
      <span class="recap-mois" aria-hidden="true">
        <span class="recap-mois__graphe" data-recap-cascade="900"><?php foreach ($e['barres'] as $k => $b): $h = $b['part'] > 0 ? max(3, round($b['part'] * 0.96, 1)) : 1.5; ?><span class="recap-mois__col"><svg class="recap-mois__barre<?= $b['haut'] ? ' recap-mois__haut' : '' ?>" width="100%" height="<?= $h ?>%" focusable="false"><?php if ($b['haut']): $ancre = $k < 2 ? 'start' : ($k > $nb - 3 ? 'end' : 'middle'); ?><text class="recap-mois__valeur" x="<?= ['start' => '0', 'middle' => '50%', 'end' => '100%'][$ancre] ?>" y="-0.45em" text-anchor="<?= $ancre ?>"><?= e((string) $e['valeur']) ?></text><?php endif ?></svg></span><?php endforeach ?></span>
        <span class="recap-mois__noms"><?php foreach ($e['barres'] as $b): ?><span<?= $b['haut'] ? ' class="recap-mois__nom-haut"' : '' ?>><?= e((string) $b['court']) ?></span><?php endforeach ?></span>
      </span>
<?php elseif ($c === 'anneau'): ?>
      <?= $sur ?>

      <div class="recap-anneau">
        <svg viewBox="0 0 120 120" focusable="false" aria-hidden="true"><circle class="recap-anneau__fond" cx="60" cy="60" r="54"/><circle class="recap-anneau__heures" cx="60" cy="60" r="45" pathLength="24" stroke-dasharray="0.07 0.93"/><circle class="recap-anneau__part" cx="60" cy="60" r="54" pathLength="100" stroke-dasharray="<?= min(100, (int) $e['journee']) ?> 100"/></svg>
        <?= $grand ?>

        <span class="recap-anneau__part-texte" aria-hidden="true"><?= (int) $e['journee'] ?>&nbsp;% de la journée</span>
      </div>
      <?= $phrase ?>

<?php elseif ($c === 'mot'): ?>
      <?= $sur ?>

      <?= $grand ?>

      <?= $phrase ?>

<?php if (!empty($e['affiches'])): ?>
      <span class="recap-bande recap-bande--<?= count($e['affiches']) ?>" aria-hidden="true" data-recap-cascade>
<?php foreach ($e['affiches'] as $o): ?>
        <?= $affiche($o, 'recap-bande__affiche', '(orientation: landscape) and (min-width: 48rem) 15vw, 22vw') ?>

<?php endforeach ?>
      </span>
<?php endif ?>
<?php elseif ($c === 'remplissage'):
    // La salle : 100 fauteuils en 10 rangs (allée au milieu), autant d'allumés que la part du pays, répartis dans la salle
    // (ordre fixe : (61 k + 17) mod 100 parcourt les 100 places une fois). Sous le texte sur téléphone, à côté sur grand écran.
    $part = max(0, min(100, (int) $e['part'])); ?>
      <?= $sur ?>

      <?= $grand ?>

      <p class="recap-niveau__part" data-recap-compte><?= $part ?>&nbsp;%</p>
      <?= $phrase ?>

<?php // La salle vue du fond, en perspective : l'écran au loin (l'image du décor de l'écran, un titre du pays), les dix
      // rangs en gradins qui s'éloignent vers lui. ?>
      <span class="recap-salle" aria-hidden="true">
        <span class="recap-salle__ecran"><?php if (!empty($e['decor']) && ($si = Affiches::attributs('oeuvre', (int) $e['decor']['oeuvre_id'], ['f780', 'f1280'], $e['decor']['fond'], '(orientation: landscape) and (min-width: 48rem) 34vw, 80vw')) !== null): ?><img <?= $si ?> alt="" width="1280" height="720" loading="lazy" decoding="async"><?php endif ?></span>
        <span class="recap-salle__gradins" data-recap-cascade>
<?php for ($r = 0; $r < 10; $r++): ?>
          <span class="recap-salle__rang"><?php for ($s = 0; $s < 10; $s++): $k = $r * 10 + $s; ?><i class="recap-salle__siege<?= (61 * $k + 17) % 100 < $part ? ' recap-salle__siege--pris' : '' ?>"></i><?php endfor ?></span>
<?php endfor ?>
        </span>
      </span>

<?php elseif ($c === 'eventail'): $n = count($e['affiches']); ?>
      <?= $sur ?>

<?php if ($n > 0): ?>
      <span class="recap-eventail recap-eventail--<?= $n ?>" aria-hidden="true" data-recap-cascade>
<?php foreach ($e['affiches'] as $o): ?>
        <?= $affiche($o, 'recap-eventail__affiche', '(orientation: landscape) and (min-width: 48rem) 22vw, 40vw') ?>

<?php endforeach ?>
      </span>
<?php endif ?>
      <?= $grand ?>

      <?= $phrase ?>

<?php elseif ($c === 'portrait'):
    $ph = Affiches::attributs('personne', (int) $e['photo']['id'], ['a185', 'a342', 'a1280'], $e['photo']['affiche'], '(orientation: landscape) and (min-width: 48rem) 34vw, 80vw'); ?>
      <?= $sur ?>

<?php if ($ph !== null): ?>
      <span class="recap-portrait" aria-hidden="true"><img <?= $ph ?> alt="" width="342" height="513" loading="lazy" decoding="async"><span class="recap-portrait__ampoules"></span></span>
<?php endif ?>
      <?= $grand ?>

      <?= $phrase ?>

<?php elseif ($c === 'affiche'): ?>
      <span class="recap-scene recap-scene--rideaux" aria-hidden="true"></span>
      <?= $sur ?>

      <div class="recap-note">
        <?= $affiche($e['affiche'], 'recap-note__affiche', '(orientation: landscape) and (min-width: 48rem) 26vw, 60vw', Affiches::AFFICHE_GRANDE) ?>

        <?= $grand ?>

      </div>
      <?= $phrase ?>

<?php elseif ($c === 'podium'):
    // Les deux ou trois mieux notés de l'année, sur la scène à rideaux : le premier au centre, plus grand ; chacun son
    // affiche (ou un cadre à son titre, son image déjà montrée ailleurs), son macaron de note et son titre. ?>
      <span class="recap-scene recap-scene--rideaux" aria-hidden="true"></span>
      <?= $sur ?>

      <ol class="recap-podium recap-podium--<?= count($e['podium']) ?>" data-recap-cascade="600">
<?php foreach ($e['podium'] as $l): ?>
        <li class="recap-podium__place"><?= $affiche($l['affiche'], 'recap-podium__affiche', '(orientation: landscape) and (min-width: 48rem) 20vw, 34vw') ?><span class="recap-podium__note"><?= e((string) $l['note']) ?><span class="recap__unite"> sur 5</span></span><span class="recap-podium__titre"><?= e((string) $l['titre']) ?></span></li>
<?php endforeach ?>
      </ol>
      <?= $phrase ?>

<?php elseif ($c === 'cases'):
    // Écran en cases (écrans fusionnés le 2026-12-10) : les équivalences (livres et globe) ou le cimetière et la pile de la
    // honte ; une case par sujet, son titre (h3), son visuel décoratif, son chiffre et sa phrase. Côte à côte sur grand
    // écran, l'une sous l'autre sur téléphone (recap.css, .recap-cases). ?>
      <?= $sur ?>

      <div class="recap-cases recap-cases--<?= count($e['parts']) ?>" data-recap-cascade>
<?php foreach ($e['parts'] as $cle => $p): ?>
        <div class="recap-case recap-case--<?= e((string) $cle) ?>">
          <h3 class="recap-case__titre"><?= e((string) $p['titre']) ?></h3>
<?php // Visuel décoratif, sauf les tombes : les titres des séries abandonnées se lisent (leurs affiches restent décoratives). ?>
          <div class="recap-case__visuel"<?= $cle !== 'cimetiere' ? ' aria-hidden="true"' : '' ?>>
<?php if ($cle === 'harry_potter'):
    // Un livre par lecture (20 au plus, un livre pour plusieurs lectures au-delà, écrit sous les livres), sinon un seul
    // livre rempli à la part lue (son dos vide dessous ; un livre lu n'en a pas, son dos plein le couvrirait) ; dix livres
    // par étagère, hauteurs et teintes de dos variées (ordre fixe). Chaque livre dans un groupe déplacé, en coordonnées
    // relatives : le balisage se répète d'un livre à l'autre (poids de la page).
    $r = (float) $p['ratio'];
    $lectures = $r >= 0.95 ? (int) round($r) : 1;
    $par = (int) ceil($lectures / 20);
    $nb = (int) ceil($lectures / $par);
    $col = min(10, $nb);
    $lignes = (int) ceil($nb / 10); ?>
            <svg class="recap-livres<?= $nb === 1 ? ' recap-livres--un' : '' ?>" viewBox="-5 -5 <?= $col * 9 + 8 ?> <?= $lignes * 30 + 8 ?>" focusable="false"><defs><linearGradient id="recap-dos"><stop offset="0" class="recap-livres__ombre"/><stop offset="0.35" class="recap-livres__lumiere"/><stop offset="1" class="recap-livres__ombre"/></linearGradient><linearGradient id="recap-dos-clair"><stop offset="0" class="recap-livres__ombre-clair"/><stop offset="0.35" class="recap-livres__lumiere-clair"/><stop offset="1" class="recap-livres__ombre-clair"/></linearGradient></defs><rect class="recap-livres__meuble" x="-5" y="-5" width="<?= $col * 9 + 8 ?>" height="<?= $lignes * 30 + 8 ?>" rx="1.5"/><rect class="recap-livres__fond-meuble" x="-2.5" y="-2.5" width="<?= $col * 9 + 3 ?>" height="<?= $lignes * 30 + 3 ?>" rx="0.8"/><?php for ($k = 0; $k < $nb; $k++): $x = ($k % 10) * 9; $base = intdiv($k, 10) * 30 + 26; $h = $nb === 1 ? 24 : 19 + (7 * $k + 3) % 6; $y = $base - $h; $haut = $r < 0.95 ? round($y + $h * (1 - $r), 2) : $y; ?><g transform="translate(<?= $x ?> <?= $y ?>)"><?php if ($r < 0.95): ?><rect class="recap-livres__fond" width="7" height="<?= $h ?>" rx="0.8"/><rect fill="url(#recap-dos<?= $k % 3 === 1 ? '-clair' : '' ?>)" y="<?= round($haut - $y, 2) ?>" width="7" height="<?= round($base - $haut, 2) ?>" rx="0.8"/><?php else: ?><rect fill="url(#recap-dos<?= $k % 3 === 1 ? '-clair' : '' ?>)" width="7" height="<?= $h ?>" rx="0.8"/><rect class="recap-livres__tranche" x="0.7" y="0.4" width="5.6" height="0.9" rx="0.3"/><rect class="recap-livres__etiquette" x="1.6" y="<?= round($h * 0.3, 2) ?>" width="3.8" height="<?= round($h * 0.22, 2) ?>" rx="0.4"/><?php endif ?></g><?php if ($k % 10 === 0): ?><rect class="recap-livres__planche" x="-2" y="<?= $base ?>" width="<?= $col * 9 + 2 ?>" height="2.2" rx="0.6"/><?php endif ?><?php endfor ?></svg>
<?php if ($par > 1): ?>
            <span class="recap-livres__echelle">Un livre pour <?= $par ?> lectures</span>
<?php endif ?>
<?php elseif ($cle === 'tour_du_monde'):
    // Le globe et la route de Phileas Fogg autour (ellipse inclinée), tracée à la part faite ; un tour complet et le
    // nombre de tours au-delà d'une fois (écrit dans le chiffre).
    $r = min(1.0, (float) $p['ratio']); ?>
            <svg class="recap-globe" viewBox="0 0 120 120" focusable="false"><circle class="recap-globe__terre" cx="60" cy="60" r="38"/><g class="recap-globe__lignes"><ellipse cx="60" cy="60" rx="14" ry="38"/><ellipse cx="60" cy="60" rx="28" ry="38"/><path d="M60 22 V98 M22 60 H98 M27 41 H93 M27 79 H93"/></g><circle class="recap-globe__bord" cx="60" cy="60" r="38"/><g transform="rotate(-16 60 60)"><ellipse class="recap-globe__route" cx="60" cy="60" rx="56" ry="17" pathLength="100"/><ellipse class="recap-globe__fait" cx="60" cy="60" rx="56" ry="17" pathLength="100" stroke-dasharray="<?= max(1.5, round(100 * $r, 1)) ?> 100"/><circle class="recap-globe__depart" cx="116" cy="60" r="2.6"/></g></svg>
<?php elseif ($cle === 'cimetiere'): ?>
            <ul class="recap-tombes recap-tombes--<?= count($p['tombes']) ?>">
<?php foreach ($p['tombes'] as $l): ?>
              <li class="recap-tombe">
                <?= $l['affiche'] !== null ? $affiche($l['affiche'], 'recap-tombe__affiche', '(orientation: landscape) and (min-width: 48rem) 9vw, 22vw') : '' ?>

                <span class="recap-tombe__titre"><?= e((string) $l['titre']) ?></span>
                <span class="recap-tombe__epitaphe">à <?= e((string) $l['heures']) ?> de la fin</span>
              </li>
<?php endforeach ?>
            </ul>
<?php elseif ($cle === 'pile' && $p['affiches'] !== []): ?>
            <span class="recap-pile recap-pile--<?= count($p['affiches']) ?>">
<?php foreach ($p['affiches'] as $o): ?>
              <?= $affiche($o, 'recap-pile__affiche', '(orientation: landscape) and (min-width: 48rem) 12vw, 26vw') ?>

<?php endforeach ?>
            </span>
<?php endif ?>
          </div>
          <p class="recap__grand recap__grand--case" data-recap-compte><?= e((string) $p['grand']) ?><?php if (($p['unite'] ?? '') !== ''): ?><span class="recap__unite"> <?= e((string) $p['unite']) ?></span><?php endif ?></p>
          <p class="recap__phrase"><?= $insec((string) $p['phrase']) ?></p>
        </div>
<?php endforeach ?>
      </div>
<?php elseif ($c === 'duo'): ?>
      <?= $sur ?>

      <span class="recap-duo" aria-hidden="true">
        <span class="recap-duo__membre"><span class="avatar recap-duo__avatar"><?php partial('avatar', ['avatar' => (string) $e['moi']]) ?></span><span class="recap-duo__nom">toi</span></span>
        <span class="recap-duo__membre"><span class="avatar recap-duo__avatar"><?php partial('avatar', ['avatar' => (string) $e['avatar']['avatar']]) ?></span><span class="recap-duo__nom"><?= e((string) $e['avatar']['pseudo']) ?></span></span>
      </span>
      <?= $grand ?>

      <?= $phrase ?>

<?php endif ?>
    </section>
<?php endforeach ?>
    <section class="recap__ecran recap__ecran--fin recap-fin" id="ecran-fin" aria-labelledby="t-fin" data-ecran data-recap-fin
      data-pseudo="<?= e($pseudo) ?>" data-entete="<?= e($moi ? 'Mon Wrapped ' . $annee : 'Le Wrapped ' . $annee . ' de ' . $pseudo) ?>" data-heures="<?= e((string) $fin['heures']) ?>" data-films="<?= (int) $fin['films'] ?>" data-episodes="<?= (int) $fin['episodes'] ?>" data-genre="<?= e((string) ($fin['genre'] ?? '')) ?>" data-jours="<?= e((string) $fin['jours']) ?>" data-site="<?= e((string) parse_url((string) config('legal.url'), PHP_URL_HOST)) ?>" data-podium="<?= e((string) json_encode($fin['podium'], JSON_UNESCAPED_UNICODE)) ?>"
      data-titre="<?= e((string) ($fin['tete']['titre'] ?? '')) ?>"<?php if (($fin['tete']['oeuvre_id'] ?? null) !== null && ($u = Affiches::url('oeuvre', (int) $fin['tete']['oeuvre_id'], 'a500', $fin['tete']['affiche'])) !== null): ?> data-affiche="<?= e($u) ?>"<?php endif ?>>
      <div class="recap-fin__ticket" data-recap-cascade>
      <h2 class="recap-fin__titre" id="t-fin"><img class="recap-fin__marque" src="/assets/kinzo-mark.svg" alt="" width="40" height="40"><?= $moi ? 'Ton Wrapped ' . $annee : 'Le Wrapped ' . $annee . ' de ' . e($pseudo) ?></h2>
      <div class="recap-fin__corps">
<?= $affiche($fin['tete'], 'recap-fin__affiche', '(orientation: landscape) and (min-width: 48rem) 20vw, 45vw') ?>
        <dl class="recap-fin__chiffres" data-recap-cascade>
          <div><dt><?= $fin['films'] > 1 ? 'films' : 'film' ?></dt><dd data-recap-compte><?= (int) $fin['films'] ?></dd></div>
          <div><dt><?= $fin['episodes'] > 1 ? 'épisodes' : 'épisode' ?></dt><dd data-recap-compte><?= (int) $fin['episodes'] ?></dd></div>
<?php if ($fin['genre'] !== null): ?>
          <div class="recap-fin__genre"><dt>genre n°&nbsp;1</dt><dd><?= e((string) $fin['genre']) ?></dd></div>
<?php endif ?>
        </dl>
<?php if ($fin['podium'] !== []): ?>
        <div class="recap-fin__podium">
          <p class="recap-fin__podium-titre">Les plus regardés</p>
          <ol>
<?php foreach ($fin['podium'] as $titrePodium): ?>
            <li><?= e((string) $titrePodium) ?></li>
<?php endforeach ?>
          </ol>
        </div>
<?php endif ?>
      </div>
      <p class="recap-fin__billet"><span class="recap-fin__temps"><span class="recap-fin__heures" data-recap-compte><?= e((string) $fin['heures']) ?></span> <span class="recap-fin__legende">devant l'écran</span></span> <span class="recap-fin__talon"><span class="recap-fin__legende">soit</span> <span class="recap-fin__jours" data-recap-compte><?= e($joursNombre) ?></span> <span class="recap-fin__legende"><?= e($joursUnite) ?></span><?= $codeBarres ?></span></p>
      </div>
      <div class="recap__actions" data-recap-actions>
<?php if ($moi): ?>
        <button class="bouton" type="button" hidden aria-haspopup="dialog" data-recap-ouvrir>Partager l'image</button>
        <p class="recap__note" data-recap-sans-js>Partager ou télécharger l'image demande JavaScript : sans lui, une capture d'écran fera l'affaire.</p>
<?= $lien !== null ? App\Core\View::capture('recap/lien', ['lien' => $lien]) : '' ?>
<?php endif ?>
        <p class="recap__liens"><a class="lien" href="#ecran-ouverture" hidden data-recap-debut>Revoir depuis le début</a> <a class="lien" href="<?= e($retour) ?>"><?= e($retourNom) ?></a></p>
      </div>
    </section>
  </div>
  <button class="recap__fleche recap__fleche--prec" type="button" hidden data-recap-prec><?php partial('icone', ['nom' => 'chevron']) ?><span>Précédent</span></button>
  <p class="recap__compteur" hidden aria-hidden="true" data-recap-compteur></p>
  <button class="recap__fleche recap__fleche--suiv" type="button" hidden data-recap-suiv><span>Suivant</span><?php partial('icone', ['nom' => 'chevron']) ?></button>
  <p class="sr" aria-live="polite" data-recap-annonce></p>
<?php if ($moi): ?>
  <dialog class="fenetre recap-partage" id="recap-partage" aria-labelledby="rp-titre" data-partage-module="<?= e(asset('/assets/js/recap-partage.js')) ?>" data-partage-feuille="<?= e(asset('/assets/css/recap-partage.css')) ?>" data-recap-partage>
    <div class="recap-partage__haut">
      <h2 class="fenetre__titre" id="rp-titre">Partager ton Wrapped</h2>
      <button class="icone-bouton" type="button" data-fenetre-fermer aria-label="Fermer"><?php partial('icone', ['nom' => 'fermer']) ?></button>
    </div>
    <p class="fenetre__intro">Une image, sans lien vers ton Wrapped. Elle se prépare dans ton navigateur, rien ne part sans toi.</p>
    <fieldset class="recap-format">
      <legend class="recap-format__titre">Format de l'image</legend>
      <label class="recap-format__choix"><input type="radio" name="recap-format" value="story" checked> Story <span class="recap-format__taille">1080 × 1920</span></label>
      <label class="recap-format__choix"><input type="radio" name="recap-format" value="carre"> Carré <span class="recap-format__taille">1080 × 1080</span></label>
    </fieldset>
    <div class="recap-partage__apercu" data-recap-apercu-cadre><img class="recap-partage__image" alt="" hidden data-recap-apercu></div>
    <p class="recap__boutons">
      <button class="bouton" type="button" hidden data-recap-partager>Partager l'image</button>
      <button class="bouton" type="button" data-recap-image>Télécharger l'image</button>
      <button class="bouton-secondaire" type="button" hidden data-recap-copier>Copier le texte</button>
    </p>
    <p class="recap__statut" role="status" data-recap-statut></p>
  </dialog>
<?php endif ?>
</div>
</div>
<?php endif ?>
