<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Accueil du visiteur non connecté (maquette docs/maquettes/accueil.md, blocs 2 à 4 ; proposition du 2026-12-05) :
 * haut de page plein écran, carrousel des 5 tendances de la semaine (films et séries en alternance, partials/oeuvres/heros)
 * avec la promesse et un seul bouton principal « Créer mon compte » ; puis de quoi remplir sa liste (recherche et
 * affiches en liens vers les fiches, ouvertes sans compte), les étapes, et les promesses que les autres ne font pas.
 * @var list<array<string, mixed>> $films @var list<array<string, mixed>> $series lignes de Catalogue::tendances(),
 * vides si TMDB ne répond pas : le haut de page montre la couverture de la charte, la section des affiches se masque.
 * @var list<array<string, mixed>> $une titres du haut de page (Catalogue::tendancesMelees)
 */

use App\Oeuvres\Affiches;
use App\Oeuvres\Catalogue;

$films = isset($films) && is_array($films) ? $films : [];
$series = isset($series) && is_array($series) ? $series : [];
$une = isset($une) && is_array($une) ? $une : [];
ob_start();
partial('icone', ['nom' => 'chevron']);
$chevron = (string) ob_get_clean();
ob_start();
?>
<p class="p10-pastille">Ton journal de visionnage</p>
<h1 id="heros-titre">Le journal de tes films, séries et anime</h1>
<p class="heros__intro">Kinzo ne diffuse rien : tu regardes où tu veux, puis tu coches ici. Gratuit, sans pub, sans pistage.</p>
<p class="actions">
  <a class="bouton" href="/compte/inscription/">Créer mon compte</a>
  <a class="heros__lien" href="/compte/connexion/">J'ai déjà un compte<?= $chevron ?></a>
</p>
<?php
$accroche = (string) ob_get_clean();
// Une rangée pleine ou rien : six affiches (une ligne sur grand écran, deux sur téléphone). Un film d'animation japonaise
// se range avec les anime (Catalogue::rangement), à son rang parmi les films en tendance.
$seriesEtAnime = [];
for ($i = 0; $i < max(count($films), count($series)); $i++) {
    if (isset($series[$i])) {
        $seriesEtAnime[] = $series[$i];
    }
    if (isset($films[$i]) && Catalogue::rangement($films[$i]) === 'anime') {
        $seriesEtAnime[] = $films[$i];
    }
}
$films = array_values(array_filter($films, static fn (array $o): bool => Catalogue::rangement($o) === 'film'));
$rangees = [];
foreach (['Films' => $films, 'Séries et anime' => $seriesEtAnime] as $nom => $liste) {
    $avecAffiche = array_slice(array_values(array_filter($liste, static fn (array $o): bool => !empty($o['affiche']))), 0, 6);
    if (count($avecAffiche) === 6) {
        $rangees[$nom] = $avecAffiche;
    }
}
$etapes = [
    ['Cherche un titre', 'Un film, une série ou un anime : tape son nom, Kinzo trouve la fiche.'],
    ['Coche ce que tu as vu', "Au cinéma, à la télé ou ailleurs : un clic sur « Vu » et c'est noté, épisode, saison ou film."],
    ['Retrouve tes stats', "Heures passées devant l'écran, genres préférés, séries finies : tout se calcule tout seul."],
];
$engagements = [
    ['Tout au même endroit', 'Films, séries et anime dans un seul compte, cochés de la même façon.'],
    ['Gratuit pour de vrai', "Pas d'abonnement, aucune fonction gardée pour une version payante."],
    ['Sans publicité', "Rien ne s'affiche entre toi et ta liste."],
    ['Sans pistage', 'Un seul cookie, celui qui te garde connecté. Même les affiches sont servies par Kinzo : rien ne part ailleurs.'],
    ["Tes données t'appartiennent", 'Tu les télécharges ou tu supprimes ton compte quand tu veux, depuis tes réglages.'],
    ['Compare-toi à tes amis', 'Ton pourcentage de compatibilité avec chacun, ce que vous avez vu tous les deux et de quoi choisir un titre ensemble.'],
];
// Graphe JSON-LD de l'accueil : le site et son éditeur, lus dans config/legal.php (mêmes faits que les mentions légales).
$base = rtrim((string) config('legal.url', ''), '/');
$editeur = (array) config('legal.editeur', []);
$organisation = array_filter([
    '@type' => 'Organization',
    '@id' => $base . '/#editeur',
    'name' => is_string($editeur['nom'] ?? null) ? $editeur['nom'] : null,
    'address' => is_string($editeur['adresse'] ?? null) ? $editeur['adresse'] : null,
    'telephone' => is_string($editeur['telephone'] ?? null) ? $editeur['telephone'] : null,
    'email' => is_string(config('legal.email')) ? (string) config('legal.email') : null,
], static fn ($v): bool => $v !== null);
$graphe = ['@context' => 'https://schema.org', '@graph' => [
    [
        '@type' => 'WebSite',
        '@id' => $base . '/#site',
        'url' => $base . '/',
        'name' => (string) config('legal.nom', 'Kinzo'),
        'description' => (string) config('legal.meta.accueil', ''),
        'inLanguage' => 'fr',
        'publisher' => ['@id' => $base . '/#editeur'],
    ],
    $organisation,
]];
?>
<?php partial('oeuvres/heros', [
    'diapos' => array_map(static fn (array $o): array => ['oeuvre' => $o, 'raison' => 'En tendance cette semaine'], $une),
    'nom' => 'Tendances de la semaine', 'accroche' => $accroche, 'variante' => 'public', 'retour' => '/',
]) ?>

