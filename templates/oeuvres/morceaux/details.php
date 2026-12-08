<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Ce que TMDB dit de l'œuvre (F5), sous le haut de fiche, refonte du 2026-12-06 (docs/maquettes/fiches.md, points 2 et 4
 * à 7) : distribution en portraits (photo entière, 2:3) et équipe, bande-annonce et À propos, À voir ensuite (saga, puis « Si tu as
 * aimé » et « Dans le même esprit » en onglets avec JavaScript), images. Chaque section se masque sans donnée ; les
 * fonds alternent (bande de surface, fond de page) dans l'ordre des sections rendues.
 * Photos des personnes, images et vignette : copiées et servies par Kinzo (aucune adresse de visiteur chez TMDB).
 * Bande-annonce : jamais de lecteur YouTube dans la page (traceur tiers) ; un lien qui ouvre YouTube dans un nouvel
 * onglet, la vignette est l'image de fond de l'œuvre. Les noms des personnes ne sont pas des liens (pas de page personne).
 * @var array<string, mixed> $oeuvre @var array<string, mixed> $riche de OeuvresController::riche()
 * Facultatif : bool $bande (la première section rendue est une bande de surface ; vrai par défaut).
 */
use App\Core\View;
use App\Oeuvres\Affiches;
use App\Oeuvres\Catalogue;
use App\Oeuvres\Format;

$type = (string) $oeuvre['type'];
$titre = (string) $oeuvre['titre'];
$film = $type === 'film';
$d = is_array($oeuvre['details'] ?? null) ? $oeuvre['details'] : [];
$distribution = array_values(array_filter(is_array($d['distribution'] ?? null) ? $d['distribution'] : [], 'is_array'));
$equipe = is_array($d['equipe'] ?? null) ? $d['equipe'] : [];
$liste = static fn (mixed $v): string => Format::liste(array_values(array_filter(is_array($v) ? $v : [], 'is_string')));
$video = is_array($d['video'] ?? null) && is_string($d['video']['cle'] ?? null) && preg_match('/^[A-Za-z0-9_-]{6,20}$/', $d['video']['cle']) === 1 ? $d['video'] : null;
$nbEpisodes = $oeuvre['nb_episodes'] !== null ? (int) $oeuvre['nb_episodes'] : 0;

// Équipe (à côté de la distribution) : les rôles clés, dans cet ordre ; les autres rôles restent dans À propos.
$cles = ['Réalisation', 'Création', 'Scénario', 'D\'après l\'œuvre de', 'Musique', 'Image'];
$roles = [];
foreach ($equipe as $role => $noms) {
    $roles[(string) $role] = $liste($noms);
}
if ($film) {
    $roles['Réalisation'] ??= $liste($oeuvre['realisation']);
} else {
    $roles['Création'] ??= $liste($oeuvre['realisation']);
}
$equipeCle = array_filter(array_replace(array_fill_keys($cles, ''), array_intersect_key($roles, array_flip($cles))), static fn (string $v): bool => $v !== '');
$faits = ['Titre original' => is_string($oeuvre['titre_original']) && $oeuvre['titre_original'] !== $titre ? $oeuvre['titre_original'] : ''];
$faits += array_diff_key($roles, array_flip($cles));
$faits += [
    $film ? 'Date de sortie' : 'Première diffusion' => Format::date($oeuvre['date_sortie']),
    $film ? 'Durée' : 'Durée d\'un épisode' => Format::duree($oeuvre['duree'] !== null ? (int) $oeuvre['duree'] : null),
    'Diffusion' => $film ? '' : Format::statut($oeuvre['statut']),
    'Épisodes' => $nbEpisodes > 0 ? $nbEpisodes . ' au total' : '',
    'Pays' => Format::liste(array_map([Format::class, 'pays'], $oeuvre['pays'])),
    'Langue d\'origine' => Format::langue($oeuvre['langue']),
    'Classification' => Format::classification(is_string($d['classification'] ?? null) ? $d['classification'] : null),
    'Budget' => Format::dollars(is_int($d['budget'] ?? null) ? $d['budget'] : null),
    'Recettes' => Format::dollars(is_int($d['recettes'] ?? null) ? $d['recettes'] : null),
    'Saga' => is_string($d['saga'] ?? null) ? $d['saga'] : '',
    $type === 'anime' ? 'Studio d\'animation' : 'Production' => $liste($d['societes'] ?? []),
    'Chaînes' => $liste($d['chaines'] ?? []),
];
$faits = array_filter($faits, static fn (string $v): bool => $v !== '');
$personnes = is_array($riche['personnes'] ?? null) ? $riche['personnes'] : [];
$photos = array_slice($distribution, 0, Catalogue::DISTRIBUTION_PHOTOS);
// Images supplémentaires, sans celles déjà montrées en haut de fiche (le fond retenu peut être l'une d'elles).
$images = array_values(array_filter(is_array($riche['images'] ?? null) ? $riche['images'] : [],
    static fn (array $im): bool => !in_array($im['fond'] ?? $im['affiche'] ?? null, [$oeuvre['fond'], $oeuvre['affiche']], true)));
