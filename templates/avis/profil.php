<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Morceaux du profil /@pseudo/ (F37 à F39 ; maquette docs/maquettes/profil.md, « Refonte 2026-12-06 », points 4 et 7)
 * posés par App\Avis\Blocs::profil : top 10 en vitrine (numéro 1 en vedette avec sa phrase, 2 à 5 en affiches, lien
 * vers la page du top), puis les derniers avis en liste sans cadre (petite affiche, note, texte ; spoilers repliés pour
 * qui n'a pas tout vu), seulement pour qui peut les lire (amis, profil non privé). Top vide : masqué pour un autre, une
 * invitation pour soi. Styles : profil.css seulement (profil-top, profil-avis, profil-eval) ; avis.css n'est pas chargé.
 * @var array{id: int, pseudo: string, avatar: string, visibilite: string} $profil @var bool $moi @var string $liste
 * @var string $partie top, avis, tout @var array<string, int> $comptes
 * @var list<array{cle: string, media: string, tmdb_id: int, rang: int, phrase: ?string, oeuvre: array{id: int, type: string, titre: string, affiche: ?string, annee: ?int}}> $titres
 * @var list<array{id: int, media: string, tmdb_id: int, saison: int, type: string, titre: string, note: ?int, texte: string, spoiler: bool, ecrit_le: string, vu: bool, oeuvre_id: ?int, affiche: ?string}> $avis
 */
use App\Avis\Avis;
use App\Avis\AvisController;
use App\Avis\Top;
use App\Oeuvres\Affiches;
use App\Oeuvres\Catalogue;
use App\Oeuvres\Format;
use App\Oeuvres\OeuvresController;

$p = $profil['pseudo'];
$etoile = '<svg class="ico" width="1em" height="1em" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M12 2.5l2.9 6.6 7.1.7-5.4 4.8 1.6 7-6.2-3.7-6.2 3.7 1.6-7L2 9.8l7.1-.7z" fill="currentColor"/></svg>';
$apercu = array_slice($titres, 0, 5);
$total = array_sum($comptes);
$autres = array_filter($comptes, static fn (int $n, string $l): bool => $n > 0 && $l !== $liste, ARRAY_FILTER_USE_BOTH);
?>
<?php if ($partie !== 'avis' && ($titres !== [] || $moi)): ?>
<section class="conteneur profil-section profil-top" aria-labelledby="t-top-profil">
  <div class="titre-ligne" data-apparition>
    <h2 id="t-top-profil"><?= $moi ? 'Ton top 10' : 'Son top 10' ?><?php if ($titres !== []): ?> <span class="profil-top__liste"><?= e(Top::LISTES[$liste]) ?></span><?php endif ?></h2>
    <a class="lien-fleche" href="<?= e(AvisController::adresseTop($p, $liste)) ?>"><?= $moi ? ($total > 0 ? 'Ranger mon top' : 'Mon top 10<span class="sr"> : ' . e(mb_strtolower(Top::LISTES[$liste])) . ', le remplir</span>') : 'Voir son top' ?><?php partial('icone', ['nom' => 'chevron']) ?></a>
  </div>
<?php if ($autres !== []): ?>
  <p class="profil-top__autres">Aussi :<?php foreach ($autres as $l => $n): ?> <a class="profil-top__autre" href="<?= e(AvisController::adresseTop($p, (string) $l)) ?>"><?= e(Top::LISTES[$l]) ?> <span><?= $n ?><span class="sr"> titre<?= $n > 1 ? 's' : '' ?></span></span></a><?php endforeach ?></p>
<?php endif ?>
<?php if ($titres === []): ?>
  <div class="profil-top__vide">
    <p><strong>Ton top 10 est vide.</strong> Sur la fiche d'un titre de ta liste, « Ajouter à mon top » le place ici. Ton numéro 1 aura la grande affiche.</p>
    <a class="bouton-secondaire" href="/recherche/"><?php partial('icone', ['nom' => 'recherche']) ?>Chercher un titre</a>
  </div>
<?php else: ?>
  <ol class="profil-top__grille<?= count($apercu) === 1 ? ' profil-top__grille--seul' : '' ?>">
<?php foreach ($apercu as $i => $t):
    $o = $t['oeuvre'];
    $premier = $i === 0;
    $image = Affiches::attributs('oeuvre', $o['id'], Affiches::AFFICHE, $o['affiche'], $premier ? '(min-width: 48rem) 15rem, 9rem' : '(min-width: 64rem) 10rem, (min-width: 48rem) 8rem, 40vw');
?>
    <li data-apparition class="profil-top__titre<?= $premier ? ' profil-top__titre--premier' : '' ?>">
      <a class="carte-affiche profil-top__lien" href="<?= e(Catalogue::lien($o['type'], $t['tmdb_id'])) ?>">
        <span class="affiche affiche--<?= e($o['type']) ?> profil-top__affiche">
<?php if ($image !== null): ?>
          <img <?= $image ?> alt="" width="342" height="513" loading="lazy" decoding="async">
<?php else: ?>
          <span class="affiche__titre" aria-hidden="true"><?= e($o['titre']) ?></span>
<?php endif ?>
<?php if (!$premier): ?>
          <span class="profil-top__rang" aria-hidden="true"><?= $t['rang'] ?></span>
<?php endif ?>
        </span>
        <span class="profil-top__texte">
<?php if ($premier): ?>
          <span class="profil-top__un" aria-hidden="true">1</span>
<?php endif ?>
          <span class="profil-top__nom"><span class="sr">Numéro <?= $t['rang'] ?> : </span><?= e($o['titre']) ?></span>
<?php if ($premier): ?>
          <span class="profil-top__meta"><?= e(Format::types($o['type'], (bool) ($o['filmAnime'] ?? false))) ?><?= $o['annee'] !== null ? ' · ' . (int) $o['annee'] : '' ?></span>
<?php if ($t['phrase'] !== null): ?>
          <span class="profil-top__phrase">« <?= e($t['phrase']) ?> »</span>
<?php endif ?>
<?php endif ?>
        </span>
      </a>
    </li>
<?php endforeach ?>
  </ol>
<?php if (count($titres) > count($apercu)): ?>
  <p class="profil-top__suite"><a class="lien" href="<?= e(AvisController::adresseTop($p, $liste)) ?>">Voir les <?= count($titres) ?> titres<?= $moi ? ' de ton top' : ' de son top' ?></a></p>
<?php endif ?>
<?php endif ?>
</section>
<?php endif ?>
<?php if ($partie !== 'top' && $avis !== []): ?>
<section class="conteneur profil-section profil-avis" aria-labelledby="t-avis-profil">
  <h2 id="t-avis-profil"><?= $moi ? 'Tes derniers avis' : 'Ses derniers avis' ?></h2>
<?php if ($moi): ?>
  <p class="p10-sous profil-avis__portee"><?= e(Avis::portee($profil['visibilite'])) ?></p>
<?php endif ?>
  <ul class="profil-avis__liste">
<?php foreach ($avis as $a):
    $lien = $a['saison'] > 0 ? '/serie/' . $a['tmdb_id'] . '/saison/' . $a['saison'] . '/' : Catalogue::lien($a['type'], $a['tmdb_id']);
    $image = $a['oeuvre_id'] !== null ? Affiches::attributs('oeuvre', $a['oeuvre_id'], Affiches::AFFICHE_PETITE, $a['affiche'], '5rem') : null;
?>
    <li class="profil-avis__avis" data-apparition>
      <a class="affiche affiche--<?= e($a['type']) ?> profil-avis__affiche" href="<?= e($lien) ?>" tabindex="-1" aria-hidden="true"><?php if ($image !== null): ?><img <?= $image ?> alt="" width="92" height="138" loading="lazy" decoding="async"><?php endif ?></a>
      <div class="profil-avis__corps">
        <p class="profil-avis__tete"><a class="profil-avis__titre" href="<?= e($lien . '#avis') ?>"><?= e($a['titre']) ?><?= $a['saison'] > 0 ? ', ' . e(mb_strtolower(OeuvresController::nomSaison($a['saison']))) : '' ?></a> <span class="p10-sous">le <?= e(Format::date(substr($a['ecrit_le'], 0, 10))) ?></span></p>
<?php if ($a['note'] !== null): ?>
        <p class="profil-eval"><?= $etoile ?><strong><?= e(Avis::chiffre($a['note'])) ?></strong><span class="profil-eval__sur"> sur 5</span></p>
<?php endif ?>
<?php if ($a['spoiler'] && !$a['vu']): ?>
        <details class="profil-avis__spoiler">
          <summary><span class="profil-avis__alerte"><?php partial('icone', ['nom' => 'cadenas']) ?>Contient des spoilers</span> <span class="profil-avis__bascule"><span class="profil-avis__afficher">Afficher l'avis</span><span class="profil-avis__masquer">Masquer</span><span class="sr"> sur <?= e($a['titre']) ?></span></span></summary>
          <p class="profil-avis__texte"><?= e($a['texte']) ?></p>
        </details>
<?php else: ?>
        <p class="profil-avis__texte"><?= e($a['texte']) ?></p>
<?php endif ?>
      </div>
    </li>
<?php endforeach ?>
  </ul>
</section>
<?php endif ?>