<section class="tendances conteneur" aria-labelledby="tendances-titre">
  <div class="titre-ligne">
    <h2 id="tendances-titre">De quoi remplir ta liste</h2>
<?php if ($rangees): ?>
    <p class="p10-sous">En tendance cette semaine sur TMDB</p>
<?php endif ?>
  </div>
  <form class="tendances__recherche" action="/recherche/" method="get" role="search">
    <label for="accueil-q">Cherche un film, une série ou un anime</label>
    <div class="tendances__ligne">
      <input id="accueil-q" name="q" type="search" maxlength="100" autocomplete="off" required>
      <button class="bouton-secondaire" type="submit"><?php partial('icone', ['nom' => 'recherche']) ?>Chercher</button>
    </div>
  </form>
<?php foreach ($rangees as $nom => $liste): ?>
  <h3 class="tendances__rangee"><?= e($nom) ?></h3>
  <ul class="tendances__affiches">
<?php foreach ($liste as $o): ?>
    <li><a class="carte-affiche" href="<?= e(Catalogue::lien((string) $o['type'], (int) $o['tmdb_id'])) ?>"><span class="tendances__cadre"><?= Affiches::differee('<img ' . Affiches::attributs('oeuvre', (int) $o['id'], Affiches::AFFICHE, (string) $o['affiche'], Affiches::sizesGrille([[0, 3, 0.75], [48, 3, 1.25], [64, 6, 1.25]])) . ' alt="" width="342" height="513" decoding="async">') ?></span><span class="carte-affiche__nom"<?= ($l = Catalogue::langueTitre($o['titre'] ?? null, $o['langue'] ?? null)) !== null ? ' lang="' . e($l) . '"' : '' ?>><?= e((string) $o['titre']) ?></span></a></li>
<?php endforeach ?>
  </ul>
<?php endforeach ?>
</section>

<section class="etapes-bande" aria-labelledby="etapes-titre">
  <div class="conteneur">
    <h2 id="etapes-titre">Comment ça marche</h2>
    <ol class="etapes-p10">
<?php foreach ($etapes as $i => [$titre, $texte]): ?>
      <li>
        <span class="etapes-p10__num" aria-hidden="true"><?= $i + 1 ?></span>
        <h3><?= e($titre) ?></h3>
        <p><?= e($texte) ?></p>
      </li>
<?php endforeach ?>
    </ol>
  </div>
</section>

<section class="promesses conteneur" aria-labelledby="engagements-titre">
  <div class="promesses__bande">
    <div class="promesses__tete">
      <h2 id="engagements-titre">Ce que Kinzo te promet</h2>
      <a class="p10-vs__lien" href="/compte/inscription/">Créer mon compte<?php partial('icone', ['nom' => 'chevron']) ?></a>
    </div>
    <ul class="promesses__liste">
<?php foreach ($engagements as [$titre, $texte]): ?>
      <li>
        <span class="promesses__ico" aria-hidden="true"><?php partial('icone', ['nom' => 'coche']) ?></span>
        <h3><?= e($titre) ?></h3>
        <p><?= e($texte) ?></p>
      </li>
<?php endforeach ?>
    </ul>
  </div>
</section>
<script type="application/ld+json"><?= json_encode($graphe, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