$fond = is_string($oeuvre['fond']) ? $oeuvre['fond'] : null;
$initiales = static fn (string $nom): string => mb_strtoupper(implode('', array_map(static fn (string $m): string => mb_substr($m, 0, 1), array_slice(preg_split('/\s+/u', trim($nom)) ?: [], 0, 2))));
$saga = is_array($riche['saga'] ?? null) ? $riche['saga'] : [];
$recommandations = array_slice(is_array($riche['recommandations'] ?? null) ? $riche['recommandations'] : [], 0, 10);
$similaires = array_slice(is_array($riche['similaires'] ?? null) ? $riche['similaires'] : [], 0, 10);
// Fonds alternés : chaque section rendue prend le suivant.
$bande = !isset($bande) || $bande !== false;
$fondSuivant = static function () use (&$bande): string {
    $classe = $bande ? ' fiche-section--bande' : '';
    $bande = !$bande;
    return $classe;
};
$commandes = static fn (string $liste, string $nom): string => View::capture('oeuvres/morceaux/commandes', ['liste' => $liste, 'nom' => $nom]);
$rangee = static fn (array $titres, string $id, string $nom, string $niveau, string $intro = ''): string => View::capture('oeuvres/morceaux/rangee', ['titres' => $titres, 'id' => $id, 'nom' => $nom, 'niveau' => $niveau, 'intro' => $intro]);
?>
<?php if ($photos !== [] || $equipeCle !== []):
    $nomSection = $photos !== [] && $equipeCle !== [] ? 'Distribution et équipe' : ($photos !== [] ? 'Distribution' : 'Équipe');
    $defile = count($photos) > 2;
?>
<section class="fiche-section<?= $fondSuivant() ?> fiche-distribution" aria-labelledby="t-distribution">
  <div class="conteneur">
    <div class="fiche-tete" data-apparition>
      <h2 id="t-distribution"><?= e($nomSection) ?></h2>
<?php if (count($distribution) > 1): ?>
      <p class="fiche-tete__compte"><?= count($distribution) ?> personnes</p>
<?php endif ?>
<?php if ($defile): ?>
<?= $commandes('rangee-distribution', 'distribution') ?>
<?php endif ?>
    </div>
    <div class="fiche-distribution__corps<?= $equipeCle !== [] && $photos !== [] ? ' fiche-distribution__corps--equipe' : '' ?>">
<?php if ($photos !== []): ?>
      <ul class="rangee rangee--personnes<?= $defile ? '' : ' rangee--peu' ?>" id="rangee-distribution"<?= $defile ? ' tabindex="0" aria-label="Distribution principale, rangée qui défile"' : ' aria-label="Distribution principale"' ?>>
<?php foreach ($photos as $p):
    $ligne = $personnes[(int) ($p['p'] ?? 0)] ?? null;
    $photo = $ligne !== null ? Affiches::attributs('personne', (int) $ligne['id'], ['a185', 'a342'], is_string($ligne['affiche']) ? $ligne['affiche'] : null, '(min-width: 48rem) 7.5rem, 6.5rem') : null;
?>
        <li class="personne">
          <span class="personne__photo"><?php if ($photo !== null): ?><?= Affiches::differee('<img ' . $photo . ' alt="" width="185" height="278" decoding="async">') ?><?php else: ?><span aria-hidden="true"><?= e($initiales((string) $p['nom'])) ?></span><?php endif ?></span>
          <span class="personne__nom"><?= e((string) $p['nom']) ?></span>
