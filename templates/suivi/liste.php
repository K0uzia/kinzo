<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Ma liste (F9, F33, F35 ; maquette docs/maquettes/liste.md) : statuts en onglets avec leur nombre, type, tri, grille ou
 * liste. Chaque filtre est un vrai lien (aucun JavaScript requis). Liste vide : état vide, « Remplir en 2 minutes ».
 * Un ou deux titres en grille : cartes en largeur (pas de grille aux deux tiers vide).
 * @var int $total @var array<string, int> $compteurs @var string $statut @var list<array<string, mixed>> $titres
 * @var int $nombre @var string $type @var string $tri @var string $vue @var bool $tout @var string $retour
 */
use App\Oeuvres\Affiches;
use App\Oeuvres\Catalogue;
use App\Oeuvres\Format;
use App\Suivi\Liste;
use App\Suivi\PagesController;
use App\Suivi\Suivi;

$filtres = ['statut' => $statut, 'type' => $type, 'tri' => $tri === Liste::triParDefaut($statut) ? null : $tri, 'vue' => $vue, 'tout' => $tout ? '1' : null];
$lien = static fn (array $change): string => PagesController::adresseListe(array_merge($filtres, ['tout' => null], $change));
ob_start();
partial('icone', ['nom' => 'coche']);
$iconeCoche = (string) ob_get_clean();
// Trois titres ou moins : cartes larges (liste.css), jamais une grille d'affiches aux trois quarts vide.
$peu = count($titres) <= 3;
$nomStatut = mb_strtolower(Suivi::STATUTS[$statut]) . (in_array($statut, ['vu', 'abandon'], true) && $nombre > 1 ? 's' : '');
?>
<?php partial('ariane', ['etapes' => [['/', 'Accueil'], ['/liste/', 'Ma liste']]]) ?>
<?php if ($total === 0): ?>
<section class="conteneur suivi-vide" aria-labelledby="t-liste">
  <img class="suivi-vide__logo" src="/assets/kinzo-mark.svg" width="160" height="160" alt="">
  <h1 id="t-liste">Ta liste est vide</h1>
  <p class="suivi-vide__texte">Deux minutes suffisent pour la remplir : dis Vu ou Pas vu sur les titres les plus connus.</p>
  <a class="bouton" href="/bienvenue/">Remplir en 2 minutes</a>
</section>
<?php else: ?>
<div class="conteneur ma-liste">
  <h1 id="t-liste">Ma liste</h1>
  <nav class="ma-liste__statuts" aria-label="Statut">
    <ul>
<?php foreach (Liste::ORDRE_STATUTS as $cle): $libelle = Suivi::STATUTS[$cle]; ?>
      <li><a href="<?= e($lien(['statut' => $cle])) ?>"<?= $cle === $statut ? ' aria-current="page"' : '' ?>><?= e($libelle) ?> <span class="ma-liste__nombre"><?= $compteurs[$cle] ?><span class="sr"> titre<?= $compteurs[$cle] > 1 ? 's' : '' ?></span></span></a></li>
<?php endforeach ?>
    </ul>
  </nav>
  <div class="ma-liste__reglages">
<?php foreach ([['type', 'Type', Liste::TYPES, $type], ['tri', 'Trier par', Liste::tris($statut), $tri], ['vue', 'Affichage', Liste::VUES, $vue]] as [$nom, $titreGroupe, $choix, $courant]): ?>
    <div class="ma-liste__groupe">
      <span class="ma-liste__libelle" id="g-<?= e($nom) ?>"><?= e($titreGroupe) ?></span>
      <ul aria-labelledby="g-<?= e($nom) ?>">
<?php foreach ($choix as $cle => $libelle): ?>
        <li><a href="<?= e($lien([$nom => $cle])) ?>"<?= $cle === $courant ? ' aria-current="true"' : '' ?>><?= e($libelle) ?></a></li>
<?php endforeach ?>
      </ul>
    </div>
<?php endforeach ?>
  </div>
<?php if ($titres === []): ?>
  <p class="etat-oeuvres" role="status">Rien ici pour l'instant.<?php if ($type !== 'tout'): ?> <a class="lien" href="<?= e($lien(['type' => 'tout'])) ?>">Voir tous les types</a><?php endif ?></p>
<?php else: ?>
  <p class="ma-liste__synthese" role="status"><?= $nombre ?> titre<?= $nombre > 1 ? 's' : '' ?> <?= e($nomStatut) ?><?= $type !== 'tout' ? ' (' . e(mb_strtolower(Liste::TYPES[$type])) . ')' : '' ?><?= $nombre > count($titres) ? ', les ' . count($titres) . ' premiers affichés' : '' ?>.</p>
<?php if ($vue === 'grille'): ?>
  <ul class="<?= $peu ? 'titres-peu' : 'ma-liste__grille' ?>">
<?php foreach ($titres as $t):
    $sorte = (string) $t['type'];
    $nomTitre = $t['titre'] ?? 'Titre indisponible';
    $image = $t['oeuvre_id'] !== null ? Affiches::attributs('oeuvre', (int) $t['oeuvre_id'], Affiches::AFFICHE, $t['affiche'], $peu ? '(min-width: 100rem) 12rem, (min-width: 50rem) 12vw, 6rem' : Affiches::sizesRemplissage(9.5, 1)) : null;
?>
    <li>
      <a class="carte-affiche carte-titre" href="<?= e(Catalogue::lien($sorte, (int) $t['tmdb'])) ?>">
        <span class="affiche affiche--<?= e($sorte) ?> suivi-affiche">
<?php if ($image !== null): ?>
          <img <?= $image ?> alt="" width="342" height="513" loading="lazy" decoding="async">
<?php else: ?>
          <span class="affiche__titre" aria-hidden="true"><?= e($nomTitre) ?></span>
