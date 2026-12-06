<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Ce que TMDB dit de l'œuvre (F5), sous le haut de fiche : distribution (photos en rangée, liste entière repliée),
 * bande-annonce, informations (équipe, production, dates, argent, classification), saga, titres recommandés
 * et similaires, images. Chaque bloc se masque sans donnée. Titres similaires et images, repliés, partagent une même bande
 * (deux volets côte à côte sur grand écran ; le volet ouvert prend toute la largeur).
 * Photos des personnes, images et vignette : copiées et servies par Kinzo (aucune adresse de visiteur chez TMDB).
 * Bande-annonce : jamais de lecteur YouTube dans la page (traceur tiers) ; un lien qui ouvre YouTube dans un nouvel
 * onglet, la vignette est l'image de fond de l'œuvre. Les noms des personnes ne sont pas des liens (pas de page personne).
 * @var array<string, mixed> $oeuvre @var array<string, mixed> $riche de OeuvresController::riche()
 */
use App\Oeuvres\Affiches;
use App\Oeuvres\Format;

$type = (string) $oeuvre['type'];
$titre = (string) $oeuvre['titre'];
$d = is_array($oeuvre['details'] ?? null) ? $oeuvre['details'] : [];
$distribution = array_values(array_filter(is_array($d['distribution'] ?? null) ? $d['distribution'] : [], 'is_array'));
$equipe = is_array($d['equipe'] ?? null) ? $d['equipe'] : [];
$liste = static fn (mixed $v): string => Format::liste(array_values(array_filter(is_array($v) ? $v : [], 'is_string')));
$video = is_array($d['video'] ?? null) && is_string($d['video']['cle'] ?? null) && preg_match('/^[A-Za-z0-9_-]{6,20}$/', $d['video']['cle']) === 1 ? $d['video'] : null;
$film = $type === 'film';
$nbEpisodes = $oeuvre['nb_episodes'] !== null ? (int) $oeuvre['nb_episodes'] : 0;
$infos = ['Titre original' => is_string($oeuvre['titre_original']) && $oeuvre['titre_original'] !== $titre ? $oeuvre['titre_original'] : ''];
foreach ($equipe as $role => $noms) {
    $infos[(string) $role] = $liste($noms);
}
if ($film) {
    $infos['Réalisation'] ??= $liste($oeuvre['realisation']);
} else {
    $infos['Création'] ??= $liste($oeuvre['realisation']);
}
$infos += [
    $type === 'anime' ? 'Studio d\'animation' : 'Production' => $liste($d['societes'] ?? []),
    'Chaînes' => $liste($d['chaines'] ?? []),
    'Pays' => Format::liste(array_map([Format::class, 'pays'], $oeuvre['pays'])),
    'Langue d\'origine' => Format::langue($oeuvre['langue']),
    $film ? 'Date de sortie' : 'Première diffusion' => Format::date($oeuvre['date_sortie']),
    $film ? 'Durée' : 'Durée d\'un épisode' => Format::duree($oeuvre['duree'] !== null ? (int) $oeuvre['duree'] : null),
    'Diffusion' => $film ? '' : Format::statut($oeuvre['statut']),
    'Épisodes' => $nbEpisodes > 0 ? $nbEpisodes . ' au total' : '',
    'Budget' => Format::dollars(is_int($d['budget'] ?? null) ? $d['budget'] : null),
    'Recettes' => Format::dollars(is_int($d['recettes'] ?? null) ? $d['recettes'] : null),
    'Classification' => Format::classification(is_string($d['classification'] ?? null) ? $d['classification'] : null),
    'Saga' => is_string($d['saga'] ?? null) ? $d['saga'] : '',
];
$infos = array_filter($infos, static fn (string $v): bool => $v !== '');
$personnes = is_array($riche['personnes'] ?? null) ? $riche['personnes'] : [];
// Images supplémentaires, sans celles déjà montrées en haut de fiche (le fond retenu peut être l'une d'elles).
$images = array_values(array_filter(is_array($riche['images'] ?? null) ? $riche['images'] : [],
    static fn (array $im): bool => !in_array($im['fond'] ?? $im['affiche'] ?? null, [$oeuvre['fond'], $oeuvre['affiche']], true)));
$fond = is_string($oeuvre['fond']) ? $oeuvre['fond'] : null;
$initiales = static fn (string $nom): string => mb_strtoupper(implode('', array_map(static fn (string $m): string => mb_substr($m, 0, 1), array_slice(preg_split('/\s+/u', trim($nom)) ?: [], 0, 2))));
?>
<?php if ($distribution !== []): ?>
<section class="p10-bloc fiche-bloc fiche-bloc--bande" aria-labelledby="t-distribution">
  <div class="conteneur">
    <h2 id="t-distribution">Distribution</h2>
    <ul class="rangee rangee--personnes" tabindex="0" aria-label="Distribution principale, rangée qui défile">
<?php foreach (array_slice($distribution, 0, App\Oeuvres\Catalogue::DISTRIBUTION_PHOTOS) as $p):
    $ligne = $personnes[(int) ($p['p'] ?? 0)] ?? null;
    $photo = $ligne !== null ? Affiches::attributs('personne', (int) $ligne['id'], Affiches::AFFICHE_PETITE, is_string($ligne['affiche']) ? $ligne['affiche'] : null, '(min-width: 48rem) 8rem, 7rem') : null;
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
<?php if (count($distribution) > App\Oeuvres\Catalogue::DISTRIBUTION_PHOTOS): ?>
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
<?php if ($video !== null || $infos !== []): ?>
<section class="p10-bloc fiche-bloc" aria-labelledby="t-infos">
  <div class="conteneur fiche-infos<?= $video !== null ? ' fiche-infos--video' : '' ?>">
