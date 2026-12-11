<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Ma liste (F9, F33, F35 ; maquette docs/maquettes/liste.md, « Refonte 2026-12-06 ») : statuts en onglets-tuiles avec
 * leur nombre, réglages en commandes segmentées (type avec son nombre, tri, grille ou liste), grille ou liste.
 * Chaque filtre est un vrai lien (aucun JavaScript requis). Liste vide : état vide, « Remplir en 2 minutes », liens
 * « Chercher un titre » et « Importer mon historique » (F31).
 * Grille : 1 à 4 titres en cartes larges ; 5 à 7, affiches étirées sur la rangée ; au-delà, grille de remplissage.
 * Série en cours avec un épisode suivant : « Vu » dans la carte ou la ligne (suivi.js coche sans recharger ; la
 * confirmation est en CSS, suivi.css). Zone « liste » (data-zone-json, zones.js) : tenue à jour par le JSON de la coche,
 * relue au serveur quand la série est finie (elle quitte « En cours », les nombres des onglets changent).
 * @var int $total @var array<string, int> $compteurs @var string $statut @var list<array<string, mixed>> $titres
 * @var int $nombre @var string $type @var array<string, int> $types @var string $tri @var string $vue @var bool $tout
 * @var string $retour @var array<string, int> $statuts nombre de titres par statut, tous types confondus
 */
use App\Oeuvres\Affiches;
use App\Oeuvres\Catalogue;
use App\Oeuvres\Format;
use App\Suivi\Liste;
use App\Suivi\PagesController;
use App\Suivi\Suivi;

$filtres = ['statut' => $statut, 'type' => $type, 'tri' => $tri === Liste::triParDefaut($statut) ? null : $tri, 'vue' => $vue, 'tout' => $tout ? '1' : null];
$lien = static fn (array $change): string => PagesController::adresseListe(array_merge($filtres, ['tout' => null], $change));
$icone = static function (string $nom): string {
    ob_start();
    partial('icone', ['nom' => $nom]);
    return (string) ob_get_clean();
};
$iconeCoche = $icone('coche');
$types = isset($types) && is_array($types) ? $types : [];
// Onglets : nombre de titres de chaque statut, tous types confondus (une seule base : « Tout » du filtre Type donne le
// même nombre que l'onglet courant).
$parStatut = isset($statuts) && is_array($statuts) ? $statuts + $compteurs : $compteurs;
$n = count($titres);
// Quatre titres ou moins : cartes larges (liste.css), jamais une grille d'affiches aux trois quarts vide.
$peu = $n <= 4;
$nomStatut = mb_strtolower(Suivi::STATUTS[$statut]) . (in_array($statut, ['vu', 'abandon'], true) && $nombre > 1 ? 's' : '');
$videStatut = [
    'en_cours' => 'Rien en cours pour l\'instant. Coche un épisode d\'une série et elle arrive ici.',
    'a_voir' => "Rien à voir pour l'instant. «\u{00A0}Ajouter à Ma liste\u{00A0}», dans la recherche, ou «\u{00A0}À voir\u{00A0}» sur une fiche range le titre ici.",
    'vu' => 'Rien de vu ici pour l\'instant.',
    'pause' => 'Aucun titre en pause.',
    'abandon' => 'Aucun titre abandonné. Tant mieux.',
];
/** Formulaire « Vu » de l'épisode suivant d'une série en cours, avec son code. */
$coche = static function (array $t, string $classe) use ($retour, $iconeCoche): void {
    $s = $t['suivant'];
    $cle = 'serie:' . (int) $t['tmdb'];
    $nomTitre = (string) ($t['titre'] ?? 'Titre indisponible');
    ?>
    <div class="<?= e($classe) ?>">
      <span class="liste-suivant"><span class="sr">Épisode suivant : </span><span data-suivi-champ="code" data-suivi-oeuvre="<?= e($cle) ?>"><?= e($s['code']) ?></span></span>
<?php partial('suivi/formulaire', [
    'action' => '/suivi/vu/', 'retour' => $retour, 'suivant' => true,
    'champs' => ['media' => 'serie', 'id' => (int) $t['tmdb'], 'portee' => 'episode', 'saison' => $s['saison'], 'episode' => $s['episode']],
    'bouton' => 'bouton-secondaire liste-vu',
    'contenu' => $iconeCoche . 'Vu<span class="sr" data-suivi-champ="nom" data-suivi-oeuvre="' . e($cle) . '"> : ' . e(($t['titre'] !== null ? Format::titrePrecis($nomTitre, (string) $t['type'], $t['annee']) : $nomTitre) . ' ' . $s['code']) . '</span>',
]) ?>
    </div>
<?php
};
?>
<?php partial('ariane', ['etapes' => [['/', 'Accueil'], ['/liste/', 'Ma liste']]]) ?>
<?php partial('sous-nav', ['espace' => 'liste', 'courante' => '/liste/']) ?>
<?php if ($total === 0): ?>
<section class="conteneur suivi-vide" aria-labelledby="t-liste" data-zone="liste" data-zone-json>
  <img class="suivi-vide__logo" src="/assets/kinzo-mark.svg" width="160" height="160" alt="">
  <h1 id="t-liste">Ta liste est vide</h1>
  <p class="suivi-vide__texte">Deux minutes suffisent pour la remplir : dis Vu ou Pas vu sur les titres les plus connus.</p>
  <a class="bouton" href="/bienvenue/">Remplir en 2 minutes</a>
  <p class="actions"><a class="lien-fleche" href="/recherche/">Chercher un titre<?= $icone('chevron') ?></a><a class="lien-fleche" href="<?= e(\App\Import\ImportController::page()) ?>">Importer mon historique<?= $icone('chevron') ?></a></p>
