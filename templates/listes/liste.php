<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Liste d'un genre (F14, P3 ; maquette docs/maquettes/listes-fiche.md) : résumé et progression (« 34 / 100 vus », paliers
 * à 25, 50 et 100 %), filtres en vrais liens (Tous, Pas vus, Vus), affiches numérotées dans l'ordre de la liste.
 * Chaque affiche est le bouton d'un vrai formulaire POST /suivi/vu/ (film vu, ou série cochée en entier) ; avec
 * JavaScript la coche part sans rechargement (suivi.js) et listes.js met la progression et « Entre amis » à jour. Une
 * affiche vue porte une coche et le mot « Vu » (jamais la couleur seule) ; la recocher demande « Tu l'as revu ? » (F29).
 * Le nom de chaque titre mène à sa fiche. Classement des amis (F15) : le membre et ses amis au profil visible, chaque
 * pseudo mène à son profil ; section masquée sans ami ($classement vide).
 * @var array<string, mixed> $liste @var list<array<string, mixed>> $titres titres montrés @var int $nombre titres du filtre
 * @var int $total @var int $vus @var array<string, array{vu: bool, libelle: string, statut: ?string}> $etats
 * @var string $filtre @var bool $tout @var string $retour
 * @var list<array{rang: int, pseudo: string, avatar: string, vus: int, moi: bool}> $classement
 */
use App\Core\View;
use App\Listes\Listes;
use App\Listes\ListesController;
use App\Oeuvres\Affiches;
use App\Oeuvres\Catalogue;
use App\Oeuvres\Format;

$slug = (string) $liste['slug'];
$types = ['film' => 'Films', 'serie' => 'Séries', 'anime' => 'Anime'];
$p = Listes::palier($vus, $total);
$compte = ['tous' => $total, 'pas-vus' => $total - $vus, 'vus' => $vus];
$sizes = Affiches::sizesRemplissage(9.5, 1);
ob_start();
partial('icone', ['nom' => 'coche']);
$iconeCoche = (string) ob_get_clean();
$phrasePalier = static fn (array $p): string => $p['prochain'] === null
    ? 'Liste complétée. Bravo !'
    : 'Prochain palier : ' . $p['prochain'] . "\u{00A0}%, encore " . $p['reste'] . ($p['reste'] > 1 ? ' titres.' : ' titre.');
?>
<?php partial('ariane', ['etapes' => [['/', 'Accueil'], ['/incontournables/', 'Incontournables'], [ListesController::adresse($slug), (string) $liste['nom']]]]) ?>
<div class="conteneur liste-genre" data-listes data-listes-total="<?= $total ?>">
  <header class="liste-genre__tete">
    <p class="liste-genre__type"><?= e($types[(string) $liste['type']] ?? 'Films') ?></p>
    <h1><?= e((string) $liste['nom']) ?></h1>
    <p class="liste-genre__phrase"><?= e((string) $liste['phrase']) ?> <span class="liste-genre__criteres">Au moins <?= e(number_format((int) $liste['votes_min'], 0, ',', "\u{00A0}")) ?> votes, sortis il y a plus de <?= Listes::ageMin() ?> ans.</span></p>
<?php if ($total > 0): ?>
    <div class="liste-genre__progres">
      <p class="liste-genre__compte"><span class="liste-genre__chiffre" data-listes-vus><?= $vus ?></span> <span class="liste-genre__sur">/ <?= $total ?> vus</span></p>
<?= View::capture('listes/barre', ['vus' => $vus, 'total' => $total, 'grande' => true]) ?>
      <p class="p10-sous" data-listes-phrase><?= e($phrasePalier($p)) ?></p>
    </div>
<?php endif ?>
  </header>
<?php if ($total === 0): ?>
  <p class="liste-genre__etat" role="status">Les titres de cette liste viennent de TMDB, qui ne répond pas pour le moment. Reviens dans un moment.</p>
<?php else: ?>
  <nav class="liste-genre__filtres onglets-filtre" aria-label="Filtrer les titres">
    <ul>
<?php foreach (Listes::FILTRES as $cle => $libelle): ?>
      <li><a href="<?= e(ListesController::adresse($slug, $cle)) ?>"<?= $cle === $filtre ? ' aria-current="page"' : '' ?>><?= e($libelle) ?> <span class="onglets-filtre__nombre" data-listes-compte="<?= e($cle) ?>"><?= $compte[$cle] ?></span></a></li>
<?php endforeach ?>
    </ul>
  </nav>
<?php if ($titres === []): ?>
  <p class="liste-genre__etat" role="status"><?= $filtre === 'vus' ? 'Aucun titre de cette liste coché pour l\'instant.' : 'Tu as tout vu. Liste complétée !' ?> <a class="lien" href="<?= e(ListesController::adresse($slug)) ?>">Voir toute la liste</a></p>
<?php else: ?>
  <p class="liste-genre__consigne">Touche une affiche pour la cocher.<?= $nombre > count($titres) ? ' Les ' . count($titres) . ' premiers titres sur ' . $nombre . ' sont affichés.' : '' ?></p>
  <ol class="listes-grille">
