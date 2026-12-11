<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Stats d'un profil /@pseudo/stats/ (maquette docs/maquettes/@pseudo-stats.md) : mêmes blocs que Mes stats, en lecture
 * seule et depuis toujours (billet des quatre chiffres, heures par genre et par type, valeurs écrites). Visibilité du profil :
 * sinon 404 identique à un pseudo inconnu. Tête compacte et onglets de la famille du profil (social/profil-entete,
 * maquette docs/maquettes/profil.md) ; entre amis, onglet et lien « Comparer » vers la comparaison (/@pseudo/vs/).
 * @var array{id: int, pseudo: string, avatar: string, visibilite: string} $profil @var bool $moi
 * @var string $relation amis, envoyee, recue, aucun @var ?int $compatibilite
 * @var list<array{id: int, type: string, tmdb_id: int, titre: string, affiche: ?string}> $communs titres vus par vous deux
 * @var array{minutes: int, films: int, series: int, episodes: int, types: array<string, int>, genres: array<string, int>} $stats
 */
use App\Oeuvres\Affiches;
use App\Oeuvres\Catalogue;
use App\Oeuvres\Format;
use App\Suivi\Stats;

$p = $profil['pseudo'];
// « Stats d'alex », « Stats de lea ».
$de = preg_match('/^[aeiouyh]/', $p) === 1 ? 'd\'' . $p : 'de ' . $p;
$m = $stats['minutes'];
$pluriel = static fn (int $n, string $un, string $plusieurs): string => $n > 1 ? $plusieurs : $un;
// Barres du profil (même dessin que « En bref » du profil) : nom, barre décorative, valeur écrite.
$barres = static function (array $valeurs, callable $classe): void {
    $max = max(1, ...array_values($valeurs));
?>
      <ul class="profil-genres">
<?php foreach ($valeurs as $nom => $minutes): ?>
        <li><span class="profil-genres__nom"><?= e((string) $nom) ?></span><svg class="profil-genres__barre <?= e($classe((string) $nom)) ?>" viewBox="0 0 100 1" preserveAspectRatio="none" aria-hidden="true" focusable="false"><?php if ($minutes > 0): ?><rect width="<?= max(1, (int) round(100 * $minutes / $max)) ?>" height="1"/><?php endif ?></svg><span class="profil-genres__valeur"><?= e(Stats::heures((int) $minutes)) ?></span></li>
<?php endforeach ?>
      </ul>
<?php
};
?>
<?php partial('ariane', ['etapes' => [['/', 'Accueil'], ['/@' . $p . '/', $p], ['/@' . $p . '/stats/', 'Stats']]]) ?>
<?= App\Core\View::capture('social/profil-entete', ['profil' => $profil, 'relation' => $relation, 'compatibilite' => $compatibilite, 'titre' => 'Stats ' . $de, 'courante' => 'stats', 'retour' => '/@' . $p . '/stats/']) ?>
<div class="conteneur profil-stats">
  <p class="p10-sous profil-stats__portee">Depuis toujours, chaque visionnage compte, revisionnages compris.</p>
<?php if ($m === 0): ?>
  <div class="profil-vide profil-vide--stats">
    <h2><?= e($p) ?> n'a encore rien coché</h2>
    <p>Ses heures, ses genres et vos titres en commun apparaîtront ici dès son premier titre vu.</p>
    <p class="profil-vide__actions"><a class="lien-fleche" href="/@<?= e($p) ?>/">Retour à son profil<?php partial('icone', ['nom' => 'chevron']) ?></a></p>
  </div>
<?php else: ?>
  <section class="profil-billet" aria-labelledby="t-chiffres">
    <h2 class="sr" id="t-chiffres">Chiffres clés <?= e($de) ?></h2>
    <dl class="profil-billet__chiffres">
      <div><dt><?= $m < 2 * 1440 ? 'jour devant l\'écran' : 'jours devant l\'écran' ?></dt><dd class="chiffre"><?= e(Stats::jours($m)) ?></dd><dd class="profil-billet__detail">soit <?= e(Format::duree($m)) ?></dd></div>
      <div><dt><?= $pluriel($stats['films'], 'film vu', 'films vus') ?></dt><dd class="chiffre"><?= $stats['films'] ?></dd></div>
      <div><dt><?= $pluriel($stats['series'], 'série regardée', 'séries regardées') ?></dt><dd class="chiffre"><?= $stats['series'] ?></dd></div>
      <div><dt><?= $pluriel($stats['episodes'], 'épisode vu', 'épisodes vus') ?></dt><dd class="chiffre"><?= $stats['episodes'] ?></dd></div>
    </dl>
  </section>
  <div class="profil-bref__grille">