</section>
<?php else: ?>
<div class="conteneur ma-liste" data-zone="liste" data-zone-json>
  <div class="ma-liste__tete page-tete">
    <h1 id="t-liste">Ma liste</h1>
    <p class="ma-liste__total"><?= $total ?> titre<?= $total > 1 ? 's' : '' ?> suivi<?= $total > 1 ? 's' : '' ?></p>
  </div>
  <nav class="ma-liste__statuts onglets-filtre" aria-label="Statut">
    <ul>
<?php foreach (Liste::ORDRE_STATUTS as $cle): $libelle = Suivi::STATUTS[$cle]; ?>
      <li><a href="<?= e($lien(['statut' => $cle])) ?>"<?= $cle === $statut ? ' aria-current="page"' : '' ?><?= $parStatut[$cle] === 0 ? ' class="onglets-filtre__vide"' : '' ?>><?= e($libelle) ?> <span class="onglets-filtre__nombre"><?= $parStatut[$cle] ?><span class="sr"> titre<?= $parStatut[$cle] > 1 ? 's' : '' ?></span></span></a></li>
<?php endforeach ?>
    </ul>
  </nav>
  <div class="ma-liste__reglages">
<?php foreach ([['type', 'Type', Liste::TYPES, $type], ['tri', 'Trier par', Liste::tris($statut), $tri], ['vue', 'Affichage', Liste::VUES, $vue]] as [$nom, $titreGroupe, $choix, $courant]): ?>
    <div class="ma-liste__groupe ma-liste__groupe--<?= e($nom) ?>">
      <span class="ma-liste__libelle" id="g-<?= e($nom) ?>"><?= e($titreGroupe) ?></span>
      <ul class="segment" aria-labelledby="g-<?= e($nom) ?>">
<?php foreach ($choix as $cle => $libelle):
    $compte = $nom === 'type' ? ($types[$cle] ?? null) : null;
?>
        <li><a href="<?= e($lien([$nom => $cle])) ?>"<?= $cle === $courant ? ' aria-current="true"' : '' ?><?= $compte === 0 && $cle !== $courant ? ' class="segment__vide"' : '' ?>><?= $nom === 'vue' ? $icone($cle === 'grille' ? 'listes' : 'liste') : '' ?><?= e($libelle) ?><?php if ($compte !== null): ?> <span class="segment__nombre"><?= $compte ?><span class="sr"> titre<?= $compte > 1 ? 's' : '' ?></span></span><?php endif ?></a></li>
<?php endforeach ?>
      </ul>
    </div>
<?php endforeach ?>
  </div>
<?php if ($titres === []): ?>
  <div class="ma-liste__vide" role="status">
    <p><?= e($type !== 'tout' ? 'Rien ici pour l\'instant parmi tes ' . mb_strtolower(Liste::TYPES[$type]) . '.' : ($videStatut[$statut] ?? 'Rien ici pour l\'instant.')) ?></p>
<?php if ($type !== 'tout'): ?>
    <a class="lien-fleche" href="<?= e($lien(['type' => 'tout'])) ?>">Voir tous les types<?= $icone('chevron') ?></a>
<?php else: ?>
    <a class="lien-fleche" href="/recherche/">Chercher un titre<?= $icone('chevron') ?></a>
<?php endif ?>
  </div>
<?php else: ?>
  <p class="ma-liste__synthese" role="status"><?= $nombre ?> titre<?= $nombre > 1 ? 's' : '' ?> <?= e($nomStatut) ?><?= $type !== 'tout' ? ' (' . e(mb_strtolower(Liste::TYPES[$type])) . ')' : '' ?><?= $nombre > $n ? ', les ' . $n . ' premiers affichés' : '' ?>.</p>
<?php if ($vue === 'grille'):
    $taille = match (true) {
        $peu => '(min-width: 100rem) 12rem, (min-width: 50rem) 12vw, 6rem',
        $n <= 7 => Affiches::sizesGrille([[0, 2, 1], [48, $n, 1]]),
        default => Affiches::sizesRemplissage(9.5, 1),
    };