<?php if (is_string($p['role'] ?? null) && $p['role'] !== ''): ?>
          <span class="personne__role"><?= e($p['role']) ?></span>
<?php endif ?>
        </li>
<?php endforeach ?>
      </ul>
<?php endif ?>
<?php if ($equipeCle !== []): ?>
      <dl class="equipe" aria-label="Équipe">
<?php foreach ($equipeCle as $role => $noms): ?>
        <div><dt><?= e((string) $role) ?></dt><dd><?= e($noms) ?></dd></div>
<?php endforeach ?>
      </dl>
<?php endif ?>
    </div>
<?php if (count($distribution) > count($photos)): ?>
    <details class="fiche-plus">
      <summary>Voir toute la distribution (<?= count($distribution) ?>)</summary>
      <ul class="distribution-complete">
<?php foreach ($distribution as $p): ?>
        <li><span class="personne__nom"><?= e((string) $p['nom']) ?></span><?php if (is_string($p['role'] ?? null) && $p['role'] !== ''): ?><span class="personne__role">, <?= e($p['role']) ?></span><?php endif ?></li>
<?php endforeach ?>
      </ul>
    </details>
<?php endif ?>
  </div>
</section>
<?php endif ?>
<?php if ($video !== null || $faits !== []): ?>
<section class="fiche-section<?= $fondSuivant() ?> fiche-apropos" aria-labelledby="t-infos">
  <div class="conteneur fiche-apropos__grille<?= $video !== null ? ' fiche-apropos__grille--video' : '' ?>">
<?php if ($video !== null):
    $vignette = Affiches::attributs('oeuvre', (int) $oeuvre['id'], ['f780', 'f1280'], $fond, '(min-width: 64rem) 36rem, calc(100vw - 2rem)');
?>
    <div class="bande-annonce" id="bande-annonce">
      <h2 class="bande-annonce__titre" data-apparition>Bande-annonce</h2>
      <a class="bande-annonce__lien" href="https://www.youtube.com/watch?v=<?= e($video['cle']) ?>" target="_blank" rel="noopener noreferrer">
        <span class="bande-annonce__vignette image169 image169--<?= e($type) ?>"><?php if ($vignette !== null): ?><?= Affiches::differee('<img ' . $vignette . ' alt="" width="1280" height="720" decoding="async">') ?><?php endif ?><span class="bande-annonce__lecture"><?php partial('icone', ['nom' => 'lecture']) ?></span></span>
        <span class="bande-annonce__texte"><span class="bande-annonce__action">Voir la bande-annonce sur YouTube<?php partial('icone', ['nom' => 'externe']) ?></span><?php if (is_string($video['nom'] ?? null) && $video['nom'] !== ''): ?><span class="bande-annonce__nom"><?= e($video['nom']) ?></span><?php endif ?><span class="sr"> (nouvel onglet)</span></span>
      </a>
      <p class="bande-annonce__note">Tu quittes Kinzo : la vidéo s'ouvre sur YouTube, dans un nouvel onglet, avec les règles de confidentialité de YouTube.</p>
    </div>
<?php endif ?>
    <div class="fiche-apropos__faits">
      <h2 id="t-infos" data-apparition>À propos</h2>
<?php if ($faits !== []): ?>
      <dl class="faits">
<?php foreach ($faits as $libelle => $valeur): ?>
        <div><dt><?= e((string) $libelle) ?></dt><dd><?= e($valeur) ?></dd></div>
<?php endforeach ?>
      </dl>
<?php else: ?>
      <p class="etat-oeuvres">TMDB ne donne pas encore d'informations sur <?= e($titre) ?>.</p>
<?php endif ?>
    </div>
  </div>
</section>
<?php endif ?>
<?php if ($saga !== [] || $recommandations !== [] || $similaires !== []): $onglets = $recommandations !== [] && $similaires !== []; ?>
<section class="fiche-section<?= $fondSuivant() ?> fiche-suite" aria-labelledby="t-suite">
  <div class="conteneur">
    <div class="fiche-tete" data-apparition>
      <h2 id="t-suite">À voir ensuite</h2>
    </div>