<?php endif ?>
          <span class="pastille<?= $sorte !== 'film' ? ' pastille--' . e($sorte) : '' ?>"><?= e(Format::type($sorte)) ?></span>
        </span>
        <span class="carte-titre__texte">
          <span class="carte-affiche__nom"><?= e($nomTitre) ?></span>
<?php if ($peu): ?>
          <span class="p10-sous"><?= e(implode(' · ', array_filter([Format::type($sorte), $t['annee'] !== null ? (string) $t['annee'] : '']))) ?></span>
<?php endif ?>
          <span class="statut-titre statut-titre--<?= e($t['statut']) ?>"><?= e($t['libelle']) ?></span>
<?php if ($t['total'] > 0 && $t['statut'] !== 'vu'): ?>
<?php partial('suivi/barre', ['part' => (int) round(100 * $t['vus'] / $t['total']), 'oeuvre' => 'serie:' . (int) $t['tmdb']]) ?>
          <span class="p10-sous"><?= (int) $t['vus'] ?> / <?= (int) $t['total'] ?> épisodes vus<?= $t['reste'] > 0 ? ', <span class="insecable">' . e(Suivi::reste((int) $t['reste'])) . '</span>' : '' ?></span>
<?php endif ?>
<?php if ($t['note'] !== null): ?>
          <span class="p10-sous">Ta note : <?= e(Suivi::noteTexte((int) $t['note'])) ?> sur 5</span>
<?php endif ?>
        </span>
      </a>
    </li>
<?php endforeach ?>
  </ul>
<?php else: ?>
  <ul class="ma-liste__lignes">
<?php foreach ($titres as $t):
    $sorte = (string) $t['type'];
    $nomTitre = $t['titre'] ?? 'Titre indisponible';
    $s = $t['statut'] === 'en_cours' ? $t['suivant'] : null;
    $cleOeuvre = 'serie:' . (int) $t['tmdb'];
    $image = $t['oeuvre_id'] !== null ? Affiches::attributs('oeuvre', (int) $t['oeuvre_id'], Affiches::AFFICHE_PETITE, $t['affiche'], '(min-width: 48rem) 4.5rem, 3.5rem') : null;
?>
    <li class="ligne-titre" data-suivi-carte="<?= e($t['media'] . ':' . (int) $t['tmdb']) ?>">
      <span class="affiche affiche--<?= e($sorte) ?> ligne-titre__affiche" aria-hidden="true">
<?php if ($image !== null): ?>
        <img <?= $image ?> alt="" width="92" height="138" loading="lazy" decoding="async">
<?php endif ?>
      </span>
      <div class="ligne-titre__texte">
        <a class="ligne-titre__nom" href="<?= e(Catalogue::lien($sorte, (int) $t['tmdb'])) ?>"><?= e($nomTitre) ?></a>
        <p class="p10-sous"><?= e(implode(' · ', array_filter([Format::type($sorte), $t['annee'] !== null ? (string) $t['annee'] : '']))) ?></p>
        <p><span class="statut-titre statut-titre--<?= e($t['statut']) ?>" data-suivi-libelle="<?= e($t['media'] . ':' . (int) $t['tmdb']) ?>"><?= e($t['libelle']) ?></span><?php if ($t['note'] !== null): ?> <span class="p10-sous">· noté <?= e(Suivi::noteTexte((int) $t['note'])) ?> sur 5</span><?php endif ?></p>
<?php if ($t['total'] > 0 && $t['statut'] !== 'vu'): ?>
        <p class="p10-sous"><span data-suivi-champ="vus" data-suivi-oeuvre="<?= e($cleOeuvre) ?>"><?= (int) $t['vus'] ?></span> / <span data-suivi-champ="total" data-suivi-oeuvre="<?= e($cleOeuvre) ?>"><?= (int) $t['total'] ?></span> épisodes vus<?php if ($t['reste'] > 0): ?>, <span class="insecable" data-suivi-champ="reste" data-suivi-oeuvre="<?= e($cleOeuvre) ?>"><?= e(Suivi::reste((int) $t['reste'])) ?></span><?php endif ?></p>
<?php partial('suivi/barre', ['part' => (int) round(100 * $t['vus'] / $t['total']), 'oeuvre' => $cleOeuvre]) ?>
<?php endif ?>
      </div>
<?php if ($s !== null): ?>
      <div class="ligne-titre__action">
        <p class="p10-sous"><span data-suivi-champ="code" data-suivi-oeuvre="<?= e($cleOeuvre) ?>"><?= e($s['code']) ?></span></p>
<?php partial('suivi/formulaire', [
    'action' => '/suivi/vu/', 'retour' => $retour, 'suivant' => true,
    'champs' => ['media' => 'serie', 'id' => (int) $t['tmdb'], 'portee' => 'episode', 'saison' => $s['saison'], 'episode' => $s['episode']],
    'bouton' => 'bouton-secondaire',
    'contenu' => $iconeCoche . 'Vu<span class="sr" data-suivi-champ="nom" data-suivi-oeuvre="' . e($cleOeuvre) . '"> : ' . e($nomTitre . ' ' . $s['code']) . '</span>',
]) ?>
      </div>
<?php endif ?>
<?= App\Suivi\Geste::zone($t['media'] . ':' . (int) $t['tmdb']) ?>
    </li>
<?php endforeach ?>
  </ul>
<?php endif ?>
<?php if ($nombre > count($titres)): ?>
  <p class="ma-liste__tout"><a class="bouton-secondaire" href="<?= e(PagesController::adresseListe(array_merge($filtres, ['tout' => '1']))) ?>">Tout afficher (<?= $nombre ?> titres)</a></p>
<?php endif ?>
<?php endif ?>
</div>
<?php endif ?>