?>
  <ul class="<?= $peu ? 'titres-peu' : 'ma-liste__grille' ?>">
<?php
// Deux premières affiches (première vue d'un téléphone) chargées tout de suite ; les suivantes posées à l'approche
// (Affiches::differee) : un chargement paresseux natif prendrait toutes celles des 1 250 premiers pixels.
$rangCarte = 0;
foreach ($titres as $t):
    $sorte = (string) $t['type'];
    $nomTitre = $t['titre'] ?? 'Titre indisponible';
    $cleOeuvre = $t['media'] . ':' . (int) $t['tmdb'];
    $image = $t['oeuvre_id'] !== null ? Affiches::attributs('oeuvre', (int) $t['oeuvre_id'], Affiches::AFFICHE, $t['affiche'], $taille) : null;
    $progression = $t['total'] > 0 && $t['statut'] !== 'vu';
?>
    <li class="carte-liste" data-suivi-carte="<?= e($cleOeuvre) ?>">
      <a class="carte-affiche carte-titre" href="<?= e(Catalogue::lien($sorte, (int) $t['tmdb'])) ?>">
        <span class="affiche affiche--<?= e($sorte) ?> suivi-affiche">
<?php if ($image !== null): ?>
<?php $img = '<img ' . $image . ' alt="" width="342" height="513" decoding="async">' ?>
          <?= $rangCarte++ < 2 ? $img : Affiches::differee($img) ?>
<?php else: ?>
          <span class="affiche__titre" aria-hidden="true"><?= e($nomTitre) ?></span>
<?php if ($t['annee'] !== null): ?>
          <span class="affiche__annee" aria-hidden="true"><?= (int) $t['annee'] ?></span>
<?php endif ?>
<?php endif ?>
          <span class="pastille<?= $sorte !== 'film' ? ' pastille--' . e($sorte) : '' ?>"><?= e(Format::type($sorte)) ?></span>
<?php if ($progression && ($t['vus'] > 0 || $t['statut'] === 'en_cours')): ?>
<?php partial('suivi/barre', ['part' => (int) round(100 * $t['vus'] / $t['total']), 'oeuvre' => $cleOeuvre]) ?>
<?php endif ?>
        </span>
        <span class="carte-titre__texte">
          <span class="carte-affiche__nom"><?= e($nomTitre) ?></span>
<?php if ($peu && $t['annee'] !== null): ?>
          <span class="p10-sous"><?= (int) $t['annee'] ?></span>
<?php endif ?>
          <span class="statut-titre statut-titre--<?= e($t['statut']) ?>" data-suivi-libelle="<?= e($cleOeuvre) ?>"><?= e($t['libelle']) ?></span>
<?php if ($progression): ?>
          <span class="p10-sous"><span class="insecable"><span data-suivi-champ="vus" data-suivi-oeuvre="<?= e($cleOeuvre) ?>"><?= (int) $t['vus'] ?></span> / <span data-suivi-champ="total" data-suivi-oeuvre="<?= e($cleOeuvre) ?>"><?= (int) $t['total'] ?></span> épisodes vus</span><?php if ($t['reste'] > 0): ?>, <span class="insecable" data-suivi-champ="reste" data-suivi-oeuvre="<?= e($cleOeuvre) ?>"><?= e(Suivi::reste((int) $t['reste'])) ?></span><?php endif ?></span>
<?php endif ?>
<?php if ($t['note'] !== null): ?>
          <span class="p10-sous">Ta note : <?= e(Suivi::noteTexte((int) $t['note'])) ?> sur 5</span>
<?php endif ?>
        </span>
      </a>
<?php if ($t['statut'] === 'en_cours' && $t['suivant'] !== null) { $coche($t, 'carte-liste__coche'); } ?>
<?= App\Suivi\Geste::zone($cleOeuvre) ?>
    </li>
<?php endforeach ?>
  </ul>
<?php else: ?>
  <ul class="ma-liste__lignes">
<?php foreach ($titres as $t):
    $sorte = (string) $t['type'];
    $nomTitre = $t['titre'] ?? 'Titre indisponible';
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
<?php if ($t['statut'] === 'en_cours' && $t['suivant'] !== null) { $coche($t, 'ligne-titre__action'); } ?>
<?= App\Suivi\Geste::zone($t['media'] . ':' . (int) $t['tmdb']) ?>
    </li>
<?php endforeach ?>
  </ul>
<?php endif ?>
<?php if ($nombre > $n): ?>
  <p class="ma-liste__tout"><a class="bouton-secondaire" href="<?= e(PagesController::adresseListe(array_merge($filtres, ['tout' => '1']))) ?>">Tout afficher (<?= $nombre ?> titres)</a></p>
<?php endif ?>
<?php endif ?>
</div>
<?php endif ?>
<script src="<?= e(asset('/assets/js/zones.js')) ?>" defer></script>