<?php if ($stats['genres'] !== []): ?>
    <section class="profil-bref__bloc" aria-labelledby="t-genres">
      <h2 id="t-genres"><?= $moi ? 'Tes genres' : 'Ses genres' ?></h2>
      <p class="p10-sous">Heures par genre ; un titre compte dans chacun de ses genres.</p>
<?php $barres($stats['genres'], static fn (string $nom): string => '') ?>
    </section>
<?php endif ?>
    <section class="profil-bref__bloc" aria-labelledby="t-types">
      <h2 id="t-types">Par type</h2>
      <p class="p10-sous">Heures de films, de séries et d'anime.</p>
<?php $types = array_filter(['film' => $stats['types']['film'], 'serie' => $stats['types']['serie'], 'anime' => $stats['types']['anime']]); $total = max(1, array_sum($types)); ?>
      <svg class="profil-types" viewBox="0 0 100 1" preserveAspectRatio="none" aria-hidden="true" focusable="false"><?php $x = 0.0; foreach ($types as $type => $minutes): $l = 100 * $minutes / $total; ?><rect class="profil-types__<?= e($type) ?>" x="<?= round($x, 2) ?>" width="<?= round($l, 2) ?>" height="1"/><?php $x += $l; endforeach ?></svg>
      <p class="profil-types__phrase"><?php foreach ($types as $type => $minutes): $pc = (int) round(100 * $minutes / $total); ?><span><span class="profil-types__point profil-types__point--<?= e($type) ?>" aria-hidden="true"></span><?= match ($type) { 'film' => 'Films', 'serie' => 'Séries', default => 'Anime' } ?> <?= $pc === 0 ? 'moins de 1' : $pc ?>&nbsp;%</span> <?php endforeach ?></p>
<?php $barres(['Films' => $stats['types']['film'], 'Séries' => $stats['types']['serie'], 'Anime' => $stats['types']['anime']], static fn (string $nom): string => 'profil-genres__barre--' . match ($nom) { 'Films' => 'film', 'Séries' => 'serie', default => 'anime' }) ?>
    </section>
  </div>
<?php endif ?>
<?php if ($communs !== []): ?>
  <section class="profil-stats__communs" aria-labelledby="t-communs">
    <div class="titre-ligne" data-apparition>
      <h2 id="t-communs">Vos titres en commun <span class="profil-compte"><span class="sr">: </span><?= count($communs) ?></span></h2>
<?php if ($relation === 'amis'): ?>
      <a class="lien-fleche" href="/@<?= e($p) ?>/vs/">Comparer<span class="sr"> avec <?= e($p) ?></span><?php partial('icone', ['nom' => 'chevron']) ?></a>
<?php endif ?>
    </div>
    <ul class="profil-rail profil-rail--n<?= min(6, count($communs)) ?>">
<?php foreach ($communs as $t): $img = Affiches::attributs('oeuvre', $t['id'], Affiches::AFFICHE, $t['affiche'], '(min-width: 48rem) 11rem, 9rem'); ?>
      <li><a class="carte-affiche profil-titre" href="<?= e(Catalogue::lien($t['type'], $t['tmdb_id'])) ?>"><span class="affiche affiche--<?= e($t['type']) ?> profil-titre__affiche"><?php if ($img !== null): ?><img <?= $img ?> alt="" width="342" height="513" loading="lazy" decoding="async"><?php else: ?><span class="affiche__titre" aria-hidden="true"><?= e($t['titre']) ?></span><?php endif ?><span class="pastille<?= $t['type'] !== 'film' ? ' pastille--' . e($t['type']) : '' ?>"><?= e(Format::type($t['type'])) ?></span></span><span class="profil-titre__texte"><span class="carte-affiche__nom"><?= e($t['titre']) ?></span></span></a></li>
<?php endforeach ?>
    </ul>
  </section>
<?php endif ?>
</div>