<?php if ($saga !== []): ?>
<?= $rangee($saga, 't-saga', is_string($d['saga'] ?? null) ? $d['saga'] : 'La saga', 'h3', 'Les autres films de la saga, dans l\'ordre de sortie.') ?>
<?php endif ?>
<?php if ($onglets): ?>
    <div class="liees" data-onglets>
      <div class="liees__onglets" role="tablist" aria-label="Titres liés" hidden>
        <button class="liees__onglet" type="button" role="tab" id="onglet-recommandes" aria-controls="panneau-recommandes" aria-selected="true">Si tu as aimé</button>
        <button class="liees__onglet" type="button" role="tab" id="onglet-similaires" aria-controls="panneau-similaires" aria-selected="false" tabindex="-1">Dans le même esprit</button>
      </div>
      <div class="liees__panneau" id="panneau-recommandes" data-onglet-panneau>
<?= $rangee($recommandations, 't-recommandes', 'Si tu as aimé', 'h3', 'Ce que regardent aussi les personnes qui ont vu ' . $titre . '.') ?>
      </div>
      <div class="liees__panneau" id="panneau-similaires" data-onglet-panneau>
<?= $rangee($similaires, 't-similaires', 'Dans le même esprit', 'h3', 'Des titres proches par le genre et les thèmes.') ?>
      </div>
    </div>
<?php else: ?>
<?= $rangee($recommandations, 't-recommandes', 'Si tu as aimé', 'h3', 'Ce que regardent aussi les personnes qui ont vu ' . $titre . '.') ?>
<?= $rangee($similaires, 't-similaires', 'Dans le même esprit', 'h3', 'Des titres proches par le genre et les thèmes.') ?>
<?php endif ?>
  </div>
</section>
<?php endif ?>
<?php
// Images : un clic ouvre la galerie plein écran (galerie.js, demandé par fiche.js au premier clic, et sa feuille
// data-galerie-style : la page ne les charge pas) ; sans JavaScript, le lien ouvre l'image seule en grand. Aucun
// bouton de téléchargement.
$vignettes = [];
foreach ($images as $i => $im) {
    $estFond = is_string($im['fond']);
    $petite = $estFond
        ? Affiches::attributs('image', (int) $im['id'], ['f480', 'f780'], $im['fond'], '(min-width: 48rem) 26rem, 17rem')
        : Affiches::attributs('image', (int) $im['id'], ['a185', 'a342'], is_string($im['affiche']) ? $im['affiche'] : null, '(min-width: 48rem) 9.75rem, 6.375rem');
    $grande = Affiches::url('image', (int) $im['id'], $estFond ? 'f1920' : 'a780', $estFond ? $im['fond'] : (is_string($im['affiche']) ? $im['affiche'] : null));
    if ($petite !== null && $grande !== null) {
        $vignettes[] = [$estFond, $petite, $grande];
    }
}
?>
<?php if ($vignettes !== []): ?>
<section class="fiche-section<?= $fondSuivant() ?> fiche-images" aria-labelledby="t-images">
  <div class="conteneur">
    <div class="fiche-tete" data-apparition>
      <h2 id="t-images">Images</h2>
      <p class="fiche-tete__compte"><?= count($vignettes) ?> image<?= count($vignettes) > 1 ? 's' : '' ?></p>
<?php if (count($vignettes) > 2): ?>
<?= $commandes('rangee-images', 'images') ?>
<?php endif ?>
    </div>
    <ul class="rangee rangee--images" id="rangee-images" data-galerie="<?= e(asset('/assets/js/galerie.js')) ?>" data-galerie-style="<?= e(asset('/assets/css/galerie.css')) ?>">
<?php foreach ($vignettes as $i => [$estFond, $petite, $grande]): ?>
      <li class="<?= $estFond ? 'rangee__fond' : 'rangee__affiche' ?>"><a href="<?= e($grande) ?>"><?= Affiches::differee('<img ' . $petite . ' alt="" width="' . ($estFond ? 1280 : 342) . '" height="' . ($estFond ? 720 : 513) . '" decoding="async">') ?><span class="sr"><?= $estFond ? 'Image' : 'Affiche' ?> <?= $i + 1 ?> de <?= e($titre) ?>, en grand</span></a></li>
<?php endforeach ?>
    </ul>
  </div>
</section>
<?php endif ?>