<?php foreach ($titres as $t):
    $cle = $t['media'] . ':' . $t['tmdb_id'];
    $etat = $etats[$cle];
    $nom = (string) $t['titre'];
    $type = (string) $t['type'];
    $langue = Catalogue::langueTitre($nom, $t['langue']);
    $image = Affiches::attributs('oeuvre', (int) $t['id'], ['a185', 'a342', 'a500'], $t['affiche'], $sizes);
    $serie = $t['media'] === 'serie';
    // Nom du bouton : titre, type et année (deux titres homonymes de la liste restent distincts ; listes.js le reprend).
    $precis = Format::titrePrecis($nom, $type, $t['annee']);
    $etiquette = $etat['vu']
        ? $precis . ', vu. Cocher un nouveau visionnage'
        : 'Cocher ' . $precis . ($serie ? ' comme vue en entier' : ' comme vu');
?>
    <li class="liste-titre<?= $etat['vu'] ? ' liste-titre--vu' : '' ?>" value="<?= (int) $t['rang'] ?>" data-listes-titre="<?= e($cle) ?>" data-listes-nom="<?= e($precis) ?>">
<?php partial('suivi/formulaire', [
    'action' => '/suivi/vu/', 'retour' => $retour, 'classe' => 'liste-titre__formulaire',
    'champs' => ['media' => (string) $t['media'], 'id' => (int) $t['tmdb_id'], 'portee' => $serie ? 'serie' : 'film'],
    'bouton' => 'liste-titre__cocher',
    'etiquette' => $etiquette,
    'confirmer' => $serie && !$etat['vu'] ? 'Cocher toute la série ?' : null,
    'contenu' => '<span class="affiche affiche--' . e($type) . ' liste-titre__affiche">'
        . ($image !== null ? Affiches::differee('<img ' . $image . ' alt="" width="342" height="513" decoding="async">') : '<span class="affiche__titre" aria-hidden="true">' . e($nom) . '</span>')
        . '<span class="liste-titre__coche" aria-hidden="true">' . $iconeCoche . '<span class="liste-titre__vu">Vu</span></span>'
        . '</span>',
]) ?>
      <span class="liste-titre__ligne">
        <span class="liste-titre__rang" aria-hidden="true"><?= (int) $t['rang'] ?></span>
        <a class="liste-titre__nom" href="<?= e(Catalogue::lien($type, (int) $t['tmdb_id'])) ?>"<?= $langue !== null ? ' lang="' . e($langue) . '"' : '' ?>><?= e($nom) ?></a>
      </span>
      <span class="liste-titre__meta">
<?php if ($t['annee'] !== null): ?>
        <span class="p10-sous"><?= (int) $t['annee'] ?></span>
<?php endif ?>
        <span class="statut-titre<?= $etat['statut'] !== null ? ' statut-titre--' . e($etat['statut']) : '' ?>" data-suivi-libelle="<?= e($cle) ?>"><?= e($etat['libelle']) ?></span>
      </span>
    </li>
<?php endforeach ?>
  </ol>
<?php if ($nombre > count($titres)): ?>
  <p class="liste-genre__tout"><a class="bouton-secondaire" href="<?= e(ListesController::adresse($slug, $filtre, true)) ?>">Tout afficher (<?= $nombre ?> titres)</a></p>
<?php endif ?>
<?php endif ?>
<?php endif ?>
<?php if ($classement !== []): ?>
  <section class="liste-genre__amis" aria-labelledby="t-amis">
    <h2 id="t-amis">Entre amis</h2>
    <table class="liste-amis">
      <caption class="sr">Titres de cette liste vus par tes amis et toi</caption>
      <thead><tr><th scope="col">Rang</th><th scope="col">Pseudo</th><th scope="col">Vus</th></tr></thead>
      <tbody data-listes-amis>
<?php foreach ($classement as $c): ?>
        <tr class="liste-amis__ligne<?= (int) $c['rang'] <= 3 ? ' liste-amis__ligne--podium' : '' ?><?= (int) $c['rang'] === 1 ? ' liste-amis__ligne--premier' : '' ?><?= !empty($c['moi']) ? ' liste-amis__moi' : '' ?>" data-vus="<?= (int) $c['vus'] ?>" data-pseudo="<?= e((string) $c['pseudo']) ?>">
          <td class="liste-amis__rang"><?= (int) $c['rang'] ?></td>
          <th scope="row"><a class="liste-amis__qui" href="/@<?= e(rawurlencode((string) $c['pseudo'])) ?>/"><span class="avatar avatar--petit"><?php partial('avatar', ['avatar' => (string) $c['avatar']]) ?></span><span class="liste-amis__pseudo"><?= e((string) $c['pseudo']) ?></span><?= !empty($c['moi']) ? ' <span class="p10-sous">(toi)</span>' : '' ?></a></th>
          <td class="liste-amis__vus"><?= (int) $c['vus'] ?> / <?= $total ?></td>
        </tr>
<?php endforeach ?>
      </tbody>
    </table>
  </section>
<?php endif ?>
</div>