<?php if ($video !== null):
    $vignette = Affiches::attributs('oeuvre', (int) $oeuvre['id'], ['f780', 'f1280'], $fond, '(min-width: 64rem) 28rem, calc(100vw - 2rem)');
?>
    <div class="bande-annonce" id="bande-annonce">
      <h2 class="bande-annonce__titre">Bande-annonce</h2>
      <a class="bande-annonce__lien" href="https://www.youtube.com/watch?v=<?= e($video['cle']) ?>" target="_blank" rel="noopener noreferrer">
        <span class="bande-annonce__vignette image169 image169--<?= e($type) ?>"><?php if ($vignette !== null): ?><?= Affiches::differee('<img ' . $vignette . ' alt="" width="1280" height="720" decoding="async">') ?><?php endif ?><span class="bande-annonce__lecture"><?php partial('icone', ['nom' => 'lecture']) ?></span></span>
        <span class="bande-annonce__texte"><span class="bande-annonce__action">Voir la bande-annonce sur YouTube<?php partial('icone', ['nom' => 'externe']) ?></span><?php if (is_string($video['nom'] ?? null) && $video['nom'] !== ''): ?><span class="bande-annonce__nom"><?= e($video['nom']) ?></span><?php endif ?><span class="sr"> (nouvel onglet)</span></span>
      </a>
      <p class="bande-annonce__note">Tu quittes Kinzo : la vidéo s'ouvre sur YouTube, dans un nouvel onglet, avec les règles de confidentialité de YouTube.</p>
    </div>
<?php endif ?>
    <div class="fiche-infos__texte">
      <h2 id="t-infos">Informations</h2>
<?php if ($infos !== []): ?>
      <dl class="infos">
<?php foreach ($infos as $libelle => $valeur): ?>
        <div><dt><?= e((string) $libelle) ?></dt><dd><?= e($valeur) ?></dd></div>
<?php endforeach ?>
      </dl>
<?php endif ?>
    </div>
  </div>
</section>
<?php endif ?>
<?php if (($riche['saga'] ?? []) !== [] || ($riche['recommandations'] ?? []) !== []): ?>
<section class="p10-bloc fiche-bloc fiche-bloc--bande" aria-labelledby="t-suite">
  <div class="conteneur">
    <h2 id="t-suite">À voir ensuite</h2>
<?php partial('oeuvres/rangee', ['titres' => $riche['saga'] ?? [], 'id' => 't-saga', 'nom' => is_string($d['saga'] ?? null) ? $d['saga'] : 'La saga', 'intro' => 'Les films de la saga, dans l\'ordre de sortie.']) ?>
<?php partial('oeuvres/rangee', ['titres' => array_slice($riche['recommandations'] ?? [], 0, 10), 'id' => 't-recommandes', 'nom' => 'Si tu as aimé', 'intro' => 'Ce que regardent aussi les personnes qui ont vu ' . $titre . '.']) ?>
  </div>
</section>
<?php endif ?>
<?php if (($riche['similaires'] ?? []) !== [] || $images !== []): ?>
<div class="p10-bloc fiche-bloc fiche-bloc--replis">
  <div class="conteneur fiche-replis">
<?php partial('oeuvres/rangee', ['titres' => array_slice($riche['similaires'] ?? [], 0, 10), 'id' => 't-similaires', 'nom' => 'Dans le même esprit', 'replie' => true, 'niveau' => 2]) ?>
<?php if ($images !== []): ?>
    <div class="fiche-repli" role="group" aria-labelledby="t-images">
    <h2 id="t-images">Images</h2>
    <details class="fiche-plus">
      <summary>Voir les images (<?= count($images) ?>)</summary>
    <ul class="rangee rangee--images">
<?php foreach ($images as $i => $im):
    $estFond = is_string($im['fond']);
    $petite = $estFond
        ? Affiches::attributs('image', (int) $im['id'], ['f480', 'f780'], $im['fond'], '(min-width: 48rem) 22rem, 16rem')
        : Affiches::attributs('image', (int) $im['id'], ['a185', 'a342'], is_string($im['affiche']) ? $im['affiche'] : null, '(min-width: 48rem) 8.5rem, 7rem');
    $grande = Affiches::url('image', (int) $im['id'], $estFond ? 'f1920' : 'a780', $estFond ? $im['fond'] : (is_string($im['affiche']) ? $im['affiche'] : null));
    if ($petite === null || $grande === null) {
        continue;
    }
?>
      <li class="<?= $estFond ? 'rangee__fond' : 'rangee__affiche' ?>"><a href="<?= e($grande) ?>"><?= Affiches::differee('<img ' . $petite . ' alt="" width="' . ($estFond ? 1280 : 342) . '" height="' . ($estFond ? 720 : 513) . '" decoding="async">') ?><span class="sr"><?= $estFond ? 'Image' : 'Affiche' ?> <?= $i + 1 ?> de <?= e($titre) ?>, en grand</span></a></li>
<?php endforeach ?>
    </ul>
    </details>
    </div>
<?php endif ?>
  </div>
</div>
<?php endif ?>
